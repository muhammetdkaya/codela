<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

$raw = codela_b64_unserialize( get_option( 'codela_cart_recovery_settings', null ) );
$s = array_merge( [
    'enabled'          => 1,
    'delay_minutes'    => 60,
    'cooldown_hours'   => 24,
    'max_sends'        => 2,
    'require_explicit_optin' => 1,
    'email_enabled'    => 1,
    'email_subject'    => __( 'Your cart is waiting for you! 🛒', 'codela-commerce-toolkit' ),
    'email_body'       => __( "Hello {first_name},\n\nWe noticed that you left before completing your cart. You can safely continue where you left off using the link below:\n\n{recovery_link}\n\nThank you,\n{shop_name}", 'codela-commerce-toolkit' ),
    'whatsapp_enabled' => 0,
    'sms_msg'          => function_exists('codela_region_default') ? codela_region_default([ 'TR' => 'Merhaba {first_name}, sepetinizde ürünler var. Tamamlayın: {recovery_link} - {shop_name}', 'en' => 'Hello {first_name}, you left items in your cart. Complete your order: {recovery_link} - {shop_name}' ]) : '',
    'whatsapp_msg'     => __( "Hello {first_name},\n\nYou left items in your cart. Click below to complete your order:\n{recovery_link}\n\n{shop_name}", 'codela-commerce-toolkit' ),
    'retention_days'   => 30,
    'unconsented_retention_minutes' => 120,
    'coupon_segments'  => [
        [
            'min_amount'     => 0,
            'max_amount'     => 0,
            'coupon_enabled' => 0,
            'coupon_type'    => 'percent',
            'coupon_value'   => 10,
            'expiry_hours'   => 48,
        ],
    ],
], is_array( $raw ) ? $raw : [] );

$is_active   = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'cart-recovery' ) : false;

// WooCommerce 11.0 ships its own abandoned cart recovery email behind a feature
// flag. When it is enabled and Codela is configured to send, Codela pauses it
// to avoid duplicate reminders; when Codela has no active channel, WooCommerce
// stays in charge so abandoned carts are never left without any reminder.
$cart_recovery_module = function_exists( 'codela_suite' ) ? codela_suite()->get_module( 'cart-recovery' ) : null;
$wc_native_recovery_enabled = $cart_recovery_module
    && method_exists( $cart_recovery_module, 'wc_native_cart_recovery_active' )
    && $cart_recovery_module->wc_native_cart_recovery_active();
$codela_will_handle = ! empty( $s['enabled'] )
    && ( ! empty( $s['email_enabled'] ) || ! empty( $s['whatsapp_enabled'] ) || ! empty( $s['sms_enabled'] ) );
$tokens      = [ '{first_name}', '{last_name}', '{recovery_link}', '{coupon_code}', '{unsubscribe_url}', '{shop_name}' ];
$coupon_segments = is_array( $s['coupon_segments'] ?? null ) ? $s['coupon_segments'] : [];

?>

<?php codela_enqueue_inline_style( 'codela-inline-style-525ae1690b', codela_capture_output( static function() { ?>#cdl-submodule-settings-wrap[data-slug="cart-recovery"] .cdl-coupon-segment-title {
        flex: 1;
    }
    #cdl-submodule-settings-wrap[data-slug="cart-recovery"] .cdl-coupon-segment-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-left: auto;
    }
    #cdl-submodule-settings-wrap[data-slug="cart-recovery"] .cdl-coupon-segment-actions .cdl-bank-switch {
        transform-origin: right center;
    }
    #cdl-submodule-settings-wrap[data-slug="cart-recovery"] .cdl-coupon-delete-btn {
        width: 32px;
        height: 32px;
        padding: 0;
        border: 1px solid rgba(239, 68, 68, 0.18);
        border-radius: 8px;
        background: rgba(239, 68, 68, 0.07);
        color: #dc2626;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        transition: all 0.2s ease;
    }
    #cdl-submodule-settings-wrap[data-slug="cart-recovery"] .cdl-coupon-delete-btn:hover {
        background: #dc2626;
        border-color: #dc2626;
        color: #ffffff;
    }
    #cdl-submodule-settings-wrap[data-slug="cart-recovery"] .cdl-coupon-delete-btn .codela-icon {
        width: 15px;
        height: 15px;
    }<?php } )  ); ?>


<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="cart-recovery">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="cart-recovery" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="cart-recovery"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <?php if ( $wc_native_recovery_enabled && $codela_will_handle ) : ?>
        <div class="cdl-notice cdl-notice-ok">
            <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'shield' ) ); ?></span>
            <div>
                <strong><?php esc_html_e( 'Codela is handling cart recovery', 'codela-commerce-toolkit' ); ?></strong><br>
                <?php esc_html_e( "WooCommerce's built-in cart recovery email is also enabled. To keep customers from receiving two reminders for the same cart, Codela has paused WooCommerce's email and is handling recovery itself. If you would rather use WooCommerce, disable this module.", 'codela-commerce-toolkit' ); ?>
            </div>
        </div>
        <?php elseif ( $wc_native_recovery_enabled && ! $codela_will_handle ) : ?>
        <div class="cdl-notice cdl-notice-warn">
            <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'alert-triangle' ) ); ?></span>
            <div>
                <strong><?php esc_html_e( 'WooCommerce is handling cart recovery right now', 'codela-commerce-toolkit' ); ?></strong><br>
                <?php esc_html_e( "Codela cart recovery has no active send channel, so WooCommerce's built-in recovery email is covering abandoned carts. Turn this module on and enable at least one channel (email, WhatsApp, or SMS) above for Codela to take over — until then WooCommerce keeps sending so no cart is left without a reminder.", 'codela-commerce-toolkit' ); ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Kart 1: Zamanlama & Kurallar -->
        <div class="codela-card <?php echo esc_attr( empty( $s['enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Timing & Rules', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Sending settings', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $s['enabled'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Delay (minutes)', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Wait time before the first reminder.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="delay_minutes" min="1" value="<?php echo esc_attr( $s['delay_minutes'] ); ?>">
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Maximum Sends', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Maximum number of messages to send to the same person.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="max_sends" min="1" max="10" value="<?php echo esc_attr( $s['max_sends'] ); ?>">
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Wait Between Messages (hours)', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Minimum time between two reminders.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="cooldown_hours" min="1" value="<?php echo esc_attr( $s['cooldown_hours'] ); ?>">
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Cart data retention (days)', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Recovered, expired and closed cart recovery records older than this value are permanently deleted.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="retention_days" min="1" max="365" value="<?php echo esc_attr( $s['retention_days'] ); ?>">
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Unconsented cart retention (minutes)', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Cart records blocked by missing marketing consent are hard-deleted after this short window.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="unconsented_retention_minutes" min="15" max="1440" value="<?php echo esc_attr( $s['unconsented_retention_minutes'] ); ?>">
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'cart' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Coupon Segments', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Generate one-time recovery coupons based on cart value.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body">
                <div id="codela-coupon-segments-list" class="cdl-mb-3">
                    <?php foreach ( $coupon_segments as $cdl_segment_index => $segment ) :
                        $segment = is_array( $segment ) ? $segment : [];
                        $coupon_type = in_array( $segment['coupon_type'] ?? '', [ 'percent', 'fixed_cart' ], true ) ? $segment['coupon_type'] : 'percent';
                        $segment_enabled = ! empty( $segment['coupon_enabled'] );
                    ?>
                    <div class="cdl-bank-row cdl-coupon-segment-row <?php echo esc_attr( $segment_enabled ? 'is-open' : '' ); ?>">
                        <div class="cdl-acc-head">
                            <strong class="cdl-coupon-segment-title"><?php esc_html_e( 'Cart value segment', 'codela-commerce-toolkit' ); ?></strong>
                            <div class="cdl-coupon-segment-actions">
                                <button type="button" class="cdl-coupon-delete-btn del-coupon-segment-btn" aria-label="<?php esc_attr_e( 'Delete', 'codela-commerce-toolkit' ); ?>" title="<?php esc_attr_e( 'Delete', 'codela-commerce-toolkit' ); ?>" data-codela-remove-closest=".cdl-coupon-segment-row">
                                    <?php echo wp_kses_post( codela_render_icon( 'trash' ) ); ?>
                                </button>
                                <label class="codela-switch cdl-bank-switch">
                                    <input type="checkbox" name="coupon_segments[<?php echo esc_attr( $cdl_segment_index ); ?>][coupon_enabled]" value="1" <?php checked( $segment_enabled ); ?> class="coupon-segment-toggle">
                                    <span class="codela-slider"></span>
                                </label>
                            </div>
                        </div>
                        <div class="cdl-acc-body">
                            <div class="cdl-cols-3 cdl-w-full">
                                <div class="codela-field">
                                    <label><?php esc_html_e( 'Minimum Amount', 'codela-commerce-toolkit' ); ?></label>
                                    <input type="number" step="0.01" min="0" name="coupon_segments[<?php echo esc_attr( $cdl_segment_index ); ?>][min_amount]" value="<?php echo esc_attr( $segment['min_amount'] ?? 0 ); ?>">
                                </div>
                                <div class="codela-field">
                                    <label><?php esc_html_e( 'Maximum Amount', 'codela-commerce-toolkit' ); ?></label>
                                    <input type="number" step="0.01" min="0" name="coupon_segments[<?php echo esc_attr( $cdl_segment_index ); ?>][max_amount]" value="<?php echo esc_attr( $segment['max_amount'] ?? 0 ); ?>">
                                    <p class="cdl-hint"><?php esc_html_e( 'Use 0 for no upper limit.', 'codela-commerce-toolkit' ); ?></p>
                                </div>
                                <div class="codela-field">
                                    <label><?php esc_html_e( 'Discount Type', 'codela-commerce-toolkit' ); ?></label>
                                    <select name="coupon_segments[<?php echo esc_attr( $cdl_segment_index ); ?>][coupon_type]">
                                        <option value="percent" <?php selected( $coupon_type, 'percent' ); ?>><?php esc_html_e( 'Percentage', 'codela-commerce-toolkit' ); ?></option>
                                        <option value="fixed_cart" <?php selected( $coupon_type, 'fixed_cart' ); ?>><?php esc_html_e( 'Fixed cart discount', 'codela-commerce-toolkit' ); ?></option>
                                    </select>
                                </div>
                                <div class="codela-field">
                                    <label><?php esc_html_e( 'Discount Value', 'codela-commerce-toolkit' ); ?></label>
                                    <input type="number" step="0.01" min="0" name="coupon_segments[<?php echo esc_attr( $cdl_segment_index ); ?>][coupon_value]" value="<?php echo esc_attr( $segment['coupon_value'] ?? 10 ); ?>">
                                </div>
                                <div class="codela-field">
                                    <label><?php esc_html_e( 'Expiry (hours)', 'codela-commerce-toolkit' ); ?></label>
                                    <input type="number" min="1" max="8760" name="coupon_segments[<?php echo esc_attr( $cdl_segment_index ); ?>][expiry_hours]" value="<?php echo esc_attr( $segment['expiry_hours'] ?? 48 ); ?>">
                                </div>
                            </div>
                            <p class="cdl-acc-note"><?php esc_html_e( 'When a cart matches this segment, {coupon_code} is replaced with a generated one-time WooCommerce coupon.', 'codela-commerce-toolkit' ); ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <button type="button" id="codela-add-coupon-segment" class="cdl-add-bank-btn">
                    + <?php esc_html_e( 'Add Segment', 'codela-commerce-toolkit' ); ?>
                </button>
            </div>
        </div>

        <!-- Kart 3: E-posta Sablonu -->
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

        <!-- Kart 4: WhatsApp Şablonu -->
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

        <!-- Kart 5: SMS Şablonu -->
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
                            <textarea name="sms_msg" rows="4"><?php echo esc_textarea( $s['sms_msg'] ); ?></textarea>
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

<?php codela_enqueue_inline_script( 'codela-inline-script-c3e99380bc', codela_capture_output( static function() { ?>(function(){
    var deleteLabel = '<?php echo esc_js( __( 'Delete', 'codela-commerce-toolkit' ) ); ?>';
    var deleteIcon = <?php echo wp_json_encode( codela_render_icon( 'trash' ) ); ?>;

    function buildCouponSegmentRow(index) {
        var div = document.createElement('div');
        div.className = 'cdl-bank-row cdl-coupon-segment-row is-open';
        div.innerHTML =
            '<div class="cdl-acc-head">' +
                '<strong class="cdl-coupon-segment-title"><?php echo esc_js( __( 'Cart value segment', 'codela-commerce-toolkit' ) ); ?></strong>' +
                '<div class="cdl-coupon-segment-actions">' +
                    '<button type="button" class="cdl-coupon-delete-btn del-coupon-segment-btn" aria-label="' + deleteLabel + '" title="' + deleteLabel + '" data-codela-remove-closest=".cdl-coupon-segment-row">' + deleteIcon + '</button>' +
                    '<label class="codela-switch cdl-bank-switch">' +
                        '<input type="checkbox" name="coupon_segments[' + index + '][coupon_enabled]" value="1" checked class="coupon-segment-toggle">' +
                        '<span class="codela-slider"></span>' +
                    '</label>' +
                '</div>' +
            '</div>' +
            '<div class="cdl-acc-body">' +
                '<div class="cdl-cols-3 cdl-w-full">' +
                    '<div class="codela-field">' +
                        '<label><?php echo esc_js( __( 'Minimum Amount', 'codela-commerce-toolkit' ) ); ?></label>' +
                        '<input type="number" step="0.01" min="0" name="coupon_segments[' + index + '][min_amount]" value="0">' +
                    '</div>' +
                    '<div class="codela-field">' +
                        '<label><?php echo esc_js( __( 'Maximum Amount', 'codela-commerce-toolkit' ) ); ?></label>' +
                        '<input type="number" step="0.01" min="0" name="coupon_segments[' + index + '][max_amount]" value="0">' +
                        '<p class="cdl-hint"><?php echo esc_js( __( 'Use 0 for no upper limit.', 'codela-commerce-toolkit' ) ); ?></p>' +
                    '</div>' +
                    '<div class="codela-field">' +
                        '<label><?php echo esc_js( __( 'Discount Type', 'codela-commerce-toolkit' ) ); ?></label>' +
                        '<select name="coupon_segments[' + index + '][coupon_type]">' +
                            '<option value="percent"><?php echo esc_js( __( 'Percentage', 'codela-commerce-toolkit' ) ); ?></option>' +
                            '<option value="fixed_cart"><?php echo esc_js( __( 'Fixed cart discount', 'codela-commerce-toolkit' ) ); ?></option>' +
                        '</select>' +
                    '</div>' +
                    '<div class="codela-field">' +
                        '<label><?php echo esc_js( __( 'Discount Value', 'codela-commerce-toolkit' ) ); ?></label>' +
                        '<input type="number" step="0.01" min="0" name="coupon_segments[' + index + '][coupon_value]" value="10">' +
                    '</div>' +
                    '<div class="codela-field">' +
                        '<label><?php echo esc_js( __( 'Expiry (hours)', 'codela-commerce-toolkit' ) ); ?></label>' +
                        '<input type="number" min="1" max="8760" name="coupon_segments[' + index + '][expiry_hours]" value="48">' +
                    '</div>' +
                '</div>' +
                '<p class="cdl-acc-note"><?php echo esc_js( __( 'When a cart matches this segment, {coupon_code} is replaced with a generated one-time WooCommerce coupon.', 'codela-commerce-toolkit' ) ); ?></p>' +
            '</div>';
        return div;
    }

    function syncCouponSegmentToggle(toggle) {
        var row  = toggle.closest('.cdl-coupon-segment-row');
        var body = row ? row.querySelector('.cdl-acc-body') : null;
        if (!row || !body) return;
        row.classList.toggle('is-open', toggle.checked);
        body.style.display = toggle.checked ? 'block' : 'none';
    }

    Array.prototype.forEach.call(document.querySelectorAll('.coupon-segment-toggle'), syncCouponSegmentToggle);

    var addButton = document.getElementById('codela-add-coupon-segment');
    if (addButton) {
        addButton.addEventListener('click', function(){
            var list = document.getElementById('codela-coupon-segments-list');
            if (!list) return;
            var row = buildCouponSegmentRow('segment_' + Date.now());
            list.appendChild(row);
            var firstInput = row.querySelector('input[type="number"]');
            if (firstInput) firstInput.focus();
        });
    }

    document.addEventListener('click', function(e){
        var head = e.target.closest('.cdl-coupon-segment-row .cdl-acc-head');
        if (!head) return;
        if (e.target.closest('.codela-switch, .del-coupon-segment-btn, input, select, textarea')) return;
        var row  = head.closest('.cdl-coupon-segment-row');
        var toggle = row.querySelector('.coupon-segment-toggle');
        if (toggle && !toggle.checked) return;
        var body = row.querySelector('.cdl-acc-body');
        row.classList.toggle('is-open');
        if (body) body.style.display = row.classList.contains('is-open') ? 'block' : 'none';
    });

    document.addEventListener('change', function(e){
        if (!e.target.classList.contains('coupon-segment-toggle')) return;
        syncCouponSegmentToggle(e.target);
    });
})();<?php } )  ); ?>
