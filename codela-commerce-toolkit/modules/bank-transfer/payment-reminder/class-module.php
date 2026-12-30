<?php
namespace Codela\Modules\PaymentReminder;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'payment-reminder';

    const CRON_HOOK  = 'codela_payment_reminder_run';
    const ACTION_HOOK = 'codela_payment_reminder_order_due';
    const ACTION_GROUP = 'codela-payment-reminder';
    const DELIVERY_DB_VERSION = '1.1.0';
    const META_COUNT = '_codela_pr_sent_count';
    const META_LAST  = '_codela_pr_last_sent';
    const META_SKIP  = '_codela_pr_skip';

    public function init() {
        add_action( 'admin_post_codela_payment_reminder_run_now',       [ $this, 'handle_run_now' ] );
        add_action( 'admin_post_codela_payment_reminder_skip_order',    [ $this, 'handle_skip_order' ] );
        add_action( 'wp_ajax_codela_pr_skip_order',                     [ $this, 'ajax_skip_order' ] );
        add_action( 'init',            [ $this, 'maybe_install_delivery_table' ], 5 );
        add_action( 'init',            [ $this, 'maybe_schedule_cron' ] );
        add_action( self::CRON_HOOK,   [ $this, 'run_reminders' ] );
        add_action( self::ACTION_HOOK, [ $this, 'process_scheduled_order' ] );
        // Async helpers: paginated reschedule, run-now dispatch, daily cleanup.
        add_action( 'codela_pr_reschedule_batch',  [ $this, 'reschedule_batch' ] );
        add_action( 'codela_pr_run_now_async',     [ $this, 'run_reminders' ] );
        add_action( 'codela_pr_cleanup_deliveries',[ $this, 'cleanup_old_deliveries' ] );
        add_action( 'codela_canvas_action_payment_reminder_state', [ $this, 'handle_canvas_payment_reminder_state_action' ], 10, 5 );
        add_action( 'codela_canvas_action_payment_reminder_progress_reset', [ $this, 'handle_canvas_payment_reminder_progress_reset_action' ], 10, 5 );
        add_action( 'codela_canvas_action_payment_reminder_send_now', [ $this, 'handle_canvas_payment_reminder_send_now_action' ], 10, 5 );
        
        if ( class_exists( 'WooCommerce' ) ) {
            add_action( 'woocommerce_order_status_pending',    [ $this, 'schedule_order_reminders' ] );
            add_action( 'woocommerce_order_status_on-hold',    [ $this, 'schedule_order_reminders' ] );
            add_action( 'woocommerce_order_status_failed',     [ $this, 'schedule_order_reminders' ] );
            add_action( 'woocommerce_order_status_processing', [ $this, 'handle_order_paid' ] );
            add_action( 'woocommerce_order_status_completed',  [ $this, 'handle_order_paid' ] );
            add_action( 'woocommerce_order_status_cancelled',  [ $this, 'clear_order_tracking' ] );
            add_action( 'woocommerce_order_status_refunded',   [ $this, 'clear_order_tracking' ] );
        }
    }

    public function maybe_schedule_cron() {
        $s = $this->get_settings();
        $was_enabled = (bool) get_option( 'codela_pr_was_enabled', false );

        if ( ! empty( $s['enabled'] ) ) {
            if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
                wp_schedule_event( time(), 'hourly', self::CRON_HOOK );
            }
            // Daily cleanup of old delivery rows (keeps table from growing forever).
            if ( ! wp_next_scheduled( 'codela_pr_cleanup_deliveries' ) ) {
                wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'codela_pr_cleanup_deliveries' );
            }
            // Only fire schedule_existing_orders on the disabled→enabled transition,
            // not on every WP init request. Settings save also handles this path.
            if ( ! $was_enabled && $this->can_use_action_scheduler() ) {
                if ( function_exists( 'as_enqueue_async_action' ) ) {
                    as_enqueue_async_action( 'codela_pr_reschedule_batch', [ 'page' => 1 ], self::ACTION_GROUP );
                } else {
                    $this->schedule_existing_orders();
                }
                update_option( 'codela_pr_was_enabled', true, false );
            } elseif ( ! $was_enabled ) {
                update_option( 'codela_pr_was_enabled', true, false );
            }
        } else {
            wp_clear_scheduled_hook( self::CRON_HOOK );
            wp_clear_scheduled_hook( 'codela_pr_cleanup_deliveries' );
            $this->unschedule_all_order_reminders();
            if ( $was_enabled ) {
                update_option( 'codela_pr_was_enabled', false, false );
            }
        }
    }

    public function maybe_install_delivery_table() : void {
        if ( get_option( 'codela_pr_delivery_db_version' ) === self::DELIVERY_DB_VERSION ) {
            return;
        }

        self::install_delivery_table();
    }

    public static function install_delivery_table() : void {
        static $installed = false;
        if ( $installed || get_option( 'codela_pr_delivery_db_version' ) === self::DELIVERY_DB_VERSION ) {
            $installed = true;
            return;
        }

        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::delivery_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            step_index tinyint unsigned NOT NULL,
            channel varchar(20) NOT NULL,
            idempotency_key char(32) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'scheduled',
            scheduled_at datetime NOT NULL,
            attempted_at datetime DEFAULT NULL,
            sent_at datetime DEFAULT NULL,
            converted_at datetime DEFAULT NULL,
            attempts smallint unsigned NOT NULL DEFAULT 0,
            last_error text DEFAULT NULL,
            action_id bigint(20) unsigned DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_idem (idempotency_key),
            KEY order_step (order_id, step_index),
            KEY status_sched (status, scheduled_at),
            KEY converted_at (converted_at),
            KEY action_id (action_id)
        ) {$charset_collate};";

        dbDelta( $sql );
        update_option( 'codela_pr_delivery_db_version', self::DELIVERY_DB_VERSION, false );
        $installed = true;
    }

    private static function delivery_table_name() : string {
        global $wpdb;
        return preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix ) . 'codela_pr_deliveries';
    }

    protected function defaults(): array {
        return [
            'enabled'            => 0,
            'reminders'          => [
                [ 'hours' => 2,  'label' => __( '2 hours later', 'codela-commerce-toolkit' ) ],
                [ 'hours' => 24, 'label' => __( '1 day later', 'codela-commerce-toolkit' )  ],
                [ 'hours' => 72, 'label' => __( '3 days later', 'codela-commerce-toolkit' )  ],
            ],
            'email_enabled'      => 1,
            'email_subject'      => __( 'Do not forget to complete your order — #{order_id}', 'codela-commerce-toolkit' ),
            'email_body'         => __( "Hello {billing_first_name},\n\nPayment for your order #{order_id} has not been received yet.\n\nComplete your order here:\n{payment_url}\n\nBest regards,\n{shop_name}", 'codela-commerce-toolkit' ),
            'whatsapp_enabled'   => 0,
            'whatsapp_msg'       => __( "Hello {billing_first_name}\n\nPayment for your order #{order_id} is pending.\n\nPayment link: {payment_url}\n\n{shop_name}", 'codela-commerce-toolkit' ),
            'sms_enabled'        => 0,
            'sms_msg'            => function_exists('codela_region_default') ? codela_region_default([ 'TR' => 'Merhaba {billing_first_name}, #{order_id} siparişinizin ödemesi bekleniyor. Ödeme: {payment_url} - {shop_name}', 'en' => 'Hello {billing_first_name}, payment for order #{order_id} is pending. Payment link: {payment_url} - {shop_name}' ]) : '',
            'max_reminders'      => 3,
        ];
    }

    protected function panel_keys(): array {
        return [ 'max_reminders', 'reminders', 'email_enabled', 'email_subject', 'email_body', 'whatsapp_enabled', 'whatsapp_msg', 'sms_enabled', 'sms_msg' ];
    }

    protected function clean( array $in ): array {
        $reminders = [];
        $hours_arr = array_map( 'intval', (array) ( $in['reminder_hours'] ?? array_column( (array) ( $in['reminders'] ?? [] ), 'hours' ) ) );
        $label_arr = array_map( 'sanitize_text_field', (array) ( $in['reminder_labels'] ?? array_column( (array) ( $in['reminders'] ?? [] ), 'label' ) ) );

        foreach ( $hours_arr as $i => $h ) {
            if ( $h > 0 ) {
                $reminders[] = [ 'hours' => $h, 'label' => $label_arr[$i] ?? ($h . ' ' . __( 'hours later', 'codela-commerce-toolkit' )) ];
            }
        }
        if ( empty($reminders) ) {
            $reminders = [ ['hours' => 24, 'label' => __( '1 day later', 'codela-commerce-toolkit' )] ];
        }
        usort( $reminders, fn($a,$b) => $a['hours'] <=> $b['hours'] );

        return [
            'enabled'            => ! empty( $in['enabled'] )          ? 1 : 0,
            'reminders'          => $reminders,
            'email_enabled'      => ! empty( $in['email_enabled'] )    ? 1 : 0,
            'email_subject'      => sanitize_text_field( $in['email_subject'] ?? '' ),
            'email_body'         => sanitize_textarea_field( $in['email_body'] ?? '' ),
            'whatsapp_enabled'   => ! empty( $in['whatsapp_enabled'] ) ? 1 : 0,
            'whatsapp_msg'       => sanitize_textarea_field( $in['whatsapp_msg'] ?? '' ),
            'sms_enabled'        => ! empty( $in['sms_enabled'] )      ? 1 : 0,
            'sms_msg'            => sanitize_textarea_field( $in['sms_msg'] ?? '' ),
            'max_reminders'      => max( 1, absint( $in['max_reminders'] ?? 3 ) ),
        ];
    }

    protected function keep( array $s ): void {
        update_option( 'codela_payment_reminder_settings', $s, false );
        $this->unschedule_all_order_reminders();
        if ( ! empty( $s['enabled'] ) ) {
            // Dispatch re-scheduling asynchronously to avoid PHP timeout on stores
            // with hundreds/thousands of pending orders. Falls back to sync if AS unavailable.
            if ( $this->can_use_action_scheduler() && function_exists( 'as_enqueue_async_action' ) ) {
                as_enqueue_async_action( 'codela_pr_reschedule_batch', [ 'page' => 1 ], self::ACTION_GROUP );
            } else {
                $this->schedule_existing_orders();
            }
            set_transient( 'codela_pr_schedule_sync', 1, 15 * MINUTE_IN_SECONDS );
        }
        $this->maybe_schedule_cron();
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-payment-reminder', ['updated' => '1'] );
    }

    public function ajax_skip_order(): void {
        check_ajax_referer( 'codela_pr_skip_order', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => __( 'You do not have permission for this action.', 'codela-commerce-toolkit' ) ] );
        }
        $order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        if ( ! $order_id || ! function_exists( 'wc_get_order' ) ) {
            wp_send_json_error( [ 'message' => __( 'The linked order could not be found for the payment reminder action.', 'codela-commerce-toolkit' ) ] );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            wp_send_json_error( [ 'message' => __( 'The linked order could not be found for the payment reminder action.', 'codela-commerce-toolkit' ) ] );
        }

        $order->update_meta_data( self::META_SKIP, 1 );
        $order->save();
        $this->unschedule_order_reminders( $order_id );

        wp_send_json_success();
    }

    public function handle_run_now() {
        if ( ! current_user_can('manage_options') ) wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_pr_run_now' ) ) wp_die( esc_html__( 'Security check failed.', 'codela-commerce-toolkit' ) );

        // Dispatch async via Action Scheduler so the admin request returns instantly,
        // even if there are hundreds of pending orders to process.
        if ( $this->can_use_action_scheduler() && function_exists( 'as_enqueue_async_action' ) ) {
            as_enqueue_async_action( 'codela_pr_run_now_async', [], self::ACTION_GROUP );
            $this->redirect_back( 'codela-payment-reminder', [ 'ran' => '1', 'queued' => '1', '_wpnonce' => wp_create_nonce( 'codela_payment_reminder_manage_view' ) ] );
            return;
        }

        $sent = $this->run_reminders();
        $this->redirect_back( 'codela-payment-reminder', [ 'ran' => '1', 'sent' => (int) $sent, '_wpnonce' => wp_create_nonce( 'codela_payment_reminder_manage_view' ) ] );
    }

    public function handle_skip_order() {
        // Yetki kontrolü
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission for this action.', 'codela-commerce-toolkit' ) );
        }

        // Güvenlik anahtarı (Nonce) doğrulaması
        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_payment_reminder_skip_order' ) ) {
            wp_die( esc_html__( 'Security verification failed. Please refresh the page and try again.', 'codela-commerce-toolkit' ) );
        }

        $order_id = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
        
        if ( $order_id > 0 && function_exists('wc_get_order') ) {
            $order = wc_get_order( $order_id );
            if ( $order ) {
                // HPOS (Yeni Nesil Sipariş Veritabanı) ile tam uyumlu kayıt
                $order->update_meta_data( '_codela_pr_skip', 1 );
                $order->save(); // Veriyi yeni tablolara zorla yazdır
                $this->unschedule_order_reminders( $order_id );
            }
        }

        // İşlem bittikten sonra geldiği sayfaya pürüzsüzce geri dön
        wp_safe_redirect( wp_get_referer() ?: admin_url('admin.php?page=codela-commerce-toolkit') );
        exit;
    }

    public function run_reminders() : int {
        $s = $this->get_settings();
        if ( empty($s['enabled']) || ! class_exists('WooCommerce') ) return 0;

        $reminders = (array)($s['reminders'] ?? []);
        $max       = (int)($s['max_reminders'] ?? 3);
        if ( empty($reminders) ) return 0;

        $orders = wc_get_orders([
            'status'       => ['pending', 'on-hold', 'failed'],
            'limit'        => 100,
            'return'       => 'ids',
        ]);

        $sent_total = 0;
        foreach ( $orders as $order_id ) {
            $order = wc_get_order( $order_id );
            if ( ! $order ) continue;

            if ( $order->get_meta( self::META_SKIP, true ) ) continue;

            $sent_count = (int) $order->get_meta( self::META_COUNT, true );
            if ( $sent_count >= $max ) continue;

            if ( $this->process_order_reminder( $order, $s ) ) {
                $sent_total++;
                $this->schedule_order_reminders( (int) $order_id );
            }
        }
        return $sent_total;
    }

    public function schedule_existing_orders() : void {
        if ( ! function_exists( 'wc_get_orders' ) || ! $this->can_use_action_scheduler() ) {
            return;
        }

        $settings = $this->get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return;
        }

        // Paginate so stores with >100 pending orders are not silently dropped.
        // Hard cap at 10,000 orders to prevent runaway loops on broken data.
        $per_page  = 100;
        $max_pages = 100;
        for ( $page = 1; $page <= $max_pages; $page++ ) {
            $orders = wc_get_orders([
                'status' => [ 'pending', 'on-hold', 'failed' ],
                'limit'  => $per_page,
                'offset' => ( $page - 1 ) * $per_page,
                'return' => 'ids',
            ]);

            if ( empty( $orders ) ) {
                break;
            }

            foreach ( $orders as $order_id ) {
                $this->schedule_order_reminders( (int) $order_id );
            }

            if ( count( $orders ) < $per_page ) {
                break;
            }
        }
    }

    /**
     * Process one page of pending orders, then enqueue the next page if needed.
     * Called asynchronously via Action Scheduler ('codela_pr_reschedule_batch').
     * Keeps each request short and avoids PHP timeouts on large stores.
     */
    public function reschedule_batch( $page = 1 ) : void {
        if ( is_array( $page ) ) {
            $page = $page['page'] ?? 1;
        }
        $page     = max( 1, absint( $page ) );
        $per_page = 100;
        $hard_cap = 100; // Stop after 10k orders.

        if ( $page > $hard_cap || ! function_exists( 'wc_get_orders' ) ) {
            return;
        }

        $settings = $this->get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return;
        }

        $orders = wc_get_orders([
            'status' => [ 'pending', 'on-hold', 'failed' ],
            'limit'  => $per_page,
            'offset' => ( $page - 1 ) * $per_page,
            'return' => 'ids',
        ]);

        if ( empty( $orders ) ) {
            return;
        }

        foreach ( $orders as $order_id ) {
            $this->schedule_order_reminders( (int) $order_id );
        }

        // If full page, enqueue next batch.
        if ( count( $orders ) === $per_page && function_exists( 'as_enqueue_async_action' ) ) {
            as_enqueue_async_action( 'codela_pr_reschedule_batch', [ 'page' => $page + 1 ], self::ACTION_GROUP );
        }
    }

    /**
     * Daily cleanup: remove delivery rows older than 90 days.
     * Manage page analytics use a 30-day window, so 90 days keeps 3x buffer.
     */
    public function cleanup_old_deliveries() : void {
        global $wpdb;
        if ( ! isset( $wpdb ) ) {
            return;
        }

        self::install_delivery_table();
        $table  = esc_sql( self::delivery_table_name() );
        $cutoff = gmdate( 'Y-m-d H:i:s', time() - ( 90 * DAY_IN_SECONDS ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned cleanup; no caching needed for destructive query.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM `{$table}` WHERE updated_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name via esc_sql(); identifiers not parameterizable before WP 6.2.
                $cutoff
            )
        );
    }

    public function schedule_order_reminders( $order_id ) : void {
        if ( ! $this->can_use_action_scheduler() || ! function_exists( 'wc_get_order' ) ) {
            return;
        }

        $settings = $this->get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return;
        }

        $order = wc_get_order( $order_id );
        if ( ! $order || ! in_array( $order->get_status(), [ 'pending', 'on-hold', 'failed' ], true ) ) {
            return;
        }

        if ( $order->get_meta( self::META_SKIP, true ) ) {
            $this->unschedule_order_reminders( (int) $order_id );
            return;
        }

        $next_time = $this->get_next_due_time( $order, $settings );
        if ( $next_time <= 0 ) {
            return;
        }

        $args = [ 'order_id' => (int) $order_id ];
        $step_index = (int) $order->get_meta( self::META_COUNT, true );
        if ( as_next_scheduled_action( self::ACTION_HOOK, $args, self::ACTION_GROUP ) ) {
            $this->ensure_delivery_rows( $order, $settings, $step_index, $next_time, 0 );
            return;
        }

        // If this is a retry after a failed attempt (target_time in the past),
        // apply a 15-minute cooldown instead of the aggressive 30-second floor.
        // Otherwise SMS/WhatsApp providers can be hammered when a recipient is
        // permanently undeliverable.
        $is_retry = $next_time > 0 && $next_time < time();
        $action_at = $is_retry ? ( time() + 15 * MINUTE_IN_SECONDS ) : max( time() + 30, $next_time );
        $action_id = (int) as_schedule_single_action( $action_at, self::ACTION_HOOK, $args, self::ACTION_GROUP );
        $this->ensure_delivery_rows( $order, $settings, $step_index, $next_time, $action_id );
    }

    public function process_scheduled_order( $order_id ) : void {
        $order_id = absint( is_array( $order_id ) ? ( $order_id['order_id'] ?? 0 ) : $order_id );
        if ( ! $order_id || ! function_exists( 'wc_get_order' ) ) {
            return;
        }

        $settings = $this->get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return;
        }

        $order = wc_get_order( $order_id );
        if ( ! $order || ! in_array( $order->get_status(), [ 'pending', 'on-hold', 'failed' ], true ) ) {
            $this->unschedule_order_reminders( $order_id );
            return;
        }

        if ( $order->get_meta( self::META_SKIP, true ) ) {
            $this->unschedule_order_reminders( $order_id );
            return;
        }

        $this->process_order_reminder( $order, $settings );
        $this->schedule_order_reminders( $order_id );
    }

    private function process_order_reminder( $order, array $settings ) : bool {
        $reminders = (array) ( $settings['reminders'] ?? [] );
        $max       = max( 1, (int) ( $settings['max_reminders'] ?? 3 ) );
        $sent_count = (int) $order->get_meta( self::META_COUNT, true );
        if ( $sent_count >= $max ) {
            return false;
        }

        $step = $reminders[ $sent_count ] ?? null;
        if ( ! is_array( $step ) ) {
            return false;
        }

        $target_time = $this->get_due_time_for_step_index( $order, $reminders, $sent_count );
        $last_sent   = (int) $order->get_meta( self::META_LAST, true );
        if ( $target_time <= 0 || time() < $target_time || $last_sent >= $target_time ) {
            return false;
        }

        $this->mark_delivery_attempts( $order, $settings, $sent_count, $target_time );
        $delivery = $this->send_reminder( $order, $settings, $step, $sent_count + 1, $sent_count, $target_time );
        $this->update_delivery_results( $order, $settings, $sent_count, $target_time, $delivery );
        if ( ! $delivery['accepted'] ) {
            $this->log_reminder_delivery( $order, $step, $sent_count + 1, 'failed', $delivery );
            return false;
        }

        $order->update_meta_data( self::META_COUNT, $sent_count + 1 );
        $order->update_meta_data( self::META_LAST, time() );
        $order->save();
        $this->log_reminder_delivery( $order, $step, $sent_count + 1, 'sent', $delivery );

        return true;
    }

    private function get_next_due_time( $order, array $settings ) : int {
        $reminders  = (array) ( $settings['reminders'] ?? [] );
        $max        = max( 1, (int) ( $settings['max_reminders'] ?? 3 ) );
        $sent_count = (int) $order->get_meta( self::META_COUNT, true );
        if ( $sent_count >= $max ) {
            return 0;
        }

        $step = $reminders[ $sent_count ] ?? null;
        if ( ! is_array( $step ) ) {
            return 0;
        }

        return $this->get_due_time_for_step_index( $order, $reminders, $sent_count );
    }

    private function get_due_time_for_step_index( $order, array $reminders, int $step_index ) : int {
        $step = $reminders[ $step_index ] ?? null;
        if ( ! is_array( $step ) ) {
            return 0;
        }

        $order_time = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0;
        if ( $order_time <= 0 ) {
            return 0;
        }

        $configured_due = $order_time + ( max( 0, (int) ( $step['hours'] ?? 0 ) ) * HOUR_IN_SECONDS );
        if ( $step_index <= 0 ) {
            return $configured_due;
        }

        $last_sent = (int) $order->get_meta( self::META_LAST, true );
        if ( $last_sent <= 0 ) {
            return $configured_due;
        }

        $previous_step = $reminders[ $step_index - 1 ] ?? [];
        $gap_hours     = max( 1, (int) ( $step['hours'] ?? 0 ) - (int) ( $previous_step['hours'] ?? 0 ) );

        return max( $configured_due, $last_sent + ( $gap_hours * HOUR_IN_SECONDS ) );
    }

    private function can_use_action_scheduler() : bool {
        return function_exists( 'as_schedule_single_action' ) && function_exists( 'as_next_scheduled_action' );
    }

    private function unschedule_order_reminders( int $order_id ) : void {
        if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
            $this->mark_order_deliveries_skipped( $order_id );
            return;
        }

        as_unschedule_all_actions( self::ACTION_HOOK, [ 'order_id' => $order_id ], self::ACTION_GROUP );
        $this->mark_order_deliveries_skipped( $order_id );
    }

    private function unschedule_all_order_reminders() : void {
        if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
            return;
        }

        as_unschedule_all_actions( self::ACTION_HOOK, null, self::ACTION_GROUP );
    }

    private function enabled_channels( array $settings ) : array {
        $channels = [];
        if ( ! empty( $settings['email_enabled'] ) ) {
            $channels[] = 'email';
        }
        if ( ! empty( $settings['whatsapp_enabled'] ) ) {
            $channels[] = 'whatsapp';
        }
        if ( ! empty( $settings['sms_enabled'] ) ) {
            $channels[] = 'sms';
        }

        return $channels;
    }

    private function delivery_key( int $order_id, int $step_index, string $channel, int $target_time ) : string {
        return md5( $order_id . '|' . $step_index . '|' . $channel . '|' . $target_time );
    }

    private function ensure_delivery_rows( $order, array $settings, int $step_index, int $target_time, int $action_id = 0 ) : void {
        global $wpdb;

        if ( $target_time <= 0 ) {
            return;
        }

        self::install_delivery_table();
        $table = esc_sql( self::delivery_table_name() );
        $scheduled_at = gmdate( 'Y-m-d H:i:s', $target_time );
        $now = current_time( 'mysql', true );

        foreach ( $this->enabled_channels( $settings ) as $channel ) {
            $key = $this->delivery_key( (int) $order->get_id(), $step_index, $channel, $target_time );
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name via esc_sql(); identifiers not parameterizable before WP 6.2.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned delivery state upsert; no caching needed for write query.
            $wpdb->query(
                $wpdb->prepare(
                    "INSERT INTO `{$table}` (order_id, step_index, channel, idempotency_key, status, scheduled_at, action_id, created_at, updated_at)
                    VALUES (%d, %d, %s, %s, 'scheduled', %s, %d, %s, %s)
                    ON DUPLICATE KEY UPDATE action_id = IF(action_id IS NULL OR action_id = 0, VALUES(action_id), action_id), updated_at = VALUES(updated_at)",
                    (int) $order->get_id(),
                    $step_index + 1,
                    $channel,
                    $key,
                    $scheduled_at,
                    $action_id,
                    $now,
                    $now
                )
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
    }

    private function mark_delivery_attempts( $order, array $settings, int $step_index, int $target_time ) : void {
        global $wpdb;

        $this->ensure_delivery_rows( $order, $settings, $step_index, $target_time, 0 );
        $table = esc_sql( self::delivery_table_name() );
        $now = current_time( 'mysql', true );
        // Only treat 'sending' rows as claimable if their last attempt was more than
        // 5 minutes ago (handles processes that crashed mid-send). Otherwise another
        // process is actively working on this row — skip.
        $stale_cutoff = gmdate( 'Y-m-d H:i:s', time() - ( 5 * MINUTE_IN_SECONDS ) );

        foreach ( $this->enabled_channels( $settings ) as $channel ) {
            $key = $this->delivery_key( (int) $order->get_id(), $step_index, $channel, $target_time );
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name via esc_sql(); identifiers not parameterizable before WP 6.2.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned delivery state update; no caching needed for write query.
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE `{$table}` SET status = 'sending', attempted_at = %s, attempts = attempts + 1, updated_at = %s
                     WHERE idempotency_key = %s
                       AND ( status IN ('scheduled','failed') OR ( status = 'sending' AND ( attempted_at IS NULL OR attempted_at < %s ) ) )",
                    $now,
                    $now,
                    $key,
                    $stale_cutoff
                )
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
    }

    private function update_delivery_results( $order, array $settings, int $step_index, int $target_time, array $delivery ) : void {
        global $wpdb;

        $table = self::delivery_table_name();
        $now = current_time( 'mysql', true );
        $channels = $delivery['channels'] ?? [];

        foreach ( $this->enabled_channels( $settings ) as $channel ) {
            $result = is_array( $channels[ $channel ] ?? null ) ? $channels[ $channel ] : [
                'accepted' => false,
                'status'   => 'failed',
                'message'  => __( 'Channel did not return a delivery result.', 'codela-commerce-toolkit' ),
            ];
            if ( ! empty( $result['existing'] ) ) {
                continue;
            }
            $status = sanitize_key( (string) ( $result['status'] ?? 'failed' ) );
            $status = in_array( $status, [ 'sent', 'queued', 'deduplicated', 'failed' ], true ) ? $status : 'failed';
            $key = $this->delivery_key( (int) $order->get_id(), $step_index, $channel, $target_time );
            $sent_at = in_array( $status, [ 'sent', 'queued', 'deduplicated' ], true ) ? $now : null;
            $error = 'failed' === $status ? (string) ( $result['message'] ?? '' ) : '';

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned delivery state update; no caching needed for write query.
            $wpdb->update(
                $table,
                [
                    'status'     => $status,
                    'sent_at'    => $sent_at,
                    'last_error' => $error,
                    'updated_at' => $now,
                ],
                [ 'idempotency_key' => $key ],
                [ '%s', '%s', '%s', '%s' ],
                [ '%s' ]
            );
        }
    }

    private function mark_order_deliveries_skipped( int $order_id ) : void {
        global $wpdb;

        if ( $order_id <= 0 ) {
            return;
        }

        self::install_delivery_table();
        $table = esc_sql( self::delivery_table_name() );
        $now = current_time( 'mysql', true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned delivery state update; no caching needed for write query.
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE `{$table}` SET status = 'skipped', updated_at = %s WHERE order_id = %d AND status IN ('scheduled','sending','failed')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name via esc_sql(); identifiers not parameterizable before WP 6.2.
                $now,
                $order_id
            )
        );
    }

    private function get_existing_accepted_channels( int $order_id, int $step_index, int $target_time ) : array {
        global $wpdb;

        if ( $order_id <= 0 || $target_time <= 0 ) {
            return [];
        }

        self::install_delivery_table();
        $table = esc_sql( self::delivery_table_name() );
        $channels = [];
        foreach ( [ 'email', 'whatsapp', 'sms' ] as $channel ) {
            $key = $this->delivery_key( $order_id, $step_index, $channel, $target_time );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads plugin-owned delivery state by unique key.
            $status = (string) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT status FROM `{$table}` WHERE idempotency_key = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name via esc_sql(); identifiers not parameterizable before WP 6.2.
                    $key
                )
            );
            if ( in_array( $status, [ 'sent', 'queued', 'deduplicated' ], true ) ) {
                $channels[ $channel ] = $status;
            }
        }

        return $channels;
    }

    private function normalize_notification_result( $result ) : array {
        if ( true === $result ) {
            return [
                'accepted' => true,
                'status'   => 'sent',
                'message'  => '',
            ];
        }

        if ( is_string( $result ) ) {
            $normalized = strtolower( $result );
            if ( 'queued' === $normalized ) {
                return [
                    'accepted' => true,
                    'status'   => 'queued',
                    'message'  => $result,
                ];
            }

            if ( 0 === strpos( $normalized, 'anti-spam:' ) ) {
                return [
                    'accepted' => true,
                    'status'   => 'deduplicated',
                    'message'  => $result,
                ];
            }
        }

        return [
            'accepted' => false,
            'status'   => 'failed',
            'message'  => is_scalar( $result ) ? (string) $result : __( 'Unknown notification delivery result.', 'codela-commerce-toolkit' ),
        ];
    }

    private function log_reminder_delivery( $order, array $step, int $step_num, string $event, array $delivery ) : void {
        if ( ! function_exists( 'codela_log' ) ) {
            return;
        }

        $accepted = ! empty( $delivery['accepted'] );
        if ( $accepted && 'sent' === $event ) {
            do_action( 'codela_shop_did', 'pay' );
        }
        codela_log( 'payment-reminder', $event, $order->get_id(), [
            'title'    => sprintf(
                /* translators: 1: order ID, 2: reminder step number, 3: reminder label. */
                __( 'Payment reminder #%2$d for order #%1$d: %3$s', 'codela-commerce-toolkit' ),
                $order->get_id(),
                $step_num,
                (string) ( $step['label'] ?? '' )
            ),
            'severity' => $accepted ? 'success' : 'warning',
            'category' => 'finance',
            'status'   => $accepted ? 'accepted' : 'failed',
            'step'     => $step_num,
            'label'    => (string) ( $step['label'] ?? '' ),
            'channels' => $delivery['channels'] ?? [],
        ] );
    }

    private function send_reminder( $order, array $s, array $step, int $step_num, int $step_index = 0, int $target_time = 0 ) : array {
        $unsubscribe_email_url = function_exists( 'codela_consent_unsubscribe_url' )
            ? codela_consent_unsubscribe_url( (int) $order->get_id(), 'email', 'payment_reminder' )
            : '';
        $unsubscribe_whatsapp_url = function_exists( 'codela_consent_unsubscribe_url' )
            ? codela_consent_unsubscribe_url( (int) $order->get_id(), 'whatsapp', 'payment_reminder' )
            : '';
        $unsubscribe_sms_url = function_exists( 'codela_consent_unsubscribe_url' )
            ? codela_consent_unsubscribe_url( (int) $order->get_id(), 'sms', 'payment_reminder' )
            : '';

        $tokens = [
            '{order_id}'           => $order->get_order_number(),
            '{billing_first_name}' => $order->get_billing_first_name(),
            '{order_total}'        => $order->get_formatted_order_total(),
            '{payment_url}'        => $order->get_checkout_payment_url(),
            '{shop_name}'          => get_bloginfo('name'),
            '{reminder_label}'     => $step['label'] ?? '',
            '{unsubscribe_url}'    => $unsubscribe_email_url,
        ];
        $whatsapp_tokens = array_replace( $tokens, [ '{unsubscribe_url}' => $unsubscribe_whatsapp_url ] );
        $sms_tokens      = array_replace( $tokens, [ '{unsubscribe_url}' => $unsubscribe_sms_url ] );

        $enabled_channels = $this->enabled_channels( $s );
        $existing_accepted = $this->get_existing_accepted_channels( (int) $order->get_id(), $step_index, $target_time );
        $channel_results = [];
        $event_id = 'payment_reminder_' . (int) $order->get_id() . '_' . (int) $step_index . '_' . (int) $target_time;

        if ( ! empty($s['email_enabled']) ) {
            if ( isset( $existing_accepted['email'] ) ) {
                $channel_results['email'] = [
                    'accepted' => true,
                    'status'   => $existing_accepted['email'],
                    'message'  => __( 'Already accepted.', 'codela-commerce-toolkit' ),
                    'existing' => true,
                ];
            } elseif ( function_exists( 'codela_consent_check' ) && ! codela_consent_check( $order, 'email', 'payment_reminder' ) ) {
                $channel_results['email'] = $this->normalize_notification_result(
                    new \WP_Error( 'consent_denied', __( 'Customer has not consented to email contact.', 'codela-commerce-toolkit' ) )
                );
                $channel_results['email']['skipped_reason'] = 'consent_denied';
            } else {
            $email_to      = $order->get_billing_email();
            $email_subject = $this->render_reminder_text( $s['email_subject'], $tokens );
            $email_body    = $this->render_reminder_text( $s['email_body'], $tokens );

            if ( $unsubscribe_email_url && strpos( $email_body, '{unsubscribe_url}' ) === false && strpos( $email_body, $unsubscribe_email_url ) === false ) {
                $email_body .= "\n\n---\n" . sprintf(
                    /* translators: %s: unsubscribe URL */
                    __( 'To stop receiving payment reminders by email, click here: %s', 'codela-commerce-toolkit' ),
                    $unsubscribe_email_url
                );
            }

            if ( class_exists('\Codela\Modules\Notifications\Module') ) {
                $email_result = \Codela\Modules\Notifications\Module::notify([
                    'channel'        => 'email',
                    'to'             => $email_to,
                    'subject'        => $email_subject,
                    'message'        => $email_body,
                    'source'         => 'payment-reminder',
                    'order_id'       => $order->get_id(),
                    'recipient_type' => 'customer',
                    'recipient_name' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
                    'event_id'       => $event_id,
                    'purpose'        => 'payment_reminder',
                ]);
                $channel_results['email'] = $this->normalize_notification_result( $email_result );
            } else {
                $channel_results['email'] = $this->normalize_notification_result( wp_mail( $email_to, $email_subject, $email_body ) );
            }
            }
        }

        if ( ! empty($s['whatsapp_enabled']) ) {
            if ( isset( $existing_accepted['whatsapp'] ) ) {
                $channel_results['whatsapp'] = [
                    'accepted' => true,
                    'status'   => $existing_accepted['whatsapp'],
                    'message'  => __( 'Already accepted.', 'codela-commerce-toolkit' ),
                    'existing' => true,
                ];
            } elseif ( function_exists( 'codela_consent_check' ) && ! codela_consent_check( $order, 'whatsapp', 'payment_reminder' ) ) {
                $channel_results['whatsapp'] = $this->normalize_notification_result(
                    new \WP_Error( 'consent_denied', __( 'Customer has not consented to WhatsApp contact.', 'codela-commerce-toolkit' ) )
                );
                $channel_results['whatsapp']['skipped_reason'] = 'consent_denied';
            } elseif ( class_exists('\Codela\Modules\Notifications\Module') ) {
            $whatsapp_message = $this->render_reminder_text( $s['whatsapp_msg'], $whatsapp_tokens );
            if ( $unsubscribe_whatsapp_url && false === strpos( $whatsapp_message, $unsubscribe_whatsapp_url ) ) {
                $whatsapp_message .= "\n\n" . sprintf(
                    /* translators: %s: purpose-specific unsubscribe URL. */
                    __( 'To stop receiving payment reminders on this channel, use: %s', 'codela-commerce-toolkit' ),
                    $unsubscribe_whatsapp_url
                );
            }
            $whatsapp_result = \Codela\Modules\Notifications\Module::notify([
                'channel'        => 'whatsapp',
                'to'             => $order->get_billing_phone(),
                'message'        => $whatsapp_message,
                'source'         => 'payment-reminder',
                'order_id'       => $order->get_id(),
                'recipient_type' => 'customer',
                'recipient_name' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
                'event_id'       => $event_id,
                'purpose'        => 'payment_reminder',
            ]);
            $channel_results['whatsapp'] = $this->normalize_notification_result( $whatsapp_result );
            } else {
                $channel_results['whatsapp'] = $this->normalize_notification_result( __( 'Notifications module is not available.', 'codela-commerce-toolkit' ) );
            }
        }

        if ( ! empty($s['sms_enabled']) ) {
            if ( isset( $existing_accepted['sms'] ) ) {
                $channel_results['sms'] = [
                    'accepted' => true,
                    'status'   => $existing_accepted['sms'],
                    'message'  => __( 'Already accepted.', 'codela-commerce-toolkit' ),
                    'existing' => true,
                ];
            } elseif ( function_exists( 'codela_consent_check' ) && ! codela_consent_check( $order, 'sms', 'payment_reminder' ) ) {
                $channel_results['sms'] = $this->normalize_notification_result(
                    new \WP_Error( 'consent_denied', __( 'Customer has not consented to SMS contact.', 'codela-commerce-toolkit' ) )
                );
                $channel_results['sms']['skipped_reason'] = 'consent_denied';
            } elseif ( class_exists('\Codela\Modules\Notifications\Module') ) {
            $sms_message = $this->render_reminder_text( $s['sms_msg'], $sms_tokens );
            if ( $unsubscribe_sms_url && false === strpos( $sms_message, $unsubscribe_sms_url ) ) {
                $sms_message .= "\n\n" . sprintf(
                    /* translators: %s: purpose-specific unsubscribe URL. */
                    __( 'To stop receiving payment reminders on this channel, use: %s', 'codela-commerce-toolkit' ),
                    $unsubscribe_sms_url
                );
            }
            $sms_result = \Codela\Modules\Notifications\Module::notify([
                'channel'        => 'sms',
                'to'             => $order->get_billing_phone(),
                'message'        => $sms_message,
                'source'         => 'payment-reminder',
                'order_id'       => $order->get_id(),
                'recipient_type' => 'customer',
                'recipient_name' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
                'event_id'       => $event_id,
                'purpose'        => 'payment_reminder',
            ]);
            $channel_results['sms'] = $this->normalize_notification_result( $sms_result );
            } else {
                $channel_results['sms'] = $this->normalize_notification_result( __( 'Notifications module is not available.', 'codela-commerce-toolkit' ) );
            }
        }

        // Step is accepted if AT LEAST ONE channel succeeded.
        // (All-channels-must-succeed previously caused stuck pipelines: e.g. invalid
        // phone permanently failed WhatsApp/SMS, blocking email-only progress and
        // causing the same step to retry indefinitely.)
        $accepted = false;
        foreach ( $enabled_channels as $channel ) {
            if ( ! empty( $channel_results[ $channel ]['accepted'] ) ) {
                $accepted = true;
                break;
            }
        }

        if ( ! $accepted ) {
            return [
                'accepted' => false,
                'channels' => $channel_results,
            ];
        }

        $order_created = $order->get_date_created();
        $days_overdue  = $order_created ? max( 0, (int) floor( ( time() - $order_created->getTimestamp() ) / DAY_IN_SECONDS ) ) : 0;

        codela_webhooks_dispatch(
            'payment.overdue',
            [
                'order'    => codela_webhooks_order_payload( $order ),
                'customer' => codela_webhooks_customer_payload( $order ),
                'reminder' => [
                    'step'         => $step_num,
                    'label'        => (string) ( $step['label'] ?? '' ),
                    'hours_after'  => (int) ( $step['hours'] ?? 0 ),
                    'days_overdue' => $days_overdue,
                ],
            ]
        );

        /* translators: 1: payment reminder step number, 2: payment reminder step label. */
        $order->add_order_note( sprintf( __( 'Codela: payment reminder #%1$d sent (%2$s).', 'codela-commerce-toolkit' ), $step_num, $step['label'] ) );

        return [
            'accepted' => true,
            'channels' => $channel_results,
        ];
    }

    public function clear_order_tracking( $order_id ) {
        $this->unschedule_order_reminders( (int) $order_id );

        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
        if ( $order ) {
            $order->delete_meta_data( self::META_COUNT );
            $order->delete_meta_data( self::META_LAST );
            $order->delete_meta_data( self::META_SKIP );
            $order->save();
        }
    }

    public function handle_order_paid( $order_id ) : void {
        $this->mark_order_deliveries_converted( (int) $order_id );
        $this->clear_order_tracking( $order_id );
    }

    private function mark_order_deliveries_converted( int $order_id ) : void {
        global $wpdb;

        if ( $order_id <= 0 ) {
            return;
        }

        self::install_delivery_table();
        $table = esc_sql( self::delivery_table_name() );
        $now = current_time( 'mysql', true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned conversion attribution update; no caching needed for write query.
        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE `{$table}` SET converted_at = %s, updated_at = %s WHERE order_id = %d AND converted_at IS NULL AND status IN ('sent','queued','deduplicated')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name via esc_sql(); identifiers not parameterizable before WP 6.2.
                $now,
                $now,
                $order_id
            )
        );

        if ( $updated && function_exists( 'codela_log' ) ) {
            codela_log( 'payment-reminder', 'converted', $order_id, [
                'title'    => sprintf(
                    /* translators: %d: order ID. */
                    __( 'Payment reminder conversion attributed for order #%d.', 'codela-commerce-toolkit' ),
                    $order_id
                ),
                'severity' => 'success',
                'category' => 'finance',
                'status'   => 'converted',
            ] );
        }
    }

    private function apply_payment_reminder_state( int $order_id, string $target_state ) {
        $target_state = sanitize_key( $target_state );
        if ( $order_id <= 0 || ! in_array( $target_state, [ 'active', 'skipped' ], true ) ) {
            return new \WP_Error( 'invalid_payment_reminder_state', __( 'Payment reminder action requires a valid order and target state.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'payment_reminder_order_not_found', __( 'The linked order could not be found for the payment reminder action.', 'codela-commerce-toolkit' ) );
        }

        if ( 'skipped' === $target_state ) {
            $order->update_meta_data( self::META_SKIP, 1 );
            $order->save();
            $order->add_order_note( __( 'Codela Payment Reminder: reminder flow marked as skipped by canvas automation.', 'codela-commerce-toolkit' ) );
        } else {
            $order->delete_meta_data( self::META_SKIP );
            $order->save();
            $order->add_order_note( __( 'Codela Payment Reminder: reminder flow reactivated by canvas automation.', 'codela-commerce-toolkit' ) );
        }

        return true;
    }

    private function reset_payment_reminder_progress( int $order_id ) {
        if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
            return new \WP_Error(
                'missing_payment_reminder_order',
                __( 'Payment reminder reset action requires a valid order payload.', 'codela-commerce-toolkit' )
            );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error(
                'missing_payment_reminder_order',
                __( 'Linked order could not be loaded for payment reminder reset.', 'codela-commerce-toolkit' )
            );
        }

        $order->delete_meta_data( self::META_SKIP );
        $order->delete_meta_data( self::META_COUNT );
        $order->delete_meta_data( self::META_LAST );
        $order->save();
        $order->add_order_note( __( 'Codela Payment Reminder: reminder progress reset by canvas automation.', 'codela-commerce-toolkit' ) );

        return true;
    }

    private function send_payment_reminder_now( int $order_id ) {
        if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
            return new \WP_Error(
                'missing_payment_reminder_order',
                __( 'Payment reminder send action requires a valid order payload.', 'codela-commerce-toolkit' )
            );
        }

        $settings = $this->get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return new \WP_Error(
                'payment_reminder_disabled',
                __( 'Payment reminder module is currently disabled.', 'codela-commerce-toolkit' )
            );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error(
                'payment_reminder_order_not_found',
                __( 'The linked order could not be found for the payment reminder send action.', 'codela-commerce-toolkit' )
            );
        }

        if ( $order->get_meta( self::META_SKIP, true ) ) {
            return new \WP_Error(
                'payment_reminder_skipped',
                __( 'The linked order is currently skipped by the payment reminder flow.', 'codela-commerce-toolkit' )
            );
        }

        $reminders = (array) ( $settings['reminders'] ?? [] );
        $max       = max( 1, (int) ( $settings['max_reminders'] ?? 3 ) );
        $sent_count = (int) $order->get_meta( self::META_COUNT, true );

        if ( $sent_count >= $max ) {
            return new \WP_Error(
                'payment_reminder_limit_reached',
                __( 'All configured payment reminder steps have already been sent for the linked order.', 'codela-commerce-toolkit' )
            );
        }

        $step = $reminders[ $sent_count ] ?? null;
        if ( ! is_array( $step ) ) {
            return new \WP_Error(
                'payment_reminder_step_missing',
                __( 'The next configured payment reminder step could not be resolved.', 'codela-commerce-toolkit' )
            );
        }

        $channels_enabled = ! empty( $settings['email_enabled'] ) || ! empty( $settings['whatsapp_enabled'] ) || ! empty( $settings['sms_enabled'] );
        if ( ! $channels_enabled ) {
            return new \WP_Error(
                'payment_reminder_no_channels',
                __( 'No payment reminder delivery channel is enabled for this action.', 'codela-commerce-toolkit' )
            );
        }

        $target_time = $this->get_due_time_for_step_index( $order, $reminders, $sent_count );
        if ( $target_time <= 0 ) {
            $target_time = time();
        }

        $this->mark_delivery_attempts( $order, $settings, $sent_count, $target_time );
        $delivery = $this->send_reminder( $order, $settings, $step, $sent_count + 1, $sent_count, $target_time );
        $this->update_delivery_results( $order, $settings, $sent_count, $target_time, $delivery );
        if ( ! $delivery['accepted'] ) {
            $this->log_reminder_delivery( $order, $step, $sent_count + 1, 'failed', $delivery );
            return new \WP_Error(
                'payment_reminder_delivery_failed',
                __( 'Payment reminder could not be delivered through any enabled channel.', 'codela-commerce-toolkit' )
            );
        }

        $order->update_meta_data( self::META_COUNT, $sent_count + 1 );
        $order->update_meta_data( self::META_LAST, time() );
        $order->save();

        $this->log_reminder_delivery( $order, $step, $sent_count + 1, 'canvas_send_now', $delivery );

        return [
            'order_id' => $order_id,
            'step_num' => $sent_count + 1,
            'label'    => (string) ( $step['label'] ?? '' ),
        ];
    }

    public function handle_canvas_payment_reminder_state_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $target_state  = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( $order_id <= 0 || '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Payment reminder state action requires both an order payload and target state.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->apply_payment_reminder_state( $order_id, $target_state );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message(),
                0
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: 1: order ID, 2: target reminder state. */
                __( 'Payment reminder state for order #%1$d changed to %2$s.', 'codela-commerce-toolkit' ),
                $order_id,
                $target_state
            ),
            200
        );
    }

    public function handle_canvas_payment_reminder_progress_reset_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Payment reminder reset action requires an order payload.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->reset_payment_reminder_progress( $order_id );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message(),
                0
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %d: order ID. */
                __( 'Payment reminder progress reset for order #%d.', 'codela-commerce-toolkit' ),
                $order_id
            ),
            200
        );
    }

    public function handle_canvas_payment_reminder_send_now_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Payment reminder send action requires an order payload.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->send_payment_reminder_now( $order_id );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message(),
                0
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: 1: order ID, 2: reminder step number. */
                __( 'Payment reminder #%2$d sent immediately for order #%1$d.', 'codela-commerce-toolkit' ),
                $order_id,
                (int) ( $result['step_num'] ?? 0 )
            ),
            200
        );
    }

    /** Exact token renderer used by dispatch and the read-only preview. */
    private function render_reminder_text( string $template, array $tokens ): string {
        return str_replace( array_keys( $tokens ), array_values( $tokens ), $template );
    }

    public function preview_messages( $order ): array {
        $s = $this->get_settings();
        $step = (array) ( $s['reminders'][0] ?? [] );
        $tokens = [
            '{order_id}' => $order->get_order_number(),
            '{billing_first_name}' => $order->get_billing_first_name(),
            '{order_total}' => $order->get_formatted_order_total(),
            '{payment_url}' => 'https://example.com/pay',
            '{shop_name}' => get_bloginfo( 'name' ),
            '{reminder_label}' => (string) ( $step['label'] ?? '' ),
            '{unsubscribe_url}' => 'https://example.com/unsubscribe',
        ];
        $messages = [];
        foreach ( [ 'email', 'whatsapp', 'sms' ] as $channel ) {
            $key = 'email' === $channel ? 'email_body' : $channel . '_msg';
            $messages[] = [
                'channel' => $channel, 'enabled' => ! empty( $s['enabled'] ) && ! empty( $s[ $channel . '_enabled' ] ),
                'subject' => 'email' === $channel ? $this->render_reminder_text( (string) ( $s['email_subject'] ?? '' ), $tokens ) : '',
                'message' => $this->render_reminder_text( (string) ( $s[ $key ] ?? '' ), $tokens ),
            ];
        }
        return $messages;
    }

}

