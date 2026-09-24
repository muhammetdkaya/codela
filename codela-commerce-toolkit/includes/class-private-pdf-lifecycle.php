<?php
namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Lifecycle hooks that must remain active even when the Invoice PDF module is
 * disabled. The artifact store is deliberately invoice-only at this stage;
 * the established contract archive keeps its existing lifecycle unchanged.
 */
final class PrivatePdfLifecycle {

    private const CLEANUP_HOOK        = 'codela_private_pdf_cleanup_temporary_files';
    private const RECORD_META         = '_codela_official_invoice_pdf_record';
    private const LEGACY_URL_META     = '_codela_official_invoice_pdf';
    private const CLEANUP_META        = '_codela_official_invoice_pdf_cleanup_records';
    private const CLEANUP_CURSOR      = 'codela_private_pdf_cleanup_cursor_v1';
    private const TOMBSTONE_CURSOR    = 'codela_private_pdf_tombstone_cursor_v1';
    private const ORDER_LOCK_PREFIX   = 'codela_invoice_pdf_lock_';
    private const DELETED_ORDER_RETRY = 'codela_private_pdf_deleted_order_';
    private const STORAGE_KEY_OPTION  = 'codela_private_pdf_artifact_key_v1';
    private const STORAGE_KEY         = 'CODELA_PRIVATE_PDF_ARTIFACT_KEY';
    private const STORAGE_KEYRING     = 'CODELA_PRIVATE_PDF_ARTIFACT_KEYRING';
    private const ARTIFACT_PURPOSE    = 'invoice';

    public static function register_hooks(): void {
        add_action( 'woocommerce_before_delete_order', [ self::class, 'delete_invoice_artifacts' ], 5, 1 );
        add_action( self::CLEANUP_HOOK, [ self::class, 'cleanup_temporary_files' ] );
        add_action( 'init', [ self::class, 'schedule_temporary_cleanup' ] );
    }

    /**
     * Delete only the invoice artifact directory for a permanently deleted
     * order. WooCommerce does not fire this hook for a normal trash action.
     *
     * @param int|object $order_or_id Order ID or WC_Order instance.
     */
    public static function delete_invoice_artifacts( $order_or_id ): void {
        $order_id = is_object( $order_or_id ) && method_exists( $order_or_id, 'get_id' )
            ? absint( $order_or_id->get_id() )
            : absint( $order_or_id );
        if ( $order_id < 1 || ! class_exists( PrivatePdfArtifactStore::class ) ) {
            return;
        }
        if ( ! self::has_configured_storage_key() ) {
            // A normal order without an invoice must not provision a storage
            // key merely because it is being deleted. If protected storage is
            // already present, surface the missing-key condition instead of
            // creating an unrelated key that cannot locate the order folder.
            if ( self::order_has_private_invoice_evidence( $order_or_id ) ) {
                self::queue_deleted_order_cleanup( $order_id, 'private_pdf_cleanup_key_missing' );
            }
            if ( self::invoice_storage_has_artifact_directories() ) {
                self::log_cleanup_failure( $order_id, 'order_delete_key_missing', new \WP_Error( 'private_pdf_cleanup_key_missing' ) );
            }
            return;
        }

        try {
            $result = ( new PrivatePdfArtifactStore() )->delete_order_artifacts( $order_id, 'invoice' );
        } catch ( \Throwable $exception ) {
            $result = new \WP_Error( 'private_pdf_cleanup_exception', $exception->getMessage() );
        }

        if ( is_wp_error( $result ) ) {
            self::queue_deleted_order_cleanup( $order_id, (string) $result->get_error_code() );
            self::log_cleanup_failure( $order_id, 'order_delete', $result );
        } elseif ( function_exists( 'delete_option' ) ) {
            delete_option( self::DELETED_ORDER_RETRY . $order_id );
        }
    }

    public static function schedule_temporary_cleanup(): void {
        if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
        }
    }

    public static function cleanup_temporary_files(): void {
        /*
         * Do not instantiate an otherwise unused store from a housekeeping
         * cron: its constructor is also responsible for first-use key
         * provisioning. A runtime plaintext lease cannot exist unless one of
         * these key sources was configured previously.
         */
        if ( class_exists( PrivatePdfArtifactStore::class ) && self::has_configured_storage_key() ) {
            try {
                $store = new PrivatePdfArtifactStore();
                // The store historically returned void here, while newer
                // implementations may return WP_Error. Accept both contracts
                // and never let an error be hidden by the second cleanup.
                $runtime_result = $store->cleanup_temporary_files( HOUR_IN_SECONDS, 100 );
                $storage_result = $store->cleanup_stale_storage_temporary_files( DAY_IN_SECONDS, 100 );
            } catch ( \Throwable $exception ) {
                $runtime_result = new \WP_Error( 'private_pdf_temp_cleanup_exception' );
                $storage_result = null;
            }

            if ( is_wp_error( $runtime_result ) ) {
                self::log_cleanup_failure( 0, 'runtime_temporary_files', $runtime_result );
            }
            if ( is_wp_error( $storage_result ) ) {
                self::log_cleanup_failure( 0, 'storage_temporary_files', $storage_result );
            }
        }

        // This stays in the always-loaded lifecycle so failed replacement
        // cleanup is retried even while the Invoice PDF UI module is disabled.
        self::retry_deleted_order_artifacts();
        self::retry_invoice_cleanup_records();
    }

    /** Retry filesystem cleanup after WooCommerce already removed the order. */
    public static function retry_deleted_order_artifacts(): void {
        if (
            ! class_exists( PrivatePdfArtifactStore::class )
            || ! self::has_configured_storage_key()
            || ! function_exists( 'delete_option' )
        ) {
            return;
        }

        global $wpdb;
        if ( ! isset( $wpdb->options ) || ! method_exists( $wpdb, 'get_col' ) ) {
            self::log_cleanup_failure( 0, 'deleted_order_queue_query', new \WP_Error( 'private_pdf_cleanup_database_unavailable' ) );
            return;
        }

        $limit = (int) apply_filters( 'codela_private_pdf_deleted_order_limit', 25 );
        $limit = max( 1, min( 100, $limit ) );
        $names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded plugin-owned retry queue lookup.
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT %d",
                $wpdb->esc_like( self::DELETED_ORDER_RETRY ) . '%',
                $limit
            )
        );
        if ( ! empty( $wpdb->last_error ) ) {
            self::log_cleanup_failure( 0, 'deleted_order_queue_query', new \WP_Error( 'private_pdf_cleanup_query_failed' ) );
            return;
        }

        $store = null;
        foreach ( (array) $names as $name ) {
            $name     = (string) $name;
            $order_id = absint( substr( $name, strlen( self::DELETED_ORDER_RETRY ) ) );
            if ( $order_id < 1 || self::DELETED_ORDER_RETRY . $order_id !== $name ) {
                continue;
            }

            $token = self::acquire_order_lock( $order_id );
            if ( is_wp_error( $token ) ) {
                continue;
            }

            try {
                if ( null === $store ) {
                    $store = new PrivatePdfArtifactStore();
                }
                $deleted = $store->delete_order_artifacts( $order_id, self::ARTIFACT_PURPOSE );
                if ( true === $deleted ) {
                    delete_option( $name );
                } else {
                    self::queue_deleted_order_cleanup(
                        $order_id,
                        is_wp_error( $deleted ) ? (string) $deleted->get_error_code() : 'private_pdf_deleted_order_cleanup_failed'
                    );
                    self::log_cleanup_failure(
                        $order_id,
                        'deleted_order_retry',
                        is_wp_error( $deleted ) ? $deleted : new \WP_Error( 'private_pdf_deleted_order_cleanup_failed' )
                    );
                }
            } catch ( \Throwable $exception ) {
                $deleted = new \WP_Error( 'private_pdf_deleted_order_cleanup_exception' );
                self::queue_deleted_order_cleanup( $order_id, (string) $deleted->get_error_code() );
                self::log_cleanup_failure( $order_id, 'deleted_order_retry', $deleted );
            } finally {
                self::release_order_lock( $order_id, $token );
            }
        }
    }

    /**
     * Bounded, datastore-aware retry of old invoice manifests recorded by the
     * module's crash-safe cleanup ledger.
     */
    public static function retry_invoice_cleanup_records(): void {
        if ( ! class_exists( PrivatePdfArtifactStore::class ) || ! function_exists( 'wc_get_order' ) ) {
            return;
        }

        $limit = (int) apply_filters( 'codela_private_pdf_cleanup_order_limit', 25 );
        $limit = max( 1, min( 100, $limit ) );

        // Deletion tombstones revoke reads immediately. Finalize those before
        // processing replacement ledgers because their directory purge also
        // collects every old manifest for the order.
        self::retry_invoice_deletion_tombstones( $limit );

        $ids   = self::pending_cleanup_order_ids( $limit );
        if ( is_wp_error( $ids ) ) {
            self::log_cleanup_failure( 0, 'ledger_query', $ids );
            return;
        }

        $store = null;
        foreach ( $ids as $order_id ) {
            $token = self::acquire_order_lock( $order_id );
            if ( is_wp_error( $token ) ) {
                // A normal admin mutation owns the same mutex. The cursor makes
                // this item eligible again on a later bounded pass.
                continue;
            }

            try {
                $result = self::retry_order_cleanup_records( $order_id, $store );
            } catch ( \Throwable $exception ) {
                $result = new \WP_Error( 'private_pdf_cleanup_retry_exception' );
            } finally {
                self::release_order_lock( $order_id, $token );
            }

            if ( is_wp_error( $result ) ) {
                self::log_cleanup_failure( $order_id, 'ledger_retry', $result );
            }
        }
    }

    /** @return int[]|\WP_Error */
    private static function pending_cleanup_order_ids( int $limit ) {
        return self::pending_meta_order_ids( self::CLEANUP_META, self::CLEANUP_CURSOR, $limit );
    }

    /** @return int[]|\WP_Error */
    private static function pending_tombstone_order_ids( int $limit ) {
        // WordPress stores the module's array as PHP serialized option/meta
        // data. The exact key/value fragment excludes normal canonical records
        // at the database layer instead of loading every invoice order.
        return self::pending_meta_order_ids(
            self::RECORD_META,
            self::TOMBSTONE_CURSOR,
            $limit,
            's:5:"state";s:8:"deleting";'
        );
    }

    /** @return int[]|\WP_Error */
    private static function pending_meta_order_ids( string $meta_key, string $cursor_option, int $limit, string $value_fragment = '' ) {
        global $wpdb;

        if ( ! isset( $wpdb->prefix, $wpdb->postmeta ) || ! method_exists( $wpdb, 'get_col' ) ) {
            return new \WP_Error( 'private_pdf_cleanup_database_unavailable' );
        }

        $hpos = false;
        if (
            class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' )
            && method_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil', 'custom_orders_table_usage_is_enabled' )
        ) {
            try {
                $hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
            } catch ( \Throwable $exception ) {
                return new \WP_Error( 'private_pdf_cleanup_datastore_unknown' );
            }
        }

        // These are fixed WooCommerce/WordPress tables, not user input.
        $table     = $hpos ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta;
        $id_column = $hpos ? 'order_id' : 'post_id';
        $cursor    = function_exists( 'get_option' ) ? absint( get_option( $cursor_option, 0 ) ) : 0;

        $query_ids = static function( int $after, int $query_limit ) use ( $wpdb, $table, $id_column, $meta_key, $value_fragment ) {
            if ( '' !== $value_fragment ) {
                $sql = $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers are fixed HPOS/CPT names selected above, never request input; WP 5.9 does not support %i.
                    "SELECT DISTINCT `{$id_column}` FROM `{$table}` WHERE meta_key = %s AND meta_value LIKE %s AND `{$id_column}` > %d ORDER BY `{$id_column}` ASC LIMIT %d",
                    $meta_key,
                    '%' . $wpdb->esc_like( $value_fragment ) . '%',
                    $after,
                    $query_limit
                );
            } else {
                $sql = $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifiers are fixed HPOS/CPT names selected above, never request input; WP 5.9 does not support %i.
                    "SELECT DISTINCT `{$id_column}` FROM `{$table}` WHERE meta_key = %s AND `{$id_column}` > %d ORDER BY `{$id_column}` ASC LIMIT %d",
                    $meta_key,
                    $after,
                    $query_limit
                );
            }
            if ( ! is_string( $sql ) || '' === $sql ) {
                return new \WP_Error( 'private_pdf_cleanup_query_failed' );
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Both branches are prepared above; this bounded live cleanup queue must not return cached/deleted order IDs.
            $rows = $wpdb->get_col( $sql );
            if ( ! empty( $wpdb->last_error ) ) {
                return new \WP_Error( 'private_pdf_cleanup_query_failed' );
            }
            return array_values( array_filter( array_map( 'absint', (array) $rows ) ) );
        };

        $ids = $query_ids( $cursor, $limit );
        if ( is_wp_error( $ids ) ) {
            return $ids;
        }

        // Wrap the cursor so permanently failing low IDs cannot starve newer
        // cleanup records, and newer IDs cannot permanently starve old ones.
        if ( count( $ids ) < $limit && $cursor > 0 ) {
            $wrapped = $query_ids( 0, $limit - count( $ids ) );
            if ( is_wp_error( $wrapped ) ) {
                return $wrapped;
            }
            foreach ( $wrapped as $wrapped_id ) {
                if ( $wrapped_id > $cursor || in_array( $wrapped_id, $ids, true ) ) {
                    continue;
                }
                $ids[] = $wrapped_id;
            }
        }

        if ( function_exists( 'update_option' ) ) {
            update_option( $cursor_option, empty( $ids ) ? 0 : (int) end( $ids ), false );
        }
        return $ids;
    }

    private static function retry_invoice_deletion_tombstones( int $limit ): void {
        $ids = self::pending_tombstone_order_ids( $limit );
        if ( is_wp_error( $ids ) ) {
            self::log_cleanup_failure( 0, 'tombstone_query', $ids );
            return;
        }

        $store = null;
        foreach ( $ids as $order_id ) {
            $token = self::acquire_order_lock( $order_id );
            if ( is_wp_error( $token ) ) {
                continue;
            }

            try {
                $result = self::retry_order_deletion_tombstone( $order_id, $store );
            } catch ( \Throwable $exception ) {
                $result = new \WP_Error( 'private_pdf_tombstone_retry_exception' );
            } finally {
                self::release_order_lock( $order_id, $token );
            }

            if ( is_wp_error( $result ) ) {
                self::log_cleanup_failure( $order_id, 'tombstone_retry', $result );
            }
        }
    }

    /** @return true|\WP_Error */
    private static function retry_order_deletion_tombstone( int $order_id, &$store ) {
        try {
            $order = wc_get_order( $order_id );
            if ( ! $order || ! method_exists( $order, 'get_meta' ) || ! method_exists( $order, 'save' ) ) {
                return new \WP_Error( 'private_pdf_tombstone_order_unavailable' );
            }
            if ( method_exists( $order, 'read_meta_data' ) ) {
                $order->read_meta_data( true );
            }
        } catch ( \Throwable $exception ) {
            return new \WP_Error( 'private_pdf_tombstone_order_reload_failed' );
        }

        $tombstone = $order->get_meta( self::RECORD_META, true );
        if ( ! is_array( $tombstone ) || 'deleting' !== (string) ( $tombstone['state'] ?? '' ) ) {
            return true;
        }

        // Never provision a replacement key while trying to retire an artifact
        // written under a now-missing key. Preserve the tombstone for recovery.
        if ( ! self::has_configured_storage_key() ) {
            return new \WP_Error( 'private_pdf_tombstone_key_missing' );
        }
        if ( null === $store ) {
            try {
                $store = new PrivatePdfArtifactStore();
            } catch ( \Throwable $exception ) {
                $store = false;
            }
        }
        if ( ! $store ) {
            return new \WP_Error( 'private_pdf_tombstone_store_unavailable' );
        }

        $record = isset( $tombstone['record'] ) && is_array( $tombstone['record'] )
            ? $tombstone['record']
            : [];
        if ( ! empty( $record ) ) {
            try {
                $deleted = $store->delete_artifact( $order_id, self::ARTIFACT_PURPOSE, $record );
            } catch ( \Throwable $exception ) {
                $deleted = new \WP_Error( 'private_pdf_tombstone_delete_exception' );
            }
            if ( true !== $deleted ) {
                self::log_cleanup_failure(
                    $order_id,
                    'tombstone_artifact',
                    is_wp_error( $deleted ) ? $deleted : new \WP_Error( 'private_pdf_tombstone_delete_failed' )
                );
            }
        }

        // The directory purge is authoritative and idempotent. It also removes
        // replacement/rollback orphans whose individual ledger was damaged.
        try {
            $purged = $store->delete_order_artifacts( $order_id, self::ARTIFACT_PURPOSE );
        } catch ( \Throwable $exception ) {
            $purged = new \WP_Error( 'private_pdf_tombstone_purge_exception' );
        }
        if ( true !== $purged ) {
            return is_wp_error( $purged )
                ? $purged
                : new \WP_Error( 'private_pdf_tombstone_purge_failed' );
        }

        try {
            $order->update_meta_data(
                self::RECORD_META,
                [
                    'state'      => 'deleted',
                    'generation' => sanitize_text_field( (string) ( $tombstone['generation'] ?? '' ) ),
                    'deleted_at' => gmdate( 'c' ),
                    'deleted_by' => absint( $tombstone['requested_by'] ?? 0 ),
                ]
            );
            $order->delete_meta_data( self::LEGACY_URL_META );
            $order->delete_meta_data( self::CLEANUP_META );
            $saved = $order->save();
            if ( ! $saved ) {
                throw new \RuntimeException( 'Invoice tombstone save failed.' );
            }
            if ( function_exists( 'wc_delete_shop_order_transients' ) ) {
                wc_delete_shop_order_transients( $order_id );
            }
        } catch ( \Throwable $exception ) {
            return new \WP_Error( 'private_pdf_tombstone_save_failed' );
        }

        return true;
    }

    /** @return true|\WP_Error */
    private static function retry_order_cleanup_records( int $order_id, &$store ) {
        try {
            $order = wc_get_order( $order_id );
            if ( ! $order || ! method_exists( $order, 'get_meta' ) || ! method_exists( $order, 'save' ) ) {
                return new \WP_Error( 'private_pdf_cleanup_order_unavailable' );
            }
            if ( method_exists( $order, 'read_meta_data' ) ) {
                $order->read_meta_data( true );
            }
        } catch ( \Throwable $exception ) {
            return new \WP_Error( 'private_pdf_cleanup_order_reload_failed' );
        }

        $stored = $order->get_meta( self::CLEANUP_META, true );
        if ( ! is_array( $stored ) || empty( $stored ) ) {
            return true;
        }

        $records = [];
        $invalid = [];
        foreach ( $stored as $record ) {
            if ( ! is_array( $record ) || empty( $record ) ) {
                // Preserve damaged recovery evidence rather than silently
                // declaring an unknown artifact cleaned.
                $invalid[] = $record;
                continue;
            }
            $records[ self::cleanup_record_key( $record ) ] = $record;
        }

        $active     = $order->get_meta( self::RECORD_META, true );
        $active_key = is_array( $active ) && empty( $active['state'] )
            ? self::cleanup_record_key( $active )
            : '';
        $remaining  = [];
        $changed    = count( $records ) + count( $invalid ) !== count( $stored );
        $record_cap = (int) apply_filters( 'codela_private_pdf_cleanup_record_limit', 20, $order_id );
        $record_cap = max( 1, min( 100, $record_cap ) );
        $processed  = 0;

        foreach ( $records as $key => $record ) {
            if ( $processed >= $record_cap ) {
                $remaining[ $key ] = $record;
                continue;
            }
            $processed++;

            if ( '' !== $active_key && hash_equals( $active_key, (string) $key ) ) {
                // Never let a stale ledger entry delete the authoritative PDF.
                $changed = true;
                continue;
            }

            if ( null === $store ) {
                if ( ! self::has_configured_storage_key() ) {
                    $remaining[ $key ] = $record;
                    continue;
                }
                try {
                    $store = new PrivatePdfArtifactStore();
                } catch ( \Throwable $exception ) {
                    $store = false;
                }
            }

            if ( ! $store ) {
                $remaining[ $key ] = $record;
                continue;
            }

            try {
                $deleted = $store->delete_artifact( $order_id, self::ARTIFACT_PURPOSE, $record );
            } catch ( \Throwable $exception ) {
                $deleted = new \WP_Error( 'private_pdf_cleanup_delete_exception' );
            }
            if ( true !== $deleted ) {
                $remaining[ $key ] = $record;
                self::log_cleanup_failure(
                    $order_id,
                    'ledger_artifact',
                    is_wp_error( $deleted ) ? $deleted : new \WP_Error( 'private_pdf_cleanup_delete_failed' )
                );
                continue;
            }
            $changed = true;
        }

        foreach ( $invalid as $invalid_record ) {
            $remaining[] = $invalid_record;
        }
        if ( ! empty( $invalid ) ) {
            self::log_cleanup_failure( $order_id, 'ledger_invalid', new \WP_Error( 'private_pdf_cleanup_ledger_invalid' ) );
        }

        if ( ! $changed ) {
            return empty( $remaining )
                ? true
                : new \WP_Error( 'private_pdf_cleanup_backlog' );
        }

        try {
            if ( empty( $remaining ) ) {
                $order->delete_meta_data( self::CLEANUP_META );
            } else {
                $order->update_meta_data( self::CLEANUP_META, array_values( $remaining ) );
            }
            $saved = $order->save();
            if ( ! $saved ) {
                throw new \RuntimeException( 'Cleanup ledger save failed.' );
            }
            if ( function_exists( 'wc_delete_shop_order_transients' ) ) {
                wc_delete_shop_order_transients( $order_id );
            }
        } catch ( \Throwable $exception ) {
            return new \WP_Error( 'private_pdf_cleanup_ledger_save_failed' );
        }

        return true;
    }

    private static function cleanup_record_key( array $record ): string {
        $artifact_id = sanitize_key( (string) ( $record['artifact_id'] ?? '' ) );
        return '' !== $artifact_id
            ? $artifact_id
            : hash( 'sha256', (string) wp_json_encode( $record ) );
    }

    /** @return string|\WP_Error */
    private static function acquire_order_lock( int $order_id ) {
        if ( ! function_exists( 'add_option' ) || ! function_exists( 'get_option' ) ) {
            return new \WP_Error( 'private_pdf_cleanup_lock_unavailable' );
        }

        try {
            $token = bin2hex( random_bytes( 16 ) );
        } catch ( \Throwable $exception ) {
            $token = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'invoice-', true );
        }
        $name = self::ORDER_LOCK_PREFIX . $order_id;
        $ttl  = (int) apply_filters( 'codela_invoice_pdf_order_lock_ttl', 120, $order_id );
        $ttl  = max( 30, min( 300, $ttl ) );

        for ( $attempt = 0; $attempt < 3; $attempt++ ) {
            $value = [
                'token'   => $token,
                'expires' => time() + $ttl,
            ];
            if ( add_option( $name, $value, '', false ) ) {
                return $token;
            }

            $existing = get_option( $name, [] );
            if (
                is_array( $existing )
                && absint( $existing['expires'] ?? 0 ) < time()
                && self::compare_and_delete_order_lock( $name, $existing )
            ) {
                continue;
            }
            break;
        }

        return new \WP_Error( 'private_pdf_cleanup_order_busy' );
    }

    private static function release_order_lock( int $order_id, string $token ): void {
        $name    = self::ORDER_LOCK_PREFIX . $order_id;
        $current = function_exists( 'get_option' ) ? get_option( $name, [] ) : [];
        if (
            is_array( $current )
            && is_string( $current['token'] ?? null )
            && hash_equals( (string) $current['token'], $token )
        ) {
            self::compare_and_delete_order_lock( $name, $current );
        }
    }

    private static function compare_and_delete_order_lock( string $name, array $expected ): bool {
        global $wpdb;
        if ( ! isset( $wpdb->options ) || ! method_exists( $wpdb, 'query' ) ) {
            return false;
        }
        $deleted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Atomic compare-and-delete is required for cross-process cleanup locking.
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
                $name,
                maybe_serialize( $expected )
            )
        );
        if ( 1 !== (int) $deleted ) {
            return false;
        }
        if ( function_exists( 'wp_cache_delete' ) ) {
            wp_cache_delete( $name, 'options' );
        }
        return true;
    }

    private static function order_has_private_invoice_evidence( $order_or_id ): bool {
        $order = is_object( $order_or_id ) && method_exists( $order_or_id, 'get_meta' )
            ? $order_or_id
            : ( function_exists( 'wc_get_order' ) ? wc_get_order( absint( $order_or_id ) ) : null );
        if ( ! $order || ! method_exists( $order, 'get_meta' ) ) {
            return false;
        }

        $record = $order->get_meta( self::RECORD_META, true );
        if ( is_array( $record ) && ! empty( $record ) && 'deleted' !== (string) ( $record['state'] ?? '' ) ) {
            return true;
        }

        $cleanup = $order->get_meta( self::CLEANUP_META, true );
        return is_array( $cleanup ) && ! empty( $cleanup );
    }

    private static function queue_deleted_order_cleanup( int $order_id, string $error_code ): void {
        if ( $order_id < 1 || ! function_exists( 'update_option' ) ) {
            return;
        }

        $name     = self::DELETED_ORDER_RETRY . $order_id;
        $existing = function_exists( 'get_option' ) ? get_option( $name, [] ) : [];
        $attempts = is_array( $existing ) ? absint( $existing['attempts'] ?? 0 ) : 0;
        update_option(
            $name,
            [
                'order_id'   => $order_id,
                'attempts'   => $attempts + 1,
                'last_error' => sanitize_key( $error_code ),
                'updated_at' => gmdate( 'c' ),
            ],
            false
        );
    }

    private static function has_configured_storage_key(): bool {
        foreach ( [ self::STORAGE_KEYRING, self::STORAGE_KEY ] as $constant_name ) {
            if ( ! defined( $constant_name ) ) {
                continue;
            }
            $value = constant( $constant_name );
            if ( ( is_array( $value ) && ! empty( $value ) ) || ( is_string( $value ) && '' !== trim( $value ) ) ) {
                return true;
            }
        }

        $stored = function_exists( 'get_option' ) ? get_option( self::STORAGE_KEY_OPTION, null ) : null;
        return is_string( $stored ) && '' !== trim( $stored );
    }

    private static function invoice_storage_has_artifact_directories(): bool {
        if ( ! function_exists( 'wp_upload_dir' ) ) {
            return false;
        }
        $uploads = wp_upload_dir();
        if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return false;
        }

        $root = rtrim( wp_normalize_path( (string) $uploads['basedir'] ), '/' )
            . '/codela-private/invoice-pdfs';
        if ( ! file_exists( $root ) && ! is_link( $root ) ) {
            return false;
        }
        if ( is_link( $root ) || ! is_dir( $root ) ) {
            return true;
        }

        $real = realpath( $root );
        if ( false === $real ) {
            return true;
        }
        $real    = wp_normalize_path( $real );
        $compare = '\\' === DIRECTORY_SEPARATOR ? strtolower( $real ) : $real;
        $expected = '\\' === DIRECTORY_SEPARATOR ? strtolower( $root ) : $root;
        if ( $compare !== $expected ) {
            return true;
        }

        $entries = @scandir( $real );
        if ( ! is_array( $entries ) ) {
            return true;
        }
        foreach ( $entries as $entry ) {
            if ( 1 === preg_match( '/^[a-f0-9]{40}$/i', $entry ) ) {
                return true;
            }
        }
        return false;
    }

    private static function log_cleanup_failure( int $order_id, string $stage, $error ): void {
        if ( ! function_exists( 'codela_log' ) ) {
            return;
        }
        codela_log(
            'invoice-pdf',
            'artifact_cleanup_failed',
            $order_id,
            [
                'stage'    => sanitize_key( $stage ),
                'error'    => is_wp_error( $error ) ? sanitize_key( (string) $error->get_error_code() ) : 'unknown',
                'severity' => 'warning',
                'category' => 'privacy',
            ]
        );
    }
}
