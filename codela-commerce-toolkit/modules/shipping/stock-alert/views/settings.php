<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$raw = codela_b64_unserialize( get_option( 'codela_stock_alert_settings', null ) );
$s = array_merge( [
    'notify_no_stock'       => 1,
    'notify_low_stock'      => 1,
    'low_stock_threshold'   => 5,
    'cooldown_hours'        => 24,
    'email_enabled'         => 1,
    'email_to'              => get_option( 'admin_email', '' ),
    'email_cc'              => '',
    'email_subject_nostock' => __( '[{shop_name}] Out of Stock: {product_name}', 'codela-commerce-toolkit' ),
    'email_subject_low'     => __( '[{shop_name}] Low Stock: {product_name} ({stock_qty} pcs)', 'codela-commerce-toolkit' ),
    'email_body_nostock'    => __( "Hello,\n\n{product_name} is now out of stock.\n\nView product: {product_url}\n\nBest regards,\n{shop_name}", 'codela-commerce-toolkit' ),
    'email_body_low'        => __( "Hello,\n\nOnly {stock_qty} units of {product_name} remain.\n\nView product: {product_url}\n\nBest regards,\n{shop_name}", 'codela-commerce-toolkit' ),
    'whatsapp_enabled'      => 0,
    'whatsapp_phone'        => '',
    'whatsapp_msg_nostock'  => __( "*Out of Stock!*\n{product_name} is now out of stock.\nSKU: {product_sku}", 'codela-commerce-toolkit' ),
    'whatsapp_msg_low'      => __( "*Critical Stock!*\nOnly {stock_qty} units of {product_name} remain.\nSKU: {product_sku}", 'codela-commerce-toolkit' ),
    'sms_enabled'           => 0,
    'sms_phone'             => '',
    'sms_msg_nostock'       => function_exists('codela_region_default') ? codela_region_default([ 'TR' => 'Stok Bitti: {product_name}. SKU: {product_sku}. Admin: {product_url}', 'en' => 'Out of Stock: {product_name}. SKU: {product_sku}. Admin: {product_url}' ]) : '',
    'sms_msg_low'           => function_exists('codela_region_default') ? codela_region_default([ 'TR' => 'Düşük Stok: {product_name}. Kalan: {stock_qty} adet. SKU: {product_sku}. Admin: {product_url}', 'en' => 'Low Stock Alert: {product_name}. Remaining: {stock_qty} pcs. SKU: {product_sku}. Admin: {product_url}' ]) : '',
], is_array( $raw ) ? $raw : [] );

$is_active   = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'stock-alert' ) : false;
$tokens      = [ '{product_name}', '{product_sku}', '{stock_qty}', '{product_url}', '{shop_name}' ];
$whatsapp_can_use = function_exists( 'codela_can_use_module_tier' ) && codela_can_use_module_tier( 'whatsapp' );
?>


<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="stock-alert">
    <?php if ( ! $whatsapp_can_use ) : ?>
        <input type="hidden" name="whatsapp_enabled" value="<?php echo esc_attr( empty( $s['whatsapp_enabled'] ) ? '0' : '1' ); ?>">
    <?php endif; ?>
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="stock-alert" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="stock-alert"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <!-- Kart 1: Genel Kurallar -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Alert Rules', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Rule settings', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Out of Stock Alert', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Sends a notification when stock drops to zero.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="notify_no_stock" value="1" <?php checked( ! empty( $s['notify_no_stock'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Critical Stock Alert', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Sends a notification when stock drops below the threshold.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="notify_low_stock" value="1" <?php checked( ! empty( $s['notify_low_stock'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Critical Stock Threshold', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'An alert is sent when stock falls below this quantity.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="low_stock_threshold" min="1" value="<?php echo esc_attr( $s['low_stock_threshold'] ); ?>">
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Re-alert Wait Period (hours)', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Notification interval for the same product. Prevents spam.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="cooldown_hours" min="0" value="<?php echo esc_attr( $s['cooldown_hours'] ); ?>">
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <!-- Kart 2: E-posta Bildirimi -->
        <div class="codela-card <?php echo esc_attr( empty( $s['email_enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'mail' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Email', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Template', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="email_enabled" value="1" <?php checked( ! empty( $s['email_enabled'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Out of Stock - Subject', 'codela-commerce-toolkit' ); ?></label>
                            <input type="text" name="email_subject_nostock" value="<?php echo esc_attr( $s['email_subject_nostock'] ); ?>">
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Out of Stock - Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="email_body_nostock" rows="5"><?php echo esc_textarea( $s['email_body_nostock'] ); ?></textarea>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Critical Stock - Subject', 'codela-commerce-toolkit' ); ?></label>
                            <input type="text" name="email_subject_low" value="<?php echo esc_attr( $s['email_subject_low'] ); ?>">
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Critical Stock - Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="email_body_low" rows="5"><?php echo esc_textarea( $s['email_body_low'] ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'admin' ) ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Kart 3: WhatsApp Bildirimi -->
        <div class="codela-card <?php echo esc_attr( ! $whatsapp_can_use || empty( $s['whatsapp_enabled'] ) ? 'cdl-is-off' : '' ); ?>"<?php if ( ! $whatsapp_can_use ) : ?> style="opacity:.68;"<?php endif; ?>>
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'whatsapp' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'WhatsApp', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Template', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <?php if ( ! $whatsapp_can_use ) : ?>
                        <span class="codela-badge codela-badge-free"><?php esc_html_e( 'Free', 'codela-commerce-toolkit' ); ?></span>
                    <?php endif; ?>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="whatsapp_enabled" value="1" <?php checked( $whatsapp_can_use && ! empty( $s['whatsapp_enabled'] ) ); ?> <?php disabled( ! $whatsapp_can_use ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Out of Stock - Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="whatsapp_msg_nostock" rows="4"<?php if ( ! $whatsapp_can_use ) : ?> readonly="readonly"<?php endif; ?>><?php echo esc_textarea( $s['whatsapp_msg_nostock'] ); ?></textarea>
                        </div>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Critical Stock - Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="whatsapp_msg_low" rows="4"<?php if ( ! $whatsapp_can_use ) : ?> readonly="readonly"<?php endif; ?>><?php echo esc_textarea( $s['whatsapp_msg_low'] ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'admin' ) ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- Kart 4: SMS Bildirimi -->
        <div class="codela-card <?php echo esc_attr( empty( $s['sms_enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'smartphone' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'SMS', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Template', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="sms_enabled" value="1" <?php checked( ! empty( $s['sms_enabled'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Out of Stock - Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="sms_msg_nostock" rows="4"><?php echo esc_textarea( $s['sms_msg_nostock'] ?? '' ); ?></textarea>
                        </div>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Critical Stock - Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="sms_msg_low" rows="4"><?php echo esc_textarea( $s['sms_msg_low'] ?? '' ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'admin' ) ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php echo wp_kses_post( codela_render_template_variables_list( $tokens ) ); ?>
    </div><!-- /#cdl-submodule-settings-wrap -->
    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
