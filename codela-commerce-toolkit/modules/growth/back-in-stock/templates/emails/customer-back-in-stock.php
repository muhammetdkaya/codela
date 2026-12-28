<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email templates receive unprefixed template variables and invoke WooCommerce email hooks.
/**
 * "It is back in stock", HTML. A theme may bring its own as woocommerce/emails/customer-back-in-stock.php.
 *
 * @var WC_Product $product
 * @var string     $email_heading
 * @var string     $additional_content
 * @var WC_Email   $email
 */
defined( 'ABSPATH' ) || exit;

$image = wp_get_attachment_image_url( (int) $product->get_image_id(), 'woocommerce_thumbnail' );
$link  = $product->get_permalink();
do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p><?php esc_html_e( 'You asked us to tell you when this product is back:', 'codela-commerce-toolkit' ); ?></p>
<?php if ( $image ) : ?>
<p><a href="<?php echo esc_url( $link ); ?>"><img src="<?php echo esc_url( $image ); ?>" alt="" width="180" style="width:180px;max-width:100%;height:auto;border-radius:8px"></a></p>
<?php endif; ?>
<p><strong><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( wp_strip_all_tags( $product->get_name() ) ); ?></a></strong><br><?php echo wp_kses_post( $product->get_price_html() ); ?></p>
<p><a href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'See the product', 'codela-commerce-toolkit' ); ?></a></p>
<p><small><?php esc_html_e( 'We have deleted your email from this list. You will not hear about it again.', 'codela-commerce-toolkit' ); ?></small></p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
do_action( 'woocommerce_email_footer', $email );
