<?php
/** Page-owned layouts. Persistence belongs to core; presentation belongs to the active theme. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
define( 'CODELA_PAGE_SECTIONS_VERSION', '1.1.0' );
require_once __DIR__ . '/page-sections-schema.php';
require_once __DIR__ . '/page-sections-migration.php';
require_once __DIR__ . '/page-sections-screen.php';

add_action( 'init', static function() {
    $base = plugins_url( 'admin/assets/', CODELA_PLUGIN_DIR . 'codela-commerce-toolkit.php' );
    wp_register_script( 'codela-page-sections-editor', $base . 'js/page-sections-editor.js', [ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n', 'wp-plugins', 'wp-editor', 'wp-core-data', 'wp-media-utils', 'wp-hooks' ], CODELA_PAGE_SECTIONS_VERSION, true );
    wp_register_style( 'codela-page-sections-editor', $base . 'css/page-sections-editor.css', [ 'wp-components' ], CODELA_PAGE_SECTIONS_VERSION );
    $shared = [ 'api_version' => 3, 'editor_script' => 'codela-page-sections-editor', 'editor_style' => 'codela-page-sections-editor', 'supports' => [ 'html' => false, 'reusable' => false, 'customClassName' => false ] ];
    register_block_type( 'codela/page-layout', array_merge( $shared, [
        'attributes' => [ 'schemaVersion' => [ 'type' => 'integer', 'default' => 1 ] ],
        'provides_context' => [ 'codela/layoutVersion' => 'schemaVersion' ],
        'render_callback' => static function( $attrs, $content ) { return '<div class="codela-page-layout">' . $content . '</div>'; },
    ] ) );
    foreach ( [ 'hero', 'categories', 'products', 'promo' ] as $type ) {
        register_block_type( 'codela/section-' . $type, array_merge( $shared, [
            'parent' => [ 'codela/page-layout' ], 'uses_context' => [ 'codela/layoutVersion', 'postId' ],
            'attributes' => [ 'data' => [ 'type' => 'object', 'default' => [] ] ],
            'render_callback' => static function( $attrs, $content, $block ) use ( $type ) {
                if ( 1 !== ( $block->context['codela/layoutVersion'] ?? null ) ) { return ''; }
                $data = codela_sections_clean( $type, $attrs['data'] ?? [] );
                if ( is_wp_error( $data ) || ! $data['enabled'] ) { return ''; }
                $rendered = apply_filters( 'codela_render_page_section', null, $type, $data, (int) ( $block->context['postId'] ?? 0 ) );
                return is_string( $rendered ) ? $rendered : codela_sections_fallback( $type, $data );
            },
        ] ) );
    }
} );

/** Reject invalid roots BEFORE WordPress renders children or runs product queries. */
add_filter( 'pre_render_block', static function( $pre, $block ) {
    if ( 'codela/page-layout' !== ( $block['blockName'] ?? '' ) ) { return $pre; }
    return is_wp_error( codela_sections_validate_root( $block ) ) ? '' : $pre;
}, 10, 2 );

/** REST saves, including autosaves, fail with an actionable error instead of truncating content. */
add_filter( 'rest_pre_insert_page', static function( $post, $request ) {
    if ( is_wp_error( $post ) || ! isset( $post->post_content ) ) { return $post; }
    $error = codela_sections_validate_content( $post->post_content );
    return is_wp_error( $error ) ? $error : $post;
}, 10, 2 );

add_filter( 'wp_insert_post_empty_content', static function( $empty, $post ) {
    if ( 'page' !== ( $post['post_type'] ?? '' ) || ! isset( $post['post_content'] ) ) { return $empty; }
    return $empty || is_wp_error( codela_sections_validate_content( wp_unslash( $post['post_content'] ) ) );
}, 10, 2 );

add_filter( 'allowed_block_types_all', static function( $allowed, $context ) {
    if ( isset( $context->post ) && 'page' === $context->post->post_type ) { return $allowed; }
    $all = true === $allowed ? array_keys( WP_Block_Type_Registry::get_instance()->get_all_registered() ) : (array) $allowed;
    return array_values( array_filter( $all, static function( $name ) { return 'codela/page-layout' !== $name && 0 !== strpos( $name, 'codela/section-' ); } ) );
}, 10, 2 );

add_action( 'enqueue_block_editor_assets', static function() {
    $screen = get_current_screen();
    if ( ! $screen || 'page' !== $screen->post_type ) { return; }
    wp_enqueue_script( 'codela-page-sections-editor' );
    wp_enqueue_style( 'codela-page-sections-editor' );
    wp_add_inline_script( 'codela-page-sections-editor', 'window.codelaPageSections=' . wp_json_encode( [ 'variants' => codela_sections_variants(), 'supported' => current_theme_supports( 'codela-page-sections' ), 'maxSections' => 10, 'maxProducts' => 48, 'panelBaseUrl' => admin_url( 'admin.php?page=codela-page-layout' ) ] ) . ';', 'before' );
} );

/** Small authenticated, paginated picker; never embeds the whole category catalogue in the DOM. */
add_action( 'rest_api_init', static function() {
    register_rest_route( 'codela/v1', '/page-categories', [
        'methods' => 'GET',
        'permission_callback' => static function() { return current_user_can( 'edit_pages' ); },
        'args' => [ 'search' => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ], 'page' => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1 ], 'include' => [ 'type' => 'integer', 'default' => 0, 'minimum' => 0 ] ],
        'callback' => static function( $request ) {
            if ( ! taxonomy_exists( 'product_cat' ) ) { return rest_ensure_response( [] ); }
            $args = [ 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 20, 'offset' => ( $request['page'] - 1 ) * 20, 'search' => mb_substr( $request['search'], 0, 80 ) ];
            if ( $request['include'] ) { $args['include'] = [ $request['include'] ]; $args['search'] = ''; $args['offset'] = 0; }
            $terms = get_terms( $args );
            if ( is_wp_error( $terms ) ) { return $terms; }
            $result = array_map( static function( $term ) { return [ 'id' => (int) $term->term_id, 'name' => $term->name, 'parent' => (int) $term->parent ]; }, $terms );
            $response = rest_ensure_response( $result ); $response->header( 'Cache-Control', 'private, no-store' ); return $response;
        },
    ] );
} );

/** Safe theme-independent fallback. Product prices are always live Woo data, never snapshots. */
function codela_sections_fallback( string $type, array $data ): string {
    $out = $data['title'] ? '<h2>' . esc_html( $data['title'] ) . '</h2>' : '';
    if ( 'products' === $type ) { return $out; }
    foreach ( $data['items'] as $item ) {
        if ( empty( $item['enabled'] ) ) { continue; }
        $title = $item['title']; $url = $item['button_url'] ?? '';
        if ( 'categories' === $type ) {
            $term = get_term( $item['term_id'], 'product_cat' );
            if ( ! $term || is_wp_error( $term ) ) { continue; }
            $url = get_term_link( $term ); if ( is_wp_error( $url ) ) { continue; }
            $title = $title ?: $term->name;
        }
        $out .= '<article>' . ( $item['image_id'] ? wp_get_attachment_image( $item['image_id'], 'large', false, [ 'loading' => 'lazy' ] ) : '' ) . '<h3>' . esc_html( $title ) . '</h3>';
        $out .= $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $item['button_label'] ?? $title ) . '</a>' : '';
        $out .= '</article>';
    }
    return '<section>' . $out . '</section>';
}

