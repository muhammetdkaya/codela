<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'module'                 => 'whatsapp',
    'registered_events'      => [],
    'internal_notifications' => [],
    'custom_actions'         => [
        [
            'kind'             => 'whatsapp-customer-notifications',
            'type'             => 'action_whatsapp_customer_notifications',
            'label'            => __( 'Set WhatsApp Customer Notifications', 'codela-commerce-toolkit' ),
            'description'      => __( 'Enable or pause customer-facing WhatsApp notifications.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'notification.',
            'section_i18n_key' => 'notificationAction',
            'icon'             => 'whatsapp',
            'requirements'     => [],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose a WhatsApp notification state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'         => 'target_state',
                    'type'        => 'select',
                    'label'       => __( 'Target state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Turn WhatsApp notifications for customers on or off.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'     => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'paused', 'label' => __( 'Paused', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'whatsapp-send-order-notification-now',
            'type'             => 'action_whatsapp_send_order_notification_now',
            'label'            => __( 'Send WhatsApp Notification Now', 'codela-commerce-toolkit' ),
            'description'      => __( 'Send one of the saved WhatsApp notification templates immediately for the linked order.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'notification.',
            'section_i18n_key' => 'notificationAction',
            'icon'             => 'send',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'      => 'field_join',
                'fields'    => [ 'recipient_scope', 'template_event' ],
                'separator' => ' • ',
                'fallback'  => __( 'Choose recipient and template', 'codela-commerce-toolkit' ),
                'humanize'  => true,
            ],
            'fields'           => [
                [
                    'key'         => 'recipient_scope',
                    'type'        => 'select',
                    'label'       => __( 'Recipient', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether the WhatsApp message should go to the customer billing phone or the configured admin phone.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'default'     => 'customer',
                    'options'     => [
                        [ 'value' => 'customer', 'label' => __( 'Customer', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'admin', 'label' => __( 'Admin', 'codela-commerce-toolkit' ) ],
                    ],
                ],
                [
                    'key'         => 'template_event',
                    'type'        => 'select',
                    'label'       => __( 'Template event', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose the saved WhatsApp template that should be rendered and sent right away.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'options'     => [
                        [ 'value' => 'new_order', 'label' => __( 'New Order', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'status_processing', 'label' => __( 'Status: Processing', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'status_shipped', 'label' => __( 'Status: Shipped', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'status_completed', 'label' => __( 'Status: Completed', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'status_cancelled', 'label' => __( 'Status: Cancelled', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'status_refunded', 'label' => __( 'Status: Refunded', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'status_on-hold', 'label' => __( 'Status: On Hold', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
    ],
    'action_handlers'        => [
        'action_whatsapp_customer_notifications' => [
            'hook' => 'codela_canvas_action_whatsapp_customer_notifications',
        ],
        'action_whatsapp_send_order_notification_now' => [
            'hook' => 'codela_canvas_action_whatsapp_send_order_notification_now',
        ],
    ],
];
