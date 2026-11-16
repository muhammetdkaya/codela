<?php
/** Read-only, database-free starter previews for the active block theme. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function codela_preset_preview_url( string $preset, string $page = 'home' ): string {
    if ( ! in_array( $preset, [ 'agency', 'commerce' ], true )
        || ! in_array( $page, [ 'home', 'hizmetler', 'hakkimizda', 'iletisim', 'about', 'contact' ], true ) ) { return ''; }
    return add_query_arg( [
        'codela_preset_preview' => $preset,
        'codela_preset_page' => $page,
        '_wpnonce' => wp_create_nonce( 'codela_preset_preview_' . $preset . '_' . $page ),
    ], home_url( '/' ) );
}

function codela_preset_preview_markup( string $preset, string $page ): string {
    if ( 'agency' === $preset && function_exists( 'codela_agency_demo_layout' ) ) {
        if ( 'home' === $page ) {
            return do_blocks( codela_agency_demo_layout( 'home' ) );
        }
        $patterns = [ 'hizmetler' => 'agency-services', 'hakkimizda' => 'agency-about', 'iletisim' => 'agency-contact' ];
        if ( isset( $patterns[ $page ] ) ) {
            return do_blocks( '<!-- wp:pattern {"slug":"codela-storefront/' . $patterns[ $page ] . '"} /-->' );
        }
    }
    if ( 'commerce' === $preset ) {
        // The installer is intentionally admin-only; load its pure layout
        // builder only for an authorized preview, never on ordinary visits.
        if ( ! function_exists( 'codela_theme_demo_layout' ) ) {
            require_once __DIR__ . '/theme-demo.php';
        }
        $state = get_option( CODELA_DEMO_STATE, [] );
        if ( is_array( $state ) && ! empty( $state['done'] )
            && in_array( $page, [ 'home', 'about', 'contact' ], true )
            && function_exists( 'codela_theme_demo_layout' ) ) {
            try {
                return do_blocks( codela_theme_demo_layout( $page, $state ) );
            } catch ( Throwable $error ) {
                // A stale installer manifest must not break a read-only preview.
            }
        }
        return '<section class="codela-preset-preview-placeholder"><h2>E-Ticaret başlangıç şablonu</h2>'
            . '<p>Örnek ürünler ve görseller yalnızca kurulum sırasında oluşturulur. '
            . 'Bu önizleme veritabanına örnek ürün veya sayfa yazmaz.</p></section>';
    }
    return '<p>Önizleme bulunamadı.</p>';
}

/** This special front-end route bypasses WordPress's public homepage template. */
add_filter( 'template_include', static function( $template ) {
    if ( ! isset( $_GET['codela_preset_preview'] ) ) { return $template; }
    $preset = sanitize_key( wp_unslash( $_GET['codela_preset_preview'] ) );
    $page = sanitize_key( wp_unslash( $_GET['codela_preset_page'] ?? 'home' ) );
    $nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );
    if ( ! in_array( $preset, [ 'agency', 'commerce' ], true )
        || ! in_array( $page, [ 'home', 'hizmetler', 'hakkimizda', 'iletisim', 'about', 'contact' ], true )
        || ! current_user_can( 'manage_options' )
        || ! wp_verify_nonce( $nonce, 'codela_preset_preview_' . $preset . '_' . $page )
        || 'codela-storefront' !== get_template() ) {
        wp_die( 'Önizleme yalnızca yetkili yönetici tarafından görüntülenebilir.', '', [ 'response' => 403 ] );
    }
    $GLOBALS['codela_preset_preview_context'] = [ 'preset' => $preset, 'page' => $page ];
    return CODELA_PLUGIN_DIR . 'includes/theme-preset-preview-template.php';
}, 99 );

add_filter( 'redirect_canonical', static function( $redirect ) {
    return isset( $_GET['codela_preset_preview'] ) ? false : $redirect;
} );

add_action( 'wp_enqueue_scripts', static function() {
    $context = $GLOBALS['codela_preset_preview_context'] ?? null;
    if ( ! is_array( $context ) || 'codela-storefront' !== get_template() ) { return; }
    $uri = get_template_directory_uri() . '/assets/';
    $version = wp_get_theme( 'codela-storefront' )->get( 'Version' );
    wp_enqueue_style( 'codela-storefront-sections', $uri . 'styles/sections.css', [ 'codela-storefront-components' ], $version );
    if ( 'commerce' === $context['preset'] ) {
        wp_enqueue_style( 'codela-storefront-catalog' );
        wp_enqueue_style( 'codela-storefront-gallery' );
        wp_enqueue_script( 'codela-storefront-gallery-horizontal',
            $uri . 'scripts/gallery-horizontal.js', [], $version, true );
    }
    if ( 'agency' === $context['preset'] ) {
        wp_enqueue_style( 'codela-storefront-agency', $uri . 'styles/agency.css', [], $version );
        wp_enqueue_script( 'codela-storefront-agency-widgets', $uri . 'scripts/agency-widgets.js', [], $version, true );
        if ( 'home' !== $context['page'] ) {
            wp_enqueue_script( 'codela-storefront-agency', $uri . 'scripts/agency.js', [], $version, true );
        }
    }
}, 99 );

add_action( 'send_headers', static function() {
    if ( ! isset( $_GET['codela_preset_preview'] ) ) { return; }
    nocache_headers();
    header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
} );
