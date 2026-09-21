<?php
namespace Codela\System\CodelaBrain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PolicyEngine {

    private const OPTION_KEY = 'codela_brain_policies';

    public static function get_module_policy( string $module ): array {
        $module   = sanitize_key( $module );
        $policies          = self::get_policies();
        $policy            = is_array( $policies[ $module ] ?? null ) ? $policies[ $module ] : [];
        $autonomy_enabled  = self::is_autonomy_enabled();
        $mode              = $autonomy_enabled && self::supports_safe_fixes( $module ) ? 'autopilot' : self::get_default_mode( $module );
        $requested_mode    = $mode;

        return [
            'module'           => $module,
            'mode'             => $mode,
            'requested_mode'   => $requested_mode,
            'mode_label'       => self::get_mode_label( $mode ),
            'autonomy_enabled' => $autonomy_enabled,
            'can_pause'        => ! empty( $policy['can_pause'] ) || in_array( $module, [ 'webhooks', 'notifications' ], true ),
            'can_resume'       => ! empty( $policy['can_resume'] ) || in_array( $module, [ 'webhooks', 'notifications' ], true ),
            'can_fallback'     => ! empty( $policy['can_fallback'] ) || 'notifications' === $module,
            'can_notify'       => ! isset( $policy['can_notify'] ) || (bool) $policy['can_notify'],
        ];
    }

    public static function is_autonomy_enabled(): bool {
        $settings = get_option( 'codela_settings', [] );

        return is_array( $settings ) && ! empty( $settings['brain_autonomy_enabled'] );
    }

    public static function get_mode_label( string $mode ): string {
        switch ( sanitize_key( $mode ) ) {
            case 'autopilot':
                return __( 'Safe fixes', 'codela-commerce-toolkit' );
            case 'assist':
                return __( 'Recommendation only', 'codela-commerce-toolkit' );
            default:
                return __( 'Observe only', 'codela-commerce-toolkit' );
        }
    }

    public static function set_module_policy( string $module, array $policy ): array {
        $module = sanitize_key( $module );
        if ( '' === $module ) {
            return [];
        }

        $mode = sanitize_key( (string) ( $policy['mode'] ?? self::get_default_mode( $module ) ) );
        if ( ! in_array( $mode, [ 'notify_only', 'assist', 'autopilot' ], true ) ) {
            $mode = self::get_default_mode( $module );
        }

        $policies = self::get_policies();
        $current  = is_array( $policies[ $module ] ?? null ) ? $policies[ $module ] : [];

        $policies[ $module ] = array_merge(
            $current,
            [
                'mode'         => $mode,
                'can_pause'    => array_key_exists( 'can_pause', $policy ) ? (bool) $policy['can_pause'] : ! empty( $current['can_pause'] ),
                'can_resume'   => array_key_exists( 'can_resume', $policy ) ? (bool) $policy['can_resume'] : ! empty( $current['can_resume'] ),
                'can_fallback' => array_key_exists( 'can_fallback', $policy ) ? (bool) $policy['can_fallback'] : ! empty( $current['can_fallback'] ),
                'can_notify'   => array_key_exists( 'can_notify', $policy ) ? (bool) $policy['can_notify'] : ( ! isset( $current['can_notify'] ) || (bool) $current['can_notify'] ),
                'updated_at'   => time(),
            ]
        );

        update_option( self::OPTION_KEY, $policies, false );

        return self::get_module_policy( $module );
    }

    private static function get_policies(): array {
        $stored = get_option( self::OPTION_KEY, [] );

        return is_array( $stored ) ? $stored : [];
    }

    private static function get_default_mode( string $module ): string {
        $module = sanitize_key( $module );

        if ( in_array(
            $module,
            [
                'webhooks',
                'notifications',
                'cart-recovery',
                'payment-reminder',
                'delay-monitor',
                'cargo-tracking',
                'eft-notify',
                'helpdesk',
                'kvkk',
                'quote-pdf',
                'review-request',
                'stock-alert',
                'live-visitor',
                'marketplace-sync',
                'invoice-pdf',
                'accounting-export',
                'address',
                'gift-wrap',
            ],
            true
        ) ) {
            return 'assist';
        }

        return 'notify_only';
    }

    private static function supports_safe_fixes( string $module ): bool {
        return 'assist' === self::get_default_mode( $module );
    }
}
