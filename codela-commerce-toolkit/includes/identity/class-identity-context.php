<?php
/**
 * IdentityContext — the immutable, security-significant header bound to every
 * sealed identity value as AEAD Additional Authenticated Data (P1.2).
 *
 * The live domain, site URL and current site region are intentionally NOT part
 * of the context: a domain move or region change must never break decryption or
 * re-interpret an old record. An immutable per-site UUID binds records to the
 * install instead (design rule #6, #7).
 *
 * The AAD is a fixed-order, length-prefixed canonical encoding so it is
 * injective (no two distinct field sets collide) and stable across servers.
 *
 * @package Codela\Identity
 */

namespace Codela\Identity;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class IdentityContext {

    public const AAD_VERSION = '1';

    private const SCOPES = [ 'individual', 'business' ];

    private const IDENTIFIER_TYPES = [
        'tckn', 'vkn', 'national_id', 'vat', 'ssn_like', 'ein',
        'personal_tax_id', 'company_tax_id', 'legacy_untyped',
    ];

    private const REGIONS = [ 'TR', 'EU', 'US', 'GLOBAL' ];

    private const SOURCES = [ 'checkout', 'profile', 'address', 'migration' ];

    /**
     * Context fields in the exact canonical AAD order (the five envelope-level
     * fields — format_version, provider_id, provider_metadata_digest, alg,
     * key_id — are prepended by the vault, so they are not stored here).
     */
    private const FIELDS = [
        'immutable_site_uuid',
        'object_type',
        'object_id',
        'canonical_field',
        'record_id',
        'record_version',
        'record_revision',
        'scope',
        'identifier_type',
        'issuing_country',
        'site_region_at_capture',
        'validation_profile_version',
        'capture_purpose',
        'retention_class',
        'source',
        'captured_at',
        'aad_version',
    ];

    /** @var array<string,string> */
    private $data;

    /**
     * @param array<string,mixed> $input
     * @throws \InvalidArgumentException on missing/invalid fields.
     */
    public function __construct( array $input ) {
        if ( ! isset( $input['aad_version'] ) || '' === (string) $input['aad_version'] ) {
            $input['aad_version'] = self::AAD_VERSION;
        }

        $data = [];
        foreach ( self::FIELDS as $field ) {
            if ( ! array_key_exists( $field, $input ) ) {
                throw new \InvalidArgumentException( esc_html( "IdentityContext missing required field: {$field}" ) );
            }
            $data[ $field ] = (string) $input[ $field ];
        }

        // Required non-empty invariants.
        foreach ( [ 'immutable_site_uuid', 'object_type', 'object_id', 'canonical_field', 'record_id', 'captured_at' ] as $field ) {
            if ( '' === $data[ $field ] ) {
                throw new \InvalidArgumentException( esc_html( "IdentityContext field must not be empty: {$field}" ) );
            }
        }

        // Enum invariants — no silent coercion.
        if ( ! in_array( $data['scope'], self::SCOPES, true ) ) {
            throw new \InvalidArgumentException( esc_html( "IdentityContext invalid scope: {$data['scope']}" ) );
        }
        if ( ! in_array( $data['identifier_type'], self::IDENTIFIER_TYPES, true ) ) {
            throw new \InvalidArgumentException( esc_html( "IdentityContext invalid identifier_type: {$data['identifier_type']}" ) );
        }
        if ( ! in_array( $data['site_region_at_capture'], self::REGIONS, true ) ) {
            throw new \InvalidArgumentException( esc_html( "IdentityContext invalid site_region_at_capture: {$data['site_region_at_capture']}" ) );
        }
        if ( ! in_array( $data['source'], self::SOURCES, true ) ) {
            throw new \InvalidArgumentException( esc_html( "IdentityContext invalid source: {$data['source']}" ) );
        }

        $this->data = $data;
    }

    public function get( string $field ) : string {
        return $this->data[ $field ] ?? '';
    }

    /** @return array<string,string> */
    public function to_array() : array {
        return $this->data;
    }

    /**
     * Ordered context field values (canonical AAD order), for the vault to
     * concatenate after the envelope-level fields.
     *
     * @return string[]
     */
    public function ordered_values() : array {
        $out = [];
        foreach ( self::FIELDS as $field ) {
            $out[] = $this->data[ $field ];
        }
        return $out;
    }

    /**
     * Length-prefixed canonical encoding of an ordered list of string values.
     * Each value is emitted as a 4-byte big-endian length followed by its raw
     * bytes, making the concatenation injective.
     *
     * @param string[] $ordered_values
     */
    public static function canonical_encode( array $ordered_values ) : string {
        $buffer = '';
        foreach ( $ordered_values as $value ) {
            $value   = (string) $value;
            $buffer .= pack( 'N', strlen( $value ) ) . $value;
        }
        return $buffer;
    }
}
