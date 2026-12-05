<?php
defined( 'ABSPATH' ) || exit;
use Codela\Modules\CustomerAcquisition\Module;
use Codela\Modules\CustomerAcquisition\Store;
use Codela\Modules\CustomerAcquisition\SiteReview;
use Codela\Modules\CustomerAcquisition\Automation;
use Codela\Modules\CustomerAcquisition\Inbox;
use Codela\Modules\CustomerAcquisition\Targets;
use Codela\Modules\CustomerAcquisition\Connections;
use Codela\Modules\CustomerAcquisition\CostGuard;
use Codela\Modules\CustomerAcquisition\DotImport;
if ( ! Module::available() ) { return; }
require __DIR__ . '/ui.php';
?>

<?php
$labels = [ 'pending' => 'Onay bekliyor', 'sending' => 'İşleniyor', 'accepted' => 'Posta sistemine iletildi', 'uncertain' => 'Sonuç belirsiz', 'skipped' => 'Atlandı', 'suppressed' => 'İletişim reddedildi', 'reply_pending' => 'Yanıt onay bekliyor', 'reply_accepted' => 'Yanıt iletildi', 'reply_sending' => 'Yanıt işleniyor', 'reply_uncertain' => 'Yanıt belirsiz', 'reply_skipped' => 'Yanıt atlandı' ];

$get = static function ( string $key ): string { return isset( $_GET[$key] ) && is_string( $_GET[$key] ) ? sanitize_text_field( wp_unslash( $_GET[$key] ) ) : ''; };
$filter = $get( 'growth_filter' );
$filters = [ 'all' => 'Tümü', 'research' => 'Araştırma', 'pending' => 'Onay', 'sent' => 'İletilen', 'reply' => 'Yanıt', 'other' => 'Diğer' ];
if ( ! isset( $filters[$filter] ) ) { $filter = 'all'; }
$search = $get( 'growth_search' );
$page = max( 1, absint( $get( 'paged' ) ) );
$base = Module::settings_url( 'companies' );
$url = static function ( array $args = [] ) use ( $base, $filter, $search, $page ): string {
    return add_query_arg( array_merge( [ 'growth_filter' => $filter, 'growth_search' => $search, 'paged' => $page ], $args ), $base );
};
$back = $url();
$lead_id = absint( $get( 'growth_id' ) );
$research_id = $get( 'growth_research' );
$research = Store::research();
if ( $lead_id || $research_id ) :
    $row = $lead_id ? Store::get( $lead_id ) : null;
    $item = ! $lead_id && isset( $research[$research_id] ) ? $research[$research_id] : null;
    $excluded = $item && Store::research_reason( 'excluded' ) === ( $item['reason'] ?? '' );
?>
    <div class="codela-card">
        <div class="codela-card-head"><h3><?php echo esc_html( $row && 'archived' !== $row->status ? $row->company : ( $item['name'] ?? 'Firma bulunamadı' ) ); ?></h3><a class="codela-btn cdl-btn-compact" href="<?php echo esc_url( $back ); ?>">Listeye dön</a></div>
        <?php if ( $row && 'archived' !== $row->status ) : ?>
<div class="codela-card-body cdl-settings-form cdl-flex-col">
                        <div class="cdl-flex-row"><span class="cdl-badge cdl-badge-neutral"><?php echo esc_html( Targets::label( (string) ( $row->service ?? '' ) ) . ' · Öncelik puanı: ' . (int) $row->score . '/100' ); ?></span><a href="<?php echo esc_url( $row->source_url ); ?>" target="_blank" rel="noopener noreferrer">Kaynak sayfa</a></div>
                        <div class="cdl-field"><strong>Teknik bulgular</strong><div class="cdl-sub"><?php echo nl2br( esc_html( $row->findings ) ); ?></div></div>
                        <?php if ( 'pending' === $row->status ) : ?>
                            <form action="<?php echo esc_url( $post_url ); ?>" method="post" class="cdl-settings-form cdl-flex-col"><?php wp_nonce_field( 'codela_growth_edit_draft' ); ?><input type="hidden" name="action" value="codela_growth_edit_draft"><input type="hidden" name="lead_id" value="<?php echo esc_attr( $row->id ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( Module::current_revision( $row ) ); ?>">
                                <label class="cdl-field"><span class="cdl-label">Konu</span><input class="cdl-input" name="draft_subject" required value="<?php echo esc_attr( $row->subject ); ?>"></label><label class="cdl-field"><span class="cdl-label">İleti taslağı</span><textarea class="cdl-textarea" name="draft_body" rows="8" required><?php echo esc_textarea( $row->body ); ?></textarea></label>
                                <div class="cdl-flex-row"><button type="submit" class="cdl-btn-secondary">Taslağı güncelle</button><a href="<?php echo esc_url( $brain_url ); ?>">Brain onayları</a></div>
                            </form>
                        <?php else : ?><div class="cdl-field"><strong><?php echo esc_html( $row->subject ); ?></strong><div class="cdl-sub"><?php echo nl2br( esc_html( $row->body ) ); ?></div></div><?php endif; ?>
                        <?php if ( ! empty( $row->reply_body ) ) : ?><div class="cdl-field"><strong>Gelen yanıt</strong><div class="cdl-sub"><?php echo nl2br( esc_html( $row->reply_body ) ); ?></div></div><?php endif; ?>
                        <?php if ( 'reply_pending' === $row->status ) : ?>
                            <form action="<?php echo esc_url( $post_url ); ?>" method="post" class="cdl-settings-form cdl-flex-col"><?php wp_nonce_field( 'codela_growth_edit_reply' ); ?><input type="hidden" name="action" value="codela_growth_edit_reply"><input type="hidden" name="lead_id" value="<?php echo esc_attr( $row->id ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( Module::current_revision( $row ) ); ?>"><label class="cdl-field"><span class="cdl-label">Cevap taslağı</span><textarea class="cdl-textarea" name="reply_draft" rows="5" required><?php echo esc_textarea( $row->reply_draft ); ?></textarea></label><div class="cdl-flex-row"><button type="submit" class="cdl-btn-secondary">Taslağı güncelle</button><a href="<?php echo esc_url( $brain_url ); ?>">Brain onayları</a></div></form>
                        <?php endif; ?>
                        <?php if ( ! in_array( $row->status, [ 'sending', 'reply_sending' ], true ) ) : ?>
                            <form action="<?php echo esc_url( $post_url ); ?>" method="post"><?php wp_nonce_field( 'codela_growth_archive' ); ?><input type="hidden" name="action" value="codela_growth_archive"><input type="hidden" name="lead_id" value="<?php echo esc_attr( $row->id ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( Module::current_revision( $row ) ); ?>"><button type="submit" class="cdl-btn-danger-light" onclick="return window.confirm('Firma verileri temizlensin ve tekrar iletişim engellensin mi?');">Verileri temizle</button></form>
                        <?php endif; ?>
                    </div>

        <?php elseif ( $item ) : ?>
            <div class="codela-card-body cdl-settings-form cdl-flex-col">
                <p><?php echo esc_html( Targets::label( $item['service'] ) . ' · ' . $item['sector'] ); ?></p>
                <?php if ( $item['website'] ) : ?><a href="<?php echo esc_url( $item['website'] ); ?>" target="_blank" rel="noopener noreferrer">Siteyi incele</a><?php else : ?><p class="cdl-sub">Web sitesi doğrulanmadı.</p><?php endif; ?>
                <?php if ( ! empty( $item['dot_approved'] ) ) : ?>
                    <div class="cdl-field"><strong>Dot · Aday</strong><div><?php echo esc_html( $item['finding'] ); ?></div><a href="<?php echo esc_url( $item['evidence_url'] ); ?>" target="_blank" rel="noopener noreferrer">Kanıt bağlantısı</a><span class="cdl-sub">Onay referansı: <?php echo esc_html( $item['approval_ref'] ); ?></span></div>
                <?php endif; ?>
                <p class="cdl-sub"><?php echo esc_html( $item['reason'] ?? 'Araştırılacak' ); ?>. <?php echo esc_html( $excluded ? 'Bu kayıt korunur; otomatik teklif hazırlanmaz.' : 'İleti hazırlamak için web sitesi, kurumsal e-posta ve ticari ileti uygunluğu doğrulanmalıdır.' ); ?></p>
                <?php if ( ! empty( $item['dot_approved'] ) && ! empty( $item['mail'] ) ) : ?>
                    <form method="post" action="<?php echo esc_url( $post_url ); ?>" class="cdl-settings-form cdl-flex-col">
                        <?php wp_nonce_field( 'codela_growth_dot_mail' ); ?><input type="hidden" name="action" value="codela_growth_dot_mail"><input type="hidden" name="research_id" value="<?php echo esc_attr( $research_id ); ?>"><input type="hidden" name="dot_mail_token" value="<?php echo esc_attr( DotImport::mail_token( $research_id, $item ) ); ?>">
                        <div class="cdl-field"><strong><?php echo esc_html( $item['mail']['recipient'] ); ?></strong><a href="<?php echo esc_url( $item['mail']['contact_url'] ); ?>" target="_blank" rel="noopener noreferrer">Kurumsal e-posta kaynağı</a><strong><?php echo esc_html( $item['mail']['subject'] ); ?></strong><div><?php echo nl2br( esc_html( $item['mail']['body'] ) ); ?></div></div>
                        <?php $textarea( 'basis', 'Ticari ileti uygunluğu ve ret kontrolü', '', 3, true ); ?>
                        <label><input type="checkbox" name="eligibility" value="1" required> İşletmenin statüsünü, İYS yükümlülüklerini ve ret durumunu doğruladım.</label>
                        <button class="codela-btn" type="submit">E-postayı Brain onayına aktar</button>
                    </form>
                <?php elseif ( ! $excluded && ! Module::external_only() && empty( $item['dot_approved'] ) ) : ?><button class="cdl-btn-secondary" type="button" data-cdl-dialog-open="cdl-growth-new-verified-modal">İncele ve taslak hazırla</button><?php endif; ?>
                <form method="post" action="<?php echo esc_url( $post_url ); ?>"><?php wp_nonce_field( 'codela_growth_research' ); ?><input type="hidden" name="action" value="codela_growth_research"><input type="hidden" name="research_id" value="<?php echo esc_attr( $research_id ); ?>"><button class="cdl-btn-danger-light" type="submit">Araştırma kaydını kaldır</button></form>
            </div>
        <?php else : ?><div class="cdl-record-empty">Kayıt bulunamadı.</div><?php endif; ?>
    </div>
    <?php if ( $item && ! $excluded && ! Module::external_only() && empty( $item['dot_approved'] ) ) { $popup_open( 'new-verified', 'Firma doğrulama' ); ?>
<form action="<?php echo esc_url( $post_url ); ?>" method="post" class="cdl-settings-form cdl-flex-col"><?php wp_nonce_field( 'codela_growth_prepare' ); ?><input type="hidden" name="action" value="codela_growth_prepare">
                        <div class="cdl-grid-2"><?php $input( 'company', 'Firma adı', '', 'text', true ); $input( 'sector', 'Sektör' ); ?></div>
                        <label class="cdl-field"><span class="cdl-label">Hizmet</span><select class="cdl-select" name="service"><option value="">Genel</option><?php foreach ( Targets::catalog() as $key => $item ) : ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $item['label'] ); ?></option><?php endforeach; ?></select></label>
                        <?php $input( 'website', 'Web sitesi (HTTPS)', '', 'url', true ); $input( 'recipient', 'Kurumsal e-posta', '', 'email', true ); $input( 'source', 'E-posta kaynak sayfası', '', 'url', true ); $textarea( 'basis', 'Ticari ileti uygunluğu ve ret kontrolü', '', 3, true ); ?>
                        <label><input type="checkbox" name="eligibility" value="1" required> İşletmenin statüsünü, İYS yükümlülüklerini ve ret durumunu doğruladım.</label>
                        <div class="cdl-flex-row"><button class="codela-btn" type="submit">İncele ve taslak hazırla</button></div>
                    </form>
    <?php $popup_close(); } ?>
    <?php return; endif;
$entries = [];
$known_domains = [];
foreach ( Store::recent() as $row ) {
    if ( ! empty( $row->domain ) ) { $known_domains[ $row->domain ] = true; }
    if ( 'archived' === $row->status ) { continue; }
    $expired = 'pending' === $row->status && (int) $row->checked_at < time() - 7 * DAY_IN_SECONDS;
    $group = $expired ? 'other' : ( 'pending' === $row->status ? 'pending' : ( str_starts_with( $row->status, 'reply_' ) ? 'reply' : ( 'accepted' === $row->status ? 'sent' : 'other' ) ) );
    $entries[] = [ 'name' => $row->company, 'subject' => $row->subject, 'search' => $row->email . ' ' . ( $row->domain ?? '' ) . ' ' . Targets::label( (string) ( $row->service ?? '' ) ), 'group' => $group, 'status' => $expired ? 'Kontrol süresi doldu' : ( $labels[$row->status] ?? $row->status ), 'time' => max( (int) $row->checked_at, (int) ( $row->attempted_at ?? 0 ) ), 'args' => [ 'growth_id' => (int) $row->id ] ];
}
foreach ( $research as $id => $item ) {
    $domain = SiteReview::host( (string) ( $item['website'] ?? '' ) );
    if ( $domain && ( isset( $known_domains[$domain] ) || isset( $known_domains['hash:' . hash( 'sha256', $domain )] ) ) ) { continue; }
    $excluded = Store::research_reason( 'excluded' ) === ( $item['reason'] ?? '' );
    $entries[] = [ 'name' => $item['name'], 'subject' => Targets::label( $item['service'] ) . ' · ' . ( $item['reason'] ?? 'Araştırılacak' ), 'search' => (string) ( $item['website'] ?? '' ) . ' ' . $item['sector'], 'group' => $excluded ? 'other' : 'research', 'status' => $excluded ? 'Hedef dışı' : ( ! empty( $item['dot_approved'] ) ? 'Aday' : 'Araştırılacak' ), 'time' => (int) $item['at'], 'args' => [ 'growth_research' => $id ] ];
}
usort( $entries, static function ( $a, $b ) { return ( ( 'Hedef dışı' === $a['status'] ) <=> ( 'Hedef dışı' === $b['status'] ) ) ?: ( $b['time'] <=> $a['time'] ); } );
$normalize = static function ( string $value ): string { return function_exists( 'mb_strtolower' ) ? mb_strtolower( str_replace( [ 'I', 'İ' ], [ 'ı', 'i' ], $value ), 'UTF-8' ) : strtolower( $value ); };
$matched = array_values( array_filter( $entries, static function ( $entry ) use ( $search, $normalize ) {
    return '' === $search || false !== strpos( $normalize( $entry['name'] . ' ' . $entry['subject'] . ' ' . $entry['search'] ), $normalize( $search ) );
} ) );
$counts = array_count_values( array_column( $matched, 'group' ) );
$visible = array_values( array_filter( $matched, static function ( $entry ) use ( $filter ) { return 'all' === $filter || $filter === $entry['group']; } ) );
$pages = max( 1, (int) ceil( count( $visible ) / 20 ) );
$page = min( $page, $pages );
?>
<div class="cdl-record-page">
    <div class="codela-card-head"><h3>Firmalar</h3>
        <div class="cdl-record-filter-tools">
            <?php if ( ! Module::external_only() ) : ?><form method="post" action="<?php echo esc_url( $post_url ); ?>"><?php wp_nonce_field( 'codela_growth_run' ); ?><input type="hidden" name="action" value="codela_growth_run"><input type="hidden" name="growth_return_brain" value="1"><button class="cdl-btn-secondary cdl-btn-compact" type="submit">Keşfet</button></form><?php endif; ?>
            <button class="cdl-btn-secondary cdl-btn-compact" type="button" data-cdl-dialog-open="cdl-growth-dot-import-modal">Onaylı adayları aktar</button>
            <?php if ( ! Module::external_only() ) : ?><button class="codela-btn cdl-btn-compact" type="button" data-cdl-dialog-open="cdl-growth-new-modal">Yeni firma</button><?php endif; ?>
        </div>
    </div>
    <?php $dot_preview = get_transient( DotImport::preview_key() ); ?>
    <?php if ( is_array( $dot_preview ) && $dot_preview ) : ?>
        <div class="codela-card">
            <div class="codela-card-head"><h3>Aktarım önizlemesi</h3></div>
            <form method="post" action="<?php echo esc_url( $post_url ); ?>" class="codela-card-body cdl-settings-form cdl-flex-col">
                <?php wp_nonce_field( 'codela_growth_dot_commit' ); ?>
                <input type="hidden" name="action" value="codela_growth_dot_commit">
                <input type="hidden" name="dot_token" value="<?php echo esc_attr( DotImport::token( $dot_preview ) ); ?>">
                <?php foreach ( [ 'new' => 'Eklenecek', 'duplicate' => 'Zaten kayıtlı', 'invalid' => 'Geçersiz' ] as $state => $label ) : ?>
                    <strong><?php echo esc_html( $label ); ?></strong>
                    <?php foreach ( $dot_preview as $index => $entry ) : if ( $state !== $entry['state'] ) { continue; } ?>
                        <div class="cdl-field">
                            <?php if ( 'new' === $state ) : ?><label><input type="checkbox" name="dot_selected[]" value="<?php echo esc_attr( $index ); ?>"> <?php echo esc_html( $entry['name'] ); ?></label><?php else : ?><span><?php echo esc_html( $entry['name'] ); ?></span><?php endif; ?>
                            <?php if ( isset( $entry['candidate'] ) ) : $candidate = $entry['candidate']; ?>
                                <span class="cdl-sub"><?php echo esc_html( $candidate['website'] . ' · ' . Targets::label( $candidate['service'] ) ); ?></span>
                                <span><?php echo esc_html( $candidate['finding'] ); ?></span>
                                <a href="<?php echo esc_url( $candidate['evidence_url'] ); ?>" target="_blank" rel="noopener noreferrer">Kanıt bağlantısı</a>
                                <span class="cdl-sub"><?php echo esc_html( $candidate['approval_ref'] ); ?></span>
                                <?php if ( ! empty( $candidate['mail'] ) ) : ?><span><?php echo esc_html( $candidate['mail']['recipient'] . ' · ' . $candidate['mail']['subject'] ); ?></span><div><?php echo nl2br( esc_html( $candidate['mail']['body'] ) ); ?></div><a href="<?php echo esc_url( $candidate['mail']['contact_url'] ); ?>" target="_blank" rel="noopener noreferrer">Kurumsal e-posta kaynağı</a><?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                <label><input type="checkbox" name="dot_confirm" value="1" required> Seçili firmaları yalnızca aday olarak eklemeyi onaylıyorum.</label>
                <button type="submit" class="codela-btn">Seçilen adayları kaydet</button>
            </form>
        </div>
    <?php endif; ?>
    <?php $popup_open( 'dot-import', 'Onaylı adayları aktar' ); ?>
        <form method="post" action="<?php echo esc_url( $post_url ); ?>" class="cdl-settings-form cdl-flex-col">
            <?php wp_nonce_field( 'codela_growth_dot_preview' ); ?>
            <input type="hidden" name="action" value="codela_growth_dot_preview">
            <p class="cdl-sub">Dot aday listesini aktarın. Hazır e-posta varsa adayla birlikte saklanır. İleti onayı veya gönderim oluşmaz.</p>
            <?php $textarea( 'dot_json', 'Aday listesi (JSON)', '', 7, true ); ?>
            <span class="cdl-sub">Alanlar: name, website, service, finding, evidence_url, approval_ref. Hazır e-posta için mail: recipient, contact_url, subject, body.</span>
            <button type="submit" class="codela-btn">Önizle</button>
        </form>
    <?php $popup_close(); ?>
    <div class="cdl-record-panel" data-cdl-record-panel="customer-acquisition">
        <div class="cdl-record-filters">
            <div class="cdl-record-filter-tabs"><span class="cdl-record-filter-ind" aria-hidden="true"></span>
                <?php foreach ( $filters as $key => $label ) : ?><a class="cdl-record-filter-tab<?php echo $filter === $key ? ' is-active' : ''; ?>" <?php if ( $filter === $key ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( $url( [ 'growth_filter' => $key, 'paged' => 1 ] ) ); ?>"><?php echo esc_html( $label ); ?><?php if ( 'all' !== $key && ! empty( $counts[$key] ) ) : ?><span class="cdl-record-filter-count"><?php echo esc_html( $counts[$key] ); ?></span><?php endif; ?></a><?php endforeach; ?>
            </div>
            <div class="cdl-record-filter-tools"><form class="cdl-record-search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
                <input type="hidden" name="page" value="codela-commerce-toolkit"><input type="hidden" name="view" value="brain"><input type="hidden" name="tab" value="customer-acquisition"><input type="hidden" name="growth_filter" value="<?php echo esc_attr( $filter ); ?>"><input type="search" name="growth_search" placeholder="Ara" aria-label="Firma ara" value="<?php echo esc_attr( $search ); ?>">
            </form></div>
        </div>
        <div class="cdl-record-list cdl-record-list--messages">
            <?php foreach ( array_slice( $visible, ( $page - 1 ) * 20, 20 ) as $entry ) : ?>
                <div class="cdl-record-row<?php echo 'pending' === $entry['group'] ? ' is-unread' : ''; ?>"><a class="cdl-record-main" href="<?php echo esc_url( $url( array_merge( $entry['args'], [ 'paged' => $page ] ) ) ); ?>"><span class="cdl-record-name"><?php echo esc_html( $entry['name'] ); ?></span><span class="cdl-record-separator" aria-hidden="true"></span><span class="cdl-record-subject"><?php echo esc_html( $entry['subject'] ); ?></span><span class="cdl-record-meta"><span class="cdl-record-tag is-<?php echo 'pending' === $entry['group'] ? 'pending' : ( 'sent' === $entry['group'] ? 'success' : 'neutral' ); ?>"><?php echo esc_html( $entry['status'] ); ?></span><span class="cdl-record-time"><?php echo esc_html( function_exists( 'codela_record_time_label' ) ? codela_record_time_label( $entry['time'] ) : wp_date( 'd.m.Y', $entry['time'] ) ); ?></span></span></a></div>
            <?php endforeach; ?>
            <?php if ( ! $visible ) : ?><div class="cdl-record-empty"><div class="cdl-record-empty-title">Firma bulunamadı</div><div class="cdl-record-empty-text">Keşfedilen veya eklenen firmalar burada görünür.</div></div><?php endif; ?>
        </div>
    </div>
    <?php if ( $pages > 1 ) : ?><div class="cdl-pagination"><?php if ( $page > 1 ) : ?><a class="codela-btn cdl-btn-compact" href="<?php echo esc_url( $url( [ 'paged' => $page - 1 ] ) ); ?>">Önceki</a><?php endif; ?><?php if ( $page < $pages ) : ?><a class="codela-btn cdl-btn-compact" href="<?php echo esc_url( $url( [ 'paged' => $page + 1 ] ) ); ?>">Sonraki</a><?php endif; ?></div><?php endif; ?>
    <p class="cdl-sub">Son 100 firma ve güncel araştırma kayıtları · <a href="<?php echo esc_url( Module::settings_url() ); ?>">Ayarlar</a> · <a href="<?php echo esc_url( $brain_url ); ?>">İleti onayları</a></p>
</div>
<?php if ( ! Module::external_only() ) : $popup_open( 'new', 'Yeni firma' ); ?>
    <p class="cdl-sub">Henüz doğrulanmamış firmayı araştırmaya ekleyin.</p>
<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="cdl-settings-form cdl-flex-col"><?php wp_nonce_field( 'codela_growth_research' ); ?><input type="hidden" name="action" value="codela_growth_research">
                    <?php $input( 'research_name', 'Firma adı', '', 'text', true ); $input( 'research_sector', 'Sektör' ); ?>
                    <label class="cdl-field"><span class="cdl-label">Hizmet</span><select class="cdl-select" name="research_service"><?php foreach ( Targets::catalog() as $key => $item ) : ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $item['label'] ); ?></option><?php endforeach; ?></select></label>
                    <button class="cdl-btn-secondary" type="submit">İnceleme listesine ekle</button>
                </form>
    <button type="button" class="cdl-btn-secondary" data-cdl-dialog-open="cdl-growth-new-verified-modal">Web sitesi ve e-postası doğrulanmış firma</button>
<?php $popup_close(); $popup_open( 'new-verified', 'Firma doğrulama' ); ?>
<form action="<?php echo esc_url( $post_url ); ?>" method="post" class="cdl-settings-form cdl-flex-col"><?php wp_nonce_field( 'codela_growth_prepare' ); ?><input type="hidden" name="action" value="codela_growth_prepare">
                        <div class="cdl-grid-2"><?php $input( 'company', 'Firma adı', '', 'text', true ); $input( 'sector', 'Sektör' ); ?></div>
                        <label class="cdl-field"><span class="cdl-label">Hizmet</span><select class="cdl-select" name="service"><option value="">Genel</option><?php foreach ( Targets::catalog() as $key => $item ) : ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $item['label'] ); ?></option><?php endforeach; ?></select></label>
                        <?php $input( 'website', 'Web sitesi (HTTPS)', '', 'url', true ); $input( 'recipient', 'Kurumsal e-posta', '', 'email', true ); $input( 'source', 'E-posta kaynak sayfası', '', 'url', true ); $textarea( 'basis', 'Ticari ileti uygunluğu ve ret kontrolü', '', 3, true ); ?>
                        <label><input type="checkbox" name="eligibility" value="1" required> İşletmenin statüsünü, İYS yükümlülüklerini ve ret durumunu doğruladım.</label>
                        <div class="cdl-flex-row"><button class="codela-btn" type="submit">İncele ve taslak hazırla</button></div>
                    </form>
<?php $popup_close(); endif; ?>
