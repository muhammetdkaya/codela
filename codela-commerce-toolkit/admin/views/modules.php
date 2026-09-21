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
    ];
}
usort( $codela_modules, function( $codela_left, $codela_right ) {
    $codela_left_group  = $codela_left['is_err'] ? 2 : ( $codela_left['is_dev'] ? 1 : 0 );
    $codela_right_group = $codela_right['is_err'] ? 2 : ( $codela_right['is_dev'] ? 1 : 0 );
    if ( $codela_left_group !== $codela_right_group ) return $codela_left_group <=> $codela_right_group;
    if ( $codela_left['child_count'] !== $codela_right['child_count'] ) return $codela_right['child_count'] <=> $codela_left['child_count'];
    if ( $codela_left['is_active'] !== $codela_right['is_active'] ) return $codela_left['is_active'] ? -1 : 1;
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
                <span class="cdl-settings-sidebar-label"><?php esc_html_e( 'FILTER', 'codela-commerce-toolkit' ); ?></span>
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
                        <span class="cdl-qc-title"><?php esc_html_e( 'QUICK ACTIONS', 'codela-commerce-toolkit' ); ?></span>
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
            <?php $codela_card_index = 0; foreach ( $codela_modules as $codela_module_row ) :
                $codela_slug         = $codela_module_row['slug'];
                $codela_module       = $codela_module_row['mod'];
                $codela_display_meta = codela_module_display_meta( $codela_slug, $codela_module );
                $codela_module_cat   = sanitize_key( (string) ( $codela_module['category'] ?? 'genel' ) ) ?: 'genel';

                $codela_required_tier = function_exists( 'codela_required_tier_for_module' )
                    ? codela_required_tier_for_module( $codela_slug )
                    : ( fn() => match( sanitize_key( (string)( $codela_module['type'] ?? '' ) ) ) { 'business' => 'business', 'pro' => 'pro', default => 'starter' } )();

                $codela_fs_is_pro = function_exists( 'codela_is_pro' ) && codela_is_pro();
                $codela_license   = function_exists( 'codela_license' ) ? codela_license() : null;
                $codela_can_use   = match( $codela_required_tier ) {
                    'starter' => true,
                    'pro'     => $codela_fs_is_pro || ( $codela_license && method_exists( $codela_license, 'can' ) && $codela_license->can( $codela_slug ) ),
                    'business'=> $codela_fs_is_pro || ( $codela_license && method_exists( $codela_license, 'can' ) && $codela_license->can( $codela_slug ) ),
                    default   => true,
                };
                $codela_is_locked = ! $codela_can_use;

                $codela_tier_label = match ( $codela_required_tier ) {
                    'business' => __( 'Business', 'codela-commerce-toolkit' ),
                    'pro'      => __( 'Pro', 'codela-commerce-toolkit' ),
                    default    => __( 'Free', 'codela-commerce-toolkit' ),
                };
                $codela_tier_class = match( $codela_required_tier ) { 'business' => 'codela-badge-business', 'pro' => 'codela-badge-pro', default => 'codela-badge-free' };

                $codela_is_disabled    = function_exists( 'codela_is_module_disabled' ) && codela_is_module_disabled( $codela_slug );
                $codela_is_active      = $codela_module_row['is_active'];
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
                        $codela_child_tier = function_exists( 'codela_required_tier_for_module' ) ? codela_required_tier_for_module( $codela_child_slug ) : 'starter';
                        $codela_child_can  = match( $codela_child_tier ) {
                            'starter' => true,
                            'pro', 'business' => $codela_fs_is_pro || ( $codela_license && method_exists( $codela_license, 'can' ) && $codela_license->can( $codela_child_slug ) ),
                            default   => true,
                        };
                        $codela_popup_children[] = [
                            'slug'     => $codela_child_slug,
                            'title'    => $codela_child_meta['title'],
                            'active'   => codela_is_module_active( $codela_child_slug ),
                            'disabled' => function_exists( 'codela_is_module_disabled' ) && codela_is_module_disabled( $codela_child_slug ),
                            'locked'   => ( $codela_child_tier !== 'starter' ) && ! $codela_child_can,
                            'tier'     => $codela_child_tier,
                            'page'     => (string) ( $codela_child_mod['page'] ?? '' ),
                            'stat'     => $codela_card_stats[ $codela_child_slug ] ?? null,
                        ];
                    }
                }

                $codela_popup_json = wp_json_encode( [
                    'slug'         => $codela_slug,
                    'title'        => $codela_display_meta['title'],
                    'subtitle'     => $codela_display_meta['subtitle'] ?? '',
                    'tier'         => $codela_required_tier,
                    'active'       => $codela_is_active,
                    'locked'       => $codela_is_locked,
                    'is_group'     => $codela_is_group,
                    'has_page'     => ! empty( $codela_module['page'] ),
                    'stat_total'   => $codela_stat_total,
                    'stat_last'    => $codela_stat_last,
                    'children'     => $codela_popup_children,
                    'settings_url' => admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . $codela_slug ),
                    'upgrade_url'  => admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings' ),
                ] );

                $codela_card_class = 'codela-module-card';
                if ( $codela_is_active )                        $codela_card_class .= ' is-active';
                if ( $codela_is_disabled )                      $codela_card_class .= ' is-disabled';
                if ( $codela_is_locked || $codela_is_dev_passive ) $codela_card_class .= ' is-soon';
                if ( ! $codela_is_locked && ! $codela_is_dev_passive ) $codela_card_class .= ' cdl-has-detail';
                $codela_sweep_delay = round( ( $codela_card_index % 8 ) * 0.55, 2 ); // Stagger over window
                $codela_card_index++;
            ?>
            <div class="<?php echo esc_attr( $codela_card_class ); ?>"
                 style="--cdl-delay:<?php echo esc_attr( $codela_sweep_delay ); ?>s"
                 data-slug="<?php echo esc_attr( $codela_slug ); ?>"
                 data-cat="<?php echo esc_attr( $codela_module_cat ); ?>"
                 data-active="<?php echo esc_attr( $codela_is_active ? '1' : '0' ); ?>"
                 data-module-info="<?php echo esc_attr( $codela_popup_json ); ?>">

                <div class="wmc-icon"><?php echo wp_kses_post( codela_render_icon( $codela_display_meta['icon'] ) ); ?></div>

                <div class="wmc-badges">
                    <?php if ( $codela_required_tier !== 'starter' ) : ?>
                    <span class="codela-badge <?php echo esc_attr( $codela_tier_class ); ?>"><?php echo esc_html( $codela_tier_label ); ?></span>
                    <?php endif; ?>
                    <?php if ( $codela_is_disabled ) : ?>
                        <span class="codela-badge codela-badge-error"><?php esc_html_e( 'Error', 'codela-commerce-toolkit' ); ?></span>
                    <?php elseif ( $codela_is_active ) : ?>
                        <span class="codela-badge codela-badge-active"><?php esc_html_e( 'Active', 'codela-commerce-toolkit' ); ?></span>
                    <?php else : ?>
                        <span class="codela-badge codela-badge-passive"><?php esc_html_e( 'Inactive', 'codela-commerce-toolkit' ); ?></span>
                    <?php endif; ?>
                </div>

                <div class="wmc-content">
                    <h3><?php echo esc_html( $codela_display_meta['title'] ); ?></h3>
                    <span class="wmc-desc"><?php echo esc_html( $codela_display_meta['subtitle'] ?? '' ); ?></span>
                    <?php if ( $codela_is_group && count( $codela_popup_children ) > 0 ) : ?>
                        <div class="fw2b" aria-label="<?php
                            /* translators: %d: number of sub-modules. */
                            echo esc_attr( sprintf( __( '%d sub-modules', 'codela-commerce-toolkit' ), (int) count( $codela_popup_children ) ) );
                        ?>">
                            <span class="fw2b__cap"><?php
                            /* translators: %d: number of sub-modules. */
                            printf( esc_html__( '%d sub-modules', 'codela-commerce-toolkit' ), (int) count( $codela_popup_children ) );
                            ?></span>
                            <span class="subseg" aria-hidden="true">
                                <?php foreach ( $codela_popup_children as $codela_child_info ) : ?>
                                    <?php
                                    $codela_child_state = 'off';
                                    $codela_child_label = __( 'Inactive', 'codela-commerce-toolkit' );
                                    if ( ! empty( $codela_child_info['locked'] ) ) {
                                        $codela_child_state = 'locked';
                                        $codela_child_label = __( 'Upgrade to unlock', 'codela-commerce-toolkit' );
                                    } elseif ( ! empty( $codela_child_info['active'] ) && empty( $codela_child_info['disabled'] ) ) {
                                        $codela_child_state = 'on';
                                        $codela_child_label = __( 'Active', 'codela-commerce-toolkit' );
                                    }
                                    $codela_child_tip = sprintf(
                                        '%1$s - %2$s',
                                        (string) ( $codela_child_info['title'] ?? '' ),
                                        $codela_child_label
                                    );
                                    ?>
                                    <span class="subseg__seg subseg__seg--<?php echo esc_attr( $codela_child_state ); ?>">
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
                        <?php elseif ( $codela_is_locked ) : ?>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings' ) ); ?>" class="codela-buy-btn" data-codela-stop-click><?php esc_html_e( 'Upgrade', 'codela-commerce-toolkit' ); ?> →</a>
                        <?php else : ?>
                                <label class="codela-switch" title="<?php esc_attr_e( 'Toggle', 'codela-commerce-toolkit' ); ?>" data-codela-stop-click>
                                    <input class="codela-module-toggle" type="checkbox" data-slug="<?php echo esc_attr( $codela_slug ); ?>" <?php checked( $codela_is_active ); ?> />
                                    <span class="codela-slider"></span>
                                </label>
                            <?php if ( ! empty( $codela_module['page'] ) ) : ?>
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . $codela_slug ) ); ?>"
                                   class="codela-action-link" style="color:#0866fe;" data-codela-stop-click><?php esc_html_e( 'Configure', 'codela-commerce-toolkit' ); ?> →</a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <?php if ( $codela_is_woo ) : ?>
                        <span class="codela-cat-badge">🛒 WooCommerce</span>
                    <?php endif; ?>
                </div>

            </div>
            <?php endforeach; ?>
           <?php require CODELA_PLUGIN_DIR . 'admin/views/partials/module-detail-popup.php'; ?>
            </div></div></div></div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
