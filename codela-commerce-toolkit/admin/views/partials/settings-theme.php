<?php
/** Native Codela settings pages for the installed Storefront theme. */
if ( ! defined( 'ABSPATH' ) || ! current_user_can( 'manage_options' ) ) { exit; }
if ( ! function_exists( 'codela_theme_is_installed' ) || ! codela_theme_is_installed() ) { return; }
require_once CODELA_PLUGIN_DIR . 'includes/theme-settings-fields.php';
$theme = wp_get_theme( 'codela-storefront' );
$active = 'codela-storefront' === get_template();
$theme_page = isset( $current_tab ) && in_array( $current_tab, [ 'theme-general', 'theme-appearance', 'theme-integrations' ], true ) ? $current_tab : 'theme';
$headings = [ 'theme-general' => 'Genel', 'theme' => 'Şablonlar', 'theme-appearance' => 'Görünüm', 'theme-integrations' => 'Bağlantılar' ];
$release = codela_theme_remote_package();
$release_state = get_site_transient( 'codela_storefront_release' );
$requirements = $release ? codela_theme_release_requirements( $release ) : [];
$newer = $release && version_compare( $release['version'], $theme->get( 'Version' ), '>' );
$can_update = $newer && ! $requirements;
?>
<div class="cdl-layout cdl-theme-hub cdl-theme-hub--<?php echo esc_attr( $theme_page ); ?>">
  <div class="cdl-theme-shell">
    <section class="cdl-theme-page-header cdl-theme-update-panel" id="codela-theme-updates" aria-labelledby="codela-theme-title">
      <div class="cdl-theme-page-heading">
        <h3 id="codela-theme-title"><?php echo esc_html( $headings[ $theme_page ] ); ?></h3>
        <div class="cdl-theme-version-controls">
          <span class="cdl-theme-version">v<strong data-theme-installed><?php echo esc_html( $theme->get( 'Version' ) ); ?></strong></span>
          <span data-theme-latest hidden><?php echo esc_html( $release ? $release['version'] : '—' ); ?></span>
          <time data-theme-checked hidden><?php echo esc_html( ! empty( $release_state['checked_at'] ) ? wp_date( 'd.m.Y H:i', $release_state['checked_at'] ) : '—' ); ?></time>
          <div class="cdl-theme-actions">
            <?php if ( ! is_multisite() && current_user_can( 'update_themes' ) ) : ?>
              <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="codela_theme"><input type="hidden" name="operation" value="check">
                <?php wp_nonce_field( 'codela_theme_check' ); ?>
                <button type="submit" class="cdl-theme-check" data-theme-operation="check" title="Sürümü kontrol et" aria-label="Sürümü kontrol et">
                  <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.4 5.7"></path><path d="M20 4v7h-7"></path></svg>
                </button>
              </form>
              <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-theme-update-form <?php if ( ! $can_update ) { echo 'hidden'; } ?>>
                <input type="hidden" name="action" value="codela_theme"><input type="hidden" name="operation" value="update">
                <?php wp_nonce_field( 'codela_theme_update' ); ?>
                <button type="submit" class="codela-btn cdl-theme-quick-update" data-theme-operation="update">Güncelle</button>
              </form>
            <?php endif; ?>
            <?php if ( ! $active && ! is_multisite() && current_user_can( 'switch_themes' ) ) : ?>
              <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="codela_theme"><input type="hidden" name="operation" value="activate">
                <?php wp_nonce_field( 'codela_theme_activate' ); ?>
                <button type="submit" class="cdl-btn-secondary">Temayı kullan</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <p class="cdl-theme-update-status" data-theme-status role="status" aria-live="polite" <?php if ( $release ) { echo 'hidden'; } ?>><?php if ( ! $release ) { echo 'Sürüm bilgisi alınamadı.'; } ?></p>
      <?php if ( $requirements ) : ?><p class="cdl-theme-notice" role="alert"><?php echo esc_html( implode( ', ', $requirements ) ); ?> güncellenmeli.</p><?php endif; ?>
      <?php if ( is_multisite() ) : ?><p class="cdl-theme-notice">Güncellemeler Ağ Yöneticisi üzerinden yapılır.</p><?php endif; ?>
    </section>

    <?php if ( in_array( $theme_page, [ 'theme-general', 'theme-appearance' ], true ) ) :
        $scope = 'theme-general' === $theme_page ? 'general' : 'appearance';
        $appearance_fields = [];
        foreach ( codela_theme_settings_sections() as $section ) {
            foreach ( $section['fields'] as $field ) { if ( 'site_experience' !== $field['id'] && codela_theme_field_scope( $field['id'] ) === $scope ) { $appearance_fields[] = $field; } }
        }
        $order = [ 'site_font', 'footer_text', 'mobile_dock_enabled', 'product_gallery_thumbnails', 'account_downloads_enabled', 'mobile_footer_hidden' ];
        usort( $appearance_fields, static function( $a, $b ) use ( $order ) {
            $l = array_search( $a['id'], $order, true );
            $r = array_search( $b['id'], $order, true );
            return ( false === $l ? PHP_INT_MAX : $l ) <=> ( false === $r ? PHP_INT_MAX : $r );
        } );
    ?>
      <?php $contact_fields = 'general' === $scope && function_exists( 'codela_public_contact' ) ? codela_theme_contact_fields() : []; ?>
      <?php if ( $appearance_fields || $contact_fields ) : ?>
        <form class="cdl-theme-appearance" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
          <input type="hidden" name="action" value="codela_theme"><input type="hidden" name="operation" value="save">
          <input type="hidden" name="settings_scope" value="<?php echo esc_attr( $scope ); ?>">
          <?php wp_nonce_field( 'codela_theme_save' ); ?>
          <section class="cdl-theme-appearance-panel" aria-label="<?php echo esc_attr( $headings[ $theme_page ] ); ?>">
            <?php if ( $appearance_fields ) : ?><div class="cdl-theme-sections"><div class="cdl-theme-fields"><?php codela_theme_render_fields( $appearance_fields, codela_theme_settings() ); ?></div></div><?php endif; ?>
            <?php if ( $contact_fields ) : ?>
              <div class="cdl-theme-sections"><h4><?php esc_html_e( 'İletişim bilgileri', 'codela-commerce-toolkit' ); ?></h4><div class="cdl-theme-fields"><?php codela_theme_render_fields( $contact_fields, codela_public_contact(), 'codela_public_contact' ); ?></div></div>
            <?php endif; ?>
            <div class="cdl-theme-save-row"><button type="submit" class="codela-btn codela-btn--save">Kaydet</button></div>
          </section>
        </form>
      <?php elseif ( 'appearance' === $scope ) : ?><p class="cdl-theme-notice">Görünüm ayarları yüklenemedi.</p><?php endif; ?>
      <?php if ( $active && 'general' === $scope ) { codela_theme_render_general(); } ?>
    <?php elseif ( 'theme-integrations' === $theme_page ) : ?>
      <?php if ( $active ) : ?>
        <section class="cdl-theme-connections" id="codela-theme-integrations" aria-label="Bağlantılar">
          <?php codela_theme_render_integrations(); ?>
        </section>
      <?php else : ?><p class="cdl-theme-notice">Bağlantıları düzenlemek için önce temayı kullanın.</p><?php endif; ?>
    <?php else :
      $starter_templates = [
        [
          'id' => 'agency', 'name' => 'Ajans',
          'version' => defined( 'CODELA_AGENCY_STARTER_VERSION' ) ? CODELA_AGENCY_STARTER_VERSION : '',
          'description' => 'Ana sayfa, hizmetler, hakkımızda ve iletişim.',
          'preview' => plugins_url( 'admin/assets/images/starter-agency.svg', CODELA_PLUGIN_DIR . 'codela-commerce-toolkit.php' ),
          'features' => [ '4 sayfa', 'Kartlı vitrin', 'Hizmet vitrini', 'Çalışma süreci' ],
          'render' => 'codela_agency_demo_screen',
        ],
        [
          'id' => 'commerce', 'name' => 'E-Ticaret',
          'version' => function_exists( 'codela_theme_demo_manifest' ) ? ( codela_theme_demo_manifest()['version'] ?? '' ) : '',
          'description' => 'Mağaza vitrini, kategoriler ve örnek ürünler.',
          'preview' => plugins_url( 'admin/assets/images/starter-commerce.svg', CODELA_PLUGIN_DIR . 'codela-commerce-toolkit.php' ),
          'features' => [ 'Mağaza sayfaları', '10 örnek ürün', 'Kategoriler' ],
          'render' => 'codela_theme_demo_screen',
        ],
      ];
      $starter_templates = apply_filters( 'codela_theme_starter_templates', $starter_templates );
      $valid_presets = [];
      foreach ( is_array( $starter_templates ) ? $starter_templates : [] as $preset ) {
          if ( ! is_array( $preset ) || empty( $preset['id'] ) || empty( $preset['name'] ) || empty( $preset['preview'] )
              || ! is_string( $preset['render'] ?? null ) || ! function_exists( $preset['render'] ) ) { continue; }
          $valid_presets[] = $preset;
      }
    ?>
      <?php $agency_preview_report = get_option( 'codela_agency_refresh_v4', [] ); ?>
      <section class="cdl-theme-templates" id="codela-theme-demo-details" aria-label="Başlangıç şablonları">
        <div class="cdl-theme-template-grid">
          <?php foreach ( $valid_presets as $preset ) :
              $preset_id = sanitize_html_class( $preset['id'] );
              $preset_state = function_exists( 'codela_theme_preset_activation_state' ) ? codela_theme_preset_activation_state( $preset_id ) : [];
              $preset_installed = ! empty( $preset_state['done'] );
              $preset_active = '' === codela_site_template() && $preset_installed && function_exists( 'codela_theme_preset_is_active' ) && codela_theme_preset_is_active( $preset_id );
          ?>
            <article class="cdl-theme-template-card<?php echo $preset_active ? ' is-active' : ''; ?>" data-template-preset="<?php echo esc_attr( $preset_id ); ?>" data-installed="<?php echo $preset_installed ? '1' : '0'; ?>" data-active="<?php echo $preset_active ? '1' : '0'; ?>">
              <div class="cdl-theme-template-preview">
                <img src="<?php echo esc_url( $preset['preview'] ); ?>" alt="<?php echo esc_attr( $preset['name'] . ' sayfa önizlemesi' ); ?>" loading="lazy" decoding="async" width="760" height="456">
                <span class="cdl-theme-template-status" data-template-state <?php if ( ! $preset_installed ) { echo 'hidden'; } ?>><?php echo esc_html( $preset_active ? 'Kullanımda' : 'Kuruldu' ); ?></span>
              </div>
              <div class="cdl-theme-template-copy">
                <h4><?php echo esc_html( $preset['name'] ); ?></h4>
                <?php if ( ! empty( $preset['version'] ) ) : ?>
                  <p class="description" data-template-version><?php echo esc_html( 'Şablon v' . $preset['version'] ); ?><?php if ( $preset_installed ) { echo esc_html( ' · Kurulu: ' . ( ! empty( $preset_state['installed_version'] ) ? 'v' . $preset_state['installed_version'] : 'Önceki sürüm (kayıt yok)' ) ); } ?></p>
                <?php endif; ?>
                <p><?php echo esc_html( $preset['description'] ?? '' ); ?></p>
                <?php if ( ! empty( $preset['features'] ) && is_array( $preset['features'] ) ) : ?>
                  <div class="cdl-theme-template-features" aria-label="Dahil olanlar">
                    <?php foreach ( array_slice( $preset['features'], 0, 4 ) as $feature ) : ?><span><?php echo esc_html( $feature ); ?></span><?php endforeach; ?>
                  </div>
                <?php endif; ?>
                <div class="cdl-theme-template-action">
                  <a class="cdl-btn-secondary" href="<?php echo esc_url( home_url( '/' ) ); ?>" data-template-visit <?php if ( ! $preset_active ) { echo 'hidden'; } ?>>Siteyi aç</a>
                  <a class="cdl-btn-secondary" href="<?php echo esc_url( function_exists( 'codela_preset_preview_url' ) ? codela_preset_preview_url( $preset_id ) : home_url( '/' ) ); ?>" data-template-preview target="_blank" rel="noopener noreferrer">Önizle</a>
                  <?php if ( 'agency' === $preset_id ) : ?>
                    <button type="button" class="cdl-btn-secondary cdl-theme-preset-refresh" data-agency-refresh <?php if ( ! $preset_installed ) { echo 'hidden'; } ?>>Düzeni yenile</button>
                  <?php endif; ?>
                  <button type="button" class="cdl-btn-secondary cdl-theme-preset-reset" data-preset-reset="<?php echo esc_attr( $preset_id ); ?>">Her şeyi başa döndür</button>
                  <button class="codela-btn" type="button" data-template-choice data-preset="<?php echo esc_attr( $preset_id ); ?>" aria-controls="cdl-theme-install-panel" <?php if ( $preset_active ) { echo 'hidden'; } ?>><?php echo esc_html( $preset_installed ? 'Uygula' : 'İçeriği yükle' ); ?></button>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
          <?php /* Another plugin of this site brings these; there is nothing to install or to reset. */ ?>
          <?php foreach ( codela_site_templates() as $preset_id => $preset ) : ?>
            <article class="cdl-theme-template-card<?php echo $preset['on'] ? ' is-active' : ''; ?>" data-template-preset="<?php echo esc_attr( $preset_id ); ?>" data-installed="1" data-active="<?php echo $preset['on'] ? '1' : '0'; ?>">
              <div class="cdl-theme-template-preview">
                <img src="<?php echo esc_url( $preset['image'] ); ?>" alt="<?php echo esc_attr( $preset['name'] . ' sayfa önizlemesi' ); ?>" loading="lazy" decoding="async" width="760" height="456">
                <span class="cdl-theme-template-status" data-template-state><?php echo esc_html( $preset['on'] ? 'Kullanımda' : 'Kuruldu' ); ?></span>
              </div>
              <div class="cdl-theme-template-copy">
                <h4><?php echo esc_html( $preset['name'] ); ?></h4>
                <p><?php echo esc_html( trim( $preset['text'] . ' ' . $preset['note'] ) ); ?></p>
                <div class="cdl-theme-template-action">
                  <a class="cdl-btn-secondary" href="<?php echo esc_url( home_url( '/' ) ); ?>" data-template-visit <?php if ( ! $preset['on'] ) { echo 'hidden'; } ?>>Siteyi aç</a>
                  <a class="cdl-btn-secondary" href="<?php echo esc_url( $preset['preview'] ); ?>" data-template-preview target="_blank" rel="noopener noreferrer">Önizle</a>
                  <button class="codela-btn" type="button" data-template-choice data-preset="<?php echo esc_attr( $preset_id ); ?>" <?php if ( $preset['on'] ) { echo 'hidden'; } ?>>Uygula</button>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
        <dialog class="cdl-preset-reset-dialog" id="cdl-preset-reset-dialog" aria-labelledby="cdl-preset-reset-title">
          <div class="cdl-preset-reset-inner">
            <h4 id="cdl-preset-reset-title">Şablonu başa döndür</h4>
            <p data-reset-summary>Şablonun kurulum kayıtları kontrol ediliyor.</p>
            <label for="cdl-preset-reset-mode">Sıfırlama türü</label>
            <select id="cdl-preset-reset-mode" data-reset-mode>
              <option value="assignments">Ana sayfa ve menü atamasını kaldır · içerikler kalsın</option>
              <option value="test">Test içeriklerini temizle · yeniden kuruluma hazırla</option>
            </select>
            <p class="cdl-preset-reset-effects" data-reset-effects role="status"></p>
            <ul data-reset-exclusions></ul>
            <p class="cdl-preset-reset-warning">Test temizliği yalnız Codela işaretli örnek kayıtları hedefler. Düzenlenmiş örnek kayıtlar da silinebilir. Gerçek siparişlerle bağlantılı ürünler için işlem engellenir.</p>
            <label for="cdl-preset-reset-confirm">İşlemi onaylamak için <strong>SIFIRLA</strong> yazın</label>
            <input id="cdl-preset-reset-confirm" type="text" data-reset-confirm autocomplete="off" spellcheck="false" placeholder="SIFIRLA">
            <div class="cdl-preset-reset-actions">
              <button type="button" class="cdl-btn-secondary" data-reset-cancel>Vazgeç</button>
              <button type="button" class="codela-btn" data-reset-submit disabled>Sıfırla</button>
            </div>
          </div>
        </dialog>
        <div class="cdl-theme-install-panel" id="cdl-theme-install-panel" data-theme-install-panel hidden>
          <div class="cdl-theme-install-head">
            <h4 data-theme-install-title>İçerik kurulumu</h4>
            <button type="button" class="cdl-theme-install-close" data-theme-install-close aria-label="Kapat">×</button>
          </div>
          <?php foreach ( $valid_presets as $preset ) : ?>
            <div class="cdl-theme-template-installer" data-installer-preset="<?php echo esc_attr( sanitize_html_class( $preset['id'] ) ); ?>" hidden>
              <?php call_user_func( $preset['render'] ); ?>
            </div>
          <?php endforeach; ?>
        </div>
        <p class="cdl-theme-templates-footnote">Kurulum mevcut siparişleri ve ürünleri silmez. İçerikler sonradan düzenlenebilir.</p>
        <?php
          $agency_refresh = get_option( 'codela_agency_refresh_v4', [] );
          $refresh_note = is_array( $agency_refresh )
              && ( ! empty( $agency_refresh['updated'] ) || ! empty( $agency_refresh['preserved'] ) || ! empty( $agency_refresh['skipped'] ) || ! empty( $agency_refresh['preview'] ) )
              ? (string) ( $agency_refresh['message'] ?? '' ) : '';
        ?>
        <p class="cdl-theme-choice-feedback" data-template-feedback role="status" aria-live="polite" <?php if ( '' === $refresh_note ) { echo 'hidden'; } ?>><?php echo esc_html( $refresh_note ); ?></p>
      </section>
    <?php endif; ?>
  </div>
</div>
