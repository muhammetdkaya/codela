<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Queries plugin-owned cart recovery table and SHOW TABLES; write queries do not benefit from caching.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- meta_query is the only standard WP API for WP_Query filtering; no alternative exists.

if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) ); }
check_admin_referer( 'codela_cart_recovery_manage_view' );

$cart_recovery_module = function_exists( 'codela_suite' ) ? codela_suite()->get_module( 'cart-recovery' ) : null;
if ( $cart_recovery_module && method_exists( $cart_recovery_module, 'reconcile_open_carts_for_admin_view' ) ) {
    $cart_recovery_module->reconcile_open_carts_for_admin_view();
}

global $wpdb;

$cart_recovery_table = esc_sql( class_exists( '\Codela\Modules\CartRecovery\Module' )
    ? \Codela\Modules\CartRecovery\Module::table_name()
    : $wpdb->prefix . 'codela_cart_recovery' );
$cart_recovery_table_ready = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $cart_recovery_table ) ) === $cart_recovery_table;
$cart_recovery_meta_map = [
    '_codela_user_id'              => 'user_id',
    '_codela_email'                => 'email',
    '_codela_fname'                => 'fname',
    '_codela_lname'                => 'lname',
    '_codela_phone'                => 'phone',
    '_codela_items'                => 'items',
    '_codela_total'                => 'total',
    '_codela_status'               => 'status',
    '_codela_hash'                 => 'hash',
    '_codela_hash_created_at'      => 'hash_created_at',
    '_codela_modified'             => 'modified',
    '_codela_last_activity'        => 'last_activity',
    '_codela_send_count'           => 'send_count',
    '_codela_last_sent'            => 'last_sent',
    '_codela_last_sent_channels'   => 'last_sent_channels',
    '_codela_clicked_at'           => 'clicked_at',
    '_codela_recovery_consumed_at' => 'recovery_consumed_at',
    '_codela_recovered_at'         => 'recovered_at',
    '_codela_recovered_order_id'   => 'recovered_order_id',
    '_codela_expired_at'           => 'expired_at',
];
$cart_recovery_get = static function ( int $cart_id, string $key, bool $single = true ) use ( $cart_recovery_table_ready, $cart_recovery_table, $cart_recovery_meta_map, $wpdb ) {
    if ( $cart_recovery_table_ready && isset( $cart_recovery_meta_map[ $key ] ) ) {
        $column      = $cart_recovery_meta_map[ $key ];
        $safe_column = esc_sql( $column );
        $safe_table  = esc_sql( $cart_recovery_table );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Column is selected from a fixed map and table name is plugin-owned.
        $value       = $wpdb->get_var( $wpdb->prepare( "SELECT {$safe_column} FROM {$safe_table} WHERE id = %d", $cart_id ) );
        if ( in_array( $column, [ 'items', 'last_sent_channels' ], true ) ) {
            $decoded = json_decode( (string) $value, true );
            return is_array( $decoded ) ? $decoded : [];
        }
        return $value;
    }
    return get_post_meta( $cart_id, $key, $single );
};

if ( current_user_can( 'manage_options' ) && class_exists( '\Codela\Modules\CartRecovery\Module' ) && method_exists( '\Codela\Modules\CartRecovery\Module', 'cleanup_duplicate_open_records' ) ) {
    \Codela\Modules\CartRecovery\Module::cleanup_duplicate_open_records();
}

$cart_recovery_count_by_status = static function ( string $status ) use ( $wpdb, $cart_recovery_table, $cart_recovery_table_ready ): int {
    if ( $cart_recovery_table_ready ) {
        $t = esc_sql( $cart_recovery_table );
        if ( '' === $status ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table is plugin-owned and escaped.
            return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table is plugin-owned and escaped.
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE status = %s", $status ) );
    }

    $query_args = [
        'post_type'      => 'codela_abcart',
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'meta_query'     => [ [ 'key' => '_codela_status', 'compare' => 'EXISTS' ] ],
    ];

    if ( $status !== '' ) {
        $query_args['meta_query'][]           = [ 'key' => '_codela_status', 'value' => $status ];
        $query_args['meta_query']['relation'] = 'AND';
    }

    $count_query = new WP_Query( $query_args );
    return count( $count_query->posts );
};

$open      = $cart_recovery_count_by_status( 'open' );
$recovered = $cart_recovery_count_by_status( 'recovered' );
$total     = $cart_recovery_count_by_status( '' );
$rate      = $total > 0 ? round( ( $recovered / $total ) * 100, 1 ) : 0;

$cart_recovery_view_nonce_valid = true;
$initial_cart_filter            = $cart_recovery_view_nonce_valid && isset( $_GET['wpc_filter'] ) ? sanitize_key( wp_unslash( $_GET['wpc_filter'] ) ) : 'all';
if ( ! in_array( $initial_cart_filter, [ 'all', 'open', 'recovered' ], true ) ) {
    $initial_cart_filter = 'all';
}
$cart_search = $cart_recovery_view_nonce_valid && isset( $_GET['cart_search'] ) ? sanitize_text_field( wp_unslash( $_GET['cart_search'] ) ) : '';

$cart_recovery_settings = codela_b64_unserialize( get_option( 'codela_cart_recovery_settings', null ) );
$cart_recovery_settings = is_array( $cart_recovery_settings ) ? $cart_recovery_settings : [];
$delay_minutes          = max( 1, (int) ( $cart_recovery_settings['delay_minutes'] ?? 60 ) );
$cooldown_hours         = max( 1, (int) ( $cart_recovery_settings['cooldown_hours'] ?? 24 ) );
$max_sends              = max( 1, min( 10, (int) ( $cart_recovery_settings['max_sends'] ?? 2 ) ) );
$cart_recovery_now      = time();
$cart_recovery_to_timestamp = static function ( string $value ): int {
    $value = trim( $value );
    if ( '' === $value ) {
        return 0;
    }

    try {
        return ( new \DateTimeImmutable( $value, wp_timezone() ) )->getTimestamp();
    } catch ( \Exception $e ) {
        return 0;
    }
};
$cart_recovery_due_nonce = wp_create_nonce( 'codela_cart_recovery_due' );
$cart_recovery_status_nonce = wp_create_nonce( 'codela_cart_recovery_status' );
$cart_recovery_deleted = ! empty( sanitize_key( wp_unslash( $_GET['deleted'] ?? '' ) ) );
$cart_recovery_cleared = ! empty( sanitize_key( wp_unslash( $_GET['cleared'] ?? '' ) ) );

// â”€â”€ Listeleme â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin view: only pagination/filter GET params are read; mutations use nonce-protected admin-post handlers.
$paged    = $cart_recovery_view_nonce_valid ? max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ) : 1;
$per_page = 10;
$base_url = add_query_arg( array_filter( [
    'page'        => 'codela-commerce-toolkit',
    'view'        => 'brain',
    'tab'         => 'cart-recovery',
    'wpc_filter'  => $initial_cart_filter,
    'cart_search' => $cart_search,
    '_wpnonce'    => wp_create_nonce( 'codela_cart_recovery_manage_view' ),
] ), admin_url( 'admin.php' ) );

if ( $cart_recovery_table_ready ) {
    $offset = ( $paged - 1 ) * $per_page;
    $like = '' !== $cart_search ? '%' . $wpdb->esc_like( $cart_search ) . '%' : '';
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name via esc_sql() at file top; WHERE values are parameterized.
    if ( 'all' !== $initial_cart_filter && '' !== $cart_search ) {
        $total_items = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$cart_recovery_table} WHERE status = %s AND ( email LIKE %s OR fname LIKE %s OR lname LIKE %s OR phone LIKE %s )", $initial_cart_filter, $like, $like, $like, $like ) );
        $cart_posts  = $wpdb->get_results( $wpdb->prepare( "SELECT id AS ID FROM {$cart_recovery_table} WHERE status = %s AND ( email LIKE %s OR fname LIKE %s OR lname LIKE %s OR phone LIKE %s ) ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d", $initial_cart_filter, $like, $like, $like, $like, $per_page, $offset ) );
    } elseif ( 'all' !== $initial_cart_filter ) {
        $total_items = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$cart_recovery_table} WHERE status = %s", $initial_cart_filter ) );
        $cart_posts  = $wpdb->get_results( $wpdb->prepare( "SELECT id AS ID FROM {$cart_recovery_table} WHERE status = %s ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d", $initial_cart_filter, $per_page, $offset ) );
    } elseif ( '' !== $cart_search ) {
        $total_items = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$cart_recovery_table} WHERE ( email LIKE %s OR fname LIKE %s OR lname LIKE %s OR phone LIKE %s )", $like, $like, $like, $like ) );
        $cart_posts  = $wpdb->get_results( $wpdb->prepare( "SELECT id AS ID FROM {$cart_recovery_table} WHERE ( email LIKE %s OR fname LIKE %s OR lname LIKE %s OR phone LIKE %s ) ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d", $like, $like, $like, $like, $per_page, $offset ) );
    } else {
        $total_items = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$cart_recovery_table}" );
        $cart_posts  = $wpdb->get_results( $wpdb->prepare( "SELECT id AS ID FROM {$cart_recovery_table} ORDER BY updated_at DESC, id DESC LIMIT %d OFFSET %d", $per_page, $offset ) );
    }
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $total_pages = max( 1, (int) ceil( $total_items / $per_page ) );
} else {
    $cart_q_args = [
        'post_type'      => 'codela_abcart',
        'post_status'    => 'any',
        'posts_per_page' => $per_page,
        'paged'          => $paged,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'meta_query'     => [ [ 'key' => '_codela_status', 'compare' => 'EXISTS' ] ],
    ];
    if ( $initial_cart_filter !== 'all' ) {
        $cart_q_args['meta_query'][]           = [ 'key' => '_codela_status', 'value' => $initial_cart_filter ];
        $cart_q_args['meta_query']['relation'] = 'AND';
    }
    $cart_wp_query = new WP_Query( $cart_q_args );
    $cart_posts    = $cart_wp_query->posts;
    $total_pages   = max( 1, $cart_wp_query->max_num_pages );
}
?>
<div class="codela-wrap cdl-record-page">

<?php if ( $cart_recovery_deleted ) : ?>
<?php codela_render_admin_toast( __( 'Cart record deleted.', 'codela-commerce-toolkit' ), __( 'The list has been updated.', 'codela-commerce-toolkit' ), [ 'clean_params' => [ 'deleted', '_wpnonce' ] ] ); ?>
<?php endif; ?>

<?php if ( $cart_recovery_cleared ) : ?>
<?php codela_render_admin_toast( __( 'Cart recovery history cleared.', 'codela-commerce-toolkit' ), __( 'All cart recovery records have been deleted.', 'codela-commerce-toolkit' ), [ 'clean_params' => [ 'cleared', '_wpnonce' ] ] ); ?>
<?php endif; ?>

<?php
$cart_record_filters = [
    'all'       => __( 'All', 'codela-commerce-toolkit' ),
    'open'      => __( 'Open', 'codela-commerce-toolkit' ),
    'recovered' => __( 'Recovered', 'codela-commerce-toolkit' ),
];
// Badge only on the action-required filter (open carts awaiting recovery).
$cart_filter_badges = [ 'open' => $open ];
?>
<div class="cdl-record-panel cdl-record-panel--cart cdl-record-panel--has-progress" data-cdl-record-panel="cart">
    <div class="cdl-record-filters">
        <div class="cdl-record-filter-tabs">
            <span class="cdl-record-filter-ind" aria-hidden="true"></span>
            <?php foreach ( $cart_record_filters as $filter_key => $filter_label ) : ?>
                <?php
                $filter_url   = add_query_arg( [ 'wpc_filter' => $filter_key ], $base_url );
                $filter_count = (int) ( $cart_filter_badges[ $filter_key ] ?? 0 );
                ?>
                <a href="<?php echo esc_url( $filter_url ); ?>"
                   class="cdl-record-filter-tab<?php echo esc_attr( $initial_cart_filter === $filter_key ? ' is-active' : '' ); ?>"
                   <?php if ( $initial_cart_filter === $filter_key ) : ?>aria-current="page"<?php endif; ?>>
                    <span><?php echo esc_html( $filter_label ); ?></span>
                    <?php if ( $filter_count > 0 ) : ?>
                        <span class="cdl-record-filter-count"><?php echo esc_html( (string) $filter_count ); ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="cdl-record-filter-tools">
            <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="cdl-record-search">
                <input type="hidden" name="page" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['page'] ?? 'codela-commerce-toolkit' ) ) ); ?>">
                <input type="hidden" name="view" value="brain">
                <input type="hidden" name="tab" value="cart-recovery">
                <input type="hidden" name="wpc_filter" value="<?php echo esc_attr( $initial_cart_filter ); ?>">
                <span class="cdl-record-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
                </span>
                <input type="search" name="cart_search" value="<?php echo esc_attr( $cart_search ); ?>" placeholder="<?php esc_attr_e( 'Search', 'codela-commerce-toolkit' ); ?>">
            </form>
            <?php if ( $total > 0 ) : ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-record-tool-form" data-codela-confirm="<?php esc_attr_e( 'All cart recovery records will be deleted. Do you want to continue?', 'codela-commerce-toolkit' ); ?>">
                <input type="hidden" name="action" value="codela_cr_clear_all">
                <?php wp_nonce_field( 'codela_cr_clear_all' ); ?>
                <button type="submit" class="cdl-record-tool-link cdl-record-trash-link" title="<?php esc_attr_e( 'Clear All', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Clear All', 'codela-commerce-toolkit' ); ?>">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                </button>
            </form>
            <?php endif; ?>
        </div>
    </div>
<?php codela_enqueue_inline_style( 'codela-inline-style-d67d1d367c', codela_capture_output( static function() { ?>.cdl-cart-send-state{min-width:148px;max-width:180px}
.cdl-cart-send-state__top{display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:6px}
.cdl-cart-send-state__lead{display:flex;align-items:center;gap:6px;min-width:0}
.cdl-cart-send-state__count{font-size:12px;font-weight:700;color:var(--cdl-color-dark);letter-spacing:.2px}
.cdl-cart-send-state__channels{display:inline-flex;gap:3px}
.cdl-ch-pill{display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:50%;font-size:9px;font-weight:700;color:#fff;line-height:1}
.cdl-ch-pill--email{background:#0071e3}
.cdl-ch-pill--whatsapp{background:#25d366}
.cdl-ch-pill--sms{background:#8b5cf6}
.cdl-cart-send-state__time{font-size:11px;font-weight:700;color:var(--cdl-orange);white-space:nowrap}
.cdl-cart-send-state__time.is-ready{color:var(--cdl-green)}
.cdl-cart-send-state__time.is-muted{color:var(--cdl-color-mid)}
.cdl-cart-send-state__bar{height:6px;border-radius:999px;background:rgba(15,23,42,.08);overflow:hidden;position:relative}
.cdl-cart-send-state__fill{height:100%;width:var(--cdl-cr-progress,0%);border-radius:inherit;background:linear-gradient(90deg,#f59e0b,#22c55e);transition:width .75s ease}
.cdl-cart-send-state__fill.is-done{background:#22c55e}
.cdl-cart-send-state__fill.is-muted{background:rgba(15,23,42,.18)}
.cdl-cart-send-state__hint{display:block;margin-top:5px;font-size:10.5px;color:var(--cdl-color-mid);line-height:1.35;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
body.codela-dark .cdl-cart-send-state__bar{background:rgba(255,255,255,.12)}
body.codela-dark .cdl-cart-send-state__count{color:var(--cdl-color-dark)}<?php } )  ); ?>

<div class="cdl-record-list cdl-record-list--messages">
        <?php if ( empty( $cart_posts ) ) : ?>
            <div class="cdl-record-empty">
                <div class="cdl-record-empty-visual" aria-hidden="true"><?php echo wp_kses_post( codela_render_icon( 'cart' ) ); ?></div>
                <div class="cdl-record-empty-title"><?php esc_html_e( 'No cart data yet', 'codela-commerce-toolkit' ); ?></div>
                <div class="cdl-record-empty-text"><?php echo esc_html( '' !== $cart_search ? __( 'Try a different search or clear the active filter.', 'codela-commerce-toolkit' ) : __( 'Visitors will be listed here as they add products to their carts.', 'codela-commerce-toolkit' ) ); ?></div>
            </div>
        <?php else : foreach ( $cart_posts as $cp ) : wp_reset_postdata();
                $cart_status = $cart_recovery_get( (int) $cp->ID, '_codela_status', true );
                $cart_email  = $cart_recovery_get( (int) $cp->ID, '_codela_email', true );
                $cart_name   = trim( (string) $cart_recovery_get( (int) $cp->ID, '_codela_fname', true ) . ' ' . (string) $cart_recovery_get( (int) $cp->ID, '_codela_lname', true ) );
                $cart_total  = $cart_recovery_get( (int) $cp->ID, '_codela_total', true );
                $cart_sent   = (int) $cart_recovery_get( (int) $cp->ID, '_codela_send_count', true );
                $cart_modified = (string) $cart_recovery_get( (int) $cp->ID, '_codela_modified', true );
                $cart_last_activity = (string) $cart_recovery_get( (int) $cp->ID, '_codela_last_activity', true );
                $cart_last_sent = (string) $cart_recovery_get( (int) $cp->ID, '_codela_last_sent', true );
                $cart_last_sent_ts = $cart_recovery_to_timestamp( $cart_last_sent );
                $cart_last_channels = $cart_recovery_get( (int) $cp->ID, '_codela_last_sent_channels', true );
                if ( ! is_array( $cart_last_channels ) ) { $cart_last_channels = []; }
                $cart_date     = $cart_modified !== '' ? mysql2date( 'd.m.Y H:i', $cart_modified ) : get_the_date( 'd.m.Y H:i', $cp );
                $countdown_start = $cart_sent > 0 && $cart_last_sent !== ''
                    ? $cart_last_sent_ts
                    : $cart_recovery_to_timestamp( $cart_last_activity );
                $countdown_total = $cart_sent > 0 ? $cooldown_hours * HOUR_IN_SECONDS : $delay_minutes * MINUTE_IN_SECONDS;
                $countdown_next  = $countdown_start ? $countdown_start + $countdown_total : 0;
                $countdown_active = $cart_status === 'open' && $cart_sent < $max_sends && $countdown_next > 0;
                $countdown_left  = $countdown_active ? max( 0, $countdown_next - $cart_recovery_now ) : 0;
                $countdown_progress = $countdown_active && $countdown_total > 0 ? min( 100, max( 0, round( ( ( $cart_recovery_now - $countdown_start ) / $countdown_total ) * 100, 1 ) ) ) : 0;
                $is_closed_cart = in_array( $cart_status, [ 'closed', 'expired' ], true );

                $cdl_relative_time = static function ( int $diff_seconds ) {
                    $diff_seconds = max( 0, $diff_seconds );
                    /* translators: %s: dynamic value. */
                    if ( $diff_seconds < 60 )    return sprintf( __( '%ds ago', 'codela-commerce-toolkit' ), $diff_seconds );
                    /* translators: %s: dynamic value. */
                    if ( $diff_seconds < 3600 )  return sprintf( __( '%dm ago', 'codela-commerce-toolkit' ), (int) floor( $diff_seconds / 60 ) );
                    /* translators: %s: dynamic value. */
                    if ( $diff_seconds < 86400 ) return sprintf( __( '%dh ago', 'codela-commerce-toolkit' ), (int) floor( $diff_seconds / 3600 ) );
                    /* translators: %s: dynamic value. */
                    return sprintf( __( '%dd ago', 'codela-commerce-toolkit' ), (int) floor( $diff_seconds / 86400 ) );
                };
                $cart_last_sent_ago = $cart_last_sent_ts > 0 ? $cdl_relative_time( $cart_recovery_now - $cart_last_sent_ts ) : '';

                $channel_short = [ 'email' => 'E', 'whatsapp' => 'W', 'sms' => 'S' ];
                $channel_label = [
                    'email'    => __( 'Email', 'codela-commerce-toolkit' ),
                    'whatsapp' => __( 'WhatsApp', 'codela-commerce-toolkit' ),
                    'sms'      => __( 'SMS', 'codela-commerce-toolkit' ),
                ];
            ?>
                <?php
                $cart_is_open    = ( 'open' === $cart_status );
                $cart_disp_name  = $cart_name ?: ( $cart_email ?: '-' );
                $cart_amount     = $cart_total ? preg_replace( '/[.,]00$/', '', (string) $cart_total ) : '';
                $cart_subject    = sprintf( '#%s - %s', $cp->ID, '' !== $cart_amount ? $cart_amount : '—' );
                if ( 'recovered' === $cart_status ) {
                    $cart_tag_cls = 'is-resolved';
                    $cart_tag_lbl = __( 'Recovered', 'codela-commerce-toolkit' );
                } elseif ( $is_closed_cart ) {
                    $cart_tag_cls = 'is-closed';
                    $cart_tag_lbl = __( 'Cart closed', 'codela-commerce-toolkit' );
                } else {
                    $cart_tag_cls = 'is-waiting';
                    $cart_tag_lbl = __( 'Open', 'codela-commerce-toolkit' );
                }
                $cart_time_ts    = '' !== $cart_modified ? strtotime( $cart_modified ) : 0;
                $cart_time_label = $cart_time_ts > 0 ? codela_record_time_label( (int) $cart_time_ts ) : ( $cart_date ?: '-' );
                ?>
                <div class="cdl-record-row cdl-order-row cdl-cart-row<?php echo esc_attr( $cart_is_open ? ' is-unread' : '' ); ?>" data-cart-status="<?php echo esc_attr( $cart_status ); ?>" data-id="<?php echo esc_attr( $cp->ID ); ?>">
                    <div class="cdl-record-main">
                        <?php echo wp_kses_post( codela_record_avatar_html( $cart_name, $cp->ID, 'cart', $cart_tag_cls ) ); ?>
                        <span class="cdl-record-name"><?php echo esc_html( $cart_disp_name ); ?></span>
                        <span class="cdl-record-separator" aria-hidden="true"></span>
                        <span class="cdl-record-subject"><?php echo esc_html( $cart_subject ); ?></span>
                        <?php // Live send/countdown state (kept verbatim; the JS targets these data attrs). ?>
                        <?php
                        // Build hint + bar style based on the cart's current state.
                        $bar_class = 'cdl-cart-send-state__fill';
                        $bar_progress = $countdown_progress;
                        if ( $cart_status === 'recovered' || $cart_sent >= $max_sends ) {
                            $bar_class .= ' is-done';
                            $bar_progress = 100;
                        } elseif ( $is_closed_cart ) {
                            $bar_class .= ' is-muted';
                            $bar_progress = 0;
                        } elseif ( $countdown_active && $countdown_left <= 0 ) {
                            $bar_progress = 100;
                        }

                        if ( $cart_status === 'recovered' ) {
                            $hint = $cart_last_sent_ago !== ''
                                /* translators: %s: dynamic value. */
                                ? sprintf( __( 'Recovered after reminder (%s)', 'codela-commerce-toolkit' ), $cart_last_sent_ago )
                                : __( 'Recovered without reminder', 'codela-commerce-toolkit' );
                        } elseif ( $is_closed_cart ) {
                            $hint = __( 'Cart no longer active', 'codela-commerce-toolkit' );
                        } elseif ( $cart_sent >= $max_sends ) {
                            $hint = $cart_last_sent_ago !== ''
                                /* translators: %s: dynamic value. */
                                ? sprintf( __( 'All reminders sent · %s', 'codela-commerce-toolkit' ), $cart_last_sent_ago )
                                : __( 'All reminders sent', 'codela-commerce-toolkit' );
                        } elseif ( $cart_sent > 0 ) {
                            $hint = $cart_last_sent_ago !== ''
                                /* translators: %s: dynamic value. */
                                ? sprintf( __( 'Last sent %s', 'codela-commerce-toolkit' ), $cart_last_sent_ago )
                                : __( 'Reminder sent', 'codela-commerce-toolkit' );
                        } else {
                            $hint = __( 'First reminder pending', 'codela-commerce-toolkit' );
                        }
                        ?>
                        <div class="cdl-record-progress-state cdl-cart-send-state"
                             data-cdl-cart-countdown
                             data-cart-id="<?php echo esc_attr( $cp->ID ); ?>"
                             data-remaining="<?php echo esc_attr( $countdown_left ); ?>"
                             data-total="<?php echo esc_attr( $countdown_total ); ?>"
                             data-status="<?php echo esc_attr( $cart_status ); ?>"
                             data-send-count="<?php echo esc_attr( $cart_sent ); ?>"
                             data-max-sends="<?php echo esc_attr( $max_sends ); ?>"
                             data-last-sent-ts="<?php echo esc_attr( $cart_last_sent_ts ); ?>"
                             data-channels="<?php echo esc_attr( implode( ',', array_filter( array_map( 'sanitize_key', $cart_last_channels ) ) ) ); ?>">
                            <div class="cdl-cart-send-state__top">
                                <span class="cdl-cart-send-state__lead">
                                    <span class="cdl-cart-send-state__count"><?php echo esc_html( sprintf( '%d/%d', $cart_sent, $max_sends ) ); ?></span>
                                    <?php if ( ! empty( $cart_last_channels ) ) : ?>
                                    <span class="cdl-cart-send-state__channels" data-cdl-cart-channels>
                                        <?php foreach ( $cart_last_channels as $ch ) : $ch = sanitize_key( $ch ); if ( ! isset( $channel_short[ $ch ] ) ) continue; ?>
                                            <span class="cdl-ch-pill cdl-ch-pill--<?php echo esc_attr( $ch ); ?>" title="<?php echo esc_attr( $channel_label[ $ch ] ); ?>"><?php echo esc_html( $channel_short[ $ch ] ); ?></span>
                                        <?php endforeach; ?>
                                    </span>
                                    <?php else : ?>
                                    <span class="cdl-cart-send-state__channels" data-cdl-cart-channels></span>
                                    <?php endif; ?>
                                </span>
                                <?php if ( $cart_status === 'recovered' ) : ?>
                                    <span class="cdl-cart-send-state__time is-ready" data-cdl-cart-time>✓</span>
                                <?php elseif ( $is_closed_cart ) : ?>
                                    <span class="cdl-cart-send-state__time is-muted" data-cdl-cart-time><?php esc_html_e( 'Closed', 'codela-commerce-toolkit' ); ?></span>
                                <?php elseif ( $cart_sent >= $max_sends ) : ?>
                                    <span class="cdl-cart-send-state__time is-ready" data-cdl-cart-time><?php esc_html_e( 'Done', 'codela-commerce-toolkit' ); ?></span>
                                <?php elseif ( $countdown_left <= 0 ) : ?>
                                    <span class="cdl-cart-send-state__time is-ready" data-cdl-cart-time><?php esc_html_e( 'Ready', 'codela-commerce-toolkit' ); ?></span>
                                <?php else : ?>
                                    <span class="cdl-cart-send-state__time" data-cdl-cart-time></span>
                                <?php endif; ?>
                            </div>
                            <div class="cdl-cart-send-state__bar" aria-hidden="true">
                                <div class="<?php echo esc_attr( $bar_class ); ?>" style="--cdl-cr-progress:<?php echo esc_attr( $bar_progress ); ?>%;"></div>
                            </div>
                            <span class="cdl-cart-send-state__hint" data-cdl-cart-hint><?php echo esc_html( $hint ); ?></span>
                        </div>
                        <span class="cdl-record-meta">
                            <span class="cdl-record-tag <?php echo esc_attr( $cart_tag_cls ); ?>"><?php echo esc_html( $cart_tag_lbl ); ?></span>
                            <span class="cdl-record-time"><?php echo esc_html( $cart_time_label ); ?></span>
                        </span>
                    </div>
                    <div class="cdl-record-actions">
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-codela-confirm="<?php echo esc_attr__( 'This cart record will be deleted. Are you sure?', 'codela-commerce-toolkit' ); ?>" style="margin:0;">
                            <input type="hidden" name="action" value="codela_cr_delete_cart">
                            <?php wp_nonce_field( 'codela_cr_delete' ); ?>
                            <input type="hidden" name="cart_id" value="<?php echo esc_attr( $cp->ID ); ?>">
                            <button type="submit" class="cdl-record-icon-btn is-danger" title="<?php esc_attr_e( 'Delete', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Delete', 'codela-commerce-toolkit' ); ?>">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; wp_reset_postdata(); endif; ?>
        </div>
    </div>
<?php codela_render_pagination( $paged, $total_pages, $base_url ); ?>
</div>

<?php codela_enqueue_inline_script( 'codela-inline-script-aa7b0cec39', codela_capture_output( function() use ( $cart_recovery_status_nonce ) { ?>(function() {
    var statusNonce = <?php echo wp_json_encode( $cart_recovery_status_nonce ); ?>;
    var L = {
        ready:     <?php echo wp_json_encode( __( 'Ready', 'codela-commerce-toolkit' ) ); ?>,
        done:      <?php echo wp_json_encode( __( 'Done', 'codela-commerce-toolkit' ) ); ?>,
        closed:    <?php echo wp_json_encode( __( 'Closed', 'codela-commerce-toolkit' ) ); ?>,
        recovered: '✓',
        firstPending: <?php echo wp_json_encode( __( 'First reminder pending', 'codela-commerce-toolkit' ) ); ?>,
        lastSentFmt:  <?php
        /* translators: %s: dynamic value. */
        echo wp_json_encode( __( 'Last sent %s', 'codela-commerce-toolkit' ) );
        ?>,
        allSentFmt:   <?php
        /* translators: %s: dynamic value. */
        echo wp_json_encode( __( 'All reminders sent · %s', 'codela-commerce-toolkit' ) );
        ?>,
        allSent:      <?php echo wp_json_encode( __( 'All reminders sent', 'codela-commerce-toolkit' ) ); ?>,
        recoveredAfterFmt: <?php
        /* translators: %s: dynamic value. */
        echo wp_json_encode( __( 'Recovered after reminder (%s)', 'codela-commerce-toolkit' ) );
        ?>,
        recoveredNoRem:    <?php echo wp_json_encode( __( 'Recovered without reminder', 'codela-commerce-toolkit' ) ); ?>,
        cartInactive:      <?php echo wp_json_encode( __( 'Cart no longer active', 'codela-commerce-toolkit' ) ); ?>,
        secAgoFmt: <?php
        /* translators: %s: dynamic value. */
        echo wp_json_encode( __( '%ds ago', 'codela-commerce-toolkit' ) );
        ?>,
        minAgoFmt: <?php
        /* translators: %s: dynamic value. */
        echo wp_json_encode( __( '%dm ago', 'codela-commerce-toolkit' ) );
        ?>,
        hourAgoFmt: <?php
        /* translators: %s: dynamic value. */
        echo wp_json_encode( __( '%dh ago', 'codela-commerce-toolkit' ) );
        ?>,
        dayAgoFmt: <?php
        /* translators: %s: dynamic value. */
        echo wp_json_encode( __( '%dd ago', 'codela-commerce-toolkit' ) );
        ?>,
        hourUnit: <?php echo wp_json_encode( _x( 'h', 'abbreviated hour unit in countdown timer', 'codela-commerce-toolkit' ) ); ?>,
        minuteUnit: <?php echo wp_json_encode( _x( 'm', 'abbreviated minute unit in countdown timer', 'codela-commerce-toolkit' ) ); ?>
    };
    var CHANNEL_SHORT = { email: 'E', whatsapp: 'W', sms: 'S' };
    var CHANNEL_LABEL = {
        email: <?php echo wp_json_encode( __( 'Email', 'codela-commerce-toolkit' ) ); ?>,
        whatsapp: <?php echo wp_json_encode( __( 'WhatsApp', 'codela-commerce-toolkit' ) ); ?>,
        sms: <?php echo wp_json_encode( __( 'SMS', 'codela-commerce-toolkit' ) ); ?>
    };

    function formatRemaining(seconds) {
        seconds = Math.max(0, parseInt(seconds, 10) || 0);
        if (seconds <= 0) return L.ready;
        var hours = Math.floor(seconds / 3600);
        var minutes = Math.floor((seconds % 3600) / 60);
        var secs = seconds % 60;
        if (hours > 0) return hours + L.hourUnit + ' ' + String(minutes).padStart(2, '0') + L.minuteUnit;
        return String(minutes).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
    }

    function relativeAgo(diffSeconds) {
        diffSeconds = Math.max(0, parseInt(diffSeconds, 10) || 0);
        if (diffSeconds < 60)    return L.secAgoFmt.replace('%d', diffSeconds);
        if (diffSeconds < 3600)  return L.minAgoFmt.replace('%d', Math.floor(diffSeconds / 60));
        if (diffSeconds < 86400) return L.hourAgoFmt.replace('%d', Math.floor(diffSeconds / 3600));
        return L.dayAgoFmt.replace('%d', Math.floor(diffSeconds / 86400));
    }

    function renderChannels(box, channels) {
        var slot = box.querySelector('[data-cdl-cart-channels]');
        if (!slot) return;
        if (!channels || !channels.length) { slot.innerHTML = ''; return; }
        slot.innerHTML = channels.map(function(ch){
            if (!CHANNEL_SHORT[ch]) return '';
            return '<span class="cdl-ch-pill cdl-ch-pill--' + ch + '" title="' + CHANNEL_LABEL[ch] + '">' + CHANNEL_SHORT[ch] + '</span>';
        }).join('');
    }

    function renderState(box) {
        var top = box.querySelector('.cdl-cart-send-state__top');
        var fill = box.querySelector('.cdl-cart-send-state__fill');
        var hint = box.querySelector('[data-cdl-cart-hint]');
        if (!top || !fill) return;

        var status = box.getAttribute('data-status') || '';
        var sendCount = parseInt(box.getAttribute('data-send-count'), 10) || 0;
        var maxSends = parseInt(box.getAttribute('data-max-sends'), 10) || 1;
        var remaining = Math.max(0, parseInt(box.getAttribute('data-remaining'), 10) || 0);
        var total = Math.max(1, parseInt(box.getAttribute('data-total'), 10) || 1);
        var lastSentTs = parseInt(box.getAttribute('data-last-sent-ts'), 10) || 0;
        var nowSec = Math.floor(Date.now() / 1000);
        var lastSentAgo = lastSentTs > 0 ? relativeAgo(nowSec - lastSentTs) : '';

        var countSpan = top.querySelector('.cdl-cart-send-state__count');
        if (countSpan) countSpan.textContent = sendCount + '/' + maxSends;

        var timeSpan = top.querySelector('[data-cdl-cart-time]');
        if (!timeSpan) return;
        timeSpan.classList.remove('is-ready', 'is-muted');
        fill.classList.remove('is-done', 'is-muted');

        var isClosed = status === 'closed' || status === 'expired';

        if (status === 'recovered') {
            timeSpan.textContent = L.recovered;
            timeSpan.classList.add('is-ready');
            fill.classList.add('is-done');
            fill.style.setProperty('--cdl-cr-progress', '100%');
            if (hint) hint.textContent = lastSentAgo ? L.recoveredAfterFmt.replace('%s', lastSentAgo) : L.recoveredNoRem;
            return;
        }
        if (isClosed) {
            timeSpan.textContent = L.closed;
            timeSpan.classList.add('is-muted');
            fill.classList.add('is-muted');
            fill.style.setProperty('--cdl-cr-progress', '0%');
            if (hint) hint.textContent = L.cartInactive;
            return;
        }
        if (sendCount >= maxSends) {
            timeSpan.textContent = L.done;
            timeSpan.classList.add('is-ready');
            fill.classList.add('is-done');
            fill.style.setProperty('--cdl-cr-progress', '100%');
            if (hint) hint.textContent = lastSentAgo ? L.allSentFmt.replace('%s', lastSentAgo) : L.allSent;
            return;
        }
        if (remaining <= 0) {
            timeSpan.textContent = L.ready;
            timeSpan.classList.add('is-ready');
            fill.style.setProperty('--cdl-cr-progress', '100%');
            if (hint) {
                hint.textContent = sendCount > 0 && lastSentAgo
                    ? L.lastSentFmt.replace('%s', lastSentAgo)
                    : L.firstPending;
            }
            return;
        }
        timeSpan.textContent = formatRemaining(remaining);
        if (hint) {
            hint.textContent = sendCount > 0 && lastSentAgo
                ? L.lastSentFmt.replace('%s', lastSentAgo)
                : L.firstPending;
        }
        fill.style.setProperty('--cdl-cr-progress', Math.min(100, Math.max(0, ((total - remaining) / total) * 100)) + '%');
    }

    function tickCountdowns() {
        document.querySelectorAll('[data-cdl-cart-countdown]').forEach(function(box) {
            var status = box.getAttribute('data-status') || '';
            var sendCount = parseInt(box.getAttribute('data-send-count'), 10) || 0;
            var maxSends = parseInt(box.getAttribute('data-max-sends'), 10) || 1;
            if (status !== 'open' || sendCount >= maxSends) {
                renderState(box);
                return;
            }
            var remaining = Math.max(0, parseInt(box.getAttribute('data-remaining'), 10) || 0);
            if (remaining > 0) {
                box.setAttribute('data-remaining', remaining - 1);
            }
            renderState(box);
        });
    }

    function pollStatus() {
        var boxes = document.querySelectorAll('[data-cdl-cart-countdown]');
        if (!boxes.length || typeof window.ajaxurl === 'undefined') return;
        var body = new URLSearchParams();
        body.append('action', 'codela_cart_recovery_status');
        body.append('nonce', statusNonce);
        boxes.forEach(function(b){ body.append('cart_ids[]', b.getAttribute('data-cart-id')); });

        fetch(window.ajaxurl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
            body: body.toString()
        }).then(function(r){ return r.json(); }).then(function(json){
            if (!json || !json.success || !json.data || !Array.isArray(json.data.carts)) return;
            json.data.carts.forEach(function(c){
                var box = document.querySelector('[data-cdl-cart-countdown][data-cart-id="' + c.cart_id + '"]');
                if (!box) return;
                var prevSendCount = parseInt(box.getAttribute('data-send-count'), 10) || 0;
                box.setAttribute('data-status', c.status || '');
                box.setAttribute('data-send-count', c.send_count);
                box.setAttribute('data-max-sends', c.max_sends);
                box.setAttribute('data-remaining', c.remaining);
                box.setAttribute('data-total', c.total);
                box.setAttribute('data-last-sent-ts', c.last_sent_ts || 0);
                if (c.send_count !== prevSendCount || box.getAttribute('data-channels') !== (c.last_sent_channels || []).join(',')) {
                    box.setAttribute('data-channels', (c.last_sent_channels || []).join(','));
                    renderChannels(box, c.last_sent_channels || []);
                }
                renderState(box);
            });
        }).catch(function(){});
    }

    tickCountdowns();
    window.setInterval(tickCountdowns, 1000);
    window.setInterval(pollStatus, 10000);
})();<?php } )  ); ?>
