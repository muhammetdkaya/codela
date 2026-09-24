<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module' => 'checkout-pro',
    'custom_actions' => [
        [
            'kind'             => 'checkout-customer-type',
            'type'             => 'action_checkout_customer_type',
            'label'            => __( 'Set Checkout Customer Type', 'codela-commerce-toolkit' ),
            'description'      => __( 'Update the linked order and customer billing type from the automation canvas.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'order.',
            'section_i18n_key' => 'checkoutAction',
            'icon'             => 'credit-card',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_type',
                'fallback' => __( 'Choose a customer type', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'      => 'target_type',
                    'type'     => 'select',
                    'label'    => __( 'Customer type', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether the linked order should be treated as an individual or company checkout.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'individual', 'label' => __( 'Individual', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'company', 'label' => __( 'Company', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
    ],
    'action_handlers' => [
        'action_checkout_customer_type' => [
            'hook' => 'codela_canvas_action_checkout_customer_type',
        ],
    ],
];
