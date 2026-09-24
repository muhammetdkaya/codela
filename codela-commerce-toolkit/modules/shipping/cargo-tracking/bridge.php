<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module' => 'cargo-tracking',
    'custom_actions' => [
        [
            'kind'             => 'cargo-tracking-update',
            'type'             => 'action_cargo_tracking_update',
            'label'            => __( 'Set Tracking Info', 'codela-commerce-toolkit' ),
            'description'      => __( 'Save carrier and tracking number on the linked order.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'order.',
            'section_i18n_key' => 'deliveryAction',
            'icon'             => 'truck',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'       => 'text_excerpt',
                'field'      => 'tracking_no',
                'fallback'   => __( 'Add tracking number', 'codela-commerce-toolkit' ),
                'max_length' => 60,
            ],
            'fields'           => [
                [
                    'key'         => 'carrier',
                    'type'        => 'text',
                    'label'       => __( 'Carrier', 'codela-commerce-toolkit' ),
                    'description' => __( 'Enter the carrier slug defined by the cargo tracking module.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'placeholder' => 'aras-kargo',
                ],
                [
                    'key'         => 'tracking_no',
                    'type'        => 'text',
                    'label'       => __( 'Tracking number', 'codela-commerce-toolkit' ),
                    'description' => __( 'Enter the shipment tracking number to save on the linked order.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'placeholder' => 'TRACK123456',
                ],
                [
                    'key'         => 'notify_customer',
                    'type'        => 'checkbox',
                    'label'       => __( 'Notify customer', 'codela-commerce-toolkit' ),
                    'description' => __( 'Also trigger the module-owned shipment notification after saving tracking data.', 'codela-commerce-toolkit' ),
                ],
            ],
        ],
        [
            'kind'             => 'cargo-tracking-clear',
            'type'             => 'action_cargo_tracking_clear',
            'label'            => __( 'Clear Tracking Info', 'codela-commerce-toolkit' ),
            'description'      => __( 'Remove the saved carrier and tracking number from the linked order.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'order.',
            'section_i18n_key' => 'deliveryAction',
            'icon'             => 'truck-x',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'tracking_state',
                'fallback' => __( 'Clear shipment tracking', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [],
        ],
        [
            'kind'             => 'cargo-tracking-notify-now',
            'type'             => 'action_cargo_tracking_notify_now',
            'label'            => __( 'Send Tracking Notification Now', 'codela-commerce-toolkit' ),
            'description'      => __( 'Re-send the module-owned shipment notification using the saved carrier and tracking number on the linked order.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'order.',
            'section_i18n_key' => 'deliveryAction',
            'icon'             => 'send',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'notify_mode',
                'fallback' => __( 'Send saved tracking notification', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [],
        ],
    ],
    'action_handlers' => [
        'action_cargo_tracking_update' => [
            'hook' => 'codela_canvas_action_cargo_tracking_update',
        ],
        'action_cargo_tracking_clear' => [
            'hook' => 'codela_canvas_action_cargo_tracking_clear',
        ],
        'action_cargo_tracking_notify_now' => [
            'hook' => 'codela_canvas_action_cargo_tracking_notify_now',
        ],
    ],
];
