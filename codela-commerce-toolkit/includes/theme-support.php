<?php
/** Codela's optional theme bridge. No theme is installed or activated on load. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'CODELA_THEME_API_VERSION', '1.0.0' );
define( 'CODELA_THEME_SETTINGS_API_VERSION', '1.1.0' );
add_action( 'admin_enqueue_scripts', static function() {
    if ( ! current_user_can( 'manage_options' ) || 'codela-commerce-toolkit' !== ( $_GET['page'] ?? '' ) || 0 !== strpos( (string) ( $_GET['tab'] ?? '' ), 'theme-' ) ) { return; }
    $sections = codela_theme_settings_sections();
    $id = substr( (string) ( $_GET['tab'] ?? '' ), 6 );
    $needs_media = false;
    foreach ( $sections[ $id ]['fields'] ?? [] as $field ) { if ( 'image' === $field['type'] || 'repeater' === $field['type'] ) { $needs_media = true; } }
    if ( $needs_media ) { wp_enqueue_media(); }
    wp_enqueue_script( 'codela-theme-settings', plugins_url( 'admin/assets/js/theme-settings.js', CODELA_PLUGIN_DIR . 'codela-commerce-toolkit.php' ), $needs_media ? [ 'media-views' ] : [], '1.1.0', true );
    wp_enqueue_style( 'codela-theme-settings', plugins_url( 'admin/assets/css/theme-settings.css', CODELA_PLUGIN_DIR . 'codela-commerce-toolkit.php' ), [], '1.1.0' );
} );
add_action( 'init', static function() {
    if ( 'tr_TR' === determine_locale() ) {
        load_textdomain( 'codela-commerce-toolkit', CODELA_PLUGIN_DIR . 'languages/codela-theme-tr_TR.mo' );
    }
}, 1 );

function codela_theme_settings(): array {
    $value = get_option( 'codela_theme_settings', [] );
    return wp_parse_args( is_array( $value ) ? $value : [], [ 'brand' => '', 'menu_id' => 0, 'hero_product_id' => 0 ] );
}

function codela_theme_admin_url( string $section = '' ): string {
    $tab = $section ? 'theme-' . sanitize_key( $section ) : 'theme';
    return admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . $tab );
}

/**
 * A theme-owned, declarative UI schema. No executable theme code is included in
 * the Codela admin; only these supported field types can be rendered or saved.
 */
/** Validate a bounded declarative field, with only one level of repeatable rows. */
function codela_theme_field_schema( $field, bool $nested = false ): ?array {
    if ( ! is_array( $field ) || ! is_string( $field['id'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', $field['id'] ) || ! is_string( $field['label'] ?? null ) ) { return null; }
    $types = [ 'text', 'textarea', 'url', 'menu', 'product', 'checkbox', 'image', 'category', 'select' ];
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
    if ( function_exists( 'codela_sections_admin_pages' ) ) {
        foreach ( array_keys( $sections ) as $id ) { if ( 0 === strpos( $id, 'homepage' ) ) { unset( $sections[ $id ] ); } }
        $sections = [ 'pages' => [ 'id' => 'pages', 'label' => 'Sayfalar', 'description' => 'Sayfaya özel Codela düzenleri.', 'fields' => [] ] ] + $sections;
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

function codela_theme_save_section( string $section_id, $submitted ): bool {
    $sections = codela_theme_settings_sections();
    if ( ! isset( $sections[ $section_id ] ) || ! is_array( $submitted ) ) { return false; }
    $values = get_option( 'codela_theme_settings', [] );
    $values = is_array( $values ) ? $values : []; $valid = true;
    foreach ( $sections[ $section_id ]['fields'] as $key => $field ) {
        $values[ $key ] = codela_theme_clean_value( $field, $submitted[ $key ] ?? ( 'checkbox' === $field['type'] || 'repeater' === $field['type'] ? '' : $field['default'] ), $valid );
        if ( ! $valid ) { return false; }
    }
    update_option( 'codela_theme_settings', $values, false );
    return true;
}


function codela_theme_requirements(): array {
    global $wp_version;
    $errors = [];
    if ( version_compare( $wp_version, '6.5', '<' ) ) { $errors[] = __( 'WordPress 6.5 or later is required.', 'codela-commerce-toolkit' ); }
    if ( ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, '9.0', '<' ) ) { $errors[] = __( 'WooCommerce 9.0 or later must be active.', 'codela-commerce-toolkit' ); }
    return $errors;
}

function codela_theme_package_dir(): string {
    return CODELA_PLUGIN_DIR . 'theme-package/codela-storefront/';
}

/** The plugin copy is a frozen bootstrap fallback; theme development lives in codela-storefront. */
function codela_theme_manifest_valid( $data ): bool {
    return is_array( $data )
        && is_string( $data['version'] ?? null )
        && is_string( $data['sha256'] ?? null )
        && 'codela-storefront' === ( $data['theme'] ?? '' )
        && preg_match( '/^\d+\.\d+\.\d+$/D', $data['version'] ?? '' )
        && preg_match( '/^[a-f0-9]{64}$/D', $data['sha256'] ?? '' )
        && 'https://codela.dev/wp-content/themes/codela-storefront/support/packages/codela-storefront-' . $data['version'] . '.zip' === ( $data['package'] ?? '' );
}

function codela_theme_remote_package(): ?array {
    static $resolved = false, $package = null;
    if ( $resolved ) { return $package; }
    $resolved = true;
    $data = get_transient( 'codela_storefront_manifest' );
    if ( false === $data ) {
        $response = wp_safe_remote_get( 'https://codela.dev/wp-content/themes/codela-storefront/support/packages/manifest.json', [
            'timeout' => 3, 'redirection' => 0, 'limit_response_size' => 8192,
        ] );
        $data = ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response )
            ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
        $data = codela_theme_manifest_valid( $data ) ? $data : [];
        set_transient( 'codela_storefront_manifest', $data, 60 );
    }
    $local = get_file_data( codela_theme_package_dir() . 'style.css', [ 'Version' => 'Version' ] )['Version'];
    if ( codela_theme_manifest_valid( $data ) && version_compare( $data['version'], $local, '>=' ) ) { $package = $data; }
    return $package;
}

function codela_theme_package_version(): string {
    $remote = codela_theme_remote_package();
    return $remote ? $remote['version'] : get_file_data( codela_theme_package_dir() . 'style.css', [ 'Version' => 'Version' ] )['Version'];
}


/** Fixed vendor package with checksum; frozen local fallback when metadata is unavailable. */
function codela_theme_build_zip() {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
    $remote = codela_theme_remote_package();
    if ( $remote ) {
        $zip = wp_tempnam( 'codela-storefront.zip' );
        if ( ! $zip ) { return new WP_Error( 'codela_theme_temp', 'A temporary file could not be created.' ); }
        $response = wp_safe_remote_get( $remote['package'], [
            'timeout' => 30, 'redirection' => 0, 'stream' => true, 'filename' => $zip,
            'limit_response_size' => 5 * 1024 * 1024,
        ] );
        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || ! hash_equals( $remote['sha256'], (string) hash_file( 'sha256', $zip ) ) ) {
            wp_delete_file( $zip );
            return new WP_Error( 'codela_theme_download', 'The Codela theme package could not be verified. Try again.' );
        }
        $entries = ( new PclZip( $zip ) )->listContent();
        $index = false; $style = false;
        if ( is_array( $entries ) ) {
            foreach ( $entries as $entry ) {
                $name = $entry['filename'];
                if ( 0 !== strpos( $name, 'codela-storefront/' ) || false !== strpos( $name, '\\' ) || in_array( '..', explode( '/', $name ), true ) ) {
                    wp_delete_file( $zip );
                    return new WP_Error( 'codela_theme_archive', 'Invalid theme archive.' );
                }
                $index = $index || 'codela-storefront/templates/index.html' === $name;
                $style = $style || 'codela-storefront/style.css' === $name;
            }
        }
        if ( ! $index || ! $style ) {
            wp_delete_file( $zip );
            return new WP_Error( 'codela_theme_archive', 'Incomplete theme archive.' );
        }
        return $zip;
    }
    $dir = realpath( codela_theme_package_dir() );
    if ( ! $dir || ! is_readable( $dir . '/templates/index.html' ) ) {
        return new WP_Error( 'codela_theme_source', __( 'The theme package is incomplete. Update Codela and try again.', 'codela-commerce-toolkit' ) );
    }
    $files = [];
    foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
        if ( $file->isLink() ) { return new WP_Error( 'codela_theme_source', 'Invalid theme package.' ); }
        if ( $file->isFile() ) { $files[] = $file->getPathname(); }
    }
    $zip = wp_tempnam( 'codela-storefront.zip' );
    if ( ! $zip ) { return new WP_Error( 'codela_theme_temp', __( 'A temporary file could not be created.', 'codela-commerce-toolkit' ) ); }
    $archive = new PclZip( $zip );
    $result = $archive->create( $files, PCLZIP_OPT_REMOVE_PATH, dirname( $dir ) );
    if ( 0 === $result ) {
        wp_delete_file( $zip );
        return new WP_Error( 'codela_theme_zip', __( 'The theme ZIP could not be created.', 'codela-commerce-toolkit' ) );
    }
    return $zip;
}

function codela_theme_authorize( string $operation ): void {
    $caps = [ 'install' => 'install_themes', 'update' => 'update_themes', 'activate' => 'switch_themes', 'download' => 'install_themes', 'save' => 'manage_options' ];
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $caps[ $operation ] ) || ! current_user_can( 'manage_options' ) || ! current_user_can( $caps[ $operation ] ) ) {
        wp_die( esc_html__( 'You are not allowed to perform this action.', 'codela-commerce-toolkit' ), '', [ 'response' => 403 ] );
    }
    check_admin_referer( 'codela_theme_' . $operation );
    if ( is_multisite() ) { wp_die( esc_html__( 'Manage themes through Network Admin on multisite.', 'codela-commerce-toolkit' ) ); }
}

add_action( 'admin_post_codela_theme', function() {
    $operation = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
    codela_theme_authorize( $operation );
    if ( 'save' === $operation ) {
        $section = sanitize_key( wp_unslash( $_POST['section'] ?? '' ) );
        if ( ! codela_theme_save_section( $section, $_POST['theme_values'] ?? [] ) ) {
            wp_die( esc_html__( 'Invalid theme settings section or values.', 'codela-commerce-toolkit' ), '', [ 'response' => 400 ] );
        }
        wp_safe_redirect( codela_theme_admin_url( $section ) ); exit;
    }
    if ( 'download' === $operation ) {
        $zip = codela_theme_build_zip();
        if ( is_wp_error( $zip ) ) { wp_die( esc_html( $zip->get_error_message() ) ); }
        nocache_headers();
        header( 'Content-Type: application/zip' );
        header( 'Content-Disposition: attachment; filename="codela-storefront-' . sanitize_file_name( codela_theme_package_version() ) . '.zip"' );
        header( 'Content-Length: ' . filesize( $zip ) );
        readfile( $zip ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Fixed local temporary package, authorized admin download.
        wp_delete_file( $zip ); exit;
    }
    $errors = codela_theme_requirements();
    if ( $errors ) { wp_die( esc_html( implode( ' ', $errors ) ) ); }
    $theme = wp_get_theme( 'codela-storefront' );
    if ( 'activate' === $operation ) {
        if ( ! $theme->exists() || $theme->errors() || 'codela-storefront' !== $theme->get( 'TextDomain' ) ) { wp_die( esc_html__( 'Install the Codela theme first.', 'codela-commerce-toolkit' ) ); }
        switch_theme( 'codela-storefront' );
        wp_safe_redirect( codela_theme_admin_url() ); exit;
    }
    if ( 'install' === $operation && $theme->exists() ) { wp_die( esc_html__( 'The theme is already installed. Use Update.', 'codela-commerce-toolkit' ) ); }
    if ( 'update' === $operation && ( ! $theme->exists() || 'codela-storefront' !== $theme->get( 'TextDomain' ) || version_compare( codela_theme_package_version(), $theme->get( 'Version' ), '<=' ) ) ) {
        wp_die( esc_html__( 'There is no newer bundled theme version to install.', 'codela-commerce-toolkit' ) );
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
    $zip = codela_theme_build_zip();
    if ( is_wp_error( $zip ) ) { $skin->error( $zip ); $skin->footer(); exit; }
    $inject = static function( $value ) use ( $zip ) {
        $value = is_object( $value ) ? clone $value : new stdClass();
        $value->response['codela-storefront'] = [ 'theme' => 'codela-storefront', 'new_version' => codela_theme_package_version(), 'url' => 'https://codela.dev', 'package' => $zip ];
        return $value;
    };
    try {
        if ( 'update' === $operation ) {
            add_filter( 'site_transient_update_themes', $inject, 999 );
            $result = $upgrader->upgrade( 'codela-storefront' );
        } else {
            $result = $upgrader->install( $zip );
        }
    } finally {
        remove_filter( 'site_transient_update_themes', $inject, 999 );
        wp_delete_file( $zip );
    }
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



