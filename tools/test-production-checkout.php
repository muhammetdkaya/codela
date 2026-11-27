<?php
/** Disposable WordPress/WooCommerce fixture only. No gateways or real customer data. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( 'WooCommerce' ) ) { throw new RuntimeException('WooCommerce CLI fixture required'); }
if ( wp_parse_url( home_url(), PHP_URL_HOST ) !== '127.0.0.1' || DB_NAME !== 'optional_ci' ) { throw new RuntimeException('Refusing non-fixture database'); }
function readiness_assert( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } }
$product = new WC_Product_Simple();
$product->set_name('Production readiness fixture');
$product->set_status('publish');
$product->set_regular_price('123.45');
$product->set_virtual(true);
$product->set_tax_status('none');
$product_id = $product->save();
try {
    if ( ! WC()->session ) { WC()->initialize_session(); }
    if ( ! WC()->cart ) { WC()->initialize_cart(); }
    WC()->cart->empty_cart();
    update_option('woocommerce_prices_include_tax','no');
    update_option('woocommerce_calc_taxes','no');
    // Untrusted request values should not set the catalog price or cart total.
    $_POST = ['price'=>'0.01','total'=>'0.01','order_total'=>'0.01','discount'=>'123.44','shipping_total'=>'0'];
    $key = WC()->cart->add_to_cart($product_id,2);
    readiness_assert( (bool)$key, 'Fixture product must be added');
    WC()->cart->calculate_totals();
    readiness_assert( abs((float)WC()->cart->get_total('edit')-246.90)<0.001, 'Cart total must come from server catalog price');
    $order_id = WC()->checkout()->create_order(['payment_method'=>'','billing_email'=>'fixture@example.test']);
    readiness_assert( ! is_wp_error($order_id) && $order_id, 'Native checkout must create fixture order');
    try {
        $order = wc_get_order($order_id);
        readiness_assert( abs((float)$order->get_total()-246.90)<0.001, 'Order must preserve authoritative amount');
        readiness_assert( ! $order->is_paid(), 'Fixture must never mark order paid');
        readiness_assert( count($order->get_items())===1, 'One server-created line item');
    } finally {
        $order = wc_get_order($order_id);
        if ($order) $order->delete(true);
    }
} finally {
    $_POST=[];
    if (WC()->cart) WC()->cart->empty_cart();
    $product->delete(true);
}
echo "Server-authoritative checkout fixture passed.\n";
