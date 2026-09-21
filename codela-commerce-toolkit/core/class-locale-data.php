<?php
namespace Codela\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * LocaleData
 *
 * Loads language-facing labels from data/locale/.
 * Region-specific business behavior is handled separately by RegionData.
 */
class LocaleData {

    private static ?array $cache = null;
    private static ?string $cached_locale = null;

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

    public static function loaded_locale(): string {
        self::load();
        return self::$cached_locale ?? 'en_US';
    }

    public static function flush(): void {
        self::$cache         = null;
        self::$cached_locale = null;
    }

    private static function load(): array {
        $locale = self::resolve_locale();

        if ( self::$cache !== null && self::$cached_locale === $locale ) {
            return self::$cache;
        }

        $fallback_file = CODELA_PLUGIN_DIR . 'data/locale/fallback.php';
        $fallback = file_exists( $fallback_file ) ? ( require $fallback_file ) : [];
        if ( ! is_array( $fallback ) ) {
            $fallback = [];
        }

        $file = CODELA_PLUGIN_DIR . 'data/locale/' . $locale . '.php';
        $data = file_exists( $file ) ? ( require $file ) : [];
        if ( ! is_array( $data ) ) {
            $data = [];
        }

        self::$cache = self::deep_merge( $fallback, $data );
        self::$cached_locale = $locale;

        return self::$cache;
    }

    private static function resolve_locale(): string {
        $candidates = [];

        if ( function_exists( 'determine_locale' ) ) {
            $candidates[] = determine_locale();
        }
        if ( function_exists( 'get_locale' ) ) {
            $candidates[] = get_locale();
        }
        if ( class_exists( '\\Codela\\Core\\RegionData' ) ) {
            $candidates[] = RegionData::get( 'default_locale', 'en_US' );
        }
        $candidates[] = 'en_US';

        foreach ( $candidates as $candidate ) {
            $candidate = self::normalize_locale( (string) $candidate );
            if ( ! $candidate ) {
                continue;
            }
            if ( file_exists( CODELA_PLUGIN_DIR . 'data/locale/' . $candidate . '.php' ) ) {
                return $candidate;
            }
        }

        return 'en_US';
    }

    private static function normalize_locale( string $locale ): string {
        $locale = trim( $locale );
        if ( $locale === '' ) {
            return '';
        }
        return preg_replace( '/[^A-Za-z_]/', '', $locale ) ?: '';
    }

    private static function deep_merge( array $base, array $override ): array {
        foreach ( $override as $key => $value ) {
            if ( isset( $base[ $key ] ) && is_array( $base[ $key ] ) && is_array( $value ) ) {
                $base[ $key ] = self::deep_merge( $base[ $key ], $value );
            } else {
                $base[ $key ] = $value;
            }
        }
        return $base;
    }
}
