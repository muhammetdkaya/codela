<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound

/**
 * CODELA COMMERCE TOOLKIT - GENERAL SETTINGS FRAME
 *
 * Bu dosya eklentinin ana ayarlar panelini ve sol menü (sidebar) yapısını oluşturur.
 * Tüm modüller bu çerçeve içerisinde render edilir.
 */

// Veritabanı ve Durum Ayarları
$gs      = get_option( 'codela_settings', [] );
$debug   = ! empty( $gs['debug'] );
// These flags only show notices after a completed admin action.
$settings_notice_nonce = sanitize_text_field( wp_unslash( $_GET['codela_notice_nonce'] ?? '' ) );
$settings_notice_valid = false;
if ( '' !== $settings_notice_nonce && current_user_can( 'manage_options' ) ) {
    if ( wp_verify_nonce( $settings_notice_nonce, 'codela_settings_notice' ) ) {
        $settings_notice_valid = true;
    }
}
$settings_updated      = $settings_notice_valid ? sanitize_key( wp_unslash( $_GET['settings-updated'] ?? '' ) ) : '';
$updated               = $settings_notice_valid ? sanitize_key( wp_unslash( $_GET['updated'] ?? '' ) ) : '';
$settings_error        = $settings_notice_valid ? sanitize_key( wp_unslash( $_GET['settings-error'] ?? '' ) ) : '';
$log_cleared_notice    = $settings_notice_valid ? sanitize_key( wp_unslash( $_GET['log-cleared'] ?? '' ) ) : '';
$region_changed_notice = $settings_notice_valid ? sanitize_key( wp_unslash( $_GET['region-changed'] ?? '' ) ) : '';
$saved          = $settings_notice_valid && ( '1' === $settings_updated || '1' === $updated );
$error          = $settings_notice_valid && '1' === $settings_error;
$log_cleared    = $settings_notice_valid && '1' === $log_cleared_notice;
$region_changed = $settings_notice_valid && '1' === $region_changed_notice;

// Log Sistemi Bilgileri — sadece debug.log kontrolü
$log_exists = file_exists( WP_CONTENT_DIR . '/debug.log' );

// Sol Menü İçin Aktif Modüllerin Hazırlanması
$registry       = codela_get_module_registry();
$active_modules = get_option( 'codela_active_modules', [] );
$module_tabs    = function_exists( 'codela_get_settings_modules' ) ? codela_get_settings_modules() : [];

// Child modülleri sidebar'dan ayır — parent group altında gösterilir
$child_tabs = []; // parent_slug => [ child_slug => mod, ... ]
foreach ( $module_tabs as $_slug => $_mod ) {
    if ( ! empty( $_mod['parent'] ) ) {
        $p = sanitize_key( $_mod['parent'] );
        $child_tabs[ $p ][ $_slug ] = $_mod;
        unset( $module_tabs[ $_slug ] );
    }
}

foreach ( $child_tabs as $_parent_slug => $_children ) {
    $declared_children = (array) ( $registry[ $_parent_slug ]['children'] ?? [] );
    if ( empty( $declared_children ) ) {
        continue;
    }

    $ordered_children = [];
    foreach ( $declared_children as $_child_slug ) {
        $_child_slug = sanitize_key( (string) $_child_slug );
        if ( isset( $_children[ $_child_slug ] ) ) {
            $ordered_children[ $_child_slug ] = $_children[ $_child_slug ];
        }
    }

    $child_tabs[ $_parent_slug ] = $ordered_children + $_children;
}

if ( ! function_exists( 'codela_clean_module_title' ) ) {
    function codela_clean_module_title( $t ) {
        $t = (string) $t;
        $t = preg_replace( '/\s*\(.*?\)/u', '', $t ) ?? $t;
        $t = preg_replace( '/\s{2,}/u', ' ', $t ) ?? $t;
        return trim( $t );
    }
}

/**
 * Modül ayar ekranında kullanılacak ortak başlık çözümleyici.
 * Tek kaynak: registry + merkezi display meta.
 */
function _wpc_module_settings_title( $slug, $mod ) {
    if ( function_exists( 'codela_get_module_display_meta' ) ) {
        $display = codela_get_module_display_meta( $slug );
        if ( ! empty( $display['title'] ) ) {
            return codela_clean_module_title( (string) $display['title'] );
        }
    }

    if ( ! empty( $mod['settings_name'] ) ) {
        return codela_clean_module_title( (string) $mod['settings_name'] );
    }

    if ( ! empty( $mod['page_title'] ) ) {
        return codela_clean_module_title( (string) $mod['page_title'] );
    }

    if ( ! empty( $mod['name'] ) ) {
        return codela_clean_module_title( (string) $mod['name'] );
    }

    return codela_clean_module_title( (string) $slug );
}

/**
 * Modül ayar ekranında kullanılacak ortak icon çözümleyici.
 * Tek kaynak: registry + merkezi display meta.
 */
function _wpc_module_settings_icon( $slug, $mod ) {
    if ( function_exists( 'codela_get_module_display_meta' ) ) {
        $display = codela_get_module_display_meta( $slug );
        if ( ! empty( $display['icon'] ) ) {
            return (string) $display['icon'];
        }
    }

    if ( ! empty( $mod['settings_icon'] ) ) {
        return (string) $mod['settings_icon'];
    }
    if ( ! empty( $mod['page_icon'] ) ) {
        return (string) $mod['page_icon'];
    }
    if ( ! empty( $mod['icon'] ) ) {
        return (string) $mod['icon'];
    }
    return 'box';
}

// Navigasyon Mantığı
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only tab routing in the admin settings screen does not mutate data.
$current_tab = sanitize_key( (string) wp_unslash( $_GET['tab'] ?? '' ) );
// phpcs:enable WordPress.Security.NonceVerification.Recommended
$legacy_tab_aliases = [
    'efatura'        => 'invoice-pdf',
    'edefter-export' => 'accounting-export',
    'theme-demo'    => 'theme',
    'theme-updates' => 'theme',
];
if ( isset( $legacy_tab_aliases[ $current_tab ] ) ) {
    $current_tab = $legacy_tab_aliases[ $current_tab ];
}
if ( '' === $current_tab ) {
    $current_tab = 'genel';
}
// Keep Storefront entirely out of the settings navigation until it is
// installed locally; inactive installations still retain access to settings.
$storefront_installed = function_exists( 'codela_theme_is_installed' ) && codela_theme_is_installed();
$theme_tabs = $storefront_installed ? [ 'theme-general', 'theme-appearance', 'theme-integrations' ] : [];
if ( 'codela-storefront' === get_template() ) { unset( $module_tabs['store-appearance'] ); }
$valid_tabs = array_merge( [ 'genel', 'security' ], $storefront_installed ? [ 'theme' ] : [], $theme_tabs, array_keys( $module_tabs ) );
// Child tab'ları da geçerli kıl
foreach ( $child_tabs as $_children ) {
    $valid_tabs = array_merge( $valid_tabs, array_keys( $_children ) );
}

if ( ! in_array( $current_tab, $valid_tabs, true ) ) {
    $current_tab = 'genel';
}

function _wpc_settings_tab_url( $tab ) {
    return function_exists( 'codela_suite_admin_url' ) ? codela_suite_admin_url( 'settings', [ 'tab' => $tab ] ) : admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . $tab );
}

$current_region_key = function_exists( 'codela_get_site_region' ) ? (string) codela_get_site_region() : (string) ( $gs['region'] ?? 'global' );
$current_region_preview = function_exists( 'codela_get_region_preview_data' ) ? codela_get_region_preview_data( $current_region_key ) : [];
$current_region_label = (string) ( $current_region_preview['region_label'] ?? strtoupper( $current_region_key ) );
$current_region_code  = (string) ( $current_region_preview['country_code'] ?? strtoupper( $current_region_key ) );
$current_region_value = $current_region_label;
if ( $current_region_code !== '' && strtoupper( $current_region_code ) !== strtoupper( $current_region_label ) ) {
    $current_region_value .= ' (' . $current_region_code . ')';
}
?>


<?php
ob_start();
?>
<div class="cdl-settings-sidebar" data-cdl-menu-section="settings">
            <div class="cdl-settings-sidebar-group">
                <span class="cdl-settings-sidebar-label"><?php esc_html_e( 'System', 'codela-commerce-toolkit' ); ?></span>
                <a href="<?php echo esc_url( _wpc_settings_tab_url( 'genel' ) ); ?>"
                   class="cdl-settings-sidebar-item <?php echo esc_attr( $current_tab === 'genel' ? 'is-active' : '' ); ?>">
                    <span class="cdl-settings-sidebar-icon"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></span>
                    <span class="cdl-settings-sidebar-text"><?php esc_html_e( 'General Settings', 'codela-commerce-toolkit' ); ?></span>
                </a>
                <a href="<?php echo esc_url( _wpc_settings_tab_url( 'security' ) ); ?>"
                   class="cdl-settings-sidebar-item <?php echo esc_attr( $current_tab === 'security' ? 'is-active' : '' ); ?>">
                    <span class="cdl-settings-sidebar-icon"><?php echo wp_kses_post( codela_render_icon( 'lock' ) ); ?></span>
                    <span class="cdl-settings-sidebar-text"><?php esc_html_e( 'Security', 'codela-commerce-toolkit' ); ?></span>
                </a>
            </div>

            <?php if ( $storefront_installed ) : ?>
            <div class="cdl-settings-sidebar-group">
                <div class="cdl-settings-sidebar-group-parent is-open <?php echo esc_attr( in_array( $current_tab, $theme_tabs, true ) ? 'is-child-active' : '' ); ?>" data-group="codela-storefront">
                    <div class="cdl-sidebar-parent-row">
                        <a href="<?php echo esc_url( _wpc_settings_tab_url( 'theme' ) ); ?>" class="cdl-settings-sidebar-item cdl-sidebar-parent <?php echo esc_attr( $current_tab === 'theme' ? 'is-active' : '' ); ?>">
                            <span class="cdl-settings-sidebar-icon"><?php echo wp_kses_post( codela_render_icon( 'layout' ) ); ?></span>
                            <span class="cdl-settings-sidebar-text">Codela Storefront</span>
                        </a>
                    </div>
                    <div class="cdl-sidebar-children">
                        <?php foreach ( [ 'theme-general' => 'Genel', 'theme' => 'Şablonlar', 'theme-appearance' => 'Görünüm', 'theme-integrations' => 'Bağlantılar' ] as $theme_tab => $theme_label ) : ?>
                            <div class="cdl-settings-sidebar-item cdl-sidebar-child <?php echo esc_attr( $current_tab === $theme_tab ? 'is-active' : '' ); ?>">
                                <a class="cdl-sidebar-child-link" href="<?php echo esc_url( _wpc_settings_tab_url( $theme_tab ) ); ?>" <?php if ( $current_tab === $theme_tab ) : ?>aria-current="page"<?php endif; ?>><span class="cdl-settings-sidebar-text"><?php echo esc_html( $theme_label ); ?></span></a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ( ! empty( $module_tabs ) ) : ?>
                <div class="cdl-settings-sidebar-group">
                    <span class="cdl-settings-sidebar-label"><?php esc_html_e( 'Active modules', 'codela-commerce-toolkit' ); ?></span>

                    <?php foreach ( $module_tabs as $slug => $mod ) : ?>
                        <?php
                        $sidebar_title = _wpc_module_settings_title( $slug, $mod );
                        $sidebar_icon  = _wpc_module_settings_icon( $slug, $mod );
                        $has_children  = ! empty( $child_tabs[ $slug ] );
                        $child_active  = false;
                        if ( $has_children ) {
                            foreach ( $child_tabs[ $slug ] as $_cs => $_cm ) {
                                if ( $current_tab === $_cs ) { $child_active = true; break; }
                            }
                        }
                        ?>
                        <?php if ( $has_children ) :
                            $parent_has_settings = function_exists( 'codela_module_view_exists' ) && codela_module_view_exists( $slug, 'settings' );
                            // Group header always opens a page: the parent's shared settings when
                            // it has them, otherwise the first child. Only the group holding the
                            // current page is expanded (no manual toggling).
                            $parent_link         = $parent_has_settings ? $slug : array_key_first( $child_tabs[ $slug ] );
                            $parent_active       = $parent_has_settings && $current_tab === $slug;
                            $group_active        = $child_active || $parent_active;
                        ?>
                            <div class="cdl-settings-sidebar-group-parent <?php echo esc_attr( $group_active ? 'is-child-active is-open' : '' ); ?>" data-group="<?php echo esc_attr( $slug ); ?>">
                                <div class="cdl-sidebar-parent-row">
                                    <a href="<?php echo esc_url( _wpc_settings_tab_url( $parent_link ) ); ?>"
                                       class="cdl-settings-sidebar-item cdl-sidebar-parent <?php echo esc_attr( $parent_active ? 'is-active' : '' ); ?>"
                                       data-has-settings="<?php echo esc_attr( $parent_has_settings ? '1' : '0' ); ?>"
                                       <?php if ( $parent_active ) : ?>aria-current="page"<?php endif; ?>>
                                        <span class="cdl-settings-sidebar-icon"><?php echo wp_kses_post( codela_render_icon( $sidebar_icon ) ); ?></span>
                                        <span class="cdl-settings-sidebar-text"><?php echo esc_html( $sidebar_title ); ?></span>
                                    </a>
                                </div>
                                <div class="cdl-sidebar-children">
                                    <?php foreach ( $child_tabs[ $slug ] as $child_slug => $child_mod ) :
                                        $child_title   = _wpc_module_settings_title( $child_slug, $child_mod );
                                        $region_locked = ! empty( $child_mod['region_locked'] );
                                    ?>
                                    <div class="cdl-settings-sidebar-item cdl-sidebar-child <?php echo esc_attr( $current_tab === $child_slug ? 'is-active' : '' ); ?>">
                                        <a class="cdl-sidebar-child-link" href="<?php echo esc_url( _wpc_settings_tab_url( $child_slug ) ); ?>">
                                        <span class="cdl-settings-sidebar-text"><?php echo esc_html( $child_title ); ?></span>
                                        </a>
                                        <?php 
                                        $is_region_on = true;
                                        if ( $region_locked ) :
                                            $locked_region = strtoupper( (string) $child_mod['region_locked'] );
                                            $cur_region    = function_exists( 'codela_get_site_region' ) ? strtoupper( (string) codela_get_site_region() ) : '';
                                            $is_region_on  = ( $cur_region === $locked_region );
                                        ?>
                                            <span class="cdl-sidebar-region-badge <?php echo esc_attr( $is_region_on ? 'is-on' : 'is-off' ); ?>"
                                                  title="<?php
                                                  /* translators: %s: region code. */
                                                  echo esc_attr( sprintf( __( 'Active when region is %s', 'codela-commerce-toolkit' ), $locked_region ) );
                                                  ?>">
                                                <?php echo esc_html( $locked_region ); ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php else : ?>
                        <a href="<?php echo esc_url( _wpc_settings_tab_url( $slug ) ); ?>"
                           class="cdl-settings-sidebar-item <?php echo esc_attr( $current_tab === $slug ? 'is-active' : '' ); ?>"
                           title="<?php echo esc_attr( $sidebar_title ); ?>">
                             <span class="cdl-settings-sidebar-icon"><?php echo wp_kses_post( codela_render_icon( $sidebar_icon ) ); ?></span>
                            <span class="cdl-settings-sidebar-text"><?php echo esc_html( $sidebar_title ); ?></span>
                        </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ( function_exists( 'codela_render_sidebar_license_footer' ) ) { codela_render_sidebar_license_footer(); } ?>
        </div>
<?php
$codela_sidebar_markup = (string) ob_get_clean();
if ( ! empty( $codela_menu_only ) ) {
    echo $codela_sidebar_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped sidebar markup.
    return;
}
?>
<div class="codela-wrap cdl-settings-wrap" data-view="settings">

    <?php codela_render_management_header( 'settings' ); ?>

    <?php if ( $region_changed ) : ?>
        <div class="cdl-action-panel cdl-mb-4" id="cdl-region-changed-panel">
            <div class="cdl-action-panel__body">
                <div class="cdl-action-panel__icon cdl-action-panel__icon--orange">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2v6h-6"></path><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path></svg>
                </div>
                <div class="cdl-action-panel__text">
                    <strong class="cdl-action-panel__title"><?php esc_html_e( 'Region Updated!', 'codela-commerce-toolkit' ); ?></strong>
                    <span class="cdl-action-panel__desc"><?php esc_html_e( 'Would you like to automatically load the default texts and templates for your newly selected region?', 'codela-commerce-toolkit' ); ?></span>
                </div>
            </div>
            <div class="cdl-action-panel__actions">
                <button type="button" class="codela-preset-action codela-btn" data-mode="overwrite" data-nonce="<?php echo esc_attr( wp_create_nonce( 'codela_preset_preview' ) ); ?>" data-confirm="<?php echo esc_attr( __( 'All missing and existing regional template fields will be COMPLETELY replaced with the new region defaults. Any custom text you have written may be overwritten! Do you want to continue?', 'codela-commerce-toolkit' ) ); ?>">
                    <?php esc_html_e( 'Load Data', 'codela-commerce-toolkit' ); ?>
                </button>
                <button type="button" id="cdl-region-panel-dismiss" aria-label="<?php esc_attr_e( 'Dismiss', 'codela-commerce-toolkit' ); ?>" style="background:none;border:none;cursor:pointer;padding:6px;color:var(--text-2);display:flex;align-items:center;opacity:0.6;transition:opacity 0.15s;">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
        </div>
        <?php codela_enqueue_inline_script( 'codela-inline-script-38ee21ae02', codela_capture_output( static function() { ?>(function(){
            var panel = document.getElementById('cdl-region-changed-panel');
            var btn   = document.getElementById('cdl-region-panel-dismiss');
            if (!panel || !btn) return;
            function dismissPanel() {
                panel.style.transition = 'opacity 0.2s';
                panel.style.opacity = '0';
                setTimeout(function(){ panel.style.display = 'none'; }, 220);
                var url = new URL(window.location.href);
                url.searchParams.delete('region-changed');
                history.replaceState(null, '', url.toString());
            }
            btn.addEventListener('click', dismissPanel);
        })();<?php } )  ); ?>
    <?php elseif ( $error ) : ?>
        <div class="cdl-notice cdl-notice-error cdl-mb-4">
            <strong><?php esc_html_e( 'Error:', 'codela-commerce-toolkit' ); ?></strong>
            <?php esc_html_e( 'Settings could not be saved, please try again.', 'codela-commerce-toolkit' ); ?>
        </div>
    <?php elseif ( $saved ) : ?>
        <?php codela_render_admin_toast(
            __( 'Settings saved', 'codela-commerce-toolkit' ),
            __( 'Changes applied', 'codela-commerce-toolkit' ),
            [ 'clean_params' => [ 'updated', 'settings-updated', 'codela_notice_nonce' ] ]
        ); ?>
        <?php codela_enqueue_inline_script( 'codela-settings-toast-dismiss', codela_capture_output( static function() { ?>(function(){
            var t=document.querySelector('.cdl-toast[data-codela-auto-toast]');
            if(!t)return;
            function close(){t.classList.add('cdl-toast-hide');setTimeout(function(){if(t.parentNode)t.parentNode.removeChild(t);},450);}
            var btn=t.querySelector('.cdl-toast__close');
            if(btn)btn.addEventListener('click',close);
            setTimeout(close,3000);
        })();<?php } )  ); ?>
<?php elseif ( $log_cleared ) : ?>
        <?php codela_render_admin_toast( __( 'Log file cleared.', 'codela-commerce-toolkit' ), __( 'The system log has been cleared.', 'codela-commerce-toolkit' ), [ 'clean_params' => [ 'log-cleared', 'codela_notice_nonce' ] ] ); ?>
    <?php endif; ?>

    <div class="cdl-settings-layout">

        <?php echo $codela_sidebar_markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped sidebar markup. ?>

        <div class="cdl-settings-content">

            <?php if ( $current_tab === 'genel' ) : ?>

                <?php require CODELA_PLUGIN_DIR . 'admin/views/partials/settings-genel.php'; ?>

            <?php elseif ( 'theme' === $current_tab || in_array( $current_tab, $theme_tabs, true ) ) : ?>
                <?php require CODELA_PLUGIN_DIR . 'admin/views/partials/settings-theme.php'; ?>

            <?php elseif ( $current_tab === 'security' ) : ?>

                <?php require CODELA_PLUGIN_DIR . 'admin/views/partials/settings-security.php'; ?>

            <?php else : ?>
                <?php
                // Registry'den base_dir al — child modüller için doğru yolu registry bilir.
                $_mod_meta = function_exists( 'codela_get_module_registry' ) ? ( codela_get_module_registry()[ $current_tab ] ?? [] ) : [];
                $base_dir  = ! empty( $_mod_meta['base_dir'] )
                    ? rtrim( $_mod_meta['base_dir'], '/\\' )
                    : rtrim( CODELA_PLUGIN_DIR . 'modules/' . $current_tab, '/\\' );

                // settings.php her zaman base_dir/views/ altındadır.
                $mod_file = $base_dir . '/views/settings.php';

                if ( file_exists( $mod_file ) ) {
                    // Modülün class-module.php'sini yükle (static method çağrıları için şart).
                    if ( file_exists( $base_dir . '/class-module.php' ) ) {
                        require_once $base_dir . '/class-module.php';
                    } elseif ( file_exists( $base_dir . '/src/Module.php' ) ) {
                        require_once $base_dir . '/src/Module.php';
                    }

                    // What the store owner changes in the store app is told first; the whole form stays one tap away.
                    $in_panel = \Codela\Includes\StoreAppTune::address( $current_tab );
                    if ( '' !== $in_panel ) {
                        ?>
                        <div class="codela-card cdl-in-panel">
                            <div>
                                <h3><?php echo esc_html( codela_get_module_display_meta( $current_tab )['title'] ); ?></h3>
                                <p><?php esc_html_e( 'The everyday settings are in the store app. The full list is below.', 'codela-commerce-toolkit' ); ?></p>
                            </div>
                            <a class="codela-btn codela-btn-primary" href="<?php echo esc_url( $in_panel ); ?>"><?php esc_html_e( 'Open in the store app', 'codela-commerce-toolkit' ); ?></a>
                        </div>
                        <details class="cdl-all-settings" <?php echo $saved || $error ? 'open' : ''; ?>>
                            <summary><?php esc_html_e( 'All settings', 'codela-commerce-toolkit' ); ?></summary>
                        <?php
                    }

                    try {
                        require $mod_file;
                    } catch ( \Throwable $e ) {
                        echo '<div class="codela-card" style="padding:24px;">';
                        echo '<p style="color:var(--cdl-red); font-weight:600; margin:0;">';
                        echo esc_html__( 'An error occurred while loading the settings page.', 'codela-commerce-toolkit' );
                        echo '</p>';
                        if ( defined( 'CODELA_DEBUG' ) && CODELA_DEBUG ) {
                            echo '<pre style="font-size:11px; margin-top:10px; overflow:auto;">' . esc_html( $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() ) . '</pre>';
                        }
                        echo '</div>';
                    }
                    echo '' !== $in_panel ? '</details>' : '';
                } else {
                    ?>
                    <div class="codela-card">
                        <div style="width:64px; height:64px; margin:0 auto 16px auto; background:rgba(255,59,48,0.1); color:var(--cdl-red); border-radius:16px; display:flex; align-items:center; justify-content:center;">
                            <?php echo wp_kses_post( codela_render_icon( 'alert-triangle' ) ); ?>
                        </div>
                        <h3><?php esc_html_e( 'Settings Page Not Found', 'codela-commerce-toolkit' ); ?></h3>
                        <p style="font-size:14px; color:var(--cdl-color-mid); margin:0;"><?php esc_html_e( 'This module does not have a configurable interface.', 'codela-commerce-toolkit' ); ?></p>
                    </div>
                <?php } ?>
            <?php endif; ?>

        </div>
    </div>
</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound ?>



