<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module'                 => 'live-visitor',
    'registered_events'      => [],
    'internal_notifications' => [],
    'custom_actions'         => [
        [
            'kind'             => 'growth-live-visitor-mobile-visibility',
            'type'             => 'action_growth_live_visitor_mobile_visibility',
            'label'            => __( 'Set Live Visitor Mobile Visibility', 'codela-commerce-toolkit' ),
            'description'      => __( 'Show or hide the live visitor counter on mobile devices from the automation canvas.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'growth.',
            'section_i18n_key' => 'growthAction',
            'icon'             => 'smartphone',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose a mobile visibility state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'         => 'target_state',
                    'type'        => 'select',
                    'label'       => __( 'Target state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Show or hide the live visitor counter on mobile screens.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'     => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
    ],
    'action_handlers'        => [
        'action_growth_live_visitor_mobile_visibility' => [
            'hook' => 'codela_canvas_action_growth_live_visitor_mobile_visibility',
        ],
    ],
];
