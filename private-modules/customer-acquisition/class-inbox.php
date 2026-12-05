<?php
namespace Codela\Modules\CustomerAcquisition;

defined( 'ABSPATH' ) || exit;

final class Inbox {
    public const HOOK = 'codela_growth_poll_inbox';

    public static function schedule(): void {
        if ( self::configured() && codela_is_module_active( 'customer-acquisition' ) ) {
            if ( ! wp_next_scheduled( self::HOOK ) ) { wp_schedule_event( time() + 180, 'hourly', self::HOOK ); }
        } elseif ( wp_next_scheduled( self::HOOK ) ) {
            wp_clear_scheduled_hook( self::HOOK );
        }
    }

    public static function configured(): bool {
        return ! Module::external_only() && ! empty( get_option( 'codela_growth_inbox_enabled', 0 ) ) && ! CostGuard::status( 'imap' )['reason'] && self::credentials_available();
    }

    public static function credentials_available(): bool {
        $host = Automation::secret( 'CODELA_GROWTH_IMAP_HOST' );
        $user = Automation::secret( 'CODELA_GROWTH_IMAP_USER' );
        $pass = Automation::secret( 'CODELA_GROWTH_IMAP_PASS' );
        return function_exists( 'imap_open' ) && (bool) preg_match( '/^(?:[a-zA-Z0-9-]+\.)+[a-zA-Z]{2,63}$/D', $host ) && is_email( $user ) && '' !== $pass && strtolower( $user ) === strtolower( Module::identity()['email'] );
    }

    public static function tick(): void {
        if ( ! self::configured() || ! Store::ready() || ! codela_is_module_active( 'customer-acquisition' ) ) { return; }
        if ( ! add_option( 'codela_growth_inbox_lock', time(), '', false ) ) { return; }
        $inbox = null;
        try {
            if ( Module::external_only() ) { return; }
            $host = Automation::secret( 'CODELA_GROWTH_IMAP_HOST' );
            $user = Automation::secret( 'CODELA_GROWTH_IMAP_USER' );
            $pass = Automation::secret( 'CODELA_GROWTH_IMAP_PASS' );
            // Dedicated mailbox; strict certificate validation. No read flags
            // or messages are modified. Do not transmit inbox text to AI.
            imap_timeout( IMAP_OPENTIMEOUT, 10 );
            imap_timeout( IMAP_READTIMEOUT, 10 );
            $inbox = CostGuard::run( 'imap', static function () use ( $host, $user, $pass ) { return @imap_open( '{' . $host . ':993/imap/ssl/validate-cert}INBOX', $user, $pass, OP_READONLY, 1 ); } );
            if ( is_wp_error( $inbox ) ) { self::record( $inbox->get_error_message() ); $inbox = null; return; }
            if ( ! $inbox ) { self::record( 'Gelen kutusu bağlantısı kurulamadı.' ); return; }
            $status = imap_status( $inbox, '{' . $host . ':993/imap/ssl/validate-cert}INBOX', SA_UIDVALIDITY );
            if ( ! $status || empty( $status->uidvalidity ) ) { self::record( 'Posta kutusu kimliği doğrulanamadı.' ); return; }
            $key = hash( 'sha256', $host . '|' . $user . '|' . $status->uidvalidity );
            $cursor = get_option( 'codela_growth_inbox_cursor', [] );
            $last = is_array( $cursor ) && ( $cursor['key'] ?? '' ) === $key ? (int) $cursor['uid'] : 0;
            $uids = imap_search( $inbox, 'UID ' . ( $last + 1 ) . ':*', SE_UID ) ?: [];
            sort( $uids, SORT_NUMERIC );
            $handled = 0;
            foreach ( array_slice( array_filter( $uids, static function( $uid ) use ( $last ) { return (int) $uid > $last; } ), 0, 30 ) as $uid ) {
                $uid = (int) $uid;
                if ( ! self::read_message( $inbox, $uid ) ) {
                    // Temporary read/storage failure: never advance past it.
                    break;
                }
                update_option( 'codela_growth_inbox_cursor', [ 'key' => $key, 'uid' => $uid ], false );
                ++$handled;
            }
            self::record( sprintf( '%d posta kaydı kontrol edildi.', $handled ) );
        } catch ( \Throwable $e ) {
            self::record( 'Gelen kutusu kontrolü tamamlanamadı.' );
        } finally {
            if ( $inbox ) { imap_close( $inbox ); }
            delete_option( 'codela_growth_inbox_lock' );
        }
    }

    private static function record( string $message ): void {
        update_option( 'codela_growth_last_inbox', [ 'time' => time(), 'message' => $message ], false );
    }

    public static function opted_out( string $body ): bool {
        return (bool) preg_match( '/(?:ileti istemiyorum|ileti istemiyoruz|e-?posta istemiyorum|mail atmay[ıi]n|g[oö]ndermeyin|listeden [cç][ıi]kar|unsubscribe|do not contact|stop emailing|ilgilenmiyorum|ilgilenmiyoruz|istemiyoruz)/iu', $body );
    }

    private static function read_message( $inbox, int $uid ): bool {
        $headers = imap_fetchheader( $inbox, $uid, FT_UID );
        if ( ! is_string( $headers ) || '' === $headers ) { return false; }
        if ( preg_match( '/^(?:Auto-Submitted:\s*(?!no\b)|Precedence:\s*(?:bulk|list|junk)|Content-Type:\s*multipart\/report)/im', $headers ) ) { return true; }
        $parsed = imap_rfc822_parse_headers( $headers );
        $from = $parsed->from[0] ?? null;
        if ( ! $from || ! isset( $from->mailbox, $from->host ) ) { return true; }
        $email = strtolower( sanitize_email( $from->mailbox . '@' . $from->host ) );
        $row = Store::by_email( $email );
        if ( ! $row || empty( $row->attempted_at ) || in_array( $row->status, [ 'skipped', 'suppressed' ], true ) ) { return true; }
        // Require a threaded response and an already attempted correspondence.
        // The operator sees the original sender and all evidence before reply.
        if ( ! preg_match( '/^(?:In-Reply-To|References):\s*\S+/im', $headers ) ) { return true; }
        $structure = imap_fetchstructure( $inbox, $uid, FT_UID );
        if ( ! $structure ) { return false; }
        $text = self::plain_part( $inbox, $uid, $structure );
        if ( null === $text ) { return false; }
        if ( '' === trim( $text ) ) { return true; }
        $text = sanitize_textarea_field( wp_strip_all_tags( $text ) );
        $text = function_exists( 'mb_strcut' ) ? mb_strcut( $text, 0, 6000, 'UTF-8' ) : substr( $text, 0, 6000 );
        // Remove standard quoted history before identifying a new response.
        $text = trim( preg_split( '/\n(?:On .+ wrote:|.+ tarihinde .+ yazdı:|[- ]*Original Message[- ]*|>)/iu', $text, 2 )[0] );
        if ( '' === $text ) { return true; }
        $message_id = trim( (string) ( $parsed->message_id ?? '' ) );
        $fingerprint = hash( 'sha256', $email . '|' . ( $message_id ?: $headers ) );
        if ( hash_equals( (string) $row->reply_fingerprint, $fingerprint ) ) { return true; }
        if ( self::opted_out( $text ) ) {
            return Store::record_reply( $row, $text, $fingerprint, 'suppressed', '' );
        }
        if ( ! in_array( $row->status, [ 'accepted', 'reply_accepted', 'reply_pending', 'reply_skipped', 'uncertain', 'reply_uncertain' ], true ) ) { return true; }
        $identity = Module::identity();
        // No unverified quotes, commitments or invented answers. This is
        // an editable acknowledgement draft, not an autonomous sales agent.
        $reply = "Merhaba,\n\nDönüşünüz için teşekkür ederiz. Talebinizi değerlendirebilir, ihtiyaçlarınıza göre kapsamı birlikte netleştirebiliriz.\n\nİyi çalışmalar,\n" . $identity['name'] . "\n" . $identity['website'];
        return Store::record_reply( $row, $text, $fingerprint, 'reply_pending', $reply );
    }

    private static function plain_part( $inbox, int $uid, object $part, string $number = '' ): ?string {
        if ( ! empty( $part->parts ) ) {
            foreach ( $part->parts as $i => $child ) {
                $prefix = '' === $number ? (string) ( $i + 1 ) : $number . '.' . ( $i + 1 );
                $value = self::plain_part( $inbox, $uid, $child, $prefix );
                if ( null === $value || '' !== $value ) { return $value; }
            }
            return '';
        }
        if ( 0 !== (int) ( $part->type ?? -1 ) || 'PLAIN' !== strtoupper( $part->subtype ?? '' ) || 'ATTACHMENT' === strtoupper( $part->disposition ?? '' ) || (int) ( $part->bytes ?? 0 ) > 65536 ) { return ''; }
        $raw = imap_fetchbody( $inbox, $uid, '' === $number ? '1' : $number, FT_UID | FT_PEEK );
        if ( ! is_string( $raw ) ) { return null; }
        if ( 3 === (int) ( $part->encoding ?? 0 ) ) { $raw = base64_decode( $raw, true ); }
        elseif ( 4 === (int) ( $part->encoding ?? 0 ) ) { $raw = quoted_printable_decode( $raw ); }
        if ( ! is_string( $raw ) ) { return ''; }
        foreach ( (array) ( $part->parameters ?? [] ) as $parameter ) {
            if ( 'CHARSET' === strtoupper( (string) ( $parameter->attribute ?? '' ) ) && function_exists( 'mb_convert_encoding' ) ) {
                try { $raw = mb_convert_encoding( $raw, 'UTF-8', $parameter->value ); } catch ( \Throwable $e ) { return ''; }
                break;
            }
        }
        return $raw;
    }
}
