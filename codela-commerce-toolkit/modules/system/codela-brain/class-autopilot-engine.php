<?php
namespace Codela\System\CodelaBrain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AutopilotEngine {

    private const EVENTS_OPTION_KEY = 'codela_brain_autopilot_events';
    private const STATES_OPTION_KEY = 'codela_brain_autopilot_states';
    private const LAST_OPTION_KEY   = 'codela_brain_autopilot_last_decisions';
    private const ALERT_OPTION_KEY  = 'codela_brain_autopilot_admin_alerts';
    private const MAX_EVENTS        = 80;
    private const DEDUPE_TTL        = 21600;

    public static function register_hooks(): void {
        add_action( 'codela_brain_health_snapshot_refreshed', [ __CLASS__, 'run_from_snapshot' ] );
    }

    public static function run_from_snapshot( array $snapshot ): array {
        $modules = is_array( $snapshot['modules'] ?? null ) ? $snapshot['modules'] : [];
        $events  = [];

        foreach ( $modules as $module ) {
            if ( ! is_array( $module ) ) {
                continue;
            }

            if ( 'healthy' === sanitize_key( (string) ( $module['state'] ?? 'unknown' ) ) ) {
                // Module is healthy: clear any "already alerted" markers so a future
                // failure is allowed to notify once again (state-transition based).
                self::clear_module_alerts( sanitize_key( (string) ( $module['module'] ?? '' ) ) );

                $recovery = self::build_recovery_decision( $module );
                if ( ! empty( $recovery ) && self::should_record( $recovery ) ) {
                    $events[] = self::record_event( $recovery );
                }
                continue;
            }

            if ( ! empty( $module['suppress_autopilot_event'] ) ) {
                continue;
            }

            $decision = self::build_decision( $module );
            if ( empty( $decision ) || ! self::should_record( $decision ) ) {
                continue;
            }

            $events[] = self::record_event( $decision );
        }

        return array_values( array_filter( $events ) );
    }

    public static function get_events( int $limit = 20 ): array {
        $limit  = max( 1, min( 80, $limit ) );
        $events = get_option( self::EVENTS_OPTION_KEY, [] );

        if ( ! is_array( $events ) ) {
            return [];
        }

        return array_slice( array_values( $events ), 0, $limit );
    }

    public static function get_summary(): array {
        $events = self::get_events( 20 );
        $states = self::get_states();
        $counts = [
            'total'    => count( $events ),
            'critical' => 0,
            'warning'  => 0,
            'info'     => 0,
        ];

        foreach ( $events as $event ) {
            if ( ! is_array( $event ) ) {
                continue;
            }

            $severity = sanitize_key( (string) ( $event['severity'] ?? 'info' ) );
            if ( ! isset( $counts[ $severity ] ) ) {
                $severity = 'info';
            }

            $counts[ $severity ]++;
        }

        return [
            'counts' => $counts,
            'latest' => $events[0] ?? [],
            'events' => array_slice( $events, 0, 5 ),
            'states' => $states,
        ];
    }

    public static function get_states(): array {
        $states = get_option( self::STATES_OPTION_KEY, [] );

        return is_array( $states ) ? $states : [];
    }

    public static function get_module_state( string $module ): array {
        $module = sanitize_key( $module );
        $states = self::get_states();
        $state  = is_array( $states[ $module ] ?? null ) ? $states[ $module ] : [];

        if ( empty( $state ) ) {
            return [];
        }

        $expires_at = absint( $state['expires_at'] ?? 0 );
        if ( $expires_at > 0 && $expires_at < time() ) {
            self::clear_module_state( $module );
            return [];
        }

        return $state;
    }

    public static function is_action_active( string $module, string $action, string $required_mode = '' ): bool {
        $state = self::get_module_state( $module );
        if ( empty( $state ) ) {
            return false;
        }

        if ( sanitize_key( (string) ( $state['action'] ?? '' ) ) !== sanitize_key( $action ) ) {
            return false;
        }

        if ( '' !== $required_mode && sanitize_key( (string) ( $state['policy_mode'] ?? '' ) ) !== sanitize_key( $required_mode ) ) {
            return false;
        }

        return true;
    }

    public static function record_runtime_event( array $event ): array {
        $event = array_merge(
            [
                'module'       => 'codela-brain',
                'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
                'state'        => 'runtime',
                'policy_mode'  => 'assist',
                'action'       => 'runtime_event',
                'severity'     => 'info',
                'summary'      => '',
                'message'      => __( 'Brain recorded a runtime decision event.', 'codela-commerce-toolkit' ),
                'applied'      => true,
                'created_at'   => time(),
            ],
            $event
        );

        return self::record_event( $event );
    }

    private static function build_recovery_decision( array $module ): array {
        $slug = sanitize_key( (string) ( $module['module'] ?? '' ) );
        if ( '' === $slug ) {
            return [];
        }

        $previous = self::get_module_state( $slug );
        if ( empty( $previous ) ) {
            return [];
        }

        $previous_action = sanitize_key( (string) ( $previous['action'] ?? '' ) );
        if ( ! in_array( $previous_action, [ 'pause_candidate', 'fallback_candidate', 'degraded_watch', 'watch_delivery', 'admin_review_required' ], true ) ) {
            return [];
        }

        $policy = is_array( $module['policy'] ?? null ) ? $module['policy'] : [];
        $mode   = sanitize_key( (string) ( $policy['mode'] ?? ( $previous['policy_mode'] ?? 'notify_only' ) ) );

        return [
            'module'       => $slug,
            'module_label' => sanitize_text_field( (string) ( $module['label'] ?? ( $previous['module_label'] ?? $slug ) ) ),
            'state'        => 'healthy',
            'policy_mode'  => $mode,
            'summary'      => sanitize_text_field( (string) ( $module['summary'] ?? __( 'Latest verification passed.', 'codela-commerce-toolkit' ) ) ),
            'action'       => 'recovered',
            'severity'     => 'info',
            'message'      => __( 'Brain saw the module recover and cleared the previous safe fix state.', 'codela-commerce-toolkit' ),
            'applied'      => true,
            'created_at'   => time(),
        ];
    }

    private static function build_decision( array $module ): array {
        $slug    = sanitize_key( (string) ( $module['module'] ?? '' ) );
        $state   = sanitize_key( (string) ( $module['state'] ?? 'unknown' ) );
        $policy  = is_array( $module['policy'] ?? null ) ? $module['policy'] : [];
        $mode    = sanitize_key( (string) ( $policy['mode'] ?? 'notify_only' ) );
        $label   = sanitize_text_field( (string) ( $module['label'] ?? $slug ) );
        $summary = sanitize_text_field( (string) ( $module['summary'] ?? '' ) );

        if ( '' === $slug || 'healthy' === $state ) {
            return [];
        }

        $decision = [
            'module'       => $slug,
            'module_label' => $label,
            'state'        => $state,
            'policy_mode'  => $mode,
            'summary'      => $summary,
            'action'       => 'observe',
            'severity'     => 'info',
            'message'      => __( 'Brain recorded the signal and kept the module in observation mode.', 'codela-commerce-toolkit' ),
            'applied'      => false,
            'created_at'   => time(),
        ];

        if ( 'unknown' === $state ) {
            $decision['action']   = 'verification_required';
            $decision['severity'] = 'info';
            $decision['message']  = __( 'Brain needs runtime evidence before treating this module as healthy.', 'codela-commerce-toolkit' );
            return $decision;
        }

        if ( 'notify_only' === $mode ) {
            $decision['action']   = 'admin_review_required';
            $decision['severity'] = 'critical' === $state ? 'critical' : 'warning';
            $decision['message']  = __( 'Policy is set to notify only, so Brain will not change module behavior automatically.', 'codela-commerce-toolkit' );
            return $decision;
        }

        if ( 'notifications' === $slug ) {
            return self::build_notifications_decision( $decision, $module, $policy );
        }

        if ( 'webhooks' === $slug ) {
            return self::build_webhooks_decision( $decision, $module, $policy );
        }

        if ( in_array( $slug, [ 'cart-recovery', 'payment-reminder', 'delay-monitor', 'review-request', 'marketplace-sync' ], true ) ) {
            return self::build_scheduler_decision( $decision, $module );
        }

        if ( in_array( $slug, [ 'cargo-tracking', 'eft-notify', 'quote-pdf', 'stock-alert', 'live-visitor', 'invoice-pdf', 'accounting-export', 'address', 'gift-wrap' ], true ) ) {
            return self::build_operations_decision( $decision, $module );
        }

        if ( 'helpdesk' === $slug ) {
            return self::build_helpdesk_decision( $decision, $module );
        }

        if ( 'kvkk' === $slug ) {
            return self::build_compliance_decision( $decision, $module );
        }

        $decision['action']   = 'admin_review_required';
        $decision['severity'] = 'critical' === $state ? 'critical' : 'warning';
        $decision['message']  = __( 'Brain does not have a safe fix playbook for this module yet.', 'codela-commerce-toolkit' );

        return $decision;
    }

    private static function build_scheduler_decision( array $decision, array $module ): array {
        $state = sanitize_key( (string) ( $module['state'] ?? 'unknown' ) );

        if ( 'critical' === $state ) {
            $decision['action']   = 'scheduler_repair_required';
            $decision['severity'] = 'critical';
            $decision['message']  = __( 'Brain found a background scheduler problem and marked the module for immediate repair.', 'codela-commerce-toolkit' );
            $decision             = self::maybe_repair_scheduler( $decision );
            return $decision;
        }

        $decision['action']   = 'runtime_watch';
        $decision['severity'] = 'warning';
        $decision['message']  = __( 'Brain found weak runtime evidence and will keep watching this scheduled module.', 'codela-commerce-toolkit' );

        return $decision;
    }

    private static function maybe_repair_scheduler( array $decision ): array {
        $module = sanitize_key( (string) ( $decision['module'] ?? '' ) );
        $mode   = sanitize_key( (string) ( $decision['policy_mode'] ?? 'notify_only' ) );

        if ( 'autopilot' !== $mode || ! class_exists( __NAMESPACE__ . '\PolicyEngine' ) || ! PolicyEngine::is_autonomy_enabled() ) {
            return $decision;
        }

        $profile = self::get_scheduler_profile( $module );
        if ( empty( $profile['hook'] ) || empty( $profile['recurrence'] ) ) {
            return $decision;
        }

        $hook = sanitize_key( (string) $profile['hook'] );
        if ( wp_next_scheduled( $hook ) ) {
            $decision['action']   = 'scheduler_already_active';
            $decision['severity'] = 'info';
            $decision['message']  = __( 'Brain rechecked the scheduler and found it already active.', 'codela-commerce-toolkit' );
            $decision['applied']  = true;
            return $decision;
        }

        self::ensure_cron_schedule_support( sanitize_key( (string) $profile['recurrence'] ) );

        $scheduled = wp_schedule_event( time() + MINUTE_IN_SECONDS, sanitize_key( (string) $profile['recurrence'] ), $hook );
        if ( false === $scheduled || is_wp_error( $scheduled ) ) {
            $decision['action']   = 'scheduler_repair_failed';
            $decision['severity'] = 'critical';
            $decision['message']  = __( 'Brain tried to restore the missing scheduler, but WordPress did not accept the schedule event.', 'codela-commerce-toolkit' );
            $decision['applied']  = false;
            return $decision;
        }

        $decision['action']   = 'scheduler_repaired';
        $decision['severity'] = 'info';
        $decision['message']  = __( 'Brain restored the missing background scheduler automatically.', 'codela-commerce-toolkit' );
        $decision['applied']  = true;

        return $decision;
    }

    private static function get_scheduler_profile( string $module ): array {
        switch ( sanitize_key( $module ) ) {
            case 'cart-recovery':
                return [
                    'hook'       => 'codela_cart_recovery_cron',
                    'recurrence' => 'codela_15min',
                ];
            case 'payment-reminder':
                return [
                    'hook'       => 'codela_payment_reminder_run',
                    'recurrence' => 'hourly',
                ];
            case 'delay-monitor':
                $settings = self::get_module_settings( 'delay-monitor' );
                $interval = sanitize_key( (string) ( $settings['check_interval'] ?? 'daily' ) );
                return [
                    'hook'       => 'codela_delay_monitor_scan',
                    'recurrence' => 'twicedaily' === $interval ? 'codela_twice_daily' : ( 'hourly' === $interval ? 'hourly' : 'daily' ),
                ];
            case 'review-request':
                return [
                    'hook'       => 'codela_review_request_run',
                    'recurrence' => 'daily',
                ];
            case 'marketplace-sync':
                return [
                    'hook'       => 'codela_marketplace_sync_cron',
                    'recurrence' => 'codela_hourly',
                ];
            default:
                return [];
        }
    }

    private static function ensure_cron_schedule_support( string $recurrence ): void {
        if ( ! in_array( $recurrence, [ 'codela_15min', 'codela_twice_daily', 'codela_hourly' ], true ) ) {
            return;
        }

        add_filter(
            'cron_schedules',
            static function( array $schedules ) use ( $recurrence ): array {
                if ( 'codela_15min' === $recurrence && ! isset( $schedules['codela_15min'] ) ) {
                    $schedules['codela_15min'] = [
                        'interval' => 15 * MINUTE_IN_SECONDS,
                        'display'  => __( 'Every 15 minutes', 'codela-commerce-toolkit' ),
                    ];
                }

                if ( 'codela_twice_daily' === $recurrence && ! isset( $schedules['codela_twice_daily'] ) ) {
                    $schedules['codela_twice_daily'] = [
                        'interval' => 12 * HOUR_IN_SECONDS,
                        'display'  => __( 'Twice Daily', 'codela-commerce-toolkit' ),
                    ];
                }

                if ( 'codela_hourly' === $recurrence && ! isset( $schedules['codela_hourly'] ) ) {
                    $schedules['codela_hourly'] = [
                        'interval' => HOUR_IN_SECONDS,
                        'display'  => __( 'Codela Hourly', 'codela-commerce-toolkit' ),
                    ];
                }

                return $schedules;
            }
        );
    }

    private static function get_module_settings( string $slug ): array {
        $option_key = 'codela_' . str_replace( '-', '_', sanitize_key( $slug ) ) . '_settings';
        $raw        = get_option( $option_key, null );

        if ( function_exists( 'codela_b64_unserialize' ) ) {
            $raw = codela_b64_unserialize( $raw );
        }

        return is_array( $raw ) && function_exists( 'codela_sanitize_settings' ) ? codela_sanitize_settings( $raw ) : ( is_array( $raw ) ? $raw : [] );
    }

    private static function build_operations_decision( array $decision, array $module ): array {
        $state = sanitize_key( (string) ( $module['state'] ?? 'unknown' ) );

        if ( 'critical' === $state ) {
            $decision['action']   = 'operation_blocker';
            $decision['severity'] = 'critical';
            $decision['message']  = __( 'Brain found an operational blocker and flagged the module for administrator action.', 'codela-commerce-toolkit' );
            return $decision;
        }

        $decision['action']   = 'configuration_review';
        $decision['severity'] = 'warning';
        $decision['message']  = __( 'Brain found an operations module that is configured but still needs stronger runtime evidence.', 'codela-commerce-toolkit' );

        return $decision;
    }

    private static function build_helpdesk_decision( array $decision, array $module ): array {
        $state = sanitize_key( (string) ( $module['state'] ?? 'unknown' ) );

        $decision['action']   = 'support_backlog_review';
        $decision['severity'] = 'critical' === $state ? 'critical' : 'warning';
        $decision['message']  = __( 'Brain found support inbox signals that need administrator review before customer replies stall.', 'codela-commerce-toolkit' );

        return $decision;
    }

    private static function build_compliance_decision( array $decision, array $module ): array {
        $state = sanitize_key( (string) ( $module['state'] ?? 'unknown' ) );

        $decision['action']   = 'compliance_review';
        $decision['severity'] = 'critical' === $state ? 'critical' : 'warning';
        $decision['message']  = __( 'Brain found consent or agreement evidence that should be reviewed before checkout compliance is trusted.', 'codela-commerce-toolkit' );

        return $decision;
    }

    private static function build_notifications_decision( array $decision, array $module, array $policy ): array {
        $state = sanitize_key( (string) ( $module['state'] ?? 'unknown' ) );

        if ( 'critical' === $state ) {
            $decision['action']   = ! empty( $policy['can_fallback'] ) ? 'fallback_candidate' : 'admin_review_required';
            $decision['severity'] = 'critical';
            $decision['message']  = ! empty( $policy['can_fallback'] )
                ? __( 'Brain found notification delivery degraded and prepared a fallback decision for administrator review.', 'codela-commerce-toolkit' )
                : __( 'Brain found notification delivery degraded but fallback is not allowed by policy.', 'codela-commerce-toolkit' );
            return $decision;
        }

        $decision['action']   = 'watch_delivery';
        $decision['severity'] = 'warning';
        $decision['message']  = __( 'Brain will keep watching notification delivery before recommending a fallback.', 'codela-commerce-toolkit' );

        return $decision;
    }

    private static function build_webhooks_decision( array $decision, array $module, array $policy ): array {
        $state = sanitize_key( (string) ( $module['state'] ?? 'unknown' ) );

        if ( 'critical' === $state ) {
            $decision['action']   = ! empty( $policy['can_pause'] ) ? 'pause_candidate' : 'admin_review_required';
            $decision['severity'] = 'critical';
            $decision['message']  = ! empty( $policy['can_pause'] )
                ? __( 'Brain found repeated webhook failures and marked the flow as a pause candidate.', 'codela-commerce-toolkit' )
                : __( 'Brain found repeated webhook failures but pause is not allowed by policy.', 'codela-commerce-toolkit' );
            return $decision;
        }

        $decision['action']   = 'degraded_watch';
        $decision['severity'] = 'warning';
        $decision['message']  = __( 'Brain marked webhook automation as degraded and will wait for stronger evidence before recommending a pause.', 'codela-commerce-toolkit' );

        return $decision;
    }

    private static function should_record( array $decision ): bool {
        $fingerprint = self::get_fingerprint( $decision );
        $last        = get_option( self::LAST_OPTION_KEY, [] );

        if ( is_array( $last[ $fingerprint ] ?? null ) ) {
            $last_seen = absint( $last[ $fingerprint ]['created_at'] ?? 0 );
            if ( $last_seen > ( time() - self::DEDUPE_TTL ) ) {
                return false;
            }
        }

        $last[ $fingerprint ] = [
            'created_at' => time(),
        ];

        update_option( self::LAST_OPTION_KEY, self::trim_last_decisions( $last ), false );

        return true;
    }

    private static function record_event( array $decision ): array {
        $event = [
            'id'           => self::get_fingerprint( $decision ) . '_' . time(),
            'created_at'   => absint( $decision['created_at'] ?? time() ),
            'module'       => sanitize_key( (string) ( $decision['module'] ?? '' ) ),
            'module_label' => sanitize_text_field( (string) ( $decision['module_label'] ?? '' ) ),
            'state'        => sanitize_key( (string) ( $decision['state'] ?? 'unknown' ) ),
            'policy_mode'  => sanitize_key( (string) ( $decision['policy_mode'] ?? 'notify_only' ) ),
            'action'       => sanitize_key( (string) ( $decision['action'] ?? 'observe' ) ),
            'severity'     => sanitize_key( (string) ( $decision['severity'] ?? 'info' ) ),
            'summary'      => sanitize_text_field( (string) ( $decision['summary'] ?? '' ) ),
            'message'      => sanitize_text_field( (string) ( $decision['message'] ?? '' ) ),
            'applied'      => ! empty( $decision['applied'] ),
        ];

        $events = get_option( self::EVENTS_OPTION_KEY, [] );
        $events = is_array( $events ) ? array_values( $events ) : [];
        array_unshift( $events, $event );
        $events = array_slice( $events, 0, self::MAX_EVENTS );

        update_option( self::EVENTS_OPTION_KEY, $events, false );
        self::update_module_state( $event );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'codela-brain', 'autopilot_decision', null, [
                'title'        => __( 'Brain decision recorded', 'codela-commerce-toolkit' ),
                'message'      => $event['message'],
                'severity'     => $event['severity'],
                'category'     => 'automation',
                'needs_action' => 'info' === $event['severity'] ? 0 : 1,
                'status'       => $event['action'],
                'module'       => $event['module'],
                'policy_mode'  => $event['policy_mode'],
            ] );
        }

        self::maybe_notify_admin( $event );

        if ( function_exists( 'codela_bump_brain_cache_version' ) ) {
            codela_bump_brain_cache_version();
        }

        return $event;
    }

    private static function maybe_notify_admin( array $event ): void {
        $severity = sanitize_key( (string) ( $event['severity'] ?? 'info' ) );
        if ( ! in_array( $severity, [ 'warning', 'critical' ], true ) ) {
            return;
        }

        // Admin email preferences (configured from the Brain Assistance popup).
        $prefs = self::get_admin_email_preferences();
        if ( ! $prefs['enabled'] ) {
            return;
        }
        if ( 'critical' === $prefs['min_severity'] && 'critical' !== $severity ) {
            return;
        }

        // Configuration nags and passive "watch" decisions stay in the inbox only;
        // email is reserved for genuine runtime failures the admin must act on.
        if ( self::is_low_signal_decision( $event ) ) {
            return;
        }

        $module = sanitize_key( (string) ( $event['module'] ?? '' ) );
        if ( '' === $module ) {
            return;
        }

        $policy = class_exists( __NAMESPACE__ . '\PolicyEngine' ) ? PolicyEngine::get_module_policy( $module ) : [];
        if ( isset( $policy['can_notify'] ) && ! (bool) $policy['can_notify'] ) {
            return;
        }

        $alerts      = get_option( self::ALERT_OPTION_KEY, [] );
        $alerts      = is_array( $alerts ) ? $alerts : [];
        $fingerprint = self::get_fingerprint( $event );

        // Send-once-until-recovery: if this exact signal was already emailed and the
        // module has not recovered (which clears the marker), do not remind again.
        if ( absint( $alerts[ $fingerprint ] ?? 0 ) > 0 ) {
            return;
        }

        $recipient = sanitize_email( (string) get_option( 'admin_email', '' ) );
        if ( ! is_email( $recipient ) || ! function_exists( 'wp_mail' ) ) {
            return;
        }

        $module_label = sanitize_text_field( (string) ( $event['module_label'] ?? $module ) );
        $action_label = self::get_admin_alert_action_label( sanitize_key( (string) ( $event['action'] ?? 'observe' ) ) );
        $subject      = sprintf(
            /* translators: %s: module label. */
            __( '[Codela Brain] Attention needed: %s', 'codela-commerce-toolkit' ),
            $module_label
        );

        $policy_label = sanitize_key( (string) ( $event['policy_mode'] ?? 'notify_only' ) );
        if ( class_exists( __NAMESPACE__ . '\PolicyEngine' ) ) {
            $policy_label = PolicyEngine::get_mode_label( $policy_label );
        }

        $summary  = sanitize_text_field( (string) ( $event['summary'] ?? '' ) );
        $cta_url  = codela_get_brain_tab_url( $module );

        // Plain-text fallback body (used for logging and non-HTML clients).
        $text_body = implode(
            "\n\n",
            [
                __( 'Codela Brain found a module that needs review.', 'codela-commerce-toolkit' ),
                sprintf(
                    /* translators: 1: module label, 2: severity, 3: action label. */
                    __( "Module: %1\$s\nLevel: %2\$s\nSuggested action: %3\$s", 'codela-commerce-toolkit' ),
                    $module_label,
                    self::get_admin_alert_severity_label( $severity ),
                    $action_label
                ),
                '' !== $summary
                    ? sprintf( /* translators: %s: module health summary. */ __( 'Reason: %s', 'codela-commerce-toolkit' ), $summary )
                    : '',
                sprintf(
                    /* translators: %s: policy mode label. */
                    __( 'Notification mode: %s', 'codela-commerce-toolkit' ),
                    sanitize_text_field( (string) $policy_label )
                ),
                __( 'Open Codela Brain or Notification Center to review the latest logs before changing live settings.', 'codela-commerce-toolkit' ),
            ]
        );

        $html_body = function_exists( 'codela_render_email_html' )
            ? codela_render_email_html( [
                'title'     => $module_label,
                'preheader' => sprintf( /* translators: %s: module label. */ __( 'Codela Brain flagged %s for review.', 'codela-commerce-toolkit' ), $module_label ),
                'accent'    => 'critical' === $severity ? '#dc2626' : '#d97706',
                'intro'     => [ __( 'Codela Brain found a module that needs your review.', 'codela-commerce-toolkit' ) ],
                'rows'      => array_values( array_filter( [
                    [ __( 'Module', 'codela-commerce-toolkit' ), $module_label ],
                    [ __( 'Level', 'codela-commerce-toolkit' ), self::get_admin_alert_severity_label( $severity ) ],
                    [ __( 'Suggested action', 'codela-commerce-toolkit' ), $action_label ],
                    '' !== $summary ? [ __( 'Reason', 'codela-commerce-toolkit' ), $summary ] : null,
                    [ __( 'Notification mode', 'codela-commerce-toolkit' ), (string) $policy_label ],
                ], static function ( $row ): bool {
                    return is_array( $row );
                } ) ),
                'cta'       => [ 'label' => __( 'Review in Codela Brain', 'codela-commerce-toolkit' ), 'url' => $cta_url ],
                'note'      => __( 'Review the latest logs before changing any live settings. You will only receive this alert once until the module recovers.', 'codela-commerce-toolkit' ),
            ] )
            : '';

        $sent = self::dispatch_admin_alert_email( $recipient, $subject, $html_body, $text_body );

        if ( ! $sent ) {
            return;
        }

        $alerts[ $fingerprint ] = time();
        update_option( self::ALERT_OPTION_KEY, self::trim_alerts( $alerts ), false );
    }

    /**
     * Send the admin alert through the central notification pipeline when the email
     * module is available (so it is branded HTML and logged consistently), falling
     * back to a direct HTML wp_mail otherwise.
     */
    private static function dispatch_admin_alert_email( string $recipient, string $subject, string $html_body, string $text_body ): bool {
        $message = '' !== $html_body ? $html_body : nl2br( esc_html( $text_body ) );

        if (
            class_exists( '\Codela\Modules\Notifications\Module' )
            && method_exists( '\Codela\Modules\Notifications\Module', 'notify' )
            && function_exists( 'codela_is_module_active' )
            && codela_is_module_active( 'email' )
        ) {
            $result = \Codela\Modules\Notifications\Module::notify( [
                'channel'        => 'email',
                'to'             => $recipient,
                'subject'        => $subject,
                'message'        => $message,
                'source'         => 'codela-brain/admin-alert',
                'recipient_type' => 'admin',
                'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                'purpose'        => 'transactional',
            ] );

            // notify() handles its own logging; treat queued as accepted.
            return true === $result || 'queued' === $result;
        }

        $sent = wp_mail( $recipient, $subject, $message, [ 'Content-Type: text/html; charset=UTF-8' ] );

        if ( class_exists( '\Codela\Modules\Notifications\Module' ) && method_exists( '\Codela\Modules\Notifications\Module', 'log_delivery' ) ) {
            \Codela\Modules\Notifications\Module::log_delivery(
                'email',
                $recipient,
                $text_body,
                true === $sent,
                'codela-brain/admin-alert',
                $subject,
                true === $sent ? '' : __( 'Codela Brain admin alert email could not be sent.', 'codela-commerce-toolkit' ),
                'admin',
                __( 'Admin', 'codela-commerce-toolkit' )
            );
        } elseif ( function_exists( 'codela_log' ) ) {
            codela_log( 'codela-brain', 'admin_alert_email', null, [
                'title'          => $subject,
                'message'        => $text_body,
                'recipient'      => $recipient,
                'recipient_type' => 'admin',
                'status'         => true === $sent ? 'sent' : 'failed',
                'severity'       => true === $sent ? 'success' : 'warning',
                'category'       => 'notification',
                'error'          => true === $sent ? '' : __( 'Codela Brain admin alert email could not be sent.', 'codela-commerce-toolkit' ),
            ] );
        }

        return (bool) $sent;
    }

    /**
     * Admin email alert preferences, stored in the global codela_settings option
     * and managed from the Brain Assistance popup. Defaults preserve the original
     * behavior (enabled, warning-and-above) for existing installs.
     *
     * @return array{enabled:bool,min_severity:string}
     */
    public static function get_admin_email_preferences(): array {
        $settings = get_option( 'codela_settings', [] );
        $settings = is_array( $settings ) ? $settings : [];

        $enabled = ! array_key_exists( 'brain_email_alerts_enabled', $settings )
            || ! empty( $settings['brain_email_alerts_enabled'] );

        $min_severity = sanitize_key( (string) ( $settings['brain_email_min_severity'] ?? 'warning' ) );
        if ( ! in_array( $min_severity, [ 'warning', 'critical' ], true ) ) {
            $min_severity = 'warning';
        }

        return [
            'enabled'      => $enabled,
            'min_severity' => $min_severity,
        ];
    }

    /**
     * Passive decisions (config reviews, "watch" states, observation) should not
     * generate admin email; they only belong in the Brain inbox. This mirrors the
     * silent/quiet decision classification used by the Brain admin view.
     */
    private static function is_low_signal_decision( array $event ): bool {
        if ( ! empty( $event['applied'] ) ) {
            return false;
        }

        $action = sanitize_key( (string) ( $event['action'] ?? '' ) );

        return in_array(
            $action,
            [
                'configuration_review',
                'runtime_watch',
                'verification_required',
                'observe',
                'watch_delivery',
                'degraded_watch',
            ],
            true
        );
    }

    /**
     * Remove the "already alerted" markers for a module so its next failure can
     * notify once again. Called when the module is verified healthy.
     */
    private static function clear_module_alerts( string $module ): void {
        $module = sanitize_key( $module );
        if ( '' === $module ) {
            return;
        }

        $alerts = get_option( self::ALERT_OPTION_KEY, [] );
        if ( ! is_array( $alerts ) || empty( $alerts ) ) {
            return;
        }

        $prefix  = $module . '_';
        $changed = false;
        foreach ( array_keys( $alerts ) as $fingerprint ) {
            if ( 0 === strpos( (string) $fingerprint, $prefix ) ) {
                unset( $alerts[ $fingerprint ] );
                $changed = true;
            }
        }

        if ( $changed ) {
            update_option( self::ALERT_OPTION_KEY, $alerts, false );
        }
    }

    private static function get_admin_alert_severity_label( string $severity ): string {
        switch ( sanitize_key( $severity ) ) {
            case 'critical':
                return __( 'Critical', 'codela-commerce-toolkit' );
            case 'warning':
                return __( 'Warning', 'codela-commerce-toolkit' );
            default:
                return __( 'Info', 'codela-commerce-toolkit' );
        }
    }

    private static function get_admin_alert_action_label( string $action ): string {
        switch ( sanitize_key( $action ) ) {
            case 'pause_candidate':
                return __( 'Review before pausing automation', 'codela-commerce-toolkit' );
            case 'fallback_candidate':
                return __( 'Review delivery failure and fallback path', 'codela-commerce-toolkit' );
            case 'degraded_watch':
            case 'watch_delivery':
                return __( 'Watch delivery logs', 'codela-commerce-toolkit' );
            case 'admin_review_required':
                return __( 'Admin review required', 'codela-commerce-toolkit' );
            case 'verification_required':
                return __( 'Wait for runtime evidence', 'codela-commerce-toolkit' );
            default:
                return __( 'Review the module', 'codela-commerce-toolkit' );
        }
    }

    private static function update_module_state( array $event ): void {
        $module = sanitize_key( (string) ( $event['module'] ?? '' ) );
        if ( '' === $module ) {
            return;
        }

        $states = self::get_states();
        $states[ $module ] = [
            'module'       => $module,
            'module_label' => sanitize_text_field( (string) ( $event['module_label'] ?? '' ) ),
            'state'        => sanitize_key( (string) ( $event['state'] ?? 'unknown' ) ),
            'action'       => sanitize_key( (string) ( $event['action'] ?? 'observe' ) ),
            'severity'     => sanitize_key( (string) ( $event['severity'] ?? 'info' ) ),
            'policy_mode'  => sanitize_key( (string) ( $event['policy_mode'] ?? 'notify_only' ) ),
            'message'      => sanitize_text_field( (string) ( $event['message'] ?? '' ) ),
            'updated_at'   => absint( $event['created_at'] ?? time() ),
            'expires_at'   => time() + self::DEDUPE_TTL,
        ];

        update_option( self::STATES_OPTION_KEY, self::trim_expired_states( $states ), false );
    }

    private static function clear_module_state( string $module ): void {
        $module = sanitize_key( $module );
        if ( '' === $module ) {
            return;
        }

        $states = self::get_states();
        unset( $states[ $module ] );

        update_option( self::STATES_OPTION_KEY, self::trim_expired_states( $states ), false );
    }

    private static function get_fingerprint( array $decision ): string {
        return sanitize_key(
            implode(
                '_',
                [
                    (string) ( $decision['module'] ?? '' ),
                    (string) ( $decision['state'] ?? '' ),
                    (string) ( $decision['policy_mode'] ?? '' ),
                    (string) ( $decision['action'] ?? '' ),
                    md5( (string) ( $decision['summary'] ?? '' ) ),
                ]
            )
        );
    }

    private static function trim_last_decisions( array $last ): array {
        if ( count( $last ) <= self::MAX_EVENTS ) {
            return $last;
        }

        uasort(
            $last,
            static function( array $a, array $b ): int {
                return absint( $b['created_at'] ?? 0 ) <=> absint( $a['created_at'] ?? 0 );
            }
        );

        return array_slice( $last, 0, self::MAX_EVENTS, true );
    }

    private static function trim_expired_states( array $states ): array {
        $now = time();

        foreach ( $states as $module => $state ) {
            if ( ! is_array( $state ) ) {
                unset( $states[ $module ] );
                continue;
            }

            $expires_at = absint( $state['expires_at'] ?? 0 );
            if ( $expires_at > 0 && $expires_at < $now ) {
                unset( $states[ $module ] );
            }
        }

        return $states;
    }

    private static function trim_alerts( array $alerts ): array {
        // No time-based expiry: an alert marker stays until the module recovers
        // (clear_module_alerts) so the admin is not reminded of an unchanged signal.
        // Cap only by size to keep the option bounded; newest markers win.
        if ( count( $alerts ) <= self::MAX_EVENTS ) {
            return $alerts;
        }

        arsort( $alerts );

        return array_slice( $alerts, 0, self::MAX_EVENTS, true );
    }
}
