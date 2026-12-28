<?php
namespace Codela\Modules\InvoicePdf;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'invoice-pdf';

    private const RECORD_META        = '_codela_official_invoice_pdf_record';
    private const LEGACY_URL_META    = '_codela_official_invoice_pdf';
    private const CLEANUP_META       = '_codela_official_invoice_pdf_cleanup_records';
    private const ARTIFACT_KIND      = 'invoice';
    private const MAX_PDF_BYTES      = 10485760; // 10 MiB.
    private const MIN_PDF_BYTES      = 256;

    /** @var \Codela\Includes\PrivatePdfArtifactStore|null */
    private $artifact_store = null;

    /** @var bool */
    private $temporary_cleanup_registered = false;

    /** @var array<string,string> */
    private $materialized_invoices = [];

    /** @var array<int,string> */
    private $held_order_locks = [];

    public function init() {
        add_action( 'wp_ajax_codela_save_official_invoice', [ $this, 'ajax_save_official_invoice' ] );
        add_action( 'wp_ajax_codela_upload_official_invoice', [ $this, 'ajax_upload_official_invoice' ] );
        add_action( 'wp_ajax_codela_delete_official_invoice', [ $this, 'ajax_delete_official_invoice' ] );
        add_action( 'wp_ajax_codela_migrate_official_invoice', [ $this, 'ajax_migrate_official_invoice' ] );
        add_action( 'admin_post_codela_invoice_pdf_download', [ $this, 'handle_admin_invoice_download' ] );
        add_action( 'admin_post_codela_invoice_pdf_customer', [ $this, 'handle_customer_invoice_download' ] );
        add_action( 'admin_post_nopriv_codela_invoice_pdf_customer', [ $this, 'handle_customer_invoice_download' ] );
        add_action( 'codela_canvas_action_finance_invoice_visibility', [ $this, 'handle_canvas_invoice_visibility_action' ], 10, 3 );
        add_action( 'codela_canvas_action_finance_official_invoice_link', [ $this, 'handle_canvas_official_invoice_link_action' ], 10, 5 );
        add_action( 'codela_canvas_action_finance_official_invoice_email_send_now', [ $this, 'handle_canvas_official_invoice_email_send_now_action' ], 10, 5 );

        if ( class_exists( 'WooCommerce' ) ) {
            add_action( 'add_meta_boxes', [ $this, 'add_order_meta_box' ] );
            
            // Register in unified order panel (Frontend).
            \Codela\Includes\OrderPanel::register_section(
                'invoice',
                static fn() => __( 'Invoice', 'codela-commerce-toolkit' ),
                '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>',
                30,
                [ $this, 'render_customer_invoice_link' ],
                false
            );
            add_action( 'woocommerce_email_before_order_table', [ $this, 'add_invoice_link_to_email' ], 20, 4 );
            add_filter( 'woocommerce_email_attachments', [ $this, 'filter_invoice_email_attachments' ], 20, 4 );
            add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_scripts' ] );
        }
    }

    public function enqueue_admin_scripts( $hook ) {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen ) {
            return;
        }

        $is_order_screen = (
            'shop_order' === (string) ( $screen->post_type ?? '' )
            || in_array( (string) ( $screen->id ?? '' ), [ 'shop_order', 'woocommerce_page_wc-orders' ], true )
        );

        if ( ! $is_order_screen ) {
            return;
        }

        // The private upload UI uses a multipart AJAX request and deliberately
        // does not load WordPress' public Media Library uploader.
    }

    protected function defaults(): array {
        return [
            'enabled'           => 1,
            'show_in_myaccount' => 1,
            'show_in_email'     => 1,
            'allowed_pdf_hosts' => '',
        ];
    }

    public function handle_save_settings(): void {
        // Explicit nonce check at handler entry (dispatcher also verifies — defense in depth).
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();

        $current = $this->get_settings();
        $new = [
            'enabled'           => array_key_exists( 'enabled', $_POST ) ? codela_checkbox_value( sanitize_text_field( wp_unslash( $_POST['enabled'] ?? '' ) ) ) : ( ! empty( $current['enabled'] ) ? 1 : 0 ),
            'show_in_myaccount' => codela_checkbox_value( sanitize_text_field( wp_unslash( $_POST['show_in_myaccount'] ?? '' ) ) ),
            'show_in_email'     => codela_checkbox_value( sanitize_text_field( wp_unslash( $_POST['show_in_email'] ?? '' ) ) ),
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via sanitize_allowed_pdf_hosts() (host allowlist parser).
            'allowed_pdf_hosts' => $this->sanitize_allowed_pdf_hosts( wp_unslash( $_POST['allowed_pdf_hosts'] ?? '' ) ),
        ];

        $this->save_settings( $new );
        $this->redirect_back( 'codela-invoice-pdf', [ 'updated' => '1' ] );
    }

    private function sanitize_allowed_pdf_hosts( $raw ) : string {
        if ( is_array( $raw ) ) {
            $raw = implode( "\n", $raw );
        }

        $hosts = [];
        foreach ( preg_split( '/[\r\n,]+/', (string) $raw ) ?: [] as $host ) {
            $host = trim( strtolower( $host ) );
            if ( '' === $host ) {
                continue;
            }

            if ( false !== strpos( $host, '://' ) ) {
                $parsed = wp_parse_url( $host, PHP_URL_HOST );
                $host   = is_string( $parsed ) ? strtolower( $parsed ) : '';
            }

            $host = ltrim( preg_replace( '/[^a-z0-9.\-*]/', '', $host ), '.' );
            if ( '' === $host ) {
                continue;
            }

            $hosts[ $host ] = $host;
        }

        return implode( "\n", array_values( $hosts ) );
    }

    private function is_invoice_host_allowed( string $host ) : bool {
        $settings = $this->get_settings();
        $hosts    = $this->sanitize_allowed_pdf_hosts( $settings['allowed_pdf_hosts'] ?? '' );

        if ( '' === $hosts ) {
            // Remote imports are an explicit trust decision. A blank allowlist
            // therefore disables them instead of silently trusting every host.
            return false;
        }

        $host = strtolower( trim( $host ) );
        foreach ( explode( "\n", $hosts ) as $allowed ) {
            $allowed = strtolower( trim( $allowed ) );
            if ( '' === $allowed ) {
                continue;
            }

            if ( 0 === strpos( $allowed, '*.' ) ) {
                $suffix = substr( $allowed, 1 );
                if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
                    return true;
                }
                continue;
            }

            if ( $host === $allowed ) {
                return true;
            }
        }

        return false;
    }

    private function sanitize_invoice_pdf_url( string $url ) : string {
        $url = trim( str_replace( [ "\r", "\n" ], '', $url ) );
        return '' === $url ? '' : esc_url_raw( $url );
    }

    private function validate_invoice_pdf_url( string $url, bool $allow_empty = false ) {
        $url = $this->sanitize_invoice_pdf_url( $url );

        if ( '' === $url ) {
            return $allow_empty ? true : new \WP_Error(
                'empty_invoice_pdf_url',
                __( 'Invoice PDF URL is required.', 'codela-commerce-toolkit' )
            );
        }

        if ( ! wp_http_validate_url( $url ) ) {
            return new \WP_Error(
                'invalid_invoice_pdf_url',
                __( 'Invoice PDF URL is not valid.', 'codela-commerce-toolkit' )
            );
        }

        $scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
        if ( 'https' !== $scheme ) {
            return new \WP_Error(
                'invoice_pdf_https_required',
                __( 'Invoice PDF URL must use HTTPS.', 'codela-commerce-toolkit' )
            );
        }

        $parts = wp_parse_url( $url );
        if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
            return new \WP_Error(
                'invoice_pdf_url_credentials_forbidden',
                __( 'Invoice PDF URLs cannot contain embedded credentials.', 'codela-commerce-toolkit' )
            );
        }

        $host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
        if ( '' === $host || ! $this->is_invoice_host_allowed( $host ) ) {
            return new \WP_Error(
                'invoice_pdf_host_not_allowed',
                __( 'Invoice PDF URL host is not allowed for this module.', 'codela-commerce-toolkit' )
            );
        }

        if ( function_exists( 'codela_is_safe_outbound_url' ) ) {
            $safe = codela_is_safe_outbound_url( $url );
            if ( is_wp_error( $safe ) ) {
                return new \WP_Error(
                    'invoice_pdf_url_unsafe',
                    __( 'Invoice PDF URL is not safe to fetch.', 'codela-commerce-toolkit' )
                );
            }
        }

        return true;
    }

    /**
     * @return \Codela\Includes\PrivatePdfArtifactStore|null
     */
    private function private_store() {
        if ( $this->artifact_store instanceof \Codela\Includes\PrivatePdfArtifactStore ) {
            return $this->artifact_store;
        }

        if ( ! class_exists( '\\Codela\\Includes\\PrivatePdfArtifactStore' ) ) {
            return null;
        }

        try {
            $this->artifact_store = new \Codela\Includes\PrivatePdfArtifactStore();
        } catch ( \Throwable $exception ) {
            $this->artifact_store = null;
        }

        return $this->artifact_store;
    }

    private function max_pdf_bytes(): int {
        $wordpress_limit = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : self::MAX_PDF_BYTES;
        if ( $wordpress_limit <= 0 ) {
            $wordpress_limit = self::MAX_PDF_BYTES;
        }

        return max(
            1,
            min(
                self::MAX_PDF_BYTES,
                $wordpress_limit,
                (int) apply_filters( 'codela_invoice_pdf_max_bytes', self::MAX_PDF_BYTES )
            )
        );
    }

    /** @return \WC_Order|\WP_Error */
    private function load_fresh_order( $order ) {
        $order_id = is_object( $order ) && method_exists( $order, 'get_id' )
            ? absint( $order->get_id() )
            : ( is_numeric( $order ) ? absint( $order ) : 0 );
        if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
            return new \WP_Error( 'invoice_pdf_order_invalid', __( 'The invoice order is invalid.', 'codela-commerce-toolkit' ) );
        }

        try {
            $fresh = wc_get_order( $order_id );
            if ( ! $fresh || ! method_exists( $fresh, 'read_meta_data' ) ) {
                throw new \RuntimeException( 'Order reload failed.' );
            }
            // This is a separate CRUD object, so forcing its metadata cannot
            // discard unsaved changes held by the caller's order instance.
            $fresh->read_meta_data( true );
        } catch ( \Throwable $exception ) {
            return new \WP_Error( 'invoice_pdf_order_reload_failed', __( 'The current invoice state could not be verified.', 'codela-commerce-toolkit' ) );
        }

        return $fresh;
    }

    private function get_invoice_meta_record( $order ): array {
        if ( ! $order || ! method_exists( $order, 'get_meta' ) ) {
            return [];
        }

        $record = $order->get_meta( self::RECORD_META, true );
        return is_array( $record ) ? $record : [];
    }

    private function get_invoice_deletion_tombstone( $order ): array {
        $record = $this->get_invoice_meta_record( $order );
        return 'deleting' === (string) ( $record['state'] ?? '' ) ? $record : [];
    }

    private function get_invoice_deleted_marker( $order ): array {
        $record = $this->get_invoice_meta_record( $order );
        return 'deleted' === (string) ( $record['state'] ?? '' ) ? $record : [];
    }

    private function get_invoice_record( $order ): array {
        $record = $this->get_invoice_meta_record( $order );
        return '' !== (string) ( $record['state'] ?? '' ) ? [] : $record;
    }

    private function get_legacy_invoice_url( $order ): string {
        if ( ! $order || ! method_exists( $order, 'get_meta' ) ) {
            return '';
        }

        return $this->sanitize_invoice_pdf_url( (string) $order->get_meta( self::LEGACY_URL_META, true ) );
    }

    private function order_lock_name( int $order_id ): string {
        // Keep the mutex inside the plugin's canonical option namespace so
        // uninstall cleanup and operational option audits cannot miss it.
        return 'codela_invoice_pdf_lock_' . absint( $order_id );
    }

    private function compare_and_delete_order_lock( string $lock_name, array $expected ): bool {
        global $wpdb;
        if ( ! isset( $wpdb->options ) ) {
            return false;
        }

        $deleted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Atomic compare-and-delete is required for safe stale-lock recovery.
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
                $lock_name,
                maybe_serialize( $expected )
            )
        );
        if ( 1 === (int) $deleted ) {
            wp_cache_delete( $lock_name, 'options' );
            return true;
        }
        return false;
    }

    /**
     * Serialize invoice mutations for one order. The option-table unique key is
     * the cross-process mutex; the in-memory token only makes nested calls safe.
     *
     * @return mixed|\WP_Error
     */
    private function with_order_lock( $order, callable $callback ) {
        if ( ! $order || ! method_exists( $order, 'get_id' ) ) {
            return new \WP_Error( 'invoice_pdf_order_invalid', __( 'The invoice order is invalid.', 'codela-commerce-toolkit' ) );
        }

        $order_id = absint( $order->get_id() );
        if ( isset( $this->held_order_locks[ $order_id ] ) ) {
            return $callback( $order );
        }

        $lock_name = $this->order_lock_name( $order_id );
        try {
            $token = bin2hex( random_bytes( 16 ) );
        } catch ( \Throwable $exception ) {
            $token = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'invoice-', true );
        }
        $ttl = max( 30, min( 300, (int) apply_filters( 'codela_invoice_pdf_order_lock_ttl', 120, $order_id ) ) );

        $acquired = false;
        for ( $attempt = 0; $attempt < 3; $attempt++ ) {
            $value = [
                'token'   => $token,
                'expires' => time() + $ttl,
            ];
            if ( add_option( $lock_name, $value, '', false ) ) {
                $acquired = true;
                break;
            }

            $existing = get_option( $lock_name, [] );
            if ( is_array( $existing ) && absint( $existing['expires'] ?? 0 ) < time() ) {
                if ( $this->compare_and_delete_order_lock( $lock_name, $existing ) ) {
                    continue;
                }
            }
            break;
        }

        if ( ! $acquired ) {
            return new \WP_Error( 'invoice_pdf_order_busy', __( 'Another invoice operation is in progress for this order. Please retry.', 'codela-commerce-toolkit' ) );
        }

        $this->held_order_locks[ $order_id ] = $token;
        try {
            $fresh = $this->load_fresh_order( $order_id );
            if ( is_wp_error( $fresh ) ) {
                return $fresh;
            }
            return $callback( $fresh );
        } finally {
            unset( $this->held_order_locks[ $order_id ] );
            $current = get_option( $lock_name, [] );
            if (
                is_array( $current )
                && is_string( $current['token'] ?? null )
                && hash_equals( (string) $current['token'], $token )
            ) {
                $this->compare_and_delete_order_lock( $lock_name, $current );
            }
        }
    }

    private function user_can_manage_order( $order ): bool {
        if ( ! $order || ! method_exists( $order, 'get_id' ) ) {
            return false;
        }

        $order_id       = absint( $order->get_id() );
        $can_manage     = current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
        $can_edit_order = current_user_can( 'edit_shop_orders' )
            || current_user_can( 'edit_others_shop_orders' )
            || current_user_can( 'edit_shop_order', $order_id )
            || current_user_can( 'edit_post', $order_id )
            || current_user_can( 'manage_options' );

        return (bool) apply_filters(
            'codela_invoice_pdf_user_can_manage_order',
            $can_manage && $can_edit_order,
            $order,
            get_current_user_id()
        );
    }

    private function current_request_can_access_order( $order ): bool {
        if ( ! $order || ! method_exists( $order, 'get_id' ) ) {
            return false;
        }
        if ( $this->user_can_manage_order( $order ) ) {
            return true;
        }

        $customer_id = absint( $order->get_customer_id() );
        if ( $customer_id > 0 && is_user_logged_in() && get_current_user_id() === $customer_id ) {
            return true;
        }

        $provided_key = '';
        if ( isset( $_REQUEST['key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Bearer order credential; endpoint nonce is checked separately.
            $provided_key = sanitize_text_field( wp_unslash( $_REQUEST['key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        } elseif ( isset( $_REQUEST['order_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $provided_key = sanitize_text_field( wp_unslash( $_REQUEST['order_key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        $order_key = (string) $order->get_order_key();
        return '' !== $provided_key && '' !== $order_key && hash_equals( $order_key, $provided_key );
    }

    private function nonce_action( string $purpose, int $order_id ): string {
        return 'codela_invoice_pdf_' . sanitize_key( $purpose ) . '_' . absint( $order_id );
    }

    private function admin_download_url( $order ): string {
        if ( ! $order || ! method_exists( $order, 'get_id' ) ) {
            return '';
        }

        $order_id = absint( $order->get_id() );
        return add_query_arg(
            '_wpnonce',
            wp_create_nonce( $this->nonce_action( 'admin_download', $order_id ) ),
            add_query_arg(
                [
                    'action'   => 'codela_invoice_pdf_download',
                    'order_id' => $order_id,
                ],
                admin_url( 'admin-post.php' )
            )
        );
    }

    private function customer_download_url( $order ): string {
        if ( ! $order || ! method_exists( $order, 'get_id' ) ) {
            return '';
        }

        $order_id = absint( $order->get_id() );
        $args     = [
            'action'   => 'codela_invoice_pdf_customer',
            'order_id' => $order_id,
        ];

        $customer_id = absint( $order->get_customer_id() );
        if ( ! is_user_logged_in() || 0 === $customer_id ) {
            $args['key'] = (string) $order->get_order_key();
        }

        return add_query_arg(
            '_wpnonce',
            wp_create_nonce( $this->nonce_action( 'customer_download', $order_id ) ),
            add_query_arg( $args, admin_url( 'admin-post.php' ) )
        );
    }

    /**
     * Perform inexpensive WordPress-side checks before the private store does
     * its authoritative validation and atomic commit.
     *
     * @return true|\WP_Error
     */
    private function validate_local_pdf_file( string $path, string $original_name, bool $require_uploaded_file = false ) {
        if (
            '' === $path
            || false !== strpos( $path, "\0" )
            || ! is_file( $path )
            || is_link( $path )
            || ! is_readable( $path )
        ) {
            return new \WP_Error( 'invoice_pdf_file_invalid', __( 'The selected PDF file is not readable.', 'codela-commerce-toolkit' ) );
        }

        if ( $require_uploaded_file && ! is_uploaded_file( $path ) ) {
            return new \WP_Error( 'invoice_pdf_upload_invalid', __( 'The uploaded PDF could not be verified.', 'codela-commerce-toolkit' ) );
        }

        $size = filesize( $path );
        if ( false === $size || $size < self::MIN_PDF_BYTES || $size > $this->max_pdf_bytes() ) {
            return new \WP_Error( 'invoice_pdf_size_invalid', __( 'Invoice PDF size is outside the allowed limit.', 'codela-commerce-toolkit' ) );
        }

        $original_name = sanitize_file_name( basename( $original_name ) );
        if ( 'pdf' !== strtolower( (string) pathinfo( $original_name, PATHINFO_EXTENSION ) ) ) {
            return new \WP_Error( 'invoice_pdf_extension_invalid', __( 'Only PDF files can be uploaded.', 'codela-commerce-toolkit' ) );
        }

        if ( function_exists( 'wp_check_filetype_and_ext' ) ) {
            $checked = wp_check_filetype_and_ext(
                $path,
                $original_name,
                [ 'pdf' => 'application/pdf' ]
            );
            if ( 'pdf' !== strtolower( (string) ( $checked['ext'] ?? '' ) ) || 'application/pdf' !== strtolower( (string) ( $checked['type'] ?? '' ) ) ) {
                return new \WP_Error( 'invoice_pdf_type_invalid', __( 'The uploaded file is not a valid PDF.', 'codela-commerce-toolkit' ) );
            }
        }

        if ( class_exists( '\\finfo' ) ) {
            $finfo = new \finfo( FILEINFO_MIME_TYPE );
            $mime  = strtolower( (string) $finfo->file( $path ) );
            if ( ! in_array( $mime, [ 'application/pdf', 'application/x-pdf' ], true ) ) {
                return new \WP_Error( 'invoice_pdf_mime_invalid', __( 'The uploaded file MIME type is not PDF.', 'codela-commerce-toolkit' ) );
            }
        }

        $handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Bounded signature validation of a local upload.
        if ( false === $handle ) {
            return new \WP_Error( 'invoice_pdf_open_failed', __( 'The uploaded PDF could not be opened.', 'codela-commerce-toolkit' ) );
        }
        $header = (string) fread( $handle, 5 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        $tail_size = min( 4096, (int) $size );
        fseek( $handle, -$tail_size, SEEK_END );
        $tail = (string) fread( $handle, $tail_size ); // phpcs:ignore WordPress.WP.AlternativeFunctions
        fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions

        if ( '%PDF-' !== $header || false === strpos( $tail, '%%EOF' ) ) {
            return new \WP_Error( 'invoice_pdf_structure_invalid', __( 'The uploaded PDF is incomplete or invalid.', 'codela-commerce-toolkit' ) );
        }

        return true;
    }

    /**
     * Read an already validated PHP upload without resolving its temporary
     * path again. Some Windows/FPM configurations allow the upload handle to
     * be read while realpath() cannot resolve C:\Windows\TEMP reliably.
     *
     * @return string|\WP_Error
     */
    private function read_bounded_uploaded_pdf( string $path ) {
        $limit  = $this->max_pdf_bytes();
        $handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Reads one verified PHP upload with a strict byte ceiling.
        if ( false === $handle ) {
            return new \WP_Error(
                'invoice_pdf_upload_read_failed',
                __( 'The temporary uploaded PDF could not be read. Please upload it again.', 'codela-commerce-toolkit' )
            );
        }

        $before = @fstat( $handle );
        $bytes  = @stream_get_contents( $handle, $limit + 1 );
        $after  = @fstat( $handle );
        @fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions

        if ( ! is_string( $bytes ) || strlen( $bytes ) < self::MIN_PDF_BYTES || strlen( $bytes ) > $limit ) {
            return new \WP_Error( 'invoice_pdf_size_invalid', __( 'Invoice PDF size is outside the allowed limit.', 'codela-commerce-toolkit' ) );
        }
        if (
            ! is_array( $before )
            || ! is_array( $after )
            || (int) ( $before['size'] ?? -1 ) !== (int) ( $after['size'] ?? -2 )
            || (int) ( $after['size'] ?? -1 ) !== strlen( $bytes )
        ) {
            return new \WP_Error(
                'invoice_pdf_upload_changed',
                __( 'The temporary uploaded PDF changed before it could be stored. Please upload it again.', 'codela-commerce-toolkit' )
            );
        }

        return $bytes;
    }

    /** @return true|\WP_Error */
    private function validate_pdf_bytes( string $bytes ) {
        $size = strlen( $bytes );
        if ( $size < self::MIN_PDF_BYTES || $size > $this->max_pdf_bytes() ) {
            return new \WP_Error( 'invoice_pdf_size_invalid', __( 'Invoice PDF size is outside the allowed limit.', 'codela-commerce-toolkit' ) );
        }
        if ( 0 !== strncmp( $bytes, '%PDF-', 5 ) || false === strpos( substr( $bytes, -4096 ), '%%EOF' ) ) {
            return new \WP_Error( 'invoice_pdf_structure_invalid', __( 'The PDF is incomplete or invalid.', 'codela-commerce-toolkit' ) );
        }

        if ( class_exists( '\\finfo' ) ) {
            try {
                $finfo = new \finfo( FILEINFO_MIME_TYPE );
                $mime  = strtolower( (string) $finfo->buffer( $bytes ) );
                if ( ! in_array( $mime, [ 'application/pdf', 'application/x-pdf' ], true ) ) {
                    return new \WP_Error( 'invoice_pdf_mime_invalid', __( 'The file MIME type is not PDF.', 'codela-commerce-toolkit' ) );
                }
            } catch ( \Throwable $exception ) {
                return new \WP_Error( 'invoice_pdf_mime_check_failed', __( 'The PDF MIME type could not be verified.', 'codela-commerce-toolkit' ) );
            }
        }

        return true;
    }

    private function clean_order_caches( int $order_id ): void {
        if ( function_exists( 'wc_delete_shop_order_transients' ) ) {
            wc_delete_shop_order_transients( $order_id );
        }
    }

    private function cleanup_record_key( array $record ): string {
        $artifact_id = sanitize_key( (string) ( $record['artifact_id'] ?? '' ) );
        if ( '' !== $artifact_id ) {
            return $artifact_id;
        }
        return hash( 'sha256', (string) wp_json_encode( $record ) );
    }

    private function get_cleanup_records( $order ): array {
        if ( ! $order || ! method_exists( $order, 'get_meta' ) ) {
            return [];
        }

        $stored = $order->get_meta( self::CLEANUP_META, true );
        if ( ! is_array( $stored ) ) {
            return [];
        }

        $records = [];
        foreach ( $stored as $record ) {
            if ( ! is_array( $record ) || empty( $record ) ) {
                continue;
            }
            $records[ $this->cleanup_record_key( $record ) ] = $record;
        }
        return $records;
    }

    private function queue_cleanup_record_in_memory( $order, array $record ): string {
        $records         = $this->get_cleanup_records( $order );
        $key             = $this->cleanup_record_key( $record );
        $records[ $key ] = $record;
        $order->update_meta_data( self::CLEANUP_META, array_values( $records ) );
        return $key;
    }

    private function remove_cleanup_record_in_memory( $order, string $key ): void {
        $records = $this->get_cleanup_records( $order );
        unset( $records[ $key ] );
        if ( empty( $records ) ) {
            $order->delete_meta_data( self::CLEANUP_META );
        } else {
            $order->update_meta_data( self::CLEANUP_META, array_values( $records ) );
        }
    }

    private function log_artifact_cleanup_failure( int $order_id, string $stage, $error ): void {
        if ( ! function_exists( 'codela_log' ) ) {
            return;
        }
        codela_log( 'invoice-pdf', 'invoice_pdf_artifact_cleanup_failed', $order_id, [
            'title'       => __( 'Private invoice artifact cleanup requires retry.', 'codela-commerce-toolkit' ),
            'stage'       => sanitize_key( $stage ),
            'error'       => is_wp_error( $error ) ? sanitize_key( (string) $error->get_error_code() ) : 'exception',
            'severity'    => 'warning',
            'category'    => 'privacy',
            'status'      => 'cleanup_pending',
            'object_type' => 'order',
        ] );
    }

    /** @return true|\WP_Error */
    private function retry_cleanup_records_unlocked( $order ) {
        $records = $this->get_cleanup_records( $order );
        if ( empty( $records ) ) {
            return true;
        }

        $store = $this->private_store();
        if ( ! $store ) {
            return new \WP_Error( 'invoice_pdf_cleanup_store_unavailable', __( 'Previous invoice artifact cleanup is still pending.', 'codela-commerce-toolkit' ) );
        }

        $remaining = [];
        $active    = $this->get_invoice_record( $order );
        $active_key = empty( $active ) ? '' : $this->cleanup_record_key( $active );
        foreach ( $records as $key => $record ) {
            if ( '' !== $active_key && hash_equals( $active_key, (string) $key ) ) {
                // A cleanup ledger can never authorize deleting the currently
                // authoritative invoice. The stale ledger entry is cleared.
                continue;
            }
            try {
                $deleted = $store->delete_artifact( absint( $order->get_id() ), self::ARTIFACT_KIND, $record );
            } catch ( \Throwable $exception ) {
                $deleted = new \WP_Error( 'invoice_pdf_cleanup_exception' );
            }
            if ( is_wp_error( $deleted ) ) {
                $remaining[ $key ] = $record;
                $this->log_artifact_cleanup_failure( absint( $order->get_id() ), 'ledger_retry', $deleted );
            }
        }

        if ( count( $remaining ) !== count( $records ) ) {
            if ( empty( $remaining ) ) {
                $order->delete_meta_data( self::CLEANUP_META );
            } else {
                $order->update_meta_data( self::CLEANUP_META, array_values( $remaining ) );
            }
            try {
                $saved = $order->save();
                if ( ! $saved ) {
                    throw new \RuntimeException( 'Cleanup ledger was not persisted.' );
                }
                $this->clean_order_caches( absint( $order->get_id() ) );
            } catch ( \Throwable $exception ) {
                return new \WP_Error( 'invoice_pdf_cleanup_ledger_save_failed', __( 'Invoice cleanup tracking could not be updated.', 'codela-commerce-toolkit' ) );
            }
        }

        return empty( $remaining )
            ? true
            : new \WP_Error( 'invoice_pdf_cleanup_backlog', __( 'Previous invoice artifact cleanup is still pending.', 'codela-commerce-toolkit' ) );
    }

    private function persist_failed_cleanup_record( int $order_id, array $record, string $stage ): void {
        $fresh = $this->load_fresh_order( $order_id );
        if ( is_wp_error( $fresh ) ) {
            $this->log_artifact_cleanup_failure( $order_id, $stage, $fresh );
            return;
        }

        $this->queue_cleanup_record_in_memory( $fresh, $record );
        try {
            $saved = $fresh->save();
            if ( ! $saved ) {
                throw new \RuntimeException( 'Cleanup ledger was not persisted.' );
            }
            $this->clean_order_caches( $order_id );
        } catch ( \Throwable $exception ) {
            $this->log_artifact_cleanup_failure( $order_id, $stage, new \WP_Error( 'invoice_pdf_cleanup_ledger_save_failed' ) );
        }
    }

    /**
     * Complete a previously tombstoned removal. Until both the artifact delete
     * and durable deleted-marker commit succeed, all read paths remain fail-closed.
     * Call only while holding this order's mutation lock.
     *
     * @return true|\WP_Error
     */
    private function finalize_invoice_deletion_unlocked( $order ) {
        $tombstone = $this->get_invoice_deletion_tombstone( $order );
        if ( empty( $tombstone ) ) {
            return true;
        }

        $artifact = isset( $tombstone['record'] ) && is_array( $tombstone['record'] ) ? $tombstone['record'] : [];
        $store    = $this->private_store();
        if ( ! $store ) {
            return new \WP_Error( 'invoice_pdf_cleanup_pending', __( 'Invoice access was revoked, but protected-file cleanup is still pending.', 'codela-commerce-toolkit' ) );
        }

        if ( ! empty( $artifact ) ) {
            try {
                $deleted = $store->delete_artifact( absint( $order->get_id() ), self::ARTIFACT_KIND, $artifact );
            } catch ( \Throwable $exception ) {
                $deleted = new \WP_Error( 'invoice_pdf_cleanup_exception' );
            }
            if ( is_wp_error( $deleted ) ) {
                $this->log_artifact_cleanup_failure( absint( $order->get_id() ), 'delete_exact', $deleted );
            }
        }

        // Always purge the order/purpose directory. This collects any older
        // replacement or rollback artifacts recorded in the cleanup ledger.
        try {
            $purged = $store->delete_order_artifacts( absint( $order->get_id() ), self::ARTIFACT_KIND );
        } catch ( \Throwable $exception ) {
            $purged = new \WP_Error( 'invoice_pdf_cleanup_exception' );
        }
        if ( is_wp_error( $purged ) ) {
            $this->log_artifact_cleanup_failure( absint( $order->get_id() ), 'delete_directory', $purged );
            return new \WP_Error( 'invoice_pdf_cleanup_pending', __( 'Invoice access was revoked, but protected-file cleanup is still pending.', 'codela-commerce-toolkit' ) );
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
                throw new \RuntimeException( 'Invoice deletion tombstone was not finalized.' );
            }
            $this->clean_order_caches( absint( $order->get_id() ) );
        } catch ( \Throwable $exception ) {
            return new \WP_Error( 'invoice_pdf_cleanup_pending', __( 'Invoice access was revoked, but cleanup finalization is still pending.', 'codela-commerce-toolkit' ) );
        }

        return true;
    }

    /** @return true|\WP_Error */
    private function prepare_invoice_write_unlocked( $order, string $source ) {
        if ( ! empty( $this->get_invoice_deletion_tombstone( $order ) ) ) {
            $finalized = $this->finalize_invoice_deletion_unlocked( $order );
            if ( is_wp_error( $finalized ) ) {
                return $finalized;
            }
        }

        $cleanup = $this->retry_cleanup_records_unlocked( $order );
        if ( is_wp_error( $cleanup ) ) {
            $this->log_artifact_cleanup_failure( absint( $order->get_id() ), 'pre_write_retry', $cleanup );
        }

        if ( 'legacy_import' === $source && ! empty( $this->get_invoice_deleted_marker( $order ) ) ) {
            return new \WP_Error( 'invoice_pdf_legacy_retired', __( 'The legacy invoice link was retired and cannot restore a deleted invoice.', 'codela-commerce-toolkit' ) );
        }
        return true;
    }

    /**
     * Atomically make a newly stored manifest authoritative, then retire the
     * prior artifact. Call only while holding this order's mutation lock.
     *
     * @return array|\WP_Error
     */
    private function commit_invoice_record_unlocked( $order, array $new_record, string $note ) {
        $store      = $this->private_store();
        $order_id   = absint( $order->get_id() );
        $old_record = $this->get_invoice_record( $order );
        if ( ! $store ) {
            return new \WP_Error( 'invoice_pdf_store_unavailable', __( 'Private invoice storage is unavailable.', 'codela-commerce-toolkit' ) );
        }

        $cleanup_key = '';
        if ( ! empty( $old_record ) && $old_record !== $new_record ) {
            // Persist the old manifest as cleanup work in the same commit that
            // makes the replacement authoritative. A crash can then be retried.
            $cleanup_key = $this->queue_cleanup_record_in_memory( $order, $old_record );
        }

        $save_failure = null;
        try {
            $order->update_meta_data( self::RECORD_META, $new_record );
            $order->delete_meta_data( self::LEGACY_URL_META );
            $saved = $order->save();
            if ( ! $saved ) {
                throw new \RuntimeException( 'Invoice record was not persisted.' );
            }
            $this->clean_order_caches( $order_id );
        } catch ( \Throwable $exception ) {
            $save_failure = $exception;
        }

        // A third-party after-save hook may throw after WooCommerce has already
        // committed the order. Verify the durable record before deciding that
        // deleting the new artifact is a safe rollback.
        $persisted = $this->load_fresh_order( $order_id );
        if ( ! is_wp_error( $persisted ) ) {
            $persisted_record = $this->get_invoice_record( $persisted );
            $persisted_key    = empty( $persisted_record ) ? '' : $this->cleanup_record_key( $persisted_record );
            $new_key          = $this->cleanup_record_key( $new_record );
            if ( '' !== $persisted_key && hash_equals( $new_key, $persisted_key ) ) {
                $order        = $persisted;
                $save_failure = null;
            } elseif ( null === $save_failure ) {
                $save_failure = new \RuntimeException( 'Invoice record read-back did not match the committed artifact.' );
            }
        } elseif ( null === $save_failure ) {
            $save_failure = new \RuntimeException( 'Invoice record read-back failed.' );
        }

        if ( null !== $save_failure ) {
            if ( is_wp_error( $persisted ) ) {
                // The durable state is unknown, so preserve the ciphertext and
                // queue a guarded retry. The retry refuses to delete whichever
                // manifest is authoritative once the order can be read again.
                $this->persist_failed_cleanup_record( $order_id, $new_record, 'commit_state_unknown' );
                $this->log_artifact_cleanup_failure( $order_id, 'commit_state_unknown', $persisted );
                return new \WP_Error( 'invoice_pdf_order_save_failed', __( 'The invoice record could not be verified on the order.', 'codela-commerce-toolkit' ) );
            }

            try {
                $rolled_back = $store->delete_artifact( $order_id, self::ARTIFACT_KIND, $new_record );
            } catch ( \Throwable $cleanup_exception ) {
                $rolled_back = new \WP_Error( 'invoice_pdf_cleanup_exception' );
            }
            if ( is_wp_error( $rolled_back ) ) {
                $this->persist_failed_cleanup_record( $order_id, $new_record, 'commit_rollback' );
                $this->log_artifact_cleanup_failure( $order_id, 'commit_rollback', $rolled_back );
            }
            return new \WP_Error( 'invoice_pdf_order_save_failed', __( 'The invoice record could not be saved on the order.', 'codela-commerce-toolkit' ) );
        }

        if ( '' !== $cleanup_key ) {
            try {
                $retired = $store->delete_artifact( $order_id, self::ARTIFACT_KIND, $old_record );
            } catch ( \Throwable $cleanup_exception ) {
                $retired = new \WP_Error( 'invoice_pdf_cleanup_exception' );
            }

            if ( is_wp_error( $retired ) ) {
                // The first commit already persisted the cleanup ledger.
                $this->log_artifact_cleanup_failure( $order_id, 'replacement_retire', $retired );
            } else {
                $this->remove_cleanup_record_in_memory( $order, $cleanup_key );
                try {
                    $ledger_saved = $order->save();
                    if ( ! $ledger_saved ) {
                        throw new \RuntimeException( 'Cleanup ledger was not updated.' );
                    }
                    $this->clean_order_caches( $order_id );
                } catch ( \Throwable $cleanup_exception ) {
                    // A stale ledger entry is safe and idempotent: the next
                    // retry sees the artifact as already absent, then clears it.
                    $this->log_artifact_cleanup_failure( $order_id, 'replacement_ledger_clear', new \WP_Error( 'invoice_pdf_cleanup_ledger_save_failed' ) );
                }
            }
        }

        if ( '' !== $note ) {
            $order->add_order_note( $note );
        }

        return $new_record;
    }

    /* The store app (includes/store-app-bill.php): the same file, the same rules, without wp-admin's form. */

    /** When the invoice of this order was put in and where the shop opens it; null without one. */
    public function app_invoice( $order ): ?array {
        $record = $this->resolve_invoice_record( $order );
        if ( is_wp_error( $record ) || ! $this->user_can_manage_order( $order ) ) {
            return null;
        }
        return [ 'at' => (int) strtotime( (string) ( $record['created_at'] ?? $record['stored_at'] ?? '' ) ), 'url' => $this->admin_download_url( $order ) ];
    }

    /** Does the buyer find it on the order page? */
    public function app_shown(): bool {
        $settings = $this->get_settings();
        return ! empty( $settings['enabled'] ) && ! empty( $settings['show_in_myaccount'] );
    }

    /** @return array|\WP_Error */
    public function app_store( $order, string $path, string $name, string $source = 'admin_upload' ) {
        return $this->user_can_manage_order( $order )
            /* translators: %s: administrator display name. */
            ? $this->store_and_commit_file( $order, $path, $name, $source, get_current_user_id(), sprintf( __( 'Invoice PDF was stored privately by %s.', 'codela-commerce-toolkit' ), $this->current_actor_label() ) )
            : new \WP_Error( 'invoice_pdf_forbidden', '' );
    }

    /**
     * The PDF that the shop's invoice firm has made (StoreAppBiller). Often it comes when nobody is signed in,
     * so the right to it was checked when the invoice was asked for; there is no door from outside to here.
     *
     * @return array|\WP_Error
     */
    public function app_receive( $order, string $bytes, string $name ) {
        return $this->store_and_commit_bytes( $order, $bytes, $name, 'invoice_firm', 0, __( 'Invoice PDF came from the invoice firm.', 'codela-commerce-toolkit' ) );
    }

    /**
     * The file itself, for the marketplace that hands it to its buyer (StoreAppMarket). It goes there in the
     * background, when nobody is signed in; there is no door from outside to here.
     *
     * @return string|\WP_Error
     */
    public function app_bytes( $order ) {
        return $this->read_invoice_bytes( $order );
    }

    /** @return array|\WP_Error */
    public function app_remove( $order ) {
        return $this->user_can_manage_order( $order ) ? $this->delete_invoice_for_order( $order ) : new \WP_Error( 'invoice_pdf_forbidden', '' );
    }

    /** @return true|\WP_Error */
    public function app_send( $order ) {
        return $this->user_can_manage_order( $order ) ? $this->send_official_invoice_email_now( (int) $order->get_id(), false ) : new \WP_Error( 'invoice_pdf_forbidden', '' );
    }

    /** @return array|\WP_Error */
    private function store_and_commit_file( $order, string $path, string $original_name, string $source, int $created_by, string $note ) {
        $validated = $this->validate_local_pdf_file( $path, $original_name, 'admin_upload' === $source );
        if ( is_wp_error( $validated ) ) {
            return $validated;
        }

        if ( 'admin_upload' === $source ) {
            $bytes = $this->read_bounded_uploaded_pdf( $path );
            if ( is_wp_error( $bytes ) ) {
                return $bytes;
            }

            // PHP already authenticated this as an HTTP upload above. Pass
            // verified, bounded bytes to the encrypted store so it never has
            // to realpath/reopen a platform-specific temporary upload path.
            return $this->store_and_commit_bytes(
                $order,
                $bytes,
                $original_name,
                $source,
                $created_by,
                $note
            );
        }

        return $this->with_order_lock( $order, function( $locked_order ) use ( $path, $original_name, $source, $created_by, $note ) {
            $ready = $this->prepare_invoice_write_unlocked( $locked_order, $source );
            if ( is_wp_error( $ready ) ) {
                return $ready;
            }
            if ( 'legacy_import' === $source ) {
                $existing = $this->get_invoice_record( $locked_order );
                if ( ! empty( $existing ) ) {
                    return $existing;
                }
            }

            $store = $this->private_store();
            if ( ! $store ) {
                return new \WP_Error( 'invoice_pdf_store_unavailable', __( 'Private invoice storage is unavailable.', 'codela-commerce-toolkit' ) );
            }
            try {
                $new_record = $store->store_file(
                    absint( $locked_order->get_id() ),
                    self::ARTIFACT_KIND,
                    $path,
                    sanitize_file_name( basename( $original_name ) ),
                    sanitize_key( $source ),
                    absint( $created_by )
                );
            } catch ( \Throwable $exception ) {
                return new \WP_Error( 'invoice_pdf_store_failed', __( 'Invoice PDF could not be saved to private storage.', 'codela-commerce-toolkit' ) );
            }

            if ( is_wp_error( $new_record ) ) {
                return $new_record;
            }
            if ( ! is_array( $new_record ) || empty( $new_record ) ) {
                return new \WP_Error( 'invoice_pdf_manifest_invalid', __( 'Private storage returned an invalid invoice record.', 'codela-commerce-toolkit' ) );
            }

            return $this->commit_invoice_record_unlocked( $locked_order, $new_record, $note );
        } );
    }

    /** @return array|\WP_Error */
    private function store_and_commit_bytes( $order, string $bytes, string $original_name, string $source, int $created_by, string $note ) {
        $validated = $this->validate_pdf_bytes( $bytes );
        if ( is_wp_error( $validated ) ) {
            return $validated;
        }

        return $this->with_order_lock( $order, function( $locked_order ) use ( $bytes, $original_name, $source, $created_by, $note ) {
            $ready = $this->prepare_invoice_write_unlocked( $locked_order, $source );
            if ( is_wp_error( $ready ) ) {
                return $ready;
            }
            if ( 'legacy_import' === $source ) {
                $existing = $this->get_invoice_record( $locked_order );
                if ( ! empty( $existing ) ) {
                    return $existing;
                }
            }

            $store = $this->private_store();
            if ( ! $store || ! method_exists( $store, 'store_bytes' ) ) {
                return new \WP_Error( 'invoice_pdf_store_unavailable', __( 'Private invoice storage is unavailable.', 'codela-commerce-toolkit' ) );
            }
            try {
                $new_record = $store->store_bytes(
                    absint( $locked_order->get_id() ),
                    self::ARTIFACT_KIND,
                    $bytes,
                    sanitize_file_name( basename( $original_name ) ),
                    sanitize_key( $source ),
                    absint( $created_by )
                );
            } catch ( \Throwable $exception ) {
                return new \WP_Error( 'invoice_pdf_store_failed', __( 'Invoice PDF could not be saved to private storage.', 'codela-commerce-toolkit' ) );
            }

            if ( is_wp_error( $new_record ) ) {
                return $new_record;
            }
            if ( ! is_array( $new_record ) || empty( $new_record ) ) {
                return new \WP_Error( 'invoice_pdf_manifest_invalid', __( 'Private storage returned an invalid invoice record.', 'codela-commerce-toolkit' ) );
            }

            return $this->commit_invoice_record_unlocked( $locked_order, $new_record, $note );
        } );
    }

    /**
     * @return array|\WP_Error
     */
    private function import_remote_invoice( $order, string $url, string $source, int $created_by ) {
        return $this->with_order_lock( $order, function( $locked_order ) use ( $url, $source, $created_by ) {
        $ready = $this->prepare_invoice_write_unlocked( $locked_order, $source );
        if ( is_wp_error( $ready ) ) {
            return $ready;
        }
        if ( 'legacy_import' === $source ) {
            $existing = $this->get_invoice_record( $locked_order );
            if ( ! empty( $existing ) ) {
                return $existing;
            }
        }

        $url_policy = $this->validate_invoice_pdf_url( $url );
        if ( is_wp_error( $url_policy ) ) {
            return $url_policy;
        }

        if ( ! function_exists( 'wp_safe_remote_get' ) ) {
            return new \WP_Error( 'invoice_pdf_remote_unavailable', __( 'Remote invoice import is unavailable.', 'codela-commerce-toolkit' ) );
        }

        $response = wp_safe_remote_get(
            $url,
            [
                'timeout'             => 20,
                'redirection'         => 0,
                'limit_response_size' => $this->max_pdf_bytes() + 1,
                'reject_unsafe_urls'  => true,
                'decompress'          => false,
                'headers'             => [
                    'Accept'          => 'application/pdf',
                    'Accept-Encoding' => 'identity',
                ],
            ]
        );

        if ( is_wp_error( $response ) ) {
            return new \WP_Error( 'invoice_pdf_remote_failed', __( 'Invoice PDF could not be downloaded from the approved host.', 'codela-commerce-toolkit' ) );
        }

        $code            = (int) wp_remote_retrieve_response_code( $response );
        $type            = strtolower( trim( (string) wp_remote_retrieve_header( $response, 'content-type' ) ) );
        $encoding        = strtolower( trim( (string) wp_remote_retrieve_header( $response, 'content-encoding' ) ) );
        $content_length  = trim( (string) wp_remote_retrieve_header( $response, 'content-length' ) );
        $reported_length = preg_match( '/^\d+$/D', $content_length ) ? (int) $content_length : 0;
        if (
            $code < 200
            || $code >= 300
            || ( '' !== $type && false === strpos( $type, 'application/pdf' ) )
            || ( '' !== $encoding && 'identity' !== $encoding )
            || $reported_length > $this->max_pdf_bytes()
        ) {
            return new \WP_Error( 'invoice_pdf_remote_response_invalid', __( 'The approved URL did not return a PDF file.', 'codela-commerce-toolkit' ) );
        }

        $bytes = wp_remote_retrieve_body( $response );
        if ( ! is_string( $bytes ) || strlen( $bytes ) > $this->max_pdf_bytes() ) {
            return new \WP_Error( 'invoice_pdf_remote_size_invalid', __( 'The remote invoice PDF exceeds the allowed limit.', 'codela-commerce-toolkit' ) );
        }
        if ( $reported_length > 0 && strlen( $bytes ) !== $reported_length ) {
            return new \WP_Error( 'invoice_pdf_remote_incomplete', __( 'The remote invoice PDF was not downloaded completely.', 'codela-commerce-toolkit' ) );
        }

        $remote_name = sanitize_file_name( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
        if ( 'pdf' !== strtolower( (string) pathinfo( $remote_name, PATHINFO_EXTENSION ) ) ) {
            $remote_name = 'invoice.pdf';
        }

        return $this->store_and_commit_bytes(
            $locked_order,
            $bytes,
            $remote_name,
            $source,
            $created_by,
            'legacy_import' === $source
                ? __( 'Legacy invoice PDF was migrated to private storage.', 'codela-commerce-toolkit' )
                : __( 'Invoice PDF was imported into private storage.', 'codela-commerce-toolkit' )
        );
        } );
    }

    /**
     * @return array|\WP_Error
     */
    private function migrate_legacy_invoice( $order ) {
        return $this->with_order_lock( $order, function( $locked_order ) {
            $migration_actor = $this->user_can_manage_order( $locked_order ) ? get_current_user_id() : 0;
            if ( ! empty( $this->get_invoice_deletion_tombstone( $locked_order ) ) || ! empty( $this->get_invoice_deleted_marker( $locked_order ) ) ) {
                return new \WP_Error( 'invoice_pdf_legacy_retired', __( 'The legacy invoice cannot restore an invoice that was removed.', 'codela-commerce-toolkit' ) );
            }

            $existing = $this->get_invoice_record( $locked_order );
            if ( ! empty( $existing ) ) {
                return $existing;
            }

            $legacy_url = $this->get_legacy_invoice_url( $locked_order );
            if ( '' === $legacy_url ) {
                return new \WP_Error( 'invoice_pdf_legacy_missing', __( 'No legacy invoice PDF is available to migrate.', 'codela-commerce-toolkit' ) );
            }

            if ( function_exists( 'attachment_url_to_postid' ) && function_exists( 'get_attached_file' ) ) {
                $attachment_id = absint( attachment_url_to_postid( $legacy_url ) );
                $local_path    = $attachment_id > 0 ? (string) get_attached_file( $attachment_id ) : '';
                if ( '' !== $local_path ) {
                    $uploads      = wp_upload_dir();
                    $uploads_root = empty( $uploads['basedir'] ) ? false : realpath( (string) $uploads['basedir'] );
                    $real_local   = realpath( $local_path );
                    $root_prefix  = false !== $uploads_root ? rtrim( wp_normalize_path( $uploads_root ), '/' ) . '/' : '';
                    $normalized   = false !== $real_local ? wp_normalize_path( $real_local ) : '';
                    if ( '' === $root_prefix || '' === $normalized ) {
                        return new \WP_Error( 'invoice_pdf_legacy_path_invalid', __( 'The legacy invoice attachment path is invalid.', 'codela-commerce-toolkit' ) );
                    }
                    if ( '\\' === DIRECTORY_SEPARATOR ) {
                        $root_prefix = strtolower( $root_prefix );
                        $normalized  = strtolower( $normalized );
                    }
                    if ( 0 !== strpos( $normalized, $root_prefix ) ) {
                        return new \WP_Error( 'invoice_pdf_legacy_path_outside_uploads', __( 'The legacy invoice attachment is outside WordPress uploads.', 'codela-commerce-toolkit' ) );
                    }

                    $local_name = sanitize_file_name( (string) get_the_title( $attachment_id ) );
                    if ( 'pdf' !== strtolower( (string) pathinfo( $local_name, PATHINFO_EXTENSION ) ) ) {
                        $local_name = ( '' !== $local_name ? $local_name : 'invoice' ) . '.pdf';
                    }
                    $record = $this->store_and_commit_file(
                        $locked_order,
                        $local_path,
                        $local_name,
                        'legacy_import',
                        $migration_actor,
                        __( 'Legacy invoice PDF was migrated to private storage.', 'codela-commerce-toolkit' )
                    );
                    if ( ! is_wp_error( $record ) ) {
                        $locked_order->add_order_note( __( 'Security notice: the original Media Library attachment may remain publicly reachable. Review and remove it if it is not used elsewhere.', 'codela-commerce-toolkit' ) );
                        if ( function_exists( 'codela_log' ) ) {
                            codela_log( 'invoice-pdf', 'legacy_public_attachment_retained', absint( $locked_order->get_id() ), [
                                'title'       => __( 'Legacy public invoice attachment requires review.', 'codela-commerce-toolkit' ),
                                'severity'    => 'warning',
                                'category'    => 'finance',
                                'status'      => 'review_required',
                                'object_type' => 'order',
                            ] );
                        }
                    }
                    return $record;
                }
            }

            return $this->import_remote_invoice(
                $locked_order,
                $legacy_url,
                'legacy_import',
                $migration_actor
            );
        } );
    }

    /**
     * Canonical-only resolution. Legacy URLs are never returned or imported by
     * a read path; only the explicit administrator migration action may use one.
     *
     * @return array|\WP_Error
     */
    private function resolve_invoice_record( $order ) {
        $fresh = $this->load_fresh_order( $order );
        if ( is_wp_error( $fresh ) ) {
            return $fresh;
        }
        $order = $fresh;
        if ( ! empty( $this->get_invoice_deletion_tombstone( $order ) ) ) {
            return new \WP_Error( 'invoice_pdf_deleting', __( 'Invoice access has been revoked and protected-file cleanup is pending.', 'codela-commerce-toolkit' ) );
        }
        if ( ! empty( $this->get_invoice_deleted_marker( $order ) ) ) {
            return new \WP_Error( 'invoice_pdf_deleted', __( 'No private invoice PDF is available for this order.', 'codela-commerce-toolkit' ) );
        }

        $record = $this->get_invoice_record( $order );
        if ( ! empty( $record ) ) {
            return $record;
        }

        return new \WP_Error( 'invoice_pdf_record_missing', __( 'No private invoice PDF is available for this order.', 'codela-commerce-toolkit' ) );
    }

    /**
     * @return string|\WP_Error
     */
    private function read_invoice_bytes( $order ) {
        $record = $this->resolve_invoice_record( $order );
        if ( is_wp_error( $record ) ) {
            return $record;
        }

        $store = $this->private_store();
        if ( ! $store ) {
            return new \WP_Error( 'invoice_pdf_store_unavailable', __( 'Private invoice storage is unavailable.', 'codela-commerce-toolkit' ) );
        }

        try {
            $bytes = $store->read_bytes( absint( $order->get_id() ), self::ARTIFACT_KIND, $record );
        } catch ( \Throwable $exception ) {
            return new \WP_Error( 'invoice_pdf_read_failed', __( 'Invoice PDF failed its integrity check.', 'codela-commerce-toolkit' ) );
        }

        if ( is_wp_error( $bytes ) ) {
            return $bytes;
        }
        if ( ! is_string( $bytes ) || strlen( $bytes ) < self::MIN_PDF_BYTES || strlen( $bytes ) > self::MAX_PDF_BYTES ) {
            return new \WP_Error( 'invoice_pdf_bytes_invalid', __( 'Invoice PDF failed its integrity check.', 'codela-commerce-toolkit' ) );
        }

        return $bytes;
    }

    /**
     * @return string|\WP_Error
     */
    private function materialize_invoice( $order ) {
        $record = $this->resolve_invoice_record( $order );
        if ( is_wp_error( $record ) ) {
            return $record;
        }

        $cache_key = absint( $order->get_id() ) . ':' . sanitize_key( (string) ( $record['artifact_id'] ?? $record['sha256'] ?? '' ) );
        if ( isset( $this->materialized_invoices[ $cache_key ] ) ) {
            $cached = $this->materialized_invoices[ $cache_key ];
            if ( is_string( $cached ) && is_file( $cached ) && is_readable( $cached ) ) {
                return $cached;
            }
            unset( $this->materialized_invoices[ $cache_key ] );
        }

        $store = $this->private_store();
        if ( ! $store ) {
            return new \WP_Error( 'invoice_pdf_store_unavailable', __( 'Private invoice storage is unavailable.', 'codela-commerce-toolkit' ) );
        }

        $filename = sanitize_file_name( 'invoice-order-' . $order->get_order_number() . '.pdf' );
        try {
            $path = $store->materialize( absint( $order->get_id() ), self::ARTIFACT_KIND, $record, $filename );
        } catch ( \Throwable $exception ) {
            return new \WP_Error( 'invoice_pdf_materialize_failed', __( 'Invoice PDF could not be prepared.', 'codela-commerce-toolkit' ) );
        }

        if ( is_wp_error( $path ) ) {
            return $path;
        }
        if ( ! is_string( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
            return new \WP_Error( 'invoice_pdf_materialized_file_invalid', __( 'Invoice PDF could not be prepared.', 'codela-commerce-toolkit' ) );
        }

        $this->materialized_invoices[ $cache_key ] = $path;
        $this->register_temporary_cleanup();
        return $path;
    }

    private function register_temporary_cleanup(): void {
        if ( $this->temporary_cleanup_registered ) {
            return;
        }
        $this->temporary_cleanup_registered = true;
        add_action( 'shutdown', [ $this, 'cleanup_invoice_temporary_files' ], 999 );
    }

    public function cleanup_invoice_temporary_files(): void {
        $this->materialized_invoices = [];
        $store = $this->private_store();
        if ( ! $store ) {
            return;
        }
        try {
            $store->cleanup_temporary_files();
        } catch ( \Throwable $exception ) {
            // Temporary cleanup is best effort and must never break mail output.
        }
    }

    private function mask_identifier( string $value ) : string {
        // Delegates to the central masking service so identity/tax numbers are
        // masked uniformly across the plugin (P0.3). Falls back to a local
        // implementation only if helpers are somehow unavailable.
        if ( function_exists( 'codela_mask_identifier' ) ) {
            return codela_mask_identifier( $value );
        }

        $value = trim( $value );
        if ( '' === $value ) {
            return '';
        }

        $digits = preg_replace( '/\D+/', '', $value );
        if ( '' !== $digits ) {
            return str_repeat( '*', max( 3, strlen( $digits ) - 4 ) ) . substr( $digits, -4 );
        }

        return str_repeat( '*', max( 3, strlen( $value ) - 4 ) ) . substr( $value, -4 );
    }

    private function current_actor_label() : string {
        $user = wp_get_current_user();
        if ( $user && $user->exists() ) {
            return $user->display_name ?: $user->user_login;
        }

        return __( 'system', 'codela-commerce-toolkit' );
    }

    private function apply_canvas_invoice_visibility( string $target_channel, string $target_state ) {
        $target_channel = sanitize_key( $target_channel );
        $target_state   = sanitize_key( $target_state );

        $field_map = [
            'myaccount' => 'show_in_myaccount',
            'email'     => 'show_in_email',
        ];

        if ( ! isset( $field_map[ $target_channel ] ) || ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error(
                'invalid_invoice_visibility_action',
                __( 'Invoice visibility action requires a valid channel and target state.', 'codela-commerce-toolkit' )
            );
        }

        $settings                         = $this->get_settings();
        $settings[ $field_map[ $target_channel ] ] = $target_state === 'active' ? 1 : 0;
        $this->save_settings( $settings );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'invoice-pdf', 'canvas_invoice_visibility_changed', 0, [
                'title'    => sprintf(
                    /* translators: 1: invoice channel, 2: target state. */
                    __( 'Invoice visibility for %1$s changed to %2$s by canvas automation.', 'codela-commerce-toolkit' ),
                    $target_channel,
                    $target_state
                ),
                'severity' => 'success',
                'category' => 'finance',
                'status'   => 'updated',
            ] );
        }

        return true;
    }

    public function handle_canvas_invoice_visibility_action( array $node, string $event, array $payload ) : void {
        $target_channel = sanitize_key( (string) ( $node['target_channel'] ?? '' ) );
        $target_state   = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_channel || '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Invoice visibility action requires both a delivery channel and target state.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_invoice_visibility( $target_channel, $target_state );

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
                /* translators: 1: invoice channel, 2: target state. */
                __( 'Invoice visibility for %1$s changed to %2$s.', 'codela-commerce-toolkit' ),
                $target_channel,
                $target_state
            )
        );
    }

    private function apply_canvas_official_invoice_link( int $order_id, string $invoice_pdf_url ) {
        $invoice_pdf_url = $this->sanitize_invoice_pdf_url( $invoice_pdf_url );

        if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
            return new \WP_Error(
                'invalid_invoice_order',
                __( 'Invoice PDF link action requires a valid order.', 'codela-commerce-toolkit' )
            );
        }

        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            return new \WP_Error(
                'missing_invoice_order',
                __( 'The linked order for the invoice PDF link action could not be found.', 'codela-commerce-toolkit' )
            );
        }

        $imported = $this->import_remote_invoice( $order, $invoice_pdf_url, 'remote_import', 0 );
        if ( is_wp_error( $imported ) ) {
            return $imported;
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'invoice-pdf', 'canvas_official_invoice_imported', $order_id, [
                'title'      => __( 'Invoice PDF imported by canvas automation.', 'codela-commerce-toolkit' ),
                'message'    => sprintf(
                    /* translators: %d: order ID. */
                    __( 'Order #%d invoice PDF was imported into private storage.', 'codela-commerce-toolkit' ),
                    $order_id
                ),
                'severity'   => 'success',
                'category'   => 'finance',
                'status'     => 'updated',
                'object_type'=> 'order',
            ] );
        }

        return true;
    }

    public function handle_canvas_official_invoice_link_action( array $node, string $event, array $payload ) : void {
        $order_id        = absint( $payload['order']['id'] ?? 0 );
        $invoice_pdf_url = (string) ( $node['invoice_pdf_url'] ?? '' );

        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Invoice PDF link action requires a linked order payload.', 'codela-commerce-toolkit' )
            );
            return;
        }

        if ( '' === trim( $invoice_pdf_url ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Invoice PDF link action requires a PDF URL.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_official_invoice_link( $order_id, $invoice_pdf_url );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
                sprintf(
                    /* translators: %d: order ID. */
                    __( 'Invoice PDF imported for order #%d.', 'codela-commerce-toolkit' ),
                    $order_id
                )
        );
    }


    private function send_official_invoice_email_now( int $order_id, bool $automatic = true ) {
        if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
            return new \WP_Error(
                'invalid_invoice_email_order',
                __( 'Invoice PDF email action requires a valid order.', 'codela-commerce-toolkit' )
            );
        }

        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            return new \WP_Error(
                'missing_invoice_email_order',
                __( 'The linked order for the invoice PDF email action could not be found.', 'codela-commerce-toolkit' )
            );
        }

        $customer_email = sanitize_email( (string) $order->get_billing_email() );
        if ( ! is_email( $customer_email ) ) {
            return new \WP_Error(
                'invalid_invoice_customer_email',
                __( 'The linked order does not have a valid customer email address.', 'codela-commerce-toolkit' )
            );
        }

        $customer_name = trim( $order->get_formatted_billing_full_name() );
        if ( '' === $customer_name ) {
            $customer_name = __( 'Customer', 'codela-commerce-toolkit' );
        }

        $attachment = $this->materialize_invoice( $order );
        if ( is_wp_error( $attachment ) ) {
            return $attachment;
        }

        $subject = sprintf(
            /* translators: %s: order number. */
            __( 'Your invoice PDF for order #%s', 'codela-commerce-toolkit' ),
            $order->get_order_number()
        );
        $subject = str_replace( [ "\r", "\n" ], ' ', $subject );

        $message = sprintf(
            /* translators: 1: customer name, 2: order number. */
            __( 'Hello %1$s,

Your invoice PDF for order #%2$s is ready.
The PDF document is attached to this email.

Thank you.', 'codela-commerce-toolkit' ),
            $customer_name,
            $order->get_order_number()
        );

        $headers = [ 'Content-Type: text/plain; charset=UTF-8' ];
        try {
            $sent = wp_mail( $customer_email, $subject, $message, $headers, [ $attachment ] );
        } catch ( \Throwable $exception ) {
            $sent = false;
        } finally {
            $this->cleanup_invoice_temporary_files();
        }

        if ( true !== $sent ) {
            return new \WP_Error(
                'invoice_email_send_failed',
                __( 'Invoice PDF email could not be delivered.', 'codela-commerce-toolkit' )
            );
        }

        $order->add_order_note( $automatic ? __( 'Invoice PDF email was sent by canvas automation.', 'codela-commerce-toolkit' ) : __( 'Invoice PDF was sent to the customer by email.', 'codela-commerce-toolkit' ), 0, ! $automatic );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'invoice-pdf', 'canvas_official_invoice_email_sent', $order_id, [
                'title'       => $automatic ? __( 'Invoice PDF email sent by canvas automation.', 'codela-commerce-toolkit' ) : __( 'Invoice PDF was sent to the customer by email.', 'codela-commerce-toolkit' ),
                'message'     => sprintf(
                    /* translators: %d: order ID. */
                    __( 'Order #%d invoice PDF was sent as a private email attachment.', 'codela-commerce-toolkit' ),
                    $order_id
                ),
                'severity'    => 'success',
                'category'    => 'finance',
                'status'      => 'sent',
                'object_type' => 'order',
            ] );
        }

        return true;
    }

    public function handle_canvas_official_invoice_email_send_now_action( array $node, string $event, array $payload ) : void {
        $order_id = absint( $payload['order']['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Invoice PDF email action requires a linked order payload.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->send_official_invoice_email_now( $order_id );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %d: order ID. */
                __( 'Invoice PDF email sent for order #%d.', 'codela-commerce-toolkit' ),
                $order_id
            )
        );
    }

    // ── Private invoice upload / lifecycle ───────────────────────────────

    private function ajax_authorized_order( string $purpose ) {
        $order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        $nonce    = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );

        if ( $order_id <= 0 ) {
            wp_send_json_error( [ 'message' => __( 'Order ID is missing.', 'codela-commerce-toolkit' ) ], 400 );
        }
        if ( ! wp_verify_nonce( $nonce, $this->nonce_action( $purpose, $order_id ) ) ) {
            wp_send_json_error( [ 'message' => __( 'Security verification failed.', 'codela-commerce-toolkit' ) ], 403 );
        }

        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
        if ( ! $order ) {
            wp_send_json_error( [ 'message' => __( 'Order not found.', 'codela-commerce-toolkit' ) ], 404 );
        }
        if ( ! $this->user_can_manage_order( $order ) ) {
            wp_send_json_error( [ 'message' => __( 'You are not allowed to manage this order invoice.', 'codela-commerce-toolkit' ) ], 403 );
        }

        return $order;
    }

    private function send_invoice_ajax_error( $error, int $status = 400 ): void {
        $message = is_wp_error( $error )
            ? $error->get_error_message()
            : __( 'Invoice PDF operation failed.', 'codela-commerce-toolkit' );
        wp_send_json_error( [ 'message' => $message ], $status );
    }

    private function invoice_ajax_payload( $order, array $record, string $message ): array {
        return [
            'message'      => $message,
            'state'        => 'ready',
            'download_url' => $this->admin_download_url( $order ),
            'bytes'        => absint( $record['bytes'] ?? $record['size'] ?? 0 ),
            'created_at'   => sanitize_text_field( (string) ( $record['created_at'] ?? $record['stored_at'] ?? '' ) ),
        ];
    }

    /**
     * Backward-compatible AJAX method name. Public URL writes are deliberately
     * rejected; an empty value is treated as an explicit delete request only
     * when the new order-specific delete nonce is supplied.
     */
    public function ajax_save_official_invoice() {
        $this->ajax_authorized_order( 'delete' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_authorized_order() verifies the order-specific delete nonce and order-management capability before reading the legacy field.
        $posted_url = esc_url_raw( wp_unslash( $_POST['official_pdf'] ?? '' ) );
        if ( '' !== $posted_url ) {
            wp_send_json_error(
                [ 'message' => __( 'Public invoice PDF URLs are no longer stored. Upload or import the PDF into private storage.', 'codela-commerce-toolkit' ) ],
                410
            );
        }
        $this->ajax_delete_official_invoice();
    }

    public function ajax_upload_official_invoice() {
        $order = $this->ajax_authorized_order( 'upload' );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax_authorized_order('upload') verifies the scoped nonce and capability before any upload is inspected.
        if ( ! isset( $_FILES['invoice_pdf'] ) || ! is_array( $_FILES['invoice_pdf'] ) ) {
            wp_send_json_error( [ 'message' => __( 'Choose a PDF file to upload.', 'codela-commerce-toolkit' ) ], 400 );
        }

        $file = $_FILES['invoice_pdf']; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Authorized above; native upload metadata is validated field-by-field, including MIME, size and is_uploaded_file(), below.
        if ( UPLOAD_ERR_OK !== absint( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
            wp_send_json_error( [ 'message' => __( 'The PDF upload did not complete successfully.', 'codela-commerce-toolkit' ) ], 400 );
        }

        $temporary = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
        $filename  = sanitize_file_name( is_string( $file['name'] ?? null ) ? wp_unslash( $file['name'] ) : '' );
        $declared  = absint( $file['size'] ?? 0 );
        if ( $declared < self::MIN_PDF_BYTES || $declared > $this->max_pdf_bytes() ) {
            wp_send_json_error( [ 'message' => __( 'Invoice PDF size is outside the allowed limit.', 'codela-commerce-toolkit' ) ], 413 );
        }

        $record = $this->store_and_commit_file(
            $order,
            $temporary,
            $filename,
            'admin_upload',
            get_current_user_id(),
            sprintf(
                /* translators: %s: administrator display name. */
                __( 'Invoice PDF was stored privately by %s.', 'codela-commerce-toolkit' ),
                $this->current_actor_label()
            )
        );
        if ( is_wp_error( $record ) ) {
            $code = (string) $record->get_error_code();
            if ( 'invoice_pdf_size_invalid' === $code ) {
                $status = 413;
            } elseif ( in_array( $code, [ 'invoice_pdf_extension_invalid', 'invoice_pdf_type_invalid', 'invoice_pdf_mime_invalid', 'invoice_pdf_structure_invalid' ], true ) ) {
                $status = 415;
            } elseif ( in_array( $code, [ 'invoice_pdf_order_busy', 'invoice_pdf_cleanup_pending' ], true ) ) {
                $status = 409;
            } else {
                $status = 500;
            }
            $this->send_invoice_ajax_error( $record, $status );
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'invoice-pdf', 'invoice_pdf_private_uploaded', absint( $order->get_id() ), [
                'title'       => __( 'Invoice PDF stored privately.', 'codela-commerce-toolkit' ),
                'severity'    => 'success',
                'category'    => 'finance',
                'status'      => 'updated',
                'object_type' => 'order',
            ] );
        }

        wp_send_json_success(
            $this->invoice_ajax_payload( $order, $record, __( 'Invoice PDF was stored securely.', 'codela-commerce-toolkit' ) )
        );
    }

    public function ajax_migrate_official_invoice() {
        $order  = $this->ajax_authorized_order( 'migrate' );
        $record = $this->migrate_legacy_invoice( $order );
        if ( is_wp_error( $record ) ) {
            $this->send_invoice_ajax_error( $record, 'invoice_pdf_order_busy' === $record->get_error_code() ? 409 : 422 );
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'invoice-pdf', 'invoice_pdf_legacy_migrated', absint( $order->get_id() ), [
                'title'       => __( 'Legacy invoice PDF migrated to private storage.', 'codela-commerce-toolkit' ),
                'severity'    => 'success',
                'category'    => 'finance',
                'status'      => 'migrated',
                'object_type' => 'order',
            ] );
        }

        wp_send_json_success(
            $this->invoice_ajax_payload( $order, $record, __( 'Legacy invoice PDF was migrated securely.', 'codela-commerce-toolkit' ) )
        );
    }

    /** @return array|\WP_Error */
    private function delete_invoice_for_order( $order ) {
        return $this->with_order_lock( $order, function( $locked_order ) {
            $order_id   = absint( $locked_order->get_id() );
            $tombstone  = $this->get_invoice_deletion_tombstone( $locked_order );
            $old_record = $this->get_invoice_record( $locked_order );
            $had_legacy = '' !== $this->get_legacy_invoice_url( $locked_order );
            $has_cleanup_records = ! empty( $this->get_cleanup_records( $locked_order ) );

            if ( empty( $tombstone ) && empty( $old_record ) && ! $had_legacy && ! $has_cleanup_records ) {
                return [
                    'state'   => 'empty',
                    'message' => __( 'No invoice PDF was stored for this order.', 'codela-commerce-toolkit' ),
                ];
            }

            if ( empty( $tombstone ) ) {
                try {
                    $generation = ! empty( $old_record['artifact_id'] )
                        ? sanitize_key( (string) $old_record['artifact_id'] )
                        : bin2hex( random_bytes( 12 ) );
                } catch ( \Throwable $exception ) {
                    $generation = sanitize_key( uniqid( 'deleted-', true ) );
                }

                $tombstone = [
                    'state'        => 'deleting',
                    'generation'   => $generation,
                    'record'       => $old_record,
                    'requested_at' => gmdate( 'c' ),
                    'requested_by' => get_current_user_id(),
                ];

                try {
                    // The tombstone is the access-revocation commit. It retains
                    // the exact manifest until encrypted-file deletion succeeds.
                    $locked_order->update_meta_data( self::RECORD_META, $tombstone );
                    $locked_order->delete_meta_data( self::LEGACY_URL_META );
                    $saved = $locked_order->save();
                    if ( ! $saved ) {
                        throw new \RuntimeException( 'Invoice deletion tombstone was not persisted.' );
                    }
                    $this->clean_order_caches( $order_id );
                } catch ( \Throwable $exception ) {
                    return new \WP_Error( 'invoice_pdf_order_save_failed', __( 'Invoice access could not be revoked on the order.', 'codela-commerce-toolkit' ) );
                }
            }

            $finalized = $this->finalize_invoice_deletion_unlocked( $locked_order );
            if ( is_wp_error( $finalized ) ) {
                return $finalized;
            }

            $locked_order->add_order_note(
                sprintf(
                    /* translators: %s: administrator display name. */
                    __( 'Invoice PDF was removed by %s.', 'codela-commerce-toolkit' ),
                    $this->current_actor_label()
                )
            );

            return [
                'state'   => 'empty',
                'message' => __( 'Invoice PDF was removed securely.', 'codela-commerce-toolkit' ),
            ];
        } );
    }

    public function ajax_delete_official_invoice() {
        $order    = $this->ajax_authorized_order( 'delete' );
        $order_id = absint( $order->get_id() );
        $result   = $this->delete_invoice_for_order( $order );

        if ( is_wp_error( $result ) ) {
            if ( 'invoice_pdf_cleanup_pending' === $result->get_error_code() ) {
                if ( function_exists( 'codela_log' ) ) {
                    codela_log( 'invoice-pdf', 'invoice_pdf_cleanup_pending', $order_id, [
                        'title'       => __( 'Invoice access revoked; protected-file cleanup pending.', 'codela-commerce-toolkit' ),
                        'severity'    => 'warning',
                        'category'    => 'finance',
                        'status'      => 'cleanup_pending',
                        'object_type' => 'order',
                    ] );
                }
                wp_send_json_success( [
                    'message' => $result->get_error_message(),
                    'state'   => 'deleting',
                ], 202 );
            }

            $this->send_invoice_ajax_error( $result, 'invoice_pdf_order_busy' === $result->get_error_code() ? 409 : 500 );
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'invoice-pdf', 'invoice_pdf_private_removed', $order_id, [
                'title'       => __( 'Invoice PDF removed.', 'codela-commerce-toolkit' ),
                'severity'    => 'success',
                'category'    => 'finance',
                'status'      => 'removed',
                'object_type' => 'order',
            ] );
        }

        wp_send_json_success( $result );
    }

    public function handle_admin_invoice_download(): void {
        $order_id = absint( wp_unslash( $_GET['order_id'] ?? 0 ) );
        $nonce    = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
        $order    = $order_id > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;

        if (
            ! $order
            || ! wp_verify_nonce( $nonce, $this->nonce_action( 'admin_download', $order_id ) )
            || ! $this->user_can_manage_order( $order )
        ) {
            wp_die( esc_html__( 'Invoice PDF is unavailable.', 'codela-commerce-toolkit' ), '', [ 'response' => 404 ] );
        }

        $this->stream_invoice_download( $order, 'admin' );
    }

    public function handle_customer_invoice_download(): void {
        $order_id = absint( wp_unslash( $_GET['order_id'] ?? 0 ) );
        $nonce    = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
        $order    = $order_id > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;

        if (
            ! $order
            || ! wp_verify_nonce( $nonce, $this->nonce_action( 'customer_download', $order_id ) )
            || ! $this->current_request_can_access_order( $order )
        ) {
            wp_die( esc_html__( 'Invoice PDF is unavailable.', 'codela-commerce-toolkit' ), '', [ 'response' => 404 ] );
        }

        $this->stream_invoice_download( $order, 'customer' );
    }

    private function stream_invoice_download( $order, string $actor ): void {
        $bytes = $this->read_invoice_bytes( $order );
        if ( is_wp_error( $bytes ) ) {
            wp_die( esc_html__( 'Invoice PDF is unavailable.', 'codela-commerce-toolkit' ), '', [ 'response' => 404 ] );
        }
        if ( headers_sent() ) {
            wp_die( esc_html__( 'Invoice PDF could not be sent because output had already started.', 'codela-commerce-toolkit' ) );
        }

        while ( ob_get_level() > 0 ) {
            ob_end_clean();
        }

        $filename = sanitize_file_name( 'invoice-order-' . $order->get_order_number() . '.pdf' );
        nocache_headers();
        header( 'Content-Type: application/pdf' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Content-Length: ' . (string) strlen( $bytes ) );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Security-Policy: sandbox' );
        header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
        header( 'Referrer-Policy: no-referrer' );
        header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'invoice-pdf', 'invoice_pdf_private_downloaded', absint( $order->get_id() ), [
                'title'       => __( 'Invoice PDF downloaded through protected access.', 'codela-commerce-toolkit' ),
                'actor'       => sanitize_key( $actor ),
                'severity'    => 'info',
                'category'    => 'finance',
                'status'      => 'read',
                'object_type' => 'order',
            ] );
        }

        echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Verified PDF bytes, not HTML.
        exit;
    }

    public function delete_invoice_artifacts_for_order( $order_or_id ): void {
        $order_id = is_object( $order_or_id ) && method_exists( $order_or_id, 'get_id' )
            ? absint( $order_or_id->get_id() )
            : absint( $order_or_id );
        $store = $this->private_store();
        if ( $order_id <= 0 || ! $store ) {
            return;
        }

        try {
            $store->delete_order_artifacts( $order_id, self::ARTIFACT_KIND );
        } catch ( \Throwable $exception ) {
            // The global private-artifact lifecycle retries cleanup independently
            // of the module's enabled state.
        }
    }

    // ── Admin Meta Box (Modern UI) ──────────────────────────────────────────

    public function add_order_meta_box() {
        \Codela\Includes\AdminOrderPanel::register_section(
            'invoice',
            static fn() => __( 'Customer Invoice', 'codela-commerce-toolkit' ),
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>',
            30,
            [ $this, 'render_order_meta_box' ]
        );
    }

    public function render_order_meta_box( $post_or_order ) {
        $order_id = $post_or_order instanceof \WP_Post
            ? $post_or_order->ID
            : ( method_exists( $post_or_order, 'get_id' ) ? $post_or_order->get_id() : (int) ( $post_or_order->ID ?? 0 ) );

        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
        if ( ! $order || ! $this->user_can_manage_order( $order ) ) return;

        $record          = $this->get_invoice_record( $order );
        $cleanup_pending = empty( $record ) && (
            ! empty( $this->get_invoice_deletion_tombstone( $order ) )
            || ! empty( $this->get_cleanup_records( $order ) )
        );
        $has_legacy      = ! $cleanup_pending && empty( $record ) && '' !== $this->get_legacy_invoice_url( $order );
        $is_uploaded     = ! empty( $record );
        $download_url    = $is_uploaded ? $this->admin_download_url( $order ) : '';
        $ctype        = $order->get_meta( '_codela_customer_type', true );
        $store        = '\\Codela\\Identity\\OrderIdentityStore';
        $legacy_ok    = ! function_exists( 'codela_identity_legacy_reader_enabled' ) || codela_identity_legacy_reader_enabled();
        $has_snapshot = class_exists( $store ) && $store::has_snapshot( $order );
        $personal_id  = class_exists( $store ) ? $store::read_field( $order, 'personal_id' ) : null;
        if ( is_wp_error( $personal_id ) || ( $has_snapshot && null === $personal_id ) ) {
            $personal_id = '';
        } elseif ( null === $personal_id ) {
            $personal_id = $legacy_ok ? ( $order->get_meta( '_codela_personal_id', true ) ?: $order->get_meta( '_codela_tckn', true ) ) : '';
        }
        $business_id = class_exists( $store ) ? $store::read_field( $order, 'business_id' ) : null;
        if ( is_wp_error( $business_id ) || ( $has_snapshot && null === $business_id ) ) {
            $business_id = '';
        } elseif ( null === $business_id ) {
            $business_id = $legacy_ok ? ( $order->get_meta( '_codela_business_id', true ) ?: $order->get_meta( '_codela_vkn', true ) ) : '';
        }
        $taxo      = $order->get_meta( '_codela_tax_office', true );
        $comp      = $order->get_meta( '_codela_company_name', true );
        $schema    = function_exists( 'codela_get_checkout_schema' ) ? codela_get_checkout_schema() : [];
        $pid_label = (string) ( $schema['labels']['personal_id'] ?? __( 'TC Kimlik No', 'codela-commerce-toolkit' ) );
        $bid_label = (string) ( $schema['labels']['business_id'] ?? __( 'Vergi No', 'codela-commerce-toolkit' ) );
        if ( class_exists( $store ) && function_exists( 'codela_identity_type_label' ) ) {
            $pid_meta = $store::field_metadata( $order, 'personal_id' );
            $bid_meta = $store::field_metadata( $order, 'business_id' );
            if ( 'ok' === ( $pid_meta['status'] ?? '' ) ) {
                $pid_label = codela_identity_type_label( (string) ( $pid_meta['identifier_type'] ?? '' ), 'individual' );
            }
            if ( 'ok' === ( $bid_meta['status'] ?? '' ) ) {
                $bid_label = codela_identity_type_label( (string) ( $bid_meta['identifier_type'] ?? '' ), 'business' );
            }
        }
        $rows      = array_filter( [
            $ctype       ? [ __( 'Invoice Type', 'codela-commerce-toolkit' ), $ctype === 'company' ? __( 'Kurumsal', 'codela-commerce-toolkit' ) : __( 'Bireysel', 'codela-commerce-toolkit' ) ] : null,
            $comp        ? [ __( 'Firma', 'codela-commerce-toolkit' ), $comp ] : null,
            $business_id ? [ $bid_label, $this->mask_identifier( (string) $business_id ) ] : null,
            $personal_id ? [ $pid_label, $this->mask_identifier( (string) $personal_id ) ] : null,
            $taxo        ? [ __( 'Vergi Dairesi', 'codela-commerce-toolkit' ), $taxo ] : null,
            $is_uploaded && ! empty( $record['bytes'] ) ? [ __( 'PDF Size', 'codela-commerce-toolkit' ), size_format( absint( $record['bytes'] ) ) ] : null,
            $is_uploaded && ! empty( $record['created_at'] ) ? [ __( 'Stored At', 'codela-commerce-toolkit' ), sanitize_text_field( (string) $record['created_at'] ) ] : null,
        ] );
        ?>
        <?php codela_enqueue_inline_style( 'codela-inline-style-39b6639197', codela_capture_output( static function() { ?>
            .cdl-inv-widget{display:flex;flex-direction:column;gap:14px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}
            .cdl-inv-banner{display:flex;align-items:center;gap:10px;padding:12px 14px;border:1px solid rgba(0,0,0,.06);border-radius:8px;background:rgba(0,0,0,.03)}
            .cdl-inv-banner.is-active{border-color:#bbf7d0;background:#f0fdf4;color:#166534}.cdl-inv-banner.is-legacy{border-color:#fde68a;background:#fffbeb;color:#92400e}
            .cdl-inv-banner-icon{display:flex;width:32px;height:32px;align-items:center;justify-content:center;border-radius:6px;background:rgba(0,0,0,.06)}
            .cdl-inv-banner-text{display:flex;flex-direction:column}.cdl-inv-banner-title{font-size:13px;font-weight:700}.cdl-inv-banner-sub{margin-top:2px;font-size:11px;opacity:.75}
            .cdl-inv-info{overflow:hidden;border:1px solid rgba(0,0,0,.06);border-radius:8px;background:rgba(255,255,255,.5)}.cdl-inv-info-row{display:flex;justify-content:space-between;padding:8px 12px;border-bottom:1px solid rgba(0,0,0,.04);font-size:11px}.cdl-inv-info-row:last-child{border-bottom:0}.cdl-inv-info-key{color:#64748b}.cdl-inv-info-val{max-width:60%;color:#0f172a;font-weight:600;text-align:right;word-break:break-word}
            .cdl-inv-upload{display:flex;flex-direction:column;gap:7px;padding:11px;border:1px dashed #cbd5e1;border-radius:8px;background:#f8fafc}.cdl-inv-upload input{width:100%;font-size:12px}.cdl-inv-upload small{color:#64748b;font-size:10.5px}
            .cdl-inv-btn-group{display:flex;flex-wrap:wrap;gap:8px}.cdl-inv-btn{display:inline-flex;min-height:38px;align-items:center;justify-content:center;padding:0 14px;border:1px solid #cbd5e1;border-radius:7px;background:#fff;color:#0f172a!important;font-size:12px;font-weight:600;text-decoration:none!important;cursor:pointer}.cdl-inv-btn--primary{border-color:#0866fe;background:#0866fe;color:#fff!important}.cdl-inv-btn--danger{color:#b91c1c!important}.cdl-inv-btn[disabled]{opacity:.55;cursor:not-allowed}.cdl-inv-msg{min-height:16px;font-size:11px;font-weight:600;text-align:center}.cdl-inv-msg.is-error{color:#dc2626}.cdl-inv-msg.is-success{color:#059669}
        <?php } ) ); ?>
        <div class="cdl-inv-widget" id="cdl-inv-wrap-<?php echo esc_attr( $order_id ); ?>" data-card-summary="<?php echo esc_attr( $is_uploaded ? __( 'Invoice Uploaded', 'codela-commerce-toolkit' ) : ( $cleanup_pending ? __( 'Invoice Cleanup Pending', 'codela-commerce-toolkit' ) : ( $has_legacy ? __( 'Invoice Migration Required', 'codela-commerce-toolkit' ) : __( 'Awaiting Invoice', 'codela-commerce-toolkit' ) ) ) ); ?>" data-needs-attention="<?php echo esc_attr( $is_uploaded ? '0' : '1' ); ?>">
            <div class="cdl-inv-banner <?php echo esc_attr( $is_uploaded ? 'is-active' : ( ( $has_legacy || $cleanup_pending ) ? 'is-legacy' : '' ) ); ?>" id="cdl-inv-banner-<?php echo esc_attr( $order_id ); ?>">
                <div class="cdl-inv-banner-icon"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg></div>
                <div class="cdl-inv-banner-text">
                    <span class="cdl-inv-banner-title" id="cdl-inv-banner-title-<?php echo esc_attr( $order_id ); ?>"><?php echo esc_html( $is_uploaded ? __( 'Invoice Stored Privately', 'codela-commerce-toolkit' ) : ( $cleanup_pending ? __( 'Protected-file Cleanup Pending', 'codela-commerce-toolkit' ) : ( $has_legacy ? __( 'Legacy Invoice Found', 'codela-commerce-toolkit' ) : __( 'Awaiting Invoice', 'codela-commerce-toolkit' ) ) ) ); ?></span>
                    <span class="cdl-inv-banner-sub" id="cdl-inv-banner-sub-<?php echo esc_attr( $order_id ); ?>"><?php echo esc_html( $is_uploaded ? __( 'Downloads are protected by order access checks.', 'codela-commerce-toolkit' ) : ( $cleanup_pending ? __( 'Customer access is revoked. Retry removal to finish encrypted-file cleanup.', 'codela-commerce-toolkit' ) : ( $has_legacy ? __( 'Migrate the old public link before customer access.', 'codela-commerce-toolkit' ) : __( 'No private PDF is stored yet.', 'codela-commerce-toolkit' ) ) ) ); ?></span>
                </div>
            </div>
            <?php if ( $rows ) : ?><div class="cdl-inv-info"><?php foreach ( $rows as $row ) : ?><div class="cdl-inv-info-row"><span class="cdl-inv-info-key"><?php echo esc_html( $row[0] ); ?></span><span class="cdl-inv-info-val"><?php echo esc_html( $row[1] ); ?></span></div><?php endforeach; ?></div><?php endif; ?>
            <label class="cdl-inv-upload" for="cdl-inv-file-<?php echo esc_attr( $order_id ); ?>">
                <input type="file" id="cdl-inv-file-<?php echo esc_attr( $order_id ); ?>" accept="application/pdf,.pdf">
                <small><?php
                /* translators: %s: maximum allowed PDF file size. */
                printf( esc_html__( 'PDF only, maximum %s. The file is not added to the Media Library.', 'codela-commerce-toolkit' ), esc_html( size_format( $this->max_pdf_bytes() ) ) );
                ?></small>
            </label>
            <div class="cdl-inv-btn-group">
                <button type="button" class="cdl-inv-btn cdl-inv-btn--primary" id="cdl-inv-upload-<?php echo esc_attr( $order_id ); ?>"><?php echo esc_html( $is_uploaded ? __( 'Replace Invoice', 'codela-commerce-toolkit' ) : __( 'Upload Invoice', 'codela-commerce-toolkit' ) ); ?></button>
                <?php if ( $has_legacy ) : ?><button type="button" class="cdl-inv-btn" id="cdl-inv-migrate-<?php echo esc_attr( $order_id ); ?>"><?php esc_html_e( 'Migrate Legacy PDF', 'codela-commerce-toolkit' ); ?></button><?php endif; ?>
                <a href="<?php echo esc_url( $download_url ?: '#' ); ?>" class="cdl-inv-btn" id="cdl-inv-download-<?php echo esc_attr( $order_id ); ?>" style="display:<?php echo esc_attr( $is_uploaded ? 'inline-flex' : 'none' ); ?>"><?php esc_html_e( 'Download', 'codela-commerce-toolkit' ); ?></a>
                <button type="button" class="cdl-inv-btn cdl-inv-btn--danger" id="cdl-inv-delete-<?php echo esc_attr( $order_id ); ?>" style="display:<?php echo esc_attr( ( $is_uploaded || $has_legacy || $cleanup_pending ) ? 'inline-flex' : 'none' ); ?>"><?php echo esc_html( $cleanup_pending ? __( 'Retry Cleanup', 'codela-commerce-toolkit' ) : __( 'Remove', 'codela-commerce-toolkit' ) ); ?></button>
            </div>
            <div class="cdl-inv-msg" id="cdl-inv-msg-<?php echo esc_attr( $order_id ); ?>" role="status" aria-live="polite"></div>
        </div>
        <?php codela_enqueue_inline_script( 'codela-inline-script-424a3c8405', codela_capture_output( function() use ( $order_id ) { ?>
        jQuery(function($){
            var orderId=<?php echo (int) $order_id; ?>, maxBytes=<?php echo (int) $this->max_pdf_bytes(); ?>;
            var nonces={upload:'<?php echo esc_js( wp_create_nonce( $this->nonce_action( 'upload', $order_id ) ) ); ?>',migrate:'<?php echo esc_js( wp_create_nonce( $this->nonce_action( 'migrate', $order_id ) ) ); ?>',remove:'<?php echo esc_js( wp_create_nonce( $this->nonce_action( 'delete', $order_id ) ) ); ?>'};
            var $wrap=$('#cdl-inv-wrap-'+orderId),$msg=$('#cdl-inv-msg-'+orderId),$upload=$('#cdl-inv-upload-'+orderId),$migrate=$('#cdl-inv-migrate-'+orderId),$remove=$('#cdl-inv-delete-'+orderId),$download=$('#cdl-inv-download-'+orderId),$file=$('#cdl-inv-file-'+orderId);
            function message(text,error){$msg.removeClass('is-error is-success').addClass(error?'is-error':'is-success').text(text||'');}
            function busy(on){$wrap.find('button,input').prop('disabled',!!on);}
            function errorText(r){return r&&r.responseJSON&&r.responseJSON.data?(r.responseJSON.data.message||r.responseJSON.data):'<?php echo esc_js( __( 'Invoice operation failed.', 'codela-commerce-toolkit' ) ); ?>';}
            function ready(data){
                $('#cdl-inv-banner-'+orderId).removeClass('is-legacy').addClass('is-active');
                $('#cdl-inv-banner-title-'+orderId).text('<?php echo esc_js( __( 'Invoice Stored Privately', 'codela-commerce-toolkit' ) ); ?>');
                $('#cdl-inv-banner-sub-'+orderId).text('<?php echo esc_js( __( 'Downloads are protected by order access checks.', 'codela-commerce-toolkit' ) ); ?>');
                $wrap.attr('data-card-summary','<?php echo esc_js( __( 'Invoice Uploaded', 'codela-commerce-toolkit' ) ); ?>').attr('data-needs-attention','0');
                if(data&&data.download_url){$download.attr('href',data.download_url).css('display','inline-flex');}
                $remove.text('<?php echo esc_js( __( 'Remove', 'codela-commerce-toolkit' ) ); ?>').css('display','inline-flex');$migrate.hide();$upload.text('<?php echo esc_js( __( 'Replace Invoice', 'codela-commerce-toolkit' ) ); ?>');$file.val('');
            }
            function pending(data){
                $('#cdl-inv-banner-'+orderId).removeClass('is-active').addClass('is-legacy');
                $('#cdl-inv-banner-title-'+orderId).text('<?php echo esc_js( __( 'Protected-file Cleanup Pending', 'codela-commerce-toolkit' ) ); ?>');
                $('#cdl-inv-banner-sub-'+orderId).text('<?php echo esc_js( __( 'Customer access is revoked. Retry removal to finish encrypted-file cleanup.', 'codela-commerce-toolkit' ) ); ?>');
                $download.hide().attr('href','#');$migrate.hide();$remove.text('<?php echo esc_js( __( 'Retry Cleanup', 'codela-commerce-toolkit' ) ); ?>').css('display','inline-flex');
                $wrap.attr('data-card-summary','<?php echo esc_js( __( 'Invoice Cleanup Pending', 'codela-commerce-toolkit' ) ); ?>').attr('data-needs-attention','1');message(data&&data.message?data.message:'',false);
            }
            $upload.on('click',function(){
                var selected=$file[0]&&$file[0].files?$file[0].files[0]:null;
                if(!selected){message('<?php echo esc_js( __( 'Choose a PDF file first.', 'codela-commerce-toolkit' ) ); ?>',true);return;}
                if(selected.size<<?php echo (int) self::MIN_PDF_BYTES; ?>||selected.size>maxBytes){message('<?php echo esc_js( __( 'Invoice PDF size is outside the allowed limit.', 'codela-commerce-toolkit' ) ); ?>',true);return;}
                var data=new FormData();data.append('action','codela_upload_official_invoice');data.append('nonce',nonces.upload);data.append('order_id',orderId);data.append('invoice_pdf',selected,selected.name);
                busy(true);message('<?php echo esc_js( __( 'Uploading and validating PDF…', 'codela-commerce-toolkit' ) ); ?>',false);
                $.ajax({url:ajaxurl,type:'POST',data:data,processData:false,contentType:false}).done(function(r){if(r&&r.success){ready(r.data);message(r.data.message,false);}else{message(r&&r.data?(r.data.message||r.data):'',true);}}).fail(function(r){message(errorText(r),true);}).always(function(){busy(false);});
            });
            $migrate.on('click',function(){
                busy(true);message('<?php echo esc_js( __( 'Migrating legacy invoice…', 'codela-commerce-toolkit' ) ); ?>',false);
                $.post(ajaxurl,{action:'codela_migrate_official_invoice',nonce:nonces.migrate,order_id:orderId}).done(function(r){if(r&&r.success){ready(r.data);message(r.data.message,false);}else{message(r&&r.data?(r.data.message||r.data):'',true);}}).fail(function(r){message(errorText(r),true);}).always(function(){busy(false);});
            });
            $remove.on('click',function(){
                if(!window.confirm('<?php echo esc_js( __( 'Remove this invoice PDF from the order?', 'codela-commerce-toolkit' ) ); ?>'))return;
                busy(true);$.post(ajaxurl,{action:'codela_delete_official_invoice',nonce:nonces.remove,order_id:orderId}).done(function(r){if(r&&r.success&&r.data&&r.data.state==='deleting'){pending(r.data);}else if(r&&r.success){$('#cdl-inv-banner-'+orderId).removeClass('is-active is-legacy');$('#cdl-inv-banner-title-'+orderId).text('<?php echo esc_js( __( 'Awaiting Invoice', 'codela-commerce-toolkit' ) ); ?>');$('#cdl-inv-banner-sub-'+orderId).text('<?php echo esc_js( __( 'No private PDF is stored yet.', 'codela-commerce-toolkit' ) ); ?>');$download.hide().attr('href','#');$remove.hide().text('<?php echo esc_js( __( 'Remove', 'codela-commerce-toolkit' ) ); ?>');$migrate.hide();$upload.text('<?php echo esc_js( __( 'Upload Invoice', 'codela-commerce-toolkit' ) ); ?>');$wrap.attr('data-card-summary','<?php echo esc_js( __( 'Awaiting Invoice', 'codela-commerce-toolkit' ) ); ?>').attr('data-needs-attention','1');message(r.data.message,false);}else{message(r&&r.data?(r.data.message||r.data):'',true);}}).fail(function(r){message(errorText(r),true);}).always(function(){busy(false);});
            });
        });
        <?php } ) ); ?>
        <?php
    }

    public function render_customer_invoice_link( $order ) {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) || empty( $s['show_in_myaccount'] ) ) return;
        if ( ! $this->current_request_can_access_order( $order ) ) return;

        $record = $this->resolve_invoice_record( $order );
        if ( is_wp_error( $record ) ) return;
        $download_url = $this->customer_download_url( $order );
        if ( '' === $download_url ) return;

        $this->render_invoice_link_block( $download_url );
    }

    /**
     * The customer-facing download block (no access checks here — callers gate
     * it). Shared by My Account and the admin module preview.
     */
    public function render_invoice_link_block( string $download_url ): void {
        ?>
        <?php codela_enqueue_inline_style( 'codela-inline-style-39b6639197', codela_capture_output( static function() { ?>.cdl-invoice-frontend { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
        .cdl-invoice-desc { font-size: 12px; color: var(--cdl-account-muted,#686868); margin-bottom: 14px; line-height: 1.5; }
        .cdl-invoice-item { display: flex; align-items: center; gap: 14px; padding: 13px 16px; background: var(--cdl-account-soft,#f7f7f7); border: 1px solid var(--cdl-account-line,#dedede); border-radius: var(--cdl-sf-radius-surface,4px); transition: background .15s, border-color .15s; }
        .cdl-invoice-item:hover { background: var(--cdl-account-soft,#f7f7f7); border-color: var(--cdl-account-line-strong,#c8c8c8); }
        .cdl-invoice-icon { width: 36px; height: 36px; border-radius: var(--cdl-sf-radius-control,2px); background: var(--cdl-account-surface,#fff); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .cdl-invoice-icon svg { width: 18px; height: 18px; stroke: var(--cdl-account-ink,#111); }
        .cdl-invoice-name { flex: 1; font-size: 13px; font-weight: 600; color: var(--cdl-account-ink,#111); }
        .cdl-invoice-dl-btn { display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; background: var(--cdl-account-surface,#fff); border: 1px solid var(--cdl-account-line-strong,#c8c8c8); border-radius: var(--cdl-sf-radius-control,2px); font-size: 12px; font-weight: 600; color: var(--cdl-account-ink,#111) !important; text-decoration: none !important; white-space: nowrap; transition: background .15s, border-color .15s; }
        .cdl-invoice-dl-btn:hover { background: var(--cdl-account-soft,#f7f7f7) !important; border-color: var(--cdl-account-line-strong,#c8c8c8); }
        .cdl-invoice-dl-btn svg { width: 13px; height: 13px; stroke: var(--cdl-account-muted,#686868); }
        @media (max-width: 480px) {
            .cdl-invoice-name { font-size: 12px; }
            .cdl-invoice-dl-btn span { display: none; }
        }<?php } )  ); ?>
        
        <div class="cdl-invoice-frontend">
            <p class="cdl-invoice-desc"><?php esc_html_e( 'You can download the invoice PDF document for this order.', 'codela-commerce-toolkit' ); ?></p>
            <div class="cdl-invoice-item">
                <div class="cdl-invoice-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="16" y1="13" x2="8" y2="13"/>
                        <line x1="16" y1="17" x2="8" y2="17"/>
                        <polyline points="10 9 9 9 8 9"/>
                    </svg>
                </div>
                <span class="cdl-invoice-name"><?php esc_html_e( 'Order Invoice (PDF)', 'codela-commerce-toolkit' ); ?></span>
                <a href="<?php echo esc_url( $download_url ); ?>" class="cdl-invoice-dl-btn">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                        <polyline points="7 10 12 15 17 10"/>
                        <line x1="12" y1="15" x2="12" y2="3"/>
                    </svg>
                    <span><?php esc_html_e( 'Download', 'codela-commerce-toolkit' ); ?></span>
                </a>
            </div>
        </div>
        <?php
    }

    private function normalize_email_order( $object ) {
        if ( $object instanceof \WC_Order ) {
            return $object;
        }
        if ( is_numeric( $object ) && function_exists( 'wc_get_order' ) ) {
            return wc_get_order( absint( $object ) );
        }
        if ( is_object( $object ) && method_exists( $object, 'get_order_id' ) && function_exists( 'wc_get_order' ) ) {
            return wc_get_order( absint( $object->get_order_id() ) );
        }
        return null;
    }

    private function invoice_attachment_email_ids(): array {
        $defaults = [
            'customer_processing_order',
            'customer_completed_order',
            'customer_invoice',
        ];
        $configured = apply_filters( 'codela_invoice_pdf_attachment_email_ids', $defaults );
        if ( ! is_array( $configured ) ) {
            $configured = $defaults;
        }

        $ids = [];
        foreach ( $configured as $email_id ) {
            $email_id = sanitize_key( (string) $email_id );
            if ( '' !== $email_id ) {
                $ids[ $email_id ] = true;
            }
        }
        return array_keys( $ids );
    }

    private function email_receives_invoice_attachment( string $email_id ): bool {
        return in_array( sanitize_key( $email_id ), $this->invoice_attachment_email_ids(), true );
    }

    public function filter_invoice_email_attachments( $attachments, $email_id, $object, $email = null ): array {
        $attachments = is_array( $attachments ) ? $attachments : [];
        $settings    = $this->get_settings();
        $email_id    = sanitize_key( (string) $email_id );
        if (
            empty( $settings['enabled'] )
            || empty( $settings['show_in_email'] )
            || ! $this->email_receives_invoice_attachment( $email_id )
        ) {
            return $attachments;
        }

        $order = $this->normalize_email_order( $object );
        if ( ! $order ) {
            return $attachments;
        }

        $path = $this->materialize_invoice( $order );
        if ( is_wp_error( $path ) ) {
            return $attachments;
        }

        $normalized = function_exists( 'wp_normalize_path' ) ? wp_normalize_path( $path ) : str_replace( '\\', '/', $path );
        foreach ( $attachments as $attachment ) {
            $existing = function_exists( 'wp_normalize_path' ) ? wp_normalize_path( (string) $attachment ) : str_replace( '\\', '/', (string) $attachment );
            if ( strtolower( $existing ) === strtolower( $normalized ) ) {
                $this->register_temporary_cleanup();
                return $attachments;
            }
        }

        $attachments[] = $path;
        $this->register_temporary_cleanup();
        return $attachments;
    }

    public function add_invoice_link_to_email( $order, $sent_to_admin, $plain_text, $email ) {
        if ( $sent_to_admin ) return;
        $email_id = is_object( $email ) && isset( $email->id ) ? (string) $email->id : '';
        if ( ! $this->email_receives_invoice_attachment( $email_id ) ) return;
        
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) || empty( $s['show_in_email'] ) ) return;

        $prepared_attachment = $this->materialize_invoice( $order );
        if ( is_wp_error( $prepared_attachment ) ) return;

        if ( $plain_text ) {
            echo "\n========================================\n";
            echo esc_html__( 'YOUR INVOICE PDF IS READY', 'codela-commerce-toolkit' ) . "\n";
            echo esc_html__( 'The protected PDF document is attached to this email.', 'codela-commerce-toolkit' ) . "\n";
            echo "========================================\n\n";
        } else {
            echo '<div style="margin-bottom: 40px; background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px; text-align:center; font-family:-apple-system, sans-serif;">';
            echo '<h2 style="color: #0f172a; margin-top: 0; margin-bottom: 8px; font-size: 18px;">' . esc_html__( 'Your Invoice PDF Is Ready', 'codela-commerce-toolkit' ) . '</h2>';
            echo '<p style="font-size: 14px; color: #475569; margin-bottom: 0;">' . esc_html__( 'Your invoice PDF document is securely attached to this email.', 'codela-commerce-toolkit' ) . '</p>';
            echo '</div>';
        }
    }
}
