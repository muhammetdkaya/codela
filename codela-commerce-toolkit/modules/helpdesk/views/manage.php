<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
if ( ! defined( 'ABSPATH' ) ) { exit; }
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- This admin view only reads filter and notice query args; mutations use explicit nonces.

if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) ); }
check_admin_referer( 'codela_helpdesk_manage_view' );

$helpdesk_view_nonce_valid = true;
$base_args = [
    'page'     => 'codela-commerce-toolkit',
    'view'     => 'brain',
    'tab'      => 'helpdesk',
    '_wpnonce' => wp_create_nonce( 'codela_helpdesk_manage_view' ),
];
$base_url      = add_query_arg( $base_args, admin_url( 'admin.php' ) );
$status_filter = $helpdesk_view_nonce_valid && isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
if ( ! in_array( $status_filter, [ 'all', 'open', 'answered', 'resolved', 'closed', 'trash' ], true ) ) {
    $status_filter = 'all';
}
$ticket_search = $helpdesk_view_nonce_valid && isset( $_GET['ticket_search'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['ticket_search'] ) ) ) : '';
$ticket_id     = $helpdesk_view_nonce_valid && isset( $_GET['ticket_id'] ) ? absint( wp_unslash( $_GET['ticket_id'] ) ) : 0;
if ( $ticket_id ) {
    $ticket = get_post( $ticket_id );
    if ( ! $ticket || $ticket->post_type !== 'codela_ticket' ) {
        $ticket_id = 0;
    } else {
        $order_id = (int)    get_post_meta( $ticket_id, '_ticket_order_id', true );
        $status   = (string) get_post_meta( $ticket_id, '_ticket_status',   true ) ?: 'open';
        $priority = (string) get_post_meta( $ticket_id, '_ticket_priority', true ) ?: 'normal';
        $type     = (string) get_post_meta( $ticket_id, '_ticket_type', true ) ?: 'support';
        $updated  = (int)    get_post_meta( $ticket_id, '_ticket_last_update', true );
        $user_id  = (int)    $ticket->post_author;
        $user     = $user_id ? get_user_by( 'id', $user_id ) : null;
        $title    = get_the_title( $ticket_id );
        $resolution_note      = (string) get_post_meta( $ticket_id, '_ticket_resolution_note', true );
        $resolution_result    = (string) get_post_meta( $ticket_id, '_ticket_resolution_result', true );
        $resolution_reference = (string) get_post_meta( $ticket_id, '_ticket_resolution_reference', true );

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin view query for ticket comments scoped to a single ticket ID.
        $comments = (array) $wpdb->get_results(
            $wpdb->prepare(
                'SELECT comment_ID, comment_post_ID, comment_author, comment_author_email,
                        comment_date, comment_date_gmt, comment_content, comment_approved,
                        comment_type, user_id
                 FROM ' . $wpdb->comments . '
                 WHERE comment_post_ID = %d AND comment_type = %s
                 ORDER BY comment_date_gmt ASC LIMIT 200',
                $ticket_id,
                'wpc_ticket'
            )
        );
    }
}

function _hd_status_label( $s ) {
    return [
        'answered'                 => __( 'Answered', 'codela-commerce-toolkit' ),
        'in-review'                => __( 'In Review', 'codela-commerce-toolkit' ),
        'approved'                 => __( 'Approved', 'codela-commerce-toolkit' ),
        'awaiting-customer-action' => __( 'Awaiting Customer', 'codela-commerce-toolkit' ),
        'resolved'                 => __( 'Resolved', 'codela-commerce-toolkit' ),
        'rejected'                 => __( 'Rejected', 'codela-commerce-toolkit' ),
        'closed'                   => __( 'Closed', 'codela-commerce-toolkit' ),
    ][ $s ] ?? __( 'Open', 'codela-commerce-toolkit' );
}
function _hd_status_cls( $s ) {
    return [
        'answered'                 => 'answered',
        'in-review'                => 'in-review',
        'approved'                 => 'approved',
        'awaiting-customer-action' => 'awaiting-customer-action',
        'resolved'                 => 'resolved',
        'rejected'                 => 'rejected',
        'closed'                   => 'closed',
    ][ $s ] ?? 'open';
}
function _hd_priority_label( $p ) { return [ 'high' => __( 'High', 'codela-commerce-toolkit' ), 'low' => __( 'Low', 'codela-commerce-toolkit' ) ][ $p ] ?? __( 'Normal', 'codela-commerce-toolkit' ); }
function _hd_priority_cls( $p )  { return [ 'high' => 'high', 'low' => 'low' ][ $p ] ?? 'normal'; }
function _hd_ticket_customer_name( $ticket_id, $user = null ) {
    if ( $user instanceof WP_User ) {
        $profile_name = trim( (string) get_user_meta( $user->ID, 'first_name', true ) . ' ' . (string) get_user_meta( $user->ID, 'last_name', true ) );
        if ( '' !== $profile_name ) {
            return $profile_name;
        }
    }

    $order_id = (int) get_post_meta( absint( $ticket_id ), '_ticket_order_id', true );
    if ( $order_id && function_exists( 'wc_get_order' ) ) {
        $order = wc_get_order( $order_id );
        if ( $order instanceof WC_Order ) {
            $billing_name = trim( (string) $order->get_billing_first_name() . ' ' . (string) $order->get_billing_last_name() );
            if ( '' !== $billing_name ) {
                return $billing_name;
            }
        }
    }

    if ( $user instanceof WP_User ) {
        return (string) $user->display_name;
    }

    return '-';
}
function _hd_ticket_subject( $title ) {
    $title = trim( wp_strip_all_tags( (string) $title ) );
    $title = preg_replace( '/^#?\d+\s*[-:]\s*/', '', $title );
    return '' !== $title ? $title : __( 'Support', 'codela-commerce-toolkit' );
}
function _hd_search_normalize( $value ) {
    $value = wp_strip_all_tags( (string) $value );
    $value = function_exists( 'remove_accents' ) ? remove_accents( $value ) : $value;
    $value = function_exists( 'mb_strtolower' ) ? mb_strtolower( $value, 'UTF-8' ) : strtolower( $value );
    return trim( preg_replace( '/\s+/', ' ', $value ) );
}
function _hd_ticket_matches_search( $ticket_id, $search ) {
    $needle = _hd_search_normalize( $search );
    if ( '' === $needle ) {
        return true;
    }

    $ticket_id = absint( $ticket_id );
    $ticket    = get_post( $ticket_id );
    if ( ! $ticket || 'codela_ticket' !== $ticket->post_type ) {
        return false;
    }

    $user_id  = (int) $ticket->post_author;
    $user     = $user_id ? get_user_by( 'id', $user_id ) : null;
    $order_id = (int) get_post_meta( $ticket_id, '_ticket_order_id', true );
    $status   = (string) get_post_meta( $ticket_id, '_ticket_status', true ) ?: 'open';
    $haystack = _hd_search_normalize(
        implode(
            ' ',
            [
                (string) $ticket->post_title,
                (string) $ticket->post_content,
                _hd_ticket_subject( $ticket->post_title ),
                _hd_ticket_customer_name( $ticket_id, $user ),
                $user instanceof WP_User ? (string) $user->user_email : '',
                $order_id ? '#' . $order_id : '',
                $order_id ? (string) $order_id : '',
                _hd_status_label( $status ),
            ]
        )
    );

    return false !== strpos( $haystack, $needle );
}
function _hd_render_record_empty_state( $title, $text = '', $attrs = [] ) {
    ?>
    <div<?php foreach ( $attrs as $key => $value ) : ?><?php if ( '' === (string) $value ) { continue; } ?> <?php echo esc_attr( $key ); ?>="<?php echo esc_attr( $value ); ?>"<?php endforeach; ?> class="cdl-record-empty">
        <div class="cdl-record-empty-visual" aria-hidden="true">
            <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M11 15.5A6.5 6.5 0 0 1 17.5 9h13A6.5 6.5 0 0 1 37 15.5v8A6.5 6.5 0 0 1 30.5 30H24l-8 6v-6.4a6.5 6.5 0 0 1-5-6.3v-7.8Z"></path>
                <path d="M18 18h12"></path>
                <path d="M18 23h8"></path>
            </svg>
        </div>
        <div class="cdl-record-empty-title"><?php echo esc_html( $title ); ?></div>
        <?php if ( '' !== $text ) : ?>
            <div class="cdl-record-empty-text"><?php echo esc_html( $text ); ?></div>
        <?php endif; ?>
    </div>
    <?php
}
function _hd_record_time_label( $timestamp ) {
    $timestamp = absint( $timestamp );
    if ( ! $timestamp ) {
        return '-';
    }

    $now        = time();
    $diff       = $now - $timestamp;
    $today      = wp_date( 'Y-m-d' );
    $date       = wp_date( 'Y-m-d', $timestamp );
    $yesterday  = wp_date( 'Y-m-d', $now - DAY_IN_SECONDS );

    if ( $date === $today ) {
        return wp_date( 'H:i', $timestamp );
    }

    if ( $date === $yesterday ) {
        return __( 'Yesterday', 'codela-commerce-toolkit' );
    }

    if ( $diff < 7 * DAY_IN_SECONDS ) {
        // day name: Monday, Tuesday…
        return wp_date( 'l', $timestamp );
    }

    if ( $diff < 14 * DAY_IN_SECONDS ) {
        return __( 'Last week', 'codela-commerce-toolkit' );
    }

    if ( wp_date( 'Y-m', $timestamp ) === wp_date( 'Y-m' ) ) {
        return __( 'This month', 'codela-commerce-toolkit' );
    }

    $last_month = wp_date( 'Y-m', $now - 30 * DAY_IN_SECONDS );
    if ( wp_date( 'Y-m', $timestamp ) === $last_month ) {
        return __( 'Last month', 'codela-commerce-toolkit' );
    }

    return wp_date( 'd.m.Y', $timestamp );
}
function _hd_filter_statuses( $status = null ) {
    return [
        'open'                     => [ 'open', 'in-review', 'approved', 'awaiting-customer-action' ],
        'answered'                 => [ 'answered' ],
        'resolved'                 => [ 'resolved' ],
        'closed'                   => [ 'closed', 'rejected' ],
    ][ $status ] ?? [];
}
function _hd_attachment_url( $ticket_id, $attachment_id ) {
    return add_query_arg(
        [
            'action'        => 'codela_helpdesk_attachment',
            'ticket_id'     => absint( $ticket_id ),
            'attachment_id' => absint( $attachment_id ),
            '_wpnonce'      => wp_create_nonce( 'codela_helpdesk_attachment' ),
        ],
        admin_url( 'admin-post.php' )
    );
}
function _hd_status_action_button( $ticket_id, $target_status, $label, $style = '' ) {
    $styles = [
        'neutral' => 'background:rgba(0,0,0,0.05); color:var(--cdl-color-dark)!important; border:none;',
        'info'    => 'background:rgba(0,113,227,0.1); color:var(--cdl-blue)!important; border:none;',
        'success' => 'background:rgba(52,199,89,0.12); color:var(--cdl-green)!important; border:none;',
        'warn'    => 'background:rgba(245,158,11,0.12); color:#b45309!important; border:none;',
        'danger'  => 'background:rgba(255,59,48,0.1); color:var(--cdl-red)!important; border:none;',
    ];
    $style_attr = $styles[ $style ] ?? $styles['neutral'];
    ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
        <input type="hidden" name="action" value="codela_helpdesk_update_status">
        <input type="hidden" name="ticket_id" value="<?php echo esc_attr( $ticket_id ); ?>">
        <input type="hidden" name="target_status" value="<?php echo esc_attr( $target_status ); ?>">
        <input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'codela_helpdesk_status' ) ); ?>">
        <button type="submit" class="cdl-btn-secondary" style="height:32px; <?php echo esc_attr( $style_attr ); ?>">
            <?php echo esc_html( $label ); ?>
        </button>
    </form>
    <?php
}

function _hd_count( $status = null ) {
    $args = [ 'post_type' => 'codela_ticket', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ];
    $status_values = _hd_filter_statuses( $status );
    if ( ! empty( $status_values ) ) {
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin KPI counts intentionally filter tickets by stored status meta.
        $args['meta_query'] = [ [ 'key' => '_ticket_status', 'value' => $status_values, 'compare' => 'IN' ] ];
    }
    return (int) ( new WP_Query( $args ) )->found_posts;
}
$cnt_open = _hd_count( 'open' );
?>

<?php codela_enqueue_inline_style( 'codela-inline-style-692f4f6dd4', codela_capture_output( static function() { ?>.wphd-page { margin-top: 0; padding-top: 0; }
.wphd-stack { display:flex; flex-direction:column; gap:16px; }
.wphd-card { margin:0 !important; }

.wphd-badge { display:inline-flex; align-items:center; gap:6px; font-size:11px; font-weight:700; padding:4px 10px; border-radius:20px; white-space:nowrap; text-transform:uppercase; letter-spacing:0.5px; }
.wphd-badge svg { width:12px; height:12px; flex:0 0 auto; }
.wphd-badge.open { background:rgba(52,199,89,0.1); color:var(--cdl-green); }
.wphd-badge.answered { background:rgba(0,113,227,0.1); color:var(--cdl-blue); }
.wphd-badge.in-review { background:rgba(124,58,237,0.1); color:#7c3aed; }
.wphd-badge.approved { background:rgba(16,185,129,0.12); color:#047857; }
.wphd-badge.awaiting-customer-action { background:rgba(245,158,11,0.14); color:#b45309; }
.wphd-badge.resolved { background:rgba(107,114,128,0.12); color:#4b5563; }
.wphd-badge.rejected { background:rgba(255,59,48,0.1); color:var(--cdl-red); }
.wphd-badge.closed { background:rgba(0,0,0,0.05); color:var(--cdl-color-mid); }
.wphd-badge.trash { background:rgba(255,59,48,0.1); color:var(--cdl-red); }
.wphd-badge.high { background:rgba(255,59,48,0.1); color:var(--cdl-red); }
.wphd-badge.low { background:rgba(0,0,0,0.05); color:var(--cdl-color-mid); }
.wphd-badge.normal { background:rgba(0,0,0,0.05); color:var(--cdl-color-dark); }

.wphd-detail-top {
    display:flex;
    align-items:center;
    gap:12px;
    padding:12px 20px;
    background:rgba(0,0,0,0.02);
    border-bottom:1px solid var(--cdl-border-soft);
}
.wphd-detail-meta {
    display:flex;
    align-items:center;
    justify-content:center;
    flex-wrap:wrap;
    gap:8px;
    flex:1;
    text-align:center;
}
.wphd-detail-actions {
    display:flex;
    align-items:center;
    justify-content:flex-end;
    gap:8px;
    flex-shrink:0;
}
.wphd-action-drop { position:relative; display:inline-flex; }
.wphd-action-drop-btn {
    display:inline-flex; align-items:center; gap:6px;
    height:32px; padding:0 14px;
    background:rgba(0,113,227,0.08); color:var(--cdl-blue);
    border:none; border-radius:8px; font-size:12px; font-weight:600;
    cursor:pointer; transition:background 0.15s; white-space:nowrap;
}
.wphd-action-drop-btn:hover { background:rgba(0,113,227,0.14); }
.wphd-action-drop-btn .drop-chevron { transition:transform 0.2s; }
.wphd-action-drop.is-open .wphd-action-drop-btn .drop-chevron { transform:rotate(180deg); }
.wphd-action-menu {
    position:absolute; top:calc(100% + 6px); right:0; z-index:99999;
    background:#fff; border:1px solid rgba(0,0,0,0.1);
    border-radius:12px; padding:6px;
    box-shadow:0 8px 28px rgba(0,0,0,0.13);
    min-width:195px;
    opacity:0; transform:translateY(-6px) scale(0.97);
    pointer-events:none;
    transition:opacity 0.18s ease, transform 0.18s ease;
}
.wphd-action-drop.is-open .wphd-action-menu {
    opacity:1; transform:translateY(0) scale(1); pointer-events:auto;
}
.wphd-action-menu form { margin:0; }
.wphd-action-menu-item {
    display:flex; align-items:center; gap:10px;
    width:100%; padding:9px 12px;
    border:none; background:transparent; border-radius:8px;
    font-size:12px; font-weight:600; cursor:pointer;
    text-align:left; transition:background 0.12s; white-space:nowrap;
}
.wphd-action-menu-item:hover { background:rgba(0,0,0,0.04); }
.wphd-action-menu-item svg { flex-shrink:0; }
.wphd-action-menu-item.item-neutral { color:var(--cdl-color-dark); }
.wphd-action-menu-item.item-info    { color:var(--cdl-blue); }
.wphd-action-menu-item.item-success { color:#047857; }
.wphd-action-menu-item.item-warn    { color:#b45309; }
.wphd-action-menu-item.item-danger  { color:var(--cdl-red); }
.wphd-action-menu-sep { height:1px; background:rgba(0,0,0,0.07); margin:4px 6px; }
.wphd-del-btn {
    display:inline-flex; align-items:center; justify-content:center;
    height:32px; width:32px; border:none; border-radius:8px;
    background:rgba(255,59,48,0.08); color:var(--cdl-red);
    cursor:pointer; transition:background 0.15s;
}
.wphd-del-btn:hover { background:rgba(255,59,48,0.18); }
.wphd-detail-summary {
    display:flex;
    align-items:center;
    flex-wrap:wrap;
    gap:8px 12px;
    margin-top:10px;
    font-size:12px;
    color:var(--cdl-color-mid);
}
.wphd-detail-summary a {
    color:var(--cdl-blue);
    text-decoration:none;
    font-weight:600;
}
.wphd-sep { color:var(--cdl-color-light); }

.wphd-adm-thread { display:flex; flex-direction:column; gap:16px; padding:20px; background:rgba(0,0,0,0.01); border-radius:var(--cdl-radius); border:1px solid var(--cdl-border-soft); min-height:80px; max-height:500px; overflow-y:auto; }
.wphd-adm-msg { display:flex; flex-direction:column; max-width:80%; }
.wphd-adm-msg.admin-side { align-self:flex-end; align-items:flex-end; }
.wphd-adm-msg.client-side { align-self:flex-start; align-items:flex-start; }
.wphd-adm-bubble { padding:14px 18px; border-radius:18px; font-size:13px; line-height:1.5; word-wrap:break-word; box-shadow:var(--glass-shadow); }
.wphd-adm-msg.admin-side .wphd-adm-bubble { background:var(--cdl-blue); color:#ffffff; border-bottom-right-radius:4px; }
.wphd-adm-msg.client-side .wphd-adm-bubble { background:var(--glass-bg); color:var(--cdl-color-dark); border-bottom-left-radius:4px; border:1px solid rgba(255,255,255,0.5); backdrop-filter:var(--glass-blur); }
    .wphd-adm-meta { font-size:11px; color:var(--cdl-color-mid); margin-top:6px; padding:0 4px; }

    .wphd-loadmore-wrap { margin-top:16px; text-align:center; }

    @media (max-width: 782px) {
        .wphd-detail-top { padding: 10px 14px; gap: 8px; flex-wrap:wrap; }
        .wphd-detail-meta { gap: 6px; }
        .wphd-badge { font-size: 10px !important; padding: 3px 8px !important; }
        .wphd-action-menu { right: auto; left: 0; }
        .wphd-adm-thread { max-height: 340px; padding: 12px; }
        .wphd-adm-msg { max-width: 90%; }
    }<?php } )  ); ?>

<div class="wphd-page cdl-record-page">

<?php // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin notice flags do not mutate data on this screen. ?>
<?php $helpdesk_deleted = $helpdesk_view_nonce_valid && ! empty( sanitize_text_field( wp_unslash( $_GET['deleted'] ?? '' ) ) ); ?>
<?php if ( $helpdesk_deleted ) : ?>
    <?php codela_render_admin_toast( __( 'Request moved to trash.', 'codela-commerce-toolkit' ), __( 'The support list has been updated.', 'codela-commerce-toolkit' ), [ 'clean_params' => [ 'deleted', '_wpnonce' ] ] ); ?>
<?php endif; ?>
<?php $helpdesk_restored = $helpdesk_view_nonce_valid && ! empty( sanitize_text_field( wp_unslash( $_GET['restored'] ?? '' ) ) ); ?>
<?php if ( $helpdesk_restored ) : ?>
    <?php codela_render_admin_toast( __( 'Request restored.', 'codela-commerce-toolkit' ), __( 'The support list has been updated.', 'codela-commerce-toolkit' ), [ 'clean_params' => [ 'restored', '_wpnonce' ] ] ); ?>
<?php endif; ?>
<?php $helpdesk_purged = $helpdesk_view_nonce_valid && ! empty( sanitize_text_field( wp_unslash( $_GET['purged'] ?? '' ) ) ); ?>
<?php if ( $helpdesk_purged ) : ?>
    <?php codela_render_admin_toast( __( 'Request permanently deleted.', 'codela-commerce-toolkit' ), __( 'The support list has been updated.', 'codela-commerce-toolkit' ), [ 'clean_params' => [ 'purged', '_wpnonce' ] ] ); ?>
<?php endif; ?>
<?php $helpdesk_admin_notice = $helpdesk_view_nonce_valid ? sanitize_key( wp_unslash( $_GET['codela_helpdesk_admin_notice'] ?? '' ) ) : ''; ?>
<?php if ( $helpdesk_admin_notice ) : ?>
    <?php
    $helpdesk_admin_notice_messages = [
        'invalid_request' => __( 'The selected support request could not be found.', 'codela-commerce-toolkit' ),
        'invalid_nonce'   => __( 'Your session expired. Please refresh the page and try again.', 'codela-commerce-toolkit' ),
        'missing_fields'  => __( 'Please fill in the required fields and select at least one request.', 'codela-commerce-toolkit' ),
        'closed_ticket'   => __( 'This support request is already closed and cannot receive a reply.', 'codela-commerce-toolkit' ),
        'invalid_status'  => __( 'The selected support status is not available.', 'codela-commerce-toolkit' ),
        'save_failed'     => __( 'The support request could not be updated. Please try again.', 'codela-commerce-toolkit' ),
        'invalid_ticket'  => __( 'The selected support request could not be found.', 'codela-commerce-toolkit' ),
        'invalid_resolution_note' => __( 'Please enter a resolution note before saving.', 'codela-commerce-toolkit' ),
        'terminal_ticket_status' => __( 'This support request is already closed and cannot receive a reply.', 'codela-commerce-toolkit' ),
        'ticket_reply_insert_failed' => __( 'The reply could not be saved. Please try again.', 'codela-commerce-toolkit' ),
        'attachment_ignored' => __( 'The message was saved, but one or more attachments could not be uploaded. Use JPG, PNG, GIF, or WebP images under 5 MB.', 'codela-commerce-toolkit' ),
    ];
    codela_render_admin_toast(
        __( 'Support action failed.', 'codela-commerce-toolkit' ),
        $helpdesk_admin_notice_messages[ $helpdesk_admin_notice ] ?? __( 'The support action could not be completed. Please try again.', 'codela-commerce-toolkit' ),
        [ 'clean_params' => [ 'codela_helpdesk_admin_notice' ] ]
    );
    ?>
<?php endif; ?>
<?php // phpcs:enable WordPress.Security.NonceVerification.Recommended ?>

<?php
if ( $ticket_id ) :
?>
    <div class="wphd-stack">
        <div class="cdl-card cdl-mb-4 wphd-card" style="padding:0; overflow:hidden;">
            <div class="wphd-detail-top">
                <a href="<?php echo esc_url( add_query_arg( array_filter( [ 'status' => $status_filter, 'ticket_search' => $ticket_search ] ), $base_url ) ); ?>"
                   style="display:inline-flex; align-items:center; gap:8px; height:32px; padding:0 14px; background:rgba(0,0,0,0.05); color:var(--cdl-color-dark); border-radius:8px; font-size:12px; font-weight:600; text-decoration:none; transition:var(--cdl-transition); flex-shrink:0;">
                    &larr; <?php esc_html_e( 'Back to List', 'codela-commerce-toolkit' ); ?>
                </a>

                <div class="wphd-detail-meta">
                    <span class="wphd-badge <?php echo esc_attr( _hd_status_cls( $status ) ); ?>">
                        <svg viewBox="0 0 8 8"><circle cx="4" cy="4" r="4" fill="currentColor"/></svg>
                        <?php echo esc_html( _hd_status_label( $status ) ); ?>
                    </span>

                    <span class="wphd-badge <?php echo esc_attr( _hd_priority_cls( $priority ) ); ?>">
                        <?php echo esc_html( _hd_priority_label( $priority ) ); ?>
                    </span>

                    <span class="wphd-badge normal">
                        <?php esc_html_e( 'Type:', 'codela-commerce-toolkit' ); ?> <?php echo esc_html( [ 'return' => __( 'Return', 'codela-commerce-toolkit' ), 'exchange' => __( 'Exchange', 'codela-commerce-toolkit' ), 'support' => __( 'Support', 'codela-commerce-toolkit' ) ][ $type ] ?? __( 'Support', 'codela-commerce-toolkit' ) ); ?>
                    </span>
                </div>

                <div class="wphd-detail-actions">
                    <div class="wphd-action-drop" id="wphd-action-drop">
                        <button type="button" class="wphd-action-drop-btn" id="wphd-action-drop-btn">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/></svg>
                            <?php esc_html_e( 'Actions', 'codela-commerce-toolkit' ); ?>
                            <svg class="drop-chevron" viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                        <div class="wphd-action-menu" id="wphd-action-menu">
                            <button type="button" class="wphd-action-menu-item item-info" data-wphd-open-resolution-note>
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.1 2.1 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                <?php esc_html_e( 'Resolution Note', 'codela-commerce-toolkit' ); ?>
                            </button>
                            <?php if ( ! in_array( $status, [ 'closed', 'resolved', 'rejected' ], true ) ) : ?>
                            <div class="wphd-action-menu-sep"></div>
                            <?php if ( $status !== 'approved' ) : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="codela_helpdesk_update_status"><input type="hidden" name="ticket_id" value="<?php echo esc_attr($ticket_id); ?>"><input type="hidden" name="target_status" value="approved"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('codela_helpdesk_status')); ?>"><button type="submit" class="wphd-action-menu-item item-success"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><polyline points="20 6 9 17 4 12"/></svg><?php esc_html_e('Approve','codela-commerce-toolkit'); ?></button></form><?php endif; ?>
                            <?php if ( $status !== 'rejected' ) : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="codela_helpdesk_update_status"><input type="hidden" name="ticket_id" value="<?php echo esc_attr($ticket_id); ?>"><input type="hidden" name="target_status" value="rejected"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('codela_helpdesk_status')); ?>"><button type="submit" class="wphd-action-menu-item item-danger"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg><?php esc_html_e('Reject','codela-commerce-toolkit'); ?></button></form><?php endif; ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-codela-confirm="<?php echo esc_attr__( 'Are you sure you want to close this request?', 'codela-commerce-toolkit' ); ?>"><input type="hidden" name="action" value="codela_helpdesk_close_ticket"><input type="hidden" name="ticket_id" value="<?php echo esc_attr($ticket_id); ?>"><input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('codela_helpdesk_admin_close')); ?>"><button type="submit" class="wphd-action-menu-item item-neutral"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg><?php esc_html_e('Close','codela-commerce-toolkit'); ?></button></form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-codela-confirm="<?php echo esc_attr__( 'This request will be deleted. Are you sure?', 'codela-commerce-toolkit' ); ?>" style="margin:0;">
                        <input type="hidden" name="action" value="codela_helpdesk_delete_ticket">
                        <input type="hidden" name="ticket_id" value="<?php echo esc_attr($ticket_id); ?>">
                        <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('codela_helpdesk_delete')); ?>">
                        <button type="submit" class="wphd-del-btn" title="<?php esc_attr_e('Delete','codela-commerce-toolkit'); ?>" aria-label="<?php esc_attr_e('Delete','codela-commerce-toolkit'); ?>">
                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true" focusable="false"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                        </button>
                    </form>
                </div>
            </div>

            <div style="padding:20px 24px 22px;">
                <?php if ( $title ) : ?>
                    <h2 style="font-size:22px; font-weight:700; color:var(--cdl-color-dark); margin:0; letter-spacing:-0.5px;">
                        <?php echo esc_html( $title ); ?>
                    </h2>
                <?php endif; ?>

                <div class="wphd-detail-summary">
                    <?php if ( $user ) : ?>
                        <span><strong><?php esc_html_e( 'Customer:', 'codela-commerce-toolkit' ); ?></strong> <?php echo esc_html( _hd_ticket_customer_name( $ticket_id, $user ) ); ?></span>
                    <?php endif; ?>

                    <?php if ( $order_id ) : ?>
                        <span class="wphd-sep">&bull;</span>
                        <a href="<?php echo esc_url( admin_url( 'post.php?post=' . $order_id . '&action=edit' ) ); ?>" target="_blank">
                            <?php /* translators: %d: order ID. */ printf( esc_html__( 'Order #%d', 'codela-commerce-toolkit' ), absint( $order_id ) ); ?> &nearr;
                        </a>
                    <?php endif; ?>

                    <?php if ( $updated ) : ?>
                        <span class="wphd-sep">&bull;</span>
                        <span><strong><?php esc_html_e( 'Last Updated:', 'codela-commerce-toolkit' ); ?></strong> <?php echo esc_html( wp_date('d.m.Y H:i', $updated) ); ?></span>
                    <?php endif; ?>
                </div>

                <?php if ( in_array( $type, [ 'return', 'exchange' ], true ) ) :
                    $rma_reason = (string) get_post_meta( $ticket_id, '_rma_reason', true );
                    $rma_items  = get_post_meta( $ticket_id, '_rma_items', true );
                    if ( ! is_array( $rma_items ) ) $rma_items = [];

                    if ( $rma_reason || ! empty( $rma_items ) ) :
                ?>
                <div style="margin-top:20px; padding-top:20px; border-top:1px dashed rgba(0,0,0,0.1);">
                    <h3 style="font-size:13px; font-weight:700; color:var(--cdl-color-dark); margin:0 0 12px 0; display:flex; align-items:center; gap:8px;">
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="var(--cdl-blue)" stroke-width="2.5" stroke-linecap="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                        <?php esc_html_e( 'Return / Exchange Details', 'codela-commerce-toolkit' ); ?>
                    </h3>

                    <div style="font-size:13px; color:var(--cdl-color-dark); background:rgba(0,0,0,0.02); padding:16px; border-radius:12px; border:1px solid var(--cdl-border-soft);">
                        <?php if ( $rma_reason ) : ?>
                            <p style="margin:0 0 10px 0;"><strong><?php esc_html_e( 'Reason:', 'codela-commerce-toolkit' ); ?></strong> <?php echo esc_html( $rma_reason ); ?></p>
                        <?php endif; ?>

                        <?php if ( ! empty( $rma_items ) ) : ?>
                            <p style="margin:0 0 6px 0;"><strong><?php esc_html_e( 'Products:', 'codela-commerce-toolkit' ); ?></strong></p>
                            <ul style="margin:0; padding-left:20px; color:var(--cdl-color-mid);">
                                <?php foreach ( $rma_items as $ri ) : ?>
                                    <li style="margin-bottom:4px;"><?php echo esc_html( (string)($ri['name'] ?? '') ); ?> <strong style="color:var(--cdl-color-dark);">&times; <?php echo esc_html( (int)($ri['qty'] ?? 1) ); ?></strong></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; endif; ?>

                <div id="wphd-resolution-modal" class="cdl-modal-overlay">
                    <div class="cdl-modal-card" style="max-width: 520px;">
                        <div class="cdl-modal-header" style="border-bottom: none; padding-bottom: 0;">
                            <div class="cdl-modal-title-group" style="flex-direction: column; align-items: flex-start; gap: 4px;">
                                <h3 style="font-size: 20px; font-weight: 700; color: #0f172a; margin: 0;"><?php esc_html_e( 'Resolution Note', 'codela-commerce-toolkit' ); ?></h3>
                                <span style="font-size: 13px; color: #64748b;"><?php esc_html_e( 'Add a short internal resolution summary for the current step.', 'codela-commerce-toolkit' ); ?></span>
                            </div>
                            <button type="button" id="wphd-resolution-close" class="cdl-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                            </button>
                        </div>
                        <div class="cdl-modal-body" style="padding-top: 20px;">
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
                                <input type="hidden" name="action" value="codela_helpdesk_save_resolution_note">
                                <input type="hidden" name="ticket_id" value="<?php echo esc_attr( $ticket_id ); ?>">
                                <input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'codela_helpdesk_note' ) ); ?>">
                                <div style="display:grid; grid-template-columns:1.1fr 1fr; gap:10px; margin-bottom:10px;">
                                    <select name="resolution_result" class="cdl-input">
                                        <option value=""><?php esc_html_e( 'Select outcome', 'codela-commerce-toolkit' ); ?></option>
                                        <option value="refund" <?php selected( $resolution_result, 'refund' ); ?>><?php esc_html_e( 'Refund Issued', 'codela-commerce-toolkit' ); ?></option>
                                        <option value="exchange" <?php selected( $resolution_result, 'exchange' ); ?>><?php esc_html_e( 'Exchange Prepared', 'codela-commerce-toolkit' ); ?></option>
                                        <option value="store-credit" <?php selected( $resolution_result, 'store-credit' ); ?>><?php esc_html_e( 'Store Credit Added', 'codela-commerce-toolkit' ); ?></option>
                                        <option value="manual" <?php selected( $resolution_result, 'manual' ); ?>><?php esc_html_e( 'Manual Resolution', 'codela-commerce-toolkit' ); ?></option>
                                    </select>
                                    <input type="text" name="resolution_reference" class="cdl-input" value="<?php echo esc_attr( $resolution_reference ); ?>" placeholder="<?php echo esc_attr__( 'Reference / refund ID / cargo no', 'codela-commerce-toolkit' ); ?>">
                                </div>
                                <textarea name="resolution_note" rows="4" class="cdl-textarea" placeholder="<?php echo esc_attr__( 'Add a short internal resolution summary for the current step.', 'codela-commerce-toolkit' ); ?>"><?php echo esc_textarea( $resolution_note ); ?></textarea>
                                <div style="margin-top:14px; display:flex; justify-content:flex-end;">
                                    <button type="submit" class="codela-btn codela-btn--save"><?php esc_html_e( 'Save Note', 'codela-commerce-toolkit' ); ?></button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <?php $attachment_ids = get_post_meta( $ticket_id, '_ticket_attachments', true ); ?>
                <?php if ( is_array( $attachment_ids ) && ! empty( $attachment_ids ) ) : ?>
                <div style="margin-top:20px; padding-top:20px; border-top:1px dashed rgba(0,0,0,0.1);">
                    <h3 style="font-size:13px; font-weight:700; color:var(--cdl-color-dark); margin:0 0 12px 0;">
                        <?php esc_html_e( 'Customer Attachments', 'codela-commerce-toolkit' ); ?>
                    </h3>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(120px,1fr)); gap:10px;">
                        <?php foreach ( $attachment_ids as $attachment_id ) : ?>
                            <?php
                            $attachment_id = absint( $attachment_id );
                            if ( ! $attachment_id ) {
                                continue;
                            }
                            $full_url  = _hd_attachment_url( $ticket_id, $attachment_id );
                            $thumb_url = $full_url;
                            if ( ! $full_url ) {
                                continue;
                            }
                            ?>
                            <a href="<?php echo esc_url( $full_url ); ?>" target="_blank" rel="noopener noreferrer" style="display:block; border-radius:12px; overflow:hidden; border:1px solid var(--cdl-border-soft); background:rgba(0,0,0,0.02); min-height:110px;">
                                <?php if ( $thumb_url ) : ?>
                                    <img src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php echo esc_attr__( 'Ticket attachment', 'codela-commerce-toolkit' ); ?>" style="display:block; width:100%; height:100%; object-fit:cover; aspect-ratio:1/1;">
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div style="margin-top:20px; padding-top:20px; border-top:1px dashed rgba(0,0,0,0.1);">
                    <h3 style="font-size:13px; font-weight:700; color:var(--cdl-color-dark); margin:0 0 12px 0;">
                        <?php esc_html_e( 'Conversation', 'codela-commerce-toolkit' ); ?>
                    </h3>
                    <div class="wphd-adm-thread">
                        <?php if ( empty( $comments ) ) : ?>
                            <div style="color:var(--cdl-color-mid); font-size:13px;">
                                <?php esc_html_e( 'No messages yet.', 'codela-commerce-toolkit' ); ?>
                            </div>
                        <?php else : ?>
                            <?php foreach ( $comments as $comment ) : ?>
                                <?php $is_admin_message = (int) $comment->user_id > 0 && user_can( (int) $comment->user_id, 'manage_options' ); ?>
                                <div class="wphd-adm-msg <?php echo esc_attr( $is_admin_message ? 'admin-side' : 'client-side' ); ?>">
                                    <div class="wphd-adm-bubble">
                                        <?php echo wp_kses_post( wpautop( $comment->comment_content ) ); ?>
                                    </div>
                                    <div class="wphd-adm-meta">
                                        <?php echo esc_html( $is_admin_message ? ( $comment->comment_author ?: __( 'Admin', 'codela-commerce-toolkit' ) ) : _hd_ticket_customer_name( $ticket_id, $user ) ); ?>
                                        &bull;
                                        <?php echo esc_html( wp_date( 'd.m.Y H:i', strtotime( $comment->comment_date_gmt . ' GMT' ) ) ); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ( ! in_array( $status, [ 'closed', 'resolved', 'rejected' ], true ) ) : ?>
                <div style="margin-top:20px;">
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="cdl-helpdesk-reply-form">
                        <input type="hidden" name="action" value="codela_helpdesk_reply_ticket">
                        <input type="hidden" name="ticket_id" value="<?php echo esc_attr( $ticket_id ); ?>">
                        <input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'codela_helpdesk_admin_reply' ) ); ?>">
                        <textarea name="message" rows="4" required maxlength="5000" class="cdl-helpdesk-reply-textarea" placeholder="<?php echo esc_attr__( 'Write a reply to the customer...', 'codela-commerce-toolkit' ); ?>"></textarea>
                        <div class="cdl-helpdesk-reply-tools">
                            <label class="cdl-helpdesk-file-picker">
                                <input type="file" name="ticket_attachments[]" accept=".jpg,.jpeg,.jpe,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp" multiple class="cdl-helpdesk-file-input">
                                <span class="cdl-helpdesk-file-button">
                                    <?php echo wp_kses_post( codela_render_icon( 'upload' ) ); ?>
                                    <span><?php esc_html_e( 'Add More Photos', 'codela-commerce-toolkit' ); ?></span>
                                </span>
                                <span class="cdl-helpdesk-file-text" data-empty="<?php echo esc_attr__( 'You can upload up to 3 additional images with your reply.', 'codela-commerce-toolkit' ); ?>">
                                    <?php esc_html_e( 'You can upload up to 3 additional images with your reply.', 'codela-commerce-toolkit' ); ?>
                                </span>
                            </label>
                            <button type="submit" class="codela-btn cdl-helpdesk-send-btn">
                                <?php echo wp_kses_post( codela_render_icon( 'send' ) ); ?>
                                <span><?php esc_html_e( 'Send Reply', 'codela-commerce-toolkit' ); ?></span>
                            </button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php else :
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin pagination and routing arguments do not mutate data on this screen.
    $paged       = $helpdesk_view_nonce_valid ? max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ) : 1;
    $per_page    = 10;
    $hd_base_args = [
        'page'   => sanitize_key( wp_unslash( $_GET['page'] ?? 'codela-commerce-toolkit' ) ),
        'view'   => 'brain',
        'tab'    => sanitize_key( wp_unslash( $_GET['tab'] ?? 'helpdesk' ) ),
        'status' => $status_filter,
        '_wpnonce' => wp_create_nonce( 'codela_helpdesk_manage_view' ),
    ];
    if ( '' !== $ticket_search ) {
        $hd_base_args['ticket_search'] = $ticket_search;
    }
    $hd_base_url = add_query_arg( $hd_base_args, admin_url( 'admin.php' ) );
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    // Pinned tickets — always shown first (no pagination, max 20).
    $hd_pinned_args = [
        'post_type'      => 'codela_ticket',
        'posts_per_page' => 20,
        'paged'          => 1,
        'orderby'        => 'modified',
        'order'          => 'DESC',
        'post_status'    => 'publish',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        'meta_query'     => [ [ 'key' => '_ticket_pinned', 'value' => '1', 'compare' => '=' ] ],
    ];
    $hd_pinned_ids = ( 'trash' !== $status_filter ) ? get_posts( array_merge( $hd_pinned_args, [ 'fields' => 'ids' ] ) ) : [];
    $hd_pinned_ids = array_map( 'intval', (array) $hd_pinned_ids );

    $hd_q_args = [
        'post_type'      => 'codela_ticket',
        'posts_per_page' => $per_page,
        'paged'          => $paged,
        'orderby'        => 'modified',
        'order'          => 'DESC',
    ];
    if ( ! empty( $hd_pinned_ids ) ) {
        // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Excludes the bounded pinned-ticket set (capped at 20 rows above) so pinned rows are not duplicated in the main list.
        $hd_q_args['post__not_in'] = $hd_pinned_ids;
    }
    if ( $status_filter === 'trash' ) {
        $hd_q_args['post_status'] = 'trash';
    } else {
        $hd_q_args['post_status'] = 'publish';
        if ( $status_filter !== 'all' ) {
            $hd_status_values = _hd_filter_statuses( $status_filter );
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin ticket list intentionally filters by stored support status meta.
            $hd_q_args['meta_query'] = [ [ 'key' => '_ticket_status', 'value' => $hd_status_values, 'compare' => 'IN' ] ];
        }
    }
    if ( '' !== $ticket_search ) {
        $hd_search_args                   = $hd_q_args;
        $hd_search_args['posts_per_page'] = -1;
        $hd_search_args['paged']          = 1;
        $hd_search_args['fields']         = 'ids';
        $hd_search_args['no_found_rows']  = true;
        $hd_candidate_ids                 = get_posts( $hd_search_args );
        $hd_matching_ids                  = [];
        foreach ( $hd_candidate_ids as $candidate_id ) {
            if ( _hd_ticket_matches_search( (int) $candidate_id, $ticket_search ) ) {
                $hd_matching_ids[] = (int) $candidate_id;
            }
        }
        $hd_q_args['post__in'] = $hd_matching_ids ?: [ 0 ];
    }
    // "open" status tickets always appear first within any filter view (after
    // pinned rows). A one-shot posts_clauses filter injects a CASE expression
    // into ORDER BY so the single query + pagination remain intact.
    // phpcs:ignore WordPress.DB.SlowDBQuery
    $hd_open_first_cb = static function( array $clauses ) use ( &$hd_open_first_cb ): array {
        global $wpdb;
        // Join the status meta once, aliased to avoid conflicts.
        $clauses['join'] .= " LEFT JOIN {$wpdb->postmeta} AS _hd_st ON (_hd_st.post_id = {$wpdb->posts}.ID AND _hd_st.meta_key = '_ticket_status')";
        // Open tickets → 0 (first), everything else → 1.
        $clauses['orderby'] = "CASE WHEN _hd_st.meta_value = 'open' THEN 0 ELSE 1 END ASC, " . $clauses['orderby'];
        remove_filter( 'posts_clauses', $hd_open_first_cb );
        return $clauses;
    };
    if ( 'trash' !== $status_filter ) {
        add_filter( 'posts_clauses', $hd_open_first_cb );
    }
    $q = new WP_Query( $hd_q_args );
    remove_filter( 'posts_clauses', $hd_open_first_cb ); // safety: remove if query didn't fire.
    $hd_total_pages = max( 1, $q->max_num_pages );
?>
    <?php
    // "open" filter = all active/ongoing tickets (open + in-review + approved +
    // awaiting-customer-action). The label is "Active" so the name reflects the
    // real content. A separate badge shows only the truly unread count (status
    // exactly "open" = needs admin reply) so the user can tell at a glance.
    $hd_record_filters = [
        'all'      => __( 'All', 'codela-commerce-toolkit' ),
        'open'     => __( 'Active', 'codela-commerce-toolkit' ),
        'answered' => __( 'Answered', 'codela-commerce-toolkit' ),
        'resolved' => __( 'Resolved', 'codela-commerce-toolkit' ),
        'closed'   => __( 'Closed', 'codela-commerce-toolkit' ),
    ];
    ?>
    <div class="cdl-record-panel cdl-record-panel--support" data-cdl-record-panel="support">
        <div class="cdl-record-filters">
            <div class="cdl-record-filter-tabs">
                <span class="cdl-record-filter-ind" aria-hidden="true"></span>
                <?php foreach ( $hd_record_filters as $filter_key => $filter_label ) : ?>
                    <?php
                    // Badge: only on the "Active" tab, only count truly unread
                    // tickets (status = "open" = awaiting admin reply).
                    $filter_count = 'open' === $filter_key ? $cnt_open : 0;
                    $filter_args  = [ 'status' => $filter_key ];
                    if ( '' !== $ticket_search ) {
                        $filter_args['ticket_search'] = $ticket_search;
                    }
                    $filter_url = add_query_arg( $filter_args, $base_url );
                    ?>
                    <a href="<?php echo esc_url( $filter_url ); ?>"
                       class="cdl-record-filter-tab<?php echo esc_attr( $status_filter === $filter_key ? ' is-active' : '' ); ?>"
                       <?php if ( $status_filter === $filter_key ) : ?>aria-current="page"<?php endif; ?>>
                        <span><?php echo esc_html( $filter_label ); ?></span>
                        <?php if ( $filter_count > 0 ) : ?>
                            <span class="cdl-record-filter-count"><?php echo esc_html( (string) $filter_count ); ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <div class="cdl-record-filter-tools">
                <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="cdl-record-search">
                    <?php foreach ( $base_args as $arg_key => $arg_value ) : ?>
                        <input type="hidden" name="<?php echo esc_attr( $arg_key ); ?>" value="<?php echo esc_attr( $arg_value ); ?>">
                    <?php endforeach; ?>
                    <input type="hidden" name="status" value="<?php echo esc_attr( $status_filter ); ?>">
                    <span class="cdl-record-search-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
                    </span>
                    <input type="search" name="ticket_search" value="<?php echo esc_attr( $ticket_search ); ?>" placeholder="<?php esc_attr_e( 'Search', 'codela-commerce-toolkit' ); ?>">
                </form>
                <a href="<?php echo esc_url( add_query_arg( array_filter( [ 'status' => 'trash', 'ticket_search' => $ticket_search ] ), $base_url ) ); ?>"
                   class="cdl-record-trash-link<?php echo esc_attr( 'trash' === $status_filter ? ' is-active' : '' ); ?>"
                   title="<?php esc_attr_e( 'Trash', 'codela-commerce-toolkit' ); ?>"
                   aria-label="<?php esc_attr_e( 'Trash', 'codela-commerce-toolkit' ); ?>"
                   <?php if ( 'trash' === $status_filter ) : ?>aria-current="page"<?php endif; ?>>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14H6L5 6"></path><path d="M10 11v6M14 11v6"></path><path d="M9 6V4h6v2"></path></svg>
                </a>
            </div>
        </div>

        <div class="cdl-record-list cdl-record-list--messages" id="wphd-table-body">
                        <?php
                        // Render pinned rows first.
                        foreach ( $hd_pinned_ids as $pinned_tid ) :
                            $is_trash_post = false;
                            $tid           = $pinned_tid;
                            $st            = (string) get_post_meta( $tid, '_ticket_status', true ) ?: 'open';
                            $upd           = (int) get_post_meta( $tid, '_ticket_last_update', true );
                            $uid           = (int) get_post_field( 'post_author', $tid );
                            $u             = $uid ? get_user_by( 'id', $uid ) : null;
                            $row_status    = $st;
                            $status_label  = _hd_status_label( $st );
                            $status_class  = _hd_status_cls( $st );
                            $customer_name = _hd_ticket_customer_name( $tid, $u );
                            $subject       = _hd_ticket_subject( get_the_title( $tid ) );
                            $date_show     = $upd;
                            $time_label    = _hd_record_time_label( $date_show );
                            $link_args     = [ 'ticket_id' => $tid, 'status' => $status_filter ];
                            if ( '' !== $ticket_search ) { $link_args['ticket_search'] = $ticket_search; }
                            $link = add_query_arg( $link_args, $base_url );
                            ?>
                            <div class="cdl-record-row wphd-ticket-row is-pinned<?php echo esc_attr( ( 'open' === $st ) ? ' is-unread' : '' ); ?>" data-status="<?php echo esc_attr( $row_status ); ?>" data-tid="<?php echo esc_attr( $tid ); ?>">
                                <a href="<?php echo esc_url( $link ); ?>" class="cdl-record-main">
                                    <?php echo wp_kses_post( codela_record_avatar_html( $customer_name, $tid, 'user', 'is-' . $status_class ) ); ?>
                                    <span class="cdl-record-name"><?php echo esc_html( $customer_name ); ?></span>
                                    <span class="cdl-record-separator" aria-hidden="true"></span>
                                    <span class="cdl-record-subject"><?php echo esc_html( $subject ); ?></span>
                                    <span class="cdl-record-meta">
                                        <span class="cdl-record-tag is-<?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $status_label ); ?></span>
                                        <span class="cdl-record-time"><?php echo esc_html( $time_label ); ?></span>
                                    </span>
                                </a>
                                <div class="cdl-record-actions">
                                    <button type="button"
                                            class="cdl-record-icon-btn cdl-record-pin-btn is-pinned"
                                            title="<?php esc_attr_e( 'Unpin', 'codela-commerce-toolkit' ); ?>"
                                            aria-label="<?php esc_attr_e( 'Unpin', 'codela-commerce-toolkit' ); ?>"
                                            data-tid="<?php echo esc_attr( $tid ); ?>"
                                            data-nonce="<?php echo esc_attr( wp_create_nonce( 'codela_helpdesk_pin' ) ); ?>"
                                            data-wphd-action="pin">
                                        <svg viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="0" width="17" height="17" aria-hidden="true"><path d="M16 3a1 1 0 0 1 .707 1.707L15.414 6l1.293 4.586A1 1 0 0 1 16 12h-3v8a1 1 0 0 1-2 0v-8H8a1 1 0 0 1-.707-1.414L8.586 6 7.293 4.707A1 1 0 0 1 8 3h8Z"/></svg>
                                    </button>
                                    <a href="<?php echo esc_url( $link ); ?>" class="cdl-record-icon-btn" title="<?php esc_attr_e( 'Reply', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Reply', 'codela-commerce-toolkit' ); ?>">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 17l-5-5 5-5"/><path d="M4 12h11a5 5 0 0 1 5 5v1"/></svg>
                                    </a>
                                    <button type="button" class="cdl-record-icon-btn is-danger" title="<?php esc_attr_e( 'Move to Trash', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Move to Trash', 'codela-commerce-toolkit' ); ?>" data-tid="<?php echo esc_attr( $tid ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'codela_helpdesk_delete' ) ); ?>" data-wphd-action="delete">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php if ( ! $q->have_posts() ) : ?>
                            <?php
                            _hd_render_record_empty_state(
                                '' !== $ticket_search ? __( 'No matching requests', 'codela-commerce-toolkit' ) : __( 'No support requests yet', 'codela-commerce-toolkit' ),
                                '' !== $ticket_search ? __( 'Try a different search or clear the active filter.', 'codela-commerce-toolkit' ) : __( 'New customer requests will appear here automatically.', 'codela-commerce-toolkit' ),
                                [ 'id' => 'wphd-empty-row' ]
                            );
                            ?>
                        <?php else : ?>
                            <?php
                            _hd_render_record_empty_state(
                                __( 'No matching requests', 'codela-commerce-toolkit' ),
                                __( 'Try a different search or clear the active filter.', 'codela-commerce-toolkit' ),
                                [ 'id' => 'wphd-empty-row', 'style' => 'display:none;' ]
                            );
                            ?>
                            <?php while ( $q->have_posts() ) : $q->the_post();
                                $tid           = get_the_ID();
                                $is_trash_post = get_post_status() === 'trash';
                                $st            = (string) get_post_meta( $tid, '_ticket_status', true ) ?: 'open';
                                $upd           = (int) get_post_meta( $tid, '_ticket_last_update', true );
                                $uid           = (int) get_post_field( 'post_author', $tid );
                                $u             = $uid ? get_user_by( 'id', $uid ) : null;

                                $row_status    = $is_trash_post ? 'trash' : $st;
                                $status_label  = $is_trash_post ? __( 'Trash', 'codela-commerce-toolkit' ) : _hd_status_label( $st );
                                $status_class  = $is_trash_post ? 'trash' : _hd_status_cls( $st );
                                $customer_name = _hd_ticket_customer_name( $tid, $u );
                                $subject       = _hd_ticket_subject( get_the_title( $tid ) );
                                $date_show     = $is_trash_post ? strtotime( get_post( $tid )->post_modified_gmt . ' GMT' ) : $upd;
                                $time_label    = _hd_record_time_label( $date_show );
                                $link_args     = [ 'ticket_id' => $tid, 'status' => $status_filter ];
                                if ( '' !== $ticket_search ) {
                                    $link_args['ticket_search'] = $ticket_search;
                                }
                                $link          = add_query_arg( $link_args, $base_url );
                            ?>
                            <div class="cdl-record-row wphd-ticket-row<?php echo esc_attr( $is_trash_post ? ' is-muted' : '' ); ?><?php echo esc_attr( ( ! $is_trash_post && 'open' === $st ) ? ' is-unread' : '' ); ?>" data-status="<?php echo esc_attr( $row_status ); ?>">
                                <?php if ( ! $is_trash_post ) : ?>
                                    <a href="<?php echo esc_url( $link ); ?>" class="cdl-record-main">
                                <?php else : ?>
                                    <div class="cdl-record-main">
                                <?php endif; ?>
                                    <?php echo wp_kses_post( codela_record_avatar_html( $customer_name, $tid, 'user', 'is-' . $status_class ) ); ?>
                                    <span class="cdl-record-name"><?php echo esc_html( $customer_name ); ?></span>
                                    <span class="cdl-record-separator" aria-hidden="true"></span>
                                    <span class="cdl-record-subject"><?php echo esc_html( $subject ); ?></span>
                                    <span class="cdl-record-meta">
                                        <span class="cdl-record-tag is-<?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $status_label ); ?></span>
                                        <span class="cdl-record-time">
                                            <?php echo esc_html( $time_label ); ?>
                                        </span>
                                    </span>
                                <?php if ( ! $is_trash_post ) : ?>
                                    </a>
                                <?php else : ?>
                                    </div>
                                <?php endif; ?>

                                <div class="cdl-record-actions">
                                    <?php if ( $is_trash_post ) : ?>
                                        <button type="button" class="cdl-record-icon-btn is-success" title="<?php esc_attr_e( 'Restore', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Restore', 'codela-commerce-toolkit' ); ?>" data-tid="<?php echo esc_attr( $tid ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'codela_helpdesk_restore' ) ); ?>" data-wphd-action="restore">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v6h6"/></svg>
                                        </button>
                                        <button type="button" class="cdl-record-icon-btn is-danger" title="<?php esc_attr_e( 'Delete Permanently', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Delete Permanently', 'codela-commerce-toolkit' ); ?>" data-tid="<?php echo esc_attr( $tid ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'codela_helpdesk_purge' ) ); ?>" data-wphd-action="purge">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                        </button>
                                    <?php else : ?>
                                        <button type="button"
                                                class="cdl-record-icon-btn cdl-record-pin-btn"
                                                title="<?php esc_attr_e( 'Pin', 'codela-commerce-toolkit' ); ?>"
                                                aria-label="<?php esc_attr_e( 'Pin', 'codela-commerce-toolkit' ); ?>"
                                                data-tid="<?php echo esc_attr( $tid ); ?>"
                                                data-nonce="<?php echo esc_attr( wp_create_nonce( 'codela_helpdesk_pin' ) ); ?>"
                                                data-wphd-action="pin">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" width="17" height="17" aria-hidden="true"><line x1="12" y1="17" x2="12" y2="22"/><path d="M5 17h14v-2a6 6 0 0 0-3-5.197V3a1 1 0 0 0-1-1H9a1 1 0 0 0-1 1v6.803A6 6 0 0 0 5 15v2Z"/></svg>
                                        </button>
                                        <a href="<?php echo esc_url( $link ); ?>" class="cdl-record-icon-btn" title="<?php esc_attr_e( 'Reply', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Reply', 'codela-commerce-toolkit' ); ?>">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 17l-5-5 5-5"/><path d="M4 12h11a5 5 0 0 1 5 5v1"/></svg>
                                        </a>
                                        <button type="button" class="cdl-record-icon-btn is-danger" title="<?php esc_attr_e( 'Move to Trash', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Move to Trash', 'codela-commerce-toolkit' ); ?>" data-tid="<?php echo esc_attr( $tid ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'codela_helpdesk_delete' ) ); ?>" data-wphd-action="delete">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endwhile; wp_reset_postdata(); ?>
                        <?php endif; ?>
        </div>
    </div>

    <?php codela_render_pagination( $paged, $hd_total_pages, $hd_base_url ); ?>

<?php endif; ?>

<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="wphd-single-del-form" style="display:none;">
    <input type="hidden" name="action" value="codela_helpdesk_delete_ticket">
    <input type="hidden" name="ticket_id" id="wphd-del-tid" value="">
    <input type="hidden" name="_wpnonce" id="wphd-del-nonce" value="">
</form>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="wphd-restore-form" style="display:none;">
    <input type="hidden" name="action" value="codela_helpdesk_restore_ticket">
    <input type="hidden" name="ticket_id" id="wphd-restore-tid" value="">
    <input type="hidden" name="_wpnonce" id="wphd-restore-nonce" value="">
</form>
<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="wphd-purge-form" style="display:none;">
    <input type="hidden" name="action" value="codela_helpdesk_purge_ticket">
    <input type="hidden" name="ticket_id" id="wphd-purge-tid" value="">
    <input type="hidden" name="_wpnonce" id="wphd-purge-nonce" value="">
</form>

<?php codela_enqueue_inline_script( 'codela-helpdesk-actions', codela_capture_output( static function() { ?>(function() {
    function submitAction(formId, tidId, nonceId, button) {
        var form = document.getElementById(formId);
        if (!form) return;
        document.getElementById(tidId).value = button.dataset.tid || '';
        document.getElementById(nonceId).value = button.dataset.nonce || '';
        form.submit();
    }

    document.addEventListener('click', function(e) {
        var button = e.target.closest('[data-wphd-action]');
        if (!button) return;
        var action = button.getAttribute('data-wphd-action');
        if (action === 'pin') {
            var tid   = button.dataset.tid || '';
            var nonce = button.dataset.nonce || '';
            if (!tid || typeof codelaAdmin === 'undefined') return;
            var data = new FormData();
            data.append('action', 'codela_helpdesk_toggle_pin');
            data.append('ticket_id', tid);
            data.append('nonce', nonce);
            data.append('_wpnonce', nonce);
            fetch(codelaAdmin.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data })
                .then(function(r){ return r.json(); })
                .then(function(res){
                    if (!res.success) return;
                    // Refresh to reorder (pinned rows must bubble to top).
                    window.location.reload();
                })
                .catch(function(){});
        } else if (action === 'delete') {
            if (!confirm(<?php echo wp_json_encode( __( 'This request will be moved to trash. Are you sure?', 'codela-commerce-toolkit' ) ); ?>)) return;
            submitAction('wphd-single-del-form', 'wphd-del-tid', 'wphd-del-nonce', button);
        } else if (action === 'restore') {
            submitAction('wphd-restore-form', 'wphd-restore-tid', 'wphd-restore-nonce', button);
        } else if (action === 'purge') {
            if (!confirm(<?php echo wp_json_encode( __( 'This request and all its messages will be permanently deleted! This action cannot be undone. Continue?', 'codela-commerce-toolkit' ) ); ?>)) return;
            submitAction('wphd-purge-form', 'wphd-purge-tid', 'wphd-purge-nonce', button);
        }
    });

    var drop = document.getElementById('wphd-action-drop');
    var btn  = document.getElementById('wphd-action-drop-btn');
    if (drop && btn) {
        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            drop.classList.toggle('is-open');
        });
    }

    var resolutionModal = document.getElementById('wphd-resolution-modal');
    var resolutionOpen = document.querySelector('[data-wphd-open-resolution-note]');
    var resolutionClose = document.getElementById('wphd-resolution-close');

    function openResolutionModal() {
        if (!resolutionModal) return;
        if (drop) drop.classList.remove('is-open');
        resolutionModal.style.display = 'flex';
        void resolutionModal.offsetWidth;
        resolutionModal.classList.add('is-open');
    }

    function closeResolutionModal() {
        if (!resolutionModal) return;
        resolutionModal.classList.remove('is-open');
        setTimeout(function() {
            resolutionModal.style.display = 'none';
        }, 250);
    }

    if (resolutionModal && resolutionOpen) {
        document.body.appendChild(resolutionModal);

        resolutionOpen.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            openResolutionModal();
        });

        if (resolutionClose) {
            resolutionClose.addEventListener('click', closeResolutionModal);
        }

        resolutionModal.addEventListener('click', function(e) {
            if (e.target === resolutionModal) closeResolutionModal();
        });
    }

    document.addEventListener('click', function(e) {
        if (drop && !drop.contains(e.target)) {
            drop.classList.remove('is-open');
        }
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            if (drop) drop.classList.remove('is-open');
            closeResolutionModal();
        }
    });
})();<?php } )  ); ?>

</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound ?>
