<?php
namespace Codela\Modules\CustomerAcquisition;

defined( 'ABSPATH' ) || exit;

final class Automation {
    public const HOOK = 'codela_growth_discover';

    public static function config(): array {
        $saved = get_option( 'codela_growth_discovery', [] );
        $saved = is_array( $saved ) ? $saved : [];
        $config = wp_parse_args( $saved, self::defaults() );
        $config['targets'] = Targets::migrate( $saved );
        return $config;
    }

    public static function defaults(): array {
        return [
            'enabled' => 0, 'provider' => 'places', 'feed_url' => '', 'targets' => Targets::defaults(),
            'queries' => '',
            'rights' => '', 'services' => "Kurumsal web sitesi ve özel web tasarımı\nWooCommerce e-ticaret ve online mağaza\nÖzel WordPress eklentisi ve yazılım entegrasyonu\nTeknik bakım, destek ve sürekli geliştirme",
            'batch' => 2,
        ];
    }

    public static function secret( string $name ): string {
        // Server overrides encrypted panel keys; never return credentials to admin HTML.
        return Connections::credential( $name );
    }

    public static function schedule(): void {
        $s = self::config();
        if ( ! empty( $s['enabled'] ) && ! empty( $s['rights'] ) && codela_is_module_active( 'customer-acquisition' ) ) {
            if ( ! wp_next_scheduled( self::HOOK ) ) { wp_schedule_event( time() + 120, 'hourly', self::HOOK ); }
        } elseif ( wp_next_scheduled( self::HOOK ) ) {
            wp_clear_scheduled_hook( self::HOOK );
        }
    }

    public static function tick(): void {
        if ( ! codela_is_module_active( 'customer-acquisition' ) ) { return; }
        $s = self::config();
        if ( empty( $s['enabled'] ) || ! $s['rights'] || ! Store::ready() ) { return; }
        // Database option provides atomic exclusion; a stale lock requires
        // administrator review rather than silently overlapping external work.
        if ( ! add_option( 'codela_growth_discovery_lock', time(), '', false ) ) { return; }
        try {
            Store::research_prune();
            $candidates = self::discover( $s );
            if ( is_wp_error( $candidates ) ) {
                self::record( $candidates->get_error_message() );
                return;
            }
            $added = 0; $research = 0;
            foreach ( array_slice( $candidates, 0, max( 1, min( 3, (int) $s['batch'] ) ) ) as $candidate ) {
                $res = self::prepare_candidate( $candidate, $s );
                if ( true === $res ) { ++$added; }
                elseif ( 'research' === $res ) { ++$research; }
            }
            self::record( sprintf( '%d yeni taslak, %d inceleme fırsatı; hiçbir ileti gönderilmedi.', $added, $research ) );
        } catch ( \Throwable $e ) {
            self::record( 'Keşif işlemi tamamlanamadı. Sunucu ve API yapılandırmasını kontrol edin.' );
        } finally {
            delete_option( 'codela_growth_discovery_lock' );
        }
    }

    private static function record( string $text ): void {
        update_option( 'codela_growth_last_discovery', [ 'time' => time(), 'message' => $text ], false );
    }

    private static function discover( array $s ) {
        if ( 'places' === $s['provider'] ) {
            // Standard Places terms restrict extraction, prefetching and CRM
            // storage. This adapter is ONLY for a separately licensed use.
            $key = self::secret( 'CODELA_GROWTH_PLACES_KEY' );
            if ( ! $key || ! self::secret( 'CODELA_GROWTH_PLACES_LICENSE' ) ) {
                return new \WP_Error( 'customer-acquisition_places_license', 'Google Places için bu kullanım biçimini kapsayan özel lisans ve API anahtarı gerekli.' );
            }
            $plan = Targets::plan( $s['targets'] );
            if ( ! $plan ) { return new \WP_Error( 'customer-acquisition_queries', 'En az bir hizmet ve hedef sektör etkin olmalıdır.' ); }
            $position = max( 0, (int) get_option( 'codela_growth_service_cursor', 0 ) ) % count( $plan );
            $service = $plan[$position];
            $queries = Targets::lines( $s['targets'][$service]['queries'] );
            $cursor = max( 0, (int) get_option( 'codela_growth_query_cursor_' . $service, 0 ) ) % count( $queries );
            $response = wp_remote_post( 'https://places.googleapis.com/v1/places:searchText', [
                'timeout' => 12, 'sslverify' => true, 'redirection' => 0, 'limit_response_size' => 262144,
                'headers' => [ 'Content-Type' => 'application/json', 'X-Goog-Api-Key' => $key, 'X-Goog-FieldMask' => 'places.id,places.websiteUri' ],
                'body' => wp_json_encode( [ 'textQuery' => $queries[$cursor], 'languageCode' => 'tr', 'pageSize' => 10 ] ),
            ] );
            $data = self::decode( $response );
            if ( is_wp_error( $data ) ) { return $data; }
            update_option( 'codela_growth_service_cursor', $position + 1, false );
            update_option( 'codela_growth_query_cursor_' . $service, $cursor + 1, false );
            $results = [];
            foreach ( (array) ( $data['places'] ?? [] ) as $place ) {
                if ( is_array( $place ) && ! empty( $place['websiteUri'] ) ) {
                    $results[] = [ 'website' => (string) $place['websiteUri'], 'sector' => $queries[$cursor], 'service' => $service ];
                }
            }
            return self::new_candidates( $results, $s, false );
        }
        if ( ! SiteReview::url( (string) $s['feed_url'] ) ) {
            return new \WP_Error( 'customer-acquisition_feed', 'İzinli HTTPS firma veri kaynağı gerekli.' );
        }
        $headers = [ 'Accept' => 'application/json' ];
        $token = self::secret( 'CODELA_GROWTH_FEED_TOKEN' );
        if ( $token ) { $headers['Authorization'] = 'Bearer ' . $token; }
        $response = wp_safe_remote_get( $s['feed_url'], [ 'timeout' => 12, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 262144, 'headers' => $headers ] );
        $data = self::decode( $response );
        if ( is_wp_error( $data ) ) { return $data; }
        return self::new_candidates( (array) ( $data['companies'] ?? [] ), $s, true );
    }

    private static function new_candidates( array $rows, array $s, bool $feed ): array {
        $new = [];
        foreach ( array_slice( $rows, 0, 100 ) as $row ) {
            if ( ! is_array( $row ) ) { continue; }
            $sector = is_string( $row['sector'] ?? null ) ? sanitize_text_field( $row['sector'] ) : '';
            $service = is_string( $row['service'] ?? null ) ? $row['service'] : Targets::match( $sector, $s['targets'] );
            if ( ! Targets::enabled( $s['targets'], $service ) ) { continue; }
            if ( $feed && array_key_exists( 'website', $row ) && '' === $row['website'] && is_string( $row['name'] ?? null ) ) {
                $name = sanitize_text_field( $row['name'] );
                if ( $name ) {
                    $id = 'research:' . hash( 'sha256', strtolower( $name . '|' . $sector ) );
                    $new[$id] = [ 'name' => $name, 'website' => '', 'sector' => $sector, 'service' => $service ];
                }
                continue;
            }
            if ( ! is_string( $row['website'] ?? null ) ) { continue; }
            $url = SiteReview::url( $row['website'] );
            if ( ! $url || Store::exists( SiteReview::host( $url ), '' ) ) { continue; }
            $domain = SiteReview::host( $url );
            if ( isset( $new[$domain] ) ) { continue; }
            $new[$domain] = [ 'website' => $url, 'sector' => $sector, 'service' => $service ];
        }
        // Rotate even when some prospects have no verified contact or finding.
        $new = array_values( $new );
        if ( $new ) {
            $offset = (int) get_option( 'codela_growth_candidate_cursor', 0 ) % count( $new );
            $new = array_merge( array_slice( $new, $offset ), array_slice( $new, 0, $offset ) );
            update_option( 'codela_growth_candidate_cursor', $offset + 1, false );
        }
        return $new;
    }

    private static function decode( $response ) {
        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) { return new \WP_Error( 'customer-acquisition_provider', 'Veri kaynağı veya API yanıt vermedi.' ); }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        return is_array( $data ) ? $data : new \WP_Error( 'customer-acquisition_provider', 'Veri kaynağı geçerli JSON döndürmedi.' );
    }

    private static function prepare_candidate( array $row, array $s ) {
        if ( '' === $row['website'] ) {
            return 'feed' === $s['provider'] && Store::research_add( $row['name'], $row['sector'], $row['service'] ) ? 'research' : false;
        }
        $identity = Module::identity();
        if ( ! $identity['name'] || ! $identity['address'] || ! is_email( $identity['email'] ) || ! SiteReview::url( $identity['website'] ) || empty( $identity['registration'] ) ) { return false; }
        $site = $row['website'];
        $contact = SiteReview::find_contact( $site );
        if ( is_wp_error( $contact ) ) { return false; }
        $email = $contact['email'];
        if ( Store::exists( SiteReview::host( $site ), $email ) ) { return false; }
        $service = $row['service'];
        $findings = SiteReview::inspect( $site, $contact['source'], $email, $service );
        if ( is_wp_error( $findings ) && 'customer-acquisition_no_findings' !== $findings->get_error_code() ) { return false; }
        if ( is_wp_error( $findings ) ) { $findings = []; }
        $performance = self::performance( $site );
        if ( $performance ) { $findings[] = $performance; }
        if ( ! $findings ) {
            if ( 'feed' === $s['provider'] && ( 'software' === $service || 'commerce' === $service ) && Store::research_add( $contact['name'], $row['sector'], $service, $site ) ) { return 'research'; }
            return false;
        }
        $specific = SiteReview::specific( $findings );
        // Technical SEO findings alone do not establish an internal software need.
        if ( 'software' === $service && ! $specific ) {
            if ( 'feed' === $s['provider'] && Store::research_add( $contact['name'], $row['sector'], $service, $site ) ) { return 'research'; }
            return false;
        }
        $draft = self::draft( 'software' === $service ? array_values( array_filter( $findings, static function ( $finding ) { return SiteReview::specific( [ $finding ] ); } ) ) : $findings, $s, $identity, $service );
        $result = Store::insert( [
            'company' => $contact['name'], 'domain' => SiteReview::host( $site ), 'email' => $email, 'website' => $site,
            'source_url' => $contact['source'], 'sector' => substr( $row['sector'], 0, 100 ), 'service' => $service,
            'basis' => '', 'checked_by' => 0, 'checked_at' => time(), 'findings' => implode( "\n", $findings ), 'score' => Targets::score( $service, $findings, (bool) $performance, $specific ),
            'subject' => $draft['subject'], 'body' => $draft['body'], 'reply_to' => $identity['email'], 'status' => 'pending',
        ] );
        return ! is_wp_error( $result );
    }

    private static function performance( string $site ): string {
        $key = self::secret( 'CODELA_GROWTH_PAGESPEED_KEY' );
        if ( ! $key ) { return ''; }
        $url = add_query_arg( [ 'url' => $site, 'strategy' => 'mobile', 'category' => 'performance' ], 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed' );
        $data = self::decode( wp_remote_get( $url, [ 'timeout' => 25, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 4194304, 'headers' => [ 'X-Goog-Api-Key' => $key ] ] ) );
        if ( is_wp_error( $data ) ) { return ''; }
        $lighthouse = $data['lighthouseResult'] ?? [];
        $score = $lighthouse['categories']['performance']['score'] ?? null;
        if ( ! is_numeric( $score ) || $score < 0 || $score > 1 || $score >= 0.5 || ! empty( $lighthouse['runtimeError'] ) || SiteReview::host( (string) ( $lighthouse['finalDisplayedUrl'] ?? $lighthouse['finalUrl'] ?? '' ) ) !== SiteReview::host( $site ) ) { return ''; }
        return sprintf( 'PageSpeed Insights mobil laboratuvar ölçümünde performans puanı %d/100 olarak ölçüldü; gerçek kullanıcı ölçümü değildir.', round( 100 * $score ) );
    }

    private static function signal( string $finding ): string {
        // Fixed labels only; even unexpected or edited findings cannot leak data.
        if ( false !== strpos( $finding, 'viewport' ) ) { return 'mobile viewport missing'; }
        if ( false !== strpos( $finding, 'meta description' ) ) { return 'meta description missing'; }
        if ( false !== strpos( $finding, 'title etiketi' ) ) { return 'title missing'; }
        if ( 0 === strpos( $finding, 'Ana sayfanızda ürün veya katalog' ) ) { return 'catalog link observed, cart link not observed'; }
        if ( 0 === strpos( $finding, 'Ana sayfanızda bayi, teklif' ) ) { return 'public workflow link observed'; }
        if ( 0 === strpos( $finding, 'PageSpeed Insights mobil laboratuvar' ) ) { return 'mobile laboratory performance below 50'; }
        return 'other verified technical signal';
    }

    public static function draft( array $findings, array $s, array $identity, string $service = '' ): array {
        $offer = Targets::catalog()[$service]['offer'] ?? 'web siteleri ve dijital çözümler';
        // AI may choose the best verified evidence and an approved closing,
        // but cannot invent a finding, price, personal review or promise.
        $choices = [ 'İlgilenirseniz tespitlerimizi ve çözüm önerimizi paylaşabiliriz.', 'Bu konuda destek almak isterseniz birlikte değerlendirebiliriz.' ];
        $index = 0; $closing = 0;
        $findings = array_values( $findings );
        $provider = Connections::ai_provider();
        $selection = [];
        // Send only normalized technical categories and fixed service identifiers,
        // never firm names, domains, addresses, mail, custom settings or raw HTML.
        $signals = [];
        foreach ( $findings as $finding ) {
            $signals[] = self::signal( $finding );
        }
        $prompt = 'Select the most useful observed technical signal for the service and one closing index (0 or 1). Return only JSON {"finding":0,"closing":0}. Data: ' . wp_json_encode( [ 'signals' => $signals, 'service' => isset( Targets::catalog()[$service] ) ? $service : 'general' ] );
        try {
            if ( $findings && 'gemini' === $provider && ( $key = self::secret( 'CODELA_GROWTH_GEMINI_KEY' ) ) ) {
                $data = self::decode( Connections::gemini_request( $key, $prompt ) );
                if ( ! is_wp_error( $data ) ) { $selection = Connections::gemini_selection( $data ); }
            } elseif ( $findings && 'openai' === $provider && ( $key = self::secret( 'CODELA_GROWTH_OPENAI_KEY' ) ) ) {
                // Paid provider only when explicitly selected. Never a fallback.
                $data = self::decode( wp_remote_post( 'https://api.openai.com/v1/chat/completions', [
                    'timeout' => 15, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 65536,
                    'headers' => [ 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json' ],
                    'body' => wp_json_encode( [ 'model' => 'gpt-4o-mini', 'store' => false, 'response_format' => [ 'type' => 'json_object' ], 'messages' => [ [ 'role' => 'user', 'content' => $prompt ] ] ] ),
                ] ) );
                if ( ! is_wp_error( $data ) ) { $selection = json_decode( (string) ( $data['choices'][0]['message']['content'] ?? '' ), true ); }
            }
        } catch ( \Throwable $e ) { $selection = []; }
        if ( is_array( $selection ) && is_int( $selection['finding'] ?? null ) && is_int( $selection['closing'] ?? null ) && isset( $findings[$selection['finding']], $choices[$selection['closing']] ) ) {
            $index = $selection['finding']; $closing = $selection['closing'];
        }
        return [
            'subject' => 'Web siteniz hakkında kısa bir gözlem' . ( $service ? ' — ' . Targets::label( $service ) : '' ),
            'body' => "Merhaba,\n\n" . ( $findings[$index] ?? '' ) . "\n\nCodela olarak " . $offer . " alanında hizmet sunuyoruz. " . $choices[$closing] . "\n\nİyi çalışmalar,\n" . $identity['name'] . "\n" . $identity['registration'] . "\n" . $identity['website'] . "\n" . $identity['address'] . "\n" . $identity['email'] . "\n\nBu ileti hizmet tanıtımı amacıyla hazırlanmıştır. Bir daha ileti almak istemiyorsanız bu e-postaya ret bildirimiyle ücretsiz yanıt verebilirsiniz.",
        ];
    }
}
