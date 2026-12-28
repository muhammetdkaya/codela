<?php
/**
 * P1-24 acceptance on a real WordPress: İade and Bildirimler in the store app.
 *   wp eval-file tools/test-store-app-refund-wordpress.php <owner-login>
 *
 * Money is counted twice: once the way the screen counts it from what the server sends, once by
 * WooCommerce in the refund it keeps. Orders are given back piece by piece until nothing is left.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppNotices;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'İade kabulü: ' . $message ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules', 'woocommerce_calc_taxes', 'woocommerce_prices_include_tax', 'woocommerce_tax_round_at_subtotal' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
delete_user_meta( $owner->ID, '_codela_panel_notices_seen' );
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$mails = [];
$catch = static function ( $done, $mail ) use ( &$mails ) { $mails[] = $mail; return true; };
add_filter( 'pre_wp_mail', $catch, 10, 2 );

/** A card company that takes the money back by itself, or says no. */
class Codela_Test_Card extends WC_Payment_Gateway {
	public static array $sent   = [];
	public static bool $refuses = false;
	public function __construct() { $this->id = 'codela_test_card'; $this->title = 'Deneme kartı'; $this->enabled = 'yes'; $this->supports = [ 'products', 'refunds' ]; }
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		if ( self::$refuses ) { return new WP_Error( 'late', 'İade süresi geçmiş.' ); }
		self::$sent[] = (float) $amount;
		return true;
	}
}
WC()->payment_gateways()->payment_gateways['codela_test_card'] = new Codela_Test_Card();

$rates = [];
foreach ( [ '' => '20.0000', 'codela-test-on' => '10.0000' ] as $class => $rate ) {
	$rates[] = WC_Tax::_insert_tax_rate( [ 'tax_rate_country' => 'TR', 'tax_rate_state' => '', 'tax_rate' => $rate, 'tax_rate_name' => 'KDV', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 1, 'tax_rate_class' => $class ] );
}
$products = [];
foreach ( [ [ '100', '' ], [ '89.90', '' ], [ '33.33', 'codela-test-on' ], [ '0', '' ] ] as $n => [ $price, $class ] ) {
	$product = new WC_Product_Simple();
	$product->set_name( 'İade & deneme ' . $n );
	$product->set_regular_price( $price );
	$product->set_tax_class( $class );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( 100 );
	$product->save();
	$products[] = $product;
}
$orders = [];
$make   = static function ( array $lines, array $more = [] ) use ( &$orders, $products ) {
	$order = wc_create_order();
	$order->set_address( [ 'first_name' => 'İnci', 'last_name' => 'Deneme', 'email' => 'iade-deneme@example.com', 'country' => 'TR', 'state' => 'TR34', 'city' => 'Kadıköy' ], 'billing' );
	$order->set_address( [ 'first_name' => 'İnci', 'last_name' => 'Deneme', 'country' => 'TR', 'state' => 'TR34', 'city' => 'Kadıköy' ], 'shipping' );
	foreach ( $lines as $n => $quantity ) {
		$id = $order->add_product( $products[ $n ], $quantity );
		if ( ! empty( $more['off'] ) ) {
			// A coupon lowers what was paid for the line, not what it is listed for.
			$item = $order->get_item( $id, false );
			$item->set_total( $item->get_total() * ( 1 - $more['off'] ) );
			$item->save();
		}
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
	$order->set_payment_method_title( 'Deneme' );
	$order->calculate_totals();
	$order->update_status( 'on-hold' );
	$order->update_status( $more['status'] ?? 'processing' );
	$orders[] = $order->get_id();
	return $order->get_id();
};
/** The screen's own arithmetic (store-app/assets/refund.js). */
$ask = static function ( array $page, array $counts, bool $extra ): array {
	$sum   = $extra ? $page['extra'] : 0;
	$all   = $extra || ! $page['extra'];
	$lines = [];
	foreach ( $page['lines'] as $line ) {
		$most = count( $line['sums'] ) - 1;
		$n    = min( $most, $counts[ $line['id'] ] ?? 0 );
		$sum += $line['sums'][ $n ];
		$all  = $all && $n === $most;
		if ( $n ) { $lines[ $line['id'] ] = $n; }
	}
	return [ 'from' => $page['status'], 'seen' => $page['seen'], 'total' => $all ? $page['full'] : min( $page['rest'], round( $sum, 2 ) ), 'lines' => $lines, 'extra' => $extra, 'stock' => true ];
};
$stock = static fn( int $n ): int => (int) wc_get_product( $products[ $n ]->get_id() )->get_stock_quantity();
$page  = static fn( int $id ): array => $call( 'GET', "orders/$id/refund" )[1];
$whole = static fn( array $page ): array => array_combine( array_column( $page['lines'], 'id' ), array_map( static fn( $line ) => count( $line['sums'] ) - 1, $page['lines'] ) );

// Who may, and when: only the owner, only an order whose money came in.
$id = $make( [ 0 => 1 ], [ 'status' => 'on-hold' ] );
$expect( false === $page( $id )['open'] && 409 === $call( 'POST', "orders/$id/refund", [ 'from' => 'on-hold', 'seen' => 0, 'total' => 10, 'amount' => '10' ] )[0], 'Parası gelmemiş sipariş iade edildi.' );
$id    = $make( [ 0 => 3, 1 => 2, 2 => 1 ], [ 'cargo' => 79.9 ] );
$first = $page( $id );
$body  = $ask( $first, $whole( $first ), true );
$expect( $first['open'] && $first['rest'] === (float) wc_get_order( $id )->get_total() && $body['total'] === $first['rest'] && [ 3, 2, 1 ] === array_values( $whole( $first ) ) && $first['stock'] && ! $first['card'], 'İade sayfası yanlış.' );
wp_set_current_user( 0 );
$expect( 401 === $call( 'GET', "orders/$id/refund" )[0] && 401 === $call( 'POST', "orders/$id/refund", $body )[0] && 401 === $call( 'GET', 'notices' )[0] && 401 === $call( 'POST', 'notices', [ 'at' => 1 ] )[0], 'Ziyaretçiye açık.' );
wp_set_current_user( $owner->ID );
$mask = static function ( $caps ) { unset( $caps[ StorePanel::CAP ] ); return $caps; };
add_filter( 'user_has_cap', $mask, PHP_INT_MAX );
$expect( 403 === $call( 'POST', "orders/$id/refund", $body )[0] && 403 === $call( 'GET', 'notices' )[0], 'Mağaza yetkisi olmadan açık.' );
remove_filter( 'user_has_cap', $mask, PHP_INT_MAX );

// An amount nobody agreed to, an old screen, a second person at the same moment: nothing happens.
$no = static fn( array $change ) => $call( 'POST', "orders/$id/refund", $change + $body )[0];
$expect( 409 === $no( [ 'total' => $body['total'] - 1 ] ) && 409 === $no( [ 'from' => 'completed' ] ) && 409 === $no( [ 'seen' => 5 ] ) && 409 === $no( [ 'card' => true ] ), 'Ekranla uyuşmayan iade kabul edildi.' );
$expect( 400 === $no( [ 'lines' => [], 'extra' => false, 'total' => 0 ] ) && 400 === $no( [ 'amount' => '-5', 'total' => 5 ] ) && 400 === $no( [ 'amount' => '12.50', 'total' => 12.5 ] ) && 400 === $no( [ 'amount' => '99999', 'total' => 99999 ] ), 'Geçersiz tutar kabul edildi.' );
$other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
$lock  = 'codela_refund_' . substr( md5( DB_NAME . $GLOBALS['wpdb']->prefix . $id ), 0, 24 );
$expect( '1' === (string) $other->get_var( $other->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) && 409 === $no( [] ), 'Aynı anda ikinci iade başladı.' );
$other->query( $other->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
$expect( [] === wc_get_order( $id )->get_refunds(), 'Reddedilen istek iade bıraktı.' );

// One of three comes back: its price, its stock, and a partly refunded order.
$lines = array_column( $first['lines'], null, 'id' );
$one   = array_key_first( $lines );
$held  = $stock( 0 );
[ $status, $data ] = $call( 'POST', "orders/$id/refund", $ask( $first, [ $one => 1 ], false ) );
$expect( 200 === $status && $lines[ $one ]['sums'][1] === $data['refunded'] && 1 === count( $data['refunds'] ) && 'processing' === $data['status'] && $data['canRefund'], 'Tek ürün iadesi yanlış.' );
$expect( $held + 1 === $stock( 0 ) && 1 === abs( wc_get_order( $id )->get_qty_refunded_for_item( $one ) ) && str_contains( $data['history'][0]['text'] . ( $data['history'][1]['text'] ?? '' ), 'iade kaydedildi' ), 'Stok veya geçmiş yanlış.' );
$expect( 409 === $call( 'POST', "orders/$id/refund", $ask( $first, [ $one => 1 ], false ) )[0], 'İkinci dokunuş ikinci iade oldu.' );
// A plain amount changes no stock; what it leaves is still given back to the last kuruş.
[ $status, $data ] = $call( 'POST', "orders/$id/refund", [ 'amount' => '12,50', 'total' => 12.5, 'from' => 'processing', 'seen' => $data['refunded'] ] );
$expect( 200 === $status && $held + 1 === $stock( 0 ) && round( $lines[ $one ]['sums'][1] + 12.5, 2 ) === round( $data['refunded'], 2 ), 'Tutarla iade yanlış.' );
$rest = $page( $id );
$expect( 2 === count( $rest['lines'][0]['sums'] ) - 1, 'Geri gelen ürün hâlâ iade edilebilir görünüyor.' );
[ $status, $data ] = $call( 'POST', "orders/$id/refund", $ask( $rest, $whole( $rest ), true ) );
$expect( 200 === $status && 'refunded' === $data['status'] && round( $data['total'], 2 ) === round( $data['refunded'], 2 ) && ! $data['canRefund'] && false === $page( $id )['open'], 'Siparişin kalanı iade edilmedi.' );
$expect( 99 === $stock( 0 ), 'Bekleyen siparişin ayırdığı dışında stok geri dönmedi: ' . $stock( 0 ) );

// A deduction the shop made on purpose stays with it; only a written amount can give it back.
$id    = $make( [ 0 => 2 ] );
$now   = $page( $id );
$line  = $now['lines'][0];
$less  = wc_create_refund( [ 'order_id' => $id, 'amount' => $line['sums'][1] - 20, 'line_items' => [ $line['id'] => [ 'qty' => 1, 'refund_total' => $line['sums'][1] - 20, 'refund_tax' => [] ] ] ] );
$after = $page( $id );
$expect( ! is_wp_error( $less ) && $line['sums'][1] === $after['lines'][0]['sums'][1] && $line['sums'][1] === $after['full'] && round( $after['full'] + 20, 2 ) === round( $after['rest'], 2 ), 'Kesinti, kalan ürünle geri veriliyor.' );
[ $status, $data ] = $call( 'POST', "orders/$id/refund", $ask( $after, $whole( $after ), true ) );
$end = $page( $id );
$expect( 200 === $status && 20.0 === round( $data['total'] - $data['refunded'], 2 ) && $end['open'] && [] === $end['lines'] && 400 === $call( 'POST', "orders/$id/refund", $ask( $end, [], true ) )[0], 'Kesintiden sonra kalan yanlış.' );
$expect( 'refunded' === ( $call( 'POST', "orders/$id/refund", [ 'amount' => '20', 'total' => 20, 'from' => $end['status'], 'seen' => $end['seen'] ] )[1]['status'] ?? '' ), 'Kesinti yazılan tutarla geri verilmedi.' );

// The card company: it sends the money, or refuses and nothing is written.
$id  = $make( [ 1 => 1 ], [ 'by' => 'codela_test_card', 'cargo' => 50 ] );
$now = $page( $id );
Codela_Test_Card::$refuses = true;
$expect( $now['card'] && 409 === $call( 'POST', "orders/$id/refund", [ 'card' => true ] + $ask( $now, $whole( $now ), true ) )[0] && [] === wc_get_order( $id )->get_refunds() && 'processing' === wc_get_order( $id )->get_status(), 'Reddedilen kart iadesi kaydedildi.' );
$expect( (bool) array_filter( $call( 'GET', "orders/$id" )[1]['history'], static fn( $note ) => str_contains( $note['text'], 'İade süresi geçmiş' ) ), 'Reddin sebebi geçmişte yok.' );
Codela_Test_Card::$refuses = false;
[ $status, $data ] = $call( 'POST', "orders/$id/refund", [ 'card' => true ] + $ask( $now, $whole( $now ), false ) );
$expect( 200 === $status && [ $data['refunded'] ] === Codela_Test_Card::$sent && $data['refunds'][0]['card'], 'Karta giden tutar yanlış.' );
$now = $page( $id );
$expect( 200 === $call( 'POST', "orders/$id/refund", $ask( $now, [], true ) )[0] && 1 === count( Codela_Test_Card::$sent ), 'Elden iade karta da gönderildi.' );

// Turned away at the door: nobody paid, so the order is cancelled and the goods return.
$held = $stock( 1 );
$id   = $make( [ 1 => 2 ], [ 'by' => 'cod' ] );
wc_get_order( $id )->update_status( 'shipped' );
$expect( $held - 2 === $stock( 1 ) && $call( 'GET', "orders/$id" )[1]['canCancel'] && false === $page( $id )['open'], 'Kapıda alınmayan sipariş iptal edilemiyor.' );
$expect( 200 === $call( 'POST', "orders/$id", [ 'do' => 'cancel', 'from' => 'shipped' ] )[0] && 'cancelled' === wc_get_order( $id )->get_status() && $held === $stock( 1 ), 'Kapıdan dönen ürün stoğa girmedi.' );

// Many orders, taxes in and out of the price, coupons, discounts and gift wraps, given back in random pieces.
mt_srand( 24 );
foreach ( range( 1, 24 ) as $round ) {
	update_option( 'woocommerce_calc_taxes', $round % 4 ? 'yes' : 'no' );
	update_option( 'woocommerce_prices_include_tax', $round % 2 ? 'yes' : 'no' );
	update_option( 'woocommerce_tax_round_at_subtotal', $round % 3 ? 'no' : 'yes' );
	WC_Cache_Helper::invalidate_cache_group( 'taxes' );
	$before = array_map( $stock, [ 0, 1, 2, 3 ] );
	$id     = $make( array_filter( [ 0 => mt_rand( 0, 3 ), 1 => mt_rand( 1, 7 ), 2 => mt_rand( 0, 5 ), 3 => mt_rand( 0, 1 ) ] ), [ 'cargo' => mt_rand( 0, 1 ) * 79.9, 'off' => mt_rand( 0, 2 ) * 0.075, 'fees' => array_filter( [ mt_rand( 0, 1 ) * -7.77, mt_rand( 0, 1 ) * 14.99 ] ) ] );
	$total  = round( (float) wc_get_order( $id )->get_total(), 2 );
	for ( $turn = 0; $turn < 40 && ( $now = $page( $id ) )['open']; ++$turn ) {
		$expect( abs( array_sum( array_map( static fn( $line ) => end( $line['sums'] ), $now['lines'] ) ) + $now['extra'] - $now['rest'] ) < 0.05, "Parçalar kalanı vermiyor (sipariş $round)." );
		$counts = array_map( static fn( $most ) => mt_rand( 0, $most ), $whole( $now ) );
		$asked  = $turn > 6 ? $ask( $now, $whole( $now ), true ) : $ask( $now, $counts, (bool) mt_rand( 0, 1 ) );
		if ( $asked['total'] <= 0 && $turn <= 6 ) { continue; }
		[ $status, $data ] = $call( 'POST', "orders/$id/refund", $asked );
		$expect( 200 === $status && round( $now['seen'] + $asked['total'], 2 ) === round( $data['refunded'], 2 ), "Ekrandaki tutar iade edilmedi (sipariş $round, $status)." );
		$last = wc_get_order( $id )->get_refunds()[0];
		$items = array_sum( array_map( static fn( $item ) => $item->get_total() + $item->get_total_tax(), $last->get_items( [ 'line_item', 'fee', 'shipping' ] ) ) );
		$expect( abs( $items + $last->get_amount() ) < 0.05, "İade kaydının satırları tutarı vermiyor (sipariş $round): $items / {$last->get_amount()}" );
	}
	$done = wc_get_order( $id );
	$expect( 'refunded' === $done->get_status() && $total === round( (float) $done->get_total_refunded(), 2 ), "Sipariş $round bitmedi: {$done->get_status()} {$done->get_total_refunded()} / $total" );
	// The free gift may stay with the customer; everything that was paid for is back on the shelf.
	$expect( array_slice( $before, 0, 3 ) === array_map( $stock, [ 0, 1, 2 ] ), "Sipariş $round stoğu geri dönmedi." );
}
$expect( (bool) array_filter( $mails, static fn( $mail ) => in_array( 'iade-deneme@example.com', (array) $mail['to'], true ) ), 'Müşteriye iade e-postası gitmedi.' );

// Bildirimler: what happened, once; what is new follows the newest line this person has seen.
$news  = $make( [ 0 => 1 ], [ 'status' => 'on-hold' ] );
$quiet = $make( [ 0 => 1 ], [ 'status' => 'pending' ] );
$said  = wp_insert_comment( [ 'comment_post_ID' => $products[0]->get_id(), 'comment_type' => 'review', 'comment_author' => 'Selin', 'comment_content' => 'Çok & güzel', 'comment_approved' => 0 ] );
update_comment_meta( $said, 'rating', 4 );
StoreAppNotices::flush();
$list = $call( 'GET', 'notices' )[1];
$of   = static fn( string $kind ) => array_column( array_filter( $list['rows'], static fn( $row ) => $kind === $row['kind'] ), 'id' );
$expect( in_array( $news, $of( 'order' ), true ) && ! in_array( $quiet, $of( 'order' ), true ), 'Sipariş bildirimi yanlış.' );
$review = array_values( array_filter( $list['rows'], static fn( $row ) => 'review' === $row['kind'] && $row['id'] === $products[0]->get_id() ) )[0] ?? [];
$expect( 4 === ( $review['stars'] ?? 0 ) && 'Çok & güzel' === $review['text'], 'Yorum bildirimi yanlış.' );
$times = array_column( $list['rows'], 'at' );
$order = $times;
rsort( $order );
$expect( $times === $order && $call( 'GET', 'home' )[1]['fresh'] > 0, 'Bildirimler yeniden eskiye değil.' );
$expect( 0 === $call( 'POST', 'notices', [ 'at' => time() + 9999 ] )[1]['fresh'] && $call( 'GET', 'notices' )[1]['seen'] <= time() && 0 === $call( 'GET', 'home' )[1]['fresh'], 'Bakılan bildirimler yeni kaldı.' );

wp_delete_comment( $said, true );
foreach ( $orders as $id ) { wc_get_order( $id )->delete( true ); }
foreach ( $products as $product ) { $product->delete( true ); }
foreach ( $rates as $rate ) { WC_Tax::_delete_tax_rate( $rate ); }
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
delete_user_meta( $owner->ID, '_codela_panel_notices_seen' );
remove_filter( 'pre_wp_mail', $catch, 10 );
StoreAppNotices::flush();
WP_CLI::success( "İade ve bildirimler: $checked kontrol." );
