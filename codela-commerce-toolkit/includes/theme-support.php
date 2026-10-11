<?php
/** Codela's optional theme bridge. No theme is installed or activated on load. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'CODELA_THEME_API_VERSION', '1.0.0' );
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
function codela_theme_settings_sections(): array {
    $theme = wp_get_theme( 'codela-storefront' );
    if ( ! $theme->exists() || 'codela-storefront' !== $theme->get( 'TextDomain' ) ) { return []; }
    $file = $theme->get_stylesheet_directory() . '/config/settings.json';
    if ( ! is_file( $file ) || ! is_readable( $file ) || is_link( $file ) || filesize( $file ) > 16384 ) { return []; }
    $schema = json_decode( file_get_contents( $file ), true );
    if ( ! is_array( $schema ) || 1 !== ( $schema['schema_version'] ?? null ) || ! is_array( $schema['sections'] ?? null ) ) { return []; }
    $sections = [];
    $seen_fields = [];
    foreach ( array_slice( $schema['sections'], 0, 12 ) as $section ) {
        if ( ! is_array( $section ) || ! is_string( $section['id'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $section['id'] ) || ! is_string( $section['label'] ?? null ) || ! is_array( $section['fields'] ?? null ) ) { continue; }
        $id = $section['id'];
        if ( isset( $sections[ $id ] ) ) { continue; }
        $fields = [];
        foreach ( array_slice( $section['fields'], 0, 20 ) as $field ) {
            if ( ! is_array( $field ) || ! is_string( $field['id'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_]{0,39}$/D', $field['id'] ) || ! is_string( $field['label'] ?? null ) || ! in_array( $field['type'] ?? '', [ 'text', 'menu', 'product', 'checkbox' ], true ) ) { continue; }
            $key = $field['id'];
            if ( isset( $seen_fields[ $key ] ) ) { continue; }
            $seen_fields[ $key ] = true;
            $fields[ $key ] = [
                'id' => $key,
                'label' => sanitize_text_field( $field['label'] ),
                'type' => $field['type'],
                'default' => 'checkbox' === $field['type'] && true === ( $field['default'] ?? false ),
                'description' => sanitize_text_field( is_string( $field['description'] ?? null ) ? $field['description'] : '' ),
                'placeholder' => sanitize_text_field( is_string( $field['placeholder'] ?? null ) ? $field['placeholder'] : '' ),
                'maxlength' => max( 1, min( 200, absint( $field['maxlength'] ?? 100 ) ) ),
            ];
        }
        if ( $fields ) {
            $sections[ $id ] = [
                'id' => $id,
                'label' => sanitize_text_field( $section['label'] ),
                'description' => sanitize_text_field( is_string( $section['description'] ?? null ) ? $section['description'] : '' ),
                'fields' => $fields,
            ];
        }
    }
    return $sections;
}

/** Update only one declared section, preserving settings in other sections. */
function codela_theme_save_section( string $section_id, $submitted ): bool {
    $sections = codela_theme_settings_sections();
    if ( ! isset( $sections[ $section_id ] ) || ! is_array( $submitted ) ) { return false; }
    $values = get_option( 'codela_theme_settings', [] );
    $values = is_array( $values ) ? $values : [];
    foreach ( $sections[ $section_id ]['fields'] as $field ) {
        $key = $field['id'];
        $raw = $submitted[ $key ] ?? '';
        if ( ! is_scalar( $raw ) ) { return false; }
        if ( 'checkbox' === $field['type'] ) {
            if ( ! in_array( $raw, [ '', '0', '1', 0, 1, false, true ], true ) ) { return false; }
            $values[ $key ] = in_array( $raw, [ '1', 1, true ], true );
        } elseif ( 'text' === $field['type'] ) {
            $clean = sanitize_text_field( wp_unslash( (string) $raw ) );
            $values[ $key ] = function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, $field['maxlength'] ) : substr( $clean, 0, $field['maxlength'] );
        } elseif ( 'menu' === $field['type'] ) {
            $menu = absint( $raw );
            $values[ $key ] = $menu && wp_get_nav_menu_object( $menu ) ? $menu : 0;
        } elseif ( 'product' === $field['type'] ) {
            $product = absint( $raw );
            $values[ $key ] = 'product' === get_post_type( $product ) && 'publish' === get_post_status( $product ) ? $product : 0;
        }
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

