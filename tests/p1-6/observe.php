<?php
// Temporary CI site only. Do not contact a customer or run an online gateway.
defined( 'ABSPATH' ) || exit;
if ( 'kurulum_ci' !== DB_NAME || 'http://127.0.0.1:8896' !== WP_HOME ) { exit; }
add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'woocommerce_available_payment_gateways', static function ( $methods ) {
    return array_intersect_key( $methods, [ 'cod' => true ] );
}, PHP_INT_MAX );
foreach ( [ 'woocommerce_reduce_order_stock', 'woocommerce_order_status_completed', 'woocommerce_order_status_processing' ] as $event ) {
    add_action( $event, static function ( $order ) use ( $event ) {
        $ids = get_option( 'p16_' . $event, [] );
        $ids[] = is_object( $order ) ? $order->get_id() : (int) $order;
        update_option( 'p16_' . $event, $ids, false );
    } );
}
