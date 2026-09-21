<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- External consent sync queue uses a plugin-owned custom table with prepared values and table names derived from $wpdb->prefix.
/**
 * Consent synchronization queue.
 *
 * Twilio remains the delivery provider. This layer records commercial-message
 * opt-in/opt-out changes and optionally sends them to an external consent
 * registry adapter. The adapter can map this generic payload to any regional
 * registry or CRM without coupling this plugin to one country or vendor.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'codela_consent_sync_table_name' ) ) {
    function codela_consent_sync_table_name(): string {
        global $wpdb;
        return $wpdb->prefix . 'codela_consent_sync_queue';
    }
}

if ( ! function_exists( 'codela_consent_sync_maybe_install_table' ) ) {
    function codela_consent_sync_maybe_install_table(): void {
        $schema = '20260505_1';
        if ( get_option( 'codela_consent_sync_queue_schema', '' ) === $schema ) {
            return;
        }

        global $wpdb;
        $table           = codela_consent_sync_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned DEFAULT NULL,
            channel varchar(20) NOT NULL,
            registry_channel varchar(20) NOT NULL,
            recipient varchar(191) NOT NULL,
            recipient_hash char(64) NOT NULL,
            consent_status varchar(10) NOT NULL,
            source varchar(80) NOT NULL DEFAULT '',
            provider varchar(40) NOT NULL DEFAULT 'custom_webhook',
            brand_code varchar(80) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'pending',
            attempts smallint unsigned NOT NULL DEFAULT 0,
            http_code smallint unsigned DEFAULT NULL,
            last_error text DEFAULT NULL,
            response_body text DEFAULT NULL,
            payload_json longtext DEFAULT NULL,
            synced_at datetime DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY recipient_channel (recipient_hash, channel),
            KEY status_attempts (status, attempts),
            KEY order_id (order_id),
            KEY created_at (created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
        update_option( 'codela_consent_sync_queue_schema', $schema, false );
    }
}

if ( ! function_exists( 'codela_consent_sync_default_settings' ) ) {
    function codela_consent_sync_default_settings(): array {
        return [
            'consent_sync_enabled'     => 0,
            'consent_sync_auto_sync'   => 1,
            'consent_sync_strict_gate' => 0,
            'consent_sync_provider'    => 'custom_webhook',
            'consent_sync_endpoint'    => '',
            'consent_sync_api_key'     => '',
            'consent_sync_brand_code'  => '',
        ];
    }
}

if ( ! function_exists( 'codela_consent_sync_get_settings' ) ) {
    function codela_consent_sync_get_settings(): array {
        $raw = get_option( 'codela_kvkk_settings', null );
        $raw = function_exists( 'codela_b64_unserialize' ) ? codela_b64_unserialize( $raw ) : [];
        $s   = array_merge( codela_consent_sync_default_settings(), is_array( $raw ) ? $raw : [] );

        if ( ! empty( $s['consent_sync_api_key'] ) && function_exists( 'codela_decrypt_secret' ) ) {
            $s['consent_sync_api_key'] = codela_decrypt_secret( $s['consent_sync_api_key'] );
        }

        $s['consent_sync_enabled']     = ! empty( $s['consent_sync_enabled'] ) ? 1 : 0;
        $s['consent_sync_auto_sync']   = ! empty( $s['consent_sync_auto_sync'] ) ? 1 : 0;
        $s['consent_sync_strict_gate'] = ! empty( $s['consent_sync_strict_gate'] ) ? 1 : 0;
        $s['consent_sync_provider']    = sanitize_key( (string) ( $s['consent_sync_provider'] ?? 'custom_webhook' ) );
        $s['consent_sync_endpoint']    = esc_url_raw( (string) ( $s['consent_sync_endpoint'] ?? '' ) );
        $s['consent_sync_brand_code']  = sanitize_text_field( (string) ( $s['consent_sync_brand_code'] ?? '' ) );

        return $s;
    }
}

if ( ! function_exists( 'codela_consent_sync_channel' ) ) {
    function codela_consent_sync_channel( string $channel ): string {
        $channel = strtolower( $channel );
        if ( 'email' === $channel ) {
            return 'email';
        }
        if ( in_array( $channel, [ 'sms', 'whatsapp' ], true ) ) {
            return 'message';
        }
        return '';
    }
}

if ( ! function_exists( 'codela_consent_sync_normalize_recipient' ) ) {
    function codela_consent_sync_normalize_recipient( string $recipient, string $channel ): string {
        $channel   = strtolower( $channel );
        $recipient = trim( $recipient );

        if ( 'email' === $channel ) {
            $email = sanitize_email( $recipient );
            return is_email( $email ) ? strtolower( $email ) : '';
        }

        if ( 0 === strpos( $recipient, '+' ) ) {
            $digits = preg_replace( '/[^0-9]/', '', $recipient );
            return $digits ? '+' . $digits : '';
        }

        $digits = preg_replace( '/[^0-9]/', '', $recipient );
        return $digits ? '+' . $digits : '';
    }
}

if ( ! function_exists( 'codela_consent_sync_order_recipient' ) ) {
    function codela_consent_sync_order_recipient( $order, string $channel ): string {
        if ( is_array( $order ) ) {
            if ( 'email' === strtolower( $channel ) ) {
                return codela_consent_sync_normalize_recipient( (string) ( $order['email'] ?? $order['recipient'] ?? '' ), 'email' );
            }
            return codela_consent_sync_normalize_recipient( (string) ( $order['phone'] ?? $order['recipient'] ?? '' ), $channel );
        }

        $order_obj = null;
        if ( $order instanceof \WC_Order ) {
            $order_obj = $order;
        } elseif ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
            $order_obj = wc_get_order( (int) $order );
        }

        if ( ! $order_obj ) {
            return '';
        }

        if ( 'email' === strtolower( $channel ) ) {
            return codela_consent_sync_normalize_recipient( (string) $order_obj->get_billing_email(), 'email' );
        }

        return codela_consent_sync_normalize_recipient( (string) $order_obj->get_billing_phone(), $channel );
    }
}

if ( ! function_exists( 'codela_consent_sync_consent_status' ) ) {
    function codela_consent_sync_consent_status( $consent ): string {
        $consent = strtolower( sanitize_key( (string) $consent ) );
        return in_array( $consent, [ 'yes', 'opt_in', 'approved', '1', 'true' ], true ) ? 'opt_in' : 'opt_out';
    }
}

if ( ! function_exists( 'codela_consent_sync_channel_status' ) ) {
    /**
     * Resolve the channel-level status sent to an external consent registry.
     *
     * Local consent remains purpose-specific. A revoked purpose must not opt
     * the recipient out externally while another optional communication
     * purpose on the same channel is still granted.
     *
     * @param mixed  $subject          Order, identity array or identifier.
     * @param string $channel          Local communication channel.
     * @param mixed  $fallback_consent Requested status when Consent Core is unavailable.
     */
    function codela_consent_sync_channel_status( $subject, string $channel, $fallback_consent ): string {
        $fallback = codela_consent_sync_consent_status( $fallback_consent );
        $channel  = sanitize_key( $channel );

        if (
            ! function_exists( 'codela_consent_center_scopes' )
            || ! function_exists( 'codela_consent_center_get_status' )
            || ! function_exists( 'codela_consent_center_scope_channels' )
        ) {
            return $fallback;
        }

        foreach ( codela_consent_center_scopes() as $scope => $definition ) {
            $scope      = sanitize_key( (string) $scope );
            $definition = is_array( $definition ) ? $definition : [];

            if (
                '' === $scope
                || ! empty( $definition['required'] )
                || 'optional_communication' !== sanitize_key( (string) ( $definition['category'] ?? '' ) )
                || ! in_array( $channel, codela_consent_center_scope_channels( $scope ), true )
            ) {
                continue;
            }

            if ( 'yes' === codela_consent_center_get_status( $subject, $channel, $scope ) ) {
                return 'opt_in';
            }
        }

        return 'opt_out';
    }
}

if ( ! function_exists( 'codela_consent_sync_enqueue_consent' ) ) {
    function codela_consent_sync_enqueue_consent( $order, string $channel, $consent, string $source = 'kvkk', array $extra = [] ): int {
        $settings = codela_consent_sync_get_settings();
        if ( empty( $settings['consent_sync_enabled'] ) ) {
            return 0;
        }

        codela_consent_sync_maybe_install_table();

        $order_obj = null;
        if ( $order instanceof \WC_Order ) {
            $order_obj = $order;
        } elseif ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
            $order_obj = wc_get_order( (int) $order );
        }

        $channel          = strtolower( sanitize_key( $channel ) );
        $registry_channel = codela_consent_sync_channel( $channel );
        $recipient        = codela_consent_sync_order_recipient( $order_obj ?: $order, $channel );
        if ( '' === $registry_channel || '' === $recipient ) {
            return 0;
        }

        global $wpdb;
        $now    = current_time( 'mysql' );
        $status = codela_consent_sync_channel_status( $order_obj ?: $order, $channel, $consent );
        // Internal lookup/dedup identifier only. Derived from the plugin-owned key
        // (never an auth salt) and intentionally excluded from the payload sent to the
        // external registry below — the raw recipient is already provided there, so the
        // hash would be redundant and must never carry a site secret off-site.
        $recipient_hash = hash_hmac( 'sha256', strtolower( $recipient ), codela_hash_key() );
        $payload = [
            'brand_code'     => (string) $settings['consent_sync_brand_code'],
            'recipient'      => $recipient,
            'channel'        => $registry_channel,
            'local_channel'  => $channel,
            'consent'        => $status,
            'source'         => sanitize_key( $source ),
            'scope'          => sanitize_key( (string) ( $extra['scope'] ?? 'marketing' ) ),
            'consent_basis'  => 'channel_optional_communication_aggregate',
            'order_id'       => $order_obj ? (int) $order_obj->get_id() : absint( $extra['order_id'] ?? 0 ),
            'created_at'     => $now,
            'extra'          => $extra,
        ];

        $inserted = $wpdb->insert(
            codela_consent_sync_table_name(),
            [
                'order_id'       => (int) $payload['order_id'],
                'channel'        => $channel,
                'registry_channel' => $registry_channel,
                'recipient'      => $recipient,
                'recipient_hash' => $recipient_hash,
                'consent_status' => $status,
                'source'         => $payload['source'],
                'provider'       => (string) $settings['consent_sync_provider'],
                'brand_code'     => (string) $settings['consent_sync_brand_code'],
                'status'         => 'pending',
                'attempts'       => 0,
                'payload_json'   => wp_json_encode( $payload ),
                'created_at'     => $now,
                'updated_at'     => $now,
            ],
            [ '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' ]
        );

        if ( ! $inserted ) {
            return 0;
        }

        $id = (int) $wpdb->insert_id;

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'consent-sync', 'consent_queued', $payload['order_id'] ?: null, [
                'title'           => __( 'Consent record queued', 'codela-commerce-toolkit' ),
                'status'          => 'pending',
                'category'        => 'privacy',
                'channel'         => $channel,
                'registry_channel' => $registry_channel,
                'consent_status'  => $status,
                'recipient_hash'  => $recipient_hash,
                'consent_sync_queue_id'    => $id,
            ] );
        }

        if ( ! empty( $settings['consent_sync_auto_sync'] ) ) {
            codela_consent_sync_sync_record( $id );
        }

        return $id;
    }
}

if ( ! function_exists( 'codela_consent_sync_mark_record' ) ) {
    function codela_consent_sync_mark_record( int $id, array $data ): void {
        global $wpdb;
        $data['updated_at'] = current_time( 'mysql' );
        $wpdb->update( codela_consent_sync_table_name(), $data, [ 'id' => $id ] );
    }
}

if ( ! function_exists( 'codela_consent_sync_sync_record' ) ) {
    function codela_consent_sync_sync_record( int $id ): bool {
        $settings = codela_consent_sync_get_settings();
        if ( empty( $settings['consent_sync_enabled'] ) || $id <= 0 ) {
            return false;
        }

        global $wpdb;
        $table = codela_consent_sync_table_name();
        $row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
        if ( ! is_array( $row ) ) {
            return false;
        }

        $endpoint = esc_url_raw( (string) $settings['consent_sync_endpoint'] );
        if ( 'custom_webhook' !== (string) $settings['consent_sync_provider'] ) {
            codela_consent_sync_mark_record( $id, [
                'status'     => 'failed',
                'attempts'   => (int) $row['attempts'] + 1,
                'last_error' => 'Unsupported consent registry provider.',
            ] );
            return false;
        }
        $url_check = 'https' === strtolower( (string) wp_parse_url( $endpoint, PHP_URL_SCHEME ) )
            ? ( function_exists( 'codela_is_safe_outbound_url' ) ? codela_is_safe_outbound_url( $endpoint ) : ( ( '' !== $endpoint && wp_http_validate_url( $endpoint ) ) ? true : new \WP_Error( 'invalid' ) ) )
            : new \WP_Error( 'consent_sync_https_required', __( 'Consent registry endpoint must use HTTPS.', 'codela-commerce-toolkit' ) );
        if ( is_wp_error( $url_check ) ) {
            codela_consent_sync_mark_record( $id, [
                'status'     => 'failed',
                'attempts'   => (int) $row['attempts'] + 1,
                'last_error' => $url_check->get_error_message(),
            ] );
            return false;
        }

        $payload = json_decode( (string) ( $row['payload_json'] ?? '' ), true );
        if ( ! is_array( $payload ) ) {
            $payload = [];
        }
        $payload = array_merge(
            $payload,
            [
                'queue_id'       => $id,
                'brand_code'     => (string) $settings['consent_sync_brand_code'],
                'provider'       => (string) $settings['consent_sync_provider'],
                'consent'        => (string) $row['consent_status'],
                'channel'        => (string) $row['registry_channel'],
                'local_channel'  => (string) $row['channel'],
                'recipient'      => (string) $row['recipient'],
            ]
        );
        // The recipient hash is an internal lookup key and is never sent off-site;
        // scrub it here too in case a legacy queued payload still embeds it.
        unset( $payload['recipient_hash'] );

        $headers = [ 'Content-Type' => 'application/json; charset=utf-8' ];
        if ( ! empty( $settings['consent_sync_api_key'] ) ) {
            $headers['Authorization'] = 'Bearer ' . (string) $settings['consent_sync_api_key'];
        }

        $response = wp_remote_post(
            $endpoint,
            [
                'timeout'            => 15,
                'redirection'        => 0,
                'reject_unsafe_urls' => true,
                'headers'            => $headers,
                'body'               => wp_json_encode( $payload ),
            ]
        );

        $attempts = (int) $row['attempts'] + 1;
        if ( is_wp_error( $response ) ) {
            codela_consent_sync_mark_record( $id, [
                'status'     => 'failed',
                'attempts'   => $attempts,
                'last_error' => $response->get_error_message(),
            ] );
            return false;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = substr( (string) wp_remote_retrieve_body( $response ), 0, 2000 );
        if ( $code >= 200 && $code < 300 ) {
            codela_consent_sync_mark_record( $id, [
                'status'        => 'synced',
                'attempts'      => $attempts,
                'http_code'     => $code,
                'response_body' => $body,
                'last_error'    => '',
                'synced_at'     => current_time( 'mysql' ),
            ] );
            if ( function_exists( 'codela_log' ) ) {
                codela_log( 'consent-sync', 'consent_synced', (int) ( $row['order_id'] ?? 0 ) ?: null, [
                    'title'          => __( 'Consent record synced', 'codela-commerce-toolkit' ),
                    'status'         => 'done',
                    'category'       => 'privacy',
                    'consent_sync_queue_id'   => $id,
                    'http_code'      => $code,
                    'channel'        => (string) $row['channel'],
                    'consent_status' => (string) $row['consent_status'],
                ] );
            }
            return true;
        }

        codela_consent_sync_mark_record( $id, [
            'status'        => 'failed',
            'attempts'      => $attempts,
            'http_code'     => $code,
            'response_body' => $body,
            'last_error'    => 'Consent registry adapter returned HTTP ' . $code,
        ] );
        return false;
    }
}

if ( ! function_exists( 'codela_consent_sync_sync_pending' ) ) {
    function codela_consent_sync_sync_pending( int $limit = 25 ): int {
        $settings = codela_consent_sync_get_settings();
        if ( empty( $settings['consent_sync_enabled'] ) || empty( $settings['consent_sync_auto_sync'] ) ) {
            return 0;
        }

        codela_consent_sync_maybe_install_table();

        global $wpdb;
        $table = codela_consent_sync_table_name();
        $ids   = $wpdb->get_col( $wpdb->prepare(
            "SELECT id FROM {$table} WHERE status IN ('pending','failed') AND attempts < 5 ORDER BY id ASC LIMIT %d",
            max( 1, min( 100, $limit ) )
        ) );

        $done = 0;
        foreach ( (array) $ids as $id ) {
            if ( codela_consent_sync_sync_record( (int) $id ) ) {
                $done++;
            }
        }
        return $done;
    }
}

if ( ! function_exists( 'codela_consent_sync_allows_dispatch' ) ) {
    function codela_consent_sync_allows_dispatch( $order, string $channel, string $purpose = 'marketing' ): bool {
        $purpose = sanitize_key( $purpose );
        if ( in_array( $purpose, [ 'transactional', 'order_update', 'order_updates' ], true ) ) {
            return true;
        }

        if ( function_exists( 'codela_consent_center_allows' ) ) {
            if ( ! codela_consent_center_allows( $order, $channel, $purpose ?: 'marketing', false ) ) {
                return false;
            }
        }

        $settings = codela_consent_sync_get_settings();
        if ( empty( $settings['consent_sync_enabled'] ) || empty( $settings['consent_sync_strict_gate'] ) ) {
            return true;
        }

        $recipient = codela_consent_sync_order_recipient( $order, $channel );
        if ( '' === $recipient ) {
            return false;
        }

        codela_consent_sync_maybe_install_table();

        global $wpdb;
        $table = codela_consent_sync_table_name();
        $hash  = hash_hmac( 'sha256', strtolower( $recipient ), codela_hash_key() );
        $row   = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT consent_status, status FROM {$table} WHERE recipient_hash = %s AND channel = %s ORDER BY id DESC LIMIT 1",
                $hash,
                strtolower( sanitize_key( $channel ) )
            ),
            ARRAY_A
        );

        if ( ! is_array( $row ) ) {
            return false;
        }

        return 'opt_in' === (string) $row['consent_status'] && 'synced' === (string) $row['status'];
    }
}

add_action( 'init', 'codela_consent_sync_maybe_install_table', 30 );
add_action( 'codela_consent_sync_sync_queue', static function() {
    codela_consent_sync_sync_pending( 25 );
} );
add_action( 'init', static function() {
    if ( ! wp_next_scheduled( 'codela_consent_sync_sync_queue' ) ) {
        wp_schedule_event( time() + ( 10 * MINUTE_IN_SECONDS ), 'hourly', 'codela_consent_sync_sync_queue' );
    }
}, 35 );
