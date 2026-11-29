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
$section = isset( $_GET['subtab'] ) && is_string( $_GET['subtab'] ) ? sanitize_key( wp_unslash( $_GET['subtab'] ) ) : 'discovery';
$sections = [ 'discovery' => 'Keşif', 'mail' => 'E-posta', 'connections' => 'Bağlantılar', 'companies' => 'Firmalar' ];
if ( ! isset( $sections[$section] ) ) { $section = 'discovery'; }
$identity = Module::identity();
$discovery = Automation::config();
$last_discovery = get_option( 'codela_growth_last_discovery', [] );
$last_inbox = get_option( 'codela_growth_last_inbox', [] );
$sending = (bool) get_option( 'codela_growth_sending_enabled', 0 );
$polling = (bool) get_option( 'codela_growth_inbox_enabled', 0 );
$sender_ready = ! empty( $identity['name'] ) && ! empty( $identity['registration'] ) && ! empty( $identity['address'] ) && is_email( $identity['email'] );
$notice = get_transient( 'codela_growth_notice_' . get_current_user_id() );
if ( is_array( $notice ) ) { delete_transient( 'codela_growth_notice_' . get_current_user_id() ); }
$post_url = admin_url( 'admin-post.php' );
$brain_url = admin_url( 'admin.php?page=codela-commerce-toolkit&view=brain' );
$card_head = static function ( string $title, string $description, string $icon = 'settings' ): void { ?>
    <div class="codela-card-head"><div class="cdl-card-head-row">
        <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( $icon ) ); ?></span>
        <div class="cdl-card-head-text"><h3><?php echo esc_html( $title ); ?></h3><span class="cdl-sub"><?php echo esc_html( $description ); ?></span></div>
    </div></div>
<?php };
$save = static function ( string $label = 'Değişiklikleri kaydet' ): void { ?>
    <div class="codela-save-bar"><button type="submit" class="codela-btn codela-btn--save"><?php echo esc_html( $label ); ?></button></div>
<?php };
$badge = static function ( bool $ready, string $yes = 'Hazır', string $no = 'Eksik' ): void { ?>
    <span class="cdl-badge <?php echo $ready ? 'cdl-badge-success' : 'cdl-badge-neutral'; ?>"><?php echo esc_html( $ready ? $yes : $no ); ?></span>
<?php };
$toggle = static function ( string $name, bool $enabled, string $title, string $description ): void { ?>
    <div class="cdl-list-item"><div class="cdl-list-info"><strong><?php echo esc_html( $title ); ?></strong><span><?php echo esc_html( $description ); ?></span></div>
        <label class="codela-switch"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" aria-label="<?php echo esc_attr( $title ); ?>" <?php checked( $enabled ); ?>><span class="codela-slider"></span></label>
    </div>
<?php };
$input = static function ( string $name, string $label, string $value = '', string $type = 'text', bool $required = false, string $placeholder = '' ): void { ?>
    <div class="cdl-field"><label class="cdl-label" for="cdl-growth-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
        <input class="cdl-input" id="cdl-growth-<?php echo esc_attr( $name ); ?>" type="<?php echo esc_attr( $type ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>" <?php if ( $required ) { echo 'required'; } ?>>
    </div>
<?php };
$textarea = static function ( string $name, string $label, string $value = '', int $rows = 3, bool $required = false ): void { ?>
    <div class="cdl-field"><label class="cdl-label" for="cdl-growth-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label>
        <textarea class="cdl-textarea" id="cdl-growth-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>" rows="<?php echo esc_attr( $rows ); ?>" <?php if ( $required ) { echo 'required'; } ?>><?php echo esc_textarea( $value ); ?></textarea>
    </div>
<?php };
$rows = static function ( string $name, string $label, string $value ): void {
    $items = array_values( array_filter( array_map( 'trim', preg_split( '/\\R/u', $value ) ?: [] ) ) );
    $items = array_merge( $items, [ '', '' ] );
    ?>
    <div class="cdl-field"><span class="cdl-label"><?php echo esc_html( $label ); ?></span>
        <?php foreach ( $items as $index => $item ) : ?>
        <input type="text" class="cdl-input" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $item ); ?>" aria-label="<?php echo esc_attr( $label . ' ' . ( $index + 1 ) ); ?>" placeholder="<?php echo esc_attr( $item === '' ? 'Yeni ekle' : '' ); ?>">
        <?php endforeach; ?>
        <span class="cdl-hint">Silmek için ilgili satırı boşaltın. Yeni satır ekleyip kaydedebilirsiniz.</span>
    </div>
    <?php
};
codela_enqueue_inline_style( 'codela-acquisition-settings', '
.cdl-acquisition{min-width:0;display:grid;gap:16px}
.cdl-acquisition-nav{display:flex;gap:4px;padding:5px;border:1px solid var(--glass-border);border-radius:var(--r-lg,12px);background:var(--glass);overflow-x:auto;scrollbar-width:none}
.cdl-acquisition-nav a{flex:1 0 auto;min-width:0;padding:10px 12px;text-align:center;font-weight:600;font-size:13px;color:var(--text-muted);text-decoration:none;border-radius:var(--r-md,9px)}
.cdl-acquisition-nav a[aria-current=page]{background:var(--glass-hi);color:var(--text);box-shadow:var(--glass-shadow)}
.cdl-acquisition-nav a:focus-visible{outline:2px solid var(--accent);outline-offset:-2px}
.cdl-acquisition .cdl-acq-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.cdl-acquisition .cdl-acq-actions form{margin:0}
.cdl-acquisition .cdl-acq-pre{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.6}
.cdl-acquisition .cdl-acq-detail>summary{cursor:pointer;list-style:none;padding:16px 20px;display:flex;gap:12px;align-items:center;justify-content:space-between}
.cdl-acquisition .cdl-acq-detail>summary::-webkit-details-marker{display:none}
.cdl-acquisition .cdl-acq-detail>summary>span:first-child{min-width:0;overflow-wrap:anywhere}
.cdl-acquisition .cdl-acq-detail[open]>summary{border-bottom:1px solid var(--glass-border)}
.cdl-acquisition .cdl-acq-detail+.cdl-acq-detail{border-top:1px solid var(--glass-border)}
.cdl-acquisition .cdl-acq-detail .cdl-badge{white-space:normal;text-align:right}
.cdl-acquisition .cdl-acq-status{overflow-wrap:anywhere}
.cdl-acquisition .cdl-acq-form{display:grid;gap:16px;min-width:0}
.cdl-acquisition .cdl-acq-form p{margin:0}
.cdl-acquisition .cdl-acq-form .cdl-field{min-width:0}
.cdl-acquisition .cdl-acq-form :is(input,select,textarea){box-sizing:border-box;max-width:100%}
.cdl-acquisition .cdl-acq-form textarea{min-height:84px}
.cdl-acquisition .cdl-acq-actions .cdl-btn-secondary{justify-content:center;min-height:44px}
@media(max-width:640px){.cdl-acquisition .cdl-acq-actions>form{flex:1 1 100%}.cdl-acquisition .cdl-acq-actions>form>button{width:100%}.cdl-acquisition .cdl-acq-form :is(input,select,textarea){font-size:16px}}
.cdl-acquisition [hidden]{display:none!important}
@media(max-width:640px){.cdl-acquisition .cdl-grid-2{grid-template-columns:minmax(0,1fr)}.cdl-acquisition-nav a{padding:10px 9px}.cdl-acquisition .cdl-acq-detail>summary{padding:14px 12px}}
' );
?>
<div class="cdl-acquisition">
    <nav class="cdl-acquisition-nav" aria-label="Müşteri kazanımı bölümleri">
        <?php foreach ( $sections as $key => $label ) : ?><a href="<?php echo esc_url( Module::settings_url( $key ) ); ?>" <?php if ( $section === $key ) { echo 'aria-current="page"'; } ?>><?php echo esc_html( $label ); ?></a><?php endforeach; ?>
    </nav>
    <?php if ( is_array( $notice ) ) : ?><div class="codela-card"><div class="codela-card-body" role="status"><span class="cdl-badge <?php echo ! empty( $notice['error'] ) ? 'cdl-badge-error' : 'cdl-badge-success'; ?>"><?php echo ! empty( $notice['error'] ) ? 'Kontrol gerekli' : 'Tamamlandı'; ?></span><p class="cdl-acq-status"><?php echo esc_html( $notice['text'] ?? '' ); ?></p></div></div><?php endif; ?>

    <?php if ( 'discovery' === $section ) : ?>
        <div class="codela-card">
            <div class="cdl-list-group">
                <?php if ( CostGuard::status( $discovery['provider'] )['reason'] ) : ?><div class="cdl-list-item"><div class="cdl-list-info"><strong>Maliyet güvenliği: keşif kapalı</strong><span><?php echo esc_html( CostGuard::status( $discovery['provider'] )['reason'] ); ?></span></div><a href="<?php echo esc_url( Module::settings_url( 'connections' ) ); ?>">Bağlantılar</a></div><?php endif; ?>
                <div class="cdl-list-item"><div class="cdl-list-info"><strong>Otomatik keşif</strong><span><?php echo esc_html( $last_discovery['message'] ?? 'Henüz keşif çalıştırılmadı.' ); ?></span></div><?php $badge( (bool) $discovery['enabled'], 'Etkin', 'Kapalı' ); ?></div>
                <a class="cdl-list-item" href="<?php echo esc_url( $brain_url ); ?>" style="text-decoration:none"><div class="cdl-list-info"><strong>Brain onayları</strong><span>Hazırlanan iletileri incele ve onayla.</span></div><span class="cdl-current-region-display"><?php echo wp_kses_post( codela_render_icon( 'arrow-right' ) ); ?></span></a>
            </div>
        </div>
        <form method="post" action="<?php echo esc_url( $post_url ); ?>" class="cdl-settings-form">
            <?php wp_nonce_field( 'codela_growth_discovery' ); ?><input type="hidden" name="action" value="codela_growth_discovery">
            <div class="codela-card">
                <?php $card_head( 'Keşif kaynağı', 'Yalnızca kullanım hakkı doğrulanmış firma kaynakları.', 'settings' ); ?>
                <div class="codela-card-body cdl-acq-form">
                    <div class="cdl-field"><label class="cdl-label" for="cdl-growth-provider">Firma kaynağı</label><select class="cdl-select" id="cdl-growth-provider" name="discovery_provider"><option value="places" <?php selected( $discovery['provider'], 'places' ); ?>>Google Places — özel lisans gerekli</option><option value="feed" <?php selected( $discovery['provider'], 'feed' ); ?>>İzinli firma veri akışı (JSON)</option></select></div>
                    <?php $input( 'feed_url', 'JSON veri akışı adresi', (string) $discovery['feed_url'], 'url', false, 'https://' ); ?>
                    <?php $textarea( 'rights', 'Kullanım hakkı / izin kaydı', (string) $discovery['rights'], 2 ); ?>
                    <a href="<?php echo esc_url( Module::settings_url( 'connections' ) ); ?>">Bağlantı durumlarını gör</a>
                </div>
                <div class="cdl-list-group"><?php $toggle( 'discovery_enabled', (bool) $discovery['enabled'], 'Otomatik keşif ve analiz', 'Saatlik çalışır; e-posta göndermez.' ); ?></div>
            </div>
            <div class="codela-card">
                <?php $card_head( 'Hedefler', 'Aranacak sektörler ve ajansın hizmet kapsamı.', 'map-pin' ); ?>
                <div class="codela-card-body cdl-acq-form">
                    <p class="cdl-sub">Her hizmet ayrı etkinleştirilebilir. Ağırlıklar Google keşif sıklığını belirler; JSON kaynağında hizmet alanı veya tam hedef sorgusu gerekir.</p>
                    <?php foreach ( Targets::catalog() as $key => $item ) : $target = $discovery['targets'][$key]; ?>
                        <details class="cdl-acq-detail"><summary><strong><?php echo esc_html( $item['label'] ); ?></strong><span class="cdl-sub"><?php echo esc_html( ( $target['enabled'] ? 'Etkin' : 'Kapalı' ) . ' · ' . count( Targets::lines( $target['queries'] ) ) . ' sektör' ); ?></span></summary>
                            <div class="codela-card-body cdl-acq-form">
                                <?php $toggle( 'target_enabled_' . $key, (bool) $target['enabled'], $item['label'], $item['offer'] ); ?>
                                <div class="cdl-field"><label class="cdl-label" for="cdl-growth-weight-<?php echo esc_attr( $key ); ?>">Keşif ağırlığı (1–10)</label><select class="cdl-select" id="cdl-growth-weight-<?php echo esc_attr( $key ); ?>" name="target_weight_<?php echo esc_attr( $key ); ?>"><?php for ( $i = 1; $i <= 10; $i++ ) : ?><option value="<?php echo esc_attr( $i ); ?>" <?php selected( $target['weight'], $i ); ?>><?php echo esc_html( $i ); ?></option><?php endfor; ?></select></div>
                                <?php $rows( 'target_queries_' . $key, 'Hedef şehir ve sektör', $target['queries'] ); ?>
                            </div>
                        </details>
                    <?php endforeach; ?>
                    <?php $rows( 'services', 'Genel / manuel ileti hizmet kapsamı', (string) $discovery['services'] ); ?>
                    <div class="cdl-field"><label class="cdl-label" for="cdl-growth-batch">Çalışma başına firma</label><select class="cdl-select" name="batch" id="cdl-growth-batch"><?php foreach ( [1,2,3] as $n ) : ?><option value="<?php echo esc_attr( $n ); ?>" <?php selected( (int) $discovery['batch'], $n ); ?>><?php echo esc_html( $n ); ?></option><?php endforeach; ?></select></div>
                </div>
            </div>
            <?php $save(); ?>
        </form>
        <div class="cdl-acq-actions">
            <form method="post" action="<?php echo esc_url( $post_url ); ?>"><?php wp_nonce_field( 'codela_growth_run' ); ?><input type="hidden" name="action" value="codela_growth_run"><button class="cdl-btn-secondary" type="submit" <?php disabled( empty( $discovery['enabled'] ) ); ?>>Şimdi keşfet</button></form>
            <form method="post" action="<?php echo esc_url( $post_url ); ?>"><?php wp_nonce_field( 'codela_growth_defaults' ); ?><input type="hidden" name="action" value="codela_growth_defaults"><button class="cdl-btn-secondary" type="submit" onclick="return window.confirm('Hedef sektörler, hizmetler ve çalışma limiti varsayılanlara dönsün mü?');">Varsayılanları yükle</button></form>
        </div>
    <?php elseif ( 'mail' === $section ) : ?>
        <form method="post" action="<?php echo esc_url( $post_url ); ?>" class="cdl-settings-form">
            <?php wp_nonce_field( 'codela_growth_settings' ); ?><input type="hidden" name="action" value="codela_growth_settings">
            <div class="codela-card">
                <?php $card_head( 'Gönderen bilgileri', 'Codela adına gönderilen iletilerde kullanılacak doğrulanmış bilgiler.', 'mail' ); ?>
                <div class="codela-card-body cdl-acq-form">
                    <div class="cdl-grid-2"><?php $input( 'sender_name', 'Yasal işletme unvanı', (string) $identity['name'], 'text', true, 'Codela — resmi unvanı girin' ); $input( 'sender_registration', 'MERSİS / esnaf kayıt bilgisi', (string) $identity['registration'], 'text', true ); ?></div>
                    <?php $textarea( 'sender_address', 'Yasal iletişim adresi', (string) $identity['address'], 2, true ); ?>
                    <div class="cdl-grid-2"><?php $input( 'sender_email', 'Yanıt e-postası', (string) $identity['email'], 'email', true ); $input( 'sender_website', 'Web sitesi', (string) $identity['website'], 'url', true ); ?></div>
                </div>
            </div>
            <?php $save( 'Göndereni kaydet' ); ?>
        </form>
        <form method="post" action="<?php echo esc_url( $post_url ); ?>" class="cdl-settings-form">
            <?php wp_nonce_field( 'codela_growth_sending' ); ?><input type="hidden" name="action" value="codela_growth_sending">
            <div class="codela-card"><?php $card_head( 'Gönderim', 'Mevcut WordPress SMTP bağlantısı kullanılır.', 'shield' ); ?><div class="cdl-list-group"><?php $toggle( 'sending_enabled', $sending, 'Gerçek gönderime izin ver', 'Her mesaj yalnızca Brain onayıyla gönderilir. İYS ve SMTP uygunluğu gerekli.' ); ?><div class="cdl-list-item"><div class="cdl-list-info"><strong>Gönderen bilgileri</strong></div><?php $badge( $sender_ready ); ?></div></div></div>
            <?php $save( 'Gönderim ayarını kaydet' ); ?>
        </form>
        <form method="post" action="<?php echo esc_url( $post_url ); ?>" class="cdl-settings-form">
            <?php wp_nonce_field( 'codela_growth_inbox' ); ?><input type="hidden" name="action" value="codela_growth_inbox">
            <div class="codela-card"><?php $card_head( 'Gelen kutusu', 'Yanıtlar okunur, retler engellenir; cevaplar onay bekler.', 'inbox' ); ?><div class="cdl-list-group"><?php $toggle( 'inbox_enabled', $polling, 'Yanıtları otomatik kontrol et', 'Ayrı IMAP posta kutusu kullanılır.' ); ?><div class="cdl-list-item"><div class="cdl-list-info"><strong>IMAP</strong><span><?php echo esc_html( $last_inbox['message'] ?? 'Henüz kontrol yapılmadı.' ); ?></span></div><?php $badge( Inbox::credentials_available() ); ?></div></div></div>
            <?php $save( 'Gelen kutusunu kaydet' ); ?>
        </form>
    <?php elseif ( 'connections' === $section ) : ?>
        <div class="codela-card">
            <?php $card_head( 'Maliyet güvenliği — 0 TL', 'Zorunlu güvenlik politikası. Ücret riski veya doğrulama hatasında ilgili bağlantı durdurulur. Sayımlar yalnızca bu modülün çağrılarıdır.', 'shield' ); ?>
            <div class="cdl-list-group">
                <?php foreach ( CostGuard::catalog() as $id => $name ) : $cost = CostGuard::status( $id ); ?>
                    <div class="cdl-list-item"><div class="cdl-list-info"><strong><?php echo esc_html( $name ); ?></strong><span><?php echo esc_html( $cost['reason'] ?: 'Her çağrı öncesi güvenlik kontrolü uygulanır.' ); ?></span><?php if ( $cost['limit'] ) : ?><span><?php echo esc_html( $cost['count'] . ' / ' . $cost['limit'] . ' günlük çağrı (UTC)' ); ?></span><?php endif; ?></div>
                        <div class="cdl-acq-actions"><?php $badge( ! $cost['reason'], 'Kontrol gerekli', 'Kilitli' ); ?>
                            <?php if ( $cost['reason'] && ! CostGuard::policy( $id ) ) : ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php', 'https' ) ); ?>"><?php wp_nonce_field( 'codela_growth_connection' ); ?><input type="hidden" name="action" value="codela_growth_connection"><input type="hidden" name="provider" value="<?php echo esc_attr( $id ); ?>"><button class="cdl-btn-secondary" name="operation" value="resume_cost" type="submit">Yeniden kontrol et</button></form><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="codela-card-body"><p class="cdl-sub">Google projesi faturalandırmasız olmalı ve sunucudaki salt-okunur hesapla anahtar eşleşmesi doğrulanmalı. Ücretli Places keşfi ve OpenAI kapalı. Mevcut posta/JSON hizmetleri ancak ek ücret içermediği sunucuda doğrulanırsa çalışır. Bu koruma diğer eklentilerin veya Google hesabının harcamalarını yönetmez.</p></div>
        </div>
        <div class="codela-card">
            <?php $card_head( 'Yapay zekâ sağlayıcısı', 'Gemini varsayılan. Ücretsiz proje doğrulanmazsa veya kota dolarsa yerleşik taslak motoruna döner. OpenAI kapalı.', 'settings' ); ?>
            <div class="codela-card-body cdl-acq-form">
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php', 'https' ) ); ?>" class="cdl-acq-form">
                    <?php wp_nonce_field( 'codela_growth_connection' ); ?><input type="hidden" name="action" value="codela_growth_connection"><input type="hidden" name="operation" value="select_ai">
                    <label class="cdl-field"><span class="cdl-label">Aktif sağlayıcı</span><select class="cdl-select" name="provider"><?php foreach ( [ 'gemini' => 'Google Gemini — ücretsiz katman destekli', 'local' => 'Codela — API yok' ] as $id => $label ) : ?><option value="<?php echo esc_attr( $id ); ?>" <?php selected( Connections::ai_provider(), $id ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
                    <p class="cdl-sub">Gemini için faturalandırma etkin olmayan ayrı AI Studio projesi kullanın. Codela hesap katmanını doğrulayamaz. Sadece anonim teknik sinyaller iletilir.</p>
                    <button class="cdl-btn-secondary" type="submit">Sağlayıcıyı kaydet</button>
                </form>
            </div>
        </div>
        <div class="codela-card">
            <?php $card_head( 'API bağlantıları', 'Anahtarlar şifreli saklanır. Testler maliyet güvenliği kontrolünden geçer.', 'settings' ); ?>
            <?php if ( ! is_ssl() || ! Connections::writable() ) : ?><div class="codela-card-body"><p class="cdl-sub">Panelden anahtar kaydetmek için HTTPS ve sunucu şifreleme desteği gerekli. Mevcut sunucu anahtarları korunur.</p></div><?php endif; ?>
            <div class="cdl-list-group">
            <?php foreach ( Connections::catalog() as $provider => $item ) : $source = Connections::source( $provider ); $test = Connections::last_test( $provider ); ?>
                <div class="codela-card-body cdl-acq-form">
                    <div class="cdl-list-item"><div class="cdl-list-info"><strong><?php echo esc_html( $item['name'] ); ?></strong><span><?php echo esc_html( $item['description'] ); ?></span></div><?php $badge( in_array( $source, [ 'server', 'panel' ], true ), 'Anahtar hazır', 'Anahtar eksik' ); ?></div>
                    <?php if ( 'server' === $source ) : ?><p class="cdl-sub">Sunucuda tanımlı; panelden değiştirilemez.</p><?php elseif ( 'unreadable' === $source ) : ?><p class="cdl-sub">Kayıtlı anahtar çözülemiyor. Sunucu şifreleme anahtarı değişmiş olabilir; yeniden girin.</p><?php endif; ?>
                    <?php if ( $test ) : ?><div class="cdl-list-item"><div class="cdl-list-info"><strong>Son bağlantı testi</strong><span><?php echo esc_html( wp_date( 'd.m.Y H:i', (int) $test['at'] ) . ( $test['code'] ? ' · HTTP ' . (int) $test['code'] : '' ) ); ?></span></div><?php $badge( (bool) $test['ok'], 'Başarılı', 'Başarısız' ); ?></div><?php endif; ?>
                    <?php if ( 'openai' === $provider ) : ?><p class="cdl-sub">Sıfır harcama politikası: API çağrısı kapalı; mevcut anahtar korunur.</p><?php endif; ?>
                    <?php if ( 'openai' !== $provider && 'server' !== $source && is_ssl() && Connections::writable() ) : ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php', 'https' ) ); ?>" class="cdl-acq-form" autocomplete="off">
                            <?php wp_nonce_field( 'codela_growth_connection' ); ?><input type="hidden" name="action" value="codela_growth_connection"><input type="hidden" name="provider" value="<?php echo esc_attr( $provider ); ?>">
                            <label class="cdl-field"><span class="cdl-label">API anahtarı</span><input class="cdl-input" type="password" name="api_key" autocomplete="new-password" autocapitalize="none" spellcheck="false" maxlength="512" required placeholder="<?php echo esc_attr( $source ? 'Yeni anahtar girin' : 'API anahtarını girin' ); ?>"></label>
                            <div class="cdl-acq-actions"><button class="codela-btn" name="operation" value="save_test" type="submit">Kaydet ve test et</button><button class="cdl-btn-secondary" name="operation" value="save" type="submit">Sadece kaydet</button></div>
                        </form>
                    <?php endif; ?>
                    <?php if ( $source && is_ssl() ) : ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php', 'https' ) ); ?>" class="cdl-acq-actions">
                            <?php wp_nonce_field( 'codela_growth_connection' ); ?><input type="hidden" name="action" value="codela_growth_connection"><input type="hidden" name="provider" value="<?php echo esc_attr( $provider ); ?>">
                            <?php if ( 'openai' !== $provider && 'unreadable' !== $source ) : ?><button class="cdl-btn-secondary" name="operation" value="test" type="submit">Bağlantıyı test et</button><?php endif; ?>
                            <?php if ( 'server' !== $source ) : ?><button class="cdl-btn-danger-light" name="operation" value="remove" type="submit" onclick="return window.confirm('Kayıtlı API anahtarı silinsin mi?');">Anahtarı kaldır</button><?php endif; ?>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            </div>
        </div>
        <div class="codela-card">
            <?php $card_head( 'Keşif izni ve posta', 'API bağlantı testi veri kullanım izni veya e-posta teslimat doğrulaması değildir.', 'shield' ); ?>
            <div class="cdl-list-group">
                <?php foreach ( [
                    [ 'Google Places kullanım izni', 'Ayrı lisans sunucuda doğrulanmadan otomatik keşif açılmaz.', (bool) Automation::secret( 'CODELA_GROWTH_PLACES_LICENSE' ) ],
                    [ 'İzinli JSON kaynağı', 'Keşif sekmesinde kaynak adresi ve izin kaydı', ! empty( $discovery['feed_url'] ) && ! empty( $discovery['rights'] ) ],
                    [ 'IMAP', 'Ayrı posta kutusu ve sunucu ayarları', Inbox::credentials_available() ],
                ] as [ $title, $description, $ready ] ) : ?>
                    <div class="cdl-list-item"><div class="cdl-list-info"><strong><?php echo esc_html( $title ); ?></strong><span><?php echo esc_html( $description ); ?></span></div><?php $badge( $ready, 'Yapılandırılmış', 'Eksik' ); ?></div>
                <?php endforeach; ?>
                <a class="cdl-list-item" href="<?php echo esc_url( Module::settings_url( 'mail' ) ); ?>"><div class="cdl-list-info"><strong>SMTP ve gönderen ayarları</strong><span>Mevcut WordPress posta bağlantısı kullanılır.</span></div></a>
            </div>
        </div>
    <?php else : ?>
        <?php
        $rows = array_values( array_filter( Store::recent(), static function( $row ) { return 'archived' !== $row->status; } ) );
        $labels = [ 'pending' => 'Onay bekliyor', 'sending' => 'İşleniyor', 'accepted' => 'Posta sistemine iletildi', 'uncertain' => 'Sonuç belirsiz', 'skipped' => 'Atlandı', 'suppressed' => 'İletişim reddedildi', 'reply_pending' => 'Yanıt onay bekliyor', 'reply_accepted' => 'Yanıt iletildi', 'reply_sending' => 'Yanıt işleniyor', 'reply_uncertain' => 'Yanıt belirsiz', 'reply_skipped' => 'Yanıt atlandı' ];
        ?>
        <div class="codela-card">
            <?php $card_head( 'İnceleme bekleyen fırsatlar', 'Web sitesi veya ihtiyaç doğrulanmadı. İleti hazırlanmaz; en fazla 100 kayıt, 30 gün görüntülenir.', 'users' ); ?>
            <div class="codela-card-body cdl-acq-form">
                <?php foreach ( Store::research() as $id => $item ) : ?>
                    <div class="cdl-list-item"><div class="cdl-list-info"><strong><?php echo esc_html( $item['name'] ); ?></strong><span><?php echo esc_html( Targets::label( $item['service'] ) . ' · ' . $item['sector'] ); ?></span><?php if ( $item['website'] ) : ?><a href="<?php echo esc_url( $item['website'] ); ?>" target="_blank" rel="noopener noreferrer">Siteyi incele</a><?php else : ?><span>Web sitesi veri kaynağında bildirilmemiş.</span><?php endif; ?></div>
                        <form method="post" action="<?php echo esc_url( $post_url ); ?>"><?php wp_nonce_field( 'codela_growth_research' ); ?><input type="hidden" name="action" value="codela_growth_research"><input type="hidden" name="research_id" value="<?php echo esc_attr( $id ); ?>"><button class="cdl-btn-secondary" type="submit">Kaldır</button></form>
                    </div>
                <?php endforeach; ?>
                <details><summary>Web sitesi doğrulanmamış firma ekle</summary><form method="post" action="<?php echo esc_url( $post_url ); ?>" class="cdl-acq-form"><?php wp_nonce_field( 'codela_growth_research' ); ?><input type="hidden" name="action" value="codela_growth_research">
                    <?php $input( 'research_name', 'Firma adı', '', 'text', true ); $input( 'research_sector', 'Sektör' ); ?>
                    <label class="cdl-field"><span class="cdl-label">Hizmet</span><select class="cdl-select" name="research_service"><?php foreach ( Targets::catalog() as $key => $item ) : ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $item['label'] ); ?></option><?php endforeach; ?></select></label>
                    <button class="cdl-btn-secondary" type="submit">İnceleme listesine ekle</button>
                </form></details>
            </div>
        </div>
        <div class="codela-card">
            <?php $card_head( 'Firma kayıtları', 'İnceleme sonuçları ve ileti taslakları · son 100 kayıt.', 'users' ); ?>
            <?php if ( ! $rows ) : ?><div class="codela-card-body"><p class="cdl-sub">Henüz firma kaydı yok. Otomatik keşif etkinleştirildiğinde burada görüntülenir.</p><a class="cdl-btn-secondary" href="<?php echo esc_url( Module::settings_url( 'discovery' ) ); ?>">Keşif ayarları</a></div><?php endif; ?>
            <?php foreach ( $rows as $row ) :
                $label = 'pending' === $row->status && (int) $row->checked_at < time() - 7 * DAY_IN_SECONDS ? 'Kontrol süresi doldu' : ( $labels[$row->status] ?? $row->status );
                ?>
                <details class="cdl-acq-detail">
                    <summary><span><strong><?php echo esc_html( $row->company ); ?></strong><br><span class="cdl-sub"><?php echo esc_html( $row->email ); ?></span></span><span class="cdl-badge cdl-badge-neutral"><?php echo esc_html( $label ); ?></span></summary>
                    <div class="codela-card-body cdl-acq-form">
                        <div class="cdl-acq-actions"><span class="cdl-badge cdl-badge-neutral"><?php echo esc_html( Targets::label( (string) ( $row->service ?? '' ) ) . ' · Kanıt puanı: ' . (int) $row->score . '/100' ); ?></span><a href="<?php echo esc_url( $row->source_url ); ?>" target="_blank" rel="noopener noreferrer">Kaynak sayfa</a></div>
                        <div class="cdl-field"><strong>Teknik bulgular</strong><div class="cdl-acq-pre"><?php echo esc_html( $row->findings ); ?></div></div>
                        <?php if ( 'pending' === $row->status ) : ?>
                            <form action="<?php echo esc_url( $post_url ); ?>" method="post" class="cdl-acq-form"><?php wp_nonce_field( 'codela_growth_edit_draft' ); ?><input type="hidden" name="action" value="codela_growth_edit_draft"><input type="hidden" name="lead_id" value="<?php echo esc_attr( $row->id ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( Module::current_revision( $row ) ); ?>">
                                <label class="cdl-field"><span class="cdl-label">Konu</span><input class="cdl-input" name="draft_subject" required value="<?php echo esc_attr( $row->subject ); ?>"></label><label class="cdl-field"><span class="cdl-label">İleti taslağı</span><textarea class="cdl-textarea" name="draft_body" rows="8" required><?php echo esc_textarea( $row->body ); ?></textarea></label>
                                <div class="cdl-acq-actions"><button type="submit" class="cdl-btn-secondary">Taslağı güncelle</button><a href="<?php echo esc_url( $brain_url ); ?>">Brain onayları</a></div>
                            </form>
                        <?php else : ?><div class="cdl-field"><strong><?php echo esc_html( $row->subject ); ?></strong><div class="cdl-acq-pre"><?php echo esc_html( $row->body ); ?></div></div><?php endif; ?>
                        <?php if ( ! empty( $row->reply_body ) ) : ?><div class="cdl-field"><strong>Gelen yanıt</strong><div class="cdl-acq-pre"><?php echo esc_html( $row->reply_body ); ?></div></div><?php endif; ?>
                        <?php if ( 'reply_pending' === $row->status ) : ?>
                            <form action="<?php echo esc_url( $post_url ); ?>" method="post" class="cdl-acq-form"><?php wp_nonce_field( 'codela_growth_edit_reply' ); ?><input type="hidden" name="action" value="codela_growth_edit_reply"><input type="hidden" name="lead_id" value="<?php echo esc_attr( $row->id ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( Module::current_revision( $row ) ); ?>"><label class="cdl-field"><span class="cdl-label">Cevap taslağı</span><textarea class="cdl-textarea" name="reply_draft" rows="5" required><?php echo esc_textarea( $row->reply_draft ); ?></textarea></label><div class="cdl-acq-actions"><button type="submit" class="cdl-btn-secondary">Taslağı güncelle</button><a href="<?php echo esc_url( $brain_url ); ?>">Brain onayları</a></div></form>
                        <?php endif; ?>
                        <?php if ( ! in_array( $row->status, [ 'sending', 'reply_sending' ], true ) ) : ?>
                            <form action="<?php echo esc_url( $post_url ); ?>" method="post"><?php wp_nonce_field( 'codela_growth_archive' ); ?><input type="hidden" name="action" value="codela_growth_archive"><input type="hidden" name="lead_id" value="<?php echo esc_attr( $row->id ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( Module::current_revision( $row ) ); ?>"><button type="submit" class="cdl-btn-danger-light" onclick="return window.confirm('Firma verileri temizlensin ve tekrar iletişim engellensin mi?');">Verileri temizle</button></form>
                        <?php endif; ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>
        <div class="codela-card">
            <details class="cdl-acq-detail"><summary><strong>Manuel firma ekle</strong><span class="cdl-sub">İsteğe bağlı</span></summary>
                <div class="codela-card-body">
                    <form action="<?php echo esc_url( $post_url ); ?>" method="post" class="cdl-acq-form"><?php wp_nonce_field( 'codela_growth_prepare' ); ?><input type="hidden" name="action" value="codela_growth_prepare">
                        <div class="cdl-grid-2"><?php $input( 'company', 'Firma adı', '', 'text', true ); $input( 'sector', 'Sektör' ); ?></div>
                        <label class="cdl-field"><span class="cdl-label">Hizmet</span><select class="cdl-select" name="service"><option value="">Genel</option><?php foreach ( Targets::catalog() as $key => $item ) : ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $item['label'] ); ?></option><?php endforeach; ?></select></label>
                        <?php $input( 'website', 'Web sitesi (HTTPS)', '', 'url', true ); $input( 'recipient', 'Kurumsal e-posta', '', 'email', true ); $input( 'source', 'E-posta kaynak sayfası', '', 'url', true ); $textarea( 'basis', 'Ticari ileti uygunluğu ve ret kontrolü', '', 3, true ); ?>
                        <label><input type="checkbox" name="eligibility" value="1" required> İşletmenin statüsünü, İYS yükümlülüklerini ve ret durumunu doğruladım.</label>
                        <div class="cdl-acq-actions"><button class="codela-btn" type="submit">İncele ve taslak hazırla</button></div>
                    </form>
                </div>
            </details>
        </div>
    <?php endif; ?>
</div>
