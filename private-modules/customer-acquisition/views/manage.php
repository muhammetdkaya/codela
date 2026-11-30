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
<div class="cdl-acq-actions"><a class="cdl-btn-secondary" href="<?php echo esc_url( Module::settings_url() ); ?>">Müşteri kazanımı ayarları</a><a href="<?php echo esc_url( $brain_url ); ?>">İleti onayları</a></div>
        <?php
        $rows = array_values( array_filter( Store::recent(), static function( $row ) { return 'archived' !== $row->status; } ) );
        $labels = [ 'pending' => 'Onay bekliyor', 'sending' => 'İşleniyor', 'accepted' => 'Posta sistemine iletildi', 'uncertain' => 'Sonuç belirsiz', 'skipped' => 'Atlandı', 'suppressed' => 'İletişim reddedildi', 'reply_pending' => 'Yanıt onay bekliyor', 'reply_accepted' => 'Yanıt iletildi', 'reply_sending' => 'Yanıt işleniyor', 'reply_uncertain' => 'Yanıt belirsiz', 'reply_skipped' => 'Yanıt atlandı' ];
        ?>
        <div class="codela-card">
            <?php $card_head( 'İnceleme bekleyen fırsatlar', 'Araştırılacak firmalar · 30 gün saklanır.', 'users' ); ?>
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
</div>
