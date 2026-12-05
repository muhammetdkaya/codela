<?php
namespace Codela\Modules\CustomerAcquisition;
defined( 'ABSPATH' ) || exit;

/** Service targeting is independent of provider and never asserts an unverified need. */
final class Targets {
    public static function catalog(): array {
        return [
            'commerce' => [ 'label' => 'E-Ticaret', 'weight' => 4, 'offer' => 'WooCommerce mağaza, mobil alışveriş, ödeme ve kargo entegrasyonları', 'sectors' => [ 'kadın giyim butiği', 'erkek giyim butiği', 'moda ve aksesuar butiği', 'ayakkabı ve çanta mağazası', 'takı mağazası', 'kozmetik markası', 'mobilya mağazası', 'ev tekstili mağazası', 'seramik mağazası', 'yapı malzemeleri mağazası', 'yapı malzemeleri firması', 'yöresel gıda üreticisi', 'oto yedek parça mağazası' ] ],
            'web' => [ 'label' => 'Web Tasarım', 'weight' => 3, 'offer' => 'mobil öncelikli kurumsal web sitesi, katalog ve teklif alma deneyimi', 'sectors' => [ 'inşaat firması', 'mimarlık ofisi', 'iç mimarlık ve dekorasyon firması', 'üretim ve sanayi firması', 'gayrimenkul şirketi', 'lojistik firması', 'otel', 'eğitim ve kurs merkezi', 'danışmanlık firması', 'makine ve ekipman firması', 'mühendislik firması' ] ],
            'support' => [ 'label' => 'Bakım ve Geliştirme', 'weight' => 2, 'offer' => 'WordPress bakımı, mobil performans ve sürekli teknik geliştirme', 'sectors' => [ 'online giyim mağazası', 'online mobilya mağazası', 'online kozmetik mağazası', 'e-ticaret firması', 'kurumsal hizmet firması', 'online yayıncılık firması' ] ],
            'software' => [ 'label' => 'Özel Yazılım', 'weight' => 1, 'offer' => 'özel paneller, WordPress eklentileri ve API entegrasyonları', 'sectors' => [ 'toptan satış firması', 'distribütör firma', 'bayilik sistemi olan firma', 'üretim tesisi', 'lojistik şirketi', 'teknik servis firması', 'inşaat şirketi' ] ],
        ];
    }

    public static function defaults(): array {
        $out = [];
        foreach ( self::catalog() as $key => $item ) {
            $out[$key] = [ 'enabled' => 1, 'weight' => $item['weight'], 'queries' => implode( "\n", array_map( static function ( $sector ) { return 'İstanbul ' . $sector; }, $item['sectors'] ) ) ];
        }
        return $out;
    }

    public static function lines( string $raw ): array {
        return array_values( array_unique( array_filter( array_map( 'trim', preg_split( '/\R/u', $raw ) ?: [] ), static function ( $v ) { return '' !== $v; } ) ) );
    }

    /** Old customized lists are preserved, not silently replaced by new defaults. */
    public static function migrate( array $saved ): array {
        $defaults = self::defaults();
        if ( isset( $saved['targets'] ) && is_array( $saved['targets'] ) ) {
            $out = [];
            foreach ( $defaults as $key => $item ) {
                $row = is_array( $saved['targets'][$key] ?? null ) ? $saved['targets'][$key] : $item;
                $out[$key] = [ 'enabled' => empty( $row['enabled'] ) ? 0 : 1, 'weight' => max( 1, min( 10, (int) ( $row['weight'] ?? $item['weight'] ) ) ), 'queries' => is_string( $row['queries'] ?? null ) ? $row['queries'] : $item['queries'] ];
            }
            return $out;
        }
        $old = "İstanbul mobilya mağazası\nİstanbul yapı malzemeleri firması\nİstanbul seramik mağazası\nİstanbul üretim ve sanayi firması\nİstanbul inşaat firması\nİstanbul makine ve ekipman firması\nİstanbul iç mimarlık ve dekorasyon firması\nİstanbul toptan satış firması";
        if ( ! isset( $saved['queries'] ) || ! is_string( $saved['queries'] ) || self::lines( $saved['queries'] ) === self::lines( $old ) ) { return $defaults; }
        $out = $defaults;
        foreach ( $out as &$group ) { $group['queries'] = ''; }
        unset( $group );
        foreach ( self::lines( $saved['queries'] ) as $query ) {
            $key = self::match( $query, $defaults ) ?: 'web';
            $out[$key]['queries'] .= ( $out[$key]['queries'] ? "\n" : '' ) . $query;
        }
        return $out;
    }

    public static function match( string $sector, array $groups ): string {
        foreach ( $groups as $key => $row ) {
            if ( isset( self::catalog()[$key] ) && in_array( $sector, self::lines( (string) $row['queries'] ), true ) ) { return $key; }
        }
        return '';
    }

    public static function enabled( array $groups, string $key ): bool {
        return isset( self::catalog()[$key], $groups[$key] ) && ! empty( $groups[$key]['enabled'] );
    }

    /** Interleave service weights; queries rotate independently within each service. */
    public static function plan( array $groups ): array {
        $plan = [];
        for ( $round = 0; $round < 10; $round++ ) {
            foreach ( self::catalog() as $key => $unused ) {
                if ( self::enabled( $groups, $key ) && $round < (int) $groups[$key]['weight'] && self::lines( $groups[$key]['queries'] ) ) { $plan[] = $key; }
            }
        }
        return $plan;
    }

    public static function label( string $key ): string {
        return self::catalog()[$key]['label'] ?? 'Genel / eski kayıt';
    }

    /** Explicit exclusions from the agency's target market, not a size estimate. */
    public static function excluded_domain( string $domain ): bool {
        $domain = strtolower( rtrim( $domain, '.' ) );
        foreach ( [ 'metro-tr.com', 'occasion.com.tr' ] as $excluded ) {
            if ( $domain === $excluded || str_ends_with( $domain, '.' . $excluded ) ) { return true; }
        }
        return false;
    }

    /** Use source tags in memory only. Brand alone does not establish a chain. */
    public static function map_priority( array $tags ): int {
        if ( 'yes' === ( $tags['franchise'] ?? '' ) || ( ! empty( $tags['brand:wikidata'] ) && ! empty( $tags['branch'] ) ) ) { return -1; }
        if ( 'no' === ( $tags['franchise'] ?? '' ) || ! empty( $tags['craft'] ) ) { return 2; }
        return empty( $tags['brand:wikidata'] ) && empty( $tags['branch'] ) ? 1 : 0;
    }

    public static function score( string $key, array $findings, bool $performance, bool $specific = false ): int {
        // Evidence score, not likelihood of purchase. Hypotheses add no points.
        return min( 100, 20 + 15 * count( $findings ) + ( $performance ? 15 : 0 ) + ( $specific ? 20 : 0 ) );
    }
}
