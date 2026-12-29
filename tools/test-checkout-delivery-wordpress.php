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
// P1-80: read the order again, as the PDF or a different WooCommerce screen would do.
require_once CODELA_PLUGIN_DIR . 'modules/checkout/checkout-pro/class-module.php';
// No identifiers are requested or stored in this fixture.
$company_only = static fn() => codela_b64_serialize( [ 'billing_show_business_id' => 0, 'billing_required_business_id' => 0, 'billing_show_personal_id' => 0 ] );
add_filter( 'pre_option_codela_checkout_pro_settings', $company_only );
$checkout = new Codela\Modules\CheckoutPro\Module( function_exists( 'codela_suite' ) ? codela_suite() : null );
foreach ( [ [ 'company', '', 'Örnek Kuruluş' ], [ 'company', 'Kayıtlı', 'Kayıtlı' ], [ 'individual', '', '' ] ] as [ $kind, $was, $wanted ] ) {
	$order = wc_create_order();
	$order->set_billing_country( 'TR' );
	$order->set_billing_company( $was );
	$order->save();
	$_POST = [ 'codela_customer_type' => $kind, 'codela_company_name' => 'Örnek Kuruluş' ];
	$checkout->save_checkout_fields_to_order( $order->get_id(), [] );
	$saved = wc_get_order( $order->get_id() );
	$expect( $wanted === $saved->get_billing_company(), 'Fatura unvanı kayboldu veya var olan unvanın üzerine yazıldı.' );
	$expect( ( 'company' === $kind ? 'Örnek Kuruluş' : '' ) === $saved->get_meta( '_codela_company_name' ), 'Codela unvanı beklenmedik şekilde değişti.' );
	$saved->delete( true );
}
remove_filter( 'pre_option_codela_checkout_pro_settings', $company_only );
$_POST = $keep;
WP_CLI::success( "Teslimat adresi kabulü geçti: $checked denetim." );
