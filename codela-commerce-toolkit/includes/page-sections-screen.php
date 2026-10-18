<?php
/** Independent Codela UI over the native WordPress page/editor data stores. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function codela_sections_panel_url( int $id ): string {
    return add_query_arg( [ 'page' => 'codela-page-layout', 'post' => $id ], admin_url( 'admin.php' ) );
}

/** Only layout-owned pages redirect; mixed or ordinary page content stays untouched. */
function codela_sections_layout_page( $post ): bool {
    $post = get_post( $post );
    if ( ! $post || 'page' !== $post->post_type ) { return false; }
    $blocks = array_values( array_filter( parse_blocks( $post->post_content ), static function( $block ) {
        return ! empty( $block['blockName'] ) || '' !== trim( $block['innerHTML'] ?? '' );
    } ) );
    return 1 === count( $blocks ) && 'codela/page-layout' === $blocks[0]['blockName'];
}

add_filter( 'get_edit_post_link', static function( $link, $id, $context ) {
    if ( isset( $_GET['codela_standard_editor'] ) || ! codela_sections_layout_page( $id ) ) { return $link; }
    $url = codela_sections_panel_url( (int) $id );
    return 'display' === $context ? esc_url( $url ) : $url;
}, 10, 3 );

add_action( 'load-post.php', static function() {
    if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || isset( $_GET['codela_standard_editor'] ) || 'edit' !== ( $_GET['action'] ?? 'edit' ) ) { return; }
    $id = absint( $_GET['post'] ?? 0 );
    if ( $id && current_user_can( 'edit_post', $id ) && codela_sections_layout_page( $id ) ) {
        wp_safe_redirect( codela_sections_panel_url( $id ) ); exit;
    }
} );

add_action( 'admin_post_codela_layout_new', static function() {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'edit_pages' ) ) { wp_die( 'Yetkiniz yok.', '', [ 'response' => 403 ] ); }
    check_admin_referer( 'codela_layout_new' );
    $root = codela_sections_root_block( [] );
    $id = wp_insert_post( [ 'post_type' => 'page', 'post_title' => 'Yeni Codela Sayfası', 'post_status' => 'draft', 'post_content' => wp_slash( serialize_block( $root ) ) ], true );
    if ( is_wp_error( $id ) ) { wp_die( esc_html( $id->get_error_message() ) ); }
    wp_safe_redirect( codela_sections_panel_url( $id ) ); exit;
} );

add_action( 'admin_menu', static function() {
    $hook = add_submenu_page( null, 'Codela Sayfa Düzeni', 'Codela Sayfa Düzeni', 'edit_pages', 'codela-page-layout', 'codela_sections_panel_render' );
    add_action( 'load-' . $hook, 'codela_sections_panel_prepare' );
} );

function codela_sections_panel_prepare(): void {
    $id = absint( $_GET['post'] ?? 0 ); $post = get_post( $id );
    if ( ! $post || 'page' !== $post->post_type || ! current_user_can( 'edit_post', $id ) || 'trash' === $post->post_status ) { wp_die( 'Bu sayfayı düzenleme yetkiniz yok.', '', [ 'response' => 403 ] ); }
    if ( ! codela_sections_layout_page( $post ) ) { wp_die( 'Bu sayfa normal WordPress içeriği içeriyor. Mevcut içerik korunur; standart sayfa düzenleyicisini kullanın.', '', [ 'response' => 400 ] ); }
    if ( ! function_exists( 'wp_check_post_lock' ) ) { require_once ABSPATH . 'wp-admin/includes/post.php'; }
    if ( wp_check_post_lock( $id ) ) { wp_die( 'Bu sayfa başka bir kullanıcı tarafından düzenleniyor. Düzenleme kilidi açılınca tekrar deneyin.', '', [ 'response' => 409 ] ); }
    $lock = wp_set_post_lock( $id );
    $request = new WP_REST_Request( 'GET', '/wp/v2/pages/' . $id ); $request->set_param( 'context', 'edit' );
    $response = rest_do_request( $request );
    if ( $response->is_error() ) { wp_die( 'Sayfa verisi yüklenemedi.', '', [ 'response' => 403 ] ); }
    $context = new WP_Block_Editor_Context( [ 'post' => $post ] );
    $settings = get_block_editor_settings( [ 'allowedBlockTypes' => [ 'codela/page-layout', 'codela/section-hero', 'codela/section-categories', 'codela/section-products', 'codela/section-promo' ] ], $context );
    $settings['autosaveInterval'] = AUTOSAVE_INTERVAL;
    $settings['styles'] = []; $settings['postLock'] = [ 'isLocked' => false, 'activePostLock' => implode( ':', $lock ) ];
    $revisions = wp_get_post_revisions( $id, [ 'numberposts' => 1 ] ); $revision = $revisions ? reset( $revisions ) : null;
    $config = [
        'standalone' => true, 'postId' => $id, 'post' => $response->get_data(), 'settings' => $settings,
        'variants' => codela_sections_variants(), 'supported' => current_theme_supports( 'codela-page-sections' ),
        'canPublish' => current_user_can( get_post_type_object( 'page' )->cap->publish_posts ),
        'postLock' => implode( ':', $lock ), 'maxSections' => 10, 'maxProducts' => 48,
        'pagesUrl' => current_user_can( 'manage_options' ) ? codela_theme_admin_url( 'pages' ) : admin_url( 'edit.php?post_type=page' ),
        'revisionUrl' => $revision ? admin_url( 'revision.php?revision=' . $revision->ID ) : '',
    ];
    add_action( 'admin_enqueue_scripts', static function() use ( $id, $config ) {
        wp_enqueue_media( [ 'post' => $id ] );
        wp_enqueue_script( 'heartbeat' );
        wp_enqueue_script( 'codela-page-sections-editor' );
        wp_enqueue_style( 'codela-page-sections-editor' );
        wp_add_inline_script( 'codela-page-sections-editor', 'window.codelaPageSections=' . wp_json_encode( $config ) . ';', 'before' );
    } );
}

function codela_sections_panel_render(): void {
    echo '<div class="wrap codela-pages-screen"><div id="codela-page-layout-app"><p role="status">Codela sayfa düzeni yükleniyor…</p></div></div>';
}
