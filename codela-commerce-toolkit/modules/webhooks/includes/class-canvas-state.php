<?php
namespace Codela\Modules\Webhooks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CanvasState {
    public static function get_canvas_state( string $option_state, string $option_state_version, int $state_version, callable $sanitize, callable $merge_seed_state, callable $save_state, callable $migrate_legacy_flows, callable $build_initial_canvas_state ): array {
        $raw             = get_option( $option_state, null );
        $needs_seed_sync = (int) get_option( $option_state_version, 0 ) < $state_version;

        if ( is_string( $raw ) && $raw !== '' ) {
            $decoded = json_decode( $raw, true );
            if ( is_array( $decoded ) ) {
                $state = $sanitize( $decoded );
                if ( $needs_seed_sync ) {
                    $state = $merge_seed_state( $state );
                    $save_state( $state );
                }
                if ( ! empty( $state['nodes'] ) ) {
                    return $state;
                }
            }
        }

        if ( is_array( $raw ) ) {
            $state = $sanitize( $raw );
            if ( $needs_seed_sync ) {
                $state = $merge_seed_state( $state );
                $save_state( $state );
            }
            if ( ! empty( $state['nodes'] ) ) {
                return $state;
            }
        }

        $migrated = $migrate_legacy_flows();
        if ( $needs_seed_sync ) {
            $migrated = $merge_seed_state( $migrated );
        }
        if ( ! empty( $migrated['nodes'] ) ) {
            $save_state( $migrated );
            return $migrated;
        }

        $seeded = $build_initial_canvas_state();
        if ( ! empty( $seeded['nodes'] ) ) {
            $save_state( $seeded );
        }

        return $seeded;
    }

    public static function save_canvas_state( array $state, string $option_state, string $option_state_version, int $state_version, callable $sanitize ): array {
        $state = $sanitize( $state );
        update_option( $option_state, wp_json_encode( $state ), false );
        update_option( $option_state_version, $state_version, false );
        return $state;
    }

    public static function sanitize_canvas_state( array $state, array $flat_events, bool $is_pro, int $max_free_external_nodes, array $allowed_action_types = [], array $custom_action_definitions = [] ): array {
        $nodes       = [];
        $edges       = [];
        $used_ids    = [];
        $action_types = array_values(
            array_unique(
                array_filter(
                    array_map(
                        static fn( $type ): string => sanitize_key( (string) $type ),
                        $allowed_action_types
                    )
                )
            )
        );

        if ( empty( $action_types ) ) {
            $action_types = [ 'action_internal', 'action_external' ];
        }

        $custom_definitions_by_type = [];
        foreach ( $custom_action_definitions as $definition ) {
            if ( ! is_array( $definition ) ) {
                continue;
            }

            $definition_type = sanitize_key( (string) ( $definition['type'] ?? '' ) );
            if ( $definition_type !== '' ) {
                $custom_definitions_by_type[ $definition_type ] = $definition;
            }
        }

        $allowed_node_types = array_merge( [ 'trigger', 'filter', 'condition' ], $action_types );

        foreach ( (array) ( $state['nodes'] ?? [] ) as $node ) {
            if ( ! is_array( $node ) ) {
                continue;
            }

            $type = sanitize_key( (string) ( $node['type'] ?? '' ) );
            if ( ! in_array( $type, $allowed_node_types, true ) ) {
                continue;
            }

            $id = sanitize_key( (string) ( $node['id'] ?? '' ) );
            if ( ! $is_pro && ! empty( $custom_definitions_by_type[ $type ]['requires_pro'] ) ) {
                continue;
            }
            if ( $id === '' ) {
                $id = sanitize_key( 'n_' . wp_generate_uuid4() );
            }
            if ( isset( $used_ids[ $id ] ) ) {
                continue;
            }

            $group_key = sanitize_key( (string) ( $node['group_key'] ?? '' ) );
            if ( $group_key === '' ) {
                if ( $type === 'trigger' ) {
                    $event_str = sanitize_text_field( (string) ( $node['event'] ?? '' ) );
                    $group_key = isset( $flat_events[ $event_str ] ) ? (string) ( $flat_events[ $event_str ]['group_key'] ?? 'orders' ) : 'orders';
                } elseif ( in_array( $type, [ 'filter', 'condition' ], true ) || in_array( $type, $action_types, true ) ) {
                    $group_key = 'orders';
                }
            }

            $sanitized = [
                'id'              => $id,
                'type'            => $type,
                'x'               => max( 24, absint( $node['x'] ?? 80 ) ),
                'y'               => max( 24, absint( $node['y'] ?? 120 ) ),
                'enabled'         => array_key_exists( 'enabled', $node ) ? ( ! empty( $node['enabled'] ) ? 1 : 0 ) : 1,
                'label'           => sanitize_text_field( (string) ( $node['label'] ?? '' ) ),
                'manual_position' => ! empty( $node['manual_position'] ) ? 1 : 0,
                'group_key'       => $group_key,
            ];

            $source = sanitize_key( (string) ( $node['source'] ?? '' ) );
            if ( $source !== '' ) {
                $sanitized['source'] = $source;
            }

            if ( $type === 'trigger' ) {
                $event = sanitize_text_field( (string) ( $node['event'] ?? '' ) );
                if ( ! isset( $flat_events[ $event ] ) ) {
                    continue;
                }
                $sanitized['event'] = $event;
            } elseif ( $type === 'filter' ) {
                $sanitized['kind']            = sanitize_key( (string) ( $node['kind'] ?? 'status_transition' ) );
                $sanitized['from_status']     = sanitize_key( (string) ( $node['from_status'] ?? '' ) );
                $sanitized['to_status']       = sanitize_key( (string) ( $node['to_status'] ?? '' ) );
                $sanitized['field_path']      = sanitize_text_field( (string) ( $node['field_path'] ?? '' ) );
                $sanitized['operator']        = sanitize_key( (string) ( $node['operator'] ?? 'eq' ) );
                $sanitized['comparison_value'] = sanitize_text_field( (string) ( $node['comparison_value'] ?? '' ) );
            } elseif ( $type === 'condition' ) {
                $sanitized['field_path']       = sanitize_text_field( (string) ( $node['field_path'] ?? '' ) );
                $sanitized['operator']         = sanitize_key( (string) ( $node['operator'] ?? 'eq' ) );
                $sanitized['comparison_value'] = sanitize_text_field( (string) ( $node['comparison_value'] ?? '' ) );
            } elseif ( $type === 'action_internal' ) {
                $sanitized['channel']      = sanitize_key( (string) ( $node['channel'] ?? 'whatsapp' ) );
                $sanitized['template_key'] = sanitize_key( (string) ( $node['template_key'] ?? '' ) );
                $sanitized['recipient_type'] = sanitize_key( (string) ( $node['recipient_type'] ?? '' ) );
                $sanitized['subject']      = sanitize_text_field( (string) ( $node['subject'] ?? '' ) );
                $sanitized['message']      = sanitize_textarea_field( (string) ( $node['message'] ?? '' ) );
            } elseif ( $type === 'action_external' ) {
                $sanitized['url'] = esc_url_raw( (string) ( $node['url'] ?? '' ) );

                $http_method = strtoupper( sanitize_text_field( (string) ( $node['http_method'] ?? 'POST' ) ) );
                $sanitized['http_method'] = in_array( $http_method, [ 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ], true )
                    ? $http_method
                    : 'POST';

                $body_mode = sanitize_key( (string) ( $node['body_mode'] ?? 'auto' ) );
                $sanitized['body_mode'] = in_array( $body_mode, [ 'auto', 'json_template', 'raw', 'form' ], true )
                    ? $body_mode
                    : 'auto';

                $body_template = wp_check_invalid_utf8( (string) ( $node['body_template'] ?? '' ), true );
                $sanitized['body_template'] = substr( str_replace( "\0", '', $body_template ), 0, 262144 );
                $sanitized['timeout_seconds'] = max( 1, min( 30, (int) ( $node['timeout_seconds'] ?? 8 ) ) );
                $sanitized['retry_max_attempts'] = $is_pro
                    ? max( 0, min( 10, (int) ( $node['retry_max_attempts'] ?? 0 ) ) )
                    : 0;
                $sanitized['retry_backoff_seconds'] = $is_pro
                    ? max( 1, min( 600, (int) ( $node['retry_backoff_seconds'] ?? 30 ) ) )
                    : 30;

                $sanitized['custom_headers'] = [];
                if ( $is_pro && isset( $node['custom_headers'] ) && is_array( $node['custom_headers'] ) ) {
                    foreach ( array_slice( $node['custom_headers'], 0, 20 ) as $header ) {
                        if ( ! is_array( $header ) ) {
                            continue;
                        }

                        $header_key = sanitize_text_field( (string) ( $header['key'] ?? '' ) );
                        if ( '' === $header_key || ! preg_match( '/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+$/', $header_key ) ) {
                            continue;
                        }

                        if ( in_array( strtolower( $header_key ), [ 'x-codela-signature', 'x-codela-event' ], true ) ) {
                            continue;
                        }

                        $sanitized['custom_headers'][] = [
                            'key'   => $header_key,
                            'value' => sanitize_text_field( (string) ( $header['value'] ?? '' ) ),
                        ];
                    }
                }

                $external_secret = sanitize_text_field( (string) ( $node['secret'] ?? '' ) );
                $sanitized['secret'] = '';
                if ( '' !== $external_secret ) {
                    $encrypted_secret = function_exists( 'codela_encrypt_secret' )
                        ? codela_encrypt_secret( $external_secret )
                        : '';
                    if ( ! function_exists( 'codela_secret_is_encrypted' ) || ! codela_secret_is_encrypted( $encrypted_secret ) ) {
                        throw new \RuntimeException( esc_html__( 'Webhook secret was not saved because secure encryption is unavailable.', 'codela-commerce-toolkit' ) );
                    }
                    $sanitized['secret'] = $encrypted_secret;
                }
            } elseif ( $type === 'action_wait' ) {
                // action_wait is a pass-through node: preserve its delay_minutes so the
                // wait handler can schedule the correct pause duration. The node itself
                // is a graph-traversal passthrough — the dispatcher walks through it to
                // reach downstream action nodes rather than executing it as a delivery.
                $sanitized['delay_minutes'] = max( 1, absint( $node['delay_minutes'] ?? 60 ) );
            } elseif ( $type === 'action_state_generic' ) {
                $sanitized['state_variant'] = sanitize_key( (string) ( $node['state_variant'] ?? '' ) );
                $sanitized['target_state']  = sanitize_key( (string) ( $node['target_state'] ?? '' ) );
            } elseif ( $type === 'action_order_cart_status_generic' || $type === 'action_ticket_status_generic' ) {
                $sanitized['status_variant'] = sanitize_key( (string) ( $node['status_variant'] ?? '' ) );
                $sanitized['target_status']  = sanitize_key( (string) ( $node['target_status'] ?? '' ) );
            } elseif ( isset( $custom_definitions_by_type[ $type ] ) ) {
                $sanitized = array_merge(
                    $sanitized,
                    self::sanitize_custom_action_fields( $node, $custom_definitions_by_type[ $type ] )
                );
            }

            $nodes[]         = $sanitized;
            $used_ids[ $id ] = true;
        }

        if ( ! $is_pro ) {
            $external_count = 0;
            foreach ( $nodes as $index => $node ) {
                if ( ( $node['type'] ?? '' ) !== 'action_external' ) {
                    continue;
                }

                $external_count++;
                if ( $external_count > $max_free_external_nodes ) {
                    unset( $nodes[ $index ] );
                    unset( $used_ids[ (string) $node['id'] ] );
                }
            }
            $nodes = array_values( $nodes );
        }

        foreach ( (array) ( $state['edges'] ?? [] ) as $edge ) {
            if ( ! is_array( $edge ) ) {
                continue;
            }

            $id            = sanitize_key( (string) ( $edge['id'] ?? '' ) );
            $from          = sanitize_key( (string) ( $edge['from'] ?? '' ) );
            $to            = sanitize_key( (string) ( $edge['to'] ?? '' ) );
            $source_handle = sanitize_key( (string) ( $edge['source_handle'] ?? ( $edge['sourceHandle'] ?? '' ) ) );
            $target_handle = sanitize_key( (string) ( $edge['target_handle'] ?? ( $edge['targetHandle'] ?? '' ) ) );

            if ( $from === '' || $to === '' || ! isset( $used_ids[ $from ] ) || ! isset( $used_ids[ $to ] ) ) {
                continue;
            }

            if ( $id === '' ) {
                $id = sanitize_key( 'e_' . wp_generate_uuid4() );
            }

            $sanitized_edge = [
                'id'   => $id,
                'from' => $from,
                'to'   => $to,
            ];

            if ( $source_handle !== '' ) {
                $sanitized_edge['source_handle'] = $source_handle;
            }

            if ( $target_handle !== '' ) {
                $sanitized_edge['target_handle'] = $target_handle;
            }

            $edges[] = $sanitized_edge;
        }

        $outgoing = [];
        $incoming = [];
        foreach ( $edges as $edge ) {
            $from = (string) ( $edge['from'] ?? '' );
            $to   = (string) ( $edge['to'] ?? '' );

            if ( $from !== '' ) {
                $outgoing[ $from ][] = $to;
            }
            if ( $to !== '' ) {
                $incoming[ $to ][] = $from;
            }
        }

        $isolated_decision_ids = [];
        foreach ( $nodes as $node ) {
            if ( ! in_array( (string) ( $node['type'] ?? '' ), [ 'filter', 'condition' ], true ) ) {
                continue;
            }

            $node_id = (string) ( $node['id'] ?? '' );
            if ( $node_id === '' ) {
                continue;
            }

            $has_incoming = ! empty( $incoming[ $node_id ] );
            $has_outgoing = ! empty( $outgoing[ $node_id ] );

            // Decision node'ları trigger'dan sonra ara adım olarak tek başına kaydedilebilir olmalı.
            // Sadece tamamen izole kalan (incoming + outgoing olmayan) decision node'larını temizle.
            if ( ! $has_incoming && ! $has_outgoing ) {
                $isolated_decision_ids[ $node_id ] = true;
            }
        }

        if ( ! empty( $isolated_decision_ids ) ) {
            $nodes = array_values(
                array_filter(
                    $nodes,
                    static fn( array $node ): bool => ! isset( $isolated_decision_ids[ (string) ( $node['id'] ?? '' ) ] )
                )
            );

            $edges = array_values(
                array_filter(
                    $edges,
                    static fn( array $edge ): bool => ! isset( $isolated_decision_ids[ (string) ( $edge['from'] ?? '' ) ] ) && ! isset( $isolated_decision_ids[ (string) ( $edge['to'] ?? '' ) ] )
                )
            );
        }

        return [
            'nodes' => array_values( $nodes ),
            'edges' => array_values( $edges ),
        ];
    }

    private static function sanitize_custom_action_fields( array $node, array $definition ): array {
        $sanitized = [];

        foreach ( (array) ( $definition['fields'] ?? [] ) as $field ) {
            if ( ! is_array( $field ) ) {
                continue;
            }

            $key  = sanitize_key( (string) ( $field['key'] ?? '' ) );
            $type = sanitize_key( (string) ( $field['type'] ?? 'text' ) );

            if ( $key === '' ) {
                continue;
            }

            if ( $type === 'checkbox' ) {
                $sanitized[ $key ] = ! empty( $node[ $key ] ) ? 1 : 0;
                continue;
            }

            if ( $type === 'number' ) {
                $sanitized[ $key ] = max( 0, absint( $node[ $key ] ?? 0 ) );
                continue;
            }

            if ( $type === 'order_status' ) {
                $sanitized[ $key ] = sanitize_key( (string) ( $node[ $key ] ?? '' ) );
                continue;
            }

            if ( $type === 'textarea' ) {
                $sanitized[ $key ] = sanitize_textarea_field( (string) ( $node[ $key ] ?? '' ) );
                continue;
            }

            $sanitized[ $key ] = sanitize_text_field( (string) ( $node[ $key ] ?? '' ) );
        }

        return $sanitized;
    }

    public static function maybe_migrate_legacy_flows( array $legacy, callable $sanitize ): array {
        $flows = is_array( $legacy['flows'] ?? null ) ? $legacy['flows'] : [];

        if ( empty( $flows ) ) {
            return [ 'nodes' => [], 'edges' => [] ];
        }

        $nodes       = [];
        $edges       = [];
        $trigger_map = [];
        $x_trigger   = 80;
        $x_action    = 380;
        $y_base      = 120;
        $offset      = 0;

        foreach ( $flows as $flow ) {
            if ( ! is_array( $flow ) ) {
                continue;
            }

            $flow_id   = sanitize_key( (string) ( $flow['id'] ?? '' ) );
            $action_id = $flow_id !== '' ? sanitize_key( 'n_' . $flow_id ) : sanitize_key( 'n_' . wp_generate_uuid4() );

            $nodes[] = [
                'id'      => $action_id,
                'type'    => 'action_external',
                'label'   => sanitize_text_field( (string) ( $flow['name'] ?? __( 'Webhook', 'codela-commerce-toolkit' ) ) ),
                'url'     => esc_url_raw( (string) ( $flow['url'] ?? '' ) ),
                'secret'  => sanitize_text_field( (string) ( $flow['secret'] ?? '' ) ),
                'enabled' => ! empty( $flow['enabled'] ) ? 1 : 0,
                'x'       => max( 24, absint( $flow['position_x'] ?? $x_action ) ),
                'y'       => max( 24, absint( $flow['position_y'] ?? ( $y_base + ( $offset * 120 ) ) ) ),
            ];

            foreach ( (array) ( $flow['events'] ?? [] ) as $event ) {
                $event = sanitize_text_field( (string) $event );
                if ( $event === '' ) {
                    continue;
                }

                if ( ! isset( $trigger_map[ $event ] ) ) {
                    $trigger_map[ $event ] = sanitize_key( 'n_' . wp_generate_uuid4() );
                    $nodes[] = [
                        'id'      => $trigger_map[ $event ],
                        'type'    => 'trigger',
                        'label'   => $event,
                        'event'   => $event,
                        'enabled' => 1,
                        'x'       => $x_trigger,
                        'y'       => $y_base + ( count( $trigger_map ) - 1 ) * 140,
                    ];
                }

                $edges[] = [
                    'id'   => sanitize_key( 'e_' . wp_generate_uuid4() ),
                    'from' => $trigger_map[ $event ],
                    'to'   => $action_id,
                ];
            }

            $offset++;
        }

        return $sanitize( [ 'nodes' => $nodes, 'edges' => $edges ] );
    }
}
