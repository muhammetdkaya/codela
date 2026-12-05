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
        // Places is permanently unavailable under the no-new-spend policy.
        if ( 'places' === $config['provider'] ) { $config['provider'] = 'openmap'; $config['enabled'] = 0; }
        if ( ! in_array( $config['provider'], [ 'openmap', 'feed' ], true ) ) { $config['provider'] = 'openmap'; $config['enabled'] = 0; }
        if ( Module::external_only() ) { $config['enabled'] = 0; }
        return $config;
    }

    public static function defaults(): array {
        return [
            'enabled' => 0, 'provider' => 'openmap', 'feed_url' => '', 'targets' => Targets::defaults(),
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
        if ( Module::external_only() ) {
            wp_clear_scheduled_hook( self::HOOK );
            wp_clear_scheduled_hook( 'codela_growth_discover_now' );
            return;
        }
        $s = self::config();
        $cost = CostGuard::status( $s['provider'] );
        $temporary = 'openmap' === $s['provider'] && ( $cost['retry_at'] || ( $cost['count'] >= $cost['limit'] && 'Günlük güvenlik sınırı doldu. Yeni UTC gününe kadar kapalı.' === $cost['reason'] ) );
        $pending = 'openmap' === $s['provider'] && Store::research_pending( $s['targets'], true );
        if ( ! empty( $s['enabled'] ) && self::source_ready( $s ) && ( ! $cost['reason'] || $temporary || $pending ) && codela_is_module_active( 'customer-acquisition' ) ) {
            if ( ! wp_next_scheduled( self::HOOK ) ) { wp_schedule_event( time() + 120, 'hourly', self::HOOK ); }
        } elseif ( wp_next_scheduled( self::HOOK ) ) {
            wp_clear_scheduled_hook( self::HOOK );
        }
    }

    public static function tick(): void {
        if ( Module::external_only() ) { return; }
        if ( ! codela_is_module_active( 'customer-acquisition' ) ) { return; }
        $s = self::config();
        if ( empty( $s['enabled'] ) || ! self::source_ready( $s ) || ! Store::ready() ) { return; }
        if ( 'openmap' !== $s['provider'] && CostGuard::status( $s['provider'] )['reason'] ) { self::record( CostGuard::status( $s['provider'] )['reason'] ); return; }
        // Read-only discovery can recover expired locks.
        $owner = CostGuard::claim_discovery( 'codela_growth_discovery_lock' );
        if ( ! $owner ) { return; }
        try {
            if ( Module::external_only() ) { return; }
            Store::research_prune();
            if ( 'openmap' === $s['provider'] ) { self::tick_openmap( $s ); return; }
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
            self::record( sprintf( '%d yeni aday, %d incelendi, %d yeni taslak, %d inceleme fırsatı; hiçbir ileti gönderilmedi.', count( $candidates ), min( count( $candidates ), max( 1, min( 3, (int) $s['batch'] ) ) ), $added, $research ) );
        } catch ( \Throwable $e ) {
            self::record( 'Keşif tamamlanamadı. Bağlantılar bölümünü kontrol edin.' );
        } finally {
            CostGuard::release_discovery( 'codela_growth_discovery_lock', $owner );
        }
    }

    public static function map_wait_reason(): string {
        $reason = CostGuard::status( 'openmap' )['reason'];
        if ( $reason ) { return $reason; }
        $retry = (int) get_option( 'codela_growth_openmap_retry_at', 0 );
        if ( self::OPENMAP_ENDPOINT !== get_option( 'codela_growth_openmap_retry_endpoint', '' ) ) { $retry = 0; }
        return $retry > time() ? 'Harita yanıtı geçici olarak başarısız oldu. Sonraki sorgu: ' . wp_date( 'd.m.Y H:i', $retry ) . '.' : '';
    }

    private static function tick_openmap( array $s ): void {
        // Consume the durable queue first; never spend another map request
        // while there are eligible unprocessed candidates.
        $pending = Store::research_pending( $s['targets'] );
        $new = 0;
        $wait = '';
        if ( ! $pending ) {
            $wait = self::map_wait_reason();
            if ( ! $wait ) {
                $found = self::discover_openmap( $s );
                if ( is_wp_error( $found ) ) { $wait = $found->get_error_message(); }
                else { $new = count( $found ); }
            }
            $pending = Store::research_pending( $s['targets'] );
        }
        $checked = 0; $drafts = 0; $research = 0;
        foreach ( array_slice( $pending, 0, max( 1, min( 3, (int) $s['batch'] ) ), true ) as $id => $candidate ) {
            if ( Store::exists( SiteReview::host( $candidate['website'] ), '' ) ) {
                Store::research_remove( $id );
                continue;
            }
            ++$checked;
            $res = self::prepare_candidate( $candidate, $s );
            if ( true === $res ) { ++$drafts; }
            elseif ( 'research' === $res ) { ++$research; }
            elseif ( Store::exists( SiteReview::host( $candidate['website'] ), '' ) ) { Store::research_remove( $id ); }
            else { self::retain_research( $candidate, 'review' ); }
        }
        $remaining = count( Store::research_pending( $s['targets'] ) );
        self::record( sprintf( '%d yeni aday kaydedildi, %d incelendi, %d yeni taslak, %d inceleme fırsatı, %d sırada; hiçbir ileti gönderilmedi.', $new, $checked, $drafts, $research, $remaining ) . ( $wait ? ' ' . $wait : '' ) );
    }

    private static function record( string $text ): void {
        update_option( 'codela_growth_last_discovery', [ 'time' => time(), 'message' => $text ], false );
    }

    public static function source_ready( array $s ): bool {
        if ( 'openmap' === $s['provider'] ) { return (bool) self::openmap_plan( $s['targets'] ); }
        return 'feed' === $s['provider'] && ! empty( $s['rights'] ) && (bool) SiteReview::url( (string) $s['feed_url'] ) && (bool) Targets::plan( $s['targets'] );
    }

    // Fixed, bounded Istanbul discovery; no arbitrary query text, credentials,
    // personal contact fields or coordinates are retained from the open map.
    public static function openmap_plan( array $groups ): array {
        $selectors = [
            'commerce' => [ [ 'shop', 'clothes|fashion|shoes|bag|jewelry|boutique|cosmetics' ], [ 'shop', 'furniture|interior_decoration|fabric|houseware|tiles|doityourself|hardware|car_parts' ], [ 'shop', 'deli|farm|health_food|gift|beauty|electronics' ] ],
            'web' => [ [ 'office', 'architect|engineer|construction_company|estate_agent|consulting|logistics|company' ], [ 'tourism', 'hotel|guest_house' ], [ 'craft', 'carpenter|metal_construction|painter|tiler|manufacturer' ] ],
            'support' => [ [ 'shop', 'clothes|furniture|cosmetics|electronics|sports|shoes|jewelry' ], [ 'office', 'company|consulting|it|advertising_agency' ] ],
            'software' => [ [ 'office', 'logistics|construction_company|company|engineer' ], [ 'shop', 'wholesale|car_parts|trade|hardware' ], [ 'industrial', 'factory|warehouse|manufacturing' ] ],
        ];
        $plan = [];
        for ( $round = 0; $round < 10; $round++ ) {
            foreach ( $selectors as $service => $filters ) {
                if ( Targets::enabled( $groups, $service ) && $round < (int) $groups[$service]['weight'] ) {
                    $plan[] = [ 'service' => $service, 'filters' => $filters ];
                }
            }
        }
        return $plan;
    }

    public static function openmap_query( array $filter, int $tile, string $website_key = 'website' ): string {
        if ( ! in_array( $website_key, [ 'website', 'contact:website' ], true ) ) { return ''; }
        $allowed = [ 'shop', 'office', 'tourism', 'craft', 'industrial' ];
        if ( ! in_array( $filter[0] ?? '', $allowed, true ) || ! preg_match( '/^[a-z_]+(?:\|[a-z_]+)*$/D', $filter[1] ?? '' ) ) { return ''; }
        // Small urban cells first, rather than beginning in the Marmara Sea.
        // Rotate all cells with the existing per-service cursor.
        $cells = [
            [ 41.015, 28.755 ], [ 41.045, 28.785 ], [ 41.065, 28.900 ], [ 41.005, 28.940 ],
            [ 41.055, 28.970 ], [ 41.095, 29.000 ], [ 40.975, 29.045 ], [ 40.965, 29.130 ],
            [ 40.920, 29.170 ], [ 40.880, 29.240 ], [ 41.005, 28.675 ], [ 41.065, 28.700 ],
            [ 41.100, 28.805 ], [ 41.105, 28.920 ], [ 41.015, 29.100 ], [ 41.060, 29.135 ],
        ];
        [ $south, $west ] = $cells[max( 0, $tile ) % count( $cells )];
        $bbox = implode( ',', array_map( static function ( $n ) { return number_format( $n, 3, '.', '' ); }, [ $south, $west, $south + 0.045, $west + 0.065 ] ) );
        $tag = '["' . $filter[0] . '"~"^(' . $filter[1] . ')$"]';
        // One website key per request, with a bounded but realistic RAM budget.
        // Overpass maxsize is execution RAM, not the HTTP response byte limit.
        return '[out:json][timeout:25][maxsize:134217728];nwr' . $tag . '["' . $website_key . '"](' . $bbox . ');out tags 40;';
    }

    public static function openmap_candidates( array $data, string $service ): array {
        $out = [];
        $priority = [];
        $excluded = [];
        if ( ! isset( Targets::catalog()[$service] ) || ! empty( $data['remark'] ) || ! is_array( $data['elements'] ?? null ) ) { return []; }
        foreach ( array_slice( $data['elements'], 0, 40 ) as $item ) {
            if ( ! is_array( $item ) || ! is_array( $item['tags'] ?? null ) ) { continue; }
            // Only take the published website pointer. Do not copy OSM names,
            // emails, telephone numbers, addresses or location coordinates.
            foreach ( [ 'website', 'contact:website' ] as $key ) {
                $raw = $item['tags'][$key] ?? '';
                if ( ! is_string( $raw ) || strlen( $raw ) > 500 ) { continue; }
                $url = SiteReview::url( preg_replace( '~^http://~i', 'https://', trim( $raw ) ) );
                if ( ! $url ) { continue; }
                $host = SiteReview::host( $url );
                if ( ! $host || in_array( $host, [ 'facebook.com', 'instagram.com', 'linkedin.com', 'youtube.com', 'tiktok.com', 'maps.google.com', 'google.com', 'linktr.ee' ], true ) || ( function_exists( 'home_url' ) && $host === SiteReview::host( home_url( '/' ) ) ) ) { continue; }
                $rank = Targets::map_priority( $item['tags'] );
                if ( Targets::excluded_domain( $host ) || $rank < 0 ) { $excluded[$host] = true; break; }
                $priority[$host] = min( $priority[$host] ?? $rank, $rank );
                $out[$host] = [ 'website' => $url, 'sector' => 'İstanbul · ' . Targets::label( $service ), 'service' => $service ];
                break;
            }
        }
        $out = array_diff_key( $out, $excluded );
        uksort( $out, static fn( $left, $right ) => $priority[$right] <=> $priority[$left] );
        return array_values( $out );
    }

    public const OPENMAP_ENDPOINT = 'https://ovp.dresel.systems/api/interpreter';

    private static function discover_openmap( array $s ) {
        $plan = self::openmap_plan( $s['targets'] );
        if ( ! $plan ) { return new \WP_Error( 'growth_openmap_targets', 'En az bir hizmet seçin.' ); }
        $position = max( 0, (int) get_option( 'codela_growth_openmap_cursor', 0 ) );
        // Best-effort one-time replay of the last pre-queue successful slot.
        // Never reset daily counters or rewind the ongoing rotation.
        $replay = $position > 0 && ! get_option( 'codela_growth_openmap_replay_done', false );
        $entry = $plan[( $replay ? $position - 1 : $position ) % count( $plan )];
        $service = $entry['service'];
        $cursor_key = 'codela_growth_openmap_cursor_' . $service;
        $stored_cursor = max( 0, (int) get_option( $cursor_key, 0 ) );
        $cursor = $replay ? max( 0, $stored_cursor - 1 ) : $stored_cursor;
        $filters = $entry['filters'];
        $pass = intdiv( $cursor, count( $filters ) );
        $website_key = $pass % 2 ? 'contact:website' : 'website';
        $query = self::openmap_query( $filters[$cursor % count( $filters )], intdiv( $pass, 2 ), $website_key );
        if ( ! $query ) { return new \WP_Error( 'growth_openmap_query', 'Keşif sorgusu oluşturulamadı.' ); }
        $result = CostGuard::run( 'openmap', static function () use ( $query ) {
            // Operator permits commercial use. Europe extract includes Turkey.
            // One reserved request; no alternate-host retry.
            return wp_remote_post( self::OPENMAP_ENDPOINT, [
                'timeout' => 45, 'sslverify' => true, 'redirection' => 0, 'limit_response_size' => 524288,
                'user-agent' => 'CodelaGrowth/1.0 (https://codela.dev; bounded business website discovery)',
                'headers' => [ 'Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded' ],
                'body' => http_build_query( [ 'data' => $query ], '', '&', PHP_QUERY_RFC3986 ),
            ] );
        } );
        $data = self::decode_openmap( $result );
        if ( is_wp_error( $data ) ) {
            // CostGuard owns hard blocks and HTTP gateway cooldowns.
            // A 200 HTML/invalid body must also be rate-limited, and the
            // next normal attempt must not be stuck on the same query.
            if ( ! is_wp_error( $result ) && 200 === (int) wp_remote_retrieve_response_code( $result ) ) {
                update_option( 'codela_growth_openmap_retry_endpoint', self::OPENMAP_ENDPOINT, false );
                update_option( 'codela_growth_openmap_retry_at', time() + 3600, false );
                if ( $replay ) {
                    $attempts = (int) get_option( 'codela_growth_openmap_replay_attempts', 0 ) + 1;
                    update_option( 'codela_growth_openmap_replay_attempts', $attempts, false );
                    if ( $attempts >= 2 ) { update_option( 'codela_growth_openmap_replay_done', 1, false ); }
                } else {
                    update_option( 'codela_growth_openmap_replay_done', 1, false );
                    update_option( 'codela_growth_openmap_cursor', $position + 1, false );
                    update_option( $cursor_key, $stored_cursor + 1, false );
                }
            }
            return $data;
        }
        $rows = self::new_candidates( self::openmap_candidates( $data, $service ), $s, false );
        $saved = [];
        foreach ( $rows as $row ) {
            $id = hash( 'sha256', SiteReview::host( $row['website'] ) );
            if ( isset( Store::research()[$id] ) || Store::exists( SiteReview::host( $row['website'] ), '' ) ) { continue; }
            if ( 'research' !== self::retain_research( $row, 'queued' ) ) {
                return new \WP_Error( 'growth_map_storage', 'Adaylar tamamen kaydedilemedi; sorgu konumu korunuyor.' );
            }
            $saved[] = $row;
        }
        delete_option( 'codela_growth_openmap_retry_at' );
        update_option( 'codela_growth_openmap_replay_done', 1, false );
        if ( ! $replay ) {
            update_option( 'codela_growth_openmap_cursor', $position + 1, false );
            update_option( $cursor_key, $stored_cursor + 1, false );
        }
        return $saved;
    }

    private static function discover( array $s ) {
        if ( 'openmap' === $s['provider'] ) { return self::discover_openmap( $s ); }
        if ( 'feed' !== $s['provider'] ) { return new \WP_Error( 'growth_source', 'Keşif kaynağı kapalı.' ); }
        if ( ! SiteReview::url( (string) $s['feed_url'] ) ) {
            return new \WP_Error( 'customer-acquisition_feed', 'İzinli HTTPS firma veri kaynağı gerekli.' );
        }
        $headers = [ 'Accept' => 'application/json' ];
        $token = self::secret( 'CODELA_GROWTH_FEED_TOKEN' );
        if ( $token ) { $headers['Authorization'] = 'Bearer ' . $token; }
        $response = CostGuard::run( 'feed', static function () use ( $s, $headers ) { return wp_safe_remote_get( $s['feed_url'], [ 'timeout' => 12, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 262144, 'headers' => $headers ] ); }, '', $s['feed_url'] );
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
            if ( ! $url || Targets::excluded_domain( SiteReview::host( $url ) ) || Store::exists( SiteReview::host( $url ), '' ) ) { continue; }
            $domain = SiteReview::host( $url );
            if ( isset( $new[$domain] ) ) { continue; }
            $new[$domain] = [ 'website' => $url, 'sector' => $sector, 'service' => $service ];
        }
        // Map results are already prioritized and persisted before review.
        // Rotate only the feed, where a batch may otherwise starve later rows.
        $new = array_values( $new );
        if ( $feed && $new ) {
            $offset = (int) get_option( 'codela_growth_candidate_cursor', 0 ) % count( $new );
            $new = array_merge( array_slice( $new, $offset ), array_slice( $new, 0, $offset ) );
            update_option( 'codela_growth_candidate_cursor', $offset + 1, false );
        }
        return $new;
    }

    // Do not store raw response bodies, headers, personal data or provider HTML.
    // Only verified Overpass JSON or OSM XML is allowed to become candidates.
    public static function decode_openmap( $response ) {
        if ( is_wp_error( $response ) ) { return $response; }
        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( 200 !== $code ) { return new \WP_Error( 'growth_map_http', 'Açık harita HTTP ' . $code . ' yanıtı verdi.' ); }
        $body = (string) wp_remote_retrieve_body( $response );
        $bytes = strlen( $body );
        $type = strtolower( trim( explode( ';', (string) wp_remote_retrieve_header( $response, 'content-type' ), 2 )[0] ) );
        $type = preg_match( '~^[a-z0-9.+-]+/[a-z0-9.+-]+$~D', $type ) ? substr( $type, 0, 80 ) : 'belirtilmedi';
        $meta = sprintf( 'HTTP 200 · %s · %d bayt', $type, $bytes );
        $body = trim( preg_replace( '/^\xEF\xBB\xBF/', '', $body ) );
        if ( '' === $body ) { return new \WP_Error( 'growth_map_empty', 'Açık harita boş yanıt verdi. ' . $meta ); }
        $data = json_decode( $body, true );
        if ( is_array( $data ) && isset( $data['elements'] ) && is_array( $data['elements'] ) ) {
            if ( ! empty( $data['remark'] ) ) {
                $reason = is_string( $data['remark'] ) ? self::openmap_error_category( $data['remark'] ) : '';
                return new \WP_Error( 'growth_map_partial', 'Açık harita eksik yanıt verdi.' . ( $reason ? ' ' . $reason . '.' : '' ) . ' ' . $meta );
            }
            return $data;
        }
        if ( JSON_ERROR_NONE === json_last_error() ) { return new \WP_Error( 'growth_map_schema', 'Açık harita beklenen veri yapısını döndürmedi. ' . $meta ); }
        // XHTML error pages may start with an XML declaration. Do not pass
        // those pages to the XML parser or relax entity / DTD protections.
        if ( preg_match( '~^\s*(?:<\?xml[^?]*\?>\s*)?(?:<!doctype\s+html\b|<html\b|<head\b|<body\b)~i', $body ) || ( 'text/html' === $type && ! preg_match( '~^\s*(?:<\?xml[^?]*\?>\s*)?<osm\b~i', $body ) ) ) {
            $category = 'HTML sayfası';
            // Report only fixed diagnostic categories, not arbitrary remote text.
            if ( preg_match( '~\b(?:captcha|access denied|forbidden|request blocked|challenge)\b~i', $body ) ) { $category = 'erişim kontrolü sayfası'; }
            elseif ( preg_match( '~\b(?:parse error|static error|syntax error)\b~i', $body ) ) { $category = 'sorgu hata sayfası'; }
            elseif ( preg_match( '~\b(?:runtime error|timed out|timeout|overloaded|rate limit)\b~i', $body ) ) { $category = 'sunucu hata sayfası'; }
            $reason = self::openmap_error_category( $body );
            return new \WP_Error( 'growth_map_html', 'Açık harita veri yerine ' . $category . ' döndürdü.' . ( $reason ? ' ' . $reason . '.' : '' ) . ' ' . $meta );
        }
        if ( preg_match( '~^\s*(?:<\?xml\b|<osm\b)~i', $body ) ) {
            if ( ! function_exists( 'simplexml_load_string' ) || preg_match( '~<!\s*(?:DOCTYPE|ENTITY)\b~i', $body ) ) {
                return new \WP_Error( 'growth_map_xml', 'Açık harita XML yanıtı güvenli biçimde okunamadı. ' . $meta );
            }
            $xml = simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
            if ( false === $xml || 'osm' !== $xml->getName() || isset( $xml->remark ) ) {
                return new \WP_Error( 'growth_map_xml', 'Açık harita eksik veya geçersiz XML yanıtı verdi. ' . $meta );
            }
            // Retain only public website pointers, never unrelated OSM tags.
            $elements = [];
            foreach ( $xml->children() as $item ) {
                if ( ! in_array( $item->getName(), [ 'node', 'way', 'relation' ], true ) ) { continue; }
                $tags = [];
                foreach ( $item->tag as $tag ) {
                    $key = (string) $tag['k'];
                    if ( in_array( $key, [ 'website', 'contact:website' ], true ) ) { $tags[$key] = (string) $tag['v']; }
                }
                $elements[] = [ 'tags' => $tags ];
                if ( count( $elements ) >= 40 ) { break; }
            }
            return [ 'elements' => $elements ];
        }
        return new \WP_Error( 'growth_map_json', 'Açık harita geçersiz JSON döndürdü. ' . $meta . ( $bytes >= 524288 ? ' Yanıt boyut sınırına ulaştı.' : '' ) );
    }

    // Match documented provider errors, never display arbitrary remote text.
    private static function openmap_error_category( string $message ): string {
        if ( preg_match( '~Unix_Socket|osm3s_osm_base|open64:.*No such file~i', $message ) ) { return 'Harita sunucusunun veri bağlantısı çalışmıyor'; }
        if ( preg_match( '~(?:ran|run) out of memory|memory (?:limit|exhausted)~i', $message ) ) { return 'Sorgu bellek sınırı'; }
        if ( preg_match( '~request_read_and_idx::timeout|dispatcher.*turned off|server is probably too busy|overcrowded|overloaded~i', $message ) ) { return 'Harita sunucusu meşgul veya hizmet dışı'; }
        if ( preg_match( '~query timed out|query timeout|time limit~i', $message ) ) { return 'Sorgu zaman aşımı'; }
        if ( preg_match( '~rate limit|quota of your IP|too many requests~i', $message ) ) { return 'Harita istek sınırı'; }
        return '';
    }

    private static function decode( $response ) {
        if ( is_wp_error( $response ) ) { return $response; }
        if ( 200 !== wp_remote_retrieve_response_code( $response ) ) { return new \WP_Error( 'customer-acquisition_provider', 'Veri kaynağı veya API yanıt vermedi.' ); }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        return is_array( $data ) ? $data : new \WP_Error( 'customer-acquisition_provider', 'Veri kaynağı geçerli JSON döndürmedi.' );
    }

    private static function prepare_candidate( array $row, array $s ) {
        // Dot approval is not permission to perform automated reviews or create drafts.
        if ( Store::research_has_domain( SiteReview::host( (string) ( $row['website'] ?? '' ) ), true ) ) { return false; }
        if ( '' === $row['website'] ) {
            return 'feed' === $s['provider'] && Store::research_add( $row['name'], $row['sector'], $row['service'] ) ? 'research' : false;
        }
        $identity = Module::identity();
        $site = $row['website'];
        if ( Targets::excluded_domain( SiteReview::host( $site ) ) ) { return self::retain_research( $row, 'excluded' ); }
        $contact = SiteReview::find_contact( $site, true );
        if ( is_wp_error( $contact ) ) {
            if ( 'customer-acquisition_target_excluded' === $contact->get_error_code() ) { return self::retain_research( $row, 'excluded' ); }
            return self::retain_research( $row, SiteReview::temporary( $contact ) ? 'retry' : ( 'customer-acquisition_contact' === $contact->get_error_code() ? 'contact' : 'fetch' ) );
        }
        $email = $contact['email'];
        if ( Store::exists( SiteReview::host( $site ), $email ) ) { return false; }
        $service = $row['service'];
        $findings = SiteReview::inspect( $site, $contact['source'], $email, $service );
        if ( is_wp_error( $findings ) && 'customer-acquisition_no_findings' !== $findings->get_error_code() ) { return self::retain_research( $row, SiteReview::temporary( $findings ) ? 'retry' : 'review' ); }
        if ( is_wp_error( $findings ) ) { $findings = []; }
        $performance = self::performance( $site );
        if ( $performance ) { $findings[] = $performance; }
        if ( ! $findings ) { return self::retain_research( $row, 'findings' ); }
        $specific = SiteReview::specific( $findings );
        // Technical SEO findings alone do not establish an internal software need.
        if ( 'software' === $service && ! $specific ) { return self::retain_research( $row, 'software' ); }
        $draft = self::draft( 'software' === $service ? array_values( array_filter( $findings, static function ( $finding ) { return SiteReview::specific( [ $finding ] ); } ) ) : $findings, $s, $identity, $service );
        $result = Store::insert( [
            'company' => $contact['name'], 'domain' => SiteReview::host( $site ), 'email' => $email, 'website' => $site,
            'source_url' => $contact['source'], 'sector' => substr( $row['sector'], 0, 100 ), 'service' => $service,
            'basis' => '', 'checked_by' => 0, 'checked_at' => time(), 'findings' => implode( "\n", $findings ), 'score' => min( 'small' === ( $contact['fit'] ?? '' ) ? 100 : 70, Targets::score( $service, $findings, (bool) $performance, $specific ) ),
            'subject' => $draft['subject'], 'body' => $draft['body'], 'reply_to' => $identity['email'], 'status' => 'pending',
        ] );
        if ( is_wp_error( $result ) ) {
            return Store::exists( SiteReview::host( $site ), $email ) ? false : self::retain_research( $row, 'save' );
        }
        $research_id = hash( 'sha256', SiteReview::host( $site ) );
        if ( isset( Store::research()[$research_id] ) ) { Store::research_remove( $research_id ); }
        return true;
    }

    // Keep only the public site origin and the fixed service/review outcome.
    // An unverified contact never becomes a draft or a sending action.
    private static function retain_research( array $row, string $reason ) {
        $site = SiteReview::url( $row['website'] );
        if ( ! $site || Store::exists( SiteReview::host( $site ), '' ) ) { return false; }
        $origin = SiteReview::url( 'https://' . wp_parse_url( $site, PHP_URL_HOST ) . '/' );
        if ( ! $origin ) { return false; }
        return Store::research_add( SiteReview::host( $origin ), $row['sector'], $row['service'], $origin, $reason ) ? 'research' : false;
    }

    private static function performance( string $site ): string {
        $key = self::secret( 'CODELA_GROWTH_PAGESPEED_KEY' );
        if ( ! $key ) { return ''; }
        $url = add_query_arg( [ 'url' => $site, 'strategy' => 'mobile', 'category' => 'performance' ], 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed' );
        $data = self::decode( CostGuard::run( 'pagespeed', static function () use ( $url, $key ) { return wp_remote_get( $url, [ 'timeout' => 25, 'redirection' => 0, 'sslverify' => true, 'limit_response_size' => 4194304, 'headers' => [ 'X-Goog-Api-Key' => $key ] ] ); }, $key ) );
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

            }
        } catch ( \Throwable $e ) { $selection = []; }
        if ( is_array( $selection ) && is_int( $selection['finding'] ?? null ) && is_int( $selection['closing'] ?? null ) && isset( $findings[$selection['finding']], $choices[$selection['closing']] ) ) {
            $index = $selection['finding']; $closing = $selection['closing'];
        }
        $signature = [];
        foreach ( [ 'name', 'registration', 'website', 'address', 'email' ] as $key ) {
            if ( is_string( $identity[$key] ?? null ) && '' !== trim( $identity[$key] ) ) { $signature[] = trim( $identity[$key] ); }
        }
        return [
            'subject' => 'Web siteniz hakkında kısa bir gözlem' . ( $service ? ' — ' . Targets::label( $service ) : '' ),
            'body' => "Merhaba,\n\n" . ( $findings[$index] ?? '' ) . "\n\nCodela olarak " . $offer . " alanında hizmet sunuyoruz. " . $choices[$closing] . "\n\nİyi çalışmalar,\n" . implode( "\n", $signature ) . "\n\nBu ileti hizmet tanıtımı amacıyla hazırlanmıştır. Bir daha ileti almak istemiyorsanız bu e-postaya ret bildirimiyle ücretsiz yanıt verebilirsiniz.",
        ];
    }
}
