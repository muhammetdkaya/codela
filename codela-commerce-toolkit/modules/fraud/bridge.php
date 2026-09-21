<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'module' => 'fraud',
    'custom_actions' => [
        [
            'kind'             => 'fraud-status',
            'type'             => 'action_fraud_status',
            'label'            => __( 'Set Fraud Status', 'codela-commerce-toolkit' ),
            'description'      => __( 'Update the fraud risk status stored on the linked order.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'fraud.',
            'section_i18n_key' => 'riskAction',
            'icon'             => 'shield-alert',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_status',
                'fallback' => __( 'Choose a fraud status', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'      => 'target_status',
                    'type'     => 'select',
                    'label'    => __( 'Fraud status', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose the fraud review state that should be stored on the linked order.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'clean', 'label' => __( 'Clean', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'review', 'label' => __( 'Review', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'blocked', 'label' => __( 'Blocked', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'fraud-admin-notify',
            'type'             => 'action_fraud_notify_admin_now',
            'label'            => __( 'Send Fraud Admin Alert Now', 'codela-commerce-toolkit' ),
            'description'      => __( 'Immediately send the configured fraud admin alert for the linked order using the current fraud score and flags.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'fraud.',
            'section_i18n_key' => 'riskAction',
            'icon'             => 'siren',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'static',
                'fallback' => __( 'Send the fraud admin alert now', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [],
        ],
    ],
    'action_handlers' => [
        'action_fraud_status' => [
            'hook' => 'codela_canvas_action_fraud_status',
        ],
        'action_fraud_notify_admin_now' => [
            'hook' => 'codela_canvas_action_fraud_notify_admin_now',
        ],
    ],
];
