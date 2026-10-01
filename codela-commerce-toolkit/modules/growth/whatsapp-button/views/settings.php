<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template file included within method scope; variables are not global.

$raw = codela_b64_unserialize( get_option( 'codela_whatsapp_button_settings', null ) );
$s   = array_merge( [
    'phone'         => '',
    'label'         => __( 'Ask on WhatsApp', 'codela-commerce-toolkit' ),
    'msg_product'   => __( 'Hi, I have a question about {product}: {url}', 'codela-commerce-toolkit' ),
    'msg_general'   => __( 'Hi, I have a question.', 'codela-commerce-toolkit' ),
    'show_product'  => 1,
    'show_floating' => 0,
], is_array( $raw ) ? $raw : [] );

$is_active  = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'whatsapp-button' ) : false;
$wa_module  = function_exists( 'codela_module_preview_instance' ) ? codela_module_preview_instance( 'whatsapp-button' ) : null;
$wa_css     = CODELA_PLUGIN_URL . 'modules/growth/whatsapp-button/assets/frontend.css';
?>
<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="whatsapp-button">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="whatsapp-button" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'message' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'WhatsApp number', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'The button opens the customer\'s own WhatsApp with a message to this number. No external service is used and nothing is sent by your store.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Number with country code', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'For example +90 532 123 45 67. The button stays hidden until a number is set.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <input type="tel" name="phone" value="<?php echo esc_attr( '' !== $s['phone'] ? '+' . $s['phone'] : '' ); ?>" placeholder="+90 5xx xxx xx xx" style="width:200px;">
                    </div>
                    <?php if ( '' !== (string) $s['phone'] && $wa_module && method_exists( $wa_module, 'render_markup' ) ) : ?>
                    <div class="cdl-list-item cdl-list-item--col">
                        <link rel="stylesheet" href="<?php echo esc_url( $wa_css ); ?>">
                        <span class="cdl-sub" style="margin-bottom:8px;"><?php esc_html_e( 'On the product page:', 'codela-commerce-toolkit' ); ?></span>
                        <?php echo $wa_module->render_markup( __( 'Linen shirt', 'codela-commerce-toolkit' ), home_url( '/' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_markup(). ?>
                    </div>
                    <?php elseif ( '' === (string) $s['phone'] ) : ?>
                    <div class="cdl-list-item cdl-list-item--col">
                        <div style="padding:12px 14px; border:1px solid #fde68a; border-radius:10px; background:#fffbeb; color:#78350f; font-size:13px;"><?php esc_html_e( 'No number yet, so the button is not shown.', 'codela-commerce-toolkit' ); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Where and what', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Placeholders: {product} product name, {url} product link.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Product page button', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Position is set with the other widgets under Conversion Tools › Placement.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch"><input type="checkbox" name="show_product" value="1" <?php checked( ! empty( $s['show_product'] ) ); ?>><span class="codela-slider"></span></label>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Floating button on every page', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'A round button in the bottom corner; on product pages it uses the product message.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch"><input type="checkbox" name="show_floating" value="1" <?php checked( ! empty( $s['show_floating'] ) ); ?>><span class="codela-slider"></span></label>
                    </div>
                    <div class="cdl-list-item" style="justify-content:flex-start; gap:14px;">
                        <strong style="flex:0 0 175px; font-size:13px; font-weight:600; color:#0f172a; white-space:nowrap;"><?php esc_html_e( 'Button text', 'codela-commerce-toolkit' ); ?></strong>
                        <input type="text" name="label" value="<?php echo esc_attr( $s['label'] ); ?>" style="flex:1 1 auto; min-width:0; max-width:460px;">
                    </div>
                    <div class="cdl-list-item" style="justify-content:flex-start; gap:14px;">
                        <strong style="flex:0 0 175px; font-size:13px; font-weight:600; color:#0f172a; white-space:nowrap;"><?php esc_html_e( 'Product message', 'codela-commerce-toolkit' ); ?></strong>
                        <input type="text" name="msg_product" value="<?php echo esc_attr( $s['msg_product'] ); ?>" style="flex:1 1 auto; min-width:0; max-width:460px;">
                    </div>
                    <div class="cdl-list-item" style="justify-content:flex-start; gap:14px;">
                        <strong style="flex:0 0 175px; font-size:13px; font-weight:600; color:#0f172a; white-space:nowrap;"><?php esc_html_e( 'Other pages message', 'codela-commerce-toolkit' ); ?></strong>
                        <input type="text" name="msg_general" value="<?php echo esc_attr( $s['msg_general'] ); ?>" style="flex:1 1 auto; min-width:0; max-width:460px;">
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
