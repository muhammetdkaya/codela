<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file included within method scope; variables are not global.

$raw = codela_b64_unserialize( get_option( 'codela_free_shipping_bar_settings', null ) );
$s   = array_merge( [
    'threshold_mode' => 'auto',
    'threshold'      => 0,
    'show_cart'      => 1,
    'show_checkout'  => 1,
    'msg_progress'   => __( 'Add {remaining} more for free shipping.', 'codela-commerce-toolkit' ),
    'msg_done'       => __( 'Your order ships free.', 'codela-commerce-toolkit' ),
], is_array( $raw ) ? $raw : [] );

// Free shipping minimums WooCommerce already has, per shipping zone (read only).
$fsb_zones = [];
if ( class_exists( '\WC_Shipping_Zones' ) ) {
    $fsb_all   = \WC_Shipping_Zones::get_zones();
    $fsb_all[] = [ 'zone_name' => __( 'Locations not covered by your other zones', 'codela-commerce-toolkit' ), 'shipping_methods' => ( new \WC_Shipping_Zone( 0 ) )->get_shipping_methods( true ) ];
    foreach ( $fsb_all as $fsb_zone ) {
        foreach ( (array) ( $fsb_zone['shipping_methods'] ?? [] ) as $fsb_method ) {
            if ( 'free_shipping' === $fsb_method->id && 'yes' === $fsb_method->enabled
                && in_array( $fsb_method->get_option( 'requires' ), [ 'min_amount', 'either' ], true )
                && (float) $fsb_method->get_option( 'min_amount' ) > 0 ) {
                $fsb_zones[] = [ (string) $fsb_zone['zone_name'], (float) $fsb_method->get_option( 'min_amount' ) ];
            }
        }
    }
}

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'free-shipping-bar' ) : false;
?>
<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="free-shipping-bar">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="free-shipping-bar" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'truck' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Free shipping threshold', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'The bar uses the same amount WooCommerce checks before it offers free shipping.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'From WooCommerce shipping zones', 'codela-commerce-toolkit' ); ?></strong>
                            <span>
                            <?php if ( $fsb_zones ) : ?>
                                <?php
                                echo esc_html( implode( ' · ', array_map( static fn( $z ) => $z[0] . ': ' . wp_strip_all_tags( wc_price( $z[1] ) ), $fsb_zones ) ) );
                                ?>
                            <?php else : ?>
                                <?php esc_html_e( 'No Free shipping method with a minimum order amount was found. Add one under WooCommerce › Settings › Shipping, or enter an amount below.', 'codela-commerce-toolkit' ); ?>
                            <?php endif; ?>
                            </span>
                        </div>
                        <input type="radio" name="threshold_mode" value="auto" <?php checked( 'manual' !== $s['threshold_mode'] ); ?>>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Fixed amount', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Also used when a zone has no Free shipping minimum.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-flex cdl-items-center cdl-gap-2">
                            <input type="text" inputmode="decimal" name="threshold" value="<?php echo esc_attr( (float) $s['threshold'] > 0 ? wc_format_localized_price( (string) $s['threshold'] ) : '' ); ?>" style="width:110px; text-align:right;">
                            <input type="radio" name="threshold_mode" value="manual" <?php checked( 'manual', $s['threshold_mode'] ); ?>>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Where and what', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Placeholder: {remaining} amount left.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item">
                        <div class="cdl-list-info"><strong><?php esc_html_e( 'Cart page', 'codela-commerce-toolkit' ); ?></strong></div>
                        <label class="codela-switch"><input type="checkbox" name="show_cart" value="1" <?php checked( ! empty( $s['show_cart'] ) ); ?>><span class="codela-slider"></span></label>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info"><strong><?php esc_html_e( 'Checkout page', 'codela-commerce-toolkit' ); ?></strong></div>
                        <label class="codela-switch"><input type="checkbox" name="show_checkout" value="1" <?php checked( ! empty( $s['show_checkout'] ) ); ?>><span class="codela-slider"></span></label>
                    </div>
                    <div class="cdl-list-item" style="justify-content:flex-start; gap:14px;">
                        <strong style="flex:0 0 175px; font-size:13px; font-weight:600; color:#0f172a; white-space:nowrap;"><?php esc_html_e( 'Below the threshold', 'codela-commerce-toolkit' ); ?></strong>
                        <input type="text" name="msg_progress" value="<?php echo esc_attr( $s['msg_progress'] ); ?>" style="flex:1 1 auto; min-width:0; max-width:460px;">
                    </div>
                    <div class="cdl-list-item" style="justify-content:flex-start; gap:14px;">
                        <strong style="flex:0 0 175px; font-size:13px; font-weight:600; color:#0f172a; white-space:nowrap;"><?php esc_html_e( 'Threshold reached', 'codela-commerce-toolkit' ); ?></strong>
                        <input type="text" name="msg_done" value="<?php echo esc_attr( $s['msg_done'] ); ?>" style="flex:1 1 auto; min-width:0; max-width:460px;">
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
