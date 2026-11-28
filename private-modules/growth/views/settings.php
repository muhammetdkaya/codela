<?php
defined( 'ABSPATH' ) || exit;
use Codela\Modules\Growth\Module;
use Codela\Modules\Growth\Store;
if ( ! Module::available() ) { return; }
$identity = Module::identity();
$notice = get_transient( 'codela_growth_notice_' . get_current_user_id() );
if ( is_array( $notice ) ) {
    delete_transient( 'codela_growth_notice_' . get_current_user_id() );
    echo '<div class="notice ' . ( $notice['error'] ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( $notice['text'] ) . '</p></div>';
}
$rows = Store::recent();
$labels = [ 'pending' => 'Onay bekliyor', 'sending' => 'İşleniyor / kontrol gerekli', 'accepted' => 'Posta sistemine iletildi', 'uncertain' => 'Sonuç belirsiz — kilitli', 'skipped' => 'Atlandı' ];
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
            <p><label>İşletme iletişim adresi<br><textarea class="large-text" name="sender_address" required rows="2"><?php echo esc_textarea( $identity['address'] ); ?></textarea></label></p>
            <p><label>Yanıt e-postası<br><input type="email" class="regular-text" name="sender_email" required value="<?php echo esc_attr( $identity['email'] ); ?>"></label></p>
            <p><label>Web sitesi<br><input type="url" class="regular-text" name="sender_website" required value="<?php echo esc_attr( $identity['website'] ); ?>"></label></p>
            <p>Mevcut WordPress SMTP ayarları kullanılır. Gönderen ve yanıt adresi posta sağlayıcınızla uyumlu olmalıdır.</p>
            <button class="button button-primary" type="submit">Kaydet</button>
        </form>
    </details>
</div>
<div class="codela-card">
    <h3>Firma ekle ve analiz et</h3>
    <p>Bu ilk sürümde kaynağı bilinen firmayı elle girin. Site analizi ve mesaj taslağı otomatik hazırlanır. Otomatik firma keşfi henüz etkin değil.</p>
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
    <h3>Firma kayıtları</h3>
    <?php if ( ! $rows ) : ?><p>Henüz firma kaydı yok.</p><?php endif; ?>
    <?php foreach ( $rows as $row ) : ?>
        <details>
            <summary><?php echo esc_html( $row->company . ' · ' . ( 'pending' === $row->status && (int) $row->checked_at < time() - 7 * DAY_IN_SECONDS ? 'Uygunluk kontrolü süresi doldu' : ( $labels[$row->status] ?? $row->status ) ) ); ?></summary>
            <p><?php echo esc_html( $row->email ); ?> · <a href="<?php echo esc_url( $row->source_url ); ?>" target="_blank" rel="noopener noreferrer">Kaynak</a></p>
            <p><?php echo esc_html( $row->subject ); ?></p>
            <p style="white-space:pre-wrap"><?php echo esc_html( $row->body ); ?></p>
        </details>
    <?php endforeach; ?>
</div>
