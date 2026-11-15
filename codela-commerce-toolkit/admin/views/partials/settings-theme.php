<?php
/** Compact theme control center. All operations retain their own nonce and capability checks. */
if ( ! defined( 'ABSPATH' ) || ! current_user_can( 'manage_options' ) ) { exit; }
// Direct includes must not expose a Storefront hub on uninstalled sites.
if ( ! function_exists( 'codela_theme_is_installed' ) || ! codela_theme_is_installed() ) { return; }
require_once CODELA_PLUGIN_DIR . 'includes/theme-settings-fields.php';
$theme        = wp_get_theme( 'codela-storefront' );
$installed    = $theme->exists();
$active       = 'codela-storefront' === get_template();
$sections     = codela_theme_settings_sections();
// Keep native schema fields and submitted names intact; only the display order
// is tailored for the six compact Storefront settings.
$appearance_fields = [];
foreach ( $sections as $section ) {
    foreach ( $section['fields'] as $field ) { $appearance_fields[] = $field; }
}
$preferred_order = [ 'site_font', 'footer_text', 'mobile_dock_enabled', 'product_gallery_thumbnails', 'account_downloads_enabled', 'mobile_footer_hidden' ];
usort( $appearance_fields, static function( $a, $b ) use ( $preferred_order ) {
    $left = array_search( $a['id'], $preferred_order, true );
    $right = array_search( $b['id'], $preferred_order, true );
    return ( false === $left ? PHP_INT_MAX : $left ) <=> ( false === $right ? PHP_INT_MAX : $right );
} );
$values       = codela_theme_settings();
$release      = codela_theme_remote_package();
$status       = get_site_transient( 'codela_storefront_release' );
$requirements = $release ? codela_theme_release_requirements( $release ) : [];
$newer        = $release && $installed && version_compare( $release['version'], $theme->get( 'Version' ), '>' );
$operations   = [];
if ( ! is_multisite() ) {
    if ( current_user_can( 'update_themes' ) ) { $operations['check'] = 'Kontrol et'; }
    if ( $installed && current_user_can( 'update_themes' ) ) { $operations['update'] = 'Güncelle'; }
    if ( $installed && ! $active && current_user_can( 'switch_themes' ) ) { $operations['activate'] = 'Etkinleştir'; }
}
$is_current = $release && ! $requirements && 0 === version_compare( $release['version'], $theme->get( 'Version' ) );
$release_message = ! $release ? 'Sürüm bilgisi alınamadı.' : ( $requirements ? 'Güncelleme için gereksinimler eksik.' : ( $newer ? 'Yeni sürüm hazır.' : ( ! $installed ? 'Tema yüklenebilir.' : ( version_compare( $theme->get( 'Version' ), $release['version'], '>' ) ? 'Kurulu sürüm daha yeni.' : 'Güncel.' ) ) ) );
?>
<div class="cdl-layout cdl-theme-hub">
  <div class="cdl-theme-shell">
    <section class="cdl-theme-panel cdl-theme-update-panel" id="codela-theme-updates" aria-labelledby="codela-theme-title">
        <div class="cdl-theme-update-bar">
            <div class="cdl-theme-update-copy">
                <div class="cdl-theme-title-line">
                    <h3 id="codela-theme-title">Codela Storefront</h3>
                    <span class="cdl-theme-badge<?php echo $active ? ' is-active' : ''; ?>"><?php echo esc_html( $active ? 'Etkin' : ( $installed ? 'Kurulu' : 'Kurulu değil' ) ); ?></span>
                </div>
                <p class="cdl-theme-version-line"><span>Kurulu <strong data-theme-installed><?php echo esc_html( $installed ? $theme->get( 'Version' ) : '—' ); ?></strong></span><span aria-hidden="true">·</span><span>Son sürüm <strong data-theme-latest><?php echo esc_html( $release ? $release['version'] : '—' ); ?></strong></span></p>
                <p class="cdl-theme-update-status" role="status" aria-live="polite" data-theme-status data-theme-current="<?php echo $is_current ? '1' : '0'; ?>"><?php echo esc_html( $release_message ); ?></p>
            </div>
            <div class="cdl-theme-actions">
                <?php foreach ( $operations as $operation => $label ) : ?>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" <?php if ( 'update' === $operation ) { echo 'data-theme-update-form' . ( ! $newer || $requirements ? ' hidden' : '' ); } ?>>
                        <input type="hidden" name="action" value="codela_theme"><input type="hidden" name="operation" value="<?php echo esc_attr( $operation ); ?>">
                        <?php wp_nonce_field( 'codela_theme_' . $operation ); ?>
                        <button type="submit" class="<?php echo in_array( $operation, [ 'update', 'install', 'activate' ], true ) ? 'codela-btn' : 'cdl-btn-secondary'; ?>"<?php if ( in_array( $operation, [ 'check', 'update' ], true ) ) { echo ' data-theme-operation="' . esc_attr( $operation ) . '"'; } ?>><?php echo esc_html( $label ); ?></button>
                    </form>
                <?php endforeach; ?>
            </div>
            <?php if ( $requirements ) : ?><p class="cdl-theme-notice" role="alert">Gerekli sürümler: <?php echo esc_html( implode( ', ', $requirements ) ); ?>. Önce bu bileşenleri güncelleyin.</p><?php endif; ?>
            <?php if ( is_multisite() ) : ?><p class="cdl-theme-notice">Temaları Ağ Yöneticisi → Temalar üzerinden yönetin.</p><?php endif; ?>
            <details class="cdl-theme-details">
                <summary>Güncelleme ayrıntıları</summary>
                <p>Son kontrol: <time data-theme-checked><?php echo esc_html( ! empty( $status['checked_at'] ) ? wp_date( 'd.m.Y H:i', $status['checked_at'] ) : 'Henüz kontrol edilmedi' ); ?></time></p>
                <?php if ( $release && $release['changes'] ) : ?>
                    <ul><?php foreach ( $release['changes'] as $change ) : ?><li><?php echo esc_html( $change ); ?></li><?php endforeach; ?></ul>
                <?php endif; ?>
            </details>
        </div>
    </section>

    <?php if ( $sections ) : ?>
        <form class="cdl-theme-appearance" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="codela_theme"><input type="hidden" name="operation" value="save">
            <?php wp_nonce_field( 'codela_theme_save' ); ?>
            <section class="cdl-theme-appearance-panel" aria-labelledby="codela-theme-appearance-title">
                <div class="cdl-theme-appearance-head">
                    <h3 id="codela-theme-appearance-title">Görünüm ayarları</h3>
                    <button type="submit" class="codela-btn codela-btn--save">Kaydet</button>
                </div>
                <div class="cdl-theme-sections">
                    <div class="cdl-theme-fields"><?php codela_theme_render_fields( $appearance_fields, $values ); ?></div>
                </div>
            </section>
        </form>
    <?php elseif ( $installed ) : ?>
        <p class="cdl-theme-notice">Görünüm ayarları yüklenemedi. Tema sürümünü kontrol edin.</p>
    <?php endif; ?>

    <?php if ( $active ) : ?>
        <details class="cdl-theme-extra" id="codela-theme-integrations">
            <summary>Entegrasyonlar <span>Giriş ve bağlantı ayarları</span></summary>
            <div class="cdl-theme-extra-content"><?php codela_theme_render_integrations(); ?></div>
        </details>
    <?php endif; ?>
    <?php
    // A catalog entry is metadata + its existing protected installer. Additional
    // presets only need a preview and an installer; none become a theme mode.
    $starter_templates = [
        [
            'id' => 'agency',
            'name' => 'Ajans başlangıç paketi',
            'description' => 'Ajans ana sayfası, hizmetler, hakkımızda ve iletişim.',
            'preview' => plugins_url( 'admin/assets/images/starter-agency.svg', CODELA_PLUGIN_DIR . 'codela-commerce-toolkit.php' ),
            'features' => [ '4 sayfa', 'Kartlı Vitrin', '3D Kaydırma' ],
            'render' => 'codela_agency_demo_screen',
        ],
        [
            'id' => 'commerce',
            'name' => 'E-Ticaret başlangıç paketi',
            'description' => 'Mağaza vitrini, kategoriler, ürün bölümleri ve örnek ürünler.',
            'preview' => plugins_url( 'admin/assets/images/starter-commerce.svg', CODELA_PLUGIN_DIR . 'codela-commerce-toolkit.php' ),
            'features' => [ 'Mağaza sayfaları', '10 örnek ürün', 'Kategoriler' ],
            'render' => 'codela_theme_demo_screen',
        ],
    ];
    $starter_templates = apply_filters( 'codela_theme_starter_templates', $starter_templates );
    ?>
    <section class="cdl-theme-templates" id="codela-theme-demo-details" aria-labelledby="codela-theme-templates-title">
        <div class="cdl-theme-templates-head">
            <h3 id="codela-theme-templates-title">Başlangıç şablonları</h3>
            <p>Tek tema, ortak tasarım sistemi. Başlangıç şablonunu seçin; sayfa ve widget'ları daha sonra dilediğiniz gibi düzenleyin.</p>
        </div>
        <div class="cdl-theme-template-grid">
            <?php foreach ( is_array( $starter_templates ) ? $starter_templates : [] as $preset ) :
                if ( ! is_array( $preset ) || empty( $preset['id'] ) || empty( $preset['name'] ) || empty( $preset['preview'] )
                    || ! is_string( $preset['render'] ?? null ) || ! function_exists( $preset['render'] ) ) { continue; }
                $preset_id = sanitize_html_class( $preset['id'] );
                $preset_state = function_exists( 'codela_theme_preset_activation_state' ) ? codela_theme_preset_activation_state( $preset_id ) : [];
                $preset_installed = ! empty( $preset_state['done'] );
                $preset_active = $preset_installed && function_exists( 'codela_theme_preset_is_active' ) && codela_theme_preset_is_active( $preset_id );
            ?>
                <article class="cdl-theme-template-card<?php echo $preset_active ? ' is-active' : ''; ?>" data-template-preset="<?php echo esc_attr( $preset_id ); ?>">
                    <div class="cdl-theme-template-preview">
                        <img src="<?php echo esc_url( $preset['preview'] ); ?>" alt="<?php echo esc_attr( $preset['name'] . ' temsili sayfa önizlemesi' ); ?>" loading="lazy" decoding="async" width="760" height="456">
                        <span class="cdl-theme-template-status" data-template-state <?php if ( ! $preset_installed ) { echo 'hidden'; } ?>><?php echo esc_html( $preset_active ? 'Kullanımda' : 'Kuruldu' ); ?></span>
                    </div>
                    <div class="cdl-theme-template-copy">
                        <h4><?php echo esc_html( $preset['name'] ); ?></h4>
                        <p><?php echo esc_html( $preset['description'] ?? '' ); ?></p>
                        <?php if ( ! empty( $preset['features'] ) && is_array( $preset['features'] ) ) : ?>
                            <div class="cdl-theme-template-features" aria-label="Dahil olanlar">
                                <?php foreach ( array_slice( $preset['features'], 0, 4 ) as $feature ) : ?>
                                    <span><?php echo esc_html( $feature ); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="cdl-theme-template-installer"><?php call_user_func( $preset['render'] ); ?></div>
                </article>
            <?php endforeach; ?>
        </div>
        <p class="cdl-theme-templates-footnote">Önizlemeler temsili görsellerdir. Kurulum, düzenlenebilir WordPress sayfalarını oluşturur; mevcut siparişleri ve ürünleri silmez.</p>
    </section>
  </div>
</div>
