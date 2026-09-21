<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Unauthorized.', 'codela-commerce-toolkit' ) ); }
check_admin_referer( 'codela_notifications_manage_view' );
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// KPI counters.
$counts        = \Codela\Modules\Notifications\Module::get_admin_log_counts();
$total_count   = (int) ( $counts['total'] ?? 0 );
$success_count = (int) ( $counts['success'] ?? 0 );
$failed_count  = (int) ( $counts['failed'] ?? 0 );
$success_rate = $total_count > 0 ? round( ( $success_count / $total_count ) * 100, 1 ) : 0;
$channel_counts = is_array( $counts['channels'] ?? null ) ? $counts['channels'] : [];

// Read-only list state.
$notifications_view_nonce_valid = true;
$paged          = $notifications_view_nonce_valid ? max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ) : 1;
$per_page       = 10;
$filter         = $notifications_view_nonce_valid ? sanitize_key( wp_unslash( $_GET['status_filter'] ?? '' ) ) : '';
$channel_filter = $notifications_view_nonce_valid ? sanitize_key( wp_unslash( $_GET['channel_filter'] ?? '' ) ) : '';
$offset         = ( $paged - 1 ) * $per_page;
// Fetch first, group second, paginate last. This keeps one multi-channel send as
// one visible row and prevents grouped rows from being split across pages.
$logs = \Codela\Modules\Notifications\Module::get_admin_log_items();

$notification_normalize_channel = static function ( string $channel ): string {
    $channel = sanitize_key( $channel );
    return 'mail' === $channel ? 'email' : $channel;
};
$channel_filter = $notification_normalize_channel( $channel_filter );

$notification_meta = static function ( $log, string $key ): string {
    if ( is_object( $log ) && isset( $log->notify_meta ) && is_array( $log->notify_meta ) && array_key_exists( $key, $log->notify_meta ) ) {
        return (string) $log->notify_meta[ $key ];
    }

    return is_object( $log ) && isset( $log->ID ) ? (string) get_post_meta( (int) $log->ID, $key, true ) : '';
};

$notification_date = static function ( string $format, $log ): string {
    $date = is_object( $log ) ? (string) ( $log->post_date ?? '' ) : '';
    return '' !== $date ? mysql2date( $format, $date ) : '';
};

$notification_extract_order_number_for_group = static function ( string $text ): string {
    if ( preg_match( '/(?:Sipari\S*(?:\s*No)?|Order(?:\s*(?:No|Number))?)[:\s#\-]+#?(\d{2,})/iu', $text, $match ) ) {
        return (string) $match[1];
    }
    if ( preg_match( '/#(\d{2,})\b/u', $text, $match ) ) {
        return (string) $match[1];
    }
    return '';
};
$notification_is_support_status_source = static function ( string $source ): bool {
    $source = strtolower( trim( $source ) );
    return str_contains( $source, 'support.ticket_status_changed' )
        || str_contains( $source, 'support.ticket status changed' )
        || str_contains( $source, 'helpdesk / customer' );
};

$notification_normalized_event_id = static function ( string $event_id ): string {
    return preg_replace( '/^(?:whatsapp|sms|email|mail)_/', '', sanitize_text_field( $event_id ) );
};

$notification_event_group_key = static function ( string $event_id, string $source, string $minute ) use ( $notification_is_support_status_source, $notification_normalized_event_id ): string {
    if ( '' === $event_id ) {
        return '';
    }

    if ( $notification_is_support_status_source( $source ) ) {
        return 'support_status_' . substr( md5( preg_replace( '/:customer$/', '', $event_id ) . '|' . $minute ), 0, 16 );
    }

    $normalized_event_id = $notification_normalized_event_id( $event_id );
    if ( preg_match( '/^status_[a-z0-9_-]+_(\d+)$/i', $normalized_event_id, $match ) ) {
        return 'eid_status_' . $match[1] . '_' . substr( md5( $minute ), 0, 8 );
    }
    if ( preg_match( '/^new_order_(?:admin|customer)_(\d+)$/i', $normalized_event_id, $match ) ) {
        return 'eid_new_order_' . $match[1] . '_' . substr( md5( $minute ), 0, 8 );
    }

    // Strip per-channel prefix (whatsapp_*, sms_*, email_*) so that same-event
    // multi-channel sends share one group key. canvas_* IDs are intentionally
    // per-channel and do not match this pattern.
    return 'eid_' . $normalized_event_id;
};

$notification_status_key_from_event_id = static function ( string $event_id ) use ( $notification_normalized_event_id ): string {
    $event_id = $notification_normalized_event_id( $event_id );
    if ( preg_match( '/^(status_[a-z0-9_-]+)_\d+$/i', $event_id, $match ) ) {
        return sanitize_key( $match[1] );
    }
    if ( preg_match( '/^(new_order_(?:admin|customer))_\d+$/i', $event_id, $match ) ) {
        return sanitize_key( $match[1] );
    }

    return '';
};

$notification_order_number_from_event_id = static function ( string $event_id ) use ( $notification_normalized_event_id ): string {
    $event_id = $notification_normalized_event_id( $event_id );
    if ( preg_match( '/^(?:status_[a-z0-9_-]+|new_order_(?:admin|customer))_(\d+)$/i', $event_id, $match ) ) {
        return (string) $match[1];
    }

    return '';
};

$notification_status_key_from_source = static function ( string $source ): string {
    $source = strtolower( trim( preg_replace( '/\s+/', ' ', $source ) ) );
    $map    = [
        'new_order / admin'                               => 'new_order_admin',
        'new_order / customer'                            => 'new_order_customer',
        'woocommerce / new_order'                         => 'new_order_admin',
        'woocommerce / customer_on_hold_order'            => 'status_on-hold',
        'woocommerce / customer_processing_order'         => 'status_processing',
        'woocommerce / customer_completed_order'          => 'status_completed',
        'woocommerce / customer_kargoda_order'            => 'status_kargoda',
        'woocommerce / customer_shipped_order'            => 'status_shipped',
        'woocommerce / customer_refunded_order'           => 'status_refunded',
        'woocommerce / customer_partially_refunded_order' => 'status_refunded',
        'woocommerce / cancelled_order'                   => 'status_cancelled',
        'woocommerce / failed_order'                      => 'status_failed',
    ];

    return $map[ $source ] ?? '';
};

$notification_event_family_key = static function ( string $event_key ): string {
    $event_key = sanitize_key( $event_key );
    if ( 0 === strpos( $event_key, 'status_' ) ) {
        return 'status';
    }
    if ( 0 === strpos( $event_key, 'new_order_' ) ) {
        return 'new_order';
    }

    return $event_key;
};

$notification_alias_key = static function ( string $entity, string $minute, string $event_key ) use ( $notification_event_family_key ): string {
    $family_key = $notification_event_family_key( $event_key );

    if ( '' === $entity || '' === $minute || '' === $family_key ) {
        return '';
    }

    return $entity . '|' . $minute . '|' . $family_key;
};

// Group logs by event_id (with legacy fallback).
// New logs share an _notify_event_id meta when sent together (e.g.
// cart-recovery sends email + WhatsApp + SMS in one call).
// Legacy logs without event_id are grouped by cart/order + recipient type + minute
// where possible, so historic multi-channel sends still appear as a single row.
$notification_order_by_minute = [];
foreach ( $logs as $notification_order_probe ) {
    if ( ! is_object( $notification_order_probe ) ) {
        continue;
    }
    $probe_text   = (string) $notification_order_probe->post_title . ' ' . (string) $notification_order_probe->post_content . ' ' . $notification_meta( $notification_order_probe, '_notify_source' );
    $probe_number = $notification_extract_order_number_for_group( $probe_text );
    if ( '' === $probe_number ) {
        continue;
    }
    $probe_key = $notification_date( 'Y-m-d H:i', $notification_order_probe );
    if ( '' !== $probe_key && empty( $notification_order_by_minute[ $probe_key ] ) ) {
        $notification_order_by_minute[ $probe_key ] = $probe_number;
    }
}

$notification_event_group_aliases = [];
foreach ( $logs as $notification_event_probe ) {
    if ( ! is_object( $notification_event_probe ) ) {
        continue;
    }

    $probe_event_id = $notification_meta( $notification_event_probe, '_notify_event_id' );
    if ( '' === $probe_event_id ) {
        continue;
    }

    $probe_status_key = $notification_status_key_from_event_id( $probe_event_id );
    if ( '' === $probe_status_key ) {
        continue;
    }

    $probe_minute = substr( (string) $notification_event_probe->post_date, 0, 16 );
    $probe_source = $notification_meta( $notification_event_probe, '_notify_source' );
    $probe_group  = $notification_event_group_key( $probe_event_id, $probe_source, $probe_minute );
    if ( '' === $probe_group ) {
        continue;
    }

    $probe_order_number = $notification_order_number_from_event_id( $probe_event_id );
    if ( '' === $probe_order_number ) {
        $probe_text         = (string) $notification_event_probe->post_title . ' ' . (string) $notification_event_probe->post_content . ' ' . $probe_source;
        $probe_order_number = $notification_extract_order_number_for_group( $probe_text );
    }
    if ( '' === $probe_order_number ) {
        continue;
    }

    $alias_key = $notification_alias_key( 'order_' . $probe_order_number, $probe_minute, $probe_status_key );
    if ( '' !== $alias_key ) {
        $notification_event_group_aliases[ $alias_key ] = $probe_group;
    }
}

$log_groups = [];
foreach ( $logs as $log_item ) {
    if ( ! is_object( $log_item ) ) { continue; }
    $event_id = $notification_meta( $log_item, '_notify_event_id' );
    $legacy_source    = $notification_meta( $log_item, '_notify_source' );
    $legacy_minute    = substr( (string) $log_item->post_date, 0, 16 ); // YYYY-MM-DD HH:MM
    $legacy_text      = trim( $log_item->post_title . ' ' . $log_item->post_content . ' ' . $legacy_source );

    if ( '' !== $event_id ) {
        $group_key = $notification_event_group_key( $event_id, $legacy_source, $legacy_minute );
    } else {
        $legacy_recipient = $notification_meta( $log_item, '_notify_phone_masked' );
        $legacy_type      = sanitize_key( $notification_meta( $log_item, '_notify_recipient_type' ) );
        if ( '' === $legacy_type ) {
            $legacy_source_lc = strtolower( $legacy_source );
            $legacy_type      = ( false !== strpos( $legacy_source_lc, '/ admin' ) || false !== strpos( $legacy_source_lc, 'admin' ) ) ? 'admin' : 'customer';
        }
        if ( preg_match( '/codela_recover_cart=(\d{1,})/i', $legacy_text, $cart_match ) ) {
            $legacy_entity = 'cart_' . $cart_match[1];
        } else {
            $legacy_order_number = $notification_extract_order_number_for_group( $legacy_text );
            if ( '' === $legacy_order_number ) {
                $legacy_order_number = (string) ( $notification_order_by_minute[ $legacy_minute ] ?? '' );
            }
            $legacy_entity       = '' !== $legacy_order_number ? 'order_' . $legacy_order_number : '';
        }
        if ( '' !== $legacy_entity ) {
            $legacy_group_type = $notification_is_support_status_source( $legacy_source )
                ? 'flowboard_event'
                : $legacy_type;
            $legacy_status_key = $notification_status_key_from_source( $legacy_source );
            $legacy_alias_key  = $notification_alias_key( $legacy_entity, $legacy_minute, $legacy_status_key );
            if ( '' !== $legacy_status_key ) {
                $legacy_group_type = $notification_event_family_key( $legacy_status_key );
            }
            $group_key         = '' !== $legacy_alias_key && isset( $notification_event_group_aliases[ $legacy_alias_key ] )
                ? $notification_event_group_aliases[ $legacy_alias_key ]
                : 'leg_' . substr( md5( $legacy_entity . '|' . $legacy_group_type . '|' . $legacy_minute ), 0, 16 );
        } else {
            $group_key = 'leg_' . substr( md5( $legacy_source . '|' . $legacy_recipient . '|' . $legacy_minute ), 0, 16 );
        }
    }
    if ( ! isset( $log_groups[ $group_key ] ) ) {
        $log_groups[ $group_key ] = [
            'key'           => $group_key,
            'event_id'      => $event_id,
            'logs'          => [],
            'success_count' => 0,
            'failed_count'  => 0,
            'channels'      => [],
            'latest_date'   => $log_item->post_date,
        ];
    }
    $log_groups[ $group_key ]['logs'][] = $log_item;
    if ( 'publish' === $log_item->post_status ) {
        $log_groups[ $group_key ]['success_count']++;
    } else {
        $log_groups[ $group_key ]['failed_count']++;
    }
    $ch = $notification_normalize_channel( $notification_meta( $log_item, '_notify_channel' ) );
    if ( '' !== $ch && ! in_array( $ch, $log_groups[ $group_key ]['channels'], true ) ) {
        $log_groups[ $group_key ]['channels'][] = $ch;
    }
    if ( strtotime( $log_item->post_date ) > strtotime( $log_groups[ $group_key ]['latest_date'] ) ) {
        $log_groups[ $group_key ]['latest_date'] = $log_item->post_date;
    }
}
// Re-sort groups by latest_date DESC so multi-channel groups appear in correct chronological order.
uasort( $log_groups, static function ( $a, $b ) {
    return strtotime( $b['latest_date'] ) <=> strtotime( $a['latest_date'] );
} );
if ( '' !== $channel_filter ) {
    $log_groups = array_filter(
        $log_groups,
        static function ( array $group ) use ( $channel_filter ): bool {
            return in_array( $channel_filter, $group['channels'] ?? [], true );
        }
    );
}
if ( 'success' === $filter ) {
    $log_groups = array_filter(
        $log_groups,
        static function ( array $group ): bool {
            return (int) ( $group['success_count'] ?? 0 ) > 0 && 0 === (int) ( $group['failed_count'] ?? 0 );
        }
    );
} elseif ( 'failed' === $filter ) {
    $log_groups = array_filter(
        $log_groups,
        static function ( array $group ): bool {
            return (int) ( $group['failed_count'] ?? 0 ) > 0;
        }
    );
}
$total      = count( $log_groups );
$page_count = $total > 0 ? (int) ceil( $total / $per_page ) : 1;
$log_groups = array_slice( $log_groups, $offset, $per_page, true );

$notification_order_by_minute = is_array( $notification_order_by_minute ) ? $notification_order_by_minute : [];
$notification_extract_order_number = $notification_extract_order_number_for_group;
foreach ( $logs as $notification_order_probe ) {
    if ( ! is_object( $notification_order_probe ) ) {
        continue;
    }
    $probe_text   = (string) $notification_order_probe->post_content . ' ' . $notification_meta( $notification_order_probe, '_notify_source' );
    $probe_number = $notification_extract_order_number( $probe_text );
    if ( '' === $probe_number ) {
        continue;
    }
    $probe_key = $notification_date( 'Y-m-d H:i', $notification_order_probe );
    if ( '' !== $probe_key && empty( $notification_order_by_minute[ $probe_key ] ) ) {
        $notification_order_by_minute[ $probe_key ] = $probe_number;
    }
}

$cleared = $notifications_view_nonce_valid && ! empty( sanitize_key( wp_unslash( $_GET['cleared'] ?? '' ) ) );
$base_url = add_query_arg( [ 'page' => 'codela-commerce-toolkit', 'view' => 'brain', 'tab' => 'notifications', '_wpnonce' => wp_create_nonce( 'codela_notifications_manage_view' ) ], admin_url( 'admin.php' ) );

$source_labels = [
    'whatsapp'         => __( 'WhatsApp Module',   'codela-commerce-toolkit' ),
    'sms'              => __( 'SMS Module',         'codela-commerce-toolkit' ),
    'email'            => __( 'Email Module',       'codela-commerce-toolkit' ),
    'cart-recovery'    => __( 'Cart Recovery', 'codela-commerce-toolkit' ),
    'cargo-tracking'   => __( 'Cargo Tracking', 'codela-commerce-toolkit' ),
    'delay-monitor'    => __( 'Delay Monitor',   'codela-commerce-toolkit' ),
    'review-request'   => __( 'Review Request',       'codela-commerce-toolkit' ),
    'payment-reminder' => __( 'Payment Reminder',   'codela-commerce-toolkit' ),
    'helpdesk'         => __( 'Helpdesk', 'codela-commerce-toolkit' ),
    'helpdesk-admin'   => __( 'Helpdesk', 'codela-commerce-toolkit' ),
    'external'         => __( 'External Module',       'codela-commerce-toolkit' ),
];
$event_labels = [
    'new_order / admin'    => __( 'New Order - Admin', 'codela-commerce-toolkit' ),
    'new_order / customer' => __( 'New Order - Customer', 'codela-commerce-toolkit' ),
    'helpdesk / admin'     => __( 'New support ticket - Admin', 'codela-commerce-toolkit' ),
    'helpdesk / customer'  => __( 'Support update - Customer', 'codela-commerce-toolkit' ),
    'woocommerce / new_order'                 => __( 'New Order - Admin', 'codela-commerce-toolkit' ),
    'woocommerce / customer_on_hold_order'    => __( 'On Hold', 'codela-commerce-toolkit' ),
    'woocommerce / customer_processing_order' => __( 'Processing', 'codela-commerce-toolkit' ),
    'woocommerce / customer_completed_order'  => __( 'Completed', 'codela-commerce-toolkit' ),
    'woocommerce / customer_kargoda_order'    => __( 'In Transit', 'codela-commerce-toolkit' ),
    'woocommerce / customer_shipped_order'    => __( 'Shipped', 'codela-commerce-toolkit' ),
    'woocommerce / customer_refunded_order'   => __( 'Refunded', 'codela-commerce-toolkit' ),
    'woocommerce / customer_invoice'          => __( 'Customer Invoice', 'codela-commerce-toolkit' ),
    'woocommerce / cancelled_order'           => __( 'Cancelled', 'codela-commerce-toolkit' ),
    'woocommerce / failed_order'              => __( 'Failed', 'codela-commerce-toolkit' ),
    'status_processing'    => __( 'Processing',           'codela-commerce-toolkit' ),
    'status_completed'     => __( 'Completed',               'codela-commerce-toolkit' ),
    'status_cancelled'     => __( 'Cancelled',                    'codela-commerce-toolkit' ),
    'status_refunded'      => __( 'Refunded',                     'codela-commerce-toolkit' ),
    'status_on-hold'       => __( 'On Hold',                'codela-commerce-toolkit' ),
    'status_kargoda'       => __( 'In Transit', 'codela-commerce-toolkit' ),
    'status_shipped'       => __( 'Shipped', 'codela-commerce-toolkit' ),
];
?>
<div class="codela-wrap">

<?php if ( $cleared ) : ?>
<?php codela_render_admin_toast( __( 'Notification history cleared.', 'codela-commerce-toolkit' ), __( 'All notification history has been cleared from the database.', 'codela-commerce-toolkit' ), [ 'clean_params' => [ 'cleared' ] ] ); ?>
<?php endif; ?>

<!-- 4 KPI cards -->
<div class="cdl-kpi-grid-4" id="cdl-notify-kpi" data-initial-notify-filter="<?php echo esc_attr( $filter ); ?>" data-filter-clear="channel_filter">

    <div class="cdl-kpi-card" data-notify-filter="all">
        <div class="cdl-kpi-icon" style="background:rgba(0,0,0,0.05); color:var(--cdl-color-dark);">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
        </div>
        <div class="cdl-kpi-info">
            <span class="cdl-kpi-val"><?php echo esc_html( $total_count ); ?></span>
            <span class="cdl-kpi-lbl"><?php esc_html_e( 'Total Notifications', 'codela-commerce-toolkit' ); ?></span>
        </div>
    </div>

    <div class="cdl-kpi-card" data-notify-filter="success">
        <div class="cdl-kpi-icon" style="background:rgba(52,199,89,0.1); color:var(--cdl-green);">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
        <div class="cdl-kpi-info">
            <span class="cdl-kpi-val" style="color:var(--cdl-green);"><?php echo esc_html( $success_count ); ?></span>
            <span class="cdl-kpi-lbl"><?php esc_html_e( 'Sent', 'codela-commerce-toolkit' ); ?></span>
        </div>
    </div>

    <div class="cdl-kpi-card" data-notify-filter="failed">
        <div class="cdl-kpi-icon" style="background:rgba(255,59,48,0.08); color:var(--cdl-red);">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
        <div class="cdl-kpi-info">
            <span class="cdl-kpi-val" style="color:var(--cdl-red);"><?php echo esc_html( $failed_count ); ?></span>
            <span class="cdl-kpi-lbl"><?php esc_html_e( 'Failed', 'codela-commerce-toolkit' ); ?></span>
        </div>
    </div>

    <div class="cdl-kpi-card">
        <div class="cdl-kpi-icon" style="background:rgba(0,113,227,0.1); color:var(--cdl-blue);">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
        </div>
        <div class="cdl-kpi-info">
            <span class="cdl-kpi-val" style="color:var(--cdl-blue);"><?php echo esc_html( $success_rate ); ?>%</span>
            <span class="cdl-kpi-lbl"><?php esc_html_e( 'Success Rate', 'codela-commerce-toolkit' ); ?></span>
            <?php if ( $total_count > 0 ) : ?>
            <div style="height:4px; background:rgba(0,0,0,0.05); border-radius:4px; margin-top:8px; overflow:hidden; width:100%;">
                <div style="height:100%; width:<?php echo esc_attr( (string) $success_rate ); ?>%; background:var(--cdl-blue);"></div>
            </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php // KPI filtre tıklaması tek merkezi handler'da (admin.js serverFilterMap:
      // data-notify-filter => status_filter). Grid'deki data-filter-clear="channel_filter"
      // sayesinde durum kartına tıklanınca kanal alt-filtresi sıfırlanır. ?>

<!-- Tool area: clear button only -->
<div style="display:flex; align-items:center; justify-content:flex-end; margin-bottom:16px;">
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-codela-confirm="<?php esc_attr_e( 'All history will be deleted. Do you want to continue?', 'codela-commerce-toolkit' ); ?>" style="display:inline;">
        <?php wp_nonce_field( 'codela_notify_log_action' ); ?>
        <input type="hidden" name="action" value="codela_notify_log_clear_all">
        <button type="submit" style="font-size:12px; font-weight:600; padding:5px 12px; border-radius:6px; background:transparent; border:1px solid var(--cdl-border-soft,#e5e7eb); color:var(--cdl-color-mid); cursor:pointer;">
            <?php esc_html_e( 'Clear All', 'codela-commerce-toolkit' ); ?>
        </button>
    </form>
</div>

<?php codela_enqueue_inline_style( 'codela-inline-style-c728e540ec', codela_capture_output( static function() { ?>/* Channels + segmented bar cell */
.cdl-notify-cell{min-width:180px;max-width:240px}
.cdl-notify-cell__icons{display:flex;align-items:center;gap:6px;margin-bottom:6px}
.cdl-notify-cell__icon{width:22px;height:22px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#fff;flex-shrink:0}
.cdl-notify-cell__icon svg{width:13px;height:13px}
.cdl-notify-cell__icon--email{background:#0071e3}
.cdl-notify-cell__icon--whatsapp{background:#25d366}
.cdl-notify-cell__icon--sms{background:#8b5cf6}
.cdl-notify-cell__bar{display:flex;gap:2px;height:6px;border-radius:999px;overflow:hidden;background:rgba(15,23,42,.06)}
.cdl-notify-cell__seg{flex:1;height:100%;border-radius:2px}
.cdl-notify-cell__seg--ok{background:#22c55e}
.cdl-notify-cell__seg--fail{background:#ef4444}
.cdl-notify-cell__seg--pending{background:rgba(15,23,42,.18)}
.cdl-notify-cell__count{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;padding:3px 10px;border-radius:20px;white-space:nowrap}
.cdl-notify-cell__count--ok{background:rgba(34,197,94,.12);color:#16a34a}
.cdl-notify-cell__count--mixed{background:rgba(245,158,11,.14);color:#b45309}
.cdl-notify-cell__count--mixed-danger{background:rgba(239,68,68,.12);color:#dc2626}
.cdl-notify-cell__count--fail{background:rgba(239,68,68,.12);color:#dc2626}
.cdl-notify-cell__count-dot{width:7px;height:7px;border-radius:50%;background:currentColor;display:inline-block}
body.codela-dark .cdl-notify-cell__bar{background:rgba(255,255,255,.08)}
/* Detail popup channel block */
.cdl-notify-detail-block{padding:12px 14px;border-radius:10px;background:rgba(15,23,42,.03);margin-bottom:10px;border:1px solid rgba(15,23,42,.06)}
.cdl-notify-detail-block:last-child{margin-bottom:0}
.cdl-notify-detail-block__head{display:flex;align-items:center;gap:10px;margin-bottom:8px}
.cdl-notify-detail-block__head .cdl-notify-cell__icon{width:26px;height:26px}
.cdl-notify-detail-block__head .cdl-notify-cell__icon svg{width:15px;height:15px}
.cdl-notify-detail-block__channel{font-weight:700;color:var(--cdl-color-dark);font-size:13px;flex:1}
.cdl-notify-detail-block__recipient{font-size:11px;font-weight:700;padding:2px 8px;border-radius:20px;white-space:nowrap}
.cdl-notify-detail-block__recipient--customer{background:rgba(59,130,246,.12);color:#2563eb}
.cdl-notify-detail-block__recipient--admin{background:rgba(234,88,12,.12);color:#c2410c}
.cdl-notify-detail-block__time{font-size:11px;color:var(--cdl-color-mid)}
.cdl-notify-detail-block__msg{font-size:12.5px;color:var(--cdl-color-dark);line-height:1.5;white-space:pre-wrap;word-break:break-word;background:#fff;padding:10px 12px;border-radius:6px;border:1px solid rgba(15,23,42,.07);overflow:visible}
.cdl-notify-detail-block__error{font-size:12px;color:#dc2626;background:rgba(239,68,68,.06);padding:8px 12px;border-radius:6px;margin-top:6px;border-left:3px solid #ef4444}
.cdl-notify-detail-block__subject{font-size:12px;color:var(--cdl-color-mid);margin-bottom:4px}
.cdl-notify-detail-block__subject strong{color:var(--cdl-color-dark)}
body.codela-dark .cdl-notify-detail-block{background:rgba(255,255,255,.04);border-color:rgba(255,255,255,.06)}
body.codela-dark .cdl-notify-detail-block__msg{background:rgba(0,0,0,.2);border-color:rgba(255,255,255,.06)}<?php } )  ); ?>

<div class="cdl-table-wrap">
    <div class="cdl-log-table-scroll">
        <table class="cdl-manage-table cdl-log-table">
            <thead>
                <tr>
                    <th style="width:14%;"><?php esc_html_e( 'Record', 'codela-commerce-toolkit' ); ?></th>
                    <th style="width:14%;"><?php esc_html_e( 'Recipient', 'codela-commerce-toolkit' ); ?></th>
                    <th style="width:32%;"><?php esc_html_e( 'Channels', 'codela-commerce-toolkit' ); ?></th>
                    <th style="width:14%; text-align:center;"><?php esc_html_e( 'Status', 'codela-commerce-toolkit' ); ?></th>
                    <th style="width:14%;"><?php esc_html_e( 'Time', 'codela-commerce-toolkit' ); ?></th>
                </tr>
            </thead>
            <tbody>
            <?php
            // Channel SVG icons (same helper as workflow/webhooks nodes).
            $cdl_notify_channel_svg = [
                'whatsapp' => function_exists( 'codela_get_icon_svg' ) ? codela_get_icon_svg( 'whatsapp' ) : '',
                'sms'      => function_exists( 'codela_get_icon_svg' ) ? codela_get_icon_svg( 'sms' ) : '',
                'email'    => function_exists( 'codela_get_icon_svg' ) ? codela_get_icon_svg( 'mail' ) : '',
            ];
            $cdl_notify_channel_label = [
                'whatsapp' => 'WhatsApp',
                'sms'      => 'SMS',
                'email'    => __( 'Email', 'codela-commerce-toolkit' ),
                'mail'     => __( 'Email', 'codela-commerce-toolkit' ),
            ];
            ?>
            <?php if ( empty( $log_groups ) ) : ?>
                <tr><td colspan="5" style="padding:60px 20px; text-align:center;">
                    <div style="font-size:15px; font-weight:600; color:var(--cdl-color-dark); margin-bottom:4px;"><?php esc_html_e( 'No notifications found', 'codela-commerce-toolkit' ); ?></div>
                    <div style="font-size:13px; color:var(--cdl-color-mid);"><?php esc_html_e( 'No notifications have been sent yet or no records match the active filters.', 'codela-commerce-toolkit' ); ?></div>
                </td></tr>
            <?php else : foreach ( $log_groups as $group_index => $group ) :
                // Use the first log of the group as the "primary" for record/recipient/source attributes (same across the group).
                $log = $group['logs'][0];
                $success    = $group['failed_count'] === 0;
                $msg        = $log->post_content;
                $channel         = $notification_meta( $log, '_notify_channel' );
                $module_src      = $notification_meta( $log, '_notify_source' );
                $err             = $notification_meta( $log, '_notify_error' );
                $module_key      = sanitize_key( $module_src );
                $label           = $event_labels[ $module_src ] ?? ( $source_labels[ $module_key ] ?? $module_src );
                $source_lbl      = $source_labels[ $channel ]   ?? ucfirst( $channel );
                $date            = $notification_date( 'd.m.Y H:i', $log );
                $flat_msg        = str_replace( "\n", ' - ', trim( (string) $msg ) );
                $channel_key     = $notification_normalize_channel( $channel );
                $is_woocommerce_source = 0 === strpos( strtolower( trim( $module_src ) ), 'woocommerce' );
                if ( $is_woocommerce_source && $label === $module_src ) {
                    $label = trim( preg_replace( '/^woocommerce\s*\/\s*/i', '', $module_src ) );
                    $label = ucwords( str_replace( '_', ' ', $label ) );
                }
                if ( $label === $module_src ) {
                    $label = trim( str_replace( [ '-', '_' ], ' ', $module_src ) );
                    $label = '' !== $label ? ucwords( $label ) : __( 'Notification', 'codela-commerce-toolkit' );
                }
                if ( $notification_is_support_status_source( $module_src ) ) {
                    $label = __( 'Support status update', 'codela-commerce-toolkit' );
                }
                $record_label    = $label ?: __( 'Notification', 'codela-commerce-toolkit' );
                $record_sub      = $record_label;

                if ( preg_match( '/codela_recover_cart=(\d{1,})/i', $flat_msg . ' ' . $log->post_title, $cart_match ) ) {
                    $record_label = sprintf(
                        /* translators: %s: cart record id */
                        __( 'Cart #%s', 'codela-commerce-toolkit' ),
                        $cart_match[1]
                    );
                } else {
                    $record_order_number = $notification_extract_order_number( $flat_msg . ' ' . $module_src );
                    if ( '' === $record_order_number ) {
                        $record_order_number = (string) ( $notification_order_by_minute[ $notification_date( 'Y-m-d H:i', $log ) ] ?? '' );
                    }
                    if ( '' !== $record_order_number ) {
                        $record_label = sprintf(
                            /* translators: %s: order number */
                            __( 'Order #%s', 'codela-commerce-toolkit' ),
                            $record_order_number
                        );
                    }
                }
                if ( $record_sub === $record_label ) {
                    $record_sub = '';
                }
                $group_event_family = '';
                foreach ( $group['logs'] as $family_log ) {
                    $family_event_key = $notification_status_key_from_event_id( $notification_meta( $family_log, '_notify_event_id' ) );
                    if ( '' === $family_event_key ) {
                        $family_event_key = $notification_status_key_from_source( $notification_meta( $family_log, '_notify_source' ) );
                    }
                    $family_key = $notification_event_family_key( $family_event_key );
                    if ( in_array( $family_key, [ 'status', 'new_order' ], true ) ) {
                        $group_event_family = $family_key;
                        break;
                    }
                }
                if ( 'status' === $group_event_family ) {
                    $record_sub = __( 'Order Status Changed', 'codela-commerce-toolkit' );
                } elseif ( 'new_order' === $group_event_family ) {
                    $record_sub = __( 'Order Created', 'codela-commerce-toolkit' );
                }
                $recipient_icons = [
                    'admin'    => '<svg width="10" height="10" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 1 2 4v4c0 3.3 2.5 6.4 6 7.4C11.5 14.4 14 11.3 14 8V4L8 1z"/></svg>',
                    'customer' => '<svg width="10" height="10" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm6 7a6 6 0 1 0-12 0h12z"/></svg>',
                ];
                $recipient_summary = [];
                $admin_email       = sanitize_email( (string) get_option( 'admin_email' ) );
                foreach ( $group['logs'] as $recipient_log ) {
                    $summary_type = sanitize_key( $notification_meta( $recipient_log, '_notify_recipient_type' ) );
                    if ( '' === $summary_type ) {
                        $summary_source = strtolower( $notification_meta( $recipient_log, '_notify_source' ) );
                        $summary_phone  = $notification_meta( $recipient_log, '_notify_phone_masked' );
                        $summary_type   = ( str_contains( $summary_source, '/ admin' ) || str_contains( $summary_source, 'admin' ) || ( '' !== $admin_email && strtolower( $summary_phone ) === strtolower( $admin_email ) ) ) ? 'admin' : 'customer';
                    }
                    $summary_type = 'admin' === $summary_type ? 'admin' : 'customer';
                    $recipient_summary[ $summary_type ] = [
                        'class' => 'admin' === $summary_type ? 'cdl-wf-recipient-pill--admin' : 'cdl-wf-recipient-pill--customer',
                        'icon'  => $recipient_icons[ $summary_type ],
                        'label' => 'admin' === $summary_type ? __( 'Admin', 'codela-commerce-toolkit' ) : __( 'Customer', 'codela-commerce-toolkit' ),
                    ];
                }
                $recipient_summary = array_replace(
                    array_intersect_key( $recipient_summary, [ 'customer' => true ] ),
                    array_intersect_key( $recipient_summary, [ 'admin' => true ] )
                );
            ?>
                <?php
                $cdl_notify_modal_id = 'cdl-notify-log-modal-' . preg_replace( '/[^a-zA-Z0-9_-]/', '_', (string) $group_index );
                $group_total = $group['success_count'] + $group['failed_count'];
                if ( $group['failed_count'] === 0 ) {
                    $count_class = 'cdl-notify-cell__count--ok';
                    $status_label = __( 'Sent', 'codela-commerce-toolkit' );
                } elseif ( $group['success_count'] === 0 ) {
                    $count_class = 'cdl-notify-cell__count--fail';
                    $status_label = __( 'Failed', 'codela-commerce-toolkit' );
                } else {
                    $success_ratio = $group_total > 0 ? ( $group['success_count'] / $group_total ) : 0;
                    $count_class   = $success_ratio > 0.5 ? 'cdl-notify-cell__count--mixed' : 'cdl-notify-cell__count--mixed-danger';
                    $status_label = sprintf(
                        /* translators: 1: successful notification count, 2: total notification count. */
                        __( '%1$d/%2$d sent', 'codela-commerce-toolkit' ),
                        $group['success_count'],
                        $group_total
                    );
                }
                $latest_date_display = mysql2date( 'd.m.Y H:i', $group['latest_date'] );
                ?>
                <tr class="cdl-order-row cdl-notify-detail-trigger" data-modal="<?php echo esc_attr( $cdl_notify_modal_id ); ?>" style="cursor:pointer;">
                    <td>
                        <div class="cdl-log-record">
                            <span class="cdl-log-record__main"><?php echo esc_html( $record_label ); ?></span>
                            <?php if ( '' !== $record_sub ) : ?>
                            <span class="cdl-log-record__sub"><?php echo esc_html( $record_sub ); ?></span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <?php if ( $recipient_summary ) : ?>
                        <div style="display:flex; flex-wrap:wrap; gap:5px;">
                            <?php foreach ( $recipient_summary as $recipient_item ) : ?>
                            <span class="cdl-wf-recipient-pill <?php echo esc_attr( $recipient_item['class'] ); ?>"><?php echo wp_kses( (string) $recipient_item['icon'], codela_get_svg_kses_allowed() ); ?><span class="cdl-wf-recipient-text"><?php echo esc_html( $recipient_item['label'] ); ?></span></span>
                            <?php endforeach; ?>
                        </div>
                        <?php else : ?>
                        <span style="color:var(--cdl-color-mid);">&mdash;</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="cdl-notify-cell">
                            <div class="cdl-notify-cell__icons">
                                <?php foreach ( $group['logs'] as $sub_log ) :
                                    $sub_ch = $notification_normalize_channel( $notification_meta( $sub_log, '_notify_channel' ) );
                                    if ( ! isset( $cdl_notify_channel_svg[ $sub_ch ] ) ) { continue; }
                                    $sub_label = $cdl_notify_channel_label[ $sub_ch ] ?? ucfirst( $sub_ch );
                                ?>
                                <span class="cdl-notify-cell__icon cdl-notify-cell__icon--<?php echo esc_attr( $sub_ch ); ?>" title="<?php echo esc_attr( $sub_label ); ?>"><?php echo wp_kses( (string) $cdl_notify_channel_svg[ $sub_ch ], codela_get_svg_kses_allowed() ); ?></span>
                                <?php endforeach; ?>
                            </div>
                            <div class="cdl-notify-cell__bar" aria-hidden="true">
                                <?php foreach ( $group['logs'] as $sub_log ) :
                                    $seg_class = $sub_log->post_status === 'publish' ? 'cdl-notify-cell__seg--ok' : 'cdl-notify-cell__seg--fail';
                                ?>
                                <span class="cdl-notify-cell__seg <?php echo esc_attr( $seg_class ); ?>"></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </td>
                    <td style="text-align:center;">
                        <span class="cdl-notify-cell__count <?php echo esc_attr( $count_class ); ?>">
                            <?php echo esc_html( $status_label ); ?>
                        </span>
                    </td>
                    <td style="font-size:12px; color:var(--cdl-color-mid); white-space:nowrap;"><?php echo esc_html( $latest_date_display ); ?></td>
                </tr>
                <tr style="display:none;">
                    <td colspan="5">
                        <div id="<?php echo esc_attr( $cdl_notify_modal_id ); ?>" class="cdl-modal-overlay cdl-webhook-log-modal">
                            <div class="cdl-modal-card" style="max-width:620px;">
                                <div class="cdl-modal-header">
                                    <div class="cdl-modal-title-group">
                                        <h3><?php esc_html_e( 'Notification detail', 'codela-commerce-toolkit' ); ?></h3>
                                    </div>
                                    <button type="button" class="cdl-modal-close cdl-webhook-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                    </button>
                                </div>
                                <div class="cdl-modal-body">
                                    <?php foreach ( $group['logs'] as $sub_log ) :
                                        $sub_ch       = $notification_normalize_channel( $notification_meta( $sub_log, '_notify_channel' ) );
                                        $sub_msg      = (string) $sub_log->post_content;
                                        $sub_err      = $notification_meta( $sub_log, '_notify_error' );
                                        $sub_subject  = $notification_meta( $sub_log, '_notify_subject' );
                                        $sub_phone    = $notification_meta( $sub_log, '_notify_phone_masked' );
                                        $sub_ok       = $sub_log->post_status === 'publish';
                                        $sub_label    = $cdl_notify_channel_label[ $sub_ch ] ?? ucfirst( $sub_ch );
                                        $sub_time     = mysql2date( 'd.m.Y H:i:s', $sub_log->post_date );
                                        $sub_recipient_type = sanitize_key( $notification_meta( $sub_log, '_notify_recipient_type' ) );
                                        if ( '' === $sub_recipient_type ) {
                                            $sub_source_lc      = strtolower( $notification_meta( $sub_log, '_notify_source' ) );
                                            $sub_recipient_type = str_contains( $sub_source_lc, '/ admin' ) || str_contains( $sub_source_lc, 'admin' ) ? 'admin' : 'customer';
                                        }
                                        $sub_recipient_label = 'admin' === $sub_recipient_type ? __( 'Admin', 'codela-commerce-toolkit' ) : __( 'Customer', 'codela-commerce-toolkit' );
                                    ?>
                                    <div class="cdl-notify-detail-block">
                                        <div class="cdl-notify-detail-block__head">
                                            <span class="cdl-notify-cell__icon cdl-notify-cell__icon--<?php echo esc_attr( $sub_ch ); ?>"><?php echo wp_kses( (string) ( $cdl_notify_channel_svg[ $sub_ch ] ?? '' ), codela_get_svg_kses_allowed() ); ?></span>
                                            <span class="cdl-notify-detail-block__channel"><?php echo esc_html( $sub_label ); ?> <?php if ( $sub_phone ) : ?><span style="color:var(--cdl-color-mid); font-weight:500;">&rarr; <?php echo esc_html( $sub_phone ); ?></span><?php endif; ?></span>
                                            <span class="cdl-notify-detail-block__recipient cdl-notify-detail-block__recipient--<?php echo esc_attr( 'admin' === $sub_recipient_type ? 'admin' : 'customer' ); ?>"><?php echo esc_html( $sub_recipient_label ); ?></span>
                                            <span class="cdl-notify-detail-block__time"><?php echo esc_html( $sub_time ); ?></span>
                                        </div>
                                        <?php if ( '' !== $sub_subject ) : ?>
                                        <div class="cdl-notify-detail-block__subject"><strong><?php esc_html_e( 'Subject:', 'codela-commerce-toolkit' ); ?></strong> <?php echo esc_html( $sub_subject ); ?></div>
                                        <?php endif; ?>
                                        <div class="cdl-notify-detail-block__msg"><?php echo esc_html( $sub_msg ); ?></div>
                                        <?php if ( '' !== $sub_err ) : ?>
                                        <div class="cdl-notify-detail-block__error"><strong><?php esc_html_e( 'Error:', 'codela-commerce-toolkit' ); ?></strong> <?php echo esc_html( $sub_err ); ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php
$pag_base = add_query_arg( array_filter([
    'page'          => 'codela-commerce-toolkit',
    'view'          => 'brain',
    'tab'           => 'notifications',
    'status_filter' => $filter ?: null,
    '_wpnonce'      => wp_create_nonce( 'codela_notifications_manage_view' ),
]), admin_url( 'admin.php' ) );
codela_render_pagination( $paged, $page_count, $pag_base );
?>

<?php codela_enqueue_inline_script( 'codela-notify-detail-modal', codela_capture_output( static function() { ?>// Notification log row click opens the detail modal. Same pattern as webhooks log.
(function(){
    function moveAndBind(trigger){
        var modalId = trigger.getAttribute('data-modal');
        var modal = document.getElementById(modalId);
        if (!modal) return;
        if (modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }

        trigger.addEventListener('click', function(e){
            // Prevent click on internal links/buttons inside the row from opening the modal.
            if (e.target.closest('a, button, input, select, textarea, label')) return;
            modal.style.display = 'flex';
            void modal.offsetWidth;
            modal.classList.add('is-open');
        });

        modal.addEventListener('click', function(e){
            if (e.target === modal) closeModal(modal);
        });
        modal.querySelectorAll('.cdl-webhook-modal-close').forEach(function(btn){
            btn.addEventListener('click', function(){ closeModal(modal); });
        });
    }
    function closeModal(modal){
        modal.classList.remove('is-open');
        setTimeout(function(){ modal.style.display = 'none'; }, 250);
    }
    document.querySelectorAll('.cdl-log-table-scroll .cdl-notify-detail-trigger').forEach(moveAndBind);
})();<?php } )  ); ?>

</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
