<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$admin_controller = new \Codela\Admin\Admin();
$tasks = $admin_controller->get_brain_tasks();
if ( function_exists( 'codela_fix_mojibake_deep' ) ) {
    $tasks = codela_fix_mojibake_deep( $tasks );
}
$brain_summary = [];

if ( function_exists( 'codela_maybe_load_brain' ) && codela_maybe_load_brain() && class_exists( '\Codela\System\CodelaBrain\Brain' ) ) {
    $brain_summary = \Codela\System\CodelaBrain\Brain::get_summary();
    if ( function_exists( 'codela_fix_mojibake_deep' ) ) {
        $brain_summary = codela_fix_mojibake_deep( $brain_summary );
    }
}
$brain_decision_context_url = static function( string $module, string $action = '' ): string {
    $module = sanitize_key( $module );
    $action = sanitize_key( $action );

    if ( 'notifications' === $module || in_array( $action, [ 'fallback_candidate', 'watch_delivery' ], true ) ) {
        return codela_get_brain_tab_url( 'notifications', [ 'status_filter' => 'failed' ] );
    }

    if ( 'webhooks' === $module || in_array( $action, [ 'pause_candidate', 'degraded_watch' ], true ) ) {
        return codela_get_brain_tab_url( 'webhooks', [ 'wpc_filter' => 'failed' ] );
    }

    $manage_modules = function_exists( 'codela_get_manage_modules' ) ? codela_get_manage_modules() : [];
    if ( '' !== $module && isset( $manage_modules[ $module ] ) ) {
        return codela_get_brain_tab_url( $module );
    }

    return codela_get_brain_tab_url( 'inbox' );
};
$brain_decision_settings_url = static function( string $module ): string {
    $module = sanitize_key( $module );
    $settings_tab_map = [
        'webhooks'      => 'webhooks',
        'notifications' => 'notifications',
        'email'         => 'email',
        'sms'           => 'sms',
        'whatsapp'      => 'whatsapp',
    ];

    if ( isset( $settings_tab_map[ $module ] ) ) {
        return admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . rawurlencode( $settings_tab_map[ $module ] ) );
    }

    $settings_modules = function_exists( 'codela_get_settings_modules' ) ? codela_get_settings_modules() : [];
    if ( '' !== $module && isset( $settings_modules[ $module ] ) ) {
        return admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . rawurlencode( $module ) );
    }

    return admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=genel' );
};
$brain_decision_tasks = [];
foreach ( array_values( is_array( $brain_summary['autopilot']['events'] ?? null ) ? $brain_summary['autopilot']['events'] : [] ) as $event ) {
    if ( ! is_array( $event ) ) {
        continue;
    }

    $event_severity = sanitize_key( (string) ( $event['severity'] ?? 'info' ) );
    $event_applied  = ! empty( $event['applied'] );

    $event_action = sanitize_key( (string) ( $event['action'] ?? 'observe' ) );
    $silent_decision_actions = [
        'configuration_review',
        'runtime_watch',
        'verification_required',
        'observe',
    ];
    if ( in_array( $event_action, $silent_decision_actions, true ) && ! $event_applied ) {
        continue;
    }

    $quiet_decision_actions = [
        'watch_delivery',
        'degraded_watch',
    ];
    if ( in_array( $event_action, $quiet_decision_actions, true ) && ! $event_applied ) {
        continue;
    }
    if ( 'info' === $event_severity && ! $event_applied && count( $brain_decision_tasks ) >= 2 ) {
        continue;
    }

    if ( count( $brain_decision_tasks ) >= 5 ) {
        break;
    }

    $event_module = sanitize_key( (string) ( $event['module'] ?? '' ) );
    $event_time   = absint( $event['created_at'] ?? 0 );
    $module_label = (string) ( $event['module_label'] ?? ( $event_module ?: __( 'Codela Brain', 'codela-commerce-toolkit' ) ) );
    $event_message = (string) ( $event['message'] ?? '' );
    $event_message_map = [
        'Brain found an operations module that is configured but still needs stronger runtime evidence.' => __( 'Brain found the module is configured, but recent runtime evidence is still not strong enough.', 'codela-commerce-toolkit' ),
        'Brain will keep watching notification delivery before recommending a fallback.' => __( 'Brain will keep watching notification delivery before recommending a fallback.', 'codela-commerce-toolkit' ),
        'Brain needs runtime evidence before treating this module as healthy.' => __( 'Brain needs runtime evidence before treating this module as healthy.', 'codela-commerce-toolkit' ),
        'Brain found weak runtime evidence and will keep watching this scheduled module.' => __( 'Brain found weak runtime evidence and will keep watching this scheduled module.', 'codela-commerce-toolkit' ),
        'Brain marked webhook automation as degraded and will wait for stronger evidence before recommending a pause.' => __( 'Brain marked webhook automation as degraded and will wait for stronger evidence before recommending a pause.', 'codela-commerce-toolkit' ),
        'Brain recorded the signal and kept the module in observation mode.' => __( 'Brain recorded the signal and kept the module in observation mode.', 'codela-commerce-toolkit' ),
    ];
    if ( isset( $event_message_map[ $event_message ] ) ) {
        $event_message = $event_message_map[ $event_message ];
    }
    $event_action_labels = [
        'admin_review_required'     => __( 'Review needed', 'codela-commerce-toolkit' ),
        'configuration_review'      => __( 'Runtime evidence needed', 'codela-commerce-toolkit' ),
        'runtime_watch'             => __( 'Watching runtime evidence', 'codela-commerce-toolkit' ),
        'verification_required'     => __( 'Verification needed', 'codela-commerce-toolkit' ),
        'scheduler_repair_required' => __( 'Scheduler repair needed', 'codela-commerce-toolkit' ),
        'scheduler_repaired'        => __( 'Scheduler restored', 'codela-commerce-toolkit' ),
        'scheduler_repair_failed'   => __( 'Scheduler repair failed', 'codela-commerce-toolkit' ),
        'scheduler_already_active'  => __( 'Scheduler already active', 'codela-commerce-toolkit' ),
        'fallback_candidate'        => __( 'Fallback may be needed', 'codela-commerce-toolkit' ),
        'watch_delivery'            => __( 'Watching delivery', 'codela-commerce-toolkit' ),
        'pause_candidate'           => __( 'Pause may be needed', 'codela-commerce-toolkit' ),
        'degraded_watch'            => __( 'Watching degraded flow', 'codela-commerce-toolkit' ),
        'operation_blocker'         => __( 'Operational blocker', 'codela-commerce-toolkit' ),
        'support_backlog_review'    => __( 'Support review needed', 'codela-commerce-toolkit' ),
        'compliance_review'         => __( 'Compliance review needed', 'codela-commerce-toolkit' ),
        'recovered'                 => __( 'Recovered', 'codela-commerce-toolkit' ),
        'observe'                   => __( 'Observation', 'codela-commerce-toolkit' ),
    ];
    $event_action_label = $event_action_labels[ $event_action ] ?? __( 'Review needed', 'codela-commerce-toolkit' );
    $brain_url    = $brain_decision_context_url( $event_module, $event_action );
    $settings_url = $brain_decision_settings_url( $event_module );

    $brain_decision_tasks[] = [
        'id'           => 'brain_decision_' . sanitize_key( (string) ( $event['id'] ?? md5( wp_json_encode( $event ) ) ) ),
        'module'       => $event_module ?: 'codela-brain',
        'module_label' => $module_label,
        'title'        => sprintf(
            /* translators: %s: Brain decision action label. */
            __( 'Brain decision: %s', 'codela-commerce-toolkit' ),
            $event_action_label
        ),
        'desc'         => $event_message,
        'reason'       => (string) ( $event['summary'] ?? '' ),
        'impact'       => $event_applied
            ? __( 'Brain already applied a safe technical correction for this signal.', 'codela-commerce-toolkit' )
            : __( 'Brain detected a signal that should be reviewed before it becomes a customer-facing issue.', 'codela-commerce-toolkit' ),
        'suggestion'   => __( 'Review the module context and decide whether configuration or runtime evidence is needed.', 'codela-commerce-toolkit' ),
        'source'       => __( 'Brain decision', 'codela-commerce-toolkit' ),
        'severity'     => in_array( $event_severity, [ 'critical', 'warning', 'info' ], true ) ? $event_severity : 'info',
        'category'     => 'automation',
        'category_label' => __( 'Brain', 'codela-commerce-toolkit' ),
        'color'        => 'critical' === $event_severity ? '#ff453a' : ( 'warning' === $event_severity ? '#ff9f0a' : '#2457d6' ),
        'icon'         => $event_applied ? 'check' : 'brain',
        'time'         => $event_time > 0
            ? sprintf(
                /* translators: %s: relative time. */
                __( '%s ago', 'codela-commerce-toolkit' ),
                human_time_diff( $event_time, time() )
            )
            : __( 'Just now', 'codela-commerce-toolkit' ),
        'confidence'   => 0.86,
        'actions'      => [
            [
                'type'    => 'primary',
                'action'  => 'open_url',
                'payload' => [ 'url' => esc_url_raw( $brain_url ) ],
                'label'   => __( 'Review context', 'codela-commerce-toolkit' ),
                'icon'    => 'activity',
            ],
            [
                'type'    => 'secondary',
                'action'  => 'open_url',
                'payload' => [ 'url' => esc_url_raw( $settings_url ) ],
                'label'   => __( 'Open settings', 'codela-commerce-toolkit' ),
                'icon'    => 'settings',
            ],
        ],
    ];
}
if ( ! empty( $brain_decision_tasks ) ) {
    $tasks = array_merge( $brain_decision_tasks, $tasks );
}

$active_modules = function_exists('codela_get_active_modules') ? codela_get_active_modules() : [];
$onboarding_snoozed_until = absint( get_option( 'codela_onboarding_snoozed_until', 0 ) );
$onboarding_dismissed = $onboarding_snoozed_until > time();
$brain_onboarding_recommended_slugs = [ 'helpdesk', 'fraud', 'notifications', 'email' ];

if ( empty( $active_modules ) && ! $onboarding_dismissed ) {
    array_unshift(
        $tasks,
        [
            'id'               => 'codela_onboarding_recommended_modules',
            'module'           => 'codela-brain',
            'module_label'     => __( 'Codela Brain', 'codela-commerce-toolkit' ),
            'title'            => __( 'Start with recommended modules', 'codela-commerce-toolkit' ),
            'desc'             => __( 'Brain can enable Support Inbox, Order Protection, and Email Notifications after your approval.', 'codela-commerce-toolkit' ),
            'reason'           => __( 'No modules are active yet, so the dashboard has no operational context to show.', 'codela-commerce-toolkit' ),
            'impact'           => __( 'The starter setup keeps the first run passive and only activates modules after admin approval.', 'codela-commerce-toolkit' ),
            'suggestion'       => __( 'Enable the recommended starter set or open Modules to choose manually.', 'codela-commerce-toolkit' ),
            'source'           => __( 'Onboarding', 'codela-commerce-toolkit' ),
            'severity'         => 'info',
            'category'         => 'system',
            'category_label'   => __( 'Onboarding', 'codela-commerce-toolkit' ),
            'color'            => '#2457d6',
            'icon'             => 'brain',
            'time'             => __( 'First run', 'codela-commerce-toolkit' ),
            'confidence'       => 1,
            'show_all_actions' => true,
            'actions'          => [
                [
                    'type'    => 'primary',
                    'action'  => 'codela_enable_recommended_modules',
                    'payload' => [ 'modules' => $brain_onboarding_recommended_slugs ],
                    'label'   => __( 'Enable recommended', 'codela-commerce-toolkit' ),
                    'icon'    => 'check',
                    'confirm' => __( 'Enable the recommended starter modules?', 'codela-commerce-toolkit' ),
                ],
                [
                    'type'    => 'secondary',
                    'action'  => 'open_url',
                    'payload' => [ 'url' => esc_url_raw( admin_url( 'admin.php?page=codela-commerce-toolkit&view=modules' ) ) ],
                    'label'   => __( 'Choose modules', 'codela-commerce-toolkit' ),
                    'icon'    => 'package',
                ],
                [
                    'type'    => 'secondary',
                    'action'  => 'codela_dismiss_onboarding',
                    'payload' => [],
                    'label'   => __( 'Skip for now', 'codela-commerce-toolkit' ),
                    'icon'    => 'x',
                ],
            ],
        ]
    );
}

$count_brain_task_items = static function( array $task ): int {
    if ( class_exists( '\Codela\System\CodelaBrain\Brain' ) ) {
        return \Codela\System\CodelaBrain\Brain::count_task_items( $task );
    }

    $children = is_array( $task['children'] ?? null ) ? $task['children'] : [];
    return ! empty( $children ) ? count( $children ) : 1;
};
$total_tasks = 0;
foreach ( $tasks as $task ) {
    if ( is_array( $task ) ) {
        $total_tasks += $count_brain_task_items( $task );
    }
}

$manage_modules = function_exists('codela_get_manage_modules') ? codela_get_manage_modules() : [];
$brain_manage_groups = [
    'customer-operations' => [
        'label' => __( 'Customer operations', 'codela-commerce-toolkit' ),
        'slugs' => [ 'helpdesk', 'cargo-tracking', 'fraud', 'quote-pdf', 'eft-notify', 'live-visitor' ],
    ],
    'reminders' => [
        'label' => __( 'Reminders', 'codela-commerce-toolkit' ),
        'slugs' => [ 'cart-recovery', 'payment-reminder', 'delay-monitor', 'review-request' ],
    ],
    'automation-notifications' => [
        'label' => __( 'Automation & notifications', 'codela-commerce-toolkit' ),
        'slugs' => [ 'webhooks', 'notifications', 'email', 'sms', 'whatsapp' ],
    ],
];
$brain_grouped_manage_modules = [];
$brain_grouped_slugs = [];
foreach ( $brain_manage_groups as $group_key => $group ) {
    $brain_grouped_manage_modules[ $group_key ] = [
        'label'   => (string) ( $group['label'] ?? '' ),
        'modules' => [],
    ];
    foreach ( (array) ( $group['slugs'] ?? [] ) as $group_slug ) {
        $group_slug = sanitize_key( (string) $group_slug );
        if ( isset( $manage_modules[ $group_slug ] ) ) {
            $brain_grouped_manage_modules[ $group_key ]['modules'][ $group_slug ] = $manage_modules[ $group_slug ];
            $brain_grouped_slugs[] = $group_slug;
        }
    }
}
$brain_ungrouped_manage_modules = array_diff_key( $manage_modules, array_flip( $brain_grouped_slugs ) );
if ( ! empty( $brain_ungrouped_manage_modules ) ) {
    $brain_grouped_manage_modules['customer-operations']['modules'] = array_merge(
        $brain_grouped_manage_modules['customer-operations']['modules'],
        $brain_ungrouped_manage_modules
    );
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only tab routing in the admin brain does not mutate data.
$current_tab    = sanitize_key( (string) ( wp_unslash( $_GET['tab'] ?? '' ) ) );
// phpcs:enable WordPress.Security.NonceVerification.Recommended
if ( '' === $current_tab ) {
    $current_tab = 'inbox';
}
$valid_tabs     = array_merge( [ 'inbox', 'debug-log', 'client-portal' ], array_keys( $manage_modules ) );

if ( ! in_array( $current_tab, $valid_tabs, true ) ) {
    $current_tab = 'inbox';
}
$show_brain_onboarding = 'inbox' === $current_tab && empty( $active_modules ) && empty( $tasks ) && ! $onboarding_dismissed;
$brain_onboarding_enable_payload = wp_json_encode( [ 'modules' => $brain_onboarding_recommended_slugs ] );
$brain_onboarding_modules = [
    [
        'slug'  => 'helpdesk',
        'icon'  => 'life-buoy',
        'title' => __( 'Helpdesk', 'codela-commerce-toolkit' ),
        'desc'  => __( 'Collect customer requests in one support inbox.', 'codela-commerce-toolkit' ),
    ],
    [
        'slug'  => 'fraud',
        'icon'  => 'shield',
        'title' => __( 'Fraud Monitor', 'codela-commerce-toolkit' ),
        'desc'  => __( 'Flag risky orders before they become operational issues.', 'codela-commerce-toolkit' ),
    ],
    [
        'slug'  => 'notifications',
        'icon'  => 'bell',
        'title' => __( 'Notifications', 'codela-commerce-toolkit' ),
        'desc'  => __( 'Prepare the notification layer for order and store events.', 'codela-commerce-toolkit' ),
    ],
    [
        'slug'  => 'email',
        'icon'  => 'mail',
        'title' => __( 'Email', 'codela-commerce-toolkit' ),
        'desc'  => __( 'Enable the email channel for transactional updates.', 'codela-commerce-toolkit' ),
    ],
];
$counts = function_exists( 'codela_get_brain_counts' ) ? codela_get_brain_counts() : [];
$total_urgent = array_sum( $counts );
?>
<div class="codela-wrap cdl-settings-wrap" data-view="brain">

    <div class="cdl-compact-header">
        <div class="cdl-compact-header__left" style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
            <?php if ( function_exists( 'codela_render_admin_brand_logo' ) ) { codela_render_admin_brand_logo(); } ?>
        </div>

        <div class="cdl-compact-header__center">
            <div class="codela-primary-nav-wrap">
                <?php if ( function_exists( 'codela_render_primary_admin_nav' ) ) { codela_render_primary_admin_nav( 'brain' ); } ?>
            </div>
        </div>

        <div class="cdl-compact-header__right">
            <?php if ( function_exists( 'codela_brain_shell_rendering' ) && codela_brain_shell_rendering() ) : ?>
                <a class="cdl-iconbtn" href="<?php echo esc_url( admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings' ) ); ?>" title="<?php esc_attr_e( 'WordPress administration', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'WordPress administration', 'codela-commerce-toolkit' ); ?>"><?php echo wp_kses_post( codela_render_icon( 'settings' ) ); ?></a>
                <a class="cdl-iconbtn" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>" title="<?php esc_attr_e( 'Log out', 'codela-commerce-toolkit' ); ?>" aria-label="<?php esc_attr_e( 'Log out', 'codela-commerce-toolkit' ); ?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3m9-8h7a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-7"/></svg></a>
            <?php endif; ?>
            <?php if ( function_exists( 'codela_render_header_actions' ) ) { codela_render_header_actions(); } ?>
        </div>
    </div>

    <?php if ( $show_brain_onboarding ) : ?>
    <div class="cdl-settings-layout cdl-settings-layout--brain-onboarding">
        <section class="cdl-brain-onboarding" aria-labelledby="cdl-brain-onboarding-title">
            <div class="cdl-brain-onboarding__intro">
                <div class="cdl-brain-onboarding__copy">
                    <span class="cdl-brain-onboarding__eyebrow"><?php esc_html_e( 'Codela Brain setup', 'codela-commerce-toolkit' ); ?></span>
                    <h2 id="cdl-brain-onboarding-title"><?php esc_html_e( 'No modules are active yet.', 'codela-commerce-toolkit' ); ?></h2>
                    <p><?php esc_html_e( 'Codela Brain recommends a safe starter set so you can begin with support, order protection, and notifications.', 'codela-commerce-toolkit' ); ?></p>
                </div>
                <div class="cdl-brain-onboarding__visual cdl-brain-flow" aria-hidden="true">
                    <svg class="cdl-brain-flow__links" viewBox="0 0 420 260" preserveAspectRatio="none" overflow="visible" focusable="false" aria-hidden="true">
                        <path class="cdl-brain-flow__link-base" d="M112 130 C126 130 140 130 151 130"></path>
                        <path class="cdl-brain-flow__link-base" d="M260 130 C282 94 294 58 311 58"></path>
                        <path class="cdl-brain-flow__link-base" d="M260 130 C282 130 294 130 311 130"></path>
                        <path class="cdl-brain-flow__link-base" d="M260 130 C282 164 294 198 311 198"></path>
                        <path class="cdl-brain-flow__link-flow cdl-brain-flow__link-flow--source" d="M112 130 C126 130 140 130 151 130"></path>
                        <path class="cdl-brain-flow__link-flow" data-onboarding-link="helpdesk" d="M260 130 C282 94 294 58 311 58"></path>
                        <path class="cdl-brain-flow__link-flow" data-onboarding-link="fraud" d="M260 130 C282 130 294 130 311 130"></path>
                        <path class="cdl-brain-flow__link-flow" data-onboarding-link="notifications email" d="M260 130 C282 164 294 198 311 198"></path>
                    </svg>
                    <span class="cdl-brain-flow__node cdl-brain-flow__node--source">
                        <span class="cdl-brain-flow__node-icon"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'cart' ) : '' ); ?></span>
                        <span class="cdl-brain-flow__node-copy">
                            <span class="cdl-brain-flow__node-text"><?php esc_html_e( 'New order', 'codela-commerce-toolkit' ); ?></span>
                            <span class="cdl-brain-flow__node-sub"><?php esc_html_e( 'Store event', 'codela-commerce-toolkit' ); ?></span>
                        </span>
                    </span>
                    <span class="cdl-brain-flow__node cdl-brain-flow__node--brain">
                        <span class="cdl-brain-flow__node-icon"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'brain' ) : '' ); ?></span>
                        <span class="cdl-brain-flow__node-copy">
                            <span class="cdl-brain-flow__node-text"><?php esc_html_e( 'Codela Brain', 'codela-commerce-toolkit' ); ?></span>
                            <span class="cdl-brain-flow__node-sub"><?php esc_html_e( 'Starter logic', 'codela-commerce-toolkit' ); ?></span>
                        </span>
                    </span>
                    <span class="cdl-brain-flow__node cdl-brain-flow__node--route cdl-brain-flow__node--support" data-onboarding-node="helpdesk">
                        <span class="cdl-brain-flow__node-icon"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'life-buoy' ) : '' ); ?></span>
                        <span class="cdl-brain-flow__node-copy">
                            <span class="cdl-brain-flow__node-text"><?php esc_html_e( 'Support ready', 'codela-commerce-toolkit' ); ?></span>
                            <span class="cdl-brain-flow__node-sub"><?php esc_html_e( 'Request captured', 'codela-commerce-toolkit' ); ?></span>
                        </span>
                    </span>
                    <span class="cdl-brain-flow__node cdl-brain-flow__node--route cdl-brain-flow__node--risk" data-onboarding-node="fraud">
                        <span class="cdl-brain-flow__node-icon"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'shield' ) : '' ); ?></span>
                        <span class="cdl-brain-flow__node-copy">
                            <span class="cdl-brain-flow__node-text"><?php esc_html_e( 'Risk checked', 'codela-commerce-toolkit' ); ?></span>
                            <span class="cdl-brain-flow__node-sub"><?php esc_html_e( 'Order scored', 'codela-commerce-toolkit' ); ?></span>
                        </span>
                    </span>
                    <span class="cdl-brain-flow__node cdl-brain-flow__node--route cdl-brain-flow__node--update" data-onboarding-node="notifications email">
                        <span class="cdl-brain-flow__node-icon"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'bell' ) : '' ); ?></span>
                        <span class="cdl-brain-flow__node-copy">
                            <span class="cdl-brain-flow__node-text"><?php esc_html_e( 'Customer update', 'codela-commerce-toolkit' ); ?></span>
                            <span class="cdl-brain-flow__node-sub"><?php esc_html_e( 'Message prepared', 'codela-commerce-toolkit' ); ?></span>
                        </span>
                    </span>
                </div>
            </div>

            <div class="cdl-brain-onboarding__modules" aria-label="<?php esc_attr_e( 'Recommended starter set', 'codela-commerce-toolkit' ); ?>">
                <div class="cdl-brain-onboarding__modules-head">
                    <div class="cdl-brain-onboarding__modules-title">
                        <span><?php esc_html_e( 'Recommended starter set', 'codela-commerce-toolkit' ); ?></span>
                        <em><strong data-onboarding-selected-count><?php echo esc_html( count( $brain_onboarding_modules ) ); ?></strong> / <span data-onboarding-total-count><?php echo esc_html( count( $brain_onboarding_modules ) ); ?></span> <?php esc_html_e( 'modules selected', 'codela-commerce-toolkit' ); ?></em>
                    </div>
                    <div class="cdl-brain-onboarding__module-tools">
                        <button type="button" data-onboarding-select-all><?php esc_html_e( 'Select All', 'codela-commerce-toolkit' ); ?></button>
                        <span aria-hidden="true">·</span>
                        <button type="button" data-onboarding-clear><?php esc_html_e( 'Clear', 'codela-commerce-toolkit' ); ?></button>
                    </div>
                </div>
                <div class="cdl-brain-onboarding__module-list">
                    <?php foreach ( $brain_onboarding_modules as $brain_onboarding_module ) : ?>
                        <button type="button" class="cdl-brain-onboarding__module" data-onboarding-module="<?php echo esc_attr( (string) $brain_onboarding_module['slug'] ); ?>" aria-pressed="false">
                            <span class="cdl-brain-onboarding__module-icon">
                                <?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( (string) $brain_onboarding_module['icon'] ) : '' ); ?>
                            </span>
                            <div>
                                <h3>
                                    <span><?php echo esc_html( (string) $brain_onboarding_module['title'] ); ?></span>
                                    <span class="cdl-brain-onboarding__module-badge"><?php esc_html_e( 'Recommended', 'codela-commerce-toolkit' ); ?></span>
                                </h3>
                                <p><?php echo esc_html( (string) $brain_onboarding_module['desc'] ); ?></p>
                            </div>
                            <span class="cdl-brain-onboarding__module-toggle" aria-hidden="true"><span></span></span>
                        </button>
                    <?php endforeach; ?>
                </div>
                <div class="cdl-brain-onboarding__actions">
                    <button type="button"
                            class="cdl-task-btn cdl-action-primary cdl-brain-onboarding__primary"
                            data-action="codela_enable_recommended_modules"
                            data-payload='<?php echo esc_attr( $brain_onboarding_enable_payload ?: '{}' ); ?>'>
                        <span><?php esc_html_e( 'Enable recommended modules', 'codela-commerce-toolkit' ); ?> (<span data-onboarding-button-count><?php echo esc_html( count( $brain_onboarding_modules ) ); ?></span>)</span>
                    </button>
                    <button type="button"
                            class="cdl-task-btn cdl-action-secondary"
                            data-action="open_url"
                            data-payload='<?php echo esc_attr( wp_json_encode( [ 'url' => esc_url_raw( admin_url( 'admin.php?page=codela-commerce-toolkit&view=modules' ) ) ] ) ); ?>'>
                        <span><?php esc_html_e( 'Choose modules manually', 'codela-commerce-toolkit' ); ?></span>
                    </button>
                    <button type="button"
                            class="cdl-task-btn cdl-action-secondary cdl-brain-onboarding__skip"
                            data-action="codela_dismiss_onboarding"
                            data-payload="{}">
                        <span><?php esc_html_e( 'Not now', 'codela-commerce-toolkit' ); ?></span>
                    </button>
                </div>
            </div>
        </section>
    </div>
    <?php else : ?>
    <div class="cdl-settings-layout">
        
        <div class="cdl-settings-sidebar">
            <div class="cdl-settings-sidebar-group">
                <span class="cdl-settings-sidebar-label"><?php esc_html_e( 'Overview', 'codela-commerce-toolkit' ); ?></span>
                <a href="<?php echo esc_url( codela_get_brain_tab_url( 'inbox' ) ); ?>" class="cdl-settings-sidebar-item <?php echo esc_attr( $current_tab === 'inbox' ? 'is-active' : '' ); ?>">
                    <span class="cdl-settings-sidebar-icon"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'inbox' ) : '' ); ?></span>
                    <span class="cdl-settings-sidebar-text"><?php esc_html_e( 'Codela Brain', 'codela-commerce-toolkit' ); ?></span>
                    <?php if ( $total_tasks > 0 ) : ?>
                    <span class="cdl-sidebar-alert-badge"><?php echo esc_html( $total_tasks ); ?></span>
                    <?php endif; ?>
                </a>
            </div>

            <?php if ( function_exists( '\\Codela\\ClientPortal\\admin_home' ) ) : ?>
            <div class="cdl-settings-sidebar-group">
                <a href="<?php echo esc_url( codela_get_brain_tab_url( 'client-portal' ) ); ?>" class="cdl-settings-sidebar-item <?php echo esc_attr( 'client-portal' === $current_tab ? 'is-active' : '' ); ?>"><span class="cdl-settings-sidebar-icon"><?php echo wp_kses_post( codela_render_icon( 'inbox' ) ); ?></span><span class="cdl-settings-sidebar-text"><?php esc_html_e( 'Projects', 'codela-commerce-toolkit' ); ?></span><?php if ( ! empty( $counts['client-portal'] ) ) : ?><span class="cdl-sidebar-alert-badge"><?php echo esc_html( $counts['client-portal'] ); ?></span><?php endif; ?></a>
            </div>
            <?php endif; ?>
            <?php if ( ! empty( $manage_modules ) ) : ?>
                <?php foreach ( $brain_grouped_manage_modules as $group ) : ?>
                    <?php if ( empty( $group['modules'] ) ) : continue; endif; ?>
                    <div class="cdl-settings-sidebar-group">
                        <span class="cdl-settings-sidebar-label"><?php echo esc_html( (string) $group['label'] ); ?></span>
                        <?php foreach ( $group['modules'] as $slug => $module ) : ?>
                            <a href="<?php echo esc_url( codela_get_brain_tab_url( $slug ) ); ?>" class="cdl-settings-sidebar-item <?php echo esc_attr( $current_tab === $slug ? 'is-active' : '' ); ?>">
                                <span class="cdl-settings-sidebar-icon"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( ! empty( $module['icon'] ) ? (string) $module['icon'] : 'box' ) : '' ); ?></span>
                                <span class="cdl-settings-sidebar-text"><?php echo esc_html( function_exists('codela_get_module_manage_label') ? codela_get_module_manage_label( $slug, $module ) : ( $module['name'] ?? $slug ) ); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <?php $wpc_system_tools_context = [ 'view' => 'brain', 'tab' => $current_tab ]; ?>
            <?php if ( ! function_exists( 'codela_brain_shell_rendering' ) || ! codela_brain_shell_rendering() ) { require CODELA_PLUGIN_DIR . 'admin/views/partials/system-tools-nav.php'; } ?>

            <?php if ( function_exists( 'codela_render_sidebar_license_footer' ) ) { codela_render_sidebar_license_footer(); } ?>
        </div>

        <div class="cdl-settings-content">
            <?php if ( $current_tab === 'inbox' ) : ?>

                    <?php
                    $brain_panel = CODELA_PLUGIN_DIR . 'modules/system/codela-brain/views/panel.php';
                    if ( file_exists( $brain_panel ) ) {
                        require $brain_panel;
                    }
                    ?>

                    <div class="cdl-tasks-panel">
<?php if ( empty($tasks) ) : ?>
                            <div class="cdl-zero-inbox">
                                <div style="width:52px; height:52px; border-radius:16px; background:rgba(36,87,214,0.10); color:var(--accent); display:flex; align-items:center; justify-content:center; margin:0 auto 14px; box-shadow:0 8px 18px -16px rgba(31,79,182,0.26);">
                                    <?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'check' ) : '' ); ?>
                                </div>
                                <h3 style="font-size:16px; font-weight:700; margin:0 0 6px;"><?php esc_html_e('Great job, everything is done!', 'codela-commerce-toolkit'); ?></h3>
                                <p style="font-size:13px; color:var(--text-2); margin:0;"><?php esc_html_e('There is nothing in your store that requires urgent attention right now.', 'codela-commerce-toolkit'); ?></p>
                            </div>
                        <?php else : ?>
                            <?php
                            $task_sections = [
                                'operations' => [
                                    'label'  => __( 'Work items', 'codela-commerce-toolkit' ),
                                    'groups' => [
                                        'critical' => [],
                                        'warning'  => [],
                                        'info'     => [],
                                    ],
                                ],
                                'system' => [
                                    'label'  => __( 'System', 'codela-commerce-toolkit' ),
                                    'groups' => [
                                        'critical' => [],
                                        'warning'  => [],
                                        'info'     => [],
                                    ],
                                ],
                            ];
                            $system_modules = [
                                'codela-brain'     => true,
                                'webhooks'         => true,
                                'notifications'    => true,
                                'email'            => true,
                                'sms'              => true,
                                'whatsapp'         => true,
                                'cart-recovery'    => true,
                                'payment-reminder' => true,
                                'review-request'   => true,
                                'delay-monitor'    => true,
                                'marketplace-sync' => true,
                                'stock-alert'      => true,
                                'live-visitor'     => true,
                            ];
                            foreach ( $tasks as $task ) {
                                $group_severity = sanitize_key( (string) ( $task['severity'] ?? 'info' ) );
                                if ( ! isset( $task_sections['operations']['groups'][ $group_severity ] ) ) {
                                    $group_severity = 'info';
                                }
                                $task_module   = sanitize_key( (string) ( $task['module'] ?? '' ) );
                                $task_category = sanitize_key( (string) ( $task['category'] ?? '' ) );
                                $task_source   = sanitize_text_field( (string) ( $task['source'] ?? '' ) );
                                $section_key   = (
                                    isset( $system_modules[ $task_module ] )
                                    || in_array( $task_category, [ 'automation', 'system', 'health' ], true )
                                    || __( 'Brain decision', 'codela-commerce-toolkit' ) === $task_source
                                ) ? 'system' : 'operations';
                                $task_sections[ $section_key ]['groups'][ $group_severity ][] = $task;
                            }
                            $group_labels = [
                                'critical' => __( 'Critical', 'codela-commerce-toolkit' ),
                                'warning'  => __( 'Warning', 'codela-commerce-toolkit' ),
                                'info'     => __( 'Info', 'codela-commerce-toolkit' ),
                            ];
                            ?>
                            <div class="cdl-brain-task-groups">
                                <?php foreach ( $task_sections as $section_key => $section ) : ?>
                                    <?php
                                    $section_total = 0;
                                    foreach ( $section['groups'] as $section_group_tasks ) {
                                        foreach ( $section_group_tasks as $section_group_task ) {
                                            if ( is_array( $section_group_task ) ) {
                                                $section_total += $count_brain_task_items( $section_group_task );
                                            }
                                        }
                                    }
                                    if ( $section_total <= 0 ) {
                                        continue;
                                    }
                                    ?>
                                    <section class="cdl-brain-task-section cdl-brain-task-section--<?php echo esc_attr( $section_key ); ?>">
                                        <div class="cdl-brain-task-section__head">
                                            <div class="cdl-brain-task-section__title">
                                                <span class="cdl-brain-task-group__dot"></span>
                                                <h2><?php echo esc_html( (string) $section['label'] ); ?></h2>
                                            </div>
                                            <span class="cdl-brain-task-group__count"><?php echo esc_html( $section_total ); ?></span>
                                        </div>
                                <?php foreach ( $section['groups'] as $group_key => $group_tasks ) : ?>
                                    <?php if ( empty( $group_tasks ) ) { continue; } ?>
                                    <section class="cdl-brain-task-group cdl-brain-task-group--<?php echo esc_attr( $group_key ); ?>">
                                        <div class="cdl-brain-task-group__head">
                                            <div class="cdl-brain-task-group__title">
                                                <span class="cdl-brain-task-group__dot"></span>
                                                <span><?php echo esc_html( $group_labels[ $group_key ] ); ?></span>
                                            </div>
                                            <?php
                                            $group_total = 0;
                                            foreach ( $group_tasks as $group_task ) {
                                                if ( is_array( $group_task ) ) {
                                                    $group_total += $count_brain_task_items( $group_task );
                                                }
                                            }
                                            ?>
                                            <span class="cdl-brain-task-group__count"><?php echo esc_html( $group_total ); ?></span>
                                        </div>
                                        <div class="cdl-task-list">
                                <?php foreach ( $group_tasks as $task ) : ?>
                                    <?php
                                        $task_color = (string) ( $task['color'] ?? 'var(--accent)' );
                                        $task_bg    = function_exists( 'codela_get_soft_color_background' )
                                            ? codela_get_soft_color_background( $task_color, 0.10 )
                                            : 'rgba(0,113,227,0.10)';
                                        $diagnostics = [
                                            'reason'     => [ __( 'Reason', 'codela-commerce-toolkit' ), (string) ( $task['reason'] ?? '' ) ],
                                            'impact'     => [ __( 'Impact', 'codela-commerce-toolkit' ), (string) ( $task['impact'] ?? '' ) ],
                                            'suggestion' => [ __( 'Suggestion', 'codela-commerce-toolkit' ), (string) ( $task['suggestion'] ?? '' ) ],
                                        ];
                                        $confidence = isset( $task['confidence'] ) ? max( 0, min( 100, round( (float) $task['confidence'] * 100 ) ) ) : 0;
                                        $task_category_visual = trim( (string) ( $task['category_label'] ?? '' ) );
                                        $task_module_label    = trim( (string) ( $task['module_label'] ?? '' ) );
                                        if (
                                            'system' === $section_key
                                            && __( 'Brain decision', 'codela-commerce-toolkit' ) === (string) ( $task['source'] ?? '' )
                                            && '' !== $task_module_label
                                        ) {
                                            $task_module_key = sanitize_key( (string) ( $task['module'] ?? '' ) );
                                            $brain_visual_labels = [
                                                'webhooks'      => __( 'Flow', 'codela-commerce-toolkit' ),
                                                'flowboard'     => __( 'Flow', 'codela-commerce-toolkit' ),
                                                'quote-pdf'     => __( 'Quote', 'codela-commerce-toolkit' ),
                                                'notifications' => __( 'Notify', 'codela-commerce-toolkit' ),
                                                'codela-brain'  => __( 'Brain', 'codela-commerce-toolkit' ),
                                            ];
                                            $brain_label_aliases = [
                                                'flowboard'           => __( 'Flow', 'codela-commerce-toolkit' ),
                                                'quote & pdf'         => __( 'Quote', 'codela-commerce-toolkit' ),
                                                'notification center' => __( 'Notify', 'codela-commerce-toolkit' ),
                                            ];
                                            $task_category_visual = $brain_visual_labels[ $task_module_key ]
                                                ?? $brain_label_aliases[ strtolower( $task_module_label ) ]
                                                ?? $task_module_label;
                                        }
                                        $task_meta_parts = array_filter(
                                            [
                                                (string) ( $group_labels[ $group_key ] ?? '' ),
                                                (string) ( $task['time'] ?? '' ),
                                            ],
                                            static function( $part ): bool {
                                                return '' !== trim( (string) $part );
                                            }
                                        );
                                        $has_diagnostics = false;
                                        foreach ( $diagnostics as $diag ) {
                                            if ( '' !== trim( $diag[1] ) ) {
                                                $has_diagnostics = true;
                                                break;
                                            }
                                        }
                                        if ( ! empty( $task['source'] ) || $confidence > 0 ) {
                                            $has_diagnostics = true;
                                        }
                                        $child_tasks = is_array( $task['children'] ?? null ) ? $task['children'] : [];
                                    ?>
                                    <div class="cdl-task-card cdl-task-card--compact cdl-task-card--<?php echo esc_attr( $section_key ); ?> cdl-task-card--<?php echo esc_attr( $group_key ); ?>" style="--task-accent:<?php echo esc_attr( $task_color ); ?>;" data-task-id="<?php echo esc_attr($task['id']); ?>">
                                        
                                        <div class="cdl-task-info">
                                            <div class="cdl-task-visual">
                                                <div class="cdl-task-icon" style="color:<?php echo esc_attr( $task_color ); ?>; background:<?php echo esc_attr( $task_bg ); ?>; box-shadow:0 6px 16px -14px <?php echo esc_attr( $task_bg ); ?>;">
                                                    <?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( $task['icon'] ?? 'bell' ) : '' ); ?>
                                                </div>
                                                <span class="cdl-task-category"><?php echo esc_html( $task_category_visual ); ?></span>
                                            </div>
                                            <div class="cdl-task-text">
                                                <div class="cdl-task-meta"><?php echo esc_html( implode( ' • ', $task_meta_parts ) ); ?></div>
                                                <div class="cdl-task-title"><?php echo esc_html($task['title']); ?></div>
                                                <div class="cdl-task-desc"><?php echo esc_html($task['desc']); ?></div>
                                                <?php if ( $has_diagnostics && empty( $child_tasks ) ) : ?>
                                                <div class="cdl-brain-diagnostics" hidden>
                                                    <?php foreach ( $diagnostics as $diag ) : ?>
                                                        <?php if ( '' === trim( $diag[1] ) ) { continue; } ?>
                                                        <div class="cdl-brain-diagnostic">
                                                            <span class="cdl-brain-diagnostic__label"><?php echo esc_html( $diag[0] ); ?></span>
                                                            <span class="cdl-brain-diagnostic__text"><?php echo esc_html( $diag[1] ); ?></span>
                                                        </div>
                                                    <?php endforeach; ?>
                                                    <div class="cdl-brain-diagnostic-meta">
                                                        <?php if ( ! empty( $task['source'] ) ) : ?>
                                                            <span><?php esc_html_e( 'Source', 'codela-commerce-toolkit' ); ?>: <?php echo esc_html( (string) $task['source'] ); ?></span>
                                                        <?php endif; ?>
                                                        <?php if ( $confidence > 0 ) : ?>
                                                            <span><?php esc_html_e( 'Confidence', 'codela-commerce-toolkit' ); ?>: <?php echo esc_html( $confidence ); ?>%</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php if ( ! empty( $task['actions'] ) && is_array( $task['actions'] ) ) : ?>
                                                        <div class="cdl-task-actions cdl-brain-popup-actions">
                                                            <?php foreach ( $task['actions'] as $action ) : ?>
                                                                <button class="cdl-task-btn cdl-action-<?php echo esc_attr( $action['type'] ); ?>"
                                                                        data-action="<?php echo esc_attr( $action['action'] ); ?>"
                                                                        data-payload='<?php echo esc_attr( wp_json_encode( $action['payload'] ) ); ?>'
                                                                        <?php if ( ! empty( $action['confirm'] ) ) : ?>
                                                                            data-confirm="<?php echo esc_attr( (string) $action['confirm'] ); ?>"
                                                                        <?php endif; ?>>
                                                                    <?php if ( ! empty( $action['icon'] ) && function_exists( 'codela_render_icon' ) ) echo wp_kses_post( codela_render_icon( $action['icon'] ) ); ?>
                                                                    <span><?php echo esc_html( ! empty( $action['label'] ) ? $action['label'] : __( 'Run action', 'codela-commerce-toolkit' ) ); ?></span>
                                                                </button>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                                <?php endif; ?>
                                                <?php if ( ! empty( $child_tasks ) ) : ?>
                                                    <div class="cdl-brain-child-list">
                                                        <?php foreach ( $child_tasks as $child ) : ?>
                                                            <?php
                                                            if ( ! is_array( $child ) ) {
                                                                continue;
                                                            }
                                                            $child_actions = is_array( $child['actions'] ?? null ) ? $child['actions'] : [];
                                                            $child_primary_actions = array_values(
                                                                array_filter(
                                                                    $child_actions,
                                                                    static function( $action ): bool {
                                                                        return is_array( $action ) && 'primary' === sanitize_key( (string) ( $action['type'] ?? '' ) );
                                                                    }
                                                                )
                                                            );
                                                            $child_status  = sanitize_key( (string) ( $child['metrics']['status'] ?? '' ) );
                                                            $child_status_labels = [
                                                                'processing'   => __( 'Processing', 'codela-commerce-toolkit' ),
                                                                'preparing'    => __( 'Preparing', 'codela-commerce-toolkit' ),
                                                                'shipped'      => __( 'Shipped', 'codela-commerce-toolkit' ),
                                                                'cargo'        => __( 'Shipped', 'codela-commerce-toolkit' ),
                                                                'pending'      => __( 'Pending', 'codela-commerce-toolkit' ),
                                                                'on-hold'      => __( 'On hold', 'codela-commerce-toolkit' ),
                                                            ];
                                                            $child_status_label = $child_status_labels[ $child_status ] ?? ucwords( str_replace( '-', ' ', $child_status ) );
                                                            ?>
                                                            <div class="cdl-brain-child-row" data-task-id="<?php echo esc_attr( (string) ( $child['id'] ?? '' ) ); ?>">
                                                                <div class="cdl-brain-child-main">
                                                                    <span class="cdl-brain-child-title"><?php echo esc_html( (string) ( $child['title'] ?? '' ) ); ?></span>
                                                                    <span class="cdl-brain-child-desc"><?php echo esc_html( (string) ( $child['desc'] ?? '' ) ); ?></span>
                                                                    <div class="cdl-brain-diagnostics cdl-brain-child-diagnostics" hidden>
                                                                        <?php
                                                                        $child_diagnostics = [];
                                                                        foreach ( $child_diagnostics as $child_diag ) :
                                                                            if ( '' === trim( $child_diag[1] ) ) { continue; }
                                                                        ?>
                                                                            <div class="cdl-brain-diagnostic">
                                                                                <span class="cdl-brain-diagnostic__label"><?php echo esc_html( $child_diag[0] ); ?></span>
                                                                                <span class="cdl-brain-diagnostic__text"><?php echo esc_html( $child_diag[1] ); ?></span>
                                                                            </div>
                                                                        <?php endforeach; ?>
                                                                        <?php if ( ! empty( $child_actions ) ) : ?>
                                                                            <div class="cdl-task-actions cdl-brain-popup-actions">
                                                                                <?php foreach ( $child_actions as $action ) : ?>
                                                                                    <button class="cdl-task-btn cdl-action-<?php echo esc_attr( $action['type'] ); ?>"
                                                                                            data-action="<?php echo esc_attr( $action['action'] ); ?>"
                                                                                            data-payload='<?php echo esc_attr( wp_json_encode( $action['payload'] ) ); ?>'
                                                                                            <?php if ( ! empty( $action['confirm'] ) ) : ?>
                                                                                                data-confirm="<?php echo esc_attr( (string) $action['confirm'] ); ?>"
                                                                                            <?php endif; ?>>
                                                                                        <?php if ( ! empty( $action['icon'] ) && function_exists( 'codela_render_icon' ) ) echo wp_kses_post( codela_render_icon( $action['icon'] ) ); ?>
                                                                                        <span><?php echo esc_html( ! empty( $action['label'] ) ? $action['label'] : __( 'Run action', 'codela-commerce-toolkit' ) ); ?></span>
                                                                                    </button>
                                                                                <?php endforeach; ?>
                                                                            </div>
                                                                        <?php endif; ?>
                                                                    </div>
                                                                </div>
                                                                <?php if ( '' !== $child_status ) : ?>
                                                                    <span class="cdl-brain-child-status"><?php echo esc_html( $child_status_label ); ?></span>
                                                                <?php endif; ?>
                                                                <?php if ( ! empty( $child_primary_actions ) ) : ?>
                                                                    <div class="cdl-task-actions cdl-brain-child-actions">
                                                                        <?php foreach ( $child_primary_actions as $action ) : ?>
                                                                            <button class="cdl-task-btn cdl-action-<?php echo esc_attr( $action['type'] ); ?>"
                                                                                    data-action="<?php echo esc_attr( $action['action'] ); ?>"
                                                                                    data-payload='<?php echo esc_attr( wp_json_encode( $action['payload'] ) ); ?>'
                                                                                    <?php if ( ! empty( $action['confirm'] ) ) : ?>
                                                                                        data-confirm="<?php echo esc_attr( (string) $action['confirm'] ); ?>"
                                                                                    <?php endif; ?>>
                                                                                <?php if ( ! empty( $action['icon'] ) && function_exists( 'codela_render_icon' ) ) echo wp_kses_post( codela_render_icon( $action['icon'] ) ); ?>
                                                                                <span><?php echo esc_html( ! empty( $action['label'] ) ? $action['label'] : __( 'Run action', 'codela-commerce-toolkit' ) ); ?></span>
                                                                            </button>
                                                                        <?php endforeach; ?>
                                                                    </div>
                                                                <?php endif; ?>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <?php if ( empty( $child_tasks ) ) : ?>
                                        <?php
                                            $visible_action_types = ! empty( $task['show_all_actions'] ) ? [ 'primary', 'secondary' ] : [ 'primary' ];
                                            $primary_actions = array_values(
                                                array_filter(
                                                    is_array( $task['actions'] ?? null ) ? $task['actions'] : [],
                                                    static function( $action ) use ( $visible_action_types ): bool {
                                                        return is_array( $action ) && in_array( sanitize_key( (string) ( $action['type'] ?? '' ) ), $visible_action_types, true );
                                                    }
                                                )
                                            );
                                        ?>
                                        <?php if ( ! empty( $primary_actions ) ) : ?>
                                        <div class="cdl-task-actions">
                                            <?php foreach ( $primary_actions as $action ) : ?>
                                                <button class="cdl-task-btn cdl-action-<?php echo esc_attr($action['type']); ?>" 
                                                        data-action="<?php echo esc_attr($action['action']); ?>" 
                                                        data-payload='<?php echo esc_attr(wp_json_encode($action['payload'])); ?>'
                                                        <?php if ( ! empty( $action['confirm'] ) ) : ?>
                                                            data-confirm="<?php echo esc_attr( (string) $action['confirm'] ); ?>"
                                                        <?php endif; ?>>
                                                    <?php if ( ! empty($action['icon']) && function_exists('codela_render_icon') ) echo wp_kses_post( codela_render_icon($action['icon']) ); ?>
                                                    <span><?php echo esc_html( !empty($action['label']) ? $action['label'] : __( 'Run action', 'codela-commerce-toolkit' ) ); ?></span>
                                                </button>
                                            <?php endforeach; ?>
                                        </div>
                                        <?php endif; ?>
                                        <?php endif; ?>

                                    </div>
                                <?php endforeach; ?>
                                        </div>
                                    </section>
                                <?php endforeach; ?>
                                    </section>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    </div>

            <?php elseif ( 'client-portal' === $current_tab && function_exists( '\\Codela\\ClientPortal\\admin_home' ) ) : ?>
                <div class="cdl-record-page cdl-portal-admin"><?php \Codela\ClientPortal\admin_home(); ?></div>
            <?php elseif ( $current_tab === 'debug-log' ) : ?>
                <?php require CODELA_PLUGIN_DIR . 'admin/views/debug-log.php'; ?>
            <?php else : ?>
                <?php
                // Registry'den base_dir al; child modüller (cargo-tracking vb.) doğru path burada.
                $_mod_meta  = function_exists( 'codela_get_module_registry' ) ? ( codela_get_module_registry()[ $current_tab ] ?? [] ) : [];
                $base_dir   = ! empty( $_mod_meta['base_dir'] )
                    ? rtrim( $_mod_meta['base_dir'], '/\\' )
                    : rtrim( CODELA_PLUGIN_DIR . 'modules/' . $current_tab, '/\\' );
                $manage_file = $base_dir . '/views/manage.php';

                if ( file_exists( $manage_file ) ) {
                    // class-module.php yükle (static method çağrıları ve sınıf bağımlılıkları için).
                    if ( file_exists( $base_dir . '/class-module.php' ) ) {
                        try {
                            require_once $base_dir . '/class-module.php';
                        } catch ( \Throwable $e ) {
                            // Yükleme hatası; devam et, manage.php kendi hatasını gösterir.
                        }
                    } elseif ( file_exists( $base_dir . '/src/Module.php' ) ) {
                        require_once $base_dir . '/src/Module.php';
                    }

                    try {
                        require $manage_file;
                    } catch ( \Throwable $e ) {
                        echo '<div class="codela-card" style="padding:24px;">';
                        echo '<p style="color:var(--cdl-red); font-weight:600; margin:0;">';
                        echo esc_html__( 'An error occurred while loading the page.', 'codela-commerce-toolkit' );
                        echo '</p>';
                        if ( defined( 'CODELA_DEBUG' ) && CODELA_DEBUG ) {
                            echo '<pre style="font-size:11px; margin-top:10px; overflow:auto;">' . esc_html( $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() ) . '</pre>';
                        }
                        echo '</div>';
                    }
                } else {
                    echo '<div style="padding:40px; text-align:center; color:var(--cdl-color-mid); font-size:14px;">' . esc_html__( 'There is no dedicated operations page for this module.', 'codela-commerce-toolkit' ) . '</div>';
                }
                ?>
            <?php endif; ?>
        </div><!-- /.cdl-settings-content -->

    </div><!-- /.cdl-settings-layout -->
    <?php endif; ?>
</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
