<?php
/**
 * P1-68 acceptance on a real WordPress: an order sent to its billing address keeps the district and the neighbourhood of the delivery.
 *   wp eval-file tools/test-checkout-delivery-wordpress.php
 */
use Codela\Includes\StoreAppApi;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'Teslimat adresi kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
require_once CODELA_PLUGIN_DIR . 'modules/checkout/address/class-module.php';
$module = new Codela\Modules\Address\Module( function_exists( 'codela_suite' ) ? codela_suite() : null );
$keep   = $_POST;
/** What the theme's checkout sends, then what WooCommerce hands to the filter: the delivery already copied from the bill. */
$run = static function ( bool $other, array $delivery ) use ( $module ): array {
	$bill  = [ 'billing_first_name' => 'Ela', 'billing_address_1' => 'Deneme Sok. 1', 'billing_city' => 'BAYINDIR', 'billing_neighborhood' => 'ALANKÖY', 'billing_state' => 'TR35' ];
	$_POST = $bill + $delivery + [ 'codela_address_billing_city' => 'BAYINDIR', 'codela_address_billing_neighborhood' => 'ALANKÖY', 'codela_address_shipping_city' => $delivery['shipping_city'] ?? '', 'codela_address_shipping_neighborhood' => $delivery['shipping_neighborhood'] ?? '' ];
	$sent  = $other ? $delivery : [ 'shipping_address_1' => 'Deneme Sok. 1', 'shipping_city' => 'BAYINDIR', 'shipping_neighborhood' => 'ALANKÖY', 'shipping_state' => 'TR35' ];
	$data  = $module->canonicalize_checkout_posted_address( $bill + $sent + [ 'ship_to_different_address' => $other ] );
	$order = new WC_Order();
	$module->save_order_meta( $order, $data );
	return [ $data['shipping_city'], $data['shipping_neighborhood'], StoreAppApi::neighborhood( $order, 'shipping' ), StoreAppApi::neighborhood( $order, 'billing' ) ];
};
$expect( [ 'BAYINDIR', 'ALANKÖY', 'ALANKÖY', 'ALANKÖY' ] === ( $seen = $run( false, [] ) ), 'Fatura adresine giden siparişte ilçe ya da mahalle kayboldu.', $seen );
$expect( [ 'ŞİŞLİ', 'MERKEZ', 'MERKEZ', 'ALANKÖY' ] === ( $seen = $run( true, [ 'shipping_address_1' => 'Başka Cad. 2', 'shipping_city' => 'ŞİŞLİ', 'shipping_neighborhood' => 'MERKEZ', 'shipping_state' => 'TR34' ] ) ), 'Başka adrese giden siparişin ilçesi değişti.', $seen );
$_POST = [ 'codela_address_shipping_city' => '' ];
$data  = $module->canonicalize_checkout_posted_address( [ 'billing_city' => 'BAYINDIR', 'ship_to_different_address' => false ] );
$expect( ! array_key_exists( 'shipping_address_1', $data ) && '' === ( $data['shipping_city'] ?? '' ), 'Kargosuz siparişe teslimat ilçesi yazıldı.', $data );
$_POST = $keep;
WP_CLI::success( "Teslimat adresi kabulü geçti: $checked denetim." );
