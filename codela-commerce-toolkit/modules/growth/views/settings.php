<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global.

$ct        = codela_conversion_tools_settings();
$placement = (array) $ct['placement'];
$design_url = add_query_arg( [ 'page' => 'codela-commerce-toolkit', 'view' => 'settings' ], admin_url( 'admin.php' ) ) . '#cdl-storefront-design';

$widget_labels = [
    'live-visitor'  => __( 'Live visitor', 'codela-commerce-toolkit' ),
    'urgency-badge' => __( 'Urgency + countdown', 'codela-commerce-toolkit' ),
    'delivery-eta'  => __( 'Delivery estimate', 'codela-commerce-toolkit' ),
    'trust-badges'  => __( 'Trust badges', 'codela-commerce-toolkit' ),
];

$anchors = codela_conversion_tools_anchors();
$widgets = codela_conversion_tools_widgets();
?>

<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="growth">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div class="cdl-flex-col cdl-gap-4">

        <!-- Theme fit lives in the shared storefront design (General settings). -->
        <div class="codela-card">
            <div class="cdl-list-group">
                <a class="cdl-list-item" href="<?php echo esc_url( $design_url ); ?>" style="text-decoration:none;">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Theme fit', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'Corners and font are shared by all storefront components. Manage them in General settings.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <div class="cdl-current-region-display">
                        <span><?php echo esc_html( 'manual' === codela_storefront_design()['fit'] ? __( 'Manual', 'codela-commerce-toolkit' ) : __( 'Automatic', 'codela-commerce-toolkit' ) ); ?></span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                    </div>
                </a>
            </div>
        </div>

        <!-- Card 2: Placement -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'map-pin' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Placement', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Choose where each widget sits on the product page.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <?php foreach ( $widgets as $wslug ) : ?>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php echo esc_html( $widget_labels[ $wslug ] ?? $wslug ); ?></strong>
                        </div>
                        <div class="cdl-field-narrow">
                            <select name="placement[<?php echo esc_attr( $wslug ); ?>]" class="cdl-ct-place" data-mv="<?php echo esc_attr( $wslug ); ?>">
                                <?php foreach ( $anchors as $akey => $ameta ) : ?>
                                <option value="<?php echo esc_attr( $akey ); ?>" <?php selected( $placement[ $wslug ] ?? '', $akey ); ?>><?php echo esc_html( $ameta['label'] ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

    </div>

    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>

