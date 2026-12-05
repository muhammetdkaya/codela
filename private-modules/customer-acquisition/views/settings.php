<?php
defined( 'ABSPATH' ) || exit;
use Codela\Modules\CustomerAcquisition\Module;
use Codela\Modules\CustomerAcquisition\Store;
use Codela\Modules\CustomerAcquisition\Automation;
use Codela\Modules\CustomerAcquisition\Inbox;
use Codela\Modules\CustomerAcquisition\Targets;
use Codela\Modules\CustomerAcquisition\Connections;
use Codela\Modules\CustomerAcquisition\CostGuard;
if ( ! Module::available() ) { return; }
require __DIR__ . '/ui.php';
if ( Module::external_only() ) : ?>
    <div class="cdl-flex-col">
        <form method="post" action="<?php echo esc_url( $post_url ); ?>" class="cdl-settings-form cdl-flex-col">
            <?php wp_nonce_field( 'codela_growth_sending' ); ?><input type="hidden" name="action" value="codela_growth_sending">
            <div class="codela-card">
                <?php $card_head( 'E-posta gönderimi', 'Adaylar ve hazır e-postalar dışarıdan gelir. Her gönderim Brain onayı gerektirir.', 'mail' ); ?>
                <div class="codela-card-body cdl-flex-col">
                    <div class="cdl-list-group">
                        <div class="cdl-list-item"><div class="cdl-list-info"><strong>Gönderen</strong><span><?php echo esc_html( $identity['email'] ?: 'İletişim ayarlarında e-posta tanımlayın.' ); ?> · Mevcut WordPress SMTP</span></div></div>
                        <?php $toggle( 'sending_enabled', $sending, 'Gönderime izin ver', 'Otomatik gönderim yok.' ); ?>
                        <?php $toggle( 'smtp_included', CostGuard::smtp_included(), 'Posta hizmetim ek ücret almıyor', '' ); ?>
                    </div>
                    <?php if ( $sending && CostGuard::status( 'smtp' )['reason'] ) : ?><p class="cdl-sub"><?php echo esc_html( CostGuard::status( 'smtp' )['reason'] ); ?></p><?php endif; ?>
                    <a href="<?php echo esc_url( Module::settings_url( 'companies' ) ); ?>">Brain · Firmalar</a>
                </div>
            </div>
            <div class="codela-save-bar"><button class="codela-btn codela-btn--save" type="submit">Kaydet</button></div>
        </form>
        <form method="post" action="<?php echo esc_url( $post_url ); ?>">
            <?php wp_nonce_field( 'codela_growth_external_mode' ); ?><input type="hidden" name="action" value="codela_growth_external_mode"><input type="hidden" name="external_only" value="0">
            <button class="cdl-btn-secondary" type="submit">Geçişi geri al</button>
        </form>
    </div>
<?php return; endif; ?>
<?php if ( Module::external_pilot_ready() ) : ?>
    <form method="post" action="<?php echo esc_url( $post_url ); ?>" class="codela-card">
        <?php wp_nonce_field( 'codela_growth_external_mode' ); ?><input type="hidden" name="action" value="codela_growth_external_mode"><input type="hidden" name="external_only" value="1">
        <div class="codela-card-body cdl-flex-col"><p>Onaylı hazır e-postalı aday aktarımı tamamlandı. Dış kaynak moduna geçildiğinde keşif, yapay zekâ ve yanıt takibi kapanır; geçmiş kayıtlar korunur.</p><button class="codela-btn" type="submit">Dış kaynak moduna geç</button></div>
    </form>
<?php endif; ?>


<?php
$cost = CostGuard::status( $discovery['provider'] );
$map_source = 'openmap' === $discovery['provider'];
$queue_count = $map_source ? count( Store::research_pending( $discovery['targets'] ) ) : 0;
$wait_reason = $map_source ? Automation::map_wait_reason() : $cost['reason'];
$running = ! empty( $discovery['enabled'] ) && ( ! $wait_reason || $queue_count ) && Automation::source_ready( $discovery );
$discovery_pending = (bool) wp_next_scheduled( 'codela_growth_discover_now' );
$discovery_busy = CostGuard::discovery_busy( 'codela_growth_discovery_lock' );
$last_discovery_time = is_array( $last_discovery ) ? (int) ( $last_discovery['time'] ?? 0 ) : 0;
$last_discovery_message = is_array( $last_discovery ) && is_string( $last_discovery['message'] ?? null ) ? $last_discovery['message'] : '';
$connection_status = static function ( string $provider ): string {
    $source = Connections::source( $provider );
    $test = Connections::last_test( $provider );
    if ( ! $source ) { return 'Anahtar yok'; }
    if ( CostGuard::status( $provider )['reason'] ) { return 'Kilitli'; }
    if ( ! in_array( $source, [ 'server', 'panel' ], true ) ) { return 'Anahtar okunamadı'; }
    return $test ? ( $test['ok'] ? 'Test başarılı' : 'Test başarısız' ) : 'Test gerekli';
};
?>
<div class="cdl-flex-col">
    <form method="post" action="<?php echo esc_url( $post_url ); ?>" class="cdl-settings-form cdl-flex-col">
        <?php wp_nonce_field( 'codela_growth_preferences' ); ?><input type="hidden" name="action" value="codela_growth_preferences">
        <div class="codela-card">
            <?php $card_head( 'Otomasyon', '', 'map-pin' ); ?>
            <div class="cdl-list-group"><?php $toggle( 'discovery_enabled', (bool) $discovery['enabled'], 'Otomatik keşif', $running ? ( $wait_reason ? 'İnceleme kuyruğu etkin' : 'Etkin · Saatte bir' ) : ( $discovery['enabled'] ? ( $wait_reason ? 'Geçici bekleme' : 'Kontrol gerekli' ) : 'Kapalı' ) ); ?></div>
            <div class="codela-card-body cdl-settings-form cdl-flex-col">
                <div class="cdl-list-group">
                    <div class="cdl-list-item"><div class="cdl-list-info"><strong>Son keşif</strong><span><?php echo esc_html( $last_discovery_time > 0 ? wp_date( 'd.m.Y H:i', $last_discovery_time ) : 'Henüz kayıt yok' ); ?></span></div></div>
                    <div class="cdl-list-item"><div class="cdl-list-info"><strong>Sonuç</strong><span><?php echo esc_html( $last_discovery_message !== '' ? $last_discovery_message : 'Henüz sonuç yok' ); ?></span></div></div>
                </div>
                <?php if ( $discovery_busy || $discovery_pending ) : ?><p class="cdl-sub" role="status"><?php echo esc_html( $discovery_busy ? 'Keşif kilidi etkin; işlem devam ediyor olabilir.' : 'Keşif sırada · WP-Cron çalışınca başlayacak.' ); ?></p><?php endif; ?>
                <?php if ( $queue_count ) : ?><p class="cdl-sub"><?php echo esc_html( sprintf( '%d aday inceleme bekliyor.', $queue_count ) ); ?></p><?php endif; ?>
                <button class="cdl-btn-secondary" type="submit" form="cdl-growth-discover-now"<?php if ( ! $running || $discovery_pending || $discovery_busy ) { echo ' disabled'; } ?>><?php echo $queue_count ? 'Adayları incele' : 'Şimdi keşfet'; ?></button>
                <p class="cdl-sub">Kayıtlı ayarlar kullanılır. E-posta gönderilmez.</p>
            </div>
            <?php if ( $discovery['enabled'] && $wait_reason ) : ?><div class="codela-card-body"><p class="cdl-sub"><?php echo esc_html( $wait_reason ); ?></p><a href="#cdl-growth-source-modal" class="cdl-settings-popup-trigger" data-cdl-dialog-open="cdl-growth-source-modal" aria-haspopup="dialog">Bağlantıyı kontrol et</a></div><?php endif; ?>
        </div>
        <div class="codela-card">
            <?php $card_head( 'Hizmetler', '', 'box' ); ?>
            <div class="cdl-list-group"><?php foreach ( Targets::catalog() as $key => $item ) { $toggle( 'target_enabled_' . $key, (bool) $discovery['targets'][$key]['enabled'], $item['label'], '' ); } ?></div>
        </div>
        <div class="codela-card">
            <?php $card_head( 'Bağlantılar', '', 'settings' ); ?>
            <div class="cdl-list-group">
                <?php $popup_row( 'source', 'Firma kaynağı', 'feed' === $discovery['provider'] ? 'İzinli özel kaynak' : 'Açık harita · API gerekmez', 'map-pin' ); ?>
                <?php $popup_row( 'mail', 'E-posta', $sending ? 'Gönderim açık · Brain onaylı' : 'Mevcut WordPress SMTP · Gönderim kapalı', 'mail' ); ?>
                <?php $popup_row( 'ai', 'Taslak sağlayıcısı', 'gemini' === Connections::ai_provider() ? 'Gemini · ' . $connection_status( 'gemini' ) : 'Codela · API gerekmez', 'sparkles' ); ?>
                <?php $popup_row( 'pagespeed', 'PageSpeed Insights', $connection_status( 'pagespeed' ), 'settings' ); ?>
            </div>
        </div>
        <div class="codela-save-bar">
            <button type="button" class="cdl-btn-secondary" data-cdl-dialog-open="cdl-growth-advanced-modal" aria-haspopup="dialog">Gelişmiş ayarlar</button>
            <button class="codela-btn codela-btn--save" type="submit" name="operation" value="save">Kaydet</button>
        </div>
        <?php $popup_open( 'source', 'Firma kaynağı' ); ?>
            <label class="cdl-field"><span class="cdl-label">Keşif kaynağı</span><select class="cdl-select" name="discovery_provider" data-cdl-dialog-choice="cdl-growth-feed"><option value="openmap" <?php selected( $discovery['provider'], 'openmap' ); ?>>Açık harita — ücretsiz</option><option value="feed" <?php selected( $discovery['provider'], 'feed' ); ?>>İzinli özel kaynak</option></select></label>
            <p class="cdl-sub">Açık harita İstanbul'da çalışır. <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">© OpenStreetMap contributors · ODbL</a></p>
            <div id="cdl-growth-feed" data-cdl-dialog-choice-value="feed" <?php if ( 'feed' !== $discovery['provider'] ) { echo 'hidden'; } ?> class="cdl-settings-form cdl-flex-col">
<?php $input( 'feed_url', 'Kaynak adresi', (string) $discovery['feed_url'], 'url', false, 'https://' ); $textarea( 'rights', 'Kullanım izni', (string) $discovery['rights'], 2 ); ?>
            </div>
            <?php if ( $cost['reason'] ) : ?>
                <p class="cdl-sub" role="status"><?php echo esc_html( $cost['reason'] ); ?></p>
                <?php if ( ! $cost['retry_at'] && ! CostGuard::policy( $discovery['provider'] ) && is_ssl() && $cost['count'] < $cost['limit'] ) : ?>
                    <button type="submit" form="cdl-growth-source-resume" class="cdl-btn-secondary">Yeniden etkinleştir</button>
                    <p class="cdl-sub">Güvenlik kilidi kaldırılır. Sonraki keşif yeniden kontrol edilir; günlük sınır değişmez.</p>
                <?php endif; ?>
            <?php endif; ?>
            <?php $popup_done(); $popup_close(); ?>
        <?php $popup_open( 'mail', 'E-posta' ); ?>
            <p class="cdl-sub"><?php echo esc_html( $identity['email'] ?: 'İletişim ayarlarında e-posta tanımlayın.' ); ?> · Mevcut SMTP kullanılır.</p>
            <div class="cdl-list-group">
                <?php $toggle( 'sending_enabled', $sending, 'Gönderime izin ver', 'Her ileti Brain onayı gerektirir.' ); ?>
                <?php $toggle( 'smtp_included', CostGuard::smtp_included(), 'Posta hizmetim ek ücret almıyor', '' ); ?>
                <?php $toggle( 'inbox_enabled', $polling, 'Yanıtları takip et', Inbox::credentials_available() ? 'IMAP hazır.' : 'IMAP sunucu bağlantısı gerekli.' ); ?>
            </div>
            <?php if ( $sending && CostGuard::status( 'smtp' )['reason'] ) : ?><p class="cdl-sub"><?php echo esc_html( CostGuard::status( 'smtp' )['reason'] ); ?></p><?php endif; ?>
            <?php $popup_done(); $popup_close(); ?>
        <?php $popup_open( 'ai', 'Taslak sağlayıcısı' ); ?>
            <label class="cdl-field"><span class="cdl-label">Sağlayıcı</span><select class="cdl-select" name="ai_provider" data-cdl-dialog-choice="cdl-growth-gemini-choice"><option value="local" <?php selected( Connections::ai_provider(), 'local' ); ?>>Codela · Yerel</option><option value="gemini" <?php selected( Connections::ai_provider(), 'gemini' ); ?>>Google Gemini</option></select></label>
            <div id="cdl-growth-gemini-choice" data-cdl-dialog-choice-value="gemini" <?php if ( 'gemini' !== Connections::ai_provider() ) { echo 'hidden'; } ?>>
                <p class="cdl-sub"><?php echo esc_html( $connection_status( 'gemini' ) ); ?></p>
                <button type="button" class="cdl-btn-secondary" data-cdl-dialog-open="cdl-growth-gemini-modal">API anahtarı ve test</button>
            </div>
            <?php $popup_done(); $popup_close(); ?>
        <?php $popup_open( 'advanced', 'Gelişmiş ayarlar' ); ?>
            <label class="cdl-field"><span class="cdl-label">Çalışma başına firma</span><select class="cdl-select" name="batch"><?php foreach ( [1,2,3] as $n ) : ?><option value="<?php echo esc_attr( $n ); ?>" <?php selected( (int) $discovery['batch'], $n ); ?>><?php echo esc_html( $n ); ?></option><?php endforeach; ?></select></label>
            <button type="button" class="cdl-btn-secondary" data-cdl-dialog-open="cdl-growth-targets-modal">Özel hedefler ve öncelikler</button>
            <button type="button" class="cdl-btn-secondary" data-cdl-dialog-open="cdl-growth-identity-modal">Gönderen bilgileri (isteğe bağlı)</button>
            <button type="button" class="cdl-btn-secondary" data-cdl-dialog-open="cdl-growth-controls-modal">Teknik bağlantı kontrolleri</button>
            <?php $popup_done(); $popup_close(); ?>
        <?php $popup_open( 'targets', 'Özel hedefler' ); ?>
            <?php foreach ( Targets::catalog() as $key => $item ) : $target = $discovery['targets'][$key]; ?>
                <div class="cdl-field"><label class="cdl-label"><?php echo esc_html( $item['label'] ); ?> · Öncelik</label><select class="cdl-select" name="target_weight_<?php echo esc_attr( $key ); ?>"><?php for ( $i = 1; $i <= 10; $i++ ) : ?><option value="<?php echo esc_attr( $i ); ?>" <?php selected( $target['weight'], $i ); ?>><?php echo esc_html( $i ); ?></option><?php endfor; ?></select></div>
                <?php $textarea( 'target_queries_' . $key, 'Özel kaynak sorguları', $target['queries'], 2 ); ?>
            <?php endforeach; ?>
            <?php $textarea( 'services', 'Genel hizmet kapsamı', (string) $discovery['services'], 3 ); $popup_done(); $popup_close(); ?>
    </form>
    <form id="cdl-growth-discover-now" method="post" action="<?php echo esc_url( $post_url ); ?>" hidden>
        <?php wp_nonce_field( 'codela_growth_run' ); ?><input type="hidden" name="action" value="codela_growth_run">
    </form>
    <?php if ( $cost['reason'] && ! $cost['retry_at'] && ! CostGuard::policy( $discovery['provider'] ) && is_ssl() && $cost['count'] < $cost['limit'] ) : ?>
        <form id="cdl-growth-source-resume" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php', 'https' ) ); ?>" hidden>
            <?php wp_nonce_field( 'codela_growth_connection' ); ?><input type="hidden" name="action" value="codela_growth_connection"><input type="hidden" name="provider" value="<?php echo esc_attr( $discovery['provider'] ); ?>"><input type="hidden" name="operation" value="resume_cost">
        </form>
    <?php endif; ?>
    <?php $popup_open( 'identity', 'Gönderen bilgileri' ); ?>
<form method="post" action="<?php echo esc_url( $post_url ); ?>"><?php wp_nonce_field( 'codela_growth_settings' ); ?><input type="hidden" name="action" value="codela_growth_settings">
                    <div class="codela-card-body cdl-settings-form cdl-flex-col">
                        <div class="cdl-grid-2"><?php $input( 'sender_name', 'İşletme adı / unvanı', $sender_overrides['name'], 'text', false, $identity['name'] ); $input( 'sender_registration', 'MERSİS / ilgili kayıt numarası', $sender_overrides['registration'] ); ?></div>
                        <?php $textarea( 'sender_address', 'İletişim adresi', $sender_overrides['address'], 2 ); ?>
                        <div class="cdl-grid-2"><?php $input( 'sender_email', 'Yanıt e-postası', $sender_overrides['email'], 'email', false, $identity['email'] ); $input( 'sender_website', 'Web sitesi', $sender_overrides['website'], 'url', false, $identity['website'] ); ?></div>
                        <p class="cdl-sub">Boş alanlar iletişim ayarlarından alınır.</p>
                        <button class="codela-btn" type="submit">Kaydet</button>
                    </div>

                </form>
            
    <?php $popup_close(); ?>
    <?php require __DIR__ . '/connections.php'; ?>
</div>
