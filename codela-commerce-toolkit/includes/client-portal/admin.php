<?php
/** Private admin configuration. Customer content never appears in public post lists. */
namespace Codela\ClientPortal;
if ( ! defined( 'ABSPATH' ) ) { exit; }

function admin_menu(): void {
    add_menu_page( 'Codela Müşteri Paneli', 'Müşteri Paneli', 'manage_options',
        'codela-client-portal', __NAMESPACE__ . '\\admin_home', 'dashicons-portfolio', 57 );
}
add_action( 'admin_menu', __NAMESPACE__ . '\\admin_menu', 5 );

function admin_home(): void {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $value = (string) get_option( 'codela_client_portal_enabled', 'auto' );
    $counts = [];
    foreach ( [ PROJECT => 'Projeler', DELIVERY => 'Teslimatlar', REQUEST => 'Talepler' ] as $type => $name ) {
        $obj = wp_count_posts( $type );
        $counts[] = [ $name, (int) ( $obj->publish ?? 0 ), admin_url( 'edit.php?post_type=' . $type ) ];
    }
    echo '<div class="wrap"><h1>Codela Müşteri Paneli</h1><p>Ajans müşterilerinin projeleri, teslimatları ve revizyonları. Veriler WordPress kullanıcılarına bağlıdır. Örnek proje oluşturulmaz.</p>';
    echo '<div style="display:flex;gap:16px;flex-wrap:wrap;margin:20px 0">';
    foreach ( $counts as $c ) {
        echo '<a class="button button-secondary" style="padding:14px;height:auto" href="' . esc_url( $c[2] ) . '"><strong>' . esc_html( $c[0] ) . ':</strong> ' . (int) $c[1] . '</a>';
    }
    echo '</div><form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
    echo '<input type="hidden" name="action" value="cdl_portal_settings">';
    wp_nonce_field( 'cdl_portal_settings' );
    echo '<table class="form-table"><tr><th scope="row">Portal görünürlüğü</th><td><select name="enabled">';
    foreach ( [ 'auto' => 'Otomatik (ajans şablonunda açık)', 'on' => 'Açık', 'off' => 'Kapalı' ] as $key => $label ) {
        echo '<option value="' . esc_attr( $key ) . '"' . selected( $value, $key, false ) . '>' . esc_html( $label ) . '</option>';
    }
    echo '</select><p class="description">Giriş WooCommerce hesapları üzerinden yapılır. E-ticaret şablonunda otomatik olarak kapalıdır.</p></td></tr></table>';
    submit_button( 'Kaydet' );
    echo '</form><p><strong>Durum:</strong> ' . ( enabled() ? 'Etkin' : 'Pasif' ) . '</p>';
    echo '<p>Önce müşterinin WordPress hesabını oluşturun. Sonra Projeler → Yeni Ekle ekranında hesabın e-posta adresini atayın.</p></div>';
}
function save_settings(): void {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Yetkisiz işlem', '', [ 'response' => 403 ] ); }
    check_admin_referer( 'cdl_portal_settings' );
    $value = sanitize_key( (string) ( $_POST['enabled'] ?? 'auto' ) );
    if ( ! in_array( $value, [ 'auto', 'on', 'off' ], true ) ) { $value = 'auto'; }
    update_option( 'codela_client_portal_enabled', $value, false );
    delete_option( 'codela_client_portal_rewrite_v1' );
    wp_safe_redirect( admin_url( 'admin.php?page=codela-client-portal&updated=1' ) );
    exit;
}
add_action( 'admin_post_cdl_portal_settings', __NAMESPACE__ . '\\save_settings' );

function meta_boxes(): void {
    add_meta_box( 'cdl-cp-project-fields', 'Müşteri & Proje Durumu',
        __NAMESPACE__ . '\\project_box', PROJECT, 'normal', 'high' );
    add_meta_box( 'cdl-cp-delivery-fields', 'Teslimat & Onay Bilgileri',
        __NAMESPACE__ . '\\delivery_box', DELIVERY, 'normal', 'high' );
    add_meta_box( 'cdl-cp-request-fields', 'Talep Detayı',
        __NAMESPACE__ . '\\request_box', REQUEST, 'normal', 'high' );
}
add_action( 'add_meta_boxes', __NAMESPACE__ . '\\meta_boxes' );

function project_box( $post ): void {
    wp_nonce_field( 'cdl_portal_admin_project', '_cdl_admin_nonce' );
    $id = customer_id( (int) $post->ID );
    $customer = $id ? get_userdata( $id ) : false;
    $email = $customer ? $customer->user_email : '';
    echo '<p><label for="cdl_customer_email">Müşterinin mevcut WordPress hesap e-postası</label><br><input type="email" id="cdl_customer_email" name="cdl_customer_email" class="widefat" value="' . esc_attr( $email ) . '"></p>';
    echo '<p class="description">Müşteri bulunamazsa atama değiştirilmez. Yeni hesap otomatik oluşturulmaz.</p>';
    echo '<p><label for="cdl_phase">Aşama</label><br><select id="cdl_phase" name="cdl_phase">';
    foreach ( [ 'discovery', 'design', 'development', 'launch' ] as $key ) {
        echo '<option value="' . esc_attr( $key ) . '"' . selected( phase( $post->ID ), $key, false ) . '>' . esc_html( phase_label( $key ) ) . '</option>';
    }
    echo '</select></p>';
    echo '<p><label for="cdl_percent">Tamamlanma (%)</label><br><input type="number" id="cdl_percent" name="cdl_percent" min="0" max="100" value="' . percent( $post->ID ) . '"></p>';
    $status = project_status( $post->ID );
    echo '<p><label for="cdl_status">Durum</label><br><select id="cdl_status" name="cdl_status">';
    foreach ( [ 'active', 'paused', 'complete' ] as $key ) {
        echo '<option value="' . esc_attr( $key ) . '"' . selected( $status, $key, false ) . '>' . esc_html( status_label( $key ) ) . '</option>';
    }
    echo '</select></p>';
    echo '<p><label for="cdl_next">Bir sonraki teslimat / açıklama</label><br><input type="text" id="cdl_next" name="cdl_next" class="widefat" maxlength="220" value="' . esc_attr( get_post_meta( $post->ID, '_cdl_portal_next', true ) ) . '"></p>';
    echo '<p><label for="cdl_order">İlgili WooCommerce sipariş numarası (isteğe bağlı)</label><br><input type="number" min="0" id="cdl_order" name="cdl_order" value="' . absint( get_post_meta( $post->ID, '_cdl_portal_order', true ) ) . '"></p>';
    echo '<p class="description">Sipariş, müşteri hesabıyla eşleşmiyorsa portala yansıtılmaz.</p>';
}
function delivery_box( $post ): void {
    wp_nonce_field( 'cdl_portal_admin_delivery', '_cdl_admin_nonce' );
    $project = (int) $post->post_parent;
    echo '<p><label for="cdl_delivery_project">Bağlı proje</label><br><select name="cdl_delivery_project" id="cdl_delivery_project" class="widefat">';
    echo '<option value="0">Proje seçin</option>';
    foreach ( get_posts( [ 'post_type' => PROJECT, 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC' ] ) as $item ) {
        echo '<option value="' . (int) $item->ID . '"' . selected( $project, (int) $item->ID, false ) . '>' . esc_html( $item->post_title ) . ' (#' . (int) $item->ID . ')</option>';
    }
    echo '</select></p>';
    echo '<p><label for="cdl_version">Teslimat sürümü</label><br><input type="text" maxlength="40" name="cdl_version" id="cdl_version" value="' . esc_attr( get_post_meta( $post->ID, '_cdl_portal_version', true ) ?: 'v1' ) . '"></p>';
    echo '<p><label for="cdl_preview">Herkese açık test/önizleme bağlantısı (HTTPS)</label><br><input type="url" class="widefat" name="cdl_preview" id="cdl_preview" value="' . esc_attr( get_post_meta( $post->ID, '_cdl_portal_preview', true ) ) . '"></p>';
    echo '<p class="description">Gizli belgeleri buraya koymayın. WordPress medya dosyaları için erişim kontrolü bu ilk sürümde yoktur.</p>';
    echo '<p><strong>Onay durumu:</strong> ' . esc_html( delivery_status( $post->ID ) ) . '</p>';
    if ( $who = absint( get_post_meta( $post->ID, '_cdl_portal_approved_by', true ) ) ) {
        echo '<p>Onaylayan kullanıcı #' . $who . ' · ' . esc_html( get_post_meta( $post->ID, '_cdl_portal_approved_at', true ) ) . '</p>';
    }
}
function request_box( $post ): void {
    wp_nonce_field( 'cdl_portal_admin_request', '_cdl_admin_nonce' );
    echo '<p><strong>Tür:</strong> ' . esc_html( (string) get_post_meta( $post->ID, '_cdl_portal_kind', true ) ) . '</p>';
    echo '<p><strong>Proje:</strong> #' . absint( $post->post_parent ) . '</p>';
    echo '<p><strong>Müşteri:</strong> #' . absint( get_post_meta( $post->ID, '_cdl_portal_customer', true ) ) . '</p>';
    echo '<p><label for="cdl_request_status">Talep durumu</label><br><select name="cdl_request_status" id="cdl_request_status">';
    foreach ( [ 'open' => 'Açık', 'review' => 'İnceleniyor', 'done' => 'Tamamlandı' ] as $key => $label ) {
        echo '<option value="' . esc_attr( $key ) . '"' . selected( request_status( $post->ID ), $key, false ) . '>' . esc_html( $label ) . '</option>';
    }
    echo '</select></p>';
    if ( 'brief' === (string) get_post_meta( $post->ID, '_cdl_portal_kind', true ) && 0 === (int) $post->post_parent ) {
        $created = absint( get_post_meta( $post->ID, '_cdl_portal_created_project', true ) );
        if ( $created ) {
            echo '<p><a href="' . esc_url( get_edit_post_link( $created ) ) . '">Oluşturulan projeyi aç (#' . $created . ')</a></p>';
        } else {
            echo '<p><strong>Başvuru kabul edildiğinde projeyi aç:</strong></p>';
            echo '<button type="submit" form="cdl-portal-accept-brief-form" class="button button-primary">Başvuruyu Projeye Dönüştür</button>';
        }
    }
}

/* Admin post editor already owns a form: keep this second POST form outside it. */
function accept_brief_form(): void {
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    if ( ! $screen || 'post' !== $screen->base || REQUEST !== $screen->post_type || ! current_user_can( 'manage_options' ) ) { return; }
    $brief_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
    $post = $brief_id ? get_post( $brief_id ) : null;
    if ( ! $post || 'brief' !== get_post_meta( $brief_id, '_cdl_portal_kind', true ) ) { return; }
    echo '<form id="cdl-portal-accept-brief-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    echo '<input type="hidden" name="action" value="cdl_portal_accept_brief"><input type="hidden" name="brief_id" value="' . $brief_id . '">';
    wp_nonce_field( 'cdl_portal_accept_brief_' . $brief_id );
    echo '</form>';
}
add_action( 'admin_footer', __NAMESPACE__ . '\\accept_brief_form' );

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
    if ( $existing ) { wp_safe_redirect( get_edit_post_link( $existing, 'raw' ) ); exit; }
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
    wp_safe_redirect( get_edit_post_link( $id, 'raw' ) );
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
            remove_action( 'save_post', __NAMESPACE__ . '\\save_meta', 20 );
            wp_update_post( [ 'ID' => $post_id, 'post_parent' => $project ] );
            add_action( 'save_post', __NAMESPACE__ . '\\save_meta', 20, 2 );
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
            if ( $before !== $status && $post->post_parent ) {
                event( (int) $post->post_parent, 'Talep güncellendi', $post->post_title . ' · ' . $status );
            }
        }
    }
}
add_action( 'save_post', __NAMESPACE__ . '\\save_meta', 20, 2 );

add_action( 'admin_notices', static function (): void {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $key = 'cdl_portal_missing_user_' . get_current_user_id();
    if ( get_transient( $key ) ) {
        delete_transient( $key );
        echo '<div class="notice notice-error"><p>Proje müşterisi bulunamadı. Mevcut WordPress hesabının e-postasını girin; atama değiştirilmedi.</p></div>';
    }
} );
