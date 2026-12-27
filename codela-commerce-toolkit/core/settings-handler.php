<?php
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'codela_get_wp_filesystem' ) ) {
    function codela_get_wp_filesystem() {
        global $wp_filesystem;

        if ( $wp_filesystem ) {
            return $wp_filesystem;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';

        if ( WP_Filesystem() ) {
            return $wp_filesystem;
        }

        return null;
    }
}

add_action('admin_post_codela_save_settings', function () {
    check_admin_referer( 'codela_save_settings', 'codela_nonce' );

    if (!current_user_can('manage_options')) {
        wp_die( esc_html__( 'Unauthorized access', 'codela-commerce-toolkit' ) );
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only array keys are used, and every key is sanitized below.
    $posted_modules = isset( $_POST['modules'] ) ? (array) wp_unslash( $_POST['modules'] ) : [];
    $modules        = array_values( array_filter( array_map( 'sanitize_key', array_keys( $posted_modules ) ) ) );

    if ( ! \Codela\Core\ModuleRegistry::instance()->replace_available_selections( $modules ) ) {
        wp_die( esc_html__( 'Settings could not be saved.', 'codela-commerce-toolkit' ), '', [ 'response' => 500 ] );
    }

    wp_safe_redirect( admin_url( 'admin.php?page=codela-commerce-toolkit&view=modules&saved=1' ) ); exit;
    exit;
});

/**
 * Save general Codela settings (debug mode, etc.)
 */
add_action('admin_post_codela_save_global_settings', function () {
    check_admin_referer( 'codela_save_global_settings' );

    if (!current_user_can('manage_options')) {
        wp_die( esc_html__( 'Unauthorized access', 'codela-commerce-toolkit' ) );
    }

    $posted_region          = sanitize_key( wp_unslash( $_POST['region'] ?? 'global' ) );
    $posted_appearance_mode = sanitize_key( wp_unslash( $_POST['appearance_mode'] ?? 'light' ) );

    $current  = get_option('codela_settings', []);
    if (!is_array($current)) $current = [];

    $current['debug'] = ! empty( $_POST['debug'] ) ? 1 : 0;
    if ( function_exists( 'codela_brain_shell_path_available' ) && isset( $_POST['standalone_brain_present'] ) ) {
        $current['standalone_brain_enabled'] = ! empty( $_POST['standalone_brain_enabled'] ) ? 1 : 0;
        if ( $current['standalone_brain_enabled'] && ! codela_brain_shell_path_available() ) {
            wp_die( esc_html__( 'The /brain/ address is already in use. Existing content was not changed.', 'codela-commerce-toolkit' ), '', [ 'response' => 409 ] );
        }
    }
    if ( isset( $_POST['store_app_present'] ) ) {
        $current[ \Codela\Includes\StoreApp::SETTING ] = ! empty( $_POST['store_app_enabled'] ) ? 1 : 0;
        if ( $current[ \Codela\Includes\StoreApp::SETTING ] && ! \Codela\Includes\StoreApp::path_available() ) {
            wp_die( esc_html__( 'The /panel/ address is already in use. Existing content was not changed.', 'codela-commerce-toolkit' ), '', [ 'response' => 409 ] );
        }
    }
    $current['brain_autonomy_enabled'] = ! empty( $_POST['brain_autonomy_enabled'] ) ? 1 : 0;

    $appearance_mode = $posted_appearance_mode;
    $current['appearance_mode'] = in_array( $appearance_mode, [ 'light', 'dark' ], true ) ? $appearance_mode : 'light';

    // Region config layer (behavior). Language stays tied to WordPress locale.
    $region = strtoupper( $posted_region );
    $allowed_regions = [ 'TR', 'EU', 'US', 'GLOBAL' ];
    $current['region'] = in_array( $region, $allowed_regions, true )
        ? ( $region === 'GLOBAL' ? 'global' : $region )
        : 'global';

    // Detect region change — flag it so the settings page can prompt for template sync
    $old_region = get_option( 'codela_settings', [] );
    $old_region = is_array( $old_region ) ? ( $old_region['region'] ?? 'global' ) : 'global';
    $region_changed = ( strtoupper( (string) $old_region ) !== strtoupper( (string) $current['region'] ) );

    // Uninstall data
    // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checkbox value is unslashed and reduced to a boolean flag immediately.
    $current['uninstall_data'] = ! empty( wp_unslash( $_POST['uninstall_data'] ?? '' ) ) ? 1 : 0;
    // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

    // Log management settings
    $retention = isset( $_POST['log_retention_days'] ) ? absint( wp_unslash( $_POST['log_retention_days'] ) ) : (int) ( $current['log_retention_days'] ?? 14 );
    if ( $retention < 0 ) $retention = 0;
    if ( $retention > 365 ) $retention = 365;
    $current['log_retention_days'] = $retention;

    $max_mb = isset( $_POST['log_max_size_mb'] ) ? absint( wp_unslash( $_POST['log_max_size_mb'] ) ) : (int) ( $current['log_max_size_mb'] ?? 5 );
    if ( $max_mb < 1 ) $max_mb = 1;
    if ( $max_mb > 200 ) $max_mb = 200;
    $current['log_max_size_mb'] = $max_mb;

    if ( isset( $_POST['sf_accent'] ) && 'codela-storefront' === get_template() ) {
        $accent = is_string( $_POST['sf_accent'] ) ? sanitize_hex_color( wp_unslash( $_POST['sf_accent'] ) ) : null;
        if ( ! $accent ) { wp_die( esc_html__( 'Invalid color.', 'codela-commerce-toolkit' ), '', [ 'response' => 400 ] ); }
        $appearance = \Codela\Includes\StoreAppearance::get_settings();
        $appearance['accent_color'] = $accent;
        if ( ! \Codela\Includes\StoreAppearance::save_settings( $appearance ) ) { wp_die( esc_html__( 'Settings could not be saved.', 'codela-commerce-toolkit' ) ); }
    }
    $ok = update_option('codela_settings', $current, false);

    // Storefront design (shared by conversion widgets, gallery, sticky cart).
    if ( isset( $_POST['sf_fit'] ) && function_exists( 'codela_storefront_design_save' ) ) {
        codela_storefront_design_save( [
            'fit'    => sanitize_key( wp_unslash( $_POST['sf_fit'] ) ),
            'corner' => sanitize_key( wp_unslash( $_POST['sf_corner'] ?? 'round' ) ),
            'font'   => sanitize_key( wp_unslash( $_POST['sf_font'] ?? 'theme' ) ),
        ] );
    }

    if ( $region_changed ) {
        if ( class_exists( '\\Codela\\Core\\RegionData' ) ) {
            \Codela\Core\RegionData::flush();
        }
        if ( class_exists( '\\Codela\\Core\\LocaleData' ) ) {
            \Codela\Core\LocaleData::flush();
        }

        // P0.1 / plan §1.3: a region change alters checkout policy assumptions but
        // must never silently re-interpret existing identity settings. If this
        // store collects a personal identity number, raise the persistent review
        // notice so the admin re-confirms the field, purpose and retention policy
        // for the new region. Existing show/require flags are left untouched.
        $cp_settings = function_exists( 'codela_b64_unserialize' )
            ? codela_b64_unserialize( get_option( 'codela_checkout_pro_settings', null ) )
            : [];
        if ( ! empty( $cp_settings['billing_show_personal_id'] ) ) {
            update_option( 'codela_identity_review_required', 1, false );
        }
    }

    // update_option returns false both on error AND when value hasn't changed.
    // We treat both cases as success to avoid confusing "save failed" messages.
    $ok = true;

    $redirect = admin_url('admin.php?page=codela-commerce-toolkit&view=settings');
    $redirect = add_query_arg($ok ? 'settings-updated' : 'settings-error', '1', $redirect);
    $redirect = add_query_arg( 'codela_notice_nonce', wp_create_nonce( 'codela_settings_notice' ), $redirect );
    if ( $region_changed ) {
        $redirect = add_query_arg( 'region-changed', '1', $redirect );
    }
    wp_safe_redirect( $redirect ); exit;
    exit;
});

/**
 * Download Codela log file (uploads/codela-commerce-toolkit/logs/codela.log)
 */
add_action('admin_post_codela_download_log', function () {
    $nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );

    if ( ! wp_verify_nonce( $nonce, 'codela_download_log' ) ) {
        wp_die( esc_html__( 'Security verification failed', 'codela-commerce-toolkit' ) );
    }

    if (!current_user_can('manage_options')) {
        wp_die( esc_html__( 'Unauthorized access', 'codela-commerce-toolkit' ) );
    }

    if ( ! function_exists( 'codela_get_log_file_path' ) ) {
        wp_die( esc_html__( 'Log infrastructure not found', 'codela-commerce-toolkit' ) );
    }

    $file = codela_get_log_file_path();
    if ( '' === $file ) {
        wp_die( esc_html__( 'Log directory is not available', 'codela-commerce-toolkit' ) );
    }

    if ( ! file_exists( $file ) ) {
        wp_die( esc_html__( 'Log file not found', 'codela-commerce-toolkit' ) );
    }

    $wp_filesystem = codela_get_wp_filesystem();
    if ( ! $wp_filesystem || ! $wp_filesystem->exists( $file ) ) {
        wp_die( esc_html__( 'Log file not found', 'codela-commerce-toolkit' ) );
    }

    $contents = $wp_filesystem->get_contents( $file );
    if ( false === $contents ) {
        wp_die( esc_html__( 'Log file could not be read', 'codela-commerce-toolkit' ) );
    }

    nocache_headers();
    header( 'Content-Type: text/plain; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="codela.log"' );
    header( 'Content-Length: ' . strlen( $contents ) );
    echo $contents; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw text/plain log download; Content-Type and Content-Disposition headers prevent browser rendering; output is not HTML.
    exit;
});

/**
 * Clear Codela log file (truncate)
 */
add_action('admin_post_codela_clear_log', function () {
    $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

    if ( ! wp_verify_nonce( $nonce, 'codela_clear_log' ) ) {
        wp_die( esc_html__( 'Security verification failed', 'codela-commerce-toolkit' ) );
    }

    if (!current_user_can('manage_options')) {
        wp_die( esc_html__( 'Unauthorized access', 'codela-commerce-toolkit' ) );
    }

    if ( function_exists( 'codela_get_log_file_path' ) ) {
        $file = codela_get_log_file_path();
        if ( '' === $file ) {
            wp_safe_redirect( admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=debug&log_cleared=0' ) );
            exit;
        }

        $dir  = dirname( $file );
        $wp_filesystem = codela_get_wp_filesystem();
        if ( $wp_filesystem && $wp_filesystem->is_dir( $dir ) ) {
            // aktif dosya
            if ( $wp_filesystem->exists( $file ) && $wp_filesystem->is_writable( $file ) ) {
                $wp_filesystem->put_contents( $file, '', FS_CHMOD_FILE );
            }

            // also delete archives (optional)
            if ( ! empty( $_POST['clear_archives'] ) ) {
                $archives = glob( trailingslashit( $dir ) . 'codela-*.log' );
                if ( $archives ) {
                    foreach ( $archives as $a ) {
                        wp_delete_file( $a );
                    }
                }
            }
        }
    }

    $redirect = admin_url('admin.php?page=codela-commerce-toolkit&view=settings');
    $redirect = add_query_arg('log-cleared', '1', $redirect);
    $redirect = add_query_arg( 'codela_notice_nonce', wp_create_nonce( 'codela_settings_notice' ), $redirect );
    wp_safe_redirect( $redirect ); exit;
    exit;
});

/**
 * ── Centralized Module Settings Save Dispatcher ──────────────────
 *
 * Single entry point for all module settings forms.
 * Modules no longer register individual admin_post hooks.
 *
 * Form requirements:
 *   <input type="hidden" name="action" value="codela_save_module_settings">
 *   <input type="hidden" name="codela_module_slug" value="{module-slug}">
 *   <?php wp_nonce_field('codela_save_module_settings'); ?>
 *
 * Legacy hooks (admin_post_codela_save_{module}_settings) are kept
 * as thin redirects for backward compatibility with bookmarked URLs.
 */
add_action( 'admin_post_codela_save_module_settings', function() {
    check_admin_referer( 'codela_save_module_settings' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Unauthorized access', 'codela-commerce-toolkit' ) );
    }

    $slug = sanitize_key( wp_unslash( $_POST['codela_module_slug'] ?? '' ) );
    if ( $slug === '' ) {
        wp_die( esc_html__( 'Missing module identifier.', 'codela-commerce-toolkit' ) );
    }

    $plugin = function_exists( 'codela_suite' ) ? codela_suite() : null;
    if ( ! $plugin || ! method_exists( $plugin, 'get_module' ) ) {
        wp_die( esc_html__( 'Plugin not initialized.', 'codela-commerce-toolkit' ) );
    }

    $module = $plugin->get_module( $slug );
    if ( ! $module || ! method_exists( $module, 'handle_save_settings' ) ) {
        /* translators: %s: module slug. */
        wp_die( esc_html( sprintf( __( 'Module "%s" not found or has no save handler.', 'codela-commerce-toolkit' ), $slug ) ) );
    }

    $module->handle_save_settings();
} );

