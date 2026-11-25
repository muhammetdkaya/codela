<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Advisory copy is self-evident.
namespace Codela\System\CodelaBrain\Providers;

use Codela\System\CodelaBrain\Brain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Surfaces a Brain nudge when the store COLLECTS customer identity numbers but
 * is NOT encrypting them. Clears itself once encryption is turned on (or the
 * store stops collecting identity, or the owner dismisses it). Links to the
 * Security setup wizard.
 */
class IdentityAdvisoryProvider {

    public static function get_tasks( int $limit = 20 ): array {
        // Checkout identity configuration is not an active collection surface without WooCommerce.
        if ( ! class_exists( 'WooCommerce' ) || self::encryption_on() || ! self::collects_identity() ) {
            return [];
        }

        $task = self::build_task();
        if ( Brain::is_task_resolved( (string) $task['id'], $task ) ) {
            return [];
        }
        return [ $task ];
    }

    private static function encryption_on(): bool {
        return function_exists( 'codela_identity_encrypted_writes_enabled' )
            && codela_identity_encrypted_writes_enabled();
    }

    private static function collects_identity(): bool {
        $cfg = get_option( 'codela_checkout_pro_settings', null );
        if ( function_exists( 'codela_b64_unserialize' ) ) {
            $cfg = codela_b64_unserialize( $cfg );
        }
        return is_array( $cfg ) && ! empty( $cfg['billing_show_personal_id'] );
    }

    private static function security_url(): string {
        return function_exists( 'codela_suite_admin_url' )
            ? codela_suite_admin_url( 'settings', [ 'tab' => 'security' ] )
            : admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=security' );
    }

    private static function build_task(): array {
        $url = self::security_url();
        return [
            'id'           => 'brain_identity_encryption_off',
            'module'       => 'checkout-pro',
            'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
            'title'        => __( 'Identity encryption is off', 'codela-commerce-toolkit' ),
            'desc'         => __( 'Your store collects customer identity numbers but stores them in plain text. Turn on encryption to protect them.', 'codela-commerce-toolkit' ),
            'time'         => '',
            'last_seen_ts' => time(),
            'color'        => 'var(--cdl-red)',
            'icon'         => 'lock',
            'reason'       => __( 'Encrypted new-write is disabled while identity collection is active.', 'codela-commerce-toolkit' ),
            'impact'       => __( 'If the site files or database are exposed, identity numbers would be readable in plain text.', 'codela-commerce-toolkit' ),
            'suggestion'   => __( 'Open Security settings and run the one-time setup wizard.', 'codela-commerce-toolkit' ),
            'confidence'   => 0.9,
            'source'       => __( 'Identity protection', 'codela-commerce-toolkit' ),
            'severity'     => 'critical',
            'category'     => 'privacy',
            'root_cause'   => 'identity_encryption_off',
            'metrics'      => [ 'count' => 1 ],
            'actions'      => [
                [ 'type' => 'primary', 'action' => 'open_url', 'payload' => [ 'url' => esc_url_raw( $url ) ], 'label' => __( 'Set up', 'codela-commerce-toolkit' ), 'icon' => 'lock' ],
                [ 'type' => 'secondary', 'action' => 'resolve_log_item', 'payload' => [ 'module' => 'checkout-pro', 'object_id' => 0, 'task_key' => 'brain_identity_encryption_off', 'title' => __( 'Identity encryption', 'codela-commerce-toolkit' ), 'admin_url' => esc_url_raw( $url ) ], 'label' => __( 'Dismiss', 'codela-commerce-toolkit' ), 'icon' => 'check' ],
            ],
        ];
    }
}
