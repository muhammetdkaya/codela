<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query,WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Brain advisory snapshots intentionally inspect module-owned meta.
namespace Codela\System\CodelaBrain\Providers;

use Codela\System\CodelaBrain\Brain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class FraudAdvisoryProvider {

    public static function get_tasks( int $limit = 20 ): array {
        if ( ! Brain::can_use_manage_module( 'fraud' ) || ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_orders' ) ) {
            return [];
        }

        $orders = self::get_flagged_orders();
        if ( empty( $orders ) ) {
            return [];
        }

        $groups = [];
        foreach ( $orders as $order ) {
            $root_cause = self::get_root_cause( $order );
            if ( ! isset( $groups[ $root_cause ] ) ) {
                $groups[ $root_cause ] = self::empty_group( $root_cause );
            }

            self::add_order_to_group( $groups[ $root_cause ], $order );
        }

        uasort(
            $groups,
            static function ( array $a, array $b ): int {
                return (int) ( $b['priority'] ?? 0 ) <=> (int) ( $a['priority'] ?? 0 );
            }
        );

        $tasks = [];
        foreach ( $groups as $group ) {
            $task = self::build_task( $group );
            if ( Brain::is_task_resolved( (string) ( $task['id'] ?? '' ), $task ) ) {
                continue;
            }

            $tasks[] = $task;
            if ( count( $tasks ) >= $limit ) {
                break;
            }
        }

        return $tasks;
    }

    private static function get_flagged_orders(): array {
        $ids = wc_get_orders(
            [
                'type'       => 'shop_order',
                'status'     => function_exists( 'codela_get_wc_order_status_keys_safe' ) ? codela_get_wc_order_status_keys_safe() : [],
                'limit'      => 100,
                'orderby'    => 'date',
                'order'      => 'DESC',
                'return'     => 'ids',
                'meta_query' => [
                    [
                        'key'     => '_codela_fraud_status',
                        'value'   => [ 'review', 'blocked' ],
                        'compare' => 'IN',
                    ],
                ],
            ]
        );

        $orders = [];
        foreach ( (array) $ids as $order_id ) {
            $order_id = absint( $order_id );
            $order    = $order_id > 0 ? wc_get_order( $order_id ) : false;
            if ( ! $order ) {
                continue;
            }

			$score  = (int) $order->get_meta( '_codela_fraud_score', true );
			$status = sanitize_key( (string) $order->get_meta( '_codela_fraud_status', true ) );
			$flags  = $order->get_meta( '_codela_fraud_flags', true );
            $flags  = is_array( $flags ) ? array_values( array_filter( $flags ) ) : [];
            $date   = $order->get_date_modified() ?: $order->get_date_created();

            $orders[] = [
                'id'       => $order_id,
                'number'   => $order->get_order_number(),
                'status'   => '' !== $status ? $status : 'review',
                'score'    => $score,
                'flags'    => $flags,
                'total'    => (float) $order->get_total(),
                'currency' => $order->get_currency(),
                'created'  => $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0,
                'updated'  => $date ? $date->getTimestamp() : 0,
            ];
        }

        usort(
            $orders,
            static function ( array $a, array $b ): int {
                return (int) ( $b['score'] ?? 0 ) <=> (int) ( $a['score'] ?? 0 );
            }
        );

        return $orders;
    }

    private static function empty_group( string $root_cause ): array {
        $advice = self::get_advice( $root_cause );

        return [
            'root_cause'     => $root_cause,
            'orders'         => [],
            'count'          => 0,
            'max_score'      => 0,
            'review_count'   => 0,
            'blocked_count'  => 0,
            'flag_counts'    => [],
            'last_ts'        => 0,
            'priority'       => (int) ( $advice['priority'] ?? 60 ),
        ];
    }

    private static function add_order_to_group( array &$group, array $order ): void {
        $status = sanitize_key( (string) ( $order['status'] ?? '' ) );
        $score  = (int) ( $order['score'] ?? 0 );

        $group['orders'][] = $order;
        $group['count']++;
        $group['max_score'] = max( (int) $group['max_score'], $score );
        $group['last_ts']   = max( (int) $group['last_ts'], (int) ( $order['updated'] ?? 0 ), (int) ( $order['created'] ?? 0 ) );
        $group['priority'] += (int) floor( $score / 10 );

        if ( 'blocked' === $status ) {
            $group['blocked_count']++;
            $group['priority'] += 12;
        } else {
            $group['review_count']++;
        }

        foreach ( (array) ( $order['flags'] ?? [] ) as $flag ) {
            $label = self::normalize_flag_label( $flag );
            if ( '' === $label ) {
                continue;
            }

            $group['flag_counts'][ $label ] = (int) ( $group['flag_counts'][ $label ] ?? 0 ) + 1;
        }
    }

    private static function build_task( array $group ): array {
        $root_cause = sanitize_key( (string) ( $group['root_cause'] ?? 'manual_review_required' ) );
        $advice     = self::get_advice( $root_cause );
        $count      = max( 1, (int) ( $group['count'] ?? 0 ) );
        $order      = self::get_representative_order( $group );
        $order_id   = absint( $order['id'] ?? 0 );
        $key        = sanitize_key( 'brain_fraud_' . $root_cause );
        $filter     = 'blocked_risk' === $root_cause ? 'block' : 'attention';
        $list_url   = self::get_manage_url( $filter );
        $order_url  = $order_id > 0 ? get_edit_post_link( $order_id, '' ) : '';
        $order_url  = '' !== $order_url ? $order_url : $list_url;
        $severity   = 'blocked_risk' === $root_cause || (int) ( $group['max_score'] ?? 0 ) >= 80 ? 'critical' : 'warning';
        return [ 'id' => $key, 'module' => 'fraud', 'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ), 'title' => sprintf( __( '%1$s: %2$d order(s)', 'codela-commerce-toolkit' ), $advice['title'], $count ), 'desc' => self::format_description( $group, $advice ), 'time' => self::format_time( absint( $group['last_ts'] ?? 0 ) ), 'last_seen_ts' => absint( $group['last_ts'] ?? 0 ), 'color' => 'critical' === $severity ? 'var(--cdl-red)' : 'var(--cdl-orange)', 'icon' => $advice['icon'], 'reason' => self::format_reason( $group, $advice ), 'impact' => self::format_impact( $group ), 'suggestion' => $advice['suggestion'], 'confidence' => self::get_confidence( $group ), 'source' => __( 'Fraud risk scores', 'codela-commerce-toolkit' ), 'severity' => $severity, 'category' => 'risk', 'root_cause' => $root_cause, 'metrics' => [ 'count' => $count, 'max_score' => (int) ( $group['max_score'] ?? 0 ), 'review_count' => (int) ( $group['review_count'] ?? 0 ), 'blocked_count' => (int) ( $group['blocked_count'] ?? 0 ), 'last_seen_ts' => absint( $group['last_ts'] ?? 0 ) ], 'actions' => self::build_actions( $key, $order_id, $list_url, $order_url, $root_cause ) ];
    }
    private static function build_actions( string $key, int $order_id, string $list_url, string $order_url, string $root_cause ): array {
        $actions = [ [ 'type' => 'primary', 'action' => 'open_url', 'payload' => [ 'url' => esc_url_raw( $order_url ) ], 'label' => __( 'Open Order', 'codela-commerce-toolkit' ), 'icon' => 'external-link' ], [ 'type' => 'secondary', 'action' => 'open_url', 'payload' => [ 'url' => esc_url_raw( $list_url ) ], 'label' => __( 'Risk List', 'codela-commerce-toolkit' ), 'icon' => 'list' ] ];
        if ( $order_id > 0 ) { $actions[] = [ 'type' => 'secondary', 'action' => 'fraud_clean', 'payload' => [ 'order_id' => $order_id ], 'label' => __( 'Mark Clean', 'codela-commerce-toolkit' ), 'icon' => 'check' ]; if ( 'blocked_risk' !== $root_cause ) { $actions[] = [ 'type' => 'secondary', 'action' => 'fraud_block', 'payload' => [ 'order_id' => $order_id ], 'label' => __( 'Block', 'codela-commerce-toolkit' ), 'icon' => 'ban' ]; } }
        $actions[] = [ 'type' => 'secondary', 'action' => 'resolve_log_item', 'payload' => [ 'module' => 'fraud', 'object_id' => $order_id, 'task_key' => $key, 'title' => __( 'Fraud review', 'codela-commerce-toolkit' ), 'admin_url' => esc_url_raw( $list_url ) ], 'label' => __( 'Completed', 'codela-commerce-toolkit' ), 'icon' => 'check' ];
        return $actions;
    }
    private static function get_root_cause( array $order ): string {
        if ( 'blocked' === sanitize_key( (string) ( $order['status'] ?? '' ) ) || (int) ( $order['score'] ?? 0 ) >= 80 ) {
            return 'blocked_risk';
        }

        return 'manual_review_required';
    }

    private static function get_advice( string $root_cause ): array {
        $map = [
            'blocked_risk' => [ 'title' => __( 'Blocked-risk orders are waiting', 'codela-commerce-toolkit' ), 'desc' => __( 'Some orders have reached the fraud block threshold or were marked as blocked.', 'codela-commerce-toolkit' ), 'suggestion' => __( 'Open the highest-scoring order, review the risk factors, and confirm whether it should be cleaned or blocked.', 'codela-commerce-toolkit' ), 'icon' => 'shield-alert', 'priority' => 92 ],
            'manual_review_required' => [ 'title' => __( 'Orders are waiting for manual fraud review', 'codela-commerce-toolkit' ), 'desc' => __( 'Orders that passed the review threshold are still waiting for a manual decision.', 'codela-commerce-toolkit' ), 'suggestion' => __( 'Review risky orders by score; mark safe ones as clean and block suspicious ones.', 'codela-commerce-toolkit' ), 'icon' => 'alert-triangle', 'priority' => 78 ],
        ];
        return $map[ $root_cause ] ?? $map['manual_review_required'];
    }
    private static function format_description( array $group, array $advice ): string {
        $count = (int) ( $group['count'] ?? 0 ); $blocked = (int) ( $group['blocked_count'] ?? 0 ); $review = (int) ( $group['review_count'] ?? 0 ); $score = (int) ( $group['max_score'] ?? 0 );
        return sprintf( __( '%1$s Total orders: %2$d. %3$d blocked, %4$d in review. Highest score: %5$d.', 'codela-commerce-toolkit' ), (string) $advice['desc'], $count, $blocked, $review, $score );
    }
    private static function format_reason( array $group, array $advice ): string {
        $top_flags = self::get_top_flags( $group );
        if ( empty( $top_flags ) ) { return (string) $advice['desc']; }
        return sprintf( __( '%1$s Top risk factors: %2$s.', 'codela-commerce-toolkit' ), (string) $advice['desc'], implode( ', ', $top_flags ) );
    }
    private static function format_impact( array $group ): string {
        if ( (int) ( $group['blocked_count'] ?? 0 ) > 0 ) {
            return __( 'Blocked-risk orders may cause payment, shipping, and customer communication to proceed incorrectly until the risk decision is clarified.', 'codela-commerce-toolkit' );
        }
        return __( 'Orders waiting for manual review may slow operations and keep the risk decision unclear.', 'codela-commerce-toolkit' );
    }
    private static function get_representative_order( array $group ): array {
        $orders = (array) ( $group['orders'] ?? [] );
        usort(
            $orders,
            static function ( array $a, array $b ): int {
                return (int) ( $b['score'] ?? 0 ) <=> (int) ( $a['score'] ?? 0 );
            }
        );

        return is_array( $orders[0] ?? null ) ? $orders[0] : [];
    }

    private static function normalize_flag_label( $flag ): string {
        if ( is_array( $flag ) ) {
            $flag = $flag['label'] ?? wp_json_encode( $flag );
        }

        return trim( wp_strip_all_tags( (string) $flag ) );
    }

    private static function get_top_flags( array $group ): array {
        $flags = (array) ( $group['flag_counts'] ?? [] );
        if ( empty( $flags ) ) {
            return [];
        }

        arsort( $flags );
        return array_slice( array_keys( $flags ), 0, 3 );
    }

    private static function get_confidence( array $group ): float {
        if ( (int) ( $group['count'] ?? 0 ) >= 5 || (int) ( $group['max_score'] ?? 0 ) >= 80 ) {
            return 0.94;
        }

        return 0.86;
    }

    private static function format_time( int $timestamp ): string {
        if ( $timestamp <= 0 ) {
            return '';
        }

        return function_exists( 'codela_get_brain_time_label' )
            ? codela_get_brain_time_label( gmdate( 'Y-m-d H:i:s', $timestamp ) )
            : human_time_diff( $timestamp, time() );
    }

    private static function get_manage_url( string $filter = 'attention' ): string {
        return \codela_get_brain_tab_url( 'fraud', [ 'wpc_filter' => sanitize_key( $filter ) ] );
    }
}
