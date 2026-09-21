<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- WordPress privacy exporters/erasers read and delete from plugin-owned custom tables with prepared values and table names derived from $wpdb->prefix.
/**
 * GDPR / KVKK personal-data exporter and eraser registration.
 *
 * Connects Codela's PII-bearing custom tables (cart recovery, EFT/havale
 * notifications, notification logs) to the WordPress core privacy tools at
 * Tools → Export Personal Data and Tools → Erase Personal Data.
 *
 * Each callback handles one email address per call and supports paginated
 * processing per the WP_Privacy_Personal_Data_* contract.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_filter( 'wp_privacy_personal_data_exporters', 'codela_register_privacy_exporters' );
add_filter( 'wp_privacy_personal_data_erasers',   'codela_register_privacy_erasers' );

function codela_register_privacy_exporters( array $exporters ): array {
    $exporters['codela-identity-profiles'] = [
        'exporter_friendly_name' => __( 'Codela — Saved invoice identity profiles', 'codela-commerce-toolkit' ),
        'callback'               => 'codela_privacy_export_identity_profiles',
    ];
    $exporters['codela-cart-recovery'] = [
        'exporter_friendly_name' => __( 'Codela — Abandoned Carts', 'codela-commerce-toolkit' ),
        'callback'               => 'codela_privacy_export_cart_recovery',
    ];
    $exporters['codela-eft-notifications'] = [
        'exporter_friendly_name' => __( 'Codela — Bank Transfer Notifications', 'codela-commerce-toolkit' ),
        'callback'               => 'codela_privacy_export_eft_notifications',
    ];
    $exporters['codela-notify-logs'] = [
        'exporter_friendly_name' => __( 'Codela — Notification Logs', 'codela-commerce-toolkit' ),
        'callback'               => 'codela_privacy_export_notify_logs',
    ];
    $exporters['codela-consent-sync-queue'] = [
        'exporter_friendly_name' => __( 'Codela - External Consent Registry', 'codela-commerce-toolkit' ),
        'callback'               => 'codela_privacy_export_consent_sync_queue',
    ];
    return $exporters;
}

function codela_register_privacy_erasers( array $erasers ): array {
    $erasers['codela-identity-profiles'] = [
        'eraser_friendly_name' => __( 'Codela — Saved invoice identity profiles', 'codela-commerce-toolkit' ),
        'callback'             => 'codela_privacy_erase_identity_profiles',
    ];
    $erasers['codela-cart-recovery'] = [
        'eraser_friendly_name' => __( 'Codela — Abandoned Carts', 'codela-commerce-toolkit' ),
        'callback'             => 'codela_privacy_erase_cart_recovery',
    ];
    $erasers['codela-eft-notifications'] = [
        'eraser_friendly_name' => __( 'Codela — Bank Transfer Notifications', 'codela-commerce-toolkit' ),
        'callback'             => 'codela_privacy_erase_eft_notifications',
    ];
    $erasers['codela-notify-logs'] = [
        'eraser_friendly_name' => __( 'Codela — Notification Logs', 'codela-commerce-toolkit' ),
        'callback'             => 'codela_privacy_erase_notify_logs',
    ];
    $erasers['codela-consent-sync-queue'] = [
        'eraser_friendly_name' => __( 'Codela - External Consent Registry', 'codela-commerce-toolkit' ),
        'callback'             => 'codela_privacy_erase_consent_sync_queue',
    ];
    return $erasers;
}

function codela_privacy_table_exists( string $table ): bool {
    global $wpdb;
    return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
}

function codela_privacy_order_ids_for_email( string $email ): array {
    if ( ! function_exists( 'wc_get_orders' ) || ! is_email( $email ) ) {
        return [];
    }

    $ids = wc_get_orders( [
        'limit'         => 500,
        'billing_email' => $email,
        'return'        => 'ids',
    ] );

    return array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
}

/* â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ Exporters â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ */

function codela_privacy_export_cart_recovery( string $email, int $page = 1 ): array {
    global $wpdb;
    $table   = $wpdb->prefix . 'codela_cart_recovery';
    if ( ! codela_privacy_table_exists( $table ) ) {
        return [ 'data' => [], 'done' => true ];
    }
    $per     = 50;
    $offset  = ( max( 1, $page ) - 1 ) * $per;
    $rows    = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, email, fname, lname, phone, total, status, created_at FROM {$table} WHERE email = %s LIMIT %d, %d",
        $email, $offset, $per
    ), ARRAY_A );

    $items = [];
    foreach ( (array) $rows as $row ) {
        $items[] = [
            'group_id'    => 'codela-cart-recovery',
            'group_label' => __( 'Abandoned cart records', 'codela-commerce-toolkit' ),
            'item_id'     => 'codela-cart-' . (int) $row['id'],
            'data'        => [
                [ 'name' => __( 'Email',      'codela-commerce-toolkit' ), 'value' => $row['email'] ],
                [ 'name' => __( 'First name', 'codela-commerce-toolkit' ), 'value' => $row['fname'] ],
                [ 'name' => __( 'Last name',  'codela-commerce-toolkit' ), 'value' => $row['lname'] ],
                [ 'name' => __( 'Phone',      'codela-commerce-toolkit' ), 'value' => $row['phone'] ],
                [ 'name' => __( 'Cart total', 'codela-commerce-toolkit' ), 'value' => $row['total'] ],
                [ 'name' => __( 'Status',     'codela-commerce-toolkit' ), 'value' => $row['status'] ],
                [ 'name' => __( 'Created',    'codela-commerce-toolkit' ), 'value' => $row['created_at'] ],
            ],
        ];
    }

    return [ 'data' => $items, 'done' => count( (array) $rows ) < $per ];
}

function codela_privacy_export_eft_notifications( string $email, int $page = 1 ): array {
    global $wpdb;
    $table   = $wpdb->prefix . 'codela_eft_notifications';
    if ( ! codela_privacy_table_exists( $table ) ) {
        return [ 'data' => [], 'done' => true ];
    }
    $per     = 50;
    $offset  = ( max( 1, $page ) - 1 ) * $per;
    $rows    = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, order_id, name, email, amount, bank, status, created_at FROM {$table} WHERE email = %s LIMIT %d, %d",
        $email, $offset, $per
    ), ARRAY_A );

    $items = [];
    foreach ( (array) $rows as $row ) {
        $items[] = [
            'group_id'    => 'codela-eft-notifications',
            'group_label' => __( 'Bank transfer notifications', 'codela-commerce-toolkit' ),
            'item_id'     => 'codela-eft-' . (int) $row['id'],
            'data'        => [
                [ 'name' => __( 'Order ID', 'codela-commerce-toolkit' ), 'value' => $row['order_id'] ],
                [ 'name' => __( 'Name',     'codela-commerce-toolkit' ), 'value' => $row['name'] ],
                [ 'name' => __( 'Email',    'codela-commerce-toolkit' ), 'value' => $row['email'] ],
                [ 'name' => __( 'Amount',   'codela-commerce-toolkit' ), 'value' => $row['amount'] ],
                [ 'name' => __( 'Bank',     'codela-commerce-toolkit' ), 'value' => $row['bank'] ],
                [ 'name' => __( 'Status',   'codela-commerce-toolkit' ), 'value' => $row['status'] ],
                [ 'name' => __( 'Created',  'codela-commerce-toolkit' ), 'value' => $row['created_at'] ],
            ],
        ];
    }

    return [ 'data' => $items, 'done' => count( (array) $rows ) < $per ];
}

function codela_privacy_export_notify_logs( string $email, int $page = 1 ): array {
    global $wpdb;
    $table   = $wpdb->prefix . 'codela_notify_logs';
    if ( ! codela_privacy_table_exists( $table ) ) {
        return [ 'data' => [], 'done' => true ];
    }
    $per     = 50;
    $offset  = ( max( 1, $page ) - 1 ) * $per;

    // recipient_hash uses HMAC with codela_hash_key() â€” query by hash to match
    // any record where the hashed email equals the requested user's hash.
    $hash = hash_hmac( 'sha256', strtolower( $email ), codela_hash_key() );

    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, created_at, channel, recipient_masked, source, subject, success FROM {$table}
         WHERE recipient_hash = %s OR recipient_label = %s LIMIT %d, %d",
        $hash, $email, $offset, $per
    ), ARRAY_A );

    $items = [];
    foreach ( (array) $rows as $row ) {
        $items[] = [
            'group_id'    => 'codela-notify-logs',
            'group_label' => __( 'Notification log entries', 'codela-commerce-toolkit' ),
            'item_id'     => 'codela-notify-' . (int) $row['id'],
            'data'        => [
                [ 'name' => __( 'Date',      'codela-commerce-toolkit' ), 'value' => $row['created_at'] ],
                [ 'name' => __( 'Channel',   'codela-commerce-toolkit' ), 'value' => $row['channel'] ],
                [ 'name' => __( 'Recipient', 'codela-commerce-toolkit' ), 'value' => $row['recipient_masked'] ],
                [ 'name' => __( 'Source',    'codela-commerce-toolkit' ), 'value' => $row['source'] ],
                [ 'name' => __( 'Subject',   'codela-commerce-toolkit' ), 'value' => $row['subject'] ],
                [ 'name' => __( 'Delivered', 'codela-commerce-toolkit' ), 'value' => $row['success'] ? __( 'Yes', 'codela-commerce-toolkit' ) : __( 'No', 'codela-commerce-toolkit' ) ],
            ],
        ];
    }

    return [ 'data' => $items, 'done' => count( (array) $rows ) < $per ];
}

/* â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ Erasers â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ */

function codela_privacy_erase_cart_recovery( string $email, int $page = 1 ): array {
    global $wpdb;
    $table   = $wpdb->prefix . 'codela_cart_recovery';
    if ( ! codela_privacy_table_exists( $table ) ) {
        return [
            'items_removed'  => 0,
            'items_retained' => 0,
            'messages'       => [],
            'done'           => true,
        ];
    }
    $per     = 50;
    $deleted = (int) $wpdb->query( $wpdb->prepare(
        "DELETE FROM {$table} WHERE email = %s LIMIT %d",
        $email, $per
    ) );

    return [
        'items_removed'  => $deleted,
        'items_retained' => 0,
        'messages'       => [],
        'done'           => $deleted < $per,
    ];
}

function codela_privacy_erase_eft_notifications( string $email, int $page = 1 ): array {
    global $wpdb;
    $table   = $wpdb->prefix . 'codela_eft_notifications';
    if ( ! codela_privacy_table_exists( $table ) ) {
        return [
            'items_removed'  => 0,
            'items_retained' => 0,
            'messages'       => [],
            'done'           => true,
        ];
    }
    $per     = 50;
    $deleted = (int) $wpdb->query( $wpdb->prepare(
        "DELETE FROM {$table} WHERE email = %s LIMIT %d",
        $email, $per
    ) );

    return [
        'items_removed'  => $deleted,
        'items_retained' => 0,
        'messages'       => [],
        'done'           => $deleted < $per,
    ];
}

function codela_privacy_erase_notify_logs( string $email, int $page = 1 ): array {
    global $wpdb;
    $table   = $wpdb->prefix . 'codela_notify_logs';
    if ( ! codela_privacy_table_exists( $table ) ) {
        return [
            'items_removed'  => 0,
            'items_retained' => 0,
            'messages'       => [],
            'done'           => true,
        ];
    }
    $per     = 50;
    $hash    = hash_hmac( 'sha256', strtolower( $email ), codela_hash_key() );

    $deleted = (int) $wpdb->query( $wpdb->prepare(
        "DELETE FROM {$table} WHERE recipient_hash = %s OR recipient_label = %s LIMIT %d",
        $hash, $email, $per
    ) );

    return [
        'items_removed'  => $deleted,
        'items_retained' => 0,
        'messages'       => [],
        'done'           => $deleted < $per,
    ];
}

function codela_privacy_export_consent_sync_queue( string $email, int $page = 1 ): array {
    global $wpdb;
    $table = $wpdb->prefix . 'codela_consent_sync_queue';
    if ( ! codela_privacy_table_exists( $table ) ) {
        return [ 'data' => [], 'done' => true ];
    }

    $per    = 50;
    $offset = ( max( 1, $page ) - 1 ) * $per;
    $hash   = hash_hmac( 'sha256', strtolower( $email ), codela_hash_key() );
    $order_ids = codela_privacy_order_ids_for_email( $email );
    $where = 'recipient_hash = %s OR recipient = %s';
    $args  = [ $hash, strtolower( $email ) ];
    if ( $order_ids ) {
        $where .= ' OR order_id IN (' . implode( ',', array_fill( 0, count( $order_ids ), '%d' ) ) . ')';
        $args   = array_merge( $args, $order_ids );
    }
    $args[] = $offset;
    $args[] = $per;
    $rows   = $wpdb->get_results(
        $wpdb->prepare( "SELECT id, order_id, channel, registry_channel, consent_status, status, created_at, synced_at FROM {$table} WHERE {$where} LIMIT %d, %d", $args ),
        ARRAY_A
    );

    $items = [];
    foreach ( (array) $rows as $row ) {
        $items[] = [
            'group_id'    => 'codela-consent-sync-queue',
            'group_label' => __( 'External consent registry records', 'codela-commerce-toolkit' ),
            'item_id'     => 'codela-consent-sync-' . (int) $row['id'],
            'data'        => [
                [ 'name' => __( 'Order ID',       'codela-commerce-toolkit' ), 'value' => $row['order_id'] ],
                [ 'name' => __( 'Channel',        'codela-commerce-toolkit' ), 'value' => $row['channel'] ],
                [ 'name' => __( 'Registry channel', 'codela-commerce-toolkit' ), 'value' => $row['registry_channel'] ],
                [ 'name' => __( 'Consent status', 'codela-commerce-toolkit' ), 'value' => $row['consent_status'] ],
                [ 'name' => __( 'Sync status',    'codela-commerce-toolkit' ), 'value' => $row['status'] ],
                [ 'name' => __( 'Created',        'codela-commerce-toolkit' ), 'value' => $row['created_at'] ],
                [ 'name' => __( 'Synced',         'codela-commerce-toolkit' ), 'value' => $row['synced_at'] ],
            ],
        ];
    }

    return [ 'data' => $items, 'done' => count( (array) $rows ) < $per ];
}

function codela_privacy_erase_consent_sync_queue( string $email, int $page = 1 ): array {
    global $wpdb;
    $table = $wpdb->prefix . 'codela_consent_sync_queue';
    if ( ! codela_privacy_table_exists( $table ) ) {
        return [
            'items_removed'  => 0,
            'items_retained' => 0,
            'messages'       => [],
            'done'           => true,
        ];
    }

    $per  = 50;
    $hash = hash_hmac( 'sha256', strtolower( $email ), codela_hash_key() );
    $order_ids = codela_privacy_order_ids_for_email( $email );
    $where = 'recipient_hash = %s OR recipient = %s';
    $args  = [ $hash, strtolower( $email ) ];
    if ( $order_ids ) {
        $where .= ' OR order_id IN (' . implode( ',', array_fill( 0, count( $order_ids ), '%d' ) ) . ')';
        $args   = array_merge( $args, $order_ids );
    }
    $args[] = $per;

    $deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE {$where} LIMIT %d", $args ) );

    return [
        'items_removed'  => $deleted,
        'items_retained' => 0,
        'messages'       => [],
        'done'           => $deleted < $per,
    ];
}

/** Identity-related keys found in current and historical address-book shapes. */
function codela_privacy_identity_address_keys(): array {
    return [
        'identity_profile_id', 'codela_identity_profile_id',
        'codela_personal_id', 'codela_business_id', 'codela_tckn', 'codela_vkn',
        'personal_id', 'business_id', 'personal_tax_id', 'company_tax_number',
        'business_tax_id', 'tckn', 'vkn',
        '_billing_tckn', '_billing_tc_number', '_billing_tc_kimlik_no',
        '_billing_tax_number', '_billing_vergi_no', '_billing_vergi_nosu',
        '_billing_vergi_numara',
        'codela/cp_personal_id', 'codela/cp_business_id',
        '_wc_other/codela/cp_personal_id', '_wc_other/codela/cp_business_id',
        'codela_tax_office', 'codela_company_name',
        'has_codela_personal_id', 'has_codela_business_id',
    ];
}

/**
 * Identity-related user-meta keys owned by Codela.
 *
 * Address payloads require the broader alias inventory above because their
 * nested schemas have changed over time. Direct user-meta cleanup must remain
 * deliberately narrower: generic keys such as `personal_id`, `tckn`, or
 * `identity_profile_id` may belong to another plugin.
 */
function codela_privacy_identity_user_meta_keys(): array {
    return [
        'codela_customer_type',
        'codela_personal_id',
        'codela_business_id',
        'codela_tckn',
        'codela_vkn',
        'codela_tax_office',
        'codela_company_name',
        '_wc_other/codela/cp_personal_id',
        '_wc_other/codela/cp_business_id',
    ];
}

/** @return array{ok:bool,value:array,json:bool} */
function codela_privacy_decode_address_meta( $raw ): array {
    if ( is_array( $raw ) ) {
        return [ 'ok' => true, 'value' => $raw, 'json' => false ];
    }
    if ( is_string( $raw ) && '' !== $raw ) {
        $decoded = json_decode( $raw, true );
        if ( is_array( $decoded ) && JSON_ERROR_NONE === json_last_error() ) {
            return [ 'ok' => true, 'value' => $decoded, 'json' => true ];
        }
        $maybe = maybe_unserialize( $raw );
        if ( is_array( $maybe ) ) {
            return [ 'ok' => true, 'value' => $maybe, 'json' => false ];
        }
    }
    return [ 'ok' => empty( $raw ), 'value' => [], 'json' => false ];
}

function codela_privacy_scrub_identity_tree( array $value ): array {
    $sensitive = codela_privacy_identity_address_keys();
    foreach ( array_keys( $value ) as $key ) {
        if ( in_array( strtolower( trim( (string) $key ) ), $sensitive, true ) ) {
            unset( $value[ $key ] );
        } elseif ( is_array( $value[ $key ] ) ) {
            $value[ $key ] = codela_privacy_scrub_identity_tree( $value[ $key ] );
        }
    }
    return $value;
}

/** @return array<int,array{path:string,value:string}> */
function codela_privacy_collect_identity_tree( array $value, string $prefix = '' ): array {
    $found     = [];
    $sensitive = codela_privacy_identity_address_keys();
    foreach ( $value as $key => $item ) {
        $path = '' === $prefix ? (string) $key : $prefix . '.' . (string) $key;
        if ( in_array( strtolower( trim( (string) $key ) ), $sensitive, true ) ) {
            if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
                $found[] = [ 'path' => $path, 'value' => (string) $item ];
            }
        } elseif ( is_array( $item ) ) {
            $found = array_merge( $found, codela_privacy_collect_identity_tree( $item, $path ) );
        }
    }
    return $found;
}

/** Export only the optional account/address profile; order legal records are separate. */
function codela_privacy_export_identity_profiles( string $email, int $page = 1 ): array {
    if ( $page > 1 || ! is_email( $email ) || ! function_exists( 'get_user_by' ) ) {
        return [ 'data' => [], 'done' => true ];
    }
    $user = get_user_by( 'email', $email );
    if ( ! $user ) {
        return [ 'data' => [], 'done' => true ];
    }

    $data = [];
    if ( function_exists( 'codela_identity_profile_store' ) ) {
        $store    = codela_identity_profile_store();
        $profiles = $store->all( (int) $user->ID );
        if ( is_wp_error( $profiles ) ) {
            $data[] = [
                'group_id'    => 'codela-identity-profiles',
                'group_label' => __( 'Saved invoice identity profiles', 'codela-commerce-toolkit' ),
                'item_id'     => 'identity-profile-unavailable',
                'data'        => [ [
                    'name'  => __( 'Status', 'codela-commerce-toolkit' ),
                    'value' => __( 'The encrypted profile could not be read and requires administrator review.', 'codela-commerce-toolkit' ),
                ] ],
            ];
        } else {
            foreach ( $profiles as $profile ) {
                $profile_id = (string) ( $profile['identity_profile_id'] ?? '' );
                $opened     = $store->resolve( (int) $user->ID, $profile_id, 'privacy_export' );
                $value      = is_wp_error( $opened ) ? __( 'Encrypted value unavailable', 'codela-commerce-toolkit' ) : $opened->reveal();
                $data[]     = [
                    'group_id'    => 'codela-identity-profiles',
                    'group_label' => __( 'Saved invoice identity profiles', 'codela-commerce-toolkit' ),
                    'item_id'     => $profile_id,
                    'data'        => [
                        [ 'name' => __( 'Identity value', 'codela-commerce-toolkit' ), 'value' => $value ],
                        [ 'name' => __( 'Identity type', 'codela-commerce-toolkit' ), 'value' => (string) ( $profile['identifier_type'] ?? '' ) ],
                        [ 'name' => __( 'Issuing country', 'codela-commerce-toolkit' ), 'value' => (string) ( $profile['issuing_country'] ?? '' ) ],
                        [ 'name' => __( 'Collection purpose', 'codela-commerce-toolkit' ), 'value' => (string) ( $profile['capture_purpose'] ?? '' ) ],
                        [ 'name' => __( 'Captured at', 'codela-commerce-toolkit' ), 'value' => (string) ( $profile['captured_at'] ?? '' ) ],
                    ],
                ];
            }
        }
    }

    $legacy_rows = [];
    foreach ( codela_privacy_identity_user_meta_keys() as $meta_key ) {
        $values = get_user_meta( (int) $user->ID, $meta_key, false );
        foreach ( $values as $index => $value ) {
            if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
                $legacy_rows[] = [
                    'name'  => count( $values ) > 1 ? $meta_key . '[' . (int) $index . ']' : $meta_key,
                    'value' => (string) $value,
                ];
            }
        }
    }
    foreach ( [ 'codela_checkout_pro_addresses', 'codela_addressbook', 'codela_billing_addresses' ] as $meta_key ) {
        $decoded = codela_privacy_decode_address_meta( get_user_meta( (int) $user->ID, $meta_key, true ) );
        if ( empty( $decoded['ok'] ) ) {
            $legacy_rows[] = [ 'name' => $meta_key, 'value' => __( 'Legacy address data could not be decoded and requires administrator review.', 'codela-commerce-toolkit' ) ];
            continue;
        }
        foreach ( codela_privacy_collect_identity_tree( $decoded['value'] ) as $item ) {
            $legacy_rows[] = [
                'name'  => $meta_key . ':' . $item['path'],
                'value' => $item['value'],
            ];
        }
    }
    if ( ! empty( $legacy_rows ) ) {
        $data[] = [
            'group_id'    => 'codela-legacy-identity-copies',
            'group_label' => __( 'Legacy saved identity copies', 'codela-commerce-toolkit' ),
            'item_id'     => 'legacy-saved-identity',
            'data'        => $legacy_rows,
        ];
    }
    return [ 'data' => $data, 'done' => true ];
}

/** Remove optional profile/address copies while retaining order legal records. */
function codela_privacy_erase_identity_profiles( string $email, int $page = 1 ): array {
    $base = [ 'items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true, 'codela_partial_failure' => false ];
    if ( $page > 1 || ! is_email( $email ) || ! function_exists( 'get_user_by' ) ) {
        return $base;
    }
    $user = get_user_by( 'email', $email );
    if ( ! $user ) {
        return $base;
    }
    $uid = (int) $user->ID;
    if ( get_user_meta( $uid, 'codela_identity_profile_legal_hold', true ) ) {
        $base['items_retained'] = true;
        $base['messages'][] = __( 'Saved identity profiles were retained because a documented legal hold is active.', 'codela-commerce-toolkit' );
        return $base;
    }

    $removed = false;
    $failed  = false;
    if ( function_exists( 'codela_identity_profile_store' ) ) {
        $store    = codela_identity_profile_store();
        $profiles = $store->all( $uid );
        if ( is_wp_error( $profiles ) ) {
            // Ownership is unambiguous even when the canonical document is
            // malformed. An explicit erasure request may remove it wholesale.
            $before = get_user_meta( $uid, \Codela\Identity\IdentityProfileStore::META_KEY, false );
            delete_user_meta( $uid, \Codela\Identity\IdentityProfileStore::META_KEY );
            if ( ! empty( get_user_meta( $uid, \Codela\Identity\IdentityProfileStore::META_KEY, false ) ) ) {
                $failed = true;
            } elseif ( ! empty( $before ) ) {
                $removed = true;
            }
        } else {
            foreach ( $profiles as $profile ) {
                $deleted = $store->delete(
                    $uid,
                    (string) ( $profile['identity_profile_id'] ?? '' ),
                    (int) ( $profile['revision'] ?? -1 )
                );
                if ( is_wp_error( $deleted ) ) {
                    $failed = true;
                } else {
                    $removed = true;
                }
            }
        }
    } elseif ( class_exists( '\\Codela\\Identity\\IdentityProfileStore' ) ) {
        $before = get_user_meta( $uid, \Codela\Identity\IdentityProfileStore::META_KEY, false );
        delete_user_meta( $uid, \Codela\Identity\IdentityProfileStore::META_KEY );
        if ( ! empty( get_user_meta( $uid, \Codela\Identity\IdentityProfileStore::META_KEY, false ) ) ) {
            $failed = true;
        } elseif ( ! empty( $before ) ) {
            $removed = true;
        }
    }

    foreach ( codela_privacy_identity_user_meta_keys() as $key ) {
        $before = get_user_meta( $uid, $key, false );
        delete_user_meta( $uid, $key );
        if ( ! empty( get_user_meta( $uid, $key, false ) ) ) {
            $failed = true;
        } elseif ( ! empty( $before ) ) {
            $removed = true;
        }
    }

    foreach ( [ 'codela_checkout_pro_addresses', 'codela_addressbook', 'codela_billing_addresses' ] as $address_meta_key ) {
        $address_raw = get_user_meta( $uid, $address_meta_key, true );
        if ( empty( $address_raw ) ) {
            continue;
        }
        $decoded = codela_privacy_decode_address_meta( $address_raw );
        if ( empty( $decoded['ok'] ) ) {
            // Never claim a complete erasure when an unknown legacy encoding
            // could still contain identity data.
            $failed = true;
            continue;
        }
        $clean = codela_privacy_scrub_identity_tree( $decoded['value'] );
        if ( $clean === $decoded['value'] ) {
            continue;
        }
        $stored = ! empty( $decoded['json'] )
            ? wp_json_encode( $clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
            : $clean;
        update_user_meta( $uid, $address_meta_key, $stored );

        // Verify the actual post-write encoding, rather than trusting the update
        // return value (which can be false for unchanged serialized bytes).
        $verify = codela_privacy_decode_address_meta( get_user_meta( $uid, $address_meta_key, true ) );
        if ( empty( $verify['ok'] ) || ! empty( codela_privacy_collect_identity_tree( $verify['value'] ) ) ) {
            $failed = true;
        } else {
            $removed = true;
        }
    }

    if ( class_exists( '\\Codela\\Identity\\IdentityAudit' ) ) {
        \Codela\Identity\IdentityAudit::record( [
            'action'      => 'profile_erase',
            'purpose'     => 'data_subject_request',
            'object_type' => 'user',
            'object_id'   => (string) $uid,
            'result'      => $failed ? 'partial' : 'ok',
        ] );
    }

    $retained = ! empty( codela_privacy_order_ids_for_email( $email ) );
    $base['items_removed']  = $removed;
    $base['items_retained'] = $retained || $failed;
    $base['messages'][] = $retained
        ? __( 'Optional account and address identity copies were removed. Identity data inside retained order, invoice, agreement, or legal records was not changed.', 'codela-commerce-toolkit' )
        : __( 'Optional account and address identity copies were removed.', 'codela-commerce-toolkit' );
    if ( $failed ) {
        $base['messages'][] = __( 'Some saved identity copies changed concurrently or could not be decoded. They were retained for manual review; retry the erasure request after resolving them.', 'codela-commerce-toolkit' );
    }
    $base['codela_partial_failure'] = $failed;
    return $base;
}
