<?php
namespace Codela\Modules\ReviewRequest;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug  = 'review-request';
    const CRON_HOOK  = 'codela_review_request_run';
    const META_SENT  = '_codela_rr_sent';
    const META_LAST_SENT = '_codela_rr_last_sent';

    public function init() {
        add_action( self::CRON_HOOK, [ $this, 'run_requests' ] );
        add_action( 'init', [ $this, 'maybe_schedule_cron' ] );
        add_action( 'codela_canvas_action_review_request_enabled_state', [ $this, 'handle_canvas_review_request_enabled_state_action' ], 10, 5 );
        add_action( 'codela_canvas_action_review_request_send_now', [ $this, 'handle_canvas_review_request_send_now_action' ], 10, 5 );
    }

    protected function defaults(): array {
        return [
            'enabled'               => 1,
            'delay_days'            => 7,
            'request_interval_days' => 7,
            'all_products'          => 1,
            'target_categories'     => [],
            'email_enabled'         => 1,
            'email_subject'         => __( 'How was your order?', 'codela-commerce-toolkit' ),
            'email_body'            => __( "Hello {billing_first_name},\n\nIt has been {days_since_order} days since order #{order_id} was completed.\n\nWould you share your experience? Your feedback helps us and other customers.\n\nLeave a review here:\n{review_url}\n\nThank you,\n{shop_name}", 'codela-commerce-toolkit' ),
            'whatsapp_enabled'      => 0,
            'whatsapp_msg'          => __( "Hello {billing_first_name},\n\nHow was order #{order_id}?\n\nPlease leave a review:\n{review_url}\n\nThank you,\n{shop_name}", 'codela-commerce-toolkit' ),
            'sms_enabled'           => 0,
            'sms_msg'               => function_exists( 'codela_region_default' ) ? codela_region_default( [ 'TR' => 'Merhaba {billing_first_name}, #{order_id} siparişiniz nasıldı? Yorum bırakın: {review_url} - {shop_name}', 'en' => 'Hello {billing_first_name}, how was your order #{order_id}? Leave a review: {review_url} - {shop_name}' ] ) : '',
            'max_requests'          => 1,
        ];
    }

    protected function panel_keys(): array {
        return [ 'all_products', 'target_categories', 'delay_days', 'max_requests', 'request_interval_days', 'email_enabled', 'email_subject', 'email_body', 'whatsapp_enabled', 'whatsapp_msg', 'sms_enabled', 'sms_msg' ];
    }

    protected function clean( array $in ): array {
        return [
            'enabled'               => ! empty( $in['enabled'] ) ? 1 : 0,
            'delay_days'            => max( 1, min( 90, absint( $in['delay_days'] ?? 7 ) ) ),
            'request_interval_days' => max( 1, min( 90, absint( $in['request_interval_days'] ?? 7 ) ) ),
            'all_products'          => ! empty( $in['all_products'] ) ? 1 : 0,
            'target_categories'     => array_map( 'absint', (array) ( $in['target_categories'] ?? [] ) ),
            'email_enabled'         => ! empty( $in['email_enabled'] ) ? 1 : 0,
            'email_subject'         => sanitize_text_field( $in['email_subject'] ?? '' ),
            'email_body'            => sanitize_textarea_field( $in['email_body'] ?? '' ),
            'whatsapp_enabled'      => ! empty( $in['whatsapp_enabled'] ) ? 1 : 0,
            'whatsapp_msg'          => sanitize_textarea_field( $in['whatsapp_msg'] ?? '' ),
            'sms_enabled'           => ! empty( $in['sms_enabled'] ) ? 1 : 0,
            'sms_msg'               => sanitize_textarea_field( $in['sms_msg'] ?? '' ),
            'max_requests'          => max( 1, min( 5, absint( $in['max_requests'] ?? 1 ) ) ),
        ];
    }

    protected function keep( array $s ): void {
        $this->save_settings( $s );
        if ( ! empty( $s['enabled'] ) ) {
            if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
                wp_schedule_event( time() + 600, 'daily', self::CRON_HOOK );
            }
        } else {
            wp_clear_scheduled_hook( self::CRON_HOOK );
        }
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-review-request', [ 'updated' => '1' ] );
    }

    public function maybe_schedule_cron() {
        $s = $this->get_settings();
        if ( ! empty( $s['enabled'] ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time() + 900, 'daily', self::CRON_HOOK );
        }
    }

    private function apply_canvas_review_request_enabled_state( string $target_state ) {
        $target_state = sanitize_key( $target_state );
        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error( 'invalid_review_request_state', __( 'Review request state action requires a valid target state.', 'codela-commerce-toolkit' ) );
        }

        $settings = $this->get_settings();
        $settings['enabled'] = ( 'active' === $target_state ) ? 1 : 0;
        $this->save_settings( $settings );

        if ( ! empty( $settings['enabled'] ) ) {
            if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
                wp_schedule_event( time() + 900, 'daily', self::CRON_HOOK );
            }
        } else {
            wp_clear_scheduled_hook( self::CRON_HOOK );
        }

        return true;
    }

    public function run_requests() : int {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) || ! function_exists( 'wc_get_orders' ) ) {
            return 0;
        }

        $delay_days    = max( 1, (int) ( $s['delay_days'] ?? 7 ) );
        $interval_days = max( 1, (int) ( $s['request_interval_days'] ?? $delay_days ) );
        $max_requests  = max( 1, min( 5, (int) ( $s['max_requests'] ?? 1 ) ) );
        $eligible_ts   = time() - ( $delay_days * DAY_IN_SECONDS );
        $repeat_ts     = time() - ( $interval_days * DAY_IN_SECONDS );

        $sent  = 0;
        $page  = 1;
        $limit = 100;

        do {
            $ids = wc_get_orders( [
                'status'       => [ 'completed' ],
                'date_created' => '<' . $eligible_ts,
                'limit'        => $limit,
                'page'         => $page,
                'orderby'      => 'date',
                'order'        => 'ASC',
                'return'       => 'ids',
            ] );

            foreach ( $ids as $order_id ) {
                $order = wc_get_order( $order_id );
                if ( ! $order ) {
                    continue;
                }

                $count = $this->get_request_count( $order );
                if ( $count >= $max_requests ) {
                    continue;
                }

                $last_sent_ts = $this->get_last_sent_timestamp( $order );
                if ( $last_sent_ts > 0 && $last_sent_ts > $repeat_ts ) {
                    continue;
                }

                $review_product_id = $this->resolve_review_product_id( $order, $s );
                if ( $review_product_id <= 0 ) {
                    continue;
                }

                $request_number = $count + 1;
                $ok = $this->send_review_request( $order, $s, $request_number, $review_product_id );
                if ( $ok ) {
                    $this->record_request_sent( $order, $request_number );
                    $order->add_order_note( __( 'Review invitation sent to customer.', 'codela-commerce-toolkit' ), false );
                    $sent++;
                }
            }

            $page++;
        } while ( is_array( $ids ) && count( $ids ) === $limit );

        return $sent;
    }

    private function send_review_request( $order, array $s, int $request_number = 1, int $review_product_id = 0 ) : bool {
        if ( ! $order instanceof \WC_Order ) {
            return false;
        }

        $review_product_id = $review_product_id > 0 ? $review_product_id : $this->resolve_review_product_id( $order, $s );
        if ( $review_product_id <= 0 ) {
            return false;
        }

        $tokens         = $this->build_tokens( $order, $review_product_id );
        $success        = false;
        $order_id       = (int) $order->get_id();
        $recipient_name = trim( (string) $order->get_billing_first_name() . ' ' . (string) $order->get_billing_last_name() );
        $unsubscribe_urls = [];
        foreach ( [ 'email', 'sms', 'whatsapp' ] as $channel ) {
            $unsubscribe_urls[ $channel ] = function_exists( 'codela_consent_unsubscribe_url' )
                ? codela_consent_unsubscribe_url( $order_id, $channel, 'review_request' )
                : '';
        }

        if ( ! class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            return false;
        }

        if ( ! empty( $s['email_enabled'] ) && $this->order_channel_allowed( $order, 'email' ) ) {
            $to = sanitize_email( (string) $order->get_billing_email() );
            if ( $to && is_email( $to ) ) {
                $message = $this->append_unsubscribe_instruction(
                    $this->replace_tokens( (string) ( $s['email_body'] ?? '' ), $tokens ),
                    (string) $unsubscribe_urls['email']
                );
                $result = \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'email',
                    'to'             => $to,
                    'subject'        => $this->replace_tokens( (string) ( $s['email_subject'] ?? '' ), $tokens ),
                    'message'        => $message,
                    'source'         => 'review-request',
                    'order_id'       => $order_id,
                    'recipient_type' => 'customer',
                    'recipient_name' => $recipient_name,
                    'event_id'       => $this->build_event_id( $order_id, $request_number, 'email' ),
                    'purpose'        => 'review_request',
                ] );
                if ( true === $result || 'queued' === $result ) {
                    $success = true;
                }
            }
        }

        $phone = $this->format_phone_number( $order->get_billing_phone() );

        if ( ! empty( $s['whatsapp_enabled'] ) && $phone && $this->order_channel_allowed( $order, 'whatsapp' ) ) {
            $message = $this->append_unsubscribe_instruction(
                $this->replace_tokens( (string) ( $s['whatsapp_msg'] ?? '' ), $tokens ),
                (string) $unsubscribe_urls['whatsapp']
            );
            $result = \Codela\Modules\Notifications\Module::notify( [
                'channel'        => 'whatsapp',
                'to'             => $phone,
                'message'        => $message,
                'source'         => 'review-request',
                'order_id'       => $order_id,
                'recipient_type' => 'customer',
                'recipient_name' => $recipient_name,
                'event_id'       => $this->build_event_id( $order_id, $request_number, 'whatsapp' ),
                'purpose'        => 'review_request',
            ] );
            if ( true === $result || 'queued' === $result ) {
                $success = true;
            }
        }

        if ( ! empty( $s['sms_enabled'] ) && $phone && $this->order_channel_allowed( $order, 'sms' ) ) {
            $message = $this->append_unsubscribe_instruction(
                $this->replace_tokens( (string) ( $s['sms_msg'] ?? '' ), $tokens ),
                (string) $unsubscribe_urls['sms']
            );
            $result = \Codela\Modules\Notifications\Module::notify( [
                'channel'        => 'sms',
                'to'             => $phone,
                'message'        => $message,
                'source'         => 'review-request',
                'order_id'       => $order_id,
                'recipient_type' => 'customer',
                'recipient_name' => $recipient_name,
                'event_id'       => $this->build_event_id( $order_id, $request_number, 'sms' ),
                'purpose'        => 'review_request',
            ] );
            if ( true === $result || 'queued' === $result ) {
                $success = true;
            }
        }

        if ( $success && function_exists( 'codela_webhooks_dispatch' ) ) {
            codela_webhooks_dispatch(
                'review.request_due',
                [
                    'order'    => codela_webhooks_order_payload( $order ),
                    'customer' => codela_webhooks_customer_payload( $order ),
                    'review'   => [
                        'url'            => (string) ( $tokens['{review_url}'] ?? home_url( '/' ) ),
                        'request_number' => $request_number,
                    ],
                ]
            );
        }

        return $success;
    }

    private function append_unsubscribe_instruction( string $message, string $url ): string {
        if ( '' === $url || false !== strpos( $message, $url ) ) {
            return $message;
        }
        return $message . "\n\n" . sprintf(
            /* translators: %s: purpose-specific unsubscribe URL. */
            __( 'To stop receiving review requests on this channel, use: %s', 'codela-commerce-toolkit' ),
            $url
        );
    }

    private function build_event_id( int $order_id, int $request_number, string $channel ): string {
        return 'review_request_' . $order_id . '_' . $request_number . '_' . sanitize_key( $channel );
    }

    private function order_channel_allowed( $order, string $channel ): bool {
        if ( ! $order instanceof \WC_Order ) {
            return false;
        }

        $meta_key = [
            'email'    => '_codela_comm_email',
            'sms'      => '_codela_comm_sms',
            'whatsapp' => '_codela_comm_whatsapp',
        ][ $channel ] ?? '';

        if ( '' === $meta_key ) {
            return false;
        }

        if ( function_exists( 'codela_consent_center_allows' ) ) {
            return codela_consent_center_allows( $order, $channel, 'review_request', false );
        }

        return 'yes' === strtolower( (string) $order->get_meta( $meta_key, true ) );
    }

    private function resolve_review_product_id( $order, array $s ): int {
        if ( ! $order instanceof \WC_Order ) {
            return 0;
        }

        $target_categories = array_filter( array_map( 'absint', (array) ( $s['target_categories'] ?? [] ) ) );

        foreach ( $order->get_items() as $item ) {
            if ( ! $item instanceof \WC_Order_Item_Product ) {
                continue;
            }

            $product_id = (int) $item->get_product_id();
            if ( $product_id <= 0 ) {
                continue;
            }

            if ( ! empty( $s['all_products'] ) || empty( $target_categories ) ) {
                return $product_id;
            }

            if ( has_term( $target_categories, 'product_cat', $product_id ) ) {
                return $product_id;
            }
        }

        return 0;
    }

    private function build_tokens( $order, int $review_product_id = 0 ) : array {
        $product_lines = [];

        foreach ( $order->get_items() as $item ) {
            if ( ! $item instanceof \WC_Order_Item_Product ) {
                continue;
            }
            $pid = (int) $item->get_product_id();
            if ( $pid <= 0 ) {
                continue;
            }
            $product_lines[] = sprintf( '%s x %d', $item->get_name(), max( 1, (int) $item->get_quantity() ) );
        }

        $review_url = $review_product_id > 0 ? ( get_permalink( $review_product_id ) . '#reviews' ) : home_url( '/' );
        $days = $order->get_date_created() ? (int) floor( ( time() - $order->get_date_created()->getTimestamp() ) / DAY_IN_SECONDS ) : 0;

        return [
            '{order_id}'           => $order->get_order_number(),
            '{order_total}'        => $order->get_formatted_order_total(),
            '{billing_first_name}' => $order->get_billing_first_name(),
            '{order_date}'         => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'd.m.Y' ) : '',
            '{days_since_order}'   => (string) $days,
            '{order_days}'         => (string) $days,
            '{shop_name}'          => get_bloginfo( 'name' ),
            '{review_url}'         => $review_url,
            '{product_list}'       => implode( "\n", $product_lines ),
        ];
    }

    private function replace_tokens( string $text, array $tokens ) : string {
        return str_replace( array_keys( $tokens ), array_values( $tokens ), $text );
    }

    private function get_request_count( $order ): int {
        return $order instanceof \WC_Order ? max( 0, (int) $order->get_meta( self::META_SENT, true ) ) : 0;
    }

    private function get_last_sent_timestamp( $order ): int {
        if ( ! $order instanceof \WC_Order ) {
            return 0;
        }

        $raw = $order->get_meta( self::META_LAST_SENT, true );
        if ( is_numeric( $raw ) ) {
            return max( 0, (int) $raw );
        }

        $raw = trim( (string) $raw );
        if ( '' === $raw ) {
            return 0;
        }

        $timestamp = strtotime( $raw );
        return false === $timestamp ? 0 : (int) $timestamp;
    }

    private function record_request_sent( $order, int $request_count ): void {
        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        $order->update_meta_data( self::META_SENT, max( 1, $request_count ) );
        $order->update_meta_data( self::META_LAST_SENT, time() );
        $order->save();
        do_action( 'codela_shop_did', 'ask' );
    }

    private function send_review_request_now( int $order_id ) {
        if ( $order_id <= 0 ) {
            return new \WP_Error( 'invalid_review_request_order', __( 'Review request send action requires a valid order.', 'codela-commerce-toolkit' ) );
        }

        if ( ! function_exists( 'wc_get_order' ) ) {
            return new \WP_Error( 'missing_woocommerce', __( 'WooCommerce order access is not available for this review request action.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'invalid_order', __( 'Order could not be found for this review request action.', 'codela-commerce-toolkit' ) );
        }

        $settings          = $this->get_settings();
        $review_product_id = $this->resolve_review_product_id( $order, $settings );
        if ( $review_product_id <= 0 ) {
            return new \WP_Error( 'review_request_no_matching_items', __( 'No linked order items match the review request product filter.', 'codela-commerce-toolkit' ) );
        }

        $request_count = $this->get_request_count( $order ) + 1;
        $success       = $this->send_review_request( $order, $settings, $request_count, $review_product_id );

        if ( ! $success ) {
            return new \WP_Error( 'review_request_send_failed', __( 'Review request could not be sent because no delivery channel succeeded for the linked order.', 'codela-commerce-toolkit' ) );
        }

        $this->record_request_sent( $order, $request_count );

        $order->add_order_note( __( 'Review request sent immediately by canvas automation.', 'codela-commerce-toolkit' ), false );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'review-request', 'canvas_manual_review_request_sent', $order_id, [
                'title'         => __( 'Manual review request sent', 'codela-commerce-toolkit' ),
                'message'       => sprintf(
                    /* translators: 1: order ID, 2: request count. */
                    __( 'A review request was sent immediately for order #%1$d. Recorded request count: %2$d.', 'codela-commerce-toolkit' ),
                    $order_id,
                    $request_count
                ),
                'request_count' => $request_count,
            ] );
        }

        return [
            'order_id'      => $order_id,
            'request_count' => $request_count,
        ];
    }

    public function handle_canvas_review_request_enabled_state_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Review request state action requires a target state.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->apply_canvas_review_request_enabled_state( $target_state );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message(),
                0
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: review request target state. */
                __( 'Review request module state changed to %s.', 'codela-commerce-toolkit' ),
                $target_state
            ),
            $payload
        );
    }

    public function handle_canvas_review_request_send_now_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Review request send action requires an order payload.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->send_review_request_now( $order_id );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message(),
                0
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: 1: order ID, 2: request count. */
                __( 'Review request sent immediately for order #%1$d. New request count: %2$d.', 'codela-commerce-toolkit' ),
                $order_id,
                (int) ( $result['request_count'] ?? 0 )
            ),
            200
        );
    }

    /** Render stored templates using the real parser, without a send or consent URL write. */
    public function preview_messages( $order ): array {
        $s = $this->get_settings();
        $tokens = $this->build_tokens( $order );
        $tokens['{review_url}'] = 'https://example.com/product/sample#reviews';
        $tokens['{product_list}'] = implode( "\n", array_map( static fn( $item ) => $item->get_name() . ' x ' . $item->get_quantity(), $order->get_items() ) );
        $messages = [];
        foreach ( [ 'email', 'whatsapp', 'sms' ] as $channel ) {
            $key = 'email' === $channel ? 'email_body' : $channel . '_msg';
            $messages[] = [ 'channel' => $channel, 'enabled' => ! empty( $s[ $channel . '_enabled' ] ),
                'subject' => 'email' === $channel ? $this->replace_tokens( (string) $s['email_subject'], $tokens ) : '',
                'message' => $this->append_unsubscribe_instruction( $this->replace_tokens( (string) ( $s[ $key ] ?? '' ), $tokens ), 'https://example.com/unsubscribe' ) ];
        }
        return $messages;
    }

}
