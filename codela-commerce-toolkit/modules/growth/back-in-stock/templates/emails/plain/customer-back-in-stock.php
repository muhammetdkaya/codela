<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email templates receive unprefixed template variables and invoke WooCommerce email hooks.
/** "It is back in stock", plain text. The variables are those of the HTML one. */
defined( 'ABSPATH' ) || exit;

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";
echo esc_html__( 'You asked us to tell you when this product is back:', 'codela-commerce-toolkit' ) . "\n\n";
echo esc_html( wp_strip_all_tags( $product->get_name() ) ) . "\n" . esc_url( $product->get_permalink() ) . "\n\n";
echo esc_html__( 'We have deleted your email from this list. You will not hear about it again.', 'codela-commerce-toolkit' ) . "\n";
if ( $additional_content ) {
	echo "\n" . esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n";
}
echo "\n" . wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
