<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
namespace Codela\System\CodelaBrain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/class-task-prioritizer.php';
require_once __DIR__ . '/class-action-router.php';
require_once __DIR__ . '/class-health-engine.php';
require_once __DIR__ . '/class-policy-engine.php';
require_once __DIR__ . '/class-autopilot-engine.php';
require_once __DIR__ . '/providers/class-cargo-workflow-provider.php';
require_once __DIR__ . '/providers/class-delivery-reconciliation-provider.php';
require_once __DIR__ . '/providers/class-eft-advisory-provider.php';
require_once __DIR__ . '/providers/class-fraud-advisory-provider.php';
require_once __DIR__ . '/providers/class-helpdesk-advisory-provider.php';
require_once __DIR__ . '/providers/class-notifications-advisory-provider.php';
require_once __DIR__ . '/providers/class-operational-signals-provider.php';
require_once __DIR__ . '/providers/class-quote-advisory-provider.php';
require_once __DIR__ . '/providers/class-webhook-advisory-provider.php';
require_once __DIR__ . '/providers/class-identity-advisory-provider.php';

class Brain {

    public static function get_tasks( int $limit = 20 ): array {
        $limit     = max( 1, min( 100, $limit ) );
        $cache_key = self::cache_key( 'tasks_v6_' . $limit );
        $cached    = get_transient( $cache_key );

        if ( is_array( $cached ) ) {
            return self::with_portal_tasks( self::with_manual_module_tasks( $cached, $limit ), $limit );
        }

        $tasks = self::enrich_tasks( self::noise_gate_tasks( self::dedupe_tasks( self::apply_notification_infrastructure_gate( self::get_provider_tasks( $limit ) ) ) ) );

        if ( class_exists( __NAMESPACE__ . '\TaskPrioritizer' ) ) {
            $tasks = TaskPrioritizer::sort( $tasks );
        }

        $tasks = array_slice( $tasks, 0, $limit );
        set_transient( $cache_key, $tasks, 30 );

        return self::with_portal_tasks( self::with_manual_module_tasks( $tasks, $limit ), $limit );
    }

    /**
     * Add trusted, active module approval tasks to the admin inbox.
     * Never feed these into the native task cache or background automation.
     * Providers must return their current pending state, not cached approvals.
     *
     * @param array $tasks Existing native tasks.
     * @param int   $limit Maximum inbox entries.
     * @return array
     */
    private static function with_manual_module_tasks( array $tasks, int $limit ): array {
        if ( ! function_exists( 'has_filter' ) || ! has_filter( 'codela_brain_manual_module_tasks' ) || ! is_admin() || ! current_user_can( 'manage_options' ) || wp_doing_cron() || ! function_exists( 'codela_is_module_active' ) ) {
            return $tasks;
        }

        $provided = apply_filters( 'codela_brain_manual_module_tasks', [], $limit );
        if ( ! is_array( $provided ) || empty( $provided ) ) {
            return $tasks;
        }

        $manual = [];
        foreach ( $provided as $task ) {
            if ( ! is_array( $task ) ) {
                continue;
            }
            $module = sanitize_key( (string) ( $task['module'] ?? '' ) );
            $id = sanitize_key( (string) ( $task['id'] ?? '' ) );
            if ( '' === $module || '' === $id || 0 !== strpos( $id, $module . '_' ) || ! codela_is_module_active( $module ) ) {
                continue;
            }

            $actions = [];
            foreach ( (array) ( $task['actions'] ?? [] ) as $action ) {
                if ( ! is_array( $action ) ) {
                    continue;
                }
                $name = sanitize_key( (string) ( $action['action'] ?? '' ) );
                if ( 0 !== strpos( $name, $module . '_' ) ) {
                    continue;
                }
                $payload = is_array( $action['payload'] ?? null ) ? $action['payload'] : [];
                $payload['codela_manual_module'] = 1;
                $payload['module'] = $module;
                $payload['task_key'] = $id;
                $action['payload'] = $payload;
                $action['action'] = $name;
                $actions[] = $action;
            }
            if ( empty( $actions ) ) {
                continue;
            }
            $task['id'] = $id;
            $task['module'] = $module;
            $task['actions'] = $actions;
            $manual[] = $task;
        }

        $combined = self::dedupe_tasks( array_merge( $tasks, self::enrich_tasks( $manual ) ) );
        return array_slice( TaskPrioritizer::sort( $combined ), 0, $limit );
    }

    private static function portal_admin_context(): bool {
        return function_exists( '\\Codela\\ClientPortal\\brain_tasks' ) && is_admin() && current_user_can( 'manage_options' ) && ! wp_doing_cron();
    }

    private static function with_portal_tasks( array $tasks, int $limit ): array {
        if ( ! self::portal_admin_context() ) { return $tasks; }
        $portal_tasks = self::enrich_tasks( \Codela\ClientPortal\brain_tasks( $limit ) );
        return array_slice( TaskPrioritizer::sort( self::dedupe_tasks( array_merge( $tasks, $portal_tasks ) ) ), 0, $limit );
    }

    public static function get_counts(): array {
        $cache_key = self::cache_key( 'counts_v3' );
        $cached    = get_transient( $cache_key );
        $manual_context = self::portal_admin_context() || ( function_exists( 'has_filter' ) && has_filter( 'codela_brain_manual_module_tasks' ) && is_admin() && current_user_can( 'manage_options' ) && ! wp_doing_cron() );

        if ( ! $manual_context && is_array( $cached ) ) {
            return $cached;
        }

        $manage_modules = function_exists( 'codela_get_manage_modules' ) ? codela_get_manage_modules() : [];
        $counts         = [];

        foreach ( array_keys( $manage_modules ) as $slug ) {
            $counts[ $slug ] = 0;
        }

        foreach ( self::get_tasks( 100 ) as $task ) {
            $slug = sanitize_key( (string) ( $task['module'] ?? '' ) );
            if ( '' === $slug ) {
                continue;
            }

            if ( ! isset( $counts[ $slug ] ) ) {
                $counts[ $slug ] = 0;
            }

            $counts[ $slug ] += self::count_task_items( $task );
        }

        if ( ! $manual_context ) {
            set_transient( $cache_key, $counts, 30 );
        }

        return $counts;
    }

    public static function get_total_urgent_count(): int {
        return array_sum( self::get_counts() );
    }

    public static function get_summary(): array {
        $cache_key = self::cache_key( 'summary_v3' );
        $cached    = get_transient( $cache_key );
        $manual_context = self::portal_admin_context() || ( function_exists( 'has_filter' ) && has_filter( 'codela_brain_manual_module_tasks' ) && is_admin() && current_user_can( 'manage_options' ) && ! wp_doing_cron() );

        if ( ! $manual_context && is_array( $cached ) ) {
            return $cached;
        }

        $tasks          = self::get_tasks( 100 );
        $module_counts  = [];
        $critical_count = 0;

        foreach ( $tasks as $task ) {
            $item_count = self::count_task_items( $task );
            $slug = sanitize_key( (string) ( $task['module'] ?? '' ) );
            if ( '' !== $slug ) {
                if ( ! isset( $module_counts[ $slug ] ) ) {
                    $module_counts[ $slug ] = 0;
                }
                $module_counts[ $slug ] += $item_count;
            }

            $severity = sanitize_key( (string) ( $task['severity'] ?? '' ) );
            $color    = strtolower( (string) ( $task['color'] ?? '' ) );
            if ( 'critical' === $severity || false !== strpos( $color, 'red' ) || false !== strpos( $color, 'danger' ) || false !== strpos( $color, '--cdl-red' ) ) {
                $critical_count += $item_count;
            }
        }

        $webhook_stats = Providers\WebhookAdvisoryProvider::get_stats();
        $signals       = Providers\OperationalSignalsProvider::get_signals();
        $health        = class_exists( __NAMESPACE__ . '\HealthEngine' ) ? HealthEngine::get_snapshot() : [ 'counts' => [] ];
        $autopilot     = class_exists( __NAMESPACE__ . '\AutopilotEngine' ) ? AutopilotEngine::get_summary() : [ 'counts' => [], 'latest' => [] ];
        $health_counts = is_array( $health['counts'] ?? null ) ? $health['counts'] : [];
        $task_modules  = self::get_task_module_map( $tasks );
        $failed_count  = self::get_failed_operation_count( $tasks );
        if ( empty( $task_modules['webhooks'] ) ) {
            $failed_count += (int) ( $webhook_stats['failed'] ?? 0 );
        }
        if ( empty( $task_modules['notifications'] ) ) {
            $failed_count += (int) ( $signals['module_counts']['notifications'] ?? 0 );
        }
        $repeat_label  = (string) ( $webhook_stats['repeat_label'] ?? '' );

        foreach ( (array) ( $signals['module_counts'] ?? [] ) as $slug => $count ) {
            $slug = sanitize_key( (string) $slug );
            if ( '' === $slug ) {
                continue;
            }

            if ( isset( $task_modules[ $slug ] ) ) {
                continue;
            }

            if ( ! isset( $module_counts[ $slug ] ) ) {
                $module_counts[ $slug ] = 0;
            }
            $module_counts[ $slug ] += (int) $count;
        }

        arsort( $module_counts );
        $problem_slug  = key( $module_counts );
        $problem_label = $problem_slug ? self::get_module_label( (string) $problem_slug ) : __( 'No module', 'codela-commerce-toolkit' );

        if ( '' === $repeat_label ) {
            $repeat_label = $failed_count > 0
                ? __( 'Errors need review', 'codela-commerce-toolkit' )
                : __( 'No repeating issue', 'codela-commerce-toolkit' );
        }

        $findings = [];
        if ( $failed_count > 0 ) {
            $findings[] = sprintf(
                _n( '%d failed operation needs review.', '%d failed operations need review.', $failed_count, 'codela-commerce-toolkit' ),
                $failed_count
            );
        }

        if ( $problem_slug && ! empty( $module_counts[ $problem_slug ] ) ) {
            $findings[] = sprintf(
                __( '%1$s has %2$d active signal(s).', 'codela-commerce-toolkit' ),
                $problem_label,
                (int) $module_counts[ $problem_slug ]
            );
        }

        if ( ! empty( $webhook_stats['failed'] ) && empty( $task_modules['webhooks'] ) ) {
            $findings[] = __( 'Webhook delivery logs contain failed or unanswered actions.', 'codela-commerce-toolkit' );
        }

        if ( (int) ( $health_counts['critical'] ?? 0 ) > 0 ) {
            $findings[] = sprintf(
                _n( '%d module failed the latest health verification.', '%d modules failed the latest health verification.', (int) $health_counts['critical'], 'codela-commerce-toolkit' ),
                (int) $health_counts['critical']
            );
        }

        if ( (int) ( $health_counts['warning'] ?? 0 ) > 0 ) {
            $findings[] = sprintf(
                _n( '%d module needs configuration or runtime review.', '%d modules need configuration or runtime review.', (int) $health_counts['warning'], 'codela-commerce-toolkit' ),
                (int) $health_counts['warning']
            );
        }

        if ( (int) ( $health_counts['unknown'] ?? 0 ) > 0 ) {
            $findings[] = sprintf(
                _n( '%d active module is still unverified because no recent runtime evidence was found.', '%d active modules are still unverified because no recent runtime evidence was found.', (int) $health_counts['unknown'], 'codela-commerce-toolkit' ),
                (int) $health_counts['unknown']
            );
        }

        foreach ( (array) ( $signals['findings'] ?? [] ) as $finding ) {
            $finding = is_array( $finding ) ? $finding : [ 'text' => (string) $finding, 'module' => '' ];
            $module  = sanitize_key( (string) ( $finding['module'] ?? '' ) );

            if ( '' !== $module && self::task_module_exists( $tasks, $module ) ) {
                continue;
            }

            if ( ! empty( $finding['text'] ) ) {
                $findings[] = (string) $finding['text'];
            }
        }

        if ( empty( $findings ) ) {
            $findings[] = __( 'No critical issue detected right now.', 'codela-commerce-toolkit' );
        }

        $summary = [
            'cards'    => [
                [
                    'label' => __( 'Critical Issues', 'codela-commerce-toolkit' ),
                    'value' => (string) $critical_count,
                    'desc'  => __( 'Needs immediate review', 'codela-commerce-toolkit' ),
                    'icon'  => 'alert-triangle',
                    'color' => 'var(--cdl-red)',
                ],
                [
                    'label' => __( 'Failed Operations', 'codela-commerce-toolkit' ),
                    'value' => (string) $failed_count,
                    'desc'  => __( 'Detected from recent logs', 'codela-commerce-toolkit' ),
                    'icon'  => 'activity',
                    'color' => 'var(--cdl-orange)',
                ],
                [
                    'label' => __( 'Problem Module', 'codela-commerce-toolkit' ),
                    'value' => $problem_label,
                    'desc'  => __( 'Most active signal source', 'codela-commerce-toolkit' ),
                    'icon'  => 'box',
                    'color' => 'var(--cdl-blue)',
                ],
                [
                    'label' => __( 'Repeating Error', 'codela-commerce-toolkit' ),
                    'value' => $repeat_label,
                    'desc'  => __( 'Grouped by Brain', 'codela-commerce-toolkit' ),
                    'icon'  => 'refresh-cw',
                    'color' => 'var(--cdl-color-mid)',
                ],
                [
                    'label' => __( 'Healthy Modules', 'codela-commerce-toolkit' ),
                    'value' => (string) (int) ( $health_counts['healthy'] ?? 0 ),
                    'desc'  => __( 'Passed latest verification', 'codela-commerce-toolkit' ),
                    'icon'  => 'check-circle',
                    'color' => 'var(--cdl-green)',
                ],
                [
                    'label' => __( 'Unverified Modules', 'codela-commerce-toolkit' ),
                    'value' => (string) ( (int) ( $health_counts['warning'] ?? 0 ) + (int) ( $health_counts['critical'] ?? 0 ) + (int) ( $health_counts['unknown'] ?? 0 ) ),
                    'desc'  => __( 'Need health confirmation', 'codela-commerce-toolkit' ),
                    'icon'  => 'shield-alert',
                    'color' => 'var(--cdl-orange)',
                ],
            ],
            'findings' => array_slice( $findings, 0, 4 ),
            'actions'  => array_slice( self::filter_duplicate_actions( array_merge( (array) ( $signals['actions'] ?? [] ), self::get_health_actions( $health ) ), $tasks ), 0, 4 ),
            'health'   => $health,
            'autopilot'=> $autopilot,
        ];

        if ( ! $manual_context ) {
            set_transient( $cache_key, $summary, 30 );
        }

        return $summary;
    }

    public static function can_use_manage_module( string $slug ): bool {
        $slug           = sanitize_key( $slug );
        $manage_modules = function_exists( 'codela_get_manage_modules' ) ? codela_get_manage_modules() : [];
        $active_modules = function_exists( 'codela_get_active_modules' ) ? codela_get_active_modules() : [];

        if ( ! isset( $manage_modules[ $slug ] ) ) {
            return false;
        }

        return in_array( $slug, $active_modules, true );
    }

    public static function handle_inline_action( string $task, array $payload ) {
        return class_exists( __NAMESPACE__ . '\ActionRouter' )
            ? ActionRouter::handle( $task, $payload )
            : new \WP_Error( 'codela_brain_router_missing', __( 'Codela Brain action router is not available.', 'codela-commerce-toolkit' ) );
    }

    public static function get_module_label( string $slug ): string {
        $slug = sanitize_key( $slug );
        $meta = function_exists( 'codela_get_module_meta' ) ? codela_get_module_meta( $slug ) : [];

        if ( function_exists( 'codela_get_module_manage_label' ) ) {
            return codela_get_module_manage_label( $slug, is_array( $meta ) ? $meta : [] );
        }

        if ( is_array( $meta ) && ! empty( $meta['name'] ) ) {
            return (string) $meta['name'];
        }

        return ucwords( str_replace( '-', ' ', $slug ) );
    }

    public static function count_task_items( array $task ): int {
        return 1;
    }

    public static function is_task_resolved( string $task_key, array $task = [] ): bool {
        global $wpdb;

        $task_key = sanitize_key( $task_key );
        if ( '' === $task_key ) {
            return false;
        }

        $resolution = self::get_task_resolution( $task_key );
        if ( ! empty( $resolution['resolved'] ) ) {
            $last_seen = self::get_task_last_seen_ts( $task );
            $resolved_at = absint( $resolution['resolved_at'] ?? 0 );

            if ( $last_seen > 0 && $resolved_at > 0 && $last_seen > $resolved_at ) {
                self::mark_task_reopened( $task_key, $last_seen );
                return false;
            }

            return true;
        }

        if ( ! isset( $wpdb ) ) {
            return false;
        }

        $table = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix ) . 'codela_logs';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Brain checks resolved task markers in the plugin private log table using a validated table name.
        $exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        if ( $exists !== $table ) {
            return false;
        }

        $resolved = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}
                WHERE event = %s
                  AND data LIKE %s
                  AND data LIKE %s
                LIMIT 1",
                'action_resolved',
                '%"task_key":"' . $wpdb->esc_like( $task_key ) . '"%',
                '%"status":"resolved"%'
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $resolved > 0;
    }

    public static function mark_task_resolved( string $task_key, array $args = [] ): void {
        $task_key = sanitize_key( $task_key );
        if ( '' === $task_key ) {
            return;
        }

        $store = self::get_resolution_store();
        $now   = time();

        $store[ $task_key ] = array_merge(
            is_array( $store[ $task_key ] ?? null ) ? $store[ $task_key ] : [],
            [
                'resolved'          => true,
                'resolution_status' => sanitize_key( (string) ( $args['resolution_status'] ?? 'resolved' ) ),
                'resolved_at'       => absint( $args['resolved_at'] ?? $now ),
                'resolved_by'       => absint( $args['resolved_by'] ?? get_current_user_id() ),
                'resolution_source' => sanitize_key( (string) ( $args['resolution_source'] ?? 'brain_action' ) ),
                'last_seen'         => absint( $args['last_seen'] ?? 0 ),
                'updated_at'        => $now,
            ]
        );

        self::update_resolution_store( $store );
    }

    public static function get_task_resolution( string $task_key ): array {
        $task_key = sanitize_key( $task_key );
        if ( '' === $task_key ) {
            return [
                'resolved'          => false,
                'resolution_status' => 'open',
            ];
        }

        $store = self::get_resolution_store();
        $entry = is_array( $store[ $task_key ] ?? null ) ? $store[ $task_key ] : [];

        return array_merge(
            [
                'resolved'          => false,
                'resolution_status' => 'open',
                'resolved_at'       => 0,
                'resolved_by'       => 0,
                'resolution_source' => '',
                'last_seen'         => 0,
                'repeat_count'      => 0,
                'updated_at'        => 0,
            ],
            $entry
        );
    }

    private static function mark_task_reopened( string $task_key, int $last_seen ): void {
        $store = self::get_resolution_store();
        $entry = is_array( $store[ $task_key ] ?? null ) ? $store[ $task_key ] : [];

        $entry['resolved']          = false;
        $entry['resolution_status'] = 'reopened';
        $entry['last_seen']         = max( absint( $entry['last_seen'] ?? 0 ), absint( $last_seen ) );
        $entry['repeat_count']      = absint( $entry['repeat_count'] ?? 0 ) + 1;
        $entry['updated_at']        = time();

        $store[ $task_key ] = $entry;
        self::update_resolution_store( $store );
    }

    private static function get_task_last_seen_ts( array $task ): int {
        if ( isset( $task['last_seen_ts'] ) ) {
            return absint( $task['last_seen_ts'] );
        }

        if ( isset( $task['metrics']['last_seen_ts'] ) ) {
            return absint( $task['metrics']['last_seen_ts'] );
        }

        return 0;
    }

    private static function get_resolution_store(): array {
        $store = get_option( 'codela_brain_resolutions', [] );
        return is_array( $store ) ? $store : [];
    }

    private static function update_resolution_store( array $store ): void {
        if ( count( $store ) > 500 ) {
            uasort(
                $store,
                static function( $a, $b ): int {
                    return absint( $b['updated_at'] ?? 0 ) <=> absint( $a['updated_at'] ?? 0 );
                }
            );
            $store = array_slice( $store, 0, 500, true );
        }

        update_option( 'codela_brain_resolutions', $store, false );

        if ( function_exists( 'codela_bump_brain_cache_version' ) ) {
            codela_bump_brain_cache_version();
        }
    }

    private static function get_provider_tasks( int $limit ): array {
        $brain_tasks = [];

        foreach ( self::get_task_providers() as $provider ) {
            if ( ! is_callable( [ $provider, 'get_tasks' ] ) ) {
                continue;
            }

            $provider_tasks = call_user_func( [ $provider, 'get_tasks' ] );
            if ( is_array( $provider_tasks ) ) {
                $brain_tasks = array_merge( $brain_tasks, $provider_tasks );
            }
        }

        if ( function_exists( 'codela_theme_update_brain_tasks' ) ) {
            $brain_tasks = array_merge( $brain_tasks, codela_theme_update_brain_tasks() );
        }
        return $brain_tasks;
    }

    private static function get_task_providers(): array {
        return [
            Providers\CargoWorkflowProvider::class,
            Providers\HelpdeskAdvisoryProvider::class,
            Providers\FraudAdvisoryProvider::class,
            Providers\EftAdvisoryProvider::class,
            Providers\WebhookAdvisoryProvider::class,
            Providers\IdentityAdvisoryProvider::class,
            Providers\DeliveryReconciliationProvider::class,
            Providers\NotificationsAdvisoryProvider::class,
            Providers\QuoteAdvisoryProvider::class,
            Providers\OperationalSignalsProvider::class,
        ];
    }

    private static function apply_notification_infrastructure_gate( array $tasks ): array {
        // A disabled notification system is not a configuration fault.
        if ( ! function_exists( 'codela_is_module_active' ) || ! codela_is_module_active( 'notifications' ) ) {
            return $tasks;
        }
        $status = self::get_notification_infrastructure_status();
        if ( ! empty( $status['configured'] ) ) {
            return $tasks;
        }

        $suppressed_modules = [
            'webhooks'         => true,
            'notifications'    => true,
            'cart-recovery'    => true,
            'payment-reminder' => true,
            'delay-monitor'    => true,
            'review-request'   => true,
            'stock-alert'      => true,
        ];

        $filtered = [];
        foreach ( $tasks as $task ) {
            if ( ! is_array( $task ) ) {
                continue;
            }

            $module   = sanitize_key( (string) ( $task['module'] ?? '' ) );
            $category = sanitize_key( (string) ( $task['category'] ?? '' ) );
            if ( isset( $suppressed_modules[ $module ] ) && in_array( $category, [ 'delivery', 'automation' ], true ) ) {
                continue;
            }

            $filtered[] = $task;
        }

        array_unshift( $filtered, self::build_notification_infrastructure_task( $status ) );

        return $filtered;
    }

    private static function build_notification_infrastructure_task( array $status ): array {
        $missing = array_filter( array_map( 'strval', (array) ( $status['missing'] ?? [] ) ) );

        return [
            'id'           => 'brain_notification_infrastructure_config',
            'module'       => 'notifications',
            'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
            'title'        => __( 'Notification channels need configuration', 'codela-commerce-toolkit' ),
            'desc'         => __( 'Brain will not list every module delivery warning until at least one Email, SMS, or WhatsApp channel is fully configured.', 'codela-commerce-toolkit' ),
            'time'         => __( 'Now', 'codela-commerce-toolkit' ),
            'last_seen_ts' => time(),
            'color'        => 'var(--cdl-orange)',
            'icon'         => 'settings',
            'reason'       => ! empty( $missing )
                ? sprintf(
                    /* translators: %s: missing notification channel labels. */
                    __( 'Missing or incomplete channels: %s.', 'codela-commerce-toolkit' ),
                    implode( ', ', $missing )
                )
                : __( 'No notification channel has enough configuration evidence for runtime delivery checks.', 'codela-commerce-toolkit' ),
            'impact'       => __( 'Delivery checks from other modules would create repeated noise instead of pointing to the real configuration problem.', 'codela-commerce-toolkit' ),
            'suggestion'   => __( 'Configure at least one channel first, then Brain can verify module-level delivery problems with stronger evidence.', 'codela-commerce-toolkit' ),
            'confidence'   => 0.94,
            'source'       => __( 'Notification configuration', 'codela-commerce-toolkit' ),
            'severity'     => 'warning',
            'category'     => 'delivery',
            'root_cause'   => 'notification_infrastructure_missing',
            'metrics'      => [
                'configured_channels' => 0,
                'missing_channels'    => count( $missing ),
                'last_seen_ts'        => time(),
            ],
            'actions'      => [
                [
                    'type'    => 'primary',
                    'action'  => 'open_url',
                    'payload' => [ 'url' => esc_url_raw( admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=notifications' ) ) ],
                    'label'   => __( 'Open notification settings', 'codela-commerce-toolkit' ),
                    'icon'    => 'settings',
                ],
                [
                    'type'    => 'secondary',
                    'action'  => 'open_url',
                    'payload' => [ 'url' => esc_url_raw( admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=email' ) ) ],
                    'label'   => __( 'Configure Email', 'codela-commerce-toolkit' ),
                    'icon'    => 'mail',
                ],
            ],
        ];
    }

    private static function get_notification_infrastructure_status(): array {
        $missing = [];

        $email_active    = function_exists( 'codela_is_module_active' ) && codela_is_module_active( 'email' );
        $sms_active      = function_exists( 'codela_is_module_active' ) && codela_is_module_active( 'sms' );
        $whatsapp_active = function_exists( 'codela_is_module_active' ) && codela_is_module_active( 'whatsapp' );

        $email_settings    = self::get_module_settings_for_gate( 'email' );
        $sms_settings      = self::get_module_settings_for_gate( 'sms' );
        $whatsapp_settings = self::get_module_settings_for_gate( 'whatsapp' );

        $configured = 0;
        if ( $email_active && is_email( (string) ( $email_settings['admin_email'] ?? '' ) ) ) {
            $configured++;
        } else {
            $missing[] = __( 'Email', 'codela-commerce-toolkit' );
        }

        if ( $sms_active && self::has_required_gate_values( $sms_settings, [ 'twilio_sid', 'twilio_token', 'twilio_sender' ] ) ) {
            $configured++;
        } else {
            $missing[] = __( 'SMS', 'codela-commerce-toolkit' );
        }

        if ( $whatsapp_active && self::has_required_gate_values( $whatsapp_settings, [ 'twilio_sid', 'twilio_token', 'twilio_number' ] ) ) {
            $configured++;
        } else {
            $missing[] = __( 'WhatsApp', 'codela-commerce-toolkit' );
        }

        return [
            'configured' => $configured > 0,
            'count'      => $configured,
            'missing'    => $missing,
        ];
    }

    private static function get_module_settings_for_gate( string $slug ): array {
        if ( function_exists( 'codela_suite' ) ) {
            $module = codela_suite()->get_module( sanitize_key( $slug ) );
            if ( $module && method_exists( $module, 'get_settings' ) ) {
                $settings = $module->get_settings();
                if ( is_array( $settings ) ) {
                    return function_exists( 'codela_sanitize_settings' ) ? codela_sanitize_settings( $settings ) : $settings;
                }
            }
        }

        $option_key = 'codela_' . str_replace( '-', '_', sanitize_key( $slug ) ) . '_settings';
        $raw        = get_option( $option_key, null );

        if ( function_exists( 'codela_b64_unserialize' ) ) {
            $raw = codela_b64_unserialize( $raw );
        }

        return is_array( $raw ) && function_exists( 'codela_sanitize_settings' ) ? codela_sanitize_settings( $raw ) : ( is_array( $raw ) ? $raw : [] );
    }

    private static function has_required_gate_values( array $settings, array $keys ): bool {
        foreach ( $keys as $key ) {
            if ( '' === trim( (string) ( $settings[ $key ] ?? '' ) ) ) {
                return false;
            }
        }

        return true;
    }

    private static function noise_gate_tasks( array $tasks ): array {
        $best   = [];
        $result = [];

        foreach ( $tasks as $task ) {
            if ( ! is_array( $task ) ) {
                continue;
            }

            $fingerprint = self::get_noise_fingerprint( $task );
            $priority    = self::get_noise_priority( $task );

            if ( '' === $fingerprint ) {
                $result[] = $task;
                continue;
            }

            if (
                ! isset( $best[ $fingerprint ] )
                || $priority > (int) ( $best[ $fingerprint ]['priority'] ?? 0 )
            ) {
                $best[ $fingerprint ] = [
                    'priority' => $priority,
                    'task'     => $task,
                ];
            }
        }

        foreach ( $best as $entry ) {
            $result[] = $entry['task'];
        }

        return self::dedupe_tasks( $result );
    }

    private static function get_noise_fingerprint( array $task ): string {
        $module = sanitize_key( (string) ( $task['module'] ?? '' ) );
        if ( '' === $module ) {
            return '';
        }

        $id = sanitize_key( (string) ( $task['id'] ?? '' ) );
        if ( '' === $id ) {
            return '';
        }

        return sanitize_key( $module . '_' . $id );
    }

    private static function get_noise_priority( array $task ): int {
        $id     = sanitize_key( (string) ( $task['id'] ?? '' ) );
        $source = strtolower( (string) ( $task['source'] ?? '' ) );

        if ( false !== strpos( $source, 'webhook' ) || false !== strpos( $id, 'brain_webhooks_' ) ) {
            return 100;
        }

        return 70;
    }

    private static function task_module_exists( array $tasks, string $module ): bool {
        foreach ( $tasks as $task ) {
            if ( sanitize_key( (string) ( $task['module'] ?? '' ) ) === $module ) {
                return true;
            }
        }

        return false;
    }

    private static function get_task_module_map( array $tasks ): array {
        $modules = [];

        foreach ( $tasks as $task ) {
            if ( ! is_array( $task ) ) {
                continue;
            }

            $module = sanitize_key( (string) ( $task['module'] ?? '' ) );
            if ( '' !== $module ) {
                $modules[ $module ] = true;
            }
        }

        return $modules;
    }

    private static function get_failed_operation_count( array $tasks ): int {
        $count = 0;

        foreach ( $tasks as $task ) {
            if ( ! is_array( $task ) ) {
                continue;
            }

            $module = sanitize_key( (string) ( $task['module'] ?? '' ) );
            if ( ! in_array( $module, [ 'webhooks', 'notifications' ], true ) ) {
                continue;
            }

            $root_cause = sanitize_key( (string) ( $task['root_cause'] ?? '' ) );
            $severity   = sanitize_key( (string) ( $task['severity'] ?? '' ) );
            if ( 'filter_rule' === $root_cause || 'info' === $severity ) {
                continue;
            }

            $metrics = is_array( $task['metrics'] ?? null ) ? $task['metrics'] : [];
            $count += max( 1, absint( $metrics['count'] ?? 1 ) );
        }

        return $count;
    }

    private static function filter_duplicate_actions( array $actions, array $tasks ): array {
        $task_modules = [];
        foreach ( $tasks as $task ) {
            $module = sanitize_key( (string) ( $task['module'] ?? '' ) );
            if ( '' !== $module ) {
                $task_modules[ $module ] = true;
            }
        }

        $filtered = [];
        foreach ( $actions as $action ) {
            $url    = (string) ( $action['payload']['url'] ?? '' );
            $module = '';

            if ( false !== strpos( $url, 'tab=' ) ) {
                $query = wp_parse_url( $url, PHP_URL_QUERY );
                if ( is_string( $query ) ) {
                    parse_str( $query, $params );
                    $module = sanitize_key( (string) ( $params['tab'] ?? '' ) );
                }
            }

            if ( '' !== $module && isset( $task_modules[ $module ] ) ) {
                continue;
            }

            $filtered[] = $action;
        }

        return $filtered;
    }

    private static function dedupe_tasks( array $tasks ): array {
        $seen   = [];
        $result = [];

        foreach ( $tasks as $task ) {
            if ( ! is_array( $task ) ) {
                continue;
            }

            $id = sanitize_key( (string) ( $task['id'] ?? '' ) );
            if ( '' === $id || isset( $seen[ $id ] ) ) {
                continue;
            }

            $seen[ $id ] = true;
            $result[]    = $task;
        }

        return $result;
    }

    private static function enrich_tasks( array $tasks ): array {
        $enriched = [];

        foreach ( $tasks as $task ) {
            if ( ! is_array( $task ) ) {
                continue;
            }

            $enriched[] = self::enrich_task( $task );
        }

        return $enriched;
    }

    private static function enrich_task( array $task ): array {
        $module       = sanitize_key( (string) ( $task['module'] ?? '' ) );
        $module_label = (string) ( $task['module_label'] ?? self::get_module_label( $module ) );
        $desc         = trim( (string) ( $task['desc'] ?? '' ) );
        $actions      = is_array( $task['actions'] ?? null ) ? $task['actions'] : [];
        $task['actions'] = class_exists( __NAMESPACE__ . '\ActionRouter' )
            ? ActionRouter::normalize_task_actions( $task )
            : $actions;
        $actions = $task['actions'];
        $first_action = self::get_first_action_label( $actions );

        if ( empty( $task['source'] ) ) {
            $task['source'] = '' !== $module_label ? $module_label : __( 'Codela Brain', 'codela-commerce-toolkit' );
        }

        if ( empty( $task['severity'] ) ) {
            $task['severity'] = self::infer_severity( $task );
        } else {
            $task['severity'] = sanitize_key( (string) $task['severity'] );
        }

        if ( empty( $task['category'] ) ) {
            $task['category'] = self::infer_category( $module, $task );
        } else {
            $task['category'] = sanitize_key( (string) $task['category'] );
        }

        $task['severity_label'] = self::get_severity_label( (string) $task['severity'] );
        $task['category_label'] = self::get_category_label( (string) $task['category'] );
        $task['automation_level'] = self::infer_automation_level( $module, $actions );
        $task['automation_label'] = self::get_automation_label( (string) $task['automation_level'] );
        $task['resolution'] = self::get_task_resolution( (string) ( $task['id'] ?? '' ) );

        if ( empty( $task['reason'] ) ) {
            $task['reason'] = '' !== $desc
                ? $desc
                : __( 'Brain marked this record as a signal that needs urgent follow-up based on recent logs and module state.', 'codela-commerce-toolkit' );
        }

        if ( empty( $task['impact'] ) ) {
            $task['impact'] = self::get_default_impact( $module );
        }

        if ( empty( $task['suggestion'] ) ) {
            $task['suggestion'] = '' !== $first_action
                ? sprintf(
                    /* translators: %s: action label. */
                    __( 'Open the related screen with the "%s" action first and verify the record.', 'codela-commerce-toolkit' ),
                    $first_action
                )
                : __( 'Open the related module screen and review the latest logs and settings.', 'codela-commerce-toolkit' );
        }

        $confidence = isset( $task['confidence'] ) ? (float) $task['confidence'] : 0.72;
        $task['confidence'] = max( 0.1, min( 1.0, $confidence ) );

        return $task;
    }

    private static function infer_automation_level( string $module, array $actions ): string {
        $module       = sanitize_key( $module );
        $action_names = [];

        foreach ( $actions as $action ) {
            if ( is_array( $action ) && ! empty( $action['action'] ) ) {
                $action_names[] = sanitize_key( (string) $action['action'] );
            }
        }

        foreach ( $action_names as $action_name ) {
            if ( in_array( $action_name, [ 'resolve_log_item' ], true ) ) {
                continue;
            }

            if ( in_array( $action_name, [ 'open_url' ], true ) ) {
                continue;
            }

            if ( in_array( $action_name, [ 'eft_process', 'fraud_clean', 'fraud_block', 'helpdesk_close', 'cargo_move_to_processing', 'cargo_move_to_shipped', 'cargo_complete_order' ], true ) ) {
                return 'approval_required';
            }

            return 'approval_required';
        }

        if ( in_array( $module, [ 'webhooks', 'notifications' ], true ) ) {
            return 'recommendation_only';
        }

        return 'safe_manual';
    }

    private static function get_automation_label( string $level ): string {
        switch ( sanitize_key( $level ) ) {
            case 'approval_required':
                return __( 'Approval required', 'codela-commerce-toolkit' );
            case 'recommendation_only':
                return __( 'Suggestion only', 'codela-commerce-toolkit' );
            default:
                return __( 'Safe follow-up', 'codela-commerce-toolkit' );
        }
    }

    private static function infer_severity( array $task ): string {
        $color = strtolower( (string) ( $task['color'] ?? '' ) );
        $title = strtolower( (string) ( $task['title'] ?? '' ) );
        $desc  = strtolower( (string) ( $task['desc'] ?? '' ) );

        if (
            false !== strpos( $color, '--cdl-red' )
            || false !== strpos( $color, 'red' )
            || false !== strpos( $color, 'danger' )
            || false !== strpos( $title, 'failed' )
            || false !== strpos( $title, 'failed' )
            || false !== strpos( $title, 'critical' )
            || false !== strpos( $title, 'risk' )
            || false !== strpos( $desc, '500' )
            || false !== strpos( $desc, 'error' )
        ) {
            return 'critical';
        }

        if (
            false !== strpos( $color, '--cdl-orange' )
            || false !== strpos( $color, 'orange' )
            || false !== strpos( $color, 'warning' )
            || false !== strpos( $title, 'bekliyor' )
            || false !== strpos( $title, 'kontrol' )
            || false !== strpos( $desc, 'kontrol' )
        ) {
            return 'warning';
        }

        return 'info';
    }

    private static function infer_category( string $module, array $task ): string {
        $module = sanitize_key( $module );
        $title  = strtolower( (string) ( $task['title'] ?? '' ) );
        $desc   = strtolower( (string) ( $task['desc'] ?? '' ) );

        if ( in_array( $module, [ 'webhooks', 'notifications', 'cart-recovery' ], true ) ) {
            return 'delivery';
        }

        if ( in_array( $module, [ 'cargo-tracking', 'delay-monitor' ], true ) ) {
            return 'fulfillment';
        }

        if ( in_array( $module, [ 'eft-notify', 'quote-pdf' ], true ) ) {
            return 'finance';
        }

        if ( 'helpdesk' === $module ) {
            return 'support';
        }

        if ( 'fraud' === $module || false !== strpos( $title . ' ' . $desc, 'risk' ) ) {
            return 'risk';
        }

        return 'operations';
    }

    private static function get_severity_label( string $severity ): string {
        switch ( sanitize_key( $severity ) ) {
            case 'critical':
                return __( 'Critical', 'codela-commerce-toolkit' );
            case 'warning':
                return __( 'Warning', 'codela-commerce-toolkit' );
            default:
                return __( 'Info', 'codela-commerce-toolkit' );
        }
    }

    private static function get_category_label( string $category ): string {
        switch ( sanitize_key( $category ) ) {
            case 'delivery':
                return __( 'Delivery', 'codela-commerce-toolkit' );
            case 'fulfillment':
                return __( 'Cargo', 'codela-commerce-toolkit' );
            case 'finance':
                return __( 'Finance', 'codela-commerce-toolkit' );
            case 'projects':
                return __( 'Projects', 'codela-commerce-toolkit' );
            case 'support':
                return __( 'Support', 'codela-commerce-toolkit' );
            case 'risk':
                return __( 'Risk', 'codela-commerce-toolkit' );
            default:
                return __( 'System', 'codela-commerce-toolkit' );
        }
    }

    private static function get_default_impact( string $module ): string {
        switch ( sanitize_key( $module ) ) {
            case 'webhooks':
            case 'notifications':
                return __( 'Customer communication, automation delivery, or external service synchronization may be disrupted.', 'codela-commerce-toolkit' );
            case 'cargo-tracking':
                return __( 'Order preparation, cargo, and delivery follow-up may be delayed.', 'codela-commerce-toolkit' );
            case 'helpdesk':
                return __( 'Customer replies or support progress may remain pending.', 'codela-commerce-toolkit' );
            case 'quote-pdf':
                return __( 'The sales process may slow down while a quote request is waiting for pricing.', 'codela-commerce-toolkit' );
            case 'eft-notify':
                return __( 'Payment matching and order status may not update in time.', 'codela-commerce-toolkit' );
            case 'fraud':
                return __( 'Operational flow may stall while risky orders wait for a manual decision.', 'codela-commerce-toolkit' );
            default:
                return __( 'This signal may delay the related operation or hide repeated failures.', 'codela-commerce-toolkit' );
        }
    }

    private static function get_first_action_label( array $actions ): string {
        foreach ( $actions as $action ) {
            if ( is_array( $action ) && ! empty( $action['label'] ) ) {
                return trim( (string) $action['label'] );
            }
        }

        return '';
    }

    private static function get_health_actions( array $health ): array {
        $actions = [];
        $modules = is_array( $health['modules'] ?? null ) ? $health['modules'] : [];

        foreach ( $modules as $module ) {
            if ( ! is_array( $module ) ) {
                continue;
            }

            $state = sanitize_key( (string) ( $module['state'] ?? '' ) );
            if ( ! in_array( $state, [ 'critical', 'warning', 'unknown' ], true ) ) {
                continue;
            }

            foreach ( (array) ( $module['actions'] ?? [] ) as $action ) {
                if ( is_array( $action ) ) {
                    $actions[] = $action;
                }
            }

            if ( count( $actions ) >= 4 ) {
                break;
            }
        }

        return $actions;
    }

    private static function cache_key( string $suffix ): string {
        if ( function_exists( 'codela_get_brain_cache_key' ) ) {
            return codela_get_brain_cache_key( $suffix );
        }

        return 'codela_brain_' . sanitize_key( $suffix );
    }
}

