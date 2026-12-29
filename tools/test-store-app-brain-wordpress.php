<?php
/**
 * P1-27 acceptance on a real WordPress: Brain in the store app.
 *   wp eval-file tools/test-store-app-brain-wordpress.php <owner-login>
 *
 * Asks the sentences an owner says and checks that a change needs a yes, saves exactly what was
 * shown, and can be taken back. Removes what it made.
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Brain kabulü: ' . $message . ( null === $seen ? '' : ' — ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );
$kept = [ 'codela_settings' => get_option( 'codela_settings' ), 'woocommerce_coming_soon' => get_option( 'woocommerce_coming_soon', null ) ];
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
update_option( 'woocommerce_coming_soon', 'no' );
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
$send = static function ( string $path, array $body ) {
	$request = new WP_REST_Request( 'POST', '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$ask = static fn( string $q, int $pick = 0 ) => $send( 'brain', [ 'q' => $q, 'pick' => $pick ] )[1];
$do  = static fn( array $plan ) => $send( 'brain/do', $plan );

$make = static function ( string $name, string $price, array $more = [] ) {
	$product = new WC_Product_Simple();
	$product->set_props( $more + [ 'name' => $name, 'regular_price' => $price, 'manage_stock' => true, 'stock_quantity' => 5, 'status' => 'publish' ] );
	$product->save();
	return $product;
};
$cup    = $make( 'Zümrüdüanka Kupası', '100', [ 'sku' => 'ZMR-1' ] );
$plate  = $make( 'Zümrüdüanka Tabağı', '200', [ 'sale_price' => '150' ] );
$colour = new WC_Product_Attribute();
$colour->set_name( 'Beden' );
$colour->set_options( [ 'S', 'M' ] );
$colour->set_visible( true );
$colour->set_variation( true );
$shirt = new WC_Product_Variable();
$shirt->set_props( [ 'name' => 'Kızılırmak Gömleği', 'status' => 'publish', 'attributes' => [ $colour ] ] );
$shirt->save();
$sizes = [];
foreach ( [ 'S', 'M' ] as $size ) {
	$option = new WC_Product_Variation();
	$option->set_props( [ 'parent_id' => $shirt->get_id(), 'attributes' => [ 'beden' => $size ], 'regular_price' => '300', 'manage_stock' => true, 'stock_quantity' => 4, 'status' => 'publish' ] );
	$option->save();
	$sizes[ $size ] = $option->get_id();
}
WC_Product_Variable::sync( $shirt->get_id() );
$order = static function ( string $first, string $last, string $status ) use ( $cup ) {
	$one = wc_create_order();
	$one->add_product( $cup, 1 );
	$one->set_billing_first_name( $first );
	$one->set_billing_last_name( $last );
	$one->set_billing_email( sanitize_title( $first . $last ) . '@example.com' );
	$one->set_billing_phone( '0532 111 22 33' );
	$one->set_payment_method( 'bacs' );
	$one->calculate_totals();
	$one->set_status( $status );
	$one->save();
	return $one;
};
$paid = $order( 'Işıl', 'Çağrıcıoğlu', 'processing' );
$wire = $order( 'Şakrep', 'Çağrıcıoğlu', 'on-hold' );
$cup  = wc_get_product( $cup->get_id() );
$base = (int) $cup->get_stock_quantity();
$ids  = static fn( array $rows ) => array_column( $rows, 'id' );

// Asking: the ways an owner says it, with Turkish letters and endings.
foreach ( [ 'Işıl’ın siparişi nerede?', 'ışılın siparişi nerede', 'IŞIL ÇAĞRICIOĞLU', 'isil' ] as $q ) {
	$expect( [ $paid->get_id() ] === $ids( $ask( $q )['orders'] ?? [] ), 'Sipariş bulunmadı: ' . $q, $ask( $q ) );
}
$expect( [ $wire->get_id() ] === $ids( $ask( 'şakrebin siparişi' )['orders'] ?? [] ), 'Yumuşayan ad bulunmadı.' );
$expect( 2 === count( $ask( 'Çağrıcıoğlu' )['customers'] ?? [] ), 'Aynı soyadlı iki müşteri ayrılmadı.' );
$expect( [ $paid->get_id() ] === $ids( $ask( '#' . $paid->get_order_number() )['orders'] ), 'Numarayla bulunmadı.' );
$expect( in_array( $paid->get_id(), $ids( $ask( $paid->get_billing_email() )['orders'] ?? [] ), true ), 'E-postayla bulunmadı.' );
$expect( 'people' === $ask( '+90 532 1112233' )['kind'], 'Telefonla bulunmadı.' );
$expect( [ $cup->get_id() ] === $ids( $ask( 'zmr-1' )['products'] ?? [] ), 'Stok koduyla bulunmadı.' );
// P1-78: an exact product title also includes a model number.
$first_model  = $make( 'Safir Keten 7181', '100' );
$second_model = $make( 'Safir Keten 7182', '100' );
$expect( [ $first_model->get_id() ] === $ids( $ask( 'Safir Keten 7181' )['products'] ?? [] ), 'Tam adla aramada model numarası kayboldu.' );
$first_model->delete( true );
$second_model->delete( true );
$expect( 'none' === $ask( 'bulunmaz' . wp_rand() )['kind'] && 'empty' === $ask( '  ' )['kind'], 'Olmayan söze cevap verdi.' );
foreach ( [ 'Bugün ne kadar sattım?' => 'sales', 'bu ayki ciro' => 'sales', 'dün ne kadar sattım' => 'yesterday', 'Hangi ürünlerin stoğu azaldı?' => 'low', 'kargo bekleyenler' => 'ready', 'bekleyen havaleler' => 'unpaid', 'iade isteyen var mı' => 'refunds', 'mesajlar' => 'talks', 'son siparişler' => 'latest', 'en çok satan ürün' => 'best', 'kargo ücretim' => 'pages', 'mağazamı göster' => 'visit' ] as $q => $kind ) {
	$expect( $kind === $ask( $q )['kind'], 'Yanlış anladı: ' . $q, $ask( $q )['kind'] );
}

$expect( 'none' === $ask( 'günay dünya yaprak zaman' )['kind'] || [] !== ( $ask( 'günay dünya yaprak zaman' )['products'] ?? $ask( 'günay dünya yaprak zaman' )['customers'] ?? [] ), 'Adı komut sandı.' );

// A sentence alone never changes anything.
$price = static fn( $product ) => [ (float) wc_get_product( $product->get_id() )->get_regular_price(), (float) wc_get_product( $product->get_id() )->get_sale_price() ];
$plan  = $ask( 'Zümrüdüanka kupasının fiyatını 950 yap' );
$expect( 'price' === $plan['kind'] && 100.0 === $plan['from'] && 950.0 === $plan['to'] && 850 === $plan['jump'] && [ 100.0, 0.0 ] === $price( $cup ), 'Fiyat sorusu yanlış ya da onaysız değişti.', $plan );
$expect( 'which' === $ask( 'zümrüdüanka fiyatını 950 yap' )['kind'], 'İki üründen birini kendi seçti.' );
$expect( 950.0 === $ask( 'zümrüdüanka fiyatını 950 yap', $cup->get_id() )['to'], 'Seçilen ürünle devam etmedi.' );
foreach ( [ 'kupasına yüzde 10 zam yap' => 110.0, 'kupasının fiyatını 12 lira artır' => 112.0, 'kupasının fiyatını 90 liraya indir' => 90.0, 'kupasının fiyatını 1.250,50 yap' => 1250.5, 'kupasına %15 indirim yap' => 85.0, 'kupasına 20 lira indirim yap' => 80.0 ] as $q => $to ) {
	$expect( $to === ( $ask( 'Zümrüdüanka ' . $q )['to'] ?? null ), 'Tutar yanlış: ' . $q, $ask( 'Zümrüdüanka ' . $q ) );
}
$expect( 'toolow' === $ask( 'Zümrüdüanka kupasının fiyatını 100 lira düşür' )['kind'], 'Fiyat sıfıra indi.' );
$expect( 'toomuch' === $ask( 'Zümrüdüanka kupasına yüzde 95 indirim' )['kind'] && 'toomuch' === $ask( 'yüzde 100 indirim kuponu' )['kind'], 'Aşırı indirim kabul edildi.' );
$expect( 'every' === $ask( 'bütün ürünlere yüzde 10 zam yap' )['kind'], 'Toplu fiyat için soru sormadı.' );

// Yes, then take it back.
[ $status, $done ] = $do( $plan['plan'] );
$expect( 200 === $status && [ 950.0, 0.0 ] === $price( $cup ), 'Onaylanan fiyat yazılmadı.', $done );
$expect( 409 === $do( $plan['plan'] )[0], 'Eski ekrandan ikinci onay geçti.' );
$expect( 200 === $do( $done['back'] )[0] && [ 100.0, 0.0 ] === $price( $cup ), 'Fiyat geri alınmadı.' );
$sale = $ask( 'Zümrüdüanka tabağının fiyatını 120 yap' );
$expect( $sale['off'] && 150.0 === $sale['from'], 'İndirimli ürünün görünen fiyatı alınmadı.', $sale );
$done = $do( $sale['plan'] )[1];
$expect( [ 200.0, 120.0 ] === $price( $plate ) && 200 === $do( $done['back'] )[0] && [ 200.0, 150.0 ] === $price( $plate ), 'İndirimli fiyat ya da geri alma yanlış.', $price( $plate ) );
$plan = $ask( 'Kızılırmak gömleğinin fiyatını 350 yap' );
$done = $do( $plan['plan'] )[1];
$expect( [ '350', '350' ] === array_map( static fn( $id ) => (string) (float) wc_get_product( $id )->get_regular_price(), array_values( $sizes ) ), 'Seçeneklerin fiyatı birlikte değişmedi.' );
$do( $done['back'] );
$expect( 300.0 === (float) wc_get_product( $sizes['M'] )->get_regular_price(), 'Seçeneklerin fiyatı geri alınmadı.' );

// Stock: an option has to be named; what was sold meanwhile is not overwritten.
$expect( 'which' === $ask( 'kızılırmak gömleğinin stoğuna 10 ekle' )['kind'], 'Beden sormadı.' );
$plan = $ask( 'kızılırmak gömleğinin M stoğuna 10 ekle' );
$expect( 'stock' === $plan['kind'] && 4 === $plan['from'] && 14 === $plan['to'], 'Stok hesabı yanlış.', $plan );
wc_update_product_stock( $sizes['M'], 1, 'decrease' );
$expect( 409 === $do( $plan['plan'] )[0] && 3 === (int) wc_get_product( $sizes['M'] )->get_stock_quantity(), 'Aradaki satışın üstüne yazdı.' );
$done = $do( $ask( 'kızılırmak gömleğinin M stoğuna 10 ekle' )['plan'] );
$expect( 200 === $done[0] && 13 === (int) wc_get_product( $sizes['M'] )->get_stock_quantity() && 4 === (int) wc_get_product( $sizes['S'] )->get_stock_quantity(), 'Stok yazılmadı ya da öbür beden değişti.' );
$expect( 'short' === $ask( 'Zümrüdüanka kupasının stoğundan 500 çıkar' )['kind'], 'Stok eksiye indi.' );
$expect( 400 === $do( [ 'do' => 'stock', 'id' => $cup->get_id(), 'set' => [ 'stock' => -3 ], 'seen' => [ 'stock' => $base ] ] )[0], 'Eksi stok yazıldı.' );

$plan = $ask( 'Zümrüdüanka kupasını yayından kaldır' );
$done = $do( $plan['plan'] )[1];
$expect( 'draft' === get_post_status( $cup->get_id() ) && 200 === $do( $done['back'] )[0] && 'publish' === get_post_status( $cup->get_id() ), 'Görünürlük değişmedi ya da geri gelmedi.' );

$coupon = $ask( 'yüzde 15 indirim kuponu oluştur' );
$done   = $do( $coupon['plan'] )[1];
$expect( 15.0 === (float) ( new WC_Coupon( $done['coupon'] ) )->get_amount() && 'percent' === ( new WC_Coupon( $done['coupon'] ) )->get_discount_type(), 'Kupon açılmadı.', $done );
$expect( $coupon['code'] !== $ask( 'yüzde 15 indirim kuponu oluştur' )['code'], 'Aynı kod ikinci kez önerildi.' );
$expect( 200 === $do( $done['back'] )[0] && 'publish' !== get_post_status( $done['coupon'] ), 'Kupon geri alınmadı.' );

$link = $ask( 'Zümrüdüanka kupası ve kızılırmak gömleği M için ödeme linki' );
$expect( 'link' === $link['kind'] && [ $cup->get_id(), $sizes['M'] ] == array_values( array_intersect( [ $cup->get_id(), $sizes['M'] ], $ids( $link['lines'] ) ) ), 'Ödeme linki yanlış.', $link );

// Money, cancelling and deleting are shown the way, not done; the shop only where it is allowed.
foreach ( [ 'Işıl’ın parasını iade et', 'Işıl’ın siparişini iptal et', 'zümrüdüanka kupasını sil' ] as $q ) {
	$expect( 'hands' === $ask( $q )['kind'] && ! isset( $ask( $q )['plan'] ), 'Kendisi yapmaya kalktı: ' . $q );
}
$expect( 'approve' === $ask( 'şakrebin havalesini onayla' )['kind'] && 'on-hold' === wc_get_order( $wire->get_id() )->get_status(), 'Havaleyi onayladı.' );
foreach ( [ 'refund', 'cancel', 'delete', '' ] as $name ) {
	$expect( 400 === $do( [ 'do' => $name, 'id' => $paid->get_id() ] )[0], 'Bilinmeyen iş kabul edildi: ' . $name );
}
add_filter( 'codela_store_app_opens', '__return_false' );
$expect( 'closed' === $ask( 'mağazayı kapat' )['kind'] && 409 === $do( [ 'do' => 'open', 'id' => 0, 'set' => [ 'open' => false ], 'seen' => [ 'open' => true ] ] )[0], 'Kapalı yetkiyle mağaza kapandı.' );
remove_filter( 'codela_store_app_opens', '__return_false' );

// Someone who sees orders but not products finds no product here and changes none.
$less = static function ( $caps ) { unset( $caps['edit_products'], $caps['edit_others_products'], $caps['publish_shop_coupons'] ); return $caps; };
add_filter( 'user_has_cap', $less, PHP_INT_MAX );
$expect( empty( $ask( $cup->get_name() )['products'] ), 'Tam adla ürün yetkisi aşılmamalı.' );
$expect( ! in_array( $ask( 'zümrüdüanka' )['kind'], [ 'products', 'price' ], true ), 'Ürün yetkisi olmayana ürün gösterdi.' );
$expect( 200 !== $do( [ 'do' => 'price', 'id' => $cup->get_id(), 'set' => [ 'price' => '1', 'sale' => '' ], 'seen' => [ 'price' => '100', 'sale' => '' ] ] )[0] && [ 100.0, 0.0 ] === $price( $cup ), 'Ürün yetkisi olmadan fiyat değişti.' );
$expect( 200 !== $do( $coupon['plan'] )[0], 'Kupon yetkisi olmadan kupon açıldı.' );
remove_filter( 'user_has_cap', $less, PHP_INT_MAX );

foreach ( [ $paid, $wire ] as $one ) { $one->delete( true ); }
foreach ( [ $cup, $plate, $shirt ] as $one ) { wc_get_product( $one->get_id() )->delete( true ); }
wp_delete_post( $done['coupon'] ?? 0, true );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
WP_CLI::success( "Brain kabulü geçti ($checked kontrol)." );
