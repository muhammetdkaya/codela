<?php
defined( 'ABSPATH' ) || exit;
if ( 'kurulum_ci' !== DB_NAME || 'http://127.0.0.1:8896' !== WP_HOME || 'true' !== getenv( 'GITHUB_ACTIONS' ) ) { WP_CLI::error( 'Only the disposable CI site is supported.' ); }
$mode = $args[0] ?? '';
$check = static function ( $ok, $what ) { if ( ! $ok ) { WP_CLI::error( $what ); } };
$orders = wc_get_orders( [ 'return' => 'ids', 'limit' => -1, 'status' => array_merge( array_keys( wc_get_order_statuses() ), [ 'wc-checkout-draft' ] ) ] );
if ( 'setup' === $mode ) {
    $check( ! $orders && ! WC_Shipping_Zones::get_zones() && 'TRY' === get_woocommerce_currency(), 'Not an empty TRY checkout.' );
    $zone = new WC_Shipping_Zone();
    $zone->set_zone_name( 'P1-6' );
    $zone->add_location( 'TR', 'country' );
    $zone->save();
    $rate = $zone->add_shipping_method( 'flat_rate' );
    $check( $rate, 'No shipping rate' );
    update_option( 'woocommerce_flat_rate_' . $rate . '_settings', [ 'title' => 'Kargo', 'tax_status' => 'none', 'cost' => '50' ] );
    update_option( 'woocommerce_cod_settings', [ 'enabled' => 'yes', 'title' => 'Kapıda ödeme', 'enable_for_methods' => [], 'enable_for_virtual' => 'no' ] );
    update_option( 'woocommerce_coming_soon', 'no' );
    WC_Cache_Helper::get_transient_version( 'shipping', true );
    WP_CLI::line( 'P1-6 clean store: WP ' . get_bloginfo('version') . ', WC ' . WC_VERSION . ', Toolkit ' . CODELA_VERSION . ', Storefront ' . wp_get_theme()->get('Version') . ', orders=0' );
    return;
}
$products = wc_get_products( [ 'name' => 'Prova Seramik Vazo', 'status' => 'publish', 'limit' => 2 ] );
$check( 1 === count( $products ), 'Panel product missing or duplicated.' );
$product = $products[0];
$id = $product->get_id();
$check( ! get_post_meta( $id, '_codela_demo_key', true ) && (float) $product->get_price() === 600.0 && $product->managing_stock(), 'Invalid panel product' );
$data = [ 'stage' => $mode, 'product' => $id, 'stock' => (int) $product->get_stock_quantity(), 'orders' => count( $orders ) ];
if ( 'before' === $mode ) {
    $check( ! $orders && 10 === $data['stock'], 'Expected stock 10 and no orders.' );
} else {
    $oid = (int) ( $args[1] ?? 0 );
    $check( $oid && 1 === count( $orders ) && (int) $orders[0] === $oid, 'Unexpected order count or ID.' );
    $order = wc_get_order( $oid );
    $lines = array_values( $order->get_items() );
    $check( 1 === count( $lines ) && $id === $lines[0]->get_product_id() && 1 === (int) $lines[0]->get_quantity(), 'Unexpected order lines.' );
    $check( 'cod' === $order->get_payment_method() && 'TRY' === $order->get_currency() && ! $order->get_transaction_id(), 'Unexpected payment.' );
    $check( 600.0 === (float) $order->get_subtotal() && 50.0 === (float) $order->get_shipping_total() && 650.0 === (float) $order->get_total(), 'Wrong order total.' );
    if ( 'deliver' === $mode || 'repeat' === $mode ) {
        $check( $order->update_status( 'completed', 'P1-6 sentetik teslim denemesi' ), 'COD completion failed' );
        $order = wc_get_order( $oid );
    }
    $product = wc_get_product( $id );
    $data['stock'] = (int) $product->get_stock_quantity();
    $data += [ 'order' => $oid, 'method' => $order->get_payment_method(), 'amount' => $order->get_total(), 'currency' => $order->get_currency(), 'status' => $order->get_status(), 'paid_at' => $order->get_date_paid() ? $order->get_date_paid()->getTimestamp() : null ];
    foreach ( [ 'reduce_order_stock', 'order_status_processing', 'order_status_completed' ] as $event ) {
        $events = get_option( 'p16_woocommerce_' . $event, [] );
        $data[ $event ] = $events;
        $check( $events === ( 'checkout' === $mode && 'order_status_completed' === $event ? [] : [ $oid ] ), 'Unexpected event: ' . $event . ' ' . wp_json_encode( $events ) );
    }
    $check( 9 === $data['stock'] && 1 === (int) $lines[0]->get_meta( '_reduced_stock' ), 'Stock was not reduced exactly once.' );
    $check( ( 'checkout' === $mode ? 'processing' : 'completed' ) === $data['status'], 'Wrong status.' );
    if ( 'checkout' !== $mode ) { $check( $data['paid_at'], 'Missing completion timestamp.' ); }
    $data['edit'] = $order->get_edit_order_url();
}
WP_CLI::line( wp_json_encode( $data ) );
