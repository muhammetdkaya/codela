<?php
/**
 * Read-only discovery and opt-in import adapter for a supported legacy
 * contract archive profile.
 *
 * The adapter deliberately does not register hooks and does not write Codela's
 * canonical contract meta. A caller must explicitly invoke import_batch() and
 * provide an idempotent ingest callback.
 *
 * @package Codela\Modules\Kvkk
 */

namespace Codela\Modules\Kvkk\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( class_exists( __NAMESPACE__ . '\\LegacyContractAdapter', false ) ) {
    return;
}

final class LegacyContractAdapter {

    public const ID             = 'legacy-contract-archive';
    public const SCHEMA_VERSION = 1;
    public const CURSOR_VERSION = 1;

    private const DEFAULT_BATCH_SIZE = 20;
    private const MAX_BATCH_SIZE     = 100;
    private const MAX_SNAPSHOT_BYTES = 524288;
    // Discovery must fail closed under the same bounds enforced again by
    // ContractPdfService immediately before an artifact is copied.
    private const MIN_PDF_BYTES      = 256;
    private const MAX_PDF_BYTES      = 33554432;
    private const PDF_EOF_SCAN_BYTES = 2048;
    private const PDF_RESOLVER_VERSION = 2;
    private const MAX_UPLOAD_ROOT_ENTRIES = 512;
    private const MAX_UPLOAD_DIRECTORIES  = 128;

    /**
     * Brand-neutral contract data shape retained on historical orders.
     *
     * Detection relies only on the stored agreement fields. It never relies
     * on a former plugin name, package path, version key, or upload directory.
     */
    private const SOURCE_SCHEMA = [
        'first'  => [
            'snapshot_meta_key' => '_billing_satis_sozlesme',
            'pdf_meta_key'      => 'birinci_sozlesme_dosya',
            'title_option_key'  => 'birinci_sozlesme_link_ismi',
        ],
        'second' => [
            'snapshot_meta_key' => '_billing_mesafeli_sozlesme',
            'pdf_meta_key'      => 'ikinci_sozlesme_dosya',
            'title_option_key'  => 'ikinci_sozlesme_link_ismi',
        ],
    ];

    /**
     * Per-request cache for bounded, non-recursive PDF directory discovery.
     *
     * @var array<string,array{status:string,directories:array<int,string>}>
     */
    private $upload_directory_cache = [];

    /**
     * @var callable|null
     */
    private $ingestor;

    /**
     * @var callable|null
     */
    private $idempotency_lookup;

    /**
     * The ingestor receives (array $document, WC_Order $order, array $context).
     *
     * It must persist by document.idempotency_key without overwriting an
     * existing document. It may return true, a status string, a result array,
     * or WP_Error.
     *
     * The lookup receives (string $idempotency_key, array $document,
     * WC_Order $order) and returns true when that source document was already
     * imported.
     */
    public function __construct( ?callable $ingestor = null, ?callable $idempotency_lookup = null ) {
        $this->ingestor           = $ingestor;
        $this->idempotency_lookup = $idempotency_lookup;
    }

    public function get_id(): string {
        return self::ID;
    }

    public function is_enabled( array $settings ): bool {
        return ! empty( $settings['enabled'] );
    }

    /**
     * Detect legacy data without changing the database or filesystem.
     *
     * @return array|\WP_Error
     */
    public function detect( array $args = [] ) {
        $sample_limit = max( 1, min( 10, absint( $args['sample_limit'] ?? 3 ) ) );
        $query        = $this->query_candidate_orders( 1, $sample_limit );
        if ( is_wp_error( $query ) ) {
            return $query;
        }

        $options      = $this->legacy_option_state();
        $order_count  = (int) $query['total'];
        $titles       = $options['titles'];
        $title_sources = [];

        foreach ( array_keys( self::SOURCE_SCHEMA ) as $slot ) {
            $title_sources[ $slot ] = '' !== (string) ( $titles[ $slot ] ?? '' )
                ? 'current_site_option'
                : 'unavailable';
        }

        // Prefer a heading embedded in an order snapshot over a mutable global
        // option. It is still presented as evidence for review, never as proof
        // of the legal document type.
        foreach ( $query['orders'] as $order ) {
            $scan = $this->scan_order( $order );
            if ( is_wp_error( $scan ) ) {
                continue;
            }
            foreach ( $scan['documents'] as $document ) {
                $slot = sanitize_key( (string) ( $document['source_slot'] ?? '' ) );
                if (
                    isset( $title_sources[ $slot ] )
                    && 'snapshot_heading' === (string) ( $document['title_source'] ?? '' )
                    && ! empty( $document['original_title'] )
                ) {
                    $titles[ $slot ]        = sanitize_text_field( (string) $document['original_title'] );
                    $title_sources[ $slot ] = 'snapshot_heading_sample';
                }
            }
        }

        return [
            'adapter_id'               => self::ID,
            'schema_version'           => self::SCHEMA_VERSION,
            'legacy_options_detected'  => $options['detected'],
            'legacy_option_titles'     => $titles,
            'legacy_title_sources'     => $title_sources,
            'candidate_order_count'    => $order_count,
            'data_detected'            => $order_count > 0,
            'can_import_automatically' => $order_count > 0,
            'requires_opt_in'           => true,
            'acceptance_evidence'       => 'unknown',
            'warnings'                  => [
                'source_slot_does_not_prove_legal_document_type',
                'legacy_source_does_not_provide_verifiable_acceptance_evidence',
            ],
        ];
    }

    /**
     * Scan one order. This method never writes order meta.
     *
     * @param mixed $order_or_id WC_Order instance or order ID.
     * @return array|\WP_Error
     */
    public function scan_order( $order_or_id, array $args = [] ) {
        $order = $this->resolve_order( $order_or_id );
        if ( is_wp_error( $order ) ) {
            return $order;
        }

        $include_content       = ! empty( $args['include_content'] );
        $include_private_paths = ! empty( $args['include_private_paths'] );
        $slot_types            = $this->normalize_slot_types( (array) ( $args['slot_types'] ?? [] ) );
        $documents             = [];
        $signals               = [];

        foreach ( self::SOURCE_SCHEMA as $slot => $source ) {
            $snapshot_exists = $this->order_meta_exists( $order, $source['snapshot_meta_key'] );
            $pdf_meta_exists = $this->order_meta_exists( $order, $source['pdf_meta_key'] );
            $snapshot        = (string) $order->get_meta( $source['snapshot_meta_key'], true );
            $pdf_reference   = (string) $order->get_meta( $source['pdf_meta_key'], true );

            if ( ! $snapshot_exists && ! $pdf_meta_exists && '' === trim( $snapshot ) && '' === trim( $pdf_reference ) ) {
                continue;
            }

            $signals[] = $slot;
            $document  = $this->build_source_document(
                $order,
                $slot,
                $source,
                $snapshot,
                $pdf_reference,
                $slot_types[ $slot ] ?? 'unknown',
                $include_content,
                $include_private_paths
            );

            $documents[] = $document;
        }

        return [
            'adapter_id'        => self::ID,
            'order_id'          => (int) $order->get_id(),
            'found'             => ! empty( $documents ),
            'source_slots_seen' => $signals,
            'documents'         => $documents,
        ];
    }

    /**
     * Return a paginated, content-safe preview. No snapshot HTML or absolute
     * filesystem path is included by default.
     *
     * @return array|\WP_Error
     */
    public function preview( array $args = [] ) {
        $page       = max( 1, absint( $args['page'] ?? 1 ) );
        $limit      = $this->normalize_batch_size( $args['limit'] ?? self::DEFAULT_BATCH_SIZE );
        $slot_types = $this->normalize_slot_types( (array) ( $args['slot_types'] ?? [] ) );
        $query      = $this->query_candidate_orders( $page, $limit );

        if ( is_wp_error( $query ) ) {
            return $query;
        }

        $rows  = [];
        $stats = [
            'orders'               => 0,
            'documents'            => 0,
            'importable_documents' => 0,
            'html_snapshots'       => 0,
            'valid_pdfs'           => 0,
            'missing_pdfs'         => 0,
            'unsafe_pdf_paths'     => 0,
        ];

        foreach ( $query['orders'] as $order ) {
            $scan = $this->scan_order(
                $order,
                [
                    'include_content'       => false,
                    'include_private_paths' => false,
                    'slot_types'            => $slot_types,
                ]
            );

            if ( is_wp_error( $scan ) ) {
                $rows[] = [
                    'order_id' => method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0,
                    'error'    => $scan->get_error_code(),
                ];
                continue;
            }

            $stats['orders']++;
            foreach ( $scan['documents'] as $document ) {
                $stats['documents']++;
                $stats['importable_documents'] += ! empty( $document['importable'] ) ? 1 : 0;
                $stats['html_snapshots']       += 'available' === $document['html']['status'] ? 1 : 0;
                $stats['valid_pdfs']           += 'valid' === $document['pdf']['status'] ? 1 : 0;
                $stats['missing_pdfs']         += in_array(
                    $document['pdf']['status'],
                    [ 'missing', 'lookup_budget_exceeded', 'unreadable' ],
                    true
                ) ? 1 : 0;
                $stats['unsafe_pdf_paths']     += in_array(
                    $document['pdf']['status'],
                    [ 'unsafe_reference', 'ambiguous_reference' ],
                    true
                ) ? 1 : 0;
            }

            $rows[] = $scan;
        }

        return [
            'adapter_id' => self::ID,
            'page'       => $page,
            'limit'      => $limit,
            'total'      => (int) $query['total'],
            'pages'      => (int) $query['pages'],
            'has_more'   => $page < (int) $query['pages'],
            'stats'      => $stats,
            'orders'     => $rows,
        ];
    }

    /**
     * Import one candidate-order page through a caller-owned canonical
     * ingestor. The adapter itself never writes Codela contract meta.
     *
     * First call: import_batch( null, [ 'confirmed' => true, ... ] )
     * Resume call: pass the returned next_cursor with the same options.
     *
     * @return array|\WP_Error
     */
    public function import_batch( ?string $cursor = null, array $options = [] ) {
        if ( array_key_exists( 'enabled', $options ) && ! $this->is_enabled( $options ) ) {
            return new \WP_Error(
                'codela_legacy_contract_adapter_disabled',
                __( 'The legacy contract archive adapter is disabled.', 'codela-commerce-toolkit' )
            );
        }

        if ( true !== ( $options['confirmed'] ?? false ) ) {
            return new \WP_Error(
                'codela_legacy_contract_import_confirmation_required',
                __( 'Legacy contract import requires explicit administrator confirmation.', 'codela-commerce-toolkit' )
            );
        }

        $ingestor = $this->resolve_ingestor( $options );
        if ( ! is_callable( $ingestor ) ) {
            return new \WP_Error(
                'codela_legacy_contract_ingestor_missing',
                __( 'No canonical contract ingestor is available for the legacy import.', 'codela-commerce-toolkit' )
            );
        }

        $batch_size = $this->normalize_batch_size( $options['batch_size'] ?? self::DEFAULT_BATCH_SIZE );
        $slot_types = $this->normalize_slot_types( (array) ( $options['slot_types'] ?? [] ) );
        $config     = [
            'adapter_id'           => self::ID,
            'schema'               => self::SCHEMA_VERSION,
            'pdf_resolver_version' => self::PDF_RESOLVER_VERSION,
            'batch_size'           => $batch_size,
            'slot_types'           => $slot_types,
        ];
        $config_hash = hash( 'sha256', (string) wp_json_encode( $config ) );

        if ( null === $cursor || '' === $cursor ) {
            $state = [
                'version'     => self::CURSOR_VERSION,
                'adapter_id'  => self::ID,
                'job_id'      => function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'codela-', true ),
                'page'        => 1,
                'config_hash' => $config_hash,
                'started_at'  => gmdate( 'c' ),
                'processed_order_ids' => [],
            ];
        } else {
            $state = $this->decode_cursor( $cursor );
            if ( is_wp_error( $state ) ) {
                return $state;
            }
            if ( ! hash_equals( (string) $state['config_hash'], $config_hash ) ) {
                return new \WP_Error(
                    'codela_legacy_contract_cursor_configuration_changed',
                    __( 'The import settings changed after the migration started. Resume with the original settings or start a new import.', 'codela-commerce-toolkit' )
                );
            }
        }

        $page          = max( 1, absint( $state['page'] ?? 1 ) );
        $processed_ids = array_values(
            array_unique(
                array_filter(
                    array_map( 'absint', (array) ( $state['processed_order_ids'] ?? [] ) )
                )
            )
        );
        $query         = $this->query_candidate_orders( 1, $batch_size, $processed_ids );
        if ( is_wp_error( $query ) ) {
            return $query;
        }
        if ( ! isset( $state['candidate_total'] ) ) {
            $state['candidate_total'] = (int) $query['total'] + count( $processed_ids );
        }

        $lookup  = $this->resolve_idempotency_lookup( $options );
        $results = [];
        $batch_order_ids = [];
        $totals  = [
            'orders_scanned'  => 0,
            'documents_seen'  => 0,
            'imported'        => 0,
            'already_imported'=> 0,
            'skipped'         => 0,
            'failed'          => 0,
        ];

        foreach ( $query['orders'] as $order ) {
            $totals['orders_scanned']++;
            $batch_order_ids[] = (int) $order->get_id();
            $scan = $this->scan_order(
                $order,
                [
                    'include_content'       => true,
                    'include_private_paths' => true,
                    'slot_types'            => $slot_types,
                ]
            );

            if ( is_wp_error( $scan ) ) {
                $totals['failed']++;
                $results[] = [
                    'order_id' => method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0,
                    'status'   => 'failed',
                    'error'    => $scan->get_error_code(),
                ];
                continue;
            }

            foreach ( $scan['documents'] as $source_document ) {
                $totals['documents_seen']++;
                $canonical = $this->canonical_import_document( $order, $source_document );
                $context   = [
                    'adapter_id'              => self::ID,
                    'job_id'                  => (string) $state['job_id'],
                    'source_pdf_path'         => (string) ( $source_document['pdf']['local_path'] ?? '' ),
                    'source_pdf_directory'    => (string) ( $source_document['pdf']['source_relative_directory'] ?? '' ),
                    'source_slot'             => (string) $source_document['source_slot'],
                    'acceptance_state'        => 'unknown',
                ];

                if ( empty( $source_document['selected_for_import'] ) ) {
                    $totals['skipped']++;
                    $results[] = [
                        'order_id'        => (int) $order->get_id(),
                        'source_slot'     => $source_document['source_slot'],
                        'idempotency_key' => $canonical['idempotency_key'],
                        'status'          => 'skipped',
                        'reason'          => 'source_slot_disabled_by_administrator',
                    ];
                    continue;
                }

                if ( empty( $source_document['importable'] ) ) {
                    $totals['skipped']++;
                    $results[] = [
                        'order_id'       => (int) $order->get_id(),
                        'source_slot'    => $source_document['source_slot'],
                        'idempotency_key'=> $canonical['idempotency_key'],
                        'status'         => 'skipped',
                        'reason'         => 'no_importable_snapshot_or_pdf',
                    ];
                    continue;
                }

                if ( is_callable( $lookup ) ) {
                    try {
                        $known = $lookup( $canonical['idempotency_key'], $canonical, $order );
                    } catch ( \Throwable $throwable ) {
                        $known = new \WP_Error(
                            'codela_legacy_contract_lookup_failed',
                            $throwable->getMessage()
                        );
                    }

                    if ( is_wp_error( $known ) ) {
                        $totals['failed']++;
                        $results[] = [
                            'order_id'       => (int) $order->get_id(),
                            'source_slot'    => $source_document['source_slot'],
                            'idempotency_key'=> $canonical['idempotency_key'],
                            'status'         => 'failed',
                            'error'          => $known->get_error_code(),
                            'message'        => $known->get_error_message(),
                        ];
                        continue;
                    }

                    if ( true === $known ) {
                        $totals['already_imported']++;
                        $results[] = [
                            'order_id'       => (int) $order->get_id(),
                            'source_slot'    => $source_document['source_slot'],
                            'idempotency_key'=> $canonical['idempotency_key'],
                            'status'         => 'already_imported',
                        ];
                        continue;
                    }
                }

                try {
                    $raw_result = $ingestor( $canonical, $order, $context );
                } catch ( \Throwable $throwable ) {
                    $raw_result = new \WP_Error(
                        'codela_legacy_contract_ingest_exception',
                        $throwable->getMessage()
                    );
                }

                $result = $this->normalize_ingest_result( $raw_result );
                $totals[ $result['status'] ]++;
                $results[] = array_merge(
                    [
                        'order_id'        => (int) $order->get_id(),
                        'source_slot'     => $source_document['source_slot'],
                        'idempotency_key' => $canonical['idempotency_key'],
                        'fingerprint'     => $canonical['fingerprint'],
                    ],
                    $result
                );
            }
        }

        $has_failures       = $totals['failed'] > 0;
        $advance_on_failure = true === ( $options['advance_on_failure'] ?? false );
        $can_advance        = ! $has_failures || $advance_on_failure;
        $remaining_after    = max( 0, (int) $query['total'] - count( $batch_order_ids ) );
        $complete           = $can_advance && 0 === $remaining_after;
        $next_cursor        = null;

        if ( ! $complete ) {
            $next_state = $state;
            if ( $can_advance ) {
                $next_state['processed_order_ids'] = array_values(
                    array_unique( array_merge( $processed_ids, $batch_order_ids ) )
                );
                $next_state['page'] = $page + 1;
            }
            $next_cursor        = $this->encode_cursor( $next_state );
        }

        $estimated_pages = max( 1, (int) ceil( (int) $state['candidate_total'] / $batch_size ) );

        return [
            'adapter_id'              => self::ID,
            'job_id'                  => (string) $state['job_id'],
            'page'                    => $page,
            'pages'                   => $estimated_pages,
            'candidate_order_count'   => (int) $state['candidate_total'],
            'complete'                => $complete,
            'retry_required'          => $has_failures && ! $advance_on_failure,
            'next_cursor'             => $next_cursor,
            'idempotency_key_contract'=> 'stable_per_site_order_source_slot',
            'idempotency_enforced_by' => is_callable( $lookup ) ? 'lookup_and_ingestor' : 'ingestor',
            'totals'                  => $totals,
            'results'                 => $results,
        ];
    }

    /**
     * @return array|\WP_Error
     */
    private function query_candidate_orders( int $page, int $limit, array $exclude = [] ) {
        if ( ! function_exists( 'wc_get_orders' ) ) {
            return new \WP_Error(
                'codela_legacy_contract_woocommerce_unavailable',
                __( 'WooCommerce order storage is not available.', 'codela-commerce-toolkit' )
            );
        }

        $source_meta_keys = [];
        foreach ( self::SOURCE_SCHEMA as $source ) {
            $source_meta_keys[] = $source['snapshot_meta_key'];
            $source_meta_keys[] = $source['pdf_meta_key'];
        }
        $source_meta_keys = array_values( array_unique( $source_meta_keys ) );

        // A separate EXISTS clause for every key creates four metadata joins.
        // On stores with a sizeable order table this can make an empty scan
        // slower than the request timeout. compare_key=IN produces one indexed
        // metadata join in both supported storage engines.
        $meta_query = [
            [
                'key'         => $source_meta_keys,
                'compare_key' => 'IN',
                'compare'     => 'EXISTS',
            ],
        ];

        $query_args = [
            'type'       => 'shop_order',
            'limit'      => $limit,
            'page'       => $page,
            'paginate'   => true,
            'return'     => 'objects',
            'orderby'    => 'ID',
            'order'      => 'ASC',
        ];
        if ( ! empty( $exclude ) ) {
            // A signed migration cursor supplies only IDs handled by earlier bounded batches.
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
            $query_args['exclude'] = array_values( array_unique( array_map( 'absint', $exclude ) ) );
        }

        $uses_hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        $legacy_query_filter = null;

        if ( $uses_hpos ) {
            // WC_Order_Query accepts meta_query natively only for HPOS.
            // One compare_key IN clause is required to discover historical provider metadata.
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            $query_args['meta_query'] = $meta_query;
        } else {
            // The CPT data store ignores WC_Order_Query meta_query. Translate
            // a private marker into WP_Query arguments for this call only.
            $query_marker = 'codela_legacy_contract_source_meta_keys';
            $query_args[ $query_marker ] = $source_meta_keys;
            $legacy_query_filter = static function ( array $wp_query_args, array $query_vars ) use ( $query_marker ): array {
                $keys = isset( $query_vars[ $query_marker ] ) && is_array( $query_vars[ $query_marker ] )
                    ? array_values( array_filter( array_map( 'sanitize_key', $query_vars[ $query_marker ] ) ) )
                    : [];

                unset( $wp_query_args[ $query_marker ] );
                if ( empty( $keys ) ) {
                    return $wp_query_args;
                }

                // One compare_key IN clause is required to discover historical provider metadata.
                // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The bounded migration scan needs this single indexed metadata clause.
                if ( empty( $wp_query_args['meta_query'] ) || ! is_array( $wp_query_args['meta_query'] ) ) {
                    $wp_query_args['meta_query'] = [];
                }
                $wp_query_args['meta_query'][] = [
                    'key'         => $keys,
                    'compare_key' => 'IN',
                    'compare'     => 'EXISTS',
                ];
                // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query

                return $wp_query_args;
            };
        }

        /**
         * Allows storage-specific query adjustments without letting this
         * adapter depend on wp_posts. Keep the returned query compatible with
         * the active WooCommerce order data store.
         */
        $query_args = apply_filters(
            'codela_kvkk_legacy_contract_candidate_order_query',
            $query_args,
            $page,
            $limit,
            $exclude
        );

        if ( null !== $legacy_query_filter ) {
            add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $legacy_query_filter, 10, 2 );
        }

        try {
            $result = wc_get_orders( $query_args );
        } catch ( \Throwable $throwable ) {
            return new \WP_Error(
                'codela_legacy_contract_order_query_failed',
                $throwable->getMessage()
            );
        } finally {
            if ( null !== $legacy_query_filter ) {
                remove_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $legacy_query_filter, 10 );
            }
        }

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        if ( is_object( $result ) && isset( $result->orders ) ) {
            return [
                'orders' => array_values( array_filter( (array) $result->orders, 'is_object' ) ),
                'total'  => absint( $result->total ?? 0 ),
                'pages'  => max( 1, absint( $result->max_num_pages ?? 1 ) ),
            ];
        }

        $orders = is_array( $result ) ? array_values( array_filter( $result, 'is_object' ) ) : [];

        return [
            'orders' => $orders,
            'total'  => count( $orders ),
            'pages'  => 1,
        ];
    }

    /**
     * @param mixed $order_or_id
     * @return object|\WP_Error
     */
    private function resolve_order( $order_or_id ) {
        $order = is_object( $order_or_id ) ? $order_or_id : null;

        if ( ! $order && function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( absint( $order_or_id ) );
        }

        if (
            ! is_object( $order )
            || ! method_exists( $order, 'get_id' )
            || ! method_exists( $order, 'get_meta' )
        ) {
            return new \WP_Error(
                'codela_legacy_contract_invalid_order',
                __( 'A valid WooCommerce order is required.', 'codela-commerce-toolkit' )
            );
        }

        return $order;
    }

    private function order_meta_exists( $order, string $meta_key ): bool {
        if ( method_exists( $order, 'meta_exists' ) ) {
            return (bool) $order->meta_exists( $meta_key );
        }

        return '' !== (string) $order->get_meta( $meta_key, true );
    }

    private function build_source_document(
        $order,
        string $slot,
        array $source,
        string $snapshot,
        string $pdf_reference,
        string $selected_type,
        bool $include_content,
        bool $include_private_paths
    ): array {
        $snapshot_bytes = strlen( $snapshot );
        $snapshot_hash  = '' !== $snapshot ? hash( 'sha256', $snapshot ) : '';
        $pdf             = $this->inspect_legacy_pdf( $pdf_reference, $include_private_paths );
        $title           = $this->resolve_source_title( $slot, $source, $snapshot, $pdf );
        $suggestion      = $this->suggest_document_type( $title );
        $selected        = 'skip' !== $selected_type;
        $mapping         = $selected && 'unknown' !== $selected_type ? $selected_type : 'unknown';
        $order_id        = (int) $order->get_id();
        $idempotency_key = sprintf(
            '%s:%d:%d:%s',
            self::ID,
            function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1,
            $order_id,
            $slot
        );

        $fingerprint = hash(
            'sha256',
            (string) wp_json_encode(
                [
                    'schema'        => self::SCHEMA_VERSION,
                    'source'        => self::ID,
                    'order_id'      => $order_id,
                    'source_slot'   => $slot,
                    'snapshot_hash' => $snapshot_hash,
                    'pdf_hash'      => (string) ( $pdf['sha256'] ?? '' ),
                ]
            )
        );

        $warnings = [
            'legacy_acceptance_evidence_unavailable',
        ];
        if ( $selected && 'unknown' === $mapping ) {
            $warnings[] = 'document_type_requires_review';
        }
        if ( $snapshot_bytes > self::MAX_SNAPSHOT_BYTES ) {
            $warnings[] = 'snapshot_exceeds_default_size_limit';
        }
        if ( ! in_array( $pdf['status'], [ 'absent', 'valid' ], true ) ) {
            $warnings[] = 'legacy_pdf_' . $pdf['status'];
        }

        $html = [
            'status' => '' !== trim( $snapshot ) ? 'available' : 'absent',
            'sha256' => $snapshot_hash,
            'bytes'  => $snapshot_bytes,
            'excerpt'=> $this->snapshot_excerpt( $snapshot ),
        ];
        if ( $include_content ) {
            // Preserve exact source bytes. The canonical renderer must sanitize
            // this untrusted legacy HTML at output time and never run shortcodes.
            $html['snapshot'] = $snapshot;
        }

        $source_importable = (
            ( 'available' === $html['status'] && $snapshot_bytes <= self::MAX_SNAPSHOT_BYTES )
            || 'valid' === $pdf['status']
        );

        return [
            'source_slot'            => $slot,
            'source_meta_keys'       => [
                'html' => $source['snapshot_meta_key'],
                'pdf'  => $source['pdf_meta_key'],
            ],
            'original_title'         => $title['selected'],
            'title_source'           => $title['source'],
            'title_is_historical'    => $title['historical'],
            'title_candidates'       => $title['candidates'],
            'document_type'          => $mapping,
            'suggested_document_type'=> $suggestion['type'],
            'suggestion_confidence'  => $suggestion['confidence'],
            'mapping_selection'      => $selected_type,
            'mapping_requires_review'=> $selected && 'unknown' === $mapping,
            'selected_for_import'    => $selected,
            'idempotency_key'        => $idempotency_key,
            'fingerprint'            => $fingerprint,
            'html'                   => $html,
            'pdf'                    => $pdf,
            'acceptance'             => [
                'status'      => 'unknown',
                'accepted_at' => null,
                'reason'      => 'legacy_source_has_no_verifiable_acceptance_record',
            ],
            'source_importable'       => $source_importable,
            'importable'              => $selected && $source_importable,
            'warnings'                => array_values( array_unique( $warnings ) ),
        ];
    }

    private function canonical_import_document( $order, array $source_document ): array {
        $pdf = $source_document['pdf'];
        unset( $pdf['local_path'], $pdf['source_relative_directory'] );

        return [
            'schema_version'  => self::SCHEMA_VERSION,
            'adapter_id'      => self::ID,
            'idempotency_key' => $source_document['idempotency_key'],
            'fingerprint'     => $source_document['fingerprint'],
            'source'          => [
                'plugin'                   => self::ID,
                'site_id'                  => function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1,
                'order_id'                 => (int) $order->get_id(),
                'source_slot'              => $source_document['source_slot'],
                'source_meta_keys'         => $source_document['source_meta_keys'],
                'original_title'           => $source_document['original_title'],
                'title_source'             => $source_document['title_source'],
                'title_is_historical'      => $source_document['title_is_historical'],
                'title_candidates'         => $source_document['title_candidates'],
            ],
            'document'        => [
                'type'                     => $source_document['document_type'],
                'suggested_type'           => $source_document['suggested_document_type'],
                'mapping_selection'        => $source_document['mapping_selection'],
                'mapping_requires_review'  => $source_document['mapping_requires_review'],
                'title'                    => $source_document['original_title'],
                'html_snapshot'            => (string) ( $source_document['html']['snapshot'] ?? '' ),
                'html_sha256'              => $source_document['html']['sha256'],
                'html_bytes'               => $source_document['html']['bytes'],
                'html_render_policy'       => 'sanitize_without_shortcodes',
                'pdf'                      => $pdf,
            ],
            'acceptance'      => [
                'status'      => 'unknown',
                'accepted_at' => null,
                'reason'      => 'legacy_source_has_no_verifiable_acceptance_record',
            ],
            'integrity'       => [
                'algorithm'   => 'sha256',
                'fingerprint' => $source_document['fingerprint'],
            ],
            'imported_at'     => gmdate( 'c' ),
            'warnings'        => $source_document['warnings'],
        ];
    }

    private function inspect_legacy_pdf( string $reference, bool $include_private_path ): array {
        $reference = trim( $reference );
        $base      = [
            'status'                  => 'absent',
            'source_reference_sha256' => '' !== $reference ? hash( 'sha256', $reference ) : '',
            'filename'                => '',
            'source_path_sha256'      => '',
            'mime_type'               => '',
            'bytes'                   => 0,
            'sha256'                  => '',
        ];

        if ( '' === $reference ) {
            return $base;
        }

        $upload_dir = wp_upload_dir( null, false, get_current_blog_id() );
        if ( ! empty( $upload_dir['error'] ) || empty( $upload_dir['basedir'] ) ) {
            $base['status'] = 'upload_directory_unavailable';
            return $base;
        }

        $real_uploads = realpath( (string) $upload_dir['basedir'] );
        if ( false === $real_uploads || ! is_dir( $real_uploads ) || ! is_readable( $real_uploads ) ) {
            $base['status'] = 'upload_directory_unavailable';
            return $base;
        }
        $real_uploads = wp_normalize_path( $real_uploads );

        $parsed = $this->parse_upload_pdf_reference( $reference, $upload_dir, $real_uploads );
        if ( 'ready' !== $parsed['status'] ) {
            $base['status'] = $parsed['status'];
            return $base;
        }

        $filename       = (string) $parsed['filename'];
        $base['filename'] = $filename;
        $resolved       = null;
        $relative_path  = (string) ( $parsed['relative_path'] ?? '' );

        if ( '' !== $relative_path ) {
            $resolved = $this->resolve_upload_pdf_candidate( $real_uploads, $relative_path );
            if ( 'unsafe_reference' === $resolved['status'] ) {
                $base['status'] = 'unsafe_reference';
                return $base;
            }
        }

        // Some historical stores retained only the basename. Search is
        // deliberately shallow, bounded, symlink-free, and unique-match only.
        if ( ! is_array( $resolved ) || 'valid' !== $resolved['status'] ) {
            $resolved = $this->find_unique_upload_pdf( $real_uploads, $filename );
        }

        if ( 'valid' !== $resolved['status'] ) {
            $base['status'] = $resolved['status'];
            return $base;
        }

        $real_file = (string) $resolved['real_path'];
        if ( ! is_readable( $real_file ) ) {
            $base['status'] = 'unreadable';
            return $base;
        }

        // Native streams are required for bounded signature/tail validation
        // without loading an untrusted legacy PDF into memory.
        $handle = @fopen( $real_file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        if ( ! is_resource( $handle ) ) {
            $base['status'] = 'unreadable';
            return $base;
        }

        $stat = @fstat( $handle );
        $size = is_array( $stat ) ? (int) ( $stat['size'] ?? 0 ) : 0;
        if ( $size < self::MIN_PDF_BYTES || $size > self::MAX_PDF_BYTES ) {
            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Closes the bounded read-only validation stream.
            $base['status'] = 'invalid_pdf_size';
            $base['bytes']  = $size;
            return $base;
        }

        $signature = (string) fread( $handle, 5 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Reads only the five-byte PDF signature.
        if ( '%PDF-' !== $signature ) {
            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Closes the bounded read-only validation stream.
            $base['status'] = 'invalid_pdf_signature';
            return $base;
        }

        $tail_offset = max( 0, $size - self::PDF_EOF_SCAN_BYTES );
        if ( 0 !== fseek( $handle, $tail_offset ) ) {
            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Closes the bounded read-only validation stream.
            $base['status'] = 'unreadable';
            return $base;
        }
        $tail = (string) stream_get_contents( $handle );
        fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Closes the bounded read-only validation stream.
        if ( false === strpos( $tail, '%%EOF' ) ) {
            $base['status'] = 'invalid_pdf_eof';
            return $base;
        }

        $hash = hash_file( 'sha256', $real_file );
        $size_after = filesize( $real_file );
        if ( false === $hash || false === $size_after || (int) $size_after !== $size ) {
            $base['status'] = 'unreadable';
            return $base;
        }

        $mime_type = 'application/pdf';
        if ( class_exists( '\finfo' ) ) {
            $finfo = new \finfo( FILEINFO_MIME_TYPE );
            $found = $finfo->file( $real_file );
            if ( is_string( $found ) && '' !== $found ) {
                $mime_type = sanitize_mime_type( $found );
            }
        }

        if ( ! in_array( $mime_type, [ 'application/pdf', 'application/x-pdf' ], true ) ) {
            $base['status']    = 'invalid_pdf_mime';
            $base['mime_type'] = $mime_type;
            return $base;
        }

        $base['status']    = 'valid';
        $base['mime_type'] = $mime_type;
        $base['bytes']     = (int) $size;
        $base['sha256']    = $hash;
        $base['source_path_sha256'] = hash( 'sha256', (string) $resolved['relative_path'] );
        if ( $include_private_path ) {
            // These values are transient ingestion context. The canonical
            // archive explicitly removes both before persistence.
            $base['local_path']                = $real_file;
            $base['source_relative_directory'] = (string) $resolved['relative_directory'];
        }

        return $base;
    }

    /**
     * Converts a stored URL/path hint to a safe uploads-relative candidate.
     *
     * HTTP(S) URLs are never fetched. Unsupported stream wrappers, traversal,
     * double encoding, and unsanitized path segments fail closed.
     */
    private function parse_upload_pdf_reference(
        string $reference,
        array $upload_dir,
        string $real_uploads
    ): array {
        if ( strlen( $reference ) > 2048 || preg_match( '/[\x00-\x1F\x7F]/u', $reference ) ) {
            return [ 'status' => 'unsafe_reference', 'filename' => '', 'relative_path' => '' ];
        }

        $windows_absolute = 1 === preg_match( '/^[a-zA-Z]:[\\\\\/]/', $reference );
        $unc_path         = 1 === preg_match( '/^(?:\\\\\\\\|\/\/)/', $reference );
        $url_scheme       = $windows_absolute ? '' : strtolower( (string) wp_parse_url( $reference, PHP_URL_SCHEME ) );

        if ( $unc_path || ( '' !== $url_scheme && ! in_array( $url_scheme, [ 'http', 'https' ], true ) ) ) {
            return [ 'status' => 'unsafe_reference', 'filename' => '', 'relative_path' => '' ];
        }

        $is_http_url = in_array( $url_scheme, [ 'http', 'https' ], true );
        $path        = $is_http_url ? wp_parse_url( $reference, PHP_URL_PATH ) : $reference;
        if ( ! is_string( $path ) || '' === trim( $path ) ) {
            return [ 'status' => 'unsafe_reference', 'filename' => '', 'relative_path' => '' ];
        }

        $path = rawurldecode( $path );
        if (
            preg_match( '/[\x00-\x1F\x7F]/u', $path )
            || false !== strpos( $path, '%' )
            || ( ! $windows_absolute && false !== strpos( $path, '\\' ) )
        ) {
            return [ 'status' => 'unsafe_reference', 'filename' => '', 'relative_path' => '' ];
        }
        $path = wp_normalize_path( $path );

        $raw_filename = wp_basename( rtrim( $path, '/' ) );
        $filename     = sanitize_file_name( $raw_filename );
        if (
            '' === $filename
            || $filename !== $raw_filename
            || 'pdf' !== strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) )
        ) {
            return [ 'status' => 'unsafe_reference', 'filename' => '', 'relative_path' => '' ];
        }

        $relative_path = '';
        if ( $is_http_url ) {
            $baseurl_path = wp_parse_url( (string) ( $upload_dir['baseurl'] ?? '' ), PHP_URL_PATH );
            $baseurl_path = is_string( $baseurl_path )
                ? rtrim( wp_normalize_path( rawurldecode( $baseurl_path ) ), '/' )
                : '';
            if (
                '' !== $baseurl_path
                && (
                    $path === $baseurl_path
                    || 0 === strpos( $path, $baseurl_path . '/' )
                )
            ) {
                $relative_path = ltrim( substr( $path, strlen( $baseurl_path ) ), '/' );
            }
        } elseif ( $windows_absolute || '/' === substr( $path, 0, 1 ) ) {
            if ( $this->path_is_within( $path, $real_uploads ) ) {
                $relative_path = ltrim( substr( $path, strlen( rtrim( $real_uploads, '/' ) ) ), '/' );
            }
        } else {
            $relative_path = ltrim( $path, '/' );
        }

        if ( '' !== $relative_path ) {
            $segments = $this->safe_upload_relative_segments( $relative_path );
            if ( false === $segments || $filename !== end( $segments ) ) {
                return [ 'status' => 'unsafe_reference', 'filename' => '', 'relative_path' => '' ];
            }
            $relative_path = implode( '/', $segments );
        }

        return [
            'status'        => 'ready',
            'filename'      => $filename,
            'relative_path' => $relative_path,
        ];
    }

    /**
     * @return array{status:string,real_path?:string,relative_path?:string,relative_directory?:string}
     */
    private function resolve_upload_pdf_candidate( string $real_uploads, string $relative_path ): array {
        $segments = $this->safe_upload_relative_segments( $relative_path );
        if ( false === $segments || empty( $segments ) ) {
            return [ 'status' => 'unsafe_reference' ];
        }
        if ( 'codela-private' === strtolower( (string) reset( $segments ) ) ) {
            return [ 'status' => 'unsafe_reference' ];
        }

        $candidate = rtrim( $real_uploads, '/' );
        foreach ( $segments as $segment ) {
            $candidate .= '/' . $segment;
            if ( is_link( $candidate ) ) {
                return [ 'status' => 'unsafe_reference' ];
            }
        }

        $real_file = realpath( $candidate );
        if ( false === $real_file ) {
            return [ 'status' => 'missing' ];
        }

        $real_file = wp_normalize_path( $real_file );
        if (
            ! is_file( $real_file )
            || ! $this->path_is_within( $real_file, $real_uploads )
            || 'pdf' !== strtolower( (string) pathinfo( $real_file, PATHINFO_EXTENSION ) )
        ) {
            return [ 'status' => 'unsafe_reference' ];
        }

        $directory_segments = array_slice( $segments, 0, -1 );
        $relative_directory = implode( '/', $directory_segments );
        $expected_directory = '' === $relative_directory
            ? $real_uploads
            : rtrim( $real_uploads, '/' ) . '/' . $relative_directory;
        $real_directory = realpath( $expected_directory );
        if (
            false === $real_directory
            || ! is_dir( $real_directory )
            || ! $this->paths_equal( wp_normalize_path( $real_directory ), wp_normalize_path( dirname( $real_file ) ) )
        ) {
            return [ 'status' => 'unsafe_reference' ];
        }

        return [
            'status'             => 'valid',
            'real_path'          => $real_file,
            'relative_path'      => implode( '/', $segments ),
            'relative_directory' => $relative_directory,
        ];
    }

    /**
     * Finds a basename only when a complete bounded scan yields one match.
     */
    private function find_unique_upload_pdf( string $real_uploads, string $filename ): array {
        $directory_state = $this->bounded_upload_directories( $real_uploads );
        if ( 'ready' !== $directory_state['status'] ) {
            return [ 'status' => $directory_state['status'] ];
        }

        $matches = [];
        foreach ( $directory_state['directories'] as $directory ) {
            $relative = '' === $directory ? $filename : $directory . '/' . $filename;
            $resolved = $this->resolve_upload_pdf_candidate( $real_uploads, $relative );
            if ( 'valid' !== $resolved['status'] ) {
                continue;
            }

            $key = wp_normalize_path( (string) $resolved['real_path'] );
            if ( '\\' === DIRECTORY_SEPARATOR ) {
                $key = strtolower( $key );
            }
            $matches[ $key ] = $resolved;
            if ( count( $matches ) > 1 ) {
                return [ 'status' => 'ambiguous_reference' ];
            }
        }

        return 1 === count( $matches )
            ? (array) reset( $matches )
            : [ 'status' => 'missing' ];
    }

    /**
     * Enumerates only uploads itself and its direct, non-symlink children.
     *
     * @return array{status:string,directories:array<int,string>}
     */
    private function bounded_upload_directories( string $real_uploads ): array {
        $cache_key = '\\' === DIRECTORY_SEPARATOR ? strtolower( $real_uploads ) : $real_uploads;
        if ( isset( $this->upload_directory_cache[ $cache_key ] ) ) {
            return $this->upload_directory_cache[ $cache_key ];
        }

        $state = [
            'status'      => 'ready',
            'directories' => [ '' ],
        ];
        $entries_seen = 0;

        try {
            $iterator = new \FilesystemIterator( $real_uploads, \FilesystemIterator::SKIP_DOTS );
            foreach ( $iterator as $file ) {
                $entries_seen++;
                if ( $entries_seen > self::MAX_UPLOAD_ROOT_ENTRIES ) {
                    $state = [ 'status' => 'lookup_budget_exceeded', 'directories' => [] ];
                    break;
                }
                if ( $file->isLink() || ! $file->isDir() ) {
                    continue;
                }

                $name = (string) $file->getFilename();
                if (
                    'codela-private' === strtolower( $name )
                    || sanitize_file_name( $name ) !== $name
                ) {
                    continue;
                }

                $state['directories'][] = $name;
                if ( count( $state['directories'] ) - 1 > self::MAX_UPLOAD_DIRECTORIES ) {
                    $state = [ 'status' => 'lookup_budget_exceeded', 'directories' => [] ];
                    break;
                }
            }
        } catch ( \UnexpectedValueException $exception ) {
            $state = [ 'status' => 'upload_directory_unavailable', 'directories' => [] ];
        }

        if ( 'ready' === $state['status'] ) {
            sort( $state['directories'], SORT_STRING );
        }
        $this->upload_directory_cache[ $cache_key ] = $state;

        return $state;
    }

    /**
     * @return array<int,string>|false
     */
    private function safe_upload_relative_segments( string $relative_path ) {
        $relative_path = trim( wp_normalize_path( $relative_path ), '/' );
        if (
            '' === $relative_path
            || false !== strpos( $relative_path, '%' )
            || preg_match( '/[\x00-\x1F\x7F]/u', $relative_path )
        ) {
            return false;
        }

        $segments = explode( '/', $relative_path );
        foreach ( $segments as $segment ) {
            if (
                '' === $segment
                || '.' === $segment
                || '..' === $segment
                || sanitize_file_name( $segment ) !== $segment
            ) {
                return false;
            }
        }

        return $segments;
    }

    private function path_is_within( string $path, string $root ): bool {
        $path = wp_normalize_path( $path );
        $root = rtrim( wp_normalize_path( $root ), '/' ) . '/';
        if ( '\\' === DIRECTORY_SEPARATOR ) {
            $path = strtolower( $path );
            $root = strtolower( $root );
        }

        return 0 === strpos( $path, $root );
    }

    private function paths_equal( string $first, string $second ): bool {
        $first  = wp_normalize_path( $first );
        $second = wp_normalize_path( $second );

        return '\\' === DIRECTORY_SEPARATOR
            ? 0 === strcasecmp( $first, $second )
            : hash_equals( $first, $second );
    }

    private function resolve_source_title( string $slot, array $source, string $snapshot, array $pdf ): array {
        $candidates = [];
        $heading    = $this->snapshot_heading( $snapshot );

        if ( '' !== $heading ) {
            $candidates[] = [
                'value'      => $heading,
                'source'     => 'snapshot_heading',
                'historical' => true,
            ];
        }

        $filename_title = $this->title_from_filename( (string) ( $pdf['filename'] ?? '' ) );
        if ( '' !== $filename_title ) {
            $candidates[] = [
                'value'      => $filename_title,
                'source'     => 'pdf_filename',
                'historical' => true,
            ];
        }

        $option_title = sanitize_text_field( (string) get_option( $source['title_option_key'], '' ) );
        if ( '' !== $option_title ) {
            $candidates[] = [
                'value'      => $option_title,
                'source'     => 'current_site_option',
                'historical' => false,
            ];
        }

        $fallback = 'first' === $slot
            ? __( 'First legacy contract', 'codela-commerce-toolkit' )
            : __( 'Second legacy contract', 'codela-commerce-toolkit' );
        $candidates[] = [
            'value'      => $fallback,
            'source'     => 'adapter_fallback',
            'historical' => false,
        ];

        $selected = $candidates[0];

        return [
            'selected'   => $selected['value'],
            'source'     => $selected['source'],
            'historical' => $selected['historical'],
            'candidates' => $candidates,
        ];
    }

    private function snapshot_heading( string $snapshot ): string {
        if ( '' === trim( $snapshot ) ) {
            return '';
        }

        if ( preg_match( '/<h[1-4][^>]*>(.*?)<\/h[1-4]>/is', $snapshot, $match ) ) {
            $heading = $this->clean_title_text( (string) $match[1] );
            if ( '' !== $heading ) {
                return $heading;
            }
        }

        $plain = html_entity_decode( wp_strip_all_tags( $snapshot ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $lines = preg_split( '/\R/u', $plain );
        foreach ( (array) $lines as $line ) {
            $line = $this->clean_title_text( (string) $line );
            if ( '' !== $line && $this->string_length( $line ) <= 160 ) {
                return $line;
            }
        }

        return '';
    }

    private function title_from_filename( string $filename ): string {
        if ( '' === $filename ) {
            return '';
        }

        $name = (string) pathinfo( $filename, PATHINFO_FILENAME );
        $name = preg_replace( '/-contract-\d+-[a-f0-9-]+$/i', '', $name );
        $name = preg_replace( '/[-_]+/u', ' ', (string) $name );

        return $this->clean_title_text( (string) $name );
    }

    private function clean_title_text( string $text ): string {
        $text = sanitize_text_field( wp_strip_all_tags( $text ) );
        $text = preg_replace( '/\s+/u', ' ', $text );
        $text = trim( (string) $text );

        if ( $this->string_length( $text ) > 160 ) {
            return '';
        }

        return $text;
    }

    private function suggest_document_type( array $title ): array {
        $evidence = [];
        foreach ( (array) ( $title['candidates'] ?? [] ) as $candidate ) {
            $value = trim( (string) ( $candidate['value'] ?? '' ) );
            if ( '' !== $value ) {
                $evidence[] = function_exists( 'remove_accents' ) ? remove_accents( $value ) : $value;
            }
        }

        $haystack = strtolower( implode( ' ', $evidence ) );
        $is_pre   = false !== strpos( $haystack, 'on bilgilendirme' )
            || false !== strpos( $haystack, 'pre information' )
            || false !== strpos( $haystack, 'pre-information' );
        $is_sales = false !== strpos( $haystack, 'mesafeli satis' )
            || false !== strpos( $haystack, 'distance sales' );

        if ( $is_pre && ! $is_sales ) {
            return [ 'type' => 'pre_information', 'confidence' => 'medium' ];
        }
        if ( $is_sales && ! $is_pre ) {
            return [ 'type' => 'distance_sales', 'confidence' => 'medium' ];
        }

        return [ 'type' => 'unknown', 'confidence' => 'none' ];
    }

    private function snapshot_excerpt( string $snapshot ): string {
        $plain = html_entity_decode( wp_strip_all_tags( $snapshot ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $plain = trim( (string) preg_replace( '/\s+/u', ' ', $plain ) );

        if ( function_exists( 'wp_html_excerpt' ) ) {
            return wp_html_excerpt( $plain, 240, '...' );
        }

        return substr( $plain, 0, 240 );
    }

    private function string_length( string $value ): int {
        return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
    }

    private function normalize_slot_types( array $slot_types ): array {
        $allowed = [ 'unknown', 'distance_sales', 'pre_information', 'other', 'skip' ];
        $result  = [];

        foreach ( array_keys( self::SOURCE_SCHEMA ) as $slot ) {
            $value = sanitize_key( (string) ( $slot_types[ $slot ] ?? 'unknown' ) );
            $result[ $slot ] = in_array( $value, $allowed, true ) ? $value : 'unknown';
        }

        return $result;
    }

    private function normalize_batch_size( $value ): int {
        return max( 1, min( self::MAX_BATCH_SIZE, absint( $value ) ) );
    }

    private function legacy_option_state(): array {
        $sentinel = new \stdClass();
        $titles   = [];
        $detected = false;

        foreach ( self::SOURCE_SCHEMA as $slot => $source ) {
            $value = get_option( $source['title_option_key'], $sentinel );
            if ( $sentinel !== $value ) {
                $detected = true;
            }
            $titles[ $slot ] = $sentinel === $value ? '' : sanitize_text_field( (string) $value );
        }

        return [
            'detected' => $detected,
            'titles'   => $titles,
        ];
    }

    /**
     * @return callable|null
     */
    private function resolve_ingestor( array $options ) {
        if ( isset( $options['ingestor'] ) && is_callable( $options['ingestor'] ) ) {
            return $options['ingestor'];
        }
        if ( is_callable( $this->ingestor ) ) {
            return $this->ingestor;
        }

        $candidate = apply_filters( 'codela_kvkk_legacy_contract_ingestor', null, self::ID, $this );
        return is_callable( $candidate ) ? $candidate : null;
    }

    /**
     * @return callable|null
     */
    private function resolve_idempotency_lookup( array $options ) {
        if ( isset( $options['idempotency_lookup'] ) && is_callable( $options['idempotency_lookup'] ) ) {
            return $options['idempotency_lookup'];
        }
        if ( is_callable( $this->idempotency_lookup ) ) {
            return $this->idempotency_lookup;
        }

        $candidate = apply_filters( 'codela_kvkk_legacy_contract_idempotency_lookup', null, self::ID, $this );
        return is_callable( $candidate ) ? $candidate : null;
    }

    private function normalize_ingest_result( $result ): array {
        if ( is_wp_error( $result ) ) {
            return [
                'status'  => 'failed',
                'error'   => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ];
        }

        if ( true === $result ) {
            return [ 'status' => 'imported' ];
        }
        if ( false === $result || null === $result ) {
            return [
                'status' => 'failed',
                'error'  => 'ingestor_rejected_document',
            ];
        }

        if ( is_string( $result ) ) {
            $result = [ 'status' => $result ];
        }

        if ( ! is_array( $result ) ) {
            return [
                'status' => 'failed',
                'error'  => 'invalid_ingestor_result',
            ];
        }

        $allowed          = [ 'imported', 'already_imported', 'skipped', 'failed' ];
        $result['status'] = sanitize_key( (string) ( $result['status'] ?? '' ) );
        if ( ! in_array( $result['status'], $allowed, true ) ) {
            return [
                'status' => 'failed',
                'error'  => 'invalid_ingestor_status',
            ];
        }

        return $result;
    }

    private function encode_cursor( array $state ): string {
        $payload   = (string) wp_json_encode( $state );
        $encoded   = rtrim( strtr( base64_encode( $payload ), '+/', '-_' ), '=' );
        $signature = hash_hmac( 'sha256', $encoded, $this->cursor_secret() );

        return $encoded . '.' . $signature;
    }

    /**
     * @return array|\WP_Error
     */
    private function decode_cursor( string $cursor ) {
        $parts = explode( '.', $cursor, 2 );
        if ( 2 !== count( $parts ) || '' === $parts[0] || '' === $parts[1] ) {
            return new \WP_Error(
                'codela_legacy_contract_invalid_cursor',
                __( 'The legacy import resume cursor is invalid.', 'codela-commerce-toolkit' )
            );
        }

        [ $encoded, $signature ] = $parts;
        $expected = hash_hmac( 'sha256', $encoded, $this->cursor_secret() );
        if ( ! hash_equals( $expected, $signature ) ) {
            return new \WP_Error(
                'codela_legacy_contract_invalid_cursor_signature',
                __( 'The legacy import resume cursor failed its integrity check.', 'codela-commerce-toolkit' )
            );
        }

        $padding = strlen( $encoded ) % 4;
        if ( $padding ) {
            $encoded .= str_repeat( '=', 4 - $padding );
        }
        $json  = base64_decode( strtr( $encoded, '-_', '+/' ), true );
        $state = is_string( $json ) ? json_decode( $json, true ) : null;

        if (
            ! is_array( $state )
            || self::CURSOR_VERSION !== absint( $state['version'] ?? 0 )
            || self::ID !== (string) ( $state['adapter_id'] ?? '' )
            || empty( $state['job_id'] )
            || empty( $state['config_hash'] )
            || empty( $state['page'] )
        ) {
            return new \WP_Error(
                'codela_legacy_contract_invalid_cursor_payload',
                __( 'The legacy import resume cursor contains invalid data.', 'codela-commerce-toolkit' )
            );
        }

        return $state;
    }

    private function cursor_secret(): string {
        if ( function_exists( 'wp_salt' ) ) {
            return wp_salt( 'nonce' ) . '|' . self::ID;
        }

        return ( defined( 'AUTH_SALT' ) ? AUTH_SALT : 'codela-kvkk' ) . '|' . self::ID;
    }
}
