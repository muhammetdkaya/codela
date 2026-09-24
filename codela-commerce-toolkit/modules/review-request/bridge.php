<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module' => 'review-request',
    'custom_actions' => [
        [
            'kind'             => 'review-request-enabled-state',
            'type'             => 'action_review_request_enabled_state',
            'label'            => __( 'Set Review Request State', 'codela-commerce-toolkit' ),
            'description'      => __( 'Enable or pause the review request automation module.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'review.',
            'section_i18n_key' => 'postPurchaseAction',
            'icon'             => 'message-square-heart',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose a review request state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'      => 'target_state',
                    'type'     => 'select',
                    'label'    => __( 'Review request state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether the review request automation should continue running or stay paused.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'review-request-send-now',
            'type'             => 'action_review_request_send_now',
            'label'            => __( 'Send Review Request Now', 'codela-commerce-toolkit' ),
            'description'      => __( 'Immediately send the review request for the linked order by using the module-owned delivery channels.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'review.',
            'section_i18n_key' => 'postPurchaseAction',
            'icon'             => 'send',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'static',
                'label'    => __( 'Send immediately', 'codela-commerce-toolkit' ),
                'fallback' => __( 'Send immediately', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [],
        ],
    ],
    'action_handlers' => [
        'action_review_request_enabled_state' => [
            'hook' => 'codela_canvas_action_review_request_enabled_state',
        ],
        'action_review_request_send_now' => [
            'hook' => 'codela_canvas_action_review_request_send_now',
        ],
    ],
];
