<?php
/**
 * P1-53 acceptance on a real WordPress: card payment through the shop's own iyzico or PayTR account.
 *   wp eval-file tools/test-store-app-card-wordpress.php <owner-login>
 *
 * Both firms are imitated (tools/fake-iyzico.php, tools/fake-paytr.php); nothing leaves the site.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppConnections;
use Codela\Includes\StorePanel;
use Codela\Modules\CardPayment\Cards;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
require_once __DIR__ . '/fake-iyzico.php';
require_once __DIR__ . '/fake-paytr.php';
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Kart kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules', 'codela_card_iyzico', 'codela_card_paytr', 'woocommerce_gateway_order', 'woocommerce_calc_taxes', 'woocommerce_prices_include_tax', 'woocommerce_currency' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'codela_active_modules', array_values( array_diff( (array) $kept['codela_active_modules'], [ 'card-payment' ] ) ) );
update_option( 'woocommerce_calc_taxes', 'yes' );
update_option( 'woocommerce_prices_include_tax', 'yes' );
update_option( 'woocommerce_currency', 'TRY' );
update_option( 'woocommerce_gateway_order', [ 'bacs' => 0, 'cod' => 1 ] );
foreach ( [ 'codela_card_iyzico', 'codela_card_paytr' ] as $name ) { delete_option( $name ); }
Codela\Core\ModuleRegistry::instance()->flush();
$rates = [];
foreach ( [ 'kdv20' => 20, 'kdv10' => 10 ] as $class => $percent ) { WC_Tax::create_tax_class( $class, $class ); $rates[ $percent ] = WC_Tax::_insert_tax_rate( [ 'tax_rate_country' => 'TR', 'tax_rate_state' => '', 'tax_rate' => (string) $percent, 'tax_rate_name' => 'KDV', 'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 0, 'tax_rate_class' => $class ] ); }

$mails = [];
add_filter( 'pre_wp_mail', static function ( $done, $mail ) use ( &$mails ) { $mails[] = $mail; return true; }, PHP_INT_MAX, 2 );
$iyzico = new Codela_Fake_Iyzico();
$paytr  = new Codela_Fake_Paytr();
add_filter( 'pre_http_request', [ $iyzico, 'answer' ], PHP_INT_MAX - 1, 3 );
add_filter( 'pre_http_request', [ $paytr, 'answer' ], PHP_INT_MAX, 3 );
$GLOBALS['wp_rest_server'] = null;
$ask  = static function ( string $method, string $path, array $set = [], bool $body = false ) { $request = new WP_REST_Request( $method, '/codela/v1/' . $path ); $body ? $request->set_body_params( $set ) : array_map( [ $request, 'set_param' ], array_keys( $set ), $set ); $out = rest_do_request( $request ); return [ $out->get_status(), $out->get_data(), $out->get_headers() ]; };
$call = static fn( string $method, string $path, array $set = [] ) => $ask( $method, 'panel/' . $path, $set );
$link = static fn( string $firm = 'iyzico' ) => $call( 'GET', 'links' )[1]['cards'][ $firm ];
$ways = static function (): array { WC()->payment_gateways()->payment_gateways = []; WC()->payment_gateways()->init(); return WC()->payment_gateways()->payment_gateways(); };
$as   = static fn( int $id ) => wp_set_current_user( $id );
$cents = static fn( $lira ): int => (int) round( (float) $lira * 100 );

$goods = [];
$sold  = static function ( string $name, string $price, int $percent ) use ( &$goods ): WC_Product { $p = new WC_Product_Simple(); $p->set_name( $name ); $p->set_regular_price( $price ); $p->set_tax_status( $percent ? 'taxable' : 'none' ); $p->set_tax_class( $percent ? "kdv$percent" : '' ); $p->set_manage_stock( true ); $p->set_stock_quantity( 500 ); $p->save(); return $goods[] = $p; };
$shirt = $sold( 'Keten Gömlek & Pantolon', '899.90', 10 );
$cup   = $sold( 'Seramik Kupa', '129.99', 20 );
$book  = $sold( 'Kitap', '75', 0 );
$orders = [];
$sell   = static function ( array $lines, array $more = [] ) use ( &$orders ): WC_Order {
	$order = wc_create_order( [ 'status' => 'pending', 'created_via' => 'checkout' ] );
	$order->set_address( [ 'first_name' => 'Ayşe Nur', 'last_name' => 'Yılmaz', 'email' => 'ayse@example.com', 'phone' => '0532 111 22 33', 'address_1' => 'Çiçek Sokak No: 4', 'city' => 'Kadıköy', 'state' => 'TR34', 'country' => 'TR', 'postcode' => '34710' ], 'billing' );
	$order->set_customer_ip_address( '85.34.78.112' );
	foreach ( $lines as [ $product, $count ] ) { $order->add_product( $product, $count ); }
	if ( isset( $more['ship'] ) ) { $ship = new WC_Order_Item_Shipping(); $ship->set_method_title( 'Kargo' ); $ship->set_total( $more['ship'] ); $order->add_item( $ship ); }
	if ( isset( $more['off'] ) ) { $fee = new WC_Order_Item_Fee(); $fee->set_name( 'İndirim' ); $fee->set_tax_status( 'none' ); $fee->set_total( '-' . $more['off'] ); $order->add_item( $fee ); }
	$order->calculate_totals();
	$order->save();
	return $orders[] = $order;
};
$now   = static fn( WC_Order $order ): WC_Order => wc_get_order( $order->get_id() );
$notes = static fn( WC_Order $order ): string => implode( "\n", array_column( wc_get_order_notes( [ 'order_id' => $order->get_id(), 'limit' => 50 ] ), 'content' ) );
/** The customer presses "Siparişi onayla". */
$go    = static function ( WC_Order $order, string $firm ) use ( $ways, $now ) { $way = $ways()[ 'codela_' . $firm ]; $order = $now( $order ); $order->set_payment_method( $way ); $order->save(); return $way->process_payment( $order->get_id() ); };
$last  = static function ( WC_Order $order ) use ( $now ): array { $tries = $now( $order )->get_meta( '_codela_card_tries' ); return [ array_key_last( $tries ), end( $tries ) ]; };
$waits = static function ( WC_Order $order ): array { $out = []; foreach ( _get_cron_array() as $at => $events ) { foreach ( $events['codela_card_later'] ?? [] as $event ) { if ( $order->get_id() === $event['args'][0] ) { $out[] = [ $at, $event['args'] ]; } } } return $out; };
$cron  = static function ( WC_Order $order ) use ( $waits ): void { foreach ( $waits( $order ) as [ $at, $with ] ) { wp_unschedule_event( $at, 'codela_card_later', $with ); do_action_ref_array( 'codela_card_later', $with ); } };
$stock = static fn( WC_Product $p ): int => (int) wc_get_product( $p->get_id() )->get_stock_quantity();

/* ---- Before: a shop without a firm has nothing new. */
$as( $owner->ID );
$expect( [ 'can' => true, 'on' => false, 'shown' => true, 'split' => true, 'test' => false, 'why' => '', 'tell' => '' ] === $link() && [] === $call( 'GET', 'payment' )[1]['cards'] && ! isset( $ways()['codela_iyzico'] ), 'Bağlanmadan bağlı görünüyor.', $link() );

/* ---- iyzico: the keys. */
$join = static fn( string $key, string $secret ) => $call( 'POST', 'links/card/iyzico', [ 'key' => $key, 'secret' => $secret ] );
foreach ( [ [ '', '' ], [ 'kısa', 'x' ], [ Codela_Fake_Iyzico::KEY, 'yanlisanahtar123' ], [ 'YanlisAnahtar123', Codela_Fake_Iyzico::SECRET ], [ 'sandbox-AbCdEf0123', Codela_Fake_Iyzico::SECRET ], [ Codela_Fake_Iyzico::KEY . "\r\nX: 1", Codela_Fake_Iyzico::SECRET ] ] as $n => [ $key, $secret ] ) { [ $status, $said ] = $join( $key, $secret ); $expect( $status >= 400 && 'panel_card_key' === $said['code'] && ! $link()['on'], "Yanlış anahtar bağlandı ($n).", $said ); }
$iyzico->mood = 'down';
$expect( 'panel_card_down' === $join( Codela_Fake_Iyzico::KEY, Codela_Fake_Iyzico::SECRET )[1]['code'], 'Cevap vermeyen firma bağlandı.' );
$iyzico->mood = '';
add_filter( 'codela_store_app_links', '__return_false', PHP_INT_MAX );
$expect( 403 === $join( Codela_Fake_Iyzico::KEY, Codela_Fake_Iyzico::SECRET )[0] && ! $link()['can'], 'Deneme mağazasında bağlandı.' );
remove_filter( 'codela_store_app_links', '__return_false', PHP_INT_MAX );
[ $status, $said ] = $join( ' ' . Codela_Fake_Iyzico::KEY . ' ', Codela_Fake_Iyzico::SECRET );
$expect( 200 === $status && $said['cards']['iyzico']['on'] && ! $said['cards']['paytr']['on'] && codela_is_module_active( 'card-payment' ), 'iyzico bağlanmadı.', $said );
// The next page load has the module's own doors.
$GLOBALS['wp_rest_server'] = null;
$raw = wp_json_encode( [ $said, $call( 'GET', 'links' ), get_option( 'codela_card_iyzico' ) ] );
$expect( ! str_contains( $raw, Codela_Fake_Iyzico::SECRET ) && ! str_contains( $raw, Codela_Fake_Iyzico::KEY ), 'Anahtar açıkta.' );
$expect( [ 'codela_iyzico' => 0, 'bacs' => 1, 'cod' => 2 ] === get_option( 'woocommerce_gateway_order' ) && isset( $ways()['codela_iyzico'] ) && 'yes' === $ways()['codela_iyzico']->enabled && $ways()['codela_iyzico']->is_available() && ! isset( $ways()['codela_paytr'] ), 'Kartla ödeme ilk sıraya gelmedi.', get_option( 'woocommerce_gateway_order' ) );
$expect( [ [ 'firm' => 'iyzico', 'name' => 'iyzico', 'on' => true, 'test' => false ] ] === $call( 'GET', 'payment' )[1]['cards'], 'Ödeme yöntemlerinde yok.', $call( 'GET', 'payment' )[1]['cards'] );

/* ---- iyzico: the page a customer goes to. */
$as( 0 );
$order = $sell( [ [ $shirt, 2 ], [ $cup, 1 ], [ $book, 3 ] ], [ 'ship' => '49.90', 'off' => '33.33' ] );
$said  = $go( $order, 'iyzico' );
$expect( 'success' === $said['result'], 'Ödeme sayfası açılmadı.', [ $notes( $order ), end( $iyzico->log ) ] );
[ $ref, $try ] = $last( $order );
$sent  = $iyzico->pages[ $try['token'] ]['body'];
$expect( 'success' === $said['result'] && $try['url'] === $said['redirect'] && str_starts_with( $said['redirect'], 'https://cpp.iyzipay.com?token=' ), 'Müşteri iyzico’ya gitmedi.', $said );
$expect( $cents( $order->get_total() ) === $cents( $sent['price'] ) && $sent['price'] === $sent['paidPrice'] && 4 === count( $sent['basketItems'] ) && 'TRY' === $sent['currency'] && $ref === $sent['conversationId'] && $order->get_order_number() === $sent['basketId'] && ! isset( $sent['enabledInstallments'] ), 'İstenen tutar yanlış.', $sent );
$expect( 'Ayşe Nur' === $sent['buyer']['name'] && 'İstanbul' === $sent['buyer']['city'] && str_contains( $sent['buyer']['registrationAddress'], 'Çiçek Sokak No: 4 Kadıköy' ) && '+905321112233' === $sent['buyer']['gsmNumber'] && '85.34.78.112' === $sent['buyer']['ip'] && 'Keten Gömlek & Pantolon × 2' === $sent['basketItems'][0]['name'], 'Alıcı bilgisi yanlış.', $sent['buyer'] );
$expect( str_contains( $sent['callbackUrl'], 'codela/v1/card/back/' . $ref ) && preg_match( '/^c' . $order->get_id() . 'x[a-z0-9]{16}$/', $ref ), 'Dönüş adresi yanlış.', $sent['callbackUrl'] );

/* ---- Back without having paid. */
$back = static fn( string $ref, string $method = 'POST' ) => $ask( $method, 'card/back/' . $ref, [ 'token' => 'x' ], 'POST' === $method );
[ $status, , $head ] = $back( $ref );
$expect( 303 === $status && $now( $order )->get_checkout_payment_url() === $head['Location'] && 'pending' === $now( $order )->get_status() && ! $now( $order )->get_date_paid(), 'Ödemeden dönen sipariş yanlış yere gitti.', $head );
$iyzico->pages[ $try['token'] ]['said'] = [ 'paymentStatus' => 'FAILURE', 'errorMessage' => 'Kart limiti yetersiz' ];
$back( $ref );
$GLOBALS['wp_query']->set( 'order-pay', $order->get_id() );
$_GET['key'] = $order->get_order_key();
ob_start(); do_action( 'before_woocommerce_pay' ); $seen = ob_get_clean();
$_GET['key'] = 'yanlis';
ob_start(); do_action( 'before_woocommerce_pay' ); $hid = ob_get_clean();
$GLOBALS['wp_query']->set( 'order-pay', 0 );
unset( $_GET['key'] );
$expect( str_contains( $seen, 'Kart limiti yetersiz' ) && ! str_contains( $hid, 'Kart limiti' ), 'Reddin sebebi görünmüyor ya da başkasına görünüyor.', [ $seen, $hid ] );
$expect( 404 === $back( 'c' . $order->get_id() . 'xshort' )[0] && 303 === $back( 'c' . $order->get_id() . 'x' . str_repeat( 'a', 16 ) )[0] && ! str_contains( $back( 'c' . $order->get_id() . 'x' . str_repeat( 'a', 16 ) )[2]['Location'], 'key=' ), 'Uydurma dönüş adresi siparişi açtı.' );

/* ---- The payment comes; the browser and the shop itself both ask. */
$had = $stock( $shirt );
$iyzico->pay( $try['token'] );
[ $status, , $head ] = $back( $ref );
$paid = $now( $order );
$expect( 303 === $status && $paid->get_checkout_order_received_url() === $head['Location'] && 'processing' === $paid->get_status() && $paid->get_date_paid() && $paid->get_transaction_id() === $iyzico->pages[ $try['token'] ]['said']['paymentId'] && 'codela_iyzico' === $paid->get_payment_method() && 'Kredi / banka kartı' === $paid->get_payment_method_title(), 'Ödeme siparişe yazılmadı.', [ $paid->get_status(), $head, $paid->get_payment_method_title() ] );
$expect( $had - 2 === $stock( $shirt ) && str_contains( $notes( $order ), '•••• 4242' ) && $order->get_total() === $paid->get_total(), 'Stok, not ya da tutar yanlış.', $notes( $order ) );
$count = count( wc_get_order_notes( [ 'order_id' => $order->get_id(), 'limit' => 50 ] ) );
$back( $ref ); $cron( $order );
$expect( $had - 2 === $stock( $shirt ) && $count === count( wc_get_order_notes( [ 'order_id' => $order->get_id(), 'limit' => 50 ] ) ) && [] === $waits( $order ), 'Aynı ödeme iki kez işlendi.' );
$expect( $go( $order, 'iyzico' )['redirect'] === $paid->get_checkout_order_received_url(), 'Ödenmiş siparişe yeni ödeme sayfası açıldı.' );

/* ---- Paid, then closed the page: the shop finds out by itself, also just before cancelling. */
$order = $sell( [ [ $cup, 1 ] ] );
$go( $order, 'iyzico' );
[ $ref, $try ] = $last( $order );
$expect( 1 === count( $waits( $order ) ) && $waits( $order )[0][0] - time() < 300, 'Kendiliğinden sorma kurulmadı.', $waits( $order ) );
$cron( $order );
$expect( 'pending' === $now( $order )->get_status() && 1 === count( $waits( $order ) ) && 1 === $waits( $order )[0][1][2], 'Ödenmeyen sayfa bir daha sorulmuyor.', $waits( $order ) );
$iyzico->mood = 'down'; $cron( $order ); $iyzico->mood = '';
$iyzico->pay( $try['token'] );
$expect( 'pending' === $now( $order )->get_status() && 1 === count( $waits( $order ) ), 'Cevap gelmeyince soru bırakıldı.' );
$cron( $order );
$expect( 'processing' === $now( $order )->get_status(), 'Sayfayı kapatan müşterinin ödemesi görülmedi.' );
$order = $sell( [ [ $cup, 1 ] ] );
$go( $order, 'iyzico' );
$expect( true === apply_filters( 'woocommerce_cancel_unpaid_order', true, $now( $order ) ), 'Ödenmeyen sipariş iptal edilmiyor.' );
$iyzico->pay( $last( $order )[1]['token'] );
$expect( false === apply_filters( 'woocommerce_cancel_unpaid_order', true, $now( $order ) ) && 'processing' === $now( $order )->get_status(), 'Ödenmiş sipariş iptal ediliyor.' );
$order = $sell( [ [ $cup, 1 ] ] );
$go( $order, 'iyzico' );
$iyzico->pay( $last( $order )[1]['token'] );
$expect( $go( $order, 'iyzico' )['redirect'] === $order->get_checkout_order_received_url() && 1 === count( $now( $order )->get_meta( '_codela_card_tries' ) ), 'Ödenmiş siparişe ikinci kez ödeme istendi.' );
// Ran out of time, cancelled, and the money comes after all.
$order = $sell( [ [ $cup, 1 ] ] );
$go( $order, 'iyzico' );
$now( $order )->update_status( 'cancelled' );
$iyzico->pay( $last( $order )[1]['token'] );
$cron( $order );
$expect( 'processing' === $now( $order )->get_status(), 'İptalden sonra gelen ödeme kayboldu.', $now( $order )->get_status() );

/* ---- Instalments: what the bank took on top becomes a line with the goods' own tax, to the kuruş. */
mt_srand( 53 );
for ( $n = 0; $n < 40; $n++ ) {
	$lines = array_values( array_filter( [ [ $shirt, mt_rand( 0, 3 ) ], [ $cup, mt_rand( 0, 4 ) ], [ $book, mt_rand( 0, 2 ) ] ], static fn( $line ) => $line[1] > 0 ) ) ?: [ [ $cup, 1 ] ];
	$order = $sell( $lines, mt_rand( 0, 1 ) ? [ 'ship' => (string) ( mt_rand( 1, 9000 ) / 100 ) ] : [] );
	$go( $order, 'iyzico' );
	[ $ref, $try ] = $last( $order );
	$total = (int) round( $try['cents'] * ( 1 + mt_rand( 1, 3500 ) / 10000 ) );
	$iyzico->pay( $try['token'], [ 'paidPrice' => $total / 100, 'installment' => mt_rand( 2, 12 ) ] );
	$back( $ref );
	$paid = $now( $order );
	$sum  = 0.0; $tax = 0.0;
	foreach ( $paid->get_items( [ 'line_item', 'shipping', 'fee' ] ) as $item ) { $sum += (float) $item->get_total() + (float) $item->get_total_tax(); $tax += (float) $item->get_total_tax(); }
	$extra = 0; $clean = true;
	foreach ( $paid->get_fees() as $fee ) { $gross = $cents( $fee->get_total() ) + $cents( $fee->get_total_tax() ); $extra += $gross; $percent = (int) str_replace( 'kdv', '', $fee->get_tax_class() ); $clean = $clean && abs( $cents( $fee->get_total_tax() ) - $gross * $percent / ( 100 + $percent ) ) <= 1 && str_starts_with( $fee->get_name(), 'Vade farkı (' ); }
	$expect( 'processing' === $paid->get_status() && $total === $cents( $paid->get_total() ) && $total - $try['cents'] === $extra && abs( $total - $sum * 100 ) <= 2 && $clean && abs( (float) $paid->get_total_tax() - $tax ) < 0.02, "Vade farkı kuruşu kuruşuna değil ($n).", [ $total, $paid->get_total(), $extra, $sum, $clean, $paid->get_total_tax(), $tax ] );
}

/* ---- Money that does not fit waits for the owner. */
$odd = static function ( array $said, string $word, ?callable $first = null ) use ( $sell, $cup, $go, $last, $iyzico, $back, $now, $notes, $expect, &$mails ) {
	$order = $sell( [ [ $cup, 2 ] ] );
	$go( $order, 'iyzico' );
	[ $ref, $try ] = $last( $order );
	$first && $first( $now( $order ) );
	$iyzico->pay( $try['token'], $said );
	$mails = [];
	$back( $ref );
	$expect( 'on-hold' === $now( $order )->get_status() && str_contains( $notes( $order ), $word ) && str_contains( wp_json_encode( $mails, JSON_UNESCAPED_UNICODE ), $word ), "Uymayan ödeme siparişi hazırlattı: $word", [ $now( $order )->get_status(), $notes( $order ) ] );
};
$odd( [ 'price' => 1.0, 'paidPrice' => 1.0 ], 'istenenden farklı' );
$odd( [ 'paidPrice' => 1.0 ], 'istenenden farklı' );
// P1-74: a one-shot payment has no instalment surcharge, and a changed currency is a changed order.
$odd( [ 'paidPrice' => ( $cents( $cup->get_price() ) * 2 + 1 ) / 100, 'installment' => 1 ], 'istenenden farklı' );
$odd( [], 'sipariş değişti', static function ( WC_Order $order ) { $order->set_currency( 'EUR' ); $order->save(); } );
$odd( [], 'sipariş değişti', static function ( WC_Order $order ) use ( $shirt ) { $order->add_product( $shirt, 1 ); $order->calculate_totals(); $order->save(); } );
$page = $sell( [ [ $cup, 1 ] ] ); $go( $page, 'iyzico' ); [ $ref, $try ] = $last( $page );
$iyzico->pages[ $try['token'] ]['body']['currency'] = 'USD'; $iyzico->pay( $try['token'] ); $back( $ref );
$expect( 'on-hold' === $now( $page )->get_status(), 'Başka para birimi kabul edildi.' );

/* ---- Two pages open, both paid. */
$order = $sell( [ [ $cup, 1 ] ] );
$go( $order, 'iyzico' ); [ $one, $first ] = $last( $order );
$go( $order, 'iyzico' ); [ $two, $second ] = $last( $order );
$expect( $one !== $two, 'İkinci deneme eski sayfaya gitti.' );
$iyzico->pay( $first['token'] ); $iyzico->pay( $second['token'] );
$mails = [];
$back( $two ); $back( $one );
$expect( 'processing' === $now( $order )->get_status() && 1 === count( array_filter( $mails, static fn( $mail ) => str_contains( (string) $mail['message'], 'ikinci bir ödeme' ) ) ) && str_contains( $notes( $order ), 'ikinci bir ödeme' ) && $two === $now( $order )->get_meta( '_codela_card' )['ref'], 'İkinci ödeme haber verilmedi.', $notes( $order ) );

/* ---- iyzico wants to look at a payment first. */
foreach ( [ [ 1, 'processing' ], [ -1, 'failed' ] ] as [ $end, $status ] ) {
	$order = $sell( [ [ $cup, 1 ] ] );
	$go( $order, 'iyzico' ); [ $ref, $try ] = $last( $order );
	$iyzico->pay( $try['token'], [ 'fraudStatus' => 0 ] );
	$head = $back( $ref )[2];
	$expect( 'on-hold' === $now( $order )->get_status() && ! $now( $order )->get_date_paid() && str_contains( $head['Location'], 'order-received' ) && str_contains( $notes( $order ), 'inceliyor' ), 'İncelenen ödeme siparişi hazırlattı.' );
	$cron( $order );
	$expect( 'on-hold' === $now( $order )->get_status() && 1 === count( $waits( $order ) ), 'İncelenen ödeme bir daha sorulmuyor.' );
	$iyzico->pages[ $try['token'] ]['said']['fraudStatus'] = $end;
	$cron( $order );
	$expect( $status === $now( $order )->get_status() && [] === $waits( $order ), 'İnceleme sonucu işlenmedi.', $now( $order )->get_status() );
}

/* ---- The page does not open: the customer can go on, the owner sees why. */
$iyzico->mood = 'Üye iş yeri aktif değil';
$order = $sell( [ [ $cup, 1 ] ] );
wc_load_cart();
wc_clear_notices();
$said = $go( $order, 'iyzico' );
$as( $owner->ID );
$expect( 'failure' === $said['result'] && 1 === count( wc_get_notices( 'error' ) ) && ! str_contains( wp_json_encode( wc_get_notices(), JSON_UNESCAPED_UNICODE ), 'aktif değil' ) && 'Üye iş yeri aktif değil' === $link()['why'] && str_contains( $notes( $order ), 'aktif değil' ), 'Açılmayan sayfa haber verilmedi.', [ $said, $link() ] );
wc_clear_notices();
$iyzico->mood = '';
$go( $order, 'iyzico' );
$expect( '' === $link()['why'], 'Düzelen sorun silinmedi.' );

/* ---- Money back, from the panel. */
$money = static function ( WC_Order $order, array $set ) use ( $call ) { return $call( 'POST', 'orders/' . $order->get_id() . '/refund', $set ); };
$order = $sell( [ [ $shirt, 2 ], [ $cup, 1 ] ], [ 'ship' => '49.90' ] );
$go( $order, 'iyzico' ); [ $ref, $try ] = $last( $order );
$iyzico->pay( $try['token'], [ 'paidPrice' => ( $try['cents'] + 7777 ) / 100, 'installment' => 6 ] );
$back( $ref );
$way  = $ways()['codela_iyzico'];
$expect( $way->can_refund_order( $now( $order ) ) && $way->supports( 'refunds' ), 'Kart ödemesi iade edilemiyor.' );
$half = wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => '100.55', 'refund_payment' => true ] );
$expect( $half instanceof WC_Order_Refund && '100.55' === end( $iyzico->refunds )['price'] && end( $iyzico->refunds )['paymentId'] === $now( $order )->get_transaction_id(), 'Parça iade karta gitmedi.', is_wp_error( $half ) ? $half->get_error_message() : end( $iyzico->refunds ) );
$iyzico->mood = 'down';
$lost = wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => '50', 'refund_payment' => true ] );
$expect( is_wp_error( $lost ) && str_contains( $lost->get_error_message(), 'panelinden iade yapılmış mı bak' ) && 1 === count( $now( $order )->get_refunds() ), 'Cevapsız iade yapılmış sayıldı.', is_wp_error( $lost ) ? $lost->get_error_message() : 'iade' );
$iyzico->mood = '';
$rest = wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => $now( $order )->get_remaining_refund_amount(), 'refund_payment' => true ] );
$expect( $rest instanceof WC_Order_Refund && $try['cents'] + 7777 === array_sum( array_map( static fn( $one ) => $cents( $one['price'] ), array_slice( $iyzico->refunds, -2 ) ) ) && 'refunded' === $now( $order )->get_status(), 'Kalanın iadesi tutmuyor.', is_wp_error( $rest ) ? $rest->get_error_message() : $iyzico->refunds );
$expect( is_wp_error( $way->process_refund( $order->get_id(), '1' ) ), 'Çekilenden fazlası iade edildi.' );

/* ---- Off, another account, gone. */
$order = $sell( [ [ $cup, 1 ] ] );
$go( $order, 'iyzico' ); [ $ref, $try ] = $last( $order ); $iyzico->pay( $try['token'] ); $back( $ref );
$expect( ! $call( 'POST', 'links/card/iyzico/show', [ 'on' => false ] )[1]['cards']['iyzico']['shown'] && ! $ways()['codela_iyzico']->is_available() && $ways()['codela_iyzico']->can_refund_order( $now( $order ) ), 'Kapalı yöntem iade edemiyor.' );
$ways()['codela_iyzico']->update_option( 'enabled', 'yes' );
$expect( $link()['shown'], 'WooCommerce’in anahtarı panele geçmedi.' );
$call( 'POST', 'links/card/iyzico/split', [ 'on' => false ] );
$other = $sell( [ [ $cup, 1 ] ] ); $go( $other, 'iyzico' );
$expect( [ 1 ] === $iyzico->pages[ $last( $other )[1]['token'] ]['body']['enabledInstallments'], 'Taksit kapanmadı.' );
$join( 'sandbox-AbCdEf0123', 'sandbox-GhIjKl0123' );
$expect( $link()['test'] && ! $ways()['codela_iyzico']->can_refund_order( $now( $order ) ) && is_wp_error( $ways()['codela_iyzico']->process_refund( $order->get_id(), '10' ) ), 'Başka hesabın ödemesi iade ediliyor.' );
$expect( $ways()['codela_iyzico']->is_available(), 'Deneme ödemesini mağaza sahibi göremiyor.' );
$test = $sell( [ [ $cup, 1 ] ] ); $said = $go( $test, 'iyzico' ); [ $ref, $try ] = $last( $test ); $iyzico->pay( $try['token'] ); $back( $ref );
$expect( str_starts_with( $said['redirect'], 'https://sandbox-cpp.' ) && 'processing' === $now( $test )->get_status() && str_contains( $notes( $test ), 'gerçek para çekilmedi' ), 'Deneme ödemesi yürümedi.' );
$as( 0 );
$expect( ! $ways()['codela_iyzico']->is_available() && 'failure' === $go( $sell( [ [ $cup, 1 ] ] ), 'iyzico' )['result'], 'Deneme ödemesi müşteriye açık.' );
$as( $owner->ID );
$expect( ! $call( 'POST', 'links/card/iyzico/remove' )[1]['cards']['iyzico']['on'] && ! codela_is_module_active( 'card-payment' ) && ! get_option( 'codela_card_iyzico' ) && ! isset( $ways()['codela_iyzico'] ), 'Bağlantı kesilmedi.', [ $link(), codela_is_module_active( 'card-payment' ), get_option( 'codela_card_iyzico' ), array_keys( $ways() ) ] );
$expect( 'Kredi / banka kartı' === $now( $order )->get_payment_method_title() && 'processing' === $now( $order )->get_status(), 'Eski sipariş değişti.' );
wc_clear_notices();

/* ---- PayTR: the keys. */
$join = static fn( string $shop, string $key, string $secret ) => $call( 'POST', 'links/card/paytr', [ 'shop' => $shop, 'key' => $key, 'secret' => $secret ] );
foreach ( [ [ '', '', '' ], [ '12a', Codela_Fake_Paytr::KEY, Codela_Fake_Paytr::SECRET ], [ '999999', Codela_Fake_Paytr::KEY, Codela_Fake_Paytr::SECRET ], [ Codela_Fake_Paytr::SHOP, 'yanlis-parola', Codela_Fake_Paytr::SECRET ], [ Codela_Fake_Paytr::SHOP, Codela_Fake_Paytr::KEY, 'yanlis-anahtar' ] ] as $n => $given ) { $said = $join( ...$given )[1]; $expect( 'panel_card_key' === ( $said['code'] ?? '' ) && ! $link( 'paytr' )['on'], "Yanlış PayTR bilgisi bağlandı ($n).", $said ); }
$said = $join( Codela_Fake_Paytr::SHOP, Codela_Fake_Paytr::KEY, Codela_Fake_Paytr::SECRET );
$expect( 200 === $said[0] && $link( 'paytr' )['on'] && str_ends_with( $link( 'paytr' )['tell'], 'codela/v1/card/paytr' ) && ! str_contains( wp_json_encode( [ $said, get_option( 'codela_card_paytr' ) ] ), Codela_Fake_Paytr::SECRET ), 'PayTR bağlanmadı.', $said );

/* ---- PayTR: the page, the call, the way back. */
$as( 0 );
$told = static function ( array $body ) use ( $ask ): array { [ $status, , $head ] = $ask( 'POST', 'card/paytr', $body, true ); return [ $status, $head['Content-Type'] ?? '' ]; };
$order = $sell( [ [ $shirt, 1 ], [ $cup, 3 ] ], [ 'ship' => '49.90', 'off' => '10' ] );
$said  = $go( $order, 'paytr' );
[ $ref, $try ] = $last( $order );
$sent  = $paytr->pages[ $ref ]['body'];
$basket = json_decode( base64_decode( $sent['user_basket'] ), true );
$expect( $order->get_checkout_payment_url( true ) === $said['redirect'] && (string) $cents( $order->get_total() ) === $sent['payment_amount'] && $cents( $order->get_total() ) === array_sum( array_map( static fn( $one ) => $cents( $one[1] ), $basket ) ) && 'TL' === $sent['currency'] && '0' === $sent['no_installment'] && '0' === $sent['test_mode'], 'PayTR’ye giden bilgi yanlış.', $sent );
$draw = static function ( WC_Order $order ): string { ob_start(); do_action( 'woocommerce_receipt_codela_paytr', $order->get_id() ); return ob_get_clean(); };
$html = $draw( $order );
$expect( str_contains( $html, 'https://www.paytr.com/odeme/guvenli/' . $try['token'] ) && 1 === count( $now( $order )->get_meta( '_codela_card_tries' ) ), 'PayTR formu görünmüyor.', $html );
$tries = $now( $order )->get_meta( '_codela_card_tries' ); $tries[ $ref ]['at'] -= 26 * MINUTE_IN_SECONDS; $aged = $now( $order ); $aged->update_meta_data( '_codela_card_tries', $tries ); $aged->save();
$html = $draw( $order );
[ $ref, $try ] = $last( $order );
$expect( 2 === count( $now( $order )->get_meta( '_codela_card_tries' ) ) && str_contains( $html, $try['token'] ), 'Süresi dolan form yenilenmedi.' );
$bad = $paytr->pay( $ref, [ 'status' => 'failed', 'why' => 'Kart limiti yetersiz' ] );
$expect( [ 200, 'text/plain; charset=utf-8' ] === $told( $bad ) && 'pending' === $now( $order )->get_status() && 'Kart limiti yetersiz' === $last( $order )[1]['why'], 'Reddedilen kart yanlış işlendi.' );
$good = $paytr->pay( $ref );
foreach ( [ [ 'hash' => 'x' ], [ 'total_amount' => '100' ], [ 'status' => 'failed' ], [ 'hash' => [ 'x' ] ] ] as $n => $lie ) { $expect( 403 === $told( $lie + $good )[0] && 'pending' === $now( $order )->get_status(), "Sahte bildirim geçti ($n)." ); }
$had = $stock( $shirt );
$expect( 200 === $told( $good )[0] && 'processing' === $now( $order )->get_status() && 200 === $told( $good )[0] && $had - 1 === $stock( $shirt ), 'PayTR ödemesi işlenmedi ya da iki kez işlendi.', $now( $order )->get_status() );
$expect( 303 === $back( $ref, 'GET' )[0] && $now( $order )->get_checkout_order_received_url() === $back( $ref, 'GET' )[2]['Location'], 'Müşteri siparişine dönmedi.' );
$expect( '' === $draw( $order ), 'Ödenmiş siparişte form duruyor.' );
$gone = $paytr->pay( $ref ); $gone['merchant_oid'] = 'c999999999x' . str_repeat( 'b', 16 ); $gone['hash'] = base64_encode( hash_hmac( 'sha256', $gone['merchant_oid'] . Codela_Fake_Paytr::SECRET . 'success' . $gone['total_amount'], Codela_Fake_Paytr::KEY, true ) );
$expect( 404 === $told( $gone )[0], 'Tanınmayan siparişe tamam dendi.' );
$as( $owner->ID );
$expect( '' === $link( 'paytr' )['tell'], 'Bildirim geldiği halde adım duruyor.' );
$as( 0 );

// The notification may omit the instalment count. Confirm a surplus against the payment status.
foreach ( [ 1, 3 ] as $pieces ) {
	$extra = $sell( [ [ $cup, 1 ] ] );
	$go( $extra, 'paytr' );
	[ $code, $attempt ] = $last( $extra );
	$notice = $paytr->pay( $code, [ 'total' => $attempt['cents'] + 1, 'count' => $pieces ] );
	$expect( 200 === $told( $notice )[0] && 200 === $told( $notice )[0], 'Tekrar gelen bildirim işlenemedi.' );
	$final = $now( $extra );
	$split = $pieces > 1;
	$expect( ( $split ? 'processing' : 'on-hold' ) === $final->get_status() && $attempt['cents'] + (int) $split === $cents( $final->get_total() ) && (bool) $final->get_date_paid() === $split, 'PayTR tek çekim ile taksit farkını ayırmadı.' );
}

$extra = $sell( [ [ $cup, 1 ] ] ); $go( $extra, 'paytr' ); [ $code, $attempt ] = $last( $extra );
$notice = $paytr->pay( $code, [ 'total' => $attempt['cents'] + 1, 'count' => 3 ] );
$paytr->mood = 'down';
$expect( 200 === $told( $notice )[0] && 'on-hold' === $now( $extra )->get_status() && ! $now( $extra )->get_date_paid(), 'Taksit bilgisi doğrulanmadan fark eklendi.' );
$paytr->mood = '';
$cron( $extra );
$expect( 'processing' === $now( $extra )->get_status() && $attempt['cents'] + 1 === $cents( $now( $extra )->get_total() ), 'Geciken taksit bilgisi alınmadı.' );

$other = $sell( [ [ $cup, 1 ] ] ); $go( $other, 'paytr' ); [ $old_ref ] = $last( $other );
$other->set_currency( 'EUR' ); $other->save();
$draw( $other );
$expect( $last( $other )[0] !== $old_ref && 'EUR' === $last( $other )[1]['money'], 'Para birimi değiştiğinde eski ödeme sayfası gösterildi.' );

/* ---- PayTR: the address was never written there; the way back and the clock still find the money. */
$order = $sell( [ [ $cup, 1 ] ] ); $go( $order, 'paytr' ); [ $ref ] = $last( $order );
$expect( str_contains( $back( $ref, 'GET' )[2]['Location'], 'pay_for_order' ), 'Ödemeden dönen müşteri ödeme sayfasına gitmedi.' );
$paytr->pay( $ref, [ 'total' => $cents( $order->get_total() ) + 1234, 'count' => 3 ] );
$back( $ref, 'GET' );
$expect( 'processing' === $now( $order )->get_status() && $cents( $order->get_total() ) + 1234 === $cents( $now( $order )->get_total() ) && str_contains( $notes( $order ), '3 taksit' ), 'Bildirimsiz ödeme bulunmadı.', [ $now( $order )->get_status(), $now( $order )->get_total() ] );

/* ---- PayTR: money back; the interest goes back by itself. */
$way = $ways()['codela_paytr'];
$paytr->mood = 'lost';
$half = wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => '20', 'refund_payment' => true ] );
$paytr->mood = '';
$expect( $half instanceof WC_Order_Refund && '20.00' === end( $paytr->refunds )['return_amount'], 'Cevabı kaybolan iade PayTR’den sorulmadı.', is_wp_error( $half ) ? $half->get_error_message() : '' );
$rest = wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => $now( $order )->get_remaining_refund_amount(), 'refund_payment' => true ] );
$expect( $rest instanceof WC_Order_Refund && $cents( $order->get_total() ) === array_sum( array_map( static fn( $one ) => $cents( $one['return_amount'] ), $paytr->refunds ) ) && 'refunded' === $now( $order )->get_status(), 'PayTR iadesi tutmuyor.', is_wp_error( $rest ) ? $rest->get_error_message() : $paytr->refunds );
$expect( is_wp_error( $way->process_refund( $order->get_id(), '1' ) ), 'PayTR’den fazlası iade edildi.' );

/* ---- PayTR: practice is for the owner alone, and a store still in practice there never fills an order. */
$as( $owner->ID );
$expect( $call( 'POST', 'links/card/paytr/practise', [ 'on' => true ] )[1]['cards']['paytr']['test'] && 409 === $call( 'POST', 'links/card/iyzico/practise', [ 'on' => true ] )[0], 'Deneme açılmadı.' );
$order = $sell( [ [ $cup, 1 ] ] ); $go( $order, 'paytr' ); [ $ref ] = $last( $order );
$expect( '1' === $paytr->pages[ $ref ]['body']['test_mode'] && 200 === $told( $paytr->pay( $ref ) )[0] && 'processing' === $now( $order )->get_status() && str_contains( $notes( $order ), 'Deneme ödemesi' ), 'Deneme ödemesi yürümedi.' );
$as( 0 );
$expect( ! $ways()['codela_paytr']->is_available(), 'PayTR denemesi müşteriye açık.' );
$as( $owner->ID ); $call( 'POST', 'links/card/paytr/practise', [ 'on' => false ] ); $as( 0 );
$order = $sell( [ [ $cup, 1 ] ] ); $go( $order, 'paytr' ); [ $ref ] = $last( $order ); $told( $paytr->pay( $ref, [ 'test' => 1 ] ) );
$expect( 'on-hold' === $now( $order )->get_status() && str_contains( $notes( $order ), 'deneme modunda' ), 'Deneme kartıyla gerçek sipariş alındı.', $now( $order )->get_status() );
update_option( 'woocommerce_currency', 'CHF' );
$expect( ! $ways()['codela_paytr']->is_available(), 'PayTR’nin almadığı para biriminde görünüyor.' );
update_option( 'woocommerce_currency', 'TRY' );

/* ---- Both together, the block checkout, who may touch it, and off. */
$as( $owner->ID );
$call( 'POST', 'links/card/iyzico', [ 'key' => Codela_Fake_Iyzico::KEY, 'secret' => Codela_Fake_Iyzico::SECRET ] );
$expect( 'Kredi / banka kartı (iyzico)' === $ways()['codela_iyzico']->get_title() && 'Kredi / banka kartı (PayTR)' === $ways()['codela_paytr']->get_title() && 2 === count( $call( 'GET', 'payment' )[1]['cards'] ), 'İki firma ayırt edilmiyor.' );
$blocks = new class { public array $list = []; public function register( $one ) { $this->list[ $one->get_name() ] = $one; } };
Cards::blocks( $blocks );
$expect( [ 'codela_iyzico', 'codela_paytr' ] === array_keys( $blocks->list ) && $blocks->list['codela_paytr']->is_active() && [ 'codela-card-blocks' ] === $blocks->list['codela_paytr']->get_payment_method_script_handles() && str_contains( $blocks->list['codela_iyzico']->get_payment_method_data()['title'], 'iyzico' ), 'Blok ödeme sayfasında yok.' );
$as( 0 );
foreach ( [ '', '/show', '/split', '/practise', '/remove' ] as $path ) { $expect( in_array( $call( 'POST', 'links/card/iyzico' . $path, [ 'on' => true ] )[0], [ 401, 403 ], true ), "Kapı açık: $path" ); }
$as( $owner->ID );
$expect( 400 === $call( 'POST', 'links/card/stripe', [ 'key' => 'x' ] )[0], 'Bilinmeyen firma kabul edildi.' );
$expect( in_array( 200, (array) $call( 'POST', 'modules/card-payment', [ 'on' => false ] ), true ) && [ 'card-payment' ] === $call( 'GET', 'links' )[1]['paused'] && ! isset( $ways()['codela_iyzico'] ) && StoreAppConnections::linked( 'card-payment' ), 'Kapatılan modül çalışıyor ya da bağlantısını unuttu.' );
$expect( in_array( 200, (array) $call( 'POST', 'modules/card-payment', [ 'on' => true ] ), true ) && isset( $ways()['codela_iyzico'] ), 'Açılan modül çalışmıyor.' );

/* Clean up. */
foreach ( $orders as $order ) { foreach ( $waits( $order ) as [ $at, $with ] ) { wp_unschedule_event( $at, 'codela_card_later', $with ); } foreach ( $now( $order )->get_refunds() as $refund ) { $refund->delete( true ); } $now( $order )->delete( true ); }
foreach ( $goods as $product ) { $product->delete( true ); }
foreach ( $rates as $percent => $id ) { WC_Tax::_delete_tax_rate( $id ); WC_Tax::delete_tax_class_by( 'slug', "kdv$percent" ); }
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
Codela\Core\ModuleRegistry::instance()->flush();
WP_CLI::success( "Kart kabulü geçti ($checked kontrol)." );
