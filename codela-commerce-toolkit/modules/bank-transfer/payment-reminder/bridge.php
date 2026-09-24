<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'requires_pro' => false,
    'module' => 'payment-reminder',
    'custom_actions' => [
        [
            'kind'             => 'payment-reminder-state',
            'type'             => 'action_payment_reminder_state',
            'label'            => __( 'Set Reminder State', 'codela-commerce-toolkit' ),
            'description'      => __( 'Skip or reactivate overdue payment reminders for the linked order.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'payment.',
            'section_i18n_key' => 'financeAction',
            'icon'             => 'wallet',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_state',
                'fallback' => __( 'Choose a reminder state', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'      => 'target_state',
                    'type'     => 'select',
                    'label'    => __( 'Reminder state', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose whether the linked order should continue receiving reminders or be skipped.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'active', 'label' => __( 'Active', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'skipped', 'label' => __( 'Skipped', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'payment-reminder-progress-reset',
            'type'             => 'action_payment_reminder_progress_reset',
            'label'            => __( 'Reset Reminder Progress', 'codela-commerce-toolkit' ),
            'description'      => __( 'Reset reminder counters and skipped state for the linked order.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'payment.',
            'section_i18n_key' => 'financeAction',
            'icon'             => 'rotate-ccw',
            'group'            => 'advanced',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'reset_mode',
                'fallback' => __( 'Reset reminder progress', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [
                [
                    'key'         => 'reset_mode',
                    'type'        => 'hidden',
                    'label'       => __( 'Reset mode', 'codela-commerce-toolkit' ),
                    'description' => __( 'This action fully resets reminder progress for the linked order.', 'codela-commerce-toolkit' ),
                    'default'     => 'full',
                ],
            ],
        ],
        [
            'kind'             => 'payment-reminder-send-now',
            'type'             => 'action_payment_reminder_send_now',
            'label'            => __( 'Send Reminder Now', 'codela-commerce-toolkit' ),
            'description'      => __( 'Immediately send the next configured payment reminder step for the linked order.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'payment.',
            'section_i18n_key' => 'financeAction',
            'icon'             => 'send',
            'requirements'     => [
                'order_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'send_mode',
                'fallback' => __( 'Send the next reminder step now', 'codela-commerce-toolkit' ),
            ],
            'fields'           => [
                [
                    'key'         => 'send_mode',
                    'type'        => 'hidden',
                    'label'       => __( 'Send mode', 'codela-commerce-toolkit' ),
                    'description' => __( 'This action immediately sends the next pending reminder step for the linked order.', 'codela-commerce-toolkit' ),
                    'default'     => 'next_pending',
                ],
            ],
        ],
    ],
    'action_handlers' => [
        'action_payment_reminder_state' => [
            'hook' => 'codela_canvas_action_payment_reminder_state',
        ],
        'action_payment_reminder_progress_reset' => [
            'hook' => 'codela_canvas_action_payment_reminder_progress_reset',
        ],
        'action_payment_reminder_send_now' => [
            'hook' => 'codela_canvas_action_payment_reminder_send_now',
        ],
    ],
];
