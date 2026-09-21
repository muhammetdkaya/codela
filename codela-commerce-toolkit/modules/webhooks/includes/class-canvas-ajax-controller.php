<?php
namespace Codela\Modules\Webhooks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CanvasAjaxController {
    private static function sanitize_external_webhook_node( array $node ): array {
        if ( ( $node['type'] ?? '' ) !== 'action_external' ) {
            return $node;
        }

        if ( isset( $node['http_method'] ) ) {
            $node['http_method'] = strtoupper( sanitize_text_field( (string) $node['http_method'] ) );
            if ( ! in_array( $node['http_method'], [ 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ], true ) ) {
                $node['http_method'] = 'POST';
            }
        }

        if ( isset( $node['body_mode'] ) ) {
            $node['body_mode'] = sanitize_key( (string) $node['body_mode'] );
            if ( ! in_array( $node['body_mode'], [ 'auto', 'json_template', 'raw', 'form' ], true ) ) {
                $node['body_mode'] = 'auto';
            }
        }

        if ( isset( $node['custom_headers'] ) && is_array( $node['custom_headers'] ) ) {
            $node['custom_headers'] = array_slice(
                array_map(
                    static function ( $header ) {
                        if ( ! is_array( $header ) ) {
                            return [ 'key' => '', 'value' => '' ];
                        }

                        return [
                            'key'   => sanitize_text_field( (string) ( $header['key'] ?? '' ) ),
                            'value' => (string) ( $header['value'] ?? '' ),
                        ];
                    },
                    $node['custom_headers']
                ),
                0,
                20
            );
        }
        if ( ! function_exists( 'codela_is_pro' ) || ! codela_is_pro() ) {
            $node['custom_headers']      = [];
            $node['retry_max_attempts']  = 0;
            $node['retry_backoff_seconds'] = 30;
        }

        $node['timeout_seconds']      = max( 1, min( 30, (int) ( $node['timeout_seconds'] ?? 8 ) ) );
        $node['retry_max_attempts']   = max( 0, min( 10, (int) ( $node['retry_max_attempts'] ?? 0 ) ) );
        $node['retry_backoff_seconds'] = max( 1, min( 600, (int) ( $node['retry_backoff_seconds'] ?? 30 ) ) );
        $node['body_template']        = (string) ( $node['body_template'] ?? '' );
        $external_secret = sanitize_text_field( (string) ( $node['secret'] ?? '' ) );
        $node['secret'] = '';
        if ( '' !== $external_secret ) {
            $encrypted_secret = function_exists( 'codela_encrypt_secret' )
                ? codela_encrypt_secret( $external_secret )
                : '';
            if ( ! function_exists( 'codela_secret_is_encrypted' ) || ! codela_secret_is_encrypted( $encrypted_secret ) ) {
                throw new \RuntimeException( esc_html__( 'Webhook secret was not saved because secure encryption is unavailable.', 'codela-commerce-toolkit' ) );
            }
            $node['secret'] = $encrypted_secret;
        }
        $node['url']                  = esc_url_raw( (string) ( $node['url'] ?? '' ) );

        return $node;
    }

    private static function sanitize_state( array $state ): array {
        if ( ! isset( $state['nodes'] ) || ! is_array( $state['nodes'] ) ) {
            return $state;
        }

        foreach ( $state['nodes'] as $index => $node ) {
            if ( ! is_array( $node ) ) {
                continue;
            }

            $state['nodes'][ $index ] = self::sanitize_external_webhook_node( $node );
        }

        return $state;
    }

    private static function resolve_test_event( array $state, string $node_id, callable $find_node_by_id, array $visited = [] ): string {
        if ( $node_id === '' || isset( $visited[ $node_id ] ) ) {
            return '';
        }

        $visited[ $node_id ] = true;

        foreach ( (array) ( $state['edges'] ?? [] ) as $edge ) {
            if ( (string) ( $edge['to'] ?? '' ) !== $node_id ) {
                continue;
            }

            $source_id   = (string) ( $edge['from'] ?? '' );
            $source_node = $find_node_by_id( $state, $source_id );
            if ( ! is_array( $source_node ) ) {
                continue;
            }

            if ( ( $source_node['type'] ?? '' ) === 'trigger' ) {
                return (string) ( $source_node['event'] ?? '' );
            }

            if ( in_array( (string) ( $source_node['type'] ?? '' ), [ 'filter', 'condition' ], true ) ) {
                $event = self::resolve_test_event( $state, $source_id, $find_node_by_id, $visited );
                if ( $event !== '' ) {
                    return $event;
                }
            }
        }

        return '';
    }

    public static function save_state( array $request, callable $verify_nonce, callable $save_state, callable $get_debug_meta, callable $log_debug ): void {
        $verify_nonce();

        $state_json = isset( $request['state'] ) ? wp_unslash( (string) $request['state'] ) : '';
        $state      = json_decode( $state_json, true );
        $debug_meta = $get_debug_meta();

        if ( ! is_array( $state ) ) {
            wp_send_json_error( [ 'message' => __( 'Canvas state is invalid.', 'codela-commerce-toolkit' ) ] );
        }

        try {
            $state       = self::sanitize_state( $state );
            $saved_state = $save_state( $state );
            $log_debug( 'canvas state saved', $saved_state, $debug_meta );

            wp_send_json_success(
                [
                    'state' => $saved_state,
                ]
            );
        } catch ( \Throwable $e ) {
            $log_debug(
                'canvas state save failed',
                is_array( $state ) ? $state : [],
                array_merge(
                    $debug_meta,
                    [
                        'exception' => $e->getMessage(),
                    ]
                )
            );

            wp_send_json_error(
                [
                    'message' => $e->getMessage() !== '' ? $e->getMessage() : __( 'Canvas state could not be saved.', 'codela-commerce-toolkit' ),
                ],
                500
            );
        }
    }

    public static function test_node( array $request, callable $verify_nonce, callable $get_state, callable $find_node_by_id, callable $build_sample_payload, callable $build_envelope, callable $build_test_feedback, callable $deliver_external, callable $dispatch, callable $get_delivery_logs, ?callable $deliver_single_node = null ): void {
        $verify_nonce();

        $node_id = isset( $request['node_id'] ) ? sanitize_text_field( (string) $request['node_id'] ) : '';
        if ( $node_id === '' ) {
            wp_send_json_error( [ 'message' => __( 'Missing node ID.', 'codela-commerce-toolkit' ) ] );
        }

        $state = $get_state();
        $node  = $find_node_by_id( $state, $node_id );
        if ( ! is_array( $node ) ) {
            wp_send_json_error( [ 'message' => __( 'Node not found.', 'codela-commerce-toolkit' ) ] );
        }

        $type  = (string) ( $node['type'] ?? '' );
        $event = 'webhooks.test';

        if ( $type === 'trigger' ) {
            $event = (string) ( $node['event'] ?? $event );
        } else {
            $resolved_event = self::resolve_test_event( $state, $node_id, $find_node_by_id );
            if ( $resolved_event !== '' ) {
                $event = $resolved_event;
            }
        }

        // action_wait cannot be meaningfully tested in isolation: it schedules a cron
        // job with sample data that would resume with a fake payload. Inform the user
        // and exit early without scheduling anything.
        if ( $type === 'action_wait' ) {
            wp_send_json_success(
                [
                    'message' => __( 'Wait nodes cannot be tested in isolation. Test the Trigger node at the start of this flow to run the full sequence including the wait step.', 'codela-commerce-toolkit' ),
                    'event'   => $event,
                    'node'    => [ 'id' => $node_id, 'type' => $type, 'channel' => '' ],
                    'sample'  => [],
                    'summary' => [ 'route' => __( 'Not testable in isolation', 'codela-commerce-toolkit' ), 'warnings' => [], 'recipient_type' => 'none', 'recipient' => '', 'payload_keys' => [] ],
                    'logs'    => $get_delivery_logs(),
                ]
            );
        }

        try {
            $payload  = $build_sample_payload( $event );
            $envelope = $build_envelope( $event, $payload );
            $summary  = $build_test_feedback( $node, $event, $payload, $envelope );

            if ( $type === 'action_external' ) {
                // External webhook: deliver only to this node (already isolated).
                $deliver_external( $node_id, $event, $envelope );
                $test_message = __( 'Webhook request sent. Check the log below for the HTTP response.', 'codela-commerce-toolkit' );
            } elseif ( in_array( $type, [ 'trigger', 'filter', 'condition' ], true ) ) {
                // Trigger / filter: fire the full event so the user sees all downstream
                // actions respond — this is intentional for flow-level testing.
                $dispatch( $event, $payload );
                $test_message = __( 'Flow dispatched with sample data. Check the logs below for each action result.', 'codela-commerce-toolkit' );
            } elseif ( is_callable( $deliver_single_node ) ) {
                // Specific action node (action_internal, bridge actions, etc.):
                // deliver ONLY to this node so other connected nodes are not triggered.
                $deliver_single_node( $node, $event, $envelope );
                $test_message = __( 'Node executed with sample data. Check the log below for the result.', 'codela-commerce-toolkit' );
            } else {
                // Fallback for callers that haven't passed deliver_single_node yet.
                $dispatch( $event, $payload );
                $test_message = __( 'Test dispatched. Check the logs below for results.', 'codela-commerce-toolkit' );
            }

            wp_send_json_success(
                [
                    'message' => $test_message,
                    'event'   => $event,
                    'node'    => [
                        'id'      => $node_id,
                        'type'    => $type,
                        'channel' => (string) ( $node['channel'] ?? '' ),
                    ],
                    'sample'   => $envelope,
                    'summary'  => $summary,
                    'logs'     => $get_delivery_logs(),
                ]
            );
        } catch ( \Throwable $e ) {
            wp_send_json_error(
                [
                    'message' => $e->getMessage() !== '' ? $e->getMessage() : __( 'Test payload could not be sent.', 'codela-commerce-toolkit' ),
                    'event'   => $event,
                    'node_id' => $node_id,
                ],
                500
            );
        }
    }
}
