<?php
/**
 * P1-38 acceptance on a real WordPress: Yeni sipariş in the store app.
 *   wp eval-file tools/test-store-app-new-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Yeni sipariş kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'woocommerce_calc_taxes', 'woocommerce_prices_include_tax', 'woocommerce_manage_stock' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'woocommerce_manage_stock', 'yes' );
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$mails = [];
$catch = static function ( $done, $mail ) use ( &$mails ) { $mails[] = $mail; return true; };
add_filter( 'pre_wp_mail', $catch, 10, 2 );

$rate    = WC_Tax::_insert_tax_rate( [ 'tax_rate_country' => 'TR', 'tax_rate_state' => '', 'tax_rate' => '20.0000', 'tax_rate_name' => 'KDV', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 1, 'tax_rate_class' => '' ] );
$product = new WC_Product_Simple();
$product->set_props( [ 'name' => 'Yeni & deneme', 'regular_price' => '149.90', 'manage_stock' => true, 'stock_quantity' => 500 ] );
$product->save();
$pid   = $product->get_id();
$shirt = new WC_Product_Variable();
$size  = new WC_Product_Attribute();
$size->set_name( 'Beden' );
$size->set_options( [ 'S', 'M' ] );
$size->set_variation( true );
$shirt->set_props( [ 'name' => 'Yeni gömlek', 'attributes' => [ $size ] ] );
$shirt->save();
$sizes = [];
foreach ( [ 'S' => 3, 'M' => 0 ] as $name => $stock ) {
	$one = new WC_Product_Variation();
	$one->set_props( [ 'parent_id' => $shirt->get_id(), 'attributes' => [ 'beden' => $name ], 'regular_price' => '250', 'manage_stock' => true, 'stock_quantity' => $stock ] );
	$one->save();
	$sizes[ $name ] = $one->get_id();
}
WC_Product_Variable::sync( $shirt->get_id() );
$stock  = static fn( int $id ): int => (int) wc_get_product( $id )->get_stock_quantity();
$orders = [];
$n      = 0;
$body   = static function ( array $change = [] ) use ( &$n, $pid ): array {
	return $change + [ 'key' => strtolower( wp_generate_password( 16, false ) ) . ++$n, 'lines' => [ $pid => 2 ], 'way' => 'ship', 'pay' => 'paid', 'fee' => '', 'discount' => '', 'name' => 'Ayşe Nur Deneme', 'phone' => '0532 000 00 00', 'email' => 'yeni-deneme@example.com', 'street' => 'Gül Sk. 4', 'city' => 'Kadıköy', 'state' => 'TR34' ];
};
$send = static function ( array $body ) use ( $call, &$orders ) { $answer = $call( 'POST', 'orders/new', $body ); if ( 200 === $answer[0] ) { $orders[ $answer[1]['id'] ] = 1; } return $answer; };

$form = $call( 'GET', 'orders/new' );
$expect( 200 === $form[0] && 81 === count( $form[1]['states'] ) && isset( $form[1]['shipping']['mode'] ), 'Form gelmedi.' );

foreach ( [ [ 'no', 'no' ], [ 'yes', 'yes' ], [ 'yes', 'no' ] ] as [ $tax, $inside ] ) {
	update_option( 'woocommerce_calc_taxes', $tax );
	update_option( 'woocommerce_prices_include_tax', $inside );
	$each   = round( (float) wc_get_price_including_tax( wc_get_product( $pid ) ), 2 );
	$before = $stock( $pid );

	// What the button said is what the order comes to: with delivery, with a discount, with both.
	foreach ( [ [ '', '', 0 ], [ '79,90', '', 79.9 ], [ '', '25', -25 ], [ '79,90', '33,33', 46.57 ] ] as [ $fee, $off, $more ] ) {
		$total = round( round( (float) wc_get_price_including_tax( wc_get_product( $pid ), [ 'qty' => 2 ] ), 2 ) + $more, 2 );
		[ $status, $data ] = $send( $body( [ 'fee' => $fee, 'discount' => $off, 'total' => $total ] ) );
		$expect( 200 === $status && abs( $data['total'] - $total ) < 0.005, "Sipariş düğmedeki tutarda değil ($tax/$inside, kargo $fee, indirim $off).", [ $status, $total, $data['total'] ?? $data ] );
	}
	$order = wc_get_order( $data['id'] );
	$expect( 'processing' === $order->get_status() && $order->get_date_paid() && 'Ödendi' === $order->get_payment_method_title() && $before - 8 === $stock( $pid ) && abs( $data['discount'] - 33.33 ) < 0.011 && 79.9 === round( $data['shipping'], 2 ), 'Ödenmiş siparişin kaydı yanlış.', [ $order->get_status(), $stock( $pid ), $data['discount'], $data['shipping'] ] );
	$expect( [ 'Ayşe Nur', 'Deneme', 'Gül Sk. 4', 'TR34', 'TR' ] === [ $order->get_shipping_first_name(), $order->get_shipping_last_name(), $order->get_billing_address_1(), $order->get_shipping_state(), $order->get_billing_country() ] && 'Yeni & deneme' === $data['items'][0]['name'], 'Alıcı yanlış yazıldı.' );
	$expect( ( 'no' === $tax ) === ( 0.0 === (float) $order->get_total_tax() ), 'Vergi yanlış.', $order->get_total_tax() );
}
// Prices without tax, odd discounts and odd delivery: still to the kuruş.
mt_srand( 38 );
for ( $try = 0; $try < 15; $try++ ) {
	$many  = mt_rand( 1, 3 );
	$fee   = mt_rand( 0, 9999 ) / 100;
	$off   = mt_rand( 1, 9999 ) / 100;
	$total = round( round( (float) wc_get_price_including_tax( wc_get_product( $pid ), [ 'qty' => $many ] ), 2 ) + $fee - $off, 2 );
	[ $status, $told ] = $send( $body( [ 'lines' => [ $pid => $many ], 'fee' => number_format( $fee, 2, ',', '' ), 'discount' => number_format( $off, 2, ',', '' ), 'total' => $total ] ) );
	$expect( 200 === $status && abs( $told['total'] - $total ) < 0.005, 'Kuruş kaçtı.', [ $many, $fee, $off, $total, $told['total'] ?? $told ] );
}
update_option( 'woocommerce_calc_taxes', 'no' );
$expect( [ 'manual', '' ] === Codela\Includes\StoreAppReports::source( [ 'source_type' => wc_get_order( $data['id'] )->get_meta( '_wc_order_attribution_source_type' ) ] ), 'Raporda elle eklenen sayılmadı.' );

// The way it was sold decides where the order starts.
$ways = [];
foreach ( [ [ 'ship', 'wire' ], [ 'ship', 'door' ], [ 'hand', 'cash' ], [ 'hand', 'card' ] ] as [ $way, $pay ] ) {
	[ $status, $data ] = $send( $body( [ 'way' => $way, 'pay' => $pay, 'total' => 299.8 ] + ( 'hand' === $way ? [ 'name' => '', 'phone' => '', 'email' => '', 'street' => '', 'city' => '', 'state' => '' ] : [] ) ) );
	$ways[] = 200 === $status ? $data['state'] . '/' . $data['method'] . '/' . (int) (bool) $data['paidAt'] : $data;
}
$expect( [ 'wire/Havale/0', 'ready/Kapıda ödeme/0', 'done/Nakit/1', 'done/Mağazada kart/1' ] === $ways || [ 'wire/Havale/0', 'ready/Kapıda ödeme/1', 'done/Nakit/1', 'done/Mağazada kart/1' ] === $ways, 'Sipariş yanlış yerden başladı.', $ways );
$expect( [] === array_filter( $mails, static fn( $mail ) => ! in_array( 'yeni-deneme@example.com', (array) $mail['to'], true ) ), 'Mağazaya kendi siparişinin e-postası gitti.', array_column( $mails, 'subject' ) );

// The same form twice is one order; a size is chosen, not its product.
$same = $body( [ 'lines' => [ $sizes['S'] => 1 ], 'total' => 250 ] );
$one  = $send( $same );
$two  = $send( $same );
$expect( 200 === $one[0] && $one[1]['id'] === $two[1]['id'] && 2 === $stock( $sizes['S'] ) && str_contains( $one[1]['items'][0]['name'] . $one[1]['items'][0]['options'], 'S' ), 'Aynı form iki sipariş oldu.', [ $one[1]['id'] ?? $one, $two[1]['id'] ?? $two ] );

$count = count( $orders );
$no    = static fn( array $change ): int => $send( $body( $change + [ 'total' => 299.8 ] ) )[0];
// P1-75: one unit in the last decimal place can be slightly smaller in binary.
$before = $stock( $pid );
$total  = (float) wc_get_product( $pid )->get_price() * 2;
$unit   = 1 / 10 ** wc_get_price_decimals();
foreach ( [ -1, 1 ] as $direction ) {
	$expect( 409 === $no( [ 'total' => $total + $direction * $unit ] ) && $stock( $pid ) === $before, 'Bir kuruş farklı tutarla sipariş oluştu veya stok değişti.' );
}
$expect( 409 === $no( [ 'total' => 299 ] ) && 409 === $no( [ 'lines' => [ $pid => 501 ], 'total' => 75099.9 ] ) && 409 === $no( [ 'lines' => [ $sizes['M'] => 1 ], 'total' => 250 ] ) && 409 === $no( [ 'lines' => [ $shirt->get_id() => 1 ], 'total' => 250 ] ) && 409 === $no( [ 'lines' => [ 999999999 => 1 ] ] ), 'Olmayan ürün ya da eski fiyatla sipariş oluştu.' );
$expect( 409 === $no( [ 'pay' => 'cash' ] ) && 400 === $no( [ 'way' => 'x' ] ) && 400 === $no( [ 'lines' => [] ] ) && 400 === $no( [ 'fee' => '12.5.0' ] ) && 400 === $no( [ 'discount' => '300', 'total' => 0 ] ) && 400 === $no( [ 'key' => 'kisa' ] ), 'Bozuk form kabul edildi.' );
foreach ( [ [ 'name' => '' ], [ 'street' => '' ], [ 'city' => '' ], [ 'state' => '' ], [ 'state' => 'TR99' ], [ 'phone' => '' ], [ 'phone' => '12' ], [ 'email' => 'x' ] ] as $bad ) { $expect( 400 === $no( $bad ), 'Eksik alıcıyla sipariş oluştu.', $bad ); }
wp_set_current_user( 0 );
$expect( 401 === $call( 'GET', 'orders/new' )[0] && 401 === $call( 'POST', 'orders/new', $body( [ 'total' => 299.8 ] ) )[0], 'Ziyaretçiye açık.' );
wp_set_current_user( $owner->ID );
$expect( $count === count( $orders ) && ! wc_get_orders( [ 'billing_email' => 'yeni-deneme@example.com', 'status' => 'pending', 'limit' => 1 ] ), 'Reddedilen form yarım sipariş bıraktı.' );

foreach ( array_keys( $orders ) as $id ) { wc_get_order( $id )->delete( true ); }
foreach ( [ $pid, $shirt->get_id() ] as $id ) { wc_get_product( $id )->delete( true ); }
WC_Tax::_delete_tax_rate( $rate );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
remove_filter( 'pre_wp_mail', $catch, 10 );
WP_CLI::success( "Yeni sipariş kabulü geçti ($checked kontrol)." );
