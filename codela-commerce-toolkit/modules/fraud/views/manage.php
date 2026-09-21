<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- meta_key is the only standard WC order query API for filtering by score meta; no alternative exists.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin view: only filter/notice GET params are read here; every state change goes through nonce-protected admin-post handlers.

if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) ); }
check_admin_referer( 'codela_fraud_manage_view' );

$module = function_exists( 'codela_suite' ) ? codela_suite()->get_module( 'fraud' ) : null;
$s      = $module ? $module->get_settings() : [];
$s      = array_merge( [ 'review_threshold' => 40, 'block_threshold' => 80 ], $s );
if ( function_exists( 'codela_sanitize_settings' ) ) {
    $s = codela_sanitize_settings( $s );
}

if ( ! function_exists( 'codela_fraud_factor_label' ) ) {
function codela_fraud_factor_label( $factor ) {
    if ( is_string( $factor ) ) {
        return $factor;
    }
    if ( ! is_array( $factor ) ) {
        return '';
    }

    $key     = sanitize_key( $factor['key'] ?? '' );
    $payload = is_array( $factor['payload'] ?? null ) ? $factor['payload'] : [];
    switch ( $key ) {
        case 'address_repeat':
            return sprintf( __( '%2$d orders to the same address in the last %1$d days', 'codela-commerce-toolkit' ), absint( $payload['days'] ?? 0 ), absint( $payload['count'] ?? 0 ) );
        case 'ip_repeat':
            $raw_ip    = (string) ( $payload['ip'] ?? '' );
            $masked_ip = preg_replace( '/(\d+)$/', '***', $raw_ip );
            $masked_ip = '' !== $masked_ip ? $masked_ip : $raw_ip;
            return sprintf( __( '%1$d orders from the same IP in the last %2$d days (%3$s)', 'codela-commerce-toolkit' ), absint( $payload['count'] ?? 0 ), absint( $payload['days'] ?? 0 ), $masked_ip );
        case 'min_amount':
            return sprintf( __( 'Amount is below the minimum threshold (%1$s < %2$s)', 'codela-commerce-toolkit' ), wc_price( (float) ( $payload['total'] ?? 0 ), [ 'currency' => (string) ( $payload['currency'] ?? get_woocommerce_currency() ) ] ), wc_price( (float) ( $payload['threshold'] ?? 0 ), [ 'currency' => (string) ( $payload['currency'] ?? get_woocommerce_currency() ) ] ) );
        case 'max_amount':
            return sprintf( __( 'Amount exceeds the maximum threshold (%1$s > %2$s)', 'codela-commerce-toolkit' ), wc_price( (float) ( $payload['total'] ?? 0 ), [ 'currency' => (string) ( $payload['currency'] ?? get_woocommerce_currency() ) ] ), wc_price( (float) ( $payload['threshold'] ?? 0 ), [ 'currency' => (string) ( $payload['currency'] ?? get_woocommerce_currency() ) ] ) );
        case 'blocked_country':
            return sprintf( __( 'Blocked country: %s', 'codela-commerce-toolkit' ), (string) ( $payload['country'] ?? '' ) );
    }

    return '';
}
}

$all_risky = [];
if ( class_exists( 'WooCommerce' ) ) {
    $scored_orders = wc_get_orders( [
        'limit'    => 500,
        'orderby'  => 'date',
        'order'    => 'DESC',
        'meta_key' => '_codela_fraud_score',
    ] );
    foreach ( $scored_orders as $order ) {
        if ( ! $order instanceof \WC_Order ) {
            continue;
        }
        $score = $order->get_meta( '_codela_fraud_score', true );
        if ( $score === '' ) {
            continue;
        }
        $status      = $order->get_meta( '_codela_fraud_status', true );
        $all_risky[] = [ 'id' => $order->get_id(), 'score' => (int) $score, 'status' => $status ?: 'clean' ];
    }
    usort( $all_risky, fn( $a, $b ) => $b['score'] - $a['score'] );
}

$review_count    = 0;
$block_count     = 0;
$attention_count = 0;
foreach ( $all_risky as $row ) {
    if ( $row['score'] >= (int) $s['block_threshold'] ) {
        $block_count++;
        $attention_count++;
    } elseif ( $row['score'] >= (int) $s['review_threshold'] ) {
        $review_count++;
        $attention_count++;
    }
}

$fraud_view_nonce_valid = true;
$initial_fraud_filter   = $fraud_view_nonce_valid && isset( $_GET['wpc_filter'] ) ? sanitize_key( wp_unslash( $_GET['wpc_filter'] ) ) : 'all';
if ( ! in_array( $initial_fraud_filter, [ 'all', 'review', 'block', 'attention' ], true ) ) {
    $initial_fraud_filter = 'all';
}
$fraud_search = $fraud_view_nonce_valid && isset( $_GET['fraud_search'] ) ? sanitize_text_field( wp_unslash( $_GET['fraud_search'] ) ) : '';
$paged    = $fraud_view_nonce_valid ? max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ) : 1;
$per_page = 10;
$fraud_base_url = add_query_arg( array_filter( [
    'page'         => 'codela-commerce-toolkit',
    'view'         => 'brain',
    'tab'          => 'fraud',
    'wpc_filter'   => $initial_fraud_filter, // Aktif filtreyi ('all' dahil) sayfalamada koru.
    'fraud_search' => $fraud_search,
    '_wpnonce'     => wp_create_nonce( 'codela_fraud_manage_view' ),
] ), admin_url( 'admin.php' ) );

$filtered_risky = match( $initial_fraud_filter ) {
    'review'    => array_values( array_filter( $all_risky, fn( $r ) => $r['score'] >= (int) $s['review_threshold'] && $r['score'] < (int) $s['block_threshold'] ) ),
    'block'     => array_values( array_filter( $all_risky, fn( $r ) => $r['score'] >= (int) $s['block_threshold'] ) ),
    'attention' => array_values( array_filter( $all_risky, fn( $r ) => $r['score'] >= (int) $s['review_threshold'] ) ),
    default     => $all_risky,
};
if ( '' !== $fraud_search ) {
    $fraud_needle   = ltrim( $fraud_search, '#' );
    $filtered_risky = array_values( array_filter( $filtered_risky, static function ( $r ) use ( $fraud_needle ) {
        return false !== strpos( (string) $r['id'], $fraud_needle );
    } ) );
}
$fraud_total_pages = max( 1, (int) ceil( count( $filtered_risky ) / $per_page ) );
$risky_orders      = array_slice( $filtered_risky, ( $paged - 1 ) * $per_page, $per_page );
?>
<div class="codela-wrap cdl-record-page">

<?php if ( $fraud_view_nonce_valid && ! empty( sanitize_text_field( wp_unslash( $_GET['deleted'] ?? '' ) ) ) ) : ?>
<?php codela_render_admin_toast( __( 'Risk record cleared.', 'codela-commerce-toolkit' ), __( 'The list has been updated.', 'codela-commerce-toolkit' ), [ 'clean_params' => [ 'deleted', '_wpnonce' ] ] ); ?>
<?php endif; ?>

<?php
$fraud_record_filters = [
    'all'    => __( 'All', 'codela-commerce-toolkit' ),
    'review' => __( 'Review Threshold', 'codela-commerce-toolkit' ),
    'block'  => __( 'Block Threshold', 'codela-commerce-toolkit' ),
];
// Badges only on the action-required filters (review = orange, block = red).
$fraud_filter_badges = [ 'review' => $review_count, 'block' => $block_count ];
?>
<div class="cdl-record-panel cdl-record-panel--fraud cdl-record-panel--has-side-state" data-cdl-record-panel="fraud">
    <div class="cdl-record-filters">
        <div class="cdl-record-filter-tabs">
            <span class="cdl-record-filter-ind" aria-hidden="true"></span>
            <?php foreach ( $fraud_record_filters as $filter_key => $filter_label ) : ?>
                <?php
                $filter_url   = add_query_arg( [ 'wpc_filter' => $filter_key ], $fraud_base_url );
                $filter_count = (int) ( $fraud_filter_badges[ $filter_key ] ?? 0 );
                ?>
                <a href="<?php echo esc_url( $filter_url ); ?>"
                   class="cdl-record-filter-tab<?php echo esc_attr( $initial_fraud_filter === $filter_key ? ' is-active' : '' ); ?>"
                   <?php if ( $initial_fraud_filter === $filter_key ) : ?>aria-current="page"<?php endif; ?>>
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
                <input type="hidden" name="tab" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['tab'] ?? 'fraud' ) ) ); ?>">
                <input type="hidden" name="wpc_filter" value="<?php echo esc_attr( $initial_fraud_filter ); ?>">
                <span class="cdl-record-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
                </span>
                <input type="search" name="fraud_search" value="<?php echo esc_attr( $fraud_search ); ?>" placeholder="<?php esc_attr_e( 'Search order #', 'codela-commerce-toolkit' ); ?>">
            </form>
        </div>
    </div>

    <div class="cdl-record-list cdl-record-list--messages">
        <?php if ( empty( $risky_orders ) ) : ?>
            <div class="cdl-record-empty">
                <div class="cdl-record-empty-visual" aria-hidden="true"><?php echo wp_kses_post( codela_render_icon( 'shield' ) ); ?></div>
                <div class="cdl-record-empty-title"><?php echo esc_html( empty( $all_risky ) ? __( 'No scored orders', 'codela-commerce-toolkit' ) : __( 'No orders found', 'codela-commerce-toolkit' ) ); ?></div>
                <div class="cdl-record-empty-text"><?php echo esc_html( empty( $all_risky ) ? __( 'Orders with risk scores will be listed here.', 'codela-commerce-toolkit' ) : __( 'Try a different search or clear the active filter.', 'codela-commerce-toolkit' ) ); ?></div>
            </div>
        <?php else : foreach ( $risky_orders as $row ) :
            $order = wc_get_order( $row['id'] );
            if ( ! $order ) { continue; }
            $factors = $order->get_meta( '_codela_fraud_flags', true );
            $factors = is_array( $factors ) ? $factors : [];
            $fraud_is_block  = $row['score'] >= (int) $s['block_threshold'];
            $fraud_is_review = ! $fraud_is_block && $row['score'] >= (int) $s['review_threshold'];
            if ( $fraud_is_block ) {
                $fraud_tag_cls = 'is-rejected';
                $fraud_tag_lbl = __( 'Block Threshold', 'codela-commerce-toolkit' );
                $fraud_score_cls = 'is-block';
            } elseif ( $fraud_is_review ) {
                $fraud_tag_cls = 'is-waiting';
                $fraud_tag_lbl = __( 'Review Threshold', 'codela-commerce-toolkit' );
                $fraud_score_cls = 'is-review';
            } else {
                $fraud_tag_cls = 'is-completed';
                $fraud_tag_lbl = __( 'Clean', 'codela-commerce-toolkit' );
                $fraud_score_cls = 'is-clean';
            }
            $fraud_edit_url  = (string) get_edit_post_link( $row['id'] );
            $fraud_customer  = function_exists( 'codela_get_order_customer_display_name' )
                ? codela_get_order_customer_display_name( $order )
                : trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
            if ( '' === $fraud_customer ) { $fraud_customer = __( 'Guest', 'codela-commerce-toolkit' ); }
            $fraud_first_factor = '';
            foreach ( $factors as $factor ) {
                $fraud_first_factor = codela_fraud_factor_label( $factor );
                if ( '' !== $fraud_first_factor ) { break; }
            }
            if ( '' === $fraud_first_factor ) { $fraud_first_factor = __( 'No risk factor records.', 'codela-commerce-toolkit' ); }
            $fraud_order_no  = '#' . (string) $order->get_order_number();
            $fraud_time_ts   = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0;
            $fraud_time_lbl  = $fraud_time_ts > 0 ? codela_record_time_label( (int) $fraud_time_ts ) : '-';
        ?>
            <div class="cdl-record-row cdl-order-row cdl-fraud-row<?php echo esc_attr( ( $fraud_is_block || $fraud_is_review ) ? ' is-unread' : '' ); ?>" data-id="<?php echo esc_attr( $row['id'] ); ?>">
                <div class="cdl-record-main">
                    <?php echo wp_kses_post( codela_record_avatar_html( $fraud_customer, (int) $row['id'], 'shield', $fraud_tag_cls ) ); ?>
                    <span class="cdl-record-name"><?php echo esc_html( $fraud_customer ); ?></span>
                    <span class="cdl-record-separator" aria-hidden="true"></span>
                    <span class="cdl-record-subject cdl-record-subject--linked">
                        <?php if ( '' !== $fraud_edit_url ) : ?>
                            <a href="<?php echo esc_url( $fraud_edit_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-order-link"><?php echo esc_html( $fraud_order_no ); ?></a>
                        <?php else : ?>
                            <span class="cdl-record-order-link"><?php echo esc_html( $fraud_order_no ); ?></span>
                        <?php endif; ?>
                        <span class="cdl-record-subject-separator" aria-hidden="true">-</span>
                        <span class="cdl-record-subject-text"><?php echo esc_html( $fraud_first_factor ); ?></span>
                    </span>
                    <span class="cdl-record-side-state cdl-fraud-score-state <?php echo esc_attr( $fraud_score_cls ); ?>" title="<?php esc_attr_e( 'Risk Score', 'codela-commerce-toolkit' ); ?>">
                        <?php echo esc_html( sprintf( /* translators: %d: risk score. */ __( 'Score %d', 'codela-commerce-toolkit' ), (int) $row['score'] ) ); ?>
                    </span>
                    <span class="cdl-record-meta">
                        <span class="cdl-record-tag <?php echo esc_attr( $fraud_tag_cls ); ?>"><?php echo esc_html( $fraud_tag_lbl ); ?></span>
                        <span class="cdl-record-time"><?php echo esc_html( $fraud_time_lbl ); ?></span>
                    </span>
                </div>
                <div class="cdl-record-actions">
                    <a href="<?php echo esc_url( $fraud_edit_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-icon-btn" title="<?php esc_attr_e( 'Review Order', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Review Order', 'codela-commerce-toolkit' ); ?>">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    </a>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-codela-confirm="<?php esc_attr_e( 'Risk record will be cleared. Are you sure?', 'codela-commerce-toolkit' ); ?>" style="margin:0;">
                        <input type="hidden" name="action" value="codela_fraud_delete_entry">
                        <?php wp_nonce_field( 'codela_fraud_delete' ); ?>
                        <input type="hidden" name="order_id" value="<?php echo esc_attr( $row['id'] ); ?>">
                        <button type="submit" class="cdl-record-icon-btn is-danger" title="<?php esc_attr_e( 'Clear Record', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Clear Record', 'codela-commerce-toolkit' ); ?>">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M10 11v6M14 11v6"/><path d="M9 6V4h6v2"/></svg>
                        </button>
                    </form>
                </div>
            </div>
        <?php endforeach; endif; ?>
    </div>
</div>
<?php codela_render_pagination( $paged, $fraud_total_pages, $fraud_base_url ); ?>
</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
