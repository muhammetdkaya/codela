<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query,WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Brain advisory snapshots intentionally inspect module-owned meta.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Brain health snapshots read module-owned custom tables with sanitized table names for aggregate counts.
namespace Codela\System\CodelaBrain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class HealthEngine {

    private const CACHE_TTL   = 300;
    private const OPTION_KEY  = 'codela_brain_health_snapshot';
    private const CRON_HOOK   = 'codela_brain_health_refresh';

    public static function register_hooks(): void {
        add_action( self::CRON_HOOK, [ __CLASS__, 'run_scheduled_refresh' ] );

        add_action(
            'init',
            static function(): void {
                self::ensure_schedule();
            }
        );
    }

    public static function ensure_schedule(): void {
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time() + ( 5 * MINUTE_IN_SECONDS ), 'hourly', self::CRON_HOOK );
        }
    }

    public static function run_scheduled_refresh(): void {
        self::refresh_snapshot();
    }

    public static function get_snapshot( bool $force = false ): array {
        $cache_key = self::cache_key( 'health_snapshot_v1' );

        if ( ! $force ) {
            $cached = get_transient( $cache_key );
            if ( is_array( $cached ) ) {
                return $cached;
            }
        }

        $stored = get_option( self::OPTION_KEY, [] );
        if ( $force || ! is_array( $stored ) || empty( $stored['checked_at'] ) || ( $stored['runtime_context'] ?? '' ) !== self::runtime_context() ) {
            return self::refresh_snapshot();
        }

        set_transient( $cache_key, $stored, self::CACHE_TTL );

        return $stored;
    }

    public static function refresh_snapshot(): array {
        $modules  = [];
        $checked  = time();
        $slugs    = self::get_health_module_slugs();

        foreach ( $slugs as $slug ) {
            $modules[] = self::build_module_snapshot( $slug, $checked );
        }

        $snapshot = [
            'checked_at'      => $checked,
            'runtime_context' => self::runtime_context(),
            'modules'         => $modules,
            'counts'     => self::count_states( $modules ),
        ];

        update_option( self::OPTION_KEY, $snapshot, false );
        set_transient( self::cache_key( 'health_snapshot_v1' ), $snapshot, self::CACHE_TTL );
        do_action( 'codela_brain_health_snapshot_refreshed', $snapshot );

        return $snapshot;
    }

    public static function get_state_label( string $state ): string {
        switch ( sanitize_key( $state ) ) {
            case 'healthy':
                return __( 'Healthy', 'codela-commerce-toolkit' );
            case 'critical':
                return __( 'Critical', 'codela-commerce-toolkit' );
            case 'warning':
                return __( 'Needs attention', 'codela-commerce-toolkit' );
            default:
                return __( 'Unknown', 'codela-commerce-toolkit' );
        }
    }

    private static function get_health_module_slugs(): array {
        $active  = function_exists( 'codela_get_active_modules' ) ? codela_get_active_modules() : [];
        $manage  = function_exists( 'codela_get_manage_modules' ) ? array_keys( codela_get_manage_modules() ) : [];
        $slugs   = array_values( array_unique( array_map( 'sanitize_key', array_intersect( $active, $manage ) ) ) );

        sort( $slugs );

        return $slugs;
    }

    private static function build_module_snapshot( string $slug, int $checked_at ): array {
        $slug     = sanitize_key( $slug );
        $label    = Brain::get_module_label( $slug );
        $snapshot = [
            'module'           => $slug,
            'label'            => $label,
            'state'            => 'unknown',
            'state_label'      => self::get_state_label( 'unknown' ),
            'score'            => 45,
            'summary'          => __( 'Health verification has not been configured for this module yet.', 'codela-commerce-toolkit' ),
            'details'          => [
                __( 'No module-specific health profile is available yet.', 'codela-commerce-toolkit' ),
            ],
            'actions'          => self::build_default_actions( $slug ),
            'checked_at'       => $checked_at,
            'last_activity_ts' => 0,
        ];

        if ( class_exists( __NAMESPACE__ . '\PolicyEngine' ) ) {
            $policy = PolicyEngine::get_module_policy( $slug );
            $snapshot['policy'] = $policy;
        }

        switch ( $slug ) {
            case 'notifications':
                $snapshot = self::analyze_notifications( $snapshot );
                break;
            case 'webhooks':
                $snapshot = self::analyze_webhooks( $snapshot );
                break;
            case 'fraud':
                $snapshot = self::analyze_fraud( $snapshot );
                break;
            case 'cart-recovery':
                $snapshot = self::analyze_cart_recovery( $snapshot );
                break;
            case 'payment-reminder':
                $snapshot = self::analyze_payment_reminder( $snapshot );
                break;
            case 'cargo-tracking':
                $snapshot = self::analyze_cargo_tracking( $snapshot );
                break;
            case 'delay-monitor':
                $snapshot = self::analyze_delay_monitor( $snapshot );
                break;
            case 'eft-notify':
                $snapshot = self::analyze_eft_notify( $snapshot );
                break;
            case 'helpdesk':
                $snapshot = self::analyze_helpdesk( $snapshot );
                break;
            case 'kvkk':
                $snapshot = self::analyze_kvkk( $snapshot );
                break;
            case 'quote-pdf':
                $snapshot = self::analyze_quote_pdf( $snapshot );
                break;
            case 'review-request':
                $snapshot = self::analyze_review_request( $snapshot );
                break;
            case 'stock-alert':
                $snapshot = self::analyze_stock_alert( $snapshot );
                break;
            case 'live-visitor':
                $snapshot = self::analyze_live_visitor( $snapshot );
                break;
            case 'marketplace-sync':
                $snapshot = self::analyze_marketplace_sync( $snapshot );
                break;
            case 'invoice-pdf':
                $snapshot = self::analyze_invoice_pdf( $snapshot );
                break;
            case 'accounting-export':
                $snapshot = self::analyze_accounting_export( $snapshot );
                break;
            case 'address':
                $snapshot = self::analyze_address( $snapshot );
                break;
            case 'gift-wrap':
                $snapshot = self::analyze_gift_wrap( $snapshot );
                break;
            default:
                break;
        }

        $snapshot['state']       = sanitize_key( (string) ( $snapshot['state'] ?? 'unknown' ) );
        $snapshot['state_label'] = self::get_state_label( (string) $snapshot['state'] );
        $snapshot['score']       = max( 0, min( 100, (int) ( $snapshot['score'] ?? 0 ) ) );
        $snapshot['summary']     = sanitize_text_field( (string) ( $snapshot['summary'] ?? '' ) );
        $snapshot['details']     = array_values(
            array_filter(
                array_map( 'sanitize_text_field', (array) ( $snapshot['details'] ?? [] ) )
            )
        );

        return $snapshot;
    }

    private static function analyze_notifications( array $snapshot ): array {
        global $wpdb;

        $email_active    = function_exists( 'codela_is_module_active' ) && codela_is_module_active( 'email' );
        $sms_active      = function_exists( 'codela_is_module_active' ) && codela_is_module_active( 'sms' );
        $whatsapp_active = function_exists( 'codela_is_module_active' ) && codela_is_module_active( 'whatsapp' );

        $email_settings    = self::get_module_settings( 'email' );
        $sms_settings      = self::get_module_settings( 'sms' );
        $whatsapp_settings = self::get_module_settings( 'whatsapp' );

        $configured_channels = 0;
        $intended_channels   = 0;
        $misconfigured       = [];

        if ( $email_active ) {
            $intended_channels++;
            if ( is_email( (string) ( $email_settings['admin_email'] ?? '' ) ) ) {
                $configured_channels++;
            } else {
                $misconfigured[] = __( 'Email notifications are active but the admin recipient email is missing or invalid.', 'codela-commerce-toolkit' );
            }
        }

        if ( $sms_active && self::notification_channel_is_intended( $sms_settings, [ 'twilio_sid', 'twilio_token', 'twilio_sender' ], 'admin_phone' ) ) {
            $intended_channels++;
            if ( self::has_required_values( $sms_settings, [ 'twilio_sid', 'twilio_token', 'twilio_sender' ] ) ) {
                $configured_channels++;
            } else {
                $misconfigured[] = __( 'SMS notifications are active but Twilio credentials are incomplete.', 'codela-commerce-toolkit' );
            }
        }

        if ( $whatsapp_active && self::notification_channel_is_intended( $whatsapp_settings, [ 'twilio_sid', 'twilio_token', 'twilio_number' ], 'admin_phone' ) ) {
            $intended_channels++;
            if ( self::has_required_values( $whatsapp_settings, [ 'twilio_sid', 'twilio_token', 'twilio_number' ] ) ) {
                $configured_channels++;
            } else {
                $misconfigured[] = __( 'WhatsApp notifications are active but Twilio credentials are incomplete.', 'codela-commerce-toolkit' );
            }
        }

        $since_24h = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
        $since_7d  = gmdate( 'Y-m-d H:i:s', time() - ( 7 * DAY_IN_SECONDS ) );

        $recent_failed  = 0;
        $recent_success = 0;
        $last_activity  = 0;

        if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $recent_failed  = \Codela\Modules\Notifications\Module::count_failed_logs_since( $since_24h );
            $recent_success = \Codela\Modules\Notifications\Module::count_success_logs_since( $since_7d );
            $last_activity  = self::parse_gmt_timestamp( \Codela\Modules\Notifications\Module::get_last_log_gmt() );
        }

        $details = [];
        if ( ! empty( $misconfigured ) ) {
            $details = array_merge( $details, $misconfigured );
        }

        if ( $recent_failed > 0 ) {
            $details[] = sprintf(
                _n( '%d failed notification was logged in the last 24 hours.', '%d failed notifications were logged in the last 24 hours.', $recent_failed, 'codela-commerce-toolkit' ),
                $recent_failed
            );
        }

        if ( $recent_success > 0 ) {
            $details[] = sprintf(
                _n( '%d notification was delivered in the last 7 days.', '%d notifications were delivered in the last 7 days.', $recent_success, 'codela-commerce-toolkit' ),
                $recent_success
            );
        }

        if ( 0 === $configured_channels && 0 === $intended_channels && 0 === $recent_failed ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 52;
            $snapshot['summary'] = __( 'Notification channels are not configured yet.', 'codela-commerce-toolkit' );
            $details[]           = __( 'Configure a channel when you are ready to monitor notification delivery.', 'codela-commerce-toolkit' );
        } elseif ( 0 === $configured_channels ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 18;
            $snapshot['summary'] = __( 'No active notification channel is fully configured.', 'codela-commerce-toolkit' );
        } elseif ( $recent_failed >= 5 && 0 === $recent_success ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 28;
            $snapshot['summary'] = __( 'Notification delivery is failing without a recent successful send.', 'codela-commerce-toolkit' );
        } elseif ( ! empty( $misconfigured ) || $recent_failed > 0 ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = ! empty( $misconfigured ) ? 56 : 64;
            $snapshot['summary'] = ! empty( $misconfigured )
                ? __( 'Notification delivery is partially configured and needs review.', 'codela-commerce-toolkit' )
                : __( 'Notification delivery has recent failures but still shows successful activity.', 'codela-commerce-toolkit' );
        } elseif ( $recent_success > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 92;
            $snapshot['summary'] = __( 'Notification delivery has recent successful activity and no active configuration issue.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 48;
            $snapshot['summary'] = __( 'Notification channels are configured, but there is no recent delivery activity to verify runtime health.', 'codela-commerce-toolkit' );
            $details[]           = __( 'Run a test message or wait for the next customer/admin notification to verify the channel end to end.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_webhooks( array $snapshot ): array {
        $state = get_option( 'codela_canvas_state', [] );
        if ( is_string( $state ) && '' !== $state ) {
            $decoded = json_decode( $state, true );
            $state   = is_array( $decoded ) ? $decoded : [];
        }

        $nodes      = is_array( $state['nodes'] ?? null ) ? $state['nodes'] : [];
        $node_count = count( $nodes );
        $flow_count = self::count_active_webhook_flows( $nodes );

        $recent_failed   = 0;
        $recent_filtered = 0;
        $recent_success  = 0;
        $last_activity   = 0;
        $logs            = function_exists( 'codela_webhooks_get_logs' ) ? codela_webhooks_get_logs() : [];

        foreach ( array_reverse( (array) $logs ) as $log ) {
            if ( ! is_array( $log ) ) {
                continue;
            }

            $timestamp = self::parse_gmt_timestamp( (string) ( $log['sent_at'] ?? '' ) );
            if ( $timestamp > $last_activity ) {
                $last_activity = $timestamp;
            }

            if ( $timestamp < ( time() - ( 7 * DAY_IN_SECONDS ) ) ) {
                continue;
            }

            $status = sanitize_key( (string) ( $log['status'] ?? '' ) );
            if ( 'failed' === $status ) {
                $recent_failed++;
            } elseif ( 'filtered' === $status ) {
                $recent_filtered++;
            } else {
                $recent_success++;
            }
        }

        $details = [];
        if ( $node_count > 0 ) {
            $details[] = sprintf(
                _n( '%d webhook node is stored in the automation canvas.', '%d webhook nodes are stored in the automation canvas.', $node_count, 'codela-commerce-toolkit' ),
                $node_count
            );
        }

        if ( $recent_failed > 0 ) {
            $details[] = sprintf(
                _n( '%d webhook delivery failed in the last 7 days.', '%d webhook deliveries failed in the last 7 days.', $recent_failed, 'codela-commerce-toolkit' ),
                $recent_failed
            );
        }

        if ( $recent_filtered > 0 ) {
            $details[] = sprintf(
                _n( '%d workflow action was skipped by a condition in the last 7 days.', '%d workflow actions were skipped by conditions in the last 7 days.', $recent_filtered, 'codela-commerce-toolkit' ),
                $recent_filtered
            );
        }

        if ( $recent_success > 0 ) {
            $details[] = sprintf(
                _n( '%d webhook delivery succeeded in the last 7 days.', '%d webhook deliveries succeeded in the last 7 days.', $recent_success, 'codela-commerce-toolkit' ),
                $recent_success
            );
        }

        if ( 0 === $flow_count ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 42;
            $snapshot['summary'] = __( 'No active automation flow is currently published in the webhook canvas.', 'codela-commerce-toolkit' );
        } elseif ( $recent_failed >= 3 && 0 === $recent_success ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 24;
            $snapshot['summary'] = __( 'Webhook automation shows repeated failures without a recent successful execution.', 'codela-commerce-toolkit' );
        } elseif ( $recent_failed > 0 ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 61;
            $snapshot['summary'] = __( 'Webhook automation is active but recent deliveries need review.', 'codela-commerce-toolkit' );
        } elseif ( $recent_success > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 90;
            $snapshot['summary'] = __( 'Webhook automation has active flows and recent successful executions.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 50;
            $snapshot['summary'] = __( 'Webhook automation is configured, but there is no recent execution to verify runtime health.', 'codela-commerce-toolkit' );
            $details[]           = __( 'Trigger a test flow from the canvas or wait for the next matching store event.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_fraud( array $snapshot ): array {
        if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_orders' ) ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 20;
            $snapshot['summary'] = __( 'Fraud protection is active in Codela, but WooCommerce is not available to validate runtime scoring.', 'codela-commerce-toolkit' );
            $snapshot['details'] = [
                __( 'The fraud module requires WooCommerce order hooks to score new orders.', 'codela-commerce-toolkit' ),
            ];

            return $snapshot;
        }

        $recent_order_ids = wc_get_orders(
            [
                'type'         => 'shop_order',
                'limit'        => 20,
                'orderby'      => 'date',
                'order'        => 'DESC',
                'return'       => 'ids',
                'date_created' => '>' . gmdate( 'Y-m-d H:i:s', time() - ( 14 * DAY_IN_SECONDS ) ),
                'status'       => function_exists( 'codela_get_wc_order_status_keys_safe' ) ? codela_get_wc_order_status_keys_safe() : [],
            ]
        );

        $recent_order_ids = array_map( 'absint', (array) $recent_order_ids );
        $recent_orders    = count( $recent_order_ids );
        $scored_orders    = 0;
        $flagged_orders   = 0;
        $last_activity    = 0;

        foreach ( $recent_order_ids as $order_id ) {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
			if ( ! $order ) {
				continue;
			}

			$status = sanitize_key( (string) $order->get_meta( '_codela_fraud_status', true ) );
			$score  = (int) $order->get_meta( '_codela_fraud_score', true );

            if ( '' !== $status ) {
                $scored_orders++;
            }
            if ( in_array( $status, [ 'review', 'blocked' ], true ) || $score > 0 ) {
                $flagged_orders++;
            }

			$modified_date = $order->get_date_modified() ?: $order->get_date_created();
			$modified      = $modified_date ? $modified_date->getTimestamp() : 0;
            if ( $modified > $last_activity ) {
                $last_activity = $modified;
            }
        }

        $details = [];
        if ( $recent_orders > 0 ) {
            $details[] = sprintf(
                _n( '%d recent order was checked for fraud health coverage.', '%d recent orders were checked for fraud health coverage.', $recent_orders, 'codela-commerce-toolkit' ),
                $recent_orders
            );
        }
        if ( $scored_orders > 0 ) {
            $details[] = sprintf(
                _n( '%d recent order contains a fraud status marker.', '%d recent orders contain a fraud status marker.', $scored_orders, 'codela-commerce-toolkit' ),
                $scored_orders
            );
        }
        if ( $flagged_orders > 0 ) {
            $details[] = sprintf(
                _n( '%d recent order produced a fraud score or review state.', '%d recent orders produced a fraud score or review state.', $flagged_orders, 'codela-commerce-toolkit' ),
                $flagged_orders
            );
        }

        if ( 0 === $recent_orders ) {
            $snapshot['state']                    = 'unknown';
            $snapshot['score']                    = 46;
            $snapshot['summary']                  = __( 'There are no recent orders to verify the fraud scoring pipeline.', 'codela-commerce-toolkit' );
            $snapshot['suppress_autopilot_event'] = true;
        } elseif ( 0 === $scored_orders ) {
            $snapshot['state']                    = 'unknown';
            $snapshot['score']                    = 52;
            $snapshot['summary']                  = __( 'Recent orders were created, but none of them show fraud scoring metadata.', 'codela-commerce-toolkit' );
            $snapshot['suppress_autopilot_event'] = true;
        } elseif ( $scored_orders < $recent_orders ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 63;
            $snapshot['summary'] = __( 'Fraud scoring exists, but some recent orders do not show the expected metadata.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 91;
            $snapshot['summary'] = __( 'Fraud scoring is being written to recent WooCommerce orders.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_cart_recovery( array $snapshot ): array {
        $settings = self::get_module_settings( 'cart-recovery' );
        $enabled  = ! empty( $settings['enabled'] );
        $channels = self::count_enabled_channels( $settings, [ 'email_enabled', 'whatsapp_enabled', 'sms_enabled' ] );
        $next_run = wp_next_scheduled( 'codela_cart_recovery_cron' );

        global $wpdb;
        $cart_table = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix ) . 'codela_cart_recovery';
        $has_cart_table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $cart_table ) ) === $cart_table;
        if ( $has_cart_table ) {
            $cutoff_mysql    = wp_date( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( 30 * DAY_IN_SECONDS ), wp_timezone() );
            $open_carts      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$cart_table} WHERE status = %s", 'open' ) );
            $recovered_carts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$cart_table} WHERE status = %s AND recovered_at >= %s", 'recovered', $cutoff_mysql ) );
            $sent_carts      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$cart_table} WHERE send_count > 0 AND last_sent >= %s", $cutoff_mysql ) );
            $last_activity_s = (string) $wpdb->get_var( "SELECT MAX(last_activity) FROM {$cart_table}" );
            $last_activity   = $last_activity_s !== '' ? strtotime( $last_activity_s ) : 0;
        } else {
            $open_carts      = self::count_posts_by_meta( 'codela_abcart', '_codela_status', 'open' );
            $recovered_carts = self::count_recent_posts_by_meta( 'codela_abcart', '_codela_status', 'recovered', 30 * DAY_IN_SECONDS );
            $sent_carts      = self::count_recent_posts_by_numeric_meta( 'codela_abcart', '_codela_send_count', 0, '>', 30 * DAY_IN_SECONDS );
            $last_activity   = self::latest_post_activity_ts( 'codela_abcart' );
        }

        $details = [
            sprintf(
                _n( '%d open abandoned cart is currently tracked.', '%d open abandoned carts are currently tracked.', $open_carts, 'codela-commerce-toolkit' ),
                $open_carts
            ),
        ];

        if ( $sent_carts > 0 ) {
            $details[] = sprintf(
                _n( '%d cart recovery record was contacted in the last 30 days.', '%d cart recovery records were contacted in the last 30 days.', $sent_carts, 'codela-commerce-toolkit' ),
                $sent_carts
            );
        }

        if ( $recovered_carts > 0 ) {
            $details[] = sprintf(
                _n( '%d cart was recovered in the last 30 days.', '%d carts were recovered in the last 30 days.', $recovered_carts, 'codela-commerce-toolkit' ),
                $recovered_carts
            );
        }

        if ( ! $enabled ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 44;
            $snapshot['summary'] = __( 'Cart Recovery is installed but currently disabled in module settings.', 'codela-commerce-toolkit' );
        } elseif ( 0 === $channels ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 22;
            $snapshot['summary'] = __( 'Cart Recovery is enabled but no recovery channel is active.', 'codela-commerce-toolkit' );
            $details[]           = __( 'Enable at least one email, WhatsApp, or SMS recovery channel.', 'codela-commerce-toolkit' );
        } elseif ( ! $next_run ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 26;
            $snapshot['summary'] = __( 'Cart Recovery is enabled but its background scheduler is not registered.', 'codela-commerce-toolkit' );
            $details[]           = __( 'The recovery cron should run every 15 minutes when the module is enabled.', 'codela-commerce-toolkit' );
        } elseif ( $open_carts > 0 && 0 === $sent_carts && $last_activity < ( time() - DAY_IN_SECONDS ) ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 58;
            $snapshot['summary'] = __( 'Cart Recovery has tracked carts but no recent recovery send evidence.', 'codela-commerce-toolkit' );
        } elseif ( $sent_carts > 0 || $recovered_carts > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 90;
            $snapshot['summary'] = __( 'Cart Recovery has an active scheduler and recent runtime evidence.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 52;
            $snapshot['summary'] = __( 'Cart Recovery is configured, but no abandoned cart activity exists yet for runtime verification.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_payment_reminder( array $snapshot ): array {
        $settings = self::get_module_settings( 'payment-reminder' );
        $enabled  = ! empty( $settings['enabled'] );
        $channels = self::count_enabled_channels( $settings, [ 'email_enabled', 'whatsapp_enabled', 'sms_enabled' ] );
        $next_run = wp_next_scheduled( 'codela_payment_reminder_run' );

        $pending_orders = self::count_recent_orders_by_status( [ 'pending', 'on-hold', 'failed' ], 30 * DAY_IN_SECONDS );
        $due_orders     = self::count_due_payment_reminder_orders( $settings );
        $sent_orders    = self::count_recent_orders_by_meta( '_codela_pr_last_sent', 30 * DAY_IN_SECONDS );
        $last_activity  = self::latest_order_meta_timestamp( '_codela_pr_last_sent' );

        $details = [
            sprintf(
                _n( '%d unpaid order exists in the last 30 days.', '%d unpaid orders exist in the last 30 days.', $pending_orders, 'codela-commerce-toolkit' ),
                $pending_orders
            ),
            sprintf(
                _n( '%d unpaid order is currently due for a payment reminder.', '%d unpaid orders are currently due for a payment reminder.', $due_orders, 'codela-commerce-toolkit' ),
                $due_orders
            ),
        ];

        if ( $sent_orders > 0 ) {
            $details[] = sprintf(
                _n( '%d payment reminder was sent in the last 30 days.', '%d payment reminders were sent in the last 30 days.', $sent_orders, 'codela-commerce-toolkit' ),
                $sent_orders
            );
        }

        if ( ! $enabled ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 44;
            $snapshot['summary'] = __( 'Payment Reminder is installed but currently disabled in module settings.', 'codela-commerce-toolkit' );
        } elseif ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_orders' ) ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 20;
            $snapshot['summary'] = __( 'Payment Reminder is active, but WooCommerce is not available for order checks.', 'codela-commerce-toolkit' );
        } elseif ( 0 === $channels ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 24;
            $snapshot['summary'] = __( 'Payment Reminder is enabled but no reminder delivery channel is active.', 'codela-commerce-toolkit' );
        } elseif ( ! $next_run ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 26;
            $snapshot['summary'] = __( 'Payment Reminder is enabled but its hourly scheduler is not registered.', 'codela-commerce-toolkit' );
        } elseif ( $due_orders > 0 && 0 === $sent_orders ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 60;
            $snapshot['summary'] = __( 'Payment Reminder has due unpaid orders but no recent send evidence.', 'codela-commerce-toolkit' );
        } elseif ( $sent_orders > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 91;
            $snapshot['summary'] = __( 'Payment Reminder has an active scheduler and recent send evidence.', 'codela-commerce-toolkit' );
        } elseif ( $pending_orders > 0 ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 58;
            $snapshot['summary'] = __( 'Payment Reminder is waiting until unpaid orders reach the configured reminder time.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 54;
            $snapshot['summary'] = __( 'Payment Reminder is configured, but no unpaid order activity exists yet for runtime verification.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function count_due_payment_reminder_orders( array $settings ): int {
        if ( ! function_exists( 'wc_get_orders' ) || ! function_exists( 'wc_get_order' ) ) {
            return 0;
        }

        $reminders = (array) ( $settings['reminders'] ?? [] );
        $max       = max( 1, (int) ( $settings['max_reminders'] ?? 3 ) );
        if ( empty( $reminders ) ) {
            return 0;
        }

        $orders = wc_get_orders(
            [
                'status' => [ 'pending', 'on-hold', 'failed' ],
                'limit'  => 100,
                'return' => 'ids',
            ]
        );

        $due = 0;
        foreach ( $orders as $order_id ) {
            $order_id = absint( $order_id );
			$order    = $order_id > 0 ? wc_get_order( $order_id ) : false;
			if ( ! $order || $order->get_meta( '_codela_pr_skip', true ) ) {
                continue;
            }

			$sent_count = (int) $order->get_meta( '_codela_pr_sent_count', true );
            if ( $sent_count >= $max ) {
                continue;
            }

            $step = $reminders[ $sent_count ] ?? null;
            if ( ! is_array( $step ) || ! isset( $step['hours'] ) ) {
                continue;
            }

			if ( ! method_exists( $order, 'get_date_created' ) ) {
                continue;
            }

            $created = $order->get_date_created();
            if ( ! $created ) {
                continue;
            }

            $target_time = $created->getTimestamp() + ( max( 0, (int) $step['hours'] ) * HOUR_IN_SECONDS );
			$last_sent   = (int) $order->get_meta( '_codela_pr_last_sent', true );

            if ( time() >= $target_time && $last_sent < $target_time ) {
                $due++;
            }
        }

        return $due;
    }

    private static function analyze_cargo_tracking( array $snapshot ): array {
        $settings = get_option( 'codela_cargo_settings', null );
        if ( function_exists( 'codela_b64_unserialize' ) ) {
            $settings = codela_b64_unserialize( $settings );
        }
        $settings = is_array( $settings ) ? codela_sanitize_settings( $settings ) : [];

        $channels = self::count_enabled_channels( $settings, [ 'notify_email', 'notify_whatsapp', 'notify_sms' ] );
        $carriers = is_array( $settings['custom_track_urls'] ?? null ) ? count( $settings['custom_track_urls'] ) : 0;

        $tracked_orders  = self::count_recent_orders_by_meta( '_codela_cargo_tracking_no', 30 * DAY_IN_SECONDS );
        $notified_orders = self::count_recent_orders_by_meta_value( '_codela_cargo_notified', 'yes', 30 * DAY_IN_SECONDS );
        $last_activity   = self::latest_order_meta_timestamp( '_codela_cargo_date' );

        $details = [];
        if ( $carriers > 0 ) {
            $details[] = sprintf(
                _n( '%d carrier profile is available for tracking URLs.', '%d carrier profiles are available for tracking URLs.', $carriers, 'codela-commerce-toolkit' ),
                $carriers
            );
        }
        if ( $tracked_orders > 0 ) {
            $details[] = sprintf(
                _n( '%d order received tracking information in the last 30 days.', '%d orders received tracking information in the last 30 days.', $tracked_orders, 'codela-commerce-toolkit' ),
                $tracked_orders
            );
        }
        if ( $notified_orders > 0 ) {
            $details[] = sprintf(
                _n( '%d shipment notification was marked as sent in the last 30 days.', '%d shipment notifications were marked as sent in the last 30 days.', $notified_orders, 'codela-commerce-toolkit' ),
                $notified_orders
            );
        }

        if ( 0 === $channels ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 58;
            $snapshot['summary'] = __( 'Cargo Tracking is available, but shipment notifications are disabled.', 'codela-commerce-toolkit' );
        } elseif ( 0 === $carriers ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 56;
            $snapshot['summary'] = __( 'Cargo Tracking has notification channels enabled but no carrier URL profile is configured.', 'codela-commerce-toolkit' );
        } elseif ( $tracked_orders > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 90;
            $snapshot['summary'] = __( 'Cargo Tracking has carrier profiles and recent tracking activity.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 55;
            $snapshot['summary'] = __( 'Cargo Tracking is configured, but no recent tracking update exists for runtime verification.', 'codela-commerce-toolkit' );
            $details[]           = __( 'Save tracking information on an order or run a Flowboard tracking action to verify the pipeline.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_delay_monitor( array $snapshot ): array {
        $settings = self::get_module_settings( 'delay-monitor' );
        $channels = self::count_enabled_channels( $settings, [ 'email_enabled', 'whatsapp_enabled', 'sms_enabled' ] );
        $next_run = wp_next_scheduled( 'codela_delay_monitor_scan' );

        $tracked_orders  = self::count_recent_orders_by_meta( '_codela_cargo_date', 30 * DAY_IN_SECONDS );
        $notified_orders = self::count_recent_orders_by_meta_value( '_codela_delay_notified', '1', 30 * DAY_IN_SECONDS );
        $last_scan       = self::parse_gmt_timestamp( (string) get_option( 'codela_delay_monitor_last_scan', '' ) );
        $last_activity   = max( $last_scan, self::latest_order_meta_timestamp( '_codela_delay_notified' ) );

        $details = [
            sprintf(
                _n( '%d recently shipped order is available for delay checks.', '%d recently shipped orders are available for delay checks.', $tracked_orders, 'codela-commerce-toolkit' ),
                $tracked_orders
            ),
        ];

        if ( $notified_orders > 0 ) {
            $details[] = sprintf(
                _n( '%d delay alert was marked as sent in the last 30 days.', '%d delay alerts were marked as sent in the last 30 days.', $notified_orders, 'codela-commerce-toolkit' ),
                $notified_orders
            );
        }

        if ( ! $next_run ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 26;
            $snapshot['summary'] = __( 'Cargo Delay Monitor is active, but its background scheduler is not registered.', 'codela-commerce-toolkit' );
        } elseif ( 0 === $channels ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 58;
            $snapshot['summary'] = __( 'Cargo Delay Monitor is scheduled, but no customer alert channel is enabled.', 'codela-commerce-toolkit' );
        } elseif ( $last_scan > 0 || $notified_orders > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 90;
            $snapshot['summary'] = __( 'Cargo Delay Monitor has an active scheduler and recent scan evidence.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 54;
            $snapshot['summary'] = __( 'Cargo Delay Monitor is configured, but no scan evidence exists yet for runtime verification.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_eft_notify( array $snapshot ): array {
        $settings = self::get_module_settings( 'eft-notify' );
        $channels = self::count_enabled_channels( $settings, [ 'notify_admin_email', 'notify_admin_whatsapp', 'notify_admin_sms' ] );

        $requests      = self::count_recent_posts_by_type( 'codela_eft', 30 * DAY_IN_SECONDS );
        $open_requests = self::count_posts_by_meta( 'codela_eft', '_codela_status', 'open' );
        $processed     = self::count_recent_posts_by_meta( 'codela_eft', '_codela_status', 'processed', 30 * DAY_IN_SECONDS );
        $last_activity = self::latest_post_activity_ts( 'codela_eft' );

        $details = [
            sprintf(
                _n( '%d EFT notification was received in the last 30 days.', '%d EFT notifications were received in the last 30 days.', $requests, 'codela-commerce-toolkit' ),
                $requests
            ),
        ];

        if ( $open_requests > 0 ) {
            $details[] = sprintf(
                _n( '%d EFT notification is still pending review.', '%d EFT notifications are still pending review.', $open_requests, 'codela-commerce-toolkit' ),
                $open_requests
            );
        }

        if ( 0 === $channels ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 58;
            $snapshot['summary'] = __( 'Bank Transfer Notification Form is available, but admin alert channels are disabled.', 'codela-commerce-toolkit' );
        } elseif ( $requests > 0 && $processed > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 91;
            $snapshot['summary'] = __( 'Bank Transfer Notification Form has recent request and review evidence.', 'codela-commerce-toolkit' );
        } elseif ( $requests > 0 ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 64;
            $snapshot['summary'] = __( 'Bank Transfer Notification Form is receiving requests, but recent review evidence is missing.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 54;
            $snapshot['summary'] = __( 'Bank Transfer Notification Form is configured, but no recent payment notification exists for runtime verification.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_helpdesk( array $snapshot ): array {
        $tickets       = self::count_recent_posts_by_type( 'codela_ticket', 30 * DAY_IN_SECONDS );
        $open_tickets  = self::count_posts_by_meta_values( 'codela_ticket', '_ticket_status', [ 'open', 'waiting_admin', 'waiting_customer', 'in_progress' ] );
        $closed_tickets = self::count_recent_posts_by_meta_values( 'codela_ticket', '_ticket_status', [ 'closed', 'resolved' ], 30 * DAY_IN_SECONDS );
        $last_activity = self::latest_post_activity_ts( 'codela_ticket' );

        $details = [
            sprintf(
                _n( '%d support ticket was active in the last 30 days.', '%d support tickets were active in the last 30 days.', $tickets, 'codela-commerce-toolkit' ),
                $tickets
            ),
        ];

        if ( $open_tickets > 0 ) {
            $details[] = sprintf(
                _n( '%d support ticket is currently open.', '%d support tickets are currently open.', $open_tickets, 'codela-commerce-toolkit' ),
                $open_tickets
            );
        }

        if ( $tickets > 0 && $closed_tickets > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 91;
            $snapshot['summary'] = __( 'Support Inbox has recent ticket activity and resolution evidence.', 'codela-commerce-toolkit' );
        } elseif ( $open_tickets > 0 && $last_activity < ( time() - ( 7 * DAY_IN_SECONDS ) ) ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 61;
            $snapshot['summary'] = __( 'Support Inbox has open tickets without recent activity.', 'codela-commerce-toolkit' );
        } elseif ( $tickets > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 84;
            $snapshot['summary'] = __( 'Support Inbox has recent ticket activity.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 54;
            $snapshot['summary'] = __( 'Support Inbox is ready, but no ticket activity exists yet for runtime verification.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_kvkk( array $snapshot ): array {
        $settings = self::get_module_settings( 'kvkk' );
        $enabled  = ! empty( $settings['enabled'] );
        $required = ! empty( $settings['required'] );
        $has_text = '' !== trim( wp_strip_all_tags( (string) ( $settings['mesafeli_satis'] ?? '' ) . (string) ( $settings['on_bilgilendirme'] ?? '' ) ) );

        $consented_orders = self::count_recent_orders_by_meta_value( '_codela_kvkk_consent', 'yes', 30 * DAY_IN_SECONDS );
        $versioned_orders = self::count_recent_orders_by_meta( '_codela_kvkk_text_version', 30 * DAY_IN_SECONDS );
        $last_activity    = self::latest_order_meta_timestamp( '_codela_kvkk_text_version' );

        $details = [
            sprintf(
                _n( '%d recent order includes privacy consent metadata.', '%d recent orders include privacy consent metadata.', $versioned_orders, 'codela-commerce-toolkit' ),
                $versioned_orders
            ),
        ];

        if ( ! $enabled ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 44;
            $snapshot['summary'] = __( 'Privacy Consent is installed but currently disabled in module settings.', 'codela-commerce-toolkit' );
        } elseif ( $required && ! $has_text ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 57;
            $snapshot['summary'] = __( 'Privacy Consent is required, but agreement text is not configured.', 'codela-commerce-toolkit' );
        } elseif ( $consented_orders > 0 || $versioned_orders > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 92;
            $snapshot['summary'] = __( 'Privacy Consent is writing consent evidence to recent orders.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 55;
            $snapshot['summary'] = __( 'Privacy Consent is configured, but no recent checkout consent evidence exists yet.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_quote_pdf( array $snapshot ): array {
        $settings     = self::get_module_settings( 'quote-pdf' );
        $catalog_mode = ! empty( $settings['catalog_mode'] );
        $quotes       = self::count_recent_posts_by_type( 'codela_quote', 30 * DAY_IN_SECONDS );
        $priced       = self::count_recent_posts_by_numeric_meta( 'codela_quote', '_quote_total', 0, '>', 30 * DAY_IN_SECONDS );
        $approved     = self::count_recent_posts_by_meta_values( 'codela_quote', '_quote_status', [ 'approved', 'accepted' ], 30 * DAY_IN_SECONDS );
        $last_activity = self::latest_post_activity_ts( 'codela_quote' );

        $details = [
            sprintf(
                _n( '%d quote request was created in the last 30 days.', '%d quote requests were created in the last 30 days.', $quotes, 'codela-commerce-toolkit' ),
                $quotes
            ),
        ];

        if ( $priced > 0 ) {
            $details[] = sprintf(
                _n( '%d quote received pricing in the last 30 days.', '%d quotes received pricing in the last 30 days.', $priced, 'codela-commerce-toolkit' ),
                $priced
            );
        }

        if ( $quotes > 0 && ( $priced > 0 || $approved > 0 ) ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 91;
            $snapshot['summary'] = __( 'Quote & PDF has recent request and pricing evidence.', 'codela-commerce-toolkit' );
        } elseif ( $quotes > 0 ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 63;
            $snapshot['summary'] = __( 'Quote & PDF is receiving requests, but recent pricing evidence is missing.', 'codela-commerce-toolkit' );
        } elseif ( $catalog_mode ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 55;
            $snapshot['summary'] = __( 'Quote & PDF catalog mode is enabled, but no recent quote request exists for runtime verification.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 45;
            $snapshot['summary'] = __( 'Quote & PDF is available, but catalog mode is disabled and no recent quote activity exists.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_review_request( array $snapshot ): array {
        $settings = self::get_module_settings( 'review-request' );
        $enabled  = ! empty( $settings['enabled'] );
        $channels = self::count_enabled_channels( $settings, [ 'email_enabled', 'whatsapp_enabled', 'sms_enabled' ] );
        $next_run = wp_next_scheduled( 'codela_review_request_run' );

        $completed_orders = self::count_recent_orders_by_status( [ 'completed' ], 45 * DAY_IN_SECONDS );
        $sent_orders      = self::count_recent_orders_by_numeric_meta( '_codela_rr_sent', 0, '>', 45 * DAY_IN_SECONDS );
        $last_activity    = self::latest_order_meta_timestamp( '_codela_rr_sent' );

        $details = [
            sprintf(
                _n( '%d completed order is available for review request checks.', '%d completed orders are available for review request checks.', $completed_orders, 'codela-commerce-toolkit' ),
                $completed_orders
            ),
        ];

        if ( $sent_orders > 0 ) {
            $details[] = sprintf(
                _n( '%d review request was sent in the last 45 days.', '%d review requests were sent in the last 45 days.', $sent_orders, 'codela-commerce-toolkit' ),
                $sent_orders
            );
        }

        if ( ! $enabled ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 44;
            $snapshot['summary'] = __( 'Review Request is installed but currently disabled in module settings.', 'codela-commerce-toolkit' );
        } elseif ( 0 === $channels ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 24;
            $snapshot['summary'] = __( 'Review Request is enabled but no delivery channel is active.', 'codela-commerce-toolkit' );
        } elseif ( ! $next_run ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 26;
            $snapshot['summary'] = __( 'Review Request is enabled but its daily scheduler is not registered.', 'codela-commerce-toolkit' );
        } elseif ( $completed_orders > 0 && 0 === $sent_orders ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 61;
            $snapshot['summary'] = __( 'Review Request has completed orders but no recent send evidence.', 'codela-commerce-toolkit' );
        } elseif ( $sent_orders > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 91;
            $snapshot['summary'] = __( 'Review Request has an active scheduler and recent send evidence.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 54;
            $snapshot['summary'] = __( 'Review Request is configured, but no completed order activity exists yet for runtime verification.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_stock_alert( array $snapshot ): array {
        $settings  = self::get_module_settings( 'stock-alert' );
        $watching  = self::count_enabled_channels( $settings, [ 'notify_no_stock', 'notify_low_stock' ] );
        $channels  = self::count_enabled_channels( $settings, [ 'email_enabled', 'whatsapp_enabled', 'sms_enabled' ] );
        $email_ok  = is_email( (string) ( $settings['email_to'] ?? get_option( 'admin_email', '' ) ) );
        $low_stock = self::count_low_stock_products( (int) ( $settings['low_stock_threshold'] ?? 5 ) );
        $last_log  = self::latest_codela_log_ts( 'stock-alert' );

        $details = [
            sprintf(
                _n( '%d product currently qualifies for low-stock or out-of-stock monitoring.', '%d products currently qualify for low-stock or out-of-stock monitoring.', $low_stock, 'codela-commerce-toolkit' ),
                $low_stock
            ),
        ];

        if ( 0 === $watching ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 45;
            $snapshot['summary'] = __( 'Stock Alert is installed but stock trigger monitoring is disabled.', 'codela-commerce-toolkit' );
        } elseif ( ! $email_ok && 0 === $channels ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 24;
            $snapshot['summary'] = __( 'Stock Alert has triggers enabled but no valid alert recipient or delivery channel.', 'codela-commerce-toolkit' );
        } elseif ( $last_log > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 90;
            $snapshot['summary'] = __( 'Stock Alert has recent alert runtime evidence.', 'codela-commerce-toolkit' );
        } elseif ( $low_stock > 0 ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 62;
            $snapshot['summary'] = __( 'Stock Alert has products to watch, but no recent alert evidence exists yet.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 55;
            $snapshot['summary'] = __( 'Stock Alert is configured, but no current stock event exists for runtime verification.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_log;

        return $snapshot;
    }

    private static function analyze_live_visitor( array $snapshot ): array {
        $settings = self::get_module_settings( 'live-visitor' );
        $enabled  = ! empty( $settings['enabled'] );
        $rest_ok  = function_exists( 'rest_url' );
        $active   = self::count_live_visitor_transients();

        $details = [
            sprintf(
                _n( '%d live visitor session is currently tracked.', '%d live visitor sessions are currently tracked.', $active, 'codela-commerce-toolkit' ),
                $active
            ),
        ];

        if ( ! $enabled ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 44;
            $snapshot['summary'] = __( 'Live Visitor is installed but currently disabled in module settings.', 'codela-commerce-toolkit' );
        } elseif ( ! $rest_ok ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 25;
            $snapshot['summary'] = __( 'Live Visitor is enabled but WordPress REST routing is not available.', 'codela-commerce-toolkit' );
        } elseif ( $active > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 90;
            $snapshot['summary'] = __( 'Live Visitor has recent visitor ping evidence.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 56;
            $snapshot['summary'] = __( 'Live Visitor is configured, but no recent visitor ping exists for runtime verification.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $active > 0 ? time() : 0;

        return $snapshot;
    }

    private static function analyze_marketplace_sync( array $snapshot ): array {
        $settings = self::get_module_settings( 'marketplace-sync' );
        $enabled  = ! empty( $settings['enabled'] );
        $csv_url  = esc_url_raw( (string) ( $settings['csv_url'] ?? '' ) );
        $next_run = wp_next_scheduled( 'codela_marketplace_sync_cron' );
        $last_log = self::latest_codela_log_ts( 'marketplace-sync' );

        $details = [];
        if ( '' !== $csv_url ) {
            $details[] = __( 'Marketplace Sync has a saved CSV source URL.', 'codela-commerce-toolkit' );
        }

        if ( ! $enabled ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 44;
            $snapshot['summary'] = __( 'Marketplace Sync is installed but currently disabled in module settings.', 'codela-commerce-toolkit' );
        } elseif ( '' === $csv_url ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 22;
            $snapshot['summary'] = __( 'Marketplace Sync is enabled but no CSV source URL is configured.', 'codela-commerce-toolkit' );
        } elseif ( ! $next_run ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 26;
            $snapshot['summary'] = __( 'Marketplace Sync is enabled but its hourly scheduler is not registered.', 'codela-commerce-toolkit' );
        } elseif ( $last_log > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 90;
            $snapshot['summary'] = __( 'Marketplace Sync has an active scheduler and recent sync evidence.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 55;
            $snapshot['summary'] = __( 'Marketplace Sync is configured, but no recent sync evidence exists yet.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_log;

        return $snapshot;
    }

    private static function analyze_invoice_pdf( array $snapshot ): array {
        $settings = self::get_module_settings( 'invoice-pdf' );
        $enabled  = ! array_key_exists( 'enabled', $settings ) || ! empty( $settings['enabled'] );
        $visible  = self::count_enabled_channels( $settings, [ 'show_in_myaccount', 'show_in_email' ] );
        $invoice_activity = self::recent_invoice_artifact_activity( 60 * DAY_IN_SECONDS );
        $invoices         = (int) $invoice_activity['count'];
        $last_log         = self::latest_codela_log_ts( 'invoice-pdf' );
        $last_activity    = max( $last_log, (int) $invoice_activity['latest'] );
        $external_key     = (
            defined( 'CODELA_PRIVATE_PDF_ARTIFACT_KEY' )
            && '' !== trim( (string) constant( 'CODELA_PRIVATE_PDF_ARTIFACT_KEY' ) )
        ) || (
            defined( 'CODELA_PRIVATE_PDF_ARTIFACT_KEYRING' )
            && ! empty( constant( 'CODELA_PRIVATE_PDF_ARTIFACT_KEYRING' ) )
        );

        $details = [
            sprintf(
                _n( '%d recent order has an invoice PDF artifact.', '%d recent orders have invoice PDF artifacts.', $invoices, 'codela-commerce-toolkit' ),
                $invoices
            ),
            $external_key
                ? __( 'Private invoice encryption uses deployment-supplied key material.', 'codela-commerce-toolkit' )
                : __( 'Private invoice encryption currently uses a non-autoloaded WordPress database key; an external keyring provides stronger backup isolation.', 'codela-commerce-toolkit' ),
        ];

        if ( ! $enabled ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 44;
            $snapshot['summary'] = __( 'Private Invoice PDF is installed but currently disabled in module settings.', 'codela-commerce-toolkit' );
        } elseif ( 0 === $visible ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 58;
            $snapshot['summary'] = __( 'Private Invoice PDF is enabled but customer delivery is disabled for both My Account and email.', 'codela-commerce-toolkit' );
        } elseif ( $invoices > 0 && ! $external_key ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 76;
            $snapshot['summary'] = __( 'Private Invoice PDF is working, but its encryption key is stored with the WordPress database.', 'codela-commerce-toolkit' );
        } elseif ( $invoices > 0 || $last_log > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 91;
            $snapshot['summary'] = __( 'Private Invoice PDF has recent storage or delivery evidence.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 55;
            $snapshot['summary'] = __( 'Private Invoice PDF is configured, but no recent invoice evidence exists yet.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_accounting_export( array $snapshot ): array {
        $settings = self::get_module_settings( 'accounting-export' );
        $enabled  = ! array_key_exists( 'enabled', $settings ) || ! empty( $settings['enabled'] );
        $statuses = array_filter( (array) ( $settings['statuses'] ?? [] ) );
        $orders   = self::count_recent_orders_by_status( $statuses ?: [ 'processing', 'completed' ], 30 * DAY_IN_SECONDS );
        $last_log = self::latest_codela_log_ts( 'accounting-export' );

        $details = [
            sprintf(
                _n( '%d recent order matches the accounting export statuses.', '%d recent orders match the accounting export statuses.', $orders, 'codela-commerce-toolkit' ),
                $orders
            ),
        ];

        if ( ! $enabled ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 44;
            $snapshot['summary'] = __( 'Accounting Export is installed but currently disabled in module settings.', 'codela-commerce-toolkit' );
        } elseif ( empty( $statuses ) ) {
            $snapshot['state']   = 'warning';
            $snapshot['score']   = 58;
            $snapshot['summary'] = __( 'Accounting Export is enabled but export order statuses are not configured.', 'codela-commerce-toolkit' );
        } elseif ( $last_log > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 90;
            $snapshot['summary'] = __( 'Accounting Export has recent export configuration or automation evidence.', 'codela-commerce-toolkit' );
        } elseif ( $orders > 0 ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 56;
            $snapshot['summary'] = __( 'Accounting Export has eligible orders, but no recent export evidence exists yet.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 54;
            $snapshot['summary'] = __( 'Accounting Export is configured, but no eligible order activity exists yet.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_log;

        return $snapshot;
    }

    private static function analyze_address( array $snapshot ): array {
        $billing  = self::count_recent_orders_by_meta( '_codela_billing_neighborhood', 30 * DAY_IN_SECONDS );
        $shipping = self::count_recent_orders_by_meta( '_codela_shipping_neighborhood', 30 * DAY_IN_SECONDS );
        $last_activity = max(
            self::latest_order_meta_timestamp( '_codela_billing_neighborhood' ),
            self::latest_order_meta_timestamp( '_codela_shipping_neighborhood' ),
            self::latest_codela_log_ts( 'checkout_address' )
        );

        $details = [
            sprintf(
                _n( '%d recent order has neighborhood address metadata.', '%d recent orders have neighborhood address metadata.', $billing + $shipping, 'codela-commerce-toolkit' ),
                $billing + $shipping
            ),
        ];

        if ( ! class_exists( 'WooCommerce' ) ) {
            $snapshot['state']   = 'critical';
            $snapshot['score']   = 20;
            $snapshot['summary'] = __( 'Address Selector is active, but WooCommerce is not available for checkout field verification.', 'codela-commerce-toolkit' );
        } elseif ( $billing > 0 || $shipping > 0 || $last_activity > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 90;
            $snapshot['summary'] = __( 'Address Selector has recent checkout address evidence.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 55;
            $snapshot['summary'] = __( 'Address Selector is active, but no recent checkout address evidence exists yet.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function analyze_gift_wrap( array $snapshot ): array {
        $settings = self::get_module_settings( 'gift-wrap' );
        $enabled  = ! array_key_exists( 'enabled', $settings ) || ! empty( $settings['enabled'] );
        $orders   = self::count_recent_orders_by_meta_value( '_codela_gift_wrap', 'yes', 60 * DAY_IN_SECONDS );
        $last_activity = max( self::latest_order_meta_timestamp( '_codela_gift_wrap' ), self::latest_codela_log_ts( 'gift-wrap' ) );

        $details = [
            sprintf(
                _n( '%d recent order requested gift wrapping.', '%d recent orders requested gift wrapping.', $orders, 'codela-commerce-toolkit' ),
                $orders
            ),
        ];

        if ( ! $enabled ) {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 44;
            $snapshot['summary'] = __( 'Gift Wrap is installed but currently disabled in module settings.', 'codela-commerce-toolkit' );
        } elseif ( $orders > 0 || $last_activity > 0 ) {
            $snapshot['state']   = 'healthy';
            $snapshot['score']   = 90;
            $snapshot['summary'] = __( 'Gift Wrap has recent checkout selection evidence.', 'codela-commerce-toolkit' );
        } else {
            $snapshot['state']   = 'unknown';
            $snapshot['score']   = 55;
            $snapshot['summary'] = __( 'Gift Wrap is configured, but no recent checkout selection evidence exists yet.', 'codela-commerce-toolkit' );
        }

        $snapshot['details']          = $details;
        $snapshot['last_activity_ts'] = $last_activity;

        return $snapshot;
    }

    private static function build_default_actions( string $slug ): array {
        $settings_url = admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . rawurlencode( $slug ) );
        $brain_url    = codela_get_brain_tab_url( $slug );

        return [
            [
                'type'    => 'secondary',
                'action'  => 'open_url',
                'payload' => [ 'url' => esc_url_raw( $brain_url ) ],
                'label'   => __( 'Open Module Inbox', 'codela-commerce-toolkit' ),
                'icon'    => 'activity',
            ],
            [
                'type'    => 'secondary',
                'action'  => 'open_url',
                'payload' => [ 'url' => esc_url_raw( $settings_url ) ],
                'label'   => __( 'Open Module Settings', 'codela-commerce-toolkit' ),
                'icon'    => 'settings',
            ],
        ];
    }

    private static function count_states( array $modules ): array {
        $counts = [
            'healthy'  => 0,
            'warning'  => 0,
            'critical' => 0,
            'unknown'  => 0,
            'total'    => 0,
        ];

        foreach ( $modules as $module ) {
            if ( ! is_array( $module ) ) {
                continue;
            }

            $state = sanitize_key( (string) ( $module['state'] ?? 'unknown' ) );
            if ( ! isset( $counts[ $state ] ) ) {
                $state = 'unknown';
            }

            $counts[ $state ]++;
            $counts['total']++;
        }

        return $counts;
    }

    private static function get_module_settings( string $slug ): array {
        if ( function_exists( 'codela_suite' ) ) {
            $module = codela_suite()->get_module( sanitize_key( $slug ) );
            if ( $module && method_exists( $module, 'get_settings' ) ) {
                $settings = $module->get_settings();
                if ( is_array( $settings ) ) {
                    return codela_sanitize_settings( $settings );
                }
            }
        }

        $option_key = 'codela_' . str_replace( '-', '_', sanitize_key( $slug ) ) . '_settings';
        $raw        = get_option( $option_key, null );

        if ( function_exists( 'codela_b64_unserialize' ) ) {
            $raw = codela_b64_unserialize( $raw );
        }

        return is_array( $raw ) ? codela_sanitize_settings( $raw ) : [];
    }

    private static function has_required_values( array $settings, array $keys ): bool {
        foreach ( $keys as $key ) {
            if ( '' === trim( (string) ( $settings[ $key ] ?? '' ) ) ) {
                return false;
            }
        }

        return true;
    }

    private static function notification_channel_is_intended( array $settings, array $credential_keys, string $recipient_key = '' ): bool {
        foreach ( $credential_keys as $key ) {
            if ( '' !== trim( (string) ( $settings[ $key ] ?? '' ) ) ) {
                return true;
            }
        }

        if ( '' !== $recipient_key && '' !== trim( (string) ( $settings[ $recipient_key ] ?? '' ) ) ) {
            return true;
        }

        return ! empty( $settings['notify_customer'] );
    }

    private static function count_enabled_channels( array $settings, array $keys ): int {
        $count = 0;

        foreach ( $keys as $key ) {
            if ( ! empty( $settings[ $key ] ) ) {
                $count++;
            }
        }

        return $count;
    }

    private static function count_posts_by_meta( string $post_type, string $meta_key, string $meta_value ): int {
        $query = new \WP_Query(
            [
                'post_type'              => sanitize_key( $post_type ),
                'post_status'            => 'publish',
                'posts_per_page'         => 1,
                'fields'                 => 'ids',
                'no_found_rows'          => false,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'meta_query'             => [
                    [
                        'key'   => sanitize_key( $meta_key ),
                        'value' => sanitize_text_field( $meta_value ),
                    ],
                ],
            ]
        );

        return (int) $query->found_posts;
    }

    private static function count_posts_by_meta_values( string $post_type, string $meta_key, array $meta_values ): int {
        $query = new \WP_Query(
            [
                'post_type'              => sanitize_key( $post_type ),
                'post_status'            => 'publish',
                'posts_per_page'         => 1,
                'fields'                 => 'ids',
                'no_found_rows'          => false,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'meta_query'             => [
                    [
                        'key'     => sanitize_key( $meta_key ),
                        'value'   => array_map( 'sanitize_text_field', $meta_values ),
                        'compare' => 'IN',
                    ],
                ],
            ]
        );

        return (int) $query->found_posts;
    }

    private static function count_recent_posts_by_type( string $post_type, int $window ): int {
        $query = new \WP_Query(
            [
                'post_type'              => sanitize_key( $post_type ),
                'post_status'            => 'publish',
                'posts_per_page'         => 1,
                'fields'                 => 'ids',
                'no_found_rows'          => false,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'date_query'             => [
                    [
                        'after' => gmdate( 'Y-m-d H:i:s', time() - $window ),
                    ],
                ],
            ]
        );

        return (int) $query->found_posts;
    }

    private static function count_recent_posts_by_meta( string $post_type, string $meta_key, string $meta_value, int $window ): int {
        $query = new \WP_Query(
            [
                'post_type'              => sanitize_key( $post_type ),
                'post_status'            => 'publish',
                'posts_per_page'         => 1,
                'fields'                 => 'ids',
                'no_found_rows'          => false,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'date_query'             => [
                    [
                        'after' => gmdate( 'Y-m-d H:i:s', time() - $window ),
                    ],
                ],
                'meta_query'             => [
                    [
                        'key'   => sanitize_key( $meta_key ),
                        'value' => sanitize_text_field( $meta_value ),
                    ],
                ],
            ]
        );

        return (int) $query->found_posts;
    }

    private static function count_recent_posts_by_meta_values( string $post_type, string $meta_key, array $meta_values, int $window ): int {
        $query = new \WP_Query(
            [
                'post_type'              => sanitize_key( $post_type ),
                'post_status'            => 'publish',
                'posts_per_page'         => 1,
                'fields'                 => 'ids',
                'no_found_rows'          => false,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'date_query'             => [
                    [
                        'after' => gmdate( 'Y-m-d H:i:s', time() - $window ),
                    ],
                ],
                'meta_query'             => [
                    [
                        'key'     => sanitize_key( $meta_key ),
                        'value'   => array_map( 'sanitize_text_field', $meta_values ),
                        'compare' => 'IN',
                    ],
                ],
            ]
        );

        return (int) $query->found_posts;
    }

    private static function count_recent_posts_by_numeric_meta( string $post_type, string $meta_key, int $meta_value, string $compare, int $window ): int {
        $query = new \WP_Query(
            [
                'post_type'              => sanitize_key( $post_type ),
                'post_status'            => 'publish',
                'posts_per_page'         => 1,
                'fields'                 => 'ids',
                'no_found_rows'          => false,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'date_query'             => [
                    [
                        'after' => gmdate( 'Y-m-d H:i:s', time() - $window ),
                    ],
                ],
                'meta_query'             => [
                    [
                        'key'     => sanitize_key( $meta_key ),
                        'value'   => $meta_value,
                        'compare' => in_array( $compare, [ '>', '>=', '<', '<=', '=' ], true ) ? $compare : '>',
                        'type'    => 'NUMERIC',
                    ],
                ],
            ]
        );

        return (int) $query->found_posts;
    }

    private static function latest_post_activity_ts( string $post_type ): int {
        $query = new \WP_Query(
            [
                'post_type'              => sanitize_key( $post_type ),
                'post_status'            => 'publish',
                'posts_per_page'         => 1,
                'fields'                 => 'ids',
                'orderby'                => 'modified',
                'order'                  => 'DESC',
                'no_found_rows'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ]
        );

        $post_id = absint( $query->posts[0] ?? 0 );
        return $post_id > 0 ? (int) get_post_modified_time( 'U', true, $post_id ) : 0;
    }

    private static function count_recent_orders_by_status( array $statuses, int $window ): int {
        if ( ! function_exists( 'wc_get_orders' ) ) {
            return 0;
        }

        $orders = wc_get_orders(
            [
                'status'       => array_map( 'sanitize_key', $statuses ),
                'limit'        => 100,
                'return'       => 'ids',
                'date_created' => '>' . gmdate( 'Y-m-d H:i:s', time() - $window ),
            ]
        );

        return count( (array) $orders );
    }

    private static function count_recent_orders_by_meta( string $meta_key, int $window ): int {
        return self::count_recent_orders_by_meta_query(
            [
                [
                    'key'     => sanitize_key( $meta_key ),
                    'compare' => 'EXISTS',
                ],
            ],
            $window
        );
    }

    private static function count_recent_orders_by_meta_value( string $meta_key, string $meta_value, int $window ): int {
        return self::count_recent_orders_by_meta_query(
            [
                [
                    'key'   => sanitize_key( $meta_key ),
                    'value' => sanitize_text_field( $meta_value ),
                ],
            ],
            $window
        );
    }

    private static function count_recent_orders_by_numeric_meta( string $meta_key, int $meta_value, string $compare, int $window ): int {
        return self::count_recent_orders_by_meta_query(
            [
                [
                    'key'     => sanitize_key( $meta_key ),
                    'value'   => $meta_value,
                    'compare' => in_array( $compare, [ '>', '>=', '<', '<=', '=' ], true ) ? $compare : '>',
                    'type'    => 'NUMERIC',
                ],
            ],
            $window
        );
    }

    private static function count_low_stock_products( int $threshold ): int {
        if ( ! class_exists( 'WooCommerce' ) ) {
            return 0;
        }

        $threshold = -1 === $threshold ? (int) get_option( 'woocommerce_notify_low_stock_amount', 2 ) : max( 0, $threshold );
        $query     = new \WP_Query(
            [
                'post_type'              => [ 'product', 'product_variation' ],
                'post_status'            => 'publish',
                'posts_per_page'         => 1,
                'fields'                 => 'ids',
                'no_found_rows'          => false,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
                'meta_query'             => [
                    'relation' => 'AND',
                    [
                        'key'   => '_manage_stock',
                        'value' => 'yes',
                    ],
                    [
                        'key'     => '_stock',
                        'value'   => $threshold,
                        'compare' => '<=',
                        'type'    => 'NUMERIC',
                    ],
                ],
            ]
        );

        return (int) $query->found_posts;
    }

    private static function count_live_visitor_transients(): int {
        global $wpdb;

        if ( ! isset( $wpdb ) ) {
            return 0;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Hourly health snapshot counts plugin-owned live visitor transients.
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like( '_transient_codela_lv_' ) . '%'
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    private static function latest_codela_log_ts( string $module ): int {
        global $wpdb;

        if ( ! isset( $wpdb ) ) {
            return 0;
        }

        $module = sanitize_key( $module );
        $like   = '%' . $wpdb->esc_like( '"module":"' . $module . '"' ) . '%';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Hourly health snapshot reads plugin-owned log rows.
        $date = (string) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT post_date_gmt FROM {$wpdb->posts} WHERE post_type = %s AND post_content LIKE %s ORDER BY post_date_gmt DESC LIMIT 1",
                'codela_log',
                $like
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching

        return self::parse_gmt_timestamp( $date );
    }

    private static function count_recent_orders_by_meta_query( array $meta_query, int $window ): int {
        if ( ! function_exists( 'wc_get_orders' ) || ! function_exists( 'wc_get_order_statuses' ) ) {
            return 0;
        }

        $orders = wc_get_orders(
            [
                'status'       => function_exists( 'codela_get_wc_order_status_keys_safe' ) ? codela_get_wc_order_status_keys_safe() : [],
                'limit'        => 100,
                'return'       => 'ids',
                'date_created' => '>' . gmdate( 'Y-m-d H:i:s', time() - $window ),
                'meta_query'   => $meta_query,
            ]
        );

        return count( (array) $orders );
    }

    /**
     * Count only usable invoice records. Deletion tombstones deliberately keep
     * the canonical key for retry safety, so a plain meta EXISTS query would
     * incorrectly report them as customer-accessible invoices.
     *
     * @return array{count:int,latest:int}
     */
    private static function recent_invoice_artifact_activity( int $window ): array {
        if ( ! function_exists( 'wc_get_orders' ) || ! function_exists( 'wc_get_order_statuses' ) ) {
            return [ 'count' => 0, 'latest' => 0 ];
        }

        $orders = wc_get_orders(
            [
                'status'       => function_exists( 'codela_get_wc_order_status_keys_safe' ) ? codela_get_wc_order_status_keys_safe() : [],
                'limit'        => 100,
                'return'       => 'objects',
                'date_created' => '>' . gmdate( 'Y-m-d H:i:s', time() - $window ),
                'meta_query'   => [
                    'relation' => 'OR',
                    [
                        'key'     => '_codela_official_invoice_pdf_record',
                        'compare' => 'EXISTS',
                    ],
                    [
                        'key'     => '_codela_official_invoice_pdf',
                        'compare' => 'EXISTS',
                    ],
                ],
            ]
        );

        $count  = 0;
        $latest = 0;
        foreach ( (array) $orders as $order ) {
            if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
                continue;
            }

            $record = $order->get_meta( '_codela_official_invoice_pdf_record', true );
            $usable = is_array( $record )
                && '' === (string) ( $record['state'] ?? '' )
                && 'codela_private_pdf' === (string) ( $record['kind'] ?? '' )
                && ! empty( $record['artifact_id'] );
            if ( $usable ) {
                $count++;
                $latest = max( $latest, self::parse_gmt_timestamp( (string) ( $record['created_at'] ?? '' ) ) );
                continue;
            }

            $legacy = trim( (string) $order->get_meta( '_codela_official_invoice_pdf', true ) );
            if ( '' !== $legacy ) {
                $count++;
                if ( method_exists( $order, 'get_date_modified' ) ) {
                    $modified = $order->get_date_modified();
                    if ( $modified && method_exists( $modified, 'getTimestamp' ) ) {
                        $latest = max( $latest, (int) $modified->getTimestamp() );
                    }
                }
            }
        }

        return [ 'count' => $count, 'latest' => $latest ];
    }

    private static function latest_order_meta_timestamp( string $meta_key ): int {
        if ( ! function_exists( 'wc_get_orders' ) || ! function_exists( 'wc_get_order' ) || ! function_exists( 'wc_get_order_statuses' ) ) {
            return 0;
        }

        $orders = wc_get_orders(
            [
                'status'     => function_exists( 'codela_get_wc_order_status_keys_safe' ) ? codela_get_wc_order_status_keys_safe() : [],
                'limit'      => 50,
                'return'     => 'ids',
                'orderby'    => 'date',
                'order'      => 'DESC',
                'meta_query' => [
                    [
                        'key'     => sanitize_key( $meta_key ),
                        'compare' => 'EXISTS',
                    ],
                ],
            ]
        );

        $latest = 0;
        foreach ( (array) $orders as $order_id ) {
			$order = wc_get_order( absint( $order_id ) );
			if ( ! $order ) {
				continue;
			}

			$raw = $order->get_meta( sanitize_key( $meta_key ), true );
			if ( is_array( $raw ) ) {
				$raw = $raw['created_at'] ?? $raw['generated_at'] ?? '';
			}
            if ( is_numeric( $raw ) ) {
                $latest = max( $latest, absint( $raw ) );
                continue;
            }

            $latest = max( $latest, self::parse_gmt_timestamp( (string) $raw ) );
        }

        return $latest;
    }

    private static function count_active_webhook_flows( array $nodes ): int {
        $count = 0;

        foreach ( $nodes as $node ) {
            if ( ! is_array( $node ) ) {
                continue;
            }

            $type = sanitize_key( (string) ( $node['type'] ?? '' ) );
            if ( '' !== $type && false === strpos( $type, 'trigger_' ) ) {
                continue;
            }

            $count++;
        }

        return $count;
    }

    private static function parse_gmt_timestamp( string $value ): int {
        $value = trim( $value );
        if ( '' === $value ) {
            return 0;
        }

        $timestamp = strtotime( $value . ' GMT' );
        if ( false === $timestamp ) {
            $timestamp = strtotime( $value );
        }

        return false === $timestamp ? 0 : (int) $timestamp;
    }

    /** Persisted snapshots must not survive a change of available services. */
    private static function runtime_context(): string {
        $slugs = self::get_health_module_slugs();
        return ( class_exists( 'WooCommerce' ) ? 'woo:' : 'wp:' ) . hash( 'sha256', implode( ',', $slugs ) );
    }

    private static function cache_key( string $suffix ): string {
        if ( function_exists( 'codela_get_brain_cache_key' ) ) {
            return codela_get_brain_cache_key( $suffix );
        }

        return 'codela_brain_' . sanitize_key( $suffix );
    }
}
