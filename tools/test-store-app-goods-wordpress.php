<?php
/**
 * P1-64 acceptance on a real WordPress: goods, a service or a file, and the Google page, in the store app.
 *   wp eval-file tools/test-store-app-goods-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppGoods;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Ürün türü kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );
$kept = get_option( 'codela_settings', null );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept );
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$code = static fn( array $answer ): string => (string) ( $answer[1]['code'] ?? '' );
$file = static function ( string $name, string $inside ): array { $path = wp_tempnam( 'tur' ); file_put_contents( $path, $inside ); return [ 'name' => $name, 'tmp_name' => $path ]; };
$pdf  = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";

/* ------------------------------------------------ A service */
[ $status, $made ] = $call( 'POST', 'products', [ 'name' => 'Seramik & çamur dersi', 'price' => '750', 'description' => 'İki saatlik ders.', 'visible' => true ] );
$expect( $status < 300 && 'goods' === $made['kind'] && [] === $made['files'] && true === $made['shipped'], 'Yeni ürün, ürün olarak açılmalı.', $made );
$pid = (int) $made['id'];
[ $status, $data ] = $call( 'POST', "products/$pid/kind", [ 'kind' => 'service' ] );
$product = wc_get_product( $pid );
$expect( 200 === $status && 'service' === $data['kind'] && false === $data['shipped'] && $product->is_virtual() && ! $product->needs_shipping(), 'Hizmet kargoya konu olmamalı.', $data );
$expect( 400 === $call( 'POST', "products/$pid/kind", [ 'kind' => 'baska' ] )[0], 'Bilinmeyen tür geçti.' );

/* ------------------------------------------------ A file */
$expect( 'panel_nofile' === $code( $call( 'POST', "products/$pid/kind", [ 'kind' => 'file' ] ) ), 'Dosyasız ürün dosya oldu.' );
$expect( 'panel_file' === $code( $call( 'POST', "products/$pid/file" ) ), 'Boş yükleme geçti.' );
foreach ( [ [ 'kabuk.php', '<?php echo 1;' ], [ 'sayfa.html', '<script>1</script>' ], [ 'resim.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>' ], [ 'kalip.php.pdf.php', $pdf ] ] as $bad ) {
	$answer = StoreAppGoods::keep( wc_get_product( $pid ), $file( ...$bad ) );
	$expect( is_wp_error( $answer ) && ! wc_get_product( $pid )->get_downloads(), 'İzin verilmeyen dosya kabul edildi.', $bad[0] );
}
$data = StoreAppGoods::keep( wc_get_product( $pid ), $file( 'Örgü Kalıbı.pdf', $pdf ) );
$expect( ! is_wp_error( $data ) && 'file' === $data['kind'] && 'Örgü Kalıbı' === $data['files'][0]['name'], 'Dosya eklenmedi.', is_wp_error( $data ) ? $data->get_error_data() : $data );
$product = wc_get_product( $pid );
$link    = array_values( $product->get_downloads() )[0]->get_file();
$expect( (bool) preg_match( '#/woocommerce_uploads/codela/Orgu-Kalibi-[a-z0-9]{12}\.pdf$#', $link ), 'Dosya kapalı klasörde değil.', $link );
$expect( 'Orgu-Kalibi.pdf' === StoreAppGoods::plain_name( wp_basename( $link ), $pid ) && 'baska.pdf' === StoreAppGoods::plain_name( 'baska.pdf', $pid ), 'İnen dosyanın adı sade değil.' );
$first = $data['files'][0]['id'];
$expect( 'panel_lastfile' === $code( $call( 'POST', "products/$pid/file/drop", [ 'file' => $first ] ) ), 'Satıştaki ürünün tek dosyası silindi.' );
$data = StoreAppGoods::keep( wc_get_product( $pid ), $file( 'ek.pdf', $pdf ) );
$expect( 2 === count( $data['files'] ), 'İkinci dosya eklenmedi.', $data['files'] );
[ $status, $data ] = $call( 'POST', "products/$pid/file/drop", [ 'file' => $first ] );
$expect( 200 === $status && [ 'ek' ] === array_column( $data['files'], 'name' ), 'Dosya kaldırılmadı.', $data );
$expect( 'panel_changed' === $code( $call( 'POST', "products/$pid/file/drop", [ 'file' => $first ] ) ), 'Olmayan dosya silinebildi.' );

/* ------------------------------------------------ Its order */
$order = wc_create_order();
$order->add_product( wc_get_product( $pid ), 1 );
$order->set_billing_email( 'tur-deneme@example.com' );
$order->calculate_totals();
$expect( ! StoreAppApi::has_physical( $order ), 'Dosya siparişi kargo bekliyor.' );
add_filter( 'pre_wp_mail', '__return_true' );
$order->payment_complete();
$order = wc_get_order( $order->get_id() );
$expect( 'completed' === $order->get_status() && 1 === count( $order->get_downloadable_items() ), 'Ödenen dosya müşteriye açılmadı.', [ $order->get_status() ] );
$expect( 'panel_fileoptions' === $code( $call( 'POST', "products/$pid/options", [ 'sizes' => [ 'S' ], 'colors' => [], 'stock' => [] ] ) ), 'Dosyaya beden eklendi.' );
$call( 'POST', "products/$pid/kind", [ 'kind' => 'service' ] );
$other = wc_create_order();
$other->add_product( wc_get_product( $pid ), 1 );
$other->calculate_totals();
$other->payment_complete();
$other = wc_get_order( $other->get_id() );
$expect( 'processing' === $other->get_status() && 'finish' === StoreAppApi::next_step( $other ), 'Hizmet siparişinde sıradaki iş “tamamla” olmalı.', [ $other->get_status(), StoreAppApi::next_step( $other ) ] );

/* ------------------------------------------------ Checkout */
wc_load_cart();
WC()->cart->empty_cart();
WC()->cart->add_to_cart( $pid );
add_filter( 'woocommerce_is_checkout', '__return_true' );
$sent = StoreAppGoods::short_checkout( [ 'billing' => [ 'billing_first_name' => [ 'required' => true ], 'billing_neighborhood' => [ 'required' => true ], 'billing_address_1' => [ 'required' => true, 'priority' => 80 ], 'billing_postcode' => [] ] ] )['billing'];
$expect( [ 'billing_first_name', 'billing_address_1' ] === array_keys( $sent ) && false === $sent['billing_address_1']['required'] && 80 === $sent['billing_address_1']['priority'], 'Hizmette uzun adres soruluyor.', $sent );
$expect( [ 'bacs' ] === array_keys( StoreAppGoods::no_door( [ 'bacs' => 1, 'cod' => 1 ] ) ), 'Hizmette kapıda ödeme görünüyor.' );
$goods = new WC_Product_Simple();
$goods->set_props( [ 'name' => 'Vazo', 'regular_price' => '100' ] );
$goods->save();
WC()->cart->add_to_cart( $goods->get_id() );
$expect( [ 'bacs', 'cod' ] === array_keys( StoreAppGoods::no_door( [ 'bacs' => 1, 'cod' => 1 ] ) ) && [ 'billing' => [ 'billing_postcode' => [] ] ] === StoreAppGoods::short_checkout( [ 'billing' => [ 'billing_postcode' => [] ] ] ), 'Kargolu sepette adres kısaldı.' );
remove_filter( 'woocommerce_is_checkout', '__return_true' );
WC()->cart->empty_cart();

/* ------------------------------------------------ Sizes keep the kind */
[ $status, $data ] = $call( 'POST', "products/$pid/options", [ 'sizes' => [ 'Sabah', 'Akşam' ], 'colors' => [], 'stock' => [] ] );
if ( 200 === $status ) {
	$parts = array_map( 'wc_get_product', wc_get_product( $pid )->get_children() );
	$expect( 2 === count( $parts ) && ! array_filter( $parts, static fn( $one ) => ! $one->is_virtual() ), 'Seçenek eklenince hizmet ürüne döndü.' );
	$expect( 'panel_fileoptions' === $code( $call( 'POST', "products/$pid/kind", [ 'kind' => 'file' ] ) ), 'Seçenekli ürün dosya oldu.' );
	$call( 'POST', "products/$pid/kind", [ 'kind' => 'goods' ] );
	$expect( ! array_filter( array_map( 'wc_get_product', wc_get_product( $pid )->get_children() ), static fn( $one ) => $one->is_virtual() ), 'Ürüne dönünce seçenekler hizmet kaldı.' );
}

/* ------------------------------------------------ Google */
$page = $call( 'GET', 'products/' . $goods->get_id() )[1];
$expect( null === $page['google'] || ( '' === $page['google']['title'] && str_starts_with( $page['google']['auto'][0], 'Vazo' ) ), 'Google görünümü boş başlamalı.', $page['google'] );
if ( $page['google'] ) {
	$gid = $goods->get_id();
	[ $status, $data ] = $call( 'POST', "products/$gid/google", [ 'title' => 'El yapımı vazo | <b>Ela</b> & Co', 'description' => "Tek tek\nyapılır.", 'address' => 'El Yapımı Vazo' ] );
	$expect( 200 === $status && 'El yapımı vazo | Ela & Co' === $data['google']['title'] && 'Tek tek yapılır.' === $data['google']['description'] && 'el-yapimi-vazo' === $data['google']['address'], 'Google yazısı kaydolmadı.', $data['google'] ?? $data );
	query_posts( [ 'p' => $gid, 'post_type' => 'product' ] );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	ob_start();
	\Codela\SEO\head();
	$head = (string) ob_get_clean();
	$expect( 'El yapımı vazo | Ela & Co' === \Codela\SEO\title( 'x' ) && str_contains( $head, '<meta name="description" content="Tek tek yapılır.">' ), 'Yazı sayfaya çıkmıyor.', $head );
	wp_reset_query();
	$data = $call( 'POST', "products/$gid/google", [ 'title' => '', 'description' => '', 'address' => '' ] )[1];
	$expect( '' === $data['google']['title'] && 'el-yapimi-vazo' === $data['google']['address'] && ! metadata_exists( 'post', $gid, '_codela_seo_title' ), 'Boşaltınca otomatiğe dönmedi.', $data['google'] );
}
wp_set_current_user( 0 );
$expect( in_array( $call( 'POST', "products/$pid/kind", [ 'kind' => 'goods' ] )[0], [ 401, 403 ], true ) && in_array( $call( 'POST', "products/$pid/file" )[0], [ 401, 403 ], true ), 'Girişsiz istek geçti.' );

foreach ( glob( wp_upload_dir()['basedir'] . '/woocommerce_uploads/codela/{Orgu-Kalibi,ek}-????????????.pdf', GLOB_BRACE ) as $left ) { if ( filemtime( $left ) >= (int) $_SERVER['REQUEST_TIME'] ) { wp_delete_file( $left ); } }
foreach ( [ $order, $other ] as $one ) { $one->delete( true ); }
foreach ( [ $pid, $goods->get_id() ] as $one ) { $one = wc_get_product( $one ); $one && $one->delete( true ); }
null === $kept ? delete_option( 'codela_settings' ) : update_option( 'codela_settings', $kept );
WP_CLI::success( "Ürün türü kabulü geçti: $checked denetim." );
