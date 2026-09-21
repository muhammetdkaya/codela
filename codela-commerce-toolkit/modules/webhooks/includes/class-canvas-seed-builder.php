<?php
namespace Codela\Modules\Webhooks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CanvasSeedBuilder {
    public static function build_initial_canvas_state( array $registered_events, array $event_action_catalog, callable $sanitize ): array {
        $nodes       = [];
        $edges       = [];
        $trigger_map = [];
        $filter_map  = [];
        $x_trigger   = 120;
        $x_filter    = 300;
        $x_action    = 500;
        $y_cursor    = 120;

        $event_group_map = [];
        foreach ( $registered_events as $group ) {
            $gk = (string) ( $group['key'] ?? '' );
            foreach ( (array) ( $group['events'] ?? [] ) as $evt ) {
                $event_group_map[ (string) ( $evt['key'] ?? '' ) ] = $gk;
            }
        }

        $ensure_trigger = static function ( string $event ) use ( &$nodes, &$trigger_map, &$y_cursor, $x_trigger, $event_group_map ): string {
            if ( isset( $trigger_map[ $event ] ) ) {
                return $trigger_map[ $event ];
            }

            $id = 'n_' . sanitize_key( wp_generate_uuid4() );
            $trigger_map[ $event ] = $id;
            $nodes[] = [
                'id'        => $id,
                'type'      => 'trigger',
                'label'     => $event,
                'event'     => $event,
                'enabled'   => 1,
                'source'    => 'seed',
                'x'         => $x_trigger,
                'y'         => $y_cursor,
                'group_key' => $event_group_map[ $event ] ?? 'orders',
            ];
            $y_cursor += 150;

            return $id;
        };

        foreach ( $registered_events as $group ) {
            foreach ( (array) ( $group['events'] ?? [] ) as $evt ) {
                $ensure_trigger( (string) ( $evt['key'] ?? '' ) );
            }
        }

        $ensure_filter = static function ( string $event, string $from_status = '', string $to_status = '' ) use ( &$nodes, &$edges, &$filter_map, $ensure_trigger, $x_filter, $event_group_map ): string {
            $signature = implode( '|', [ $event, sanitize_key( $from_status ), sanitize_key( $to_status ) ] );
            if ( isset( $filter_map[ $signature ] ) ) {
                return $filter_map[ $signature ];
            }

            $trigger = $ensure_trigger( $event );
            $id      = 'n_' . sanitize_key( wp_generate_uuid4() );

            $filter_map[ $signature ] = $id;
            $nodes[] = [
                'id'          => $id,
                'type'        => 'filter',
                'enabled'     => 1,
                'source'      => 'seed',
                'x'           => $x_filter,
                'y'           => 120,
                'kind'        => 'status_transition',
                'from_status' => sanitize_key( $from_status ),
                'to_status'   => sanitize_key( $to_status ),
                'group_key'   => $event_group_map[ $event ] ?? 'orders',
            ];
            $edges[] = [
                'id'   => 'e_' . sanitize_key( wp_generate_uuid4() ),
                'from' => $trigger,
                'to'   => $id,
            ];

            return $id;
        };

        $add_action = static function ( string $event, array $node, string $parent_id = '' ) use ( &$nodes, &$edges, $ensure_trigger, $x_action, $event_group_map ): void {
            $from = $parent_id !== '' ? $parent_id : $ensure_trigger( $event );
            $id   = 'n_' . sanitize_key( wp_generate_uuid4() );
            $nodes[] = array_merge(
                [
                    'id'        => $id,
                    'type'      => 'action_internal',
                    'enabled'   => 1,
                    'x'         => $x_action,
                    'y'         => 120,
                    'group_key' => $event_group_map[ $event ] ?? 'orders',
                ],
                $node,
                [ 'id' => $id, 'locked' => 1, 'source' => 'seed' ]
            );
            $edges[] = [
                'id'   => 'e_' . sanitize_key( wp_generate_uuid4() ),
                'from' => $from,
                'to'   => $id,
            ];
        };

        foreach ( $event_action_catalog as $event_key => $actions ) {
            foreach ( (array) $actions as $action_def ) {
                $parent_id = '';
                if ( ! empty( $action_def['to_status'] ) ) {
                    $parent_id = $ensure_filter(
                        (string) $event_key,
                        (string) ( $action_def['from_status'] ?? '' ),
                        (string) $action_def['to_status']
                    );
                }

                $add_action( (string) $event_key, (array) $action_def, $parent_id );
            }
        }

        return $sanitize( [ 'nodes' => $nodes, 'edges' => $edges ] );
    }

    public static function merge_seed_state( array $state, array $seed, array $registered_events, callable $sanitize, callable $resolve_node_context, callable $build_filter_signature, callable $build_action_signature, array $action_types = [] ): array {
        $state        = $sanitize( $state );
        $seed         = $sanitize( $seed );
        $merged_nodes = is_array( $state['nodes'] ?? null ) ? $state['nodes'] : [];
        $merged_edges = is_array( $state['edges'] ?? null ) ? $state['edges'] : [];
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
        $trigger_map  = [];
        $filter_map   = [];
        $action_map   = [];
        $node_map     = [];
        $incoming     = [];

        foreach ( $merged_nodes as $node ) {
            $node_map[ (string) ( $node['id'] ?? '' ) ] = $node;
        }

        foreach ( $merged_edges as $edge ) {
            $incoming[ (string) ( $edge['to'] ?? '' ) ][] = (string) ( $edge['from'] ?? '' );
        }

        $orphan_ids = [];
        foreach ( $merged_nodes as $node ) {
            $type    = (string) ( $node['type'] ?? '' );
            $node_id = (string) ( $node['id'] ?? '' );
            if ( ! in_array( $type, [ 'filter', 'condition' ], true ) && ! in_array( $type, $action_types, true ) ) {
                continue;
            }
            if ( empty( $incoming[ $node_id ] ) ) {
                $orphan_ids[] = $node_id;
            }
        }

        if ( ! empty( $orphan_ids ) ) {
            // Previously these orphans were deleted wholesale, which silently
            // dropped any custom action payload (template, URL, message) the
            // user had configured. Instead, try to reattach each orphan to a
            // trigger in the same group_key — this preserves user data when
            // edges were lost to a graph-integrity bug. Only nodes we truly
            // cannot place are dropped.
            $triggers_by_group = [];
            foreach ( $merged_nodes as $trigger_node ) {
                if ( ( $trigger_node['type'] ?? '' ) !== 'trigger' ) {
                    continue;
                }
                $gk = (string) ( $trigger_node['group_key'] ?? '' );
                if ( $gk === '' ) {
                    continue;
                }
                $triggers_by_group[ $gk ][] = (string) ( $trigger_node['id'] ?? '' );
            }

            $filters_by_group = [];
            foreach ( $merged_nodes as $filter_node ) {
                if ( ( $filter_node['type'] ?? '' ) !== 'filter' ) {
                    continue;
                }
                if ( in_array( (string) ( $filter_node['id'] ?? '' ), $orphan_ids, true ) ) {
                    // Skip orphan filters — they will be reconnected in the
                    // loop below and can then receive child actions.
                    continue;
                }
                $gk = (string) ( $filter_node['group_key'] ?? '' );
                if ( $gk === '' ) {
                    continue;
                }
                $filters_by_group[ $gk ][] = $filter_node;
            }

            $reconnected     = [];
            $unreconnectable = [];

            // Sort orphans so filters resolve before actions — a filter that
            // reconnects in this pass should be eligible to host actions
            // whose status pair matches, even though it started as an orphan.
            usort(
                $orphan_ids,
                static function ( string $a, string $b ) use ( $node_map ): int {
                    $ta = (string) ( ( $node_map[ $a ] ?? [] )['type'] ?? '' );
                    $tb = (string) ( ( $node_map[ $b ] ?? [] )['type'] ?? '' );
                    $fa = in_array( $ta, [ 'filter', 'condition' ], true ) ? 0 : 1;
                    $fb = in_array( $tb, [ 'filter', 'condition' ], true ) ? 0 : 1;
                    return $fa <=> $fb;
                }
            );

            foreach ( $orphan_ids as $orphan_id ) {
                $orphan = $node_map[ $orphan_id ] ?? null;
                if ( ! is_array( $orphan ) ) {
                    $unreconnectable[] = $orphan_id;
                    continue;
                }

                $orphan_type  = (string) ( $orphan['type'] ?? '' );
                $orphan_group = (string) ( $orphan['group_key'] ?? '' );
                $parent_id    = '';

                // Actions prefer to sit under a status-matched filter in the
                // same group; fall through to a trigger if no filter fits.
                if ( $orphan_group !== '' && in_array( $orphan_type, $action_types, true ) ) {
                    $from_status = (string) ( $orphan['from_status'] ?? '' );
                    $to_status   = (string) ( $orphan['to_status'] ?? '' );
                    foreach ( $filters_by_group[ $orphan_group ] ?? [] as $candidate_filter ) {
                        $cf_from = (string) ( $candidate_filter['from_status'] ?? '' );
                        $cf_to   = (string) ( $candidate_filter['to_status'] ?? '' );
                        if ( $cf_from === $from_status && $cf_to === $to_status ) {
                            $parent_id = (string) ( $candidate_filter['id'] ?? '' );
                            break;
                        }
                    }
                }

                if ( $parent_id === '' && $orphan_group !== '' ) {
                    $group_triggers = $triggers_by_group[ $orphan_group ] ?? [];
                    if ( count( $group_triggers ) === 1 ) {
                        $parent_id = $group_triggers[0];
                    } elseif ( count( $group_triggers ) > 1 ) {
                        // Multiple triggers in the same group — pick the first
                        // deterministically. The user will only need to move
                        // a node if the guess is wrong, which is still far
                        // better than losing the node altogether.
                        $parent_id = $group_triggers[0];
                    }
                }

                if ( $parent_id === '' || $parent_id === $orphan_id ) {
                    $unreconnectable[] = $orphan_id;
                    continue;
                }

                $merged_edges[] = [
                    'id'   => 'e_' . sanitize_key( wp_generate_uuid4() ),
                    'from' => $parent_id,
                    'to'   => $orphan_id,
                ];
                $reconnected[ $orphan_id ] = true;

                // A filter just became reachable — let following action
                // orphans match it when picking a parent.
                if ( $orphan_type === 'filter' && $orphan_group !== '' ) {
                    $filters_by_group[ $orphan_group ][] = $orphan;
                }
            }

            if ( ! empty( $unreconnectable ) ) {
                $orphan_set   = array_flip( $unreconnectable );
                $merged_nodes = array_values(
                    array_filter(
                        $merged_nodes,
                        static fn( array $node ): bool => ! isset( $orphan_set[ (string) ( $node['id'] ?? '' ) ] )
                    )
                );
                $merged_edges = array_values(
                    array_filter(
                        $merged_edges,
                        static fn( array $edge ): bool => ! isset( $orphan_set[ (string) ( $edge['from'] ?? '' ) ] ) && ! isset( $orphan_set[ (string) ( $edge['to'] ?? '' ) ] )
                    )
                );
            }

            $node_map = [];
            $incoming = [];
            foreach ( $merged_nodes as $node ) {
                $node_map[ (string) ( $node['id'] ?? '' ) ] = $node;
            }
            foreach ( $merged_edges as $edge ) {
                $incoming[ (string) ( $edge['to'] ?? '' ) ][] = (string) ( $edge['from'] ?? '' );
            }
        }

        foreach ( $merged_nodes as $node ) {
            if ( ( $node['type'] ?? '' ) === 'trigger' ) {
                $trigger_map[ (string) ( $node['event'] ?? '' ) ] = (string) $node['id'];
            }
        }

        foreach ( $merged_nodes as $node ) {
            $type = (string) ( $node['type'] ?? '' );

            if ( $type === 'filter' ) {
                $context = $resolve_node_context( (string) $node['id'], $node_map, $incoming );
                if ( $context['event'] !== '' ) {
                    $filter_map[ $build_filter_signature( $context['event'], $context['from_status'], $context['to_status'] ) ] = (string) $node['id'];
                }
            } elseif ( $type === 'action_internal' ) {
                $context = $resolve_node_context( (string) $node['id'], $node_map, $incoming );
                if ( $context['event'] !== '' ) {
                    $action_map[ $build_action_signature( $context['event'], $node, $context['from_status'], $context['to_status'] ) ] = true;
                }
            }
        }

        $seed_node_map = [];
        $seed_incoming = [];

        foreach ( $seed['nodes'] as $node ) {
            $seed_node_map[ (string) ( $node['id'] ?? '' ) ] = $node;
        }
        foreach ( $seed['edges'] as $edge ) {
            $seed_incoming[ (string) ( $edge['to'] ?? '' ) ][] = (string) ( $edge['from'] ?? '' );
        }

        $seed_action_signature_map = [];
        $seed_filter_signature_map = [];
        foreach ( $seed['nodes'] as $seed_node ) {
            $seed_type = (string) ( $seed_node['type'] ?? '' );
            if ( $seed_type !== 'filter' && $seed_type !== 'action_internal' ) {
                continue;
            }

            $seed_context = $resolve_node_context( (string) ( $seed_node['id'] ?? '' ), $seed_node_map, $seed_incoming );
            if ( $seed_context['event'] === '' ) {
                continue;
            }

            if ( $seed_type === 'filter' ) {
                $seed_filter_signature_map[ $build_filter_signature( $seed_context['event'], $seed_context['from_status'], $seed_context['to_status'] ) ] = $seed_node;
                continue;
            }

            $seed_action_signature_map[ $build_action_signature( $seed_context['event'], $seed_node, $seed_context['from_status'], $seed_context['to_status'] ) ] = $seed_node;
        }

        foreach ( $merged_nodes as &$existing_node ) {
            $existing_type = (string) ( $existing_node['type'] ?? '' );
            if ( $existing_type !== 'filter' && ! in_array( $existing_type, $action_types, true ) ) {
                continue;
            }

            $existing_context = $resolve_node_context( (string) ( $existing_node['id'] ?? '' ), $node_map, $incoming );
            if ( $existing_context['event'] === '' ) {
                continue;
            }

            if ( $existing_type === 'filter' ) {
                $existing_signature = $build_filter_signature( $existing_context['event'], $existing_context['from_status'], $existing_context['to_status'] );
                if ( isset( $seed_filter_signature_map[ $existing_signature ] ) ) {
                    $seed_match = $seed_filter_signature_map[ $existing_signature ];
                    if ( array_key_exists( 'enabled', $seed_match ) ) {
                        $existing_node['enabled'] = $seed_match['enabled'];
                    }
                    if ( array_key_exists( 'locked', $seed_match ) ) {
                        $existing_node['locked'] = $seed_match['locked'];
                    }
                    if ( array_key_exists( 'source', $seed_match ) ) {
                        $existing_node['source'] = $seed_match['source'];
                    }
                }
                continue;
            }

            $existing_signature = $build_action_signature( $existing_context['event'], $existing_node, $existing_context['from_status'], $existing_context['to_status'] );
            if ( isset( $seed_action_signature_map[ $existing_signature ] ) ) {
                $seed_match = $seed_action_signature_map[ $existing_signature ];
                if ( array_key_exists( 'enabled', $seed_match ) ) {
                    $existing_node['enabled'] = $seed_match['enabled'];
                }
                if ( array_key_exists( 'locked', $seed_match ) ) {
                    $existing_node['locked'] = $seed_match['locked'];
                }
                if ( array_key_exists( 'source', $seed_match ) ) {
                    $existing_node['source'] = $seed_match['source'];
                }
            }
        }
        unset( $existing_node );

        $seed_trigger_source_by_event = [];
        foreach ( $seed['nodes'] as $seed_node ) {
            if ( ( $seed_node['type'] ?? '' ) !== 'trigger' ) {
                continue;
            }
            $seed_event = (string) ( $seed_node['event'] ?? '' );
            if ( $seed_event === '' ) {
                continue;
            }
            $seed_trigger_source_by_event[ $seed_event ] = (string) ( $seed_node['source'] ?? 'seed' );
        }
        foreach ( $merged_nodes as &$existing_node ) {
            if ( ( $existing_node['type'] ?? '' ) !== 'trigger' ) {
                continue;
            }
            $existing_event = (string) ( $existing_node['event'] ?? '' );
            if ( $existing_event === '' || ! isset( $seed_trigger_source_by_event[ $existing_event ] ) ) {
                continue;
            }
            if ( empty( $existing_node['source'] ) ) {
                $existing_node['source'] = $seed_trigger_source_by_event[ $existing_event ];
            }
        }
        unset( $existing_node );

        foreach ( $seed['nodes'] as $node ) {
            if ( ( $node['type'] ?? '' ) !== 'trigger' ) {
                continue;
            }

            $event = (string) ( $node['event'] ?? '' );
            if ( $event !== '' && ! isset( $trigger_map[ $event ] ) ) {
                $trigger_map[ $event ] = (string) $node['id'];
                $merged_nodes[]        = $node;
            }
        }

        foreach ( $seed['nodes'] as $node ) {
            $type = (string) ( $node['type'] ?? '' );
            if ( $type !== 'filter' && $type !== 'action_internal' ) {
                continue;
            }

            $context = $resolve_node_context( (string) $node['id'], $seed_node_map, $seed_incoming );
            if ( $context['event'] === '' ) {
                continue;
            }

            if ( $type === 'filter' ) {
                $signature = $build_filter_signature( $context['event'], $context['from_status'], $context['to_status'] );
                if ( isset( $filter_map[ $signature ] ) ) {
                    continue;
                }

                $new_id = 'n_' . sanitize_key( wp_generate_uuid4() );
                $filter_map[ $signature ] = $new_id;
                $merged_nodes[]           = array_merge( $node, [ 'id' => $new_id ] );
                $merged_edges[] = [
                    'id'   => 'e_' . sanitize_key( wp_generate_uuid4() ),
                    'from' => $trigger_map[ $context['event'] ] ?? '',
                    'to'   => $new_id,
                ];
                continue;
            }

            $signature = $build_action_signature( $context['event'], $node, $context['from_status'], $context['to_status'] );
            if ( isset( $action_map[ $signature ] ) ) {
                continue;
            }

            $parent_id = $trigger_map[ $context['event'] ] ?? '';
            if ( $context['from_status'] !== '' || $context['to_status'] !== '' ) {
                $parent_id = $filter_map[ $build_filter_signature( $context['event'], $context['from_status'], $context['to_status'] ) ] ?? $parent_id;
            }

            if ( $parent_id === '' ) {
                continue;
            }

            $new_id = 'n_' . sanitize_key( wp_generate_uuid4() );
            $action_map[ $signature ] = true;
            $merged_nodes[] = array_merge( $node, [ 'id' => $new_id ] );
            $merged_edges[] = [
                'id'   => 'e_' . sanitize_key( wp_generate_uuid4() ),
                'from' => $parent_id,
                'to'   => $new_id,
            ];
        }

        $final_incoming = [];
        foreach ( $merged_edges as $edge ) {
            $final_incoming[ (string) ( $edge['to'] ?? '' ) ] = true;
        }

        $seed_node_lookup = [];
        foreach ( $seed['nodes'] as $sn ) {
            $seed_node_lookup[ (string) $sn['id'] ] = $sn;
        }
        $seed_parent_event = [];
        foreach ( $seed['edges'] as $se ) {
            $from_node = $seed_node_lookup[ (string) ( $se['from'] ?? '' ) ] ?? null;
            $to_id     = (string) ( $se['to'] ?? '' );
            if ( $from_node && ( $from_node['type'] ?? '' ) === 'trigger' && $to_id !== '' ) {
                $seed_parent_event[ $to_id ] = (string) ( $from_node['event'] ?? '' );
            }
        }

        $seed_sig_event = [];
        foreach ( $seed['nodes'] as $sn ) {
            $st = (string) ( $sn['type'] ?? '' );
            if ( $st !== 'filter' && ! in_array( $st, $action_types, true ) ) {
                continue;
            }
            $sid  = (string) $sn['id'];
            $sevt = $seed_parent_event[ $sid ] ?? '';
            if ( $sevt === '' ) {
                continue;
            }
            $sig = $st . '|' . strtolower( trim( (string) ( $sn['channel'] ?? '' ) ) ) . '|' . strtolower( trim( (string) ( $sn['label'] ?? '' ) ) );
            $seed_sig_event[ $sig ] = $sevt;
        }

        foreach ( $merged_nodes as $node ) {
            $type    = (string) ( $node['type'] ?? '' );
            $node_id = (string) ( $node['id'] ?? '' );

            if ( ! in_array( $type, [ 'filter', 'condition' ], true ) && ! in_array( $type, $action_types, true ) ) {
                continue;
            }

            if ( ! empty( $final_incoming[ $node_id ] ) ) {
                continue;
            }

            $sig       = $type . '|' . strtolower( trim( (string) ( $node['channel'] ?? '' ) ) ) . '|' . strtolower( trim( (string) ( $node['label'] ?? '' ) ) );
            $evt       = $seed_sig_event[ $sig ] ?? '';
            $parent_id = '';

            if ( $evt !== '' && isset( $trigger_map[ $evt ] ) ) {
                $parent_id = $trigger_map[ $evt ];
            }

            if ( $parent_id === '' ) {
                $gk = (string) ( $node['group_key'] ?? '' );
                foreach ( $registered_events as $group ) {
                    if ( (string) ( $group['key'] ?? '' ) !== $gk ) {
                        continue;
                    }
                    foreach ( (array) ( $group['events'] ?? [] ) as $gevt ) {
                        $ek = (string) ( $gevt['key'] ?? '' );
                        if ( isset( $trigger_map[ $ek ] ) ) {
                            $parent_id = $trigger_map[ $ek ];
                            break 2;
                        }
                    }
                }
            }

            if ( $parent_id === '' && ! empty( $trigger_map ) ) {
                $parent_id = reset( $trigger_map );
            }

            if ( $parent_id !== '' ) {
                $merged_edges[] = [
                    'id'   => 'e_' . sanitize_key( wp_generate_uuid4() ),
                    'from' => $parent_id,
                    'to'   => $node_id,
                ];
                $final_incoming[ $node_id ] = true;
            }
        }

        foreach ( $merged_nodes as &$mn ) {
            $mn['manual_position'] = 0;
        }
        unset( $mn );

        return $sanitize(
            [
                'nodes' => $merged_nodes,
                'edges' => $merged_edges,
            ]
        );
    }
}
