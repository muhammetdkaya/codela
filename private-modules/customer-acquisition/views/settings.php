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
?>
<div class="cdl-acquisition">
    <?php $cost = CostGuard::status( $discovery['provider'] ); $running = ! empty( $discovery['enabled'] ) && ! $cost['reason'] && Automation::source_ready( $discovery ); ?>
    <div class="codela-card">
        <div class="cdl-list-item"><div class="cdl-list-info"><strong>Müşteri kazanımı</strong><span><?php echo esc_html( $cost['reason'] ?: ( $last_discovery['message'] ?? 'İstanbul · Firma keşfi ve ileti taslakları' ) ); ?></span></div><?php $badge( $running, 'Etkin', $cost['reason'] ? 'Kontrol gerekli' : 'Kapalı' ); ?></div>
        <a class="cdl-list-item" href="<?php echo esc_url( Module::settings_url( 'companies' ) ); ?>"><div class="cdl-list-info"><strong>Firmalar ve taslaklar</strong><span>Brain’de yönet</span></div><span aria-hidden="true">›</span></a>
    </div>
    <form method="post" action="<?php echo esc_url( $post_url ); ?>" class="cdl-acq-form">
        <?php wp_nonce_field( 'codela_growth_preferences' ); ?><input type="hidden" name="action" value="codela_growth_preferences">
        <div class="codela-card">
            <?php $card_head( 'Keşif', '', 'map-pin' ); ?>
            <div class="cdl-acq-services">
            <?php foreach ( Targets::catalog() as $key => $item ) : ?>
                <label><input type="checkbox" name="target_enabled_<?php echo esc_attr( $key ); ?>" value="1" <?php checked( (bool) $discovery['targets'][$key]['enabled'] ); ?>><span><?php echo esc_html( $item['label'] ); ?></span></label>
            <?php endforeach; ?>
            </div>
            <div class="cdl-list-group"><?php $toggle( 'discovery_enabled', (bool) $discovery['enabled'], 'Otomatik keşif', 'Saatte bir firma araştırır.' ); ?></div>
            <details class="cdl-acq-detail"><summary><strong>Keşif ayrıntıları</strong></summary><div class="codela-card-body cdl-acq-form">
                        <div class="cdl-field"><label class="cdl-label" for="cdl-growth-provider">Firma kaynağı</label><select class="cdl-select" id="cdl-growth-provider" name="discovery_provider"><option value="openmap" <?php selected( $discovery['provider'], 'openmap' ); ?>>Açık harita — ücretsiz</option><option value="feed" <?php selected( $discovery['provider'], 'feed' ); ?>>İzinli özel kaynak</option></select></div>
                        <p class="cdl-sub">Açık harita, İstanbul'daki kayıtlı işletme sitelerini hizmet kategorilerine göre araştırır. Harita verisi eksik olabilir. E-posta ve bulgular firmanın kendi sitesinden doğrulanır. <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">© OpenStreetMap contributors · ODbL</a></p>
                        <details class="cdl-acq-detail"><summary><strong>Özel kaynak bilgileri</strong></summary><div class="codela-card-body cdl-acq-form">
                            <?php $input( 'feed_url', 'Kaynak adresi', (string) $discovery['feed_url'], 'url', false, 'https://' ); ?>
                            <?php $textarea( 'rights', 'Kullanım izni', (string) $discovery['rights'], 2 ); ?>
                            <p class="cdl-sub">Yalnızca izinli ve ücretsiz olduğu sunucuda doğrulanmış özel kaynaklarda kullanılır.</p>
                        </div></details>
                        <?php foreach ( Targets::catalog() as $key => $item ) : $target = $discovery['targets'][$key]; ?>
                            <details class="cdl-acq-detail"><summary><strong><?php echo esc_html( $item['label'] ); ?></strong></summary>
                                <div class="codela-card-body cdl-acq-form">
                                    <div class="cdl-field"><label class="cdl-label" for="cdl-growth-weight-<?php echo esc_attr( $key ); ?>">Öncelik (1–10)</label><select class="cdl-select" id="cdl-growth-weight-<?php echo esc_attr( $key ); ?>" name="target_weight_<?php echo esc_attr( $key ); ?>"><?php for ( $i = 1; $i <= 10; $i++ ) : ?><option value="<?php echo esc_attr( $i ); ?>" <?php selected( $target['weight'], $i ); ?>><?php echo esc_html( $i ); ?></option><?php endfor; ?></select></div>
                                    <details class="cdl-acq-detail"><summary><span>Özel kaynak hedefleri</span></summary><div class="codela-card-body cdl-acq-form"><?php $rows( 'target_queries_' . $key, 'Hedef şehir ve sektör', $target['queries'] ); ?></div></details>
                                </div>
                            </details>
                        <?php endforeach; ?>
                        <?php $rows( 'services', 'Genel hizmet kapsamı', (string) $discovery['services'] ); ?>
                        <div class="cdl-field"><label class="cdl-label" for="cdl-growth-batch">Her çalışmada incelenecek firma</label><select class="cdl-select" name="batch" id="cdl-growth-batch"><?php foreach ( [1,2,3] as $n ) : ?><option value="<?php echo esc_attr( $n ); ?>" <?php selected( (int) $discovery['batch'], $n ); ?>><?php echo esc_html( $n ); ?></option><?php endforeach; ?></select></div>

            </div></details>
        </div>
        <div class="codela-card" id="cdl-growth-mail">
            <?php $card_head( 'E-posta', $identity['email'] ?: 'İletişim ayarlarında e-posta ekleyin.', 'mail' ); ?>
            <div class="cdl-list-group">
                <?php $toggle( 'sending_enabled', $sending, 'Gönderime izin ver', 'Her ileti Brain’de onayınızı bekler.' ); ?>
            </div>
            <details class="cdl-acq-detail"><summary><strong>Posta ve yanıt ayarları</strong></summary>
                <div class="cdl-list-group">
                    <?php $toggle( 'smtp_included', CostGuard::smtp_included(), 'Posta hizmetim ek ücret almıyor', 'Mevcut SMTP kullanılır.' ); ?>
                    <?php $toggle( 'inbox_enabled', $polling, 'Yanıtları takip et', Inbox::credentials_available() ? 'Mevcut IMAP bağlantısını kullanır.' : 'IMAP bağlantısı gerekli.' ); ?>
                    <?php if ( CostGuard::status( 'smtp' )['reason'] ) : ?><div class="cdl-list-item"><span class="cdl-sub"><?php echo esc_html( CostGuard::status( 'smtp' )['reason'] ); ?></span></div><?php endif; ?>
                </div>
            </details>
        </div>
        <div class="codela-card">
            <div class="codela-card-body cdl-acq-form">
                <label class="cdl-field"><span class="cdl-label">Taslak hazırlama</span><select class="cdl-select" name="ai_provider"><option value="local" <?php selected( Connections::ai_provider(), 'local' ); ?>>Codela · Ücretsiz</option><option value="gemini" <?php selected( Connections::ai_provider(), 'gemini' ); ?>>Google Gemini</option></select></label>
            </div>
            <div class="codela-save-bar cdl-acq-actions"><button class="codela-btn codela-btn--save" type="submit" name="operation" value="save">Kaydet</button><button class="cdl-btn-secondary" type="submit" name="operation" value="start">Kaydet ve keşfet</button></div>
        </div>
    </form>
    <details class="codela-card cdl-acq-detail" id="cdl-growth-connections"><summary><strong>Bağlantılar ve ek ayarlar</strong></summary>
        <div class="codela-card-body cdl-acq-form">
            <?php require __DIR__ . '/connections.php'; ?>
            <details class="cdl-acq-detail"><summary><strong>Gönderen bilgilerini özelleştir</strong><span class="cdl-sub">İsteğe bağlı</span></summary>
                <form method="post" action="<?php echo esc_url( $post_url ); ?>"><?php wp_nonce_field( 'codela_growth_settings' ); ?><input type="hidden" name="action" value="codela_growth_settings">
                    <div class="codela-card-body cdl-acq-form">
                        <div class="cdl-grid-2"><?php $input( 'sender_name', 'İşletme adı / unvanı', $sender_overrides['name'], 'text', false, $identity['name'] ); $input( 'sender_registration', 'MERSİS / ilgili kayıt numarası', $sender_overrides['registration'] ); ?></div>
                        <?php $textarea( 'sender_address', 'İletişim adresi', $sender_overrides['address'], 2 ); ?>
                        <div class="cdl-grid-2"><?php $input( 'sender_email', 'Yanıt e-postası', $sender_overrides['email'], 'email', false, $identity['email'] ); $input( 'sender_website', 'Web sitesi', $sender_overrides['website'], 'url', false, $identity['website'] ); ?></div>
                        <p class="cdl-sub">Boş alanlar iletişim ayarlarından alınır.</p>
                        <button class="codela-btn" type="submit">Kaydet</button>
                    </div>

                </form>
            </details>
            <form method="post" action="<?php echo esc_url( $post_url ); ?>"><?php wp_nonce_field( 'codela_growth_defaults' ); ?><input type="hidden" name="action" value="codela_growth_defaults"><button class="cdl-btn-secondary" type="submit" onclick="return window.confirm('Hedefler varsayılan değerlere dönsün mü?');">Keşif hedeflerini sıfırla</button></form>
        </div>
    </details>
</div>
