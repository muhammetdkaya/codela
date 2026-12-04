<?php
namespace Codela\Modules\CustomerAcquisition;
defined( 'ABSPATH' ) || exit;

/** Imports research only. No network requests, draft creation, scheduling or mail. */
final class DotImport {
    public static function authorized(): bool {
        return Module::available() && get_current_user_id() > 0;
    }

    public static function preview( string $json ) {
        if ( ! self::authorized() || ! Store::ready() ) { return new \WP_Error( 'dot_forbidden', 'Aktarım yetkisi veya kayıt altyapısı yok.' ); }
        if ( strlen( $json ) > 65536 ) { return new \WP_Error( 'dot_size', 'Liste en fazla 64 KB olabilir.' ); }
        $rows = json_decode( $json, true, 8 );
        if ( ! is_array( $rows ) || ! array_is_list( $rows ) || ! $rows || count( $rows ) > 50 ) { return new \WP_Error( 'dot_format', '1–50 aday içeren JSON listesi gerekli.' ); }
        $out = [];
        $seen = [];
        foreach ( $rows as $row ) {
            $candidate = self::normalize( $row );
            if ( ! $candidate ) { $out[] = [ 'state' => 'invalid', 'name' => 'Geçersiz satır' ]; continue; }
            $domain = SiteReview::host( $candidate['website'] );
            $state = isset( $seen[$domain] ) || Store::research_has_domain( $domain ) || Store::exists( $domain, '' ) ? 'duplicate' : 'new';
            $seen[$domain] = true;
            $out[] = [ 'state' => $state, 'name' => $candidate['name'], 'candidate' => $candidate ];
        }
        return $out;
    }

    private static function normalize( $row ): ?array {
        if ( ! is_array( $row ) ) { return null; }
        $limits = [ 'name' => 180, 'website' => 500, 'service' => 40, 'finding' => 2000, 'evidence_url' => 1000, 'approval_ref' => 190 ];
        $out = [];
        foreach ( $limits as $key => $limit ) {
            if ( ! is_string( $row[$key] ?? null ) || strlen( $row[$key] ) > $limit ) { return null; }
            $out[$key] = trim( sanitize_text_field( $row[$key] ) );
            if ( '' === $out[$key] ) { return null; }
        }
        foreach ( Targets::catalog() as $key => $item ) {
            if ( $out['service'] === $item['label'] ) { $out['service'] = $key; break; }
        }
        if ( ! isset( Targets::catalog()[$out['service']] ) ) { return null; }
        foreach ( [ 'website', 'evidence_url' ] as $key ) {
            if ( ! preg_match( '~^https://~i', $out[$key] ) || ( preg_match( '~[\x00-\x20]~', $out[$key] ) || str_contains( $out[$key], chr( 92 ) ) ) ) { return null; }
            $out[$key] = SiteReview::url( $out[$key] );
            if ( ! $out[$key] || strlen( SiteReview::host( $out[$key] ) ) > 190 ) { return null; }
        }
        $out['website'] = 'https://' . wp_parse_url( $out['website'], PHP_URL_HOST ) . '/';
        return $out;
    }

    public static function token( array $preview ): string {
        return wp_create_nonce( 'codela_dot_' . hash( 'sha256', wp_json_encode( $preview ) ) );
    }

    public static function commit( array $preview, array $selected, string $token, bool $confirmed ) {
        if ( ! self::authorized() || ! Store::ready() || ! $confirmed || ! $selected ||
            ! wp_verify_nonce( $token, 'codela_dot_' . hash( 'sha256', wp_json_encode( $preview ) ) ) ) {
            return new \WP_Error( 'dot_approval', 'Güncel önizleme ve açık aday onayı gerekli.' );
        }
        $chosen = [];
        foreach ( $selected as $index ) {
            if ( ! is_string( $index ) || ! ctype_digit( $index ) || ! isset( $preview[(int) $index] ) || 'new' !== $preview[(int) $index]['state'] ) {
                return new \WP_Error( 'dot_selection', 'Yalnızca yeni ve geçerli adaylar seçilebilir.' );
            }
            $candidate = self::normalize( $preview[(int) $index]['candidate'] );
            if ( ! $candidate ) { return new \WP_Error( 'dot_invalid', 'Aday bilgileri geçersiz.' ); }
            $chosen[ SiteReview::host( $candidate['website'] ) ] = $candidate;
        }
        $owner = CostGuard::claim_discovery( 'codela_growth_discovery_lock' );
        if ( ! $owner ) { return new \WP_Error( 'dot_busy', 'Keşif veya başka bir aktarım çalışıyor. Yeniden deneyin.' ); }
        try {
            return Store::import_dot( $chosen, get_current_user_id() );
        } finally {
            CostGuard::release_discovery( 'codela_growth_discovery_lock', $owner );
        }
    }

    public static function preview_key(): string {
        return 'codela_growth_dot_preview_' . get_current_user_id();
    }
}
