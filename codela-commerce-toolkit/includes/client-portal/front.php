<?php
/** Server-rendered portal views using the supplied Codela three-screen design. */
namespace Codela\ClientPortal;
if ( ! defined( 'ABSPATH' ) ) { exit; }

function portal_notice(): void {
    $key = isset( $_GET['portal_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['portal_notice'] ) ) : '';
    $messages = [
        'request_saved' => 'Talebin projeye eklendi.',
        'brief_saved' => 'Proje başvurun alındı. İnceleme sonrasında sana dönüş yapacağız.',
        'approved' => 'Teslimat onayın kaydedildi.',
        'invalid' => 'İşlem tamamlanamadı. Bilgileri kontrol et.',
        'failed' => 'İşlem sırasında hata oluştu. Lütfen tekrar dene.',
        'wait' => 'Bir önceki işlem tamamlanıyor. Biraz sonra yeniden deneyebilirsin.',
    ];
    if ( isset( $messages[ $key ] ) ) {
        echo '<p class="cdl-cp-notice" role="status">' . esc_html( $messages[ $key ] ) . '</p>';
    }
}
function kicker( string $value ): void {
    echo '<span class="cdl-cp-kicker"><i aria-hidden="true"></i>' . esc_html( $value ) . '</span>';
}
function progress( int $pct, bool $done = false ): void {
    $pct = max( 0, min( 100, $pct ) );
    echo '<div class="cdl-cp-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pct . '" aria-label="Proje ilerlemesi">';
    echo '<span class="' . ( $done ? 'is-done' : '' ) . '" style="width:' . $pct . '%"></span></div>';
}
function project_start_url(): string {
    return function_exists( 'codela_sf_agency_project_url' ) ? (string) \codela_sf_agency_project_url() : '';
}
function project_start_action( string $label, string $class, string $target ): string {
    if ( $target ) { return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $target ) . '">' . esc_html( $label ) . '</a>'; }
    return '<button type="button" class="' . esc_attr( $class ) . '" data-cdl-drawer-open="brief">' . esc_html( $label ) . '</button>';
}
function render_list(): void {
    $start = project_start_url();
    portal_notice();
    echo '<div class="cdl-cp-heading"><div>';
    kicker( 'HESABIM' );
    echo '<h1>Projelerim</h1></div>' . project_start_action( '+ Yeni Proje', 'cdl-cp-glass cdl-cp-action', $start ) . '</div>';
    $projects = project_list();
    $briefs = customer_briefs();
    echo '<div class="cdl-cp-project-list">';
    if ( ! $projects ) {
        echo '<section class="cdl-cp-surface cdl-cp-empty"><h2>Henüz aktif projen yok.</h2><p>' . ( $briefs ? 'Başvurularını aşağıdan takip edebilirsin.' : 'İlk proje başvurunu oluşturabilirsin.' ) . '</p>' . ( $briefs ? '' : project_start_action( 'Yeni Proje Başlat', 'cdl-cp-primary', $start ) ) . '</section>';
    }
    foreach ( $projects as $p ) {
        $id = (int) $p->ID;
        $status = project_status( $id );
        $pct = percent( $id );
        $ds = children( DELIVERY, $id );
        $rs = children( REQUEST, $id );
        $unresolved = count( array_filter( $rs, static function ( $r ): bool { return 'done' !== request_status( (int) $r->ID ); } ) );
        $approvals = count( array_filter( $ds, static function ( $d ): bool { return 'pending' === delivery_status( (int) $d->ID ); } ) );
        echo '<a href="' . esc_url( url( $id ) ) . '" class="cdl-cp-surface cdl-cp-project">';
        echo '<div class="cdl-cp-project-top"><div>';
        echo '<span class="cdl-cp-status">' . esc_html( $approvals ? '● Onay bekliyor' : status_label( $status ) ) . '</span>';
        echo '<h2>' . esc_html( $p->post_title ) . '</h2>';
        $next = (string) get_post_meta( $id, '_cdl_portal_next', true );
        if ( $next ) { echo '<p>' . esc_html( $next ) . '</p>'; }
        echo '</div><div class="cdl-cp-metric"><strong>%' . $pct . '</strong><span>' . esc_html( phase_label( phase( $id ) ) ) . '</span></div></div>';
        progress( $pct, 'complete' === $status );
        echo '<div class="cdl-cp-project-foot"><span>' . count( $ds ) . ' teslimat · ' . $unresolved . ' açık talep</span><span>Projeyi aç &rarr;</span></div>';
        echo '</a>';
    }
    echo '</div>';
    if ( $briefs ) {
        echo '<section class="cdl-cp-briefs"><h2>Proje başvurularım</h2>';
        foreach ( $briefs as $brief ) {
            echo '<a class="cdl-cp-surface cdl-cp-brief" href="' . esc_url( add_query_arg( 'brief', (int) $brief->ID, url() ) ) . '"><div><strong>' . esc_html( brief_title( $brief ) ) . '</strong><small>' . esc_html( get_the_date( 'd.m.Y', $brief ) ) . ' · #' . (int) $brief->ID . '</small></div><span class="cdl-cp-brief-status">' . esc_html( brief_status( (int) $brief->ID ) ) . ' <span aria-hidden="true">›</span></span></a>';
        }
        echo '</section>';
    }
    render_account_actions();
    if ( ! $start ) { render_brief_drawer(); }
}

/** Use the existing filtered account destinations, not a second auth provider. */
function render_account_actions(): void {
    if ( ! function_exists( 'wc_get_account_menu_items' ) || ! function_exists( 'wc_get_account_endpoint_url' ) ) { return; }
    $menu = wc_get_account_menu_items();
    $actions = [
        'edit-account'    => [ 'Hesap ayarları', 'Kişisel bilgilerin ve şifren' ],
        'guvenlik'        => [ 'Hızlı giriş', 'Cihaz doğrulaması ve PIN seçenekleri' ],
        'codela-brain'    => [ 'Codela Brain', '' ],
        'customer-logout' => [ 'Çıkış yap', '' ],
    ];
    $rows = '';
    $workspace = function_exists( 'codela_workspace_links' ) ? \codela_workspace_links( 'site' ) : [];
    foreach ( $actions as $endpoint => $copy ) {
        if ( 'codela-brain' === $endpoint ) {
            $href = $workspace['brain']['url'] ?? '';
        } else {
            if ( ! isset( $menu[ $endpoint ] ) ) { continue; }
            $href = wc_get_account_endpoint_url( $endpoint );
        }
        if ( ! $href ) { continue; }
        $icon = 'codela-brain' === $endpoint && function_exists( 'codela_render_icon' )
            ? \codela_render_icon( 'inbox' )
            : ( function_exists( 'codela_sf_account_icon' ) ? \codela_sf_account_icon( $endpoint ) : '' );
        $rows .= '<a class="cdl-cp-account-row' . ( 'customer-logout' === $endpoint ? ' is-logout' : '' ) . '" href="' . esc_url( $href ) . '">';
        if ( $icon ) { $rows .= '<span class="cdl-cp-account-icon" aria-hidden="true">' . $icon . '</span>'; }
        $rows .= '<span class="cdl-cp-account-copy"><strong>' . esc_html( $copy[0] ) . '</strong>';
        if ( $copy[1] ) { $rows .= '<small>' . esc_html( $copy[1] ) . '</small>'; }
        $rows .= '</span><span class="cdl-cp-account-arrow" aria-hidden="true">›</span></a>';
    }
    if ( $rows ) {
        echo '<nav class="cdl-cp-account-actions" aria-label="Hesap işlemleri"><h2>Hesap işlemleri</h2>' . $rows . '</nav>';
    }
}

function brief_status( int $id ): string {
    return [ 'open' => 'Alındı', 'review' => 'İnceleniyor', 'done' => 'Sonuçlandı' ][ request_status( $id ) ] ?? 'Alındı';
}
function brief_title( $brief ): string {
    if ( preg_match( '/^Hizmet: (.+)$/m', $brief->post_content, $matches ) ) { return $matches[1]; }
    return $brief->post_title;
}
function render_conversation( int $id ): void {
    if ( ! can_view_request( $id ) ) { return; }
    echo '<div class="cdl-cp-request-form">';
    foreach ( array_reverse( request_messages( $id ) ) as $message ) {
        echo '<div class="cdl-cp-request"><span><strong>' . esc_html( $message->post_title ) . '</strong><small>' . nl2br( esc_html( $message->post_content ) ) . '</small></span></div>';
    }
    if ( 'done' !== request_status( $id ) ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="cdl_portal_reply"><input type="hidden" name="request_id" value="' . esc_attr( $id ) . '">';
        wp_nonce_field( 'cdl_portal_reply_' . $id, '_cdl_portal_nonce' );
        echo '<label>Yanıt<textarea name="message" maxlength="4000" rows="3" required></textarea></label><button class="cdl-cp-primary" type="submit">Gönder</button></form>';
    }
    echo '</div>';
}
function render_brief_detail( int $id ): void {
    if ( ! can_view_brief( $id ) ) { return; }
    $brief = get_post( $id );
    echo '<a class="cdl-cp-back" href="' . esc_url( url() ) . '">&larr; Projelerim</a><section class="cdl-cp-surface cdl-cp-module cdl-cp-brief-detail">';
    kicker( brief_status( $id ) );
    echo '<h1>' . esc_html( brief_title( $brief ) ) . '</h1><p class="cdl-cp-muted">Başvuru #' . $id . ' · ' . esc_html( get_the_date( 'd.m.Y', $brief ) ) . '</p><div class="cdl-cp-brief-body">' . nl2br( esc_html( $brief->post_content ) ) . '</div></section>';
    render_conversation( $id );
    $project = (int) get_post_meta( $id, '_cdl_portal_created_project', true );
    if ( $project && can_view( $project ) ) { echo '<a class="cdl-cp-primary" href="' . esc_url( url( $project ) ) . '">Projeyi aç &rarr;</a>'; }
}

function render_detail( int $id ): void {
    $p = get_post( $id );
    $status = project_status( $id );
    $pct = percent( $id );
    $phases = [ 'discovery', 'design', 'development', 'launch' ];
    $current = array_search( phase( $id ), $phases, true );
    $current = false === $current ? 0 : $current;
    $deliveries = children( DELIVERY, $id );
    $requests = children( REQUEST, $id );
    portal_notice();
    echo '<a href="' . esc_url( url() ) . '" class="cdl-cp-back">&larr; Projelerim</a>';
    echo '<section class="cdl-cp-surface cdl-cp-hero"><div class="cdl-cp-project-top"><div>';
    kicker( status_label( $status ) );
    echo '<h1>' . esc_html( $p->post_title ) . '</h1>';
    $next = (string) get_post_meta( $id, '_cdl_portal_next', true );
    if ( $next ) { echo '<p>' . esc_html( $next ) . '</p>'; }
    echo '</div><div class="cdl-cp-metric"><strong>%' . $pct . '</strong><span>' . esc_html( phase_label( phase( $id ) ) ) . '</span></div></div>';
    progress( $pct, 'complete' === $status );
    echo '<div class="cdl-cp-phases">';
    foreach ( $phases as $n => $phase ) {
        echo '<span class="' . ( $n === $current ? 'is-now' : '' ) . '">' . sprintf( '%02d', $n + 1 ) . ' ' . esc_html( phase_label( $phase ) ) . '</span>';
    }
    echo '</div>';
    $pending = array_values( array_filter( $deliveries, static function ( $d ): bool { return 'pending' === delivery_status( (int) $d->ID ); } ) );
    echo '<div class="cdl-cp-hero-footer">';
    echo '<span class="cdl-cp-status">' . esc_html( $pending ? count( $pending ) . ' teslimat onay bekliyor' : 'Güncel durum: ' . status_label( $status ) ) . '</span>';
    if ( $pending ) { echo '<a href="#cdl-cp-deliveries" class="cdl-cp-glass">Teslimatları incele &rarr;</a>'; }
    echo '</div></section>';

    echo '<div class="cdl-cp-two"><section class="cdl-cp-surface cdl-cp-module" id="cdl-cp-deliveries"><div class="cdl-cp-module-head"><h2>Teslimatlar</h2><span>' . count( $deliveries ) . ' kayıt</span></div>';
    if ( ! $deliveries ) { echo '<p class="cdl-cp-muted">Henüz teslimat eklenmedi.</p>'; }
    foreach ( $deliveries as $d ) {
        $d_id = (int) $d->ID;
        $s = delivery_status( $d_id );
        $version = (string) get_post_meta( $d_id, '_cdl_portal_version', true ) ?: 'v1';
        $preview = (string) get_post_meta( $d_id, '_cdl_portal_preview', true );
        $labels = [ 'pending' => 'Onay bekliyor', 'revision' => 'Revizyon istendi', 'approved' => 'Onaylandı' ];
        echo '<div class="cdl-cp-delivery"><div class="cdl-cp-delivery-top"><div><strong>' . esc_html( $d->post_title ) . '</strong><small>Sürüm ' . esc_html( $version ) . '</small></div><span class="' . ( 'approved' === $s ? 'is-good' : 'is-wait' ) . '">' . esc_html( $labels[ $s ] ) . '</span></div>';
        if ( $d->post_content ) {
            echo '<p class="cdl-cp-delivery-note">' . esc_html( wp_trim_words( wp_strip_all_tags( $d->post_content ), 24 ) ) . '</p>';
        }
        if ( $preview && 0 === strpos( $preview, 'https://' ) ) {
            echo '<a class="cdl-cp-textlink" href="' . esc_url( $preview ) . '" target="_blank" rel="noopener noreferrer">Canlı Önizleme ↗</a>';
        }
        if ( 'pending' === $s ) {
            echo '<div class="cdl-cp-buttons"><button type="button" class="cdl-cp-glass" data-cdl-revision="' . $d_id . '" data-cdl-title="' . esc_attr( $d->post_title ) . '">Revizyon</button>';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            echo '<input type="hidden" name="action" value="cdl_portal_approve"><input type="hidden" name="project_id" value="' . $id . '"><input type="hidden" name="delivery_id" value="' . $d_id . '">';
            wp_nonce_field( 'cdl_portal_approve_' . $id . '_' . $d_id, '_cdl_portal_nonce' );
            echo '<button type="submit" class="cdl-cp-primary" data-cdl-confirm="Bu teslimatın bu sürümünü onaylıyor musun?">Onayla</button></form></div>';
        }
        echo '</div>';
    }
    echo '</section><section class="cdl-cp-surface cdl-cp-module"><div class="cdl-cp-module-head"><h2>Talepler &amp; Revizyon</h2><button class="cdl-cp-textlink" type="button" data-cdl-request-open>+ Yeni</button></div>';
    echo '<form class="cdl-cp-request-form" data-cdl-request-form hidden method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    echo '<input type="hidden" name="action" value="cdl_portal_request"><input type="hidden" name="project_id" value="' . $id . '"><input type="hidden" name="request_kind" value="request" data-cdl-request-kind><input type="hidden" name="delivery_id" value="0" data-cdl-request-delivery>';
    wp_nonce_field( 'cdl_portal_request_' . $id, '_cdl_portal_nonce' );
    echo '<label>Talep başlığı<input type="text" name="request_title" maxlength="200" placeholder="Kısa başlık" required data-cdl-request-title></label>';
    echo '<label>Açıklama<textarea name="request_note" maxlength="4000" rows="3" placeholder="Değişiklik veya talep detayları"></textarea></label>';
    echo '<div class="cdl-cp-buttons"><button type="button" class="cdl-cp-glass" data-cdl-request-close>Vazgeç</button><button type="submit" class="cdl-cp-primary">Gönder</button></div></form>';
    if ( ! $requests ) { echo '<p class="cdl-cp-muted">Henüz talep yok. Yeni butonuyla ilk talebini iletebilirsin.</p>'; }
    foreach ( $requests as $r ) {
        $s = request_status( (int) $r->ID );
        $labels = [ 'open' => 'Açık', 'review' => 'İnceleniyor', 'done' => 'Tamamlandı' ];
        echo '<div class="cdl-cp-request"><span><strong>' . esc_html( $r->post_title ) . '</strong><small>' . esc_html( get_the_date( 'd M Y', $r ) ) . '</small></span><em class="' . ( 'done' === $s ? 'is-good' : '' ) . '">' . esc_html( $labels[ $s ] ) . '</em></div>';
        render_conversation( (int) $r->ID );
    }
    echo '</section></div>';

    $events = children( EVENT, $id, 5 );
    if ( $events ) {
        echo '<section class="cdl-cp-activity"><h2>Son hareketler</h2>';
        foreach ( $events as $e ) {
            echo '<div class="cdl-cp-activity-row"><span>' . esc_html( $e->post_title ) . '</span><time datetime="' . esc_attr( get_post_time( 'c', true, $e ) ) . '">' . esc_html( get_the_date( 'd.m.Y', $e ) ) . '</time></div>';
        }
        echo '</section>';
    }
    $order_id = absint( get_post_meta( $id, '_cdl_portal_order', true ) );
    $order = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
    if ( $order && (int) $order->get_customer_id() === customer_id( $id ) ) {
        $order_url = wc_get_endpoint_url( 'view-order', $order_id, wc_get_page_permalink( 'myaccount' ) );
        echo '<div class="cdl-cp-bottom"><span>Sipariş #' . $order_id . ' · ' . esc_html( wc_get_order_status_name( $order->get_status() ) ) . ' · ' . wp_kses_post( $order->get_formatted_order_total() ) . '</span><a href="' . esc_url( $order_url ) . '">Ödeme detayı &rarr;</a></div>';
    }
}

function render_brief_drawer(): void {
    echo '<div class="cdl-cp-shade" data-cdl-drawer="brief" hidden><aside class="cdl-cp-drawer" role="dialog" aria-modal="true" aria-label="Yeni proje başlat">';
    echo '<div class="cdl-cp-drawer-top"><h2>Yeni Proje Başlat</h2><button class="cdl-cp-glass" type="button" data-cdl-drawer-close aria-label="Kapat">✕</button></div>';
    echo '<p class="cdl-cp-muted">Yeni iş talebin ekibimize iletilir; incelemeden önce aktif proje olarak açılmaz.</p>';
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    echo '<input type="hidden" name="action" value="cdl_portal_brief">';
    wp_nonce_field( 'cdl_portal_brief', '_cdl_portal_nonce' );
    echo '<label>Proje adı<input name="brief_title" maxlength="200" placeholder="Ör. Yeni e-ticaret mağazası" required></label>';
    echo '<label>Hizmet<select name="brief_scope"><option value="web">Web Tasarım</option><option value="commerce">E-Ticaret</option><option value="software">Özel Yazılım</option><option value="support">Geliştirme / Destek</option></select></label>';
    echo '<label>Kısa açıklama<textarea name="brief_note" maxlength="4000" rows="5" placeholder="İhtiyacını kısaca anlat"></textarea></label>';
    echo '<button type="submit" class="cdl-cp-primary cdl-cp-full">Talebi Gönder &rarr;</button></form></aside></div>';
}
