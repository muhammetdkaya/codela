<?php
namespace Codela\System\CodelaBrain\Providers;

use Codela\System\CodelaBrain\Brain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class WebhookAdvisoryProvider {

    public static function get_tasks(): array {
        if ( ! Brain::can_use_manage_module( 'webhooks' ) || ! function_exists( 'codela_webhooks_get_logs' ) ) {
            return [];
        }

        $logs = array_reverse( codela_webhooks_get_logs() );
        if ( empty( $logs ) ) {
            return [];
        }

        $node_map = self::get_node_map();
        $groups   = [];

        foreach ( $logs as $log ) {
            if ( ! is_array( $log ) ) {
                continue;
            }

            $status = self::normalize_status( (string) ( $log['status'] ?? '' ) );
            if ( 'failed' !== $status ) {
                continue;
            }

            $node_id    = sanitize_text_field( (string) ( $log['node_id'] ?? '' ) );
            $event      = sanitize_key( (string) ( $log['event'] ?? '' ) );
            $http_code  = absint( $log['http_code'] ?? 0 );
            $node       = $node_map[ $node_id ] ?? [];
            $node_type  = sanitize_key( (string) ( $node['type'] ?? '' ) );
            $channel    = sanitize_key( (string) ( $node['channel'] ?? ( $log['channel'] ?? '' ) ) );
            $node_label = self::normalize_node_label( sanitize_text_field( (string) ( $node['label'] ?? '' ) ) );

            if ( '' === $node_label ) {
                $node_label = self::describe_node( $node_type, $channel );
            }

            $root_cause = self::get_root_cause_key( $status, $http_code, $node_type, $channel );
            if ( 'notification_delivery' === $root_cause && ! self::is_notification_channel_configured( $channel ) ) {
                continue;
            }

            $group_key  = 'brain_webhooks_delivery_attention';

            if ( ! isset( $groups[ $group_key ] ) ) {
                $groups[ $group_key ] = [
                    'key'        => $group_key,
                    'status'     => $status,
                    'event'      => $event,
                    'http_code'  => $http_code,
                    'root_cause' => $root_cause,
                    'log'        => $log,
                    'nodes'      => [],
                    'node_ids'   => [],
                    'events'     => [],
                    'causes'     => [],
                    'statuses'   => [],
                    'types'      => [],
                    'channels'   => [],
                    'http_codes' => [],
                    'items'      => [],
                    'count'      => 0,
                    'first_ts'   => 0,
                    'last_ts'    => 0,
                ];
            }

            $timestamp = self::get_log_timestamp( (string) ( $log['sent_at'] ?? '' ) );

            $groups[ $group_key ]['count']++;
            $groups[ $group_key ]['nodes'][]      = $node_label;
            $groups[ $group_key ]['node_ids'][]   = $node_id;
            $groups[ $group_key ]['events'][]     = $event;
            $groups[ $group_key ]['causes'][]     = $root_cause;
            $groups[ $group_key ]['statuses'][]   = $status;
            $groups[ $group_key ]['http_codes'][] = $http_code;

            if ( '' !== $node_type ) {
                $groups[ $group_key ]['types'][] = $node_type;
            }
            if ( '' !== $channel ) {
                $groups[ $group_key ]['channels'][] = $channel;
            }
            if ( $timestamp > 0 ) {
                $groups[ $group_key ]['first_ts'] = 0 === (int) $groups[ $group_key ]['first_ts']
                    ? $timestamp
                    : min( (int) $groups[ $group_key ]['first_ts'], $timestamp );
                $groups[ $group_key ]['last_ts'] = max( (int) $groups[ $group_key ]['last_ts'], $timestamp );
            }

            if ( $timestamp >= ( time() - HOUR_IN_SECONDS ) ) {
                $groups[ $group_key ]['last_hour_count'] = (int) ( $groups[ $group_key ]['last_hour_count'] ?? 0 ) + 1;
            }
            if ( $timestamp >= ( time() - DAY_IN_SECONDS ) ) {
                $groups[ $group_key ]['last_day_count'] = (int) ( $groups[ $group_key ]['last_day_count'] ?? 0 ) + 1;
            }

            $groups[ $group_key ]['items'][] = [
                'id'         => sanitize_key( (string) ( $log['id'] ?? md5( wp_json_encode( $log ) ) ) ),
                'node_label' => $node_label,
                'status'     => $status,
                'http_code'  => $http_code,
                'sent_at'    => (string) ( $log['sent_at'] ?? '' ),
                'root_cause' => $root_cause,
                'event'      => $event,
            ];
        }

        usort(
            $groups,
            static function( array $a, array $b ): int {
                $a_score = (int) ( $a['last_day_count'] ?? 0 ) + (int) ( $a['count'] ?? 0 );
                $b_score = (int) ( $b['last_day_count'] ?? 0 ) + (int) ( $b['count'] ?? 0 );
                if ( $a_score === $b_score ) {
                    return (int) ( $b['last_ts'] ?? 0 ) <=> (int) ( $a['last_ts'] ?? 0 );
                }
                return $b_score <=> $a_score;
            }
        );

        $tasks = [];
        foreach ( array_slice( $groups, 0, 1 ) as $group ) {
            $task = self::build_task( $group );
            if ( Brain::is_task_resolved( (string) ( $task['id'] ?? '' ), $task ) ) {
                continue;
            }

            $tasks[] = $task;
        }

        return $tasks;
    }

    public static function get_stats(): array {
        if ( ! function_exists( 'codela_webhooks_get_logs' ) ) {
            return [
                'failed'       => 0,
                'repeat_label' => '',
            ];
        }

        $groups = [];
        $failed = 0;

        foreach ( codela_webhooks_get_logs() as $log ) {
            if ( ! is_array( $log ) ) {
                continue;
            }

            $status = self::normalize_status( (string) ( $log['status'] ?? '' ) );
            if ( 'failed' !== $status ) {
                continue;
            }

            $failed++;
            $key = sanitize_key(
                self::get_root_cause_key( $status, absint( $log['http_code'] ?? 0 ), '', sanitize_key( (string) ( $log['channel'] ?? '' ) ) ) . '_' .
                sanitize_key( (string) ( $log['event'] ?? '' ) )
            );

            if ( ! isset( $groups[ $key ] ) ) {
                $groups[ $key ] = 0;
            }
            $groups[ $key ]++;
        }

        arsort( $groups );
        $top_count    = ! empty( $groups ) ? (int) reset( $groups ) : 0;
        $repeat_label = '';

        if ( $top_count > 1 ) {
            $repeat_label = sprintf(
                /* translators: %d: repeat count. */
                __( 'Webhook error repeated %d times', 'codela-commerce-toolkit' ),
                $top_count
            );
        }

        return [
            'failed'       => $failed,
            'repeat_label' => $repeat_label,
        ];
    }

    private static function build_task( array $group ): array {
        $key          = sanitize_key( (string) ( $group['key'] ?? '' ) );
        $statuses     = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) ( $group['statuses'] ?? [] ) ) ) ) );
        $status       = in_array( 'failed', $statuses, true ) ? 'failed' : sanitize_key( (string) ( $group['status'] ?? '' ) );
        $http_code    = self::get_dominant_http_code( (array) ( $group['http_codes'] ?? [] ) );
        $log          = is_array( $group['log'] ?? null ) ? $group['log'] : [];
        $nodes        = array_values( array_unique( array_filter( array_map( 'strval', (array) ( $group['nodes'] ?? [] ) ) ) ) );
        $types        = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) ( $group['types'] ?? [] ) ) ) ) );
        $channels     = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) ( $group['channels'] ?? [] ) ) ) ) );
        $causes       = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) ( $group['causes'] ?? [] ) ) ) ) );
        $events       = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) ( $group['events'] ?? [] ) ) ) ) );
        $count        = max( 1, absint( $group['count'] ?? 1 ) );
        $advice       = self::get_advice( $status, $http_code, $types, $channels );
        $time_window  = self::format_time_window( (int) ( $group['first_ts'] ?? 0 ), (int) ( $group['last_ts'] ?? 0 ), $count );
        $last_hour    = absint( $group['last_hour_count'] ?? 0 );
        $last_day     = absint( $group['last_day_count'] ?? 0 );
        $is_filtered  = 'filtered' === $status;

        $canvas_url = admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=webhooks' );
        $logs_url   = \codela_get_brain_tab_url( 'webhooks', [ 'wpc_filter' => $is_filtered ? 'filtered' : 'failed' ] );

        $title = $is_filtered
            ? sprintf(
                /* translators: %d: grouped record count. */
                __( 'Workflow conditions skipped: %d record(s)', 'codela-commerce-toolkit' ),
                $count
            )
            : sprintf(
                /* translators: %d: grouped record count. */
                __( 'Webhook delivery issues: %d record(s)', 'codela-commerce-toolkit' ),
                $count
            );

        $desc = $advice['desc'];
        if ( ! empty( $nodes ) ) {
            $desc = $is_filtered
                ? sprintf(
                    /* translators: 1: action summary, 2: advisory text. */
                    __( 'Skipped actions: %1$s. %2$s', 'codela-commerce-toolkit' ),
                    self::format_node_summary( $nodes ),
                    $desc
                )
                : sprintf(
                    /* translators: 1: action summary, 2: advisory text. */
                    __( 'Affected actions: %1$s. %2$s', 'codela-commerce-toolkit' ),
                    self::format_node_summary( $nodes ),
                    $desc
                );
        }

        $reason_parts = array_filter(
            [
                $advice['reason'],
                $time_window,
                $last_hour > 0 ? sprintf(
                    /* translators: %d: issue count. */
                    __( '%d record(s) appeared in the last hour.', 'codela-commerce-toolkit' ),
                    $last_hour
                ) : '',
                $last_day > 0 ? sprintf(
                    /* translators: %d: issue count. */
                    __( '%d record(s) appeared in the last 24 hours.', 'codela-commerce-toolkit' ),
                    $last_day
                ) : '',
            ]
        );
        $children = self::build_child_tasks( $group, $advice, $canvas_url, $logs_url, $key );

        return [
            'id'           => $key,
            'module'       => 'webhooks',
            'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
            'title'        => $title,
            'desc'         => $desc,
            'time'         => self::format_log_time( (string) ( $log['sent_at'] ?? '' ) ),
            'last_seen_ts' => absint( $group['last_ts'] ?? 0 ),
            'color'        => $is_filtered ? 'var(--cdl-blue)' : 'var(--cdl-red)',
            'icon'         => $advice['icon'],
            'reason'       => implode( ' ', $reason_parts ),
            'impact'       => self::format_impact( $advice['impact'], count( $nodes ), $count ),
            'suggestion'   => $advice['suggestion'],
            'confidence'   => self::adjust_confidence( (float) $advice['confidence'], $count, $last_hour, $last_day ),
            'source'       => $is_filtered ? __( 'Flowboard logs', 'codela-commerce-toolkit' ) : __( 'Webhook logs', 'codela-commerce-toolkit' ),
            'severity'     => $is_filtered ? 'info' : 'critical',
            'category'     => $is_filtered ? 'system' : 'delivery',
            'root_cause'   => $is_filtered ? 'filter_rule' : 'webhook_delivery_attention',
            'metrics'      => [
                'count'           => $count,
                'affected_nodes'  => count( $nodes ),
                'affected_events' => count( $events ),
                'cause_count'     => count( $causes ),
                'last_hour_count' => $last_hour,
                'last_day_count'  => $last_day,
                'http_code'       => $http_code,
                'last_seen_ts'    => absint( $group['last_ts'] ?? 0 ),
            ],
            'actions'      => [
                [
                    'type'    => 'primary',
                    'action'  => 'open_url',
                    'payload' => [ 'url' => esc_url_raw( $canvas_url ) ],
                    'label'   => __( 'Open Canvas', 'codela-commerce-toolkit' ),
                    'icon'    => 'external-link',
                ],
                [
                    'type'    => 'secondary',
                    'action'  => 'open_url',
                    'payload' => [ 'url' => esc_url_raw( $logs_url ) ],
                    'label'   => __( 'View Logs', 'codela-commerce-toolkit' ),
                    'icon'    => 'activity',
                ],
                [
                    'type'    => 'secondary',
                    'action'  => 'resolve_log_item',
                    'payload' => [
                        'module'    => 'webhooks',
                        'object_id' => 0,
                        'task_key'  => $key,
                        'title'     => $title,
                        'admin_url' => esc_url_raw( $logs_url ),
                    ],
                    'label'   => __( 'Completed', 'codela-commerce-toolkit' ),
                    'icon'    => 'check',
                ],
            ],
            'children'     => $children,
        ];
    }

    private static function build_child_tasks( array $group, array $advice, string $canvas_url, string $logs_url, string $parent_key ): array {
        $items = is_array( $group['items'] ?? null ) ? $group['items'] : [];
        $children = [];

        foreach ( array_slice( $items, 0, 3 ) as $index => $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }

            $status = sanitize_key( (string) ( $item['status'] ?? '' ) );
            $http_code = absint( $item['http_code'] ?? 0 );
            $node_label = sanitize_text_field( (string) ( $item['node_label'] ?? '' ) );
            if ( '' === $node_label ) {
                $node_label = __( 'Webhook action', 'codela-commerce-toolkit' );
            }

            $status_text = 'filtered' === $status
                ? __( 'Skipped by condition', 'codela-commerce-toolkit' )
                : ( $http_code > 0
                    ? sprintf(
                        /* translators: %d: HTTP response code. */
                        __( 'HTTP %d response received', 'codela-commerce-toolkit' ),
                        $http_code
                    )
                    : __( 'No successful response was recorded', 'codela-commerce-toolkit' )
                );

            $task_key = sanitize_key( $parent_key . '_' . (string) ( $item['id'] ?? $index ) );
            $children[] = [
                'id'           => $task_key,
                'module'       => 'webhooks',
                'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
                'title'        => $node_label,
                'desc'         => $status_text,
                'time'         => self::format_log_time( (string) ( $item['sent_at'] ?? '' ) ),
                'last_seen_ts' => self::get_log_timestamp( (string) ( $item['sent_at'] ?? '' ) ),
                'color'        => 'filtered' === $status ? 'var(--cdl-blue)' : 'var(--cdl-red)',
                'icon'         => (string) ( $advice['icon'] ?? 'activity' ),
                'reason'       => (string) ( $advice['reason'] ?? '' ),
                'impact'       => (string) ( $advice['impact'] ?? '' ),
                'suggestion'   => (string) ( $advice['suggestion'] ?? '' ),
                'confidence'   => (float) ( $advice['confidence'] ?? 0.8 ),
                'source'       => 'filtered' === $status ? __( 'Flowboard logs', 'codela-commerce-toolkit' ) : __( 'Webhook logs', 'codela-commerce-toolkit' ),
                'severity'     => 'filtered' === $status ? 'info' : 'critical',
                'category'     => 'filtered' === $status ? 'system' : 'delivery',
                'root_cause'   => sanitize_key( (string) ( $item['root_cause'] ?? 'webhook_delivery_attention' ) ),
                'metrics'      => [
                    'status'       => $status,
                    'http_code'    => $http_code,
                    'last_seen_ts' => self::get_log_timestamp( (string) ( $item['sent_at'] ?? '' ) ),
                ],
                'actions'      => [
                    [
                        'type'    => 'primary',
                        'action'  => 'open_url',
                        'payload' => [ 'url' => esc_url_raw( $canvas_url ) ],
                        'label'   => __( 'Open Canvas', 'codela-commerce-toolkit' ),
                        'icon'    => 'external-link',
                    ],
                    [
                        'type'    => 'secondary',
                        'action'  => 'open_url',
                        'payload' => [ 'url' => esc_url_raw( $logs_url ) ],
                        'label'   => __( 'View Logs', 'codela-commerce-toolkit' ),
                        'icon'    => 'activity',
                    ],
                    [
                        'type'    => 'secondary',
                        'action'  => 'resolve_log_item',
                        'payload' => [
                            'module'    => 'webhooks',
                            'object_id' => 0,
                            'task_key'  => $task_key,
                            'title'     => $node_label,
                            'admin_url' => esc_url_raw( $logs_url ),
                        ],
                        'label'   => __( 'Completed', 'codela-commerce-toolkit' ),
                        'icon'    => 'check',
                    ],
                ],
            ];
        }

        return $children;
    }

    private static function get_advice( string $status, int $http_code, array $types, array $channels ): array {
        if ( 'filtered' === $status ) {
            return [
                'title'      => __( 'Workflow condition skipped', 'codela-commerce-toolkit' ),
                'desc'       => __( 'Flowboard skipped these actions because their filter conditions did not match.', 'codela-commerce-toolkit' ),
                'icon'       => 'filter',
                'reason'     => __( 'This is not a delivery failure. The action was skipped by a condition rule.', 'codela-commerce-toolkit' ),
                'impact'     => __( 'No message or webhook is sent when the condition does not match.', 'codela-commerce-toolkit' ),
                'suggestion' => __( 'Review the filter only if this action was expected to run for the order.', 'codela-commerce-toolkit' ),
                'confidence' => 0.86,
            ];
        }

        if ( 401 === $http_code || 403 === $http_code ) {
            return [
                'title'      => __( 'Webhook authorization failed', 'codela-commerce-toolkit' ),
                'desc'       => __( 'The target service may be rejecting the request because of authentication or headers.', 'codela-commerce-toolkit' ),
                'icon'       => 'shield-alert',
                'reason'     => __( 'Probable cause: API key, bearer token, basic auth, or header values are invalid.', 'codela-commerce-toolkit' ),
                'impact'     => __( 'The webhook may reach the endpoint but the service will still reject the operation.', 'codela-commerce-toolkit' ),
                'suggestion' => __( 'Compare the authentication and header values with the target service documentation.', 'codela-commerce-toolkit' ),
                'confidence' => 0.94,
            ];
        }

        if ( 404 === $http_code ) {
            return [
                'title'      => __( 'Webhook endpoint not found', 'codela-commerce-toolkit' ),
                'desc'       => __( 'The target URL or endpoint path may be invalid.', 'codela-commerce-toolkit' ),
                'icon'       => 'link',
                'reason'     => __( 'Probable cause: the endpoint path changed, was removed, or points to the wrong environment.', 'codela-commerce-toolkit' ),
                'impact'     => __( 'The target service may never receive the webhook delivery.', 'codela-commerce-toolkit' ),
                'suggestion' => __( 'Recheck the webhook URL and endpoint path, and confirm the correct service environment is used.', 'codela-commerce-toolkit' ),
                'confidence' => 0.91,
            ];
        }

        if ( $http_code >= 500 ) {
            return [
                'title'      => __( 'Webhook target service returned an error', 'codela-commerce-toolkit' ),
                'desc'       => __( 'The same webhook action returned a server-side error one or more times.', 'codela-commerce-toolkit' ),
                'icon'       => 'server-crash',
                'reason'     => __( 'Probable cause: the target service is failing temporarily or the payload format is invalid.', 'codela-commerce-toolkit' ),
                'impact'     => __( 'The automation may not have produced the expected outcome.', 'codela-commerce-toolkit' ),
                'suggestion' => __( 'Check the webhook payload structure, target service logs, and whether a retry is needed.', 'codela-commerce-toolkit' ),
                'confidence' => 0.92,
            ];
        }

        if ( in_array( 'email', $channels, true ) ) {
            return [
                'title'      => __( 'Email delivery should be verified', 'codela-commerce-toolkit' ),
                'desc'       => __( 'No successful response was recorded for the notification action.', 'codela-commerce-toolkit' ),
                'icon'       => 'alert-triangle',
                'reason'     => __( 'Probable cause: channel settings, provider credentials, or recipient data are missing or invalid.', 'codela-commerce-toolkit' ),
                'impact'     => __( 'The expected message may not have reached the customer.', 'codela-commerce-toolkit' ),
                'suggestion' => __( 'Review the channel settings, provider credentials, and recipient data.', 'codela-commerce-toolkit' ),
                'confidence' => 0.88,
            ];
        }

        return [
            'title'      => __( 'Webhook action needs review', 'codela-commerce-toolkit' ),
            'desc'       => __( 'No successful response was recorded.', 'codela-commerce-toolkit' ),
            'icon'       => 'activity',
            'reason'     => __( 'Probable cause: the action setup, wait/filter order, or delivery configuration should be checked.', 'codela-commerce-toolkit' ),
            'impact'     => __( 'The automation may not have produced the expected outcome.', 'codela-commerce-toolkit' ),
            'suggestion' => __( 'Review the action settings, wait/filter order, and delivery logs together.', 'codela-commerce-toolkit' ),
            'confidence' => 0.80,
        ];
    }

    private static function get_root_cause_key( string $status, int $http_code, string $node_type, string $channel ): string {
        if ( 'filtered' === $status ) {
            return 'filter_rule';
        }
        if ( in_array( $http_code, [ 401, 403 ], true ) ) {
            return 'auth';
        }
        if ( 404 === $http_code ) {
            return 'endpoint';
        }
        if ( $http_code >= 500 ) {
            return 'target_server';
        }
        if ( $http_code >= 400 ) {
            return 'request_payload';
        }
        if ( in_array( sanitize_key( $channel ), [ 'email', 'sms', 'whatsapp' ], true ) ) {
            return 'notification_delivery';
        }
        if ( 'action_external' === sanitize_key( $node_type ) ) {
            return 'external_no_response';
        }
        return 'no_success_response';
    }

    private static function is_notification_channel_configured( string $channel ): bool {
        $channel = sanitize_key( $channel );
        if ( ! in_array( $channel, [ 'email', 'sms', 'whatsapp' ], true ) ) {
            return true;
        }

        if ( function_exists( 'codela_is_module_active' ) && ! codela_is_module_active( $channel ) ) {
            return false;
        }

        $settings = self::get_module_settings( $channel );
        if ( 'email' === $channel ) {
            return is_email( (string) ( $settings['admin_email'] ?? '' ) );
        }

        if ( 'sms' === $channel ) {
            return self::has_required_settings( $settings, [ 'twilio_sid', 'twilio_token', 'twilio_sender' ] );
        }

        return self::has_required_settings( $settings, [ 'twilio_sid', 'twilio_token', 'twilio_number' ] );
    }

    private static function get_module_settings( string $slug ): array {
        if ( function_exists( 'codela_suite' ) ) {
            $module = codela_suite()->get_module( sanitize_key( $slug ) );
            if ( $module && method_exists( $module, 'get_settings' ) ) {
                $settings = $module->get_settings();
                if ( is_array( $settings ) ) {
                    return function_exists( 'codela_sanitize_settings' ) ? codela_sanitize_settings( $settings ) : $settings;
                }
            }
        }

        $option_key = 'codela_' . str_replace( '-', '_', sanitize_key( $slug ) ) . '_settings';
        $raw        = get_option( $option_key, null );

        if ( function_exists( 'codela_b64_unserialize' ) ) {
            $raw = codela_b64_unserialize( $raw );
        }

        return is_array( $raw ) && function_exists( 'codela_sanitize_settings' ) ? codela_sanitize_settings( $raw ) : ( is_array( $raw ) ? $raw : [] );
    }

    private static function has_required_settings( array $settings, array $keys ): bool {
        foreach ( $keys as $key ) {
            if ( '' === trim( (string) ( $settings[ $key ] ?? '' ) ) ) {
                return false;
            }
        }

        return true;
    }

    private static function format_node_summary( array $nodes ): string {
        $nodes = array_values( array_unique( array_filter( array_map( 'strval', $nodes ) ) ) );

        if ( count( $nodes ) > 2 ) {
            return sprintf(
                /* translators: 1: first node label, 2: second node label, 3: remaining node count. */
                __( '%1$s, %2$s and %3$d more action(s)', 'codela-commerce-toolkit' ),
                $nodes[0],
                $nodes[1],
                count( $nodes ) - 2
            );
        }

        return implode( ', ', $nodes );
    }

    private static function format_time_window( int $first_ts, int $last_ts, int $count ): string {
        if ( $first_ts <= 0 || $last_ts <= 0 || $count <= 1 ) {
            return '';
        }

        $hours = max( 1, (int) ceil( ( $last_ts - $first_ts ) / HOUR_IN_SECONDS ) );

        return sprintf(
            /* translators: 1: count, 2: hour window. */
            __( '%1$d record(s) repeated within an approximately %2$d-hour window.', 'codela-commerce-toolkit' ),
            $count,
            $hours
        );
    }

    private static function format_impact( string $impact, int $affected_nodes, int $count ): string {
        if ( $affected_nodes <= 1 && $count <= 1 ) {
            return $impact;
        }

        return sprintf(
            /* translators: 1: base impact text, 2: affected action count, 3: total log count. */
            __( '%1$s Affected action(s): %2$d. Related record(s): %3$d.', 'codela-commerce-toolkit' ),
            $impact,
            max( 1, $affected_nodes ),
            max( 1, $count )
        );
    }

    private static function adjust_confidence( float $base, int $count, int $last_hour, int $last_day ): float {
        if ( $count >= 3 ) {
            $base += 0.05;
        }
        if ( $last_hour >= 2 ) {
            $base += 0.04;
        }
        if ( $last_day >= 3 ) {
            $base += 0.03;
        }

        return max( 0.1, min( 0.98, $base ) );
    }

    private static function get_dominant_http_code( array $codes ): int {
        $counts = [];
        foreach ( $codes as $code ) {
            $code = absint( $code );
            if ( ! isset( $counts[ $code ] ) ) {
                $counts[ $code ] = 0;
            }
            $counts[ $code ]++;
        }

        arsort( $counts );
        return ! empty( $counts ) ? (int) key( $counts ) : 0;
    }

    private static function get_log_timestamp( string $datetime ): int {
        $timestamp = strtotime( $datetime );
        return $timestamp ? (int) $timestamp : 0;
    }

    private static function get_delivery_channel_label( array $channels ): string {
        foreach ( [ 'email', 'sms', 'whatsapp' ] as $channel ) {
            if ( in_array( $channel, $channels, true ) ) {
                return 'whatsapp' === $channel ? 'WhatsApp' : strtoupper( $channel );
            }
        }

        return '';
    }

    private static function get_node_map(): array {
        $state = get_option( 'codela_canvas_state', [] );

        if ( is_string( $state ) && '' !== $state ) {
            $decoded = json_decode( $state, true );
            $state   = is_array( $decoded ) ? $decoded : [];
        }

        if ( ! is_array( $state ) && function_exists( 'codela_b64_unserialize' ) ) {
            $state = codela_b64_unserialize( $state );
        }

        $nodes = [];
        foreach ( (array) ( $state['nodes'] ?? [] ) as $node ) {
            if ( ! is_array( $node ) ) {
                continue;
            }

            $id = sanitize_text_field( (string) ( $node['id'] ?? '' ) );
            if ( '' !== $id ) {
                $nodes[ $id ] = $node;
            }
        }

        return $nodes;
    }

    private static function describe_node( string $type, string $channel ): string {
        if ( 'filter' === $type ) {
            return __( 'Filter step', 'codela-commerce-toolkit' );
        }

        if ( 'wait' === $channel || 'action_wait' === $type ) {
            return __( 'Wait step', 'codela-commerce-toolkit' );
        }

        if ( in_array( $channel, [ 'email', 'sms', 'whatsapp' ], true ) ) {
            return sprintf(
                /* translators: %s: notification channel. */
                __( '%s notification action', 'codela-commerce-toolkit' ),
                strtoupper( $channel )
            );
        }

        if ( 'action_external' === $type ) {
            return __( 'External webhook action', 'codela-commerce-toolkit' );
        }

        return __( 'Webhook action', 'codela-commerce-toolkit' );
    }

    private static function normalize_node_label( string $label ): string {
        $label = trim( wp_strip_all_tags( $label ) );
        if ( '' === $label ) {
            return '';
        }

        $map = [
            'Destek Yönetici E-postası' => __( 'Support Admin Email', 'codela-commerce-toolkit' ),
            'Destek Yonetici E-postasi' => __( 'Support Admin Email', 'codela-commerce-toolkit' ),
            'Sepet Kurtarma SMS\'i' => __( 'Cart Recovery SMS', 'codela-commerce-toolkit' ),
            'Sepet Kurtarma SMSi' => __( 'Cart Recovery SMS', 'codela-commerce-toolkit' ),
            'Sepet Kurtarma WhatsApp\'ı' => __( 'Cart Recovery WhatsApp', 'codela-commerce-toolkit' ),
            'Sepet Kurtarma WhatsAppi' => __( 'Cart Recovery WhatsApp', 'codela-commerce-toolkit' ),
            'Sepet Kurtarma E-postası' => __( 'Cart Recovery Email', 'codela-commerce-toolkit' ),
            'Sepet Kurtarma E-postasi' => __( 'Cart Recovery Email', 'codela-commerce-toolkit' ),
        ];

        return $map[ $label ] ?? $label;
    }

    private static function normalize_status( string $status ): string {
        $status = sanitize_key( $status );
        return 'error' === $status ? 'failed' : $status;
    }

    private static function format_log_time( string $datetime ): string {
        if ( function_exists( 'codela_get_brain_time_label' ) ) {
            return codela_get_brain_time_label( $datetime );
        }

        $timestamp = strtotime( $datetime );
        return $timestamp ? wp_date( 'd M H:i', $timestamp ) : '';
    }
}
