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

    public static function temporary( $error ): bool {
        return is_wp_error( $error ) && 'customer-acquisition_temporary' === $error->get_error_code();
    }

    private static function same_site_url( string $href, string $base ): string {
        if ( ! $href || strlen( $href ) > 500 || preg_match( '~[\x00-\x20]~', $href ) || false !== strpos( $href, '\\' ) ) { return ''; }
        $url = self::url( \WP_Http::make_absolute_url( $href, $base ) );
        return $url && self::host( $url ) === self::host( $base ) ? $url : '';
    }

    private static function fetch( string $url, ?string &$final_url = null ) {
        if ( ! self::url( $url ) ) { return new \WP_Error( 'customer-acquisition_url', 'Güvenli HTTPS adresi gerekli.' ); }
        $seen = [];
        for ( $hop = 0; $hop <= 2; ++$hop ) {
            $seen[$url] = true;
            $response = wp_safe_remote_get( $url, [ 'timeout' => 8, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 524288, 'headers' => [ 'Accept' => 'text/html,application/xhtml+xml' ], 'user-agent' => 'CodelaGrowth/0.1 (site review)' ] );
            if ( is_wp_error( $response ) ) { return new \WP_Error( 'customer-acquisition_temporary', 'Web sitesine geçici olarak ulaşılamadı.' ); }
            $code = (int) wp_remote_retrieve_response_code( $response );
            if ( in_array( $code, [ 301, 302, 303, 307, 308 ], true ) ) {
                $location = wp_remote_retrieve_header( $response, 'location' );
                $next = is_string( $location ) ? self::same_site_url( $location, $url ) : '';
                if ( ! $next || isset( $seen[$next] ) || $hop === 2 ) { return new \WP_Error( 'customer-acquisition_fetch', 'Güvenli site yönlendirmesi doğrulanamadı.' ); }
                $url = $next;
                continue;
            }
            if ( 408 === $code || 429 === $code || $code >= 500 ) { return new \WP_Error( 'customer-acquisition_temporary', 'Web sitesi geçici HTTP hatası verdi.' ); }
            $type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
            if ( 200 !== $code || ( false === strpos( $type, 'text/html' ) && false === strpos( $type, 'application/xhtml+xml' ) ) ) {
                return new \WP_Error( 'customer-acquisition_fetch', 'Sayfa doğrulanabilir HTML yanıtı vermedi.' );
            }
            $final_url = $url;
            return wp_remote_retrieve_body( $response );
        }
        return new \WP_Error( 'customer-acquisition_fetch', 'Yönlendirme sınırı aşıldı.' );
    }

    /** First-party structured data only: do not infer employee count from a brand name. */
    public static function company_fit( string $html, string $website ): string {
        if ( Targets::excluded_domain( self::host( $website ) ) ) { return 'excluded'; }
        preg_match_all( '~<script\\b[^>]*\\btype\\s*=\\s*["\\x27]application/ld\\+json["\\x27][^>]*>(.*?)</script\\s*>~is', $html, $matches );
        $fit = 'unknown';
        foreach ( array_slice( $matches[1] ?? [], 0, 20 ) as $raw ) {
            $data = json_decode( trim( $raw ), true, 32 );
            if ( ! is_array( $data ) ) { continue; }
            $nodes = array_values( $data ) === $data ? $data : array_merge( [ $data ], is_array( $data['@graph'] ?? null ) ? $data['@graph'] : [] );
            foreach ( array_slice( $nodes, 0, 100 ) as $node ) {
                if ( ! is_array( $node ) || ! array_intersect( (array) ( $node['@type'] ?? [] ), [ 'Organization', 'Corporation', 'LocalBusiness', 'Store', 'OnlineStore', 'ProfessionalService' ] ) ) { continue; }
                $url = $node['url'] ?? '';
                if ( ! is_string( $url ) || ! $url || self::host( $url ) !== self::host( $website ) ) { continue; }
                $employees = $node['numberOfEmployees'] ?? null;
                $minimum = is_array( $employees ) ? ( $employees['minValue'] ?? $employees['value'] ?? null ) : $employees;
                if ( is_numeric( $minimum ) && (float) $minimum >= 250 ) { return 'excluded'; }
                $maximum = is_array( $employees ) ? ( $employees['maxValue'] ?? $employees['value'] ?? null ) : $employees;
                if ( is_numeric( $maximum ) && (float) $maximum > 0 && (float) $maximum < 250 ) { $fit = 'small'; }
            }
        }
        return $fit;
    }

    public static function find_contact( string $website, bool $qualify = false ) {
        $final = $website;
        $html = self::fetch( $website, $final );
        if ( is_wp_error( $html ) ) { return $html; }
        $fit = $qualify ? self::company_fit( $html, $website ) : 'unknown';
        if ( 'excluded' === $fit ) { return new \WP_Error( 'customer-acquisition_target_excluded', 'Firma hedef kitle dışında.' ); }
        $name = self::host( $website );
        if ( preg_match( '~<title\b[^>]*>([^<]+)</title\s*>~i', $html, $m ) ) {
            $name = sanitize_text_field( html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ?: $name;
        }
        $pages = [ $final => $html ];
        $visible = preg_replace( '~<!--.*?-->|<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>~is', '', $html );
        preg_match_all( '~<a\b[^>]*\bhref\s*=\s*(["\x27])([^"\x27]+)\1~i', $visible, $links );
        foreach ( $links[2] ?? [] as $href ) {
            $href = html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            $url = self::same_site_url( $href, $final );
            if ( $url && preg_match( '~(?:iletisim|iletişim|contact|bize[-_/]?ulas|reach-us)~iu', (string) wp_parse_url( $url, PHP_URL_PATH ) ) && ! array_key_exists( $url, $pages ) ) { $pages[$url] = null; }
            if ( count( $pages ) >= 4 ) { break; }
        }
        foreach ( [ '/iletisim', '/contact', '/bize-ulasin' ] as $path ) {
            if ( count( $pages ) >= 4 ) { break; }
            $url = 'https://' . wp_parse_url( $final, PHP_URL_HOST ) . $path;
            if ( ! array_key_exists( $url, $pages ) ) { $pages[$url] = null; }
        }
        $temporary = null;
        foreach ( $pages as $url => $content ) {
            if ( null === $content ) { $content = self::fetch( $url ); }
            if ( is_wp_error( $content ) ) { if ( self::temporary( $content ) ) { $temporary = $content; } continue; }
            // Restrict to independently published visible role addresses,
            // not guessed addresses or personal mailboxes.
            $content = preg_replace( '~<!--.*?-->|<script\b[^>]*>.*?</script\s*>|<style\b[^>]*>.*?</style\s*>~is', '', $content );
            preg_match_all( '~[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,15}~', html_entity_decode( $content, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $matches );
            foreach ( array_unique( $matches[0] ?? [] ) as $email ) {
                $email = strtolower( $email );
                if ( self::corporate_email( $email, $website ) ) { return [ 'email' => $email, 'source' => $url, 'name' => substr( $name, 0, 180 ), 'fit' => $fit ]; }
            }
        }
        return $temporary ?: new \WP_Error( 'customer-acquisition_contact', 'Doğrulanabilir kurumsal adres bulunamadı.' );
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
