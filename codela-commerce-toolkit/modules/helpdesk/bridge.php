<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

return [
    'module' => 'helpdesk',
    'registered_events' => [
        [
            'key'   => 'support',
            'label' => __( 'Support', 'codela-commerce-toolkit' ),
            'icon'  => 'life-buoy',
            'events' => [
                [ 'key' => 'support.ticket_created', 'label' => __( 'Support ticket was opened', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when a customer opens a new support request. Use this for admin alerts or ticket routing.', 'codela-commerce-toolkit' ) ],
                [ 'key' => 'support.ticket_replied', 'label' => __( 'Support ticket received a reply', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when the customer or team adds a reply to a support ticket. Use filters if only customer replies should trigger actions.', 'codela-commerce-toolkit' ) ],
                [ 'key' => 'support.ticket_status_changed', 'label' => __( 'Support ticket status changed', 'codela-commerce-toolkit' ), 'description' => __( 'Runs when a support ticket moves to another status. Use this for customer updates or internal follow-up.', 'codela-commerce-toolkit' ) ],
            ],
        ],
    ],
    'internal_notifications' => [
        'support.ticket_created' => [
            'recipient'    => 'admin',
            'payload'      => [ 'ticket.id', 'ticket.subject', 'ticket.status' ],
            'availability' => [
                'type'                 => 'module_option',
                'module_slug'          => 'helpdesk',
                'option_name'          => 'codela_helpdesk_settings',
                'setting_flag_pattern' => 'notify_admin_%s',
            ],
            'actions'      => [
                [ 'label' => __( 'Support Admin Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'admin' ],
                [ 'label' => __( 'Support Admin WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'admin' ],
                [ 'label' => __( 'Support Admin SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'admin' ],
            ],
        ],
        'support.ticket_replied' => [
            'recipient'         => 'customer',
            'payload'           => [ 'ticket.id', 'ticket.subject', 'ticket.reply_excerpt' ],
            'visibility_bucket' => 'support_customer_updates',
            'availability'      => [
                'type'                 => 'module_option',
                'module_slug'          => 'helpdesk',
                'option_name'          => 'codela_helpdesk_settings',
                'setting_flag_pattern' => 'notify_customer_%s',
            ],
            'actions'           => [
                [ 'label' => __( 'Support Reply Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'customer' ],
                [ 'label' => __( 'Support Reply WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'customer' ],
                [ 'label' => __( 'Support Reply SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'customer' ],
            ],
        ],
        'support.ticket_status_changed' => [
            'recipient'         => 'customer',
            'payload'           => [ 'ticket.id', 'ticket.status_from', 'ticket.status_to' ],
            'visibility_bucket' => 'support_customer_updates',
            'availability'      => [
                'type'                 => 'module_option',
                'module_slug'          => 'helpdesk',
                'option_name'          => 'codela_helpdesk_settings',
                'setting_flag_pattern' => 'notify_customer_%s',
            ],
            'actions'           => [
                [ 'label' => __( 'Support Status Email', 'codela-commerce-toolkit' ), 'channel' => 'email', 'recipient_type' => 'customer' ],
                [ 'label' => __( 'Support Status WhatsApp', 'codela-commerce-toolkit' ), 'channel' => 'whatsapp', 'recipient_type' => 'customer' ],
                [ 'label' => __( 'Support Status SMS', 'codela-commerce-toolkit' ), 'channel' => 'sms', 'recipient_type' => 'customer' ],
            ],
        ],
    ],
    'custom_actions' => [
        [
            'kind'             => 'helpdesk-ticket-status',
            'type'             => 'action_helpdesk_ticket_status',
            'label'            => __( 'Set Ticket Status', 'codela-commerce-toolkit' ),
            'description'      => __( 'Update the support ticket to the selected status when this node runs.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'support.',
            'section_i18n_key' => 'supportAction',
            'icon'             => 'life-buoy',
            'requirements'     => [
                'ticket_payload' => true,
            ],
            'summary'          => [
                'type'     => 'label_value',
                'field'    => 'target_status',
                'fallback' => __( 'Choose a status', 'codela-commerce-toolkit' ),
                'humanize' => true,
            ],
            'fields'           => [
                [
                    'key'      => 'target_status',
                    'type'     => 'select',
                    'label'    => __( 'Ticket status', 'codela-commerce-toolkit' ),
                    'description' => __( 'Choose the support ticket status that should be applied when this step runs.', 'codela-commerce-toolkit' ),
                    'required' => true,
                    'options'  => [
                        [ 'value' => 'open', 'label' => __( 'Open', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'answered', 'label' => __( 'Answered', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'in-review', 'label' => __( 'In Review', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'approved', 'label' => __( 'Approved', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'awaiting-customer-action', 'label' => __( 'Awaiting Customer', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'resolved', 'label' => __( 'Resolved', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'rejected', 'label' => __( 'Rejected', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'closed', 'label' => __( 'Closed', 'codela-commerce-toolkit' ) ],
                    ],
                ],
            ],
        ],
        [
            'kind'             => 'helpdesk-resolution-note',
            'type'             => 'action_helpdesk_resolution_note',
            'label'            => __( 'Add Resolution Note', 'codela-commerce-toolkit' ),
            'description'      => __( 'Add a resolution note and optional outcome details to the linked support request.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'support.',
            'section_i18n_key' => 'supportAction',
            'icon'             => 'file-text',
            'requirements'     => [
                'ticket_payload' => true,
            ],
            'summary'          => [
                'type'       => 'text_excerpt',
                'field'      => 'resolution_note',
                'fallback'   => __( 'Add a resolution note', 'codela-commerce-toolkit' ),
                'max_length' => 80,
            ],
            'fields'           => [
                [
                    'key'         => 'resolution_note',
                    'type'        => 'textarea',
                    'label'       => __( 'Resolution note', 'codela-commerce-toolkit' ),
                    'description' => __( 'Write the internal or customer-visible resolution note that should be saved to the linked request.', 'codela-commerce-toolkit' ),
                    'placeholder' => __( 'The shipment records were reviewed and the issue was resolved after the exchange was approved.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'rows'        => 4,
                ],
                [
                    'key'         => 'resolution_result',
                    'type'        => 'select',
                    'label'       => __( 'Outcome', 'codela-commerce-toolkit' ),
                    'description' => __( 'Optionally mark the commercial outcome related to this resolution note.', 'codela-commerce-toolkit' ),
                    'options'     => [
                        [ 'value' => '', 'label' => __( 'None', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'refund', 'label' => __( 'Refund', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'exchange', 'label' => __( 'Exchange', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'store-credit', 'label' => __( 'Store credit', 'codela-commerce-toolkit' ) ],
                        [ 'value' => 'manual', 'label' => __( 'Manual', 'codela-commerce-toolkit' ) ],
                    ],
                ],
                [
                    'key'         => 'resolution_reference',
                    'type'        => 'text',
                    'label'       => __( 'Reference', 'codela-commerce-toolkit' ),
                    'description' => __( 'Optionally save an external refund, exchange, shipment or case reference number.', 'codela-commerce-toolkit' ),
                    'placeholder' => __( 'REF-2026-1042', 'codela-commerce-toolkit' ),
                ],
            ],
        ],        [
            'kind'             => 'helpdesk-admin-reply',
            'type'             => 'action_helpdesk_admin_reply',
            'label'            => __( 'Add Ticket Reply', 'codela-commerce-toolkit' ),
            'description'      => __( 'Add a new team reply to the linked support request and continue the support flow.', 'codela-commerce-toolkit' ),
            'event_prefix'     => 'support.',
            'section_i18n_key' => 'supportAction',
            'icon'             => 'message-square',
            'requirements'     => [
                'ticket_payload' => true,
            ],
            'summary'          => [
                'type'       => 'text_excerpt',
                'field'      => 'reply_message',
                'fallback'   => __( 'Add a support reply', 'codela-commerce-toolkit' ),
                'max_length' => 80,
            ],
            'fields'           => [
                [
                    'key'         => 'reply_message',
                    'type'        => 'textarea',
                    'label'       => __( 'Reply message', 'codela-commerce-toolkit' ),
                    'description' => __( 'Write the support team reply that will be added to the request flow when this step runs.', 'codela-commerce-toolkit' ),
                    'placeholder' => __( 'We reviewed the request and updated the shipment. Please check the new delivery details.', 'codela-commerce-toolkit' ),
                    'required'    => true,
                    'rows'        => 4,
                ],
            ],
        ],    ],
    'action_handlers' => [
        'action_helpdesk_ticket_status' => [
            'hook' => 'codela_canvas_action_helpdesk_ticket_status',
        ],
        'action_helpdesk_resolution_note' => [
            'hook' => 'codela_canvas_action_helpdesk_resolution_note',
        ],
        'action_helpdesk_admin_reply' => [
            'hook' => 'codela_canvas_action_helpdesk_admin_reply',
        ],
    ],
];
