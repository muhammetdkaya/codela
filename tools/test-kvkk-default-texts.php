<?php
/**
 * P2-1: Turkish default distance sales agreement and pre-information form.
 *   wp eval-file tools/test-kvkk-default-texts.php
 * Runs on a throwaway store (CI): it sets the Türkiye region, tries the stored
 * values a store can hold, renders both texts for a real order, and puts the
 * region and the KVKK settings back as they were.
 */
use Codela\Modules\Kvkk\Module;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$fail = static function ( string $message ) { WP_CLI::error( 'Sözleşme metinleri: ' . $message ); };
$expect = static function ( $condition, string $message ) use ( $fail ) { if ( ! $condition ) { $fail( $message ); } };

if ( ! class_exists( Module::class ) ) { require_once CODELA_PLUGIN_DIR . 'modules/kvkk/class-module.php'; }
$global_before = get_option( 'codela_settings', [] );
$kvkk_before   = get_option( 'codela_kvkk_settings', null );
$order_id      = 0;
$restore = static function () use ( $global_before, $kvkk_before, &$order_id ) {
	update_option( 'codela_settings', $global_before );
	null === $kvkk_before ? delete_option( 'codela_kvkk_settings' ) : update_option( 'codela_kvkk_settings', $kvkk_before, false );
	if ( $order_id && ( $order = wc_get_order( $order_id ) ) ) { $order->delete( true ); }
};
register_shutdown_function( $restore );

$settings = is_array( $global_before ) ? $global_before : [];
$settings['region'] = 'TR';
update_option( 'codela_settings', $settings );
$expect( 'TR' === codela_get_site_region(), 'Türkiye bölgesi seçilemedi.' );

$module = new Module( null );
$store  = static function ( array $values ) {
	update_option( 'codela_kvkk_settings', function_exists( 'codela_b64_serialize' ) ? codela_b64_serialize( $values ) : $values, false );
};
$ms_new = codela_kvkk_tr_distance_sales_text();
$ob_new = codela_kvkk_tr_pre_information_text();

// 1. Nothing stored: the current defaults.
delete_option( 'codela_kvkk_settings' );
$s = $module->get_settings();
$expect( $ms_new === $s['mesafeli_satis'] && $ob_new === $s['on_bilgilendirme'], 'Boş ayarda yeni varsayılan gelmedi.' );

// 2. Every earlier default, as stored and with Windows line ends: the current defaults.
foreach ( [ 'mesafeli_satis', 'on_bilgilendirme' ] as $kind ) {
	foreach ( codela_kvkk_legacy_default_texts( $kind ) as $i => $legacy ) {
		foreach ( [ $legacy, str_replace( "\n", "\r\n", $legacy ) . "\n" ] as $variant ) {
			$store( [ $kind => $variant ] );
			$s = $module->get_settings();
			$expect( ( 'mesafeli_satis' === $kind ? $ms_new : $ob_new ) === $s[ $kind ], "Eski varsayılan {$kind} #{$i} yenilenmedi." );
		}
	}
}

// 3. An owner's own text stays exactly as written, even one word away from an earlier default.
$custom = str_replace( '14 gün', '15 gün', codela_kvkk_legacy_default_texts( 'mesafeli_satis' )[0] );
$store( [ 'mesafeli_satis' => $custom, 'on_bilgilendirme' => 'Kendi formum {{products}}' ] );
$s = $module->get_settings();
$expect( false !== strpos( $s['mesafeli_satis'], '15 gün' ) && 'Kendi formum {{products}}' === $s['on_bilgilendirme'], 'Mağaza sahibinin metni değiştirildi.' );

// 4. Both texts for a real order: no token left, the 2026 items present.
delete_option( 'codela_kvkk_settings' );
$product = wc_get_products( [ 'limit' => 1, 'status' => 'publish', 'type' => 'simple' ] )[0] ?? null;
$expect( (bool) $product, 'Mağazada ürün yok.' );
$order = wc_create_order();
$order->add_product( $product, 1 );
$order->set_address( [ 'first_name' => 'Deneme', 'last_name' => 'Alıcı', 'email' => 'sozlesme@example.test', 'phone' => '5550000000', 'address_1' => 'Deneme Sokak 1', 'city' => 'İstanbul', 'state' => 'TR34', 'postcode' => '34000', 'country' => 'TR' ], 'billing' );
$shipping = new WC_Order_Item_Shipping();
$shipping->set_method_title( 'Kargo' );
$shipping->set_total( 129 );
$order->add_item( $shipping );
$order->set_payment_method_title( 'Kapıda ödeme' );
$order->calculate_totals();
$order->save();
$order_id = $order->get_id();

$ctx    = ( function ( $order ) { return $this->get_order_context( $order ); } )->call( $module, $order );
$render = function ( string $text ) use ( $ctx ) { return $this->replace_tokens( $text, $ctx ); };
$s = $module->get_settings();
foreach ( [ 'mesafeli_satis' => [ 'teslim aldığı günden', 'kargo firması belirlememiştir', 'arabulucuya', 'en geç 30 gün' ], 'on_bilgilendirme' => [ 'teslim aldığı günden', 'kargo firması belirlememiştir', 'arabulucuya', 'Kapıda ödeme', '15. maddesinde' ] ] as $kind => $phrases ) {
	$html = (string) Closure::bind( $render, $module, Module::class )( (string) $s[ $kind ] );
	$expect( false === strpos( $html, '{{' ) && false === strpos( $html, '{link:' ), "{$kind} içinde doldurulmamış alan kaldı." );
	$expect( false !== strpos( $html, $product->get_name() ) && false !== strpos( $html, 'codela-contract-table' ), "{$kind} sipariş ürünlerini göstermiyor." );
	foreach ( $phrases as $phrase ) {
		$expect( false !== mb_stripos( wp_strip_all_tags( $html ), $phrase ), "{$kind} içinde '{$phrase}' yok." );
	}
	$expect( false === strpos( $html, 'sözleşmenin kurulduğu tarihten' ), "{$kind} cayma süresini hâlâ sözleşme tarihinden başlatıyor." );
}

WP_CLI::success( 'Türkçe sözleşme metinleri: yeni varsayılan, eski varsayılanların yenilenmesi, sahibin metninin korunması ve sipariş içeriği doğru.' );
