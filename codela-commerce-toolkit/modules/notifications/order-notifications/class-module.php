<?php
namespace Codela\Modules\OrderNotifications;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'order-notifications';

    public function init() {
        // Settings-only module. Runtime delivery stays in SMS/WhatsApp modules.
    }

    protected function defaults(): array {
        return class_exists( '\Codela\Modules\Notifications\Module' )
            ? \Codela\Modules\Notifications\Module::get_order_notification_defaults()
            : [];
    }

    public function get_settings(): array {
        return class_exists( '\Codela\Modules\Notifications\Module' )
            ? \Codela\Modules\Notifications\Module::get_order_notification_settings()
            : $this->defaults();
    }

    public function handle_save_settings(): void {
        // Explicit nonce check at handler entry (dispatcher also verifies — defense in depth).
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $raw_settings = [
                'notify_customer'  => [],
                'enabled_events'   => [],
                'templates'        => [],
                'preserve_channels' => [],
            ];

            foreach ( [ 'whatsapp', 'sms' ] as $channel ) {
                if ( isset( $_POST['notify_customer'][ $channel ] ) ) {
                    $raw_settings['notify_customer'][ $channel ] = absint( wp_unslash( $_POST['notify_customer'][ $channel ] ) );
                }

                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every event key is sanitized in the loop below.
                $enabled_events = isset( $_POST['enabled_events'][ $channel ] ) ? (array) wp_unslash( $_POST['enabled_events'][ $channel ] ) : [];
                foreach ( $enabled_events as $event_key ) {
                    if ( ! is_scalar( $event_key ) ) {
                        continue;
                    }
                    $event_key = sanitize_key( (string) $event_key );
                    if ( '' !== $event_key ) {
                        $raw_settings['enabled_events'][ $channel ][] = $event_key;
                    }
                }

                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every template key and value is sanitized in the loop below.
                $templates = isset( $_POST['templates'][ $channel ] ) ? (array) wp_unslash( $_POST['templates'][ $channel ] ) : [];
                foreach ( $templates as $event_key => $template ) {
                    if ( ! is_string( $template ) ) {
                        continue;
                    }
                    $event_key = sanitize_key( (string) $event_key );
                    if ( '' !== $event_key ) {
                        $raw_settings['templates'][ $channel ][ $event_key ] = sanitize_textarea_field( $template );
                    }
                }

                if ( isset( $_POST['preserve_channels'][ $channel ] ) ) {
                    $raw_settings['preserve_channels'][ $channel ] = 1;
                }
            }

            $settings = \Codela\Modules\Notifications\Module::sanitize_order_notification_settings_for_save( $raw_settings );
            \Codela\Modules\Notifications\Module::save_sanitized_order_notification_settings( $settings );
        }

        $this->redirect_back( 'codela-order-notifications', [ 'updated' => '1' ] );
    }
}
