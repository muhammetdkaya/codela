<?php
namespace Codela\Modules\CustomerAcquisition;

defined( 'ABSPATH' ) || exit;

/** Only allow fixed API credentials. No arbitrary remote endpoint or secret name. */
final class Connections {
    public const GEMINI_MODEL = 'gemini-3.5-flash-lite';
    public static function catalog(): array {
        return [
            'places' => [ 'name' => 'Google Places (New)', 'constant' => 'CODELA_GROWTH_PLACES_KEY', 'description' => 'Firma keşfi. Otomatik kullanım için ayrı veri kullanım hakkı zorunludur.' ],
            'pagespeed' => [ 'name' => 'Google PageSpeed Insights', 'constant' => 'CODELA_GROWTH_PAGESPEED_KEY', 'description' => 'Mobil web sitesi performans analizi.' ],
            'gemini' => [ 'name' => 'Google Gemini', 'constant' => 'CODELA_GROWTH_GEMINI_KEY', 'description' => 'Gemini 3.5 Flash-Lite. Ücretsiz katman için faturalandırmasız ayrı AI Studio projesi kullanın.' ],
            'openai' => [ 'name' => 'OpenAI', 'constant' => 'CODELA_GROWTH_OPENAI_KEY', 'description' => 'Doğrulanmış bulgular arasından seçim ve ileti taslağı.' ],
        ];
    }

    public static function server( string $name ): string {
        $value = defined( $name ) ? constant( $name ) : getenv( $name );
        return is_string( $value ) ? trim( $value ) : '';
    }

    private static function master(): string {
        // Domain-separated key from server configuration, never an option in the database.
        $dedicated = self::server( 'CODELA_GROWTH_VAULT_KEY' );
        if ( strlen( $dedicated ) >= 32 ) { return hash_hkdf( 'sha256', $dedicated, 32, 'codela-growth-api-v1' ); }
        $key = self::server( 'AUTH_KEY' );
        $salt = self::server( 'AUTH_SALT' );
        if ( strlen( $key ) < 32 || strlen( $salt ) < 32 || $key === $salt || false !== stripos( $key . $salt, 'put your unique phrase here' ) ) { return ''; }
        return hash_hkdf( 'sha256', $key . "\0" . $salt, 32, 'codela-growth-api-v1' );
    }

    public static function writable(): bool {
        return '' !== self::master() && ( function_exists( 'sodium_crypto_secretbox' ) || ( function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) );
    }

    private static function option( string $provider ): string {
        return 'codela_growth_api_' . $provider;
    }

    private static function encrypt( string $provider, string $value ): string {
        $key = self::master();
        if ( '' === $key ) { return ''; }
        try {
            if ( function_exists( 'sodium_crypto_secretbox' ) ) {
                $nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
                return 'S1:' . base64_encode( $nonce . sodium_crypto_secretbox( $provider . "\0" . $value, $nonce, $key ) );
            }
            if ( function_exists( 'openssl_encrypt' ) ) {
                $nonce = random_bytes( 12 );
                $tag = '';
                $cipher = openssl_encrypt( $value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $provider, 16 );
                return is_string( $cipher ) ? 'G1:' . base64_encode( $nonce . $tag . $cipher ) : '';
            }
        } catch ( \Throwable $e ) { return ''; }
        return '';
    }

    private static function decrypt( string $provider, string $payload ): string {
        $key = self::master();
        if ( '' === $key ) { return ''; }
        $raw = base64_decode( substr( $payload, 3 ), true );
        if ( false === $raw ) { return ''; }
        try {
            if ( 0 === strpos( $payload, 'S1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) && strlen( $raw ) > SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
                $plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $key );
                $prefix = $provider . "\0";
                return is_string( $plain ) && 0 === strpos( $plain, $prefix ) ? substr( $plain, strlen( $prefix ) ) : '';
            }
            if ( 0 === strpos( $payload, 'G1:' ) && function_exists( 'openssl_decrypt' ) && strlen( $raw ) > 28 ) {
                $plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ), $provider );
                return is_string( $plain ) ? $plain : '';
            }
        } catch ( \Throwable $e ) { return ''; }
        return '';
    }

    public static function credential( string $name ): string {
        $server = self::server( $name );
        if ( '' !== $server ) { return $server; }
        foreach ( self::catalog() as $provider => $item ) {
            if ( $item['constant'] === $name ) {
                $payload = get_option( self::option( $provider ), '' );
                return is_string( $payload ) && $payload ? self::decrypt( $provider, $payload ) : '';
            }
        }
        return ''; // Other credentials, including Places licence and IMAP, remain server-only.
    }

    public static function source( string $provider ): string {
        $item = self::catalog()[$provider] ?? null;
        if ( ! $item ) { return ''; }
        if ( self::server( $item['constant'] ) ) { return 'server'; }
        if ( self::credential( $item['constant'] ) ) { return 'panel'; }
        return get_option( self::option( $provider ), '' ) ? 'unreadable' : '';
    }

    public static function save( string $provider, string $value ) {
        $item = self::catalog()[$provider] ?? null;
        if ( ! $item || self::server( $item['constant'] ) ) { return new \WP_Error( 'growth_api_server', 'Sunucu üzerinden tanımlanan anahtar panelden değiştirilemez.' ); }
        $value = trim( $value );
        if ( ! preg_match( '/^[A-Za-z0-9._~-]{10,512}$/D', $value ) ) { return new \WP_Error( 'growth_api_format', 'Geçerli API anahtarını boşluk veya satır sonu olmadan girin.' ); }
        $payload = self::encrypt( $provider, $value );
        if ( ! $payload || ! hash_equals( $value, self::decrypt( $provider, $payload ) ) ) { return new \WP_Error( 'growth_api_crypto', 'Güvenli şifreleme kullanılamıyor. Sunucu yapılandırmasını kontrol edin.' ); }
        update_option( self::option( $provider ), $payload, false );
        if ( ! hash_equals( $value, self::credential( $item['constant'] ) ) ) { return new \WP_Error( 'growth_api_save', 'Anahtar güvenli olarak kaydedilemedi.' ); }
        delete_option( self::option( $provider ) . '_test' );
        return 'Anahtar şifreli olarak kaydedildi.';
    }

    public static function remove( string $provider ) {
        if ( ! isset( self::catalog()[$provider] ) || 'server' === self::source( $provider ) ) { return new \WP_Error( 'growth_api_server', 'Sunucu üzerinden tanımlanan anahtar panelden silinemez.' ); }
        delete_option( self::option( $provider ) );
        delete_option( self::option( $provider ) . '_test' );
        if ( get_option( self::option( $provider ), '' ) ) { return new \WP_Error( 'growth_api_remove', 'Anahtar silinemedi.' ); }
        return 'Panel anahtarı silindi.';
    }

    private static function fingerprint( string $provider, string $key ): string {
        $master = self::master();
        return $master && $key ? hash_hmac( 'sha256', $provider . "\0" . $key, $master ) : '';
    }

    public static function last_test( string $provider ): array {
        $item = self::catalog()[$provider] ?? null;
        if ( ! $item ) { return []; }
        $key = self::credential( $item['constant'] );
        $fingerprint = self::fingerprint( $provider, $key );
        $row = get_option( self::option( $provider ) . '_test', [] );
        return $fingerprint && is_array( $row ) && isset( $row['fingerprint'] ) && hash_equals( $fingerprint, $row['fingerprint'] ) ? $row : [];
    }

    public static function ai_provider(): string {
        $value = get_option( 'codela_growth_ai_provider', 'gemini' );
        return in_array( $value, [ 'gemini', 'openai', 'local' ], true ) ? $value : 'local';
    }

    public static function gemini_request( string $key, string $prompt ) {
        return wp_remote_post( 'https://generativelanguage.googleapis.com/v1beta/models/' . self::GEMINI_MODEL . ':generateContent', [
            'timeout' => 20, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 65536,
            'headers' => [ 'Content-Type' => 'application/json', 'x-goog-api-key' => $key ],
            'body' => wp_json_encode( [
                'contents' => [ [ 'role' => 'user', 'parts' => [ [ 'text' => $prompt ] ] ] ],
                'generationConfig' => [
                    'maxOutputTokens' => 256,
                    'thinkingConfig' => [ 'thinkingLevel' => 'minimal' ],
                    'responseMimeType' => 'application/json',
                    'responseSchema' => [ 'type' => 'OBJECT', 'properties' => [ 'finding' => [ 'type' => 'INTEGER' ], 'closing' => [ 'type' => 'INTEGER' ] ], 'required' => [ 'finding', 'closing' ] ],
                ],
            ] ),
        ] );
    }

    public static function gemini_selection( array $data ): array {
        $candidate = $data['candidates'][0] ?? [];
        if ( ! is_array( $candidate ) || 'STOP' !== ( $candidate['finishReason'] ?? '' ) ) { return []; }
        $text = '';
        foreach ( (array) ( $candidate['content']['parts'] ?? [] ) as $part ) {
            if ( is_array( $part ) && empty( $part['thought'] ) && is_string( $part['text'] ?? null ) ) { $text .= $part['text']; }
        }
        $parsed = json_decode( $text, true );
        if ( ! is_array( $parsed ) || ! is_int( $parsed['finding'] ?? null ) || ! is_int( $parsed['closing'] ?? null ) ) { return []; }
        return [ 'finding' => $parsed['finding'], 'closing' => $parsed['closing'] ];
    }

    public static function test( string $provider ) {
        $item = self::catalog()[$provider] ?? null;
        $key = $item ? self::credential( $item['constant'] ) : '';
        if ( ! $key ) { return new \WP_Error( 'growth_api_missing', 'Önce API anahtarını kaydedin.' ); }
        $args = [ 'timeout' => 25, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 4194304 ];
        $ok = false; $code = 0;
        try {
            if ( 'places' === $provider ) {
                // Fixed, single known-place technical check; no prospect lookup, no persistence.
                $response = wp_remote_post( 'https://places.googleapis.com/v1/places:searchText', $args + [
                    'headers' => [ 'Content-Type' => 'application/json', 'X-Goog-Api-Key' => $key, 'X-Goog-FieldMask' => 'places.id' ],
                    'body' => wp_json_encode( [ 'textQuery' => 'Googleplex Mountain View California', 'pageSize' => 1 ] ),
                ] );
            } elseif ( 'pagespeed' === $provider ) {
                $response = wp_remote_get( 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=https%3A%2F%2Fexample.com%2F&strategy=mobile&category=performance', $args + [ 'headers' => [ 'X-Goog-Api-Key' => $key ] ] );
            } elseif ( 'gemini' === $provider ) {
                $response = self::gemini_request( $key, 'Return only a JSON object with finding: 0 and closing: 0.' );
            } else {
                $response = wp_remote_post( 'https://api.openai.com/v1/chat/completions', $args + [
                    'headers' => [ 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json' ],
                    'body' => wp_json_encode( [ 'model' => 'gpt-4o-mini', 'store' => false, 'max_tokens' => 16, 'messages' => [ [ 'role' => 'user', 'content' => 'Reply only OK.' ] ] ] ),
                ] );
            }
            if ( ! is_wp_error( $response ) ) {
                $code = (int) wp_remote_retrieve_response_code( $response );
                $data = json_decode( wp_remote_retrieve_body( $response ), true );
                if ( 200 === $code && is_array( $data ) && empty( $data['error'] ) ) {
                    $ok = 'places' === $provider ? ! empty( $data['places'][0]['id'] ) : ( 'pagespeed' === $provider ? is_numeric( $data['lighthouseResult']['categories']['performance']['score'] ?? null ) && empty( $data['lighthouseResult']['runtimeError'] ) : ( 'gemini' === $provider ? self::gemini_selection( $data ) === [ 'finding' => 0, 'closing' => 0 ] : ! empty( $data['choices'][0]['message']['content'] ) ) );
                }
            }
        } catch ( \Throwable $e ) { $ok = false; }
        // Never store or display raw provider responses, URLs with secrets, or exception text.
        $fingerprint = self::fingerprint( $provider, $key );
        if ( $fingerprint ) { update_option( self::option( $provider ) . '_test', [ 'ok' => $ok, 'code' => $code, 'at' => time(), 'fingerprint' => $fingerprint ], false ); }
        if ( ! $ok ) {
            $hint = in_array( $code, [ 401, 403 ], true ) ? 'Anahtar, API yetkisi veya IP kısıtlamasını kontrol edin.' : ( 429 === $code ? 'Kota veya faturalandırmayı kontrol edin.' : 'API erişimini, faturalandırmayı ve sunucu bağlantısını kontrol edin.' );
            return new \WP_Error( 'growth_api_test', 'Bağlantı testi başarısız' . ( $code ? ' (HTTP ' . $code . ')' : '' ) . '. ' . $hint );
        }
        return $item['name'] . ' bağlantı testi başarılı.' . ( 'places' === $provider ? ' Bu test veri kullanım izni değildir; keşif açılmadı.' : '' );
    }
}
