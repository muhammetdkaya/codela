<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query,WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Brain advisory snapshots intentionally inspect module-owned meta.
namespace Codela\System\CodelaBrain\Providers;

use Codela\System\CodelaBrain\Brain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class OperationalSignalsProvider {
    public static function get_tasks(): array { return []; }
    public static function get_signals(): array {
        $signals = [ 'failed' => 0, 'module_counts' => [], 'findings' => [], 'actions' => [] ];
        self::collect_notifications( $signals ); self::collect_helpdesk( $signals ); self::collect_quotes( $signals ); self::collect_eft( $signals ); self::collect_fraud( $signals );
        return $signals;
    }
    private static function collect_notifications( array &$signals ): void {
        if ( ! Brain::can_use_manage_module( 'notifications' ) ) { return; }
        $failed = class_exists( '\Codela\Modules\Notifications\Module' )
            ? \Codela\Modules\Notifications\Module::count_failed_logs_since()
            : 0;
        if ( $failed <= 0 ) { return; }
        $signals['failed'] += $failed; $signals['module_counts']['notifications'] = $failed;
        $signals['findings'][] = [ 'module' => 'notifications', 'text' => sprintf( _n( '%d notification failed.', '%d notifications failed.', $failed, 'codela-commerce-toolkit' ), $failed ) ];
        $signals['actions'][] = self::build_open_url_action( __( 'Open Failed Notifications', 'codela-commerce-toolkit' ), \codela_get_brain_tab_url( 'notifications', [ 'status_filter' => 'failed' ] ), 'alert-triangle' );
    }
    private static function collect_helpdesk( array &$signals ): void {
        if ( ! Brain::can_use_manage_module( 'helpdesk' ) ) { return; }
        $open = self::count_posts( 'codela_ticket', 'publish', '_ticket_status', [ 'open' ] ); if ( $open <= 0 ) { return; }
        $signals['module_counts']['helpdesk'] = $open;
        $signals['findings'][] = [ 'module' => 'helpdesk', 'text' => sprintf( _n( '%d support request is open.', '%d support requests are open.', $open, 'codela-commerce-toolkit' ), $open ) ];
        $signals['actions'][] = self::build_open_url_action( __( 'Open Support Requests', 'codela-commerce-toolkit' ), \codela_get_brain_tab_url( 'helpdesk', [ 'status' => 'open' ] ), 'life-buoy' );
    }
    private static function collect_quotes( array &$signals ): void {
        if ( ! Brain::can_use_manage_module( 'quote-pdf' ) ) { return; }
        $new = self::count_posts( 'codela_quote', 'publish', '_quote_status', [ 'new' ] ); if ( $new <= 0 ) { return; }
        $signals['module_counts']['quote-pdf'] = $new;
        $signals['findings'][] = [ 'module' => 'quote-pdf', 'text' => sprintf( _n( '%d quote request is waiting for pricing.', '%d quote requests are waiting for pricing.', $new, 'codela-commerce-toolkit' ), $new ) ];
        $signals['actions'][] = self::build_open_url_action( __( 'Open New Quotes', 'codela-commerce-toolkit' ), \codela_get_brain_tab_url( 'quote-pdf', [ 'wpc_filter' => 'new' ] ), 'activity' );
    }
    private static function collect_eft( array &$signals ): void {
        if ( ! Brain::can_use_manage_module( 'eft-notify' ) ) { return; }
        $open = self::count_open_eft_notifications(); if ( $open <= 0 ) { return; }
        $signals['module_counts']['eft-notify'] = $open;
        $signals['findings'][] = [ 'module' => 'eft-notify', 'text' => sprintf( _n( '%d EFT notification waits for review.', '%d EFT notifications wait for review.', $open, 'codela-commerce-toolkit' ), $open ) ];
        $signals['actions'][] = self::build_open_url_action( __( 'Open EFT Notifications', 'codela-commerce-toolkit' ), \codela_get_brain_tab_url( 'eft-notify', [ 'wpc_filter' => 'open' ] ), 'receipt' );
    }
    private static function collect_fraud( array &$signals ): void {
        if ( ! Brain::can_use_manage_module( 'fraud' ) || ! function_exists( 'codela_count_fraud_review_orders' ) ) { return; }
        $count = codela_count_fraud_review_orders( true ); if ( $count <= 0 ) { return; }
        $signals['module_counts']['fraud'] = $count;
        $signals['findings'][] = [ 'module' => 'fraud', 'text' => sprintf( _n( '%d order is waiting for fraud review.', '%d orders are waiting for fraud review.', $count, 'codela-commerce-toolkit' ), $count ) ];
        $signals['actions'][] = self::build_open_url_action( __( 'Open Risky Orders', 'codela-commerce-toolkit' ), \codela_get_brain_tab_url( 'fraud', [ 'wpc_filter' => 'attention' ] ), 'alert-triangle' );
    }
    private static function build_open_url_action( string $label, string $url, string $icon = 'external-link' ): array { return [ 'type' => 'secondary', 'action' => 'open_url', 'payload' => [ 'url' => esc_url_raw( $url ) ], 'label' => $label, 'icon' => $icon ]; }
    private static function count_posts( string $post_type, string $post_status, string $meta_key = '', array $meta_values = [] ): int {
        if ( ! post_type_exists( $post_type ) ) { return 0; }
        $args = [ 'post_type' => $post_type, 'post_status' => $post_status, 'posts_per_page' => 1, 'fields' => 'ids' ];
        if ( '' !== $meta_key && ! empty( $meta_values ) ) { $args['meta_query'] = [ [ 'key' => $meta_key, 'value' => array_values( array_map( 'sanitize_key', $meta_values ) ), 'compare' => 'IN' ] ]; }
        $query = new \WP_Query( $args ); return (int) $query->found_posts;
    }
    private static function count_open_eft_notifications(): int {
        if ( ! post_type_exists( 'codela_eft' ) ) { return 0; }
        $total = self::count_posts( 'codela_eft', 'private' ); $processed = self::count_posts( 'codela_eft', 'private', '_codela_status', [ 'processed' ] );
        return max( 0, $total - $processed );
    }
}
