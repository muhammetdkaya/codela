<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Admin view template variables are local to this include.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! current_user_can( 'manage_options' ) ) {
    wp_die( esc_html__( 'Unauthorized.', 'codela-commerce-toolkit' ) );
}
check_admin_referer( 'codela_webhooks_manage_view' );

$cdl_webhook_view_nonce_valid = true;
$cdl_webhook_log_filter       = $cdl_webhook_view_nonce_valid ? sanitize_key( (string) wp_unslash( $_GET['wpc_filter'] ?? 'all' ) ) : 'all';
$cdl_webhook_paged            = $cdl_webhook_view_nonce_valid ? max( 1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ) ) : 1;
$cdl_webhook_per_page = 10;

if ( ! in_array( $cdl_webhook_log_filter, [ 'all', 'success', 'filtered', 'failed' ], true ) ) {
    $cdl_webhook_log_filter = 'all';
}

$cdl_webhook_raw_logs = function_exists( 'codela_webhooks_get_logs' ) ? codela_webhooks_get_logs() : [];
$cdl_webhook_raw_logs = array_reverse( array_values( $cdl_webhook_raw_logs ) );

$cdl_webhook_canvas_state = get_option( 'codela_canvas_state', [] );
if ( is_string( $cdl_webhook_canvas_state ) && '' !== $cdl_webhook_canvas_state ) {
    $cdl_webhook_decoded_state = json_decode( $cdl_webhook_canvas_state, true );
    $cdl_webhook_canvas_state  = is_array( $cdl_webhook_decoded_state ) ? $cdl_webhook_decoded_state : [];
}
if ( ! is_array( $cdl_webhook_canvas_state ) && function_exists( 'codela_b64_unserialize' ) ) {
    $cdl_webhook_canvas_state = codela_b64_unserialize( $cdl_webhook_canvas_state );
}

$cdl_webhook_node_map = [];
foreach ( (array) ( $cdl_webhook_canvas_state['nodes'] ?? [] ) as $cdl_webhook_state_node ) {
    if ( ! is_array( $cdl_webhook_state_node ) ) {
        continue;
    }
    $cdl_webhook_state_node_id = sanitize_text_field( (string) ( $cdl_webhook_state_node['id'] ?? '' ) );
    if ( '' !== $cdl_webhook_state_node_id ) {
        $cdl_webhook_node_map[ $cdl_webhook_state_node_id ] = $cdl_webhook_state_node;
    }
}

$cdl_webhook_normalize_label = static function ( string $label ): string {
    $label = trim( wp_strip_all_tags( $label ) );
    if ( '' === $label ) {
        return '';
    }

    $map = [
        'New Order'                     => __( 'New Order', 'codela-commerce-toolkit' ),
        'Order Status Changed'          => __( 'Order Status Changed', 'codela-commerce-toolkit' ),
        'Order Completed'               => __( 'Order Completed', 'codela-commerce-toolkit' ),
        'Order Cancelled'               => __( 'Order Cancelled', 'codela-commerce-toolkit' ),
        'Order Refunded'                => __( 'Order Refunded', 'codela-commerce-toolkit' ),
        'Support Ticket Created'        => __( 'Support Ticket Created', 'codela-commerce-toolkit' ),
        'Support Ticket Replied'        => __( 'Support Ticket Replied', 'codela-commerce-toolkit' ),
        'Support Ticket Status Changed' => __( 'Support Ticket Status Changed', 'codela-commerce-toolkit' ),
        'EFT Notification Created'      => __( 'EFT Notification Created', 'codela-commerce-toolkit' ),
        'EFT Notification Approved'     => __( 'EFT Notification Approved', 'codela-commerce-toolkit' ),
        'Support Admin Email'           => __( 'Support Admin Email', 'codela-commerce-toolkit' ),
        'Cart Recovery SMS'             => __( 'Cart Recovery SMS', 'codela-commerce-toolkit' ),
        'Cart Recovery WhatsApp'        => __( 'Cart Recovery WhatsApp', 'codela-commerce-toolkit' ),
        'Cart Recovery Email'           => __( 'Cart Recovery Email', 'codela-commerce-toolkit' ),
        'Admin Order Email'             => __( 'Admin Order Email', 'codela-commerce-toolkit' ),
        'Wait Step'                     => __( 'Wait Step', 'codela-commerce-toolkit' ),
        'Webhook Delivery'              => __( 'Webhook Delivery', 'codela-commerce-toolkit' ),
        'Action Executed'               => __( 'Action Executed', 'codela-commerce-toolkit' ),
        'No Response'                   => __( 'No Response', 'codela-commerce-toolkit' ),
    ];

    return $map[ $label ] ?? $label;
};

$cdl_webhook_event_labels = [
    'order.created'                 => __( 'Order was created', 'codela-commerce-toolkit' ),
    'order.status_changed'          => __( 'Order status changed', 'codela-commerce-toolkit' ),
    'order.completed'               => __( 'Order was completed', 'codela-commerce-toolkit' ),
    'order.cancelled'               => __( 'Order was cancelled', 'codela-commerce-toolkit' ),
    'order.refunded'                => __( 'Order was refunded', 'codela-commerce-toolkit' ),
    'cart.abandoned'                => __( 'Cart became abandoned', 'codela-commerce-toolkit' ),
    'cart.recovered'                => __( 'Abandoned cart was recovered', 'codela-commerce-toolkit' ),
    'shipment.delayed'              => __( 'Delivery delay was detected', 'codela-commerce-toolkit' ),
    'delay.detected'                => __( 'Delivery delay was detected', 'codela-commerce-toolkit' ),
    'support.ticket_created'        => __( 'Support ticket was opened', 'codela-commerce-toolkit' ),
    'support.ticket_replied'        => __( 'Support ticket received a reply', 'codela-commerce-toolkit' ),
    'support.ticket_status_changed' => __( 'Support ticket status changed', 'codela-commerce-toolkit' ),
    'eft.request_created'           => __( 'Bank transfer notice was submitted', 'codela-commerce-toolkit' ),
    'eft.request_approved'          => __( 'Bank transfer notice was approved', 'codela-commerce-toolkit' ),
    'cargo.tracking_saved'          => __( 'Tracking details were saved', 'codela-commerce-toolkit' ),
];

$cdl_webhook_status_labels = [
    'success'  => __( 'Successful', 'codela-commerce-toolkit' ),
    'filtered' => __( 'Filtered', 'codela-commerce-toolkit' ),
    'failed'   => __( 'Failed', 'codela-commerce-toolkit' ),
];

$cdl_webhook_status_badges = [
    'success'  => 'cdl-badge cdl-badge-success',
    'filtered' => 'cdl-badge cdl-badge-neutral',
    'failed'   => 'cdl-badge cdl-badge-error',
];

$cdl_webhook_cart_by_minute = [];
$cdl_webhook_notify_recipient_by_minute_channel = [];
$cdl_webhook_notification_logs = class_exists( '\Codela\Modules\Notifications\Module' )
    ? \Codela\Modules\Notifications\Module::get_recent_log_rows( [ 'limit' => 250 ] )
    : [];
foreach ( $cdl_webhook_notification_logs as $cdl_webhook_notification_log ) {
    if ( ! is_array( $cdl_webhook_notification_log ) ) {
        continue;
    }

    $cdl_webhook_notify_source = (string) ( $cdl_webhook_notification_log['source'] ?? '' );
    if ( false !== strpos( strtolower( $cdl_webhook_notify_source ), 'canvas' ) ) {
        $cdl_webhook_notify_minute = mysql2date( 'Y-m-d H:i', (string) ( $cdl_webhook_notification_log['created_at'] ?? '' ) );
        $cdl_webhook_notify_channel = sanitize_key( (string) ( $cdl_webhook_notification_log['channel'] ?? '' ) );
        $cdl_webhook_notify_channel = 'mail' === $cdl_webhook_notify_channel ? 'email' : $cdl_webhook_notify_channel;
        $cdl_webhook_notify_recipient = sanitize_key( (string) ( $cdl_webhook_notification_log['recipient_type'] ?? '' ) );
        if (
            '' !== $cdl_webhook_notify_minute
            && in_array( $cdl_webhook_notify_channel, [ 'email', 'sms', 'whatsapp' ], true )
            && in_array( $cdl_webhook_notify_recipient, [ 'customer', 'admin' ], true )
        ) {
            if ( ! isset( $cdl_webhook_notify_recipient_by_minute_channel[ $cdl_webhook_notify_minute ][ $cdl_webhook_notify_channel ] ) ) {
                $cdl_webhook_notify_recipient_by_minute_channel[ $cdl_webhook_notify_minute ][ $cdl_webhook_notify_channel ] = [];
            }
            $cdl_webhook_notify_recipient_by_minute_channel[ $cdl_webhook_notify_minute ][ $cdl_webhook_notify_channel ][ $cdl_webhook_notify_recipient ] =
                (int) ( $cdl_webhook_notify_recipient_by_minute_channel[ $cdl_webhook_notify_minute ][ $cdl_webhook_notify_channel ][ $cdl_webhook_notify_recipient ] ?? 0 ) + 1;
        }
    }

    if ( ! preg_match( '/codela_recover_cart=(\d{1,})/i', (string) ( $cdl_webhook_notification_log['message'] ?? '' ) . ' ' . (string) ( $cdl_webhook_notification_log['title'] ?? '' ), $cdl_webhook_cart_match ) ) {
        continue;
    }

    $cdl_webhook_cart_minute = mysql2date( 'Y-m-d H:i', (string) ( $cdl_webhook_notification_log['created_at'] ?? '' ) );
    if ( '' !== $cdl_webhook_cart_minute && empty( $cdl_webhook_cart_by_minute[ $cdl_webhook_cart_minute ] ) ) {
        $cdl_webhook_cart_by_minute[ $cdl_webhook_cart_minute ] = absint( $cdl_webhook_cart_match[1] );
    }
}

$cdl_webhook_logs = [];
foreach ( $cdl_webhook_raw_logs as $cdl_webhook_index => $cdl_webhook_log ) {
    if ( ! is_array( $cdl_webhook_log ) ) {
        continue;
    }

    $cdl_webhook_status = sanitize_key( (string) ( $cdl_webhook_log['status'] ?? 'failed' ) );
    if ( 'error' === $cdl_webhook_status ) {
        $cdl_webhook_status = 'failed';
    }
    if ( ! in_array( $cdl_webhook_status, [ 'success', 'filtered', 'failed' ], true ) ) {
        $cdl_webhook_status = 'failed';
    }

    $cdl_webhook_log_id     = sanitize_text_field( (string) ( $cdl_webhook_log['id'] ?? $cdl_webhook_index ) );
    $cdl_webhook_event      = sanitize_text_field( (string) ( $cdl_webhook_log['event'] ?? '' ) );
    $cdl_webhook_node_id    = sanitize_text_field( (string) ( $cdl_webhook_log['node_id'] ?? '' ) );
    $cdl_webhook_sent_at    = sanitize_text_field( (string) ( $cdl_webhook_log['sent_at'] ?? '' ) );
    $cdl_webhook_http_code  = isset( $cdl_webhook_log['http_code'] ) ? absint( $cdl_webhook_log['http_code'] ) : 0;
    $cdl_webhook_order_id   = isset( $cdl_webhook_log['order_id'] ) ? absint( $cdl_webhook_log['order_id'] ) : 0;
    $cdl_webhook_order_no   = sanitize_text_field( (string) ( $cdl_webhook_log['order_number'] ?? '' ) );
    $cdl_webhook_cart_id    = isset( $cdl_webhook_log['cart_id'] ) ? absint( $cdl_webhook_log['cart_id'] ) : 0;
    $cdl_webhook_response   = sanitize_textarea_field( (string) ( $cdl_webhook_log['response_excerpt'] ?? '' ) );
    $cdl_webhook_url        = esc_url_raw( (string) ( $cdl_webhook_log['url'] ?? '' ) );
    $cdl_webhook_trigger    = (string) ( $cdl_webhook_event_labels[ $cdl_webhook_event ] ?? ( $cdl_webhook_event ?: __( 'Webhook Event', 'codela-commerce-toolkit' ) ) );
    $cdl_webhook_trigger    = $cdl_webhook_normalize_label( $cdl_webhook_trigger );
    $cdl_webhook_time_label = $cdl_webhook_sent_at;
    $cdl_webhook_node       = $cdl_webhook_node_map[ $cdl_webhook_node_id ] ?? [];
    $cdl_webhook_node_type  = sanitize_key( (string) ( $cdl_webhook_node['type'] ?? '' ) );
    $cdl_webhook_channel    = sanitize_key( (string) ( $cdl_webhook_log['channel'] ?? ( $cdl_webhook_node['channel'] ?? '' ) ) );
    $cdl_webhook_action     = $cdl_webhook_normalize_label( sanitize_text_field( (string) ( $cdl_webhook_node['label'] ?? '' ) ) );

    if ( '' === $cdl_webhook_action ) {
        if ( 'wait' === $cdl_webhook_channel ) {
            $cdl_webhook_action = __( 'Wait Step', 'codela-commerce-toolkit' );
        } elseif ( in_array( $cdl_webhook_channel, [ 'email', 'sms', 'whatsapp' ], true ) ) {
            $cdl_webhook_action = sprintf(
                __( '%s notification', 'codela-commerce-toolkit' ),
                [ 'email' => __( 'Email', 'codela-commerce-toolkit' ), 'sms' => 'SMS', 'whatsapp' => 'WhatsApp' ][ $cdl_webhook_channel ]
            );
        } elseif ( 'action_external' === $cdl_webhook_node_type || '' !== $cdl_webhook_url ) {
            $cdl_webhook_action = __( 'Webhook Delivery', 'codela-commerce-toolkit' );
        } else {
            $cdl_webhook_action = __( 'Action Executed', 'codela-commerce-toolkit' );
        }
    }

    $cdl_webhook_recipient = '';
    foreach ( [ 'recipient_type', 'recipient' ] as $cdl_webhook_recipient_key ) {
        $cdl_webhook_recipient_candidate = sanitize_key( (string) ( $cdl_webhook_log[ $cdl_webhook_recipient_key ] ?? '' ) );
        if ( in_array( $cdl_webhook_recipient_candidate, [ 'customer', 'admin' ], true ) ) {
            $cdl_webhook_recipient = $cdl_webhook_recipient_candidate;
            break;
        }
    }
    if ( '' === $cdl_webhook_recipient ) {
        $cdl_webhook_recipient_minute = '';
        if ( '' !== $cdl_webhook_sent_at ) {
            $cdl_webhook_recipient_ts = strtotime( $cdl_webhook_sent_at );
            $cdl_webhook_recipient_minute = $cdl_webhook_recipient_ts ? date_i18n( 'Y-m-d H:i', $cdl_webhook_recipient_ts ) : substr( $cdl_webhook_sent_at, 0, 16 );
        }
        $cdl_webhook_recipient_candidates = (array) ( $cdl_webhook_notify_recipient_by_minute_channel[ $cdl_webhook_recipient_minute ][ $cdl_webhook_channel ] ?? [] );
        arsort( $cdl_webhook_recipient_candidates );
        $cdl_webhook_recipient_candidate = key( $cdl_webhook_recipient_candidates );
        if ( in_array( $cdl_webhook_recipient_candidate, [ 'customer', 'admin' ], true ) ) {
            $cdl_webhook_recipient = (string) $cdl_webhook_recipient_candidate;
        }
    }
    if ( '' === $cdl_webhook_recipient ) {
        foreach ( [ 'recipient_type', 'recipient' ] as $cdl_webhook_recipient_key ) {
            $cdl_webhook_recipient_candidate = sanitize_key( (string) ( $cdl_webhook_node[ $cdl_webhook_recipient_key ] ?? '' ) );
            if ( in_array( $cdl_webhook_recipient_candidate, [ 'customer', 'admin' ], true ) ) {
                $cdl_webhook_recipient = $cdl_webhook_recipient_candidate;
                break;
            }
        }
    }
    if ( '' === $cdl_webhook_recipient && in_array( $cdl_webhook_channel, [ 'whatsapp', 'sms', 'email' ], true ) ) {
        $label_check = strtolower( $cdl_webhook_action ) . ' ' . strtolower( (string) ( $cdl_webhook_node['label'] ?? '' ) );
        if ( false !== strpos( $label_check, 'admin' )
             || false !== strpos( $label_check, 'yonetici' ) ) {
            $cdl_webhook_recipient = 'admin';
        } else {
            $cdl_webhook_recipient = 'customer';
        }
    }

    if ( $cdl_webhook_sent_at !== '' ) {
        $cdl_webhook_timestamp = strtotime( $cdl_webhook_sent_at );
        if ( $cdl_webhook_timestamp ) {
            $cdl_webhook_time_label = date_i18n( 'd.m.Y H:i', $cdl_webhook_timestamp );
            if ( $cdl_webhook_cart_id <= 0 && in_array( $cdl_webhook_event, [ 'cart.abandoned', 'cart.recovered' ], true ) ) {
                $cdl_webhook_cart_key = date_i18n( 'Y-m-d H:i', $cdl_webhook_timestamp );
                $cdl_webhook_cart_id  = absint( $cdl_webhook_cart_by_minute[ $cdl_webhook_cart_key ] ?? 0 );
            }
        }
    }

    $cdl_webhook_customer_label = '';
    if ( $cdl_webhook_order_id > 0 && function_exists( 'wc_get_order' ) ) {
        $cdl_webhook_order = wc_get_order( $cdl_webhook_order_id );
        if ( $cdl_webhook_order instanceof WC_Order ) {
            $cdl_webhook_customer = $cdl_webhook_order->get_user();
            if ( $cdl_webhook_customer instanceof WP_User ) {
                $cdl_webhook_customer_label = trim( (string) ( $cdl_webhook_customer->display_name ?: $cdl_webhook_customer->user_login ) );
            }
            if ( '' === $cdl_webhook_customer_label ) {
                $cdl_webhook_customer_label = trim( (string) $cdl_webhook_order->get_formatted_billing_full_name() );
            }
            if ( '' === $cdl_webhook_customer_label ) {
                $cdl_webhook_customer_label = trim( (string) $cdl_webhook_order->get_billing_email() );
            }
        }
    }

    $cdl_webhook_response_label = $cdl_webhook_http_code ? sprintf( __( 'Response: HTTP %d', 'codela-commerce-toolkit' ), $cdl_webhook_http_code ) : __( 'No Response', 'codela-commerce-toolkit' );
    $cdl_webhook_response_class = 'failed' === $cdl_webhook_status ? 'cdl-badge cdl-badge-error' : 'cdl-badge cdl-badge-success';

    if ( 'filtered' === $cdl_webhook_status ) {
        if ( 'email' === $cdl_webhook_channel && in_array( $cdl_webhook_event, [ 'order.created', 'order.status_changed', 'order.completed', 'order.cancelled', 'order.refunded' ], true ) ) {
            $cdl_webhook_response_label = __( 'Handled by WooCommerce', 'codela-commerce-toolkit' );
        } elseif ( in_array( $cdl_webhook_channel, [ 'email', 'sms', 'whatsapp' ], true ) ) {
            $cdl_webhook_response_label = __( 'Handled by Notification Center', 'codela-commerce-toolkit' );
        } else {
            $cdl_webhook_response_label = $cdl_webhook_http_code ? $cdl_webhook_response_label : __( 'Canvas skipped', 'codela-commerce-toolkit' );
        }
        $cdl_webhook_response_class = 'cdl-badge cdl-badge-neutral';
    }

    $cdl_webhook_steps = [
        [
            'label' => $cdl_webhook_trigger,
            'class' => 'cdl-badge cdl-badge-success',
        ],
        [
            'label' => $cdl_webhook_action,
            'class' => 'filtered' === $cdl_webhook_status ? 'cdl-badge cdl-badge-neutral' : 'cdl-badge cdl-badge-success',
        ],
        [
            'label' => $cdl_webhook_response_label,
            'class' => $cdl_webhook_response_class,
        ],
    ];

    $cdl_webhook_logs[] = [
        'id'           => $cdl_webhook_log_id,
        'type'         => $cdl_webhook_status,
        'trigger'      => $cdl_webhook_trigger,
        'event'        => $cdl_webhook_event,
        'node_id'      => $cdl_webhook_node_id,
        'action'       => $cdl_webhook_action,
        'url'          => $cdl_webhook_url,
        'time'         => $cdl_webhook_time_label,
        'order_label'  => $cdl_webhook_order_id > 0 ? sprintf(
            /* translators: %s: order number */
            __( 'Order #%s', 'codela-commerce-toolkit' ),
            $cdl_webhook_order_no !== '' ? $cdl_webhook_order_no : (string) $cdl_webhook_order_id
        ) : ( $cdl_webhook_cart_id > 0 ? sprintf(
            /* translators: %s: cart record id */
            __( 'Cart #%s', 'codela-commerce-toolkit' ),
            (string) $cdl_webhook_cart_id
        ) : '' ),
        'customer_label' => $cdl_webhook_customer_label,
        'http_code'    => $cdl_webhook_http_code,
        'response'     => $cdl_webhook_response,
        'status_text'  => (string) $cdl_webhook_status_labels[ $cdl_webhook_status ],
        'status_badge' => (string) $cdl_webhook_status_badges[ $cdl_webhook_status ],
        'steps'        => $cdl_webhook_steps,
        'channel'      => $cdl_webhook_channel,
        'node_type'    => $cdl_webhook_node_type,
        'recipient'    => $cdl_webhook_recipient,
    ];
}

$cdl_webhook_total_count    = count( $cdl_webhook_logs );
$cdl_webhook_success_count  = count( array_filter( $cdl_webhook_logs, static fn( $log ) => 'success' === (string) ( $log['type'] ?? '' ) ) );
$cdl_webhook_filtered_count = count( array_filter( $cdl_webhook_logs, static fn( $log ) => 'filtered' === (string) ( $log['type'] ?? '' ) ) );
$cdl_webhook_failed_count   = count( array_filter( $cdl_webhook_logs, static fn( $log ) => 'failed' === (string) ( $log['type'] ?? '' ) ) );

$cdl_webhook_grouped_logs = [];
foreach ( $cdl_webhook_logs as $cdl_webhook_log ) {
    $cdl_webhook_group_key = implode(
        '|',
        [
            (string) ( $cdl_webhook_log['event'] ?? '' ),
            (string) ( $cdl_webhook_log['order_label'] ?? '' ),
            (string) ( $cdl_webhook_log['trigger'] ?? '' ),
            (string) ( $cdl_webhook_log['time'] ?? '' ),
        ]
    );

    if ( ! isset( $cdl_webhook_grouped_logs[ $cdl_webhook_group_key ] ) ) {
        $cdl_webhook_grouped_logs[ $cdl_webhook_group_key ] = $cdl_webhook_log;
        $cdl_webhook_grouped_logs[ $cdl_webhook_group_key ]['logs']           = [];
        $cdl_webhook_grouped_logs[ $cdl_webhook_group_key ]['success_count']  = 0;
        $cdl_webhook_grouped_logs[ $cdl_webhook_group_key ]['filtered_count'] = 0;
        $cdl_webhook_grouped_logs[ $cdl_webhook_group_key ]['failed_count']   = 0;
    }

    $cdl_webhook_grouped_logs[ $cdl_webhook_group_key ]['logs'][] = $cdl_webhook_log;
    if ( 'success' === (string) ( $cdl_webhook_log['type'] ?? '' ) ) {
        $cdl_webhook_grouped_logs[ $cdl_webhook_group_key ]['success_count']++;
    } elseif ( 'filtered' === (string) ( $cdl_webhook_log['type'] ?? '' ) ) {
        $cdl_webhook_grouped_logs[ $cdl_webhook_group_key ]['filtered_count']++;
    } else {
        $cdl_webhook_grouped_logs[ $cdl_webhook_group_key ]['failed_count']++;
    }
}

foreach ( $cdl_webhook_grouped_logs as &$cdl_webhook_group ) {
    $cdl_webhook_unique_logs = [];
    $cdl_webhook_seen_logs   = [];
    foreach ( (array) ( $cdl_webhook_group['logs'] ?? [] ) as $cdl_webhook_group_log ) {
        $cdl_webhook_detail_key = implode(
            '|',
            [
                (string) ( $cdl_webhook_group_log['node_id'] ?? '' ),
                (string) ( $cdl_webhook_group_log['action'] ?? '' ),
                (string) ( $cdl_webhook_group_log['channel'] ?? '' ),
                (string) ( $cdl_webhook_group_log['recipient'] ?? '' ),
                (string) ( $cdl_webhook_group_log['type'] ?? '' ),
                (string) ( $cdl_webhook_group_log['time'] ?? '' ),
            ]
        );
        if ( isset( $cdl_webhook_seen_logs[ $cdl_webhook_detail_key ] ) ) {
            continue;
        }
        $cdl_webhook_seen_logs[ $cdl_webhook_detail_key ] = true;
        $cdl_webhook_unique_logs[] = $cdl_webhook_group_log;
    }

    $cdl_webhook_group['logs']           = $cdl_webhook_unique_logs;
    $cdl_webhook_group['success_count']  = count( array_filter( $cdl_webhook_unique_logs, static fn( $log ) => 'success' === (string) ( $log['type'] ?? '' ) ) );
    $cdl_webhook_group['filtered_count'] = count( array_filter( $cdl_webhook_unique_logs, static fn( $log ) => 'filtered' === (string) ( $log['type'] ?? '' ) ) );
    $cdl_webhook_group['failed_count']   = count( array_filter( $cdl_webhook_unique_logs, static fn( $log ) => 'failed' === (string) ( $log['type'] ?? '' ) ) );

    $cdl_webhook_group_total = count( $cdl_webhook_unique_logs );
    $cdl_webhook_group['group_total'] = $cdl_webhook_group_total;
    if ( 0 === (int) $cdl_webhook_group['failed_count'] && 0 === (int) $cdl_webhook_group['filtered_count'] ) {
        $cdl_webhook_group['type']         = 'success';
        $cdl_webhook_group['status_text']  = (string) $cdl_webhook_status_labels['success'];
        $cdl_webhook_group['status_badge'] = (string) $cdl_webhook_status_badges['success'];
    } elseif ( $cdl_webhook_group_total === (int) $cdl_webhook_group['filtered_count'] ) {
        $cdl_webhook_group['type']         = 'filtered';
        $cdl_webhook_group['status_text']  = (string) $cdl_webhook_status_labels['filtered'];
        $cdl_webhook_group['status_badge'] = (string) $cdl_webhook_status_badges['filtered'];
    } elseif ( $cdl_webhook_group_total === (int) $cdl_webhook_group['failed_count'] ) {
        $cdl_webhook_group['type']         = 'failed';
        $cdl_webhook_group['status_text']  = (string) $cdl_webhook_status_labels['failed'];
        $cdl_webhook_group['status_badge'] = (string) $cdl_webhook_status_badges['failed'];
    } else {
        $cdl_webhook_group['type']         = (int) $cdl_webhook_group['failed_count'] > 0 ? 'failed' : 'filtered';
        $cdl_webhook_group['status_text']  = sprintf(
            /* translators: 1: successful delivery count, 2: total delivery count. */
            __( '%1$d/%2$d successful', 'codela-commerce-toolkit' ),
            (int) $cdl_webhook_group['success_count'],
            $cdl_webhook_group_total
        );
        $cdl_webhook_group['status_badge'] = (int) $cdl_webhook_group['failed_count'] > 0 ? 'cdl-badge cdl-badge-error' : 'cdl-badge cdl-badge-warning';
    }

    if ( $cdl_webhook_group_total > 1 ) {
        $cdl_webhook_group['channel']   = 'multiple';
        $cdl_webhook_group['node_type'] = 'action_group';
        $cdl_webhook_group['action'] = sprintf(
            /* translators: %d: action count. */
            __( '%d actions', 'codela-commerce-toolkit' ),
            $cdl_webhook_group_total
        );
        $cdl_webhook_group['steps'][1]['label'] = $cdl_webhook_group['action'];
        $cdl_webhook_group['steps'][2]['label'] = $cdl_webhook_group['status_text'];
    }
}
unset( $cdl_webhook_group );
$cdl_webhook_logs = array_values( $cdl_webhook_grouped_logs );

if ( 'all' !== $cdl_webhook_log_filter ) {
    $cdl_webhook_logs = array_values(
        array_filter(
            $cdl_webhook_logs,
            static fn( $log ) => (string) ( $log['type'] ?? '' ) === $cdl_webhook_log_filter
        )
    );
}

$cdl_webhook_filtered_total = count( $cdl_webhook_logs );
$cdl_webhook_page_count     = $cdl_webhook_filtered_total > 0 ? (int) ceil( $cdl_webhook_filtered_total / $cdl_webhook_per_page ) : 1;
$cdl_webhook_paged          = min( $cdl_webhook_paged, $cdl_webhook_page_count );
$cdl_webhook_offset         = ( $cdl_webhook_paged - 1 ) * $cdl_webhook_per_page;
$cdl_webhook_logs           = array_slice( $cdl_webhook_logs, $cdl_webhook_offset, $cdl_webhook_per_page );

$cdl_webhook_filter_base_url = add_query_arg(
    [
    'page' => sanitize_key( wp_unslash( $_GET['page'] ?? 'codela-commerce-toolkit' ) ),
    'view' => sanitize_key( wp_unslash( $_GET['view'] ?? 'brain' ) ),
    'tab'  => sanitize_key( wp_unslash( $_GET['tab'] ?? 'webhooks' ) ),
    '_wpnonce' => wp_create_nonce( 'codela_webhooks_manage_view' ),
    ],
    admin_url( 'admin.php' )
);
?>
<?php codela_enqueue_inline_style( 'codela-inline-style-9bed6dfd16', codela_capture_output( static function() { ?>.cdl-wf-row{display:inline-flex;align-items:center;gap:6px;width:max-content;max-width:100%;vertical-align:middle;overflow-x:auto;overflow-y:hidden;padding-bottom:2px;}
.cdl-wf-node{display:flex;align-items:center;gap:6px;flex:0 0 168px;width:168px;min-width:0;padding:5px 10px 5px 6px;border-radius:8px;font-size:12px;font-weight:500;border:1px solid rgba(0,0,0,.08);background:#fff;}
.cdl-wf-node__icon{width:22px;height:22px;border-radius:6px;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.cdl-wf-node__body{display:flex;flex-direction:column;gap:2px;min-width:0;}
.cdl-wf-node__label{display:block;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:12px;font-weight:500;line-height:1.3;color:var(--cdl-color-dark);}
.cdl-webhook-recipient-row td{padding-top:0!important;border-top:0!important;}
.cdl-wf-recipient-line{display:flex;align-items:center;gap:8px;margin-top:-4px;font-size:11px;font-weight:600;color:var(--cdl-color-mid);line-height:1.45;}
	.cdl-wf-recipient-label{font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--cdl-color-mid);opacity:.72;}
	.cdl-wf-recipient-pill{display:inline-flex;align-items:center;gap:6px;max-width:100%;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}.cdl-wf-node--trigger{border-color:rgba(99,102,241,.2);}
.cdl-wf-recipient-pill svg{width:10px;height:10px;flex:0 0 10px;display:block;}
.cdl-wf-recipient-text{min-width:0;overflow:hidden;text-overflow:ellipsis;}
.cdl-wf-node--trigger .cdl-wf-node__icon{background:rgba(99,102,241,.1);color:#6366f1;}
.cdl-wf-node--whatsapp .cdl-wf-node__icon{background:rgba(37,211,102,.1);color:#128c4e;}
.cdl-wf-node--sms .cdl-wf-node__icon{background:rgba(59,130,246,.1);color:#2563eb;}
.cdl-wf-node--email .cdl-wf-node__icon{background:rgba(245,158,11,.1);color:#d97706;}
.cdl-wf-node--external .cdl-wf-node__icon{background:rgba(139,92,246,.1);color:#7c3aed;}
.cdl-wf-node--wait .cdl-wf-node__icon,.cdl-wf-node--action .cdl-wf-node__icon{background:rgba(0,0,0,.06);color:var(--cdl-color-mid);}
.cdl-wf-node--result-success{border-color:rgba(52,199,89,.25);}
.cdl-wf-node--result-success .cdl-wf-node__icon{background:rgba(52,199,89,.12);color:#16a34a;}
.cdl-wf-node--result-success .cdl-wf-node__label{color:#16a34a;}
.cdl-wf-node--result-filtered{border-color:rgba(0,0,0,.1);}
.cdl-wf-node--result-filtered .cdl-wf-node__icon{background:rgba(0,0,0,.05);color:var(--cdl-color-mid);}
.cdl-wf-node--result-filtered .cdl-wf-node__label{color:var(--cdl-color-mid);}
.cdl-wf-node--result-failed{border-color:rgba(255,59,48,.25);}
.cdl-wf-node--result-failed .cdl-wf-node__icon{background:rgba(255,59,48,.1);color:#dc2626;}
.cdl-wf-node--result-failed .cdl-wf-node__label{color:#dc2626;}
.cdl-wf-recipient-pill--customer{background:rgba(59,130,246,.1);color:#2563eb;}
.cdl-wf-recipient-pill--admin{background:rgba(234,88,12,.1);color:#c2410c;}
.cdl-wf-arrow{color:var(--cdl-color-mid);opacity:.4;font-size:16px;flex-shrink:0;line-height:1;}
.cdl-log-meta{display:flex;align-items:center;gap:5px;flex-wrap:wrap;}
.cdl-log-time{font-size:12px;color:var(--cdl-color-mid);white-space:nowrap;}
.cdl-log-sep{color:var(--cdl-color-mid);opacity:.35;font-size:11px;}
.cdl-log-order-pill{font-size:11px;font-weight:700;color:var(--cdl-color-dark);background:rgba(0,0,0,.05);border-radius:5px;padding:2px 7px;white-space:nowrap;}
.cdl-log-record{display:flex;flex-direction:column;gap:3px;min-width:0;}
.cdl-log-record__main{font-size:12px;font-weight:800;color:var(--cdl-color-dark);line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.cdl-log-record__sub{font-size:10px;font-weight:700;color:var(--cdl-color-mid);line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;text-transform:uppercase;letter-spacing:.035em;}
.cdl-notify-cell{min-width:180px;max-width:240px}
.cdl-notify-cell__icons{display:flex;align-items:center;gap:6px;margin-bottom:6px}
.cdl-notify-cell__icon{width:22px;height:22px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#fff;flex-shrink:0}
.cdl-notify-cell__icon svg{width:13px;height:13px}
.cdl-notify-cell__icon--email{background:#0071e3}
.cdl-notify-cell__icon--whatsapp{background:#25d366}
.cdl-notify-cell__icon--sms{background:#8b5cf6}
.cdl-notify-cell__icon--action{background:#64748b}
.cdl-notify-cell__bar{display:flex;gap:2px;height:6px;border-radius:999px;overflow:hidden;background:rgba(15,23,42,.06)}
.cdl-notify-cell__seg{flex:1;height:100%;border-radius:2px}
.cdl-notify-cell__seg--ok{background:#22c55e}
.cdl-notify-cell__seg--fail{background:#ef4444}
.cdl-notify-cell__seg--pending{background:rgba(15,23,42,.18)}
.cdl-notify-cell__seg--skipped{background:#94a3b8}
.cdl-notify-cell__count{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;padding:3px 10px;border-radius:20px;white-space:nowrap}
.cdl-notify-cell__count--ok{background:rgba(34,197,94,.12);color:#16a34a}
.cdl-notify-cell__count--mixed{background:rgba(245,158,11,.14);color:#b45309}
.cdl-notify-cell__count--mixed-danger{background:rgba(239,68,68,.12);color:#dc2626}
.cdl-notify-cell__count--fail{background:rgba(239,68,68,.12);color:#dc2626}
.cdl-notify-cell__count--filtered{background:rgba(100,116,139,.12);color:#64748b}
.cdl-notify-detail-block{padding:12px 14px;border-radius:10px;background:rgba(15,23,42,.03);margin-bottom:10px;border:1px solid rgba(15,23,42,.06)}
.cdl-notify-detail-block:last-child{margin-bottom:0}
.cdl-notify-detail-block__head{display:flex;align-items:center;gap:10px;margin-bottom:8px}
.cdl-notify-detail-block__head .cdl-notify-cell__icon{width:26px;height:26px}
.cdl-notify-detail-block__head .cdl-notify-cell__icon svg{width:15px;height:15px}
.cdl-notify-detail-block__channel{font-weight:700;color:var(--cdl-color-dark);font-size:13px;flex:1;min-width:0}
.cdl-notify-detail-block__recipient{font-size:11px;font-weight:700;padding:2px 8px;border-radius:20px;white-space:nowrap}
.cdl-notify-detail-block__recipient--customer{background:rgba(59,130,246,.12);color:#2563eb}
.cdl-notify-detail-block__recipient--admin{background:rgba(234,88,12,.12);color:#c2410c}
.cdl-notify-detail-block__recipient--system{background:rgba(100,116,139,.12);color:#64748b}
.cdl-notify-detail-block__time{font-size:11px;color:var(--cdl-color-mid)}
.cdl-notify-detail-block__msg{font-size:12.5px;color:var(--cdl-color-dark);line-height:1.5;white-space:pre-wrap;word-break:break-word;background:#fff;padding:10px 12px;border-radius:6px;border:1px solid rgba(15,23,42,.07);overflow:visible}
.cdl-notify-detail-block__subject{font-size:12px;color:var(--cdl-color-mid);margin-bottom:4px}
.cdl-notify-detail-block__subject strong{color:var(--cdl-color-dark)}
body.codela-dark .cdl-notify-cell__bar{background:rgba(255,255,255,.08)}
body.codela-dark .cdl-notify-detail-block{background:rgba(255,255,255,.04);border-color:rgba(255,255,255,.06)}
body.codela-dark .cdl-notify-detail-block__msg{background:rgba(0,0,0,.2);border-color:rgba(255,255,255,.06)}<?php } )  ); ?>
<div class="codela-wrap">
    <div class="cdl-kpi-grid-4" id="cdl-webhook-kpi" data-initial-webhook-filter="<?php echo esc_attr( $cdl_webhook_log_filter ); ?>">
        <div class="cdl-kpi-card" data-webhook-filter="all">
            <div class="cdl-kpi-icon" style="background:rgba(0,0,0,0.05); color:var(--cdl-color-dark);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
            </div>
            <div class="cdl-kpi-info">
                <span class="cdl-kpi-val"><?php echo esc_html( (string) $cdl_webhook_total_count ); ?></span>
                <span class="cdl-kpi-lbl"><?php esc_html_e( 'Total Logs', 'codela-commerce-toolkit' ); ?></span>
            </div>
        </div>

        <div class="cdl-kpi-card" data-webhook-filter="success">
            <div class="cdl-kpi-icon" style="background:rgba(52,199,89,0.1); color:var(--cdl-green);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
            </div>
            <div class="cdl-kpi-info">
                <span class="cdl-kpi-val" style="color:var(--cdl-green);"><?php echo esc_html( (string) $cdl_webhook_success_count ); ?></span>
                <span class="cdl-kpi-lbl"><?php esc_html_e( 'Successful', 'codela-commerce-toolkit' ); ?></span>
            </div>
        </div>

        <div class="cdl-kpi-card" data-webhook-filter="filtered">
            <div class="cdl-kpi-icon" style="background:rgba(0,0,0,0.05); color:var(--cdl-color-mid);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 3H2l8 9.46V19l4 2v-8.54L22 3z"/></svg>
            </div>
            <div class="cdl-kpi-info">
                <span class="cdl-kpi-val"><?php echo esc_html( (string) $cdl_webhook_filtered_count ); ?></span>
                <span class="cdl-kpi-lbl"><?php esc_html_e( 'Filtered', 'codela-commerce-toolkit' ); ?></span>
            </div>
        </div>

        <div class="cdl-kpi-card" data-webhook-filter="failed">
            <div class="cdl-kpi-icon" style="background:rgba(255,59,48,0.08); color:var(--cdl-red);">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            </div>
            <div class="cdl-kpi-info">
                <span class="cdl-kpi-val" style="color:var(--cdl-red);"><?php echo esc_html( (string) $cdl_webhook_failed_count ); ?></span>
                <span class="cdl-kpi-lbl"><?php esc_html_e( 'Failed', 'codela-commerce-toolkit' ); ?></span>
            </div>
        </div>
    </div>
<div style="display:flex; align-items:center; justify-content:flex-end; margin-bottom:16px;">
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-codela-confirm="<?php esc_attr_e( 'All history will be deleted. Do you want to continue?', 'codela-commerce-toolkit' ); ?>" style="display:inline;">
            <?php wp_nonce_field( 'codela_webhook_log_action' ); ?>
            <input type="hidden" name="action" value="codela_webhook_log_clear_all">
            <button type="submit" style="font-size:12px; font-weight:600; padding:5px 12px; border-radius:6px; background:transparent; border:1px solid var(--cdl-border-soft,#e5e7eb); color:var(--cdl-color-mid); cursor:pointer;">
                <?php esc_html_e( 'Clear All', 'codela-commerce-toolkit' ); ?>
            </button>
        </form>
    </div>

    <div class="cdl-table-wrap">
        <div class="cdl-log-table-scroll">
            <table class="cdl-manage-table cdl-log-table">
                <thead>
                    <tr>
                        <th style="width:14%;"><?php esc_html_e( 'Record', 'codela-commerce-toolkit' ); ?></th>
                        <th style="width:14%;"><?php esc_html_e( 'Recipient', 'codela-commerce-toolkit' ); ?></th>
                        <th style="width:32%;"><?php esc_html_e( 'Channels', 'codela-commerce-toolkit' ); ?></th>
                        <th style="width:14%; text-align:center;"><?php esc_html_e( 'Status', 'codela-commerce-toolkit' ); ?></th>
                        <th style="width:14%;"><?php esc_html_e( 'Time', 'codela-commerce-toolkit' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $cdl_webhook_logs ) ) : ?>
                        <tr>
                            <td colspan="5" style="padding:60px 20px; text-align:center;">
                                <div style="font-size:15px; font-weight:600; color:var(--cdl-color-dark); margin-bottom:4px;"><?php esc_html_e( 'No webhook logs found', 'codela-commerce-toolkit' ); ?></div>
                                <div style="font-size:13px; color:var(--cdl-color-mid);"><?php esc_html_e( 'No deliveries have been recorded yet or no records match the active filters.', 'codela-commerce-toolkit' ); ?></div>
                            </td>
                        </tr>
                    <?php else : ?>
                        <?php foreach ( $cdl_webhook_logs as $cdl_webhook_row_index => $cdl_webhook_log ) : ?>
                            <?php
                            $cdl_webhook_modal_id = 'cdl-webhook-log-modal-' . absint( $cdl_webhook_row_index );
                            $cdl_webhook_group_logs = is_array( $cdl_webhook_log['logs'] ?? null ) ? $cdl_webhook_log['logs'] : [ $cdl_webhook_log ];
                            $cdl_webhook_recipient_items = [];
                            foreach ( $cdl_webhook_group_logs as $cdl_webhook_group_log ) {
                                $cdl_webhook_group_recipient = (string) ( $cdl_webhook_group_log['recipient'] ?? '' );
                                if ( ! in_array( $cdl_webhook_group_recipient, [ 'customer', 'admin' ], true ) ) {
                                    continue;
                                }
                                $cdl_webhook_recipient_items[ $cdl_webhook_group_recipient ] = [
                                    'class' => 'admin' === $cdl_webhook_group_recipient ? 'cdl-wf-recipient-pill--admin' : 'cdl-wf-recipient-pill--customer',
                                    'icon'  => 'admin' === $cdl_webhook_group_recipient
                                        ? '<svg width="10" height="10" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 1 2 4v4c0 3.3 2.5 6.4 6 7.4C11.5 14.4 14 11.3 14 8V4L8 1z"/></svg>'
                                        : '<svg width="10" height="10" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm6 7a6 6 0 1 0-12 0h12z"/></svg>',
                                    'label' => 'admin' === $cdl_webhook_group_recipient ? __( 'Admin', 'codela-commerce-toolkit' ) : __( 'Customer', 'codela-commerce-toolkit' ),
                                ];
                            }
                            $cdl_webhook_recipient_items = array_replace(
                                array_intersect_key( $cdl_webhook_recipient_items, [ 'customer' => true ] ),
                                array_intersect_key( $cdl_webhook_recipient_items, [ 'admin' => true ] )
                            );
                            ?>
                            <tr class="cdl-order-row cdl-webhook-detail-trigger" data-modal="<?php echo esc_attr( $cdl_webhook_modal_id ); ?>" style="cursor:pointer;">
                                <td>
                                    <div class="cdl-log-record">
                                        <span class="cdl-log-record__main"><?php echo esc_html( ! empty( $cdl_webhook_log['order_label'] ) ? (string) $cdl_webhook_log['order_label'] : (string) $cdl_webhook_log['trigger'] ); ?></span>
                                        <span class="cdl-log-record__sub"><?php echo esc_html( ! empty( $cdl_webhook_log['order_label'] ) ? (string) $cdl_webhook_log['trigger'] : __( 'Webhook Event', 'codela-commerce-toolkit' ) ); ?></span>
                                    </div>
                                </td>
                                <td>
                                    <?php if ( $cdl_webhook_recipient_items ) : ?>
                                        <div style="display:flex; flex-wrap:wrap; gap:5px;">
                                            <?php foreach ( $cdl_webhook_recipient_items as $cdl_webhook_recipient_item ) : ?>
                                                <span class="cdl-wf-recipient-pill <?php echo esc_attr( $cdl_webhook_recipient_item['class'] ); ?>"><?php echo wp_kses( (string) $cdl_webhook_recipient_item['icon'], codela_get_svg_kses_allowed() ); ?><span class="cdl-wf-recipient-text"><?php echo esc_html( $cdl_webhook_recipient_item['label'] ); ?></span></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else : ?>
                                        <span style="color:var(--cdl-color-mid);">&mdash;</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $cdl_webhook_channel_svg = [
                                        'whatsapp' => function_exists( 'codela_get_icon_svg' ) ? codela_get_icon_svg( 'whatsapp' ) : '',
                                        'sms'      => function_exists( 'codela_get_icon_svg' ) ? codela_get_icon_svg( 'sms' ) : '',
                                        'email'    => function_exists( 'codela_get_icon_svg' ) ? codela_get_icon_svg( 'mail' ) : '',
                                        'action'   => function_exists( 'codela_get_icon_svg' ) ? codela_get_icon_svg( 'zap' ) : '',
                                    ];
                                    $cdl_webhook_channel_label = [
                                        'whatsapp' => 'WhatsApp',
                                        'sms'      => 'SMS',
                                        'email'    => __( 'Email', 'codela-commerce-toolkit' ),
                                        'mail'     => __( 'Email', 'codela-commerce-toolkit' ),
                                        'action'   => __( 'Action', 'codela-commerce-toolkit' ),
                                    ];
                                    $cdl_webhook_group_total = max( 1, count( $cdl_webhook_group_logs ) );
                                    if ( $cdl_webhook_group_total === (int) ( $cdl_webhook_log['success_count'] ?? 0 ) ) {
                                        $cdl_webhook_count_class = 'cdl-notify-cell__count--ok';
                                        $cdl_webhook_count_label = __( 'Successful', 'codela-commerce-toolkit' );
                                    } elseif ( $cdl_webhook_group_total === (int) ( $cdl_webhook_log['failed_count'] ?? 0 ) ) {
                                        $cdl_webhook_count_class = 'cdl-notify-cell__count--fail';
                                        $cdl_webhook_count_label = __( 'Failed', 'codela-commerce-toolkit' );
                                    } elseif ( $cdl_webhook_group_total === (int) ( $cdl_webhook_log['filtered_count'] ?? 0 ) ) {
                                        $cdl_webhook_count_class = 'cdl-notify-cell__count--filtered';
                                        $cdl_webhook_count_label = __( 'Filtered', 'codela-commerce-toolkit' );
                                    } else {
                                        $cdl_webhook_success_count_for_row = (int) ( $cdl_webhook_log['success_count'] ?? 0 );
                                        $cdl_webhook_success_ratio         = $cdl_webhook_success_count_for_row / $cdl_webhook_group_total;
                                        $cdl_webhook_count_class           = $cdl_webhook_success_ratio > 0.5 ? 'cdl-notify-cell__count--mixed' : 'cdl-notify-cell__count--mixed-danger';
                                        $cdl_webhook_count_label           = sprintf(
                                            /* translators: 1: successful delivery count, 2: total delivery count. */
                                            __( '%1$d/%2$d successful', 'codela-commerce-toolkit' ),
                                            $cdl_webhook_success_count_for_row,
                                            $cdl_webhook_group_total
                                        );
                                    }
                                    ?>
                                    <div class="cdl-notify-cell">
                                        <div class="cdl-notify-cell__icons">
                                            <?php foreach ( $cdl_webhook_group_logs as $cdl_webhook_group_log ) :
                                                $cdl_webhook_channel = (string) ( $cdl_webhook_group_log['channel'] ?? '' );
                                                $cdl_webhook_channel = 'mail' === $cdl_webhook_channel ? 'email' : $cdl_webhook_channel;
                                                $cdl_webhook_channel = isset( $cdl_webhook_channel_svg[ $cdl_webhook_channel ] ) ? $cdl_webhook_channel : 'action';
                                                $cdl_webhook_channel_name = $cdl_webhook_channel_label[ $cdl_webhook_channel ] ?? ucfirst( $cdl_webhook_channel );
                                            ?>
                                            <span class="cdl-notify-cell__icon cdl-notify-cell__icon--<?php echo esc_attr( $cdl_webhook_channel ); ?>" title="<?php echo esc_attr( $cdl_webhook_channel_name ); ?>"><?php echo wp_kses( (string) $cdl_webhook_channel_svg[ $cdl_webhook_channel ], codela_get_svg_kses_allowed() ); ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                        <div class="cdl-notify-cell__bar" aria-hidden="true">
                                            <?php foreach ( $cdl_webhook_group_logs as $cdl_webhook_group_log ) :
                                                $cdl_webhook_segment_status = (string) ( $cdl_webhook_group_log['type'] ?? '' );
                                                $cdl_webhook_segment_class  = 'success' === $cdl_webhook_segment_status ? 'cdl-notify-cell__seg--ok' : ( 'failed' === $cdl_webhook_segment_status ? 'cdl-notify-cell__seg--fail' : 'cdl-notify-cell__seg--skipped' );
                                            ?>
                                            <span class="cdl-notify-cell__seg <?php echo esc_attr( $cdl_webhook_segment_class ); ?>"></span>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </td>
                                <td style="text-align:center;">
                                    <span class="cdl-notify-cell__count <?php echo esc_attr( $cdl_webhook_count_class ); ?>"><?php echo esc_html( $cdl_webhook_count_label ); ?></span>
                                </td>
                                <td>
                                    <span class="cdl-log-time"><?php echo esc_html( (string) $cdl_webhook_log['time'] ); ?></span>
                                </td>
                            </tr>
                            <tr style="display:none;">
                                <td colspan="5">
                                    <div id="<?php echo esc_attr( $cdl_webhook_modal_id ); ?>" class="cdl-modal-overlay cdl-webhook-log-modal">
                                        <div class="cdl-modal-card" style="max-width:520px;">
                                            <div class="cdl-modal-header">
                                                <div class="cdl-modal-title-group">
                                                    <h3><?php esc_html_e( 'Delivery detail', 'codela-commerce-toolkit' ); ?></h3>
                                                </div>
                                                <button type="button" class="cdl-modal-close cdl-webhook-modal-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
                                                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                                </button>
                                            </div>
                                            <div class="cdl-modal-body">
                                                <?php foreach ( $cdl_webhook_group_logs as $cdl_webhook_detail_log ) :
                                                    $cdl_webhook_detail_channel = (string) ( $cdl_webhook_detail_log['channel'] ?? '' );
                                                    $cdl_webhook_detail_channel = 'mail' === $cdl_webhook_detail_channel ? 'email' : $cdl_webhook_detail_channel;
                                                    $cdl_webhook_detail_channel = isset( $cdl_webhook_channel_svg[ $cdl_webhook_detail_channel ] ) ? $cdl_webhook_detail_channel : 'action';
                                                    $cdl_webhook_detail_channel_name = $cdl_webhook_channel_label[ $cdl_webhook_detail_channel ] ?? ucfirst( $cdl_webhook_detail_channel );
                                                    $cdl_webhook_detail_recipient = (string) ( $cdl_webhook_detail_log['recipient'] ?? '' );
                                                    $cdl_webhook_detail_recipient_key = in_array( $cdl_webhook_detail_recipient, [ 'customer', 'admin' ], true ) ? $cdl_webhook_detail_recipient : 'system';
                                                    $cdl_webhook_detail_recipient_label = 'admin' === $cdl_webhook_detail_recipient_key ? __( 'Admin', 'codela-commerce-toolkit' ) : ( 'customer' === $cdl_webhook_detail_recipient_key ? __( 'Customer', 'codela-commerce-toolkit' ) : __( 'System', 'codela-commerce-toolkit' ) );
                                                    $cdl_webhook_detail_meta = [];
                                                    if ( '' !== (string) ( $cdl_webhook_detail_log['status_text'] ?? '' ) ) {
                                                        $cdl_webhook_detail_meta[] = (string) $cdl_webhook_detail_log['status_text'];
                                                    }
                                                    $cdl_webhook_detail_response = (string) ( $cdl_webhook_detail_log['response'] ?? '' );
                                                    if ( 'The settings module handles this notification; canvas skipped to avoid duplicate.' === $cdl_webhook_detail_response ) {
                                                        $cdl_webhook_detail_response = __( 'This notification is handled by the Settings module, so Flowboard did not send it again.', 'codela-commerce-toolkit' );
                                                    }
                                                    if ( '' !== $cdl_webhook_detail_response ) {
                                                        $cdl_webhook_detail_meta[] = sprintf(
                                                            /* translators: %s: response or error message. */
                                                            __( 'Response / Error: %s', 'codela-commerce-toolkit' ),
                                                            $cdl_webhook_detail_response
                                                        );
                                                    }
                                                    $cdl_webhook_detail_meta[] = sprintf(
                                                        /* translators: %s: HTTP status code. */
                                                        __( 'HTTP Code: %s', 'codela-commerce-toolkit' ),
                                                        (string) ( ( $cdl_webhook_detail_log['http_code'] ?? 0 ) ?: '-' )
                                                    );
                                                    if ( ! empty( $cdl_webhook_detail_log['url'] ) ) {
                                                        $cdl_webhook_detail_meta[] = sprintf(
                                                            /* translators: %s: target URL. */
                                                            __( 'Target URL: %s', 'codela-commerce-toolkit' ),
                                                            (string) $cdl_webhook_detail_log['url']
                                                        );
                                                    }
                                                ?>
                                                <div class="cdl-notify-detail-block">
                                                    <div class="cdl-notify-detail-block__head">
                                                        <span class="cdl-notify-cell__icon cdl-notify-cell__icon--<?php echo esc_attr( $cdl_webhook_detail_channel ); ?>"><?php echo wp_kses( (string) $cdl_webhook_channel_svg[ $cdl_webhook_detail_channel ], codela_get_svg_kses_allowed() ); ?></span>
                                                        <span class="cdl-notify-detail-block__channel"><?php echo esc_html( $cdl_webhook_detail_channel_name ); ?> <span style="color:var(--cdl-color-mid); font-weight:500;">&rarr; <?php echo esc_html( (string) ( $cdl_webhook_detail_log['action'] ?? __( 'Action Executed', 'codela-commerce-toolkit' ) ) ); ?></span></span>
                                                        <span class="cdl-notify-detail-block__recipient cdl-notify-detail-block__recipient--<?php echo esc_attr( $cdl_webhook_detail_recipient_key ); ?>"><?php echo esc_html( $cdl_webhook_detail_recipient_label ); ?></span>
                                                        <span class="cdl-notify-detail-block__time"><?php echo esc_html( (string) ( $cdl_webhook_detail_log['time'] ?? '' ) ); ?></span>
                                                    </div>
                                                    <div class="cdl-notify-detail-block__msg"><?php echo esc_html( implode( "\n", $cdl_webhook_detail_meta ) ); ?></div>
                                                </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
    $cdl_webhook_pagination_base = add_query_arg(
        array_filter(
            [
    'page'       => sanitize_key( wp_unslash( $_GET['page'] ?? 'codela-commerce-toolkit' ) ),
    'view'       => sanitize_key( wp_unslash( $_GET['view'] ?? 'brain' ) ),
    'tab'        => sanitize_key( wp_unslash( $_GET['tab'] ?? 'webhooks' ) ),
                'wpc_filter' => $cdl_webhook_log_filter, // Aktif filtreyi ('all' dahil) sayfalamada koru.
                '_wpnonce'   => wp_create_nonce( 'codela_webhooks_manage_view' ),
            ]
        ),
        admin_url( 'admin.php' )
    );
    codela_render_pagination( $cdl_webhook_paged, $cdl_webhook_page_count, $cdl_webhook_pagination_base );
    ?>
</div>

<?php codela_enqueue_inline_script( 'codela-inline-script-8123808e88', codela_capture_output( static function() { ?>(function() {
    if (window.jQuery) {
        jQuery(document)
            .off('click.cdlWebhookManageRow', '.cdl-webhook-detail-trigger')
            .on('click.cdlWebhookManageRow', '.cdl-webhook-detail-trigger', function(e) {
                e.preventDefault();

                var modal = document.getElementById(this.getAttribute('data-modal'));
                if (!modal) {
                    return;
                }

                document.body.appendChild(modal);
                modal.style.display = 'flex';
                void modal.offsetWidth;
                modal.classList.add('is-open');
            });

        jQuery(document)
            .off('click.cdlWebhookManageClose', '.cdl-webhook-log-modal, .cdl-webhook-modal-close')
            .on('click.cdlWebhookManageClose', '.cdl-webhook-log-modal, .cdl-webhook-modal-close', function(e) {
                if (e.target !== this && !jQuery(this).hasClass('cdl-webhook-modal-close')) {
                    return;
                }

                var modal = jQuery(this).hasClass('cdl-webhook-log-modal') ? this : jQuery(this).closest('.cdl-webhook-log-modal')[0];
                if (!modal) {
                    return;
                }

                modal.classList.remove('is-open');
                setTimeout(function() {
                    modal.style.display = 'none';
                }, 250);
            });

        return;
    }

    document.querySelectorAll('.cdl-webhook-detail-trigger').forEach(function(trigger) {
        var modal = document.getElementById(trigger.getAttribute('data-modal'));
        if (!modal) {
            return;
        }

        document.body.appendChild(modal);

        function closeModal() {
            modal.classList.remove('is-open');
            setTimeout(function() { modal.style.display = 'none'; }, 250);
        }

        trigger.addEventListener('click', function(e) {
            e.preventDefault();
            modal.style.display = 'flex';
            void modal.offsetWidth;
            modal.classList.add('is-open');
        });

        modal.addEventListener('click', function(e) {
            if (e.target === modal) {
                closeModal();
            }
        });

        modal.querySelectorAll('.cdl-webhook-modal-close').forEach(function(closeButton) {
            closeButton.addEventListener('click', closeModal);
        });
    });
})();<?php } )  ); ?>
