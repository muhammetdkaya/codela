<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module'                 => 'kvkk',
    'registered_events'      => [],
    'internal_notifications' => [],
    'custom_actions'         => [
        [
            'kind'             => 'kvkk-order-consent',
            'type'             => 'action_kvkk_order_consent',
            'label'            => __( 'Set Order Privacy Consent', 'codela-commerce-toolkit' ),
            'description'      => __( 'Update the linked order privacy consent record from the automation canvas.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'order.',
            'section_i18n_key' => 'checkoutAction',
            'icon'             => 'shield-check',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_consent',
                'fallback' => __( 'Choose an order consent value', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'         => 'target_consent',
                    'type'        => 'select',
                    'label'       => __( 'Order consent', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether the linked order should store a yes or no privacy consent value.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'     => [
                        [ 'value' => 'yes', 'label' => __( 'Yes', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'no', 'label' => __( 'No', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'kvkk-order-communication-preferences',
            'type'             => 'action_kvkk_order_communication_preferences',
            'label'            => __( 'Set Order Communication Preferences', 'codela-commerce-toolkit' ),
            'description'      => __( 'Update the linked order SMS, email and WhatsApp communication permission records.', 'codela-commerce-toolkit' ),
            'group'            => 'data',
            'event_prefix'     => 'order.',
            'section_i18n_key' => 'checkoutAction',
            'icon'             => 'messages-square',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'   => 'field_join',
                'fields' => [ 'sms_consent', 'email_consent', 'whatsapp_consent' ],
                'glue'   => ' / ',
            ],
            'fields'           => [
                [
                    'key'         => 'sms_consent',
                    'type'        => 'select',
                    'label'       => __( 'SMS consent', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether SMS communication should be allowed on the linked order.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'     => [
                        [ 'value' => 'yes', 'label' => __( 'Yes', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'no', 'label' => __( 'No', 'codela-commerce-toolkit' ) ],
                    ],
                ],
                [
                    'key'         => 'email_consent',
                    'type'        => 'select',
                    'label'       => __( 'Email consent', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether email communication should be allowed on the linked order.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'     => [
                        [ 'value' => 'yes', 'label' => __( 'Yes', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'no', 'label' => __( 'No', 'codela-commerce-toolkit' ) ],
                    ],
                ],
                [
                    'key'         => 'whatsapp_consent',
                    'type'        => 'select',
                    'label'       => __( 'WhatsApp consent', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether WhatsApp communication should be allowed on the linked order.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'     => [
                        [ 'value' => 'yes', 'label' => __( 'Yes', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'no', 'label' => __( 'No', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
    ],
    'action_handlers'        => [
        'action_kvkk_order_consent' => [
            'hook' => 'codela_canvas_action_kvkk_order_consent',
        ],
        'action_kvkk_order_communication_preferences' => [
            'hook' => 'codela_canvas_action_kvkk_order_communication_preferences',
        ],
    ],
];
