<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$is_page_mode = isset( $wpc_live_panel_class ) && str_contains( $wpc_live_panel_class, 'cdl-live-panel--page' );

if ( $is_page_mode ) {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
    }
    check_admin_referer( 'codela_live_activity_view' );
}

$per_page = $is_page_mode ? 10 : 40;
$paged    = $is_page_mode ? max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ) : 1;
$offset    = ( $paged - 1 ) * $per_page;

// Total count for pagination
$total_logs = 0;
if ( $is_page_mode && function_exists( 'codela_get_recent_system_logs' ) ) {
    global $wpdb;
    $log_table  = esc_sql( $wpdb->prefix . 'codela_logs' );
    $total_logs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$log_table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Aggregate count for plugin-owned live activity pagination.
}
$total_pages = $total_logs > 0 ? max( 1, (int) ceil( $total_logs / $per_page ) ) : 1;

$logs = function_exists( 'codela_get_recent_system_logs' )
    ? codela_get_recent_system_logs( $per_page, [], $offset )
    : [];
$last_log_id = ! empty( $logs ) && isset( $logs[0]->id ) ? (int) $logs[0]->id : 0;

$base_url = add_query_arg( [
    'page'     => 'codela-commerce-toolkit',
    'view'     => 'brain',
    'tab'      => 'live-activity',
    '_wpnonce' => wp_create_nonce( 'codela_live_activity_view' ),
], admin_url( 'admin.php' ) );

$color_map = [
    'info'    => '--cdl-blue',
    'success' => '--cdl-green',
    'warning' => '--cdl-orange',
    'danger'  => '--cdl-red',
];
$wpc_live_panel_class = isset( $wpc_live_panel_class ) ? trim( (string) $wpc_live_panel_class ) : '';
?>
<aside class="cdl-live-panel <?php echo esc_attr( $wpc_live_panel_class ); ?>" data-last-id="<?php echo esc_attr( $last_log_id ); ?>">
    <div class="cdl-live-panel__head">
        <div class="cdl-live-panel__title">
            <span class="cdl-live-dot"></span>
            <?php esc_html_e( 'Live Activity', 'codela-commerce-toolkit' ); ?>
        </div>
        <?php if ( $is_page_mode && $total_logs > 0 ) : ?>
        <span style="font-size:11px; color:var(--cdl-color-mid); font-weight:500;">
            <?php
            /* translators: %d: total live activity record count. */
            printf( esc_html__( 'Total %d records', 'codela-commerce-toolkit' ), (int) $total_logs );
            ?>
        </span>
        <?php endif; ?>
    </div>
    <div class="cdl-live-panel__body">
        <?php if ( empty( $logs ) ) : ?>
            <div class="cdl-live-panel__empty">
                <?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'activity' ) : '' ); ?>
                <span><?php esc_html_e( 'Waiting for activity...', 'codela-commerce-toolkit' ); ?></span>
            </div>
        <?php else : ?>
            <?php foreach ( $logs as $log ) :
                $ctx      = function_exists( 'codela_get_log_entry_context' ) ? codela_get_log_entry_context( $log ) : [];
                $severity = $ctx['severity'] ?? 'info';
                $cvar     = $color_map[ $severity ] ?? '--cdl-blue';
                $diff     = ! empty( $log->created_at ) ? current_time( 'timestamp' ) - strtotime( $log->created_at ) : 0;
                if ( $diff < 60 )        { $t = __( 'now', 'codela-commerce-toolkit' ); }
                elseif ( $diff < 3600 )  { $t = (int)( $diff / 60 ) . 'm'; }
                elseif ( $diff < 86400 ) { $t = (int)( $diff / 3600 ) . 'h'; }
                else                     { $t = wp_date( 'd M', strtotime( $log->created_at ) ); }
            ?>
                <div class="cdl-live-ev" data-id="<?php echo esc_attr( $log->id ); ?>">
                    <div class="cdl-live-ev__dot" style="--ev-color: var(<?php echo esc_attr( $cvar ); ?>);"></div>
                    <div class="cdl-live-ev__body">
                        <div class="cdl-live-ev__top">
                            <span class="cdl-live-ev__who"><?php echo esc_html( $ctx['module_label'] ?? $log->module ); ?></span>
                            <time class="cdl-live-ev__when"><?php echo esc_html( $t ); ?></time>
                        </div>
                        <p class="cdl-live-ev__what"><?php echo esc_html( $ctx['title'] ?? $log->event ); ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php if ( $is_page_mode && $total_pages > 1 ) :
        codela_render_pagination( $paged, $total_pages, $base_url );
    endif; ?>
</aside>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
