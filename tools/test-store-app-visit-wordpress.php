<?php
/**
 * P1-47 acceptance on a real WordPress: Google Analytics, Meta and TikTok on the shop's pages, and the goods for Google Merchant.
 *   wp eval-file tools/test-store-app-visit-wordpress.php <owner-login>
 *
 * Nothing leaves the site: the firms are only ever called by a visitor's browser, after a yes. What the browser
 * does with this page is tried by hand (docs/2.1/magaza-uygulamasi.md, "Reklam ve ölçüm").
 */
use Codela\Includes\StoreApp;
use Codela\Modules\Measurement\Visits;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Ölçüm kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );
$names = [ 'codela_settings', 'codela_visit', 'wp_page_for_privacy_policy', 'woocommerce_calc_taxes' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
$query = [ $GLOBALS['wp_query'] ?? null, $GLOBALS['wp_the_query'] ?? null, $GLOBALS['wp']->query_vars ?? [] ];
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'woocommerce_calc_taxes', 'no' );
delete_option( 'codela_visit' );
$GLOBALS['wp_rest_server'] = null;
$call = static function ( string $method, string $path, array $set = [] ) { $request = new WP_REST_Request( $method, '/codela/v1/' . $path ); foreach ( $set as $name => $value ) { $request->set_param( $name, $value ); } $response = rest_do_request( $request ); return [ $response->get_status(), $response->get_data(), $response ]; };
$as   = static function ( int $id, callable $do ) { $who = get_current_user_id(); wp_set_current_user( $id ); try { return $do(); } finally { wp_set_current_user( $who ); } };

/** The data a visitor's page carries, or null when the page carries nothing. */
$page = static function ( array $asked, array $get = [], array $vars = [] ) {
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'] = new WP_Query( $asked );
	if ( $GLOBALS['wp_query']->have_posts() ) { $GLOBALS['post'] = $GLOBALS['wp_query']->posts[0]; $GLOBALS['product'] = null; }
	$GLOBALS['wp']->query_vars = $vars;
	foreach ( $vars as $name => $value ) { set_query_var( $name, $value ); }
	$_GET = $get;
	wp_dequeue_script( 'codela-visit' );
	wp_deregister_script( 'codela-visit' );
	Visits::page();
	$lines = wp_script_is( 'codela-visit', 'enqueued' ) ? (array) wp_scripts()->get_data( 'codela-visit', 'before' ) : [];
	$_GET  = [];
	foreach ( $lines as $line ) { if ( is_string( $line ) && str_starts_with( $line, 'window.codelaVisit=' ) ) { return json_decode( substr( rtrim( $line, ';' ), 19 ), true ) + [ 'raw' => $line ]; } }
	return null;
};
$home = [ 'post_type' => 'page', 'posts_per_page' => 1 ];

$tag   = wp_generate_password( 6, false );
$photo = (int) wp_insert_attachment( [ 'post_title' => $tag, 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ], 'codela-olcum-' . $tag . '.png' );
$make  = static function ( string $name, array $set = [], string $class = 'WC_Product_Simple' ) use ( $tag, $photo ): WC_Product { $product = new $class(); $product->set_props( $set + [ 'name' => "$tag $name", 'regular_price' => '100', 'image_id' => $photo, 'description' => '<p>' . esc_html( $name ) . " &amp; <b>anlatısı</b></p>\n[bir_kod]" ] ); $product->save(); return $product; };
$bag   = $make( 'Çanta "Mavi" & Gri', [ 'sale_price' => '80', 'global_unique_id' => '4006381333931' ] );
$bare  = $make( 'Fotoğrafsız', [ 'image_id' => 0 ] );
$free  = $make( 'Fiyatsız', [ 'regular_price' => '' ] );
$gone  = $make( 'Tükenen', [ 'stock_status' => 'outofstock' ] );
$quiet = $make( 'Gizli', [ 'catalog_visibility' => 'hidden' ] );
$demo  = $make( 'Örnek' );
update_post_meta( $demo->get_id(), '_codela_demo_key', $tag );
$size = new WC_Product_Attribute();
$size->set_name( 'Beden' );
$size->set_options( [ 'S', 'M' ] );
$size->set_visible( true );
$size->set_variation( true );
$shirt = $make( 'Gömlek', [ 'attributes' => [ $size ] ], 'WC_Product_Variable' );
$parts = [];
foreach ( [ 'S' => '200', 'M' => '220' ] as $one => $price ) { $part = new WC_Product_Variation(); $part->set_props( [ 'parent_id' => $shirt->get_id(), 'attributes' => [ 'beden' => $one ], 'regular_price' => $price, 'status' => 'publish' ] ); $part->save(); $parts[ $one ] = $part; }
WC_Product_Variable::sync( $shirt->get_id() );
$made = [ $bag, $bare, $free, $gone, $quiet, $demo, $shirt ];

/* Nothing is connected: the shop's pages know nothing of it. */
$footer = '<footer class="sf-footer"><div class="sf-footer-inner"><nav class="sf-footer-links"><a href="#">Gizlilik</a></nav></div></footer>';
$expect( null === $page( $home ) && Visits::footer( $footer ) === $footer, 'Bağlantı yokken sayfaya bir şey eklendi.' );
wp_set_current_user( $owner->ID );
$link = static fn() => $call( 'GET', 'panel/links' )[1]['visit'];
$expect( [ true, '', '', '', null ] === [ $link()['can'], $link()['google'], $link()['meta'], $link()['tiktok'], $link()['goods'] ], 'Boş mağazada bağlantı görünüyor.', $link() );

/* The number is taken from whatever is pasted, and only a real one. */
foreach ( [ [ 'google', 'UA-12345-1' ], [ 'google', 'G-' ], [ 'meta', '12345' ], [ 'meta', 'reklam' ], [ 'tiktok', '12345678901234567890' ], [ 'tiktok', 'ABCDEFGHIJKLMNOPQRST' ], [ 'google', '' ] ] as [ $firm, $wrong ] ) { $expect( in_array( $call( 'POST', "panel/links/visit/$firm", [ 'id' => $wrong ] )[0], [ 400, 422 ], true ), "$firm yanlış numarayı aldı.", $wrong ); }
$expect( 400 === $call( 'POST', 'panel/links/visit/yandex', [ 'id' => 'G-AB12CD34EF' ] )[0], 'Bilinmeyen firma bağlandı.' );
$expect( 'G-AB12CD34EF' === $call( 'POST', 'panel/links/visit/google', [ 'id' => "<script>gtag('config', 'g-ab12cd34ef');</script>" ] )[1]['visit']['google'], 'Yapıştırılan koddan numara alınmadı.' );
$GLOBALS['wp_rest_server'] = null; // The next request: the module is on from its start.
$one = $page( $home );
$expect( null === $one, 'Mağaza sahibi sayılıyor.' );
$one = $as( 0, static fn() => $page( $home ) );
$expect( [ 'google' => 'G-AB12CD34EF' ] === $one['firms'] && null === $one['page'], 'Yalnız Google sorulmadı.', $one );
$call( 'POST', 'panel/links/visit/meta', [ 'id' => "fbq('init', '123456789012345');" ] );
$call( 'POST', 'panel/links/visit/tiktok', [ 'id' => ' c4abcdef12gh3ijkl456 ' ] );
$call( 'POST', 'panel/links/ads', [ 'on' => true ] );
$expect( [ 'G-AB12CD34EF', true, '123456789012345', 'C4ABCDEF12GH3IJKL456' ] === [ $link()['google'], $link()['ads'], $link()['meta'], $link()['tiktok'] ], 'Bağlantılar saklanmadı.', $link() );
$expect( [ 'google', 'ads', 'meta', 'tiktok' ] === array_keys( $as( 0, static fn() => $page( $home ) )['firms'] ), 'Dört izin ayrı sorulmadı.' );

/* Who is not counted, and where nothing is. */
$expect( true === $page( $home, [ 'cerez' => 'goster' ] )['look'] && null === $page( [ 'post_type' => 'product', 'p' => $bag->get_id() ], [ 'cerez' => 'goster' ] )['page'], 'Sahip soruyu göremiyor ya da sayılıyor.' );
$expect( null === $as( 0, static fn() => $page( [ 'page_id' => wc_get_page_id( 'myaccount' ) ] ) ), 'Hesabım sayfası ölçülüyor.' );
$expect( null === $as( 0, static fn() => $page( [ 'page_id' => wc_get_page_id( 'checkout' ) ], [ 'key' => 'x' ], [ 'order-pay' => 1 ] ) ), 'Eski siparişi ödeme sayfası ölçülüyor.' );

/* A product, a basket. */
$see = static fn( int $id ) => $as( 0, static fn() => $page( [ 'post_type' => 'product', 'p' => $id ] ) )['page'];
$one = $see( $bag->get_id() );
$expect( 'view' === $one['kind'] && 80.0 === (float) $one['value'] && "$tag Çanta \"Mavi\" & Gri" === $one['items'][0]['name'] && ! isset( $one['items'][0]['many'] ), 'Ürün yanlış anlatıldı.', $one );
$expect( ! empty( $see( $shirt->get_id() )['items'][0]['many'] ) && null === $see( $free->get_id() ), 'Bedenli ya da fiyatsız ürün yanlış anlatıldı.' );
$add = static function ( WC_Product $product, string $answer, int $who = 0 ) use ( $as ): array {
	$_COOKIE['codela_cerez'] = $answer;
	unset( $_COOKIE['codela_eklenen'] );
	$as( $who, static fn() => Visits::added( 'x', $product->get_parent_id() ?: $product->get_id(), 2, $product->get_parent_id() ? $product->get_id() : 0 ) );
	$text = (string) ( $_COOKIE['codela_eklenen'] ?? '' );
	unset( $_COOKIE['codela_eklenen'], $_COOKIE['codela_cerez'] );
	return (array) json_decode( (string) base64_decode( strtr( $text, '-_', '+/' ) ), true );
};
if ( ! headers_sent() ) {
	$one = $add( $parts['M'], 'google:1,meta:0.1' );
	$expect( 1 === count( $one ) && [ (string) $shirt->get_id(), (string) $parts['M']->get_id(), 'M', 2 ] === [ $one[0]['id'], $one[0]['unit'], $one[0]['variant'], (int) $one[0]['count'] ], 'Sepete eklenen yanlış yazıldı.', $one );
	$expect( [] === $add( $bag, 'google:0,ads:0,meta:0,tiktok:0.1' ) && [] === $add( $bag, '' ) && [] === $add( $bag, 'google:1.1', $owner->ID ), 'İzin vermeyen ya da mağaza sahibi izlendi.' );
}

/* A sale: told once, for an order that stands, without a word about the person. */
$sell = static function ( string $status, string $when = 'now' ) use ( $bag, $parts ): WC_Order {
	$order = wc_create_order( [ 'status' => $status ] );
	$order->add_product( $bag, 1 );
	$order->add_product( $parts['S'], 2 );
	$post = new WC_Order_Item_Shipping();
	$post->set_total( '50' );
	$order->add_item( $post );
	$order->set_billing_first_name( 'Gizlenen' );
	$order->set_billing_last_name( 'Alıcıoğlu' );
	$order->set_billing_email( 'gizlenen@example.com' );
	$order->set_billing_phone( '05550001122' );
	$order->set_billing_address_1( 'Kapalı Sokak 5' );
	$order->calculate_totals();
	$order->set_date_created( strtotime( $when ) );
	$order->save();
	return $order;
};
$thanks = static fn( WC_Order $order, ?string $key = null ) => $as( 0, static fn() => $page( [ 'page_id' => wc_get_page_id( 'checkout' ) ], [ 'key' => $key ?? $order->get_order_key() ], [ 'order-received' => $order->get_id() ] ) );
$orders = [];
foreach ( [ 'processing', 'on-hold', 'completed' ] as $status ) { $orders[] = $order = $sell( $status ); $one = $thanks( $order ); $expect( 'sale' === ( $one['page']['kind'] ?? '' ) && 530.0 === (float) $one['page']['value'] && 50.0 === (float) $one['page']['shipping'] && 2 === count( $one['page']['items'] ) && (string) $parts['S']->get_id() === $one['page']['items'][1]['unit'], "$status sipariş satış sayılmadı.", $one['page'] ?? null ); }
foreach ( [ 'Gizlenen', 'Alıcıoğlu', 'gizlenen@', '0555', 'Kapalı', $orders[0]->get_order_key() ] as $word ) { $expect( ! str_contains( $thanks( $orders[0] )['raw'], $word ), 'Alıcının bilgisi sayfaya yazıldı.', $word ); }
foreach ( [ 'failed', 'cancelled', 'refunded', 'pending' ] as $status ) { $orders[] = $order = $sell( $status ); $expect( null === $thanks( $order )['page'], "$status sipariş satış sayıldı." ); }
$orders[] = $old = $sell( 'processing', '-3 days' );
$expect( null === $thanks( $old )['page'] && null === $thanks( $orders[0], 'wc_order_yanlis' )['page'], 'Eski ya da anahtarı yanlış sipariş satış sayıldı.' );
ob_start();
$as( 0, static fn() => $thanks( $orders[0] ) );
$GLOBALS['wp']->query_vars = [ 'order-received' => $orders[0]->get_id() ];
$_GET = [];
Visits::back();
$back = ob_get_clean();
$expect( str_contains( $back, 'sessionStorage' ) && ! str_contains( $back, $orders[0]->get_order_key() ), 'Yenilenen sayfa siparişi geri getiremez.', $back );

/* Changing one's mind. */
$expect( 1 === substr_count( Visits::footer( $footer ), 'data-codela-cerez' ) && 1 === substr_count( Visits::footer( '<footer><div><div>x</div></div></footer>' ), 'data-codela-cerez' ), 'Alt bölümde çerez tercihleri yok.' );
$rules = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $tag, 'post_content' => 'Kurallar' ] );
update_option( 'wp_page_for_privacy_policy', $rules );
$as( 0, static fn() => $page( [ 'page_id' => $rules ] ) );
$GLOBALS['wp_query']->in_the_loop = true;
$text = Visits::policy( 'Kurallar' );
$expect( str_starts_with( $text, 'Kurallar' ) && 4 === substr_count( $text, '<li>' ) && str_contains( $text, 'data-codela-cerez' ), 'Gizlilik sayfası firmaları söylemiyor.', $text );

/* The goods for Google. */
$opens = static function ( string $key ) use ( $call, $as ): array {
	return $as( 0, static function () use ( $call, $key ) {
		[ $status, , $response ] = $call( 'GET', "urunler/$key.xml" );
		$text = '';
		// The list is handed out piece by piece; the pieces are gathered here.
		ob_start( static function ( $piece ) use ( &$text ) { $text .= $piece; return ''; } );
		$served = apply_filters( 'rest_pre_serve_request', false, $response, new WP_REST_Request(), rest_get_server() );
		ob_end_flush();
		remove_all_filters( 'rest_pre_serve_request' );
		return [ $status, $served ? $text : '' ];
	} );
};
$expect( 404 === $opens( str_repeat( '0', 24 ) )[0], 'Kapalı liste açıldı.' );
$list = $call( 'POST', 'panel/links/goods', [ 'on' => true ] )[1]['visit']['goods'];
preg_match( '/([a-f0-9]{24})\.xml$/', $list['url'], $key );
$expect( $key && $list['url'] === $call( 'POST', 'panel/links/goods', [ 'on' => true ] )[1]['visit']['goods']['url'], 'Listenin adresi değişti.', $list );
[ $status, $xml ] = $opens( $key[1] );
$read = simplexml_load_string( $xml );
$expect( 200 === $status && false !== $read && 404 === $opens( str_repeat( 'a', 24 ) )[0], 'Liste okunmuyor ya da tahmin edilen adres açıldı.' );
$rows = [];
foreach ( $read->channel->item as $item ) { $row = []; foreach ( $item->children( 'g', true ) as $name => $value ) { $row[ $name ] = (string) $value; } $rows[ $row['id'] ] = $row; }
$row = $rows[ $bag->get_id() ];
// WooCommerce has a place for the barcode since 9.2.
$code = method_exists( $bag, 'get_global_unique_id' ) ? '4006381333931' : '';
$expect( [ "$tag Çanta \"Mavi\" & Gri", 'Çanta "Mavi" & Gri & anlatısı', '100.00 ' . get_woocommerce_currency(), '80.00 ' . get_woocommerce_currency(), 'in_stock', $code, 'new' ] === [ $row['title'], str_replace( ' [bir_kod]', '', $row['description'] ), $row['price'], $row['sale_price'], $row['availability'], $row['gtin'] ?? '', $row['condition'] ] && isset( $row['identifier_exists'] ) === ( '' === $code ) && str_contains( $row['image_link'], $tag ), 'Ürün listede yanlış.', $row );
foreach ( [ 'S' => '200.00', 'M' => '220.00' ] as $one => $price ) { $row = $rows[ $parts[ $one ]->get_id() ]; $expect( [ "$tag Gömlek $one", $one, (string) $shirt->get_id(), $price . ' ' . get_woocommerce_currency(), 'no' ] === [ $row['title'], $row['size'], $row['item_group_id'], $row['price'], $row['identifier_exists'] ], 'Beden listede yanlış.', $row ); }
$expect( 'out_of_stock' === $rows[ $gone->get_id() ]['availability'], 'Tükenen ürün satılıyor görünüyor.' );
foreach ( [ 'fotoğrafsız' => $bare, 'fiyatsız' => $free, 'gizli' => $quiet, 'örnek' => $demo, 'ana ürün' => $shirt ] as $what => $product ) { $expect( ! isset( $rows[ $product->get_id() ] ), "Listeye $what girdi." ); }
$call( 'POST', 'panel/links/goods', [ 'on' => false ] );
$expect( 404 === $opens( $key[1] )[0] && $list['url'] !== $call( 'POST', 'panel/links/goods', [ 'on' => true ] )[1]['visit']['goods']['url'], 'Kapanan adres çalışıyor.' );

/* A shop that is only being tried is measured by nobody. */
$no = static fn() => false;
add_filter( 'codela_store_app_links', $no );
$expect( [ false, '', null ] === [ $link()['can'], $link()['google'], $link()['goods'] ] && 403 === $call( 'POST', 'panel/links/visit/google', [ 'id' => 'G-AB12CD34EF' ] )[0] && 403 === $call( 'POST', 'panel/links/goods', [ 'on' => true ] )[0] && null === $as( 0, static fn() => $page( $home ) ), 'Deneme mağazası ölçülüyor.' );
remove_filter( 'codela_store_app_links', $no );

$settings = get_option( 'codela_settings' );
update_option( 'codela_settings', [ StoreApp::SETTING => 0 ] + $settings );
$expect( null !== $as( 0, static fn() => $page( $home ) ), 'Panel kapanınca modül de durdu.' );
update_option( 'codela_settings', $settings );
Codela\Core\ModuleRegistry::instance()->deactivate( 'measurement' );
$expect( null === $as( 0, static fn() => $page( $home ) ), 'Modül kapatılınca ölçüm sürüyor.' );
Codela\Core\ModuleRegistry::instance()->activate( 'measurement' );
update_option( 'codela_settings', $settings );

/* Leaving. */
$left = $call( 'POST', 'panel/links/visit/google/remove' )[1]['visit'];
$expect( [ '', false, '123456789012345' ] === [ $left['google'], $left['ads'], $left['meta'] ] && [ 'meta', 'tiktok' ] === array_keys( $as( 0, static fn() => $page( $home ) )['firms'] ), 'Google kesilince ötekiler etkilendi.', $left );
$expect( 401 === $as( 0, static fn() => $call( 'POST', 'panel/links/visit/google', [ 'id' => 'G-AB12CD34EF' ] ) )[0], 'Giriş yapmayan bağladı.' );

foreach ( $orders as $order ) { $order->delete( true ); }
foreach ( $made as $product ) { wc_get_product( $product->get_id() )->delete( true ); }
wp_delete_attachment( $photo, true );
wp_delete_post( $rules, true );
wp_dequeue_script( 'codela-visit' );
[ $GLOBALS['wp_query'], $GLOBALS['wp_the_query'], $GLOBALS['wp']->query_vars ] = $query;
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
WP_CLI::success( "Reklam ve ölçüm kabulü tamam: $checked kontrol." );
