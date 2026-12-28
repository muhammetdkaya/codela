<?php
/**
 * P1-33 acceptance on a real WordPress: Siparişi düzenle in the store app.
 *   wp eval-file tools/test-store-app-edit-wordpress.php <owner-login>
 *
 * Every new total is counted twice: the way the screen counts it, and by WooCommerce in the order.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Sipariş düzenleme kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'woocommerce_calc_taxes', 'woocommerce_prices_include_tax', 'woocommerce_tax_round_at_subtotal', 'woocommerce_manage_stock' ];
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

$rate     = WC_Tax::_insert_tax_rate( [ 'tax_rate_country' => 'TR', 'tax_rate_state' => '', 'tax_rate' => '20.0000', 'tax_rate_name' => 'KDV', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 1, 'tax_rate_class' => '' ] );
$products = [];
foreach ( [ '100', '89.90', '33.33' ] as $n => $price ) {
	$product = new WC_Product_Simple();
	$product->set_props( [ 'name' => 'Düzenle & deneme ' . $n, 'regular_price' => $price, 'manage_stock' => true, 'stock_quantity' => 20 ] );
	$product->save();
	$products[] = $product->get_id();
}
$shirt = new WC_Product_Variable();
$size  = new WC_Product_Attribute();
$size->set_name( 'Beden' );
$size->set_options( [ 'S', 'M', 'L', 'XL', 'XXL' ] );
$size->set_visible( true );
$size->set_variation( true );
$shirt->set_props( [ 'name' => 'Düzenle gömlek', 'attributes' => [ $size ] ] );
$shirt->save();
$sizes = [];
foreach ( [ 'S' => [ '250', 5 ], 'M' => [ '250', 5 ], 'L' => [ '250', 0 ], 'XL' => [ '300', 5 ], 'XXL' => [ '250', 1 ] ] as $name => [ $price, $stock ] ) {
	$one = new WC_Product_Variation();
	$one->set_props( [ 'parent_id' => $shirt->get_id(), 'attributes' => [ 'beden' => $name ], 'regular_price' => $price, 'manage_stock' => true, 'stock_quantity' => $stock ] );
	$one->save();
	$sizes[ $name ] = $one->get_id();
}
WC_Product_Variable::sync( $shirt->get_id() );

$orders = [];
$make   = static function ( array $lines, array $more = [] ) use ( &$orders ) {
	$order = wc_create_order();
	$home  = [ 'first_name' => 'Ayşe Nur', 'last_name' => 'Deneme', 'phone' => '0532 000 00 00', 'address_1' => 'Gül Sk. 4', 'country' => 'TR', 'state' => 'TR34', 'city' => 'Kadıköy' ];
	$order->set_address( $home + [ 'email' => 'duzenle-deneme@example.com' ], 'billing' );
	$order->set_address( ( $more['to'] ?? [] ) + array_diff_key( $home, [ 'phone' => 1 ] ), 'shipping' );
	foreach ( $lines as $product => $quantity ) {
		$item = $order->get_item( $order->add_product( wc_get_product( $product ), $quantity ), false );
		if ( ! empty( $more['off'] ) ) {
			$item->set_total( $item->get_total() * ( 1 - $more['off'] ) );
			$item->save();
		}
	}
	if ( ! empty( $more['off'] ) ) {
		$coupon = new WC_Order_Item_Coupon();
		$coupon->set_props( [ 'code' => 'deneme', 'discount' => array_sum( array_map( static fn( $item ) => $item->get_subtotal() - $item->get_total(), $order->get_items() ) ) ] );
		$order->add_item( $coupon );
	}
	if ( ! empty( $more['cargo'] ) ) {
		$cargo = new WC_Order_Item_Shipping();
		$cargo->set_props( [ 'method_title' => 'Kargo', 'method_id' => 'flat_rate', 'total' => $more['cargo'] ] );
		$order->add_item( $cargo );
	}
	foreach ( $more['fees'] ?? [] as $amount ) {
		$fee = new WC_Order_Item_Fee();
		$fee->set_props( [ 'name' => $amount < 0 ? 'Havale indirimi' : 'Hediye paketi', 'total' => $amount, 'tax_status' => $amount < 0 ? 'none' : 'taxable' ] );
		$order->add_item( $fee );
	}
	$order->set_payment_method( $more['by'] ?? 'bacs' );
	$order->calculate_totals();
	foreach ( (array) ( $more['status'] ?? 'on-hold' ) as $status ) { $order->update_status( $status ); }
	$orders[] = $order->get_id();
	return $order->get_id();
};
$page  = static fn( int $id ): array => $call( 'GET', "orders/$id/edit" )[1];
$stock = static fn( int $id ): int => (int) wc_get_product( $id )->get_stock_quantity();
/** The screen's own arithmetic (store-app/assets/edit.js). */
$total = static function ( array $page, array $counts ): float {
	$was = 0;
	$now = 0;
	foreach ( $page['items'] as $item ) {
		$was += $item['sum'];
		$now += $item['most'] ? $item['sums'][ $counts[ $item['id'] ] ?? $item['qty'] ] : $item['sum'];
	}
	return round( $now + $page['fixed']['stay'] + ( $was ? $page['fixed']['off'] * $now / $was : 0 ), 2 );
};
$save = static fn( array $page, array $more ) => $call( 'POST', "orders/{$page['id']}/edit", $more + [ 'from' => $page['status'], 'seen' => $page['seen'] ] );
$line = static fn( array $page, int $n ): int => $page['items'][ $n ]['id'];

foreach ( [ [ 'no', 'no', 'no' ], [ 'yes', 'yes', 'no' ], [ 'yes', 'no', 'yes' ] ] as [ $tax, $inside, $round ] ) {
	update_option( 'woocommerce_calc_taxes', $tax );
	update_option( 'woocommerce_prices_include_tax', $inside );
	update_option( 'woocommerce_tax_round_at_subtotal', $round );
	$before = array_map( $stock, $products );

	// Fewer, more, gone: the order comes to what the button said, and the shelf follows.
	$one    = $page( $make( [ $products[0] => 3, $products[1] => 2, $products[2] => 7 ], [ 'cargo' => 79.9, 'fees' => [ 15 ] ] ) );
	$counts = [ $line( $one, 0 ) => 1, $line( $one, 1 ) => 0, $line( $one, 2 ) => 9 ];
	$expect( $one['open'] && $one['counts'] && ! $one['cut'] && [ 20, 20, 20 ] === array_column( $one['items'], 'most' ) && $total( $one, [] ) === $one['total'], 'Düzenleme sayfası yanlış.', $one );
	[ $status, $data ] = $save( $one, [ 'counts' => $counts ] );
	$expect( 200 === $status && abs( $total( $one, $counts ) - $data['total'] ) < 0.005 && [ 1, 9 ] === array_column( $data['items'], 'qty' ), "Yeni toplam ekrandakiyle aynı değil ($tax/$inside/$round).", [ $status, $total( $one, $counts ), $data['total'] ?? $data ] );
	$expect( [ $before[0] - 1, $before[1], $before[2] - 9 ] === array_map( $stock, $products ), 'Stok adede uymadı.', array_map( $stock, $products ) );
	$order = wc_get_order( $one['id'] );
	$taxes = array_sum( array_map( static fn( $row ) => $row->get_tax_total(), $order->get_taxes() ) );
	$lines = array_sum( array_map( static fn( $item ) => $item->get_total_tax(), $order->get_items( [ 'line_item', 'fee' ] ) ) );
	$expect( abs( $taxes - $lines ) < 0.02 && ( 'no' === $tax || $taxes > 0 ), 'Vergi satırı yeni adetlere uymuyor.', [ $taxes, $lines ] );
	$expect( str_contains( $data['history'][0]['text'], '3 → 1 adet' ) && str_contains( $data['history'][0]['text'], 'Düzenle & deneme 1 çıkarıldı' ) && str_contains( $data['history'][0]['text'], 'Toplam:' ), 'Geçmişe yazılmadı.', $data['history'][0] );

	// A piece keeps the price it was sold for.
	$two     = $page( $make( [ $products[0] => 2 ] ) );
	$product = wc_get_product( $products[0] );
	$product->set_regular_price( '500' );
	$product->save();
	[ , $data ] = $save( $two, [ 'counts' => [ $line( $two, 0 ) => 3 ] ] );
	$expect( abs( $data['total'] - $two['total'] * 1.5 ) < 0.005, 'Eklenen parça bugünkü fiyattan sayıldı.', $data['total'] );
	$product->set_regular_price( '100' );
	$product->save();

	// A discount goes down with the pieces and never up.
	foreach ( [ [ 'off' => 0.1 ], [ 'fees' => [ -25, 10 ] ] ] as $more ) {
		$three = $page( $make( [ $products[0] => 4, $products[1] => 1 ], $more + [ 'cargo' => 50 ] ) );
		$first = $line( $three, 0 );
		$expect( $three['cut'] && [ 4, 1 ] === array_column( $three['items'], 'most' ) && $total( $three, [] ) === $three['total'], 'İndirimli siparişin sayfası yanlış.', $three );
		$expect( 409 === $save( $three, [ 'counts' => [ $first => 5 ] ] )[0], 'İndirimli siparişte adet arttı.' );
		[ $status, $data ] = $save( $three, [ 'counts' => [ $first => 2 ] ] );
		$expect( 200 === $status && abs( $total( $three, [ $first => 2 ] ) - $data['total'] ) < 0.005, 'İndirim adetle azalmadı.', [ $total( $three, [ $first => 2 ] ), $data['total'] ?? $data ] );
		$order = wc_get_order( $three['id'] );
		foreach ( $order->get_items( 'coupon' ) as $coupon ) {
			$expect( abs( $coupon->get_discount() - $order->get_discount_total() ) < 0.005, 'Kuponun tutarı siparişinkiyle aynı değil.', [ $coupon->get_discount(), $order->get_discount_total() ] );
		}
	}
	foreach ( $orders as $id ) { wc_get_order( $id )->update_status( 'cancelled' ); }
	$expect( $before === array_map( $stock, $products ), 'Düzenlenen sipariş iptal olunca stok eski haline dönmedi.', [ $before, array_map( $stock, $products ) ] );
}

// Kuruş by kuruş: whatever the counts are, the button and the order agree.
mt_srand( 33 );
for ( $n = 0; $n < 40; $n++ ) {
	$one    = $page( $make( [ $products[0] => mt_rand( 1, 6 ), $products[1] => mt_rand( 1, 6 ), $products[2] => mt_rand( 1, 6 ) ], [ 'cargo' => mt_rand( 0, 9999 ) / 100, 'off' => $n % 3 ? 0 : 0.15, 'fees' => $n % 2 ? [ -mt_rand( 100, 999 ) / 100 ] : [] ] ) );
	$counts = [];
	foreach ( $one['items'] as $item ) { $counts[ $item['id'] ] = mt_rand( 1, $item['qty'] ); }
	[ $status, $data ] = $save( $one, [ 'counts' => $counts ] );
	$expect( 200 === $status && abs( $total( $one, $counts ) - $data['total'] ) < 0.005, "Tutar tutmadı ($n).", [ $total( $one, $counts ), $data['total'] ?? $data ] );
}
foreach ( $orders as $id ) { wc_get_order( $id )->update_status( 'cancelled' ); }

// More than there is, nothing left, an old screen, somebody else at the same moment.
$one   = $page( $make( [ $products[0] => 2, $products[1] => 1 ] ) );
$first = $line( $one, 0 );
$expect( 409 === $save( $one, [ 'counts' => [ $first => 21 ] ] )[0], 'Stoktan çok ürün kondu.' );
$expect( 400 === $save( $one, [ 'counts' => [ $first => 0, $line( $one, 1 ) => 0 ] ] )[0] && 400 === $save( $one, [ 'counts' => [ $first => -1 ] ] )[0], 'Boş ya da eksi adet kabul edildi.' );
$expect( 409 === $save( $one, [ 'from' => 'processing', 'counts' => [ $first => 1 ] ] )[0] && 409 === $save( $one, [ 'seen' => 'x', 'counts' => [ $first => 1 ] ] )[0], 'Eski ekrandan değişiklik kabul edildi.' );
$other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
$lock  = 'codela_refund_' . substr( md5( DB_NAME . $GLOBALS['wpdb']->prefix . $one['id'] ), 0, 24 );
$expect( '1' === (string) $other->get_var( $other->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) && 409 === $save( $one, [ 'counts' => [ $first => 1 ] ] )[0], 'Aynı anda ikinci değişiklik başladı.' );
$other->query( $other->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
$expect( 2 === count( wc_get_order( $one['id'] )->get_items() ) && $one['seen'] === $page( $one['id'] )['seen'], 'Reddedilen değişiklik siparişi bozdu.' );
$mails = [];
$expect( 200 === $save( $one, [ 'counts' => [ $first => 1 ], 'notify' => true ] )[0] && 1 === count( $mails ) && in_array( 'duzenle-deneme@example.com', (array) $mails[0]['to'], true ), 'Müşteriye yeni özet gitmedi.', count( $mails ) );
$expect( 409 === $save( $one, [ 'counts' => [ $first => 1 ] ] )[0], 'Aynı ekrandan ikinci kayıt geçti.' );
wp_set_current_user( 0 );
$expect( 401 === $call( 'GET', "orders/{$one['id']}/edit" )[0] && 401 === $save( $one, [] )[0], 'Ziyaretçiye açık.' );
wp_set_current_user( $owner->ID );
$mask = static function ( $caps ) { unset( $caps['edit_shop_orders'] ); return $caps; };
add_filter( 'user_has_cap', $mask, PHP_INT_MAX );
$expect( 403 === $call( 'GET', "orders/{$one['id']}/edit" )[0] && 403 === $save( $one, [] )[0], 'Sipariş yetkisi olmadan açık.' );
remove_filter( 'user_has_cap', $mask, PHP_INT_MAX );

// The door pays: counts stay open until it leaves.
$cod = $page( $make( [ $products[0] => 2 ], [ 'by' => 'cod', 'status' => 'processing' ] ) );
$expect( $cod['counts'] && 200 === $save( $cod, [ 'counts' => [ $line( $cod, 0 ) => 1 ] ] )[0], 'Kapıda ödemeli siparişte adet değişmedi.' );

// Paid for: counts are closed, another size of the same price is not a matter of money.
$paid = $page( $make( [ $sizes['S'] => 2, $products[0] => 1 ], [ 'status' => [ 'on-hold', 'processing' ] ] ) );
$row  = $paid['items'][0];
$expect( ! $paid['counts'] && [ 0, 0 ] === array_column( $paid['items'], 'most' ) && [ $sizes['S'], $sizes['M'] ] === array_column( $row['choices'], 'id' ) && [ 'S', 'M' ] === array_column( $row['choices'], 'name' ) && ! $paid['items'][1]['choices'], 'Ödenmiş siparişte yanlış seçenekler var.', $paid['items'] );
$expect( 409 === $save( $paid, [ 'counts' => [ $row['id'] => 1 ] ] )[0], 'Ödenmiş siparişte adet değişti.' );
foreach ( [ 'L', 'XL', 'XXL' ] as $name ) { $expect( 409 === $save( $paid, [ 'kinds' => [ $row['id'] => $sizes[ $name ] ] ] )[0], "Olmayan ya da başka fiyatlı beden kabul edildi: $name." ); }
$expect( 409 === $save( $paid, [ 'kinds' => [ $row['id'] => $products[1] ] ] )[0], 'Başka ürüne çevrildi.' );
$mails = [];
[ $status, $data ] = $save( $paid, [ 'kinds' => [ $row['id'] => $sizes['M'] ] ] );
$item = wc_get_order( $paid['id'] )->get_item( $row['id'] );
$expect( 200 === $status && $paid['total'] === $data['total'] && str_contains( $data['items'][0]['name'] . $data['items'][0]['options'], 'M' ) && $sizes['M'] === $item->get_variation_id() && 'M' === $item->get_meta( 'beden' ) && 5 === $stock( $sizes['S'] ) && 3 === $stock( $sizes['M'] ) && ! $mails, 'Beden değişikliği yanlış.', [ $data['items'][0] ?? $data, $stock( $sizes['S'] ), $stock( $sizes['M'] ), count( $mails ) ] );
$expect( str_contains( $data['history'][0]['text'], 'Düzenle gömlek: S → M' ), 'Beden değişikliği geçmişte yok.', $data['history'][0] );
wc_get_order( $paid['id'] )->update_status( 'cancelled' );
$expect( [ 5, 5 ] === [ $stock( $sizes['S'] ), $stock( $sizes['M'] ) ], 'İptalde yeni bedenin stoğu dönmedi.' );

// Both at once, on an order that is still waiting for its money.
$both = $page( $make( [ $sizes['M'] => 3 ] ) );
$row  = $both['items'][0];
[ $status, $data ] = $save( $both, [ 'counts' => [ $row['id'] => 2 ], 'kinds' => [ $row['id'] => $sizes['S'] ] ] );
$expect( 200 === $status && 2 === $data['items'][0]['qty'] && 3 === $stock( $sizes['S'] ) && 5 === $stock( $sizes['M'] ), 'Adet ve beden birlikte değişmedi.', $data );

// Where it goes: one address stays one, a gift keeps the buyer's own.
$id    = $make( [ $products[0] => 1 ] );
$order = wc_get_order( $id );
foreach ( [ 'billing', 'shipping' ] as $side ) { $order->update_meta_data( "_codela_{$side}_neighborhood", 'Moda Mah.' ); $order->update_meta_data( "_codela_{$side}_district", 'Kadıköy' ); }
$order->save();
$expect( in_array( 'Moda Mah.', $call( 'GET', "orders/$id" )[1]['address'], true ), 'Teslimat adresinde mahalle yok.' );
$one = $page( $id );
$expect( [ 'Ayşe Nur Deneme', '0532 000 00 00', 'Moda Mah.', 'Gül Sk. 4', 'Kadıköy', 'TR34' ] === [ $one['address']['name'], $one['address']['phone'], $one['address']['neighborhood'], $one['address']['street'], $one['address']['city'], $one['address']['state'] ] && 81 === count( $one['states'] ), 'Adres sayfaya yanlış geldi.', $one['address'] );
foreach ( [ [ 'street' => ' ' ], [ 'name' => '' ], [ 'city' => '' ], [ 'state' => 'TR99' ], [ 'state' => '' ], [ 'phone' => '12' ], [ 'phone' => '' ] ] as $bad ) { $expect( 400 === $save( $one, [ 'address' => $bad ] )[0], 'Eksik adres kabul edildi.', $bad ); }
$expect( 400 === $save( $one, [ 'address' => [ 'email' => 'x@example.com' ] ] )[0], 'Adresle başka alan değişti.' );
$mails = [];
[ $status, $data ] = $save( $one, [ 'notify' => true, 'address' => [ 'name' => 'Ayşe  Nur Yılmaz', 'phone' => '0533 111 11 11', 'neighborhood' => 'Alsancak Mah.', 'street' => 'Lale <b>Sk.</b> 9', 'city' => 'Konak', 'state' => 'TR35' ] ] );
$order = wc_get_order( $id );
$seen  = [ $order->get_shipping_first_name(), $order->get_shipping_last_name(), $order->get_shipping_address_1(), $order->get_shipping_city(), $order->get_shipping_state(), $order->get_meta( '_codela_shipping_neighborhood' ), $order->get_meta( '_codela_billing_district' ), $order->get_billing_phone(), $order->get_billing_address_1(), $order->get_billing_last_name() ];
$expect( 200 === $status && [ 'Ayşe Nur', 'Yılmaz', 'Lale Sk. 9', 'Konak', 'TR35', 'Alsancak Mah.', 'Konak', '0533 111 11 11', 'Lale Sk. 9', 'Yılmaz' ] === $seen && ! $mails && $one['total'] === $data['total'], 'Adres değişmedi.', $seen );
$expect( str_contains( $data['history'][0]['text'], 'Teslimat bilgisi değişti' ) && ! str_contains( $data['history'][0]['text'], 'Lale' ), 'Geçmişte adres değişikliği yanlış.' );
$gift = $page( $make( [ $products[0] => 1 ], [ 'to' => [ 'first_name' => 'Ela', 'address_1' => 'Deniz Cd. 1' ] ] ) );
$save( $gift, [ 'address' => [ 'street' => 'Deniz Cd. 2' ] ] );
$order = wc_get_order( $gift['id'] );
$expect( [ 'Deniz Cd. 2', 'Gül Sk. 4', 'Ela' ] === [ $order->get_shipping_address_1(), $order->get_billing_address_1(), $order->get_shipping_first_name() ], 'Hediye siparişinde faturanın adresi değişti.' );

// On its way, given back or cancelled: closed, also for whoever asks the server directly.
foreach ( [ 'shipped', 'completed', 'cancelled' ] as $status ) {
	$id   = $make( [ $products[0] => 1 ], [ 'status' => [ 'on-hold', 'processing', $status ] ] );
	$gone = $page( $id );
	$expect( ! $gone['open'] && ! $call( 'GET', "orders/$id" )[1]['canEdit'] && 409 === $call( 'POST', "orders/$id/edit", [ 'from' => $status, 'seen' => '', 'address' => [ 'street' => 'X' ] ] )[0], "Kapanan sipariş düzenlendi: $status.", $gone );
}
$back = $make( [ $sizes['S'] => 1, $products[0] => 2 ], [ 'status' => [ 'on-hold', 'processing' ] ] );
wc_create_refund( [ 'order_id' => $back, 'amount' => 10 ] );
$now = $page( $back );
$expect( $now['open'] && ! array_filter( array_column( $now['items'], 'choices' ) ) && null !== $now['address'], 'İadesi olan siparişte ürün değişir.', $now );

foreach ( $orders as $id ) { wc_get_order( $id )->delete( true ); }
foreach ( [ ...$products, $shirt->get_id() ] as $id ) { wc_get_product( $id )->delete( true ); }
WC_Tax::_delete_tax_rate( $rate );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
remove_filter( 'pre_wp_mail', $catch, 10 );
WP_CLI::success( "Sipariş düzenleme kabulü geçti ($checked kontrol)." );
