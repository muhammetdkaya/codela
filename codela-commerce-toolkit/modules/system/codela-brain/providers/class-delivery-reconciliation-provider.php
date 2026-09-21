<?php
namespace Codela\System\CodelaBrain\Providers;

use Codela\System\CodelaBrain\Brain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class DeliveryReconciliationProvider {
    private const WINDOW_SECONDS = 300;

    public static function get_tasks(): array {
        if ( ! Brain::can_use_manage_module( 'webhooks' ) || ! Brain::can_use_manage_module( 'notifications' ) || ! function_exists( 'codela_webhooks_get_logs' ) ) {
            return [];
        }

        $node_map = self::get_canvas_node_map();
        $handoffs = self::get_recent_handoff_logs( $node_map );
        if ( empty( $handoffs ) ) {
            return [];
        }

        $notification_logs = self::get_recent_notification_logs();
        $issues            = [];

        foreach ( $handoffs as $handoff ) {
            $matches = self::find_notification_matches( $handoff, $notification_logs );
            if ( ! empty( $matches ) ) {
                continue;
            }

            $issues[] = $handoff;
            if ( count( $issues ) >= 5 ) {
                break;
            }
        }

        if ( empty( $issues ) ) {
            return [];
        }

        $task = self::build_task( $issues );
        if ( Brain::is_task_resolved( (string) ( $task['id'] ?? '' ), $task ) ) {
            return [];
        }

        return [ $task ];
    }

    private static function get_recent_handoff_logs( array $node_map ): array {
        $logs  = array_reverse( array_values( (array) codela_webhooks_get_logs() ) );
        $since = time() - DAY_IN_SECONDS;
        $items = [];

        foreach ( $logs as $index => $log ) {
            if ( ! is_array( $log ) ) {
                continue;
            }

            $status = sanitize_key( (string) ( $log['status'] ?? '' ) );
            if ( 'filtered' !== $status ) {
                continue;
            }

            $excerpt = (string) ( $log['response_excerpt'] ?? '' );
            if ( ! self::is_delivery_handoff_excerpt( $excerpt ) ) {
                continue;
            }

            $timestamp = self::parse_time( (string) ( $log['sent_at'] ?? '' ) );
            if ( $timestamp <= 0 || $timestamp < $since ) {
                continue;
            }

            $node_id = sanitize_text_field( (string) ( $log['node_id'] ?? '' ) );
            $node    = is_array( $node_map[ $node_id ] ?? null ) ? $node_map[ $node_id ] : [];
            $channel = sanitize_key( (string) ( $log['channel'] ?? ( $node['channel'] ?? '' ) ) );
            if ( ! in_array( $channel, [ 'email', 'sms', 'whatsapp' ], true ) ) {
                continue;
            }

            $items[] = [
                'id'             => sanitize_key( 'handoff_' . $index . '_' . $node_id ),
                'node_id'        => $node_id,
                'node_label'     => self::get_node_label( $node ),
                'event'          => sanitize_key( (string) ( $log['event'] ?? ( $node['event'] ?? '' ) ) ),
                'channel'        => $channel,
                'recipient_type' => self::get_recipient_type( $node ),
                'order_number'   => sanitize_text_field( (string) ( $log['order_number'] ?? ( $log['order_id'] ?? '' ) ) ),
                'timestamp'      => $timestamp,
                'sent_at'        => (string) ( $log['sent_at'] ?? '' ),
            ];
        }

        return $items;
    }

    private static function get_recent_notification_logs(): array {
        if ( ! class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            return [];
        }

        $since = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
        $rows  = \Codela\Modules\Notifications\Module::get_recent_log_rows( [
            'since_gmt' => $since,
            'limit'     => 250,
        ] );

        if ( empty( $rows ) ) {
            return [];
        }

        foreach ( $rows as &$row ) {
            $row['ID']             = absint( $row['id'] ?? 0 );
            $row['post_title']     = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
            $row['post_content']   = (string) ( $row['message'] ?? '' );
            $row['post_status']    = ! empty( $row['success'] ) ? 'publish' : 'draft';
            $row['post_date_gmt']  = (string) ( $row['created_at_gmt'] ?? '' );
            $row['post_date']      = (string) ( $row['created_at'] ?? '' );
            $row['channel']        = sanitize_key( (string) ( $row['channel'] ?? '' ) );
            $row['source']         = sanitize_text_field( (string) ( $row['source'] ?? '' ) );
            $row['recipient_type'] = sanitize_key( (string) ( $row['recipient_type'] ?? '' ) );
            $row['timestamp']      = self::parse_time( (string) ( $row['created_at'] ?? ( $row['created_at_gmt'] ?? '' ) ) );
            $row['haystack']       = strtolower( (string) ( $row['title'] ?? '' ) . ' ' . (string) ( $row['message'] ?? '' ) . ' ' . (string) ( $row['source'] ?? '' ) );
        }
        unset( $row );

        return $rows;
    }

    private static function find_notification_matches( array $handoff, array $notification_logs ): array {
        $matches      = [];
        $channel      = sanitize_key( (string) ( $handoff['channel'] ?? '' ) );
        $recipient    = sanitize_key( (string) ( $handoff['recipient_type'] ?? '' ) );
        $event        = sanitize_key( (string) ( $handoff['event'] ?? '' ) );
        $order_number = preg_replace( '/\D+/', '', (string) ( $handoff['order_number'] ?? '' ) );
        $timestamp    = absint( $handoff['timestamp'] ?? 0 );

        foreach ( $notification_logs as $log ) {
            if ( $channel !== sanitize_key( (string) ( $log['channel'] ?? '' ) ) ) {
                continue;
            }

            $log_ts = absint( $log['timestamp'] ?? 0 );
            if ( $timestamp <= 0 || $log_ts <= 0 || abs( $timestamp - $log_ts ) > self::WINDOW_SECONDS ) {
                continue;
            }

            $log_recipient = sanitize_key( (string) ( $log['recipient_type'] ?? '' ) );
            if ( '' === $order_number && '' !== $recipient && '' !== $log_recipient && $recipient !== $log_recipient ) {
                continue;
            }

            $haystack = (string) ( $log['haystack'] ?? '' );
            if ( '' !== $order_number && ! str_contains( $haystack, $order_number ) ) {
                continue;
            }

            if ( ! self::event_matches_source( $event, $haystack ) ) {
                continue;
            }

            $matches[] = $log;
        }

        return $matches;
    }

    private static function build_task( array $issues ): array {
        $first      = is_array( $issues[0] ?? null ) ? $issues[0] : [];
        $count      = count( $issues );
        $last_seen  = max( array_map( static fn( array $item ): int => absint( $item['timestamp'] ?? 0 ), $issues ) );
        $canvas_url = \codela_get_brain_tab_url( 'webhooks', [ 'wpc_filter' => 'filtered' ] );
        $notify_url = \codela_get_brain_tab_url( 'notifications' );
        $key        = sanitize_key( 'brain_delivery_reconciliation_' . gmdate( 'YmdH', $last_seen ?: time() ) );

        $children = [];
        foreach ( array_slice( $issues, 0, 3 ) as $index => $issue ) {
            $channel_label = self::format_channel( sanitize_key( (string) ( $issue['channel'] ?? '' ) ) );
            $event_label   = self::format_event( sanitize_key( (string) ( $issue['event'] ?? '' ) ) );
            $order_number  = sanitize_text_field( (string) ( $issue['order_number'] ?? '' ) );
            $title         = $order_number !== ''
                ? sprintf(
                    /* translators: 1: order number, 2: channel label. */
                    __( '#%1$s %2$s handoff', 'codela-commerce-toolkit' ),
                    $order_number,
                    $channel_label
                )
                : sprintf(
                    /* translators: 1: event label, 2: channel label. */
                    __( '%1$s %2$s handoff', 'codela-commerce-toolkit' ),
                    $event_label,
                    $channel_label
                );

            $children[] = [
                'id'           => sanitize_key( $key . '_' . $index ),
                'module'       => 'webhooks',
                'module_label' => __( 'System', 'codela-commerce-toolkit' ),
                'title'        => $title,
                'desc'         => __( 'Flowboard skipped this action because another module should send it, but Brain could not find the matching delivery log.', 'codela-commerce-toolkit' ),
                'time'         => self::format_time( absint( $issue['timestamp'] ?? 0 ) ),
                'last_seen_ts' => absint( $issue['timestamp'] ?? 0 ),
                'color'        => 'var(--cdl-orange)',
                'icon'         => 'activity',
                'reason'       => __( 'When Flowboard skips a notification handoff, the responsible module should still write a matching delivery log.', 'codela-commerce-toolkit' ),
                'impact'       => __( 'The notification may have been sent without being logged, or it may not have been sent at all.', 'codela-commerce-toolkit' ),
                'suggestion'   => __( 'Check the Flowboard and Notification Center logs for the same cart or order number.', 'codela-commerce-toolkit' ),
                'confidence'   => 0.82,
                'source'       => __( 'Log reconciliation', 'codela-commerce-toolkit' ),
                'severity'     => 'warning',
                'category'     => 'system',
                'root_cause'   => 'delivery_log_mismatch',
                'metrics'      => [
                    'last_seen_ts' => absint( $issue['timestamp'] ?? 0 ),
                    'channel'      => sanitize_key( (string) ( $issue['channel'] ?? '' ) ),
                    'event'        => sanitize_key( (string) ( $issue['event'] ?? '' ) ),
                ],
                'actions'      => [
                    [
                        'type'    => 'secondary',
                        'action'  => 'open_url',
                        'payload' => [ 'url' => esc_url_raw( $canvas_url ) ],
                        'label'   => __( 'Open Flowboard Logs', 'codela-commerce-toolkit' ),
                        'icon'    => 'activity',
                    ],
                ],
            ];
        }

        return [
            'id'           => $key,
            'module'       => 'webhooks',
            'module_label' => __( 'System', 'codela-commerce-toolkit' ),
            'title'        => sprintf(
                /* translators: %d: mismatch count. */
                __( 'Delivery log missing: %d record(s)', 'codela-commerce-toolkit' ),
                $count
            ),
            'desc'         => __( 'Flowboard says another module handled the notification, but Brain could not find the matching delivery log.', 'codela-commerce-toolkit' ),
            'time'         => self::format_time( $last_seen ),
            'last_seen_ts' => $last_seen,
            'color'        => 'var(--cdl-orange)',
            'icon'         => 'activity',
            'reason'       => __( 'Flowboard and the delivery log should describe the same real operation.', 'codela-commerce-toolkit' ),
            'impact'       => __( 'The notification may have been sent without being logged, or it may not have been sent at all.', 'codela-commerce-toolkit' ),
            'suggestion'   => __( 'Open both log screens and confirm whether the notification was delivered, skipped, or not logged.', 'codela-commerce-toolkit' ),
            'confidence'   => 0.84,
            'source'       => __( 'Log reconciliation', 'codela-commerce-toolkit' ),
            'severity'     => 'warning',
            'category'     => 'system',
            'root_cause'   => 'delivery_log_mismatch',
            'metrics'      => [
                'count'        => $count,
                'last_seen_ts' => $last_seen,
                'event'        => sanitize_key( (string) ( $first['event'] ?? '' ) ),
                'channel'      => sanitize_key( (string) ( $first['channel'] ?? '' ) ),
            ],
            'actions'      => [
                [
                    'type'    => 'primary',
                    'action'  => 'open_url',
                    'payload' => [ 'url' => esc_url_raw( $canvas_url ) ],
                    'label'   => __( 'Open Flowboard Logs', 'codela-commerce-toolkit' ),
                    'icon'    => 'activity',
                ],
                [
                    'type'    => 'secondary',
                    'action'  => 'open_url',
                    'payload' => [ 'url' => esc_url_raw( $notify_url ) ],
                    'label'   => __( 'Open Notification Logs', 'codela-commerce-toolkit' ),
                    'icon'    => 'bell',
                ],
                [
                    'type'    => 'secondary',
                    'action'  => 'resolve_log_item',
                    'payload' => [
                        'module'    => 'webhooks',
                        'object_id' => 0,
                        'task_key'  => $key,
                        'title'     => __( 'Delivery log missing', 'codela-commerce-toolkit' ),
                        'admin_url' => esc_url_raw( $canvas_url ),
                    ],
                    'label'   => __( 'Completed', 'codela-commerce-toolkit' ),
                    'icon'    => 'check',
                ],
            ],
            'children'     => $children,
        ];
    }

    private static function get_canvas_node_map(): array {
        $state = get_option( 'codela_canvas_state', [] );
        if ( is_string( $state ) && '' !== $state ) {
            $decoded = json_decode( $state, true );
            $state   = is_array( $decoded ) ? $decoded : [];
        }
        if ( ! is_array( $state ) && function_exists( 'codela_b64_unserialize' ) ) {
            $state = codela_b64_unserialize( $state );
        }
        if ( ! is_array( $state ) ) {
            return [];
        }

        $map = [];
        foreach ( (array) ( $state['nodes'] ?? [] ) as $node ) {
            if ( ! is_array( $node ) ) {
                continue;
            }

            $id = sanitize_text_field( (string) ( $node['id'] ?? '' ) );
            if ( '' !== $id ) {
                $map[ $id ] = $node;
            }
        }

        return $map;
    }

    private static function is_delivery_handoff_excerpt( string $excerpt ): bool {
        $excerpt = strtolower( $excerpt );
        if ( '' === $excerpt || str_contains( $excerpt, 'filter condition' ) || str_contains( $excerpt, 'condition rule' ) ) {
            return false;
        }
        if ( str_contains( $excerpt, 'settings module handles' ) || str_contains( $excerpt, 'canvas skipped to avoid duplicate' ) ) {
            return false;
        }

        return str_contains( $excerpt, 'notification module handles' )
            || str_contains( $excerpt, 'woocommerce handles' )
            || str_contains( $excerpt, 'notification center handles' );
    }

    private static function event_matches_source( string $event, string $haystack ): bool {
        if ( '' === $event ) {
            return true;
        }

        if ( str_starts_with( $event, 'cart.' ) ) {
            return str_contains( $haystack, 'cart-recovery' ) || str_contains( $haystack, 'cart recovery' ) || str_contains( $haystack, 'sepet' );
        }

        if ( str_starts_with( $event, 'order.' ) ) {
            return true;
        }

        return true;
    }

    private static function get_node_label( array $node ): string {
        foreach ( [ 'label', 'title', 'name' ] as $key ) {
            $label = trim( wp_strip_all_tags( (string) ( $node[ $key ] ?? '' ) ) );
            if ( '' !== $label ) {
                return $label;
            }
        }

        return __( 'Delivery action', 'codela-commerce-toolkit' );
    }

    private static function get_recipient_type( array $node ): string {
        $recipient = sanitize_key( (string) ( $node['recipient_type'] ?? '' ) );
        return in_array( $recipient, [ 'admin', 'customer' ], true ) ? $recipient : '';
    }

    private static function format_channel( string $channel ): string {
        $labels = [
            'email'    => __( 'Email', 'codela-commerce-toolkit' ),
            'sms'      => __( 'SMS', 'codela-commerce-toolkit' ),
            'whatsapp' => __( 'WhatsApp', 'codela-commerce-toolkit' ),
        ];

        return $labels[ $channel ] ?? __( 'Notification', 'codela-commerce-toolkit' );
    }

    private static function format_event( string $event ): string {
        $labels = [
            'order.created'        => __( 'New order', 'codela-commerce-toolkit' ),
            'order.status_changed' => __( 'Order status changed', 'codela-commerce-toolkit' ),
            'order.completed'      => __( 'Order completed', 'codela-commerce-toolkit' ),
            'cart.abandoned'       => __( 'Cart abandoned', 'codela-commerce-toolkit' ),
            'cart.recovered'       => __( 'Cart recovered', 'codela-commerce-toolkit' ),
        ];

        return $labels[ $event ] ?? __( 'Notification', 'codela-commerce-toolkit' );
    }

    private static function parse_time( string $time ): int {
        if ( '' === trim( $time ) ) {
            return 0;
        }

        if ( function_exists( 'mysql2date' ) ) {
            $parsed = (int) mysql2date( 'U', $time, false );
            if ( $parsed > 0 ) {
                return $parsed;
            }
        }

        $parsed = strtotime( $time );
        return false === $parsed ? 0 : (int) $parsed;
    }

    private static function format_time( int $timestamp ): string {
        if ( $timestamp <= 0 ) {
            return '';
        }

        return sprintf(
            /* translators: %s: human-readable time difference. */
            __( '%s ago', 'codela-commerce-toolkit' ),
            human_time_diff( $timestamp, current_time( 'timestamp' ) )
        );
    }
}
