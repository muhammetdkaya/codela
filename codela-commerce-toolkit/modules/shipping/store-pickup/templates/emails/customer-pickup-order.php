<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email templates receive unprefixed template variables and invoke WooCommerce email hooks.
/**
 * "Your order is ready", HTML. A theme may bring its own as woocommerce/emails/customer-pickup-order.php.
 *
 * @var WC_Order $order
 * @var array    $where { address, hours }
 * @var string   $email_heading
 * @var string   $additional_content
 * @var bool     $sent_to_admin
 * @var bool     $plain_text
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
<p><?php esc_html_e( 'Your order is ready. You can collect it here:', 'codela-commerce-toolkit' ); ?></p>
<p><strong><?php echo nl2br( esc_html( $where['address'] ) ); ?></strong><?php echo '' === $where['hours'] ? '' : '<br>' . esc_html( $where['hours'] ); ?></p>

<?php
do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );
do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
do_action( 'woocommerce_email_footer', $email );
