<?php
namespace Codela\Modules\CustomerAcquisition;

defined( 'ABSPATH' ) || exit;

final class SiteReview {
    public static function url( string $raw ): string {
        $url = esc_url_raw( trim( $raw ), [ 'https' ] );
        $p = wp_parse_url( $url );
        if ( ! is_array( $p ) || 'https' !== ( $p['scheme'] ?? '' ) || empty( $p['host'] ) || isset( $p['user'] ) || isset( $p['pass'] ) || isset( $p['port'] ) || isset( $p['fragment'] ) || filter_var( $p['host'], FILTER_VALIDATE_IP ) || ! wp_http_validate_url( $url ) ) { return ''; }
        return $url;
    }

    public static function host( string $url ): string {
        return preg_replace( '/^www\./', '', strtolower( rtrim( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' ) ) );
    }

    public static function corporate_email( string $email, string $website ): bool {
        if ( ! is_email( $email ) || strlen( $email ) > 190 || ! self::url( $website ) ) { return false; }
        $parts = explode( '@', strtolower( $email ) );
        if ( 2 !== count( $parts ) || self::host( $website ) !== $parts[1] ) { return false; }
        if ( in_array( $parts[1], [ 'gmail.com', 'outlook.com', 'hotmail.com', 'yahoo.com', 'icloud.com', 'yandex.com', 'proton.me', 'example.com' ], true ) ) { return false; }
        return in_array( $parts[0], [ 'info', 'iletisim', 'contact', 'kurumsal', 'bilgi', 'office', 'hello', 'merhaba' ], true );
    }

    private static function fetch( string $url ) {
        if ( ! self::url( $url ) ) { return new \WP_Error( 'customer-acquisition_url', 'Güvenli HTTPS adresi gerekli.' ); }
        $response = wp_safe_remote_get( $url, [ 'timeout' => 8, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 524288, 'headers' => [ 'Accept' => 'text/html,application/xhtml+xml' ], 'user-agent' => 'CodelaGrowth/0.1 (site review)' ] );
        if ( is_wp_error( $response ) ) { return $response; }
        $type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
        if ( 200 !== wp_remote_retrieve_response_code( $response ) || ( false === strpos( $type, 'text/html' ) && false === strpos( $type, 'application/xhtml+xml' ) ) ) {
            return new \WP_Error( 'customer-acquisition_fetch', 'Sayfa doğrulanabilir HTML yanıtı vermedi. Yönlendirme varsa son HTTPS adresini girin.' );
        }
        return wp_remote_retrieve_body( $response );
    }

    public static function find_contact( string $website ) {
        $html = self::fetch( $website );
        if ( is_wp_error( $html ) ) { return $html; }
        $name = self::host( $website );
        if ( preg_match( '~<title\b[^>]*>([^<]+)</title\s*>~i', $html, $m ) ) {
            $name = sanitize_text_field( html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ?: $name;
        }
        $pages = [ $website => $html ];
        foreach ( [ '/iletisim', '/contact', '/bize-ulasin' ] as $path ) {
            $parts = wp_parse_url( $website );
            $url = 'https://' . $parts['host'] . $path;
            $pages[$url] = null;
        }
        foreach ( $pages as $url => $content ) {
            if ( null === $content ) { $content = self::fetch( $url ); }
            if ( is_wp_error( $content ) ) { continue; }
            // Restrict to independently published visible role addresses,
            // not guessed addresses or personal mailboxes.
            $content = preg_replace( '~<!--.*?-->|<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>~is', '', $content );
            preg_match_all( '~[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,15}~', html_entity_decode( $content, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $matches );
            foreach ( array_unique( $matches[0] ?? [] ) as $email ) {
                $email = strtolower( $email );
                if ( self::corporate_email( $email, $website ) ) { return [ 'email' => $email, 'source' => $url, 'name' => substr( $name, 0, 180 ) ]; }
            }
        }
        return new \WP_Error( 'customer-acquisition_contact', 'Doğrulanabilir kurumsal adres bulunamadı.' );
    }

    public static function inspect( string $website, string $source, string $email, string $service = '' ) {
        if ( ! self::corporate_email( $email, $website ) || self::host( $source ) !== self::host( $website ) ) { return new \WP_Error( 'customer-acquisition_contact', 'Kurumsal e-posta kaynağı doğrulanamadı.' ); }
        $html = self::fetch( $website );
        if ( is_wp_error( $html ) ) { return $html; }
        $contact = $source === $website ? $html : self::fetch( $source );
        if ( is_wp_error( $contact ) ) { return $contact; }
        $contact = html_entity_decode( $contact, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        if ( ! preg_match( '~(?<![a-z0-9._%+\-])' . preg_quote( $email, '~' ) . '(?![a-z0-9._%+\-])~i', $contact ) ) {
            return new \WP_Error( 'customer-acquisition_contact', 'Belirtilen kurumsal adres kaynak sayfasında bulunamadı.' );
        }
        // Do not infer rendering, performance, security or technology stack
        // from a single HTML request. Only report directly observed metadata.
        if ( ! preg_match( '~</head\s*>~i', $html ) ) { return new \WP_Error( 'customer-acquisition_html', 'HTML başlık bölümü eksik; güvenilir analiz yapılamadı.' ); }
        $head = preg_split( '~</head\s*>~i', $html, 2 )[0];
        $head = preg_replace( '~<!--.*?-->|<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>~is', '', $head );
        $findings = [];
        if ( ! preg_match( '~<meta\b[^>]*\bname\s*=\s*["\x27]?viewport(?:["\x27\s/>])~i', $head ) ) {
            $findings[] = 'Web sitenizin ana sayfasının HTML başlığında mobil görünüm için kullanılan viewport etiketini göremedik.';
        }
        if ( ! preg_match( '~<meta\b[^>]*\bname\s*=\s*["\x27]?description(?:["\x27\s/>])~i', $head ) ) {
            $findings[] = 'Ana sayfanızın HTML başlığında meta description etiketi bulunmadığını gözlemledik.';
        }
        if ( ! preg_match( '~<title\b[^>]*>\s*[^<\s][^<]*</title\s*>~i', $head ) ) {
            $findings[] = 'Ana sayfanızın HTML başlığında dolu bir title etiketi göremedik.';
        }
        $findings = array_merge( $findings, self::service_findings( $html, $service ) );
        return $findings ?: new \WP_Error( 'customer-acquisition_no_findings', 'Bu temel kontrolde doğrulanabilir bir eksiklik bulunmadı. Mesaj oluşturulmadı.' );
    }

    public static function service_findings( string $html, string $service ): array {
        $body = preg_replace( '~<!--.*?-->|<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>~is', '', $html );
        $links = [];
        preg_match_all( '~<a\b[^>]*\bhref\s*=\s*(["\x27])([^"\x27]+)\1~i', $body, $matches );
        foreach ( $matches[2] ?? [] as $href ) {
            $path = (string) parse_url( html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), PHP_URL_PATH );
            $links[] = strtolower( $path );
        }
        $has = static function ( string $pattern ) use ( $links ): bool {
            foreach ( $links as $path ) { if ( preg_match( $pattern, $path ) ) { return true; } }
            return false;
        };
        if ( 'commerce' === $service && $has( '~/(urun|urunler|product|products|kategori|catalog|katalog)(/|$)~' ) && ! $has( '~/(sepet|cart|checkout|odeme|magaza|shop)(/|$)~' ) ) {
            return [ 'Ana sayfanızda ürün veya katalog bağlantıları bulunuyor; incelediğimiz HTML içinde sepet ya da ödeme sayfası bağlantısı göremedik. Bu, sitenizin tamamında satış özelliği olmadığı anlamına gelmez.' ];
        }
        if ( 'software' === $service && $has( '~/(bayi|bayiler|bayilik|dealer|distributor|teklif|quote|rfq|servis)(/|$)~' ) ) {
            return [ 'Ana sayfanızda bayi, teklif veya servis sürecine ilişkin bir bağlantı gördük. Bu sürecin dijital altyapısı hakkında bir varsayımda bulunmuyoruz.' ];
        }
        return [];
    }

    public static function specific( array $findings ): bool {
        foreach ( $findings as $finding ) {
            if ( strpos( $finding, 'Ana sayfanızda ürün veya katalog' ) === 0 || strpos( $finding, 'Ana sayfanızda bayi, teklif' ) === 0 ) { return true; }
        }
        return false;
    }
}
