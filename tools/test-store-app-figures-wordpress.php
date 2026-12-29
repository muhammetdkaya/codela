<?php
/**
 * P1-66 acceptance on a real WordPress: visitors, what is left of the sales, and the orders for Excel, in the store app.
 *   wp eval-file tools/test-store-app-figures-wordpress.php <owner-login>
 */
use Codela\Core\ModuleRegistry;
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppReports;
use Codela\Includes\StorePanel;
use Codela\Modules\Profit\Ledger;
use Codela\Modules\VisitorCount\Steps;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Rapor kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules', 'codela_profit_settings', 'codela_visitor_count_day' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
delete_option( 'codela_profit_settings' );
$GLOBALS['wp_rest_server'] = null;
$quiet = static fn() => true;
add_filter( 'pre_wp_mail', $quiet );
wp_set_current_user( $owner->ID );
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/' . ( str_starts_with( $path, '/' ) ? substr( $path, 1 ) : 'panel/' . strtok( $path, '?' ) ) );
	parse_str( (string) wp_parse_url( $path, PHP_URL_QUERY ), $query );
	foreach ( $query + $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$code     = static fn( array $answer ): string => (string) ( $answer[1]['code'] ?? '' );
$registry = ModuleRegistry::instance();
$tools    = [ 'visitor-count', 'profit', 'accounting-export' ];

/* ------------------------------------------------ Closed at first, opened from here */
update_option( 'codela_active_modules', [ 'whatsapp-button' ] );
$registry->flush();
$expect( 'panel_parent' === $code( $call( 'POST', 'reports/open', [ 'slug' => 'visitor-count' ] ) ) && ! $registry->is_active( 'growth' ), 'Uyuyan modülü olan grup kendiliğinden açıldı.' );
update_option( 'codela_active_modules', [] );
$expect( [ 'on' => false ] === $call( 'GET', 'reports/steps' )[1] && [ 'on' => false ] === $call( 'GET', 'reports/profit' )[1] && 404 === $call( 'GET', 'reports/sheet?span=week' )[0], 'Kapalı modül rakam verdi.' );
$expect( [ 'visitor-count' => false, 'profit' => false, 'accounting-export' => false ] === (array) $call( 'GET', 'reports?period=day' )[1]['tools'], 'Rapor kapalı modülleri göstermiyor.' );
foreach ( $tools as $slug ) {
	$expect( [ 200, [ 'on' => true ] ] === $call( 'POST', 'reports/open', [ 'slug' => $slug ] ) && $registry->is_active( $slug ), "$slug rapordan açılmadı." );
}
$expect( [ 'accounting-export', 'finance', 'growth', 'profit', 'visitor-count' ] === ( static function ( $list ) { sort( $list ); return $list; } )( array_values( (array) get_option( 'codela_active_modules' ) ) ), 'İstenmeyen modül de açıldı.', get_option( 'codela_active_modules' ) );

/* ------------------------------------------------ Visitors */
global $wpdb;
$table = $wpdb->prefix . 'codela_visit_steps';
$old   = $wpdb->get_results( "SELECT * FROM $table", ARRAY_A );
$wpdb->query( "DELETE FROM $table" );
delete_option( 'codela_visitor_count_day' );
Steps::register();
$agent = $_SERVER['HTTP_USER_AGENT'] ?? null;
$ip    = $_SERVER['REMOTE_ADDR'] ?? null;
$as    = static function ( string $who ): void { $_SERVER['HTTP_USER_AGENT'] = $who; $_SERVER['REMOTE_ADDR'] = '203.0.113.7'; };
$as( 'Mozilla/5.0 (iPhone) Birinci' );
$call( 'POST', '/seen', [ 'step' => 'visit' ] );
$expect( 0 === Steps::count( wp_date( 'Y-m-d' ) )['steps']['visit'], 'Mağaza sahibi ziyaretçi sayıldı.' );
wp_set_current_user( 0 );
$expect( 204 === $call( 'POST', '/seen', [ 'step' => 'visit' ] )[0] && 204 === $call( 'POST', '/seen', [ 'step' => 'visit' ] )[0] && 400 === $call( 'POST', '/seen', [ 'step' => 'order' ] )[0], 'Sayaç kapısı yanlış.' );
$as( 'Mozilla/5.0 (Android) İkinci' );
$call( 'POST', '/seen', [ 'step' => 'product' ] );
Steps::seen( 'cart' );
$as( 'Mozilla/5.0 (compatible; Googlebot/2.1)' );
$call( 'POST', '/seen', [ 'step' => 'visit' ] );
$as( '' );
$call( 'POST', '/seen', [ 'step' => 'visit' ] );
$found = Steps::count( wp_date( 'Y-m-d' ) );
$expect( [ 'visit' => 2, 'product' => 1, 'cart' => 1, 'checkout' => 0, 'order' => 0 ] === $found['steps'] && wp_date( 'Y-m-d' ) === $found['since'], 'Ziyaretçi sayısı yanlış.', $found );
$expect( ! $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE who LIKE '%203%113%' OR who LIKE '%Mozilla%'" ) && 32 === strlen( (string) $wpdb->get_var( "SELECT who FROM $table LIMIT 1" ) ), 'Ziyaretçinin izi tabloda duruyor.' );
// The day ends: the numbers stay, the people go, and the same person is somebody else tomorrow.
$yesterday = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
$wpdb->query( $wpdb->prepare( "UPDATE $table SET day = %s", $yesterday ) );
$secret = get_option( 'codela_visitor_count_day' );
update_option( 'codela_visitor_count_day', [ 'day' => $yesterday ] + $secret );
$as( 'Mozilla/5.0 (iPhone) Birinci' );
Steps::seen( 'visit' );
$expect( $secret['secret'] !== get_option( 'codela_visitor_count_day' )['secret'] && '0' === $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE day = %s AND who <> ''", $yesterday ) ) && 3 === Steps::count( $yesterday )['steps']['visit'] && 1 === Steps::count( wp_date( 'Y-m-d' ) )['steps']['visit'], 'Biten günün ziyaretçileri silinmedi.' );
Steps::close( wp_date( 'Y-m-d' ) );
$expect( 3 === Steps::count( $yesterday )['steps']['visit'], 'Gün ikinci kez kapanınca sayı değişti.' );
$wpdb->query( "DELETE FROM $table" );
foreach ( $old as $row ) { $wpdb->insert( $table, $row ); }
null === $agent ? $_SERVER = array_diff_key( $_SERVER, [ 'HTTP_USER_AGENT' => 0 ] ) : $_SERVER['HTTP_USER_AGENT'] = $agent;
null === $ip ? $_SERVER = array_diff_key( $_SERVER, [ 'REMOTE_ADDR' => 0 ] ) : $_SERVER['REMOTE_ADDR'] = $ip;
$expect( in_array( $call( 'GET', 'reports/profit' )[0], [ 401, 403 ], true ) && in_array( $call( 'GET', 'reports/sheet?span=week' )[0], [ 401, 403 ], true ), 'Girişsiz rapor okunuyor.' );
wp_set_current_user( $owner->ID );

/* ------------------------------------------------ What is left */
$expect( 'panel_rate' === $code( $call( 'POST', 'reports/profit/costs', [ 'card' => '120' ] ) ) && 'panel_price' === $code( $call( 'POST', 'reports/profit/costs', [ 'cargo' => 'on' ] ) ) && false === Ledger::costs()['told'], 'Yanlış gider kaydoldu.' );
[ $status, $data ] = $call( 'POST', 'reports/profit/costs', [ 'card' => '2', 'cargo' => '50', 'ads' => '3.000', 'period' => 'day' ] );
$expect( 200 === $status && [ 'told' => true, 'card' => '2', 'cargo' => '50', 'ads' => '3000', 'market' => '' ] == $data['costs'], 'Giderler kaydolmadı.', $data['costs'] );
$before  = $data;
$product = new WC_Product_Simple();
$product->set_props( [ 'name' => 'Kâr & kâsesi', 'regular_price' => '400', 'sku' => 'KAR-DENEME-' . time() ] );
$product->save();
$service = new WC_Product_Simple();
$service->set_props( [ 'name' => 'Kâr dersi', 'regular_price' => '100', 'virtual' => true ] );
$service->save();
$pid    = $product->get_id();
$orders = [];
$sell   = static function ( WC_Product $product, int $count, string $method, bool $sent ) use ( &$orders ): WC_Order {
	$order = wc_create_order();
	$order->set_address( [ 'first_name' => 'Kâmil', 'last_name' => 'Deneme', 'company' => '=1+1 Ltd', 'email' => 'kar-deneme@example.com', 'country' => 'TR', 'state' => 'TR35' ], 'billing' );
	$order->add_product( $product, $count );
	if ( $sent ) { $line = new WC_Order_Item_Shipping(); $line->set_method_title( 'Kargo' ); $line->set_method_id( 'flat_rate' ); $line->set_total( '40' ); $order->add_item( $line ); }
	$order->set_payment_method( $method );
	$order->calculate_totals( false );
	$order->update_status( 'processing' );
	$orders[] = $order->get_id();
	return $order;
};
$first = $sell( $product, 3, 'iyzico', true );
$sell( $service, 1, 'bacs', false );
wc_create_refund( [ 'order_id' => $first->get_id(), 'amount' => 400, 'line_items' => [ array_key_first( $first->get_items() ) => [ 'qty' => 1, 'refund_total' => 400 ] ] ] );
$data = $call( 'GET', 'reports/profit?period=day' )[1];
$diff = static function ( string $key ) use ( &$data, $before ): float { return round( $data[ $key ] - $before[ $key ], 2 ); };
$expect( [ 940.0, 0.0, 50.0, 16.8 ] === [ $diff( 'sales' ), $diff( 'goods' ), $diff( 'cargo' ), $diff( 'card' ) ] && 100.0 === $data['ads'] && in_array( $pid, array_column( $data['unknown'], 'id' ), true ), 'Maliyetsiz hesap yanlış.', [ $diff( 'sales' ), $diff( 'cargo' ), $diff( 'card' ), $data['ads'] ] );
$expect( 'panel_price' === $code( $call( 'POST', 'reports/profit/goods', [ 'costs' => [ $pid => '12.3.4' ] ] ) ) && null === Ledger::cost( $pid ), 'Yanlış maliyet kaydoldu.' );
$data = $call( 'POST', 'reports/profit/goods', [ 'period' => 'day', 'costs' => [ $pid => '150,50', $service->get_id() => '0' ] ] )[1];
$mine = array_values( array_filter( $data['rows'], static fn( $row ) => $pid === $row['id'] ) )[0] ?? [];
$expect( 301.0 === $diff( 'goods' ) && 2.0 === (float) $mine['count'] && 499.0 === $mine['left'] && 150.5 === $mine['cost'] && 'Kâr & kâsesi' === $mine['name'] && round( $data['sales'] - $data['goods'] - $data['cargo'] - $data['card'] - $data['market'] - $data['ads'], 2 ) === $data['left'], 'Kalan yanlış.', [ $mine, $data['left'] ] );
$expect( '150,5' === $call( 'GET', "products/$pid" )[1]['cost']['value'], 'Maliyet ürün sayfasında yok.' );
$call( 'POST', "products/$pid", [ 'cost' => '175' ] );
$expect( 175.0 === Ledger::cost( $pid ) && 400.0 === (float) wc_get_product( $pid )->get_price(), 'Ürün sayfasından maliyet değişmedi.' );
$expect( 'panel_price' === $code( $call( 'POST', "products/$pid", [ 'cost' => 'x' ] ) ) && 175.0 === Ledger::cost( $pid ), 'Yanlış maliyet ürüne yazıldı.' );

// A free label is a known zero. Never add an estimate to a confirmed outbound cost.
$fees = static fn() => Ledger::book( [ $first->get_id() => (float) $first->get_total() ], [], 1 );
foreach ( [ 0, 1001 ] as $amount ) {
	$first->update_meta_data( Ledger::DELIVERY, $amount );
	$first->save_meta_data();
	$entry = $fees();
	$expect( 1 === $entry['labels'] && 0 === $entry['averages'] && $amount === (int) round( $entry['cargo'] * 100 ), 'Barkod ve ortalama aynı anda hesaplandı.' );
}
$first->delete_meta_data( Ledger::DELIVERY );
$first->save_meta_data();
$expect( 1 === $fees()['averages'] && 0 === $fees()['labels'] && Ledger::costs()['cargo'] === $fees()['cargo'], 'Barkod yokken ortalama kullanılmadı.' );

/* ------------------------------------------------ Excel */
$rows = [];
$page = 1;
do { $sheet = $call( 'GET', 'reports/sheet?span=week&page=' . $page++ )[1]; array_push( $rows, ...$sheet['rows'] ); } while ( $sheet['more'] );
$line = array_values( array_filter( $rows, static fn( $row ) => (string) $first->get_id() === (string) $row['number'] || $first->get_order_number() === $row['number'] ) )[0] ?? [];
$expect( count( $rows ) === $sheet['all'] && 1240.0 === $line['total'] && 400.0 === $line['refunded'] && 40.0 === $line['shipping'] && 'İzmir' === $line['city'] && '=1+1 Ltd' === $line['company'] && [ 'Kâr & kâsesi', $product->get_sku(), 3, 1200.0 ] == $line['goods'][0], 'Excel satırı yanlış.', $line );
$last = $call( 'GET', 'reports/sheet?span=last' )[1];
$expect( wp_date( 'Y-m-01', strtotime( 'first day of last month', strtotime( wp_date( 'Y-m-15' ) ) ) ) === $last['from'] && substr( $last['to'], 0, 7 ) === substr( $last['from'], 0, 7 ) && $last['to'] > $last['from'], 'Geçen ayın günleri yanlış.', [ $last['from'], $last['to'] ] );

foreach ( $orders as $one ) { wc_get_order( $one )?->delete( true ); }
$product->delete( true );
$service->delete( true );
StoreAppReports::flush();
remove_filter( 'pre_wp_mail', $quiet );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
WP_CLI::success( "Rapor kabulü geçti: $checked denetim." );
