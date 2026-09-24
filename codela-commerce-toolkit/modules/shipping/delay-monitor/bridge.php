<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module' => 'delay-monitor',
    'custom_actions' => [
        [
            'kind'             => 'delay-alert-state',
            'type'             => 'action_delay_alert_state',
            'label'            => __( 'Set Delay Alert State', 'codela-commerce-toolkit' ),
            'description'      => __( 'Mark the linked order as pending or already notified for shipment delay alerts.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'delay.',
            'section_i18n_key' => 'deliveryAction',
            'icon'             => 'clock-alert',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose a delay alert state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'         => 'target_state',
                    'type'        => 'select',
                    'label'       => __( 'Delay alert state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether the linked order should stay pending for a delay alert or be marked as already notified.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'  => [
                        [ 'value' => 'pending', 'label' => __( 'Pending', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'notified', 'label' => __( 'Notified', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'delay-alert-send-now',
            'type'             => 'action_delay_alert_send_now',
            'label'            => __( 'Send Delay Alert Now', 'codela-commerce-toolkit' ),
            'description'      => __( 'Immediately send the shipment delay alert for the linked order by using the module-owned delivery channels.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'delay.',
            'section_i18n_key' => 'deliveryAction',
            'icon'             => 'bell-ring',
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
        'action_delay_alert_state' => [
            'hook' => 'codela_canvas_action_delay_alert_state',
        ],
        'action_delay_alert_send_now' => [
            'hook' => 'codela_canvas_action_delay_alert_send_now',
        ],
    ],
];
