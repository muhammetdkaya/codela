<?php
namespace Codela\Modules\Webhooks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CanvasRuntime {
    public static function get_internal_delivery_contract(): array {
        $matrix           = self::get_native_internal_action_matrix();
        $native_channels  = self::collect_native_channels( $matrix );
        $native_events    = array_keys( $matrix );
        $event_summaries  = [];
        $variant_count    = 0;

        foreach ( $matrix as $event => $specs ) {
            $channels = [];
            foreach ( $specs as $spec ) {
                $channel = sanitize_key( (string) ( $spec['channel'] ?? '' ) );
                if ( $channel !== '' ) {
                    $channels[ $channel ] = true;
                }
            }

            $event_summaries[ (string) $event ] = [
                'channels' => array_keys( $channels ),
                'variants' => count( $specs ),
            ];

            $variant_count += count( $specs );
        }

        return [
            'native_channels'        => $native_channels,
            'native_events'          => $native_events,
            'native_variant_count'   => $variant_count,
            'native_event_summaries' => $event_summaries,
            'extension_hooks'        => [ 'codela_canvas_deliver_internal', 'codela_canvas_deliver_internal_email' ],
            'smoke_cases'            => self::get_native_smoke_test_matrix(),
        ];
    }

    public static function get_supported_internal_events(): array {
        if ( class_exists( __NAMESPACE__ . '\Module' ) && method_exists( Module::class, 'get_supported_internal_events' ) ) {
            return Module::get_supported_internal_events();
        }

        return array_keys( self::get_native_internal_action_matrix() );
    }

    public static function get_runtime_action_catalog( array $catalog, array $supported_internal_events = [] ): array {
        $matrix  = self::get_native_internal_action_matrix();
        $runtime = [];

        foreach ( $catalog as $event => $actions ) {
            $event_key      = (string) $event;
            $allowed_specs  = $matrix[ $event_key ] ?? [];
            $runtime_actions = [];

            foreach ( (array) $actions as $action ) {
                if ( ! is_array( $action ) ) {
                    continue;
                }

                if ( self::matches_native_action_spec( $action, $allowed_specs ) ) {
                    $runtime_actions[] = $action;
                }
            }

            $runtime[ $event_key ] = array_values( $runtime_actions );
        }

        return $runtime;
    }


    public static function is_native_internal_action_supported( string $event, array $node ): bool {
        $matrix = self::get_native_internal_action_matrix();
        return self::matches_native_action_spec( $node, $matrix[ $event ] ?? [] );
    }


    public static function get_native_smoke_test_matrix(): array {
        if ( class_exists( __NAMESPACE__ . '\Module' ) && method_exists( Module::class, 'get_internal_notification_smoke_matrix' ) ) {
            return Module::get_internal_notification_smoke_matrix();
        }

        return [
            'order.created' => [
                'recipient' => 'customer',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'order.id', 'order.number', 'customer.email', 'customer.phone' ],
            ],
            'order.status_changed' => [
                'recipient' => 'customer',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'order.id', 'order.status_from', 'order.status_to', 'customer.email', 'customer.phone' ],
            ],
            'order.completed' => [
                'recipient' => 'customer',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'order.id', 'order.number', 'customer.email', 'customer.phone' ],
            ],
            'order.cancelled' => [
                'recipient' => 'customer',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'order.id', 'order.number', 'customer.email', 'customer.phone' ],
            ],
            'order.refunded' => [
                'recipient' => 'customer',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'order.id', 'order.number', 'customer.email', 'customer.phone' ],
            ],
            'cargo.tracking_saved' => [
                'recipient' => 'admin',
                'channels'  => [],
                'payload'   => [ 'order.id', 'shipment.tracking_no' ],
            ],
            'delay.detected' => [
                'recipient' => 'customer',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'order.id', 'delay.days' ],
            ],
            'review.request_due' => [
                'recipient' => 'customer',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'order.id', 'review.url' ],
            ],
            'payment.overdue' => [
                'recipient' => 'customer',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'order.id', 'reminder.days_overdue' ],
            ],
            'cart.abandoned' => [
                'recipient' => 'customer',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'customer.email', 'customer.phone', 'cart.recovery_url' ],
            ],
            'cart.recovered' => [
                'recipient' => 'admin',
                'channels'  => [],
                'payload'   => [ 'customer.email', 'cart.id', 'cart.total' ],
            ],
            'support.ticket_created' => [
                'recipient' => 'admin',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'ticket.id', 'ticket.subject', 'ticket.status' ],
            ],
            'support.ticket_replied' => [
                'recipient' => 'customer',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'ticket.id', 'ticket.subject', 'ticket.reply_excerpt' ],
            ],
            'support.ticket_status_changed' => [
                'recipient' => 'customer',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'ticket.id', 'ticket.status_from', 'ticket.status_to' ],
            ],
            'eft.request_created' => [
                'recipient' => 'admin',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'eft.id', 'eft.amount', 'eft.currency' ],
            ],
            'eft.request_approved' => [
                'recipient' => 'admin',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'eft.id', 'eft.amount', 'eft.currency' ],
            ],
            'stock.low' => [
                'recipient' => 'admin',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'product.id', 'product.name', 'stock.quantity' ],
            ],
            'stock.out' => [
                'recipient' => 'admin',
                'channels'  => [ 'email', 'whatsapp', 'sms' ],
                'payload'   => [ 'product.id', 'product.name', 'stock.quantity' ],
            ],
        ];
    }

    public static function get_native_internal_action_matrix(): array {
        if ( class_exists( __NAMESPACE__ . '\Module' ) && method_exists( Module::class, 'get_internal_notification_native_matrix' ) ) {
            return Module::get_internal_notification_native_matrix();
        }

        return [
            'order.created' => [
                [ 'channel' => 'email', 'source' => 'woocommerce' ],
                [ 'channel' => 'whatsapp' ],
                [ 'channel' => 'sms' ],
            ],
            'order.status_changed' => [
                [ 'channel' => 'email', 'source' => 'woocommerce', 'template_key' => 'status_on-hold', 'to_status' => 'on-hold' ],
                [ 'channel' => 'whatsapp', 'template_key' => 'status_on-hold', 'to_status' => 'on-hold' ],
                [ 'channel' => 'sms', 'template_key' => 'status_on-hold', 'to_status' => 'on-hold' ],
                [ 'channel' => 'email', 'source' => 'woocommerce', 'template_key' => 'status_processing', 'to_status' => 'processing' ],
                [ 'channel' => 'whatsapp', 'template_key' => 'status_processing', 'to_status' => 'processing' ],
                [ 'channel' => 'sms', 'template_key' => 'status_processing', 'to_status' => 'processing' ],
                [ 'channel' => 'email', 'source' => 'woocommerce', 'template_key' => 'status_shipped', 'to_status' => 'kargoda' ],
                [ 'channel' => 'whatsapp', 'template_key' => 'status_shipped', 'to_status' => 'kargoda' ],
                [ 'channel' => 'sms', 'template_key' => 'status_shipped', 'to_status' => 'kargoda' ],
            ],
            'order.completed' => [
                [ 'channel' => 'email', 'source' => 'woocommerce', 'template_key' => 'status_completed' ],
                [ 'channel' => 'whatsapp', 'template_key' => 'status_completed' ],
                [ 'channel' => 'sms', 'template_key' => 'status_completed' ],
            ],
            'order.cancelled' => [
                [ 'channel' => 'email', 'source' => 'woocommerce', 'template_key' => 'status_cancelled' ],
                [ 'channel' => 'whatsapp', 'template_key' => 'status_cancelled' ],
                [ 'channel' => 'sms', 'template_key' => 'status_cancelled' ],
            ],
            'order.refunded' => [
                [ 'channel' => 'email', 'source' => 'woocommerce', 'template_key' => 'status_refunded' ],
                [ 'channel' => 'whatsapp', 'template_key' => 'status_refunded' ],
                [ 'channel' => 'sms', 'template_key' => 'status_refunded' ],
            ],
            'cargo.tracking_saved' => [],
            'delay.detected' => [
                [ 'channel' => 'email' ],
                [ 'channel' => 'whatsapp' ],
                [ 'channel' => 'sms' ],
            ],
            'review.request_due' => [
                [ 'channel' => 'email' ],
                [ 'channel' => 'whatsapp' ],
                [ 'channel' => 'sms' ],
            ],
            'payment.overdue' => [
                [ 'channel' => 'email' ],
                [ 'channel' => 'whatsapp' ],
                [ 'channel' => 'sms' ],
            ],
            'cart.abandoned' => [
                [ 'channel' => 'email' ],
                [ 'channel' => 'whatsapp' ],
                [ 'channel' => 'sms' ],
            ],
            'support.ticket_created' => [
                [ 'channel' => 'email' ],
                [ 'channel' => 'whatsapp' ],
                [ 'channel' => 'sms' ],
            ],
            'support.ticket_replied' => [
                [ 'channel' => 'email' ],
                [ 'channel' => 'whatsapp' ],
                [ 'channel' => 'sms' ],
            ],
            'support.ticket_status_changed' => [
                [ 'channel' => 'email' ],
                [ 'channel' => 'whatsapp' ],
                [ 'channel' => 'sms' ],
            ],
            'eft.request_created' => [
                [ 'channel' => 'email' ],
                [ 'channel' => 'whatsapp' ],
                [ 'channel' => 'sms' ],
            ],
            'eft.request_approved' => [
                [ 'channel' => 'email' ],
                [ 'channel' => 'whatsapp' ],
                [ 'channel' => 'sms' ],
            ],
            'stock.low' => [
                [ 'channel' => 'email' ],
                [ 'channel' => 'whatsapp' ],
                [ 'channel' => 'sms' ],
            ],
            'stock.out' => [
                [ 'channel' => 'email' ],
                [ 'channel' => 'whatsapp' ],
                [ 'channel' => 'sms' ],
            ],
        ];
    }

    private static function matches_native_action_spec( array $action, array $allowed_specs ): bool {
        if ( empty( $allowed_specs ) ) {
            return false;
        }

        $normalized = self::normalize_action_spec( $action );

        foreach ( $allowed_specs as $spec ) {
            if ( self::normalize_action_spec( $spec ) === $normalized ) {
                return true;
            }
        }

        return false;
    }

    private static function normalize_action_spec( array $spec ): array {
        return [
            'channel'      => sanitize_key( (string) ( $spec['channel'] ?? '' ) ),
            'source'       => sanitize_key( (string) ( $spec['source'] ?? '' ) ),
            'template_key' => sanitize_key( (string) ( $spec['template_key'] ?? '' ) ),
            'to_status'    => sanitize_key( (string) ( $spec['to_status'] ?? '' ) ),
        ];
    }

    public static function get_default_internal_recipient_map(): array {
        if ( class_exists( __NAMESPACE__ . '\Module' ) && method_exists( Module::class, 'get_default_internal_recipient_map' ) ) {
            return Module::get_default_internal_recipient_map();
        }

        return [
            'order.created'                => 'admin',
            'order.status_changed'         => 'customer',
            'order.completed'              => 'customer',
            'order.cancelled'              => 'customer',
            'order.refunded'               => 'customer',
            'cargo.tracking_saved'         => 'admin',
            'delay.detected'               => 'customer',
            'review.request_due'           => 'customer',
            'payment.overdue'              => 'customer',
            'cart.abandoned'               => 'customer',
            'cart.recovered'               => 'admin',
            'support.ticket_created'       => 'admin',
            'support.ticket_replied'       => 'customer',
            'support.ticket_status_changed'=> 'customer',
            'eft.request_created'          => 'admin',
            'eft.request_approved'         => 'admin',
            'stock.low'                    => 'admin',
            'stock.out'                    => 'admin',
        ];
    }

    private static function collect_native_channels( array $matrix ): array {
        $channels = [];

        foreach ( $matrix as $specs ) {
            foreach ( $specs as $spec ) {
                $channel = sanitize_key( (string) ( $spec['channel'] ?? '' ) );
                if ( $channel !== '' ) {
                    $channels[ $channel ] = true;
                }
            }
        }

        return array_keys( $channels );
    }
}
