<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

$raw = codela_b64_unserialize( get_option( 'codela_review_request_settings', null ) );
$s = array_merge( [
    'enabled'               => 1,
    'delay_days'            => 7,
    'request_interval_days' => 7,
    'all_products'          => 1,
    'target_categories'     => [],
    'email_enabled'         => 1,
    'email_subject'         => __( 'How was your order?', 'codela-commerce-toolkit' ),
    'email_body'            => __( "Hello {billing_first_name},\n\nIt has been {days_since_order} days since order #{order_id} was completed.\n\nWould you share your experience? Your feedback helps us and other customers.\n\nLeave a review here:\n{review_url}\n\nThank you,\n{shop_name}", 'codela-commerce-toolkit' ),
    'whatsapp_enabled'      => 0,
    'whatsapp_msg'          => __( "Hello {billing_first_name},\n\nHow was order #{order_id}?\n\nPlease leave a review:\n{review_url}\n\nThank you,\n{shop_name}", 'codela-commerce-toolkit' ),
    'sms_enabled'           => 0,
    'sms_msg'               => function_exists( 'codela_region_default' ) ? codela_region_default( [ 'TR' => 'Merhaba {billing_first_name}, #{order_id} siparişiniz nasıldı? Yorum bırakın: {review_url} - {shop_name}', 'en' => 'Hello {billing_first_name}, how was your order #{order_id}? Leave a review: {review_url} - {shop_name}' ] ) : '',
    'max_requests'          => 1,
], is_array( $raw ) ? $raw : [] );

$tokens = [ '{billing_first_name}', '{order_id}', '{days_since_order}', '{order_date}', '{order_total}', '{review_url}', '{product_list}', '{shop_name}' ];

$categories = [];
if ( class_exists( 'WooCommerce' ) ) {
    $categories = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false ] );
    if ( is_wp_error( $categories ) ) { $categories = []; }
}

$target_cats = is_array( $s['target_categories'] ) ? $s['target_categories'] : [];
?>


<form method="post" action="<?php echo esc_url( codela_esc_url( admin_url( 'admin-post.php' ) ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="review-request">
    <?php
    $is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'review-request' ) : false;
    wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field();
    ?>

    <div id="cdl-submodule-settings-wrap" data-slug="review-request" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;- <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="review-request"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <div class="codela-card <?php echo esc_attr( empty( $s['enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'clock' ) ); ?></span>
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
                            <strong><?php esc_html_e( 'Days After Order', 'codela-commerce-toolkit' ); ?></strong>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="delay_days" min="1" max="90" value="<?php echo esc_attr( $s['delay_days'] ); ?>">
                        </div>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Days Between Requests', 'codela-commerce-toolkit' ); ?></strong>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="request_interval_days" min="1" max="90" value="<?php echo esc_attr( $s['request_interval_days'] ?? 7 ); ?>">
                        </div>
                    </div>
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Maximum Send Count', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Repeated requests are sent only after the interval above has passed.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="max_requests" min="1" max="5" value="<?php echo esc_attr( $s['max_requests'] ); ?>">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                    </span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Product Filter', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Scope', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'All Products', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'When enabled, applies to all completed orders regardless of category.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" id="cdl-all-products" name="all_products" value="1" <?php checked( ! empty( $s['all_products'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                    <div id="cdl-category-picker" class="cdl-list-item cdl-list-item--col <?php echo esc_attr( ! empty( $s['all_products'] ) ? 'cdl-hidden' : '' ); ?>">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Category Selection', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Requests are sent only for orders containing products in the selected categories.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <?php if ( ! empty( $categories ) ) : ?>
                        <div class="cdl-cat-list cdl-w-full">
                            <?php foreach ( $categories as $cat ) : ?>
                            <label class="cdl-cat-item">
                                <input type="checkbox" name="target_categories[]" value="<?php echo esc_attr( $cat->term_id ); ?>" <?php checked( in_array( $cat->term_id, $target_cats, true ) ); ?>>
                                <?php echo esc_html( $cat->name ); ?>
                                <span class="cdl-color-hex">(<?php echo (int) $cat->count; ?>)</span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <?php else : ?>
                        <p class="cdl-hint"><?php esc_html_e( 'No product categories found yet.', 'codela-commerce-toolkit' ); ?></p>
                        <?php endif; ?>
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
                            <label><?php esc_html_e( 'Email Subject', 'codela-commerce-toolkit' ); ?></label>
                            <input type="text" name="email_subject" value="<?php echo esc_attr( $s['email_subject'] ); ?>">
                        </div>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e( 'Email Content', 'codela-commerce-toolkit' ); ?></label>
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
                            <label><?php esc_html_e( 'WhatsApp Message', 'codela-commerce-toolkit' ); ?></label>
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

        <?php echo wp_kses_post( codela_render_template_variables_list( $tokens ) ); ?>

    </div>

    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>

<?php codela_enqueue_inline_script( 'codela-inline-script-6dc38996cb', codela_capture_output( static function() { ?>(function(){
    var allToggle = document.getElementById('cdl-all-products');
    var picker    = document.getElementById('cdl-category-picker');
    if ( ! allToggle || ! picker ) return;
    allToggle.addEventListener('change', function(){
        picker.style.display = this.checked ? 'none' : '';
    });
})();<?php } )  ); ?>
