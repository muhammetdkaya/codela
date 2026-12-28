<?php
/**
 * P1-44 acceptance on a real WordPress: Trendyol's orders in the panel, one stock in both places.
 *   wp eval-file tools/test-store-app-market-wordpress.php <owner-login>
 *
 * Trendyol is imitated (tools/fake-trendyol.php) with the fields of its own documents; nothing leaves the site.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppApi;
use Codela\Modules\Marketplaces\Markets;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
require_once __DIR__ . '/fake-trendyol.php';
require_once __DIR__ . '/fake-invoice-firms.php';
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Pazaryeri kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules', 'codela_market_trendyol', 'codela_biller', 'codela_geliver', 'woocommerce_manage_stock', 'woocommerce_calc_taxes' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'codela_active_modules', array_values( array_unique( array_merge( (array) $kept['codela_active_modules'], [ 'shipping', 'cargo-tracking', 'finance', 'invoice-pdf' ] ) ) ) );
Codela\Core\ModuleRegistry::instance()->flush();
update_option( 'woocommerce_manage_stock', 'yes' );
foreach ( [ 'codela_market_trendyol', 'codela_biller', 'codela_geliver' ] as $name ) { delete_option( $name ); }
foreach ( [ 'Codela\Modules\InvoicePdf\Module' => 'finance/invoice-pdf', 'Codela\Modules\CargoTracking\Module' => 'shipping/cargo-tracking' ] as $class => $at ) { if ( ! class_exists( $class ) ) { require_once CODELA_PLUGIN_DIR . "modules/$at/class-module.php"; } }
// "Kargoda" belongs to the cargo module, which takes its place when the site starts.
if ( ! isset( wc_get_order_statuses()['wc-shipped'] ) ) {
	register_post_status( 'wc-shipped', [ 'label' => 'Kargoda', 'public' => true ] );
	add_filter( 'wc_order_statuses', static fn( $all ) => $all + [ 'wc-shipped' => 'Kargoda' ] );
}
$GLOBALS['wp_rest_server'] = null;
$ask  = static function ( string $method, string $path, array $set = [], array $head = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/' . $path );
	foreach ( $set as $name => $value ) { $request->set_param( $name, $value ); }
	foreach ( $head as $name => $value ) { $request->set_header( $name, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$call = static fn( string $method, string $path, array $set = [] ) => $ask( $method, 'panel/' . $path, $set );
$mail = [];
$mute = static function ( $done, $letter ) use ( &$mail ) { $mail[] = $letter; return true; };
add_filter( 'pre_wp_mail', $mute, PHP_INT_MAX, 2 );
$t    = new Codela_Fake_Trendyol();
$g    = new Codela_Fake_Invoice_Firms();
add_filter( 'pre_http_request', [ $t, 'answer' ], PHP_INT_MAX, 3 );
add_filter( 'pre_http_request', [ $g, 'answer' ], PHP_INT_MAX, 3 );
$https = static fn( string $url ): string => str_replace( 'http://', 'https://', $url );
add_filter( 'rest_url', $https );

$tag    = strtoupper( wp_generate_password( 6, false ) );
$made   = [];
$goods  = static function ( string $sku, ?int $stock, array $more = [] ) use ( $tag, &$made ): WC_Product {
	$product = new WC_Product_Simple();
	$product->set_props( [ 'name' => "Deneme & $sku", 'regular_price' => '100', 'sku' => "$tag-$sku", 'manage_stock' => null !== $stock ] + ( null === $stock ? [] : [ 'stock_quantity' => $stock ] ) + $more );
	$product->save();
	$made[] = $product->get_id();
	return $product;
};
$left   = static fn( WC_Product $product ) => wc_get_product( $product->get_id() )->get_stock_quantity();
$kept_of = static fn(): array => (array) get_option( 'codela_market_trendyol', [] );
$age    = static function ( array $change ) use ( $kept_of ): void { update_option( 'codela_market_trendyol', $change + $kept_of(), false ); };
/** The clock's own round, a while after the last one. */
$round  = static function () use ( $age ): void { $age( [ 'at' => 0, 'again' => 0 ] ); $who = get_current_user_id(); wp_set_current_user( 0 ); do_action( 'codela_market_sync', 'trendyol' ); wp_set_current_user( $who ); };
$orders = [];
$of     = static function ( string $parcel ) use ( &$orders ): ?WC_Order {
	$found = wc_get_orders( [ 'limit' => 5, 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ), 'meta_key' => '_codela_market_package', 'meta_value' => 'trendyol-' . $parcel ] );
	foreach ( $found as $order ) { $orders[ $order->get_id() ] = $order; }
	return 1 === count( $found ) ? $found[0] : ( $found ? WP_CLI::error( 'Pazaryeri kabulü: Bir paket iki sipariş oldu.' ) : null );
};
$join   = static fn( array $more = [] ) => $call( 'POST', 'links/market/trendyol', $more + [ 'seller' => Codela_Fake_Trendyol::SELLER, 'key' => Codela_Fake_Trendyol::KEY, 'secret' => Codela_Fake_Trendyol::SECRET ] );

/* ------------------------------------------------------------ The keys */

wp_set_current_user( $owner->ID );
$bag   = $goods( 'CANTA', 10 );
$cup   = $goods( 'KUPA', 5 );
// The barcode has its own field in WooCommerce since 9.2.
update_post_meta( $cup->get_id(), '_global_unique_id', '8690000000017' );
$plain = $goods( 'SAYISIZ', null );
$shirt = new WC_Product_Variable();
$size  = new WC_Product_Attribute();
$size->set_name( 'Beden' );
$size->set_options( [ 'M', 'L' ] );
$size->set_visible( true );
$size->set_variation( true );
$shirt->set_props( [ 'name' => 'Tişört', 'sku' => "$tag-TSRT", 'attributes' => [ $size ] ] );
$shirt->save();
$made[] = $shirt->get_id();
$kinds  = [];
foreach ( [ 'M' => 4, 'L' => 6 ] as $letter => $count ) {
	$kind = new WC_Product_Variation();
	$kind->set_props( [ 'parent_id' => $shirt->get_id(), 'attributes' => [ 'beden' => $letter ], 'regular_price' => '50', 'sku' => "$tag-TSRT-$letter", 'manage_stock' => true, 'stock_quantity' => $count ] );
	$kind->save();
	$kinds[ $letter ] = $kind;
}
$t->put( "$tag-CANTA", 7, 'Çanta' );
$t->put( '8690000000017', 5, 'Kupa' );
$t->put( 'BARKOD-M', 4, 'Tişört', strtolower( "$tag-tsrt-m" ) );
$t->put( 'BARKOD-L', 1, 'Tişört', "$tag-TSRT-L" );
$t->put( "$tag-SAYISIZ", 3, 'Sayısız' );
$t->put( 'ORADA-VAR', 9, 'Burada olmayan' );

$expect( ! $call( 'GET', 'links' )[1]['markets']['trendyol']['on'] && ! $t->log, 'Bağlanmadan Trendyol’a gidildi.' );
foreach ( [ [ 'key' => 'yanlis-anahtar' ], [ 'seller' => '999' ], [ 'seller' => 'abc' ], [ 'secret' => "iki satır\nyazı" ] ] as $wrong ) { $expect( 'panel_market_key' === $join( $wrong )[1]['code'] && ! $kept_of(), 'Yanlış anahtar kabul edildi.', $wrong ); }
$t->down = true;
$expect( 'panel_market_down' === $join()[1]['code'] && ! $kept_of(), 'Trendyol kapalıyken bağlandı.' );
$t->down = false;
$shut = static fn() => false;
add_filter( 'codela_store_app_links', $shut, PHP_INT_MAX );
$expect( 'panel_forbidden' === $join()[1]['code'] && ! $call( 'GET', 'links' )[1]['markets']['trendyol']['can'], 'Deneme mağazası gerçek hesaba bağlandı.' );
remove_filter( 'codela_store_app_links', $shut, PHP_INT_MAX );

// What waits there comes in, without touching what is counted here; what has left long ago does not.
$early = $t->sell( [ [ "$tag-CANTA", 2, 150.5 ] ], [ 'at' => time() - DAY_IN_SECONDS ] );
$gone  = $t->sell( [ [ "$tag-CANTA", 1, 150 ] ], [ 'at' => time() - 3 * DAY_IN_SECONDS, 'status' => 'Shipped', 'shipmentPackageStatus' => 'Shipped' ] );
$link  = $join( [ 'key' => ' ' . Codela_Fake_Trendyol::KEY . "\n" ] );
$GLOBALS['wp_rest_server'] = null; // The next request: the module is on from its start.
$expect( 200 === $link[0] && $link[1]['markets']['trendyol']['on'] && $link[1]['markets']['trendyol']['job'] && ! $link[1]['markets']['trendyol']['stock'], 'Bağlanmadı.', $link );
$raw = wp_json_encode( [ $kept_of(), $link, $call( 'GET', 'links' ), StoreApp::boot_data() ] );
$expect( ! str_contains( $raw, Codela_Fake_Trendyol::KEY ) && ! str_contains( $raw, Codela_Fake_Trendyol::SECRET ) && ! str_contains( $raw, end( $t->hooks )['apiKey'] ), 'Anahtar açıkta duruyor ya da panele dönüyor.' );
$hook = end( $t->hooks );
$expect( 1 === count( $t->hooks ) && str_ends_with( $hook['url'], '/codela/v1/market/ty' ) && ! preg_match( '/trendyol|dolap/i', $hook['url'] ) && 'API_KEY' === $hook['authenticationType'], 'Haber adresi yanlış kuruldu.', $hook );
$expect( wp_next_scheduled( 'codela_market_sync', [ 'trendyol' ] ) && codela_is_module_active( 'cargo-tracking' ), 'Arka plan ya da kargo modülü açılmadı.' );
$now = $call( 'POST', 'links/market/trendyol/work' )[1]['markets']['trendyol'];
$expect( null === $now['job'] && [ 5, 1, 2, 1 ] === [ $now['found']['matched'], $now['found']['loose'], $now['found']['differ'], $now['found']['plain'] ] && 'ORADA-VAR' === $now['found']['list'][0]['code'], 'Ürünler yanlış eşleşti.', $now );
$differ = array_column( $now['found']['changes'], null, 'name' );
$expect( [ 10, 4 ] === [ $differ['Deneme & CANTA']['ours'], $differ['Deneme & CANTA']['theirs'] ], 'Farklı adetler yanlış söylendi.', $now['found']['changes'] );
$order = $of( $early );
$expect( $order && ! $of( $gone ) && 10 === $left( $bag ) && ! $t->batches, 'Bekleyen sipariş gelmedi, eskisi geldi ya da stoklara sorulmadan dokunuldu.' );

/* ------------------------------------------------------------ One order */

$seen = $call( 'GET', 'orders/' . $order->get_id() )[1];
$expect( 'processing' === $order->get_status() && 301.0 === (float) $order->get_total() && $order->get_date_paid() && abs( $order->get_date_created()->getTimestamp() - ( time() - DAY_IN_SECONDS ) ) < 60, 'Siparişin tutarı, durumu ya da tarihi yanlış.', $order->get_data() );
$expect( 'Trendyol' === $seen['via'] && 'ready' === $seen['state'] && '' === $seen['label'] && '' === $seen['next'] && ! $seen['canCancel'] && ! $seen['canRefund'] && ! $seen['canEdit'] && 'Trendyol' === $seen['method'] && '' === $seen['email'], 'Sipariş sayfası yanlış.', $seen );
$expect( 'Deneme & CANTA' === $seen['items'][0]['name'] && $bag->get_id() === $seen['items'][0]['product'] && 2 === (int) $seen['items'][0]['qty'] && 301.0 === (float) $seen['items'][0]['total'] && 'İstanbul' === $seen['city'] && 'Ece Deneme' === $seen['to'] && in_array( 'Caferağa Mah', $seen['address'], true ), 'Ürün ya da adres yanlış.', $seen );
$expect( [ $t->parcels[ $early ]['orderNumber'], 'new', 'Yurtiçi Kargo', (string) $t->parcels[ $early ]['cargoTrackingNumber'], true, 0 ] === [ $seen['market']['number'], $seen['market']['state'], $seen['market']['carrier'], $seen['market']['code'], $seen['market']['pick'], $seen['market']['loose'] ] && $seen['market']['due'] > time(), 'Trendyol bilgileri yanlış.', $seen['market'] );
$expect( ! array_filter( $mail, static fn( $m ) => str_contains( wp_json_encode( $m['to'] ), 'trendyolmail' ) ), 'Trendyol müşterisine mağazadan mektup gitti.' );
$expect( 'Trendyol' === array_column( $call( 'GET', 'orders', [ 'filter' => 'ready', 'page' => 1 ] )[1]['rows'], 'via', 'id' )[ $order->get_id() ], 'Listede Trendyol yazmıyor.' );
foreach ( [ [ 'do' => 'ship', 'from' => 'processing', 'carrier' => 'aras', 'tracking' => '1', 'notify' => false ], [ 'do' => 'cancel', 'from' => 'processing' ] ] as $try ) { $expect( 409 === $call( 'POST', 'orders/' . $order->get_id(), $try )[0], 'Trendyol siparişi buradan yürütüldü.', $try ); }
$round();
$expect( 1 === count( $order->get_items() ) && $of( $early )->get_date_modified()->getTimestamp() === $order->get_date_modified()->getTimestamp(), 'Değişmeyen siparişe yeniden dokunuldu.' );

// "Hazırlamaya başla"
$pick = $call( 'POST', 'orders/' . $order->get_id() . '/market/pick' );
$expect( 200 === $pick[0] && 'Picking' === $t->parcels[ $early ]['status'] && 'picking' === $pick[1]['market']['state'] && ! $pick[1]['market']['pick'] && 'Hazırlanıyor' === $pick[1]['label'] && 'ready' === $pick[1]['state'], 'Hazırlanıyor denmedi.', $pick );
$expect( 'panel_changed' === $call( 'POST', 'orders/' . $order->get_id() . '/market/pick' )[1]['code'] && 1 === count( $t->asked( 'PUT', 'shipment-packages' ) ), 'İkinci kez söylendi.' );
$second = $t->sell( [ [ "$tag-CANTA", 1, 150 ] ] );
$third  = $t->sell( [ [ "$tag-CANTA", 1, 150 ] ] );
$fourth = $t->sell( [ [ "$tag-CANTA", 1, 150 ] ] );
$round();
$t->lose = 'shipment-packages';
$expect( 'picking' === $call( 'POST', 'orders/' . $of( $second )->get_id() . '/market/pick' )[1]['market']['state'], 'Cevabı kaybolan adım anlaşılmadı.' );
$t->turn( $third, 'Cancelled' );
$pick = $call( 'POST', 'orders/' . $of( $third )->get_id() . '/market/pick' );
$expect( 200 === $pick[0] && 'cancelled' === $pick[1]['state'] && 'gone' === $pick[1]['market']['state'], 'Bu arada iptal edilen paket görülmedi.', $pick );
$t->refuse = 'shipment-packages';
$pick = $call( 'POST', 'orders/' . $of( $fourth )->get_id() . '/market/pick' );
$expect( 'panel_market_no' === $pick[1]['code'] && 'Bu işlem yapılamaz.' === $pick[1]['data']['note'] && 'new' === $call( 'GET', 'orders/' . $of( $fourth )->get_id() )[1]['market']['state'], 'Trendyol’un sözü iletilmedi.', $pick );
$t->refuse = '';
$expect( 10 === $left( $bag ), 'Eşitleme kapalıyken stok değişti.' );

/* ------------------------------------------------------------ Whose numbers are right */

$expect( 200 === $call( 'POST', 'links/market/trendyol/stock', [ 'right' => 'shop' ] )[0], 'Eşitleme açılmadı.' );
$now = $call( 'POST', 'links/market/trendyol/work' )[1]['markets']['trendyol'];
$expect( $now['stock'] && null === $now['job'] && [ 10, 5, 4, 6, 3, 9 ] === array_column( $t->goods, 'stock' ), 'Mağazadaki adetler Trendyol’a gitmedi ya da sayılmayan ürüne dokunuldu.', $t->goods );
$sent = $t->asked( 'POST', 'price-and-inventory' );
$expect( 1 === count( $sent ) && 2 === count( $sent[0][2]['items'] ), 'Değişmeyen adet de gönderildi.', $sent );

// A sale there comes off here; a sale here comes off there.
$fresh = $t->sell( [ [ "$tag-CANTA", 3, 150 ], [ 'BARKOD-M', 1, 49.99 ], [ 'ORADA-VAR', 1, 20 ] ] );
$round();
$order = $of( $fresh );
$expect( 7 === $left( $bag ) && 3 === $left( $kinds['M'] ) && 519.99 === (float) $order->get_total() && 1 === $call( 'GET', 'orders/' . $order->get_id() )[1]['market']['loose'], 'Trendyol’daki satış mağazadan düşmedi.', [ $left( $bag ), $left( $kinds['M'] ), $order->get_total() ] );
$round();
$expect( 7 === $left( $bag ) && 7 === $t->goods[ "$tag-CANTA" ]['stock'], 'Aynı satış iki kez düştü.' );
wc_update_product_stock( $bag, 2, 'decrease' );
$expect( wp_next_scheduled( 'codela_market_now', [ 'trendyol' ] ), 'Mağazadaki satış arkada bekletilmedi.' );
do_action( 'codela_market_now', 'trendyol' );
$expect( 5 === $t->goods[ "$tag-CANTA" ]['stock'], 'Mağazadaki satış Trendyol’a gitmedi.', $t->goods );
$t->turn( $fresh, 'Cancelled' );
$round();
$expect( 'cancelled' === $of( $fresh )->get_status() && 8 === $left( $bag ) && 4 === $left( $kinds['M'] ) && 8 === $t->goods[ "$tag-CANTA" ]['stock'], 'İptalde stok geri gelmedi.', [ $left( $bag ), $t->goods ] );
// The orders that were here before the stock was made equal have not been counted: their end gives nothing back.
$t->turn( $fourth, 'Cancelled' );
$round();
$expect( 'cancelled' === $of( $fourth )->get_status() && 8 === $left( $bag ), 'Hiç düşmeyen stok geri eklendi.' );
$plain = wc_get_product( $plain->get_id() );
$plain->set_stock_status( 'outofstock' );
$plain->save();
$round();
$expect( 0 === $t->goods[ "$tag-SAYISIZ" ]['stock'], 'Tükendi denen ürün Trendyol’da satılıyor.' );

// The same numbers twice within a quarter of an hour are refused there: nothing is lost, and it is told only when it lasts.
wc_update_product_stock( $bag, 7 );
$round();
wc_update_product_stock( $bag, 8 );
$round();
wc_update_product_stock( $bag, 7 );
$round();
$now = $call( 'GET', 'links' )[1]['markets']['trendyol'];
$expect( 8 === $t->goods[ "$tag-CANTA" ]['stock'] && '' === $now['snag']['note'] && get_post_meta( $bag->get_id(), '_codela_market_send_trendyol', true ), 'Reddedilen adet unutuldu.', $now );
$age( [ 'snag' => [ 'since' => time() - HOUR_IN_SECONDS, 'note' => '' ] ] );
$round();
$expect( str_starts_with( $call( 'GET', 'links' )[1]['markets']['trendyol']['snag']['note'], '15 dakika' ), 'Uzun süren engel söylenmedi.' );
wc_update_product_stock( $kinds['L'], 5 );
$round();
$expect( 7 === $t->goods[ "$tag-CANTA" ]['stock'] && 5 === $t->goods['BARKOD-L']['stock'] && null === $call( 'GET', 'links' )[1]['markets']['trendyol']['snag'], 'Bekleyen adet sonra gitmedi.', $t->goods );
// Trendyol says later which one it did not take.
$t->locked = [ '8690000000017' ];
wc_update_product_stock( $cup, 2 );
$round();
$age( [ 'batches' => array_map( static fn( $b ) => [ $b[0], time() - 60 ], $kept_of()['batches'] ) ] );
$round();
$now = $call( 'GET', 'links' )[1]['markets']['trendyol'];
$expect( [ 'Deneme & KUPA', '8690000000017' ] === [ $now['bad'][0]['name'], $now['bad'][0]['code'] ] && str_starts_with( $now['bad'][0]['why'], 'Ürün kilitli' ) && ! $kept_of()['batches'], 'Alınmayan stok söylenmedi.', $now );
$t->locked = [];
// Once a day everything is compared again: a number changed there by hand comes right.
$t->goods[ "$tag-CANTA" ]['stock'] = 50;
$age( [ 'found' => [ 'at' => time() - 2 * DAY_IN_SECONDS ] + $kept_of()['found'] ] );
$round();
$expect( 7 === $t->goods[ "$tag-CANTA" ]['stock'] && 2 === $t->goods['8690000000017']['stock'] && ! $call( 'GET', 'links' )[1]['markets']['trendyol']['bad'], 'Günlük karşılaştırma yapılmadı.', $t->goods );

// The other way round: Trendyol's numbers are written here, also where nothing was counted.
$t->goods[ "$tag-CANTA" ]['stock']   = 20;
$t->goods[ "$tag-SAYISIZ" ]['stock'] = 12;
$count = count( $t->batches );
$call( 'POST', 'links/market/trendyol/stock', [ 'right' => 'market' ] );
$round();
$expect( 20 === $left( $bag ) && 12 === $left( $plain ) && wc_get_product( $plain->get_id() )->is_in_stock() && $count === count( $t->batches ), 'Trendyol’daki adetler mağazaya yazılmadı ya da geri gönderildi.', [ $left( $bag ), $left( $plain ) ] );
$call( 'POST', 'links/market/trendyol/stock', [ 'right' => 'off' ] );
wc_update_product_stock( $bag, 15 );
$round();
$expect( 20 === $t->goods[ "$tag-CANTA" ]['stock'] && 15 === $left( $bag ), 'Kapatılan eşitleme sürüyor.' );
$call( 'POST', 'links/market/trendyol/stock', [ 'right' => 'shop' ] );
$round();

/* ------------------------------------------------------------ A parcel's way */

$way = $t->sell( [ [ "$tag-CANTA", 1, 150 ] ], [ 'status' => 'Awaiting', 'shipmentPackageStatus' => 'Awaiting' ] );
$round();
$expect( 'on-hold' === $of( $way )->get_status() && ! $of( $way )->get_date_paid() && 14 === $left( $bag ) && 'wait' === $call( 'GET', 'orders/' . $of( $way )->get_id() )[1]['state'] && ! $call( 'GET', 'orders/' . $of( $way )->get_id() )[1]['market']['pick'], 'Onay bekleyen sipariş yanlış.', [ $of( $way )->get_status(), $of( $way )->get_date_paid(), $left( $bag ), $call( 'GET', 'orders/' . $of( $way )->get_id() )[1]['state'] ] );
foreach ( [ 'Created' => 'processing', 'Invoiced' => 'processing', 'Shipped' => 'shipped', 'AtCollectionPoint' => 'shipped', 'Delivered' => 'completed' ] as $status => $ours ) {
	$t->turn( $way, $status );
	$round();
	$expect( $ours === $of( $way )->get_status() && 14 === $left( $bag ), "Paket $status olunca sipariş ilerlemedi.", $of( $way )->get_status() );
}
$expect( $of( $way )->get_date_paid() && 'done' === $call( 'GET', 'orders/' . $of( $way )->get_id() )[1]['market']['state'], 'Teslim edilen sipariş yanlış.' );
// A word that is not known yet changes nothing.
$odd = $t->sell( [ [ 'BARKOD-L', 1, 40 ] ] );
$bad = $t->sell( [ [ 'BARKOD-L', 1, 40 ] ], [ 'currencyCode' => 'QQQ' ] );
$round();
$t->turn( $odd, 'YeniBirDurum' );
$round();
$expect( 'processing' === $of( $odd )->get_status() && 'new' === $call( 'GET', 'orders/' . $of( $odd )->get_id() )[1]['market']['state'], 'Bilinmeyen durum siparişi bozdu.' );
$expect( ! $of( $bad ), 'Alınamayan paket yarım kaldı.' );
unset( $t->parcels[ $bad ] );
// An older word after a newer one changes nothing.
$t->turn( $way, 'Picking', [ 'lastModifiedDate' => time() * 1000 - 90000 ] );
$round();
$expect( 'completed' === $of( $way )->get_status() && 'done' === $call( 'GET', 'orders/' . $of( $way )->get_id() )[1]['market']['state'], 'Eski haber siparişi geri götürdü.' );
$quick = $t->sell( [ [ "$tag-CANTA", 1, 150 ] ], [ 'status' => 'Shipped', 'shipmentPackageStatus' => 'Shipped' ] );
$round();
$expect( 'shipped' === $of( $quick )->get_status() && 13 === $left( $bag ), 'Yola çıkmış yeni sipariş yanlış geldi.', [ $of( $quick )?->get_status(), $left( $bag ) ] );
$t->turn( $quick, 'UnDeliveredAndReturned' );
$round();
$expect( 'cancelled' === $of( $quick )->get_status() && 14 === $left( $bag ), 'Geri dönen paket yanlış.' );
$never = $t->sell( [ [ "$tag-CANTA", 1, 150 ] ], [ 'status' => 'Cancelled', 'shipmentPackageStatus' => 'Cancelled' ] );
$round();
$expect( ! $of( $never ), 'Hiç görülmemiş iptal sipariş oldu.' );
// Split there: the old parcel ends, its parts come in, and the shelf stays as it was.
$whole = $t->sell( [ [ "$tag-CANTA", 2, 150 ] ] );
$round();
$t->turn( $whole, 'UnPacked' );
$parts = [];
foreach ( [ 1, 2 ] as $i ) { $parts[] = $t->sell( [ [ "$tag-CANTA", 1, 150 ] ], [ 'split' => true, 'orderNumber' => $t->parcels[ $whole ]['orderNumber'], 'originPackageIds' => [ (int) $whole ] ] ); }
$round();
$expect( 'cancelled' === $of( $whole )->get_status() && 'processing' === $of( $parts[0] )->get_status() && 'processing' === $of( $parts[1] )->get_status() && 12 === $left( $bag ), 'Bölünen paket yanlış.', $left( $bag ) );
$expect( str_contains( wp_json_encode( $call( 'GET', 'orders/' . $of( $whole )->get_id() )[1]['history'], JSON_UNESCAPED_UNICODE ), 'bölündü' ), 'Bölünmenin sebebi yazmıyor.' );
// In the bin it stays in the bin.
$of( $parts[1] )->delete( false );
$t->turn( $parts[1], 'Shipped' );
$round();
$expect( 1 === count( wc_get_orders( [ 'limit' => 5, 'status' => [ 'trash', ...array_keys( wc_get_order_statuses() ) ], 'meta_key' => '_codela_market_package', 'meta_value' => 'trendyol-' . $parts[1] ] ) ), 'Çöpe atılan sipariş geri geldi.' );

// Many at once: page after page.
$t->size = 3;
$many    = [];
for ( $i = 0; $i < 5; $i++ ) { $many[] = $t->sell( [ [ 'BARKOD-L', 1, 40 ] ], [ 'lastModifiedDate' => time() * 1000 - 5000 + $i ] ); }
$age( [ 'since' => time() * 1000 - 2000 ] );
$round();
$expect( 5 === count( array_filter( array_map( $of, $many ) ) ) && '' === $kept_of()['cursor'], 'Uzun liste yarım kaldı.', $kept_of()['cursor'] );
$t->size = 0;
// A long silence is made up for in stretches that Trendyol accepts.
$age( [ 'since' => ( time() - 40 * DAY_IN_SECONDS ) * 1000, 'joined' => time() - 50 * DAY_IN_SECONDS, 'stock_at' => time() - 50 * DAY_IN_SECONDS ] );
$long = $t->sell( [ [ 'BARKOD-L', 1, 40 ] ], [ 'at' => time() - 35 * DAY_IN_SECONDS, 'status' => 'Delivered', 'shipmentPackageStatus' => 'Delivered' ] );
for ( $i = 0; $i < 4; $i++ ) { $round(); }
$expect( 'completed' === $of( $long )?->get_status() && $kept_of()['since'] > ( time() - HOUR_IN_SECONDS ) * 1000, 'Uzun aradan sonra kalan siparişler gelmedi.' );

/* ------------------------------------------------------------ Trendyol calls */

wp_set_current_user( 0 );
$news = $t->sell( [ [ 'BARKOD-L', 1, 40 ] ] );
$age( [ 'at' => 0 ] );
$asks = count( $t->log );
foreach ( [ [], [ 'x-api-key' => 'baska' ], [ 'x-api-key' => '' ] ] as $head ) { $expect( 401 === $ask( 'POST', 'market/ty', [ 'status' => 'Created' ], $head )[0], 'Anahtarsız haber kabul edildi.' ); }
$expect( 404 === $ask( 'POST', 'market/xx/yy', [], [] )[0] && 401 === $ask( 'POST', 'market/hb', [], [ 'x-api-key' => $hook['apiKey'] ] )[0] && $asks === count( $t->log ), 'Yanlış haber Trendyol’a soruldu.' );
$expect( 200 === $ask( 'POST', 'market/ty', [ 'shipmentPackageId' => 1, 'status' => 'Delivered' ], [ 'x-api-key' => $hook['apiKey'] ] )[0] && $of( $news ), 'Haber gelince sipariş çekilmedi.' );
wp_clear_scheduled_hook( 'codela_market_now', [ 'trendyol' ] );
$asks = count( $t->log );
$expect( 200 === $ask( 'POST', 'market/ty', [], [ 'x-api-key' => $hook['apiKey'] ] )[0] && $asks === count( $t->log ) && wp_next_scheduled( 'codela_market_now', [ 'trendyol' ] ), 'Arka arkaya gelen haberler tek soruda toplanmadı.' );
wp_set_current_user( $owner->ID );

/* ------------------------------------------------------------ The invoice */

update_option( 'codela_biller', [], false );
$expect( 200 === $call( 'POST', 'links/kolaybi', [ 'key' => $g->key, 'channel' => 'deneme-kanali' ] )[0], 'Fatura firması bağlanmadı.' );
Codela\Core\ModuleRegistry::instance()->flush();
$sale = $of( $news );
$bill = 'orders/' . $sale->get_id() . '/bill';
$look = $call( 'GET', $bill . '/make' )[1];
$expect( $look['open'] && '' === $look['why'] && 40.0 === (float) $look['total'] && 10.0 === (float) $look['lines'][0]['rate'] && ! $look['ship'] && in_array( 'tex', array_column( $look['carriers'], 0 ), true ), 'Trendyol siparişinin KDV’si ya da kargosu yeniden soruluyor.', $look );
$done = $call( 'POST', $bill . '/make', [ 'mark' => $look['mark'], 'vat' => [] ] );
$body = end( $g->made['drafts'] );
$expect( 'done' === $done[1]['biller']['state'] && $done[1]['file'] && [ 'https://www.trendyol.com/', 'payment-platform', 'Trendyol', '9860008925' ] === [ $body['internet_sale']['url'], $body['internet_sale']['payment_type'], $body['internet_sale']['payment_platform'], $body['internet_sale_shipment']['carrier_company_tax_number'] ], 'Fatura Trendyol satışı gibi kesilmedi.', [ $done, $body ] );
$expect( 'wait' === $done[1]['market']['state'] && wp_next_scheduled( 'codela_market_bill', [ $sale->get_id() ] ), 'Fatura Trendyol’a gitmek için beklemiyor.', $done[1]['market'] );
wp_set_current_user( 0 );
$t->down = true;
do_action( 'codela_market_bill', $sale->get_id() );
$expect( ! $t->bills && Markets::bill_of( wc_get_order( $sale->get_id() ) )['state'] === 'wait' && wp_next_scheduled( 'codela_market_bill', [ $sale->get_id() ] ), 'Trendyol kapalıyken fatura unutuldu.' );
$t->down = false;
do_action( 'codela_market_bill', $sale->get_id() );
wp_set_current_user( $owner->ID );
$expect( Codela_Fake_Invoice_Firms::file() === ( $t->bills[ $news ] ?? '' ) && 'sent' === $call( 'GET', $bill )[1]['market']['state'], 'Fatura Trendyol’a gitmedi.', $call( 'GET', $bill )[1]['market'] );
do_action( 'codela_market_bill', $sale->get_id() );
$expect( 'sent' === $call( 'GET', $bill )[1]['market']['state'], 'Gönderilen fatura yeniden gönderildi.' );
// There already: Trendyol's own words stand on the page.
$sale = $of( $many[0] );
$bill = 'orders/' . $sale->get_id() . '/bill';
$t->bills[ $many[0] ] = 'baska';
$look = $call( 'GET', $bill . '/make' )[1];
$call( 'POST', $bill . '/make', [ 'mark' => $look['mark'], 'vat' => [] ] );
$page = $call( 'POST', 'orders/' . $sale->get_id() . '/market/bill' );
$expect( 200 === $page[0] && [ 'bad', 'Bu paket için fatura zaten yüklü.' ] === [ $page[1]['market']['state'], $page[1]['market']['note'] ], 'Reddedilen fatura anlatılmadı.', $page );
// A practice invoice stays here.
$sale = $of( $many[1] );
$age_biller = static fn( bool $on ) => update_option( 'codela_biller', [ 'test' => $on ] + get_option( 'codela_biller' ), false );
$age_biller( true );
$bill = 'orders/' . $sale->get_id() . '/bill';
$look = $call( 'GET', $bill . '/make' )[1];
$page = $call( 'POST', $bill . '/make', [ 'mark' => $look['mark'], 'vat' => [] ] );
$call( 'POST', 'orders/' . $sale->get_id() . '/market/bill' );
$expect( ! isset( $t->bills[ $many[1] ] ) && '' === $page[1]['market']['state'], 'Deneme faturası Trendyol’a gitti.', $page );
$age_biller( false );

// A company, and a person whose number Trendyol knows: the number is never kept here.
$firm  = $t->sell( [ [ 'BARKOD-L', 1, 40 ] ], [ 'commercial' => true, 'invoiceAddress' => [ 'taxNumber' => '1234567890', 'taxOffice' => 'Kadıköy', 'company' => 'Örnek Ticaret A.Ş.' ] + reset( $t->parcels )['invoiceAddress'] ] );
$known = $t->sell( [ [ 'BARKOD-L', 1, 40 ] ], [ 'identityNumber' => '10000000146', 'cargoProviderName' => 'Trendyol Express Marketplace' ] );
wc_update_product_stock( $kinds['L'], 50 );
$round();
$dump = wp_json_encode( [ array_map( static fn( $m ) => $m->get_data(), $of( $firm )->get_meta_data() ), array_map( static fn( $m ) => $m->get_data(), $of( $known )->get_meta_data() ) ] );
$expect( ! str_contains( $dump, '1234567890' ) && ! str_contains( $dump, '10000000146' ), 'Vergi ya da kimlik numarası siparişte açık duruyor.' );
$page = $call( 'GET', 'orders/' . $of( $firm )->get_id() . '/bill' )[1];
$expect( [ 'Örnek Ticaret A.Ş.', 'Kadıköy', 'business_id', '' ] === [ $page['to']['company'], $page['to']['office'], $page['to']['field'], $page['to']['key'] ] && str_ends_with( $page['to']['masked'], '7890' ) && str_contains( $page['to']['masked'], '*' ), 'Firma bilgileri yanlış.', $page['to'] );
foreach ( [ [ $firm, '1234567890', true ], [ $known, '10000000146', false ] ] as [ $parcel, $number, $company ] ) {
	$sale = $of( $parcel );
	$bill = 'orders/' . $sale->get_id() . '/bill';
	$ref  = new ReflectionProperty( Markets::class, 'numbers' );
	$ref->setAccessible( true );
	$ref->setValue( null, [] );
	$t->down = true;
	$expect( 'bill_number' === $call( 'GET', $bill . '/make' )[1]['why'], 'Numara sorulamazken fatura başkasının adına kesilecekti.' );
	$t->down = false;
	$ref->setValue( null, [] );
	$look = $call( 'GET', $bill . '/make' )[1];
	$expect( '' === $look['why'] && $company === $look['to']['company'] && str_contains( $look['to']['number'], '*' ), 'Alıcı yanlış.', $look );
	$done = $call( 'POST', $bill . '/make', [ 'mark' => $look['mark'], 'vat' => [] ] );
	$expect( 'done' === $done[1]['biller']['state'] && $number === end( $g->made['contacts'] )['identity_no'], 'Fatura alıcının numarasıyla kesilmedi.', [ $done, end( $g->made['contacts'] ) ] );
}
$expect( '8590921777' === end( $g->made['drafts'] )['internet_sale_shipment']['carrier_company_tax_number'], 'Trendyol Express faturada yanlış.' );

/* ------------------------------------------------------------ Trouble, and the end */

$t->busy = true;
$now     = $kept_of()['since'];
$round();
$expect( $now === $kept_of()['since'] && '' === $call( 'GET', 'links' )[1]['markets']['trendyol']['broken'], 'Yoğunluk bağlantı hatası sayıldı ya da siparişler atlandı.' );
$t->busy = false;
$old     = $kept_of()['secret'];
$age( [ 'secret' => codela_encrypt_secret( wp_json_encode( [ 'key' => 'eski-anahtar', 'secret' => 'eski-gizli', 'call' => 'x' ] ) ) ] );
$round();
$expect( 'market_key' === $call( 'GET', 'links' )[1]['markets']['trendyol']['broken'], 'Kopan bağlantı söylenmedi.' );
$age( [ 'secret' => $old ] );
$expect( 200 === $join()[0] && $call( 'GET', 'links' )[1]['markets']['trendyol']['stock'] && 1 === count( $t->hooks ), 'Yenilenen anahtar eşitlemeyi kapattı ya da eski haber adresi kaldı.', $t->hooks );
$round();
$expect( '' === $call( 'GET', 'links' )[1]['markets']['trendyol']['broken'], 'Onarılan bağlantı hâlâ bozuk görünüyor.' );
$end = $call( 'POST', 'links/market/trendyol/remove' );
$expect( ! $end[1]['markets']['trendyol']['on'] && ! $t->hooks && ! str_contains( wp_json_encode( $kept_of() ), 'codela:' ) && empty( $kept_of()['secret'] ) && ! wp_next_scheduled( 'codela_market_sync', [ 'trendyol' ] ) && ! get_post_meta( $bag->get_id(), '_codela_market_goods_trendyol', true ), 'Kesilen bağlantıdan iz kaldı.', $kept_of() );
$asks = count( $t->log );
wc_update_product_stock( $bag, 3 );
do_action( 'codela_market_sync', 'trendyol' );
$seen = $call( 'GET', 'orders/' . $of( $early )->get_id() )[1];
$expect( $asks === count( $t->log ) && 'Trendyol' === $seen['via'] && ! $seen['market']['pick'] && 'panel_changed' === $call( 'POST', 'links/market/trendyol/match' )[1]['code'], 'Kesilen bağlantı sürüyor ya da siparişler kayboldu.' );
$expect( 400 === $call( 'POST', 'links/market/baska', [ 'seller' => '1', 'key' => 'x', 'secret' => 'y' ] )[0], 'Bilinmeyen pazaryeri kabul edildi.' );

foreach ( array_keys( $t->parcels ) as $parcel ) { $of( (string) $parcel ); }
foreach ( $orders as $id => $order ) { $order->delete( true ); foreach ( [ 'codela_market_bill', 'codela_biller_go' ] as $event ) { wp_clear_scheduled_hook( $event, [ $id ] ); } }
foreach ( wc_get_orders( [ 'limit' => -1, 'status' => 'trash', 'meta_key' => '_codela_market_package', 'meta_value' => 'trendyol-' . $parts[1] ] ) as $order ) { $order->delete( true ); }
foreach ( $kinds as $kind ) { $kind->delete( true ); }
foreach ( $made as $id ) { wc_get_product( $id )->delete( true ); }
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
foreach ( [ 'codela_market_sync', 'codela_market_now' ] as $event ) { wp_clear_scheduled_hook( $event, [ 'trendyol' ] ); }
null === $kept['codela_biller'] && wp_clear_scheduled_hook( 'codela_biller_day' );
Codela\Core\ModuleRegistry::instance()->flush();
WP_CLI::success( "Pazaryeri kabulü tamam: $checked kontrol." );
