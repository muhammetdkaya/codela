<?php
/**
 * P1-65 acceptance on a real WordPress: looking into a doubtful order, and the facts behind an answer, in the store app.
 *   wp eval-file tools/test-store-app-guard-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;
use Codela\Modules\Fraud\Module as Guard;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'İnceleme kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules', 'codela_fraud_settings' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
$turn = static function ( array $more, array $less = [] ) use ( $kept ): void {
	update_option( 'codela_active_modules', array_values( array_diff( array_unique( array_merge( (array) $kept['codela_active_modules'], $more ) ), $less ) ) );
	Codela\Core\ModuleRegistry::instance()->flush();
};
$turn( [ 'fraud', 'helpdesk', 'shipping', 'cargo-tracking' ] );
foreach ( [ 'fraud', 'helpdesk', 'shipping/cargo-tracking' ] as $folder ) { require_once CODELA_PLUGIN_DIR . "modules/$folder/class-module.php"; }
if ( ! post_type_exists( 'codela_ticket' ) ) { register_post_type( 'codela_ticket' ); }
$GLOBALS['wp_rest_server'] = null;
$quiet = static fn() => true;
add_filter( 'pre_wp_mail', $quiet );
wp_set_current_user( $owner->ID );
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$line = static fn( string $kind ): array => array_values( array_filter( $call( 'GET', 'home' )[1]['jobs'], static fn( $job ) => $kind === $job['kind'] ) )[0] ?? [];

$product = new WC_Product_Simple();
$product->set_props( [ 'name' => 'İnceleme kâsesi', 'regular_price' => '6200' ] );
$product->save();
$orders = [];
$order  = static function ( string $status, string $email, string $to = 'TR34' ) use ( &$orders, $product ): WC_Order {
	$order = wc_create_order();
	$order->set_address( [ 'first_name' => 'Kaan', 'last_name' => 'Deneme', 'email' => $email, 'phone' => '05321234567', 'country' => 'TR', 'state' => 'TR06', 'city' => 'Çankaya', 'address_1' => 'Deneme Sok. 1' ], 'billing' );
	$order->set_address( [ 'first_name' => 'Kaan', 'last_name' => 'Deneme', 'country' => 'TR', 'state' => $to, 'city' => 'Şişli', 'address_1' => 'Deneme Cad. 2' ], 'shipping' );
	$order->add_product( $product, 1 );
	$order->set_payment_method( 'bacs' );
	$order->calculate_totals();
	$order->update_status( $status );
	$orders[] = $order->get_id();
	return wc_get_order( $order->get_id() );
};

/* ------------------------------------------------ The module stops it, the page says why */
$before = [ $line( 'guard' )['count'] ?? 0, $line( 'ready' )['count'] ?? 0 ];
$module = new Guard( function_exists( 'codela_suite' ) ? codela_suite() : null );
update_option( 'codela_fraud_settings', [ 'enabled' => 1, 'max_amount_enabled' => 1, 'max_amount' => 5000, 'max_amount_score' => 40, 'review_threshold' => 40, 'block_threshold' => 80 ] );
$bad = $order( 'pending', 'inceleme-deneme@example.com' );
$module->score_new_order( $bad );
$bad = wc_get_order( $bad->get_id() );
$expect( 'review' === $bad->get_meta( Guard::META_RISK_STATUS ), 'Kural siparişi durdurmadı.', $bad->get_meta( Guard::META_RISK_FLAGS ) );
$bad->update_status( 'processing' );
$id   = $bad->get_id();
$data = $call( 'GET', "orders/$id" )[1];
$expect( [ 'review', 'review' ] === [ $data['state'], $data['next'] ] && [ 'max_amount', 'first', 'apart' ] === array_column( $data['guard'], 'kind' ) && 5000.0 === $data['guard'][0]['limit'] && 'Ankara' === $data['guard'][2]['from'] && 'İstanbul' === $data['guard'][2]['to'], 'İncelemenin nedenleri yanlış.', $data['guard'] );
$expect( [] === $data['left'] && 409 === $call( 'POST', "orders/$id", [ 'do' => 'ship', 'from' => 'processing', 'carrier' => '', 'tracking' => '' ] )[0] && 409 === $call( 'POST', "orders/$id", [ 'do' => 'part', 'from' => 'processing', 'items' => [], 'sent' => 0 ] )[0], 'İncelemedeki sipariş kargoya verilebildi.' );
$job = $line( 'guard' );
$expect( $before[0] + 1 === $job['count'] && ( $line( 'ready' )['count'] ?? 0 ) === $before[1], 'Panelde inceleme işi yanlış.', [ $job, $line( 'ready' ), $before ] );

/* ------------------------------------------------ The answer */
$expect( 409 === $call( 'POST', "orders/$id", [ 'do' => 'review', 'from' => 'on-hold' ] )[0], 'Eski ekrandan karar verildi.' );
[ $status, $data ] = $call( 'POST', "orders/$id", [ 'do' => 'review', 'from' => 'processing' ] );
$expect( 200 === $status && 'ready' === $data['state'] && 'ship' === $data['next'] && null === $data['guard'] && 'clean' === wc_get_order( $id )->get_meta( Guard::META_RISK_STATUS ), 'Temiz denen sipariş ilerlemedi.', $data );
$expect( (bool) preg_grep( '/Sipariş koruması|Order protection/u', array_column( $data['history'], 'text' ) ), 'Karar geçmişe yazılmadı.', $data['history'] );
$expect( 409 === $call( 'POST', "orders/$id", [ 'do' => 'review', 'from' => 'processing' ] )[0], 'Aynı karar iki kez verildi.' );

/* ------------------------------------------------ Stopped harder, an old sentence, and the module off */
$held = $order( 'on-hold', 'inceleme-deneme@example.com', 'TR06' );
$held->update_meta_data( Guard::META_RISK_STATUS, 'blocked' );
$held->update_meta_data( Guard::META_RISK_FLAGS, [ '<b>Eski</b> kayıt', [ 'key' => 'blacklisted', 'payload' => [ 'matches' => [ 'email' ] ] ] ] );
$held->save();
$data = $call( 'GET', 'orders/' . $held->get_id() )[1];
$expect( 'review' === $data['next'] && [ [ 'kind' => 'text', 'text' => 'Eski kayıt' ], [ 'kind' => 'blacklisted', 'on' => [ 'email' ] ] ] === $data['guard'] && true === $data['canCancel'], 'Durdurulan sipariş incelemede görünmüyor.', $data['guard'] );
$turn( [], [ 'fraud' ] );
$data = $call( 'GET', 'orders/' . $held->get_id() )[1];
$expect( 'confirm' === $data['next'] && null === $data['guard'] && ! $line( 'guard' ), 'Modül kapalıyken sipariş incelemede kaldı.', $data['next'] );
$turn( [ 'fraud', 'helpdesk', 'shipping', 'cargo-tracking' ] );

/* ------------------------------------------------ Behind an answer */
$buyer  = wp_insert_user( [ 'user_login' => 'inceleme-deneme', 'user_email' => 'inceleme-deneme@example.com', 'user_pass' => wp_generate_password(), 'display_name' => 'Kaan', 'role' => 'customer' ] );
$sent   = wc_get_order( $id );
$sent->set_customer_id( $buyer );
$sent->save();
$ticket = wp_insert_post( [ 'post_type' => 'codela_ticket', 'post_status' => 'publish', 'post_title' => 'Talep', 'post_author' => $buyer ] );
foreach ( [ '_ticket_order_id' => $id, '_ticket_status' => 'open', '_ticket_type' => 'shipping', '_ticket_last_update' => time() ] as $key => $value ) { update_post_meta( $ticket, $key, $value ); }
wp_insert_comment( [ 'comment_post_ID' => $ticket, 'comment_type' => 'wpc_ticket', 'comment_content' => 'Kargom nerede?', 'user_id' => $buyer, 'comment_approved' => 1 ] );
$data = $call( 'GET', "messages/$ticket" )[1]['order'];
$expect( [ 'ready', true, '', '' ] === [ $data['state'], $data['physical'], $data['carrier'], $data['tracking'] ], 'Mesajda siparişin durumu yok.', $data );
$carriers = \Codela\Modules\CargoTracking\Module::carriers();
$firm     = (string) array_key_first( $carriers );
$call( 'POST', "orders/$id", [ 'do' => 'ship', 'from' => 'processing', 'carrier' => $firm, 'tracking' => '123456789', 'notify' => false ] );
$data = $call( 'GET', "messages/$ticket" )[1]['order'];
$expect( [ 'ship', $carriers[ $firm ]['label'], '123456789' ] === [ $data['state'], $data['carrier'], $data['tracking'] ], 'Mesajda kargo bilgisi yok.', $data );
$call( 'POST', "messages/$ticket", [ 'text' => 'Yolda.' ] );
$expect( ! isset( $call( 'GET', "messages/$ticket" )[1]['order']['state'] ), 'Cevaplanan mesajda öneri bilgisi kaldı.' );

wp_delete_post( $ticket, true );
foreach ( $orders as $one ) { wc_get_order( $one )?->delete( true ); }
$product->delete( true );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $buyer );
remove_filter( 'pre_wp_mail', $quiet );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
WP_CLI::success( "İnceleme kabulü geçti: $checked denetim." );
