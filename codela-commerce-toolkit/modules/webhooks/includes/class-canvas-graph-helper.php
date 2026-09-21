<?php
namespace Codela\Modules\Webhooks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class CanvasGraphHelper {
    public static function get_group_visible_action_counts( array $state, array $events, array $action_types = [] ): array {
        $action_types = array_values(
            array_unique(
                array_filter(
                    array_map(
                        static fn( $type ): string => sanitize_key( (string) $type ),
                        $action_types
                    )
                )
            )
        );

        if ( empty( $action_types ) ) {
            $action_types = [ 'action_internal', 'action_external' ];
        }

        $counts = [];

        foreach ( $events as $group ) {
            $group_key = sanitize_key( (string) ( $group['key'] ?? '' ) );
            if ( $group_key === '' ) {
                continue;
            }

            $group_events = (array) ( $group['events'] ?? [] );
            $event_keys   = array_map(
                static function ( array $event ): string {
                    return (string) ( $event['key'] ?? '' );
                },
                $group_events
            );
            $visible_ids  = self::collect_visible_ids_for_group( $state, $group_key, $event_keys );
            $action_count = 0;

            foreach ( (array) ( $state['nodes'] ?? [] ) as $node ) {
                $node_id = (string) ( $node['id'] ?? '' );
                if ( $node_id === '' || ! isset( $visible_ids[ $node_id ] ) ) {
                    continue;
                }

                if ( in_array( (string) ( $node['type'] ?? '' ), [ 'filter', 'condition' ], true ) || in_array( (string) ( $node['type'] ?? '' ), $action_types, true ) ) {
                    $action_count++;
                }
            }

            $counts[ $group_key ] = [
                'event_count'  => count( $group_events ),
                'action_count' => $action_count,
            ];
        }

        return $counts;
    }

    public static function collect_visible_ids_for_group( array $state, string $group_key, array $event_keys ): array {
        $visible_ids  = [];
        $queued_ids   = [];
        $queue        = [];
        $incoming_map = [];

        foreach ( (array) ( $state['edges'] ?? [] ) as $edge ) {
            $to = (string) ( $edge['to'] ?? '' );
            if ( $to === '' ) {
                continue;
            }

            if ( ! isset( $incoming_map[ $to ] ) ) {
                $incoming_map[ $to ] = [];
            }

            $incoming_map[ $to ][] = (string) ( $edge['from'] ?? '' );
        }

        foreach ( (array) ( $state['nodes'] ?? [] ) as $node ) {
            $node_id = (string) ( $node['id'] ?? '' );
            $type    = (string) ( $node['type'] ?? '' );

            if ( $node_id === '' ) {
                continue;
            }

            $is_trigger = $type === 'trigger' && in_array( (string) ( $node['event'] ?? '' ), $event_keys, true );
            $is_orphan  = $type !== 'trigger'
                && ( (string) ( $node['group_key'] ?? '' ) === $group_key )
                && empty( $incoming_map[ $node_id ] )
                && ( ( (string) ( $node['source'] ?? '' ) === 'canvas' ) || $type === 'action_external' );

            if ( ( $is_trigger || $is_orphan ) && ! isset( $queued_ids[ $node_id ] ) ) {
                $queue[] = $node_id;
                $queued_ids[ $node_id ] = true;
            }
        }

        $index = 0;
        while ( $index < count( $queue ) ) {
            $current_id = $queue[ $index ];
            if ( $current_id === '' || isset( $visible_ids[ $current_id ] ) ) {
                $index++;
                continue;
            }

            $visible_ids[ $current_id ] = true;

            foreach ( (array) ( $state['edges'] ?? [] ) as $edge ) {
                $to = (string) ( $edge['to'] ?? '' );
                if ( ( $edge['from'] ?? '' ) === $current_id && $to !== '' && ! isset( $queued_ids[ $to ] ) ) {
                    $queue[] = $to;
                    $queued_ids[ $to ] = true;
                }
            }

            $index++;
        }

        return $visible_ids;
    }
}
