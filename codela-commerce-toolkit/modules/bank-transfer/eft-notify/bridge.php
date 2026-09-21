<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'module' => 'eft-notify',
    'custom_actions' => [
        [
            'kind'             => 'eft-request-status',
            'type'             => 'action_eft_request_status',
            'label'            => __( 'Set EFT Request Status', 'codela-commerce-toolkit' ),
            'description'      => __( 'Update the linked EFT notification status from the automation canvas.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'eft.',
            'section_i18n_key' => 'financeAction',
            'icon'             => 'wallet',
            'requirements'     => [
                'eft_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_status',
                'fallback' => __( 'Choose an EFT request status', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'      => 'target_status',
                    'type'     => 'select',
                    'label'    => __( 'Target status', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose the EFT notification status that should be applied to the linked request.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'open', 'label' => __( 'Open', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'verified', 'label' => __( 'Verified', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'rejected', 'label' => __( 'Rejected', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
    ],
    'action_handlers' => [
        'action_eft_request_status' => [
            'hook' => 'codela_canvas_action_eft_request_status',
        ],
    ],
];
