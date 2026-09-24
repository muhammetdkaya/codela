<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module' => 'cart-recovery',
    'registered_events' => [
        [
            'key'   => 'pre-purchase',
            'label' => __( 'Pre-Purchase', 'codela-commerce-toolkit' ),
            'icon'  => 'cart',
            'events' => [
                [ 'key' => 'cart.abandoned', 'label' => __( 'Cart became abandoned', 'codela-commerce-toolkit' ), 'description' => __( 'Runs after the configured delay when an open cart is confirmed as abandoned. Use this for customer recovery reminders.', 'codela-commerce-toolkit' ) ],
                [ 'key' => 'cart.recovered', 'label' => __( 'Abandoned cart was recovered', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when a previously abandoned cart becomes an order. Use this for admin follow-up, reporting, or internal automation.', 'codela-commerce-toolkit' ) ],
            ],
        ],
    ],
    'internal_notifications' => [
        'cart.abandoned' => [
            'recipient'         => 'customer',
            'payload'           => [ 'customer.email', 'customer.phone', 'cart.recovery_url' ],
            'visibility_bucket' => 'cart_customer_updates',
            'availability'      => [
                'type'                 => 'module_option',
                'module_slug'          => 'cart-recovery',
                'option_name'          => 'codela_cart_recovery_settings',
                'setting_flag_pattern' => '%s_enabled',
                'requires_enabled'     => true,
            ],
            'actions'           => [
                [ 'label' => __( 'Cart Recovery Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'customer' ],
                [ 'label' => __( 'Cart Recovery WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'customer' ],
                [ 'label' => __( 'Cart Recovery SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'customer' ],
            ],
        ],
        'cart.recovered' => [
            'recipient'         => 'admin',
            'payload'           => [ 'customer.email', 'cart.id', 'cart.total' ],
            'visibility_bucket' => 'cart_customer_updates',
            'availability'      => [],
            'actions'           => [],
        ],
    ],
    'custom_actions' => [
        [
            'kind'             => 'cart-recovery-status',
            'type'             => 'action_cart_recovery_status',
            'label'            => __( 'Set Cart Status', 'codela-commerce-toolkit' ),
            'description'      => __( 'Update the abandoned cart record status for this flow.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'cart.',
            'section_i18n_key' => 'prePurchaseAction',
            'icon'             => 'shopping-bag',
            'requirements'     => [
                'cart_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_status',
                'fallback' => __( 'Choose a cart status', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'      => 'target_status',
                    'type'     => 'select',
                    'label'    => __( 'Cart status', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose the abandoned cart record status that should be written by this action.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'open', 'label' => __( 'Open', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'recovered', 'label' => __( 'Recovered', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'cart-recovery-enabled-state',
            'type'             => 'action_cart_recovery_enabled_state',
            'label'            => __( 'Set Cart Recovery State', 'codela-commerce-toolkit' ),
            'description'      => __( 'Enable or pause the cart recovery automation module.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'cart.',
            'section_i18n_key' => 'prePurchaseAction',
            'icon'             => 'shopping-cart',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose a cart recovery state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'      => 'target_state',
                    'type'     => 'select',
                    'label'    => __( 'Cart recovery state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether the cart recovery automation should keep running or stay paused.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'cart-recovery-send-now',
            'type'             => 'action_cart_recovery_send_now',
            'label'            => __( 'Send Recovery Message Now', 'codela-commerce-toolkit' ),
            'description'      => __( 'Immediately send the configured cart recovery message set for the linked abandoned cart.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'cart.',
            'section_i18n_key' => 'prePurchaseAction',
            'icon'             => 'send',
            'requirements'     => [
                'cart_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'send_mode',
                'fallback' => __( 'Send the current recovery message set now', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [
                [
                    'key'         => 'send_mode',
                    'type'        => 'hidden',
                    'label'       => __( 'Send mode', 'codela-commerce-toolkit' ),
                    'description' => __( 'This action immediately sends the currently configured recovery message set for the linked cart.', 'codela-commerce-toolkit' ),
                    'default'     => 'current',
                ],
            ],
        ],
    ],
    'action_handlers' => [
        'action_cart_recovery_status' => [
            'hook' => 'codela_canvas_action_cart_recovery_status',
        ],
        'action_cart_recovery_enabled_state' => [
            'hook' => 'codela_canvas_action_cart_recovery_enabled_state',
        ],
        'action_cart_recovery_send_now' => [
            'hook' => 'codela_canvas_action_cart_recovery_send_now',
        ],
    ],
];
