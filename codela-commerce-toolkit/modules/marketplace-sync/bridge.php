<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module'                 => 'marketplace-sync',
    'registered_events'      => [],
    'internal_notifications' => [],
    'custom_actions'         => [
        [
            'kind'             => 'marketplace-sync-state',
            'type'             => 'action_marketplace_sync_state',
            'label'            => __( 'Set CSV Stock Sync State', 'codela-commerce-toolkit' ),
            'description'      => __( 'Pause or reactivate the CSV stock sync flow from the automation canvas.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'marketplace.',
            'section_i18n_key' => 'marketplaceAction',
            'icon'             => 'refresh-cw',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose a CSV stock sync state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'         => 'target_state',
                    'type'        => 'select',
                    'label'       => __( 'Sync state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether the CSV stock sync cron flow should run or stay paused.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'  => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'marketplace-sync-run-now',
            'type'             => 'action_marketplace_sync_run_now',
            'label'            => __( 'Run CSV Stock Sync Now', 'codela-commerce-toolkit' ),
            'description'      => __( 'Immediately run the CSV stock and price sync by using the saved module settings.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'marketplace.',
            'section_i18n_key' => 'marketplaceAction',
            'icon'             => 'play-circle',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'static',
                'label'    => __( 'Run immediately', 'codela-commerce-toolkit' ),
                'fallback' => __( 'Run immediately', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [],
        ],
    ],
    'action_handlers'        => [
        'action_marketplace_sync_state' => [
            'hook' => 'codela_canvas_action_marketplace_sync_state',
        ],
        'action_marketplace_sync_run_now' => [
            'hook' => 'codela_canvas_action_marketplace_sync_run_now',
        ],
    ],
];
