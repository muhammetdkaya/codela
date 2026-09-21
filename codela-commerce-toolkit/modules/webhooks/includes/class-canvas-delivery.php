<?php
namespace Codela\Modules\Webhooks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CanvasDelivery {
    private static array $internal_email_loggers = [];

    public static bool $canvas_email_in_flight = false;

    private static function validate_outbound_webhook_url( string $url ) {
        $parts  = wp_parse_url( esc_url_raw( $url ) );
        $scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
        if ( 'https' !== $scheme ) {
            return new \WP_Error( 'codela_webhook_https_required', __( 'Webhook URLs must use HTTPS.', 'codela-commerce-toolkit' ) );
        }

        if ( function_exists( 'codela_is_safe_outbound_url' ) ) {
            return codela_is_safe_outbound_url( $url );
        }

        return new \WP_Error( 'codela_webhook_helper_missing', __( 'URL validation helper not available.', 'codela-commerce-toolkit' ) );
    }

    private static function decrypt_webhook_secret( string $secret ): string {
        $secret = sanitize_text_field( $secret );
        if ( '' !== $secret && function_exists( 'codela_decrypt_secret' ) ) {
            $secret = codela_decrypt_secret( $secret );
        }
        return sanitize_text_field( $secret );
    }

    private static function ensure_canvas_runtime_loaded(): bool {
        if ( class_exists( __NAMESPACE__ . '\CanvasRuntime', false ) ) {
            return true;
        }

        $runtime_file = __DIR__ . '/class-canvas-runtime.php';
        if ( file_exists( $runtime_file ) ) {
            require_once $runtime_file;
        }

        return class_exists( __NAMESPACE__ . '\CanvasRuntime', false );
    }

    public static function queue_external_delivery( string $node_id, string $event, array $payload ): void {
        if ( $node_id === '' ) {
            return;
        }

        if ( function_exists( 'as_enqueue_async_action' ) ) {
            as_enqueue_async_action( 'codela_canvas_deliver_external', [ $node_id, $event, $payload ], 'codela' );
            return;
        }

        wp_schedule_single_event( time() + 1, 'codela_canvas_deliver_external', [ $node_id, $event, $payload ] );
    }

    public static function deliver_internal( array $node, string $event, array $payload, ?callable $append_log = null ): void {
        $channel = sanitize_key( (string) ( $node['channel'] ?? '' ) );
        $order   = null;
        $handled = false;

        if ( ! empty( $payload['order']['id'] ) && function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( (int) $payload['order']['id'] );
        }

        if ( self::deliver_canvas_managed_template( $node, $event, $payload, $order, $append_log ) ) {
            do_action( 'codela_canvas_deliver_internal', $node, $event, $payload );
            return;
        }

        // Settings-managed check: seed/locked nodes are owned by their module — log "Atlandı" for all event types.
        if ( in_array( $channel, [ 'whatsapp', 'sms', 'email' ], true ) && self::is_settings_managed_notification( $node ) ) {
            self::append_internal_log(
                $append_log,
                $node,
                $event,
                'filtered',
                __( 'The settings module handles this notification; canvas skipped to avoid duplicate.', 'codela-commerce-toolkit' ),
                0,
                $order instanceof \WC_Order ? $order->get_id() : 0,
                $order instanceof \WC_Order ? $order->get_order_number() : '',
                [
                    'cart_id' => absint( $payload['cart']['id'] ?? 0 ),
                ]
            );
            do_action( 'codela_canvas_deliver_internal', $node, $event, $payload );
            return;
        }

        if ( $order instanceof \WC_Order && in_array( $channel, [ 'whatsapp', 'sms' ], true ) && self::is_system_managed_order_notification( $node, $event ) ) {
            self::append_internal_log( $append_log, $node, $event, 'filtered', __( 'The notification module handles this event natively; canvas skipped to avoid duplicate.', 'codela-commerce-toolkit' ), 0, $order->get_id(), $order->get_order_number() );
            do_action( 'codela_canvas_deliver_internal', $node, $event, $payload );
            return;
        }

        if ( $order instanceof \WC_Order && in_array( $channel, [ 'whatsapp', 'sms' ], true ) ) {
            $module = function_exists( 'codela_suite' ) ? codela_suite()->get_module( $channel ) : null;

            if ( $event === 'order.created' && $module && method_exists( $module, 'trigger_new_order' ) ) {
                $module->trigger_new_order( $order->get_id() );
                self::append_internal_log( $append_log, $node, $event, 'success', __( 'Notification triggered.', 'codela-commerce-toolkit' ), 200 );
                $handled = true;
            } elseif ( in_array( $event, [ 'order.status_changed', 'order.completed', 'order.cancelled', 'order.refunded' ], true ) && $module && method_exists( $module, 'trigger_status_change' ) ) {
                $from_status = (string) ( $payload['order']['status_from'] ?? '' );
                $to_status   = (string) ( $payload['order']['status_to'] ?? '' );

                if ( $to_status === '' ) {
                    if ( $event === 'order.completed' ) {
                        $to_status = 'completed';
                    } elseif ( $event === 'order.cancelled' ) {
                        $to_status = 'cancelled';
                    } elseif ( $event === 'order.refunded' ) {
                        $to_status = 'refunded';
                    }
                }

                $module->trigger_status_change(
                    $order->get_id(),
                    $from_status,
                    $to_status,
                    $order
                );
                self::append_internal_log( $append_log, $node, $event, 'success', __( 'Notification triggered.', 'codela-commerce-toolkit' ), 200 );
                $handled = true;
            }
        }

        if ( $channel === 'email' && in_array( $event, [ 'order.created', 'order.status_changed', 'order.completed', 'order.cancelled', 'order.refunded' ], true ) ) {
            // Seed/locked nodes represent WooCommerce's native email behavior.
            // Triggering them would duplicate the email WC already sends automatically.
            $is_native_seed = ! empty( $node['locked'] ) || sanitize_key( (string) ( $node['source'] ?? '' ) ) === 'seed';
            if ( $is_native_seed ) {
                self::append_internal_log( $append_log, $node, $event, 'filtered', __( 'WooCommerce handles this email natively; canvas skipped to avoid duplicate.', 'codela-commerce-toolkit' ), 0, $order instanceof \WC_Order ? $order->get_id() : 0, $order instanceof \WC_Order ? $order->get_order_number() : '' );
            } else {
                self::remember_internal_email_logger( $node, $event, $append_log );
                try {
                    do_action( 'codela_canvas_deliver_internal_email', $node, $event, $payload );
                } finally {
                    self::forget_internal_email_logger( $node, $event );
                }
            }
            $handled = true;
        }

        if ( ! $handled ) {
            self::deliver_internal_native_notification( $node, $event, $payload, $append_log );
        }

        do_action( 'codela_canvas_deliver_internal', $node, $event, $payload );
    }

    private static function is_settings_managed_notification( array $node ): bool {
        $source              = sanitize_key( (string) ( $node['source'] ?? '' ) );
        $availability_source = sanitize_key( (string) ( $node['availability_source'] ?? '' ) );

        return ! empty( $node['system_managed'] )
            || ! empty( $node['locked'] )
            || $source === 'seed'
            || $availability_source === 'settings';
    }

    private static function is_system_managed_order_notification( array $node, string $event ): bool {
        if ( ! in_array( $event, [ 'order.created', 'order.status_changed', 'order.completed', 'order.cancelled', 'order.refunded' ], true ) ) {
            return false;
        }

        $source              = sanitize_key( (string) ( $node['source'] ?? '' ) );
        $availability_source = sanitize_key( (string) ( $node['availability_source'] ?? '' ) );

        return ! empty( $node['system_managed'] )
            || ! empty( $node['locked'] )
            || $source === 'seed'
            || $availability_source === 'settings';
    }

    public static function deliver_internal_email( array $node, string $event, array $payload, ?callable $append_log = null ): void {
        if ( $append_log === null ) {
            $append_log = self::recall_internal_email_logger( $node, $event );
        }

        if ( ! function_exists( 'WC' ) ) {
            self::append_internal_log( $append_log, $node, $event, 'failed', __( 'WooCommerce mailer is not available.', 'codela-commerce-toolkit' ), 0 );
            return;
        }

        $order = null;
        if ( ! empty( $payload['order']['id'] ) && function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( (int) $payload['order']['id'] );
        }

        if ( ! $order instanceof \WC_Order ) {
            self::append_internal_log( $append_log, $node, $event, 'failed', __( 'Order could not be resolved for internal email delivery.', 'codela-commerce-toolkit' ), 0 );
            return;
        }

        $mailer = WC()->mailer();
        if ( ! $mailer || ! method_exists( $mailer, 'get_emails' ) ) {
            self::append_internal_log( $append_log, $node, $event, 'failed', __( 'WooCommerce mailer could not be initialized.', 'codela-commerce-toolkit' ), 0 );
            return;
        }

        $emails = $mailer->get_emails();
        if ( ! is_array( $emails ) || empty( $emails ) ) {
            self::append_internal_log( $append_log, $node, $event, 'failed', __( 'WooCommerce email registry is empty.', 'codela-commerce-toolkit' ), 0 );
            return;
        }

        $template_key = sanitize_key( (string) ( $node['template_key'] ?? '' ) );
        $email        = self::resolve_internal_email_handler( $emails, $event, $template_key );

        if ( ! $email || ! method_exists( $email, 'trigger' ) ) {
            // No WC email handler for this status (e.g. custom statuses like "kargoda").
            // Fall back to Notifications module so the email is still delivered.
            if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
                $recipient = sanitize_email( (string) $order->get_billing_email() );
                $content   = self::build_native_message_content( $event, $payload );
                if ( $recipient !== '' && ! empty( $content['message'] ) ) {
                    try {
                        $result = \Codela\Modules\Notifications\Module::notify( [
                            'channel'  => 'email',
                            'to'       => $recipient,
                            'message'  => (string) $content['message'],
                            'subject'  => (string) ( $content['subject'] ?? '' ),
                            'source'          => 'canvas / native / ' . $event,
                            'order_id'        => (int) ( $payload['order']['id'] ?? 0 ),
                            'recipient_type'  => 'customer',
                            'recipient_name'  => self::resolve_recipient_name( $event, $payload, $node ),
                            'event_id'        => self::build_notification_event_id( $event, $payload, $node, 'native-email-fallback' ),
                        ] );
                        self::append_internal_log( $append_log, $node, $event, self::normalize_notification_status( $result ), self::stringify_notification_result( $result ), $result === true || $result === 'queued' ? 200 : 0 );
                    } catch ( \Throwable $e ) {
                        self::append_internal_log( $append_log, $node, $event, 'failed', $e->getMessage(), 0 );
                    }
                    return;
                }
            }
            self::append_internal_log( $append_log, $node, $event, 'failed', __( 'WooCommerce email handler could not be resolved for the selected event/template.', 'codela-commerce-toolkit' ), 0 );
            return;
        }

        $from_status = (string) ( $payload['order']['status_from'] ?? '' );
        $to_status   = (string) ( $payload['order']['status_to'] ?? '' );

        $recipient_type = self::resolve_recipient_type( $event, $node );
        $wc_recipient   = $recipient_type === 'admin'
            ? sanitize_email( (string) get_option( 'admin_email' ) )
            : sanitize_email( (string) $order->get_billing_email() );
        $wc_subject     = method_exists( $email, 'get_subject' ) ? (string) $email->get_subject() : $event;

        self::$canvas_email_in_flight = true;
        try {
            try {
                if ( $event === 'order.status_changed' && $template_key !== '' ) {
                    $email->trigger( $order->get_id(), $order );
                    self::wc_email_log( $event, $wc_recipient, $wc_subject, $order->get_id(), $recipient_type );
                    self::append_internal_log( $append_log, $node, $event, 'success', __( 'WooCommerce email trigger executed.', 'codela-commerce-toolkit' ), 200 );
                    return;
                }

                if ( $event === 'order.created' ) {
                    $email->trigger( $order->get_id(), $order );
                    self::wc_email_log( $event, $wc_recipient, $wc_subject, $order->get_id(), $recipient_type );
                    self::append_internal_log( $append_log, $node, $event, 'success', __( 'WooCommerce email trigger executed.', 'codela-commerce-toolkit' ), 200 );
                    return;
                }

                if ( in_array( $event, [ 'order.completed', 'order.cancelled', 'order.refunded' ], true ) ) {
                    $email->trigger( $order->get_id(), $order );
                    self::wc_email_log( $event, $wc_recipient, $wc_subject, $order->get_id(), $recipient_type );
                    self::append_internal_log( $append_log, $node, $event, 'success', __( 'WooCommerce email trigger executed.', 'codela-commerce-toolkit' ), 200 );
                    return;
                }

                if ( $event === 'order.status_changed' && ( $from_status !== '' || $to_status !== '' ) ) {
                    $email->trigger( $order->get_id(), $from_status, $to_status, $order );
                    self::wc_email_log( $event, $wc_recipient, $wc_subject, $order->get_id(), $recipient_type );
                    self::append_internal_log( $append_log, $node, $event, 'success', __( 'WooCommerce email trigger executed.', 'codela-commerce-toolkit' ), 200 );
                    return;
                }
            } catch ( \ArgumentCountError $e ) {
                try {
                    $email->trigger( $order->get_id(), $order );
                    self::wc_email_log( $event, $wc_recipient, $wc_subject, $order->get_id(), $recipient_type );
                    self::append_internal_log( $append_log, $node, $event, 'success', __( 'WooCommerce email trigger executed with fallback arguments.', 'codela-commerce-toolkit' ), 200 );
                } catch ( \Throwable $fallback_error ) {
                    self::append_internal_log( $append_log, $node, $event, 'failed', $fallback_error->getMessage(), 0 );
                }
                return;
            } catch ( \Throwable $e ) {
                self::append_internal_log( $append_log, $node, $event, 'failed', $e->getMessage(), 0 );
                return;
            }

            self::append_internal_log( $append_log, $node, $event, 'failed', __( 'WooCommerce email trigger could not determine a compatible runtime path.', 'codela-commerce-toolkit' ), 0 );
        } finally {
            self::$canvas_email_in_flight = false;
        }
    }

    private static function wc_email_log( string $event, string $recipient, string $subject, int $order_id, string $recipient_type = '' ): void {
        if ( $recipient === '' || ! class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            return;
        }

        $recipient_label = 'admin' === $recipient_type ? __( 'Admin', 'codela-commerce-toolkit' ) : '';
        if ( 'customer' === $recipient_type && $order_id > 0 && function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( $order_id );
            if ( $order instanceof \WC_Order ) {
                $recipient_label = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
            }
        }

        \Codela\Modules\Notifications\Module::log_delivery(
            'email',
            $recipient,
            $subject,
            true,
            'canvas / wc_email / ' . $event,
            $subject,
            '',
            $recipient_type,
            $recipient_label
        );
    }

    private static function remember_internal_email_logger( array $node, string $event, ?callable $append_log ): void {
        if ( $append_log === null ) {
            return;
        }

        self::$internal_email_loggers[ self::get_internal_email_logger_key( $node, $event ) ] = $append_log;
    }

    private static function recall_internal_email_logger( array $node, string $event ): ?callable {
        $key = self::get_internal_email_logger_key( $node, $event );

        return self::$internal_email_loggers[ $key ] ?? null;
    }

    private static function forget_internal_email_logger( array $node, string $event ): void {
        unset( self::$internal_email_loggers[ self::get_internal_email_logger_key( $node, $event ) ] );
    }

    private static function get_internal_email_logger_key( array $node, string $event ): string {
        return md5( wp_json_encode( [
            'event'   => $event,
            'node_id' => (string) ( $node['id'] ?? '' ),
            'type'    => (string) ( $node['type'] ?? '' ),
            'channel' => (string) ( $node['channel'] ?? '' ),
        ] ) ?: $event );
    }

    private static function build_notification_event_id( string $event, array $payload, array $node, string $scope ): string {
        $order_id = absint( $payload['order']['id'] ?? $payload['payload']['order']['id'] ?? 0 );
        $entity   = $order_id > 0 ? 'order-' . $order_id : substr( md5( wp_json_encode( $payload ) ?: $event ), 0, 12 );
        $node_id  = sanitize_key( (string) ( $node['id'] ?? 'node' ) );

        return sanitize_key( 'canvas-' . $scope . '-' . $event . '-' . $entity . '-' . $node_id );
    }

    public static function deliver_internal_native_notification( array $node, string $event, array $payload, ?callable $append_log = null ): void {
        $channel = sanitize_key( (string) ( $node['channel'] ?? '' ) );
        if ( ! in_array( $channel, [ 'email', 'whatsapp', 'sms' ], true ) ) {
            return;
        }

        if ( ! self::ensure_canvas_runtime_loaded() ) {
            self::append_internal_log( $append_log, $node, $event, 'failed', __( 'Canvas runtime could not be loaded for native internal delivery.', 'codela-commerce-toolkit' ), 0 );
            return;
        }

        if ( ! CanvasRuntime::is_native_internal_action_supported( $event, $node ) ) {
            self::append_internal_log( $append_log, $node, $event, 'failed', __( 'Selected internal delivery action is not supported for this event/node combination.', 'codela-commerce-toolkit' ), 0 );
            return;
        }

        $recipient = self::resolve_native_recipient( $event, $payload, $channel, $node );
        $content   = self::build_native_message_content( $event, $payload );

        if ( $recipient === '' || empty( $content['message'] ) ) {
            self::append_internal_log(
                $append_log,
                $node,
                $event,
                'failed',
                $recipient === '' ? __( 'Recipient could not be resolved.', 'codela-commerce-toolkit' ) : __( 'Message content is empty.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            try {
                $result = \Codela\Modules\Notifications\Module::notify(
                    [
                        'channel'         => $channel,
                        'to'              => $recipient,
                        'message'         => (string) $content['message'],
                        'subject'         => (string) ( $content['subject'] ?? '' ),
                        'source'          => 'canvas / native / ' . $event,
                        'order_id'        => (int) ( $payload['order']['id'] ?? 0 ),
                        'recipient_type'  => self::resolve_recipient_type( $event, $node ),
                        'recipient_name'  => self::resolve_recipient_name( $event, $payload, $node ),
                        'event_id'        => self::build_notification_event_id( $event, $payload, $node, 'native' ),
                        // Forward canvas test flag so the notification module can bypass
                        // anti-spam transients during test runs.
                        '_is_canvas_test' => ! empty( $payload['_is_canvas_test'] ) || ! empty( $payload['payload']['_is_canvas_test'] ),
                    ]
                );
                self::append_internal_log( $append_log, $node, $event, self::normalize_notification_status( $result ), self::stringify_notification_result( $result ), self::extract_http_code( $result ) );
            } catch ( \Throwable $e ) {
                self::append_internal_log( $append_log, $node, $event, 'failed', $e->getMessage(), 0 );
            }
            return;
        }

        if ( $channel === 'email' ) {
            $subject = sanitize_text_field( (string) ( $content['subject'] ?? __( 'Codela notification', 'codela-commerce-toolkit' ) ) );
            $result  = wp_mail( $recipient, $subject, (string) $content['message'], [ 'Content-Type: text/plain; charset=UTF-8' ] );

            if ( $result ) {
                self::append_internal_log( $append_log, $node, $event, 'success', __( 'Email handed to wp_mail.', 'codela-commerce-toolkit' ), 200 );
            } else {
                self::append_internal_log( $append_log, $node, $event, 'failed', __( 'wp_mail rejected the email delivery request.', 'codela-commerce-toolkit' ), 0 );
            }

            return;
        }

        self::append_internal_log( $append_log, $node, $event, 'failed', __( 'Native notification channel is not available because the notifications module runtime could not be resolved.', 'codela-commerce-toolkit' ), 0 );
    }

    private static function resolve_native_recipient( string $event, array $payload, string $channel, array $node = [] ): string {
        $recipient_type = self::resolve_recipient_type( $event, $node );

        if ( $recipient_type === 'admin' ) {
            return self::get_admin_recipient( $channel );
        }

        $customer = self::resolve_customer_contact( $payload );

        if ( $channel === 'email' ) {
            return sanitize_email( (string) ( $customer['email'] ?? '' ) );
        }

        return sanitize_text_field( (string) ( $customer['phone'] ?? '' ) );
    }


    private static function resolve_customer_contact( array $payload ): array {
        $customer = [
            'email' => (string) ( $payload['customer']['email'] ?? '' ),
            'phone' => (string) ( $payload['customer']['phone'] ?? '' ),
            'name'  => (string) ( $payload['customer']['name'] ?? $payload['customer']['display_name'] ?? '' ),
        ];

        if ( ( $customer['email'] === '' || $customer['phone'] === '' || $customer['name'] === '' ) && ! empty( $payload['order']['id'] ) && function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( (int) $payload['order']['id'] );
            if ( $order instanceof \WC_Order ) {
                if ( $customer['email'] === '' ) {
                    $customer['email'] = (string) $order->get_billing_email();
                }
                if ( $customer['phone'] === '' ) {
                    $customer['phone'] = (string) $order->get_billing_phone();
                }
                if ( $customer['name'] === '' ) {
                    $customer['name'] = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
                }
            }
        }

        return $customer;
    }

    private static function get_admin_recipient( string $channel ): string {
        if ( $channel === 'email' ) {
            return sanitize_email( (string) get_option( 'admin_email' ) );
        }

        $option_name = $channel === 'whatsapp' ? 'codela_whatsapp_settings' : 'codela_sms_settings';
        $settings    = function_exists( 'codela_b64_unserialize' ) ? codela_b64_unserialize( get_option( $option_name, null ) ) : [];

        return sanitize_text_field( (string) ( $settings['admin_phone'] ?? '' ) );
    }

    private static function resolve_recipient_name( string $event, array $payload, array $node = [] ): string {
        if ( 'admin' === self::resolve_recipient_type( $event, $node ) ) {
            return __( 'Admin', 'codela-commerce-toolkit' );
        }

        return (string) ( self::resolve_customer_contact( $payload )['name'] ?? '' );
    }

    private static function build_native_message_content( string $event, array $payload ): array {
        $site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $order_no  = (string) ( $payload['order']['number'] ?? $payload['order']['id'] ?? '' );
        $contact   = self::resolve_customer_contact( $payload );
        $customer  = trim( (string) ( $contact['name'] ?? '' ) );

        switch ( $event ) {
            case 'cargo.tracking_saved':
                $carrier  = (string) ( $payload['shipment']['carrier_label'] ?? $payload['shipment']['carrier'] ?? '' );
                $tracking = (string) ( $payload['shipment']['tracking_no'] ?? '' );
                return [
                    /* translators: 1: site name, 2: order number. */
                    'subject' => sprintf( __( '[%1$s] Tracking update for order #%2$s', 'codela-commerce-toolkit' ), $site_name, $order_no ),
                    /* translators: 1: order number, 2: optional carrier line break block, 3: tracking number. */
                    'message' => sprintf( __( 'Your order #%1$s now has tracking information.%2$sTracking number: %3$s', 'codela-commerce-toolkit' ), $order_no, $carrier !== '' ? "\nCarrier: " . $carrier . "\n" : "\n", $tracking ),
                ];
            case 'delay.detected':
                $days = (int) ( $payload['delay']['days'] ?? 0 );
                return [
                    /* translators: 1: site name, 2: order number. */
                    'subject' => sprintf( __( '[%1$s] Delivery delay alert for order #%2$s', 'codela-commerce-toolkit' ), $site_name, $order_no ),
                    /* translators: 1: order number, 2: number of delayed days. */
                    'message' => sprintf( __( 'We detected a delivery delay for order #%1$s. Delay days: %2$d.', 'codela-commerce-toolkit' ), $order_no, $days ),
                ];
            case 'review.request_due':
                $url = (string) ( $payload['review']['url'] ?? home_url( '/' ) );
                return [
                    /* translators: 1: site name, 2: order number. */
                    'subject' => sprintf( __( '[%1$s] Please review your order #%2$s', 'codela-commerce-toolkit' ), $site_name, $order_no ),
                    /* translators: 1: order number, 2: review URL. */
                    'message' => sprintf( __( 'Thanks for your purchase. You can leave a review for order #%1$s here: %2$s', 'codela-commerce-toolkit' ), $order_no, $url ),
                ];
            case 'payment.overdue':
                $days = (int) ( $payload['reminder']['days_overdue'] ?? 0 );
                return [
                    /* translators: 1: site name, 2: order number. */
                    'subject' => sprintf( __( '[%1$s] Payment reminder for order #%2$s', 'codela-commerce-toolkit' ), $site_name, $order_no ),
                    /* translators: 1: order number, 2: number of overdue days. */
                    'message' => sprintf( __( 'Order #%1$s is awaiting payment. Overdue days: %2$d.', 'codela-commerce-toolkit' ), $order_no, $days ),
                ];
            case 'cart.abandoned':
            case 'cart.recovered':
                $url = (string) ( $payload['cart']['recovery_url'] ?? $payload['cart']['recovery_link'] ?? home_url( '/' ) );
                return [
                    /* translators: %s: site name. */
                    'subject' => sprintf( __( '[%1$s] Complete your cart', 'codela-commerce-toolkit' ), $site_name ),
                    /* translators: %s: cart recovery URL. */
                    'message' => sprintf( __( 'You left products in your cart. Restore it here: %s', 'codela-commerce-toolkit' ), $url ),
                ];
            case 'support.ticket_created':
            case 'support.ticket_replied':
            case 'support.ticket_status_changed':
                $ticket_id = (int) ( $payload['ticket']['id'] ?? 0 );
                $status    = (string) ( $payload['ticket']['status'] ?? '' );
                return [
                    /* translators: 1: site name, 2: ticket ID. */
                    'subject' => sprintf( __( '[%1$s] Support update #%2$d', 'codela-commerce-toolkit' ), $site_name, $ticket_id ),
                    /* translators: 1: ticket ID, 2: event key, 3: customer name, 4: order number, 5: ticket status. */
                    'message' => sprintf( __( 'Support ticket #%1$d has a new canvas automation event (%2$s). Customer: %3$s. Order: #%4$s. Status: %5$s.', 'codela-commerce-toolkit' ), $ticket_id, $event, $customer !== '' ? $customer : '-', $order_no !== '' ? $order_no : '-', $status !== '' ? $status : '-' ),
                ];
            case 'eft.request_created':
            case 'eft.request_approved':
                $amount = (string) ( $payload['eft']['amount'] ?? '' );
                $bank   = (string) ( $payload['eft']['bank'] ?? '' );
                return [
                    /* translators: 1: site name, 2: order number. */
                    'subject' => sprintf( __( '[%1$s] EFT notification for order #%2$s', 'codela-commerce-toolkit' ), $site_name, $order_no ),
                    /* translators: 1: event key, 2: order number, 3: customer name, 4: EFT amount, 5: bank name. */
                    'message' => sprintf( __( 'EFT event %1$s for order #%2$s. Customer: %3$s. Amount: %4$s. Bank: %5$s.', 'codela-commerce-toolkit' ), $event, $order_no, $customer !== '' ? $customer : '-', $amount !== '' ? $amount : '-', $bank !== '' ? $bank : '-' ),
                ];
            case 'stock.low':
            case 'stock.out':
                $product = (string) ( $payload['product']['name'] ?? '' );
                $stock   = (string) ( $payload['stock']['quantity'] ?? $payload['product']['stock'] ?? '' );
                return [
                    /* translators: 1: site name, 2: product name or event key fallback. */
                    'subject' => sprintf( __( '[%1$s] Stock alert: %2$s', 'codela-commerce-toolkit' ), $site_name, $product !== '' ? $product : $event ),
                    /* translators: 1: event key, 2: product name, 3: remaining stock. */
                    'message' => sprintf(
                    /* translators: 1: event key, 2: product name, 3: remaining stock count. */
                    __( 'Product stock alert (%1$s). Product: %2$s. Remaining stock: %3$s.', 'codela-commerce-toolkit' ), $event, $product !== '' ? $product : '-', $stock !== '' ? $stock : '-' ),
                ];
        }

        return [
            /* translators: 1: site name. */
            'subject' => sprintf( __( '[%1$s] Canvas notification', 'codela-commerce-toolkit' ), $site_name ),
            'message' => '',
        ];
    }

    private static function deliver_canvas_managed_template( array $node, string $event, array $payload, $order = null, ?callable $append_log = null ): bool {
        $source = sanitize_key( (string) ( $node['source'] ?? '' ) );
        if ( $source !== 'canvas' ) {
            return false;
        }

        $channel = sanitize_key( (string) ( $node['channel'] ?? '' ) );
        if ( ! in_array( $channel, [ 'email', 'whatsapp', 'sms' ], true ) ) {
            return false;
        }

        $subject_template = (string) ( $node['subject'] ?? '' );
        $message_template = (string) ( $node['message'] ?? '' );

        if ( trim( $subject_template ) === '' && trim( $message_template ) === '' ) {
            self::append_internal_log( $append_log, $node, $event, 'failed', __( 'Canvas template is empty.', 'codela-commerce-toolkit' ), 0 );
            return true;
        }

        $recipient = self::resolve_canvas_template_recipient( $event, $payload, $channel, $node );
        if ( $recipient === '' ) {
            self::append_internal_log( $append_log, $node, $event, 'failed', __( 'Recipient could not be resolved.', 'codela-commerce-toolkit' ), 0 );
            return true;
        }

        $subject = self::render_template_tokens( $subject_template, $event, $payload, $order );
        $message = self::render_template_tokens( $message_template, $event, $payload, $order );

        if ( trim( $message ) === '' ) {
            self::append_internal_log( $append_log, $node, $event, 'failed', __( 'Rendered message is empty.', 'codela-commerce-toolkit' ), 0 );
            return true;
        }

        if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            try {
                $result = \Codela\Modules\Notifications\Module::notify(
                    [
                        'channel'  => $channel,
                        'to'       => $recipient,
                        'message'  => $message,
                        'subject'  => $subject,
                        'source'         => 'canvas / custom / ' . $event,
                        'order_id'       => (int) ( $payload['order']['id'] ?? 0 ),
                        'recipient_type' => self::resolve_recipient_type( $event, $node ),
                        'recipient_name' => self::resolve_recipient_name( $event, $payload, $node ),
                        'event_id'       => self::build_notification_event_id( $event, $payload, $node, 'custom' ),
                    ]
                );
                self::append_internal_log( $append_log, $node, $event, self::normalize_notification_status( $result ), self::stringify_notification_result( $result ), self::extract_http_code( $result ) );
            } catch ( \Throwable $e ) {
                self::append_internal_log( $append_log, $node, $event, 'failed', $e->getMessage(), 0 );
            }
            return true;
        }

        if ( $channel === 'email' ) {
            $email_subject = $subject !== '' ? $subject : __( 'Codela notification', 'codela-commerce-toolkit' );
            $mail_ok = wp_mail( $recipient, $email_subject, $message, [ 'Content-Type: text/plain; charset=UTF-8' ] );

            if ( $mail_ok ) {
                self::append_internal_log( $append_log, $node, $event, 'success', __( 'Email handed to wp_mail.', 'codela-commerce-toolkit' ), 200 );
            } else {
                self::append_internal_log( $append_log, $node, $event, 'failed', __( 'wp_mail() rejected the canvas email payload.', 'codela-commerce-toolkit' ), 0 );
            }

            return true;
        }

        self::append_internal_log(
            $append_log,
            $node,
            $event,
            'failed',
            __( 'Canvas-managed SMS/WhatsApp delivery requires the notifications module runtime.', 'codela-commerce-toolkit' ),
            0
        );

        return true;
    }

    private static function append_internal_log( ?callable $append_log, array $node, string $event, string $status, string $message, int $http_code = 0, int $order_id = 0, string $order_number = '', array $context = [] ): void {
        if ( ! is_callable( $append_log ) ) {
            return;
        }

        $channel        = sanitize_key( (string) ( $node['channel'] ?? '' ) );
        $recipient_type = self::resolve_recipient_type( $event, $node );

        $entry = [
            'node_id'          => sanitize_text_field( (string) ( $node['id'] ?? '' ) ),
            'event'            => $event,
            'url'              => '',
            'channel'          => $channel,
            'recipient'        => $recipient_type,
            'recipient_type'   => $recipient_type,
            'http_code'        => $http_code,
            'response_excerpt' => $message,
            'status'           => $status,
            'sent_at'          => current_time( 'mysql' ),
        ];

        if ( $order_id > 0 ) {
            $entry['order_id']     = $order_id;
            $entry['order_number'] = sanitize_text_field( $order_number !== '' ? $order_number : (string) $order_id );
        }

        $cart_id = absint( $context['cart_id'] ?? 0 );
        if ( $cart_id > 0 ) {
            $entry['cart_id'] = $cart_id;
        }

        $append_log( $entry );
    }

    /**
     * Write a simulated (dry-run) test log entry via the Module instance's delivery
     * log. Called by the Canvas test node handler for action_internal nodes to record
     * what WOULD have been sent without actually sending a real notification.
     *
     * @param object $module  The webhooks Module instance (provides append_delivery_log).
     * @param array  $node    The Canvas action_internal node being tested.
     * @param string $event   The Canvas event key.
     * @param string $status  'success' or 'failed'.
     * @param string $message Human-readable simulation result.
     */
    public static function append_simulated_test_log( object $module, array $node, string $event, string $status, string $message ): void {
        $channel = sanitize_key( (string) ( $node['channel'] ?? '' ) );

        if ( method_exists( $module, 'append_delivery_log_public' ) ) {
            $module->append_delivery_log_public(
                [
                    'node_id'          => sanitize_text_field( (string) ( $node['id'] ?? '' ) ),
                    'event'            => $event,
                    'channel'          => $channel,
                    'http_code'        => $status === 'success' ? 200 : 0,
                    'response_excerpt' => $message,
                    'status'           => $status,
                    'sent_at'          => current_time( 'mysql' ),
                ]
            );
        }
    }

    private static function extract_http_code( $result ): int {
        if ( $result === true ) {
            return 200;
        }
        if ( $result === 'queued' ) {
            return 202;
        }
        if ( is_string( $result ) && preg_match( '/HTTP[^\d]*(\d{3})/', $result, $m ) ) {
            return (int) $m[1];
        }
        return 0;
    }

    private static function normalize_notification_status( $result ): string {
        if ( $result === true ) {
            return 'success';
        }

        if ( $result === 'queued' ) {
            return 'queued';
        }

        return 'failed';
    }

    private static function stringify_notification_result( $result ): string {
        if ( is_wp_error( $result ) ) {
            $messages = $result->get_error_messages();
            $message  = trim( implode( ' ', array_map( 'strval', $messages ) ) );

            return $message !== '' ? $message : __( 'Notification failed.', 'codela-commerce-toolkit' );
        }

        if ( $result === true ) {
            return __( 'Notification sent successfully.', 'codela-commerce-toolkit' );
        }

        if ( $result === 'queued' ) {
            return __( 'Notification queued by rate limiter.', 'codela-commerce-toolkit' );
        }

        return is_scalar( $result ) ? (string) $result : __( 'Notification failed.', 'codela-commerce-toolkit' );
    }

    private static function resolve_canvas_template_recipient( string $event, array $payload, string $channel, array $node = [] ): string {
        $recipient_type = self::resolve_recipient_type( $event, $node );

        if ( $recipient_type === 'admin' ) {
            return self::get_admin_recipient( $channel );
        }

        return self::resolve_native_recipient( $event, $payload, $channel, $node );
    }

    private static function build_template_tokens( string $event, array $payload, $order = null ): array {
        $contact   = self::resolve_customer_contact( $payload );
        $site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $order_id    = (string) ( $payload['order']['number'] ?? $payload['order']['id'] ?? '' );
        $order_total = (string) ( $payload['order']['total'] ?? '' );
        $currency    = (string) ( $payload['order']['currency'] ?? '' );
        $admin_email = sanitize_email( (string) get_option( 'admin_email' ) );
        $cart_total  = (string) ( $payload['cart']['subtotal'] ?? '' );
        $cart_currency = (string) ( $payload['cart']['currency'] ?? '' );
        $eft_amount  = (string) ( $payload['eft']['amount'] ?? '' );
        $eft_currency = (string) ( $payload['eft']['currency'] ?? '' );

        if ( $order instanceof \WC_Order ) {
            $order_id = (string) $order->get_order_number();
            $order_total = wp_strip_all_tags( (string) $order->get_formatted_order_total() );
            if ( $currency === '' ) {
                $currency = (string) $order->get_currency();
            }
        }

        if ( $order_total !== '' && $currency !== '' && strpos( $order_total, $currency ) === false && ! preg_match( '/[^\d.,\s]/', $order_total ) ) {
            $order_total .= ' ' . $currency;
        }

        if ( $cart_total !== '' && $cart_currency !== '' && strpos( $cart_total, $cart_currency ) === false && ! preg_match( '/[^\d.,\s]/', $cart_total ) ) {
            $cart_total .= ' ' . $cart_currency;
        }

        if ( $eft_amount !== '' && $eft_currency !== '' && strpos( $eft_amount, $eft_currency ) === false && ! preg_match( '/[^\d.,\s]/', $eft_amount ) ) {
            $eft_amount .= ' ' . $eft_currency;
        }

        $stock_quantity = (string) ( $payload['stock']['quantity'] ?? $payload['product']['stock'] ?? '' );

        $tokens = [
            '{site_name}'          => $site_name,
            '{shop_name}'          => $site_name,
            '{event_name}'         => $event,
            '{order_id}'           => $order_id,
            '#{order_id}'          => $order_id,
            '{order_total}'        => $order_total,
            '{order_status}'       => (string) ( $payload['order']['status'] ?? '' ),
            '{order_status_from}'  => (string) ( $payload['order']['status_from'] ?? '' ),
            '{order_status_to}'    => (string) ( $payload['order']['status_to'] ?? '' ),
            '{customer_name}'      => (string) ( $contact['name'] ?? '' ),
            '{billing_first_name}' => self::extract_first_name( (string) ( $contact['name'] ?? '' ) ),
            '{customer_email}'     => (string) ( $contact['email'] ?? '' ),
            '{customer_phone}'     => (string) ( $contact['phone'] ?? '' ),
            '{admin_email}'        => $admin_email,
            '{tracking_no}'        => (string) ( $payload['shipment']['tracking_no'] ?? '' ),
            '{carrier}'            => (string) ( $payload['shipment']['carrier_label'] ?? $payload['shipment']['carrier'] ?? '' ),
            '{delay_days}'         => (string) ( $payload['delay']['days'] ?? '' ),
            '{review_url}'         => (string) ( $payload['review']['url'] ?? '' ),
            '{days_overdue}'       => (string) ( $payload['reminder']['days_overdue'] ?? '' ),
            '{recovery_url}'       => (string) ( $payload['cart']['recovery_url'] ?? $payload['cart']['recovery_link'] ?? '' ),
            '{recovery_link}'      => (string) ( $payload['cart']['recovery_link'] ?? $payload['cart']['recovery_url'] ?? '' ),
            '{cart_total}'         => $cart_total,
            '{cart_currency}'      => $cart_currency,
            '{ticket_id}'          => (string) ( $payload['ticket']['id'] ?? '' ),
            '{ticket_subject}'     => (string) ( $payload['ticket']['subject'] ?? '' ),
            '{ticket_status}'      => (string) ( $payload['ticket']['status'] ?? '' ),
            '{ticket_reply_excerpt}' => (string) ( $payload['ticket']['reply_excerpt'] ?? '' ),
            '{eft_id}'             => (string) ( $payload['eft']['id'] ?? '' ),
            '{eft_amount}'         => $eft_amount,
            '{eft_currency}'       => $eft_currency,
            '{eft_bank}'           => (string) ( $payload['eft']['bank'] ?? '' ),
            '{product_name}'       => (string) ( $payload['product']['name'] ?? '' ),
            '{product_sku}'        => (string) ( $payload['product']['sku'] ?? '' ),
            '{stock_quantity}'     => $stock_quantity,
        ];

        if ( $order instanceof \WC_Order ) {
            $tokens['{customer_email}'] = (string) $order->get_billing_email();
            $tokens['{customer_phone}'] = (string) $order->get_billing_phone();
            $tokens['{customer_name}'] = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
            $tokens['{billing_first_name}'] = (string) $order->get_billing_first_name();
            $tokens['{order_items}'] = self::collect_order_items_text( $order );
        } else {
            $tokens['{order_items}'] = '';
        }

        return $tokens;
    }

    private static function replace_template_tokens( string $text, array $tokens ): string {
        if ( $text === '' ) {
            return '';
        }

        $normalized = strtr( $text, $tokens );
        return trim( preg_replace( "/\n{3,}/", "\n\n", $normalized ) );
    }

    private static function build_variable_tokens( string $event, array $payload, $order = null ): array {
        $contact     = self::resolve_customer_contact( $payload );
        $order_id    = (string) ( $payload['order']['id'] ?? '' );
        $order_no    = (string) ( $payload['order']['number'] ?? $order_id );
        $order_total = (string) ( $payload['order']['total'] ?? '' );
        $currency    = (string) ( $payload['order']['currency'] ?? '' );

        if ( $order instanceof \WC_Order ) {
            $order_id    = (string) $order->get_id();
            $order_no    = (string) $order->get_order_number();
            $order_total = (string) $order->get_total();
            $currency    = (string) $order->get_currency();
        }

        return [
            '{{event.name}}'           => $event,
            '{{site.name}}'            => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
            '{{order.id}}'             => $order_id,
            '{{order.number}}'         => $order_no,
            '{{order.status}}'         => (string) ( $payload['order']['status'] ?? '' ),
            '{{order.total}}'          => $order_total,
            '{{order.currency}}'       => $currency,
            '{{order.customer_email}}' => (string) ( $contact['email'] ?? '' ),
            '{{order.customer_name}}'  => (string) ( $contact['name'] ?? '' ),
            '{{user.id}}'              => (string) ( $payload['user']['id'] ?? '' ),
            '{{user.email}}'           => (string) ( $payload['user']['email'] ?? '' ),
            '{{user.role}}'            => (string) ( $payload['user']['role'] ?? '' ),
            '{{product.name}}'         => (string) ( $payload['product']['name'] ?? '' ),
            '{{product.sku}}'          => (string) ( $payload['product']['sku'] ?? '' ),
            '{{ticket.id}}'            => (string) ( $payload['ticket']['id'] ?? '' ),
            '{{ticket.subject}}'       => (string) ( $payload['ticket']['subject'] ?? '' ),
            '{{ticket.status}}'        => (string) ( $payload['ticket']['status'] ?? '' ),
            '{{cart.id}}'              => (string) ( $payload['cart']['id'] ?? '' ),
            '{{cart.recovery_url}}'    => (string) ( $payload['cart']['recovery_url'] ?? $payload['cart']['recovery_link'] ?? '' ),
        ];
    }

    public static function get_token_schema_for_event( string $event ): array {
        $schema = [
            'event.name' => [
                'description' => __( 'Event key', 'codela-commerce-toolkit' ),
                'example'     => $event,
            ],
            'site.name'  => [
                'description' => __( 'Site name', 'codela-commerce-toolkit' ),
                'example'     => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
            ],
        ];

        if ( strpos( $event, 'order.' ) === 0 ) {
            $schema['order.id'] = [ 'description' => __( 'Order ID', 'codela-commerce-toolkit' ), 'example' => '1234' ];
            $schema['order.number'] = [ 'description' => __( 'Order number', 'codela-commerce-toolkit' ), 'example' => '#1234' ];
            $schema['order.status'] = [ 'description' => __( 'Order status', 'codela-commerce-toolkit' ), 'example' => 'processing' ];
            $schema['order.total'] = [ 'description' => __( 'Order total', 'codela-commerce-toolkit' ), 'example' => '150.00' ];
            $schema['order.currency'] = [ 'description' => __( 'Currency code', 'codela-commerce-toolkit' ), 'example' => 'USD' ];
            $schema['order.customer_email'] = [ 'description' => __( 'Customer email', 'codela-commerce-toolkit' ), 'example' => 'customer@example.com' ];
            $schema['order.customer_name'] = [ 'description' => __( 'Customer full name', 'codela-commerce-toolkit' ), 'example' => 'John Doe' ];
        }

        if ( strpos( $event, 'user.' ) === 0 ) {
            $schema['user.id'] = [ 'description' => __( 'User ID', 'codela-commerce-toolkit' ), 'example' => '42' ];
            $schema['user.email'] = [ 'description' => __( 'User email', 'codela-commerce-toolkit' ), 'example' => 'user@example.com' ];
            $schema['user.role'] = [ 'description' => __( 'User role', 'codela-commerce-toolkit' ), 'example' => 'customer' ];
        }

        if ( strpos( $event, 'product.' ) === 0 || strpos( $event, 'stock.' ) === 0 ) {
            $schema['product.name'] = [ 'description' => __( 'Product name', 'codela-commerce-toolkit' ), 'example' => 'Sample Product' ];
            $schema['product.sku'] = [ 'description' => __( 'Product SKU', 'codela-commerce-toolkit' ), 'example' => 'SKU-001' ];
        }

        if ( strpos( $event, 'ticket.' ) === 0 ) {
            $schema['ticket.id'] = [ 'description' => __( 'Ticket ID', 'codela-commerce-toolkit' ), 'example' => '88' ];
            $schema['ticket.subject'] = [ 'description' => __( 'Ticket subject', 'codela-commerce-toolkit' ), 'example' => 'Need help' ];
            $schema['ticket.status'] = [ 'description' => __( 'Ticket status', 'codela-commerce-toolkit' ), 'example' => 'open' ];
        }

        if ( strpos( $event, 'cart.' ) === 0 ) {
            $schema['cart.id'] = [ 'description' => __( 'Cart ID', 'codela-commerce-toolkit' ), 'example' => '991' ];
            $schema['cart.recovery_url'] = [ 'description' => __( 'Recovery URL', 'codela-commerce-toolkit' ), 'example' => home_url( '/checkout' ) ];
        }

        return $schema;
    }

    public static function render_template_tokens( string $text, string $event, array $payload, $order = null ): string {
        if ( $text === '' ) {
            return '';
        }

        $legacy_tokens   = self::build_template_tokens( $event, $payload, $order );
        $legacy_rendered = self::replace_template_tokens( $text, $legacy_tokens );
        return self::replace_template_tokens( $legacy_rendered, self::build_variable_tokens( $event, $payload, $order ) );
    }

    private static function parse_form_body( string $rendered ): array {
        $pairs = preg_split( "/\r\n|\n|\r/", $rendered );
        $body  = [];

        foreach ( (array) $pairs as $line ) {
            $line = trim( (string) $line );
            if ( $line === '' || strpos( $line, '=' ) === false ) {
                continue;
            }

            [ $key, $value ] = array_pad( explode( '=', $line, 2 ), 2, '' );
            $key = trim( (string) $key );
            if ( $key === '' ) {
                continue;
            }

            $body[ $key ] = trim( (string) $value );
        }

        return $body;
    }

    private static function collect_order_items_text( \WC_Order $order ): string {
        $items = [];

        foreach ( $order->get_items() as $item ) {
            if ( ! is_object( $item ) || ! method_exists( $item, 'get_name' ) ) {
                continue;
            }

            $name = (string) $item->get_name();
            $qty  = method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 1;
            $items[] = $qty > 1 ? $name . ' x' . $qty : $name;
        }

        return implode( ', ', $items );
    }

    private static function extract_first_name( string $name ): string {
        $name = trim( $name );
        if ( $name === '' ) {
            return '';
        }

        $parts = preg_split( '/\s+/', $name );
        return is_array( $parts ) && ! empty( $parts[0] ) ? (string) $parts[0] : $name;
    }

    private static function resolve_internal_email_handler( array $emails, string $event, string $template_key = '' ) {
        $targets = [];

        if ( $event === 'order.created' ) {
            $targets = [ 'WC_Email_New_Order', 'new_order' ];
        } elseif ( $event === 'order.status_changed' ) {
            if ( $template_key === 'status_on-hold' ) {
                $targets = [ 'WC_Email_Customer_On_Hold_Order', 'customer_on_hold_order' ];
            } elseif ( $template_key === 'status_processing' ) {
                $targets = [ 'WC_Email_Customer_Processing_Order', 'customer_processing_order' ];
            } elseif ( $template_key === 'status_kargoda' || $template_key === 'status_shipped' ) {
                $targets = [ 'WC_Email_Customer_Kargoda_Order', 'customer_kargoda_order' ];
            }
        } elseif ( $event === 'order.completed' ) {
            $targets = [ 'WC_Email_Customer_Completed_Order', 'customer_completed_order' ];
        } elseif ( $event === 'order.cancelled' ) {
            $targets = [ 'WC_Email_Cancelled_Order', 'cancelled_order' ];
        } elseif ( $event === 'order.refunded' ) {
            $targets = [ 'WC_Email_Customer_Refunded_Order', 'customer_refunded_order' ];
        }

        if ( empty( $targets ) ) {
            return null;
        }

        foreach ( $emails as $key => $email ) {
            if ( ! is_object( $email ) ) {
                continue;
            }

            $class_name = get_class( $email );
            $email_id   = property_exists( $email, 'id' ) ? (string) $email->id : '';

            if ( in_array( $key, $targets, true ) || in_array( $class_name, $targets, true ) || ( $email_id !== '' && in_array( $email_id, $targets, true ) ) ) {
                return $email;
            }
        }

        return null;
    }

    public static function build_envelope( string $event, array $payload ): array {
        return array_merge(
            [
                'version'   => '1.0',
                'event'     => $event,
                'timestamp' => wp_date( DATE_ATOM ),
                'site'      => [
                    'url'  => home_url( '/' ),
                    'name' => get_bloginfo( 'name' ),
                ],
                'meta'      => [
                    'source' => 'codela',
                    'module' => 'webhooks',
                ],
            ],
            $payload
        );
    }


    public static function build_test_feedback( array $node, string $event, array $payload, array $envelope ): array {
        $effective_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $node_type = sanitize_key( (string) ( $node['type'] ?? '' ) );
        $channel   = sanitize_key( (string) ( $node['channel'] ?? '' ) );
        $warnings  = [];
        $route     = __( 'Unknown route', 'codela-commerce-toolkit' );
        $recipient_type = 'none';
        $recipient = '';
        $custom_definition = class_exists( __NAMESPACE__ . '\\Module' ) && method_exists( __NAMESPACE__ . '\\Module', 'get_module_bridge_custom_action_definition' )
            ? Module::get_module_bridge_custom_action_definition( $node_type )
            : null;

        if ( $node_type === 'action_external' ) {
            $route = __( 'External webhook request', 'codela-commerce-toolkit' );
            $recipient_type = 'webhook';
            $recipient = esc_url_raw( (string) ( $node['url'] ?? '' ) );
            if ( $recipient === '' ) {
                $warnings[] = __( 'Webhook URL is empty.', 'codela-commerce-toolkit' );
            } elseif ( ! wp_http_validate_url( $recipient ) ) {
                $warnings[] = __( 'Webhook URL is invalid.', 'codela-commerce-toolkit' );
            }
        } elseif ( $node_type === 'action_internal' ) {
            if ( $channel === '' ) {
                $warnings[] = __( 'Internal channel is empty.', 'codela-commerce-toolkit' );
            }

            $is_order_email = $channel === 'email' && in_array( $event, [ 'order.created', 'order.status_changed', 'order.completed', 'order.cancelled', 'order.refunded' ], true );
            $runtime_loaded = self::ensure_canvas_runtime_loaded();
            if ( $is_order_email ) {
                $route = __( 'WooCommerce email trigger', 'codela-commerce-toolkit' );
            } elseif ( $runtime_loaded && CanvasRuntime::is_native_internal_action_supported( $event, $node ) ) {
                $route = class_exists( '\Codela\Modules\Notifications\Module' )
                    ? __( 'Native notification module', 'codela-commerce-toolkit' )
                    : __( 'Generic native internal delivery', 'codela-commerce-toolkit' );
            } else {
                $route = __( 'Extension hook only', 'codela-commerce-toolkit' );
                if ( ! $runtime_loaded ) {
                    $warnings[] = __( 'Canvas runtime could not be loaded for native internal route detection.', 'codela-commerce-toolkit' );
                } else {
                    $warnings[] = __( 'This event and channel are not part of the native runtime matrix.', 'codela-commerce-toolkit' );
                }
            }

            $recipient_type = self::resolve_recipient_type( $event, $node );
            $recipient = self::resolve_native_recipient( $event, $effective_payload, $channel, $node );
            if ( $recipient === '' && $recipient_type === 'customer' ) {
                $warnings[] = __( 'Customer recipient could not be resolved from sample payload or order fallback.', 'codela-commerce-toolkit' );
            }
            if ( $recipient === '' && $recipient_type === 'admin' ) {
                $warnings[] = __( 'Admin recipient is empty for the selected channel.', 'codela-commerce-toolkit' );
            }
        } elseif ( is_array( $custom_definition ) ) {
            $label = (string) ( $custom_definition['label'] ?? $node_type );
            $route = sprintf(
                /* translators: %s: custom action label */
                __( 'Bridge action: %s', 'codela-commerce-toolkit' ),
                $label
            );
            $requirements = is_array( $custom_definition['requirements'] ?? null ) ? $custom_definition['requirements'] : [];

            foreach ( (array) ( $custom_definition['fields'] ?? [] ) as $field ) {
                if ( ! is_array( $field ) || empty( $field['required'] ) ) {
                    continue;
                }

                $field_key = (string) ( $field['key'] ?? '' );
                if ( $field_key === '' ) {
                    continue;
                }

                $field_type = (string) ( $field['type'] ?? 'text' );
                $field_value = $node[ $field_key ] ?? null;
                $is_empty_number = $field_type === 'number' && ( ! is_numeric( $field_value ) || (int) $field_value < (int) ( $field['min'] ?? 1 ) );
                $is_empty_text = $field_type !== 'number' && $field_type !== 'checkbox' && trim( (string) $field_value ) === '';

                if ( $is_empty_number || $is_empty_text ) {
                    $field_label = (string) ( $field['label'] ?? $field['label_i18n_key'] ?? $field_key );
                    $warnings[]  = sprintf(
                        /* translators: %s: field label */
                        __( 'Required action field is empty: %s', 'codela-commerce-toolkit' ),
                        $field_label
                    );
                }
            }

            if ( ! empty( $requirements['order_payload'] ) && empty( $effective_payload['order']['id'] ) ) {
                $warnings[] = __( 'Order payload is missing or incomplete. The sample event must provide order.id (or nested payload.order.id) for this action.', 'codela-commerce-toolkit' );
            }
            if ( ! empty( $requirements['ticket_payload'] ) && empty( $effective_payload['ticket']['id'] ) ) {
                $warnings[] = __( 'Ticket payload is missing or incomplete. The sample event must provide ticket.id (or nested payload.ticket.id) for this action.', 'codela-commerce-toolkit' );
            }
            if ( ! empty( $requirements['cart_payload'] ) && empty( $effective_payload['cart']['id'] ) ) {
                $warnings[] = __( 'Cart payload is missing or incomplete. The sample event must provide cart.id (or nested payload.cart.id) for this action.', 'codela-commerce-toolkit' );
            }
            if ( ! empty( $requirements['eft_payload'] ) ) {
                $eft_id = absint( $effective_payload['eft']['request_id'] ?? ( $effective_payload['eft']['id'] ?? 0 ) );
                if ( $eft_id <= 0 ) {
                    $warnings[] = __( 'EFT payload is missing or incomplete. The sample event must provide eft.request_id or eft.id (or nested payload.eft.request_id / payload.eft.id) for this action.', 'codela-commerce-toolkit' );
                }
            }
            if ( ! empty( $requirements['quote_payload'] ) ) {
                $quote_id = absint( $effective_payload['quote']['id'] ?? 0 );
                if ( $quote_id <= 0 ) {
                    $warnings[] = __( 'Quote payload is missing or incomplete. The sample event must provide quote.id (or nested payload.quote.id) for this action.', 'codela-commerce-toolkit' );
                }
            }
        } elseif ( $node_type === 'trigger' ) {
            $route = __( 'Trigger test dispatch', 'codela-commerce-toolkit' );
        } elseif ( $node_type === 'filter' ) {
            $kind = sanitize_key( (string) ( $node['kind'] ?? 'status_transition' ) );
            if ( $kind === 'field_match' ) {
                $route = __( 'Field match condition', 'codela-commerce-toolkit' );
                if ( trim( (string) ( $node['field_path'] ?? '' ) ) === '' ) {
                    $warnings[] = __( 'Condition field is empty.', 'codela-commerce-toolkit' );
                }
            } else {
                $route = __( 'Status transition condition', 'codela-commerce-toolkit' );
            }
        } elseif ( $node_type === 'condition' ) {
            $route = __( 'If / else condition', 'codela-commerce-toolkit' );
            if ( trim( (string) ( $node['field_path'] ?? '' ) ) === '' ) {
                $warnings[] = __( 'Condition field is empty.', 'codela-commerce-toolkit' );
            }
        }

        return [
            'route' => $route,
            'recipient_type' => $recipient_type,
            'recipient' => (string) $recipient,
            'warnings' => array_values( array_filter( array_map( 'strval', $warnings ) ) ),
            'payload_keys' => array_keys( $envelope ),
        ];
    }

    public static function build_sample_payload( string $event ): array {
        $base = [
            'order'    => [
                'id'          => 320,
                'number'      => '320',
                'status'      => 'processing',
                'status_from' => 'pending',
                'status_to'   => 'processing',
                'total'       => '299.00',
                'currency'    => 'TRY',
            ],
            'customer' => [
                'id'    => 15,
                'email' => 'john@example.com',
                'name'  => 'John Doe',
                'phone' => '+905551234567',
            ],
        ];

        switch ( $event ) {
            case 'cargo.tracking_saved':
                $base['shipment'] = [
                    'carrier'       => 'yurtici',
                    'carrier_label' => 'Yurtiçi Kargo',
                    'tracking_no'   => 'YT123456789TR',
                ];
                break;
            case 'delay.detected':
                $base['delay'] = [
                    'days' => 3,
                ];
                break;
            case 'review.request_due':
                $base['review'] = [
                    'url' => home_url( '/review/order-320' ),
                ];
                break;
            case 'payment.overdue':
                $base['reminder'] = [
                    'days_overdue' => 2,
                ];
                break;
            case 'cart.abandoned':
            case 'cart.recovered':
                unset( $base['order'] );
                $base['cart'] = [
                    'id'           => 901,
                    'recovery_url' => home_url( '/cart/?recover=901' ),
                    'subtotal'     => '249.00',
                    'currency'     => 'TRY',
                ];
                break;
            case 'support.ticket_created':
            case 'support.ticket_replied':
            case 'support.ticket_status_changed':
                unset( $base['order'] );
                $base['ticket'] = [
                    'id'            => 8801,
                    'subject'       => 'Shipment was not delivered',
                    'status'        => 'open',
                    'status_from'   => 'pending',
                    'status_to'     => 'open',
                    'reply_excerpt' => 'The customer reported a shipment delay.',
                ];
                break;
            case 'eft.request_created':
            case 'eft.request_approved':
                $base['eft'] = [
                    'id'         => 4501,
                    'request_id' => 4501,
                    'amount'     => '299.00',
                    'currency'   => 'TRY',
                    'bank'       => 'Garanti BBVA',
                ];
                break;
            case 'stock.low':
            case 'stock.out':
                unset( $base['order'] );
                $base['product'] = [
                    'id'   => 781,
                    'name' => 'Example Product',
                    'sku'  => 'ORNEK-781',
                ];
                $base['stock'] = [
                    'quantity' => $event === 'stock.out' ? 0 : 2,
                ];
                break;
        }

        return $base;
    }

    private static function resolve_recipient_type( string $event, array $node = [] ): string {
        $recipient_type = sanitize_key( (string) ( $node['recipient_type'] ?? '' ) );
        if ( in_array( $recipient_type, [ 'admin', 'customer' ], true ) ) {
            return $recipient_type;
        }

        if ( ! self::ensure_canvas_runtime_loaded() ) {
            return 'customer';
        }

        $map = CanvasRuntime::get_default_internal_recipient_map();
        return sanitize_key( (string) ( $map[ $event ] ?? 'customer' ) );
    }

    public static function deliver_external( string $node_id, string $event, array $payload, callable $get_state, callable $find_node, callable $append_log ): void {
        $node_id = sanitize_text_field( $node_id );
        if ( $node_id === '' ) {
            return;
        }

        $state = $get_state();
        $node  = $find_node( $state, $node_id );
        if ( ! is_array( $node ) || ( $node['type'] ?? '' ) !== 'action_external' || empty( $node['enabled'] ) ) {
            return;
        }

        $retry_meta       = isset( $payload['__codela_retry_meta'] ) && is_array( $payload['__codela_retry_meta'] ) ? $payload['__codela_retry_meta'] : [];
        $delivery_payload = isset( $payload['__codela_original_payload'] ) && is_array( $payload['__codela_original_payload'] ) ? $payload['__codela_original_payload'] : $payload;
        $effective_payload = is_array( $delivery_payload['payload'] ?? null ) ? $delivery_payload['payload'] : $delivery_payload;
        $attempt          = max( 0, (int) ( $retry_meta['attempt'] ?? 0 ) );

        $url = esc_url_raw( (string) ( $node['url'] ?? '' ) );
        $url_check = self::validate_outbound_webhook_url( $url );
        if ( is_wp_error( $url_check ) ) {
            $append_log(
                [
                    'node_id'          => $node_id,
                    'event'            => $event,
                    'url'              => $url,
                    'http_code'        => 0,
                    'response_excerpt' => $url_check->get_error_message(),
                    'status'           => 'failed',
                    'sent_at'          => current_time( 'mysql' ),
                ]
            );
            return;
        }

        $order = null;
        if ( ! empty( $effective_payload['order']['id'] ) && function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( (int) $effective_payload['order']['id'] );
        }

        $secret       = self::decrypt_webhook_secret( (string) ( $node['secret'] ?? '' ) );
        $http_method  = strtoupper( sanitize_text_field( (string) ( $node['http_method'] ?? 'POST' ) ) );
        $timeout      = max( 1, min( 30, (int) ( $node['timeout_seconds'] ?? 8 ) ) );
        $body_mode    = sanitize_key( (string) ( $node['body_mode'] ?? 'auto' ) );
        $body_template = (string) ( $node['body_template'] ?? '' );
        $max_attempts = max( 0, min( 10, (int) ( $node['retry_max_attempts'] ?? 0 ) ) );
        $backoff      = max( 1, (int) ( $node['retry_backoff_seconds'] ?? 30 ) );
        if ( ! in_array( $http_method, [ 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ], true ) ) {
            $http_method = 'POST';
        }

        $content_type = 'application/json; charset=utf-8';
        $body         = '';
        if ( $body_mode === 'json_template' ) {
            $body = self::render_template_tokens( $body_template, $event, $effective_payload, $order );
        } elseif ( $body_mode === 'raw' ) {
            $body         = self::render_template_tokens( $body_template, $event, $effective_payload, $order );
            $content_type = 'text/plain; charset=utf-8';
        } elseif ( $body_mode === 'form' ) {
            $body         = self::parse_form_body( self::render_template_tokens( $body_template, $event, $effective_payload, $order ) );
            $content_type = 'application/x-www-form-urlencoded';
        } else {
            $body = wp_json_encode( $delivery_payload );
        }

        $headers = [
            'Content-Type'   => $content_type,
            'X-Codela-Event' => $event,
        ];
        $custom_headers = isset( $node['custom_headers'] ) && is_array( $node['custom_headers'] ) ? $node['custom_headers'] : [];
        foreach ( $custom_headers as $header ) {
            if ( ! is_array( $header ) ) {
                continue;
            }

            $key = sanitize_text_field( (string) ( $header['key'] ?? '' ) );
            if ( $key === '' ) {
                continue;
            }

            if ( ! preg_match( '/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+$/', $key ) ) {
                continue;
            }

            if ( in_array( strtolower( $key ), [ 'x-codela-signature', 'x-codela-event' ], true ) ) {
                continue;
            }

            $rendered_value    = self::render_template_tokens( (string) ( $header['value'] ?? '' ), $event, $effective_payload, $order );
            $headers[ $key ] = str_replace( [ "\r", "\n", "\0" ], '', $rendered_value );
        }

        if ( $secret !== '' && in_array( $http_method, [ 'POST', 'PUT', 'PATCH' ], true ) ) {
            $signature_body = is_array( $body ) ? http_build_query( $body, '', '&' ) : (string) $body;
            $headers['X-Codela-Signature'] = 'sha256=' . hash_hmac( 'sha256', $signature_body, $secret );
        }

        $args = [
            'method'             => $http_method,
            'timeout'            => $timeout,
            'redirection'        => 0,
            'headers'            => $headers,
            'reject_unsafe_urls' => true,
        ];
        if ( in_array( $http_method, [ 'POST', 'PUT', 'PATCH' ], true ) ) {
            $args['body']        = $body;
            $args['data_format'] = 'body';
        }

        $response = wp_remote_request( $url, $args );

        $success = ! is_wp_error( $response );
        $code    = $success ? (int) wp_remote_retrieve_response_code( $response ) : 0;
        $message = $success ? (string) wp_remote_retrieve_body( $response ) : $response->get_error_message();
        $message = wp_strip_all_tags( $message );

        if ( strlen( $message ) > 220 ) {
            $message = substr( $message, 0, 220 ) . '...';
        }

        $append_log(
            [
                'node_id'          => $node_id,
                'event'            => $event,
                'url'              => $url,
                'http_code'        => $code,
                'response_excerpt' => $message,
                'status'           => $success && $code >= 200 && $code < 300 ? 'success' : 'failed',
                'sent_at'          => current_time( 'mysql' ),
            ]
        );

        $should_retry = ( is_wp_error( $response ) || $code >= 500 ) && $attempt < $max_attempts;
        if ( $should_retry ) {
            wp_schedule_single_event(
                time() + ( $backoff * ( 2 ** $attempt ) ),
                'codela_canvas_deliver_external',
                [
                    $node_id,
                    $event,
                    [
                        '__codela_original_payload' => $delivery_payload,
                        '__codela_retry_meta'      => [
                            'attempt' => $attempt + 1,
                        ],
                    ],
                ]
            );
        }
    }
}
