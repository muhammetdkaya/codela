<?php
/** Page-owned layouts. Persistence belongs to core; presentation belongs to the active theme. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
define( 'CODELA_PAGE_SECTIONS_VERSION', '1.6.4' );
require_once __DIR__ . '/page-sections-schema.php';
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
    foreach ( array_keys( codela_sections_variants() ) as $type ) {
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
    if ( is_wp_error( $post ) ) { return $post; }
    $meta = $request->get_param( 'meta' );
    if ( is_array( $meta ) && array_key_exists( CODELA_LAYOUT_META, $meta ) ) {
        $valid = codela_sections_validate_meta( $meta[ CODELA_LAYOUT_META ] );
        if ( is_wp_error( $valid ) ) { return $valid; }
        $content = $post->post_content ?? get_post_field( 'post_content', $post->ID ?? 0 );
        if ( '' !== $meta[ CODELA_LAYOUT_META ] && has_block( 'codela/page-layout', $content ) ) { return codela_sections_error( 'Önce mevcut düzeni alt panele taşıyın.' ); }
    }
    if ( ! isset( $post->post_content ) ) { return $post; }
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
    if ( in_array( $type, [ 'story', 'info', 'contact', 'agency-cards', 'agency-scroll', 'agency-services', 'agency-detail', 'agency-contact-bento', 'agency-project', 'agency-process' ], true ) ) { return codela_sections_content_fallback( $type, $data ); }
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




/** Semantic, script-free content fallback; theme decorates through its existing renderer. */
function codela_sections_contact_rows( array $data ): array {
    $rows = [];
    foreach ( [ 'phone' => __( 'Telefon', 'codela-commerce-toolkit' ), 'email' => __( 'E-posta', 'codela-commerce-toolkit' ), 'address' => __( 'Adres', 'codela-commerce-toolkit' ), 'hours' => __( 'Çalışma saatleri', 'codela-commerce-toolkit' ) ] as $key => $label ) {
        if ( empty( $data[ $key ] ) ) { continue; }
        $url = 'phone' === $key ? 'tel:' . preg_replace( '/[^+0-9]/', '', $data[ $key ] ) : ( 'email' === $key ? 'mailto:' . $data[ $key ] : '' );
        $value = esc_html( $data[ $key ] );
        $rows[] = '<div class="codela-contact-row"><dt>' . esc_html( $label ) . '</dt><dd>' . ( $url ? '<a href="' . esc_url( $url ) . '">' . $value . '</a>' : $value ) . '</dd></div>';
    }
    return $rows;
}
function codela_sections_content_fallback( string $type, array $data ): string {
    $body = '';
    if ( 'contact' === $type ) {
        $rows = codela_sections_contact_rows( $data );
        $body = $rows ? '<dl class="codela-contact-list">' . implode( '', $rows ) . '</dl>' : '';
        if ( $data['directions_url'] ) { $body .= '<a href="' . esc_url( $data['directions_url'] ) . '">' . esc_html__( 'Yol tarifi al', 'codela-commerce-toolkit' ) . '</a>'; }
    } else {
        foreach ( $data['items'] as $item ) {
            if ( ! $item['enabled'] || ! $item['title'] && ! $item['body'] ) { continue; }
            $body .= '<article>' . ( 'story' === $type && $item['image_id'] ? wp_get_attachment_image( $item['image_id'], 'large', false, [ 'loading' => 'lazy' ] ) : '' );
            $body .= ( $item['title'] ? '<h3>' . esc_html( $item['title'] ) . '</h3>' : '' ) . ( $item['body'] ? '<p style="white-space:pre-line">' . esc_html( $item['body'] ) . '</p>' : '' );
            if ( in_array( $type, [ 'story', 'info' ], true ) && ! empty( $item['button_url'] ) && ! empty( $item['button_label'] ) ) { $body .= '<a href="' . esc_url( $item['button_url'] ) . '">' . esc_html( $item['button_label'] ) . '</a>'; }
            $body .= '</article>';
        }
    }
    if ( ! $body ) { return ''; }
    return '<section>' . ( $data['title'] ? '<h2>' . esc_html( $data['title'] ) . '</h2>' : '' ) . ( $data['description'] ? '<p>' . esc_html( $data['description'] ) . '</p>' : '' ) . $body . '</section>';
}

