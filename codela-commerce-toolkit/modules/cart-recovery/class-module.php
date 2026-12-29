<?php
namespace Codela\Modules\CartRecovery;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Unsubscribe/recovery handlers use HMAC token auth; WC hook callbacks rely on upstream WooCommerce nonce checks; admin page reader is gated by current_user_can(); GET params in recovery/unsubscribe handlers are token-verified.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- meta_query is the only standard WP API for querying order meta; no alternative exists.

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'cart-recovery';

    const CPT = 'codela_abcart';
    const CRON_HOOK = 'codela_cart_recovery_cron';
    const CART_DUE_HOOK = 'codela_cart_recovery_process_cart';
    const RECOVERY_TOKEN_TTL = 604800; // 7 days.
    const SEND_LOCK_TTL = 120;
    const CAPTURE_LOCK_TTL = 15;
    const CLEANUP_BATCH_SIZE = 500;
    const CACHE_GROUP = 'codela_cart_recovery';

    public function init() {
        add_action( 'init', [ $this, 'register_cpt' ] );
        add_action( 'init', [ $this, 'maybe_upgrade_storage' ], 21 );

        add_action( 'wp_ajax_codela_cart_recovery_test', [ $this, 'ajax_test_message' ] );
        add_action( 'admin_post_codela_cr_delete_cart', [ $this, 'handle_delete_cart' ] );
        add_action( 'admin_post_codela_cr_clear_all',   [ $this, 'handle_clear_all' ] );

        add_filter( 'cron_schedules', [ $this, 'add_cron_schedules' ] );
        add_action( self::CRON_HOOK, [ $this, 'run_cron' ] );
        add_action( self::CART_DUE_HOOK, [ $this, 'process_due_cart' ], 10, 1 );
        add_action( 'wp_ajax_codela_cart_recovery_process_due_cart', [ $this, 'ajax_process_due_cart' ] );
        add_action( 'wp_ajax_codela_cart_recovery_status', [ $this, 'ajax_cart_status' ] );
        add_action( 'init', [ $this, 'ensure_cron_schedule' ], 20 );
        if ( class_exists( 'WooCommerce' ) ) {
            add_action( 'woocommerce_checkout_update_order_review', [ $this, 'capture_from_checkout_update' ], 10, 1 );
            add_action( 'woocommerce_store_api_checkout_update_order_from_request', [ $this, 'capture_from_store_api_request' ], 10, 2 );
            add_action( 'woocommerce_store_api_cart_update_customer_from_request', [ $this, 'capture_from_store_api_request' ], 10, 2 );
            add_action( 'woocommerce_add_to_cart', [ $this, 'capture_from_cart_event' ], 10, 0 );
            add_action( 'woocommerce_cart_updated', [ $this, 'capture_from_cart_event' ], 10, 0 );
            add_action( 'template_redirect', [ $this, 'handle_recover_cart' ] );
            add_action( 'template_redirect', [ $this, 'record_page_view_activity' ], 20 );
            add_action( 'woocommerce_checkout_order_processed', [ $this, 'mark_recovered_on_order' ], 10, 3 );
            add_action( 'woocommerce_new_order', [ $this, 'mark_recovered_on_new_order' ], 20, 2 );
            add_action( 'woocommerce_store_api_checkout_order_processed', [ $this, 'mark_recovered_on_store_api_order' ], 20, 1 );
            add_filter( 'woocommerce_abandoned_cart_recovery_suppress', [ $this, 'maybe_suppress_wc_native_recovery' ] );
        }

        add_action( 'codela_canvas_action_cart_recovery_status', [ $this, 'handle_canvas_cart_status_action' ], 10, 5 );
        add_action( 'codela_canvas_action_cart_recovery_enabled_state', [ $this, 'handle_canvas_cart_recovery_enabled_state_action' ], 10, 5 );
        add_action( 'codela_canvas_action_cart_recovery_send_now', [ $this, 'handle_canvas_cart_recovery_send_now_action' ], 10, 5 );

        add_action( 'init', [ $this, 'handle_unsubscribe_request' ], 6 );
    }

    /**
     * Build a per-cart, per-channel unsubscribe URL signed with codela_hash_key().
     * The customer can click this in any recovery email/SMS/WhatsApp message
     * to opt out of further marketing reminders for the email captured on the cart.
     */
    public function build_unsubscribe_url( int $cart_id, string $channel ): string {
        $channel = strtolower( $channel );
        $token   = hash_hmac( 'sha256', 'cart-recovery|' . $cart_id . '|' . $channel, codela_hash_key() );
        return add_query_arg(
            [
                'codela_cart_unsubscribe' => 1,
                'cart'                    => $cart_id,
                'channel'                 => $channel,
                'token'                   => $token,
            ],
            home_url( '/' )
        );
    }

    /**
     * Public unsubscribe endpoint. Sets per-cart meta to 'no' and adds the
     * customer email to a global suppression option so future carts captured
     * with the same email skip the channel automatically.
     */
    public function handle_unsubscribe_request(): void {
        if ( '' === sanitize_text_field( wp_unslash( $_GET['codela_cart_unsubscribe'] ?? '' ) ) ) {
            return;
        }

        $cart_id = isset( $_GET['cart'] ) ? absint( wp_unslash( $_GET['cart'] ) ) : 0;
        $channel = isset( $_GET['channel'] ) ? sanitize_key( wp_unslash( $_GET['channel'] ) ) : '';
        $token   = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';

        if ( ! $cart_id || ! in_array( $channel, [ 'email', 'sms', 'whatsapp' ], true ) || $token === '' ) {
            if ( function_exists( 'codela_render_unsubscribe_fallback' ) ) {
                codela_render_unsubscribe_fallback( $channel, __( 'This unsubscribe link is invalid or has expired. Enter your email below to stop marketing messages.', 'codela-commerce-toolkit' ) );
            }
            wp_die( esc_html__( 'Invalid unsubscribe link.', 'codela-commerce-toolkit' ), 400 );
        }

        $expected = hash_hmac( 'sha256', 'cart-recovery|' . $cart_id . '|' . $channel, codela_hash_key() );
        if ( ! hash_equals( $expected, $token ) ) {
            if ( function_exists( 'codela_render_unsubscribe_fallback' ) ) {
                codela_render_unsubscribe_fallback( $channel, __( 'This unsubscribe link is invalid or has expired. Enter your email below to stop marketing messages.', 'codela-commerce-toolkit' ) );
            }
            wp_die( esc_html__( 'Invalid unsubscribe link.', 'codela-commerce-toolkit' ), 403 );
        }

        $this->update_cart_meta( $cart_id, '_codela_recovery_consent_' . $channel, 'no' );
        $this->update_cart_meta( $cart_id, '_codela_recovery_unsubscribed_at', current_time( 'mysql' ) );

        $email = strtolower( trim( (string) $this->get_effective_cart_email( $cart_id ) ) );
        $phone = (string) $this->get_cart_meta( $cart_id, '_codela_phone', true );
        if ( $email ) {
            $list = (array) get_option( 'codela_cart_recovery_suppressed', [] );
            $key  = $email . '|' . $channel;
            if ( ! in_array( $key, $list, true ) ) {
                $list[] = $key;
                update_option( 'codela_cart_recovery_suppressed', $list, false );
            }
        }

        if ( function_exists( 'codela_consent_center_record' ) ) {
            codela_consent_center_record(
                [ 'email' => $email, 'phone' => $phone ],
                $channel,
                'cart_recovery',
                'no',
                'cart_recovery_unsubscribe',
                [ 'cart_id' => $cart_id ]
            );
        } elseif ( function_exists( 'codela_consent_sync_enqueue_consent' ) ) {
            codela_consent_sync_enqueue_consent(
                [ 'email' => $email, 'phone' => $phone ],
                $channel,
                'no',
                'cart_recovery_unsubscribe',
                [ 'cart_id' => $cart_id, 'scope' => 'cart_recovery' ]
            );
        }

        if ( $email && $this->has_cart_table() ) {
            global $wpdb;
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Required write to the plugin-owned table; cache is invalidated on success.
            $updated = $wpdb->update(
                self::table_name(),
                [
                    'status' => 'unsubscribed',
                    'recovery_unsubscribed_at' => current_time( 'mysql' ),
                    'updated_at' => current_time( 'mysql' ),
                ],
                [ 'email' => $email, 'status' => 'open' ],
                [ '%s', '%s', '%s' ],
                [ '%s', '%s' ]
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( false !== $updated ) {
                self::invalidate_cart_table_cache();
            }
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'cart-recovery', 'unsubscribed', $cart_id, [
                'title'    => __( 'Customer unsubscribed from cart recovery messages.', 'codela-commerce-toolkit' ),
                'severity' => 'info',
                'category' => 'consent',
                'channel'  => $channel,
            ] );
        }

        nocache_headers();
        status_header( 200 );
        header( 'Content-Type: text/html; charset=UTF-8' );
        echo '<!doctype html><meta charset="utf-8"><title>' . esc_html__( 'Unsubscribed', 'codela-commerce-toolkit' ) . '</title>';
        echo '<div style="max-width:520px;margin:80px auto;font-family:system-ui,-apple-system,sans-serif;text-align:center">';
        echo '<h1 style="font-size:1.4em">' . esc_html__( 'You have been unsubscribed.', 'codela-commerce-toolkit' ) . '</h1>';
        echo '<p>' . esc_html__( 'We will no longer send cart recovery messages to this address on this channel.', 'codela-commerce-toolkit' ) . '</p>';
        echo '</div>';
        exit;
    }

    /**
     * Whether sending on $channel for $cart_id is permitted under consent rules.
     *
     * Order of checks:
     *  1. Per-cart meta `_codela_recovery_consent_<channel>` ('no' blocks).
     *  2. Global suppression list (email|channel) populated by unsubscribe.
     *  3. Central Consent Core must explicitly allow cart_recovery for the channel.
     */
    private function is_channel_consented( int $cart_id, string $channel, array $settings ): bool {
        $channel = strtolower( $channel );
        $meta    = (string) $this->get_cart_meta( $cart_id, '_codela_recovery_consent_' . $channel, true );
        if ( $meta === 'no' ) {
            return false;
        }

        $email = strtolower( trim( (string) $this->get_effective_cart_email( $cart_id ) ) );
        if ( $email ) {
            $list = (array) get_option( 'codela_cart_recovery_suppressed', [] );
            if ( in_array( $email . '|' . $channel, $list, true ) ) {
                return false;
            }
        }

        $phone    = (string) $this->get_cart_meta( $cart_id, '_codela_phone', true );
        $identity = [
            'user_id' => absint( $this->get_cart_meta( $cart_id, '_codela_user_id', true ) ),
            'email'   => $email,
            'phone'   => $phone,
        ];

        if ( function_exists( 'codela_consent_center_allows' ) ) {
            if ( ! codela_consent_center_allows( $identity, $channel, 'cart_recovery', false ) ) {
                return false;
            }
        } elseif ( $meta !== 'yes' ) {
            return false;
        }

        if ( function_exists( 'codela_consent_sync_allows_dispatch' ) ) {
            if ( ! codela_consent_sync_allows_dispatch( $identity, $channel, 'cart_recovery' ) ) {
                return false;
            }
        }

        return true;
    }

    public function register_cpt() {
        register_post_type( self::CPT, [
            'public' => false,
            'show_ui' => false,
            'supports' => ['title'],
        ] );
    }

    public static function table_name(): string {
        global $wpdb;
        return $wpdb->prefix . 'codela_cart_recovery';
    }

    private static function table_sql_identifier(): string {
        return '`' . preg_replace( '/[^A-Za-z0-9_]/', '', self::table_name() ) . '`';
    }

    private static function cart_cache_key( string $key ): string {
        $version = wp_cache_get( 'version', self::CACHE_GROUP );
        if ( false === $version ) {
            $version = '1';
            wp_cache_set( 'version', $version, self::CACHE_GROUP );
        }

        return $version . ':' . $key;
    }

    private static function invalidate_cart_table_cache(): void {
        wp_cache_set( 'version', (string) microtime( true ), self::CACHE_GROUP );
    }

    public static function clear_all_records(): bool {
        global $wpdb;

        $table_name       = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix ) . 'codela_cart_recovery';
        $table_identifier = esc_sql( '`' . $table_name . '`' );
        $cleared          = false;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Bulk cleanup for the plugin-owned cart recovery table uses an escaped internal table name.
        $has_table = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name );
        if ( $has_table ) {
            $rows = (array) $wpdb->get_results( 'SELECT id, legacy_post_id FROM ' . $table_identifier );
            foreach ( $rows as $row ) {
                $ids = [
                    absint( $row->id ?? 0 ),
                    absint( $row->legacy_post_id ?? 0 ),
                ];
                foreach ( array_unique( array_filter( $ids ) ) as $cart_id ) {
                    wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ $cart_id ] );
                    delete_option( 'codela_cart_recovery_lock_' . $cart_id );
                }
            }

            $cleared = false !== $wpdb->query( 'DELETE FROM ' . $table_identifier );
            if ( $cleared ) {
                self::invalidate_cart_table_cache();
            }
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

        $legacy_posts = get_posts(
            [
                'post_type'      => self::CPT,
                'post_status'    => 'any',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ]
        );

        foreach ( (array) $legacy_posts as $legacy_id ) {
            $legacy_id = absint( $legacy_id );
            if ( $legacy_id <= 0 ) {
                continue;
            }
            wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ $legacy_id ] );
            delete_option( 'codela_cart_recovery_lock_' . $legacy_id );
            wp_delete_post( $legacy_id, true );
            $cleared = true;
        }

        return $cleared;
    }

    public static function cleanup_duplicate_open_records(): void {
        global $wpdb;

        $table_name       = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix ) . 'codela_cart_recovery';
        $table_identifier = esc_sql( '`' . $table_name . '`' );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Admin maintenance for the plugin-owned cart recovery table uses an escaped internal table name.
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) !== $table_name ) {
            return;
        }

        $emails = (array) $wpdb->get_col( "SELECT LOWER(email) FROM " . $table_identifier . " WHERE status = 'open' AND email <> '' GROUP BY LOWER(email) HAVING COUNT(*) > 1 LIMIT 100" );
        foreach ( $emails as $email ) {
            $email = strtolower( sanitize_email( (string) $email ) );
            if ( '' === $email ) {
                continue;
            }

            $rows = (array) $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, send_count, recovery_consumed_at FROM " . $table_identifier . " WHERE LOWER(email) = %s AND status = 'open' ORDER BY updated_at DESC, id DESC LIMIT 100",
                    $email
                )
            );

            $keep_id = 0;
            foreach ( $rows as $row ) {
                $cart_id = absint( $row->id ?? 0 );
                if ( $cart_id <= 0 ) {
                    continue;
                }

                if ( 0 === $keep_id ) {
                    $keep_id = $cart_id;
                    continue;
                }

                $send_count = absint( $row->send_count ?? 0 );
                $consumed   = (string) ( $row->recovery_consumed_at ?? '' );
                if ( $send_count > 0 || '' !== $consumed ) {
                    continue;
                }

                wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ $cart_id ] );
                delete_option( 'codela_cart_recovery_lock_' . $cart_id );
                if ( false !== $wpdb->delete( $table_name, [ 'id' => $cart_id ], [ '%d' ] ) ) {
                    self::invalidate_cart_table_cache();
                }
            }
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
    }

    public static function create_cart_table(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $table = self::table_name();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            legacy_post_id bigint(20) unsigned DEFAULT NULL,
            user_id bigint(20) unsigned DEFAULT NULL,
            email varchar(191) NOT NULL,
            fname varchar(100) DEFAULT '',
            lname varchar(100) DEFAULT '',
            phone varchar(50) DEFAULT '',
            items longtext DEFAULT NULL,
            total decimal(18,4) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'open',
            hash varchar(64) DEFAULT '',
            hash_created_at datetime DEFAULT NULL,
            modified datetime DEFAULT NULL,
            last_activity datetime DEFAULT NULL,
            send_count smallint unsigned NOT NULL DEFAULT 0,
            last_sent datetime DEFAULT NULL,
            last_sent_channels text DEFAULT NULL,
            consent_email varchar(3) DEFAULT '',
            consent_sms varchar(3) DEFAULT '',
            consent_whatsapp varchar(3) DEFAULT '',
            clicked_at datetime DEFAULT NULL,
            recovery_consumed_at datetime DEFAULT NULL,
            recovery_unsubscribed_at datetime DEFAULT NULL,
            recovered_at datetime DEFAULT NULL,
            recovered_order_id bigint(20) unsigned DEFAULT NULL,
            expired_at datetime DEFAULT NULL,
            coupon_code varchar(64) DEFAULT '',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY legacy_post_id (legacy_post_id),
            KEY email_status (email, status),
            KEY user_status (user_id, status),
            KEY status_activity (status, last_activity),
            KEY status_created (status, created_at),
            KEY status_send (status, send_count),
            KEY recovered_order_id (recovered_order_id),
            KEY hash (hash)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
        self::invalidate_cart_table_cache();
    }

    public static function ensure_cart_table_columns(): void {
        global $wpdb;
        $table_name       = self::table_name();
        $table_identifier = esc_sql( self::table_sql_identifier() );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time schema check for the plugin-owned table during an upgrade.
        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $exists !== $table_name ) {
            return;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned table identifier is sanitized; DDL cannot be parameterized on supported WP versions.
        $columns = $wpdb->get_col( 'SHOW COLUMNS FROM ' . $table_identifier );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        if ( ! is_array( $columns ) ) {
            return;
        }

        $required = [
            'consent_email'            => "varchar(3) NOT NULL DEFAULT ''",
            'consent_sms'              => "varchar(3) NOT NULL DEFAULT ''",
            'consent_whatsapp'         => "varchar(3) NOT NULL DEFAULT ''",
            'last_activity'            => 'datetime DEFAULT NULL',
            'last_sent_channels'       => 'text DEFAULT NULL',
            'clicked_at'               => 'datetime DEFAULT NULL',
            'recovery_consumed_at'     => 'datetime DEFAULT NULL',
            'recovery_unsubscribed_at' => 'datetime DEFAULT NULL',
            'recovered_at'             => 'datetime DEFAULT NULL',
            'recovered_order_id'       => 'bigint(20) unsigned DEFAULT NULL',
            'expired_at'               => 'datetime DEFAULT NULL',
            'hash_created_at'          => 'datetime DEFAULT NULL',
            'coupon_code'              => "varchar(64) DEFAULT ''",
        ];

        foreach ( $required as $name => $def ) {
            if ( in_array( $name, $columns, true ) ) {
                continue;
            }
            $column_name = esc_sql( preg_replace( '/[^A-Za-z0-9_]/', '', $name ) );
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Plugin-owned table/column identifiers are sanitized; $def is hardcoded; DDL cannot be parameterized on supported WP versions.
            if ( false !== $wpdb->query( 'ALTER TABLE ' . $table_identifier . ' ADD COLUMN `' . $column_name . '` ' . $def ) ) {
                self::invalidate_cart_table_cache();
            }
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
        }
    }

    public function maybe_upgrade_storage(): void {
        if ( get_option( 'codela_cart_recovery_table_version' ) !== '5' ) {
            self::create_cart_table();
            self::ensure_cart_table_columns();
            update_option( 'codela_cart_recovery_table_version', '5', false );
        }

        if ( $this->has_cart_table() ) {
            $this->migrate_legacy_carts_to_table();
        }
    }

    private function has_cart_table(): bool {
        static $has_table = null;
        if ( null !== $has_table ) {
            return $has_table;
        }

        global $wpdb;
        $table     = self::table_name();
        $cache_key = self::cart_cache_key( 'has_table' );
        $cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
        if ( false !== $cached ) {
            $has_table = (bool) $cached;
            return $has_table;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Result is cached both statically and in the plugin cache group below.
        $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $has_table = ( $found === $table );
        wp_cache_set( $cache_key, $has_table ? 1 : 0, self::CACHE_GROUP, MINUTE_IN_SECONDS );
        return $has_table;
    }

    private function cart_meta_column_map(): array {
        return [
            '_codela_user_id'              => 'user_id',
            '_codela_email'                => 'email',
            '_codela_fname'                => 'fname',
            '_codela_lname'                => 'lname',
            '_codela_phone'                => 'phone',
            '_codela_items'                => 'items',
            '_codela_total'                => 'total',
            '_codela_status'               => 'status',
            '_codela_hash'                 => 'hash',
            '_codela_hash_created_at'      => 'hash_created_at',
            '_codela_modified'             => 'modified',
            '_codela_last_activity'        => 'last_activity',
            '_codela_send_count'           => 'send_count',
            '_codela_last_sent'            => 'last_sent',
            '_codela_last_sent_channels'   => 'last_sent_channels',
            '_codela_recovery_consent_email' => 'consent_email',
            '_codela_recovery_consent_sms' => 'consent_sms',
            '_codela_recovery_consent_whatsapp' => 'consent_whatsapp',
            '_codela_clicked_at'           => 'clicked_at',
            '_codela_recovery_consumed_at' => 'recovery_consumed_at',
            '_codela_recovery_unsubscribed_at' => 'recovery_unsubscribed_at',
            '_codela_recovered_at'         => 'recovered_at',
            '_codela_recovered_order_id'   => 'recovered_order_id',
            '_codela_expired_at'           => 'expired_at',
            '_codela_cr_coupon'            => 'coupon_code',
        ];
    }

    private function cart_meta_column( string $key ): string {
        $map = $this->cart_meta_column_map();
        return $map[ $key ] ?? '';
    }

    private function row_to_cart_meta_value( string $column, $value ) {
        if ( in_array( $column, [ 'items', 'last_sent_channels' ], true ) ) {
            $decoded = json_decode( (string) $value, true );
            return is_array( $decoded ) ? $decoded : [];
        }
        return $value;
    }

    private function prepare_cart_meta_value( string $column, $value ) {
        if ( in_array( $column, [ 'items', 'last_sent_channels' ], true ) ) {
            return wp_json_encode( is_array( $value ) ? $value : [] );
        }
        if ( in_array( $column, [ 'user_id', 'send_count', 'recovered_order_id' ], true ) ) {
            return (int) $value;
        }
        if ( 'total' === $column ) {
            return (float) $value;
        }
        return is_scalar( $value ) ? (string) $value : '';
    }

    private function cart_row_exists( int $cart_id ): bool {
        if ( $cart_id <= 0 || ! $this->has_cart_table() ) {
            return false;
        }

        global $wpdb;
        $table_identifier = esc_sql( self::table_sql_identifier() );
        $cache_key        = self::cart_cache_key( 'row_exists_' . $cart_id );
        $cached           = wp_cache_get( $cache_key, self::CACHE_GROUP );
        if ( false !== $cached ) {
            return (bool) $cached;
        }

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned table lookup; identifier is escaped and the result is cached below.
        $exists = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . $table_identifier . ' WHERE id = %d', $cart_id ) );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        wp_cache_set( $cache_key, $exists ? 1 : 0, self::CACHE_GROUP, MINUTE_IN_SECONDS );
        return $exists;
    }

    private function cart_record_exists( int $cart_id ): bool {
        if ( $this->cart_row_exists( $cart_id ) ) {
            return true;
        }

        $cart = get_post( $cart_id );
        return $cart && self::CPT === $cart->post_type;
    }

    private function get_wc_session_identity(): string {
        if ( ! function_exists( 'WC' ) || ! WC()->session || ! method_exists( WC()->session, 'get_customer_id' ) ) {
            return '';
        }

        $customer_id = sanitize_text_field( (string) WC()->session->get_customer_id() );
        return '' !== $customer_id ? md5( $customer_id ) : '';
    }

    private function get_session_cart_transient_key(): string {
        $identity = $this->get_wc_session_identity();
        return '' !== $identity ? 'codela_cart_recovery_session_' . $identity : '';
    }

    private function get_session_cart_record_id(): int {
        if ( function_exists( 'WC' ) && WC()->session ) {
            $cart_id = absint( WC()->session->get( 'codela_cart_recovery_cart_id' ) );
            if ( $cart_id > 0 ) {
                return $cart_id;
            }
        }

        $transient_key = $this->get_session_cart_transient_key();
        if ( '' !== $transient_key ) {
            return absint( get_transient( $transient_key ) );
        }

        return 0;
    }

    private function set_session_cart_record_id( int $cart_id ): void {
        if ( function_exists( 'WC' ) && WC()->session ) {
            if ( $cart_id > 0 ) {
                WC()->session->set( 'codela_cart_recovery_cart_id', $cart_id );
            } else {
                WC()->session->__unset( 'codela_cart_recovery_cart_id' );
            }
        }

        $transient_key = $this->get_session_cart_transient_key();
        if ( '' === $transient_key ) {
            return;
        }
        if ( $cart_id > 0 ) {
            set_transient( $transient_key, $cart_id, 2 * DAY_IN_SECONDS );
            return;
        }

        delete_transient( $transient_key );
    }

    private function get_open_session_cart_record_id(): int {
        $cart_id = $this->get_session_cart_record_id();
        if ( $cart_id <= 0 ) {
            return 0;
        }

        if ( $this->cart_record_exists( $cart_id ) && 'open' === sanitize_key( (string) $this->get_cart_meta( $cart_id, '_codela_status', true ) ) ) {
            return $cart_id;
        }

        $this->set_session_cart_record_id( 0 );
        return 0;
    }

    private function capture_lock_key( string $email ): string {
        $identity = is_user_logged_in() ? 'user:' . get_current_user_id() : 'email:' . strtolower( sanitize_email( $email ) );
        return 'codela_cart_recovery_capture_lock_' . md5( $identity );
    }

    private function acquire_capture_lock( string $email ): bool {
        $key = $this->capture_lock_key( $email );
        $now = time();

        if ( add_option( $key, (string) $now, '', 'no' ) ) {
            return true;
        }

        $existing = (int) get_option( $key, 0 );
        if ( $existing > 0 && ( $now - $existing ) > self::CAPTURE_LOCK_TTL ) {
            delete_option( $key );
            return add_option( $key, (string) $now, '', 'no' );
        }

        return false;
    }

    private function release_capture_lock( string $email ): void {
        delete_option( $this->capture_lock_key( $email ) );
    }

    private function close_duplicate_open_carts_for_email( string $email, int $keep_id ): void {
        $email   = sanitize_email( $email );
        $keep_id = absint( $keep_id );
        if ( '' === $email || $keep_id <= 0 ) {
            return;
        }

        foreach ( $this->find_open_carts_by_email( $email, 50 ) as $cart_id ) {
            $cart_id = absint( $cart_id );
            if ( $cart_id <= 0 || $cart_id === $keep_id ) {
                continue;
            }

            $send_count = (int) $this->get_cart_meta( $cart_id, '_codela_send_count', true );
            $consumed   = (string) $this->get_cart_meta( $cart_id, '_codela_recovery_consumed_at', true );
            if ( $send_count > 0 || '' !== $consumed ) {
                continue;
            }

            $this->delete_cart_record( $cart_id );
        }
    }

    private function close_duplicate_open_carts(): void {
        if ( ! $this->has_cart_table() ) {
            return;
        }

        global $wpdb;
        $table_identifier = esc_sql( self::table_sql_identifier() );
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh operational-table scan used only for bounded duplicate cleanup.
        $emails = $wpdb->get_col( 'SELECT email FROM ' . $table_identifier . " WHERE status = 'open' AND email <> '' GROUP BY email HAVING COUNT(*) > 1 LIMIT 50" );
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        foreach ( (array) $emails as $email ) {
            $ids = $this->find_open_carts_by_email( (string) $email, 50 );
            if ( ! empty( $ids ) ) {
                $this->close_duplicate_open_carts_for_email( (string) $email, (int) $ids[0] );
            }
        }
    }

    private function get_cart_meta( int $cart_id, string $key, bool $single = true ) {
        $column = $this->cart_meta_column( $key );
        if ( $column && $this->cart_row_exists( $cart_id ) ) {
            global $wpdb;
            $safe_column     = esc_sql( $column );
            $table_identifier = esc_sql( self::table_sql_identifier() );
            $cache_key       = self::cart_cache_key( 'meta_' . $cart_id . '_' . $column );
            $cached          = wp_cache_get( $cache_key, self::CACHE_GROUP );
            if ( false !== $cached ) {
                return $this->row_to_cart_meta_value( $column, $cached );
            }
            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Whitelisted column and escaped plugin-table identifiers; result is cached below.
            $value = $wpdb->get_var( $wpdb->prepare( 'SELECT ' . $safe_column . ' FROM ' . $table_identifier . ' WHERE id = %d', $cart_id ) );
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            wp_cache_set( $cache_key, $value, self::CACHE_GROUP, MINUTE_IN_SECONDS );
            return $this->row_to_cart_meta_value( $column, $value );
        }

        return get_post_meta( $cart_id, $key, $single );
    }

    private function update_cart_meta( int $cart_id, string $key, $value ): bool {
        $column = $this->cart_meta_column( $key );
        if ( $column && $this->cart_row_exists( $cart_id ) ) {
            global $wpdb;
            $prepared = $this->prepare_cart_meta_value( $column, $value );
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Required write to the plugin-owned table; cache is invalidated on success.
            $updated = false !== $wpdb->update(
                self::table_name(),
                [ $column => $prepared, 'updated_at' => current_time( 'mysql' ) ],
                [ 'id' => $cart_id ]
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $updated ) {
                self::invalidate_cart_table_cache();
            }
            return $updated;
        }

        return (bool) update_post_meta( $cart_id, $key, $value );
    }

    private function delete_cart_meta( int $cart_id, string $key ): bool {
        $column = $this->cart_meta_column( $key );
        if ( $column && $this->cart_row_exists( $cart_id ) ) {
            $empty = in_array( $column, [ 'items', 'last_sent_channels' ], true ) ? '[]' : '';
            if ( in_array( $column, [ 'hash_created_at', 'modified', 'last_activity', 'last_sent', 'clicked_at', 'recovery_consumed_at', 'recovery_unsubscribed_at', 'recovered_at', 'expired_at' ], true ) ) {
                $empty = null;
            }
            if ( in_array( $column, [ 'user_id', 'send_count', 'recovered_order_id' ], true ) ) {
                $empty = 'send_count' === $column ? 0 : null;
            }

            global $wpdb;
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Required write to the plugin-owned table; cache is invalidated on success.
            $updated = false !== $wpdb->update(
                self::table_name(),
                [ $column => $empty, 'updated_at' => current_time( 'mysql' ) ],
                [ 'id' => $cart_id ]
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $updated ) {
                self::invalidate_cart_table_cache();
            }
            return $updated;
        }

        return delete_post_meta( $cart_id, $key );
    }

    private function create_cart_record( array $data ): int {
        $email   = strtolower( sanitize_email( (string) ( $data['email'] ?? '' ) ) );
        $user_id = absint( $data['user_id'] ?? 0 );
        $status  = sanitize_key( (string) ( $data['status'] ?? 'open' ) );
        if ( 'open' === $status ) {
            $existing_id = $this->find_open_cart_by_identity( $email, $user_id );
            if ( $existing_id > 0 ) {
                $now = current_time( 'mysql' );
                $this->update_cart_meta( $existing_id, '_codela_email', $email );
                $this->update_cart_meta( $existing_id, '_codela_user_id', $user_id );
                $this->update_cart_meta( $existing_id, '_codela_fname', sanitize_text_field( (string) ( $data['fname'] ?? '' ) ) );
                $this->update_cart_meta( $existing_id, '_codela_lname', sanitize_text_field( (string) ( $data['lname'] ?? '' ) ) );
                $this->update_cart_meta( $existing_id, '_codela_phone', sanitize_text_field( (string) ( $data['phone'] ?? '' ) ) );
                $this->update_cart_meta( $existing_id, '_codela_items', is_array( $data['items'] ?? null ) ? $data['items'] : [] );
                $this->update_cart_meta( $existing_id, '_codela_total', (float) ( $data['total'] ?? 0 ) );
                $this->update_cart_meta( $existing_id, '_codela_modified', (string) ( $data['modified'] ?? $now ) );
                $this->update_cart_meta( $existing_id, '_codela_last_activity', (string) ( $data['last_activity'] ?? $now ) );
                if ( '' === (string) $this->get_cart_meta( $existing_id, '_codela_hash', true ) ) {
                    $this->update_cart_meta( $existing_id, '_codela_hash', sanitize_text_field( (string) ( $data['hash'] ?? wp_generate_password( 32, false, false ) ) ) );
                    $this->update_cart_meta( $existing_id, '_codela_hash_created_at', (string) ( $data['hash_created_at'] ?? $now ) );
                }
                return $existing_id;
            }
        }

        if ( $this->has_cart_table() ) {
            global $wpdb;
            $now = current_time( 'mysql' );
            $row = [
                'user_id'         => (int) ( $data['user_id'] ?? 0 ),
                'email'           => $email,
                'fname'           => sanitize_text_field( (string) ( $data['fname'] ?? '' ) ),
                'lname'           => sanitize_text_field( (string) ( $data['lname'] ?? '' ) ),
                'phone'           => sanitize_text_field( (string) ( $data['phone'] ?? '' ) ),
                'items'           => wp_json_encode( is_array( $data['items'] ?? null ) ? $data['items'] : [] ),
                'total'           => (float) ( $data['total'] ?? 0 ),
                'status'          => $status,
                'hash'            => sanitize_text_field( (string) ( $data['hash'] ?? '' ) ),
                'hash_created_at' => (string) ( $data['hash_created_at'] ?? $now ),
                'modified'        => (string) ( $data['modified'] ?? $now ),
                'last_activity'   => (string) ( $data['last_activity'] ?? $now ),
                'send_count'      => (int) ( $data['send_count'] ?? 0 ),
                'created_at'      => $now,
                'updated_at'      => $now,
            ];
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Required insert into the plugin-owned operational table; cache is invalidated on success.
            $ok = $wpdb->insert( self::table_name(), $row );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
            if ( $ok ) {
                self::invalidate_cart_table_cache();
            }
            return $ok ? (int) $wpdb->insert_id : 0;
        }

        $id = wp_insert_post([ 'post_type' => self::CPT, 'post_title' => 'Cart - ' . sanitize_email( (string) ( $data['email'] ?? '' ) ), 'post_status' => 'private' ]);
        if ( $id ) {
            foreach ( [
                '_codela_email'           => $data['email'] ?? '',
                '_codela_fname'           => $data['fname'] ?? '',
                '_codela_lname'           => $data['lname'] ?? '',
                '_codela_user_id'         => $data['user_id'] ?? 0,
                '_codela_phone'           => $data['phone'] ?? '',
                '_codela_items'           => $data['items'] ?? [],
                '_codela_total'           => $data['total'] ?? 0,
                '_codela_status'          => $data['status'] ?? 'open',
                '_codela_hash'            => $data['hash'] ?? '',
                '_codela_hash_created_at' => $data['hash_created_at'] ?? '',
                '_codela_modified'        => $data['modified'] ?? '',
                '_codela_last_activity'   => $data['last_activity'] ?? '',
                '_codela_send_count'      => $data['send_count'] ?? 0,
            ] as $meta_key => $meta_value ) {
                update_post_meta( $id, $meta_key, $meta_value );
            }
        }

        return (int) $id;
    }

    private function migrate_legacy_carts_to_table(): void {
        if ( get_transient( 'codela_cart_recovery_migrating' ) ) {
            return;
        }
        set_transient( 'codela_cart_recovery_migrating', 1, MINUTE_IN_SECONDS );

        $q = new \WP_Query([
            'post_type'      => self::CPT,
            'post_status'    => 'any',
            'posts_per_page' => 250,
            'fields'         => 'ids',
            'meta_query'     => [
                'relation' => 'AND',
                [ 'key' => '_codela_status', 'compare' => 'EXISTS' ],
                [ 'key' => '_codela_table_migrated', 'compare' => 'NOT EXISTS' ],
            ],
        ]);

        global $wpdb;
        $table_identifier = esc_sql( self::table_sql_identifier() );
        foreach ( $q->posts as $post_id ) {
            $post_id = (int) $post_id;
            if ( $post_id <= 0 ) {
                continue;
            }

            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Escaped plugin-table identifier; bounded migration existence check.
            $exists = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . $table_identifier . ' WHERE legacy_post_id = %d OR id = %d', $post_id, $post_id ) );
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $exists > 0 ) {
                update_post_meta( $post_id, '_codela_table_migrated', 1 );
                continue;
            }

            $now = current_time( 'mysql' );
            $row = [
                'id'                   => $post_id,
                'legacy_post_id'       => $post_id,
                'user_id'              => (int) get_post_meta( $post_id, '_codela_user_id', true ),
                'email'                => sanitize_email( (string) get_post_meta( $post_id, '_codela_email', true ) ),
                'fname'                => sanitize_text_field( (string) get_post_meta( $post_id, '_codela_fname', true ) ),
                'lname'                => sanitize_text_field( (string) get_post_meta( $post_id, '_codela_lname', true ) ),
                'phone'                => sanitize_text_field( (string) get_post_meta( $post_id, '_codela_phone', true ) ),
                'items'                => wp_json_encode( (array) get_post_meta( $post_id, '_codela_items', true ) ),
                'total'                => (float) get_post_meta( $post_id, '_codela_total', true ),
                'status'               => sanitize_key( (string) get_post_meta( $post_id, '_codela_status', true ) ?: 'open' ),
                'hash'                 => sanitize_text_field( (string) get_post_meta( $post_id, '_codela_hash', true ) ),
                'hash_created_at'      => (string) get_post_meta( $post_id, '_codela_hash_created_at', true ) ?: (string) get_post_field( 'post_date', $post_id ),
                'modified'             => (string) get_post_meta( $post_id, '_codela_modified', true ) ?: $now,
                'last_activity'        => (string) get_post_meta( $post_id, '_codela_last_activity', true ) ?: $now,
                'send_count'           => (int) get_post_meta( $post_id, '_codela_send_count', true ),
                'last_sent'            => (string) get_post_meta( $post_id, '_codela_last_sent', true ) ?: null,
                'last_sent_channels'   => wp_json_encode( (array) get_post_meta( $post_id, '_codela_last_sent_channels', true ) ),
                'consent_email'        => sanitize_key( (string) get_post_meta( $post_id, '_codela_recovery_consent_email', true ) ),
                'consent_sms'          => sanitize_key( (string) get_post_meta( $post_id, '_codela_recovery_consent_sms', true ) ),
                'consent_whatsapp'     => sanitize_key( (string) get_post_meta( $post_id, '_codela_recovery_consent_whatsapp', true ) ),
                'clicked_at'           => (string) get_post_meta( $post_id, '_codela_clicked_at', true ) ?: null,
                'recovery_consumed_at' => (string) get_post_meta( $post_id, '_codela_recovery_consumed_at', true ) ?: null,
                'recovery_unsubscribed_at' => (string) get_post_meta( $post_id, '_codela_recovery_unsubscribed_at', true ) ?: null,
                'recovered_at'         => (string) get_post_meta( $post_id, '_codela_recovered_at', true ) ?: null,
                'recovered_order_id'   => (int) get_post_meta( $post_id, '_codela_recovered_order_id', true ),
                'expired_at'           => (string) get_post_meta( $post_id, '_codela_expired_at', true ) ?: null,
                'created_at'           => (string) get_post_field( 'post_date', $post_id ) ?: $now,
                'updated_at'           => $now,
            ];
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Required migration insert into the plugin-owned table; cache is invalidated on success.
            if ( false === $wpdb->insert( self::table_name(), $row ) ) {
                // Leave the legacy record unmarked so a later upgrade pass can retry.
                continue;
            }
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
            self::invalidate_cart_table_cache();
            update_post_meta( $post_id, '_codela_table_migrated', 1 );
        }
    }

    private function apply_canvas_cart_recovery_enabled_state( string $target_state ) {
        $target_state = sanitize_key( $target_state );
        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error( 'invalid_cart_recovery_state', __( 'Cart recovery state action requires a valid target state.', 'codela-commerce-toolkit' ) );
        }

        $settings = $this->get_settings();
        $settings['enabled'] = ( 'active' === $target_state ) ? 1 : 0;
        $this->save_settings( $settings );

        $this->ensure_cron_schedule( true );

        return true;
    }

    private function schedule_cron( int $start_at = 0 ): string {
        $timestamp  = $start_at > 0 ? $start_at : time();
        $schedules  = wp_get_schedules();
        $recurrence = isset( $schedules['codela_15min'] ) ? 'codela_15min' : 'hourly';

        $scheduled = wp_schedule_event( $timestamp, $recurrence, self::CRON_HOOK, [], true );
        if ( is_wp_error( $scheduled ) && 'hourly' !== $recurrence ) {
            wp_schedule_event( $timestamp, 'hourly', self::CRON_HOOK );
            return 'hourly';
        }

        return $recurrence;
    }

    public function ensure_cron_schedule( bool $force = false ): void {
        $settings = $this->get_settings();
        if ( empty( $settings['enabled'] ) ) {
            wp_clear_scheduled_hook( self::CRON_HOOK );
            return;
        }

        $schedules = wp_get_schedules();
        $expected  = isset( $schedules['codela_15min'] ) ? 'codela_15min' : 'hourly';
        $schedule  = wp_get_schedule( self::CRON_HOOK );

        if ( $force || ! wp_next_scheduled( self::CRON_HOOK ) || $expected !== $schedule ) {
            wp_clear_scheduled_hook( self::CRON_HOOK );
            $this->schedule_cron( time() + MINUTE_IN_SECONDS );
        }
    }

    public function add_cron_schedules( $schedules ) {
        if ( ! isset( $schedules['codela_15min'] ) ) {
            $schedules['codela_15min'] = [
                'interval' => 15 * MINUTE_IN_SECONDS,
                'display'  => did_action( 'init' ) ? __( 'Every 15 minutes', 'codela-commerce-toolkit' ) : 'Every 15 minutes',
            ];
        }
        return $schedules;
    }

    public function reconcile_open_carts_for_admin_view(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $this->reconcile_open_carts_with_orders();
        $this->close_duplicate_open_carts();
    }

    /**
     * Whether WooCommerce's own abandoned cart recovery email is active.
     *
     * WooCommerce 11.0 ships a native recovery email behind the
     * `abandoned_cart_recovery` feature flag. This module uses the flag only to
     * decide what to tell the merchant on the settings screen; the actual
     * hand-off happens through {@see maybe_suppress_wc_native_recovery()}. On
     * WooCommerce below 11.0 the feature does not exist and this returns false.
     *
     * @return bool
     */
    public function wc_native_cart_recovery_active(): bool {
        if ( ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, '11.0', '<' ) ) {
            return false;
        }

        if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
            return false;
        }

        return (bool) \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'abandoned_cart_recovery' );
    }

    /**
     * Whether this module is currently able to send a recovery message.
     *
     * True only when the module is enabled and at least one delivery channel
     * (email, WhatsApp, or SMS) is turned on. This is the single gate that both
     * the WooCommerce suppression filter and the settings notice rely on, so
     * the plugin never silences WooCommerce's own email unless Codela is
     * genuinely ready to take over.
     *
     * @return bool
     */
    public function will_handle_recovery(): bool {
        $s = $this->get_settings();

        if ( empty( $s['enabled'] ) ) {
            return false;
        }

        return ! empty( $s['email_enabled'] )
            || ! empty( $s['whatsapp_enabled'] )
            || ! empty( $s['sms_enabled'] );
    }

    /**
     * Pause WooCommerce's native abandoned cart recovery email when — and only
     * when — Codela is actually going to send its own recovery message.
     *
     * WooCommerce 11.0 exposes this filter as the supported way for a recovery
     * extension to prevent a duplicate core email; it is the same mechanism
     * WooCommerce uses to defer to AutomateWoo and MailPoet. We deliberately
     * gate on {@see will_handle_recovery()} rather than mere module activation:
     * if the merchant enabled the module but left it without an active channel,
     * we do NOT suppress, so WooCommerce's email still covers abandoned carts
     * and the customer is never left with no reminder at all. On WooCommerce
     * below 11.0 the filter never fires, so this is a harmless no-op.
     *
     * @param bool $suppress Whether the send is already suppressed.
     * @return bool
     */
    public function maybe_suppress_wc_native_recovery( $suppress ) {
        // Another handler already claimed suppression — never override that.
        if ( $suppress ) {
            return $suppress;
        }

        if ( function_exists( 'codela_is_module_active' ) && ! codela_is_module_active( $this->slug ) ) {
            return $suppress;
        }

        return $this->will_handle_recovery() ? true : $suppress;
    }

    protected function defaults(): array {
        return [
            'enabled'          => 1,
            'delay_minutes'    => 60,
            'cooldown_hours'   => 24,
            'max_sends'        => 2,
            'require_explicit_optin' => 1,
            'email_enabled'    => 1,
            'email_subject'    => __( 'Your cart is waiting for you!', 'codela-commerce-toolkit' ),
            'email_body'       => __( "Hello {first_name},\n\nWe noticed that you left before completing your cart. You can safely continue where you left off using the link below:\n\n{recovery_link}\n\nThank you,\n{shop_name}", 'codela-commerce-toolkit' ),
            'whatsapp_enabled' => 0,
            'whatsapp_msg'     => __( "Hello {first_name}\n\nYou left items in your cart. Click below to complete your order now:\n{recovery_link}\n\n{shop_name}", 'codela-commerce-toolkit' ),
            'sms_enabled'      => 0,
            'sms_msg'          => function_exists('codela_region_default') ? codela_region_default([ 'TR' => 'Merhaba {first_name}, sepetinizde ürünler var. Siparişinizi tamamlayın: {recovery_link} - {shop_name}', 'en' => 'Hello {first_name}, you left items in your cart. Complete your order: {recovery_link} - {shop_name}' ]) : '',
            'retention_days'   => 30,
            'unconsented_retention_minutes' => 120,
            'coupon_segments'  => [
                [
                    'min_amount'     => 0,
                    'max_amount'     => 0,
                    'coupon_enabled' => 0,
                    'coupon_type'    => 'percent',
                    'coupon_value'   => 10,
                    'expiry_hours'   => 48,
                ],
            ],
        ];
    }
    // save_settings() inherited from ModuleBase

    public function handle_delete_cart(): void {
        check_admin_referer( 'codela_cr_delete' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }

        $del_id = absint( wp_unslash( $_POST['cart_id'] ?? 0 ) );
        if ( $del_id > 0 ) {
            $this->delete_cart_record( $del_id );
        }

        wp_safe_redirect(
            add_query_arg(
                [ 'page' => 'codela-commerce-toolkit', 'view' => 'brain', 'tab' => 'cart-recovery', 'deleted' => '1', '_wpnonce' => wp_create_nonce( 'codela_cart_recovery_manage_view' ) ],
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    public function handle_clear_all(): void {
        check_admin_referer( 'codela_cr_clear_all' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }

        self::clear_all_records();

        wp_safe_redirect(
            add_query_arg(
                [ 'page' => 'codela-commerce-toolkit', 'view' => 'brain', 'tab' => 'cart-recovery', 'cleared' => '1', '_wpnonce' => wp_create_nonce( 'codela_cart_recovery_manage_view' ) ],
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    protected function panel_keys(): array {
        return [ 'delay_minutes', 'max_sends', 'cooldown_hours', 'coupon_segments', 'email_enabled', 'email_subject', 'email_body', 'whatsapp_enabled', 'whatsapp_msg', 'sms_enabled', 'sms_msg' ];
    }

    protected function clean( array $in ): array {
        return [
            'enabled'          => ! empty( $in['enabled'] ) ? 1 : 0,
            'delay_minutes'    => max( 1, absint( $in['delay_minutes'] ?? 60 ) ),
            'cooldown_hours'   => max( 1, absint( $in['cooldown_hours'] ?? 24 ) ),
            'max_sends'        => max( 1, min( 10, absint( $in['max_sends'] ?? 2 ) ) ),
            'require_explicit_optin' => 1,
            'email_enabled'    => ! empty( $in['email_enabled'] ) ? 1 : 0,
            'email_subject'    => sanitize_text_field( $in['email_subject'] ?? '' ),
            'email_body'       => $this->normalize_message_newlines( wp_kses_post( $in['email_body'] ?? '' ) ),
            'whatsapp_enabled' => ! empty( $in['whatsapp_enabled'] ) ? 1 : 0,
            'whatsapp_msg'     => $this->normalize_message_newlines( sanitize_textarea_field( $in['whatsapp_msg'] ?? '' ) ),
            'sms_enabled'      => ! empty( $in['sms_enabled'] ) ? 1 : 0,
            'sms_msg'          => $this->normalize_message_newlines( sanitize_textarea_field( $in['sms_msg'] ?? '' ) ),
            'retention_days'   => max( 1, min( 365, absint( $in['retention_days'] ?? 30 ) ) ),
            'unconsented_retention_minutes' => max( 15, min( 1440, absint( $in['unconsented_retention_minutes'] ?? 120 ) ) ),
            'coupon_segments'  => $this->sanitize_coupon_segments( $in['coupon_segments'] ?? [] ),
        ];
    }

    protected function keep( array $s ): void {
        $this->save_settings( $s );
        $this->ensure_cron_schedule( true );
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-cart-recovery', [ 'updated' => '1' ] );
    }

    // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ AJAX TEST SEND ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬

    private function sanitize_coupon_segments( $raw ): array {
        if ( ! is_array( $raw ) ) {
            return [];
        }

        $segments = [];
        foreach ( $raw as $segment ) {
            if ( ! is_array( $segment ) ) {
                continue;
            }

            $type = sanitize_key( (string) ( $segment['coupon_type'] ?? 'percent' ) );
            if ( ! in_array( $type, [ 'percent', 'fixed_cart' ], true ) ) {
                $type = 'percent';
            }

            $normalized = [
                'min_amount'     => max( 0, (float) ( $segment['min_amount'] ?? 0 ) ),
                'max_amount'     => max( 0, (float) ( $segment['max_amount'] ?? 0 ) ),
                'coupon_enabled' => ! empty( $segment['coupon_enabled'] ) ? 1 : 0,
                'coupon_type'    => $type,
                'coupon_value'   => max( 0, (float) ( $segment['coupon_value'] ?? 0 ) ),
                'expiry_hours'   => max( 1, min( 8760, (int) ( $segment['expiry_hours'] ?? 48 ) ) ),
            ];

            if ( $normalized['max_amount'] > 0 && $normalized['max_amount'] <= $normalized['min_amount'] ) {
                $normalized['max_amount'] = 0;
            }

            $segments[] = $normalized;
            if ( count( $segments ) >= 20 ) {
                break;
            }
        }

        return $segments;
    }

    public function ajax_test_message() {
        if ( ! current_user_can('manage_options') ) wp_send_json_error( __( 'Unauthorized action', 'codela-commerce-toolkit' ) );
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'codela_cart_recovery_test' ) ) wp_send_json_error( __( 'Security error', 'codela-commerce-toolkit' ) );

        $email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        $phone = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
        $s = $this->get_settings();
        $test_coupon_code = $this->has_enabled_coupon_segment( $s ) ? 'CR-TEST10' : '';

        $tokens = [
            '{first_name}'      => __( 'Test Customer', 'codela-commerce-toolkit' ),
            '{last_name}'       => '',
            '{recovery_link}'   => __( 'Test preview only - recovery links are generated for real abandoned carts.', 'codela-commerce-toolkit' ),
            '{shop_name}'       => get_bloginfo('name'),
            '{unsubscribe_url}' => __( '(unsubscribe link generated per cart)', 'codela-commerce-toolkit' ),
            '{coupon_code}'     => $test_coupon_code,
        ];

        $res = [];

        // Email Test
        if ( $email && !empty($s['email_enabled']) ) {
            $subj = $this->replace_tokens( $s['email_subject'], $tokens );
            $body = $this->replace_tokens_with_coupon( $s['email_body'], $tokens, $test_coupon_code, "\n\n" );
            if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
                $result = \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'email',
                    'to'             => $email,
                    'message'        => $body,
                    'subject'        => $subj,
                    'source'         => 'cart-recovery',
                    'recipient_type' => 'customer',
                    'recipient_name' => __( 'Test Customer', 'codela-commerce-toolkit' ),
                    'event_id'       => 'cart-recovery-test-email-' . time(),
                ] );
                $res[] = $this->notification_result_accepted( $result )
                    ? __( 'Email sent.', 'codela-commerce-toolkit' )
                    : __( 'Email error.', 'codela-commerce-toolkit' );
            } elseif ( wp_mail( $email, $subj, $body, ['Content-Type: text/html; charset=UTF-8'] ) ) {
                $res[] = __( 'Email sent.', 'codela-commerce-toolkit' );
            } else {
                $res[] = __( 'Email error.', 'codela-commerce-toolkit' );
            }
        }

        // WA Test
        if ( $phone && !empty($s['whatsapp_enabled']) ) {
            $msg = $this->replace_tokens_with_coupon( $s['whatsapp_msg'], $tokens, $test_coupon_code, "\n\n" );
            if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
                $result = \Codela\Modules\Notifications\Module::notify([ 'channel' => 'whatsapp', 'to' => $phone, 'message' => $msg, 'source' => 'cart-recovery', 'recipient_type' => 'customer', 'recipient_name' => __( 'Test Customer', 'codela-commerce-toolkit' ), 'event_id' => 'cart-recovery-test-whatsapp-' . time() ]);
                if ( $this->notification_result_accepted( $result ) ) {
                    $res[] = __( 'WhatsApp message sent.', 'codela-commerce-toolkit' );
                } else {
                    $res[] = __( 'WhatsApp error.', 'codela-commerce-toolkit' );
                }
            } else {
                $res[] = __( 'WhatsApp module not available', 'codela-commerce-toolkit' );
            }
        }

        // SMS Test
        if ( $phone && !empty($s['sms_enabled']) ) {
            $msg = $this->replace_tokens_with_coupon( $s['sms_msg'], $tokens, $test_coupon_code, ' ' );
            if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
                $result = \Codela\Modules\Notifications\Module::notify([ 'channel' => 'sms', 'to' => $phone, 'message' => $msg, 'source' => 'cart-recovery', 'recipient_type' => 'customer', 'recipient_name' => __( 'Test Customer', 'codela-commerce-toolkit' ), 'event_id' => 'cart-recovery-test-sms-' . time() ]);
                if ( $this->notification_result_accepted( $result ) ) {
                    $res[] = __( 'SMS sent.', 'codela-commerce-toolkit' );
                } else {
                    $res[] = __( 'SMS error.', 'codela-commerce-toolkit' );
                }
            } else {
                $res[] = __( 'SMS module not available', 'codela-commerce-toolkit' );
            }
        }

        if(empty($res)) wp_send_json_error( __( 'Please enter an email or phone number and activate at least one channel.', 'codela-commerce-toolkit' ) );
        wp_send_json_success( implode(" ", $res) );
    }

    // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ CAPTURE LOGIC ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬

    /**
     * Server-side activity tracking.
     *
     * On every cart/checkout page view by a logged-in customer, bump the
     * `_codela_last_activity` timestamp. The cron uses this to determine
     * whether a cart is truly abandoned: cart is "abandoned" only when
     * no activity has happened for `delay_minutes`.
     *
     * Guests are tracked implicitly via WC checkout/cart event hooks once
     * they enter their email on the checkout form.
     */
    public function record_page_view_activity(): void {
        $settings = $this->get_settings();
        if ( empty( $settings['enabled'] ) || is_admin() || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
            return;
        }

        $is_cart_or_checkout = ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() );
        if ( ! $is_cart_or_checkout ) {
            return;
        }

        if ( ! is_user_logged_in() ) {
            return;
        }

        $user  = wp_get_current_user();
        $email = sanitize_email( (string) get_user_meta( $user->ID, 'billing_email', true ) );
        $email = $email ?: sanitize_email( $user->user_email );
        if ( ! $email ) {
            return;
        }

        $open_id = $this->get_open_session_cart_record_id();
        if ( ! $open_id ) {
            $open_id = $this->find_open_cart_by_identity( $email, (int) $user->ID );
        }
        if ( $open_id ) {
            $this->set_session_cart_record_id( (int) $open_id );
            $this->close_duplicate_open_carts_for_email( $email, (int) $open_id );
            $this->update_cart_meta( $open_id, '_codela_last_activity', current_time( 'mysql' ) );
            $this->schedule_cart_due_event( (int) $open_id );
        }
    }

    public function capture_from_checkout_update( $posted_data ) {
        $data = [];

        if ( is_string( $posted_data ) && $posted_data !== '' ) {
            parse_str( $posted_data, $data );
        }

        $this->capture_from_data_array( is_array( $data ) ? $data : [] );
    }

    public function capture_from_store_api_request( ...$args ): void {
        foreach ( $args as $arg ) {
            if ( is_object( $arg ) && method_exists( $arg, 'get_json_params' ) ) {
                $params = $arg->get_json_params();
                if ( is_array( $params ) ) {
                    $this->capture_from_data_array( $params );
                    return;
                }
            }

            if ( is_array( $arg ) ) {
                $this->capture_from_data_array( $arg );
                return;
            }
        }
    }

    private function capture_from_data_array( array $data ): void {
        $billing = [];

        if ( isset( $data['billing_address'] ) && is_array( $data['billing_address'] ) ) {
            $billing = $data['billing_address'];
        } elseif ( isset( $data['customer']['billing_address'] ) && is_array( $data['customer']['billing_address'] ) ) {
            $billing = $data['customer']['billing_address'];
        }

        $email = sanitize_email( wp_unslash( $data['billing_email'] ?? $billing['email'] ?? $data['email'] ?? '' ) );
        if ( ! $email ) {
            return;
        }

        $consent = $this->extract_recovery_consent_from_checkout_data( $data );
        if ( ! $this->can_persist_cart_personal_data( $consent ) ) {
            return;
        }

        $this->capture_cart(
            $email,
            sanitize_text_field( wp_unslash( $data['billing_first_name'] ?? $billing['first_name'] ?? $data['first_name'] ?? '' ) ),
            sanitize_text_field( wp_unslash( $data['billing_last_name'] ?? $billing['last_name'] ?? $data['last_name'] ?? '' ) ),
            sanitize_text_field( wp_unslash( $data['billing_phone'] ?? $billing['phone'] ?? $data['phone'] ?? '' ) ),
            $consent
        );
    }

    public function capture_from_cart_event() {
        if ( ! is_user_logged_in() ) return;
        $user = wp_get_current_user();
        if ( ! $this->can_persist_cart_personal_data( [] ) ) {
            return;
        }
        $billing_email = sanitize_email( (string) get_user_meta( $user->ID, 'billing_email', true ) );
        $this->capture_cart( $billing_email ?: $user->user_email, $user->first_name, $user->last_name, get_user_meta($user->ID, 'billing_phone', true), [] );
    }

    private function capture_cart( $email, $fname, $lname, $phone, array $consent = [] ) {
        $email = strtolower( sanitize_email( (string) $email ) );
        if ( ! $email || ! function_exists( 'WC' ) || ! WC()->cart ) return;

        if ( ! $this->acquire_capture_lock( $email ) ) {
            return;
        }

        try {
            if ( WC()->cart->is_empty() ) {
            $open_id = $this->get_open_session_cart_record_id();
            if ( ! $open_id ) {
                $open_id = $this->find_open_cart_by_identity( $email, is_user_logged_in() ? get_current_user_id() : 0 );
            }
            if ( $open_id ) {
                $this->update_cart_meta( $open_id, '_codela_status', 'closed' );
                    wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ (int) $open_id ] );
                }
                $this->set_session_cart_record_id( 0 );
                return;
            }

            $items = [];
            foreach ( WC()->cart->get_cart() as $ci ) {
                $items[] = [
                    'product_id'   => $ci['product_id'],
                    'variation_id' => $ci['variation_id'],
                    'quantity'     => $ci['quantity'],
                    'line_total'   => (float) ( $ci['line_total'] ?? 0 ) + (float) ( $ci['line_tax'] ?? 0 ),
                ];
            }
            $total = WC()->cart->get_total( 'edit' );

            $open_id = $this->get_open_session_cart_record_id();
            if ( ! $open_id ) {
                $open_id = $this->find_open_cart_by_identity( $email, is_user_logged_in() ? get_current_user_id() : 0 );
            }

            if ( ! $open_id && is_user_logged_in() ) {
                $user = wp_get_current_user();
                if ( $user && ! empty( $user->user_email ) && strtolower( $user->user_email ) !== strtolower( $email ) ) {
                    $open_id = $this->find_open_cart_by_identity( $user->user_email, (int) $user->ID );
                }
                if ( ! $open_id ) {
                    $open_id = $this->find_open_cart_by_user_id( (int) $user->ID );
                }
            }

            if ( $open_id && '' !== (string) $this->get_cart_meta( $open_id, '_codela_recovery_consumed_at', true ) ) {
                $this->update_cart_meta( $open_id, '_codela_status', 'closed' );
                wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ (int) $open_id ] );
                $this->set_session_cart_record_id( 0 );
                $open_id = 0;
            }

            $now = current_time( 'mysql' );
            $cart_id = 0;

            if ( ! $open_id ) {
                $open_id = $this->find_open_cart_by_identity( $email, is_user_logged_in() ? get_current_user_id() : 0 );
            }

            if ( $open_id ) {
                $this->update_cart_meta( $open_id, '_codela_email', $email );
                $this->update_cart_meta( $open_id, '_codela_fname', $fname );
                $this->update_cart_meta( $open_id, '_codela_lname', $lname );
                if ( is_user_logged_in() ) {
                    $this->update_cart_meta( $open_id, '_codela_user_id', get_current_user_id() );
                }
                $this->update_cart_meta( $open_id, '_codela_items', $items );
                $this->update_cart_meta( $open_id, '_codela_total', $total );
                $this->update_cart_meta( $open_id, '_codela_phone', $phone );
                $this->persist_recovery_consent( (int) $open_id, $consent );
                $this->update_cart_meta( $open_id, '_codela_modified', $now );
                $this->update_cart_meta( $open_id, '_codela_last_activity', $now );
                if ( '' === (string) $this->get_cart_meta( $open_id, '_codela_hash', true ) ) {
                    $this->update_cart_meta( $open_id, '_codela_hash', wp_generate_password( 32, false, false ) );
                    $this->update_cart_meta( $open_id, '_codela_hash_created_at', $now );
                }
                $cart_id = (int) $open_id;
            } else {
                $cart_id = $this->create_cart_record( [
                    'email'           => $email,
                    'fname'           => $fname,
                    'lname'           => $lname,
                    'user_id'         => is_user_logged_in() ? get_current_user_id() : 0,
                    'phone'           => $phone,
                    'items'           => $items,
                    'total'           => $total,
                    'status'          => 'open',
                    'hash'            => wp_generate_password( 32, false, false ),
                    'hash_created_at' => $now,
                    'modified'        => $now,
                    'last_activity'   => $now,
                    'send_count'      => 0,
                ] );
                $this->persist_recovery_consent( (int) $cart_id, $consent );
            }

            if ( $cart_id > 0 ) {
                $this->set_session_cart_record_id( $cart_id );
                $this->close_duplicate_open_carts_for_email( $email, $cart_id );
                $this->schedule_cart_due_event( $cart_id );
            }

            // NOTE: cart.abandoned webhook dispatch happens only inside send_recovery_messages()
            // after the per-cart event confirms inactivity for delay_minutes.
        } finally {
            $this->release_capture_lock( $email );
        }
    }

    private function can_persist_cart_personal_data( array $consent ): bool {
        // v4: Cart Recovery may persist personal data only when the customer has
        // explicitly granted cart_recovery permission for at least one channel.
        foreach ( [ 'email', 'sms', 'whatsapp' ] as $channel ) {
            if ( isset( $consent[ $channel ] ) && 'yes' === $consent[ $channel ] ) {
                return true;
            }
        }

        if ( is_user_logged_in() && function_exists( 'codela_consent_center_allows' ) ) {
            $user  = wp_get_current_user();
            $email = sanitize_email( (string) ( $user->user_email ?? '' ) );
            $phone = (string) get_user_meta( get_current_user_id(), 'billing_phone', true );
            foreach ( [ 'email', 'sms', 'whatsapp' ] as $channel ) {
                if ( codela_consent_center_allows( [ 'user_id' => get_current_user_id(), 'email' => $email, 'phone' => $phone ], $channel, 'cart_recovery', false ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    private function extract_recovery_consent_from_checkout_data( array $data ): array {
        $sources = [ $data ];
        foreach ( [ 'additional_fields', 'extensions' ] as $key ) {
            if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
                $sources[] = $data[ $key ];
            }
        }
        if ( isset( $data['extensions']['codela'] ) && is_array( $data['extensions']['codela'] ) ) {
            $sources[] = $data['extensions']['codela'];
        }

        // Checkout uses one explicit optional choice per purpose. Apply the
        // Cart Recovery choice only to the active channels named beside it.
        foreach ( $sources as $source ) {
            foreach ( [
                'codela_comm_optional_cart_recovery',
                'codela/comm_cart_recovery',
                'comm_cart_recovery',
                'codela_comm_optional',
                'codela/comm_optional',
                'comm_optional',
            ] as $key ) {
                if ( ! array_key_exists( $key, $source ) ) {
                    continue;
                }

                $status  = ! empty( $source[ $key ] ) && 'no' !== strtolower( (string) $source[ $key ] ) ? 'yes' : 'no';
                $consent = [];
                $bundle  = function_exists( 'codela_consent_center_checkout_communication_bundle' )
                    ? codela_consent_center_checkout_communication_bundle()
                    : [];
                foreach ( (array) ( $bundle['pairs'] ?? [] ) as $pair ) {
                    if ( 'cart_recovery' !== (string) ( $pair['scope'] ?? '' ) ) {
                        continue;
                    }
                    $channel = sanitize_key( (string) ( $pair['channel'] ?? '' ) );
                    if ( in_array( $channel, [ 'email', 'sms', 'whatsapp' ], true ) ) {
                        $consent[ $channel ] = $status;
                    }
                }
                return $consent;
            }
        }

        // Legacy per-channel fields remain readable for cached checkouts.
        $channels = [
            'email'    => [ 'codela_comm_email', 'codela/comm_email', 'comm_email' ],
            'sms'      => [ 'codela_comm_sms', 'codela/comm_sms', 'comm_sms' ],
            'whatsapp' => [ 'codela_comm_whatsapp', 'codela/comm_whatsapp', 'comm_whatsapp' ],
        ];

        $consent = [];
        foreach ( $channels as $channel => $keys ) {
            foreach ( $sources as $source ) {
                foreach ( $keys as $key ) {
                    if ( array_key_exists( $key, $source ) ) {
                        $consent[ $channel ] = ! empty( $source[ $key ] ) && 'no' !== strtolower( (string) $source[ $key ] ) ? 'yes' : 'no';
                        break 2;
                    }
                }
            }
        }

        return $consent;
    }

    private function persist_recovery_consent( int $cart_id, array $consent ): void {
        $email = strtolower( trim( (string) $this->get_effective_cart_email( $cart_id ) ) );
        $phone = (string) $this->get_cart_meta( $cart_id, '_codela_phone', true );
        foreach ( [ 'email', 'sms', 'whatsapp' ] as $channel ) {
            if ( isset( $consent[ $channel ] ) && in_array( $consent[ $channel ], [ 'yes', 'no' ], true ) ) {
                $this->update_cart_meta( $cart_id, '_codela_recovery_consent_' . $channel, $consent[ $channel ] );
                if ( function_exists( 'codela_consent_sync_enqueue_consent' ) ) {
                    codela_consent_sync_enqueue_consent(
                        [ 'email' => $email, 'phone' => $phone ],
                        $channel,
                        $consent[ $channel ],
                        'cart_recovery_capture',
                        [ 'cart_id' => $cart_id ]
                    );
                }
            }
        }
    }

    private function find_open_cart_by_email( $email ) {
        $ids = $this->find_open_carts_by_email( $email, 1 );
        return ! empty( $ids ) ? (int) $ids[0] : 0;
    }

    private function find_open_cart_by_identity( string $email, int $user_id = 0 ): int {
        $email   = strtolower( sanitize_email( $email ) );
        $user_id = absint( $user_id );
        if ( '' === $email && $user_id <= 0 ) {
            return 0;
        }

        if ( $this->has_cart_table() ) {
            global $wpdb;
            $cache_key = self::cart_cache_key( 'open_identity_' . md5( $email . '|' . $user_id ) );
            $cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
            if ( false !== $cached ) {
                return absint( $cached );
            }

            $table_identifier = esc_sql( self::table_sql_identifier() );
            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Escaped plugin-table identifier; values are parameterized and the result is cached below.
            if ( '' !== $email && $user_id > 0 ) {
                $id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM " . $table_identifier . " WHERE status = 'open' AND (LOWER(email) = %s OR user_id = %d) ORDER BY updated_at DESC, id DESC LIMIT 1", $email, $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned table identifier is sanitized; identifiers cannot be parameterized on supported WP 5.8.
            } elseif ( '' !== $email ) {
                $id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM " . $table_identifier . " WHERE status = 'open' AND LOWER(email) = %s ORDER BY updated_at DESC, id DESC LIMIT 1", $email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned table identifier is sanitized; identifiers cannot be parameterized on supported WP 5.8.
            } else {
                $id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM " . $table_identifier . " WHERE status = 'open' AND user_id = %d ORDER BY updated_at DESC, id DESC LIMIT 1", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned table identifier is sanitized; identifiers cannot be parameterized on supported WP 5.8.
            }
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            wp_cache_set( $cache_key, absint( $id ), self::CACHE_GROUP, MINUTE_IN_SECONDS );
            return absint( $id );
        }

        $meta_query = [
            'relation' => 'AND',
            [ 'key' => '_codela_status', 'value' => 'open' ],
        ];
        $identity_query = [ 'relation' => 'OR' ];
        if ( '' !== $email ) {
            $identity_query[] = [ 'key' => '_codela_email', 'value' => $email ];
        }
        if ( $user_id > 0 ) {
            $identity_query[] = [ 'key' => '_codela_user_id', 'value' => $user_id, 'compare' => '=', 'type' => 'NUMERIC' ];
        }
        $meta_query[] = $identity_query;

        $q = new \WP_Query([
            'post_type'      => self::CPT,
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'orderby'        => 'date',
            'order'          => 'DESC',
            'meta_query'     => $meta_query,
        ]);

        return ! empty( $q->posts ) ? absint( $q->posts[0] ) : 0;
    }

    private function find_open_carts_by_email( $email, int $limit = 20 ): array {
        $email = strtolower( sanitize_email( (string) $email ) );
        if ( '' === $email ) {
            return [];
        }

        if ( $this->has_cart_table() ) {
            global $wpdb;
            $table_identifier = esc_sql( self::table_sql_identifier() );
            $cache_key        = self::cart_cache_key( 'open_email_' . md5( $email . '|' . max( 1, $limit ) ) );
            $cached           = wp_cache_get( $cache_key, self::CACHE_GROUP );
            if ( false !== $cached ) {
                return array_map( 'intval', (array) $cached );
            }

            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Escaped plugin-table identifier; result is cached below.
            $ids = $wpdb->get_col(
                $wpdb->prepare(
                    'SELECT id FROM ' . $table_identifier . ' WHERE LOWER(email) = %s AND status = %s ORDER BY updated_at DESC, id DESC LIMIT %d',
                    $email,
                    'open',
                    max( 1, $limit )
                )
            );
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $ids = array_map( 'intval', (array) $ids );
            wp_cache_set( $cache_key, $ids, self::CACHE_GROUP, MINUTE_IN_SECONDS );
            return $ids;
        }

        $q = new \WP_Query([
            'post_type'      => self::CPT,
            'post_status'    => 'any',
            'posts_per_page' => max( 1, $limit ),
            'fields'         => 'ids',
            'orderby'        => 'date',
            'order'          => 'DESC',
            'meta_query' => [
                'relation' => 'AND',
                [ 'key' => '_codela_email', 'value' => $email ],
                [ 'key' => '_codela_status', 'value' => 'open' ]
            ]
        ]);
        return array_map( 'intval', $q->posts );
    }

    private function find_open_cart_by_user_id( int $user_id ): int {
        if ( $user_id <= 0 ) {
            return 0;
        }

        if ( $this->has_cart_table() ) {
            global $wpdb;
            $table_identifier = esc_sql( self::table_sql_identifier() );
            $cache_key        = self::cart_cache_key( 'open_user_' . $user_id );
            $cached           = wp_cache_get( $cache_key, self::CACHE_GROUP );
            if ( false !== $cached ) {
                return absint( $cached );
            }

            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Escaped plugin-table identifier; result is cached below.
            $cart_id = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT id FROM ' . $table_identifier . ' WHERE user_id = %d AND status = %s ORDER BY updated_at DESC, id DESC LIMIT 1',
                    $user_id,
                    'open'
                )
            );
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            wp_cache_set( $cache_key, $cart_id, self::CACHE_GROUP, MINUTE_IN_SECONDS );
            return $cart_id;
        }

        $q = new \WP_Query([
            'post_type'      => self::CPT,
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'orderby'        => 'date',
            'order'          => 'DESC',
            'meta_query'     => [
                'relation' => 'AND',
                [ 'key' => '_codela_user_id', 'value' => $user_id, 'compare' => '=', 'type' => 'NUMERIC' ],
                [ 'key' => '_codela_status', 'value' => 'open' ],
            ],
        ]);

        return ! empty( $q->posts ) ? (int) $q->posts[0] : 0;
    }

    private function get_effective_cart_email( int $cart_id ): string {
        $email   = sanitize_email( (string) $this->get_cart_meta( $cart_id, '_codela_email', true ) );
        $user_id = (int) $this->get_cart_meta( $cart_id, '_codela_user_id', true );

        if ( $user_id > 0 ) {
            $billing_email = sanitize_email( (string) get_user_meta( $user_id, 'billing_email', true ) );
            if ( $billing_email ) {
                $email = $billing_email;
            }
        }

        if ( $email ) {
            $this->update_cart_meta( $cart_id, '_codela_email', $email );
        }

        return $email;
    }

    /**
     * When does this cart's next reminder become due?
     *
     * - For first reminder: last_activity + delay_minutes
     * - For subsequent reminders: last_sent + cooldown_hours
     */
    private function get_cart_due_timestamps( int $cart_id ): array {
        $settings       = $this->get_settings();
        $delay_seconds  = max( 1, (int) ( $settings['delay_minutes'] ?? 60 ) ) * MINUTE_IN_SECONDS;
        $cooldown       = max( 1, (int) ( $settings['cooldown_hours'] ?? 24 ) ) * HOUR_IN_SECONDS;
        $send_count     = (int) $this->get_cart_meta( $cart_id, '_codela_send_count', true );
        $last_sent      = (string) $this->get_cart_meta( $cart_id, '_codela_last_sent', true );
        $last_activity  = (string) $this->get_cart_meta( $cart_id, '_codela_last_activity', true );

        $start_local_ts = $send_count > 0 && '' !== $last_sent ? $this->local_mysql_to_timestamp( $last_sent ) : ( '' !== $last_activity ? $this->local_mysql_to_timestamp( $last_activity ) : 0 );
        $total_seconds  = $send_count > 0 ? $cooldown : $delay_seconds;
        $due_local_ts   = $start_local_ts ? $start_local_ts + $total_seconds : 0;
        // DateTimeImmutable::getTimestamp() returns a real Unix timestamp.
        // current_time( 'timestamp' ) includes the site's UTC offset and must
        // not be compared with it, otherwise positive-offset sites can become
        // due immediately.
        $now_local_ts   = time();

        return [
            'due_local' => $due_local_ts,
            'remaining' => $due_local_ts > 0 ? max( 0, $due_local_ts - $now_local_ts ) : 0,
            'total'     => $total_seconds,
        ];
    }

    /**
     * Schedule (or reschedule) the precise per-cart due event.
     *
     * Called whenever last_activity changes (so the timer resets) or after
     * a reminder is sent (so the next cooldown reminder is scheduled). The
     * 15-min cron acts only as a safety net if wp-cron misses an event.
     */
    private function schedule_cart_due_event( int $cart_id ): void {
        if ( $cart_id <= 0 ) {
            return;
        }

        $settings = $this->get_settings();
        if ( empty( $settings['enabled'] ) ) {
            wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ $cart_id ] );
            return;
        }

        $status = sanitize_key( (string) $this->get_cart_meta( $cart_id, '_codela_status', true ) );
        $count  = (int) $this->get_cart_meta( $cart_id, '_codela_send_count', true );
        $max    = max( 1, min( 10, (int) ( $settings['max_sends'] ?? 2 ) ) );
        $consumed = (string) $this->get_cart_meta( $cart_id, '_codela_recovery_consumed_at', true );
        if ( $this->is_recovery_token_expired( $cart_id ) ) {
            $this->expire_cart_token( $cart_id );
            return;
        }
        if ( 'open' !== $status || '' !== $consumed || $count >= $max ) {
            wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ $cart_id ] );
            return;
        }

        $due = $this->get_cart_due_timestamps( $cart_id );
        if ( empty( $due['due_local'] ) ) {
            return;
        }

        $now_local_ts = time();
        $due_utc_ts   = time() + max( 0, $due['due_local'] - $now_local_ts );

        wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ $cart_id ] );
        wp_schedule_single_event( $due_utc_ts, self::CART_DUE_HOOK, [ $cart_id ] );
    }

    public function process_due_cart( $cart_id ): void {
        $cart_id = (int) $cart_id;
        if ( $cart_id <= 0 ) {
            return;
        }

        $settings = $this->get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return;
        }

        $status = sanitize_key( (string) $this->get_cart_meta( $cart_id, '_codela_status', true ) );
        $count  = (int) $this->get_cart_meta( $cart_id, '_codela_send_count', true );
        $max    = max( 1, min( 10, (int) ( $settings['max_sends'] ?? 2 ) ) );
        if ( $this->is_recovery_token_expired( $cart_id ) ) {
            $this->expire_cart_token( $cart_id );
            return;
        }
        if ( 'open' !== $status || $count >= $max || '' !== (string) $this->get_cart_meta( $cart_id, '_codela_recovery_consumed_at', true ) ) {
            return;
        }

        $due = $this->get_cart_due_timestamps( $cart_id );
        if ( ! empty( $due['remaining'] ) ) {
            // A stale event may fire early after a timezone or delay-setting
            // change. Put it back at the currently calculated due time.
            $this->schedule_cart_due_event( $cart_id );
            return;
        }

        $this->send_recovery_messages( $cart_id );
    }

    public function ajax_cart_status(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized action', 'codela-commerce-toolkit' ) ], 403 );
        }
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'codela_cart_recovery_status' ) ) {
            wp_send_json_error( [ 'message' => __( 'Security error', 'codela-commerce-toolkit' ) ], 403 );
        }

        $ids = array_map( 'absint', (array) wp_unslash( $_POST['cart_ids'] ?? [] ) );
        $ids = array_values( array_filter( $ids ) );
        if ( empty( $ids ) ) {
            wp_send_json_success( [ 'carts' => [] ] );
        }

        $settings       = $this->get_settings();
        $delay_seconds  = max( 1, (int) ( $settings['delay_minutes'] ?? 60 ) ) * MINUTE_IN_SECONDS;
        $cooldown       = max( 1, (int) ( $settings['cooldown_hours'] ?? 24 ) ) * HOUR_IN_SECONDS;
        $max_sends      = max( 1, min( 10, (int) ( $settings['max_sends'] ?? 2 ) ) );

        $out = [];
        foreach ( $ids as $cart_id ) {
            $status     = sanitize_key( (string) $this->get_cart_meta( $cart_id, '_codela_status', true ) );
            $send_count = (int) $this->get_cart_meta( $cart_id, '_codela_send_count', true );
            $due        = $this->get_cart_due_timestamps( $cart_id );
            $total      = $send_count > 0 ? $cooldown : $delay_seconds;
            $last_sent  = (string) $this->get_cart_meta( $cart_id, '_codela_last_sent', true );
            $channels   = $this->get_cart_meta( $cart_id, '_codela_last_sent_channels', true );
            if ( ! is_array( $channels ) ) {
                $channels = [];
            }

            $out[] = [
                'cart_id'           => $cart_id,
                'status'            => $status,
                'send_count'        => $send_count,
                'max_sends'         => $max_sends,
                'remaining'         => ( $status === 'open' && $send_count < $max_sends ) ? (int) $due['remaining'] : 0,
                'total'             => (int) $total,
                'last_sent_ts'      => $last_sent !== '' ? strtotime( $last_sent ) : 0,
                'last_sent_channels'=> array_values( $channels ),
            ];
        }

        wp_send_json_success( [ 'carts' => $out ] );
    }

    public function ajax_process_due_cart(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized action', 'codela-commerce-toolkit' ) ], 403 );
        }

        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'codela_cart_recovery_due' ) ) {
            wp_send_json_error( [ 'message' => __( 'Security error', 'codela-commerce-toolkit' ) ], 403 );
        }

        $cart_id = absint( wp_unslash( $_POST['cart_id'] ?? 0 ) );
        $this->process_due_cart( $cart_id );

        wp_send_json_success( [
            'cart_id'    => $cart_id,
            'send_count' => (int) $this->get_cart_meta( $cart_id, '_codela_send_count', true ),
            'status'     => sanitize_key( (string) $this->get_cart_meta( $cart_id, '_codela_status', true ) ),
        ] );
    }

    // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ CRON & DELIVERY ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬

    public function run_cron() {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) return;

        $this->reconcile_open_carts_with_orders();

        $delay_min    = (int) $s['delay_minutes'];
        $cooldown_sec = (int) $s['cooldown_hours'] * 3600;
        $max_sends    = (int) $s['max_sends'];

        if ( $this->has_cart_table() ) {
            global $wpdb;
            $table       = esc_sql( self::table_sql_identifier() );
            $now_ts      = time();
            $retention_days = max( 1, min( 365, (int) ( $s['retention_days'] ?? 30 ) ) );
            $unconsented_retention_minutes = max( 15, min( 1440, (int) ( $s['unconsented_retention_minutes'] ?? 120 ) ) );
            $old_cutoff  = wp_date( 'Y-m-d H:i:s', $now_ts - ( $retention_days * DAY_IN_SECONDS ), wp_timezone() );
            $unconsented_cutoff = wp_date( 'Y-m-d H:i:s', $now_ts - ( $unconsented_retention_minutes * MINUTE_IN_SECONDS ), wp_timezone() );
            $due_cutoff  = wp_date( 'Y-m-d H:i:s', $now_ts - ( $delay_min * MINUTE_IN_SECONDS ), wp_timezone() );
            $sent_cutoff = wp_date( 'Y-m-d H:i:s', $now_ts - $cooldown_sec, wp_timezone() );

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Custom operational table cleanup; plugin-owned table identifier is sanitized.
            $unconsented_ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM " . $table . " WHERE status = 'consent_missing' AND created_at < %s LIMIT %d", $unconsented_cutoff, self::CLEANUP_BATCH_SIZE ) );
            foreach ( array_map( 'intval', (array) $unconsented_ids ) as $cleanup_id ) {
                $this->delete_cart_record( $cleanup_id );
            }

            $cleanup_ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM " . $table . " WHERE status IN ('recovered','expired','closed') AND created_at < %s LIMIT %d", $old_cutoff, self::CLEANUP_BATCH_SIZE ) );
            foreach ( array_map( 'intval', (array) $cleanup_ids ) as $cleanup_id ) {
                $this->delete_cart_record( $cleanup_id );
            }
            $exhausted_ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM " . $table . " WHERE status = 'open' AND created_at < %s AND send_count >= %d LIMIT %d", $old_cutoff, $max_sends, self::CLEANUP_BATCH_SIZE ) );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
            foreach ( array_map( 'intval', (array) $exhausted_ids ) as $cleanup_id ) {
                $this->delete_cart_record( $cleanup_id );
            }

            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh bounded operational-table query; stale cached recovery candidates must not be dispatched.
            $ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT id FROM " . $table . "
                     WHERE status = 'open'
                       AND last_activity <= %s
                       AND send_count < %d
                       AND (recovery_consumed_at IS NULL OR recovery_consumed_at = '')
                       AND (send_count = 0 OR last_sent IS NULL OR last_sent = '' OR last_sent <= %s)
                     ORDER BY last_activity ASC
                     LIMIT 50",
                    $due_cutoff,
                    $max_sends,
                    $sent_cutoff
                )
            );
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

            foreach ( array_map( 'intval', (array) $ids ) as $id ) {
                if ( $this->is_recovery_token_expired( $id ) ) {
                    $this->expire_cart_token( $id );
                    continue;
                }
                $this->send_recovery_messages( $id );
            }

            return;
        }

        // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ Eski kayÃƒâ€Ã‚Â±tlarÃƒâ€Ã‚Â± temizle ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬
        // 30 gÃƒÆ’Ã‚Â¼n geÃƒÆ’Ã‚Â§miÃƒâ€¦Ã…Â¸ "recovered" kayÃƒâ€Ã‚Â±tlarÃƒâ€Ã‚Â± sil
        $old_recovered = new \WP_Query([
            'post_type'      => self::CPT,
            'post_status'    => 'any',
            'posts_per_page' => self::CLEANUP_BATCH_SIZE,
            'fields'         => 'ids',
            'date_query'     => [ [ 'before' => '30 days ago' ] ],
            'meta_query'     => [ [ 'key' => '_codela_status', 'value' => [ 'recovered', 'expired', 'closed' ], 'compare' => 'IN' ] ],
        ]);
        foreach ( $old_recovered->posts as $old_id ) {
            $this->delete_cart_record( (int) $old_id );
        }

        // max_sends dolu ama hÃƒÆ’Ã‚Â¢lÃƒÆ’Ã‚Â¢ "open" kalan kayÃƒâ€Ã‚Â±tlarÃƒâ€Ã‚Â± da 30 gÃƒÆ’Ã‚Â¼nde temizle
        $exhausted = new \WP_Query([
            'post_type'      => self::CPT,
            'post_status'    => 'any',
            'posts_per_page' => self::CLEANUP_BATCH_SIZE,
            'fields'         => 'ids',
            'date_query'     => [ [ 'before' => '30 days ago' ] ],
            'meta_query'     => [
                'relation' => 'AND',
                [ 'key' => '_codela_status', 'value' => 'open' ],
                [ 'key' => '_codela_send_count', 'value' => $max_sends, 'compare' => '>=', 'type' => 'NUMERIC' ],
            ],
        ]);
        foreach ( $exhausted->posts as $old_id ) {
            $this->delete_cart_record( (int) $old_id );
        }
        // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬

        $now_ts = time();
        $cutoff = wp_date( 'Y-m-d H:i:s', $now_ts - ( $delay_min * MINUTE_IN_SECONDS ), wp_timezone() );

        // Safety-net pass: pick up open carts whose per-cart wp_schedule_single_event
        // did not fire (e.g. wp-cron missed under low traffic).
        $q = new \WP_Query([
            'post_type'      => self::CPT,
            'post_status'    => 'any',
            'posts_per_page' => 50,
            'fields'         => 'ids',
            'meta_query'     => [
                'relation' => 'AND',
                [ 'key' => '_codela_status', 'value' => 'open' ],
                [ 'key' => '_codela_last_activity', 'value' => $cutoff, 'compare' => '<=' ],
            ],
        ]);

        foreach ( $q->posts as $id ) {
            $count = (int) $this->get_cart_meta( $id, '_codela_send_count', true );
            if ( $count >= $max_sends ) continue;
            if ( $this->is_recovery_token_expired( (int) $id ) ) {
                $this->expire_cart_token( (int) $id );
                continue;
            }
            if ( '' !== (string) $this->get_cart_meta( $id, '_codela_recovery_consumed_at', true ) ) continue;

            $last_sent = $this->get_cart_meta( $id, '_codela_last_sent', true );
            if ( $last_sent && ( $now_ts - $this->local_mysql_to_timestamp( (string) $last_sent ) ) < $cooldown_sec ) continue;

            $this->send_recovery_messages( (int) $id );
        }
    }

    private function reconcile_open_carts_with_orders(): void {
        if ( ! function_exists( 'wc_get_orders' ) ) {
            return;
        }

        if ( $this->has_cart_table() ) {
            global $wpdb;
            $table_identifier = esc_sql( self::table_sql_identifier() );
            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh bounded operational-table reconciliation query.
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, email, modified, created_at FROM ' . $table_identifier . ' WHERE status = %s ORDER BY updated_at DESC LIMIT %d', 'open', 50 ) );
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            foreach ( (array) $rows as $row ) {
                $email = sanitize_email( (string) ( $row->email ?? '' ) );
                if ( '' === $email ) {
                    continue;
                }

                $cart_ts = $this->local_mysql_to_timestamp( (string) ( $row->modified ?: $row->created_at ) );
                if ( ! $cart_ts ) {
                    continue;
                }

                $recoverable_statuses = function_exists( 'codela_get_wc_order_status_keys_safe' )
                    ? array_diff( codela_get_wc_order_status_keys_safe(), [ 'wc-cancelled', 'wc-refunded', 'wc-failed' ] )
                    : [ 'pending', 'processing', 'on-hold', 'completed', 'shipped' ];

                $order_ids = wc_get_orders( [
                    'limit'         => 1,
                    'return'        => 'ids',
                    'billing_email' => $email,
                    'status'        => $recoverable_statuses,
                    'date_created'  => '>' . ( $cart_ts - 10 * MINUTE_IN_SECONDS ),
                    'orderby'       => 'date',
                    'order'         => 'DESC',
                ] );

                if ( empty( $order_ids ) ) {
                    continue;
                }

                $order_id = (int) $order_ids[0];
                $cart_id  = (int) $row->id;
                $this->update_cart_meta( $cart_id, '_codela_status', 'recovered' );
                $this->update_cart_meta( $cart_id, '_codela_recovered_at', current_time( 'mysql' ) );
                $this->update_cart_meta( $cart_id, '_codela_recovered_order_id', $order_id );
                wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ $cart_id ] );
                $this->dispatch_cart_recovered_event( $cart_id, $order_id );
            }
            return;
        }

        $open_carts = new \WP_Query( [
            'post_type'      => self::CPT,
            'post_status'    => 'any',
            'posts_per_page' => 50,
            'fields'         => 'ids',
            'orderby'        => 'date',
            'order'          => 'DESC',
            'meta_query'     => [ [ 'key' => '_codela_status', 'value' => 'open' ] ],
        ] );

        foreach ( $open_carts->posts as $cart_id ) {
            $email = sanitize_email( (string) $this->get_cart_meta( $cart_id, '_codela_email', true ) );
            if ( '' === $email ) {
                continue;
            }

            $modified = (string) $this->get_cart_meta( $cart_id, '_codela_modified', true );
            $cart_ts  = $modified !== '' ? $this->local_mysql_to_timestamp( $modified ) : $this->local_mysql_to_timestamp( (string) get_post_field( 'post_date', $cart_id ) );
            if ( ! $cart_ts ) {
                continue;
            }

            $recoverable_statuses = function_exists( 'codela_get_wc_order_status_keys_safe' )
                ? array_diff( codela_get_wc_order_status_keys_safe(), [ 'wc-cancelled', 'wc-refunded', 'wc-failed' ] )
                : [ 'pending', 'processing', 'on-hold', 'completed', 'shipped' ];

            $order_ids = wc_get_orders( [
                'limit'         => 1,
                'return'        => 'ids',
                'billing_email' => $email,
                'status'        => $recoverable_statuses,
                'date_created'  => '>' . ( $cart_ts - 10 * MINUTE_IN_SECONDS ),
                'orderby'       => 'date',
                'order'         => 'DESC',
            ] );

            if ( empty( $order_ids ) ) {
                continue;
            }

            $order_id = (int) $order_ids[0];
            $this->update_cart_meta( $cart_id, '_codela_status', 'recovered' );
            $this->update_cart_meta( $cart_id, '_codela_recovered_at', current_time( 'mysql' ) );
            $this->update_cart_meta( $cart_id, '_codela_recovered_order_id', $order_id );
            wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ (int) $cart_id ] );
            $this->dispatch_cart_recovered_event( (int) $cart_id, $order_id );
        }
    }

    private function send_recovery_messages( int $id ) {
        if ( ! $this->acquire_send_lock( $id ) ) {
            return false;
        }

        try {
        $status = sanitize_key( (string) $this->get_cart_meta( $id, '_codela_status', true ) );
        if ( $this->is_recovery_token_expired( $id ) ) {
            $this->expire_cart_token( $id );
            return false;
        }
        if ( 'open' !== $status || '' !== (string) $this->get_cart_meta( $id, '_codela_recovery_consumed_at', true ) ) {
            return false;
        }

        $email = $this->get_effective_cart_email( $id );
        $phone = $this->get_cart_meta( $id, '_codela_phone', true );
        if ( ! $email ) return false;

        $s    = $this->get_settings();
        $hash = $this->get_cart_meta( $id, '_codela_hash', true );
        if ( '' === (string) $hash ) {
            $hash = wp_generate_password( 32, false, false );
            $this->update_cart_meta( $id, '_codela_hash', $hash );
            $this->update_cart_meta( $id, '_codela_hash_created_at', current_time( 'mysql' ) );
        }
        $link = add_query_arg( [ 'codela_recover_cart' => $id, 'hash' => $hash ], home_url('/') );

        $unsub_email = $this->build_unsubscribe_url( $id, 'email' );
        $unsub_sms   = $this->build_unsubscribe_url( $id, 'sms' );
        $unsub_wa    = $this->build_unsubscribe_url( $id, 'whatsapp' );
        $coupon_code = $this->get_or_create_cart_coupon_code( $id, $s );

        $tokens_email = [
            '{first_name}'      => (string) $this->get_cart_meta( $id, '_codela_fname', true ) ?: __( 'Customer', 'codela-commerce-toolkit' ),
            '{last_name}'       => (string) $this->get_cart_meta( $id, '_codela_lname', true ),
            '{recovery_link}'   => $link,
            '{shop_name}'       => get_bloginfo( 'name' ),
            '{unsubscribe_url}' => $unsub_email,
            '{coupon_code}'     => $coupon_code,
        ];
        $tokens_sms = array_merge( $tokens_email, [ '{unsubscribe_url}' => $unsub_sms ] );
        $tokens_wa  = array_merge( $tokens_email, [ '{unsubscribe_url}' => $unsub_wa ] );

        $sent_channels = [];
        $skipped_consent = [];

        // One event_id groups all channel sends for this single recovery attempt
        // so the notification log can render them as a single row.
        $send_count_now = (int) $this->get_cart_meta( $id, '_codela_send_count', true ) + 1;
        $event_id = 'cart-recov-' . $id . '-' . $send_count_now . '-' . time();

        if ( ! empty( $s['email_enabled'] ) ) {
            if ( ! $this->is_channel_consented( $id, 'email', $s ) ) {
                $skipped_consent[] = 'email';
            } else {
            $subj = $this->replace_tokens( $s['email_subject'], $tokens_email );
            $body = $this->replace_tokens_with_coupon( $s['email_body'], $tokens_email, $coupon_code, "\n\n" );

            if ( strpos( $body, $unsub_email ) === false ) {
                $body .= "\n\n---\n" . sprintf(
                    /* translators: %s: unsubscribe URL */
                    __( 'To stop receiving these reminders, click here: %s', 'codela-commerce-toolkit' ),
                    $unsub_email
                );
            }

            if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
                $result = \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'email',
                    'to'             => $email,
                    'message'        => $body,
                    'subject'        => $subj,
                    'source'         => 'cart-recovery',
                    'recipient_type' => 'customer',
                    'recipient_name' => trim( (string) $this->get_cart_meta( $id, '_codela_fname', true ) . ' ' . (string) $this->get_cart_meta( $id, '_codela_lname', true ) ),
                    'event_id'       => $event_id,
                    'purpose'        => 'cart_recovery',
                ] );
                if ( $this->notification_result_accepted( $result ) ) {
                    $sent_channels[] = 'email';
                }
            } else {
                if ( wp_mail( $email, $subj, $body, [ 'Content-Type: text/html; charset=UTF-8' ] ) ) {
                    $sent_channels[] = 'email';
                }
            }
            }
        }

        if ( ! empty( $s['whatsapp_enabled'] ) && $phone && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            if ( ! $this->is_channel_consented( $id, 'whatsapp', $s ) ) {
                $skipped_consent[] = 'whatsapp';
            } else {
                $msg = $this->replace_tokens_with_coupon( $s['whatsapp_msg'], $tokens_wa, $coupon_code, "\n\n" );
                if ( strpos( $msg, $unsub_wa ) === false ) {
                    /* translators: %s: dynamic value. */
                    $msg .= "\n\n" . sprintf( __( 'Stop: %s', 'codela-commerce-toolkit' ), $unsub_wa );
                }
                $result = \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'whatsapp',
                    'to'             => $phone,
                    'message'        => $msg,
                    'source'         => 'cart-recovery',
                    'recipient_type' => 'customer',
                    'recipient_name' => trim( (string) $this->get_cart_meta( $id, '_codela_fname', true ) . ' ' . (string) $this->get_cart_meta( $id, '_codela_lname', true ) ),
                    'event_id'       => $event_id,
                    'purpose'        => 'cart_recovery',
                ] );
                if ( $this->notification_result_accepted( $result ) ) {
                    $sent_channels[] = 'whatsapp';
                }
            }
        }

        if ( ! empty( $s['sms_enabled'] ) && $phone && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            if ( ! $this->is_channel_consented( $id, 'sms', $s ) ) {
                $skipped_consent[] = 'sms';
            } else {
                $msg = $this->replace_tokens_with_coupon( $s['sms_msg'], $tokens_sms, $coupon_code, ' ' );
                if ( strpos( $msg, $unsub_sms ) === false ) {
                    /* translators: %s: dynamic value. */
                    $msg .= ' ' . sprintf( __( 'Stop: %s', 'codela-commerce-toolkit' ), $unsub_sms );
                }
                $result = \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'sms',
                    'to'             => $phone,
                    'message'        => $msg,
                    'source'         => 'cart-recovery',
                    'recipient_type' => 'customer',
                    'recipient_name' => trim( (string) $this->get_cart_meta( $id, '_codela_fname', true ) . ' ' . (string) $this->get_cart_meta( $id, '_codela_lname', true ) ),
                    'event_id'       => $event_id,
                    'purpose'        => 'cart_recovery',
                ] );
                if ( $this->notification_result_accepted( $result ) ) {
                    $sent_channels[] = 'sms';
                }
            }
        }

        if ( $skipped_consent && function_exists( 'codela_log' ) ) {
            codela_log( 'cart-recovery', 'consent_skipped', $id, [
                'title'    => __( 'Skipped channels due to missing/withdrawn consent.', 'codela-commerce-toolkit' ),
                'severity' => 'info',
                'category' => 'consent',
                'channels' => $skipped_consent,
            ] );
        }

        if ( empty( $sent_channels ) ) {
            if ( ! empty( $skipped_consent ) ) {
                $this->update_cart_meta( $id, '_codela_status', 'consent_missing' );
                wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ $id ] );
                if ( function_exists( 'codela_log' ) ) {
                    codela_log( 'cart-recovery', 'consent_blocked', $id, [
                        'title'    => __( 'Cart recovery was blocked because explicit marketing consent is missing.', 'codela-commerce-toolkit' ),
                        'severity' => 'info',
                        'category' => 'consent',
                        'channels' => $skipped_consent,
                    ] );
                }
            } elseif ( function_exists( 'codela_log' ) ) {
                codela_log( 'cart-recovery', 'delivery_failed', $id, [
                    'title'    => __( 'Cart recovery message was not delivered through any enabled channel.', 'codela-commerce-toolkit' ),
                    'severity' => 'warning',
                    'category' => 'delivery',
                    'status'   => 'failed',
                ] );
            }
            return false;
        }

        // Canvas dispatch: seed nodes for cart.abandoned are settings-managed,
        // so canvas logs them as "AtlandÃ„Â±" without attempting its own delivery.
        if ( function_exists( 'codela_webhooks_dispatch' ) ) {
            codela_webhooks_dispatch(
                'cart.abandoned',
                [
                    'customer' => [
                        'email' => $email,
                        'name'  => trim( $this->get_cart_meta( $id, '_codela_fname', true ) . ' ' . $this->get_cart_meta( $id, '_codela_lname', true ) ),
                        'phone' => $phone,
                    ],
                    'cart'     => [
                        'id'            => (int) $id,
                        'items'         => $this->get_cart_meta( $id, '_codela_items', true ),
                        'total'         => (string) $this->get_cart_meta( $id, '_codela_total', true ),
                        'recovery_link' => $link,
                        'recovery_url'  => $link,
                        'coupon_code'   => $coupon_code,
                    ],
                ]
            );
        }

        $count = (int) $this->get_cart_meta( $id, '_codela_send_count', true );
        $this->update_cart_meta( $id, '_codela_send_count', $count + 1 );
        $this->update_cart_meta( $id, '_codela_last_sent', current_time('mysql') );
        $this->update_cart_meta( $id, '_codela_last_sent_channels', $sent_channels );

        // Schedule the next reminder (cooldown_hours later) if more sends remain.
        $this->schedule_cart_due_event( $id );
        do_action( 'codela_shop_did', 'cart' );

        return true;
        } finally {
            $this->release_send_lock( $id );
        }
    }

    private function replace_tokens( $text, $tokens ) {
        return str_replace( array_keys($tokens), array_values($tokens), $this->normalize_message_newlines( (string) $text ) );
    }

    private function replace_tokens_with_coupon( $template, array $tokens, string $coupon_code, string $coupon_separator = "\n\n" ): string {
        $template    = $this->normalize_message_newlines( (string) $template );
        $coupon_code = trim( $coupon_code );

        if ( '' === $coupon_code ) {
            $tokens['{coupon_code}'] = '';
            return $this->replace_tokens( $this->remove_coupon_token_lines( $template ), $tokens );
        }

        $message = $this->replace_tokens( $template, $tokens );

        if ( false !== strpos( $template, '{coupon_code}' ) ) {
            return $message;
        }

        $coupon_line = sprintf(
            /* translators: %s: generated cart recovery coupon code. */
            __( 'Coupon code: %s', 'codela-commerce-toolkit' ),
            $coupon_code
        );

        return '' === trim( $message ) ? $coupon_line : rtrim( $message ) . $coupon_separator . $coupon_line;
    }

    private function remove_coupon_token_lines( string $template ): string {
        if ( false === strpos( $template, '{coupon_code}' ) ) {
            return $template;
        }

        $lines = preg_split( "/\n/", $template );
        if ( ! is_array( $lines ) || count( $lines ) <= 1 ) {
            return str_replace( '{coupon_code}', '', $template );
        }

        $filtered = [];
        foreach ( $lines as $line ) {
            if ( false !== strpos( $line, '{coupon_code}' ) ) {
                continue;
            }
            $filtered[] = $line;
        }

        $message = implode( "\n", $filtered );
        return preg_replace( "/\n{3,}/", "\n\n", $message ) ?: $message;
    }

    private function normalize_message_newlines( string $text ): string {
        return str_replace( [ '`r`n', '`n', '`r' ], "\n", $text );
    }

    private function notification_result_accepted( $result ): bool {
        if ( true === $result ) {
            return true;
        }

        if ( 'queued' === $result ) {
            return true;
        }

        if ( is_array( $result ) ) {
            return ! empty( $result['accepted'] ) || ! empty( $result['success'] ) || ! empty( $result['queued'] );
        }

        return false;
    }

    private function local_mysql_to_timestamp( string $value ): int {
        $value = trim( $value );
        if ( '' === $value ) {
            return 0;
        }

        try {
            return ( new \DateTimeImmutable( $value, wp_timezone() ) )->getTimestamp();
        } catch ( \Exception $e ) {
            $ts = strtotime( $value );
            return $ts ? (int) $ts : 0;
        }
    }

    private function is_recovery_token_expired( int $cart_id ): bool {
        $created = (string) $this->get_cart_meta( $cart_id, '_codela_hash_created_at', true );
        if ( '' === $created ) {
            $created = (string) get_post_field( 'post_date', $cart_id );
        }

        $created_ts = $this->local_mysql_to_timestamp( $created );
        if ( ! $created_ts ) {
            return true;
        }

        return ( time() - $created_ts ) > self::RECOVERY_TOKEN_TTL;
    }

    private function expire_cart_token( int $cart_id ): void {
        $this->update_cart_meta( $cart_id, '_codela_status', 'expired' );
        $this->update_cart_meta( $cart_id, '_codela_expired_at', current_time( 'mysql' ) );
        wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ $cart_id ] );
    }

    private function send_lock_key( int $cart_id ): string {
        return 'codela_cart_recovery_lock_' . $cart_id;
    }

    private function acquire_send_lock( int $cart_id ): bool {
        if ( $cart_id <= 0 ) {
            return false;
        }

        $key = $this->send_lock_key( $cart_id );
        $now = time();
        if ( add_option( $key, (string) $now, '', 'no' ) ) {
            return true;
        }

        $existing = (int) get_option( $key, 0 );
        if ( $existing > 0 && ( $now - $existing ) > self::SEND_LOCK_TTL ) {
            delete_option( $key );
            return add_option( $key, (string) $now, '', 'no' );
        }

        return false;
    }

    private function release_send_lock( int $cart_id ): void {
        delete_option( $this->send_lock_key( $cart_id ) );
    }

    private function get_coupon_segment_for_total( float $total, array $settings ): array {
        $segments = $this->sanitize_coupon_segments( $settings['coupon_segments'] ?? [] );
        foreach ( $segments as $segment ) {
            if ( empty( $segment['coupon_enabled'] ) || $segment['coupon_value'] <= 0 ) {
                continue;
            }

            $min = (float) $segment['min_amount'];
            $max = (float) $segment['max_amount'];
            if ( $total >= $min && ( $max <= 0 || $total < $max ) ) {
                return $segment;
            }
        }

        return [];
    }

    private function has_enabled_coupon_segment( array $settings ): bool {
        $segments = $this->sanitize_coupon_segments( $settings['coupon_segments'] ?? [] );
        foreach ( $segments as $segment ) {
            if ( ! empty( $segment['coupon_enabled'] ) && $segment['coupon_value'] > 0 ) {
                return true;
            }
        }

        return false;
    }

    private function get_valid_coupon_code( string $code ): string {
        $code = function_exists( 'wc_format_coupon_code' ) ? wc_format_coupon_code( $code ) : sanitize_text_field( $code );
        if ( '' === $code || ! function_exists( 'wc_get_coupon_id_by_code' ) || ! class_exists( '\WC_Coupon' ) ) {
            return '';
        }

        $coupon_id = wc_get_coupon_id_by_code( $code );
        if ( $coupon_id <= 0 ) {
            return '';
        }

        try {
            $coupon = new \WC_Coupon( $coupon_id );
        } catch ( \Throwable $e ) {
            return '';
        }

        $expires = $coupon->get_date_expires();
        if ( $expires && $expires->getTimestamp() <= time() ) {
            return '';
        }

        $usage_limit = (int) $coupon->get_usage_limit();
        if ( $usage_limit > 0 && (int) $coupon->get_usage_count() >= $usage_limit ) {
            return '';
        }

        return (string) $coupon->get_code();
    }

    private function get_or_create_cart_coupon_code( int $cart_id, array $settings ): string {
        if ( $cart_id <= 0 || ! class_exists( '\WC_Coupon' ) ) {
            return '';
        }

        $total   = max( 0, (float) $this->get_cart_meta( $cart_id, '_codela_total', true ) );
        $segment = $this->get_coupon_segment_for_total( $total, $settings );
        if ( empty( $segment ) ) {
            return '';
        }

        $existing = $this->get_valid_coupon_code( (string) $this->get_cart_meta( $cart_id, '_codela_cr_coupon', true ) );
        if ( '' !== $existing ) {
            return $existing;
        }

        $code = $this->create_cart_recovery_coupon( $cart_id, $segment );
        if ( '' !== $code ) {
            $this->update_cart_meta( $cart_id, '_codela_cr_coupon', $code );
        }

        return $code;
    }

    private function create_cart_recovery_coupon( int $cart_id, array $segment ): string {
        if ( ! class_exists( '\WC_Coupon' ) ) {
            return '';
        }

        $type   = in_array( $segment['coupon_type'] ?? '', [ 'percent', 'fixed_cart' ], true ) ? $segment['coupon_type'] : 'percent';
        $amount = max( 0, (float) ( $segment['coupon_value'] ?? 0 ) );
        if ( $amount <= 0 ) {
            return '';
        }

        $code = '';
        for ( $attempt = 0; $attempt < 8; $attempt++ ) {
            $candidate = 'CR-' . strtoupper( substr( md5( $cart_id . '|' . microtime( true ) . '|' . wp_rand() ), 0, 8 ) );
            if ( ! function_exists( 'wc_get_coupon_id_by_code' ) || wc_get_coupon_id_by_code( $candidate ) <= 0 ) {
                $code = $candidate;
                break;
            }
        }

        if ( '' === $code ) {
            return '';
        }

        try {
            $coupon = new \WC_Coupon();
            $coupon->set_code( $code );
            $coupon->set_discount_type( $type );
            $coupon->set_amount( $amount );
            $coupon->set_date_expires( time() + ( max( 1, (int) ( $segment['expiry_hours'] ?? 48 ) ) * HOUR_IN_SECONDS ) );
            $coupon->set_usage_limit( 1 );
            $coupon->set_individual_use( true );
            $coupon->set_description( sprintf(
                /* translators: %d: cart recovery record ID. */
                __( 'Generated by Codela Cart Recovery for cart #%d.', 'codela-commerce-toolkit' ),
                $cart_id
            ) );
            $coupon->save();
        } catch ( \Throwable $e ) {
            return '';
        }

        return $code;
    }

    private function maybe_delete_cart_recovery_coupon( int $cart_id ): void {
        $code = (string) $this->get_cart_meta( $cart_id, '_codela_cr_coupon', true );
        if ( '' === $code || ! function_exists( 'wc_get_coupon_id_by_code' ) || ! class_exists( '\WC_Coupon' ) ) {
            return;
        }

        $coupon_id = wc_get_coupon_id_by_code( $code );
        if ( $coupon_id <= 0 ) {
            $this->delete_cart_meta( $cart_id, '_codela_cr_coupon' );
            return;
        }

        try {
            $coupon = new \WC_Coupon( $coupon_id );
            if ( (int) $coupon->get_usage_count() <= 0 ) {
                wp_delete_post( $coupon_id, true );
            }
        } catch ( \Throwable $e ) {
            // Keep cleanup best-effort; cart deletion must not fail because of a coupon lookup.
        }

        $this->delete_cart_meta( $cart_id, '_codela_cr_coupon' );
    }

    private function delete_cart_record( int $cart_id ): void {
        if ( $cart_id <= 0 ) {
            return;
        }

        wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ $cart_id ] );
        $this->maybe_delete_cart_recovery_coupon( $cart_id );
        if ( $this->cart_row_exists( $cart_id ) ) {
            global $wpdb;
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit write to the plugin-owned table; cache is invalidated on success.
            if ( false !== $wpdb->delete( self::table_name(), [ 'id' => $cart_id ] ) ) {
                self::invalidate_cart_table_cache();
            }
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            return;
        }
        wp_delete_post( $cart_id, true );
    }

    private function apply_cart_status_change( int $cart_id, string $target_status ) {
        $target_status = sanitize_key( $target_status );
        if ( $cart_id <= 0 || ! in_array( $target_status, [ 'open', 'recovered' ], true ) ) {
            return new \WP_Error( 'invalid_cart_status', __( 'Cart recovery action requires a valid cart and target status.', 'codela-commerce-toolkit' ) );
        }

        if ( ! $this->cart_record_exists( $cart_id ) ) {
            return new \WP_Error( 'invalid_cart', __( 'Cart recovery record could not be found for this automation.', 'codela-commerce-toolkit' ) );
        }

        $this->update_cart_meta( $cart_id, '_codela_status', $target_status );

        if ( 'recovered' === $target_status ) {
            $this->update_cart_meta( $cart_id, '_codela_recovered_at', current_time('mysql') );
            wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ $cart_id ] );
        } else {
            $this->delete_cart_meta( $cart_id, '_codela_recovered_at' );
            $this->delete_cart_meta( $cart_id, '_codela_recovered_order_id' );
            $this->delete_cart_meta( $cart_id, '_codela_recovery_consumed_at' );
            $this->update_cart_meta( $cart_id, '_codela_hash', wp_generate_password( 32, false, false ) );
            $this->update_cart_meta( $cart_id, '_codela_hash_created_at', current_time( 'mysql' ) );
            $this->schedule_cart_due_event( $cart_id );
        }

        return [
            'cart_id' => $cart_id,
            'status'  => $target_status,
        ];
    }

    /* The store app's Sepette kalanlar page (includes/store-app-carts.php). Only carts whose owner agreed to be reminded are ever kept. */

    /** Open carts that have been left alone for a while, and the ones that became an order in the last month; the latest first. */
    public function app_waiting(): int {
        if ( ! $this->has_cart_table() ) {
            return 0;
        }
        global $wpdb;
        $table = self::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Same cutoff as app_list.
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = 'open' AND last_activity <= %s", wp_date( 'Y-m-d H:i:s', time() - 30 * MINUTE_IN_SECONDS ) ) );
    }

    public function app_list( int $page, int $per_page, bool $open_only = false ): array {
        if ( ! $this->has_cart_table() ) {
            return [ 'ids' => [], 'more' => false ];
        }
        global $wpdb;
        $table = self::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- This module's own table; its name is built from the prefix alone.
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE status = 'open' AND last_activity <= %s OR %d = 0 AND status = 'recovered' AND recovered_at >= %s ORDER BY COALESCE( last_activity, created_at ) DESC, id DESC LIMIT %d OFFSET %d", wp_date( 'Y-m-d H:i:s', time() - 30 * MINUTE_IN_SECONDS ), (int) $open_only, wp_date( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ), $per_page + 1, ( $page - 1 ) * $per_page ) );
        return [ 'ids' => array_map( 'intval', array_slice( $ids, 0, $per_page ) ), 'more' => count( $ids ) > $per_page ];
    }

    /** Null when there is no such cart or it is of no use any more. */
    public function app_cart( int $id ): ?array {
        $get    = fn( string $key ) => $this->get_cart_meta( $id, '_codela_' . $key, true );
        $status = $this->cart_row_exists( $id ) ? (string) $get( 'status' ) : '';
        if ( ! in_array( $status, [ 'open', 'recovered' ], true ) ) {
            return null;
        }
        $settings = $this->get_settings();
        $channels = array_filter( [ 'email', 'sms', 'whatsapp' ], fn( $channel ) => ! empty( $settings[ $channel . '_enabled' ] ) && $this->is_channel_consented( $id, $channel, $settings ) );
        return [
            'id'     => $id,
            'name'   => trim( $get( 'fname' ) . ' ' . $get( 'lname' ) ),
            'email'  => $this->get_effective_cart_email( $id ),
            'items'  => array_values( array_filter( (array) $get( 'items' ), 'is_array' ) ),
            'total'  => (float) $get( 'total' ),
            'at'     => $this->local_mysql_to_timestamp( (string) $get( 'last_activity' ) ),
            'sent'   => (int) $get( 'send_count' ),
            'sentAt' => $this->local_mysql_to_timestamp( (string) $get( 'last_sent' ) ),
            'coupon' => (string) $get( 'cr_coupon' ),
            'order'  => 'recovered' === $status ? (int) $get( 'recovered_order_id' ) : 0,
            'won'    => 'recovered' === $status,
            'ask'    => 'open' === $status && ! empty( $settings['enabled'] ) && $channels,
        ];
    }

    /** @return array|\WP_Error */
    public function app_remind( int $id ) {
        return $this->send_cart_recovery_now( $id );
    }

    public function app_remove( int $id ): void {
        $this->delete_cart_record( $id );
    }

    private function send_cart_recovery_now( int $cart_id ) {
        if ( $cart_id <= 0 ) {
            return new \WP_Error( 'missing_cart_payload', __( 'Cart recovery send action requires a valid cart payload.', 'codela-commerce-toolkit' ) );
        }

        if ( ! $this->cart_record_exists( $cart_id ) ) {
            return new \WP_Error( 'invalid_cart', __( 'The linked abandoned cart record could not be found.', 'codela-commerce-toolkit' ) );
        }

        $status = sanitize_key( (string) $this->get_cart_meta( $cart_id, '_codela_status', true ) );
        if ( '' !== $status && 'open' !== $status ) {
            return new \WP_Error( 'cart_not_open', __( 'Recovery messages can only be sent for open abandoned carts.', 'codela-commerce-toolkit' ) );
        }

        $settings = $this->get_settings();
        if ( empty( $settings['enabled'] ) ) {
            return new \WP_Error( 'cart_recovery_disabled', __( 'Cart recovery module is currently disabled.', 'codela-commerce-toolkit' ) );
        }

        $email = $this->get_effective_cart_email( $cart_id );
        if ( '' === $email ) {
            return new \WP_Error( 'missing_cart_email', __( 'The linked abandoned cart does not have a customer email address.', 'codela-commerce-toolkit' ) );
        }

        $channels_enabled = ! empty( $settings['email_enabled'] ) || ! empty( $settings['whatsapp_enabled'] ) || ! empty( $settings['sms_enabled'] );
        if ( ! $channels_enabled ) {
            return new \WP_Error( 'cart_recovery_no_channels', __( 'No cart recovery delivery channel is enabled for this action.', 'codela-commerce-toolkit' ) );
        }

        $before_count = (int) $this->get_cart_meta( $cart_id, '_codela_send_count', true );
        $this->send_recovery_messages( $cart_id );
        $after_count = (int) $this->get_cart_meta( $cart_id, '_codela_send_count', true );

        if ( $after_count <= $before_count ) {
            return new \WP_Error( 'cart_recovery_not_sent', __( 'Cart recovery messages could not be sent for the linked cart.', 'codela-commerce-toolkit' ) );
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'cart-recovery', 'canvas_send_now', $cart_id, [
                'title'    => sprintf(
                    /* translators: %d: cart ID. */
                    __( 'Cart recovery message sent immediately for cart #%d.', 'codela-commerce-toolkit' ),
                    $cart_id
                ),
                'severity' => 'success',
                'category' => 'automation',
                'status'   => 'sent',
            ] );
        }

        return [
            'cart_id'    => $cart_id,
            'send_count' => $after_count,
        ];
    }


    public function handle_canvas_cart_recovery_enabled_state_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Cart recovery state action requires a target state.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->apply_canvas_cart_recovery_enabled_state( $target_state );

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
                /* translators: %s: cart recovery target state. */
                __( 'Cart recovery module state changed to %s.', 'codela-commerce-toolkit' ),
                $target_state
            ),
            $payload
        );
    }

    public function handle_canvas_cart_status_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $cart_payload  = is_array( $event_payload['cart'] ?? null ) ? $event_payload['cart'] : [];
        $cart_id       = absint( $cart_payload['id'] ?? 0 );
        $target_status = sanitize_key( (string) ( $node['target_status'] ?? '' ) );

        if ( $cart_id <= 0 || '' === $target_status ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Cart status action requires both a cart payload and target status.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->apply_cart_status_change( $cart_id, $target_status );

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
                /* translators: %s: cart status */
                __( 'Cart status updated: %s', 'codela-commerce-toolkit' ),
                ucfirst( $target_status )
            ),
            200
        );
    }

    public function handle_canvas_cart_recovery_send_now_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $cart_payload  = is_array( $event_payload['cart'] ?? null ) ? $event_payload['cart'] : [];
        $cart_id       = absint( $cart_payload['id'] ?? 0 );

        if ( $cart_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Cart recovery send action requires a linked cart payload.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->send_cart_recovery_now( $cart_id );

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
                /* translators: %d: cart ID. */
                __( 'Cart recovery message sent immediately for cart #%d.', 'codela-commerce-toolkit' ),
                $cart_id
            ),
            200
        );
    }

    // ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ RECOVERY EKRANI ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬ÃƒÂ¢Ã¢â‚¬ÂÃ¢â€šÂ¬

    public function handle_recover_cart() {
        if ( '' === sanitize_text_field( wp_unslash( $_GET['codela_recover_cart'] ?? '' ) ) || '' === sanitize_text_field( wp_unslash( $_GET['hash'] ?? '' ) ) ) return;

        $id   = absint( wp_unslash( $_GET['codela_recover_cart'] ) );
        $hash = sanitize_text_field( wp_unslash( $_GET['hash'] ) );

        if ( ! $this->cart_record_exists( $id ) ) {
            wp_die( esc_html__( 'Invalid recovery link.', 'codela-commerce-toolkit' ) );
        }

        $saved_hash = $this->get_cart_meta( $id, '_codela_hash', true );
        if ( ! $saved_hash || ! hash_equals( $saved_hash, $hash ) ) wp_die( esc_html__( 'Invalid recovery link.', 'codela-commerce-toolkit' ) );

        if ( $this->is_recovery_token_expired( $id ) ) {
            $this->expire_cart_token( $id );
            wp_die( esc_html__( 'This recovery link has expired.', 'codela-commerce-toolkit' ) );
        }

        if ( '' !== (string) $this->get_cart_meta( $id, '_codela_recovery_consumed_at', true ) ) {
            wp_die( esc_html__( 'This recovery link has already been used.', 'codela-commerce-toolkit' ) );
        }

        $status = sanitize_key( (string) $this->get_cart_meta( $id, '_codela_status', true ) );
        if ( $status === 'recovered' ) {
            wp_safe_redirect( function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/') );
            exit;
        }
        if ( 'open' !== $status ) {
            wp_die( esc_html__( 'This recovery link is no longer available.', 'codela-commerce-toolkit' ) );
        }

        if ( ! $this->is_recovery_confirmation_post() ) {
            $this->render_recovery_confirmation_page( $id, $hash );
        }

        $confirmation_error = $this->get_recovery_confirmation_error( $id );
        if ( '' !== $confirmation_error ) {
            $this->render_recovery_confirmation_page( $id, $hash, $confirmation_error );
        }

        if ( function_exists( 'WC' ) && WC()->cart ) {
            $restore_mode = sanitize_key( wp_unslash( $_POST['cart_mode'] ?? 'merge' ) );
            $replace_cart = 'replace' === $restore_mode;
            $had_existing_cart = ! WC()->cart->is_empty();
            if ( $replace_cart && $had_existing_cart ) {
                WC()->cart->empty_cart();
                $had_existing_cart = false;
            }

            $added_count       = 0;
            $skipped_count     = 0;
            $items = $this->get_cart_meta( $id, '_codela_items', true );
            if ( is_array( $items ) ) {
                foreach ( $items as $it ) {
                    $product_id   = absint( $it['product_id'] ?? 0 );
                    $variation_id = absint( $it['variation_id'] ?? 0 );
                    $quantity     = max( 1, min( 99, absint( $it['quantity'] ?? 1 ) ) );
                    $product      = $variation_id > 0 ? wc_get_product( $variation_id ) : wc_get_product( $product_id );

                    if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
                        $skipped_count++;
                        continue;
                    }

                    if ( $product->managing_stock() && ! $product->backorders_allowed() ) {
                        $stock_quantity = $product->get_stock_quantity();
                        if ( null !== $stock_quantity ) {
                            $quantity = min( $quantity, max( 0, (int) $stock_quantity ) );
                        }
                    }

                    if ( $quantity < 1 ) {
                        $skipped_count++;
                        continue;
                    }

                    $variation_data = [];
                    if ( $variation_id > 0 && $product instanceof \WC_Product_Variation ) {
                        $variation_data = $product->get_variation_attributes();
                    }

                    $added_key = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation_data );
                    if ( $added_key ) {
                        $added_count++;
                    } else {
                        $skipped_count++;
                    }
                }
            }

            WC()->cart->calculate_totals();

            if ( $had_existing_cart && $added_count > 0 && function_exists( 'wc_add_notice' ) ) {
                wc_add_notice( __( 'Your recovered cart was merged with your current cart.', 'codela-commerce-toolkit' ), 'notice' );
            }

            if ( $skipped_count > 0 && function_exists( 'wc_add_notice' ) ) {
                wc_add_notice( __( 'Some recovered items could not be added because they are no longer available.', 'codela-commerce-toolkit' ), 'notice' );
            }

            if ( 0 === $added_count && function_exists( 'wc_add_notice' ) ) {
                wc_add_notice( __( 'None of the recovered items are currently available.', 'codela-commerce-toolkit' ), 'error' );
            }

            if ( ! $had_existing_cart && $added_count > 0 && function_exists( 'wc_add_notice' ) ) {
                $captured_total = (float) $this->get_cart_meta( $id, '_codela_total', true );
                $current_total  = (float) WC()->cart->get_total( 'edit' );
                if ( $captured_total > 0 && abs( $captured_total - $current_total ) > 0.01 ) {
                    wc_add_notice( __( 'Cart prices may have changed since this recovery link was created.', 'codela-commerce-toolkit' ), 'notice' );
                }
            }

            if ( $added_count > 0 && WC()->session ) {
                WC()->session->set( 'codela_recovered_cart_id', $id );
            }
        }

        $this->update_cart_meta( $id, '_codela_clicked_at', current_time('mysql') );
        $this->update_cart_meta( $id, '_codela_recovery_consumed_at', current_time('mysql') );
        wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ $id ] );
        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'cart-recovery', 'recovery_link_clicked', $id, [
                'title'    => sprintf(
                    /* translators: %d: cart ID. */
                    __( 'Recovery link clicked for cart #%d.', 'codela-commerce-toolkit' ),
                    $id
                ),
                'severity' => 'info',
                'category' => 'customer',
                'status'   => 'clicked',
            ] );
        }

        $redirect_url = function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : home_url('/');
        if ( function_exists( 'WC' ) && WC()->cart && WC()->cart->is_empty() ) {
            $redirect_url = function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/');
        }

        wp_safe_redirect( $redirect_url );
        exit;
    }

    private function is_recovery_confirmation_post(): bool {
        return 'POST' === strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) && ! empty( $_POST['codela_recover_confirm'] );
    }

    private function get_recovery_confirmation_error( int $cart_id ): string {
        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_recover_cart_' . $cart_id ) ) {
            return __( 'Security error', 'codela-commerce-toolkit' );
        }

        $submitted_email = sanitize_email( wp_unslash( $_POST['recovery_email'] ?? '' ) );
        $stored_email    = sanitize_email( (string) $this->get_cart_meta( $cart_id, '_codela_email', true ) );
        if ( '' === $submitted_email || '' === $stored_email || ! hash_equals( strtolower( $stored_email ), strtolower( $submitted_email ) ) ) {
            return __( 'The email address does not match this recovery link.', 'codela-commerce-toolkit' );
        }

        return '';
    }

    private function render_recovery_confirmation_page( int $cart_id, string $hash, string $error = '' ): void {
        status_header( 200 );
        nocache_headers();

        $action_url       = add_query_arg( [ 'codela_recover_cart' => $cart_id, 'hash' => $hash ], home_url( '/' ) );
        $has_current_cart = function_exists( 'WC' ) && WC()->cart && ! WC()->cart->is_empty();
        $title            = __( 'Restore your cart', 'codela-commerce-toolkit' );
        ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo esc_html( $title ); ?> - <?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
    <?php codela_enqueue_inline_style( 'codela-inline-style-c71165f746', codela_capture_output( static function() { ?>body{margin:0;background:#f6f7f9;color:#1d2327;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}
        .cdl-recovery-wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
        .cdl-recovery-box{width:100%;max-width:480px;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:28px;box-shadow:0 18px 45px rgba(0,0,0,.08)}
        .cdl-recovery-box h1{margin:0 0 10px;font-size:24px;line-height:1.25}
        .cdl-recovery-box p{margin:0 0 18px;color:#50575e;line-height:1.5}
        .cdl-recovery-field{display:block;margin:0 0 16px;font-weight:600}
        .cdl-recovery-field span{display:block;margin-bottom:6px}
        .cdl-recovery-field input{width:100%;box-sizing:border-box;border:1px solid #8c8f94;border-radius:6px;padding:11px 12px;font-size:16px}
        .cdl-recovery-options{border:0;margin:0 0 18px;padding:0}
        .cdl-recovery-options legend{font-weight:600;margin-bottom:8px}
        .cdl-recovery-options label{display:block;margin:8px 0;color:#1d2327}
        .cdl-recovery-error{margin:0 0 16px;padding:10px 12px;border-left:4px solid #d63638;background:#fcf0f1;color:#8a2424}
        .cdl-recovery-button{width:100%;border:0;border-radius:6px;background:#1d2327;color:#fff;padding:12px 14px;font-size:16px;font-weight:700;cursor:pointer}<?php } )  ); ?>
</head>
<body>
    <main class="cdl-recovery-wrap">
        <section class="cdl-recovery-box" aria-labelledby="cdl-recovery-title">
            <h1 id="cdl-recovery-title"><?php echo esc_html( $title ); ?></h1>
            <p><?php echo esc_html__( 'To protect your cart, enter the email address used at checkout.', 'codela-commerce-toolkit' ); ?></p>
            <?php if ( '' !== $error ) : ?>
                <div class="cdl-recovery-error"><?php echo esc_html( $error ); ?></div>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url( $action_url ); ?>">
                <?php wp_nonce_field( 'codela_recover_cart_' . $cart_id, '_wpnonce' ); ?>
                <input type="hidden" name="codela_recover_confirm" value="1">
                <label class="cdl-recovery-field">
                    <span><?php echo esc_html__( 'Email address', 'codela-commerce-toolkit' ); ?></span>
                    <input type="email" name="recovery_email" autocomplete="email" required>
                </label>
                <?php if ( $has_current_cart ) : ?>
                    <fieldset class="cdl-recovery-options">
                        <legend><?php echo esc_html__( 'Choose how to restore your cart:', 'codela-commerce-toolkit' ); ?></legend>
                        <label><input type="radio" name="cart_mode" value="merge" checked> <?php echo esc_html__( 'Merge with my current cart', 'codela-commerce-toolkit' ); ?></label>
                        <label><input type="radio" name="cart_mode" value="replace"> <?php echo esc_html__( 'Replace my current cart', 'codela-commerce-toolkit' ); ?></label>
                    </fieldset>
                <?php else : ?>
                    <input type="hidden" name="cart_mode" value="merge">
                <?php endif; ?>
                <button class="cdl-recovery-button" type="submit"><?php echo esc_html__( 'Restore cart', 'codela-commerce-toolkit' ); ?></button>
            </form>
        </section>
    </main>
</body>
</html>
        <?php
        exit;
    }

    public function mark_recovered_on_order( $order_id, $posted_data, $order ) {
        $this->mark_open_carts_recovered_for_order( (int) $order_id, $order );
    }

    public function mark_recovered_on_new_order( $order_id, $order = null ) {
        $this->mark_open_carts_recovered_for_order( (int) $order_id, $order );
    }

    public function mark_recovered_on_store_api_order( $order ) {
        $order_id = $order instanceof \WC_Order ? $order->get_id() : 0;
        $this->mark_open_carts_recovered_for_order( (int) $order_id, $order );
    }

    private function mark_open_carts_recovered_for_order( int $order_id, $order = null ): void {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) return;
        if ( $order_id <= 0 && ! $order instanceof \WC_Order ) return;

        if ( ! $order instanceof \WC_Order && $order_id > 0 && function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( $order_id );
        }

        $email = is_a( $order, 'WC_Order' ) ? sanitize_email( $order->get_billing_email() ) : '';
        $ids = $email ? $this->find_open_carts_by_email( $email ) : [];

        if ( function_exists( 'WC' ) && WC()->session ) {
            $session_cart_id = absint( WC()->session->get( 'codela_recovered_cart_id' ) );
            if ( $session_cart_id > 0 ) {
                $ids[] = $session_cart_id;
            }
        }

        $ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
        if ( empty( $ids ) ) return;

        foreach ( $ids as $id ) {
            if ( ! $this->cart_record_exists( $id ) ) {
                continue;
            }

            if ( (int) $this->get_cart_meta( $id, '_codela_recovered_order_id', true ) === $order_id ) {
                continue;
            }

            $this->update_cart_meta( $id, '_codela_status', 'recovered' );
            $this->update_cart_meta( $id, '_codela_recovered_at', current_time('mysql') );
            $this->update_cart_meta( $id, '_codela_recovered_order_id', $order_id );
            wp_clear_scheduled_hook( self::CART_DUE_HOOK, [ (int) $id ] );
            $this->dispatch_cart_recovered_event( (int) $id, $order_id );
        }

        if ( function_exists( 'WC' ) && WC()->session ) {
            WC()->session->__unset( 'codela_cart_recovery_cart_id' );
            WC()->session->__unset( 'codela_recovered_cart_id' );
        }
    }

    private function dispatch_cart_recovered_event( int $cart_id, int $order_id = 0 ): void {
        if ( $cart_id <= 0 || ! function_exists( 'codela_webhooks_dispatch' ) ) {
            return;
        }

        $hash = (string) $this->get_cart_meta( $cart_id, '_codela_hash', true );
        $link = $hash !== ''
            ? add_query_arg( [ 'codela_recover_cart' => $cart_id, 'hash' => $hash ], home_url( '/' ) )
            : '';

        $payload = [
            'customer' => [
                'email' => sanitize_email( (string) $this->get_cart_meta( $cart_id, '_codela_email', true ) ),
                'name'  => trim( (string) $this->get_cart_meta( $cart_id, '_codela_fname', true ) . ' ' . (string) $this->get_cart_meta( $cart_id, '_codela_lname', true ) ),
                'phone' => sanitize_text_field( (string) $this->get_cart_meta( $cart_id, '_codela_phone', true ) ),
            ],
            'cart'     => [
                'id'            => $cart_id,
                'items'         => $this->get_cart_meta( $cart_id, '_codela_items', true ),
                'total'         => (string) $this->get_cart_meta( $cart_id, '_codela_total', true ),
                'recovery_link' => $link,
                'recovery_url'  => $link,
            ],
        ];

        if ( $order_id > 0 && function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( $order_id );
            if ( $order instanceof \WC_Order ) {
                $payload['order'] = [
                    'id'     => $order->get_id(),
                    'number' => $order->get_order_number(),
                    'status' => $order->get_status(),
                ];
            }
        }

        codela_webhooks_dispatch( 'cart.recovered', $payload );
    }

    /** Sample message content through the real parser; never creates a cart or coupon. */
    public function preview_messages(): array {
        $s = $this->get_settings();
        $coupon = $this->get_coupon_segment_for_total( 999.0, $s );
        $code = ! empty( $coupon ) ? 'DEMO-COUPON' : '';
        $tokens = [ '{first_name}' => __( 'Jane', 'codela-commerce-toolkit' ),
            '{last_name}' => __( 'Doe', 'codela-commerce-toolkit' ),
            '{recovery_link}' => 'https://example.com/recover', '{shop_name}' => get_bloginfo( 'name' ),
            '{unsubscribe_url}' => 'https://example.com/unsubscribe', '{coupon_code}' => $code ];
        $messages = [];
        foreach ( [ 'email', 'whatsapp', 'sms' ] as $channel ) {
            $key = 'email' === $channel ? 'email_body' : $channel . '_msg';
            $messages[] = [ 'channel' => $channel, 'enabled' => ! empty( $s[ $channel . '_enabled' ] ),
                'subject' => 'email' === $channel ? $this->replace_tokens( $s['email_subject'], $tokens ) : '',
                'message' => $this->replace_tokens_with_coupon( (string) ( $s[ $key ] ?? '' ), $tokens, $code, 'sms' === $channel ? ' ' : "\n\n" ) ];
        }
        return $messages;
    }

}
