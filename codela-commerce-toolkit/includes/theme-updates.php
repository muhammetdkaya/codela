<?php
/** Codela's release feed, consumed by the native WordPress theme updater. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const CODELA_THEME_RELEASE_URL = 'https://raw.githubusercontent.com/muhammetdkaya/codela-storefront/stable/manifest.json';
const CODELA_THEME_PACKAGE_URL = 'https://github.com/muhammetdkaya/codela-storefront/releases/download/';

function codela_theme_manifest_valid( $data ): bool {
    return is_array( $data ) && 'codela-storefront' === ( $data['theme'] ?? '' )
        && is_string( $data['version'] ?? null ) && preg_match( '/^\d+\.\d+\.\d+$/D', $data['version'] )
        && is_string( $data['sha256'] ?? null ) && preg_match( '/^[a-f0-9]{64}$/D', $data['sha256'] )
        && CODELA_THEME_PACKAGE_URL . 'v' . $data['version'] . '/codela-storefront-' . $data['version'] . '.zip' === ( $data['package'] ?? '' )
        && is_array( $data['requires'] ?? null )
        && count( array_intersect( [ 'wordpress', 'php', 'woocommerce', 'codela' ], array_keys( $data['requires'] ) ) ) === 4
        && ! array_filter( $data['requires'], static function( $version ) { return ! is_string( $version ) || ! preg_match( '/^\d+(?:\.\d+){1,3}$/D', $version ); } )
        && is_array( $data['changes'] ?? null ) && count( $data['changes'] ) <= 20
        && ! array_filter( $data['changes'], static function( $line ) { return ! is_string( $line ) || strlen( $line ) > 1000; } );
}

/** Cached checks only run from management/update paths, never a shopper request. */
function codela_theme_remote_package(): ?array {
    $cached = get_site_transient( 'codela_storefront_release' );
    if ( false === $cached ) {
        $response = wp_safe_remote_get( CODELA_THEME_RELEASE_URL, [ 'timeout' => 5, 'redirection' => 0, 'limit_response_size' => 32768 ] );
        $data = ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ? json_decode( wp_remote_retrieve_body( $response ), true ) : null;
        $valid = codela_theme_manifest_valid( $data );
        $cached = [ 'checked_at' => time(), 'manifest' => $valid ? $data : null, 'error' => ! $valid ];
        set_site_transient( 'codela_storefront_release', $cached, $valid ? 12 * HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS );
    }
    return codela_theme_manifest_valid( $cached['manifest'] ?? null ) ? $cached['manifest'] : null;
}
function codela_theme_package_version(): string {
    return codela_theme_remote_package()['version'] ?? '';
}

/** Fail closed before offering installation; no frozen 0.1.1 fallback. */
function codela_theme_release_requirements( array $release ): array {
    global $wp_version;
    $actual = [ 'wordpress' => $wp_version, 'php' => PHP_VERSION, 'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : '0', 'codela' => defined( 'CODELA_VERSION' ) ? CODELA_VERSION : '0' ];
    $errors = [];
    foreach ( $release['requires'] as $key => $minimum ) {
        if ( ! isset( $actual[ $key ] ) || version_compare( $actual[ $key ], $minimum, '<' ) ) { $errors[] = ucfirst( $key ) . ' ' . $minimum . '+'; }
    }
    return $errors;
}

add_filter( 'update_themes_codela.dev', static function( $update, $theme, $stylesheet ) {
    if ( 'codela-storefront' !== $stylesheet || 'https://codela.dev/codela-storefront' !== ( $theme['UpdateURI'] ?? '' ) ) { return $update; }
    $release = codela_theme_remote_package();
    if ( ! $release ) { return false; }
    $requirements = codela_theme_release_requirements( $release );
    return [ 'theme' => 'codela-storefront', 'version' => $release['version'], 'url' => 'https://codela.dev',
        'package' => $requirements ? '' : $release['package'], 'requires' => $release['requires']['wordpress'],
        'requires_php' => $release['requires']['php'], 'autoupdate' => false ];
}, 10, 3 );

/** Native, custom and automatic updates all use the same verified download. */
add_filter( 'upgrader_pre_download', static function( $reply, $package, $upgrader, $hook_extra ) {
    if ( false !== $reply || ! is_string( $package ) || 0 !== strpos( $package, CODELA_THEME_PACKAGE_URL ) ) { return $reply; }
    $release = codela_theme_remote_package();
    if ( ! $release || $package !== $release['package'] ) { return new WP_Error( 'codela_release_changed', 'Sürüm bilgisi değişti. Güncellemeleri yeniden kontrol edin.' ); }
    return codela_theme_build_zip();
}, 10, 4 );

function codela_theme_build_zip() {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
    $release = codela_theme_remote_package();
    if ( ! $release ) { return new WP_Error( 'codela_release_unavailable', 'Sürüm bilgisi alınamadı. Yeniden kontrol edin.' ); }
    if ( codela_theme_release_requirements( $release ) ) { return new WP_Error( 'codela_release_requires', 'Güncelleme için gerekli: ' . implode( ', ', codela_theme_release_requirements( $release ) ) ); }
    $zip = wp_tempnam( 'codela-storefront.zip' );
    if ( ! $zip ) { return new WP_Error( 'codela_theme_temp', 'Geçici dosya oluşturulamadı.' ); }
    $response = wp_safe_remote_get( $release['package'], [ 'timeout' => 60, 'redirection' => 3, 'stream' => true, 'filename' => $zip, 'limit_response_size' => 5 * 1024 * 1024 ] );
    if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) || ! hash_equals( $release['sha256'], (string) hash_file( 'sha256', $zip ) ) ) {
        wp_delete_file( $zip ); return new WP_Error( 'codela_theme_download', 'Tema paketi doğrulanamadı. Yeniden deneyin.' );
    }
    $entries = ( new PclZip( $zip ) )->listContent(); $size = 0; $index = false; $style = false;
    if ( is_array( $entries ) && count( $entries ) <= 2000 ) {
        foreach ( $entries as $entry ) {
            $name = $entry['filename']; $size += (int) $entry['size'];
            if ( 0 !== strpos( $name, 'codela-storefront/' ) || false !== strpos( $name, '\\' ) || in_array( '..', explode( '/', $name ), true ) || $size > 25 * 1024 * 1024 ) {
                wp_delete_file( $zip ); return new WP_Error( 'codela_theme_archive', 'Geçersiz tema paketi.' );
            }
            $index = $index || 'codela-storefront/templates/index.html' === $name;
            $style = $style || 'codela-storefront/style.css' === $name;
        }
    }
    if ( ! $index || ! $style ) { wp_delete_file( $zip ); return new WP_Error( 'codela_theme_archive', 'Tema paketi eksik.' ); }
    return $zip;
}
