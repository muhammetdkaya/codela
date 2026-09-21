<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

$raw = codela_b64_unserialize( get_option( 'codela_delay_monitor_settings', null ) );
$s = array_merge( [
    'delay_days'            => 7,
    'check_interval'        => 'daily',
    'auto_note'             => 1,
    'email_enabled'         => 1,
    'email_subject'         => __( 'There may be a delay in your shipment', 'codela-commerce-toolkit' ),
    'email_body'            => __( "Hello {customer_name},\n\nIt has been {delay_days} days since your order #{order_id} was shipped, but our systems show it has not been delivered yet.\n\nShipment Tracking: {tracking_url}\n\nBest regards,\n{shop_name}", 'codela-commerce-toolkit' ),
    'whatsapp_enabled'      => 0,
    'whatsapp_msg'          => __( "Hello {customer_name},\n\nIt has been {delay_days} days since order #{order_id} was shipped. If your package has not arrived yet, please contact us.\n\nTracking: {tracking_url}\n\n{shop_name}", 'codela-commerce-toolkit' ),
    'sms_enabled'           => 0,
    'sms_msg'               => function_exists('codela_region_default') ? codela_region_default([ 'TR' => 'Merhaba {customer_name}, #{order_id} siparişiniz {delay_days} gün önce kargoya verildi. Ulaşmadıysa iletişime geçin. Takip: {tracking_url} - {shop_name}', 'en' => 'Hello {customer_name}, order #{order_id} was shipped {delay_days} days ago. If not delivered, contact us. Tracking: {tracking_url} - {shop_name}' ]) : '',
    'notify_admin_email'    => 0,
    'notify_admin_whatsapp' => 0,
    'notify_admin_sms'      => 0,
    'admin_email'           => get_option( 'admin_email', '' ),
    'admin_email_subject'   => __( 'Shipment Delay Alert: #{order_id}', 'codela-commerce-toolkit' ),
], is_array( $raw ) ? $raw : [] );

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'delay-monitor' ) : false;

$tokens = [ '{order_id}', '{customer_name}', '{delay_days}', '{tracking_url}', '{tracking_code}', '{carrier}', '{shop_name}' ];
?>


<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="delay-monitor">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="delay-monitor" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button type="button" class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="delay-monitor"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'clock' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Delay Rules', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Rule settings', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Delay Threshold (Days)', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'How many days after shipment until considered delayed.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="delay_days" min="1" max="30" value="<?php echo esc_attr( $s['delay_days'] ); ?>">
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Scan Frequency', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'How often delayed orders should be checked.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-medium">
                            <select name="check_interval">
                                <option value="daily" <?php selected( $s['check_interval'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'codela-commerce-toolkit' ); ?></option>
                                <option value="twicedaily" <?php selected( $s['check_interval'], 'twicedaily' ); ?>><?php esc_html_e( 'Twice Daily', 'codela-commerce-toolkit' ); ?></option>
                            </select>
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Order Note', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Automatically adds a note to the order when a delay notification is sent.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="auto_note" value="1" <?php checked( ! empty( $s['auto_note'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Admin Notification (Email)', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Sends an email to the admin when a delay is detected.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="notify_admin_email" value="1" <?php checked( ! empty( $s['notify_admin_email'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Admin Notification (WhatsApp)', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Sends a WhatsApp notification to the admin when a delay is detected.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="notify_admin_whatsapp" value="1" <?php checked( ! empty( $s['notify_admin_whatsapp'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Admin Notification (SMS)', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Sends an SMS notification to the admin when a delay is detected.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="notify_admin_sms" value="1" <?php checked( ! empty( $s['notify_admin_sms'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                </div>
            </div>
        </div>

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
                            <label><?php esc_html_e( 'Subject', 'codela-commerce-toolkit' ); ?></label>
                            <input type="text" name="email_subject" value="<?php echo esc_attr( $s['email_subject'] ); ?>">
                        </div>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="email_body" rows="6"><?php echo esc_textarea( $s['email_body'] ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'customer' ) ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="codela-card <?php echo esc_attr( empty( $s['whatsapp_enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'whatsapp' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'WhatsApp', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Template', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="whatsapp_enabled" value="1" <?php checked( ! empty( $s['whatsapp_enabled'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Message Template', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="whatsapp_msg" rows="5"><?php echo esc_textarea( $s['whatsapp_msg'] ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'customer' ) ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="codela-card <?php echo esc_attr( empty( $s['sms_enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M9 10h.01M15 10h.01"/></svg>
                    </span>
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
                            <label><?php esc_html_e( 'Message Template', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="sms_msg" rows="4"><?php echo esc_textarea( $s['sms_msg'] ?? '' ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'customer' ) ); ?>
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

<?php codela_enqueue_inline_script( 'codela-inline-script-4480fa5948', codela_capture_output( static function() { ?>(function(){
    document.querySelectorAll('.cdl-card-head-toggle input').forEach(function(cb){
        cb.addEventListener('change', function(){
            var card = this.closest('.codela-card');
            var body = card.querySelector(':scope > .codela-card-body');
            if ( this.checked ) {
                card.classList.remove('cdl-is-off');
                if ( body ) body.hidden = false;
            } else {
                card.classList.add('cdl-is-off');
                if ( body ) body.hidden = true;
            }
        });
    });
})();<?php } )  ); ?>
