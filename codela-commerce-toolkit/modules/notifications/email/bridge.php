<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module'                 => 'email',
    'registered_events'      => [],
    'internal_notifications' => [],
    'custom_actions'         => [
        [
            'kind'             => 'email-order-summary-now',
            'type'             => 'action_email_send_order_summary_now',
            'label'            => __( 'Send Order Summary Email Now', 'codela-commerce-toolkit' ),
            'description'      => __( 'Immediately email a deterministic order summary for the linked order to the configured admin recipient.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'notification.',
            'section_i18n_key' => 'notificationAction',
            'icon'             => 'mail-check',
            'requirements'     => [ 'order_payload' ],
            'summary'          => [
                'type'     => 'static',
                'label'    => __( 'Send immediately', 'codela-commerce-toolkit' ),
                'fallback' => __( 'Send the linked order summary to the configured admin email.', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [
                [
                    'key'         => 'send_mode',
                    'type'        => 'hidden',
                    'label'       => __( 'Send mode', 'codela-commerce-toolkit' ),
                    'description' => __( 'This action sends the linked order summary to the configured admin recipient by using the email module.', 'codela-commerce-toolkit' ),
                    'default'     => 'immediate',
                ],
            ],
        ],
    ],
    'action_handlers'        => [
        'action_email_send_order_summary_now' => [
            'hook' => 'codela_canvas_action_email_send_order_summary_now',
        ],
    ],
];
