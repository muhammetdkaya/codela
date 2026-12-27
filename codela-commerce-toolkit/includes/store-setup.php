<?php
/**
 * Store setup recipe (2.1 P1-2): turns an empty WordPress with WooCommerce into a
 * Codela store. Reuses the verified Storefront release path and the resumable demo
 * installer; every step reads the current state first, so re-running is safe.
 * Loaded for WP-CLI only. Nothing here runs on a shopper request.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const CODELA_SETUP_THEME = 'codela-storefront';

/**
 * Turkey defaults. "factory" lists the values a fresh WordPress/WooCommerce leaves;
 * only those are replaced. Any other value is the merchant's choice and is kept.
 */
function codela_setup_defaults(): array {
    return [
        'timezone_string' => [ 'label' => 'Saat dilimi', 'value' => 'Europe/Istanbul', 'factory' => [ '', 'UTC' ] ],
        'permalink_structure' => [ 'label' => 'Kalıcı bağlantılar', 'value' => '/%postname%/', 'factory' => [ '' ] ],
        'woocommerce_default_country' => [ 'label' => 'Mağaza ülkesi', 'value' => 'TR', 'factory' => [ '', 'US', 'US:CA' ] ],
        'woocommerce_currency' => [ 'label' => 'Para birimi', 'value' => 'TRY', 'factory' => [ '', 'USD' ] ],
        'woocommerce_currency_pos' => [ 'label' => 'Para birimi konumu', 'value' => 'right_space', 'factory' => [ '', 'left' ] ],
        'woocommerce_price_thousand_sep' => [ 'label' => 'Binlik ayırıcı', 'value' => '.', 'factory' => [ ',' ] ],
        'woocommerce_price_decimal_sep' => [ 'label' => 'Ondalık ayırıcı', 'value' => ',', 'factory' => [ '.' ] ],
        'woocommerce_price_num_decimals' => [ 'label' => 'Ondalık basamak', 'value' => '2', 'factory' => [ '', '2' ] ],
        'woocommerce_weight_unit' => [ 'label' => 'Ağırlık birimi', 'value' => 'kg', 'factory' => [ '', 'lbs' ] ],
        'woocommerce_dimension_unit' => [ 'label' => 'Ölçü birimi', 'value' => 'cm', 'factory' => [ '', 'in' ] ],
        'woocommerce_allowed_countries' => [ 'label' => 'Satış yapılan ülkeler', 'value' => 'specific', 'factory' => [ '', 'all' ] ],
        'woocommerce_specific_allowed_countries' => [ 'label' => 'Satış ülkesi listesi', 'value' => [ 'TR' ], 'factory' => [ '', [] ] ],
    ];
}

/** Options come back as strings; an empty list may be stored as '' or []. */
function codela_setup_same( $a, $b ): bool {
    if ( is_array( $a ) || is_array( $b ) ) {
        $a = $a ?: []; $b = $b ?: [];
        return is_array( $a ) && is_array( $b ) && array_values( $a ) === array_values( $b );
    }
    return (string) $a === (string) $b;
}

/** 'hazir' = already ours, 'uygulanabilir' = factory value, 'korundu' = merchant's own value. */
function codela_setup_default_state( string $option, array $item ): string {
    $current = get_option( $option, '' );
    if ( codela_setup_same( $current, $item['value'] ) ) { return 'hazir'; }
    if ( 'timezone_string' === $option && 0.0 !== (float) get_option( 'gmt_offset', 0 ) ) { return 'korundu'; }
    foreach ( $item['factory'] as $factory ) {
        if ( codela_setup_same( $current, $factory ) ) { return 'uygulanabilir'; }
    }
    return 'korundu';
}

function codela_setup_apply_defaults(): array {
    $results = [];
    foreach ( codela_setup_defaults() as $option => $item ) {
        $state = codela_setup_default_state( $option, $item );
        if ( 'uygulanabilir' === $state ) {
            if ( 'permalink_structure' === $option ) {
                global $wp_rewrite;
                $wp_rewrite->set_permalink_structure( $item['value'] );
                flush_rewrite_rules( false );
            } else {
                update_option( $option, $item['value'] );
            }
            $state = codela_setup_default_state( $option, $item ) === 'hazir' ? 'uygulandi' : 'hata';
            if ( 'hata' === $state ) { throw new RuntimeException( $item['label'] . ' kaydedilemedi.' ); }
        }
        $results[ $option ] = $state;
    }
    return $results;
}

/** Storefront from the same verified stable feed and ZIP check that panel updates use. */
function codela_setup_install_theme(): string {
    if ( codela_theme_is_installed() ) { return 'hazir'; }
    if ( wp_get_theme( CODELA_SETUP_THEME )->exists() ) {
        throw new RuntimeException( 'codela-storefront klasöründe başka bir tema var. Klasörü kontrol edin.' );
    }
    $release = codela_theme_remote_package();
    for ( $attempt = 1; ! $release && $attempt < 5; $attempt++ ) {
        // A failed check is cached for 15 minutes; an explicit setup run asks again, a little later each time.
        delete_site_transient( 'codela_storefront_release' );
        sleep( 3 * $attempt );
        $release = codela_theme_remote_package();
    }
    if ( ! $release ) { throw new RuntimeException( 'Storefront sürüm bilgisi alınamadı. Sunucunun GitHub bağlantısını kontrol edin.' ); }
    $missing = codela_theme_release_requirements( $release );
    if ( $missing ) { throw new RuntimeException( 'Storefront ' . $release['version'] . ' için önce şunlar gerekli: ' . implode( ', ', $missing ) ); }
    foreach ( [ 'file.php', 'misc.php', 'theme.php', 'class-wp-upgrader.php' ] as $file ) { require_once ABSPATH . 'wp-admin/includes/' . $file; }
    $skin = new Automatic_Upgrader_Skin();
    $result = ( new Theme_Upgrader( $skin ) )->install( $release['package'] );
    wp_clean_themes_cache();
    if ( true !== $result ) {
        $message = is_wp_error( $result ) ? $result->get_error_message() : implode( ' ', array_map( 'wp_strip_all_tags', (array) $skin->get_upgrade_messages() ) );
        throw new RuntimeException( 'Storefront kurulamadı. ' . ( $message ?: 'WordPress dosyalara yazamıyor olabilir; komutu site dosyalarının sahibi olan kullanıcıyla çalıştırın.' ) );
    }
    if ( ! codela_theme_is_installed() || wp_get_theme( CODELA_SETUP_THEME )->get( 'Version' ) !== $release['version'] ) {
        throw new RuntimeException( 'Storefront kurulumu doğrulanamadı.' );
    }
    return 'kuruldu ' . $release['version'];
}

/** WordPress's own bundled themes (Twenty*, or the release's default such as Ipsum). */
function codela_setup_is_bundled_theme( WP_Theme $theme ): bool {
    $slug = $theme->get_stylesheet();
    return ( defined( 'WP_DEFAULT_THEME' ) && WP_DEFAULT_THEME === $slug )
        || str_starts_with( $slug, 'twenty' )
        || 'the WordPress team' === $theme->get( 'Author' );
}

/** A merchant's own theme is replaced only on request: the recipe is for an empty WordPress. */
function codela_setup_activate_theme( bool $replace = false ): string {
    if ( CODELA_SETUP_THEME === get_stylesheet() ) { return 'hazir'; }
    $current = get_stylesheet();
    if ( ! $replace && ! codela_setup_is_bundled_theme( wp_get_theme() ) ) {
        throw new RuntimeException( 'Bu sitede başka bir tema etkin (' . $current . '). Kurulum tarifi boş WordPress içindir; yine de geçmek için --tema-degistir ekleyin.' );
    }
    $missing = codela_theme_requirements();
    if ( $missing ) { throw new RuntimeException( implode( ' ', $missing ) ); }
    switch_theme( CODELA_SETUP_THEME );
    if ( CODELA_SETUP_THEME !== get_stylesheet() ) { throw new RuntimeException( 'Storefront etkinleştirilemedi.' ); }
    return 'etkinlestirildi';
}

function codela_setup_demo_lock_active(): bool {
    wp_cache_delete( 'codela_storefront_demo_lock', 'options' );
    wp_cache_delete( 'notoptions', 'options' );
    $lock = get_option( 'codela_storefront_demo_lock' );
    return is_array( $lock ) && (int) ( $lock['expires'] ?? 0 ) >= time();
}

/**
 * Runs demo steps until done. Another request holding the demo lease is waited for;
 * a failing step is retried with a short delay, then left for an explicit re-run.
 * Returns the public demo state; 'limited' is set when $limit stopped the run.
 */
function codela_setup_run_demo( int $limit, int $wait, callable $log ): array {
    $steps = 0; $attempts = 0; $waited = 0;
    while ( true ) {
        wp_cache_delete( CODELA_DEMO_STATE, 'options' );
        $state = codela_theme_demo_public_state( get_option( CODELA_DEMO_STATE, [] ) );
        if ( $state['done'] ) { return $state; }
        if ( $limit > 0 && $steps >= $limit ) { $state['limited'] = true; return $state; }
        if ( codela_setup_demo_lock_active() ) {
            if ( $waited >= $wait ) { throw new RuntimeException( 'Başka bir kurulum isteği sürüyor. Birkaç dakika sonra yeniden çalıştırın.' ); }
            $log( 'Başka bir kurulum isteği sürüyor; bekleniyor.' );
            sleep( 5 ); $waited += 5;
            continue;
        }
        try {
            $state = codela_theme_demo_step( true );
        } catch ( RuntimeException $error ) {
            if ( codela_setup_demo_lock_active() ) { continue; }
            throw $error;
        }
        if ( '' !== $state['error'] ) {
            if ( ++$attempts >= 6 ) { throw new RuntimeException( $state['error'] . ' Komutu yeniden çalıştırınca kaldığı yerden sürer.' ); }
            $log( 'Adım tekrar deneniyor (' . $attempts . '/6): ' . $state['error'] );
            sleep( 2 * $attempts );
            continue;
        }
        $attempts = 0; ++$steps;
        $log( $state['message'] );
    }
}

function codela_setup_status(): array {
    global $wp_version;
    $theme = wp_get_theme( CODELA_SETUP_THEME );
    $defaults = [];
    foreach ( codela_setup_defaults() as $option => $item ) {
        $defaults[ $option ] = [ 'ayar' => $item['label'], 'deger' => get_option( $option, '' ), 'durum' => codela_setup_default_state( $option, $item ) ];
    }
    $demo = function_exists( 'codela_theme_demo_public_state' ) ? codela_theme_demo_public_state( get_option( CODELA_DEMO_STATE, [] ) ) : null;
    $active = CODELA_SETUP_THEME === get_stylesheet();
    $pending = array_filter( $defaults, static function( $row ) { return 'uygulanabilir' === $row['durum']; } );
    return [
        'tamam' => $active && $demo && $demo['done'] && '' === $demo['error'] && ! $pending,
        'wordpress' => $wp_version,
        'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
        'codela' => defined( 'CODELA_VERSION' ) ? CODELA_VERSION : '',
        'storefront' => [ 'surum' => $theme->exists() ? $theme->get( 'Version' ) : '', 'etkin' => $active ],
        'dil' => get_locale(),
        'varsayilanlar' => $defaults,
        'sablon' => $demo ? [ 'tamamlanan' => $demo['completed'], 'toplam' => $demo['total'], 'bitti' => $demo['done'], 'hata' => $demo['error'] ] : null,
        'gorunurluk' => 'yes' === get_option( 'woocommerce_coming_soon', 'no' ) ? 'yakinda' : 'acik',
        'adres' => home_url( '/' ),
    ];
}


if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
    final class Codela_Setup_CLI {
        /**
         * Boş bir WordPress'i Codela mağazasına dönüştürür: Türkiye varsayılanlarını
         * uygular, Storefront temasını doğrulanmış paketten kurar ve şablon içeriğini yükler.
         * Yeniden çalıştırmak güvenlidir; yarıda kalan kurulum kaldığı yerden sürer.
         *
         * Çıkış kodları: 0 tamam, 1 hata, 2 adım sınırında durdu (yeniden çalıştırın),
         * 3 tema etkinleştirildi (şablon için yeniden çalıştırın).
         *
         * ## OPTIONS
         *
         * [--durum]
         * : Hiçbir şeyi değiştirmeden kurulum durumunu gösterir.
         *
         * [--format=<format>]
         * : --durum çıktısının biçimi.
         * ---
         * default: table
         * options:
         *   - table
         *   - json
         * ---
         *
         * [--en-fazla-adim=<sayi>]
         * : Bu çalıştırmada en fazla bu kadar şablon adımı yapılır; kalanı sonraki çalıştırmada sürer.
         *
         * [--bekleme=<saniye>]
         * : Başka bir kurulum isteği sürerken en fazla bu kadar beklenir.
         * ---
         * default: 330
         * ---
         *
         * [--tema-degistir]
         * : Etkin tema varsayılan WordPress teması değilse de Storefront'a geçer.
         *
         * ## EXAMPLES
         *
         *     wp codela kurulum
         *     wp codela kurulum --durum --format=json
         */
        public function __invoke( $args, $assoc ) {
            if ( isset( $assoc['durum'] ) ) { self::status( $assoc['format'] ?? 'table' ); return; }
            if ( is_multisite() ) { WP_CLI::error( 'Kurulum tarifi şu anda tek site içindir.' ); }
            if ( ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, '9.0', '<' ) ) { WP_CLI::error( 'WooCommerce 9.0 veya üstü etkin olmalı.' ); }
            // Refuse before changing any setting when Storefront cannot run on this site.
            $missing = codela_theme_requirements();
            if ( $missing ) { WP_CLI::error( 'Bu site Codela Storefront için uygun değil: ' . implode( ' ', $missing ) ); }
            if ( ! get_current_user_id() ) {
                $admins = get_users( [ 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID' ] );
                if ( ! $admins ) { WP_CLI::error( 'Sitede yönetici hesabı yok.' ); }
                wp_set_current_user( (int) $admins[0] );
            }
            $log = static function( string $message ) { WP_CLI::log( $message ); };
            try {
                codela_theme_demo_check_storage();
                foreach ( codela_setup_apply_defaults() as $option => $result ) {
                    if ( 'hazir' !== $result ) { $log( codela_setup_defaults()[ $option ]['label'] . ': ' . $result ); }
                }
                $log( 'Storefront: ' . codela_setup_install_theme() );
                $activation = codela_setup_activate_theme( isset( $assoc['tema-degistir'] ) );
                if ( 'hazir' !== $activation ) {
                    // Theme code, menu locations and image sizes load only in a new process.
                    $log( 'Tema etkinleştirildi. Şablonu yüklemek için komutu yeniden çalıştırın.' );
                    WP_CLI::halt( 3 );
                }
                $demo = codela_setup_run_demo( max( 0, (int) ( $assoc['en-fazla-adim'] ?? 0 ) ), max( 0, (int) ( $assoc['bekleme'] ?? 330 ) ), $log );
            } catch ( Throwable $error ) {
                WP_CLI::error( $error->getMessage() );
            }
            if ( ! empty( $demo['limited'] ) ) {
                WP_CLI::warning( 'Adım sınırında durdu (' . $demo['completed'] . '/' . $demo['total'] . '). Devam etmek için komutu yeniden çalıştırın.' );
                WP_CLI::halt( 2 );
            }
            $data = self::status( 'table' );
            if ( ! $data['tamam'] ) { WP_CLI::error( 'Kurulum tamamlanamadı. Durum yukarıdaki tabloda.' ); }
            if ( 'yakinda' === $data['gorunurluk'] ) { $log( 'Mağaza "yakında" modunda; açmak için WooCommerce → Ayarlar → Site görünürlüğü.' ); }
            WP_CLI::success( 'Mağaza hazır: ' . $data['adres'] );
        }

        private static function status( string $format ): array {
            $data = codela_setup_status();
            if ( 'json' === $format ) {
                WP_CLI::line( (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
                return $data;
            }
            $rows = [
                [ 'alan' => 'Storefront', 'deger' => $data['storefront']['surum'] ?: '—', 'durum' => $data['storefront']['etkin'] ? 'etkin' : 'etkin değil' ],
                [ 'alan' => 'Dil', 'deger' => $data['dil'], 'durum' => 'tr_TR' === $data['dil'] ? 'hazir' : 'farklı' ],
            ];
            foreach ( $data['varsayilanlar'] as $row ) {
                $rows[] = [ 'alan' => $row['ayar'], 'deger' => is_array( $row['deger'] ) ? implode( ',', $row['deger'] ) : (string) $row['deger'], 'durum' => $row['durum'] ];
            }
            $demo = $data['sablon'];
            $rows[] = [ 'alan' => 'Şablon', 'deger' => $demo ? $demo['tamamlanan'] . '/' . $demo['toplam'] : '—', 'durum' => $demo && $demo['bitti'] ? 'tamam' : ( ( $demo['hata'] ?? '' ) ?: 'bekliyor' ) ];
            $rows[] = [ 'alan' => 'Mağaza görünürlüğü', 'deger' => $data['gorunurluk'], 'durum' => '' ];
            WP_CLI\Utils\format_items( 'table', $rows, [ 'alan', 'deger', 'durum' ] );
            return $data;
        }
    }
    WP_CLI::add_command( 'codela kurulum', 'Codela_Setup_CLI' );
}
