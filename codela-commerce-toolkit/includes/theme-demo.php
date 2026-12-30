<?php
/** Resumable demo installation. Each request performs one bounded native WP/Woo operation. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
const CODELA_DEMO_STATE = 'codela_storefront_demo';
const CODELA_DEMO_IMAGES = 'https://raw.githubusercontent.com/muhammetdkaya/codela-storefront/main/demos/ev-dekorasyon/1.0.0/';

function codela_theme_demo_manifest(): array {
    static $cache = [];
    $slug = apply_filters( 'codela_demo_choice', get_option( CODELA_DEMO_STATE, [] )['slug'] ?? 'ev' );
    $file = in_array( $slug, [ 'giyim', 'kozmetik', 'genel' ], true ) ? 'presets/samples/' . $slug . '.json' : 'storefront-demo.json';
    if ( ! isset( $cache[ $file ] ) ) {
        $cache[ $file ] = json_decode( file_get_contents( CODELA_PLUGIN_DIR . 'data/' . $file ), true, 32, JSON_THROW_ON_ERROR );
    }
    return (array) apply_filters( 'codela_theme_demo_manifest', $cache[ $file ] );
}
function codela_theme_demo_requirements(): array {
    $demo = codela_theme_demo_manifest(); $theme = wp_get_theme( 'codela-storefront' ); $errors = [];
    if ( 'codela-storefront' !== get_template() || ! $theme->exists() || version_compare( $theme->get( 'Version' ), $demo['requires']['theme'], '<' ) ) { $errors[] = 'Codela Storefront ' . $demo['requires']['theme'] . '+ etkin olmalı.'; }
    if ( ! defined( 'CODELA_VERSION' ) || version_compare( CODELA_VERSION, $demo['requires']['codela'], '<' ) || ! function_exists( 'wc_get_product' ) || ! function_exists( 'codela_sections_validate_meta' ) ) { $errors[] = 'Güncel Codela ve WooCommerce etkin olmalı.'; }
    if ( is_multisite() ) { $errors[] = 'Demo kurulumu şu anda tek site içindir.'; }
    return $errors;
}
function codela_theme_demo_jobs(): array {
    $demo = codela_theme_demo_manifest(); $jobs = [];
    foreach ( $demo['images'] as $i => $item ) { $jobs[] = [ 'media', $i ]; }
    foreach ( $demo['categories'] as $i => $item ) { $jobs[] = [ 'category', $i ]; }
    foreach ( $demo['products'] as $i => $item ) { $jobs[] = [ 'product', $i ]; }
    foreach ( [ 'home', 'about', 'contact' ] as $key ) { $jobs[] = [ 'page', $key ]; }
    foreach ( [ 'shop', 'cart', 'checkout', 'myaccount' ] as $key ) { $jobs[] = [ 'woo', $key ]; }
    $jobs[] = [ 'menu', 'main' ]; $jobs[] = [ 'configure', 'site' ]; $jobs[] = [ 'verify', 'all' ];
    return $jobs;
}
function codela_theme_demo_key( string $type, string $key ): string {
    $demo = codela_theme_demo_manifest(); return $demo['id'] . ':' . $demo['version'] . ':' . $type . ':' . $key;
}
function codela_theme_demo_post( string $type, string $key, string $post_type ): int {
    $marker = codela_theme_demo_key( $type, $key );
    $ids = get_posts( [ 'post_type' => $post_type, 'post_status' => 'any', 'meta_key' => '_codela_demo_key', 'meta_value' => $marker, 'numberposts' => 2, 'fields' => 'ids', 'suppress_filters' => true ] );
    if ( count( $ids ) > 1 ) { throw new RuntimeException( 'Bu demo kaydı birden fazla bulundu: ' . $key ); }
    return (int) ( $ids[0] ?? 0 );
}
// START TRANSACTION alone succeeds even for MyISAM. Never convert a customer's tables.
function codela_theme_demo_check_storage(): void {
    global $wpdb;
    if ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) { return; }
    $tables = [ $wpdb->posts, $wpdb->postmeta, $wpdb->terms, $wpdb->termmeta, $wpdb->term_taxonomy, $wpdb->term_relationships, $wpdb->prefix . 'wc_product_meta_lookup' ];
    $slots = implode( ',', array_fill( 0, count( $tables ), '%s' ) );
    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ($slots)", $tables ) );
    if ( ! is_array( $rows ) || count( $rows ) !== count( $tables ) ) {
        throw new RuntimeException( 'Şablon tablolarının işlem desteği doğrulanamadı.' );
    }
    foreach ( $rows as $row ) {
        if ( 'innodb' !== strtolower( (string) $row->ENGINE ) ) {
            throw new RuntimeException( 'Şablon için InnoDB gerekiyor. Tablo değiştirilmedi: ' . $row->TABLE_NAME );
        }
    }
}

function codela_theme_demo_insert( callable $insert ): int {
    global $wpdb;
    if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
        throw new RuntimeException( 'Şablon işlemi başlatılamadı.' );
    }
    try {
        $id = (int) codela_theme_demo_error( $insert() );
        if ( false === $wpdb->query( 'COMMIT' ) ) {
            throw new RuntimeException( 'Şablon işlemi doğrulanamadı.' );
        }
        return $id;
    } catch ( Throwable $error ) {
        $wpdb->query( 'ROLLBACK' );
        throw $error;
    }
}
function codela_theme_demo_error( $result ) {
    if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
    if ( ! $result ) { throw new RuntimeException( 'İçerik kaydedilemedi.' ); }
    return $result;
}
function codela_theme_demo_media( array $item ): int {
    $id = codela_theme_demo_post( 'media', $item['key'], 'attachment' );
    if ( $id ) {
        if ( ! wp_attachment_is_image( $id ) || ! is_file( get_attached_file( $id ) ) ) { throw new RuntimeException( 'Demo görseli silinmiş veya değiştirilmiş: ' . $item['alt'] ); }
        return $id;
    }
    require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php'; require_once ABSPATH . 'wp-admin/includes/image.php';
    $file = wp_tempnam( $item['file'] );
    if ( ! $file ) { throw new RuntimeException( 'Geçici görsel dosyası oluşturulamadı.' ); }
    try {
        $response = wp_safe_remote_get( CODELA_DEMO_IMAGES . rawurlencode( $item['file'] ), [ 'timeout' => 30, 'redirection' => 0, 'stream' => true, 'filename' => $file, 'limit_response_size' => 1024 * 1024 ] );
        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || ! hash_equals( $item['sha256'], (string) hash_file( 'sha256', $file ) ) || 'image/webp' !== wp_get_image_mime( $file ) ) { throw new RuntimeException( 'Demo görseli indirilemedi veya doğrulanamadı. Yeniden deneyin.' ); }
        $id = codela_theme_demo_insert( static function() use ( $item, $file ) { return media_handle_sideload( [ 'name' => $item['file'], 'tmp_name' => $file ], 0, $item['alt'], [ 'meta_input' => [ '_codela_demo_key' => codela_theme_demo_key( 'media', $item['key'] ), '_wp_attachment_image_alt' => $item['alt'] ] ] ); } );
        return $id;
    } finally { if ( is_file( $file ) ) { wp_delete_file( $file ); } }
}
function codela_theme_demo_category( array $item, array $state ): int {
    $slug = 'codela-demo-' . ( codela_theme_demo_manifest()['slug'] ?? 'ev' ) . '-' . $item['key']; $term = get_term_by( 'slug', $slug, 'product_cat' );
    $marker = codela_theme_demo_key( 'category', $item['key'] );
    if ( $term ) {
        if ( $marker !== get_term_meta( $term->term_id, '_codela_demo_key', true ) ) { throw new RuntimeException( 'Kategori adresi başka içerikte kullanılıyor: ' . $slug ); }
        return (int) $term->term_id;
    }
    return codela_theme_demo_insert( static function() use ( $item, $state, $slug, $marker ) {
        $result = codela_theme_demo_error( wp_insert_term( $item['name'], 'product_cat', [ 'slug' => $slug ] ) ); $id = (int) $result['term_id'];
        codela_theme_demo_error( update_term_meta( $id, '_codela_demo_key', $marker ) );
        codela_theme_demo_error( update_term_meta( $id, 'thumbnail_id', $state['media'][ $item['image'] ] ) );
        return $id;
    } );
}
/**
 * A sample product an earlier run left unfinished. WooCommerce writes derived data
 * (_price, category terms, lookup rows) only for props that change, so completing a
 * record that was stopped inside its own save can leave it published without a price.
 * Only Codela's own marked, never-finished sample records are removed here.
 */
function codela_theme_demo_discard_product( int $id, array $item ): void {
    global $wpdb;
    $post = get_post( $id );
    if ( ! $post || 'product' !== $post->post_type || 'draft' !== $post->post_status ||
        $post->post_title !== $item['name'] || get_post_meta( $id, '_codela_demo_ready', true ) ||
        codela_theme_demo_key( 'product', $item['key'] ) !== get_post_meta( $id, '_codela_demo_key', true ) ) {
        throw new RuntimeException( 'Yarım ürün taslak değil veya değiştirilmiş. Kayıt korundu: ' . $item['key'] );
    }
    $sku = (string) get_post_meta( $id, '_sku', true );
    $price = (string) get_post_meta( $id, '_regular_price', true );
    if ( ( '' !== $sku && $sku !== ( $item['sku'] ?? '' ) ) ||
        ( '' !== $post->post_content && $post->post_content !== wp_kses_post( $item['description'] ?? '' ) ) ||
        ( '' !== $post->post_excerpt && $post->post_excerpt !== ( $item['short_description'] ?? '' ) ) ||
        ( '' !== $price && ( ! isset( $item['price'] ) || (float) $price !== (float) $item['price'] ) ) ||
        '' !== (string) get_post_meta( $id, '_sale_price', true ) ) {
        throw new RuntimeException( 'Taslakta farklı ürün bilgisi var. Kayıt korundu: ' . $item['key'] );
    }
    // WooCommerce cascades deletion. Check every child (even trash) before any delete hook.
    $allowed = [];
    foreach ( $item['variations'] ?? [] as $variant ) {
        $allowed[ codela_theme_demo_key( 'variation', $item['key'] . '-' . $variant['key'] ) ] = $variant['price'];
    }
    $children = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type FROM {$wpdb->posts} WHERE post_parent = %d", $id ) );
    if ( ! is_array( $children ) || $wpdb->last_error ) { throw new RuntimeException( 'Ürün bağlantıları okunamadı.' ); }
    foreach ( $children as $child ) {
        $key = get_post_meta( $child->ID, '_codela_demo_key', true );
        $price = (string) get_post_meta( $child->ID, '_regular_price', true );
        if ( 'product_variation' !== $child->post_type || ! isset( $allowed[ $key ] ) ||
            ( '' !== $price && (float) $price !== (float) $allowed[ $key ] ) ||
            '' !== (string) get_post_meta( $child->ID, '_sku', true ) ||
            '' !== (string) get_post_meta( $child->ID, '_sale_price', true ) ) {
            throw new RuntimeException( 'Ürüne bağlı başka kayıt var. Kayıtlar korundu: ' . $item['key'] );
        }
        unset( $allowed[ $key ] );
    }
    $product = wc_get_product( $id );
    if ( ! $product ) { throw new RuntimeException( 'Yarım ürün okunamadı. Kayıt korundu.' ); }
    foreach ( $children as $child ) {
        $variation = wc_get_product( $child->ID );
        if ( ! $variation || ! $variation->delete( true ) ) { throw new RuntimeException( 'Yarım varyasyon temizlenemedi.' ); }
    }
    $product->delete( true );
    if ( get_post( $id ) ) { throw new RuntimeException( 'Yarım kalan örnek ürün temizlenemedi: ' . $item['key'] ); }
}
function codela_theme_demo_product( array $item, array $state ): int {
    $id = codela_theme_demo_post( 'product', $item['key'], 'product' );
    if ( $id && get_post_meta( $id, '_codela_demo_ready', true ) ) { return $id; }
    // One commit through the ready marker, without nested START TRANSACTION calls.
    return codela_theme_demo_insert( static function() use ( $item, $state, $id ) {
        return codela_theme_demo_build_product( $item, $state, $id );
    } );
}
function codela_theme_demo_build_product( array $item, array $state, int $id ): int {
    if ( $id ) { codela_theme_demo_discard_product( $id, $item ); $id = 0; }
    $sku_id = wc_get_product_id_by_sku( $item['sku'] );
    if ( $sku_id && $sku_id !== $id ) { throw new RuntimeException( 'Örnek ürün kodu zaten kullanılıyor: ' . $item['sku'] ); }
    if ( ! $id ) { $id = (int) codela_theme_demo_error( wp_insert_post( [ 'post_type' => 'product', 'post_status' => 'draft', 'post_title' => $item['name'], 'meta_input' => [ '_codela_demo_key' => codela_theme_demo_key( 'product', $item['key'] ) ] ], true ) ); }
    $product = empty( $item['variations'] ) ? new WC_Product_Simple( $id ) : new WC_Product_Variable( $id );
    $product->set_name( $item['name'] ); $product->set_sku( $item['sku'] ); $product->set_description( wp_kses_post( $item['description'] ) );
    $product->set_short_description( $item['short_description'] ); $product->set_category_ids( [ $state['category'][ $item['category'] ] ] );
    $product->set_image_id( $state['media'][ $item['image'] ] ); $product->set_featured( $item['featured'] ); $product->set_catalog_visibility( 'visible' );
    $product->set_tax_status( 'none' ); $product->set_status( 'draft' );
    if ( empty( $item['variations'] ) ) {
        $product->set_regular_price( $item['price'] ); $product->set_manage_stock( true ); $product->set_stock_quantity( $item['stock'] );
    } else {
        $attribute = new WC_Product_Attribute(); $attribute->set_name( $item['attribute'] ?? 'Boyut' ); $attribute->set_options( array_column( $item['variations'], 'name' ) ); $attribute->set_visible( true ); $attribute->set_variation( true );
        $product->set_attributes( [ $attribute ] ); $product->set_manage_stock( false );
    }
    codela_theme_demo_error( $product->save() );
    foreach ( $item['variations'] ?? [] as $variant ) {
        $key = $item['key'] . '-' . $variant['key']; $child_id = codela_theme_demo_post( 'variation', $key, 'product_variation' );
        if ( $child_id ) { throw new RuntimeException( 'Varyasyon başka bir kayda bağlı. Kayıt korundu: ' . $key ); }
        if ( ! $child_id ) { $child_id = (int) codela_theme_demo_error( wp_insert_post( [ 'post_type' => 'product_variation', 'post_parent' => $id, 'post_status' => 'draft', 'post_title' => $item['name'] . ' — ' . $variant['name'], 'meta_input' => [ '_codela_demo_key' => codela_theme_demo_key( 'variation', $key ) ] ], true ) ); }
        $child = new WC_Product_Variation( $child_id ); $child->set_parent_id( $id ); $child->set_attributes( [ sanitize_title( $item['attribute'] ?? 'Boyut' ) => $variant['name'] ] ); $child->set_regular_price( $variant['price'] );
        $child->set_manage_stock( true ); $child->set_stock_quantity( $item['stock'] ); $child->set_status( 'publish' ); codela_theme_demo_error( $child->save() );
    }
    $product->set_status( 'publish' ); codela_theme_demo_error( $product->save() );
    if ( ! empty( $item['variations'] ) ) { WC_Product_Variable::sync( $id ); }
    codela_theme_demo_error( update_post_meta( $id, '_codela_demo_ready', 1 ) );
    return $id;
}
function codela_theme_demo_section( string $type, string $key, array $data ): array {
    $clean = codela_sections_clean( $type, array_merge( [ 'id' => 'demo-' . $key, 'schemaVersion' => 1, 'enabled' => true ], $data ) ); codela_theme_demo_error( $clean );
    return [ 'blockName' => 'codela/section-' . $type, 'attrs' => [ 'data' => $clean ], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => [] ];
}
function codela_theme_demo_layout( string $key, array $state ): string {
    $media = $state['media']; $demo = codela_theme_demo_manifest(); $sections = [];
    // [ product, words ] pairs; a product and its picture share one key.
    $words = ( $demo['words'] ?? [] ) + [
        'hero' => [ [ 'terra-vazo', 'Doğal dokular, sade yaşam' ], [ 'luna-abajur', 'Evinize sıcak bir dokunuş' ] ],
        'promo' => [ 'aria-yan-sehpa', 'Yaşam alanınıza yer açın' ], 'selection' => [ 'dekoratif-obje', 'Dekoratif dokunuşlar' ],
        'story' => [ 'nora-kase', 'Sade yaşamdan ilham alıyoruz', 'Doğal dokuların ve yalın formların bir araya geldiği yaşam alanlarını seviyoruz.' ],
        'values' => [ [ 'Sadelik', 'Günlük yaşama uyum sağlayan yalın formlar.' ], [ 'Doku', 'Doğadan ilham alan yüzeyler ve sıcak tonlar.' ], [ 'Özen', 'Her ayrıntıda dengeli bir mağaza deneyimi.' ] ],
    ];
    $image = static function( $key, $title, $url = '' ) use ( $media ) { return [ 'id' => 'item-' . $key, 'enabled' => true, 'image_id' => $media[ $key ], 'title' => $title, 'button_label' => $url ? 'Koleksiyonu keşfet' : '', 'button_url' => $url ]; };
    if ( 'home' === $key ) {
        $sections[] = codela_theme_demo_section( 'hero', 'hero', [ 'variant' => 'showcase', 'items' => array_map( static fn( $slide ) => $image( $slide[0], $slide[1], isset( $state['product'][ $slide[0] ] ) ? get_permalink( $state['product'][ $slide[0] ] ) : wc_get_page_permalink( 'shop' ) ), $words['hero'] ) ] );
        $items = [];
        foreach ( array_slice( $demo['categories'], 0, 4 ) as $category ) { $row = $image( $category['image'], $category['name'] ); $row['term_id'] = $state['category'][ $category['key'] ]; $items[] = $row; }
        $sections[] = codela_theme_demo_section( 'categories', 'categories', [ 'variant' => 'editorial', 'title' => 'Kategorileri keşfet', 'items' => $items ] );
        $sections[] = codela_theme_demo_section( 'products', 'new', [ 'title' => 'Yeni ürünler', 'limit' => 8 ] );
        $sections[] = codela_theme_demo_section( 'promo', 'promo', [ 'variant' => 'split', 'items' => [ $image( $words['promo'][0], $words['promo'][1], isset( $state['product'][ $words['promo'][0] ] ) ? get_permalink( $state['product'][ $words['promo'][0] ] ) : wc_get_page_permalink( 'shop' ) ) ] ] );
        $sections[] = codela_theme_demo_section( 'products', 'selection', [ 'title' => $words['selection'][1], 'category_id' => $state['category'][ $words['selection'][0] ], 'limit' => 4 ] );
    } elseif ( 'about' === $key ) {
        $row = $image( $words['story'][0], $words['story'][1] ); $row['body'] = $words['story'][2] . ' Bu örnek koleksiyon, Codela mağazanızın hikâyesini anlatmanız için hazırlandı. Metinleri ve görselleri Sayfalar bölümünden kendi markanıza göre değiştirebilirsiniz.';
        $sections[] = codela_theme_demo_section( 'story', 'story', [ 'variant' => 'image-left', 'title' => 'Hikâyemiz', 'items' => [ $row ] ] );
        $sections[] = codela_theme_demo_section( 'info', 'values', [ 'title' => 'Bizim için değerli olanlar', 'items' => array_map( static fn( $value, $n ) => [ 'id' => 'value-' . ( $n + 1 ), 'title' => $value[0], 'body' => $value[1] ], $words['values'], array_keys( $words['values'] ) ) ] );
    } else {
        $sections[] = codela_theme_demo_section( 'contact', 'contact', [ 'title' => 'İletişim', 'description' => 'Bu bilgiler örnektir. Yayına geçmeden önce kendi iletişim bilgilerinizle değiştirin.', 'email' => 'merhaba@example.com', 'address' => 'Örnek mağaza adresi — kendi adresinizi ekleyin.', 'hours' => 'Hafta içi 09.00–18.00 (örnek)' ] );
    }
    $root = codela_sections_root_block( $sections ); codela_theme_demo_error( codela_sections_validate_root( $root ) );
    $content = serialize_block( $root ); codela_theme_demo_error( codela_sections_validate_meta( $content ) ); return $content;
}
function codela_theme_demo_page( string $key, array $state ): int {
    $id = codela_theme_demo_post( 'page', $key, 'page' );
    if ( $id && get_post_meta( $id, '_codela_demo_ready', true ) ) { return $id; }
    $titles = [ 'home' => 'Ana Sayfa', 'about' => 'Hakkımızda', 'contact' => 'İletişim' ];
    $layout = codela_theme_demo_layout( $key, $state );
    $data = [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $titles[ $key ], 'post_name' => 'codela-demo-' . $key, 'post_content' => '', 'meta_input' => [ '_codela_demo_key' => codela_theme_demo_key( 'page', $key ), CODELA_LAYOUT_META => wp_slash( $layout ), '_codela_demo_ready' => 1 ] ];
    if ( $id ) { $data['ID'] = $id; $data['post_status'] = get_post_status( $id ); }
    else {
        $data['post_status'] = 'draft';
        $data['post_name'] = wp_unique_post_slug( $data['post_name'], 0, 'publish', 'page', 0 );
        $data['meta_input']['_codela_preset_suspended'] = 'commerce';
    }
    return codela_theme_demo_insert( static function() use ( $data ) { return wp_insert_post( $data, true ); } );
}
function codela_theme_demo_woo_page( string $key ): int {
    $id = (int) wc_get_page_id( $key );
    if ( $id > 0 && 'page' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ) { return $id; }
    // Let WooCommerce generate its complete native block templates and locale.
    // Scope its installer to this missing page, excluding sample policy pages.
    $only_requested = static function( $pages ) use ( $key ) { return array_intersect_key( $pages, [ $key => true ] ); };
    add_filter( 'woocommerce_create_pages', $only_requested, PHP_INT_MAX );
    try { WC_Install::create_pages(); } finally { remove_filter( 'woocommerce_create_pages', $only_requested, PHP_INT_MAX ); }
    $id = (int) wc_get_page_id( $key );
    if ( $id <= 0 || 'page' !== get_post_type( $id ) ) { throw new RuntimeException( 'WooCommerce sayfası oluşturulamadı: ' . $key ); }
    return $id;
}
function codela_theme_demo_menu( array $state ): int {
    $name = 'Codela Demo — ' . codela_theme_demo_manifest()['title']; $menu = wp_get_nav_menu_object( $name ); $marker = codela_theme_demo_key( 'menu', 'main' );
    if ( $menu && $marker !== get_term_meta( $menu->term_id, '_codela_demo_key', true ) ) { throw new RuntimeException( 'Demo menüsünün adı başka bir menü tarafından kullanılıyor.' ); }
    $id = $menu ? (int) $menu->term_id : (int) codela_theme_demo_error( wp_create_nav_menu( $name ) ); update_term_meta( $id, '_codela_demo_key', $marker );
    $links = [ 'home' => $state['page']['home'], 'shop' => $state['woo']['shop'], 'about' => $state['page']['about'], 'contact' => $state['page']['contact'] ]; $position = 0;
    foreach ( $links as $key => $object_id ) {
        $post_id = codela_theme_demo_post( 'menu-item', $key, 'nav_menu_item' );
        if ( $post_id && get_post_meta( $post_id, '_codela_demo_ready', true ) ) { continue; }
        if ( ! $post_id ) { $post_id = codela_theme_demo_insert( static function() use ( $object_id, $key ) { return wp_insert_post( [ 'post_type' => 'nav_menu_item', 'post_status' => 'draft', 'post_title' => get_the_title( $object_id ), 'meta_input' => [ '_codela_demo_key' => codela_theme_demo_key( 'menu-item', $key ) ] ], true ); } ); }
        codela_theme_demo_error( wp_update_nav_menu_item( $id, $post_id, [ 'menu-item-object-id' => $object_id, 'menu-item-object' => 'page', 'menu-item-type' => 'post_type', 'menu-item-title' => get_the_title( $object_id ), 'menu-item-status' => 'publish', 'menu-item-position' => ++$position ] ) );
        update_post_meta( $post_id, '_codela_demo_ready', 1 );
    }
    return $id;
}
function codela_theme_demo_configure( array $state ): void {
    if ( ! $state['configure'] ) { return; }
    foreach ( [ 'page_on_front' => $state['page']['home'], 'show_on_front' => 'page' ] as $key => $target ) {
        $current = get_option( $key );
        if ( (string) $current !== (string) $state['previous'][ $key ] && (string) $current !== (string) $target ) { throw new RuntimeException( 'Ana sayfa seçimi kurulum sırasında değişti. İçerikler hazır; atamayı WordPress → Ayarlar → Okuma üzerinden yapın.' ); }
    }
    $locations = get_theme_mod( 'nav_menu_locations', [] );
    if ( (int) ( $locations['primary'] ?? 0 ) !== (int) $state['previous']['menu'] && (int) ( $locations['primary'] ?? 0 ) !== $state['menu']['main'] ) { throw new RuntimeException( 'Ana menü ataması kurulum sırasında değişti. Menüyü WordPress üzerinden seçin.' ); }
    codela_preset_apply_install_locked( 'commerce', $state );
}
function codela_theme_demo_verify( array $state ): void {
    foreach ( [ 'media' => 'attachment', 'product' => 'product', 'page' => 'page' ] as $type => $post_type ) {
        foreach ( $state[ $type ] as $id ) { if ( $post_type !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) { throw new RuntimeException( 'Demo içeriği silinmiş. İlgili WordPress içeriğini kontrol edin.' ); } }
    }
    foreach ( $state['page'] as $id ) { codela_theme_demo_error( codela_sections_validate_meta( get_post_meta( $id, CODELA_LAYOUT_META, true ) ) ); }
    if ( ! wp_get_nav_menu_object( $state['menu']['main'] ) ) { throw new RuntimeException( 'Demo menüsü bulunamadı.' ); }
}
function codela_theme_demo_public_state( array $state ): array {
    return [ 'started' => ! empty( $state ), 'done' => ! empty( $state['done'] ), 'completed' => (int) ( $state['cursor'] ?? 0 ), 'total' => count( codela_theme_demo_jobs() ), 'message' => $state['message'] ?? '', 'error' => $state['error'] ?? '', 'home' => ! empty( $state['page']['home'] ) ? get_permalink( $state['page']['home'] ) : '',
        'active' => function_exists( 'codela_theme_preset_is_active' ) && codela_theme_preset_is_active( 'commerce' ) ];
}

/** A database-backed lease excludes double clicks, multiple tabs and parallel administrators. */
function codela_theme_demo_lock(): string {
    global $wpdb;
    $key = 'codela_storefront_demo_lock'; $old = get_option( $key );
    if ( is_array( $old ) && (int) ( $old['expires'] ?? 0 ) < time() ) {
        $wpdb->delete( $wpdb->options, [ 'option_name' => $key, 'option_value' => maybe_serialize( $old ) ] ); wp_cache_delete( $key, 'options' );
    }
    $token = wp_generate_uuid4();
    if ( ! add_option( $key, [ 'token' => $token, 'expires' => time() + 5 * MINUTE_IN_SECONDS ], '', false ) ) { throw new RuntimeException( 'Kurulum başka bir istekte devam ediyor. Biraz sonra tekrar deneyin.' ); }
    return $token;
}
function codela_theme_demo_unlock( string $token ): void {
    global $wpdb;
    $key = 'codela_storefront_demo_lock'; $lock = get_option( $key );
    if ( is_array( $lock ) && ( $lock['token'] ?? '' ) === $token ) { $wpdb->delete( $wpdb->options, [ 'option_name' => $key, 'option_value' => maybe_serialize( $lock ) ] ); wp_cache_delete( $key, 'options' ); }
}
function codela_theme_demo_step( bool $configure ): array {
    $token = codela_theme_demo_lock();
    try {
        $errors = codela_theme_demo_requirements(); if ( $errors ) { throw new RuntimeException( implode( ' ', $errors ) ); }
        codela_theme_demo_check_storage();
        $state = get_option( CODELA_DEMO_STATE, [] ); $demo = codela_theme_demo_manifest();
        if ( ! $state ) {
            $locations = get_theme_mod( 'nav_menu_locations', [] );
            $state = [ 'id' => $demo['id'], 'slug' => $demo['slug'] ?? 'ev', 'version' => $demo['version'], 'cursor' => 0, 'configure' => $configure, 'previous' => [ 'show_on_front' => get_option( 'show_on_front' ), 'page_on_front' => get_option( 'page_on_front' ), 'menu' => $locations['primary'] ?? 0 ], 'media' => [], 'category' => [], 'product' => [], 'page' => [], 'woo' => [], 'menu' => [] ];
            update_option( CODELA_DEMO_STATE, $state, false );
        }
        if ( $state['id'] !== $demo['id'] || $state['version'] !== $demo['version'] ) { throw new RuntimeException( 'Bu sitede farklı bir demo sürümünün kaydı var. İçerikler korunuyor.' ); }
        if ( ! empty( $state['done'] ) ) { return codela_theme_demo_public_state( $state ); }
        $jobs = codela_theme_demo_jobs(); [ $type, $index ] = $jobs[ $state['cursor'] ];
        $labels = [ 'media' => 'Görseller', 'category' => 'Kategoriler', 'product' => 'Ürünler', 'page' => 'Sayfalar', 'woo' => 'Mağaza sayfaları', 'menu' => 'Menü', 'configure' => 'WordPress atamaları', 'verify' => 'Son kontrol' ];
        try {
            if ( in_array( $type, [ 'media', 'category', 'product' ], true ) ) {
                $collection = [ 'media' => 'images', 'category' => 'categories', 'product' => 'products' ][ $type ]; $item = $demo[ $collection ][ $index ];
                $callback = 'codela_theme_demo_' . ( 'media' === $type ? 'media' : $type );
                $state[ $type ][ $item['key'] ] = $callback( $item, $state );
            } elseif ( 'page' === $type ) { $state['page'][ $index ] = codela_theme_demo_page( $index, $state );
            } elseif ( 'woo' === $type ) { $state['woo'][ $index ] = codela_theme_demo_woo_page( $index );
            } elseif ( 'menu' === $type ) { $state['menu']['main'] = codela_theme_demo_menu( $state );
            } elseif ( 'configure' === $type ) { /* Defer assignment until verification. */
            } else { codela_theme_demo_verify( $state ); codela_theme_demo_configure( $state ); }
            ++$state['cursor']; $state['done'] = $state['cursor'] === count( $jobs ); $state['error'] = '';
            $state['message'] = $state['done'] ? 'Demo kurulumu tamamlandı. Örnek iletişim ve ürün bilgilerini kendi içeriğinizle değiştirin.' : $labels[ $type ] . ' · ' . $state['cursor'] . '/' . count( $jobs );
        } catch ( Throwable $error ) { $state['error'] = $error->getMessage(); }
        update_option( CODELA_DEMO_STATE, $state, false ); return codela_theme_demo_public_state( $state );
    } finally { codela_theme_demo_unlock( $token ); }
}
add_action( 'wp_ajax_codela_theme_demo', static function() {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_send_json_error( [ 'message' => 'POST isteği gerekli.' ], 405 ); }
    check_ajax_referer( 'codela_theme_demo', 'nonce' );
    foreach ( [ 'manage_options', 'edit_theme_options', 'manage_woocommerce', 'upload_files', 'publish_pages', 'publish_products' ] as $cap ) { if ( ! current_user_can( $cap ) ) { wp_send_json_error( [ 'message' => 'Demo kurulumu için yetkiniz yok.' ], 403 ); } }
    try { $state = codela_theme_demo_step( '1' === ( $_POST['configure'] ?? '' ) ); } catch ( Throwable $error ) { wp_send_json_error( [ 'message' => $error->getMessage() ], 409 ); }
    wp_send_json_success( $state );
} );

function codela_theme_demo_screen(): void {
    $state = codela_theme_demo_public_state( get_option( CODELA_DEMO_STATE, [] ) ); $errors = codela_theme_demo_requirements();
    $is_active = function_exists( 'codela_theme_preset_is_active' ) && codela_theme_preset_is_active( 'commerce' );
    ?>
    <section class="codela-card cdl-theme-panel" id="codela-theme-demo" aria-labelledby="codela-theme-demo-title" data-demo-action="codela_theme_demo" data-state="<?php echo esc_attr( wp_json_encode( $state ) ); ?>">
        <div class="codela-card-head"><div class="cdl-card-head-row">
            <?php if ( function_exists( 'codela_render_icon' ) ) : ?><span class="cdl-card-icon" aria-hidden="true"><?php echo wp_kses_post( codela_render_icon( 'download' ) ); ?></span><?php endif; ?>
            <div class="cdl-card-head-text"><h3 id="codela-theme-demo-title">E-Ticaret demo</h3><span class="cdl-sub">Örnek içeriklerle mağazanızı hazırlayın.</span></div>
        </div></div>
        <div class="codela-card-body">
        <p class="cdl-demo-summary">10 ürün, kategoriler, görseller ve sayfalar.</p>
        <details class="cdl-theme-details"><summary>İçerik ve kurulum bilgileri</summary><p>Görseller kurulumda indirilir. Mevcut içerik, sipariş, müşteri ve mağaza ayarları korunur; fiyat ve stoklar örnektir. Kesilen kurulum aynı kayıtları tekrar oluşturmaz.</p></details>
        <?php foreach ( $errors as $error ) : ?><p class="cdl-theme-notice" role="alert"><?php echo esc_html( $error ); ?></p><?php endforeach; ?>
        <?php if ( ! $state['started'] ) : ?>
            <div class="cdl-demo-options">
                <div class="cdl-list-info"><label for="codela-demo-configure">Ana sayfa ve menüyü ata</label><p class="description screen-reader-text" id="codela-demo-configure-description">Demo ana sayfası ve menüsü kullanılır. Mevcut seçimler değişir; içerikler korunur.</p></div>
                <span class="codela-switch"><input id="codela-demo-configure" type="checkbox" role="switch" aria-describedby="codela-demo-configure-description" data-demo-configure checked><span class="codela-slider" aria-hidden="true"></span></span>
            </div>
        <?php endif; ?>
        <progress class="cdl-demo-progress" aria-label="Demo kurulumu ilerlemesi" max="<?php echo esc_attr( $state['total'] ); ?>" value="<?php echo esc_attr( $state['completed'] ); ?>"></progress>
        <p class="cdl-demo-status" role="status" aria-live="polite"><?php echo esc_html( $state['error'] ?: ( $state['message'] ?: 'Kuruluma hazır.' ) ); ?></p>
        <div class="cdl-theme-actions"><button class="codela-btn" type="button" data-demo-start <?php disabled( (bool) $errors || $state['done'] ); ?> <?php if ( $state['done'] ) { echo 'hidden'; } ?>><?php echo esc_html( $state['done'] ? 'Demo yüklendi' : ( $state['started'] ? 'Kaldığı yerden devam et' : 'Demoyu yükle' ) ); ?></button><button class="cdl-btn-secondary" type="button" data-demo-pause hidden>Duraklat</button><a class="cdl-btn-secondary" href="<?php echo esc_url( $state['home'] ?: home_url( '/' ) ); ?>" data-demo-view <?php if ( ! $state['done'] ) { echo 'hidden'; } ?>>Sayfayı görüntüle</a><button class="cdl-btn-secondary cdl-demo-activate" type="button" data-demo-activate data-preset="commerce" <?php if ( ! $state['done'] ) { echo 'hidden'; } ?> <?php disabled( $is_active ); ?>><?php echo esc_html( $is_active ? 'Kullanımda' : 'Ana sayfa yap' ); ?></button></div>

        <noscript>Demo kurulumu için bu yönetim ekranında JavaScript etkin olmalıdır.</noscript>
    </div></section>
    <?php
}


