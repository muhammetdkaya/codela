<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Normalize an already unslashed and sanitized checkbox value.
 */
function codela_checkbox_value( $value ) : int {
    $value = strtolower( (string) $value );

    return in_array( $value, [ '1', 'on', 'yes', 'true' ], true ) ? 1 : 0;
}


/**
 * Fix common UTF-8 mojibake strings before display.
 */
function codela_fix_mojibake_string( $value ) {
    if ( ! is_string( $value ) || $value === '' ) {
        return $value;
    }

    if ( strpos( $value, 'ÃƒÆ’' ) === false && strpos( $value, 'Ãƒâ€' ) === false && strpos( $value, 'Ãƒâ€¦' ) === false ) {
        return $value;
    }

    $fixed   = $value;
    $attempt = 0;

    while ( $attempt < 6 && ( strpos( $fixed, 'ÃƒÆ’' ) !== false || strpos( $fixed, 'Ãƒâ€' ) !== false || strpos( $fixed, 'Ãƒâ€¦' ) !== false ) ) {
        $candidate = false;

        if ( function_exists( 'mb_convert_encoding' ) ) {
            $candidate = @mb_convert_encoding( $fixed, 'Windows-1252', 'UTF-8' );
        }

        if ( $candidate === false && function_exists( 'iconv' ) ) {
            $candidate = @iconv( 'UTF-8', 'Windows-1252//IGNORE', $fixed );
        }

        if ( ! is_string( $candidate ) || $candidate === '' || $candidate === $fixed ) {
            break;
        }

        $fixed = $candidate;
        $attempt++;
    }

    return $fixed;
}

function codela_fix_mojibake_deep( $value ) {
    if ( is_array( $value ) ) {
        foreach ( $value as $k => $v ) {
            $value[ $k ] = codela_fix_mojibake_deep( $v );
        }
        return $value;
    }

    return codela_fix_mojibake_string( $value );
}

add_filter( 'gettext', 'codela_gettext_fix_mojibake', 5, 3 );
add_filter( 'gettext_with_context', 'codela_gettext_fix_mojibake_ctx', 5, 4 );

function codela_gettext_fix_mojibake( $translation, $text, $domain ) {
    if ( ! in_array( $domain, [ 'codela-commerce-toolkit', 'codela-commerce-toolkit' ], true ) ) {
        return $translation;
    }
    return codela_fix_mojibake_string( $translation );
}

function codela_gettext_fix_mojibake_ctx( $translation, $text, $context, $domain ) {
    if ( ! in_array( $domain, [ 'codela-commerce-toolkit', 'codela-commerce-toolkit' ], true ) ) {
        return $translation;
    }
    return codela_fix_mojibake_string( $translation );
}









function codela_get_setting( $key, $default = null ) {
    $settings = get_option( 'codela_settings', [] );
    return $settings[ $key ] ?? $default;
}

function codela_update_setting( $key, $value ) {
    $settings         = get_option( 'codela_settings', [] );
    $settings[ $key ] = $value;
    return update_option( 'codela_settings', $settings );
}

/**
 * Return normalized Store Appearance settings.
 *
 * @return array<string, mixed>
 */
function codela_store_appearance_get_settings(): array {
    return class_exists( '\\Codela\\Includes\\StoreAppearance' )
        ? \Codela\Includes\StoreAppearance::get_settings()
		: [
			'schema_version'       => 3,
			'account_mode'         => 'theme',
			'product_mode'         => 'theme',
			'product_gallery_mode' => 'theme',
			'accent_color'         => '#720eec',
		];
}

/**
 * Return the effective theme/Codela mode for a storefront surface.
 */
function codela_store_appearance_get_surface_mode( string $surface ): string {
    return class_exists( '\\Codela\\Includes\\StoreAppearance' )
        ? \Codela\Includes\StoreAppearance::get_surface_mode( $surface )
        : 'theme';
}

/**
 * Return the effective product-gallery presentation.
 */
function codela_store_appearance_get_product_gallery_mode(): string {
	return class_exists( '\Codela\Includes\StoreAppearance' )
		? \Codela\Includes\StoreAppearance::get_product_gallery_mode()
		: 'theme';
}

/**
 * Return the normalized Store Appearance accent color.
 */
function codela_store_appearance_get_accent_color(): string {
    return class_exists( '\\Codela\\Includes\\StoreAppearance' )
        ? \Codela\Includes\StoreAppearance::get_accent_color()
        : '#720eec';
}

/**
 * Whether Codela presentation is effective for a storefront surface.
 */
function codela_store_appearance_is_enabled( string $surface ): bool {
    return 'codela' === codela_store_appearance_get_surface_mode( $surface );
}

function codela_maybe_migrate_settings() {
    // Ensure codela_settings is an array
    $settings = get_option( 'codela_settings', null );
    if ( ! is_array( $settings ) ) {
        $settings = [];
    }

    // Back-compat: move legacy active_modules to dedicated option
    $legacy_active = [];
    if ( isset( $settings['active_modules'] ) && is_array( $settings['active_modules'] ) ) {
        $legacy_active = array_values( array_unique( array_map( 'sanitize_key', $settings['active_modules'] ) ) );
        unset( $settings['active_modules'] );
        update_option( 'codela_settings', $settings );
    }

    if ( get_option( 'codela_active_modules', null ) === null ) {
        update_option( 'codela_active_modules', $legacy_active );
    } elseif ( ! empty( $legacy_active ) ) {
        $current = get_option( 'codela_active_modules', [] );
        if ( ! is_array( $current ) ) {
            $current = [];
        }
        $merged = array_values( array_unique( array_merge( $current, $legacy_active ) ) );
        update_option( 'codela_active_modules', $merged );
    }

    // Back-compat: finance module slugs were renamed to avoid TR-specific legal naming.
    $slug_aliases = [
        'efatura'        => 'invoice-pdf',
        'edefter-export' => 'accounting-export',
    ];

    $active = get_option( 'codela_active_modules', [] );
    if ( is_array( $active ) ) {
        $mapped = [];
        foreach ( $active as $slug ) {
            $slug     = sanitize_key( (string) $slug );
            $mapped[] = $slug_aliases[ $slug ] ?? $slug;
        }
        $mapped = array_values( array_unique( $mapped ) );
        if ( $mapped !== $active ) {
            update_option( 'codela_active_modules', $mapped );
        }
    }

    $option_aliases = [
        'codela_efatura_settings'        => 'codela_invoice_pdf_settings',
        'codela_edefter_export_settings' => 'codela_accounting_export_settings',
    ];

    foreach ( $option_aliases as $old_key => $new_key ) {
        if ( get_option( $new_key, null ) !== null ) {
            continue;
        }

        $old_value = get_option( $old_key, null );
        if ( $old_value !== null ) {
            update_option( $new_key, $old_value, false );
        }
    }
}

function codela_get_wc_order_statuses_safe() : array {
    if ( function_exists( 'wc_get_order_statuses' ) && did_action( 'init' ) ) {
        return (array) wc_get_order_statuses();
    }

    return [
        'wc-pending'    => 'Pending payment',
        'wc-processing' => 'Processing',
        'wc-on-hold'    => 'On hold',
        'wc-completed'  => 'Completed',
        'wc-cancelled'  => 'Cancelled',
        'wc-refunded'   => 'Refunded',
        'wc-failed'     => 'Failed',
        'wc-shipped'    => 'Shipped',
    ];
}

/**
 * Return statuses that may be selected for new settings and status changes.
 *
 * Legacy configuration values are normalized separately and are never offered
 * as a target for new writes.
 */
function codela_get_selectable_wc_order_statuses_safe() : array {
    $statuses = codela_get_wc_order_statuses_safe();
    unset( $statuses['wc-kargoda'] );
    return $statuses;
}

/**
 * Normalize an order-status input to Codela's unprefixed canonical slug.
 */
function codela_normalize_wc_order_status_slug( string $status ) : string {
    $status = sanitize_key( $status );
    if ( 0 === strpos( $status, 'wc-' ) ) {
        $status = substr( $status, 3 );
    }

    return 'kargoda' === $status ? 'shipped' : $status;
}

function codela_get_wc_order_status_keys_safe() : array {
    return array_keys( codela_get_wc_order_statuses_safe() );
}

function codela_get_wc_order_status_name_safe( string $status ) : string {
    $status = codela_normalize_wc_order_status_slug( $status );
    $key    = 0 === strpos( $status, 'wc-' ) ? $status : 'wc-' . $status;

    if ( function_exists( 'wc_get_order_status_name' ) && did_action( 'init' ) ) {
        return (string) wc_get_order_status_name( $status );
    }

    $statuses = codela_get_wc_order_statuses_safe();
    if ( isset( $statuses[ $key ] ) ) {
        return (string) $statuses[ $key ];
    }

    return ucwords( str_replace( [ 'wc-', '-' ], [ '', ' ' ], $key ) );
}

/**
 * Normalize a settings array so no value is null.
 *
 * PHP 8.1+ deprecated passing null to strpos/str_replace. WP core helper
 * functions (esc_attr, esc_html, esc_textarea, etc.) call these internally.
 * When a module's saved settings are missing a key, array access returns null
 * which propagates into WP escaping functions and triggers a flood of
 * E_DEPRECATED notices.
 *
 * Calling this on $s after array_merge() converts all null scalars to '' and
 * keeps arrays/booleans intact, making esc_*() calls safe without touching
 * every individual field.
 *
 * @param  array $settings  Raw settings array (possibly with null values).
 * @return array            Same array with null scalars replaced by ''.
 */
function codela_sanitize_settings( array $settings ) : array {
    foreach ( $settings as $k => $v ) {
        if ( $v === null ) {
            $settings[ $k ] = '';
        }
    }
    return $settings;
}

function codela_get_active_modules() {
    $active = get_option( 'codela_active_modules', [] );
    if ( ! is_array( $active ) ) {
        $active = [];
    }
    return array_values( array_unique( array_map( 'sanitize_key', $active ) ) );
}

function codela_set_active_modules( $modules ) {
    $modules = is_array( $modules ) ? $modules : [];
    $modules = array_values( array_unique( array_map( 'sanitize_key', $modules ) ) );
    return update_option( 'codela_active_modules', $modules );
}

/**
 * Global debug mode check.
 * Can be enabled via CODELA_DEBUG=true in wp-config.php OR from general settings.
 */
function codela_is_debug() : bool {
    if ( defined( 'CODELA_DEBUG' ) && CODELA_DEBUG ) {
        return true;
    }
    return (bool) codela_get_setting( 'debug', 0 );
}

/**
 * Debug helper writes to WordPress debug.log when debug mode is on.
 * Only active when CODELA_DEBUG is true or debug toggle is enabled in settings.
 */
function codela_debug( $tag, $msg, $context = null ) {
    if ( ! codela_is_debug() ) {
        return;
    }

    $line = '[Codela ' . sanitize_key( $tag ) . '] ' . (string) $msg;

    if ( $context !== null ) {
        if ( is_array( $context ) || is_object( $context ) ) {
            $line .= ' | ' . wp_json_encode( $context, JSON_UNESCAPED_UNICODE );
        } else {
            $line .= ' | ' . (string) $context;
        }
    }

    codela_append_to_log_file( $line );
}

/**
 * Codela log directory inside uploads; only module audit logs live here.
 * E.g.: the WordPress uploads basedir plus codela-commerce-toolkit/logs/.
 */
function codela_get_log_dir() {
    $uploads = wp_upload_dir( null, false );
    if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
        return '';
    }

    return trailingslashit( (string) $uploads['basedir'] ) . 'codela-commerce-toolkit/logs';
}

/**
 * Active Codela log file.
 */
function codela_get_log_file_path() {
    $dir = codela_get_log_dir();
    return $dir === '' ? '' : trailingslashit( $dir ) . 'codela.log';
}

/**
 * Log settings
 */
function codela_get_log_max_size_bytes() : int {
    $mb = (int) codela_get_setting( 'log_max_size_mb', 5 );
    if ( $mb < 1 ) $mb = 1;
    if ( $mb > 200 ) $mb = 200; // reasonable upper limit
    return $mb * 1024 * 1024;
}

function codela_get_log_retention_days() : int {
    $days = (int) codela_get_setting( 'log_retention_days', 14 );
    if ( $days < 0 ) $days = 0;
    if ( $days > 365 ) $days = 365;
    return $days;
}

/**
 * Safely appends to Codela log file.
 * - Creates folder if needed
 * - Rotates if size is exceeded
 */
function codela_append_to_log_file( $line ) {
    $dir = codela_get_log_dir();
    if ( $dir === '' ) {
        return;
    }

    $wp_filesystem = function_exists( 'codela_get_wp_filesystem' ) ? codela_get_wp_filesystem() : null;

    // Create folder if missing and add security files
    if ( ! file_exists( $dir ) ) {
        wp_mkdir_p( $dir );
    }

    // If folder still missing or not writable, bail
    if ( ! file_exists( $dir ) || ! is_dir( $dir ) || ( $wp_filesystem && ! $wp_filesystem->is_writable( $dir ) ) ) {
        return;
    }

    // Prevent external access
    $htaccess = trailingslashit( $dir ) . '.htaccess';
    if ( ! file_exists( $htaccess ) ) {
        if ( $wp_filesystem ) {
            $wp_filesystem->put_contents( $htaccess, "Deny from all\n", FS_CHMOD_FILE );
        }
    }
    $index = trailingslashit( $dir ) . 'index.php';
    if ( ! file_exists( $index ) ) {
        if ( $wp_filesystem ) {
            $wp_filesystem->put_contents( $index, "<?php // Silence is golden.\n", FS_CHMOD_FILE );
        }
    }

    $file = codela_get_log_file_path();
    $max  = codela_get_log_max_size_bytes();

    // Rotate (before file grows too large)
    if ( file_exists( $file ) && $max > 0 ) {
        $size = @filesize( $file );
        if ( $size !== false && $size >= $max ) {
            codela_rotate_log_file();
        }
    }

    $ts   = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i:s' ) : gmdate( 'Y-m-d H:i:s' );
    $full = '[' . $ts . '] ' . rtrim( (string) $line ) . "\n";

    if ( $wp_filesystem && $wp_filesystem->exists( $file ) ) {
        $existing = (string) $wp_filesystem->get_contents( $file );
        $wp_filesystem->put_contents( $file, $existing . $full, FS_CHMOD_FILE );
    } elseif ( $wp_filesystem ) {
        $wp_filesystem->put_contents( $file, $full, FS_CHMOD_FILE );
    }
}

/**
 * codela.log -> codela-YYYYmmdd-HHMMSS.log
 */
function codela_rotate_log_file() {
    $file = codela_get_log_file_path();
    if ( ! file_exists( $file ) ) return;

    $dir = dirname( $file );
    if ( ! file_exists( $dir ) ) {
        wp_mkdir_p( $dir );
    }

    $ts   = function_exists( 'wp_date' ) ? wp_date( 'Ymd-His' ) : gmdate( 'Ymd-His' );
    $dest = trailingslashit( $dir ) . 'codela-' . $ts . '.log';
    $wp_filesystem = function_exists( 'codela_get_wp_filesystem' ) ? codela_get_wp_filesystem() : null;
    if ( $wp_filesystem ) {
        $wp_filesystem->move( $file, $dest, true );
    }
}

/**
 * System logs listed here are module audit/notification records only.
 *
 * Only audit and notification logs are included in this listing.
 * The primary data store is handled elsewhere and is not listed here.
 * Separate storage layers are intentionally excluded from this array.
 *
 * @return array<string, int>  module_slug => max_rows
 */
function codela_get_module_log_limits(): array {
    return [
        'cargo'            => 2000,
        'cargo-tracking'   => 2000,
        'delay-monitor'    => 500,
        'stock-alert'      => 500,
        'cart-recovery'    => 1000,
        'review-request'   => 500,
        'payment-reminder' => 500,
        'marketplace-sync' => 200,
        'gift-wrap'        => 300,
        'fraud'            => 500,
        'notifications'    => 500,
        'whatsapp'         => 500,
        'sms'              => 500,
        'email'            => 500,
    ];
}

/**
 * System log cleanup policy for module-level audit records.
 * This module list controls cleanup for logs stored in this file set.
 * Entries outside this scope are managed by their own retention rules.
 */
function codela_get_protected_log_modules(): array {
    return [ 'kvkk' ]; // KVKK manage.php is handled separately.
}

/**
 * Maintenance: time-based retention + per-module row-count limits.
 * Cron-driven log pruning for bounded retention and row counts.
 */
function codela_log_maintenance() {
    global $wpdb;

    $table = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix ) . 'codela_logs';
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- This helper manages the plugin's private log table using a validated internal table name.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Lightweight existence check for the plugin's private log table with a sanitized private table name.
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
        return;
    }

    $days = codela_get_log_retention_days();

    // 1) Time-based cleanup for old log rows.
    if ( $days > 0 ) {
        $cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Safe against a validated private table name; dynamic value remains prepared.
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM `{$table}` WHERE created_at < %s",
            $cutoff
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    // 2) Per-module row-count limits after age-based pruning.
    $limits    = codela_get_module_log_limits();
    $protected = function_exists( 'codela_get_protected_log_modules' ) ? codela_get_protected_log_modules() : [];
    foreach ( $limits as $module => $max_rows ) {
        if ( in_array( $module, $protected, true ) ) {
            continue; // no limit configured for this module.
        }
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Safe against a validated private table name; dynamic value remains prepared.
        $total = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM `{$table}` WHERE module = %s",
            $module
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ( $total <= $max_rows ) {
            continue;
        }
        // Trim oldest rows when the module exceeds its cap.
        $delete_count = $total - $max_rows;
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Safe against a validated private table name; dynamic values remain prepared.
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM `{$table}` WHERE module = %s ORDER BY id ASC LIMIT %d",
            $module,
            $delete_count
        ) );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    if ( function_exists( 'codela_bump_brain_cache_version' ) ) {
        codela_bump_brain_cache_version();
    }
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
}

function codela_get_brain_cache_version() : int {
    return max( 1, absint( get_option( 'codela_brain_cache_version', 1 ) ) );
}

function codela_bump_brain_cache_version() : int {
    $version = codela_get_brain_cache_version() + 1;
    update_option( 'codela_brain_cache_version', $version, false );
    return $version;
}

function codela_get_brain_cache_key( string $suffix ) : string {
    return 'codela_brain_' . sanitize_key( $suffix ) . '_' . codela_get_brain_cache_version();
}

function codela_normalize_log_payload( string $module, string $event, $object_id = null, array $data = [] ) : array {
    $module = sanitize_key( $module );
    $event  = sanitize_key( $event );

    $status = isset( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : '';
    $severity = isset( $data['severity'] ) ? sanitize_key( (string) $data['severity'] ) : '';

    if ( '' === $status ) {
        if ( false !== strpos( $event, 'failed' ) || false !== strpos( $event, 'error' ) ) {
            $status = 'failed';
        } elseif ( false !== strpos( $event, 'sent' ) || false !== strpos( $event, 'done' ) || false !== strpos( $event, 'processed' ) ) {
            $status = 'done';
        } else {
            $status = 'recorded';
        }
    }

    if ( '' === $severity ) {
        if ( in_array( $status, [ 'failed', 'error', 'blocked' ], true ) ) {
            $severity = 'danger';
        } elseif ( in_array( $status, [ 'open', 'review', 'pending', 'filtered' ], true ) ) {
            $severity = 'warning';
        } elseif ( in_array( $status, [ 'done', 'sent', 'success', 'processed', 'approved', 'updated' ], true ) ) {
            $severity = 'success';
        } else {
            $severity = 'info';
        }
    }

    $allowed_severity = [ 'info', 'success', 'warning', 'danger' ];
    if ( ! in_array( $severity, $allowed_severity, true ) ) {
        $severity = 'info';
    }

    $data['status']   = $status;
    $data['severity'] = $severity;

    if ( ! array_key_exists( 'needs_action', $data ) ) {
        $data['needs_action'] = in_array( $status, [ 'open', 'review', 'pending', 'failed', 'filtered', 'blocked' ], true );
    }
    $data['needs_action'] = ! empty( $data['needs_action'] ) ? 1 : 0;

    if ( empty( $data['object_type'] ) ) {
        if ( ! empty( $data['order_id'] ) || in_array( $module, [ 'cargo', 'cargo-tracking', 'delay-monitor', 'fraud', 'kvkk' ], true ) ) {
            $data['object_type'] = 'order';
        } elseif ( in_array( $module, [ 'helpdesk' ], true ) ) {
            $data['object_type'] = 'ticket';
        } elseif ( in_array( $module, [ 'quote-pdf' ], true ) ) {
            $data['object_type'] = 'quote';
        } else {
            $data['object_type'] = 'record';
        }
    }
    $data['object_type'] = sanitize_key( (string) $data['object_type'] );

    if ( empty( $data['object_key'] ) ) {
        $id = absint( $object_id );
        if ( $id > 0 ) {
            $data['object_key'] = $module . '_' . $data['object_type'] . '_' . $id;
        } elseif ( ! empty( $data['order_id'] ) ) {
            $data['object_key'] = $module . '_order_' . absint( $data['order_id'] );
        }
    }

    if ( empty( $data['fingerprint'] ) ) {
        $parts = [
            $module,
            $event,
            $status,
            (string) ( $data['object_key'] ?? '' ),
            (string) ( $data['error_code'] ?? '' ),
            (string) ( $data['http_status'] ?? ( $data['http_code'] ?? '' ) ),
        ];
        $data['fingerprint'] = substr( md5( implode( '|', $parts ) ), 0, 16 );
    }
    $data['fingerprint'] = sanitize_key( (string) $data['fingerprint'] );

    if ( ! isset( $data['source'] ) ) {
        $data['source'] = 'codela';
    }

    return $data;
}

function codela_log( $module, $event, $object_id = null, $data = [] ) {
    global $wpdb;

    if ( is_array( $object_id ) && ( empty( $data ) || ! is_array( $data ) ) ) {
        $data      = $object_id;
        $object_id = null;
    }

    if ( ! is_array( $data ) ) {
        $data = [];
    }

    $module    = sanitize_key( (string) $module );
    $event     = sanitize_key( (string) $event );
    $object_id = is_numeric( $object_id ) ? absint( $object_id ) : null;
    $data      = codela_normalize_log_payload( $module, $event, $object_id, $data );

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Writes to the plugin's private log table by design.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Writes to the plugin's private log table by design.
    $inserted = $wpdb->insert(
        $wpdb->prefix . 'codela_logs',
        [
            'module'    => $module,
            'event'     => $event,
            'object_id' => $object_id,
            'data'      => wp_json_encode( $data ),
        ]
    );

    if ( $inserted ) {
        codela_bump_brain_cache_version();
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery
    return $inserted;
}


function codela_decode_log_data( $raw ) : array {
    if ( is_array( $raw ) ) {
        return $raw;
    }

    if ( ! is_string( $raw ) || $raw === '' ) {
        return [];
    }

    $decoded = json_decode( $raw, true );
    return is_array( $decoded ) ? $decoded : [];
}


function codela_count_pending_cargo_orders() : int {
    if ( ! class_exists( 'WooCommerce' ) ) {
        return 0;
    }

    $statuses = [ 'pending', 'on-hold', 'processing', 'shipped', 'kargoda' ];

    if ( function_exists( 'wc_get_orders' ) ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce order count query delegated to wc_get_orders().
        $query = wc_get_orders([
            'type'     => 'shop_order',
            'status'   => $statuses,
            'limit'    => 1,
            'paginate' => true,
            'return'   => 'ids',
        ]);

        if ( is_object( $query ) && isset( $query->total ) ) {
            return (int) $query->total;
        }

        if ( is_array( $query ) ) {
            return count( $query );
        }
    }

    return 0;
}


function codela_get_cargo_workflow_status_map() : array {
    return [
        'pending'    => [
            'stage'        => 'awaiting',
            'title'        => __( 'Order is waiting for preparation', 'codela-commerce-toolkit' ),
            'message'      => __( 'Move this order to the preparing stage so the warehouse flow can begin.', 'codela-commerce-toolkit' ),
            'action'       => 'cargo_move_to_processing',
            'action_label' => __( 'Move to preparing', 'codela-commerce-toolkit' ),
            'severity'     => 'warning',
        ],
        'on-hold'    => [
            'stage'        => 'awaiting',
            'title'        => __( 'Order is waiting for preparation', 'codela-commerce-toolkit' ),
            'message'      => __( 'This order is still waiting. Move it to the preparing stage when it is ready.', 'codela-commerce-toolkit' ),
            'action'       => 'cargo_move_to_processing',
            'action_label' => __( 'Move to preparing', 'codela-commerce-toolkit' ),
            'severity'     => 'warning',
        ],
        'processing' => [
            'stage'        => 'preparing',
            'title'        => __( 'Order is being prepared', 'codela-commerce-toolkit' ),
            'message'      => __( 'The package is being prepared. Move it to shipped when it leaves the warehouse.', 'codela-commerce-toolkit' ),
            'action'       => 'cargo_move_to_shipped',
            'action_label' => __( 'Move to shipped', 'codela-commerce-toolkit' ),
            'severity'     => 'info',
        ],
        'shipped'    => [
            'stage'        => 'in_transit',
            'title'        => __( 'Order is in shipment', 'codela-commerce-toolkit' ),
            'message'      => __( 'The package is on the road. Complete the order after delivery is confirmed.', 'codela-commerce-toolkit' ),
            'action'       => 'cargo_complete_order',
            'action_label' => __( 'Complete order', 'codela-commerce-toolkit' ),
            'severity'     => 'info',
        ],
        'kargoda'    => [
            'stage'        => 'in_transit',
            'title'        => __( 'Order is in shipment', 'codela-commerce-toolkit' ),
            'message'      => __( 'The package is on the road. Complete the order after delivery is confirmed.', 'codela-commerce-toolkit' ),
            'action'       => 'cargo_complete_order',
            'action_label' => __( 'Complete order', 'codela-commerce-toolkit' ),
            'severity'     => 'info',
        ],
    ];
}

function codela_get_cargo_workflow_target_status( string $action ) : string {
    $statuses = function_exists( 'codela_get_wc_order_status_keys_safe' ) ? codela_get_wc_order_status_keys_safe() : [];

    if ( $action === 'cargo_move_to_processing' ) {
        return 'processing';
    }

    if ( $action === 'cargo_move_to_shipped' ) {
        foreach ( [ 'wc-shipped', 'wc-kargoda' ] as $candidate ) {
            if ( in_array( $candidate, $statuses, true ) ) {
                return str_replace( 'wc-', '', $candidate );
            }
        }

        if ( class_exists( '\Codela\Modules\CargoTracking\Module' ) ) {
            $settings = codela_b64_unserialize( get_option( "codela_cargo_settings", null ) );
            $auto_status = sanitize_key( (string) ( $settings['auto_status'] ?? '' ) );
            if ( $auto_status !== '' && $auto_status !== 'false' ) {
                return str_replace( 'wc-', '', $auto_status );
            }
        }

        return 'shipped';
    }

    if ( $action === 'cargo_complete_order' ) {
        return 'completed';
    }

    return '';
}

function codela_get_cargo_workflow_items( int $limit = 200 ) : array {
    if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_orders' ) ) {
        return [];
    }

    $limit      = max( 1, min( 500, $limit ) );
    $status_map = codela_get_cargo_workflow_status_map();
    $orders     = wc_get_orders([
        'type'    => 'shop_order',
        'status'  => array_keys( $status_map ),
        'limit'   => $limit,
        'orderby' => 'date_modified',
        'order'   => 'DESC',
        'return'  => 'objects',
    ]);

    if ( empty( $orders ) ) {
        return [];
    }

    $items = [];
    foreach ( $orders as $order ) {
        if ( ! is_object( $order ) || ! method_exists( $order, 'get_id' ) ) {
            continue;
        }

        $status = sanitize_key( (string) $order->get_status() );
        if ( empty( $status_map[ $status ] ) ) {
            continue;
        }

        $config = $status_map[ $status ];
        $order_id = (int) $order->get_id();
        $modified = method_exists( $order, 'get_date_modified' ) ? $order->get_date_modified() : null;
        $created_at = $modified ? $modified->date_i18n( 'Y-m-d H:i:s' ) : current_time( 'mysql' );
        $customer = trim( (string) $order->get_formatted_billing_full_name() );
        $order_number = method_exists( $order, 'get_order_number' ) ? $order->get_order_number() : $order_id;
        $status_label = function_exists( 'codela_get_wc_order_status_name_safe' ) ? codela_get_wc_order_status_name_safe( $status ) : ucfirst( $status );

        $message = sprintf(
            /* translators: 1: order number, 2: order status label, 3: optional customer sentence. */
            __( 'Order #%1$s is currently %2$s.%3$s', 'codela-commerce-toolkit' ),
            $order_number,
            $status_label,
            $customer !== '' ? ' ' . sprintf(
                /* translators: %s: customer name. */
                __( 'Customer: %s.', 'codela-commerce-toolkit' ),
                $customer
            ) : ''
        );

        if ( ! empty( $config['message'] ) ) {
            $message .= ' ' . (string) $config['message'];
        }

        $items[] = [
            'key' => 'cargo-workflow-order-' . $order_id,
            'row' => [
                'id'         => 1000000000 + $order_id,
                'module'     => 'cargo-tracking',
                'event'      => 'cargo_workflow_status',
                'object_id'  => $order_id,
                'created_at' => $created_at,
                'data'       => wp_json_encode([]),
            ],
            'context' => [
                'module'         => 'cargo-tracking',
                'slug'           => 'cargo-tracking',
                'module_label'   => function_exists( 'codela_get_module_manage_label' ) ? codela_get_module_manage_label( 'cargo-tracking', [] ) : __( 'Cargo Tracking', 'codela-commerce-toolkit' ),
                'event'          => 'cargo_workflow_status',
                'object_id'      => $order_id,
                'order_id'       => $order_id,
                'title'          => (string) $config['title'],
                'message'        => $message,
                'severity'       => (string) ( $config['severity'] ?? 'info' ),
                'category'       => 'order',
                'status'         => $status,
                'needs_action'   => true,
                'icon'           => 'truck',
                'admin_url'      => function_exists( 'codela_get_order_admin_edit_url' ) ? codela_get_order_admin_edit_url( $order_id ) : admin_url( 'post.php?post=' . $order_id . '&action=edit' ),
                'data'           => [
                    'synthetic'        => true,
                    'workflow_stage'   => $config['stage'],
                    'workflow_action'  => $config['action'],
                    'workflow_label'   => $config['action_label'],
                    'current_status'   => $status,
                    'order_number'     => $order_number,
                ],
            ],
        ];
    }

    return $items;
}

function codela_get_brain_time_label( string $datetime ) : string {
    $ts = strtotime( $datetime );
    if ( ! $ts ) {
        return '';
    }

    $current_day = wp_date( 'Y-m-d' );
    $item_day    = wp_date( 'Y-m-d', $ts );

    if ( $current_day === $item_day ) {
        return wp_date( 'H:i', $ts );
    }

    return wp_date( 'd M H:i', $ts );
}

function codela_get_order_customer_display_name( $order ): string {
    if ( ! is_object( $order ) ) {
        return '';
    }

    $order_name = '';
    if ( method_exists( $order, 'get_billing_first_name' ) && method_exists( $order, 'get_billing_last_name' ) ) {
        $order_name = trim( (string) $order->get_billing_first_name() . ' ' . (string) $order->get_billing_last_name() );
    }

    $customer_id = method_exists( $order, 'get_customer_id' ) ? (int) $order->get_customer_id() : 0;
    if ( $customer_id > 0 ) {
        $profile_name = trim(
            (string) get_user_meta( $customer_id, 'first_name', true ) . ' ' .
            (string) get_user_meta( $customer_id, 'last_name', true )
        );
        $billing_user_name = trim(
            (string) get_user_meta( $customer_id, 'billing_first_name', true ) . ' ' .
            (string) get_user_meta( $customer_id, 'billing_last_name', true )
        );
        $current_names = [ $profile_name, $billing_user_name ];

        foreach ( $current_names as $current_name ) {
            if ( '' !== $current_name && $current_name !== $order_name ) {
                return wp_strip_all_tags( $current_name );
            }
        }

        foreach ( $current_names as $current_name ) {
            if ( '' !== $current_name ) {
                return wp_strip_all_tags( $current_name );
            }
        }
    }

    if ( '' !== $order_name ) {
        return wp_strip_all_tags( $order_name );
    }

    if ( method_exists( $order, 'get_formatted_billing_full_name' ) ) {
        return wp_strip_all_tags( trim( (string) $order->get_formatted_billing_full_name() ) );
    }

    return '';
}

function codela_record_time_label( int $timestamp ): string {
    $timestamp = absint( $timestamp );
    if ( ! $timestamp ) {
        return '-';
    }

    $now       = time();
    $diff      = $now - $timestamp;
    $today     = wp_date( 'Y-m-d' );
    $date      = wp_date( 'Y-m-d', $timestamp );
    $yesterday = wp_date( 'Y-m-d', $now - DAY_IN_SECONDS );

    if ( $date === $today ) {
        return wp_date( 'H:i', $timestamp );
    }

    if ( $date === $yesterday ) {
        return __( 'Yesterday', 'codela-commerce-toolkit' );
    }

    if ( $diff < 7 * DAY_IN_SECONDS ) {
        return wp_date( 'l', $timestamp );
    }

    if ( $diff < 14 * DAY_IN_SECONDS ) {
        return __( 'Last week', 'codela-commerce-toolkit' );
    }

    if ( wp_date( 'Y-m', $timestamp ) === wp_date( 'Y-m' ) ) {
        return __( 'This month', 'codela-commerce-toolkit' );
    }

    $last_month = wp_date( 'Y-m', $now - 30 * DAY_IN_SECONDS );
    if ( wp_date( 'Y-m', $timestamp ) === $last_month ) {
        return __( 'Last month', 'codela-commerce-toolkit' );
    }

    return wp_date( 'd.m.Y', $timestamp );
}

function codela_record_initials( $name, string $fallback = '' ): string {
    $name = trim( wp_strip_all_tags( (string) $name ) );
    if ( '' === $name || '-' === $name ) {
        return $fallback;
    }

    $parts   = preg_split( '/\s+/', $name );
    $letters = [];

    foreach ( (array) $parts as $part ) {
        $part = trim( (string) $part );
        if ( '' === $part ) {
            continue;
        }

        $letters[] = function_exists( 'mb_substr' ) ? mb_substr( $part, 0, 1, 'UTF-8' ) : substr( $part, 0, 1 );
        if ( count( $letters ) >= 2 ) {
            break;
        }
    }

    $initials = implode( '', $letters );
    if ( '' === $initials ) {
        return $fallback;
    }

    return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $initials, 'UTF-8' ) : strtoupper( $initials );
}

function codela_record_avatar_tone( $seed ): string {
    $seed_text = trim( (string) $seed );
    $seed_num  = is_numeric( $seed_text ) ? absint( $seed_text ) : (int) sprintf( '%u', crc32( $seed_text ) );
    $seed_num  = max( 1, $seed_num );

    return 'tone-' . ( ( ( $seed_num - 1 ) % 7 ) + 1 );
}

function codela_record_avatar_html( $name, $seed = 0, string $fallback_icon = 'user', $extra_classes = [] ): string {
    $name     = trim( wp_strip_all_tags( (string) $name ) );
    $initials = codela_record_initials( $name, '' );
    $classes  = [ 'cdl-record-avatar' ];

    if ( '' !== $initials ) {
        $classes[] = codela_record_avatar_tone( $seed ?: $name );
    }

    foreach ( (array) $extra_classes as $extra_class ) {
        $extra_class = sanitize_html_class( (string) $extra_class );
        if ( '' !== $extra_class ) {
            $classes[] = $extra_class;
        }
    }

    $class_attr = implode( ' ', array_unique( $classes ) );
    if ( '' !== $initials ) {
        return sprintf(
            '<span class="%1$s" aria-label="%2$s">%3$s</span>',
            esc_attr( $class_attr ),
            esc_attr( $name ),
            esc_html( $initials )
        );
    }

    $icon = '' !== $fallback_icon && function_exists( 'codela_render_icon' ) ? codela_render_icon( $fallback_icon ) : '';

    return sprintf(
        '<span class="%1$s" aria-hidden="true">%2$s</span>',
        esc_attr( $class_attr ),
        wp_kses_post( $icon )
    );
}

function codela_get_brain_color( array $ctx ) : string {
    $map = [
        'info'    => 'var(--cdl-blue)',
        'success' => 'var(--cdl-green)',
        'warning' => 'var(--cdl-orange)',
        'danger'  => 'var(--cdl-red)',
    ];

    $severity = sanitize_key( (string) ( $ctx['severity'] ?? 'info' ) );
    return $map[ $severity ] ?? $map['info'];
}

/**
 * Translate legacy Turkish strings stored in codela_logs to English at display time.
 * This covers log entries created before the plugin was fully internationalised.
 */
/**
 * Normalise a stored log string for display.
 *
 * Log rows are saved at write-time via __() so they carry whatever locale
 * was active when the action occurred.  This function:
 *   1. Converts any Turkish-language string (old DB rows) to the canonical
 *      English msgid.
 *   2. Then runs the English msgid through __() so WordPress applies the
 *      currently active locale translation.
 *
 * Dynamic order-number patterns are handled with regex; the order number is
 * preserved and re-inserted into the translated template.
 */
function codela_i18n_legacy_log_template( string $en_tpl, array $args ) : string {
    switch ( $en_tpl ) {
        case 'A new Return request was opened for order #%1$d.':
            /* translators: %1$d: order ID. */
            return vsprintf( __( 'A new Return request was opened for order #%1$d.', 'codela-commerce-toolkit' ), $args );
        case 'A new Exchange request was opened for order #%1$d.':
            /* translators: %1$d: order ID. */
            return vsprintf( __( 'A new Exchange request was opened for order #%1$d.', 'codela-commerce-toolkit' ), $args );
        case 'A new Support request was opened for order #%1$d.':
            /* translators: %1$d: order ID. */
            return vsprintf( __( 'A new Support request was opened for order #%1$d.', 'codela-commerce-toolkit' ), $args );
        case 'A new support request was created for order #%1$d.':
            /* translators: %1$d: order ID. */
            return vsprintf( __( 'A new support request was created for order #%1$d.', 'codela-commerce-toolkit' ), $args );
        case 'The customer left a new message for order #%1$d.':
            /* translators: %1$d: order ID. */
            return vsprintf( __( 'The customer left a new message for order #%1$d.', 'codela-commerce-toolkit' ), $args );
        case 'Tracking information saved for order #%1$d%2$s.':
            /* translators: 1: order ID, 2: optional extra tracking suffix. */
            return vsprintf( __( 'Tracking information saved for order #%1$d%2$s.', 'codela-commerce-toolkit' ), $args );
        case 'EFT/Bank transfer notification received for order #%1$d':
            /* translators: %1$d: order ID. */
            return vsprintf( __( 'EFT/Bank transfer notification received for order #%1$d', 'codela-commerce-toolkit' ), $args );
        case 'EFT notification processed for order #%1$d':
            /* translators: %1$d: order ID. */
            return vsprintf( __( 'EFT notification processed for order #%1$d', 'codela-commerce-toolkit' ), $args );
        case 'New EFT/Bank transfer payment notification received for order #%1$d':
            /* translators: %1$d: order ID. */
            return vsprintf( __( 'New EFT/Bank transfer payment notification received for order #%1$d', 'codela-commerce-toolkit' ), $args );
        case 'A new %1$s request was opened for order #%2$d.':
            /* translators: 1: request type, 2: order ID. */
            return vsprintf( __( 'A new %1$s request was opened for order #%2$d.', 'codela-commerce-toolkit' ), $args );
        default:
            return vsprintf( $en_tpl, $args );
    }
}

function codela_translate_legacy_log_string( string $str ) : string {
    if ( $str === '' ) {
        return $str;
    }

    // Legacy Turkish phrases normalized before final translation lookup.
    $regex_patterns = [
        '/SipariÅŸ #(\d+) iÃ§in yeni Ä°ade talebi aÃ§Ä±ldÄ±\./u'
            => [ 'A new Return request was opened for order #%1$d.', [ 1 ] ],
        '/SipariÅŸ #(\d+) iÃ§in yeni DeÄŸiÅŸim talebi aÃ§Ä±ldÄ±\./u'
            => [ 'A new Exchange request was opened for order #%1$d.', [ 1 ] ],
        '/SipariÅŸ #(\d+) iÃ§in yeni Destek talebi aÃ§Ä±ldÄ±\./u'
            => [ 'A new Support request was opened for order #%1$d.', [ 1 ] ],
        '/SipariÅŸ #(\d+) iÃ§in yeni destek talebi oluÅŸturuldu\./u'
            => [ 'A new support request was created for order #%1$d.', [ 1 ] ],
        '/SipariÅŸ #(\d+) iÃ§in mÃ¼ÅŸteri yeni mesaj bÄ±raktÄ±\./u'
            => [ 'The customer left a new message for order #%1$d.', [ 1 ] ],
        '/SipariÅŸ #(\d+) iÃ§in takip bilgisi kaydedildi(.*?)\./u'
            => [ 'Tracking information saved for order #%1$d%2$s.', [ 1, 2 ] ],
        '/EFT\/Havale bildirimi alÄ±ndÄ± - sipariÅŸ durumu otomatik gÃ¼ncellendi\./u'
            => [ 'EFT/Bank transfer notification received - order status automatically updated.', [] ],
        '/EFT bildirimi iÅŸlendi ve onaylandÄ±\./u'
            => [ 'EFT notification processed and approved.', [] ],
        '/New EFT\/Bank transfer payment notification received for order #(\d+)/u'
            => [ 'New EFT/Bank transfer payment notification received for order #%1$d', [ 1 ] ],
        '/A new (\w+) request was opened for order #(\d+)\./u'
            => [ 'A new %1$s request was opened for order #%2$d.', [ 1, 2 ] ],
        '/The customer left a new message for order #(\d+)\./u'
            => [ 'The customer left a new message for order #%1$d.', [ 1 ] ],
        '/Tracking information saved for order #(\d+)(.*?)\./u'
            => [ 'Tracking information saved for order #%1$d%2$s.', [ 1, 2 ] ],
        '/EFT\/Bank transfer notification received - order status automatically updated\./u'
            => [ 'EFT/Bank transfer notification received - order status automatically updated.', [] ],
        '/EFT notification processed and approved\./u'
            => [ 'EFT notification processed and approved.', [] ],
    ];

    foreach ( $regex_patterns as $pattern => $tpl_info ) {
        if ( preg_match( $pattern, $str, $matches ) ) {
            [ $en_tpl, $positions ] = $tpl_info;
            $args = [];
            foreach ( $positions as $pos ) {
                $args[] = isset( $matches[ $pos ] ) ? $matches[ $pos ] : '';
            }
            return codela_i18n_legacy_log_template( $en_tpl, $args );
        }
    }

    static $tr_phrases = null;
    if ( $tr_phrases === null ) {
        $tr_phrases = [
            'Yeni destek talebi'              => __( 'New support request', 'codela-commerce-toolkit' ),
            'Musteri talebe yanit gonderdi'   => __( 'Customer replied to the ticket', 'codela-commerce-toolkit' ),
            'Musteri talebi kapatti'         => __( 'Customer closed the ticket', 'codela-commerce-toolkit' ),
            'Admin yanit verdi'              => __( 'Admin replied to the ticket', 'codela-commerce-toolkit' ),
            'Admin talebi kapatti'           => __( 'Admin closed the ticket', 'codela-commerce-toolkit' ),
            'Talep silindi'                   => __( 'Support request deleted', 'codela-commerce-toolkit' ),
            'Talep geri yuklendi'            => __( 'Support request restored', 'codela-commerce-toolkit' ),
            'Odeme bildirimi alindi'         => __( 'Payment notification received', 'codela-commerce-toolkit' ),
            'Odeme bildirimi islendi'        => __( 'Payment notification processed', 'codela-commerce-toolkit' ),
            'Kargo takibi guncellendi'       => __( 'Shipment tracking updated', 'codela-commerce-toolkit' ),
            'Supheli siparis tespit edildi'  => __( 'Suspicious order detected', 'codela-commerce-toolkit' ),
        ];
    }
    foreach ( $tr_phrases as $needle => $replacement ) {
        if ( strpos( $str, $needle ) !== false ) {
            return str_replace( $needle, $replacement, $str );
        }
    }

    static $en_phrases = null;
    if ( $en_phrases === null ) {
        $en_phrases = [
            'A new support request has been created for order' => __( 'A new support request has been created for order', 'codela-commerce-toolkit' ),
            'Customer replied to the ticket'  => __( 'Customer replied to the ticket', 'codela-commerce-toolkit' ),
            'Customer closed the ticket'      => __( 'Customer closed the ticket', 'codela-commerce-toolkit' ),
            'Admin replied to the ticket'     => __( 'Admin replied to the ticket', 'codela-commerce-toolkit' ),
            'Admin closed the ticket'         => __( 'Admin closed the ticket', 'codela-commerce-toolkit' ),
            'Support request deleted'         => __( 'Support request deleted', 'codela-commerce-toolkit' ),
            'Support request restored'        => __( 'Support request restored', 'codela-commerce-toolkit' ),
            'Payment notification received'   => __( 'Payment notification received', 'codela-commerce-toolkit' ),
            'Payment notification processed'  => __( 'Payment notification processed', 'codela-commerce-toolkit' ),
            'Shipment tracking updated'       => __( 'Shipment tracking updated', 'codela-commerce-toolkit' ),
            'Suspicious order detected'       => __( 'Suspicious order detected', 'codela-commerce-toolkit' ),
            'New support request'             => __( 'New support request', 'codela-commerce-toolkit' ),
        ];
    }
    foreach ( $en_phrases as $needle => $replacement ) {
        if ( strpos( $str, $needle ) !== false ) {
            return str_replace( $needle, $replacement, $str );
        }
    }

    $str = str_replace( 'Siparis #', __( 'Order', 'codela-commerce-toolkit' ) . ' #', $str );

    return $str;
}

function codela_maybe_load_brain() : bool {
    if ( class_exists( '\Codela\System\CodelaBrain\Brain' ) ) {
        return true;
    }

    if ( defined( 'CODELA_PLUGIN_DIR' ) ) {
        $brain_file = CODELA_PLUGIN_DIR . 'modules/system/codela-brain/class-brain.php';
        if ( file_exists( $brain_file ) ) {
            require_once $brain_file;
        }
    }

    return class_exists( '\Codela\System\CodelaBrain\Brain' );
}

function codela_get_brain_tasks( int $limit = 20 ) : array {
    if ( codela_maybe_load_brain() ) {
        return \Codela\System\CodelaBrain\Brain::get_tasks( $limit );
    }

    return [];
}

function codela_get_brain_counts() : array {
    if ( codela_maybe_load_brain() ) {
        return \Codela\System\CodelaBrain\Brain::get_counts();
    }

    return [];
}

function codela_get_brain_total_urgent_count() : int {
    if ( codela_maybe_load_brain() ) {
        return \Codela\System\CodelaBrain\Brain::get_total_urgent_count();
    }

    return array_sum( codela_get_brain_counts() );
}

function codela_get_manage_view_nonce_action( string $tab ) : string {
    $tab = sanitize_key( $tab );
    $map = [
        'cart-recovery'    => 'codela_cart_recovery_manage_view',
        'cargo-tracking'   => 'codela_cargo_tracking_manage_view',
        'delay-monitor'    => 'codela_delay_monitor_manage_view',
        'debug-log'        => 'codela_debug_log_view',
        'eft-notify'       => 'codela_eft_manage_view',
        'fraud'            => 'codela_fraud_manage_view',
        'helpdesk'         => 'codela_helpdesk_manage_view',
        'live-activity'    => 'codela_live_activity_view',
        'notifications'    => 'codela_notifications_manage_view',
        'payment-reminder' => 'codela_payment_reminder_manage_view',
        'quote-pdf'        => 'codela_quote_pdf_manage_view',
        'webhooks'         => 'codela_webhooks_manage_view',
    ];

    return $map[ $tab ] ?? '';
}

function codela_get_brain_tab_url( string $tab, array $args = [] ) : string {
    $tab = sanitize_key( $tab );
    $base_args = array_merge( [
        'page' => 'codela-commerce-toolkit',
        'view' => 'brain',
        'tab'  => $tab,
    ], $args );

    if ( empty( $base_args['_wpnonce'] ) ) {
        $nonce_action = codela_get_manage_view_nonce_action( $tab );
        if ( '' !== $nonce_action ) {
            $base_args['_wpnonce'] = wp_create_nonce( $nonce_action );
        }
    }

    return admin_url( 'admin.php?' . http_build_query( $base_args ) );
}

function codela_get_inbox_target_url( string $slug ) : string {
    $slug = sanitize_key( $slug );

    switch ( $slug ) {
        case 'cargo-tracking':
            return codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'active' ] );
        case 'fraud':
            return codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'attention' ] );
        case 'quote-pdf':
            return codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'new' ] );
        case 'helpdesk':
            return codela_get_brain_tab_url( $slug, [ 'status' => 'open' ] );
        case 'payment-reminder':
            return codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'waiting' ] );
        case 'cart-recovery':
            return codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'open' ] );
        case 'eft-notify':
            return codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'all' ] );
        default:
            return codela_get_brain_tab_url( $slug );
    }
}

function codela_count_fraud_review_orders( bool $include_blocked = true ) : int {
    if ( ! class_exists( 'WooCommerce' ) ) {
        return 0;
    }

    global $wpdb;
    $status_condition = $include_blocked
        ? "pm.meta_value IN ('review','blocked')"
        : "pm.meta_value = 'review'";

    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The condition fragment is constrained to known internal values only.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight Brain count query against postmeta with constrained internal conditions.
    return (int) $wpdb->get_var(
        "SELECT COUNT(DISTINCT pm.post_id)
        FROM {$wpdb->postmeta} pm
        WHERE pm.meta_key = '_codela_fraud_status'
          AND {$status_condition}"
    );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
}

function codela_get_recent_system_logs( int $limit = 20, array $modules = [], int $offset = 0 ) : array {
    global $wpdb;

    $limit = max( 1, min( 100, $limit ) );
    $table  = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $wpdb->prefix ) . 'codela_logs';
    $offset = max( 0, $offset );
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Recent activity is read from the plugin's private log table using a validated internal table name.

    if ( ! empty( $modules ) ) {
        $modules             = array_values( array_filter( array_map( 'sanitize_key', $modules ) ) );
        if ( empty( $modules ) ) {
            return [];
        }
        $module_placeholders = implode( ', ', array_fill( 0, count( $modules ), '%s' ) );
        $prepare_values      = array_merge( $modules, [ $limit, $offset ] );

        return (array) $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The dynamic %s list matches $modules; the final two values match LIMIT and OFFSET.
            $wpdb->prepare(
                "SELECT id, module, event, object_id, data, created_at FROM {$table} WHERE module IN ({$module_placeholders}) ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
                $prepare_values
            )
        );
    }

    $rows = (array) $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, module, event, object_id, data, created_at FROM {$table} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
            $limit,
            $offset
        )
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
    return $rows;
}

function codela_map_log_module_to_slug( string $module ) : string {
    $map = [
        'cargo'            => 'cargo-tracking',
        'cargo-tracking'   => 'cargo-tracking',
        'helpdesk'         => 'helpdesk',
        'eft-notify'       => 'eft-notify',
        'quote-pdf'        => 'quote-pdf',
        'fraud'            => 'fraud',
        'delay-monitor'    => 'delay-monitor',
        'gift-wrap'        => 'gift-wrap',
        'kvkk'             => 'kvkk',
        'marketplace-sync' => 'marketplace-sync',

        'stock-alert'      => 'stock-alert',
    ];

    return $map[ sanitize_key( $module ) ] ?? sanitize_key( $module );
}

function codela_get_log_entry_context( $entry ) : array {
    $row = is_array( $entry ) ? $entry : (array) $entry;

    $module    = sanitize_key( $row['module'] ?? '' );
    $event     = sanitize_key( $row['event'] ?? '' );
    $object_id = absint( $row['object_id'] ?? 0 );
    $data      = codela_decode_log_data( $row['data'] ?? [] );
    $slug      = codela_map_log_module_to_slug( $module );

    $module_meta  = function_exists( 'codela_get_module_meta' ) ? codela_get_module_meta( $slug ) : [];
    $module_label = function_exists( 'codela_get_module_manage_label' ) ? codela_get_module_manage_label( $slug, is_array( $module_meta ) ? $module_meta : [] ) : ucwords( str_replace( '-', ' ', $slug ) );

    $category_map = [
        'helpdesk'         => 'support',
        'eft-notify'       => 'finance',
        'quote-pdf'        => 'finance',
        'fraud'            => 'warning',
        'delay-monitor'    => 'warning',
        'cargo'            => 'order',
        'cargo-tracking'   => 'order',
        'gift-wrap'        => 'order',
        'kvkk'             => 'order',

        'stock-alert'      => 'order',
        'marketplace-sync' => 'system',
        'system'           => 'system',
    ];

    $icon_map = [
        'helpdesk'         => 'life-buoy',
        'eft-notify'       => 'receipt',
        'quote-pdf'        => 'activity',
        'fraud'            => 'alert-triangle',
        'delay-monitor'    => 'clock',
        'cargo'            => 'truck',
        'cargo-tracking'   => 'truck',
        'gift-wrap'        => 'gift',
        'kvkk'             => 'shield',

        'stock-alert'      => 'bell',
        'marketplace-sync' => 'refresh-cw',
        'system'           => 'activity',
    ];

    $ctx = [
        'module'       => $module,
        'slug'         => $slug,
        'module_label' => $module_label,
        'event'        => $event,
        'object_id'    => $object_id,
        'order_id'     => absint( $data['order_id'] ?? 0 ),
        'title'        => isset( $data['title'] ) ? (string) $data['title'] : '',
        'message'      => isset( $data['message'] ) ? (string) $data['message'] : '',
        'severity'     => isset( $data['severity'] ) ? sanitize_key( (string) $data['severity'] ) : 'info',
        'category'     => isset( $data['category'] ) ? sanitize_key( (string) $data['category'] ) : ( $category_map[ $module ] ?? 'system' ),
        'status'       => isset( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : '',
        'needs_action' => ! empty( $data['needs_action'] ),
        'icon'         => isset( $data['icon'] ) ? sanitize_key( (string) $data['icon'] ) : ( $icon_map[ $module ] ?? 'activity' ),
        'admin_url'    => isset( $data['admin_url'] ) ? esc_url_raw( (string) $data['admin_url'] ) : '',
        'data'         => $data,
    ];

    if ( empty( $ctx['admin_url'] ) && function_exists( 'codela_get_manage_modules' ) ) {
        $manage_modules = codela_get_manage_modules();
        if ( isset( $manage_modules[ $slug ] ) ) {
            $ctx['admin_url'] = codela_get_brain_tab_url( $slug );
        }
    }

    switch ( $module ) {
        case 'helpdesk':
            if ( $ctx['title'] === '' ) {
                $ctx['title'] = [
                    'ticket_created'    => __( 'New support request', 'codela-commerce-toolkit' ),
                    'customer_replied'  => __( 'Customer replied to the ticket', 'codela-commerce-toolkit' ),
                    'admin_replied'     => __( 'Admin replied to the ticket', 'codela-commerce-toolkit' ),
                    'ticket_closed'     => __( 'Support request closed', 'codela-commerce-toolkit' ),
                    'ticket_deleted'    => __( 'Support request moved to trash', 'codela-commerce-toolkit' ),
                    'ticket_restored'   => __( 'Support request restored', 'codela-commerce-toolkit' ),
                    'ticket_purged'     => __( 'Support request permanently deleted', 'codela-commerce-toolkit' ),
                ][ $event ] ?? __( 'Support record updated', 'codela-commerce-toolkit' );
            }
            break;

        case 'eft-notify':
            if ( $ctx['title'] === '' ) {
                $ctx['title'] = __( 'New EFT notification', 'codela-commerce-toolkit' );
            }
            break;

        case 'quote-pdf':
            if ( $ctx['title'] === '' ) {
                $ctx['title'] = $event === 'quote_created'
                    ? __( 'New quote request', 'codela-commerce-toolkit' )
                    : __( 'Quote status updated', 'codela-commerce-toolkit' );
            }
            break;

        case 'delay-monitor':
            if ( $ctx['title'] === '' ) {
                $ctx['title'] = [
                    'delay_alert_sent'  => __( 'Delay alert sent', 'codela-commerce-toolkit' ),
                    'manual_alert_sent' => __( 'Manual delay alert sent', 'codela-commerce-toolkit' ),
                    'scan_completed'    => __( 'Delay scan completed', 'codela-commerce-toolkit' ),
                ][ $event ] ?? __( 'Delay monitor event', 'codela-commerce-toolkit' );
            }
            break;

        case 'cargo':
        case 'cargo-tracking':
            if ( $ctx['title'] === '' ) {
                $ctx['title'] = __( 'Shipment notification sent', 'codela-commerce-toolkit' );
            }
            break;

        case 'fraud':
            if ( $ctx['title'] === '' ) {
                $ctx['title'] = __( 'Risk review updated', 'codela-commerce-toolkit' );
            }
            if ( $ctx['severity'] === 'info' ) {
                $ctx['severity'] = in_array( $event, [ 'blocked', 'review', 'review_required' ], true ) ? 'warning' : 'info';
            }
            break;

        case 'marketplace-sync':
            if ( $ctx['title'] === '' ) {
                $ctx['title'] = $event === 'cron_failed'
                    ? __( 'Marketplace sync failed', 'codela-commerce-toolkit' )
                    : __( 'Marketplace sync completed', 'codela-commerce-toolkit' );
            }
            break;

        case 'system':
            if ( $ctx['title'] === '' ) {
                $ctx['title'] = [
                    'user_registered'     => __( 'New member registered', 'codela-commerce-toolkit' ),
                    'order_created'       => __( 'New order created', 'codela-commerce-toolkit' ),
                    'order_status_changed'=> __( 'Order stage updated', 'codela-commerce-toolkit' ),
                ][ $event ] ?? __( 'System activity recorded', 'codela-commerce-toolkit' );
            }
            break;
    }

    if ( $ctx['message'] === '' ) {
        if ( ! empty( $ctx['order_id'] ) ) {
            $ctx['message'] = sprintf(
                /* translators: %d: order ID. */
                __( 'Event record related to order #%d.', 'codela-commerce-toolkit' ),
                $ctx['order_id']
            );
        } elseif ( ! empty( $object_id ) ) {
            $ctx['message'] = sprintf(
                /* translators: %d: record ID. */
                __( 'System event processed for record #%d.', 'codela-commerce-toolkit' ),
                $object_id
            );
        } else {
            $ctx['message'] = sprintf(
                /* translators: %s: event label. */
                __( '%s event processed.', 'codela-commerce-toolkit' ),
                str_replace( '_', ' ', $event )
            );
        }
    }

    if ( $ctx['title'] === '' ) {
        $ctx['title'] = $module_label;
    }

    if ( ! in_array( $ctx['severity'], [ 'info', 'success', 'warning', 'danger' ], true ) ) {
        $ctx['severity'] = 'info';
    }

    return $ctx;
}

/**
 * WhatsApp settings getter (back-compat + utf8/emoji safe storage)
 *
 * On some servers, wp_options uses utf8mb3 (3-byte) so emoji-like
 * 4-byte characters cannot be written to option_value, causing DB errors.
 * In such cases, we store settings as base64(serialize()) with "b64:" prefix.
 */
function codela_get_whatsapp_settings( $default = [] ) {
    $raw = get_option( 'codela_whatsapp_settings', null );

    if ( is_array( $raw ) ) {
        return codela_fix_mojibake_deep( $raw );
    }

    if ( is_string( $raw ) && substr( $raw, 0, 4 ) === 'b64:' ) {
        $payload = substr( $raw, 4 );
        $decoded = base64_decode( $payload, true );
        if ( $decoded === false ) {
            return $default;
        }
        $val = maybe_unserialize( $decoded );
        return is_array( $val ) ? codela_fix_mojibake_deep( $val ) : $default;
    }

    // Fallback prefix check for PHP < 8
    if ( is_string( $raw ) && substr( $raw, 0, 4 ) === 'b64:' ) {
        $payload = substr( $raw, 4 );
        $decoded = base64_decode( $payload, true );
        if ( $decoded === false ) {
            return $default;
        }
        $val = maybe_unserialize( $decoded );
        return is_array( $val ) ? codela_fix_mojibake_deep( $val ) : $default;
    }

    return ( $raw === null ) ? $default : ( is_array( $default ) ? $default : [] );
}

/**
 * Returns true when ANY WhatsApp provider is fully configured.
 * Checks Twilio (new sub-module), Meta API (legacy), and Green API (legacy).
 */
function codela_whatsapp_is_ready(): bool {
    $s = codela_get_whatsapp_settings( [] );
    // Twilio WhatsApp sender normalization.
    return ( ! empty( $s['twilio_sid'] ) && ! empty( $s['twilio_token'] ) && ! empty( $s['twilio_number'] ) );
}

/**
 * Encode array settings as base64 serialized string.
 */
function codela_b64_serialize( $value ) {
    return 'b64:' . base64_encode( maybe_serialize( $value ) );
}

/**
 * Decode a b64-prefixed serialized value back to array.
 * Central decoder for legacy mojibake-prone text fragments.
 *
 * @param  mixed $raw     Raw option value from get_option().
 * @param  array $default Fallback if decode fails.
 * @return array
 */
function codela_b64_unserialize( $raw, array $default = [] ): array {
    if ( is_array( $raw ) ) {
        return $raw;
    }
    if ( is_string( $raw ) && substr( $raw, 0, 4 ) === 'b64:' ) {
        $decoded = base64_decode( substr( $raw, 4 ), true );
        if ( $decoded !== false ) {
            $val = maybe_unserialize( $decoded );
            if ( is_array( $val ) ) {
                return $val;
            }
        }
    }
    return $default;
}

/**
 * Central identity / tax-number masking service.
 *
 * Produces a masked, display-only representation of a sensitive identifier
 * (TCKN, VKN, SSN, VAT, EIN, national ID, ...). Everything except the trailing
 * $visible characters is replaced with asterisks. Values too short to reveal a
 * trailing window safely are fully masked.
 *
 * This is a RENDER-TIME helper only. It never persists a separate plaintext
 * copy and must not be used to build a stored "last4" field. Admin/read-only
 * surfaces route identity display through this so masking stays uniform across
 * the plugin (checkout-pro admin panel, Finance invoice PDF, ...).
 *
 * @param  string $value   Raw identifier value.
 * @param  int    $visible Trailing characters to keep visible (default 4).
 * @return string Masked value, or '' for empty input.
 */
function codela_mask_identifier( string $value, int $visible = 4 ) : string {
    $value = trim( $value );
    if ( '' === $value ) {
        return '';
    }

    $visible = max( 0, $visible );
    $digits  = preg_replace( '/\D+/', '', $value );
    $subject = ( '' !== (string) $digits ) ? (string) $digits : $value;

    $length = strlen( $subject );
    if ( $length <= $visible ) {
        // Too short to reveal a trailing window without exposing the whole value.
        return str_repeat( '*', max( 3, $length ) );
    }

    return str_repeat( '*', max( 3, $length - $visible ) ) . substr( $subject, -$visible );
}

/**
 * Human label for immutable identity provenance stored with an encrypted
 * record. Pass the captured type; never infer it from the site's current region.
 */
function codela_identity_type_label( string $identifier_type, string $scope = 'individual' ) : string {
    $identifier_type = sanitize_key( $identifier_type );
    $labels = [
        'tckn'            => __( 'TC Identity Number (TCKN)', 'codela-commerce-toolkit' ),
        'vkn'             => __( 'Tax Number (VKN)', 'codela-commerce-toolkit' ),
        'national_id'     => __( 'National Identity Number', 'codela-commerce-toolkit' ),
        'vat'             => __( 'VAT Number', 'codela-commerce-toolkit' ),
        'ssn_like'        => __( 'Personal Tax ID / SSN', 'codela-commerce-toolkit' ),
        'ein'             => __( 'Employer Identification Number (EIN)', 'codela-commerce-toolkit' ),
        'personal_tax_id' => __( 'Personal Tax ID', 'codela-commerce-toolkit' ),
        'company_tax_id'  => __( 'Company Tax ID', 'codela-commerce-toolkit' ),
    ];
    if ( isset( $labels[ $identifier_type ] ) ) {
        return $labels[ $identifier_type ];
    }
    return 'business' === $scope
        ? __( 'Business Tax ID', 'codela-commerce-toolkit' )
        : __( 'Personal ID', 'codela-commerce-toolkit' );
}

/**
 * Allow-listed purposes for collecting a personal identity / tax number.
 *
 * This helper deliberately lives outside Checkout Pro's module instance because
 * module settings templates may be rendered by the central admin controller. A
 * single source also prevents the UI list and the save-time validator from
 * drifting apart.
 *
 * An empty value always means "do not collect" and is therefore not included in
 * the allow-list. Integrations may add a purpose only when they also provide the
 * matching legal/policy documentation.
 *
 * @return array<string,string> Purpose key => translated administrator label.
 */
function codela_personal_id_capture_purposes() : array {
    $purposes = [
        'individual_tax_invoice' => __( 'Individual taxpayer invoice for business or professional activity', 'codela-commerce-toolkit' ),
        'legal_obligation'       => __( 'Specific legal or regulatory obligation (documented)', 'codela-commerce-toolkit' ),
        'contractual_necessity'  => __( 'Documented contractual necessity (not merely convenient)', 'codela-commerce-toolkit' ),
    ];

    /**
     * Filter the documented purposes shown in Checkout Pro.
     *
     * @param array<string,string> $purposes Purpose key => translated label.
     */
    $purposes = apply_filters( 'codela_personal_id_capture_purposes', $purposes );
    if ( ! is_array( $purposes ) ) {
        return [];
    }

    $safe = [];
    foreach ( $purposes as $key => $label ) {
        $key   = sanitize_key( (string) $key );
        $label = trim( wp_strip_all_tags( (string) $label ) );
        if ( '' !== $key && '' !== $label ) {
            $safe[ $key ] = $label;
        }
    }

    return $safe;
}

/**
 * Plugin-owned key for deriving non-reversible record identifiers (recipient
 * hashes, unsubscribe tokens, lookup keys).
 *
 * Intentionally NOT derived from wp_salt(): WordPress auth/secure_auth salts are
 * authentication secrets that must never be reused for plugin identifiers, written
 * to logs/queues, or sent to external services. A single random key is generated
 * on first use and stored with autoload disabled.
 */
function codela_hash_key(): string {
    $key = get_option( 'codela_hash_key', '' );
    if ( ! is_string( $key ) || 64 !== strlen( $key ) || ! ctype_xdigit( $key ) ) {
        try {
            $key = bin2hex( random_bytes( 32 ) );
        } catch ( \Throwable $e ) {
            $key = hash( 'sha256', uniqid( (string) wp_rand(), true ) . microtime( true ) );
        }
        update_option( 'codela_hash_key', $key, false );
    }
    return $key;
}

/**
 * Plugin-owned key for at-rest encryption of stored API secrets.
 *
 * Intentionally NOT derived from wp_salt() for the same reason as codela_hash_key().
 * A single random key is generated on first use and stored with autoload disabled.
 * Secrets written under a previous key era (enc:v1) are unreadable by design and
 * must be re-entered by the admin.
 */
function codela_encryption_key(): string {
    $key = get_option( 'codela_encryption_key', '' );
    if ( ! is_string( $key ) || 64 !== strlen( $key ) || ! ctype_xdigit( $key ) ) {
        try {
            $key = bin2hex( random_bytes( 32 ) );
        } catch ( \Throwable $e ) {
            $key = hash( 'sha256', uniqid( (string) wp_rand(), true ) . microtime( true ) );
        }
        update_option( 'codela_encryption_key', $key, false );
    }
    $raw = hex2bin( $key );
    return false === $raw ? hash( 'sha256', $key, true ) : $raw;
}

function codela_secret_is_encrypted( $value ): bool {
    return is_string( $value ) && ( 0 === strpos( $value, 'enc:v2:' ) || 0 === strpos( $value, 'enc:v1:' ) );
}

function codela_encrypt_secret( $plain ): string {
    $plain = (string) $plain;
    if ( '' === $plain || codela_secret_is_encrypted( $plain ) ) {
        return $plain;
    }

    if ( ! function_exists( 'openssl_encrypt' ) ) {
        return '';
    }

    try {
        $iv = random_bytes( 16 );
    } catch ( \Throwable $e ) {
        return '';
    }

    $key    = codela_encryption_key();
    $cipher = openssl_encrypt( $plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
    if ( false === $cipher ) {
        return '';
    }

    $mac = hash_hmac( 'sha256', $iv . $cipher, $key, true );
    return 'enc:v2:' . base64_encode( $iv . $mac . $cipher );
}

function codela_decrypt_secret( $stored ): string {
    $stored = (string) $stored;
    if ( '' === $stored || ! codela_secret_is_encrypted( $stored ) ) {
        return $stored;
    }

    if ( ! function_exists( 'openssl_decrypt' ) ) {
        return '';
    }

    $payload = base64_decode( substr( $stored, 7 ), true );
    if ( false === $payload || strlen( $payload ) <= 48 ) {
        return '';
    }

    $iv     = substr( $payload, 0, 16 );
    $mac    = substr( $payload, 16, 32 );
    $cipher = substr( $payload, 48 );
    // Legacy enc:v1 values were sealed with a retired wp_salt-derived key; the MAC
    // check below fails for them, so they safely resolve to '' and must be re-entered.
    $key    = codela_encryption_key();
    $calc   = hash_hmac( 'sha256', $iv . $cipher, $key, true );

    if ( ! hash_equals( $mac, $calc ) ) {
        return '';
    }

    $plain = openssl_decrypt( $cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
    return false === $plain ? '' : (string) $plain;
}

/**
 * WhatsApp pending URL queue getter (utf8/emoji safe storage)
 */
function codela_get_whatsapp_pending_urls( $default = [] ) {
    $raw = get_option( 'codela_whatsapp_pending_urls', null );

    if ( is_array( $raw ) ) {
        return codela_fix_mojibake_deep( $raw );
    }

    if ( is_string( $raw ) && substr( $raw, 0, 4 ) === 'b64:' ) {
        $payload = substr( $raw, 4 );
        $decoded = base64_decode( $payload, true );
        if ( $decoded === false ) {
            return $default;
        }
        $val = maybe_unserialize( $decoded );
        return is_array( $val ) ? codela_fix_mojibake_deep( $val ) : $default;
    }

    return ( $raw === null ) ? $default : ( is_array( $default ) ? $default : [] );
}

/**
 * Update WhatsApp pending URL queue with b64 fallback.
 */
function codela_update_whatsapp_pending_urls( $pending ) {
    $ok = update_option( 'codela_whatsapp_pending_urls', $pending );
    if ( $ok ) {
        return true;
    }

    return (bool) update_option( 'codela_whatsapp_pending_urls', codela_b64_serialize( $pending ) );
}



/**
 * TR phone normalization
 * - Accepts numbers like 05xx..., 5xx..., +905xx..., 905xx...
 * - Returns E.164-ish without plus: 90XXXXXXXXXX (12 digits) or '' if invalid
 */
function codela_normalize_phone_tr( $phone ) : string {
    $digits = preg_replace( '/[^0-9]/', '', (string) $phone );
    if ( $digits === '' ) return '';
    // Remove leading zeros if multiple
    $digits = ltrim( $digits, '0' );

    // If starts with 90 and has 12 digits (90 + 10)
    if ( strlen( $digits ) === 12 && substr( $digits, 0, 2 ) === '90' ) {
        return $digits;
    }

    // If 10 digits and starts with 5 (GSM) or other area code, prefix 90
    if ( strlen( $digits ) === 10 ) {
        return '90' . $digits;
    }

    // If 11 digits and starts with 5xx (originally 0 removed incorrectly) - handle 0+10 case after ltrim? already stripped.
    // If still 11 digits and starts with 90? not
    if ( strlen( $digits ) === 11 && substr( $digits, 0, 1 ) === '5' ) {
        // rare: kept a leading something; fallback
        return '90' . substr( $digits, 0, 10 );
    }

    return '';
}

/**
 * Get admin edit URL for WooCommerce orders (HPOS friendly when available).
 */
function codela_get_order_admin_edit_url( $order_id ) : string {
    $order_id = (int) $order_id;
    if ( $order_id <= 0 ) return '';

    // WooCommerce helper (newer versions)
    if ( function_exists( 'wc_get_page_screen_id' ) ) {
        // no direct helper, fall through
    }

    // HPOS (Custom Order Tables) compatibility: use wc_get_container if exists
    if ( function_exists( 'wc_get_container' ) ) {
        try {
            $container = wc_get_container();
            if ( $container && $container->has( '\\Automattic\\WooCommerce\\Internal\\DataStores\\Orders\\CustomOrdersTableController' ) ) {
                $c = $container->get( '\\Automattic\\WooCommerce\\Internal\\DataStores\\Orders\\CustomOrdersTableController' );
                if ( method_exists( $c, 'custom_orders_table_usage_is_enabled' ) && $c->custom_orders_table_usage_is_enabled() ) {
                    // WooCommerce admin orders screen link
                    $url = admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $order_id );
                    return $url;
                }
            }
        } catch ( \Throwable $e ) {
            // ignore
        }
    }

    $url = get_edit_post_link( $order_id, 'raw' );
    if ( $url ) return $url;

    return admin_url( 'post.php?post=' . $order_id . '&action=edit' );
}

/**
 * codela_get_module_catalog() returns the shared module metadata list.
 *
 * Module catalog is now read from filesystem as single source:
 * @see codela_scan_local_modules()
 * @see codela_get_module_registry()
 *
 * If external code depends on this, use codela_get_module_registry().
 */


/**
 * Global helper: get locale data pack.
 *
 * @param  string|null $key     Dot-notation key, e.g. 'cargo_carriers', 'tax.vat_rates'
 * @param  mixed       $default Returned when key not found.
 * @return mixed
 */
function codela_locale( ?string $key = null, mixed $default = null ): mixed {
    return \Codela\Core\LocaleData::get( $key, $default );
}

/**
 * Global helper: get region config pack.
 */
function codela_region( ?string $key = null, mixed $default = null ): mixed {
    return \Codela\Core\RegionData::get( $key, $default );
}

/**
 * Returns the region selected in Codela General Settings.
 * Region controls behavior/config, language follows WordPress locale.
 *
 * @return string 'TR', 'EU', 'US' or 'global'
 */
function codela_get_site_region() : string {
    $gs     = get_option( 'codela_settings', [] );
    $region = is_array( $gs ) ? (string) ( $gs['region'] ?? 'global' ) : 'global';
    $region = strtoupper( trim( $region ) );

    if ( $region === 'GLOBAL' || $region === '' ) {
        return 'global';
    }

    return in_array( $region, [ 'TR', 'EU', 'US' ], true ) ? $region : 'global';
}

/**
 * Region-based content default.
 *
 * Unlike __() which follows WP locale (admin UI language),
 * This follows the site region setting when locale-specific labels are chosen.
 * (emails, WhatsApp, labels) should match where customers are,
 * not the admin's UI language preference.
 *
 * @param array  $texts  Region-keyed text map: ['TR' => '...', 'EU' => '...', 'en' => '...']
 * @param string $fallback Optional fallback if no match found.
 * @return string The text for the active region.
 */
function codela_region_default( array $texts, string $fallback = '' ) : string {
    $region = strtoupper( (string) codela_get_site_region() );

    // Exact region match first (TR, EU, US)
    if ( isset( $texts[ $region ] ) ) {
        return (string) $texts[ $region ];
    }

    // 'global' key
    if ( isset( $texts['global'] ) ) {
        return (string) $texts['global'];
    }

    // 'en' as universal fallback
    if ( isset( $texts['en'] ) ) {
        return (string) $texts['en'];
    }

    // First available value
    return $fallback !== '' ? $fallback : (string) reset( $texts );
}

/**
 * Returns locale pack code actually loaded by the plugin.
 */
function codela_get_runtime_locale() : string {
    return \Codela\Core\LocaleData::loaded_locale();
}


function codela_get_address_labels() : array {
    $region = strtoupper( (string) codela_get_site_region() );

    $labels = [
        'region_label'          => __( 'Region', 'codela-commerce-toolkit' ),
        'region_placeholder'    => __( 'Select region', 'codela-commerce-toolkit' ),
        'locality_label'        => __( 'City', 'codela-commerce-toolkit' ),
        'locality_placeholder'  => __( 'Select city', 'codela-commerce-toolkit' ),
    ];

    if ( $region === 'TR' ) {
        $labels['region_label']         = __( 'District', 'codela-commerce-toolkit' );
        $labels['region_placeholder']   = __( 'Select district', 'codela-commerce-toolkit' );
        $labels['locality_label']       = __( 'Neighborhood', 'codela-commerce-toolkit' );
        $labels['locality_placeholder'] = __( 'Select neighborhood', 'codela-commerce-toolkit' );
    } elseif ( $region === 'US' ) {
        $labels['region_label']         = __( 'State', 'codela-commerce-toolkit' );
        $labels['region_placeholder']   = __( 'Select state', 'codela-commerce-toolkit' );
        $labels['locality_label']       = __( 'City', 'codela-commerce-toolkit' );
        $labels['locality_placeholder'] = __( 'Select city', 'codela-commerce-toolkit' );
    }

    return $labels;
}



function codela_get_checkout_schema_for_region( ?string $region = null ) : array {
    if ( $region === null ) {
        $region = (string) codela_get_site_region();
    }

    $region = strtoupper( trim( (string) $region ) );
    if ( $region === '' ) {
        $region = 'GLOBAL';
    }

    $schema = [
        'type_company_label'    => __( 'Company', 'codela-commerce-toolkit' ),
        'type_individual_label' => __( 'Individual', 'codela-commerce-toolkit' ),
        'labels'                => [
            'customer_type' => __( 'Customer Type', 'codela-commerce-toolkit' ),
            'personal_id'   => __( 'Personal ID', 'codela-commerce-toolkit' ),
            'business_id'   => __( 'Business Tax ID', 'codela-commerce-toolkit' ),
            'tax_office'    => __( 'Tax Authority', 'codela-commerce-toolkit' ),
            'company_name'  => __( 'Company Name', 'codela-commerce-toolkit' ),
        ],
        'messages'              => [
            'personal_id_required' => __( 'Please enter a personal ID.', 'codela-commerce-toolkit' ),
            'personal_id_invalid'  => __( 'Personal ID looks invalid.', 'codela-commerce-toolkit' ),
            'business_id_required' => __( 'Please enter a business tax ID.', 'codela-commerce-toolkit' ),
            'business_id_invalid'  => __( 'Business tax ID looks invalid.', 'codela-commerce-toolkit' ),
            'tax_office_required'  => __( 'Tax authority is required.', 'codela-commerce-toolkit' ),
            'company_name_required'=> __( 'Company name is required.', 'codela-commerce-toolkit' ),
        ],
        'fields'                => [
            'individual' => [
                'personal_id' => [
                    // Data minimization: personal identity collection is OFF by
                    // default on new installs across every region. The region
                    // still "supports" the field (supports_personal_id below);
                    // an admin must explicitly enable it and pick a capture
                    // purpose. See P0.1 of the Identity protection plan.
                    'visible'   => false,
                    'required'  => false,
                    'label'     => __( 'Personal ID', 'codela-commerce-toolkit' ),
                    'maxlength' => 64,
                ],
                'business_id' => [
                    'visible'   => false,
                    'required'  => false,
                    'label'     => __( 'Business Tax ID', 'codela-commerce-toolkit' ),
                    'maxlength' => 64,
                ],
                'tax_office' => [
                    'visible'  => false,
                    'required' => false,
                    'label'    => __( 'Tax Authority', 'codela-commerce-toolkit' ),
                ],
                'company_name' => [
                    'visible'  => false,
                    'required' => false,
                    'label'    => __( 'Company Name', 'codela-commerce-toolkit' ),
                ],
            ],
            'company' => [
                'personal_id' => [
                    'visible'   => false,
                    'required'  => false,
                    'label'     => __( 'Personal ID', 'codela-commerce-toolkit' ),
                    'maxlength' => 64,
                ],
                'business_id' => [
                    'visible'   => true,
                    'required'  => true,
                    'label'     => __( 'Business Tax ID', 'codela-commerce-toolkit' ),
                    'maxlength' => 64,
                ],
                'tax_office' => [
                    'visible'  => false,
                    'required' => false,
                    'label'    => __( 'Tax Authority', 'codela-commerce-toolkit' ),
                ],
                'company_name' => [
                    'visible'  => true,
                    'required' => true,
                    'label'    => __( 'Company Name', 'codela-commerce-toolkit' ),
                ],
            ],
        ],
    ];

    if ( $region === 'TR' ) {
        $schema['labels']['personal_id'] = __( 'TCKN', 'codela-commerce-toolkit' );
        $schema['labels']['business_id'] = __( 'VKN', 'codela-commerce-toolkit' );
        $schema['labels']['tax_office']  = __( 'Tax Office', 'codela-commerce-toolkit' );
        $schema['labels']['company_name']= __( 'Company Name', 'codela-commerce-toolkit' );
        $schema['messages']['personal_id_required'] = __( 'Please enter TCKN.', 'codela-commerce-toolkit' );
        $schema['messages']['personal_id_invalid']  = __( 'TCKN must be 11 digits.', 'codela-commerce-toolkit' );
        $schema['messages']['business_id_required'] = __( 'VKN is required.', 'codela-commerce-toolkit' );
        $schema['messages']['business_id_invalid']  = __( 'VKN must be 10 digits.', 'codela-commerce-toolkit' );
        $schema['messages']['tax_office_required']  = __( 'Tax office is required.', 'codela-commerce-toolkit' );
        $schema['fields']['individual']['personal_id'] = [
            // Default OFF even for TR (data minimization). Preserve the TCKN
            // 11-digit constraint and label so the field behaves correctly once
            // an admin explicitly enables it with a capture purpose.
            'visible'   => false,
            'required'  => false,
            'label'     => $schema['labels']['personal_id'],
            'maxlength' => 11,
        ];
        $schema['fields']['company']['business_id'] = [
            'visible'   => true,
            'required'  => true,
            'label'     => $schema['labels']['business_id'],
            'maxlength' => 10,
        ];
        $schema['fields']['company']['tax_office'] = [
            'visible'  => true,
            'required' => true,
            'label'    => $schema['labels']['tax_office'],
        ];
    } elseif ( $region === 'EU' ) {
        $schema['labels']['personal_id'] = __( 'Personal ID / National ID', 'codela-commerce-toolkit' );
        $schema['labels']['business_id'] = __( 'VAT Number', 'codela-commerce-toolkit' );
        $schema['labels']['tax_office']  = __( 'Tax Authority', 'codela-commerce-toolkit' );
        $schema['labels']['company_name']= __( 'Company Name', 'codela-commerce-toolkit' );
        $schema['messages']['personal_id_invalid']  = __( 'Personal ID looks invalid.', 'codela-commerce-toolkit' );
        $schema['messages']['business_id_required'] = __( 'VAT number is required.', 'codela-commerce-toolkit' );
        $schema['messages']['business_id_invalid']  = __( 'VAT number looks invalid.', 'codela-commerce-toolkit' );
        $schema['fields']['individual']['personal_id']['label'] = $schema['labels']['personal_id'];
        $schema['fields']['company']['business_id']['label']    = $schema['labels']['business_id'];
    } elseif ( $region === 'US' ) {
        $schema['type_company_label']    = __( 'Business', 'codela-commerce-toolkit' );
        $schema['type_individual_label'] = __( 'Personal', 'codela-commerce-toolkit' );
        $schema['labels']['personal_id'] = __( 'Personal Tax ID / SSN', 'codela-commerce-toolkit' );
        $schema['labels']['business_id'] = __( 'Business Tax ID / EIN', 'codela-commerce-toolkit' );
        $schema['labels']['tax_office']  = __( 'Tax Authority', 'codela-commerce-toolkit' );
        $schema['labels']['company_name']= __( 'Business Name', 'codela-commerce-toolkit' );
        $schema['messages']['personal_id_invalid']  = __( 'Personal tax ID looks invalid.', 'codela-commerce-toolkit' );
        $schema['messages']['business_id_invalid']  = __( 'Business tax ID looks invalid.', 'codela-commerce-toolkit' );
        $schema['messages']['company_name_required']= __( 'Business name is required.', 'codela-commerce-toolkit' );
        $schema['fields']['individual']['personal_id']['label'] = $schema['labels']['personal_id'];
        $schema['fields']['company']['business_id']['label']    = $schema['labels']['business_id'];
        $schema['fields']['company']['company_name']['label']   = $schema['labels']['company_name'];
    } else {
        $schema['labels']['personal_id'] = __( 'Personal ID / Tax ID', 'codela-commerce-toolkit' );
        $schema['labels']['business_id'] = __( 'Company Tax ID', 'codela-commerce-toolkit' );
        $schema['labels']['tax_office']  = __( 'Tax Authority', 'codela-commerce-toolkit' );
        $schema['labels']['company_name']= __( 'Company Name', 'codela-commerce-toolkit' );
        $schema['messages']['personal_id_invalid'] = __( 'Personal ID looks invalid.', 'codela-commerce-toolkit' );
        $schema['messages']['business_id_invalid'] = __( 'Company tax ID looks invalid.', 'codela-commerce-toolkit' );
        $schema['fields']['individual']['personal_id']['label'] = $schema['labels']['personal_id'];
        $schema['fields']['company']['business_id']['label']    = $schema['labels']['business_id'];
    }

    $schema['show_personal_id']        = ! empty( $schema['fields']['individual']['personal_id']['visible'] );
    $schema['require_personal_id']     = ! empty( $schema['fields']['individual']['personal_id']['required'] );
    $schema['show_business_id']        = ! empty( $schema['fields']['company']['business_id']['visible'] );
    $schema['require_business_id']     = ! empty( $schema['fields']['company']['business_id']['required'] );
    $schema['show_tax_office']         = ! empty( $schema['fields']['company']['tax_office']['visible'] );
    $schema['require_tax_office']      = ! empty( $schema['fields']['company']['tax_office']['required'] );
    $schema['show_company_name']       = ! empty( $schema['fields']['company']['company_name']['visible'] );
    $schema['require_company_name']    = ! empty( $schema['fields']['company']['company_name']['required'] );

    // Capability vs. default separation (P0.1).
    //
    // supports_* = "this region CAN collect the field" (drives whether the
    //   admin control is offered). default_* = "the field's show/require value
    //   on a fresh install when the merchant has saved no explicit setting".
    //
    // Previously show_personal_id did double duty as both the capability gate
    // and the default, which meant a default-off field could never be enabled.
    // show_personal_id / require_personal_id now carry the *default* (off), and
    // supports_personal_id carries the capability (on). Business/tax fields keep
    // their existing conditional-on-company-type defaults.
    $schema['supports_personal_id']     = true;
    $schema['supports_business_id']     = true;
    $schema['supports_tax_office']      = ! empty( $schema['fields']['company']['tax_office']['visible'] );
    $schema['supports_company_name']    = true;
    $schema['default_show_personal_id']    = $schema['show_personal_id'];
    $schema['default_require_personal_id'] = $schema['require_personal_id'];

    $schema['show_tckn']                = $schema['show_personal_id'];
    $schema['require_tckn']             = $schema['require_personal_id'];
    $schema['show_vkn']                 = $schema['show_business_id'];
    $schema['require_vkn']              = $schema['require_business_id'];
    $schema['supports_tckn']            = $schema['supports_personal_id'];
    $schema['supports_vkn']             = $schema['supports_business_id'];
    $schema['labels']['tckn']           = $schema['labels']['personal_id'];
    $schema['labels']['vkn']            = $schema['labels']['business_id'];
    $schema['messages']['tckn_required']= $schema['messages']['personal_id_required'];
    $schema['messages']['tckn_invalid'] = $schema['messages']['personal_id_invalid'];
    $schema['messages']['vkn_required'] = $schema['messages']['business_id_required'];
    $schema['messages']['vkn_invalid']  = $schema['messages']['business_id_invalid'];

    return $schema;
}

function codela_get_checkout_schema() : array {
    return codela_get_checkout_schema_for_region( (string) codela_get_site_region() );
}

function codela_get_region_preview_data( ?string $region = null ) : array {
    if ( $region === null ) {
        $region = (string) codela_get_site_region();
    }

    $normalized = trim( (string) $region );
    $region_key = strtolower( $normalized === '' ? 'global' : $normalized );
    $region_dir = trailingslashit( CODELA_PLUGIN_DIR . 'data/regions' );
    $region_file = $region_dir . $region_key . '.php';

    if ( ! file_exists( $region_file ) ) {
        $region_key  = 'global';
        $region_file = $region_dir . 'global.php';
    }

    $region_pack = include $region_file;
    if ( ! is_array( $region_pack ) ) {
        $region_pack = [];
    }

    $schema   = codela_get_checkout_schema_for_region( $region_key );
    $address  = (array) ( $region_pack['address'] ?? [] );
    $tax      = (array) ( $region_pack['tax'] ?? [] );
    $defaults = (array) ( $region_pack['module_defaults']['cargo_tracking'] ?? [] );
    $carriers = isset( $defaults['carriers'] ) && is_array( $defaults['carriers'] ) ? $defaults['carriers'] : [];

    $levels = [];
    foreach ( (array) ( $address['levels'] ?? [] ) as $level_key ) {
        $levels[] = (string) ( $address['labels'][ $level_key ] ?? ucwords( str_replace( '_', ' ', (string) $level_key ) ) );
    }

    $company_fields = [];
    foreach ( [ 'business_id', 'tax_office', 'company_name' ] as $field_key ) {
        if ( ! empty( $schema['fields']['company'][ $field_key ]['visible'] ) ) {
            $company_fields[] = [
                'label'    => (string) ( $schema['fields']['company'][ $field_key ]['label'] ?? $schema['labels'][ $field_key ] ?? ucwords( str_replace( '_', ' ', $field_key ) ) ),
                'required' => ! empty( $schema['fields']['company'][ $field_key ]['required'] ),
            ];
        }
    }

    $individual_fields = [];
    foreach ( [ 'personal_id' ] as $field_key ) {
        if ( ! empty( $schema['fields']['individual'][ $field_key ]['visible'] ) ) {
            $individual_fields[] = [
                'label'    => (string) ( $schema['fields']['individual'][ $field_key ]['label'] ?? $schema['labels'][ $field_key ] ?? ucwords( str_replace( '_', ' ', $field_key ) ) ),
                'required' => ! empty( $schema['fields']['individual'][ $field_key ]['required'] ),
            ];
        }
    }

    return [
        'region'               => strtoupper( (string) ( $region_pack['region_code'] ?? $region_key ) ),
        'region_label'         => (string) ( $region_pack['label'] ?? strtoupper( $region_key ) ),
        'country_code'         => (string) ( $region_pack['country_code'] ?? '' ),
        'default_locale'       => (string) ( $region_pack['default_locale'] ?? '' ),
        'tax_system'           => (string) ( $tax['system'] ?? 'generic' ),
        'supports_autofill'    => ! empty( $region_pack['presets']['supports_autofill'] ),
        'postal_code_name'     => (string) ( $address['postal_code_name'] ?? __( 'Postal Code', 'codela-commerce-toolkit' ) ),
        'address_levels'       => $levels,
        'individual_fields'    => $individual_fields,
        'company_fields'       => $company_fields,
        'customer_type_labels' => [
            'individual' => (string) ( $schema['type_individual_label'] ?? __( 'Individual', 'codela-commerce-toolkit' ) ),
            'company'    => (string) ( $schema['type_company_label'] ?? __( 'Company', 'codela-commerce-toolkit' ) ),
        ],
        'carrier_count'        => count( $carriers ),
    ];
}


function codela_get_inbox_actionable_target( string $slug ) : array {
    $slug = sanitize_key( $slug );

    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Brain snapshot intentionally reads the latest actionable records via plugin-owned post meta across modules.
    switch ( $slug ) {
        case 'helpdesk':
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Brain snapshot intentionally queries the latest ticket by ticket status and last update meta.
            $tickets = get_posts([
                'post_type'      => 'codela_ticket',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'orderby'        => 'meta_value_num',
                'meta_key'       => '_ticket_last_update',
                'order'          => 'DESC',
                'fields'         => 'ids',
                'meta_query'     => [[
                    'key'     => '_ticket_status',
                    'value'   => [ 'open', 'answered' ],
                    'compare' => 'IN',
                ]],
            ]);
            if ( ! empty( $tickets[0] ) ) {
                $ticket_id = absint( $tickets[0] );
                return [
                    'id'       => $ticket_id,
                    /* translators: %d: ticket ID. */
                    'label'    => sprintf( __( 'Ticket #%d', 'codela-commerce-toolkit' ), $ticket_id ),
                    'status'   => (string) get_post_meta( $ticket_id, '_ticket_status', true ),
                    'order_id' => absint( get_post_meta( $ticket_id, '_ticket_order_id', true ) ),
                ];
            }
            break;

        case 'quote-pdf':
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Brain snapshot intentionally queries the latest new quote via stored status meta.
            $quotes = get_posts([
                'post_type'      => 'codela_quote',
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'orderby'        => 'date',
                'order'          => 'DESC',
                'fields'         => 'ids',
                'meta_query'     => [[
                    'key'   => '_quote_status',
                    'value' => 'new',
                ]],
            ]);
            if ( ! empty( $quotes[0] ) ) {
                $quote_id = absint( $quotes[0] );
                return [
                    'id'     => $quote_id,
                    /* translators: %d: quote ID. */
                    'label'  => sprintf( __( 'Quote #%d', 'codela-commerce-toolkit' ), $quote_id ),
                    'status' => (string) get_post_meta( $quote_id, '_quote_status', true ),
                ];
            }
            break;

        case 'eft-notify':
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Brain snapshot intentionally queries the latest open EFT notification via stored status meta.
            $eft_items = get_posts([
                'post_type'      => 'codela_eft',
                'post_status'    => 'private',
                'posts_per_page' => 1,
                'orderby'        => 'date',
                'order'          => 'DESC',
                'fields'         => 'ids',
                'meta_query'     => [
                    'relation' => 'OR',
                    [
                        'key'     => '_codela_status',
                        'compare' => 'NOT EXISTS',
                    ],
                    [
                        'key'   => '_codela_status',
                        'value' => 'open',
                    ],
                    [
                        'key'   => '_codela_status',
                        'value' => '',
                    ],
                ],
            ]);
            if ( ! empty( $eft_items[0] ) ) {
                $eft_id = absint( $eft_items[0] );
                return [
                    'id'       => $eft_id,
                    /* translators: %d: EFT notification ID. */
                    'label'    => sprintf( __( 'EFT #%d', 'codela-commerce-toolkit' ), $eft_id ),
                    'order_id' => absint( get_post_meta( $eft_id, '_codela_order_id', true ) ),
                    'status'   => (string) get_post_meta( $eft_id, '_codela_status', true ),
                ];
            }
            break;

        case 'fraud':
            if ( class_exists( 'WooCommerce' ) && function_exists( 'wc_get_orders' ) ) {
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Brain snapshot intentionally queries the most recent order flagged by fraud meta.
                $orders = wc_get_orders([
                    'type'       => 'shop_order',
                    'status'     => function_exists( 'codela_get_wc_order_status_keys_safe' ) ? codela_get_wc_order_status_keys_safe() : [],
                    'limit'      => 1,
                    'orderby'    => 'date',
                    'order'      => 'DESC',
                    'return'     => 'ids',
                    'meta_query' => [[
                        'key'     => '_codela_fraud_status',
                        'value'   => [ 'review', 'blocked' ],
                        'compare' => 'IN',
                    ]],
                ]);
                if ( ! empty( $orders[0] ) ) {
                    $order_id = absint( $orders[0] );
					$order    = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
					if ( ! $order ) {
						break;
					}
                    return [
                        'id'       => $order_id,
                        /* translators: %d: order ID. */
                        'label'    => sprintf( __( 'Order #%d', 'codela-commerce-toolkit' ), $order_id ),
						'status'   => (string) $order->get_meta( '_codela_fraud_status', true ),
						'score'    => (int) $order->get_meta( '_codela_fraud_score', true ),
                        'order_id' => $order_id,
                    ];
                }
            }
            break;
    }
    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_query

    return [];
}

function codela_get_inbox_quick_actions( string $slug, array $recent_ctx = [] ) : array {
    $slug = sanitize_key( $slug );
    $actions = [];
    $target  = function_exists( 'codela_get_inbox_actionable_target' ) ? codela_get_inbox_actionable_target( $slug ) : [];

    switch ( $slug ) {
        case 'cargo-tracking':
            $actions[] = [
                'type'  => 'link',
                'style' => 'primary',
                'label' => __( 'Download CSV', 'codela-commerce-toolkit' ),
                'url'   => wp_nonce_url( admin_url( 'admin-post.php?action=codela_cargo_csv_export' ), 'codela_cargo_csv_export' ),
            ];
            $actions[] = [
                'type'  => 'link',
                'style' => 'secondary',
                'label' => __( 'With shipment', 'codela-commerce-toolkit' ),
                'url'   => codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'with_cargo' ] ),
            ];
            break;

        case 'fraud':
            if ( ! empty( $target['id'] ) ) {
                $actions[] = [
                    'type'    => 'inline',
                    'style'   => 'primary',
                    'label'   => __( 'Mark clean', 'codela-commerce-toolkit' ),
                    'task'    => 'fraud_clean',
                    'payload' => [ 'order_id' => (int) $target['id'] ],
                    /* translators: %s: order label. */
                    'confirm' => sprintf( __( 'Do you want to mark %s as clean?', 'codela-commerce-toolkit' ), $target['label'] ?? __( 'Order', 'codela-commerce-toolkit' ) ),
                ];
                $actions[] = [
                    'type'    => 'inline',
                    'style'   => 'secondary',
                    'label'   => __( 'Block', 'codela-commerce-toolkit' ),
                    'task'    => 'fraud_block',
                    'payload' => [ 'order_id' => (int) $target['id'] ],
                    /* translators: %s: order label. */
                    'confirm' => sprintf( __( 'Do you want to mark %s as blocked?', 'codela-commerce-toolkit' ), $target['label'] ?? __( 'Order', 'codela-commerce-toolkit' ) ),
                ];
            }
            $actions[] = [
                'type'  => 'link',
                'style' => 'secondary',
                'label' => __( 'Under review', 'codela-commerce-toolkit' ),
                'url'   => codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'review' ] ),
            ];
            break;

        case 'quote-pdf':
            if ( ! empty( $target['id'] ) ) {
                $actions[] = [
                    'type'    => 'inline',
                    'style'   => 'primary',
                    'label'   => __( 'Approve', 'codela-commerce-toolkit' ),
                    'task'    => 'quote_approve',
                    'payload' => [ 'quote_id' => (int) $target['id'] ],
                    /* translators: %s: quote label. */
                    'confirm' => sprintf( __( 'Do you want to approve %s?', 'codela-commerce-toolkit' ), $target['label'] ?? __( 'Quote', 'codela-commerce-toolkit' ) ),
                ];
                $actions[] = [
                    'type'    => 'inline',
                    'style'   => 'secondary',
                    'label'   => __( 'Reject', 'codela-commerce-toolkit' ),
                    'task'    => 'quote_reject',
                    'payload' => [ 'quote_id' => (int) $target['id'] ],
                    /* translators: %s: quote label. */
                    'confirm' => sprintf( __( 'Do you want to reject %s?', 'codela-commerce-toolkit' ), $target['label'] ?? __( 'Quote', 'codela-commerce-toolkit' ) ),
                ];
            }
            $actions[] = [
                'type'  => 'link',
                'style' => 'secondary',
                'label' => __( 'Approved', 'codela-commerce-toolkit' ),
                'url'   => codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'approved' ] ),
            ];
            break;

        case 'helpdesk':
            if ( ! empty( $target['id'] ) ) {
                $actions[] = [
                    'type'    => 'inline',
                    'style'   => 'primary',
                    'label'   => __( 'Close latest ticket', 'codela-commerce-toolkit' ),
                    'task'    => 'helpdesk_close',
                    'payload' => [ 'ticket_id' => (int) $target['id'] ],
                    /* translators: %s: ticket label. */
                    'confirm' => sprintf( __( 'Do you want to close %s?', 'codela-commerce-toolkit' ), $target['label'] ?? __( 'Ticket', 'codela-commerce-toolkit' ) ),
                ];
            }
            $actions[] = [
                'type'  => 'link',
                'style' => 'secondary',
                'label' => __( 'Answered', 'codela-commerce-toolkit' ),
                'url'   => codela_get_brain_tab_url( $slug, [ 'status' => 'answered' ] ),
            ];
            $actions[] = [
                'type'  => 'link',
                'style' => 'secondary',
                'label' => __( 'Closed', 'codela-commerce-toolkit' ),
                'url'   => codela_get_brain_tab_url( $slug, [ 'status' => 'closed' ] ),
            ];
            break;

        case 'payment-reminder':
            $actions[] = [
                'type'  => 'form',
                'style' => 'primary',
                'label' => __( 'Run now', 'codela-commerce-toolkit' ),
                'url'   => admin_url( 'admin-post.php' ),
                'fields'=> [
                    'action'   => 'codela_payment_reminder_run_now',
                    '_wpnonce' => wp_create_nonce( 'codela_pr_run_now' ),
                ],
            ];
            $actions[] = [
                'type'  => 'link',
                'style' => 'secondary',
                'label' => __( 'Sent', 'codela-commerce-toolkit' ),
                'url'   => codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'sent' ] ),
            ];
            break;

        case 'cart-recovery':
            $actions[] = [
                'type'  => 'link',
                'style' => 'primary',
                'label' => __( 'Recovered', 'codela-commerce-toolkit' ),
                'url'   => codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'recovered' ] ),
            ];
            break;

        case 'eft-notify':
            if ( ! empty( $target['id'] ) ) {
                $actions[] = [
                    'type'    => 'inline',
                    'style'   => 'primary',
                    'label'   => __( 'Mark as processed', 'codela-commerce-toolkit' ),
                    'task'    => 'eft_process',
                    'payload' => [ 'eft_id' => (int) $target['id'] ],
                    /* translators: %s: EFT notification label. */
                    'confirm' => sprintf( __( 'Do you want to mark %s as processed?', 'codela-commerce-toolkit' ), $target['label'] ?? __( 'EFT notification', 'codela-commerce-toolkit' ) ),
                ];
            }
            $actions[] = [
                'type'  => 'link',
                'style' => 'secondary',
                'label' => __( 'With receipt', 'codela-commerce-toolkit' ),
                'url'   => codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'with_receipt' ] ),
            ];
            $actions[] = [
                'type'  => 'link',
                'style' => 'secondary',
                'label' => __( 'Without receipt', 'codela-commerce-toolkit' ),
                'url'   => codela_get_brain_tab_url( $slug, [ 'wpc_filter' => 'no_receipt' ] ),
            ];
            break;

        case 'delay-monitor':
            $actions[] = [
                'type'  => 'link',
                'style' => 'primary',
                'label' => __( 'All records', 'codela-commerce-toolkit' ),
                'url'   => codela_get_brain_tab_url( $slug ),
            ];
            break;
    }

    if ( ! empty( $recent_ctx['admin_url'] ) ) {
        array_unshift( $actions, [
            'type'  => 'link',
            'style' => 'secondary',
            'label' => __( 'Open latest record', 'codela-commerce-toolkit' ),
            'url'   => esc_url_raw( (string) $recent_ctx['admin_url'] ),
        ] );
    }

    return array_slice( array_values( $actions ), 0, 4 );
}


function codela_get_live_activity_items( int $story_limit = 5, int $timeline_limit = 12 ) : array {
    return [
        'stories'  => codela_get_recent_order_stories( $story_limit, 5 ),
        'timeline' => codela_get_recent_system_logs( $timeline_limit ),
    ];
}

function codela_get_recent_order_stories( int $limit_stories = 5, int $max_events = 5 ) : array {
    $rows = codela_get_recent_system_logs( 80 );
    if ( empty( $rows ) ) {
        return [];
    }

    $grouped = [];
    foreach ( array_reverse( $rows ) as $row ) {
        $ctx = codela_get_log_entry_context( $row );
        $order_id = absint( $ctx['order_id'] ?? 0 );
        if ( $order_id <= 0 ) {
            continue;
        }

        if ( ! isset( $grouped[ $order_id ] ) ) {
            $grouped[ $order_id ] = [
                'order_id'    => $order_id,
                'order_url'   => codela_get_order_admin_edit_url( $order_id ),
                'last_ts'     => 0,
                'last_label'  => '',
                'modules'     => [],
                'events'      => [],
            ];
        }

        $created_ts = ! empty( $row->created_at ) ? strtotime( (string) $row->created_at ) : false;
        if ( $created_ts && $created_ts > $grouped[ $order_id ]['last_ts'] ) {
            $grouped[ $order_id ]['last_ts'] = $created_ts;
            /* translators: %s: human-readable time difference. */
            $grouped[ $order_id ]['last_label'] = sprintf( __( '%s ago', 'codela-commerce-toolkit' ), human_time_diff( $created_ts, current_time( 'timestamp' ) ) );
        }

        $grouped[ $order_id ]['modules'][ sanitize_key( (string) ( $ctx['slug'] ?? $ctx['module'] ?? '' ) ) ] = (string) ( $ctx['module_label'] ?? '' );

        $event_signature = md5( wp_json_encode( [ $ctx['title'] ?? '', $ctx['message'] ?? '', $ctx['module'] ?? '', $created_ts ] ) );
        if ( isset( $grouped[ $order_id ]['events'][ $event_signature ] ) ) {
            continue;
        }

        $grouped[ $order_id ]['events'][ $event_signature ] = [
            'title'        => (string) ( $ctx['title'] ?? __( 'Event record', 'codela-commerce-toolkit' ) ),
            'message'      => (string) ( $ctx['message'] ?? '' ),
            'module_label' => (string) ( $ctx['module_label'] ?? '' ),
            'icon'         => (string) ( $ctx['icon'] ?? 'activity' ),
            'severity'     => (string) ( $ctx['severity'] ?? 'info' ),
            'created_ts'   => $created_ts ?: 0,
            'admin_url'    => (string) ( $ctx['admin_url'] ?? '' ),
        ];
    }

    if ( empty( $grouped ) ) {
        return [];
    }

    foreach ( $grouped as &$story ) {
        $story['events'] = array_values( $story['events'] );
        usort(
            $story['events'],
            static function( array $a, array $b ) : int {
                return ( $a['created_ts'] ?? 0 ) <=> ( $b['created_ts'] ?? 0 );
            }
        );
        $story['events'] = array_slice( $story['events'], -$max_events );
        $story['module_count'] = count( array_filter( $story['modules'] ) );
        $story['modules'] = array_values( array_filter( $story['modules'] ) );
    }
    unset( $story );

    $stories = array_values( $grouped );
    usort(
        $stories,
        static function( array $a, array $b ) : int {
            return ( $b['last_ts'] ?? 0 ) <=> ( $a['last_ts'] ?? 0 );
        }
    );

    return array_slice( $stories, 0, $limit_stories );
}


// System log: user_register hook removed (Live Activity removed)



function codela_get_module_meta_overrides() : array {
    // Deprecated. Module metadata now comes directly from each module.php file,
    // and localization is handled by the standard translation files.
    return [];
}

/**
 * Region-aware module preset helper.
 */
function codela_region_module_defaults( string $module_slug ) : array {
    $defaults = codela_region( 'module_defaults.' . $module_slug, [] );
    return is_array( $defaults ) ? $defaults : [];
}

function codela_region_module_default( string $module_slug, string $key, mixed $default = null ) : mixed {
    return codela_region( 'module_defaults.' . $module_slug . '.' . $key, $default );
}

/**
 * @deprecated Use codela_scan_local_modules() via ModuleRegistry.
 */
function codela_module_matches_region( string $module_slug ) : bool {
    return true;
}

/**
 * @deprecated Use Codela\Core\ModuleRegistry::instance()->all() directly.
 */
function codela_scan_local_modules() : array {
    return \Codela\Core\ModuleRegistry::instance()->all();
}

/**
 * @deprecated Use Codela\Core\ModuleRegistry::instance()->all() directly.
 */
function codela_get_module_registry() : array {
    return \Codela\Core\ModuleRegistry::instance()->all();
}

/**
 * @deprecated Use Codela\Core\ModuleRegistry::instance()->is_active( $slug ).
 */
function codela_is_module_active( $module_slug ) : bool {
    return \Codela\Core\ModuleRegistry::instance()->is_active( (string) $module_slug );
}

/**
 * @deprecated Use Codela\Core\ModuleRegistry::instance()->can_activate( $slug ).
 */
function codela_can_activate_module( $module_slug ) : bool {
    return \Codela\Core\ModuleRegistry::instance()->can_activate( (string) $module_slug );
}




function codela_module_view_exists( $module_slug, $view = 'settings' ) : bool {
    $module_slug = sanitize_key( (string) $module_slug );
    $view        = sanitize_key( (string) $view );

    if ( $module_slug === '' || $view === '' ) {
        return false;
    }

    // Standard flat path
    if ( file_exists( CODELA_PLUGIN_DIR . 'modules/' . $module_slug . '/views/' . $view . '.php' ) ) {
        return true;
    }

    // Nested child path via base_dir
    $registry = function_exists( 'codela_get_module_registry' ) ? codela_get_module_registry() : [];
    if ( ! empty( $registry[ $module_slug ]['base_dir'] ) ) {
        return file_exists( rtrim( $registry[ $module_slug ]['base_dir'], '/' ) . '/views/' . $view . '.php' );
    }

    return false;
}

function codela_get_modules_by_view( $view = 'settings', $active_only = true ) : array {
    $modules = codela_get_module_registry();
    $active_slugs = codela_get_active_modules();
    
    $slugs = $active_only ? $active_slugs : array_keys( $modules );
    
    if ( $active_only ) {
        // Settings can expose child module configuration under an active parent,
        // but operation/manage pages must only list modules explicitly enabled.
        if ( $view === 'settings' ) {
            foreach ( $active_slugs as $aslug ) {
                if ( ! empty( $modules[ $aslug ]['group'] ) && ! empty( $modules[ $aslug ]['children'] ) ) {
                    foreach ( (array) $modules[ $aslug ]['children'] as $child ) {
                        $slugs[] = sanitize_key( $child );
                    }
                }
            }
        }

        // Settings sidebar should also show locked Pro modules even when inactive.
        if ( $view === 'settings' ) {
            foreach ( $modules as $slug => $module ) {
                $type = sanitize_key( (string) ( $module['type'] ?? 'starter' ) );
                if ( in_array( $type, [ 'pro', 'business' ], true ) ) {
                    $slugs[] = sanitize_key( (string) $slug );

                    if ( ! empty( $module['parent'] ) ) {
                        $slugs[] = sanitize_key( (string) $module['parent'] );
                    }
                }
            }
        }

        $slugs = array_unique( $slugs );
    }

    $result  = [];

    foreach ( $slugs as $slug ) {
        $slug = sanitize_key( (string) $slug );
        if ( empty( $modules[ $slug ] ) ) {
            continue;
        }
        $type = sanitize_key( (string) ( $modules[ $slug ]['type'] ?? 'starter' ) );
        $allow_locked_settings_entry = (
            $view === 'settings'
            && in_array( $type, [ 'pro', 'business' ], true )
        );

        if ( $view === 'manage' && in_array( $type, [ 'pro', 'business' ], true ) && ! codela_is_pro() ) {
            continue;
        }

        $allow_group_settings_entry = false;
        if ( $view === 'settings' && ! empty( $modules[ $slug ]['group'] ) && ! empty( $modules[ $slug ]['children'] ) ) {
            foreach ( (array) $modules[ $slug ]['children'] as $child_slug ) {
                if ( codela_module_view_exists( $child_slug, $view ) ) {
                    $allow_group_settings_entry = true;
                    break;
                }
            }
        }

        if ( ! $allow_locked_settings_entry && ! $allow_group_settings_entry && ! codela_module_view_exists( $slug, $view ) ) {
            continue;
        }
        $result[ $slug ] = $modules[ $slug ];
    }

    uasort( $result, function( $a, $b ) {
        $name_a = isset( $a['name'] ) ? (string) $a['name'] : '';
        $name_b = isset( $b['name'] ) ? (string) $b['name'] : '';
        return strnatcasecmp( $name_a, $name_b );
    } );

    return $result;
}

function codela_get_settings_modules() : array {
    return codela_get_modules_by_view( 'settings', true );
}

function codela_get_manage_modules() : array {
    return codela_get_modules_by_view( 'manage', true );
}

function codela_get_module_manage_label( $slug, array $module = [] ) : string {
    if ( empty( $module ) ) {
        $module = function_exists( 'codela_get_module_meta' ) ? codela_get_module_meta( $slug ) : [];
    }

    if ( ! empty( $module['manage_label'] ) ) {
        $label = (string) $module['manage_label'];
        return function_exists( 'codela_fix_mojibake_string' ) ? (string) codela_fix_mojibake_string( $label ) : $label;
    }

    if ( function_exists( 'codela_get_module_display_meta' ) ) {
        $display = codela_get_module_display_meta( $slug );
        if ( ! empty( $display['title'] ) ) {
            $label = (string) $display['title'];
            return function_exists( 'codela_fix_mojibake_string' ) ? (string) codela_fix_mojibake_string( $label ) : $label;
        }
    }

    if ( ! empty( $module['name'] ) ) {
        $label = (string) $module['name'];
        return function_exists( 'codela_fix_mojibake_string' ) ? (string) codela_fix_mojibake_string( $label ) : $label;
    }

    $label = ucwords( str_replace( '-', ' ', sanitize_key( (string) $slug ) ) );
    return function_exists( 'codela_fix_mojibake_string' ) ? (string) codela_fix_mojibake_string( $label ) : $label;
}



/**
 * Best-effort admin UI localization for legacy module settings pages that still
 * contain hard-coded Turkish text. Keeps Turkish output untouched, but when the
 * runtime locale is English it replaces the most visible admin strings so the
 * interface stays coherent.
 */

function codela_is_woocommerce_active() {
    return class_exists( 'WooCommerce' );
}


function codela_get_icon_svg( $key ) {
    $icons = [
        'chat' => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v11H7l-3 3V4zm3 6h10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'cart' => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6h15l-2 8H8L6 6zM8 18a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm10 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zM6 6l-1-2H3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'bell' => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 7h18s-3 0-3-7zm-7 13a2 2 0 0 0 4 0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'pin'  => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s7-5.1 7-11a7 7 0 1 0-14 0c0 5.9 7 11 7 11zm0-9a2 2 0 1 0 0-4 2 2 0 0 0 0 4z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'woo'  => '<svg width="25" height="25" viewBox="0 0 64 64" aria-hidden="true"><path d="M14 18c0-6 6-10 14-10h22c8 0 14 4 14 10v28c0 6-6 10-14 10H28c-8 0-14-4-14-10V18z" fill="currentColor" opacity=".12"/><path d="M22 24h4l3 16h-4l-3-16zm20 0h4l-3 16h-4l3-16zm-10 0h4l-1 16h-4l1-16z" fill="currentColor"/></svg>',
        'b2b'  => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21V8l9-5 9 5v13H3zm4-3h10M8 11h8M8 14h8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'sms'  => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H7l-3 3V5zm4 5h8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'mail' => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16v12H4V6zm0 0l8 7 8-7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'popup'=> '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 4h16v12H4V4zm6 16h10M8 8h8M8 11h5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'shield'=>'<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2l8 4v6c0 5-3.4 9.4-8 10-4.6-.6-8-5-8-10V6l8-4z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'cookie'=>'<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 13a8 8 0 1 1-8-10c0 3 3 6 8 6v4zM8 9h.01M12 12h.01M9 14h.01M14 16h.01" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'woocommerce' => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16l-2 7H8L4 7zm4 10a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm10 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'phone'    => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.7 13.1a19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 3.61 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L7.91 9.91a16 16 0 0 0 6.18 6.18l.91-.91a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'template' => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5H6a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2v-5m-1.414-9.414a2 2 0 1 1 2.828 2.828L11.828 15H9v-2.828l8.586-8.586z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'zap'      => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'trash'    => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><polyline points="3 6 5 6 21 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/><path d="M19 6l-1 14H6L5 6M10 11v6M14 11v6M9 6V4h6v2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'book'     => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20M4 4.5A2.5 2.5 0 0 1 6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'key'      => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'activity' => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'list'     => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="8" y1="12" x2="21" y2="12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="8" y1="18" x2="21" y2="18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="3" y1="6" x2="3.01" y2="6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="3" y1="12" x2="3.01" y2="12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="3" y1="18" x2="3.01" y2="18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'flask'    => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 3h6M8 3v5l-4 9h16l-4-9V3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'truck'    => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><rect x="1" y="3" width="15" height="13" rx="1" fill="none" stroke="currentColor" stroke-width="2"/><path d="M16 8h4l3 5v3h-7V8z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><circle cx="5.5" cy="18.5" r="2.5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="18.5" cy="18.5" r="2.5" fill="none" stroke="currentColor" stroke-width="2"/></svg>',
        'receipt'  => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 2v20l3-2 2 2 2-2 2 2 2-2 3 2V2l-3 2-2-2-2 2-2-2-2 2-3-2z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><line x1="8" y1="9" x2="16" y2="9" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="8" y1="13" x2="16" y2="13" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'bell-ring'=> '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.73 21a2 2 0 0 1-3.46 0" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M2 8c0-2.2.7-4.3 2-6M22 8a10 10 0 0 0-2-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'star'     => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'send'     => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><polygon points="22 2 15 22 11 13 2 9 22 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'clipboard'=> '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" fill="none" stroke="currentColor" stroke-width="2"/><rect x="8" y="2" width="8" height="4" rx="1" fill="none" stroke="currentColor" stroke-width="2"/><line x1="8" y1="12" x2="16" y2="12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="8" y1="16" x2="12" y2="16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'users'    => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm14 10v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'settings'   => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="2"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'clock'      => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="none" stroke="currentColor" stroke-width="2"/><polyline points="12 6 12 12 16 14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'map-pin'    => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 0 1 18 0z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><circle cx="12" cy="10" r="3" fill="none" stroke="currentColor" stroke-width="2"/></svg>',
        'help-circle'=> '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="none" stroke="currentColor" stroke-width="2"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3M12 17h.01" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'refresh-cw' => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><polyline points="23 4 23 10 17 10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'whatsapp'   => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg>',
        'package'        => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M16.5 9.4l-9-5.19M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><polyline points="3.27 6.96 12 12.01 20.73 6.96" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><line x1="12" y1="22.08" x2="12" y2="12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'alert-triangle' => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><line x1="12" y1="9" x2="12" y2="13" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="12" y1="17" x2="12.01" y2="17" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'repeat'         => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><polyline points="17 1 21 5 17 9" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M3 11V9a4 4 0 0 1 4-4h14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><polyline points="7 23 3 19 7 15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M21 13v2a4 4 0 0 1-4 4H3" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'terminal'       => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><polyline points="4 17 10 11 4 5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><line x1="12" y1="19" x2="20" y2="19" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'download'       => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><polyline points="7 10 12 15 17 10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><line x1="12" y1="15" x2="12" y2="3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'box'            => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><polyline points="3.27 6.96 12 12.01 20.73 6.96" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><line x1="12" y1="22.08" x2="12" y2="12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'file'           => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><polyline points="14 2 14 8 20 8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><line x1="16" y1="13" x2="8" y2="13" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="16" y1="17" x2="8" y2="17" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'x'              => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><line x1="6" y1="6" x2="18" y2="18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
        'external-link'  => '<svg width="25" height="25" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><polyline points="15 3 21 3 21 9" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><line x1="10" y1="14" x2="21" y2="3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>',
    ];
    $svg = $icons[ $key ] ?? $icons['shield'];
    return $svg;  // ham SVG (inline)
}


/**
 * Build and print an SVG sprite (symbols) for all admin icons.
 *
 * Why: Inline SVGs with fixed width/height and mixed viewBox rules cause
 * alignment issues across different admin layouts. A <symbol>/<use> sprite
 * gives a single, stable sizing surface controlled purely by CSS.
 */
// codela_get_icon_sprite_markup() removed; old compatibility wrapper kept intentionally.

// codela_print_icon_sprite_once() removed; callers should use the new icon helpers.

/**
 * Render icon using the sprite.
 */
function codela_render_icon( $key ) {
    $key = sanitize_key( (string) $key );
    if ( $key === '' ) {
        $key = 'shield';
    }

    // Older icon aliases still render through the current mask set.
    if ( $key === 'chat' ) {
        $key = 'message-circle';
    }
    if ( $key === 'message-square' || $key === 'message-square-heart' ) {
        $key = 'message-circle';
    }
    if ( $key === 'smartphone' ) {
        $key = 'phone';
    }
    if ( $key === 'file-text' ) {
        $key = 'file';
    }

    $dash_map = [
        'settings' => 'admin-generic',
        'shield' => 'shield',
        'list' => 'list-view',
        'grid' => 'screenoptions',
        'box' => 'archive',
        'package' => 'archive',
        'truck' => 'car',
        'receipt' => 'media-text',
        'cart' => 'cart',
        'clipboard' => 'clipboard',
        'chat' => 'format-chat',
        'smartphone' => 'smartphone',
        'whatsapp' => 'format-chat',
        'phone' => 'phone',
        'mail' => 'email',
        'send' => 'email-alt',
        'users' => 'groups',
        'user' => 'admin-users',
        'key' => 'admin-network',
        'lock' => 'lock',
        'bell' => 'bell',
        'bell-ring' => 'bell',
        'brain' => 'superhero',
        'star' => 'star-filled',
        'trash' => 'trash',
        'download' => 'download',
        'file' => 'media-document',
        'x' => 'no',
        'external-link' => 'external',
        'upload' => 'upload',
        'refresh-cw' => 'update',
        'repeat' => 'update',
        'clock' => 'clock',
        'map-pin' => 'location',
        'help-circle' => 'editor-help',
        'alert-triangle' => 'warning',
        'terminal' => 'editor-code',
        'template' => 'welcome-widgets-menus',
        'flask' => 'admin-tools',
        'book' => 'book',
        'activity' => 'chart-area',
        'zap' => 'lightbulb',
        'inbox' => 'email',
        'life-buoy' => 'editor-help',
        'message-circle' => 'format-chat',
        'check' => 'yes',
    ];

    $dash = isset( $dash_map[ $key ] ) ? $dash_map[ $key ] : 'marker';

    // Modern icons are rendered via CSS masks: .codela-i-{key}
    // Dashicons are kept as a robust fallback when CSS masks are unsupported.
    return '<span class="codela-icon codela-i-' . esc_attr( $key ) . '" aria-hidden="true">'
        . '<span class="codela-icon-fallback dashicons dashicons-' . esc_attr( $dash ) . '" aria-hidden="true"></span>'
        . '</span>';
}

function codela_get_svg_kses_allowed(): array {
    return [
        'svg'      => [
            'aria-hidden'      => true,
            'aria-label'       => true,
            'class'            => true,
            'fill'             => true,
            'focusable'        => true,
            'height'           => true,
            'role'             => true,
            'stroke'           => true,
            'stroke-linecap'   => true,
            'stroke-linejoin'  => true,
            'stroke-width'     => true,
            'viewBox'          => true,
            'viewbox'          => true,
            'width'            => true,
            'xmlns'            => true,
        ],
        'g'        => [
            'fill'             => true,
            'stroke'           => true,
            'stroke-linecap'   => true,
            'stroke-linejoin'  => true,
            'stroke-width'     => true,
            'transform'        => true,
        ],
        'path'     => [
            'clip-rule'        => true,
            'd'                => true,
            'fill'             => true,
            'fill-rule'        => true,
            'stroke'           => true,
            'stroke-linecap'   => true,
            'stroke-linejoin'  => true,
            'stroke-width'     => true,
            'transform'        => true,
        ],
        'circle'   => [
            'cx'               => true,
            'cy'               => true,
            'fill'             => true,
            'r'                => true,
            'stroke'           => true,
            'stroke-width'     => true,
        ],
        'rect'     => [
            'fill'             => true,
            'height'           => true,
            'rx'               => true,
            'ry'               => true,
            'stroke'           => true,
            'stroke-width'     => true,
            'width'            => true,
            'x'                => true,
            'y'                => true,
        ],
        'line'     => [
            'stroke'           => true,
            'stroke-linecap'   => true,
            'stroke-linejoin'  => true,
            'stroke-width'     => true,
            'x1'               => true,
            'x2'               => true,
            'y1'               => true,
            'y2'               => true,
        ],
        'polyline' => [
            'fill'             => true,
            'points'           => true,
            'stroke'           => true,
            'stroke-linecap'   => true,
            'stroke-linejoin'  => true,
            'stroke-width'     => true,
        ],
        'polygon'  => [
            'fill'             => true,
            'points'           => true,
            'stroke'           => true,
            'stroke-linecap'   => true,
            'stroke-linejoin'  => true,
            'stroke-width'     => true,
        ],
        'title'    => [],
    ];
}

function codela_capture_output( callable $callback ): string {
    $level = ob_get_level();

    ob_start();

    try {
        $callback();

        // Flush buffers opened by the callback into this helper's buffer.
        while ( ob_get_level() > $level + 1 ) {
            ob_end_flush();
        }

        $output = (string) ob_get_clean();
    } catch ( \Throwable $e ) {
        while ( ob_get_level() > $level ) {
            ob_end_clean();
        }

        throw $e;
    }

    return $output;
}

/**
 * @return array<int,array<string,mixed>>
 */
function &codela_inline_asset_capture_stack(): array {
    static $stack = [];
    return $stack;
}

/**
 * Capture markup and inline assets without serializing script/style tags into HTML.
 *
 * @return array{html:string,assets:array<int,array<string,mixed>>}
 */
function codela_capture_output_with_assets( callable $callback ): array {
    $stack   =& codela_inline_asset_capture_stack();
    $stack[] = [];

    try {
        $html   = codela_capture_output( $callback );
        $assets = array_pop( $stack );
    } catch ( \Throwable $e ) {
        array_pop( $stack );
        throw $e;
    }

    return [
        'html'   => $html,
        'assets' => is_array( $assets ) ? $assets : [],
    ];
}

function codela_enqueue_inline_style( string $handle, string $css ): void {
    $handle = sanitize_key( $handle );
    $css    = trim( wp_strip_all_tags( wp_check_invalid_utf8( str_replace( "\0", '', $css ) ), false ) );
    if ( '' === $handle || '' === $css ) {
        return;
    }

    $capture_stack =& codela_inline_asset_capture_stack();
    if ( ! empty( $capture_stack ) ) {
        $capture_stack[ array_key_last( $capture_stack ) ][] = [
            'type'    => 'style',
            'handle'  => $handle,
            'content' => $css,
        ];
        return;
    }

    if ( ! wp_style_is( $handle, 'registered' ) ) {
        wp_register_style( $handle, false, [], defined( 'CODELA_VERSION' ) ? CODELA_VERSION : null );
    }

    // Keep view-specific CSS inside WordPress' style queue instead of printing raw style tags.
    wp_enqueue_style( $handle );
    wp_add_inline_style( $handle, $css );

    wp_print_styles( [ $handle ] );
}

function codela_enqueue_inline_script( string $handle, string $script, array $deps = [ 'jquery' ] ): void {
    $handle = sanitize_key( $handle );
    $script = trim( str_replace( '</', '<\/', wp_check_invalid_utf8( str_replace( "\0", '', $script ) ) ) );
    if ( '' === $handle || '' === $script ) {
        return;
    }

    $deps = array_values( array_filter( array_map( 'sanitize_key', $deps ) ) );

    $capture_stack =& codela_inline_asset_capture_stack();
    if ( ! empty( $capture_stack ) ) {
        $capture_stack[ array_key_last( $capture_stack ) ][] = [
            'type'    => 'script',
            'handle'  => $handle,
            'content' => $script,
            'deps'    => $deps,
        ];
        return;
    }

    if ( ! wp_script_is( $handle, 'registered' ) ) {
        wp_register_script( $handle, false, $deps, defined( 'CODELA_VERSION' ) ? CODELA_VERSION : null, true );
    }

    // Keep view-specific JavaScript inside WordPress' script queue instead of printing raw script tags.
    // This is executable source, not a JavaScript string. Callers encode dynamic values at source; esc_js() would corrupt the program.
    wp_enqueue_script( $handle );
    wp_add_inline_script( $handle, $script, 'after' );

    wp_print_scripts( [ $handle ] );
}

/**
 * @param array<int,array<string,mixed>> $assets Captured inline asset definitions.
 */
function codela_print_captured_inline_assets( array $assets ): void {
    foreach ( $assets as $asset ) {
        if ( ! is_array( $asset ) ) {
            continue;
        }

        $type    = sanitize_key( (string) ( $asset['type'] ?? '' ) );
        $handle  = sanitize_key( (string) ( $asset['handle'] ?? '' ) );
        $content = (string) ( $asset['content'] ?? '' );

        if ( 'style' === $type ) {
            codela_enqueue_inline_style( $handle, $content );
        } elseif ( 'script' === $type ) {
            $deps = is_array( $asset['deps'] ?? null ) ? $asset['deps'] : [ 'jquery' ];
            codela_enqueue_inline_script( $handle, $content, $deps );
        }
    }
}

/**
 * Return the translated label for a template recipient type.
 *
 * @param string $audience Recipient type, either "customer" or "admin".
 * @return string
 */
function codela_get_template_audience_label( $audience ) {
    $audience = sanitize_key( (string) $audience );

    switch ( $audience ) {
        case 'customer':
            return __( 'Customer', 'codela-commerce-toolkit' );
        case 'admin':
            return __( 'Admin', 'codela-commerce-toolkit' );
        default:
            return '';
    }
}

/**
 * Render a compact recipient badge for notification/message templates.
 *
 * @param string $audience Recipient type, either "customer" or "admin".
 * @return string
 */
function codela_render_template_audience_badge( $audience ) {
    $audience = sanitize_key( (string) $audience );
    $label    = codela_get_template_audience_label( $audience );

    if ( '' === $label ) {
        return '';
    }

    $text = sprintf(
        /* translators: %s: recipient label. */
        __( 'Recipient: %s', 'codela-commerce-toolkit' ),
        $label
    );

    return '<span class="cdl-template-audience cdl-template-audience--' . esc_attr( $audience ) . '">' . esc_html( $text ) . '</span>';
}

/**
 * Render a single low-emphasis variable list for a settings page.
 *
 * @param array $tokens Template variable tokens.
 * @return string
 */
function codela_render_template_variables_list( $tokens ) {
    $tokens = array_values( array_filter( array_map( 'strval', (array) $tokens ) ) );

    if ( empty( $tokens ) ) {
        return '';
    }

    $html  = '<div class="cdl-template-vars">';
    $html .= '<span class="cdl-template-vars__label">' . esc_html__( 'Available variables:', 'codela-commerce-toolkit' ) . '</span>';
    $html .= '<span class="cdl-template-vars__codes">';

    foreach ( $tokens as $token ) {
        $html .= '<code>' . esc_html( $token ) . '</code>';
    }

    $html .= '</span></div>';

    return $html;
}

/**
 * Shared CSS for Codela boxes on the order detail page.
 * Printed once (via static flag).
 */


/**
 * Convert a task accent color into a soft icon background.
 *
 * Accepts common plugin CSS vars and hex/rgb(a) colors.
 */
function codela_get_soft_color_background( $color, $alpha = 0.10 ) {
    $color = trim( (string) $color );
    $alpha = max( 0, min( 1, (float) $alpha ) );

    if ( $color === '' ) {
        return 'rgba(0,113,227,0.10)';
    }

    $var_map = [
        'var(--cdl-blue)'   => [   0, 113, 227 ],
        'var(--cdl-green)'  => [  52, 199,  89 ],
        'var(--cdl-red)'    => [ 255,  59,  48 ],
        'var(--cdl-orange)' => [ 245, 109,  13 ],
        'var(--cdl-purple)' => [ 175,  82, 222 ],
    ];

    if ( isset( $var_map[ $color ] ) ) {
        [ $r, $g, $b ] = $var_map[ $color ];
        return sprintf( 'rgba(%d,%d,%d,%.2f)', $r, $g, $b, $alpha );
    }

    if ( preg_match( '/^#([0-9a-f]{3})$/i', $color, $m ) ) {
        $hex = strtolower( $m[1] );
        $r   = hexdec( str_repeat( $hex[0], 2 ) );
        $g   = hexdec( str_repeat( $hex[1], 2 ) );
        $b   = hexdec( str_repeat( $hex[2], 2 ) );
        return sprintf( 'rgba(%d,%d,%d,%.2f)', $r, $g, $b, $alpha );
    }

    if ( preg_match( '/^#([0-9a-f]{6})$/i', $color, $m ) ) {
        $hex = strtolower( $m[1] );
        $r   = hexdec( substr( $hex, 0, 2 ) );
        $g   = hexdec( substr( $hex, 2, 2 ) );
        $b   = hexdec( substr( $hex, 4, 2 ) );
        return sprintf( 'rgba(%d,%d,%d,%.2f)', $r, $g, $b, $alpha );
    }

    if ( preg_match( '/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})(?:\s*,\s*[0-9.]+)?\s*\)$/i', $color, $m ) ) {
        $r = max( 0, min( 255, (int) $m[1] ) );
        $g = max( 0, min( 255, (int) $m[2] ) );
        $b = max( 0, min( 255, (int) $m[3] ) );
        return sprintf( 'rgba(%d,%d,%d,%.2f)', $r, $g, $b, $alpha );
    }

    return 'rgba(0,0,0,0.05)';
}


// Admin UI helpers
require_once __DIR__ . '/admin-ui.php';


/**
 * Blocks Checkout (Additional Checkout Fields) helpers
 * Requires WooCommerce 8.9+ for woocommerce_register_additional_checkout_field().
 */
function codela_remove_order_fields_from_admin_shipping( $fields, $order = null, $context = 'edit' ) {
    if ( ! is_array( $fields ) ) {
        return $fields;
    }

    foreach ( $fields as $key => $field ) {
        $field_id = is_array( $field ) ? (string) ( $field['id'] ?? '' ) : '';
        $is_codela_order_field = 0 === strpos( (string) $key, 'codela/' )
            && 0 === strpos( $field_id, '_wc_other/codela/' );

        if ( $is_codela_order_field ) {
            unset( $fields[ $key ] );
        }
    }

    return $fields;
}
add_filter( 'woocommerce_admin_shipping_fields', 'codela_remove_order_fields_from_admin_shipping', 100, 3 );

function codela_register_additional_checkout_field( array $args ) : void {
    if ( ! did_action( 'init' ) ) {
        return;
    }

    if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
        return;
    }

    // Ensure id exists.
    if ( empty( $args['id'] ) ) {
        return;
    }

    $label = trim( wp_strip_all_tags( (string) ( $args['label'] ?? '' ) ) );
    if ( '' === $label ) {
        $id_parts      = explode( '/', (string) $args['id'] );
        $label_source  = end( $id_parts );
        $args['label'] = ucwords( str_replace( [ '-', '_' ], ' ', (string) $label_source ) );
    } else {
        $args['label'] = $label;
    }

    if ( isset( $args['options'] ) && is_array( $args['options'] ) ) {
        foreach ( $args['options'] as &$option ) {
            if ( ! is_array( $option ) ) {
                continue;
            }
            $option_label = trim( wp_strip_all_tags( (string) ( $option['label'] ?? '' ) ) );
            if ( '' === $option_label ) {
                $option['label'] = ucwords( str_replace( [ '-', '_' ], ' ', (string) ( $option['value'] ?? '' ) ) );
            } else {
                $option['label'] = $option_label;
            }
        }
        unset( $option );
    }

    // WooCommerce 8.6+ validates allowed HTML attributes. Remove attributes that trigger notices.
    if ( isset( $args['attributes'] ) && is_array( $args['attributes'] ) ) {
        foreach ( array( 'inputmode', 'maxlength', 'placeholder' ) as $bad_key ) {
            if ( array_key_exists( $bad_key, $args['attributes'] ) ) {
                unset( $args['attributes'][ $bad_key ] );
            }
        }
        // Normalize empty attributes.
        if ( empty( $args['attributes'] ) ) {
            unset( $args['attributes'] );
        }
    }

    woocommerce_register_additional_checkout_field( $args );
}

/**
 * Safely read an Additional Checkout Field value from an order.
 * Uses CheckoutFields service when available (recommended by Woo).
 */
function codela_get_additional_checkout_field_value( string $field_id, $order, string $location = 'other' ) {
    if ( ! $order || ! is_object( $order ) ) {
        return null;
    }

    // Preferred: Blocks CheckoutFields service.
    if ( class_exists( '\\Automattic\\WooCommerce\\Blocks\\Package' ) && class_exists( '\\Automattic\\WooCommerce\\Blocks\\Domain\\Services\\CheckoutFields' ) ) {
        try {
			$container = \Automattic\WooCommerce\Blocks\Package::container();
			$svc = $container->get( \Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields::class );
            if ( $svc && method_exists( $svc, 'get_field_from_object' ) ) {
                return $svc->get_field_from_object( $field_id, $order, $location );
            }
        } catch ( \Throwable $e ) {
            // Fallback to direct meta below.
        }
    }

    // Fallback: direct order meta.
    if ( method_exists( $order, 'get_meta' ) ) {
        return $order->get_meta( $field_id, true );
    }

    return null;
}

/**
 * Return the single checkout-order request hook used by the installed Blocks
 * package. Hooking every historical alias would execute callbacks two or three
 * times on modern WooCommerce because it still fires deprecated aliases.
 */
function codela_blocks_checkout_update_order_hook(): string {
    $blocks_version = '';
    $package_class  = '\Automattic\WooCommerce\Blocks\Package';

    if ( class_exists( $package_class ) && method_exists( $package_class, 'get_version' ) ) {
        try {
            $blocks_version = (string) $package_class::get_version();
        } catch ( \Throwable $e ) {
            $blocks_version = '';
        }
    }

    if ( '' !== $blocks_version ) {
        if ( version_compare( $blocks_version, '6.3.0', '<' ) ) {
            return '__experimental_woocommerce_blocks_checkout_update_order_from_request';
        }
        if ( version_compare( $blocks_version, '7.2.0', '<' ) ) {
            return 'woocommerce_blocks_checkout_update_order_from_request';
        }
    } elseif ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '7.2.0', '<' ) ) {
        // Embedded Blocks in supported Woo 6.x releases uses the intermediate
        // non-experimental hook.
        return 'woocommerce_blocks_checkout_update_order_from_request';
    }

    return 'woocommerce_store_api_checkout_update_order_from_request';
}

/**
 * Returns the required license tier for a module slug.
 * Reads the 'type' field from the module registry and falls back to the
 * packaged-module manifest when premium source files are absent from Free.
 * Returns 'starter', 'pro', or 'business'.
 */
function codela_required_tier_for_module( string $slug ) : string {
    $slug     = sanitize_key( $slug );
    $registry = function_exists( 'codela_get_module_registry' ) ? codela_get_module_registry() : [];
    $mod      = $registry[ $slug ] ?? null;

    if ( is_array( $mod ) ) {
        $type = sanitize_key( (string) ( $mod['type'] ?? 'starter' ) );
    } else {
        // Freemius removes premium-only directories from the WordPress.org
        // package. Keep their tiers available to shared Free screens so a
        // missing runtime is shown as Pro rather than as an inactive Free tool.
        $packaged_tiers = [
            'payment-reminder'  => 'pro',
            'cart-recovery'     => 'pro',
            'checkout-pro'      => 'pro',
            'accounting-export' => 'pro',
            'invoice-pdf'       => 'pro',
            'quote-pdf'         => 'pro',
            'marketplace-sync'  => 'pro',
            'sms'               => 'pro',
            'whatsapp'          => 'pro',
            'review-request'    => 'pro',
            'delay-monitor'     => 'pro',
        ];
        $packaged_tiers = (array) apply_filters( 'codela_packaged_module_tiers', $packaged_tiers );
        $type           = sanitize_key( (string) ( $packaged_tiers[ $slug ] ?? 'starter' ) );
    }

    if ( $type === 'business' ) return 'business';
    if ( $type === 'pro' )      return 'pro';
    return 'starter';
}

/**
 * Format phone number for Turkey (international format).
 * Handles various input formats and normalizes to +90XXXXXXXXXX.
 * 
 * @param string $phone Raw phone number
 * @return string|false Formatted phone number or false if invalid
 */
function codela_format_phone_number( $phone ) {
    $raw    = trim( (string) $phone );
    $digits = preg_replace( '/[^0-9]/', '', $raw );
    if ( empty( $digits ) ) return false;

    if ( substr( $raw, 0, 1 ) === '+' && strlen( $digits ) >= 8 ) {
        return '+' . $digits;
    }

    if ( substr( $digits, 0, 2 ) === '00' && strlen( $digits ) > 8 ) {
        return '+' . substr( $digits, 2 );
    }

    // 10 digits starting with 5 -> +905XXXXXXXXX
    if ( strlen( $digits ) === 10 && substr( $digits, 0, 1 ) === '5' ) {
        return '+90' . $digits;
    }
    
    // 11 digits starting with 05 -> +905XXXXXXXXX
    if ( strlen( $digits ) === 11 && substr( $digits, 0, 2 ) === '05' ) {
        return '+90' . substr( $digits, 1 );
    }
    
    // 12 digits starting with 90 -> +90XXXXXXXXXX
    if ( strlen( $digits ) === 12 && substr( $digits, 0, 2 ) === '90' ) {
        return '+' . $digits;
    }

    $country = '';
    if ( function_exists( 'WC' ) && WC() && isset( WC()->countries ) && method_exists( WC()->countries, 'get_base_country' ) ) {
        $country = (string) WC()->countries->get_base_country();
    }
    if ( '' === $country ) {
        $country = (string) get_option( 'woocommerce_default_country', '' );
        $country = strtoupper( strtok( $country, ':' ) ?: $country );
    }

    $country_codes = [
        'TR' => '90',
        'US' => '1',
        'CA' => '1',
        'GB' => '44',
        'DE' => '49',
        'FR' => '33',
        'NL' => '31',
        'BE' => '32',
        'AT' => '43',
        'CH' => '41',
        'IT' => '39',
        'ES' => '34',
        'PT' => '351',
        'IE' => '353',
        'DK' => '45',
        'SE' => '46',
        'NO' => '47',
        'FI' => '358',
        'PL' => '48',
        'RO' => '40',
        'BG' => '359',
        'GR' => '30',
        'CY' => '357',
        'AE' => '971',
        'SA' => '966',
        'QA' => '974',
        'KW' => '965',
    ];

    $country_code = $country_codes[ strtoupper( $country ) ] ?? '';
    if ( '' !== $country_code ) {
        return '+' . $country_code . ltrim( $digits, '0' );
    }

    // Last resort: preserve the previous behavior for explicitly international-looking values.
    return strlen( $digits ) >= 11 ? '+' . $digits : false;
}

// =============================================================================
// Freemius access helpers and premium-availability guards.
// =============================================================================

/**
 * Freemius SDK availability and access checks.
 */
function codela_fs_loaded(): bool {
    return function_exists( 'codela_fs' ) && codela_fs() !== null;
}

/**
 * Usage notes for premium access checks:
 *
 * 1. Freemius SDK must exist physically.
 * 2. codela_fs() must initialize successfully.
 * 3. can_use_premium_code() must return true.
 * 3. can_use_premium_code() must return true.
 *
 * If any layer fails, premium-only code must stay disabled.
 */
function codela_is_pro(): bool {
    if ( ! function_exists( 'codela_fs' ) ) {
        return (bool) apply_filters( 'codela_has_pro_access', false );
    }

    $fs = codela_fs();
    if ( ! $fs || ! is_object( $fs ) || ! method_exists( $fs, 'can_use_premium_code' ) ) {
        return (bool) apply_filters( 'codela_has_pro_access', false );
    }

    $has_access = (bool) $fs->can_use_premium_code();
    return (bool) apply_filters( 'codela_has_pro_access', $has_access );
}

/**
 * Whether the current license may use a module tier, even when its premium
 * source directory is intentionally absent from the Free package.
 */
function codela_can_use_module_tier( string $slug ): bool {
    $tier = codela_required_tier_for_module( $slug );
    if ( 'starter' === $tier ) {
        return true;
    }

    if ( codela_is_pro() ) {
        return true;
    }

    $license = function_exists( 'codela_license' ) ? codela_license() : null;
    return (bool) ( $license && method_exists( $license, 'can' ) && $license->can( sanitize_key( $slug ) ) );
}

/**
 * Module-level premium gating helper.
 */
function codela_module_requires_pro( string $slug ): bool {
    return 'pro' === codela_required_tier_for_module( $slug );
}

/**
 * Upsell banner visibility helper.
 *
 * Free users may see upgrade CTAs when premium access is unavailable.
 * Freemius SDK state is checked before any premium assumption is made.
 * Pro users are allowed through only after the access guard passes.
 *
 * Usage:
 *   codela_render_upsell_banner( $current_tab );
 *
 * @param string $slug Module slug.
 */
function codela_render_upsell_banner( string $slug ): void {
    // Premium users only.
    if ( codela_is_pro() ) {
        return;
    }

    // Only continue when the target module is known.
    if ( ! codela_module_requires_pro( $slug ) ) {
        return;
    }

    // Module-specific fallback guard.
    $registry = \Codela\Core\ModuleRegistry::instance();
    $mod      = $registry->get( $slug );
    $mod_name = ! empty( $mod['name'] ) ? (string) $mod['name'] : ucfirst( $slug );

    $upgrade_url = codela_get_upgrade_url( $slug );

    ?>
    <div class="cdl-upgrade-banner" role="region" aria-label="<?php esc_attr_e( 'Pro Upgrade', 'codela-commerce-toolkit' ); ?>">
        <div class="cdl-upgrade-banner__glow" aria-hidden="true"></div>

        <div class="cdl-upgrade-banner__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
            </svg>
        </div>

        <div class="cdl-upgrade-banner__body">
            <div class="cdl-upgrade-banner__top">
                <span class="cdl-upgrade-banner__badge">PRO</span>
                <strong class="cdl-upgrade-banner__title">
                    <?php echo esc_html( $mod_name ); ?>
                </strong>
            </div>
            <p class="cdl-upgrade-banner__desc">
                <?php
                printf(
                    /* translators: %s: module name */
                    esc_html__( 'This module requires a Codela Pro license. Upgrade to Pro to unlock %s and all other Pro features instantly.', 'codela-commerce-toolkit' ),
                    '<strong>' . esc_html( $mod_name ) . '</strong>'
                );
                ?>
            </p>
        </div>

        <div class="cdl-upgrade-banner__actions">
            <a href="<?php echo esc_url( $upgrade_url ); ?>"
               class="cdl-upgrade-banner__cta"
               target="_blank"
               rel="noopener noreferrer">
                <?php esc_html_e( 'Upgrade to Pro', 'codela-commerce-toolkit' ); ?>
                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
            </a>
            <a href="<?php echo esc_url( $upgrade_url ); ?>"
               class="cdl-upgrade-banner__link"
               target="_blank"
               rel="noopener noreferrer">
                <?php esc_html_e( 'Compare Plans', 'codela-commerce-toolkit' ); ?>
            </a>
        </div>
    </div>
    <?php
}

function codela_get_upgrade_url( string $slug = '' ) : string {
    $upgrade_url = defined( 'CODELA_UPGRADE_URL' ) ? (string) CODELA_UPGRADE_URL : 'https://codela.dev';

    if ( function_exists( 'codela_fs' ) ) {
        $fs = codela_fs();
        if ( $fs && is_object( $fs ) && method_exists( $fs, 'get_upgrade_url' ) ) {
            $upgrade_url = (string) $fs->get_upgrade_url();
        }
    }

    return (string) apply_filters( 'codela_upgrade_url', $upgrade_url, $slug );
}

function codela_group_has_visible_children( string $slug ) : bool {
    $registry = function_exists( 'codela_get_module_registry' ) ? codela_get_module_registry() : [];
    $group    = $registry[ $slug ] ?? [];

    if ( empty( $group['children'] ) || ! is_array( $group['children'] ) ) {
        return false;
    }

    foreach ( $group['children'] as $child_slug ) {
        $child_slug = sanitize_key( (string) $child_slug );
        if ( isset( $registry[ $child_slug ] ) && codela_module_view_exists( $child_slug, 'settings' ) ) {
            return true;
        }
    }

    return false;
}

function codela_render_group_upsell_page( string $group_slug ) : void {
    $registry = function_exists( 'codela_get_module_registry' ) ? codela_get_module_registry() : [];
    $group    = $registry[ $group_slug ] ?? [];

    $title = ! empty( $group['name'] ) ? (string) $group['name'] : ucwords( str_replace( '-', ' ', $group_slug ) );
    $desc  = ! empty( $group['desc'] ) ? (string) $group['desc'] : '';
    $children = [];

    foreach ( (array) ( $group['children'] ?? [] ) as $child_slug ) {
        $child_slug = sanitize_key( (string) $child_slug );
        $child      = $registry[ $child_slug ] ?? [];
        if ( empty( $child ) ) {
            continue;
        }

        $children[] = [
            'name' => ! empty( $child['name'] ) ? (string) $child['name'] : ucwords( str_replace( '-', ' ', $child_slug ) ),
            'desc' => ! empty( $child['desc'] ) ? (string) $child['desc'] : '',
        ];
    }

    $upgrade_url = codela_get_upgrade_url( $group_slug );
    ?>
    <div class="codela-card" style="padding:24px;">
        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;">
            <div style="max-width:760px;">
                <span class="codela-badge codela-badge-pro" style="margin-bottom:10px;display:inline-flex;">PRO</span>
                <h2 style="margin:0 0 8px;font-size:22px;line-height:1.2;"><?php echo esc_html( $title ); ?></h2>
                <?php if ( $desc !== '' ) : ?>
                    <p style="margin:0;color:var(--text-2);font-size:14px;"><?php echo esc_html( $desc ); ?></p>
                <?php endif; ?>
            </div>
            <div>
                <a href="<?php echo esc_url( $upgrade_url ); ?>" class="codela-btn" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e( 'Upgrade to Pro', 'codela-commerce-toolkit' ); ?>
                </a>
            </div>
        </div>

        <?php if ( ! empty( $children ) ) : ?>
            <div style="margin-top:22px;">
                <strong style="display:block;margin-bottom:12px;"><?php esc_html_e( 'Included Pro Modules', 'codela-commerce-toolkit' ); ?></strong>
                <div style="display:grid;gap:12px;">
                    <?php foreach ( $children as $child ) : ?>
                        <div style="padding:14px 16px;border:1px solid rgba(0,0,0,0.08);border-radius:14px;background:rgba(8,102,254,0.03);">
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
                                <strong><?php echo esc_html( $child['name'] ); ?></strong>
                                <span class="codela-badge codela-badge-pro">PRO</span>
                            </div>
                            <?php if ( $child['desc'] !== '' ) : ?>
                                <p style="margin:8px 0 0;color:var(--text-2);font-size:13px;"><?php echo esc_html( $child['desc'] ); ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

function codela_webhooks_default_settings(): array {
    return [
        'flows' => [],
    ];
}

function codela_webhooks_available_events(): array {
    if ( class_exists( '\Codela\Modules\Webhooks\Module' ) ) {
        $events = \Codela\Modules\Webhooks\Module::get_flat_event_map();
        $map    = [];

        foreach ( $events as $event_key => $event ) {
            $map[ $event_key ] = (string) ( $event['label'] ?? $event_key );
        }

        return $map;
    }

    return [];
}

function codela_webhooks_get_settings(): array {
    $raw = get_option( 'codela_webhooks_settings', null );
    $raw = codela_b64_unserialize( $raw );
    if ( ! is_array( $raw ) ) {
        $raw = [];
    }

    $settings = array_merge( codela_webhooks_default_settings(), $raw );
    $settings['flows'] = is_array( $settings['flows'] ?? null ) ? array_values( $settings['flows'] ) : [];
    return $settings;
}

function codela_webhooks_get_logs(): array {
    $raw = get_option( 'codela_webhooks_logs', [] );

    if ( is_string( $raw ) && $raw !== '' ) {
        $decoded = json_decode( $raw, true );
        return is_array( $decoded ) ? array_values( $decoded ) : [];
    }

    $raw = codela_b64_unserialize( $raw );
    return is_array( $raw ) ? array_values( $raw ) : [];
}

function codela_webhooks_save_logs( array $logs ): bool {
    return (bool) update_option( 'codela_webhooks_logs', wp_json_encode( array_values( $logs ) ), false );
}

function codela_webhooks_append_log( array $entry ): void {
    $logs    = codela_webhooks_get_logs();
    $logs[]  = $entry;
    $logs    = array_slice( $logs, -50 );
    codela_webhooks_save_logs( $logs );
}

function codela_webhooks_build_envelope( string $event, array $payload = [] ): array {
    return array_merge(
        [
            'version'   => '1.0',
            'event'     => $event,
            'timestamp' => wp_date( DATE_ATOM ),
            'site'      => [
                'url'  => home_url( '/' ),
                'name' => get_bloginfo( 'name' ),
            ],
            'meta'      => [
                'source' => 'codela',
                'module' => 'webhooks',
            ],
        ],
        $payload
    );
}

function codela_webhooks_is_active(): bool {
    return function_exists( 'codela_is_module_active' ) && codela_is_module_active( 'webhooks' );
}

function codela_canvas_handles( string $event ): bool {
    if ( ! class_exists( '\Codela\Modules\Webhooks\Module' ) ) {
        return false;
    }

    return \Codela\Modules\Webhooks\Module::canvas_handles( $event );
}

function codela_webhooks_order_payload( \WC_Order $order ): array {
    return [
        'id'       => $order->get_id(),
        'number'   => $order->get_order_number(),
        'status'   => $order->get_status(),
        'total'    => (string) $order->get_total(),
        'currency' => $order->get_currency(),
    ];
}

function codela_webhooks_customer_payload( \WC_Order $order ): array {
    return [
        'id'    => $order->get_customer_id(),
        'email' => $order->get_billing_email(),
        'name'  => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
        'phone' => $order->get_billing_phone(),
    ];
}

function codela_webhooks_dispatch( string $event, array $payload = [] ): void {
    if ( ! class_exists( '\Codela\Modules\Webhooks\Module' ) ) {
        return;
    }

    \Codela\Modules\Webhooks\Module::dispatch( $event, $payload );
}

/**
 * Check whether a customer has granted consent for a given outbound channel.
 *
 * Reads `_codela_comm_email` / `_codela_comm_sms` / `_codela_comm_whatsapp`
 * meta captured by the KVKK / privacy-consent module. Modules that send
 * marketing-style messages (cart recovery, payment reminders, review
 * requests) MUST gate their dispatch through this helper to comply with
 * KVKK and 6563 sayÄ±lÄ± Elektronik Ticaret Kanunu.
 *
 * Behaviour:
 *  - Returns true when the meta is explicitly 'yes'.
 *  - Returns false when the meta is explicitly 'no'.
 *  - When meta is missing (legacy orders / KVKK module disabled), the
 *    return falls back to the `codela_consent_default` filter, which
 *    defaults to false for marketing channels and true for transactional
 *    notifications.
 *
 * @param int|\WC_Order|null $order   Order id or object. Anonymous (guest
 *                                    checkout without order) â†’ null.
 * @param string             $channel One of email|sms|whatsapp.
 * @param string             $purpose 'marketing' (default) or 'transactional'.
 *                                    Transactional uses fallback=true so order
 *                                    status emails keep working for legacy orders.
 */
if ( ! function_exists( 'codela_consent_check' ) ) {
    function codela_consent_check( $order, string $channel, string $purpose = 'marketing' ): bool {
        $channel = sanitize_key( $channel );
        $purpose = sanitize_key( $purpose );

        if ( function_exists( 'codela_consent_center_allows' ) ) {
            return codela_consent_center_allows( $order, $channel, $purpose, false );
        }

        // v4 fallback: optional scopes are denied when the central core is unavailable.
        return ( 'transactional' === $purpose );
    }
}

/**
 * Generate a stable, non-guessable unsubscribe token for an order/channel.
 * Signed with codela_hash_key() (a plugin-owned secret, never an auth salt) so
 * tokens cannot be forged without the site's stored plugin key.
 */
if ( ! function_exists( 'codela_consent_unsubscribe_token' ) ) {
    function codela_consent_unsubscribe_token( int $order_id, string $channel, string $scope = '' ): string {
        $channel = sanitize_key( $channel );
        $scope   = sanitize_key( $scope );
        $payload = $order_id . '|' . $channel;
        if ( '' !== $scope ) {
            $payload .= '|' . $scope;
        }
        return hash_hmac( 'sha256', $payload, codela_hash_key() );
    }
}

/**
 * Build a signed unsubscribe URL. New purpose-aware callers should pass a
 * scope; the optional parameter keeps older channel-wide links valid.
 */
if ( ! function_exists( 'codela_consent_unsubscribe_url' ) ) {
    function codela_consent_unsubscribe_url( int $order_id, string $channel, string $scope = '' ): string {
        $channel = sanitize_key( $channel );
        $scope   = sanitize_key( $scope );
        $token   = codela_consent_unsubscribe_token( $order_id, $channel, $scope );
        $args    = [
            'codela_unsubscribe' => 1,
            'order'              => $order_id,
            'channel'            => $channel,
            'token'              => $token,
        ];
        if ( '' !== $scope ) {
            $args['scope'] = $scope;
        }
        return add_query_arg(
            $args,
            home_url( '/' )
        );
    }
}

if ( ! function_exists( 'codela_consent_unsubscribe_scope_is_valid' ) ) {
    function codela_consent_unsubscribe_scope_is_valid( string $scope, string $channel ): bool {
        $scope   = sanitize_key( $scope );
        $channel = sanitize_key( $channel );
        if (
            '' === $scope
            || ! function_exists( 'codela_consent_center_scopes' )
            || ! function_exists( 'codela_consent_center_scope_channels' )
        ) {
            return false;
        }

        $registry = codela_consent_center_scopes();
        return isset( $registry[ $scope ] )
            && empty( $registry[ $scope ]['required'] )
            && in_array( $channel, codela_consent_center_scope_channels( $scope ), true );
    }
}

if ( ! function_exists( 'codela_render_unsubscribe_success' ) ) {
    function codela_render_unsubscribe_success( string $channel, string $scope = '' ): void {
        nocache_headers();
        status_header( 200 );
        header( 'Content-Type: text/html; charset=UTF-8' );
        echo '<!doctype html><meta charset="utf-8"><title>' . esc_html__( 'Unsubscribed', 'codela-commerce-toolkit' ) . '</title>';
        echo '<div style="max-width:520px;margin:80px auto;font-family:system-ui,-apple-system,sans-serif;text-align:center">';
        echo '<h1 style="font-size:1.4em">' . esc_html__( 'You have been unsubscribed.', 'codela-commerce-toolkit' ) . '</h1>';
        if ( '' !== $scope ) {
            echo '<p>' . esc_html(
                sprintf(
                    /* translators: %s: communication channel name */
                    __( 'We will no longer send this type of optional message on this channel (%s).', 'codela-commerce-toolkit' ),
                    $channel
                )
            ) . '</p>';
        } else {
            echo '<p>' . esc_html(
                sprintf(
                    /* translators: %s: communication channel name */
                    __( 'We will no longer contact you on this channel (%s) for marketing.', 'codela-commerce-toolkit' ),
                    $channel
                )
            ) . '</p>';
        }
        echo '</div>';
        exit;
    }
}

if ( ! function_exists( 'codela_render_unsubscribe_fallback' ) ) {
    /**
     * Manual unsubscribe fallback shown when a link's signed token is missing,
     * invalid, or was signed with a retired key. The visitor confirms their email
     * and a marketing opt-out is recorded for that address. No auth secret involved.
     * This is a raw pre-theme HTTP response (like wp_die), so styles must be inline.
     */
    function codela_render_unsubscribe_fallback( string $channel = '', string $notice = '', string $scope = '' ): void {
        $channel = in_array( $channel, [ 'email', 'sms', 'whatsapp' ], true ) ? $channel : 'email';
        $scope   = codela_consent_unsubscribe_scope_is_valid( $scope, $channel ) ? sanitize_key( $scope ) : '';
        nocache_headers();
        status_header( 200 );
        header( 'Content-Type: text/html; charset=UTF-8' );
        echo '<!doctype html><meta charset="utf-8"><title>' . esc_html__( 'Unsubscribe', 'codela-commerce-toolkit' ) . '</title>';
        echo '<div style="max-width:520px;margin:80px auto;font-family:system-ui,-apple-system,sans-serif">';
        echo '<h1 style="font-size:1.4em;text-align:center">' . esc_html__( 'Unsubscribe from marketing messages', 'codela-commerce-toolkit' ) . '</h1>';
        if ( '' !== $notice ) {
            echo '<p style="text-align:center;color:#475569;line-height:1.5">' . esc_html( $notice ) . '</p>';
        }
        echo '<form method="post" action="' . esc_url( home_url( '/?codela_unsubscribe=1' ) ) . '" style="display:flex;flex-direction:column;gap:12px;margin-top:18px">';
        echo '<input type="hidden" name="codela_unsub_fallback" value="1">';
        echo '<input type="hidden" name="channel" value="' . esc_attr( $channel ) . '">';
        echo '<input type="hidden" name="scope" value="' . esc_attr( $scope ) . '">';
        echo '<input type="hidden" name="codela_unsub_nonce" value="' . esc_attr( wp_create_nonce( 'codela_unsub_fallback' ) ) . '">';
        echo '<input type="email" name="codela_unsub_email" required placeholder="' . esc_attr__( 'Your email address', 'codela-commerce-toolkit' ) . '" style="padding:10px 12px;border:1px solid #cbd5e1;border-radius:8px;font-size:15px">';
        echo '<button type="submit" style="padding:10px 18px;background:#0f172a;color:#fff;border:none;border-radius:8px;font-size:15px;font-weight:600;cursor:pointer">' . esc_html__( 'Unsubscribe', 'codela-commerce-toolkit' ) . '</button>';
        echo '</form></div>';
        exit;
    }
}

/**
 * Public unsubscribe endpoint. Validates HMAC token and writes meta=no.
 * Registered on init. Uses constant-time hash_equals to avoid timing leaks.
 * When a token is missing/invalid/expired, a manual email-based fallback form
 * (protected by its own nonce) is shown instead of a hard error.
 */
add_action( 'init', function () {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Token links authenticate via the HMAC token below; the manual fallback form is authenticated by its own codela_unsub_fallback nonce, verified before any write.
    if ( empty( $_GET['codela_unsubscribe'] ) && empty( $_POST['codela_unsub_fallback'] ) ) {
        return;
    }

    // Manual fallback submission: the customer confirmed their email on the form.
    if ( ! empty( $_POST['codela_unsub_fallback'] ) ) {
        $fb_channel = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : '';
        $fb_email   = isset( $_POST['codela_unsub_email'] ) ? sanitize_email( wp_unslash( $_POST['codela_unsub_email'] ) ) : '';
        $fb_nonce   = isset( $_POST['codela_unsub_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['codela_unsub_nonce'] ) ) : '';
        $fb_scope   = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
        $fb_scoped  = codela_consent_unsubscribe_scope_is_valid( $fb_scope, $fb_channel );

        if ( ! wp_verify_nonce( $fb_nonce, 'codela_unsub_fallback' ) ) {
            codela_render_unsubscribe_fallback( $fb_channel, __( 'Security check failed. Please try again.', 'codela-commerce-toolkit' ), $fb_scoped ? $fb_scope : '' );
        }
        if ( ! in_array( $fb_channel, [ 'email', 'sms', 'whatsapp' ], true ) || ! is_email( $fb_email ) ) {
            codela_render_unsubscribe_fallback( $fb_channel, __( 'Please enter a valid email address.', 'codela-commerce-toolkit' ), $fb_scoped ? $fb_scope : '' );
        }

        if ( function_exists( 'codela_consent_center_record' ) ) {
            $scope_defs = function_exists( 'codela_consent_center_scopes' ) ? codela_consent_center_scopes() : [ 'marketing' => [ 'required' => false ] ];
            $scopes     = $fb_scoped ? [ $fb_scope => $scope_defs[ $fb_scope ] ] : $scope_defs;
            foreach ( $scopes as $scope => $scope_def ) {
                if ( ! empty( $scope_def['required'] ) ) {
                    continue;
                }
                codela_consent_center_record(
                    [ 'email' => $fb_email ],
                    $fb_channel,
                    (string) $scope,
                    'no',
                    'unsubscribe',
                    [ 'endpoint' => 'public_unsubscribe_fallback', 'event' => 'unsubscribed' ]
                );
            }
        }

        codela_render_unsubscribe_success( $fb_channel, $fb_scoped ? $fb_scope : '' );
    }

    $order_id = isset( $_GET['order'] ) ? absint( wp_unslash( $_GET['order'] ) ) : 0;
    $channel  = isset( $_GET['channel'] ) ? sanitize_key( wp_unslash( $_GET['channel'] ) ) : '';
    $token    = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
    $scope    = isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Recommended

    $allowed = [ 'email' => '_codela_comm_email', 'sms' => '_codela_comm_sms', 'whatsapp' => '_codela_comm_whatsapp' ];
    $scoped  = '' !== $scope && codela_consent_unsubscribe_scope_is_valid( $scope, $channel );

    if ( ! $order_id || ! isset( $allowed[ $channel ] ) || '' === $token || ( '' !== $scope && ! $scoped ) ) {
        codela_render_unsubscribe_fallback( $channel, __( 'This unsubscribe link is invalid or has expired. Enter your email below to stop marketing messages.', 'codela-commerce-toolkit' ), $scoped ? $scope : '' );
    }

    $expected = codela_consent_unsubscribe_token( $order_id, $channel, $scoped ? $scope : '' );
    if ( ! hash_equals( $expected, $token ) ) {
        codela_render_unsubscribe_fallback( $channel, __( 'This unsubscribe link is invalid or has expired. Enter your email below to stop marketing messages.', 'codela-commerce-toolkit' ), $scoped ? $scope : '' );
    }

    if ( function_exists( 'wc_get_order' ) ) {
        $order = wc_get_order( $order_id );
        if ( $order ) {
            if ( ! $scoped ) {
                $order->update_meta_data( $allowed[ $channel ], 'no' );
            }
            $order->update_meta_data( '_codela_comm_unsubscribed_at', current_time( 'mysql' ) );
            $order->save();

            if ( function_exists( 'codela_consent_center_record' ) ) {
                $scope_defs = function_exists( 'codela_consent_center_scopes' ) ? codela_consent_center_scopes() : [ 'marketing' => [ 'required' => false ] ];
                $scopes     = $scoped ? [ $scope => $scope_defs[ $scope ] ] : $scope_defs;
                foreach ( $scopes as $record_scope => $scope_def ) {
                    if ( ! empty( $scope_def['required'] ) ) {
                        continue;
                    }
                    codela_consent_center_record(
                        $order,
                        $channel,
                        (string) $record_scope,
                        'no',
                        'unsubscribe',
                        [ 'endpoint' => 'public_unsubscribe', 'event' => 'unsubscribed' ]
                    );
                }
            } elseif ( function_exists( 'codela_consent_sync_enqueue_consent' ) ) {
                codela_consent_sync_enqueue_consent( $order, $channel, 'no', 'unsubscribe', [ 'endpoint' => 'public_unsubscribe', 'scope' => $scoped ? $scope : 'marketing' ] );
            }
        }
    }

    codela_render_unsubscribe_success( $channel, $scoped ? $scope : '' );
}, 5 );

/**
 * Sanitize HTML output from internal order/admin panel module callbacks.
 *
 * Extends wp_kses_allowed_html('post') with the elements and attributes that
 * plugin panels legitimately need: SVG icons, HTML form controls, inline style,
 * data-* / aria-* attributes (WP 5.9+ wildcard syntax), and the `hidden`
 * boolean attribute.  The result is cached statically so repeated calls within
 * the same request are cheap.
 *
 * @return array<string,array<string,bool>> Allowed panel elements and attributes.
 */
function codela_get_panel_kses_allowed() : array {
    static $allowed = null;

    if ( null === $allowed ) {
        $base = wp_kses_allowed_html( 'post' );

        // Attributes added to every element already in the 'post' allowlist.
        $globals = [
            'style'  => true,
            'role'   => true,
            'hidden' => true,
            'data-*' => true,  // WP 5.9+ wildcard: matches any data-foo attribute.
            'aria-*' => true,  // WP 5.9+ wildcard: matches any aria-foo attribute.
        ];

        foreach ( $base as $tag => &$attrs ) {
            $attrs = array_merge( $attrs, $globals );
        }
        unset( $attrs );

        // SVG elements and their presentation / structural attributes.
        $svg_attrs = array_merge( $globals, [
            'xmlns'               => true,
            'viewbox'             => true,  // lowercased; browsers accept both cases.
            'width'               => true,
            'height'              => true,
            'fill'                => true,
            'fill-rule'           => true,
            'fill-opacity'        => true,
            'stroke'              => true,
            'stroke-width'        => true,
            'stroke-linecap'      => true,
            'stroke-linejoin'     => true,
            'stroke-opacity'      => true,
            'opacity'             => true,
            'd'                   => true,
            'cx'                  => true,
            'cy'                  => true,
            'r'                   => true,
            'rx'                  => true,
            'ry'                  => true,
            'x'                   => true,
            'y'                   => true,
            'x1'                  => true,
            'y1'                  => true,
            'x2'                  => true,
            'y2'                  => true,
            'points'              => true,
            'transform'           => true,
            'clip-path'           => true,
            'clip-rule'           => true,
            'href'                => true,
            'xlink:href'          => true,
            'id'                  => true,
            'class'               => true,
            'preserveaspectratio' => true,
        ] );

        foreach ( [ 'svg', 'path', 'circle', 'rect', 'g', 'defs', 'use', 'symbol', 'polyline', 'line', 'polygon', 'ellipse', 'text', 'tspan' ] as $svg_tag ) {
            $base[ $svg_tag ] = $svg_attrs;
        }

        // Form container.
        $base['form'] = array_merge( $globals, [
            'id'         => true,
            'class'      => true,
            'action'     => true,
            'method'     => true,
            'enctype'    => true,
            'novalidate' => true,
        ] );

        // Text / number / file / hidden / checkbox / radio inputs.
        $base['input'] = array_merge( $globals, [
            'type'         => true,
            'name'         => true,
            'value'        => true,
            'id'           => true,
            'class'        => true,
            'checked'      => true,
            'disabled'     => true,
            'readonly'     => true,
            'placeholder'  => true,
            'min'          => true,
            'max'          => true,
            'step'         => true,
            'pattern'      => true,
            'required'     => true,
            'autocomplete' => true,
            'inputmode'    => true,
            'maxlength'    => true,
            'size'         => true,
            'accept'       => true,
            'multiple'     => true,
            'form'         => true,
        ] );

        $base['select'] = array_merge( $globals, [
            'name'     => true,
            'id'       => true,
            'class'    => true,
            'multiple' => true,
            'disabled' => true,
            'required' => true,
            'size'     => true,
            'form'     => true,
        ] );

        $base['option'] = [
            'value'    => true,
            'selected' => true,
            'disabled' => true,
            'class'    => true,
        ];

        $base['optgroup'] = array_merge( $globals, [
            'label'    => true,
            'disabled' => true,
        ] );

        $base['textarea'] = array_merge( $globals, [
            'name'        => true,
            'id'          => true,
            'class'       => true,
            'rows'        => true,
            'cols'        => true,
            'readonly'    => true,
            'disabled'    => true,
            'required'    => true,
            'placeholder' => true,
            'maxlength'   => true,
            'form'        => true,
        ] );

        $base['button'] = array_merge( $globals, [
            'type'       => true,
            'name'       => true,
            'value'      => true,
            'id'         => true,
            'class'      => true,
            'disabled'   => true,
            'form'       => true,
            'formaction' => true,
            'formmethod' => true,
        ] );

        $base['label'] = array_merge( $globals, [
            'for'   => true,
            'id'    => true,
            'class' => true,
        ] );

        $base['fieldset'] = array_merge( $globals, [
            'id'       => true,
            'class'    => true,
            'disabled' => true,
            'form'     => true,
            'name'     => true,
        ] );

        $allowed = $base;
    }

    return $allowed;
}

/**
 * Validates an outbound URL for SSRF safety.
 *
 * Checks basic URL validity, blocks localhost/private hostnames, resolves DNS,
 * and rejects private/reserved IP ranges. Does not enforce HTTPS — callers add
 * scheme requirements on top if needed.
 *
 * @param string $url URL to validate.
 * @return true|\WP_Error True on success, WP_Error on failure.
 */
function codela_is_safe_outbound_url( string $url ) {
    $url = esc_url_raw( $url );
    if ( '' === $url || ! wp_http_validate_url( $url ) ) {
        return new \WP_Error( 'codela_url_invalid', __( 'Invalid URL.', 'codela-commerce-toolkit' ) );
    }

    $parts = wp_parse_url( $url );
    $host  = strtolower( trim( (string) ( $parts['host'] ?? '' ), '[]' ) );

    if ( '' === $host ) {
        return new \WP_Error( 'codela_url_no_host', __( 'URL has no host.', 'codela-commerce-toolkit' ) );
    }

    $blocked_hosts = [ 'localhost' ];
    if ( in_array( $host, $blocked_hosts, true )
        || substr( $host, -10 ) === '.localhost'
        || substr( $host, -6 ) === '.local'
        || substr( $host, -9 ) === '.internal'
        || substr( $host, -4 ) === '.lan'
    ) {
        return new \WP_Error( 'codela_url_private_host', __( 'URL points to a private or local host.', 'codela-commerce-toolkit' ) );
    }

    $ips = [];
    if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
        $ips[] = $host;
    } else {
        $resolved = function_exists( 'gethostbynamel' ) ? gethostbynamel( $host ) : false;
        if ( is_array( $resolved ) ) {
            $ips = array_merge( $ips, $resolved );
        }
        if ( function_exists( 'dns_get_record' ) ) {
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS lookup may fail on misconfigured servers; failure is handled below.
            $aaaa = @dns_get_record( $host, DNS_AAAA );
            if ( is_array( $aaaa ) ) {
                foreach ( $aaaa as $record ) {
                    if ( ! empty( $record['ipv6'] ) ) {
                        $ips[] = $record['ipv6'];
                    }
                }
            }
        }
    }

    if ( empty( $ips ) ) {
        return new \WP_Error( 'codela_url_unresolved', __( 'URL host could not be resolved.', 'codela-commerce-toolkit' ) );
    }

    foreach ( array_unique( $ips ) as $ip ) {
        if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
            return new \WP_Error( 'codela_url_private_ip', __( 'URL resolves to a private or reserved IP address.', 'codela-commerce-toolkit' ) );
        }
    }

    return true;
}

if ( ! function_exists( 'codela_render_email_html' ) ) {
    /**
     * Render a branded, email-safe HTML document for plugin notifications.
     *
     * Table-based layout with inline styles so it survives common email clients.
     * All caller-provided text is treated as plain text and escaped here.
     *
     * @param array $args {
     *     @type string       $title      Headline shown in the colored header band.
     *     @type string       $preheader  Hidden inbox preview text.
     *     @type string|array $intro      One or more intro paragraphs (plain text).
     *     @type array        $rows       List of [ label, value ] detail pairs.
     *     @type array        $cta        [ 'label' => string, 'url' => string ] button.
     *     @type string       $note       Small note rendered under the button.
     *     @type string       $footer     Footer line; defaults to the store name.
     *     @type string       $accent     Accent hex color. Defaults to #2457d6.
     * }
     * @return string Full HTML document.
     */
    function codela_render_email_html( array $args ): string {
        $accent    = preg_match( '/^#[0-9a-fA-F]{6}$/', (string) ( $args['accent'] ?? '' ) ) ? (string) $args['accent'] : '#2457d6';
        $title     = sanitize_text_field( (string) ( $args['title'] ?? '' ) );
        $preheader = sanitize_text_field( (string) ( $args['preheader'] ?? $title ) );
        $note      = sanitize_text_field( (string) ( $args['note'] ?? '' ) );
        $store     = sanitize_text_field( (string) get_bloginfo( 'name' ) );
        $footer    = sanitize_text_field( (string) ( $args['footer'] ?? '' ) );
        if ( '' === $footer ) {
            $footer = '' !== $store
                ? sprintf( /* translators: %s: store name. */ __( 'Sent by Codela Brain for %s', 'codela-commerce-toolkit' ), $store )
                : __( 'Sent by Codela Brain', 'codela-commerce-toolkit' );
        }

        $intro_paragraphs = [];
        foreach ( (array) ( $args['intro'] ?? [] ) as $paragraph ) {
            $paragraph = trim( (string) $paragraph );
            if ( '' !== $paragraph ) {
                $intro_paragraphs[] = $paragraph;
            }
        }

        $rows = [];
        foreach ( (array) ( $args['rows'] ?? [] ) as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }
            $label = trim( (string) ( $row[0] ?? ( $row['label'] ?? '' ) ) );
            $value = trim( (string) ( $row[1] ?? ( $row['value'] ?? '' ) ) );
            if ( '' === $label && '' === $value ) {
                continue;
            }
            $rows[] = [ $label, $value ];
        }

        $cta       = is_array( $args['cta'] ?? null ) ? $args['cta'] : [];
        $cta_label = sanitize_text_field( (string) ( $cta['label'] ?? '' ) );
        $cta_url   = esc_url( (string) ( $cta['url'] ?? '' ) );

        $body  = '';
        $body .= '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:#ffffff;font-size:1px;line-height:1px;">' . esc_html( $preheader ) . '</div>';
        $body .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;margin:0;padding:24px 0;">';
        $body .= '<tr><td align="center" style="padding:0 16px;">';
        $body .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 6px 24px -18px rgba(15,23,42,0.5);">';

        // Header band.
        $body .= '<tr><td style="background:' . esc_attr( $accent ) . ';padding:22px 28px;">';
        $body .= '<div style="color:rgba(255,255,255,0.78);font-size:12px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif;">' . esc_html__( 'Codela Brain', 'codela-commerce-toolkit' ) . '</div>';
        if ( '' !== $title ) {
            $body .= '<div style="color:#ffffff;font-size:20px;font-weight:700;margin-top:6px;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif;line-height:1.3;">' . esc_html( $title ) . '</div>';
        }
        $body .= '</td></tr>';

        // Content.
        $body .= '<tr><td style="padding:26px 28px 8px;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1f2937;font-size:15px;line-height:1.6;">';
        foreach ( $intro_paragraphs as $paragraph ) {
            $body .= '<p style="margin:0 0 14px;">' . esc_html( $paragraph ) . '</p>';
        }

        if ( ! empty( $rows ) ) {
            $body .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:6px 0 4px;border:1px solid #eceef1;border-radius:10px;border-collapse:separate;overflow:hidden;">';
            $last = count( $rows ) - 1;
            foreach ( $rows as $i => $row ) {
                $border = $i < $last ? 'border-bottom:1px solid #eceef1;' : '';
                $body  .= '<tr>';
                $body  .= '<td style="padding:10px 14px;background:#fafbfc;color:#6b7280;font-size:12px;font-weight:600;width:38%;vertical-align:top;' . $border . '">' . esc_html( $row[0] ) . '</td>';
                $body  .= '<td style="padding:10px 14px;color:#1f2937;font-size:13px;vertical-align:top;' . $border . '">' . esc_html( $row[1] ) . '</td>';
                $body  .= '</tr>';
            }
            $body .= '</table>';
        }

        if ( '' !== $cta_label && '' !== $cta_url ) {
            $body .= '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:20px 0 6px;"><tr><td style="border-radius:9px;background:' . esc_attr( $accent ) . ';">';
            $body .= '<a href="' . $cta_url . '" style="display:inline-block;padding:11px 22px;color:#ffffff;font-size:14px;font-weight:600;text-decoration:none;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif;">' . esc_html( $cta_label ) . '</a>';
            $body .= '</td></tr></table>';
        }

        if ( '' !== $note ) {
            $body .= '<p style="margin:14px 0 0;color:#6b7280;font-size:12px;line-height:1.5;">' . esc_html( $note ) . '</p>';
        }
        $body .= '</td></tr>';

        // Footer.
        $body .= '<tr><td style="padding:18px 28px 24px;border-top:1px solid #f0f1f3;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#9aa1ab;font-size:11px;line-height:1.5;">' . esc_html( $footer ) . '</td></tr>';

        $body .= '</table></td></tr></table>';

        $html  = '<!DOCTYPE html><html><head><meta charset="utf-8">';
        $html .= '<meta name="viewport" content="width=device-width,initial-scale=1">';
        $html .= '<meta name="color-scheme" content="light only">';
        $html .= '<title>' . esc_html( '' !== $title ? $title : $preheader ) . '</title></head>';
        $html .= '<body style="margin:0;padding:0;background:#f3f4f6;">' . $body . '</body></html>';

        return $html;
    }
}
