<?php
/** Explicit activation of an already installed starter template. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** A preset is content, not an always-on site mode. */
function codela_theme_preset_activation_state( string $preset ): array {
    if ( 'agency' === $preset ) {
        $state = get_option( 'codela_agency_demo_state_v1', [] );
        return [ 'done' => ! empty( $state['done'] ), 'page' => (int) ( $state['pages']['home'] ?? 0 ),
            'menu' => (int) ( $state['menu'] ?? 0 ),
            'installed_version' => ! empty( $state['done'] ) ? (string) ( $state['starter_version'] ?? '' ) : '' ];
    }
    if ( 'commerce' === $preset ) {
        $state = get_option( 'codela_storefront_demo', [] );
        return [ 'done' => ! empty( $state['done'] ), 'page' => (int) ( $state['page']['home'] ?? 0 ),
            'menu' => (int) ( $state['menu']['main'] ?? 0 ),
            'installed_version' => ! empty( $state['done'] ) ? (string) ( $state['version'] ?? '' ) : '' ];
    }
    return [];
}
function codela_theme_preset_is_active( string $preset ): bool {
    $state = codela_theme_preset_activation_state( $preset );
    return ! empty( $state['done'] ) && ! empty( $state['page'] )
        && 'page' === get_option( 'show_on_front' )
        && (int) get_option( 'page_on_front' ) === $state['page'];
}
function codela_theme_preset_activate( string $preset ): array {
    if ( ! in_array( $preset, [ 'agency', 'commerce' ], true ) ) {
        throw new InvalidArgumentException( 'Geçersiz başlangıç şablonu.' );
    }
    if ( 'codela-storefront' !== get_template() ) {
        throw new RuntimeException( 'Codela Storefront etkin değil.' );
    }
    // The same installer lock ensures no administrator can switch the homepage
    // while a different demo is still importing pages.
    $token = codela_theme_demo_lock();
    try {
        $state = codela_theme_preset_activation_state( $preset );
        if ( empty( $state['done'] ) || ! $state['page'] || ! $state['menu'] ) {
            throw new RuntimeException( 'Önce başlangıç şablonunu yükleyin.' );
        }
        $page = get_post( $state['page'] );
        $menu = wp_get_nav_menu_object( $state['menu'] );
        if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status
            || post_password_required( $page ) || ! $menu ) {
            throw new RuntimeException( 'Şablonun ana sayfası veya menüsü eksik. İçerikleri kontrol edin.' );
        }
        update_option( 'show_on_front', 'page' );
        update_option( 'page_on_front', $state['page'] );
        $locations = get_theme_mod( 'nav_menu_locations', [] );
        $locations['primary'] = $state['menu'];
        set_theme_mod( 'nav_menu_locations', $locations );
        return [ 'preset' => $preset, 'home' => get_permalink( $state['page'] ),
            'message' => 'Şablon ana sayfa ve menü olarak etkinleştirildi.' ];
    } finally {
        codela_theme_demo_unlock( $token );
    }
}

if ( is_admin() ) {
    add_action( 'wp_ajax_codela_theme_preset_activate', static function() {
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
            wp_send_json_error( [ 'message' => 'POST isteği gerekli.' ], 405 );
        }
        check_ajax_referer( 'codela_theme_demo', 'nonce' );
        foreach ( [ 'manage_options', 'edit_theme_options', 'publish_pages' ] as $cap ) {
            if ( ! current_user_can( $cap ) ) {
                wp_send_json_error( [ 'message' => 'Şablonu seçme yetkiniz yok.' ], 403 );
            }
        }
        $preset = sanitize_key( wp_unslash( $_POST['preset'] ?? '' ) );
        try {
            wp_send_json_success( codela_theme_preset_activate( $preset ) );
        } catch ( Throwable $error ) {
            wp_send_json_error( [ 'message' => $error->getMessage() ], 409 );
        }
    } );
}
