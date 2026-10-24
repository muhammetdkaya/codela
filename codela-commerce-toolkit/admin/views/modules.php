<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
$codela_registry = codela_get_module_registry();

if ( ! function_exists( 'codela_clean_module_title' ) ) {
    function codela_clean_module_title( $t ) {
        $t = (string) $t;
        $t = preg_replace( '/\s*\(.*?\)/u', '', $t ) ?? $t;
        $t = preg_replace( '/\s{2,}/u', ' ', $t ) ?? $t;
        return trim( $t );
    }
}

if ( ! function_exists( 'codela_module_display_meta' ) ) {
    function codela_module_display_meta( $slug, $mod ) {
        static $cache = [];
        if ( isset( $cache[ $slug ] ) ) return $cache[ $slug ];

        $display = function_exists( 'codela_get_module_display_meta' )
            ? codela_get_module_display_meta( $slug )
            : [ 'title' => '', 'subtitle' => '', 'icon' => '' ];

        $meta = [
            'title'    => (string) ( $display['title']    ?? '' ),
            'subtitle' => (string) ( $display['subtitle'] ?? '' ),
            'icon'     => (string) ( $display['icon']     ?? '' ),
        ];
        if ( $meta['title']    === '' ) $meta['title']    = (string) ( $mod['name'] ?? $slug );
        if ( $meta['subtitle'] === '' && ! empty( $mod['desc'] ) ) $meta['subtitle'] = (string) $mod['desc'];
        if ( $meta['icon']     === '' ) $meta['icon']     = (string) ( $mod['icon'] ?? 'box' );

        $meta['title'] = codela_clean_module_title( $meta['title'] );
        $cache[ $slug ] = $meta;
        return $meta;
    }
}

// ── Module list (parents only) ─────────────────────────────────
if ( ! function_exists( 'codela_visible_child_module_count' ) ) {
    function codela_visible_child_module_count( $mod, $registry ) {
        if ( empty( $mod['group'] ) || empty( $mod['children'] ) ) return 0;

        $count = 0;
        foreach ( (array) $mod['children'] as $child_slug ) {
            $child_slug = sanitize_key( $child_slug );
            if ( ! $child_slug || empty( $registry[ $child_slug ] ) ) continue;
            if ( ! empty( $registry[ $child_slug ]['settings_only'] ) ) continue;
            $count++;
        }
        return $count;
    }
}

$codela_modules = [];
foreach ( $codela_registry as $codela_slug => $codela_module ) {
    $codela_slug = sanitize_key( $codela_slug );
    if ( ! $codela_slug || ! empty( $codela_module['parent'] ) ) continue;

    $codela_is_active = codela_is_module_active( $codela_slug );
    if ( ! empty( $codela_module['group'] ) && ! empty( $codela_module['children'] ) ) {
        foreach ( (array) $codela_module['children'] as $codela_child_slug ) {
            if ( codela_is_module_active( sanitize_key( $codela_child_slug ) ) ) { $codela_is_active = true; break; }
        }
    }
    $codela_modules[] = [
        'slug'        => $codela_slug,
        'mod'         => $codela_module,
        'is_active'   => $codela_is_active,
        'is_dev'      => ! empty( $codela_module['dev_disabled'] ) || ( ( $codela_module['type'] ?? '' ) === 'dev' ),
        'is_err'      => ( function_exists( 'codela_is_module_disabled' ) && codela_is_module_disabled( $codela_slug ) ),
        'child_count' => codela_visible_child_module_count( $codela_module, $codela_registry ),
        'needs_setup' => $codela_is_active && ! empty( $codela_module['group'] ) && ! array_filter( (array) ( $codela_module['children'] ?? [] ), static function( $child_slug ) {
            return codela_is_module_active( sanitize_key( $child_slug ) );
        } ),
    ];
}
usort( $codela_modules, function( $codela_left, $codela_right ) {
    $codela_left_group  = $codela_left['is_err'] ? 2 : ( $codela_left['is_dev'] ? 1 : 0 );
    $codela_right_group = $codela_right['is_err'] ? 2 : ( $codela_right['is_dev'] ? 1 : 0 );
    if ( $codela_left_group !== $codela_right_group ) return $codela_left_group <=> $codela_right_group;
    if ( $codela_left['is_active'] !== $codela_right['is_active'] ) return $codela_left['is_active'] ? -1 : 1;
    if ( $codela_left['child_count'] !== $codela_right['child_count'] ) return $codela_right['child_count'] <=> $codela_left['child_count'];
    return strcmp(
        strtolower( codela_module_display_meta( $codela_left['slug'], $codela_left['mod'] )['title'] ),
        strtolower( codela_module_display_meta( $codela_right['slug'], $codela_right['mod'] )['title'] )
    );
} );

// ── Categories ─────────────────────────────────────────────────
$codela_category_defaults = [
    'genel'     => __( 'General',       'codela-commerce-toolkit' ),
    'muhasebe'  => __( 'Accounting',    'codela-commerce-toolkit' ),
    'kargo'     => __( 'Cargo',         'codela-commerce-toolkit' ),
    'pazarlama' => __( 'Marketing',     'codela-commerce-toolkit' ),
    'satis'     => __( 'Sales',         'codela-commerce-toolkit' ),
    'bildirim'  => __( 'Notifications', 'codela-commerce-toolkit' ),
    'sistem'    => __( 'System',        'codela-commerce-toolkit' ),
    'yardimci'  => __( 'Utilities',     'codela-commerce-toolkit' ),
];
$codela_category_options = get_option( 'codela_module_categories', [] );
$codela_all_categories   = array_merge( $codela_category_defaults, is_array( $codela_category_options ) ? $codela_category_options : [] );

$codela_used_categories = [];
foreach ( $codela_modules as $codela_module_row ) {
    $codela_category_slug = sanitize_key( (string) ( $codela_module_row['mod']['category'] ?? 'genel' ) ) ?: 'genel';
    $codela_used_categories[ $codela_category_slug ] = $codela_all_categories[ $codela_category_slug ] ?? ucfirst( $codela_category_slug );
}
$codela_ordered_categories = [];
foreach ( $codela_all_categories as $codela_category_key => $codela_category_label ) {
    if ( isset( $codela_used_categories[ $codela_category_key ] ) ) $codela_ordered_categories[ $codela_category_key ] = $codela_category_label;
}
foreach ( $codela_used_categories as $codela_category_key => $codela_category_label ) {
    if ( ! isset( $codela_ordered_categories[ $codela_category_key ] ) ) $codela_ordered_categories[ $codela_category_key ] = $codela_category_label;
}

$codela_category_icons = [
    'genel' => 'box', 'muhasebe' => 'receipt', 'kargo' => 'truck',
    'pazarlama' => 'zap', 'satis' => 'cart', 'bildirim' => 'bell',
    'sistem' => 'settings', 'yardimci' => 'flask',
];

// ── Paid-module count per category (for sidebar badge) ─────────
$codela_active_module_count = count( array_filter( $codela_modules, fn( $codela_row ) => $codela_row['is_active'] ) );

// ── Log stats for popup (transient-cached 5 min) ───────────────
$codela_card_stats = function_exists( 'codela_get_module_card_stats' ) ? codela_get_module_card_stats() : [];
if ( empty( $codela_card_stats ) ) {
    global $wpdb;
    $codela_log_table = esc_sql( $wpdb->prefix . 'codela_logs' );
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $codela_log_table ) ) === $codela_log_table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check for plugin-owned stats cache warmup.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        $codela_log_rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT module, COUNT(*) AS total, MAX(created_at) AS last_at FROM {$codela_log_table} WHERE created_at > %s GROUP BY module",
                gmdate( 'Y-m-d H:i:s', strtotime( '-7 days' ) )
            )
        ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Aggregated stats from plugin-owned log table.
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        foreach ( $codela_log_rows as $codela_log_row ) {
            $codela_card_stats[ sanitize_key( $codela_log_row->module ) ] = [ 'total' => (int) $codela_log_row->total, 'last_at' => (string) $codela_log_row->last_at ];
        }
    }
}
?>

<div class="codela-wrap cdl-modules-wrap">

    <div class="cdl-compact-header">
        <div class="cdl-compact-header__left" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
            <?php if ( function_exists( 'codela_render_admin_brand_logo' ) ) { codela_render_admin_brand_logo(); } ?>
        </div>
        <div class="cdl-compact-header__center">
            <div class="codela-primary-nav-wrap">
                <?php if ( function_exists( 'codela_render_primary_admin_nav' ) ) codela_render_primary_admin_nav( 'modules' ); ?>
            </div>
        </div>
        <div class="cdl-compact-header__right">
            <?php if ( function_exists( 'codela_render_header_actions' ) ) { codela_render_header_actions(); } ?>
        </div>
    </div>

    <div class="cdl-settings-layout" data-codela-filter>

        <div class="cdl-settings-sidebar">
            <div class="cdl-settings-sidebar-group">
                <span class="cdl-settings-sidebar-label"><?php esc_html_e( 'Filter', 'codela-commerce-toolkit' ); ?></span>
                <a href="#" class="cdl-settings-sidebar-item is-active" data-filter="all">
                    <span class="cdl-settings-sidebar-icon"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'list' ) : '' ); ?></span>
                    <span class="cdl-settings-sidebar-text"><?php esc_html_e( 'All', 'codela-commerce-toolkit' ); ?></span>
                </a>
                <?php foreach ( $codela_ordered_categories as $codela_category_key => $codela_category_label ) :
                    $codela_category_icon = $codela_category_icons[ $codela_category_key ] ?? 'box';
                ?>
                    <a href="#" class="cdl-settings-sidebar-item" data-filter="cat:<?php echo esc_attr( $codela_category_key ); ?>">
                        <span class="cdl-settings-sidebar-icon"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( $codela_category_icon ) : '' ); ?></span>
                        <span class="cdl-settings-sidebar-text"><?php echo esc_html( $codela_category_label ); ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php if ( function_exists( 'codela_render_sidebar_license_footer' ) ) { codela_render_sidebar_license_footer(); } ?>
        </div>

        <div class="cdl-settings-content cdl-settings-content--modules">
            <div class="codela-modules-grid" data-codela-modules-grid>
                <div class="cdl-module-bulk-panel cdl-quick-card" data-codela-bulk-card>
                    <div class="cdl-qc-head">
                        <span class="cdl-qc-icon" aria-hidden="true"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'zap' ) : '' ); ?></span>
                        <span class="cdl-qc-title"><?php esc_html_e( 'Quick actions', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <p class="cdl-qc-desc"><?php esc_html_e( 'Unavailable, locked, or disabled modules are skipped automatically.', 'codela-commerce-toolkit' ); ?></p>
                    <div class="cdl-qc-actions">
                        <button type="button" class="cdl-qc-btn cdl-qc-btn--enable cdl-module-bulk-btn cdl-module-bulk-btn--enable js-codela-bulk-modules" data-bulk-mode="enable_eligible">
                            <span class="cdl-qc-btn__ico cdl-module-bulk-btn__icon" aria-hidden="true"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'check' ) : '' ); ?></span>
                            <span><?php esc_html_e( 'Enable eligible modules', 'codela-commerce-toolkit' ); ?></span>
                        </button>
                        <button type="button" class="cdl-qc-btn cdl-qc-btn--disable cdl-module-bulk-btn cdl-module-bulk-btn--disable js-codela-bulk-modules" data-bulk-mode="disable_all">
                            <span class="cdl-qc-btn__ico cdl-module-bulk-btn__icon" aria-hidden="true"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'x' ) : '' ); ?></span>
                            <span><?php esc_html_e( 'Disable all modules', 'codela-commerce-toolkit' ); ?></span>
                        </button>
                    </div>
                </div>
                <?php if ( current_user_can( 'manage_options' ) ) :
                    $codela_storefront_theme = wp_get_theme( 'codela-storefront' );
                    $codela_storefront_installed = $codela_storefront_theme->exists();
                    $codela_storefront_active = 'codela-storefront' === get_template();
                ?>
                <div class="codela-module-card cdl-theme-card <?php echo $codela_storefront_active ? 'is-active' : ''; ?>" data-cat="genel">
                    <div class="wmc-icon" aria-hidden="true"><?php echo wp_kses_post( codela_render_icon( 'layout' ) ); ?></div>
                    <div class="wmc-content">
                        <h3>Codela Storefront</h3>
                        <span class="wmc-desc"><?php echo esc_html( $codela_storefront_active ? 'Etkin tema' : ( $codela_storefront_installed ? 'Kurulu · Etkin değil' : 'Tema kurulu değil' ) ); ?><?php if ( $codela_storefront_installed ) { echo ' · ' . esc_html( $codela_storefront_theme->get( 'Version' ) ); } ?></span>
                    </div>
                    <div class="wmc-footer">
                        <a class="cdl-btn-secondary" href="<?php echo esc_url( codela_theme_admin_url() ); ?>"><?php echo esc_html( $codela_storefront_installed ? 'Temayı yönet' : 'Tema kurulumu' ); ?></a>
                    </div>
                </div>
                <?php endif; ?>
            <?php $codela_card_index = 0; foreach ( $codela_modules as $codela_module_row ) :
                $codela_slug         = $codela_module_row['slug'];
                $codela_module       = $codela_module_row['mod'];
                $codela_display_meta = codela_module_display_meta( $codela_slug, $codela_module );
                $codela_module_cat   = sanitize_key( (string) ( $codela_module['category'] ?? 'genel' ) ) ?: 'genel';

                $codela_is_disabled    = function_exists( 'codela_is_module_disabled' ) && codela_is_module_disabled( $codela_slug );
                $codela_is_active      = $codela_module_row['is_active'];
                $codela_needs_setup    = $codela_module_row['needs_setup'];
                $codela_disabled_map   = function_exists( 'codela_get_disabled_modules' ) ? codela_get_disabled_modules() : [];
                $codela_disabled_info  = $codela_disabled_map[ $codela_slug ] ?? null;
                $codela_is_dev_passive = ! empty( $codela_module['dev_disabled'] ) || ( ( $codela_module['type'] ?? '' ) === 'dev' );
                $codela_is_woo         = ! empty( $codela_module['woocommerce'] );
                $codela_is_group       = ! empty( $codela_module['group'] ) && ! empty( $codela_module['children'] );

                // ── Popup JSON ─────────────────────────────────────────
                $codela_stat_slugs = array_merge( [ $codela_slug ], $codela_is_group ? array_map( 'sanitize_key', (array) $codela_module['children'] ) : [] );
                $codela_stat_total = 0;
                $codela_stat_last  = '';
                foreach ( $codela_stat_slugs as $codela_stat_slug ) {
                    if ( ! isset( $codela_card_stats[ $codela_stat_slug ] ) ) continue;
                    $codela_stat_total += $codela_card_stats[ $codela_stat_slug ]['total'];
                    if ( $codela_card_stats[ $codela_stat_slug ]['last_at'] > $codela_stat_last ) $codela_stat_last = $codela_card_stats[ $codela_stat_slug ]['last_at'];
                }

                $codela_popup_children = [];
                if ( $codela_is_group ) {
                    foreach ( (array) $codela_module['children'] as $codela_child_slug ) {
                        $codela_child_slug = sanitize_key( $codela_child_slug );
                        $codela_child_mod  = $codela_registry[ $codela_child_slug ] ?? null;
                        if ( ! $codela_child_mod ) continue;
                        if ( ! empty( $codela_child_mod['settings_only'] ) ) continue;
                        $codela_child_meta = codela_module_display_meta( $codela_child_slug, $codela_child_mod );
                        $codela_popup_children[] = [
                            'slug'     => $codela_child_slug,
                            'title'    => $codela_child_meta['title'],
                            'active'   => codela_is_module_active( $codela_child_slug ),
                            'selected' => \Codela\Core\ModuleRegistry::instance()->is_selected( $codela_child_slug ),
                            'paused'   => ! \Codela\Core\ModuleRegistry::instance()->parent_is_active( $codela_child_slug ),
                            'disabled' => ! \Codela\Core\ModuleRegistry::instance()->can_activate( $codela_child_slug ) || ( function_exists( 'codela_is_module_disabled' ) && codela_is_module_disabled( $codela_child_slug ) ),
                            'page'     => (string) ( $codela_child_mod['page'] ?? '' ),
                            'stat'     => $codela_card_stats[ $codela_child_slug ] ?? null,
                        ];
                    }
                }

                $codela_settings_tab = $codela_slug;
                if ( ! codela_module_view_exists( $codela_slug, 'settings' ) && $codela_is_group ) {
                    $codela_landing = sanitize_key( (string) ( $codela_module['settings_landing'] ?? '' ) );
                    if ( $codela_landing && codela_module_view_exists( $codela_landing, 'settings' ) ) {
                        $codela_settings_tab = $codela_landing;
                    } else {
                        foreach ( (array) $codela_module['children'] as $codela_child_slug ) {
                            if ( codela_module_view_exists( $codela_child_slug, 'settings' ) ) {
                                $codela_settings_tab = sanitize_key( $codela_child_slug );
                                break;
                            }
                        }
                    }
                }
                $codela_settings_url = admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . $codela_settings_tab );
                $codela_has_settings = codela_module_view_exists( $codela_settings_tab, 'settings' );

                $codela_popup_json = wp_json_encode( [
                    'slug'         => $codela_slug,
                    'title'        => $codela_display_meta['title'],
                    'subtitle'     => $codela_display_meta['subtitle'] ?? '',
                    'active'       => $codela_is_active,
                    'is_group'     => $codela_is_group,
                    'has_page'     => $codela_has_settings,
                    'preview_url'  => ( function_exists( 'codela_module_has_preview' ) && codela_module_has_preview( (string) $codela_slug ) ) ? codela_module_preview_url( (string) $codela_slug ) : '',
                    'stat_total'   => $codela_stat_total,
                    'stat_last'    => $codela_stat_last,
                    'children'     => $codela_popup_children,
                    'settings_url' => $codela_settings_url,
                ] );

                $codela_card_class = 'codela-module-card';
                if ( $codela_is_active )                        $codela_card_class .= ' is-active';
                if ( $codela_needs_setup )                      $codela_card_class .= ' is-awaiting-setup';
                if ( $codela_is_disabled )                      $codela_card_class .= ' is-disabled';
                if ( $codela_is_dev_passive ) $codela_card_class .= ' is-soon';
                if ( ! $codela_is_dev_passive ) $codela_card_class .= ' cdl-has-detail';
                $codela_sweep_delay = round( ( $codela_card_index % 8 ) * 0.55, 2 ); // Stagger over window
                $codela_card_index++;
            ?>
            <div class="<?php echo esc_attr( $codela_card_class ); ?>"
                 style="--cdl-delay:<?php echo esc_attr( $codela_sweep_delay ); ?>s"
                 data-slug="<?php echo esc_attr( $codela_slug ); ?>"
                 data-cat="<?php echo esc_attr( $codela_module_cat ); ?>"
                 data-active="<?php echo esc_attr( $codela_is_active ? '1' : '0' ); ?>"
                 data-module-info="<?php echo esc_attr( $codela_popup_json ); ?>">

                <div class="wmc-icon" aria-label="<?php echo esc_attr( $codela_needs_setup ? __( 'Main module on; no sub-modules active', 'codela-commerce-toolkit' ) : ( $codela_is_active ? __( 'Active', 'codela-commerce-toolkit' ) : __( 'Inactive', 'codela-commerce-toolkit' ) ) ); ?>"><?php echo wp_kses_post( codela_render_icon( $codela_display_meta['icon'] ) ); ?></div>

                <div class="wmc-badges">
                    <?php if ( $codela_needs_setup ) : ?>
                        <span class="codela-badge codela-badge-setup"><?php esc_html_e( 'Setup required', 'codela-commerce-toolkit' ); ?></span>
                    <?php endif; ?>
                    <?php if ( $codela_is_disabled ) : ?>
                        <span class="codela-badge codela-badge-error"><?php esc_html_e( 'Error', 'codela-commerce-toolkit' ); ?></span>
                    <?php endif; ?>
                </div>

                <div class="wmc-content">
                    <h3><?php echo esc_html( $codela_display_meta['title'] ); ?></h3>
                    <span class="wmc-desc"><?php echo esc_html( $codela_display_meta['subtitle'] ?? '' ); ?></span>
                    <?php if ( $codela_is_group && count( $codela_popup_children ) > 0 ) : ?>
                        <?php
                        $codela_children_total  = count( $codela_popup_children );
                        $codela_children_active = 0;
                        foreach ( $codela_popup_children as $codela_child_info ) {
                            if ( ! empty( $codela_child_info['active'] ) && empty( $codela_child_info['disabled'] ) ) {
                                $codela_children_active++;
                            }
                        }
                        /* translators: 1: active sub-module count, 2: total sub-module count. */
                        $codela_children_tpl = __( '%1$d/%2$d active', 'codela-commerce-toolkit' );
                        $codela_children_cap = sprintf( $codela_children_tpl, $codela_children_active, $codela_children_total );
                        ?>
                        <div class="fw2b" aria-label="<?php echo esc_attr( $codela_children_cap ); ?>">
                            <span class="fw2b__cap" data-template="<?php echo esc_attr( $codela_children_tpl ); ?>"><?php echo esc_html( $codela_children_cap ); ?></span>
                            <span class="subseg" aria-hidden="true">
                                <?php foreach ( $codela_popup_children as $codela_child_info ) : ?>
                                    <?php
                                    $codela_child_state = 'off';
                                    $codela_child_label = __( 'Inactive', 'codela-commerce-toolkit' );
                                    if ( ! empty( $codela_child_info['active'] ) && empty( $codela_child_info['disabled'] ) ) {
                                        $codela_child_state = 'on';
                                        $codela_child_label = __( 'Active', 'codela-commerce-toolkit' );
                                    }
                                    $codela_child_tip = sprintf(
                                        '%1$s · %2$s',
                                        (string) ( $codela_child_info['title'] ?? '' ),
                                        $codela_child_label
                                    );
                                    ?>
                                    <span data-child-slug="<?php echo esc_attr( $codela_child_info['slug'] ); ?>" class="subseg__seg subseg__seg--<?php echo esc_attr( $codela_child_state ); ?>">
                                        <span class="cdl-tip">
                                            <span class="cdl-tip__dot cdl-tip__dot--<?php echo esc_attr( $codela_child_state ); ?>"></span>
                                            <span class="cdl-tip__text"><?php echo esc_html( $codela_child_tip ); ?></span>
                                        </span>
                                    </span>
                                <?php endforeach; ?>
                            </span>
                        </div>
                    <?php endif; ?>
                    <?php if ( $codela_is_disabled && is_array( $codela_disabled_info ) ) : ?>
                        <div class="wmc-err">
                            <strong><?php esc_html_e( 'Auto-disabled:', 'codela-commerce-toolkit' ); ?></strong>
                            <?php echo esc_html( $codela_disabled_info['error'] ?? __( 'Unknown error', 'codela-commerce-toolkit' ) ); ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="wmc-footer">
                    <div class="wmc-actions">
                        <?php if ( $codela_is_dev_passive ) : ?>
                            <span class="codela-coming-soon"><?php esc_html_e( 'Coming Soon', 'codela-commerce-toolkit' ); ?></span>
                        <?php else : ?>
                                <label class="codela-switch" title="<?php esc_attr_e( 'Toggle', 'codela-commerce-toolkit' ); ?>" data-codela-stop-click>
                                    <input class="codela-module-toggle" type="checkbox" data-slug="<?php echo esc_attr( $codela_slug ); ?>" <?php checked( $codela_is_active ); ?> />
                                    <span class="codela-slider"></span>
                                </label>
                            <?php if ( $codela_has_settings ) : ?>
                                <a href="<?php echo esc_url( $codela_settings_url ); ?>"
                                   class="codela-action-link" data-codela-stop-click><?php esc_html_e( 'Configure', 'codela-commerce-toolkit' ); ?> →</a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

            </div>
            <?php endforeach; ?>
           <?php require CODELA_PLUGIN_DIR . 'admin/views/partials/module-detail-popup.php'; ?>
            </div></div></div></div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>

