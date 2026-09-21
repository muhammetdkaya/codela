<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
namespace Codela\System\CodelaBrain\Providers;

use Codela\System\CodelaBrain\Brain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CargoWorkflowProvider {

    public static function get_tasks( int $limit = 20 ): array {
        if (
            ! Brain::can_use_manage_module( 'cargo-tracking' )
            || ! function_exists( 'codela_get_cargo_workflow_items' )
        ) {
            return [];
        }

        $children = [];
        $last_seen = 0;
        $status_counts = [];

        foreach ( codela_get_cargo_workflow_items( $limit ) as $item ) {
            if ( ! self::should_include( $item ) ) {
                continue;
            }

            $task = self::build_task( $item );
            $children[] = $task;
            $last_seen = max( $last_seen, absint( $task['last_seen_ts'] ?? 0 ) );
            $status = sanitize_key( (string) ( $task['metrics']['status'] ?? '' ) );
            if ( '' !== $status ) {
                $status_counts[ $status ] = (int) ( $status_counts[ $status ] ?? 0 ) + 1;
            }

            if ( count( $children ) >= $limit ) {
                break;
            }
        }

        if ( empty( $children ) ) {
            return [];
        }

        return [ self::build_parent_task( $children, $status_counts, $last_seen ) ];
    }

    private static function should_include( array $item ): bool {
        $ctx = is_array( $item['context'] ?? null ) ? $item['context'] : [];
        if ( empty( $ctx['needs_action'] ) ) {
            return false;
        }

        $status = sanitize_key( (string) ( $ctx['status'] ?? '' ) );
        return '' === $status || ! in_array( $status, [ 'closed', 'processed', 'approved', 'rejected', 'answered', 'clean', 'done', 'resolved', 'dismissed' ], true );
    }

    private static function build_task( array $item ): array {
        $ctx = is_array( $item['context'] ?? null ) ? $item['context'] : [];
        $row = is_array( $item['row'] ?? null ) ? $item['row'] : [];
        $status = sanitize_key( (string) ( $ctx['status'] ?? '' ) );
        $order_id = absint( $ctx['order_id'] ?? 0 );
        $title = self::format_child_title( $order_id, $status, (string) ( $ctx['title'] ?? __( 'Shipment workflow needs attention', 'codela-commerce-toolkit' ) ) );
        $desc = self::format_child_desc( self::localize_status_text( (string) ( $ctx['message'] ?? '' ) ), $order_id, $status );
        $last_seen = self::parse_time( (string) ( $row['created_at'] ?? '' ) );
        $root_cause = self::get_root_cause( $ctx );
        $severity = self::get_severity( $ctx, $root_cause );

        return [
            'id'           => (string) ( $item['key'] ?? '' ),
            'module'       => sanitize_key( (string) ( $ctx['slug'] ?? 'cargo-tracking' ) ),
            'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
            'title'        => $title,
            'desc'         => self::localize_status_text( $desc ),
            'time'         => function_exists( 'codela_get_brain_time_label' ) ? codela_get_brain_time_label( (string) ( $row['created_at'] ?? '' ) ) : '',
            'last_seen_ts' => $last_seen,
            'color'        => function_exists( 'codela_get_brain_color' ) ? codela_get_brain_color( $ctx ) : 'var(--cdl-blue)',
            'icon'         => (string) ( $ctx['icon'] ?? 'truck' ),
            'reason'       => self::get_reason( $ctx, $root_cause ),
            'impact'       => self::get_impact( $status ),
            'suggestion'   => self::get_suggestion( $ctx, $root_cause ),
            'confidence'   => self::get_confidence( $root_cause ),
            'source'       => __( 'Cargo workflow logs', 'codela-commerce-toolkit' ),
            'severity'     => $severity,
            'category'     => 'fulfillment',
            'root_cause'   => $root_cause,
            'metrics'      => [
                'last_seen_ts' => $last_seen,
                'order_id'     => $order_id,
                'status'       => $status,
            ],
            'actions'      => self::build_actions( $item ),
        ];
    }

    private static function build_parent_task( array $children, array $status_counts, int $last_seen ): array {
        $total = count( $children );
        $preparing_count = self::count_statuses( $status_counts, [ 'processing', 'preparing', 'hazirlaniyor' ] );
        $shipped_count   = self::count_statuses( $status_counts, [ 'shipped', 'kargoda', 'cargo' ] );

        $summary = [];
        if ( $preparing_count > 0 ) {
            $summary[] = sprintf( __( '%d order(s) are waiting to move to shipped.', 'codela-commerce-toolkit' ), $preparing_count );
        }
        if ( $shipped_count > 0 ) {
            $summary[] = sprintf( __( '%d order(s) are waiting to be completed.', 'codela-commerce-toolkit' ), $shipped_count );
        }

        return [
            'id'           => 'cargo_workflow_parent',
            'module'       => 'cargo-tracking',
            'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
            'title'        => sprintf( __( 'Orders waiting in cargo workflow: %d', 'codela-commerce-toolkit' ), $total ),
            'desc'         => ! empty( $summary ) ? implode( '. ', $summary ) . '.' : __( 'Some orders in the cargo workflow still require manual follow-up.', 'codela-commerce-toolkit' ),
            'time'         => $last_seen > 0 && function_exists( 'codela_get_brain_time_label' ) ? codela_get_brain_time_label( gmdate( 'Y-m-d H:i:s', $last_seen ) ) : '',
            'last_seen_ts' => $last_seen,
            'color'        => 'var(--cdl-orange)',
            'icon'         => 'truck',
            'reason'       => __( 'Orders are waiting for an operational action in the preparing, shipped, or delivery stage.', 'codela-commerce-toolkit' ),
            'impact'       => __( 'Customer updates may be delayed while order progress stays behind in the workflow.', 'codela-commerce-toolkit' ),
            'suggestion'   => __( 'Use the quick actions on the order rows below or open the order for review.', 'codela-commerce-toolkit' ),
            'confidence'   => 0.88,
            'source'       => __( 'Cargo workflow logs', 'codela-commerce-toolkit' ),
            'severity'     => 'warning',
            'category'     => 'fulfillment',
            'root_cause'   => 'cargo_workflow_attention',
            'metrics'      => [
                'count'        => $total,
                'status_counts'=> $status_counts,
                'last_seen_ts' => $last_seen,
            ],
            'actions'      => [],
            'children'     => $children,
        ];
    }
    private static function count_statuses( array $status_counts, array $statuses ): int {
        $count = 0;
        foreach ( $statuses as $status ) {
            $count += (int) ( $status_counts[ sanitize_key( $status ) ] ?? 0 );
        }
        return $count;
    }

    private static function format_child_title( int $order_id, string $status, string $fallback ): string {
        $status_label = self::get_status_label( $status );
        if ( $order_id > 0 && '' !== $status_label ) {
            return sprintf( __( '#%1$d Order %2$s', 'codela-commerce-toolkit' ), $order_id, $status_label );
        }

        return self::localize_status_text( $fallback );
    }
    private static function format_child_desc( string $desc, int $order_id, string $status ): string {
        $desc = trim( $desc );

        if ( $order_id > 0 ) {
            $desc = preg_replace( '/^.*?#?' . preg_quote( (string) $order_id, '/' ) . '[^.]*\.\s*/u', '', $desc );
        }

        if ( '' === trim( (string) $desc ) ) {
            if ( 'shipped' === $status || 'kargoda' === $status || 'cargo' === $status ) {
                return __( 'The package is on the way. Complete the order after delivery is confirmed.', 'codela-commerce-toolkit' );
            }

            if ( in_array( $status, [ 'processing', 'preparing', 'hazirlaniyor' ], true ) ) {
                return __( 'The package is being prepared. Move it to shipped after it leaves the warehouse.', 'codela-commerce-toolkit' );
            }
        }

        return $desc;
    }
    private static function get_status_label( string $status ): string {
        $status = sanitize_key( $status );
        if ( in_array( $status, [ 'shipped', 'kargoda', 'cargo' ], true ) ) {
            return __( 'Shipped', 'codela-commerce-toolkit' );
        }

        if ( in_array( $status, [ 'processing', 'preparing', 'hazirlaniyor' ], true ) ) {
            return __( 'Preparing', 'codela-commerce-toolkit' );
        }

        if ( in_array( $status, [ 'pending', 'on-hold' ], true ) ) {
            return __( 'Pending', 'codela-commerce-toolkit' );
        }

        return '';
    }
    private static function build_actions( array $item ): array {
        $ctx             = is_array( $item['context'] ?? null ) ? $item['context'] : [];
        $data            = is_array( $ctx['data'] ?? null ) ? $ctx['data'] : [];
        $order_id        = absint( $ctx['order_id'] ?? 0 );
        $admin_url       = ! empty( $ctx['admin_url'] ) ? (string) $ctx['admin_url'] : '';
        $workflow_action = sanitize_key( (string) ( $data['workflow_action'] ?? '' ) );
        $workflow_label  = (string) ( $data['workflow_label'] ?? '' );
        $actions         = [];

        if ( $order_id > 0 && '' !== $workflow_action ) {
            $actions[] = [
                'type'    => 'primary',
                'action'  => $workflow_action,
                'payload' => [ 'order_id' => $order_id ],
                'label'   => '' !== $workflow_label ? $workflow_label : __( 'Update shipment stage', 'codela-commerce-toolkit' ),
                'icon'    => 'truck',
            ];
        }

        if ( '' !== $admin_url ) {
            $actions[] = [
                'type'    => empty( $actions ) ? 'primary' : 'secondary',
                'action'  => 'open_url',
                'payload' => [ 'url' => esc_url_raw( $admin_url ) ],
                'label'   => __( 'View', 'codela-commerce-toolkit' ),
                'icon'    => 'external-link',
            ];
        }

        return $actions;
    }

    private static function parse_time( string $value ): int {
        $timestamp = '' !== $value ? strtotime( $value ) : 0;
        return $timestamp ? (int) $timestamp : 0;
    }

    private static function get_root_cause( array $ctx ): string {
        $data = is_array( $ctx['data'] ?? null ) ? $ctx['data'] : [];
        $workflow_action = sanitize_key( (string) ( $data['workflow_action'] ?? '' ) );
        $status = sanitize_key( (string) ( $ctx['status'] ?? '' ) );

        if ( '' !== $workflow_action ) {
            return $workflow_action;
        }

        if ( '' !== $status ) {
            return 'status_' . $status;
        }

        return 'shipment_followup';
    }

    private static function get_severity( array $ctx, string $root_cause ): string {
        $severity = sanitize_key( (string) ( $ctx['severity'] ?? '' ) );
        if ( in_array( $severity, [ 'danger', 'critical' ], true ) ) {
            return 'critical';
        }

        if ( false !== strpos( $root_cause, 'complete' ) || false !== strpos( $root_cause, 'shipped' ) ) {
            return 'warning';
        }

        return 'warning';
    }

    private static function get_reason( array $ctx, string $root_cause ): string {
        $order_id = absint( $ctx['order_id'] ?? 0 );
        $status = sanitize_key( (string) ( $ctx['status'] ?? '' ) );

        if ( 'shipped' === $status ) {
            return __( 'The order is marked as shipped and is waiting for completion after delivery.', 'codela-commerce-toolkit' );
        }

        if ( in_array( $status, [ 'processing', 'preparing', 'hazirlaniyor' ], true ) ) {
            return __( 'The order is in preparation and should move to the shipped stage next.', 'codela-commerce-toolkit' );
        }

        if ( $order_id > 0 ) {
            return sprintf( __( 'Order #%1$d requires cargo workflow follow-up. Status: %2$s.', 'codela-commerce-toolkit' ), $order_id, '' !== $status ? $status : __( 'unknown', 'codela-commerce-toolkit' ) );
        }

        return __( 'The cargo workflow requires manual follow-up based on the latest logs.', 'codela-commerce-toolkit' );
    }
    private static function localize_status_text( string $text ): string {
        return str_replace(
            [
                'Shipped',
                'Processing',
            ],
            [
                __( 'Shipped', 'codela-commerce-toolkit' ),
                __( 'Preparing', 'codela-commerce-toolkit' ),
            ],
            $text
        );
    }
    private static function get_impact( string $status ): string {
        if ( in_array( sanitize_key( $status ), [ 'processing', 'shipped', 'cargo' ], true ) ) {
            return __( 'Customer updates may be delayed while the order waits in preparation, shipped, or delivery state.', 'codela-commerce-toolkit' );
        }

        return __( 'If the order workflow does not advance, operational and customer tracking views may become outdated.', 'codela-commerce-toolkit' );
    }
    private static function get_suggestion( array $ctx, string $root_cause ): string {
        $data = is_array( $ctx['data'] ?? null ) ? $ctx['data'] : [];
        $workflow_label = trim( (string) ( $data['workflow_label'] ?? '' ) );

        if ( '' !== $workflow_label ) {
            return sprintf( __( 'If this record is correct, update the order stage with the "%s" action.', 'codela-commerce-toolkit' ), $workflow_label );
        }

        return __( 'Open the order details, confirm the current cargo state, and move it to the correct next stage.', 'codela-commerce-toolkit' );
    }
    private static function get_confidence( string $root_cause ): float {
        return '' !== sanitize_key( $root_cause ) ? 0.84 : 0.72;
    }
}

