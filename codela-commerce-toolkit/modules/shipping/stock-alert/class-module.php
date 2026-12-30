<?php
namespace Codela\Modules\StockAlert;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'stock-alert';
    private const META_LAST_STATE = '_codela_stock_alert_last_state';

    public function init() {
        add_action( 'admin_post_codela_stock_alert_test', [ $this, 'handle_test_alert' ] );
        add_action( 'codela_canvas_action_stock_alert_state', [ $this, 'handle_canvas_stock_alert_state_action' ], 10, 5 );
        add_action( 'codela_canvas_action_stock_alert_send_now', [ $this, 'handle_canvas_stock_alert_send_now_action' ], 10, 5 );

        if ( class_exists( 'WooCommerce' ) ) {
            add_action( 'woocommerce_no_stock',      [ $this, 'on_no_stock' ] );
            add_action( 'woocommerce_low_stock',     [ $this, 'on_low_stock' ] );
            add_action( 'woocommerce_order_status_completed', [ $this, 'check_after_order' ] );
            add_action( 'woocommerce_order_status_processing', [ $this, 'check_after_order' ] );
            add_action( 'woocommerce_product_set_stock',          [ $this, 'on_product_stock_change' ] );
            add_action( 'woocommerce_variation_set_stock',        [ $this, 'on_product_stock_change' ] );
        }
    }

    protected function defaults(): array {
        return [
            'notify_no_stock'      => 1,
            'notify_low_stock'     => 1,
            'low_stock_threshold'  => 5,
            'email_enabled'        => 1,
            'email_to'             => get_option( 'admin_email', '' ),
            'email_cc'             => '',
            'email_subject_nostock'=> __( '[{shop_name}] Out of Stock: {product_name}', 'codela-commerce-toolkit' ),
            'email_subject_low'    => __( '[{shop_name}] Low Stock: {product_name} ({stock_qty} pcs)', 'codela-commerce-toolkit' ),
            'email_body_nostock'   => __( "Hello,\n\n{product_name} is now out of stock.\n\nView product: {product_url}\n\nBest regards,\n{shop_name}", 'codela-commerce-toolkit' ),
            'email_body_low'       => __( "Hello,\n\nOnly {stock_qty} units remain for {product_name}.\n\nView product: {product_url}\n\nBest regards,\n{shop_name}", 'codela-commerce-toolkit' ),
            'whatsapp_enabled'     => 0,
            'whatsapp_phone'       => '',
            'whatsapp_msg_nostock' => __( "*Out of Stock!*\nProduct: {product_name}\nSKU: {product_sku}\n\nAdmin: {product_url}", 'codela-commerce-toolkit' ),
            'whatsapp_msg_low'     => __( "*Low Stock Alert*\nProduct: {product_name}\nRemaining: {stock_qty} pcs\nSKU: {product_sku}\n\nAdmin: {product_url}", 'codela-commerce-toolkit' ),
            'sms_enabled'          => 0,
            'sms_phone'            => '',
            'sms_msg_nostock'      => function_exists('codela_region_default') ? codela_region_default([ 'TR' => 'Stok Bitti: {product_name}. SKU: {product_sku}. Admin: {product_url}', 'en' => 'Out of Stock: {product_name}. SKU: {product_sku}. Admin: {product_url}' ]) : '',
            'sms_msg_low'          => function_exists('codela_region_default') ? codela_region_default([ 'TR' => 'Düşük Stok: {product_name}. Kalan: {stock_qty} adet. SKU: {product_sku}. Admin: {product_url}', 'en' => 'Low Stock Alert: {product_name}. Remaining: {stock_qty} pcs. SKU: {product_sku}. Admin: {product_url}' ]) : '',
            'cooldown_hours'       => 24,
        ];
    }

    protected function panel_keys(): array {
        return [ 'cooldown_hours', 'notify_no_stock', 'notify_low_stock', 'low_stock_threshold' ];
    }

    protected function clean( array $in ): array {
        return [
            'notify_no_stock'      => ! empty( $in['notify_no_stock'] )  ? 1 : 0,
            'notify_low_stock'     => ! empty( $in['notify_low_stock'] ) ? 1 : 0,
            'low_stock_threshold'  => max( -1, absint( $in['low_stock_threshold'] ?? 5 ) ),
            'email_enabled'        => ! empty( $in['email_enabled'] )    ? 1 : 0,
            'email_to'             => sanitize_email( get_option( 'admin_email', '' ) ),
            'email_cc'             => '',
            'email_subject_nostock'=> sanitize_text_field( $in['email_subject_nostock'] ?? '' ),
            'email_subject_low'    => sanitize_text_field( $in['email_subject_low']    ?? '' ),
            'email_body_nostock'   => sanitize_textarea_field( $in['email_body_nostock'] ?? '' ),
            'email_body_low'       => sanitize_textarea_field( $in['email_body_low']    ?? '' ),
            'whatsapp_enabled'     => ! empty( $in['whatsapp_enabled'] ) ? 1 : 0,
            'whatsapp_phone'       => '',
            'whatsapp_msg_nostock' => sanitize_textarea_field( $in['whatsapp_msg_nostock'] ?? '' ),
            'whatsapp_msg_low'     => sanitize_textarea_field( $in['whatsapp_msg_low'] ?? '' ),
            'sms_enabled'          => ! empty( $in['sms_enabled'] ) ? 1 : 0,
            'sms_phone'            => '',
            'sms_msg_nostock'      => sanitize_textarea_field( $in['sms_msg_nostock'] ?? '' ),
            'sms_msg_low'          => sanitize_textarea_field( $in['sms_msg_low'] ?? '' ),
            'cooldown_hours'       => max( 0, absint( $in['cooldown_hours'] ?? 24 ) ),
        ];
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-stock-alert', ['updated' => '1'] );
    }

    public function handle_test_alert() {
        if ( ! current_user_can('manage_options') ) wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'codela_stock_alert_test' ) ) {
            wp_die( esc_html__( 'Security error.', 'codela-commerce-toolkit' ) );
        }
        $type = sanitize_key( wp_unslash( $_POST['test_type'] ?? 'nostock' ) );
        $fake = [
            'product_name' => __( 'Test Product', 'codela-commerce-toolkit' ),
            'product_sku'  => 'TEST-001',
            'stock_qty'    => 3,
            'product_url'  => admin_url('edit.php?post_type=product'),
            'shop_name'    => get_bloginfo('name'),
            'product_id'   => 0,
        ];
        $this->send_alerts( $fake, $type );
        $this->redirect_back( 'codela-stock-alert', ['test_sent' => $type] );
    }

    public function on_no_stock( $product ) { $this->evaluate_stock_state( $product ); }
    public function on_low_stock( $product ) { $this->evaluate_stock_state( $product ); }

    public function on_product_stock_change( $product ) {
        $this->evaluate_stock_state( $product );
    }

    private function evaluate_stock_state( $product ) : void {
        if ( ! is_object($product) || ! method_exists( $product, 'get_id' ) ) return;
        $s = $this->get_settings();
        if ( method_exists( $product, 'managing_stock' ) && ! $product->managing_stock() ) return;

        $threshold = $this->get_effective_threshold( $s );
        $qty       = (int) $product->get_stock_quantity();
        $state     = $this->stock_alert_state_for_qty( $qty, $threshold );
        $previous  = method_exists( $product, 'get_meta' ) ? (string) $product->get_meta( self::META_LAST_STATE, true ) : '';
        $changed   = $state !== $previous;

        if ( $changed && method_exists( $product, 'update_meta_data' ) ) {
            $product->update_meta_data( self::META_LAST_STATE, $state );
            if ( method_exists( $product, 'save_meta_data' ) ) {
                $product->save_meta_data();
            }
        }

        if ( 'ok' === $state ) {
            $this->clear_cooldowns( (int) $product->get_id() );
            return;
        }

        if ( $changed ) {
            $this->clear_cooldown( (int) $product->get_id(), $state );
            if ( 'low' === $state ) {
                $this->clear_cooldown( (int) $product->get_id(), 'nostock' );
            }
        }

        if ( 'nostock' === $state && ! empty($s['notify_no_stock']) ) {
            $this->maybe_send( $product, 'nostock', $changed );
        } elseif ( 'low' === $state && ! empty($s['notify_low_stock']) ) {
            $this->maybe_send( $product, 'low', $changed );
        }
    }

    public function check_after_order( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) return;
        foreach ( $order->get_items() as $item ) {
            $product = $item->get_product();
            if ( $product && $product->managing_stock() ) $this->evaluate_stock_state( $product );
        }
    }

    private function get_effective_threshold( array $settings ) : int {
        $threshold = (int) ( $settings['low_stock_threshold'] ?? 5 );
        if ( -1 === $threshold ) {
            $threshold = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
        }

        return max( 1, $threshold );
    }

    private function stock_alert_state_for_qty( int $qty, int $threshold ) : string {
        if ( $qty <= 0 ) {
            return 'nostock';
        }

        return $qty <= $threshold ? 'low' : 'ok';
    }

    private function cooldown_key( int $product_id, string $type ) : string {
        return 'codela_sa_' . sanitize_key( $type ) . '_' . $product_id;
    }

    private function clear_cooldown( int $product_id, string $type ) : void {
        delete_transient( $this->cooldown_key( $product_id, $type ) );
    }

    private function clear_cooldowns( int $product_id ) : void {
        $this->clear_cooldown( $product_id, 'nostock' );
        $this->clear_cooldown( $product_id, 'low' );
    }

    private function maybe_send( $product, $type, bool $force = false ) {
        $s = $this->get_settings();
        if ( $type === 'nostock' && empty($s['notify_no_stock']) ) return;
        if ( $type === 'low' && empty($s['notify_low_stock']) ) return;

        $product_id = $product->get_id();
        $cooldown   = (int)$s['cooldown_hours'];
        $transient  = $this->cooldown_key( (int) $product_id, $type );

        if ( ! $force && $cooldown > 0 && get_transient($transient) ) return;
        if ( $cooldown > 0 ) set_transient( $transient, 1, $cooldown * HOUR_IN_SECONDS );

        $data = [
            'product_name' => $product->get_name(),
            'product_sku'  => $product->get_sku() ?: '-',
            'stock_qty'    => (int)$product->get_stock_quantity(),
            'product_url'  => get_edit_post_link( $product_id, 'raw' ) ?: admin_url('edit.php?post_type=product'),
            'shop_name'    => get_bloginfo('name'),
            'product_id'   => $product_id,
        ];

        $this->send_alerts( $data, $type );
    }

    private function send_alerts( array $data, string $type ) {
        $s = $this->get_settings();
        if ( ! empty($s['email_enabled']) ) $this->send_email( $data, $type, $s );
        if ( ! empty($s['whatsapp_enabled']) ) $this->send_whatsapp( $data, $type, $s );
        if ( ! empty($s['sms_enabled']) ) $this->send_sms( $data, $type, $s );

        codela_webhooks_dispatch(
            $type === 'nostock' ? 'stock.out' : 'stock.low',
            [
                'product' => [
                    'id'    => (int) $data['product_id'],
                    'name'  => (string) $data['product_name'],
                    'sku'   => (string) $data['product_sku'],
                    'stock' => (int) $data['stock_qty'],
                    'url'   => (string) $data['product_url'],
                ],
            ]
        );

        if ( function_exists('codela_log') ) {
            codela_log( 'stock-alert', 'alert_' . $type, $data['product_id'], ['name' => $data['product_name'], 'qty' => $data['stock_qty']] );
        }
    }

    private function send_email( array $data, string $type, array $s ) {
        if ( ! class_exists('\Codela\Modules\Notifications\Module') ) {
            return;
        }

        $to = sanitize_email( get_option( 'admin_email' ) );
        if ( ! is_email( $to ) ) {
            return;
        }

        $subject   = $this->replace_tokens( $type === 'nostock' ? $s['email_subject_nostock'] : $s['email_subject_low'], $data );
        $body      = $this->replace_tokens( $type === 'nostock' ? $s['email_body_nostock'] : $s['email_body_low'], $data );
        $recipients = [ $to ];

        foreach ( $recipients as $recipient ) {
            \Codela\Modules\Notifications\Module::notify([
                'channel'        => 'email',
                'to'             => $recipient,
                'subject'        => $subject,
                'message'        => $body,
                'source'         => 'stock-alert / admin',
                'recipient_type' => 'admin',
                'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                'event_id'       => 'stock_alert_' . sanitize_key( $type ) . '_' . (int) $data['product_id'] . '_' . substr( sha1( $recipient ), 0, 10 ) . '_email',
            ]);
        }
    }

    private function send_whatsapp( array $data, string $type, array $s ) {
        $wa    = function_exists('codela_get_whatsapp_settings') ? codela_get_whatsapp_settings([]) : [];
        $phone = $this->normalize_phone( (string) ( $wa['admin_phone'] ?? '' ) );
        if ( ! $phone ) return;
        $msg = $this->replace_tokens( $type === 'nostock' ? $s['whatsapp_msg_nostock'] : $s['whatsapp_msg_low'], $data );

        if ( class_exists('\Codela\Modules\Notifications\Module') ) {
            \Codela\Modules\Notifications\Module::notify([
                'channel'        => 'whatsapp',
                'to'             => $phone,
                'message'        => $msg,
                'source'         => 'stock-alert / admin',
                'recipient_type' => 'admin',
                'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                'event_id'       => 'stock_alert_' . sanitize_key( $type ) . '_' . (int) $data['product_id'] . '_whatsapp',
            ]);
        }
    }

    private function send_sms( array $data, string $type, array $s ) {
        $sms   = function_exists('codela_get_sms_settings') ? codela_get_sms_settings([]) : [];
        $phone = $this->normalize_phone( (string) ( $sms['admin_phone'] ?? '' ) );
        if ( ! $phone ) return;
        $msg = $this->replace_tokens( $type === 'nostock' ? $s['sms_msg_nostock'] : $s['sms_msg_low'], $data );

        if ( class_exists('\Codela\Modules\Notifications\Module') ) {
            \Codela\Modules\Notifications\Module::notify([
                'channel'        => 'sms',
                'to'             => $phone,
                'message'        => $msg,
                'source'         => 'stock-alert / admin',
                'recipient_type' => 'admin',
                'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                'event_id'       => 'stock_alert_' . sanitize_key( $type ) . '_' . (int) $data['product_id'] . '_sms',
            ]);
        }
    }

    private function sanitize_email_list( string $value ) : string {
        return implode( ', ', $this->email_list_to_array( $value ) );
    }

    private function email_list_to_array( string $value ) : array {
        $raw = preg_split( '/[\s,;]+/', str_replace( [ "\r", "\n" ], ' ', $value ) );
        if ( ! is_array( $raw ) ) {
            return [];
        }

        $emails = [];
        foreach ( $raw as $email ) {
            $email = sanitize_email( $email );
            if ( is_email( $email ) ) {
                $emails[] = $email;
            }
        }

        return array_values( array_unique( $emails ) );
    }

    private function normalize_phone( string $raw ) : string {
        $raw = trim( $raw );
        if ( '' === $raw ) {
            return '';
        }

        $digits = preg_replace( '/\D+/', '', $raw );
        if ( ! is_string( $digits ) || '' === $digits ) {
            return '';
        }

        if ( strpos( $raw, '+' ) === 0 ) {
            return '+' . $digits;
        }

        if ( strpos( $digits, '00' ) === 0 ) {
            return '+' . substr( $digits, 2 );
        }

        if ( strlen( $digits ) === 11 && strpos( $digits, '0' ) === 0 ) {
            return '+90' . substr( $digits, 1 );
        }

        if ( strlen( $digits ) === 10 && strpos( $digits, '5' ) === 0 ) {
            return '+90' . $digits;
        }

        if ( strlen( $digits ) === 12 && strpos( $digits, '90' ) === 0 ) {
            return '+' . $digits;
        }

        return '+' . $digits;
    }

    private function replace_tokens( string $text, array $data ) : string {
        $map = [ '{product_name}' => $data['product_name'], '{product_sku}' => $data['product_sku'], '{stock_qty}' => $data['stock_qty'], '{product_url}' => $data['product_url'], '{shop_name}' => $data['shop_name'], '{date}' => date_i18n('d.m.Y H:i') ];
        return str_replace( array_keys($map), array_values($map), $text );
    }

    private function apply_canvas_stock_alert_state( string $target_state ) {
        $target_state = sanitize_key( $target_state );

        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error(
                'invalid_stock_alert_state',
                __( 'Stock alert action requires a valid target state.', 'codela-commerce-toolkit' )
            );
        }

        $settings = $this->get_settings();
        $enabled = $target_state === 'active' ? 1 : 0;

        $settings['notify_no_stock'] = $enabled;
        $settings['notify_low_stock'] = $enabled;
        $this->save_settings( $settings );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'stock-alert', 'canvas_stock_alert_state_changed', 0, [
                'title'    => sprintf(
                    /* translators: %s: target stock alert state. */
                    __( 'Stock alert state changed to %s by canvas automation.', 'codela-commerce-toolkit' ),
                    $target_state
                ),
                'severity' => 'success',
                'category' => 'inventory',
                'status'   => 'updated',
            ] );
        }

        return true;
    }

    private function send_order_stock_alerts_now( int $order_id ) {
        if ( $order_id <= 0 ) {
            return new \WP_Error( 'invalid_order', __( 'Stock alert send-now action requires a valid order id.', 'codela-commerce-toolkit' ) );
        }

        if ( ! function_exists( 'wc_get_order' ) ) {
            return new \WP_Error( 'missing_woocommerce', __( 'WooCommerce order access is not available for this stock alert action.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'invalid_order', __( 'Order could not be found for this stock alert action.', 'codela-commerce-toolkit' ) );
        }

        $settings = $this->get_settings();
        if ( empty( $settings['email_enabled'] ) && empty( $settings['whatsapp_enabled'] ) && empty( $settings['sms_enabled'] ) ) {
            return new \WP_Error( 'stock_alert_channels_disabled', __( 'Stock alert send-now action requires at least one enabled notification channel.', 'codela-commerce-toolkit' ) );
        }

        $threshold = $this->get_effective_threshold( $settings );

        $matches = [];

        foreach ( $order->get_items() as $item ) {
            $product = $item->get_product();
            if ( ! $product || ! $product->managing_stock() ) {
                continue;
            }

            $qty  = (int) $product->get_stock_quantity();
            $type = '';

            if ( $qty <= 0 && ! empty( $settings['notify_no_stock'] ) ) {
                $type = 'nostock';
            } elseif ( $qty > 0 && $qty <= $threshold && ! empty( $settings['notify_low_stock'] ) ) {
                $type = 'low';
            }

            if ( '' === $type ) {
                continue;
            }

            $data = [
                'product_name' => $product->get_name(),
                'product_sku'  => $product->get_sku() ?: '-',
                'stock_qty'    => $qty,
                'product_url'  => get_edit_post_link( $product->get_id(), 'raw' ) ?: admin_url( 'edit.php?post_type=product' ),
                'shop_name'    => get_bloginfo( 'name' ),
                'product_id'   => (int) $product->get_id(),
            ];

            $this->send_alerts( $data, $type );
            $matches[] = [
                'product_id' => (int) $product->get_id(),
                'type'       => $type,
                'qty'        => $qty,
            ];
        }

        if ( empty( $matches ) ) {
            return new \WP_Error( 'stock_alert_no_matching_items', __( 'No linked order items currently qualify for a low-stock or out-of-stock alert.', 'codela-commerce-toolkit' ) );
        }

        $order->add_order_note(
            sprintf(
                /* translators: %d: number of products. */
                __( 'Stock Alert: canvas automation sent stock alerts for %d linked order item(s).', 'codela-commerce-toolkit' ),
                count( $matches )
            ),
            false
        );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'stock-alert', 'canvas_order_stock_alerts_sent', $order_id, [
                'title'    => __( 'Stock alerts sent for linked order items by canvas automation.', 'codela-commerce-toolkit' ),
                'severity' => 'info',
                'category' => 'inventory',
                'status'   => 'sent',
                'items'    => $matches,
            ] );
        }

        return [
            'order_id' => $order_id,
            'matches'  => $matches,
        ];
    }

    public function handle_canvas_stock_alert_state_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Stock alert action requires a target state.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_stock_alert_state( $target_state );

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
                /* translators: %s: target stock alert state. */
                __( 'Stock alert state changed to %s.', 'codela-commerce-toolkit' ),
                $target_state
            )
        );
    }

    public function handle_canvas_stock_alert_send_now_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Stock alert send-now action requires an order payload.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->send_order_stock_alerts_now( $order_id );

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
                /* translators: %d: number of stock alert items. */
                __( 'Stock alerts sent for %d linked order item(s).', 'codela-commerce-toolkit' ),
                count( $result['matches'] ?? [] )
            )
        );
    }

    /** Actual configured alert text, without dispatch or cooldown changes. */
    public function preview_messages( $product ): array {
        $s = $this->get_settings();
        $messages = [];
        foreach ( [ 'low', 'nostock' ] as $type ) {
            $data = [ 'product_name' => $product->get_name(), 'product_sku' => 'DEMO-001',
                'stock_qty' => 'nostock' === $type ? 0 : $product->get_stock_quantity(),
                'product_url' => 'https://example.com/product/sample', 'shop_name' => get_bloginfo( 'name' ) ];
            foreach ( [ 'email', 'whatsapp', 'sms' ] as $channel ) {
                $key = 'email' === $channel ? 'email_body_' : $channel . '_msg_';
                $messages[] = [ 'channel' => $channel,
                    'label' => 'nostock' === $type ? __( 'Out of Stock', 'codela-commerce-toolkit' ) : __( 'Low Stock', 'codela-commerce-toolkit' ),
                    'enabled' => ! empty( $s[ $channel . '_enabled' ] ) && ! empty( $s[ 'nostock' === $type ? 'notify_no_stock' : 'notify_low_stock' ] ),
                    'subject' => 'email' === $channel ? $this->replace_tokens( (string) $s[ 'email_subject_' . $type ], $data ) : '',
                    'message' => $this->replace_tokens( (string) ( $s[ $key . $type ] ?? '' ), $data ) ];
            }
        }
        return $messages;
    }

}
