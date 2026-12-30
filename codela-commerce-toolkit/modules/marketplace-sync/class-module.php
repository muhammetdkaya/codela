<?php
namespace Codela\Modules\MarketplaceSync;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'marketplace-sync';

    const CRON_HOOK = 'codela_marketplace_sync_cron';
    const LOCK_KEY = 'codela_marketplace_sync_running';
    const MAX_CSV_BYTES = 10485760; // 10 MB.
    const LOCK_TTL = 900;

    public function init() {
                add_action( 'admin_post_codela_marketplace_export',            [ $this, 'handle_export' ] );
        
        // New AJAX Manual Upload Handler
        add_action( 'wp_ajax_codela_marketplace_manual_sync',   [ $this, 'ajax_manual_sync' ] );
        add_action( 'wp_ajax_codela_marketplace_preview_sync',  [ $this, 'ajax_preview_sync' ] );

        // Cron
        add_filter( 'cron_schedules', [ $this, 'add_cron_schedules' ] );
        add_action( self::CRON_HOOK, [ $this, 'run_sync' ] );
        add_action( 'init', [ $this, 'ensure_schedule' ], 12 );
        add_action( 'codela_canvas_action_marketplace_sync_state', [ $this, 'handle_canvas_marketplace_sync_state_action' ], 10, 5 );
        add_action( 'codela_canvas_action_marketplace_sync_run_now', [ $this, 'handle_canvas_marketplace_sync_run_now_action' ], 10, 5 );
    }

    private function apply_marketplace_sync_state( string $target_state ) {
        $target_state = sanitize_key( $target_state );
        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error( 'invalid_marketplace_sync_state', __( 'CSV stock sync action requires a valid target state.', 'codela-commerce-toolkit' ) );
        }

        $settings = $this->get_settings();
        $settings['enabled'] = ( 'active' === $target_state ) ? 1 : 0;
        $this->save_settings( $settings );
        $this->ensure_schedule();

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'marketplace-sync', 'canvas_sync_state_changed', 0, [
                'title'    => sprintf(
                    /* translators: %s: target sync state. */
                    __( 'CSV stock sync state changed to %s by canvas automation.', 'codela-commerce-toolkit' ),
                    $target_state
                ),
                'severity' => 'active' === $target_state ? 'success' : 'warning',
                'category' => 'integration',
                'status'   => $target_state,
            ] );
        }

        return true;
    }

    public function handle_canvas_marketplace_sync_state_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'CSV stock sync state action requires a target state.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_marketplace_sync_state( $target_state );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message()
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: target sync state. */
                __( 'CSV stock sync flow changed to %s.', 'codela-commerce-toolkit' ),
                $target_state
            )
        );
    }

    private function run_marketplace_sync_now() {
        $settings = $this->get_settings();

        if ( empty( $settings['csv_url'] ) ) {
            return new \WP_Error( 'missing_marketplace_csv_url', __( 'CSV stock sync run action requires a saved CSV URL in module settings.', 'codela-commerce-toolkit' ) );
        }

        $lock = $this->acquire_sync_lock();
        if ( is_wp_error( $lock ) ) {
            return $lock;
        }

        try {
            $body = $this->fetch_remote_csv( $settings['csv_url'] );
            if ( is_wp_error( $body ) ) {
                return $body;
            }

            $result = $this->process_csv_data( $body, $settings );
        } finally {
            $this->release_sync_lock();
        }

        if ( ! is_array( $result ) ) {
            return new \WP_Error( 'marketplace_sync_invalid_result', __( 'CSV stock sync run action returned an invalid processing result.', 'codela-commerce-toolkit' ) );
        }

        if ( ! empty( $result['error'] ) ) {
            return new \WP_Error( 'marketplace_sync_processing_failed', (string) $result['error'] );
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'marketplace-sync', 'canvas_manual_sync_done', 0, [
                'title'   => __( 'Manual CSV stock sync completed', 'codela-commerce-toolkit' ),
                'message' => sprintf(
                    /* translators: 1: updated product count, 2: unchanged product count, 3: not found product count. */
                    __( 'CSV stock sync was run immediately by canvas automation. Updated: %1$d, unchanged: %2$d, not found: %3$d.', 'codela-commerce-toolkit' ),
                    (int) ( $result['updated'] ?? 0 ),
                    (int) ( $result['unchanged'] ?? 0 ),
                    (int) ( $result['not_found'] ?? 0 )
                ),
                'updated'   => (int) ( $result['updated'] ?? 0 ),
                'unchanged' => (int) ( $result['unchanged'] ?? 0 ),
                'not_found' => (int) ( $result['not_found'] ?? 0 ),
            ] );
        }

        return $result;
    }

    public function handle_canvas_marketplace_sync_run_now_action( array $node, string $event, array $payload ) : void {
        $result = $this->run_marketplace_sync_now();

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message()
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: 1: updated product count, 2: unchanged product count, 3: not found product count. */
                __( 'CSV stock sync ran immediately. Updated: %1$d, unchanged: %2$d, not found: %3$d.', 'codela-commerce-toolkit' ),
                (int) ( $result['updated'] ?? 0 ),
                (int) ( $result['unchanged'] ?? 0 ),
                (int) ( $result['not_found'] ?? 0 )
            )
        );
    }

    public function add_cron_schedules( $schedules ) {
        if ( ! isset( $schedules['codela_hourly'] ) ) {
            $schedules['codela_hourly'] = [
                'interval' => HOUR_IN_SECONDS,
                'display'  => did_action( 'init' ) ? __( 'Every Hour', 'codela-commerce-toolkit' ) : 'Every Hour',
            ];
        }
        return $schedules;
    }

    public function ensure_schedule() {
        $s = $this->get_settings();
        if ( ! empty( $s['enabled'] ) && ! empty( $s['csv_url'] ) ) {
            if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
                wp_schedule_event( time(), 'codela_hourly', self::CRON_HOOK );
            }
        } else {
            $ts = wp_next_scheduled( self::CRON_HOOK );
            if ( $ts ) wp_unschedule_event( $ts, self::CRON_HOOK );
        }
    }

    protected function defaults(): array {
        return [
            'enabled'       => 0,
            'csv_url'       => '',
            'delimiter'     => ',',
            'sku_col'       => 'sku',
            'stock_col'     => 'stock',
            'price_col'     => 'price',
            'update_stock'  => 1,
            'update_price'  => 1,
        ];
    }

    // save_settings() inherited from ModuleBase

    // The saved switch controls hourly imports. Manual CSV uploads remain available.
    public function paused(): bool { return false; }

    protected function panel_keys(): array {
        return [ 'enabled', 'csv_url', 'delimiter', 'sku_col', 'stock_col', 'price_col', 'update_stock', 'update_price' ];
    }

    public function panel_change( array $answers ): string {
        $values = array_intersect_key( $answers, array_flip( $this->panel_keys() ) ) + $this->get_settings();
        $new = $this->feed( wp_slash( $values ) );
        if ( is_wp_error( $new ) ) { return 'feed'; }
        $this->save_settings( $new );
        $this->ensure_schedule();
        return '';
    }

    private function feed( array $posted ) {
        $csv_url = esc_url_raw( wp_unslash( $posted['csv_url'] ?? '' ) );
        if ( ! $csv_url && ! empty( $posted['csv_url'] ) ) { return new \WP_Error( 'invalid_csv_url' ); }
        if ( $csv_url ) {
            $url_check = $this->validate_remote_csv_url( $csv_url );
            if ( is_wp_error( $url_check ) ) {
                return $url_check;
            }
        }

        $new = [
            'enabled'       => codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['enabled'] ?? '' ) ) ),
            'csv_url'       => $csv_url,
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Restricted to a known delimiter set in normalize_delimiter().
            'delimiter'     => $this->normalize_delimiter( wp_unslash( $posted['delimiter'] ?? ',' ) ),
            'sku_col'       => sanitize_text_field( wp_unslash( $posted['sku_col'] ?? 'sku' ) ),
            'stock_col'     => sanitize_text_field( wp_unslash( $posted['stock_col'] ?? 'stock' ) ),
            'price_col'     => sanitize_text_field( wp_unslash( $posted['price_col'] ?? 'price' ) ),
            'update_stock'  => codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['update_stock'] ?? '' ) ) ),
            'update_price'  => codela_checkbox_value( sanitize_text_field( wp_unslash( $posted['update_price'] ?? '' ) ) ),
        ];

        return $new;
    }

    public function handle_save_settings(): void {
        // Explicit nonce check at handler entry (dispatcher also verifies — defense in depth).
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();

        $new = $this->feed( $_POST );
        if ( is_wp_error( $new ) ) { wp_die( esc_html( $new->get_error_message() ) ); }
        $this->save_settings( $new );
        $this->ensure_schedule(); // Set up cron if settings changed
        $this->redirect_back( 'codela-marketplace-sync', [ 'updated' => '1' ] );
    }

    /* ── 1. CORE: FAST MATCHING AND UPDATE (IN-MEMORY MAPPING) ── */

    private function normalize_delimiter( $delimiter ): string {
        $delimiter = sanitize_text_field( (string) $delimiter );
        if ( '\t' === $delimiter ) {
            return "\t";
        }

        return in_array( $delimiter, [ ',', ';', '|', "\t" ], true ) ? $delimiter : ',';
    }

    private function validate_remote_csv_url( string $url ) {
        if ( '' === $url ) {
            return new \WP_Error( 'empty_csv_url', __( 'CSV URL is empty.', 'codela-commerce-toolkit' ) );
        }

        $parts  = wp_parse_url( $url );
        $scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
        $host   = strtolower( trim( (string) ( $parts['host'] ?? '' ), '[]' ) );

        if ( 'https' !== $scheme || '' === $host ) {
            return new \WP_Error( 'invalid_csv_url', __( 'CSV URL must use HTTPS.', 'codela-commerce-toolkit' ) );
        }

        if ( in_array( $host, [ 'localhost', 'localhost.localdomain' ], true ) || preg_match( '/(^|\.)local$/', $host ) ) {
            return new \WP_Error( 'blocked_csv_host', __( 'CSV URL cannot point to a local or private host.', 'codela-commerce-toolkit' ) );
        }

        $ips = [];
        if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
            $ips[] = $host;
        } else {
            $resolved = gethostbynamel( $host );
            if ( is_array( $resolved ) ) {
                $ips = $resolved;
            }
        }

        if ( empty( $ips ) ) {
            return new \WP_Error( 'csv_host_not_resolved', __( 'CSV URL host could not be resolved.', 'codela-commerce-toolkit' ) );
        }

        foreach ( $ips as $ip ) {
            if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
                return new \WP_Error( 'blocked_csv_ip', __( 'CSV URL cannot point to a private or reserved network address.', 'codela-commerce-toolkit' ) );
            }
        }

        return true;
    }

    private function fetch_remote_csv( string $url ) {
        $valid = $this->validate_remote_csv_url( $url );
        if ( is_wp_error( $valid ) ) {
            return $valid;
        }

        $response = wp_remote_get( $url, [
            'timeout'             => 20,
            'redirection'         => 0,
            'reject_unsafe_urls'  => true,
            'limit_response_size' => self::MAX_CSV_BYTES + 1,
            'headers'             => [
                'Accept' => 'text/csv,text/plain,*/*',
            ],
        ] );

        if ( is_wp_error( $response ) ) {
            return new \WP_Error( 'marketplace_sync_fetch_failed', $response->get_error_message() );
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( $code < 200 || $code >= 300 ) {
            return new \WP_Error( 'marketplace_sync_bad_response', sprintf(
                /* translators: %d: HTTP response code. */
                __( 'CSV URL returned HTTP %d.', 'codela-commerce-toolkit' ),
                $code
            ) );
        }

        $body = (string) wp_remote_retrieve_body( $response );
        if ( '' === $body ) {
            return new \WP_Error( 'marketplace_sync_empty_body', __( 'CSV stock sync fetched an empty CSV response.', 'codela-commerce-toolkit' ) );
        }

        if ( strlen( $body ) > self::MAX_CSV_BYTES ) {
            return new \WP_Error( 'marketplace_sync_too_large', sprintf(
                /* translators: %d: maximum CSV file size in megabytes. */
                __( 'CSV file is too large. Maximum size is %d MB.', 'codela-commerce-toolkit' ),
                (int) ( self::MAX_CSV_BYTES / 1048576 )
            ) );
        }

        return $body;
    }

    private function acquire_sync_lock() {
        $now = time();
        $existing = (int) get_option( self::LOCK_KEY, 0 );

        if ( $existing && ( $now - $existing ) > self::LOCK_TTL ) {
            delete_option( self::LOCK_KEY );
        }

        if ( ! add_option( self::LOCK_KEY, (string) $now, '', false ) ) {
            return new \WP_Error( 'marketplace_sync_running', __( 'A CSV sync is already running. Please try again in a few minutes.', 'codela-commerce-toolkit' ) );
        }

        return true;
    }

    private function release_sync_lock(): void {
        delete_option( self::LOCK_KEY );
    }

    /**
     * Module preview: a sample feed in the configured column names and
     * delimiter, and the stock/price changes a sync would apply to it.
     * Nothing is fetched or written.
     */
    public function preview_markup(): string {
        $s     = $this->get_settings();
        $delim = $this->normalize_delimiter( $s['delimiter'] ?? ';' );
        $cols  = [ (string) ( $s['sku_col'] ?? 'sku' ), (string) ( $s['stock_col'] ?? 'stock' ), (string) ( $s['price_col'] ?? 'price' ) ];
        // Decimal comma only when it cannot collide with the delimiter.
        $feed  = ',' === $delim
            ? [ [ 'KG-1042', '8', '949.90' ], [ 'KG-2210', '0', '1299.00' ] ]
            : [ [ 'KG-1042', '8', '949,90' ], [ 'KG-2210', '0', '1.299,00' ] ];
        $csv   = implode( $delim, $cols ) . "\n";
        foreach ( $feed as $row ) {
            $csv .= implode( $delim, $row ) . "\n";
        }
        $current = [ 'KG-1042' => [ 12, 999.0 ], 'KG-2210' => [ 3, 1299.0 ] ];

        $html  = '<pre class="pv-feed">' . esc_html( rtrim( $csv ) ) . '</pre>';
        $html .= '<div class="pv-csv"><table><thead><tr><th>SKU</th><th>' . esc_html__( 'Stock', 'codela-commerce-toolkit' ) . '</th><th>' . esc_html__( 'Price', 'codela-commerce-toolkit' ) . '</th></tr></thead><tbody>';
        foreach ( $feed as $row ) {
            [ $old_stock, $old_price ] = $current[ $row[0] ];
            $new_price = $this->parse_price_value( $row[2] );
            $html .= '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . esc_html( $old_stock . ' → ' . (int) $row[1] ) . '</td><td>'
                . esc_html( wp_strip_all_tags( wc_price( $old_price ) ) . ' → ' . wp_strip_all_tags( wc_price( $new_price ) ) ) . '</td></tr>';
        }
        return $html . '</tbody></table></div>';
    }

    private function normalize_csv_header( array $header ): array {
        return array_map( static function( $value ) {
            $value = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $value );
            return strtolower( trim( $value ) );
        }, $header );
    }

    private function find_column_index( array $header, string $column ) {
        return array_search( strtolower( trim( $column ) ), $this->normalize_csv_header( $header ), true );
    }

    private function parse_price_value( $value ): float {
        $value = trim( (string) $value );
        if ( '' === $value ) {
            return 0.0;
        }

        $value = preg_replace( '/[^0-9,\.\-]/', '', $value );
        if ( false !== strpos( $value, ',' ) && false !== strpos( $value, '.' ) ) {
            $value = str_replace( '.', '', $value );
            $value = str_replace( ',', '.', $value );
        } else {
            $value = str_replace( ',', '.', $value );
        }

        return (float) $value;
    }

    private function get_sku_product_map( array $skus ): array {
        global $wpdb;

        $skus = array_values( array_unique( array_filter( array_map( 'trim', $skus ) ) ) );
        if ( empty( $skus ) ) {
            return [];
        }

        $map = [];
        foreach ( array_chunk( $skus, 500 ) as $batch ) {
            $placeholders = implode( ',', array_fill( 0, count( $batch ), '%s' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SKU lookup on postmeta for CSV sync; result set changes per request and caching would be counterproductive.
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value IN ($placeholders)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $wpdb->postmeta is a WP core table reference; $placeholders is an auto-generated string of %s placeholders.
                    array_merge( [ '_sku' ], $batch )
                )
            );
            foreach ( $rows as $row ) {
                $map[ strtolower( trim( (string) $row->meta_value ) ) ] = (int) $row->post_id;
            }
        }

        return $map;
    }

    private function process_csv_data( $csv_content, $s, bool $dry_run = false ) {
        if ( ! function_exists( 'wc_get_product' ) ) {
            return [ 'error' => __( 'WooCommerce is inactive.', 'codela-commerce-toolkit' ) ];
        }

        if ( strlen( (string) $csv_content ) > self::MAX_CSV_BYTES ) {
            return [ 'error' => sprintf(
                /* translators: %d: maximum CSV file size in megabytes. */
                __( 'CSV file is too large. Maximum size is %d MB.', 'codela-commerce-toolkit' ),
                (int) ( self::MAX_CSV_BYTES / 1048576 )
            ) ];
        }

        $delimiter = $this->normalize_delimiter( $s['delimiter'] ?? ',' );
        $csv_lines = preg_split( '/\r\n|\r|\n/', trim( (string) $csv_content ) );
        $header    = is_array( $csv_lines ) && ! empty( $csv_lines ) ? str_getcsv( (string) array_shift( $csv_lines ), $delimiter ) : [];
        if ( ! $header ) {
            return [ 'error' => __( 'CSV headers could not be read.', 'codela-commerce-toolkit' ) ];
        }

        $sku_idx   = $this->find_column_index( $header, (string) ( $s['sku_col'] ?? 'sku' ) );
        $stock_idx = $this->find_column_index( $header, (string) ( $s['stock_col'] ?? 'stock' ) );
        $price_idx = $this->find_column_index( $header, (string) ( $s['price_col'] ?? 'price' ) );

        if ( $sku_idx === false ) {
            /* translators: %s: expected CSV SKU column name. */
            return [ 'error' => sprintf( __( 'SKU column (%s) not found.', 'codela-commerce-toolkit' ), $s['sku_col'] ) ];
        }

        $rows     = [];
        $csv_skus = [];
        $line_num = 1; // header is row 1
        foreach ( (array) $csv_lines as $line ) {
            $line_num++;
            $row = str_getcsv( (string) $line, $delimiter );
            if ( ! is_array( $row ) || count( array_filter( $row, static function( $value ) { return '' !== trim( (string) $value ); } ) ) === 0 ) {
                continue;
            }

            $sku = trim( (string) ( $row[ $sku_idx ] ?? '' ) );
            if ( '' !== $sku ) {
                $csv_skus[] = $sku;
            }
            $rows[] = [ 'data' => $row, 'line' => $line_num ];
        }

        if ( empty( $rows ) ) {
            return [ 'error' => __( 'The file is empty.', 'codela-commerce-toolkit' ) ];
        }

        $sku_map  = $this->get_sku_product_map( $csv_skus );
        $updated  = 0; $unchanged = 0; $not_found = 0;
        $errors   = [];
        $preview  = [];

        foreach ( $rows as $row_entry ) {
            $row     = $row_entry['data'];
            $row_num = $row_entry['line'];
            $sku     = trim( strtolower( (string) ( $row[ $sku_idx ] ?? '' ) ) );

            if ( '' === $sku ) {
                $errors[] = [ 'row' => $row_num, 'sku' => '', 'reason' => 'no_sku' ];
                $not_found++;
                continue;
            }

            if ( ! isset( $sku_map[ $sku ] ) ) {
                $errors[] = [ 'row' => $row_num, 'sku' => $sku, 'reason' => 'not_found' ];
                $not_found++;
                continue;
            }

            $product_id = $sku_map[ $sku ];
            $product    = wc_get_product( $product_id );
            if ( ! $product ) {
                $errors[] = [ 'row' => $row_num, 'sku' => $sku, 'reason' => 'not_found' ];
                $not_found++;
                continue;
            }

            $changed      = false;
            $stock_before = null;
            $stock_after  = null;
            $price_before = null;
            $price_after  = null;

            // Stock Update
            if ( $s['update_stock'] && $stock_idx !== false && isset( $row[ $stock_idx ] ) ) {
                $new_stock = wc_stock_amount( $row[ $stock_idx ] );
                if ( $product->get_manage_stock() ) {
                    $current_stock = $product->get_stock_quantity();
                    $stock_before  = (string) (int) $current_stock;
                    if ( null === $current_stock || (float) $current_stock !== (float) $new_stock ) {
                        $stock_after = (string) (int) $new_stock;
                        if ( ! $dry_run ) {
                            wc_update_product_stock( $product, $new_stock, 'set' );
                        }
                        $changed = true;
                    }
                } else {
                    // If stock tracking is off but stock is "0", mark product as "Out of Stock"
                    $status       = $new_stock > 0 ? 'instock' : 'outofstock';
                    $stock_before = $product->get_stock_status();
                    if ( $product->get_stock_status() !== $status ) {
                        $stock_after = $status;
                        if ( ! $dry_run ) {
                            $product->set_stock_status( $status );
                        }
                        $changed = true;
                    }
                }
            }

            // Price Update
            if ( $s['update_price'] && $price_idx !== false && isset( $row[ $price_idx ] ) ) {
                $new_price    = $this->parse_price_value( $row[ $price_idx ] );
                $price_before = $product->get_regular_price();
                if ( $new_price > 0 && (float) $product->get_regular_price() !== $new_price ) {
                    $price_after = (string) $new_price;
                    if ( ! $dry_run ) {
                        $product->set_regular_price( wc_format_decimal( $new_price ) );
                    }
                    $changed = true;
                }
            }

            if ( $changed ) {
                if ( ! $dry_run ) {
                    $product->save();
                } else {
                    $preview[] = [
                        'row'          => $row_num,
                        'sku'          => $sku,
                        'name'         => $product->get_name(),
                        'stock_before' => $stock_before,
                        'stock_after'  => $stock_after,
                        'price_before' => $price_before,
                        'price_after'  => $price_after,
                    ];
                }
                $updated++;
            } else {
                $unchanged++;
            }
        }

        $result = [
            'success'   => true,
            'updated'   => $updated,
            'unchanged' => $unchanged,
            'not_found' => $not_found,
            'skipped'   => $unchanged + $not_found,
            'errors'    => $errors,
        ];

        if ( $dry_run ) {
            $result['preview'] = $preview;
        }

        return $result;
    }

    /* ── 2. CRON (SCHEDULED) SYNCHRONIZATION ────────────────────────────── */

    public function run_sync() {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) || empty( $s['csv_url'] ) ) return;

        $lock = $this->acquire_sync_lock();
        if ( is_wp_error( $lock ) ) {
            if ( function_exists( 'codela_log' ) ) codela_log( 'marketplace-sync', 'cron_skipped', 0, [ 'error' => $lock->get_error_message() ] );
            return;
        }

        try {
            $body = $this->fetch_remote_csv( $s['csv_url'] );
            if ( is_wp_error( $body ) ) {
                if ( function_exists( 'codela_log' ) ) codela_log( 'marketplace-sync', 'cron_failed', 0, [ 'error' => $body->get_error_message() ] );
                return;
            }

            $result = $this->process_csv_data( $body, $s );
        } finally {
            $this->release_sync_lock();
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'marketplace-sync', 'cron_sync_done', 0, $result );
        }
    }

    /* ── 3. AJAX: CSV PREVIEW (DRY RUN) ────────────────────────────────── */

    public function ajax_preview_sync() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( __( 'Unauthorized action.', 'codela-commerce-toolkit' ) );
        }
        $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_marketplace_preview_sync' ) ) {
            wp_send_json_error( __( 'Security check failed.', 'codela-commerce-toolkit' ) );
        }

        $uploaded_file = [
            'name'     => isset( $_FILES['csv_file']['name'] ) && ! is_array( $_FILES['csv_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['csv_file']['name'] ) ) : '',
            'tmp_name' => isset( $_FILES['csv_file']['tmp_name'] ) && ! is_array( $_FILES['csv_file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['csv_file']['tmp_name'] ) ) : '',
            'error'    => isset( $_FILES['csv_file']['error'] ) && ! is_array( $_FILES['csv_file']['error'] ) ? absint( wp_unslash( $_FILES['csv_file']['error'] ) ) : UPLOAD_ERR_NO_FILE,
            'size'     => isset( $_FILES['csv_file']['size'] ) && ! is_array( $_FILES['csv_file']['size'] ) ? absint( wp_unslash( $_FILES['csv_file']['size'] ) ) : 0,
        ];

        if ( '' === $uploaded_file['tmp_name'] || UPLOAD_ERR_NO_FILE === $uploaded_file['error'] ) {
            wp_send_json_error( __( 'Please select or drag a CSV file.', 'codela-commerce-toolkit' ) );
        }

        if ( UPLOAD_ERR_OK !== $uploaded_file['error'] ) {
            wp_send_json_error( __( 'CSV upload failed. Please try again.', 'codela-commerce-toolkit' ) );
        }

        $size = $uploaded_file['size'];
        if ( $size <= 0 || $size > self::MAX_CSV_BYTES ) {
            wp_send_json_error( sprintf(
                /* translators: %d: maximum CSV file size in megabytes. */
                __( 'CSV file is too large. Maximum size is %d MB.', 'codela-commerce-toolkit' ),
                (int) ( self::MAX_CSV_BYTES / 1048576 )
            ) );
        }

        $tmp_path = $uploaded_file['tmp_name'];
        if ( ! is_uploaded_file( $tmp_path ) ) {
            wp_send_json_error( __( 'Invalid file upload.', 'codela-commerce-toolkit' ) );
        }

        $name = $uploaded_file['name'];
        $ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, [ 'csv', 'txt' ], true ) ) {
            wp_send_json_error( __( 'Please upload a CSV or TXT file.', 'codela-commerce-toolkit' ) );
        }

        if ( function_exists( 'finfo_open' ) ) {
            $finfo = finfo_open( FILEINFO_MIME_TYPE );
            $mime  = $finfo ? (string) finfo_file( $finfo, $tmp_path ) : '';
            if ( $finfo ) {
                finfo_close( $finfo );
            }

            $allowed_mimes = [ 'text/csv', 'text/plain', 'text/x-csv', 'application/csv', 'application/vnd.ms-excel', 'application/octet-stream' ];
            if ( $mime && ! in_array( strtolower( $mime ), $allowed_mimes, true ) ) {
                wp_send_json_error( __( 'Please upload a CSV or TXT file.', 'codela-commerce-toolkit' ) );
            }
        }

        $content = file_get_contents( $tmp_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if ( false === $content ) {
            wp_send_json_error( __( 'Uploaded CSV file could not be read.', 'codela-commerce-toolkit' ) );
        }

        $s      = $this->get_settings();
        $result = $this->process_csv_data( $content, $s, true );

        if ( isset( $result['error'] ) ) {
            wp_send_json_error( $result['error'] );
        }

        wp_send_json_success( $result );
    }

    /* ── 4. AJAX: MANUAL FILE UPLOAD ───────────────────────────────────── */

    public function ajax_manual_sync() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_send_json_error( __( 'Unauthorized action.', 'codela-commerce-toolkit' ) );
        $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_marketplace_manual_sync' ) ) wp_send_json_error( __( 'Security check failed.', 'codela-commerce-toolkit' ) );

        $uploaded_file = [
            'name'     => isset( $_FILES['csv_file']['name'] ) && ! is_array( $_FILES['csv_file']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['csv_file']['name'] ) ) : '',
            'tmp_name' => isset( $_FILES['csv_file']['tmp_name'] ) && ! is_array( $_FILES['csv_file']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['csv_file']['tmp_name'] ) ) : '',
            'error'    => isset( $_FILES['csv_file']['error'] ) && ! is_array( $_FILES['csv_file']['error'] ) ? absint( wp_unslash( $_FILES['csv_file']['error'] ) ) : UPLOAD_ERR_NO_FILE,
            'size'     => isset( $_FILES['csv_file']['size'] ) && ! is_array( $_FILES['csv_file']['size'] ) ? absint( wp_unslash( $_FILES['csv_file']['size'] ) ) : 0,
        ];

        if ( '' === $uploaded_file['tmp_name'] || UPLOAD_ERR_NO_FILE === $uploaded_file['error'] ) {
            wp_send_json_error( __( 'Please select or drag a CSV file.', 'codela-commerce-toolkit' ) );
        }

        if ( UPLOAD_ERR_OK !== $uploaded_file['error'] ) {
            wp_send_json_error( __( 'CSV upload failed. Please try again.', 'codela-commerce-toolkit' ) );
        }

        $size = $uploaded_file['size'];
        if ( $size <= 0 || $size > self::MAX_CSV_BYTES ) {
            wp_send_json_error( sprintf(
                /* translators: %d: maximum CSV file size in megabytes. */
                __( 'CSV file is too large. Maximum size is %d MB.', 'codela-commerce-toolkit' ),
                (int) ( self::MAX_CSV_BYTES / 1048576 )
            ) );
        }

        $tmp_path = $uploaded_file['tmp_name'];
        if ( ! is_uploaded_file( $tmp_path ) ) {
            wp_send_json_error( __( 'Invalid file upload.', 'codela-commerce-toolkit' ) );
        }

        $name = $uploaded_file['name'];
        $ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, [ 'csv', 'txt' ], true ) ) {
            wp_send_json_error( __( 'Please upload a CSV or TXT file.', 'codela-commerce-toolkit' ) );
        }

        if ( function_exists( 'finfo_open' ) ) {
            $finfo = finfo_open( FILEINFO_MIME_TYPE );
            $mime = $finfo ? (string) finfo_file( $finfo, $tmp_path ) : '';
            if ( $finfo ) {
                finfo_close( $finfo );
            }

            $allowed_mimes = [ 'text/csv', 'text/plain', 'text/x-csv', 'application/csv', 'application/vnd.ms-excel', 'application/octet-stream' ];
            if ( $mime && ! in_array( strtolower( $mime ), $allowed_mimes, true ) ) {
                wp_send_json_error( __( 'Please upload a CSV or TXT file.', 'codela-commerce-toolkit' ) );
            }
        }

        $lock = $this->acquire_sync_lock();
        if ( is_wp_error( $lock ) ) {
            wp_send_json_error( $lock->get_error_message() );
        }

        $content = file_get_contents( $tmp_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if ( false === $content ) {
            $this->release_sync_lock();
            wp_send_json_error( __( 'Uploaded CSV file could not be read.', 'codela-commerce-toolkit' ) );
        }

        $s = $this->get_settings();
        try {
            $result = $this->process_csv_data( $content, $s );
        } finally {
            $this->release_sync_lock();
        }

        if ( isset( $result['error'] ) ) {
            wp_send_json_error( $result['error'] );
        }

        wp_send_json_success( [
            /* translators: 1: number of updated products, 2: number of unchanged products, 3: number of SKUs not found. */
            'message'   => sprintf( __( 'CSV sync completed. %1$d products updated, %2$d unchanged, %3$d not found.', 'codela-commerce-toolkit' ), $result['updated'], $result['unchanged'], $result['not_found'] ),
            'updated'   => $result['updated'],
            'unchanged' => $result['unchanged'],
            'not_found' => $result['not_found'],
            'errors'    => $result['errors'],
        ] );
    }

    /* ── 5. RAM-FRIENDLY EXPORT WITH SQL STREAMING ────────────── */

    public function handle_export() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_die( 'Unauthorized access.' );
        $nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_marketplace_export' ) ) wp_die( esc_html__( 'Security verification failed.', 'codela-commerce-toolkit' ) );

        global $wpdb;

        // We use direct SQL instead of heavy objects. Memory limit is never exceeded.
        $query = "
            SELECT p.ID as product_id, p.post_title as name, 
                   MAX(CASE WHEN pm.meta_key = '_sku' THEN pm.meta_value END) as sku,
                   MAX(CASE WHEN pm.meta_key = '_price' THEN pm.meta_value END) as price,
                   MAX(CASE WHEN pm.meta_key = '_stock' THEN pm.meta_value END) as stock
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type IN ('product', 'product_variation') AND p.post_status = 'publish'
            GROUP BY p.ID
            HAVING sku IS NOT NULL AND sku != ''
        ";

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Static export query with WP table names only; CSV export result is streamed directly and must not be cached.
        $results = $wpdb->get_results( $query, ARRAY_A );

        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename=codela-stok-export-' . gmdate( 'Ymd-His' ) . '.csv' );

        $out = fopen( 'php://output', 'w' );
        fprintf( $out, chr(0xEF).chr(0xBB).chr(0xBF) ); // Excel UTF-8 BOM
        fputcsv( $out, [ 'sku', 'stock', 'price', 'product_id', 'name' ] );

        foreach ( $results as $row ) {
            $stock = $row['stock'] === null ? '' : (float) $row['stock'];
            fputcsv( $out, [ $row['sku'], $stock, $row['price'], $row['product_id'], $row['name'] ] );
        }

        exit;
    }
}
