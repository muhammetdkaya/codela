<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$base_url   = admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=fraud' );

$raw = codela_b64_unserialize( get_option( 'codela_fraud_settings', null ) );
$raw_settings = is_array( $raw ) ? $raw : [];
$s = array_merge( [
    'enabled'                   => 1,
    'review_threshold'          => 40,
    'block_threshold'           => 80,
    'action_on_block'           => 'on-hold',
    'notify_admin_email'        => 1,
    'notify_admin_whatsapp'     => 0,
    'notify_admin_sms'          => 0,
    'admin_email'               => get_option( 'admin_email', '' ),
    'admin_sms'                 => '',
    'address_repeat_enabled'    => 1,
    'address_repeat_days'       => 7,
    'address_repeat_count'      => 3,
    'address_repeat_score'      => 20,
    'ip_repeat_enabled'         => 1,
    'ip_repeat_days'            => 3,
    'ip_repeat_count'           => 2,
    'ip_repeat_score'           => 25,
    'min_amount_enabled'        => 0,
    'min_amount'                => 0,
    'min_amount_score'          => 0,
    'max_amount_enabled'        => 0,
    'max_amount'                => 0,
    'max_amount_score'          => 0,
    'blocked_countries_enabled' => 0,
    'blocked_countries'         => '',
    'blocked_countries_score'   => 40,
    'blacklist_enabled'         => 0,
    'blacklist_ips'             => '',
    'blacklist_emails'          => '',
    'blacklist_phones'          => '',
    'whitelist_enabled'         => 0,
    'excluded_user_ids'          => '',
    'whitelisted_emails'         => '',
    'min_account_age_days'       => 0,
], $raw_settings );

$blacklist_has_entries = '' !== trim( (string) $s['blacklist_ips'] )
    || '' !== trim( (string) $s['blacklist_emails'] )
    || '' !== trim( (string) $s['blacklist_phones'] );
$whitelist_has_entries = '' !== trim( (string) $s['excluded_user_ids'] )
    || '' !== trim( (string) $s['whitelisted_emails'] )
    || absint( $s['min_account_age_days'] ) > 0;
if ( ! array_key_exists( 'blacklist_enabled', $raw_settings ) ) {
    $s['blacklist_enabled'] = $blacklist_has_entries ? 1 : 0;
}
if ( ! array_key_exists( 'whitelist_enabled', $raw_settings ) ) {
    $s['whitelist_enabled'] = $whitelist_has_entries ? 1 : 0;
}

$is_active = function_exists( 'codela_is_module_active' ) ? codela_is_module_active( 'fraud' ) : false;
$currency  = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
$whatsapp_can_use = function_exists( 'codela_can_use_module_tier' ) && codela_can_use_module_tier( 'whatsapp' );
?>

<?php codela_enqueue_inline_style( 'codela-inline-style-8d898136d4', codela_capture_output( static function() { ?>#cdl-submodule-settings-wrap[data-slug="fraud"] .cdl-fraud-list-control {
        min-height: 92px;
    }
    #cdl-submodule-settings-wrap[data-slug="fraud"] textarea.cdl-fraud-list-control {
        height: 92px;
        resize: vertical;
    }
    #cdl-submodule-settings-wrap[data-slug="fraud"] input.cdl-fraud-list-control {
        height: 92px;
    }
    #cdl-submodule-settings-wrap[data-slug="fraud"] .cdl-fraud-rule-fields[hidden],
    #cdl-submodule-settings-wrap[data-slug="fraud"] .cdl-fraud-list-fields[hidden],
    #cdl-submodule-settings-wrap[data-slug="fraud"] .cdl-fraud-rule-fields.cdl-hidden {
        display: none !important;
    }
    #cdl-submodule-settings-wrap[data-slug="fraud"] .cdl-fraud-list-fields.cdl-hidden {
        display: none !important;
    }
    #cdl-submodule-settings-wrap[data-slug="fraud"] .cdl-fraud-rule-toggle:not(:has(input:checked)) + .cdl-fraud-rule-fields {
        display: none !important;
    }<?php } )  ); ?>


<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="fraud">
    <input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr( $base_url ); ?>">
    <?php if ( ! $whatsapp_can_use ) : ?>
        <input type="hidden" name="notify_admin_whatsapp" value="<?php echo esc_attr( empty( $s['notify_admin_whatsapp'] ) ? '0' : '1' ); ?>">
    <?php endif; ?>
    <?php wp_nonce_field( 'codela_save_module_settings' ); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="fraud" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">

        <?php if ( ! $is_active ) : ?>
        <div class="cdl-submodule-inactive-banner">
            <strong><?php esc_html_e( 'Module disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'Use the sidebar toggle to enable this module.', 'codela-commerce-toolkit' ); ?>
            <button type="button" class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="fraud"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
        </div>
        <?php endif; ?>

        <div class="cdl-info-banner">
            <span class="cdl-info-icon">
                <?php echo wp_kses_post( codela_render_icon( 'bell-ring' ) ); ?>
            </span>
            <div class="cdl-info-text">
                <strong><?php esc_html_e( 'Privacy notice — automated decision-making', 'codela-commerce-toolkit' ); ?></strong>
                <span><?php esc_html_e( 'This module profiles incoming orders and may automatically place risky orders on hold or cancel them. Disclose this in your privacy policy, provide a human review path, and verify reverse proxy/IP setup before relying on country or IP rules.', 'codela-commerce-toolkit' ); ?></span>
            </div>
        </div>

        <div class="codela-card <?php echo esc_attr( empty( $s['enabled'] ) ? 'cdl-is-off' : '' ); ?>">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'alert-triangle' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Risk Thresholds', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Rule settings', 'codela-commerce-toolkit' ); ?></span>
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
                            <strong><?php esc_html_e( 'Review Threshold', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Orders above this score are flagged as suspicious.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="review_threshold" min="1" max="100" value="<?php echo esc_attr( $s['review_threshold'] ); ?>">
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Block Threshold', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'An action is applied to orders above this score.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <input type="number" name="block_threshold" min="1" max="100" value="<?php echo esc_attr( $s['block_threshold'] ); ?>">
                        </div>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Block Action', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'The order is moved to this status when the threshold is exceeded.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <div class="cdl-field-narrow">
                            <select name="action_on_block" class="cdl-field-medium">
                                <option value="on-hold" <?php selected( $s['action_on_block'], 'on-hold' ); ?>><?php esc_html_e( 'Place Under Review', 'codela-commerce-toolkit' ); ?></option>
                                <option value="cancelled" <?php selected( $s['action_on_block'], 'cancelled' ); ?>><?php esc_html_e( 'Cancel', 'codela-commerce-toolkit' ); ?></option>
                                <option value="failed" <?php selected( $s['action_on_block'], 'failed' ); ?>><?php esc_html_e( 'Failed', 'codela-commerce-toolkit' ); ?></option>
                            </select>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'list' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Customer Lists', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Manage trusted and blocked customer identifiers.', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    <div class="cdl-list-item cdl-fraud-list-toggle">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Admin Blacklist', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Directly block orders matching these customer identifiers.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="blacklist_enabled" value="1" <?php checked( ! empty( $s['blacklist_enabled'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col cdl-fraud-list-fields <?php echo esc_attr( empty( $s['blacklist_enabled'] ) ? 'cdl-hidden' : '' ); ?>" id="cdl-row-blacklist" <?php echo esc_attr( empty( $s['blacklist_enabled'] ) ? 'hidden' : '' ); ?>>
                        <div class="cdl-cols-3 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Blacklisted IPs', 'codela-commerce-toolkit' ); ?></label>
                                <textarea name="blacklist_ips" rows="4" placeholder="192.168.1.10&#10;10.0.0.0/24"><?php echo esc_textarea( $s['blacklist_ips'] ); ?></textarea>
                                <p class="cdl-hint"><?php esc_html_e( 'One IP or IPv4 CIDR range per line.', 'codela-commerce-toolkit' ); ?></p>
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Blacklisted Emails', 'codela-commerce-toolkit' ); ?></label>
                                <textarea name="blacklist_emails" rows="4" placeholder="fraud@example.com&#10;@example.net"><?php echo esc_textarea( $s['blacklist_emails'] ); ?></textarea>
                                <p class="cdl-hint"><?php esc_html_e( 'Use a full email or @domain.com per line.', 'codela-commerce-toolkit' ); ?></p>
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Blacklisted Phones', 'codela-commerce-toolkit' ); ?></label>
                                <textarea name="blacklist_phones" rows="4" placeholder="+905551234567"><?php echo esc_textarea( $s['blacklist_phones'] ); ?></textarea>
                                <p class="cdl-hint"><?php esc_html_e( 'One phone number per line; formatting characters are ignored.', 'codela-commerce-toolkit' ); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-fraud-list-toggle">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Trusted Customer Whitelist', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Skip fraud scoring for known trusted customers.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="whitelist_enabled" value="1" <?php checked( ! empty( $s['whitelist_enabled'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col cdl-fraud-list-fields <?php echo esc_attr( empty( $s['whitelist_enabled'] ) ? 'cdl-hidden' : '' ); ?>" id="cdl-row-whitelist" <?php echo esc_attr( empty( $s['whitelist_enabled'] ) ? 'hidden' : '' ); ?>>
                        <div class="cdl-cols-3 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Excluded User IDs', 'codela-commerce-toolkit' ); ?></label>
                                <textarea class="cdl-fraud-list-control" name="excluded_user_ids" rows="4" placeholder="12, 48, 103"><?php echo esc_textarea( $s['excluded_user_ids'] ); ?></textarea>
                                <p class="cdl-hint"><?php esc_html_e( 'Comma or space separated user IDs.', 'codela-commerce-toolkit' ); ?></p>
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Whitelisted Emails', 'codela-commerce-toolkit' ); ?></label>
                                <textarea class="cdl-fraud-list-control" name="whitelisted_emails" rows="4" placeholder="buyer@example.com"><?php echo esc_textarea( $s['whitelisted_emails'] ); ?></textarea>
                                <p class="cdl-hint"><?php esc_html_e( 'One trusted email address per line.', 'codela-commerce-toolkit' ); ?></p>
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Minimum Account Age', 'codela-commerce-toolkit' ); ?></label>
                                <input class="cdl-fraud-list-control" type="number" name="min_account_age_days" min="0" value="<?php echo esc_attr( $s['min_account_age_days'] ); ?>">
                                <p class="cdl-hint"><?php esc_html_e( 'Trust logged-in customers after this many account days.', 'codela-commerce-toolkit' ); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'bell' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Admin Notification', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Notification settings', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">
                    
                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Email Notification', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Sends an email to the admin when a risky order is detected.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="notify_admin_email" value="1" <?php checked( ! empty( $s['notify_admin_email'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                    <div class="cdl-list-item"<?php if ( ! $whatsapp_can_use ) : ?> style="opacity:.68;"<?php endif; ?>>
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'WhatsApp Notification', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php echo esc_html( $whatsapp_can_use
                                ? __( 'Sends a WhatsApp notification to the admin when a risky order is detected.', 'codela-commerce-toolkit' )
                                : __( 'WhatsApp module not configured.', 'codela-commerce-toolkit' ) ); ?></span>
                        </div>
                        <?php if ( ! $whatsapp_can_use ) : ?>
                            <span class="codela-badge codela-badge-free"><?php esc_html_e( 'Free', 'codela-commerce-toolkit' ); ?></span>
                        <?php endif; ?>
                        <label class="codela-switch">
                            <input type="checkbox" name="notify_admin_whatsapp" value="1" <?php checked( $whatsapp_can_use && ! empty( $s['notify_admin_whatsapp'] ) ); ?> <?php disabled( ! $whatsapp_can_use ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                    <div class="cdl-list-item">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'SMS Notification', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Sends an SMS notification to the admin when a risky order is detected.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="notify_admin_sms" value="1" <?php checked( ! empty( $s['notify_admin_sms'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>

                </div>
            </div>
        </div>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'zap' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Rule Set', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Rule settings', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-p-0">
                <div class="cdl-list-group">

                    <div class="cdl-list-item cdl-fraud-rule-toggle">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Repeat order to same address', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Y+ orders to the same address within X days.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="address_repeat_enabled" value="1" <?php checked( ! empty( $s['address_repeat_enabled'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col cdl-fraud-rule-fields <?php echo esc_attr( empty( $s['address_repeat_enabled'] ) ? 'cdl-hidden' : '' ); ?>" id="cdl-row-address" <?php echo esc_attr( empty( $s['address_repeat_enabled'] ) ? 'hidden' : '' ); ?>>
                        <div class="cdl-cols-3 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Days', 'codela-commerce-toolkit' ); ?></label>
                                <input type="number" name="address_repeat_days" min="1" value="<?php echo esc_attr( $s['address_repeat_days'] ); ?>">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Orders', 'codela-commerce-toolkit' ); ?></label>
                                <input type="number" name="address_repeat_count" min="1" value="<?php echo esc_attr( $s['address_repeat_count'] ); ?>">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Score', 'codela-commerce-toolkit' ); ?></label>
                                <input type="number" name="address_repeat_score" min="0" max="100" value="<?php echo esc_attr( $s['address_repeat_score'] ); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-fraud-rule-toggle">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Repeat order from same IP', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Y+ orders from the same IP within X days.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="ip_repeat_enabled" value="1" <?php checked( ! empty( $s['ip_repeat_enabled'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col cdl-fraud-rule-fields <?php echo esc_attr( empty( $s['ip_repeat_enabled'] ) ? 'cdl-hidden' : '' ); ?>" id="cdl-row-ip" <?php echo esc_attr( empty( $s['ip_repeat_enabled'] ) ? 'hidden' : '' ); ?>>
                        <div class="cdl-cols-3 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Days', 'codela-commerce-toolkit' ); ?></label>
                                <input type="number" name="ip_repeat_days" min="1" value="<?php echo esc_attr( $s['ip_repeat_days'] ); ?>">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Orders', 'codela-commerce-toolkit' ); ?></label>
                                <input type="number" name="ip_repeat_count" min="1" value="<?php echo esc_attr( $s['ip_repeat_count'] ); ?>">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Score', 'codela-commerce-toolkit' ); ?></label>
                                <input type="number" name="ip_repeat_score" min="0" max="100" value="<?php echo esc_attr( $s['ip_repeat_score'] ); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-fraud-rule-toggle">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Minimum amount violation', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'If the order amount is below the specified value.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="min_amount_enabled" value="1" <?php checked( ! empty( $s['min_amount_enabled'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col cdl-fraud-rule-fields <?php echo esc_attr( empty( $s['min_amount_enabled'] ) ? 'cdl-hidden' : '' ); ?>" id="cdl-row-min" <?php echo esc_attr( empty( $s['min_amount_enabled'] ) ? 'hidden' : '' ); ?>>
                        <div class="cdl-cols-2 cdl-w-full">
                            <div class="codela-field">
                                <label><?php echo esc_html( $currency ? sprintf( __( 'Minimum Amount (%s)', 'codela-commerce-toolkit' ), $currency ) : __( 'Minimum Amount', 'codela-commerce-toolkit' ) ); ?></label>
                                <input type="number" name="min_amount" min="1" step="0.01" value="<?php echo esc_attr( $s['min_amount'] ); ?>">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Score', 'codela-commerce-toolkit' ); ?></label>
                                <input type="number" name="min_amount_score" min="0" max="100" value="<?php echo esc_attr( $s['min_amount_score'] ); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-fraud-rule-toggle">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Maximum amount violation', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'If the order amount is above the specified value.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="max_amount_enabled" value="1" <?php checked( ! empty( $s['max_amount_enabled'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col cdl-fraud-rule-fields <?php echo esc_attr( empty( $s['max_amount_enabled'] ) ? 'cdl-hidden' : '' ); ?>" id="cdl-row-max" <?php echo esc_attr( empty( $s['max_amount_enabled'] ) ? 'hidden' : '' ); ?>>
                        <div class="cdl-cols-2 cdl-w-full">
                            <div class="codela-field">
                                <label><?php echo esc_html( $currency ? sprintf( __( 'Maximum Amount (%s)', 'codela-commerce-toolkit' ), $currency ) : __( 'Maximum Amount', 'codela-commerce-toolkit' ) ); ?></label>
                                <input type="number" name="max_amount" min="0" step="0.01" value="<?php echo esc_attr( $s['max_amount'] ); ?>">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Score', 'codela-commerce-toolkit' ); ?></label>
                                <input type="number" name="max_amount_score" min="0" max="100" value="<?php echo esc_attr( $s['max_amount_score'] ); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="cdl-list-item cdl-fraud-rule-toggle">
                        <div class="cdl-list-info">
                            <strong><?php esc_html_e( 'Blocked countries', 'codela-commerce-toolkit' ); ?></strong>
                            <span><?php esc_html_e( 'Orders from the specified countries.', 'codela-commerce-toolkit' ); ?></span>
                        </div>
                        <label class="codela-switch">
                            <input type="checkbox" name="blocked_countries_enabled" value="1" <?php checked( ! empty( $s['blocked_countries_enabled'] ) ); ?>>
                            <span class="codela-slider"></span>
                        </label>
                    </div>
                    <div class="cdl-list-item cdl-list-item--col cdl-fraud-rule-fields <?php echo esc_attr( empty( $s['blocked_countries_enabled'] ) ? 'cdl-hidden' : '' ); ?>" id="cdl-row-countries" <?php echo esc_attr( empty( $s['blocked_countries_enabled'] ) ? 'hidden' : '' ); ?>>
                        <div class="cdl-cols-2 cdl-w-full">
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Country Codes (comma-separated)', 'codela-commerce-toolkit' ); ?></label>
                                <input type="text" name="blocked_countries" value="<?php echo esc_attr( $s['blocked_countries'] ); ?>" placeholder="TR, IR, RU">
                            </div>
                            <div class="codela-field">
                                <label><?php esc_html_e( 'Score', 'codela-commerce-toolkit' ); ?></label>
                                <input type="number" name="blocked_countries_score" min="0" max="100" value="<?php echo esc_attr( $s['blocked_countries_score'] ); ?>">
                            </div>
                        </div>
                    </div>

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

<?php codela_enqueue_inline_script( 'codela-inline-script-0773c7870c', codela_capture_output( static function() { ?>(function(){
    function bindToggle(toggleSelector, rowId) {
        var cb  = document.querySelector(toggleSelector);
        var row = document.getElementById(rowId);
        if (!cb || !row) return;
        var sync = function(){
            var isVisible = !!cb.checked;
            row.hidden = !isVisible;
            row.classList.toggle('cdl-hidden', !isVisible);
            row.style.display = isVisible ? '' : 'none';
            Array.prototype.forEach.call(row.querySelectorAll('input, select, textarea, button'), function(control){
                control.disabled = !isVisible;
            });
        };
        sync();
        cb.addEventListener('change', sync);
        cb.addEventListener('click', function(){ window.setTimeout(sync, 0); });
    }

    var rules = [
        { toggle: '[name="address_repeat_enabled"]', row: 'cdl-row-address' },
        { toggle: '[name="ip_repeat_enabled"]',      row: 'cdl-row-ip' },
        { toggle: '[name="min_amount_enabled"]',     row: 'cdl-row-min' },
        { toggle: '[name="max_amount_enabled"]',     row: 'cdl-row-max' },
        { toggle: '[name="blocked_countries_enabled"]', row: 'cdl-row-countries' },
    ];
    rules.forEach(function(r){
        bindToggle(r.toggle, r.row);
    });
    [
        { toggle: '[name="blacklist_enabled"]', row: 'cdl-row-blacklist' },
        { toggle: '[name="whitelist_enabled"]', row: 'cdl-row-whitelist' },
    ].forEach(function(r){
        bindToggle(r.toggle, r.row);
    });
})();<?php } )  ); ?>
