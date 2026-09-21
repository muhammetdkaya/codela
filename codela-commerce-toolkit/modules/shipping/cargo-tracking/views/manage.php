<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Admin view templates use local variables supplied in template scope.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- This view only reads admin filters/pagination; mutations go through nonce-protected AJAX/admin-post actions.

if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) ); }
check_admin_referer( 'codela_cargo_tracking_manage_view' );

$raw_cargo_settings = codela_b64_unserialize( get_option( 'codela_cargo_settings', null ) );
$region_defaults    = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'cargo_tracking' ) : [];
$cargo_settings     = array_merge(
    [
        'custom_track_urls' => is_array( $region_defaults['carriers'] ?? null ) ? $region_defaults['carriers'] : [],
    ],
    is_array( $raw_cargo_settings ) ? $raw_cargo_settings : []
);
$cargo_settings   = codela_sanitize_settings( $cargo_settings );
$builtin_carriers = Codela\Modules\CargoTracking\Module::builtin_carriers_for_current_region();
$custom_carriers  = Codela\Modules\CargoTracking\Module::custom_carriers_from_settings( $cargo_settings );
$carriers         = array_replace( $builtin_carriers, $custom_carriers );
$module   = codela_suite()->get_module( 'cargo-tracking' );

// Fallback: parent grup aktifken child boot'ta instantiate edilmemiÃ…Å¸ olabilir.
// null loader ile oluÃ…Å¸tur Ã¢â‚¬â€ get_cargo_orders() loader kullanmaz.
if ( ! $module && class_exists( 'Codela\\Modules\\CargoTracking\\Module' ) ) {
    $module = new Codela\Modules\CargoTracking\Module( null );
}

$_base_statuses = [ 'pending', 'processing', 'on-hold', 'completed', 'shipped', 'kargoda' ];
$_cargo_status_filters = [
    'payment-pending' => [ 'pending', 'on-hold' ],
    'processing'      => [ 'processing' ],
    'shipped'         => [ 'shipped', 'kargoda' ],
    'completed'       => [ 'completed' ],
];
$_cargo_filter_keys = array_merge( [ 'all' ], array_keys( $_cargo_status_filters ) );
$cargo_order_status_label = static function ( string $status ): string {
    if ( in_array( $status, [ 'shipped', 'kargoda' ], true ) ) {
        return __( 'Shipped', 'codela-commerce-toolkit' );
    }

    if ( function_exists( 'codela_get_wc_order_status_name_safe' ) ) {
        return codela_get_wc_order_status_name_safe( $status );
    }

    if ( function_exists( 'wc_get_order_status_name' ) ) {
        return wc_get_order_status_name( $status );
    }

    return ucwords( str_replace( '-', ' ', $status ) );
};

$cargo_view_nonce_valid = true;
$initial_cargo_filter   = $cargo_view_nonce_valid && isset( $_GET['wpc_filter'] ) ? sanitize_key( wp_unslash( $_GET['wpc_filter'] ) ) : 'all';
if ( in_array( $initial_cargo_filter, [ 'pending', 'on-hold' ], true ) ) {
    $initial_cargo_filter = 'payment-pending';
}
if ( ! in_array( $initial_cargo_filter, $_cargo_filter_keys, true ) ) {
    $initial_cargo_filter = 'all';
}
$cargo_search = $cargo_view_nonce_valid && isset( $_GET['cargo_search'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['cargo_search'] ) ) ) : '';
$paged          = $cargo_view_nonce_valid ? max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ) : 1;
$per_page       = 10;
$cargo_route_args = [
    'page'       => 'codela-commerce-toolkit',
    'view'       => 'brain',
    'tab'        => 'cargo-tracking',
    '_wpnonce'   => wp_create_nonce( 'codela_cargo_tracking_manage_view' ),
];
$cargo_base_args = $cargo_route_args;
if ( '' !== $cargo_search ) {
    $cargo_base_args['cargo_search'] = $cargo_search;
}
$cargo_base_url = add_query_arg( array_filter( [
    'page'       => $cargo_route_args['page'],
    'view'       => $cargo_route_args['view'],
    'tab'        => $cargo_route_args['tab'],
    'wpc_filter' => $initial_cargo_filter,
    '_wpnonce'   => $cargo_route_args['_wpnonce'],
] ), admin_url( 'admin.php' ) );
if ( '' !== $cargo_search ) {
    $cargo_base_url = add_query_arg( 'cargo_search', $cargo_search, $cargo_base_url );
}

$_cargo_stats = get_transient( 'codela_cargo_stats_cache' );
$_cargo_stat_keys = [ 'total', 'payment-pending', 'processing', 'shipped', 'completed', 'rules-v2' ];
foreach ( array_keys( $_cargo_status_filters ) as $_cargo_status_filter_key ) {
    $_cargo_stat_keys[] = 'action-' . $_cargo_status_filter_key;
}
if ( function_exists( 'wc_get_orders' ) && ( false === $_cargo_stats || ! is_array( $_cargo_stats ) || array_diff( $_cargo_stat_keys, array_keys( $_cargo_stats ) ) ) ) {
    $_cargo_stats = [
        'total'    => count( wc_get_orders( [ 'limit' => -1, 'return' => 'ids', 'status' => $_base_statuses ] ) ),
        'rules-v2' => 1,
    ];
    foreach ( $_cargo_status_filters as $_cargo_status_filter_key => $_cargo_status_filter_values ) {
        $_cargo_status_orders = wc_get_orders(
            [
                'limit'  => -1,
                'return' => 'objects',
                'status' => $_cargo_status_filter_values,
            ]
        );
        $_cargo_stats[ $_cargo_status_filter_key ] = count( $_cargo_status_orders );
        $_cargo_stats[ 'action-' . $_cargo_status_filter_key ] = 0;
        foreach ( $_cargo_status_orders as $_cargo_status_order ) {
            $_cargo_action_state = Codela\Modules\CargoTracking\Module::cargo_action_state( $_cargo_status_order );
            if ( ! empty( $_cargo_action_state['needs_action'] ) ) {
                $_cargo_stats[ 'action-' . $_cargo_status_filter_key ]++;
            }
        }
    }
    set_transient( 'codela_cargo_stats_cache', $_cargo_stats, 5 * MINUTE_IN_SECONDS );
}
if ( ! is_array( $_cargo_stats ) ) {
    $_cargo_stats = [];
}

$_cargo_extra = [];
if ( isset( $_cargo_status_filters[ $initial_cargo_filter ] ) ) {
    $_cargo_extra['status'] = $_cargo_status_filters[ $initial_cargo_filter ];
}

$cargo_search_matches = static function( array $row ) use ( $cargo_search, $carriers ): bool {
    if ( '' === $cargo_search ) {
        return true;
    }

    $carrier_key   = sanitize_key( (string) ( $row['carrier'] ?? '' ) );
    $carrier_label = $carrier_key && isset( $carriers[ $carrier_key ] )
        ? (string) ( $carriers[ $carrier_key ]['label'] ?? $carrier_key )
        : $carrier_key;
    $haystack = implode(
        ' ',
        [
            (string) ( $row['number'] ?? '' ),
            (string) ( $row['name'] ?? '' ),
            (string) ( $row['phone'] ?? '' ),
            (string) ( $row['total'] ?? '' ),
            (string) ( $row['tracking'] ?? '' ),
            (string) ( $row['status_label'] ?? '' ),
            $carrier_label,
        ]
    );
    $haystack = function_exists( 'remove_accents' ) ? remove_accents( $haystack ) : $haystack;
    $needle   = function_exists( 'remove_accents' ) ? remove_accents( $cargo_search ) : $cargo_search;
    $haystack = function_exists( 'mb_strtolower' ) ? mb_strtolower( $haystack, 'UTF-8' ) : strtolower( $haystack );
    $needle   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $needle, 'UTF-8' ) : strtolower( $needle );

    return false !== strpos( $haystack, $needle );
};

$all_cargo_rows = $module ? $module->get_cargo_orders( -1, 0, $_cargo_extra ) : [];
if ( '' !== $cargo_search ) {
    $all_cargo_rows = array_values( array_filter( $all_cargo_rows, $cargo_search_matches ) );
}
$cargo_filtered_total = count( $all_cargo_rows );
$orders               = array_slice( $all_cargo_rows, ( $paged - 1 ) * $per_page, $per_page );
$cargo_total_pages = max( 1, (int) ceil( $cargo_filtered_total / $per_page ) );

$cdl_cargo_countdown_label = static function ( int $seconds ): string {
    $seconds = max( 0, absint( $seconds ) );
    if ( $seconds <= 0 ) {
        return '!';
    }

    $hour_unit   = _x( 'h', 'abbreviated hour unit in countdown timer', 'codela-commerce-toolkit' );
    $minute_unit = _x( 'm', 'abbreviated minute unit in countdown timer', 'codela-commerce-toolkit' );
    $hours       = (int) floor( $seconds / HOUR_IN_SECONDS );
    $minutes     = (int) floor( ( $seconds % HOUR_IN_SECONDS ) / MINUTE_IN_SECONDS );

    if ( $hours > 0 ) {
        return sprintf( '%1$d%2$s %3$02d%4$s', $hours, $hour_unit, $minutes, $minute_unit );
    }

    return sprintf( '%1$d%2$s', max( 1, (int) ceil( $seconds / MINUTE_IN_SECONDS ) ), $minute_unit );
};

// Ã„Â°konlar
$icon_check    = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
$icon_link     = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>';
$icon_download = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>';
$icon_save     = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>';
$icon_dash     = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="5" y1="12" x2="19" y2="12"/></svg>';
$cargo_ajax_nonce = wp_create_nonce( 'codela_cargo_ajax' );
$codela_cargo_svg_allowed = [
    'svg'      => [
        'viewbox'         => true,
        'width'           => true,
        'height'          => true,
        'fill'            => true,
        'stroke'          => true,
        'stroke-width'    => true,
        'stroke-linecap'  => true,
        'stroke-linejoin' => true,
        'class'           => true,
        'aria-hidden'     => true,
    ],
    'path'     => [ 'd' => true ],
    'polyline' => [ 'points' => true ],
    'line'     => [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ],
    'circle'   => [ 'cx' => true, 'cy' => true, 'r' => true ],
];
?>

<?php
// Static CSS built as a string so no output buffer remains open.
codela_enqueue_inline_style( 'codela-inline-style-7cbbf69c01', <<<'CSS'
/* Kargo modülüne özel rozet (pill) renkleri */
.cdl-status-pill { display: inline-flex; align-items: center; font-size: 11px; font-weight: 600; padding: 4px 10px; border-radius: 20px; line-height: 1.4; white-space: nowrap; }
.cdl-status-processing { background: rgba(0,113,227,0.1); color: var(--cdl-blue); }
.cdl-status-kargoda, .cdl-status-shipped { background: rgba(245,109,13,0.1); color: var(--cdl-orange); }
.cdl-status-completed { background: rgba(52,199,89,0.1); color: var(--cdl-green); }
.cdl-status-on-hold { background: rgba(255,149,0,0.1); color: var(--cdl-orange); }
.cdl-status-pending { background: rgba(0,0,0,0.05); color: var(--cdl-color-mid); }

.cdl-notified-badge { display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; background: rgba(52,199,89,0.1); color: var(--cdl-green); border-radius: 50%; }
.cdl-saving { opacity: 0.5; pointer-events: none; }
.cdl-action-link-btn { display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; background: rgba(0,113,227,0.1); color: var(--cdl-blue); border-radius: var(--cdl-radius-sm); transition: var(--cdl-transition); }
.cdl-action-link-btn:hover { background: rgba(0,113,227,0.2); }
.cdl-cargo-carrier-modal .cdl-modal-body { padding-top:20px; }
.cdl-cargo-carrier-modal .cdl-region-options-grid { max-height:54vh; overflow:auto; padding-right:2px; }
.cdl-cargo-carrier-modal .cdl-cargo-carrier-option { background:#fff; border-color:#98a2b3; }
.cdl-cargo-carrier-modal .cdl-cargo-carrier-option:hover { border-color:#667085; box-shadow:0 2px 8px rgba(15,23,42,0.08); }
.cdl-cargo-carrier-modal .cdl-cargo-carrier-option.is-active { border-color:#0866fe; box-shadow:0 0 0 2px rgba(8,102,254,0.16); }
@keyframes cdl-spin{to{transform:rotate(360deg);}}
CSS );
?>

<div class="codela-wrap cdl-record-page">

<?php
$cargo_record_filters = [
    'all'             => __( 'All', 'codela-commerce-toolkit' ),
    'payment-pending' => __( 'Payment pending', 'codela-commerce-toolkit' ),
    'processing'      => __( 'Preparing', 'codela-commerce-toolkit' ),
    'shipped'         => $cargo_order_status_label( 'shipped' ),
    'completed'       => $cargo_order_status_label( 'completed' ),
];
$cargo_filter_counts = [];
foreach ( array_keys( $_cargo_status_filters ) as $_cargo_status_filter_key ) {
    $cargo_filter_counts[ $_cargo_status_filter_key ] = (int) ( $_cargo_stats[ 'action-' . $_cargo_status_filter_key ] ?? 0 );
}
$cargo_route_url = add_query_arg( $cargo_route_args, admin_url( 'admin.php' ) );
?>

<div class="cdl-record-panel cdl-record-panel--cargo cdl-record-panel--has-progress" data-cdl-record-panel="cargo">
    <div class="cdl-record-filters">
        <div class="cdl-record-filter-tabs">
            <span class="cdl-record-filter-ind" aria-hidden="true"></span>
            <?php foreach ( $cargo_record_filters as $filter_key => $filter_label ) : ?>
                <?php
                $filter_args = [ 'wpc_filter' => $filter_key ];
                if ( '' !== $cargo_search ) {
                    $filter_args['cargo_search'] = $cargo_search;
                }
                $filter_url   = add_query_arg( $filter_args, $cargo_route_url );
                $filter_count = (int) ( $cargo_filter_counts[ $filter_key ] ?? 0 );
                ?>
                <a href="<?php echo esc_url( $filter_url ); ?>"
                   class="cdl-record-filter-tab<?php echo esc_attr( $initial_cargo_filter === $filter_key ? ' is-active' : '' ); ?>"
                   <?php if ( $initial_cargo_filter === $filter_key ) : ?>aria-current="page"<?php endif; ?>>
                    <span><?php echo esc_html( $filter_label ); ?></span>
                    <?php if ( $filter_count > 0 ) : ?>
                        <span class="cdl-record-filter-count"><?php echo esc_html( (string) $filter_count ); ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="cdl-record-filter-tools">
            <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="cdl-record-search">
                <?php foreach ( $cargo_route_args as $arg_key => $arg_value ) : ?>
                    <input type="hidden" name="<?php echo esc_attr( $arg_key ); ?>" value="<?php echo esc_attr( $arg_value ); ?>">
                <?php endforeach; ?>
                <input type="hidden" name="wpc_filter" value="<?php echo esc_attr( $initial_cargo_filter ); ?>">
                <span class="cdl-record-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
                </span>
                <input type="search" name="cargo_search" value="<?php echo esc_attr( $cargo_search ); ?>" placeholder="<?php esc_attr_e( 'Search', 'codela-commerce-toolkit' ); ?>">
            </form>
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=codela_cargo_csv_export' ), 'codela_cargo_csv_export' ) ); ?>"
               class="cdl-record-tool-link"
               title="<?php esc_attr_e( 'Download CSV', 'codela-commerce-toolkit' ); ?>"
               aria-label="<?php esc_attr_e( 'Download CSV', 'codela-commerce-toolkit' ); ?>">
                <?php echo wp_kses( $icon_download, $codela_cargo_svg_allowed ); ?>
            </a>
        </div>
    </div>

    <div class="cdl-record-list cdl-record-list--messages">
        <?php if ( empty( $orders ) ) : ?>
            <div class="cdl-record-empty">
                <div class="cdl-record-empty-visual" aria-hidden="true">
                    <?php echo wp_kses_post( codela_render_icon( 'truck' ) ); ?>
                </div>
                <div class="cdl-record-empty-title">
                    <?php esc_html_e( 'No orders found', 'codela-commerce-toolkit' ); ?>
                </div>
                <div class="cdl-record-empty-text">
                    <?php echo esc_html( '' !== $cargo_search ? __( 'Try a different search or clear the active filter.', 'codela-commerce-toolkit' ) : __( 'No active shipping processes found.', 'codela-commerce-toolkit' ) ); ?>
                </div>
            </div>
        <?php else : ?>
            <?php foreach ( $orders as $row ) : ?>
                <?php
                $order_id               = absint( $row['id'] ?? 0 );
                $selected_carrier       = sanitize_key( (string) ( $row['carrier'] ?? '' ) );
                $tracking_no            = trim( (string) ( $row['tracking'] ?? '' ) );
                $track_url              = ( $selected_carrier && $tracking_no ) ? Codela\Modules\CargoTracking\Module::get_track_url( $selected_carrier, $tracking_no ) : '';
                $order_number           = ltrim( (string) ( $row['number'] ?? $order_id ), '#' );
                $order_label            = '#' . ( '' !== $order_number ? $order_number : (string) $order_id );
                $order_edit_url         = (string) ( $row['edit_url'] ?? '' );
                if ( '' === $order_edit_url && $order_id > 0 ) {
                    $order_edit_url = function_exists( 'codela_get_order_admin_edit_url' )
                        ? codela_get_order_admin_edit_url( $order_id )
                        : admin_url( 'post.php?post=' . $order_id . '&action=edit' );
                }
                $has_cargo_info         = '' !== $selected_carrier && '' !== $tracking_no;
                $selected_carrier_label = $selected_carrier && isset( $carriers[ $selected_carrier ] )
                    ? (string) ( $carriers[ $selected_carrier ]['label'] ?? $selected_carrier )
                    : ucwords( str_replace( [ '-', '_' ], ' ', $selected_carrier ) );
                $cargo_info_state_label = $has_cargo_info
                    ? sprintf( '%1$s (%2$s)', $selected_carrier_label, $tracking_no )
                    : __( 'Add cargo info', 'codela-commerce-toolkit' );
                $carrier_modal_id        = 'cdl-cargo-carrier-modal-' . $order_id;
                $order_status            = sanitize_key( (string) ( $row['status'] ?? 'pending' ) );
                $can_manage_cargo_info   = in_array( $order_status, [ 'shipped', 'kargoda' ], true );
                $status_class            = sanitize_html_class( $order_status );
                $cargo_status_label      = (string) ( $row['status_label'] ?? '' );
                if ( in_array( $order_status, [ 'pending', 'on-hold' ], true ) ) {
                    $cargo_status_label = __( 'Payment pending', 'codela-commerce-toolkit' );
                } elseif ( 'processing' === $order_status ) {
                    $cargo_status_label = __( 'Preparing', 'codela-commerce-toolkit' );
                } elseif ( in_array( $order_status, [ 'shipped', 'kargoda' ], true ) ) {
                    $cargo_status_label = __( 'Shipped', 'codela-commerce-toolkit' );
                } elseif ( 'completed' === $order_status ) {
                    $cargo_status_label = $cargo_order_status_label( 'completed' );
                }
                if ( $has_cargo_info || $can_manage_cargo_info ) {
                    $cargo_subject_context_label = $cargo_info_state_label;
                } elseif ( in_array( $order_status, [ 'pending', 'on-hold' ], true ) ) {
                    $cargo_subject_context_label = __( 'Awaiting payment', 'codela-commerce-toolkit' );
                } elseif ( 'processing' === $order_status ) {
                    $cargo_subject_context_label = __( 'Awaiting shipment', 'codela-commerce-toolkit' );
                } elseif ( 'completed' === $order_status ) {
                    $cargo_subject_context_label = __( 'Order completed', 'codela-commerce-toolkit' );
                } else {
                    $cargo_subject_context_label = $cargo_status_label;
                }
                $date_label              = codela_record_time_label( (int) ( $row['date_ts'] ?? 0 ) );
                if ( '-' === $date_label && ! empty( $row['date'] ) ) {
                    $date_label = (string) $row['date'];
                }
                $cargo_action            = is_array( $row['cargo_action'] ?? null ) ? $row['cargo_action'] : [];
                $show_cargo_countdown    = 'processing' === $order_status;
                $cargo_countdown_total   = max( 1, (int) ( $cargo_action['threshold_hours'] ?? 24 ) ) * HOUR_IN_SECONDS;
                $cargo_countdown_start   = max( 0, (int) ( $cargo_action['sort_ts'] ?? 0 ) );
                $cargo_countdown_elapsed = $cargo_countdown_start > 0 ? max( 0, time() - $cargo_countdown_start ) : 0;
                $cargo_countdown_left    = max( 0, $cargo_countdown_total - $cargo_countdown_elapsed );
                $cargo_countdown_progress = $cargo_countdown_total > 0
                    ? min( 100, max( 0, round( ( $cargo_countdown_elapsed / $cargo_countdown_total ) * 100, 1 ) ) )
                    : 0;
                $cargo_countdown_fill_class = 'cdl-record-progress-state__fill cdl-cargo-action-state__fill' . ( $cargo_countdown_left <= 0 ? ' is-overdue' : '' );
                $cargo_countdown_hint = $cargo_countdown_left <= 0
                    ? __( 'Not shipped yet', 'codela-commerce-toolkit' )
                    : __( 'Shipping window', 'codela-commerce-toolkit' );
                $is_unread = ! empty( $row['cargo_action_needs_action'] );
                ?>
                <div class="cdl-record-row cdl-order-row cdl-cargo-row<?php echo esc_attr( $is_unread ? ' is-unread' : '' ); ?>" data-id="<?php echo esc_attr( $order_id ); ?>">
                    <div class="cdl-record-main cdl-cargo-record-main">
                        <?php echo wp_kses_post( codela_record_avatar_html( (string) ( $row['name'] ?? '' ), $order_id, 'truck', 'is-' . $status_class ) ); ?>
                        <span class="cdl-record-name"><?php echo esc_html( (string) ( $row['name'] ?? '-' ) ); ?></span>
                        <span class="cdl-record-separator" aria-hidden="true"></span>
                        <span class="cdl-record-subject cdl-record-subject--linked cdl-cargo-subject">
                            <?php if ( '' !== $order_edit_url ) : ?>
                                <a href="<?php echo esc_url( $order_edit_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-order-link"><?php echo esc_html( $order_label ); ?></a>
                            <?php else : ?>
                                <span class="cdl-record-order-link"><?php echo esc_html( $order_label ); ?></span>
                            <?php endif; ?>
                            <?php if ( $can_manage_cargo_info ) : ?>
                                <span class="cdl-record-subject-separator" aria-hidden="true">-</span>
                                <?php if ( $has_cargo_info ) : ?>
                                    <span class="cdl-cargo-info-pair" id="cdl-selected-carrier-text-<?php echo esc_attr( $order_id ); ?>">
                                        <button type="button" class="cdl-cargo-info-trigger has-info" data-cdl-cargo-carrier-trigger data-modal="<?php echo esc_attr( $carrier_modal_id ); ?>" aria-haspopup="dialog" aria-expanded="false">
                                            <span class="cdl-cargo-info-carrier"><?php echo esc_html( $selected_carrier_label ); ?></span>
                                        </button>
                                        <button type="button" class="cdl-cargo-tracking-copy" data-cdl-cargo-tracking-copy data-tracking="<?php echo esc_attr( $tracking_no ); ?>" title="<?php esc_attr_e( 'Copy tracking number', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Copy tracking number', 'codela-commerce-toolkit' ); ?>">
                                            <span class="cdl-cargo-info-tracking">(<?php echo esc_html( $tracking_no ); ?>)</span>
                                            <span class="cdl-cargo-copy-hint" aria-hidden="true">
                                                <?php echo wp_kses_post( codela_render_icon( 'clipboard' ) ); ?>
                                                <span><?php esc_html_e( 'Copy', 'codela-commerce-toolkit' ); ?></span>
                                            </span>
                                        </button>
                                    </span>
                                <?php else : ?>
                                    <button type="button" class="cdl-cargo-info-trigger is-missing" data-cdl-cargo-carrier-trigger data-modal="<?php echo esc_attr( $carrier_modal_id ); ?>" aria-haspopup="dialog" aria-expanded="false">
                                        <span class="cdl-cargo-info-trigger__label" id="cdl-selected-carrier-text-<?php echo esc_attr( $order_id ); ?>">
                                            <?php echo esc_html( $cargo_info_state_label ); ?>
                                        </span>
                                    </button>
                                <?php endif; ?>
                            <?php elseif ( '' !== $cargo_subject_context_label ) : ?>
                                <span class="cdl-record-subject-separator" aria-hidden="true">-</span>
                                <span class="cdl-record-subject-text cdl-cargo-info-static<?php echo esc_attr( $has_cargo_info ? ' has-info' : ' is-muted' ); ?>">
                                    <?php if ( $has_cargo_info ) : ?>
                                        <span class="cdl-cargo-info-pair">
                                            <span class="cdl-cargo-info-carrier"><?php echo esc_html( $selected_carrier_label ); ?></span>
                                            <button type="button" class="cdl-cargo-tracking-copy" data-cdl-cargo-tracking-copy data-tracking="<?php echo esc_attr( $tracking_no ); ?>" title="<?php esc_attr_e( 'Copy tracking number', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Copy tracking number', 'codela-commerce-toolkit' ); ?>">
                                                <span class="cdl-cargo-info-tracking">(<?php echo esc_html( $tracking_no ); ?>)</span>
                                                <span class="cdl-cargo-copy-hint" aria-hidden="true">
                                                    <?php echo wp_kses_post( codela_render_icon( 'clipboard' ) ); ?>
                                                    <span><?php esc_html_e( 'Copy', 'codela-commerce-toolkit' ); ?></span>
                                                </span>
                                            </button>
                                        </span>
                                    <?php else : ?>
                                        <?php echo esc_html( $cargo_subject_context_label ); ?>
                                    <?php endif; ?>
                                </span>
                            <?php endif; ?>
                        </span>
                        <?php if ( $show_cargo_countdown ) : ?>
                            <span class="cdl-record-progress-state cdl-cargo-action-state"
                                  data-cdl-cargo-countdown
                                  data-remaining="<?php echo esc_attr( $cargo_countdown_left ); ?>"
                                  data-total="<?php echo esc_attr( $cargo_countdown_total ); ?>">
                                <span class="cdl-record-progress-state__top cdl-cargo-action-state__top">
                                    <span class="cdl-record-progress-state__lead cdl-cargo-action-state__lead">
                                        <span class="cdl-record-progress-state__count cdl-cargo-action-state__count"><?php esc_html_e( 'Cargo', 'codela-commerce-toolkit' ); ?></span>
                                    </span>
                                    <span class="cdl-record-progress-state__time cdl-cargo-action-state__time<?php echo esc_attr( $cargo_countdown_left <= 0 ? ' is-ready' : '' ); ?>" data-cdl-cargo-time><?php echo esc_html( $cdl_cargo_countdown_label( $cargo_countdown_left ) ); ?></span>
                                </span>
                                <span class="cdl-record-progress-state__bar cdl-cargo-action-state__bar" aria-hidden="true">
                                    <span class="<?php echo esc_attr( $cargo_countdown_fill_class ); ?>" style="--cdl-cargo-progress:<?php echo esc_attr( (string) $cargo_countdown_progress ); ?>%;"></span>
                                </span>
                                <span class="cdl-record-progress-state__hint cdl-cargo-action-state__hint" data-cdl-cargo-hint><?php echo esc_html( $cargo_countdown_hint ); ?></span>
                            </span>
                        <?php endif; ?>
                        <span class="cdl-record-meta">
                            <span class="cdl-record-tag is-<?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $cargo_status_label ); ?></span>
                            <span class="cdl-record-time"><?php echo esc_html( $date_label ); ?></span>
                        </span>
                    </div>
                    <div class="cdl-record-actions">
                        <?php if ( '' !== $order_edit_url ) : ?>
                            <a href="<?php echo esc_url( $order_edit_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-icon-btn" title="<?php esc_attr_e( 'Open Order', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Open Order', 'codela-commerce-toolkit' ); ?>">
                                <?php echo wp_kses_post( codela_render_icon( 'external-link' ) ); ?>
                            </a>
                        <?php endif; ?>
                        <?php if ( $track_url ) : ?>
                            <a href="<?php echo esc_url( $track_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-icon-btn" title="<?php esc_attr_e( 'Open tracking page', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Open tracking page', 'codela-commerce-toolkit' ); ?>">
                                <?php echo wp_kses( $icon_link, $codela_cargo_svg_allowed ); ?>
                            </a>
                        <?php endif; ?>
                    </div>

                    <?php if ( $can_manage_cargo_info ) : ?>
                    <div id="<?php echo esc_attr( $carrier_modal_id ); ?>" class="cdl-modal-overlay cdl-cargo-carrier-modal" data-cdl-cargo-carrier-modal data-picker="<?php echo esc_attr( $order_id ); ?>">
                        <div class="cdl-modal-card" style="max-width: 480px;" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Shipment Info', 'codela-commerce-toolkit' ); ?>">
                            <div class="cdl-modal-header" style="border-bottom: none; padding-bottom: 0;">
                                <div class="cdl-modal-title-group" style="flex-direction: column; align-items: flex-start; gap: 4px;">
                                    <h3 style="font-size: 20px; font-weight: 700; color: #0f172a; margin: 0;"><?php esc_html_e( 'Shipment Info', 'codela-commerce-toolkit' ); ?></h3>
                                </div>
                                <button type="button" class="cdl-modal-close cdl-cargo-carrier-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                </button>
                            </div>

                            <div class="cdl-modal-body">
                                <div class="cdl-region-options-grid">
                                    <?php foreach ( $carriers as $k => $c ) : ?>
                                        <?php
                                        $carrier_key   = sanitize_key( (string) $k );
                                        $carrier_label = (string) ( $c['label'] ?? ucwords( str_replace( [ '-', '_' ], ' ', $carrier_key ) ) );
                                        $active = $selected_carrier === $carrier_key;
                                        ?>
                                        <label class="cdl-region-option cdl-cargo-carrier-option <?php echo esc_attr( $active ? 'is-active' : '' ); ?>">
                                            <input type="radio"
                                                   name="cargo_carrier_modal_<?php echo esc_attr( $order_id ); ?>"
                                                   value="<?php echo esc_attr( $carrier_key ); ?>"
                                                   <?php checked( $active ); ?>
                                                   data-title="<?php echo esc_attr( $carrier_label ); ?>">

                                            <div class="cdl-region-option-content">
                                                <div class="cdl-region-text">
                                                    <strong><?php echo esc_html( $carrier_label ); ?></strong>
                                                </div>
                                            </div>

                                            <div class="cdl-region-check">
                                                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <div class="cdl-cargo-modal-fields">
                                    <input type="hidden" id="cdl-inline-carrier-<?php echo esc_attr( $order_id ); ?>" class="cdl-inline-carrier" value="<?php echo esc_attr( $selected_carrier ); ?>">
                                    <label class="cdl-cargo-modal-field" for="cdl-inline-tracking-<?php echo esc_attr( $order_id ); ?>">
                                        <span><?php esc_html_e( 'Tracking No', 'codela-commerce-toolkit' ); ?></span>
                                        <input type="text" id="cdl-inline-tracking-<?php echo esc_attr( $order_id ); ?>" class="cdl-inline-tracking" value="<?php echo esc_attr( $tracking_no ); ?>" placeholder="<?php esc_attr_e( 'Tracking Number (e.g. 91234567890)', 'codela-commerce-toolkit' ); ?>">
                                    </label>
                                </div>
                                <div class="cdl-cargo-modal-actions">
                                    <?php if ( $track_url ) : ?>
                                        <a href="<?php echo esc_url( $track_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-btn-secondary" title="<?php esc_attr_e( 'Open Tracking Link', 'codela-commerce-toolkit' ); ?>">
                                            <?php echo wp_kses( $icon_link, $codela_cargo_svg_allowed ); ?>
                                            <span><?php esc_html_e( 'Open Tracking Link', 'codela-commerce-toolkit' ); ?></span>
                                        </a>
                                    <?php endif; ?>
                                    <button type="button" class="codela-btn cdl-save-btn" data-id="<?php echo esc_attr( $order_id ); ?>" data-icon-save="<?php echo esc_attr( $icon_save ); ?>" aria-label="<?php esc_attr_e( 'Save Shipment', 'codela-commerce-toolkit' ); ?>">
                                        <?php echo wp_kses( $icon_save, $codela_cargo_svg_allowed ); ?>
                                        <span><?php esc_html_e( 'Save Shipment', 'codela-commerce-toolkit' ); ?></span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<?php codela_render_pagination( $paged, $cargo_total_pages, $cargo_base_url ); ?>

<div id="cdl-toast" class="cdl-toast cdl-toast--admin cdl-toast-hide" role="status" aria-live="polite" style="display:none;"></div>
</div><!-- /.codela-wrap -->

<?php codela_enqueue_inline_script( 'codela-cargo-carrier-modal', codela_capture_output( function() use ( $cargo_ajax_nonce ) { ?>(function(){
    var cargoAjaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
    var cargoNonce = <?php echo wp_json_encode( $cargo_ajax_nonce ); ?>;
    var messages = {
        saving: <?php echo wp_json_encode( __( 'Saving...', 'codela-commerce-toolkit' ) ); ?>,
        saved: <?php echo wp_json_encode( __( 'Saved successfully.', 'codela-commerce-toolkit' ) ); ?>,
        selectCarrier: <?php echo wp_json_encode( __( 'Please select a shipping carrier.', 'codela-commerce-toolkit' ) ); ?>,
        requiredInfo: <?php echo wp_json_encode( __( 'Carrier and tracking number are required.', 'codela-commerce-toolkit' ) ); ?>,
        couldNotSave: <?php echo wp_json_encode( __( 'Could not be saved.', 'codela-commerce-toolkit' ) ); ?>,
        connectionError: <?php echo wp_json_encode( __( 'Connection error.', 'codela-commerce-toolkit' ) ); ?>,
        copiedTracking: <?php echo wp_json_encode( __( 'Tracking number copied.', 'codela-commerce-toolkit' ) ); ?>,
        couldNotCopy: <?php echo wp_json_encode( __( 'Could not copy.', 'codela-commerce-toolkit' ) ); ?>,
        shippingWindow: <?php echo wp_json_encode( __( 'Shipping window', 'codela-commerce-toolkit' ) ); ?>,
        notShippedYet: <?php echo wp_json_encode( __( 'Not shipped yet', 'codela-commerce-toolkit' ) ); ?>,
        hourUnit: <?php echo wp_json_encode( _x( 'h', 'abbreviated hour unit in countdown timer', 'codela-commerce-toolkit' ) ); ?>,
        minuteUnit: <?php echo wp_json_encode( _x( 'm', 'abbreviated minute unit in countdown timer', 'codela-commerce-toolkit' ) ); ?>
    };
    if (window.codelaCargoManageBound) {
        return;
    }
    window.codelaCargoManageBound = true;

    function showToast(message, isError) {
        if (typeof window.toast === 'function') {
            window.toast(message, isError);
            return;
        }

        var toast = document.getElementById('cdl-toast');
        if (!toast) {
            window.alert(message);
            return;
        }

        toast.textContent = message;
        toast.style.display = 'block';
        toast.classList.toggle('cdl-toast-error', !!isError);
        toast.classList.remove('cdl-toast-hide');
        setTimeout(function(){
            toast.classList.add('cdl-toast-hide');
            setTimeout(function(){ toast.style.display = 'none'; }, 450);
        }, 2500);
    }

    function copyTextToClipboard(text) {
        text = String(text || '');
        if (!text) {
            return Promise.reject(new Error('empty'));
        }

        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            return navigator.clipboard.writeText(text);
        }

        return new Promise(function(resolve, reject){
            var textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.setAttribute('readonly', 'readonly');
            textarea.style.position = 'fixed';
            textarea.style.top = '-9999px';
            textarea.style.left = '-9999px';
            document.body.appendChild(textarea);
            textarea.select();
            try {
                if (document.execCommand('copy')) {
                    resolve();
                } else {
                    reject(new Error('copy'));
                }
            } catch (error) {
                reject(error);
            } finally {
                document.body.removeChild(textarea);
            }
        });
    }

    function findTrigger(modalId) {
        var triggers = document.querySelectorAll('[data-cdl-cargo-carrier-trigger]');
        for (var i = 0; i < triggers.length; i++) {
            if (triggers[i].getAttribute('data-modal') === modalId) {
                return triggers[i];
            }
        }
        return null;
    }

    function dispatchChange(input) {
        if (!input) {
            return;
        }
        if (typeof Event === 'function') {
            input.dispatchEvent(new Event('change', { bubbles: true }));
            return;
        }
        var event = document.createEvent('HTMLEvents');
        event.initEvent('change', true, false);
        input.dispatchEvent(event);
    }

    function formatCargoRemaining(seconds) {
        seconds = Math.max(0, parseInt(seconds, 10) || 0);
        if (seconds <= 0) {
            return '!';
        }
        var hours = Math.floor(seconds / 3600);
        var minutes = Math.floor((seconds % 3600) / 60);
        if (hours > 0) {
            return hours + messages.hourUnit + ' ' + String(minutes).padStart(2, '0') + messages.minuteUnit;
        }
        return Math.max(1, Math.ceil(seconds / 60)) + messages.minuteUnit;
    }

    function renderCargoCountdown(box) {
        var fill = box.querySelector('.cdl-cargo-action-state__fill');
        var time = box.querySelector('[data-cdl-cargo-time]');
        var hint = box.querySelector('[data-cdl-cargo-hint]');
        if (!fill || !time) {
            return;
        }
        var remaining = Math.max(0, parseInt(box.getAttribute('data-remaining'), 10) || 0);
        var total = Math.max(1, parseInt(box.getAttribute('data-total'), 10) || 1);
        var progress = Math.min(100, Math.max(0, ((total - remaining) / total) * 100));
        fill.style.setProperty('--cdl-cargo-progress', progress + '%');
        time.textContent = formatCargoRemaining(remaining);
        time.classList.toggle('is-ready', remaining <= 0);
        fill.classList.toggle('is-overdue', remaining <= 0);
        if (hint) {
            hint.textContent = remaining <= 0 ? messages.notShippedYet : messages.shippingWindow;
        }
        if (remaining <= 0) {
            var row = box.closest('.cdl-record-row');
            if (row) {
                row.classList.add('is-unread');
            }
        }
    }

    function tickCargoCountdowns(decrement) {
        document.querySelectorAll('[data-cdl-cargo-countdown]').forEach(function(box) {
            var remaining = Math.max(0, parseInt(box.getAttribute('data-remaining'), 10) || 0);
            if (decrement && remaining > 0) {
                box.setAttribute('data-remaining', Math.max(0, remaining - 60));
            }
            renderCargoCountdown(box);
        });
    }

    function closeModal(modal) {
        if (!modal) {
            return;
        }
        modal.classList.remove('is-open');
        var trigger = findTrigger(modal.id);
        if (trigger) {
            trigger.setAttribute('aria-expanded', 'false');
        }
        setTimeout(function(){
            if (!modal.classList.contains('is-open')) {
                modal.style.display = 'none';
            }
        }, 250);
    }

    function openModal(trigger) {
        var modalId = trigger.getAttribute('data-modal');
        var modal = modalId ? document.getElementById(modalId) : null;
        if (!modal) {
            return;
        }
        if (modal.parentNode !== document.body) {
            document.body.appendChild(modal);
        }
        trigger.setAttribute('aria-expanded', 'true');
        modal.style.display = 'flex';
        void modal.offsetWidth;
        modal.classList.add('is-open');
    }

    document.querySelectorAll('[data-cdl-cargo-carrier-modal]').forEach(function(modal){
        if (modal.parentNode !== document.body) {
            document.body.appendChild(modal);
        }
    });

    document.addEventListener('click', function(event){
        var modal = event.target.closest('[data-cdl-cargo-carrier-modal]');
        if (modal && (event.target === modal || event.target.closest('.cdl-cargo-carrier-close'))) {
            closeModal(modal);
        }
    });

    document.addEventListener('change', function(event){
        var radio = event.target.closest('.cdl-cargo-carrier-option input[type="radio"]');
        if (!radio || !radio.checked) {
            return;
        }

        var modal = radio.closest('[data-cdl-cargo-carrier-modal]');
        if (!modal) {
            return;
        }

        modal.querySelectorAll('.cdl-cargo-carrier-option').forEach(function(option){
            option.classList.remove('is-active');
        });

        var option = radio.closest('.cdl-cargo-carrier-option');
        if (option) {
            option.classList.add('is-active');
        }

        var pickerId = modal.getAttribute('data-picker');
        var hiddenInput = document.getElementById('cdl-inline-carrier-' + pickerId);

        if (hiddenInput) {
            hiddenInput.value = radio.value;
            dispatchChange(hiddenInput);
        }
    });

    document.addEventListener('click', function(event){
        var copyButton = event.target.closest('[data-cdl-cargo-tracking-copy]');
        if (!copyButton) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        if (typeof event.stopImmediatePropagation === 'function') {
            event.stopImmediatePropagation();
        }

        copyTextToClipboard(copyButton.getAttribute('data-tracking') || '')
            .then(function(){
                copyButton.classList.add('is-copied');
                showToast(messages.copiedTracking, false);
                setTimeout(function(){
                    copyButton.classList.remove('is-copied');
                }, 1200);
            })
            .catch(function(){
                showToast(messages.couldNotCopy, true);
            });
    });

    document.addEventListener('click', function(event){
        if (event.target.closest('[data-cdl-cargo-tracking-copy]')) {
            return;
        }
        var trigger = event.target.closest('[data-cdl-cargo-carrier-trigger]');
        if (!trigger) {
            return;
        }
        event.preventDefault();
        openModal(trigger);
    });

    document.addEventListener('keydown', function(event){
        if (event.key !== 'Escape') {
            return;
        }
        document.querySelectorAll('[data-cdl-cargo-carrier-modal].is-open').forEach(closeModal);
    });

    tickCargoCountdowns(false);
    window.setInterval(function(){
        tickCargoCountdowns(true);
    }, 60000);

    document.addEventListener('click', function(event){
        var button = event.target.closest('.cdl-save-btn');
        if (!button) {
            return;
        }

        event.preventDefault();
        var modal = button.closest('[data-cdl-cargo-carrier-modal]');
        var orderId = button.getAttribute('data-id') || '';
        var row = orderId ? document.querySelector('.cdl-order-row[data-id="' + orderId + '"]') : button.closest('.cdl-order-row');
        if (!row && !modal) {
            return;
        }

        if (!orderId && row) {
            orderId = row.getAttribute('data-id') || '';
        }

        var carrierInput = modal ? modal.querySelector('.cdl-inline-carrier') : row.querySelector('.cdl-inline-carrier');
        var trackingInput = modal ? modal.querySelector('.cdl-inline-tracking') : row.querySelector('.cdl-inline-tracking');
        var carrier = carrierInput ? carrierInput.value : '';
        var tracking = trackingInput ? trackingInput.value.trim() : '';

        if (!carrier || !tracking) {
            showToast(messages.requiredInfo || messages.selectCarrier, true);
            return;
        }

        var originalHtml = button.innerHTML;
        button.disabled = true;
        button.classList.add('cdl-saving');
        button.setAttribute('aria-label', messages.saving);
        button.textContent = '...';

        var formData = new FormData();
        formData.append('action', 'codela_cargo_save_inline');
        formData.append('nonce', cargoNonce);
        formData.append('order_id', orderId);
        formData.append('carrier', carrier);
        formData.append('tracking', tracking);
        formData.append('notify', '0');

        fetch(cargoAjaxUrl, { method: 'POST', body: formData })
            .then(function(response){ return response.json(); })
            .then(function(response){
                if (!response || !response.success) {
                    var errorMessage = response && response.data ? response.data : messages.couldNotSave;
                    if (typeof errorMessage !== 'string') {
                        errorMessage = messages.couldNotSave;
                    }
                    showToast(errorMessage, true);
                    return;
                }

                showToast(messages.saved, false);
                if (modal) {
                    closeModal(modal);
                }
                setTimeout(function(){
                    window.location.reload();
                }, 650);
            })
            .catch(function(){
                showToast(messages.connectionError, true);
            })
            .finally(function(){
                if (document.documentElement.contains(button)) {
                    button.disabled = false;
                    button.classList.remove('cdl-saving');
                    button.setAttribute('aria-label', <?php echo wp_json_encode( __( 'Save Shipment', 'codela-commerce-toolkit' ) ); ?>);
                    button.innerHTML = originalHtml;
                }
            });
    });
})();<?php } ), []  ); ?>
