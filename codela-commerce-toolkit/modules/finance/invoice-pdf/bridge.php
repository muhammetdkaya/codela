<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module'                 => 'invoice-pdf',
    'registered_events'      => [],
    'internal_notifications' => [],
    'custom_actions'         => [
        [
            'kind'             => 'finance-invoice-visibility',
            'type'             => 'action_finance_invoice_visibility',
            'label'            => __( 'Set Invoice PDF Visibility', 'codela-commerce-toolkit' ),
            'description'      => __( 'Enable or disable protected invoice PDF delivery for a selected channel.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'finance.',
            'section_i18n_key' => 'financeAction',
            'icon'             => 'file-text',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_channel',
                'fallback' => __( 'Choose an invoice PDF delivery channel', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'      => 'target_channel',
                    'type'     => 'select',
                    'label'    => __( 'Invoice PDF delivery channel', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose which customer-facing channel should deliver the protected invoice PDF.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'myaccount', 'label' => __( 'My Account', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'email', 'label' => __( 'Order Email', 'codela-commerce-toolkit' ) ],
                    ],
                ],
                [
                    'key'      => 'target_state',
                    'type'     => 'select',
                    'label'    => __( 'Target state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether protected invoice delivery should be active or paused for the selected channel.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'finance-official-invoice-link',
            'type'             => 'action_finance_official_invoice_link',
            'label'            => __( 'Import Invoice PDF', 'codela-commerce-toolkit' ),
            'description'      => __( 'Import an invoice PDF from an allowed HTTPS host into private order storage.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'finance.',
            'section_i18n_key' => 'financeAction',
            'icon'             => 'link',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'static',
                'label'    => __( 'Attach invoice PDF', 'codela-commerce-toolkit' ),
                'fallback' => __( 'Attach invoice PDF', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [
                [
                    'key'         => 'invoice_pdf_url',
                    'type'        => 'url',
                    'label'       => __( 'Invoice PDF URL', 'codela-commerce-toolkit' ),
                    'description' => __( 'Enter an allowed HTTPS PDF URL. The file is verified, imported and stored privately; the URL is not exposed to the customer.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'placeholder' => 'https://example.com/invoice.pdf',
                ],
            ],
        ],
        [
            'kind'             => 'finance-official-invoice-email-send-now',
            'type'             => 'action_finance_official_invoice_email_send_now',
            'label'            => __( 'Send Invoice PDF Email Now', 'codela-commerce-toolkit' ),
            'description'      => __( 'Send the verified private invoice PDF to the linked order customer as an attachment.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'finance.',
            'section_i18n_key' => 'financeAction',
            'icon'             => 'mail',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'static',
                'label'    => __( 'Send invoice email now', 'codela-commerce-toolkit' ),
                'fallback' => __( 'Send invoice email now', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [
                [
                    'key'         => 'send_mode',
                    'type'        => 'hidden',
                    'label'       => __( 'Send mode', 'codela-commerce-toolkit' ),
                    'description' => __( 'Internal send-now marker for the invoice email action.', 'codela-commerce-toolkit' ),
                    'default'     => 'now',
                ],
            ],
        ],
    ],
    'action_handlers'        => [
        'action_finance_invoice_visibility' => [
            'hook' => 'codela_canvas_action_finance_invoice_visibility',
        ],
        'action_finance_official_invoice_link' => [
            'hook' => 'codela_canvas_action_finance_official_invoice_link',
        ],
        'action_finance_official_invoice_email_send_now' => [
            'hook' => 'codela_canvas_action_finance_official_invoice_email_send_now',
        ],
    ],
];
