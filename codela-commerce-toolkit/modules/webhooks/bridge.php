<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'module'          => 'webhooks',
    'custom_actions'  => [
        [
            'kind'              => 'order-status',
            'type'              => 'action_order_status',
            'label'             => __( 'Change Order Status', 'codela-commerce-toolkit' ),
            'description'       => __( 'Update the WooCommerce order to the selected status when this node runs.', 'codela-commerce-toolkit' ),
            'event_prefix'      => 'order.',
            'button_i18n_key'   => 'changeOrderStatus',
            'section_i18n_key'  => 'orderAction',
            'icon'              => 'refresh-cw',
            'requirements'      => [
                'order_payload' => true,
            ],
            'summary'           => [
                'type'             => 'label_value',
                'field'            => 'target_status',
                'label_i18n_key'   => 'targetStatus',
                'fallback_i18n_key'=> 'chooseStatus',
                'humanize'         => true,
            ],
            'fields'            => [
                [
                    'key'            => 'target_status',
                    'type'           => 'order_status',
                    'label_i18n_key' => 'targetStatus',
                    'description'    => __( 'Choose the WooCommerce order status that should be applied when this node runs.', 'codela-commerce-toolkit' ),
                    'required'       => true,
                ],
            ],
        ],
        [
            'kind'              => 'order-note',
            'type'              => 'action_order_note',
            'label'             => __( 'Add Order Note', 'codela-commerce-toolkit' ),
            'description'       => __( 'Add an internal or customer-visible note to the WooCommerce order.', 'codela-commerce-toolkit' ),
            'event_prefix'      => 'order.',
            'button_i18n_key'   => 'addOrderNote',
            'section_i18n_key'  => 'orderAction',
            'icon'              => 'edit-3',
            'requirements'      => [
                'order_payload' => true,
            ],
            'summary'           => [
                'type'             => 'text_excerpt',
                'field'            => 'note',
                'fallback_i18n_key'=> 'orderNotePlaceholder',
                'max_length'       => 80,
            ],
            'fields'            => [
                [
                    'key'              => 'note',
                    'type'             => 'textarea',
                    'label_i18n_key'   => 'orderNote',
                    'description'      => __( 'Write the note text that should be added to the linked order.', 'codela-commerce-toolkit' ),
                    'placeholder_i18n_key' => 'orderNotePlaceholder',
                    'rows'             => 5,
                    'required'         => true,
                ],
                [
                    'key'            => 'is_customer_note',
                    'type'           => 'checkbox',
                    'label_i18n_key' => 'customerNote',
                    'description'    => __( 'Enable this to make the note visible to the customer instead of keeping it internal only.', 'codela-commerce-toolkit' ),
                ],
            ],
        ],
        [
            'kind'              => 'wait',
            'type'              => 'action_wait',
            'label'             => __( 'Wait', 'codela-commerce-toolkit' ),
            'description'       => __( 'Pause the flow and continue with the next nodes after the selected delay.', 'codela-commerce-toolkit' ),
            'event_prefix'      => 'flow.',
            'button_i18n_key'   => 'waitAction',
            'section_i18n_key'  => 'flowAction',
            'allows_outgoing'   => true,
            'icon'              => 'clock',
            'requirements'      => [],
            'summary'           => [
                'type'             => 'label_value',
                'field'            => 'delay_minutes',
                'label_i18n_key'   => 'delayMinutes',
                'fallback_i18n_key'=> 'waitHint',
            ],
            'fields'            => [
                [
                    'key'            => 'delay_minutes',
                    'type'           => 'number',
                    'label_i18n_key' => 'delayMinutes',
                    'description'    => __( 'Set how many minutes the flow should wait before continuing to the next node.', 'codela-commerce-toolkit' ),
                    'required'       => true,
                    'min'            => 1,
                    'step'           => 1,
                    'placeholder'    => '15',
                ],
            ],
        ],
        [
            'kind'              => 'order-meta',
            'type'              => 'action_order_meta',
            'label'             => __( 'Set Order Meta', 'codela-commerce-toolkit' ),
            'description'       => __( 'Write or update a custom meta field on the WooCommerce order when this node runs.', 'codela-commerce-toolkit' ),
            'event_prefix'      => 'order.',
            'button_i18n_key'   => 'setOrderMeta',
            'section_i18n_key'  => 'orderAction',
            'icon'              => 'database',
            'requirements'      => [
                'order_payload' => true,
            ],
            'summary'           => [
                'type'             => 'label_value',
                'field'            => 'meta_key',
                'label_i18n_key'   => 'orderMetaKey',
                'fallback_i18n_key'=> 'orderMetaKeyPlaceholder',
            ],
            'fields'            => [
                [
                    'key'              => 'meta_key',
                    'type'             => 'text',
                    'label_i18n_key'   => 'orderMetaKey',
                    'description'      => __( 'Enter the order meta key that should be created or updated.', 'codela-commerce-toolkit' ),
                    'placeholder_i18n_key' => 'orderMetaKeyPlaceholder',
                    'required'         => true,
                ],
                [
                    'key'              => 'meta_value',
                    'type'             => 'textarea',
                    'label_i18n_key'   => 'orderMetaValue',
                    'description'      => __( 'Provide the value that should be stored in the selected order meta field.', 'codela-commerce-toolkit' ),
                    'placeholder_i18n_key' => 'orderMetaValuePlaceholder',
                    'rows'             => 4,
                    'required'         => true,
                ],
            ],
        ],
        [
            'kind'              => 'order-meta-delete',
            'type'              => 'action_order_meta_delete',
            'label'             => __( 'Remove Order Meta', 'codela-commerce-toolkit' ),
            'description'       => __( 'Delete a custom meta field from the WooCommerce order when this node runs.', 'codela-commerce-toolkit' ),
            'event_prefix'      => 'order.',
            'button_i18n_key'   => 'removeOrderMeta',
            'section_i18n_key'  => 'orderAction',
            'icon'              => 'trash-2',
            'requirements'      => [
                'order_payload' => true,
            ],
            'summary'           => [
                'type'             => 'label_value',
                'field'            => 'meta_key',
                'label_i18n_key'   => 'orderMetaKey',
                'fallback_i18n_key'=> 'orderMetaKeyPlaceholder',
            ],
            'fields'            => [
                [
                    'key'              => 'meta_key',
                    'type'             => 'text',
                    'label_i18n_key'   => 'orderMetaKey',
                    'description'      => __( 'Enter the order meta key that should be removed from the linked order.', 'codela-commerce-toolkit' ),
                    'placeholder_i18n_key' => 'orderMetaKeyPlaceholder',
                    'required'         => true,
                ],
            ],
        ],
        [
            'kind'              => 'customer-meta',
            'type'              => 'action_customer_meta',
            'label'             => __( 'Set Customer Meta', 'codela-commerce-toolkit' ),
            'description'       => __( 'Write or update a custom meta field on the linked customer account when this node runs.', 'codela-commerce-toolkit' ),
            'event_prefix'      => 'order.',
            'button_i18n_key'   => 'setCustomerMeta',
            'section_i18n_key'  => 'orderAction',
            'icon'              => 'user-check',
            'requirements'      => [
                'order_payload' => true,
            ],
            'summary'           => [
                'type'             => 'label_value',
                'field'            => 'meta_key',
                'label_i18n_key'   => 'customerMetaKey',
                'fallback_i18n_key'=> 'customerMetaKeyPlaceholder',
            ],
            'fields'            => [
                [
                    'key'              => 'meta_key',
                    'type'             => 'text',
                    'label_i18n_key'   => 'customerMetaKey',
                    'description'      => __( 'Enter the customer meta key that should be created or updated on the linked account.', 'codela-commerce-toolkit' ),
                    'placeholder_i18n_key' => 'customerMetaKeyPlaceholder',
                    'required'         => true,
                ],
                [
                    'key'              => 'meta_value',
                    'type'             => 'textarea',
                    'label_i18n_key'   => 'customerMetaValue',
                    'description'      => __( 'Provide the value that should be stored in the selected customer meta field.', 'codela-commerce-toolkit' ),
                    'placeholder_i18n_key' => 'customerMetaValuePlaceholder',
                    'rows'             => 4,
                    'required'         => true,
                ],
            ],
        ],
        [
            'kind'              => 'customer-meta-delete',
            'type'              => 'action_customer_meta_delete',
            'label'             => __( 'Remove Customer Meta', 'codela-commerce-toolkit' ),
            'description'       => __( 'Delete a custom meta field from the linked customer account when this node runs.', 'codela-commerce-toolkit' ),
            'event_prefix'      => 'order.',
            'button_i18n_key'   => 'removeCustomerMeta',
            'section_i18n_key'  => 'orderAction',
            'icon'              => 'user-x',
            'requirements'      => [
                'order_payload' => true,
            ],
            'summary'           => [
                'type'             => 'label_value',
                'field'            => 'meta_key',
                'label_i18n_key'   => 'customerMetaKey',
                'fallback_i18n_key'=> 'customerMetaKeyPlaceholder',
            ],
            'fields'            => [
                [
                    'key'              => 'meta_key',
                    'type'             => 'text',
                    'label_i18n_key'   => 'customerMetaKey',
                    'description'      => __( 'Enter the customer meta key that should be removed from the linked account.', 'codela-commerce-toolkit' ),
                    'placeholder_i18n_key' => 'customerMetaKeyPlaceholder',
                    'required'         => true,
                ],
            ],
        ],
    ],
    'action_handlers' => [
        'action_order_status' => [
            'hook' => 'codela_canvas_action_order_status',
        ],
        'action_order_note' => [
            'hook' => 'codela_canvas_action_order_note',
        ],
        'action_wait' => [
            'hook' => 'codela_canvas_action_wait',
        ],
        'action_order_meta' => [
            'hook' => 'codela_canvas_action_order_meta',
        ],
        'action_order_meta_delete' => [
            'hook' => 'codela_canvas_action_order_meta_delete',
        ],
        'action_customer_meta' => [
            'hook' => 'codela_canvas_action_customer_meta',
        ],
        'action_customer_meta_delete' => [
            'hook' => 'codela_canvas_action_customer_meta_delete',
        ],
    ],
];
