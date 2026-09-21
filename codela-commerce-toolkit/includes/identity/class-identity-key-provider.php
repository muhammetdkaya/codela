<?php
/**
 * Identity key provider contract + the local-keyring implementation (P1.1, D1).
 *
 * The provider abstracts WHERE the key material lives and HOW a per-record
 * encryption key is obtained, so the vault code is identical for a raw keyring
 * and a future KMS/Vault envelope provider. Hard rules:
 *
 *   - The key never lives in the database. No silent key generation, no DB
 *     fallback, no falling back to a different key on error (design rule #3,
 *     P1.1). Missing/malformed key material fails closed.
 *   - A raw master key is never used directly: per-purpose sub-keys are derived
 *     with HKDF-SHA256 + domain separation (enc/canary/blind-index).
 *
 * @package Codela\Identity
 */

namespace Codela\Identity;

defined( 'ABSPATH' ) || defined( 'CODELA_IDENTITY_TESTING' ) || exit;

interface IdentityKeyProvider {

	/** Provider id as written into the envelope (must be an allowed provider). */
	public function id() : string;

	/** True only when key material is present and structurally valid. */
	public function is_ready() : bool;

	/** @return string|\WP_Error */
	public function active_key_id();

	/** @return string[] all key ids currently in the keyring. */
	public function key_ids() : array;

	public function has_key( string $key_id ) : bool;

	/**
	 * Produce a fresh sealing key + provider metadata for a new record.
	 * Local keyring: deterministic HKDF sub-key of the active master key,
	 * empty metadata. KMS: a random DEK plus authenticated wrapped-DEK metadata.
	 *
	 * @return array{key_id:string,key:string,metadata:array}|\WP_Error
	 */
	public function seal_key( string $alg );

	/**
	 * Recover the sealing key for an existing record.
	 *
	 * @return string|\WP_Error 32-byte key.
	 */
	public function open_key( string $key_id, string $alg, array $metadata );

	/**
	 * Derive a domain-separated 32-byte sub-key for auxiliary purposes
	 * (canary, future blind index). Never the raw master key.
	 *
	 * @return string|\WP_Error
	 */
	public function derive_subkey( string $key_id, string $purpose );
}

/**
 * Raw keyring held OUTSIDE the database: a wp-config constant or environment
 * variable named CODELA_IDENTITY_KEYRING containing JSON:
 *
 *   {"active_key_id":"k1","keys":{"k1":"<base64 of 32 random bytes>"}}
 */
final class LocalKeyringProvider implements IdentityKeyProvider {

	private const HKDF_SALT     = 'codela-identity-hkdf-v1';
	private const KEY_ID_REGEX  = '/\A[A-Za-z0-9_-]{1,64}\z/';
	public const  KEY_BYTES     = 32;

	/** @var string */ private $active_key_id = '';
	/** @var array<string,string> */ private $keys = []; // key_id => raw 32-byte master
	/** @var bool */ private $ready = false;
	/** @var string */ private $error = '';

	/** @param array<string,string> $keys key_id => raw binary master key. */
	public function __construct( string $active_key_id, array $keys ) {
		$this->validate( $active_key_id, $keys );
	}

	private function validate( string $active_key_id, array $keys ) : void {
		if ( '' === $active_key_id || ! preg_match( self::KEY_ID_REGEX, $active_key_id ) ) {
			$this->error = 'Missing or malformed active_key_id.';
			return;
		}
		if ( empty( $keys ) ) {
			$this->error = 'Keyring is empty.';
			return;
		}
		foreach ( $keys as $id => $material ) {
			if ( ! is_string( $id ) || ! preg_match( self::KEY_ID_REGEX, (string) $id ) ) {
				$this->error = 'Malformed key id in keyring.';
				return;
			}
			if ( ! is_string( $material ) || self::KEY_BYTES !== strlen( $material ) ) {
				$this->error = "Key '{$id}' is not exactly " . self::KEY_BYTES . ' bytes.';
				return;
			}
		}
		if ( ! array_key_exists( $active_key_id, $keys ) ) {
			$this->error = 'active_key_id is not present in the keyring.';
			return;
		}
		$this->active_key_id = $active_key_id;
		$this->keys          = $keys;
		$this->ready         = true;
	}

	/**
	 * Build from the CODELA_IDENTITY_KEYRING constant/env. Always returns a
	 * provider object; when material is absent/invalid the object is simply
	 * not ready (fail-closed) — it never invents a key.
	 */
	public static function from_environment() : self {
		$raw = '';
		if ( defined( 'CODELA_IDENTITY_KEYRING' ) && is_string( CODELA_IDENTITY_KEYRING ) ) {
			$raw = (string) CODELA_IDENTITY_KEYRING;
		} elseif ( false !== getenv( 'CODELA_IDENTITY_KEYRING' ) ) {
			$raw = (string) getenv( 'CODELA_IDENTITY_KEYRING' );
		}
		// Extension point for programmatic keyring provisioning (e.g. a KMS-backed
		// bootstrap, or tests). Still fail-closed if the result is invalid.
		if ( function_exists( 'apply_filters' ) ) {
			$raw = (string) apply_filters( 'codela_identity_keyring_json', $raw );
		}
		return self::from_json( $raw );
	}

	/**
	 * Build from a keyring JSON string (used by env loading and by restore
	 * verification against a candidate backup). Fail-closed on any bad input.
	 */
	public static function from_json( string $raw ) : self {
		if ( '' === trim( $raw ) ) {
			return new self( '', [] );
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['active_key_id'], $decoded['keys'] ) || ! is_array( $decoded['keys'] ) ) {
			return new self( '', [] );
		}

		$keys = [];
		foreach ( $decoded['keys'] as $id => $b64 ) {
			if ( ! is_string( $b64 ) ) {
				return new self( '', [] ); // fail closed on any bad entry.
			}
			$bin = base64_decode( $b64, true );
			if ( false === $bin ) {
				return new self( '', [] );
			}
			$keys[ (string) $id ] = $bin;
		}

		return new self( (string) $decoded['active_key_id'], $keys );
	}

	/**
	 * Non-reversible per-key fingerprints (key_id => short hex). Lets an operator
	 * confirm a backup keyring matches the live one WITHOUT exposing key
	 * material (P1.6). Uses a domain-separated hash of the key bytes.
	 *
	 * @return array<string,string>
	 */
	public function key_fingerprints() : array {
		$out = [];
		foreach ( $this->keys as $id => $material ) {
			$out[ $id ] = substr( hash( 'sha256', 'codela-identity-fingerprint/v1|' . $material ), 0, 16 );
		}
		return $out;
	}

	public function id() : string {
		return 'local-keyring';
	}

	public function is_ready() : bool {
		return $this->ready;
	}

	public function last_error() : string {
		return $this->error;
	}

	public function active_key_id() {
		if ( ! $this->ready ) {
			return new \WP_Error( 'identity_keyring_unready', $this->error ?: 'Keyring is not ready.' );
		}
		return $this->active_key_id;
	}

	public function key_ids() : array {
		return array_keys( $this->keys );
	}

	public function has_key( string $key_id ) : bool {
		return isset( $this->keys[ $key_id ] );
	}

	public function seal_key( string $alg ) {
		if ( ! $this->ready ) {
			return new \WP_Error( 'identity_keyring_unready', $this->error ?: 'Keyring is not ready.' );
		}
		$key = $this->derive_enc_key( $this->active_key_id, $alg );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		return [
			'key_id'   => $this->active_key_id,
			'key'      => $key,
			'metadata' => [], // raw keyring carries no per-record provider metadata.
		];
	}

	public function open_key( string $key_id, string $alg, array $metadata ) {
		if ( ! $this->ready ) {
			return new \WP_Error( 'identity_keyring_unready', $this->error ?: 'Keyring is not ready.' );
		}
		if ( ! $this->has_key( $key_id ) ) {
			// The key this record was sealed with is not in the keyring. Fail
			// closed — never substitute another key.
			return new \WP_Error( 'identity_key_missing', 'Record key_id is not present in the keyring.' );
		}
		return $this->derive_enc_key( $key_id, $alg );
	}

	public function derive_subkey( string $key_id, string $purpose ) {
		if ( ! $this->ready ) {
			return new \WP_Error( 'identity_keyring_unready', $this->error ?: 'Keyring is not ready.' );
		}
		if ( ! $this->has_key( $key_id ) ) {
			return new \WP_Error( 'identity_key_missing', 'key_id is not present in the keyring.' );
		}
		return hash_hkdf( 'sha256', $this->keys[ $key_id ], self::KEY_BYTES, 'codela-identity/' . $purpose, self::HKDF_SALT );
	}

	/** Per-algorithm encryption sub-key with domain separation. */
	private function derive_enc_key( string $key_id, string $alg ) {
		if ( ! $this->has_key( $key_id ) ) {
			return new \WP_Error( 'identity_key_missing', 'key_id is not present in the keyring.' );
		}
		$info = 'codela-identity/enc/v1/' . $alg;
		return hash_hkdf( 'sha256', $this->keys[ $key_id ], self::KEY_BYTES, $info, self::HKDF_SALT );
	}

	/**
	 * Mint a brand-new keyring JSON string with a single random key, for an
	 * admin/CLI to place into wp-config or the environment. This NEVER writes
	 * anywhere itself.
	 */
	public static function generate_keyring_string( string $key_id = 'k1' ) : string {
		$key = random_bytes( self::KEY_BYTES );
		// Keep forward slashes literal. WordPress' default JSON encoder may emit
		// `\/` for a base64 slash; the setup wizard intentionally rejects every
		// backslash before embedding JSON in a single-quoted wp-config literal.
		return (string) wp_json_encode_compat( [
			'active_key_id' => $key_id,
			'keys'          => [ $key_id => base64_encode( $key ) ],
		], JSON_UNESCAPED_SLASHES );
	}
}
