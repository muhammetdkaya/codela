<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- User-requested uninstall cleanup removes plugin-owned tables, options, transients, and metadata.
/**
 * Data removal routine used by the WordPress uninstall hook.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'codela_cleanup_private_pdf_artifact_root' ) ) {
    /**
     * Removes one exact, allowlisted Codela private-PDF root.
     *
     * This runs before the storage secret and order manifests are deleted so a
     * failed filesystem cleanup can never be hidden by removing its metadata
     * first. Directory links are unlinked and never traversed.
     *
     * @param string $relative_root Root relative to the WordPress uploads base.
     */
    function codela_cleanup_private_pdf_artifact_root( string $relative_root ): bool {
        $allowed_roots = [
            'codela-private/contract-pdfs',
            'codela-private/invoice-pdfs',
            'codela-private/eft-receipts',
        ];
        $relative_root = trim( wp_normalize_path( $relative_root ), '/' );
        if ( ! in_array( $relative_root, $allowed_roots, true ) ) {
            return false;
        }

        if ( ! function_exists( 'wp_upload_dir' ) ) {
            return false;
        }

        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return false;
        }

        $uploads_root = realpath( (string) $uploads['basedir'] );
        if ( false === $uploads_root ) {
            return false;
        }

        $uploads_root = wp_normalize_path( $uploads_root );
        $expected_root = wp_normalize_path(
            $uploads_root . '/' . $relative_root
        );
        if ( ! file_exists( $expected_root ) && ! is_link( $expected_root ) ) {
            return true;
        }
        if ( is_link( $expected_root ) ) {
            wp_delete_file( $expected_root );
            return ! is_link( $expected_root );
        }

        $artifact_root = realpath( $expected_root );
        if (
            false === $artifact_root
            || ! is_dir( $artifact_root )
            || wp_normalize_path( $artifact_root ) !== $expected_root
            || 0 !== strpos( $expected_root . '/', trailingslashit( $uploads_root ) )
        ) {
            return false;
        }

        $root_prefix = trailingslashit( $expected_root );
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(
                    $artifact_root,
                    \FilesystemIterator::SKIP_DOTS
                ),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ( $iterator as $item ) {
                $path = wp_normalize_path( $item->getPathname() );
                if ( 0 !== strpos( $path, $root_prefix ) ) {
                    return false;
                }

                if ( $item->isLink() || $item->isFile() ) {
                    wp_delete_file( $item->getPathname() );
                    if ( file_exists( $item->getPathname() ) || is_link( $item->getPathname() ) ) {
                        return false;
                    }
                } elseif ( $item->isDir() ) {
                    // The path was resolved below the private artifact root,
                    // is not a link, and is empty after child-first deletion.
                    @rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- WP_Filesystem may require credentials during uninstall and has no safer empty-directory primitive.
                    if ( is_dir( $item->getPathname() ) ) {
                        return false;
                    }
                }
            }
        } catch ( \Throwable $exception ) {
            return false;
        }

        // The exact plugin-owned root was verified with realpath and is empty.
        return @rmdir( $artifact_root ) || ! file_exists( $artifact_root ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- WP_Filesystem may require credentials during uninstall and has no safer empty-directory primitive.
    }
}

if ( ! function_exists( 'codela_cleanup_contract_pdf_artifacts' ) ) {
    function codela_cleanup_contract_pdf_artifacts(): bool {
        return codela_cleanup_private_pdf_artifact_root( 'codela-private/contract-pdfs' );
    }
}

if ( ! function_exists( 'codela_private_pdf_key_is_configured' ) ) {
    function codela_private_pdf_key_is_configured(): bool {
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
}

if ( ! function_exists( 'codela_invoice_pdf_root_has_artifact_state' ) ) {
    /**
     * Detect encrypted order folders without following links. Unknown entries
     * are treated as state so a missing key can never trigger destructive
     * metadata cleanup under uncertainty.
     */
    function codela_invoice_pdf_root_has_artifact_state(): bool {
        if ( ! function_exists( 'wp_upload_dir' ) ) {
            return true;
        }
        $uploads = wp_upload_dir();
        if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return true;
        }

        $root = rtrim( wp_normalize_path( (string) $uploads['basedir'] ), '/' )
            . '/codela-private/invoice-pdfs';
        if ( ! file_exists( $root ) && ! is_link( $root ) ) {
            return false;
        }
        if ( is_link( $root ) || ! is_dir( $root ) ) {
            return true;
        }

        $real = realpath( $root );
        if ( false === $real ) {
            return true;
        }
        $real             = wp_normalize_path( $real );
        $compare_real     = '\\' === DIRECTORY_SEPARATOR ? strtolower( $real ) : $real;
        $compare_expected = '\\' === DIRECTORY_SEPARATOR ? strtolower( $root ) : $root;
        if ( $compare_real !== $compare_expected ) {
            return true;
        }

        $entries = @scandir( $real );
        if ( ! is_array( $entries ) ) {
            return true;
        }
        $guards = [ '.', '..', 'index.php', '.htaccess', 'web.config' ];
        foreach ( $entries as $entry ) {
            if ( in_array( $entry, $guards, true ) ) {
                continue;
            }
            return true;
        }
        return false;
    }
}

if ( ! function_exists( 'codela_cleanup_invoice_pdf_artifacts' ) ) {
    function codela_cleanup_invoice_pdf_artifacts(): bool {
        return codela_cleanup_private_pdf_artifact_root( 'codela-private/invoice-pdfs' );
    }
}

if ( ! function_exists( 'codela_cleanup_eft_receipt_attachments' ) ) {
    /**
     * Preflight and delete attachment records owned by the encrypted EFT
     * receipt module before its encryption key and attachment markers vanish.
     */
    function codela_cleanup_eft_receipt_attachments(): bool {
        global $wpdb;

        if (
            ! function_exists( 'wp_upload_dir' )
            || ! function_exists( 'get_attached_file' )
            || ! function_exists( 'wp_delete_attachment' )
        ) {
            return false;
        }

        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return false;
        }
        $uploads_root = realpath( (string) $uploads['basedir'] );
        if ( false === $uploads_root ) {
            return false;
        }
        $receipt_root = rtrim( wp_normalize_path( $uploads_root ), '/' ) . '/codela-private/eft-receipts';
        $root_prefix  = trailingslashit( wp_normalize_path( $receipt_root ) );

        $attachment_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
                '_codela_eft_receipt_encrypted',
                'yes'
            )
        );

        $verified_files = [];
        foreach ( array_map( 'absint', (array) $attachment_ids ) as $attachment_id ) {
            if ( $attachment_id < 1 ) {
                continue;
            }
            $file = (string) get_attached_file( $attachment_id, true );
            if ( '' === $file || ( ! file_exists( $file ) && ! is_link( $file ) ) ) {
                $verified_files[ $attachment_id ] = '';
                continue;
            }
            if ( is_link( $file ) ) {
                return false;
            }
            $real_file = realpath( $file );
            if ( false === $real_file ) {
                return false;
            }
            $real_file = wp_normalize_path( $real_file );
            $compare_file   = '\\' === DIRECTORY_SEPARATOR ? strtolower( $real_file ) : $real_file;
            $compare_prefix = '\\' === DIRECTORY_SEPARATOR ? strtolower( $root_prefix ) : $root_prefix;
            if (
                0 !== strpos( $compare_file, $compare_prefix )
                || 'cdleft' !== strtolower( (string) pathinfo( $real_file, PATHINFO_EXTENSION ) )
            ) {
                return false;
            }
            $verified_files[ $attachment_id ] = $real_file;
        }

        foreach ( $verified_files as $attachment_id => $file ) {
            $deleted = wp_delete_attachment( (int) $attachment_id, true );
            if ( false === $deleted && get_post( (int) $attachment_id ) ) {
                return false;
            }
            if ( '' !== $file && ( file_exists( $file ) || is_link( $file ) ) ) {
                return false;
            }
        }

        return true;
    }
}

if ( ! function_exists( 'codela_cleanup_eft_receipt_artifacts' ) ) {
    function codela_cleanup_eft_receipt_artifacts(): bool {
        if ( ! codela_cleanup_eft_receipt_attachments() ) {
            return false;
        }
        return codela_cleanup_private_pdf_artifact_root( 'codela-private/eft-receipts' );
    }
}

if ( ! function_exists( 'codela_cleanup_current_site_data' ) ) {
    /** Remove plugin data for the currently selected blog. */
    function codela_cleanup_current_site_data(): bool {
        global $wpdb;

        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( 'codela_kvkk_legacy_import_batch', [], 'codela-kvkk' );
        }
        if ( function_exists( 'wp_unschedule_hook' ) ) {
            wp_unschedule_hook( 'codela_kvkk_legacy_import_batch' );
        } else {
            wp_clear_scheduled_hook( 'codela_kvkk_legacy_import_batch' );
        }

        // Remove plaintext attachment leases while the matching encryption key
        // still exists. A zero grace period is appropriate during an explicit
        // uninstall, when the plugin is being taken out of service.
        $private_pdf_key_configured = codela_private_pdf_key_is_configured();
        if ( ! $private_pdf_key_configured && codela_invoice_pdf_root_has_artifact_state() ) {
            return false;
        }
        if ( $private_pdf_key_configured ) {
            $private_pdf_store_file = defined( 'CODELA_PLUGIN_DIR' )
                ? CODELA_PLUGIN_DIR . 'includes/class-private-pdf-artifact-store.php'
                : '';
            if (
                ! class_exists( '\Codela\Includes\PrivatePdfArtifactStore' )
                && '' !== $private_pdf_store_file
                && is_file( $private_pdf_store_file )
            ) {
                require_once $private_pdf_store_file;
            }
            if ( ! class_exists( '\Codela\Includes\PrivatePdfArtifactStore' ) ) {
                return false;
            }
            try {
                $private_pdf_store = new \Codela\Includes\PrivatePdfArtifactStore();
                $runtime_cleanup = $private_pdf_store->cleanup_temporary_files( 0, 500 );
                if ( is_wp_error( $runtime_cleanup ) ) {
                    // The encryption key and manifests must remain recoverable
                    // when a plaintext lease is active, unsafe, unknown, over
                    // the bounded limit, or could not be deleted.
                    return false;
                }
                $storage_cleanup = $private_pdf_store->cleanup_stale_storage_temporary_files( 300, 500 );
                if ( is_wp_error( $storage_cleanup ) ) {
                    // This also surfaces a missing/invalid key while artifact
                    // directories still exist; deleting metadata in that state
                    // could strand an unlocatable runtime lease.
                    return false;
                }
            } catch ( \Throwable $exception ) {
                // Preserve metadata and the key rather than leave plaintext
                // runtime files behind after making ciphertext unrecoverable.
                return false;
            }
        }

        $contract_cleanup_ok = codela_cleanup_contract_pdf_artifacts();
        $invoice_cleanup_ok  = codela_cleanup_invoice_pdf_artifacts();
        $receipt_cleanup_ok  = codela_cleanup_eft_receipt_artifacts();
        if ( ! $contract_cleanup_ok || ! $invoice_cleanup_ok || ! $receipt_cleanup_ok ) {
            // Preserve manifests and the storage secret when the protected
            // artifacts could not be removed. This keeps a failed cleanup
            // recoverable instead of silently orphaning personal documents.
            return false;
        }

        $tables = [
            $wpdb->prefix . 'codela_logs',
            $wpdb->prefix . 'codela_payment_reminder_log',
            $wpdb->prefix . 'codela_cart_recovery',
            $wpdb->prefix . 'codela_eft_notifications',
            $wpdb->prefix . 'codela_notify_logs',
            $wpdb->prefix . 'codela_consent_sync_queue',
            $wpdb->prefix . 'codela_consent_audit',
            $wpdb->prefix . 'codela_consents',
            $wpdb->prefix . 'codela_consent_events',
            $wpdb->prefix . 'codela_identity_audit',
            $wpdb->prefix . 'codela_waiting',
            $wpdb->prefix . 'codela_visit_steps',
            $wpdb->prefix . 'codela_panel_log',
        ];
        foreach ( $tables as $table ) {
            $wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
        }

        $options = [
            'codela_settings',
            'codela_store_appearance_settings',
            'codela_store_appearance_migration_version',
            'codela_active_modules',
            'codela_module_switch_schema',
            'codela_db_version',
            'codela_notify_log_table_schema',
            'codela_consent_sync_queue_schema',
            'codela_consent_center_schema',
            'codela_consent_core_schema',
            'codela_consent_center_endpoint_flushed',
            'codela_brain_cache_version',
            'codela_cart_recovery_suppressed',
            'codela_module_registry_cache',
            'codela_identity_p0_applied',
            'codela_identity_review_required',
        ];
        foreach ( $options as $option ) {
            delete_option( $option );
            delete_site_option( $option );
        }

        // Mağazam owner role; users who held it keep their account but lose its capabilities.
        remove_role( 'codela_store_owner' );

        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'codela\\_%' ESCAPE '\\\\'" );
        // Versions prior to the canonical option namespace used a leading
        // underscore for the invoice mutation mutex. These options contain no
        // document data, but should not survive a requested full uninstall.
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_codela\\_invoice\\_pdf\\_lock\\_%' ESCAPE '\\\\'" );
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_codela\\_%' ESCAPE '\\\\'" );
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_timeout\\_codela\\_%' ESCAPE '\\\\'" );
        $wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_site\\_transient\\_codela\\_%' ESCAPE '\\\\'" );

        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
                $wpdb->esc_like( '_codela_' ) . '%'
            )
        );

        $hpos_meta = $wpdb->prefix . 'wc_orders_meta';
        if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hpos_meta ) ) === $hpos_meta ) {
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$hpos_meta} WHERE meta_key LIKE %s",
                    $wpdb->esc_like( '_codela_' ) . '%'
                )
            );
        }

        $wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'codela\\_%' ESCAPE '\\\\'" );
        $wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '\\_codela\\_%' ESCAPE '\\\\'" );

        // Delete only public quote records from the shared request type, not unrelated customer briefs or projects.
        $quote_ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON p.ID = m.post_id WHERE p.post_type = %s AND m.meta_key = %s AND m.meta_value = %s",
            'cdl_client_request', '_cdl_portal_kind', 'quote'
        ) );
        foreach ( (array) $quote_ids as $quote_id ) { wp_delete_post( (int) $quote_id, true ); }

        $cpts = [ 'codela_abcart', 'codela_ticket', 'codela_ticket_msg' ];
        foreach ( $cpts as $cpt ) {
            $ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s",
                    $cpt
                )
            );
            foreach ( (array) $ids as $id ) {
                wp_delete_post( (int) $id, true );
            }
        }

        $wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_type IN ('codela_ticket_msg','codela_ticket_note')" );
        $wpdb->query( "DELETE FROM {$wpdb->commentmeta} WHERE comment_id NOT IN ( SELECT comment_ID FROM {$wpdb->comments} )" );

        $crons_to_clear = [
            'codela_cart_recovery_cron',
            'codela_cart_recovery_process_cart',
            'codela_payment_reminder_run',
            'codela_pr_cleanup_deliveries',
            'codela_delay_monitor_scan',
            'codela_marketplace_sync_cron',
            'codela_review_request_run',
            'codela_queued_notification',
            'codela_consent_sync_sync_queue',
            'codela_log_maintenance',
            'codela_notify_logs_cleanup',
            'codela_notify_log_cleanup',
            'codela_brain_cleanup',
            'codela_brain_health_refresh',
            'codela_payment_reminder_cron',
            'codela_delay_monitor_cron',
            'codela_review_request_cron',
            'codela_geliver_sweep',
            'codela_biller_go',
            'codela_biller_day',
            'codela_market_sync',
            'codela_sms_later',
            'codela_market_now',
            'codela_market_bill',
            'codela_brain_night',
            'codela_brain_more',
            'codela_kvkk_legacy_import_batch',
            'codela_private_pdf_cleanup_temporary_files',
        ];
        foreach ( $crons_to_clear as $hook ) {
            if ( function_exists( 'wp_unschedule_hook' ) ) {
                wp_unschedule_hook( $hook );
            } else {
                wp_clear_scheduled_hook( $hook );
            }
        }

        return true;
    }
}

if ( ! function_exists( 'codela_cleanup_all_data' ) ) {
    /**
     * Network-aware wrapper. Each blog gets its own option key, manifests,
     * table prefix and uploads context; never reuse a store across blogs.
     */
    function codela_cleanup_all_data(): void {
        if (
            ! is_multisite()
            || ! function_exists( 'get_sites' )
            || ! function_exists( 'switch_to_blog' )
            || ! function_exists( 'restore_current_blog' )
        ) {
            codela_cleanup_current_site_data();
            return;
        }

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
                $ok = codela_cleanup_current_site_data();
            } finally {
                restore_current_blog();
            }

            if ( ! $ok ) {
                // Stop before deleting keys/metadata for any additional site.
                // The failing site's current-site routine already preserved its
                // own recovery material.
                return;
            }
        }
    }
}
