<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin filters, pagination and notice flags do not mutate data on this screen.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.SlowDBQuery.slow_db_query_meta_query,PluginCheck.Security.DirectDB.UnescapedDBParameter -- This admin screen reads and mutates the module-owned EFT table directly with sanitized table names.
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) ); }
check_admin_referer( 'codela_eft_manage_view' );

global $wpdb;

$eft_table     = class_exists( '\Codela\Modules\EftNotify\Module' )
    ? preg_replace( '/[^A-Za-z0-9_]/', '', (string) \Codela\Modules\EftNotify\Module::table_name() )
    : '';
$has_eft_table = false;
if ( '' !== $eft_table ) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight existence check for this module's private table.
    $has_eft_table = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $eft_table ) ) === $eft_table );
}

$eft_view_nonce_valid = true;

$initial_eft_filter = $eft_view_nonce_valid && isset( $_GET['wpc_filter'] ) ? sanitize_key( wp_unslash( $_GET['wpc_filter'] ) ) : 'all';
if ( ! in_array( $initial_eft_filter, [ 'all', 'open', 'reviewed' ], true ) ) {
    $initial_eft_filter = 'all';
}

$eft_search = $eft_view_nonce_valid && isset( $_GET['eft_search'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['eft_search'] ) ) ) : '';
$paged      = $eft_view_nonce_valid ? max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ) : 1;
$per_page   = 10;
$base_url = add_query_arg( array_filter( [
    'page'       => 'codela-commerce-toolkit',
    'view'       => 'brain',
    'tab'        => 'eft-notify',
    'wpc_filter' => $initial_eft_filter,
    '_wpnonce'   => wp_create_nonce( 'codela_eft_manage_view' ),
] ), admin_url( 'admin.php' ) );
if ( '' !== $eft_search ) {
    $base_url = add_query_arg( 'eft_search', $eft_search, $base_url );
}
$eft_route_args = [
    'page'     => 'codela-commerce-toolkit',
    'view'     => 'brain',
    'tab'      => 'eft-notify',
    '_wpnonce' => wp_create_nonce( 'codela_eft_manage_view' ),
];
$eft_route_url = add_query_arg( $eft_route_args, admin_url( 'admin.php' ) );

if ( $has_eft_table ) {
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin KPI queries read this module's private table.
    $total_notifications = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$eft_table}" );
    $reviewed_count      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$eft_table} WHERE status IN (%s, %s, %s)", 'verified', 'processed', 'rejected' ) );
    $open_count          = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$eft_table} WHERE status = %s", 'open' ) );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
} else {
    $eft_post_counts     = wp_count_posts( 'codela_eft' );
    $total_notifications = isset( $eft_post_counts->private ) ? (int) $eft_post_counts->private : 0;
    $codela_eft_reviewed_query = new \WP_Query(
        [
            'post_type'      => 'codela_eft',
            'post_status'    => 'private',
            'fields'         => 'ids',
            'posts_per_page' => 1,
            'no_found_rows'  => false,
            'meta_query'     => [
                [
                    'key'     => '_codela_status',
                    'value'   => [ 'verified', 'processed', 'rejected' ],
                    'compare' => 'IN',
                ],
            ],
        ]
    );
    $reviewed_count = (int) $codela_eft_reviewed_query->found_posts;
    $open_count = max( 0, $total_notifications - $reviewed_count );
}

$eft_order_search_cache = [];
$eft_search_matches     = static function( array $row ) use ( $eft_search, &$eft_order_search_cache ): bool {
    if ( '' === $eft_search ) {
        return true;
    }

    $order_context = [
        'number' => '',
        'name'   => '',
    ];
    $order_id = absint( $row['order_id'] ?? 0 );
    if ( $order_id > 0 ) {
        if ( ! isset( $eft_order_search_cache[ $order_id ] ) ) {
            $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
            $eft_order_search_cache[ $order_id ] = [
                'number' => is_object( $order ) && method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order_id,
                'name'   => is_object( $order ) && function_exists( 'codela_get_order_customer_display_name' ) ? codela_get_order_customer_display_name( $order ) : '',
            ];
        }
        $order_context = $eft_order_search_cache[ $order_id ];
    }

    $haystack = implode(
        ' ',
        [
            (string) ( $row['id'] ?? '' ),
            (string) ( $row['order_id'] ?? '' ),
            (string) ( $row['order_number'] ?? '' ),
            (string) ( $order_context['number'] ?? '' ),
            (string) ( $row['name'] ?? '' ),
            (string) ( $row['submitted_name'] ?? '' ),
            (string) ( $order_context['name'] ?? '' ),
            (string) ( $row['email'] ?? '' ),
            (string) ( $row['amount'] ?? '' ),
            (string) ( $row['bank'] ?? '' ),
            (string) ( $row['status'] ?? '' ),
        ]
    );

    $haystack = function_exists( 'remove_accents' ) ? remove_accents( $haystack ) : $haystack;
    $needle   = function_exists( 'remove_accents' ) ? remove_accents( $eft_search ) : $eft_search;
    $haystack = function_exists( 'mb_strtolower' ) ? mb_strtolower( $haystack, 'UTF-8' ) : strtolower( $haystack );
    $needle   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $needle, 'UTF-8' ) : strtolower( $needle );

    return false !== strpos( $haystack, $needle );
};

$eft_rows = [];
if ( $has_eft_table ) {
    $offset = ( $paged - 1 ) * $per_page;
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin list reads this module's private table with pagination.
    if ( 'open' === $initial_eft_filter ) {
        $filtered_total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$eft_table} WHERE status = %s", 'open' ) );
        $eft_rows       = $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM {$eft_table} WHERE status = %s ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", 'open', $per_page, $offset ),
            ARRAY_A
        );
    } elseif ( 'reviewed' === $initial_eft_filter ) {
        $filtered_total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$eft_table} WHERE status IN (%s, %s, %s)", 'verified', 'processed', 'rejected' ) );
        $eft_rows       = $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM {$eft_table} WHERE status IN (%s, %s, %s) ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", 'verified', 'processed', 'rejected', $per_page, $offset ),
            ARRAY_A
        );
    } else {
        $filtered_total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$eft_table}" );
        $eft_rows       = $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM {$eft_table} ORDER BY CASE WHEN status = 'open' THEN 0 ELSE 1 END ASC, created_at DESC, id DESC LIMIT %d OFFSET %d", $per_page, $offset ),
            ARRAY_A
        );
    }
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    if ( '' !== $eft_search ) {
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin search reads this module's private table before PHP-side text matching.
        if ( 'open' === $initial_eft_filter ) {
            $all_eft_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$eft_table} WHERE status = %s ORDER BY created_at DESC, id DESC", 'open' ), ARRAY_A );
        } elseif ( 'reviewed' === $initial_eft_filter ) {
            $all_eft_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$eft_table} WHERE status IN (%s, %s, %s) ORDER BY created_at DESC, id DESC", 'verified', 'processed', 'rejected' ), ARRAY_A );
        } else {
            $all_eft_rows = $wpdb->get_results( "SELECT * FROM {$eft_table} ORDER BY CASE WHEN status = 'open' THEN 0 ELSE 1 END ASC, created_at DESC, id DESC", ARRAY_A );
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $all_eft_rows   = is_array( $all_eft_rows ) ? $all_eft_rows : [];
        $matching_rows  = array_values( array_filter( $all_eft_rows, $eft_search_matches ) );
        $filtered_total = count( $matching_rows );
        $eft_rows       = array_slice( $matching_rows, ( $paged - 1 ) * $per_page, $per_page );
    }
    $eft_rows    = is_array( $eft_rows ) ? $eft_rows : [];
    $total_pages = max( 1, (int) ceil( $filtered_total / $per_page ) );
    $q           = null;
} else {
    $eft_q_args = [
        'post_type'      => 'codela_eft',
        'post_status'    => 'private',
        'posts_per_page' => $per_page,
        'paged'          => $paged,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ];
    if ( $initial_eft_filter === 'open' ) {
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin filter intentionally narrows EFT records by stored processing status meta.
        $eft_q_args['meta_query'] = [ [ 'key' => '_codela_status', 'value' => 'open' ] ];
    } elseif ( $initial_eft_filter === 'reviewed' ) {
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin filter intentionally narrows EFT records by stored processing status meta.
        $eft_q_args['meta_query'] = [ [ 'key' => '_codela_status', 'value' => [ 'verified', 'processed', 'rejected' ], 'compare' => 'IN' ] ];
    }
    if ( '' !== $eft_search ) {
        $eft_q_args['posts_per_page'] = -1;
        $eft_q_args['no_found_rows']  = true;
        unset( $eft_q_args['paged'] );
    }
    $eft_open_first_cb = null;
    if ( 'all' === $initial_eft_filter ) {
        // phpcs:ignore WordPress.DB.SlowDBQuery -- Admin fallback list keeps open EFT records first while preserving single-query pagination.
        $eft_open_first_cb = static function( array $clauses ) use ( &$eft_open_first_cb ): array {
            global $wpdb;
            $clauses['join']   .= " LEFT JOIN {$wpdb->postmeta} AS _eft_st ON (_eft_st.post_id = {$wpdb->posts}.ID AND _eft_st.meta_key = '_codela_status')";
            $clauses['orderby'] = "CASE WHEN _eft_st.meta_value = 'open' OR _eft_st.meta_value = '' OR _eft_st.meta_id IS NULL THEN 0 ELSE 1 END ASC, " . $clauses['orderby'];
            remove_filter( 'posts_clauses', $eft_open_first_cb );
            return $clauses;
        };
        add_filter( 'posts_clauses', $eft_open_first_cb );
    }
    $q = new WP_Query( $eft_q_args );
    if ( $eft_open_first_cb ) {
        remove_filter( 'posts_clauses', $eft_open_first_cb );
    }
    $total_pages = max( 1, $q->max_num_pages );
}

$reviewed_nonce = wp_create_nonce( 'codela_eft_reviewed' );
$ajax_url       = admin_url( 'admin-ajax.php' );

$eft_status_label = static function( string $status ): string {
    if ( 'verified' === $status ) {
        return __( 'Verified', 'codela-commerce-toolkit' );
    }
    if ( 'processed' === $status ) {
        return __( 'Processed', 'codela-commerce-toolkit' );
    }
    if ( 'rejected' === $status ) {
        return __( 'Rejected', 'codela-commerce-toolkit' );
    }
    return __( 'Pending', 'codela-commerce-toolkit' );
};
$eft_status_class = static function( string $status ): string {
    if ( in_array( $status, [ 'verified', 'processed', 'rejected' ], true ) ) {
        return $status;
    }
    return 'pending';
};
$eft_receipt_url = static function( int $request_id, bool $table_source ): string {
    $query_args = [
        'action' => 'codela_eft_receipt',
    ];
    if ( $table_source ) {
        $query_args['request_id'] = $request_id;
    } else {
        $query_args['post_id'] = $request_id;
    }

    return wp_nonce_url(
        add_query_arg( $query_args, admin_url( 'admin-post.php' ) ),
        'codela_eft_receipt'
    );
};

$eft_record_rows = [];
if ( $has_eft_table ) {
    foreach ( $eft_rows as $codela_eft_row ) {
        $request_id = absint( $codela_eft_row['id'] ?? 0 );
        $order_id   = absint( $codela_eft_row['order_id'] ?? 0 );
        $receipt_id = absint( $codela_eft_row['receipt_id'] ?? 0 );
        $status     = sanitize_key( (string) ( $codela_eft_row['status'] ?? 'open' ) );
        $created_at = (string) ( $codela_eft_row['created_at'] ?? '' );
        $order          = ( $order_id && function_exists( 'wc_get_order' ) ) ? wc_get_order( $order_id ) : null;
        $order_number   = is_object( $order ) && method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order_id;
        $submitted_name = (string) ( $codela_eft_row['name'] ?? '' );
        $customer_name  = is_object( $order ) && function_exists( 'codela_get_order_customer_display_name' ) ? codela_get_order_customer_display_name( $order ) : '';
        $created_ts     = $created_at ? (int) mysql2date( 'U', $created_at, false ) : 0;

        $eft_record_rows[] = [
            'id'             => $request_id,
            'order_id'       => $order_id,
            'order_number'   => $order_number,
            'name'           => $customer_name ?: $submitted_name,
            'submitted_name' => $submitted_name,
            'email'          => (string) ( $codela_eft_row['email'] ?? '' ),
            'amount'         => (string) ( $codela_eft_row['amount'] ?? '' ),
            'bank'           => (string) ( $codela_eft_row['bank'] ?? '' ),
            'receipt_id'     => $receipt_id,
            'receipt_url'    => $receipt_id ? $eft_receipt_url( $request_id, true ) : '',
            'status'         => $status,
            'status_label'   => $eft_status_label( $status ),
            'status_class'   => $eft_status_class( $status ),
            'date_text'      => $created_at ? mysql2date( 'd.m.Y', $created_at ) : '-',
            'time_text'      => $created_at ? mysql2date( 'H:i', $created_at ) : '-',
            'date_ts'        => $created_ts,
            'order_url'      => $order_id ? admin_url( 'post.php?post=' . absint( $order_id ) . '&action=edit' ) : '',
            'table_source'   => true,
        ];
    }
} elseif ( $q instanceof WP_Query ) {
    $all_post_rows = [];
    while ( $q->have_posts() ) {
        $q->the_post();
        $post_id    = get_the_ID();
        $order_id   = absint( get_post_meta( $post_id, '_codela_order_id', true ) );
        $receipt_id = absint( get_post_meta( $post_id, '_codela_receipt_id', true ) );
        $status     = sanitize_key( (string) get_post_meta( $post_id, '_codela_status', true ) ) ?: 'open';
        $order          = ( $order_id && function_exists( 'wc_get_order' ) ) ? wc_get_order( $order_id ) : null;
        $order_number   = is_object( $order ) && method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order_id;
        $submitted_name = (string) get_post_meta( $post_id, '_codela_name', true );
        $customer_name  = is_object( $order ) && function_exists( 'codela_get_order_customer_display_name' ) ? codela_get_order_customer_display_name( $order ) : '';
        $date_ts        = (int) get_post_time( 'U', false, $post_id );

        $all_post_rows[] = [
            'id'             => $post_id,
            'order_id'       => $order_id,
            'order_number'   => $order_number,
            'name'           => $customer_name ?: $submitted_name,
            'submitted_name' => $submitted_name,
            'email'          => (string) get_post_meta( $post_id, '_codela_email', true ),
            'amount'         => (string) get_post_meta( $post_id, '_codela_amount', true ),
            'bank'           => (string) get_post_meta( $post_id, '_codela_bank', true ),
            'receipt_id'     => $receipt_id,
            'receipt_url'    => $receipt_id ? $eft_receipt_url( $post_id, false ) : '',
            'status'         => $status,
            'status_label'   => $eft_status_label( $status ),
            'status_class'   => $eft_status_class( $status ),
            'date_text'      => (string) get_the_date( 'd.m.Y' ),
            'time_text'      => (string) get_the_date( 'H:i' ),
            'date_ts'        => $date_ts,
            'order_url'      => $order_id ? admin_url( 'post.php?post=' . absint( $order_id ) . '&action=edit' ) : '',
            'table_source'   => false,
        ];
    }
    wp_reset_postdata();

    if ( '' !== $eft_search ) {
        $all_post_rows = array_values( array_filter( $all_post_rows, $eft_search_matches ) );
        $total_pages   = max( 1, (int) ceil( count( $all_post_rows ) / $per_page ) );
        $all_post_rows = array_slice( $all_post_rows, ( $paged - 1 ) * $per_page, $per_page );
    }
    $eft_record_rows = $all_post_rows;
}
?>
<div class="codela-wrap cdl-record-page">

<?php $codela_eft_deleted = $eft_view_nonce_valid && ! empty( sanitize_text_field( wp_unslash( $_GET['deleted'] ?? '' ) ) ); ?>
<?php if ( $codela_eft_deleted ) : ?>
<?php codela_render_admin_toast( __( 'Record deleted.', 'codela-commerce-toolkit' ), __( 'The list has been updated.', 'codela-commerce-toolkit' ), [ 'clean_params' => [ 'deleted', '_wpnonce' ] ] ); ?>
<?php endif; ?>

<?php
$eft_record_filters = [
    'all'      => __( 'All', 'codela-commerce-toolkit' ),
    'open'     => __( 'Pending', 'codela-commerce-toolkit' ),
    'reviewed' => __( 'Reviewed', 'codela-commerce-toolkit' ),
];
$eft_filter_counts = [
    'open' => $open_count,
];
?>

<div class="cdl-record-panel cdl-record-panel--eft cdl-record-panel--has-side-state" data-cdl-record-panel="eft">
    <div class="cdl-record-filters">
        <div class="cdl-record-filter-tabs">
            <span class="cdl-record-filter-ind" aria-hidden="true"></span>
            <?php foreach ( $eft_record_filters as $filter_key => $filter_label ) : ?>
                <?php
                $filter_args = [ 'wpc_filter' => $filter_key ];
                if ( '' !== $eft_search ) {
                    $filter_args['eft_search'] = $eft_search;
                }
                $filter_url   = add_query_arg( $filter_args, $eft_route_url );
                $filter_count = (int) ( $eft_filter_counts[ $filter_key ] ?? 0 );
                ?>
                <a href="<?php echo esc_url( $filter_url ); ?>"
                   class="cdl-record-filter-tab<?php echo esc_attr( $initial_eft_filter === $filter_key ? ' is-active' : '' ); ?>"
                   <?php if ( $initial_eft_filter === $filter_key ) : ?>aria-current="page"<?php endif; ?>>
                    <span><?php echo esc_html( $filter_label ); ?></span>
                    <?php if ( $filter_count > 0 ) : ?>
                        <span class="cdl-record-filter-count"><?php echo esc_html( (string) $filter_count ); ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="cdl-record-filter-tools">
            <form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="cdl-record-search">
                <?php foreach ( $eft_route_args as $arg_key => $arg_value ) : ?>
                    <input type="hidden" name="<?php echo esc_attr( $arg_key ); ?>" value="<?php echo esc_attr( $arg_value ); ?>">
                <?php endforeach; ?>
                <input type="hidden" name="wpc_filter" value="<?php echo esc_attr( $initial_eft_filter ); ?>">
                <span class="cdl-record-search-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
                </span>
                <input type="search" name="eft_search" value="<?php echo esc_attr( $eft_search ); ?>" placeholder="<?php esc_attr_e( 'Search', 'codela-commerce-toolkit' ); ?>">
            </form>
        </div>
    </div>

    <div class="cdl-record-list cdl-record-list--messages">
        <?php if ( empty( $eft_record_rows ) ) : ?>
            <div class="cdl-record-empty">
                <div class="cdl-record-empty-visual" aria-hidden="true">
                    <?php echo wp_kses_post( codela_render_icon( 'receipt' ) ); ?>
                </div>
                <div class="cdl-record-empty-title">
                    <?php esc_html_e( 'No notifications yet', 'codela-commerce-toolkit' ); ?>
                </div>
                <div class="cdl-record-empty-text">
                    <?php echo esc_html( '' !== $eft_search ? __( 'Try a different search or clear the active filter.', 'codela-commerce-toolkit' ) : __( 'Records will appear here as customers submit payment notifications.', 'codela-commerce-toolkit' ) ); ?>
                </div>
            </div>
        <?php else : ?>
            <?php foreach ( $eft_record_rows as $eft_row ) : ?>
                <?php
                $eft_id           = absint( $eft_row['id'] ?? 0 );
                $eft_order_id     = absint( $eft_row['order_id'] ?? 0 );
                $eft_name         = (string) ( $eft_row['name'] ?? '' );
                $eft_amount       = (string) ( $eft_row['amount'] ?? '' );
                $eft_bank         = (string) ( $eft_row['bank'] ?? '' );
                $eft_receipt_url  = (string) ( $eft_row['receipt_url'] ?? '' );
                $eft_status       = sanitize_key( (string) ( $eft_row['status'] ?? 'open' ) );
                $eft_status_label = (string) ( $eft_row['status_label'] ?? __( 'Pending', 'codela-commerce-toolkit' ) );
                $eft_status_class = sanitize_html_class( (string) ( $eft_row['status_class'] ?? 'pending' ) );
                $eft_order_number = (string) ( $eft_row['order_number'] ?? ( $eft_order_id ?: '' ) );
                $eft_order_label  = '' !== $eft_order_number ? '#' . ltrim( $eft_order_number, '#' ) : '';
                $eft_subject_text = implode( ' - ', array_filter( [ $eft_amount, $eft_bank ] ) );
                $eft_order_url    = (string) ( $eft_row['order_url'] ?? '' );
                $eft_has_receipt  = ! empty( $eft_row['receipt_id'] );
                $eft_time_label   = codela_record_time_label( (int) ( $eft_row['date_ts'] ?? 0 ) );
                if ( '-' === $eft_time_label && ! empty( $eft_row['date_text'] ) ) {
                    $eft_time_label = (string) $eft_row['date_text'];
                }
                $eft_row_id_attr  = 'cdl-eft-row-' . $eft_id;
                ?>
                <div class="cdl-record-row cdl-order-row cdl-eft-manage-row<?php echo esc_attr( 'open' === $eft_status ? ' is-unread' : '' ); ?>"
                     data-eft-status="<?php echo esc_attr( $eft_has_receipt ? 'with_receipt' : 'no_receipt' ); ?>"
                     data-eft-review="<?php echo esc_attr( $eft_status ); ?>"
                     id="<?php echo esc_attr( $eft_row_id_attr ); ?>">
                    <div class="cdl-record-main cdl-eft-record-main">
                        <?php echo wp_kses_post( codela_record_avatar_html( $eft_name, $eft_id, 'receipt', 'is-' . $eft_status_class ) ); ?>
                        <span class="cdl-record-name"><?php echo esc_html( $eft_name ?: '-' ); ?></span>
                        <span class="cdl-record-separator" aria-hidden="true"></span>
                        <?php if ( '' !== $eft_order_label ) : ?>
                            <span class="cdl-record-subject cdl-record-subject--linked">
                                <?php if ( '' !== $eft_order_url ) : ?>
                                    <a href="<?php echo esc_url( $eft_order_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-order-link"><?php echo esc_html( $eft_order_label ); ?></a>
                                <?php else : ?>
                                    <span class="cdl-record-order-link"><?php echo esc_html( $eft_order_label ); ?></span>
                                <?php endif; ?>
                                <?php if ( '' !== $eft_subject_text ) : ?>
                                    <span class="cdl-record-subject-separator" aria-hidden="true">-</span>
                                    <span class="cdl-record-subject-text"><?php echo esc_html( $eft_subject_text ); ?></span>
                                <?php endif; ?>
                            </span>
                        <?php else : ?>
                            <span class="cdl-record-subject"><?php echo esc_html( '' !== $eft_subject_text ? $eft_subject_text : '-' ); ?></span>
                        <?php endif; ?>
                        <span class="cdl-record-side-state cdl-eft-receipt-state<?php echo esc_attr( $eft_has_receipt ? ' has-receipt' : ' is-missing' ); ?>">
                            <?php echo esc_html( $eft_has_receipt ? __( 'With receipt', 'codela-commerce-toolkit' ) : __( 'Without receipt', 'codela-commerce-toolkit' ) ); ?>
                        </span>
                        <span class="cdl-record-meta">
                            <span class="cdl-record-tag is-<?php echo esc_attr( $eft_status_class ); ?>"><?php echo esc_html( $eft_status_label ); ?></span>
                            <span class="cdl-record-time"><?php echo esc_html( $eft_time_label ); ?></span>
                        </span>
                    </div>
                    <div class="cdl-record-actions">
                        <?php if ( $eft_order_url ) : ?>
                            <a href="<?php echo esc_url( $eft_order_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-icon-btn" title="<?php esc_attr_e( 'Open Order', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Open Order', 'codela-commerce-toolkit' ); ?>">
                                <?php echo wp_kses_post( codela_render_icon( 'external-link' ) ); ?>
                            </a>
                        <?php endif; ?>
                        <?php if ( $eft_receipt_url ) : ?>
                            <a href="<?php echo esc_url( $eft_receipt_url ); ?>" target="_blank" rel="noopener noreferrer" class="cdl-record-icon-btn" title="<?php esc_attr_e( 'Open Receipt', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Open Receipt', 'codela-commerce-toolkit' ); ?>">
                                <?php echo wp_kses_post( codela_render_icon( 'file-text' ) ); ?>
                            </a>
                        <?php endif; ?>
                        <?php if ( 'open' === $eft_status ) : ?>
                            <button type="button"
                                class="cdl-record-icon-btn cdl-eft-status-btn is-success"
                                data-request-id="<?php echo (int) $eft_id; ?>"
                                data-post-id="<?php echo (int) $eft_id; ?>"
                                data-nonce="<?php echo esc_attr( $reviewed_nonce ); ?>"
                                data-ajax="<?php echo esc_url( $ajax_url ); ?>"
                                data-status="<?php echo esc_attr( $eft_status ); ?>"
                                title="<?php esc_attr_e( 'Verified', 'codela-commerce-toolkit' ); ?>"
                                aria-label="<?php esc_attr_e( 'Verified', 'codela-commerce-toolkit' ); ?>">
                                <?php echo wp_kses_post( codela_render_icon( 'check' ) ); ?>
                            </button>
                        <?php endif; ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-codela-confirm="<?php esc_attr_e( 'This record will be deleted. Are you sure?', 'codela-commerce-toolkit' ); ?>">
                            <input type="hidden" name="action" value="codela_eft_delete_entry">
                            <?php wp_nonce_field( 'codela_eft_delete' ); ?>
                            <input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $eft_id ); ?>">
                            <button type="submit" class="cdl-record-icon-btn is-danger" title="<?php esc_attr_e( 'Delete', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Delete', 'codela-commerce-toolkit' ); ?>">
                                <?php echo wp_kses_post( codela_render_icon( 'trash' ) ); ?>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<?php codela_render_pagination( $paged, $total_pages, $base_url ); ?>

</div>
<?php // phpcs:enable WordPress.Security.NonceVerification.Recommended ?>

<?php codela_enqueue_inline_script( 'codela-inline-script-48d02d74e6', codela_capture_output( static function() { ?>(function() {
    var labels = {
        open:      { text: <?php echo wp_json_encode( __( 'Pending', 'codela-commerce-toolkit' ) ); ?>, className: 'pending' },
        processed: { text: <?php echo wp_json_encode( __( 'Processed', 'codela-commerce-toolkit' ) ); ?>, className: 'processed' },
        verified:  { text: <?php echo wp_json_encode( __( 'Verified', 'codela-commerce-toolkit' ) ); ?>, className: 'verified' },
        rejected:  { text: <?php echo wp_json_encode( __( 'Rejected', 'codela-commerce-toolkit' ) ); ?>, className: 'rejected' }
    };
    if (window.codelaEftManageBound) {
        return;
    }
    window.codelaEftManageBound = true;

    document.addEventListener('click', function(event) {
        var self = event.target.closest('.cdl-eft-status-btn');
        if (!self) {
            return;
        }

        event.preventDefault();
        self.disabled = true;
        var id = self.getAttribute('data-request-id') || self.getAttribute('data-post-id');
        var fd = new FormData();
        fd.append('action',  'codela_eft_mark_reviewed');
        fd.append('request_id', id);
        fd.append('post_id', id);
        fd.append('nonce',   self.getAttribute('data-nonce'));
        fetch(self.getAttribute('data-ajax'), { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(j) {
                if (!j.success) { self.disabled = false; return; }
                var lbl = labels[j.data.status] || labels.open;
                self.setAttribute('data-status', j.data.status);
                var row = self.closest('.cdl-eft-manage-row');
                if (row) {
                    row.setAttribute('data-eft-review', j.data.status);
                    row.classList.toggle('is-unread', j.data.status === 'open');
                    var tag = row.querySelector('.cdl-record-tag');
                    if (tag) {
                        tag.className = 'cdl-record-tag is-' + lbl.className;
                        tag.textContent = j.data.label || lbl.text;
                    }
                }
                if (j.data.status !== 'open') {
                    self.remove();
                    return;
                }
                self.disabled = false;
            })
            .catch(function() { self.disabled = false; });
    });
})();<?php } )  ); ?>
