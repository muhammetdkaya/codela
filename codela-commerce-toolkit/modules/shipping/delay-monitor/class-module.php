<?php
namespace Codela\Modules\DelayMonitor;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'delay-monitor';

    // Meta keys (shared with the cargo module)
    const CARGO_META_DATE     = '_codela_cargo_date';
    const CARGO_META_CARRIER  = '_codela_cargo_carrier';
    const CARGO_META_TRACKING = '_codela_cargo_tracking_no';
    
    // Delay notification signature for the current shipment.
    const META_NOTIFIED       = '_codela_delay_notified';
    const META_NOTIFIED_AT    = '_codela_delay_notified_at';
    
    // Cron hook
    const CRON_HOOK           = 'codela_delay_monitor_scan';

    public function init() {
        add_action( self::CRON_HOOK, [ $this, 'run_scan' ] );
        add_filter( 'cron_schedules',  [ $this, 'add_cron_interval' ] );
        add_action( 'init', [ $this, 'maybe_schedule_cron' ] );

        add_action( 'wp_ajax_codela_delay_send_manual', [ $this, 'ajax_send_manual' ] );
        add_action( 'codela_canvas_action_delay_alert_state', [ $this, 'handle_canvas_delay_alert_state_action' ], 10, 5 );
        add_action( 'codela_canvas_action_delay_alert_send_now', [ $this, 'handle_canvas_delay_alert_send_now_action' ], 10, 5 );

        // Trash (dismiss / restore) — removes the order from the delay list only,
        // by toggling a meta flag. The WooCommerce order itself is never deleted.
        add_action( 'admin_post_codela_delay_dismiss', [ $this, 'handle_dismiss' ] );
        add_action( 'admin_post_codela_delay_restore', [ $this, 'handle_restore' ] );
    }

    public function handle_dismiss(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_safe_redirect( admin_url() );
            exit;
        }
        $order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        $back     = wp_get_referer() ?: admin_url();
        if ( ! $order_id ) {
            wp_safe_redirect( $back );
            exit;
        }
        check_admin_referer( 'codela_delay_dismiss_' . $order_id );

        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
        if ( $order ) {
            $order->update_meta_data( '_codela_delay_dismissed', '1' );
            $order->save();
        }
        wp_safe_redirect( $back );
        exit;
    }

    public function handle_restore(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_safe_redirect( admin_url() );
            exit;
        }
        $order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        $back     = wp_get_referer() ?: admin_url();
        if ( ! $order_id ) {
            wp_safe_redirect( $back );
            exit;
        }
        check_admin_referer( 'codela_delay_restore_' . $order_id );

        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
        if ( $order ) {
            $order->delete_meta_data( '_codela_delay_dismissed' );
            $order->save();
        }
        wp_safe_redirect( $back );
        exit;
    }

    public function get_settings_public() : array {
        return parent::get_settings();
    }

    protected function defaults(): array {
        return [
            'delay_days'            => 7,
            'check_interval'        => 'daily',
            'email_enabled'         => 1,
            'email_subject'         => __( 'Your order still has not been delivered - #{order_id}', 'codela-commerce-toolkit' ),
            'email_body'            => __( "Hello {customer_name},\n\nIt has been {delay_days} days since your order #{order_id} was shipped, but our systems show it has not been delivered yet.\n\nIf you are experiencing an issue with your shipment, please contact us.\n\nShipment Tracking: {tracking_url}\n\nBest regards,\n{shop_name}", 'codela-commerce-toolkit' ),
            'whatsapp_enabled'      => 0,
            'whatsapp_msg'          => __( "Hello {customer_name},\n\nIt has been {delay_days} days since order #{order_id} was shipped. If your package has not arrived yet, please contact us.\n\nTracking: {tracking_url}\n\n{shop_name}", 'codela-commerce-toolkit' ),
            'sms_enabled'           => 0,
            'sms_msg'               => function_exists('codela_region_default') ? codela_region_default([ 'TR' => 'Merhaba {customer_name}, #{order_id} siparişiniz {delay_days} gün önce kargoya verildi. Ulaşmadıysa iletişime geçin. Takip: {tracking_url} - {shop_name}', 'en' => 'Hello {customer_name}, order #{order_id} was shipped {delay_days} days ago. If not delivered, contact us. Tracking: {tracking_url} - {shop_name}' ]) : '',
            'notify_admin_email'    => 0,
            'notify_admin_whatsapp' => 0,
            'notify_admin_sms'      => 0,
            'admin_email'           => get_option( 'admin_email', '' ),
            'admin_email_subject'   => __( '[{shop_name}] Shipment Delay Alert: #{order_id}', 'codela-commerce-toolkit' ),
            'auto_note'             => 1,
        ];
    }

    protected function panel_keys(): array {
        return [ 'auto_note', 'delay_days', 'notify_admin_email', 'email_enabled', 'email_subject', 'email_body', 'whatsapp_enabled', 'whatsapp_msg', 'sms_enabled', 'sms_msg' ];
    }

    protected function clean( array $in ): array {
        return [
            'delay_days'            => min( 30, max( 1, absint( $in['delay_days'] ?? 7 ) ) ),
            'check_interval'        => sanitize_key( $in['check_interval'] ?? 'daily' ),
            'email_enabled'         => ! empty( $in['email_enabled'] ) ? 1 : 0,
            'email_subject'         => sanitize_text_field( $in['email_subject'] ?? '' ),
            'email_body'            => sanitize_textarea_field( $in['email_body'] ?? '' ),
            'whatsapp_enabled'      => ! empty( $in['whatsapp_enabled'] ) ? 1 : 0,
            'whatsapp_msg'          => sanitize_textarea_field( $in['whatsapp_msg'] ?? '' ),
            'sms_enabled'           => ! empty( $in['sms_enabled'] ) ? 1 : 0,
            'sms_msg'               => sanitize_textarea_field( $in['sms_msg'] ?? '' ),
            'notify_admin_email'    => ! empty( $in['notify_admin_email'] ) ? 1 : 0,
            'notify_admin_whatsapp' => ! empty( $in['notify_admin_whatsapp'] ) ? 1 : 0,
            'notify_admin_sms'      => ! empty( $in['notify_admin_sms'] ) ? 1 : 0,
            'admin_email'           => sanitize_email( $in['admin_email'] ?? '' ),
            'admin_email_subject'   => sanitize_text_field( $in['admin_email_subject'] ?? '' ),
            'auto_note'             => ! empty( $in['auto_note'] ) ? 1 : 0,
        ];
    }

    protected function keep( array $s ): void {
        $this->save_settings( $s );
        wp_clear_scheduled_hook( self::CRON_HOOK );
        $this->maybe_schedule_cron( $s['check_interval'] );
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-delay-monitor', [ 'updated' => '1' ] );
    }

    public function add_cron_interval( $schedules ) {
        if ( ! isset( $schedules['codela_twice_daily'] ) ) {
            $schedules['codela_twice_daily'] = [
                'interval' => 12 * HOUR_IN_SECONDS,
                'display'  => did_action( 'init' ) ? __( 'Twice Daily', 'codela-commerce-toolkit' ) : 'Twice Daily',
            ];
        }
        return $schedules;
    }

    public function maybe_schedule_cron( $interval = null ) {
        if ( ! $interval ) {
            $s = $this->get_settings();
            $interval = $s['check_interval'] ?? 'daily';
        }
        $hook_interval = $interval === 'twicedaily' ? 'codela_twice_daily' : ( $interval === 'hourly' ? 'hourly' : 'daily' );
        
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time(), $hook_interval, self::CRON_HOOK );
        }
    }

    private function get_order_meta( $order, string $key ) {
        return $order ? $order->get_meta( $key, true ) : '';
    }

    private function shipment_signature( $order, int $cargo_ts ) : string {
        $carrier  = (string) $this->get_order_meta( $order, self::CARGO_META_CARRIER );
        $tracking = (string) $this->get_order_meta( $order, self::CARGO_META_TRACKING );

        return sha1( $cargo_ts . '|' . $carrier . '|' . $tracking );
    }

    private function delay_days_since( int $cargo_ts ) : int {
        return $cargo_ts > 0 ? max( 0, (int) floor( ( time() - $cargo_ts ) / DAY_IN_SECONDS ) ) : 0;
    }

    // Cron scan and dispatch.

    /** Read-only. The list includes shipments already notified but still overdue. */
    public function late_ids(): array {
        $since = time() - max( 1, (int) ( $this->get_settings()['delay_days'] ?? 7 ) ) * DAY_IN_SECONDS;
        $late  = [];
        $page  = 1;
        do {
            $orders = wc_get_orders( [
                'type' => 'shop_order', 'status' => [ 'processing', 'shipped', 'kargoda', 'on-hold' ],
                'limit' => 100, 'page' => $page++, 'orderby' => 'ID', 'order' => 'ASC',
                'meta_key' => self::CARGO_META_DATE, 'meta_compare' => 'EXISTS',
            ] );
            foreach ( $orders as $order ) {
                $at = $this->parse_cargo_date( $this->get_order_meta( $order, self::CARGO_META_DATE ) );
                if ( $at > 0 && $at <= $since ) {
                    $late[] = $order->get_id();
                }
            }
        } while ( count( $orders ) === 100 );
        return $late;
    }

    public function run_scan() {
        if ( ! class_exists( 'WooCommerce' ) ) return;
        $s = $this->get_settings();

        $delay_days  = max( 1, (int) ( $s['delay_days'] ?? 7 ) );
        $cutoff_ts   = time() - ( $delay_days * DAY_IN_SECONDS );
        $sent_count  = 0;
        $checked     = 0;
        $page        = 1;
        $limit       = 100;

        do {
            $order_ids = wc_get_orders( [
                'status'  => [ 'processing', 'shipped', 'kargoda', 'on-hold' ],
                'limit'   => $limit,
                'page'    => $page,
                'return'  => 'ids',
                'orderby' => 'date',
                'order'   => 'ASC',
            ] );

            if ( empty( $order_ids ) ) {
                break;
            }

            $checked += count( $order_ids );

            foreach ( $order_ids as $order_id ) {
                $order = wc_get_order( $order_id );
                if ( ! $order ) {
                    continue;
                }

                $cargo_ts = $this->parse_cargo_date( $this->get_order_meta( $order, self::CARGO_META_DATE ) );
                if ( $cargo_ts <= 0 || $cargo_ts > $cutoff_ts ) {
                    continue;
                }

                $signature = $this->shipment_signature( $order, $cargo_ts );
                $notified  = (string) $this->get_order_meta( $order, self::META_NOTIFIED );
                if ( '' !== $notified && hash_equals( $notified, $signature ) ) {
                    continue;
                }

                if ( $this->process_delayed_order( $order_id, $s, $cargo_ts ) ) {
                    $sent_count++;
                }
            }

            $page++;
        } while ( count( $order_ids ) === $limit );
        
        update_option( 'codela_delay_monitor_last_scan', current_time('mysql') );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'delay-monitor', 'scan_completed', 0, [
                'title'        => __( 'Delay scan completed', 'codela-commerce-toolkit' ),
                /* translators: 1: number of checked orders, 2: number of sent alerts. */
                'message'      => sprintf( __( 'Scan finished. %1$d orders were checked and %2$d alerts were sent.', 'codela-commerce-toolkit' ), $checked, $sent_count ),
                'severity'     => $sent_count > 0 ? 'warning' : 'info',
                'category'     => 'system',
                'needs_action' => false,
                'status'       => 'done',
                'checked'      => $checked,
                'sent'         => $sent_count,
                'admin_url'    => codela_get_brain_tab_url( 'delay-monitor' ),
            ] );
        }
    }

    private function process_delayed_order( $order_id, $s, $cargo_ts, string $log_event = 'delay_alert_sent', bool $force = false ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) return false;

        $signature = $this->shipment_signature( $order, (int) $cargo_ts );
        $notified  = (string) $this->get_order_meta( $order, self::META_NOTIFIED );
        if ( ! $force && '' !== $notified && hash_equals( $notified, $signature ) ) {
            return false;
        }

        $tokens = $this->build_tokens( $order, $cargo_ts );
        $customer_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
        if ( '' === $customer_name ) {
            $customer_name = (string) $tokens['{customer_name}'];
        }
        $event_base = 'delay_monitor_' . (int) $order_id . '_' . (int) $tokens['{delay_days}'] . '_' . substr( $signature, 0, 10 );
        $dispatched = false;

        // 1. Admin Email
        if ( ! empty( $s['notify_admin_email'] ) && ! empty( $s['admin_email'] ) ) {
            $admin_subject = $this->replace_tokens( $s['admin_email_subject'], $tokens );
            $admin_body    = sprintf(
                    /* translators: 1: order number, 2: delay in days, 3: customer name, 4: customer phone, 5: carrier or tracking text. */
                    __( 'Order #%1$s was shipped %2$s days ago but has not been delivered yet.\n\nCustomer: %3$s\nPhone: %4$s\nCarrier: %5$s', 'codela-commerce-toolkit' ),
                    $order->get_order_number(),
                    $tokens['{delay_days}'],
                    $tokens['{customer_name}'],
                    $tokens['{customer_phone}'],
                    $tokens['{tracking_url}']
            );
            if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
                $result = \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'email',
                    'to'             => $s['admin_email'],
                    'subject'        => $admin_subject,
                    'message'        => $admin_body,
                    'source'         => 'delay-monitor / admin',
                    'order_id'       => (int) $order_id,
                    'recipient_type' => 'admin',
                    'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                    'event_id'       => $event_base . '_admin_email',
                ] );
                $dispatched = $dispatched || ! empty( $result );
            }
        }

        // 1.1 Admin WhatsApp
        if ( ! empty( $s['notify_admin_whatsapp'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $wa_settings = function_exists( 'codela_get_whatsapp_settings' ) ? codela_get_whatsapp_settings( [] ) : [];
            $admin_wa = $wa_settings['admin_phone'] ?? '';
            if ( $admin_wa ) {
                $msg = sprintf( "Shipment Delay Alert\nOrder: #%s\nCustomer: %s\nDelay: %s days", $order->get_order_number(), $tokens['{customer_name}'], $tokens['{delay_days}'] );
                $result = \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'whatsapp',
                    'to'             => $admin_wa,
                    'message'        => $msg,
                    'source'         => 'delay-monitor / admin',
                    'order_id'       => (int) $order_id,
                    'recipient_type' => 'admin',
                    'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                    'event_id'       => $event_base . '_admin_whatsapp',
                ] );
                $dispatched = $dispatched || ! empty( $result );
            }
        }

        // 1.2 Admin SMS
        if ( ! empty( $s['notify_admin_sms'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $sms_settings = function_exists( 'codela_b64_unserialize' ) ? codela_b64_unserialize( get_option( 'codela_sms_settings', null ) ) : [];
            $sms_settings = is_array( $sms_settings ) ? $sms_settings : [];
            $admin_sms = \Codela\Includes\SharedFields::read( 'sms', (array) $sms_settings )['admin_phone'] ?? '';
            if ( $admin_sms ) {
                $msg = sprintf( "Shipment delay alert! Order: #%s, Customer: %s, Delay: %s days", $order->get_order_number(), $tokens['{customer_name}'], $tokens['{delay_days}'] );
                $result = \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'sms',
                    'to'             => $admin_sms,
                    'message'        => $msg,
                    'source'         => 'delay-monitor / admin',
                    'order_id'       => (int) $order_id,
                    'recipient_type' => 'admin',
                    'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                    'event_id'       => $event_base . '_admin_sms',
                ] );
                $dispatched = $dispatched || ! empty( $result );
            }
        }

        // 2. Customer Email
        if ( ! empty( $s['email_enabled'] ) ) {
            $email = $order->get_billing_email();
            if ( $email ) {
                $customer_subject = $this->replace_tokens( $s['email_subject'], $tokens );
                $customer_body    = $this->replace_tokens( $s['email_body'], $tokens );
                if ( class_exists( '\Codela\Modules\Notifications\Module' ) ) {
                    $result = \Codela\Modules\Notifications\Module::notify( [
                        'channel'        => 'email',
                        'to'             => $email,
                        'subject'        => $customer_subject,
                        'message'        => $customer_body,
                        'source'         => 'delay-monitor',
                        'order_id'       => (int) $order_id,
                        'recipient_type' => 'customer',
                        'recipient_name' => $customer_name,
                        'event_id'       => $event_base . '_customer_email',
                    ] );
                    $dispatched = $dispatched || ! empty( $result );
                }
            }
        }

        // 3. Customer WhatsApp Message
        if ( ! empty( $s['whatsapp_enabled'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $phone = $this->normalize_phone( (string) $order->get_billing_phone() );
            if ( $phone ) {
                $result = \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'whatsapp',
                    'to'             => $phone,
                    'message'        => $this->replace_tokens( $s['whatsapp_msg'], $tokens ),
                    'source'         => 'delay-monitor',
                    'order_id'       => (int) $order_id,
                    'recipient_type' => 'customer',
                    'recipient_name' => $customer_name,
                    'event_id'       => $event_base . '_customer_whatsapp',
                ] );
                $dispatched = $dispatched || ! empty( $result );
            }
        }

        // 4. Customer SMS Message
        if ( ! empty( $s['sms_enabled'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $phone = $this->normalize_phone( (string) $order->get_billing_phone() );
            if ( $phone ) {
                $result = \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'sms',
                    'to'             => $phone,
                    'message'        => $this->replace_tokens( $s['sms_msg'], $tokens ),
                    'source'         => 'delay-monitor',
                    'order_id'       => (int) $order_id,
                    'recipient_type' => 'customer',
                    'recipient_name' => $customer_name,
                    'event_id'       => $event_base . '_customer_sms',
                ] );
                $dispatched = $dispatched || ! empty( $result );
            }
        }

        if ( ! $dispatched ) {
            return false;
        }

        // Mark
        $order->update_meta_data( self::META_NOTIFIED, $signature );
        $order->update_meta_data( self::META_NOTIFIED_AT, time() );
        $order->save_meta_data();

        if ( ! empty( $s['auto_note'] ) ) {
            $order->add_order_note( __( 'Codela Delay Monitor: Shipment delay alert sent.', 'codela-commerce-toolkit' ), false );
        }

        if ( function_exists( 'codela_log' ) ) {
            $days = $this->delay_days_since( (int) $cargo_ts );
            codela_log( 'delay-monitor', $log_event, $order_id, [
                'title'        => $log_event === 'manual_alert_sent' ? __( 'Manual delay alert sent', 'codela-commerce-toolkit' ) : __( 'Delay alert sent', 'codela-commerce-toolkit' ),
                /* translators: 1: order ID, 2: number of delayed days. */
                'message'      => sprintf( __( 'A shipment delay alert was sent for order #%1$d after %2$d days without delivery.', 'codela-commerce-toolkit' ), $order_id, $days ),
                'severity'     => 'warning',
                'category'     => 'warning',
                'needs_action' => true,
                'status'       => 'open',
                'object_type'  => 'order',
                'order_id'     => $order_id,
                'delay_days'   => $days,
                'admin_url'    => codela_get_brain_tab_url( 'delay-monitor' ),
            ] );
        }

        codela_webhooks_dispatch(
            'delay.detected',
            [
                'order'    => codela_webhooks_order_payload( $order ),
                'customer' => codela_webhooks_customer_payload( $order ),
                'delay'    => [
                    'days'         => (int) ( $tokens['{delay_days}'] ?? 0 ),
                    'carrier'      => (string) ( $tokens['{carrier}'] ?? '' ),
                    'tracking_url' => (string) ( $tokens['{tracking_url}'] ?? '' ),
                ],
            ]
        );

        return true;
    }

    private function apply_delay_alert_state( int $order_id, string $target_state ) {
        $target_state = sanitize_key( $target_state );
        if ( $order_id <= 0 || ! in_array( $target_state, [ 'pending', 'notified' ], true ) ) {
            return new \WP_Error( 'invalid_delay_alert_state', __( 'Delay alert action requires a valid order and target state.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'delay_alert_order_not_found', __( 'The linked order could not be found for the delay alert action.', 'codela-commerce-toolkit' ) );
        }

        if ( 'notified' === $target_state ) {
            $cargo_ts  = $this->parse_cargo_date( $this->get_order_meta( $order, self::CARGO_META_DATE ) );
            $signature = $cargo_ts > 0 ? $this->shipment_signature( $order, $cargo_ts ) : 'manual';
            $order->update_meta_data( self::META_NOTIFIED, $signature );
            $order->update_meta_data( self::META_NOTIFIED_AT, time() );
            $order->save_meta_data();
            $order->add_order_note( __( 'Codela Delay Monitor: delay alert state marked as notified by canvas automation.', 'codela-commerce-toolkit' ), false );
        } else {
            $order->delete_meta_data( self::META_NOTIFIED );
            $order->delete_meta_data( self::META_NOTIFIED_AT );
            $order->save_meta_data();
            $order->add_order_note( __( 'Codela Delay Monitor: delay alert state reset to pending by canvas automation.', 'codela-commerce-toolkit' ), false );
        }

        return true;
    }

    private function send_delay_alert_now( int $order_id ) {
        if ( $order_id <= 0 ) {
            return new \WP_Error( 'invalid_delay_alert_order', __( 'Delay alert send action requires a valid order.', 'codela-commerce-toolkit' ) );
        }

        if ( ! function_exists( 'wc_get_order' ) ) {
            return new \WP_Error( 'missing_woocommerce', __( 'WooCommerce order access is not available for this delay alert action.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'delay_alert_order_not_found', __( 'The linked order could not be found for the delay alert action.', 'codela-commerce-toolkit' ) );
        }

        $cargo_ts = $this->parse_cargo_date( $this->get_order_meta( $order, self::CARGO_META_DATE ) );

        if ( $cargo_ts <= 0 ) {
            return new \WP_Error( 'delay_alert_missing_cargo_date', __( 'Delay alert send action requires a shipment date on the linked order.', 'codela-commerce-toolkit' ) );
        }

        $tracking_no = (string) $this->get_order_meta( $order, self::CARGO_META_TRACKING );
        if ( '' === $tracking_no ) {
            return new \WP_Error( 'delay_alert_missing_tracking', __( 'Delay alert send action requires a tracking number on the linked order.', 'codela-commerce-toolkit' ) );
        }

        $settings = $this->get_settings();
        $sent     = $this->process_delayed_order( $order_id, $settings, $cargo_ts, 'manual_alert_sent', true );

        if ( ! $sent ) {
            return new \WP_Error( 'delay_alert_send_failed', __( 'Delay alert could not be sent because no delivery channel succeeded for the linked order.', 'codela-commerce-toolkit' ) );
        }

        return [
            'order_id' => $order_id,
        ];
    }

    public function handle_canvas_delay_alert_state_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $target_state  = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( $order_id <= 0 || '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Delay alert state action requires both an order payload and target state.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->apply_delay_alert_state( $order_id, $target_state );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message(),
                0
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: 1: order ID, 2: target delay state. */
                __( 'Delay alert state for order #%1$d changed to %2$s.', 'codela-commerce-toolkit' ),
                $order_id,
                $target_state
            ),
            200
        );
    }

    public function ajax_send_manual() {
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_send_json_error( __( 'Permission error', 'codela-commerce-toolkit' ) );
        $nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_delay_manual' ) ) wp_send_json_error( __( 'Security error', 'codela-commerce-toolkit' ) );

        $order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        $order = wc_get_order( $order_id );
        if ( ! $order ) wp_send_json_error( __( 'Order not found', 'codela-commerce-toolkit' ) );

        $s = $this->get_settings();
        $cargo_ts = $this->parse_cargo_date( $this->get_order_meta( $order, self::CARGO_META_DATE ) );
        if ( $cargo_ts <= 0 ) {
            wp_send_json_error( __( 'Shipment date is missing for this order.', 'codela-commerce-toolkit' ) );
        }

        $this->process_delayed_order( $order_id, $s, $cargo_ts, 'manual_alert_sent', true );
        
        wp_send_json_success( __( 'Notification sent successfully.', 'codela-commerce-toolkit' ) );
    }

    public function handle_canvas_delay_alert_send_now_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Delay alert send action requires an order payload.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->send_delay_alert_now( $order_id );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message(),
                0
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %d: order ID. */
                __( 'Delay alert sent immediately for order #%d.', 'codela-commerce-toolkit' ),
                $order_id
            ),
            200
        );
    }

    private function build_tokens( $order, $cargo_ts ) : array {
        $days = $this->delay_days_since( (int) $cargo_ts );
        
        $carrier = (string) $this->get_order_meta( $order, self::CARGO_META_CARRIER );
        $track   = (string) $this->get_order_meta( $order, self::CARGO_META_TRACKING );

        return [
            '{order_id}'       => $order->get_order_number(),
            '{customer_name}'  => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
            '{customer_phone}' => $this->normalize_phone( (string) $order->get_billing_phone() ),
            '{delay_days}'     => (string) $days,
            '{tracking_code}'  => $track,
            '{carrier}'        => $carrier,
            '{tracking_url}'   => $track ? "{$carrier} - " . __( 'Tracking No:', 'codela-commerce-toolkit' ) . " {$track}" : __( 'Contact the carrier', 'codela-commerce-toolkit' ),
            '{shop_name}'      => get_bloginfo( 'name' ),
        ];
    }

    private function replace_tokens( string $text, array $tokens ) : string {
        return str_replace( array_keys( $tokens ), array_values( $tokens ), $text );
    }

    private function parse_cargo_date( $date_raw ) : int {
        $date_str = trim( (string) $date_raw );
        if ( '' === $date_str ) return 0;

        if ( preg_match( '/^\d{13}$/', $date_str ) ) {
            $date_str = (string) intdiv( (int) $date_str, 1000 );
        }

        if ( preg_match( '/^\d{10}$/', $date_str ) ) {
            $ts = (int) $date_str;
            return $ts >= 946684800 && $ts <= 4102444800 ? $ts : 0;
        }

        foreach ( [ 'd.m.Y H:i', 'd.m.Y', 'Y-m-d H:i:s', 'Y-m-d' ] as $fmt ) {
            $dt = \DateTime::createFromFormat( $fmt, $date_str, wp_timezone() );
            if ( $dt ) return $dt->getTimestamp();
        }
        $ts = strtotime( $date_str );
        return $ts ? (int) $ts : 0;
    }

    private function normalize_phone( string $raw ) : string {
        $p = preg_replace( '/[^0-9]/', '', $raw );
        if ( ! $p ) return '';
        if ( strlen( $p ) === 10 ) $p = '90' . $p;
        if ( strlen( $p ) === 11 && strpos( $p, '0' ) === 0 ) $p = '90' . substr( $p, 1 );
        return $p;
    }

    /** Customer message templates only: no scan, notes, scheduling or dispatch. */
    public function preview_messages( $order ): array {
        $s = $this->get_settings();
        $tokens = $this->build_tokens( $order, time() - ( max( 1, (int) $s['delay_days'] ) + 1 ) * DAY_IN_SECONDS );
        $messages = [];
        foreach ( [ 'email', 'whatsapp', 'sms' ] as $channel ) {
            $key = 'email' === $channel ? 'email_body' : $channel . '_msg';
            $messages[] = [ 'channel' => $channel, 'enabled' => ! empty( $s[ $channel . '_enabled' ] ),
                'subject' => 'email' === $channel ? $this->replace_tokens( (string) $s['email_subject'], $tokens ) : '',
                'message' => $this->replace_tokens( (string) ( $s[ $key ] ?? '' ), $tokens ) ];
        }
        return $messages;
    }

}
