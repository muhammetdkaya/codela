<?php
/**
 * P1-42 acceptance on a real WordPress: cargo labels through the shop's own Geliver account.
 *   wp eval-file tools/test-store-app-geliver-wordpress.php <owner-login>
 *
 * Geliver is imitated here with the fields of its own documents (docs.geliver.io); nothing leaves the site.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppApi;
use Codela\Modules\CargoLabel\Geliver;
use Codela\Modules\Profit\Ledger;
use Codela\Includes\StoreAppTeam;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Geliver kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules', 'codela_geliver', 'codela_profit_settings' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
delete_option( 'codela_geliver' );
$GLOBALS['wp_rest_server'] = null;
$call = static function ( string $method, string $path, array $set = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $set as $name => $value ) { $request->set_param( $name, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$mute = static fn() => true;
add_filter( 'pre_wp_mail', $mute, PHP_INT_MAX );

/* ------------------------------------------------------------ Geliver, imitated */

$key  = 'glv-deneme-' . wp_generate_password( 24, false );
$g    = (object) [ 'log' => [], 'ships' => [], 'sender' => '30000000-0000-0000-0000-000000000001', 'balance' => 500.0, 'lose' => false, 'down' => false, 'charged' => 0, 'half' => false ];
$fake = static function ( $done, $args, $url ) use ( $g, $key ) {
	$base = 'https://api.geliver.io/api/v1';
	if ( ! str_starts_with( $url, $base ) ) { return $done; }
	$path  = substr( $url, strlen( $base ) );
	$body  = json_decode( (string) $args['body'], true );
	$g->log[] = [ $args['method'], $path, $body ];
	$say   = static fn( $data, int $code = 200 ) => [ 'headers' => [], 'body' => wp_json_encode( $data ), 'response' => [ 'code' => $code, 'message' => '' ], 'cookies' => [], 'filename' => null ];
	$no    = static fn( string $code, int $status = 400 ) => $say( [ 'result' => false, 'code' => $code, 'message' => 'x' ], $status );
	if ( $g->down ) { return new WP_Error( 'http_request_failed', 'timeout' ); }
	if ( 'Bearer ' . $key !== $args['headers']['Authorization'] ) { return $no( 'E1055', 401 ); }
	if ( '/organizations/me' === $path ) { return $say( [ 'result' => true, 'data' => [ 'organizationID' => '20000000-0000-0000-0000-000000000001', 'defaultSenderAddressID' => $g->sender ] ] ); }
	if ( str_ends_with( $path, '/balance' ) ) { return $say( [ 'result' => true, 'data' => (string) $g->balance, 'debt' => '0' ] ); }
	if ( '/webhook' === $path ) { return $say( [ 'result' => true, 'data' => [ 'id' => '10a26f76-e668-494b-bafa-372e5bf65128', 'secret' => 'imza-anahtari' ] ] ); }
	if ( str_starts_with( $path, '/webhook/' ) ) { return $say( [ 'result' => true ] ); }
	if ( '/shipments' === $path ) {
		$id    = wp_generate_uuid4();
		$offer = static fn( string $firm, string $service, float $price ) => [ 'id' => wp_generate_uuid4(), 'totalAmount' => (string) $price, 'providerCode' => $firm, 'providerServiceCode' => $firm . '_' . $service, 'averageEstimatedTime' => 2 * 86400000000000, 'isProviderAccountOffer' => false ];
		$g->ships[ $id ] = [ 'id' => $id, 'test' => $body['test'], 'offers' => [ 'percentageCompleted' => $g->half ? 50 : 100, 'list' => [ $offer( 'SURAT', 'STANDART', 61.9 ), $offer( 'PTT', 'STANDART', 58.35 ), $offer( 'PTT', 'KAPIDA_ODEME', 92.4 ), $offer( 'PAKETTAXI', 'STANDART', 140 ) ] ], 'trackingStatus' => [ 'trackingStatusCode' => 'PRE_TRANSIT', 'trackingSubStatusCode' => 'information_received' ] ];
		return $say( [ 'result' => true, 'data' => $g->ships[ $id ] ] );
	}
	if ( '/transactions' === $path ) {
		foreach ( $g->ships as $id => $ship ) {
			foreach ( $ship['offers']['list'] as $one ) {
				if ( $one['id'] !== $body['offerID'] ) { continue; }
				if ( ! empty( $ship['acceptedOfferID'] ) ) { return $no( 'E1065' ); }
				if ( $g->balance < (float) $one['totalAmount'] ) { return $no( 'E1066' ); }
				$g->balance -= (float) $one['totalAmount'];
				++$g->charged;
				$g->ships[ $id ] = [ 'acceptedOfferID' => $one['id'], 'providerCode' => $one['providerCode'], 'totalAmount' => $one['totalAmount'], 'barcode' => '64124002705', 'labelURL' => "https://labels3.geliver.io/labels/$id.pdf", 'trackingNumber' => '' ] + $ship;
				return $g->lose ? new WP_Error( 'http_request_failed', 'timeout' ) : $say( [ 'result' => true, 'data' => [ 'id' => wp_generate_uuid4(), 'shipment' => $g->ships[ $id ] ] ] );
			}
		}
		return $no( 'E1064', 404 );
	}
	$id = basename( $path );
	if ( ! isset( $g->ships[ $id ] ) ) { return $no( 'E1051', 404 ); }
	$ship = $g->ships[ $id ];
	if ( 'DELETE' === $args['method'] ) { unset( $g->ships[ $id ] ); return $say( [ 'result' => true, 'data' => [] ] ); }
	return $say( [ 'result' => true, 'data' => $ship ] );
};
add_filter( 'pre_http_request', $fake, PHP_INT_MAX, 3 );
$asked = static fn( string $method, string $path ): int => count( array_filter( $g->log, static fn( $l ) => $l[0] === $method && preg_match( '#^' . $path . '$#', $l[1] ) ) );

$product = new WC_Product_Simple();
$product->set_props( [ 'name' => 'Geliver & deneme', 'regular_price' => '100', 'weight' => '1.2' ] );
$product->save();
$orders = [];
$sell   = static function ( array $more = [], string $pay = 'bacs' ) use ( $product, &$orders ): WC_Order {
	$order   = wc_create_order( [ 'status' => 'pending' ] );
	$address = $more + [ 'first_name' => 'Ece', 'last_name' => 'Deneme', 'address_1' => 'Bağ Sok. 1', 'city' => 'Kadıköy', 'state' => 'TR34', 'country' => 'TR', 'email' => 'ece@example.com', 'phone' => '0532 000 00 00' ];
	$order->set_currency( 'TRY' );
	$order->add_product( $product, 2 );
	$order->set_address( $address, 'billing' );
	$order->set_address( $address, 'shipping' );
	$order->set_payment_method( $pay );
	$order->calculate_totals();
	$order->save();
	$order->update_status( 'processing' );
	return $orders[] = wc_get_order( $order->get_id() );
};
$to    = static fn( WC_Order $order, string $more = '' ): string => 'orders/' . $order->get_id() . '/label' . $more;
$state = static fn( WC_Order $order ): string => wc_get_order( $order->get_id() )->get_status();

/* ------------------------------------------------------------ The key */

wp_set_current_user( $owner->ID );
$order = $sell();
$expect( ! Geliver::on() && false === StoreApp::boot_data()['geliver'] && ! $call( 'GET', 'links' )[1]['geliver']['on'] && ! $g->log, 'Bağlanmadan Geliver’e gidildi.' );
$expect( [ 409, 'panel_link_key' ] === [ ( $no = $call( 'POST', $to( $order ), [ 'desi' => 1 ] ) )[0], $no[1]['code'] ] && ! $call( 'GET', $to( $order ) )[1]['on'], 'Bağlı değilken fiyat istendi.', $no );
foreach ( [ 'kisa', "bos luk\nlu anahtar", 'yanlis-anahtar-12345' ] as $bad ) { $expect( in_array( $call( 'POST', 'links/geliver', [ 'key' => $bad ] )[1]['code'], [ 'panel_link_key' ], true ) && ! Geliver::on(), 'Yanlış anahtar kabul edildi.', $bad ); }
$g->down = true;
$expect( 'panel_link_down' === $call( 'POST', 'links/geliver', [ 'key' => $key ] )[1]['code'] && ! Geliver::on(), 'Geliver kapalıyken bağlandı.' );
$g->down = false;
$https   = static fn( $url ) => str_replace( 'http://', 'https://', $url );
add_filter( 'rest_url', $https );
$link    = $call( 'POST', 'links/geliver', [ 'key' => " $key\n" ] );
$GLOBALS['wp_rest_server'] = null; // The next request: the module is on from its start.
remove_filter( 'rest_url', $https );
$hook    = end( $g->log ) && $asked( 'POST', '/webhook' ) ? array_values( array_filter( $g->log, static fn( $l ) => '/webhook' === $l[1] ) )[0][2] : [];
$expect( 'TRACK_UPDATED' === ( $hook['type'] ?? '' ) && str_ends_with( strtok( $hook['url'], '&' ), '/geliver' ), 'Geliver’e haber adresi verilmedi.', $hook );
$expect( 200 === $link[0] && $link[1]['geliver']['on'] && 500.0 === $link[1]['geliver']['balance'] && $link[1]['geliver']['sender'], 'Bağlanmadı.', $link );
$raw = wp_json_encode( [ get_option( 'codela_geliver' ), $link, $call( 'GET', 'links' ), StoreApp::boot_data() ] );
$expect( ! str_contains( $raw, $key ) && ! str_contains( $raw, 'imza-anahtari' ), 'Anahtar açıkta duruyor ya da panele dönüyor.' );
// The module takes its place when the site starts, not in the middle of a test.
if ( ! class_exists( 'Codela\Modules\CargoTracking\Module' ) ) { require_once CODELA_PLUGIN_DIR . 'modules/shipping/cargo-tracking/class-module.php'; }
$expect( codela_is_module_active( 'cargo-tracking' ) || in_array( 'cargo-tracking', (array) get_option( 'codela_active_modules' ), true ), 'Kargo takibi açılmadı.' );
$expect( (bool) wp_next_scheduled( 'codela_geliver_sweep' ) && StoreApp::boot_data()['geliver'], 'Saatlik kontrol kurulmadı.' );
$expect( 403 === $call( 'POST', 'links/geliver/test', [ 'on' => true ] )[0], 'Mağaza sahibi deneme barkodu açtı.' );

/* ------------------------------------------------------------ Prices */

$page = $call( 'GET', $to( $order ) )[1];
$expect( $page['open'] && '' === $page['why'] && 3 === $page['desi'] && null === $page['offers'] && 0.0 === (float) $page['due'], 'Barkod sayfası yanlış açıldı.', $page );
$g->half = true;
$offer   = $call( 'POST', $to( $order ), [ 'desi' => 3 ] );
$g->half = false;
$sent    = array_values( array_filter( $g->log, static fn( $l ) => [ 'POST', '/shipments' ] === [ $l[0], $l[1] ] ) )[0][2];
$expect( 200 === $offer[0] && [ 'PTT', 'SURAT', 'PTT', 'PAKETTAXI' ] === array_column( $offer[1]['offers'], 'code' ) && 58.35 === $offer[1]['offers'][0]['price'] && 2 === $offer[1]['offers'][0]['days'] && ! $offer[1]['done'], 'Fiyatlar yanlış.', $offer );
$expect( '+905320000000' === $sent['recipientAddress']['phone'] && '34' === $sent['recipientAddress']['cityCode'] && 'Kadıköy' === $sent['recipientAddress']['districtName'] && '3' === $sent['weight'] && abs( (float) $sent['length'] ** 3 / 3000 - 3 ) < 0.1 && false === $sent['productPaymentOnDelivery'] && false === $sent['test'] && $g->sender === $sent['senderAddressID'] && [ [ 'title' => 'Geliver & deneme', 'quantity' => 2 ] ] === $sent['items'], 'Geliver’e yanlış bilgi gitti.', $sent );
$first = array_key_last( $g->ships );
$offer = $call( 'POST', $to( $order ), [ 'desi' => 2 ] )[1];
$expect( ! isset( $g->ships[ $first ] ) && 1 === count( $g->ships ), 'Eski fiyat listesi Geliver’de kaldı.' );
$expect( $offer['offers'][0]['id'] === $call( 'GET', $to( $order ) )[1]['offers'][0]['id'] && 0 === $g->charged, 'Fiyatlar yeniden açılınca değişti ya da para gitti.' );
$expect( null === $call( 'GET', 'orders/' . $order->get_id() )[1]['parcel'], 'Barkod alınmadan siparişte göründü.' );

/* ------------------------------------------------------------ Buying once, for the price that was seen */

$pick = $offer['offers'][1];
$buy  = static fn( WC_Order $which, array $what ) => $call( 'POST', $to( $which, '/buy' ), [ 'offer' => $what['id'], 'price' => $what['price'] ] );
$expect( 'panel_changed' === $buy( $order, [ 'price' => $pick['price'] - 1 ] + $pick )[1]['code'] && 'panel_changed' === $buy( $order, [ 'id' => wp_generate_uuid4() ] + $pick )[1]['code'] && 0 === $g->charged, 'Görülmeyen fiyatla alındı.' );
$g->balance = 10.0;
$expect( 'panel_label_balance' === $buy( $order, $pick )[1]['code'] && ! Geliver::of( wc_get_order( $order->get_id() ) ), 'Bakiye yetmezken barkod çıktı.' );
$g->balance = 500.0;
// The money has moved, the answer is lost: asking again finds the label and pays nothing more.
$g->lose = true;
$lost    = $buy( $order, $pick );
$g->lose = false;
$expect( 200 === $lost[0] && 1 === $g->charged && 'SURAT' === $lost[1]['parcel']['code'], 'Cevabı kaybolan alım bulunmadı.', $lost );
$expect( 'panel_changed' === $buy( $order, $pick )[1]['code'] && 'panel_changed' === $call( 'POST', $to( $order ), [ 'desi' => 1 ] )[1]['code'] && 1 === $g->charged, 'Aynı siparişe ikinci barkod alındı.' );
$seen = $call( 'GET', 'orders/' . $order->get_id() )[1];
$expect( 'Sürat Kargo' === $seen['parcel']['firm'] && 'surat' === $seen['parcel']['carrier'] && 61.9 === $seen['parcel']['price'] && '64124002705' === $seen['parcel']['barcode'] && str_starts_with( $seen['parcel']['url'], 'https://labels3.geliver.io/' ) && 'ship' === $seen['next'] && 'processing' === $state( $order ), 'Barkod siparişte yanlış.', $seen['parcel'] );
$expect( ! $seen['canEdit'] && 1 === count( array_filter( $seen['history'], static fn( $h ) => str_contains( $h['text'], '64124002705' ) ) ), 'Barkodlu siparişin adresi değişebiliyor ya da geçmişte yok.' );

// A real label is charged once, even when there is no WooCommerce shipping line and the reply was lost.
update_option( 'codela_profit_settings', [ 'cargo' => $pick['price'] + 1 ] );
$book = static fn( WC_Order $which ): array => Ledger::book( [ $which->get_id() => (float) $which->get_total() ], [], 1 );
$expect( $pick['price'] === $book( $order )['cargo'] && $pick['price'] === $book( $order )['cargo'], 'Kabul edilen kargo bedeli raporda yok veya iki kez sayıldı.' );

/* ------------------------------------------------------------ Many at once */

$wrong = $sell( [ 'phone' => '0212 000' ] );
$ripe  = $sell();
$door  = $sell( [], 'cod' );
$line  = static fn( array $page, WC_Order $of, string $list = 'rows' ): ?array => array_values( array_filter( $page[ $list ], static fn( $r ) => $r['id'] === $of->get_id() ) )[0] ?? null;
$all   = $call( 'GET', 'labels' )[1];
$expect( $all['on'] && $g->balance === $all['balance'] && '' === $all['broken'] && ! $line( $all, $order ), 'Barkodu olan sipariş yeniden barkod bekliyor.', $all );
$expect( 'label_phone' === $line( $all, $wrong )['why'] && '' === $line( $all, $ripe )['why'] && 3 === $line( $all, $ripe )['desi'] && ! $line( $all, $ripe )['asked'] && 'Kadıköy' === $line( $all, $ripe )['city'], 'Barkod bekleyenler yanlış.', $all );
$expect( 0.0 === (float) $line( $all, $ripe )['due'] && abs( (float) $line( $all, $door )['due'] - (float) $door->get_total() ) < 0.01, 'Kapıda alınacak yanlış.', $all );
$expect( array_search( $wrong->get_id(), array_column( $all['rows'], 'id' ), true ) < array_search( $door->get_id(), array_column( $all['rows'], 'id' ), true ), 'En eski sipariş önde değil.' );
$expect( 'Sürat Kargo' === $line( $all, $order, 'ready' )['firm'] && $line( $all, $order, 'ready' )['at'] > time() - 100, 'Çıkan barkod yazdırılacaklarda yok.', $all['ready'] );
$call( 'POST', $to( $ripe ), [ 'desi' => 4 ] );
$expect( $line( $call( 'GET', 'labels' )[1], $ripe )['asked'] && 4 === $line( $call( 'GET', 'labels' )[1], $ripe )['desi'] && 4 !== (int) get_option( 'codela_geliver' )['desi'], 'Sorulan fiyat hatırlanmadı ya da bir siparişin desisi hepsine geçti.' );
$g->log = [];
$few    = $call( 'GET', 'labels', [ 'ready' => true ] )[1];
$expect( ! $few['rows'] && $line( $few, $order, 'ready' ) && ! $g->log, 'Yazdırma sayfası gereksiz yere Geliver’e gitti.', $g->log );

// The label's own file, only from Geliver and only when it is a PDF.
$print = null;
$paper = static function ( $done, $args, $url ) use ( &$print ) { return 'labels3.geliver.io' === wp_parse_url( $url, PHP_URL_HOST ) ? $print : $done; };
add_filter( 'pre_http_request', $paper, PHP_INT_MAX, 3 );
$sheet = static fn( string $body, int $code = 200 ) => [ 'headers' => [], 'body' => $body, 'response' => [ 'code' => $code, 'message' => '' ], 'cookies' => [], 'filename' => null ];
$pull  = static function () use ( $to, $order ) {
	$request = new WP_REST_Request( 'GET', '/codela/v1/panel/' . $to( $order, '/file' ) );
	$answer  = rest_do_request( $request );
	ob_start();
	$served = apply_filters( 'rest_pre_serve_request', false, $answer, $request, rest_get_server() );
	remove_all_filters( 'rest_pre_serve_request' );
	return [ $answer->get_status(), $answer->get_headers()['Content-Type'] ?? '', $served ? ob_get_clean() : (string) ob_get_clean() . '-', $answer->get_data()['code'] ?? '' ];
};
$print = $sheet( "%PDF-1.4 deneme" );
$expect( [ 200, 'application/pdf', '%PDF-1.4 deneme', '' ] === $pull(), 'Barkod dosyası gelmedi.', $pull() );
foreach ( [ $sheet( '<html>giriş</html>' ), $sheet( '%PDF-1.4', 500 ), new WP_Error( 'http_request_failed', 'timeout' ) ] as $print ) { $expect( [ 502, 'panel_label_file' ] === [ ( $no = $pull() )[0], $no[3] ], 'PDF olmayan cevap barkod sayıldı.', $no ); }
$expect( 'panel_missing' === $call( 'GET', $to( $ripe, '/file' ) )[1]['code'], 'Barkodu olmayan siparişin dosyası var.' );
remove_filter( 'pre_http_request', $paper, PHP_INT_MAX );
foreach ( [ $wrong, $ripe, $door ] as $extra ) { $extra->update_status( 'cancelled' ); }

// Both the purchase and the look after it are lost: the label is found later, never bought or thrown away twice.
$later = $sell();
$list  = $call( 'POST', $to( $later ), [ 'desi' => 1 ] )[1]['offers'];
$ship  = array_key_last( $g->ships );
$g->lose = true;
add_filter( 'pre_http_request', $drop = static function ( $done, $args, $url ) use ( $g ) { static $gone = false; if ( str_ends_with( $url, '/transactions' ) ) { $gone = true; return $done; } return $gone && str_contains( $url, '/shipments/' ) ? new WP_Error( 'http_request_failed', 'timeout' ) : $done; }, PHP_INT_MAX, 3 );
$unsure = $buy( $later, $list[0] );
remove_filter( 'pre_http_request', $drop, PHP_INT_MAX );
$g->lose = false;
$expect( 'panel_label_unsure' === $unsure[1]['code'] && 2 === $g->charged, 'Belirsiz alım yanlış anlatıldı.', $unsure );
$again = $call( 'POST', $to( $later ), [ 'desi' => 4 ] );
$expect( 200 === $again[0] && 'PTT' === $again[1]['label']['code'] && isset( $g->ships[ $ship ] ) && 2 === $g->charged, 'Ücreti ödenen barkod atıldı.', $again );

/* ------------------------------------------------------------ The parcel moves */

$number = static fn( WC_Order $which ): string => (string) wc_get_order( $which->get_id() )->get_meta( '_codela_geliver_id' );
$move   = static function ( WC_Order $which, string $code, string $sub, string $tracking = '' ) use ( $g, $number ) { $id = $number( $which ); $g->ships[ $id ]['trackingStatus'] = [ 'trackingStatusCode' => $code, 'trackingSubStatusCode' => $sub ]; if ( $tracking ) { $g->ships[ $id ]['trackingNumber'] = $tracking; } };
$notice = static function ( string $body, array $change = [] ) {
	$heads   = $change + [ 'time' => (string) time(), 'id' => wp_generate_uuid4(), 'secret' => 'imza-anahtari' ];
	$request = new WP_REST_Request( 'POST', '/codela/v1/geliver' );
	$request->set_body( $body );
	$request->set_header( 'X-Geliver-Timestamp', $heads['time'] );
	$request->set_header( 'X-Geliver-Delivery-Id', $heads['id'] );
	$request->set_header( 'X-Geliver-Signature', $heads['sign'] ?? 'v1=' . hash_hmac( 'sha256', $heads['time'] . '.' . $heads['id'] . '.' . $body, $heads['secret'] ) );
	return rest_do_request( $request )->get_status();
};
wp_set_current_user( 0 );
$news = wp_json_encode( [ 'event' => 'TRACK_UPDATED', 'data' => [ 'id' => $number( $order ), 'trackingStatus' => [ 'trackingStatusCode' => 'DELIVERED' ] ] ] );
$expect( 401 === $notice( $news, [ 'secret' => 'baska' ] ) && 401 === $notice( $news, [ 'sign' => '' ] ) && 401 === $notice( $news, [ 'time' => (string) ( time() - 900 ) ] ) && 'processing' === $state( $order ), 'İmzasız ya da eski bildirim kabul edildi.' );
// A signed notice is only a reason to ask: what it claims itself is not believed.
$expect( 200 === $notice( $news ) && 'processing' === $state( $order ), 'Bildirimin sözüne inanıldı.' );
$move( $order, 'TRANSIT', 'package_accepted', '1789123456789' );
$g->down = true;
$expect( 503 === $notice( $news ), 'Geliver’e ulaşılamadan bildirim tamam sayıldı.' );
$g->down = false;
$expect( 200 === $notice( $news ) && 'shipped' === $state( $order ), 'Kargo alınınca sipariş ilerlemedi.', $state( $order ) );
$now = wc_get_order( $order->get_id() );
$expect( 'surat' === $now->get_meta( Codela\Modules\CargoTracking\Module::META_CARRIER ) && '1789123456789' === $now->get_meta( Codela\Modules\CargoTracking\Module::META_TRACKING ), 'Takip numarası siparişe yazılmadı.' );
$move( $order, 'DELIVERED', 'delivered' );
$notice( $news );
$notice( $news );
$expect( 'completed' === $state( $order ), 'Teslim edilen sipariş tamamlanmadı.' );
$expect( 200 === $notice( wp_json_encode( [ 'data' => [ 'id' => wp_generate_uuid4() ] ] ) ) && 200 === $notice( '[]' ), 'Tanınmayan gönderi hata verdi.' );

// Without notices the hourly look does the same.
wp_set_current_user( 0 );
$move( $later, 'TRANSIT', 'out_for_delivery' );
$data = wc_get_order( $later->get_id() );
$old  = [ 'seen' => time() - 4000 ] + $data->get_meta( '_codela_geliver' );
$data->update_meta_data( '_codela_geliver', $old );
$data->save();
Geliver::sweep();
$expect( 'shipped' === $state( $later ), 'Saatlik kontrol siparişi ilerletmedi.', $state( $later ) );
$looks = $asked( 'GET', '/shipments/' . $number( $later ) );
Geliver::sweep();
$expect( $looks === $asked( 'GET', '/shipments/' . $number( $later ) ), 'Aynı saatte iki kez soruldu.' );
wp_set_current_user( $owner->ID );

/* ------------------------------------------------------------ Paid at the door, refusals, cancelling */

$door = $sell( [], 'cod' );
$cash = $call( 'POST', $to( $door ), [ 'desi' => 1 ] )[1];
$body = array_values( array_filter( $g->log, static fn( $l ) => [ 'POST', '/shipments' ] === [ $l[0], $l[1] ] ) );
$body = end( $body )[2];
$expect( [ 92.4 ] === array_column( $cash['offers'], 'price' ) && (float) $door->get_total() === (float) $cash['due'] && true === $body['productPaymentOnDelivery'] && (float) $body['order']['totalAmount'] === (float) $door->get_total(), 'Kapıda ödemeli siparişte parayı almayan firma ya da yanlış tutar var.', [ $cash, $body ] );
foreach ( [ 'label_phone' => [ 'phone' => '123' ], 'label_address' => [ 'city' => '' ], 'label_abroad' => [ 'country' => 'DE', 'state' => '' ] ] as $why => $wrong ) {
	$bad = $sell( $wrong );
	$no  = $call( 'POST', $to( $bad ), [ 'desi' => 1 ] );
	$expect( 'panel_' . $why === $no[1]['code'] && $why === $call( 'GET', $to( $bad ) )[1]['why'], "Eksik bilgiyle fiyat istendi: $why", $no );
}
$g->sender = null;
update_option( 'codela_geliver', [ 'sender' => '' ] + get_option( 'codela_geliver' ) );
$none = $sell();
$expect( 'panel_label_sender' === $call( 'POST', $to( $none ), [ 'desi' => 1 ] )[1]['code'], 'Gönderici adresi olmadan devam edildi.' );
$g->sender = '30000000-0000-0000-0000-000000000001';
$expect( 200 === $call( 'POST', $to( $none ), [ 'desi' => 1 ] )[0], 'Adres eklenince fiyat gelmedi.' );
$got = $call( 'GET', $to( $none ) )[1]['offers'][0];
// The address was changed after the prices came: they are no longer this parcel's.
$none = wc_get_order( $none->get_id() );
$none->set_shipping_city( 'Beşiktaş' );
$none->save();
$expect( 'panel_changed' === $buy( $none, $got )[1]['code'] && null === $call( 'GET', $to( $none ) )[1]['offers'], 'Eski adresin fiyatıyla alındı.' );
$got    = $call( 'POST', $to( $none ), [ 'desi' => 1 ] )[1]['offers'][0];
$paid   = $g->charged;
$bought = $buy( $none, $got );
$expect( 200 === $bought[0] && $paid + 1 === $g->charged, 'Barkod alınmadı.', $bought );
$expect( $got['price'] === $book( $none )['cargo'], 'Barkod ücreti kârlılığa gelmedi.' );
$gone = $number( $none );
$expect( 200 === ( $void = $call( 'POST', $to( $none, '/cancel' ) ) )[0] && null === $void[1]['parcel'] && ! isset( $g->ships[ $gone ] ) && $void[1]['canEdit'], 'Barkod iptal olmadı.', $void );
$expect( 'panel_changed' === $call( 'POST', $to( $none, '/cancel' ) )[1]['code'] && 'panel_changed' === $call( 'POST', $to( $order, '/cancel' ) )[1]['code'], 'Olmayan ya da yoldaki barkod iptal edildi.' );

$expect( 0.0 === $book( $none )['cargo'], 'İptal edilen barkod giderde kaldı.' );
$mock = $sell();
$offer = $call( 'POST', $to( $mock ), [ 'desi' => 1 ] )[1]['offers'][0];
$g->ships[ $number( $mock ) ]['test'] = true;
$expect( 200 === $buy( $mock, $offer )[0] && 0.0 === $book( $mock )['cargo'], 'Deneme barkodu gider oldu.' );

/* ------------------------------------------------------------ Coming back (P1-51) */

$desk = '\\Codela\\Modules\\Helpdesk\\Module';
if ( ! class_exists( $desk ) ) { require_once CODELA_PLUGIN_DIR . 'modules/helpdesk/class-module.php'; }
$expect( 200 === $call( 'POST', 'modules/helpdesk', [ 'on' => true ] )[0] || codela_is_module_active( 'helpdesk' ), 'Mesajlar açılmadı.' );
if ( ! codela_is_module_active( 'helpdesk' ) ) { update_option( 'codela_active_modules', array_merge( (array) get_option( 'codela_active_modules' ), [ 'helpdesk' ] ) ); Codela\Core\ModuleRegistry::instance()->flush(); }
( new $desk( null ) )->register_cpt();
$tickets = [];
$claim   = static function ( ?WC_Order $about, string $status = 'approved', string $type = 'return' ) use ( &$tickets ): int {
	$ticket = wp_insert_post( [ 'post_type' => 'codela_ticket', 'post_status' => 'publish', 'post_title' => 'İade talebi' ] );
	foreach ( [ '_ticket_order_id' => $about ? $about->get_id() : 0, '_ticket_status' => $status, '_ticket_type' => $type, '_ticket_last_update' => time() ] as $name => $value ) { update_post_meta( $ticket, $name, $value ); }
	return $tickets[] = $ticket;
};
$home = static fn( int $ticket, string $more = '' ): string => "messages/$ticket/cargo/label$more";
$sold = $sell();
$sold->update_status( 'completed' );
$asks = $claim( $sold, 'in-review' );
$expect( ! $call( 'GET', $home( $asks ) )[1]['open'] && 'panel_changed' === $call( 'POST', $home( $asks ), [ 'desi' => 1 ] )[1]['code'], 'Onaylanmayan iadeye kargo fiyatı soruldu.' );
foreach ( [ $claim( $sold, 'approved', 'support' ), $claim( null ), 999999999 ] as $odd ) { $expect( 404 === $call( 'GET', $home( $odd ) )[0] && 404 === $call( 'POST', $home( $odd ), [ 'desi' => 1 ] )[0], 'İade olmayan konuşmaya kargo açıldı.', $odd ); }
update_post_meta( $asks, '_ticket_status', 'approved' );
$g->log = [];
$way    = $call( 'POST', $home( $asks ), [ 'desi' => 2 ] )[1];
$sent   = array_values( array_filter( $g->log, static fn( $l ) => [ 'POST', '/shipments' ] === [ $l[0], $l[1] ] ) )[0][2];
$expect( true === $sent['isReturn'] && ! isset( $sent['order'], $sent['productPaymentOnDelivery'] ) && '+905320000000' === $sent['recipientAddress']['phone'] && $g->sender === $sent['senderAddressID'] && '2' === $sent['weight'], 'İade gönderisi Geliver’e yanlış gitti.', $sent );
$expect( $way['open'] && 0.0 === (float) $way['due'] && 58.35 === $way['offers'][0]['price'] && ! $way['given'], 'İade fiyatları yanlış.', $way );
// A request named in the body or beside the order's own address opens nothing.
$expect( 'panel_changed' === $call( 'POST', $to( $sold ), [ 'desi' => 1, 'ticket' => $asks ] )[1]['code'], 'Siparişin kapısından iade kargosu istendi.' );
$expect( 'panel_changed' === $call( 'POST', $home( $asks, '/buy' ), [ 'offer' => $way['offers'][0]['id'], 'price' => 1 ] )[1]['code'], 'İade görülmeyen fiyatla alındı.' );
$paid    = $g->charged;
$g->lose = true;
$code    = $call( 'POST', $home( $asks, '/buy' ), [ 'offer' => $way['offers'][0]['id'], 'price' => $way['offers'][0]['price'] ] );
$g->lose = false;
$talk    = $call( 'GET', 'messages/' . $asks )[1];
$expect( 200 === $code[0] && $paid + 1 === $g->charged && $code[1]['given'] && 'PTT Kargo' === $code[1]['label']['firm'], 'İade barkodu alınmadı.', $code );
$expect( 1 === count( $talk['messages'] ) && str_contains( $talk['messages'][0]['text'], '64124002705 (PTT Kargo)' ) && str_contains( $talk['messages'][0]['text'], 'https://labels3.geliver.io/' ) && 'approved' === $talk['status'] && '64124002705' === $talk['cargo']['code'], 'Kod müşteriye gitmedi.', $talk );
$expect( null === $call( 'GET', 'orders/' . $sold->get_id() )[1]['parcel'] && 'completed' === $state( $sold ), 'İade barkodu siparişin kendi barkodu sayıldı.' );
$expect( 'panel_changed' === $call( 'POST', $home( $asks, '/buy' ), [ 'offer' => $way['offers'][0]['id'], 'price' => $way['offers'][0]['price'] ] )[1]['code'] && 'panel_changed' === $call( 'POST', $home( $asks ), [ 'desi' => 1 ] )[1]['code'] && $paid + 1 === $g->charged, 'Aynı iadeye ikinci kod alındı.' );
$expect( ( (array) get_option( 'codela_panel_return_cargo', [] ) + [ 'code' => '' ] )['code'] !== '64124002705', 'Tek seferlik kod sonraki iadeye önerildi.' );

// The parcel moves: a signed notice for it finds the request, and the order hears what matters.
$ship   = (string) get_post_meta( $asks, '_codela_geliver_id', true );
$notice = static function ( string $id ): int {
	$body    = wp_json_encode( [ 'event' => 'TRACK_UPDATED', 'data' => [ 'id' => $id ] ] );
	$request = new WP_REST_Request( 'POST', '/codela/v1/geliver' );
	$request->set_body( $body );
	$time = (string) time();
	$request->set_header( 'x-geliver-timestamp', $time );
	$request->set_header( 'x-geliver-delivery-id', 'teslim-51' );
	$request->set_header( 'x-geliver-signature', 'v1=' . hash_hmac( 'sha256', "$time.teslim-51.$body", 'imza-anahtari' ) );
	return rest_do_request( $request )->get_status();
};
$g->ships[ $ship ]['trackingStatus'] = [ 'trackingStatusCode' => 'TRANSIT', 'trackingSubStatusCode' => 'package_accepted' ];
$expect( 200 === $notice( $ship ) && 'TRANSIT' === $call( 'GET', $home( $asks ) )[1]['label']['state'] && 'completed' === $state( $sold ), 'Yola çıkan iade görülmedi ya da siparişi değiştirdi.' );
$expect( 'panel_changed' === $call( 'POST', $home( $asks, '/cancel' ) )[1]['code'], 'Yoldaki iade iptal edildi.' );
$g->ships[ $ship ]['trackingStatus']['trackingStatusCode'] = 'DELIVERED';
update_post_meta( $asks, '_codela_geliver', [ 'seen' => time() - 7200 ] + get_post_meta( $asks, '_codela_geliver', true ) );
Geliver::sweep();
$heard = array_filter( $call( 'GET', 'orders/' . $sold->get_id() )[1]['history'], static fn( $h ) => str_contains( $h['text'], 'İade paketi mağazaya ulaştı' ) );
$expect( 'DELIVERED' === $call( 'GET', 'messages/' . $asks )[1]['cargo']['parcel']['state'] && 1 === count( $heard ) && ! metadata_exists( 'post', $asks, '_codela_geliver_open' ), 'Ulaşan iade görülmedi.', $heard );

// Not wanted any more: the label goes, and the code with it.
$drop = $claim( $sold );
$way  = $call( 'POST', $home( $drop ), [ 'desi' => 1 ] )[1]['offers'][0];
$expect( $call( 'POST', $home( $drop, '/buy' ), [ 'offer' => $way['id'], 'price' => $way['price'] ] )[1]['given'], 'İkinci iade için kod alınmadı.' );
$void = $call( 'POST', $home( $drop, '/cancel' ) );
$expect( 200 === $void[0] && null === $void[1]['label'] && ! $void[1]['given'] && $void[1]['open'] && '' === $call( 'GET', 'messages/' . $drop )[1]['cargo']['code'], 'İptal edilen iade kargosu duruyor.', $void );
foreach ( $tickets as $ticket ) { wp_delete_post( $ticket, true ); }

/* ------------------------------------------------------------ Who may */

StoreAppTeam::keep_role( true );
$help = wp_insert_user( [ 'user_login' => 'kargo-' . strtolower( wp_generate_password( 8, false ) ), 'user_email' => 'kargo-' . strtolower( wp_generate_password( 8, false ) ) . '@example.com', 'user_pass' => wp_generate_password(), 'role' => StoreAppTeam::ROLE ] );
foreach ( [ 'cargo' => [ 200, 403 ], 'products' => [ 403, 403 ], 'support' => [ 403, 403 ], 'manager' => [ 200, 403 ] ] as $duty => $right ) {
	update_user_option( $help, 'codela_duty', $duty );
	clean_user_cache( $help );
	wp_set_current_user( 0 );
	wp_set_current_user( $help );
	$expect( $right === [ $call( 'GET', $to( $none ) )[0], $call( 'GET', 'links' )[0] ] && 403 === $call( 'POST', 'links/geliver/remove' )[0], "Görevin kapısı yanlış: $duty" );
}
wp_set_current_user( 0 );
$expect( 401 === $call( 'GET', 'links' )[0] && 401 === $call( 'POST', $to( $none ), [ 'desi' => 1 ] )[0], 'Ziyaretçiye açık.' );

wp_set_current_user( $owner->ID );
add_filter( 'codela_store_app_links', '__return_false' );
$expect( ! Geliver::on() && 403 === $call( 'POST', 'links/geliver', [ 'key' => $key ] )[0] && ! $call( 'GET', 'links' )[1]['geliver']['can'], 'Deneme mağazası bağlandı.' );
remove_filter( 'codela_store_app_links', '__return_false' );
$off = $call( 'POST', 'links/geliver/remove' );
$expect( 1 === $asked( 'DELETE', '/webhook/10a26f76-e668-494b-bafa-372e5bf65128' ) && 200 === $off[0] && ! $off[1]['geliver']['on'] && '' === get_option( 'codela_geliver' )['key'] && ! wp_next_scheduled( 'codela_geliver_sweep' ) && null !== $call( 'GET', 'orders/' . $order->get_id() )[1]['parcel'], 'Bağlantı kesilmedi ya da eski barkod kayboldu.', $off );

require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $help );
foreach ( $orders as $one ) { wc_get_order( $one->get_id() )->delete( true ); }
$product->delete( true );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
Codela\Core\ModuleRegistry::instance()->flush();
remove_filter( 'pre_http_request', $fake, PHP_INT_MAX );
remove_filter( 'pre_wp_mail', $mute, PHP_INT_MAX );
wp_set_current_user( 0 );
WP_CLI::success( "Geliver kabulü geçti ($checked kontrol, {$g->charged} barkod)" );
