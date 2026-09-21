<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) ); }
check_admin_referer( 'codela_payment_reminder_manage_view' );
$payment_reminder_view_nonce_valid = true;
$base_args = [
    'page'     => 'codela-commerce-toolkit',
    'view'     => 'brain',
    'tab'      => 'payment-reminder',
    '_wpnonce' => wp_create_nonce( 'codela_payment_reminder_manage_view' ),
];
$base_url   = add_query_arg( $base_args, admin_url( 'admin.php' ) );
$skip_nonce = wp_create_nonce( 'codela_pr_skip_order' );
$ajax_url   = admin_url( 'admin-ajax.php' );

$ran    = $payment_reminder_view_nonce_valid && ! empty( sanitize_text_field( wp_unslash( $_GET['ran'] ?? '' ) ) );
$sent   = $payment_reminder_view_nonce_valid ? absint( wp_unslash( $_GET['sent'] ?? 0 ) ) : 0;
$queued = $payment_reminder_view_nonce_valid && ! empty( sanitize_text_field( wp_unslash( $_GET['queued'] ?? '' ) ) );

$initial_pr_filter = $payment_reminder_view_nonce_valid && isset( $_GET['wpc_filter'] ) ? sanitize_key( wp_unslash( $_GET['wpc_filter'] ) ) : 'all';
if ( ! in_array( $initial_pr_filter, [ 'all', 'sent', 'waiting' ], true ) ) {
    $initial_pr_filter = 'all';
}
$pr_search   = $payment_reminder_view_nonce_valid && isset( $_GET['pr_search'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['pr_search'] ) ) ) : '';
$paged       = $payment_reminder_view_nonce_valid ? max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ) : 1;
$per_page    = 10;
$pr_base_url = add_query_arg( array_filter( [
    'page'       => 'codela-commerce-toolkit',
    'view'       => 'brain',
    'tab'        => 'payment-reminder',
    'wpc_filter' => $initial_pr_filter,
    '_wpnonce'   => wp_create_nonce( 'codela_payment_reminder_manage_view' ),
] ), admin_url( 'admin.php' ) );
if ( '' !== $pr_search ) {
    $pr_base_url = add_query_arg( 'pr_search', $pr_search, $pr_base_url );
}
$pr_route_args = [
    'page' => 'codela-commerce-toolkit',
    'view' => 'brain',
    'tab'  => 'payment-reminder',
    '_wpnonce' => wp_create_nonce( 'codela_payment_reminder_manage_view' ),
];
$pr_route_url = add_query_arg( $pr_route_args, admin_url( 'admin.php' ) );
$pr_return_args = array_merge( $pr_route_args, [ 'wpc_filter' => $initial_pr_filter ] );
if ( '' !== $pr_search ) {
    $pr_return_args['pr_search'] = $pr_search;
}
if ( $paged > 1 ) {
    $pr_return_args['paged'] = $paged;
}
$pr_return_url = add_query_arg( $pr_return_args, admin_url( 'admin.php' ) );

$settings = [];
if ( function_exists( 'codela_suite' ) ) {
    $module = codela_suite()->get_module( 'payment-reminder' );
    if ( $module && method_exists( $module, 'get_settings' ) ) {
        $settings = $module->get_settings();
    }
}
if ( ! is_array( $settings ) ) {
    $settings = [];
}
$reminders     = array_values( array_filter( (array) ( $settings['reminders'] ?? [] ), 'is_array' ) );
$max_reminders = max( 1, (int) ( $settings['max_reminders'] ?? 3 ) );
// Cap denominator at actual configured step count (avoids "1/3 Done" when only 1 step exists).
$max_reminders = max( 1, min( $max_reminders, count( $reminders ) ) );

$format_payment_reminder_time = static function ( $timestamp ) {
    $timestamp = (int) $timestamp;
    if ( $timestamp <= 0 ) {
        return '';
    }
    return function_exists( 'wp_date' )
        ? wp_date( 'd.m.Y H:i', $timestamp, wp_timezone() )
        : date_i18n( 'd.m.Y H:i', $timestamp );
};

$all_pending = [];
if ( function_exists( 'wc_get_orders' ) ) {
    $orders = wc_get_orders([
        'status'  => [ 'on-hold', 'pending', 'failed' ],
        'limit'   => -1,
        'orderby' => 'date',
        'order'   => 'DESC',
    ]);
    foreach ( $orders as $o ) {
        if ( $o->get_meta( '_codela_pr_skip' ) ) {
            continue;
        }
        $sent_count  = (int) $o->get_meta( '_codela_pr_sent_count' );
        $last_sent   = (int) $o->get_meta( '_codela_pr_last_sent' );
        $step        = $sent_count < $max_reminders ? ( $reminders[ $sent_count ] ?? null ) : null;
        $created_ts  = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0;
        $target_ts   = is_array( $step ) && $created_ts > 0 ? $created_ts + ( max( 0, (int) ( $step['hours'] ?? 0 ) ) * HOUR_IN_SECONDS ) : 0;
        if ( $target_ts > 0 && $sent_count > 0 && $last_sent > 0 ) {
            $previous_step = $reminders[ $sent_count - 1 ] ?? [];
            $gap_hours     = max( 1, (int) ( $step['hours'] ?? 0 ) - (int) ( $previous_step['hours'] ?? 0 ) );
            $target_ts     = max( $target_ts, $last_sent + ( $gap_hours * HOUR_IN_SECONDS ) );
        }
        $is_due          = $target_ts > 0 && time() >= $target_ts && $last_sent < $target_ts;
        $is_complete     = $sent_count >= $max_reminders || ( $sent_count > 0 && empty( $step ) );
        $overdue_seconds = $is_due ? max( 0, time() - $target_ts ) : 0;

        // ── Countdown window for progress bar ───────────────────────────
        if ( $sent_count === 0 && is_array( $step ) ) {
            $pr_countdown_start = $created_ts;
            $pr_countdown_total = max( 1, (int) ( $step['hours'] ?? 0 ) ) * HOUR_IN_SECONDS;
        } elseif ( $sent_count > 0 && is_array( $step ) && $last_sent > 0 ) {
            $prev_s             = $reminders[ $sent_count - 1 ] ?? [];
            $gap_h              = max( 1, (int) ( $step['hours'] ?? 0 ) - (int) ( $prev_s['hours'] ?? 0 ) );
            $pr_countdown_start = $last_sent;
            $pr_countdown_total = $gap_h * HOUR_IN_SECONDS;
        } else {
            $pr_countdown_start = $created_ts;
            $pr_countdown_total = HOUR_IN_SECONDS;
        }

        $all_pending[] = [
            'id'              => $o->get_id(),
            'number'          => $o->get_order_number(),
            'name'            => function_exists( 'codela_get_order_customer_display_name' ) ? codela_get_order_customer_display_name( $o ) : trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ),
            'email'           => $o->get_billing_email(),
            'total'           => wp_strip_all_tags( (string) $o->get_formatted_order_total() ),
            'date'            => $o->get_date_created() ? $o->get_date_created()->date_i18n( 'd.m.Y H:i' ) : '',
            'date_ts'         => $created_ts,
            'sent'            => $sent_count,
            'last_sent'       => $format_payment_reminder_time( $last_sent ),
            'last_sent_ts'    => $last_sent,
            'next_label'      => is_array( $step ) ? (string) ( $step['label'] ?? '' ) : '',
            'next_time'       => $format_payment_reminder_time( $target_ts ),
            'overdue_by'      => $overdue_seconds > 0 ? human_time_diff( time() - $overdue_seconds, time() ) : '',
            'is_due'          => $is_due,
            'is_complete'     => $is_complete,
            'status_key'      => $o->get_status(),
            'status'          => function_exists( 'codela_get_wc_order_status_name_safe' ) ? codela_get_wc_order_status_name_safe( $o->get_status() ) : $o->get_status(),
            'countdown_start' => $pr_countdown_start,
            'countdown_total' => $pr_countdown_total,
            'delivery_states' => [],
        ];
    }
}

$delivery_by_order       = [];
$stat_delivery_sent      = 0;
$stat_delivery_converted = 0;
$delivery_table_exists   = false;
$delivery_table          = '';
global $wpdb;
if ( isset( $wpdb ) ) {
    $delivery_table = esc_sql( preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix ) . 'codela_pr_deliveries' );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $delivery_table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $delivery_table ) ) === $delivery_table;
}

if ( ! empty( $all_pending ) && $delivery_table_exists ) {
    $order_ids = array_values( array_unique( array_map( 'absint', wp_list_pluck( $all_pending, 'id' ) ) ) );
    if ( ! empty( $order_ids ) ) {
        $placeholders = implode( ',', array_fill( 0, count( $order_ids ), '%d' ) );
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT order_id, step_index, channel, status, scheduled_at, sent_at, converted_at, last_error FROM `{$delivery_table}` WHERE order_id IN ({$placeholders}) ORDER BY step_index DESC, id DESC",
                $order_ids
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        foreach ( $rows as $row ) {
            $order_id = absint( $row['order_id'] ?? 0 );
            $channel  = sanitize_key( (string) ( $row['channel'] ?? '' ) );
            if ( $order_id <= 0 || '' === $channel || isset( $delivery_by_order[ $order_id ][ $channel ] ) ) {
                continue;
            }
            $delivery_by_order[ $order_id ][ $channel ] = [
                'step'      => absint( $row['step_index'] ?? 0 ),
                'status'    => sanitize_key( (string) ( $row['status'] ?? '' ) ),
                'converted' => ! empty( $row['converted_at'] ),
                'error'     => (string) ( $row['last_error'] ?? '' ),
            ];
        }
    }

    foreach ( $all_pending as &$pending_row ) {
        $pending_row['delivery_states'] = $delivery_by_order[ absint( $pending_row['id'] ) ] ?? [];
    }
    unset( $pending_row );
}

if ( isset( $wpdb ) && ! empty( $delivery_table_exists ) ) {
    $cutoff = gmdate( 'Y-m-d H:i:s', time() - ( 30 * DAY_IN_SECONDS ) );
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    $stat_delivery_sent = (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(DISTINCT order_id) FROM `{$delivery_table}` WHERE sent_at >= %s AND status IN ('sent','queued','deduplicated')",
            $cutoff
        )
    );
    $stat_delivery_converted = (int) $wpdb->get_var(
        $wpdb->prepare(
            "SELECT COUNT(DISTINCT order_id) FROM `{$delivery_table}` WHERE converted_at IS NOT NULL AND sent_at >= %s",
            $cutoff
        )
    );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
}

$stat_total   = count( $all_pending );
$stat_sent    = 0;
$stat_waiting = 0;
foreach ( $all_pending as $po ) {
    if ( $po['sent'] > 0 ) { $stat_sent++; } else { $stat_waiting++; }
}

$pr_search_matches = static function( array $row ) use ( $pr_search ): bool {
    if ( '' === $pr_search ) {
        return true;
    }

    $haystack = implode(
        ' ',
        [
            (string) ( $row['id'] ?? '' ),
            (string) ( $row['number'] ?? '' ),
            (string) ( $row['name'] ?? '' ),
            (string) ( $row['email'] ?? '' ),
            (string) ( $row['total'] ?? '' ),
            (string) ( $row['status'] ?? '' ),
            (string) ( $row['next_label'] ?? '' ),
        ]
    );

    $haystack = function_exists( 'remove_accents' ) ? remove_accents( $haystack ) : $haystack;
    $needle   = function_exists( 'remove_accents' ) ? remove_accents( $pr_search ) : $pr_search;
    $haystack = function_exists( 'mb_strtolower' ) ? mb_strtolower( $haystack, 'UTF-8' ) : strtolower( $haystack );
    $needle   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $needle, 'UTF-8' ) : strtolower( $needle );

    return false !== strpos( $haystack, $needle );
};

$filtered_pending = match( $initial_pr_filter ) {
    'sent'    => array_values( array_filter( $all_pending, fn( $p ) => $p['sent'] > 0 ) ),
    'waiting' => array_values( array_filter( $all_pending, fn( $p ) => $p['sent'] === 0 ) ),
    default   => $all_pending,
};
if ( '' !== $pr_search ) {
    $filtered_pending = array_values( array_filter( $filtered_pending, $pr_search_matches ) );
}
$pr_total_pages = max( 1, (int) ceil( count( $filtered_pending ) / $per_page ) );
$pending_orders = array_slice( $filtered_pending, ( $paged - 1 ) * $per_page, $per_page );
$pr_now         = time();
?>
<div class="codela-wrap cdl-record-page">

    <?php if ( $ran ) : ?>
        <?php if ( $queued ) : ?>
            <?php codela_render_admin_toast( __( 'Scan queued.', 'codela-commerce-toolkit' ), __( 'Reminders are being processed in the background. Refresh in a few moments to see the results.', 'codela-commerce-toolkit' ), [ 'clean_params' => [ 'ran', 'sent', 'queued' ] ] ); ?>
        <?php else : ?>
            <?php codela_render_admin_toast( __( 'Scan completed.', 'codela-commerce-toolkit' ), sprintf( /* translators: %d: number of sent payment reminders. */ __( '%d reminders sent.', 'codela-commerce-toolkit' ), $sent ), [ 'clean_params' => [ 'ran', 'sent', 'queued' ] ] ); ?>
        <?php endif; ?>
    <?php endif; ?>

<?php
// Relative-time helper (matches cart-recovery "Sends" widget pattern).
$cdl_pr_relative_time = static function ( int $diff_seconds ) {
    $diff_seconds = max( 0, $diff_seconds );
    if ( $diff_seconds < 60 )    return sprintf( /* translators: %d: seconds */ __( '%ds ago', 'codela-commerce-toolkit' ), $diff_seconds );
    if ( $diff_seconds < 3600 )  return sprintf( /* translators: %d: minutes */ __( '%dm ago', 'codela-commerce-toolkit' ), (int) floor( $diff_seconds / 60 ) );
    if ( $diff_seconds < 86400 ) return sprintf( /* translators: %d: hours */ __( '%dh ago', 'codela-commerce-toolkit' ), (int) floor( $diff_seconds / 3600 ) );
    return sprintf( /* translators: %d: days */ __( '%dd ago', 'codela-commerce-toolkit' ), (int) floor( $diff_seconds / 86400 ) );
};
?>

    <?php
    $pr_record_filters = [
        'all'     => __( 'All', 'codela-commerce-toolkit' ),
        'waiting' => __( 'Pending', 'codela-commerce-toolkit' ),
        'sent'    => __( 'Sent', 'codela-commerce-toolkit' ),
    ];
    $pr_filter_counts = [
        'all'     => $stat_total,
        'waiting' => $stat_waiting,
        'sent'    => $stat_sent,
    ];
    ?>

    <div class="cdl-record-panel cdl-record-panel--payment-reminder cdl-record-panel--has-progress" data-cdl-record-panel="payment-reminder">
        <div class="cdl-record-filters">
            <div class="cdl-record-filter-tabs">
                <span class="cdl-record-filter-ind" aria-hidden="true"></span>
                <?php foreach ( $pr_record_filters as $filter_key => $filter_label ) : ?>
                    <?php
                    $filter_args = [ 'wpc_filter' => $filter_key ];
                    if ( '' !== $pr_search ) {
                        $filter_args['pr_search'] = $pr_search;
                    }
                    $filter_url   = add_query_arg( $filter_args, $pr_route_url );
                    $filter_count = (int) ( $pr_filter_counts[ $filter_key ] ?? 0 );
                    ?>
                    <a href="<?php echo esc_url( $filter_url ); ?>"
                       class="cdl-record-filter-tab<?php echo esc_attr( $initial_pr_filter === $filter_key ? ' is-active' : '' ); ?>"
                       <?php if ( $initial_pr_filter === $filter_key ) : ?>aria-current="page"<?php endif; ?>>
                        <span><?php echo esc_html( $filter_label ); ?></span>
                        <?php if ( $filter_count > 0 ) : ?>
                            <span class="cdl-record-filter-count"><?php echo esc_html( (string) $filter_count ); ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="cdl-record-filter-tools">
                <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="cdl-record-search">
                    <?php foreach ( $pr_route_args as $arg_key => $arg_value ) : ?>
                        <input type="hidden" name="<?php echo esc_attr( $arg_key ); ?>" value="<?php echo esc_attr( $arg_value ); ?>">
                    <?php endforeach; ?>
                    <input type="hidden" name="wpc_filter" value="<?php echo esc_attr( $initial_pr_filter ); ?>">
                    <span class="cdl-record-search-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
                    </span>
                    <input type="search" name="pr_search" value="<?php echo esc_attr( $pr_search ); ?>" placeholder="<?php esc_attr_e( 'Search', 'codela-commerce-toolkit' ); ?>">
                </form>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-record-tool-form">
                    <input type="hidden" name="action" value="codela_payment_reminder_run_now">
                    <input type="hidden" name="codela_return" value="<?php echo esc_url( $pr_return_url ); ?>">
                    <?php wp_nonce_field( 'codela_pr_run_now' ); ?>
                    <button type="submit"
                            class="cdl-record-tool-link"
                            title="<?php esc_attr_e( 'Run now', 'codela-commerce-toolkit' ); ?>"
                            aria-label="<?php esc_attr_e( 'Run now', 'codela-commerce-toolkit' ); ?>">
                        <?php echo wp_kses_post( codela_render_icon( 'refresh-cw' ) ); ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="cdl-record-list cdl-record-list--messages">
            <?php if ( empty( $pending_orders ) ) : ?>
                <div class="cdl-record-empty">
                    <div class="cdl-record-empty-visual" aria-hidden="true">
                        <?php echo wp_kses_post( codela_render_icon( 'bell' ) ); ?>
                    </div>
                    <div class="cdl-record-empty-title">
                        <?php esc_html_e( 'Queue empty', 'codela-commerce-toolkit' ); ?>
                    </div>
                    <div class="cdl-record-empty-text">
                        <?php echo esc_html( '' !== $pr_search ? __( 'Try a different search or clear the active filter.', 'codela-commerce-toolkit' ) : __( 'No pending or on-hold orders at this time.', 'codela-commerce-toolkit' ) ); ?>
                    </div>
                </div>
            <?php else : ?>
                <?php foreach ( $pending_orders as $po ) : ?>
                    <?php
                    $pr_channels  = array_keys( $po['delivery_states'] ?? [] );
                    $pr_elapsed   = $pr_now - (int) $po['countdown_start'];
                    $pr_total_sec = max( 1, (int) $po['countdown_total'] );
                    $pr_remaining = 0;
                    $pr_progress  = 0;
                    $pr_bar_class = 'cdl-record-progress-state__fill cdl-pr-send-state__fill';

                    if ( $po['is_complete'] || (int) $po['sent'] >= $max_reminders ) {
                        $pr_bar_class .= ' is-done';
                        $pr_progress   = 100;
                    } elseif ( $po['is_due'] ) {
                        $pr_progress = 100;
                    } else {
                        $pr_remaining = max( 0, $pr_total_sec - $pr_elapsed );
                        $pr_progress  = min( 100, max( 0, round( ( $pr_elapsed / $pr_total_sec ) * 100, 1 ) ) );
                    }

                    $pr_last_sent_ts  = (int) ( $po['last_sent_ts'] ?? 0 );
                    $pr_last_sent_ago = $pr_last_sent_ts > 0 ? $cdl_pr_relative_time( $pr_now - $pr_last_sent_ts ) : '';

                    if ( $po['is_complete'] || (int) $po['sent'] >= $max_reminders ) {
                        $pr_hint = $pr_last_sent_ago !== ''
                            ? sprintf( '%1$s - %2$s', __( 'All reminders sent', 'codela-commerce-toolkit' ), $pr_last_sent_ago )
                            : __( 'All reminders sent', 'codela-commerce-toolkit' );
                    } elseif ( (int) $po['sent'] > 0 ) {
                        $pr_hint = $pr_last_sent_ago !== ''
                            ? sprintf( /* translators: %s: relative time, e.g. "2h ago" */ __( 'Last sent %s', 'codela-commerce-toolkit' ), $pr_last_sent_ago )
                            : __( 'Reminder sent', 'codela-commerce-toolkit' );
                    } else {
                        $pr_hint = __( 'First reminder pending', 'codela-commerce-toolkit' );
                    }

                    $channel_short = [ 'email' => 'E', 'whatsapp' => 'W', 'sms' => 'S' ];
                    $channel_label = [
                        'email'    => __( 'Email', 'codela-commerce-toolkit' ),
                        'whatsapp' => __( 'WhatsApp', 'codela-commerce-toolkit' ),
                        'sms'      => __( 'SMS', 'codela-commerce-toolkit' ),
                    ];
                    $pr_row_state      = (int) $po['sent'] > 0 ? 'sent' : 'waiting';
                    $pr_subject_status = __( 'Pending', 'codela-commerce-toolkit' );
                    if ( $po['is_complete'] || (int) $po['sent'] >= $max_reminders ) {
                        $pr_subject_status = __( 'Completed', 'codela-commerce-toolkit' );
                    } elseif ( $po['is_due'] || $pr_remaining <= 0 ) {
                        $pr_subject_status = __( 'Ready', 'codela-commerce-toolkit' );
                    } elseif ( (int) $po['sent'] > 0 ) {
                        $pr_subject_status = __( 'Sent', 'codela-commerce-toolkit' );
                    }
                    $pr_order_label  = '#' . ltrim( (string) $po['number'], '#' );
                    $pr_status_key   = sanitize_html_class( sanitize_key( (string) ( $po['status_key'] ?? '' ) ) );
                    $pr_status_label = (string) ( $po['status'] ?? '' );
                    $pr_time_label = codela_record_time_label( (int) ( $po['date_ts'] ?? 0 ) );
                    if ( '-' === $pr_time_label && ! empty( $po['date'] ) ) {
                        $pr_time_label = (string) $po['date'];
                    }
                    $pr_order_url = get_edit_post_link( (int) $po['id'] );
                    ?>
                    <div class="cdl-record-row cdl-order-row cdl-pr-row<?php echo esc_attr( 'waiting' === $pr_row_state ? ' is-unread' : '' ); ?>" data-pr-status="<?php echo esc_attr( $pr_row_state ); ?>">
                        <div class="cdl-record-main cdl-pr-record-main">
                            <?php echo wp_kses_post( codela_record_avatar_html( (string) ( $po['name'] ?? '' ), (int) $po['id'], 'bell', '' !== $pr_status_key ? 'is-' . $pr_status_key : 'is-waiting' ) ); ?>
                            <span class="cdl-record-name"><?php echo esc_html( (string) ( $po['name'] ?: '-' ) ); ?></span>
                            <span class="cdl-record-separator" aria-hidden="true"></span>
                            <span class="cdl-record-subject cdl-record-subject--linked">
                                <?php if ( $pr_order_url ) : ?>
                                    <a href="<?php echo esc_url( $pr_order_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-order-link"><?php echo esc_html( $pr_order_label ); ?></a>
                                <?php else : ?>
                                    <span class="cdl-record-order-link"><?php echo esc_html( $pr_order_label ); ?></span>
                                <?php endif; ?>
                                <span class="cdl-record-subject-separator" aria-hidden="true">-</span>
                                <span class="cdl-record-subject-text"><?php echo esc_html( $pr_subject_status ); ?></span>
                            </span>
                            <span class="cdl-record-progress-state cdl-pr-send-state"
                                  data-cdl-pr-countdown
                                  data-order-id="<?php echo esc_attr( $po['id'] ); ?>"
                                  data-remaining="<?php echo esc_attr( $pr_remaining ); ?>"
                                  data-total="<?php echo esc_attr( $pr_total_sec ); ?>"
                                  data-send-count="<?php echo esc_attr( $po['sent'] ); ?>"
                                  data-max-sends="<?php echo esc_attr( $max_reminders ); ?>"
                                  data-is-complete="<?php echo esc_attr( $po['is_complete'] ? '1' : '0' ); ?>"
                                  data-is-due="<?php echo esc_attr( $po['is_due'] ? '1' : '0' ); ?>"
                                  data-last-sent-ts="<?php echo esc_attr( $po['last_sent_ts'] ); ?>">
                                <span class="cdl-record-progress-state__top cdl-pr-send-state__top">
                                    <span class="cdl-record-progress-state__lead cdl-pr-send-state__lead">
                                        <span class="cdl-record-progress-state__count cdl-pr-send-state__count"><?php echo esc_html( sprintf( '%d/%d', min( (int) $po['sent'], $max_reminders ), $max_reminders ) ); ?></span>
                                        <span class="cdl-record-progress-state__channels cdl-pr-send-state__channels">
                                            <?php foreach ( $pr_channels as $pch ) :
                                                $pch = sanitize_key( $pch );
                                                if ( ! isset( $channel_short[ $pch ] ) ) {
                                                    continue;
                                                }
                                                $pch_failed = ! empty( $po['delivery_states'][ $pch ]['error'] ) && ( $po['delivery_states'][ $pch ]['status'] ?? '' ) === 'failed';
                                                $pch_cls    = 'cdl-ch-pill cdl-ch-pill--' . $pch . ( $pch_failed ? ' cdl-ch-pill--failed' : '' );
                                                $pch_title  = $channel_label[ $pch ] ?? $pch;
                                                if ( $pch_failed ) {
                                                    $pch_title .= ': ' . esc_attr( $po['delivery_states'][ $pch ]['error'] );
                                                }
                                            ?>
                                                <span class="<?php echo esc_attr( $pch_cls ); ?>" title="<?php echo esc_attr( $pch_title ); ?>"><?php echo esc_html( $channel_short[ $pch ] ); ?></span>
                                            <?php endforeach; ?>
                                        </span>
                                    </span>

                                    <?php if ( $po['is_complete'] || (int) $po['sent'] >= $max_reminders ) : ?>
                                        <span class="cdl-record-progress-state__time cdl-pr-send-state__time is-ready" data-cdl-pr-time><?php esc_html_e( 'Done', 'codela-commerce-toolkit' ); ?></span>
                                    <?php elseif ( $po['is_due'] || $pr_remaining <= 0 ) : ?>
                                        <span class="cdl-record-progress-state__time cdl-pr-send-state__time is-ready" data-cdl-pr-time><?php esc_html_e( 'Ready', 'codela-commerce-toolkit' ); ?></span>
                                    <?php else : ?>
                                        <span class="cdl-record-progress-state__time cdl-pr-send-state__time" data-cdl-pr-time></span>
                                    <?php endif; ?>
                                </span>
                                <span class="cdl-record-progress-state__bar cdl-pr-send-state__bar" aria-hidden="true">
                                    <span class="<?php echo esc_attr( $pr_bar_class ); ?>" style="--cdl-pr-progress:<?php echo esc_attr( $pr_progress ); ?>%;"></span>
                                </span>
                                <span class="cdl-record-progress-state__hint cdl-pr-send-state__hint" data-cdl-pr-hint><?php echo esc_html( $pr_hint ); ?></span>
                            </span>
                            <span class="cdl-record-meta">
                                <?php if ( '' !== $pr_status_label ) : ?>
                                    <span class="cdl-record-tag is-<?php echo esc_attr( $pr_status_key ); ?>"><?php echo esc_html( $pr_status_label ); ?></span>
                                <?php endif; ?>
                                <span class="cdl-record-time"><?php echo esc_html( $pr_time_label ); ?></span>
                            </span>
                        </div>
                        <div class="cdl-record-actions">
                            <?php if ( $pr_order_url ) : ?>
                                <a href="<?php echo esc_url( $pr_order_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-icon-btn" title="<?php esc_attr_e( 'Open Order', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Open Order', 'codela-commerce-toolkit' ); ?>">
                                    <?php echo wp_kses_post( codela_render_icon( 'external-link' ) ); ?>
                                </a>
                            <?php endif; ?>
                            <button type="button"
                                class="cdl-record-icon-btn cdl-pr-skip-btn is-danger"
                                data-order-id="<?php echo esc_attr( $po['id'] ); ?>"
                                data-nonce="<?php echo esc_attr( $skip_nonce ); ?>"
                                data-ajax="<?php echo esc_url( $ajax_url ); ?>"
                                title="<?php esc_attr_e( 'Stop Tracking', 'codela-commerce-toolkit' ); ?>"
                                aria-label="<?php esc_attr_e( 'Stop Tracking', 'codela-commerce-toolkit' ); ?>">
                                <?php echo wp_kses_post( codela_render_icon( 'trash' ) ); ?>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if ( false ) : ?>
    <div class="cdl-table-wrap">
        <div style="overflow-x:auto;">
            <table class="cdl-manage-table">
                <thead>
                    <tr>
                        <th style="width:15%;"><?php esc_html_e( 'Order No', 'codela-commerce-toolkit' ); ?></th>
                        <th style="width:25%;"><?php esc_html_e( 'Customer', 'codela-commerce-toolkit' ); ?></th>
                        <th style="width:20%;"><?php esc_html_e( 'Order Status', 'codela-commerce-toolkit' ); ?></th>
                        <th style="width:25%;"><?php esc_html_e( 'Reminder Process', 'codela-commerce-toolkit' ); ?></th>
                        <th style="width:15%; text-align:center;"><?php esc_html_e( 'Action', 'codela-commerce-toolkit' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ( empty( $pending_orders ) ) : ?>
                    <tr><td colspan="5" style="padding:60px 20px; text-align:center;"><div style="font-size:15px; font-weight:600; color:var(--cdl-color-dark); margin-bottom:4px;"><?php esc_html_e( 'Queue empty', 'codela-commerce-toolkit' ); ?></div><div style="font-size:13px; color:var(--cdl-color-mid);"><?php esc_html_e( 'No pending or on-hold orders at this time.', 'codela-commerce-toolkit' ); ?></div></td></tr>
                <?php else : foreach ( $pending_orders as $po ) :

                    // ── Per-row widget values ────────────────────────────────────────
                    $pr_channels  = array_keys( $po['delivery_states'] ?? [] );
                    $pr_elapsed   = $pr_now - (int) $po['countdown_start'];
                    $pr_total_sec = max( 1, (int) $po['countdown_total'] );
                    $pr_remaining = 0;
                    $pr_progress  = 0;
                    $pr_bar_class = 'cdl-pr-send-state__fill';

                    if ( $po['is_complete'] || (int) $po['sent'] >= $max_reminders ) {
                        $pr_bar_class .= ' is-done';
                        $pr_progress   = 100;
                    } elseif ( $po['is_due'] ) {
                        $pr_progress = 100;
                    } else {
                        $pr_remaining = max( 0, $pr_total_sec - $pr_elapsed );
                        $pr_progress  = min( 100, max( 0, round( ( $pr_elapsed / $pr_total_sec ) * 100, 1 ) ) );
                    }

                    // Relative "X ago" label (matches cart-recovery hint behavior).
                    $pr_last_sent_ts  = (int) ( $po['last_sent_ts'] ?? 0 );
                    $pr_last_sent_ago = $pr_last_sent_ts > 0 ? $cdl_pr_relative_time( $pr_now - $pr_last_sent_ts ) : '';

                    if ( $po['is_complete'] || (int) $po['sent'] >= $max_reminders ) {
                        $pr_hint = $pr_last_sent_ago !== ''
                            ? sprintf( '%1$s - %2$s', __( 'All reminders sent', 'codela-commerce-toolkit' ), $pr_last_sent_ago )
                            : __( 'All reminders sent', 'codela-commerce-toolkit' );
                    } elseif ( (int) $po['sent'] > 0 ) {
                        $pr_hint = $pr_last_sent_ago !== ''
                            ? sprintf( /* translators: %s: relative time, e.g. "2h ago" */ __( 'Last sent %s', 'codela-commerce-toolkit' ), $pr_last_sent_ago )
                            : __( 'Reminder sent', 'codela-commerce-toolkit' );
                    } else {
                        $pr_hint = __( 'First reminder pending', 'codela-commerce-toolkit' );
                    }

                    $channel_short = [ 'email' => 'E', 'whatsapp' => 'W', 'sms' => 'S' ];
                    $channel_label = [
                        'email'    => __( 'Email', 'codela-commerce-toolkit' ),
                        'whatsapp' => __( 'WhatsApp', 'codela-commerce-toolkit' ),
                        'sms'      => __( 'SMS', 'codela-commerce-toolkit' ),
                    ];
                ?>
                    <tr class="cdl-order-row cdl-pr-row" data-pr-status="<?php echo esc_attr( $po['sent'] > 0 ? 'sent' : 'waiting' ); ?>">
                        <td><a href="<?php echo esc_url( get_edit_post_link( $po['id'] ) ); ?>" style="display:inline-block; font-weight:700; color:var(--cdl-blue); text-decoration:none; font-size:13px; padding:4px 8px; background:rgba(0,113,227,0.1); border-radius:6px;">#<?php echo esc_html( $po['number'] ); ?></a></td>
                        <td><div style="font-weight:600; font-size:13px; color:var(--cdl-color-dark);"><?php echo esc_html( $po['name'] ); ?></div><div style="font-size:11px; color:var(--cdl-color-mid); margin-top:2px;"><?php echo esc_html( $po['date'] ); ?></div></td>
                        <td><span style="background:rgba(217,119,6,0.1); color:#d97706; padding:4px 10px; border-radius:20px; font-size:11px; font-weight:600;"><?php echo esc_html( $po['status'] ); ?></span></td>

                        <td>
                            <div class="cdl-pr-send-state"
                                 data-cdl-pr-countdown
                                 data-order-id="<?php echo esc_attr( $po['id'] ); ?>"
                                 data-remaining="<?php echo esc_attr( $pr_remaining ); ?>"
                                 data-total="<?php echo esc_attr( $pr_total_sec ); ?>"
                                 data-send-count="<?php echo esc_attr( $po['sent'] ); ?>"
                                 data-max-sends="<?php echo esc_attr( $max_reminders ); ?>"
                                 data-is-complete="<?php echo esc_attr( $po['is_complete'] ? '1' : '0' ); ?>"
                                 data-is-due="<?php echo esc_attr( $po['is_due'] ? '1' : '0' ); ?>"
                                 data-last-sent-ts="<?php echo esc_attr( $po['last_sent_ts'] ); ?>">

                                <div class="cdl-pr-send-state__top">
                                    <span class="cdl-pr-send-state__lead">
                                        <span class="cdl-pr-send-state__count"><?php echo esc_html( sprintf( '%d/%d', min( (int) $po['sent'], $max_reminders ), $max_reminders ) ); ?></span>
                                        <span class="cdl-pr-send-state__channels">
                                            <?php foreach ( $pr_channels as $pch ) :
                                                $pch = sanitize_key( $pch );
                                                if ( ! isset( $channel_short[ $pch ] ) ) continue;
                                                $pch_failed = ! empty( $po['delivery_states'][ $pch ]['error'] ) && ( $po['delivery_states'][ $pch ]['status'] ?? '' ) === 'failed';
                                                $pch_cls    = 'cdl-ch-pill cdl-ch-pill--' . $pch . ( $pch_failed ? ' cdl-ch-pill--failed' : '' );
                                                $pch_title  = $channel_label[ $pch ] ?? $pch;
                                                if ( $pch_failed ) { $pch_title .= ': ' . esc_attr( $po['delivery_states'][ $pch ]['error'] ); }
                                            ?>
                                                <span class="<?php echo esc_attr( $pch_cls ); ?>" title="<?php echo esc_attr( $pch_title ); ?>"><?php echo esc_html( $channel_short[ $pch ] ); ?></span>
                                            <?php endforeach; ?>
                                        </span>
                                    </span>

                                    <?php if ( $po['is_complete'] || (int) $po['sent'] >= $max_reminders ) : ?>
                                        <span class="cdl-pr-send-state__time is-ready" data-cdl-pr-time><?php esc_html_e( 'Done', 'codela-commerce-toolkit' ); ?></span>
                                    <?php elseif ( $po['is_due'] || $pr_remaining <= 0 ) : ?>
                                        <span class="cdl-pr-send-state__time is-ready" data-cdl-pr-time><?php esc_html_e( 'Ready', 'codela-commerce-toolkit' ); ?></span>
                                    <?php else : ?>
                                        <span class="cdl-pr-send-state__time" data-cdl-pr-time></span>
                                    <?php endif; ?>
                                </div>

                                <div class="cdl-pr-send-state__bar" aria-hidden="true">
                                    <div class="<?php echo esc_attr( $pr_bar_class ); ?>" style="--cdl-pr-progress:<?php echo esc_attr( $pr_progress ); ?>%;"></div>
                                </div>

                                <span class="cdl-pr-send-state__hint" data-cdl-pr-hint><?php echo esc_html( $pr_hint ); ?></span>
                            </div>
                        </td>

                        <td style="text-align:center;">
                            <button type="button"
                                class="cdl-pr-skip-btn"
                                data-order-id="<?php echo esc_attr( $po['id'] ); ?>"
                                data-nonce="<?php echo esc_attr( $skip_nonce ); ?>"
                                data-ajax="<?php echo esc_url( $ajax_url ); ?>"
                                style="background:rgba(255,59,48,0.1); color:var(--cdl-red); border:none; padding:6px 12px; border-radius:6px; font-size:11px; font-weight:600; cursor:pointer;">
                                <?php esc_html_e( 'Stop Tracking', 'codela-commerce-toolkit' ); ?>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    <?php codela_render_pagination( $paged, $pr_total_pages, $pr_base_url ); ?>
</div>

<?php codela_enqueue_inline_script( 'codela-payment-reminder-manage-actions', codela_capture_output( static function() { ?>(function($) {
    function navigateTo(url) {
        if (typeof window.cdlGo === 'function') {
            window.cdlGo(url);
            return;
        }
        window.location.href = url;
    }

    // KPI filtre tıklaması tek merkezi handler'da (admin.js serverFilterMap:
    // data-pr-filter => wpc_filter). is-active ve cursor da merkezi yönetiliyor.

    $(document)
        .off('click.cdlPaymentReminderSkip', '.cdl-pr-skip-btn')
        .on('click.cdlPaymentReminderSkip', '.cdl-pr-skip-btn', function(e) {
            e.preventDefault();
            e.stopPropagation();

            var $btn = $(this);
            if ($btn.prop('disabled')) return;

            var ajaxUrl = $btn.attr('data-ajax') || window.ajaxurl || '';
            var orderId = $btn.attr('data-order-id') || '';
            var nonce = $btn.attr('data-nonce') || '';
            if (!ajaxUrl || !orderId || !nonce) return;

            var originalText = $btn.text();
            $btn.prop('disabled', true).text('...');

            $.post(ajaxUrl, {
                action: 'codela_pr_skip_order',
                order_id: orderId,
                nonce: nonce
            }).done(function(res) {
                if (!res || !res.success) {
                    var message = (res && res.data && res.data.message) || (window.codelaAdmin && codelaAdmin.i18n && codelaAdmin.i18n.actionFailed) || 'Action failed';
                    if (typeof window.toast === 'function') window.toast(message, true);
                    return;
                }

                var url = new URL(window.location.href);
                navigateTo(url.toString());
            }).fail(function() {
                var message = (window.codelaAdmin && codelaAdmin.i18n && codelaAdmin.i18n.connectionError) || 'Connection error';
                if (typeof window.toast === 'function') window.toast(message, true);
            }).always(function() {
                if ($.contains(document.documentElement, $btn[0])) {
                    $btn.prop('disabled', false).text(originalText);
                }
            });
        });

})(jQuery);<?php } )  ); ?>
