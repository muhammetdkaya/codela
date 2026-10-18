<?php
/** Explicit, reversible transition. Never overwrite an existing page or auto-publish content. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function codela_sections_legacy_blocks( array $settings ): array {
    $blocks = [];
    $make = static function( $type, $data ) use ( &$blocks ) {
        $data = array_merge( [ 'schemaVersion' => 1, 'id' => wp_generate_uuid4(), 'enabled' => true ], $data );
        $blocks[] = [ 'blockName' => 'codela/section-' . $type, 'attrs' => [ 'data' => $data ], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => [] ];
    };
    $items = [];
    foreach ( (array) ( $settings['homepage_slides'] ?? [] ) as $row ) {
        if ( ! is_array( $row ) ) { continue; } unset( $row['_id'] ); $row['id'] = wp_generate_uuid4(); $items[] = $row;
    }
    if ( $items ) { $make( 'hero', [ 'variant' => 'showcase', 'items' => $items ] ); }
    $items = [];
    foreach ( (array) ( $settings['homepage_categories'] ?? [] ) as $row ) {
        if ( ! is_array( $row ) ) { continue; } unset( $row['_id'] ); $row['id'] = wp_generate_uuid4(); $row['subtitle'] = $row['description'] ?? ''; unset( $row['description'] ); $items[] = $row;
    }
    if ( $items ) { $make( 'categories', [ 'variant' => 'grid', 'title' => $settings['homepage_categories_title'] ?? 'Kategorileri keşfet', 'enabled' => (bool) ( $settings['homepage_categories_enabled'] ?? true ), 'items' => $items ] ); }
    foreach ( (array) ( $settings['homepage_sections'] ?? [] ) as $row ) {
        if ( ! is_array( $row ) ) { continue; } unset( $row['_id'] ); $row['limit'] = (int) ( $row['limit'] ?? 4 ); $row['category_id'] = (int) ( $row['category_id'] ?? 0 ); $row['variant'] = 'grid'; $make( 'products', $row );
    }
    return $blocks;
}
function codela_sections_legacy_hash( array $settings ): string {
    $source = array_intersect_key( $settings, array_flip( [ 'homepage_mode', 'homepage_slides', 'homepage_categories', 'homepage_categories_enabled', 'homepage_categories_title', 'homepage_sections' ] ) );
    return hash( 'sha256', wp_json_encode( $source ) );
}
function codela_sections_root_block( array $children ): array {
    return [ 'blockName' => 'codela/page-layout', 'attrs' => [ 'schemaVersion' => 1 ], 'innerBlocks' => $children, 'innerHTML' => '', 'innerContent' => array_fill( 0, count( $children ), null ) ];
}
add_action( 'admin_post_codela_layout_migrate', static function() {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_pages' ) ) { wp_die( 'Yetkiniz yok.', '', [ 'response' => 403 ] ); }
    check_admin_referer( 'codela_layout_migrate' );
    $settings = codela_theme_settings(); $hash = codela_sections_legacy_hash( $settings ); $state = get_option( 'codela_layout_migration', [] );
    if ( ! empty( $state['page_id'] ) && get_post( $state['page_id'] ) && 'trash' !== get_post_status( $state['page_id'] ) && ( $state['source_hash'] ?? '' ) === $hash ) { wp_safe_redirect( get_edit_post_link( $state['page_id'], 'raw' ) ); exit; }
    $root = codela_sections_root_block( codela_sections_legacy_blocks( $settings ) );
    $valid = codela_sections_validate_root( $root ); if ( is_wp_error( $valid ) ) { wp_die( esc_html( $valid->get_error_message() ) ); }
    $id = wp_insert_post( [ 'post_type' => 'page', 'post_title' => 'Ana Sayfa', 'post_status' => 'draft', 'post_content' => '', 'meta_input' => [ '_codela_layout_source' => $hash, '_codela_page_layout' => wp_slash( serialize_block( $root ) ) ] ], true );
    if ( is_wp_error( $id ) ) { wp_die( esc_html( $id->get_error_message() ) ); }
    update_option( 'codela_layout_migration', [ 'page_id' => $id, 'source_hash' => $hash, 'previous' => [ 'show_on_front' => get_option( 'show_on_front' ), 'page_on_front' => get_option( 'page_on_front' ), 'homepage_mode' => $settings['homepage_mode'] ?? 'legacy' ], 'snapshot' => $settings, 'activated' => false ], false );
    wp_safe_redirect( get_edit_post_link( $id, 'raw' ) ); exit;
} );
add_action( 'admin_post_codela_layout_activate', static function() {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) { wp_die( 'Yetkiniz yok.', '', [ 'response' => 403 ] ); }
    check_admin_referer( 'codela_layout_activate' );
    $state = get_option( 'codela_layout_migration', [] ); $id = (int) ( $state['page_id'] ?? 0 ); $post = get_post( $id );
    if ( ! $post || ! current_user_can( 'edit_post', $id ) || 'publish' !== $post->post_status || ! has_block( 'codela/page-layout', codela_sections_page_content( $post ) ) || is_wp_error( codela_sections_validate_content( codela_sections_page_content( $post ) ) ) || ! current_theme_supports( 'codela-page-sections' ) ) { wp_die( 'Önce düzeni önizleyip sayfayı yayınlayın.', '', [ 'response' => 400 ] ); }
    $settings = codela_theme_settings();
    if ( ! empty( $state['activated'] ) ) { wp_safe_redirect( codela_theme_admin_url( 'pages' ) ); exit; }
    if ( ( $state['source_hash'] ?? '' ) !== codela_sections_legacy_hash( $settings ) ) { wp_die( 'Eski ana sayfa ayarları değişmiş. Yeni taslağı karşılaştırın.', '', [ 'response' => 409 ] ); }
    if ( (int) get_option( 'page_on_front' ) !== (int) $state['previous']['page_on_front'] || get_option( 'show_on_front' ) !== $state['previous']['show_on_front'] ) { wp_die( 'Ana sayfa ataması taslak hazırlanırken değişmiş. Önce atamayı kontrol edin.', '', [ 'response' => 409 ] ); }
    // Snapshot is retained. No source page content or old option data is deleted.
    $state['activated'] = true; update_option( 'codela_layout_migration', $state, false );
    update_option( 'page_on_front', $id ); update_option( 'show_on_front', 'page' ); $settings['homepage_mode'] = 'page_content'; update_option( 'codela_theme_settings', $settings, false );
    wp_safe_redirect( codela_theme_admin_url( 'pages' ) ); exit;
} );
add_action( 'admin_post_codela_layout_rollback', static function() {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) { wp_die( 'Yetkiniz yok.', '', [ 'response' => 403 ] ); }
    check_admin_referer( 'codela_layout_rollback' ); $state = get_option( 'codela_layout_migration', [] );
    if ( empty( $state['activated'] ) || (int) get_option( 'page_on_front' ) !== (int) $state['page_id'] ) { wp_die( 'Ana sayfa ataması değişmiş; otomatik geri dönüş durduruldu.', '', [ 'response' => 409 ] ); }
    update_option( 'page_on_front', $state['previous']['page_on_front'] ); update_option( 'show_on_front', $state['previous']['show_on_front'] );
    $settings = codela_theme_settings(); $settings['homepage_mode'] = $state['previous']['homepage_mode']; update_option( 'codela_theme_settings', $settings, false );
    $state['activated'] = false; update_option( 'codela_layout_migration', $state, false );
    wp_safe_redirect( codela_theme_admin_url( 'pages' ) ); exit;
} );

function codela_sections_admin_pages(): void {
    $state = get_option( 'codela_layout_migration', [] ); $front = (int) get_option( 'page_on_front' );
    echo '<div class="cdl-card"><div class="cdl-card-head"><h3>Sayfa düzenleri</h3><p class="sub">Vitrin, kategori, ürün ve tanıtımları aynı sayfada sıralayın. Taslak, önizleme ve revizyonlar sayfaya aittir.</p></div><div class="cdl-card-body">';
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="codela_layout_new">';
    wp_nonce_field( 'codela_layout_new' );
    echo '<button class="button button-primary" type="submit">Yeni Codela sayfası</button> <a class="button" href="' . esc_url( admin_url( 'edit.php?post_type=page' ) ) . '">Tüm sayfalar</a></form>';
    if ( $front && current_user_can( 'edit_post', $front ) ) { echo '<p><a href="' . esc_url( get_edit_post_link( $front, 'raw' ) ) . '">Geçerli ana sayfayı düzenle →</a></p>'; }
    echo '<h4>Mevcut ana sayfayı taşı</h4><p>Görselleriniz ve seçimleriniz yeni bir taslağa aktarılır. Mevcut sayfa ve canlı görünüm değişmez. Taslağı yayınladıktan sonra burada ana sayfa olarak kullanabilirsiniz.</p>';
    $form = static function( $action, $label ) { echo '<form class="cdl-layout-action" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">'; wp_nonce_field( $action ); echo '<button class="button" type="submit">' . esc_html( $label ) . '</button></form>'; };
    $form( 'codela_layout_migrate', 'Mevcut içerikten taslak hazırla' );
    if ( ! empty( $state['page_id'] ) && get_post( $state['page_id'] ) ) {
        echo '<p><a href="' . esc_url( get_edit_post_link( $state['page_id'], 'raw' ) ) . '">Aktarılan sayfayı düzenle / önizle →</a></p>';
        if ( empty( $state['activated'] ) ) { $form( 'codela_layout_activate', 'Yayınlanan taslağı ana sayfa yap' ); } else { $form( 'codela_layout_rollback', 'Önceki ana sayfa atamasına dön' ); }
    }
    echo '</div></div>';
}

