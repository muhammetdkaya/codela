<?php
namespace Codela\Core;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Deactivator {

    public static function deactivate( bool $network_wide = false ): void {
        if (
            $network_wide
            && is_multisite()
            && function_exists( 'get_sites' )
            && function_exists( 'switch_to_blog' )
            && function_exists( 'restore_current_blog' )
        ) {
            $site_ids = get_sites( [
                'fields' => 'ids',
                'number' => 0,
            ] );
            foreach ( array_map( 'absint', (array) $site_ids ) as $site_id ) {
                if ( $site_id < 1 ) {
                    continue;
                }
                switch_to_blog( $site_id );
                try {
                    self::deactivate_current_site();
                } finally {
                    restore_current_blog();
                }
            }
            return;
        }

        self::deactivate_current_site();
    }

    private static function deactivate_current_site(): void {
        // Clear all scheduled tasks registered by this plugin
        $hooks = [
            'codela_daily_cron',
            'codela_log_maintenance',
            'codela_notify_log_cleanup',
            'codela_queued_notification',
            'codela_brain_health_refresh',
            'codela_cart_recovery_cron',
            'codela_cart_recovery_process_cart',
            'codela_payment_reminder_run',
            'codela_pr_cleanup_deliveries',
            'codela_delay_monitor_scan',
            'codela_marketplace_sync_cron',
            'codela_review_request_run',
            'codela_consent_sync_sync_queue',
            'codela_private_pdf_cleanup_temporary_files',
        ];
        foreach ( $hooks as $hook ) {
            if ( function_exists( 'wp_unschedule_hook' ) ) {
                wp_unschedule_hook( $hook );
            } else {
                wp_clear_scheduled_hook( $hook );
            }
        }

        // Plaintext PDF leases normally disappear at request shutdown and via
        // cron. Purge them explicitly before those hooks stop running.
        // Avoid instantiating an unused store because its constructor performs
        // first-use key provisioning.
        if ( ! self::has_private_pdf_key() ) {
            flush_rewrite_rules();
            return;
        }

        $store_file = defined( 'CODELA_PLUGIN_DIR' )
            ? CODELA_PLUGIN_DIR . 'includes/class-private-pdf-artifact-store.php'
            : '';
        if (
            ! class_exists( '\Codela\Includes\PrivatePdfArtifactStore' )
            && '' !== $store_file
            && is_file( $store_file )
        ) {
            require_once $store_file;
        }
        if ( class_exists( '\Codela\Includes\PrivatePdfArtifactStore' ) ) {
            try {
                $result = ( new \Codela\Includes\PrivatePdfArtifactStore() )->cleanup_temporary_files( 0, 500 );
                if ( is_wp_error( $result ) ) {
                    self::log_private_pdf_cleanup_failure( $result );
                }
            } catch ( \Throwable $exception ) {
                // Deactivation must remain recoverable. Ciphertext and its key
                // are retained, and the OS temp policy remains a final fallback.
                self::log_private_pdf_cleanup_failure( new \WP_Error( 'private_pdf_deactivation_cleanup_exception' ) );
            }
        }

        flush_rewrite_rules();
    }

    private static function has_private_pdf_key(): bool {
        foreach ( [ 'CODELA_PRIVATE_PDF_ARTIFACT_KEYRING', 'CODELA_PRIVATE_PDF_ARTIFACT_KEY' ] as $constant_name ) {
            if ( ! defined( $constant_name ) ) {
                continue;
            }
            $value = constant( $constant_name );
            if ( ( is_array( $value ) && ! empty( $value ) ) || ( is_string( $value ) && '' !== trim( $value ) ) ) {
                return true;
            }
        }

        $stored = get_option( 'codela_private_pdf_artifact_key_v1', null );
        return is_string( $stored ) && '' !== trim( $stored );
    }

    private static function log_private_pdf_cleanup_failure( $error ): void {
        if ( ! function_exists( 'codela_log' ) ) {
            return;
        }
        codela_log(
            'invoice-pdf',
            'deactivation_plaintext_cleanup_failed',
            0,
            [
                'error'    => is_wp_error( $error ) ? sanitize_key( (string) $error->get_error_code() ) : 'unknown',
                'severity' => 'warning',
                'category' => 'privacy',
            ]
        );
    }
}
