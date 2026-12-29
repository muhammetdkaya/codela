<?php
/**
 * P1-52 acceptance on a real WordPress: the modules that work through an outside firm.
 *   wp eval-file tools/test-store-app-connections-wordpress.php <owner-login>
 *
 * Nothing leaves the site: the firms are never asked here, their own tests do that.
 */
use Codela\Core\ModuleRegistry;
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppConnections;
use Codela\Includes\StoreAppRefund;
use Codela\Includes\StorePanel;
use Codela\Modules\CargoLabel\Geliver;
use Codela\Modules\Marketplaces\Markets;
use Codela\Modules\Measurement\Visits;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Bağlantı modülleri: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$slugs = [ 'cargo-label', 'marketplaces', 'e-invoice', 'measurement', 'sms' ];
$names = [ 'codela_settings', 'codela_active_modules', 'codela_geliver', 'codela_biller', 'codela_market_trendyol', 'codela_market_n11', 'codela_visit', 'codela_sms_netgsm', 'codela_connections_schema' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
$off   = static fn() => array_map( 'delete_option', array_diff( $names, [ 'codela_settings', 'codela_active_modules', 'codela_connections_schema' ] ) );
$plain = static fn() => update_option( 'codela_active_modules', array_values( array_diff( (array) $kept['codela_active_modules'], [ ...$slugs, 'shipping', 'finance', 'notifications' ] ) ) );
$on    = static fn( string $slug ): bool => ModuleRegistry::instance()->is_active( $slug );
$call  = static function ( string $method, string $path, array $set = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $set as $name => $value ) { $request->set_param( $name, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};

/* ------------------------------------------------------------ Where they live */

$all = ModuleRegistry::instance()->all();
foreach ( $slugs as $slug ) {
	$part = StoreAppConnections::part( $slug );
	$expect( isset( $all[ $slug ] ) && $part && class_exists( $part['class'] ) && is_file( $all[ $slug ]['base_dir'] . 'views/settings.php' ) && '' !== (string) $all[ $slug ]['page'], "Modül eksik: $slug" );
	foreach ( $part['scripts'] as $name ) { $expect( is_file( $all[ $slug ]['base_dir'] . "panel/$name.js" ) && isset( StoreApp::modules()[ "codela-panel/$name" ] ), "Panel parçası yok: $name" ); }
	foreach ( $part['firms']() as $id => $firm ) {
		foreach ( array_filter( [ $firm['connect'], $firm['remove'], ...array_column( $firm['settings'] ?? [], 'call' ) ] ) as $method ) { $expect( is_callable( [ $part['class'], $method ] ), "Bağlantının kapısı yok: $id → $method" ); }
	}
}
$expect( null === StoreAppConnections::part( 'helpdesk' ) && ! class_exists( 'Codela\Modules\EInvoice\Firms\Yok' ) && ! class_exists( 'Codela\Modules\Yok\Yok' ), 'Olmayan parça bulundu.' );

/* ------------------------------------------------------------ A firm opens its module */

$off();
$plain();
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
$row = static function ( string $slug ) use ( $call ): array { foreach ( $call( 'GET', 'modules' )[1]['rows'] as $one ) { foreach ( [ $one, ...$one['kids'] ] as $m ) { if ( $slug === $m['slug'] ) { return $m; } } } return []; };
$expect( false === $row( 'measurement' )['firm'] && ! $row( 'measurement' )['on'] && false === $row( 'cargo-label' )['firm'] && null === $row( 'helpdesk' )['firm'], 'Modüller sayfası firmayı söylemiyor.', $row( 'measurement' ) );
$got = $call( 'POST', 'links/visit/google', [ 'id' => 'G-AB12CD34EF' ] );
$expect( 200 === $got[0] && $on( 'measurement' ) && $row( 'measurement' )['firm'] && has_action( 'wp_enqueue_scripts', [ Visits::class, 'page' ] ), 'Bağlanınca modül açılmadı.', $got );
$expect( [] === $call( 'GET', 'links' )[1]['paused'], 'Çalışan bağlantı kapalı sayıldı.' );
$shut = $call( 'POST', 'modules/measurement', [ 'on' => false ] );
$expect( 200 === $shut[0] && [ 'measurement' ] === $call( 'GET', 'links' )[1]['paused'] && 'G-AB12CD34EF' === $call( 'GET', 'links' )[1]['visit']['google'], 'Kapatılan modülün bağlantısı kayboldu.', $shut );
$expect( 200 === $call( 'POST', 'modules/measurement', [ 'on' => true ] )[0] && $on( 'measurement' ), 'Modül yeniden açılmadı.' );
$call( 'POST', 'links/visit/meta', [ 'id' => '1234567890123456' ] );
$call( 'POST', 'links/visit/google/remove' );
$expect( $on( 'measurement' ), 'Bağlı firma dururken modül kapandı.' );
$call( 'POST', 'links/visit/meta/remove' );
$expect( ! $on( 'measurement' ), 'Son firma ayrılınca modül açık kaldı.' );

// A child of a module that is off opens the one above it too.
update_option( 'codela_geliver', [ 'key' => 'muhurlu', 'org' => 'x' ], false );
$expect( ! Geliver::on() && [ 'cargo-label' ] === $call( 'GET', 'links' )[1]['paused'], 'Kapalı modülün firması çalışıyor.' );
$wake = $call( 'POST', 'modules/cargo-label', [ 'on' => true ] );
$expect( 200 === $wake[0] && $on( 'shipping' ) && $on( 'cargo-label' ) && Geliver::on() && true === $wake[1]['flags']['geliver'], 'Üst modülü kapalı olan bağlantı uyanmadı.', $wake );
ModuleRegistry::instance()->deactivate( 'shipping' ); // Parent is paused from WordPress only.
$expect( ! Geliver::on() && ! StoreApp::boot_data()['geliver'], 'Kargo kapalıyken barkod çıkıyor.' );

/* ------------------------------------------------------------ What was written stays true */

$order = wc_create_order( [ 'status' => 'processing' ] );
$order->set_created_via( 'trendyol' );
$order->update_meta_data( '_codela_market_package', 'trendyol:1' );
$order->update_meta_data( '_codela_market', [ 'firm' => 'trendyol', 'state' => 'new', 'number' => '1' ] );
$order->set_total( '100' );
$order->set_date_paid( time() );
$order->save();
$plain();
$again = wc_get_order( $order->get_id() );
$expect( ! $on( 'marketplaces' ) && Markets::is( $again ) && ! StoreAppRefund::open( $again ), 'Modül kapalıyken pazaryeri siparişi sıradan sayıldı.', [ $on( 'marketplaces' ), Markets::is( $again ) ] );
$order->delete( true );
$GLOBALS['wp_rest_server'] = null;
$expect( 1 === count( preg_grep( '~/market/bill/~', array_keys( rest_get_server()->get_routes() ) ) ), 'Verilmiş faturanın linki modülle birlikte kapandı.' );

/* ------------------------------------------------------------ Without the store app */

$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0];
wp_set_current_user( $admin->ID );
update_option( 'codela_settings', [ StoreApp::SETTING => 0 ] + (array) $kept['codela_settings'] );
ModuleRegistry::instance()->activate( 'measurement' );
$sent = '';
$stop = static function ( $to ) use ( &$sent ) { $sent = $to; throw new RuntimeException( 'gitti' ); };
$form = static function ( array $post ) use ( &$sent, $stop ): string {
	$_POST = $_REQUEST = $post + [ '_wpnonce' => wp_create_nonce( 'codela_connection' ) ];
	add_filter( 'wp_redirect', $stop, 1 );
	try { StoreAppConnections::save(); } catch ( RuntimeException $gone ) {} finally { remove_filter( 'wp_redirect', $stop, 1 ); $_POST = $_REQUEST = []; }
	return (string) ( wp_parse_args( (string) wp_parse_url( $sent, PHP_URL_QUERY ) )['codela_link'] ?? '' );
};
$screen = static function ( string $slug ): string { ob_start(); StoreAppConnections::screen( $slug ); return ob_get_clean(); };
$expect( 'visit_google' === $form( [ 'module' => 'measurement', 'firm' => 'google', 'step' => 'connect', 'id' => 'yanlış' ] ) && '' === Visits::link()['google'], 'Yanlış numara WordPress ekranından kaydedildi.' );
$expect( 'ok' === $form( [ 'module' => 'measurement', 'firm' => 'google', 'step' => 'connect', 'id' => 'G-AB12CD34EF' ] ) && 'G-AB12CD34EF' === Visits::link()['google'], 'WordPress ekranından bağlanmadı.' );
$expect( 'ok' === $form( [ 'module' => 'measurement', 'firm' => 'google', 'step' => 'ads', 'value' => '1' ] ) && Visits::link()['ads'], 'WordPress ekranından ayar değişmedi.' );
$expect( 'ok' === $form( [ 'module' => 'measurement', 'firm' => 'google', 'step' => 'remove' ] ) && '' === Visits::link()['google'] && ! $on( 'measurement' ), 'WordPress ekranından ayrılınmadı.' );
foreach ( $slugs as $slug ) {
	$page = $screen( $slug );
	$expect( str_contains( $page, 'codela_connection' ) && ! str_contains( $page, 'muhurlu' ), "WordPress ekranı açılmıyor: $slug" );
}
update_option( 'codela_visit', [ 'google' => 'G-AB12CD34EF' ] );
$expect( str_contains( $screen( 'measurement' ), 'name="step" value="remove"' ), 'Bağlı firmada ayrılma düğmesi yok.' );

/* ------------------------------------------------------------ From before */

$plain();
delete_option( 'codela_connections_schema' );
update_option( 'codela_geliver', [ 'key' => 'muhurlu', 'org' => 'x' ], false );
StoreAppConnections::migrate();
$expect( $on( 'cargo-label' ) && $on( 'measurement' ) && ! $on( 'marketplaces' ) && ! $on( 'e-invoice' ), 'Önceden bağlanmış firmalar çalışmayı bıraktı.' );
ModuleRegistry::instance()->deactivate( 'measurement' );
StoreAppConnections::migrate();
$expect( ! $on( 'measurement' ), 'Kapatılan modül kendiliğinden yeniden açıldı.' );

foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
ModuleRegistry::instance()->flush();
wp_set_current_user( 0 );
WP_CLI::success( "Bağlantı modülleri doğru ($checked kontrol)" );
