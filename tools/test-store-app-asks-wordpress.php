<?php
/**
 * P1-36 acceptance on a real WordPress: "Karar senin" on the store app's first page.
 *   wp eval-file tools/test-store-app-asks-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Karar kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules', 'codela_payment_reminder_settings' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'codela_active_modules', array_values( array_unique( array_merge( (array) $kept['codela_active_modules'], [ 'helpdesk', 'bank-transfer', 'eft-notify', 'fraud', 'shipping', 'delay-monitor', 'payment-reminder' ] ) ) ) );
Codela\Core\ModuleRegistry::instance()->flush();
update_option( 'codela_payment_reminder_settings', [ 'enabled' => 1 ] + (array) $kept['codela_payment_reminder_settings'] );
require_once CODELA_PLUGIN_DIR . 'modules/helpdesk/class-module.php';
require_once CODELA_PLUGIN_DIR . 'modules/shipping/delay-monitor/class-module.php';
require_once CODELA_PLUGIN_DIR . 'modules/bank-transfer/eft-notify/class-module.php';
if ( ! post_type_exists( 'codela_ticket' ) ) { register_post_type( 'codela_ticket' ); }
( new Codela\Modules\EftNotify\Module( null ) )->maybe_install_table();
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$quiet = static fn() => true;
add_filter( 'pre_wp_mail', $quiet );
$home = static fn(): array => $call( 'GET', 'home' )[1];
$job  = static fn( array $home, string $kind ): int => (int) ( array_values( array_filter( $home['jobs'], static fn( $line ) => $kind === $line['kind'] ) )[0]['count'] ?? 0 );
$expect( ! $home()['asks'], 'Karar listesi temiz bir mağazada başlamadı.', $home()['asks'] );

$buyer   = wp_insert_user( [ 'user_login' => 'karar-deneme', 'user_email' => 'karar-deneme@example.com', 'user_pass' => wp_generate_password(), 'display_name' => 'Ayşe & Ela', 'role' => 'customer' ] );
$product = new WC_Product_Simple();
$product->set_props( [ 'name' => 'Karar kâsesi', 'regular_price' => '250' ] );
$product->save();
$orders = [];
$order  = static function ( string $status, string $by ) use ( &$orders, $buyer, $product ) {
	$order = wc_create_order( [ 'customer_id' => $buyer ] );
	$order->set_address( [ 'first_name' => 'Ayşe', 'last_name' => 'Deneme', 'email' => 'karar-deneme@example.com', 'country' => 'TR' ], 'billing' );
	$order->add_product( $product, 1 );
	$order->set_payment_method( $by );
	$order->calculate_totals();
	$order->update_status( $status );
	$orders[] = $order->get_id();
	return $order->get_id();
};
$tickets = [];
$claim   = static function ( string $type, int $order, int $age ) use ( &$tickets, $buyer ) {
	$id = wp_insert_post( [ 'post_type' => 'codela_ticket', 'post_status' => 'publish', 'post_title' => 'Talep', 'post_author' => $buyer ] );
	foreach ( [ '_ticket_order_id' => $order, '_ticket_status' => 'in-review', '_ticket_type' => $type, '_ticket_last_update' => time() - $age ] as $key => $value ) { update_post_meta( $id, $key, $value ); }
	wp_insert_comment( [ 'comment_post_ID' => $id, 'comment_type' => 'wpc_ticket', 'comment_content' => 'Merhaba', 'user_id' => $buyer, 'comment_approved' => 1 ] );
	$tickets[] = $id;
	return $id;
};
$table = Codela\Modules\EftNotify\Module::table_name();
$say   = static fn( int $order ) => $GLOBALS['wpdb']->insert( $table, [ 'order_id' => $order, 'name' => 'Ayşe', 'amount' => '250', 'bank' => 'Deneme Bankası', 'status' => 'open', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ] );

$before = $home();
$wire   = $order( 'on-hold', 'bacs' );
$late   = $order( 'on-hold', 'bacs' );
$say( $wire );
$say( $wire );
$now = $home();
$expect( 1 === count( $now['asks'] ) && [ 'transfer', $wire, 250.0, 'on-hold' ] === [ $now['asks'][0]['kind'], $now['asks'][0]['id'], $now['asks'][0]['total'], $now['asks'][0]['from'] ] && $job( $before, 'wait' ) + 1 === $job( $now, 'wait' ), 'Havale bildirimi karar olmadı ya da iki kez sayıldı.', [ $now['asks'], $now['jobs'] ] );
// P1-87. The badges and their filters use the same orders. A bank choice alone is not a notification.
$filtered = static fn( $key ) => $call( 'GET', 'orders', [ 'filter' => $key ] )[1]['rows'];
$check_list = static function ( $key, $id ) use ( $call, $expect, $filtered ) {
	$rows = $filtered( $key );
	$counts = $call( 'GET', 'counts' )[1]['queues'];
	$expect( count( $rows ) === ( $counts[ $key ] ?? -1 ) && in_array( $id, array_column( $rows, 'id' ), true ), "Menü ve liste uyuşmuyor: $key", $counts );
};
$check_list( 'wire', $wire );
$check_list( 'wait', $late );
$expect( [ $wire ] === array_column( $filtered( 'wire' ), 'id' ), 'Bildirimsiz havale ya da yinelenen satır.', [] );
$parcel = wc_get_order( $late );
$parcel->update_meta_data( '_codela_cargo_date', gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) );
$parcel->update_meta_data( '_codela_fraud_status', 'review' );
$parcel->save_meta_data();
$check_list( 'review', $late );
$check_list( 'late', $late );
$parcel->delete_meta_data( '_codela_cargo_date' );
$parcel->delete_meta_data( '_codela_fraud_status' );
$parcel->save_meta_data();
$expect( ! in_array( $late, array_column( $filtered( 'late' ), 'id' ), true ), 'Gecikme kalkınca sipariş listede kaldı.', [] );
$told = $call( 'GET', "orders/$wire" )[1]['told'];
$expect( 'Deneme Bankası' === $told['bank'] && abs( $told['at'] - time() ) < 120 && '' === $told['receipt'] && null === $call( 'GET', "orders/$late" )[1]['told'], 'Ödeme sayfasında havale bildirimi yanlış.', $told );

$sold   = $order( 'completed', 'bacs' );
$return = $claim( 'return', $sold, 300 );
$swap   = $claim( 'exchange', $sold, 200 );
$claim( 'support', $sold, 100 );
$third  = $claim( 'return', $sold, 50 );
$now    = $home();
$expect( [ [ 'return', $return ], [ 'exchange', $swap ] ] === array_map( static fn( $ask ) => [ $ask['kind'], $ask['id'] ], $now['asks'] ) && [ 'Karar kâsesi', 'Ayşe Deneme' ] === [ $now['asks'][0]['goods'], $now['asks'][0]['name'] ], 'En eski iki istek önde değil.', $now['asks'] );
$expect( $job( $before, 'reply' ) + 2 === $job( $now, 'reply' ) && $job( $before, 'wait' ) + 2 === $job( $now, 'wait' ), 'Karttaki iş aşağıda da sayıldı.', $now['jobs'] );

// The card's own answer, exactly once; a customer who has written more is read first.
$ask = $now['asks'][0];
wp_insert_comment( [ 'comment_post_ID' => $return, 'comment_type' => 'wpc_ticket', 'comment_content' => 'Vazgeçtim', 'user_id' => $buyer, 'comment_approved' => 1 ] );
$expect( 409 === $call( 'POST', "messages/$return", [ 'to' => 'approved', 'from' => $ask['from'], 'count' => $ask['count'] ] )[0], 'Yeni mesaj okunmadan onaylandı.' );
$ask = $home()['asks'][0];
$expect( 200 === $call( 'POST', "messages/$return", [ 'to' => 'approved', 'from' => $ask['from'], 'count' => $ask['count'] ] )[0] && [ $swap, $third ] === array_column( $home()['asks'], 'id' ), 'Onaylanan istek kartta kaldı.', $home()['asks'] );
foreach ( $tickets as $id ) { update_post_meta( $id, '_ticket_status', 'resolved' ); }
$expect( 200 === $call( 'POST', "orders/$wire", [ 'do' => 'confirm', 'from' => 'on-hold' ] )[0] && ! $home()['asks'] && null === $call( 'GET', "orders/$wire" )[1]['told'], 'Onaylanan havale kartta kaldı.', $home()['asks'] );

foreach ( $tickets as $id ) { wp_delete_post( $id, true ); }
foreach ( $orders as $id ) { $GLOBALS['wpdb']->delete( $table, [ 'order_id' => $id ] ); wc_get_order( $id )->delete( true ); }
$product->delete( true );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $buyer );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
remove_filter( 'pre_wp_mail', $quiet );
WP_CLI::success( "Karar kabulü geçti ($checked kontrol)." );
