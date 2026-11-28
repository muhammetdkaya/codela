<?php
namespace Codela\Modules\Growth;

defined( 'ABSPATH' ) || exit;

final class Store {
    private const SCHEMA = '2';

    private static function table(): string {
        global $wpdb;
        return $wpdb->prefix . 'codela_growth_leads';
    }

    public static function ready(): bool {
        return self::SCHEMA === get_option( 'codela_growth_schema' );
    }

    public static function install(): void {
        if ( self::ready() || ! Module::available() ) { return; }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $collate = $wpdb->get_charset_collate();
        dbDelta( "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            company varchar(190) NOT NULL,
            domain varchar(190) NOT NULL,
            email varchar(190) NOT NULL,
            website text NOT NULL,
            source_url text NOT NULL,
            sector varchar(100) NOT NULL,
            basis text NOT NULL,
            checked_by bigint(20) unsigned NOT NULL,
            checked_at bigint(20) unsigned NOT NULL,
            findings text NOT NULL,
            subject varchar(190) NOT NULL,
            body longtext NOT NULL,
            reply_to varchar(190) NOT NULL,
            status varchar(20) NOT NULL,
            approved_by bigint(20) unsigned NOT NULL DEFAULT 0,
            attempted_at bigint(20) unsigned NOT NULL DEFAULT 0,
            reply_fingerprint varchar(64) NOT NULL DEFAULT '',
            reply_body longtext,
            reply_draft longtext,
            PRIMARY KEY  (id),
            UNIQUE KEY domain (domain),
            UNIQUE KEY email (email),
            KEY status (status)
        ) {$collate};" );
        if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
            update_option( 'codela_growth_schema', self::SCHEMA, false );
        }
    }

    public static function exists( string $domain, string $email ): bool {
        global $wpdb;
        $table = self::table();
        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE domain = %s OR email = %s LIMIT 1", $domain, $email ) );
    }

    public static function insert( array $row ) {
        global $wpdb;
        if ( 1 !== $wpdb->insert( self::table(), $row ) ) {
            return new \WP_Error( 'growth_db', 'Firma kaydedilemedi veya mevcut kayıt ile çakıştı.' );
        }
        return 'Site incelendi ve taslak Brain onay listesine eklendi.';
    }

    public static function get( int $id ): ?object {
        if ( ! self::ready() || $id <= 0 ) { return null; }
        global $wpdb;
        $table = self::table();
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ) ?: null;
    }

    public static function pending( int $limit ): array {
        global $wpdb;
        $table = self::table();
        return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE (status = %s AND checked_at >= %d) OR status = 'reply_pending' ORDER BY id ASC LIMIT %d", 'pending', time() - 7 * DAY_IN_SECONDS, max( 1, min( 100, $limit ) ) ) );
    }

    public static function by_email( string $email ): ?object {
        global $wpdb;
        $table = self::table();
        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s LIMIT 1", $email ) ) ?: null;
    }

    public static function record_reply( object $row, string $text, string $fingerprint, string $status, string $draft ): bool {
        global $wpdb;
        $data = [ 'reply_body' => $text, 'reply_fingerprint' => $fingerprint, 'reply_draft' => $draft, 'status' => $status ];
        $changed = $wpdb->update( self::table(), $data, [ 'id' => (int) $row->id, 'status' => $row->status, 'reply_fingerprint' => $row->reply_fingerprint ] );
        return 1 === $changed;
    }

    public static function edit_reply( object $row, string $body ): bool {
        global $wpdb;
        return false !== $wpdb->update( self::table(), [ 'reply_draft' => $body ], [ 'id' => (int) $row->id, 'status' => 'reply_pending', 'reply_fingerprint' => $row->reply_fingerprint, 'reply_draft' => $row->reply_draft ] );
    }

    public static function recent(): array {
        if ( ! self::ready() ) { return []; }
        global $wpdb;
        $table = self::table();
        return (array) $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 100" );
    }

    public static function transition( int $id, string $from, string $to, int $actor = 0 ): bool {
        global $wpdb;
        $data = [ 'status' => $to ];
        if ( in_array( $to, [ 'sending', 'reply_sending' ], true ) ) { $data['approved_by'] = $actor; $data['attempted_at'] = time(); $data['checked_by'] = $actor; $data['checked_at'] = time(); $data['basis'] = 'Brain onayı: yönetici güncel İYS kaydı, iletişim hukuki dayanağı ve ret kontrolünü doğruladı.'; }
        return 1 === $wpdb->update( self::table(), $data, [ 'id' => $id, 'status' => $from ] );
    }
}
