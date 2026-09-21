<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Admin view templates use local variables supplied in template scope.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- This view only reads admin redirect flags; saving is handled by nonce-protected admin-post actions.

$raw = codela_b64_unserialize( get_option( 'codela_cargo_settings', null ) );
$region_defaults = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'cargo_tracking' ) : [];
$s = array_merge( [
    'notify_email'      => 1,
    'notify_whatsapp'   => 0,
    'notify_sms'        => 0,
    'auto_status'       => 'shipped',
    'email_subject'     => (string) ( $region_defaults['email_subject'] ?? __( 'Your Order Has Been Shipped - #{order_id}', 'codela-commerce-toolkit' ) ),
    'email_body'        => (string) ( $region_defaults['email_body'] ?? __( "Hello {billing_first_name},\n\nYour order #{order_id} has been shipped.\n\nCarrier: {carrier_name}\nTracking Number: {tracking_no}\nTracking URL: {tracking_url}\n\nBest regards,\n{shop_name}", 'codela-commerce-toolkit' ) ),
    'sms_msg'           => function_exists('codela_region_default') ? codela_region_default([ 'TR' => 'Siparişiniz kargoya verildi. Sipariş: #{order_id} Kargo: {carrier_name} Takip: {tracking_no} - {shop_name}', 'en' => 'Your order #{order_id} has been shipped via {carrier_name}. Tracking: {tracking_no} - {shop_name}' ]) : (string) ( $region_defaults['sms_msg'] ?? '' ),
    'custom_track_urls' => is_array( $region_defaults['carriers'] ?? null ) ? $region_defaults['carriers'] : [],
    'show_in_email'     => 1,
    'preparing_alert_hours' => 24,
    'wa_default_code'   => (string) ( $region_defaults['wa_default_code'] ?? '90' ),
    'wa_default_country'=> (string) ( $region_defaults['wa_default_code'] ?? '90' ),
], is_array( $raw ) ? $raw : [] );
$s = codela_sanitize_settings( $s );
$s['wa_default_code'] = (string) ( $region_defaults['wa_default_code'] ?? ( $s['wa_default_code'] ?? ( $s['wa_default_country'] ?? '90' ) ) );
$s['preparing_alert_hours'] = max( 1, min( 336, absint( $s['preparing_alert_hours'] ?? 24 ) ) );

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'cargo-tracking' ) : false;
$carriers  = Codela\Modules\CargoTracking\Module::carriers();
$builtin_carriers = Codela\Modules\CargoTracking\Module::builtin_carriers_for_current_region();
$custom_carriers  = Codela\Modules\CargoTracking\Module::custom_carriers_from_settings( $s );
$whatsapp_can_use = function_exists( 'codela_can_use_module_tier' ) && codela_can_use_module_tier( 'whatsapp' );

$tokens_wa = [ '{order_id}', '{billing_first_name}', '{carrier_name}', '{tracking_no}', '{tracking_url}', '{shop_name}' ];
?>


<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="cargo-tracking">
    <input type="hidden" name="wa_default_code" value="<?php echo esc_attr( $s['wa_default_code'] ?? '90' ); ?>">
    <?php if ( ! $whatsapp_can_use ) : ?>
        <input type="hidden" name="notify_whatsapp" value="<?php echo esc_attr( empty( $s['notify_whatsapp'] ) ? '0' : '1' ); ?>">
    <?php endif; ?>
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="cargo-tracking" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="cargo-tracking"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <!-- Kart 1: WhatsApp Bildirimi -->
        <div class="codela-card <?php echo esc_attr( ! $whatsapp_can_use || empty( $s['notify_whatsapp'] ) ? 'cdl-is-off' : '' ); ?>"<?php if ( ! $whatsapp_can_use ) : ?> style="opacity:.68;"<?php endif; ?>>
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
                        <input type="checkbox" name="notify_whatsapp" value="1" <?php checked( $whatsapp_can_use && ! empty( $s['notify_whatsapp'] ) ); ?> <?php disabled( ! $whatsapp_can_use ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'WhatsApp Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="whatsapp_msg" rows="7"<?php if ( ! $whatsapp_can_use ) : ?> readonly="readonly"<?php endif; ?>><?php echo esc_textarea( $s['whatsapp_msg'] ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'customer' ) ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Kart 3: SMS Bildirimi -->
        <div class="codela-card <?php echo esc_attr( empty( $s['notify_sms'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'smartphone' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'SMS', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Template', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="notify_sms" value="1" <?php checked( ! empty( $s['notify_sms'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'SMS Message', 'codela-commerce-toolkit' ); ?></label>
                            <textarea name="sms_msg" rows="4"><?php echo esc_textarea( $s['sms_msg'] ); ?></textarea>
                        </div>
                        <div class="cdl-template-recipient">
                            <?php echo wp_kses_post( codela_render_template_audience_badge( 'customer' ) ); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Kart 4: Kargo Firmaları & Sipariş Durumu -->
        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'truck' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Carriers & Order Status', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Settings', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Add Tracking Block to WooCommerce Emails', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Appends carrier and tracking number info to WooCommerce order emails.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="show_in_email" value="1" <?php checked( ! empty( $s['show_in_email'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Order Status When Tracking Number Is Entered', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Moves the order to this status when the tracking number is first entered.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-medium">
                            <select name="auto_status">
                                <option value=""><?php esc_html_e( '— No Change —', 'codela-commerce-toolkit' ); ?></option>
                                <?php foreach ( function_exists( 'codela_get_selectable_wc_order_statuses_safe' ) ? codela_get_selectable_wc_order_statuses_safe() : [] as $k => $l ) :
                                    $clean = ltrim( $k, 'wc-' ); ?>
                                <option value="<?php echo esc_attr( $clean ); ?>" <?php selected( $s['auto_status'], $clean ); ?>><?php echo esc_html( $l ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Preparing alert time', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Shows an alert when an order remains in Preparing after this many hours.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-medium">
                            <input type="number" name="preparing_alert_hours" min="1" max="336" step="1" value="<?php echo esc_attr( (string) $s['preparing_alert_hours'] ); ?>" aria-label="<?php esc_attr_e( 'Hours', 'codela-commerce-toolkit' ); ?>">
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Built-in Carrier Library', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Only carriers for the selected region are shown. Add custom carriers below if needed.', 'codela-commerce-toolkit' ); ?></span>
                        </div>

                        <div class="cdl-flex-col cdl-gap-2 cdl-w-full">
                            <?php foreach ( $builtin_carriers as $slug => $entry ) :
                                $regions = (array) ( $entry['regions'] ?? [] );
                            ?>
                            <div class="cdl-carrier-row cdl-flex cdl-items-center cdl-gap-2">
                                <div class="cdl-flex-col" style="flex:1;">
                                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                        <strong><?php echo esc_html( $entry['label'] ); ?></strong>
                                        <?php foreach ( $regions as $region_code ) : ?>
                                        <span class="cdl-badge cdl-badge-neutral"><?php echo esc_html( strtoupper( $region_code ) ); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                    <code style="margin-top:6px; display:block; white-space:normal; word-break:break-all;"><?php echo esc_html( $entry['track_url'] ); ?></code>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>

                    </div>

                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Custom Carriers', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Add carriers not included in the built-in library. Use {tracking_no} in the tracking URL.', 'codela-commerce-toolkit' ); ?></span>
                        </div>

                        <div id="cdl-carriers-list" class="cdl-flex-col cdl-gap-2 cdl-w-full">
                            <?php foreach ( $custom_carriers as $slug => $entry ) :
                                $c_label = is_array( $entry ) ? ( $entry['label'] ?? '' ) : '';
                                $c_url   = is_array( $entry ) ? ( $entry['track_url'] ?? '' ) : ( is_string( $entry ) ? $entry : '' );
                            ?>
                            <div class="cdl-carrier-row cdl-flex cdl-items-center cdl-gap-2">
                                <input type="text" name="carriers[<?php echo esc_attr( $slug ); ?>][label]" value="<?php echo esc_attr( $c_label ); ?>" placeholder="<?php esc_attr_e( 'Company name', 'codela-commerce-toolkit' ); ?>" class="cdl-carrier-name">
                                <input type="text" name="carriers[<?php echo esc_attr( $slug ); ?>][track_url]" value="<?php echo esc_attr( $c_url ); ?>" placeholder="https://example.com/track?no={tracking_no}" class="cdl-carrier-url cdl-font-mono">
                                <button type="button" class="cdl-btn-danger-light cdl-btn-compact cdl-carrier-remove">&times;</button>
                            </div>
                            <?php endforeach; ?>
                        </div>

                        <button type="button" id="cdl-add-carrier" class="cdl-btn-secondary cdl-w-full">
                            + <?php esc_html_e( 'Add Custom Carrier', 'codela-commerce-toolkit' ); ?>
                        </button>

                    </div>

                </div>
            </div>
        </div>

        <?php echo wp_kses_post( codela_render_template_variables_list( $tokens_wa ) ); ?>

    </div><!-- /#cdl-submodule-settings-wrap -->

    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>

<?php codela_enqueue_inline_script( 'codela-inline-script-312f2dd638', codela_capture_output( static function() { ?>(function(){
    // Delete carrier row
    document.addEventListener('click', function(e){
        if (e.target.classList.contains('cdl-carrier-remove')) {
            e.target.closest('.cdl-carrier-row').remove();
        }
    });

    // Add new carrier
    document.getElementById('cdl-add-carrier')?.addEventListener('click', function(){
        var slug = 'c' + Date.now();
        var list = document.getElementById('cdl-carriers-list');
        var row  = document.createElement('div');
        row.className = 'cdl-carrier-row cdl-flex cdl-items-center cdl-gap-2';
        row.innerHTML =
            '<input type="text" name="carriers[' + slug + '][label]" placeholder="<?php esc_attr_e( 'Company name', 'codela-commerce-toolkit' ); ?>" class="cdl-carrier-name">' +
            '<input type="text" name="carriers[' + slug + '][track_url]" placeholder="https://example.com/track?no={tracking_no}" class="cdl-carrier-url cdl-font-mono">' +
            '<button type="button" class="cdl-btn-danger-light cdl-btn-compact cdl-carrier-remove">&times;</button>';
        list.appendChild(row);
        row.querySelector('input').focus();
    });
})();<?php } )  ); ?>
