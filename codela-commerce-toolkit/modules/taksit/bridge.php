<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module'                 => 'taksit',
    'registered_events'      => [],
    'internal_notifications' => [],
    'custom_actions'         => [
        [
            'kind'             => 'taksit-checkout-visibility',
            'type'             => 'action_taksit_checkout_visibility',
            'label'            => __( 'Set Installment Checkout Visibility', 'codela-commerce-toolkit' ),
            'description'      => __( 'Show or hide the installment table on the checkout page from the automation canvas.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'checkout.',
            'section_i18n_key' => 'checkoutAction',
            'icon'             => 'credit-card',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose a checkout visibility state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'         => 'target_state',
                    'type'        => 'select',
                    'label'       => __( 'Target state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Show or hide installment information on the checkout page.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'     => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'taksit-product-visibility',
            'type'             => 'action_taksit_product_visibility',
            'label'            => __( 'Set Installment Product Visibility', 'codela-commerce-toolkit' ),
            'description'      => __( 'Show or hide the installment table on product pages from the automation canvas.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'checkout.',
            'section_i18n_key' => 'checkoutAction',
            'icon'             => 'credit-card',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose a product visibility state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'         => 'target_state',
                    'type'        => 'select',
                    'label'       => __( 'Target state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Show or hide installment information on product pages.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'     => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
    ],
    'action_handlers'        => [
        'action_taksit_checkout_visibility' => [
            'hook' => 'codela_canvas_action_taksit_checkout_visibility',
        ],
        'action_taksit_product_visibility' => [
            'hook' => 'codela_canvas_action_taksit_product_visibility',
        ],
    ],
];
