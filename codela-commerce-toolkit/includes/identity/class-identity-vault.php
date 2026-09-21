<?php
/**
 * IdentityVault — the single service through which identity/tax values are
 * sealed, opened, masked and inspected (P1.3).
 *
 * Guarantees:
 *   - AEAD only (XChaCha20-Poly1305 preferred, AES-256-GCM fallback). If neither
 *     is available the vault refuses to seal/open — there is NO plaintext
 *     fallback (design rule #4, D2).
 *   - Error vs. genuinely-empty are distinct: failures return WP_Error, never ''.
 *   - Plaintext lives only inside a SensitiveValue and is never logged.
 *   - The AAD binds the envelope header + the immutable IdentityContext, so a
 *     tampered header/context or a wrong key fails to decrypt.
 *
 * This class is intentionally NOT wired into any live read/write path yet
 * (encrypted-new-write is a later, gated step). It exists to be unit-tested.
 *
 * @package Codela\Identity
 */

namespace Codela\Identity;

defined( 'ABSPATH' ) || defined( 'CODELA_IDENTITY_TESTING' ) || exit;

final class IdentityVault {

	private const XC20P_NONCE   = 24;
	private const GCM_NONCE     = 12;
	private const GCM_TAG       = 16;
	private const MAX_PLAINTEXT = 512;

	/** @var IdentityKeyProvider */
	private $provider;

	/** @var string Optional forced algorithm for NEW seals ('' = auto/preferred). */
	private $force_alg;

	public function __construct( IdentityKeyProvider $provider, string $force_alg = '' ) {
		$this->provider  = $provider;
		$this->force_alg = $force_alg;
	}

	/* ── capability detection ─────────────────────────────────────── */

	public static function sodium_available() : bool {
		return function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_encrypt' )
			&& function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_decrypt' );
	}

	public static function openssl_gcm_available() : bool {
		if ( ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'openssl_get_cipher_methods' ) ) {
			return false;
		}
		return in_array( 'aes-256-gcm', array_map( 'strtolower', openssl_get_cipher_methods() ), true );
	}

	public static function alg_available( string $alg ) : bool {
		if ( 'xc20p' === $alg ) {
			return self::sodium_available();
		}
		if ( 'a256gcm' === $alg ) {
			return self::openssl_gcm_available();
		}
		return false;
	}

	/** Preferred algorithm for NEW records, or '' when no AEAD is available. */
	public static function preferred_alg() : string {
		if ( self::sodium_available() ) {
			return 'xc20p';
		}
		if ( self::openssl_gcm_available() ) {
			return 'a256gcm';
		}
		return '';
	}

	/* ── seal / open ──────────────────────────────────────────────── */

	/**
	 * @return IdentityEnvelope|\WP_Error
	 */
	public function seal( string $value, IdentityContext $context ) {
		if ( strlen( $value ) > self::MAX_PLAINTEXT ) {
			return new \WP_Error( 'identity_value_too_long', 'Identity value exceeds the maximum length.' );
		}

		if ( '' !== $this->force_alg ) {
			if ( ! in_array( $this->force_alg, IdentityEnvelope::ALLOWED_ALGS, true ) ) {
				return new \WP_Error( 'identity_forced_alg_unknown', 'Requested algorithm is not recognised.' );
			}
			if ( ! self::alg_available( $this->force_alg ) ) {
				// Honour the explicit request or fail — never silently downgrade.
				return new \WP_Error( 'identity_forced_alg_unavailable', "Requested algorithm {$this->force_alg} is not available in this environment." );
			}
			$alg = $this->force_alg;
		} else {
			$alg = self::preferred_alg();
			if ( '' === $alg ) {
				return new \WP_Error( 'identity_crypto_unavailable', 'No AEAD algorithm is available (sodium/openssl missing); refusing to seal.' );
			}
		}

		$seal = $this->provider->seal_key( $alg );
		if ( is_wp_error( $seal ) ) {
			return $seal;
		}
		$key_id   = (string) $seal['key_id'];
		$key      = (string) $seal['key'];
		$metadata = is_array( $seal['metadata'] ) ? $seal['metadata'] : [];

		$digest = hash( 'sha256', IdentityEnvelope::canonical_json( $metadata ) );
		$aad    = $this->build_aad( IdentityEnvelope::FORMAT_VERSION, $this->provider->id(), $digest, $alg, $key_id, $context );

		if ( 'xc20p' === $alg ) {
			$nonce  = random_bytes( self::XC20P_NONCE );
			$cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt( $value, $aad, $nonce, $key );
			$payload = $nonce . $cipher; // cipher already includes the 16-byte tag.
		} else {
			$nonce  = random_bytes( self::GCM_NONCE );
			$tag    = '';
			$cipher = openssl_encrypt( $value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, self::GCM_TAG );
			if ( false === $cipher ) {
				return new \WP_Error( 'identity_encrypt_failed', 'AES-256-GCM encryption failed.' );
			}
			$payload = $nonce . $cipher . $tag;
		}

		return new IdentityEnvelope( $this->provider->id(), $alg, $key_id, $metadata, $payload );
	}

	/**
	 * @param IdentityEnvelope|string $envelope
	 * @return SensitiveValue|\WP_Error
	 */
	public function open( $envelope, IdentityContext $context, string $purpose ) {
		if ( is_string( $envelope ) ) {
			$envelope = IdentityEnvelope::parse( $envelope );
		}
		if ( is_wp_error( $envelope ) ) {
			return $this->audit_open_failure( $envelope, $context, $purpose );
		}
		if ( ! $envelope instanceof IdentityEnvelope ) {
			return $this->audit_open_failure( new \WP_Error( 'identity_open_input', 'open() expects an envelope or wire string.' ), $context, $purpose );
		}

		if ( $envelope->provider_id() !== $this->provider->id() ) {
			return $this->audit_open_failure( new \WP_Error( 'identity_provider_mismatch', 'Envelope was sealed by a different key provider.' ), $context, $purpose, $envelope );
		}
		$alg = $envelope->alg();
		if ( ! self::alg_available( $alg ) ) {
			return $this->audit_open_failure( new \WP_Error( 'identity_alg_unavailable', "Algorithm {$alg} is not available in this environment; refusing to open." ), $context, $purpose, $envelope );
		}

		$key = $this->provider->open_key( $envelope->key_id(), $alg, $envelope->provider_metadata() );
		if ( is_wp_error( $key ) ) {
			return $this->audit_open_failure( $key, $context, $purpose, $envelope );
		}

		$digest  = $envelope->provider_metadata_digest();
		$aad     = $this->build_aad( IdentityEnvelope::FORMAT_VERSION, $envelope->provider_id(), $digest, $alg, $envelope->key_id(), $context );
		$payload = $envelope->payload();

		if ( 'xc20p' === $alg ) {
			if ( strlen( $payload ) < self::XC20P_NONCE + self::GCM_TAG ) {
				return $this->audit_open_failure( new \WP_Error( 'identity_payload_short', 'Payload too short for XChaCha20-Poly1305.' ), $context, $purpose, $envelope );
			}
			$nonce  = substr( $payload, 0, self::XC20P_NONCE );
			$cipher = substr( $payload, self::XC20P_NONCE );
			$plain  = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt( $cipher, $aad, $nonce, $key );
		} else {
			if ( strlen( $payload ) < self::GCM_NONCE + self::GCM_TAG ) {
				return $this->audit_open_failure( new \WP_Error( 'identity_payload_short', 'Payload too short for AES-256-GCM.' ), $context, $purpose, $envelope );
			}
			$nonce  = substr( $payload, 0, self::GCM_NONCE );
			$tag    = substr( $payload, -self::GCM_TAG );
			$cipher = substr( $payload, self::GCM_NONCE, strlen( $payload ) - self::GCM_NONCE - self::GCM_TAG );
			$plain  = openssl_decrypt( $cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad );
		}

		if ( false === $plain || null === $plain ) {
			// Authentication failure: tampered data, wrong key, or wrong context.
			return $this->audit_open_failure( new \WP_Error( 'identity_decrypt_failed', 'Identity value could not be authenticated/decrypted.' ), $context, $purpose, $envelope );
		}

		$this->audit_access( $envelope, $context, $purpose );
		return new SensitiveValue( $plain );
	}

	/* ── mask / inspect ───────────────────────────────────────────── */

	/**
	 * Mask a known plaintext (or SensitiveValue) for display. Routing through
	 * the central masking service keeps admin/PDF surfaces uniform (P0.3).
	 *
	 * @param SensitiveValue|string $value
	 */
	public function mask( $value ) : string {
		$plain = $value instanceof SensitiveValue ? $value->reveal() : (string) $value;
		if ( function_exists( 'codela_mask_identifier' ) ) {
			return codela_mask_identifier( $plain );
		}
		// Fallback identical in spirit to codela_mask_identifier.
		$plain = trim( $plain );
		if ( '' === $plain ) {
			return '';
		}
		$digits  = preg_replace( '/\D+/', '', $plain );
		$subject = ( '' !== (string) $digits ) ? (string) $digits : $plain;
		$len     = strlen( $subject );
		if ( $len <= 4 ) {
			return str_repeat( '*', max( 3, $len ) );
		}
		return str_repeat( '*', max( 3, $len - 4 ) ) . substr( $subject, -4 );
	}

	/**
	 * Open then mask a stored record (the mask() overload that needs decrypt).
	 *
	 * @param IdentityEnvelope|string $envelope
	 * @return string|\WP_Error
	 */
	public function mask_record( $envelope, IdentityContext $context, string $purpose = 'mask' ) {
		$opened = $this->open( $envelope, $context, $purpose );
		if ( is_wp_error( $opened ) ) {
			return $opened;
		}
		return $this->mask( $opened );
	}

	/**
	 * @param IdentityEnvelope|string $envelope
	 * @return array|\WP_Error safe header info only (no secrets).
	 */
	public function inspect( $envelope ) {
		if ( is_string( $envelope ) ) {
			$envelope = IdentityEnvelope::parse( $envelope );
		}
		if ( is_wp_error( $envelope ) ) {
			return $envelope;
		}
		if ( ! $envelope instanceof IdentityEnvelope ) {
			return new \WP_Error( 'identity_inspect_input', 'inspect() expects an envelope or wire string.' );
		}
		return $envelope->inspect();
	}

	/* ── health / canary ──────────────────────────────────────────── */

	public function health() : array {
		$any_aead       = '' !== self::preferred_alg();
		$provider_ready = $this->provider->is_ready();
		$active         = $provider_ready ? $this->provider->active_key_id() : null;
		$active_key_id  = ( is_string( $active ) ) ? $active : null;

		$canary = 'skipped';
		if ( ! $any_aead ) {
			$canary = 'skipped_no_crypto';
		} elseif ( ! $provider_ready ) {
			$canary = 'skipped_no_keyring';
		} else {
			$canary = $this->run_canary();
		}

		$writes_enabled = function_exists( 'codela_identity_encrypted_writes_enabled' )
			&& codela_identity_encrypted_writes_enabled();

		return [
			'sodium_available'         => self::sodium_available(),
			'openssl_gcm_available'    => self::openssl_gcm_available(),
			'preferred_alg'            => self::preferred_alg() ?: null,
			'any_aead_available'       => $any_aead,
			'provider_id'              => $this->provider->id(),
			'provider_ready'           => $provider_ready,
			'active_key_id'            => $active_key_id,
			'key_count'                => count( $this->provider->key_ids() ),
			'canary'                   => $canary,
			'encrypted_writes_enabled' => (bool) $writes_enabled,
			'ready_for_encrypted_writes' => $any_aead && $provider_ready && 'ok' === $canary,
		];
	}

	/**
	 * Config-integrity canary: seal a fixed value and open it back. Proves the
	 * keyring + AEAD round-trip works. NOT a security proof (plan P1.1).
	 */
	private function run_canary() : string {
		try {
			$context = new IdentityContext( [
				'immutable_site_uuid'        => 'canary-site',
				'object_type'                => 'canary',
				'object_id'                  => '0',
				'canonical_field'            => 'canary',
				'record_id'                  => 'canary',
				'record_version'             => '1',
				'record_revision'            => '0',
				'scope'                      => 'individual',
				'identifier_type'            => 'legacy_untyped',
				'issuing_country'            => 'unknown',
				'site_region_at_capture'     => 'GLOBAL',
				'validation_profile_version' => 'none',
				'capture_purpose'            => 'canary',
				'retention_class'            => 'none',
				'source'                     => 'migration',
				'captured_at'                => '1970-01-01T00:00:00Z',
			] );
		} catch ( \InvalidArgumentException $e ) {
			return 'fail_context';
		}

		$sealed = $this->seal( 'codela-canary-42', $context );
		if ( is_wp_error( $sealed ) ) {
			return 'fail_seal';
		}
		$opened = $this->open( $sealed, $context, 'canary' );
		if ( is_wp_error( $opened ) ) {
			return 'fail_open';
		}
		return hash_equals( 'codela-canary-42', $opened->reveal() ) ? 'ok' : 'fail_mismatch';
	}

	/* ── internals ────────────────────────────────────────────────── */

	private function build_aad( string $format_version, string $provider_id, string $metadata_digest, string $alg, string $key_id, IdentityContext $context ) : string {
		$ordered = array_merge(
			[ $format_version, $provider_id, $metadata_digest, $alg, $key_id ],
			$context->ordered_values()
		);
		return IdentityContext::canonical_encode( $ordered );
	}

	private function audit_access( IdentityEnvelope $envelope, IdentityContext $context, string $purpose ) : void {
		if ( ! function_exists( 'do_action' ) ) {
			return;
		}
		// Metadata only — never the plaintext, blind index, or key material.
		do_action( 'codela_identity_access', [
			'purpose'         => $purpose,
			'object_type'     => $context->get( 'object_type' ),
			'object_id'       => $context->get( 'object_id' ),
			'canonical_field' => $context->get( 'canonical_field' ),
			'record_id'       => $context->get( 'record_id' ),
			'key_id'          => $envelope->key_id(),
			'alg'             => $envelope->alg(),
			'actor'           => function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0,
			'time'            => function_exists( 'time' ) ? time() : 0,
		] );
	}

	/**
	 * Audit every failed open without exposing ciphertext, plaintext, AAD or key
	 * material. Returning the original WP_Error keeps the public API unchanged.
	 */
	private function audit_open_failure( \WP_Error $error, IdentityContext $context, string $purpose, ?IdentityEnvelope $envelope = null ) : \WP_Error {
		if ( function_exists( 'do_action' ) ) {
			$code = function_exists( 'sanitize_key' )
				? sanitize_key( (string) $error->get_error_code() )
				: strtolower( (string) preg_replace( '/[^a-z0-9_\-]/i', '', (string) $error->get_error_code() ) );
			do_action( 'codela_identity_access', [
				'purpose'         => $purpose,
				'object_type'     => $context->get( 'object_type' ),
				'object_id'       => $context->get( 'object_id' ),
				'canonical_field' => $context->get( 'canonical_field' ),
				'key_id'          => $envelope instanceof IdentityEnvelope ? $envelope->key_id() : '',
				'result'          => $code ?: 'failed',
			] );
		}
		return $error;
	}
}
