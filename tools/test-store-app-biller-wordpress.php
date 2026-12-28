<?php
/**
 * P1-43 acceptance on a real WordPress: invoices through the shop's own account at KolayBi, Bizim Hesap or Paraşüt.
 *   wp eval-file tools/test-store-app-biller-wordpress.php <owner-login>
 *
 * The firms are imitated (tools/fake-invoice-firms.php) with the fields of their own documents; nothing leaves the site.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppBiller;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
require_once __DIR__ . '/fake-invoice-firms.php';
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Fatura firması kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules', 'codela_biller', 'codela_geliver', 'woocommerce_calc_taxes', 'woocommerce_prices_include_tax' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'codela_active_modules', array_values( array_unique( array_merge( array_diff( (array) $kept['codela_active_modules'], [ 'finance', 'invoice-pdf' ] ), [ 'checkout', 'checkout-pro' ] ) ) ) );
Codela\Core\ModuleRegistry::instance()->flush();
update_option( 'woocommerce_calc_taxes', 'no' );
delete_option( 'codela_biller' );
delete_option( 'codela_geliver' );
// Modules take their place when the site starts, not in the middle of a test.
foreach ( [ 'Codela\Modules\InvoicePdf\Module' => 'finance/invoice-pdf', 'Codela\Modules\CheckoutPro\Module' => 'checkout/checkout-pro', 'Codela\Modules\CargoTracking\Module' => 'shipping/cargo-tracking' ] as $class => $at ) { if ( ! class_exists( $class ) ) { require_once CODELA_PLUGIN_DIR . "modules/$at/class-module.php"; } }
$GLOBALS['wp_rest_server'] = null;
$call = static function ( string $method, string $path, array $set = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $set as $name => $value ) { $request->set_param( $name, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$mute = static fn() => true;
add_filter( 'pre_wp_mail', $mute, PHP_INT_MAX );
$g    = new Codela_Fake_Invoice_Firms();
$fake = [ $g, 'answer' ];
add_filter( 'pre_http_request', $fake, PHP_INT_MAX, 3 );

$product = new WC_Product_Simple();
$product->set_props( [ 'name' => 'Fatura & deneme', 'regular_price' => '100', 'sku' => 'STOK-1' ] );
$product->save();
$orders  = [];
$mail    = 'fatura-' . strtolower( wp_generate_password( 8, false ) ) . '@example.com';
$sell    = static function ( array $more = [], ?callable $change = null ) use ( $product, $mail, &$orders ): WC_Order {
	$order = wc_create_order( [ 'status' => 'pending', 'created_via' => $more['via'] ?? 'checkout' ] );
	$order->add_product( $product, $more['qty'] ?? 2 );
	$order->set_address( array_intersect_key( $more, array_flip( [ 'first_name', 'last_name', 'address_1', 'city', 'state', 'country', 'email', 'phone' ] ) ) + [ 'first_name' => 'Ece', 'last_name' => 'Deneme', 'address_1' => 'Bağ Sok. 1', 'city' => 'Kadıköy', 'state' => 'TR34', 'country' => 'TR', 'email' => $mail, 'phone' => '0532 000 00 00' ], 'billing' );
	$order->set_payment_method( $more['pay'] ?? 'bacs' );
	$order->set_payment_method_title( $more['title'] ?? 'Havale' );
	foreach ( $more['meta'] ?? [] as $key => $value ) { $order->update_meta_data( $key, $value ); }
	$order->calculate_totals( false );
	if ( $change ) { $change( $order ); }
	$order->save();
	$order->update_status( $more['status'] ?? 'processing' );
	return $orders[] = wc_get_order( $order->get_id() );
};
$to   = static fn( WC_Order $order, string $more = '' ): string => 'orders/' . $order->get_id() . '/bill' . $more;
$data = static fn( WC_Order $order ): array => (array) wc_get_order( $order->get_id() )->get_meta( '_codela_biller' );
$age  = static function ( WC_Order $order, array $change ) use ( $data ): void { $one = wc_get_order( $order->get_id() ); $one->update_meta_data( '_codela_biller', $change + $data( $order ) ); $one->save(); };
/** The tap: look, answer what is asked, send. */
$cut  = static function ( WC_Order $order, array $more = [] ) use ( $call, $to ) {
	$look = $call( 'GET', $to( $order, '/make' ) )[1];
	$vat  = [];
	foreach ( $look['lines'] ?? [] as $line ) { if ( $line['goods'] && ! $line['rate'] ) { $vat[ $line['item'] ] = 20; } }
	return $call( 'POST', $to( $order, '/make' ), $more + [ 'mark' => $look['mark'] ?? str_repeat( '0', 32 ), 'vat' => $vat, 'carrier' => 'aras' ] );
};

/* ------------------------------------------------------------ KolayBi: the key */

wp_set_current_user( $owner->ID );
$order = $sell();
$expect( '' === $call( 'GET', 'links' )[1]['biller']['firm'] && null === $call( 'GET', $to( $order ) )[1]['biller'] && $call( 'GET', $to( $order ) )[1]['join'] && ! $g->log, 'Bağlanmadan firmaya gidildi.' );
$expect( 'panel_changed' === $cut( $order )[1]['code'] && ! $g->log, 'Bağlı değilken fatura kesildi.' );
$expect( 'panel_biller_key' === $call( 'POST', 'links/kolaybi', [ 'key' => 'yanlis-anahtar', 'channel' => 'deneme-kanali' ] )[1]['code'] && 'panel_biller_key' === $call( 'POST', 'links/kolaybi', [ 'key' => $g->key, 'channel' => 'baska' ] )[1]['code'] && 'panel_biller_key' === $call( 'POST', 'links/kolaybi', [ 'key' => "kisa\n1 2", 'channel' => 'x' ] )[1]['code'], 'Yanlış anahtar kabul edildi.' );
$g->down = true;
$expect( 'panel_biller_down' === $call( 'POST', 'links/kolaybi', [ 'key' => $g->key, 'channel' => 'deneme-kanali' ] )[1]['code'] && ! StoreAppBiller::on(), 'KolayBi kapalıyken bağlandı.' );
$g->down = false;
$link = $call( 'POST', 'links/kolaybi', [ 'key' => " {$g->key}\n", 'channel' => 'deneme-kanali', 'test' => true ] );
$expect( 200 === $link[0] && 'kolaybi' === $link[1]['biller']['firm'] && ! $link[1]['biller']['test'] && 'ofis-api.kolaybi.com' === end( $g->log )[4], 'Bağlanmadı ya da mağaza sahibi deneme hesabı açtı.', $link );
$expect( codela_is_module_active( 'invoice-pdf' ) || in_array( 'invoice-pdf', (array) get_option( 'codela_active_modules' ), true ), 'Fatura PDF modülü açılmadı.' );
Codela\Core\ModuleRegistry::instance()->flush();
$raw = wp_json_encode( [ get_option( 'codela_biller' ), $link, $call( 'GET', 'links' ), StoreApp::boot_data() ] );
$expect( ! str_contains( $raw, $g->key ) && ! str_contains( $raw, $g->token ) && ! str_contains( $raw, 'deneme-kanali' ), 'Anahtar açıkta duruyor ya da panele dönüyor.' );

/* ------------------------------------------------------------ KolayBi: one invoice from the tap to the PDF */

$look = $call( 'GET', $to( $order, '/make' ) )[1];
$expect( $look['open'] && '' === $look['why'] && 'Ece Deneme' === $look['to']['name'] && '' === $look['to']['number'] && 200.0 === (float) $look['total'] && null === $look['lines'][0]['rate'] && 0 === $look['lines'][0]['guess'] && $look['ship'], 'Fatura özeti yanlış.', $look );
$item = $look['lines'][0]['item'];
$send = static fn( array $set ) => $call( 'POST', $to( $order, '/make' ), $set + [ 'mark' => $look['mark'], 'vat' => [ $item => 10 ], 'carrier' => 'surat' ] );
$expect( 'panel_bill_vat' === $send( [ 'vat' => [] ] )[1]['code'] && 400 === $send( [ 'vat' => [ $item => 5 ] ] )[0] && 'panel_carrier' === $send( [ 'carrier' => '' ] )[1]['code'] && 'panel_changed' === $send( [ 'mark' => str_repeat( 'a', 32 ) ] )[1]['code'] && ! $g->made['contacts'], 'Eksik ya da görülmeyen bilgiyle fatura kesildi.' );
$made = $send( [] );
$body = end( $g->made['drafts'] );
$who  = end( $g->made['contacts'] );
$expect( 200 === $made[0] && 'done' === $made[1]['biller']['state'] && 'archive' === $made[1]['biller']['kind'] && str_starts_with( $made[1]['biller']['no'], 'KLB2026' ) && $made[1]['file'], 'Fatura kesilmedi ya da PDF’i gelmedi.', $made );
$expect( '11111111111' === $who['identity_no'] && [ 'Ece', 'Deneme' ] === [ $who['name'], $who['surname'] ] && '+905320000000' === $who['phone'] && [ 'Bağ Sok. 1', 'Kadıköy', 'İstanbul', 'Türkiye' ] === [ $who['addresses']['address'], $who['addresses']['district'], $who['addresses']['city'], $who['addresses']['country'] ], 'Alıcı yanlış gitti.', $who );
$expect( 10 === $body['items'][0]['vat_rate'] && '2' === $body['items'][0]['quantity'] && 200.0 === $body['grand_total'] && 'bank-transfer' === $body['internet_sale']['payment_type'] && home_url( '/' ) === $body['internet_sale']['url'] && '7321640262' === $body['internet_sale_shipment']['carrier_company_tax_number'] && $order->get_order_number() === $body['order_reference']['serial_no'], 'Fatura yanlış gitti.', $body );
$seen = $call( 'GET', 'orders/' . $order->get_id() )[1];
$expect( 'here' === $seen['bill'] && ! $seen['canEdit'] && 1 === count( array_filter( $seen['history'], static fn( $h ) => str_starts_with( $h['text'], 'Fatura kesildi: KolayBi' ) ) ), 'Siparişte fatura görünmüyor ya da ürünleri değişebiliyor.', $seen );
$expect( 'panel_changed' === $cut( $order )[1]['code'] && 1 === count( $g->made['official'] ) && ! $call( 'GET', $to( $order, '/make' ) )[1]['open'], 'Aynı siparişe ikinci fatura kesildi.' );
$expect( ! wp_next_scheduled( 'codela_biller_go', [ $order->get_id() ] ), 'Biten fatura arkada yeniden sorulacak.' );

// The same buyer and the same goods are not written down twice; what was said about VAT and cargo comes back.
$next = $sell();
$look = $call( 'GET', $to( $next, '/make' ) )[1];
$expect( 10 === $look['lines'][0]['guess'] && 'surat' === $look['carrier'], 'Son KDV oranı ya da kargo firması hatırlanmadı.', $look );
$expect( 'done' === $cut( $next )[1]['biller']['state'] && 1 === count( $g->made['contacts'] ) && 1 === count( $g->made['products'] ) && 2 === count( $g->made['official'] ), 'Aynı alıcı ya da ürün yeniden açıldı.' );

/* ------------------------------------------------------------ Lost answers never make a second invoice */

$lost    = $sell();
$g->lose = '/invoices';
$made    = $cut( $lost );
$expect( 'making' === $made[1]['biller']['state'] && 'biller_down' === $made[1]['biller']['why'] && 3 === count( $g->made['drafts'] ) && wp_next_scheduled( 'codela_biller_go', [ $lost->get_id() ] ), 'Cevabı kaybolan fatura yanlış anlatıldı.', $made );
$expect( 'making' === $call( 'POST', $to( $lost, '/next' ) )[1]['biller']['state'] && 3 === count( $g->made['drafts'] ), 'Cevap beklenmeden yeniden soruldu.' );
$age( $lost, [ 'tried' => time() - 30 ] );
$g->lose = '/invoices/e-document/create';
$expect( 'waiting' === $call( 'POST', $to( $lost, '/next' ) )[1]['biller']['state'] && 3 === count( $g->made['drafts'] ) && 3 === count( $g->made['official'] ), 'Kaybolan taslak bulunmadı.' );
$expect( 'making' === $call( 'GET', 'orders/' . $lost->get_id() )[1]['bill'], 'Siparişte hazırlanıyor yazmıyor.' );
wp_set_current_user( 0 );
do_action( 'codela_biller_go', $lost->get_id() );
wp_set_current_user( $owner->ID );
$now = $call( 'GET', $to( $lost ) )[1];
$expect( 'done' === $now['biller']['state'] && $now['file'] && 3 === count( $g->made['official'] ) && 3 === count( $g->asked( 'POST', '/invoices/e-document/create' ) ), 'Arka planda tamamlanmadı ya da iki kez resmileşti.', $now );
do_action( 'codela_biller_go', $lost->get_id() );
$expect( 3 === count( $g->made['official'] ), 'Biten faturaya arkada dokunuldu.' );

// Lost, and then refused for good: the same tap a day later still looks for the first one.
$late    = $sell();
$g->lose = '/invoices';
$cut( $late );
$age( $late, [ 'at' => time() - 2 * DAY_IN_SECONDS, 'tried' => time() - 30 ] );
$g->down = true;
$expect( 'biller_down' === ( $made = $call( 'POST', $to( $late, '/next' ) ) )[1]['biller']['why'] && 'failed' === $made[1]['biller']['state'] && $made[1]['biller']['can'], 'Bir gün cevap vermeyen firma söylenmedi.', $made );
$g->down = false;
$papers  = count( $g->made['drafts'] );
$expect( 'done' === $cut( $late )[1]['biller']['state'] && $papers === count( $g->made['drafts'] ), 'Kaybolan taslak ertesi gün unutuldu.' );

/* ------------------------------------------------------------ Refusals, a wrong total, a firm that is away */

$no        = $sell( [ 'last_name' => 'Başka' ] );
$g->refuse = '/invoices';
$made      = $cut( $no );
$g->refuse = '';
$expect( 'failed' === $made[1]['biller']['state'] && 'Kontör yetersiz. Hata Kontör yetersiz.' === $made[1]['biller']['note'] && $made[1]['biller']['can'] && ! $made[1]['biller']['draft'] && 'failed' === $call( 'GET', 'orders/' . $no->get_id() )[1]['bill'], 'Firmanın sebebi gösterilmedi.', $made );
$people = count( $g->made['contacts'] );
$expect( 'done' === $cut( $no )[1]['biller']['state'] && $people === count( $g->made['contacts'] ), 'Yeniden denenince kesilmedi ya da alıcı bir daha açıldı.' );
$no        = $sell();
$g->refuse = '/invoices/e-document/create';
$made      = $cut( $no );
$papers    = count( $g->made['drafts'] );
$expect( 'failed' === $made[1]['biller']['state'] && $made[1]['biller']['draft'] && ! $made[1]['biller']['can'] && ! $call( 'GET', 'orders/' . $no->get_id() )[1]['canEdit'], 'Resmileşmeyen taslak yanlış.', $made );
$g->refuse = '';
$expect( 'done' === $call( 'POST', $to( $no, '/next' ) )[1]['biller']['state'] && $papers === count( $g->made['drafts'] ), 'Yeniden denenince ikinci taslak açıldı.' );
$g->wrong = 1.0;
$bad      = $sell();
$papers   = count( $g->made['official'] );
$expect( 'biller_total' === $cut( $bad )[1]['biller']['why'] && 'biller_total' === $call( 'POST', $to( $bad, '/next' ) )[1]['biller']['why'] && $papers === count( $g->made['official'] ), 'Tutarı yanlış fatura resmileşti.' );
$g->wrong = 0.0;
$expect( 'panel_changed' === $call( 'POST', $to( $bad, '/drop' ), [ 'made' => true ] )[1]['code'] && $call( 'POST', $to( $bad, '/drop' ) )[1]['biller']['can'] && 'done' === $cut( $bad )[1]['biller']['state'], 'Baştan başlanamadı.' );

$g->slow = true;
$slow    = $sell();
$made    = $cut( $slow );
$expect( 'waiting' === $made[1]['biller']['state'] && null === $made[1]['file'], 'PDF’i gecikince yanlış anlatıldı.', $made );
$age( $slow, [ 'official' => time() - 4000 ] );
$made = $call( 'POST', $to( $slow, '/next' ) );
$expect( 'done' === $made[1]['biller']['state'] && null === $made[1]['file'] && 'made' === $call( 'GET', 'orders/' . $slow->get_id() )[1]['bill'], 'PDF gelmese de fatura kesilmiş sayılmadı.', $made );
$g->slow = false;
$expect( null !== $call( 'POST', $to( $slow, '/next' ) )[1]['file'] && 1 === count( array_filter( $call( 'GET', 'orders/' . $slow->get_id() )[1]['history'], static fn( $h ) => str_starts_with( $h['text'], 'Fatura kesildi' ) ) ), 'PDF sonradan alınamadı.' );

$g->token = 'kolaybi-token-2';
$expect( 'done' === $cut( $sell() )[1]['biller']['state'], 'KolayBi anahtarın geçişini değiştirince fatura kesilmedi.' );
$away    = $sell();
$g->down = true;
$expect( 'making' === $cut( $away )[1]['biller']['state'], 'KolayBi kapalıyken fatura bekletilmedi.' );
$g->down = false;
$key     = $g->key;
$g->key  = 'degisti';
$g->token = 'kolaybi-token-3';
$age( $away, [ 'tried' => time() - 30 ] );
$made    = $call( 'POST', $to( $away, '/next' ) );
$expect( 'biller_key' === $made[1]['biller']['why'] && 'biller_key' === $call( 'GET', 'links' )[1]['biller']['broken'], 'Geçersiz anahtar söylenmedi.', $made );
$g->key = $key;
$call( 'POST', 'links/kolaybi', [ 'key' => $g->key, 'channel' => 'deneme-kanali' ] );
$expect( '' === $call( 'GET', 'links' )[1]['biller']['broken'] && 'done' === $cut( $away )[1]['biller']['state'], 'Yeniden bağlanınca kesilmedi.' );

// Whoever sets the shop up practises on KolayBi's own test ground; a practice invoice makes way for the real one.
$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0];
$real  = get_option( 'codela_biller' );
wp_set_current_user( $admin->ID );
$call( 'POST', 'links/kolaybi', [ 'key' => $g->key, 'channel' => 'deneme-kanali', 'test' => true ] );
$try   = $sell();
$made  = $cut( $try );
$expect( 'ofis-sandbox-api.kolaybi.com' === end( $g->log )[4] && $made[1]['biller']['test'] && $made[1]['file'] && 'panel_changed' === $call( 'POST', $to( $slow, '/drop' ) )[1]['code'], 'Deneme hesabı kullanılmadı ya da gerçek fatura silinebiliyor.', $made );
$made  = $call( 'POST', $to( $try, '/drop' ) );
$expect( null === $made[1]['file'] && $made[1]['biller']['can'], 'Deneme faturası silinmedi.', $made );
update_option( 'codela_biller', $real );
wp_set_current_user( $owner->ID );

// The order changed after the tap: what was seen is no longer true.
$g->down = true;
$moved   = $sell();
$cut( $moved );
$one = wc_get_order( $moved->get_id() );
$one->set_billing_first_name( 'Başkası' );
$one->save();
$g->down = false;
$expect( 'changed' === $call( 'POST', $to( $moved, '/next' ) )[1]['biller']['why'], 'Değişen siparişin eski faturası kesildi.' );

/* ------------------------------------------------------------ What an invoice may not be made from */

$check = static function ( array $digits ): int { $sum = 0; foreach ( $digits as $i => $d ) { $t = ( $d + 9 - $i ) % 10; $v = ( $t * ( 2 ** ( 9 - $i ) % 9 ) ) % 9; $sum += 0 !== $t && 0 === $v ? 9 : $v; } return ( 10 - $sum % 10 ) % 10; };
$vkn   = '123456789' . $check( [ 1, 2, 3, 4, 5, 6, 7, 8, 9 ] );
$firm  = static fn( array $more = [] ): array => [ 'meta' => $more + [ '_codela_customer_type' => 'company', '_codela_company_name' => 'Deneme & Oğlu Ltd.', '_codela_tax_office' => 'Kadıköy', '_codela_business_id' => $vkn ] ];
foreach ( [
	'bill_abroad'  => $sell( [ 'country' => 'DE', 'state' => '' ] ),
	'bill_address' => $sell( [ 'address_1' => '' ] ),
	'bill_name'    => $sell( [ 'first_name' => 'Ece', 'last_name' => '' ] ),
	'bill_tax'     => $sell( $firm( [ '_codela_business_id' => '1234567891' ] ) ),
	'bill_money'   => $sell( [], static fn( $o ) => $o->set_currency( 'EUR' ) ),
	'bill_sum'     => $sell( [], static fn( $o ) => $o->set_total( 150 ) ),
] as $why => $one ) {
	$expect( $why === $call( 'GET', $to( $one, '/make' ) )[1]['why'] && in_array( $cut( $one )[1]['code'], [ 'panel_' . $why ], true ), "Eksik bilgiyle fatura kesildi: $why", $call( 'GET', $to( $one, '/make' ) )[1] );
}
$expect( 'bill_tax' === $call( 'GET', $to( $sell( $firm( [ '_codela_tax_office' => '' ] ) ), '/make' ) )[1]['why'], 'Vergi dairesi olmadan firmaya fatura kesiliyor.' );
foreach ( [ 'pending', 'on-hold', 'cancelled' ] as $status ) { $expect( ! $call( 'GET', $to( $sell( [ 'status' => $status ] ), '/make' ) )[1]['open'], "Ödenmemiş ya da iptal siparişe fatura kesiliyor: $status" ); }
$back = $sell();
wc_create_refund( [ 'order_id' => $back->get_id(), 'amount' => 50 ] );
$expect( 'bill_refund' === $call( 'GET', $to( $back, '/make' ) )[1]['why'], 'İadeli siparişe tam fatura kesiliyor.' );
wc_create_refund( [ 'order_id' => $order->get_id(), 'amount' => 200 ] );
$expect( $call( 'GET', $to( $order ) )[1]['biller']['void'], 'İade edilen siparişte faturanın iptali söylenmiyor.' );

// The buyer's number: a company's, a person's, a company that is one person. It never comes to the panel.
// It is handed over only when that can be written down; without the record a company is never billed as nobody.
$people = count( $g->made['contacts'] );
if ( ! defined( 'CODELA_IDENTITY_AUDIT_INTEGRITY_KEY' ) ) {
	$expect( 'bill_number' === $cut( $sell( $firm() ) )[1]['biller']['why'] && $people === count( $g->made['contacts'] ), 'Kaydı tutulamayan numarayla fatura kesildi.' );
	define( 'CODELA_IDENTITY_AUDIT_INTEGRITY_KEY', 'yalniz-bu-denemenin-imza-anahtari-0123456789' );
}
Codela\Identity\IdentityAudit::install_schema();
$expect( 'done' === $cut( $sell( $firm() ) )[1]['biller']['state'] && [ $vkn, 'Deneme & Oğlu Ltd.', 'Kadıköy' ] === [ ( $who = end( $g->made['contacts'] ) )['identity_no'], $who['name'], $who['tax_office'] ] && ! isset( $who['surname'] ), 'Firmanın bilgileri yanlış gitti.', $who ?? null );
$one = $sell( [ 'meta' => [ '_codela_personal_id' => '10000000146' ] ] );
$expect( 'done' === ( $made = $cut( $one ) )[1]['biller']['state'] && '10000000146' === end( $g->made['contacts'] )['identity_no'], 'TC kimlik numarası gitmedi.' );
$expect( ! str_contains( (string) wp_json_encode( [ $made, $call( 'GET', $to( $one, '/make' ) ), $data( $one ), wc_get_order( $one->get_id() )->get_meta( '_codela_biller_buyer' ) ] ), '10000000146' ), 'Kimlik numarası panele ya da kayda açık yazıldı.' );
$cut( $sell( $firm( [ '_codela_business_id' => '10000000146' ] ) ) );
$expect( [ '10000000146', 'Ece', 'Deneme', 'Deneme & Oğlu Ltd.' ] === [ ( $who = end( $g->made['contacts'] ) )['identity_no'], $who['name'], $who['surname'], $who['alias'] ], 'Şahıs firmasının bilgileri yanlış gitti.', $who );

/* ------------------------------------------------------------ The invoice is what was paid, to the kuruş */

$add = static function ( WC_Order $o, string $kind, string $name, float $amount ) { $line = 'fee' === $kind ? new WC_Order_Item_Fee() : new WC_Order_Item_Shipping(); $line->set_props( [ 'name' => $name, 'total' => (string) $amount ] ); 'fee' === $kind || $line->set_method_title( $name ); $o->add_item( $line ); };
mt_srand( 43 );
$off = 0;
for ( $i = 0; $i < 25; $i++ ) {
	$one = $sell( [ 'qty' => mt_rand( 1, 7 ), 'pay' => 'iyzico', 'title' => 'Kart' ], static function ( $o ) use ( $add, $product ) {
		foreach ( $o->get_items() as $line ) { $line->set_total( (string) ( mt_rand( 101, 99999 ) / 100 ) ); $line->save(); }
		$more = $o->get_item( $o->add_product( $product, mt_rand( 1, 3 ) ) );
		$more->set_total( (string) ( mt_rand( 5000, 9999 ) / 100 ) );
		$more->save();
		if ( mt_rand( 0, 1 ) ) { $add( $o, 'shipping', 'Kargo', mt_rand( 1, 9999 ) / 100 ); }
		if ( mt_rand( 0, 1 ) ) { $add( $o, 'fee', 'Hediye paketi', mt_rand( 1, 999 ) / 100 ); }
		if ( mt_rand( 0, 1 ) ) { $add( $o, 'fee', 'İndirim', -mt_rand( 1, 4000 ) / 100 ); }
		$o->save();
	} );
	$one = wc_get_order( $one->get_id() );
	$one->calculate_totals( false );
	$look = $call( 'GET', $to( $one, '/make' ) )[1];
	$expect( '' === $look['why'], 'Tutar satırlara dökülemedi.', [ $look, array_map( static fn( $x ) => [ $x->get_type(), $x->get_quantity(), $x->get_total() ], array_values( wc_get_order( $one->get_id() )->get_items( [ 'line_item', 'shipping', 'fee' ] ) ) ) ] );
	$vat  = [];
	foreach ( $look['lines'] as $line ) { if ( $line['goods'] ) { $vat[ $line['item'] ] = [ 1, 10, 20 ][ mt_rand( 0, 2 ) ]; } }
	$made = $call( 'POST', $to( $one, '/make' ), [ 'mark' => $look['mark'], 'vat' => $vat, 'carrier' => 'none' ] );
	$body = end( $g->made['drafts'] );
	$due  = (float) wc_get_order( $one->get_id() )->get_total();
	$expect( 'done' === $made[1]['biller']['state'] && abs( $body['grand_total'] - $due ) < 0.001 && ! isset( $body['internet_sale_shipment'] ) && 'iyzico' === $body['internet_sale']['payment_platform'], 'Fatura ödenenle tutmuyor.', [ $due, $body ] );
	// A program that rounds every line for itself may be a kuruş away, no more.
	$sum = 0.0;
	foreach ( $body['items'] as $line ) { $net = round( (float) $line['quantity'] * (float) $line['unit_price'], 2 ); $sum += $net + round( $net * $line['vat_rate'] / 100, 2 ); }
	$off = max( $off, abs( $sum - $due ) );
	foreach ( $body['items'] as $line ) { if ( ! in_array( $line['description'], [ 'Fatura & deneme' ], true ) ) { $expect( max( $vat ) === $line['vat_rate'], 'Kargonun KDV’si ürünlere uymuyor.', $body['items'] ); } }
}
$expect( $off < 0.025, 'Satır satır yuvarlanınca fark büyüyor.', $off );

// Where WooCommerce knows the VAT nothing is asked, and its own rate is used.
update_option( 'woocommerce_calc_taxes', 'yes' );
update_option( 'woocommerce_prices_include_tax', 'yes' );
$taxes = [];
$taxed = static function ( float $percent ) use ( &$taxes, $sell ): WC_Order {
	$taxes[] = $id = WC_Tax::_insert_tax_rate( [ 'tax_rate_country' => 'TR', 'tax_rate' => (string) $percent, 'tax_rate_name' => 'KDV', 'tax_rate_priority' => 1, 'tax_rate_shipping' => 0, 'tax_rate_class' => '' ] );
	WC_Cache_Helper::invalidate_cache_group( 'taxes' );
	$order = $sell( [], static fn( $o ) => $o->calculate_totals( true ) );
	WC_Tax::_delete_tax_rate( $id );
	WC_Cache_Helper::invalidate_cache_group( 'taxes' );
	return $order;
};
$one  = $taxed( 10 );
$look = $call( 'GET', $to( $one, '/make' ) )[1];
$expect( 10.0 === (float) $look['lines'][0]['rate'] && (float) $look['total'] === (float) $one->get_total() && 'done' === $cut( $one )[1]['biller']['state'] && 10 === end( $g->made['drafts'] )['items'][0]['vat_rate'], 'WooCommerce’in KDV’si kullanılmadı.', $look );
$expect( 'bill_rate' === $call( 'GET', $to( $taxed( 0 ), '/make' ) )[1]['why'], 'KDV’si sıfır olan ürüne fatura kesiliyor.' );
update_option( 'woocommerce_calc_taxes', 'no' );

/* ------------------------------------------------------------ Bizim Hesap: written there, made official there */

$expect( 'panel_biller_key' === $call( 'POST', 'links/bizimhesap', [ 'key' => 'yanlış!' ] )[1]['code'], 'Bozuk firma kimliği kabul edildi.' );
$call( 'POST', 'links/bizimhesap', [ 'key' => 'BASKA123456789' ] );
$expect( [ 'failed', 'Firma bulunamadı' ] === [ ( $made = $cut( $one = $sell() ) )[1]['biller']['state'], $made[1]['biller']['note'] ], 'Yanlış firma kimliği söylenmedi.', $made );
$call( 'POST', 'links/bizimhesap', [ 'key' => 'FIRMA123456789' ] );
$expect( ! $call( 'GET', $to( $one, '/make' ) )[1]['ship'], 'Bizim Hesap’a gitmeyen kargo firması soruldu.' );
$made = $cut( $one );
$body = end( $g->made['sent'] );
$expect( 'sent' === $made[1]['biller']['state'] && str_starts_with( $made[1]['biller']['url'], 'https://bizimhesap.com/' ) && 'sent' === $call( 'GET', 'orders/' . $one->get_id() )[1]['bill'], 'Bizim Hesap’a gitmedi.', $made );
$expect( 3 === $body['invoiceType'] && [ '166.67', '33.33', '200.00', 'TL' ] === [ $body['amounts']['net'], $body['amounts']['tax'], $body['amounts']['total'], $body['amounts']['currency'] ] && '11111111111' === $body['customer']['taxNo'] && str_contains( $body['customer']['address'], 'Kadıköy / İstanbul' ), 'Bizim Hesap’a yanlış bilgi gitti.', $body );
$lost    = $sell();
$g->lose = '/addinvoice';
$sent    = count( $g->made['sent'] );
$made    = $cut( $lost );
$call( 'POST', $to( $lost, '/next' ) );
do_action( 'codela_biller_go', $lost->get_id() );
$expect( 'unsure' === $made[1]['biller']['state'] && $sent + 1 === count( $g->made['sent'] ) && 'panel_changed' === $cut( $lost )[1]['code'], 'Cevabı kaybolan fatura yeniden gönderildi.', $made );
$expect( 'sent' === $call( 'POST', $to( $lost, '/drop' ), [ 'made' => true ] )[1]['biller']['state'] && 'panel_changed' === $call( 'POST', $to( $lost, '/drop' ) )[1]['code'], 'Orada olan fatura gönderilmiş sayılmadı.' );

/* ------------------------------------------------------------ Paraşüt: the owner says yes on Paraşüt's own page */

$ask = static function () use ( $call, $g ): array {
	$go = $call( 'POST', 'links/parasut', [ 'key' => 'istemci-1', 'secret' => 'istemci-gizli-1' ] )[1]['go'];
	wp_parse_str( (string) wp_parse_url( $go, PHP_URL_QUERY ), $query );
	$g->challenge = $query['code_challenge'];
	return [ $go, $query ];
};
[ $go, $query ] = $ask();
$expect( str_starts_with( $go, 'https://id.parasut.com/realms/parasut/protocol/openid-connect/auth?' ) && StoreApp::url( 'ayarlar/baglantilar/parasut' ) === $query['redirect_uri'] && $query['redirect_uri'] === $call( 'GET', 'links' )[1]['biller']['back'] && 'S256' === $query['code_challenge_method'] && 'openid offline_access' === $query['scope'] && ! str_contains( $go, 'istemci-gizli-1' ), 'Paraşüt’e yanlış gidiliyor.', $go );
$expect( 'bizimhesap' === $call( 'GET', 'links' )[1]['biller']['firm'], 'Onay gelmeden eski firma kesildi.' );
$return = static function ( array $set = [] ) use ( $call, &$query ) { return $call( 'POST', 'links/parasut/return', $set + [ 'code' => 'dogru-kod', 'state' => $query['state'] ] ); };
$expect( 'panel_biller_again' === $return( [ 'state' => str_repeat( 'a', 48 ) ] )[1]['code'], 'Başkasının cevabı kabul edildi.' );
$expect( 'panel_biller_key' === $return( [ 'code' => 'yanlis' ] )[1]['code'] && 'panel_biller_again' === $return()[1]['code'], 'Bir cevap iki kez denendi.' );
$g->right       = false;
[ , $query ]    = $ask();
$expect( 'panel_biller_right' === $return()[1]['code'], 'Yetkisi kapalı kullanıcı bağlandı.' );
$g->right       = true;
$g->companies   = 2;
[ , $query ]    = $ask();
$two            = $return();
$expect( 2 === count( $two[1]['biller']['companies'] ) && 'bizimhesap' === $two[1]['biller']['firm'] && 'panel_biller_again' === $call( 'POST', 'links/parasut/company', [ 'company' => '999' ] )[1]['code'], 'Firma sorulmadı.', $two );
$link           = $call( 'POST', 'links/parasut/company', [ 'company' => '702' ] );
$expect( 'parasut' === $link[1]['biller']['firm'] && 'Deneme Firması 2' === $link[1]['biller']['name'] && ! $link[1]['biller']['companies'] && 'panel_biller_again' === $call( 'POST', 'links/parasut/company', [ 'company' => '702' ] )[1]['code'], 'Seçilen firma bağlanmadı.', $link );
$raw = wp_json_encode( [ get_option( 'codela_biller' ), $link, $two ] );
$expect( ! str_contains( $raw, $g->pass ) && ! str_contains( $raw, $g->renew ) && ! str_contains( $raw, 'istemci-gizli-1' ), 'Paraşüt’ün anahtarı açıkta.' );

$one  = $sell( [ 'pay' => 'paytr', 'title' => 'Kredi kartı' ] );
$made = $cut( $one );
$body = end( $g->made['drafts'] )['data'];
$doc  = end( $g->made['official'] );
$expect( 'done' === $made[1]['biller']['state'] && 'archive' === $made[1]['biller']['kind'] && str_starts_with( $made[1]['biller']['no'], 'PRS2026' ) && $made[1]['file'], 'Paraşüt faturası kesilmedi.', $made );
$expect( '200' === end( $g->made['drafts'] )['net'] && 'TRL' === $body['attributes']['currency'] && $one->get_order_number() === $body['attributes']['order_no'] && 'e_archives' === $doc['type'] && 'ODEMEARACISI' === $doc['body']['data']['attributes']['internet_sale']['payment_type'] && 'PayTR' === $doc['body']['data']['attributes']['internet_sale']['payment_platform'] && '0720039666' === $doc['body']['data']['attributes']['shipment']['vkn'], 'Paraşüt’e yanlış bilgi gitti.', [ $body, $doc ] );
$expect( '55' === $body['relationships']['details']['data'][0]['relationships']['product']['data']['id'], 'Paraşüt’teki aynı kodlu ürün kullanılmadı.' );
$g->einvoice = true;
$made        = $cut( $sell( $firm() + [ 'via' => 'admin' ] ) );
$doc         = end( $g->made['official'] );
$expect( 'invoice' === $made[1]['biller']['kind'] && 'e_invoices' === $doc['type'] && [ 'basic', 'urn:mail:defaultpk@firma.example.com' ] === array_values( $doc['body']['data']['attributes'] ), 'e-Fatura kullanan firmaya e-Arşiv kesildi.', $doc );
$g->einvoice = false;

$lost    = $sell();
$papers  = [ count( $g->made['drafts'] ), count( $g->made['official'] ) ];
$g->lose = '/sales_invoices';
$cut( $lost );
$age( $lost, [ 'tried' => time() - 30 ] );
$g->lose = '/e_archives';
$call( 'POST', $to( $lost, '/next' ) );
$made = $call( 'POST', $to( $lost, '/next' ) );
$expect( 'done' === $made[1]['biller']['state'] && [ $papers[0] + 1, $papers[1] + 1 ] === [ count( $g->made['drafts'] ), count( $g->made['official'] ) ], 'Paraşüt’ün kaybolan cevabı ikinci fatura çıkardı.', $made );
$g->broken_job = true;
$made          = $cut( $no = $sell() );
$expect( 'failed' === $made[1]['biller']['state'] && 'Vergi numarası hatalı.' === $made[1]['biller']['note'], 'Paraşüt’ün reddi söylenmedi.', $made );
$g->broken_job = false;
$expect( 'done' === $call( 'POST', $to( $no, '/next' ) )[1]['biller']['state'], 'Düzelince Paraşüt faturası kesilmedi.' );
$g->slow = true;
$made    = $cut( $slow = $sell() );
$expect( 'waiting' === $made[1]['biller']['state'], 'Paraşüt hazırlarken bitti sanıldı.', $made );
$g->slow = false;

// The pass is changed once it runs out, and the new one is kept.
$old = static function ( array $change ): void { StoreAppBiller::keep_secret( $change ); };
$old( [ 'until' => time() + 10 ] );
$expect( 'done' === $call( 'POST', $to( $slow, '/next' ) )[1]['biller']['state'] && 1 === $g->refreshed, 'Süresi dolan geçiş yenilenmedi.' );
$old( [ 'until' => time() + 10 ] );
$expect( 'done' === $cut( $sell() )[1]['biller']['state'] && 2 === $g->refreshed, 'Yenilenen geçiş saklanmadı.' );
do_action( 'codela_biller_day' );
$expect( 2 === $g->refreshed, 'Taze geçiş boşuna yenilendi.' );
$old( [ 'since' => time() - 8 * DAY_IN_SECONDS ] );
do_action( 'codela_biller_day' );
$expect( 3 === $g->refreshed, 'Kullanılmayan geçiş ölmeden yenilenmedi.' );
$g->renew = 'baska';
$old( [ 'until' => 0 ] );
$expect( 'panel_biller_key' === $cut( $sell() )[1]['code'] && 'biller_key' === $call( 'GET', 'links' )[1]['biller']['broken'], 'Paraşüt bağlantısı kopunca söylenmedi.' );

/* ------------------------------------------------------------ Who may, and the end */

$expect( 403 !== $call( 'GET', $to( $one, '/make' ) )[0], 'Sahibine kapalı.' );
wp_set_current_user( 0 );
$expect( 401 === $call( 'POST', $to( $one, '/make' ), [ 'mark' => str_repeat( 'a', 32 ) ] )[0] && 401 === $call( 'POST', 'links/kolaybi', [ 'key' => 'x', 'channel' => 'x' ] )[0], 'Ziyaretçiye açık.' );
wp_set_current_user( $owner->ID );
add_filter( 'codela_store_app_links', '__return_false' );
foreach ( [ 'kolaybi' => [ 'key' => $g->key, 'channel' => 'deneme-kanali' ], 'bizimhesap' => [ 'key' => 'FIRMA123456789' ], 'parasut' => [ 'key' => 'istemci-1', 'secret' => 'istemci-gizli-1' ] ] as $slug => $set ) { $expect( 403 === $call( 'POST', "links/$slug", $set )[0], "Deneme mağazası bağlandı: $slug" ); }
$expect( ! StoreAppBiller::on(), 'Deneme mağazasında fatura kesiliyor.' );
remove_filter( 'codela_store_app_links', '__return_false' );
$call( 'POST', 'links/kolaybi', [ 'key' => $g->key, 'channel' => 'deneme-kanali' ] );
$g->down = true;
$cut( $left = $sell() );
$g->down = false;

/* Toplu fatura: orders without an invoice since the firm was connected, each through its own door. */
$bulk = static fn() => $call( 'GET', 'bills' )[1];
$ids  = static fn() => array_column( $bulk()['rows'], 'id' );
$left_out = [ $sell(), $sell(), $sell() ];
$left_out[0]->set_date_created( time() - 5 * DAY_IN_SECONDS );
$left_out[0]->save();
$left_out[1]->set_status( 'cancelled' );
$left_out[1]->save();
$cut( $left_out[2] );
$firm = get_option( 'codela_biller' );
update_option( 'codela_biller', [ 'joined' => time() - DAY_IN_SECONDS ] + $firm );
$some = [ $sell(), $sell(), $sell( [ 'last_name' => '' ] ) ];
$list = array_column( $bulk()['rows'], null, 'id' );
$expect( ! array_intersect( array_map( static fn( $one ) => $one->get_id(), $left_out ), array_keys( $list ) ), 'Eski, iptal edilen ya da faturası olan sipariş toplu listeye girdi.', array_keys( $list ) );
$expect( isset( $list[ $some[0]->get_id() ], $list[ $some[1]->get_id() ] ) && '' === $list[ $some[0]->get_id() ]['why'] && 'bill_name' === $list[ $some[2]->get_id() ]['why'] && '' === $list[ $some[2]->get_id() ]['mark'], 'Toplu liste yanlış.', $list );
foreach ( [ $some[0], $some[1] ] as $one ) { $row = $list[ $one->get_id() ]; $done = $call( 'POST', $to( $one, '/make' ), [ 'mark' => $row['mark'], 'vat' => array_map( static fn( $guess ) => $guess ?: 20, $row['asks'] ), 'carrier' => $row['ship'] ? 'aras' : '' ] ); $expect( 200 === $done[0] && in_array( $done[1]['biller']['state'], [ 'done', 'sent', 'waiting', 'making' ], true ), 'Listeden kesilen fatura olmadı.', $done ); }
$expect( ! array_intersect( [ $some[0]->get_id(), $some[1]->get_id() ], $ids() ), 'Faturası kesilen sipariş listede kaldı.' );
update_option( 'codela_biller', [ 'joined' => $firm['joined'] ] + get_option( 'codela_biller' ) );

$gone    = $call( 'POST', 'links/biller/remove' );
$expect( '' === $gone[1]['biller']['firm'] && empty( get_option( 'codela_biller' )['secret'] ) && ! wp_next_scheduled( 'codela_biller_day' ) && 'biller_other' === $call( 'POST', $to( $left, '/next' ) )[1]['biller']['why'] && [] === $bulk()['rows'] && 'done' === $call( 'GET', $to( $next ) )[1]['biller']['state'], 'Bağlantı kesilmedi ya da eski fatura kayboldu.', $gone );

foreach ( $orders as $one ) { wp_clear_scheduled_hook( 'codela_biller_go', [ $one->get_id() ] ); $one = wc_get_order( $one->get_id() ); ( new Codela\Modules\InvoicePdf\Module( null ) )->app_remove( $one ); $one->delete( true ); }
$product->delete( true );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
Codela\Core\ModuleRegistry::instance()->flush();
remove_filter( 'pre_http_request', $fake, PHP_INT_MAX );
remove_filter( 'pre_wp_mail', $mute, PHP_INT_MAX );
wp_set_current_user( 0 );
WP_CLI::success( "Fatura firması kabulü geçti ($checked kontrol, " . count( $g->made['official'] ) . ' resmi fatura)' );
