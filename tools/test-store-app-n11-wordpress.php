<?php
/**
 * P1-45 acceptance on a real WordPress: N11's orders in the panel, and one stock in three places.
 *   wp eval-file tools/test-store-app-n11-wordpress.php <owner-login>
 *
 * N11 and Trendyol are imitated (tools/fake-n11.php, tools/fake-trendyol.php); nothing leaves the site. What every
 * marketplace shares is tried in tools/test-store-app-market-wordpress.php.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
foreach ( [ 'fake-n11', 'fake-trendyol', 'fake-invoice-firms' ] as $file ) { require_once __DIR__ . "/$file.php"; }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'N11 kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules', 'codela_market_trendyol', 'codela_market_n11', 'codela_biller', 'codela_geliver', 'woocommerce_manage_stock', 'woocommerce_calc_taxes' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'codela_active_modules', array_values( array_unique( array_merge( (array) $kept['codela_active_modules'], [ 'shipping', 'cargo-tracking', 'finance', 'invoice-pdf' ] ) ) ) );
Codela\Core\ModuleRegistry::instance()->flush();
update_option( 'woocommerce_manage_stock', 'yes' );
foreach ( [ 'codela_market_trendyol', 'codela_market_n11', 'codela_biller', 'codela_geliver' ] as $name ) { delete_option( $name ); }
foreach ( [ 'Codela\Modules\InvoicePdf\Module' => 'finance/invoice-pdf', 'Codela\Modules\CargoTracking\Module' => 'shipping/cargo-tracking' ] as $class => $at ) { if ( ! class_exists( $class ) ) { require_once CODELA_PLUGIN_DIR . "modules/$at/class-module.php"; } }
if ( ! isset( wc_get_order_statuses()['wc-shipped'] ) ) {
	register_post_status( 'wc-shipped', [ 'label' => 'Kargoda', 'public' => true ] );
	add_filter( 'wc_order_statuses', static fn( $all ) => $all + [ 'wc-shipped' => 'Kargoda' ] );
}
$GLOBALS['wp_rest_server'] = null;
$ask  = static function ( string $method, string $path, array $set = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/' . $path );
	foreach ( $set as $name => $value ) { $request->set_param( $name, $value ); }
	return rest_do_request( $request );
};
$call = static function ( string $method, string $path, array $set = [] ) use ( $ask ) { $response = $ask( $method, 'panel/' . $path, $set ); return [ $response->get_status(), $response->get_data() ]; };
$mail = [];
add_filter( 'pre_wp_mail', static function ( $done, $letter ) use ( &$mail ) { $mail[] = $letter; return true; }, PHP_INT_MAX, 2 );
$n = new Codela_Fake_N11();
$t = new Codela_Fake_Trendyol();
$g = new Codela_Fake_Invoice_Firms();
foreach ( [ $n, $t, $g ] as $fake ) { add_filter( 'pre_http_request', [ $fake, 'answer' ], PHP_INT_MAX, 3 ); }
add_filter( 'rest_url', static fn( string $url ): string => str_replace( 'http://', 'https://', $url ) );

$tag   = strtoupper( wp_generate_password( 6, false ) );
$goods = static function ( string $sku, int $stock ) use ( $tag ): WC_Product {
	$product = new WC_Product_Simple();
	$product->set_props( [ 'name' => "Deneme $sku", 'regular_price' => '100', 'sku' => "$tag-$sku", 'manage_stock' => true, 'stock_quantity' => $stock ] );
	$product->save();
	return $product;
};
$left  = static fn( WC_Product $product ) => wc_get_product( $product->get_id() )->get_stock_quantity();
$age   = static function ( string $firm, array $change ): void { update_option( 'codela_market_' . $firm, $change + (array) get_option( 'codela_market_' . $firm, [] ), false ); };
$round = static function ( string ...$firms ) use ( $age ): void { foreach ( $firms ?: [ 'n11' ] as $firm ) { $age( $firm, [ 'at' => 0, 'again' => 0 ] ); $who = get_current_user_id(); wp_set_current_user( 0 ); do_action( 'codela_market_sync', $firm ); wp_set_current_user( $who ); } };
$of    = static fn( string $parcel, string $firm = 'n11' ): ?WC_Order => wc_get_orders( [ 'limit' => 1, 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ), 'meta_key' => '_codela_market_package', 'meta_value' => "$firm-$parcel" ] )[0] ?? null;
$link  = static fn( string $firm = 'n11' ) => $call( 'GET', 'links' )[1]['markets'][ $firm ];
$join  = static fn( array $more = [] ) => $call( 'POST', 'links/market/n11', $more + [ 'key' => Codela_Fake_N11::KEY, 'secret' => Codela_Fake_N11::SECRET ] );

wp_set_current_user( $owner->ID );
$bag = $goods( 'CANTA', 10 );
$cup = $goods( 'KUPA', 5 );
$n->put( "$tag-CANTA", 8, 'Çanta' );
$n->put( 'N11-KUPA', 5, 'Kupa', [ 'barcode' => "$tag-KUPA" ] );
$n->put( 'BASKA', 3, 'Burada olmayan' );
$n->put( "$tag-DEPO", 99, 'Depodaki', [ 'sender' => 'N11' ] );
$t->put( "$tag-CANTA", 10, 'Çanta' );

/* ------------------------------------------------------------ The keys, the goods, one order */

foreach ( [ [ 'key' => 'yanlis-anahtar' ], [ 'secret' => 'kisa' ] ] as $wrong ) { $expect( 'panel_market_key' === $join( $wrong )[1]['code'], 'Yanlış anahtar kabul edildi.' ); }
$old  = $n->sell( [ [ "$tag-CANTA", 1, 100 ] ], [ 'at' => time() - 2 * DAY_IN_SECONDS, 'shipmentPackageStatus' => 'Shipped' ] );
$wait = $n->sell( [ [ "$tag-CANTA", 2, 100, 30, 50 ], [ 'N11-KUPA', 1, 40 ] ], [ 'at' => time() - HOUR_IN_SECONDS ] );
$expect( 200 === $join()[0] && '4455' === $link()['seller'] && $link()['on'] && ! $link( 'trendyol' )['on'], 'Bağlanmadı.', $link() );
$expect( ! str_contains( wp_json_encode( [ get_option( 'codela_market_n11' ), $link(), StoreApp::boot_data() ] ), Codela_Fake_N11::KEY ), 'Anahtar açıkta duruyor.' );
$now = $call( 'POST', 'links/market/n11/work' )[1]['markets']['n11'];
$expect( null === $now['job'] && [ 2, 1, 2 ] === [ $now['found']['matched'], $now['found']['loose'], $now['found']['differ'] ] && 'BASKA' === $now['found']['list'][0]['code'], 'Ürünler yanlış eşleşti.', $now );
$order = $of( $wait );
$seen  = $call( 'GET', 'orders/' . $order->get_id() )[1];
$expect( $order && ! $of( $old ) && 210.0 === (float) $order->get_total() && 170.0 === (float) $seen['items'][0]['total'] && 'Deneme CANTA' === $seen['items'][0]['name'] && 10 === $left( $bag ), 'Sipariş ya da tutarı yanlış; N11’in indirimi satıcıdan düşmez.', $seen );
$expect( 'N11' === $seen['via'] && '' === $seen['next'] && $seen['market']['pick'] && 'Aras Kargo' === $seen['market']['carrier'] && str_starts_with( $seen['market']['code'], 'N51' ) && 'Ece Su Deneme' === $seen['to'] && 'İstanbul' === $seen['city'] && '' === $seen['email'] && 'https://kargo.example.com/' . $wait === $seen['market']['link'], 'Sipariş sayfası yanlış.', $seen );
$expect( 'Deneme' === $order->get_billing_last_name() && 'TR34' === $order->get_billing_state() && abs( $order->get_date_created()->getTimestamp() - ( time() - HOUR_IN_SECONDS ) ) < 60, 'Alıcı ya da tarih yanlış.', $order->get_address( 'billing' ) );
$calls = array_column( $n->log, 4 );
$expect( min( array_map( static fn( $a, $b ) => $b - $a, array_slice( $calls, 0, -1 ), array_slice( $calls, 1 ) ) ) > 0.9, 'N11’e arka arkaya soruldu.' );

$pick = $call( 'POST', 'orders/' . $order->get_id() . '/market/pick' );
$expect( 200 === $pick[0] && 'picking' === $pick[1]['market']['state'] && 'Picking' === $n->parcels[ $wait ]['shipmentPackageStatus'], 'Hazırlanıyor denmedi.', $pick );
$lost = $n->sell( [ [ "$tag-CANTA", 1, 100 ] ] );
$gone = $n->sell( [ [ "$tag-CANTA", 1, 100 ] ] );
$round();
$n->lose = '/rest/order/v1/update';
$expect( 'picking' === $call( 'POST', 'orders/' . $of( $lost )->get_id() . '/market/pick' )[1]['market']['state'], 'Cevabı kaybolan adım anlaşılmadı.' );
$n->turn( $gone, 'Cancelled' );
$expect( 'cancelled' === $call( 'POST', 'orders/' . $of( $gone )->get_id() . '/market/pick' )[1]['state'], 'Bu arada iptal edilen paket görülmedi.' );

/* ------------------------------------------------------------ One stock in three places */

$expect( 200 === $call( 'POST', 'links/market/trendyol', [ 'seller' => Codela_Fake_Trendyol::SELLER, 'key' => Codela_Fake_Trendyol::KEY, 'secret' => Codela_Fake_Trendyol::SECRET ] )[0] && $link()['on'] && $link( 'trendyol' )['on'], 'İki pazaryeri birlikte bağlanmadı.' );
foreach ( [ 'n11', 'trendyol' ] as $firm ) { $call( 'POST', "links/market/$firm/stock", [ 'right' => 'shop' ] ); }
$round( 'n11', 'trendyol' );
$expect( [ 10, 5, 3, 99 ] === array_column( $n->goods, 'quantity' ) && 10 === $t->goods[ "$tag-CANTA" ]['stock'], 'Mağazadaki adetler gitmedi.', $n->goods );
$here = $n->sell( [ [ "$tag-CANTA", 3, 100 ] ] );
$round( 'n11', 'trendyol' );
$expect( 7 === $left( $bag ) && 7 === $t->goods[ "$tag-CANTA" ]['stock'] && 7 === $n->goods[ "$tag-CANTA" ]['quantity'], 'N11’deki satış öbür yerlerden düşmedi.', [ $left( $bag ), $t->goods ] );
$there = $t->sell( [ [ "$tag-CANTA", 2, 100 ] ] );
$round( 'trendyol', 'n11' );
$expect( 5 === $left( $bag ) && 5 === $n->goods[ "$tag-CANTA" ]['quantity'], 'Trendyol’daki satış N11’den düşmedi.' );
$n->turn( $here, 'Cancelled' );
$round( 'n11', 'trendyol' );
$expect( 8 === $left( $bag ) && 8 === $t->goods[ "$tag-CANTA" ]['stock'], 'N11’deki iptal öbür yerlere dönmedi.' );
$n->goods[ "$tag-CANTA" ]['quantity'] = 30;
$call( 'POST', 'links/market/n11/stock', [ 'right' => 'market' ] );
$round( 'n11', 'trendyol' );
$expect( 30 === $left( $bag ) && 30 === $t->goods[ "$tag-CANTA" ]['stock'], 'N11’deki adet mağazaya yazılınca Trendyol’a gitmedi.', $t->goods );
$n->locked = [ "$tag-CANTA" ];
wc_update_product_stock( $bag, 20 );
$round();
$age( 'n11', [ 'batches' => array_map( static fn( $b ) => [ $b[0], time() - 60 ], get_option( 'codela_market_n11' )['batches'] ) ] );
$round();
$expect( [ 'Deneme CANTA', 'Ürün satışa kapalı.' ] === [ $link()['bad'][0]['name'], $link()['bad'][0]['why'] ], 'Alınmayan stok söylenmedi.', $link()['bad'] );
$n->locked = [];

/* ------------------------------------------------------------ The way of a parcel, and N11's clock */

$n->ahead = 3;
$way      = $n->sell( [ [ "$tag-CANTA", 1, 100 ] ] );
$round();
$expect( $of( $way ) && abs( $of( $way )->get_date_created()->getTimestamp() - time() ) < 90 && 19 === $left( $bag ), 'Üç saat ileri yazılan sipariş gelmedi ya da ileri tarihli.', $of( $way )?->get_date_created() );
foreach ( [ 'Picking' => 'processing', 'Shipped' => 'shipped', 'Delivered' => 'completed' ] as $status => $ours ) {
	$n->turn( $way, $status );
	$round();
	$expect( $ours === $of( $way )->get_status() && 19 === $left( $bag ), "Paket $status olunca sipariş ilerlemedi." );
}
$whole = $n->sell( [ [ "$tag-CANTA", 2, 100 ] ] );
$round();
$n->turn( $whole, 'Unpacked' );
$n->goods[ "$tag-CANTA" ]['quantity'] += 2;
$parts = [ $n->sell( [ [ "$tag-CANTA", 1, 100 ] ] ), $n->sell( [ [ "$tag-CANTA", 1, 100 ] ] ) ];
$round();
$expect( 'cancelled' === $of( $whole )->get_status() && $of( $parts[0] ) && $of( $parts[1] ) && 17 === $left( $bag ), 'Bölünen paket yanlış.', $left( $bag ) );
$depot = $n->sell( [ [ "$tag-DEPO", 1, 10 ] ], [ 'sender' => 'N11' ] );
$n->size = 1;
$many    = [ $n->sell( [ [ 'N11-KUPA', 1, 40 ] ] ), $n->sell( [ [ 'N11-KUPA', 1, 40 ] ] ) ];
$age( 'n11', [ 'since' => ( time() + 3 * HOUR_IN_SECONDS + 600 ) * 1000 ] );
$round();
$expect( ! $of( $depot ) && $of( $many[0] ) && $of( $many[1] ), 'N11 deposunun siparişi geldi ya da uzun liste yarım kaldı.' );
$n->size = 0;

/* ------------------------------------------------------------ The invoice is a link here */

$expect( 200 === $call( 'POST', 'links/kolaybi', [ 'key' => $g->key, 'channel' => 'deneme-kanali' ] )[0], 'Fatura firması bağlanmadı.' );
Codela\Core\ModuleRegistry::instance()->flush();
$firm = $n->sell( [ [ 'N11-KUPA', 1, 120 ] ], [ 'taxId' => '1234567890', 'taxOffice' => 'Kadıköy', 'billingAddress' => [ 'fullName' => 'Örnek Ticaret A.Ş.', 'address' => 'Bağ Sok. 1', 'city' => 'İSTANBUL', 'district' => 'Kadıköy', 'taxId' => '1234567890', 'taxHouse' => 'Kadıköy', 'invoiceType' => 2, 'countryCode' => 'TR' ] ] );
$round();
$sale = $of( $firm );
$bill = 'orders/' . $sale->get_id() . '/bill';
$look = $call( 'GET', $bill . '/make' )[1];
$expect( '' === $look['why'] && 'Örnek Ticaret A.Ş.' === $look['to']['name'] && $look['to']['company'] && 20.0 === (float) $look['lines'][0]['rate'], 'Firma yanlış.', $look );
$done = $call( 'POST', $bill . '/make', [ 'mark' => $look['mark'], 'vat' => [] ] );
$sent = end( $g->made['drafts'] )['internet_sale'];
$expect( 'done' === $done[1]['biller']['state'] && [ 'https://www.n11.com/', 'N11' ] === [ $sent['url'], $sent['payment_platform'] ] && '1234567890' === end( $g->made['contacts'] )['identity_no'], 'Fatura N11 satışı gibi kesilmedi.', $done );
wp_set_current_user( 0 );
do_action( 'codela_market_bill', $sale->get_id() );
[ $url ] = $n->bills[ $n->parcels[ $firm ]['orderNumber'] ] ?? [ '' ];
$path    = (string) strstr( $url, 'market/bill/' );
$expect( str_starts_with( $url, 'https://' ) && str_ends_with( $url, '/fatura.pdf' ) && '' !== $path, 'Fatura linki N11’e gitmedi.', $url );
$open = static function ( string $path ) use ( $ask ): array {
	remove_all_filters( 'rest_pre_serve_request' );
	$response = $ask( 'GET', $path );
	ob_start();
	200 === $response->get_status() && apply_filters( 'rest_pre_serve_request', false, $response, new WP_REST_Request(), rest_get_server() );
	return [ $response->get_status(), ob_get_clean(), $response->get_headers() ];
};
$file = $open( $path );
$expect( 200 === $file[0] && Codela_Fake_Invoice_Firms::file() === $file[1] && 'application/pdf' === $file[2]['Content-Type'] && str_contains( $file[2]['X-Robots-Tag'], 'noindex' ), 'Link faturayı açmıyor.', [ $file[0], $file[2] ] );
foreach ( [ preg_replace( '/-[a-f0-9]/', '-' . ( '0' === $path[ strpos( $path, '-' ) + 1 ] ? '1' : '0' ), $path, 1 ), str_replace( $sale->get_id() . '-', $of( $wait )->get_id() . '-', $path ), 'market/bill/' . $of( $wait )->get_id() . '-' . str_repeat( '0', 48 ) . '/fatura.pdf' ] as $guess ) { $expect( 404 === $open( $guess )[0], 'Tahmin edilen link fatura açtı.', $guess ); }
wp_set_current_user( $owner->ID );
$expect( 'sent' === $call( 'GET', $bill )[1]['market']['state'], 'Fatura gitti denmedi.' );
$sale = $of( $parts[0] );
$n->parcels[ $parts[0] ]['orderNumber'] = 'YOK';
$bill = 'orders/' . $sale->get_id() . '/bill';
$look = $call( 'GET', $bill . '/make' )[1];
$call( 'POST', $bill . '/make', [ 'mark' => $look['mark'], 'vat' => [] ] );
$page = $call( 'POST', 'orders/' . $sale->get_id() . '/market/bill' )[1];
$expect( [ 'bad', 'Sipariş bulunamadı.' ] === [ $page['market']['state'], $page['market']['note'] ], 'N11’in sözü iletilmedi.', $page['market'] );
$expect( ! array_filter( $mail, static fn( $m ) => str_contains( wp_json_encode( $m['to'] ), 'n11mail' ) ), 'N11 müşterisine mağazadan mektup gitti.' );

$call( 'POST', 'links/market/n11/remove' );
$asks = count( $n->log );
wc_update_product_stock( $bag, 2 );
do_action( 'codela_market_sync', 'n11' );
$round( 'trendyol' );
$expect( $asks === count( $n->log ) && ! $link()['on'] && $link( 'trendyol' )['on'] && 2 === $t->goods[ "$tag-CANTA" ]['stock'], 'N11 kesilince Trendyol da etkilendi ya da N11 sürüyor.' );

foreach ( [ [ 'n11', $n ], [ 'trendyol', $t ] ] as [ $firm, $fake ] ) { foreach ( array_keys( $fake->parcels ) as $parcel ) { $order = $of( (string) $parcel, $firm ); if ( $order ) { foreach ( [ 'codela_market_bill', 'codela_biller_go' ] as $event ) { wp_clear_scheduled_hook( $event, [ $order->get_id() ] ); } $order->delete( true ); } } foreach ( [ 'codela_market_sync', 'codela_market_now' ] as $event ) { wp_clear_scheduled_hook( $event, [ $firm ] ); } }
foreach ( [ $bag, $cup ] as $product ) { wc_get_product( $product->get_id() )->delete( true ); }
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
null === $kept['codela_biller'] && wp_clear_scheduled_hook( 'codela_biller_day' );
Codela\Core\ModuleRegistry::instance()->flush();
WP_CLI::success( "N11 kabulü tamam: $checked kontrol." );
