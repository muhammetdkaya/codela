<?php
namespace Codela\Modules\CustomerAcquisition;

defined( 'ABSPATH' ) || exit;

/** Strict zero-new-spend policy. No paid fallback or admin bypass. */
final class CostGuard {
    private const LIMITS = [ 'smtp' => 20 ];

    public static function catalog(): array {
        return [ 'smtp' => 'SMTP' ];
    }

    // Read-only discovery leases; never release a successor's lock.
    public static function discovery_busy( string $key ): bool {
        $value = get_option( $key, false );
        return false !== $value && ( (int) $value <= 0 || (int) $value > time() - 3600 );
    }

    private static function delete_owned_lock( string $key, $owner ): bool {
        global $wpdb;
        if ( 1 !== $wpdb->delete( $wpdb->options, [ 'option_name' => $key, 'option_value' => (string) $owner ], [ '%s', '%s' ] ) ) { return false; }
        wp_cache_delete( $key, 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        return true;
    }

    public static function claim_discovery( string $key ): string {
        $owner = time() . ':' . wp_generate_uuid4();
        if ( add_option( $key, $owner, '', false ) ) { return $owner; }
        $old = get_option( $key, false );
        if ( false === $old || (int) $old <= 0 || (int) $old > time() - 3600 || ! self::delete_owned_lock( $key, $old ) ) { return ''; }
        return add_option( $key, $owner, '', false ) ? $owner : '';
    }

    public static function release_discovery( string $key, string $owner ): void {
        if ( $owner ) { self::delete_owned_lock( $key, $owner ); }
    }

    private static function state_key( string $provider ): string { return 'codela_growth_cost_' . $provider; }

    private static function smtp_identity(): string {
        $identity = Module::identity();
        $email = is_array( $identity ) ? (string) ( $identity['email'] ?? '' ) : '';
        return is_email( $email ) ? strtolower( $email ) : '';
    }

    public static function smtp_included(): bool {
        $raw = defined( 'CODELA_GROWTH_SMTP_COST_POLICY' ) ? constant( 'CODELA_GROWTH_SMTP_COST_POLICY' ) : getenv( 'CODELA_GROWTH_SMTP_COST_POLICY' );
        $server = is_string( $raw ) ? trim( $raw ) : '';
        if ( '' !== $server ) { return 'included-no-extra-charge' === $server; }
        $row = get_option( 'codela_growth_smtp_included', [] );
        $email = self::smtp_identity();
        return $email && is_array( $row ) && ! empty( $row['confirmed_at'] ) && hash_equals( $email, (string) ( $row['email'] ?? '' ) );
    }

    // Explicit administrator attestation, not an automatic price or delivery test.
    public static function confirm_smtp( bool $included ): bool {
        if ( ! Module::available() ) { return false; }
        if ( ! $included ) {
            delete_option( 'codela_growth_smtp_included' );
            return ! get_option( 'codela_growth_smtp_included', [] );
        }
        $email = self::smtp_identity();
        if ( ! $email ) { return false; }
        $row = [ 'email' => $email, 'confirmed_at' => time(), 'user' => get_current_user_id() ];
        update_option( 'codela_growth_smtp_included', $row, false );
        return get_option( 'codela_growth_smtp_included', [] ) === $row;
    }

    public static function policy( string $provider ): string {
        if ( 'smtp' !== $provider ) { return 'Bu bağlantı kaldırıldı.'; }
        return self::smtp_included() ? '' : 'E-posta gönderim iznini kaydedin.';
    }

    public static function status( string $provider ): array {
        $row = get_option( self::state_key( $provider ), [] );
        $row = is_array( $row ) ? $row : [];
        $count = ( $row['day'] ?? '' ) === gmdate( 'Y-m-d' ) ? (int) ( $row['count'] ?? 0 ) : 0;
        $limit = self::LIMITS[$provider] ?? 0;
        $halt = (string) ( $row['halt'] ?? '' );
        $reason = self::policy( $provider ) ?: $halt;
        if ( $count >= $limit && ! $reason ) { $reason = 'Günlük güvenlik sınırı doldu. Yeni UTC gününe kadar kapalı.'; }
        return [ 'count' => $count, 'limit' => $limit, 'reason' => $reason, 'at' => (int) ( $row['at'] ?? 0 ), 'retry_at' => 0 ];
    }

    private static function save_state( string $provider, array $row ): bool {
        update_option( self::state_key( $provider ), $row, false );
        return get_option( self::state_key( $provider ), [] ) === $row;
    }

    private static function halt( string $provider, string $reason ): void {
        $row = get_option( self::state_key( $provider ), [] );
        $row = is_array( $row ) ? $row : [];
        $row['halt'] = $reason; $row['at'] = time();
        self::save_state( $provider, $row );
    }

    public static function resume( string $provider ) {
        if ( ! isset( self::catalog()[$provider] ) ) { return new \WP_Error( 'growth_cost_provider', 'Bilinmeyen bağlantı.' ); }
        if ( self::policy( $provider ) ) { return new \WP_Error( 'growth_cost_policy', self::policy( $provider ) ); }
        if ( ! add_option( self::state_key( $provider ) . '_lock', time(), '', false ) ) { return new \WP_Error( 'growth_cost_busy', 'Bağlantı işlemi sürüyor veya kilit kontrolü gerekli.' ); }
        try {
            $row = get_option( self::state_key( $provider ), [] );
            $row = is_array( $row ) ? $row : [];
            unset( $row['halt'] );
            return self::save_state( $provider, $row ) ? 'Kontrol kilidi kaldırıldı. Kota sayacı sıfırlanmadı; sonraki çağrı yeniden doğrulanacak.' : new \WP_Error( 'growth_cost_storage', 'Güvenlik durumu kaydedilemedi.' );
        } finally { delete_option( self::state_key( $provider ) . '_lock' ); }
    }

    /** Every metered operation is reserved before its network call, under an atomic lock. */
    public static function run( string $provider, callable $call, string $key = '', string $resource = '' ) {
        $reason = self::policy( $provider );
        if ( $reason ) { return new \WP_Error( 'growth_cost_policy', $reason ); }
        $lock = self::state_key( $provider ) . '_lock';
        if ( ! add_option( $lock, time(), '', false ) ) { return new \WP_Error( 'growth_cost_busy', 'Maliyet güvenliği: bağlantı kilitli.' ); }
        try {
            $status = self::status( $provider );
            if ( $status['reason'] ) { return new \WP_Error( 'growth_cost_block', $status['reason'] ); }
            $row = [ 'day' => gmdate( 'Y-m-d' ), 'count' => $status['count'] + 1, 'at' => time() ];
            if ( ! self::save_state( $provider, $row ) ) { return new \WP_Error( 'growth_cost_storage', 'Kota kaydedilemedi. API çağrısı yapılmadı.' ); }
            try { $result = $call(); }
            catch ( \Throwable $e ) { self::halt( $provider, 'Bağlantı sonucu belirsiz; otomatik tekrar kapalı.' ); return new \WP_Error( 'growth_cost_uncertain', 'Bağlantı sonucu belirsiz.' ); }
            if ( is_wp_error( $result ) || false === $result ) {
                self::halt( $provider, 'Bağlantı başarısız; otomatik tekrar kapalı.' );
            }
            return $result;
        } finally { delete_option( $lock ); }
    }

}
