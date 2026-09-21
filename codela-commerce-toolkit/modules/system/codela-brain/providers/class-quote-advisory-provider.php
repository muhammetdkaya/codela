<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query,WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Brain advisory snapshots intentionally inspect module-owned meta.
namespace Codela\System\CodelaBrain\Providers;

use Codela\System\CodelaBrain\Brain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class QuoteAdvisoryProvider {

    public static function get_tasks(): array {
        if ( ! Brain::can_use_manage_module( 'quote-pdf' ) || ! post_type_exists( 'codela_quote' ) ) {
            return [];
        }

        $items = self::get_pending_quotes();
        if ( empty( $items ) ) {
            return [];
        }

        $task = self::build_task( $items );
        if ( Brain::is_task_resolved( (string) ( $task['id'] ?? '' ), $task ) ) {
            return [];
        }

        return [ $task ];
    }

    private static function get_pending_quotes(): array {
        $query = new \WP_Query(
            [
                'post_type'              => 'codela_quote',
                'post_status'            => 'publish',
                'posts_per_page'         => 100,
                'fields'                 => 'ids',
                'no_found_rows'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'orderby'                => 'date',
                'order'                  => 'DESC',
                'meta_query'             => [
                    [
                        'key'   => '_quote_status',
                        'value' => 'new',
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
            $created = (int) get_post_time( 'U', true, $id );
            $items[] = [
                'id'        => $id,
                'title'     => self::normalize_quote_title( get_the_title( $id ) ),
                'created'   => $created,
                'age_hours' => self::get_age_hours( $created ),
                'total'     => sanitize_text_field( (string) get_post_meta( $id, '_quote_total', true ) ),
            ];
        }

        return $items;
    }

    private static function build_task( array $items ): array {
        $count = count( $items ); $last_ts = 0; $oldest_age = 0;
        foreach ( $items as $item ) { $last_ts = max( $last_ts, absint( $item['created'] ?? 0 ) ); $oldest_age = max( $oldest_age, absint( $item['age_hours'] ?? 0 ) ); }
        $representative = self::get_representative_quote( $items ); $quote_id = absint( $representative['id'] ?? 0 ); $list_url = self::get_manage_url( 'new' ); $severity = $oldest_age >= 48 || $count >= 5 ? 'critical' : 'warning'; $key = sanitize_key( 'brain_quote_pdf_pricing_pending' );
        $children = self::build_child_tasks( $items, $list_url, $key );
        return [
            'id' => $key, 'module' => 'quote-pdf', 'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
            'title' => sprintf( __( 'Quote pricing is pending: %d request(s)', 'codela-commerce-toolkit' ), $count ),
            'desc' => sprintf( __( '%1$d new quote request(s) are waiting for pricing. The oldest request was created about %2$d hour(s) ago.', 'codela-commerce-toolkit' ), $count, $oldest_age ),
            'time' => self::format_time( $last_ts ), 'last_seen_ts' => $last_ts, 'color' => 'critical' === $severity ? 'var(--cdl-red)' : 'var(--cdl-orange)', 'icon' => 'file',
            'reason' => __( 'New quote requests are waiting at the pricing step before the customer can respond.', 'codela-commerce-toolkit' ),
            'impact' => __( 'If pricing is delayed, the sales opportunity slows down and the customer may lose track of the quote process.', 'codela-commerce-toolkit' ),
            'suggestion' => __( 'Open the quote list, enter a price, then send the quote to the customer or reject the request.', 'codela-commerce-toolkit' ),
            'confidence' => $count >= 3 ? 0.9 : 0.82, 'source' => __( 'Quote requests', 'codela-commerce-toolkit' ), 'severity' => $severity, 'category' => 'finance', 'root_cause' => 'pricing_pending',
            'metrics' => [ 'count' => $count, 'oldest_age_hours' => $oldest_age, 'last_seen_ts' => $last_ts ],
            'actions' => [ [ 'type' => 'primary', 'action' => 'open_url', 'payload' => [ 'url' => esc_url_raw( $list_url ) ], 'label' => __( 'Open Quotes', 'codela-commerce-toolkit' ), 'icon' => 'external-link' ], [ 'type' => 'secondary', 'action' => 'resolve_log_item', 'payload' => [ 'module' => 'quote-pdf', 'object_id' => $quote_id, 'task_key' => $key, 'title' => __( 'Quote pricing', 'codela-commerce-toolkit' ), 'admin_url' => esc_url_raw( $list_url ), 'last_seen' => $last_ts ], 'label' => __( 'Completed', 'codela-commerce-toolkit' ), 'icon' => 'check' ] ],
            'children' => $children,
        ];
    }
    private static function build_child_tasks( array $items, string $list_url, string $parent_key ): array {
        $children = [];
        foreach ( array_slice( $items, 0, 20 ) as $item ) {
            if ( ! is_array( $item ) ) { continue; }
            $quote_id = absint( $item['id'] ?? 0 ); if ( $quote_id <= 0 ) { continue; }
            $age = absint( $item['age_hours'] ?? 0 ); $task_key = sanitize_key( $parent_key . '_' . $quote_id ); $title = sprintf( __( '#%d Quote Awaiting Pricing', 'codela-commerce-toolkit' ), $quote_id );
            $desc = sprintf( __( '%1$s. Waiting for pricing for about %2$d hour(s).', 'codela-commerce-toolkit' ), self::normalize_quote_title( sanitize_text_field( (string) ( $item['title'] ?? __( 'Quote request', 'codela-commerce-toolkit' ) ) ) ), $age );
            $children[] = [ 'id' => $task_key, 'module' => 'quote-pdf', 'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ), 'title' => $title, 'desc' => $desc, 'time' => self::format_time( absint( $item['created'] ?? 0 ) ), 'last_seen_ts' => absint( $item['created'] ?? 0 ), 'color' => $age >= 48 ? 'var(--cdl-red)' : 'var(--cdl-orange)', 'icon' => 'file', 'reason' => __( 'This quote request is waiting at the pricing step.', 'codela-commerce-toolkit' ), 'impact' => __( 'If pricing is delayed, the sales opportunity slows down and the customer may lose track of the quote process.', 'codela-commerce-toolkit' ), 'suggestion' => __( 'Open the quote list and enter a price for this request.', 'codela-commerce-toolkit' ), 'confidence' => 0.82, 'source' => __( 'Quote requests', 'codela-commerce-toolkit' ), 'severity' => $age >= 48 ? 'critical' : 'warning', 'category' => 'finance', 'root_cause' => 'pricing_pending', 'metrics' => [ 'quote_id' => $quote_id, 'last_seen_ts' => absint( $item['created'] ?? 0 ) ], 'actions' => [ [ 'type' => 'primary', 'action' => 'open_url', 'payload' => [ 'url' => esc_url_raw( $list_url ) ], 'label' => __( 'Open Quotes', 'codela-commerce-toolkit' ), 'icon' => 'external-link' ], [ 'type' => 'secondary', 'action' => 'resolve_log_item', 'payload' => [ 'module' => 'quote-pdf', 'object_id' => $quote_id, 'task_key' => $task_key, 'title' => $title, 'admin_url' => esc_url_raw( $list_url ) ], 'label' => __( 'Completed', 'codela-commerce-toolkit' ), 'icon' => 'check' ] ] ];
        }
        return $children;
    }
    private static function get_representative_quote( array $items ): array {
        usort(
            $items,
            static function ( array $a, array $b ): int {
                return absint( $b['age_hours'] ?? 0 ) <=> absint( $a['age_hours'] ?? 0 );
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

    private static function get_manage_url( string $filter = 'new' ): string {
        return \codela_get_brain_tab_url( 'quote-pdf', [ 'wpc_filter' => sanitize_key( $filter ) ] );
    }

    private static function normalize_quote_title( string $title ): string {
        $title = trim( wp_strip_all_tags( $title ) );
        if ( '' === $title ) {
            return __( 'Quote request', 'codela-commerce-toolkit' );
        }

        if ( 1 === preg_match( '/^Teklif\s*[–-]\s*(.+)$/u', $title, $matches ) ) {
            return sprintf(
                /* translators: %s: quote label details. */
                __( 'Quote - %s', 'codela-commerce-toolkit' ),
                trim( (string) $matches[1] )
            );
        }

        return $title;
    }
}
