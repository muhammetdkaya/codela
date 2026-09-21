<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment -- Placeholder usage is self-evident in compact admin and advisory messages.
namespace Codela\System\CodelaBrain\Providers;

use Codela\System\CodelaBrain\Brain;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class NotificationsAdvisoryProvider {

    public static function get_tasks(): array {
        if ( ! Brain::can_use_manage_module( 'notifications' ) ) {
            return [];
        }

        $logs = self::get_failed_logs();
        if ( empty( $logs ) ) {
            return [];
        }

        $groups = self::group_logs( $logs );
        uasort(
            $groups,
            static function( array $a, array $b ): int {
                $a_score = absint( $a['last_day_count'] ?? 0 ) + absint( $a['count'] ?? 0 );
                $b_score = absint( $b['last_day_count'] ?? 0 ) + absint( $b['count'] ?? 0 );
                if ( $a_score === $b_score ) {
                    return absint( $b['last_ts'] ?? 0 ) <=> absint( $a['last_ts'] ?? 0 );
                }

                return $b_score <=> $a_score;
            }
        );

        $tasks = [];
        foreach ( $groups as $group ) {
            $task = self::build_task( $group );
            if ( Brain::is_task_resolved( (string) ( $task['id'] ?? '' ), $task ) ) {
                continue;
            }

            $tasks[] = $task;
            if ( count( $tasks ) >= 3 ) {
                break;
            }
        }

        return $tasks;
    }

    private static function get_failed_logs(): array {
        if ( ! class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            return [];
        }

        $since = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
        $rows  = \Codela\Modules\Notifications\Module::get_recent_log_rows( [
            'success'   => false,
            'since_gmt' => $since,
            'limit'     => 200,
        ] );

        if ( empty( $rows ) ) {
            return [];
        }

        foreach ( $rows as &$row ) {
            $row['ID']            = absint( $row['id'] ?? 0 );
            $row['post_title']    = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
            $row['post_content']  = (string) ( $row['message'] ?? '' );
            $row['post_date_gmt'] = (string) ( $row['created_at_gmt'] ?? '' );
            $row['post_date']     = (string) ( $row['created_at'] ?? '' );
            $row['channel']       = sanitize_key( (string) ( $row['channel'] ?? '' ) );
            $row['source']        = sanitize_key( (string) ( $row['source'] ?? '' ) );
            $row['recipient']     = sanitize_text_field( (string) ( $row['recipient_masked'] ?? '' ) );
            $row['error']         = sanitize_text_field( (string) ( $row['error'] ?? '' ) );
            $row['timestamp']     = self::parse_time( (string) ( $row['created_at_gmt'] ?? ( $row['created_at'] ?? '' ) ) );
        }
        unset( $row );

        return self::remove_recovered_failures( $rows );
    }

    private static function remove_recovered_failures( array $rows ): array {
        $success_cutoffs = self::get_success_cutoffs();
        if ( empty( $success_cutoffs ) ) {
            return $rows;
        }

        return array_values(
            array_filter(
                $rows,
                static function( array $row ) use ( $success_cutoffs ): bool {
                    $channel    = sanitize_key( (string) ( $row['channel'] ?? '' ) );
                    $source     = sanitize_key( (string) ( $row['source'] ?? '' ) );
                    $timestamp  = absint( $row['timestamp'] ?? 0 );
                    $root_cause = self::get_root_cause_key( $channel, (string) ( $row['error'] ?? '' ) );

                    if ( $timestamp <= 0 || ! self::is_recoverable_provider_issue( $root_cause ) ) {
                        return true;
                    }

                    $keys = [
                        $channel . '|' . $source,
                        $channel . '|*',
                    ];
                    foreach ( $keys as $key ) {
                        if ( ! empty( $success_cutoffs[ $key ] ) && absint( $success_cutoffs[ $key ] ) > $timestamp ) {
                            return false;
                        }
                    }

                    return true;
                }
            )
        );
    }

    private static function get_success_cutoffs(): array {
        if ( ! class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            return [];
        }

        $since = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
        $rows  = \Codela\Modules\Notifications\Module::get_recent_log_rows( [
            'success'   => true,
            'since_gmt' => $since,
            'limit'     => 200,
        ] );

        if ( empty( $rows ) ) {
            return [];
        }

        $cutoffs = [];
        foreach ( $rows as $row ) {
            $channel   = sanitize_key( (string) ( $row['channel'] ?? '' ) );
            $source    = sanitize_key( (string) ( $row['source'] ?? '' ) );
            $timestamp = self::parse_time( (string) ( $row['created_at_gmt'] ?? ( $row['created_at'] ?? '' ) ) );

            if ( '' === $channel || $timestamp <= 0 ) {
                continue;
            }

            $channel_key = $channel . '|*';
            $source_key  = $channel . '|' . $source;
            $cutoffs[ $channel_key ] = max( absint( $cutoffs[ $channel_key ] ?? 0 ), $timestamp );
            $cutoffs[ $source_key ]  = max( absint( $cutoffs[ $source_key ] ?? 0 ), $timestamp );
        }

        return $cutoffs;
    }

    private static function is_recoverable_provider_issue( string $root_cause ): bool {
        return in_array(
            sanitize_key( $root_cause ),
            [ 'provider_auth', 'provider_delivery', 'channel_unavailable', 'unknown_failure', 'email_delivery', 'rate_limited' ],
            true
        );
    }

    private static function group_logs( array $logs ): array {
        $groups = [];

        foreach ( $logs as $log ) {
            $channel    = sanitize_key( (string) ( $log['channel'] ?? '' ) );
            $source     = sanitize_key( (string) ( $log['source'] ?? '' ) );
            $error      = (string) ( $log['error'] ?? '' );
            $root_cause = self::get_root_cause_key( $channel, $error );
            $group_key  = sanitize_key( 'brain_notifications_' . $root_cause . '_' . $channel . '_' . $source );
            $timestamp  = self::parse_time( (string) ( $log['post_date_gmt'] ?? ( $log['post_date'] ?? '' ) ) );

            if ( ! isset( $groups[ $group_key ] ) ) {
                $groups[ $group_key ] = [
                    'key'             => $group_key,
                    'root_cause'      => $root_cause,
                    'channel'         => '' !== $channel ? $channel : 'unknown',
                    'source'          => '' !== $source ? $source : 'general',
                    'count'           => 0,
                    'last_hour_count' => 0,
                    'last_day_count'  => 0,
                    'first_ts'        => 0,
                    'last_ts'         => 0,
                    'errors'          => [],
                    'recipients'      => [],
                    'last_log'        => $log,
                ];
            }

            $groups[ $group_key ]['count']++;
            $groups[ $group_key ]['errors'][]     = $error;
            $groups[ $group_key ]['recipients'][] = (string) ( $log['recipient'] ?? '' );

            if ( $timestamp > 0 ) {
                $groups[ $group_key ]['first_ts'] = 0 === absint( $groups[ $group_key ]['first_ts'] )
                    ? $timestamp
                    : min( absint( $groups[ $group_key ]['first_ts'] ), $timestamp );
                $groups[ $group_key ]['last_ts']  = max( absint( $groups[ $group_key ]['last_ts'] ), $timestamp );
            }

            if ( $timestamp >= ( time() - HOUR_IN_SECONDS ) ) {
                $groups[ $group_key ]['last_hour_count']++;
            }
            if ( $timestamp >= ( time() - DAY_IN_SECONDS ) ) {
                $groups[ $group_key ]['last_day_count']++;
            }
        }

        return $groups;
    }

    private static function build_task( array $group ): array {
        $key       = sanitize_key( (string) ( $group['key'] ?? '' ) );
        $channel   = sanitize_key( (string) ( $group['channel'] ?? 'unknown' ) );
        $source    = sanitize_key( (string) ( $group['source'] ?? 'general' ) );
        $count     = max( 1, absint( $group['count'] ?? 1 ) );
        $last_hour = absint( $group['last_hour_count'] ?? 0 );
        $last_day  = absint( $group['last_day_count'] ?? 0 );
        $advice    = self::get_advice( (string) ( $group['root_cause'] ?? '' ), $channel );
        $url       = \codela_get_brain_tab_url( 'notifications', [ 'status_filter' => 'failed' ] );

        if ( 'unknown' !== $channel ) {
            $url = add_query_arg( 'channel_filter', $channel, $url );
        }

        $reason_parts = array_filter(
            [
                $advice['reason'],
                self::format_time_window( absint( $group['first_ts'] ?? 0 ), absint( $group['last_ts'] ?? 0 ), $count ),
                $last_hour > 0 ? sprintf(
                    /* translators: %d: failed notification count. */
                    __( '%d notification(s) failed in the last hour.', 'codela-commerce-toolkit' ),
                    $last_hour
                ) : '',
                $last_day > 0 ? sprintf(
                    /* translators: %d: failed notification count. */
                    __( '%d notification(s) failed in the last 24 hours.', 'codela-commerce-toolkit' ),
                    $last_day
                ) : '',
            ]
        );

        return [
            'id'           => $key,
            'module'       => 'notifications',
            'module_label' => __( 'Codela Brain', 'codela-commerce-toolkit' ),
            'title'        => sprintf(
                /* translators: 1: channel label, 2: count. */
                __( '%1$s delivery needs review: %2$d record(s) grouped', 'codela-commerce-toolkit' ),
                self::get_channel_label( $channel ),
                $count
            ),
            'desc'         => sprintf(
                /* translators: 1: source label, 2: root cause description. */
                __( 'Source: %1$s. %2$s', 'codela-commerce-toolkit' ),
                self::get_source_label( $source ),
                $advice['desc']
            ),
            'time'         => self::format_log_time( absint( $group['last_ts'] ?? 0 ) ),
            'last_seen_ts' => absint( $group['last_ts'] ?? 0 ),
            'color'        => 'var(--cdl-red)',
            'icon'         => $advice['icon'],
            'reason'       => implode( ' ', $reason_parts ),
            'impact'       => self::format_impact( $channel, $count, count( array_filter( array_unique( (array) ( $group['recipients'] ?? [] ) ) ) ) ),
            'suggestion'   => $advice['suggestion'],
            'confidence'   => self::adjust_confidence( (float) $advice['confidence'], $count, $last_hour, $last_day ),
            'source'       => __( 'Notification logs', 'codela-commerce-toolkit' ),
            'severity'     => 'critical',
            'category'     => 'delivery',
            'root_cause'   => sanitize_key( (string) ( $group['root_cause'] ?? '' ) ),
            'metrics'      => [
                'count'           => $count,
                'last_hour_count' => $last_hour,
                'last_day_count'  => $last_day,
                'last_seen_ts'    => absint( $group['last_ts'] ?? 0 ),
                'channel'         => $channel,
                'source'          => $source,
            ],
            'actions'      => [
                [
                    'type'    => 'primary',
                    'action'  => 'open_url',
                    'payload' => [ 'url' => esc_url_raw( $url ) ],
                    'label'   => __( 'View Logs', 'codela-commerce-toolkit' ),
                    'icon'    => 'activity',
                ],
                [
                    'type'    => 'secondary',
                    'action'  => 'open_url',
                    'payload' => [ 'url' => esc_url_raw( self::get_channel_settings_url( $channel ) ) ],
                    'label'   => __( 'Open Settings', 'codela-commerce-toolkit' ),
                    'icon'    => 'settings',
                ],
                [
                    'type'    => 'secondary',
                    'action'  => 'resolve_log_item',
                    'payload' => [
                        'module'    => 'notifications',
                        'object_id' => 0,
                        'task_key'  => $key,
                        'title'     => self::get_channel_label( $channel ),
                        'admin_url' => esc_url_raw( $url ),
                    ],
                    'label'   => __( 'Completed', 'codela-commerce-toolkit' ),
                    'icon'    => 'check',
                ],
            ],
        ];
    }

    private static function get_root_cause_key( string $channel, string $error ): string {
        $error_l = strtolower( $error );
        if ( '' === trim( $error ) ) { return 'unknown_failure'; }
        if ( false !== strpos( $error_l, 'recipient' ) || false !== strpos( $error_l, 'address' ) || false !== strpos( $error_l, 'phone' ) || false !== strpos( $error_l, 'number' ) ) { return 'recipient_missing'; }
        if ( false !== strpos( $error_l, 'template' ) || false !== strpos( $error_l, 'content' ) ) { return 'template_missing'; }
        if ( false !== strpos( $error_l, 'disabled' ) || false !== strpos( $error_l, 'not available' ) || false !== strpos( $error_l, 'runtime' ) ) { return 'channel_unavailable'; }
        if ( 'email' === $channel || false !== strpos( $error_l, 'email' ) || false !== strpos( $error_l, 'wp_mail' ) ) { return 'email_delivery'; }
        if ( false !== strpos( $error_l, 'twilio' ) || false !== strpos( $error_l, 'auth' ) || false !== strpos( $error_l, 'api' ) ) { return 'provider_auth'; }
        if ( false !== strpos( $error_l, 'queued' ) || false !== strpos( $error_l, 'rate' ) ) { return 'rate_limited'; }
        return 'provider_delivery';
    }
    private static function get_advice( string $root_cause, string $channel ): array {
        switch ( sanitize_key( $root_cause ) ) {
            case 'recipient_missing': return [ 'title' => __( 'Recipient information is missing', 'codela-commerce-toolkit' ), 'desc' => __( 'The notification was sent without valid recipient information.', 'codela-commerce-toolkit' ), 'reason' => __( 'The recipient email address or phone number appears empty or invalid.', 'codela-commerce-toolkit' ), 'suggestion' => __( 'Check the customer/admin recipient field, billing phone, and related channel settings.', 'codela-commerce-toolkit' ), 'icon' => 'user-x', 'confidence' => 0.9 ];
            case 'template_missing': return [ 'title' => __( 'Notification template is missing', 'codela-commerce-toolkit' ), 'desc' => __( 'The delivery could not complete because the message content was empty.', 'codela-commerce-toolkit' ), 'reason' => __( 'The selected notification template is empty or required dynamic fields could not be generated.', 'codela-commerce-toolkit' ), 'suggestion' => __( 'Check the channel template and the variables used in the workflow.', 'codela-commerce-toolkit' ), 'icon' => 'file-warning', 'confidence' => 0.88 ];
            case 'channel_unavailable': return [ 'title' => __( 'Channel infrastructure is unavailable', 'codela-commerce-toolkit' ), 'desc' => __( 'The related channel module is disabled or the delivery infrastructure is unavailable.', 'codela-commerce-toolkit' ), 'reason' => __( 'The channel module may be inactive or the delivery method could not be resolved.', 'codela-commerce-toolkit' ), 'suggestion' => __( 'Verify that the channel module is active and the provider settings are complete.', 'codela-commerce-toolkit' ), 'icon' => 'plug-zap', 'confidence' => 0.86 ];
            case 'email_delivery': return [ 'title' => __( 'Email delivery should be verified', 'codela-commerce-toolkit' ), 'desc' => __( 'Email delivery failed or wp_mail returned an unsuccessful result.', 'codela-commerce-toolkit' ), 'reason' => __( 'Delivery may fail because of SMTP, sender identity, or recipient email issues.', 'codela-commerce-toolkit' ), 'suggestion' => __( 'Check the SMTP plugin, sender address, and the latest email test result.', 'codela-commerce-toolkit' ), 'icon' => 'alert-triangle', 'confidence' => 'email' === $channel ? 0.9 : 0.78 ];
            case 'provider_auth': return [ 'title' => __( 'Provider connection should be verified', 'codela-commerce-toolkit' ), 'desc' => __( 'The SMS/WhatsApp provider returned an error.', 'codela-commerce-toolkit' ), 'reason' => __( 'API key, account permission, channel activation, or provider-side restrictions may be causing the failure.', 'codela-commerce-toolkit' ), 'suggestion' => __( 'Check the Twilio/API credentials, channel approval, and the provider error code.', 'codela-commerce-toolkit' ), 'icon' => 'key-round', 'confidence' => 0.84 ];
            case 'rate_limited': return [ 'title' => __( 'Notifications are being rate-limited', 'codela-commerce-toolkit' ), 'desc' => __( 'Multiple notifications were generated for the same recipient in a short time.', 'codela-commerce-toolkit' ), 'reason' => __( 'A rate limiter may have been triggered.', 'codela-commerce-toolkit' ), 'suggestion' => __( 'Review the workflow triggers and repeated sends to the same recipient.', 'codela-commerce-toolkit' ), 'icon' => 'timer-reset', 'confidence' => 0.72 ];
            default: return [ 'title' => __( 'Notification delivery failed', 'codela-commerce-toolkit' ), 'desc' => __( 'The notification delivery did not produce a successful response.', 'codela-commerce-toolkit' ), 'reason' => __( 'Delivery may have failed because of channel settings, provider response, or recipient data.', 'codela-commerce-toolkit' ), 'suggestion' => __( 'Open the latest notification logs and review the channel, source, and error message together.', 'codela-commerce-toolkit' ), 'icon' => 'bell-off', 'confidence' => 0.74 ];
        }
    }
    private static function format_impact( string $channel, int $count, int $recipient_count ): string {
        return sprintf(
            /* translators: 1: failed count, 2: channel label, 3: recipient count. */
            __( '%1$d %2$s notification(s) may not have been delivered. Affected recipient count: %3$d.', 'codela-commerce-toolkit' ),
            $count,
            self::get_channel_label( $channel ),
            max( 1, $recipient_count )
        );
    }

    private static function adjust_confidence( float $base, int $count, int $last_hour, int $last_day ): float {
        if ( $count >= 3 ) {
            $base += 0.06;
        }
        if ( $last_hour >= 2 ) {
            $base += 0.04;
        }
        if ( $last_day >= 5 ) {
            $base += 0.04;
        }

        return max( 0.1, min( 0.98, $base ) );
    }

    private static function format_time_window( int $first_ts, int $last_ts, int $count ): string {
        if ( $first_ts <= 0 || $last_ts <= 0 ) { return ''; }
        if ( $count <= 1 || $first_ts === $last_ts ) { return sprintf( __( 'Last error time: %s.', 'codela-commerce-toolkit' ), self::format_log_time( $last_ts ) ); }
        return sprintf( __( 'Error window: %1$s - %2$s.', 'codela-commerce-toolkit' ), self::format_log_time( $first_ts ), self::format_log_time( $last_ts ) );
    }
    private static function format_log_time( int $timestamp ): string {
        if ( $timestamp <= 0 ) {
            return '';
        }

        $datetime = gmdate( 'Y-m-d H:i:s', $timestamp );
        return function_exists( 'codela_get_brain_time_label' )
            ? codela_get_brain_time_label( $datetime )
            : wp_date( 'd M H:i', $timestamp );
    }

    private static function parse_time( string $value ): int {
        $timestamp = '' !== $value ? strtotime( $value ) : 0;
        return $timestamp ? (int) $timestamp : 0;
    }

    private static function get_channel_label( string $channel ): string {
        switch ( sanitize_key( $channel ) ) {
            case 'email': return __( 'Email', 'codela-commerce-toolkit' );
            case 'sms': return __( 'SMS', 'codela-commerce-toolkit' );
            case 'whatsapp': return __( 'WhatsApp', 'codela-commerce-toolkit' );
            default: return __( 'Notification', 'codela-commerce-toolkit' );
        }
    }
    private static function get_source_label( string $source ): string {
        $source = sanitize_key( $source );
        if ( '' === $source || 'general' === $source ) { return __( 'General notification', 'codela-commerce-toolkit' ); }

        $labels = [
            'new_order'                            => __( 'New order', 'codela-commerce-toolkit' ),
            'new_orderadmin'                       => __( 'New order - admin', 'codela-commerce-toolkit' ),
            'new_ordercustomer'                    => __( 'New order - customer', 'codela-commerce-toolkit' ),
            'status_pending'                       => __( 'Pending payment status', 'codela-commerce-toolkit' ),
            'status_processing'                    => __( 'Processing status', 'codela-commerce-toolkit' ),
            'status_completed'                     => __( 'Completed status', 'codela-commerce-toolkit' ),
            'status_cancelled'                     => __( 'Cancelled status', 'codela-commerce-toolkit' ),
            'status_refunded'                      => __( 'Refunded status', 'codela-commerce-toolkit' ),
            'status_failed'                        => __( 'Failed status', 'codela-commerce-toolkit' ),
            'status_on-hold'                       => __( 'On-hold status', 'codela-commerce-toolkit' ),
            'status_on_hold'                       => __( 'On-hold status', 'codela-commerce-toolkit' ),
            'status_kargoda'                       => __( 'In-transit status', 'codela-commerce-toolkit' ),
            'status_shipped'                       => __( 'Shipped status', 'codela-commerce-toolkit' ),
            'woocommercecustomer_on_hold_order'    => __( 'WooCommerce on-hold order notification', 'codela-commerce-toolkit' ),
            'woocommercecustomer_processing_order' => __( 'WooCommerce processing order notification', 'codela-commerce-toolkit' ),
            'woocommercecustomer_completed_order'  => __( 'WooCommerce completed order notification', 'codela-commerce-toolkit' ),
            'woocommercecustomer_cancelled_order'  => __( 'WooCommerce cancelled order notification', 'codela-commerce-toolkit' ),
            'woocommercecustomer_refunded_order'   => __( 'WooCommerce refunded order notification', 'codela-commerce-toolkit' ),
        ];

        if ( isset( $labels[ $source ] ) ) {
            return $labels[ $source ];
        }

        return ucwords( str_replace( [ '-', '_' ], ' ', $source ) );
    }
    private static function get_channel_settings_url( string $channel ): string {
        $tab = sanitize_key( $channel );
        if ( ! in_array( $tab, [ 'email', 'sms', 'whatsapp' ], true ) ) {
            $tab = 'email';
        }

        return admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . $tab );
    }
}
