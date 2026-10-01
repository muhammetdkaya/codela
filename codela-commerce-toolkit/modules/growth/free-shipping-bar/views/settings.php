<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file included within method scope; variables are not global.

$raw = codela_b64_unserialize( get_option( 'codela_free_shipping_bar_settings', null ) );
$s   = array_merge( [
    'show_product'   => 1,
    'show_cart'      => 1,
    'show_checkout'  => 1,
    'warn_paid'      => 1,
    'msg_progress'   => __( 'Add {remaining} more for free shipping.', 'codela-commerce-toolkit' ),
    'msg_done'       => __( 'Your order ships free.', 'codela-commerce-toolkit' ),
    'msg_warn'       => __( 'You qualify for free shipping — select it below so you are not charged.', 'codela-commerce-toolkit' ),
], is_array( $raw ) ? $raw : [] );

// Current state, read from WooCommerce shipping zones (nothing is set here).
$fsb_zones = [];
if ( class_exists( '\WC_Shipping_Zones' ) && class_exists( '\Codela\Modules\FreeShippingBar\Module' ) ) {
    $fsb_all = [];
    foreach ( \WC_Shipping_Zones::get_zones() as $fsb_data ) {
        $fsb_all[] = [ (string) $fsb_data['zone_name'], new \WC_Shipping_Zone( (int) $fsb_data['id'] ) ];
    }
    $fsb_all[] = [ __( 'Locations not covered by your other zones', 'codela-commerce-toolkit' ), new \WC_Shipping_Zone( 0 ) ];
    foreach ( $fsb_all as [ $fsb_name, $fsb_zone ] ) {
        $fsb_rule = \Codela\Modules\FreeShippingBar\Module::zone_free_shipping( $fsb_zone );
        if ( $fsb_rule ) {
            $fsb_zones[] = [ $fsb_name, (float) $fsb_rule['amount'] ];
        }
    }
}
$fsb_ship    = admin_url( 'admin.php?page=wc-settings&tab=shipping' );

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
                        <h3><?php esc_html_e( 'Free shipping in WooCommerce', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Read from your WooCommerce shipping zones. The bar only shows it; free shipping itself is given by WooCommerce.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body">
                <?php if ( $fsb_zones ) : ?>
                    <ul class="cdl-fsb-zones">
                        <?php foreach ( $fsb_zones as [ $fsb_name, $fsb_amount ] ) : ?>
                        <li><span><?php echo esc_html( $fsb_name ); ?></span><strong><?php
                            /* translators: %s: free shipping minimum order amount. */
                            echo esc_html( sprintf( __( 'Free over %s', 'codela-commerce-toolkit' ), wp_strip_all_tags( wc_price( $fsb_amount ) ) ) );
                        ?></strong></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
        <?php codela_enqueue_inline_style( 'codela-fsb-admin', '.cdl-fsb-zones{margin:0;padding:0;list-style:none;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden}.cdl-fsb-zones li{display:flex;justify-content:space-between;gap:12px;padding:10px 14px;font-size:13px}.cdl-fsb-zones li+li{border-top:1px solid #eef0f3}.cdl-fsb-zones strong{font-weight:600;color:#1f7a35}.cdl-fsb-missing{display:flex;flex-direction:column;align-items:flex-start;gap:6px;padding:14px;border:1px solid #fde68a;border-radius:10px;background:#fffbeb;color:#78350f;font-size:13px}.cdl-fsb-missing .codela-btn{margin-top:6px}' ); ?>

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
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Product page', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Position is set with the other widgets under Conversion Tools › Placement.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch"><input type="checkbox" name="show_product" value="1" <?php checked( ! empty( $s['show_product'] ) ); ?>><span class="codela-slider"></span></label>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info"><strong><?php esc_html_e( 'Cart page', 'codela-commerce-toolkit' ); ?></strong></div>
                        <label class="codela-switch"><input type="checkbox" name="show_cart" value="1" <?php checked( ! empty( $s['show_cart'] ) ); ?>><span class="codela-slider"></span></label>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info"><strong><?php esc_html_e( 'Checkout page', 'codela-commerce-toolkit' ); ?></strong></div>
                        <label class="codela-switch"><input type="checkbox" name="show_checkout" value="1" <?php checked( ! empty( $s['show_checkout'] ) ); ?>><span class="codela-slider"></span></label>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Warn if a paid rate is selected at the threshold', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'When the cart qualifies for free shipping but a paid rate is chosen, the bar turns to a warning so the customer can switch. Nothing is selected or changed automatically.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch"><input type="checkbox" name="warn_paid" value="1" <?php checked( ! empty( $s['warn_paid'] ) ); ?>><span class="codela-slider"></span></label>
                    </div>
                    <div class="cdl-list-item" style="justify-content:flex-start; gap:14px;">
                        <strong style="flex:0 0 175px; font-size:13px; font-weight:600; color:#0f172a; white-space:nowrap;"><?php esc_html_e( 'Below the threshold', 'codela-commerce-toolkit' ); ?></strong>
                        <input type="text" name="msg_progress" value="<?php echo esc_attr( $s['msg_progress'] ); ?>" style="flex:1 1 auto; min-width:0; max-width:460px;">
                    </div>
                    <div class="cdl-list-item" style="justify-content:flex-start; gap:14px;">
                        <strong style="flex:0 0 175px; font-size:13px; font-weight:600; color:#0f172a; white-space:nowrap;"><?php esc_html_e( 'Threshold reached', 'codela-commerce-toolkit' ); ?></strong>
                        <input type="text" name="msg_done" value="<?php echo esc_attr( $s['msg_done'] ); ?>" style="flex:1 1 auto; min-width:0; max-width:460px;">
                    </div>
                    <div class="cdl-list-item" style="justify-content:flex-start; gap:14px;">
                        <strong style="flex:0 0 175px; font-size:13px; font-weight:600; color:#0f172a; white-space:nowrap;"><?php esc_html_e( 'Paid rate warning', 'codela-commerce-toolkit' ); ?></strong>
                        <input type="text" name="msg_warn" value="<?php echo esc_attr( $s['msg_warn'] ); ?>" style="flex:1 1 auto; min-width:0; max-width:460px;">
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
