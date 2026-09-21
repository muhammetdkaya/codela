<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email templates receive unprefixed template variables and invoke WooCommerce email hooks.
/**
 * Customer "Shipped" order email — HTML template.
 *
 * Overrideable in your theme at: woocommerce/emails/customer-kargoda-order.php
 *
 * @var WC_Order $order
 * @var string   $email_heading
 * @var string   $additional_content
 * @var bool     $sent_to_admin
 * @var bool     $plain_text
 * @var WC_Email $email
 */
defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<p><?php
    printf(
        /* translators: %s: customer first name */
        esc_html__( 'Hi %s,', 'codela-commerce-toolkit' ),
        esc_html( $order->get_billing_first_name() )
    );
?></p>

<p><?php esc_html_e( 'Great news! Your order is now on its way and has been handed to the carrier.', 'codela-commerce-toolkit' ); ?></p>

<?php do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email ); ?>

<?php do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email ); ?>

<?php do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email ); ?>

<?php if ( $additional_content ) : ?>
    <p><?php echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) ); ?></p>
<?php endif; ?>

<?php do_action( 'woocommerce_email_footer', $email ); ?>
