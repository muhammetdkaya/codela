<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only.

$raw = codela_b64_unserialize( get_option( 'codela_urgency_badge_settings', null ) );
$rd  = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'urgency_badge' ) : [];
$s = array_merge( [
    'stock_enable'    => isset( $rd['stock_enable'] ) ? (int) $rd['stock_enable'] : 1,
    'stock_threshold' => isset( $rd['stock_threshold'] ) ? (int) $rd['stock_threshold'] : 5,
    'stock_msg'       => (string) ( $rd['stock_msg'] ?? __( 'Only {qty} left in stock!', 'codela-commerce-toolkit' ) ),
    'hide_exact'      => isset( $rd['hide_exact'] ) ? (int) $rd['hide_exact'] : 0,
    'timer_enable'    => isset( $rd['timer_enable'] ) ? (int) $rd['timer_enable'] : 0,
    'timer_mode'      => (string) ( $rd['timer_mode'] ?? 'evergreen' ),
    'timer_end'       => (string) ( $rd['timer_end'] ?? '' ),
    'timer_hours'     => isset( $rd['timer_hours'] ) ? (int) $rd['timer_hours'] : 24,
    'timer_msg'       => (string) ( $rd['timer_msg'] ?? __( 'Offer ends in {timer}', 'codela-commerce-toolkit' ) ),
    'disable_mobile'  => 0,
], is_array( $raw ) ? $raw : [] );

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'urgency-badge' ) : false;
$growth_url = function_exists( 'codela_suite_admin_url' )
    ? codela_suite_admin_url( 'settings', [ 'tab' => 'growth' ] )
    : admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=growth' );
?>

<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="urgency-badge">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="urgency-badge" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="urgency-badge"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <!-- Design + placement now live in the Conversion Tools parent module -->
        <div class="cdl-submodule-inactive-banner" style="align-items:flex-start;">
            <span style="flex-shrink:0;"><?php echo wp_kses_post( codela_render_icon( 'zap' ) ); ?></span>
            <div>
                <strong><?php esc_html_e( 'Design & placement are shared', 'codela-commerce-toolkit' ); ?></strong>
                <div><?php esc_html_e( 'The look and product-page position of every conversion widget are chosen once, together.', 'codela-commerce-toolkit' ); ?>
                    <a href="<?php echo esc_url( $growth_url ); ?>"><?php esc_html_e( 'Open Conversion Tools', 'codela-commerce-toolkit' ); ?></a>
                </div>
            </div>
        </div>

        <!-- Card 1: Display -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'alert-triangle' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Display', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Where this widget appears.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Hide on mobile', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Do not show this widget on mobile devices.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="disable_mobile" value="1" <?php checked( ! empty( $s['disable_mobile'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 2: Low-stock scarcity (header toggle collapses body when off) -->
        <div class="codela-card <?php echo esc_attr( empty( $s['stock_enable'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'box' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Low-stock scarcity', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Warns when real stock is low. Requires WooCommerce stock management.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="stock_enable" value="1" <?php checked( ! empty( $s['stock_enable'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Stock threshold', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Show the badge when remaining stock is at or below this number.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="stock_threshold" min="1" max="100" value="<?php echo esc_attr( $s['stock_threshold'] ); ?>">
                        </div>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Scarcity message', 'codela-commerce-toolkit' ); ?></label>
                            <input type="text" name="stock_msg" value="<?php echo esc_attr( $s['stock_msg'] ); ?>">
                        </div>
                        <p class="cdl-hint"><?php esc_html_e( 'Use {qty} for the remaining quantity.', 'codela-commerce-toolkit' ); ?> <code>{qty}</code></p>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Hide exact quantity', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Show a vague phrase instead of the exact number.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="hide_exact" value="1" <?php checked( ! empty( $s['hide_exact'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 3: Campaign countdown (header toggle collapses body when off) -->
        <div class="codela-card <?php echo esc_attr( empty( $s['timer_enable'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'clock' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Campaign countdown', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'A countdown timer to create urgency for a campaign.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="timer_enable" value="1" <?php checked( ! empty( $s['timer_enable'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Countdown type', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Fixed: a shared end date. Evergreen: a per-visitor timer that restarts.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-w-full" style="display:flex; gap:16px; margin-top:8px; flex-wrap:wrap;">
                            <label style="display:inline-flex; align-items:center; gap:6px;">
                                <input type="radio" name="timer_mode" value="fixed" <?php checked( $s['timer_mode'], 'fixed' ); ?> class="cdl-ub-mode">
                                <span><?php esc_html_e( 'Fixed end date', 'codela-commerce-toolkit' ); ?></span>
                            </label>
                            <label style="display:inline-flex; align-items:center; gap:6px;">
                                <input type="radio" name="timer_mode" value="evergreen" <?php checked( $s['timer_mode'], 'evergreen' ); ?> class="cdl-ub-mode">
                                <span><?php esc_html_e( 'Evergreen (per visitor)', 'codela-commerce-toolkit' ); ?></span>
                            </label>
                        </div>
                    </div>
                    <div class="cdl-list-item cdl-ub-fixed-field">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Campaign end', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Date and time the campaign ends (store timezone).', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div style="flex-shrink:0;">
                            <input type="datetime-local" name="timer_end" value="<?php echo esc_attr( $s['timer_end'] ); ?>" style="min-width:210px;">
                        </div>
                    </div>
                    <div class="cdl-list-item cdl-ub-evergreen-field">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Duration (hours)', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'How long the per-visitor countdown runs before restarting.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="timer_hours" min="1" max="8760" value="<?php echo esc_attr( $s['timer_hours'] ); ?>">
                        </div>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Countdown message', 'codela-commerce-toolkit' ); ?></label>
                            <input type="text" name="timer_msg" value="<?php echo esc_attr( $s['timer_msg'] ); ?>">
                        </div>
                        <p class="cdl-hint"><?php esc_html_e( 'Use {timer} for the countdown.', 'codela-commerce-toolkit' ); ?> <code>{timer}</code></p>
                    </div>
                </div>
            </div>
        </div>

    </div><!-- /#cdl-submodule-settings-wrap -->

    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>

<?php codela_enqueue_inline_script( 'codela-urgency-badge-admin', codela_capture_output( static function() { ?>(function(){
    function syncMode(){
        var mode = (document.querySelector('.cdl-ub-mode:checked') || {}).value || 'evergreen';
        var fixed = document.querySelector('.cdl-ub-fixed-field');
        var evg = document.querySelector('.cdl-ub-evergreen-field');
        if (fixed) fixed.style.display = (mode === 'fixed') ? '' : 'none';
        if (evg) evg.style.display = (mode === 'evergreen') ? '' : 'none';
    }
    document.querySelectorAll('.cdl-ub-mode').forEach(function(r){ r.addEventListener('change', syncMode); });
    syncMode();
})();<?php } ) ); ?>
