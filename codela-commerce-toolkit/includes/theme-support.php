<?php
/** Codela's optional theme bridge. No theme is installed or activated on load. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'CODELA_THEME_API_VERSION', '1.0.0' );
define( 'CODELA_THEME_SETTINGS_API_VERSION', '1.2.0' );
// The panel changes tabs through AJAX: enqueue its small shared assets on
// every Codela entry, not only when the first URL already names the theme tab.
add_action( 'admin_enqueue_scripts', static function() {
    if ( ! current_user_can( 'manage_options' ) || 'codela-commerce-toolkit' !== ( $_GET['page'] ?? '' ) || ! codela_theme_is_installed() ) { return; }
    $base = CODELA_PLUGIN_DIR . 'codela-commerce-toolkit.php';
    wp_enqueue_style( 'codela-theme-settings', plugins_url( 'admin/assets/css/theme-settings.css', $base ), [ 'codela-admin-dark' ], '3.8.0' );
    wp_enqueue_script( 'codela-theme-settings', plugins_url( 'admin/assets/js/theme-settings.js', $base ), [ 'jquery' ], '2.5.0', true );
    wp_localize_script( 'codela-theme-settings', 'codelaThemeManager', [ 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'codela_theme_manage' ) ] );
    wp_enqueue_script( 'codela-theme-demo', plugins_url( 'admin/assets/js/theme-demo.js', $base ), [ 'jquery' ], '1.6.0', true );
    wp_localize_script( 'codela-theme-demo', 'codelaThemeDemo', [ 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'codela_theme_demo' ) ] );
} );
add_action( 'init', static function() {
    if ( 'tr_TR' === determine_locale() ) {
        load_textdomain( 'codela-commerce-toolkit', CODELA_PLUGIN_DIR . 'languages/codela-theme-tr_TR.mo' );
    }
}, 1 );

/** An existing local Storefront installation owns the theme settings UI. */
function codela_theme_is_installed(): bool {
    $theme = wp_get_theme( 'codela-storefront' );
    return $theme->exists() && 'codela-storefront' === $theme->get( 'TextDomain' );
}

function codela_theme_settings(): array {
    $value = get_option( 'codela_theme_settings', [] );
    return is_array( $value ) ? $value : [];
}

/**
 * One-time, non-destructive migration from four template-scoped visual choices
 * to two shared choices. Derive the initial shared values from the presentation
 * that was effective when the migration ran. Thereafter switching templates
 * changes content, never the user's visual preferences.
 *
 * The agency projects switch is also consolidated into Theme > My Account.
 * Older automatic mode is converted to a concrete boolean *once*.
 */
function codela_theme_migrate_shared_settings(): void {
    if ( ! current_user_can( 'manage_options' ) || 'codela-storefront' !== get_template() ) { return; }
    // Presentation groups may be reorganized without changing persisted field IDs.
    $fields = [];
    foreach ( codela_theme_settings_sections() as $section ) {
        $fields += $section['fields'];
    }
    if ( ! isset( $fields['menu_design'], $fields['account_design'], $fields['account_projects_enabled'] ) ) { return; }
    $settings = codela_theme_settings();
    $mode = 'agency' === ( $settings['site_experience'] ?? 'commerce' ) ? 'agency' : 'commerce';
    $changed = false;
    foreach ( [ 'menu', 'account' ] as $part ) {
        $shared = $part . '_design';
        if ( array_key_exists( $shared, $settings ) ) { continue; }
        $legacy = $settings[ $mode . '_' . $part . '_design' ] ?? ( 'agency' === $mode ? 'editorial' : 'standard' );
        $settings[ $shared ] = in_array( $legacy, [ 'standard', 'editorial' ], true ) ? $legacy : 'standard';
        $changed = true;
    }
    if ( ! array_key_exists( 'account_projects_enabled', $settings ) ) {
        $previous = get_option( 'codela_client_portal_enabled', 'auto' );
        $settings['account_projects_enabled'] = 'on' === $previous || ( 'auto' === $previous && 'agency' === $mode );
        $changed = true;
    }
    if ( $changed ) { update_option( 'codela_theme_settings', $settings, false ); }
}
add_action( 'admin_init', 'codela_theme_migrate_shared_settings', 9 );

/** Move the formerly effective theme accent once; later edits have one owner. */
add_action( 'admin_init', static function() {
    if ( ! current_user_can( 'manage_options' ) || 'codela-storefront' !== get_template()
        || get_option( 'codela_theme_shared_appearance_migrated', false )
        || ! class_exists( '\Codela\Includes\StoreAppearance' ) ) { return; }
    $legacy = codela_theme_settings();
    $accent = sanitize_hex_color( $legacy['accent_color'] ?? '' );
    if ( $accent ) {
        $settings = \Codela\Includes\StoreAppearance::get_settings();
        $settings['accent_color'] = $accent;
        if ( ! \Codela\Includes\StoreAppearance::save_settings( $settings ) ) { return; }
    }
    update_option( 'codela_theme_shared_appearance_migrated', 1, false );
} );

function codela_theme_admin_url( string $section = '' ): string {
    $tab = 'general' === $section ? 'theme-general' : ( 'appearance' === $section ? 'theme-appearance' : ( 'integrations' === $section ? 'theme-integrations' : 'theme' ) );
    $anchor = in_array( $section, [ 'demo', 'updates' ], true ) ? '#codela-theme-' . $section : '';
    return admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . $tab ) . $anchor;
}

/** General controls and active-theme extensions are independent of starter count. */
function codela_theme_render_general(): void {
    if ( current_user_can( 'manage_options' ) ) { do_action( 'codela_theme_settings_general' ); }
}
function codela_theme_field_scope( string $key ): string {
    return in_array( $key, [ 'site_experience', 'woo_lightweight_enabled', 'first_entry_feedback_enabled', 'early_html_streaming_enabled', 'woo_deactivation_allowed' ], true ) ? 'general' : 'appearance';
}

/** Active themes may append their own protected integration forms to the hub. */
function codela_theme_render_integrations(): void {
    if ( current_user_can( 'manage_options' ) ) { do_action( 'codela_theme_settings_integrations' ); }
}

/**
 * A theme-owned, declarative UI schema. No executable theme code is included in
 * the Codela admin; only these supported field types can be rendered or saved.
 */
/** Validate a bounded declarative field, with only one level of repeatable rows. */
function codela_theme_field_schema( $field, bool $nested = false ): ?array {
    if ( ! is_array( $field ) || ! is_string( $field['id'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', $field['id'] ) || ! is_string( $field['label'] ?? null ) ) { return null; }
    $types = [ 'text', 'textarea', 'url', 'menu', 'product', 'checkbox', 'color', 'image', 'category', 'select' ];
    if ( ! $nested ) { $types[] = 'repeater'; }
    if ( ! in_array( $field['type'] ?? '', $types, true ) ) { return null; }
    $type = $field['type'];
    $clean = [ 'id' => $field['id'], 'type' => $type, 'label' => sanitize_text_field( $field['label'] ),
        'description' => sanitize_text_field( is_string( $field['description'] ?? null ) ? $field['description'] : '' ),
        'placeholder' => sanitize_text_field( is_string( $field['placeholder'] ?? null ) ? $field['placeholder'] : '' ),
        'maxlength' => max( 1, min( 500, absint( $field['maxlength'] ?? 100 ) ) ),
        'default' => 'checkbox' === $type ? true === ( $field['default'] ?? false ) : ( is_scalar( $field['default'] ?? null ) ? (string) $field['default'] : '' ),
    ];
    if ( 'select' === $type ) {
        $clean['options'] = [];
        foreach ( array_slice( is_array( $field['options'] ?? null ) ? $field['options'] : [], 0, 20, true ) as $key => $label ) {
            if ( ! preg_match( '/^[a-z0-9_-]{1,40}$/D', (string) $key ) || ! is_string( $label ) ) { continue; }
            $clean['options'][ (string) $key ] = sanitize_text_field( $label );
        }
        if ( ! $clean['options'] ) { return null; }
        if ( ! array_key_exists( $clean['default'], $clean['options'] ) ) { $clean['default'] = (string) array_key_first( $clean['options'] ); }
    }
    if ( 'repeater' === $type ) {
        $clean['max_items'] = max( 1, min( 12, absint( $field['max_items'] ?? 4 ) ) );
        $clean['fields'] = [];
        foreach ( array_slice( is_array( $field['fields'] ?? null ) ? $field['fields'] : [], 0, 12 ) as $child ) {
            $child = codela_theme_field_schema( $child, true );
            if ( $child && ! isset( $clean['fields'][ $child['id'] ] ) ) { $clean['fields'][ $child['id'] ] = $child; }
        }
        if ( ! $clean['fields'] ) { return null; }
        $clean['default'] = [];
    }
    return $clean;
}

function codela_theme_settings_sections(): array {
    $theme = wp_get_theme( 'codela-storefront' );
    if ( ! $theme->exists() || 'codela-storefront' !== $theme->get( 'TextDomain' ) ) { return []; }
    $file = $theme->get_stylesheet_directory() . '/config/settings.json';
    if ( ! is_file( $file ) || ! is_readable( $file ) || is_link( $file ) || filesize( $file ) > 16384 ) { return []; }
    $schema = json_decode( file_get_contents( $file ), true );
    if ( ! is_array( $schema ) || 1 !== ( $schema['schema_version'] ?? null ) || ! is_array( $schema['sections'] ?? null ) ) { return []; }
    if ( isset( $schema['settings_api'] ) && ( ! is_string( $schema['settings_api'] ) || version_compare( $schema['settings_api'], CODELA_THEME_SETTINGS_API_VERSION, '>' ) ) ) { return []; }
    $sections = []; $seen_fields = [];
    foreach ( array_slice( $schema['sections'], 0, 12 ) as $section ) {
        if ( ! is_array( $section ) || ! is_string( $section['id'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $section['id'] ) || ! is_string( $section['label'] ?? null ) || ! is_array( $section['fields'] ?? null ) || isset( $sections[ $section['id'] ] ) ) { continue; }
        $fields = [];
        foreach ( array_slice( $section['fields'], 0, 20 ) as $field ) {
            $field = codela_theme_field_schema( $field );
            if ( ! $field || isset( $seen_fields[ $field['id'] ] ) ) { continue; }
            $seen_fields[ $field['id'] ] = true; $fields[ $field['id'] ] = $field;
        }
        if ( $fields ) { $sections[ $section['id'] ] = [ 'id' => $section['id'], 'label' => sanitize_text_field( $section['label'] ), 'description' => sanitize_text_field( is_string( $section['description'] ?? null ) ? $section['description'] : '' ), 'fields' => $fields ]; }
    }
    return $sections;
}

/** All submitted fields are validated before the single option write. */
function codela_theme_clean_value( array $field, $raw, bool &$valid ) {
    $type = $field['type'];
    if ( 'repeater' === $type ) {
        if ( '' === $raw ) { return []; }
        if ( ! is_array( $raw ) || count( $raw ) > $field['max_items'] ) { $valid = false; return []; }
        $rows = []; $ids = [];
        foreach ( $raw as $row ) {
            if ( ! is_array( $row ) ) { $valid = false; return []; }
            $id = $row['_id'] ?? '';
            if ( ! is_string( $id ) || ( '' !== $id && ! preg_match( '/^[a-zA-Z0-9-]{1,64}$/D', $id ) ) || isset( $ids[ $id ] ) ) { $valid = false; return []; }
            if ( '' === $id ) { $id = wp_generate_uuid4(); }
            $ids[ $id ] = true; $clean = [ '_id' => $id ];
            foreach ( $field['fields'] as $key => $child ) { $clean[ $key ] = codela_theme_clean_value( $child, $row[ $key ] ?? ( 'checkbox' === $child['type'] ? '' : $child['default'] ), $valid ); }
            if ( ! $valid ) { return []; }
            $rows[] = $clean;
        }
        return $rows;
    }
    if ( ! is_scalar( $raw ) ) { $valid = false; return ''; }
    if ( 'checkbox' === $type ) {
        if ( ! in_array( $raw, [ '', '0', '1', 0, 1, false, true ], true ) ) { $valid = false; }
        return in_array( $raw, [ '1', 1, true ], true );
    }
    if ( in_array( $type, [ 'text', 'textarea', 'url' ], true ) ) {
        $value = wp_unslash( (string) $raw );
        if ( 'url' === $type ) {
            if ( '' === $value ) { return ''; }
            // Explicit absolute HTTP(S) links or site-relative paths only.
            if ( strlen( $value ) > 2048 || ! preg_match( '~^(https?://|/(?!/))~i', $value ) || preg_match( '/[\x00-\x20]/', $value ) ) { $valid = false; return ''; }
            if ( str_contains( $value, chr(92) ) || ( preg_match( '~^https?://~i', $value ) && ! parse_url( $value, PHP_URL_HOST ) ) ) { $valid = false; return ''; }
            $clean_url = esc_url_raw( $value, [ 'http', 'https' ] );
            if ( '' === $clean_url ) { $valid = false; }
            return $clean_url;
        }
        $value = 'textarea' === $type ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
        return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $field['maxlength'] ) : substr( $value, 0, $field['maxlength'] );
    }
    if ( 'color' === $type ) {
        $color = sanitize_hex_color( (string) $raw );
        if ( ! $color || 7 !== strlen( $color ) ) { $valid = false; return ''; }
        return strtolower( $color );
    }
    if ( 'select' === $type ) {
        if ( ! array_key_exists( (string) $raw, $field['options'] ) ) { $valid = false; }
        return (string) $raw;
    }
    if ( ! preg_match( '/^\d*$/D', (string) $raw ) ) { $valid = false; return 0; }
    $id = absint( $raw );
    if ( 'menu' === $type ) { return $id && wp_get_nav_menu_object( $id ) ? $id : 0; }
    if ( 'product' === $type ) { return 'product' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ? $id : 0; }
    if ( 'image' === $type ) {
        if ( $id && ( 'attachment' !== get_post_type( $id ) || ! wp_attachment_is_image( $id ) ) ) { $valid = false; }
        return $id;
    }
    if ( 'category' === $type ) {
        $term = $id ? get_term( $id, 'product_cat' ) : null;
        if ( $id && ( ! $term || is_wp_error( $term ) ) ) { $valid = false; }
        return $id;
    }
    $valid = false; return '';
}


/** Standalone is opt-in through the selected non-commerce site profile and
 * the installed/target package capability, never inferred from version alone.
 */
function codela_theme_standalone_profile(): bool {
    return function_exists( 'codela_account_provider' )
        && 'agency' === ( codela_theme_settings()['site_experience'] ?? 'commerce' );
}
function codela_theme_installed_optional_commerce(): bool {
    if ( ! codela_theme_is_installed() ) { return false; }
    $path = wp_get_theme( 'codela-storefront' )->get_stylesheet_directory() . '/config/release.json';
    if ( ! is_file( $path ) || is_link( $path ) || filesize( $path ) > 32768 ) { return false; }
    $data = json_decode( file_get_contents( $path ), true );
    return is_array( $data ) && true === ( $data['woocommerce_optional'] ?? false );
}
function codela_theme_requirements(): array {
    global $wp_version;
    $errors = [];
    if ( version_compare( $wp_version, '6.5', '<' ) ) { $errors[] = __( 'WordPress 6.5 or later is required.', 'codela-commerce-toolkit' ); }
    $standalone = ! defined( 'WC_VERSION' ) && codela_theme_standalone_profile() && codela_theme_installed_optional_commerce();
    if ( ! $standalone && ( ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, '9.0', '<' ) ) ) {
        $errors[] = __( 'WooCommerce 9.0 or later must be active for this theme package or site profile.', 'codela-commerce-toolkit' );
    }
    return $errors;
}

require_once __DIR__ . '/theme-updates.php';
if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) { require_once __DIR__ . '/theme-demo.php'; }
function codela_theme_authorize( string $operation ): void {
    $caps = [ 'update' => 'update_themes', 'activate' => 'switch_themes', 'save' => 'manage_options', 'check' => 'update_themes' ];
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $caps[ $operation ] ) || ! codela_theme_is_installed() || ! current_user_can( 'manage_options' ) || ! current_user_can( $caps[ $operation ] ) ) {
        wp_die( esc_html__( 'You are not allowed to perform this action.', 'codela-commerce-toolkit' ), '', [ 'response' => 403 ] );
    }
    check_admin_referer( 'codela_theme_' . $operation );
    if ( is_multisite() ) { wp_die( esc_html__( 'Manage themes through Network Admin on multisite.', 'codela-commerce-toolkit' ) ); }
}

/**
 * In-panel release check and update: no full HTML upgrader page, no admin
 * stylesheet/script payload in the response, and one request per operation.
 * Native Theme_Upgrader and the existing verified ZIP filter remain the owner.
 */
add_action( 'wp_ajax_codela_theme_manage', static function() {
    if ( ! check_ajax_referer( 'codela_theme_manage', 'nonce', false ) ||
        ! current_user_can( 'manage_options' ) || ! current_user_can( 'update_themes' ) ||
        ! codela_theme_is_installed() || is_multisite() ) {
        wp_send_json_error( [ 'message' => 'Bu işlem için yetkiniz yok.' ], 403 );
    }

    $operation = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
    if ( ! in_array( $operation, [ 'check', 'update' ], true ) ) {
        wp_send_json_error( [ 'message' => 'Geçersiz işlem.' ], 400 );
    }
    if ( 'check' === $operation ) {
        delete_site_transient( 'codela_storefront_release' );
        wp_clean_themes_cache();
        wp_update_themes();
    } else {
        $release = codela_theme_remote_package();
        $theme = wp_get_theme( 'codela-storefront' );
        if ( ! $release || codela_theme_release_requirements( $release ) ||
            ! $theme->exists() || $theme->errors() ||
            'codela-storefront' !== $theme->get( 'TextDomain' ) ||
            version_compare( $release['version'], $theme->get( 'Version' ), '<=' ) ) {
            wp_send_json_error( [ 'message' => 'Yüklenebilir yeni sürüm bulunamadı. Önce kontrol edin.' ], 409 );
        }
        if ( get_site_transient( 'codela_theme_ajax_lock' ) ) {
            wp_send_json_error( [ 'message' => 'Güncelleme zaten çalışıyor. İşlemin tamamlanmasını bekleyin.' ], 409 );
        }
        set_site_transient( 'codela_theme_ajax_lock', time(), 5 * MINUTE_IN_SECONDS );
        $error = '';
        try {
            require_once ABSPATH . 'wp-admin/includes/update.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-ajax-upgrader-skin.php';
            wp_clean_themes_cache();
            wp_update_themes();
            $skin = new WP_Ajax_Upgrader_Skin();
            $upgrader = new Theme_Upgrader( $skin );
            $result = $upgrader->upgrade( 'codela-storefront' );
            if ( is_wp_error( $result ) ) {
                $error = $result->get_error_message();
            } elseif ( true !== $result ) {
                $errors = $skin->get_errors();
                $error = is_wp_error( $errors ) && $errors->has_errors() ? $errors->get_error_message() : 'Güncelleme tamamlanamadı. WordPress dosya sistemi izinlerini kontrol edin.';
            }
            wp_clean_themes_cache();
            $updated_theme = wp_get_theme( 'codela-storefront' );
            if ( ! $error && ( ! $updated_theme->exists() || version_compare( $updated_theme->get( 'Version' ), $release['version'], '<' ) ) ) {
                $error = 'Kurulum doğrulanamadı. Tema dosyalarını ve WordPress güncelleme kayıtlarını kontrol edin.';
            }
        } catch ( \Throwable $e ) {
            $error = 'Güncelleme tamamlanamadı. WordPress güncelleme kayıtlarını kontrol edin.';
        } finally {
            delete_site_transient( 'codela_theme_ajax_lock' );
        }
        if ( $error ) { wp_send_json_error( [ 'message' => $error ], 500 ); }
    }

    $theme = wp_get_theme( 'codela-storefront' );
    $release = codela_theme_remote_package();
    $requirements = $release ? codela_theme_release_requirements( $release ) : [];
    $newer = $release && $theme->exists() && version_compare( $release['version'], $theme->get( 'Version' ), '>' );
    $cached = get_site_transient( 'codela_storefront_release' );
    wp_send_json_success( [
        'installed' => $theme->exists() ? $theme->get( 'Version' ) : '—',
        'latest' => $release ? $release['version'] : '—',
        'canUpdate' => (bool) ( $newer && ! $requirements ),
        'message' => ! $release ? 'Sürüm bilgisi alınamadı.' : ( $requirements ? 'Önce gerekli bileşenleri güncelleyin: ' . implode( ', ', $requirements ) : ( $newer ? 'Yeni sürüm hazır.' : 'Tema güncel.' ) ),
        'checked' => ! empty( $cached['checked_at'] ) ? wp_date( 'd.m.Y H:i', $cached['checked_at'] ) : '—',
    ] );
} );

add_action( 'admin_post_codela_theme', function() {
    $operation = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
    codela_theme_authorize( $operation );
    if ( 'check' === $operation ) {
        delete_site_transient( 'codela_storefront_release' );
        wp_clean_themes_cache();
        wp_update_themes();
        wp_safe_redirect( codela_theme_admin_url( 'updates' ) ); exit;
    }
    if ( 'save' === $operation ) {
        $scope = sanitize_key( wp_unslash( $_POST['settings_scope'] ?? '' ) );
        $values = (array) ( $_POST['theme_values'] ?? [] );
        unset( $values['site_experience'] );
        if ( ! codela_theme_save_appearance( $values, $scope, $_POST['codela_public_contact'] ?? null ) ) {
            wp_die( esc_html__( 'Invalid theme settings section or values.', 'codela-commerce-toolkit' ), '', [ 'response' => 400 ] );
        }
        wp_safe_redirect( codela_theme_admin_url( 'general' === $scope ? 'general' : 'appearance' ) ); exit;
    }
    $release = 'update' === $operation ? codela_theme_remote_package() : null;
    $errors = $release ? codela_theme_release_requirements( $release ) : codela_theme_requirements();
    if ( $errors ) { wp_die( esc_html( implode( ' ', $errors ) ) ); }
    $theme = wp_get_theme( 'codela-storefront' );
    if ( 'activate' === $operation ) {
        if ( ! $theme->exists() || $theme->errors() || 'codela-storefront' !== $theme->get( 'TextDomain' ) ) { wp_die( esc_html__( 'Install the Codela theme first.', 'codela-commerce-toolkit' ) ); }
        switch_theme( 'codela-storefront' );
        wp_safe_redirect( codela_theme_admin_url() ); exit;
    }
    if ( 'update' === $operation && ( ! $theme->exists() || 'codela-storefront' !== $theme->get( 'TextDomain' ) || version_compare( codela_theme_package_version(), $theme->get( 'Version' ), '<=' ) ) ) {
        wp_die( esc_html__( 'There is no newer compatible theme version available.', 'codela-commerce-toolkit' ) );
    }
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    // Keep WordPress filesystem credential prompts and upgrade/rollback behavior.
    $url = wp_nonce_url( admin_url( 'admin-post.php?action=codela_theme&operation=' . $operation ), 'codela_theme_' . $operation );
    $skin = new Theme_Upgrader_Skin( [ 'title' => __( 'Codela Storefront', 'codela-commerce-toolkit' ), 'url' => $url, 'nonce' => 'codela_theme_' . $operation, 'theme' => 'codela-storefront' ] );
    $upgrader = new Theme_Upgrader( $skin );
    $skin->header();
    // Extra fields survive a credentials prompt; the action still requires POST.
    $credentials = request_filesystem_credentials( $url, '', false, false, [ 'action', 'operation' ] );
    if ( false === $credentials ) { $skin->footer(); exit; }
    if ( ! WP_Filesystem( $credentials ) ) {
        request_filesystem_credentials( $url, '', true, false, [ 'action', 'operation' ] );
        $skin->footer(); exit;
    }
    $remote = codela_theme_remote_package();
    if ( ! $remote ) { $skin->error( new WP_Error( 'codela_release_unavailable', 'Sürüm bilgisi alınamadı. Yeniden kontrol edin.' ) ); $skin->footer(); exit; }
    wp_clean_themes_cache();
    wp_update_themes();
    $upgrader->upgrade( 'codela-storefront' );
    echo '<p><a class="button button-primary" href="' . esc_url( codela_theme_admin_url() ) . '">' . esc_html__( 'Back to Codela theme settings', 'codela-commerce-toolkit' ) . '</a></p>';
    $skin->footer();
    exit;
} );

/** Bounded public search. Hidden, draft and password-protected products stay private. */
add_action( 'rest_api_init', function() {
    if ( ! current_theme_supports( 'codela-storefront' ) || ! function_exists( 'wc_get_product' ) ) { return; }
    register_rest_route( 'codela/v1', '/theme/search', [
        'methods' => 'GET', 'permission_callback' => '__return_true',
        'args' => [ 'q' => [ 'type' => 'string', 'required' => true, 'minLength' => 2, 'maxLength' => 80, 'validate_callback' => 'rest_validate_request_arg', 'sanitize_callback' => 'sanitize_text_field' ] ],
        'callback' => 'codela_theme_search',
    ] );
} );

function codela_theme_search( WP_REST_Request $request ): WP_REST_Response {
    $q = trim( $request->get_param( 'q' ) );
    if ( mb_strlen( $q ) < 2 ) { return new WP_REST_Response( [] ); }
    $ids = [];
    $sku_id = wc_get_product_id_by_sku( $q );
    if ( $sku_id ) {
        $sku_product = wc_get_product( $sku_id );
        if ( $sku_product ) { $ids[] = $sku_product->is_type( 'variation' ) ? $sku_product->get_parent_id() : $sku_id; }
    }
    $visibility = wc_get_product_visibility_term_ids();
    $excluded = [ $visibility['exclude-from-search'] ];
    if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ) { $excluded[] = $visibility['outofstock']; }
    $query = new WP_Query( [
        'post_type' => 'product', 'post_status' => 'publish', 'has_password' => false, 's' => $q,
        'posts_per_page' => 8, 'no_found_rows' => true, 'fields' => 'ids',
        'tax_query' => [ [ 'taxonomy' => 'product_visibility', 'field' => 'term_taxonomy_id', 'terms' => $excluded, 'operator' => 'NOT IN' ] ],
    ] );
    $items = [];
    foreach ( array_unique( array_merge( $ids, $query->posts ) ) as $id ) {
        $product = wc_get_product( $id );
        if ( ! $product || 'publish' !== $product->get_status() || get_post_field( 'post_password', $id ) || ! in_array( $product->get_catalog_visibility(), [ 'visible', 'search' ], true ) || ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && ! $product->is_in_stock() ) ) { continue; }
        $items[] = [ 'id' => $id, 'name' => $product->get_name(), 'url' => $product->get_permalink(), 'price' => wp_strip_all_tags( $product->get_price_html() ), 'image' => wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) ?: wc_placeholder_img_src(), 'sku' => $product->get_sku() ];
        if ( count( $items ) >= 8 ) { break; }
    }
    $response = new WP_REST_Response( $items );
    // Pricing may be session/tax/customer dependent; never share this response.
    $response->header( 'Cache-Control', 'no-store, private' );
    return $response;
}





/** Public contact defaults use the existing theme-field renderer and retain their own option. */
function codela_theme_contact_fields(): array {
    $fields = [];
    foreach ( [ 'phone' => 'Telefon (ülke koduyla)', 'whatsapp' => 'WhatsApp', 'email' => 'E-posta', 'district' => 'İlçe', 'region' => 'Şehir', 'country' => 'Ülke kodu', 'area_lat' => 'Harita enlemi', 'area_lon' => 'Harita boylamı' ] as $id => $label ) {
        $fields[] = [ 'id' => $id, 'label' => $label, 'type' => 'text', 'default' => '', 'description' => '', 'maxlength' => 254, 'placeholder' => '' ];
    }
    return $fields;
}
function codela_theme_prepare_contact( $submitted ): ?array {
    if ( ! is_array( $submitted ) || ! function_exists( 'codela_public_contact' ) ) { return null; }
    $current = codela_public_contact();
    foreach ( codela_theme_contact_fields() as $field ) {
        $key = $field['id'];
        if ( ! array_key_exists( $key, $submitted ) ) { continue; }
        if ( ! is_string( $submitted[ $key ] ) ) { return null; }
        $current[ $key ] = wp_unslash( $submitted[ $key ] );
    }
    $clean = codela_public_contact_clean( $current );
    foreach ( [ 'phone', 'whatsapp', 'email', 'country', 'area_lat', 'area_lon' ] as $key ) {
        if ( '' !== trim( $current[ $key ] ) && '' === $clean[ $key ] ) { return null; }
    }
    return $clean;
}

/** Validate every declared appearance group and public contact fields before writing. */
function codela_theme_save_appearance( $submitted, string $scope = '', $contact_submitted = null ): bool {
    if ( ! is_array( $submitted ) || ! in_array( $scope, [ '', 'general', 'appearance' ], true ) ) { return false; }
    $contact = null;
    if ( null !== $contact_submitted ) {
        if ( 'general' !== $scope ) { return false; }
        $contact = codela_theme_prepare_contact( $contact_submitted );
        if ( null === $contact ) { return false; }
    }
    $values = []; $valid = true; $saved = codela_theme_settings(); $fields = 0;
    foreach ( codela_theme_settings_sections() as $section ) {
        foreach ( $section['fields'] as $key => $field ) {
            if ( ( 'site_experience' === $key && ! array_key_exists( $key, $submitted ) ) || ( '' !== $scope && codela_theme_field_scope( $key ) !== $scope ) ) {
                if ( array_key_exists( $key, $saved ) ) { $values[ $key ] = $saved[ $key ]; }
                continue;
            }
            ++$fields;
            $values[ $key ] = codela_theme_clean_value( $field, $submitted[ $key ] ?? ( 'checkbox' === $field['type'] ? '' : $field['default'] ), $valid );
        }
    }
    if ( ! $valid || ( ( ! $fields || ! $values ) && null === $contact ) ) { return false; }
    // No historical homepage, brand or menu option is retained by a new save.
    if ( $fields && $values ) { update_option( 'codela_theme_settings', $values, false ); }
    if ( null !== $contact ) { update_option( 'codela_public_contact', $contact ); }
    return true;
}



