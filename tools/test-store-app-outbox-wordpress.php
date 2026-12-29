<?php
/** P1-89. Only on the disposable WP acceptance shop. No live delivery. */
use Codela\Includes\StoreApp;
use Codela\Modules\Notifications\Module as Delivery;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$expect = static function ( $ok, $why ) { if ( ! $ok ) { WP_CLI::error( $why ); } };
$keys = [ 'codela_active_modules', 'codela_settings', 'codela_canvas_state', 'codela_canvas_state_version', 'codela_helpdesk_settings', 'codela_disabled_modules' ];
$kept = array_combine( $keys, array_map( static fn( $key ) => get_option( $key, null ), $keys ) );
register_shutdown_function( static function () use ( $kept ) {
	foreach ( $kept as $key => $value ) { null === $value ? delete_option( $key ) : update_option( $key, $value ); }
} );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'codela_active_modules', [ 'finance', 'quote-pdf', 'notifications', 'email' ] );
Codela\Core\ModuleRegistry::instance()->flush();
$GLOBALS['wp_rest_server'] = null;
$call = static function ( $path, $params = null ) {
	$r = new WP_REST_Request( null === $params ? 'GET' : 'POST', '/codela/v1/panel/' . $path );
	foreach ( (array) $params as $k => $v ) { $r->set_param( $k, $v ); }
	return rest_do_request( $r );
};
wp_set_current_user( get_user_by( 'login', $args[0] )->ID );
$expect( 200 === $call( 'quotes' )->get_status() && 200 === $call( 'outbox' )->get_status(), 'Listeler açılmadı.' );
// The recipe can start with email off. Attach the real module for this CLI process only.
if ( ! codela_suite()->get_module( 'email' ) ) {
	$modules = new ReflectionProperty( codela_suite(), 'modules' );
	if ( PHP_VERSION_ID < 80100 ) { $modules->setAccessible( true ); }
	$modules->setValue( codela_suite(), [ 'email' => Codela\Includes\StoreAppTune::module( 'email' ) ] + $modules->getValue( codela_suite() ) );
}
$attempts = [];
$works = true;
add_filter( 'pre_wp_mail', static function ( $result, $args ) use ( &$works, &$attempts ) {
	$attempts[] = $args;
	return $works;
}, PHP_INT_MAX, 2 );
$id = wp_insert_post( [ 'post_type' => 'codela_quote', 'post_status' => 'publish', 'post_title' => 'Deneme' ] );
register_shutdown_function( static fn() => wp_delete_post( $id, true ) );
update_post_meta( $id, '_quote_status', 'new' );
update_post_meta( $id, '_quote_key', wp_generate_password( 16, false ) );
update_post_meta( $id, '_quote_items', [ [ 'name' => 'Bardak', 'qty' => 2 ] ] );
$path = 'quotes/' . $id;
$before = $call( 'counts' )->get_data()['queues']['quote'];
$price = [ 'price' => '150' . wc_get_price_decimal_separator() . '50' ];
$expect( 400 === $call( $path, [ 'price' => '-1' ] )->get_status(), 'Eksi fiyat.' );
$expect( 200 === $call( $path, $price )->get_status() && 409 === $call( $path, $price )->get_status(), 'İkinci teklif.' );
$expect( count( $attempts ) === 1 && str_contains( $attempts[0]['message'], 'codela_quote_pdf' ) && 150.5 === (float) get_post_meta( $id, '_quote_total', true ), 'Fiyat veya dosya.' );
$expect( $before - 1 === $call( 'counts' )->get_data()['queues']['quote'], 'Teklif sayısı.' );
$pending = $call( 'counts' )->get_data()['queues']['kalan'];
$works = false;
$event = wp_generate_uuid4();
$to = $event . '@example.org';
// A first failure can also create the encryption key. Any option insert changes wpdb's last insert ID.
$first = static function ( $value ) { global $wpdb; $wpdb->insert_id = 0; return $value; };
add_filter( 'option_codela_encryption_key', $first );
$expect( true !== Delivery::notify( [ 'channel' => 'email', 'message' => 'Test', 'subject' => 'Test', 'event_id' => $event, 'to' => $to ] ), 'Gönderim durmadı.' );
remove_filter( 'option_codela_encryption_key', $first );
global $wpdb;
$table = Delivery::log_table_name();
register_shutdown_function( static fn() => $wpdb->delete( $table, [ 'event_id' => $event ] ) );
$log = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE event_id = %s", $event ) );
$failed = $call( 'outbox' )->get_data();
$expect( $log > 0, 'Başarısız gönderim kaydı yok.' );
$expect( ! str_contains( wp_json_encode( $failed ), $to ), 'Adres listeye sızdı.' );
$expect( ! empty( array_column( $failed['rows'], 'retry', 'id' )[ $log ] ), 'Başarısız gönderim yeniden denenemiyor.' );
$expect( $pending + 1 === $call( 'counts' )->get_data()['queues']['kalan'], 'Gitmeyen sayısı.' );
$works = true;
$expect( 200 === $call( "outbox/$log", [] )->get_status() && 409 === $call( "outbox/$log", [] )->get_status() && count( $attempts ) === 3, 'Tekrar gönderim sayısı.' );
$expect( 409 === $call( 'outbox/' . $call( 'outbox' )->get_data()['rows'][0]['id'], [] )->get_status() && count( $attempts ) === 3, 'Başarılı mesaj yeniden gitti.' );
$expect( $pending === $call( 'counts' )->get_data()['queues']['kalan'], 'Çözülen mesaj hâlâ bekliyor.' );
WP_CLI::success( 'Tek fiyat, tek yeniden gönderim, maskeli liste.' );
