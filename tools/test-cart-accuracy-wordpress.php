<?php
/**
 * P1-3 cart accuracy: the WordPress side of the G02 comparison. Run with WP-CLI on a
 * throwaway store made by the setup recipe (CI); tools/test-cart-accuracy.cjs drives it.
 *   wp eval-file tools/test-cart-accuracy-wordpress.php hazirla <katalog.csv> <deneme-adresi> <yerel-url>
 *   wp eval-file tools/test-cart-accuracy-wordpress.php esik once|sonra
 *   wp eval-file tools/test-cart-accuracy-wordpress.php siparisler <id,id,...>
 *   wp eval-file tools/test-cart-accuracy-wordpress.php temizle
 *
 * "hazirla" adds one Türkiye shipping zone (free shipping from 1.500 TL first, 129 TL
 * flat rate second), a 100 TL fixed cart coupon and cash on delivery, and raises the
 * sample stock so 231 test orders fit. "temizle" deletes only what it added — the
 * test orders carry a synthetic address — and puts stock and settings back.
 */
if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }

const CODELA_G02_STATE     = 'codela_g02_cart_test';
const CODELA_G02_ZONE      = 'Codela G02 sepet testi';
const CODELA_G02_COUPON    = 'codela-g02-100';
const CODELA_G02_THRESHOLD = '1500';
const CODELA_G02_SHIPPING  = '129';
const CODELA_G02_DISCOUNT  = '100';
const CODELA_G02_STOCK     = 1000;


$mode = $args[0] ?? '';
$fail = static function ( string $message ) { WP_CLI::error( 'Sepet doğruluğu: ' . $message ); };
$kurus = static function ( $amount ): int { return (int) round( (float) $amount * 100 ); };

/** Catalog key → demo product or variation, as the demo installer marks them. */
$find = static function ( string $key ): ?WC_Product {
	foreach ( [ [ 'product', 'product' ], [ 'variation', 'product_variation' ] ] as [ $type, $post_type ] ) {
		$id = codela_theme_demo_post( $type, $key, $post_type );
		if ( $id ) { return wc_get_product( $id ) ?: null; }
	}
	return null;
};

if ( 'hazirla' === $mode ) {
	$email = (string) ( $args[2] ?? '' );
	$base = (string) ( $args[3] ?? '' );
	if ( ! preg_match( '/^g02-[a-f0-9]{24}@example\.test$/D', $email ) ) { $fail( 'Koşu adresi geçersiz.' ); }
	if ( ! in_array( wp_parse_url( $base, PHP_URL_HOST ), [ '127.0.0.1', 'localhost', '[::1]' ], true ) || untrailingslashit( home_url() ) !== $base ) {
		$fail( 'Yalnız WP-CLI ile aynı yerel deneme mağazası kullanılabilir.' );
	}
	if ( wc_get_coupon_id_by_code( CODELA_G02_COUPON ) ) { $fail( 'Deneme kupon kodu kullanımda.' ); }
	if ( get_option( CODELA_G02_STATE ) ) { $fail( 'Önceki koşunun kaydı duruyor; önce "temizle" çalıştırın.' ); }
	if ( WC_Shipping_Zones::get_zones() ) { $fail( 'Bu sitede kargo bölgesi var; test yalnız kurulum tarifinin boş mağazasında çalışır.' ); }
	if ( 'yes' === get_option( 'woocommerce_calc_taxes' ) ) { $fail( 'Vergi hesabı açık; G02 beklentileri vergisizdir.' ); }
	if ( 'TRY' !== get_woocommerce_currency() ) { $fail( 'Para birimi TRY değil.' ); }
	$csv = (string) ( $args[1] ?? '' );
	if ( ! is_readable( $csv ) ) { $fail( 'Katalog dosyası okunamadı: ' . $csv ); }

	$rows   = array_map( static function ( $line ) { return str_getcsv( $line, ';', '"', '' ); }, file( $csv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) );
	$header = array_map( static function ( $cell ) { return trim( preg_replace( '/^\xEF\xBB\xBF/', '', $cell ) ); }, array_shift( $rows ) );
	$state  = [ 'email' => $email, 'stock' => [], 'cod' => get_option( 'woocommerce_cod_settings', null ) ];
	$items  = [];
	foreach ( $rows as $row ) {
		$row     = array_combine( $header, $row );
		$product = $find( $row['Katalog anahtarı'] );
		if ( ! $product ) { $fail( 'Katalogdaki ürün mağazada yok: ' . $row['Katalog anahtarı'] ); }
		$variation = [];
		if ( $product->is_type( 'variation' ) ) {
			foreach ( $product->get_variation_attributes( false ) as $name => $value ) {
				$variation[] = [ 'attribute' => wc_attribute_label( $name, wc_get_product( $product->get_parent_id() ) ), 'value' => $value ];
			}
		}
		$items[ $row['Seçenek kodu'] ] = [
			'id'        => $product->get_id(),
			'variation' => $variation,
			'name'      => $product->get_name(),
			'price'     => $kurus( $product->get_price() ),
		];
		if ( $product->managing_stock() && ! isset( $state['stock'][ $product->get_id() ] ) ) {
			$state['stock'][ $product->get_id() ] = $product->get_stock_quantity();
		}
	}

	// Finish checking the entire catalog before changing any stock.
	foreach ( array_keys( $state['stock'] ) as $id ) {
		wc_update_product_stock( $id, CODELA_G02_STOCK );
	}
	$zone = new WC_Shipping_Zone();
	$zone->set_zone_name( CODELA_G02_ZONE );
	$zone->set_zone_order( 0 );
	$zone->add_location( 'TR', 'country' );
	$zone->save();
	$free = $zone->add_shipping_method( 'free_shipping' );
	$flat = $zone->add_shipping_method( 'flat_rate' );
	update_option( 'woocommerce_free_shipping_' . $free . '_settings', [ 'title' => 'Ücretsiz kargo', 'requires' => 'min_amount', 'min_amount' => CODELA_G02_THRESHOLD, 'ignore_discounts' => 'yes' ] );
	update_option( 'woocommerce_flat_rate_' . $flat . '_settings', [ 'title' => 'Kargo', 'tax_status' => 'none', 'cost' => CODELA_G02_SHIPPING ] );

	$coupon = new WC_Coupon();
	$coupon->set_code( CODELA_G02_COUPON );
	$coupon->set_discount_type( 'fixed_cart' );
	$coupon->set_amount( CODELA_G02_DISCOUNT );
	$coupon->set_description( 'P1-3 sepet doğruluğu testi' );
	$coupon->save();

	update_option( 'woocommerce_cod_settings', array_merge( is_array( $state['cod'] ) ? $state['cod'] : [], [ 'enabled' => 'yes', 'title' => 'Kapıda ödeme', 'enable_for_methods' => [], 'enable_for_virtual' => 'yes' ] ) );
	$state += [ 'zone' => $zone->get_id(), 'free' => $free, 'coupon' => $coupon->get_id() ];
	update_option( CODELA_G02_STATE, $state, false );
	WC_Cache_Helper::get_transient_version( 'shipping', true );

	WP_CLI::line( wp_json_encode( [
		'woocommerce' => WC_VERSION,
		'wordpress'   => get_bloginfo( 'version' ),
		'coupon'      => CODELA_G02_COUPON,
		'threshold'   => $kurus( CODELA_G02_THRESHOLD ),
		'shipping'    => $kurus( CODELA_G02_SHIPPING ),
		'discount'    => $kurus( CODELA_G02_DISCOUNT ),
		'items'       => $items,
	], JSON_UNESCAPED_UNICODE ) );
	return;
}

$state = get_option( CODELA_G02_STATE );
if ( ! is_array( $state ) ) { $fail( 'Hazırlık kaydı yok; önce "hazirla" çalıştırın.' ); }

if ( 'esik' === $mode ) {
	$when = $args[1] ?? '';
	if ( ! in_array( $when, [ 'once', 'sonra' ], true ) ) { $fail( 'Eşik "once" veya "sonra" olmalı.' ); }
	$key      = 'woocommerce_free_shipping_' . (int) $state['free'] . '_settings';
	$settings = (array) get_option( $key, [] );
	// "Apply minimum order rule before coupon discount" in WooCommerce's free shipping method.
	$settings['ignore_discounts'] = 'once' === $when ? 'yes' : 'no';
	update_option( $key, $settings );
	WC_Cache_Helper::get_transient_version( 'shipping', true );
	WP_CLI::success( 'Ücretsiz kargo eşiği kupondan ' . ( 'once' === $when ? 'önce' : 'sonra' ) . ' hesaplanıyor.' );
	return;
}

if ( 'siparisler' === $mode ) {
	$ids = array_filter( array_map( 'absint', explode( ',', (string) ( $args[1] ?? '' ) ) ) );
	$out = [];
	foreach ( $ids as $id ) {
		$order = wc_get_order( $id );
		if ( ! $order ) { $out[ $id ] = null; continue; }
		$out[ $id ] = [
			'status'   => $order->get_status(),
			'items'    => $kurus( $order->get_subtotal() ),
			'discount' => $kurus( $order->get_discount_total() ),
			'shipping' => $kurus( $order->get_shipping_total() ),
			'total'    => $kurus( $order->get_total() ),
			'methods'  => array_values( array_map( static function ( $item ) { return $item->get_method_id(); }, $order->get_shipping_methods() ) ),
			'coupons'  => $order->get_coupon_codes(),
			'payment'  => $order->get_payment_method(),
			'email'    => $order->get_billing_email(),
		];
	}
	WP_CLI::line( wp_json_encode( $out ) );
	return;
}

if ( 'temizle' === $mode ) {
	// Only the test's own orders: they all carry the synthetic test address.
	if ( ! preg_match( '/^g02-[a-f0-9]{24}@example\.test$/D', (string) ( $state['email'] ?? '' ) ) ) { $fail( 'Koşu adresi doğrulanamadı.' ); }
	$deleted = 0;
	foreach ( wc_get_orders( [ 'billing_email' => $state['email'], 'limit' => -1, 'status' => 'any' ] ) as $order ) {
		if ( $order->get_billing_email() !== $state['email'] ) { $fail( 'Koşu dışı sipariş korunuyor.' ); }
		$order->delete( true );
		$deleted++;
	}
	foreach ( $state['stock'] as $id => $quantity ) {
		$product = wc_get_product( $id );
		if ( $product ) { wc_update_product_stock( $product, (int) $quantity ); }
	}
	if ( ! empty( $state['coupon'] ) ) { wp_delete_post( (int) $state['coupon'], true ); }
	if ( ! empty( $state['zone'] ) ) { ( new WC_Shipping_Zone( (int) $state['zone'] ) )->delete(); }
	null === $state['cod'] ? delete_option( 'woocommerce_cod_settings' ) : update_option( 'woocommerce_cod_settings', $state['cod'] );
	delete_option( CODELA_G02_STATE );
	WC_Cache_Helper::get_transient_version( 'shipping', true );
	WP_CLI::success( "Test kayıtları kaldırıldı: {$deleted} sipariş; stok, kargo, kupon ve ödeme ayarı eski haline döndü." );
	return;
}

$fail( 'Bilinmeyen kip: ' . $mode );
