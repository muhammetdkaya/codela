<?php
/** Independent SEO metadata for public WordPress documents. */
namespace Codela\SEO;
if ( ! defined( 'ABSPATH' ) ) { exit; }

function agency(): bool {
    $settings = function_exists( 'codela_theme_settings' ) ? \codela_theme_settings() : get_option( 'codela_theme_settings', [] );
    return is_array( $settings ) && 'agency' === ( $settings['site_experience'] ?? '' );
}
function conflict(): bool {
    return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' )
        || defined( 'SEOPRESS_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' ) || defined( 'SLIM_SEO_VER' )
        || defined( 'SLIM_SEO_VERSION' ) || defined( 'SQUIRRLY_VERSION' ) || class_exists( 'WPSEO_Options' );
}
function enabled(): bool {
    return ! conflict() && (bool) apply_filters( 'codela_seo_enabled', (bool) get_option( 'codela_seo_enabled', agency() ) );
}
function defaults( string $key ): array {
    $rows = [
        'home' => [ 'Web Tasarım, E-Ticaret ve Yazılım Ajansı', 'Markanıza özel mobil uyumlu web siteleri, WooCommerce e-ticaret çözümleri, özel yazılım ve WordPress teknik destek hizmetleri.' ],
        'hizmetler' => [ 'Dijital Ajans Hizmetleri', 'Web tasarım, WooCommerce mağaza kurulumu, özel yazılım, entegrasyon ve WordPress bakım hizmetlerimizin kapsamını inceleyin.' ],
        'web-tasarimi' => [ 'Kurumsal Web Sitesi ve Web Tasarım', 'Markanıza özel, mobil uyumlu, hızlı ve kolay yönetilen WordPress web siteleri. Arayüz tasarımından yayına kadar proje desteği.' ],
        'e-ticaret' => [ 'WooCommerce E-Ticaret Sitesi Kurulumu', 'Mobil odaklı WooCommerce mağazaları, ürün ve stok yönetimi, ödeme ve kargo entegrasyonları. E-ticaret projenizi planlayın.' ],
        'ozel-yazilim' => [ 'Özel Yazılım ve Entegrasyon Hizmetleri', 'İş süreçlerinize özel yazılım, yönetim panelleri, WordPress eklentileri ve sistem entegrasyonları için proje çözümleri.' ],
        'gelistirme-destek' => [ 'WordPress Bakım, Hız ve Teknik Destek', 'WordPress ve WooCommerce siteleri için performans optimizasyonu, bakım, güncelleme ve teknik geliştirme hizmetleri.' ],
        'hakkimizda' => [ 'Dijital Tasarım ve Yazılım Stüdyosu', 'Codela dijital tasarım ve yazılım stüdyosunun çalışma yaklaşımını, uzmanlık alanlarını ve proje sürecini keşfedin.' ],
        'iletisim' => [ 'İletişim ve Proje Teklifi', 'Web tasarım, e-ticaret veya özel yazılım projenizi görüşmek için Codela ile iletişime geçin.' ],
        'project' => [ 'Proje Başlat ve Teklif Al', 'Hizmet kapsamınızı, başlangıç takviminizi ve iletişim bilgilerinizi belirleyerek yeni proje talebinizi oluşturun.' ],
    ];
    return $rows[ $key ] ?? [ '', '' ];
}
function key_for( int $id ): string {
    if ( ! $id || ! agency() ) { return ''; }
    foreach ( [ '_codela_agency_demo_key' => 'codela-agency-starter:1:', '_codela_agency_service_detail_key' => 'codela-agency-detail:1:' ] as $meta => $prefix ) {
        $value = (string) get_post_meta( $id, $meta, true );
        if ( strpos( $value, $prefix ) === 0 ) { return substr( $value, strlen( $prefix ) ); }
    }
    return 'codela-agency-project:1' === get_post_meta( $id, '_codela_agency_project_key', true ) ? 'project' : '';
}
function effective_title( int $id, string $fallback = '' ): string {
    $custom = (string) get_post_meta( $id, '_codela_seo_title', true );
    if ( '' !== $custom ) { return $custom; }
    [ $name ] = defaults( key_for( $id ) );
    return $name ? $name . ' – ' . get_bloginfo( 'name' ) : $fallback;
}
/** What the shop owner wrote about a product (store app › Google görünümü); it is shown whether or not Codela SEO is on. */
function product_meta( string $key ): string {
    return ! conflict() && is_singular( 'product' ) && ! is_preview() ? (string) get_post_meta( get_queried_object_id(), '_codela_seo_' . $key, true ) : '';
}
function title( string $value ): string {
    $own = product_meta( 'title' );
    if ( '' !== $own ) { return $own; }
    if ( ! enabled() || ! is_singular() || is_preview() || is_feed() ) { return $value; }
    $id = get_queried_object_id();
    return effective_title( $id, $value );
}
function description( int $id ): string {
    $custom = (string) get_post_meta( $id, '_codela_seo_description', true );
    if ( $custom !== '' ) { return $custom; }
    [ , $desc ] = defaults( key_for( $id ) );
    if ( $desc ) { return $desc; }
    $p = get_post( $id );
    if ( ! $p || post_password_required( $p ) ) { return ''; }
    $raw = $p->post_excerpt ?: $p->post_content;
    $plain = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( $raw ), true ) ) ?? '' );
    return wp_html_excerpt( $plain, 155, '…' );
}
function private_ids(): array {
    $ids = [];
    foreach ( [ 'woocommerce_myaccount_page_id', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id' ] as $option ) {
        $id = (int) get_option( $option ); if ( $id > 0 ) { $ids[] = $id; }
    }
    if ( function_exists( 'codela_account_url' ) ) {
        $id = url_to_postid( \codela_account_url() ); if ( $id > 0 ) { $ids[] = $id; }
    }
    return array_values( array_unique( $ids ) );
}
function demo_site(): bool {
    return agency() && 'codela.dev' === strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
}
function hidden_document(): bool {
    if ( is_search() || is_404() || is_preview() ) { return true; }
    if ( function_exists( 'is_account_page' ) && is_account_page() ) { return true; }
    if ( function_exists( 'is_cart' ) && is_cart() || function_exists( 'is_checkout' ) && is_checkout() ) { return true; }
    if ( ! is_singular() ) { return false; }
    $id = get_queried_object_id();
    return in_array( $id, private_ids(), true ) || post_password_required( $id )
        || '1' === get_post_meta( $id, '_codela_seo_noindex', true )
        || ( 'project' === key_for( $id ) && isset( $_GET['codela_receipt'] ) )
        || ( demo_site() && (bool) get_post_meta( $id, '_codela_demo_key', true ) );
}
function robots( array $robots ): array {
    if ( enabled() && hidden_document() ) { $robots['noindex'] = true; unset( $robots['index'] ); }
    // Do not override an explicit administrator or third-party snippet restriction.
    if ( enabled() && is_singular() && ! hidden_document() && ! isset( $robots['noindex'], $robots['nosnippet'] )
        && empty( $robots['noindex'] ) && empty( $robots['nosnippet'] ) && get_option( 'blog_public' ) ) {
        $robots += [ 'max-snippet' => '-1', 'max-video-preview' => '-1', 'max-image-preview' => 'large' ];
    }
    return $robots;
}
function sitemap_args( array $args, string $type ): array {
    if ( ! enabled() ) { return $args; }
    $exclude = $args['post__not_in'] ?? [];
    if ( 'page' === $type ) { $exclude = array_merge( $exclude, private_ids() ); }
    if ( $exclude ) { $args['post__not_in'] = array_values( array_unique( $exclude ) ); }
    $clauses = [ 'relation' => 'AND', [ 'relation' => 'OR',
        [ 'key' => '_codela_seo_noindex', 'compare' => 'NOT EXISTS' ],
        [ 'key' => '_codela_seo_noindex', 'value' => '1', 'compare' => '!=' ],
    ] ];
    if ( ! empty( $args['meta_query'] ) ) { $clauses[] = $args['meta_query']; }
    if ( demo_site() ) { $clauses[] = [ 'key' => '_codela_demo_key', 'compare' => 'NOT EXISTS' ]; }
    $args['meta_query'] = $clauses;
    return $args;
}
function canonical( $url, $post ) {
    if ( ! enabled() || ! $post instanceof \WP_Post ) { return $url; }
    $custom = (string) get_post_meta( $post->ID, '_codela_seo_canonical', true );
    return $custom ?: $url;
}
function image( int $id ): string {
    $custom = (string) get_post_meta( $id, '_codela_seo_image', true );
    if ( $custom ) { return $custom; }
    $featured = (string) get_the_post_thumbnail_url( $id, 'large' );
    if ( $featured ) { return $featured; }
    if ( key_for( $id ) && function_exists( 'codela_sf_agency_media_url' ) ) {
        $files = [ 'web-tasarimi' => 'agency-light-web.jpg', 'e-ticaret' => 'agency-light-commerce.jpg', 'ozel-yazilim' => 'agency-light-software.jpg' ];
        $asset = $files[ key_for( $id ) ] ?? 'agency-reference-hero.jpg';
        $url = (string) \codela_sf_agency_media_url( $asset );
        if ( $url ) { return $url; }
    }
    return (string) get_site_icon_url( 512 );
}
function schema( int $id, string $url, string $desc ): array {
    $home = home_url( '/' ); $name = get_bloginfo( 'name' ); $org = $home . '#organization';
    $graph = [];
    if ( is_front_page() || key_for( $id ) ) {
        $organization = [ '@type' => 'Organization', '@id' => $org, 'name' => $name, 'url' => $home ];
        $logo_id = (int) get_theme_mod( 'custom_logo' );
        $logo = $logo_id ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';
        if ( $logo ) { $organization['logo'] = $logo; }
        if ( demo_site() ) {
            $organization['description'] = defaults( 'home' )[1];
        }
        if ( function_exists( 'codela_public_contact' ) ) {
            $contact = \codela_public_contact();
            if ( $contact['phone'] ) { $organization['telephone'] = $contact['phone']; }
            if ( $contact['email'] ) { $organization['email'] = $contact['email']; }

        }
        $graph[] = $organization;
        if ( is_front_page() ) { $graph[] = [ '@type' => 'WebSite', '@id' => $home . '#website', 'url' => $home, 'name' => $name, 'publisher' => [ '@id' => $org ] ]; }
    }
    $key = key_for( $id );
    $page = [ '@type' => 'WebPage', '@id' => $url . '#webpage', 'url' => $url,
        'name' => effective_title( $id, get_the_title( $id ) ), 'inLanguage' => str_replace( '_', '-', get_locale() ) ];
    if ( $desc ) { $page['description'] = $desc; }
    if ( $key || is_front_page() ) { $page['about'] = [ '@id' => $org ]; }
    if ( ! is_front_page() && 'page' === get_post_type( $id ) ) { $page['breadcrumb'] = [ '@id' => $url . '#breadcrumb' ]; }
    $graph[] = $page;
    if ( in_array( $key, [ 'web-tasarimi', 'e-ticaret', 'ozel-yazilim', 'gelistirme-destek' ], true ) ) {
        [ $service ] = defaults( $key );
        $graph[] = [ '@type' => 'Service', '@id' => $url . '#service', 'name' => $service, 'serviceType' => $service, 'description' => $desc, 'url' => $url, 'provider' => [ '@id' => $org ] ];
    }
    if ( ! is_front_page() && 'page' === get_post_type( $id ) ) {
        $items = [ [ '@type' => 'ListItem', 'position' => 1, 'name' => __( 'Home', 'codela-commerce-toolkit' ), 'item' => $home ] ];
        foreach ( array_reverse( get_post_ancestors( $id ) ) as $parent ) {
            if ( (int) $parent === (int) get_option( 'page_on_front' ) ) { continue; }
            if ( 'publish' !== get_post_status( $parent ) ) { continue; }
            $items[] = [ '@type' => 'ListItem', 'position' => count( $items ) + 1, 'name' => get_the_title( $parent ), 'item' => get_permalink( $parent ) ];
        }
        $items[] = [ '@type' => 'ListItem', 'position' => count( $items ) + 1, 'name' => get_the_title( $id ), 'item' => $url ];
        $graph[] = [ '@type' => 'BreadcrumbList', '@id' => $url . '#breadcrumb', 'itemListElement' => $items ];
    }
    return $graph;
}
function head(): void {
    $own = product_meta( 'description' );
    if ( '' !== $own ) { echo '<meta name="description" content="' . esc_attr( $own ) . '">' . "\n"; }
    if ( ! enabled() || ! is_singular() || hidden_document() || is_feed() || ! get_option( 'blog_public' ) ) { return; }
    $id = get_queried_object_id();
    // WooCommerce retains product schema, canonical and commerce-specific metadata.
    if ( 'product' === get_post_type( $id ) ) { return; }
    $url = wp_get_canonical_url( $id );
    if ( ! $url ) { return; }
    $desc = description( $id );
    $name = wp_get_document_title();
    $tags = [ 'og:title' => $name, 'og:type' => 'post' === get_post_type( $id ) ? 'article' : 'website', 'og:url' => $url,
        'og:site_name' => get_bloginfo( 'name' ), 'og:locale' => get_locale(), 'og:description' => $desc, 'og:image' => image( $id ) ];
    if ( $desc ) { echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n"; }
    foreach ( $tags as $key => $value ) { if ( $value ) { echo '<meta property="' . esc_attr( $key ) . '" content="' . esc_attr( $value ) . '">' . "\n"; } }
    echo '<meta name="twitter:card" content="' . ( $tags['og:image'] ? 'summary_large_image' : 'summary' ) . '">' . "\n";
    foreach ( [ 'title', 'description', 'image' ] as $key ) { if ( $tags['og:' . $key] ) { echo '<meta name="twitter:' . $key . '" content="' . esc_attr( $tags['og:' . $key] ) . '">' . "\n"; } }
    $graph = schema( $id, $url, $desc );
    if ( $graph ) { echo '<script type="application/ld+json">' . wp_json_encode( [ '@context' => 'https://schema.org', '@graph' => $graph ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n"; }
}
function old_language(): void {
    // Only known obsolete duplicate home URLs on codela.dev, never real translated sites.
    if ( ! enabled() || ! demo_site() || ! is_front_page() || ! is_array( $_GET ) || count( $_GET ) !== 1
        || defined( 'ICL_SITEPRESS_VERSION' ) || function_exists( 'pll_current_language' ) || defined( 'TRP_PLUGIN_VERSION' ) || defined( 'WEGLOT_VERSION' ) ) { return; }
    if ( ! in_array( $_GET['lang'] ?? '', [ 'es', 'de' ], true ) || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', [ 'GET', 'HEAD' ], true ) ) { return; }
    wp_safe_redirect( home_url( '/' ), 301, 'Codela SEO' ); exit;
}
function settings(): void {
    register_setting( 'reading', 'codela_seo_enabled', [ 'type' => 'boolean', 'sanitize_callback' => 'rest_sanitize_boolean' ] );
    add_settings_field( 'codela_seo_enabled', 'Codela SEO', static function() {
        echo '<input type="hidden" name="codela_seo_enabled" value="0"><label><input type="checkbox" name="codela_seo_enabled" value="1" ' . checked( (bool) get_option( 'codela_seo_enabled', agency() ), true, false ) . '> ' . esc_html__( 'Enable Codela SEO metadata and sitemap controls', 'codela-commerce-toolkit' ) . '</label>';
        if ( conflict() ) { echo '<p class="description">' . esc_html__( 'Another SEO plugin is active. Codela SEO output is paused.', 'codela-commerce-toolkit' ) . '</p>'; }
    }, 'reading' );
}
function fields(): array {
    return [ 'title' => 'SEO title', 'description' => 'Meta description', 'canonical' => 'Canonical URL (optional)', 'image' => 'Social image URL (optional)', 'noindex' => 'Do not index this page' ];
}
function box( $post ): void {
    wp_nonce_field( 'codela_seo_save', 'codela_seo_nonce' );
    if ( conflict() ) { echo '<p>' . esc_html__( 'Another SEO plugin is active. Codela SEO output is paused.', 'codela-commerce-toolkit' ) . '</p>'; }
    echo '<p>' . esc_html__( 'Empty fields use automatic values. The preview below is already applied to public pages; manual entries are optional.', 'codela-commerce-toolkit' ) . '</p>';
    $automatic = [ 'title' => effective_title( $post->ID, get_the_title( $post->ID ) . ' – ' . get_bloginfo( 'name' ) ),
        'description' => description( $post->ID ), 'canonical' => (string) get_permalink( $post->ID ), 'image' => image( $post->ID ) ];
    foreach ( fields() as $key => $label ) {
        $value = (string) get_post_meta( $post->ID, '_codela_seo_' . $key, true );
        echo '<p><label for="codela-seo-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><br>';
        $name = 'codela_seo_' . $key;
        if ( 'noindex' === $key ) { echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0"><input type="checkbox" id="codela-seo-noindex" name="' . esc_attr( $name ) . '" value="1" ' . checked( $value, '1', false ) . '>'; }
        elseif ( 'description' === $key ) { echo '<textarea class="widefat" rows="3" id="codela-seo-description" name="' . esc_attr( $name ) . '">' . esc_textarea( $value ) . '</textarea>'; }
        else { echo '<input class="widefat" type="' . ( in_array( $key, [ 'canonical', 'image' ], true ) ? 'url' : 'text' ) . '" id="codela-seo-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">'; }
        if ( '' === $value && ! empty( $automatic[ $key ] ) ) {
            echo '<span class="description" style="display:block;overflow-wrap:anywhere">' . esc_html__( 'Automatic:', 'codela-commerce-toolkit' ) . ' ' . esc_html( $automatic[ $key ] ) . '</span>';
        }
        echo '</p>';
    }
}
function save( int $id ): void {
    if ( ! isset( $_POST['codela_seo_nonce'] ) || ! is_string( $_POST['codela_seo_nonce'] )
        || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['codela_seo_nonce'] ) ), 'codela_seo_save' )
        || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id ) ) { return; }
    foreach ( fields() as $key => $label ) {
        $raw = $_POST['codela_seo_' . $key ] ?? null;
        if ( ! is_string( $raw ) ) { continue; }
        $raw = wp_unslash( $raw );
        $value = in_array( $key, [ 'canonical', 'image' ], true ) ? esc_url_raw( $raw, [ 'http', 'https' ] )
            : ( 'noindex' === $key ? ( '1' === $raw ? '1' : '' ) : sanitize_text_field( $raw ) );
        if ( '' === $value ) { delete_post_meta( $id, '_codela_seo_' . $key ); }
        else { update_post_meta( $id, '_codela_seo_' . $key, $value ); }
    }
}
add_action( 'admin_init', __NAMESPACE__ . '\\settings' );
add_action( 'add_meta_boxes', static function() {
    foreach ( [ 'page', 'post' ] as $type ) { add_meta_box( 'codela-seo', 'Codela SEO', __NAMESPACE__ . '\\box', $type, 'normal', 'default' ); }
} );
add_action( 'save_post_page', __NAMESPACE__ . '\\save' );
add_action( 'save_post_post', __NAMESPACE__ . '\\save' );
add_filter( 'pre_get_document_title', __NAMESPACE__ . '\\title', 20 );
add_filter( 'wp_robots', __NAMESPACE__ . '\\robots', 20 );
add_filter( 'get_canonical_url', __NAMESPACE__ . '\\canonical', 20, 2 );
add_filter( 'wp_sitemaps_posts_query_args', __NAMESPACE__ . '\\sitemap_args', 20, 2 );
add_action( 'wp_head', __NAMESPACE__ . '\\head', 20 );
add_action( 'template_redirect', __NAMESPACE__ . '\\old_language', 1 );


/** IndexNow: disclose only canonical public URLs, never form or account data. */
function indexnow_enabled(): bool {
    return enabled() && (bool) get_option( 'blog_public' ) && (bool) get_option( 'codela_seo_indexnow', demo_site() );
}
function indexnow_key(): string {
    $key = (string) get_option( 'codela_seo_indexnow_key', '' );
    if ( preg_match( '/^[a-f0-9]{32}$/D', $key ) ) { return $key; }
    $key = str_replace( '-', '', wp_generate_uuid4() );
    if ( ! preg_match( '/^[a-f0-9]{32}$/D', $key ) ) { return ''; }
    if ( add_option( 'codela_seo_indexnow_key', $key, '', false ) ) { return $key; }
    $saved = (string) get_option( 'codela_seo_indexnow_key', '' );
    return preg_match( '/^[a-f0-9]{32}$/D', $saved ) ? $saved : '';
}
function indexnow_url( string $url, string $host ): bool {
    $parts = wp_parse_url( $url );
    return is_array( $parts ) && in_array( $parts['scheme'] ?? '', [ 'http', 'https' ], true )
        && strtolower( $parts['host'] ?? '' ) === strtolower( $host )
        && ! isset( $parts['user'], $parts['pass'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] )
        && ! isset( $parts['query'] ) && ! isset( $parts['fragment'] );
}
function indexnow_public_url( int $id ): string {
    $p = get_post( $id );
    if ( ! $p || ! in_array( $p->post_type, [ 'page', 'post' ], true ) || 'publish' !== $p->post_status
        || '' !== $p->post_password || in_array( $id, private_ids(), true )
        || '1' === get_post_meta( $id, '_codela_seo_noindex', true )
        || ( demo_site() && get_post_meta( $id, '_codela_demo_key', true ) ) ) { return ''; }
    $url = (string) get_permalink( $id );
    $custom = (string) get_post_meta( $id, '_codela_seo_canonical', true );
    if ( $custom && $url !== $custom ) { return ''; }
    return indexnow_url( $url, (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) ? $url : '';
}
function indexnow_key_route( $wp ): void {
    if ( ! indexnow_enabled() || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', [ 'GET', 'HEAD' ], true ) ) { return; }
    $key = (string) get_option( 'codela_seo_indexnow_key', '' );
    if ( ! preg_match( '/^[a-f0-9]{32}$/D', $key ) || $wp->request !== $key . '.txt' ) { return; }
    status_header( 200 ); nocache_headers();
    header( 'Content-Type: text/plain; charset=utf-8' );
    if ( 'HEAD' !== $_SERVER['REQUEST_METHOD'] ) { echo esc_html( $key ); }
    exit;
}
function indexnow_queue( int $id ): bool {
    if ( ! indexnow_enabled() || ! indexnow_public_url( $id ) ) { return false; }
    if ( wp_next_scheduled( 'codela_seo_indexnow_submit', [ $id, 0 ] ) ) { return true; }
    return (bool) wp_schedule_single_event( time() + 60, 'codela_seo_indexnow_submit', [ $id, 0 ] );
}
function indexnow_submit( int $id, int $attempt = 0 ): void {
    if ( ! indexnow_enabled() ) { return; }
    $url = indexnow_public_url( $id );
    $key = indexnow_key();
    if ( ! $url || ! $key ) { return; }
    $host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
    $location = home_url( '/' . $key . '.txt' );
    // Only send after confirming the public key endpoint is reachable.
    $probe = wp_safe_remote_get( $location, [ 'timeout' => 5, 'redirection' => 0, 'limit_response_size' => 128 ] );
    $code = 0;
    if ( ! is_wp_error( $probe ) && 200 === wp_remote_retrieve_response_code( $probe ) && trim( wp_remote_retrieve_body( $probe ) ) === $key ) {
        $response = wp_safe_remote_post( 'https://api.indexnow.org/indexnow', [ 'timeout' => 8, 'redirection' => 0,
            'headers' => [ 'Content-Type' => 'application/json; charset=utf-8' ],
            'body' => wp_json_encode( [ 'host' => $host, 'key' => $key, 'keyLocation' => $location, 'urlList' => [ $url ] ] ) ] );
        $code = is_wp_error( $response ) ? 0 : wp_remote_retrieve_response_code( $response );
    }
    update_option( 'codela_seo_indexnow_status', [ 'code' => $code, 'time' => time() ], false );
    if ( $attempt < 2 && ( 0 === $code || 429 === $code || $code >= 500 ) ) {
        wp_schedule_single_event( time() + ( $attempt + 1 ) * HOUR_IN_SECONDS, 'codela_seo_indexnow_submit', [ $id, $attempt + 1 ] );
    }
}
function indexnow_initial(): void {
    if ( ! indexnow_enabled() || ! demo_site() || '1' === get_option( 'codela_seo_indexnow_initial', '' ) ) { return; }
    if ( ! indexnow_key() ) { return; }
    $ids = get_posts( [ 'post_type' => 'page', 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => 40,
        'meta_query' => [ 'relation' => 'OR', [ 'key' => '_codela_agency_demo_key', 'compare' => 'EXISTS' ],
            [ 'key' => '_codela_agency_service_detail_key', 'compare' => 'EXISTS' ], [ 'key' => '_codela_agency_project_key', 'compare' => 'EXISTS' ] ] ] );
    if ( ! $ids ) { return; }
    $queued = false;
    foreach ( $ids as $id ) {
        if ( key_for( (int) $id ) && indexnow_public_url( (int) $id ) ) {
            if ( ! indexnow_queue( (int) $id ) ) { return; }
            $queued = true;
        }
    }
    if ( $queued ) { update_option( 'codela_seo_indexnow_initial', '1', false ); }
}
add_action( 'parse_request', __NAMESPACE__ . '\\indexnow_key_route', 1 );
add_action( 'codela_seo_indexnow_submit', __NAMESPACE__ . '\\indexnow_submit', 10, 2 );
add_action( 'init', __NAMESPACE__ . '\\indexnow_initial', 30 );
add_action( 'save_post_page', __NAMESPACE__ . '\\indexnow_queue', 99 );
add_action( 'save_post_post', __NAMESPACE__ . '\\indexnow_queue', 99 );
add_action( 'updated_post_meta', static function( $meta_id, $id, $key ) {
    if ( in_array( $key, [ '_codela_page_layout', '_codela_seo_title', '_codela_seo_description', '_codela_seo_canonical', '_codela_seo_image' ], true ) ) { indexnow_queue( (int) $id ); }
}, 99, 3 );
add_action( 'admin_init', static function() {
    register_setting( 'reading', 'codela_seo_indexnow', [ 'type' => 'boolean', 'sanitize_callback' => 'rest_sanitize_boolean' ] );
    add_settings_field( 'codela_seo_indexnow', 'IndexNow', static function() {
        echo '<input type="hidden" name="codela_seo_indexnow" value="0"><label><input type="checkbox" name="codela_seo_indexnow" value="1" ' . checked( (bool) get_option( 'codela_seo_indexnow', demo_site() ), true, false ) . '> ' . esc_html__( 'Notify participating search engines about public page updates', 'codela-commerce-toolkit' ) . '</label>';
        $status = get_option( 'codela_seo_indexnow_status', [] );
        if ( is_array( $status ) && isset( $status['code'] ) ) { echo '<p class="description">HTTP: ' . esc_html( (string) $status['code'] ) . '</p>'; }
    }, 'reading' );
} );
