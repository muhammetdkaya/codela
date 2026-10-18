<?php
/** Native page metabox. WordPress keeps ownership of its editor, saves and locks. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const CODELA_LAYOUT_META = '_codela_page_layout';

/** A single serialized layout root; arbitrary text, nesting and sibling blocks are rejected. */
function codela_sections_validate_meta( $value ) {
    if ( '' === $value ) { return true; }
    if ( ! is_string( $value ) || strlen( $value ) > 1048576 ) { return codela_sections_error( 'Sayfa düzeni boyutu geçersiz.' ); }
    $blocks = array_values( array_filter( parse_blocks( $value ), static function( $block ) {
        return ! empty( $block['blockName'] ) || '' !== trim( $block['innerHTML'] ?? '' );
    } ) );
    if ( 1 !== count( $blocks ) || 'codela/page-layout' !== $blocks[0]['blockName'] ) { return codela_sections_error( 'Sayfa düzeninde tek Codela kökü olmalı.' ); }
    if ( '' !== trim( $blocks[0]['innerHTML'] ?? '' ) ) { return codela_sections_error( 'Düzen alanı yalnız bölüm verisi içerebilir.' ); }
    return codela_sections_validate_root( $blocks[0] );
}

add_action( 'init', static function() {
    register_post_meta( 'page', CODELA_LAYOUT_META, [
        'type' => 'string', 'single' => true, 'default' => '', 'show_in_rest' => true,
        'revisions_enabled' => true,
        'auth_callback' => static function( $allowed, $key, $id ) { return current_user_can( 'edit_post', $id ); },
    ] );
} );

/** Shared content contract for the theme's asset scan and the native frontend renderer. */
function codela_sections_page_content( $post ): string {
    $post = get_post( $post );
    if ( ! $post ) { return ''; }
    $content = (string) $post->post_content;
    // Existing block layouts keep rendering until an explicit move in the panel is saved.
    if ( 'page' !== $post->post_type || has_block( 'codela/page-layout', $post ) ) { return $content; }
    $layout = get_post_meta( $post->ID, CODELA_LAYOUT_META, true );
    return is_string( $layout ) && ! is_wp_error( codela_sections_validate_meta( $layout ) ) ? $content . $layout : $content;
}
add_filter( 'the_content', static function( $content ) {
    if ( is_admin() || ! is_singular( 'page' ) || ! in_the_loop() || ! is_main_query() || post_password_required( get_the_ID() ) || has_block( 'codela/page-layout', $content ) ) { return $content; }
    $layout = get_post_meta( get_the_ID(), CODELA_LAYOUT_META, true );
    // Append after core formats the original text. Feeding layout block comments to
    // do_blocks earlier would disable wpautop for ordinary Classic paragraphs.
    if ( is_string( $layout ) && '' !== $layout && ! is_wp_error( codela_sections_validate_meta( $layout ) ) ) {
        foreach ( parse_blocks( $layout ) as $root ) {
            if ( 'codela/page-layout' === ( $root['blockName'] ?? '' ) ) { return $content . render_block( $root ); }
        }
    }
    return $content;
}, 20 );


/**
 * Block templates may render core/post-content outside the classic main loop.
 * The_content above remains the Classic fallback; this block-level hook uses
 * WordPress's own post-content rendering and attaches the same validated meta
 * only when the regular content filter did not already add it.
 */
add_filter( 'render_block_core/post-content', static function( $html, $block, $instance ) {
    if ( is_admin() || ! is_singular( 'page' ) || ! $instance instanceof WP_Block || str_contains( $html, 'codela-page-layout' ) ) { return $html; }
    $id = absint( $instance->context['postId'] ?? 0 );
    if ( ! $id || $id !== (int) get_queried_object_id() || post_password_required( $id ) ) { return $html; }
    $layout = get_post_meta( $id, CODELA_LAYOUT_META, true );
    if ( ! is_string( $layout ) || '' === $layout || is_wp_error( codela_sections_validate_meta( $layout ) ) ) { return $html; }
    $post = get_post( $id );
    if ( ! $post || has_block( 'codela/page-layout', $post ) ) { return $html; }
    foreach ( parse_blocks( $layout ) as $root ) {
        if ( 'codela/page-layout' === ( $root['blockName'] ?? '' ) ) { return $html . render_block( $root ); }
    }
    return $html;
}, 20, 3 );

add_action( 'add_meta_boxes_page', static function( $post ) {
    add_meta_box( 'codela-page-layout', 'Codela Sayfa Yerleşimi', static function( $post ) {
        echo '<div id="codela-page-layout-app"><p role="status">Sayfa yerleşimi yükleniyor…</p></div>';
        // A page owns its sections; editing a page never silently replaces the public homepage.
        $front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
        if ( 'publish' !== $post->post_status ) {
            echo '<p class="cdl-layout-help" role="status">Bu sayfa henüz yayımlanmadı. Bölümler ziyaretçilere ancak sayfayı yayımladığınızda görünür.</p>';
        } elseif ( $front === (int) $post->ID ) {
            echo '<p class="cdl-layout-help" role="status">Bu sayfa aktif ana sayfadır. Kaydettiğiniz yerleşimler sitenin ana sayfasında görünür.</p>';
        } else {
            echo '<p class="cdl-layout-help" role="status">Bu sayfa ana sayfa olarak atanmadı. Yerleşimler yalnızca bu sayfanın kendi adresinde görünür. ';
            echo '<a href="' . esc_url( get_permalink( $post ) ) . '" target="_blank" rel="noopener noreferrer">Sayfayı görüntüle</a>. ';
            if ( current_user_can( 'manage_options' ) ) {
                echo 'Ana sayfada göstermek için <a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">Ayarlar → Okuma</a> bölümünden bu sayfayı ana sayfa olarak seçin.';
            }
            echo '</p>';
        }
        if ( ! use_block_editor_for_post( $post ) ) {
            wp_nonce_field( 'codela_page_layout', 'codela_page_layout_nonce' );
            echo '<input type="hidden" id="codela-page-layout-value" name="codela_page_layout" value="' . esc_attr( get_post_meta( $post->ID, CODELA_LAYOUT_META, true ) ) . '">';
        }
    }, 'page', 'normal', 'high', [ '__block_editor_compatible_meta_box' => true ] );
} );

add_filter( 'wp_insert_post_empty_content', static function( $empty, $post ) {
    if ( 'page' !== ( $post['post_type'] ?? '' ) || ! isset( $_POST['codela_page_layout_nonce'], $_POST['codela_page_layout'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['codela_page_layout_nonce'] ) ), 'codela_page_layout' ) ) { return $empty; }
    $value = wp_unslash( $_POST['codela_page_layout'] );
    return $empty || is_wp_error( codela_sections_validate_meta( $value ) ) || ( '' !== $value && has_block( 'codela/page-layout', wp_unslash( $post['post_content'] ?? '' ) ) );
}, 10, 2 );

/** Classic editor submits the same field with the page's own form. REST uses native meta. */
add_action( 'save_post_page', static function( $id ) {
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE || wp_is_post_revision( $id ) || ! isset( $_POST['codela_page_layout_nonce'], $_POST['codela_page_layout'] ) || ! current_user_can( 'edit_post', $id ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['codela_page_layout_nonce'] ) ), 'codela_page_layout' ) ) { return; }
    $value = wp_unslash( $_POST['codela_page_layout'] );
    if ( is_wp_error( codela_sections_validate_meta( $value ) ) ) { return; }
    update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $value ) );
} );

add_action( 'admin_enqueue_scripts', static function( $hook ) {
    if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) { return; }
    $screen = get_current_screen(); $post = get_post();
    if ( ! $screen || 'page' !== $screen->post_type || ! $post || ! current_user_can( 'edit_post', $post->ID ) ) { return; }
    wp_enqueue_media( [ 'post' => $post->ID ] );
    wp_enqueue_script( 'codela-page-sections-editor' ); wp_enqueue_style( 'codela-page-sections-editor' );
    $config = [ 'variants' => codela_sections_variants(), 'supported' => current_theme_supports( 'codela-page-sections' ), 'maxSections' => 10, 'maxProducts' => 48,
        'metaKey' => CODELA_LAYOUT_META, 'classic' => ! use_block_editor_for_post( $post ), 'postId' => $post->ID,
    ];
    wp_add_inline_script( 'codela-page-sections-editor', 'window.codelaPageSections=' . wp_json_encode( $config ) . ';', 'before' );
} );

/** Codela's list is only a shortcut to the normal WordPress page editor. */
add_action( 'admin_post_codela_layout_new', static function() {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'edit_pages' ) ) { wp_die( 'Yetkiniz yok.', '', [ 'response' => 403 ] ); }
    check_admin_referer( 'codela_layout_new' );
    $id = wp_insert_post( [ 'post_type' => 'page', 'post_title' => 'Yeni Sayfa', 'post_status' => 'draft', 'post_content' => '' ], true );
    if ( is_wp_error( $id ) ) { wp_die( esc_html( $id->get_error_message() ) ); }
    wp_safe_redirect( get_edit_post_link( $id, 'raw' ) ); exit;
} );
// Retain old bookmarks as a one-way compatibility link; never redirect post.php away.
add_action( 'admin_menu', static function() {
    $hook = add_submenu_page( null, 'Codela Sayfa Yerleşimi', 'Codela Sayfa Yerleşimi', 'edit_pages', 'codela-page-layout', '__return_null' );
    add_action( 'load-' . $hook, static function() {
        $id = absint( $_GET['post'] ?? 0 );
        if ( ! $id || 'page' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) { wp_die( 'Yetkiniz yok.', '', [ 'response' => 403 ] ); }
        wp_safe_redirect( get_edit_post_link( $id, 'raw' ) ); exit;
    } );
} );
