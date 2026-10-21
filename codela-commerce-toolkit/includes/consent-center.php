<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Consent state/event records are stored in plugin-owned custom tables with prepared values and table names derived from $wpdb->prefix.
/**
 * Codela Consent Core
 *
 * A single, scope/channel based permission engine for all optional customer-facing
 * modules. This file intentionally does not migrate legacy consent meta because
 * the plugin is still in demo stage and the new core must be the source of truth.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'codela_consent_core_table' ) ) {
    function codela_consent_core_table( string $type = 'state' ): string {
        global $wpdb;
        $suffix = ( 'events' === $type ) ? 'codela_consent_events' : 'codela_consents';
        return $wpdb->prefix . $suffix;
    }
}

if ( ! function_exists( 'codela_consent_center_table_name' ) ) {
    /** Backward-compatible alias for history readers. */
    function codela_consent_center_table_name(): string {
        return codela_consent_core_table( 'events' );
    }
}

if ( ! function_exists( 'codela_consent_center_maybe_install_table' ) ) {
    function codela_consent_center_maybe_install_table(): void {
        $schema = '20260505_4';
        if ( get_option( 'codela_consent_core_schema', '' ) === $schema ) {
            return;
        }

        global $wpdb;
        $state_table     = codela_consent_core_table( 'state' );
        $events_table    = codela_consent_core_table( 'events' );
        $charset_collate = $wpdb->get_charset_collate();

        $state_sql = "CREATE TABLE {$state_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned DEFAULT NULL,
            email_hash char(64) NOT NULL DEFAULT '',
            phone_hash char(64) NOT NULL DEFAULT '',
            identity_hash char(64) NOT NULL,
            channel varchar(32) NOT NULL,
            scope varchar(64) NOT NULL,
            status varchar(16) NOT NULL,
            source varchar(80) NOT NULL DEFAULT '',
            consent_version varchar(64) NOT NULL DEFAULT '',
            last_event_id bigint(20) unsigned DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            expires_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY identity_scope_channel (identity_hash, scope, channel),
            KEY user_scope_channel (user_id, scope, channel),
            KEY scope_channel_status (scope, channel, status),
            KEY email_hash (email_hash),
            KEY phone_hash (phone_hash),
            KEY updated_at (updated_at)
        ) {$charset_collate};";

        $events_sql = "CREATE TABLE {$events_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned DEFAULT NULL,
            order_id bigint(20) unsigned DEFAULT NULL,
            email_hash char(64) NOT NULL DEFAULT '',
            phone_hash char(64) NOT NULL DEFAULT '',
            identity_hash char(64) NOT NULL,
            channel varchar(32) NOT NULL,
            scope varchar(64) NOT NULL,
            event varchar(32) NOT NULL,
            status varchar(16) NOT NULL,
            source varchar(80) NOT NULL DEFAULT '',
            consent_version varchar(64) NOT NULL DEFAULT '',
            ip_hash char(64) NOT NULL DEFAULT '',
            user_agent_hash char(64) NOT NULL DEFAULT '',
            meta longtext DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY identity_lookup (identity_hash),
            KEY user_lookup (user_id),
            KEY order_id (order_id),
            KEY scope_channel_event (scope, channel, event),
            KEY created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $state_sql );
        dbDelta( $events_sql );

        update_option( 'codela_consent_core_schema', $schema, false );
        update_option( 'codela_consent_center_schema', $schema, false );
    }
}

if ( ! function_exists( 'codela_consent_center_channels' ) ) {
    function codela_consent_center_channels(): array {
        return (array) apply_filters( 'codela_consent_channels', [ 'email', 'sms', 'whatsapp', 'web', 'system' ] );
    }
}

if ( ! function_exists( 'codela_consent_center_communication_channels' ) ) {
    function codela_consent_center_communication_channels(): array {
        return (array) apply_filters( 'codela_consent_communication_channels', [ 'email', 'sms', 'whatsapp' ] );
    }
}

if ( ! function_exists( 'codela_consent_center_scopes' ) ) {
    function codela_consent_center_scopes(): array {
        $scopes = [
            'marketing' => [
                'label'       => __( 'Campaign and marketing messages', 'codela-commerce-toolkit' ),
                'description' => __( 'General campaigns, product announcements and promotional communication.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'email', 'sms', 'whatsapp' ],
                'required'    => false,
                'category'    => 'optional_communication',
                'checkout_bundle' => true,
            ],
            'cart_recovery' => [
                'label'       => __( 'Cart recovery reminders', 'codela-commerce-toolkit' ),
                'description' => __( 'Reminders related to carts that were not completed.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'email', 'sms', 'whatsapp' ],
                'required'    => false,
                'category'    => 'optional_communication',
                'checkout_bundle' => true,
            ],
            'review_request' => [
                'label'       => __( 'Review requests', 'codela-commerce-toolkit' ),
                'description' => __( 'Messages asking for a review after a purchase.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'email', 'sms', 'whatsapp' ],
                'required'    => false,
                'category'    => 'optional_communication',
                'checkout_bundle' => true,
            ],
            'payment_reminder' => [
                'label'       => __( 'Payment reminders', 'codela-commerce-toolkit' ),
                'description' => __( 'Optional reminders about pending manual or bank-transfer payments.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'email', 'sms', 'whatsapp' ],
                'required'    => false,
                'category'    => 'optional_communication',
                'checkout_bundle' => true,
            ],
            'analytics' => [
                'label'       => __( 'Analytics and usage measurement', 'codela-commerce-toolkit' ),
                'description' => __( 'Anonymous or pseudonymous usage measurement used to improve the site experience.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'web' ],
                'required'    => false,
                'category'    => 'analytics_privacy',
            ],
            'live_visitor' => [
                'label'       => __( 'Live visitor measurement', 'codela-commerce-toolkit' ),
                'description' => __( 'Measurement used for live visitor indicators and social proof counters.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'web' ],
                'required'    => false,
                'category'    => 'analytics_privacy',
            ],
            'social_proof' => [
                'label'       => __( 'Social proof features', 'codela-commerce-toolkit' ),
                'description' => __( 'Features that use browsing or purchase activity to show aggregated social proof.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'web' ],
                'required'    => false,
                'category'    => 'analytics_privacy',
            ],
            'personalization' => [
                'label'       => __( 'Personalized recommendations', 'codela-commerce-toolkit' ),
                'description' => __( 'Product recommendations, dynamic offers and experience personalization.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'web' ],
                'required'    => false,
                'category'    => 'personalization_privacy',
            ],
            'dynamic_offers' => [
                'label'       => __( 'Dynamic offers', 'codela-commerce-toolkit' ),
                'description' => __( 'Personalized offers, coupons or campaigns based on customer behavior.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'web' ],
                'required'    => false,
                'category'    => 'personalization_privacy',
            ],
            'ai_personalization' => [
                'label'       => __( 'AI-assisted personalization', 'codela-commerce-toolkit' ),
                'description' => __( 'AI-assisted segmentation or personalization using customer behavior.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'system' ],
                'required'    => false,
                'category'    => 'personalization_privacy',
            ],
            'third_party_marketing' => [
                'label'       => __( 'Third-party marketing sharing', 'codela-commerce-toolkit' ),
                'description' => __( 'Sharing data with marketing, CRM or advertising partners for campaign purposes.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'system' ],
                'required'    => false,
                'category'    => 'third_party_marketing',
            ],
            'crm_export' => [
                'label'       => __( 'CRM marketing export', 'codela-commerce-toolkit' ),
                'description' => __( 'Sending customer data to CRM tools for campaign and segmentation purposes.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'system' ],
                'required'    => false,
                'category'    => 'third_party_marketing',
            ],
            'ad_platform_sync' => [
                'label'       => __( 'Advertising platform sync', 'codela-commerce-toolkit' ),
                'description' => __( 'Sending audience or conversion data to advertising platforms for marketing purposes.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'system' ],
                'required'    => false,
                'category'    => 'third_party_marketing',
            ],
            'transactional' => [
                'label'       => __( 'Essential order notifications', 'codela-commerce-toolkit' ),
                'description' => __( 'Order, payment, invoice and delivery notifications required to complete the transaction.', 'codela-commerce-toolkit' ),
                'channels'    => [ 'email', 'sms', 'whatsapp' ],
                'required'    => true,
                'category'    => 'essential',
            ],
        ];

        return (array) apply_filters( 'codela_consent_registry', apply_filters( 'codela_consent_center_scopes', $scopes ) );
    }
}

if ( ! function_exists( 'codela_consent_center_scope_is_required' ) ) {
    function codela_consent_center_scope_is_required( string $scope ): bool {
        $registry = codela_consent_center_scopes();
        return ! empty( $registry[ sanitize_key( $scope ) ]['required'] );
    }
}

if ( ! function_exists( 'codela_consent_center_scope_channels' ) ) {
    function codela_consent_center_scope_channels( string $scope ): array {
        $registry = codela_consent_center_scopes();
        $scope    = sanitize_key( $scope );
        $channels = $registry[ $scope ]['channels'] ?? codela_consent_center_channels();
        return array_values( array_intersect( codela_consent_center_channels(), (array) $channels ) );
    }
}

if ( ! function_exists( 'codela_consent_center_normalize_status' ) ) {
    function codela_consent_center_normalize_status( $status ): string {
        $status = strtolower( sanitize_key( (string) $status ) );
        return in_array( $status, [ 'yes', 'granted', 'opt_in', 'approved', 'active', '1', 'true' ], true ) ? 'granted' : 'revoked';
    }
}

if ( ! function_exists( 'codela_consent_center_public_status' ) ) {
    function codela_consent_center_public_status( string $status ): string {
        return 'granted' === $status ? 'yes' : ( 'revoked' === $status ? 'no' : '' );
    }
}

if ( ! function_exists( 'codela_consent_center_hash' ) ) {
    function codela_consent_center_hash( string $value, string $context = 'identity' ): string {
        $value = trim( strtolower( $value ) );
        if ( '' === $value ) {
            return '';
        }
        // Identity hashes (email/phone/user) are derived from the plugin-owned key so
        // they are never tied to, nor reveal anything about, WordPress auth salts.
        // Volatile context hashes (ip/ua) stay on the nonce salt: they are short-lived,
        // stored only in the local events table, and never logged or sent externally.
        $key = ( 'nonce' === $context ) ? wp_salt( 'nonce' ) : codela_hash_key();
        return hash_hmac( 'sha256', $value, $key );
    }
}

if ( ! function_exists( 'codela_consent_center_recipient_hash' ) ) {
    function codela_consent_center_recipient_hash( string $recipient ): string {
        return codela_consent_center_hash( $recipient, 'auth' );
    }
}

if ( ! function_exists( 'codela_consent_center_extract_identity' ) ) {
    function codela_consent_center_extract_identity( $subject, string $channel = 'email' ): array {
        $user_id  = 0;
        $order_id = 0;
        $email    = '';
        $phone    = '';
        $channel  = sanitize_key( $channel );

        if ( $subject instanceof \WC_Order ) {
            $order_id = (int) $subject->get_id();
            $user_id  = (int) $subject->get_user_id();
            $email    = sanitize_email( (string) $subject->get_billing_email() );
            $phone    = function_exists( 'codela_consent_sync_normalize_recipient' )
                ? codela_consent_sync_normalize_recipient( (string) $subject->get_billing_phone(), 'sms' )
                : preg_replace( '/[^+0-9]/', '', (string) $subject->get_billing_phone() );
        } elseif ( is_numeric( $subject ) && function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( (int) $subject );
            if ( $order ) {
                return codela_consent_center_extract_identity( $order, $channel );
            }
            $user_id = absint( $subject );
        } elseif ( is_array( $subject ) ) {
            $user_id  = absint( $subject['user_id'] ?? 0 );
            $order_id = absint( $subject['order_id'] ?? 0 );
            $email    = sanitize_email( (string) ( $subject['email'] ?? ( 'email' === $channel ? ( $subject['recipient'] ?? '' ) : '' ) ) );
            $phone    = function_exists( 'codela_consent_sync_normalize_recipient' )
                ? codela_consent_sync_normalize_recipient( (string) ( $subject['phone'] ?? ( 'email' !== $channel ? ( $subject['recipient'] ?? '' ) : '' ) ), 'sms' )
                : preg_replace( '/[^+0-9]/', '', (string) ( $subject['phone'] ?? ( 'email' !== $channel ? ( $subject['recipient'] ?? '' ) : '' ) ) );
        }

        if ( $user_id > 0 ) {
            $user = get_user_by( 'id', $user_id );
            if ( $user && '' === $email ) {
                $email = sanitize_email( (string) $user->user_email );
            }
            if ( '' === $phone ) {
                $raw_phone = (string) get_user_meta( $user_id, 'billing_phone', true );
                $phone = function_exists( 'codela_consent_sync_normalize_recipient' )
                    ? codela_consent_sync_normalize_recipient( $raw_phone, 'sms' )
                    : preg_replace( '/[^+0-9]/', '', $raw_phone );
            }
        }

        $email_hash = codela_consent_center_hash( $email, 'auth' );
        $phone_hash = codela_consent_center_hash( $phone, 'auth' );
        if ( $user_id > 0 ) {
            $identity_hash = codela_consent_center_hash( 'user:' . $user_id, 'auth' );
        } elseif ( 'email' === $channel && $email_hash ) {
            $identity_hash = $email_hash;
        } elseif ( $phone_hash ) {
            $identity_hash = $phone_hash;
        } else {
            $identity_hash = $email_hash ?: $phone_hash;
        }

        $recipient_hash = 'email' === $channel ? $email_hash : $phone_hash;
        if ( '' === $recipient_hash ) {
            $recipient_hash = $identity_hash;
        }

        return [
            'user_id'        => $user_id,
            'order_id'       => $order_id,
            'email_hash'     => $email_hash,
            'phone_hash'     => $phone_hash,
            'identity_hash'  => $identity_hash,
            'recipient_hash' => $recipient_hash,
            // Raw values are returned only for in-process adapters such as IYS/CRM sync.
            // They are never persisted by this core.
            'email'          => $email,
            'phone'          => $phone,
            'recipient'      => 'email' === $channel ? $email : $phone,
        ];
    }
}

if ( ! function_exists( 'codela_consent_center_record' ) ) {
    function codela_consent_center_record( $subject, string $channel, string $scope, $status, string $source = 'manual', array $context = [] ): int {
        $channel  = sanitize_key( $channel );
        $scope    = sanitize_key( $scope );
        $registry = codela_consent_center_scopes();

        if ( ! isset( $registry[ $scope ] ) || ! in_array( $channel, codela_consent_center_scope_channels( $scope ), true ) ) {
            return 0;
        }

        $status   = codela_consent_center_normalize_status( $status );
        $event    = 'granted' === $status ? 'granted' : 'revoked';
        if ( ! empty( $context['event'] ) ) {
            $event = sanitize_key( (string) $context['event'] );
        } elseif ( false !== strpos( $source, 'unsubscribe' ) ) {
            $event = 'unsubscribed';
        }

        $identity = codela_consent_center_extract_identity( $subject, $channel );
        if ( empty( $identity['identity_hash'] ) ) {
            return 0;
        }

        codela_consent_center_maybe_install_table();

        global $wpdb;
        $now        = current_time( 'mysql' );
        $default_version = function_exists( 'codela_consent_center_text_version' ) ? codela_consent_center_text_version() : sanitize_text_field( (string) get_option( 'codela_consent_text_version', '1' ) );
        $version         = sanitize_text_field( (string) ( $context['consent_version'] ?? $context['version'] ?? $default_version ) );
        $server_ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        $server_ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
        $ip_hash    = codela_consent_center_hash( (string) ( $context['ip'] ?? $server_ip ), 'nonce' );
        $ua_hash    = codela_consent_center_hash( (string) ( $context['user_agent'] ?? $server_ua ), 'nonce' );
        $defer_channel_sync = ! empty( $context['defer_channel_sync'] );
        $safe_meta          = $context;
        unset( $safe_meta['ip'], $safe_meta['user_agent'], $safe_meta['email'], $safe_meta['phone'], $safe_meta['recipient'], $safe_meta['defer_channel_sync'] );

        $wpdb->insert(
            codela_consent_core_table( 'events' ),
            [
                'user_id'        => (int) $identity['user_id'],
                'order_id'       => (int) $identity['order_id'],
                'email_hash'     => (string) $identity['email_hash'],
                'phone_hash'     => (string) $identity['phone_hash'],
                'identity_hash'  => (string) $identity['identity_hash'],
                'channel'        => $channel,
                'scope'          => $scope,
                'event'          => $event,
                'status'         => $status,
                'source'         => sanitize_key( $source ),
                'consent_version'=> $version,
                'ip_hash'        => $ip_hash,
                'user_agent_hash'=> $ua_hash,
                'meta'           => wp_json_encode( $safe_meta ),
                'created_at'     => $now,
            ],
            [ '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
        );

        $event_id = (int) $wpdb->insert_id;
        if ( $event_id <= 0 ) {
            return 0;
        }

        $state_table = codela_consent_core_table( 'state' );
        $existing_id = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$state_table} WHERE identity_hash = %s AND scope = %s AND channel = %s LIMIT 1",
                (string) $identity['identity_hash'],
                $scope,
                $channel
            )
        );

        $state_data = [
            'user_id'          => (int) $identity['user_id'],
            'email_hash'       => (string) $identity['email_hash'],
            'phone_hash'       => (string) $identity['phone_hash'],
            'identity_hash'    => (string) $identity['identity_hash'],
            'channel'          => $channel,
            'scope'            => $scope,
            'status'           => $status,
            'source'           => sanitize_key( $source ),
            'consent_version'  => $version,
            'last_event_id'    => $event_id,
            'updated_at'       => $now,
            'expires_at'       => ! empty( $context['expires_at'] ) ? sanitize_text_field( (string) $context['expires_at'] ) : null,
        ];
        $formats = [ '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' ];

        $state_written = false;
        if ( $existing_id > 0 ) {
            $state_written = false !== $wpdb->update( $state_table, $state_data, [ 'id' => $existing_id ], $formats, [ '%d' ] );
        } else {
            $state_insert_data               = $state_data;
            $state_insert_data['created_at'] = $now;
            $state_written = false !== $wpdb->insert( $state_table, $state_insert_data, array_merge( $formats, [ '%s' ] ) );

            // Another request may have created the unique identity/scope/channel
            // row after our lookup. Retry as an update before declaring failure.
            if ( ! $state_written ) {
                $race_id = (int) $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT id FROM {$state_table} WHERE identity_hash = %s AND scope = %s AND channel = %s LIMIT 1",
                        (string) $identity['identity_hash'],
                        $scope,
                        $channel
                    )
                );
                if ( $race_id > 0 ) {
                    $state_written = false !== $wpdb->update( $state_table, $state_data, [ 'id' => $race_id ], $formats, [ '%d' ] );
                }
            }
        }

        if ( ! $state_written ) {
            // Do not leave an audit event that claims a preference was applied
            // when the authoritative state row could not be persisted.
            $wpdb->delete( codela_consent_core_table( 'events' ), [ 'id' => $event_id ], [ '%d' ] );
            return 0;
        }

        if ( ! $defer_channel_sync && function_exists( 'codela_consent_sync_enqueue_consent' ) ) {
            codela_consent_sync_enqueue_consent(
                $subject,
                $channel,
                'granted' === $status ? 'yes' : 'no',
                $source,
                array_merge( $safe_meta, [ 'scope' => $scope, 'consent_event_id' => $event_id ] )
            );
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'consent-core', 'granted' === $status ? 'opt_in' : 'opt_out', (int) $identity['order_id'] ?: null, [
                'title'         => 'granted' === $status ? __( 'Consent granted', 'codela-commerce-toolkit' ) : __( 'Consent withdrawn', 'codela-commerce-toolkit' ),
                'category'      => 'privacy',
                'channel'       => $channel,
                'scope'         => $scope,
                'identity_hash' => (string) $identity['identity_hash'],
                'event_id'      => $event_id,
            ] );
        }

        return $event_id;
    }
}

if ( ! function_exists( 'codela_consent_center_get_status' ) ) {
    function codela_consent_center_get_status( $subject, string $channel, string $scope ): string {
        $channel  = sanitize_key( $channel );
        $scope    = sanitize_key( $scope );
        $identity = codela_consent_center_extract_identity( $subject, $channel );
        if ( empty( $identity['identity_hash'] ) ) {
            return '';
        }

        codela_consent_center_maybe_install_table();
        global $wpdb;
        $state_table = codela_consent_core_table( 'state' );
        $identity_hash = (string) $identity['identity_hash'];
        $email_hash    = (string) $identity['email_hash'];
        $phone_hash    = (string) $identity['phone_hash'];

        if ( 'email' === $channel && '' !== $email_hash ) {
            $status = (string) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT status FROM {$state_table} WHERE scope = %s AND channel = %s AND (identity_hash = %s OR email_hash = %s) ORDER BY updated_at DESC, id DESC LIMIT 1",
                    $scope,
                    $channel,
                    $identity_hash,
                    $email_hash
                )
            );
        } elseif ( in_array( $channel, [ 'sms', 'whatsapp' ], true ) && '' !== $email_hash && '' !== $phone_hash ) {
            $status = (string) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT status FROM {$state_table} WHERE scope = %s AND channel = %s AND (identity_hash = %s OR (email_hash = %s AND phone_hash = %s)) ORDER BY updated_at DESC, id DESC LIMIT 1",
                    $scope,
                    $channel,
                    $identity_hash,
                    $email_hash,
                    $phone_hash
                )
            );
        } else {
            $status = (string) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT status FROM {$state_table} WHERE identity_hash = %s AND scope = %s AND channel = %s ORDER BY updated_at DESC, id DESC LIMIT 1",
                    $identity_hash,
                    $scope,
                    $channel
                )
            );
        }

        return codela_consent_center_public_status( $status );
    }
}

if ( ! function_exists( 'codela_consent_center_check' ) ) {
    function codela_consent_center_check( $subject, string $channel, string $scope = 'marketing' ): object {
        $channel  = sanitize_key( $channel );
        $scope    = sanitize_key( $scope );
        $registry = codela_consent_center_scopes();

        if ( ! isset( $registry[ $scope ] ) ) {
            return (object) [ 'allowed' => false, 'status' => 'unknown', 'reason' => 'unknown_scope' ];
        }
        if ( ! in_array( $channel, codela_consent_center_scope_channels( $scope ), true ) ) {
            return (object) [ 'allowed' => false, 'status' => 'unknown', 'reason' => 'unsupported_channel' ];
        }
        if ( codela_consent_center_scope_is_required( $scope ) ) {
            return (object) [ 'allowed' => true, 'status' => 'essential', 'reason' => 'essential_transactional_scope' ];
        }

        $status = codela_consent_center_get_status( $subject, $channel, $scope );
        if ( 'yes' === $status ) {
            return (object) [ 'allowed' => true, 'status' => 'granted', 'reason' => 'explicit_consent_granted' ];
        }
        if ( 'no' === $status ) {
            return (object) [ 'allowed' => false, 'status' => 'revoked', 'reason' => 'user_revoked_or_denied' ];
        }

        return (object) [ 'allowed' => false, 'status' => 'unknown', 'reason' => 'missing_consent_default_deny' ];
    }
}

if ( ! function_exists( 'codela_consent_center_allows' ) ) {
    function codela_consent_center_allows( $subject, string $channel, string $scope = 'marketing', bool $default = false ): bool {
        unset( $default ); // v4: optional features are default-deny; no legacy fallback.
        return (bool) codela_consent_center_check( $subject, $channel, $scope )->allowed;
    }
}

if ( ! function_exists( 'codela_consent_allowed' ) ) {
    function codela_consent_allowed( $subject, string $scope, string $channel ): bool {
        return codela_consent_center_allows( $subject, $channel, $scope, false );
    }
}

if ( ! function_exists( 'codela_consent_center_history' ) ) {
    function codela_consent_center_history( array $args = [] ): array {
        codela_consent_center_maybe_install_table();
        global $wpdb;
        $table  = codela_consent_core_table( 'events' );
        $where  = [ '1=1' ];
        $params = [];

        if ( ! empty( $args['user_id'] ) ) {
            $where[]  = 'user_id = %d';
            $params[] = absint( $args['user_id'] );
        }
        if ( ! empty( $args['identity_hash'] ) ) {
            $where[]  = 'identity_hash = %s';
            $params[] = (string) $args['identity_hash'];
        } elseif ( ! empty( $args['recipient_hash'] ) ) {
            $where[]  = 'identity_hash = %s';
            $params[] = (string) $args['recipient_hash'];
        }
        if ( ! empty( $args['scope'] ) ) {
            $where[]  = 'scope = %s';
            $params[] = sanitize_key( $args['scope'] );
        }

        $limit    = max( 1, min( 100, absint( $args['limit'] ?? 20 ) ) );
        $sql      = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d';
        $params[] = $limit;

        return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ) ?: [];
    }
}

if ( ! function_exists( 'codela_consent_center_state_for_user' ) ) {
    function codela_consent_center_state_for_user( int $user_id ): array {
        if ( $user_id <= 0 ) {
            return [];
        }
        codela_consent_center_maybe_install_table();
        global $wpdb;
        $table      = codela_consent_core_table( 'state' );
        $user       = get_user_by( 'id', $user_id );
        $email      = $user ? sanitize_email( (string) $user->user_email ) : '';
        $phone      = function_exists( 'codela_consent_sync_normalize_recipient' )
            ? codela_consent_sync_normalize_recipient( (string) get_user_meta( $user_id, 'billing_phone', true ), 'sms' )
            : preg_replace( '/[^+0-9]/', '', (string) get_user_meta( $user_id, 'billing_phone', true ) );
        $email_hash = codela_consent_center_hash( $email, 'auth' );
        $phone_hash = codela_consent_center_hash( $phone, 'auth' );
        if ( '' !== $email_hash ) {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT scope, channel, status FROM {$table} WHERE user_id = %d OR (email_hash = %s AND (channel = 'email' OR phone_hash = %s)) ORDER BY updated_at ASC, id ASC",
                    $user_id,
                    $email_hash,
                    $phone_hash
                ),
                ARRAY_A
            ) ?: [];
        } else {
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT scope, channel, status FROM {$table} WHERE user_id = %d ORDER BY updated_at ASC, id ASC",
                    $user_id
                ),
                ARRAY_A
            ) ?: [];
        }

        $out = [];
        foreach ( $rows as $row ) {
            $out[ (string) $row['scope'] ][ (string) $row['channel'] ] = codela_consent_center_public_status( (string) $row['status'] );
        }
        return $out;
    }
}


if ( ! function_exists( 'codela_consent_center_customer_preference_scopes' ) ) {
    /**
     * Scopes controlled by the customer-facing channel preference center.
     *
     * Customers should not see internal module names. They choose per channel;
     * Codela maps that choice to all optional communication scopes internally.
     */
    function codela_consent_center_customer_preference_scopes( string $channel ): array {
        $channel = sanitize_key( $channel );
        $scopes  = [];

        foreach ( codela_consent_center_scopes() as $scope => $def ) {
            if ( ! empty( $def['required'] ) ) {
                continue;
            }
            if ( ! in_array( $channel, codela_consent_center_scope_channels( (string) $scope ), true ) ) {
                continue;
            }

            $category = (string) ( $def['category'] ?? '' );
            if ( in_array( $category, [ 'optional_communication', 'requested_notification' ], true ) ) {
                $scopes[] = (string) $scope;
            }
        }

        return array_values( array_unique( (array) apply_filters( 'codela_consent_customer_preference_scopes', $scopes, $channel ) ) );
    }
}

if ( ! function_exists( 'codela_consent_center_customer_channel_status' ) ) {
    function codela_consent_center_customer_channel_status( $subject, string $channel ): string {
        $channel = sanitize_key( $channel );
        $scopes  = codela_consent_center_customer_preference_scopes( $channel );

        if ( empty( $scopes ) ) {
            return 'no';
        }

        $granted = 0;
        foreach ( $scopes as $scope ) {
            if ( 'yes' === codela_consent_center_get_status( $subject, $channel, (string) $scope ) ) {
                $granted++;
            }
        }

        if ( count( $scopes ) === $granted ) {
            return 'yes';
        }

        return $granted > 0 ? 'partial' : 'no';
    }
}

if ( ! function_exists( 'codela_consent_center_channel_label' ) ) {
    function codela_consent_center_channel_label( string $channel ): string {
        $labels = [
            'email'    => __( 'Email', 'codela-commerce-toolkit' ),
            'sms'      => __( 'SMS', 'codela-commerce-toolkit' ),
            'whatsapp' => __( 'WhatsApp', 'codela-commerce-toolkit' ),
            'web'      => __( 'Website privacy preferences', 'codela-commerce-toolkit' ),
            'system'   => __( 'Data sharing preferences', 'codela-commerce-toolkit' ),
        ];
        return (string) ( $labels[ sanitize_key( $channel ) ] ?? strtoupper( $channel ) );
    }
}

if ( ! function_exists( 'codela_consent_center_channel_description' ) ) {
    function codela_consent_center_channel_description( string $channel ): string {
        $descriptions = [
            'email'    => __( 'I want to receive optional campaigns, shopping reminders and review requests by email.', 'codela-commerce-toolkit' ),
            'sms'      => __( 'I want to receive optional campaigns, shopping reminders and review requests by SMS.', 'codela-commerce-toolkit' ),
            'whatsapp' => __( 'I want to receive optional campaigns, shopping reminders and review requests via WhatsApp.', 'codela-commerce-toolkit' ),
        ];
        return (string) ( $descriptions[ sanitize_key( $channel ) ] ?? '' );
    }
}

add_action( 'init', 'codela_consent_center_maybe_install_table', 31 );

add_action( 'init', static function() {
    if ( function_exists( 'WC' ) ) {
        add_rewrite_endpoint( 'communication-preferences', EP_ROOT | EP_PAGES );
    }
}, 9 );

add_filter( 'woocommerce_account_menu_items', static function( $items ) {
    $logout = [];
    if ( isset( $items['customer-logout'] ) ) {
        $logout['customer-logout'] = $items['customer-logout'];
        unset( $items['customer-logout'] );
    }
    $items['communication-preferences'] = __( 'My Preferences', 'codela-commerce-toolkit' );
    return array_merge( $items, $logout );
}, 40 );

if ( ! function_exists( 'codela_consent_center_privacy_preference_groups' ) ) {
    function codela_consent_center_privacy_preference_groups(): array {
        return (array) apply_filters( 'codela_consent_privacy_preference_groups', [
            'analytics_usage' => [
                'label'       => __( 'Analytics and usage measurement', 'codela-commerce-toolkit' ),
                'description' => __( 'Allow anonymous or pseudonymous usage measurement, live visitor indicators and social proof features to improve the shopping experience.', 'codela-commerce-toolkit' ),
                'items'       => [
                    [ 'scope' => 'analytics', 'channel' => 'web' ],
                    [ 'scope' => 'live_visitor', 'channel' => 'web' ],
                    [ 'scope' => 'social_proof', 'channel' => 'web' ],
                ],
            ],
            'personalization' => [
                'label'       => __( 'Personalized recommendations and offers', 'codela-commerce-toolkit' ),
                'description' => __( 'Allow personalized recommendations, dynamic offers and AI-assisted personalization based on your shopping behavior.', 'codela-commerce-toolkit' ),
                'items'       => [
                    [ 'scope' => 'personalization', 'channel' => 'web' ],
                    [ 'scope' => 'dynamic_offers', 'channel' => 'web' ],
                    [ 'scope' => 'ai_personalization', 'channel' => 'system' ],
                ],
            ],
            'third_party_marketing' => [
                'label'       => __( 'Marketing partner sharing', 'codela-commerce-toolkit' ),
                'description' => __( 'Allow sharing with CRM, campaign and advertising partners for marketing and segmentation purposes. Operational sharing for payment, delivery and accounting is not controlled here.', 'codela-commerce-toolkit' ),
                'items'       => [
                    [ 'scope' => 'third_party_marketing', 'channel' => 'system' ],
                    [ 'scope' => 'crm_export', 'channel' => 'system' ],
                    [ 'scope' => 'ad_platform_sync', 'channel' => 'system' ],
                ],
            ],
        ] );
    }
}

if ( ! function_exists( 'codela_consent_center_preference_group_status' ) ) {
    function codela_consent_center_preference_group_status( $subject, array $group ): string {
        $items = (array) ( $group['items'] ?? [] );
        if ( empty( $items ) ) {
            return 'no';
        }
        $granted = 0;
        foreach ( $items as $item ) {
            $scope   = sanitize_key( (string) ( $item['scope'] ?? '' ) );
            $channel = sanitize_key( (string) ( $item['channel'] ?? '' ) );
            if ( $scope && $channel && 'yes' === codela_consent_center_get_status( $subject, $channel, $scope ) ) {
                $granted++;
            }
        }
        if ( count( $items ) === $granted ) {
            return 'yes';
        }
        return $granted > 0 ? 'partial' : 'no';
    }
}

if ( ! function_exists( 'codela_consent_center_text_version' ) ) {
    /**
     * Version used for both consent evidence and the dismissible account prompt.
     */
    function codela_consent_center_text_version(): string {
        $version = sanitize_text_field( (string) get_option( 'codela_consent_text_version', '1' ) );
        return '' !== $version ? $version : '1';
    }
}

if ( ! function_exists( 'codela_consent_center_module_settings' ) ) {
    /**
     * Read a module option without assuming whether it is stored as an array or
     * as Codela's base64-serialized settings format.
     */
    function codela_consent_center_module_settings( string $option_name, array $defaults ): array {
        $raw      = get_option( sanitize_key( $option_name ), null );
        $settings = [];

        if ( function_exists( 'codela_b64_unserialize' ) ) {
            $settings = codela_b64_unserialize( $raw, [] );
        } elseif ( is_array( $raw ) ) {
            $settings = $raw;
        }

        return array_replace_recursive( $defaults, is_array( $settings ) ? $settings : [] );
    }
}

if ( ! function_exists( 'codela_consent_center_active_preferences' ) ) {
    /**
     * Customer-facing optional preferences backed by an active, configured
     * module that actually enforces the corresponding consent scope.
     */
    function codela_consent_center_active_preferences(): array {
        $preferences = [];
        $registry    = codela_consent_center_scopes();
        $modules     = [
            'cart_recovery' => [
                'module'   => 'cart-recovery',
                'option'   => 'codela_cart_recovery_settings',
                'defaults' => [
                    'enabled'          => 1,
                    'email_enabled'    => 1,
                    'sms_enabled'      => 0,
                    'whatsapp_enabled' => 0,
                ],
            ],
            'review_request' => [
                'module'   => 'review-request',
                'option'   => 'codela_review_request_settings',
                'defaults' => [
                    'enabled'          => 1,
                    'email_enabled'    => 1,
                    'sms_enabled'      => 0,
                    'whatsapp_enabled' => 0,
                ],
            ],
            'payment_reminder' => [
                'module'   => 'payment-reminder',
                'option'   => 'codela_payment_reminder_settings',
                'defaults' => [
                    'enabled'          => 0,
                    'email_enabled'    => 1,
                    'sms_enabled'      => 0,
                    'whatsapp_enabled' => 0,
                ],
            ],
        ];

        foreach ( $modules as $scope => $module ) {
            if ( ! function_exists( 'codela_is_module_active' ) || ! codela_is_module_active( (string) $module['module'] ) ) {
                continue;
            }

            $settings = codela_consent_center_module_settings(
                (string) $module['option'],
                (array) $module['defaults']
            );
            if ( empty( $settings['enabled'] ) ) {
                continue;
            }

            $channels = [];
            foreach ( codela_consent_center_communication_channels() as $channel ) {
                $channel = sanitize_key( (string) $channel );
                if (
                    ! empty( $settings[ $channel . '_enabled' ] )
                    && codela_is_module_active( $channel )
                ) {
                    $channels[ $channel ] = codela_consent_center_channel_label( $channel );
                }
            }
            if ( empty( $channels ) ) {
                continue;
            }

            $definition = (array) ( $registry[ $scope ] ?? [] );
            $preferences[ $scope ] = [
                'scope'       => $scope,
                'label'       => (string) ( $definition['label'] ?? $scope ),
                'description' => (string) ( $definition['description'] ?? '' ),
                'category'    => 'communication',
                'channels'    => $channels,
            ];
        }

        if (
            function_exists( 'codela_is_module_active' )
            && codela_is_module_active( 'live-visitor' )
            && (bool) apply_filters( 'codela_consent_center_live_visitor_enforced', false )
        ) {
            $definition = (array) ( $registry['live_visitor'] ?? [] );
            $preferences['live_visitor'] = [
                'scope'       => 'live_visitor',
                'label'       => (string) ( $definition['label'] ?? __( 'Live visitor measurement', 'codela-commerce-toolkit' ) ),
                'description' => (string) ( $definition['description'] ?? '' ),
                'category'    => 'privacy',
                'channels'    => [
                    'web' => __( 'Website', 'codela-commerce-toolkit' ),
                ],
            ];
        }

        return (array) apply_filters( 'codela_consent_center_active_preferences', $preferences );
    }
}

if ( ! function_exists( 'codela_consent_center_checkout_communication_bundle' ) ) {
    /**
     * Build the exact optional communication choices currently shown at
     * checkout. The bundle never invents a purpose or channel: every pair must
     * come from an active customer-facing communication preference.
     */
    function codela_consent_center_checkout_communication_bundle(): array {
        $purposes         = [];
        $channels         = [];
        $purpose_channels = [];
        $pairs            = [];

        foreach ( codela_consent_center_active_preferences() as $preference ) {
            if ( 'communication' !== (string) ( $preference['category'] ?? '' ) ) {
                continue;
            }

            $scope = sanitize_key( (string) ( $preference['scope'] ?? '' ) );
            if ( '' === $scope ) {
                continue;
            }

            $scope_channels = codela_consent_center_scope_channels( $scope );
            foreach ( (array) ( $preference['channels'] ?? [] ) as $channel => $channel_label ) {
                $channel = sanitize_key( (string) $channel );
                if (
                    ! in_array( $channel, codela_consent_center_communication_channels(), true )
                    || ! in_array( $channel, $scope_channels, true )
                ) {
                    continue;
                }

                $purposes[ $scope ] = sanitize_text_field( (string) ( $preference['label'] ?? $scope ) );
                $channels[ $channel ] = sanitize_text_field( (string) $channel_label );
                $purpose_channels[ $scope ][ $channel ] = sanitize_text_field( (string) $channel_label );
                $pairs[ $scope . ':' . $channel ] = [
                    'scope'   => $scope,
                    'channel' => $channel,
                ];
            }
        }

        ksort( $purposes );
        ksort( $channels );
        foreach ( $purpose_channels as &$purpose_channel_list ) {
            ksort( $purpose_channel_list );
        }
        unset( $purpose_channel_list );
        ksort( $purpose_channels );
        ksort( $pairs );

        return [
            'purposes'         => $purposes,
            'channels'         => $channels,
            'purpose_channels' => $purpose_channels,
            'pairs'            => $pairs,
        ];
    }
}

if ( ! function_exists( 'codela_consent_center_active_pairs' ) ) {
    /**
     * Flatten the visible preference model into a validated scope/channel map.
     */
    function codela_consent_center_active_pairs(): array {
        $pairs = [];
        foreach ( codela_consent_center_active_preferences() as $preference ) {
            $scope = sanitize_key( (string) ( $preference['scope'] ?? '' ) );
            if ( '' === $scope ) {
                continue;
            }
            foreach ( (array) ( $preference['channels'] ?? [] ) as $channel => $label ) {
                $channel = sanitize_key( (string) $channel );
                if ( '' !== $channel && in_array( $channel, codela_consent_center_scope_channels( $scope ), true ) ) {
                    $pairs[ $scope . ':' . $channel ] = [
                        'scope'   => $scope,
                        'channel' => $channel,
                    ];
                }
            }
        }
        ksort( $pairs );
        return $pairs;
    }
}

if ( ! function_exists( 'codela_consent_center_historical_preferences' ) ) {
    /**
     * Granted preferences remain revocable after their module or channel is
     * disabled. They are shown separately and can only be withdrawn.
     */
    function codela_consent_center_historical_preferences( int $user_id ): array {
        if ( $user_id <= 0 ) {
            return [];
        }

        $registry    = codela_consent_center_scopes();
        $active      = codela_consent_center_active_pairs();
        $state       = codela_consent_center_state_for_user( $user_id );
        $preferences = [];

        foreach ( $state as $scope => $channels ) {
            $scope      = sanitize_key( (string) $scope );
            $definition = (array) ( $registry[ $scope ] ?? [] );
            if ( '' === $scope || empty( $definition ) || ! empty( $definition['required'] ) ) {
                continue;
            }

            foreach ( (array) $channels as $channel => $status ) {
                $channel = sanitize_key( (string) $channel );
                $key     = $scope . ':' . $channel;
                if (
                    'yes' !== (string) $status
                    || isset( $active[ $key ] )
                    || ! in_array( $channel, codela_consent_center_scope_channels( $scope ), true )
                ) {
                    continue;
                }

                if ( ! isset( $preferences[ $scope ] ) ) {
                    $preferences[ $scope ] = [
                        'scope'       => $scope,
                        'label'       => (string) ( $definition['label'] ?? $scope ),
                        'description' => (string) ( $definition['description'] ?? '' ),
                        'category'    => 'historical',
                        'channels'    => [],
                    ];
                }
                $preferences[ $scope ]['channels'][ $channel ] = codela_consent_center_channel_label( $channel );
            }
        }

        return $preferences;
    }
}

if ( ! function_exists( 'codela_consent_center_editable_pairs' ) ) {
    function codela_consent_center_editable_pairs( int $user_id ): array {
        $pairs = codela_consent_center_active_pairs();
        foreach ( $pairs as $key => $pair ) {
            $pairs[ $key ]['active'] = true;
        }

        foreach ( codela_consent_center_historical_preferences( $user_id ) as $preference ) {
            $scope = sanitize_key( (string) ( $preference['scope'] ?? '' ) );
            foreach ( (array) ( $preference['channels'] ?? [] ) as $channel => $label ) {
                $channel = sanitize_key( (string) $channel );
                $key     = $scope . ':' . $channel;
                if ( '' !== $scope && '' !== $channel && ! isset( $pairs[ $key ] ) ) {
                    $pairs[ $key ] = [
                        'scope'   => $scope,
                        'channel' => $channel,
                        'active'  => false,
                    ];
                }
            }
        }

        ksort( $pairs );
        return $pairs;
    }
}

if ( ! function_exists( 'codela_consent_center_unknown_pairs' ) ) {
    function codela_consent_center_unknown_pairs( int $user_id ): array {
        if ( $user_id <= 0 ) {
            return [];
        }

        $state   = codela_consent_center_state_for_user( $user_id );
        $unknown = [];
        foreach ( codela_consent_center_active_pairs() as $key => $pair ) {
            $scope   = (string) $pair['scope'];
            $channel = (string) $pair['channel'];
            $status  = (string) ( $state[ $scope ][ $channel ] ?? '' );
            if ( ! in_array( $status, [ 'yes', 'no' ], true ) ) {
                $unknown[ $key ] = $pair;
            }
        }
        return $unknown;
    }
}

if ( ! function_exists( 'codela_consent_center_prompt_signature' ) ) {
    /**
     * Build a signature for the next dashboard preference request.
     *
     * The signature changes when the consent text, purpose or channel set
     * changes,
     * so a cached or stale form can never act on a different preference.
     */
    function codela_consent_center_prompt_signature( int $user_id ): string {
        $request = codela_consent_center_next_prompt_request( $user_id );
        return (string) ( $request['signature'] ?? '' );
    }
}

if ( ! function_exists( 'codela_consent_center_prompt_request_signature' ) ) {
    function codela_consent_center_prompt_request_signature( string $scope, array $channels ): string {
        $channels = array_values( array_unique( array_map( 'sanitize_key', $channels ) ) );
        sort( $channels, SORT_STRING );

        return hash(
            'sha256',
            implode(
                '|',
                [
                    codela_consent_center_text_version(),
                    'dashboard_preference_request',
                    sanitize_key( $scope ),
                    implode( ',', $channels ),
                ]
            )
        );
    }
}

if ( ! function_exists( 'codela_consent_center_ordered_prompt_requests' ) ) {
    /**
     * Group active channels by purpose so the dashboard can ask one clear
     * question for each feature. The detailed preferences screen remains
     * channel-specific, allowing customers to withdraw channels separately.
     */
    function codela_consent_center_ordered_prompt_requests(): array {
        $requests = [];
        foreach ( codela_consent_center_active_pairs() as $pair ) {
            $scope   = sanitize_key( (string) ( $pair['scope'] ?? '' ) );
            $channel = sanitize_key( (string) ( $pair['channel'] ?? '' ) );
            if ( '' === $scope || '' === $channel ) {
                continue;
            }

            if ( ! isset( $requests[ $scope ] ) ) {
                $requests[ $scope ] = [
                    'scope'    => $scope,
                    'channels' => [],
                ];
            }
            $requests[ $scope ]['channels'][] = $channel;
        }

        $scope_priority = [
            'cart_recovery'    => 10,
            'payment_reminder' => 20,
            'review_request'   => 30,
            'live_visitor'     => 40,
        ];

        uasort(
            $requests,
            static function( array $left, array $right ) use ( $scope_priority ): int {
                $left_scope  = sanitize_key( (string) ( $left['scope'] ?? '' ) );
                $right_scope = sanitize_key( (string) ( $right['scope'] ?? '' ) );
                $left_score  = (int) ( $scope_priority[ $left_scope ] ?? 100 );
                $right_score = (int) ( $scope_priority[ $right_scope ] ?? 100 );

                if ( $left_score === $right_score ) {
                    return strcmp( $left_scope, $right_scope );
                }

                return $left_score <=> $right_score;
            }
        );

        return $requests;
    }
}

if ( ! function_exists( 'codela_consent_center_prompt_channel_summary' ) ) {
    function codela_consent_center_prompt_channel_summary( array $channels ): string {
        $priority = [
            'email'    => 10,
            'sms'      => 20,
            'whatsapp' => 30,
            'web'      => 40,
            'system'   => 50,
        ];
        $channels = array_values( array_unique( array_map( 'sanitize_key', $channels ) ) );
        usort(
            $channels,
            static function( string $left, string $right ) use ( $priority ): int {
                return (int) ( $priority[ $left ] ?? 90 ) <=> (int) ( $priority[ $right ] ?? 90 );
            }
        );
        $labels = array_map( 'codela_consent_center_channel_label', $channels );

        if ( function_exists( 'wp_sprintf_l' ) ) {
            return wp_sprintf_l( '%l', $labels );
        }

        return implode( ', ', $labels );
    }
}

if ( ! function_exists( 'codela_consent_center_prompt_snoozes' ) ) {
    /**
     * Read and validate per-preference prompt snoozes.
     */
    function codela_consent_center_prompt_snoozes( int $user_id ): array {
        $stored   = $user_id > 0 ? get_user_meta( $user_id, '_codela_consent_prompt_snoozes', true ) : [];
        $snoozes = [];
        if ( ! is_array( $stored ) ) {
            return $snoozes;
        }

        foreach ( $stored as $key => $entry ) {
            $key = sanitize_text_field( (string) $key );
            if ( '' === $key || ! is_array( $entry ) ) {
                continue;
            }

            $signature = isset( $entry['signature'] )
                ? sanitize_text_field( (string) $entry['signature'] )
                : '';
            $until     = absint( $entry['until'] ?? 0 );
            if ( '' !== $signature && $until > 0 ) {
                $snoozes[ $key ] = [
                    'signature' => $signature,
                    'until'     => $until,
                ];
            }
        }

        return $snoozes;
    }
}

if ( ! function_exists( 'codela_consent_center_next_prompt_request' ) ) {
    /**
     * Return only the first active purpose whose channels are not all granted
     * and whose dashboard request is not temporarily hidden.
     */
    function codela_consent_center_next_prompt_request( int $user_id ): array {
        if ( $user_id <= 0 ) {
            return [];
        }

        $requests = codela_consent_center_ordered_prompt_requests();
        $state    = codela_consent_center_state_for_user( $user_id );
        $snoozes  = codela_consent_center_prompt_snoozes( $user_id );
        $registry = codela_consent_center_scopes();
        $total    = count( $requests );
        $position = 0;

        foreach ( $requests as $key => $request ) {
            $position++;
            $scope    = sanitize_key( (string) ( $request['scope'] ?? '' ) );
            $channels = array_values( array_unique( array_map( 'sanitize_key', (array) ( $request['channels'] ?? [] ) ) ) );
            if ( '' === $scope || empty( $channels ) ) {
                continue;
            }

            $all_granted = true;
            foreach ( $channels as $channel ) {
                if ( 'yes' !== (string) ( $state[ $scope ][ $channel ] ?? '' ) ) {
                    $all_granted = false;
                    break;
                }
            }
            if ( $all_granted ) {
                continue;
            }

            $signature = codela_consent_center_prompt_request_signature( $scope, $channels );
            $snooze = (array) ( $snoozes[ $key ] ?? [] );
            if (
                ! empty( $snooze['signature'] )
                && hash_equals( $signature, (string) $snooze['signature'] )
                && (int) ( $snooze['until'] ?? 0 ) > time()
            ) {
                continue;
            }

            $definition = (array) ( $registry[ $scope ] ?? [] );
            return [
                'key'           => (string) $key,
                'scope'         => $scope,
                'channels'      => $channels,
                'label'         => (string) ( $definition['label'] ?? $scope ),
                'description'   => (string) ( $definition['description'] ?? '' ),
                'channel_label' => codela_consent_center_prompt_channel_summary( $channels ),
                'signature'     => $signature,
                'position'      => $position,
                'total'         => $total,
            ];
        }

        return [];
    }
}

if ( ! function_exists( 'codela_consent_center_prompt_copy' ) ) {
    /**
     * Explain the exact benefit of the current request without bundling
     * purposes or implying that optional permission is required.
     */
    function codela_consent_center_prompt_copy( string $scope, string $channel_label ): array {
        $scope         = sanitize_key( $scope );
        $channel_label = sanitize_text_field( $channel_label );
        $copy          = [
            'title'       => __( 'Enable this preference?', 'codela-commerce-toolkit' ),
            'description' => sprintf(
                /* translators: %s: communication channel, such as email or SMS. */
                __( 'Used only for this preference via %s.', 'codela-commerce-toolkit' ),
                $channel_label
            ),
        ];

        if ( 'cart_recovery' === $scope ) {
            $copy = [
                'title'       => __( 'Would you like cart reminders?', 'codela-commerce-toolkit' ),
                'description' => sprintf(
                    /* translators: %s: communication channel, such as email or SMS. */
                    __( 'We may remind you via %s when items remain in your cart.', 'codela-commerce-toolkit' ),
                    $channel_label
                ),
            ];
        } elseif ( 'payment_reminder' === $scope ) {
            $copy = [
                'title'       => __( 'Would you like payment reminders?', 'codela-commerce-toolkit' ),
                'description' => sprintf(
                    /* translators: %s: communication channel, such as email or SMS. */
                    __( 'We may remind you via %s about an incomplete payment.', 'codela-commerce-toolkit' ),
                    $channel_label
                ),
            ];
        } elseif ( 'review_request' === $scope ) {
            $copy = [
                'title'       => __( 'Would you like a review request?', 'codela-commerce-toolkit' ),
                'description' => sprintf(
                    /* translators: %s: communication channel, such as email or SMS. */
                    __( 'We may request a review via %s after delivery.', 'codela-commerce-toolkit' ),
                    $channel_label
                ),
            ];
        } elseif ( 'live_visitor' === $scope ) {
            $copy = [
                'title'       => __( 'Allow website measurement?', 'codela-commerce-toolkit' ),
                'description' => __( 'Uses browsing activity for visitor counts and social proof.', 'codela-commerce-toolkit' ),
            ];
        }

        return $copy;
    }
}

if ( ! function_exists( 'codela_consent_center_preferences_url' ) ) {
    function codela_consent_center_preferences_url(): string {
        return function_exists( 'wc_get_account_endpoint_url' )
            ? wc_get_account_endpoint_url( 'communication-preferences' )
            : home_url( '/' );
    }
}

if ( ! function_exists( 'codela_consent_center_dashboard_url' ) ) {
    function codela_consent_center_dashboard_url(): string {
        return function_exists( 'wc_get_page_permalink' )
            ? wc_get_page_permalink( 'myaccount' )
            : home_url( '/' );
    }
}

if ( ! function_exists( 'codela_consent_center_handle_account_post' ) ) {
    /**
     * Save explicit purpose/channel choices or act on one dashboard request.
     * Both paths use POST/Redirect/GET so refreshing the account page cannot
     * repeat an audit event.
     */
    function codela_consent_center_handle_account_post(): void {
        $request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
        if ( 'POST' !== $request_method || ! isset( $_POST['codela_consent_center_action'] ) ) {
            return;
        }

        $action = sanitize_key( wp_unslash( $_POST['codela_consent_center_action'] ) );
        if ( ! in_array( $action, [ 'save_preferences', 'prompt_allow', 'prompt_snooze' ], true ) ) {
            return;
        }

        if ( ! is_user_logged_in() || ! current_user_can( 'read' ) ) {
            return;
        }

        $user_id        = get_current_user_id();
        $nonce_action   = 'codela_consent_center_' . $action;
        $signature      = '';
        $prompt_request = [];
        if ( in_array( $action, [ 'prompt_allow', 'prompt_snooze' ], true ) ) {
            $submitted_signature = isset( $_POST['codela_consent_prompt_signature'] )
                ? sanitize_text_field( wp_unslash( $_POST['codela_consent_prompt_signature'] ) )
                : '';
            $submitted_scope = isset( $_POST['codela_consent_prompt_scope'] )
                ? sanitize_key( wp_unslash( $_POST['codela_consent_prompt_scope'] ) )
                : '';
            $prompt_request = codela_consent_center_next_prompt_request( $user_id );
            $signature      = (string) ( $prompt_request['signature'] ?? '' );
            if ( '' === $signature || '' === $submitted_signature || ! hash_equals( $signature, $submitted_signature ) ) {
                wp_safe_redirect( codela_consent_center_dashboard_url() );
                exit;
            }
            if ( $submitted_scope !== (string) ( $prompt_request['scope'] ?? '' ) ) {
                wp_safe_redirect( codela_consent_center_dashboard_url() );
                exit;
            }
            $nonce_action .= '_' . $signature;
        }

        if ( 'prompt_allow' === $action ) {
            $nonce = isset( $_POST['codela_consent_prompt_allow_nonce'] )
                ? sanitize_text_field( wp_unslash( $_POST['codela_consent_prompt_allow_nonce'] ) )
                : '';
        } elseif ( 'prompt_snooze' === $action ) {
            $nonce = isset( $_POST['codela_consent_prompt_snooze_nonce'] )
                ? sanitize_text_field( wp_unslash( $_POST['codela_consent_prompt_snooze_nonce'] ) )
                : '';
        } else {
            $nonce = isset( $_POST['codela_consent_center_nonce'] )
                ? sanitize_text_field( wp_unslash( $_POST['codela_consent_center_nonce'] ) )
                : '';
        }
        if ( ! wp_verify_nonce( $nonce, $nonce_action ) ) {
            $redirect = 'save_preferences' === $action
                ? add_query_arg( 'codela_consent_result', 'security_error', codela_consent_center_preferences_url() )
                : codela_consent_center_dashboard_url();
            wp_safe_redirect( $redirect );
            exit;
        }

        if ( 'prompt_snooze' === $action ) {
            $snoozes        = codela_consent_center_prompt_snoozes( $user_id );
            $snooze_seconds = (int) apply_filters(
                'codela_consent_prompt_snooze_seconds',
                30 * DAY_IN_SECONDS,
                $user_id,
                (string) $prompt_request['scope'],
                (array) $prompt_request['channels']
            );
            $snooze_seconds = max( DAY_IN_SECONDS, min( 365 * DAY_IN_SECONDS, $snooze_seconds ) );
            $snoozes[ (string) $prompt_request['key'] ] = [
                'signature' => $signature,
                'until'     => time() + $snooze_seconds,
            ];
            update_user_meta( $user_id, '_codela_consent_prompt_snoozes', $snoozes );
            wp_safe_redirect( codela_consent_center_dashboard_url() );
            exit;
        }

        if ( 'prompt_allow' === $action ) {
            $user    = wp_get_current_user();
            $subject = [
                'user_id' => $user_id,
                'email'   => sanitize_email( (string) $user->user_email ),
                'phone'   => sanitize_text_field( (string) get_user_meta( $user_id, 'billing_phone', true ) ),
            ];
            $save_failed = false;
            foreach ( (array) $prompt_request['channels'] as $channel ) {
                $channel = sanitize_key( (string) $channel );
                if ( 'yes' === codela_consent_center_get_status( $subject, $channel, (string) $prompt_request['scope'] ) ) {
                    continue;
                }

                $event_id = codela_consent_center_record(
                    $subject,
                    $channel,
                    (string) $prompt_request['scope'],
                    'yes',
                    'my_account_dashboard',
                    [
                        'endpoint' => 'dashboard',
                        'ui'       => 'sequential_preference_request',
                    ]
                );
                if ( $event_id <= 0 ) {
                    $save_failed = true;
                }
            }
            if ( $save_failed ) {
                wp_safe_redirect( add_query_arg( 'codela_consent_prompt_result', 'save_error', codela_consent_center_dashboard_url() ) );
                exit;
            }

            $snoozes = codela_consent_center_prompt_snoozes( $user_id );
            unset( $snoozes[ (string) $prompt_request['key'] ] );
            if ( empty( $snoozes ) ) {
                delete_user_meta( $user_id, '_codela_consent_prompt_snoozes' );
            } else {
                update_user_meta( $user_id, '_codela_consent_prompt_snoozes', $snoozes );
            }

            wp_safe_redirect( codela_consent_center_dashboard_url() );
            exit;
        }

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The unslashed value is type-checked and sanitized recursively with map_deep() immediately below.
        $posted_choices = isset( $_POST['codela_consent_choice'] )
            ? wp_unslash( $_POST['codela_consent_choice'] )
            : [];
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $raw_choices    = is_array( $posted_choices )
            ? map_deep( $posted_choices, 'sanitize_text_field' )
            : [];
        $user        = wp_get_current_user();
        $subject     = [
            'user_id' => $user_id,
            'email'   => sanitize_email( (string) $user->user_email ),
            'phone'   => sanitize_text_field( (string) get_user_meta( $user_id, 'billing_phone', true ) ),
        ];
        $changed_channels = [];
        $saved_changes    = 0;
        $save_failures    = 0;

        foreach ( codela_consent_center_editable_pairs( $user_id ) as $pair ) {
            $scope   = (string) $pair['scope'];
            $channel = (string) $pair['channel'];
            $choice  = isset( $raw_choices[ $scope ][ $channel ] )
                ? sanitize_key( (string) $raw_choices[ $scope ][ $channel ] )
                : '';
            if ( ! in_array( $choice, [ 'yes', 'no' ], true ) ) {
                continue;
            }
            if ( empty( $pair['active'] ) && 'no' !== $choice ) {
                continue;
            }
            if ( $choice === codela_consent_center_get_status( $subject, $channel, $scope ) ) {
                continue;
            }

            $event_id = codela_consent_center_record(
                $subject,
                $channel,
                $scope,
                $choice,
                'my_account',
                [
                    'endpoint'           => 'communication_preferences',
                    'ui'                 => 'purpose_channel_preference',
                    'defer_channel_sync' => 1,
                ]
            );
            if ( $event_id > 0 ) {
                $changed_channels[ $channel ] = true;
                $saved_changes++;
            } else {
                $save_failures++;
            }
        }

        if ( function_exists( 'codela_consent_sync_enqueue_consent' ) ) {
            foreach ( array_keys( $changed_channels ) as $channel ) {
                codela_consent_sync_enqueue_consent(
                    $subject,
                    (string) $channel,
                    'no',
                    'my_account',
                    [
                        'scope' => 'channel_aggregate',
                        'ui'    => 'purpose_channel_preference',
                    ]
                );
            }
        }

        $result = $save_failures > 0
            ? ( $saved_changes > 0 ? 'partial_error' : 'save_error' )
            : 'saved';
        wp_safe_redirect( add_query_arg( 'codela_consent_result', $result, codela_consent_center_preferences_url() ) );
        exit;
    }
}
add_action( 'template_redirect', 'codela_consent_center_handle_account_post', 8 );

if ( ! function_exists( 'codela_consent_center_render_preferences_endpoint' ) ) {
    function codela_consent_center_render_preferences_endpoint(): void {
        if ( ! is_user_logged_in() ) {
            echo '<p>' . esc_html__( 'Please log in to manage your preferences.', 'codela-commerce-toolkit' ) . '</p>';
            return;
        }

        $user_id     = get_current_user_id();
        $preferences = codela_consent_center_active_preferences();
        foreach ( codela_consent_center_historical_preferences( $user_id ) as $scope => $preference ) {
            $preferences[ 'historical_' . sanitize_key( (string) $scope ) ] = $preference;
        }
        $state  = codela_consent_center_state_for_user( $user_id );
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only allowlisted PRG status; it never authorizes or mutates state.
        $result = isset( $_GET['codela_consent_result'] )
            ? sanitize_key( wp_unslash( $_GET['codela_consent_result'] ) )
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( 'saved' === $result ) {
            echo '<div class="woocommerce-message" role="status">' . esc_html__( 'Your preferences have been updated.', 'codela-commerce-toolkit' ) . '</div>';
        } elseif ( 'partial_error' === $result ) {
            echo '<div class="woocommerce-error" role="alert">' . esc_html__( 'Some preferences could not be saved. Please review your choices and try again.', 'codela-commerce-toolkit' ) . '</div>';
        } elseif ( 'save_error' === $result ) {
            echo '<div class="woocommerce-error" role="alert">' . esc_html__( 'Your preferences could not be saved. Please try again.', 'codela-commerce-toolkit' ) . '</div>';
        } elseif ( 'security_error' === $result ) {
            echo '<div class="woocommerce-error" role="alert">' . esc_html__( 'Security check failed. Please try again.', 'codela-commerce-toolkit' ) . '</div>';
        }

        codela_enqueue_inline_style(
            'codela-consent-center-preferences',
            <<<'CSS'
            .codela-prefs{min-width:0;max-width:100%;overflow-wrap:anywhere;--cp-accent:var(--cdl-account-accent,#111);--cp-text:var(--cdl-account-ink,#111);--cp-muted:var(--cdl-account-muted,#686868);--cp-border:var(--cdl-account-line,#dedede);--cp-bg:var(--cdl-account-surface,#fff);--cp-soft:var(--cdl-account-soft,#f7f7f7);}
            .codela-prefs h2{margin:0 0 7px;font-size:23px;font-weight:700;line-height:1.25;color:var(--cp-text);letter-spacing:-.015em;}
            .codela-prefs-intro{margin:0 0 20px;color:var(--cp-muted);font-size:14px;line-height:1.65;}
            .codela-prefs-section{margin:0 0 18px;border:1px solid var(--cp-border);border-radius:var(--cdl-sf-radius-surface,4px);background:var(--cp-bg);overflow:hidden;}
            .codela-prefs-section-head{padding:14px 18px;background:var(--cp-soft);border-bottom:1px solid var(--cp-border);}
            .codela-prefs-section-head h3{margin:0;color:var(--cp-text);font-size:15px;font-weight:700;line-height:1.35;}
            .codela-prefs-section-head p{margin:4px 0 0;color:var(--cp-muted);font-size:12.5px;line-height:1.5;}
            .codela-prefs-section--historical summary{position:relative;padding:14px 44px 14px 18px;background:var(--cp-soft);cursor:pointer;list-style:none;}
            .codela-prefs-section--historical summary::-webkit-details-marker{display:none;}
            .codela-prefs-section--historical summary:after{content:"+";position:absolute;right:18px;top:50%;transform:translateY(-50%);color:var(--cp-muted);font-size:20px;font-weight:400;}
            .codela-prefs-section--historical[open] summary{border-bottom:1px solid var(--cp-border);}
            .codela-prefs-section--historical[open] summary:after{content:"−";}
            .codela-prefs-section--historical summary h3{margin:0;color:var(--cp-text);font-size:15px;font-weight:700;line-height:1.35;}
            .codela-prefs-section--historical summary p{margin:4px 0 0;color:var(--cp-muted);font-size:12.5px;line-height:1.5;}
            .codela-prefs-purpose{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,240px);gap:22px;align-items:center;padding:17px 18px;border-bottom:1px solid var(--cp-border);}
            .codela-prefs-purpose:last-child{border-bottom:0;}
            .codela-prefs-purpose-copy{min-width:0}.codela-prefs-purpose-copy strong{display:block;margin:0 0 4px;color:var(--cp-text);font-size:14px;font-weight:700;line-height:1.4;}
            .codela-prefs-purpose-copy span{display:block;color:var(--cp-muted);font-size:13px;line-height:1.55;}
            .codela-prefs-channels{display:grid;gap:9px;min-width:0;}
            .codela-prefs-channel{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:12px;min-width:0;margin:0;padding:0;border:0;}
            .codela-prefs-channel-label{display:flex;align-self:stretch;align-items:center;width:auto;max-width:none;margin:0;padding:0;color:var(--cp-text);font-size:12.5px;font-weight:650;line-height:1.35;overflow-wrap:anywhere;}
            .codela-prefs-choice{display:grid;grid-template-columns:1fr 1fr;min-width:132px;padding:3px;border:1px solid var(--cp-border);border-radius:var(--cdl-sf-radius-control,2px);background:var(--cp-soft);}
            .codela-prefs-choice label{position:relative;margin:0;cursor:pointer;}
            .codela-prefs-choice input{position:absolute;opacity:0;pointer-events:none;}
            .codela-prefs-choice span{display:flex;align-items:center;justify-content:center;min-height:44px;box-sizing:border-box;padding:5px 9px;border-radius:var(--cdl-sf-radius-control,2px);color:var(--cp-muted);font-size:11.5px;font-weight:650;line-height:1.25;text-align:center;white-space:nowrap;}
            .codela-prefs-choice input:checked + span{background:var(--cp-accent);color:var(--cdl-account-on-accent,#fff);}
            .codela-prefs-choice input:focus-visible + span{outline:2px solid var(--cp-accent);outline-offset:2px;}
            .codela-prefs-choice.is-single{grid-template-columns:1fr;min-width:132px;}
            .codela-prefs-choice.is-single input:checked + span{background:var(--cdl-sf-danger-soft,#faf0ee);color:var(--cdl-sf-danger,#a12b23);}
            .codela-prefs-empty{margin:0;padding:18px;border:1px solid var(--cp-border);border-radius:var(--cdl-sf-radius-surface,4px);background:var(--cp-soft);color:var(--cp-muted);font-size:14px;line-height:1.6;}
            .codela-prefs-footer{margin:17px 0 0;color:var(--cp-muted);font-size:12.5px;line-height:1.6;}
            .codela-prefs-actions{display:flex;justify-content:flex-end;margin-top:16px;}
            .codela-prefs-save{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:10px 20px!important;border:1px solid var(--cp-accent)!important;border-radius:var(--cdl-sf-radius-control,2px)!important;background:var(--cp-accent)!important;color:var(--cdl-account-on-accent,#fff)!important;font-size:12px!important;font-weight:600!important;letter-spacing:var(--cdl-sf-label-tracking,.08em);text-transform:uppercase;line-height:1.2!important;cursor:pointer;}
            .codela-prefs-save:hover{filter:brightness(.94);}
            @media(max-width:1000px){
                .codela-prefs h2{font-size:21px;}
                .codela-prefs-purpose{grid-template-columns:1fr;gap:14px;padding:16px;}
                .codela-prefs-channels{min-width:0;}
                .codela-prefs-channel{gap:9px;}
                .codela-prefs-channel-label{max-width:none;font-size:13px;}
                .codela-prefs-choice{min-width:142px;}
                .codela-prefs-choice span{padding:6px 10px;font-size:12px;}
                .codela-prefs-actions{justify-content:stretch;}
                .codela-prefs-save{width:100%;}
            }
            @media(max-width:380px){
                .codela-prefs-channel{gap:7px;}
                .codela-prefs-channel-label{font-size:12px;}
                .codela-prefs-choice{min-width:132px;}
                .codela-prefs-choice span{padding:6px 7px;font-size:11.5px;}
            }
CSS
        );

        echo '<section class="codela-prefs" aria-labelledby="codela-prefs-title">';
        echo '<h2 id="codela-prefs-title">' . esc_html__( 'My Preferences', 'codela-commerce-toolkit' ) . '</h2>';
        echo '<p class="codela-prefs-intro">' . esc_html__( 'Choose separately which optional reminders and features you allow. Essential order, invoice, delivery and support notifications are not changed here.', 'codela-commerce-toolkit' ) . '</p>';

        if ( empty( $preferences ) ) {
            echo '<p class="codela-prefs-empty">' . esc_html__( 'There are currently no optional preferences that require your choice.', 'codela-commerce-toolkit' ) . '</p>';
            echo '</section>';
            return;
        }

        echo '<form method="post" class="codela-consent-center-form">';
        echo '<input type="hidden" name="codela_consent_center_action" value="save_preferences">';
        wp_nonce_field( 'codela_consent_center_save_preferences', 'codela_consent_center_nonce' );

        $sections = [
            'communication' => [
                'label'       => __( 'Optional reminders', 'codela-commerce-toolkit' ),
                'description' => __( 'Decide by purpose and delivery channel. Leaving a choice empty does not grant permission.', 'codela-commerce-toolkit' ),
            ],
            'privacy' => [
                'label'       => __( 'Website privacy preferences', 'codela-commerce-toolkit' ),
                'description' => __( 'Control optional measurement features that are currently active on this store.', 'codela-commerce-toolkit' ),
            ],
            'historical' => [
                'label'       => __( 'Previously granted permissions', 'codela-commerce-toolkit' ),
                'description' => __( 'These features or channels are not currently active, but you can still withdraw permissions you granted earlier.', 'codela-commerce-toolkit' ),
            ],
        ];

        foreach ( $sections as $category => $section ) {
            $items = array_filter(
                $preferences,
                static function( $preference ) use ( $category ): bool {
                    return $category === (string) ( $preference['category'] ?? '' );
                }
            );
            if ( empty( $items ) ) {
                continue;
            }

            if ( 'historical' === $category ) {
                echo '<details class="codela-prefs-section codela-prefs-section--historical">';
                echo '<summary><h3>' . esc_html( (string) $section['label'] ) . '</h3>';
                echo '<p>' . esc_html( (string) $section['description'] ) . '</p></summary>';
            } else {
                echo '<div class="codela-prefs-section">';
                echo '<div class="codela-prefs-section-head"><h3>' . esc_html( (string) $section['label'] ) . '</h3>';
                echo '<p>' . esc_html( (string) $section['description'] ) . '</p></div>';
            }

            foreach ( $items as $preference ) {
                $scope = sanitize_key( (string) ( $preference['scope'] ?? '' ) );
                echo '<div class="codela-prefs-purpose">';
                echo '<div class="codela-prefs-purpose-copy"><strong>' . esc_html( (string) ( $preference['label'] ?? $scope ) ) . '</strong>';
                echo '<span>' . esc_html( (string) ( $preference['description'] ?? '' ) ) . '</span></div>';
                echo '<div class="codela-prefs-channels">';

                foreach ( (array) ( $preference['channels'] ?? [] ) as $channel => $channel_label ) {
                    $channel   = sanitize_key( (string) $channel );
                    $status    = (string) ( $state[ $scope ][ $channel ] ?? '' );
                    $field_id  = 'codela-consent-' . $scope . '-' . $channel;
                    $field     = 'codela_consent_choice[' . $scope . '][' . $channel . ']';
                    echo '<div class="codela-prefs-channel" role="group" aria-labelledby="' . esc_attr( $field_id . '-label' ) . '">';
                    echo '<span id="' . esc_attr( $field_id . '-label' ) . '" class="codela-prefs-channel-label">' . esc_html( (string) $channel_label ) . '</span>';
                    if ( 'historical' === $category ) {
                        echo '<div class="codela-prefs-choice is-single">';
                        echo '<label for="' . esc_attr( $field_id . '-no' ) . '"><input id="' . esc_attr( $field_id . '-no' ) . '" type="checkbox" name="' . esc_attr( $field ) . '" value="no"><span>' . esc_html__( 'Withdraw permission', 'codela-commerce-toolkit' ) . '</span></label>';
                    } else {
                        echo '<div class="codela-prefs-choice">';
                        echo '<label for="' . esc_attr( $field_id . '-yes' ) . '"><input id="' . esc_attr( $field_id . '-yes' ) . '" type="radio" name="' . esc_attr( $field ) . '" value="yes" ' . checked( $status, 'yes', false ) . '><span>' . esc_html__( 'Allow', 'codela-commerce-toolkit' ) . '</span></label>';
                        echo '<label for="' . esc_attr( $field_id . '-no' ) . '"><input id="' . esc_attr( $field_id . '-no' ) . '" type="radio" name="' . esc_attr( $field ) . '" value="no" ' . checked( $status, 'no', false ) . '><span>' . esc_html__( 'Do not allow', 'codela-commerce-toolkit' ) . '</span></label>';
                    }
                    echo '</div></div>';
                }

                echo '</div></div>';
            }
            echo 'historical' === $category ? '</details>' : '</div>';
        }

        echo '<p class="codela-prefs-footer">' . esc_html__( 'You can change these choices at any time. Operational data use for payment, delivery, accounting, fraud prevention and support is not controlled by these optional preferences.', 'codela-commerce-toolkit' ) . '</p>';
        echo '<div class="codela-prefs-actions"><button type="submit" class="button codela-prefs-save">' . esc_html__( 'Save preferences', 'codela-commerce-toolkit' ) . '</button></div>';
        echo '</form></section>';
    }
}
add_action( 'woocommerce_account_communication-preferences_endpoint', 'codela_consent_center_render_preferences_endpoint' );

if ( ! function_exists( 'codela_consent_center_render_dashboard_prompt' ) ) {
    function codela_consent_center_render_dashboard_prompt(): void {
        if ( ! is_user_logged_in() ) {
            return;
        }

        $user_id = get_current_user_id();
        $request = codela_consent_center_next_prompt_request( $user_id );
        if ( empty( $request ) ) {
            return;
        }

        $signature = (string) $request['signature'];
        $copy      = codela_consent_center_prompt_copy(
            (string) $request['scope'],
            (string) $request['channel_label']
        );
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only allowlisted PRG status; it never authorizes or mutates state.
        $result = isset( $_GET['codela_consent_prompt_result'] )
            ? sanitize_key( wp_unslash( $_GET['codela_consent_prompt_result'] ) )
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        codela_enqueue_inline_style(
            'codela-consent-center-dashboard-prompt',
            <<<'CSS'
            .codela-consent-prompt{--ccp-accent:var(--cdl-account-accent,#111);position:relative;margin:26px 0 0;padding:20px;border:1px solid var(--cdl-account-line,#dedede);border-radius:var(--cdl-sf-radius-surface,4px);background:var(--cdl-account-soft,#f7f7f7);box-shadow:none;}
            .codela-consent-prompt__head{display:grid;grid-template-columns:40px minmax(0,1fr);gap:14px;align-items:start;}
            .codela-consent-prompt__icon{display:flex;align-items:center;justify-content:center;width:40px;height:40px;border:1px solid var(--cdl-account-line,#dedede);border-radius:var(--cdl-sf-radius-surface,4px);background:var(--cdl-account-surface,#fff);color:var(--cdl-account-ink,#111);}
            .codela-consent-prompt__icon:before{content:"";display:block;width:22px;height:22px;background:currentColor;-webkit-mask:url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' xmlns='http://www.w3.org/2000/svg' fill='none' stroke='black' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9'/%3E%3Cpath d='M10 21h4'/%3E%3C/svg%3E") center/contain no-repeat;mask:url("data:image/svg+xml,%3Csvg viewBox='0 0 24 24' xmlns='http://www.w3.org/2000/svg' fill='none' stroke='black' stroke-width='1.8' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9'/%3E%3Cpath d='M10 21h4'/%3E%3C/svg%3E") center/contain no-repeat;}
            .codela-consent-prompt__copy{min-width:0;}
            .codela-consent-prompt__eyebrow{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 6px;color:var(--cdl-account-muted,#686868);font-size:var(--cdl-sf-label-size,11px);font-weight:600;line-height:1.4;letter-spacing:var(--cdl-sf-label-tracking,.08em);text-transform:uppercase;}
            .codela-consent-prompt__channel{display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;background:var(--cdl-account-surface,#fff);border:1px solid var(--cdl-account-line,#dedede);color:var(--cdl-account-muted,#686868);font-size:10px;font-weight:650;line-height:1.3;letter-spacing:.04em;}
            .codela-consent-prompt__copy h2{margin:0;color:var(--cdl-account-ink,#111);font-size:17px;font-weight:650;line-height:1.35;letter-spacing:-.01em;}
            .codela-consent-prompt__description{margin:6px 0 0;color:var(--cdl-account-muted,#686868);font-size:13.5px;line-height:1.62;}
            .codela-consent-prompt__error{margin:14px 0 0;padding:10px 12px;border:1px solid var(--cdl-sf-danger,#a12b23);border-radius:var(--cdl-sf-radius-control,2px);background:var(--cdl-sf-danger-soft,#faf0ee);color:var(--cdl-sf-danger,#a12b23);font-size:12.5px;line-height:1.5;}
            .codela-consent-prompt__actions{display:flex;flex-wrap:wrap;gap:9px;align-items:center;margin-top:17px;}
            .codela-consent-prompt__actions form{margin:0;}
            .codela-consent-prompt__allow,.codela-consent-prompt__snooze{display:inline-flex!important;align-items:center!important;justify-content:center!important;width:auto;min-height:42px;margin:0!important;padding:9px 16px!important;border-radius:var(--cdl-sf-radius-control,2px)!important;font-size:12px!important;font-weight:600!important;line-height:1.2!important;letter-spacing:var(--cdl-sf-label-tracking,.08em);text-transform:uppercase;text-decoration:none!important;white-space:nowrap;box-shadow:none!important;}
            .codela-consent-prompt__allow{border:1px solid var(--ccp-accent)!important;background:var(--ccp-accent)!important;color:var(--cdl-account-on-accent,#fff)!important;}
            .codela-consent-prompt__snooze{border:1px solid var(--cdl-account-line,#dedede)!important;background:var(--cdl-account-surface,#fff)!important;color:var(--cdl-account-ink,#111)!important;}
            .codela-consent-prompt__manage{margin-left:auto;color:var(--cdl-account-muted,#686868)!important;font-size:12.5px;font-weight:600;line-height:1.4;text-decoration:underline;text-underline-offset:3px;}
            .codela-consent-prompt__manage:hover{color:var(--cdl-account-ink,#111)!important;}
            @media(max-width:700px){
                .codela-consent-prompt{margin:22px 0 0;padding:17px 0 2px;border:0;border-top:1px solid var(--cdl-account-line,#dedede);border-radius:0;background:transparent;box-shadow:none;}
                .codela-consent-prompt__head{display:block;}
                .codela-consent-prompt__icon{display:none;}
                .codela-consent-prompt__eyebrow{gap:6px;margin:0 0 5px;color:var(--cdl-account-muted,#64748b);font-size:12px;font-weight:600;letter-spacing:.015em;}
                .codela-consent-prompt__channel{padding:0;border:0;border-radius:0;background:transparent;color:inherit;font-size:12px;font-weight:600;}
                .codela-consent-prompt__copy h2{color:var(--cdl-account-ink,#0f172a);font-size:17px;font-weight:650;line-height:1.35;letter-spacing:-.01em;}
                .codela-consent-prompt__description{display:none;}
                .codela-consent-prompt__error{margin:8px 0 0;padding:7px 9px;font-size:11px;}
                .codela-consent-prompt__actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px;}
                .codela-consent-prompt__actions form{width:auto;min-width:0;flex:0 0 auto;}
                .codela-consent-prompt__allow,.codela-consent-prompt__snooze{width:auto!important;height:32px!important;min-height:32px!important;padding:5px 12px!important;border-radius:4px!important;font-size:12.5px!important;font-weight:650!important;}
                .codela-consent-prompt__manage{display:none;}
            }
CSS
        );

        echo '<aside class="codela-consent-prompt" aria-labelledby="codela-consent-prompt-title">';
        echo '<div class="codela-consent-prompt__head"><span class="codela-consent-prompt__icon" aria-hidden="true"></span>';
        echo '<div class="codela-consent-prompt__copy">';
        echo '<div class="codela-consent-prompt__eyebrow"><span>';
        echo esc_html(
            sprintf(
                /* translators: 1: current preference number, 2: total preference count. */
                __( 'Preference %1$d/%2$d', 'codela-commerce-toolkit' ),
                (int) $request['position'],
                (int) $request['total']
            )
        );
        echo '</span><span class="codela-consent-prompt__channel">' . esc_html( (string) $request['channel_label'] ) . '</span></div>';
        echo '<h2 id="codela-consent-prompt-title">' . esc_html( (string) $copy['title'] ) . '</h2>';
        echo '<p class="codela-consent-prompt__description">';
        echo esc_html( (string) $copy['description'] );
        echo '</p>';
        echo '</div></div>';
        if ( 'save_error' === $result ) {
            echo '<p class="codela-consent-prompt__error" role="alert">' . esc_html__( 'Your choice could not be saved. Please try again.', 'codela-commerce-toolkit' ) . '</p>';
        }
        echo '<div class="codela-consent-prompt__actions">';
        echo '<form method="post">';
        echo '<input type="hidden" name="codela_consent_center_action" value="prompt_allow">';
        echo '<input type="hidden" name="codela_consent_prompt_signature" value="' . esc_attr( $signature ) . '">';
        echo '<input type="hidden" name="codela_consent_prompt_scope" value="' . esc_attr( (string) $request['scope'] ) . '">';
        wp_nonce_field( 'codela_consent_center_prompt_allow_' . $signature, 'codela_consent_prompt_allow_nonce' );
        echo '<button type="submit" class="button codela-consent-prompt__allow">' . esc_html__( 'Allow', 'codela-commerce-toolkit' ) . '</button>';
        echo '</form>';
        echo '<form method="post">';
        echo '<input type="hidden" name="codela_consent_center_action" value="prompt_snooze">';
        echo '<input type="hidden" name="codela_consent_prompt_signature" value="' . esc_attr( $signature ) . '">';
        echo '<input type="hidden" name="codela_consent_prompt_scope" value="' . esc_attr( (string) $request['scope'] ) . '">';
        wp_nonce_field( 'codela_consent_center_prompt_snooze_' . $signature, 'codela_consent_prompt_snooze_nonce' );
        echo '<button type="submit" class="button codela-consent-prompt__snooze">' . esc_html__( 'In 30 days', 'codela-commerce-toolkit' ) . '</button>';
        echo '</form>';
        echo '<a class="codela-consent-prompt__manage" href="' . esc_url( codela_consent_center_preferences_url() ) . '">' . esc_html__( 'Review all preferences', 'codela-commerce-toolkit' ) . '</a>';
        echo '</div></aside>';
    }
}
add_action( 'woocommerce_account_dashboard', 'codela_consent_center_render_dashboard_prompt', 5 );

add_action( 'wp_loaded', static function() {
    if ( get_option( 'codela_consent_center_endpoint_flushed', '' ) !== '20260505_5' ) {
        flush_rewrite_rules( false );
        update_option( 'codela_consent_center_endpoint_flushed', '20260505_5', false );
    }
}, 20 );

add_action( 'show_user_profile', 'codela_consent_center_render_admin_user_history' );
add_action( 'edit_user_profile', 'codela_consent_center_render_admin_user_history' );

if ( ! function_exists( 'codela_consent_center_render_admin_user_history' ) ) {
    function codela_consent_center_render_admin_user_history( $user ): void {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ! $user || empty( $user->ID ) ) {
            return;
        }

        $history = codela_consent_center_history( [ 'user_id' => (int) $user->ID, 'limit' => 20 ] );
        $prefs   = codela_consent_center_state_for_user( (int) $user->ID );

        echo '<h2>' . esc_html__( 'Codela Consent Core', 'codela-commerce-toolkit' ) . '</h2>';
        echo '<table class="form-table" role="presentation"><tbody><tr><th>' . esc_html__( 'Current preferences', 'codela-commerce-toolkit' ) . '</th><td>';
        if ( empty( $prefs ) ) {
            echo '<p>' . esc_html__( 'No explicit optional permissions recorded yet.', 'codela-commerce-toolkit' ) . '</p>';
        } else {
            $channels = codela_consent_center_channels();
            echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Scope', 'codela-commerce-toolkit' ) . '</th>';
            foreach ( $channels as $channel ) {
                echo '<th>' . esc_html( codela_consent_center_channel_label( (string) $channel ) ) . '</th>';
            }
            echo '</tr></thead><tbody>';
            foreach ( codela_consent_center_scopes() as $scope => $def ) {
                if ( ! empty( $def['required'] ) ) {
                    continue;
                }
                echo '<tr><td>' . esc_html( (string) ( $def['label'] ?? $scope ) ) . '</td>';
                foreach ( $channels as $channel ) {
                    $status = (string) ( $prefs[ $scope ][ $channel ] ?? '—' );
                    echo '<td>' . esc_html( $status ) . '</td>';
                }
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        echo '</td></tr><tr><th>' . esc_html__( 'Recent consent history', 'codela-commerce-toolkit' ) . '</th><td>';
        if ( empty( $history ) ) {
            echo '<p>' . esc_html__( 'No consent history found for this customer.', 'codela-commerce-toolkit' ) . '</p>';
        } else {
            echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Date', 'codela-commerce-toolkit' ) . '</th><th>' . esc_html__( 'Scope', 'codela-commerce-toolkit' ) . '</th><th>' . esc_html__( 'Channel', 'codela-commerce-toolkit' ) . '</th><th>' . esc_html__( 'Status', 'codela-commerce-toolkit' ) . '</th><th>' . esc_html__( 'Source', 'codela-commerce-toolkit' ) . '</th></tr></thead><tbody>';
            foreach ( $history as $row ) {
                echo '<tr><td>' . esc_html( (string) $row['created_at'] ) . '</td><td>' . esc_html( (string) $row['scope'] ) . '</td><td>' . esc_html( (string) $row['channel'] ) . '</td><td>' . esc_html( codela_consent_center_public_status( (string) $row['status'] ) ) . '</td><td>' . esc_html( (string) $row['source'] ) . '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</td></tr></tbody></table>';
    }
}

