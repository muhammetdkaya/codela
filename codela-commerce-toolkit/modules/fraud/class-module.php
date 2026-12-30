<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
namespace Codela\Modules\Fraud;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\Module', false ) ) { return; }

/**
 * Risky Order Protection
 */
class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'fraud';

    const META_RISK_SCORE  = '_codela_fraud_score';
    const META_RISK_FLAGS  = '_codela_fraud_flags';
    const META_RISK_STATUS = '_codela_fraud_status'; // clean | review | blocked
    const META_ADDRESS_HASH = '_codela_address_hash';
    const META_NORMALIZED_IP = '_codela_customer_ip_normalized';
    const ADDRESS_BACKFILL_OPTION = 'codela_fraud_address_backfill_v1';
    const ADDRESS_BACKFILL_HOOK   = 'codela_fraud_address_backfill';

    public function init() {
        add_action( 'wp_ajax_codela_fraud_update_status',    [ $this, 'ajax_update_status' ] );
        add_action( 'codela_canvas_action_fraud_status', [ $this, 'handle_canvas_fraud_status_action' ], 10, 5 );
        add_action( 'codela_canvas_action_fraud_notify_admin_now', [ $this, 'handle_canvas_fraud_notify_admin_now_action' ], 10, 5 );

        if ( class_exists( 'WooCommerce' ) ) {
            add_action( 'woocommerce_checkout_process', [ $this, 'check_on_checkout' ] );
            add_action( 'woocommerce_checkout_order_created', [ $this, 'score_new_order' ] );
            add_action( 'add_meta_boxes', [ $this, 'add_order_meta_box' ] );
            add_action( 'init', [ $this, 'maybe_schedule_address_backfill' ], 30 );
            add_action( self::ADDRESS_BACKFILL_HOOK, [ $this, 'run_address_backfill' ] );
        }

        add_action( 'admin_post_codela_fraud_delete_entry', [ $this, 'handle_delete_entry' ] );

        // GDPR: data export and erase for fraud risk data attached to orders.
        add_filter( 'wp_privacy_personal_data_exporters', [ $this, 'register_privacy_exporter' ] );
        add_filter( 'wp_privacy_personal_data_erasers',   [ $this, 'register_privacy_eraser' ] );
    }

    protected function defaults(): array {
        return [
            'enabled'                   => 1,
            'address_repeat_enabled'    => 1,
            'address_repeat_days'       => 30,
            'address_repeat_count'      => 3,
            'address_repeat_score'      => 40,
            'ip_repeat_enabled'         => 1,
            'ip_repeat_days'            => 7,
            'ip_repeat_count'           => 5,
            'ip_repeat_score'           => 30,
            'min_amount_enabled'        => 0,
            'min_amount'                => 0,
            'min_amount_score'          => 20,
            'max_amount_enabled'        => 0,
            'max_amount'                => 5000,
            'max_amount_score'          => 30,
            'blocked_countries_enabled' => 0,
            'blocked_countries'         => '',
            'blocked_countries_score'   => 100,
            'blacklist_enabled'         => 0,
            'blacklist_ips'             => '',
            'blacklist_emails'          => '',
            'blacklist_phones'          => '',
            'whitelist_enabled'         => 0,
            'review_threshold'          => 40,
            'block_threshold'           => 80,
            'action_on_block'           => 'on-hold',
            'notify_admin_email'        => 1,
            'notify_admin_whatsapp'     => 0,
            'notify_admin_sms'          => 0,
            'admin_email'               => get_option( 'admin_email', '' ),
            'admin_sms'                 => '',
            'block_message'             => '',
            'show_block_message'        => 1,
            'excluded_user_ids'          => '',
            'whitelisted_emails'         => '',
            'min_account_age_days'       => 0,
        ];
    }

    public function get_settings(): array {
        $raw = get_option( $this->option_key(), null );
        $raw = function_exists( 'codela_b64_unserialize' )
            ? codela_b64_unserialize( $raw )
            : ( is_array( $raw ) ? $raw : [] );

        $raw      = is_array( $raw ) ? $raw : [];
        $settings = codela_sanitize_settings( array_merge( $this->defaults(), $raw ) );

        if ( ! array_key_exists( 'blacklist_enabled', $raw ) ) {
            $settings['blacklist_enabled'] = $this->has_blacklist_entries( $settings ) ? 1 : 0;
        }
        if ( ! array_key_exists( 'whitelist_enabled', $raw ) ) {
            $settings['whitelist_enabled'] = $this->has_whitelist_entries( $settings ) ? 1 : 0;
        }

        return $settings;
    }

    protected function panel_keys(): array {
        return [ 'address_repeat_enabled', 'address_repeat_days', 'address_repeat_count', 'ip_repeat_enabled', 'ip_repeat_days', 'ip_repeat_count', 'min_amount_enabled', 'min_amount', 'blocked_countries_enabled', 'blocked_countries', 'blacklist_ips', 'excluded_user_ids', 'min_account_age_days', 'action_on_block', 'max_amount_enabled', 'max_amount', 'blacklist_emails', 'blacklist_phones', 'whitelisted_emails', 'notify_admin_email' ];
    }

    /** Writing a name on a list is what turns the list on, and an amount that is asked about is enough on its own. */
    public function panel_change( array $answers ): string {
        $s = array_intersect_key( $answers, array_flip( $this->panel_keys() ) ) + $this->get_settings();
        $s['blacklist_enabled'] = '' !== trim( $s['blacklist_emails'] . $s['blacklist_phones'] . $s['blacklist_ips'] ) ? 1 : 0;
        $s['whitelist_enabled'] = $this->has_whitelist_entries( $s ) ? 1 : 0;
        if ( ! empty( $s['max_amount_enabled'] ) ) {
            $s['max_amount_score'] = max( (int) $s['max_amount_score'], (int) $s['review_threshold'] );
        }
        $this->keep( $this->clean( $s ) );
        return '';
    }

    protected function clean( array $in ): array {
        $current = $this->get_settings();
        $new = [
            'enabled'                   => codela_checkbox_value( sanitize_text_field( $in['enabled'] ?? '' ) ),

            'address_repeat_enabled'    => codela_checkbox_value( sanitize_text_field( $in['address_repeat_enabled'] ?? '' ) ),
            'address_repeat_days'       => max( 1, absint( $in['address_repeat_days']  ?? $current['address_repeat_days'] ?? 30 ) ),
            'address_repeat_count'      => max( 1, absint( $in['address_repeat_count'] ?? $current['address_repeat_count'] ?? 3 ) ),
            'address_repeat_score'      => max( 0, min( 100, absint( $in['address_repeat_score'] ?? $current['address_repeat_score'] ?? 40 ) ) ),

            'ip_repeat_enabled'         => codela_checkbox_value( sanitize_text_field( $in['ip_repeat_enabled'] ?? '' ) ),
            'ip_repeat_days'            => max( 1, absint( $in['ip_repeat_days']  ?? $current['ip_repeat_days'] ?? 7 ) ),
            'ip_repeat_count'           => max( 1, absint( $in['ip_repeat_count'] ?? $current['ip_repeat_count'] ?? 5 ) ),
            'ip_repeat_score'           => max( 0, min( 100, absint( $in['ip_repeat_score'] ?? $current['ip_repeat_score'] ?? 30 ) ) ),

            'min_amount_enabled'        => codela_checkbox_value( sanitize_text_field( $in['min_amount_enabled'] ?? '' ) ),
            'min_amount'                => codela_checkbox_value( sanitize_text_field( $in['min_amount_enabled'] ?? '' ) ) ? max( 1, (float) ( $in['min_amount'] ?? $current['min_amount'] ?? 1 ) ) : max( 0, (float) ( $in['min_amount'] ?? $current['min_amount'] ?? 0 ) ),
            'min_amount_score'          => max( 0, min( 100, absint( $in['min_amount_score'] ?? $current['min_amount_score'] ?? 20 ) ) ),

            'max_amount_enabled'        => codela_checkbox_value( sanitize_text_field( $in['max_amount_enabled'] ?? '' ) ),
            'max_amount'                => max( 0, (float) ( $in['max_amount'] ?? $current['max_amount'] ?? 5000 ) ),
            'max_amount_score'          => max( 0, min( 100, absint( $in['max_amount_score'] ?? $current['max_amount_score'] ?? 30 ) ) ),

            'blocked_countries_enabled' => codela_checkbox_value( sanitize_text_field( $in['blocked_countries_enabled'] ?? '' ) ),
            'blocked_countries'         => sanitize_text_field( $in['blocked_countries'] ?? $current['blocked_countries'] ?? '' ),
            'blocked_countries_score'   => max( 0, min( 100, absint( $in['blocked_countries_score'] ?? $current['blocked_countries_score'] ?? 100 ) ) ),
            'blacklist_enabled'         => codela_checkbox_value( sanitize_text_field( $in['blacklist_enabled'] ?? '' ) ),
            'blacklist_ips'             => sanitize_textarea_field( $in['blacklist_ips'] ?? $current['blacklist_ips'] ?? '' ),
            'blacklist_emails'          => sanitize_textarea_field( $in['blacklist_emails'] ?? $current['blacklist_emails'] ?? '' ),
            'blacklist_phones'          => sanitize_textarea_field( $in['blacklist_phones'] ?? $current['blacklist_phones'] ?? '' ),
            'whitelist_enabled'         => codela_checkbox_value( sanitize_text_field( $in['whitelist_enabled'] ?? '' ) ),

            'review_threshold'          => max( 1, min( 100, absint( $in['review_threshold'] ?? 40 ) ) ),
            'block_threshold'           => max( 1, min( 100, absint( $in['block_threshold']  ?? 80 ) ) ),

            'action_on_block'           => in_array( sanitize_key( $in['action_on_block'] ?? '' ), [ 'on-hold', 'cancelled', 'failed' ], true ) ? sanitize_key( $in['action_on_block'] ) : 'on-hold',

            'notify_admin_email'        => codela_checkbox_value( sanitize_text_field( $in['notify_admin_email'] ?? '' ) ),
            'notify_admin_whatsapp'     => codela_checkbox_value( sanitize_text_field( $in['notify_admin_whatsapp'] ?? '' ) ),
            'notify_admin_sms'          => codela_checkbox_value( sanitize_text_field( $in['notify_admin_sms'] ?? '' ) ),

            'admin_email'               => $this->get_admin_email_recipient( [] ),
            'admin_sms'                 => $this->get_admin_sms_recipient( [] ),
            'block_message'             => '',
            'show_block_message'        => 1,
            'excluded_user_ids'          => sanitize_text_field( $in['excluded_user_ids'] ?? $current['excluded_user_ids'] ?? '' ),
            'whitelisted_emails'         => sanitize_textarea_field( $in['whitelisted_emails'] ?? $current['whitelisted_emails'] ?? '' ),
            'min_account_age_days'       => max( 0, absint( $in['min_account_age_days'] ?? $current['min_account_age_days'] ?? 0 ) ),
        ];

        if ( $new['review_threshold'] > $new['block_threshold'] ) {
            $new['review_threshold'] = $new['block_threshold'];
        }

        return $new;
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-fraud', [ 'updated' => '1' ] );
    }

    public function check_on_checkout() {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) return;
        if ( $this->is_current_checkout_blacklisted( $s ) ) {
            wc_add_notice( esc_html( $this->get_block_message() ), 'error' );
            return;
        }
        if ( $this->is_current_checkout_whitelisted( $s ) ) return;

        $score = $this->calculate_score_from_post( $s );
        if ( $score >= (int) $s['block_threshold'] ) {
            wc_add_notice( esc_html( $this->get_block_message() ), 'error' );
        }

    }

    public function score_new_order( $order ) {
        $s = $this->get_settings();
        if ( empty( $s['enabled'] ) ) return;
        if ( is_admin() && current_user_can( 'manage_woocommerce' ) && ! wp_doing_ajax() ) return;
        if ( ! $order instanceof \WC_Order ) return;

        $order_id = $order->get_id();
        $score    = 0;
        $flags    = [];

        $blacklist_matches = $this->get_order_blacklist_matches( $order, $s );
        if ( ! empty( $blacklist_matches ) ) {
            $this->block_blacklisted_order( $order, $s, $blacklist_matches );
            return;
        }

        if ( $this->is_order_whitelisted( $order, $s ) ) {
            $addr_hash = $this->get_order_address_hash( $order );
            $ip        = $this->normalize_ip( $order->get_customer_ip_address() );
            if ( $addr_hash ) {
                $order->update_meta_data( self::META_ADDRESS_HASH, $addr_hash );
            }
            if ( $ip ) {
                $order->update_meta_data( self::META_NORMALIZED_IP, $ip );
            }
            $order->update_meta_data( self::META_RISK_SCORE, 0 );
            $order->update_meta_data( self::META_RISK_FLAGS, [] );
            $order->update_meta_data( self::META_RISK_STATUS, 'clean' );
            $order->save_meta_data();
            return;
        }

        if ( ! empty( $s['address_repeat_enabled'] ) ) {
            $count = $this->count_orders_by_address( $order->get_billing_first_name(), $order->get_billing_last_name(), $order->get_billing_address_1(), $order->get_billing_postcode(), (int) $s['address_repeat_days'], $order_id );
            if ( (int) $s['address_repeat_score'] > 0 && $count >= (int) $s['address_repeat_count'] ) {
                $score  += (int) $s['address_repeat_score'];
                $flags[] = $this->make_flag( 'address_repeat', [ 'days' => (int) $s['address_repeat_days'], 'count' => $count ] );
            }
        }

        if ( ! empty( $s['ip_repeat_enabled'] ) ) {
            $ip    = $this->normalize_ip( $order->get_customer_ip_address() );
            $count = $this->count_orders_by_ip( $ip, (int) $s['ip_repeat_days'], $order_id );
            if ( (int) $s['ip_repeat_score'] > 0 && $ip && $count >= (int) $s['ip_repeat_count'] ) {
                $score  += (int) $s['ip_repeat_score'];
                $flags[] = $this->make_flag( 'ip_repeat', [ 'days' => (int) $s['ip_repeat_days'], 'count' => $count, 'ip' => $ip ] );
            }
        }

        if ( ! empty( $s['min_amount_enabled'] ) ) {
            $total = (float) $order->get_total();
            if ( (int) $s['min_amount_score'] > 0 && (float) $s['min_amount'] > 0 && $total < (float) $s['min_amount'] && $total > 0 ) {
                $score  += (int) $s['min_amount_score'];
                $flags[] = $this->make_flag( 'min_amount', [ 'total' => $total, 'threshold' => (float) $s['min_amount'], 'currency' => $order->get_currency() ] );
            }
        }

        if ( ! empty( $s['max_amount_enabled'] ) ) {
            $total = (float) $order->get_total();
            if ( (int) $s['max_amount_score'] > 0 && (float) $s['max_amount'] > 0 && $total > (float) $s['max_amount'] ) {
                $score  += (int) $s['max_amount_score'];
                $flags[] = $this->make_flag( 'max_amount', [ 'total' => $total, 'threshold' => (float) $s['max_amount'], 'currency' => $order->get_currency() ] );
            }
        }

        if ( ! empty( $s['blocked_countries_enabled'] ) && ! empty( $s['blocked_countries'] ) ) {
            $blocked = array_map( 'strtoupper', array_map( 'trim', explode( ',', $s['blocked_countries'] ) ) );
            $country = strtoupper( $order->get_billing_country() );
            if ( (int) $s['blocked_countries_score'] > 0 && $country && in_array( $country, $blocked, true ) ) {
                $score  += (int) $s['blocked_countries_score'];
                $flags[] = $this->make_flag( 'blocked_country', [ 'country' => $country ] );
            }
        }

        $score = min( 100, $score );
        $review_thr = (int) $s['review_threshold'];
        $block_thr  = (int) $s['block_threshold'];

        if ( $score >= $block_thr ) {
            $status = 'blocked';
        } elseif ( $score >= $review_thr ) {
            $status = 'review';
        } else {
            $status = 'clean';
        }

        $order->update_meta_data( self::META_RISK_SCORE,  $score );
        $order->update_meta_data( self::META_RISK_FLAGS,  $flags );
        $order->update_meta_data( self::META_RISK_STATUS, $status );

        $addr_hash = $this->get_order_address_hash( $order );
        if ( $addr_hash ) {
            $order->update_meta_data( self::META_ADDRESS_HASH, $addr_hash );
        }
        $normalized_ip = $this->normalize_ip( $order->get_customer_ip_address() );
        if ( $normalized_ip ) {
            $order->update_meta_data( self::META_NORMALIZED_IP, $normalized_ip );
        }
        $order->save_meta_data();
        $flags_text = $this->format_flags( $flags );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'fraud', 'scored', $order_id, [ 'score' => $score, 'status' => $status, 'flags' => $flags_text ] );
        }

        if ( $status === 'blocked' ) {
            $new_status = in_array( $s['action_on_block'] ?? 'on-hold', [ 'cancelled', 'failed' ], true ) ? $s['action_on_block'] : 'on-hold';
            $order->update_status(
                $new_status,
                sprintf(
                    /* translators: 1: risk score, 2: block threshold, 3: semicolon-separated risk reasons. */
                    __( 'Codela Fraud: risk score %1$d/%2$d - %3$s', 'codela-commerce-toolkit' ),
                    $score,
                    $block_thr,
                    implode( '; ', $flags_text )
                )
            );

            // Admin bildirimlerini (WA, SMS, Email) tetikle
            $this->notify_admin( $order, $score, $flags, $s );
        }

        if ( $status === 'review' && ! empty( $flags ) ) {
            $order->add_order_note(
                sprintf(
                    /* translators: 1: risk score, 2: semicolon-separated risk reasons. */
                    __( 'Codela Fraud: review required (score: %1$d). %2$s', 'codela-commerce-toolkit' ),
                    $score,
                    implode( '; ', $flags_text )
                ),
                false
            );
        }

        if ( function_exists( 'codela_log' ) ) {
            $severity = 'info';
            if ( $status === 'review' ) $severity = 'warning';
            elseif ( $status === 'blocked' ) $severity = 'danger';

            $titles = [
                'review'  => __( 'Order detected above the review threshold', 'codela-commerce-toolkit' ),
                'blocked' => __( 'Order detected above the block threshold', 'codela-commerce-toolkit' ),
                'clean'   => __( 'Order risk check completed', 'codela-commerce-toolkit' ),
            ];

            $messages = [
                'review'  => sprintf(
                    /* translators: 1: order ID, 2: risk score. */
                    __( 'Order #%1$d was added to the risk review queue. Score: %2$d.', 'codela-commerce-toolkit' ),
                    $order_id,
                    $score
                ),
                'blocked' => sprintf(
                    /* translators: 1: order ID, 2: risk score. */
                    __( 'Order #%1$d entered the block/manual review flow. Score: %2$d.', 'codela-commerce-toolkit' ),
                    $order_id,
                    $score
                ),
                'clean'   => sprintf(
                    /* translators: 1: order ID, 2: risk score. */
                    __( 'Risk check completed cleanly for order #%1$d. Score: %2$d.', 'codela-commerce-toolkit' ),
                    $order_id,
                    $score
                ),
            ];

            codela_log( 'fraud', $status, $order_id, [
                'title'        => $titles[ $status ] ?? __( 'Risk review updated', 'codela-commerce-toolkit' ),
                'message'      => $messages[ $status ] ?? sprintf(
                    /* translators: %d: order ID. */
                    __( 'Risk assessment processed for order #%d.', 'codela-commerce-toolkit' ),
                    $order_id
                ),
                'order_id'     => $order_id,
                'score'        => $score,
                'flags'        => $flags_text,
                'severity'     => $severity,
                'category'     => 'warning',
                'needs_action' => in_array( $status, [ 'review', 'blocked' ], true ) ? 1 : 0,
                'status'       => $status,
                'admin_url'    => codela_get_brain_tab_url( 'fraud' ),
            ] );
        }

        if ( in_array( $status, [ 'review', 'blocked' ], true ) ) {
            codela_webhooks_dispatch( 'fraud.flagged', [
                'order' => [
                    'id'     => $order_id,
                    'number' => $order->get_order_number(),
                    'status' => $order->get_status(),
                ],
                'fraud' => [
                    'status' => $status,
                    'score'  => $score,
                    'flags'  => $flags_text,
                ],
            ] );
        }
    }

    private function block_blacklisted_order( \WC_Order $order, array $settings, array $matches ): void {
        $order_id = $order->get_id();
        $score    = 100;
        $flags    = [
            $this->make_flag( 'blacklisted', [ 'matches' => array_values( array_unique( array_map( 'sanitize_key', $matches ) ) ) ] ),
        ];

        $addr_hash = $this->get_order_address_hash( $order );
        if ( $addr_hash ) {
            $order->update_meta_data( self::META_ADDRESS_HASH, $addr_hash );
        }
        $normalized_ip = $this->normalize_ip( $order->get_customer_ip_address() );
        if ( $normalized_ip ) {
            $order->update_meta_data( self::META_NORMALIZED_IP, $normalized_ip );
        }

        $order->update_meta_data( self::META_RISK_SCORE, $score );
        $order->update_meta_data( self::META_RISK_FLAGS, $flags );
        $order->update_meta_data( self::META_RISK_STATUS, 'blocked' );
        $order->save_meta_data();

        $flags_text = $this->format_flags( $flags );
        $block_thr  = (int) ( $settings['block_threshold'] ?? 80 );
        $new_status = in_array( $settings['action_on_block'] ?? 'on-hold', [ 'cancelled', 'failed' ], true ) ? $settings['action_on_block'] : 'on-hold';

        $order->update_status(
            $new_status,
            sprintf(
                /* translators: 1: risk score, 2: block threshold, 3: semicolon-separated risk reasons. */
                __( 'Codela Fraud: risk score %1$d/%2$d - %3$s', 'codela-commerce-toolkit' ),
                $score,
                $block_thr,
                implode( '; ', $flags_text )
            )
        );

        $this->notify_admin( $order, $score, $flags, $settings );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'fraud', 'blocked', $order_id, [
                'title'        => __( 'Order matched the admin blacklist', 'codela-commerce-toolkit' ),
                'message'      => sprintf(
                    /* translators: 1: order ID, 2: risk score. */
                    __( 'Order #%1$d entered the block flow from an admin blacklist match. Score: %2$d.', 'codela-commerce-toolkit' ),
                    $order_id,
                    $score
                ),
                'order_id'     => $order_id,
                'score'        => $score,
                'flags'        => $flags_text,
                'severity'     => 'danger',
                'category'     => 'warning',
                'needs_action' => 1,
                'status'       => 'blocked',
                'admin_url'    => codela_get_brain_tab_url( 'fraud' ),
            ] );
        }

        codela_webhooks_dispatch( 'fraud.flagged', [
            'order' => [
                'id'     => $order_id,
                'number' => $order->get_order_number(),
                'status' => $order->get_status(),
            ],
            'fraud' => [
                'status' => 'blocked',
                'score'  => $score,
                'flags'  => $flags_text,
            ],
        ] );
    }

    /**
     */
    private function get_block_message(): string {
        return __( 'Your order has been placed under review for security reasons. We will contact you shortly.', 'codela-commerce-toolkit' );
    }

    private function normalize_address_value( $value ): string {
        $value = strtolower( trim( (string) $value ) );
        $value = preg_replace( '/\s+/', ' ', $value );
        return is_string( $value ) ? $value : '';
    }

    private function get_address_hash( $first_name, $last_name, $address_1, $postcode ): string {
        // Services and files are sold without a street: two buyers of the same name are not the same address.
        if ( '' === trim( (string) $address_1 ) ) {
            return '';
        }

        return md5(
            $this->normalize_address_value( $first_name ) . '|'
            . $this->normalize_address_value( $last_name ) . '|'
            . $this->normalize_address_value( $address_1 ) . '|'
            . $this->normalize_address_value( $postcode )
        );
    }

    public function maybe_schedule_address_backfill(): void {
        if ( get_option( self::ADDRESS_BACKFILL_OPTION ) ) {
            return;
        }

        if ( wp_next_scheduled( self::ADDRESS_BACKFILL_HOOK ) ) {
            return;
        }

        wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::ADDRESS_BACKFILL_HOOK );
    }

    public function run_address_backfill(): void {
        if ( get_option( self::ADDRESS_BACKFILL_OPTION ) || ! function_exists( 'wc_get_orders' ) ) {
            return;
        }

        $settings = $this->get_settings();
        $days     = max(
            1,
            (int) ( $settings['address_repeat_days'] ?? 30 ),
            (int) ( $settings['ip_repeat_days'] ?? 7 )
        );
        $limit    = 250;
        $page     = 1;

        do {
            $order_ids = wc_get_orders( [
                'date_created' => '>' . ( time() - ( $days * DAY_IN_SECONDS ) ),
                'return'       => 'ids',
                'limit'        => $limit,
                'page'         => $page,
                'orderby'      => 'date',
                'order'        => 'DESC',
            ] );

            if ( ! is_array( $order_ids ) ) {
                break;
            }

            foreach ( $order_ids as $order_id ) {
                $order = wc_get_order( $order_id );
                if ( ! $order instanceof \WC_Order ) {
                    continue;
                }

                $changed = false;
                if ( '' === (string) $order->get_meta( self::META_ADDRESS_HASH, true ) ) {
                    $hash = $this->get_order_address_hash( $order );
                    if ( '' !== $hash ) {
                        $order->update_meta_data( self::META_ADDRESS_HASH, $hash );
                        $changed = true;
                    }
                }

                if ( '' === (string) $order->get_meta( self::META_NORMALIZED_IP, true ) ) {
                    $ip = $this->normalize_ip( $order->get_customer_ip_address() );
                    if ( '' !== $ip ) {
                        $order->update_meta_data( self::META_NORMALIZED_IP, $ip );
                        $changed = true;
                    }
                }

                if ( $changed ) {
                    $order->save_meta_data();
                }
            }

            $page++;
        } while ( count( $order_ids ) === $limit );

        update_option( self::ADDRESS_BACKFILL_OPTION, current_time( 'mysql' ), false );
    }

    private function get_order_address_hash( $order ): string {
        if ( ! $order instanceof \WC_Order ) {
            return '';
        }

        return $this->get_address_hash(
            $order->get_billing_first_name(),
            $order->get_billing_last_name(),
            $order->get_billing_address_1(),
            $order->get_billing_postcode()
        );
    }

    private function normalize_ip( $ip ): string {
        $ip = trim( (string) $ip );
        if ( $ip === '' ) {
            return '';
        }

        if ( strpos( $ip, ',' ) !== false ) {
            $ip = trim( explode( ',', $ip )[0] );
        }

        if ( function_exists( 'inet_pton' ) && function_exists( 'inet_ntop' ) ) {
            $packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- inet_pton emits warnings for malformed user-supplied IP strings.
            if ( false !== $packed ) {
                $normalized = @inet_ntop( $packed ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
                return is_string( $normalized ) ? strtolower( $normalized ) : strtolower( $ip );
            }
        }

        return filter_var( $ip, FILTER_VALIDATE_IP ) ? strtolower( $ip ) : '';
    }

    private function get_order_blacklist_matches( $order, array $settings ): array {
        if ( ! $order instanceof \WC_Order ) {
            return [];
        }

        $ip = (string) $order->get_meta( self::META_NORMALIZED_IP, true );
        if ( '' === $ip ) {
            $ip = $this->normalize_ip( $order->get_customer_ip_address() );
        }

        return $this->get_blacklist_matches(
            $ip,
            (string) $order->get_billing_email(),
            (string) $order->get_billing_phone(),
            $settings
        );
    }

    private function is_current_checkout_blacklisted( array $settings ): bool {
        $ip = class_exists( 'WC_Geolocation' ) ? $this->normalize_ip( \WC_Geolocation::get_ip_address() ) : '';

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce checkout fields are read during checkout validation after WooCommerce's own request handling.
        $email = isset( $_POST['billing_email'] ) ? sanitize_email( wp_unslash( $_POST['billing_email'] ) ) : '';
        $phone = isset( $_POST['billing_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        return ! empty( $this->get_blacklist_matches( $ip, $email, $phone, $settings ) );
    }

    private function get_blacklist_matches( string $ip, string $email, string $phone, array $settings ): array {
        if ( empty( $settings['blacklist_enabled'] ) ) {
            return [];
        }

        $matches = [];
        $ip      = $this->normalize_ip( $ip );
        $email   = strtolower( trim( $email ) );
        $phone   = $this->normalize_phone( $phone );

        if ( '' !== $ip ) {
            foreach ( $this->parse_blacklist( (string) ( $settings['blacklist_ips'] ?? '' ) ) as $entry ) {
                if ( $this->ip_matches_blacklist_entry( $ip, $entry ) ) {
                    $matches[] = 'ip';
                    break;
                }
            }
        }

        if ( '' !== $email ) {
            foreach ( $this->parse_blacklist( (string) ( $settings['blacklist_emails'] ?? '' ) ) as $entry ) {
                if ( $this->email_matches_blacklist_entry( $email, $entry ) ) {
                    $matches[] = 'email';
                    break;
                }
            }
        }

        if ( '' !== $phone ) {
            foreach ( $this->parse_blacklist( (string) ( $settings['blacklist_phones'] ?? '' ) ) as $entry ) {
                if ( $phone === $this->normalize_phone( $entry ) ) {
                    $matches[] = 'phone';
                    break;
                }
            }
        }

        return array_values( array_unique( $matches ) );
    }

    private function parse_blacklist( string $raw ): array {
        $lines = preg_split( '/\r\n|\r|\n/', strtolower( $raw ) );
        if ( ! is_array( $lines ) ) {
            return [];
        }

        return array_values( array_filter( array_map( 'trim', $lines ) ) );
    }

    private function normalize_phone( string $phone ): string {
        return (string) preg_replace( '/\D+/', '', $phone );
    }

    private function email_matches_blacklist_entry( string $email, string $entry ): bool {
        if ( '' === $email || '' === $entry ) {
            return false;
        }

        if ( $email === $entry ) {
            return true;
        }

        return '@' === substr( $entry, 0, 1 ) && strlen( $email ) >= strlen( $entry ) && substr( $email, -strlen( $entry ) ) === $entry;
    }

    private function ip_matches_blacklist_entry( string $ip, string $entry ): bool {
        if ( '' === $ip || '' === $entry ) {
            return false;
        }

        if ( false === strpos( $entry, '/' ) ) {
            return $ip === $this->normalize_ip( $entry );
        }

        [ $range, $bits_raw ] = array_pad( explode( '/', $entry, 2 ), 2, '' );
        $range = $this->normalize_ip( $range );
        if ( '' === $range || ! ctype_digit( $bits_raw ) ) {
            return false;
        }

        $bits = (int) $bits_raw;
        if ( $bits < 0 || $bits > 32 ) {
            return false;
        }

        if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) || ! filter_var( $range, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
            return false;
        }

        $ip_long    = ip2long( $ip );
        $range_long = ip2long( $range );
        if ( false === $ip_long || false === $range_long ) {
            return false;
        }

        $block_size = 2 ** ( 32 - $bits );
        return floor( (float) sprintf( '%u', $ip_long ) / $block_size ) === floor( (float) sprintf( '%u', $range_long ) / $block_size );
    }

    private function is_order_whitelisted( $order, array $settings ): bool {
        if ( empty( $settings['whitelist_enabled'] ) ) {
            return false;
        }

        if ( ! $order instanceof \WC_Order ) {
            return false;
        }

        $user_id = (int) $order->get_user_id();
        $excluded_user_ids = array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) ( $settings['excluded_user_ids'] ?? '' ) ) ) );
        if ( $user_id && in_array( $user_id, $excluded_user_ids, true ) ) {
            return true;
        }

        $email = strtolower( trim( (string) $order->get_billing_email() ) );
        $whitelisted_emails = array_filter( array_map( static fn( $value ) => strtolower( trim( $value ) ), preg_split( '/[\s,]+/', (string) ( $settings['whitelisted_emails'] ?? '' ) ) ) );
        if ( $email && in_array( $email, $whitelisted_emails, true ) ) {
            return true;
        }

        $min_age_days = absint( $settings['min_account_age_days'] ?? 0 );
        if ( $user_id && $min_age_days > 0 ) {
            $user = get_userdata( $user_id );
            if ( $user instanceof \WP_User ) {
                $created = strtotime( (string) $user->user_registered );
                if ( $created && $created <= time() - ( $min_age_days * DAY_IN_SECONDS ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    private function is_current_checkout_whitelisted( array $settings ): bool {
        if ( empty( $settings['whitelist_enabled'] ) ) {
            return false;
        }

        $user_id = get_current_user_id();
        $excluded_user_ids = array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) ( $settings['excluded_user_ids'] ?? '' ) ) ) );
        if ( $user_id && in_array( $user_id, $excluded_user_ids, true ) ) {
            return true;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce checkout fields are read during checkout validation after WooCommerce's own request handling.
        $email = isset( $_POST['billing_email'] ) ? strtolower( sanitize_email( wp_unslash( $_POST['billing_email'] ) ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        $whitelisted_emails = array_filter( array_map( static fn( $value ) => strtolower( trim( $value ) ), preg_split( '/[\s,]+/', (string) ( $settings['whitelisted_emails'] ?? '' ) ) ) );
        if ( $email && in_array( $email, $whitelisted_emails, true ) ) {
            return true;
        }

        $min_age_days = absint( $settings['min_account_age_days'] ?? 0 );
        if ( $user_id && $min_age_days > 0 ) {
            $user = get_userdata( $user_id );
            if ( $user instanceof \WP_User ) {
                $created = strtotime( (string) $user->user_registered );
                return $created && $created <= time() - ( $min_age_days * DAY_IN_SECONDS );
            }
        }

        return false;
    }

    private function has_blacklist_entries( array $settings ): bool {
        return '' !== trim( (string) ( $settings['blacklist_ips'] ?? '' ) )
            || '' !== trim( (string) ( $settings['blacklist_emails'] ?? '' ) )
            || '' !== trim( (string) ( $settings['blacklist_phones'] ?? '' ) );
    }

    private function has_whitelist_entries( array $settings ): bool {
        return '' !== trim( (string) ( $settings['excluded_user_ids'] ?? '' ) )
            || '' !== trim( (string) ( $settings['whitelisted_emails'] ?? '' ) )
            || absint( $settings['min_account_age_days'] ?? 0 ) > 0;
    }

    private function make_flag( string $key, array $payload = [] ): array {
        return [
            'key'     => sanitize_key( $key ),
            'payload' => $payload,
        ];
    }

    private function format_flag( $flag ): string {
        if ( is_string( $flag ) ) {
            return $flag;
        }
        if ( ! is_array( $flag ) ) {
            return '';
        }

        $key     = sanitize_key( $flag['key'] ?? '' );
        $payload = is_array( $flag['payload'] ?? null ) ? $flag['payload'] : [];
        switch ( $key ) {
            case 'address_repeat':
                return sprintf( __( '%2$d orders to the same address in the last %1$d days', 'codela-commerce-toolkit' ), absint( $payload['days'] ?? 0 ), absint( $payload['count'] ?? 0 ) );
            case 'ip_repeat':
                $raw_ip     = (string) ( $payload['ip'] ?? '' );
                $masked_ip  = preg_replace( '/(\d+)$/', '***', $raw_ip );
                $masked_ip  = '' !== $masked_ip ? $masked_ip : $raw_ip;
                return sprintf( __( '%1$d orders from the same IP in the last %2$d days (%3$s)', 'codela-commerce-toolkit' ), absint( $payload['count'] ?? 0 ), absint( $payload['days'] ?? 0 ), $masked_ip );
            case 'min_amount':
                return sprintf( __( 'Amount is below the minimum threshold (%1$s < %2$s)', 'codela-commerce-toolkit' ), wc_price( (float) ( $payload['total'] ?? 0 ), [ 'currency' => (string) ( $payload['currency'] ?? get_woocommerce_currency() ) ] ), wc_price( (float) ( $payload['threshold'] ?? 0 ), [ 'currency' => (string) ( $payload['currency'] ?? get_woocommerce_currency() ) ] ) );
            case 'max_amount':
                return sprintf( __( 'Amount exceeds the maximum threshold (%1$s > %2$s)', 'codela-commerce-toolkit' ), wc_price( (float) ( $payload['total'] ?? 0 ), [ 'currency' => (string) ( $payload['currency'] ?? get_woocommerce_currency() ) ] ), wc_price( (float) ( $payload['threshold'] ?? 0 ), [ 'currency' => (string) ( $payload['currency'] ?? get_woocommerce_currency() ) ] ) );
            case 'blocked_country':
                return sprintf( __( 'Blocked country: %s', 'codela-commerce-toolkit' ), (string) ( $payload['country'] ?? '' ) );
            case 'blacklisted':
                $matches = is_array( $payload['matches'] ?? null ) ? array_map( 'sanitize_key', $payload['matches'] ) : [];
                $labels  = [
                    'ip'    => __( 'IP address', 'codela-commerce-toolkit' ),
                    'email' => __( 'email address', 'codela-commerce-toolkit' ),
                    'phone' => __( 'phone number', 'codela-commerce-toolkit' ),
                ];
                $matched_labels = [];
                foreach ( $matches as $match ) {
                    if ( isset( $labels[ $match ] ) ) {
                        $matched_labels[] = $labels[ $match ];
                    }
                }
                if ( ! empty( $matched_labels ) ) {
                    return sprintf( __( 'Admin blacklist match: %s', 'codela-commerce-toolkit' ), implode( ', ', $matched_labels ) );
                }
                return __( 'Admin blacklist match', 'codela-commerce-toolkit' );
        }

        return '';
    }

    /**
     * Why the store app stops at this order: codes and numbers, said in its own words there.
     * An order from the time before codes were kept brings its finished sentence.
     */
    public static function reasons( \WC_Order $order ): array {
        $reasons = [];
        foreach ( (array) $order->get_meta( self::META_RISK_FLAGS ) as $flag ) {
            if ( is_array( $flag ) && ! empty( $flag['key'] ) ) {
                $more      = (array) ( $flag['payload'] ?? [] );
                $reasons[] = [ 'kind' => sanitize_key( $flag['key'] ) ] + array_filter( [
                    'days'  => absint( $more['days'] ?? 0 ),
                    'count' => absint( $more['count'] ?? 0 ),
                    'limit' => (float) ( $more['threshold'] ?? 0 ),
                    'where' => (string) ( $more['country'] ?? '' ),
                    'on'    => array_values( array_map( 'sanitize_key', (array) ( $more['matches'] ?? [] ) ) ),
                ] );
            } elseif ( is_string( $flag ) && '' !== trim( $flag ) ) {
                $reasons[] = [ 'kind' => 'text', 'text' => trim( wp_strip_all_tags( $flag ) ) ];
            }
        }
        return $reasons;
    }

    /** The owner looked and found nothing wrong: the order goes on from where it stood. */
    public static function clear( \WC_Order $order ): void {
        $order->update_meta_data( self::META_RISK_STATUS, 'clean' );
        $order->save_meta_data();
        $order->add_order_note( __( 'Order protection: checked and marked as clean.', 'codela-commerce-toolkit' ), false, true );
        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'fraud', 'clean', $order->get_id(), [ 'status' => 'clean' ] );
        }
    }

    private function format_flags( $flags ): array {
        if ( ! is_array( $flags ) ) {
            return [];
        }

        return array_values( array_filter( array_map( [ $this, 'format_flag' ], $flags ) ) );
    }

    private function calculate_score_from_post( array $s ): int {
        $score = 0;

        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce checkout fields are read during checkout validation after WooCommerce's own request handling.
        $first_name = isset($_POST['billing_first_name']) ? sanitize_text_field(wp_unslash($_POST['billing_first_name'])) : '';
        $last_name  = isset($_POST['billing_last_name']) ? sanitize_text_field(wp_unslash($_POST['billing_last_name'])) : '';
        $address_1  = isset($_POST['billing_address_1']) ? sanitize_text_field(wp_unslash($_POST['billing_address_1'])) : '';
        $postcode   = isset($_POST['billing_postcode']) ? sanitize_text_field(wp_unslash($_POST['billing_postcode'])) : '';
        $country    = isset($_POST['billing_country']) ? sanitize_text_field(wp_unslash($_POST['billing_country'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ( ! empty( $s['address_repeat_enabled'] ) ) {
            $count = $this->count_orders_by_address( $first_name, $last_name, $address_1, $postcode, (int) $s['address_repeat_days'] );
            if ( (int) $s['address_repeat_score'] > 0 && $count >= (int) $s['address_repeat_count'] ) {
                $score += (int) $s['address_repeat_score'];
            }
        }

        if ( ! empty( $s['ip_repeat_enabled'] ) ) {
            $ip = $this->normalize_ip( \WC_Geolocation::get_ip_address() );
            $count = $this->count_orders_by_ip( $ip, (int) $s['ip_repeat_days'] );
            if ( (int) $s['ip_repeat_score'] > 0 && $ip && $count >= (int) $s['ip_repeat_count'] ) {
                $score += (int) $s['ip_repeat_score'];
            }
        }

        if ( ! empty( $s['min_amount_enabled'] ) || ! empty( $s['max_amount_enabled'] ) ) {
            $total = (float) WC()->cart->total;
            
            if ( ! empty( $s['min_amount_enabled'] ) && (int) $s['min_amount_score'] > 0 && (float) $s['min_amount'] > 0 && $total < (float) $s['min_amount'] && $total > 0 ) {
                $score += (int) $s['min_amount_score'];
            }
            if ( ! empty( $s['max_amount_enabled'] ) && (int) $s['max_amount_score'] > 0 && (float) $s['max_amount'] > 0 && $total > (float) $s['max_amount'] ) {
                $score += (int) $s['max_amount_score'];
            }
        }

        if ( ! empty( $s['blocked_countries_enabled'] ) && ! empty( $s['blocked_countries'] ) ) {
            $blocked = array_map( 'strtoupper', array_map( 'trim', explode( ',', $s['blocked_countries'] ) ) );
            if ( (int) $s['blocked_countries_score'] > 0 && $country && in_array( strtoupper($country), $blocked, true ) ) {
                $score += (int) $s['blocked_countries_score'];
            }
        }

        return min( 100, $score );
    }

    private function count_orders_by_address( $first_name, $last_name, $address_1, $postcode, $days, $exclude_order_id = 0 ) {
        $hash = $this->get_address_hash( $first_name, $last_name, $address_1, $postcode );
        if ( '' === $hash ) {
            return 0;
        }

        // Cache for pre-order checkout calls (no exclude_order_id) to avoid repeated DB hits per request.
        $cache_key = 'codela_fraud_addr_' . substr( $hash, 0, 16 ) . '_' . $days;
        if ( 0 === $exclude_order_id ) {
            $cached = get_transient( $cache_key );
            if ( false !== $cached ) {
                return (int) $cached;
            }
        }

        $args = [
            'date_created' => '>' . ( time() - ( $days * DAY_IN_SECONDS ) ),
            'return'       => 'ids',
            'limit'        => -1,
            'meta_key'     => self::META_ADDRESS_HASH, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- meta_key is the only WC API to query orders by address hash; indexed by WooCommerce.
            'meta_value'   => $hash, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required companion to meta_key; no alternative filtering API exists.
            'meta_compare' => '=',
        ];

        if ( $exclude_order_id ) {
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- The current order must be excluded from duplicate-address checks.
            $args['exclude'] = [ $exclude_order_id ];
        }

        $orders = wc_get_orders( $args );
        $count  = is_array( $orders ) ? count( $orders ) : 0;

        if ( 0 === $exclude_order_id ) {
            set_transient( $cache_key, $count, 5 * MINUTE_IN_SECONDS );
        }

        return $count;
    }

    private function count_orders_by_ip( $ip, $days, $exclude_order_id = 0 ) {
        $ip = $this->normalize_ip( $ip );
        if ( empty( $ip ) ) {
            return 0;
        }

        $cache_key = 'codela_fraud_ip_' . substr( md5( $ip ), 0, 16 ) . '_' . $days;
        if ( 0 === $exclude_order_id ) {
            $cached = get_transient( $cache_key );
            if ( false !== $cached ) {
                return (int) $cached;
            }
        }

        $args = [
            'date_created' => '>' . ( time() - ( $days * DAY_IN_SECONDS ) ),
            'return'       => 'ids',
            'limit'        => -1,
            'meta_key'     => self::META_NORMALIZED_IP, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- meta_key is the only WC API to query orders by IP; indexed by WooCommerce.
            'meta_value'   => $ip, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required companion to meta_key; no alternative filtering API exists.
            'meta_compare' => '=',
        ];

        if ( $exclude_order_id ) {
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- The current order must be excluded from duplicate-IP checks.
            $args['exclude'] = [ $exclude_order_id ];
        }

        $orders = wc_get_orders( $args );
        $count  = is_array( $orders ) ? count( $orders ) : 0;

        if ( 0 === $exclude_order_id ) {
            set_transient( $cache_key, $count, 5 * MINUTE_IN_SECONDS );
        }

        return $count;
    }

    /**
     * Admin Bildirim Motoru
     */
    private function notify_admin( $order, int $score, array $flags, array $s ) {
        if ( ! $order instanceof \WC_Order ) {
            return;
        }

        $order_id = $order->get_id();
        $event_id = 'fraud_alert_' . $order_id . '_' . md5( (string) $score . ':' . wp_json_encode( $flags ) );
        $cooldown_key = 'codela_fraud_notify_' . md5( $event_id );
        if ( get_transient( $cooldown_key ) ) {
            return;
        }
        set_transient( $cooldown_key, 1, 5 * MINUTE_IN_SECONDS );

        $formatted_flags = $this->format_flags( $flags );
        if ( empty( $formatted_flags ) ) {
            $formatted_flags = array_values( array_filter( array_map( static fn( $flag ) => is_scalar( $flag ) ? (string) $flag : '', $flags ) ) );
        }
        $flags_str = implode( ', ', $formatted_flags );
        $subject = sprintf( __( '[%1$s] Suspicious Order Detected: #%2$s', 'codela-commerce-toolkit' ), get_bloginfo( 'name' ), $order->get_order_number() );
        $message = sprintf( __( "Order No: #%1\$s\nRisk Score: %2\$d\nReasons: %3\$s\n\nPlease log in to the admin panel to review it.", 'codela-commerce-toolkit' ), $order->get_order_number(), $score, $flags_str );

        $admin_email = $this->get_admin_email_recipient( $s );
        if ( ! empty( $s['notify_admin_email'] ) && ! empty( $admin_email ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            \Codela\Modules\Notifications\Module::notify([
                'channel'        => 'email',
                'to'             => $admin_email,
                'subject'        => $subject,
                'message'        => $message,
                'source'         => 'fraud / admin',
                'order_id'       => $order_id,
                'recipient_type' => 'admin',
                'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                'event_id'       => $event_id . '_email',
            ]);
        }

        if ( ! empty( $s['notify_admin_whatsapp'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $wa_settings = function_exists( 'codela_get_whatsapp_settings' ) ? codela_get_whatsapp_settings( [] ) : [];
            $admin_wa = $wa_settings['admin_phone'] ?? '';
            if ( $admin_wa ) {
                $msg = sprintf( 'Suspicious order (Fraud)' . "\n" . 'Order No: #%1$s' . "\n" . 'Risk Score: %2$d' . "\n" . 'Reasons: %3$s', $order->get_order_number(), $score, $flags_str );
                \Codela\Modules\Notifications\Module::notify([
                    'channel'        => 'whatsapp',
                    'to'             => $admin_wa,
                    'message'        => $msg,
                    'source'         => 'fraud / admin',
                    'order_id'       => $order_id,
                    'recipient_type' => 'admin',
                    'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                    'event_id'       => $event_id . '_whatsapp',
                ]);
            }
        }

        if ( ! empty( $s['notify_admin_sms'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $admin_sms = $this->get_admin_sms_recipient( $s );
            if ( $admin_sms ) {
                $msg = sprintf( 'Suspicious order! No: #%1$s, Risk Score: %2$d, Reason: %3$s', $order->get_order_number(), $score, mb_strimwidth( $flags_str, 0, 50, '...' ) );
                \Codela\Modules\Notifications\Module::notify([
                    'channel'        => 'sms',
                    'to'             => $admin_sms,
                    'message'        => $msg,
                    'source'         => 'fraud / admin',
                    'order_id'       => $order_id,
                    'recipient_type' => 'admin',
                    'recipient_name' => __( 'Admin', 'codela-commerce-toolkit' ),
                    'event_id'       => $event_id . '_sms',
                ]);
            }
        }
    }

    private function get_admin_email_recipient( array $settings ): string {
        $admin_email = sanitize_email( (string) get_option( 'admin_email', '' ) );
        if ( '' !== $admin_email ) {
            return $admin_email;
        }

        return sanitize_email( (string) ( $settings['admin_email'] ?? '' ) );
    }

    private function get_admin_sms_recipient( array $settings ): string {
        $sms_settings = function_exists( 'codela_b64_unserialize' )
            ? codela_b64_unserialize( get_option( 'codela_sms_settings', null ) )
            : [];
        $sms_settings = is_array( $sms_settings ) ? $sms_settings : [];

        $admin_sms = (string) preg_replace( '/[^0-9+]/', '', (string) ( \Codela\Includes\SharedFields::read( 'sms', (array) $sms_settings )['admin_phone'] ?? '' ) );
        if ( '' !== $admin_sms ) {
            return $admin_sms;
        }

        return (string) preg_replace( '/[^0-9+]/', '', (string) ( $settings['admin_sms'] ?? '' ) );
    }

    private function apply_fraud_status_change( int $order_id, string $target_status ) {
        $target_status = sanitize_key( $target_status );
        if ( $order_id <= 0 || ! in_array( $target_status, [ 'clean', 'review', 'blocked' ], true ) ) {
            return new \WP_Error( 'invalid_fraud_status', __( 'Fraud action requires a valid order and fraud status.', 'codela-commerce-toolkit' ) );
        }

        if ( ! function_exists( 'wc_get_order' ) ) {
            return new \WP_Error( 'missing_woocommerce', __( 'WooCommerce order access is not available for this fraud action.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'invalid_order', __( 'Order could not be found for this fraud action.', 'codela-commerce-toolkit' ) );
        }

        $order->update_meta_data( self::META_RISK_STATUS, $target_status );
        $order->save_meta_data();
        if ( 'blocked' === $target_status ) {
            $settings = $this->get_settings();
            $new_status = in_array( $settings['action_on_block'] ?? 'on-hold', [ 'cancelled', 'failed' ], true ) ? $settings['action_on_block'] : 'on-hold';
            if ( $order->get_status() !== $new_status ) {
                $order->update_status(
                    $new_status,
                    __( 'Codela Fraud: order status changed because fraud status was set to blocked.', 'codela-commerce-toolkit' ),
                    false
                );
            }
        }
        $order->add_order_note(
            sprintf(
                /* translators: %s: fraud status */
                __( 'Codela Fraud: status set by canvas automation to %s.', 'codela-commerce-toolkit' ),
                $target_status
            ),
            false
        );

        return [
            'order_id' => $order_id,
            'status'   => $target_status,
        ];
    }

    private function send_fraud_admin_alert_now( int $order_id ) {
        if ( $order_id <= 0 ) {
            return new \WP_Error( 'invalid_order', __( 'Fraud admin alert action requires a valid order id.', 'codela-commerce-toolkit' ) );
        }

        if ( ! function_exists( 'wc_get_order' ) ) {
            return new \WP_Error( 'missing_woocommerce', __( 'WooCommerce order access is not available for this fraud action.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return new \WP_Error( 'invalid_order', __( 'Order could not be found for this fraud action.', 'codela-commerce-toolkit' ) );
        }

        $settings = $this->get_settings();
        if ( empty( $settings['notify_admin_email'] ) && empty( $settings['notify_admin_whatsapp'] ) && empty( $settings['notify_admin_sms'] ) ) {
            return new \WP_Error( 'fraud_notifications_disabled', __( 'Fraud admin alert action requires at least one enabled admin notification channel.', 'codela-commerce-toolkit' ) );
        }

        $score = (int) $order->get_meta( self::META_RISK_SCORE, true );
        $flags = $order->get_meta( self::META_RISK_FLAGS, true );

        if ( is_string( $flags ) ) {
            $decoded = json_decode( $flags, true );
            if ( is_array( $decoded ) ) {
                $flags = $decoded;
            } else {
                $flags = array_filter( array_map( 'trim', explode( ',', $flags ) ) );
            }
        }

        if ( ! is_array( $flags ) ) {
            $flags = [];
        }

        $this->notify_admin( $order, $score, $flags, $settings );

        $order->add_order_note( __( 'Codela Fraud: admin alert sent manually by canvas automation.', 'codela-commerce-toolkit' ), false );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'fraud', 'canvas_admin_alert_sent', $order_id, [
                'title'    => __( 'Fraud admin alert sent by canvas automation.', 'codela-commerce-toolkit' ),
                'severity' => 'info',
                'category' => 'risk',
                'status'   => 'queued',
                'score'    => $score,
                'flags'    => $flags,
            ] );
        }

        return [
            'order_id' => $order_id,
            'score'    => $score,
            'flags'    => $flags,
        ];
    }

    public function handle_canvas_fraud_status_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $target_status = sanitize_key( (string) ( $node['target_status'] ?? '' ) );

        if ( $order_id <= 0 || '' === $target_status ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Fraud status action requires both an order payload and target status.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->apply_fraud_status_change( $order_id, $target_status );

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
                /* translators: %s: fraud status */
                __( 'Fraud status updated: %s', 'codela-commerce-toolkit' ),
                ucfirst( $target_status )
            ),
            200
        );
    }

    public function handle_canvas_fraud_notify_admin_now_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Fraud admin alert action requires an order payload.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->send_fraud_admin_alert_now( $order_id );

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
            __( 'Fraud admin alert sent for the linked order.', 'codela-commerce-toolkit' ),
            200
        );
    }

    public function handle_delete_entry(): void {
        check_admin_referer( 'codela_fraud_delete' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }

        $del_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        if ( $del_id ) {
            $order = wc_get_order( $del_id );
            if ( $order ) {
                $order->delete_meta_data( '_codela_fraud_score' );
                $order->delete_meta_data( '_codela_fraud_status' );
                $order->delete_meta_data( '_codela_fraud_flags' );
                $order->delete_meta_data( '_codela_address_hash' );
                $order->delete_meta_data( '_codela_customer_ip_normalized' );
                $order->save();
            }
        }

        wp_safe_redirect(
            add_query_arg(
                [ 'page' => 'codela-commerce-toolkit', 'view' => 'brain', 'tab' => 'fraud', 'deleted' => '1', '_wpnonce' => wp_create_nonce( 'codela_fraud_manage_view' ) ],
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    public function ajax_update_status() {
        check_ajax_referer( 'codela_fraud_ajax', 'nonce' );
        if ( ! current_user_can( 'manage_woocommerce' ) ) wp_send_json_error( 'Unauthorized access.' );

        $order_id   = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        $new_status = sanitize_key( wp_unslash( $_POST['status'] ?? '' ) );

        if ( ! $order_id || ! in_array( $new_status, [ 'clean', 'review', 'blocked' ], true ) ) {
            wp_send_json_error( __( 'Invalid parameter.', 'codela-commerce-toolkit' ) );
        }

        $result = $this->apply_fraud_status_change( $order_id, $new_status );
        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }
        wp_send_json_success( [ 'status' => $new_status ] );
    }

    public function add_order_meta_box() {
        \Codela\Includes\AdminOrderPanel::register_section(
            'fraud',
            static fn() => __( 'Risk Score', 'codela-commerce-toolkit' ),
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>',
            5,
            [ $this, 'render_order_meta_box' ]
        );
    }
    
    public function render_order_meta_box( $post_or_order ) {
        $order_id = $post_or_order instanceof \WP_Post
            ? $post_or_order->ID
            : ( method_exists( $post_or_order, 'get_id' ) ? $post_or_order->get_id() : (int)($post_or_order->ID ?? 0) );

        $order  = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
        $this->render_risk_panel( $order, $order_id );
    }

    /** Real order risk panel; preview supplies an unsaved sample order. */
    private function render_risk_panel( $order, int $order_id ): void {
		$score  = $order ? $order->get_meta( self::META_RISK_SCORE, true ) : '';
		$flags  = $order ? $order->get_meta( self::META_RISK_FLAGS, true ) : [];
		$status = $order ? $order->get_meta( self::META_RISK_STATUS, true ) : '';

        $score  = $score !== '' ? (int) $score : 0;
        $flags  = $this->format_flags( is_array( $flags ) ? $flags : [] );
        $status = $status ?: 'clean';
        $nonce  = wp_create_nonce( 'codela_fraud_ajax' );

        $cfg = [
            'clean'   => [ 'bg' => '#f0fdf4', 'border' => '#bbf7d0', 'text' => '#166534', 'bar' => '#22c55e', 'icon' => 'check-circle', 'label' => __( 'Safe', 'codela-commerce-toolkit' ) ],
            'review'  => [ 'bg' => '#fffbeb', 'border' => '#fde68a', 'text' => '#92400e', 'bar' => '#f59e0b', 'icon' => 'alert-circle', 'label' => __( 'Suspicious', 'codela-commerce-toolkit' ) ],
            'blocked' => [ 'bg' => '#fef2f2', 'border' => '#fecaca', 'text' => '#991b1b', 'bar' => '#ef4444', 'icon' => 'x-circle', 'label' => __( 'Risky', 'codela-commerce-toolkit' ) ],
        ];
        $current = $cfg[$status] ?? $cfg['clean'];
        
        $bar_width   = min( 100, max( 0, $score ) );
        $card_summary = sprintf(
            '%1$s %2$d (%3$s)',
            __( 'Score:', 'codela-commerce-toolkit' ),
            $score,
            $current['label']
        );
        $needs_attention = in_array( $status, [ 'review', 'blocked' ], true );
        ?>

        <?php codela_enqueue_inline_style( 'codela-inline-style-1fcc7ba4c8', codela_capture_output( static function() { ?>.cdl-fraud-widget { display: flex; flex-direction: column; gap: 16px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
            .cdl-fraud-hero { display: flex; flex-direction: column; gap: 12px; padding: 14px 16px; border-radius: 12px; border: 1px solid; transition: all 0.3s ease; }
            .cdl-fraud-hero-top { display: flex; justify-content: space-between; align-items: center; }
            .cdl-fraud-score-group { display: flex; align-items: baseline; gap: 4px; }
            .cdl-fraud-score-val { font-size: 32px; font-weight: 800; line-height: 1; letter-spacing: -0.03em; }
            .cdl-fraud-score-max { font-size: 13px; font-weight: 600; opacity: 0.5; }
            .cdl-fraud-status-badge { display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; padding: 5px 12px; border-radius: 99px; background: rgba(255,255,255,0.6); box-shadow: 0 1px 2px rgba(0,0,0,0.05); }
            .cdl-fraud-meter { height: 6px; background: rgba(0,0,0,0.08); border-radius: 99px; overflow: hidden; width: 100%; position: relative; }
            .cdl-fraud-meter-fill { height: 100%; border-radius: 99px; transition: width 0.6s cubic-bezier(0.22, 1, 0.36, 1); }
            .cdl-fraud-flag-list { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
            .cdl-fraud-flag-item { display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; background: rgba(255,255,255,0.5); border: 1px solid rgba(0,0,0,0.05); border-radius: 8px; font-size: 11.5px; font-weight: 500; color: #475569; line-height: 1.4; box-shadow: 0 1px 2px rgba(0,0,0,0.02); }
            .cdl-fraud-flag-item svg { flex-shrink: 0; color: #f59e0b; margin-top: 2px; }
            .cdl-seg-control { display: flex; background: rgba(0,0,0,0.06); padding: 4px; border-radius: 10px; position: relative; box-shadow: inset 0 1px 2px rgba(0,0,0,0.04); }
            .cdl-seg-control input[type="radio"] { opacity: 0; position: absolute; width: 0; height: 0; margin: 0; }
            .cdl-seg-btn { flex: 1; text-align: center; padding: 7px 0; font-size: 12px; font-weight: 600; color: #64748b; border-radius: 7px; cursor: pointer; transition: all 0.2s ease; z-index: 1; display: flex; align-items: center; justify-content: center; gap: 6px; margin: 0; }
            .cdl-seg-control input[type="radio"]:checked + .cdl-seg-btn { background: #ffffff; color: #0f172a; box-shadow: 0 1px 3px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06); }
            .cdl-seg-control input[type="radio"]:focus-visible + .cdl-seg-btn { outline: 2px solid #0866fe; outline-offset: -2px; }
            .cdl-fraud-saving { font-size: 11px; color: #10b981; font-weight: 600; text-align: center; opacity: 0; transition: opacity 0.2s; height: 14px; }
            .cdl-fraud-saving.is-visible { opacity: 1; }<?php } )  ); ?>

        <div
            class="cdl-fraud-widget"
            data-card-summary="<?php echo esc_attr( $card_summary ); ?>"
            data-needs-attention="<?php echo esc_attr( $needs_attention ? '1' : '0' ); ?>"
        >
            <div class="cdl-fraud-hero" style="background: <?php echo esc_attr( $current['bg'] ); ?>; border-color: <?php echo esc_attr( $current['border'] ); ?>; color: <?php echo esc_attr( $current['text'] ); ?>;">
                <div class="cdl-fraud-hero-top">
                    <div class="cdl-fraud-score-group">
                        <span class="cdl-fraud-score-val"><?php echo esc_html( (string) $score ); ?></span>
                        <span class="cdl-fraud-score-max">/100</span>
                    </div>
                    <div class="cdl-fraud-status-badge">
                        <?php echo wp_kses_post( codela_render_icon( $current['icon'] ) ); ?>
                        <?php echo esc_html( $current['label'] ); ?>
                    </div>
                </div>
                <div class="cdl-fraud-meter">
                    <div class="cdl-fraud-meter-fill" style="width: <?php echo esc_attr( $bar_width ); ?>%; background: <?php echo esc_attr( $current['bar'] ); ?>;"></div>
                </div>
            </div>

            <?php if ( ! empty( $flags ) ) : ?>
            <ul class="cdl-fraud-flag-list">
                <?php foreach ( $flags as $flag ) : ?>
                <li class="cdl-fraud-flag-item">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                    <span><?php echo esc_html( $flag ); ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php elseif ( $score === 0 ) : ?>
            <div class="cdl-fraud-flag-item" style="opacity: 0.7; justify-content: center; background: transparent; border: 1px dashed rgba(0,0,0,0.1);">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:#94a3b8;"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                <span style="color:#64748b;"><?php esc_html_e( 'The system has not detected any risk for this order yet.', 'codela-commerce-toolkit' ); ?></span>
            </div>
            <?php endif; ?>

            <div style="display: flex; flex-direction: column; gap: 6px;">
                <label style="font-size: 11px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: 0.05em; padding-left: 2px;">
                    <?php esc_html_e( 'Manual Analysis Decision', 'codela-commerce-toolkit' ); ?>
                </label>
                
                <div class="cdl-seg-control" id="cdl-fraud-seg-<?php echo esc_attr( (string) $order_id ); ?>">
                    <input type="radio" name="codela_fraud_status" id="sts-clean-<?php echo esc_attr( (string) $order_id ); ?>" value="clean" <?php checked( $status, 'clean' ); ?>>
                    <label class="cdl-seg-btn" for="sts-clean-<?php echo esc_attr( (string) $order_id ); ?>"><?php esc_html_e( 'Safe', 'codela-commerce-toolkit' ); ?></label>

                    <input type="radio" name="codela_fraud_status" id="sts-review-<?php echo esc_attr( (string) $order_id ); ?>" value="review" <?php checked( $status, 'review' ); ?>>
                    <label class="cdl-seg-btn" for="sts-review-<?php echo esc_attr( (string) $order_id ); ?>"><?php esc_html_e( 'Suspicious', 'codela-commerce-toolkit' ); ?></label>

                    <input type="radio" name="codela_fraud_status" id="sts-blocked-<?php echo esc_attr( (string) $order_id ); ?>" value="blocked" <?php checked( $status, 'blocked' ); ?>>
                    <label class="cdl-seg-btn" for="sts-blocked-<?php echo esc_attr( (string) $order_id ); ?>"><?php esc_html_e( 'Risky', 'codela-commerce-toolkit' ); ?></label>
                </div>
                
                <div id="cdl-fraud-save-<?php echo esc_attr( (string) $order_id ); ?>" class="cdl-fraud-saving"><?php esc_html_e( 'Status updated', 'codela-commerce-toolkit' ); ?></div>
            </div>

        </div>

        <?php codela_enqueue_inline_script( 'codela-inline-script-c87175210e', codela_capture_output( function() use ( $nonce, $order_id ) { ?>(function(){
            var container = document.getElementById('cdl-fraud-seg-<?php echo esc_js( (string) $order_id ); ?>');
            if (!container) return;
            
            var inputs = container.querySelectorAll('input[type="radio"]');
            var msg = document.getElementById('cdl-fraud-save-<?php echo esc_js( (string) $order_id ); ?>');
            
            inputs.forEach(function(input) {
                input.addEventListener('change', function() {
                    if (!this.checked) return;
                    
                    var fd = new FormData();
                    fd.append('action', 'codela_fraud_update_status');
                    fd.append('nonce', '<?php echo esc_js($nonce); ?>');
                    fd.append('order_id', '<?php echo esc_js($order_id); ?>');
                    fd.append('status', this.value);
                    
                    msg.textContent = '<?php echo esc_js( __( 'Updating...', 'codela-commerce-toolkit' ) ); ?>';
                    msg.style.color = '#64748b';
                    msg.classList.add('is-visible');

                    fetch('<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>', { method: 'POST', body: fd })
                        .then(function(r){ return r.json(); })
                        .then(function(d){
                            if (d.success) {
                                msg.textContent = '<?php echo esc_js( __( 'Status updated', 'codela-commerce-toolkit' ) ); ?>';
                                msg.style.color = '#10b981';
                                setTimeout(function(){ msg.classList.remove('is-visible'); }, 2000);
                            } else {
                                msg.textContent = '<?php echo esc_js( __( 'An error occurred', 'codela-commerce-toolkit' ) ); ?>';
                                msg.style.color = '#ef4444';
                                setTimeout(function(){ msg.classList.remove('is-visible'); }, 3000);
                            }
                        });
                });
            });
        }());<?php } )  ); ?>
        <?php
    }

    public function preview_markup( $order ): string {
        return codela_capture_output( function() use ( $order ) {
            $this->render_risk_panel( $order, 0 );
        } );
    }

    // GDPR privacy tools integration

    public function register_privacy_exporter( array $exporters ): array {
        $exporters['codela-fraud'] = [
            'exporter_friendly_name' => __( 'Codela Fraud Protection', 'codela-commerce-toolkit' ),
            'callback'               => [ $this, 'privacy_export_fraud_data' ],
        ];
        return $exporters;
    }

    public function register_privacy_eraser( array $erasers ): array {
        $erasers['codela-fraud'] = [
            'eraser_friendly_name' => __( 'Codela Fraud Protection', 'codela-commerce-toolkit' ),
            'callback'             => [ $this, 'privacy_erase_fraud_data' ],
        ];
        return $erasers;
    }

    public function privacy_export_fraud_data( string $email_address, int $page = 1 ): array {
        if ( ! function_exists( 'wc_get_orders' ) ) {
            return [ 'data' => [], 'done' => true ];
        }

        $orders = wc_get_orders( [
            'billing_email' => $email_address,
            'limit'         => 500,
        ] );

        $data = [];
        foreach ( $orders as $order ) {
            if ( ! $order instanceof \WC_Order ) {
                continue;
            }
            $score = $order->get_meta( self::META_RISK_SCORE, true );
            if ( '' === $score ) {
                continue;
            }
            $status     = $order->get_meta( self::META_RISK_STATUS, true );
            $flags_raw  = $order->get_meta( self::META_RISK_FLAGS, true );
            $flags_text = is_array( $flags_raw ) ? $this->format_flags( $flags_raw ) : [];

            $data[] = [
                'group_id'    => 'codela-fraud-orders',
                'group_label' => __( 'Codela Fraud Protection — Order Risk Data', 'codela-commerce-toolkit' ),
                'item_id'     => 'order-fraud-' . $order->get_id(),
                'data'        => [
                    [ 'name' => __( 'Order ID', 'codela-commerce-toolkit' ),    'value' => $order->get_id() ],
                    [ 'name' => __( 'Risk Score', 'codela-commerce-toolkit' ),  'value' => (int) $score ],
                    [ 'name' => __( 'Risk Status', 'codela-commerce-toolkit' ), 'value' => $status ?: 'clean' ],
                    [ 'name' => __( 'Risk Flags', 'codela-commerce-toolkit' ),  'value' => implode( '; ', $flags_text ) ],
                ],
            ];
        }

        return [ 'data' => $data, 'done' => true ];
    }

    public function privacy_erase_fraud_data( string $email_address, int $page = 1 ): array {
        if ( ! function_exists( 'wc_get_orders' ) ) {
            return [ 'items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true ];
        }

        $orders  = wc_get_orders( [
            'billing_email' => $email_address,
            'limit'         => 500,
        ] );
        $removed = false;

        foreach ( $orders as $order ) {
            if ( ! $order instanceof \WC_Order ) {
                continue;
            }
            $changed = false;

            // Erase IP address (PII) — score and status are retained as fraud audit trail.
            if ( '' !== $order->get_meta( self::META_NORMALIZED_IP, true ) ) {
                $order->delete_meta_data( self::META_NORMALIZED_IP );
                $changed = true;
            }

            // Erase address hash (derived from PII billing fields).
            if ( '' !== $order->get_meta( self::META_ADDRESS_HASH, true ) ) {
                $order->delete_meta_data( self::META_ADDRESS_HASH );
                $changed = true;
            }

            // Redact IP value from ip_repeat flags while preserving the flag structure.
            $flags = $order->get_meta( self::META_RISK_FLAGS, true );
            if ( is_array( $flags ) ) {
                $flags_changed = false;
                foreach ( $flags as &$flag ) {
                    if ( is_array( $flag ) && 'ip_repeat' === ( $flag['key'] ?? '' ) && isset( $flag['payload']['ip'] ) ) {
                        unset( $flag['payload']['ip'] );
                        $flags_changed = true;
                    }
                }
                unset( $flag );
                if ( $flags_changed ) {
                    $order->update_meta_data( self::META_RISK_FLAGS, $flags );
                    $changed = true;
                }
            }

            if ( $changed ) {
                $order->save_meta_data();
                $removed = true;
            }
        }

        $has_orders = ! empty( $orders );
        return [
            'items_removed'  => $removed,
            'items_retained' => $has_orders,
            'messages'       => $has_orders
                ? [ __( 'Fraud risk scores and decision flags are retained as part of the order audit trail. IP address and address hash have been erased.', 'codela-commerce-toolkit' ) ]
                : [],
            'done'           => true,
        ];
    }
}

