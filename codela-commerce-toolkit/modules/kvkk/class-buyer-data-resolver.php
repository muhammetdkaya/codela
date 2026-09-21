<?php
namespace Codela\Modules\Kvkk;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( class_exists( __NAMESPACE__ . '\\BuyerDataResolver', false ) ) {
    return;
}

/**
 * Resolves buyer identity data without depending on a checkout-field provider.
 *
 * Source mappings are intentionally declarative. They may point only to a
 * WooCommerce core field, order meta exposed through WC CRUD, or an official
 * additional checkout field. Arbitrary selectors and executable code are not
 * accepted.
 */
final class BuyerDataResolver {

    /** @var array<string,array<int,string>> */
    private array $mappings = [];

    /**
     * @param array $settings Resolver settings.
     */
    public function __construct( array $settings = [] ) {
        $raw_mappings = [];

        if ( isset( $settings['buyer_field_mappings'] ) && is_array( $settings['buyer_field_mappings'] ) ) {
            $raw_mappings = $settings['buyer_field_mappings'];
        } elseif ( isset( $settings['buyer_data_mappings'] ) && is_array( $settings['buyer_data_mappings'] ) ) {
            $raw_mappings = $settings['buyer_data_mappings'];
        }

        $this->mappings = self::sanitize_mappings( $raw_mappings );
    }

    /**
     * Returns the canonical buyer fields and their safe automatic sources.
     */
    public static function field_schema(): array {
        return [
            'customer_type' => [
                'label'             => __( 'Customer type', 'codela-commerce-toolkit' ),
                'max_length'        => 32,
                'automatic_sources' => [
                    'additional:other:codela/cp_customer_type',
                    'meta:_codela_customer_type',
                    'meta:codela_customer_type',
                    'meta:_billing_customer_type',
                    'meta:_billing_invoice_type',
                    'meta:_musteri_tipi',
                ],
            ],
            'personal_tax_id' => [
                'label'             => __( 'Personal tax ID', 'codela-commerce-toolkit' ),
                'max_length'        => 32,
                'automatic_sources' => [
                    'additional:other:codela/cp_personal_id',
                    'meta:_codela_personal_id',
                    'meta:_codela_tckn',
                    'meta:codela_personal_id',
                    'meta:_billing_tckn',
                    'meta:_billing_tc_number',
                    'meta:_billing_tc_kimlik_no',
                ],
            ],
            'company_tax_number' => [
                'label'             => __( 'Company tax number', 'codela-commerce-toolkit' ),
                'max_length'        => 32,
                'automatic_sources' => [
                    'additional:other:codela/cp_business_id',
                    'meta:_codela_business_id',
                    'meta:_codela_vkn',
                    'meta:codela_business_id',
                    'meta:_billing_tax_number',
                    'meta:_billing_vergi_no',
                    'meta:_billing_vergi_nosu',
                    'meta:_billing_vergi_numara',
                ],
            ],
            'company_tax_office' => [
                'label'             => __( 'Tax office', 'codela-commerce-toolkit' ),
                'max_length'        => 160,
                'automatic_sources' => [
                    'additional:other:codela/cp_tax_office',
                    'meta:_codela_tax_office',
                    'meta:codela_tax_office',
                    'meta:_billing_tax_office',
                    'meta:_billing_vergi_dairesi',
                ],
            ],
            'company_name' => [
                'label'             => __( 'Company name', 'codela-commerce-toolkit' ),
                'max_length'        => 200,
                'automatic_sources' => [
                    'core:billing_company',
                    'additional:other:codela/cp_company_name',
                    'meta:_codela_company_name',
                    'meta:codela_company_name',
                ],
            ],
        ];
    }

    /**
     * Keeps only canonical fields and safe, declarative source tokens.
     *
     * @param mixed $raw Raw mapping settings.
     * @return array<string,array<int,string>>
     */
    public static function sanitize_mappings( $raw ): array {
        if ( ! is_array( $raw ) ) {
            return [];
        }

        $allowed_fields = array_keys( self::field_schema() );
        $sanitized      = [];

        foreach ( $allowed_fields as $field ) {
            if ( ! array_key_exists( $field, $raw ) ) {
                continue;
            }

            $tokens = is_array( $raw[ $field ] ) ? $raw[ $field ] : [ $raw[ $field ] ];
            $clean  = [];

            foreach ( $tokens as $token ) {
                $token = self::sanitize_source_token( $token );
                if ( '' !== $token && ! in_array( $token, $clean, true ) ) {
                    $clean[] = $token;
                }
            }

            if ( [] !== $clean ) {
                $sanitized[ $field ] = $clean;
            }
        }

        return $sanitized;
    }

    /**
     * Resolves buyer data from an order using WooCommerce CRUD APIs.
     *
     * @param mixed      $order             WC_Order or an order ID.
     * @param array|null $mapping_overrides Per-request source mappings.
     */
    public function resolve_order( $order, ?array $mapping_overrides = null ): array {
        $order   = $this->normalize_order( $order );
        $sources = $this->collect_order_sources( $order );
        $result  = $this->resolve_sources( $sources, $this->effective_mappings( $mapping_overrides ) );

        $has_canonical = false;
        foreach ( $sources as $source ) {
            if ( in_array( (string) ( $source['key'] ?? '' ), [ 'canonical:identity_snapshot', 'canonical:identity_error' ], true ) ) {
                $has_canonical = true;
                break;
            }
        }
        if ( ! $has_canonical
            && function_exists( 'codela_identity_legacy_reader_enabled' )
            && ! codela_identity_legacy_reader_enabled() ) {
            // This final target-level gate also covers historic aliases and any
            // administrator-defined mapping. No arbitrary plaintext meta source
            // may repopulate an identity field after the cutover is disabled.
            foreach ( [ 'personal_tax_id', 'company_tax_number' ] as $field ) {
                $result[ $field ] = '';
                $result['buyer_diagnostics']['provenance'][ $field ] = [];
                $result['buyer_diagnostics']['candidates'][ $field ] = [];
                unset( $result['buyer_diagnostics']['conflicts'][ $field ] );
            }
            $inferred = (array) ( $result['buyer_diagnostics']['inferred']['customer_type']['signals'] ?? [] );
            if ( array_intersect( $inferred, [ 'personal_tax_id', 'company_tax_number' ] ) ) {
                $result['customer_type'] = '';
                $result['customer_type_label'] = self::customer_type_label( '' );
                unset( $result['buyer_diagnostics']['inferred']['customer_type'] );
            }
            $result['buyer_diagnostics']['identity_legacy_reader'] = 'disabled';
        }

        return $result;
    }

    /**
     * Resolves buyer data from the current checkout payload.
     *
     * @param mixed      $checkout          WC_Checkout or a WC data object.
     * @param array      $posted            Sanitized by this resolver before use.
     * @param array|null $mapping_overrides Per-request source mappings.
     */
    public function resolve_checkout( $checkout, array $posted = [], ?array $mapping_overrides = null ): array {
        $mappings = $this->effective_mappings( $mapping_overrides );
        $sources  = $this->collect_checkout_sources( $checkout, $posted, $mappings );

        return $this->resolve_sources( $sources, $mappings );
    }

    /**
     * Lists discoverable source keys and labels without exposing buyer values.
     *
     * Plausible identity/invoice fields remain available for an administrator
     * to map, but unknown providers are never selected automatically.
     *
     * @param mixed $order WC_Order or an order ID.
     * @return array<int,array{id:string,key:string,label:string,suggested_for:array<int,string>}>
     */
    public function discover_order_sources( $order ): array {
        $order   = $this->normalize_order( $order );
        $sources = $this->collect_order_sources( $order );
        $found   = [];

        foreach ( $sources as $source ) {
            $key = (string) ( $source['key'] ?? '' );
            if ( '' === $key || isset( $found[ $key ] ) || ! self::is_discoverable_source( $source, $this->mappings ) ) {
                continue;
            }

            $suggested_for = self::automatic_fields_for_source( $source );
            $found[ $key ] = [
                'id'            => $key,
                'key'           => $key,
                'label'         => self::safe_label(
                    $source['label'] ?? '',
                    self::source_label( $key, (string) ( $source['raw_key'] ?? '' ) )
                ),
                'suggested_for' => $suggested_for,
            ];
        }

        $found = array_values( $found );
        usort(
            $found,
            static function ( array $left, array $right ): int {
                $label_compare = strnatcasecmp( $left['label'], $right['label'] );
                return 0 !== $label_compare ? $label_compare : strcmp( $left['key'], $right['key'] );
            }
        );

        return $found;
    }

    /**
     * Rules used to minimize the live checkout-preview payload.
     *
     * Only configured/automatic identity sources and exact conservative
     * semantic aliases need to leave the browser. Final order snapshots still
     * resolve from canonical WC_Order data.
     *
     * @return array{tokens:array<int,string>,semantic_keys:array<int,string>}
     */
    public function preview_source_rules(): array {
        $tokens = [];
        foreach ( self::field_schema() as $definition ) {
            $tokens = array_merge( $tokens, (array) ( $definition['automatic_sources'] ?? [] ) );
        }
        foreach ( $this->mappings as $mapped_tokens ) {
            $tokens = array_merge( $tokens, $mapped_tokens );
        }

        $semantic_keys = [];
        foreach ( self::automatic_aliases() as $aliases ) {
            $semantic_keys = array_merge( $semantic_keys, $aliases );
        }

        return [
            'tokens'        => array_values( array_unique( array_filter( $tokens ) ) ),
            'semantic_keys' => array_values( array_unique( array_filter( $semantic_keys ) ) ),
        ];
    }

    /**
     * Limit the admin selector to plausible identity/invoice sources. Values
     * are never used for discovery and are never returned to the browser.
     *
     * @param array{key:string,label:string,value:mixed,raw_key:string} $source
     * @param array<string,array<int,string>>                            $mappings
     */
    private static function is_discoverable_source( array $source, array $mappings ): bool {
        $key = (string) ( $source['key'] ?? '' );
        if ( '' === $key ) {
            return false;
        }
        if ( 'core:billing_company' === $key || [] !== self::automatic_fields_for_source( $source ) ) {
            return true;
        }
        foreach ( $mappings as $tokens ) {
            if ( in_array( $key, $tokens, true ) ) {
                return true;
            }
        }

        $semantic = implode( '_', self::semantic_keys_for_source( $source ) );
        foreach ( [ 'tckn', 'kimlik', 'identity', 'tax', 'vergi', 'vkn', 'company', 'firma', 'unvan', 'customer_type', 'invoice_type', 'musteri_tipi', 'corporate' ] as $hint ) {
            if ( false !== strpos( $semantic, $hint ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int,array{key:string,label:string,value:mixed,raw_key:string}> $sources
     * @param array<string,array<int,string>>                                     $mappings
     */
    private function resolve_sources( array $sources, array $mappings ): array {
        $schema = self::field_schema();
        $canonical_snapshot = false;
        $canonical_error    = '';
        foreach ( $sources as $source ) {
            $source_key = (string) ( $source['key'] ?? '' );
            if ( 'canonical:identity_snapshot' === $source_key ) {
                $canonical_snapshot = true;
            } elseif ( 'canonical:identity_error' === $source_key ) {
                $canonical_snapshot = true;
                $canonical_error = sanitize_key( (string) ( $source['value'] ?? 'identity_snapshot_read_failed' ) );
            }
        }

        $result = [
            'customer_type'      => '',
            'customer_type_label' => self::customer_type_label( '' ),
            'personal_tax_id'    => '',
            'company_tax_number' => '',
            'company_tax_office' => '',
            'company_name'       => '',
            'buyer_diagnostics'  => [
                'provenance' => [],
                'conflicts'  => [],
                'inferred'   => [],
                'candidates' => [],
            ],
        ];

        foreach ( array_keys( $schema ) as $field ) {
            $result['buyer_diagnostics']['provenance'][ $field ] = [];
            $result['buyer_diagnostics']['candidates'][ $field ] = [];
        }

        if ( '' !== $canonical_error ) {
            $result['buyer_diagnostics']['canonical_error'] = $canonical_error;
            foreach ( array_keys( $schema ) as $field ) {
                $result['buyer_diagnostics']['conflicts'][ $field ] = [
                    'reason'      => 'canonical_identity_unavailable',
                    'sources'     => [ 'canonical:identity_snapshot' ],
                    'value_count' => 0,
                ];
            }
            return $result;
        }

        if ( $canonical_snapshot ) {
            // Source selections only govern pre-canonical legacy resolution.
            // Once an immutable snapshot exists it is the sole source of truth.
            $mappings = [];
        }

        $type_had_input = false;

        foreach ( array_keys( $schema ) as $field ) {
            $resolution = $this->resolve_field( $field, $sources, $mappings );
            $result[ $field ] = $resolution['value'];
            $result['buyer_diagnostics']['provenance'][ $field ] = $resolution['provenance'];
            $result['buyer_diagnostics']['candidates'][ $field ] = $resolution['candidates'];

            if ( null !== $resolution['conflict'] ) {
                $result['buyer_diagnostics']['conflicts'][ $field ] = $resolution['conflict'];
            }

            if ( 'customer_type' === $field ) {
                $type_had_input = $resolution['had_input'];
            }
        }

        if (
            '' === $result['customer_type']
            && ! $type_had_input
            && ! isset( $result['buyer_diagnostics']['conflicts']['customer_type'] )
        ) {
            $personal_signal = '' !== $result['personal_tax_id'];
            $company_signals = '' !== $result['company_tax_number']
                ? [ 'company_tax_number' ]
                : [];

            if ( $personal_signal && [] !== $company_signals ) {
                $conflict_sources = $result['buyer_diagnostics']['provenance']['personal_tax_id'];
                foreach ( $company_signals as $signal ) {
                    $conflict_sources = array_merge(
                        $conflict_sources,
                        $result['buyer_diagnostics']['provenance'][ $signal ]
                    );
                }

                $result['buyer_diagnostics']['conflicts']['customer_type'] = [
                    'reason'      => 'mixed_identity_signals',
                    'sources'     => array_values( array_unique( $conflict_sources ) ),
                    'value_count' => 2,
                ];
            } elseif ( $personal_signal ) {
                $result['customer_type'] = 'individual';
                $result['buyer_diagnostics']['inferred']['customer_type'] = [
                    'value'   => 'individual',
                    'signals' => [ 'personal_tax_id' ],
                ];
            } elseif ( [] !== $company_signals ) {
                $result['customer_type'] = 'company';
                $result['buyer_diagnostics']['inferred']['customer_type'] = [
                    'value'   => 'company',
                    'signals' => $company_signals,
                ];
            }
        }

        $personal_signal = '' !== $result['personal_tax_id'];
        $company_signals = '' !== $result['company_tax_number']
            ? [ 'company_tax_number' ]
            : [];

        $type_mismatch = (
            'individual' === $result['customer_type']
            && [] !== $company_signals
        ) || (
            'company' === $result['customer_type']
            && $personal_signal
        );
        if ( $type_mismatch ) {
            $conflict_sources = $result['buyer_diagnostics']['provenance']['customer_type'];
            if ( $personal_signal ) {
                $conflict_sources = array_merge(
                    $conflict_sources,
                    $result['buyer_diagnostics']['provenance']['personal_tax_id']
                );
            }
            foreach ( $company_signals as $signal ) {
                $conflict_sources = array_merge(
                    $conflict_sources,
                    $result['buyer_diagnostics']['provenance'][ $signal ]
                );
            }

            $result['buyer_diagnostics']['conflicts']['customer_type'] = [
                'reason'      => 'identity_type_mismatch',
                'sources'     => array_values( array_unique( $conflict_sources ) ),
                'value_count' => 2,
            ];
            $result['customer_type'] = '';
        }

        // A single mapping set serves both individual and company orders.
        // Missing or invalid fields for the other profile are not conflicts;
        // they are intentionally omitted from that document.
        if ( 'individual' === $result['customer_type'] ) {
            foreach ( [ 'company_name', 'company_tax_number', 'company_tax_office' ] as $irrelevant_field ) {
                unset( $result['buyer_diagnostics']['conflicts'][ $irrelevant_field ] );
            }
        } elseif ( 'company' === $result['customer_type'] ) {
            unset( $result['buyer_diagnostics']['conflicts']['personal_tax_id'] );
        }

        $result['customer_type_label'] = self::customer_type_label( $result['customer_type'] );

        return $result;
    }

    /**
     * @param array<int,array{key:string,label:string,value:mixed,raw_key:string}> $sources
     * @param array<string,array<int,string>>                                     $mappings
     * @return array{value:string,provenance:array<int,string>,candidates:array<int,array{key:string,label:string}>,conflict:?array,had_input:bool}
     */
    private function resolve_field( string $field, array $sources, array $mappings ): array {
        $mapped_tokens = $mappings[ $field ] ?? [];
        $selected      = [];

        foreach ( $sources as $source ) {
            $source_key = (string) ( $source['key'] ?? '' );
            if ( '' === $source_key ) {
                continue;
            }

            if ( [] !== $mapped_tokens ) {
                if ( ! in_array( $source_key, $mapped_tokens, true ) ) {
                    continue;
                }
            } elseif ( ! in_array( $field, self::automatic_fields_for_source( $source ), true ) ) {
                continue;
            }

            $raw_value = self::scalar_to_string( $source['value'] ?? null );
            if ( '' === trim( $raw_value ) ) {
                continue;
            }

            $selected[] = [
                'key'       => $source_key,
                'label'     => self::safe_label(
                    $source['label'] ?? '',
                    self::source_label( $source_key, (string) ( $source['raw_key'] ?? '' ) )
                ),
                'value'     => $raw_value,
                'raw_key'   => (string) ( $source['raw_key'] ?? '' ),
            ];
        }

        $candidate_rows = [];
        foreach ( $selected as $candidate ) {
            $candidate_key = $candidate['key'] . "\0" . $candidate['label'];
            $candidate_rows[ $candidate_key ] = [
                'key'   => $candidate['key'],
                'label' => $candidate['label'],
            ];
        }

        $normalized = [];
        $invalid    = [];

        foreach ( $selected as $candidate ) {
            $value = self::normalize_field_value(
                $field,
                $candidate['value'],
                $candidate['raw_key'],
                $candidate['key'],
                [] !== $mapped_tokens
            );

            if ( null === $value || '' === $value ) {
                $invalid[] = $candidate;
                continue;
            }

            $hash = hash( 'sha256', $value );
            if ( ! isset( $normalized[ $hash ] ) ) {
                $normalized[ $hash ] = [
                    'value'   => $value,
                    'sources' => [],
                ];
            }
            $normalized[ $hash ]['sources'][] = $candidate;
        }

        if ( [] !== $invalid ) {
            return [
                'value'      => '',
                'provenance' => [],
                'candidates' => array_values( $candidate_rows ),
                'conflict'   => [
                    'reason'      => 'unsupported_value',
                    'sources'     => self::source_keys_from_candidates( array_merge( $selected, $invalid ) ),
                    'value_count' => count( $normalized ) + 1,
                ],
                'had_input'  => true,
            ];
        }

        if ( count( $normalized ) > 1 ) {
            return [
                'value'      => '',
                'provenance' => [],
                'candidates' => array_values( $candidate_rows ),
                'conflict'   => [
                    'reason'      => 'different_values',
                    'sources'     => self::source_keys_from_candidates( $selected ),
                    'value_count' => count( $normalized ),
                ],
                'had_input'  => true,
            ];
        }

        if ( 1 === count( $normalized ) ) {
            $resolved = reset( $normalized );
            return [
                'value'      => (string) $resolved['value'],
                'provenance' => self::source_keys_from_candidates( $resolved['sources'] ),
                'candidates' => array_values( $candidate_rows ),
                'conflict'   => null,
                'had_input'  => true,
            ];
        }

        if ( [] !== $mapped_tokens ) {
            return [
                'value'      => '',
                'provenance' => [],
                'candidates' => [],
                'conflict'   => [
                    'reason'      => 'mapped_source_missing',
                    'sources'     => array_values( $mapped_tokens ),
                    'value_count' => 0,
                ],
                'had_input'  => true,
            ];
        }

        return [
            'value'      => '',
            'provenance' => [],
            'candidates' => array_values( $candidate_rows ),
            'conflict'   => null,
            'had_input'  => false,
        ];
    }

    /**
     * @param array<string,array<int,string>>|null $overrides
     * @return array<string,array<int,string>>
     */
    private function effective_mappings( ?array $overrides ): array {
        if ( null === $overrides ) {
            return $this->mappings;
        }

        $merged    = $this->mappings;
        $sanitized = self::sanitize_mappings( $overrides );

        foreach ( array_keys( self::field_schema() ) as $field ) {
            if ( ! array_key_exists( $field, $overrides ) ) {
                continue;
            }

            if ( isset( $sanitized[ $field ] ) ) {
                $merged[ $field ] = $sanitized[ $field ];
            } else {
                unset( $merged[ $field ] );
            }
        }

        return $merged;
    }

    /**
     * @param mixed $order
     * @return mixed
     */
    private function normalize_order( $order ) {
        if ( is_object( $order ) ) {
            return $order;
        }

        if ( ( is_int( $order ) || ( is_string( $order ) && ctype_digit( $order ) ) ) && function_exists( 'wc_get_order' ) ) {
            return wc_get_order( (int) $order );
        }

        return null;
    }

    /**
     * @param mixed $order
     * @return array<int,array{key:string,label:string,value:mixed,raw_key:string}>
     */
    private function collect_order_sources( $order ): array {
        $sources = [];

        if ( ! is_object( $order ) ) {
            return $sources;
        }

        $canonical_sources = $this->collect_canonical_order_sources( $order );
        if ( null !== $canonical_sources ) {
            return $canonical_sources;
        }
        $allow_legacy_identity = ! function_exists( 'codela_identity_legacy_reader_enabled' )
            || codela_identity_legacy_reader_enabled();

        if ( is_callable( [ $order, 'get_billing_company' ] ) ) {
            try {
                self::add_source(
                    $sources,
                    'core:billing_company',
                    __( 'Billing company', 'codela-commerce-toolkit' ),
                    $order->get_billing_company(),
                    'billing_company'
                );
            } catch ( \Throwable $throwable ) {
                // An invalid order object must not prevent contract generation.
            }
        }

        $service    = $this->checkout_fields_service();
        $registered = [];

        if ( is_object( $service ) ) {
            try {
                if ( is_callable( [ $service, 'get_additional_fields' ] ) ) {
                    $registered_fields = $service->get_additional_fields();
                    if ( is_array( $registered_fields ) ) {
                        foreach ( $registered_fields as $field_key => $field ) {
                            if ( ! is_array( $field ) ) {
                                continue;
                            }
                            $registered[ (string) $field_key ] = self::safe_label(
                                $field['label'] ?? '',
                                self::humanize_key( (string) $field_key )
                            );
                        }
                    }
                }
            } catch ( \Throwable $throwable ) {
                $registered = [];
            }
        }

        /*
         * Values come only from data actually persisted on this order. The
         * CheckoutFields service can synthesize defaults for missing historical
         * values, which must never become part of an immutable legal snapshot.
         * CRUD enumeration also keeps data discoverable after a provider or field
         * registration has disappeared.
         */
        if ( is_callable( [ $order, 'get_meta_data' ] ) ) {
            try {
                $meta_data = $order->get_meta_data();
                if ( is_array( $meta_data ) ) {
                    foreach ( $meta_data as $meta ) {
                        $row = self::meta_row( $meta );
                        if ( null === $row ) {
                            continue;
                        }

                        $additional = self::additional_meta_source( $row['key'] );
                        if ( null !== $additional ) {
                            if ( ! $allow_legacy_identity && in_array( (string) $additional['field'], [ 'codela/cp_personal_id', 'codela/cp_business_id' ], true ) ) {
                                continue;
                            }
                            self::add_source(
                                $sources,
                                $additional['token'],
                                self::additional_field_label(
                                    $additional['group'],
                                    $registered[ $additional['field'] ] ?? self::humanize_key( $additional['field'] )
                                ),
                                $row['value'],
                                $additional['field']
                            );
                            continue;
                        }

                        if ( ! $allow_legacy_identity && self::is_legacy_identity_meta_key( (string) $row['key'] ) ) {
                            continue;
                        }

                        self::add_source(
                            $sources,
                            'meta:' . $row['key'],
                            self::humanize_key( $row['key'] ),
                            $row['value'],
                            $row['key']
                        );
                    }
                }
            } catch ( \Throwable $throwable ) {
                // A partial source set remains useful and is safer than failing.
            }
        }

        return $sources;
    }

    /** Plaintext identity aliases blocked after the centrally controlled cutover. */
    private static function is_legacy_identity_meta_key( string $key ): bool {
        return in_array( strtolower( trim( $key ) ), [
            '_codela_personal_id',
            '_codela_tckn',
            'codela_personal_id',
            'codela_tckn',
            '_codela_business_id',
            '_codela_vkn',
            'codela_business_id',
            'codela_vkn',
            '_wc_other/codela/cp_personal_id',
            '_wc_other/codela/cp_business_id',
            'codela/cp_personal_id',
            'codela/cp_business_id',
			'_billing_tckn',
			'_billing_tc_number',
			'_billing_tc_kimlik_no',
			'_billing_tax_number',
			'_billing_vergi_no',
			'_billing_vergi_nosu',
			'_billing_vergi_numara',
        ], true );
    }

    /**
     * Return canonical-only buyer sources, or null when no snapshot exists.
     *
     * A malformed/unreadable snapshot returns a non-secret error marker. The
     * resolver turns that marker into a review conflict and never consults
     * legacy order meta, including administrator-defined source mappings.
     *
     * @return array<int,array{key:string,label:string,value:mixed,raw_key:string}>|null
     */
    private function collect_canonical_order_sources( $order ): ?array {
        $store = '\\Codela\\Identity\\OrderIdentityStore';
        if ( ! class_exists( $store ) ) {
            return null;
        }

        try {
            if ( ! $store::has_snapshot( $order ) ) {
                return null;
            }
        } catch ( \Throwable $throwable ) {
            return [ self::canonical_error_source( 'identity_snapshot_probe_failed' ) ];
        }

        $sources = [
            [
                'key'     => 'canonical:identity_snapshot',
                'label'   => __( 'Canonical identity snapshot', 'codela-commerce-toolkit' ),
                'value'   => '1',
                'raw_key' => 'identity_snapshot',
            ],
        ];
        $fields = [
            'additional:other:codela/cp_customer_type' => [ 'customer_type', 'codela_customer_type' ],
            'additional:other:codela/cp_personal_id'   => [ 'personal_id', 'codela_personal_id' ],
            'additional:other:codela/cp_business_id'   => [ 'business_id', 'codela_business_id' ],
            'additional:other:codela/cp_tax_office'    => [ 'tax_office', 'codela_tax_office' ],
            'additional:other:codela/cp_company_name'  => [ 'company_name', 'codela_company_name' ],
        ];

        foreach ( $fields as $token => $spec ) {
            try {
                $value = $store::read_field( $order, $spec[0] );
            } catch ( \Throwable $throwable ) {
                return [ self::canonical_error_source( 'identity_snapshot_read_failed' ) ];
            }
            if ( is_wp_error( $value ) ) {
                return [ self::canonical_error_source( $value->get_error_code() ) ];
            }
            if ( null === $value ) {
                // has_snapshot() was true, so null is an invalid reader state.
                return [ self::canonical_error_source( 'identity_snapshot_read_failed' ) ];
            }
            if ( '' !== trim( (string) $value ) ) {
                self::add_source( $sources, $token, self::humanize_key( $spec[1] ), $value, $spec[1] );
            }
        }

        return $sources;
    }

    /**
     * @return array{key:string,label:string,value:string,raw_key:string}
     */
    private static function canonical_error_source( string $error_code ): array {
        return [
            'key'     => 'canonical:identity_error',
            'label'   => __( 'Canonical identity snapshot unavailable', 'codela-commerce-toolkit' ),
            'value'   => sanitize_key( $error_code ) ?: 'identity_snapshot_read_failed',
            'raw_key' => 'identity_snapshot',
        ];
    }

    /**
     * @param mixed                                $checkout
     * @param array                                $posted
     * @param array<string,array<int,string>>       $mappings
     * @return array<int,array{key:string,label:string,value:mixed,raw_key:string}>
     */
    private function collect_checkout_sources( $checkout, array $posted, array $mappings ): array {
        $sources = [];

        if ( is_object( $checkout ) && is_callable( [ $checkout, 'get_meta_data' ] ) ) {
            $sources = $this->collect_order_sources( $checkout );
            if (
                self::has_source_token( $sources, 'canonical:identity_snapshot' )
                || self::has_source_token( $sources, 'canonical:identity_error' )
            ) {
                // A persisted canonical snapshot is authoritative even when a
                // checkout-like object also exposes posted/default values.
                return $sources;
            }
        }

        $allow_legacy_identity = ! function_exists( 'codela_identity_legacy_reader_enabled' )
            || codela_identity_legacy_reader_enabled();
        $identity_tokens = [];
        if ( ! $allow_legacy_identity ) {
            foreach ( [ 'personal_tax_id', 'company_tax_number' ] as $identity_field ) {
                $definition = self::field_schema()[ $identity_field ] ?? [];
                $identity_tokens = array_merge(
                    $identity_tokens,
                    (array) ( $definition['automatic_sources'] ?? [] ),
                    (array) ( $mappings[ $identity_field ] ?? [] )
                );
            }
            $identity_tokens = array_values( array_unique( array_filter( array_map( [ self::class, 'sanitize_source_token' ], $identity_tokens ) ) ) );

            // A checkout-like object may expose persisted/default values before
            // the explicit POST payload is merged. After cutover, those stored
            // plaintext values (including administrator-mapped custom meta) are
            // not valid identity sources. Explicit values in the current POST
            // are added immediately below and remain eligible for validation.
            $sources = array_values( array_filter(
                $sources,
                static function ( array $source ) use ( $identity_tokens ): bool {
                    return ! in_array( (string) ( $source['key'] ?? '' ), $identity_tokens, true );
                }
            ) );
        }

        $this->add_posted_sources( $sources, $posted );

        if ( is_object( $checkout ) && is_callable( [ $checkout, 'get_value' ] ) ) {
            $lookup_tokens = [];
            foreach ( self::field_schema() as $definition ) {
                foreach ( (array) ( $definition['automatic_sources'] ?? [] ) as $token ) {
                    $lookup_tokens[] = $token;
                }
            }
            foreach ( $mappings as $tokens ) {
                $lookup_tokens = array_merge( $lookup_tokens, $tokens );
            }

            $lookup_tokens = array_values( array_unique( $lookup_tokens ) );

            try {
                if ( ! self::has_source_token( $sources, 'core:billing_company' )
                    && ( $allow_legacy_identity || ! in_array( 'core:billing_company', $identity_tokens, true ) ) ) {
                    self::add_source(
                        $sources,
                        'core:billing_company',
                        __( 'Billing company', 'codela-commerce-toolkit' ),
                        $checkout->get_value( 'billing_company' ),
                        'billing_company'
                    );
                }

                foreach ( $lookup_tokens as $token ) {
                    if ( ! $allow_legacy_identity && in_array( $token, $identity_tokens, true ) ) {
                        // Do not hydrate sensitive targets from WC_Checkout
                        // defaults/usermeta after the legacy reader is disabled.
                        continue;
                    }
                    if ( self::has_source_token( $sources, $token ) ) {
                        continue;
                    }
                    if ( 0 === strpos( $token, 'meta:' ) ) {
                        $key = substr( $token, 5 );
                        self::add_source(
                            $sources,
                            $token,
                            self::humanize_key( $key ),
                            $checkout->get_value( $key ),
                            $key
                        );
                    } elseif ( preg_match( '/\Aadditional:(billing|shipping|other):(.+)\z/D', $token, $matches ) ) {
                        self::add_source(
                            $sources,
                            $token,
                            self::additional_field_label( $matches[1], self::humanize_key( $matches[2] ) ),
                            $checkout->get_value( $matches[2] ),
                            $matches[2]
                        );
                    }
                }
            } catch ( \Throwable $throwable ) {
                // Posted sources remain authoritative input candidates.
            }
        }

        return $sources;
    }

    /**
     * @param array<int,array{key:string,label:string,value:mixed,raw_key:string}> $sources
     */
    private function add_posted_sources( array &$sources, array $posted ): void {
        if ( array_key_exists( 'billing_company', $posted ) ) {
            self::add_source(
                $sources,
                'core:billing_company',
                __( 'Billing company', 'codela-commerce-toolkit' ),
                $posted['billing_company'],
                'billing_company'
            );
        }

        foreach ( $posted as $key => $value ) {
            if ( ! is_string( $key ) || is_array( $value ) || is_object( $value ) || 'billing_company' === $key ) {
                continue;
            }

            $additional = self::additional_meta_source( $key );
            if ( null !== $additional ) {
                self::add_source(
                    $sources,
                    $additional['token'],
                    self::additional_field_label( $additional['group'], self::humanize_key( $additional['field'] ) ),
                    $value,
                    $additional['field']
                );
            } elseif ( self::is_additional_field_id( $key ) ) {
                self::add_source(
                    $sources,
                    'additional:other:' . $key,
                    self::additional_field_label( 'other', self::humanize_key( $key ) ),
                    $value,
                    $key
                );
            } else {
                self::add_source(
                    $sources,
                    'meta:' . $key,
                    self::humanize_key( $key ),
                    $value,
                    $key
                );
                if (
                    '_' !== substr( $key, 0, 1 )
                    && preg_match( '/\A(?:billing|shipping|codela)_/i', $key )
                ) {
                    self::add_source(
                        $sources,
                        'meta:_' . $key,
                        self::humanize_key( $key ),
                        $value,
                        '_' . $key
                    );
                }
            }
        }

        $group_payloads = [
            'billing'          => [ 'billing', 'billing_address' ],
            'shipping'         => [ 'shipping', 'shipping_address' ],
            'other'            => [ 'additional', 'additional_fields', 'other' ],
        ];

        foreach ( $group_payloads as $group => $payload_keys ) {
            foreach ( $payload_keys as $payload_key ) {
                if ( empty( $posted[ $payload_key ] ) || ! is_array( $posted[ $payload_key ] ) ) {
                    continue;
                }

                foreach ( $posted[ $payload_key ] as $key => $value ) {
                    if ( ! is_string( $key ) || is_array( $value ) || is_object( $value ) ) {
                        continue;
                    }

                    if ( 'billing' === $group && in_array( $key, [ 'company', 'billing_company' ], true ) ) {
                        self::add_source(
                            $sources,
                            'core:billing_company',
                            __( 'Billing company', 'codela-commerce-toolkit' ),
                            $value,
                            'billing_company'
                        );
                        continue;
                    }

                    if ( self::is_additional_field_id( $key ) ) {
                        self::add_source(
                            $sources,
                            'additional:' . $group . ':' . $key,
                            self::additional_field_label( $group, self::humanize_key( $key ) ),
                            $value,
                            $key
                        );
                    }
                }
            }
        }
    }

    /**
     * Returns WooCommerce's official checkout-fields service when available.
     *
     * @return object|null
     */
    private function checkout_fields_service() {
        $package_class = '\\Automattic\\WooCommerce\\Blocks\\Package';
        $service_class = '\\Automattic\\WooCommerce\\Blocks\\Domain\\Services\\CheckoutFields';

        if ( ! class_exists( $package_class ) || ! class_exists( $service_class ) ) {
            return null;
        }

        try {
            $container = $package_class::container();
            if ( ! is_object( $container ) || ! is_callable( [ $container, 'get' ] ) ) {
                return null;
            }

            $service = $container->get( $service_class );
            return is_object( $service ) ? $service : null;
        } catch ( \Throwable $throwable ) {
            return null;
        }
    }

    /**
     * @param array<int,array{key:string,label:string,value:mixed,raw_key:string}> $sources
     * @param mixed                                                               $value
     */
    private static function add_source(
        array &$sources,
        string $token,
        string $label,
        $value,
        string $raw_key
    ): void {
        $token = self::sanitize_source_token( $token );
        if ( '' === $token || ! is_scalar( $value ) ) {
            return;
        }

        $raw_string = self::scalar_to_string( $value );
        $label      = self::safe_label( $label, self::source_label( $token, $raw_key ) );

        foreach ( $sources as &$source ) {
            if (
                $token === $source['key']
                && $raw_string === self::scalar_to_string( $source['value'] )
            ) {
                if ( '' === $source['label'] && '' !== $label ) {
                    $source['label'] = $label;
                }
                unset( $source );
                return;
            }
        }
        unset( $source );

        $sources[] = [
            'key'     => $token,
            'label'   => $label,
            'value'   => $value,
            'raw_key' => $raw_key,
        ];
    }

    /**
     * @param array<int,array{key:string,label:string,value:mixed,raw_key:string}> $sources
     */
    private static function has_source_token( array $sources, string $token ): bool {
        foreach ( $sources as $source ) {
            if ( $token === (string) ( $source['key'] ?? '' ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param mixed $meta
     * @return array{key:string,value:mixed}|null
     */
    private static function meta_row( $meta ): ?array {
        $data = null;

        if ( is_object( $meta ) && is_callable( [ $meta, 'get_data' ] ) ) {
            $data = $meta->get_data();
        } elseif ( is_array( $meta ) ) {
            $data = $meta;
        } elseif ( is_object( $meta ) && isset( $meta->key ) ) {
            $data = [
                'key'   => $meta->key,
                'value' => $meta->value ?? null,
            ];
        }

        if ( ! is_array( $data ) || ! isset( $data['key'] ) || ! is_scalar( $data['key'] ) ) {
            return null;
        }

        $key = (string) $data['key'];
        if ( ! is_scalar( $data['value'] ?? null ) ) {
            return null;
        }

        return [
            'key'   => $key,
            'value' => $data['value'],
        ];
    }

    /**
     * Converts a WooCommerce additional-field meta key to a safe source token.
     *
     * @return array{token:string,group:string,field:string}|null
     */
    private static function additional_meta_source( string $meta_key ): ?array {
        $prefixes = [
            '_wc_billing/'    => 'billing',
            '_wc_shipping/'   => 'shipping',
            '_wc_other/'      => 'other',
            '_wc_additional/' => 'other',
        ];

        foreach ( $prefixes as $prefix => $group ) {
            if ( 0 !== strpos( $meta_key, $prefix ) ) {
                continue;
            }

            $field = substr( $meta_key, strlen( $prefix ) );
            if ( ! self::is_additional_field_id( $field ) ) {
                return null;
            }

            $token = self::sanitize_source_token( 'additional:' . $group . ':' . $field );
            if ( '' === $token ) {
                return null;
            }

            return [
                'token' => $token,
                'group' => $group,
                'field' => $field,
            ];
        }

        return null;
    }

    /**
     * @param array{key:string,label:string,value:mixed,raw_key:string} $source
     * @return array<int,string>
     */
    private static function automatic_fields_for_source( array $source ): array {
        $token   = (string) ( $source['key'] ?? '' );
        $matches = [];

        // Shipping fields can belong to a different recipient. They remain
        // discoverable for an explicit administrator choice, but are never
        // treated as the contractual buyer automatically.
        if (
            0 === strpos( $token, 'additional:shipping:' )
            || 0 === strpos( $token, 'meta:_shipping_' )
            || 0 === strpos( $token, 'meta:shipping_' )
        ) {
            return [];
        }

        foreach ( self::field_schema() as $field => $definition ) {
            if ( in_array( $token, (array) ( $definition['automatic_sources'] ?? [] ), true ) ) {
                $matches[] = $field;
            }
        }

        if ( [] !== $matches ) {
            return array_values( array_unique( $matches ) );
        }

        $semantic_keys = self::semantic_keys_for_source( $source );
        $aliases       = self::automatic_aliases();

        foreach ( $aliases as $field => $field_aliases ) {
            if ( [] !== array_intersect( $semantic_keys, $field_aliases ) ) {
                $matches[] = $field;
            }
        }

        return array_values( array_unique( $matches ) );
    }

    /**
     * Exact, conservative aliases only. Ambiguous names remain discoverable for
     * manual mapping and are deliberately absent from this list.
     *
     * @return array<string,array<int,string>>
     */
    private static function automatic_aliases(): array {
        return [
            'customer_type' => [
                'customer_type',
                'buyer_type',
                'invoice_customer_type',
                'musteri_tipi',
                'is_corporate',
            ],
            'personal_tax_id' => [
                'tckn',
                'tc_number',
                'tc_kimlik_no',
                'tc_kimlik_numarasi',
                'personal_tax_id',
                'national_id_number',
                'national_identity_number',
            ],
            'company_tax_number' => [
                'vkn',
                'vergi_no',
                'vergi_nosu',
                'vergi_numara',
                'vergi_numarasi',
                'company_tax_number',
                'company_tax_id',
                'business_tax_number',
                'business_tax_id',
            ],
            'company_tax_office' => [
                'tax_office',
                'company_tax_office',
                'vergi_dairesi',
            ],
            'company_name' => [
                'company_name',
                'legal_company_name',
                'business_legal_name',
                'trade_name',
                'ticari_unvan',
                'sirket_unvani',
            ],
        ];
    }

    /**
     * @param array{key:string,label:string,value:mixed,raw_key:string} $source
     * @return array<int,string>
     */
    private static function semantic_keys_for_source( array $source ): array {
        $raw_key = (string) ( $source['raw_key'] ?? '' );
        if ( '' === $raw_key ) {
            $token = (string) ( $source['key'] ?? '' );
            if ( 0 === strpos( $token, 'meta:' ) ) {
                $raw_key = substr( $token, 5 );
            } elseif ( preg_match( '/\Aadditional:(?:billing|shipping|other):(.+)\z/D', $token, $matches ) ) {
                $raw_key = $matches[1];
            } elseif ( 'core:billing_company' === $token ) {
                $raw_key = 'billing_company';
            }
        }

        $leaf = self::source_leaf( $raw_key );
        $key  = self::normalize_semantic_key( $leaf );
        if ( '' === $key ) {
            return [];
        }

        $keys     = [ $key ];
        $prefixes = [
            'billing_',
            'shipping_',
            'invoice_',
            'order_',
            'checkout_',
            'customer_',
            'buyer_',
            'user_',
        ];

        $candidate = $key;
        for ( $depth = 0; $depth < 3; $depth++ ) {
            $stripped = false;
            foreach ( $prefixes as $prefix ) {
                if ( 0 === strpos( $candidate, $prefix ) && strlen( $candidate ) > strlen( $prefix ) ) {
                    $candidate = substr( $candidate, strlen( $prefix ) );
                    $keys[]    = $candidate;
                    $stripped  = true;
                    break;
                }
            }
            if ( ! $stripped ) {
                break;
            }
        }

        return array_values( array_unique( $keys ) );
    }

    private static function normalize_field_value(
        string $field,
        string $value,
        string $raw_key,
        string $source_token,
        bool $manual_mapping
    ): ?string {
        switch ( $field ) {
            case 'customer_type':
                return self::normalize_customer_type( $value, $raw_key, $source_token );
            case 'personal_tax_id':
                return self::normalize_personal_tax_id( $value, $manual_mapping );
            case 'company_tax_number':
                return self::normalize_company_tax_number( $value, $manual_mapping );
            case 'company_tax_office':
                return self::normalize_named_value( $value, 160 );
            case 'company_name':
                return self::normalize_named_value( $value, 200 );
            default:
                return null;
        }
    }

    private static function normalize_customer_type(
        string $value,
        string $raw_key,
        string $source_token
    ): ?string {
        $normalized = self::normalize_semantic_key( $value );
        $leaf       = self::normalize_semantic_key( self::source_leaf( $raw_key ) );

        if ( '' === $leaf ) {
            if ( preg_match( '/\Aadditional:(?:billing|shipping|other):(.+)\z/D', $source_token, $matches ) ) {
                $leaf = self::normalize_semantic_key( self::source_leaf( $matches[1] ) );
            } elseif ( 0 === strpos( $source_token, 'meta:' ) ) {
                $leaf = self::normalize_semantic_key( self::source_leaf( substr( $source_token, 5 ) ) );
            }
        }

        if ( 1 === preg_match( '/(?:^|_)is_corporate\z/D', $leaf ) ) {
            if ( in_array( $normalized, [ '1', 'yes', 'true', 'on', 'evet' ], true ) ) {
                return 'company';
            }
            if ( in_array( $normalized, [ '0', 'no', 'false', 'off', 'hayir' ], true ) ) {
                return 'individual';
            }
        }

        $individual_aliases = [
            'individual',
            'person',
            'personal',
            'consumer',
            'natural_person',
            'real_person',
            'private_person',
            'bireysel',
            'sahis',
            'gercek_kisi',
        ];
        $company_aliases = [
            'company',
            'corporate',
            'business',
            'organization',
            'legal_entity',
            'business_customer',
            'kurumsal',
            'kurum',
            'sirket',
            'tuzel_kisi',
        ];

        if ( in_array( $normalized, $individual_aliases, true ) ) {
            return 'individual';
        }
        if ( in_array( $normalized, $company_aliases, true ) ) {
            return 'company';
        }

        return null;
    }

    private static function normalize_personal_tax_id( string $value, bool $manual_mapping ): ?string {
        if ( self::is_placeholder_value( $value ) ) {
            return null;
        }

        $identifier = self::sanitize_identifier( $value, 32 );
        if ( null === $identifier ) {
            return null;
        }
        if ( $manual_mapping ) {
            return strlen( $identifier ) >= 5 ? $identifier : null;
        }

        // This validates the public TCKN check digits only; it does not assert
        // that the number belongs to a specific real person. A manually
        // selected source may intentionally contain a foreign identity format.
        return self::has_valid_tckn_checksum( $identifier ) ? $identifier : null;
    }

    private static function normalize_company_tax_number( string $value, bool $manual_mapping ): ?string {
        if ( self::is_placeholder_value( $value ) ) {
            return null;
        }

        $identifier = self::sanitize_identifier( $value, 32 );
        if ( null === $identifier ) {
            return null;
        }
        if ( $manual_mapping ) {
            return strlen( $identifier ) >= 5 ? $identifier : null;
        }

        // This validates the VKN check digit only; it does not query or assert
        // an active taxpayer registration.
        return self::has_valid_vkn_checksum( $identifier ) ? $identifier : null;
    }

    private static function has_valid_tckn_checksum( string $identifier ): bool {
        if ( 1 !== preg_match( '/\A[1-9][0-9]{10}\z/D', $identifier ) ) {
            return false;
        }

        $digits    = array_map( 'intval', str_split( $identifier ) );
        $odd_sum   = $digits[0] + $digits[2] + $digits[4] + $digits[6] + $digits[8];
        $even_sum  = $digits[1] + $digits[3] + $digits[5] + $digits[7];
        $digit_ten = ( ( $odd_sum * 7 ) - $even_sum ) % 10;
        if ( $digit_ten < 0 ) {
            $digit_ten += 10;
        }

        return $digit_ten === $digits[9]
            && array_sum( array_slice( $digits, 0, 10 ) ) % 10 === $digits[10];
    }

    private static function has_valid_vkn_checksum( string $identifier ): bool {
        if ( 1 !== preg_match( '/\A[0-9]{10}\z/D', $identifier ) ) {
            return false;
        }

        $digits = array_map( 'intval', str_split( $identifier ) );
        $sum    = 0;
        for ( $index = 0; $index < 9; $index++ ) {
            $value        = ( $digits[ $index ] + 9 - $index ) % 10;
            $contribution = ( $value * ( 2 ** ( 9 - $index ) ) ) % 9;
            if ( 0 !== $value && 0 === $contribution ) {
                $contribution = 9;
            }
            $sum += $contribution;
        }

        return ( 10 - ( $sum % 10 ) ) % 10 === $digits[9];
    }

    private static function normalize_named_value( string $value, int $max_length ): ?string {
        if ( self::is_placeholder_value( $value ) ) {
            return null;
        }

        $value = self::sanitize_text( $value, $max_length );
        return strlen( $value ) >= 2 ? $value : null;
    }

    private static function is_placeholder_value( string $value ): bool {
        $normalized = self::normalize_semantic_key( $value );
        return '' === $normalized
            || in_array(
                $normalized,
                [ '0', 'na', 'n_a', 'none', 'null', 'not_applicable', 'unknown', 'yok', 'belirtilmedi' ],
                true
            );
    }

    private static function sanitize_identifier( string $value, int $max_length ): ?string {
        $value = self::sanitize_text( $value, $max_length * 2 );
        $value = preg_replace( '/[^A-Za-z0-9]/', '', $value );
        $value = is_string( $value ) ? strtoupper( $value ) : '';
        $value = self::truncate( $value, $max_length );

        return '' !== $value ? $value : null;
    }

    private static function sanitize_text( string $value, int $max_length ): string {
        // Values reach the resolver after their request boundary or through
        // WooCommerce CRUD, so unslashing here would corrupt legitimate
        // persisted values such as company names containing a backslash.
        $value = sanitize_text_field( $value );

        $value = preg_replace( '/\s+/u', ' ', $value );
        $value = is_string( $value ) ? trim( $value ) : '';

        return self::truncate( $value, $max_length );
    }

    /**
     * @param mixed $token
     */
    private static function sanitize_source_token( $token ): string {
        if ( ! is_scalar( $token ) ) {
            return '';
        }

        $token = trim( (string) $token );
        if ( 'core:billing_company' === $token ) {
            return $token;
        }

        if ( 0 === strpos( $token, 'meta:' ) ) {
            $key = substr( $token, 5 );
            if (
                '' === $key
                || strlen( $key ) > 191
                || false !== strpos( $key, '..' )
                || ! preg_match( '/\A[A-Za-z0-9_][A-Za-z0-9_.\/-]*\z/D', $key )
            ) {
                return '';
            }

            return 'meta:' . $key;
        }

        if ( preg_match( '/\Aadditional:(billing|shipping|other):(.+)\z/D', $token, $matches ) ) {
            if ( ! self::is_additional_field_id( $matches[2] ) ) {
                return '';
            }

            return 'additional:' . $matches[1] . ':' . $matches[2];
        }

        return '';
    }

    private static function is_additional_field_id( string $field_id ): bool {
        return (
            strlen( $field_id ) <= 191
            && false === strpos( $field_id, '..' )
            && 1 === preg_match(
                '/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,63}\/[A-Za-z0-9][A-Za-z0-9_.-]{0,126}\z/D',
                $field_id
            )
        );
    }

    private static function source_leaf( string $key ): string {
        $key = trim( $key );
        if ( false !== strpos( $key, '/' ) ) {
            $parts = explode( '/', $key );
            $key   = (string) end( $parts );
        }

        return ltrim( $key, '_' );
    }

    private static function normalize_semantic_key( string $value ): string {
        $value = trim( $value );
        if ( function_exists( 'remove_accents' ) ) {
            $value = remove_accents( $value );
        } else {
            $value = strtr(
                $value,
                [
                    'Ç' => 'C',
                    'Ğ' => 'G',
                    'İ' => 'I',
                    'Ö' => 'O',
                    'Ş' => 'S',
                    'Ü' => 'U',
                    'ç' => 'c',
                    'ğ' => 'g',
                    'ı' => 'i',
                    'ö' => 'o',
                    'ş' => 's',
                    'ü' => 'u',
                ]
            );
        }

        $value = strtolower( $value );
        $value = preg_replace( '/[^a-z0-9]+/', '_', $value );
        return is_string( $value ) ? trim( $value, '_' ) : '';
    }

    /**
     * @param mixed $value
     */
    private static function scalar_to_string( $value ): string {
        if ( is_bool( $value ) ) {
            return $value ? '1' : '0';
        }
        if ( ! is_scalar( $value ) ) {
            return '';
        }

        return (string) $value;
    }

    /**
     * @param array<int,array{key:string}> $candidates
     * @return array<int,string>
     */
    private static function source_keys_from_candidates( array $candidates ): array {
        $keys = [];
        foreach ( $candidates as $candidate ) {
            $key = (string) ( $candidate['key'] ?? '' );
            if ( '' !== $key && ! in_array( $key, $keys, true ) ) {
                $keys[] = $key;
            }
        }
        return $keys;
    }

    private static function source_label( string $token, string $raw_key ): string {
        if ( 'core:billing_company' === $token ) {
            return __( 'Billing company', 'codela-commerce-toolkit' );
        }

        if ( preg_match( '/\Aadditional:(billing|shipping|other):(.+)\z/D', $token, $matches ) ) {
            return self::additional_field_label(
                $matches[1],
                self::humanize_key( '' !== $raw_key ? $raw_key : $matches[2] )
            );
        }

        if ( 0 === strpos( $token, 'meta:' ) ) {
            return self::humanize_key( '' !== $raw_key ? $raw_key : substr( $token, 5 ) );
        }

        return __( 'Checkout field', 'codela-commerce-toolkit' );
    }

    private static function additional_field_label( string $group, string $label ): string {
        $group_labels = [
            'billing'  => __( 'Billing', 'codela-commerce-toolkit' ),
            'shipping' => __( 'Shipping', 'codela-commerce-toolkit' ),
            'other'    => __( 'Additional', 'codela-commerce-toolkit' ),
        ];

        return sprintf(
            /* translators: 1: checkout field group, 2: field label. */
            __( '%1$s: %2$s', 'codela-commerce-toolkit' ),
            $group_labels[ $group ] ?? __( 'Additional', 'codela-commerce-toolkit' ),
            self::safe_label( $label, __( 'Checkout field', 'codela-commerce-toolkit' ) )
        );
    }

    /**
     * @param mixed $label
     */
    private static function safe_label( $label, string $fallback ): string {
        if ( ! is_scalar( $label ) ) {
            return $fallback;
        }

        $label = self::sanitize_text( (string) $label, 160 );
        return '' !== $label ? $label : $fallback;
    }

    private static function humanize_key( string $key ): string {
        $leaf = self::source_leaf( $key );
        $leaf = preg_replace( '/[-_.]+/', ' ', $leaf );
        $leaf = is_string( $leaf ) ? trim( $leaf ) : '';
        if ( '' === $leaf ) {
            return __( 'Checkout field', 'codela-commerce-toolkit' );
        }

        return self::truncate( ucwords( $leaf ), 160 );
    }

    private static function customer_type_label( string $type ): string {
        if ( 'individual' === $type ) {
            return __( 'Individual', 'codela-commerce-toolkit' );
        }
        if ( 'company' === $type ) {
            return __( 'Company', 'codela-commerce-toolkit' );
        }

        return __( 'Unknown', 'codela-commerce-toolkit' );
    }

    private static function truncate( string $value, int $max_length ): string {
        if ( function_exists( 'mb_substr' ) ) {
            return mb_substr( $value, 0, $max_length );
        }

        return substr( $value, 0, $max_length );
    }

}
