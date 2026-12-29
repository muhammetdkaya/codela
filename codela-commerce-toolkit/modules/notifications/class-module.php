<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Notification audit entries are stored in a module-owned custom table with sanitized table names.
namespace Codela\Modules\Notifications;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'notifications';
    private const LOG_RETENTION_LIMIT = 5000;
    private const LOG_CLEANUP_THRESHOLD = 5500;
    private const LOG_TABLE_SCHEMA_VERSION = '20260504_1';

    private static function debug( string $label, array $payload = [] ): void {
        if ( ! defined( 'CODELA_FLOWBOARD_STATE_DEBUG' ) || ! CODELA_FLOWBOARD_STATE_DEBUG ) {
            return;
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log(
                'notifications',
                'debug',
                null,
                [
                    'title'   => 'Notifications debug: ' . $label,
                    'payload' => $payload,
                ]
            );
        }
    }

    public static function get_order_notification_event_map(): array {
        return [
            'new_order'         => [
                'label'          => __( 'New Order', 'codela-commerce-toolkit' ),
                'recipient'      => __( 'Admin', 'codela-commerce-toolkit' ),
                'recipient_type' => 'admin',
            ],
            'status_on-hold'    => [
                'label'          => __( 'On Hold', 'codela-commerce-toolkit' ),
                'recipient'      => __( 'Customer', 'codela-commerce-toolkit' ),
                'recipient_type' => 'customer',
            ],
            'status_processing' => [
                'label'          => __( 'Processing', 'codela-commerce-toolkit' ),
                'recipient'      => __( 'Customer', 'codela-commerce-toolkit' ),
                'recipient_type' => 'customer',
            ],
            'status_shipped'    => [
                'label'          => __( 'Shipped', 'codela-commerce-toolkit' ),
                'recipient'      => __( 'Customer', 'codela-commerce-toolkit' ),
                'recipient_type' => 'customer',
            ],
            'status_pickup'     => [
                'label'          => __( 'Ready for pickup', 'codela-commerce-toolkit' ),
                'recipient'      => __( 'Customer', 'codela-commerce-toolkit' ),
                'recipient_type' => 'customer',
            ],
            'status_completed'  => [
                'label'          => __( 'Completed', 'codela-commerce-toolkit' ),
                'recipient'      => __( 'Customer', 'codela-commerce-toolkit' ),
                'recipient_type' => 'customer',
            ],
            'status_cancelled'  => [
                'label'          => __( 'Cancelled', 'codela-commerce-toolkit' ),
                'recipient'      => __( 'Customer', 'codela-commerce-toolkit' ),
                'recipient_type' => 'customer',
            ],
            'status_refunded'   => [
                'label'          => __( 'Refunded', 'codela-commerce-toolkit' ),
                'recipient'      => __( 'Customer', 'codela-commerce-toolkit' ),
                'recipient_type' => 'customer',
            ],
        ];
    }

    public static function get_order_notification_defaults(): array {
        $region_default = function_exists( 'codela_region_default' ) ? 'codela_region_default' : null;
        $pick = static function( array $texts ) use ( $region_default ): string {
            if ( is_callable( $region_default ) ) {
                return (string) $region_default( $texts );
            }
            return (string) reset( $texts );
        };

        return [
            'notify_customer' => [
                'whatsapp' => 0,
                'sms'      => 0,
            ],
            'enabled_events'  => [
                'whatsapp' => [ 'new_order', 'status_processing', 'status_shipped', 'status_completed', 'status_cancelled' ],
                'sms'      => [ 'new_order', 'status_processing', 'status_shipped', 'status_completed' ],
            ],
            'templates'       => [
                'whatsapp' => [
                    'new_order'         => $pick( [ 'TR' => "*Yeni Sipariş Alındı!*\nSipariş No: #{order_id}\nMüşteri: {customer_name}\nToplam: {order_total}\nÜrünler: {order_items}", 'en' => "*New Order Received!*\nOrder No: #{order_id}\nCustomer: {customer_name}\nTotal: {order_total}\nItems: {order_items}" ] ),
                    'status_processing' => $pick( [ 'TR' => "*Siparişiniz Hazırlanıyor*\nSipariş No: #{order_id}\nSaygılarımızla, {site_name}", 'en' => "*Your Order Is Being Processed*\nOrder No: #{order_id}\nBest regards, {site_name}" ] ),
                    'status_completed'  => $pick( [ 'TR' => "*Siparişiniz Tamamlandı!*\nSipariş No: #{order_id}\nTeşekkürler, {customer_name}!", 'en' => "*Your Order Is Complete!*\nOrder No: #{order_id}\nThank you, {customer_name}!" ] ),
                    'status_shipped'    => $pick( [ 'TR' => "*Siparişiniz Kargoya Verildi*\nSipariş No: #{order_id}\nSaygılarımızla, {site_name}", 'en' => "*Your Order Has Been Shipped*\nOrder No: #{order_id}\nBest regards, {site_name}" ] ),
                    'status_pickup'     => $pick( [ 'TR' => "*Siparişiniz Hazır*\nSipariş No: #{order_id}\nMağazamızdan teslim alabilirsiniz. {site_name}", 'en' => "*Your Order Is Ready*\nOrder No: #{order_id}\nYou can collect it from our store. {site_name}" ] ),
                    'status_cancelled'  => $pick( [ 'TR' => "*Sipariş İptal Edildi*\nSipariş No: #{order_id}\nDetaylar için bizimle iletişime geçebilirsiniz.", 'en' => "*Order Cancelled*\nOrder No: #{order_id}\nYou can contact us for details." ] ),
                    'status_refunded'   => $pick( [ 'TR' => "*İade Süreci Başlatıldı*\nSipariş No: #{order_id}\nİade süreciniz başlatıldı.", 'en' => "*Refund Process Started*\nOrder No: #{order_id}\nYour refund process has been started." ] ),
                    'status_on-hold'    => $pick( [ 'TR' => "*Siparişiniz Beklemede*\nSipariş No: #{order_id}\nÖdeme onayı bekleniyor.", 'en' => "*Your Order Is On Hold*\nOrder No: #{order_id}\nWaiting for payment confirmation." ] ),
                ],
                'sms'      => [
                    'new_order'         => $pick( [ 'TR' => 'Yeni sipariş alındı. Sipariş No: #{order_id} Toplam: {order_total}', 'en' => 'New order received. Order No: #{order_id} Total: {order_total}' ] ),
                    'status_processing' => $pick( [ 'TR' => 'Siparişiniz hazırlanıyor. Sipariş No: #{order_id}', 'en' => 'Your order is being processed. Order No: #{order_id}' ] ),
                    'status_completed'  => $pick( [ 'TR' => 'Siparişiniz tamamlandı. Sipariş No: #{order_id}. Teşekkürler!', 'en' => 'Your order is complete. Order No: #{order_id}. Thank you!' ] ),
                    'status_shipped'    => $pick( [ 'TR' => 'Siparişiniz kargoya verildi. Sipariş No: #{order_id}', 'en' => 'Your order has been shipped. Order No: #{order_id}' ] ),
                    'status_pickup'     => $pick( [ 'TR' => 'Siparişiniz hazır, mağazamızdan teslim alabilirsiniz. Sipariş No: #{order_id}', 'en' => 'Your order is ready to be collected from our store. Order No: #{order_id}' ] ),
                    'status_cancelled'  => $pick( [ 'TR' => 'Siparişiniz iptal edildi. Sipariş No: #{order_id}. Detaylar için bizimle iletişime geçin.', 'en' => 'Your order was cancelled. Order No: #{order_id}. Contact us for details.' ] ),
                    'status_refunded'   => $pick( [ 'TR' => 'İade süreciniz başlatıldı. Sipariş No: #{order_id}', 'en' => 'Your refund has been initiated. Order No: #{order_id}' ] ),
                    'status_on-hold'    => $pick( [ 'TR' => 'Siparişiniz beklemede. Sipariş No: #{order_id}', 'en' => 'Your order is on hold. Order No: #{order_id}' ] ),
                ],
            ],
        ];
    }

    private static function get_order_notification_option(): array {
        $raw = get_option( 'codela_order_notifications_settings', null );
        $raw = function_exists( 'codela_b64_unserialize' )
            ? codela_b64_unserialize( $raw )
            : ( is_array( $raw ) ? $raw : maybe_unserialize( $raw ) );

        return is_array( $raw ) ? $raw : [];
    }

    private static function get_legacy_channel_order_settings( string $channel ): array {
        $option = 'whatsapp' === $channel ? 'codela_whatsapp_settings' : 'codela_sms_settings';
        $raw    = get_option( $option, null );
        $raw    = function_exists( 'codela_b64_unserialize' )
            ? codela_b64_unserialize( $raw )
            : ( is_array( $raw ) ? $raw : maybe_unserialize( $raw ) );

        return is_array( $raw ) ? $raw : [];
    }

    private static function order_notification_template_is_render_error( string $template ): bool {
        $needles = [
            'Ayar sayfası yüklenirken bir hata oluştu',
            'Ayar sayfasi yuklenirken bir hata olustu',
            'An error occurred while loading the settings page.',
            '&lt;/div&gt;',
            '<div class="codela-card"',
            'class="codela-card"',
            'wpbody-content',
            'wpfooter',
            'wp-admin/load-scripts.php',
            'wp-auth-check-wrap',
            'codela-admin-js-extra',
            'WooCommerce Tracks',
            '<!DOCTYPE html',
            '</html>',
        ];

        foreach ( $needles as $needle ) {
            if ( false !== strpos( $template, $needle ) ) {
                return true;
            }
        }

        return false;
    }

    private static function normalize_order_notification_settings( array $raw, bool $use_legacy = false ): array {
        $defaults     = self::get_order_notification_defaults();
        $event_keys   = array_keys( self::get_order_notification_event_map() );
        $settings     = $defaults;
        $channel_list = [ 'whatsapp', 'sms' ];

        if ( $use_legacy ) {
            foreach ( $channel_list as $channel ) {
                $legacy = self::get_legacy_channel_order_settings( $channel );
                if ( array_key_exists( 'notify_customer', $legacy ) ) {
                    $settings['notify_customer'][ $channel ] = ! empty( $legacy['notify_customer'] ) ? 1 : 0;
                }
                if ( ! empty( $legacy['enabled_events'] ) && is_array( $legacy['enabled_events'] ) ) {
                    $settings['enabled_events'][ $channel ] = array_values( array_intersect( array_map( 'sanitize_key', $legacy['enabled_events'] ), $event_keys ) );
                }
                if ( ! empty( $legacy['templates'] ) && is_array( $legacy['templates'] ) ) {
                    foreach ( $legacy['templates'] as $event_key => $template ) {
                        $event_key = sanitize_key( (string) $event_key );
                        $template  = is_string( $template ) ? sanitize_textarea_field( $template ) : '';
                        if ( in_array( $event_key, $event_keys, true ) && '' !== trim( $template ) && ! self::order_notification_template_is_render_error( $template ) ) {
                            $settings['templates'][ $channel ][ $event_key ] = $template;
                        }
                    }
                }
            }
        }

        foreach ( $channel_list as $channel ) {
            if ( isset( $raw['notify_customer'] ) && is_array( $raw['notify_customer'] ) && array_key_exists( $channel, $raw['notify_customer'] ) ) {
                $settings['notify_customer'][ $channel ] = ! empty( $raw['notify_customer'][ $channel ] ) ? 1 : 0;
            }

            if ( isset( $raw['enabled_events'] ) && is_array( $raw['enabled_events'] ) && array_key_exists( $channel, $raw['enabled_events'] ) ) {
                $posted_events = is_array( $raw['enabled_events'][ $channel ] ) ? $raw['enabled_events'][ $channel ] : [];
                $events        = [];
                foreach ( $posted_events as $event_key ) {
                    $event_key = sanitize_key( (string) $event_key );
                    if ( in_array( $event_key, $event_keys, true ) ) {
                        $events[] = $event_key;
                    }
                }
                $settings['enabled_events'][ $channel ] = array_values( array_unique( $events ) );
            }

            if ( isset( $raw['templates'][ $channel ] ) && is_array( $raw['templates'][ $channel ] ) ) {
                foreach ( $raw['templates'][ $channel ] as $event_key => $template ) {
                    $event_key = sanitize_key( (string) $event_key );
                    if ( ! in_array( $event_key, $event_keys, true ) ) {
                        continue;
                    }
                    $template = is_string( $template ) ? sanitize_textarea_field( $template ) : '';
                    if ( '' !== trim( $template ) && ! self::order_notification_template_is_render_error( $template ) ) {
                        $settings['templates'][ $channel ][ $event_key ] = $template;
                    }
                }
            }
        }

        foreach ( $channel_list as $channel ) {
            if ( ! isset( $raw['notify_customer'] ) || ! is_array( $raw['notify_customer'] ) || ! array_key_exists( $channel, $raw['notify_customer'] ) ) {
                $customer_events = array_filter( (array) ( $settings['enabled_events'][ $channel ] ?? [] ), static function( $event_key ) {
                    return 'new_order' !== $event_key;
                } );
                $settings['notify_customer'][ $channel ] = ! empty( $customer_events ) ? 1 : 0;
            }
        }

        return $settings;
    }

    public static function get_order_notification_settings(): array {
        $raw = self::get_order_notification_option();
        return self::normalize_order_notification_settings( $raw, empty( $raw ) );
    }

    public static function sanitize_order_notification_settings_for_save( array $raw ): array {
        $settings = self::normalize_order_notification_settings( $raw, false );
        $preserve_channels = isset( $raw['preserve_channels'] ) && is_array( $raw['preserve_channels'] )
            ? array_map( 'sanitize_key', array_keys( $raw['preserve_channels'] ) )
            : [];
        $previous_settings = null;

        foreach ( [ 'whatsapp', 'sms' ] as $channel ) {
            if ( in_array( $channel, $preserve_channels, true ) ) {
                if ( null === $previous_settings ) {
                    $previous_settings = self::get_order_notification_settings();
                }
                $settings['enabled_events'][ $channel ]  = is_array( $previous_settings['enabled_events'][ $channel ] ?? null )
                    ? $previous_settings['enabled_events'][ $channel ]
                    : [];
                $settings['notify_customer'][ $channel ] = ! empty( $previous_settings['notify_customer'][ $channel ] ) ? 1 : 0;
                continue;
            }

            if ( ! isset( $raw['enabled_events'] ) || ! is_array( $raw['enabled_events'] ) || ! array_key_exists( $channel, $raw['enabled_events'] ) ) {
                $settings['enabled_events'][ $channel ] = [];
            }
            $customer_events = array_filter( (array) ( $settings['enabled_events'][ $channel ] ?? [] ), static function( $event_key ) {
                return 'new_order' !== $event_key;
            } );
            $settings['notify_customer'][ $channel ] = ! empty( $customer_events ) ? 1 : 0;
        }
        return $settings;
    }

    public static function save_order_notification_settings( array $settings ): bool {
        return self::save_sanitized_order_notification_settings(
            self::sanitize_order_notification_settings_for_save( $settings )
        );
    }

    public static function save_sanitized_order_notification_settings( array $settings ): bool {
        return (bool) update_option(
            'codela_order_notifications_settings',
            function_exists( 'codela_b64_serialize' ) ? codela_b64_serialize( $settings ) : $settings,
            false
        );
    }

    public function init() {
        add_action( 'init', [ $this, 'register_log_cpt' ], 1 );
        add_action( 'init', [ __CLASS__, 'maybe_install_log_table' ], 2 );
        // Cron: temizlik (200 siniri, gunluk)
        add_action( 'codela_notify_log_cleanup', [ __CLASS__, 'run_log_cleanup' ] );
        // Cron: siraya alinan bildirimlerin teslimcisi
        add_action( 'codela_queued_notification', [ __CLASS__, 'handle_queued_notification' ] );
        // WooCommerce native email logging â€” hooks into WC mailer after send.
        add_action( 'woocommerce_email_sent', [ __CLASS__, 'log_wc_native_email' ], 10, 10 );
        // GDPR: data export and erase for notification log entries.
        add_filter( 'wp_privacy_personal_data_exporters', [ __CLASS__, 'register_privacy_exporters' ] );
        add_filter( 'wp_privacy_personal_data_erasers',   [ __CLASS__, 'register_privacy_erasers' ] );
        add_action( 'admin_post_codela_notify_log_clear_all', [ $this, 'handle_clear_logs' ] );
    }

    public function handle_clear_logs(): void {
        check_admin_referer( 'codela_notify_log_action' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }
        self::clear_logs();
        wp_safe_redirect( add_query_arg(
            [ 'page' => 'codela-commerce-toolkit', 'view' => 'brain', 'tab' => 'notifications', 'cleared' => '1', '_wpnonce' => wp_create_nonce( 'codela_notifications_manage_view' ) ],
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    /**
     * CPT kaydi - statik olarak da cagrilabilir (parent modul aktif olmasa bile).
     */
    public static function register_log_cpt(): void {
        register_post_type( 'codela_notify_log', [
            'public'        => false,
            'show_ui'       => false,
            'show_in_menu'  => false,
            'show_in_rest'  => false,
            'supports'      => [ 'title', 'editor' ],
            'labels'        => [ 'name' => 'Notification Log', 'singular_name' => 'Notification Log' ],
        ] );
    }

    public static function log_table_name(): string {
        global $wpdb;
        return preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix ) . 'codela_notify_logs';
    }

    public static function maybe_install_log_table(): void {
        $installed = (string) get_option( 'codela_notify_log_table_schema', '' );
        if ( self::LOG_TABLE_SCHEMA_VERSION === $installed ) {
            return;
        }

        global $wpdb;
        $table           = self::log_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            created_at datetime NOT NULL,
            created_at_gmt datetime NOT NULL,
            channel varchar(20) NOT NULL,
            recipient_masked varchar(191) NOT NULL DEFAULT '',
            recipient_hash char(64) NOT NULL DEFAULT '',
            recipient_type varchar(20) NOT NULL DEFAULT '',
            recipient_label varchar(191) NOT NULL DEFAULT '',
            source varchar(191) NOT NULL DEFAULT '',
            subject varchar(255) NOT NULL DEFAULT '',
            message longtext NOT NULL,
            success tinyint(1) NOT NULL DEFAULT 0,
            error text DEFAULT NULL,
            event_id varchar(191) NOT NULL DEFAULT '',
            message_hash char(40) NOT NULL DEFAULT '',
            subject_hash char(40) NOT NULL DEFAULT '',
            title varchar(191) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            KEY created_at (created_at),
            KEY success_created (success, created_at),
            KEY channel (channel),
            KEY event_id (event_id),
            KEY source (source),
            KEY recipient_hash (recipient_hash)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
        update_option( 'codela_notify_log_table_schema', self::LOG_TABLE_SCHEMA_VERSION, false );
    }

    /**
     * Eski kayitlari temizle - WP-Cron uzerinden calisir, sayfa yukunde degil.
     * 200 sinirini asan eski kayitlar silinir.
     */
    public static function run_log_cleanup(): void {
        global $wpdb;
        self::maybe_install_log_table();
        $table = esc_sql( self::log_table_name() );

        // Cron cleanup intentionally operates on the plugin-owned notification log table.
        $total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
        if ( $total <= self::LOG_RETENTION_LIMIT ) {
            return;
        }
        $to_delete = $total - self::LOG_RETENTION_LIMIT;
        $old_ids   = $wpdb->get_col( $wpdb->prepare(
            "SELECT id FROM {$table} ORDER BY created_at ASC LIMIT %d",
            $to_delete
        ) );
        if ( empty( $old_ids ) ) {
            return;
        }

        $delete_ids = array_map( 'intval', $old_ids );
        foreach ( $delete_ids as $delete_id ) {
            $wpdb->delete( $table, [ 'id' => $delete_id ], [ '%d' ] );
        }
    }

    public static function clear_logs(): void {
        global $wpdb;
        self::maybe_install_log_table();
        $table = esc_sql( self::log_table_name() );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin maintenance action for plugin-owned notification logs.
        $wpdb->query( "DELETE FROM {$table}" );

        // Also remove legacy CPT rows if the site had records from older builds.
        $postmeta_table = esc_sql( preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->postmeta ) );
        $posts_table    = esc_sql( preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->posts ) );
        // Admin maintenance action for legacy plugin-owned notification CPT rows.
        $wpdb->query( $wpdb->prepare( "DELETE pm FROM {$postmeta_table} pm INNER JOIN {$posts_table} p ON p.ID = pm.post_id WHERE p.post_type = %s", 'codela_notify_log' ) );
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$posts_table} WHERE post_type = %s", 'codela_notify_log' ) );
    }

    public static function get_admin_log_counts(): array {
        global $wpdb;
        self::maybe_install_log_table();
        $table = esc_sql( self::log_table_name() );

        $counts = [
            'total'    => 0,
            'success'  => 0,
            'failed'   => 0,
            'channels' => [],
        ];

        // Admin KPI aggregation over plugin-owned notification log table.
        $status_rows = (array) $wpdb->get_results( "SELECT success, COUNT(*) AS cnt FROM {$table} GROUP BY success" );
        foreach ( $status_rows as $row ) {
            $cnt = (int) ( $row->cnt ?? 0 );
            $counts['total'] += $cnt;
            if ( ! empty( $row->success ) ) {
                $counts['success'] += $cnt;
            } else {
                $counts['failed'] += $cnt;
            }
        }

        $channel_rows = (array) $wpdb->get_results( "SELECT channel, COUNT(*) AS cnt FROM {$table} GROUP BY channel" );
        foreach ( $channel_rows as $row ) {
            $channel = sanitize_key( (string) ( $row->channel ?? '' ) );
            if ( '' !== $channel ) {
                $counts['channels'][ $channel ] = (int) ( $row->cnt ?? 0 );
            }
        }

        return $counts;
    }

    public static function get_admin_log_items( int $limit = 5000 ): array {
        global $wpdb;
        self::maybe_install_log_table();
        $table = esc_sql( self::log_table_name() );
        $limit = max( 1, min( self::LOG_RETENTION_LIMIT, $limit ) );

        // Admin list query over plugin-owned notification log table.
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} ORDER BY created_at DESC, id DESC LIMIT %d",
                $limit
            ),
            ARRAY_A
        );

        return array_map( [ __CLASS__, 'row_to_log_object' ], $rows );
    }

    public static function count_failed_logs_since( string $since_gmt = '' ): int {
        return self::count_logs_by_success( false, $since_gmt );
    }

    public static function count_success_logs_since( string $since_gmt = '' ): int {
        return self::count_logs_by_success( true, $since_gmt );
    }

    public static function get_last_log_gmt(): string {
        global $wpdb;
        self::maybe_install_log_table();
        $table = esc_sql( self::log_table_name() );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Brain health snapshot over plugin-owned notification log table.
        return (string) $wpdb->get_var( "SELECT created_at_gmt FROM {$table} ORDER BY created_at_gmt DESC, id DESC LIMIT 1" );
    }

    private static function count_logs_by_success( bool $success, string $since_gmt = '' ): int {
        global $wpdb;
        self::maybe_install_log_table();
        $table = esc_sql( self::log_table_name() );
        $flag  = $success ? 1 : 0;

        if ( '' === $since_gmt ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Brain signal count over plugin-owned notification log table.
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE success = %d", $flag ) );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Brain signal count over plugin-owned notification log table.
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE success = %d AND created_at_gmt >= %s", $flag, $since_gmt ) );
    }

    public static function get_recent_log_rows( array $args = [] ): array {
        global $wpdb;
        self::maybe_install_log_table();
        $table   = esc_sql( self::log_table_name() );
        $limit   = max( 1, min( 500, absint( $args['limit'] ?? 200 ) ) );
        $success = array_key_exists( 'success', $args ) ? (int) (bool) $args['success'] : null;
        $since   = sanitize_text_field( (string) ( $args['since_gmt'] ?? '' ) );

        if ( null !== $success && '' !== $since ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Read-only diagnostics over plugin-owned notification log table.
            return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE success = %d AND created_at_gmt >= %s ORDER BY created_at_gmt DESC, id DESC LIMIT %d", $success, $since, $limit ), ARRAY_A );
        }

        if ( null !== $success ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Read-only diagnostics over plugin-owned notification log table.
            return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE success = %d ORDER BY created_at_gmt DESC, id DESC LIMIT %d", $success, $limit ), ARRAY_A );
        }

        if ( '' !== $since ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Read-only diagnostics over plugin-owned notification log table.
            return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE created_at_gmt >= %s ORDER BY created_at_gmt DESC, id DESC LIMIT %d", $since, $limit ), ARRAY_A );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Read-only diagnostics over plugin-owned notification log table.
        return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY created_at_gmt DESC, id DESC LIMIT %d", $limit ), ARRAY_A );
    }

    public static function row_to_log_object( array $row ): \stdClass {
        $success = ! empty( $row['success'] );
        $id      = (int) ( $row['id'] ?? 0 );
        $created = (string) ( $row['created_at'] ?? '' );

        $log = (object) [
            'ID'            => $id,
            'post_title'    => (string) ( $row['title'] ?? '' ),
            'post_content'  => (string) ( $row['message'] ?? '' ),
            'post_status'   => $success ? 'publish' : 'draft',
            'post_date'     => $created,
            'post_date_gmt' => (string) ( $row['created_at_gmt'] ?? $created ),
            'notify_meta'   => [
                '_notify_channel'         => sanitize_key( (string) ( $row['channel'] ?? '' ) ),
                '_notify_phone_masked'    => (string) ( $row['recipient_masked'] ?? '' ),
                '_notify_recipient_hash'  => (string) ( $row['recipient_hash'] ?? '' ),
                '_notify_source'          => (string) ( $row['source'] ?? '' ),
                '_notify_recipient_type'  => sanitize_key( (string) ( $row['recipient_type'] ?? '' ) ),
                '_notify_recipient_label' => (string) ( $row['recipient_label'] ?? '' ),
                '_notify_message_hash'    => (string) ( $row['message_hash'] ?? '' ),
                '_notify_subject_hash'    => (string) ( $row['subject_hash'] ?? '' ),
                '_notify_error'           => (string) ( $row['error'] ?? '' ),
                '_notify_event_id'        => (string) ( $row['event_id'] ?? '' ),
                '_notify_subject'         => (string) ( $row['subject'] ?? '' ),
            ],
        ];

        return $log;
    }

    // Global dispatcher

    /**
     * Tum modullerin ortak bildirim giris noktasi.
     * channel: 'whatsapp' | 'sms' | 'email'
     */
    public static function notify( array $args ) {
        $channel  = sanitize_key( (string) ( $args['channel'] ?? 'whatsapp' ) );
        $to_raw   = (string) ( $args['to'] ?? '' );
        $to       = 'email' === $channel ? sanitize_email( $to_raw ) : trim( sanitize_text_field( $to_raw ) );
        $message  = 'email' === $channel
            ? trim( wp_kses_post( (string) ( $args['message'] ?? '' ) ) )
            : trim( sanitize_textarea_field( (string) ( $args['message'] ?? '' ) ) );
        $source   = sanitize_text_field( (string) ( $args['source'] ?? 'general' ) );
        $subject  = self::sanitize_mail_subject( (string) ( $args['subject'] ?? '' ) );
        $event_id = sanitize_text_field( (string) ( $args['event_id'] ?? '' ) );
        $order_id = absint( $args['order_id'] ?? 0 );
        $purpose  = sanitize_key( (string) ( $args['purpose'] ?? self::infer_notification_purpose( $source ) ) );
        if ( '' === $purpose ) {
            $purpose = 'transactional';
        }

        if ( ! in_array( $channel, [ 'whatsapp', 'sms', 'email' ], true ) ) {
            return __( 'Error: Invalid notification channel.', 'codela-commerce-toolkit' );
        }

        if ( '' === $event_id ) {
            $event_id = self::build_event_id( $source, $order_id, $subject, $message, (string) ( $args['recipient_type'] ?? '' ) );
        }

        $args['channel']  = $channel;
        $args['to']       = $to;
        $args['message']  = $message;
        $args['source']   = $source;
        $args['subject']  = $subject;
        $args['event_id'] = $event_id;
        $args['purpose']  = $purpose;

        $recipient_type  = self::resolve_recipient_type_for_log( $source, $to, $order_id, (string) ( $args['recipient_type'] ?? '' ) );
        $recipient_label = self::resolve_recipient_label_for_log( $recipient_type, $source, $to, $order_id, (string) ( $args['recipient_name'] ?? '' ) );

        // Somebody who bought in a marketplace hears from the marketplace; the shop may not write to them.
        if ( $order_id > 0 && 'customer' === $recipient_type ) {
            $order = wc_get_order( $order_id );
            if ( $order instanceof \WC_Order && \Codela\Modules\Marketplaces\Markets::is( $order ) ) {
                return 'skipped_market';
            }
        }

        // Anti-spam: order_id dahil ayni siparis 10 sn icinde iki kez gonderilmez.
        // order_id olmayan genel bildirimler icin 0 kullanilir.
        $spam_scope = '' !== $event_id ? $event_id : sha1( $subject . '|' . $message );
        $spam_key   = 'codela_notify_spam_' . md5( $channel . '|' . $source . '|' . $to . '|' . $order_id . '|' . $spam_scope );
        // Canvas test mode: skip anti-spam and rate limiter.
        $is_canvas_test = ! empty( $args['_is_canvas_test'] );

        if ( ! $is_canvas_test && get_transient( $spam_key ) ) {
            return __( 'Anti-spam: The same notification cannot be sent again within 10 seconds.', 'codela-commerce-toolkit' );
        }

        // Rate limiter: bypass for canvas tests and cron queue deliveries.
        if ( ! $is_canvas_test && empty( $args['_from_queue'] ) ) {
            $rate = self::get_rate_limit_profile( $channel );
            if ( $rate['limit'] > 0 ) {
                $rate_key   = 'codela_rate_' . md5( $channel . '|' . $to );
                $rate_count = (int) get_transient( $rate_key );
                $next_count = $rate_count + 1;
                set_transient( $rate_key, $next_count, $rate['window'] );

                if ( $rate_count >= $rate['limit'] ) {
                    $queue_position = max( 1, $next_count - $rate['limit'] );
                    $delay          = self::calculate_queue_delay( $queue_position, $rate );
                    $args['_queued_at']       = time();
                    $args['_queue_position']  = $queue_position;
                    $args['_queue_delay_sec'] = $delay;
                    wp_schedule_single_event( time() + $delay, 'codela_queued_notification', [ $args ] );
                    return 'queued';
                }
            }
        }

        // 1. Eksik veri
        $errors = [];
        if ( empty( $to ) ) {
            $errors[] = __( 'The recipient address or number was not found.', 'codela-commerce-toolkit' );
        }
        if ( empty( $message ) ) {
            $errors[] = __( 'The template text is empty.', 'codela-commerce-toolkit' );
        }

        if ( ! empty( $errors ) ) {
            $err = sprintf(
                /* translators: %s: one or more notification validation errors. */
                __( 'Error: %s', 'codela-commerce-toolkit' ),
                implode( ' ', $errors )
            );
            self::write_log( $channel, $to ?: '-', $message ?: '-', false, $source, $subject, $err, $recipient_type, $recipient_label, $event_id );
            return $err;
        }

        // 2. Plugin yuklu mu?
        if ( ! function_exists( 'codela_suite' ) ) {
            $err = __( 'System error: Codela Suite could not be loaded.', 'codela-commerce-toolkit' );
            self::write_log( $channel, $to, $message, false, $source, $subject, $err, $recipient_type, $recipient_label, $event_id );
            return $err;
        }

        if (
            ! in_array( $purpose, [ 'transactional', 'order_update', 'order_updates' ], true )
            && $order_id > 0
            && 'customer' === $recipient_type
            && function_exists( 'codela_consent_check' )
            && ! codela_consent_check( $order_id, $channel, $purpose ?: 'marketing' )
        ) {
            $err = __( 'Skipped: customer has not granted commercial-message consent for this channel.', 'codela-commerce-toolkit' );
            self::write_log( $channel, $to, $message, false, $source, $subject, $err, $recipient_type, $recipient_label, $event_id );
            return 'skipped_consent';
        }

        // 3. Email kanali
        if ( $channel === 'email' ) {
            if ( ! is_email( $to ) ) {
                $err = __( 'Invalid email address.', 'codela-commerce-toolkit' );
                self::write_log( $channel, $to, $message, false, $source, $subject, $err, $recipient_type, $recipient_label, $event_id );
                return $err;
            }

            $email_module = function_exists( 'codela_suite' ) ? codela_suite()->get_module( 'email' ) : null;
            if ( $email_module && method_exists( $email_module, 'send_api_message' ) ) {
                $result = $email_module->send_api_message( $to, $message, $subject );
            } else {
                $result = sprintf(
                    /* translators: %s: notification channel name. */
                    __( 'Error: The %s module is disabled or its runtime is unavailable.', 'codela-commerce-toolkit' ),
                    'EMAIL'
                );
            }

            $success = ( true === $result );
            $error   = $success ? '' : ( is_string( $result ) ? $result : __( 'Email could not be sent.', 'codela-commerce-toolkit' ) );
            self::write_log( $channel, $to, $message, $success, $source, $subject, $error, $recipient_type, $recipient_label, $event_id, $args );
            if ( $success ) {
                set_transient( $spam_key, 1, 10 );
            }
            return $success ? true : $error;
        }

        // 4. WhatsApp / SMS
        $module = codela_suite()->get_module( $channel );
        if ( ! $module || ! method_exists( $module, 'send_api_message' ) ) {
            $err = sprintf(
                /* translators: %s: notification channel name. */
                __( 'Error: The %s module is disabled or its runtime is unavailable.', 'codela-commerce-toolkit' ),
                strtoupper( $channel )
            );
            self::write_log( $channel, $to, $message, false, $source, $subject, $err, $recipient_type, $recipient_label, $event_id );
            return $err;
        }

        $result  = $module->send_api_message( $to, $message, $purpose );
        $success = ( $result === true );
        $error   = $success ? '' : (string) $result;

        self::write_log( $channel, $to, $message, $success, $source, $subject, $error, $recipient_type, $recipient_label, $event_id, $args );

        if ( ! $success ) {
            self::maybe_send_brain_fallback_alert( $channel, $to, $source, $subject, $error );
        }

        if ( $success ) {
            set_transient( $spam_key, 1, 10 );
        } elseif ( self::is_hard_delivery_error( $error ) ) {
            set_transient( $spam_key, 1, 10 * MINUTE_IN_SECONDS );
        }

        return $result;
    }

    private static function infer_notification_purpose( string $source ): string {
        $source = strtolower( $source );
        if ( false !== strpos( $source, 'cart-recovery' ) || false !== strpos( $source, 'cart_recovery' ) ) {
            return 'cart_recovery';
        }
        if ( false !== strpos( $source, 'review-request' ) || false !== strpos( $source, 'review_request' ) ) {
            return 'review_request';
        }
        if ( false !== strpos( $source, 'payment-reminder' ) || false !== strpos( $source, 'payment_reminder' ) ) {
            return 'payment_reminder';
        }
        if ( false !== strpos( $source, 'marketing' ) ) {
            return 'marketing';
        }
        return 'transactional';
    }

    private static function sanitize_mail_subject( string $subject ): string {
        $subject = str_replace( [ "\r", "\n" ], ' ', $subject );
        $subject = preg_replace( '/\s+/', ' ', $subject );
        return trim( sanitize_text_field( (string) $subject ) );
    }

    private static function build_event_id( string $source, int $order_id, string $subject, string $message, string $recipient_type = '' ): string {
        $parts = [
            sanitize_text_field( $source ),
            (string) max( 0, $order_id ),
            sanitize_key( $recipient_type ),
            gmdate( 'YmdHi' ),
            sha1( $subject ),
            sha1( $message ),
        ];

        return 'auto_' . substr( sha1( implode( '|', $parts ) ), 0, 24 );
    }

    private static function get_rate_limit_profile( string $channel ): array {
        if ( 'email' === $channel ) {
            return [
                'limit'      => 20,
                'window'     => MINUTE_IN_SECONDS,
                'base_delay' => 60,
                'max_delay'  => 15 * MINUTE_IN_SECONDS,
            ];
        }

        return [
            'limit'      => 3,
            'window'     => 30,
            'base_delay' => 30,
            'max_delay'  => 10 * MINUTE_IN_SECONDS,
        ];
    }

    private static function calculate_queue_delay( int $queue_position, array $rate ): int {
        $queue_position = max( 1, $queue_position );
        $base_delay     = max( 5, (int) ( $rate['base_delay'] ?? 30 ) );
        $max_delay      = max( $base_delay, (int) ( $rate['max_delay'] ?? 600 ) );
        $power          = min( 5, $queue_position - 1 );
        $delay          = min( $max_delay, $base_delay * ( 2 ** $power ) );

        return (int) min( $max_delay, $delay + min( 60, $queue_position * 3 ) );
    }

    private static function is_hard_delivery_error( string $error ): bool {
        $error_lc = strtolower( $error );
        foreach ( [ 'twilio#21211', 'twilio#21614', 'invalid phone', 'invalid phone number', 'gecersiz telefon', 'geÃ§ersiz telefon' ] as $needle ) {
            if ( str_contains( $error_lc, $needle ) ) {
                return true;
            }
        }

        return false;
    }

    // Log yazici

    /**
     * DÄ±ÅŸ modÃ¼ller (cargo-tracking vb.) tarafÄ±ndan Ã§aÄŸrÄ±labilir log yazÄ±cÄ±.
     * Anti-spam veya rate limiter devreye girmeden doÄŸrudan kayÄ±t oluÅŸturur.
     */
    public static function log_delivery(
        string $channel,
        string $recipient,
        string $message,
        bool   $success,
        string $source,
        string $subject = '',
        string $error   = '',
        string $recipient_type = '',
        string $recipient_label = ''
    ): void {
        if ( '' === $recipient_type ) {
            $recipient_type = self::resolve_recipient_type_for_log( $source, $recipient, 0, '' );
        }
        if ( '' === $recipient_label ) {
            $recipient_label = self::resolve_recipient_label_for_log( $recipient_type, $source, $recipient, 0, '' );
        }
        self::write_log( $channel, $recipient, $message, $success, $source, $subject, $error, $recipient_type, $recipient_label );
    }

    /**
     * WooCommerce's own mailer fires woocommerce_email_sent after each send.
     * We capture it here so WC native emails appear in the notification center log.
     * Emails already logged by the canvas delivery layer are skipped via the in-flight flag.
     */
    public static function log_wc_native_email( ...$args ): void {
        self::debug(
            'WC_EMAIL_SENT_HOOK',
            [
                'arg_count' => count( $args ),
                'arg0'      => isset( $args[0] ) && is_scalar( $args[0] ) ? (string) $args[0] : gettype( $args[0] ?? null ),
                'arg1'      => isset( $args[1] ) && is_scalar( $args[1] ) ? (string) $args[1] : gettype( $args[1] ?? null ),
                'arg2_type' => isset( $args[2] ) && is_object( $args[2] ) ? get_class( $args[2] ) : gettype( $args[2] ?? null ),
            ]
        );

        // Canvas-triggered WC emails are logged by canvas delivery â€” skip duplicates.
        if (
            class_exists( '\Codela\Modules\Webhooks\CanvasDelivery', false ) &&
            \Codela\Modules\Webhooks\CanvasDelivery::$canvas_email_in_flight
        ) {
            self::debug( 'WC_EMAIL_SENT_SKIPPED_CANVAS_IN_FLIGHT' );
            return;
        }

        $success   = true;
        $source    = 'woocommerce';
        $recipient = '';
        $subject   = '';
        $message   = '';

        if ( isset( $args[2] ) && is_object( $args[2] ) ) {
            $email_object = $args[2];
            $success      = true === ( $args[0] ?? true );
            $email_id     = sanitize_key( (string) ( $args[1] ?? '' ) );
            $source       = '' !== $email_id ? 'woocommerce / ' . $email_id : 'woocommerce';

            if ( method_exists( $email_object, 'get_recipient' ) ) {
                $recipient = (string) $email_object->get_recipient();
            }

            if ( method_exists( $email_object, 'get_subject' ) ) {
                $subject = (string) $email_object->get_subject();
            }

            if ( method_exists( $email_object, 'get_heading' ) ) {
                $message = (string) $email_object->get_heading();
            }
        } else {
            $to        = $args[0] ?? '';
            $recipient = is_array( $to ) ? implode( ', ', $to ) : (string) $to;
            $subject   = (string) ( $args[1] ?? '' );
            $message   = (string) ( $args[2] ?? $subject );
        }

        $recipient = trim( $recipient );

        if ( $recipient === '' || strpos( $recipient, '@' ) === false ) {
            self::debug(
                'WC_EMAIL_SENT_SKIPPED_INVALID_RECIPIENT',
                [
                    'source'    => $source,
                    'recipient' => $recipient,
                    'subject'   => $subject,
                ]
            );
            return;
        }

        self::debug(
            'WC_EMAIL_SENT_LOGGING',
            [
                'source'    => $source,
                'recipient' => $recipient,
                'subject'   => $subject,
                'success'   => $success ? 1 : 0,
            ]
        );

        // Build a shared event_id so WC native emails group with same-event WhatsApp/SMS log entries.
        // Maps WC email class IDs to the event_id format used by the WhatsApp/SMS modules.
        $wc_event_id   = '';
        $wc_recip_type = '';
        $wc_order_id   = 0;

        if ( isset( $email_object ) && method_exists( $email_object, 'get_object' ) ) {
            $wc_order_obj = $email_object->get_object();
            if ( $wc_order_obj instanceof \WC_Abstract_Order ) {
                $wc_order_id = (int) $wc_order_obj->get_id();
            }
        }

        if ( $wc_order_id > 0 && '' !== $email_id ) {
            $wc_email_event_map = [
                'new_order'                         => [ 'event' => 'new_order_admin',   'type' => 'admin'    ],
                'customer_on_hold_order'             => [ 'event' => 'status_on-hold',    'type' => 'customer' ],
                'customer_processing_order'          => [ 'event' => 'status_processing', 'type' => 'customer' ],
                'customer_completed_order'           => [ 'event' => 'status_completed',  'type' => 'customer' ],
                'customer_kargoda_order'             => [ 'event' => 'status_kargoda',    'type' => 'customer' ],
                'customer_shipped_order'             => [ 'event' => 'status_shipped',    'type' => 'customer' ],
                'customer_refunded_order'            => [ 'event' => 'status_refunded',   'type' => 'customer' ],
                'customer_partially_refunded_order'  => [ 'event' => 'status_refunded',   'type' => 'customer' ],
                'cancelled_order'                    => [ 'event' => 'status_cancelled',  'type' => 'admin'    ],
                'failed_order'                       => [ 'event' => 'status_failed',     'type' => 'admin'    ],
            ];
            if ( isset( $wc_email_event_map[ $email_id ] ) ) {
                $wc_event_id   = $wc_email_event_map[ $email_id ]['event'] . '_' . $wc_order_id;
                $wc_recip_type = $wc_email_event_map[ $email_id ]['type'];
            }
        }

        self::write_log(
            'email',
            $recipient,
            '' !== $message ? $message : $subject,
            $success,
            $source,
            $subject,
            $success ? '' : __( 'WooCommerce email send failed.', 'codela-commerce-toolkit' ),
            $wc_recip_type,
            '',
            $wc_event_id
        );
    }

    private static function resolve_recipient_type_for_log( string $source, string $recipient, int $order_id = 0, string $explicit = '' ): string {
        $explicit = sanitize_key( $explicit );
        if ( in_array( $explicit, [ 'admin', 'customer' ], true ) ) {
            return $explicit;
        }

        $source_lc = strtolower( $source );
        if ( str_contains( $source_lc, '/ admin' ) || str_contains( $source_lc, 'admin' ) || str_contains( $source_lc, 'fallback_alert' ) ) {
            return 'admin';
        }

        $admin_email = sanitize_email( (string) get_option( 'admin_email' ) );
        if ( '' !== $admin_email && is_email( $recipient ) && strtolower( $recipient ) === strtolower( $admin_email ) ) {
            return 'admin';
        }

        if ( $order_id > 0 || str_contains( $source_lc, '/ customer' ) || str_contains( $source_lc, 'customer' ) ) {
            return 'customer';
        }

        return 'customer';
    }

    private static function resolve_recipient_label_for_log( string $recipient_type, string $source, string $recipient, int $order_id = 0, string $explicit_name = '' ): string {
        $recipient_type = sanitize_key( $recipient_type );
        $explicit_name  = trim( wp_strip_all_tags( $explicit_name ) );

        if ( 'admin' === $recipient_type ) {
            return __( 'Admin', 'codela-commerce-toolkit' );
        }

        if ( '' !== $explicit_name ) {
            return $explicit_name;
        }

        if ( $order_id > 0 && function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( $order_id );
            if ( $order instanceof \WC_Order ) {
                $name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
                if ( '' !== $name ) {
                    return $name;
                }
            }
        }

        return __( 'Customer', 'codela-commerce-toolkit' );
    }

    /**
     * Tek sorgu grubu: 1 INSERT (posts) + 1 toplu INSERT (postmeta).
     */
    private static function write_log(
        string $channel,
        string $recipient,
        string $message,
        bool   $success,
        string $source,
        string $subject,
        string $error,
        string $recipient_type = '',
        string $recipient_label = '',
        string $event_id = '',
        array $delivery = []
    ): void {
        global $wpdb;
        self::maybe_install_log_table();
        $table = esc_sql( self::log_table_name() );

        $channel         = sanitize_key( $channel );
        $recipient       = sanitize_text_field( $recipient );
        $source          = sanitize_text_field( $source );
        $subject         = self::sanitize_mail_subject( $subject );
        $error           = sanitize_text_field( $error );
        $recipient_type  = sanitize_key( $recipient_type );
        $recipient_label = sanitize_text_field( $recipient_label );
        $event_id        = sanitize_text_field( $event_id );

        // Alici maskeleme
        $masked = self::mask_recipient( $channel, $recipient );
        $recipient_hash = self::hash_recipient_for_log( $channel, $recipient );

        if ( '' === $recipient_type ) {
            $recipient_type = self::resolve_recipient_type_for_log( $source, $recipient, 0, '' );
        }
        if ( '' === $recipient_label ) {
            $recipient_label = self::resolve_recipient_label_for_log( $recipient_type, $source, $recipient, 0, '' );
        }

        $message_for_log = $message ?: __( 'Empty content', 'codela-commerce-toolkit' );
        $message_hash    = sha1( $message_for_log );
        $subject_hash    = sha1( $subject );
        $dedupe_key      = 'codela_notify_log_dupe_' . md5( implode( '|', [
            $event_id,
            $channel,
            $recipient_hash,
            $recipient_type,
            $success ? '1' : '0',
            $message_hash,
            $subject_hash,
        ] ) );

        if ( get_transient( $dedupe_key ) ) {
            return;
        }

        set_transient( $dedupe_key, 1, 2 * MINUTE_IN_SECONDS );

        $now     = current_time( 'mysql' );
        $now_gmt = current_time( 'mysql', 1 );
        $title   = gmdate( 'Y-m-d H:i:s' ) . ' | ' . strtoupper( $channel ) . ' | ' . $source
                   . ( $channel === 'email' && $subject ? ' | ' . $subject : '' );
        $title   = wp_html_excerpt( $title, 180, '...' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Structured insert into the plugin-owned notification log table.
        $wpdb->insert(
            $table,
            [
                'created_at'        => $now,
                'created_at_gmt'    => $now_gmt,
                'channel'           => $channel,
                'recipient_masked'  => $masked,
                'recipient_hash'    => $recipient_hash,
                'recipient_type'    => $recipient_type,
                'recipient_label'   => $recipient_label,
                'source'            => $source,
                'subject'           => $subject,
                'message'           => $message_for_log,
                'success'           => $success ? 1 : 0,
                'error'             => $error,
                'event_id'          => $event_id,
                'message_hash'      => $message_hash,
                'subject_hash'      => $subject_hash,
                'title'             => $title,
            ],
            [ '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' ]
        );

        // The audit row stays masked. Only actual transport failures can be retried.
        if ( $wpdb->insert_id && ! $success && $delivery && empty( $delivery['_is_canvas_test'] ) ) {
            $failed_id = (int) $wpdb->insert_id; // Key creation can itself insert an option.
            $args = array_intersect_key( $delivery, array_flip( [
                'channel', 'source', 'to', 'order_id', 'recipient_type', 'recipient_name', 'purpose', 'event_id',
            ] ) );
            $sealed = codela_encrypt_secret( wp_json_encode( $args ) );
            if ( codela_secret_is_encrypted( $sealed ) ) {
                set_transient( 'codela_retry_' . $failed_id, $sealed, DAY_IN_SECONDS );
            }
        }

        // Yuksek trafikte log tablosunun sismesini onle: dakikada bir kez kontrol et.
        self::maybe_schedule_cleanup();
    }

    private static function hash_recipient_for_log( string $channel, string $recipient ): string {
        $recipient = strtolower( trim( $recipient ) );
        // Plugin-owned key (never an auth salt): this hash is written to the log table
        // and matched during GDPR export/erase, so it must not derive from a site secret.
        $key       = function_exists( 'codela_hash_key' ) ? codela_hash_key() : (string) get_option( 'siteurl' );

        return hash_hmac( 'sha256', sanitize_key( $channel ) . '|' . $recipient, $key );
    }

    /**
     * Siraya alinan bildirimi cron uzerinden teslim et.
     */
    public static function handle_queued_notification( array $args ): void {
        $args['_from_queue'] = true;
        self::notify( $args );
    }

    private static function maybe_send_brain_fallback_alert(
        string $channel,
        string $recipient,
        string $source,
        string $subject,
        string $error
    ): void {
        if ( 'email' === $channel || ! self::brain_allows_notification_fallback() ) {
            return;
        }

        $admin_email = self::get_brain_fallback_email();
        if ( '' === $admin_email ) {
            return;
        }

        $dedupe_key = 'codela_brain_notify_fallback_' . md5( $channel . '|' . $source . '|' . $recipient . '|' . $error );
        if ( get_transient( $dedupe_key ) ) {
            return;
        }

        $masked_recipient = self::mask_recipient( $channel, $recipient );
        $mail_subject     = __( 'Codela Brain fallback alert', 'codela-commerce-toolkit' );
        $lines            = [
            __( 'Codela Brain detected a failed notification delivery.', 'codela-commerce-toolkit' ),
            '',
            sprintf( __( 'Channel: %s', 'codela-commerce-toolkit' ), strtoupper( $channel ) ),
            sprintf( __( 'Source: %s', 'codela-commerce-toolkit' ), '' !== $source ? $source : '-' ),
            sprintf( __( 'Recipient: %s', 'codela-commerce-toolkit' ), $masked_recipient ),
            sprintf( __( 'Error: %s', 'codela-commerce-toolkit' ), '' !== $error ? $error : '-' ),
        ];

        if ( '' !== trim( $subject ) ) {
            $lines[] = sprintf( __( 'Original subject: %s', 'codela-commerce-toolkit' ), $subject );
        }

        $email_module = function_exists( 'codela_suite' ) ? codela_suite()->get_module( 'email' ) : null;
        $send_result  = ( $email_module && method_exists( $email_module, 'send_api_message' ) )
            ? $email_module->send_api_message( $admin_email, implode( "\n", $lines ), $mail_subject )
            : __( 'Email could not be sent.', 'codela-commerce-toolkit' );
        $sent = ( true === $send_result );
        set_transient( $dedupe_key, 1, HOUR_IN_SECONDS );

        self::write_log(
            'email',
            $admin_email,
            implode( "\n", $lines ),
            true === $sent,
            'brain_fallback_alert',
            $mail_subject,
            true === $sent ? '' : __( 'Brain fallback alert email could not be sent.', 'codela-commerce-toolkit' )
        );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'notifications', 'brain_fallback_alert', null, [
                'title'        => true === $sent ? __( 'Brain fallback alert sent', 'codela-commerce-toolkit' ) : __( 'Brain fallback alert failed', 'codela-commerce-toolkit' ),
                'message'      => sprintf(
                    /* translators: %s: notification channel. */
                    __( 'Brain escalated a failed %s notification to the configured admin email.', 'codela-commerce-toolkit' ),
                    strtoupper( $channel )
                ),
                'severity'     => true === $sent ? 'warning' : 'danger',
                'category'     => 'notifications',
                'needs_action' => true === $sent ? 0 : 1,
                'status'       => true === $sent ? 'sent' : 'failed',
                'channel'      => $channel,
            ] );
        }

        if ( class_exists( '\Codela\System\CodelaBrain\AutopilotEngine' ) ) {
            \Codela\System\CodelaBrain\AutopilotEngine::record_runtime_event( [
                'module'       => 'notifications',
                'module_label' => __( 'Notification Center', 'codela-commerce-toolkit' ),
                'state'        => true === $sent ? 'warning' : 'critical',
                'policy_mode'  => 'assist',
                'action'       => true === $sent ? 'fallback_alert_sent' : 'fallback_alert_failed',
                'severity'     => true === $sent ? 'warning' : 'critical',
                'summary'      => sprintf(
                    /* translators: %s: notification channel. */
                    __( '%s notification fallback alert was triggered.', 'codela-commerce-toolkit' ),
                    strtoupper( $channel )
                ),
                'message'      => true === $sent
                    ? __( 'Brain escalated the failed notification to the configured admin email.', 'codela-commerce-toolkit' )
                    : __( 'Brain tried to escalate the failed notification, but the fallback email could not be sent.', 'codela-commerce-toolkit' ),
                'applied'      => true === $sent,
            ] );
        }
    }

    private static function brain_allows_notification_fallback(): bool {
        if ( ! class_exists( '\Codela\System\CodelaBrain\AutopilotEngine' ) ) {
            return false;
        }

        $state = \Codela\System\CodelaBrain\AutopilotEngine::get_module_state( 'notifications' );
        if ( empty( $state ) ) {
            return false;
        }

        return 'fallback_candidate' === sanitize_key( (string) ( $state['action'] ?? '' ) )
            && in_array( sanitize_key( (string) ( $state['policy_mode'] ?? '' ) ), [ 'assist', 'autopilot' ], true );
    }

    private static function get_brain_fallback_email(): string {
        $settings = get_option( 'codela_email_settings', [] );
        if ( function_exists( 'codela_b64_unserialize' ) ) {
            $settings = codela_b64_unserialize( $settings );
        }
        if ( function_exists( 'codela_sanitize_settings' ) && is_array( $settings ) ) {
            $settings = codela_sanitize_settings( $settings );
        }

        $email = is_array( $settings ) ? sanitize_email( (string) ( $settings['admin_email'] ?? '' ) ) : '';
        if ( '' === $email ) {
            $email = sanitize_email( (string) get_option( 'admin_email', '' ) );
        }

        return is_email( $email ) ? $email : '';
    }

    private static function maybe_schedule_cleanup(): void {
        $check_key = 'codela_notify_cpt_check';
        if ( false !== get_transient( $check_key ) ) {
            return;
        }
        set_transient( $check_key, 1, 60 );
        global $wpdb;
        self::maybe_install_log_table();
        $table = esc_sql( self::log_table_name() );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Lightweight threshold check for plugin-owned notification log rows.
        $count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
        if ( $count > self::LOG_CLEANUP_THRESHOLD && ! wp_next_scheduled( 'codela_notify_log_cleanup' ) ) {
            wp_schedule_single_event( time() + 5, 'codela_notify_log_cleanup' );
        }
    }

    private static function mask_recipient( string $channel, string $recipient ): string {
        if ( $channel === 'email' ) {
            if ( strpos( $recipient, '@' ) !== false ) {
                [ $local, $domain ] = explode( '@', $recipient, 2 );
                $len    = strlen( $local );
                $masked = ( $len > 3 )
                    ? substr( $local, 0, 2 ) . str_repeat( '*', $len - 2 ) . '@' . $domain
                    : str_repeat( '*', $len ) . '@' . $domain;
                return $masked;
            }
            return $recipient;
        }

        $digits = preg_replace( '/[^0-9+]/', '', $recipient );
        $len    = strlen( $digits );
        if ( $len > 6 ) {
            return substr( $digits, 0, 3 ) . str_repeat( '*', $len - 5 ) . substr( $digits, -2 );
        }
        return $len > 0 ? str_repeat( '*', $len ) : '-';
    }

    // GDPR privacy tools integration

    public static function register_privacy_exporters( array $exporters ): array {
        $exporters['codela-notifications'] = [
            'exporter_friendly_name' => __( 'Codela Notification Logs', 'codela-commerce-toolkit' ),
            'callback'               => [ __CLASS__, 'privacy_export_notifications' ],
        ];
        return $exporters;
    }

    public static function register_privacy_erasers( array $erasers ): array {
        $erasers['codela-notifications'] = [
            'eraser_friendly_name' => __( 'Codela Notification Logs', 'codela-commerce-toolkit' ),
            'callback'             => [ __CLASS__, 'privacy_erase_notifications' ],
        ];
        return $erasers;
    }

    public static function privacy_export_notifications( string $email_address, int $page = 1 ): array {
        global $wpdb;
        self::maybe_install_log_table();
        $table = esc_sql( self::log_table_name() );
        $hash  = self::hash_recipient_for_log( 'email', strtolower( trim( $email_address ) ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- GDPR export query over plugin-owned notification log table.
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT created_at, source, subject, success FROM {$table} WHERE recipient_hash = %s ORDER BY created_at DESC LIMIT 500", $hash ),
            ARRAY_A
        );

        $data = [];
        foreach ( $rows as $row ) {
            $data[] = [
                'name'  => __( 'Notification Log Entry', 'codela-commerce-toolkit' ),
                'value' => sprintf(
                    /* translators: 1: date, 2: source, 3: subject, 4: delivery status. */
                    __( '%1$s | source: %2$s | subject: %3$s | %4$s', 'codela-commerce-toolkit' ),
                    esc_html( $row['created_at'] ?? '' ),
                    esc_html( $row['source'] ?? '' ),
                    esc_html( $row['subject'] ?? '' ),
                    ! empty( $row['success'] ) ? __( 'Sent', 'codela-commerce-toolkit' ) : __( 'Failed', 'codela-commerce-toolkit' )
                ),
            ];
        }

        return [
            'data' => empty( $data ) ? [] : [
                [
                    'group_id'    => 'codela-notification-logs',
                    'group_label' => __( 'Codela Notification Logs', 'codela-commerce-toolkit' ),
                    'item_id'     => 'codela-notifications-email',
                    'data'        => $data,
                ],
            ],
            'done' => true,
        ];
    }

    public static function privacy_erase_notifications( string $email_address, int $page = 1 ): array {
        global $wpdb;
        self::maybe_install_log_table();
        $table = esc_sql( self::log_table_name() );
        $hash  = self::hash_recipient_for_log( 'email', strtolower( trim( $email_address ) ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- GDPR erasure count over plugin-owned notification log table.
        $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE recipient_hash = %s", $hash ) );

        if ( $count > 0 ) {
            $erased_hash = hash( 'sha256', 'erased' );
            $wpdb->update(
                $table,
                [
                    'recipient_masked' => '[erased]',
                    'recipient_hash'   => $erased_hash,
                    'recipient_label'  => '[erased]',
                    'message'          => '[erased]',
                    'subject'          => '[erased]',
                    'subject_hash'     => hash( 'sha256', 'erased' ),
                    'error'            => '',
                ],
                [ 'recipient_hash' => $hash ],
                [ '%s', '%s', '%s', '%s', '%s', '%s', '%s' ],
                [ '%s' ]
            );
        }

        return [
            'items_removed'  => $count > 0,
            'items_retained' => false,
            'messages'       => [],
            'done'           => true,
        ];
    }
}
