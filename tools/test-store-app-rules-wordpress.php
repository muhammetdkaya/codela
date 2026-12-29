<?php
/**
 * P1-67 acceptance on a real WordPress: offers that apply without a code, in the store app and in the basket.
 *   wp eval-file tools/test-store-app-rules-wordpress.php <owner-login>
 */
use Codela\Core\ModuleRegistry;
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;
use Codela\Modules\BasketRules\Rules;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Sepet kuralı kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'codela_active_modules', 'codela_basket_rules', 'codela_basket_rules_last', 'woocommerce_enable_coupons', 'woocommerce_calc_taxes' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'codela_active_modules', [] );
update_option( 'woocommerce_calc_taxes', 'no' );
delete_option( 'codela_basket_rules' );
ModuleRegistry::instance()->flush();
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
$code = static fn( array $answer ): string => (string) ( $answer[1]['code'] ?? '' );

/* ------------------------------------------------ Writing them */
$list = $call( 'GET', 'rules' )[1];
$expect( false === $list['on'] && [] === $list['rows'] && 0 === $call( 'GET', 'coupons' )[1]['rules'], 'Kurallar boş ve kapalı başlamalı.', $list );
$expect( 'panel_every' === $code( $call( 'POST', 'rules', [ 'every' => '1', 'off' => '100' ] ) ) && 'panel_percent' === $code( $call( 'POST', 'rules', [ 'every' => '3', 'off' => '120' ] ) ) && 'panel_min' === $code( $call( 'POST', 'rules', [ 'kind' => 'over', 'min' => '', 'value' => '10' ] ) ) && 'panel_amount' === $code( $call( 'POST', 'rules', [ 'kind' => 'over', 'by' => 'amount', 'min' => '100', 'value' => '100' ] ) ) && ! Rules::on(), 'Yanlış kural kaydoldu.' );
[ $status, $three ] = $call( 'POST', 'rules', [ 'kind' => 'items', 'every' => '3', 'off' => '100', 'category' => 0, 'sale' => true ] );
$expect( 201 === $status && '3 al 2 öde' === $three['name'] && 'on' === $three['state'] && Rules::on() && [ 'basket-rules', 'growth' ] === ( static function ( $list ) { sort( $list ); return $list; } )( (array) get_option( 'codela_active_modules' ) ), 'İlk kural modülü açmadı.', [ $three['name'] ?? $three, get_option( 'codela_active_modules' ) ] );
$expect( 'panel_samerule' === $code( $call( 'POST', 'rules', [ 'every' => '3', 'off' => '100' ] ) ), 'Aynı kural iki kez açıldı.' );
$term = wp_insert_term( 'Kural & deneme', 'product_cat' );
$cat  = (int) $term['term_id'];
$make = static function ( string $name, string $price, int $cat = 0, string $sale = '' ): int {
	$product = new WC_Product_Simple();
	$product->set_props( [ 'name' => $name, 'regular_price' => $price, 'sale_price' => $sale, 'category_ids' => $cat ? [ $cat ] : [] ] );
	$product->save();
	return $product->get_id();
};
$cheap = $make( 'Kural kaşığı', '100' );
$dear  = $make( 'Kural kâsesi', '250', $cat );
$sale  = $make( 'Kural tabağı', '80', 0, '60' );

/* ------------------------------------------------ In the basket */
Rules::work();
wp_set_current_user( 0 );
wc_load_cart();
$cart = static function ( array $goods, array $codes = [] ): array {
	WC()->cart->empty_cart();
	foreach ( $goods as $id => $count ) { WC()->cart->add_to_cart( $id, $count ); }
	foreach ( $codes as $one ) { WC()->cart->apply_coupon( $one ); }
	wc_clear_notices();
	WC()->cart->calculate_totals();
	return [ round( (float) WC()->cart->get_cart_contents_total(), 2 ), WC()->cart->get_applied_coupons() ];
};
$expect( [ 200.0, [] ] === ( $seen = $cart( [ $cheap => 2 ] ) ), 'İki üründe kural uygulandı.', $seen );
/* One eligible item away, in the cart only. The existing rule is the only source of eligibility. */
$hint = static function (): string {
	ob_start();
	do_action( 'woocommerce_before_cart_totals' );
	return (string) ob_get_clean();
};
$one = static fn(): bool => str_contains( $hint(), '1 ürün daha ekle' );
$expect( $one() && str_contains( $hint(), '<strong>3 al 2 öde</strong>' ) && 1 === substr_count( $hint(), '1 ürün daha ekle' ), 'Bir ürün eksikken kampanya satırı yok veya yineleniyor.' );
// The block's first paint reads cart extensions directly, before a separate HTTP request.
$extension = static function (): array {
	$api = \Automattic\WooCommerce\StoreApi\StoreApi::container()->get( \Automattic\WooCommerce\StoreApi\Schemas\ExtendSchema::class );
	$data = $api->get_endpoint_data( 'cart' );
	return (array) ( $data->{'codela-basket-rules'} ?? [] );
};
$expect( [ 'name' => '3 al 2 öde', 'message' => '1 ürün daha ekle' ] === $extension(), 'Blok sepetin ilk açılışında hatırlatma yok.' );
$expect( 200.0 === (float) WC()->cart->get_cart_contents_total() && ! WC()->cart->get_applied_coupons(), 'Hatırlatma sepeti değiştirdi.' );
$cart( [ $cheap => 1 ] );
$expect( ! $one(), 'İki ürün eksikken hatırlatma var.' );
$cart( [ $cheap => 5 ] );
$expect( ! $one(), 'Kazanılan kuralın ikinci grubu için hatırlatma var.' );
$expect( [ 200.0, [ '3 al 2 öde' ] ] === ( $seen = $cart( [ $cheap => 3 ] ) ), 'Üç üründe biri bedava olmadı.', $seen );
$expect( ! $one(), 'Kazanılan kampanya hatırlatıldı.' );
$expect( [ 'name' => '', 'message' => '' ] === $extension(), 'Blok sepette indirimden sonra hatırlatma kaldı.' );
$expect( [ 500.0, [ '3 al 2 öde' ] ] === ( $seen = $cart( [ $dear => 2, $cheap => 1 ] ) ), 'En ucuzu bedava olmalıydı.', $seen );
$expect( [ 1000.0, [ '3 al 2 öde' ] ] === ( $seen = $cart( [ $dear => 3, $cheap => 5 ] ) ) || [ 1050.0, [ '3 al 2 öde' ] ] === $seen, 'Sekiz üründe iki bedava yanlış.', $seen );
WC()->cart->set_quantity( array_key_first( WC()->cart->get_cart() ), 0 );
$cart( [ $cheap => 3 ] );
WC()->cart->set_quantity( array_key_first( WC()->cart->get_cart() ), 2 );
$expect( [] === WC()->cart->get_applied_coupons() && 200.0 === (float) WC()->cart->get_cart_contents_total(), 'Ürün azalınca kural sepette kaldı.', WC()->cart->get_applied_coupons() );
$expect( $one(), 'Adet azalınca satır geri gelmedi.' );
$cart( [ $cheap => 1 ] );
$expect( ! ( WC()->cart->apply_coupon( '3 al 2 öde' ) && WC()->cart->get_applied_coupons() ) && 100.0 === (float) WC()->cart->get_cart_contents_total(), 'Kural elle yazılarak hak edilmeden alındı.' );
wc_clear_notices();

/* ------------------------------------------------ The better one, and coupons beside it */
wp_set_current_user( $owner->ID );
$over = $call( 'POST', 'rules', [ 'kind' => 'over', 'by' => 'percent', 'min' => '700', 'value' => '20' ] )[1];
$expect( '700 ₺ üstüne %20' === $over['name'], 'Kuralın adı yanlış.', $over['name'] ?? $over );
$expect( [ 640.0, [ '700 ₺ üstüne %20' ] ] === ( $seen = $cart( [ $dear => 2, $cheap => 3 ] ) ) || [ 700.0, [ '3 al 2 öde' ] ] === $seen, 'En çok kazandıran kural seçilmedi.', $seen );
$expect( 640.0 === $seen[0], 'Daha az kazandıran kural uygulandı.', $seen );
$cart( [ $cheap => 1 ] );
$expect( ! $one(), 'Tutar kuralı adede dönüştürüldü.' );
$cart( [ $cheap => 2 ] );
$expect( $one(), 'Tutar kuralı varken doğru adet kuralı bulunmadı.' );
$blocked = Rules::all();
$copy = $blocked;
$copy[ array_search( $over['id'], array_column( $copy, 'id' ), true ) ]['min'] = 100;
Rules::keep( $copy );
$cart( [ $cheap => 2 ] );
$expect( ! $one(), 'Başka bir kampanya kazanılmışken hatırlatma var.' );
Rules::keep( $blocked );
$coupon = static function ( string $name, bool $alone ): WC_Coupon { $one = new WC_Coupon(); $one->set_props( [ 'code' => $name, 'discount_type' => 'fixed_cart', 'amount' => 10, 'individual_use' => $alone ] ); $one->save(); return $one; };
$mixed  = $coupon( 'kuraldeneme1', false );
$alone  = $coupon( 'kuraldeneme2', true );
$expect( [ 190.0, [ 'kuraldeneme1', '3 al 2 öde' ] ] === ( $seen = $cart( [ $cheap => 3 ], [ 'kuraldeneme1' ] ) ), 'Kupon kuralla birlikte uygulanmadı.', $seen );
$expect( [ 290.0, [ 'kuraldeneme2' ] ] === ( $seen = $cart( [ $cheap => 3 ], [ 'kuraldeneme2' ] ) ), 'Birleşmeyen kupon kuralla birleşti.', $seen );
$cart( [ $cheap => 2 ], [ 'kuraldeneme2' ] );
$expect( ! $one(), 'Tek başına kullanılan kuponla hatırlatma var.' );
$cart( [ $cheap => 2 ], [ 'kuraldeneme1' ] );
$expect( $one(), 'Uyumlu kupon hatırlatmayı kapattı.' );

/* ------------------------------------------------ A category, products on sale, the last day */
$expect( 200 === $call( 'POST', "rules/{$over['id']}", [ 'on' => false ] )[0] && 'off' === $call( 'GET', "rules/{$over['id']}" )[1]['state'], 'Kural kapanmadı.' );
$data = $call( 'POST', "rules/{$three['id']}", [ 'kind' => 'items', 'every' => '2', 'off' => '50', 'category' => $cat, 'sale' => true ] )[1];
$expect( '2. ürüne %50 · Kural & deneme' === $data['name'], 'Kategorili kuralın adı yanlış.', $data['name'] );
$cart( [ $cheap => 1 ] );
$expect( ! $one(), 'Başka kategorideki ürün sayıldı.' );
$cart( [ $dear => 1, $cheap => 2 ] );
$expect( $one() && str_contains( $hint(), 'Kural &amp; deneme' ), 'Kapsama giren bir ürün ve kategori adı bekleniyordu.' );
$expect( [ 575.0, [ wc_format_coupon_code( '2. ürüne %50 · Kural & deneme' ) ] ] === ( $seen = $cart( [ $dear => 2, $cheap => 2 ] ) ), 'Kural yalnız kendi kategorisinde geçmeli.', $seen );
$expect( 100.0 === (float) array_values( array_filter( WC()->cart->get_cart(), static fn( $line ) => $line['product_id'] === $cheap ) )[0]['line_total'] / 2, 'İndirim kategorinin dışına dağıldı.' );
$call( 'POST', "rules/{$three['id']}", [ 'kind' => 'items', 'every' => '3', 'off' => '100', 'category' => 0, 'sale' => false ] );
$expect( [ 180.0, [] ] === ( $seen = $cart( [ $sale => 3 ] ) ), 'İndirimli ürün hariçken kurala girdi.', $seen );
$cart( [ $cheap => 1, $sale => 1 ] );
$expect( ! $one(), 'Kapsam dışı indirimli ürün sayıldı.' );
$cart( [ $cheap => 2, $sale => 1 ] );
$expect( $one(), 'Uygun iki ürün varken satır eksik.' );
$expect( 'panel_last' === $code( $call( 'POST', "rules/{$three['id']}", [ 'last' => '2020-01-01' ] ) ), 'Geçmiş gün kabul edildi.' );
$rules = Rules::all();
$rules[ array_search( $three['id'], array_column( $rules, 'id' ), true ) ]['last'] = '2020-01-01';
Rules::keep( $rules );
$expect( 'ended' === $call( 'GET', "rules/{$three['id']}" )[1]['state'] && [ 300.0, [] ] === ( $seen = $cart( [ $cheap => 3 ] ) ), 'Süresi biten kural uygulandı.', $seen );
$cart( [ $cheap => 2 ] );
$expect( ! $one(), 'Biten kampanya hatırlatıldı.' );

/* ------------------------------------------------ On the order */
$call( 'POST', "rules/{$three['id']}", [ 'last' => '' ] );
$cart( [ $cheap => 3 ] );
$used  = $call( 'GET', "rules/{$three['id']}" )[1]['used'];
$order = wc_create_order();
WC()->checkout()->set_data_from_cart( $order );
$order->save();
$line = array_values( $order->get_items() )[0];
$expect( 200.0 === (float) $line->get_total() && 300.0 === (float) $line->get_subtotal() && [ '3 al 2 öde' ] === $order->get_coupon_codes(), 'Kural siparişe işlenmedi.', [ $line->get_total(), $order->get_coupon_codes() ] );
$expect( $used + 1 === $call( 'GET', "rules/{$three['id']}" )[1]['used'], 'Kullanım sayısı yanlış.' );
WC()->cart->empty_cart();
$call( 'POST', "rules/{$three['id']}/remove" );
$order = wc_get_order( $order->get_id() );
$order->recalculate_coupons();
$expect( 200.0 === (float) array_values( $order->get_items() )[0]->get_total(), 'Kural silinince eski siparişin indirimi değişti.', array_values( $order->get_items() )[0]->get_total() );
$expect( 404 === $call( 'GET', "rules/{$three['id']}" )[0] && 1 === count( $call( 'GET', 'rules' )[1]['rows'] ), 'Kural silinmedi.' );
$next = $call( 'POST', 'rules', [ 'every' => '4', 'off' => '100' ] )[1];
$expect( $next['id'] > $three['id'] && $next['id'] > $over['id'], 'Silinen kuralın numarası yeniden verildi.' );

/* ------------------------------------------------ On the product */
$GLOBALS['product'] = wc_get_product( $cheap );
ob_start();
Rules::on_product();
$html = (string) ob_get_clean();
$expect( ! str_contains( $html, '1 ürün daha ekle' ), 'Sepet hatırlatması ürün sayfasına çıktı.' );
$expect( str_contains( $html, '<strong>4 al 3 öde</strong>' ), 'Ürün sayfasında kampanya yok.', $html );

$order->delete( true );
foreach ( [ $mixed, $alone ] as $one ) { $one->delete( true ); }
foreach ( [ $cheap, $dear, $sale ] as $one ) { wc_get_product( $one )->delete( true ); }
wp_delete_term( $cat, 'product_cat' );
remove_filter( 'pre_wp_mail', $quiet );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
WP_CLI::success( "Sepet kuralı kabulü geçti: $checked denetim." );
