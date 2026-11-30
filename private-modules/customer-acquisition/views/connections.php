<?php
defined( 'ABSPATH' ) || exit;
use Codela\Modules\CustomerAcquisition\Module;
use Codela\Modules\CustomerAcquisition\Automation;
use Codela\Modules\CustomerAcquisition\Connections;
use Codela\Modules\CustomerAcquisition\CostGuard;
if ( ! Module::available() ) { return; }
$https_post = admin_url( 'admin-post.php', 'https' );
?>
        <div class="codela-card">

            <?php foreach ( Connections::catalog() as $provider => $item ) :
                if ( 'openai' === $provider || ( 'places' === $provider && ! Connections::source( 'places' ) ) ) { continue; }
                $source = Connections::source( $provider );
                $test = Connections::last_test( $provider );
                $cost = CostGuard::status( $provider );
                $test_id = 'places' === $provider ? 'places_test' : $provider;
                $test_cost = CostGuard::status( $test_id );
                $has_key = in_array( $source, [ 'server', 'panel' ], true );
                $status = $cost['reason'] ? 'Kilitli' : ( ! $has_key ? 'Anahtar eksik' : ( $test && ! $test['ok'] ? 'Test başarısız' : 'Kontrol gerekli' ) );
                $short = [ 'places' => 'Firma keşfi', 'pagespeed' => 'Performans analizi', 'gemini' => 'Taslak desteği' ][$provider] ?? '';
                ?>
                <details class="cdl-acq-detail">
                    <summary><span class="cdl-acq-summary"><strong><?php echo esc_html( $item['name'] ); ?></strong><span class="cdl-sub"><?php echo esc_html( $short . ( $has_key ? ' · Anahtar kayıtlı' : '' ) ); ?></span></span><?php $badge( false, '', $status ); ?></summary>
                    <div class="codela-card-body cdl-acq-form">
                        <?php if ( $cost['reason'] ) : ?><p class="cdl-sub"><?php echo esc_html( $cost['reason'] ); ?></p><?php endif; ?>
                        <?php if ( 'places' === $provider ) : ?><p class="cdl-sub">Bağlantı testi sadece ID sorgusudur; firma keşfini açmaz.</p><?php endif; ?>
                        <?php if ( $test ) : ?><p class="cdl-sub"><?php echo esc_html( 'Son teknik test: ' . ( $test['ok'] ? 'Başarılı' : 'Başarısız' ) . ' · ' . wp_date( 'd.m.Y H:i', (int) $test['at'] ) ); ?>. Ücretsiz kullanım onayı değildir.</p><?php endif; ?>
                        <?php if ( $test_cost['limit'] ) : ?><p class="cdl-sub"><?php echo esc_html( $test_cost['count'] . ' / ' . $test_cost['limit'] . ' günlük çağrı (UTC)' ); ?></p><?php endif; ?>
                        <?php if ( 'server' === $source ) : ?><p class="cdl-sub">Anahtar sunucuda tanımlı.</p><?php elseif ( 'unreadable' === $source ) : ?><p class="cdl-sub">Anahtar okunamadı. Yeniden kaydedin.</p><?php endif; ?>
                        <?php if ( $has_key && is_ssl() && ! $test_cost['reason'] ) : ?>
                            <form method="post" action="<?php echo esc_url( $https_post ); ?>"><?php wp_nonce_field( 'codela_growth_connection' ); ?><input type="hidden" name="action" value="codela_growth_connection"><input type="hidden" name="provider" value="<?php echo esc_attr( $provider ); ?>"><button class="codela-btn" name="operation" value="test" type="submit">Bağlantıyı test et</button></form>
                        <?php endif; ?>
                        <?php if ( $test_cost['reason'] && ! CostGuard::policy( $test_id ) && is_ssl() ) : ?>
                            <form method="post" action="<?php echo esc_url( $https_post ); ?>"><?php wp_nonce_field( 'codela_growth_connection' ); ?><input type="hidden" name="action" value="codela_growth_connection"><input type="hidden" name="provider" value="<?php echo esc_attr( $test_id ); ?>"><button class="cdl-btn-secondary" name="operation" value="resume_cost" type="submit">Kontrol kilidini kaldır</button></form>
                        <?php endif; ?>
                        <?php if ( 'server' !== $source && is_ssl() && Connections::writable() ) : ?>
                            <details class="cdl-acq-detail" <?php if ( ! $has_key ) { echo 'open'; } ?>>
                                <summary><span><?php echo $has_key ? 'Anahtarı değiştir' : 'API anahtarı ekle'; ?></span></summary>
                                <div class="codela-card-body cdl-acq-form">
                                    <form method="post" action="<?php echo esc_url( $https_post ); ?>" class="cdl-acq-form" autocomplete="off">
                                        <?php wp_nonce_field( 'codela_growth_connection' ); ?><input type="hidden" name="action" value="codela_growth_connection"><input type="hidden" name="provider" value="<?php echo esc_attr( $provider ); ?>">
                                        <label class="cdl-field"><span class="cdl-label">API anahtarı</span><input class="cdl-input" type="password" name="api_key" autocomplete="new-password" autocapitalize="none" spellcheck="false" maxlength="512" required></label>
                                        <button class="codela-btn" name="operation" value="save" type="submit">Kaydet</button>
                                    </form>
                                    <?php if ( $source ) : ?><form method="post" action="<?php echo esc_url( $https_post ); ?>"><?php wp_nonce_field( 'codela_growth_connection' ); ?><input type="hidden" name="action" value="codela_growth_connection"><input type="hidden" name="provider" value="<?php echo esc_attr( $provider ); ?>"><button class="cdl-btn-danger-light" name="operation" value="remove" type="submit" onclick="return window.confirm('Kayıtlı API anahtarı silinsin mi?');">Anahtarı kaldır</button></form><?php endif; ?>
                                </div>
                            </details>
                        <?php elseif ( 'server' !== $source ) : ?><p class="cdl-sub">Anahtar yönetimi için HTTPS ve sunucu şifreleme desteği gerekli.</p><?php endif; ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>
        <div class="codela-card">
            <details class="cdl-acq-detail">
                <summary><span class="cdl-acq-summary"><strong>Gelişmiş kontroller</strong><span class="cdl-sub">Bağlantı sınırları ve teknik ayrıntılar</span></span></summary>
                <div class="cdl-list-group">
                    <?php foreach ( CostGuard::catalog() as $id => $name ) : $cost = CostGuard::status( $id ); ?>
                        <div class="cdl-list-item"><div class="cdl-list-info"><strong><?php echo esc_html( $name ); ?></strong><span><?php echo esc_html( $cost['reason'] ?: 'Çağrı öncesi kontrol uygulanır.' ); ?></span><?php if ( $cost['limit'] ) : ?><span><?php echo esc_html( $cost['count'] . ' / ' . $cost['limit'] . ' günlük çağrı (UTC)' ); ?></span><?php endif; ?></div>
                            <?php if ( $cost['reason'] && ! CostGuard::policy( $id ) && is_ssl() ) : ?><form method="post" action="<?php echo esc_url( $https_post ); ?>"><?php wp_nonce_field( 'codela_growth_connection' ); ?><input type="hidden" name="action" value="codela_growth_connection"><input type="hidden" name="provider" value="<?php echo esc_attr( $id ); ?>"><button class="cdl-btn-secondary" name="operation" value="resume_cost" type="submit">Yeniden kontrol et</button></form><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <div class="cdl-list-item"><div class="cdl-list-info"><strong>Google Places kullanım izni</strong></div><?php $badge( (bool) Automation::secret( 'CODELA_GROWTH_PLACES_LICENSE' ) ); ?></div>
                </div>
                <div class="codela-card-body cdl-acq-form">
                    <?php if ( Connections::source( 'openai' ) && 'server' !== Connections::source( 'openai' ) && is_ssl() ) : ?><form method="post" action="<?php echo esc_url( $https_post ); ?>"><?php wp_nonce_field( 'codela_growth_connection' ); ?><input type="hidden" name="action" value="codela_growth_connection"><input type="hidden" name="provider" value="openai"><button class="cdl-btn-danger-light" name="operation" value="remove" type="submit" onclick="return window.confirm('Kayıtlı OpenAI anahtarı silinsin mi?');">OpenAI anahtarını kaldır</button></form><?php endif; ?>
                    <p class="cdl-sub">Google servisleri isteğe bağlıdır. Ücretsiz kullanım doğrulanmadan açılmaz.</p>
                </div>
            </details>
        </div>
