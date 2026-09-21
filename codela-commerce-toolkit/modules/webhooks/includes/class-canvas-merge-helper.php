<?php
namespace Codela\Modules\Webhooks;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CanvasMergeHelper {

    public static function resolve_node_context( string $node_id, array $node_map, array $incoming, array $visited = [] ): array {
        if ( $node_id === '' || isset( $visited[ $node_id ] ) ) {
            return [ 'event' => '', 'from_status' => '', 'to_status' => '' ];
        }

        $visited[ $node_id ] = true;

        foreach ( (array) ( $incoming[ $node_id ] ?? [] ) as $source_id ) {
            $source = $node_map[ $source_id ] ?? null;
            if ( ! is_array( $source ) ) {
                continue;
            }

            $type = (string) ( $source['type'] ?? '' );
            if ( $type === 'trigger' ) {
                return [
                    'event'       => (string) ( $source['event'] ?? '' ),
                    'from_status' => '',
                    'to_status'   => '',
                ];
            }

            if ( $type === 'filter' || $type === 'condition' ) {
                $context = self::resolve_node_context( (string) $source['id'], $node_map, $incoming, $visited );
                if ( $context['event'] !== '' ) {
                    if ( $type === 'condition' ) {
                        return $context;
                    }

                    return [
                        'event'       => $context['event'],
                        'from_status' => sanitize_key( (string) ( $source['from_status'] ?? '' ) ),
                        'to_status'   => sanitize_key( (string) ( $source['to_status'] ?? '' ) ),
                    ];
                }
            }
        }

        return [ 'event' => '', 'from_status' => '', 'to_status' => '' ];
    }

    public static function build_filter_signature( string $event, string $from_status = '', string $to_status = '' ): string {
        return implode( '|', [ sanitize_key( $event ), sanitize_key( $from_status ), sanitize_key( $to_status ) ] );
    }

    public static function build_action_signature( string $event, array $node, string $from_status = '', string $to_status = '' ): string {
        $source = sanitize_key( (string) ( $node['source'] ?? '' ) );

        if ( $source === 'canvas' ) {
            $node_id = sanitize_key( (string) ( $node['id'] ?? '' ) );
            if ( $node_id !== '' ) {
                return implode(
                    '|',
                    [
                        sanitize_key( $event ),
                        sanitize_key( $from_status ),
                        sanitize_key( $to_status ),
                        sanitize_key( (string) ( $node['type'] ?? '' ) ),
                        $source,
                        $node_id,
                    ]
                );
            }
        }

        return implode(
            '|',
            [
                sanitize_key( $event ),
                sanitize_key( $from_status ),
                sanitize_key( $to_status ),
                sanitize_key( (string) ( $node['type'] ?? '' ) ),
                sanitize_key( (string) ( $node['channel'] ?? '' ) ),
                sanitize_key( (string) ( $node['template_key'] ?? '' ) ),
                sanitize_key( (string) ( $node['recipient_type'] ?? '' ) ),
                sanitize_title( (string) ( $node['label'] ?? '' ) ),
            ]
        );
    }
}
