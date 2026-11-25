<?php
/** Codela's release feed, consumed by the native WordPress theme updater. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const CODELA_THEME_RELEASE_URL = 'https://raw.githubusercontent.com/muhammetdkaya/codela-storefront/stable/manifest.json';
const CODELA_THEME_PACKAGE_URL = 'https://github.com/muhammetdkaya/codela-storefront/releases/download/';
const CODELA_THEME_MIRROR_URL = 'https://raw.githubusercontent.com/muhammetdkaya/codela-storefront/stable/packages/';

function codela_theme_manifest_valid( $data ): bool {
    return is_array( $data ) && 'codela-storefront' === ( $data['theme'] ?? '' )
        && is_string( $data['version'] ?? null ) && preg_match( '/^\d+\.\d+\.\d+$/D', $data['version'] )
        && is_string( $data['sha256'] ?? null ) && preg_match( '/^[a-f0-9]{64}$/D', $data['sha256'] )
        && CODELA_THEME_PACKAGE_URL . 'v' . $data['version'] . '/codela-storefront-' . $data['version'] . '.zip' === ( $data['package'] ?? '' )
        && ( ! array_key_exists( 'woocommerce_optional', $data ) || is_bool( $data['woocommerce_optional'] ) )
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
        if ( 'woocommerce' === $key && ! defined( 'WC_VERSION' )
            && true === ( $release['woocommerce_optional'] ?? false )
            && function_exists( 'codela_theme_standalone_profile' ) && codela_theme_standalone_profile() ) { continue; }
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
    // Some hosts reject the time-limited release-assets.githubusercontent.com
    // redirect. The raw-CDN mirror is published by the same release workflow.
    // Both sources are strictly transport-only: the trusted manifest's SHA-256
    // and the existing ZIP-entry bounds are mandatory for either download.
    $urls = [
        $release['package'],
        CODELA_THEME_MIRROR_URL . 'codela-storefront-' . $release['version'] . '.zip',
    ];
    $failures = [];
    $verified = false;
    foreach ( $urls as $url ) {
        $response = wp_safe_remote_get( $url, [
            'timeout' => 60, 'redirection' => 6, 'stream' => true,
            'filename' => $zip, 'limit_response_size' => 25 * 1024 * 1024,
        ] );
        if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
            $failures[] = is_wp_error( $response )
                ? 'ağ hatası'
                : 'HTTP ' . (int) wp_remote_retrieve_response_code( $response );
            continue;
        }
        // Fail closed on any successful response with the wrong bytes.
        // Never accept a second source after a digest mismatch.
        $actual_hash = is_file( $zip ) ? hash_file( 'sha256', $zip ) : false;
        if ( ! is_string( $actual_hash ) || ! hash_equals( $release['sha256'], $actual_hash ) ) {
            wp_delete_file( $zip );
            return new WP_Error( 'codela_theme_checksum', 'Tema paketi indirildi ancak dosya bütünlüğü doğrulanamadı. Kurulum durduruldu.' );
        }
        $verified = true;
        break;
    }
    if ( ! $verified ) {
        wp_delete_file( $zip );
        return new WP_Error( 'codela_theme_download', 'Tema paketi GitHub veya yedek kaynaktan indirilemedi (' . implode( ', ', $failures ) . '). Sunucunuzun dış bağlantılarını kontrol edin.' );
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


/** Management-only checks share the existing 12h success / 15m failure cache. */
function codela_theme_check_from_panel(): void {
    if ( ! current_user_can( 'update_themes' ) || ! wp_get_theme( 'codela-storefront' )->exists() ) { return; }
    codela_theme_remote_package();
}
add_action( 'admin_init', static function() {
    if ( 'codela-commerce-toolkit' === ( $_GET['page'] ?? '' ) ) { codela_theme_check_from_panel(); }
} );
add_action( 'wp_ajax_codela_load_view', static function() {
    // The normal panel callback owns nonce validation. Only a cached, read-only
    // check runs here; no install, settings mutation or privileged response.
    codela_theme_check_from_panel();
}, 1 );

/** Brain consumes validated cached metadata; rendering never contacts GitHub. */
function codela_theme_update_brain_tasks(): array {
    if ( ! is_admin() || ! current_user_can( 'update_themes' ) ) { return []; }
    $theme = wp_get_theme( 'codela-storefront' );
    $cached = get_site_transient( 'codela_storefront_release' );
    $release = $cached['manifest'] ?? null;
    if ( ! $theme->exists() || ! codela_theme_manifest_valid( $release ) || ! version_compare( $release['version'], $theme->get( 'Version' ), '>' ) ) { return []; }
    return [[
        'id' => 'codela_storefront_update', 'module' => 'theme', 'module_label' => 'Codela Storefront',
        'title' => 'Tema güncellemesi hazır', 'desc' => $theme->get( 'Version' ) . ' → ' . $release['version'],
        'reason' => 'Yeni kararlı sürüm yayımlandı.', 'suggestion' => 'Değişiklikleri inceleyip tema panelinden güncelleyebilirsiniz.',
        'severity' => 'info', 'category' => 'maintenance', 'icon' => 'refresh-cw',
        'confidence' => 1, 'source' => 'Codela Storefront', 'last_seen_ts' => (int) ( $cached['checked_at'] ?? 0 ),
        'actions' => [[ 'type' => 'primary', 'action' => 'open_url', 'label' => 'Güncellemeyi incele',
            'payload' => [ 'url' => codela_theme_admin_url( 'updates' ) ], 'icon' => 'arrow-right' ]],
    ]];
}
