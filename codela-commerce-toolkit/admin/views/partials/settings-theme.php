<?php
/** Theme management uses the same cards and setting rows as the Codela panel. */
if ( ! defined( 'ABSPATH' ) || ! current_user_can( 'manage_options' ) ) { exit; }
require_once CODELA_PLUGIN_DIR . 'includes/theme-settings-fields.php';
$theme        = wp_get_theme( 'codela-storefront' );
$installed    = $theme->exists();
$active       = 'codela-storefront' === get_template();
$sections     = codela_theme_settings_sections();
$values       = codela_theme_settings();
$release      = codela_theme_remote_package();
$status       = get_site_transient( 'codela_storefront_release' );
$requirements = $release ? codela_theme_release_requirements( $release ) : [];
$newer        = $release && $installed && version_compare( $release['version'], $theme->get( 'Version' ), '>' );
$operations   = [];
if ( ! is_multisite() ) {
    if ( current_user_can( 'update_themes' ) ) { $operations['check'] = 'Şimdi kontrol et'; }
    if ( $release && ! $requirements ) {
        if ( ! $installed && current_user_can( 'install_themes' ) ) { $operations['install'] = 'Temayı yükle'; }
        if ( $newer && current_user_can( 'update_themes' ) ) { $operations['update'] = 'Şimdi güncelle'; }
        if ( current_user_can( 'install_themes' ) ) { $operations['download'] = 'ZIP indir'; }
    }
    if ( $installed && ! $active && current_user_can( 'switch_themes' ) ) { $operations['activate'] = 'Temayı etkinleştir'; }
}
$release_message = ! $release ? 'Sürüm bilgisi kontrol edilemedi. Yeniden deneyin.' : ( $newer ? 'Yeni sürüm yüklenmeye hazır.' : ( ! $installed ? 'Tema yüklenmeye hazır.' : ( version_compare( $theme->get( 'Version' ), $release['version'], '>' ) ? 'Kurulu sürüm son kararlı sürümden ileride.' : 'Tema güncel.' ) ) );
?>
<div class="cdl-layout cdl-theme-hub">
    <section class="codela-card cdl-theme-panel" id="codela-theme-updates" aria-labelledby="codela-theme-title">
        <div class="codela-card-head cdl-theme-summary">
            <div class="cdl-card-head-row">
                <?php if ( function_exists( 'codela_render_icon' ) ) : ?><span class="cdl-card-icon" aria-hidden="true"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></span><?php endif; ?>
                <div class="cdl-card-head-text">
                    <h3 id="codela-theme-title">Codela Storefront</h3>
                    <span class="cdl-sub">Kurulum ve güncelleme</span>
                </div>
                <span class="cdl-theme-badge<?php echo $active ? ' is-active' : ''; ?>"><?php echo esc_html( $active ? 'Etkin tema' : ( $installed ? 'Kurulu · Etkin değil' : 'Kurulu değil' ) ); ?></span>
            </div>
        </div>
        <div class="codela-card-body">
            <dl class="cdl-theme-versions">
                <div><dt>Kurulu sürüm</dt><dd><?php echo esc_html( $installed ? $theme->get( 'Version' ) : '—' ); ?></dd></div>
                <div><dt>Son kararlı sürüm</dt><dd><?php echo esc_html( $release ? $release['version'] : '—' ); ?></dd></div>
                <div><dt>Son kontrol</dt><dd><?php echo esc_html( ! empty( $status['checked_at'] ) ? wp_date( 'd.m.Y H:i', $status['checked_at'] ) : 'Henüz kontrol edilmedi' ); ?></dd></div>
            </dl>
            <p class="cdl-theme-update-status" role="status"><?php echo esc_html( $release_message ); ?></p>
            <?php if ( $requirements ) : ?><p class="cdl-theme-notice" role="alert">Gerekli sürümler: <?php echo esc_html( implode( ', ', $requirements ) ); ?>. Önce bu bileşenleri güncelleyin.</p><?php endif; ?>
            <?php if ( is_multisite() ) : ?><p class="cdl-theme-notice">Temaları Ağ Yöneticisi → Temalar üzerinden yönetin.</p><?php endif; ?>
            <div class="cdl-theme-actions">
                <?php foreach ( $operations as $operation => $label ) : ?>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <input type="hidden" name="action" value="codela_theme"><input type="hidden" name="operation" value="<?php echo esc_attr( $operation ); ?>">
                        <?php wp_nonce_field( 'codela_theme_' . $operation ); ?>
                        <button class="<?php echo in_array( $operation, [ 'update', 'install', 'activate' ], true ) ? 'codela-btn' : 'cdl-btn-secondary'; ?>" type="submit"><?php echo esc_html( $label ); ?></button>
                    </form>
                <?php endforeach; ?>
                <?php if ( $active ) : ?><a class="cdl-btn-secondary" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener">Mağazayı görüntüle</a><?php endif; ?>
            </div>
            <?php if ( $release && $release['changes'] ) : ?>
                <details class="cdl-theme-details"><summary>Sürüm notları</summary><ul><?php foreach ( $release['changes'] as $change ) : ?><li><?php echo esc_html( $change ); ?></li><?php endforeach; ?></ul></details>
            <?php endif; ?>
        </div>
    </section>

    <?php if ( $sections ) : ?>
        <form class="cdl-theme-appearance" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="codela_theme"><input type="hidden" name="operation" value="save">
            <?php wp_nonce_field( 'codela_theme_save' ); ?>
            <section class="codela-card cdl-theme-panel" aria-labelledby="codela-theme-appearance-title">
                <div class="codela-card-head">
                    <div class="cdl-card-head-row">
                        <?php if ( function_exists( 'codela_render_icon' ) ) : ?><span class="cdl-card-icon" aria-hidden="true"><?php echo wp_kses_post( codela_render_icon( 'layout' ) ); ?></span><?php endif; ?>
                        <div class="cdl-card-head-text"><h3 id="codela-theme-appearance-title">Tema görünümü</h3><span class="cdl-sub">Mağazanızın gezinme ve ürün görünümünü düzenleyin.</span></div>
                    </div>
                </div>
                <div class="codela-card-body cdl-p-0">
                    <?php foreach ( $sections as $section ) : ?>
                        <section class="cdl-theme-section" aria-labelledby="<?php echo esc_attr( 'codela-theme-section-' . $section['id'] ); ?>">
                            <h4 id="<?php echo esc_attr( 'codela-theme-section-' . $section['id'] ); ?>"><?php echo esc_html( __( $section['label'], 'codela-storefront' ) ); ?></h4>
                            <div class="cdl-list-group"><?php codela_theme_render_fields( $section['fields'], $values ); ?></div>
                        </section>
                    <?php endforeach; ?>
                    <div class="cdl-theme-save-row"><button type="submit" class="codela-btn codela-btn--save">Görünümü kaydet</button></div>
                </div>
            </section>
        </form>
    <?php elseif ( $installed ) : ?>
        <div class="codela-card"><div class="codela-card-body"><p class="cdl-theme-notice">Bu sürümün görünüm ayarları yüklenemedi. Tema güncellemesini kontrol edin.</p></div></div>
    <?php endif; ?>
    <?php if ( $active ) { codela_theme_render_integrations(); } ?>
    <?php codela_theme_demo_screen(); ?>
</div>



