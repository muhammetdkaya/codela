<?php
namespace Codela\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * RegionData
 *
 * Region = behavior/config.
 * Locale = language labels.
 *
 * This loader keeps runtime code stable while region packs define:
 * - address schema
 * - tax/invoice behavior
 * - enabled preset sources
 * - default locale suggestions
 */
class RegionData {

    private static ?array $cache = null;
    private static ?string $cached_region = null;

    public static function get( ?string $key = null, mixed $default = null ): mixed {
        $data = self::load();

        if ( $key === null ) {
            return $data;
        }

        $parts = explode( '.', $key );
        $value = $data;
        foreach ( $parts as $part ) {
            if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
                return $default;
            }
            $value = $value[ $part ];
        }

        return $value;
    }

    public static function loaded_region(): string {
        self::load();
        return self::$cached_region ?? 'global';
    }

    public static function flush(): void {
        self::$cache = null;
        self::$cached_region = null;
    }

    private static function load(): array {
        $region = self::normalize_region( function_exists( 'codela_get_site_region' ) ? codela_get_site_region() : 'global' );

        if ( self::$cache !== null && self::$cached_region === $region ) {
            return self::$cache;
        }

        $file = CODELA_PLUGIN_DIR . 'data/regions/' . strtolower( $region ) . '.php';
        if ( ! file_exists( $file ) ) {
            $region = 'global';
            $file   = CODELA_PLUGIN_DIR . 'data/regions/global.php';
        }

        $data = file_exists( $file ) ? ( require $file ) : [];
        if ( ! is_array( $data ) ) {
            $data = [];
        }

        $data['region_code'] = self::normalize_region( (string) ( $data['region_code'] ?? $region ) );

        self::$cache = $data;
        self::$cached_region = $data['region_code'];

        return self::$cache;
    }

    private static function normalize_region( string $region ): string {
        $region = strtoupper( trim( $region ) );
        $allowed = [ 'TR', 'EU', 'US', 'GLOBAL' ];
        if ( ! in_array( $region, $allowed, true ) ) {
            return 'global';
        }
        return $region === 'GLOBAL' ? 'global' : $region;
    }
}
