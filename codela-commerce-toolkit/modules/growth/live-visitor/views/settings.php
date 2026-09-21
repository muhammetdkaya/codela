<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

$raw = codela_b64_unserialize( get_option( 'codela_live_visitor_settings', null ) );
$region_defaults = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'live_visitor' ) : [];
$s = array_merge( [
    'counter_text'   => (string) ( $region_defaults['counter_text'] ?? __( '{n} active viewer(s) on this product', 'codela-commerce-toolkit' ) ),
    'min_display'    => 2,
    'disable_mobile' => 0,
], is_array( $raw ) ? $raw : [] );

$growth_url = function_exists( 'codela_suite_admin_url' )
    ? codela_suite_admin_url( 'settings', [ 'tab' => 'growth' ] )
    : admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=growth' );
?>


<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="live-visitor">
    <?php
    $is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'live-visitor' ) : false;
    wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field();
    ?>

    <div id="cdl-submodule-settings-wrap" data-slug="live-visitor" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="live-visitor"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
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

        <!-- Kart 2: Sayaç Ayarları -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Counter Settings', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Configure the text and threshold values for the real-time visitor counter.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Counter Text', 'codela-commerce-toolkit' ); ?></label>
                            <input type="text" name="counter_text" value="<?php echo esc_attr( $s['counter_text'] ); ?>">
                        </div>
                        <p class="cdl-hint"><?php esc_html_e( 'Use {n} for the visitor count.', 'codela-commerce-toolkit' ); ?> <code>{n}</code></p>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Minimum Display Threshold', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'The counter is hidden if the real visitor count falls below this value.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="min_display" min="1" max="20" value="<?php echo esc_attr( $s['min_display'] ); ?>">
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Mobilde Gizle', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Does not show the counter on mobile devices.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="disable_mobile" value="1" <?php checked( ! empty( $s['disable_mobile'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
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
