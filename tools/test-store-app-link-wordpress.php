<?php
/**
 * P1-25 acceptance on a real WordPress with a running web server: Ödeme linki.
 *   wp eval-file tools/test-store-app-link-wordpress.php <owner-login>
 *
 * Opens the links the way a customer's phone does and looks into the basket that comes out.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppLink;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Ödeme linki kabulü: ' . $message . ( null === $seen ? '' : ' — ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );
$kept = [ 'codela_settings' => get_option( 'codela_settings' ), 'woocommerce_coming_soon' => get_option( 'woocommerce_coming_soon', null ) ];
$app  = static fn( int $on ) => update_option( 'codela_settings', [ StoreApp::SETTING => $on ] + (array) $kept['codela_settings'] );
$app( 1 );
update_option( 'woocommerce_coming_soon', 'no' );
$GLOBALS['wp_rest_server'] = null;

foreach ( [ '24' => [ 24 => 1 ], '24x3-7' => [ 24 => 3, 7 => 1 ], '5x0' => [ 5 => 1 ], '' => [], 'x2' => [], '24x' => [], '24-' => [], '-24' => [], '24x1000' => [], '24;7' => [], "24\n" => [], '24 or 1=1' => [] ] as $text => $lines ) {
	$expect( $lines === StoreAppLink::read( (string) $text ), 'Link yanlış okundu: ' . $text, StoreAppLink::read( (string) $text ) );
}
$expect( 20 === count( StoreAppLink::read( implode( '-', range( 1, 60 ) ) ) ), 'Link sınırsız ürün taşıyor.' );

$make = static function ( string $name, array $more = [] ) {
	$product = new WC_Product_Simple();
	$product->set_props( $more + [ 'name' => $name, 'regular_price' => '120', 'manage_stock' => true, 'stock_quantity' => 5, 'status' => 'publish' ] );
	$product->save();
	return $product;
};
$cup    = $make( 'Link & kupa' );
$gone   = $make( 'Link tükendi', [ 'stock_quantity' => 0 ] );
$draft  = $make( 'Link taslak', [ 'status' => 'draft' ] );
$shirt  = new WC_Product_Variable();
$colour = new WC_Product_Attribute();
$colour->set_name( 'Beden' );
$colour->set_options( [ 'S', 'M' ] );
$colour->set_visible( true );
$colour->set_variation( true );
$shirt->set_props( [ 'name' => 'Link gömlek', 'status' => 'publish', 'attributes' => [ $colour ] ] );
$shirt->save();
$sizes = [];
foreach ( [ 'S' => 'S', 'any' => '' ] as $key => $size ) {
	$option = new WC_Product_Variation();
	$option->set_props( [ 'parent_id' => $shirt->get_id(), 'attributes' => [ 'beden' => $size ], 'regular_price' => '300', 'status' => 'publish' ] );
	$option->save();
	$sizes[ $key ] = $option->get_id();
}
WC_Product_Variable::sync( $shirt->get_id() );

// The panel's list: only what a basket will take, and only for the shop.
$call = static function ( array $query ) {
	$request = new WP_REST_Request( 'GET', '/codela/v1/panel/link/products' );
	$request->set_query_params( $query );
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
wp_set_current_user( 0 );
$expect( 401 === $call( [] )[0], 'Liste ziyaretçiye açık.' );
wp_set_current_user( $owner->ID );
$rows = array_column( $call( [ 'search' => 'Link' ] )[1]['rows'], null, 'id' );
$expect( isset( $rows[ $cup->get_id() ], $rows[ $shirt->get_id() ] ) && ! isset( $rows[ $gone->get_id() ] ) && ! isset( $rows[ $draft->get_id() ] ), 'Satılamayan ürün listede.', array_keys( $rows ) );
$expect( 'Link & kupa' === $rows[ $cup->get_id() ]['name'] && 5 === $rows[ $cup->get_id() ]['most'] && [ $sizes['S'] ] === array_column( $rows[ $shirt->get_id() ]['options'], 'id' ) && 'S' === $rows[ $shirt->get_id() ]['options'][0]['name'], 'Ürün ya da seçenek yanlış.', $rows );
$expect( [] === $call( [ 'search' => 'bulunmayan-' . wp_rand() ] )[1]['rows'], 'Arama her şeyi buluyor.' );

// The customer's phone.
$jar   = [];
$visit = static function ( string $query, array $more = [] ) use ( &$jar ) {
	$answer = wp_remote_request( home_url( '/?' . $query ), $more + [ 'redirection' => 0, 'cookies' => $jar, 'timeout' => 30, 'user-agent' => 'Mozilla/5.0 (iPhone) Mobile Safari' ] );
	if ( is_wp_error( $answer ) ) { WP_CLI::error( 'Site cevap vermedi: ' . $answer->get_error_message() ); }
	foreach ( wp_remote_retrieve_cookies( $answer ) as $cookie ) { $jar[ $cookie->name ] = $cookie; }
	return [ wp_remote_retrieve_response_code( $answer ), (string) wp_remote_retrieve_header( $answer, 'location' ), (string) wp_remote_retrieve_header( $answer, 'cache-control' ) ];
};
$basket = static function () use ( &$jar ) {
	$cart = json_decode( wp_remote_retrieve_body( wp_remote_get( home_url( '/?rest_route=/wc/store/v1/cart' ), [ 'cookies' => $jar, 'timeout' => 30 ] ) ), true );
	return array_column( $cart['items'] ?? [], 'quantity', 'id' );
};
$checkout = strtok( wc_get_checkout_url(), '?' );
$link     = StoreAppLink::KEY . '=' . $cup->get_id() . 'x2-' . $sizes['S'];
foreach ( [ 1, 2 ] as $time ) {
	[ $status, $to, $cache ] = $visit( $link );
	$expect( 302 === $status && str_starts_with( $to, $checkout ) && str_contains( $to, 'utm_source=odeme-linki' ) && str_contains( $cache, 'no-' ), 'Link ödemeye götürmedi.', [ $status, $to, $cache ] );
	$expect( [ $cup->get_id() => 2, $sizes['S'] => 1 ] == $basket(), 'Sepet yanlış (' . $time . '. açılış).', $basket() );
}
[ , $to ] = $visit( StoreAppLink::KEY . '=' . $cup->get_id() . 'x9' );
$expect( $to === wc_get_cart_url() && [ $cup->get_id() => 5 ] == $basket(), 'Stoktan fazlası söylenmeden eklendi.', [ $to, $basket() ] );
[ , $to ] = $visit( StoreAppLink::KEY . '=' . $cup->get_id() . '-' . $draft->get_id() . '-' . $gone->get_id() . '-' . $sizes['any'] );
$expect( $to === wc_get_cart_url() && [ $cup->get_id() => 1 ] == $basket(), 'Satılmayan ürün sepete girdi.', [ $to, $basket() ] );
[ , $to ] = $visit( StoreAppLink::KEY . '=' . $gone->get_id() );
$expect( $to === $gone->get_permalink() && [] === $basket(), 'Tükenen ürünün linki yanlış yere gitti.', $to );
[ , $to ] = $visit( StoreAppLink::KEY . '=' . $draft->get_id() );
$expect( ! str_contains( $to, (string) $draft->get_id() ) && ! str_contains( $to, 'taslak' ), 'Taslak ürünün adresi göründü.', $to );
$visit( $link );
$before = $basket();
$expect( 302 !== $visit( StoreAppLink::KEY . '=abc' )[0] && $before === $basket(), 'Bozuk link sepeti değiştirdi.' );
[ $status, $to ] = $visit( $link, [ 'user-agent' => 'WhatsApp/2.23.20.0', 'cookies' => [] ] );
$expect( 302 === $status && $to === $cup->get_permalink(), 'Sohbet önizlemesi ürünü göstermiyor.', $to );
update_option( 'woocommerce_coming_soon', 'yes' );
$expect( ! StorePanel::coming_soon_supported() || 302 !== $visit( $link )[0], 'Kapalı mağazanın linki çalışıyor.' );
update_option( 'woocommerce_coming_soon', 'no' );
$app( 0 );
$expect( 302 !== $visit( $link )[0], 'Uygulama kapalıyken link çalışıyor.' );
$app( 1 );

// An order that still waits for its card payment can be sent as a link too; one that waits for a transfer cannot.
$order = wc_create_order();
$order->add_product( $cup, 1 );
$order->calculate_totals();
$order->update_status( 'pending' );
$one = static fn() => rest_do_request( new WP_REST_Request( 'GET', '/codela/v1/panel/orders/' . $order->get_id() ) )->get_data()['payUrl'];
$expect( $one() === $order->get_checkout_payment_url(), 'Bekleyen siparişin ödeme linki yok.' );
$order->update_status( 'processing' );
$expect( '' === $one(), 'Ödenmiş siparişin ödeme linki var.' );

$order->delete( true );
foreach ( [ $cup, $gone, $draft, $shirt ] as $product ) { $product->delete( true ); }
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
WP_CLI::success( "Ödeme linki: $checked kontrol." );
