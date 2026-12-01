<?php
namespace Codela\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Admin {

    public function add_menu() {
        $urgent_count = $this->get_urgent_brain_count();
        $menu_title   = 'Codela';

        if ( $urgent_count > 0 ) {
            $menu_title .= sprintf(
                ' <span class="awaiting-mod update-plugins count-%1$d"><span class="plugin-count">%1$d</span></span>',
                $urgent_count
            );
        }

        add_menu_page(
            'Codela Commerce Toolkit',
            $menu_title,
            'manage_options',
            'codela-commerce-toolkit',
            [ $this, 'render_brain' ],
            CODELA_PLUGIN_URL . 'admin/assets/images/codela-menu-icon.png',
            58
        );

        // Legacy routes: registered under our main menu parent so WP generates valid page
        // URLs (null parent causes esc_url(null) deprecations in WP 6.7+).
        // remove_submenu_page() hides them from the visible left-hand nav afterwards.
        $hidden_pages = [];

        add_submenu_page( 'codela-commerce-toolkit', __( 'Modules', 'codela-commerce-toolkit' ), __( 'Modules', 'codela-commerce-toolkit' ), 'manage_options', 'codela-modules', [ $this, 'render_modules' ] );
        $hidden_pages[] = 'codela-modules';

        add_submenu_page( 'codela-commerce-toolkit', __( 'Settings', 'codela-commerce-toolkit' ), __( 'Settings', 'codela-commerce-toolkit' ), 'manage_options', 'codela-settings', [ $this, 'render_settings' ] );
        $hidden_pages[] = 'codela-settings';

        $registry = function_exists('codela_get_module_registry') ? codela_get_module_registry() : [];
        foreach ( $registry as $slug => $config ) {
            if ( empty( $config['page'] ) || ! \Codela\Core\ModuleRegistry::instance()->dependencies_available( $slug ) ) {
                continue;
            }
            $is_active = function_exists('codela_is_module_active') ? codela_is_module_active( $slug ) : false;
            $parent_active = false;
            if ( ! empty( $config['parent'] ) && function_exists('codela_is_module_active') ) {
                $parent_active = codela_is_module_active( sanitize_key( $config['parent'] ) );
            }

            if ( ! $is_active && ! $parent_active ) {
                continue;
            }

            $fallback_title = ! empty( $config['name'] ) ? (string) $config['name'] : 'Codela ' . ucfirst( $slug );
            $page_title     = function_exists( 'codela_get_translated_module_name' )
                ? codela_get_translated_module_name( $slug, $fallback_title )
                : $fallback_title;

            add_submenu_page(
                'codela-commerce-toolkit', $page_title, $page_title, 'manage_options', $config['page'],
                function() use ( $slug ) {
                    if ( ! current_user_can( 'manage_options' ) || ! \Codela\Core\ModuleRegistry::instance()->dependencies_available( $slug ) ) {
                        wp_die( esc_html__( 'Unauthorized access', 'codela-commerce-toolkit' ), '', [ 'response' => 403 ] );
                    }
                    global $title;
                    if ( empty( $title ) ) $title = 'Codela ' . ucfirst( $slug );
                    $registry = function_exists( 'codela_get_module_registry' ) ? codela_get_module_registry() : [];
                    $meta     = $registry[ $slug ] ?? [];
                    $base_dir = ! empty( $meta['base_dir'] )
                        ? rtrim( (string) $meta['base_dir'], '/\\' )
                        : rtrim( CODELA_PLUGIN_DIR . 'modules/' . $slug, '/\\' );
                    $file = $base_dir . '/views/settings.php';
                    if ( file_exists( $file ) ) require $file;
                }
            );
            $hidden_pages[] = (string) $config['page'];
        }

        // Hide legacy sub-pages from the visible admin menu.
        foreach ( $hidden_pages as $page_slug ) {
            remove_submenu_page( 'codela-commerce-toolkit', $page_slug );
        }
    }

    public function enqueue_menu_icon_style() {
        $file = CODELA_PLUGIN_DIR . 'admin/assets/menu-icon.css';
        wp_enqueue_style(
            'codela-admin-menu-icon',
            CODELA_PLUGIN_URL . 'admin/assets/menu-icon.css',
            [],
            file_exists( $file ) ? filemtime( $file ) : CODELA_VERSION
        );
    }

    private function get_urgent_brain_count() {
        if ( function_exists( 'codela_get_brain_total_urgent_count' ) ) {
            return (int) codela_get_brain_total_urgent_count();
        }
        return 0;
    }

    public function get_brain_tasks() {
        if ( ! class_exists( '\Codela\System\CodelaBrain\Brain' ) && function_exists( 'codela_maybe_load_brain' ) ) {
            codela_maybe_load_brain();
        }

        if ( class_exists( '\Codela\System\CodelaBrain\Brain' ) ) {
            return \Codela\System\CodelaBrain\Brain::get_tasks( 20 );
        }

        return [];
    }

    public function enqueue_assets( $hook ) {
        if ( strpos( $hook, 'codela' ) === false ) return;
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing flags are only used to decide which admin assets to enqueue.
        $page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) );
        $tab  = sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        wp_enqueue_style( 'codela-admin', CODELA_PLUGIN_URL . 'admin/assets/admin.css', [], filemtime( CODELA_PLUGIN_DIR . 'admin/assets/admin.css' ) );
        wp_enqueue_style( 'codela-admin-icons', CODELA_PLUGIN_URL . 'admin/assets/admin-icons.css', ['codela-admin'], filemtime( CODELA_PLUGIN_DIR . 'admin/assets/admin-icons.css' ) );
        wp_enqueue_style( 'codela-admin-modules', CODELA_PLUGIN_URL . 'admin/assets/admin-modules.css', ['codela-admin'], filemtime( CODELA_PLUGIN_DIR . 'admin/assets/admin-modules.css' ) );
        wp_enqueue_style( 'codela-admin-cart-recovery', CODELA_PLUGIN_URL . 'admin/assets/admin-cart-recovery.css', ['codela-admin'], filemtime( CODELA_PLUGIN_DIR . 'admin/assets/admin-cart-recovery.css' ) );
        wp_enqueue_style( 'codela-mobile', CODELA_PLUGIN_URL . 'admin/assets/mobile/mobile.css', ['codela-admin'], filemtime( CODELA_PLUGIN_DIR . 'admin/assets/mobile/mobile.css' ) );
        wp_enqueue_style( 'codela-admin-dark', CODELA_PLUGIN_URL . 'admin/assets/admin-dark.css', [ 'codela-admin', 'codela-admin-icons', 'codela-admin-modules', 'codela-admin-cart-recovery', 'codela-mobile' ], filemtime( CODELA_PLUGIN_DIR . 'admin/assets/admin-dark.css' ) );

        // The same saved accent and accessible palette drive every management surface.
        $agency = function_exists( 'get_template' ) && 'codela-storefront' === get_template()
            && function_exists( 'codela_theme_settings' ) && 'agency' === ( codela_theme_settings()['site_experience'] ?? '' );
        // Agency uses the approved amber already owned by its design system.
        $palette = \Codela\Includes\StoreAppearance::get_accent_palette( $agency ? '#d6a676' : null );
        $tokens = '';
        foreach ( [ 'accent' => 'brand', 'hover' => 'brand-hover', 'ink' => 'brand-ink', 'dark_ink' => 'brand-dark-ink', 'rgb' => 'brand-rgb', 'on_accent' => 'on-accent', 'on_hover' => 'on-accent-hover' ] as $key => $token ) {
            $tokens .= '--cdl-' . $token . ':' . $palette[ $key ] . ';';
        }
        wp_add_inline_style( 'codela-admin-dark', ':root{' . $tokens . '}' );
        codela_agency_materials_enqueue( [ 'codela-admin-dark' ] );

        wp_enqueue_script( 'codela-admin', CODELA_PLUGIN_URL . 'admin/assets/admin.js', [ 'jquery' ], filemtime( CODELA_PLUGIN_DIR . 'admin/assets/admin.js' ), true );
        wp_enqueue_script( 'codela-mobile', CODELA_PLUGIN_URL . 'admin/assets/mobile/mobile.js', [ 'codela-admin' ], filemtime( CODELA_PLUGIN_DIR . 'admin/assets/mobile/mobile.js' ), true );

        if ( current_user_can( 'manage_options' ) && ( ! function_exists( 'codela_brain_shell_rendering' ) || ! codela_brain_shell_rendering() ) ) {
            wp_enqueue_script(
                'codela-header-notifications',
                CODELA_PLUGIN_URL . 'admin/assets/header-notifications.js',
                [ 'jquery', 'codela-admin' ],
                filemtime( CODELA_PLUGIN_DIR . 'admin/assets/header-notifications.js' ),
                true
            );
            wp_localize_script( 'codela-header-notifications', 'codelaHeaderNotifications', [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'codela_header_notifications' ),
            ] );
        }

        // Store Appearance participates in the AJAX settings shell. Keep its
        // lightweight controller available before a module is enabled so the
        // first settings visit never depends on a manual page refresh.
        $store_appearance_style  = CODELA_PLUGIN_DIR . 'modules/store-appearance/assets/admin.css';
        $store_appearance_script = CODELA_PLUGIN_DIR . 'modules/store-appearance/assets/admin.js';
        if ( is_readable( $store_appearance_style ) && is_readable( $store_appearance_script ) ) {
            wp_enqueue_style(
                'codela-store-appearance-admin',
                CODELA_PLUGIN_URL . 'modules/store-appearance/assets/admin.css',
                [ 'codela-admin-dark' ],
                (string) filemtime( $store_appearance_style )
            );
            wp_enqueue_script(
                'codela-store-appearance-admin',
                CODELA_PLUGIN_URL . 'modules/store-appearance/assets/admin.js',
                [ 'codela-admin' ],
                (string) filemtime( $store_appearance_script ),
                true
            );
            wp_localize_script(
                'codela-store-appearance-admin',
                'codelaStoreAppearance',
                [
                    'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                    'nonce'   => wp_create_nonce( 'codela_store_appearance_save' ),
                    'i18n'    => [
                        'saving'       => __( 'Saving...', 'codela-commerce-toolkit' ),
                        'save'         => __( 'Save Changes', 'codela-commerce-toolkit' ),
                        'saved'        => __( 'Store appearance settings saved.', 'codela-commerce-toolkit' ),
                        'invalidAccent' => __( 'Enter a valid six-digit hexadecimal color.', 'codela-commerce-toolkit' ),
                        'genericError' => __( 'Settings could not be saved. Please try again.', 'codela-commerce-toolkit' ),
                    ],
                ]
            );
        }

        $kvkk_legacy_scan_asset = CODELA_PLUGIN_DIR . 'modules/kvkk/assets/kvkk-admin-scan.js';
        if ( is_readable( $kvkk_legacy_scan_asset ) ) {
            wp_enqueue_script(
                'codela-kvkk-legacy-scan',
                CODELA_PLUGIN_URL . 'modules/kvkk/assets/kvkk-admin-scan.js',
                [ 'codela-admin' ],
                (string) filemtime( $kvkk_legacy_scan_asset ),
                true
            );
        }

        $kvkk_buyer_data_asset = CODELA_PLUGIN_DIR . 'modules/kvkk/assets/kvkk-admin-buyer-data.js';
        if ( is_readable( $kvkk_buyer_data_asset ) ) {
            wp_enqueue_script(
                'codela-kvkk-buyer-data',
                CODELA_PLUGIN_URL . 'modules/kvkk/assets/kvkk-admin-buyer-data.js',
                [ 'codela-admin' ],
                (string) filemtime( $kvkk_buyer_data_asset ),
                true
            );
        }

        $settings        = get_option( 'codela_settings', [] );
        $appearance_mode = is_array( $settings ) ? sanitize_key( (string) ( $settings['appearance_mode'] ?? 'light' ) ) : 'light';
        if ( ! in_array( $appearance_mode, [ 'light', 'dark' ], true ) ) {
            $appearance_mode = 'light';
        }

        $standalone_brain = function_exists( 'codela_brain_shell_rendering' ) && codela_brain_shell_rendering();
        wp_localize_script( 'codela-admin', 'codelaAdmin', [
            'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
            'nonce'        => wp_create_nonce( 'codela_admin' ),
            'adminBaseUrl' => $standalone_brain ? add_query_arg( 'page', 'codela-commerce-toolkit', home_url( '/brain/' ) ) : admin_url( 'admin.php?page=codela-commerce-toolkit' ),
            'standaloneBrain' => $standalone_brain ? '1' : '0',
            'brainAdminUrl' => admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings' ),
            'appearanceMode' => $appearance_mode,
            'i18n'    => [
                'actionFailed'       => __( 'Action failed', 'codela-commerce-toolkit' ),
                'updated'            => __( 'Updated OK', 'codela-commerce-toolkit' ),
                'connectionError'    => __( 'Connection error', 'codela-commerce-toolkit' ),
                'resetConfirm'       => __( 'Reset to default?', 'codela-commerce-toolkit' ),
                'enterPhone'         => __( 'Enter a phone number', 'codela-commerce-toolkit' ),
                'sending'            => __( 'Sending...', 'codela-commerce-toolkit' ),
                'sendTest'           => __( 'Send Test', 'codela-commerce-toolkit' ),
                'sent'               => __( 'Sent!', 'codela-commerce-toolkit' ),
                'genericError'       => __( 'An error occurred.', 'codela-commerce-toolkit' ),
                'adminPhoneRequired' => __( 'Admin phone number is empty. Enter a number before saving.', 'codela-commerce-toolkit' ),
                'saved'              => __( 'Saved OK', 'codela-commerce-toolkit' ),
                'saveChanges'        => __( 'Save Changes', 'codela-commerce-toolkit' ),
                'saving'             => __( 'Saving...', 'codela-commerce-toolkit' ),
                'parentModuleOff'    => __( 'Main module is off. Your sub-module selections are preserved.', 'codela-commerce-toolkit' ),
                'selectSubmodules'   => __( 'Select the sub-modules you want to enable.', 'codela-commerce-toolkit' ),
                'setupRequired'      => __( 'Setup required', 'codela-commerce-toolkit' ),
                'setupRequiredDetail'=> __( 'Main module is on, but no sub-modules are active. Choose one to start.', 'codela-commerce-toolkit' ),
                'enableAllChildren'  => __( 'Enable all sub-modules', 'codela-commerce-toolkit' ),
                'disableAllChildren' => __( 'Disable all sub-modules', 'codela-commerce-toolkit' ),
                'changeAllChildren'  => __( 'Change all available sub-module selections in this group?', 'codela-commerce-toolkit' ),
                'savedDone'          => __( 'Saved', 'codela-commerce-toolkit' ),
                'saveError'          => __( 'Save error', 'codela-commerce-toolkit' ),
                'processing'         => __( 'Processing...', 'codela-commerce-toolkit' ),
                'confirm'            => __( 'Confirm', 'codela-commerce-toolkit' ),
                'cancel'             => __( 'Cancel', 'codela-commerce-toolkit' ),
                'reloading'          => __( 'Refreshing list...', 'codela-commerce-toolkit' ),
                'moduleDisabled'     => __( 'Module disabled', 'codela-commerce-toolkit' ),
                'enableFromSidebar'  => __( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ),
                'enable'             => __( 'Enable', 'codela-commerce-toolkit' ),
                'active'             => __( 'Active', 'codela-commerce-toolkit' ),
                'inactive'           => __( 'Inactive', 'codela-commerce-toolkit' ),
                'configure'          => __( 'Configure', 'codela-commerce-toolkit' ),
                'searchRecent'       => __( 'Recent', 'codela-commerce-toolkit' ),
                'searchSuggested'    => __( 'Suggested', 'codela-commerce-toolkit' ),
                'searchEmpty'        => __( 'No results found.', 'codela-commerce-toolkit' ),
                'searchResultsGroup' => __( 'Results', 'codela-commerce-toolkit' ),
                'menu'               => __( 'Menu', 'codela-commerce-toolkit' ),
                'close'              => __( 'Close', 'codela-commerce-toolkit' ),
                'enableAllModulesConfirm'  => __( 'Enable all modules available for this site?', 'codela-commerce-toolkit' ),
                'disableAllModulesConfirm' => __( 'Disable all active modules?', 'codela-commerce-toolkit' ),
            ],
        ] );

        // Icon sprites removed; CSS masks handle icons.
    }

    // print_icon_sprite() removed; CSS masks handle icons.

    public function admin_body_class( $classes ) {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || false === strpos( (string) $screen->id, 'codela' ) ) {
            return $classes;
        }

        $settings        = get_option( 'codela_settings', [] );
        $appearance_mode = is_array( $settings ) ? sanitize_key( (string) ( $settings['appearance_mode'] ?? 'light' ) ) : 'light';
        if ( ! in_array( $appearance_mode, [ 'light', 'dark' ], true ) ) {
            $appearance_mode = 'light';
        }

        return trim( (string) $classes . ' codela-theme-' . $appearance_mode );
    }

    public function admin_notices() {
        if ( ! current_user_can( 'manage_options' ) ) return;

        // WooCommerce is an optional commerce capability. General services remain available.
        if ( ! class_exists( 'WooCommerce' ) && function_exists( 'get_current_screen' ) ) {
            $screen = get_current_screen();
            if ( $screen && str_contains( (string) $screen->id, 'codela' ) ) {
                echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'Codela Commerce Toolkit', 'codela-commerce-toolkit' ) . ':</strong> '
                    . esc_html__( 'WooCommerce is inactive. Commerce modules are paused and saved selections are preserved.', 'codela-commerce-toolkit' )
                    . '</p></div>';
            }
        }

        // (Removed the "your checkout uses Blocks — switch to Classic" notice:
        // the Checkout modules now work on the WooCommerce Blocks checkout too.)

        // Failsafe notice
        $notice = get_option( 'codela_failsafe_last_notice', null );
        if ( empty( $notice ) || ! is_array( $notice ) ) return;

        delete_option( 'codela_failsafe_last_notice' );

        $module = isset( $notice['module'] ) ? sanitize_key( $notice['module'] ) : '';
        $reason = isset( $notice['reason'] ) ? sanitize_text_field( $notice['reason'] ) : 'fatal';
        $error  = isset( $notice['error'] ) ? sanitize_text_field( $notice['error'] ) : '';

            $title = __( 'Codela Commerce Toolkit: A module was disabled for security reasons', 'codela-commerce-toolkit' );
        $msg   = sprintf(
            /* translators: 1: module slug, 2: disable reason, 3: error message. */
            __( 'The "%1$s" module was automatically disabled due to (%2$s). Error: %3$s', 'codela-commerce-toolkit' ),
            $module,
            $reason,
            $error
        );

        echo '<div class="notice notice-error is-dismissible"><p><strong>' . esc_html( $title ) . '</strong><br>' . esc_html( $msg ) . '</p></div>';
    }

    public function register_ajax() {
        add_action( 'wp_ajax_codela_toggle_module',           [ $this, 'ajax_toggle_module' ] );
        add_action( 'wp_ajax_codela_bulk_toggle_modules',      [ $this, 'ajax_bulk_toggle_modules' ] );
        // codela_save_whatsapp_settings and codela_test_whatsapp removed (Meta API/Green API legacy).
        add_action( 'wp_ajax_codela_brain_inline_action',     [ $this, 'ajax_brain_inline_action' ] );
        add_action( 'wp_ajax_codela_load_view',              [ $this, 'ajax_load_view' ] );
        add_action( 'wp_ajax_codela_save_appearance_mode',    [ $this, 'ajax_save_appearance_mode' ] );
        add_action( 'wp_ajax_codela_header_notification_count', [ $this, 'ajax_header_notification_count' ] );

        add_action( 'admin_post_codela_debug_clear_log', [ $this, 'handle_debug_clear_log' ] );
    }

    /** Return only the existing cached Brain count, never notification contents. */
    public function ajax_header_notification_count() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ], 403 );
        }
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid request.', 'codela-commerce-toolkit' ) ], 405 );
        }
        if ( ! isset( $_POST['nonce'] ) || ! is_string( $_POST['nonce'] ) || false === check_ajax_referer( 'codela_header_notifications', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => __( 'Security verification failed.', 'codela-commerce-toolkit' ) ], 403 );
        }

        // Reuse Brain's normal short-lived cache; polling must not invalidate it.
        $count = max( 0, $this->get_urgent_brain_count() );
        $label = $count > 0
            /* translators: %d: number of unread notifications. */
            ? sprintf( _n( '%d unread notification', '%d unread notifications', $count, 'codela-commerce-toolkit' ), $count )
            : __( 'Notifications', 'codela-commerce-toolkit' );

        wp_send_json_success( [ 'count' => $count, 'label' => $label ] );
    }

    public function handle_debug_clear_log(): void {
        check_admin_referer( 'codela_debug_action' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }

        $log_path = WP_CONTENT_DIR . '/debug.log';
        if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) ) {
            $log_path = WP_DEBUG_LOG;
        } else {
            $ini_path = ini_get( 'error_log' );
            if ( ! empty( $ini_path ) && file_exists( $ini_path ) ) {
                $log_path = $ini_path;
            }
        }

        $fs = function_exists( 'codela_get_wp_filesystem' ) ? codela_get_wp_filesystem() : null;
        if ( $fs && $fs->exists( $log_path ) && $fs->is_writable( $log_path ) ) {
            $raw_lines = preg_split( "/\r\n|\n|\r/", (string) $fs->get_contents( $log_path ) );
            $filtered  = is_array( $raw_lines )
                ? array_filter( $raw_lines, static fn( $line ) => stripos( (string) $line, 'codela' ) === false )
                : [];
            $fs->put_contents( $log_path, implode( "\n", $filtered ) . ( $filtered ? "\n" : '' ), FS_CHMOD_FILE );
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'     => 'codela-commerce-toolkit',
                    'tab'      => 'debug-log',
                    'cleared'  => '1',
                    '_wpnonce' => wp_create_nonce( 'codela_debug_log_view' ),
                ],
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    public function ajax_save_appearance_mode() {
        $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_admin' ) ) {
            wp_send_json_error( [ 'message' => __( 'Security verification failed.', 'codela-commerce-toolkit' ) ], 403 );
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ], 403 );
        }

        $mode = sanitize_key( (string) wp_unslash( $_POST['mode'] ?? 'light' ) );
        if ( ! in_array( $mode, [ 'light', 'dark' ], true ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid appearance mode.', 'codela-commerce-toolkit' ) ], 400 );
        }

        $settings = get_option( 'codela_settings', [] );
        if ( ! is_array( $settings ) ) {
            $settings = [];
        }
        $settings['appearance_mode'] = $mode;

        update_option( 'codela_settings', $settings, false );

        wp_send_json_success( [ 'mode' => $mode ] );
    }

    /**
     * AJAX: Load any admin view (settings / brain) without full page reload.
     */
    public function ajax_load_view() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ] );
        }
        $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_admin' ) ) {
            wp_send_json_error( [ 'message' => __( 'Security verification failed.', 'codela-commerce-toolkit' ) ] );
        }

        $view = sanitize_key( wp_unslash( $_POST['view'] ?? 'settings' ) );
        $tab  = sanitize_key( wp_unslash( $_POST['tab'] ?? '' ) );

        // Simulate only the GET params that admin views intentionally read.
        $allowed_request_keys = [
            'view', 'tab', 'subtab', 'page', 'paged', 's', '_wpnonce',
            'ticket_search', 'cargo_search', 'eft_search', 'pr_search',
            'status', 'status_filter', 'wpc_filter', 'filter',
            'ticket_id', 'order_id', 'quote_id', 'cart_id', 'customer_id',
            'portal_type', 'portal_id', 'portal_new', 'portal_status', 'portal_search', 'portal_project',
            'growth_filter', 'growth_search', 'growth_id', 'growth_research',
            'module', 'module_slug', 'codela_module_slug',
            'type', 'channel', 'source', 'event', 'severity',
            'date_from', 'date_to', 'from', 'to',
            'orderby', 'order',
        ];

        foreach ( $_POST as $k => $v ) {
            $key = sanitize_key( (string) $k );
            if ( ! in_array( $key, $allowed_request_keys, true ) ) {
                continue;
            }
            if ( is_array( $v ) ) {
                continue;
            }
            $_GET[ $key ]     = sanitize_text_field( wp_unslash( (string) $v ) );
            $_REQUEST[ $key ] = sanitize_text_field( wp_unslash( (string) $v ) );
        }

        $standalone = isset( $_POST['codela_brain_shell'] ) && '1' === $_POST['codela_brain_shell'];
        if ( $standalone && ( 'brain' !== $view || 'debug-log' === $tab || ! function_exists( 'codela_brain_shell_enabled' ) || ! codela_brain_shell_enabled() || ! codela_brain_shell_path_available() ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ], 403 );
        }
        // A section preview renders only the existing navigation, never the full module page.
        $codela_menu_only = isset( $_POST['menu_only'] ) && '1' === $_POST['menu_only'];
        $render = static function() use ( $view, $codela_menu_only ) {
            return codela_capture_output( static function() use ( $view, $codela_menu_only ) {
            switch ( $view ) {
                case 'settings':
                    $settings_view = CODELA_PLUGIN_DIR . 'admin/views/settings.php';
                    if ( ! is_readable( $settings_view ) ) {
                        $settings_view = CODELA_PLUGIN_DIR . 'admin/views/settings-frame.php';
                    }
                    require $settings_view;
                    break;
                case 'brain':
                    require CODELA_PLUGIN_DIR . 'admin/views/brain.php';
                    break;
                case 'modules':
                    require CODELA_PLUGIN_DIR . 'admin/views/modules.php';
                    break;
                default:
                    wp_send_json_error( [ 'message' => __( 'Invalid view.', 'codela-commerce-toolkit' ) ] );
            }
            } );
        };
        $html = $standalone ? codela_brain_shell_render( $render ) : $render();

        wp_send_json_success( [ 'html' => $html, 'view' => $view, 'tab' => $tab ] );
    }

    public function ajax_toggle_module() {
        $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_admin' ) ) wp_send_json_error( [ 'message' => __( 'Security verification failed.', 'codela-commerce-toolkit' ) ] );
        if ( ! current_user_can( 'manage_options' ) ) wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ] );

        $slug   = sanitize_key( wp_unslash( $_POST['slug'] ?? '' ) );
        $active = '1' === sanitize_text_field( wp_unslash( $_POST['active'] ?? '' ) );

        $registry = \Codela\Core\ModuleRegistry::instance();

        // WooCommerce dependency check
        if ( ! get_option( 'codela_module_switch_schema', 0 ) ) {
            $registry->migrate_group_selections();
            if ( ! get_option( 'codela_module_switch_schema', 0 ) ) wp_send_json_error( [ 'message' => __( 'Action failed', 'codela-commerce-toolkit' ) ] );
        }
        if ( ! $registry->get( $slug ) ) {
            wp_send_json_error( [ 'message' => __( 'This module is unavailable or still in development.', 'codela-commerce-toolkit' ) ] );
        }
        $children_only = 'children' === sanitize_key( wp_unslash( $_POST['scope'] ?? '' ) );
        if ( ! $registry->parent_is_active( $slug ) || ( $children_only && ! $registry->is_active( $slug ) ) ) {
            wp_send_json_error( [ 'message' => __( 'Main module is off. Your sub-module selections are preserved.', 'codela-commerce-toolkit' ) ] );
        }
        if ( ! $registry->dependencies_available( $slug ) ) {
            wp_send_json_error( [ 'message' => __( 'This module requires WooCommerce. Please install and activate WooCommerce first.', 'codela-commerce-toolkit' ) ] );
        }

        if ( $active && ! $registry->can_activate( $slug ) ) {
            wp_send_json_error( [ 'message' => __( 'This module is unavailable or still in development.', 'codela-commerce-toolkit' ) ] );
        }

        if ( $children_only ) {
            $group = $registry->get( $slug );
            if ( empty( $group['group'] ) ) wp_send_json_error( [ 'message' => __( 'Invalid action.', 'codela-commerce-toolkit' ) ] );
            $selected = $registry->selected_slugs();
            foreach ( (array) ( $group['children'] ?? [] ) as $child_slug ) {
                $child = $registry->get( $child_slug );
                if ( ! $child || ! empty( $child['settings_only'] ) || ! $registry->dependencies_available( $child_slug ) ) continue;
                if ( $active ) {
                    if ( ! $registry->can_activate( $child_slug ) ) continue;
                    if ( ! empty( $child['woocommerce'] ) && ! class_exists( 'WooCommerce' ) ) continue;
                    if ( function_exists( 'codela_is_module_disabled' ) && codela_is_module_disabled( $child_slug ) ) continue;
                    if ( ! empty( $child['region_locked'] ) && ( ! function_exists( 'codela_get_site_region' ) || strtoupper( $child['region_locked'] ) !== strtoupper( codela_get_site_region() ) ) ) continue;
                    $selected[] = $child_slug;
                } else {
                    $selected = array_values( array_diff( $selected, [ $child_slug ] ) );
                }
            }
            $saved = $registry->set_active( $selected );
        } else {
            if ( $active && function_exists( 'codela_enable_module' ) ) codela_enable_module( $slug );
            $saved = $active ? $registry->activate( $slug ) : $registry->deactivate( $slug );
        }
        if ( ! $saved || ( ! $children_only && ( $registry->is_selected( $slug ) !== $active || $registry->is_active( $slug ) !== $active ) ) ) {
            wp_send_json_error( [ 'message' => __( 'Action failed', 'codela-commerce-toolkit' ) ] );
        }
        if ( ! $active && function_exists( 'codela_get_active_modules' ) && empty( codela_get_active_modules() ) ) {
            $this->clear_onboarding_snooze();
        }

        wp_send_json_success( [
            'active'       => $registry->is_active( $slug ),
            'active_slugs' => $registry->active_slugs(),
            'selected_slugs' => $registry->selected_slugs(),
            'paused_slugs' => array_keys( array_filter( $registry->all(), function( $mod ) use ( $registry ) {
                return ! empty( $mod['parent'] ) && ! $registry->is_active( $mod['parent'] );
            } ) ),
        ] );
    }

    public function ajax_bulk_toggle_modules() {
        $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'codela_admin' ) ) {
            wp_send_json_error( [ 'message' => __( 'Security verification failed.', 'codela-commerce-toolkit' ) ] );
        }
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ] );
        }

        $mode     = sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) );
        $registry = \Codela\Core\ModuleRegistry::instance();
        if ( ! get_option( 'codela_module_switch_schema', 0 ) ) {
            $registry->migrate_group_selections();
            if ( ! get_option( 'codela_module_switch_schema', 0 ) ) wp_send_json_error( [ 'message' => __( 'Action failed', 'codela-commerce-toolkit' ) ] );
        }

        if ( 'disable_all' === $mode ) {
            // Unavailable modules are paused, not opted out, by bulk actions.
            if ( ! $registry->replace_available_selections( [] ) ) {
                wp_send_json_error( [ 'message' => __( 'Action failed', 'codela-commerce-toolkit' ) ] );
            }
            $this->clear_onboarding_snooze();
            if ( function_exists( 'codela_bump_brain_cache_version' ) ) {
                codela_bump_brain_cache_version();
            }

            wp_send_json_success( [
                'active_count' => 0,
                'message'      => __( 'All modules disabled.', 'codela-commerce-toolkit' ),
            ] );
        }

        if ( 'enable_eligible' !== $mode ) {
            wp_send_json_error( [ 'message' => __( 'Invalid action.', 'codela-commerce-toolkit' ) ] );
        }

        $eligible = [];
        $skipped  = [];
        foreach ( $registry->all() as $slug => $module ) {
            $slug = sanitize_key( (string) $slug );
            if ( '' === $slug ) {
                continue;
            }

            $type = sanitize_key( (string) ( $module['type'] ?? 'starter' ) );
            if ( ! empty( $module['dev_disabled'] ) || 'dev' === $type ) {
                $skipped[] = $slug;
                continue;
            }

            if ( function_exists( 'codela_is_module_disabled' ) && codela_is_module_disabled( $slug ) ) {
                $skipped[] = $slug;
                continue;
            }

            if ( ! empty( $module['woocommerce'] ) && ! class_exists( 'WooCommerce' ) ) {
                $skipped[] = $slug;
                continue;
            }

            if ( ! $registry->can_activate( $slug ) ) {
                $skipped[] = $slug;
                continue;
            }

            $eligible[] = $slug;
        }

        $eligible = array_values( array_unique( $eligible ) );
        if ( ! $registry->replace_available_selections( $eligible ) ) {
            wp_send_json_error( [ 'message' => __( 'Action failed', 'codela-commerce-toolkit' ) ] );
        }
        if ( function_exists( 'codela_bump_brain_cache_version' ) ) {
            codela_bump_brain_cache_version();
        }

        $enabled_count = count( $eligible );
        $skipped_count = count( array_unique( $skipped ) );
        $message       = sprintf(
            /* translators: 1: enabled module count, 2: skipped module count. */
            __( '%1$d eligible modules enabled. %2$d unavailable modules skipped.', 'codela-commerce-toolkit' ),
            $enabled_count,
            $skipped_count
        );

        wp_send_json_success( [
            'active_count'  => $enabled_count,
            'enabled_count' => $enabled_count,
            'skipped_count' => $skipped_count,
            'message'       => $message,
        ] );
    }


    /* ajax_save_whatsapp and ajax_test_whatsapp removed (Meta API/Green API legacy). */

    public function ajax_brain_inline_action() {
        $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'codela_admin' ) ) {
            wp_send_json_error( [ 'message' => __( 'Security verification failed (nonce).', 'codela-commerce-toolkit' ) ] );
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'codela-commerce-toolkit' ) ] );
        }

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- AJAX nonce and capability checks are completed above.
        $task = isset( $_POST['task'] ) && ! is_array( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
        if ( '' === $task ) {
            $task = isset( $_POST['task_action'] ) && ! is_array( $_POST['task_action'] ) ? sanitize_key( wp_unslash( $_POST['task_action'] ) ) : '';
        }

        $raw_payload = null;
        if ( isset( $_POST['payload'] ) && is_string( $_POST['payload'] ) ) {
            $raw_payload = sanitize_textarea_field( wp_unslash( $_POST['payload'] ) );
        } elseif ( isset( $_POST['payload'] ) && is_array( $_POST['payload'] ) ) {
            $raw_payload = map_deep( wp_unslash( $_POST['payload'] ), 'sanitize_text_field' );
        }
        if ( is_string( $raw_payload ) && '' !== $raw_payload ) {
            $decoded = json_decode( $raw_payload, true );
            $payload = is_array( $decoded ) ? map_deep( $decoded, 'sanitize_text_field' ) : [];
        } elseif ( is_array( $raw_payload ) ) {
            $payload = $raw_payload;
        } else {
            $payload = [];
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ( in_array( $task, [ 'codela_enable_recommended_modules', 'codela_dismiss_onboarding' ], true ) ) {
            $result = $this->handle_onboarding_inline_action( $task, $payload );
            if ( is_wp_error( $result ) ) {
                wp_send_json_error( [ 'message' => $result->get_error_message() ] );
            }

            if ( function_exists( 'codela_bump_brain_cache_version' ) ) {
                codela_bump_brain_cache_version();
            }

            $counts = function_exists( 'codela_get_brain_counts' ) ? codela_get_brain_counts() : [];
            wp_send_json_success( [
                'message' => is_array( $result ) && ! empty( $result['message'] ) ? (string) $result['message'] : __( 'Action completed.', 'codela-commerce-toolkit' ),
                'counts'  => $counts,
                'total'   => array_sum( $counts ),
                'reload'  => ! empty( $result['reload'] ),
            ] );
        }

        if ( ! class_exists( '\Codela\System\CodelaBrain\Brain' ) && function_exists( 'codela_maybe_load_brain' ) ) {
            codela_maybe_load_brain();
        }

        if ( ! class_exists( '\Codela\System\CodelaBrain\Brain' ) ) {
            wp_send_json_error( [ 'message' => __( 'Codela Brain is not available.', 'codela-commerce-toolkit' ) ] );
        }

        $result = \Codela\System\CodelaBrain\Brain::handle_inline_action( $task, $payload );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( [ 'message' => $result->get_error_message() ] );
        }

        if ( function_exists( 'codela_bump_brain_cache_version' ) ) {
            codela_bump_brain_cache_version();
        }

        $counts = function_exists( 'codela_get_brain_counts' ) ? codela_get_brain_counts() : [];
        wp_send_json_success( [
            'message' => is_array( $result ) && ! empty( $result['message'] ) ? (string) $result['message'] : __( 'Action completed.', 'codela-commerce-toolkit' ),
            'counts'  => $counts,
            'total'   => array_sum( $counts ),
        ] );
    }

    private function handle_onboarding_inline_action( string $task, array $payload ) {
        if ( 'codela_dismiss_onboarding' === $task ) {
            update_option( 'codela_onboarding_snoozed_until', time() + ( 6 * HOUR_IN_SECONDS ), false );
            delete_option( 'codela_onboarding_dismissed' );

            return [
                'message' => __( 'Onboarding recommendation skipped.', 'codela-commerce-toolkit' ),
                'reload'  => true,
            ];
        }

        if ( 'codela_enable_recommended_modules' !== $task ) {
            return new \WP_Error( 'codela_unknown_onboarding_action', __( 'Unknown onboarding action.', 'codela-commerce-toolkit' ) );
        }

        $allowed_modules = [ 'helpdesk', 'fraud', 'notifications', 'email' ];
        $requested       = [];
        if ( isset( $payload['modules'] ) && is_array( $payload['modules'] ) ) {
            foreach ( $payload['modules'] as $requested_slug ) {
                if ( is_scalar( $requested_slug ) ) {
                    $requested[] = sanitize_key( (string) $requested_slug );
                }
            }
        } else {
            $requested = $allowed_modules;
        }
        $requested       = array_values( array_intersect( $allowed_modules, $requested ) );
        if ( empty( $requested ) ) {
            $requested = $allowed_modules;
        }

        $registry  = \Codela\Core\ModuleRegistry::instance();
        $activated = [];

        foreach ( $requested as $slug ) {
            $mod = $registry->get( $slug );
            if ( ! $mod ) {
                continue;
            }

            if ( ! empty( $mod['woocommerce'] ) && ! class_exists( 'WooCommerce' ) ) {
                return new \WP_Error(
                    'codela_onboarding_requires_woocommerce',
                    __( 'Recommended starter modules require WooCommerce. Please install and activate WooCommerce first.', 'codela-commerce-toolkit' )
                );
            }

            if ( ! $registry->can_activate( $slug ) ) {
                continue;
            }

            if ( function_exists( 'codela_enable_module' ) ) {
                codela_enable_module( $slug );
            }

            $registry->activate( $slug );
            $activated[] = $slug;
        }

        if ( empty( $activated ) ) {
            return new \WP_Error( 'codela_onboarding_no_modules', __( 'No recommended modules could be activated.', 'codela-commerce-toolkit' ) );
        }

        update_option( 'codela_onboarding_completed', time(), false );
        $this->clear_onboarding_snooze();

        return [
            'message' => __( 'Recommended starter modules enabled.', 'codela-commerce-toolkit' ),
            'reload'  => true,
        ];
    }

    private function clear_onboarding_snooze(): void {
        delete_option( 'codela_onboarding_snoozed_until' );
        delete_option( 'codela_onboarding_dismissed' );
    }

    private function normalize_phone( $phone ) {
        $digits = preg_replace( '/[^0-9]/', '', (string) $phone );
        if ( $digits === '' ) return '';
        if ( strlen( $digits ) === 10 && substr( $digits, 0, 1 ) === '5' ) {
            $digits = '90' . $digits;
        }
        return '+' . ltrim( $digits, '+' );
    }

    private function get_current_admin_view() {
        $page = sanitize_key( (string) filter_input( INPUT_GET, 'page', FILTER_UNSAFE_RAW ) );
        $view = sanitize_key( (string) filter_input( INPUT_GET, 'view', FILTER_UNSAFE_RAW ) );

        if ( '' === $page ) {
            $page = 'codela-commerce-toolkit';
        }

        if ( $page === 'codela-modules' ) {
            return 'modules';
        }

        if ( $page === 'codela-settings' ) {
            return 'settings';
        }

        if ( ! in_array( $view, [ 'brain', 'modules', 'settings' ], true ) ) {
            $view = 'brain';
        }

        return $view;
    }

    public function render_brain() {
        $view = $this->get_current_admin_view();

        switch ( $view ) {
            case 'modules':
                require_once CODELA_PLUGIN_DIR . 'admin/views/modules.php';
                break;
            case 'settings':
                $settings_view = CODELA_PLUGIN_DIR . 'admin/views/settings.php';
                if ( ! is_readable( $settings_view ) ) {
                    $settings_view = CODELA_PLUGIN_DIR . 'admin/views/settings-frame.php';
                }
                require_once $settings_view;
                break;
            case 'brain':
            default:
                require_once CODELA_PLUGIN_DIR . 'admin/views/brain.php';
                break;
        }
    }

    public function render_modules() {
        $_GET['view'] = 'modules'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Internal admin view routing only.
        $this->render_brain();
    }

    public function render_settings() {
        $_GET['view'] = 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Internal admin view routing only.
        $this->render_brain();
    }
    public function render_debug_log() {
        global $title;
        if ( empty( $title ) ) $title = 'Codela Debug Log';
        require_once CODELA_PLUGIN_DIR . 'admin/views/debug-log.php';
    }
}
