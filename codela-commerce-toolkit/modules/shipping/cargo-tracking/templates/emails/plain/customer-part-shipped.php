<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email templates receive unprefixed template variables and invoke WooCommerce email hooks.
/** "A part of your order is on its way", plain text. The variables are those of the HTML one. */
defined( 'ABSPATH' ) || exit;

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";
/* translators: %s: customer first name */
echo sprintf( esc_html__( 'Hi %s,', 'codela-commerce-toolkit' ), esc_html( $order->get_billing_first_name() ) ) . "\n\n";
echo esc_html__( 'These have been handed to the carrier:', 'codela-commerce-toolkit' ) . "\n";
foreach ( $parcel['items'] as $item ) {
	echo '- ' . esc_html( $item['name'] . ' × ' . $item['qty'] ) . "\n";
}
if ( '' !== $parcel['tracking'] ) {
	echo "\n" . esc_html( trim( $parcel['firm'] . ' ' . $parcel['tracking'] ) ) . "\n" . esc_url( $parcel['url'] ) . "\n";
}
echo "\n" . esc_html__( 'The rest is being prepared and will follow in another parcel.', 'codela-commerce-toolkit' ) . "\n";
echo esc_url( $order->get_view_order_url() ) . "\n";
if ( $additional_content ) {
	echo "\n" . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}
echo "\n" . wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
