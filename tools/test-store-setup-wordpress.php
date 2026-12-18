<?php
/**
 * P1-2 store setup recipe acceptance on a real WordPress. Run with WP-CLI:
 *   wp eval-file tools/test-store-setup-wordpress.php snapshot   # JSON state for run-to-run diff
 *   wp eval-file tools/test-store-setup-wordpress.php partial    # an interrupted run resumes
 *   wp eval-file tools/test-store-setup-wordpress.php final      # complete Turkey store, no copies
 */
if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
global $wpdb;
$mode = $args[0] ?? 'final';
$fail = static function( string $message ) { WP_CLI::error( 'Kurulum kabulü: ' . $message ); };
$expect = static function( $condition, string $message ) use ( $fail ) { if ( ! $condition ) { $fail( $message ); } };

$counts = [];
foreach ( $wpdb->get_results( "SELECT post_type, post_status, COUNT(*) AS n FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation','page','attachment','nav_menu_item','wp_navigation') GROUP BY post_type, post_status ORDER BY post_type, post_status" ) as $row ) {
    $counts[ $row->post_type . ':' . $row->post_status ] = (int) $row->n;
}
$demo_keys = $wpdb->get_col( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_codela_demo_key' ORDER BY meta_value" );
$term_keys = $wpdb->get_col( "SELECT meta_value FROM {$wpdb->termmeta} WHERE meta_key = '_codela_demo_key' ORDER BY meta_value" );
$pages = $wpdb->get_col( "SELECT CONCAT(post_title, ' [', post_status, ']') FROM {$wpdb->posts} WHERE post_type = 'page' ORDER BY post_title, ID" );
$locations = get_theme_mod( 'nav_menu_locations', [] );
$status = codela_setup_status();
unset( $status['gorunurluk'] ); // CI opens the store for screenshots after the diff.
$snapshot = [
    'status' => $status,
    'theme' => [ get_stylesheet(), get_template() ],
    'counts' => $counts,
    'product_cat' => (int) wp_count_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false ] ),
    'menus' => array_map( static function( $menu ) { return $menu->name; }, wp_get_nav_menus() ),
    'primary_menu' => (int) ( $locations['primary'] ?? 0 ),
    'front' => [ get_option( 'show_on_front' ), (int) get_option( 'page_on_front' ) ],
    'woo_pages' => array_map( static function( $key ) { return (int) wc_get_page_id( $key ); }, [ 'shop' => 'shop', 'cart' => 'cart', 'checkout' => 'checkout', 'myaccount' => 'myaccount' ] ),
    'pages' => $pages,
    'demo_keys' => $demo_keys,
    'term_keys' => $term_keys,
];

if ( 'snapshot' === $mode ) {
    WP_CLI::line( (string) wp_json_encode( $snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
    return;
}

// Shared by both modes: the theme came from the verified feed and is active; Turkey defaults hold.
$expect( 'codela-storefront' === get_stylesheet(), 'Storefront etkin değil.' );
$expect( $status['storefront']['etkin'] && '' !== $status['storefront']['surum'], 'Storefront sürümü okunamadı.' );
foreach ( $status['varsayilanlar'] as $option => $row ) {
    $expect( 'hazir' === $row['durum'], $row['ayar'] . ' Türkiye varsayılanında değil (' . $option . ').' );
}
$expect( 'TRY' === get_woocommerce_currency(), 'Para birimi TL değil.' );
$expect( 'Europe/Istanbul' === wp_timezone_string(), 'Saat dilimi İstanbul değil.' );
$expect( count( $demo_keys ) === count( array_unique( $demo_keys ) ), 'Aynı şablon içeriği birden fazla kez oluşturulmuş.' );
$expect( count( $term_keys ) === count( array_unique( $term_keys ) ), 'Aynı kategori birden fazla kez oluşturulmuş.' );

$manifest = codela_theme_demo_manifest();
$state = get_option( CODELA_DEMO_STATE, [] );
if ( 'partial' === $mode ) {
    // Simulate engine reporting without modifying any site tables.
    $myisam = static function( $query ) {
        return str_contains( $query, 'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES' )
            ? str_replace( 'TABLE_NAME, ENGINE FROM', "TABLE_NAME, 'MyISAM' AS ENGINE FROM", $query ) : $query;
    };
    add_filter( 'query', $myisam );
    $blocked = false;
    try { codela_theme_demo_check_storage(); }
    catch ( RuntimeException $e ) { $blocked = str_contains( $e->getMessage(), 'InnoDB' ); }
    finally { remove_filter( 'query', $myisam ); }
    $expect( $blocked, 'MyISAM bildirimi reddedilmedi.' );
    $rolled_back = false;
    try {
        codela_theme_demo_insert( static function() use ( $wpdb ) {
            $wpdb->insert( $wpdb->postmeta, [ 'post_id' => 0, 'meta_key' => '_codela_rollback_probe', 'meta_value' => '1' ] );
            if ( ! $wpdb->insert_id ) { throw new RuntimeException( 'insert failed' ); }
            throw new RuntimeException( 'rollback probe' );
        } );
    } catch ( RuntimeException $e ) { $rolled_back = 'rollback probe' === $e->getMessage(); }
    $expect( $rolled_back && ! $wpdb->get_var( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = '_codela_rollback_probe'" ), 'Çekirdek tablo geri alınmadı.' );
    // A foreign variation must stop the legacy cleanup before any cascade.
    $probe = [ 'key' => 'guard-probe', 'name' => 'Guard probe' ];
    $parent = wp_insert_post( [ 'post_type' => 'product', 'post_title' => $probe['name'], 'post_status' => 'draft', 'meta_input' => [ '_codela_demo_key' => codela_theme_demo_key( 'product', $probe['key'] ) ] ] );
    $expect( $parent > 0, 'Taslak oluşturulamadı.' );
    $child = wp_insert_post( [ 'post_type' => 'product_variation', 'post_title' => 'Foreign', 'post_parent' => $parent, 'post_status' => 'draft' ] );
    $expect( $child > 0, 'Varyasyon oluşturulamadı.' );
    $protected = false;
    try { codela_theme_demo_discard_product( $parent, $probe ); }
    catch ( RuntimeException $e ) { $protected = str_contains( $e->getMessage(), 'bağlı başka kayıt' ); }
    $expect( $protected && get_post( $parent ) && get_post( $child ), 'Yabancı varyasyon korunmadı.' );
    wp_delete_post( $child, true );
    update_post_meta( $parent, '_sku', 'edited-probe' );
    $protected = false;
    try { codela_theme_demo_discard_product( $parent, $probe ); }
    catch ( RuntimeException $e ) { $protected = str_contains( $e->getMessage(), 'farklı ürün bilgisi' ); }
    $expect( $protected && get_post( $parent ), 'SKU değişikliği korunmadı.' );
    delete_post_meta( $parent, '_sku' );
    codela_theme_demo_discard_product( $parent, $probe );
    $expect( ! get_post( $parent ), 'Yalnız şablona ait taslak temizlenmedi.' );
    $limit = (int) ( $args[1] ?? 0 );
    $expect( $limit > 0 && empty( $state['done'] ) && $limit === (int) $state['cursor'], 'Yarım kalan kurulum beklenen adımda durmadı.' );
    $expect( '' === (string) ( $state['error'] ?? '' ), 'Yarım kalan kurulumda hata kaydı var.' );
    $expect( 0 === (int) get_option( 'page_on_front' ) || 'page' !== get_option( 'show_on_front' ), 'Ana sayfa şablon bitmeden atanmış.' );
    WP_CLI::success( 'Yarım kalan kurulum doğru adımda durdu: ' . $state['cursor'] . '/' . count( codela_theme_demo_jobs() ) . '.' );
    return;
}

$expect( $status['tamam'], 'Kurulum durumu tamam değil.' );
$expect( ! empty( $state['done'] ) && count( codela_theme_demo_jobs() ) === (int) $state['cursor'], 'Şablon adımları bitmedi.' );
$expect( count( $manifest['products'] ) === count( array_filter( $demo_keys, static function( $key ) { return false !== strpos( $key, ':product:' ); } ) ), 'Şablon ürün sayısı eksik veya fazla.' );
$expect( count( $manifest['images'] ) === count( array_filter( $demo_keys, static function( $key ) { return false !== strpos( $key, ':media:' ); } ) ), 'Şablon görsel sayısı eksik veya fazla.' );
$expect( (int) $state['page']['home'] === (int) get_option( 'page_on_front' ) && 'page' === get_option( 'show_on_front' ), 'Ana sayfa şablon sayfasına atanmadı.' );
$expect( (int) $state['menu']['main'] === $snapshot['primary_menu'], 'Ana menü şablon menüsüne atanmadı.' );
foreach ( $snapshot['woo_pages'] as $key => $id ) {
    $expect( $id > 0 && 'publish' === get_post_status( $id ), 'WooCommerce sayfası eksik: ' . $key );
}
// Every sample product must be complete, also after a run killed inside a product step:
// published, with its category, image and price, and a shown price in TL.
foreach ( $manifest['products'] as $item ) {
    $product = wc_get_product( codela_theme_demo_post( 'product', $item['key'], 'product' ) );
    $expect( $product && 'publish' === $product->get_status(), 'Şablon ürünü eksik veya yayında değil: ' . $item['key'] );
    $expect( (bool) $product->get_category_ids() && $product->get_image_id(), 'Şablon ürününün kategorisi veya görseli yok: ' . $item['key'] );
    $prices = [ $item['price'] ];
    if ( ! empty( $item['variations'] ) ) {
        $prices = [];
        foreach ( $item['variations'] as $variant ) {
            $child = wc_get_product( codela_theme_demo_post( 'variation', $item['key'] . '-' . $variant['key'], 'product_variation' ) );
            $expect( $child && 'publish' === $child->get_status() && (string) $variant['price'] === (string) (float) $child->get_price(), 'Şablon varyasyonunun fiyatı yok: ' . $item['key'] . '-' . $variant['key'] );
            $prices[] = $variant['price'];
        }
    }
    $expect( '' !== (string) $product->get_price() && (string) min( $prices ) === (string) (float) $product->get_price(), 'Şablon ürününün fiyatı yok veya yanlış: ' . $item['key'] . ' [' . $product->get_price() . ']' );
    $expect( false !== strpos( html_entity_decode( wp_strip_all_tags( $product->get_price_html() ) ), '₺' ), 'Ürün fiyatı TL olarak gösterilmiyor: ' . $item['key'] );
}
WP_CLI::success( 'Kurulum tamam: ' . count( $manifest['products'] ) . ' ürün, ' . count( $manifest['images'] ) . ' görsel, Türkiye varsayılanları ve kopya içerik yok.' );
