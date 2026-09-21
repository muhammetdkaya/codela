<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display-only pagination, search and filters.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Status counts read core post tables for a volatile admin list; caching adds little value here.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Status filters are stored as post meta for this CPT.

if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) ); }
check_admin_referer( 'codela_quote_pdf_manage_view' );
$quote_view_nonce_valid = true;
$initial_quote_filter   = $quote_view_nonce_valid && isset( $_GET['wpc_filter'] ) ? sanitize_key( wp_unslash( $_GET['wpc_filter'] ) ) : 'all';
if ( ! in_array( $initial_quote_filter, [ 'all', 'new', 'answered', 'approved', 'rejected' ], true ) ) {
    $initial_quote_filter = 'all';
}

$quote_search = $quote_view_nonce_valid && isset( $_GET['quote_search'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['quote_search'] ) ) ) : '';
$paged        = $quote_view_nonce_valid ? max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ) : 1;
$per_page     = 10;

$quote_route_args = [
    'page' => 'codela-commerce-toolkit',
    'view' => 'brain',
    'tab'  => 'quote-pdf',
    '_wpnonce' => wp_create_nonce( 'codela_quote_pdf_manage_view' ),
];
$quote_route_url = add_query_arg( $quote_route_args, admin_url( 'admin.php' ) );
$base_url        = add_query_arg(
    array_filter(
        [
            'page'       => $quote_route_args['page'],
            'view'       => $quote_route_args['view'],
            'tab'        => $quote_route_args['tab'],
            'wpc_filter' => $initial_quote_filter,
            '_wpnonce'   => $quote_route_args['_wpnonce'],
        ]
    ),
    admin_url( 'admin.php' )
);
if ( '' !== $quote_search ) {
    $base_url = add_query_arg( 'quote_search', $quote_search, $base_url );
}

$quote_status_label = static function( string $status ): string {
    $status = sanitize_key( $status );
    $labels = [
        'new'      => __( 'New Request', 'codela-commerce-toolkit' ),
        'answered' => __( 'Price Submitted', 'codela-commerce-toolkit' ),
        'approved' => __( 'Approved', 'codela-commerce-toolkit' ),
        'rejected' => __( 'Rejected', 'codela-commerce-toolkit' ),
    ];
    return $labels[ $status ] ?? $labels['new'];
};

$quote_customer_name = static function( int $quote_id ): string {
    $author_id = absint( get_post_field( 'post_author', $quote_id ) );
    $user      = $author_id ? get_user_by( 'id', $author_id ) : null;
    if ( ! $user ) {
        return __( 'Customer', 'codela-commerce-toolkit' );
    }

    $billing_name = trim(
        (string) get_user_meta( $author_id, 'billing_first_name', true ) . ' ' .
        (string) get_user_meta( $author_id, 'billing_last_name', true )
    );
    $profile_name = trim(
        (string) get_user_meta( $author_id, 'first_name', true ) . ' ' .
        (string) get_user_meta( $author_id, 'last_name', true )
    );

    foreach ( [ $profile_name, $billing_name, (string) $user->display_name, (string) $user->user_email ] as $name ) {
        $name = trim( wp_strip_all_tags( $name ) );
        if ( '' !== $name ) {
            return $name;
        }
    }

    return __( 'Customer', 'codela-commerce-toolkit' );
};

$quote_item_summary = static function( int $quote_id ): string {
    $items = get_post_meta( $quote_id, '_quote_items', true );
    if ( ! is_array( $items ) || empty( $items ) ) {
        return __( 'Quote', 'codela-commerce-toolkit' );
    }

    $first = reset( $items );
    if ( ! is_array( $first ) ) {
        return __( 'Quote', 'codela-commerce-toolkit' );
    }

    $name = trim( wp_strip_all_tags( (string) ( $first['name'] ?? '' ) ) );
    $qty  = max( 1, absint( $first['qty'] ?? 1 ) );
    if ( '' === $name ) {
        $name = __( 'Quote', 'codela-commerce-toolkit' );
    }

    return $qty > 1 ? sprintf( '%1$s x%2$d', $name, $qty ) : $name;
};

$quote_price_label = static function( float $total ): string {
    if ( $total <= 0 ) {
        return __( 'Pending', 'codela-commerce-toolkit' );
    }
    $max_decimals = function_exists( 'wc_get_price_decimals' ) ? max( 0, absint( wc_get_price_decimals() ) ) : 2;
    $decimals     = 0;
    if ( $max_decimals > 0 ) {
        $plain    = number_format( $total, $max_decimals, '.', '' );
        $trimmed  = rtrim( rtrim( $plain, '0' ), '.' );
        $dot_pos  = strpos( $trimmed, '.' );
        $decimals = false === $dot_pos ? 0 : strlen( substr( $trimmed, $dot_pos + 1 ) );
    }
    if ( function_exists( 'wc_price' ) ) {
        return wp_strip_all_tags( wc_price( $total, [ 'decimals' => $decimals ] ) );
    }
    return number_format_i18n( $total, $decimals );
};

$quote_subject_label = static function( int $quote_id, float $total ) use ( $quote_price_label ): string {
    $detail = $total > 0 ? $quote_price_label( $total ) : __( 'Add quote price', 'codela-commerce-toolkit' );
    return sprintf( '#%1$d - %2$s', $quote_id, $detail );
};

$quote_search_matches = static function( int $quote_id ) use ( $quote_search, $quote_status_label, $quote_customer_name, $quote_item_summary, $quote_price_label, $quote_subject_label ): bool {
    if ( '' === $quote_search ) {
        return true;
    }

    $status = sanitize_key( (string) get_post_meta( $quote_id, '_quote_status', true ) ) ?: 'new';
    $total  = (float) get_post_meta( $quote_id, '_quote_total', true );
    $text   = implode(
        ' ',
        [
            (string) $quote_id,
            $quote_customer_name( $quote_id ),
            $quote_subject_label( $quote_id, $total ),
            $quote_item_summary( $quote_id ),
            $quote_status_label( $status ),
            $quote_price_label( $total ),
            (string) get_the_date( 'd.m.Y H:i', $quote_id ),
        ]
    );

    $haystack = function_exists( 'remove_accents' ) ? remove_accents( $text ) : $text;
    $needle   = function_exists( 'remove_accents' ) ? remove_accents( $quote_search ) : $quote_search;
    $haystack = function_exists( 'mb_strtolower' ) ? mb_strtolower( $haystack, 'UTF-8' ) : strtolower( $haystack );
    $needle   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $needle, 'UTF-8' ) : strtolower( $needle );

    return false !== strpos( $haystack, $needle );
};

global $wpdb;
$kpi_rows = (array) $wpdb->get_results(
    "SELECT pm.meta_value AS st, COUNT(*) AS cnt
     FROM {$wpdb->posts} p
     LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_quote_status'
     WHERE p.post_type = 'codela_quote' AND p.post_status = 'publish'
     GROUP BY pm.meta_value"
);
$new_quotes = 0;
foreach ( $kpi_rows as $row ) {
    $count  = (int) $row->cnt;
    $status = sanitize_key( (string) $row->st );
    if ( '' === $status || 'new' === $status ) {
        $new_quotes += $count;
    }
}

$q_args = [
    'post_type'      => 'codela_quote',
    'post_status'    => 'publish',
    'posts_per_page' => $per_page,
    'paged'          => $paged,
    'orderby'        => 'date',
    'order'          => 'DESC',
];
if ( 'new' === $initial_quote_filter ) {
    $q_args['meta_query'] = [
        'relation' => 'OR',
        [
            'key'   => '_quote_status',
            'value' => 'new',
        ],
        [
            'key'   => '_quote_status',
            'value' => '',
        ],
        [
            'key'     => '_quote_status',
            'compare' => 'NOT EXISTS',
        ],
    ];
} elseif ( 'all' !== $initial_quote_filter ) {
    $q_args['meta_query'] = [ [ 'key' => '_quote_status', 'value' => $initial_quote_filter ] ];
}
if ( '' !== $quote_search ) {
    $quote_search_args                   = $q_args;
    $quote_search_args['posts_per_page'] = -1;
    $quote_search_args['paged']          = 1;
    $quote_search_args['fields']         = 'ids';
    $quote_search_args['no_found_rows']  = true;
    $quote_candidate_ids                 = get_posts( $quote_search_args );
    $quote_matching_ids                  = [];
    foreach ( $quote_candidate_ids as $candidate_id ) {
        if ( $quote_search_matches( (int) $candidate_id ) ) {
            $quote_matching_ids[] = (int) $candidate_id;
        }
    }
    $q_args['post__in'] = $quote_matching_ids ?: [ 0 ];
}

$quote_new_first_cb = null;
if ( 'all' === $initial_quote_filter ) {
    // phpcs:ignore WordPress.DB.SlowDBQuery -- The shared record list keeps action-needed quote requests first while preserving single-query pagination.
    $quote_new_first_cb = static function( array $clauses ) use ( &$quote_new_first_cb ): array {
        global $wpdb;
        $clauses['join']   .= " LEFT JOIN {$wpdb->postmeta} AS _quote_st ON (_quote_st.post_id = {$wpdb->posts}.ID AND _quote_st.meta_key = '_quote_status')";
        $clauses['orderby'] = "CASE WHEN _quote_st.meta_value = 'new' OR _quote_st.meta_value = '' OR _quote_st.meta_id IS NULL THEN 0 ELSE 1 END ASC, " . $clauses['orderby'];
        remove_filter( 'posts_clauses', $quote_new_first_cb );
        return $clauses;
    };
    add_filter( 'posts_clauses', $quote_new_first_cb );
}
$q = new WP_Query( $q_args );
if ( $quote_new_first_cb ) {
    remove_filter( 'posts_clauses', $quote_new_first_cb );
}
$total_pages = max( 1, $q->max_num_pages );

$quote_record_filters = [
    'all'      => __( 'All', 'codela-commerce-toolkit' ),
    'new'      => __( 'New Requests', 'codela-commerce-toolkit' ),
    'answered' => __( 'Price Submitted', 'codela-commerce-toolkit' ),
    'approved' => __( 'Approved', 'codela-commerce-toolkit' ),
    'rejected' => __( 'Rejected', 'codela-commerce-toolkit' ),
];
$quote_filter_counts = [
    'new' => $new_quotes,
];
?>
<div class="codela-wrap cdl-record-page">
<?php if ( $quote_view_nonce_valid && ! empty( sanitize_text_field( wp_unslash( $_GET['updated'] ?? '' ) ) ) ) : ?>
    <?php codela_render_admin_toast( __( 'Quote updated.', 'codela-commerce-toolkit' ), __( 'The quote request has been updated.', 'codela-commerce-toolkit' ), [ 'clean_params' => [ 'updated', '_wpnonce' ] ] ); ?>
<?php endif; ?>
<?php if ( $quote_view_nonce_valid && ! empty( sanitize_text_field( wp_unslash( $_GET['quote_error'] ?? '' ) ) ) ) : ?>
    <?php codela_render_admin_toast( __( 'Quote could not be updated.', 'codela-commerce-toolkit' ), __( 'Please refresh the page and try again.', 'codela-commerce-toolkit' ), [ 'class' => 'cdl-toast-error', 'clean_params' => [ 'quote_error', '_wpnonce' ] ] ); ?>
<?php endif; ?>

<div class="cdl-record-panel cdl-record-panel--quote" data-cdl-record-panel="quote">
    <div class="cdl-record-filters">
        <div class="cdl-record-filter-tabs">
            <span class="cdl-record-filter-ind" aria-hidden="true"></span>
            <?php foreach ( $quote_record_filters as $filter_key => $filter_label ) : ?>
                <?php
                $filter_args = [ 'wpc_filter' => $filter_key ];
                if ( '' !== $quote_search ) {
                    $filter_args['quote_search'] = $quote_search;
                }
                $filter_url   = add_query_arg( $filter_args, $quote_route_url );
                $filter_count = (int) ( $quote_filter_counts[ $filter_key ] ?? 0 );
                ?>
                <a href="<?php echo esc_url( $filter_url ); ?>"
                   class="cdl-record-filter-tab<?php echo esc_attr( $initial_quote_filter === $filter_key ? ' is-active' : '' ); ?>"
                   <?php if ( $initial_quote_filter === $filter_key ) : ?>aria-current="page"<?php endif; ?>>
                    <span><?php echo esc_html( $filter_label ); ?></span>
                    <?php if ( $filter_count > 0 ) : ?>
                        <span class="cdl-record-filter-count"><?php echo esc_html( (string) $filter_count ); ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="cdl-record-filter-tools">
            <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="cdl-record-search">
                <?php foreach ( $quote_route_args as $arg_key => $arg_value ) : ?>
                    <input type="hidden" name="<?php echo esc_attr( $arg_key ); ?>" value="<?php echo esc_attr( $arg_value ); ?>">
                <?php endforeach; ?>
                <input type="hidden" name="wpc_filter" value="<?php echo esc_attr( $initial_quote_filter ); ?>">
                <span class="cdl-record-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
                </span>
                <input type="search" name="quote_search" value="<?php echo esc_attr( $quote_search ); ?>" placeholder="<?php esc_attr_e( 'Search', 'codela-commerce-toolkit' ); ?>">
            </form>
        </div>
    </div>

    <div class="cdl-record-list cdl-record-list--messages">
        <?php if ( ! $q->have_posts() ) : ?>
            <div class="cdl-record-empty">
                <div class="cdl-record-empty-visual" aria-hidden="true">
                    <?php echo wp_kses_post( codela_render_icon( 'file' ) ); ?>
                </div>
                <div class="cdl-record-empty-title">
                    <?php esc_html_e( 'No quote requests yet', 'codela-commerce-toolkit' ); ?>
                </div>
                <div class="cdl-record-empty-text">
                    <?php echo esc_html( '' !== $quote_search ? __( 'Try a different search or clear the active filter.', 'codela-commerce-toolkit' ) : __( 'Quote requests will be listed here as customers submit them.', 'codela-commerce-toolkit' ) ); ?>
                </div>
            </div>
        <?php else : ?>
            <?php while ( $q->have_posts() ) : $q->the_post(); ?>
                <?php
                $qid          = (int) get_the_ID();
                $status       = sanitize_key( (string) get_post_meta( $qid, '_quote_status', true ) ) ?: 'new';
                $total        = (float) get_post_meta( $qid, '_quote_total', true );
                $key          = sanitize_text_field( (string) get_post_meta( $qid, '_quote_key', true ) );
                $pdf_url      = wp_nonce_url(
                    add_query_arg(
                        [
                            'action'   => 'codela_quote_pdf',
                            'quote_id' => $qid,
                            'key'      => $key,
                        ],
                        admin_url( 'admin-post.php' )
                    ),
                    'codela_quote_pdf_' . $qid
                );
                $date_ts      = (int) get_post_time( 'U', false, $qid );
                $time_label   = codela_record_time_label( $date_ts );
                $name         = $quote_customer_name( $qid );
                $subject      = $quote_subject_label( $qid, $total );
                $subject_class = $total > 0 ? ' has-price' : ' is-missing';
                $quote_modal_id      = 'cdl-quote-price-modal-' . $qid;
                $quote_action_label  = $total > 0
                    ? __( 'Update Price', 'codela-commerce-toolkit' )
                    : __( 'Save Price', 'codela-commerce-toolkit' );
                $quote_submit_status = 'new' === $status ? 'answered' : $status;
                ?>
                <div class="cdl-record-row cdl-order-row cdl-quote-row<?php echo esc_attr( 'new' === $status ? ' is-unread' : '' ); ?>" data-quote-status="<?php echo esc_attr( $status ); ?>" data-cdl-quote-price-row data-modal="<?php echo esc_attr( $quote_modal_id ); ?>">
                    <div class="cdl-record-main cdl-quote-record-main">
                        <?php echo wp_kses_post( codela_record_avatar_html( $name, $qid, 'file', 'is-' . $status ) ); ?>
                        <span class="cdl-record-name"><?php echo esc_html( $name ); ?></span>
                        <span class="cdl-record-separator" aria-hidden="true"></span>
                        <span class="cdl-record-subject cdl-quote-price-subject<?php echo esc_attr( $subject_class ); ?>"><?php echo esc_html( $subject ); ?></span>
                        <span class="cdl-record-meta">
                            <span class="cdl-record-tag is-<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $quote_status_label( $status ) ); ?></span>
                            <span class="cdl-record-time"><?php echo esc_html( $time_label ); ?></span>
                        </span>
                    </div>
                    <div class="cdl-record-actions">
                        <button type="button"
                                class="cdl-record-icon-btn"
                                data-cdl-quote-price-trigger
                                data-modal="<?php echo esc_attr( $quote_modal_id ); ?>"
                                title="<?php echo esc_attr( $quote_action_label ); ?>"
                                aria-label="<?php echo esc_attr( $quote_action_label ); ?>"
                                aria-haspopup="dialog"
                                aria-expanded="false">
                            <?php echo wp_kses_post( codela_render_icon( 'new' === $status ? 'mail' : 'refresh-cw' ) ); ?>
                        </button>
                        <?php if ( $total > 0 && ! in_array( $status, [ 'approved', 'rejected' ], true ) ) : ?>
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-quote-row-action-form">
                                <input type="hidden" name="action" value="codela_quote_mark_status">
                                <input type="hidden" name="quote_id" value="<?php echo esc_attr( (string) $qid ); ?>">
                                <input type="hidden" name="new_total" value="<?php echo esc_attr( (string) $total ); ?>">
                                <input type="hidden" name="wpc_filter" value="<?php echo esc_attr( $initial_quote_filter ); ?>">
                                <?php if ( '' !== $quote_search ) : ?>
                                    <input type="hidden" name="quote_search" value="<?php echo esc_attr( $quote_search ); ?>">
                                <?php endif; ?>
                                <?php wp_nonce_field( 'codela_quote_mark_' . $qid ); ?>
                                <button type="submit" name="status" value="approved" class="cdl-record-icon-btn is-success" title="<?php esc_attr_e( 'Approve', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Approve', 'codela-commerce-toolkit' ); ?>">
                                    <?php echo wp_kses_post( codela_render_icon( 'check' ) ); ?>
                                </button>
                            </form>
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-quote-row-action-form">
                                <input type="hidden" name="action" value="codela_quote_mark_status">
                                <input type="hidden" name="quote_id" value="<?php echo esc_attr( (string) $qid ); ?>">
                                <input type="hidden" name="new_total" value="<?php echo esc_attr( (string) $total ); ?>">
                                <input type="hidden" name="wpc_filter" value="<?php echo esc_attr( $initial_quote_filter ); ?>">
                                <?php if ( '' !== $quote_search ) : ?>
                                    <input type="hidden" name="quote_search" value="<?php echo esc_attr( $quote_search ); ?>">
                                <?php endif; ?>
                                <?php wp_nonce_field( 'codela_quote_mark_' . $qid ); ?>
                                <button type="submit" name="status" value="rejected" class="cdl-record-icon-btn is-danger" title="<?php esc_attr_e( 'Reject', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Reject', 'codela-commerce-toolkit' ); ?>">
                                    <?php echo wp_kses_post( codela_render_icon( 'x' ) ); ?>
                                </button>
                            </form>
                        <?php endif; ?>
                        <a href="<?php echo esc_url( $pdf_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-icon-btn" title="<?php esc_attr_e( 'Download PDF', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Download PDF', 'codela-commerce-toolkit' ); ?>">
                            <?php echo wp_kses_post( codela_render_icon( 'download' ) ); ?>
                        </a>
                    </div>

                    <div id="<?php echo esc_attr( $quote_modal_id ); ?>" class="cdl-modal-overlay cdl-quote-price-modal" data-cdl-quote-price-modal data-picker="<?php echo esc_attr( (string) $qid ); ?>">
                        <div class="cdl-modal-card" style="max-width: 480px;" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $quote_modal_id ); ?>-title">
                            <div class="cdl-modal-header" style="border-bottom: none; padding-bottom: 0;">
                                <div class="cdl-modal-title-group" style="flex-direction: column; align-items: flex-start; gap: 4px;">
                                    <h3 id="<?php echo esc_attr( $quote_modal_id ); ?>-title" style="font-size: 20px; font-weight: 700; color: #0f172a; margin: 0;"><?php echo esc_html( $quote_action_label ); ?></h3>
                                </div>
                                <button type="button" class="cdl-modal-close cdl-quote-price-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                </button>
                            </div>

                            <div class="cdl-modal-body">
                                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-quote-modal-form">
                                    <input type="hidden" name="action" value="codela_quote_mark_status">
                                    <input type="hidden" name="quote_id" value="<?php echo esc_attr( (string) $qid ); ?>">
                                    <input type="hidden" name="wpc_filter" value="<?php echo esc_attr( $initial_quote_filter ); ?>">
                                    <?php if ( '' !== $quote_search ) : ?>
                                        <input type="hidden" name="quote_search" value="<?php echo esc_attr( $quote_search ); ?>">
                                    <?php endif; ?>
                                    <?php wp_nonce_field( 'codela_quote_mark_' . $qid ); ?>
                                    <div class="cdl-cargo-modal-fields cdl-quote-modal-fields">
                                        <label class="cdl-cargo-modal-field cdl-quote-modal-field" for="cdl-quote-total-<?php echo esc_attr( (string) $qid ); ?>">
                                            <span><?php esc_html_e( 'Quote Amount', 'codela-commerce-toolkit' ); ?></span>
                                            <div class="cdl-quote-total-input">
                                                <span class="cdl-quote-total-input__currency" aria-hidden="true">&#8378;</span>
                                                <input type="text" id="cdl-quote-total-<?php echo esc_attr( (string) $qid ); ?>" class="cdl-inline-quote-total" name="new_total" inputmode="decimal" value="<?php echo esc_attr( $total > 0 ? (string) $total : '' ); ?>" placeholder="<?php echo esc_attr__( '0.00', 'codela-commerce-toolkit' ); ?>">
                                            </div>
                                        </label>
                                    </div>
                                    <div class="cdl-cargo-modal-actions cdl-quote-modal-actions">
                                        <button type="submit" name="status" value="<?php echo esc_attr( $quote_submit_status ); ?>" class="codela-btn">
                                            <?php echo wp_kses_post( codela_render_icon( $total > 0 ? 'refresh-cw' : 'mail' ) ); ?>
                                            <span><?php echo esc_html( $quote_action_label ); ?></span>
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endwhile; wp_reset_postdata(); ?>
        <?php endif; ?>
    </div>
</div>
<?php codela_render_pagination( $paged, $total_pages, $base_url ); ?>
</div><!-- /.codela-wrap -->
<?php codela_enqueue_inline_script( 'codela-quote-price-modal', codela_capture_output( static function() { ?>(function(){
    function findTrigger(modalId) {
        var triggers = document.querySelectorAll('[data-cdl-quote-price-trigger]');
        for (var i = 0; i < triggers.length; i++) {
            if (triggers[i].getAttribute('data-modal') === modalId) {
                return triggers[i];
            }
        }
        return null;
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

    function openModalById(modalId, trigger) {
        var modal = modalId ? document.getElementById(modalId) : null;
        if (!modal) {
            return;
        }
        if (modal.parentNode !== document.body) {
            document.body.appendChild(modal);
        }
        if (trigger) {
            trigger.setAttribute('aria-expanded', 'true');
        }
        modal.style.display = 'flex';
        void modal.offsetWidth;
        modal.classList.add('is-open');
        var input = modal.querySelector('.cdl-inline-quote-total');
        if (input) {
            setTimeout(function(){ input.focus(); input.select(); }, 80);
        }
    }

    function openModal(trigger) {
        openModalById(trigger.getAttribute('data-modal'), trigger);
    }

    document.querySelectorAll('[data-cdl-quote-price-modal]').forEach(function(modal){
        if (modal.parentNode !== document.body) {
            document.body.appendChild(modal);
        }
    });

    document.addEventListener('click', function(event){
        var trigger = event.target.closest('[data-cdl-quote-price-trigger]');
        if (trigger) {
            event.preventDefault();
            openModal(trigger);
            return;
        }

        var modal = event.target.closest('[data-cdl-quote-price-modal]');
        if (modal && (event.target === modal || event.target.closest('.cdl-quote-price-close'))) {
            closeModal(modal);
            return;
        }

        var row = event.target.closest('[data-cdl-quote-price-row]');
        if (!row || event.target.closest('[data-cdl-quote-price-modal]')) {
            return;
        }
        if (event.target.closest('a, button, input, select, textarea, label, [role="button"], .cdl-record-actions')) {
            return;
        }
        openModalById(row.getAttribute('data-modal'), findTrigger(row.getAttribute('data-modal')));
    });

    document.addEventListener('keydown', function(event){
        if (event.key !== 'Escape') {
            return;
        }
        document.querySelectorAll('[data-cdl-quote-price-modal].is-open').forEach(closeModal);
    });
})();<?php } ), []  ); ?>
