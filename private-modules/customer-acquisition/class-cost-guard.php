<?php
namespace Codela\Modules\CustomerAcquisition;

defined( 'ABSPATH' ) || exit;

/** Strict zero-new-spend policy. No paid fallback or admin bypass. */
final class CostGuard {
    private const LIMITS = [ 'openmap' => 24, 'places_test' => 3, 'pagespeed' => 30, 'gemini' => 20, 'smtp' => 20, 'imap' => 24, 'feed' => 24 ];

    public static function catalog(): array {
        return [ 'openmap' => 'Açık harita', 'places' => 'Google Places — firma keşfi', 'places_test' => 'Google Places — ücretsiz ID testi', 'pagespeed' => 'PageSpeed Insights', 'gemini' => 'Google Gemini', 'openai' => 'OpenAI', 'feed' => 'JSON kaynağı', 'smtp' => 'SMTP', 'imap' => 'IMAP' ];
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
        $server = Connections::server( 'CODELA_GROWTH_SMTP_COST_POLICY' );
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
        if ( 'places' === $provider ) { return 'Ücret riski nedeniyle Google firma keşfi kapalı.'; }
        if ( 'openai' === $provider ) { return 'Ücretli OpenAI çağrıları sıfır harcama modunda kapalı.'; }
        if ( in_array( $provider, [ 'gemini', 'pagespeed' ], true ) ) {
            if ( ! self::google_config( $provider ) ) { return 'Faturalandırmasız Google projesi ve salt-okunur doğrulama hesabı yapılandırılmadı.'; }
        } elseif ( 'smtp' === $provider ) {
            if ( ! self::smtp_included() ) { return 'Mevcut posta hizmetinin ek ücret içermediğini Posta ve yanıt ayarlarında doğrulayın.'; }
        } elseif ( in_array( $provider, [ 'imap', 'feed' ], true ) ) {
            // Server operator must confirm an included, non-metered service.
            if ( 'included-no-extra-charge' !== Connections::server( 'CODELA_GROWTH_' . strtoupper( $provider ) . '_COST_POLICY' ) ) { return 'Mevcut hizmetin ek ücret içermediği sunucu yapılandırmasında doğrulanmadı.'; }
        } elseif ( ! in_array( $provider, [ 'places_test', 'openmap' ], true ) ) { return 'Bilinmeyen API; ücretsiz kullanım doğrulanamadı.'; }
        return '';
    }

    public static function status( string $provider ): array {
        $row = get_option( self::state_key( $provider ), [] );
        $row = is_array( $row ) ? $row : [];
        $count = ( $row['day'] ?? '' ) === gmdate( 'Y-m-d' ) ? (int) ( $row['count'] ?? 0 ) : 0;
        $limit = self::LIMITS[$provider] ?? 0;
        $halt = (string) ( $row['halt'] ?? '' );
        $retry_at = 0;
        // Only the fixed, unmetered map endpoint may recover automatically.
        // The previous host is retired; its gateway failure does not describe
        // the new host. Preserve the shared daily request count and all other locks.
        if ( 'openmap' === $provider && ( preg_match( '/^HTTP (500|502|503|504): API durduruldu\./', $halt, $match ) || in_array( $halt, [ 'Bağlantı başarısız; otomatik tekrar kapalı.', 'Bağlantı sonucu belirsiz; otomatik tekrar kapalı.' ], true ) ) ) {
            if ( ( $row['map_endpoint'] ?? '' ) === Automation::OPENMAP_ENDPOINT ) {
                $retry_at = (int) ( $row['at'] ?? 0 ) + 3600;
                $halt = $retry_at > time() ? 'Açık harita ' . ( ! empty( $match[1] ) ? 'HTTP ' . $match[1] : 'ağ bağlantısı' ) . ': geçici hata. Bir saat sonra yeniden denenebilir.' : '';
            } else {
                $halt = '';
            }
        }
        $reason = self::policy( $provider ) ?: $halt;
        if ( $count >= $limit && ( ! $reason || $retry_at ) ) { $reason = 'Günlük güvenlik sınırı doldu. Yeni UTC gününe kadar kapalı.'; }
        return [ 'count' => $count, 'limit' => $limit, 'reason' => $reason, 'at' => (int) ( $row['at'] ?? 0 ), 'retry_at' => $retry_at > time() ? $retry_at : 0 ];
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
        if ( self::status( $provider )['retry_at'] ) { return new \WP_Error( 'growth_map_cooldown', 'Açık harita bekleme süresi henüz dolmadı.' ); }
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
        $owner = 'openmap' === $provider ? self::claim_discovery( $lock ) : '';
        if ( 'openmap' === $provider ? ! $owner : ! add_option( $lock, time(), '', false ) ) { return new \WP_Error( 'growth_cost_busy', 'Maliyet güvenliği: bağlantı kilitli.' ); }
        try {
            $status = self::status( $provider );
            if ( $status['reason'] ) { return new \WP_Error( 'growth_cost_block', $status['reason'] ); }
            if ( 'feed' === $provider && ( ! $resource || ! hash_equals( Connections::server( 'CODELA_GROWTH_FREE_FEED_URL' ), $resource ) ) ) {
                self::halt( $provider, 'JSON adresi ücretsiz sunucu kaydıyla eşleşmiyor.' );
                return new \WP_Error( 'growth_cost_feed', 'JSON kaynağı ücret güvenliği nedeniyle durduruldu.' );
            }
            if ( in_array( $provider, [ 'gemini', 'pagespeed' ], true ) && ! self::google_unbilled( $provider, $key ) ) {
                self::halt( $provider, 'Google projesinde ücretli kullanım riski var veya faturalandırma durumu doğrulanamadı.' );
                return new \WP_Error( 'growth_cost_billing', 'Faturalandırmasız proje doğrulanamadı. API çağrısı yapılmadı.' );
            }
            $row = [ 'day' => gmdate( 'Y-m-d' ), 'count' => $status['count'] + 1, 'at' => time() ];
            if ( 'openmap' === $provider ) { $row['map_endpoint'] = Automation::OPENMAP_ENDPOINT; }
            if ( ! self::save_state( $provider, $row ) ) { return new \WP_Error( 'growth_cost_storage', 'Kota kaydedilemedi. API çağrısı yapılmadı.' ); }
            try { $result = $call(); }
            catch ( \Throwable $e ) { self::halt( $provider, 'Bağlantı sonucu belirsiz; otomatik tekrar kapalı.' ); return new \WP_Error( 'growth_cost_uncertain', 'Bağlantı sonucu belirsiz.' ); }
            if ( is_wp_error( $result ) || false === $result ) {
                self::halt( $provider, 'Bağlantı başarısız; otomatik tekrar kapalı.' );
                if ( 'openmap' === $provider ) { return new \WP_Error( 'growth_map_cooldown', self::status( $provider )['reason'] ); }
            } elseif ( is_array( $result ) ) {
                $code = (int) wp_remote_retrieve_response_code( $result );
                if ( 200 !== $code ) {
                    self::halt( $provider, 'HTTP ' . $code . ': API durduruldu. Kota, ödeme ve erişim durumunu kontrol edin.' );
                    if ( 'openmap' === $provider && in_array( $code, [ 500, 502, 503, 504 ], true ) ) {
                        return new \WP_Error( 'growth_map_cooldown', self::status( $provider )['reason'] );
                    }
                }
            }
            return $result;
        } finally { if ( 'openmap' === $provider ) { self::release_discovery( $lock, $owner ); } else { delete_option( $lock ); } }
    }

    /** Server-only service account; no credential or response payload is persisted. */
    private static function google_config( string $provider ): array {
        $raw = Connections::server( 'CODELA_GROWTH_GOOGLE_MONITOR_JSON' );
        $account = json_decode( $raw, true );
        $resource = Connections::server( 'CODELA_GROWTH_' . strtoupper( $provider ) . '_KEY_RESOURCE' );
        if ( ! is_array( $account ) || 'service_account' !== ( $account['type'] ?? '' ) || ! is_string( $account['client_email'] ?? null ) || ! is_string( $account['private_key'] ?? null ) ||
             ! preg_match( '~^projects/([0-9]+)/locations/global/keys/[A-Za-z0-9_-]+$~D', $resource, $match ) || ! function_exists( 'openssl_sign' ) ) { return []; }
        return [ 'account' => $account, 'resource' => $resource, 'project' => $match[1] ];
    }

    private static function b64url( string $value ): string { return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' ); }

    private static function json( $response ): array {
        if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) { return []; }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        return is_array( $data ) && empty( $data['error'] ) ? $data : [];
    }

    private static function google_unbilled( string $provider, string $key ): bool {
        $config = self::google_config( $provider );
        if ( ! $config || ! $key ) { return false; }
        try {
            $a = $config['account']; $now = time();
            $jwt = self::b64url( wp_json_encode( [ 'alg' => 'RS256', 'typ' => 'JWT' ] ) ) . '.' . self::b64url( wp_json_encode( [
                'iss' => $a['client_email'], 'scope' => 'https://www.googleapis.com/auth/cloud-platform.read-only', 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 300,
            ] ) );
            $sig = '';
            if ( ! openssl_sign( $jwt, $sig, $a['private_key'], OPENSSL_ALGO_SHA256 ) ) { return false; }
            $args = [ 'timeout' => 8, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 32768 ];
            $token = self::json( wp_remote_post( 'https://oauth2.googleapis.com/token', $args + [ 'body' => [ 'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt . '.' . self::b64url( $sig ) ] ] ) );
            if ( ! is_string( $token['access_token'] ?? null ) || ! $token['access_token'] ) { return false; }
            $auth = $args + [ 'headers' => [ 'Authorization' => 'Bearer ' . $token['access_token'] ] ];
            // Bind actual key to the project being checked; prevent checking a
            // free project while using a different, billed project's key.
            $actual = self::json( wp_remote_get( 'https://apikeys.googleapis.com/v2/' . $config['resource'] . '/keyString', $auth ) );
            if ( ! is_string( $actual['keyString'] ?? null ) || ! hash_equals( $key, $actual['keyString'] ) ) { return false; }
            $project = self::json( wp_remote_get( 'https://cloudresourcemanager.googleapis.com/v3/projects/' . $config['project'], $auth ) );
            if ( 'projects/' . $config['project'] !== ( $project['name'] ?? '' ) || ! preg_match( '/^[a-z][a-z0-9-]{4,29}$/D', (string) ( $project['projectId'] ?? '' ) ) ) { return false; }
            $billing = self::json( wp_remote_get( 'https://cloudbilling.googleapis.com/v1/projects/' . $project['projectId'] . '/billingInfo', $auth ) );
            // A closed/suspended billing account is not a confirmed unbilled project.
            return array_key_exists( 'billingEnabled', $billing ) && false === $billing['billingEnabled'] && empty( $billing['billingAccountName'] ) && ( $billing['projectId'] ?? '' ) === $project['projectId'];
        } catch ( \Throwable $e ) { return false; }
    }
}
