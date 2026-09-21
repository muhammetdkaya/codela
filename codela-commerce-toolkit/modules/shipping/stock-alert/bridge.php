<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'module'                 => 'stock-alert',
    'registered_events'      => [],
    'internal_notifications' => [],
    'custom_actions'         => [
        [
            'kind'             => 'stock-alert-state',
            'type'             => 'action_stock_alert_state',
            'label'            => __( 'Set Stock Alert State', 'codela-commerce-toolkit' ),
            'description'      => __( 'Activate or pause low-stock and out-of-stock alerts for the stock alert module.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'stock.',
            'section_i18n_key' => 'deliveryAction',
            'icon'             => 'package-search',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose a stock alert state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'      => 'target_state',
                    'type'     => 'select',
                    'label'    => __( 'Stock alert state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether stock alert notifications should stay active or remain paused.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'stock-alert-send-now',
            'type'             => 'action_stock_alert_send_now',
            'label'            => __( 'Send Stock Alerts for Linked Order', 'codela-commerce-toolkit' ),
            'description'      => __( 'Immediately evaluate the linked order items and send low-stock or out-of-stock alerts for products that currently qualify.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'stock.',
            'section_i18n_key' => 'deliveryAction',
            'icon'             => 'package-check',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'static',
                'fallback' => __( 'Check the linked order items and send matching stock alerts now', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [],
        ],
    ],
    'action_handlers'        => [
        'action_stock_alert_state' => [
            'hook' => 'codela_canvas_action_stock_alert_state',
        ],
        'action_stock_alert_send_now' => [
            'hook' => 'codela_canvas_action_stock_alert_send_now',
        ],
    ],
];
