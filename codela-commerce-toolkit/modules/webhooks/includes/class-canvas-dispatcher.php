<?php
namespace Codela\Modules\Webhooks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CanvasDispatcher {
    private static function debug( string $label, array $payload = [] ): void {
        if ( ! defined( 'CODELA_FLOWBOARD_STATE_DEBUG' ) || ! CODELA_FLOWBOARD_STATE_DEBUG ) {
            return;
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log(
                'webhooks',
                'dispatcher_debug',
                null,
                [
                    'title'   => 'Flowboard dispatcher debug: ' . $label,
                    'payload' => $payload,
                ]
            );
        }
    }

    public static function dispatch( array $state, string $event, array $payload, callable $deliver_internal, callable $queue_external, callable $build_envelope, ?callable $dispatch_custom_action = null, array $action_types = [] ): void {
        $action_types = self::normalize_action_types( $action_types );
        $nodes = self::collect_action_targets( $state, $event, $payload, $action_types );
        self::debug(
            'TARGETS_COLLECTED',
            [
                'event'       => $event,
                'order_id'    => (int) ( $payload['order']['id'] ?? 0 ),
                'from'        => (string) ( $payload['order']['status_from'] ?? '' ),
                'to'          => (string) ( $payload['order']['status_to'] ?? '' ),
                'target_count'=> count( $nodes ),
                'targets'     => array_map(
                    static fn( array $node ): array => [
                        'id'           => (string) ( $node['id'] ?? '' ),
                        'type'         => (string) ( $node['type'] ?? '' ),
                        'label'        => (string) ( $node['label'] ?? '' ),
                        'channel'      => (string) ( $node['channel'] ?? '' ),
                        'template_key' => (string) ( $node['template_key'] ?? '' ),
                        'to_status'    => (string) ( $node['to_status'] ?? '' ),
                        'enabled'      => ! empty( $node['enabled'] ) ? 1 : 0,
                    ],
                    $nodes
                ),
            ]
        );
        if ( empty( $nodes ) ) {
            return;
        }

        $envelope = $build_envelope( $event, $payload );

        foreach ( $nodes as $node ) {
            $type = (string) ( $node['type'] ?? '' );

            if ( $type === 'action_internal' ) {
                $deliver_internal( $node, $event, $envelope );
                continue;
            }

            if ( $type === 'action_external' ) {
                $queue_external( (string) ( $node['id'] ?? '' ), $event, $envelope );
                continue;
            }

            if ( is_callable( $dispatch_custom_action ) && in_array( $type, $action_types, true ) ) {
                $dispatch_custom_action( $node, $event, $envelope );
            }
        }
    }

    private static function collect_action_targets( array $state, string $event, array $payload, array $action_types ): array {
        $node_map   = [];
        $outgoing   = [];
        $action_map = [];

        foreach ( $state['nodes'] as $node ) {
            $node_map[ (string) $node['id'] ] = $node;
        }

        foreach ( $state['edges'] as $edge ) {
            $from          = (string) ( $edge['from'] ?? '' );
            $to            = (string) ( $edge['to'] ?? '' );
            $source_handle = sanitize_key( (string) ( $edge['source_handle'] ?? ( $edge['sourceHandle'] ?? '' ) ) );
            if ( $from === '' || $to === '' ) {
                continue;
            }
            $outgoing[ $from ][] = [
                'to'            => $to,
                'source_handle' => $source_handle,
            ];
        }

        foreach ( $state['nodes'] as $node ) {
            if ( ( $node['type'] ?? '' ) !== 'trigger' || empty( $node['enabled'] ) ) {
                continue;
            }
            if ( (string) ( $node['event'] ?? '' ) !== $event ) {
                continue;
            }

            self::debug(
                'TRIGGER_MATCHED',
                [
                    'event'      => $event,
                    'trigger_id' => (string) ( $node['id'] ?? '' ),
                    'outgoing'   => count( (array) ( $outgoing[ (string) ( $node['id'] ?? '' ) ] ?? [] ) ),
                ]
            );
            self::walk_graph_for_actions( (string) $node['id'], $node_map, $outgoing, $payload, $action_map, [], $action_types );
        }

        return array_values( $action_map );
    }

    private static function graph_has_action_targets( string $node_id, array $node_map, array $outgoing, array $visited, array $action_types ): bool {
        if ( isset( $visited[ $node_id ] ) ) {
            return false;
        }

        $visited[ $node_id ] = true;

        foreach ( (array) ( $outgoing[ $node_id ] ?? [] ) as $edge_entry ) {
            $target_id = self::edge_target_id( $edge_entry );
            if ( $target_id === '' ) {
                continue;
            }

            $node = $node_map[ $target_id ] ?? null;
            if ( ! is_array( $node ) || empty( $node['enabled'] ) ) {
                continue;
            }

            $type = (string) ( $node['type'] ?? '' );

            if ( in_array( $type, [ 'filter', 'condition' ], true ) ) {
                if ( self::graph_has_action_targets( (string) $node['id'], $node_map, $outgoing, $visited, $action_types ) ) {
                    return true;
                }
                continue;
            }

            // action_wait IS an action target — it does something (schedules a delay).
            // Returning true here is correct for display/count purposes.
            if ( in_array( $type, $action_types, true ) ) {
                return true;
            }
        }

        return false;
    }

    private static function walk_graph_for_actions( string $node_id, array $node_map, array $outgoing, array $payload, array &$action_map, array $visited, array $action_types ): void {
        if ( isset( $visited[ $node_id ] ) ) {
            return;
        }

        $visited[ $node_id ] = true;

        foreach ( (array) ( $outgoing[ $node_id ] ?? [] ) as $edge_entry ) {
            $target_id = self::edge_target_id( $edge_entry );
            if ( $target_id === '' ) {
                continue;
            }

            $node = $node_map[ $target_id ] ?? null;
            if ( ! is_array( $node ) || empty( $node['enabled'] ) ) {
                continue;
            }

            $type = (string) ( $node['type'] ?? '' );

            if ( $type === 'filter' ) {
                $matches = self::filter_matches( $node, $payload );
                self::debug(
                    'FILTER_EVALUATED',
                    [
                        'id'          => (string) ( $node['id'] ?? '' ),
                        'from_filter' => (string) ( $node['from_status'] ?? '' ),
                        'to_filter'   => (string) ( $node['to_status'] ?? '' ),
                        'from_payload'=> (string) ( $payload['order']['status_from'] ?? '' ),
                        'to_payload'  => (string) ( $payload['order']['status_to'] ?? '' ),
                        'matches'     => $matches ? 1 : 0,
                        'outgoing'    => count( (array) ( $outgoing[ (string) ( $node['id'] ?? '' ) ] ?? [] ) ),
                    ]
                );
                if ( $matches ) {
                    self::walk_graph_for_actions( (string) $node['id'], $node_map, $outgoing, $payload, $action_map, $visited, $action_types );
                }
                continue;
            }

            if ( $type === 'condition' ) {
                $matches = self::condition_matches( $node, $payload );
                $handle  = $matches ? 'output-true' : 'output-false';
                $visited[ (string) ( $node['id'] ?? '' ) ] = true;
                self::debug(
                    'CONDITION_EVALUATED',
                    [
                        'id'       => (string) ( $node['id'] ?? '' ),
                        'field'    => (string) ( $node['field_path'] ?? '' ),
                        'operator' => (string) ( $node['operator'] ?? '' ),
                        'matches'  => $matches ? 1 : 0,
                        'handle'   => $handle,
                        'outgoing' => count( self::outgoing_targets_for_handle( (array) ( $outgoing[ (string) ( $node['id'] ?? '' ) ] ?? [] ), $handle ) ),
                    ]
                );
                foreach ( self::outgoing_targets_for_handle( (array) ( $outgoing[ (string) ( $node['id'] ?? '' ) ] ?? [] ), $handle ) as $next_id ) {
                    self::walk_graph_current_node_for_actions( $next_id, $node_map, $outgoing, $payload, $action_map, $visited, $action_types );
                }
                continue;
            }

            // action_wait is collected as a leaf node here. The dispatcher fires the
            // wait action via dispatch_bridge_action → codela_canvas_action_wait which
            // schedules a cron/Action Scheduler job. When that job fires, resume_canvas_
            // wait_action runs dispatch_descendants_from_node to execute downstream nodes.
            // Do NOT traverse through action_wait here — that would bypass the delay.
            if ( in_array( $type, $action_types, true ) ) {
                $action_matches = self::action_matches_status_transition( $node, $payload );
                self::debug(
                    'ACTION_EVALUATED',
                    [
                        'id'           => (string) ( $node['id'] ?? '' ),
                        'label'        => (string) ( $node['label'] ?? '' ),
                        'channel'      => (string) ( $node['channel'] ?? '' ),
                        'template_key' => (string) ( $node['template_key'] ?? '' ),
                        'to_filter'    => (string) ( $node['to_status'] ?? '' ),
                        'to_payload'   => (string) ( $payload['order']['status_to'] ?? '' ),
                        'matches'      => $action_matches ? 1 : 0,
                        'module_delivers' => ! empty( $node['module_delivers'] ) ? 1 : 0,
                    ]
                );
                if ( ! $action_matches ) {
                    continue;
                }

                // module_delivers nodes are display-only; the owning module handles delivery and writes its own log.
                if ( ! empty( $node['module_delivers'] ) ) {
                    continue;
                }

                $action_map[ (string) $node['id'] ] = $node;
            }
        }
    }

    private static function walk_graph_current_node_for_actions( string $node_id, array $node_map, array $outgoing, array $payload, array &$action_map, array $visited, array $action_types ): void {
        if ( $node_id === '' || isset( $visited[ $node_id ] ) ) {
            return;
        }

        $node = $node_map[ $node_id ] ?? null;
        if ( ! is_array( $node ) || empty( $node['enabled'] ) ) {
            return;
        }

        $type = (string) ( $node['type'] ?? '' );

        if ( $type === 'filter' ) {
            $visited[ $node_id ] = true;
            if ( self::filter_matches( $node, $payload ) ) {
                foreach ( (array) ( $outgoing[ $node_id ] ?? [] ) as $edge_entry ) {
                    self::walk_graph_current_node_for_actions( self::edge_target_id( $edge_entry ), $node_map, $outgoing, $payload, $action_map, $visited, $action_types );
                }
            }
            return;
        }

        if ( $type === 'condition' ) {
            $visited[ $node_id ] = true;
            $handle = self::condition_matches( $node, $payload ) ? 'output-true' : 'output-false';
            foreach ( self::outgoing_targets_for_handle( (array) ( $outgoing[ $node_id ] ?? [] ), $handle ) as $next_id ) {
                self::walk_graph_current_node_for_actions( $next_id, $node_map, $outgoing, $payload, $action_map, $visited, $action_types );
            }
            return;
        }

        if ( ! in_array( $type, $action_types, true ) || ! self::action_matches_status_transition( $node, $payload ) || ! empty( $node['module_delivers'] ) ) {
            return;
        }

        $action_map[ (string) $node['id'] ] = $node;
    }

    private static function edge_target_id( $edge_entry ): string {
        if ( is_array( $edge_entry ) ) {
            return (string) ( $edge_entry['to'] ?? '' );
        }

        return (string) $edge_entry;
    }

    private static function edge_source_handle( $edge_entry ): string {
        if ( is_array( $edge_entry ) ) {
            return sanitize_key( (string) ( $edge_entry['source_handle'] ?? ( $edge_entry['sourceHandle'] ?? '' ) ) );
        }

        return '';
    }

    private static function outgoing_targets_for_handle( array $edge_entries, string $handle ): array {
        $targets = [];

        foreach ( $edge_entries as $edge_entry ) {
            $target_id     = self::edge_target_id( $edge_entry );
            $source_handle = self::edge_source_handle( $edge_entry );

            if ( $target_id === '' ) {
                continue;
            }

            if ( $source_handle === $handle || ( $source_handle === '' && $handle === 'output-true' ) ) {
                $targets[] = $target_id;
            }
        }

        return $targets;
    }

    private static function normalize_action_types( array $action_types ): array {
        if ( empty( $action_types ) ) {
            return [ 'action_internal', 'action_external' ];
        }

        $normalized = [];
        foreach ( $action_types as $type ) {
            $action_type = sanitize_key( (string) $type );
            if ( $action_type !== '' ) {
                $normalized[ $action_type ] = true;
            }
        }

        if ( empty( $normalized ) ) {
            $normalized['action_internal'] = true;
            $normalized['action_external'] = true;
        }

        return array_keys( $normalized );
    }

    private static function filter_matches( array $node, array $payload ): bool {
        $kind = (string) ( $node['kind'] ?? 'status_transition' );
        if ( $kind === 'field_match' ) {
            $field_path        = (string) ( $node['field_path'] ?? '' );
            $operator          = sanitize_key( (string) ( $node['operator'] ?? 'eq' ) );
            $comparison_value  = (string) ( $node['comparison_value'] ?? '' );
            $resolved_value    = self::resolve_payload_value( $payload, $field_path );
            $resolved_string   = is_scalar( $resolved_value ) ? strtolower( trim( (string) $resolved_value ) ) : '';
            $comparison_string = strtolower( trim( $comparison_value ) );

            if ( $operator === 'exists' ) {
                return $resolved_value !== null && $resolved_string !== '';
            }

            if ( $operator === 'not_exists' ) {
                return $resolved_value === null || $resolved_string === '';
            }

            if ( $resolved_value === null ) {
                return false;
            }

            if ( in_array( $operator, [ 'gt', 'gte', 'lt', 'lte' ], true ) ) {
                if ( ! is_numeric( $resolved_string ) || ! is_numeric( $comparison_string ) ) {
                    return false;
                }

                $resolved_number   = (float) $resolved_string;
                $comparison_number = (float) $comparison_string;

                if ( $operator === 'gt' ) {
                    return $resolved_number > $comparison_number;
                }

                if ( $operator === 'gte' ) {
                    return $resolved_number >= $comparison_number;
                }

                if ( $operator === 'lt' ) {
                    return $resolved_number < $comparison_number;
                }

                return $resolved_number <= $comparison_number;
            }

            if ( $operator === 'neq' ) {
                return $resolved_string !== $comparison_string;
            }

            if ( $operator === 'contains' ) {
                return $comparison_string !== '' && strpos( $resolved_string, $comparison_string ) !== false;
            }

            if ( $operator === 'not_contains' ) {
                return $comparison_string === '' || strpos( $resolved_string, $comparison_string ) === false;
            }

            return $resolved_string === $comparison_string;
        }

        if ( $kind !== 'status_transition' ) {
            return true;
        }

        $order       = is_array( $payload['order'] ?? null ) ? $payload['order'] : [];
        $from_status = sanitize_key( (string) ( $order['status_from'] ?? '' ) );
        $to_status   = sanitize_key( (string) ( $order['status_to'] ?? '' ) );
        $filter_from = sanitize_key( (string) ( $node['from_status'] ?? '' ) );
        $filter_to   = sanitize_key( (string) ( $node['to_status'] ?? '' ) );

        if ( $filter_from !== '' && $filter_from !== $from_status ) {
            return false;
        }

        if (
            $filter_to !== '' &&
            $filter_to !== $to_status &&
            ! (
                in_array( $filter_to, [ 'shipped', 'kargoda' ], true ) &&
                in_array( $to_status, [ 'shipped', 'kargoda' ], true )
            )
        ) {
            return false;
        }

        return true;
    }

    private static function condition_matches( array $node, array $payload ): bool {
        $condition = $node;
        $condition['kind'] = 'field_match';

        return self::filter_matches( $condition, $payload );
    }

    private static function action_matches_status_transition( array $node, array $payload ): bool {
        $filter_from = sanitize_key( (string) ( $node['from_status'] ?? '' ) );
        $filter_to   = sanitize_key( (string) ( $node['to_status'] ?? '' ) );
        $template_key = sanitize_key( (string) ( $node['template_key'] ?? '' ) );

        if ( $filter_to === '' ) {
            $template_targets = [
                'status_on-hold'    => 'on-hold',
                'status_processing' => 'processing',
                'status_shipped'    => 'shipped',
                'status_completed'  => 'completed',
                'status_cancelled'  => 'cancelled',
                'status_refunded'   => 'refunded',
            ];
            $filter_to    = (string) ( $template_targets[ $template_key ] ?? '' );
        }

        if ( $filter_from === '' && $filter_to === '' ) {
            return true;
        }

        $order       = is_array( $payload['order'] ?? null ) ? $payload['order'] : [];
        $from_status = sanitize_key( (string) ( $order['status_from'] ?? '' ) );
        $to_status   = sanitize_key( (string) ( $order['status_to'] ?? '' ) );

        if ( $filter_from !== '' && $filter_from !== $from_status ) {
            return false;
        }

        if (
            $filter_to !== '' &&
            $filter_to !== $to_status &&
            ! (
                $template_key === 'status_shipped' &&
                in_array( $filter_to, [ 'shipped', 'kargoda' ], true ) &&
                in_array( $to_status, [ 'shipped', 'kargoda' ], true )
            )
        ) {
            return false;
        }

        return true;
    }

    private static function resolve_payload_value( array $payload, string $field_path ) {
        $segments = array_values( array_filter( array_map( 'trim', explode( '.', $field_path ) ) ) );
        if ( empty( $segments ) ) {
            return null;
        }

        $cursor = $payload;
        foreach ( $segments as $segment ) {
            if ( ! is_array( $cursor ) || ! array_key_exists( $segment, $cursor ) ) {
                return null;
            }

            $cursor = $cursor[ $segment ];
        }

        return $cursor;
    }
}
