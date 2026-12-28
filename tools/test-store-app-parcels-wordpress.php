<?php
/**
 * P1-59: Parçalı kargo. An order that leaves in more than one parcel: what may go, what stays, who is told, and that
 * an order sent whole has none of it.
 *   wp eval-file tools/test-store-app-parcels-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppTeam;
use Codela\Includes\StorePanel;
use Codela\Modules\CargoTracking\Module;
use Codela\Modules\CargoTracking\Parcels;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Parçalı kargo kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );
$kept = [ 'codela_settings' => get_option( 'codela_settings' ), 'codela_active_modules' => get_option( 'codela_active_modules' ) ];
$made = [];
register_shutdown_function( static function () use ( &$kept, &$made ): void {
	foreach ( array_reverse( $made ) as $one ) { $one->delete( true ); }
	foreach ( $kept as $name => $value ) { update_option( $name, $value ); }
} );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
$registry = \Codela\Core\ModuleRegistry::instance();
$GLOBALS['wp_rest_server'] = null;
$mails = [];
add_filter( 'pre_wp_mail', static function ( $done, $mail ) use ( &$mails ) { $mails[] = $mail; return true; }, 99, 2 );
$call = static function ( string $method, int $id, array $body = [] ): array {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/orders/' . $id );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
wp_set_current_user( $owner->ID );

/* The module off from the start of the page: what was sent before still opens, and nobody has brought the module's class. */
$registry->deactivate( 'cargo-tracking' );
$runs = class_exists( Module::class, false );
$old = $made[] = wc_create_order();
$old->set_status( 'processing' );
$old->update_meta_data( '_codela_parcels', [ [ 'at' => time(), 'items' => [ 1 => 1 ], 'carrier' => 'yurtici', 'tracking' => '123456789012' ] ] );
$old->save();
$seen = $call( 'GET', $old->get_id() );
$expect( 200 === $seen[0] && '123456789012' === ( $seen[1]['parcels'][0]['tracking'] ?? '' ) && 'yurtici' !== $seen[1]['parcels'][0]['firm'] && [] === $seen[1]['left'], 'Modül kapalıyken eski parçalı sipariş açılmadı.', $seen );
foreach ( [ 'shipping', 'cargo-tracking' ] as $slug ) { $registry->activate( $slug ); }
// The module runs as it does from the first page after it was turned on.
if ( ! $runs ) {
	$module = new Module( codela_suite() );
	$module->init();
	$module->register_order_statuses();
	add_action( 'woocommerce_order_status_shipped', [ 'WC_Emails', 'send_transactional_email' ], 10, 10 );
}
WC()->mailer()->init();
$product = static function ( string $name, array $more = [] ) use ( &$made ): WC_Product_Simple {
	$one = new WC_Product_Simple();
	$one->set_props( $more + [ 'name' => $name, 'regular_price' => '100', 'status' => 'publish' ] );
	$one->save();
	return $made[] = $one;
};
$cup   = $product( 'Paket & kupa' );
$plate = $product( 'Paket tabağı' );
$file  = $product( 'Paket dosyası', [ 'virtual' => true ] );
$order = static function ( array $lines, string $method = 'bacs' ) use ( &$made ): WC_Order {
	$order = wc_create_order();
	foreach ( $lines as [ $one, $count ] ) { $order->add_product( $one, $count ); }
	$line = new WC_Order_Item_Shipping();
	$line->set_props( [ 'method_title' => 'Kargo', 'method_id' => 'flat_rate', 'total' => 0 ] );
	$order->add_item( $line );
	$order->set_address( [ 'first_name' => 'Ela', 'last_name' => 'Kaya', 'email' => 'ela@example.com', 'phone' => '05321112233', 'address_1' => 'Moda Cad. 1', 'city' => 'Kadıköy', 'state' => 'TR34', 'country' => 'TR' ], 'billing' );
	$order->set_payment_method( WC()->payment_gateways()->payment_gateways()[ $method ] );
	$order->calculate_totals();
	'bacs' === $method && $order->set_date_paid( time() );
	$order->set_status( 'processing' );
	$order->save();
	return $made[] = $order;
};
$carrier = array_key_first( Module::carriers() );
$send    = static fn( int $id, array $items, int $sent = 0, array $more = [] ): array => $call( 'POST', $id, $more + [ 'do' => 'part', 'from' => 'processing', 'items' => $items, 'sent' => $sent, 'carrier' => $carrier, 'tracking' => 'P' . $sent . '777' ] );

/* What may be split. */
$one  = $order( [ [ $cup, 3 ], [ $plate, 1 ], [ $file, 2 ] ] );
$id   = $one->get_id();
$ids  = array_keys( $one->get_items() );
$seen = $call( 'GET', $id )[1];
$expect( [ [ $ids[0], 3 ], [ $ids[1], 1 ] ] === array_map( static fn( $x ) => [ $x['id'], $x['qty'] ], $seen['left'] ) && [] === $seen['parcels'], 'Gönderilecekler yanlış; indirilen ürün pakete girmez.', $seen['left'] );
$expect( [] === $call( 'GET', $order( [ [ $cup, 1 ] ] )->get_id() )[1]['left'], 'Tek parça sipariş bölünebiliyor.' );
$expect( [] === $call( 'GET', $order( [ [ $cup, 3 ] ], 'cod' )->get_id() )[1]['left'], 'Kapıda ödemeli sipariş bölünebiliyor.' );
$mails = [];
foreach ( [ [ [ $ids[0] => 0 ], 400 ], [ [], 400 ], [ [ $ids[0] => 4 ], 409 ], [ [ $ids[2] => 1 ], 409 ], [ [ 999999 => 1 ], 409 ] ] as [ $items, $status ] ) { $expect( $status === $send( $id, $items )[0], 'Olmayan paket gönderildi: ' . wp_json_encode( $items ) ); }
$expect( 400 === $send( $id, [ $ids[0] => 1 ], 0, [ 'carrier' => 'olmayan' ] )[0], 'Olmayan firmayla gönderildi.' );
$expect( ! $mails && [] === Parcels::sent( wc_get_order( $id ) ), 'Reddedilen paket iz bıraktı.' );

/* Who prepares parcels sees them, also for an order that is collected; who answers customers does not. */
$here = $order( [ [ $cup, 2 ] ] );
foreach ( $here->get_shipping_methods() as $line ) { $line->set_method_id( 'local_pickup' ); $line->save(); }
$helper = wp_insert_user( [ 'user_login' => 'paket-' . wp_generate_password( 6, false ), 'user_pass' => wp_generate_password(), 'role' => StoreAppTeam::ROLE ] );
foreach ( [ 'cargo' => [ 2, 'call' ], 'support' => [ 0, '' ] ] as $duty => $sees ) {
	wp_set_current_user( $owner->ID );
	update_user_option( $helper, 'codela_duty', $duty );
	wp_set_current_user( $helper );
	$expect( StoreAppTeam::duty() === $duty && $sees === [ count( $call( 'GET', $id )[1]['left'] ), $call( 'GET', $here->get_id() )[1]['next'] ], 'Görevlinin gördüğü yanlış: ' . $duty, [ StoreAppTeam::duty(), $call( 'GET', $id )[1]['left'] ?? null, $call( 'GET', $here->get_id() )[1]['next'] ?? null ] );
}
wp_set_current_user( $owner->ID );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $helper );

/* The first parcel. */
$mails = [];
$seen = $send( $id, [ $ids[0] => 2 ] );
$expect( 200 === $seen[0] && [ 'ready', 'Bir kısmı yolda', 'ship', 'processing' ] === [ $seen[1]['state'], $seen[1]['label'], $seen[1]['next'], $seen[1]['status'] ], 'İlk paketten sonra durum yanlış.', [ $seen[1]['state'] ?? '', $seen[1]['label'] ?? '' ] );
$expect( [ [ $ids[0], 1 ], [ $ids[1], 1 ] ] === array_map( static fn( $x ) => [ $x['id'], $x['qty'] ], $seen[1]['left'] ) && 'P0777' === $seen[1]['parcels'][0]['tracking'] && [ [ 'name' => 'Paket & kupa', 'qty' => 2 ] ] === $seen[1]['parcels'][0]['items'], 'İlk paketin içi yanlış.', $seen[1]['parcels'] );
$mine = array_values( array_filter( $mails, static fn( $mail ) => 'ela@example.com' === $mail['to'] ) );
$expect( 1 === count( $mine ) && str_contains( $mine[0]['message'], 'P0777' ) && str_contains( $mine[0]['message'], 'Paket &amp; kupa × 2' ) && ! str_contains( $mine[0]['message'], 'tabağı' ), 'Müşteriye ilk paket yazılmadı.', array_column( $mails, 'subject' ) );
$expect( 409 === $send( $id, [ $ids[0] => 1 ], 0 )[0] && 1 === count( Parcels::sent( wc_get_order( $id ) ) ), 'Aynı ekrandan ikinci dokunuş bir paket daha gönderdi.' );
$edit = rest_do_request( new WP_REST_Request( 'GET', "/codela/v1/panel/orders/$id/edit" ) )->get_data();
$expect( empty( $edit['counts'] ) && empty( $edit['kinds'] ), 'Bir kısmı yola çıkan siparişin ürünleri değiştirilebiliyor.', $edit );
$expect( 1 === Parcels::count( wc_get_order( $id ), $ids[0], 3 ), 'Yeni barkod gönderilmiş ürünü de sayıyor.' );
ob_start();
Parcels::on_order_page( wc_get_order( $id ) );
$page = ob_get_clean();
$expect( str_contains( $page, 'P0777' ) && str_contains( $page, 'Paket &amp; kupa × 2' ), 'Müşterinin sipariş sayfasında paket yok.' );

/* The rest, as an ordinary shipment. */
$mails = [];
$seen  = $call( 'POST', $id, [ 'do' => 'ship', 'from' => 'processing', 'carrier' => $carrier, 'tracking' => 'SON999' ] );
$expect( 200 === $seen[0] && 'ship' === $seen[1]['state'] && [] === $seen[1]['left'] && 2 === count( $seen[1]['parcels'] ) && 'SON999' === $seen[1]['parcels'][1]['tracking'] && 2 === count( $seen[1]['parcels'][1]['items'] ), 'Kalanlar ikinci paket olmadı.', $seen[1]['parcels'] ?? $seen );
$last = array_values( array_filter( $mails, static fn( $mail ) => 'ela@example.com' === $mail['to'] && str_contains( $mail['message'], 'SON999' ) ) );
$expect( $last && preg_match( '/Paket &amp; kupa × 1, Paket tabağı × 1/u', $last[0]['message'] ), 'Son pakette ne olduğu yazılmadı.', array_column( $mails, 'subject' ) );
wc_get_order( $id )->update_status( 'completed' );
$expect( 2 === count( Parcels::sent( wc_get_order( $id ) ) ) && [] === Parcels::left( wc_get_order( $id ) ), 'Teslim edilince üçüncü paket çıktı.' );
$expect( 3 === Parcels::count( wc_get_order( $id ), $ids[0], 3 ), 'İade barkodu bütün siparişi saymıyor.' );

/* Everything chosen is the ordinary shipment; without parts nothing is kept. */
$two  = $order( [ [ $cup, 1 ], [ $plate, 1 ] ] );
$both = array_keys( $two->get_items() );
$seen = $send( $two->get_id(), [ $both[0] => 1, $both[1] => 1 ] );
$expect( 200 === $seen[0] && 'ship' === $seen[1]['state'] && [] === $seen[1]['parcels'] && 'P0777' === $seen[1]['cargo']['tracking'], 'Hepsi seçilince olağan kargo olmadı.', $seen[1] );

/* From wp-admin, and money given back instead of the rest. */
$three = $order( [ [ $cup, 2 ] ] );
$line  = array_key_first( $three->get_items() );
$send( $three->get_id(), [ $line => 1 ], 0, [ 'tracking' => '', 'notify' => false ] );
wc_get_order( $three->get_id() )->update_status( 'completed' );
$expect( 2 === count( Parcels::sent( wc_get_order( $three->get_id() ) ) ), 'WordPress’ten kapatılan siparişte son paket yok.' );
$four = $order( [ [ $cup, 2 ] ] );
$line = array_key_first( $four->get_items() );
$send( $four->get_id(), [ $line => 1 ] );
$made[] = wc_create_refund( [ 'order_id' => $four->get_id(), 'amount' => 100, 'line_items' => [ $line => [ 'qty' => 1, 'refund_total' => 100 ] ] ] );
$expect( 'shipped' === wc_get_order( $four->get_id() )->get_status() && 1 === count( Parcels::sent( wc_get_order( $four->get_id() ) ) ), 'Kalanı iade edilen sipariş hazırlanmayı bekliyor.', wc_get_order( $four->get_id() )->get_status() );

/* The module off: nothing new, and what was sent stays. */
$registry->deactivate( 'cargo-tracking' );
$expect( [] === $call( 'GET', $order( [ [ $cup, 3 ] ] )->get_id() )[1]['left'] && 2 === count( $call( 'GET', $id )[1]['parcels'] ), 'Modül kapalıyken yanlış.' );
WP_CLI::success( "Parçalı kargo kabulü geçti ($checked kontrol)." );
