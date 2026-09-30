<?php
/**
 * IdentityEnvelope — the on-disk representation of a sealed identity value and
 * its strict parser (P1.2).
 *
 * Wire format (single line, ASCII):
 *
 *   codela-id:v1:<provider_id>:<alg>:<key_id>:<b64url(provider_metadata_json)>:<b64url(nonce||ciphertext||tag)>
 *
 * The parser accepts ONLY allow-listed provider/alg/key_id shapes, strict
 * (unpadded) Base64URL, bounded payload lengths, and rejects any trailing data.
 * A value carrying the envelope prefix is NEVER silently treated as plaintext
 * (design rule #9, P2.1 step 3): a malformed envelope is a hard error.
 *
 * @package Codela\Identity
 */

namespace Codela\Identity;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class IdentityEnvelope {

    public const PREFIX         = 'codela-id';
    public const FORMAT_VERSION = 'v1';

    public const ALLOWED_PROVIDERS = [ 'local-keyring', 'kms-envelope' ];
    public const ALLOWED_ALGS      = [ 'xc20p', 'a256gcm' ];

    public const MIN_PAYLOAD = 28;   // smallest possible nonce(12) + tag(16).
    public const MAX_PAYLOAD = 4096; // identity values are short; cap hard.

    /** @var string */ private $provider_id;
    /** @var string */ private $alg;
    /** @var string */ private $key_id;
    /** @var array */  private $provider_metadata;
    /** @var string */ private $payload; // raw bytes: nonce || ciphertext || tag

    public function __construct( string $provider_id, string $alg, string $key_id, array $provider_metadata, string $payload ) {
        $this->provider_id       = $provider_id;
        $this->alg               = $alg;
        $this->key_id            = $key_id;
        $this->provider_metadata = $provider_metadata;
        $this->payload           = $payload;
    }

    public function provider_id() : string { return $this->provider_id; }
    public function alg() : string         { return $this->alg; }
    public function key_id() : string      { return $this->key_id; }
    public function provider_metadata() : array { return $this->provider_metadata; }
    public function payload() : string     { return $this->payload; }

    /** Quick check without committing to a full parse. */
    public static function has_prefix( string $raw ) : bool {
        return 0 === strncmp( $raw, self::PREFIX . ':', strlen( self::PREFIX ) + 1 );
    }

    /**
     * Strictly parse a wire string.
     *
     * @return self|\WP_Error
     */
    public static function parse( string $raw ) {
        if ( ! self::has_prefix( $raw ) ) {
            return new \WP_Error( 'identity_envelope_no_prefix', 'Value is not a Codela identity envelope.' );
        }

        $parts = explode( ':', $raw );
        if ( count( $parts ) !== 7 ) {
            return new \WP_Error( 'identity_envelope_shape', 'Envelope must have exactly 7 colon-separated segments.' );
        }

        list( $prefix, $version, $provider_id, $alg, $key_id, $meta_b64, $payload_b64 ) = $parts;

        if ( self::PREFIX !== $prefix ) {
            return new \WP_Error( 'identity_envelope_prefix', 'Unexpected envelope prefix.' );
        }
        if ( self::FORMAT_VERSION !== $version ) {
            return new \WP_Error( 'identity_envelope_version', 'Unsupported envelope format version.' );
        }
        if ( ! in_array( $provider_id, self::ALLOWED_PROVIDERS, true ) ) {
            return new \WP_Error( 'identity_envelope_provider', 'Unsupported key provider in envelope.' );
        }
        if ( ! in_array( $alg, self::ALLOWED_ALGS, true ) ) {
            return new \WP_Error( 'identity_envelope_alg', 'Unsupported algorithm in envelope.' );
        }
        if ( ! preg_match( '/\A[A-Za-z0-9_-]{1,64}\z/', $key_id ) ) {
            return new \WP_Error( 'identity_envelope_key_id', 'Malformed key_id in envelope.' );
        }

        $meta_json = self::b64url_decode( $meta_b64 );
        if ( null === $meta_json ) {
            return new \WP_Error( 'identity_envelope_meta_b64', 'Provider metadata is not valid Base64URL.' );
        }
        $provider_metadata = ( '' === $meta_json ) ? [] : json_decode( $meta_json, true );
        if ( ! is_array( $provider_metadata ) ) {
            return new \WP_Error( 'identity_envelope_meta_json', 'Provider metadata is not a JSON object.' );
        }

        $payload = self::b64url_decode( $payload_b64 );
        if ( null === $payload ) {
            return new \WP_Error( 'identity_envelope_payload_b64', 'Payload is not valid Base64URL.' );
        }
        $len = strlen( $payload );
        if ( $len < self::MIN_PAYLOAD || $len > self::MAX_PAYLOAD ) {
            return new \WP_Error( 'identity_envelope_payload_len', 'Payload length is out of bounds.' );
        }

        return new self( $provider_id, $alg, $key_id, $provider_metadata, $payload );
    }

    public function to_string() : string {
        return implode( ':', [
            self::PREFIX,
            self::FORMAT_VERSION,
            $this->provider_id,
            $this->alg,
            $this->key_id,
            self::b64url_encode( self::canonical_json( $this->provider_metadata ) ),
            self::b64url_encode( $this->payload ),
        ] );
    }

    /** SHA-256 (hex) of the canonical provider metadata, for AAD binding. */
    public function provider_metadata_digest() : string {
        return hash( 'sha256', self::canonical_json( $this->provider_metadata ) );
    }

    /** Safe, secret-free header info for logging/inspection (design rule: no plaintext). */
    public function inspect() : array {
        return [
            'format_version'    => self::FORMAT_VERSION,
            'provider_id'       => $this->provider_id,
            'alg'               => $this->alg,
            'key_id'            => $this->key_id,
            'metadata_keys'     => array_keys( $this->provider_metadata ),
            'payload_bytes'     => strlen( $this->payload ),
        ];
    }

    /**
     * Deterministic JSON: recursively key-sorted so the metadata digest is
     * stable regardless of key insertion order.
     *
     * @param mixed $value
     */
    public static function canonical_json( $value ) : string {
        if ( is_array( $value ) ) {
            $is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
            if ( ! $is_list ) {
                ksort( $value );
            }
            foreach ( $value as $k => $v ) {
                $value[ $k ] = self::canonical_json_normalize( $v );
            }
        }
        return (string) wp_json_encode_compat( $value );
    }

    private static function canonical_json_normalize( $value ) {
        if ( is_array( $value ) ) {
            $is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
            if ( ! $is_list ) {
                ksort( $value );
            }
            foreach ( $value as $k => $v ) {
                $value[ $k ] = self::canonical_json_normalize( $v );
            }
        }
        return $value;
    }

    /** Strict, unpadded Base64URL encode. */
    public static function b64url_encode( string $bin ) : string {
        return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' );
    }

    /**
     * Strict, unpadded Base64URL decode. Returns null on any non-canonical or
     * invalid input (rejects '+', '/', '=' padding, and stray characters).
     *
     * @return string|null
     */
    public static function b64url_decode( string $in ) : ?string {
        if ( '' === $in ) {
            return '';
        }
        if ( ! preg_match( '/\A[A-Za-z0-9_-]+\z/', $in ) ) {
            return null;
        }
        $b64     = strtr( $in, '-_', '+/' );
        $padded  = $b64 . str_repeat( '=', ( 4 - strlen( $b64 ) % 4 ) % 4 );
        $decoded = base64_decode( $padded, true );
        if ( false === $decoded ) {
            return null;
        }
        // Canonicality: re-encoding must reproduce the exact input.
        if ( self::b64url_encode( $decoded ) !== $in ) {
            return null;
        }
        return $decoded;
    }
}

/**
 * JSON encoder that works both inside WordPress (wp_json_encode) and in the
 * standalone test harness. Kept in the namespace to avoid polluting globals.
 *
 * @param mixed $value
 * @return string
 */
function wp_json_encode_compat( $value, int $options = 0 ) : string {
    if ( function_exists( 'wp_json_encode' ) ) {
        return (string) wp_json_encode( $value, $options );
    }
    return (string) json_encode( $value, $options ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fallback only when wp_json_encode() is unavailable.
}
