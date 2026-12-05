<?php
namespace Codela\Modules\CustomerAcquisition;

defined( 'ABSPATH' ) || exit;

final class Store {
    private const SCHEMA = '4';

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
            service varchar(20) NOT NULL DEFAULT '',
            basis text NOT NULL,
            checked_by bigint(20) unsigned NOT NULL,
            checked_at bigint(20) unsigned NOT NULL,
            findings text NOT NULL,
            score smallint(3) unsigned NOT NULL DEFAULT 0,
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
        if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) && 'service' === $wpdb->get_var( "SHOW COLUMNS FROM {$table} LIKE 'service'" ) ) {
            update_option( 'codela_growth_schema', self::SCHEMA, false );
        }
    }

    public static function exists( string $domain, string $email ): bool {
        global $wpdb;
        $table = self::table();
        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE domain IN (%s, %s) OR email IN (%s, %s) LIMIT 1", $domain, 'hash:' . hash( 'sha256', $domain ), $email, 'hash:' . hash( 'sha256', $email ) ) );
    }

    public static function insert( array $row ) {
        global $wpdb;
        if ( 1 !== $wpdb->insert( self::table(), $row ) ) {
            return new \WP_Error( 'customer-acquisition_db', 'Firma kaydedilemedi veya mevcut kayıt ile çakıştı.' );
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
        return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE (status = %s AND checked_at >= %d) OR status = 'reply_pending' ORDER BY (status = 'reply_pending') DESC, score DESC, id ASC LIMIT %d", 'pending', time() - 7 * DAY_IN_SECONDS, max( 1, min( 100, $limit ) ) ) );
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
        return false !== $wpdb->update( self::table(), [ 'reply_draft' => $body, 'reply_to' => Module::identity()['email'] ], [ 'id' => (int) $row->id, 'status' => 'reply_pending', 'reply_fingerprint' => $row->reply_fingerprint, 'reply_draft' => $row->reply_draft, 'reply_to' => $row->reply_to ] );
    }

    public static function edit_draft( object $row, string $subject, string $body ): bool {
        global $wpdb;
        return 1 === $wpdb->update( self::table(), [ 'subject' => $subject, 'body' => $body, 'reply_to' => Module::identity()['email'] ], [ 'id' => (int) $row->id, 'status' => 'pending', 'subject' => $row->subject, 'body' => $row->body, 'reply_to' => $row->reply_to ] );
    }

    public static function archive( object $row ): bool {
        if ( in_array( $row->status, [ 'sending', 'reply_sending', 'archived' ], true ) ) { return false; }
        global $wpdb;
        return 1 === $wpdb->update( self::table(), [
            'company' => 'Arşivlenmiş kayıt', 'domain' => 'hash:' . hash( 'sha256', $row->domain ), 'email' => 'hash:' . hash( 'sha256', $row->email ),
            'website' => '', 'source_url' => '', 'sector' => '', 'service' => '', 'basis' => '', 'findings' => '', 'subject' => '', 'body' => '', 'reply_to' => '',
            'reply_fingerprint' => '', 'reply_body' => '', 'reply_draft' => '', 'status' => 'archived', 'score' => 0,
        ], [ 'id' => (int) $row->id, 'status' => $row->status, 'subject' => $row->subject, 'body' => $row->body, 'reply_fingerprint' => $row->reply_fingerprint, 'reply_draft' => $row->reply_draft ] );
    }

    /** Bounded, expiring research only; no email address, draft or Brain action. */
    public static function research(): array {
        $rows = get_option( 'codela_growth_research', [] );
        if ( ! is_array( $rows ) ) { return []; }
        $rows = array_filter( $rows, static function ( $row ) { return is_array( $row ) && ( ! empty( $row['dot_approved'] ) || (int) ( $row['at'] ?? 0 ) >= time() - 30 * DAY_IN_SECONDS ); } );
        // Show legacy excluded targets immediately, without deleting records.
        foreach ( $rows as &$row ) {
            if ( empty( $row['dot_approved'] ) && Targets::excluded_domain( SiteReview::host( (string) ( $row['website'] ?? '' ) ) ) ) {
                $row['reason'] = self::research_reason( 'excluded' );
                $row['queued'] = false;
                $row['retry_at'] = 0;
            }
        }
        unset( $row );
        return $rows;
    }

    public static function research_reason( string $reason ): string {
        return [
            'queued' => 'İnceleme bekliyor',
            'excluded' => 'Hedef dışı · büyük firma veya zincir',
            'contact' => 'Kurumsal e-posta doğrulanamadı',
            'fetch' => 'Web sitesi doğrulanamadı',
            'retry' => 'Geçici site hatası; yeniden inceleme bekliyor',
            'findings' => 'Teknik ihtiyaç doğrulanamadı',
            'software' => 'Özel yazılım ihtiyacı doğrulanamadı',
            'review' => 'Teknik inceleme tamamlanamadı',
            'save' => 'Taslak kaydedilemedi',
        ][$reason] ?? 'Araştırılacak';
    }

    public static function research_add( string $name, string $sector, string $service, string $site = '', string $reason = '' ): bool {
        if ( ! isset( Targets::catalog()[$service] ) ) { return false; }
        $name = substr( sanitize_text_field( $name ), 0, 180 );
        if ( ! $name ) { return false; }
        $site = $site ? SiteReview::url( $site ) : '';
        $sector = substr( sanitize_text_field( $sector ), 0, 100 );
        $id = hash( 'sha256', $site ? SiteReview::host( $site ) : strtolower( $name . '|' . $sector ) );
        $rows = self::research();
        if ( isset( $rows[$id] ) ) {
            if ( ! empty( $rows[$id]['dot_approved'] ) ) { return false; }
            if ( empty( $rows[$id]['queued'] ) || 'queued' === $reason ) { return false; }
            $rows[$id]['reason'] = self::research_reason( $reason );
            $rows[$id]['queued'] = false;
        } else {
            // Never evict an unprocessed candidate to insert another record.
            if ( count( $rows ) >= 100 ) {
                foreach ( $rows as $old_id => $old ) {
                    if ( empty( $old['queued'] ) && empty( $old['dot_approved'] ) ) { unset( $rows[$old_id] ); break; }
                }
                if ( count( $rows ) >= 100 ) { return false; }
            }
            $rows[$id] = [ 'name' => $name, 'sector' => $sector, 'service' => $service, 'website' => $site, 'reason' => self::research_reason( $reason ), 'queued' => 'queued' === $reason, 'at' => time() ];
        }
        if ( 'retry' === $reason && $site ) {
            $attempt = (int) ( $rows[$id]['retry_attempts'] ?? 0 ) + 1;
            $rows[$id]['retry_attempts'] = $attempt;
            $rows[$id]['queued'] = $attempt < 3;
            $rows[$id]['retry_at'] = $attempt < 3 ? time() + 3600 * $attempt : 0;
            if ( $attempt >= 3 ) { $rows[$id]['reason'] = self::research_reason( 'fetch' ); }
        } elseif ( isset( $rows[$id]['retry_at'] ) ) { $rows[$id]['retry_at'] = 0; }
        return update_option( 'codela_growth_research', $rows, false );
    }

    public static function research_pending( array $targets, bool $include_deferred = false ): array {
        return array_filter( self::research(), static function ( $row ) use ( $targets, $include_deferred ) {
            return empty( $row['dot_approved'] ) && ! empty( $row['queued'] ) && ( $include_deferred || (int) ( $row['retry_at'] ?? 0 ) <= time() ) && ! empty( $row['website'] ) && Targets::enabled( $targets, $row['service'] );
        } );
    }

    public static function research_prune(): void {
        $rows = self::research();
        // Older versions stored transient and terminal access errors together.
        // Give those preserved website rows one bounded retry sequence, once.
        foreach ( $rows as &$row ) {
            if ( empty( $row['dot_approved'] ) && empty( $row['queued'] ) && ! empty( $row['website'] ) && ! array_key_exists( 'retry_attempts', $row ) && self::research_reason( 'fetch' ) === ( $row['reason'] ?? '' ) ) {
                $row['queued'] = true;
                $row['retry_attempts'] = 0;
                $row['retry_at'] = 0;
                $row['reason'] = self::research_reason( 'retry' );
            }
        }
        unset( $row );
        if ( get_option( 'codela_growth_research', [] ) !== $rows ) { update_option( 'codela_growth_research', $rows, false ); }
    }

    public static function research_has_domain( string $domain, bool $dot_only = false ): bool {
        foreach ( self::research() as $row ) {
            if ( ( ! $dot_only || ! empty( $row['dot_approved'] ) ) && SiteReview::host( (string) ( $row['website'] ?? '' ) ) === $domain ) { return true; }
        }
        return false;
    }

    /** Caller holds the existing discovery lock. Persist in the native research store. */
    public static function import_dot( array $chosen, int $actor ) {
        $rows = self::research();
        $added = 0;
        $duplicates = 0;
        foreach ( $chosen as $domain => $candidate ) {
            $id = hash( 'sha256', $domain );
            if ( isset( $rows[$id] ) || self::research_has_domain( $domain ) || self::exists( $domain, '' ) ) { ++$duplicates; continue; }
            // Never evict current research or an approved candidate.
            if ( count( $rows ) >= 100 ) { return new \WP_Error( 'dot_capacity', 'Araştırma listesi dolu; aktarım yapılmadı.' ); }
            $rows[$id] = [
                'name' => $candidate['name'], 'website' => $candidate['website'], 'sector' => '', 'service' => $candidate['service'],
                'reason' => 'Dot · Onaylı aday', 'queued' => false, 'at' => time(), 'dot_approved' => true,
                'finding' => $candidate['finding'], 'evidence_url' => $candidate['evidence_url'],
                'approval_ref' => $candidate['approval_ref'], 'approved_by' => $actor,
            ];
            if ( isset( $candidate['mail'] ) ) { $rows[$id]['mail'] = $candidate['mail']; }
            ++$added;
        }
        if ( $added && ! update_option( 'codela_growth_research', $rows, false ) ) { return new \WP_Error( 'dot_save', 'Adaylar kaydedilemedi.' ); }
        return [ 'added' => $added, 'duplicates' => $duplicates ];
    }

    public static function research_remove( string $id ): void {
        $rows = self::research();
        unset( $rows[$id] );
        update_option( 'codela_growth_research', $rows, false );
    }

    public static function recent(): array {
        if ( ! self::ready() ) { return []; }
        global $wpdb;
        $table = self::table();
        return (array) $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 100" );
    }

    public static function transition( int $id, string $from, string $to, int $actor = 0, ?object $expected = null ): bool {
        global $wpdb;
        $data = [ 'status' => $to ];
        if ( in_array( $to, [ 'sending', 'reply_sending' ], true ) ) { $data['approved_by'] = $actor; $data['attempted_at'] = time(); $data['checked_by'] = $actor; $data['checked_at'] = time(); $data['basis'] = 'Brain onayı: yönetici güncel İYS kaydı, iletişim hukuki dayanağı ve ret kontrolünü doğruladı.'; }
        $where = [ 'id' => $id, 'status' => $from ];
        if ( $expected ) {
            $where['subject'] = $expected->subject;
            $where['body'] = $expected->body;
            $where['reply_fingerprint'] = $expected->reply_fingerprint ?? '';
            $where['reply_draft'] = $expected->reply_draft ?? null;
        }
        return 1 === $wpdb->update( self::table(), $data, $where );
    }
}
