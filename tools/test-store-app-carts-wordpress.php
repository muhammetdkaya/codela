<?php
/**
 * P1-39 acceptance on a real WordPress: Sepette kalanlar in the store app.
 *   wp eval-file tools/test-store-app-carts-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Sepet kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
$on = static function ( bool $yes ) use ( $kept ) {
	$list = array_diff( (array) $kept['codela_active_modules'], [ 'cart-recovery' ] );
	update_option( 'codela_active_modules', array_values( $yes ? array_unique( [ ...$list, 'cart-recovery', 'notifications', 'email' ] ) : $list ) );
	Codela\Core\ModuleRegistry::instance()->flush();
};
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
$call = static function ( string $method, string $path ) {
	$response = rest_do_request( new WP_REST_Request( $method, '/codela/v1/panel/' . $path ) );
	return [ $response->get_status(), $response->get_data() ];
};
$mails = [];
$catch = static function ( $done, $mail ) use ( &$mails ) { $mails[] = $mail; return true; };
add_filter( 'pre_wp_mail', $catch, 10, 2 );

// Screens that do not work yet (Bağlantılar) are not for the owner of a selling shop.
$expect( false === StoreApp::boot_data()['preview'], 'Mağaza sahibi çalışmayan sayfaları görüyor.' );
$on( false );
$expect( 404 === $call( 'GET', 'carts' )[0] && ! StoreApp::boot_data()['carts'], 'Modül kapalıyken sepetler açık.' );
$on( true );
require_once CODELA_PLUGIN_DIR . 'modules/cart-recovery/class-module.php';
foreach ( [ 'modules/notifications/class-module.php', 'modules/notifications/email/class-module.php' ] as $file ) { if ( is_file( CODELA_PLUGIN_DIR . $file ) ) { require_once CODELA_PLUGIN_DIR . $file; } }
( new Codela\Modules\CartRecovery\Module( null ) )->maybe_upgrade_storage();
$table = Codela\Modules\CartRecovery\Module::table_name();

$product = new WC_Product_Simple();
$product->set_props( [ 'name' => 'Sepet & deneme', 'regular_price' => '100' ] );
$product->save();
$order = wc_create_order();
$order->save();
$ids = [];
$add = static function ( string $name, int $age, array $more = [] ) use ( &$ids, $table, $product ): int {
	$then = wp_date( 'Y-m-d H:i:s', time() - $age );
	$GLOBALS['wpdb']->insert( $table, $more + [ 'email' => 'sepet-' . count( $ids ) . '@example.com', 'fname' => $name, 'lname' => 'Deneme', 'items' => wp_json_encode( [ [ 'product_id' => $product->get_id(), 'variation_id' => 0, 'quantity' => 2, 'line_total' => 200.0 ] ] ), 'total' => 200, 'status' => 'open', 'hash' => wp_generate_password( 32, false ), 'hash_created_at' => $then, 'modified' => $then, 'last_activity' => $then, 'created_at' => $then, 'consent_email' => 'yes' ] );
	return $ids[] = (int) $GLOBALS['wpdb']->insert_id;
};
$left   = $add( 'Ela', 2 * HOUR_IN_SECONDS );
$older  = $add( 'Can', 5 * HOUR_IN_SECONDS, [ 'consent_email' => 'no' ] );
$now    = $add( 'Şimdi', 60 );
$won    = $add( 'Mert', 26 * HOUR_IN_SECONDS, [ 'status' => 'recovered', 'recovered_at' => current_time( 'mysql' ), 'recovered_order_id' => $order->get_id(), 'send_count' => 1 ] );
$closed = $add( 'Kapalı', 3 * HOUR_IN_SECONDS, [ 'status' => 'closed' ] );

codela_consent_center_record( [ 'email' => 'sepet-0@example.com' ], 'email', 'cart_recovery', 'granted', 'test' );
$rows = $call( 'GET', 'carts' )[1]['rows'];
$pending = new WP_REST_Request( 'GET', '/codela/v1/panel/carts' );
$pending->set_param( 'filter', 'open' );
$open = rest_do_request( $pending )->get_data()['rows'];
$expect( [ $left, $older ] === array_values( array_intersect( array_column( $open, 'id' ), $ids ) ) && count( $open ) === $call( 'GET', 'counts' )[1]['queues']['open'], 'Sepet sayısına siparişe dönenler karıştı.', $open );
$mine = array_values( array_intersect( array_column( $rows, 'id' ), $ids ) );
$expect( [ $left, $older, $won ] === $mine && StoreApp::boot_data()['carts'], 'Liste yanlış: alışverişi süren ya da kapanan sepet görünüyor olabilir.', $mine );
$cart = $call( 'GET', "carts/$left" )[1];
$expect( 'Ela Deneme' === $cart['name'] && 'Sepet & deneme' === $cart['items'][0]['name'] && 2 === $cart['items'][0]['qty'] && 200.0 === $cart['total'] && abs( $cart['at'] - ( time() - 2 * HOUR_IN_SECONDS ) ) < 120 && ! $cart['won'], 'Sepet sayfası yanlış.', $cart );
$expect( ! $call( 'GET', "carts/$older" )[1]['ask'] && 409 === $call( 'POST', "carts/$older/remind" )[0] && ! $mails, 'İstemeyene hatırlatma gitti.' );
$back = $call( 'GET', "carts/$won" )[1];
$expect( $back['won'] && $order->get_id() === $back['order']['id'] && 409 === $call( 'POST', "carts/$won/remind" )[0] && 404 === $call( 'GET', "carts/$closed" )[0], 'Siparişe dönen sepet yanlış.', $back );
// The message leaves through the E-posta module, which takes its place when the site starts, not in the middle of a test.
$post = ! array_diff( [ 'email', 'notifications' ], (array) $kept['codela_active_modules'] );
if ( $cart['ask'] && $post ) {
	[ $status, $told ] = $call( 'POST', "carts/$left/remind" );
	$expect( 200 === $status && 1 === $told['sent'] && 1 === count( $mails ) && in_array( $cart['email'], (array) $mails[0]['to'], true ), 'Hatırlatma gitmedi.', [ $status, $told, count( $mails ) ] );
}
wp_set_current_user( 0 );
$expect( 401 === $call( 'GET', 'carts' )[0] && 401 === $call( 'POST', "carts/$left/remove" )[0], 'Ziyaretçiye açık.' );
wp_set_current_user( $owner->ID );
$expect( 200 === $call( 'POST', "carts/$left/remove" )[0] && 404 === $call( 'GET', "carts/$left" )[0] && 404 === $call( 'POST', "carts/$left/remove" )[0], 'Sepet silinmedi.' );

foreach ( $ids as $id ) { $GLOBALS['wpdb']->delete( $table, [ 'id' => $id ] ); }
$order->delete( true );
$product->delete( true );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
remove_filter( 'pre_wp_mail', $catch, 10 );
WP_CLI::success( "Sepet kabulü geçti ($checked kontrol, hatırlatma " . ( $cart['ask'] && $post ? 'denendi' : 'bu sitede denenmedi: E-posta modülü kapalı' ) . ').' );
