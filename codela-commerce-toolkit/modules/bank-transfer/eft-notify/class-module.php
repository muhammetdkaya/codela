<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- EFT notifications are stored in a module-owned custom table with sanitized table names.
namespace Codela\Modules\EftNotify;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'eft-notify';
    private const DB_VERSION = '2';

    public function init() {
        add_action( 'init', [ $this, 'maybe_install_table' ], 5 );
        add_action( 'admin_post_codela_eft_notify_submit', [ $this, 'handle_submit' ] );
        add_action( 'admin_post_nopriv_codela_eft_notify_submit', [ $this, 'handle_submit' ] );
        add_action( 'admin_post_codela_eft_receipt', [ $this, 'handle_receipt_download' ] );
        add_action( 'admin_post_codela_eft_delete_entry', [ $this, 'handle_delete_entry' ] );
        add_action( 'wp_ajax_codela_eft_mark_reviewed',    [ $this, 'ajax_mark_reviewed' ] );
        add_action( 'codela_canvas_action_eft_request_status', [ $this, 'handle_canvas_eft_request_status_action' ], 10, 5 );
        add_action( 'admin_init', [ $this, 'maybe_migrate_legacy_receipts' ], 20 );

        if ( class_exists( 'WooCommerce' ) ) {
            add_filter( 'woocommerce_my_account_my_orders_actions', [ $this, 'add_eft_button_to_orders_list' ], 20, 2 );
            add_action( 'wp_loaded', [ $this, 'register_frontend_hooks' ], 20 );
            add_action( 'add_meta_boxes', [ $this, 'add_order_meta_box' ] );
        }
    }

    public static function table_name(): string {
        global $wpdb;
        return preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix ) . 'codela_eft_notifications';
    }

    public static function create_table(): void {
        global $wpdb;

        $table           = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            name varchar(191) DEFAULT '',
            email varchar(191) DEFAULT '',
            amount varchar(80) DEFAULT '',
            bank varchar(120) DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'open',
            receipt_id bigint(20) unsigned DEFAULT NULL,
            status_actor varchar(30) DEFAULT '',
            status_updated_at datetime DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY order_status (order_id, status),
            KEY order_created (order_id, created_at),
            KEY status_created (status, created_at),
            KEY email_status (email, status)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
        update_option( 'codela_eft_notify_db_version', self::DB_VERSION, false );
    }

    public function maybe_install_table(): void {
        if ( get_option( 'codela_eft_notify_db_version' ) !== self::DB_VERSION || ! $this->has_eft_table() ) {
            self::create_table();
            $this->has_eft_table( true );
        }

        // No destructive migration runs here; new records are indexed as they are created.
    }

    /** Store app: which orders were reported as paid since then, newest first. */
    public static function app_recent( int $since, int $limit ): array {
        if ( ! ( new self( null ) )->has_eft_table() ) {
            return [];
        }
        global $wpdb;
        $table = self::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- This module's own table; its name is built from the prefix alone.
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT order_id, created_at FROM {$table} WHERE created_at >= %s ORDER BY created_at DESC LIMIT %d", wp_date( 'Y-m-d H:i:s', $since ), $limit ) );
        return array_map( static fn( $row ) => [ 'order' => (int) $row->order_id, 'at' => ( new \DateTimeImmutable( $row->created_at, wp_timezone() ) )->getTimestamp() ], (array) $rows );
    }

    /** Store app: what the buyer wrote about the transfer for this order, the latest one. */
    public static function app_of( int $order_id ): ?array {
        $rows = ( new self( null ) )->get_eft_notification_rows_for_order( $order_id );
        if ( ! $rows ) {
            return null;
        }
        $row = $rows[0];
        return [
            'at'      => ( new \DateTimeImmutable( (string) $row['created_at'], wp_timezone() ) )->getTimestamp(),
            'bank'    => (string) $row['bank'],
            'amount'  => (string) $row['amount'],
            'receipt' => ! empty( $row['receipt_id'] ) && current_user_can( 'manage_woocommerce' ) ? add_query_arg( [ 'action' => 'codela_eft_receipt', 'request_id' => (int) $row['id'], '_wpnonce' => wp_create_nonce( 'codela_eft_receipt' ) ], admin_url( 'admin-post.php' ) ) : '',
        ];
    }

    private function has_eft_table( bool $refresh = false ): bool {
        static $has_table = null;
        if ( null !== $has_table && ! $refresh ) {
            return $has_table;
        }

        global $wpdb;
        $table = self::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight existence check for this module's private table.
        $has_table = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );

        return $has_table;
    }

    private function sanitize_eft_table_data( array $data ) : array {
        return [
            'order_id'          => absint( $data['order_id'] ?? 0 ),
            'name'              => substr( sanitize_text_field( (string) ( $data['name'] ?? '' ) ), 0, 191 ),
            'email'             => substr( sanitize_email( (string) ( $data['email'] ?? '' ) ), 0, 191 ),
            'amount'            => substr( sanitize_text_field( (string) ( $data['amount'] ?? '' ) ), 0, 80 ),
            'bank'              => substr( sanitize_text_field( (string) ( $data['bank'] ?? '' ) ), 0, 120 ),
            'status'            => $this->normalize_eft_request_status( (string) ( $data['status'] ?? 'open' ) ),
            'receipt_id'        => ! empty( $data['receipt_id'] ) ? absint( $data['receipt_id'] ) : null,
            'status_actor'      => substr( sanitize_key( (string) ( $data['status_actor'] ?? '' ) ), 0, 30 ),
            'status_updated_at' => ! empty( $data['status_updated_at'] ) ? sanitize_text_field( (string) $data['status_updated_at'] ) : null,
            'updated_at'        => current_time( 'mysql' ),
        ];
    }

    private function insert_eft_notification_row( array $data ) : int {
        if ( ! $this->has_eft_table() ) {
            self::create_table();
        }

        if ( ! $this->has_eft_table( true ) ) {
            return 0;
        }

        global $wpdb;

        $row               = $this->sanitize_eft_table_data( $data );
        $row['created_at'] = current_time( 'mysql' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Inserts into this module's private table with sanitized values.
        $inserted = $wpdb->insert( self::table_name(), $row );

        return $inserted ? (int) $wpdb->insert_id : 0;
    }

    private function update_eft_notification_row( int $request_id, array $data ) : bool {
        if ( $request_id <= 0 || ! $this->has_eft_table() ) {
            return false;
        }

        global $wpdb;

        $row = $this->sanitize_eft_table_data( $data );
        unset( $row['order_id'], $row['created_at'] );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Updates this module's private table by primary key with sanitized values.
        return false !== $wpdb->update( self::table_name(), $row, [ 'id' => $request_id ] );
    }

    private function delete_eft_notification_row( int $request_id ) : bool {
        if ( $request_id <= 0 || ! $this->has_eft_table() ) {
            return false;
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Deletes one row from this module's private table by sanitized primary key.
        return false !== $wpdb->delete( self::table_name(), [ 'id' => $request_id ], [ '%d' ] );
    }

    private function get_eft_notification_row( int $request_id ) : ?array {
        if ( $request_id <= 0 || ! $this->has_eft_table() ) {
            return null;
        }

        global $wpdb;
        $table = self::table_name();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reads one row from this module's private table by prepared primary key.
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE id = %d LIMIT 1",
                $request_id
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ( ! is_array( $row ) ) {
            return null;
        }

        $row['id']         = absint( $row['id'] ?? 0 );
        $row['order_id']   = absint( $row['order_id'] ?? 0 );
        $row['receipt_id'] = absint( $row['receipt_id'] ?? 0 );
        $row['status']     = $this->normalize_eft_request_status( (string) ( $row['status'] ?? '' ) );

        return $row;
    }

    private function get_eft_notification_rows_for_order( int $order_id ) : array {
        if ( $order_id <= 0 || ! $this->has_eft_table() ) {
            return [];
        }

        global $wpdb;
        $table = self::table_name();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Reads from this module's private index table using a prepared order ID.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE order_id = %d ORDER BY created_at DESC, id DESC",
                $order_id
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        return array_values(
            array_filter(
                array_map(
                    function ( $row ) {
                        return is_array( $row ) && ! empty( $row['id'] ) ? $this->get_eft_notification_row( absint( $row['id'] ) ) : null;
                    },
                    (array) $rows
                )
            )
        );
    }

    protected function defaults(): array {
        return [
            'enabled'               => 1,
            'allow_upload'          => 1,
            'max_upload_mb'         => 5,
            'auto_order_note'       => 1,
            'auto_status'           => '',
            'allow_resubmit'        => 0,
            'notify_admin_email'    => 1,
            'notify_admin_whatsapp' => 0,
            'notify_admin_sms'      => 0,
            'admin_email_subject'   => __( '[{site_name}] New EFT Notification - Order #{order_id}', 'codela-commerce-toolkit' ),
            'admin_email_body'      => __( "New EFT/Bank transfer notification received for order #{order_id}.\n\nName: {customer_name}\nEmail: {customer_email}\nBank: {bank_name}\nAmount: {amount}\n\nView order:\n{order_admin_url}", 'codela-commerce-toolkit' ),
            'admin_whatsapp_msg'    => __( "New EFT/Bank Transfer!\nOrder: #{order_id}\nCustomer: {customer_name}\nAmount: {amount}\nBank: {bank_name}", 'codela-commerce-toolkit' ),
            'admin_sms_msg'         => __( 'New EFT/Bank Transfer! Order: #{order_id}, Customer: {customer_name}, Amount: {amount}, Bank: {bank_name}', 'codela-commerce-toolkit' ),
        ];
    }

    private function get_form_title(): string {
        return __( 'Bank Transfer / EFT Payment Notification', 'codela-commerce-toolkit' );
    }

    private function get_success_message(): string {
        return __( 'Your payment notification has been received.', 'codela-commerce-toolkit' );
    }

    private function get_admin_email_recipient(): string {
        $email_settings = function_exists( 'codela_b64_unserialize' )
            ? codela_b64_unserialize( get_option( 'codela_email_settings', null ) )
            : [];
        $email = is_array( $email_settings ) ? sanitize_email( (string) ( $email_settings['admin_email'] ?? '' ) ) : '';

        if ( '' === $email ) {
            $email = sanitize_email( (string) get_option( 'admin_email', '' ) );
        }

        return $email;
    }

    private function replace_template_tokens( string $text, array $tokens ) : string {
        return str_replace( array_keys( $tokens ), array_values( $tokens ), $text );
    }

    private function is_safe_auto_status( string $status ) : bool {
        $status = sanitize_key( $status );
        if ( '' === $status ) {
            return true;
        }

        $blocked = [ 'completed', 'refunded', 'cancelled', 'failed', 'trash' ];
        if ( in_array( $status, $blocked, true ) ) {
            return false;
        }

        return true;
    }

    private function get_submit_back_url( ?\WC_Order $order = null ) : string {
        $back = wp_get_referer();
        if ( is_string( $back ) && '' !== $back ) {
            return $back;
        }

        return $order instanceof \WC_Order ? $order->get_view_order_url() : home_url( '/' );
    }

    private function find_existing_eft_notification_for_order( \WC_Order $order ) : int {
        $order_id = $order->get_id();
        if ( $this->has_eft_table() ) {
            global $wpdb;
            $table = self::table_name();
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Duplicate lookup uses this module's private index table with a prepared order ID.
            $table_id = absint(
                $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM {$table} WHERE order_id = %d ORDER BY created_at DESC, id DESC LIMIT 1",
                    $order_id
                )
            )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
            if ( $table_id ) {
                return $table_id;
            }
        }

        $stored_id = absint( $order->get_meta( '_codela_eft_notification_id', true ) );
        if ( $stored_id && $this->get_eft_notification_row( $stored_id ) ) {
            return $stored_id;
        }

        return 0;
    }

    /**
     * Determine whether an order already has a valid payment notification.
     *
     * This public read-only predicate lets customer-facing integrations reuse
     * the module's table/meta consistency checks instead of guessing from a
     * potentially stale order meta value.
     *
     * @param \WC_Order $order Order to inspect.
     * @return bool
     */
    public function has_existing_notification_for_order( \WC_Order $order ) : bool {
        return $this->find_existing_eft_notification_for_order( $order ) > 0;
    }

    private function get_client_fingerprint() : string {
        $ip = '';
        if ( class_exists( '\WC_Geolocation' ) ) {
            $ip = (string) \WC_Geolocation::get_ip_address();
        }
        if ( '' === $ip ) {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
        }

        $ua = substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ), 0, 160 );

        return hash( 'sha256', $ip . '|' . $ua . '|' . wp_salt( 'nonce' ) );
    }

    private function check_submit_rate_limit( int $order_id ) {
        $fingerprint = hash( 'sha256', $this->get_client_fingerprint() . '|' . $order_id );
        $short_key   = 'codela_eft_submit_short_' . $fingerprint;
        if ( get_transient( $short_key ) ) {
            return new \WP_Error(
                'eft_rate_limited',
                __( 'Please wait before sending another payment notification.', 'codela-commerce-toolkit' )
            );
        }

        $burst_key = 'codela_eft_submit_burst_' . $fingerprint;
        $count     = (int) get_transient( $burst_key );
        if ( $count >= 5 ) {
            return new \WP_Error(
                'eft_rate_limited',
                __( 'Too many payment notification attempts. Please try again later.', 'codela-commerce-toolkit' )
            );
        }

        set_transient( $short_key, 1, MINUTE_IN_SECONDS );
        set_transient( $burst_key, $count + 1, 10 * MINUTE_IN_SECONDS );

        return true;
    }

    private function receipt_mimes() : array {
        return [
            'jpg|jpeg' => 'image/jpeg',
            'png'      => 'image/png',
            'webp'     => 'image/webp',
            'pdf'      => 'application/pdf',
        ];
    }

    private function normalize_eft_request_status( string $status ) : string {
        $status = sanitize_key( $status );
        if ( 'processed' === $status ) {
            return 'verified';
        }

        return in_array( $status, [ 'open', 'verified', 'rejected' ], true ) ? $status : 'open';
    }

    private function get_eft_status_config( string $status ) : array {
        $status = $this->normalize_eft_request_status( $status );

        $configs = [
            'open'     => [
                'label'    => __( 'Pending', 'codela-commerce-toolkit' ),
                'class'    => 'cdl-eft-badge--open',
                'event'    => 'eft.request_reopened',
                'log_key'  => 'eft_reopened',
                'severity' => 'info',
            ],
            'verified' => [
                'label'    => __( 'Verified', 'codela-commerce-toolkit' ),
                'class'    => 'cdl-eft-badge--verified',
                'event'    => 'eft.request_approved',
                'log_key'  => 'eft_verified',
                'severity' => 'success',
            ],
            'rejected' => [
                'label'    => __( 'Rejected', 'codela-commerce-toolkit' ),
                'class'    => 'cdl-eft-badge--rejected',
                'event'    => 'eft.request_rejected',
                'log_key'  => 'eft_rejected',
                'severity' => 'warning',
            ],
        ];

        return $configs[ $status ];
    }

    private function get_status_actor_label( string $context ) : string {
        return 'canvas' === sanitize_key( $context )
            ? __( 'canvas automation', 'codela-commerce-toolkit' )
            : __( 'admin review', 'codela-commerce-toolkit' );
    }

    public function private_receipt_filename( string $dir, string $name, string $ext ) : string {
        $ext = '' !== $ext ? strtolower( $ext ) : '';

        return wp_unique_filename( $dir, wp_generate_password( 32, false, false ) . $ext );
    }

    private function update_eft_request_status( int $request_id, string $target_status, string $context = 'admin' ) {
        $row = $this->get_eft_notification_row( $request_id );
        if ( ! $row ) {
            return new \WP_Error(
                'invalid_eft_request',
                __( 'EFT request status action requires a valid EFT request record.', 'codela-commerce-toolkit' )
            );
        }

        $target_status = sanitize_key( $target_status );
        if ( ! in_array( $target_status, [ 'open', 'verified', 'rejected' ], true ) ) {
            return new \WP_Error(
                'invalid_eft_status',
                __( 'The requested EFT status is not valid.', 'codela-commerce-toolkit' )
            );
        }

        $raw_current   = (string) ( $row['status'] ?? '' );
        $current       = $this->normalize_eft_request_status( $raw_current );
        if ( $target_status === $current ) {
            if ( $raw_current !== $target_status ) {
                if ( ! $this->update_eft_notification_row( $request_id, [ 'status' => $target_status ] + $row ) ) {
                    return new \WP_Error(
                        'eft_status_update_failed',
                        __( 'The EFT request status could not be saved.', 'codela-commerce-toolkit' )
                    );
                }
                $current = $raw_current;
            } else {
                return $target_status;
            }
        }

        $updated = $this->update_eft_notification_row(
            $request_id,
            [
                'order_id'           => $row['order_id'],
                'name'               => $row['name'] ?? '',
                'email'              => $row['email'] ?? '',
                'amount'             => $row['amount'] ?? '',
                'bank'               => $row['bank'] ?? '',
                'receipt_id'         => $row['receipt_id'] ?? 0,
                'status'             => $target_status,
                'status_actor'       => sanitize_key( $context ),
                'status_updated_at'  => current_time( 'mysql' ),
            ]
        );
        if ( ! $updated ) {
            return new \WP_Error(
                'eft_status_update_failed',
                __( 'The EFT request status could not be saved.', 'codela-commerce-toolkit' )
            );
        }

        $row      = $this->get_eft_notification_row( $request_id ) ?: $row;
        $order_id = absint( $row['order_id'] ?? 0 );
        $config   = $this->get_eft_status_config( $target_status );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'eft-notify', $config['log_key'], $request_id, [
                /* translators: 1: EFT status label, 2: order ID. */
                'title'    => sprintf( __( 'EFT notification marked as %1$s - Order #%2$d', 'codela-commerce-toolkit' ), $config['label'], $order_id ),
                'severity' => $config['severity'],
                'category' => 'finance',
                'status'   => $target_status,
                'order_id' => $order_id,
            ] );
        }

        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
        if ( $order instanceof \WC_Order ) {
            $actor_label = $this->get_status_actor_label( $context );
            if ( 'verified' === $target_status ) {
                $order->add_order_note(
                    sprintf(
                        /* translators: %s: actor label. */
                        __( 'EFT/Bank transfer notification verified by %s.', 'codela-commerce-toolkit' ),
                        $actor_label
                    )
                );

                $settings = $this->get_settings();
                if ( ! empty( $settings['auto_status'] ) && $this->is_safe_auto_status( (string) $settings['auto_status'] ) ) {
                    $target_order_status = function_exists( 'codela_normalize_wc_order_status_slug' )
                        ? codela_normalize_wc_order_status_slug( (string) $settings['auto_status'] )
                        : sanitize_key( (string) $settings['auto_status'] );
                    if ( 'kargoda' === $target_order_status ) {
                        $target_order_status = 'shipped';
                    }

                    if ( $target_order_status && $order->get_status() !== $target_order_status ) {
                        $order->update_status(
                            $target_order_status,
                            __( 'EFT/Bank transfer verified - order status automatically updated.', 'codela-commerce-toolkit' )
                        );
                    }
                }
            } elseif ( 'rejected' === $target_status ) {
                $order->add_order_note(
                    sprintf(
                        /* translators: %s: actor label. */
                        __( 'EFT/Bank transfer notification rejected by %s.', 'codela-commerce-toolkit' ),
                        $actor_label
                    )
                );
            } elseif ( 'open' === $target_status ) {
                $order->add_order_note(
                    sprintf(
                        /* translators: %s: actor label. */
                        __( 'EFT/Bank transfer notification reopened by %s.', 'codela-commerce-toolkit' ),
                        $actor_label
                    )
                );
            }

            codela_webhooks_dispatch(
                $config['event'],
                [
                    'order'    => codela_webhooks_order_payload( $order ),
                    'customer' => codela_webhooks_customer_payload( $order ),
                    'eft'      => [
                        'request_id' => (int) $request_id,
                        'amount'     => sanitize_text_field( (string) ( $row['amount'] ?? '' ) ),
                        'bank'       => sanitize_text_field( (string) ( $row['bank'] ?? '' ) ),
                        'status'     => sanitize_key( $target_status ),
                    ],
                ]
            );
        }

        if ( function_exists( 'codela_bump_brain_cache_version' ) ) {
            codela_bump_brain_cache_version();
        }

        return $target_status;
    }

    public function filter_private_receipt_upload_dir( array $dirs ) : array {
        $subdir = '/codela-private/eft-receipts';

        $dirs['subdir'] = $subdir;
        $dirs['path']   = trailingslashit( $dirs['basedir'] ) . ltrim( $subdir, '/' );
        $dirs['url']    = trailingslashit( $dirs['baseurl'] ) . ltrim( $subdir, '/' );

        return $dirs;
    }

    private function protect_private_receipt_dir() : bool {
        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['error'] ) ) {
            return false;
        }

        $dir = trailingslashit( $uploads['basedir'] ) . 'codela-private/eft-receipts';
        if ( ! wp_mkdir_p( $dir ) ) {
            return false;
        }

        $index = trailingslashit( $dir ) . 'index.html';
        if ( ! file_exists( $index ) ) {
            file_put_contents( $index, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Static deny file in the plugin's own upload folder, written during customer requests where WP_Filesystem may need FTP credentials.
        }

        $htaccess = trailingslashit( $dir ) . '.htaccess';
        if ( ! file_exists( $htaccess ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Static deny file in the plugin's own upload folder, written during customer requests where WP_Filesystem may need FTP credentials.
            file_put_contents( $htaccess, "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
        }

        $web_config = trailingslashit( $dir ) . 'web.config';
        if ( ! file_exists( $web_config ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Static deny file in the plugin's own upload folder, written during customer requests where WP_Filesystem may need FTP credentials.
            file_put_contents( $web_config, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><security><authorization><remove users=\"*\" roles=\"\" verbs=\"\" /><add accessType=\"Deny\" users=\"*\" /></authorization></security></system.webServer></configuration>\n" );
        }

        return true;
    }

    private function get_receipt_encryption_key() : string {
        $stored = get_option( 'codela_eft_receipt_encryption_key', null );
        if ( is_string( $stored ) && '' !== $stored ) {
            $decoded = base64_decode( $stored, true );

            return is_string( $decoded ) && 32 === strlen( $decoded ) ? $decoded : '';
        }

        try {
            $key = random_bytes( 32 );
        } catch ( \Throwable $e ) {
            $key = hash( 'sha256', wp_generate_password( 64, true, true ) . microtime( true ), true );
        }

        if ( ! add_option( 'codela_eft_receipt_encryption_key', base64_encode( $key ), '', false ) ) {
            $stored  = get_option( 'codela_eft_receipt_encryption_key', '' );
            $decoded = is_string( $stored ) ? base64_decode( $stored, true ) : false;

            return is_string( $decoded ) && 32 === strlen( $decoded ) ? $decoded : '';
        }

        return $key;
    }

    private function encrypt_receipt_file( string $source, string $target ) : bool {
        $key = $this->get_receipt_encryption_key();
        if ( '' === $key || ! is_readable( $source ) ) {
            return false;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a validated local upload immediately before authenticated encryption.
        $plaintext = file_get_contents( $source );
        if ( false === $plaintext ) {
            return false;
        }

        $payload = '';
        try {
            if ( function_exists( 'sodium_crypto_secretbox' ) ) {
                $nonce   = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
                $payload = 'CDLEFT1S' . $nonce . sodium_crypto_secretbox( $plaintext, $nonce, $key );
            } elseif ( function_exists( 'openssl_encrypt' ) ) {
                $nonce      = random_bytes( 12 );
                $tag        = '';
                $ciphertext = openssl_encrypt( $plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, 'CDLEFT1G', 16 );
                if ( false !== $ciphertext && 16 === strlen( $tag ) ) {
                    $payload = 'CDLEFT1G' . $nonce . $tag . $ciphertext;
                }
            }
        } catch ( \Throwable $e ) {
            $payload = '';
        }

        if ( '' === $payload ) {
            return false;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writes ciphertext to the module-owned receipt directory.
        $written = file_put_contents( $target, $payload, LOCK_EX );
        if ( false === $written || $written !== strlen( $payload ) ) {
            wp_delete_file( $target );
            return false;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Limits local access in addition to application-level encryption.
        @chmod( $target, 0600 );

        return true;
    }

    private function decrypt_receipt_file( string $file ) {
        $key = $this->get_receipt_encryption_key();
        if ( '' === $key || ! is_readable( $file ) ) {
            return new \WP_Error( 'receipt_decryption_failed', __( 'The receipt file could not be opened securely.', 'codela-commerce-toolkit' ) );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a module-owned encrypted receipt after capability and nonce checks.
        $payload = file_get_contents( $file );
        if ( ! is_string( $payload ) || strlen( $payload ) < 36 ) {
            return new \WP_Error( 'receipt_decryption_failed', __( 'The receipt file could not be opened securely.', 'codela-commerce-toolkit' ) );
        }

        $format = substr( $payload, 0, 8 );
        if ( 'CDLEFT1S' === $format && function_exists( 'sodium_crypto_secretbox_open' ) ) {
            $nonce_size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
            $nonce      = substr( $payload, 8, $nonce_size );
            $ciphertext = substr( $payload, 8 + $nonce_size );
            $plaintext  = sodium_crypto_secretbox_open( $ciphertext, $nonce, $key );

            return false !== $plaintext
                ? $plaintext
                : new \WP_Error( 'receipt_decryption_failed', __( 'The receipt file could not be opened securely.', 'codela-commerce-toolkit' ) );
        }

        if ( 'CDLEFT1G' === $format && function_exists( 'openssl_decrypt' ) ) {
            $nonce      = substr( $payload, 8, 12 );
            $tag        = substr( $payload, 20, 16 );
            $ciphertext = substr( $payload, 36 );
            $plaintext  = openssl_decrypt( $ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, 'CDLEFT1G' );

            return false !== $plaintext
                ? $plaintext
                : new \WP_Error( 'receipt_decryption_failed', __( 'The receipt file could not be opened securely.', 'codela-commerce-toolkit' ) );
        }

        return new \WP_Error( 'receipt_decryption_failed', __( 'The receipt file could not be opened securely.', 'codela-commerce-toolkit' ) );
    }

    private function maybe_migrate_receipt_attachment( int $attachment_id ) : bool {
        if ( $attachment_id <= 0 ) {
            return false;
        }

        $file = get_attached_file( $attachment_id );
        if ( ! $file || ! is_readable( $file ) ) {
            return false;
        }

        if ( 'yes' === get_post_meta( $attachment_id, '_codela_eft_receipt_encrypted', true ) ) {
            return true;
        }

        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return false;
        }

        $mime = get_post_mime_type( $attachment_id );
        if ( ! in_array( $mime, $this->receipt_mimes(), true ) ) {
            return false;
        }

        if ( ! $this->protect_private_receipt_dir() ) {
            return false;
        }

        $target_dir = trailingslashit( $uploads['basedir'] ) . 'codela-private/eft-receipts';
        $target     = trailingslashit( $target_dir ) . $this->private_receipt_filename( $target_dir, basename( $file ), '.cdleft' );
        $source_dir = dirname( $file );

        if ( ! $this->encrypt_receipt_file( $file, $target ) ) {
            return false;
        }

        $metadata        = wp_get_attachment_metadata( $attachment_id );
        $plaintext_files = [];
        if ( is_array( $metadata ) ) {
            if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
                foreach ( $metadata['sizes'] as $size_data ) {
                    if ( ! empty( $size_data['file'] ) ) {
                        $plaintext_files[] = trailingslashit( $source_dir ) . wp_basename( $size_data['file'] );
                    }
                }
            }

            // WordPress 7.1 can keep HEIC sources and animated GIF media as
            // companion files outside the regular attachment sizes array.
            foreach ( [ 'original', 'original_image', 'source_image', 'animated_video', 'animated_video_poster' ] as $companion_key ) {
                $companion_file = $metadata[ $companion_key ] ?? '';
                if ( is_array( $companion_file ) ) {
                    $companion_file = $companion_file['file'] ?? '';
                }
                if ( is_string( $companion_file ) && '' !== $companion_file ) {
                    $plaintext_files[] = trailingslashit( $source_dir ) . wp_basename( $companion_file );
                }
            }
        }

        $backup_sizes = get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true );
        if ( is_array( $backup_sizes ) ) {
            foreach ( $backup_sizes as $backup_size ) {
                if ( ! empty( $backup_size['file'] ) ) {
                    $plaintext_files[] = trailingslashit( $source_dir ) . wp_basename( $backup_size['file'] );
                }
            }
        }

        // Delete derivatives first. Keeping the main receipt until last avoids
        // losing the source if a companion file cannot be removed safely.
        $ordered_plaintext_files = [];
        $main_file               = wp_normalize_path( $file );
        foreach ( array_unique( $plaintext_files ) as $plaintext_file ) {
            if ( $main_file !== wp_normalize_path( $plaintext_file ) ) {
                $ordered_plaintext_files[] = $plaintext_file;
            }
        }
        $ordered_plaintext_files[] = $file;

        foreach ( $ordered_plaintext_files as $plaintext_file ) {
            if ( file_exists( $plaintext_file ) ) {
                wp_delete_file_from_directory( $plaintext_file, $source_dir );
            }
            if ( file_exists( $plaintext_file ) ) {
                wp_delete_file( $target );
                return false;
            }
        }

        update_attached_file( $attachment_id, $target );
        wp_update_post(
            [
                'ID'             => $attachment_id,
                'post_mime_type' => 'application/octet-stream',
            ]
        );
        delete_post_meta( $attachment_id, '_wp_attachment_metadata' );
        delete_post_meta( $attachment_id, '_wp_attachment_backup_sizes' );
        update_post_meta( $attachment_id, '_codela_eft_receipt_original_mime', $mime );
        update_post_meta( $attachment_id, '_codela_eft_receipt_original_name', sanitize_file_name( basename( $file ) ) );
        update_post_meta( $attachment_id, '_codela_eft_receipt_encrypted', 'yes' );
        update_post_meta( $attachment_id, '_codela_private_receipt', 'yes' );

        return true;
    }

    public function maybe_migrate_legacy_receipts() : void {
        if ( ! current_user_can( 'manage_woocommerce' ) || ! $this->has_eft_table() ) {
            return;
        }

        $lock_key = 'codela_eft_receipt_migration_lock';
        if ( get_transient( $lock_key ) ) {
            return;
        }
        set_transient( $lock_key, 1, MINUTE_IN_SECONDS );

        global $wpdb;
        $table  = self::table_name();
        $cursor = absint( get_option( 'codela_eft_receipt_migration_cursor', 0 ) );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Bounded migration query over the module-owned receipt index.
        $receipt_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT receipt_id FROM {$table} WHERE receipt_id > %d ORDER BY receipt_id ASC LIMIT 10",
                $cursor
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter

        foreach ( array_map( 'absint', (array) $receipt_ids ) as $attachment_id ) {
            if ( $attachment_id <= 0 ) {
                continue;
            }

            $encrypted = 'yes' === get_post_meta( $attachment_id, '_codela_eft_receipt_encrypted', true );
            $file      = get_attached_file( $attachment_id );
            if ( ! $encrypted && $file && is_readable( $file ) && ! $this->maybe_migrate_receipt_attachment( $attachment_id ) ) {
                break;
            }

            $cursor = $attachment_id;
            update_option( 'codela_eft_receipt_migration_cursor', $cursor, false );
        }

        delete_transient( $lock_key );
    }

    private function store_receipt_upload( int $parent_id, array $receipt_file, int $max_bytes ) {
        if ( ! empty( $receipt_file['error'] ) && UPLOAD_ERR_OK !== (int) $receipt_file['error'] ) {
            return new \WP_Error(
                'receipt_upload_failed',
                __( 'The receipt file could not be uploaded.', 'codela-commerce-toolkit' )
            );
        }

        if ( empty( $receipt_file['tmp_name'] ) || ! is_uploaded_file( $receipt_file['tmp_name'] ) ) {
            return new \WP_Error(
                'receipt_upload_failed',
                __( 'The receipt file could not be uploaded.', 'codela-commerce-toolkit' )
            );
        }

        if ( ! empty( $receipt_file['size'] ) && (int) $receipt_file['size'] > $max_bytes ) {
            return new \WP_Error(
                'receipt_file_too_large',
                __( 'The receipt file is too large.', 'codela-commerce-toolkit' )
            );
        }

        $checked_type = wp_check_filetype_and_ext(
            $receipt_file['tmp_name'],
            $receipt_file['name'] ?? '',
            $this->receipt_mimes()
        );

        if ( empty( $checked_type['type'] ) || ! in_array( $checked_type['type'], $this->receipt_mimes(), true ) ) {
            return new \WP_Error(
                'receipt_invalid_file_type',
                __( 'Only JPG, PNG, WebP and PDF receipt files are allowed.', 'codela-commerce-toolkit' )
            );
        }

        if ( ! $this->protect_private_receipt_dir() ) {
            return new \WP_Error(
                'receipt_upload_failed',
                __( 'The receipt file could not be uploaded.', 'codela-commerce-toolkit' )
            );
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        add_filter( 'upload_dir', [ $this, 'filter_private_receipt_upload_dir' ] );
        $uploaded = wp_handle_upload(
            $receipt_file,
            [
                'test_form'                => false,
                'mimes'                    => $this->receipt_mimes(),
                'unique_filename_callback' => [ $this, 'private_receipt_filename' ],
            ]
        );
        remove_filter( 'upload_dir', [ $this, 'filter_private_receipt_upload_dir' ] );

        if ( empty( $uploaded['file'] ) || ! empty( $uploaded['error'] ) ) {
            return new \WP_Error(
                'receipt_upload_failed',
                __( 'The receipt file could not be uploaded.', 'codela-commerce-toolkit' )
            );
        }

        $target_dir = dirname( $uploaded['file'] );
        $target     = trailingslashit( $target_dir ) . $this->private_receipt_filename( $target_dir, basename( $uploaded['file'] ), '.cdleft' );
        if ( ! $this->encrypt_receipt_file( $uploaded['file'], $target ) ) {
            wp_delete_file( $uploaded['file'] );
            return new \WP_Error(
                'receipt_encryption_failed',
                __( 'The server could not store the receipt securely.', 'codela-commerce-toolkit' )
            );
        }

        wp_delete_file( $uploaded['file'] );
        if ( file_exists( $uploaded['file'] ) ) {
            wp_delete_file( $target );
            return new \WP_Error(
                'receipt_encryption_failed',
                __( 'The server could not store the receipt securely.', 'codela-commerce-toolkit' )
            );
        }

        $original_name = sanitize_file_name( wp_unslash( (string) ( $receipt_file['name'] ?? '' ) ) );
        $attachment_id = wp_insert_attachment(
            [
                'post_mime_type' => 'application/octet-stream',
                'post_title'     => sanitize_file_name( pathinfo( $original_name ?: basename( $target ), PATHINFO_FILENAME ) ),
                'post_content'   => '',
                'post_status'    => 'private',
            ],
            $target,
            $parent_id
        );

        if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
            wp_delete_file( $target );
            return new \WP_Error(
                'receipt_upload_failed',
                __( 'The receipt file could not be uploaded.', 'codela-commerce-toolkit' )
            );
        }

        update_attached_file( $attachment_id, $target );
        update_post_meta( $attachment_id, '_codela_eft_receipt_original_mime', sanitize_mime_type( (string) $uploaded['type'] ) );
        update_post_meta( $attachment_id, '_codela_eft_receipt_original_name', $original_name );
        update_post_meta( $attachment_id, '_codela_eft_receipt_encrypted', 'yes' );
        update_post_meta( $attachment_id, '_codela_private_receipt', 'yes' );

        return (int) $attachment_id;
    }

    protected function panel_keys(): array {
        return [ 'auto_order_note', 'auto_status', 'allow_upload', 'allow_resubmit', 'notify_admin_email' ];
    }

    protected function clean( array $in ): array {
        $auto_status_input = sanitize_key( $in['auto_status'] ?? '' );
        $auto_status = function_exists( 'codela_normalize_wc_order_status_slug' )
            ? codela_normalize_wc_order_status_slug( $auto_status_input )
            : $auto_status_input;
        if ( 'kargoda' === $auto_status ) {
            $auto_status = 'shipped';
        }

        if ( $auto_status !== '' ) {
            $statuses       = function_exists( 'codela_get_wc_order_statuses_safe' ) ? codela_get_wc_order_statuses_safe() : [];
            $valid_statuses = array_map( static fn( $status ) => str_replace( 'wc-', '', $status ), array_keys( $statuses ) );
            if ( ! in_array( $auto_status, $valid_statuses, true ) ) {
                $auto_status = '';
            }
        }
        if ( ! $this->is_safe_auto_status( $auto_status ) ) {
            $auto_status = '';
        }

        return [
            'enabled'               => 1,
            'allow_upload'          => codela_checkbox_value( sanitize_text_field( $in['allow_upload'] ?? '' ) ),
            'max_upload_mb'         => min( 20, max( 1, absint( $in['max_upload_mb'] ?? 5 ) ) ),
            'auto_order_note'       => codela_checkbox_value( sanitize_text_field( $in['auto_order_note'] ?? '' ) ),
            'auto_status'           => $auto_status,
            'allow_resubmit'        => codela_checkbox_value( sanitize_text_field( $in['allow_resubmit'] ?? '' ) ),
            'notify_admin_email'    => codela_checkbox_value( sanitize_text_field( $in['notify_admin_email'] ?? '' ) ),
            'notify_admin_whatsapp' => codela_checkbox_value( sanitize_text_field( $in['notify_admin_whatsapp'] ?? '' ) ),
            'notify_admin_sms'      => codela_checkbox_value( sanitize_text_field( $in['notify_admin_sms'] ?? '' ) ),
            'admin_email_subject'   => sanitize_text_field( $in['admin_email_subject'] ?? '' ),
            'admin_email_body'      => sanitize_textarea_field( $in['admin_email_body'] ?? '' ),
            'admin_whatsapp_msg'    => sanitize_textarea_field( $in['admin_whatsapp_msg'] ?? '' ),
            'admin_sms_msg'         => sanitize_textarea_field( $in['admin_sms_msg'] ?? '' ),
        ];
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-eft-notify', [ 'updated' => '1' ] );
    }

    public function add_eft_button_to_orders_list( $actions, $order ) {
        // WooCommerce reuses the orders-list actions inside the order-details
        // table. The unified order panel already exposes this action there, so
        // keep this extra link only for account lists/dashboard summaries.
        if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'view-order' ) ) {
            return $actions;
        }

        if ( $this->is_order_panel_section_visible( $order ) ) {
            $actions['eft_notify'] = [
                'url'  => add_query_arg( 'codela_open', 'eft', $order->get_view_order_url() ),
                'name' => __( 'Payment Notification', 'codela-commerce-toolkit' ),
            ];
        }
        return $actions;
    }

    public function register_frontend_hooks(): void {
        static $done = false;
        $is_backend_request = is_admin()
            && ! wp_doing_ajax()
            && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
        if ( $done || $is_backend_request || ! function_exists( 'wc_get_order' ) ) return;
        $done = true;

        \Codela\Includes\OrderPanel::register_section(
            'eft',
            static fn() => __( 'Payment Notification', 'codela-commerce-toolkit' ),
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>',
            20,
            [ $this, 'render_eft_panel_section' ],
            false,
            null,
            [ $this, 'is_order_panel_section_visible' ]
        );
    }

    /**
     * Show the customer action only while an EFT notification can be used.
     *
     * Existing notifications remain visible inside the section for eligible
     * unpaid orders so the customer can see the submitted state.
     *
     * @param mixed $order Candidate WooCommerce order.
     */
    public function is_order_panel_section_visible( $order ): bool {
        return $order instanceof \WC_Order
            && 'bacs' === sanitize_key( $order->get_payment_method() )
            && $order->has_status( [ 'on-hold', 'pending' ] );
    }

    /**
     * Render the bank transfer notification form in the customer order panel.
     */
    public function render_eft_panel_section( $order ): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- This frontend panel only reads redirect flags and sanitizes them immediately for notice rendering.
        if ( ! $order instanceof \WC_Order ) return;

        if ( ! $this->is_order_panel_section_visible( $order ) ) {
            return;
        }

        $order_id = $order->get_id();
        $s        = $this->get_settings();

        $ok  = '1' === sanitize_text_field( wp_unslash( $_GET['codela_eft_ok'] ?? '' ) );
        $err = sanitize_key( wp_unslash( $_GET['codela_eft_err'] ?? '' ) );

        $already_submitted = $this->find_existing_eft_notification_for_order( $order ) > 0;

        // Show a success state when the submit just succeeded or resubmission is blocked.
        if ( $ok || ( $already_submitted && empty( $s['allow_resubmit'] ) ) ) {
            echo '<div class="cdl-eft-notice cdl-eft-notice--success">';
            echo '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
            if ( $ok ) {
                echo '<span>' . esc_html( $this->get_success_message() ) . '</span>';
            } else {
                echo '<span>' . esc_html__( 'A payment notification for this order has already been submitted.', 'codela-commerce-toolkit' ) . '</span>';
            }
            echo '</div>';
            return;
        }

        // Show validation errors after redirect.
        if ( $err === 'duplicate' ) {
            echo '<div class="cdl-eft-notice cdl-eft-notice--error">';
            echo esc_html__( 'A payment notification for this order has already been sent.', 'codela-commerce-toolkit' );
            echo '</div>';
            return;
        }
        if ( $err ) {
            $messages = [
                'missing_fields'    => __( 'Please fill in all required payment notification fields.', 'codela-commerce-toolkit' ),
                'invalid_email'     => __( 'Please enter a valid email address.', 'codela-commerce-toolkit' ),
                'rate_limited'      => __( 'Please wait before sending another payment notification.', 'codela-commerce-toolkit' ),
                'file_too_large'    => __( 'The receipt file is too large.', 'codela-commerce-toolkit' ),
                'invalid_file_type' => __( 'Only JPG, PNG, WebP and PDF receipt files are allowed.', 'codela-commerce-toolkit' ),
                'upload_failed'     => __( 'The receipt file could not be uploaded.', 'codela-commerce-toolkit' ),
                'save_failed'       => __( 'The payment notification could not be saved. Please try again.', 'codela-commerce-toolkit' ),
            ];
            echo '<div class="cdl-eft-notice cdl-eft-notice--error">';
            echo esc_html( $messages[ $err ] ?? __( 'The payment notification could not be submitted.', 'codela-commerce-toolkit' ) );
            echo '</div>';
        }

        echo $this->render_notification_form( $order, $s ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared escaped renderer.
        // phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    }

    /** Shared form output; eligibility and duplicate checks remain in the live entry. */
    public function render_notification_form( $order, array $s ): string {
        return codela_capture_output( function() use ( $order, $s ) {
            $order_id = $order->get_id();
        // Render the customer-facing payment notification form.
        echo '<form class="cdl-eft-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data">';
        echo '<input type="hidden" name="action"    value="codela_eft_notify_submit">';
        echo '<input type="hidden" name="order_id"  value="' . esc_attr( $order_id ) . '">';
        echo '<input type="hidden" name="order_key" value="' . esc_attr( $order->get_order_key() ) . '">';
        wp_nonce_field( 'codela_eft_notify_submit' );

        echo '<div class="cdl-eft-grid">';
        echo '<div><label class="cdl-eft-label">' . esc_html__( 'Full Name', 'codela-commerce-toolkit' ) . '</label>';
        echo '<input class="cdl-eft-input" type="text" name="name" value="' . esc_attr( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) . '" required></div>';
        echo '<div><label class="cdl-eft-label">' . esc_html__( 'Email', 'codela-commerce-toolkit' ) . '</label>';
        echo '<input class="cdl-eft-input" type="email" name="email" value="' . esc_attr( $order->get_billing_email() ) . '" required></div>';
        echo '</div>';

        echo '<div class="cdl-eft-grid">';
        /* translators: %s: order currency code. */
        echo '<div><label class="cdl-eft-label">' . sprintf( esc_html__( 'Amount Paid (%s)', 'codela-commerce-toolkit' ), esc_html( $order->get_currency() ) ) . '</label>';
        echo '<input class="cdl-eft-input" type="text" name="amount" value="' . esc_attr( $order->get_total() ) . '" required></div>';
        echo '<div><label class="cdl-eft-label">' . esc_html__( 'Which Bank Was Paid To?', 'codela-commerce-toolkit' ) . '</label>';
        echo '<input class="cdl-eft-input" type="text" name="bank" placeholder="' . esc_attr__( 'E.g. Garanti BBVA', 'codela-commerce-toolkit' ) . '" required></div>';
        echo '</div>';

        if ( ! empty( $s['allow_upload'] ) ) {
            echo '<div class="cdl-eft-upload">';
            echo '<label class="cdl-eft-upload-picker"><input class="cdl-eft-file" type="file" name="receipt" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" aria-label="' . esc_attr__( 'Upload receipt', 'codela-commerce-toolkit' ) . '"><span class="cdl-eft-upload-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M17 8l-5-5-5 5"/><path d="M12 3v12"/></svg></span><span class="cdl-eft-upload-copy"><span>' . esc_html__( 'Upload receipt', 'codela-commerce-toolkit' ) . '</span><small>' . esc_html__( 'Image or PDF', 'codela-commerce-toolkit' ) . '</small></span></label>';
            echo '</div>';
        }

        echo '<button type="submit" class="cdl-eft-submit">'
           . esc_html__( 'Submit Notification', 'codela-commerce-toolkit' )
           . ' <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg></button>';

        echo '</form>';
        } );
    }

    public function render_form_in_order_details( $order_id ) {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- This order-details panel only reads redirect flags and sanitizes them immediately for notice rendering.
        $order = wc_get_order( $order_id );
        if ( ! $order || ! $order->has_status( [ 'on-hold', 'pending' ] ) ) return;

        $s   = $this->get_settings();
        $ok  = '1' === sanitize_text_field( wp_unslash( $_GET['codela_eft_ok'] ?? '' ) );
        $err = sanitize_key( wp_unslash( $_GET['codela_eft_err'] ?? '' ) );

        echo '<div id="eft-form">';
        echo '<div class="cdl-eft-header">';
        echo '<div class="cdl-eft-icon">';
        echo '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#1d4ed8" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>';
        echo '</div>';
        echo '<h3 class="cdl-eft-title">' . esc_html( $this->get_form_title() ) . '</h3>';
        echo '</div>';

        if ( $ok ) {
            echo '<div class="cdl-eft-notice cdl-eft-notice--success">';
            echo '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
            echo '<span>' . esc_html( $this->get_success_message() ) . '</span></div>';
            echo '</div>';
            return;
        }

        if ( empty( $s['allow_resubmit'] ) && $this->find_existing_eft_notification_for_order( $order ) > 0 ) {
            echo '<div class="cdl-eft-notice cdl-eft-notice--success">';
            echo esc_html__( 'A payment notification for this order has already been submitted.', 'codela-commerce-toolkit' );
            echo '</div></div>';
            return;
        }

        if ( $err === 'duplicate' ) {
            echo '<div class="cdl-eft-notice cdl-eft-notice--error">';
            echo esc_html__( 'A payment notification for this order has already been sent.', 'codela-commerce-toolkit' );
            echo '</div></div>';
            return;
        }
        if ( $err ) {
            $messages = [
                'missing_fields'    => __( 'Please fill in all required payment notification fields.', 'codela-commerce-toolkit' ),
                'invalid_email'     => __( 'Please enter a valid email address.', 'codela-commerce-toolkit' ),
                'rate_limited'      => __( 'Please wait before sending another payment notification.', 'codela-commerce-toolkit' ),
                'file_too_large'    => __( 'The receipt file is too large.', 'codela-commerce-toolkit' ),
                'invalid_file_type' => __( 'Only JPG, PNG, WebP and PDF receipt files are allowed.', 'codela-commerce-toolkit' ),
                'upload_failed'     => __( 'The receipt file could not be uploaded.', 'codela-commerce-toolkit' ),
                'save_failed'       => __( 'The payment notification could not be saved. Please try again.', 'codela-commerce-toolkit' ),
            ];
            echo '<div class="cdl-eft-notice cdl-eft-notice--error">';
            echo esc_html( $messages[ $err ] ?? __( 'The payment notification could not be submitted.', 'codela-commerce-toolkit' ) );
            echo '</div>';
        }

        echo '<form class="cdl-eft-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data">';
        echo '<input type="hidden" name="action" value="codela_eft_notify_submit">';
        echo '<input type="hidden" name="order_id" value="' . (int) $order_id . '">';
        echo '<input type="hidden" name="order_key" value="' . esc_attr( $order->get_order_key() ) . '">';
        wp_nonce_field( 'codela_eft_notify_submit' );

        echo '<div class="cdl-eft-grid">';
        echo '<div><label class="cdl-eft-label">' . esc_html__( 'Full Name', 'codela-commerce-toolkit' ) . '</label>';
        echo '<input class="cdl-eft-input" type="text" name="name" value="' . esc_attr( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) . '" required></div>';
        echo '<div><label class="cdl-eft-label">' . esc_html__( 'Email', 'codela-commerce-toolkit' ) . '</label>';
        echo '<input class="cdl-eft-input" type="email" name="email" value="' . esc_attr( $order->get_billing_email() ) . '" required></div>';
        echo '</div>';

        echo '<div class="cdl-eft-grid">';
        /* translators: %s: order currency code. */
        echo '<div><label class="cdl-eft-label">' . sprintf( esc_html__( 'Amount Paid (%s)', 'codela-commerce-toolkit' ), esc_html( $order->get_currency() ) ) . '</label>';
        echo '<input class="cdl-eft-input" type="text" name="amount" value="' . esc_attr( $order->get_total() ) . '" required></div>';
        echo '<div><label class="cdl-eft-label">' . esc_html__( 'Which Bank Was Paid To?', 'codela-commerce-toolkit' ) . '</label>';
        echo '<input class="cdl-eft-input" type="text" name="bank" placeholder="' . esc_attr__( 'E.g. Garanti BBVA', 'codela-commerce-toolkit' ) . '" required></div>';
        echo '</div>';

        if ( ! empty( $s['allow_upload'] ) ) {
            echo '<div class="cdl-eft-upload">';
            echo '<label class="cdl-eft-upload-picker"><input class="cdl-eft-file" type="file" name="receipt" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" aria-label="' . esc_attr__( 'Upload receipt', 'codela-commerce-toolkit' ) . '"><span class="cdl-eft-upload-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="M17 8l-5-5-5 5"/><path d="M12 3v12"/></svg></span><span class="cdl-eft-upload-copy"><span>' . esc_html__( 'Upload receipt', 'codela-commerce-toolkit' ) . '</span><small>' . esc_html__( 'Image or PDF', 'codela-commerce-toolkit' ) . '</small></span></label>';
            echo '</div>';
        }

        echo '<button type="submit" class="cdl-eft-submit">'
            . esc_html__( 'Submit Notification', 'codela-commerce-toolkit' )
            . ' <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg></button>';
        echo '</form></div>';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    }

    public function handle_submit() {
        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_eft_notify_submit' ) ) {
            wp_die( esc_html__( 'Security check failed.', 'codela-commerce-toolkit' ) );
        }

        $order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        if ( ! $order_id ) {
            wp_die( esc_html__( 'Invalid order.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            wp_die( esc_html__( 'Order not found.', 'codela-commerce-toolkit' ) );
        }

        $order_key = sanitize_text_field( wp_unslash( $_POST['order_key'] ?? '' ) );
        $is_owner  = is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id();
        $has_key   = $order_key && hash_equals( $order->get_order_key(), $order_key );
        if ( ! $is_owner && ! $has_key ) {
            wp_die( esc_html__( 'You do not have permission to submit a notification for this order.', 'codela-commerce-toolkit' ) );
        }

        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) {
            wp_die( esc_html__( 'Payment notification is currently disabled.', 'codela-commerce-toolkit' ) );
        }

        $back = $this->get_submit_back_url( $order );

        if ( 'bacs' !== sanitize_key( $order->get_payment_method() ) ) {
            wp_die( esc_html__( 'This order uses a credit card or another payment method. Payment notification is only available for bank transfer / EFT orders.', 'codela-commerce-toolkit' ) );
        }

        if ( ! $order->has_status( [ 'on-hold', 'pending' ] ) ) {
            wp_die( esc_html__( 'Payment notification is not available for this order status.', 'codela-commerce-toolkit' ) );
        }

        if ( empty( $s['allow_resubmit'] ) ) {
            if ( $this->find_existing_eft_notification_for_order( $order ) > 0 ) {
                wp_safe_redirect( add_query_arg( 'codela_eft_err', 'duplicate', $back ) );
                exit;
            }
        }

        $name   = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
        $email  = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        $amount = substr( sanitize_text_field( wp_unslash( $_POST['amount'] ?? '' ) ), 0, 80 );
        $bank   = substr( sanitize_text_field( wp_unslash( $_POST['bank'] ?? '' ) ), 0, 120 );

        if ( $name === '' || $email === '' || $amount === '' || $bank === '' ) {
            wp_safe_redirect( add_query_arg( 'codela_eft_err', 'missing_fields', $back ) );
            exit;
        }

        if ( ! is_email( $email ) ) {
            wp_safe_redirect( add_query_arg( 'codela_eft_err', 'invalid_email', $back ) );
            exit;
        }

        $rate_limit = $this->check_submit_rate_limit( $order_id );
        if ( is_wp_error( $rate_limit ) ) {
            wp_safe_redirect( add_query_arg( 'codela_eft_err', 'rate_limited', $back ) );
            exit;
        }

        $receipt_id = 0;

        if ( ! empty( $_FILES['receipt']['name'] ) && ! empty( $s['allow_upload'] ) ) {
            $receipt_file = [
                'name'     => sanitize_file_name( wp_unslash( $_FILES['receipt']['name'] ) ),
                'type'     => isset( $_FILES['receipt']['type'] ) ? sanitize_mime_type( wp_unslash( $_FILES['receipt']['type'] ) ) : '',
                'tmp_name' => isset( $_FILES['receipt']['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES['receipt']['tmp_name'] ) ) : '',
                'error'    => isset( $_FILES['receipt']['error'] ) ? absint( wp_unslash( $_FILES['receipt']['error'] ) ) : UPLOAD_ERR_NO_FILE,
                'size'     => isset( $_FILES['receipt']['size'] ) ? absint( wp_unslash( $_FILES['receipt']['size'] ) ) : 0,
            ];
            $max_bytes    = min( 20, max( 1, absint( $s['max_upload_mb'] ?? 5 ) ) ) * MB_IN_BYTES;

            $att_id = $this->store_receipt_upload( 0, $receipt_file, $max_bytes );
            if ( is_wp_error( $att_id ) ) {
                $error = in_array( $att_id->get_error_code(), [ 'receipt_file_too_large', 'receipt_invalid_file_type' ], true )
                    ? str_replace( 'receipt_', '', $att_id->get_error_code() )
                    : 'upload_failed';
                wp_safe_redirect( add_query_arg( 'codela_eft_err', $error, $back ) );
                exit;
            }

            $receipt_id = (int) $att_id;
        }
        $request_id = $this->insert_eft_notification_row(
            [
                'order_id'    => $order_id,
                'name'        => $name,
                'email'       => $email,
                'amount'      => $amount,
                'bank'        => $bank,
                'status'      => 'open',
                'receipt_id'  => $receipt_id,
            ]
        );

        if ( ! $request_id ) {
            if ( $receipt_id ) {
                wp_delete_attachment( $receipt_id, true );
            }
            wp_safe_redirect( add_query_arg( 'codela_eft_err', 'save_failed', $back ) );
            exit;
        }

        if ( $receipt_id ) {
            wp_update_post(
                [
                    'ID'          => $receipt_id,
                    'post_parent' => 0,
                ]
            );
        }

        $order->update_meta_data( '_codela_eft_notification_id', $request_id );
        $order->save_meta_data();
        /** The store app tells the owner's phone. */
        do_action( 'codela_store_app_news', 'transfer', $order_id );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'eft-notify', 'eft_submitted', $request_id, [
                /* translators: %d: order ID. */
                'title'        => sprintf( __( 'EFT/Bank transfer notification received - Order #%d', 'codela-commerce-toolkit' ), $order_id ),
                'severity'     => 'warning',
                'category'     => 'finance',
                'status'       => 'open',
                'needs_action' => true,
                'order_id'     => $order_id,
            ] );
        }
        if ( function_exists( 'codela_bump_brain_cache_version' ) ) {
            codela_bump_brain_cache_version();
        }

        if ( ! empty( $s['auto_order_note'] ) ) {
            /* translators: 1: bank name, 2: amount, 3: sender name. */
            $note = sprintf( __( 'EFT/Bank transfer payment notification received. Bank: %1$s | Amount: %2$s | Sender: %3$s', 'codela-commerce-toolkit' ), $bank, $amount, $name );
            $order->add_order_note( $note );
        }

        $admin_order_url = admin_url( 'post.php?post=' . $order_id . '&action=edit' );
        $tokens          = [
            '{site_name}'       => get_bloginfo( 'name' ),
            '{order_id}'        => (string) $order_id,
            '{customer_name}'   => $name,
            '{customer_email}'  => $email,
            '{bank_name}'       => $bank,
            '{amount}'          => $amount,
            '{order_admin_url}' => $admin_order_url,
            '{order_url}'       => $order->get_view_order_url(),
        ];

        // Notify the admin by email.
        if ( ! empty( $s['notify_admin_email'] ) ) {
            $email_to = $this->get_admin_email_recipient();
            $subject  = $this->replace_template_tokens( (string) ( $s['admin_email_subject'] ?? '' ), $tokens );
            $body     = $this->replace_template_tokens( (string) ( $s['admin_email_body'] ?? '' ), $tokens );
            if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
                \Codela\Modules\Notifications\Module::notify([
                    'channel'        => 'email',
                    'to'             => $email_to,
                    'subject'        => $subject,
                    'message'        => $body,
                    'source'         => 'eft-notify / admin',
                    'order_id'       => $order_id,
                    'recipient_type' => 'admin',
                    'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                    'event_id'       => 'eft_submitted_' . $request_id . '_admin',
                ]);
            }
        }

        // Notify the admin by WhatsApp.
        if ( ! empty( $s['notify_admin_whatsapp'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $wa_settings = function_exists( 'codela_get_whatsapp_settings' ) ? codela_get_whatsapp_settings( [] ) : [];
            $admin_wa = $wa_settings['admin_phone'] ?? '';
            if ( $admin_wa ) {
                $msg = $this->replace_template_tokens( (string) ( $s['admin_whatsapp_msg'] ?? '' ), $tokens );
                \Codela\Modules\Notifications\Module::notify([
                    'channel'        => 'whatsapp',
                    'to'             => $admin_wa,
                    'message'        => $msg,
                    'source'         => 'eft-notify / admin',
                    'order_id'       => $order_id,
                    'recipient_type' => 'admin',
                    'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                    'event_id'       => 'eft_submitted_' . $request_id . '_admin',
                ]);
            }
        }

        // Notify the admin by SMS.
        if ( ! empty( $s['notify_admin_sms'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $sms_settings = codela_b64_unserialize( get_option( 'codela_sms_settings', null ) );
            $admin_sms = \Codela\Includes\SharedFields::read( 'sms', (array) $sms_settings )['admin_phone'] ?? '';
            if ( $admin_sms ) {
                $msg = $this->replace_template_tokens( (string) ( $s['admin_sms_msg'] ?? '' ), $tokens );
                \Codela\Modules\Notifications\Module::notify([
                    'channel'        => 'sms',
                    'to'             => $admin_sms,
                    'message'        => $msg,
                    'source'         => 'eft-notify / admin',
                    'order_id'       => $order_id,
                    'recipient_type' => 'admin',
                    'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                    'event_id'       => 'eft_submitted_' . $request_id . '_admin',
                ]);
            }
        }

        codela_webhooks_dispatch(
            'eft.request_created',
            [
                'order'    => codela_webhooks_order_payload( $order ),
                'customer' => codela_webhooks_customer_payload( $order ),
                'eft'      => [
                    'request_id' => (int) $request_id,
                    'amount'     => (string) $amount,
                    'bank'       => (string) $bank,
                    'status'     => 'open',
                ],
            ]
        );

        wp_safe_redirect( add_query_arg( 'codela_eft_ok', '1', $back ) );
        exit;
    }

    public function handle_delete_entry(): void {
        check_admin_referer( 'codela_eft_delete' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }

        $del_id    = absint( wp_unslash( $_POST['post_id'] ?? 0 ) );
        $has_table = $this->has_eft_table();

        if ( $del_id && $has_table ) {
            $row        = $this->get_eft_notification_row( $del_id );
            $receipt_id = absint( $row['receipt_id'] ?? 0 );
            if ( $receipt_id ) {
                wp_delete_attachment( $receipt_id, true );
            }
            $this->delete_eft_notification_row( $del_id );
        } elseif ( $del_id && get_post_type( $del_id ) === 'codela_eft' ) {
            $receipt_id = absint( get_post_meta( $del_id, '_codela_receipt_id', true ) );
            if ( $receipt_id ) {
                wp_delete_attachment( $receipt_id, true );
            }
            wp_delete_post( $del_id, true );
        }

        wp_safe_redirect(
            add_query_arg(
                [ 'page' => 'codela-commerce-toolkit', 'view' => 'brain', 'tab' => 'eft-notify', 'deleted' => '1', '_wpnonce' => wp_create_nonce( 'codela_eft_manage_view' ) ],
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    public function handle_receipt_download() : void {
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }

        check_admin_referer( 'codela_eft_receipt' );
        $request_id = absint( wp_unslash( $_GET['request_id'] ?? ( $_GET['post_id'] ?? 0 ) ) );
        $row        = $this->get_eft_notification_row( $request_id );
        if ( ! $request_id || ! $row ) {
            wp_die( esc_html__( 'Invalid receipt request.', 'codela-commerce-toolkit' ) );
        }

        $attachment_id = absint( $row['receipt_id'] ?? 0 );
        if ( ! $attachment_id || ! $this->maybe_migrate_receipt_attachment( $attachment_id ) ) {
            wp_die( esc_html__( 'The receipt file could not be opened securely.', 'codela-commerce-toolkit' ) );
        }

        $file = get_attached_file( $attachment_id );
        if ( ! $file || ! is_readable( $file ) ) {
            wp_die( esc_html__( 'Receipt file not found.', 'codela-commerce-toolkit' ) );
        }

        $mime = sanitize_mime_type( (string) get_post_meta( $attachment_id, '_codela_eft_receipt_original_mime', true ) );
        if ( ! in_array( $mime, $this->receipt_mimes(), true ) ) {
            wp_die( esc_html__( 'Receipt file type is not allowed.', 'codela-commerce-toolkit' ) );
        }

        $contents = $this->decrypt_receipt_file( $file );
        if ( is_wp_error( $contents ) ) {
            wp_die( esc_html( $contents->get_error_message() ) );
        }

        $filename = sanitize_file_name( (string) get_post_meta( $attachment_id, '_codela_eft_receipt_original_name', true ) );
        if ( '' === $filename ) {
            $filename = 'eft-receipt';
        }

        nocache_headers();
        header( 'Content-Type: ' . $mime );
        header( 'Content-Disposition: inline; filename="' . $filename . '"' );
        header( 'Content-Length: ' . strlen( $contents ) );
        header( 'X-Content-Type-Options: nosniff' );
        header( "Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'" );

        echo $contents; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Decrypted binary output is gated by capability, nonce, attachment ownership and MIME allowlist checks.
        exit;
    }

    public function ajax_mark_reviewed(): void {
        check_ajax_referer( 'codela_eft_reviewed', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( 'Permission denied.' );
        }
        $request_id = absint( wp_unslash( $_POST['request_id'] ?? $_POST['post_id'] ?? 0 ) );
        if ( ! $request_id ) wp_send_json_error( 'Invalid ID.' );

        $row           = $this->get_eft_notification_row( $request_id );
        if ( ! $row ) wp_send_json_error( 'Invalid ID.' );

        $current       = $this->normalize_eft_request_status( (string) ( $row['status'] ?? '' ) );
        $target_status = sanitize_key( wp_unslash( $_POST['target_status'] ?? '' ) );
        if ( '' === $target_status ) {
            $target_status = 'verified' === $current ? 'open' : 'verified';
        }

        $new_status = $this->update_eft_request_status( $request_id, $target_status, 'admin' );
        if ( is_wp_error( $new_status ) ) {
            wp_send_json_error( $new_status->get_error_message() );
        }

        $config = $this->get_eft_status_config( $new_status );
        wp_send_json_success(
            [
                'status' => $new_status,
                'label'  => $config['label'],
                'class'  => $config['class'],
            ]
        );
    }

    public function add_order_meta_box() {
        \Codela\Includes\AdminOrderPanel::register_section(
            'eft',
            static fn() => __( 'Payment Notification', 'codela-commerce-toolkit' ),
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/></svg>',
            40,
            [ $this, 'render_order_meta_box' ]
        );
    }

    public function render_order_meta_box( $post_or_order ) {
        $order_id = $post_or_order instanceof \WP_Post ? $post_or_order->ID : $post_or_order->get_id();
        $order    = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
        $items    = $this->get_eft_notification_rows_for_order( (int) $order_id );

        if ( empty( $items ) && ( ! $order || $order->get_payment_method() !== 'bacs' ) ) {
            return;
        }

        $reviewed_nonce = wp_create_nonce( 'codela_eft_reviewed' );
        $ajax_url       = admin_url( 'admin-ajax.php' );
        $card_summary   = empty( $items )
            ? __( 'Notification Pending', 'codela-commerce-toolkit' )
            : count( $items ) . ' ' . __( 'notifications available', 'codela-commerce-toolkit' );
        ?>

        <?php codela_enqueue_inline_style( 'codela-inline-style-eft-order-widget', codela_capture_output( static function() { ?>
            .cdl-eft-widget { display:flex; flex-direction:column; gap:12px; }
            .cdl-eft-card { background:rgba(255,255,255,0.5); border:1px solid rgba(0,0,0,0.06); border-radius:10px; overflow:hidden; box-shadow:inset 0 1px 0 rgba(255,255,255,0.8); }
            .cdl-eft-card-header { display:flex; justify-content:space-between; align-items:center; padding:10px 12px; background:rgba(0,0,0,0.03); border-bottom:1px solid rgba(0,0,0,0.04); font-size:12px; font-weight:700; color:#0f172a; gap:8px; }
            .cdl-eft-row { display:flex; justify-content:space-between; padding:8px 12px; font-size:11px; border-bottom:1px solid rgba(0,0,0,0.04); }
            .cdl-eft-row:last-child { border-bottom:none; }
            .cdl-eft-key { color:#64748b; font-weight:500; }
            .cdl-eft-val { color:#0f172a; font-weight:600; text-align:right; }
            .cdl-eft-dl-btn { display:flex; align-items:center; justify-content:center; gap:8px; padding:10px; margin:8px 12px 12px; border-radius:8px; background:#0866fe; color:#fff !important; text-decoration:none !important; font-size:12px; font-weight:600; box-shadow:0 2px 4px rgba(8,102,254,0.2); transition:background-color 0.2s, box-shadow 0.2s, transform 0.2s; }
            .cdl-eft-dl-btn:hover { background:#0759de; transform:translateY(-1px); box-shadow:0 4px 8px rgba(8,102,254,0.24); }
            .cdl-eft-empty { display:flex; align-items:flex-start; gap:10px; padding:12px; background:rgba(0,0,0,0.02); border:1px solid rgba(0,0,0,0.07); border-radius:9px; text-align:left; }
            .cdl-eft-empty-icon { width:32px; height:32px; flex:0 0 32px; display:flex; align-items:center; justify-content:center; border-radius:8px; background:rgba(8,102,254,0.08); color:#0866fe; }
            .cdl-eft-empty-icon svg { width:16px; height:16px; margin:0; stroke:currentColor; }
            .cdl-eft-empty-copy { min-width:0; display:flex; flex-direction:column; gap:2px; padding-top:1px; }
            .cdl-eft-empty-copy strong { color:#0f172a; font-size:12.5px; font-weight:700; line-height:1.35; }
            .cdl-eft-empty-copy > span { color:#64748b; font-size:11.5px; font-weight:500; line-height:1.45; }
            .cdl-eft-badge { display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:20px; font-size:10px; font-weight:700; letter-spacing:.3px; text-transform:uppercase; flex-shrink:0; }
            .cdl-eft-badge--open { background:rgba(8,102,254,0.1); color:#0866fe; }
            .cdl-eft-badge--reviewed,
            .cdl-eft-badge--verified { background:rgba(52,199,89,0.12); color:#1a7a3e; }
            .cdl-eft-badge--rejected { background:rgba(255,59,48,0.12); color:#b42318; }
            .cdl-eft-actions { display:flex; align-items:center; gap:6px; margin-left:auto; flex-shrink:0; }
            .cdl-eft-review-btn { margin-left:auto; padding:3px 8px; border:1px solid rgba(0,0,0,0.1); border-radius:6px; background:none; color:#64748b; font-size:10px; font-weight:600; cursor:pointer; transition:background-color 0.2s, border-color 0.2s, color 0.2s; flex-shrink:0; }
            .cdl-eft-actions .cdl-eft-review-btn { margin-left:0; }
            .cdl-eft-status-btn--verify { color:#1a7a3e; border-color:rgba(52,199,89,0.28); }
            .cdl-eft-status-btn--reject { color:#b42318; border-color:rgba(255,59,48,0.28); }
            .cdl-eft-review-btn:hover { background:rgba(0,0,0,0.05); }
            html.codela-theme-dark .cdl-eft-card,
            body.codela-theme-dark .cdl-eft-card,
            html.codela-theme-dark .cdl-eft-empty,
            body.codela-theme-dark .cdl-eft-empty { background:rgba(255,255,255,0.035); border-color:rgba(255,255,255,0.1); color:#94a3b8; box-shadow:inset 0 1px 0 rgba(255,255,255,0.05); }
            html.codela-theme-dark .cdl-eft-empty-icon,
            body.codela-theme-dark .cdl-eft-empty-icon { background:rgba(8,102,254,0.16); color:#8bb7ff; }
            html.codela-theme-dark .cdl-eft-empty-copy strong,
            body.codela-theme-dark .cdl-eft-empty-copy strong,
            html.codela-theme-dark .cdl-eft-card-header,
            body.codela-theme-dark .cdl-eft-card-header,
            html.codela-theme-dark .cdl-eft-val,
            body.codela-theme-dark .cdl-eft-val { color:#f8fafc; }
            html.codela-theme-dark .cdl-eft-empty-copy > span,
            body.codela-theme-dark .cdl-eft-empty-copy > span,
            html.codela-theme-dark .cdl-eft-key,
            body.codela-theme-dark .cdl-eft-key { color:#94a3b8; }
        <?php } ) ); ?>

        <div
            class="cdl-eft-widget"
            data-card-summary="<?php echo esc_attr( $card_summary ); ?>"
            data-needs-attention="<?php echo esc_attr( empty( $items ) ? '0' : '1' ); ?>"
        >
            <?php if ( empty( $items ) ) : ?>
                <div class="cdl-eft-empty">
                    <span class="cdl-eft-empty-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M7 15h3"/></svg>
                    </span>
                    <span class="cdl-eft-empty-copy">
                        <strong><?php esc_html_e( 'No notifications yet', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'Awaiting bank transfer / EFT notification from customer.', 'codela-commerce-toolkit' ); ?></span>
                    </span>
                </div>
            <?php else : ?>
                <?php foreach ( $items as $index => $item ) :
                    $request_id = absint( $item['id'] ?? 0 );
                    $amt        = (string) ( $item['amount'] ?? '' );
                    $bnk        = (string) ( $item['bank'] ?? '' );
                    $rcp        = absint( $item['receipt_id'] ?? 0 );
                    $status     = $this->normalize_eft_request_status( (string) ( $item['status'] ?? '' ) );
                    $status_cfg = $this->get_eft_status_config( $status );
                    $badge_cls  = $status_cfg['class'];
                    $badge_lbl  = $status_cfg['label'];
                    $created_at = (string) ( $item['created_at'] ?? '' );
                ?>
                <div class="cdl-eft-card" id="cdl-eft-card-<?php echo (int) $request_id; ?>">
                    <div class="cdl-eft-card-header">
                        <span><?php /* translators: %d: notification sequence number. */ printf( esc_html__( 'Notification #%d', 'codela-commerce-toolkit' ), (int) $index + 1 ); ?></span>
                        <span class="cdl-eft-key" style="font-size:10px;"><?php echo esc_html( $created_at ? mysql2date( 'd.m.Y H:i', $created_at ) : '-' ); ?></span>
                        <span class="cdl-eft-badge <?php echo esc_attr( $badge_cls ); ?>" id="cdl-eft-badge-<?php echo (int) $request_id; ?>"><?php echo esc_html( $badge_lbl ); ?></span>
                        <div class="cdl-eft-actions" id="cdl-eft-actions-<?php echo (int) $request_id; ?>">
                            <?php if ( 'open' === $status ) : ?>
                                <button type="button" class="cdl-eft-review-btn cdl-eft-status-btn cdl-eft-status-btn--verify" data-request-id="<?php echo (int) $request_id; ?>" data-target-status="verified" data-nonce="<?php echo esc_attr( $reviewed_nonce ); ?>" data-ajax="<?php echo esc_url( $ajax_url ); ?>"><?php esc_html_e( 'Verify', 'codela-commerce-toolkit' ); ?></button>
                                <button type="button" class="cdl-eft-review-btn cdl-eft-status-btn cdl-eft-status-btn--reject" data-request-id="<?php echo (int) $request_id; ?>" data-target-status="rejected" data-nonce="<?php echo esc_attr( $reviewed_nonce ); ?>" data-ajax="<?php echo esc_url( $ajax_url ); ?>"><?php esc_html_e( 'Reject', 'codela-commerce-toolkit' ); ?></button>
                            <?php else : ?>
                                <button type="button" class="cdl-eft-review-btn cdl-eft-status-btn" data-request-id="<?php echo (int) $request_id; ?>" data-target-status="open" data-nonce="<?php echo esc_attr( $reviewed_nonce ); ?>" data-ajax="<?php echo esc_url( $ajax_url ); ?>"><?php esc_html_e( 'Reopen', 'codela-commerce-toolkit' ); ?></button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="cdl-eft-row">
                        <span class="cdl-eft-key"><?php esc_html_e( 'Bank', 'codela-commerce-toolkit' ); ?></span>
                        <span class="cdl-eft-val"><?php echo esc_html( $bnk ?: '-' ); ?></span>
                    </div>
                    <div class="cdl-eft-row">
                        <span class="cdl-eft-key"><?php esc_html_e( 'Amount', 'codela-commerce-toolkit' ); ?></span>
                        <span class="cdl-eft-val"><?php echo esc_html( $amt ?: '-' ); ?></span>
                    </div>
                    <?php
                    if ( $rcp ) :
                        $this->maybe_migrate_receipt_attachment( (int) $rcp );
                        $rcp_url = wp_nonce_url(
                            add_query_arg(
                                [
                                    'action'  => 'codela_eft_receipt',
                                    'request_id' => (int) $request_id,
                                ],
                                admin_url( 'admin-post.php' )
                            ),
                            'codela_eft_receipt'
                        );
                    ?>
                    <a href="<?php echo esc_url( $rcp_url ); ?>" target="_blank" rel="noopener" class="cdl-eft-dl-btn">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        <?php esc_html_e( 'View Receipt', 'codela-commerce-toolkit' ); ?>
                    </a>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php codela_enqueue_inline_script( 'codela-inline-script-c9ddb030c2', codela_capture_output( static function() { ?>(function(){
            var labels = {
                verify: <?php echo wp_json_encode( __( 'Verify', 'codela-commerce-toolkit' ) ); ?>,
                reject: <?php echo wp_json_encode( __( 'Reject', 'codela-commerce-toolkit' ) ); ?>,
                reopen: <?php echo wp_json_encode( __( 'Reopen', 'codela-commerce-toolkit' ) ); ?>
            };
            function renderActions(pid, status, ajax, nonce) {
                var actions = document.getElementById('cdl-eft-actions-' + pid);
                if (!actions) return;
                actions.replaceChildren();
                function addAction(label, target, extraClass) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'cdl-eft-review-btn cdl-eft-status-btn' + (extraClass ? ' ' + extraClass : '');
                    btn.setAttribute('data-request-id', pid);
                    btn.setAttribute('data-target-status', target);
                    btn.setAttribute('data-ajax', ajax);
                    btn.setAttribute('data-nonce', nonce);
                    btn.textContent = label;
                    actions.appendChild(btn);
                }
                if (status === 'open') {
                    addAction(labels.verify, 'verified', 'cdl-eft-status-btn--verify');
                    addAction(labels.reject, 'rejected', 'cdl-eft-status-btn--reject');
                } else {
                    addAction(labels.reopen, 'open', '');
                }
            }
            document.addEventListener('click', function(e){
                var self = e.target.closest('.cdl-eft-status-btn');
                if (!self) return;
                var pid    = self.getAttribute('data-request-id');
                var nonce  = self.getAttribute('data-nonce');
                var ajax   = self.getAttribute('data-ajax');
                var target = self.getAttribute('data-target-status');
                var badge  = document.getElementById('cdl-eft-badge-' + pid);
                if (!pid || !nonce || !ajax || !target || !badge) return;

                self.disabled = true;

                var fd = new FormData();
                fd.append('action', 'codela_eft_mark_reviewed');
                fd.append('request_id', pid);
                fd.append('target_status', target);
                fd.append('nonce', nonce);

                fetch(ajax, {method:'POST', body:fd})
                    .then(function(r){ return r.json(); })
                    .then(function(j){
                        if(!j.success){ self.disabled=false; return; }
                        badge.textContent = j.data.label;
                        badge.className   = 'cdl-eft-badge ' + j.data.class;
                        renderActions(pid, j.data.status, ajax, nonce);
                    })
                    .catch(function(){ self.disabled=false; });
            });
        })();<?php } )  ); ?>
        <?php
    }

    private function apply_eft_request_status_change( int $request_id, string $target_status ) {
        return $this->update_eft_request_status( $request_id, $target_status, 'canvas' );
    }

    public function handle_canvas_eft_request_status_action( array $node, string $event, array $payload ) : void {
        $request_id    = absint( $payload['eft']['request_id'] ?? ( $payload['eft']['id'] ?? 0 ) );
        $target_status = sanitize_key( (string) ( $node['target_status'] ?? '' ) );

        if ( $request_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'EFT request status action requires a linked EFT payload.', 'codela-commerce-toolkit' )
            );
            return;
        }

        if ( '' === $target_status ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'EFT request status action requires a target status.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_eft_request_status_change( $request_id, $target_status );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        $target_status = (string) $result;

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: 1: EFT request ID, 2: target status. */
                __( 'EFT request #%1$d status changed to %2$s.', 'codela-commerce-toolkit' ),
                $request_id,
                $target_status
            )
        );
    }

}
