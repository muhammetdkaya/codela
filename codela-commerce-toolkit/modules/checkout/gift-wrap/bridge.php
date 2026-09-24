<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module' => 'gift-wrap',
    'custom_actions' => [
        [
            'kind'             => 'checkout-gift-wrap-module-state',
            'type'             => 'action_checkout_gift_wrap_module_state',
            'label'            => __( 'Set Gift Wrap Module State', 'codela-commerce-toolkit' ),
            'description'      => __( 'Enable or pause the gift wrap module so the checkout offer can be shown or hidden site-wide.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'checkout.',
            'section_i18n_key' => 'checkoutAction',
            'icon'             => 'gift',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose a gift wrap module state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'         => 'target_state',
                    'type'        => 'select',
                    'label'       => __( 'Gift wrap module state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether the gift wrap offer should remain active at checkout or stay paused.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'     => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'checkout-gift-wrap-fee-amount',
            'type'             => 'action_checkout_gift_wrap_fee_amount',
            'label'            => __( 'Set Gift Wrap Fee Amount', 'codela-commerce-toolkit' ),
            'description'      => __( 'Update the configured gift wrap fee amount used when customers enable gift wrap at checkout.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'checkout.',
            'section_i18n_key' => 'checkoutAction',
            'icon'             => 'badge-dollar-sign',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_fee_amount',
                'fallback' => __( 'Choose a gift wrap fee amount', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [
                [
                    'key'         => 'target_fee_amount',
                    'type'        => 'number',
                    'label'       => __( 'Gift wrap fee amount', 'codela-commerce-toolkit' ),
                    'description' => __( 'Set the checkout fee amount that should be charged when gift wrap is selected.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'min'         => 0,
                    'step'        => 0.01,
                    'placeholder' => '29.90',
                ],
            ],
        ],
        [
            'kind'             => 'checkout-gift-wrap-update',
            'type'             => 'action_checkout_gift_wrap_update',
            'label'            => __( 'Update Gift Wrap', 'codela-commerce-toolkit' ),
            'description'      => __( 'Update gift wrap selection and gift note on the linked order from the automation canvas.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'order.',
            'section_i18n_key' => 'checkoutAction',
            'icon'             => 'gift',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'       => 'text_excerpt',
                'field'      => 'note',
                'fallback'   => __( 'Update gift wrap state', 'codela-commerce-toolkit' ),
                'max_length' => 60,
            ],
            'fields'           => [
                [
                    'key'         => 'enabled',
                    'type'        => 'checkbox',
                    'label'       => __( 'Enable gift wrap', 'codela-commerce-toolkit' ),
                    'description' => __( 'Turn gift wrap support on or off for the linked order.', 'codela-commerce-toolkit' ),
                    'required'    => false,
                ],
                [
                    'key'         => 'note',
                    'type'        => 'textarea',
                    'label'       => __( 'Gift note', 'codela-commerce-toolkit' ),
                    'description' => __( 'Optionally store or replace the customer-facing gift note for the linked order.', 'codela-commerce-toolkit' ),
                    'required'    => false,
                    'placeholder' => __( 'Optional gift note for the order', 'codela-commerce-toolkit' ),
                ],
            ],
        ],
    ],
    'action_handlers' => [
        'action_checkout_gift_wrap_module_state' => [
            'hook' => 'codela_canvas_action_checkout_gift_wrap_module_state',
        ],
        'action_checkout_gift_wrap_fee_amount' => [
            'hook' => 'codela_canvas_action_checkout_gift_wrap_fee_amount',
        ],
        'action_checkout_gift_wrap_update' => [
            'hook' => 'codela_canvas_action_checkout_gift_wrap_update',
        ],
    ],
];
