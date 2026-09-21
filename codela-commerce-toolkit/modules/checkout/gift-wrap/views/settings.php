<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.Security.NonceVerification.Recommended -- Template file included within method scope; variables are not global. GET params read for display only (pagination, tab, filter).

$raw = codela_b64_unserialize( get_option( 'codela_gift_wrap_settings', null ) );
$s = array_merge([
    'label'=>__('I want my order gift wrapped','codela-commerce-toolkit'),
    'fee_enabled'=>1,'fee_amount'=>29.90,'fee_label'=>__('Gift Wrap Fee','codela-commerce-toolkit'),
    'note_enabled'=>1,'note_label'=>__('Hediye Notu','codela-commerce-toolkit'),
    'note_placeholder'=>__('Notunuzu buraya yazabilirsiniz...','codela-commerce-toolkit'),
], is_array($raw) ? $raw : []);
if(function_exists('codela_sanitize_settings')){$s=codela_sanitize_settings($s);}
?>


<form method="post" action="<?php echo esc_url( codela_esc_url(admin_url('admin-post.php')) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="gift-wrap">
    <?php 
    $is_active = function_exists('codela_is_module_active') ? codela_is_module_active('gift-wrap') : false; 
    wp_nonce_field('codela_save_module_settings'); wp_referer_field(); 
    ?>

    <div id="cdl-submodule-settings-wrap" data-slug="gift-wrap" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">
        
        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module Disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'To use this module, enable the toggle in the left menu.', 'codela-commerce-toolkit' ); ?>
            <button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="gift-wrap"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                    </span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e('Appearance','codela-commerce-toolkit'); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e('Text of the gift wrap checkbox shown to the customer.','codela-commerce-toolkit'); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="codela-field cdl-w-full">
                            <label><?php esc_html_e('Option Label','codela-commerce-toolkit'); ?></label>
                            <input type="text" name="label" value="<?php echo esc_attr($s['label']); ?>" placeholder="e.g. Please gift wrap my order">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="codela-card <?php echo esc_attr( empty( $s['note_enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                    </span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e('Gift Note Field','codela-commerce-toolkit'); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e('Allow your customers to add a personal gift note to their orders.','codela-commerce-toolkit'); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="note_enabled" value="1" <?php checked(!empty($s['note_enabled'])); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-cols-2 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e('Field Title','codela-commerce-toolkit'); ?></label>
                                <input type="text" name="note_label" value="<?php echo esc_attr($s['note_label']); ?>">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e('Placeholder Text','codela-commerce-toolkit'); ?></label>
                                <input type="text" name="note_placeholder" value="<?php echo esc_attr($s['note_placeholder']); ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="codela-card <?php echo esc_attr( empty( $s['fee_enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                    </span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e('Pricing','codela-commerce-toolkit'); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e('Add an extra fee to the cart total for the gift wrap option.','codela-commerce-toolkit'); ?></span>
                    </div>
                    <label class="codela-switch cdl-card-head-toggle">
                        <input type="checkbox" name="fee_enabled" value="1" <?php checked(!empty($s['fee_enabled'])); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-list-item--col">
                        <div class="cdl-cols-2 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e('Fee Amount','codela-commerce-toolkit'); ?></label>
                                <input type="number" step="0.01" name="fee_amount" value="<?php echo esc_attr($s['fee_amount']); ?>">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e('Fee Label (Visible in Cart)','codela-commerce-toolkit'); ?></label>
                                <input type="text" name="fee_label" value="<?php echo esc_attr($s['fee_label']); ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div><div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e('Save Changes','codela-commerce-toolkit'); ?>
        </button>
    </div>
</form>
