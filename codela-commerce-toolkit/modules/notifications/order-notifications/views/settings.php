<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Admin view template uses local variables.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- This view only reads admin redirect flags; saving is handled by nonce-protected admin-post actions.

$settings = class_exists( '\Codela\Modules\Notifications\Module' )
    ? \Codela\Modules\Notifications\Module::get_order_notification_settings()
    : [];
$events = class_exists( '\Codela\Modules\Notifications\Module' )
    ? \Codela\Modules\Notifications\Module::get_order_notification_event_map()
    : [];

$channel_can_send = static function( string $slug ): bool {
    return function_exists( 'codela_can_use_module_tier' )
        ? codela_can_use_module_tier( $slug )
        : false;
};

$build_channel = static function( string $slug, string $label, string $icon ) use ( $settings, $channel_can_send ): array {
    $can_send = $channel_can_send( $slug );
    $active   = function_exists( 'codela_is_module_active' ) && codela_is_module_active( $slug );
    $ready    = $can_send && $active;
    $notice   = '';

    if ( ! $can_send ) {
        $notice = sprintf(
            /* translators: %s: notification channel label. */
            __( '%s requires Pro. Upgrade before this channel can send order notifications.', 'codela-commerce-toolkit' ),
            $label
        );
    } elseif ( ! $active ) {
        $notice = sprintf(
            /* translators: %s: notification channel label. */
            __( '%s is inactive. Enable this module before order notifications can be sent.', 'codela-commerce-toolkit' ),
            $label
        );
    }

    return [
        'label'     => $label,
        'icon'      => $icon,
        'can_send'  => $can_send,
        'active'    => $active,
        'ready'     => $ready,
        'notice'    => $notice,
        'templates' => $settings['templates'][ $slug ] ?? [],
        'enabled'   => $settings['enabled_events'][ $slug ] ?? [],
    ];
};

$channels = [
    'whatsapp' => $build_channel( 'whatsapp', __( 'WhatsApp', 'codela-commerce-toolkit' ), 'whatsapp' ),
    'sms'      => $build_channel( 'sms', __( 'SMS', 'codela-commerce-toolkit' ), 'message-circle' ),
];

$template_variables = [ 'order_id', 'customer_name', 'order_total', 'order_items', 'site_name' ];

?>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-flex-col cdl-settings-form">
    <input type="hidden" name="action" value="codela_save_module_settings">
    <input type="hidden" name="codela_module_slug" value="order-notifications">
    <?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>

    <div id="cdl-submodule-settings-wrap" data-slug="order-notifications" class="cdl-flex-col cdl-gap-4">

        <div class="cdl-info-banner">
            <span class="cdl-info-icon">
                <?php echo wp_kses_post( codela_render_icon( 'bell-ring' ) ); ?>
            </span>
            <div class="cdl-info-text">
                <strong><?php esc_html_e( 'Order notification templates', 'codela-commerce-toolkit' ); ?></strong>
                <span><?php esc_html_e( 'WooCommerce email templates stay in WooCommerce. This screen only manages Codela SMS and WhatsApp messages for order lifecycle events.', 'codela-commerce-toolkit' ); ?></span>
            </div>
        </div>

        <div class="codela-card">
            <div class="codela-card-head">
                <div class="cdl-card-head-row">
                    <span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'template' ) ); ?></span>
                    <div class="cdl-card-head-text">
                        <h3><?php esc_html_e( 'Events and templates', 'codela-commerce-toolkit' ); ?></h3>
                        <span class="cdl-sub"><?php esc_html_e( 'Template', 'codela-commerce-toolkit' ); ?></span>
                    </div>
                </div>
            </div>
            <div class="codela-card-body cdl-flex-col cdl-gap-3">
                <?php foreach ( $events as $event_key => $event ) : ?>
                <div class="codela-card cdl-order-notification-card" data-event="<?php echo esc_attr( $event_key ); ?>">
                    <div class="codela-card-head">
                        <div class="cdl-card-head-row">
                            <div class="cdl-card-head-text">
                                <h3><?php echo esc_html( $event['label'] ?? $event_key ); ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="codela-card-body cdl-p-0">
                        <div class="cdl-list-group">
                            <div class="cdl-list-item cdl-list-item--col">
                                <div class="cdl-cols-2 cdl-w-full">
                                    <?php foreach ( $channels as $channel_key => $channel ) :
                                        $template = (string) ( $channel['templates'][ $event_key ] ?? '' );
                                        $is_on    = in_array( $event_key, (array) $channel['enabled'], true );
                                        $readonly = empty( $channel['ready'] );
                                        $display_on = $is_on && ! $readonly;
                                    ?>
                                    <div class="codela-field cdl-w-full" style="<?php echo esc_attr( $readonly ? 'opacity:.68;' : '' ); ?>">
                                        <?php if ( $readonly ) : ?>
                                            <input type="hidden" name="preserve_channels[<?php echo esc_attr( $channel_key ); ?>]" value="1">
                                        <?php endif; ?>
                                        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:8px;">
                                            <label style="display:flex;align-items:center;gap:8px;margin:0;">
                                                <?php echo wp_kses_post( codela_render_icon( $channel['icon'] ) ); ?>
                                                <?php echo esc_html( $channel['label'] ); ?>
                                                <?php if ( $readonly ) : ?>
                                                    <span class="codela-badge <?php echo esc_attr( $channel['can_send'] ? 'codela-badge-passive' : 'codela-badge-pro' ); ?>">
                                                        <?php echo esc_html( $channel['can_send'] ? __( 'Inactive', 'codela-commerce-toolkit' ) : __( 'Unavailable', 'codela-commerce-toolkit' ) ); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </label>
                                            <label class="codela-switch">
                                                <input type="checkbox" name="enabled_events[<?php echo esc_attr( $channel_key ); ?>][]" value="<?php echo esc_attr( $event_key ); ?>" <?php checked( $display_on ); ?> <?php disabled( $readonly ); ?>>
                                                <span class="codela-slider"></span>
                                            </label>
                                        </div>
                                        <textarea class="cdl-order-template" data-channel="<?php echo esc_attr( $channel_key ); ?>" name="templates[<?php echo esc_attr( $channel_key ); ?>][<?php echo esc_attr( $event_key ); ?>]" rows="<?php echo esc_attr( 'sms' === $channel_key ? '3' : '5' ); ?>"<?php if ( $readonly ) : ?> readonly="readonly"<?php endif; ?>><?php echo esc_textarea( $template ); ?></textarea>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="cdl-template-recipient">
                                    <?php echo wp_kses_post( codela_render_template_audience_badge( $event['recipient_type'] ?? '' ) ); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <div class="cdl-template-vars">
                    <span class="cdl-template-vars__label"><?php esc_html_e( 'Available variables:', 'codela-commerce-toolkit' ); ?></span>
                    <span class="cdl-template-vars__codes">
                        <?php foreach ( $template_variables as $variable ) : ?>
                            <code>{<?php echo esc_html( $variable ); ?>}</code>
                        <?php endforeach; ?>
                    </span>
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
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound,WordPress.Security.NonceVerification.Recommended ?>
