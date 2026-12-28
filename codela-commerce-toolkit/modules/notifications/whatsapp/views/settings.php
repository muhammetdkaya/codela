<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$module = function_exists( 'codela_suite' ) ? codela_suite()->get_module( 'whatsapp' ) : null;
$raw    = $module ? $module->get_settings() : [];
$s      = array_merge( [
    'twilio_sid'      => '',
    'twilio_token'    => '',
    'twilio_number'   => '',
    'admin_phone'     => '',
    'quiet_hours_enabled' => 0,
    'quiet_hours_start'   => 22,
    'quiet_hours_end'     => 8,
], is_array( $raw ) ? $raw : [] );

$R = function_exists( 'codela_region_default' ) ? 'codela_region_default' : function( $t ) { return reset( $t ); };
$default_templates = [
    'new_order'         => $R([ 'TR' => "*Yeni Sipariş Alındı!*\nSipariş No: #{order_id}\nMüşteri: {customer_name}\nToplam: {order_total}\nÜrünler: {order_items}", 'en' => "*New Order Received!*\nOrder No: #{order_id}\nCustomer: {customer_name}\nTotal: {order_total}\nItems: {order_items}" ]),
    'status_processing' => $R([ 'TR' => "*Siparişiniz Hazırlanıyor*\nSipariş No: #{order_id}\nSaygılarımızla, {site_name}", 'en' => "*Your Order Is Being Processed*\nOrder No: #{order_id}\nBest regards, {site_name}" ]),
    'status_completed'  => $R([ 'TR' => "*Siparişiniz Tamamlandı!*\nSipariş No: #{order_id}\nTeşekkürler, {customer_name}!", 'en' => "*Your Order Is Complete!*\nOrder No: #{order_id}\nThank you, {customer_name}!" ]),
    'status_shipped'    => $R([ 'TR' => "*Siparişiniz Kargoya Verildi*\nSipariş No: #{order_id}\nSaygılarımızla, {site_name}", 'en' => "*Your Order Has Been Shipped*\nOrder No: #{order_id}\nBest regards, {site_name}" ]),
    'status_pickup'     => $R([ 'TR' => "*Siparişiniz Hazır*\nSipariş No: #{order_id}\nMağazamızdan teslim alabilirsiniz. {site_name}", 'en' => "*Your Order Is Ready*\nOrder No: #{order_id}\nYou can collect it from our store. {site_name}" ]),
    'status_cancelled'  => $R([ 'TR' => "*Sipariş İptal Edildi*\nSipariş No: #{order_id}\nDetaylar için bizimle iletişime geçebilirsiniz.", 'en' => "*Order Cancelled*\nOrder No: #{order_id}\nYou can contact us for details." ]),
    'status_refunded'   => $R([ 'TR' => "*İade Süreci Başlatıldı*\nSipariş No: #{order_id}\nİade süreciniz başlatıldı.", 'en' => "*Refund Process Started*\nOrder No: #{order_id}\nYour refund process has been started." ]),
    'status_on-hold'    => $R([ 'TR' => "*Siparişiniz Beklemede*\nSipariş No: #{order_id}\nÖdeme onayı bekleniyor.", 'en' => "*Your Order Is On Hold*\nOrder No: #{order_id}\nWaiting for payment confirmation." ]),
];
foreach ( $default_templates as $_k => $_v ) {
    if ( empty( $s['templates'][ $_k ] ) ) { $s['templates'][ $_k ] = $_v; }
}
$event_list = [
    'new_order'         => __( 'New Order (Admin)', 'codela-commerce-toolkit' ),
    'status_processing' => __( 'Processing (Customer)', 'codela-commerce-toolkit' ),
    'status_shipped'    => __( 'Shipped (Customer)', 'codela-commerce-toolkit' ),
    'status_pickup'     => __( 'Ready for pickup (Customer)', 'codela-commerce-toolkit' ),
    'status_completed'  => __( 'Completed (Customer)', 'codela-commerce-toolkit' ),
    'status_cancelled'  => __( 'Cancelled (Customer)', 'codela-commerce-toolkit' ),
    'status_refunded'   => __( 'Refunded (Customer)', 'codela-commerce-toolkit' ),
    'status_on-hold'    => __( 'On Hold (Customer)', 'codela-commerce-toolkit' ),
];

$test_nonce = wp_create_nonce( 'codela_whatsapp_test' );
?>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="whatsapp">
    <?php 
    $is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'whatsapp' ) : false;
    wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); 
    ?>

    <div id="cdl-submodule-settings-wrap" data-slug="whatsapp" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button type="button" class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="whatsapp"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'whatsapp' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Twilio WhatsApp Settings', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Log in to the Twilio panel and paste your API credentials here.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-cols-2 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Account SID', 'codela-commerce-toolkit' ); ?></label>
                                <input type="text" name="twilio_sid" value="" placeholder="<?php echo esc_attr( ! empty( $s['twilio_sid'] ) ? __( 'Saved - enter a new value to replace', 'codela-commerce-toolkit' ) : 'AC001122334455...' ); ?>">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Auth Token', 'codela-commerce-toolkit' ); ?></label>
                                <input type="password" name="twilio_token" value="" placeholder="<?php echo esc_attr( ! empty( $s['twilio_token'] ) ? __( 'Saved - enter a new value to replace', 'codela-commerce-toolkit' ) : __( 'Secret token', 'codela-commerce-toolkit' ) ); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-cols-2 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Sender Number (Twilio)', 'codela-commerce-toolkit' ); ?></label>
                                <input type="text" name="twilio_number" value="<?php echo esc_attr( $s['twilio_number'] ); ?>" placeholder="+14155238886">
                                <p class="cdl-hint"><?php esc_html_e( 'Your Twilio Sandbox or verified business number.', 'codela-commerce-toolkit' ); ?></p>
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Admin Phone', 'codela-commerce-toolkit' ); ?></label>
                                <input type="text" name="admin_phone" value="<?php echo esc_attr( $s['admin_phone'] ); ?>" placeholder="+905551234567">
                                <p class="cdl-hint"><?php esc_html_e( 'New order notifications will be sent to this number.', 'codela-commerce-toolkit' ); ?></p>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <div class="codela-card <?php echo esc_attr( empty( $s['quiet_hours_enabled'] ) ? 'cdl-is-off' : '' ); ?>" id="cdl-whatsapp-sending-hours-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'clock' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Sending Hours', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Skip automatic WhatsApp notifications during quiet hours.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="quiet_hours_enabled" value="1" <?php checked( ! empty( $s['quiet_hours_enabled'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col <?php echo esc_attr( empty( $s['quiet_hours_enabled'] ) ? 'cdl-hidden' : '' ); ?>" id="cdl-whatsapp-quiet-hours-row">
                        <div class="cdl-cols-2 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Start Hour', 'codela-commerce-toolkit' ); ?></label>
                                <select name="quiet_hours_start">
                                    <?php for ( $cdl_hour = 0; $cdl_hour < 24; $cdl_hour++ ) : ?>
                                        <option value="<?php echo esc_attr( $cdl_hour ); ?>" <?php selected( (int) $s['quiet_hours_start'], $cdl_hour ); ?>><?php echo esc_html( sprintf( '%02d:00', $cdl_hour ) ); ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'End Hour', 'codela-commerce-toolkit' ); ?></label>
                                <select name="quiet_hours_end">
                                    <?php for ( $cdl_hour = 0; $cdl_hour < 24; $cdl_hour++ ) : ?>
                                        <option value="<?php echo esc_attr( $cdl_hour ); ?>" <?php selected( (int) $s['quiet_hours_end'], $cdl_hour ); ?>><?php echo esc_html( sprintf( '%02d:00', $cdl_hour ) ); ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'send' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Connection Test', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Verify the connection by sending a test message after saving settings.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item">
                        <input type="text" id="cdl-test-phone" placeholder="+90555..." style="flex:1;">
                        <button type="button" id="cdl-test-btn" class="codela-btn"><?php esc_html_e( 'Send Test Message', 'codela-commerce-toolkit' ); ?></button>
                    </div>
                    <div id="cdl-test-result" class="cdl-list-item" hidden></div>
                </div>
            </div>
        </div>

    </div><div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>

<?php codela_enqueue_inline_script( 'codela-inline-script-6249d43f57', codela_capture_output( function() use ( $test_nonce ) { ?>(function(){
    var testBtn    = document.getElementById('cdl-test-btn');
    var testPhone  = document.getElementById('cdl-test-phone');
    var testResult = document.getElementById('cdl-test-result');
    var ajaxUrl    = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
    var testNonce  = <?php echo wp_json_encode( $test_nonce ); ?>;
    var lblTest    = <?php echo wp_json_encode( __( 'Send Test Message', 'codela-commerce-toolkit' ) ); ?>;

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

    var quietToggle = document.querySelector('[name="quiet_hours_enabled"]');
    var quietRow    = document.getElementById('cdl-whatsapp-quiet-hours-row');
    var quietCard   = document.getElementById('cdl-whatsapp-sending-hours-card');
    if ( quietToggle && quietRow ) {
        var syncQuietHours = function(){
            quietRow.classList.toggle('cdl-hidden', ! quietToggle.checked);
            if ( quietCard ) {
                quietCard.classList.toggle('cdl-is-off', ! quietToggle.checked);
            }
        };
        syncQuietHours();
        quietToggle.addEventListener('change', function(){
            syncQuietHours();
        });
    }

    testBtn.addEventListener('click', function(){
        var phone = testPhone.value.trim();
        if ( ! phone ) { testPhone.focus(); return; }

        testBtn.disabled = true;
        testBtn.textContent = <?php echo wp_json_encode( __( 'Sending...', 'codela-commerce-toolkit' ) ); ?>;
        testResult.hidden = true;

        var fd = new FormData();
        fd.append('action', 'codela_whatsapp_test_message');
        fd.append('nonce', testNonce);
        fd.append('phone', phone);

        fetch(ajaxUrl, { method: 'POST', body: fd })
            .then(function(r){ return r.json(); })
            .then(function(j){
                testResult.hidden = false;
                if ( j.success ) {
                    testResult.style.cssText = 'color:#15803d;background:#f0fdf4;border:1px solid #bbf7d0;padding:8px 12px;border-radius:8px;font-size:13px;font-weight:600;';
                } else {
                    testResult.style.cssText = 'color:#b91c1c;background:#fef2f2;border:1px solid #fecaca;padding:8px 12px;border-radius:8px;font-size:13px;font-weight:600;';
                }
                testResult.textContent = j.data;
            })
            .catch(function(){
                testResult.hidden = false;
                testResult.style.cssText = 'color:#b91c1c;background:#fef2f2;border:1px solid #fecaca;padding:8px 12px;border-radius:8px;font-size:13px;font-weight:600;';
                testResult.textContent = <?php echo wp_json_encode( __( 'Connection error occurred.', 'codela-commerce-toolkit' ) ); ?>;
            })
            .finally(function(){
                testBtn.disabled = false;
                testBtn.textContent = lblTest;
            });
    });
})();<?php } )  ); ?>
