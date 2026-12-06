<?php
defined( 'ABSPATH' ) || exit;
use Codela\Modules\CustomerAcquisition\Module;
use Codela\Modules\CustomerAcquisition\CostGuard;
if ( ! Module::available() ) { return; }
require __DIR__ . '/ui.php';
?>
    <div class="cdl-flex-col">
        <form method="post" action="<?php echo esc_url( $post_url ); ?>" class="cdl-settings-form cdl-flex-col">
            <?php wp_nonce_field( 'codela_growth_sending' ); ?><input type="hidden" name="action" value="codela_growth_sending">
            <div class="codela-card">
                <?php $card_head( 'E-posta gönderimi', 'Dot firmaları araştırır. Onayladığınız adayları Brain’de Firmalar bölümüne aktarabilirsiniz. Her e-posta için ayrıca gönderim onayı gerekir.', 'mail' ); ?>
                <div class="codela-card-body cdl-flex-col">
                    <div class="cdl-list-group">
                        <div class="cdl-list-item"><div class="cdl-list-info"><strong>Gönderen</strong><span><?php echo esc_html( $identity['email'] ?: 'İletişim ayarlarında e-posta tanımlayın.' ); ?> · Mevcut WordPress SMTP</span></div></div>
                        <?php $toggle( 'sending_enabled', $sending, 'Gönderime izin ver', 'Mevcut SMTP üzerinden, yalnızca Brain onayıyla gönderilir.' ); ?>
                    </div>
                    <?php if ( $sending && CostGuard::status( 'smtp' )['reason'] ) : ?><p class="cdl-sub"><?php echo esc_html( CostGuard::status( 'smtp' )['reason'] ); ?></p><?php endif; ?>
                    <a href="<?php echo esc_url( Module::settings_url( 'companies' ) ); ?>">Brain · Firmalar</a>
                </div>
            </div>
            <div class="codela-save-bar"><button class="codela-btn codela-btn--save" type="submit">Kaydet</button></div>
        </form>
    </div>
