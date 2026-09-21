<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- meta_query is the only standard WP API for filtering WC orders by meta; no alternative exists.

if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) ); }
check_admin_referer( 'codela_delay_monitor_manage_view' );
$delay_monitor_view_nonce_valid = true;
$paged    = $delay_monitor_view_nonce_valid ? max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ) : 1;
$per_page = 10;
$initial_dm_filter = $delay_monitor_view_nonce_valid && isset( $_GET['wpc_filter'] ) ? sanitize_key( wp_unslash( $_GET['wpc_filter'] ) ) : 'all';
if ( ! in_array( $initial_dm_filter, [ 'all', 'waiting', 'completed', 'trash' ], true ) ) {
    $initial_dm_filter = 'all';
}
$dm_is_trash = ( 'trash' === $initial_dm_filter );

$dm_search = $delay_monitor_view_nonce_valid && isset( $_GET['dm_search'] ) ? sanitize_text_field( wp_unslash( $_GET['dm_search'] ) ) : '';

// Pagination base must carry the active filter (including 'all') so page 2+ does
// not silently revert to the default. The search term is preserved too.
$dm_base_args = [
    'page'       => 'codela-commerce-toolkit',
    'view'       => 'brain',
    'tab'        => 'delay-monitor',
    'wpc_filter' => $initial_dm_filter,
    '_wpnonce'   => wp_create_nonce( 'codela_delay_monitor_manage_view' ),
];
if ( '' !== $dm_search ) {
    $dm_base_args['dm_search'] = $dm_search;
}
$dm_base_url = add_query_arg( $dm_base_args, admin_url( 'admin.php' ) );

$dm_total         = 0;
$dm_still_waiting = 0;
$dm_completed     = 0;
$dm_trashed       = 0;
$recent_logs      = [];

if ( function_exists( 'wc_get_orders' ) ) {
    // Dismissed ("trashed") orders are kept out of the normal lists/counts.
    $dm_not_dismissed = [ 'key' => '_codela_delay_dismissed', 'compare' => 'NOT EXISTS' ];
    $dm_active_meta   = [ [ 'key' => '_codela_delay_alert_sent', 'value' => '1' ], $dm_not_dismissed ];

    $dm_total = count( wc_get_orders( [
        'limit'      => -1,
        'return'     => 'ids',
        'status'     => [ 'processing', 'completed', 'on-hold' ],
        'meta_query' => $dm_active_meta,
    ] ) );

    $dm_still_waiting = count( wc_get_orders( [
        'limit'      => -1,
        'return'     => 'ids',
        'status'     => [ 'processing', 'on-hold' ],
        'meta_query' => $dm_active_meta,
    ] ) );
    $dm_completed = max( 0, $dm_total - $dm_still_waiting );

    $dm_trashed = count( wc_get_orders( [
        'limit'      => -1,
        'return'     => 'ids',
        'status'     => [ 'processing', 'completed', 'on-hold' ],
        'meta_query' => [ [ 'key' => '_codela_delay_dismissed', 'value' => '1' ] ],
    ] ) );

    $list_args = [
        'limit'   => $per_page,
        'offset'  => ( $paged - 1 ) * $per_page,
        'orderby' => 'date',
        'order'   => 'DESC',
    ];
    if ( $dm_is_trash ) {
        $list_args['status']     = [ 'processing', 'completed', 'on-hold' ];
        $list_args['meta_query'] = [ [ 'key' => '_codela_delay_dismissed', 'value' => '1' ] ];
    } else {
        $list_args['meta_query'] = $dm_active_meta;
        if ( 'waiting' === $initial_dm_filter ) {
            $list_args['status'] = [ 'processing', 'on-hold' ];
        } elseif ( 'completed' === $initial_dm_filter ) {
            $list_args['status'] = [ 'completed' ];
        } else {
            $list_args['status'] = [ 'processing', 'completed', 'on-hold' ];
        }
    }
    if ( '' !== $dm_search ) {
        $list_args['s'] = $dm_search;
    }
    $recent_logs = wc_get_orders( $list_args );
}

if ( '' !== $dm_search && function_exists( 'wc_get_orders' ) ) {
    // Pagination total follows the searched, status/meta-filtered result set.
    $dm_count_args = [
        'limit'      => -1,
        'offset'     => 0,
        'return'     => 'ids',
        's'          => $dm_search,
        'status'     => $list_args['status'] ?? [ 'processing', 'completed', 'on-hold' ],
        'meta_query' => $list_args['meta_query'] ?? [ [ 'key' => '_codela_delay_alert_sent', 'value' => '1' ] ],
    ];
    $dm_filtered_total = count( wc_get_orders( $dm_count_args ) );
} else {
    $dm_filtered_total = match( $initial_dm_filter ) {
        'waiting'   => $dm_still_waiting,
        'completed' => $dm_completed,
        'trash'     => $dm_trashed,
        default     => $dm_total,
    };
}
$dm_total_pages = max( 1, (int) ceil( $dm_filtered_total / $per_page ) );
?>
<div class="codela-wrap cdl-record-page">

<?php
$dm_record_filters = [
    'all'       => __( 'All', 'codela-commerce-toolkit' ),
    'waiting'   => __( 'Waiting', 'codela-commerce-toolkit' ),
    'completed' => __( 'Completed', 'codela-commerce-toolkit' ),
];
// Badge only on the action-required filter (orders still waiting after the alert).
$dm_filter_badges = [ 'waiting' => $dm_still_waiting ];
?>

<div class="cdl-record-panel cdl-record-panel--delay" data-cdl-record-panel="delay">
    <div class="cdl-record-filters">
        <div class="cdl-record-filter-tabs">
            <span class="cdl-record-filter-ind" aria-hidden="true"></span>
            <?php foreach ( $dm_record_filters as $filter_key => $filter_label ) : ?>
                <?php
                $filter_url   = add_query_arg( [ 'wpc_filter' => $filter_key ], $dm_base_url );
                $filter_count = (int) ( $dm_filter_badges[ $filter_key ] ?? 0 );
                ?>
                <a href="<?php echo esc_url( $filter_url ); ?>"
                   class="cdl-record-filter-tab<?php echo esc_attr( $initial_dm_filter === $filter_key ? ' is-active' : '' ); ?>"
                   <?php if ( $initial_dm_filter === $filter_key ) : ?>aria-current="page"<?php endif; ?>>
                    <span><?php echo esc_html( $filter_label ); ?></span>
                    <?php if ( $filter_count > 0 ) : ?>
                        <span class="cdl-record-filter-count"><?php echo esc_html( (string) $filter_count ); ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="cdl-record-filter-tools">
            <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="cdl-record-search">
                <?php foreach ( $dm_base_args as $arg_key => $arg_value ) : ?>
                    <?php if ( 'dm_search' === $arg_key ) { continue; } ?>
                    <input type="hidden" name="<?php echo esc_attr( $arg_key ); ?>" value="<?php echo esc_attr( $arg_value ); ?>">
                <?php endforeach; ?>
                <span class="cdl-record-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
                </span>
                <input type="search" name="dm_search" value="<?php echo esc_attr( $dm_search ); ?>" placeholder="<?php esc_attr_e( 'Search', 'codela-commerce-toolkit' ); ?>">
            </form>
            <?php
            $dm_trash_args = [ 'wpc_filter' => 'trash' ];
            if ( '' !== $dm_search ) {
                $dm_trash_args['dm_search'] = $dm_search;
            }
            $dm_trash_url = add_query_arg( $dm_trash_args, $dm_base_url );
            ?>
            <a href="<?php echo esc_url( $dm_trash_url ); ?>"
               class="cdl-record-trash-link<?php echo esc_attr( $dm_is_trash ? ' is-active' : '' ); ?>"
               title="<?php esc_attr_e( 'Trash', 'codela-commerce-toolkit' ); ?>"
               aria-label="<?php esc_attr_e( 'Trash', 'codela-commerce-toolkit' ); ?>"
               <?php if ( $dm_is_trash ) : ?>aria-current="page"<?php endif; ?>>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14H6L5 6"></path><path d="M10 11v6M14 11v6"></path><path d="M9 6V4h6v2"></path></svg>
            </a>
        </div>
    </div>

    <div class="cdl-record-list cdl-record-list--messages">
        <?php if ( empty( $recent_logs ) ) : ?>
            <div class="cdl-record-empty">
                <div class="cdl-record-empty-visual" aria-hidden="true">
                    <?php echo wp_kses_post( codela_render_icon( 'clock' ) ); ?>
                </div>
                <div class="cdl-record-empty-title"><?php esc_html_e( 'No records', 'codela-commerce-toolkit' ); ?></div>
                <div class="cdl-record-empty-text"><?php esc_html_e( 'Orders with delay alerts will appear here.', 'codela-commerce-toolkit' ); ?></div>
            </div>
        <?php else : ?>
            <?php foreach ( $recent_logs as $order ) :
                $dm_order_id   = $order->get_id();
                $dm_edit_url   = (string) get_edit_post_link( $dm_order_id );
                $dm_customer   = function_exists( 'codela_get_order_customer_display_name' )
                    ? codela_get_order_customer_display_name( $order )
                    : trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
                if ( '' === $dm_customer ) {
                    $dm_customer = __( 'Guest', 'codela-commerce-toolkit' );
                }
                $dm_cargo_date = $order->get_meta( '_codela_cargo_date', true );
                $dm_cargo_str  = is_array( $dm_cargo_date ) ? (string) ( $dm_cargo_date[0] ?? '' ) : (string) $dm_cargo_date;
                $dm_is_done    = 'completed' === $order->get_status();
                $dm_status_cls = $dm_is_done ? 'is-completed' : 'is-waiting';
                $dm_status_lbl = $dm_is_done ? __( 'Completed', 'codela-commerce-toolkit' ) : __( 'Waiting', 'codela-commerce-toolkit' );
                $dm_date_ts    = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0;
                $dm_time_label = codela_record_time_label( (int) $dm_date_ts );
                $dm_main_info  = sprintf(
                    '#%1$s - %2$s',
                    $order->get_order_number(),
                    '' !== $dm_cargo_str ? $dm_cargo_str : '—'
                );
            ?>
                <div class="cdl-record-row cdl-order-row<?php echo esc_attr( $dm_is_trash ? ' is-muted' : ( $dm_is_done ? '' : ' is-unread' ) ); ?>" data-id="<?php echo esc_attr( $dm_order_id ); ?>">
                    <div class="cdl-record-main">
                        <?php echo wp_kses_post( codela_record_avatar_html( $dm_customer, $dm_order_id, 'clock', $dm_status_cls ) ); ?>
                        <span class="cdl-record-name"><?php echo esc_html( $dm_customer ); ?></span>
                        <span class="cdl-record-separator" aria-hidden="true"></span>
                        <span class="cdl-record-subject cdl-record-subject--linked">
                            <?php if ( '' !== $dm_edit_url ) : ?>
                                <a href="<?php echo esc_url( $dm_edit_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-order-link"><?php echo esc_html( '#' . (string) $order->get_order_number() ); ?></a>
                            <?php else : ?>
                                <span class="cdl-record-order-link"><?php echo esc_html( '#' . (string) $order->get_order_number() ); ?></span>
                            <?php endif; ?>
                            <span class="cdl-record-subject-separator" aria-hidden="true">-</span>
                            <span class="cdl-record-subject-text"><?php echo esc_html( '' !== $dm_cargo_str ? $dm_cargo_str : '-' ); ?></span>
                        </span>
                        <span class="cdl-record-meta">
                            <span class="cdl-record-tag <?php echo esc_attr( $dm_status_cls ); ?>"><?php echo esc_html( $dm_status_lbl ); ?></span>
                            <span class="cdl-record-time"><?php echo esc_html( $dm_time_label ); ?></span>
                        </span>
                    </div>
                    <div class="cdl-record-actions">
                        <a href="<?php echo esc_url( $dm_edit_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-icon-btn" title="<?php esc_attr_e( 'Open Order', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Open Order', 'codela-commerce-toolkit' ); ?>">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                        </a>
                        <?php if ( $dm_is_trash ) : ?>
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
                                <input type="hidden" name="action" value="codela_delay_restore">
                                <input type="hidden" name="order_id" value="<?php echo esc_attr( $dm_order_id ); ?>">
                                <input type="hidden" name="wpc_filter" value="<?php echo esc_attr( $initial_dm_filter ); ?>">
                                <?php wp_nonce_field( 'codela_delay_restore_' . $dm_order_id ); ?>
                                <button type="submit" class="cdl-record-icon-btn is-success" title="<?php esc_attr_e( 'Restore', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Restore', 'codela-commerce-toolkit' ); ?>">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v6h6"/></svg>
                                </button>
                            </form>
                        <?php else : ?>
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
                                <input type="hidden" name="action" value="codela_delay_dismiss">
                                <input type="hidden" name="order_id" value="<?php echo esc_attr( $dm_order_id ); ?>">
                                <input type="hidden" name="wpc_filter" value="<?php echo esc_attr( $initial_dm_filter ); ?>">
                                <?php wp_nonce_field( 'codela_delay_dismiss_' . $dm_order_id ); ?>
                                <button type="submit" class="cdl-record-icon-btn is-danger" title="<?php esc_attr_e( 'Move to Trash', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Move to Trash', 'codela-commerce-toolkit' ); ?>">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<?php codela_render_pagination( $paged, $dm_total_pages, $dm_base_url ); ?>
</div>
