<?php
namespace Codela\Modules\Email;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'email';

    private function get_default_templates(): array {
        return [];
    }

    public function init() {
        add_action( 'wp_ajax_codela_email_test_message', [ $this, 'ajax_test_message' ] );
        add_action( 'codela_canvas_action_email_send_order_summary_now', [ $this, 'handle_canvas_email_send_order_summary_now_action' ], 10, 5 );
    }

    protected function defaults(): array {
        return [
            'admin_email' => sanitize_email( (string) get_option( 'admin_email', '' ) ),
        ];
    }

    public function handle_save_settings(): void {
        // Explicit nonce check at handler entry (dispatcher also verifies — defense in depth).
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        $this->save_settings( [
            'admin_email' => sanitize_email( wp_unslash( $_POST['admin_email'] ?? '' ) ),
        ] );

        $this->redirect_back( 'codela-email', [ 'updated' => '1' ] );
    }

    /**
     * Subject and body lines of the admin order summary email. Shared by the
     * real send and the admin module preview.
     */
    public function build_order_summary( $order ): array {
        $order_id = (int) $order->get_id();
        $customer_name = trim( $order->get_formatted_billing_full_name() );
        if ( '' === $customer_name ) {
            $customer_name = __( 'Unknown customer', 'codela-commerce-toolkit' );
        }

        $subject = sprintf(
            /* translators: %d: order id. */
            __( 'Order Summary #%d', 'codela-commerce-toolkit' ),
            $order_id
        );

        $lines   = [];
        $lines[] = sprintf(
            /* translators: %d: order id. */
            __( 'Order ID: #%d', 'codela-commerce-toolkit' ),
            $order_id
        );
        $lines[] = sprintf(
            /* translators: %s: order status. */
            __( 'Status: %s', 'codela-commerce-toolkit' ),
            function_exists( 'codela_get_wc_order_status_name_safe' ) ? codela_get_wc_order_status_name_safe( $order->get_status() ) : $order->get_status()
        );
        $lines[] = sprintf(
            /* translators: %s: customer name. */
            __( 'Customer: %s', 'codela-commerce-toolkit' ),
            $customer_name
        );
        $lines[] = sprintf(
            /* translators: %s: customer email. */
            __( 'Email: %s', 'codela-commerce-toolkit' ),
            (string) $order->get_billing_email()
        );
        $lines[] = sprintf(
            /* translators: %s: customer phone. */
            __( 'Phone: %s', 'codela-commerce-toolkit' ),
            (string) $order->get_billing_phone()
        );
        $lines[] = sprintf(
            /* translators: %s: order total. */
            __( 'Total: %s', 'codela-commerce-toolkit' ),
            wp_strip_all_tags( $order->get_formatted_order_total() )
        );
        $lines[] = sprintf(
            /* translators: %s: payment method title. */
            __( 'Payment Method: %s', 'codela-commerce-toolkit' ),
            (string) $order->get_payment_method_title()
        );
        $lines[] = sprintf(
            /* translators: %s: created date. */
            __( 'Created At: %s', 'codela-commerce-toolkit' ),
            $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d H:i' ) : ''
        );

        $items = [];
        foreach ( $order->get_items() as $item ) {
            $items[] = sprintf(
                /* translators: 1: item quantity, 2: item name. */
                __( '%1$s x %2$s', 'codela-commerce-toolkit' ),
                (string) $item->get_quantity(),
                $item->get_name()
            );
        }

        if ( ! empty( $items ) ) {
            $lines[] = '';
            $lines[] = __( 'Items:', 'codela-commerce-toolkit' );
            foreach ( $items as $item_line ) {
                $lines[] = '- ' . $item_line;
            }
        }

        return [ 'subject' => $subject, 'lines' => $lines ];
    }

    public function send_api_message( string $to, string $message, string $subject = '' ) {
        $to      = sanitize_email( $to );
        $message = trim( wp_kses_post( $message ) );
        $subject = $this->sanitize_subject( $subject );

        if ( '' === $to || ! is_email( $to ) ) {
            return __( 'Invalid email address.', 'codela-commerce-toolkit' );
        }

        if ( '' === $message ) {
            return __( 'Email message is empty.', 'codela-commerce-toolkit' );
        }

        if ( '' === $subject ) {
            $subject = __( 'Notification', 'codela-commerce-toolkit' );
        }

        // A plain text message keeps its lines: the letter is sent as HTML.
        $body = $message === wp_strip_all_tags( $message ) ? nl2br( $message ) : $message;
        $sent = wp_mail( $to, $subject, $body, [ 'Content-Type: text/html; charset=UTF-8' ] );

        return true === $sent ? true : __( 'Email could not be sent.', 'codela-commerce-toolkit' );
    }

    public function ajax_test_message() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized.', 'codela-commerce-toolkit' ) );
        }

        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) ), 'codela_email_test' ) ) {
            wp_send_json_error( __( 'Security error.', 'codela-commerce-toolkit' ) );
        }

        if ( $this->is_test_rate_limited() ) {
            wp_send_json_error( __( 'Please wait before sending another test message.', 'codela-commerce-toolkit' ) );
        }

        $email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
        if ( '' === $email || ! is_email( $email ) ) {
            wp_send_json_error( __( 'Please enter a valid email address.', 'codela-commerce-toolkit' ) );
        }

        $result = \Codela\Modules\Notifications\Module::notify( [
            'channel'        => 'email',
            'to'             => $email,
            'subject'        => __( 'Email notification test', 'codela-commerce-toolkit' ),
            'message'        => __( 'Email notification test completed successfully.', 'codela-commerce-toolkit' ),
            'source'         => 'email',
            'recipient_type' => 'admin',
            'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
            'event_id'       => 'email-test-' . time(),
        ] );

        ( true === $result || 'queued' === $result )
            ? wp_send_json_success( __( 'Test email sent successfully.', 'codela-commerce-toolkit' ) )
            : wp_send_json_error( is_string( $result ) ? $result : __( 'Email could not be sent.', 'codela-commerce-toolkit' ) );
    }

    private function send_order_summary_now( int $order_id ) {
        if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
            return new \WP_Error(
                'email_order_summary_missing_order',
                __( 'Order summary email action requires a valid linked order.', 'codela-commerce-toolkit' )
            );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error(
                'email_order_summary_invalid_order',
                __( 'Linked order could not be loaded for the order summary email action.', 'codela-commerce-toolkit' )
            );
        }

        $settings    = $this->get_settings();
        $admin_email = sanitize_email( (string) ( $settings['admin_email'] ?? '' ) );

        if ( '' === $admin_email || ! is_email( $admin_email ) ) {
            return new \WP_Error(
                'email_order_summary_missing_admin_email',
                __( 'Order summary email action requires a valid configured admin recipient email.', 'codela-commerce-toolkit' )
            );
        }

        $summary = $this->build_order_summary( $order );
        $subject = $summary['subject'];
        $lines   = $summary['lines'];

        $sent = \Codela\Modules\Notifications\Module::notify( [
            'channel'        => 'email',
            'to'             => $admin_email,
            'subject'        => $subject,
            'message'        => implode( "\n", $lines ),
            'source'         => 'canvas_email_order_summary',
            'recipient_type' => 'admin',
            'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
            'order_id'       => $order_id,
            'event_id'       => 'email-order-summary-' . $order_id . '-' . time(),
        ] );

        if ( true !== $sent && 'queued' !== $sent ) {
            return new \WP_Error(
                'email_order_summary_send_failed',
                is_string( $sent ) ? $sent : __( 'Order summary email could not be sent.', 'codela-commerce-toolkit' )
            );
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'email', 'canvas_order_summary_sent', $order_id, [
                'title'    => sprintf(
                    /* translators: 1: order id, 2: admin email. */
                    __( 'Order summary for #%1$d emailed to %2$s by canvas automation.', 'codela-commerce-toolkit' ),
                    $order_id,
                    $admin_email
                ),
                'severity' => 'success',
                'category' => 'notifications',
                'status'   => true === $sent ? 'sent' : 'queued',
            ] );
        }

        $order->add_order_note(
            sprintf(
                /* translators: %s: admin email recipient. */
                __( 'Order summary email sent to %s by automation canvas.', 'codela-commerce-toolkit' ),
                $admin_email
            )
        );

        return true;
    }

    public function handle_canvas_email_send_order_summary_now_action( array $node, string $event, array $payload ) : void {
        $order_id = absint( $payload['order']['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Order summary email action requires payload.order.id.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->send_order_summary_now( $order_id );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message()
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %d: order id. */
                __( 'Order summary email sent for order #%d.', 'codela-commerce-toolkit' ),
                $order_id
            )
        );
    }

    private function is_test_rate_limited(): bool {
        $uid = get_current_user_id();
        $key = 'codela_email_test_limit_' . ( $uid > 0 ? $uid : 'guest' );

        if ( get_transient( $key ) ) {
            return true;
        }

        set_transient( $key, 1, MINUTE_IN_SECONDS );
        return false;
    }

    private function sanitize_subject( string $subject ): string {
        $subject = sanitize_text_field( $subject );
        return trim( str_replace( [ "\r", "\n" ], ' ', $subject ) );
    }
}
