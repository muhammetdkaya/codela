<?php
namespace Codela\Modules\CargoTracking;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( class_exists( __NAMESPACE__ . '\\WC_Email_Customer_Kargoda_Order', false ) ) {
    return;
}

/**
 * Customer "Kargoda / In Transit" order status email.
 *
 * Registers under WooCommerce -> Settings -> Emails so the admin can
 * customise the subject and heading without touching code.
 * Triggered automatically when an order transitions to the shipped status.
 */
class WC_Email_Customer_Kargoda_Order extends \WC_Email {
    private function debug( string $label, array $payload = [] ): void {
        if ( ! defined( 'CODELA_FLOWBOARD_STATE_DEBUG' ) || ! CODELA_FLOWBOARD_STATE_DEBUG ) {
            return;
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log(
                'cargo-tracking',
                'email_debug',
                null,
                [
                    'title'   => 'Kargoda email debug: ' . $label,
                    'payload' => $payload,
                ]
            );
        }
    }

    public function __construct() {
        $this->id             = 'customer_kargoda_order';
        $this->customer_email = true;
        $this->title          = __( 'Order Shipped', 'codela-commerce-toolkit' );
        $this->description    = __( 'Sent to the customer when their order status changes to Shipped.', 'codela-commerce-toolkit' );
        $this->template_html  = 'emails/customer-kargoda-order.php';
        $this->template_plain = 'emails/plain/customer-kargoda-order.php';
        $this->template_base  = CODELA_PLUGIN_DIR . 'modules/shipping/cargo-tracking/templates/';
        $this->placeholders   = [
            '{order_date}'   => '',
            '{order_number}' => '',
        ];

        add_action( 'woocommerce_order_status_shipped_notification', [ $this, 'trigger' ], 10, 2 );
        add_action( 'woocommerce_order_status_kargoda_notification', [ $this, 'trigger' ], 10, 2 );

        parent::__construct();

        $this->debug(
            'REGISTERED',
            [
                'id'      => $this->id,
                'enabled' => $this->is_enabled() ? 1 : 0,
            ]
        );
    }

    public function get_default_subject(): string {
        return __( 'Your {site_title} order #{order_number} is on the way', 'codela-commerce-toolkit' );
    }

    public function get_default_heading(): string {
        return __( 'Your order is on the way', 'codela-commerce-toolkit' );
    }

    public function trigger( $order_id, $order = null ): void {
        $this->debug(
            'TRIGGER_START',
            [
                'order_id'       => is_numeric( $order_id ) ? (int) $order_id : 0,
                'order_arg_type' => is_object( $order_id ) ? get_class( $order_id ) : gettype( $order_id ),
                'incoming_order' => is_a( $order, 'WC_Order' ) ? 1 : 0,
            ]
        );

        $this->setup_locale();

        if ( is_a( $order_id, 'WC_Order' ) && ! is_a( $order, 'WC_Order' ) ) {
            $order    = $order_id;
            $order_id = $order->get_id();
        }

        if ( $order_id && ! is_a( $order, 'WC_Order' ) ) {
            $order = wc_get_order( $order_id );
        }

        if ( is_a( $order, 'WC_Order' ) ) {
            $this->object                         = $order;
            $this->recipient                      = $this->object->get_billing_email();
            $this->placeholders['{order_date}']   = wc_format_datetime( $this->object->get_date_created() );
            $this->placeholders['{order_number}'] = $this->object->get_order_number();
        }

        $this->debug(
            'TRIGGER_RESOLVED',
            [
                'order_id'  => is_a( $order, 'WC_Order' ) ? $order->get_id() : 0,
                'status'    => is_a( $order, 'WC_Order' ) ? $order->get_status() : '',
                'recipient' => (string) $this->get_recipient(),
                'enabled'   => $this->is_enabled() ? 1 : 0,
            ]
        );

        if ( $this->is_enabled() && $this->get_recipient() ) {
            $sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
            $this->debug(
                'SEND_RESULT',
                [
                    'order_id' => is_a( $order, 'WC_Order' ) ? $order->get_id() : 0,
                    'sent'     => $sent ? 1 : 0,
                    'subject'  => $this->get_subject(),
                ]
            );
        } else {
            $this->debug(
                'SEND_SKIPPED',
                [
                    'order_id'  => is_a( $order, 'WC_Order' ) ? $order->get_id() : 0,
                    'enabled'   => $this->is_enabled() ? 1 : 0,
                    'recipient' => (string) $this->get_recipient(),
                ]
            );
        }

        $this->restore_locale();
    }

    public function get_content_html(): string {
        return wc_get_template_html(
            $this->template_html,
            [
                'order'              => $this->object,
                'email_heading'      => $this->get_heading(),
                'additional_content' => $this->get_additional_content(),
                'sent_to_admin'      => false,
                'plain_text'         => false,
                'email'              => $this,
            ],
            '',
            $this->template_base
        );
    }

    public function get_content_plain(): string {
        return wc_get_template_html(
            $this->template_plain,
            [
                'order'              => $this->object,
                'email_heading'      => $this->get_heading(),
                'additional_content' => $this->get_additional_content(),
                'sent_to_admin'      => false,
                'plain_text'         => true,
                'email'              => $this,
            ],
            '',
            $this->template_base
        );
    }

    public function get_additional_content(): string {
        return $this->get_option( 'additional_content', __( 'Thanks for your order. Your package is on its way.', 'codela-commerce-toolkit' ) );
    }

    public function init_form_fields(): void {
        parent::init_form_fields();
        $this->form_fields['additional_content'] = [
            'title'       => __( 'Additional content', 'codela-commerce-toolkit' ),
            'description' => __( 'Text to appear below the main email content.', 'codela-commerce-toolkit' ),
            'css'         => 'width:400px; height:75px;',
            'placeholder' => __( 'N/A', 'codela-commerce-toolkit' ),
            'type'        => 'textarea',
            'default'     => $this->get_default_additional_content(),
            'desc_tip'    => true,
        ];
    }
}
