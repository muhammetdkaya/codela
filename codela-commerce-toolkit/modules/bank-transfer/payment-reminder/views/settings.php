<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

$raw = codela_b64_unserialize( get_option( 'codela_payment_reminder_settings', null ) );
$s   = array_merge( [
    'enabled'          => 0,
    'reminders'        => [
        [ 'hours' => 2,  'label' => __( '2 hours later', 'codela-commerce-toolkit' ) ],
        [ 'hours' => 24, 'label' => __( '1 day later',   'codela-commerce-toolkit' ) ],
        [ 'hours' => 72, 'label' => __( '3 days later',  'codela-commerce-toolkit' ) ],
    ],
    'email_enabled'    => 1,
    'email_subject'    => __( 'Do not forget to complete your order — #{order_id}', 'codela-commerce-toolkit' ),
    'email_body'       => __( "Hello {billing_first_name},\n\nPayment for your order #{order_id} has not been received yet.\n\nComplete your order here:\n{payment_url}\n\nBest regards,\n{shop_name}", 'codela-commerce-toolkit' ),
    'whatsapp_enabled' => 0,
    'sms_msg'          => function_exists('codela_region_default') ? codela_region_default([ 'TR' => 'Merhaba {billing_first_name}, #{order_id} ödemesi bekleniyor. Ödeme: {payment_url} - {shop_name}', 'en' => 'Hello {billing_first_name}, payment for order #{order_id} is pending. Pay here: {payment_url} - {shop_name}' ]) : '',
    'whatsapp_msg'     => __( "Hello {billing_first_name}

Payment for your order #{order_id} is pending.\n\nPayment link: {payment_url}\n\n{shop_name}", 'codela-commerce-toolkit' ),
    'max_reminders'    => 3,
], is_array( $raw ) ? $raw : [] );

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'payment-reminder' ) : false;
$tokens    = [ '{order_id}', '{billing_first_name}', '{order_total}', '{payment_url}', '{shop_name}', '{reminder_label}' ];
?>


<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="payment-reminder">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="payment-reminder" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module Disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash;
            <?php esc_html_e( 'To use this module, enable the toggle in the left menu.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="payment-reminder"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <!-- Hatirlatma Zamanlari -->
        <?php codela_enqueue_inline_style( 'codela-inline-style-20b674b787', codela_capture_output( static function() { ?>#cdl-steps-container{display:flex;flex-direction:column;gap:6px;margin-bottom:12px;}
        .cdl-r-head,.cdl-r-row{display:grid;grid-template-columns:90px 1fr 32px;gap:8px;align-items:center;}
        .cdl-r-head span{font-size:12px;font-weight:600;color:var(--cdl-color-mid);}
        .cdl-r-row input{min-width:0;box-sizing:border-box;}
        .cdl-remove-step{width:32px;height:32px;display:flex;align-items:center;justify-content:center;padding:0;font-size:18px;line-height:1;}<?php } )  ); ?>
        <div class="codela-card <?php echo esc_attr( empty( $s['enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'clock' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Reminder Times', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Sending settings', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body">
                <div class="cdl-r-head">
                    <span><?php esc_html_e( 'Hour', 'codela-commerce-toolkit' ); ?></span>
                    <span><?php esc_html_e( 'Label', 'codela-commerce-toolkit' ); ?></span>
                    <span></span>
                </div>
                <div id="cdl-steps-container">
                    <?php foreach ( $s['reminders'] as $r ) : ?>
                    <div class="cdl-r-row">
                        <input type="number" name="reminder_hours[]" value="<?php echo (int) $r['hours']; ?>" min="1" placeholder="24">
                        <input type="text" name="reminder_labels[]" value="<?php echo esc_attr( $r['label'] ); ?>" placeholder="<?php esc_attr_e( '2 hours later', 'codela-commerce-toolkit' ); ?>">
                        <button type="button" class="cdl-remove-step cdl-btn-danger-light">&times;</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" id="cdl-add-step" class="cdl-btn-secondary">
                    + <?php esc_html_e( 'Add Step', 'codela-commerce-toolkit' ); ?>
                </button>
            </div>
        </div>

        <!-- E-posta Sablonu -->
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
                            <label><?php esc_html_e( 'Content', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="email_body" rows="7"><?php echo esc_textarea( $s['email_body'] ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'customer' ) ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- WhatsApp Sablonu -->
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
                            <label><?php esc_html_e( 'Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="whatsapp_msg" rows="6"><?php echo esc_textarea( $s['whatsapp_msg'] ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'customer' ) ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- SMS Sablonu -->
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
                            <label><?php esc_html_e( 'Message', 'codela-commerce-toolkit' ); ?></label>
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

    </div><!-- /#cdl-submodule-settings-wrap -->

    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>

<?php codela_enqueue_inline_script( 'codela-inline-script-e25b32a146', codela_capture_output( static function() { ?>(function(){
    // Card toggle
    document.querySelectorAll('.cdl-card-head-toggle input').forEach(function(cb){
        cb.addEventListener('change', function(){
            var card = this.closest('.codela-card');
            var body = card.querySelector(':scope > .codela-card-body');
            if(this.checked){ card.classList.remove('cdl-is-off'); if(body) body.hidden=false; }
            else{ card.classList.add('cdl-is-off'); if(body) body.hidden=true; }
        });
    });

    // Add / remove step
    var container = document.getElementById('cdl-steps-container');
    var addBtn    = document.getElementById('cdl-add-step');
    var lblPh     = <?php echo wp_json_encode( __( '2 hours later', 'codela-commerce-toolkit' ) ); ?>;

    addBtn.addEventListener('click', function(e){
        e.stopPropagation();
        var row = document.createElement('div');
        row.className = 'cdl-r-row';
        row.innerHTML =
            '<input type="number" name="reminder_hours[]" min="1" placeholder="24">' +
            '<input type="text" name="reminder_labels[]" placeholder="' + lblPh + '">' +
            '<button type="button" class="cdl-remove-step cdl-btn-danger-light">\u00d7</button>';
        container.appendChild(row);
    });

    container.addEventListener('click', function(e){
        if(e.target.classList.contains('cdl-remove-step')){
            if(container.querySelectorAll('.cdl-r-row').length > 1){
                e.target.closest('.cdl-r-row').remove();
            }
        }
    });
})();<?php } )  ); ?>
