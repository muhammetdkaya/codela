<?php
defined( 'ABSPATH' ) || exit;
use Codela\Modules\CustomerAcquisition\Module;
use Codela\Modules\CustomerAcquisition\Store;
if ( ! Module::available() ) { return; }
$identity = Module::identity();
$discovery = \Codela\Modules\CustomerAcquisition\Automation::config();
$last_discovery = get_option( 'codela_growth_last_discovery', [] );
$notice = get_transient( 'codela_growth_notice_' . get_current_user_id() );
if ( is_array( $notice ) ) {
    delete_transient( 'codela_growth_notice_' . get_current_user_id() );
    echo '<div class="notice ' . ( $notice['error'] ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( $notice['text'] ) . '</p></div>';
}
$rows = Store::recent();
$labels = [ 'pending' => 'Onay bekliyor', 'sending' => 'İşleniyor / kontrol gerekli', 'accepted' => 'Posta sistemine iletildi', 'uncertain' => 'Sonuç belirsiz — kilitli', 'skipped' => 'Atlandı', 'suppressed' => 'İletişim reddedildi', 'reply_pending' => 'Yanıt onay bekliyor', 'reply_accepted' => 'Yanıt posta sistemine iletildi', 'reply_sending' => 'Yanıt işleniyor', 'reply_uncertain' => 'Yanıt belirsiz — kilitli', 'reply_skipped' => 'Yanıt atlandı', 'archived' => 'Verileri temizlendi' ];
?>
<div class="codela-card">
    <h2>Müşteri Kazanımı</h2>
    <p>Özel deneysel modül. Tüm gönderimler Brain üzerinden tekil yönetici onayı gerektirir.</p>
    <p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=codela-commerce-toolkit&view=brain' ) ); ?>">Brain onayları</a></p>
    <details <?php echo empty( $identity['name'] ) ? 'open' : ''; ?>>
        <summary>Gönderen bilgileri</summary>
        <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
            <?php wp_nonce_field( 'codela_growth_settings' ); ?>
            <input type="hidden" name="action" value="codela_growth_settings">
            <p><label>Yasal işletme unvanı<br><input class="regular-text" name="sender_name" required value="<?php echo esc_attr( $identity['name'] ); ?>"></label></p>
            <p><label>Yasal kayıt numarası (uygulanabilir MERSİS / esnaf bilgisi)<br><input class="regular-text" name="sender_registration" required value="<?php echo esc_attr( $identity['registration'] ); ?>"></label></p>
            <p><label>İşletme iletişim adresi<br><textarea class="large-text" name="sender_address" required rows="2"><?php echo esc_textarea( $identity['address'] ); ?></textarea></label></p>
            <p><label>Yanıt e-postası<br><input type="email" class="regular-text" name="sender_email" required value="<?php echo esc_attr( $identity['email'] ); ?>"></label></p>
            <p><label>Web sitesi<br><input type="url" class="regular-text" name="sender_website" required value="<?php echo esc_attr( $identity['website'] ); ?>"></label></p>
            <p>Mevcut WordPress SMTP ayarları kullanılır. Gönderen ve yanıt adresi posta sağlayıcınızla uyumlu olmalıdır.</p>
            <button class="button button-primary" type="submit">Kaydet</button>
        </form>
    </details>
</div>
<div class="codela-card">
    <h3>Gönderim izni</h3>
    <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
        <?php wp_nonce_field( 'codela_growth_sending' ); ?>
        <input type="hidden" name="action" value="codela_growth_sending">
        <p><label><input type="checkbox" name="sending_enabled" value="1" <?php checked( get_option( 'codela_growth_sending_enabled', 0 ), 1 ); ?>> Brain onayıyla gerçek gönderime izin ver</label></p>
        <p>SMTP ve hukuki uygunluk kontrolü tamamlanmadan açmayın. Bu ayar tek başına e-posta göndermez.</p>
        <button type="submit" class="button button-primary">Kaydet</button>
    </form>
</div>
<div class="codela-card">
    <h3>Otomatik firma keşfi</h3>
    <p>İzinli kaynaktan firmalar saatlik olarak incelenir; hiçbir e-posta otomatik gönderilmez.</p>
    <?php if ( ! empty( $last_discovery['message'] ) ) : ?><p><?php echo esc_html( $last_discovery['message'] ); ?></p><?php endif; ?>
    <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
        <?php wp_nonce_field( 'codela_growth_discovery' ); ?>
        <input type="hidden" name="action" value="codela_growth_discovery">
        <p><label>Veri kaynağı<br><select name="discovery_provider"><option value="feed" <?php selected( $discovery['provider'], 'feed' ); ?>>İzinli firma veri akışı (JSON)</option><option value="places" <?php selected( $discovery['provider'], 'places' ); ?>>Google Places (özel kullanım lisansı gerekli)</option></select></label></p>
        <p><label>İzinli HTTPS JSON veri akışı<br><input type="url" class="regular-text" name="feed_url" value="<?php echo esc_attr( $discovery['feed_url'] ); ?>"></label></p>
        <p><label>Kullanım hakkı / izin kaydı<br><textarea class="large-text" name="rights" rows="2"><?php echo esc_textarea( $discovery['rights'] ); ?></textarea></label></p>
        <p><label>Şehir ve sektör aramaları (satır başına bir arama)<br><textarea class="large-text" name="queries" rows="4"><?php echo esc_textarea( $discovery['queries'] ); ?></textarea></label></p>
        <p><label>Hizmetler<br><textarea class="large-text" name="services" rows="2"><?php echo esc_textarea( $discovery['services'] ); ?></textarea></label></p>
        <p><label>Çalışma başına azami firma<br><input type="number" name="batch" min="1" max="3" value="<?php echo esc_attr( $discovery['batch'] ); ?>"></label></p>
        <p><label><input type="checkbox" name="discovery_enabled" value="1" <?php checked( $discovery['enabled'], 1 ); ?>> Otomatik keşif ve analiz</label></p>
        <p>API anahtarları sunucu yapılandırmasından okunur. PageSpeed: <?php echo \Codela\Modules\CustomerAcquisition\Automation::secret( 'CODELA_GROWTH_PAGESPEED_KEY' ) ? 'bağlı' : 'bağlı değil'; ?> · OpenAI: <?php echo \Codela\Modules\CustomerAcquisition\Automation::secret( 'CODELA_GROWTH_OPENAI_KEY' ) ? 'bağlı' : 'bağlı değil'; ?></p>
        <button class="button button-primary" type="submit">Keşif ayarlarını kaydet</button>
    </form>
    <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
        <?php wp_nonce_field( 'codela_growth_run' ); ?>
        <input type="hidden" name="action" value="codela_growth_run">
        <p><button class="button" type="submit">Şimdi keşfet</button></p>
    </form>
</div>
<div class="codela-card">
    <h3>Firma ekle ve analiz et</h3>
    <p>İsterseniz otomatik keşfin dışında bir firmayı elle ekleyebilirsiniz.</p>
    <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
        <?php wp_nonce_field( 'codela_growth_prepare' ); ?>
        <input type="hidden" name="action" value="codela_growth_prepare">
        <p><label>Firma adı<br><input class="regular-text" name="company" required maxlength="180"></label></p>
        <p><label>Sektör<br><input class="regular-text" name="sector" maxlength="100"></label></p>
        <p><label>Web sitesi (son HTTPS adresi)<br><input type="url" class="regular-text" name="website" required></label></p>
        <p><label>Kurumsal e-posta<br><input type="email" class="regular-text" name="recipient" required></label></p>
        <p><label>E-postanın yayınlandığı kaynak sayfa<br><input type="url" class="regular-text" name="source" required></label></p>
        <p><label>Ticari ileti uygunluğu ve ret kontrolü kaydı<br><textarea class="large-text" rows="3" name="basis" required></textarea></label></p>
        <p><label><input type="checkbox" name="eligibility" value="1" required> İşletmenin statüsünü, uygulanabilir ticari ileti/İYS yükümlülüklerini ve ret durumunu doğruladım.</label></p>
        <button type="submit" class="button button-primary">İncele ve taslak hazırla</button>
    </form>
</div>
<div class="codela-card">
    <h3>Gelen kutusu ve yanıtlar</h3>
    <p>Yalnızca bu modüle ayrılmış, sertifikası doğrulanan IMAP posta kutusu kullanılır. Yeni yanıtlar okunur, retler bloke edilir. Yanıtlar OpenAI'ye aktarılmaz ve kendiliğinden gönderilmez.</p>
    <?php $last_inbox = get_option( 'codela_growth_last_inbox', [] ); if ( ! empty( $last_inbox['message'] ) ) : ?><p><?php echo esc_html( $last_inbox['message'] ); ?></p><?php endif; ?>
    <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
        <?php wp_nonce_field( 'codela_growth_inbox' ); ?>
        <input type="hidden" name="action" value="codela_growth_inbox">
        <p><label><input type="checkbox" name="inbox_enabled" value="1" <?php checked( get_option( 'codela_growth_inbox_enabled', 0 ), 1 ); ?>> Otomatik gelen kutusu takibi</label></p>
        <p>IMAP yapılandırması: <?php echo \Codela\Modules\CustomerAcquisition\Inbox::credentials_available() ? 'Hazır' : 'Eksik'; ?></p>
        <button type="submit" class="button button-primary">Kaydet</button>
    </form>
</div>
<div class="codela-card">
    <h3>Firma kayıtları</h3>
    <?php if ( ! $rows ) : ?><p>Henüz firma kaydı yok.</p><?php endif; ?>
    <?php foreach ( $rows as $row ) : ?>
        <?php if ( 'archived' === $row->status ) { continue; } ?>
        <details>
            <summary><?php echo esc_html( $row->company . ' · ' . ( 'pending' === $row->status && (int) $row->checked_at < time() - 7 * DAY_IN_SECONDS ? 'Uygunluk kontrolü süresi doldu' : ( $labels[$row->status] ?? $row->status ) ) ); ?></summary>
            <p><?php echo esc_html( $row->email ); ?> · <a href="<?php echo esc_url( $row->source_url ); ?>" target="_blank" rel="noopener noreferrer">Kaynak</a></p>
            <p><?php echo esc_html( 'Teknik fırsat puanı: ' . (int) $row->score . '/100' ); ?></p>
            <p><?php echo esc_html( $row->subject ); ?></p>
            <p style="white-space:pre-wrap"><?php echo esc_html( $row->body ); ?></p>
            <?php if ( 'pending' === $row->status ) : ?>
                <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                    <?php wp_nonce_field( 'codela_growth_edit_draft' ); ?>
                    <input type="hidden" name="action" value="codela_growth_edit_draft">
                    <input type="hidden" name="lead_id" value="<?php echo esc_attr( $row->id ); ?>">
                    <input type="hidden" name="revision" value="<?php echo esc_attr( Module::current_revision( $row ) ); ?>">
                    <p><label>Konu<br><input name="draft_subject" class="regular-text" required value="<?php echo esc_attr( $row->subject ); ?>"></label></p>
                    <p><label>İleti<br><textarea name="draft_body" class="large-text" rows="8" required><?php echo esc_textarea( $row->body ); ?></textarea></label></p>
                    <button type="submit" class="button">Taslağı güncelle</button>
                </form>
            <?php endif; ?>
            <?php if ( ! empty( $row->reply_body ) ) : ?>
                <h4>Gelen yanıt</h4><p style="white-space:pre-wrap"><?php echo esc_html( $row->reply_body ); ?></p>
            <?php endif; ?>
            <?php if ( 'reply_pending' === $row->status ) : ?>
                <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                    <?php wp_nonce_field( 'codela_growth_edit_reply' ); ?>
                    <input type="hidden" name="action" value="codela_growth_edit_reply">
                    <input type="hidden" name="lead_id" value="<?php echo esc_attr( $row->id ); ?>">
                    <input type="hidden" name="revision" value="<?php echo esc_attr( Module::current_revision( $row ) ); ?>">
                    <label>Cevap taslağı<br><textarea name="reply_draft" class="large-text" rows="5" required><?php echo esc_textarea( $row->reply_draft ); ?></textarea></label>
                    <p><button type="submit" class="button">Taslağı güncelle</button></p>
                </form>
            <?php endif; ?>
            <?php if ( ! in_array( $row->status, [ 'sending', 'reply_sending' ], true ) ) : ?>
                <form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
                    <?php wp_nonce_field( 'codela_growth_archive' ); ?>
                    <input type="hidden" name="action" value="codela_growth_archive">
                    <input type="hidden" name="lead_id" value="<?php echo esc_attr( $row->id ); ?>">
                    <input type="hidden" name="revision" value="<?php echo esc_attr( Module::current_revision( $row ) ); ?>">
                    <p><button type="submit" class="button">Verileri temizle ve tekrar iletişimi engelle</button></p>
                </form>
            <?php endif; ?>
        </details>
    <?php endforeach; ?>
</div>
