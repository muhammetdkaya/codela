<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module' => 'quote-pdf',
    'custom_actions' => [
        [
            'kind'             => 'finance-quote-status',
            'type'             => 'action_finance_quote_status',
            'label'            => __( 'Set Quote Status', 'codela-commerce-toolkit' ),
            'description'      => __( 'Update the linked quote status from the automation canvas.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'quote.',
            'section_i18n_key' => 'financeAction',
            'icon'             => 'file-text',
            'requirements'     => [
                'quote_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_status',
                'fallback' => __( 'Choose a quote status', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'      => 'target_status',
                    'type'     => 'select',
                    'label'    => __( 'Quote status', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose the quote status that should be stored on the linked quote record.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'new', 'label' => __( 'New', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'answered', 'label' => __( 'Answered', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'approved', 'label' => __( 'Approved', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'rejected', 'label' => __( 'Rejected', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'finance-quote-total',
            'type'             => 'action_finance_quote_total',
            'label'            => __( 'Set Quote Total', 'codela-commerce-toolkit' ),
            'description'      => __( 'Update the linked quote total from the automation canvas.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'quote.',
            'section_i18n_key' => 'financeAction',
            'icon'             => 'badge-dollar-sign',
            'requirements'     => [
                'quote_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_total',
                'fallback' => __( 'Set a quote total', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [
                [
                    'key'         => 'target_total',
                    'type'        => 'number',
                    'label'       => __( 'Quote total', 'codela-commerce-toolkit' ),
                    'description' => __( 'Enter the amount that should be stored on the linked quote record.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'min'         => 0,
                    'step'        => 0.01,
                    'placeholder' => '0.00',
                ],
            ],
        ],
        [
            'kind'             => 'finance-quote-catalog-mode',
            'type'             => 'action_finance_quote_catalog_mode',
            'label'            => __( 'Set Quote Catalog Mode', 'codela-commerce-toolkit' ),
            'description'      => __( 'Enable or pause quote catalog mode from the automation canvas.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'finance.',
            'section_i18n_key' => 'financeAction',
            'icon'             => 'package-search',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose a catalog mode state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'         => 'target_state',
                    'type'        => 'select',
                    'label'       => __( 'Catalog mode state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether quote catalog mode should stay active or remain paused.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'     => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
    ],
    'action_handlers' => [
        'action_finance_quote_status' => [
            'hook' => 'codela_canvas_action_finance_quote_status',
        ],
        'action_finance_quote_total' => [
            'hook' => 'codela_canvas_action_finance_quote_total',
        ],
        'action_finance_quote_catalog_mode' => [
            'hook' => 'codela_canvas_action_finance_quote_catalog_mode',
        ],
    ],
];
