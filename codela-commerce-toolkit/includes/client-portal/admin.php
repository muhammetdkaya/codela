<?php
/** Private admin configuration. Customer content never appears in public post lists. */
namespace Codela\ClientPortal;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Read pending portal requests directly; no duplicate queue or customer data. */
function pending_requests( int $limit = 100 ): array {
    if ( ! current_user_can( 'manage_options' ) ) { return []; }
    return get_posts( [
        'post_type' => REQUEST, 'post_status' => 'publish', 'numberposts' => max( 1, min( 100, $limit ) ),
        'orderby' => 'date', 'order' => 'DESC',
        'meta_query' => [ [ 'key' => '_cdl_portal_request_status', 'value' => [ 'open', 'review' ], 'compare' => 'IN' ] ],
    ] );
}

function brain_tasks( int $limit ): array {
    $tasks = [];
    foreach ( pending_requests( $limit ) as $request ) {
        $id = (int) $request->ID;
        $project_id = (int) ( $request->post_parent ?? 0 );
        $project = valid_record( PROJECT, $project_id ) ? get_post( $project_id ) : null;
        $context = record_customer_name( REQUEST, $id );
        $context .= ' · ' . ( $project ? $project->post_title : __( 'New project application', 'codela-commerce-toolkit' ) );
        $tasks[] = [
            'id' => 'client-portal_' . $id, 'module' => 'client-portal', 'module_label' => __( 'Projects', 'codela-commerce-toolkit' ),
            'title' => $request->post_title, 'desc' => $context . ' · ' . record_statuses( REQUEST )[ request_status( $id ) ],
            'severity' => 'warning', 'category' => 'projects', 'icon' => 'inbox',
            'actions' => [ [ 'action' => 'open_url', 'label' => __( 'Review request', 'codela-commerce-toolkit' ), 'payload' => [ 'url' => record_url( REQUEST, $id ) ] ] ],
        ];
    }
    return $tasks;
}

/** Shared customer identity for the record list, detail and Brain card. */
function record_customer_name( string $type, int $id ): string {
    $record = get_post( $id );
    $customer = customer_id( DELIVERY === $type && $record ? (int) $record->post_parent : $id );
    $user = $customer ? get_userdata( $customer ) : null;
    if ( $user ) { return $user->display_name; }
    // Existing public briefs keep their contact details in the private body.
    if ( REQUEST === $type && $record && preg_match( '/^Ad \/ Marka: ([^\r\n]+)/u', $record->post_content, $match ) ) { return $match[1]; }
    return __( 'Unassigned customer', 'codela-commerce-toolkit' );
}

/** Keep related work on its project, using the same record links and cards. */
function render_project_records( int $id ): void {
    if ( ! current_user_can( 'manage_options' ) || ! valid_record( PROJECT, $id ) ) { return; }
    foreach ( [ REQUEST, DELIVERY ] as $type ) {
        $records = get_posts( [ 'post_type' => $type, 'post_status' => 'publish', 'post_parent' => $id, 'numberposts' => -1, 'orderby' => 'date', 'order' => 'DESC' ] );
        echo '<section class="cdl-record-panel"><div class="cdl-record-filters"><h3>' . esc_html( record_types()[ $type ] ) . '</h3>';
        if ( DELIVERY === $type ) { echo '<a class="codela-btn cdl-btn-compact" href="' . esc_url( record_url( DELIVERY, 0, [ 'portal_new' => 1, 'portal_project' => $id ] ) ) . '">Yeni teslimat</a>'; }
        echo '</div><div class="cdl-record-list">';
        if ( ! $records ) { echo '<div class="cdl-record-empty">Henüz kayıt yok.</div>'; }
        foreach ( $records as $record ) {
            echo '<div class="cdl-record-row"><a class="cdl-record-main cdl-portal-related" href="' . esc_url( record_url( $type, (int) $record->ID ) ) . '"><span>' . esc_html( $record->post_title ) . '</span><span>' . esc_html( record_statuses( $type )[ record_status( $type, (int) $record->ID ) ] ) . '</span></a></div>';
        }
        echo '</div></section>';
    }
}

function record_types(): array {
    return [ REQUEST => __( 'Requests', 'codela-commerce-toolkit' ), PROJECT => __( 'Projects', 'codela-commerce-toolkit' ), DELIVERY => __( 'Deliveries', 'codela-commerce-toolkit' ) ];
}
function record_url( string $type = REQUEST, int $id = 0, array $args = [] ): string {
    return \codela_get_brain_tab_url( 'client-portal', array_merge( [ 'portal_type' => $type ], $id ? [ 'portal_id' => $id ] : [], $args ) );
}
function valid_record( string $type, int $id ): bool {
    $record = $id > 0 ? get_post( $id ) : null;
    return isset( record_types()[ $type ] ) && $record && $type === $record->post_type && 'publish' === $record->post_status;
}
function record_statuses( string $type ): array {
    if ( REQUEST === $type ) { return [ 'open' => 'Açık', 'review' => 'İnceleniyor', 'done' => 'Tamamlandı' ]; }
    if ( PROJECT === $type ) { return [ 'active' => 'Aktif', 'paused' => 'Beklemede', 'complete' => 'Tamamlandı' ]; }
    return [ 'pending' => 'Onay bekliyor', 'revision' => 'Revizyon', 'approved' => 'Onaylandı' ];
}
function record_status( string $type, int $id ): string {
    return REQUEST === $type ? request_status( $id ) : ( PROJECT === $type ? project_status( $id ) : delivery_status( $id ) );
}
function record_status_class( string $status ): string {
    return in_array( $status, [ 'done', 'complete', 'approved' ], true ) ? 'approved' : ( in_array( $status, [ 'open', 'pending' ], true ) ? 'new' : 'answered' );
}
/** The same record-list, avatar, filters and form primitives as Helpdesk and Quotes. */
function admin_home(): void {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    // Read-only routing; every mutation below requires its own POST nonce.
    $types = record_types();
    $type = sanitize_key( (string) wp_unslash( $_GET['portal_type'] ?? REQUEST ) );
    if ( ! isset( $types[ $type ] ) ) { $type = REQUEST; }
    $id = absint( $_GET['portal_id'] ?? 0 );
    $create = '1' === (string) ( $_GET['portal_new'] ?? '' ) && REQUEST !== $type;
    echo '<nav class="cdl-portal-tabs cdl-record-filter-tabs" aria-label="' . esc_attr__( 'Projects', 'codela-commerce-toolkit' ) . '">';
    foreach ( $types as $key => $name ) {
        echo '<a class="cdl-record-filter-tab' . ( $key === $type ? ' is-active' : '' ) . '" href="' . esc_url( record_url( $key ) ) . '"' . ( $key === $type ? ' aria-current="page"' : '' ) . '>' . esc_html( $name ) . '</a>';
    }
    echo '</nav>';
    if ( $id || $create ) {
        if ( $id && ! valid_record( $type, $id ) ) { echo '<div class="cdl-record-empty">Kayıt bulunamadı.</div>'; return; }
        render_record( $type, $id );
        return;
    }
    $statuses = record_statuses( $type );
    $filter = sanitize_key( (string) wp_unslash( $_GET['portal_status'] ?? 'all' ) );
    if ( ! isset( $statuses[ $filter ] ) ) { $filter = 'all'; }
    $search = sanitize_text_field( wp_unslash( (string) ( $_GET['portal_search'] ?? '' ) ) );
    $page = max( 1, absint( $_GET['paged'] ?? 1 ) );
    $query_args = [ 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => 10, 'paged' => $page, 'orderby' => 'date', 'order' => 'DESC', 's' => $search ];
    if ( 'all' !== $filter ) {
        $key = REQUEST === $type ? '_cdl_portal_request_status' : ( PROJECT === $type ? '_cdl_portal_status' : '_cdl_portal_delivery_status' );
        $query_args['meta_query'] = [ [ 'key' => $key, 'value' => $filter ] ];
        if ( $filter === array_key_first( $statuses ) ) { $query_args['meta_query'] = [ 'relation' => 'OR', [ 'key' => $key, 'value' => $filter ], [ 'key' => $key, 'compare' => 'NOT EXISTS' ] ]; }
    }
    $q = new \WP_Query( $query_args );
    echo '<div class="cdl-record-panel cdl-record-panel--portal" data-cdl-record-panel="portal-' . esc_attr( $type ) . '"><div class="cdl-record-filters"><div class="cdl-record-filter-tabs">';
    foreach ( [ 'all' => 'Tümü' ] + $statuses as $key => $label ) {
        echo '<a class="cdl-record-filter-tab' . ( $filter === $key ? ' is-active' : '' ) . '" href="' . esc_url( record_url( $type, 0, [ 'portal_status' => $key, 'portal_search' => $search ] ) ) . '">' . esc_html( $label ) . '</a>';
    }
    echo '</div><div class="cdl-record-filter-tools"><form class="cdl-record-search" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
    foreach ( [ 'page' => 'codela-commerce-toolkit', 'view' => 'brain', 'tab' => 'client-portal', 'portal_type' => $type, 'portal_status' => $filter ] as $key => $value ) {
        echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
    }
    echo '<input type="search" name="portal_search" value="' . esc_attr( $search ) . '" placeholder="Ara" aria-label="Ara"></form>';
    if ( REQUEST !== $type ) { echo '<a class="codela-btn cdl-btn-compact" href="' . esc_url( record_url( $type, 0, [ 'portal_new' => 1 ] ) ) . '">Yeni kayıt</a>'; }
    echo '</div></div><div class="cdl-record-list cdl-record-list--messages">';
    if ( ! $q->posts ) { echo '<div class="cdl-record-empty"><div class="cdl-record-empty-title">Kayıt bulunamadı</div></div>'; }
    foreach ( $q->posts as $record ) {
        $rid = (int) $record->ID;
        $status = record_status( $type, $rid );
        $name = record_customer_name( $type, $rid );
        echo '<div class="cdl-record-row' . ( 'open' === $status ? ' is-unread' : '' ) . '"><a class="cdl-record-main" href="' . esc_url( record_url( $type, $rid ) ) . '">';
        echo wp_kses_post( \codela_record_avatar_html( $name, $rid, 'user', 'is-' . record_status_class( $status ) ) );
        echo '<span class="cdl-record-name">' . esc_html( $name ) . '</span><span class="cdl-record-separator" aria-hidden="true"></span><span class="cdl-record-subject">' . esc_html( $record->post_title ) . '</span><span class="cdl-record-meta"><span class="cdl-record-tag is-' . esc_attr( record_status_class( $status ) ) . '">' . esc_html( $statuses[ $status ] ?? $status ) . '</span><span class="cdl-record-time">' . esc_html( \codela_record_time_label( (int) get_post_time( 'U', false, $rid ) ) ) . '</span></span></a></div>';
    }
    echo '</div></div>';
    if ( $q->max_num_pages > 1 ) {
        echo '<div class="cdl-pagination">';
        if ( $page > 1 ) { echo '<a class="codela-btn cdl-btn-compact" href="' . esc_url( record_url( $type, 0, [ 'portal_status' => $filter, 'portal_search' => $search, 'paged' => $page - 1 ] ) ) . '">Önceki</a>'; }
        echo '<span>' . esc_html( $page . ' / ' . $q->max_num_pages ) . '</span>';
        if ( $page < $q->max_num_pages ) { echo '<a class="codela-btn cdl-btn-compact" href="' . esc_url( record_url( $type, 0, [ 'portal_status' => $filter, 'portal_search' => $search, 'paged' => $page + 1 ] ) ) . '">Sonraki</a>'; }
        echo '</div>';
    }
}
function render_record( string $type, int $id ): void {
    if ( ! current_user_can( 'manage_options' ) || ( $id && ! valid_record( $type, $id ) ) || ( ! $id && REQUEST === $type ) ) { return; }
    $post = $id ? get_post( $id ) : (object) [ 'ID' => 0, 'post_parent' => 0, 'post_title' => '', 'post_content' => '' ];
    echo '<div class="codela-card"><div class="codela-card-head"><h3>' . esc_html( $id ? $post->post_title : 'Yeni kayıt' ) . '</h3><a class="codela-btn cdl-btn-compact" href="' . esc_url( record_url( $type ) ) . '">Listeye dön</a></div><div class="codela-card-body cdl-settings-form">';
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cdl-flex-col cdl-settings-form"><input type="hidden" name="action" value="cdl_portal_save_record"><input type="hidden" name="portal_type" value="' . esc_attr( $type ) . '"><input type="hidden" name="portal_id" value="' . esc_attr( $id ) . '">';
    wp_nonce_field( 'cdl_portal_save_' . $type . '_' . $id );
    if ( REQUEST === $type ) {
        echo '<div class="cdl-field"><span class="cdl-label">Başvuru / talep</span><div>' . nl2br( esc_html( $post->post_content ) ) . '</div></div>';
        request_box( $post );
    } else {
        echo '<label class="cdl-field"><span class="cdl-label">Başlık</span><input class="cdl-input" required name="portal_title" value="' . esc_attr( $post->post_title ) . '"></label><label class="cdl-field"><span class="cdl-label">Açıklama</span><textarea class="cdl-input" rows="5" name="portal_content">' . esc_textarea( $post->post_content ) . '</textarea></label>';
        if ( PROJECT === $type ) { project_box( $post ); } else { delivery_box( $post ); }
    }
    echo '<button type="submit" class="codela-btn">Kaydet</button></form>';
    if ( REQUEST === $type && 'brief' === get_post_meta( $id, '_cdl_portal_kind', true ) && ! $post->post_parent && ! get_post_meta( $id, '_cdl_portal_created_project', true ) ) {
        echo '<form id="cdl-portal-accept-brief-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="cdl_portal_accept_brief"><input type="hidden" name="brief_id" value="' . esc_attr( $id ) . '">';
        wp_nonce_field( 'cdl_portal_accept_brief_' . $id );
        echo '</form>';
    }
    if ( REQUEST === $type ) {
        echo '<div class="cdl-record-list cdl-record-list--messages">';
        foreach ( array_reverse( request_messages( $id ) ) as $message ) {
            echo '<div class="cdl-record-row"><div class="cdl-record-main"><span class="cdl-record-name">' . esc_html( $message->post_title ) . '</span><span class="cdl-record-subject">' . nl2br( esc_html( $message->post_content ) ) . '</span><span class="cdl-record-time">' . esc_html( \codela_record_time_label( (int) get_post_time( 'U', false, $message->ID ) ) ) . '</span></div></div>';
        }
        echo '</div>';
        if ( 'done' !== request_status( $id ) && (int) get_post_meta( $id, '_cdl_portal_customer', true ) ) {
            echo '<form class="cdl-flex-col cdl-settings-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="cdl_portal_admin_reply"><input type="hidden" name="request_id" value="' . esc_attr( $id ) . '">';
            wp_nonce_field( 'cdl_portal_admin_reply_' . $id );
            echo '<label class="cdl-field"><span class="cdl-label">Yanıt</span><textarea class="cdl-input" name="message" required maxlength="4000" rows="4"></textarea></label><button class="codela-btn" type="submit">Yanıt gönder</button></form>';
        }
    }
    echo '</div></div>';
    if ( PROJECT === $type && $id ) { render_project_records( $id ); }
}
function admin_reply(): void {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Yetkisiz işlem', '', [ 'response' => 403 ] ); }
    $id = absint( $_POST['request_id'] ?? 0 );
    check_admin_referer( 'cdl_portal_admin_reply_' . $id );
    if ( ! add_request_message( $id, wp_unslash( (string) ( $_POST['message'] ?? '' ) ) ) ) { wp_die( 'Yanıt kaydedilemedi.', '', [ 'response' => 400 ] ); }
    wp_safe_redirect( record_url( REQUEST, $id ) ); exit;
}
add_action( 'admin_post_cdl_portal_admin_reply', __NAMESPACE__ . '\\admin_reply' );
function save_record(): void {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Yetkisiz işlem', '', [ 'response' => 403 ] ); }
    $type = sanitize_key( (string) wp_unslash( $_POST['portal_type'] ?? '' ) );
    $id = absint( $_POST['portal_id'] ?? 0 );
    check_admin_referer( 'cdl_portal_save_' . $type . '_' . $id );
    if ( ! isset( record_types()[ $type ] ) || ( $id && ! valid_record( $type, $id ) ) || ( ! $id && REQUEST === $type ) ) { wp_die( 'Geçersiz kayıt.', '', [ 'response' => 400 ] ); }
    $kind = PROJECT === $type ? 'project' : ( DELIVERY === $type ? 'delivery' : 'request' );
    $nonce = sanitize_text_field( wp_unslash( (string) ( $_POST['_cdl_admin_nonce'] ?? '' ) ) );
    if ( ! wp_verify_nonce( $nonce, 'cdl_portal_admin_' . $kind ) ) { wp_die( 'Geçersiz işlem.', '', [ 'response' => 403 ] ); }
    if ( REQUEST !== $type ) {
        $title = sanitize_text_field( wp_unslash( (string) ( $_POST['portal_title'] ?? '' ) ) );
        if ( '' === $title ) { wp_die( 'Başlık zorunludur.', '', [ 'response' => 400 ] ); }
        if ( DELIVERY === $type && ! valid_record( PROJECT, absint( $_POST['cdl_delivery_project'] ?? 0 ) ) ) { wp_die( 'Geçerli bir proje seçin.', '', [ 'response' => 400 ] ); }
        $data = [ 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => wp_kses_post( wp_unslash( (string) ( $_POST['portal_content'] ?? '' ) ) ) ];
        $result = $id ? wp_update_post( wp_slash( [ 'ID' => $id ] + $data ), true ) : wp_insert_post( wp_slash( $data + [ 'post_author' => get_current_user_id() ] ), true );
        if ( is_wp_error( $result ) || ! $result ) { wp_die( 'Kayıt kaydedilemedi.', '', [ 'response' => 500 ] ); }
        $id = (int) $result;
    }
    save_meta( $id, get_post( $id ) );
    wp_safe_redirect( record_url( $type, $id ) );
    exit;
}
add_action( 'admin_post_cdl_portal_save_record', __NAMESPACE__ . '\\save_record' );

function project_box( $post ): void {
    wp_nonce_field( 'cdl_portal_admin_project', '_cdl_admin_nonce' );
    $id = customer_id( (int) $post->ID );
    $customer = $id ? get_userdata( $id ) : false;
    $email = $customer ? $customer->user_email : '';
    echo '<p class="cdl-field"><label class="cdl-label" for="cdl_customer_email">Müşterinin mevcut WordPress hesap e-postası</label><input type="email" id="cdl_customer_email" name="cdl_customer_email" class="cdl-input" value="' . esc_attr( $email ) . '"></p>';
    echo '<p class="description">Müşteri bulunamazsa atama değiştirilmez. Yeni hesap otomatik oluşturulmaz.</p>';
    echo '<p class="cdl-field"><label class="cdl-label" for="cdl_phase">Aşama</label><select class="cdl-input" id="cdl_phase" name="cdl_phase">';
    foreach ( [ 'discovery', 'design', 'development', 'launch' ] as $key ) {
        echo '<option value="' . esc_attr( $key ) . '"' . selected( phase( $post->ID ), $key, false ) . '>' . esc_html( phase_label( $key ) ) . '</option>';
    }
    echo '</select></p>';
    echo '<p class="cdl-field"><label class="cdl-label" for="cdl_percent">Tamamlanma (%)</label><input class="cdl-input" type="number" id="cdl_percent" name="cdl_percent" min="0" max="100" value="' . percent( $post->ID ) . '"></p>';
    $status = project_status( $post->ID );
    echo '<p class="cdl-field"><label class="cdl-label" for="cdl_status">Durum</label><select class="cdl-input" id="cdl_status" name="cdl_status">';
    foreach ( [ 'active', 'paused', 'complete' ] as $key ) {
        echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( status_label( $key ) ) . '</option>';
    }
    echo '</select></p>';
    echo '<p class="cdl-field"><label class="cdl-label" for="cdl_next">Bir sonraki teslimat / açıklama</label><input type="text" id="cdl_next" name="cdl_next" class="cdl-input" maxlength="220" value="' . esc_attr( get_post_meta( $post->ID, '_cdl_portal_next', true ) ) . '"></p>';
    echo '<p class="cdl-field"><label class="cdl-label" for="cdl_order">İlgili WooCommerce sipariş numarası (isteğe bağlı)</label><input class="cdl-input" type="number" min="0" id="cdl_order" name="cdl_order" value="' . absint( get_post_meta( $post->ID, '_cdl_portal_order', true ) ) . '"></p>';
    echo '<p class="description">Sipariş, müşteri hesabıyla eşleşmiyorsa portala yansıtılmaz.</p>';
}
function delivery_box( $post ): void {
    wp_nonce_field( 'cdl_portal_admin_delivery', '_cdl_admin_nonce' );
    $project = (int) $post->post_parent;
    if ( ! $post->ID && valid_record( PROJECT, absint( $_GET['portal_project'] ?? 0 ) ) ) { $project = absint( $_GET['portal_project'] ); }
    echo '<p class="cdl-field"><label class="cdl-label" for="cdl_delivery_project">Bağlı proje</label><select class="cdl-input" name="cdl_delivery_project" id="cdl_delivery_project">';
    echo '<option value="0">Proje seçin</option>';
    foreach ( get_posts( [ 'post_type' => PROJECT, 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC' ] ) as $item ) {
        echo '<option value="' . (int) $item->ID . '"' . selected( $project, (int) $item->ID, false ) . '>' . esc_html( $item->post_title ) . ' (#' . (int) $item->ID . ')</option>';
    }
    echo '</select></p>';
    echo '<p class="cdl-field"><label class="cdl-label" for="cdl_version">Teslimat sürümü</label><input class="cdl-input" type="text" maxlength="40" name="cdl_version" id="cdl_version" value="' . esc_attr( get_post_meta( $post->ID, '_cdl_portal_version', true ) ?: 'v1' ) . '"></p>';
    echo '<p class="cdl-field"><label class="cdl-label" for="cdl_preview">Herkese açık test/önizleme bağlantısı (HTTPS)</label><input type="url" class="cdl-input" name="cdl_preview" id="cdl_preview" value="' . esc_attr( get_post_meta( $post->ID, '_cdl_portal_preview', true ) ) . '"></p>';
    echo '<p class="description">Gizli belgeleri buraya koymayın. WordPress medya dosyaları için erişim kontrolü bu ilk sürümde yoktur.</p>';
    echo '<p><strong>Onay durumu:</strong> ' . esc_html( record_statuses( DELIVERY )[ delivery_status( $post->ID ) ] ) . '</p>';
    if ( $who = absint( get_post_meta( $post->ID, '_cdl_portal_approved_by', true ) ) ) {
        echo '<p>Onaylayan kullanıcı #' . $who . ' · ' . esc_html( get_post_meta( $post->ID, '_cdl_portal_approved_at', true ) ) . '</p>';
    }
}
function request_box( $post ): void {
    wp_nonce_field( 'cdl_portal_admin_request', '_cdl_admin_nonce' );
    echo '<p><strong>Tür:</strong> ' . esc_html( [ 'brief' => 'Proje başvurusu', 'quote' => 'Teklif talebi', 'request' => 'Talep', 'revision' => 'Revizyon' ][ (string) get_post_meta( $post->ID, '_cdl_portal_kind', true ) ] ?? 'Talep' ) . '</p>';
    if ( valid_record( PROJECT, (int) $post->post_parent ) ) {
        echo '<p><strong>Proje:</strong> <a href="' . esc_url( record_url( PROJECT, (int) $post->post_parent ) ) . '">' . esc_html( get_post( $post->post_parent )->post_title ) . '</a></p>';
    }
    echo '<p><strong>Müşteri:</strong> ' . esc_html( record_customer_name( REQUEST, (int) $post->ID ) ) . '</p>';
    echo '<p class="cdl-field"><label class="cdl-label" for="cdl_request_status">Talep durumu</label><select class="cdl-input" name="cdl_request_status" id="cdl_request_status">';
    foreach ( [ 'open' => 'Açık', 'review' => 'İnceleniyor', 'done' => 'Tamamlandı' ] as $key => $label ) {
        echo '<option value="' . esc_attr( $key ) . '"' . selected( request_status( $post->ID ), $key, false ) . '>' . esc_html( $label ) . '</option>';
    }
    echo '</select></p>';
    if ( 'brief' === (string) get_post_meta( $post->ID, '_cdl_portal_kind', true ) && 0 === (int) $post->post_parent ) {
        $created = absint( get_post_meta( $post->ID, '_cdl_portal_created_project', true ) );
        if ( $created ) {
            echo '<p><a href="' . esc_url( record_url( PROJECT, $created ) ) . '">Oluşturulan projeyi aç (#' . $created . ')</a></p>';
        } else {
            echo '<p><strong>Başvuru kabul edildiğinde projeyi aç:</strong></p>';
            echo '<button type="submit" form="cdl-portal-accept-brief-form" class="codela-btn">Başvuruyu Projeye Dönüştür</button>';
        }
    }
}

function accept_brief(): void {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Yetkisiz işlem', '', [ 'response' => 403 ] ); }
    $brief_id = absint( $_POST['brief_id'] ?? 0 );
    check_admin_referer( 'cdl_portal_accept_brief_' . $brief_id );
    $brief = get_post( $brief_id );
    $customer = absint( get_post_meta( $brief_id, '_cdl_portal_customer', true ) );
    if ( ! $brief || REQUEST !== $brief->post_type || 'publish' !== $brief->post_status
        || $brief->post_parent || 'brief' !== (string) get_post_meta( $brief_id, '_cdl_portal_kind', true )
        || ! $customer || ! get_userdata( $customer ) ) {
        wp_die( 'Geçersiz proje başvurusu.', '', [ 'response' => 400 ] );
    }
    $existing = absint( get_post_meta( $brief_id, '_cdl_portal_created_project', true ) );
    if ( $existing ) { wp_safe_redirect( record_url( PROJECT, $existing ) ); exit; }
    $id = wp_insert_post( [ 'post_type' => PROJECT, 'post_status' => 'publish',
        'post_title' => $brief->post_title, 'post_content' => $brief->post_content,
        'post_author' => get_current_user_id() ], true );
    if ( ! $id || is_wp_error( $id ) ) { wp_die( 'Proje oluşturulamadı.', '', [ 'response' => 500 ] ); }
    update_post_meta( $id, '_cdl_portal_customer', $customer );
    update_post_meta( $id, '_cdl_portal_phase', 'discovery' );
    update_post_meta( $id, '_cdl_portal_percent', 0 );
    update_post_meta( $id, '_cdl_portal_status', 'active' );
    update_post_meta( $id, '_cdl_portal_next', 'Keşif planlanıyor' );
    update_post_meta( $brief_id, '_cdl_portal_created_project', $id );
    update_post_meta( $brief_id, '_cdl_portal_request_status', 'done' );
    event( (int) $id, 'Proje oluşturuldu', 'Başvuru #' . $brief_id . ' kabul edildi' );
    wp_safe_redirect( record_url( PROJECT, $id ) );
    exit;
}
add_action( 'admin_post_cdl_portal_accept_brief', __NAMESPACE__ . '\\accept_brief' );

function save_meta( int $post_id, $post ): void {
    if ( ! $post || ! in_array( $post->post_type, [ PROJECT, DELIVERY, REQUEST ], true )
        || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id )
        || ! current_user_can( 'manage_options' ) ) { return; }
    $type = PROJECT === $post->post_type ? 'project' : ( DELIVERY === $post->post_type ? 'delivery' : 'request' );
    $nonce = isset( $_POST['_cdl_admin_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_cdl_admin_nonce'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'cdl_portal_admin_' . $type ) ) { return; }
    if ( PROJECT === $post->post_type ) {
        $email = sanitize_email( wp_unslash( (string) ( $_POST['cdl_customer_email'] ?? '' ) ) );
        if ( $email ) {
            $customer = get_user_by( 'email', $email );
            if ( $customer ) { update_post_meta( $post_id, '_cdl_portal_customer', (int) $customer->ID ); }
            else { set_transient( 'cdl_portal_missing_user_' . get_current_user_id(), 1, MINUTE_IN_SECONDS ); }
        } else {
            delete_post_meta( $post_id, '_cdl_portal_customer' );
        }
        $phase = sanitize_key( (string) ( $_POST['cdl_phase'] ?? 'discovery' ) );
        update_post_meta( $post_id, '_cdl_portal_phase', in_array( $phase, [ 'discovery', 'design', 'development', 'launch' ], true ) ? $phase : 'discovery' );
        update_post_meta( $post_id, '_cdl_portal_percent', min( 100, max( 0, (int) ( $_POST['cdl_percent'] ?? 0 ) ) ) );
        $status = sanitize_key( (string) ( $_POST['cdl_status'] ?? 'active' ) );
        update_post_meta( $post_id, '_cdl_portal_status', in_array( $status, [ 'active', 'paused', 'complete' ], true ) ? $status : 'active' );
        update_post_meta( $post_id, '_cdl_portal_next', sanitize_text_field( wp_unslash( (string) ( $_POST['cdl_next'] ?? '' ) ) ) );
        update_post_meta( $post_id, '_cdl_portal_order', absint( $_POST['cdl_order'] ?? 0 ) );
    } elseif ( DELIVERY === $post->post_type ) {
        $project = absint( $_POST['cdl_delivery_project'] ?? 0 );
        $parent = get_post( $project );
        if ( $parent && PROJECT === $parent->post_type && $project !== (int) $post->post_parent ) {
            wp_update_post( [ 'ID' => $post_id, 'post_parent' => $project ] );
        }
        $version = sanitize_text_field( wp_unslash( (string) ( $_POST['cdl_version'] ?? 'v1' ) ) );
        $version = substr( $version, 0, 40 ) ?: 'v1';
        $old = (string) get_post_meta( $post_id, '_cdl_portal_version', true );
        if ( $old !== $version ) {
            update_post_meta( $post_id, '_cdl_portal_delivery_status', 'pending' );
            delete_post_meta( $post_id, '_cdl_portal_approved_by' );
            delete_post_meta( $post_id, '_cdl_portal_approved_at' );
            delete_post_meta( $post_id, '_cdl_portal_approved_version' );
        }
        update_post_meta( $post_id, '_cdl_portal_version', $version );
        $link = esc_url_raw( wp_unslash( (string) ( $_POST['cdl_preview'] ?? '' ) ), [ 'https' ] );
        update_post_meta( $post_id, '_cdl_portal_preview', 0 === strpos( $link, 'https://' ) ? $link : '' );
    } else {
        $status = sanitize_key( (string) ( $_POST['cdl_request_status'] ?? 'open' ) );
        if ( in_array( $status, [ 'open', 'review', 'done' ], true ) ) {
            $before = request_status( $post_id );
            update_post_meta( $post_id, '_cdl_portal_request_status', $status );
            if ( $before !== $status ) {
                if ( $post->post_parent ) { event( (int) $post->post_parent, 'Talep güncellendi', $post->post_title . ' · ' . $status ); }
                request_event( 'request_status_changed', $post_id );
            }
        }
    }
}
add_action( 'admin_notices', static function (): void {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $key = 'cdl_portal_missing_user_' . get_current_user_id();
    if ( get_transient( $key ) ) {
        delete_transient( $key );
        echo '<div class="notice notice-error"><p>Proje müşterisi bulunamadı. Mevcut WordPress hesabının e-postasını girin; atama değiştirilmedi.</p></div>';
    }
} );
