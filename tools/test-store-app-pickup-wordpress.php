<?php
/**
 * P1-56: Mağazadan teslim. What the checkout offers, the steps of an order that is collected, who is told and what
 * stays when the module is off.
 *   wp eval-file tools/test-store-app-pickup-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppApi;
use Codela\Includes\StorePanel;
use Codela\Modules\StorePickup\Pickup;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Mağazadan teslim kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );
$names = [ 'codela_settings', 'codela_active_modules', 'codela_store_pickup_settings', 'codela_store_pickup_used', 'woocommerce_store_address', 'woocommerce_default_country' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
$made  = [];
register_shutdown_function( static function () use ( &$kept, &$made ): void {
	foreach ( $made as $one ) { $one->delete( true ); }
	foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
	\WC_Cache_Helper::get_transient_version( 'shipping', true );
} );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
$GLOBALS['wp_rest_server'] = null;
$mails = [];
add_filter( 'pre_wp_mail', static function ( $done, $mail ) use ( &$mails ) { $mails[] = $mail; return true; }, 99, 2 );
$call = static function ( string $method, string $path, array $body = [] ): array {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
\Codela\Core\ModuleRegistry::instance()->deactivate( 'store-pickup' );
delete_option( 'codela_store_pickup_settings' );
delete_option( 'codela_store_pickup_used' );
update_option( 'woocommerce_default_country', 'TR:TR34' );
update_option( 'woocommerce_store_address', 'Örnek Sk. 3' );

/* The owner's page. */
wp_set_current_user( 0 );
$expect( 401 === $call( 'POST', 'shipping/pickup', [ 'on' => true, 'address' => 'x' ] )[0], 'Ziyaretçi açabildi.' );
wp_set_current_user( $owner->ID );
$first = $call( 'GET', 'shipping' )[1]['pickup'];
$expect( false === $first['on'] && str_starts_with( $first['address'], 'Örnek Sk. 3' ) && str_ends_with( $first['address'], 'İstanbul' ), 'Mağazanın kendi adresi önerilmedi.', $first );
$expect( [ 400, 'pickup' ] === [ $call( 'POST', 'shipping/pickup', [ 'on' => true, 'address' => "  \n" ] )[0], $call( 'POST', 'shipping/pickup', [ 'on' => true ] )[1]['message'] ] && ! Pickup::on(), 'Adressiz açıldı.' );
$box = [ 'destination' => [ 'country' => 'TR', 'state' => 'TR34', 'postcode' => '34710', 'city' => 'Kadıköy' ], 'contents' => [] ];
$expect( ! has_filter( 'woocommerce_package_rates', [ Pickup::class, 'rates' ] ), 'Kapalıyken ödeme sayfasına karıştı.' );
$now = $call( 'POST', 'shipping/pickup', [ 'on' => true, 'address' => "Bağdat Cad. 12 <b>x</b>\nKadıköy", 'hours' => 'Hafta içi 10–18' ] );
$expect( 200 === $now[0] && [ 'on' => true, 'address' => "Bağdat Cad. 12 x\nKadıköy", 'hours' => 'Hafta içi 10–18' ] === $now[1]['pickup'] && codela_is_module_active( 'shipping' ), 'Açılmadı.', $now );
$rows = array_column( $call( 'GET', 'modules' )[1]['rows'], null, 'slug' );
$expect( true === ( array_column( $rows['shipping']['kids'], 'on', 'slug' )['store-pickup'] ?? null ), 'Modüller sayfasında yok.' );

/* The checkout. */
Pickup::offer();
$post  = new WC_Shipping_Rate( 'flat_rate:1', 'Kargo', 79, [], 'flat_rate', 1 );
$rates = Pickup::rates( [ 'flat_rate:1' => $post ], $box );
$ours  = end( $rates );
$expect( [ 'flat_rate:1', 'local_pickup:codela' ] === array_keys( $rates ) && 0.0 === (float) $ours->get_cost() && 'local_pickup' === $ours->get_method_id(), 'Seçenek yanlış.', array_keys( $rates ) );
$expect( str_contains( Pickup::under_rate( 'Mağazadan', $ours ), 'Kadıköy · Hafta içi 10–18' ) && 'Kargo' === Pickup::under_rate( 'Kargo', $post ), 'Yeri ödeme sayfasında yazmıyor.' );
$expect( 1 === count( Pickup::rates( [ 'local_pickup:7' => new WC_Shipping_Rate( 'local_pickup:7', 'Elden', 0, [], 'local_pickup', 7 ) ], $box ) ), 'Mağazanın kendi elden teslimi varken ikinci kez eklendi.' );
$expect( 1 === count( Pickup::rates( [ 'flat_rate:1' => $post ], [ 'destination' => [ 'country' => 'DE' ] ] ) ), 'Yurt dışına önerildi.' );
$expect( [ 'local_pickup:codela' ] === array_keys( Pickup::rates( [], $box ) ), 'Kargosu olmayan mağazada önerilmedi.' );
WC()->initialize_session();
WC()->session->set( 'chosen_shipping_methods', [ 'flat_rate:1' ] );
$title = apply_filters( 'woocommerce_gateway_title', 'Kapıda ödeme', 'cod' );
WC()->session->set( 'chosen_shipping_methods', [ 'local_pickup:codela' ] );
$expect( 'Kapıda ödeme' === $title && 'Kapıda ödeme' !== apply_filters( 'woocommerce_gateway_title', $title, 'cod' ) && 'Havale' === apply_filters( 'woocommerce_gateway_title', 'Havale', 'bacs' ), 'Kapıda ödemenin adı yanlış.' );
WC()->session->set( 'chosen_shipping_methods', null );

/* An order that is collected. */
$cup = new WC_Product_Simple();
$cup->set_props( [ 'name' => 'Teslim kupası', 'regular_price' => '100', 'status' => 'publish', 'manage_stock' => true, 'stock_quantity' => 9 ] );
$cup->save();
$made[] = $cup;
$order  = static function ( string $method, string $rate = 'local_pickup', array $meta = [] ) use ( $cup, &$made ): WC_Order {
	$order = wc_create_order();
	$order->add_product( $cup, 1 );
	$line = new WC_Order_Item_Shipping();
	$line->set_props( [ 'method_title' => 'x', 'method_id' => $rate, 'total' => 0 ] );
	foreach ( $meta as $key => $value ) { $line->add_meta_data( $key, $value ); }
	$order->add_item( $line );
	$order->set_address( [ 'first_name' => 'Ela', 'last_name' => 'Kaya', 'email' => 'ela@example.com', 'phone' => '05321112233', 'address_1' => 'Moda Cad. 1', 'city' => 'Kadıköy', 'state' => 'TR34', 'country' => 'TR' ], 'billing' );
	$order->set_payment_method( WC()->payment_gateways()->payment_gateways()[ $method ] );
	$order->calculate_totals();
	$order->set_status( 'processing' );
	$order->save();
	return $made[] = $order;
};
$one  = $order( 'cod' );
$path = 'orders/' . $one->get_id();
$seen = $call( 'GET', $path )[1];
$expect( [ 'ready', 'call' ] === [ $seen['state'], $seen['next'] ] && "Bağdat Cad. 12 x\nKadıköy" === $seen['pickup']['address'], 'Hazırlanacak sipariş yanlış.', [ $seen['state'], $seen['next'], $seen['pickup'] ] );
$expect( 409 === $call( 'POST', $path, [ 'do' => 'ship', 'from' => 'processing' ] )[0], 'Kargoya verilebildi.' );
$mails = [];
$seen  = $call( 'POST', $path, [ 'do' => 'call', 'from' => 'processing' ] );
$expect( 200 === $seen[0] && [ 'pickup', 'finish', true ] === [ $seen[1]['state'], $seen[1]['next'], $seen[1]['canCancel'] ], 'Hazır denemedi.', $seen );
$mail = array_values( array_filter( $mails, static fn( $mail ) => 'ela@example.com' === $mail['to'] ) );
$expect( 1 === count( $mail ) && str_contains( $mail[0]['message'], 'Bağdat Cad. 12 x' ) && str_contains( $mail[0]['message'], 'Hafta içi 10–18' ), 'Müşteriye bir kez ve adresle yazılmadı.', array_column( $mails, 'to' ) );
$expect( 409 === $call( 'POST', $path, [ 'do' => 'call', 'from' => 'processing' ] )[0], 'İkinci kez haber gitti.' );
$expect( in_array( $one->get_id(), array_column( $call( 'GET', 'orders', [ 'filter' => 'pickup' ] )[1]['rows'], 'id' ), true ) && ! in_array( $one->get_id(), array_column( $call( 'GET', 'orders', [ 'filter' => 'ready' ] )[1]['rows'], 'id' ), true ), 'Listede yanlış yerde.' );
$expect( in_array( Pickup::STATUS, StoreAppApi::paid_statuses(), true ), 'Bekleyen sipariş satıştan sayılmıyor.' );
ob_start();
Pickup::on_order_page( wc_get_order( $one->get_id() ) );
$expect( str_contains( ob_get_clean(), 'Kadıköy' ), 'Müşterinin sipariş sayfasında yer yok.' );
$seen = $call( 'POST', $path, [ 'do' => 'finish', 'from' => Pickup::STATUS ] );
$expect( 200 === $seen[0] && 'completed' === wc_get_order( $one->get_id() )->get_status() && 0 < $seen[1]['paidAt'], 'Teslim edilemedi.', $seen );
ob_start();
Pickup::on_order_page( wc_get_order( $one->get_id() ) );
$expect( '' === ob_get_clean(), 'Biten siparişte hâlâ bekliyor yazıyor.' );

/* Cash words, one process, two orders. */
$cash = WC()->payment_gateways()->payment_gateways()['cod'];
Pickup::pay_there_later( $order( 'cod' ) );
$there = $cash->instructions;
Pickup::pay_there_later( $order( 'cod', 'flat_rate' ) );
$expect( $there !== $cash->instructions && $cash->instructions === (string) $cash->get_option( 'instructions' ), 'Kargolu siparişe mağazada ödeme yazıldı.' );

/* A shop with WooCommerce's own pickup, and the module off. */
$expect( 200 === $call( 'POST', 'shipping/pickup', [ 'on' => false ] )[0] && ! Pickup::on() && 'Hafta içi 10–18' === Pickup::place()['hours'], 'Kapanmadı ya da adres unutuldu.' );
$two  = $order( 'bacs', 'pickup_location', [ 'pickup_location' => 'Depo', 'pickup_address' => 'Sanayi Cad. 4', 'pickup_details' => 'Cumartesi' ] );
$seen = $call( 'GET', 'orders/' . $two->get_id() )[1];
$expect( 'call' === $seen['next'] && [ 'address' => "Depo\nSanayi Cad. 4", 'hours' => 'Cumartesi' ] === $seen['pickup'], 'WooCommerce’in kendi teslim noktası tanınmadı.', $seen['pickup'] );
$expect( 200 === $call( 'POST', 'orders/' . $two->get_id(), [ 'do' => 'call', 'from' => 'processing' ] )[0] && isset( wc_get_order_statuses()[ 'wc-' . Pickup::STATUS ] ), 'Modül kapalıyken yarım kalan sipariş ilerlemedi.' );
$mixed = $order( 'bacs' );
$line  = new WC_Order_Item_Shipping();
$line->set_props( [ 'method_title' => 'Kargo', 'method_id' => 'flat_rate', 'total' => 0 ] );
$mixed->add_item( $line );
$mixed->save();
$expect( 'ship' === $call( 'GET', 'orders/' . $mixed->get_id() )[1]['next'], 'Bir parçası kargolanacak sipariş teslim sayıldı.' );
WP_CLI::success( "Mağazadan teslim kabulü geçti ($checked kontrol)." );
