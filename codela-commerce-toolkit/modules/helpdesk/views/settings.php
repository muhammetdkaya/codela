<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$module = function_exists( 'codela_suite' ) ? codela_suite()->get_module( 'helpdesk' ) : null;
$raw    = $module ? $module->get_settings() : [];
$s      = array_merge( [
    'notify_admin_email'      => 1,
    'notify_admin_whatsapp'   => 0,
    'notify_admin_sms'        => 0,
    'notify_customer_email'   => 0,
    'notify_customer_whatsapp'=> 0,
    'notify_customer_sms'     => 0,
], is_array( $raw ) ? $raw : [] );

$whatsapp_can_use = function_exists( 'codela_can_use_module_tier' ) && codela_can_use_module_tier( 'whatsapp' );
$wa_ok   = $whatsapp_can_use && function_exists( 'codela_whatsapp_is_ready' ) ? codela_whatsapp_is_ready() : false;
$sms_ok  = function_exists( 'codela_suite' ) && codela_suite()->get_module('sms') !== null;
?>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-settings-stack">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="helpdesk">
    <?php if ( ! $whatsapp_can_use ) : ?>
        <input type="hidden" name="notify_admin_whatsapp" value="<?php echo esc_attr( empty( $s['notify_admin_whatsapp'] ) ? '0' : '1' ); ?>">
        <input type="hidden" name="notify_customer_whatsapp" value="<?php echo esc_attr( empty( $s['notify_customer_whatsapp'] ) ? '0' : '1' ); ?>">
    <?php endif; ?>

    <!-- Admin bildirimleri -->
    <div class="codela-card">
        <div class="codela-card-head">
            <div class="cdl-card-head-row">
                <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'bell' ) ); ?></span>
                <div class="cdl-card-head-text">
                    <h3><?php esc_html_e( 'Admin Notifications', 'codela-commerce-toolkit' ); ?></h3>
                    <span class="cdl-sub"><?php esc_html_e( 'Admin is notified when a customer creates a new support request.', 'codela-commerce-toolkit' ); ?></span>
                </div>
            </div>
        </div>
        <div class="codela-card-body cdl-p-0">
            <div class="cdl-list-group">

                <div class="cdl-list-item">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Email', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'The admin email address from the Email module is used.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch">
                        <input type="checkbox" name="notify_admin_email" value="1" <?php checked( ! empty( $s['notify_admin_email'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>

                <div class="cdl-list-item"<?php if ( ! $whatsapp_can_use ) : ?> style="opacity:.68;"<?php endif; ?>>
                    <div class="cdl-list-info">
                        <strong>WhatsApp</strong>
                        <span><?php echo esc_html( ! $whatsapp_can_use
                            ? __( 'WhatsApp module not configured.', 'codela-commerce-toolkit' )
                            : ( $wa_ok
                                ? __( 'Sends a message to the admin WhatsApp number.', 'codela-commerce-toolkit' )
                                : __( 'WhatsApp module not configured.', 'codela-commerce-toolkit' ) ) ); ?>
                        </span>
                    </div>
                    <?php if ( ! $whatsapp_can_use ) : ?>
                        <span class="codela-badge codela-badge-free"><?php esc_html_e( 'Free', 'codela-commerce-toolkit' ); ?></span>
                    <?php endif; ?>
                    <label class="codela-switch">
                        <input type="checkbox" name="notify_admin_whatsapp" value="1"
                               <?php checked( $whatsapp_can_use && ! empty( $s['notify_admin_whatsapp'] ) ); ?> <?php disabled( ! $whatsapp_can_use ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>

                <div class="cdl-list-item">
                    <div class="cdl-list-info">
                        <strong>SMS</strong>
                        <span><?php echo esc_html( $sms_ok
                            ? __( 'Sends a message to the admin SMS number.', 'codela-commerce-toolkit' )
                            : __( 'SMS module not configured.', 'codela-commerce-toolkit' ) ); ?>
                        </span>
                    </div>
                    <label class="codela-switch">
                        <input type="checkbox" name="notify_admin_sms" value="1"
                               <?php checked( ! empty( $s['notify_admin_sms'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>

            </div>
        </div>
    </div>

    <div class="codela-card">
        <div class="codela-card-head">
            <div class="cdl-card-head-row">
                <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'message-circle' ) ); ?></span>
                <div class="cdl-card-head-text">
                    <h3><?php esc_html_e( 'Customer Notifications', 'codela-commerce-toolkit' ); ?></h3>
                    <span class="cdl-sub"><?php esc_html_e( 'Customer is notified when admin replies.', 'codela-commerce-toolkit' ); ?></span>
                </div>
            </div>
        </div>
        <div class="codela-card-body cdl-p-0">
            <div class="cdl-list-group">

                <div class="cdl-list-item">
                    <div class="cdl-list-info">
                        <strong><?php esc_html_e( 'Email', 'codela-commerce-toolkit' ); ?></strong>
                        <span><?php esc_html_e( 'Sends a reply notification to the customer\'s account email.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                    <label class="codela-switch">
                        <input type="checkbox" name="notify_customer_email" value="1" <?php checked( ! empty( $s['notify_customer_email'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>

                <div class="cdl-list-item"<?php if ( ! $whatsapp_can_use ) : ?> style="opacity:.68;"<?php endif; ?>>
                    <div class="cdl-list-info">
                        <strong>WhatsApp</strong>
                        <span><?php echo esc_html( ! $whatsapp_can_use
                            ? __( 'WhatsApp module not configured.', 'codela-commerce-toolkit' )
                            : ( $wa_ok
                                ? __( 'Sends WhatsApp to the customer\'s billing phone.', 'codela-commerce-toolkit' )
                                : __( 'WhatsApp module not configured.', 'codela-commerce-toolkit' ) ) ); ?>
                        </span>
                    </div>
                    <?php if ( ! $whatsapp_can_use ) : ?>
                        <span class="codela-badge codela-badge-free"><?php esc_html_e( 'Free', 'codela-commerce-toolkit' ); ?></span>
                    <?php endif; ?>
                    <label class="codela-switch">
                        <input type="checkbox" name="notify_customer_whatsapp" value="1"
                               <?php checked( $whatsapp_can_use && ! empty( $s['notify_customer_whatsapp'] ) ); ?> <?php disabled( ! $whatsapp_can_use ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>

                <div class="cdl-list-item">
                    <div class="cdl-list-info">
                        <strong>SMS</strong>
                        <span><?php echo esc_html( $sms_ok
                            ? __( 'Sends SMS to the customer\'s billing phone.', 'codela-commerce-toolkit' )
                            : __( 'SMS module not configured.', 'codela-commerce-toolkit' ) ); ?>
                        </span>
                    </div>
                    <label class="codela-switch">
                        <input type="checkbox" name="notify_customer_sms" value="1"
                               <?php checked( ! empty( $s['notify_customer_sms'] ) ); ?>>
                        <span class="codela-slider"></span>
                    </label>
                </div>

            </div>
        </div>
    </div>

    <div class="codela-save-bar">
        <button type="submit" class="codela-btn codela-btn--save">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
            <?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>
</form>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
