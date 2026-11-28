<?php
namespace Codela\System\CodelaBrain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ActionRouter {

    public static function normalize_task_actions( array $task ): array {
        $actions = is_array( $task['actions'] ?? null ) ? $task['actions'] : [];
        $result  = [];
        $task_id = sanitize_key( (string) ( $task['id'] ?? '' ) );
        $module  = sanitize_key( (string) ( $task['module'] ?? '' ) );
        $title   = sanitize_text_field( (string) ( $task['title'] ?? '' ) );
        $last_seen = absint( $task['last_seen_ts'] ?? ( $task['metrics']['last_seen_ts'] ?? 0 ) );

        foreach ( $actions as $action ) {
            if ( ! is_array( $action ) ) {
                continue;
            }

            $name = sanitize_key( (string) ( $action['action'] ?? '' ) );
            if ( '' === $name ) {
                continue;
            }

            $payload = is_array( $action['payload'] ?? null ) ? $action['payload'] : [];
            if ( '' !== $task_id && empty( $payload['task_key'] ) ) {
                $payload['task_key'] = $task_id;
            }
            if ( '' !== $module && empty( $payload['module'] ) ) {
                $payload['module'] = $module;
            }
            if ( '' !== $title && empty( $payload['title'] ) ) {
                $payload['title'] = $title;
            }
            if ( $last_seen > 0 && empty( $payload['last_seen'] ) ) {
                $payload['last_seen'] = $last_seen;
            }

            $normalized = [
                'type'             => sanitize_key( (string) ( $action['type'] ?? ( 'open_url' === $name ? 'secondary' : 'primary' ) ) ),
                'action'           => $name,
                'payload'          => $payload,
                'label'            => self::get_action_label( $name, (string) ( $action['label'] ?? '' ) ),
                'icon'             => sanitize_key( (string) ( $action['icon'] ?? self::get_action_icon( $name ) ) ),
                'automation_level' => self::get_action_automation_level( $name ),
            ];

            if ( ! empty( $action['confirm'] ) ) {
                $normalized['confirm'] = (string) $action['confirm'];
            } elseif ( 'approval_required' === $normalized['automation_level'] ) {
                $normalized['confirm'] = self::get_action_confirm_text( $name );
            }

            $result[] = $normalized;
        }

        return $result;
    }

    public static function handle( string $task, array $payload ) {
        $task = sanitize_key( $task );

        switch ( $task ) {
            case 'helpdesk_close':
                $result = self::close_helpdesk_ticket( $payload );
                break;

            case 'quote_approve':
            case 'quote_reject':
                $result = self::update_quote_status( $task, $payload );
                break;

            case 'fraud_clean':
            case 'fraud_block':
                $result = self::update_fraud_status( $task, $payload );
                break;

            case 'eft_process':
                $result = self::process_eft_notification( $payload );
                break;

            case 'cargo_move_to_processing':
            case 'cargo_move_to_shipped':
            case 'cargo_complete_order':
                $result = self::update_cargo_status( $task, $payload );
                break;

            case 'resolve_log_item':
                $result = self::resolve_log_item( $payload );
                break;

            case 'brain_set_policy':
                $result = self::set_brain_policy( $payload );
                break;

            case 'brain_set_global_autonomy':
                $result = self::set_global_brain_autonomy( $payload );
                break;

            case 'brain_set_email_preferences':
                $result = self::set_brain_email_preferences( $payload );
                break;

            default:
                // Companion handlers run only from the authenticated admin AJAX
                // request. Their error must not be converted to a success.
                $module = sanitize_key( (string) ( $payload['module'] ?? '' ) );
                if ( ! empty( $payload['codela_manual_module'] ) ) {
                    if ( '' === $module || 0 !== strpos( $task, $module . '_' ) || ! wp_doing_ajax() || ! current_user_can( 'manage_options' ) || ! function_exists( 'codela_is_module_active' ) || ! codela_is_module_active( $module ) ) {
                        return new \WP_Error( 'codela_brain_approval_required', __( 'An active module and administrator approval are required.', 'codela-commerce-toolkit' ) );
                    }
                    $result = apply_filters( 'codela_brain_manual_module_action', null, $task, $payload );
                    if ( is_wp_error( $result ) ) {
                        return $result;
                    }
                    if ( is_array( $result ) && ! empty( $result['message'] ) ) {
                        break;
                    }
                    return new \WP_Error( 'codela_brain_invalid_action', __( 'Invalid quick action.', 'codela-commerce-toolkit' ) );
                }

                $result = apply_filters( 'codela_handle_task_action', false, $task, $payload );
                if ( is_wp_error( $result ) ) {
                    return $result;
                }
                if ( $result ) {
                    $result = is_array( $result ) ? $result : [
                        'message' => __( 'Action completed successfully.', 'codela-commerce-toolkit' ),
                    ];
                    break;
                }

                return new \WP_Error( 'codela_brain_invalid_action', __( 'Invalid quick action.', 'codela-commerce-toolkit' ) );
        }

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        self::mark_payload_task_resolved( $task, $payload );

        return $result;
    }

    private static function set_global_brain_autonomy( array $payload ) {
        $enabled  = ! empty( $payload['enabled'] );
        $settings = get_option( 'codela_settings', [] );
        if ( ! is_array( $settings ) ) {
            $settings = [];
        }

        $settings['brain_autonomy_enabled'] = $enabled ? 1 : 0;
        update_option( 'codela_settings', $settings, false );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'codela-brain', 'global_autonomy_updated', null, [
                'title'        => __( 'Brain global autonomy updated', 'codela-commerce-toolkit' ),
                'message'      => $enabled
                    ? __( 'Brain global autonomy permission was enabled.', 'codela-commerce-toolkit' )
                    : __( 'Brain global autonomy permission was disabled.', 'codela-commerce-toolkit' ),
                'severity'     => 'info',
                'category'     => 'automation',
                'needs_action' => 0,
                'status'       => $enabled ? 'enabled' : 'disabled',
            ] );
        }

        return [
            'message' => $enabled
                ? __( 'Brain safe fixes enabled.', 'codela-commerce-toolkit' )
                : __( 'Brain safe fixes disabled.', 'codela-commerce-toolkit' ),
            'enabled' => $enabled,
        ];
    }

    private static function set_brain_email_preferences( array $payload ) {
        $settings = get_option( 'codela_settings', [] );
        if ( ! is_array( $settings ) ) {
            $settings = [];
        }

        $enabled      = ! empty( $payload['enabled'] );
        $min_severity = sanitize_key( (string) ( $payload['min_severity'] ?? 'warning' ) );
        if ( ! in_array( $min_severity, [ 'warning', 'critical' ], true ) ) {
            $min_severity = 'warning';
        }

        $settings['brain_email_alerts_enabled'] = $enabled ? 1 : 0;
        $settings['brain_email_min_severity']   = $min_severity;
        update_option( 'codela_settings', $settings, false );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'codela-brain', 'email_preferences_updated', null, [
                'title'        => __( 'Brain email preferences updated', 'codela-commerce-toolkit' ),
                'message'      => $enabled
                    ? sprintf(
                        /* translators: %s: minimum severity label. */
                        __( 'Brain admin email alerts enabled (level: %s and above).', 'codela-commerce-toolkit' ),
                        'critical' === $min_severity ? __( 'critical', 'codela-commerce-toolkit' ) : __( 'warning', 'codela-commerce-toolkit' )
                    )
                    : __( 'Brain admin email alerts disabled.', 'codela-commerce-toolkit' ),
                'severity'     => 'info',
                'category'     => 'automation',
                'needs_action' => 0,
                'status'       => $enabled ? 'enabled' : 'disabled',
            ] );
        }

        return [
            'message'      => $enabled
                ? __( 'Brain email alerts updated.', 'codela-commerce-toolkit' )
                : __( 'Brain email alerts turned off.', 'codela-commerce-toolkit' ),
            'enabled'      => $enabled,
            'min_severity' => $min_severity,
        ];
    }

    private static function set_brain_policy( array $payload ) {
        $module = sanitize_key( (string) ( $payload['module'] ?? '' ) );
        $mode   = sanitize_key( (string) ( $payload['mode'] ?? '' ) );

        if ( '' === $module || ! in_array( $mode, [ 'notify_only', 'assist', 'autopilot' ], true ) ) {
            return new \WP_Error( 'codela_brain_invalid_policy', __( 'Brain policy could not be updated because the module or mode is invalid.', 'codela-commerce-toolkit' ) );
        }

        if ( ! class_exists( __NAMESPACE__ . '\PolicyEngine' ) ) {
            return new \WP_Error( 'codela_brain_policy_missing', __( 'Brain policy engine is not available.', 'codela-commerce-toolkit' ) );
        }

        $policy = PolicyEngine::set_module_policy(
            $module,
            [
                'mode'         => $mode,
                'can_pause'    => ! empty( $payload['can_pause'] ),
                'can_resume'   => ! empty( $payload['can_resume'] ),
                'can_fallback' => ! empty( $payload['can_fallback'] ),
                'can_notify'   => ! array_key_exists( 'can_notify', $payload ) || ! empty( $payload['can_notify'] ),
            ]
        );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'codela-brain', 'policy_updated', null, [
                'title'        => __( 'Brain assistance policy updated', 'codela-commerce-toolkit' ),
                'message'      => sprintf(
                    /* translators: 1: module slug, 2: policy mode label. */
                    __( 'Brain policy for %1$s was changed to %2$s.', 'codela-commerce-toolkit' ),
                    $module,
                    (string) ( $policy['mode_label'] ?? $mode )
                ),
                'severity'     => 'info',
                'category'     => 'automation',
                'needs_action' => 0,
                'status'       => $mode,
                'module'       => $module,
            ] );
        }

        if ( 'autopilot' === $mode && empty( $policy['autonomy_enabled'] ) ) {
            return [
                'message' => __( 'Safe fix policy was saved, but safe fixes are disabled in General Settings.', 'codela-commerce-toolkit' ),
                'policy'  => $policy,
            ];
        }

        return [
            'message' => sprintf(
                /* translators: %s: policy mode label. */
                __( 'Brain assistance changed to %s.', 'codela-commerce-toolkit' ),
                (string) ( $policy['mode_label'] ?? $mode )
            ),
            'policy' => $policy,
        ];
    }

    private static function close_helpdesk_ticket( array $payload ) {
        $ticket_id = absint( $payload['ticket_id'] ?? 0 );
        $ticket    = $ticket_id ? get_post( $ticket_id ) : null;

        if ( ! $ticket || 'codela_ticket' !== $ticket->post_type ) {
            return new \WP_Error( 'codela_brain_missing_ticket', __( 'Support record could not be found.', 'codela-commerce-toolkit' ) );
        }

        update_post_meta( $ticket_id, '_ticket_status', 'closed' );
        update_post_meta( $ticket_id, '_ticket_last_update', time() );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'helpdesk', 'ticket_closed', $ticket_id, [
                'title'        => __( 'Admin closed the ticket', 'codela-commerce-toolkit' ),
                'message'      => __( 'The support request was closed from Codela Brain.', 'codela-commerce-toolkit' ),
                'severity'     => 'success',
                'category'     => 'support',
                'needs_action' => 0,
                'status'       => 'closed',
                'order_id'     => absint( get_post_meta( $ticket_id, '_ticket_order_id', true ) ),
                'admin_url'    => \codela_get_brain_tab_url( 'helpdesk', [ 'status' => 'closed' ] ),
            ] );
        }

        return [ 'message' => __( 'Support request closed.', 'codela-commerce-toolkit' ) ];
    }

    private static function update_quote_status( string $task, array $payload ) {
        $quote_id = absint( $payload['quote_id'] ?? 0 );
        $quote    = $quote_id ? get_post( $quote_id ) : null;

        if ( ! $quote || 'codela_quote' !== $quote->post_type ) {
            return new \WP_Error( 'codela_brain_missing_quote', __( 'Quote record could not be found.', 'codela-commerce-toolkit' ) );
        }

        $new_status = 'quote_approve' === $task ? 'approved' : 'rejected';
        update_post_meta( $quote_id, '_quote_status', $new_status );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'quote-pdf', 'quote_updated', $quote_id, [
                'title'        => __( 'Quote status updated', 'codela-commerce-toolkit' ),
                'message'      => sprintf(
                    /* translators: 1: quote ID, 2: quote status label. */
                    __( 'Quote #%1$d was moved to %2$s via quick action.', 'codela-commerce-toolkit' ),
                    $quote_id,
                    'approved' === $new_status ? __( 'approved', 'codela-commerce-toolkit' ) : __( 'rejected', 'codela-commerce-toolkit' )
                ),
                'severity'     => 'approved' === $new_status ? 'success' : 'warning',
                'category'     => 'finance',
                'needs_action' => 0,
                'status'       => $new_status,
                'object_type'  => 'quote',
            ] );
        }

        return [
            'message' => 'approved' === $new_status ? __( 'Quote approved.', 'codela-commerce-toolkit' ) : __( 'Quote rejected.', 'codela-commerce-toolkit' ),
        ];
    }

    private static function update_fraud_status( string $task, array $payload ) {
        $order_id = absint( $payload['order_id'] ?? 0 );
        $order    = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;

        if ( ! $order ) {
            return new \WP_Error( 'codela_brain_missing_order', __( 'Order could not be found.', 'codela-commerce-toolkit' ) );
        }

        $new_status = 'fraud_clean' === $task ? 'clean' : 'blocked';
        $order->update_meta_data( '_codela_fraud_status', $new_status );

        if ( 'blocked' === $new_status && ! $order->has_status( [ 'on-hold', 'cancelled', 'completed' ] ) ) {
            $order->update_status( 'on-hold', __( 'Codela quick action: order marked as risky.', 'codela-commerce-toolkit' ), true );
        } else {
            $order->save();
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'fraud', $new_status, $order_id, [
                'title'    => 'clean' === $new_status ? __( 'Order marked as clean', 'codela-commerce-toolkit' ) : __( 'Order blocked', 'codela-commerce-toolkit' ),
                'severity' => 'clean' === $new_status ? 'success' : 'danger',
                'category' => 'warning',
                'status'   => $new_status,
                'order_id' => $order_id,
            ] );
        }

        return [
            'message' => 'clean' === $new_status ? __( 'Order marked as clean.', 'codela-commerce-toolkit' ) : __( 'Order blocked.', 'codela-commerce-toolkit' ),
        ];
    }

    private static function process_eft_notification( array $payload ) {
        $eft_id = absint( $payload['eft_id'] ?? 0 );
        $eft    = $eft_id ? get_post( $eft_id ) : null;

        if ( ! $eft || 'codela_eft' !== $eft->post_type ) {
            return new \WP_Error( 'codela_brain_missing_eft', __( 'EFT notification could not be found.', 'codela-commerce-toolkit' ) );
        }

        update_post_meta( $eft_id, '_codela_status', 'processed' );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'eft-notify', 'eft_processed', $eft_id, [
                'title'    => __( 'EFT notification processed', 'codela-commerce-toolkit' ),
                'severity' => 'success',
                'category' => 'finance',
                'status'   => 'processed',
                'order_id' => absint( get_post_meta( $eft_id, '_codela_order_id', true ) ),
            ] );
        }

        return [ 'message' => __( 'EFT marked as processed.', 'codela-commerce-toolkit' ) ];
    }

    private static function update_cargo_status( string $task, array $payload ) {
        $order_id = absint( $payload['order_id'] ?? 0 );
        $order    = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;

        if ( ! $order ) {
            return new \WP_Error( 'codela_brain_missing_order', __( 'Order could not be found.', 'codela-commerce-toolkit' ) );
        }

        $target_status = function_exists( 'codela_get_cargo_workflow_target_status' ) ? codela_get_cargo_workflow_target_status( $task ) : '';
        if ( '' === $target_status ) {
            return new \WP_Error( 'codela_brain_missing_cargo_status', __( 'Shipment stage could not be determined.', 'codela-commerce-toolkit' ) );
        }

        if ( $order->get_status() !== $target_status ) {
            $notes = [
                'cargo_move_to_processing' => __( 'Order moved to preparing from Codela Brain.', 'codela-commerce-toolkit' ),
                'cargo_move_to_shipped'    => __( 'Order moved to shipped from Codela Brain.', 'codela-commerce-toolkit' ),
                'cargo_complete_order'     => __( 'Order completed from Codela Brain.', 'codela-commerce-toolkit' ),
            ];
            $order->update_status( $target_status, $notes[ $task ] ?? '', true );
        }

        if ( function_exists( 'codela_log' ) ) {
            $titles = [
                'cargo_move_to_processing' => __( 'Order moved to preparing', 'codela-commerce-toolkit' ),
                'cargo_move_to_shipped'    => __( 'Order moved to shipped', 'codela-commerce-toolkit' ),
                'cargo_complete_order'     => __( 'Order completed', 'codela-commerce-toolkit' ),
            ];
            codela_log( 'cargo', 'cargo_workflow_updated', $order_id, [
                'title'        => $titles[ $task ] ?? __( 'Shipment stage updated', 'codela-commerce-toolkit' ),
                'message'      => sprintf(
                    /* translators: 1: order number, 2: WooCommerce order status label. */
                    __( 'Order #%1$s is now %2$s.', 'codela-commerce-toolkit' ),
                    $order->get_order_number(),
                    function_exists( 'codela_get_wc_order_status_name_safe' ) ? codela_get_wc_order_status_name_safe( $target_status ) : $target_status
                ),
                'severity'     => 'completed' === $target_status ? 'success' : 'info',
                'category'     => 'order',
                'needs_action' => 0,
                'status'       => $target_status,
                'order_id'     => $order_id,
                'admin_url'    => function_exists( 'codela_get_order_admin_edit_url' ) ? codela_get_order_admin_edit_url( $order_id ) : admin_url( 'post.php?post=' . absint( $order_id ) . '&action=edit' ),
            ] );
        }

        $messages = [
            'cargo_move_to_processing' => __( 'Order moved to preparing.', 'codela-commerce-toolkit' ),
            'cargo_move_to_shipped'    => __( 'Order moved to shipped.', 'codela-commerce-toolkit' ),
            'cargo_complete_order'     => __( 'Order completed.', 'codela-commerce-toolkit' ),
        ];

        return [ 'message' => $messages[ $task ] ?? __( 'Shipment stage updated.', 'codela-commerce-toolkit' ) ];
    }

    private static function resolve_log_item( array $payload ) {
        $module    = sanitize_key( $payload['module'] ?? '' );
        $object_id = absint( $payload['object_id'] ?? 0 );
        $task_key  = sanitize_key( $payload['task_key'] ?? '' );
        $title     = sanitize_text_field( $payload['title'] ?? '' );
        $admin_url = esc_url_raw( $payload['admin_url'] ?? '' );

        if ( '' === $module || '' === $task_key ) {
            return new \WP_Error( 'codela_brain_missing_task_data', __( 'Task data is missing.', 'codela-commerce-toolkit' ) );
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( $module, 'action_resolved', $object_id, [
                'title'        => '' !== $title ? $title : __( 'Task completed', 'codela-commerce-toolkit' ),
                'message'      => __( 'Task was marked as completed from Codela Brain.', 'codela-commerce-toolkit' ),
                'severity'     => 'success',
                'needs_action' => 0,
                'status'       => 'resolved',
                'task_key'     => $task_key,
                'admin_url'    => $admin_url,
            ] );
        }

        return [ 'message' => __( 'Task marked as completed.', 'codela-commerce-toolkit' ) ];
    }

    private static function mark_payload_task_resolved( string $action, array $payload ): void {
        $task_key = sanitize_key( (string) ( $payload['task_key'] ?? '' ) );
        if ( '' === $task_key || 'open_url' === $action ) {
            return;
        }

        Brain::mark_task_resolved( $task_key, [
            'resolution_status' => 'resolve_log_item' === $action ? 'resolved' : 'action_completed',
            'resolution_source' => $action,
            'last_seen'         => absint( $payload['last_seen'] ?? 0 ),
        ] );
    }

    private static function get_action_label( string $name, string $fallback ): string {
        if ( '' !== trim( $fallback ) ) {
            return $fallback;
        }

        $labels = [
            'open_url'                  => __( 'Open', 'codela-commerce-toolkit' ),
            'resolve_log_item'          => __( 'Completed', 'codela-commerce-toolkit' ),
            'helpdesk_close'            => __( 'Close request', 'codela-commerce-toolkit' ),
            'quote_approve'             => __( 'Approve', 'codela-commerce-toolkit' ),
            'quote_reject'              => __( 'Reject', 'codela-commerce-toolkit' ),
            'fraud_clean'               => __( 'Clear', 'codela-commerce-toolkit' ),
            'fraud_block'               => __( 'Block', 'codela-commerce-toolkit' ),
            'eft_process'               => __( 'Mark as processed', 'codela-commerce-toolkit' ),
            'cargo_move_to_processing'  => __( 'Move to preparing', 'codela-commerce-toolkit' ),
            'cargo_move_to_shipped'     => __( 'Move to shipped', 'codela-commerce-toolkit' ),
            'cargo_complete_order'      => __( 'Complete order', 'codela-commerce-toolkit' ),
        ];

        return $labels[ $name ] ?? __( 'Run action', 'codela-commerce-toolkit' );
    }

    private static function get_action_icon( string $name ): string {
        $icons = [
            'open_url'                  => 'external-link',
            'resolve_log_item'          => 'check',
            'helpdesk_close'            => 'x',
            'quote_approve'             => 'check',
            'quote_reject'              => 'x',
            'fraud_clean'               => 'check',
            'fraud_block'               => 'shield-alert',
            'eft_process'               => 'check',
            'cargo_move_to_processing'  => 'truck',
            'cargo_move_to_shipped'     => 'truck',
            'cargo_complete_order'      => 'check',
        ];

        return $icons[ $name ] ?? 'zap';
    }

    private static function get_action_automation_level( string $name ): string {
        if ( in_array( $name, [ 'open_url', 'resolve_log_item' ], true ) ) {
            return 'safe_manual';
        }

        return 'approval_required';
    }

    private static function get_action_confirm_text( string $name ): string {
        $messages = [
            'helpdesk_close'            => __( 'Do you want Codela Brain to close this support request?', 'codela-commerce-toolkit' ),
            'quote_approve'             => __( 'Do you want Codela Brain to approve this quote?', 'codela-commerce-toolkit' ),
            'quote_reject'              => __( 'Do you want Codela Brain to reject this quote?', 'codela-commerce-toolkit' ),
            'fraud_clean'               => __( 'Do you want Codela Brain to mark this order as clean?', 'codela-commerce-toolkit' ),
            'fraud_block'               => __( 'Do you want Codela Brain to block this order?', 'codela-commerce-toolkit' ),
            'eft_process'               => __( 'Do you want Codela Brain to mark this EFT notification as processed?', 'codela-commerce-toolkit' ),
            'cargo_move_to_processing'  => __( 'Do you want Codela Brain to move this order to preparing?', 'codela-commerce-toolkit' ),
            'cargo_move_to_shipped'     => __( 'Do you want Codela Brain to move this order to shipped?', 'codela-commerce-toolkit' ),
            'cargo_complete_order'      => __( 'Do you want Codela Brain to complete this order?', 'codela-commerce-toolkit' ),
        ];

        return $messages[ $name ] ?? __( 'Do you want Codela Brain to run this action?', 'codela-commerce-toolkit' );
    }
}
