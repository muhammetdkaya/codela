<?php
/** P1-88. Only on the disposable WP acceptance shop. No live delivery. */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppTune;
use Codela\Modules\Webhooks\CanvasDispatcher;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$expect = static function ( $ok, $why ) { if ( ! $ok ) { WP_CLI::error( $why ); } };
$keys = [ 'codela_active_modules', 'codela_settings', 'codela_canvas_state', 'codela_canvas_state_version', 'codela_helpdesk_settings', 'codela_disabled_modules' ];
$kept = array_combine( $keys, array_map( static fn( $key ) => get_option( $key, null ), $keys ) );
register_shutdown_function( static function () use ( $kept ) {
	foreach ( $kept as $key => $value ) { null === $value ? delete_option( $key ) : update_option( $key, $value ); }
} );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'codela_active_modules', [ 'helpdesk', 'notifications', 'email' ] );
Codela\Core\ModuleRegistry::instance()->flush();
$GLOBALS['wp_rest_server'] = null;
$call = static function ( $body = [] ) {
	$r = new WP_REST_Request( $body ? 'POST' : 'GET', '/codela/v1/panel/settings/automations' );
	foreach ( $body as $k => $v ) { $r->set_param( $k, $v ); }
	return rest_do_request( $r );
};
wp_set_current_user( 0 );
$expect( 200 !== $call()->get_status(), 'Ziyaretçi otomasyon okudu.' );
wp_set_current_user( get_user_by( 'login', $args[0] )->ID );
$expect( 200 === $call()->get_status(), 'Kanvas kapalıyken otomasyonlar açılmadı.' );
$box = StoreAppTune::module( 'webhooks' );
$state = $box->get_runtime_canvas_seed();
$root = static fn( $event ) => array_values( array_filter( $state['nodes'], static fn( $n ) => ( $n['event'] ?? '' ) === $event ) )[0]['id'];
$unknown = [ 'type' => 'future', 'id' => 'future', 'secret' => 'do-not-return', 'enabled' => 1 ];
$state['nodes'][] = $unknown;
$state['edges'][] = [ 'from' => $root( 'stock.low' ), 'to' => 'future', 'id' => 'future-edge' ];
update_option( 'codela_canvas_state', wp_json_encode( $state ), false );
$page = $call()->get_data();
$expect( ! str_contains( wp_json_encode( $page ), 'do-not-return' ) && $page['flows']['azaldi']['locked'], 'Özel düğümün verisi açıldı.' );
$write = static fn( $key, $op, $extra = [] ) => $call( [ 'key' => $key, 'op' => $op, 'revision' => $call()->get_data()['revision'] ] + $extra );
$expect( 409 === $write( 'azaldi', 'add', [ 'kind' => 'bekle' ] )->get_status(), 'Dallı akış değişti.' );
$before = (bool) StoreAppTune::module( 'helpdesk' )->get_settings()['notify_admin_email'];
$expect( 200 === $write( 'mesaj', 'channel', [ 'way' => 'email', 'on' => ! $before ] )->get_status(), 'E-posta değişmedi.' );
$expect( ! codela_is_module_active( 'webhooks' ) && $before !== (bool) StoreAppTune::module( 'helpdesk' )->get_settings()['notify_admin_email'], 'Mesajın asıl kaydı değişmedi.' );
$expect( 200 === $write( 'teklif', 'new' )->get_status() && codela_is_module_active( 'webhooks' ), 'Yeni otomasyon açılmadı.' );
$add = [ 'kind' => 'sana' ];
$old = $call()->get_data()['revision'];
$expect( 200 === $write( 'teklif', 'add', $add )->get_status(), 'Adım eklenmedi.' );
$expect( 409 === $call( [ 'key' => 'teklif', 'op' => 'add', 'revision' => $old ] + $add )->get_status(), 'Eski kayıt tekrar yazıldı.' );
$expect( 409 === $write( 'teklif', 'add', $add )->get_status(), 'Aynı adım iki kez eklendi.' );
$read = static fn() => json_decode( get_option( 'codela_canvas_state' ), true );
$expect( in_array( $unknown, $read()['nodes'], true ), 'Tanınmayan düğüm kayboldu.' );
// Count the real dispatcher's targets at the delivery boundary. No channel is contacted.
require_once CODELA_PLUGIN_DIR . 'modules/webhooks/includes/class-canvas-dispatcher.php';
$dispatch = static function () use ( $read ) {
	$sent = [];
	CanvasDispatcher::dispatch( $read(), 'quote.created', [ 'email' => 'ornek@example.test' ],
		static function ( $node ) use ( &$sent ) { $sent[] = $node['channel']; },
		static function () { WP_CLI::error( 'Beklenmeyen dış istek.' ); },
		static fn( $event, $data ) => $data
	);
	return $sent;
};
$step = $call()->get_data()['flows']['teklif']['steps'][0]['id'];
$expect( ! $dispatch(), 'Yazısız taslak gönderime girdi.' );
$expect( 200 === $write( 'teklif', 'text', [ 'step' => $step, 'text' => 'Yeni teklif istendi.' ] )->get_status(), 'Yazı kaydedilmedi.' );
$expect( 200 === $write( 'teklif', 'channel', [ 'step' => $step, 'way' => 'email', 'on' => true ] )->get_status(), 'Kanal açılamadı.' );
$expect( [ 'email' ] === $dispatch(), 'Gönderim tek değil.' );
$expect( 409 === $write( 'teklif', 'add', $add )->get_status() && [ 'email' ] === $dispatch(), 'Adım kopyalandı.' );
$canvas = $read();
foreach ( $canvas['nodes'] as &$n ) {
	if ( ( $n['message'] ?? '' ) === 'Yeni teklif istendi.' ) { $n['message'] = 'Kanvasta değişti'; }
}
unset( $n );
$expect( count( array_filter( $canvas['nodes'], static fn( $node ) => ( $node['message'] ?? '' ) === 'Kanvasta değişti' ) ) === 3, 'Kanvasın üç kanalı aynı adıma bağlanmadı.' );
// Use the canvas writer on a graph with its supported node types. The unknown extension was already checked above.
$canvas['nodes'] = array_values( array_filter( $canvas['nodes'], static fn( $node ) => 'future' !== $node['id'] ) );
$canvas['edges'] = array_values( array_filter( $canvas['edges'], static fn( $edge ) => 'future' !== $edge['to'] ) );
$box->save_canvas_state( $canvas );
$expect( 'Kanvasta değişti' === $call()->get_data()['flows']['teklif']['steps'][0]['text'], 'Kanvas değişikliği okunmadı.' );
$expect( 200 === $write( 'teklif', 'power', [ 'on' => false ] )->get_status() && [] === $dispatch(), 'Kapalıyken gönderildi.' );
WP_CLI::success( 'Otomasyonlar, yetki ve tek kayıt kabulü geçti.' );
