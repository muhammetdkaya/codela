<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$raw = codela_b64_unserialize( get_option( 'codela_eft_notify_settings', null ) );
$s   = array_merge( [
    'enabled'               => 1,
    'allow_upload'          => 1,
    'max_upload_mb'         => 5,
    'auto_order_note'       => 1,
    'auto_status'           => '',
    'allow_resubmit'        => 0,
    'notify_admin_email'    => 1,
    'notify_admin_whatsapp' => 0,
    'notify_admin_sms'      => 0,
    'admin_email_subject'   => __( '[{site_name}] New EFT Notification - Order #{order_id}', 'codela-commerce-toolkit' ),
    'admin_email_body'      => __( "New EFT/Bank transfer notification received for order #{order_id}.\n\nName: {customer_name}\nEmail: {customer_email}\nBank: {bank_name}\nAmount: {amount}\n\nView order:\n{order_admin_url}", 'codela-commerce-toolkit' ),
    'admin_whatsapp_msg'    => __( "New EFT/Bank Transfer!\nOrder: #{order_id}\nCustomer: {customer_name}\nAmount: {amount}\nBank: {bank_name}", 'codela-commerce-toolkit' ),
    'admin_sms_msg'         => __( 'New EFT/Bank Transfer! Order: #{order_id}, Customer: {customer_name}, Amount: {amount}, Bank: {bank_name}', 'codela-commerce-toolkit' ),
], is_array( $raw ) ? $raw : [] );

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'eft-notify' ) : false;
$tokens    = [ '{site_name}', '{order_id}', '{customer_name}', '{customer_email}', '{bank_name}', '{amount}', '{order_url}', '{order_admin_url}' ];
$whatsapp_can_use = function_exists( 'codela_can_use_module_tier' ) && codela_can_use_module_tier( 'whatsapp' );

$wc_statuses           = function_exists( 'codela_get_selectable_wc_order_statuses_safe' ) ? codela_get_selectable_wc_order_statuses_safe() : [];
$blocked_auto_statuses = [ 'completed', 'refunded', 'cancelled', 'failed', 'trash' ];
$current_auto_status   = sanitize_key( $s['auto_status'] ?? '' );
if ( in_array( $current_auto_status, $blocked_auto_statuses, true ) ) {
    $current_auto_status = '';
}
?>


<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="eft-notify">
    <?php if ( ! $whatsapp_can_use ) : ?>
        <input type="hidden" name="notify_admin_whatsapp" value="<?php echo esc_attr( empty( $s['notify_admin_whatsapp'] ) ? '0' : '1' ); ?>">
    <?php endif; ?>
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="eft-notify" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module Disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash;
            <?php esc_html_e( 'To use this module, enable the toggle in the left menu.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="eft-notify"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Form & Automation', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Settings', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Receipt Upload', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Allow the customer to upload their payment receipt via the form.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="allow_upload" value="1" <?php checked( ! empty( $s['allow_upload'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Allow Re-submission', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'When disabled, a second notification for the same order is blocked.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="allow_resubmit" value="1" <?php checked( ! empty( $s['allow_resubmit'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Save to Order Note', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Automatically adds a note to the order edit screen when a notification is received.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="auto_order_note" value="1" <?php checked( ! empty( $s['auto_order_note'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Maximum Receipt Size (MB)', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Largest receipt file size accepted by the form.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="max_upload_mb" min="1" max="20" step="1" value="<?php echo esc_attr( absint( $s['max_upload_mb'] ?? 5 ) ?: 5 ); ?>">
                        </div>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Order Status After Verification', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'This status is applied only after an admin or automation verifies the EFT notification. Completed/refund/cancel states are intentionally excluded.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <select name="auto_status" class="cdl-field-medium">
                                <option value="" <?php selected( $current_auto_status, '' ); ?>><?php esc_html_e( '- No Change -', 'codela-commerce-toolkit' ); ?></option>
                                <?php foreach ( $wc_statuses as $status_key => $status_label ) :
                                    $slug = str_replace( 'wc-', '', $status_key );
                                    if ( in_array( $slug, $blocked_auto_statuses, true ) ) {
                                        continue;
                                    }
                                ?>
                                <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $current_auto_status, $slug ); ?>>
                                    <?php echo esc_html( $status_label ); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="codela-card <?php echo esc_attr( empty( $s['notify_admin_email'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'mail' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Email', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Template', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="notify_admin_email" value="1" <?php checked( ! empty( $s['notify_admin_email'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Subject', 'codela-commerce-toolkit' ); ?></label>
                            <input type="text" name="admin_email_subject" value="<?php echo esc_attr( $s['admin_email_subject'] ); ?>">
                        </div>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="admin_email_body" rows="7"><?php echo esc_textarea( $s['admin_email_body'] ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'admin' ) ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="codela-card <?php echo esc_attr( ! $whatsapp_can_use || empty( $s['notify_admin_whatsapp'] ) ? 'cdl-is-off' : '' ); ?>"<?php if ( ! $whatsapp_can_use ) : ?> style="opacity:.68;"<?php endif; ?>>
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
                        <input type="checkbox" name="notify_admin_whatsapp" value="1" <?php checked( $whatsapp_can_use && ! empty( $s['notify_admin_whatsapp'] ) ); ?> <?php disabled( ! $whatsapp_can_use ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="admin_whatsapp_msg" rows="5"<?php if ( ! $whatsapp_can_use ) : ?> readonly="readonly"<?php endif; ?>><?php echo esc_textarea( $s['admin_whatsapp_msg'] ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'admin' ) ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="codela-card <?php echo esc_attr( empty( $s['notify_admin_sms'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'smartphone' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'SMS', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Template', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="notify_admin_sms" value="1" <?php checked( ! empty( $s['notify_admin_sms'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="admin_sms_msg" rows="4"><?php echo esc_textarea( $s['admin_sms_msg'] ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'admin' ) ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php echo wp_kses_post( codela_render_template_variables_list( $tokens ) ); ?>

    </div>

    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
