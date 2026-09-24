<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module'                 => 'accounting-export',
    'registered_events'      => [],
    'internal_notifications' => [],
    'custom_actions'         => [
        [
            'kind'             => 'finance-accounting-export-state',
            'type'             => 'action_finance_accounting_export_state',
            'label'            => __( 'Set Accounting Export State', 'codela-commerce-toolkit' ),
            'description'      => __( 'Enable or pause the accounting CSV export module from the automation canvas.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'finance.',
            'section_i18n_key' => 'financeAction',
            'icon'             => 'receipt-text',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose an accounting export state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'         => 'target_state',
                    'type'        => 'select',
                    'label'       => __( 'Accounting export state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether the accounting export module should stay active or remain paused.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'     => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'finance-accounting-export-shipping-row',
            'type'             => 'action_finance_accounting_export_shipping_row',
            'label'            => __( 'Set Accounting Export Shipping Row', 'codela-commerce-toolkit' ),
            'description'      => __( 'Enable or disable the shipping row in the accounting CSV export settings.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'finance.',
            'section_i18n_key' => 'financeAction',
            'icon'             => 'receipt-text',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose an accounting export shipping row state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'      => 'target_state',
                    'type'     => 'select',
                    'label'    => __( 'Shipping row state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether the shipping line should be exported as a separate accounting row.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
    ],
    'action_handlers'        => [
        'action_finance_accounting_export_state' => [
            'hook' => 'codela_canvas_action_finance_accounting_export_state',
        ],
        'action_finance_accounting_export_shipping_row' => [
            'hook' => 'codela_canvas_action_finance_accounting_export_shipping_row',
        ],
    ],
];
