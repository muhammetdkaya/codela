<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
namespace Codela\Modules\Whatsapp;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'whatsapp';

    private function get_default_templates(): array {
        $R = 'codela_region_default';
        return [
            'new_order'         => $R( [ 'TR' => "*Yeni Sipariş Alındı!*\nSipariş No: #{order_id}\nMüşteri: {customer_name}\nToplam: {order_total}\nÜrünler: {order_items}", 'en' => "*New Order Received!*\nOrder No: #{order_id}\nCustomer: {customer_name}\nTotal: {order_total}\nItems: {order_items}" ] ),
            'status_processing' => $R( [ 'TR' => "*Siparişiniz Hazırlanıyor*\nSipariş No: #{order_id}\nSaygılarımızla, {site_name}", 'en' => "*Your Order Is Being Processed*\nOrder No: #{order_id}\nBest regards, {site_name}" ] ),
            'status_completed'  => $R( [ 'TR' => "*Siparişiniz Tamamlandı!*\nSipariş No: #{order_id}\nTeşekkürler, {customer_name}!", 'en' => "*Your Order Is Complete!*\nOrder No: #{order_id}\nThank you, {customer_name}!" ] ),
            'status_shipped'    => $R( [ 'TR' => "*Siparişiniz Kargoya Verildi*\nSipariş No: #{order_id}\nSaygılarımızla, {site_name}", 'en' => "*Your Order Has Been Shipped*\nOrder No: #{order_id}\nBest regards, {site_name}" ] ),
            'status_cancelled'  => $R( [ 'TR' => "*Sipariş İptal Edildi*\nSipariş No: #{order_id}\nDetaylar için bizimle iletişime geçebilirsiniz.", 'en' => "*Order Cancelled*\nOrder No: #{order_id}\nYou can contact us for details." ] ),
            'status_refunded'   => $R( [ 'TR' => "*İade Süreci Başlatıldı*\nSipariş No: #{order_id}\nİade süreciniz başlatıldı.", 'en' => "*Refund Process Started*\nOrder No: #{order_id}\nYour refund process has been started." ] ),
            'status_on-hold'    => $R( [ 'TR' => "*Siparişiniz Beklemede*\nSipariş No: #{order_id}\nÖdeme onayı bekleniyor.", 'en' => "*Your Order Is On Hold*\nOrder No: #{order_id}\nWaiting for payment confirmation." ] ),
        ];
    }

    public function init() {
        add_action( 'wp_ajax_codela_whatsapp_test_message', [ $this, 'ajax_test_message' ] );
        add_action( 'codela_canvas_action_whatsapp_customer_notifications', [ $this, 'handle_canvas_whatsapp_customer_notifications_action' ], 10, 5 );
        add_action( 'codela_canvas_action_whatsapp_send_order_notification_now', [ $this, 'handle_canvas_whatsapp_send_order_notification_now_action' ], 10, 5 );
        if ( class_exists( 'WooCommerce' ) ) {
            add_action( 'woocommerce_checkout_order_processed', [ $this, 'trigger_new_order' ], 10, 1 );
            add_action( 'woocommerce_order_status_changed', [ $this, 'trigger_status_change' ], 10, 4 );
        }
    }

    protected function defaults(): array {
        return [
            'twilio_sid'          => '',
            'twilio_token'        => '',
            'twilio_number'       => '',
            'admin_phone'         => '',
            'quiet_hours_enabled' => 0,
            'quiet_hours_start'   => 22,
            'quiet_hours_end'     => 8,
            'notify_customer'     => 0,
            'enabled_events'      => [ 'new_order', 'status_processing', 'status_shipped', 'status_completed', 'status_cancelled' ],
            'templates'           => $this->get_default_templates(),
        ];
    }

    private function get_raw_settings(): array {
        $raw = get_option( $this->option_key(), null );
        return function_exists( 'codela_b64_unserialize' ) ? codela_b64_unserialize( $raw ) : ( is_array( $raw ) ? $raw : [] );
    }

    public function get_settings(): array {
        $raw      = $this->get_raw_settings();
        $migrated = false;

        foreach ( [ 'twilio_sid', 'twilio_token' ] as $key ) {
            if ( ! empty( $raw[ $key ] ) && function_exists( 'codela_secret_is_encrypted' ) && ! codela_secret_is_encrypted( $raw[ $key ] ) && function_exists( 'codela_encrypt_secret' ) ) {
                $encrypted = codela_encrypt_secret( (string) $raw[ $key ] );
                if ( codela_secret_is_encrypted( $encrypted ) ) {
                    $raw[ $key ] = $encrypted;
                    $migrated = true;
                }
            }
        }

        if ( $migrated ) {
            $this->save_settings( $raw );
        }

        $settings = codela_sanitize_settings( array_merge( $this->defaults(), $raw ) );
        foreach ( [ 'twilio_sid', 'twilio_token' ] as $key ) {
            if ( function_exists( 'codela_decrypt_secret' ) ) {
                $settings[ $key ] = codela_decrypt_secret( (string) ( $settings[ $key ] ?? '' ) );
            }
        }

        if ( class_exists( '\Codela\Modules\Notifications\Module' ) && method_exists( '\Codela\Modules\Notifications\Module', 'get_order_notification_settings' ) ) {
            $order_settings = \Codela\Modules\Notifications\Module::get_order_notification_settings();
            if ( isset( $order_settings['notify_customer']['whatsapp'] ) ) {
                $settings['notify_customer'] = (int) $order_settings['notify_customer']['whatsapp'];
            }
            if ( isset( $order_settings['enabled_events']['whatsapp'] ) && is_array( $order_settings['enabled_events']['whatsapp'] ) ) {
                $settings['enabled_events'] = $order_settings['enabled_events']['whatsapp'];
            }
            if ( isset( $order_settings['templates']['whatsapp'] ) && is_array( $order_settings['templates']['whatsapp'] ) ) {
                $settings['templates'] = $order_settings['templates']['whatsapp'];
            }
        }

        return $settings;
    }

    protected function panel_keys(): array {
        return [ 'twilio_number', 'quiet_hours_enabled', 'quiet_hours_start', 'quiet_hours_end' ];
    }

    public function panel_change( array $answers ): string {
        if ( \Codela\Includes\StoreAppTeam::duty() ) { return 'forbidden'; }
        $raw = $this->get_raw_settings();
        $next = $raw;
        foreach ( [ 'twilio_sid', 'twilio_token' ] as $key ) {
            if ( ! empty( $answers[ $key ] ) ) {
                $next[ $key ] = $this->prepare_secret_for_save( $key, (string) $answers[ $key ], $raw );
                if ( ! codela_secret_is_encrypted( $next[ $key ] ) ) { return 'failed'; }
            }
        }
        foreach ( $this->panel_keys() as $key ) {
            if ( isset( $answers[ $key ] ) ) {
                $next[ $key ] = match ( $key ) {
                    'quiet_hours_enabled' => (int) ! empty( $answers[ $key ] ),
                    'quiet_hours_start', 'quiet_hours_end' => min( 23, absint( $answers[ $key ] ) ),
                    default => sanitize_text_field( $answers[ $key ] ),
                };
            }
        }
        $this->save_settings( $next );
        return '';
    }

    public function handle_save_settings(): void {
        // Explicit nonce check at handler entry (dispatcher also verifies — defense in depth).
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        $raw = $this->get_raw_settings();

        $defs         = $this->get_default_templates();
        $valid_events = array_keys( $defs );
        $events       = is_array( $raw['enabled_events'] ?? null ) ? array_values( array_intersect( array_map( 'sanitize_key', $raw['enabled_events'] ), $valid_events ) ) : [];
        $posted_events = isset( $_POST['enabled_events'] ) && is_array( $_POST['enabled_events'] )
            ? array_map( 'sanitize_key', wp_unslash( $_POST['enabled_events'] ) )
            : [];
        if ( ! empty( $posted_events ) && is_array( $posted_events ) ) {
            $events = [];
            foreach ( $posted_events as $e ) {
                $event = sanitize_key( (string) $e );
                if ( in_array( $event, $valid_events, true ) ) {
                    $events[] = $event;
                }
            }
        }

        $templates = array_merge( $defs, is_array( $raw['templates'] ?? null ) ? $raw['templates'] : [] );
        $posted_templates = isset( $_POST['templates'] ) && is_array( $_POST['templates'] )
            ? wp_unslash( $_POST['templates'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Keys/values sanitized in the loop below (sanitize_key + sanitize_textarea_field).
            : [];
        if ( ! empty( $posted_templates ) && is_array( $posted_templates ) ) {
            $templates = $defs;
            foreach ( $posted_templates as $k => $v ) {
                $key = sanitize_key( (string) $k );
                if ( ! isset( $defs[ $key ] ) ) {
                    continue;
                }
                $cleaned = sanitize_textarea_field( (string) $v );
                $templates[ $key ] = $cleaned !== '' ? $cleaned : $defs[ $key ];
            }
        }

        $this->save_settings( [
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Secret normalized/validated in prepare_secret_for_save().
            'twilio_sid'          => $this->prepare_secret_for_save( 'twilio_sid', wp_unslash( (string) ( $_POST['twilio_sid'] ?? '' ) ), $raw ),
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Secret normalized/validated in prepare_secret_for_save().
            'twilio_token'        => $this->prepare_secret_for_save( 'twilio_token', wp_unslash( (string) ( $_POST['twilio_token'] ?? '' ) ), $raw ),
            'twilio_number'       => sanitize_text_field( wp_unslash( $_POST['twilio_number'] ?? '' ) ),
            'admin_phone'         => sanitize_text_field( wp_unslash( $_POST['admin_phone'] ?? '' ) ),
            'quiet_hours_enabled' => ! empty( $_POST['quiet_hours_enabled'] ) ? 1 : 0,
            'quiet_hours_start'   => max( 0, min( 23, absint( wp_unslash( $_POST['quiet_hours_start'] ?? 22 ) ) ) ),
            'quiet_hours_end'     => max( 0, min( 23, absint( wp_unslash( $_POST['quiet_hours_end'] ?? 8 ) ) ) ),
            'notify_customer'     => array_key_exists( 'notify_customer', $_POST ) ? ( ! empty( $_POST['notify_customer'] ) ? 1 : 0 ) : (int) ( $raw['notify_customer'] ?? 0 ),
            'enabled_events'      => array_values( array_unique( $events ) ),
            'templates'           => $templates,
        ] );

        $this->redirect_back( 'codela-whatsapp', [ 'updated' => '1' ] );
    }

    private function prepare_secret_for_save( string $key, string $posted, array $raw ): string {
        $posted = trim( sanitize_text_field( $posted ) );
        if ( '' === $posted ) {
            return (string) ( $raw[ $key ] ?? '' );
        }
        if ( ! function_exists( 'codela_encrypt_secret' ) ) {
            // Refuse to persist API secrets in plaintext. Surface a clear admin
            // error instead of silently storing the credential unencrypted.
            if ( function_exists( 'add_settings_error' ) ) {
                add_settings_error(
                    'codela_whatsapp',
                    'codela_secret_encryption_unavailable',
                    __( 'API credentials were not saved: encryption helper is unavailable. Please reload the plugin and try again.', 'codela-commerce-toolkit' ),
                    'error'
                );
            }
            return (string) ( $raw[ $key ] ?? '' );
        }
        $encrypted = codela_encrypt_secret( $posted );
        if ( ! function_exists( 'codela_secret_is_encrypted' ) || ! codela_secret_is_encrypted( $encrypted ) ) {
            if ( function_exists( 'add_settings_error' ) ) {
                add_settings_error(
                    'codela_whatsapp',
                    'codela_secret_encryption_failed',
                    __( 'API credentials were not saved because secure encryption failed. The previous credential was preserved.', 'codela-commerce-toolkit' ),
                    'error'
                );
            }
            return (string) ( $raw[ $key ] ?? '' );
        }

        return $encrypted;
    }

    public function send_api_message( $phone, $message ) {
        $s   = $this->get_settings();
        $sid = trim( $s['twilio_sid'] ?? '' );
        $tok = trim( $s['twilio_token'] ?? '' );
        $frm = trim( $s['twilio_number'] ?? '' );

        if ( empty( $sid ) || empty( $tok ) || empty( $frm ) ) {
            return __( 'Twilio WhatsApp API credentials (SID, Token or Number) are missing.', 'codela-commerce-toolkit' );
        }

        $to_phone = $this->format_phone_number( $phone );
        if ( ! $to_phone ) {
            return __( 'Invalid phone number format.', 'codela-commerce-toolkit' );
        }
        $from_phone = $this->format_phone_number( $frm ) ?: $frm;

        $response = wp_remote_post(
            'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode( $sid ) . '/Messages.json',
            [
                'headers' => [ 'Authorization' => 'Basic ' . base64_encode( $sid . ':' . $tok ) ],
                'body'    => [
                    'To'   => 'whatsapp:' . $to_phone,
                    'From' => 'whatsapp:' . $from_phone,
                    'Body' => $message,
                ],
                'timeout' => 15,
            ]
        );

        if ( is_wp_error( $response ) ) {
            return 'WP error: ' . $response->get_error_message();
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( $code >= 200 && $code < 300 ) {
            return true;
        }

        $body    = wp_remote_retrieve_body( $response );
        $decoded = json_decode( $body, true );
        $tw_code = $decoded['code'] ?? 0;
        $tw_msg  = $decoded['message'] ?? $body;
        $detail  = '';

        if ( (int) $tw_code === 21614 ) {
            $detail = ' - Sandbox recipient has not joined the Twilio WhatsApp sandbox.';
        } elseif ( (int) $tw_code === 63016 ) {
            $detail = ' - WhatsApp channel is not enabled for this Twilio account.';
        } elseif ( (int) $tw_code === 21211 ) {
            $detail = ' - Invalid recipient phone number: ' . $to_phone;
        }

        return '(HTTP ' . $code . ', Twilio#' . $tw_code . ') ' . $tw_msg . $detail;
    }

    public function ajax_test_message() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( __( 'Unauthorized.', 'codela-commerce-toolkit' ) );
        }
        $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_whatsapp_test' ) ) {
            wp_send_json_error( __( 'Security error.', 'codela-commerce-toolkit' ) );
        }
        if ( $this->is_test_rate_limited() ) {
            wp_send_json_error( __( 'Please wait before sending another test message.', 'codela-commerce-toolkit' ) );
        }

        $phone = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
        if ( '' === $phone ) {
            wp_send_json_error( __( 'Please enter a phone number.', 'codela-commerce-toolkit' ) );
        }

        $result = $this->send_api_message( $phone, __( 'WhatsApp connection test completed successfully.', 'codela-commerce-toolkit' ) );
        if ( true === $result ) {
            wp_send_json_success( __( 'Test message sent successfully.', 'codela-commerce-toolkit' ) );
        }

        wp_send_json_error( sprintf( __( 'Twilio error: %s', 'codela-commerce-toolkit' ), $result ) );
    }

    private function is_test_rate_limited(): bool {
        $key = 'codela_whatsapp_test_' . get_current_user_id();
        if ( get_transient( $key ) ) {
            return true;
        }
        set_transient( $key, 1, MINUTE_IN_SECONDS );
        return false;
    }

    private function is_quiet_hour( array $settings ): bool {
        if ( empty( $settings['quiet_hours_enabled'] ) ) {
            return false;
        }

        $hour  = (int) wp_date( 'G' );
        $start = max( 0, min( 23, (int) ( $settings['quiet_hours_start'] ?? 22 ) ) );
        $end   = max( 0, min( 23, (int) ( $settings['quiet_hours_end'] ?? 8 ) ) );

        return $start > $end
            ? ( $hour >= $start || $hour < $end )
            : ( $hour >= $start && $hour < $end );
    }

    public function trigger_new_order( $order_id ) {
        $s = $this->get_settings();
        if ( $this->is_quiet_hour( $s ) ) { return; }
        if ( ! in_array( 'new_order', (array) ( $s['enabled_events'] ?? [] ), true ) ) { return; }
        $order = wc_get_order( $order_id );
        if ( ! $order || empty( $s['admin_phone'] ) ) { return; }

        $defs = $this->get_default_templates();
        $tpl  = isset( $s['templates']['new_order'] ) ? $s['templates']['new_order'] : $defs['new_order'];
        \Codela\Modules\Notifications\Module::notify( [
            'channel'        => 'whatsapp',
            'to'             => $s['admin_phone'],
            'message'        => $this->parse_template( $tpl, $order ),
            'source'         => 'new_order / admin',
            'order_id'       => (int) $order_id,
            'recipient_type' => 'admin',
            'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
            'event_id'       => 'new_order_admin_' . (int) $order_id,
        ] );
    }

    public function trigger_status_change( $order_id, $old_status, $new_status, $order ) {
        $s         = $this->get_settings();
        $event_key = in_array( $new_status, [ 'shipped', 'kargoda' ], true ) ? 'status_shipped' : 'status_' . $new_status;

        if ( $this->is_quiet_hour( $s ) ) { return; }
        if ( empty( $s['notify_customer'] ) ) { return; }
        $enabled_events = is_array( $s['enabled_events'] ?? null ) ? $s['enabled_events'] : [];
        if ( ! in_array( $event_key, $enabled_events, true ) ) { return; }

        $defs      = $this->get_default_templates();
        $templates = array_merge( $defs, is_array( $s['templates'] ?? null ) ? $s['templates'] : [] );
        $tpl       = isset( $templates[ $event_key ] ) ? $templates[ $event_key ] : ( $defs[ $event_key ] ?? '' );
        if ( empty( $tpl ) ) { return; }

        \Codela\Modules\Notifications\Module::notify( [
            'channel'        => 'whatsapp',
            'to'             => $order->get_billing_phone(),
            'message'        => $this->parse_template( $tpl, $order ),
            'source'         => $event_key,
            'order_id'       => (int) $order_id,
            'recipient_type' => 'customer',
            'recipient_name' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
            'event_id'       => $event_key . '_' . (int) $order_id,
        ] );
    }

    private function send_order_notification_now( int $order_id, string $recipient_scope, string $template_event ) {
        $recipient_scope = sanitize_key( $recipient_scope );
        $template_event  = sanitize_key( $template_event );

        if ( ! in_array( $recipient_scope, [ 'customer', 'admin' ], true ) ) {
            return new \WP_Error( 'invalid_whatsapp_recipient_scope', __( 'WhatsApp send now action requires a valid recipient selection.', 'codela-commerce-toolkit' ) );
        }

        $defaults = $this->get_default_templates();
        if ( ! isset( $defaults[ $template_event ] ) ) {
            return new \WP_Error( 'invalid_whatsapp_template_event', __( 'WhatsApp send now action requires a valid saved template event.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'invalid_whatsapp_order', __( 'WhatsApp send now action could not resolve the linked order.', 'codela-commerce-toolkit' ) );
        }

        $settings = $this->get_settings();
        $phone    = 'admin' === $recipient_scope ? (string) ( $settings['admin_phone'] ?? '' ) : (string) $order->get_billing_phone();

        if ( '' === trim( $phone ) ) {
            return new \WP_Error(
                'missing_whatsapp_recipient_phone',
                'admin' === $recipient_scope
                    ? __( 'WhatsApp send now action requires a configured admin phone number.', 'codela-commerce-toolkit' )
                    : __( 'WhatsApp send now action requires a customer billing phone number.', 'codela-commerce-toolkit' )
            );
        }

        $template = $settings['templates'][ $template_event ] ?? $defaults[ $template_event ];
        $template = is_string( $template ) ? trim( $template ) : '';
        if ( '' === $template ) {
            return new \WP_Error( 'empty_whatsapp_template', __( 'WhatsApp send now action could not find a usable template body.', 'codela-commerce-toolkit' ) );
        }

        $result = \Codela\Modules\Notifications\Module::notify( [
            'channel'        => 'whatsapp',
            'to'             => $phone,
            'message'        => $this->parse_template( $template, $order ),
            'source'         => sprintf( 'canvas_whatsapp_%s_%s', $recipient_scope, $template_event ),
            'order_id'       => $order_id,
            'recipient_type' => $recipient_scope,
            'recipient_name' => 'admin' === $recipient_scope ? __( 'Admin', 'codela-commerce-toolkit' ) : trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
            'event_id'       => sprintf( 'canvas_whatsapp_%s_%s_%d', $recipient_scope, $template_event, $order_id ),
        ] );

        if ( true !== $result && 'queued' !== $result ) {
            return new \WP_Error(
                'whatsapp_send_now_failed',
                is_string( $result ) && '' !== $result ? $result : __( 'WhatsApp send now action failed to deliver the notification.', 'codela-commerce-toolkit' )
            );
        }

        $order->add_order_note( sprintf( __( 'Canvas sent WhatsApp notification now. Template: %1$s, recipient: %2$s.', 'codela-commerce-toolkit' ), $template_event, $recipient_scope ) );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'whatsapp', 'canvas_whatsapp_notification_sent_now', $order_id, [
                'title'    => sprintf( __( 'WhatsApp notification sent now via canvas (%1$s -> %2$s).', 'codela-commerce-toolkit' ), $template_event, $recipient_scope ),
                'severity' => 'success',
                'category' => 'notifications',
                'status'   => true === $result ? 'sent' : 'queued',
            ] );
        }

        return $result;
    }

    private function apply_customer_notification_state( string $target_state ) {
        $target_state = sanitize_key( $target_state );
        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error( 'invalid_whatsapp_notification_state', __( 'WhatsApp customer notifications action requires a valid target state.', 'codela-commerce-toolkit' ) );
        }

        if ( class_exists( '\Codela\Modules\Notifications\Module' ) && method_exists( '\Codela\Modules\Notifications\Module', 'save_order_notification_settings' ) ) {
            $settings = \Codela\Modules\Notifications\Module::get_order_notification_settings();
            $event_map       = \Codela\Modules\Notifications\Module::get_order_notification_event_map();
            $customer_events = array_values( array_filter( array_keys( $event_map ), static function( $event_key ) {
                return 'new_order' !== $event_key;
            } ) );
            $current_events = is_array( $settings['enabled_events']['whatsapp'] ?? null ) ? $settings['enabled_events']['whatsapp'] : [];
            if ( 'active' === $target_state ) {
                $settings['enabled_events']['whatsapp'] = array_values( array_unique( array_merge( $current_events, $customer_events ) ) );
            } else {
                $settings['enabled_events']['whatsapp'] = array_values( array_filter( $current_events, static function( $event_key ) {
                    return 'new_order' === $event_key;
                } ) );
            }
            \Codela\Modules\Notifications\Module::save_order_notification_settings( $settings );
        } else {
            $settings = $this->get_raw_settings();
            if ( empty( $settings ) ) {
                $settings = $this->defaults();
            }
            $settings['notify_customer'] = 'active' === $target_state ? 1 : 0;
            $this->save_settings( $settings );
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'whatsapp', 'canvas_customer_notifications_changed', 0, [
                'title'    => sprintf( __( 'WhatsApp customer notifications changed to %s by canvas automation.', 'codela-commerce-toolkit' ), $target_state ),
                'severity' => 'success',
                'category' => 'notifications',
                'status'   => 'updated',
            ] );
        }

        return true;
    }

    public function handle_canvas_whatsapp_customer_notifications_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );
        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', __( 'WhatsApp customer notifications action requires a target state.', 'codela-commerce-toolkit' ) );
            return;
        }

        $result = $this->apply_customer_notification_state( $target_state );
        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'success', sprintf( __( 'WhatsApp customer notifications changed to %s.', 'codela-commerce-toolkit' ), $target_state ) );
    }

    public function handle_canvas_whatsapp_send_order_notification_now_action( array $node, string $event, array $payload ) : void {
        $order_id = (int) ( $payload['order']['id'] ?? 0 );
        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', __( 'WhatsApp send now action requires a valid order payload.', 'codela-commerce-toolkit' ) );
            return;
        }

        $recipient_scope = sanitize_key( (string) ( $node['recipient_scope'] ?? '' ) );
        $template_event  = sanitize_key( (string) ( $node['template_event'] ?? '' ) );
        $result          = $this->send_order_notification_now( $order_id, $recipient_scope, $template_event );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf( __( 'WhatsApp notification sent now using %1$s template for %2$s.', 'codela-commerce-toolkit' ), $template_event, $recipient_scope )
        );
    }
}
