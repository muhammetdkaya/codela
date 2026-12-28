<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email templates receive unprefixed template variables and invoke WooCommerce email hooks.
/**
 * "A part of your order is on its way", HTML. A theme may bring its own as woocommerce/emails/customer-part-shipped.php.
 *
 * @var WC_Order $order
 * @var array    $parcel { items: [ { name, qty } ], firm, tracking, url }
 * @var string   $email_heading
 * @var string   $additional_content
 * @var WC_Email $email
 */
defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email );
?>
<p>
<?php
/* translators: %s: customer first name */
printf( esc_html__( 'Hi %s,', 'codela-commerce-toolkit' ), esc_html( $order->get_billing_first_name() ) );
?>
</p>
<p><?php esc_html_e( 'These have been handed to the carrier:', 'codela-commerce-toolkit' ); ?></p>
<ul>
	<?php foreach ( $parcel['items'] as $item ) : ?>
	<li><?php echo esc_html( $item['name'] . ' × ' . $item['qty'] ); ?></li>
	<?php endforeach; ?>
</ul>
<?php if ( '' !== $parcel['tracking'] ) : ?>
<p><strong><?php echo esc_html( trim( $parcel['firm'] . ' ' . $parcel['tracking'] ) ); ?></strong><?php echo $parcel['url'] ? '<br><a href="' . esc_url( $parcel['url'] ) . '">' . esc_html__( 'Track shipment', 'codela-commerce-toolkit' ) . '</a>' : ''; ?></p>
<?php endif; ?>
<p><?php esc_html_e( 'The rest is being prepared and will follow in another parcel.', 'codela-commerce-toolkit' ); ?></p>
<p><a href="<?php echo esc_url( $order->get_view_order_url() ); ?>"><?php esc_html_e( 'View order', 'codela-commerce-toolkit' ); ?></a></p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
do_action( 'woocommerce_email_footer', $email );
