<?php
/** A single theme hub; WordPress retains its own content and identity screens. */
if ( ! defined( 'ABSPATH' ) || ! current_user_can( 'manage_options' ) ) { exit; }
require_once CODELA_PLUGIN_DIR . 'includes/theme-settings-fields.php';
$theme = wp_get_theme( 'codela-storefront' );
$installed = $theme->exists(); $active = 'codela-storefront' === get_template();
$tab = $current_tab ?? 'theme';
$sections = codela_theme_settings_sections();
?>
<div class="cdl-layout cdl-theme-hub">
<div class="cdl-card"><div class="cdl-card-body cdl-theme-summary">
    <div><h2>Codela Storefront</h2><p><?php echo esc_html( $active ? 'Etkin tema' : ( $installed ? 'Kurulu tema' : 'Tema kurulu değil' ) ); ?><?php if ( $installed ) { echo ' · ' . esc_html( $theme->get( 'Version' ) ); } ?></p></div>
    <?php if ( $active ) : ?><a class="cdl-btn-secondary" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener">Mağazayı görüntüle</a><?php endif; ?>
</div></div>
<?php if ( 'theme-updates' === $tab ) :
    $release = codela_theme_remote_package();
    $status = get_site_transient( 'codela_storefront_release' );
    $requirements = $release ? codela_theme_release_requirements( $release ) : [];
    $newer = $release && $installed && version_compare( $release['version'], $theme->get( 'Version' ), '>' );
    $operations = [];
    if ( ! is_multisite() ) {
        if ( current_user_can( 'update_themes' ) ) { $operations['check'] = 'Şimdi kontrol et'; }
        if ( $release && ! $requirements ) {
            if ( ! $installed && current_user_can( 'install_themes' ) ) { $operations['install'] = 'Temayı yükle'; }
            if ( $newer && current_user_can( 'update_themes' ) ) { $operations['update'] = 'Şimdi güncelle'; }
            if ( current_user_can( 'install_themes' ) ) { $operations['download'] = 'ZIP indir'; }
        }
        if ( $installed && ! $active && current_user_can( 'switch_themes' ) ) { $operations['activate'] = 'Temayı etkinleştir'; }
    }
?>
<div class="cdl-card"><div class="cdl-card-body">
    <h3>Güncelleme</h3>
    <p role="status"><?php echo esc_html( ! $release ? 'Sürüm bilgisi kontrol edilemedi. Yeniden deneyin.' : ( $newer ? 'Yeni sürüm: ' . $release['version'] : ( ! $installed ? 'Yüklenebilir sürüm: ' . $release['version'] : ( version_compare( $theme->get( 'Version' ), $release['version'], '>' ) ? 'Kurulu sürüm son kararlı sürümden ileride: ' . $release['version'] : 'Tema güncel.' ) ) ) ); ?></p>
    <?php if ( ! empty( $status['checked_at'] ) ) : ?><p>Son kontrol: <?php echo esc_html( wp_date( 'd.m.Y H:i', $status['checked_at'] ) ); ?></p><?php endif; ?>
    <p>WordPress güncelleme döngüsünde yaklaşık 12 saatte bir kontrol edilir. Güncellemeler WordPress → Güncellemeler ve Görünüm → Temalar alanlarında da görünür.</p>
    <?php if ( $requirements ) : ?><p role="alert">Gerekli sürümler: <?php echo esc_html( implode( ', ', $requirements ) ); ?>. Önce bu bileşenleri güncelleyin.</p><?php endif; ?>
    <?php if ( is_multisite() ) : ?><p>Temaları Ağ Yöneticisi → Temalar üzerinden yönetin.</p><?php endif; ?>
    <div class="cdl-theme-actions">
    <?php foreach ( $operations as $operation => $label ) : ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="codela_theme"><input type="hidden" name="operation" value="<?php echo esc_attr( $operation ); ?>">
            <?php wp_nonce_field( 'codela_theme_' . $operation ); ?><button class="<?php echo in_array( $operation, [ 'update', 'install' ], true ) ? 'codela-btn' : 'cdl-btn-secondary'; ?>" type="submit"><?php echo esc_html( $label ); ?></button>
        </form>
    <?php endforeach; ?>
    </div>
    <?php if ( $release && $release['changes'] ) : ?><h4>Son kararlı sürümde neler değişti?</h4><ul><?php foreach ( $release['changes'] as $change ) : ?><li><?php echo esc_html( $change ); ?></li><?php endforeach; ?></ul><?php endif; ?>
</div></div>
<?php elseif ( 'theme-demo' === $tab ) : codela_theme_demo_screen(); ?>
<?php else : ?>
<div class="cdl-card"><div class="cdl-card-body">
    <h3>WordPress ayarları</h3><p>Site kimliği, menüler ve sayfa atamaları WordPress tarafından yönetilir.</p>
    <div class="cdl-theme-actions">
        <a class="cdl-btn-secondary" href="<?php echo esc_url( admin_url( 'customize.php?autofocus[section]=title_tagline' ) ); ?>">Logo ve site kimliği</a>
        <a class="cdl-btn-secondary" href="<?php echo esc_url( admin_url( 'nav-menus.php?action=locations' ) ); ?>">Ana menü</a>
        <a class="cdl-btn-secondary" href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>">Ana sayfa seçimi</a>
    </div>
</div></div>
<?php if ( $sections ) : ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
    <input type="hidden" name="action" value="codela_theme"><input type="hidden" name="operation" value="save">
    <?php wp_nonce_field( 'codela_theme_save' ); ?>
    <?php foreach ( $sections as $section ) : ?>
    <div class="cdl-card"><div class="cdl-card-body">
        <h3><?php echo esc_html( __( $section['label'], 'codela-storefront' ) ); ?></h3>
        <?php if ( $section['description'] ) : ?><p><?php echo esc_html( __( $section['description'], 'codela-storefront' ) ); ?></p><?php endif; ?>
        <?php codela_theme_render_fields( $section['fields'], codela_theme_settings() ); ?>
    </div></div>
    <?php endforeach; ?>
    <div class="cdl-theme-actions"><button type="submit" class="codela-btn">Görünümü kaydet</button></div>
</form>
<?php else : ?><div class="cdl-card"><div class="cdl-card-body"><p>Tema ayarlarını kullanmak için Codela Storefront’u yükleyin. Kurulum ve sürüm kontrolü Güncelleme sekmesindedir.</p><a class="cdl-btn-secondary" href="<?php echo esc_url( codela_theme_admin_url( 'updates' ) ); ?>">Güncellemeye git</a></div></div><?php endif; ?>
<?php if ( $active ) { codela_theme_render_integrations(); } ?>
<?php endif; ?>

</div>

