<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query,WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Brain advisory snapshots intentionally inspect module-owned meta.
namespace Codela\System\CodelaBrain\Providers;

use Codela\System\CodelaBrain\Brain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EftAdvisoryProvider {

    public static function get_tasks( int $limit = 20 ): array {
        if ( ! Brain::can_use_manage_module( 'eft-notify' ) ) {
            return [];
        }

        $items = self::get_open_items();
        if ( empty( $items ) ) {
            return [];
        }

        $groups = [];
        foreach ( $items as $item ) {
            $root_cause = self::get_root_cause( $item );
            if ( ! isset( $groups[ $root_cause ] ) ) {
                $groups[ $root_cause ] = self::empty_group( $root_cause );
            }

            self::add_item_to_group( $groups[ $root_cause ], $item );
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

    private static function get_open_items(): array {
        $query = new \WP_Query(
            [
                'post_type'              => 'codela_eft',
                'post_status'            => 'private',
                'posts_per_page'         => 100,
                'fields'                 => 'ids',
                'no_found_rows'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'orderby'                => 'date',
                'order'                  => 'DESC',
                'meta_query'             => [
                    'relation' => 'OR',
                    [
                        'key'     => '_codela_status',
                        'compare' => 'NOT EXISTS',
                    ],
                    [
                        'key'   => '_codela_status',
                        'value' => 'open',
                    ],
                    [
                        'key'   => '_codela_status',
                        'value' => '',
                    ],
                ],
            ]
        );

        $ids = array_map( 'absint', (array) $query->posts );
        if ( empty( $ids ) ) {
            return [];
        }

        update_postmeta_cache( $ids );

        $items = [];
        foreach ( $ids as $id ) {
            $post = get_post( $id );
            if ( ! $post || 'codela_eft' !== $post->post_type ) {
                continue;
            }

            $created = (int) get_post_time( 'U', true, $id );
            $items[] = [
                'id'          => $id,
                'order_id'    => absint( get_post_meta( $id, '_codela_order_id', true ) ),
                'name'        => sanitize_text_field( (string) get_post_meta( $id, '_codela_name', true ) ),
                'amount'      => sanitize_text_field( (string) get_post_meta( $id, '_codela_amount', true ) ),
                'bank'        => sanitize_text_field( (string) get_post_meta( $id, '_codela_bank', true ) ),
                'receipt_id'  => absint( get_post_meta( $id, '_codela_receipt_id', true ) ),
                'created'     => $created,
                'age_hours'   => self::get_age_hours( $created ),
            ];
        }

        return $items;
    }

    private static function empty_group( string $root_cause ): array {
        $advice = self::get_advice( $root_cause );

        return [
            'root_cause'       => $root_cause,
            'items'            => [],
            'count'            => 0,
            'with_receipt'     => 0,
            'without_receipt'  => 0,
            'oldest_age_hours' => 0,
            'last_ts'          => 0,
            'priority'         => (int) ( $advice['priority'] ?? 60 ),
        ];
    }

    private static function add_item_to_group( array &$group, array $item ): void {
        $age         = (int) ( $item['age_hours'] ?? 0 );
        $has_receipt = ! empty( $item['receipt_id'] );

        $group['items'][] = $item;
        $group['count']++;
        $group['oldest_age_hours'] = max( (int) $group['oldest_age_hours'], $age );
        $group['last_ts']          = max( (int) $group['last_ts'], (int) ( $item['created'] ?? 0 ) );
        $group['priority']        += $age >= 24 ? 12 : 4;

        if ( $has_receipt ) {
            $group['with_receipt']++;
            $group['priority'] += 8;
        } else {
            $group['without_receipt']++;
        }
    }

    private static function build_task( array $group ): array {
        $root_cause = sanitize_key( (string) ( $group['root_cause'] ?? 'payment_match_pending' ) );
        $advice     = self::get_advice( $root_cause );
        $count      = max( 1, (int) ( $group['count'] ?? 0 ) );
        $item       = self::get_representative_item( $group );
        $eft_id     = absint( $item['id'] ?? 0 );
        $order_id   = absint( $item['order_id'] ?? 0 );
        $key        = sanitize_key( 'brain_eft_notify_' . $root_cause );
        $list_url   = self::get_manage_url( 'payment_match_pending' === $root_cause ? 'with_receipt' : 'open' );
        $order_url  = $order_id > 0 ? admin_url( 'post.php?post=' . $order_id . '&action=edit' ) : $list_url;
        $severity   = (int) ( $group['oldest_age_hours'] ?? 0 ) >= 24 ? 'critical' : 'warning';

        return [
            'id'           => $key,
            'module'       => 'eft-notify',
            'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
            'title'        => sprintf( __( '%1$s: %2$d notification(s)', 'codela-commerce-toolkit' ), $advice['title'], $count ),
            'desc'         => self::format_description( $group, $advice ),
            'time'         => self::format_time( absint( $group['last_ts'] ?? 0 ) ),
            'last_seen_ts' => absint( $group['last_ts'] ?? 0 ),
            'color'        => 'critical' === $severity ? 'var(--cdl-red)' : 'var(--cdl-orange)',
            'icon'         => $advice['icon'],
            'reason'       => self::format_reason( $group, $advice ),
            'impact'       => __( 'Until the payment notice is clarified, the order may not progress through payment or shipping steps.', 'codela-commerce-toolkit' ),
            'suggestion'   => $advice['suggestion'],
            'confidence'   => $count >= 3 ? 0.9 : 0.82,
            'source'       => __( 'EFT payment notifications', 'codela-commerce-toolkit' ),
            'severity'     => $severity,
            'category'     => 'finance',
            'root_cause'   => $root_cause,
            'metrics'      => [ 'count' => $count, 'with_receipt' => (int) ( $group['with_receipt'] ?? 0 ), 'without_receipt' => (int) ( $group['without_receipt'] ?? 0 ), 'oldest_age_hours' => (int) ( $group['oldest_age_hours'] ?? 0 ), 'last_seen_ts' => absint( $group['last_ts'] ?? 0 ) ],
            'actions'      => self::build_actions( $key, $eft_id, $order_id, $list_url, $order_url ),
        ];
    }
    private static function build_actions( string $key, int $eft_id, int $order_id, string $list_url, string $order_url ): array {
        $actions = [ [ 'type' => 'primary', 'action' => 'open_url', 'payload' => [ 'url' => esc_url_raw( $list_url ) ], 'label' => __( 'Open Notifications', 'codela-commerce-toolkit' ), 'icon' => 'receipt' ] ];
        if ( $order_id > 0 ) { $actions[] = [ 'type' => 'secondary', 'action' => 'open_url', 'payload' => [ 'url' => esc_url_raw( $order_url ) ], 'label' => __( 'Open Order', 'codela-commerce-toolkit' ), 'icon' => 'external-link' ]; }
        if ( $eft_id > 0 ) { $actions[] = [ 'type' => 'secondary', 'action' => 'eft_process', 'payload' => [ 'eft_id' => $eft_id ], 'label' => __( 'Mark Processed', 'codela-commerce-toolkit' ), 'icon' => 'check' ]; }
        $actions[] = [ 'type' => 'secondary', 'action' => 'resolve_log_item', 'payload' => [ 'module' => 'eft-notify', 'object_id' => $eft_id, 'task_key' => $key, 'title' => __( 'EFT notification', 'codela-commerce-toolkit' ), 'admin_url' => esc_url_raw( $list_url ) ], 'label' => __( 'Completed', 'codela-commerce-toolkit' ), 'icon' => 'check' ];
        return $actions;
    }
    private static function get_root_cause( array $item ): string {
        return ! empty( $item['receipt_id'] ) ? 'payment_match_pending' : 'receipt_missing';
    }

    private static function get_advice( string $root_cause ): array {
        $map = [
            'payment_match_pending' => [ 'title' => __( 'EFT payment matching is pending', 'codela-commerce-toolkit' ), 'desc' => __( 'EFT notifications with receipts are waiting for payment verification.', 'codela-commerce-toolkit' ), 'suggestion' => __( 'Compare the receipt with the order amount and mark the notification as processed if it matches.', 'codela-commerce-toolkit' ), 'icon' => 'receipt', 'priority' => 82 ],
            'receipt_missing' => [ 'title' => __( 'EFT notifications without receipts are open', 'codela-commerce-toolkit' ), 'desc' => __( 'Some EFT notifications do not include a receipt, so payment matching requires manual review.', 'codela-commerce-toolkit' ), 'suggestion' => __( 'Review the order payment activity, request a receipt if needed, or close the record as processed.', 'codela-commerce-toolkit' ), 'icon' => 'clock', 'priority' => 68 ],
        ];
        return $map[ $root_cause ] ?? $map['payment_match_pending'];
    }
    private static function format_description( array $group, array $advice ): string {
        return sprintf( __( '%1$s Total open notifications: %2$d. %3$d with receipts, %4$d without receipts. The oldest record has been waiting about %5$d hour(s).', 'codela-commerce-toolkit' ), (string) $advice['desc'], (int) ( $group['count'] ?? 0 ), (int) ( $group['with_receipt'] ?? 0 ), (int) ( $group['without_receipt'] ?? 0 ), (int) ( $group['oldest_age_hours'] ?? 0 ) );
    }
    private static function format_reason( array $group, array $advice ): string {
        $item = self::get_representative_item( $group ); $hint = [];
        if ( ! empty( $item['amount'] ) ) { $hint[] = sprintf( __( 'amount %s', 'codela-commerce-toolkit' ), (string) $item['amount'] ); }
        if ( ! empty( $item['bank'] ) ) { $hint[] = sprintf( __( 'bank %s', 'codela-commerce-toolkit' ), (string) $item['bank'] ); }
        return empty( $hint ) ? (string) $advice['desc'] : (string) $advice['desc'] . ' ' . sprintf( __( 'Representative record: %s.', 'codela-commerce-toolkit' ), implode( ', ', $hint ) );
    }
    private static function get_representative_item( array $group ): array {
        $items = (array) ( $group['items'] ?? [] );
        usort(
            $items,
            static function ( array $a, array $b ): int {
                $a_score = ( ! empty( $a['receipt_id'] ) ? 1000 : 0 ) + (int) ( $a['age_hours'] ?? 0 );
                $b_score = ( ! empty( $b['receipt_id'] ) ? 1000 : 0 ) + (int) ( $b['age_hours'] ?? 0 );
                return $b_score <=> $a_score;
            }
        );

        return is_array( $items[0] ?? null ) ? $items[0] : [];
    }

    private static function get_age_hours( int $timestamp ): int {
        if ( $timestamp <= 0 ) {
            return 0;
        }

        return max( 0, (int) floor( ( time() - $timestamp ) / HOUR_IN_SECONDS ) );
    }

    private static function format_time( int $timestamp ): string {
        if ( $timestamp <= 0 ) {
            return '';
        }

        return function_exists( 'codela_get_brain_time_label' )
            ? codela_get_brain_time_label( gmdate( 'Y-m-d H:i:s', $timestamp ) )
            : human_time_diff( $timestamp, time() );
    }

    private static function get_manage_url( string $filter = 'open' ): string {
        return \codela_get_brain_tab_url( 'eft-notify', [ 'wpc_filter' => sanitize_key( $filter ) ] );
    }
}
