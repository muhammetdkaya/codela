<?php
namespace Codela\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Activator {

    public static function activate() {
        self::create_tables();
        self::set_defaults();
        self::schedule_cron();
        flush_rewrite_rules();
    }

    private static function create_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        // Log table â€” all modules write here
        $logs_sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}codela_logs (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            module varchar(50) NOT NULL,
            event varchar(100) NOT NULL,
            object_id bigint(20) DEFAULT NULL,
            data longtext DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY module (module),
            KEY object_id (object_id)
        ) $charset_collate;";

        $payment_reminder_sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}codela_pr_deliveries (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            step_index tinyint unsigned NOT NULL,
            channel varchar(20) NOT NULL,
            idempotency_key char(32) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'scheduled',
            scheduled_at datetime NOT NULL,
            attempted_at datetime DEFAULT NULL,
            sent_at datetime DEFAULT NULL,
            converted_at datetime DEFAULT NULL,
            attempts smallint unsigned NOT NULL DEFAULT 0,
            last_error text DEFAULT NULL,
            action_id bigint(20) unsigned DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_idem (idempotency_key),
            KEY order_step (order_id, step_index),
            KEY status_sched (status, scheduled_at),
            KEY converted_at (converted_at),
            KEY action_id (action_id)
        ) $charset_collate;";

        $cart_recovery_sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}codela_cart_recovery (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            legacy_post_id bigint(20) unsigned DEFAULT NULL,
            user_id bigint(20) unsigned DEFAULT NULL,
            email varchar(191) NOT NULL,
            fname varchar(100) DEFAULT '',
            lname varchar(100) DEFAULT '',
            phone varchar(50) DEFAULT '',
            items longtext DEFAULT NULL,
            total decimal(18,4) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'open',
            hash varchar(64) DEFAULT '',
            hash_created_at datetime DEFAULT NULL,
            modified datetime DEFAULT NULL,
            last_activity datetime DEFAULT NULL,
            send_count smallint unsigned NOT NULL DEFAULT 0,
            last_sent datetime DEFAULT NULL,
            last_sent_channels text DEFAULT NULL,
            clicked_at datetime DEFAULT NULL,
            recovery_consumed_at datetime DEFAULT NULL,
            recovered_at datetime DEFAULT NULL,
            recovered_order_id bigint(20) unsigned DEFAULT NULL,
            expired_at datetime DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY legacy_post_id (legacy_post_id),
            KEY email_status (email, status),
            KEY user_status (user_id, status),
            KEY status_activity (status, last_activity),
            KEY status_created (status, created_at),
            KEY status_send (status, send_count),
            KEY recovered_order_id (recovered_order_id),
            KEY hash (hash)
        ) $charset_collate;";

        $eft_notifications_sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}codela_eft_notifications (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            name varchar(191) DEFAULT '',
            email varchar(191) DEFAULT '',
            amount varchar(80) DEFAULT '',
            bank varchar(120) DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'open',
            receipt_id bigint(20) unsigned DEFAULT NULL,
            status_actor varchar(30) DEFAULT '',
            status_updated_at datetime DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY order_status (order_id, status),
            KEY order_created (order_id, created_at),
            KEY status_created (status, created_at),
            KEY email_status (email, status)
        ) $charset_collate;";

        $notify_logs_sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}codela_notify_logs (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            created_at datetime NOT NULL,
            created_at_gmt datetime NOT NULL,
            channel varchar(20) NOT NULL,
            recipient_masked varchar(191) NOT NULL DEFAULT '',
            recipient_hash char(64) NOT NULL DEFAULT '',
            recipient_type varchar(20) NOT NULL DEFAULT '',
            recipient_label varchar(191) NOT NULL DEFAULT '',
            source varchar(191) NOT NULL DEFAULT '',
            subject varchar(255) NOT NULL DEFAULT '',
            message longtext NOT NULL,
            success tinyint(1) NOT NULL DEFAULT 0,
            error text DEFAULT NULL,
            event_id varchar(191) NOT NULL DEFAULT '',
            message_hash char(40) NOT NULL DEFAULT '',
            subject_hash char(40) NOT NULL DEFAULT '',
            title varchar(191) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            KEY created_at (created_at),
            KEY success_created (success, created_at),
            KEY channel (channel),
            KEY event_id (event_id),
            KEY source (source),
            KEY recipient_hash (recipient_hash)
        ) $charset_collate;";

        $consent_sync_queue_sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}codela_consent_sync_queue (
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
        dbDelta( $logs_sql );
        dbDelta( $payment_reminder_sql );
        dbDelta( $cart_recovery_sql );
        dbDelta( $eft_notifications_sql );
        dbDelta( $notify_logs_sql );
        dbDelta( $consent_sync_queue_sql );

        update_option( 'codela_db_version', CODELA_VERSION );
        update_option( 'codela_notify_log_table_schema', '20260504_1', false );
        update_option( 'codela_consent_sync_queue_schema', '20260505_1', false );
    }

    private static function set_defaults() {
        // Global settings â€” merge over existing so updates never overwrite user config.
        $settings = get_option( 'codela_settings', [] );
        if ( ! is_array( $settings ) ) {
            $settings = [];
        }

        // Clean up legacy fields no longer used.
        unset( $settings['license_key'], $settings['active_modules'] );

        $settings = array_merge(
            [
                'debug'              => 0,
                'appearance_mode'    => 'light',
                'log_retention_days' => 14,
                'log_max_size_mb'    => 5,
            ],
            $settings
        );

        update_option( 'codela_settings', $settings );

        // Active modules: only set on first-ever install (option does not exist yet).
        // Fresh install â†’ empty list. User enables modules manually.
        // Existing installs â†’ option already exists, leave it untouched (preserves user choices).
        if ( get_option( 'codela_active_modules', null ) === null ) {
            update_option( 'codela_active_modules', [] );
        }
    }

    private static function schedule_cron() {
        // Daily log maintenance job (cleans rotated files per retention policy)
        if ( ! wp_next_scheduled( 'codela_log_maintenance' ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'codela_log_maintenance' );
        }

        if ( ! wp_next_scheduled( 'codela_brain_health_refresh' ) ) {
            wp_schedule_event( time() + ( 5 * MINUTE_IN_SECONDS ), 'hourly', 'codela_brain_health_refresh' );
        }
    }
}
