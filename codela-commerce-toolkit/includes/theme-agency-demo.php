<?php
/**
 * Native, repeatable agency starter for the same Codela page editor used by shops.
 * No site type is stored. Existing pages and manually edited layouts are preserved.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
const CODELA_AGENCY_DEMO_STATE = 'codela_agency_demo_state_v1';
// Content revision is independent of plugin, theme and stable ownership keys.
const CODELA_AGENCY_STARTER_VERSION = '1.0.0';

function codela_agency_demo_requirements(): array {
    $errors = [];
    if ( 'codela-storefront' !== get_template() ) { $errors[] = 'Önce Codela Storefront temasını etkinleştirin.'; }
    if ( ! function_exists( 'codela_sections_clean' ) || ! function_exists( 'codela_sections_validate_meta' ) ) { $errors[] = 'Codela sayfa düzenleyicisi gerekli.'; }
    return $errors;
}
function codela_agency_demo_jobs(): array {
    return [ [ 'page', 'home' ], [ 'page', 'hizmetler' ], [ 'page', 'hakkimizda' ], [ 'page', 'iletisim' ],
        [ 'menu', 'main' ], [ 'configure', 'site' ], [ 'verify', 'all' ] ];
}
function codela_agency_demo_items( array $rows, string $scope ): array {
    $items = [];
    foreach ( $rows as $index => $row ) {
        $items[] = [ 'id' => $scope . '-' . ( $index + 1 ), 'enabled' => true, 'title' => $row[0], 'body' => $row[1] ];
    }
    return $items;
}
function codela_agency_demo_section( string $type, string $id, string $title, string $description, array $rows = [], array $extra = [] ): array {
    $data = codela_sections_clean( $type, array_merge( [
        'schemaVersion' => 1, 'id' => $id, 'enabled' => true, 'title' => $title, 'description' => $description,
        'items' => codela_agency_demo_items( $rows, $id ),
    ], $extra ) );
    if ( is_wp_error( $data ) ) { throw new RuntimeException( $data->get_error_message() ); }
    return [ 'blockName' => 'codela/section-' . $type, 'attrs' => [ 'data' => $data ],
        'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => [] ];
}
/** Build real editor-owned sections; importing does not depend on a theme mode. */
function codela_agency_demo_layout( string $page ): string {
    $blocks = [];
    if ( 'home' === $page ) {
        // One clear first-screen hero. Card Swap remains an independent
        // insertable alternative; starter services and process follow below.
        $blocks[] = codela_agency_demo_section( 'agency-scroll', 'agency-starter-scroll',
            'Markanıza özel web siteleri, e-ticaret ve yazılım.',
            'İşiniz için doğru dijital deneyimi tasarlıyor, geliştiriyor ve yayına alıyoruz.',
            [] );
        $blocks[] = codela_agency_demo_section( 'agency-services', 'agency-starter-services',
            'Web sitenizden özel yazılıma.',
            'Markanız için web, e-ticaret ve özel yazılım çözümleri geliştiriyoruz.',
            [ [ 'E-Ticaret', 'Ürün keşfi, güvenli ödeme, sipariş yönetimi ve kargoyu birleştiren WooCommerce mağazaları.' ],
              [ 'Web Tasarım', 'Özgün, mobil uyumlu kurumsal siteler ve kolay yönetilebilir WordPress sayfaları.' ],
              [ 'Özel Yazılım', 'İş akışınıza uygun eklentiler, yönetim panelleri ve API bağlantıları.' ],
              [ 'Bakım ve Geliştirme', 'Mevcut siteniz için hız, güvenlik, teknik bakım ve yeni özellik geliştirme.' ] ] );
        $blocks[] = codela_agency_demo_section( 'agency-process', 'agency-starter-process',
            'Birlikte nasıl çalışıyoruz?',
            'Keşiften yayına, hangi adımda ne yaptığımızı açıkça paylaşıyoruz.',
            [ [ 'Keşif ve Planlama', 'Hedefleri, kullanıcı ihtiyaçlarını ve içerik yapısını netleştirir; yol haritasını oluştururuz.' ],
              [ 'Tasarım ve Geliştirme', 'Özgün arayüzü geliştirir, gerekli yönetim ve entegrasyon akışlarını kurarız.' ],
              [ 'Test, Yayın ve Destek', 'Mobil görünümü, temel performansı ve kritik akışları test ederek yayına hazırlarız.' ] ] );
    } elseif ( 'hizmetler' === $page ) {
        $blocks[] = codela_agency_demo_section( 'info', 'agency-starter-services-page',
            'Hizmetlerimiz', 'İhtiyaca uygun dijital çözümler.',
            [ [ 'Web Sitesi', 'Özgün kurumsal WordPress ve Elementor geliştirme.' ],
              [ 'E-Ticaret', 'WooCommerce mağaza deneyimi ve entegrasyonlar.' ],
              [ 'Özel Yazılım', 'İşinize özgü eklenti, API ve otomasyon.' ] ] );
    } elseif ( 'hakkimizda' === $page ) {
        $blocks[] = codela_agency_demo_section( 'agency-about', 'agency-starter-about-compact',
            'Dijitalde iyi görünmek yetmez. İyi çalışmalı.',
            'Codela, markalar için web siteleri, e-ticaret deneyimleri ve özel yazılımlar tasarlayan bir dijital stüdyo. Fikirden yayına, tasarım ve teknolojiyi tek bir bütün olarak ele alıyoruz.',
            [
              [ 'Önce doğru çözüm', 'İşin amacını ve kullanıcıların ihtiyacını netleştirir, gereksiz karmaşıklığı azaltırız.' ],
              [ 'Tasarım ve yazılım birlikte', 'Görsel kaliteyi hız, erişilebilirlik ve sürdürülebilir koddan ayrı düşünmeyiz.' ],
              [ 'Şeffaf iş birliği', 'Kararları anlaşılır kılar, geri bildirimleri sürecin doğal parçası olarak ele alırız.' ],
            ],
            [
                'approach_title' => 'Az karmaşa. Daha iyi deneyim.',
                'approach_description' => 'Her projede önce asıl ihtiyacı anlamaya odaklanıyoruz. Ardından tasarım kararlarını, teknik altyapıyı ve kullanıcı deneyimini aynı hedef etrafında birleştiriyoruz.',
                'contact_title' => 'Aklında bir proje mi var?',
                'contact_description' => 'İhtiyacını kısaca anlat. Nereden başlayabileceğimizi birlikte netleştirelim.',
            ] );
    } elseif ( 'iletisim' === $page ) {
        $blocks[] = codela_agency_demo_section( 'contact', 'agency-starter-contact',
            'İletişim', 'Bu e-posta adresi örnektir. Yayına geçmeden önce kendi iletişim bilgilerinizi yazın.', [], [ 'email' => 'merhaba@example.com' ] );
    } else {
        throw new InvalidArgumentException( 'Bilinmeyen ajans sayfası.' );
    }
    $root = codela_sections_root_block( $blocks );
    $valid = codela_sections_validate_root( $root );
    if ( is_wp_error( $valid ) ) { throw new RuntimeException( $valid->get_error_message() ); }
    $layout = serialize_block( $root );
    $valid = codela_sections_validate_meta( $layout );
    if ( is_wp_error( $valid ) ) { throw new RuntimeException( $valid->get_error_message() ); }
    return $layout;
}
/**
 * Update only original 1.2.28 homepage copy, never a personalized section.
 * This is a data migration: new starters are authored in the editor itself,
 * rather than visually replaced by the Storefront renderer at each request.
 */
function codela_agency_demo_upgrade_home_content_v1(): bool {
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $id = is_array( $state ) && ! empty( $state['done'] )
        ? (int) ( $state['pages']['home'] ?? 0 ) : 0;
    if ( ! $id || 'page' !== get_option( 'show_on_front' )
        || $id !== (int) get_option( 'page_on_front' )
        || 'codela-agency-starter:1:home' !== get_post_meta( $id, '_codela_agency_demo_key', true )
        || metadata_exists( 'post', $id, '_codela_agency_content_backup_v1' ) ) { return false; }
    $post = get_post( $id );
    if ( ! $post || 'page' !== $post->post_type || '' !== trim( (string) $post->post_content ) ) { return false; }
    $before = get_post_meta( $id, CODELA_LAYOUT_META, true );
    if ( ! is_string( $before ) || '' === $before ) { return false; }
    $roots = array_values( array_filter( parse_blocks( $before ), static fn( $b ) =>
        ! empty( $b['blockName'] ) || '' !== trim( (string) ( $b['innerHTML'] ?? '' ) ) ) );
    if ( 1 !== count( $roots ) || 'codela/page-layout' !== ( $roots[0]['blockName'] ?? '' ) ) { return false; }
    $root = $roots[0];
    $children = $root['innerBlocks'] ?? [];
    if ( count( $children ) !== 3 ) { return false; }
    $old_services = codela_agency_demo_section( 'agency-services', 'agency-starter-services',
        'Fikirden yayına, yanınızdayız.',
        'İhtiyacınıza göre tasarlanan, kullanımı kolay ve hızlı dijital çözümler.',
        [ [ 'Kurumsal Web & Redesign', 'Markanıza özel, mobil öncelikli WordPress arayüzleri.' ],
          [ 'Elementor & Özel Widget', 'Figma tasarımını hassas ve kolay yönetilebilir bileşenlere dönüştürürüz.' ],
          [ 'WooCommerce & E-Ticaret', 'Ödeme, kargo ve dönüşüm akışlarıyla eksiksiz mağazalar.' ],
          [ 'Özel Eklenti & API', 'ERP/CRM entegrasyonları ve işinize özel WordPress çözümleri.' ] ] );
    $old_process = codela_agency_demo_section( 'agency-process', 'agency-starter-process',
        'Birlikte nasıl çalışıyoruz?',
        'Keşiften yayına kadar şeffaf ve ölçülebilir bir iş akışı.',
        [ [ 'Analiz, UX ve Altyapı', 'Hedefleri, içerik mimarisini ve doğru teknolojiyi belirleriz.' ],
          [ 'Tasarım ve Geliştirme', 'Özel arayüz, Elementor bileşenleri ve entegrasyonları geliştiririz.' ],
          [ 'Test, Yayın ve Destek', 'Performans, mobil ve güvenlik kontrolleri sonrasında yayına alırız.' ] ] );
    $updated = parse_blocks( codela_agency_demo_layout( 'home' ) )[0]['innerBlocks'];
    $changed = false;
    foreach ( [ 1 => $old_services, 2 => $old_process ] as $index => $pristine ) {
        if ( ( $children[ $index ]['blockName'] ?? '' ) === $pristine['blockName']
            && ( $children[ $index ]['attrs']['data'] ?? null ) === $pristine['attrs']['data'] ) {
            $children[ $index ] = $updated[ $index ];
            $changed = true;
        }
    }
    if ( ! $changed ) { return false; }
    $root['innerBlocks'] = $children;
    $root['innerContent'] = array_fill( 0, count( $children ), null );
    $next = serialize_block( $root );
    if ( is_wp_error( codela_sections_validate_meta( $next ) ) ) { return false; }
    if ( ! add_post_meta( $id, '_codela_agency_content_backup_v1', wp_slash( [
        'layout' => $before, 'date' => gmdate( 'c' ), 'version' => '1.2.28',
    ] ), true ) ) { return false; }
    update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $next ) );
    if ( get_post_meta( $id, CODELA_LAYOUT_META, true ) !== $next ) {
        update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $before ) );
        throw new RuntimeException( 'Ajans metin geçişi doğrulanamadı, önceki düzen geri yüklendi.' );
    }
    return true;
}
add_action( 'init', static function(): void {
    if ( get_option( 'codela_agency_home_content_v1', false ) || ! is_admin()
        || ! current_user_can( 'manage_options' )
        || 'codela-storefront' !== get_template()
        || version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.384', '<' ) ) { return; }
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $home = is_array( $state ) && ! empty( $state['done'] )
        ? (int) ( $state['pages']['home'] ?? 0 ) : 0;
    if ( ! $home || 'page' !== get_option( 'show_on_front' )
        || $home !== (int) get_option( 'page_on_front' ) ) { return; }
    try {
        $result = codela_agency_demo_upgrade_home_content_v1();
        update_option( 'codela_agency_home_content_v1', $result ? 'upgraded' : 'preserved', false );
    } catch ( Throwable $e ) {
        error_log( '[Codela] Agency content migration deferred: ' . get_class( $e ) );
    }
}, 126 );


/**
 * Existing websites already upgraded from Services to Bento store real editor
 * data. Reconcile only the fully untouched original starter (not individual
 * modified cards), with full backup and rollback.
 */
function codela_agency_demo_upgrade_bento_copy_v1(): bool {
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $id = is_array( $state ) && ! empty( $state['done'] )
        ? (int) ( $state['pages']['home'] ?? 0 ) : 0;
    if ( ! $id || 'page' !== get_option( 'show_on_front' )
        || $id !== (int) get_option( 'page_on_front' )
        || 'codela-agency-starter:1:home' !== get_post_meta( $id, '_codela_agency_demo_key', true )
        || metadata_exists( 'post', $id, '_codela_agency_bento_copy_backup_v1' ) ) { return false; }
    $post = get_post( $id );
    if ( ! $post || 'page' !== $post->post_type || '' !== trim( (string) $post->post_content ) ) { return false; }
    $old = get_post_meta( $id, CODELA_LAYOUT_META, true );
    if ( ! is_string( $old ) || '' === $old ) { return false; }
    $roots = array_values( array_filter( parse_blocks( $old ), static fn( $block ) =>
        ! empty( $block['blockName'] ) || '' !== trim( (string) ( $block['innerHTML'] ?? '' ) ) ) );
    if ( 1 !== count( $roots ) || 'codela/page-layout' !== ( $roots[0]['blockName'] ?? '' ) ) { return false; }
    $root = $roots[0];
    $children = $root['innerBlocks'] ?? [];
    $current = $children[1] ?? [];
    $old_bento = codela_agency_demo_section( 'agency-bento', 'agency-starter-bento', 'Uzmanlık Alanları', '',
        [
            [ 'Web Tasarım', 'Kurumsal · Arayüz · Dönüşüm' ],
            [ 'E-Ticaret', 'Satış · Akış' ],
            [ 'Özel Yazılım', 'Ölçek · API' ],
            [ 'Optimizasyon / Destek', 'Hız · Güvenlik · Sürekli bakım' ],
        ] );
    if ( ( $current['blockName'] ?? '' ) !== $old_bento['blockName']
        || ( $current['attrs']['data'] ?? null ) !== $old_bento['attrs']['data'] ) { return false; }
    $children[1] = codela_agency_demo_section( 'agency-bento', 'agency-starter-bento',
        'Uzmanlık Alanları', '', [
            [ 'Web Tasarım', 'Kurumsal · UI/UX · WordPress' ],
            [ 'E-Ticaret', 'WooCommerce · POS · Kargo' ],
            [ 'Özel Yazılım', 'Eklenti · API · Entegrasyon' ],
            [ 'Optimizasyon / Destek', 'Performans · Güvenlik · Bakım' ],
        ] );
    $root['innerBlocks'] = $children;
    $root['innerContent'] = array_fill( 0, count( $children ), null );
    $next = serialize_block( $root );
    if ( is_wp_error( codela_sections_validate_meta( $next ) ) ) { return false; }
    if ( ! add_post_meta( $id, '_codela_agency_bento_copy_backup_v1', wp_slash( [
        'layout' => $old, 'date' => gmdate( 'c' ), 'version' => '1.2.28',
    ] ), true ) ) { return false; }
    update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $next ) );
    if ( get_post_meta( $id, CODELA_LAYOUT_META, true ) !== $next ) {
        update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $old ) );
        throw new RuntimeException( 'Bento metin geçişi doğrulanamadı; eski sayfa geri yüklendi.' );
    }
    return true;
}
add_action( 'init', static function(): void {
    if ( get_option( 'codela_agency_bento_copy_v1', false ) || ! is_admin()
        || ! current_user_can( 'manage_options' )
        || 'codela-storefront' !== get_template()
        || version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.384', '<' ) ) { return; }
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $id = is_array( $state ) && ! empty( $state['done'] )
        ? (int) ( $state['pages']['home'] ?? 0 ) : 0;
    if ( ! $id || 'page' !== get_option( 'show_on_front' )
        || $id !== (int) get_option( 'page_on_front' ) ) { return; }
    try {
        $result = codela_agency_demo_upgrade_bento_copy_v1();
        update_option( 'codela_agency_bento_copy_v1', $result ? 'upgraded' : 'preserved', false );
    } catch ( Throwable $e ) {
        error_log( '[Codela] Bento copy migration deferred: ' . get_class( $e ) );
    }
}, 127 );

/**
 * Adjust only the welcome's two pristine 1.2.17/1.2.18 copy fields, even if
 * the owner has customized Services or Process. Never reset other page data.
 * A byte-for-byte backup of the prior serialized editor layout is kept.
 */
function codela_agency_demo_upgrade_editorial_home(): bool {
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    if ( ! is_array( $state ) || empty( $state['done'] ) ) { return false; }
    $id = (int) ( $state['pages']['home'] ?? 0 );
    if ( ! $id || 'page' !== get_option( 'show_on_front' ) ||
        $id !== (int) get_option( 'page_on_front' ) ||
        get_post_meta( $id, '_codela_agency_demo_key', true ) !== 'codela-agency-starter:1:home' ) {
        return false;
    }
    $post = get_post( $id );
    if ( ! $post || 'page' !== $post->post_type || '' !== trim( (string) $post->post_content ) ) { return false; }
    $old = get_post_meta( $id, CODELA_LAYOUT_META, true );
    if ( ! is_string( $old ) || '' === $old ) { return false; }
    $roots = array_values( array_filter( parse_blocks( $old ), static fn( $block ) =>
        ! empty( $block['blockName'] ) || '' !== trim( (string) ( $block['innerHTML'] ?? '' ) ) ) );
    if ( 1 !== count( $roots ) || 'codela/page-layout' !== ( $roots[0]['blockName'] ?? '' ) ) { return false; }
    $root = $roots[0];
    $children = $root['innerBlocks'] ?? [];
    $hero = $children[0] ?? [];
    if ( 'codela/section-agency-scroll' !== ( $hero['blockName'] ?? '' ) ||
        'agency-starter-scroll' !== ( $hero['attrs']['data']['id'] ?? '' ) ) { return false; }
    $title = (string) ( $hero['attrs']['data']['title'] ?? '' );
    $lead = (string) ( $hero['attrs']['data']['description'] ?? '' );
    $pristine = [
        'Web siteleri. E-ticaret. Özel yazılım.' =>
            'İşinizi büyüten dijital deneyimleri tasarlıyor, geliştiriyor ve yayına alıyoruz.',
        'Tasarım, e-ticaret ve yazılım. Tek bir deneyimde.' =>
            'WordPress, WooCommerce ve özel yazılım çözümlerini aynı ekipte buluşturuyoruz.',
    ];
    if ( ! isset( $pristine[ $title ] ) || $pristine[ $title ] !== $lead ) { return false; }
    $children[0]['attrs']['data']['title'] = 'Markanıza özel web siteleri, e-ticaret ve yazılım.';
    $children[0]['attrs']['data']['description'] =
        'İşiniz için doğru dijital deneyimi tasarlıyor, geliştiriyor ve yayına alıyoruz.';
    $root['innerBlocks'] = $children;
    $root['innerContent'] = array_fill( 0, count( $children ), null );
    $next = serialize_block( $root );
    if ( is_wp_error( codela_sections_validate_meta( $next ) ) ) { return false; }
    $key = '_codela_agency_editorial_backup_v1';
    if ( ! add_post_meta( $id, $key, wp_slash( [
        'layout' => $old, 'date' => gmdate( 'c' ), 'version' => '1.2.18',
    ] ), true ) && ! metadata_exists( 'post', $id, $key ) ) { return false; }
    update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $next ) );
    if ( get_post_meta( $id, CODELA_LAYOUT_META, true ) !== $next ) {
        update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $old ) );
        throw new RuntimeException( 'Editoryal karşılama kaydedilemedi; önceki düzen geri yüklendi.' );
    }
    return true;
}

add_action( 'init', static function(): void {
    if ( get_option( 'codela_agency_editorial_home_v1', false ) ||
        'codela-storefront' !== get_template() ||
        version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.350', '<' ) ) {
        return;
    }
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $id = (int) ( is_array( $state ) ? ( $state['pages']['home'] ?? 0 ) : 0 );
    if ( ! $id || 'page' !== get_option( 'show_on_front' ) ||
        $id !== (int) get_option( 'page_on_front' ) ) { return; }
    try {
        $result = codela_agency_demo_upgrade_editorial_home();
        update_option( 'codela_agency_editorial_home_v1', $result ? 'upgraded' : 'preserved', false );
    } catch ( Throwable $error ) {
        error_log( '[Codela] Agency editorial upgrade deferred: ' . get_class( $error ) );
    }
}, 112 );


/**
 * The installed MONA homepage uses Studio + Bento (not agency-scroll and
 * agency-services). The old content migration intentionally did not touch
 * these section types. Upgrade only fields still equal to their published
 * untouched defaults; never overwrite a manually edited sibling field.
 */
function codela_agency_demo_upgrade_live_studio_bento_v1(): bool {
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $id = is_array( $state ) && ! empty( $state['done'] )
        ? (int) ( $state['pages']['home'] ?? 0 ) : 0;
    if ( ! $id || 'page' !== get_option( 'show_on_front' )
        || $id !== (int) get_option( 'page_on_front' )
        || 'codela-agency-starter:1:home' !== get_post_meta( $id, '_codela_agency_demo_key', true )
        || metadata_exists( 'post', $id, '_codela_agency_live_content_backup_v1' ) ) { return false; }
    $post = get_post( $id );
    if ( ! $post || 'page' !== $post->post_type || '' !== trim( (string) $post->post_content ) ) { return false; }
    $before = get_post_meta( $id, CODELA_LAYOUT_META, true );
    if ( ! is_string( $before ) || '' === $before ) { return false; }
    $roots = array_values( array_filter( parse_blocks( $before ), static fn( $b ) =>
        ! empty( $b['blockName'] ) || '' !== trim( (string) ( $b['innerHTML'] ?? '' ) ) ) );
    if ( 1 !== count( $roots ) || 'codela/page-layout' !== ( $roots[0]['blockName'] ?? '' ) ) { return false; }
    $root = $roots[0];
    $children = $root['innerBlocks'] ?? [];
    $changed = false;
    $replace = static function( array &$data, string $key, string $from, string $to ) use ( &$changed ): void {
        if ( ( $data[ $key ] ?? null ) === $from ) { $data[ $key ] = $to; $changed = true; }
    };
    foreach ( $children as &$section ) {
        $type = (string) ( $section['blockName'] ?? '' );
        // Do not create attrs/data on unrelated custom or core WordPress blocks.
        if ( ! is_array( $section['attrs']['data'] ?? null ) ) { continue; }
        $data = &$section['attrs']['data'];
        $sid = (string) ( $data['id'] ?? '' );
        if ( 'codela/section-agency-studio' === $type && 'agency-starter-studio' === $sid ) {
            $replace( $data, 'title', 'Markanız için dijitalin ötesinde.',
                'Markanıza özel web siteleri, e-ticaret ve yazılım.' );
            $replace( $data, 'description', 'Web tasarım, e-ticaret ve özel yazılım çözümleri.',
                'İşinizi anlatan, satışınızı destekleyen ve günlük işlerinizi kolaylaştıran dijital çözümler geliştiriyoruz.' );
        } elseif ( 'codela/section-agency-bento' === $type && 'agency-starter-bento' === $sid ) {
            $old = [ 'Kurumsal · Arayüz · Dönüşüm', 'Satış · Akış',
                'Ölçek · API', 'Hız · Güvenlik · Sürekli bakım' ];
            $previous = [ 'Kurumsal · UI/UX · WordPress', 'WooCommerce · POS · Kargo',
                'Eklenti · API · Entegrasyon', 'Performans · Güvenlik · Bakım' ];
            $new = [
                'Markanızı doğru anlatan, mobil uyumlu ve kolay yönetilen web siteleri.',
                'Ürün, ödeme ve kargo süreçleri bir arada çalışan online mağazalar.',
                'İşinize özel paneller, eklentiler ve sistem entegrasyonları.',
                'Web siteniz için hız iyileştirmeleri, güncellemeler ve teknik destek.',
            ];
            if ( is_array( $data['items'] ?? null ) ) {
                foreach ( $data['items'] as $index => &$row ) {
                    if ( ! is_array( $row ) || $index > 3 ) { continue; }
                    if ( in_array( (string) ( $row['body'] ?? '' ), [ $old[ $index ], $previous[ $index ] ], true ) ) {
                        $row['body'] = $new[ $index ]; $changed = true;
                    }
                    if ( 3 === $index ) {
                        $replace( $row, 'title', 'Optimizasyon / Destek', 'Bakım ve geliştirme' );
                    }
                }
                unset( $row );
            }
        } elseif ( 'codela/section-agency-process' === $type && 'agency-starter-process' === $sid ) {
            $replace( $data, 'description', 'Keşiften yayına kadar şeffaf ve ölçülebilir bir iş akışı.',
                'Keşiften yayına, hangi adımda ne yaptığımızı açıkça paylaşıyoruz.' );
            $old_titles = [ 'Analiz, UX ve Altyapı', 'Tasarım ve Geliştirme', 'Test, Yayın ve Destek' ];
            $new_titles = [ 'Keşif ve Planlama', 'Tasarım ve Geliştirme', 'Test, Yayın ve Destek' ];
            $old_bodies = [ 'Hedefleri, içerik mimarisini ve doğru teknolojiyi belirleriz.',
                'Özel arayüz, Elementor bileşenleri ve entegrasyonları geliştiririz.',
                'Performans, mobil ve güvenlik kontrolleri sonrasında yayına alırız.' ];
            $new_bodies = [
                'İhtiyaçlarınızı dinler; kapsamı, öncelikleri ve çalışma takvimini birlikte netleştiririz.',
                'Tasarımı onayınıza sunar, geliştirmeyi tamamlar ve ilerlemeyi sizinle paylaşırız.',
                'Mobil kullanım, hız ve temel işlevleri kontrol eder; projenizi yayına alırız.',
            ];
            if ( is_array( $data['items'] ?? null ) ) {
                foreach ( $data['items'] as $index => &$row ) {
                    if ( ! is_array( $row ) || $index > 2 ) { continue; }
                    $replace( $row, 'title', $old_titles[ $index ], $new_titles[ $index ] );
                    $replace( $row, 'body', $old_bodies[ $index ], $new_bodies[ $index ] );
                }
                unset( $row );
            }
        }
        unset( $data );
    }
    unset( $section );
    if ( ! $changed ) { return false; }
    $root['innerBlocks'] = $children;
    $root['innerContent'] = array_fill( 0, count( $children ), null );
    $next = serialize_block( $root );
    if ( is_wp_error( codela_sections_validate_meta( $next ) ) ) { return false; }
    if ( ! add_post_meta( $id, '_codela_agency_live_content_backup_v1', wp_slash( [
        'layout' => $before, 'date' => gmdate( 'c' ), 'version' => '1.2.29',
    ] ), true ) ) { return false; }
    update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $next ) );
    if ( get_post_meta( $id, CODELA_LAYOUT_META, true ) !== $next ) {
        update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $before ) );
        throw new RuntimeException( 'Studio/Bento içerik güncellemesi doğrulanamadı; eski düzen geri yüklendi.' );
    }
    return true;
}
add_action( 'init', static function(): void {
    if ( get_option( 'codela_agency_live_content_v1', false ) || ! is_admin()
        || ! current_user_can( 'manage_options' ) || 'codela-storefront' !== get_template()
        || version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.385', '<' ) ) { return; }
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $home = is_array( $state ) && ! empty( $state['done'] )
        ? (int) ( $state['pages']['home'] ?? 0 ) : 0;
    if ( ! $home || 'page' !== get_option( 'show_on_front' )
        || $home !== (int) get_option( 'page_on_front' ) ) { return; }
    try {
        $result = codela_agency_demo_upgrade_live_studio_bento_v1();
        update_option( 'codela_agency_live_content_v1', $result ? 'upgraded' : 'preserved', false );
    } catch ( Throwable $e ) {
        error_log( '[Codela] Agency live content migration deferred: ' . get_class( $e ) );
    }
}, 128 );

/**
 * Serialized fingerprint of the untouched 1.2.17 three-section Agency starter.
 * Construct from real editor section data, not a guessed title/URL. Used solely
 * to migrate the exact unedited Codela-owned page once.
 */
function codela_agency_demo_previous_home_layout(): string {
    $roots = parse_blocks( codela_agency_demo_layout( 'home' ) );
    $blocks = $roots[0]['innerBlocks'] ?? [];
    if ( 3 !== count( $blocks ) ) { throw new RuntimeException( 'Ajans başlangıç bölümleri değişmiş.' ); }
    $blocks[0] = codela_agency_demo_section( 'agency-scroll', 'agency-starter-scroll',
        'Tasarım, e-ticaret ve yazılım. Tek bir deneyimde.',
        'WordPress, WooCommerce ve özel yazılım çözümlerini aynı ekipte buluşturuyoruz.',
        [ [ 'Web Tasarımı', 'Özgün WordPress deneyimleri' ],
          [ 'E-Ticaret', 'WooCommerce & ödeme' ],
          [ 'Özel Yazılım', 'Eklentiler & API' ] ] );
    $blocks[1] = codela_agency_demo_section( 'agency-services', 'agency-starter-services',
        'WordPress üzerine her türlü çözüm.',
        'İhtiyaca uygun tasarım, e-ticaret ve özel geliştirme hizmetleri.',
        [ [ 'Kurumsal Web & Redesign', 'Markanıza özel, mobil öncelikli WordPress arayüzleri.' ],
          [ 'Elementor & Özel Widget', 'Figma tasarımını hassas ve kolay yönetilebilir bileşenlere dönüştürürüz.' ],
          [ 'WooCommerce & E-Ticaret', 'Ödeme, kargo ve dönüşüm akışlarıyla eksiksiz mağazalar.' ],
          [ 'Özel Eklenti & API', 'ERP/CRM entegrasyonları ve işinize özel WordPress çözümleri.' ] ] );
    return serialize_block( codela_sections_root_block( $blocks ) );
}

/**
 * Convert only the untouched 1.2.17 Codela-owned agency starter. Edited
 * headings, moved blocks, foreign pages and shops are never overwritten.
 * Store an exact backup before writing the new editor-owned text.
 */
function codela_agency_demo_upgrade_minimal_home(): bool {
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    if ( ! is_array( $state ) || empty( $state['done'] ) ) { return false; }
    $id = (int) ( $state['pages']['home'] ?? 0 );
    if ( ! $id || 'page' !== get_option( 'show_on_front' )
        || $id !== (int) get_option( 'page_on_front' )
        || get_post_meta( $id, '_codela_agency_demo_key', true ) !== 'codela-agency-starter:1:home' ) {
        return false;
    }
    $post = get_post( $id );
    if ( ! $post || 'page' !== $post->post_type || '' !== trim( (string) $post->post_content ) ) { return false; }
    $old = get_post_meta( $id, CODELA_LAYOUT_META, true );
    if ( ! is_string( $old ) || $old !== codela_agency_demo_previous_home_layout() ) { return false; }
    $next = codela_agency_demo_layout( 'home' );
    if ( is_wp_error( codela_sections_validate_meta( $next ) ) ) { return false; }
    $key = '_codela_agency_minimal_backup_v1';
    if ( ! add_post_meta( $id, $key, wp_slash( [
        'layout' => $old, 'date' => gmdate( 'c' ), 'version' => '1.2.17',
    ] ), true ) && ! metadata_exists( 'post', $id, $key ) ) { return false; }
    update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $next ) );
    if ( get_post_meta( $id, CODELA_LAYOUT_META, true ) !== $next ) {
        update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $old ) );
        throw new RuntimeException( 'Minimal karşılama kaydedilemedi; önceki düzen geri yüklendi.' );
    }
    return true;
}

add_action( 'init', static function(): void {
    if ( get_option( 'codela_agency_minimal_home_v1', false ) ||
        'codela-storefront' !== get_template() ||
        version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.349', '<' ) ) {
        return;
    }
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $id = (int) ( is_array( $state ) ? ( $state['pages']['home'] ?? 0 ) : 0 );
    if ( ! $id || 'page' !== get_option( 'show_on_front' ) ||
        $id !== (int) get_option( 'page_on_front' ) ) { return; }
    try {
        $result = codela_agency_demo_upgrade_minimal_home();
        update_option( 'codela_agency_minimal_home_v1', $result ? 'upgraded' : 'preserved', false );
    } catch ( Throwable $e ) {
        error_log( '[Codela] Minimal Agency upgrade deferred: ' . get_class( $e ) );
    }
}, 111 );

/**
 * Exact fingerprint of the untouched 1.2.16 Agency homepage starter.
 * Only this original three-section layout is eligible for automatic conversion.
 */
function codela_agency_demo_legacy_home_layout(): string {
    $roots = parse_blocks( codela_agency_demo_previous_home_layout() );
    $blocks = $roots[0]['innerBlocks'] ?? [];
    if ( count( $blocks ) !== 3 ) { throw new RuntimeException( 'Ajans başlangıç bölümleri değişmiş.' ); }
    $blocks[0] = codela_agency_demo_section( 'agency-cards', 'agency-starter-cards',
        'WordPress’te sınırları kaldıran dijital ajans.',
        'Kurumsal web siteleri, WooCommerce mağazaları ve özel yazılım çözümleri.',
        [ [ 'Web Tasarımı', 'Özgün, hızlı ve mobil öncelikli web siteleri.' ],
          [ 'E-Ticaret', 'WooCommerce ile güçlü mağazalar ve kusursuz alışveriş deneyimi.' ],
          [ 'Özel Yazılım', 'WordPress eklentileri, entegrasyonlar ve API çözümleri.' ] ] );
    return serialize_block( codela_sections_root_block( $blocks ) );
}

/**
 * One-time transition for the UNMODIFIED Codela-owned homepage starter.
 * Never rewrite custom layouts, other websites' imported pages, the menu,
 * commerce pages, or any of the following services/process sections.
 * The prior layout is saved once for manual restoration if requested.
 */
function codela_agency_demo_upgrade_pristine_home(): bool {
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    if ( ! is_array( $state ) || empty( $state['done'] ) ) { return false; }
    $id = (int) ( $state['pages']['home'] ?? 0 );
    if ( ! $id || 'page' !== get_option( 'show_on_front' ) ||
        $id !== (int) get_option( 'page_on_front' ) ||
        get_post_meta( $id, '_codela_agency_demo_key', true ) !== 'codela-agency-starter:1:home' ) {
        return false;
    }
    $post = get_post( $id );
    if ( ! $post || 'page' !== $post->post_type || '' !== trim( (string) $post->post_content ) ) {
        return false;
    }
    $old = get_post_meta( $id, CODELA_LAYOUT_META, true );
    if ( ! is_string( $old ) || $old !== codela_agency_demo_legacy_home_layout() ) { return false; }
    $next = codela_agency_demo_layout( 'home' );
    if ( is_wp_error( codela_sections_validate_meta( $next ) ) ) { return false; }
    // Store one recovery copy before touching the section meta.
    $key = '_codela_agency_hero_backup_v1';
    if ( ! add_post_meta( $id, $key, wp_slash( [
        'layout' => $old, 'date' => gmdate( 'c' ), 'version' => '1.2.16',
    ] ), true ) && ! metadata_exists( 'post', $id, $key ) ) {
        return false;
    }
    update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $next ) );
    if ( get_post_meta( $id, CODELA_LAYOUT_META, true ) !== $next ) {
        update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $old ) );
        throw new RuntimeException( 'Ajans karşılaması kaydedilemedi; önceki düzen geri yüklendi.' );
    }
    return true;
}

add_action( 'init', static function(): void {
    if ( get_option( 'codela_agency_scroll_default_v1', false ) ||
        'codela-storefront' !== get_template() ||
        version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.343', '<' ) ) {
        return;
    }
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $id = (int) ( is_array( $state ) ? ( $state['pages']['home'] ?? 0 ) : 0 );
    // Never even inspect content when another template/homepage is selected.
    if ( ! $id || 'page' !== get_option( 'show_on_front' ) ||
        $id !== (int) get_option( 'page_on_front' ) ) { return; }
    try {
        $result = codela_agency_demo_upgrade_pristine_home();
        update_option( 'codela_agency_scroll_default_v1', $result ? 'upgraded' : 'preserved', false );
    } catch ( Throwable $error ) {
        error_log( '[Codela] Agency hero upgrade deferred: ' . get_class( $error ) );
    }
}, 110 );


/**
 * FTP rollout note: this guarded migration activates only after the compatible
 * Storefront 0.1.356 theme is installed; all unrelated layouts remain intact.
 * MONA Studio phase 1: change only the verified, unedited welcome on an
 * installed Codela-owned agency homepage. Never reset sibling blocks,
 * shop pages, native content, menu assignments, or personally edited copy.
 */
function codela_agency_demo_upgrade_studio_home(): bool {
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    if ( ! is_array( $state ) || empty( $state['done'] ) ) { return false; }
    $id = (int) ( $state['pages']['home'] ?? 0 );
    if ( ! $id || 'page' !== get_option( 'show_on_front' ) ||
        $id !== (int) get_option( 'page_on_front' ) ||
        'codela-agency-starter:1:home' !== get_post_meta( $id, '_codela_agency_demo_key', true ) ) {
        return false;
    }
    $post = get_post( $id );
    if ( ! $post || 'page' !== $post->post_type ||
        '' !== trim( (string) $post->post_content ) ) { return false; }
    $old = get_post_meta( $id, CODELA_LAYOUT_META, true );
    if ( ! is_string( $old ) || '' === $old ||
        is_wp_error( codela_sections_validate_meta( $old ) ) ) { return false; }
    $roots = array_values( array_filter( parse_blocks( $old ), static fn( $root ) =>
        ! empty( $root['blockName'] ) || '' !== trim( (string) ( $root['innerHTML'] ?? '' ) ) ) );
    if ( 1 !== count( $roots ) || 'codela/page-layout' !== ( $roots[0]['blockName'] ?? '' ) ) { return false; }
    $root = $roots[0];
    $children = $root['innerBlocks'] ?? [];
    $hero = $children[0] ?? [];
    if ( 'codela/section-agency-scroll' !== ( $hero['blockName'] ?? '' ) ||
        'agency-starter-scroll' !== ( $hero['attrs']['data']['id'] ?? '' ) ) { return false; }
    $title = (string) ( $hero['attrs']['data']['title'] ?? '' );
    $lead = (string) ( $hero['attrs']['data']['description'] ?? '' );
    $pristine = [
        'Markanıza özel web siteleri, e-ticaret ve yazılım.' =>
          'İşiniz için doğru dijital deneyimi tasarlıyor, geliştiriyor ve yayına alıyoruz.',
        'Tasarım, e-ticaret ve yazılım. Tek bir deneyimde.' =>
          'WordPress, WooCommerce ve özel yazılım çözümlerini aynı ekipte buluşturuyoruz.',
        'Web siteleri. E-ticaret. Özel yazılım.' =>
          'İşinizi büyüten dijital deneyimleri tasarlıyor, geliştiriyor ve yayına alıyoruz.',
    ];
    if ( ! isset( $pristine[ $title ] ) || $pristine[ $title ] !== $lead ) { return false; }
    $children[0] = codela_agency_demo_section( 'agency-studio', 'agency-starter-studio',
        'Markanız için dijitalin ötesinde.',
        'Web tasarım, e-ticaret ve özel yazılım çözümleri.' );
    $root['innerBlocks'] = $children;
    $root['innerContent'] = array_fill( 0, count( $children ), null );
    $next = serialize_block( $root );
    if ( is_wp_error( codela_sections_validate_meta( $next ) ) ) { return false; }
    $backup_key = '_codela_agency_studio_backup_v1';
    $existing = get_post_meta( $id, $backup_key, true );
    if ( $existing && ( ! is_array( $existing ) || ( $existing['layout'] ?? '' ) !== $old ) ) {
        return false;
    }
    if ( ! $existing && ! add_post_meta( $id, $backup_key, wp_slash( [
        'layout' => $old, 'date' => gmdate( 'c' ), 'source' => 'agency-starter-scroll',
    ] ), true ) ) { return false; }
    update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $next ) );
    if ( get_post_meta( $id, CODELA_LAYOUT_META, true ) !== $next ) {
        update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $old ) );
        throw new RuntimeException( 'Studio karşılama kaydedilemedi; önceki düzen geri yüklendi.' );
    }
    return true;
}
add_action( 'init', static function(): void {
    if ( get_option( 'codela_agency_studio_home_v1', false ) ||
        'codela-storefront' !== get_template() ||
        version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.356', '<' ) ) {
        return;
    }
    // Do not mark another template's homepage as "preserved" before the
    // owner actually activates the installed Agency home later on.
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $owned_home = is_array( $state ) && ! empty( $state['done'] )
        ? (int) ( $state['pages']['home'] ?? 0 ) : 0;
    if ( ! $owned_home || 'page' !== get_option( 'show_on_front' ) ||
        $owned_home !== (int) get_option( 'page_on_front' ) ) { return; }
    try {
        $result = codela_agency_demo_upgrade_studio_home();
        update_option( 'codela_agency_studio_home_v1', $result ? 'upgraded' : 'preserved', false );
    } catch ( Throwable $error ) {
        error_log( '[Codela] Studio migration deferred: ' . get_class( $error ) );
    }
}, 113 );


/**
 * Deployment note: guarded Bento migration requires Storefront 0.1.357;
 *
 * MONA phase 2: convert ONLY the pristine Codela-owned Agency services block.
 *
 * - Unchanged home page ID / ownership guard from the existing demo installer
 * - Service is the expected second block with the expected stable starter ID
 * - Every editor-owned field and nested service row matches the stored starter
 * - A byte-for-byte previous layout is backed up before any data is written
 * - Customised sibling sections and all other WordPress pages are untouched
 */
function codela_agency_demo_upgrade_bento_home(): bool {
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    if ( ! is_array( $state ) || empty( $state['done'] ) ) { return false; }
    $id = (int) ( $state['pages']['home'] ?? 0 );
    if ( ! $id || 'page' !== get_option( 'show_on_front' ) ||
        $id !== (int) get_option( 'page_on_front' ) ||
        'codela-agency-starter:1:home' !== get_post_meta( $id, '_codela_agency_demo_key', true ) ) {
        return false;
    }
    $post = get_post( $id );
    if ( ! $post || 'page' !== $post->post_type ||
        '' !== trim( (string) $post->post_content ) ) { return false; }
    $old = get_post_meta( $id, CODELA_LAYOUT_META, true );
    if ( ! is_string( $old ) || '' === $old ||
        is_wp_error( codela_sections_validate_meta( $old ) ) ) { return false; }
    $roots = array_values( array_filter( parse_blocks( $old ), static fn( $root ) =>
        ! empty( $root['blockName'] ) || '' !== trim( (string) ( $root['innerHTML'] ?? '' ) ) ) );
    if ( 1 !== count( $roots ) || 'codela/page-layout' !== ( $roots[0]['blockName'] ?? '' ) ) {
        return false;
    }
    $root = $roots[0];
    $children = $root['innerBlocks'] ?? [];
    $section = $children[1] ?? [];
    if ( 'codela/section-agency-services' !== ( $section['blockName'] ?? '' ) ) {
        return false;
    }
    $saved = $section['attrs']['data'] ?? [];
    if ( ! is_array( $saved ) || 'agency-starter-services' !== ( $saved['id'] ?? '' ) ) {
        return false;
    }
    // Match all author-editable fields, not only the block ID. Do not overwrite
    // services a user has renamed or reworded since importing the demo.
    $baseline_root = parse_blocks( codela_agency_demo_layout( 'home' ) )[0] ?? [];
    $base = $baseline_root['innerBlocks'][1]['attrs']['data'] ?? [];
    $compare_keys = [ 'enabled', 'variant', 'title', 'description', 'items' ];
    foreach ( $compare_keys as $key ) {
        if ( ( $saved[ $key ] ?? null ) !== ( $base[ $key ] ?? null ) ) { return false; }
    }
    $children[1] = codela_agency_demo_section(
        'agency-bento', 'agency-starter-bento', 'Uzmanlık Alanları', '',
        [
            [ 'Web Tasarım', 'Kurumsal · UI/UX · WordPress' ],
            [ 'E-Ticaret', 'WooCommerce · POS · Kargo' ],
            [ 'Özel Yazılım', 'Eklenti · API · Entegrasyon' ],
            [ 'Optimizasyon / Destek', 'Performans · Güvenlik · Bakım' ],
        ]
    );
    $root['innerBlocks'] = $children;
    $root['innerContent'] = array_fill( 0, count( $children ), null );
    $next = serialize_block( $root );
    if ( is_wp_error( codela_sections_validate_meta( $next ) ) ) { return false; }

    $backup_key = '_codela_agency_bento_backup_v1';
    // Refuse to overwrite a backup made by another attempt or an old release.
    if ( metadata_exists( 'post', $id, $backup_key ) ) { return false; }
    if ( ! add_post_meta( $id, $backup_key, wp_slash( [
        'layout' => $old, 'date' => gmdate( 'c' ), 'source' => 'agency-starter-services',
    ] ), true ) ) { return false; }
    update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $next ) );
    if ( get_post_meta( $id, CODELA_LAYOUT_META, true ) !== $next ) {
        update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $old ) );
        throw new RuntimeException( 'Bento hizmetler kaydedilemedi; eski sayfa düzeni geri yüklendi.' );
    }
    return true;
}
add_action( 'init', static function(): void {
    if ( get_option( 'codela_agency_bento_home_v1', false ) ||
        'codela-storefront' !== get_template() ||
        version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.357', '<' ) ) {
        return;
    }
    // Another template may be selected today. Do not lock the one-time migration
    // to "preserved" until the owner's Agency homepage is actually front-page.
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $id = is_array( $state ) && ! empty( $state['done'] )
        ? (int) ( $state['pages']['home'] ?? 0 ) : 0;
    if ( ! $id || 'page' !== get_option( 'show_on_front' ) ||
        $id !== (int) get_option( 'page_on_front' ) ) { return; }
    try {
        $result = codela_agency_demo_upgrade_bento_home();
        update_option( 'codela_agency_bento_home_v1', $result ? 'upgraded' : 'preserved', false );
    } catch ( Throwable $error ) {
        error_log( '[Codela] Agency Bento upgrade deferred: ' . get_class( $error ) );
    }
}, 114 );


/**
 * Source-of-truth copy from Codela's approved MONA service-detail prototype.
 * The created WordPress pages own the editor data from that point onwards.
 */
function codela_agency_demo_detail_definitions(): array {
    return [
        'web-tasarimi' => [
            'title' => 'Web Tasarım', 'variant' => 'web',
            'description' => 'Markanızın duruşunu ilk saniyede hissettiren, mobil öncelikli ve dönüşüm odaklı modern web arayüzleri tasarlıyoruz.',
            'scope' => [ 'UI / UX Tasarım', 'Kurumsal Web', 'Landing Page', 'Tasarım Sistemi' ],
        ],
        'e-ticaret' => [
            'title' => 'E-Ticaret', 'variant' => 'commerce',
            'description' => 'Hızlı ürün keşfi, pürüzsüz sepet akışı ve güvenli ödeme entegrasyonlarıyla satışa odaklanan mağazalar kuruyoruz.',
            'scope' => [ 'Özel Mağaza', 'Sepet & Ödeme', 'Mobil Alışveriş', 'Dönüşüm Kurgusu' ],
        ],
        'ozel-yazilim' => [
            'title' => 'Özel Yazılım', 'variant' => 'software',
            'description' => 'İş süreçlerinize tam oturan yönetim panelleri, API bağlantıları ve ölçeklenebilir web uygulamaları geliştiriyoruz.',
            'scope' => [ 'Web Uygulamaları', 'Yönetim Panelleri', 'API & ERP', 'Özel Altyapı' ],
        ],
        'gelistirme-destek' => [
            'title' => 'Optimizasyon / Destek', 'variant' => 'support',
            'description' => 'Yayındaki sitenizin hızını, teknik SEO performansını ve güvenliğini sürekli izleyerek sorunsuz çalışmasını sağlıyoruz.',
            'scope' => [ 'Core Web Vitals', 'Teknik SEO', 'Güvenlik', 'Sürekli Bakım' ],
        ],
    ];
}

/** Create actual child pages only beneath a verified, installed Agency Services page. */
function codela_agency_demo_install_service_details(): array {
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    if ( ! is_array( $state ) || empty( $state['done'] ) ) { return []; }
    $home = (int) ( $state['pages']['home'] ?? 0 );
    $parent_id = (int) ( $state['pages']['hizmetler'] ?? 0 );
    if ( ! $home || 'page' !== get_option( 'show_on_front' )
        || $home !== (int) get_option( 'page_on_front' ) || ! $parent_id ) { return []; }
    $parent = get_post( $parent_id );
    if ( ! $parent || 'page' !== $parent->post_type || 'publish' !== $parent->post_status
        || post_password_required( $parent )
        || 'codela-agency-starter:1:hizmetler' !== get_post_meta( $parent_id, '_codela_agency_demo_key', true ) ) {
        return [];
    }
    $pages = [];
    foreach ( codela_agency_demo_detail_definitions() as $slug => $definition ) {
        $marker = 'codela-agency-detail:1:' . $slug;
        $ids = get_posts( [
            'post_type' => 'page', 'post_status' => 'any',
            'meta_key' => '_codela_agency_service_detail_key', 'meta_value' => $marker,
            'fields' => 'ids', 'numberposts' => 2, 'suppress_filters' => true,
        ] );
        if ( count( $ids ) > 1 ) { throw new RuntimeException( 'Birden fazla hizmet detay sayfası: ' . $slug ); }
        if ( $ids ) {
            $existing = get_post( (int) $ids[0] );
            // Never reactivate, adopt, rename, overwrite or move a user-edited page.
            if ( ! $existing || 'page' !== $existing->post_type
                || 'publish' !== $existing->post_status || (int) $existing->post_parent !== $parent_id ) {
                throw new RuntimeException( 'Mevcut hizmet detay sayfası korunuyor: ' . $slug );
            }
            $pages[ $slug ] = (int) $existing->ID;
            continue;
        }
        $rows = array_map( static fn( string $label ) => [ $label, '' ], $definition['scope'] );
        $section = codela_agency_demo_section( 'agency-detail',
            'agency-detail-' . $slug, $definition['title'], $definition['description'],
            $rows, [ 'variant' => $definition['variant'] ] );
        $serialized = serialize_block( codela_sections_root_block( [ $section ] ) );
        if ( is_wp_error( codela_sections_validate_meta( $serialized ) ) ) {
            throw new RuntimeException( 'Hizmet detay içeriği doğrulanamadı: ' . $slug );
        }
        // WordPress will suffix the slug if a personally owned child already
        // exists. The theme resolves the actual owned ID, never assumes the slug.
        $id = wp_insert_post( [
            'post_type' => 'page', 'post_status' => 'publish',
            'post_parent' => $parent_id,
            'post_name' => $slug, 'post_title' => $definition['title'],
            'post_content' => '',
            'meta_input' => [
                '_codela_agency_service_detail_key' => $marker,
                CODELA_LAYOUT_META => wp_slash( $serialized ),
            ],
        ], true );
        if ( is_wp_error( $id ) || ! $id ) {
            throw new RuntimeException( 'Hizmet detay sayfası oluşturulamadı: ' . $slug );
        }
        $stored = get_post_meta( (int) $id, CODELA_LAYOUT_META, true );
        if ( $stored !== $serialized || is_wp_error( codela_sections_validate_meta( $stored ) ) ) {
            throw new RuntimeException( 'Yeni hizmet detay sayfası doğrulanamadı: ' . $slug );
        }
        $pages[ $slug ] = (int) $id;
    }
    return $pages;
}
/**
 * Theme-first rollout: never introduce unsupported editor blocks while the old
 * theme is installed. On a partial deployment, retries only missing pages.
 */
add_action( 'init', static function(): void {
    if ( get_option( 'codela_agency_service_details_v1', false )
        || 'codela-storefront' !== get_template()
        || version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.358', '<' ) ) {
        return;
    }
    $lock_key = 'codela_agency_detail_install_lock_v1';
    $locked = (int) get_option( $lock_key, 0 );
    if ( $locked && time() - $locked < 300 ) { return; }
    if ( $locked ) { delete_option( $lock_key ); }
    if ( ! add_option( $lock_key, time(), '', false ) ) { return; }
    try {
        $pages = codela_agency_demo_install_service_details();
        if ( count( $pages ) === 4 ) {
            update_option( 'codela_agency_service_details_v1', $pages, false );
        }
    } catch ( Throwable $error ) {
        error_log( '[Codela] Service detail pages deferred: ' . get_class( $error ) );
    } finally {
        delete_option( $lock_key );
    }
}, 116 );


/**
 * Deployment note: activate only with Storefront >=0.1.359 and verified agency ownership.
 * MONA phase 4: migrate ONLY the unchanged, owned Agency contact pattern.
 *
 * The source is a WordPress pattern without user edits; a full backup is
 * retained before replacing it with a native editable Codela Contact Bento
 * section. The existing admin-post handler/nonce remains unchanged.
 */
function codela_agency_demo_upgrade_contact_bento(): bool {
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    if ( ! is_array( $state ) || empty( $state['done'] ) ) { return false; }
    $home_id = (int) ( $state['pages']['home'] ?? 0 );
    $id = (int) ( $state['pages']['iletisim'] ?? 0 );
    if ( ! $home_id || ! $id || 'page' !== get_option( 'show_on_front' )
        || $home_id !== (int) get_option( 'page_on_front' ) ) { return false; }
    $post = get_post( $id );
    if ( ! $post || 'page' !== $post->post_type || 'publish' !== $post->post_status
        || 'codela-agency-starter:1:iletisim' !==
            get_post_meta( $id, '_codela_agency_demo_key', true ) ) { return false; }
    // Do not adopt user-created pages or change even a one-line custom edit.
    $content = (string) $post->post_content;
    $pattern = '<!-- wp:pattern {"slug":"codela-storefront/agency-contact"} /-->';
    if ( trim( $content ) !== $pattern ) { return false; }
    $old_layout = get_post_meta( $id, CODELA_LAYOUT_META, true );
    if ( ! is_string( $old_layout ) || '' !== $old_layout ) { return false; }

    $block = codela_agency_demo_section(
        'agency-contact-bento', 'agency-starter-contact-bento',
        'Birlikte başlayalım.', 'İhtiyacını paylaş, birlikte netleştirelim.',
        [], [ 'variant' => 'bento',
              // No fabricated telephone, availability or public email.
              'public_email' => '', 'whatsapp_phone' => '',
              'studio_name' => 'Codela · Dijital stüdyo', 'studio_hours' => '' ]
    );
    $next = serialize_block( codela_sections_root_block( [ $block ] ) );
    if ( is_wp_error( codela_sections_validate_meta( $next ) ) ) {
        throw new RuntimeException( 'İletişim Bento verisi geçersiz.' );
    }

    $backup_key = '_codela_agency_contact_bento_backup_v1';
    if ( metadata_exists( 'post', $id, $backup_key ) ) { return false; }
    $backup = [ 'content' => $content, 'layout' => $old_layout, 'date' => gmdate( 'c' ) ];
    if ( ! add_post_meta( $id, $backup_key, wp_slash( $backup ), true ) ) {
        throw new RuntimeException( 'Eski İletişim sayfası yedeklenemedi.' );
    }
    update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $next ) );
    $updated = wp_update_post( [ 'ID' => $id, 'post_content' => '' ], true );
    if ( is_wp_error( $updated ) || (int) $updated !== $id
        || '' !== (string) get_post_field( 'post_content', $id )
        || $next !== get_post_meta( $id, CODELA_LAYOUT_META, true ) ) {
        // The original content is never lost on an interrupted or failed save.
        wp_update_post( [ 'ID' => $id, 'post_content' => $content ], true );
        if ( '' === $old_layout ) { delete_post_meta( $id, CODELA_LAYOUT_META ); }
        else { update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $old_layout ) ); }
        throw new RuntimeException( 'İletişim sayfası doğrulanamadı; eski içerik korundu.' );
    }
    return true;
}
add_action( 'init', static function(): void {
    if ( get_option( 'codela_agency_contact_bento_v1', false )
        || 'codela-storefront' !== get_template()
        || version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.359', '<' ) ) {
        return;
    }
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $home_id = is_array( $state ) && ! empty( $state['done'] )
        ? (int) ( $state['pages']['home'] ?? 0 ) : 0;
    if ( ! $home_id || 'page' !== get_option( 'show_on_front' )
        || $home_id !== (int) get_option( 'page_on_front' ) ) { return; }
    try {
        $result = codela_agency_demo_upgrade_contact_bento();
        update_option( 'codela_agency_contact_bento_v1',
            $result ? 'upgraded' : 'preserved', false );
    } catch ( Throwable $error ) {
        error_log( '[Codela] Contact Bento upgrade deferred: ' . get_class( $error ) );
    }
}, 117 );



/**
 * FTP sync marker for the verified 1.2.24 Project Start rollout.
 * Phase 5: create ONE real, independently editable Project Start page.
 * Never adopt an existing project slug, reset a user's content or overwrite
 * an already-created owned page. The WordPress permalink is resolved by ID.
 */
function codela_agency_demo_install_project_page(): int {
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $home = is_array( $state ) && ! empty( $state['done'] )
        ? (int) ( $state['pages']['home'] ?? 0 ) : 0;
    if ( ! $home || 'page' !== get_option( 'show_on_front' )
        || $home !== (int) get_option( 'page_on_front' )
        || 'codela-agency-starter:1:home' !== get_post_meta( $home, '_codela_agency_demo_key', true ) ) {
        return 0;
    }
    $marker = 'codela-agency-project:1';
    $existing = get_posts( [
        'post_type' => 'page', 'post_status' => 'any',
        'meta_key' => '_codela_agency_project_key', 'meta_value' => $marker,
        'fields' => 'ids', 'numberposts' => 2, 'suppress_filters' => true,
    ] );
    if ( count( $existing ) > 1 ) { throw new RuntimeException( 'Birden fazla Proje Başlat sayfası bulundu.' ); }
    if ( $existing ) {
        $page = get_post( (int) $existing[0] );
        // A privately edited, trashed, or moved page remains user-owned content;
        // do not revive it or create a duplicate.
        if ( ! $page || 'publish' !== $page->post_status || 'page' !== $page->post_type ) {
            return 0;
        }
        return (int) $page->ID;
    }
    $section = codela_agency_demo_section( 'agency-project', 'agency-project-start',
        'Neye odaklanıyoruz?', '', [], [ 'variant' => 'flow' ] );
    $layout = serialize_block( codela_sections_root_block( [ $section ] ) );
    if ( is_wp_error( codela_sections_validate_meta( $layout ) ) ) {
        throw new RuntimeException( 'Proje Başlat sayfa verisi doğrulanamadı.' );
    }
    // WordPress resolves collisions by suffixing post_name; do not re-use or
    // update an existing visitor-owned /proje-baslat/ page.
    $id = wp_insert_post( [
        'post_type' => 'page',
        'post_status' => 'publish',
        'post_name' => 'proje-baslat',
        'post_title' => 'Proje Başlat',
        'post_content' => '',
        'meta_input' => [
            '_codela_agency_project_key' => $marker,
            CODELA_LAYOUT_META => wp_slash( $layout ),
        ],
    ], true );
    if ( is_wp_error( $id ) || ! $id ) { throw new RuntimeException( 'Proje Başlat sayfası oluşturulamadı.' ); }
    if ( $layout !== get_post_meta( (int) $id, CODELA_LAYOUT_META, true ) ) {
        throw new RuntimeException( 'Proje Başlat sayfa içeriği doğrulanamadı.' );
    }
    return (int) $id;
}
add_action( 'init', static function(): void {
    if ( get_option( 'codela_agency_project_install_v1', false )
        || 'codela-storefront' !== get_template()
        || version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.360', '<' ) ) {
        return;
    }
    $lock = 'codela_agency_project_install_lock_v1';
    $previous = (int) get_option( $lock, 0 );
    if ( $previous && time() - $previous < 300 ) { return; }
    if ( $previous ) { delete_option( $lock ); }
    if ( ! add_option( $lock, time(), '', false ) ) { return; }
    try {
        $id = codela_agency_demo_install_project_page();
        if ( $id ) { update_option( 'codela_agency_project_install_v1', $id, false ); }
    } catch ( Throwable $error ) {
        error_log( '[Codela] Project Start page installation deferred: ' . get_class( $error ) );
    } finally {
        delete_option( $lock );
    }
}, 118 );

function codela_agency_demo_page( string $key, bool $staged = false ): int {
    $pages = [ 'home' => [ 'Ajans Ana Sayfa', 'codela-ajans-anasayfa' ],
        'hizmetler' => [ 'Hizmetler', 'hizmetler' ],
        'hakkimizda' => [ 'Hakkımızda', 'hakkimizda' ],
        'iletisim' => [ 'İletişim', 'iletisim' ] ];
    if ( ! isset( $pages[ $key ] ) ) { throw new InvalidArgumentException( 'Geçersiz ajans sayfası.' ); }
    $marker = 'codela-agency-starter:1:' . $key;
    $ids = get_posts( [ 'post_type' => 'page', 'post_status' => 'any', 'meta_key' => '_codela_agency_demo_key',
        'meta_value' => $marker, 'fields' => 'ids', 'numberposts' => 2, 'suppress_filters' => true ] );
    if ( count( $ids ) > 1 ) { throw new RuntimeException( 'Birden fazla ajans demo sayfası bulundu.' ); }
    if ( $ids ) {
        $post = get_post( (int) $ids[0] );
        if ( $post && 'trash' !== $post->post_status ) { return (int) $post->ID; }
    }
    // Never adopt a user's existing Services/About/Contact page as a demo.
    // Historical adopted IDs remain in an installed state's pages array.
    // A fresh installation creates a uniquely owned page instead.
    if ( 'home' !== $key && get_page_by_path( $pages[ $key ][1] ) ) {
        $pages[ $key ][1] = 'codela-ajans-' . $pages[ $key ][1];
    }
    // New inner pages use the theme's full design patterns. Their native
    // blocks are editable; the Codela meta editor can add further sections.
    // Existing pages and earlier demo-owned layouts are never overwritten.
    $pattern_slugs = [ 'hizmetler' => 'agency-services', 'hakkimizda' => 'agency-about', 'iletisim' => 'agency-contact' ];
    $content = isset( $pattern_slugs[ $key ] )
        ? '<!-- wp:pattern {"slug":"codela-storefront/' . $pattern_slugs[ $key ] . '"} /-->'
        : '';
    $meta = [ '_codela_agency_demo_key' => $marker ];
    if ( in_array( $key, [ 'home', 'hakkimizda' ], true ) ) {
        // The About page is one editable Codela section, not a fixed pattern.
        $meta[ CODELA_LAYOUT_META ] = wp_slash( codela_agency_demo_layout( $key ) );
        if ( 'hakkimizda' === $key ) { $content = ''; }
    }
    $data = [ 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $pages[ $key ][1],
        'post_title' => $pages[ $key ][0], 'post_content' => $content,
        'meta_input' => $meta ];
    if ( $staged ) {
        $data['post_status'] = 'draft';
        $data['post_name'] = wp_unique_post_slug( $data['post_name'], 0, 'publish', 'page', 0 );
        $data['meta_input']['_codela_preset_suspended'] = 'agency';
    }
    $created = wp_insert_post( $data, true );
    if ( is_wp_error( $created ) || ! $created ) { throw new RuntimeException( 'Ajans sayfası oluşturulamadı: ' . $key ); }
    return (int) $created;
}
function codela_agency_demo_menu( array $pages ): int {
    $menu = wp_get_nav_menu_object( 'Codela Demo — Ajans' );
    $id = $menu ? (int) $menu->term_id : wp_create_nav_menu( 'Codela Demo — Ajans' );
    if ( is_wp_error( $id ) || ! $id ) { throw new RuntimeException( 'Ajans menüsü oluşturulamadı.' ); }
    $id = (int) $id;
    $existing = wp_get_nav_menu_items( $id, [ 'post_status' => 'any' ] );
    $labels = [ 'home' => 'Ana Sayfa', 'hizmetler' => 'Hizmetler', 'hakkimizda' => 'Hakkımızda', 'iletisim' => 'İletişim' ];
    foreach ( array_keys( $labels ) as $position => $key ) {
        $post_id = (int) ( $pages[ $key ] ?? 0 );
        if ( ! $post_id ) { throw new RuntimeException( 'Menü için sayfa eksik: ' . $key ); }
        $found = false;
        foreach ( is_array( $existing ) ? $existing : [] as $item ) {
            if ( 'post_type' === $item->type && (int) $item->object_id === $post_id ) { $found = true; break; }
        }
        if ( $found ) { continue; }
        // Update an earlier Agency demo homepage link instead of adding a
        // second "Ana Sayfa" link when reconciling a shop-demo homepage.
        $replace_id = 0;
        if ( 'home' === $key ) {
            foreach ( is_array( $existing ) ? $existing : [] as $item ) {
                if ( 'post_type' === $item->type && 'Ana Sayfa' === trim( (string) $item->title ) ) {
                    $replace_id = (int) $item->ID;
                    break;
                }
            }
        }
        $result = wp_update_nav_menu_item( $id, $replace_id, [ 'menu-item-object-id' => $post_id,
            'menu-item-object' => 'page', 'menu-item-type' => 'post_type',
            'menu-item-title' => $labels[ $key ],
            'menu-item-status' => 'publish', 'menu-item-position' => $position + 1 ] );
        if ( is_wp_error( $result ) || ! $result ) { throw new RuntimeException( 'Ajans menü bağlantısı oluşturulamadı.' ); }
    }
    return $id;
}
function codela_agency_demo_assign( array $pages, int $menu, array $previous ): void {
    foreach ( [ 'page_on_front' => $pages['home'], 'show_on_front' => 'page' ] as $option => $target ) {
        $current = get_option( $option );
        if ( (string) $current !== (string) $previous[ $option ] && (string) $current !== (string) $target ) {
            throw new RuntimeException( 'Ana sayfa seçimi değiştirildi. İçerikler hazır; Ayarlar → Okuma bölümünden atayın.' );
        }
    }
    $locations = get_theme_mod( 'nav_menu_locations', [] );
    $current_menu = (int) ( $locations['primary'] ?? 0 );
    if ( $current_menu !== (int) $previous['menu'] && $current_menu !== $menu ) {
        throw new RuntimeException( 'Menü seçimi değiştirildi. Menüleri Görünüm bölümünden atayın.' );
    }
    codela_preset_apply_install_locked( 'agency', [ 'pages' => $pages, 'menu' => $menu ] );
}
function codela_agency_demo_public( array $state ): array {
    return [ 'started' => ! empty( $state ), 'done' => ! empty( $state['done'] ),
        'completed' => (int) ( $state['cursor'] ?? 0 ), 'total' => count( codela_agency_demo_jobs() ),
        'message' => $state['message'] ?? '', 'error' => $state['error'] ?? '',
        'home' => ! empty( $state['pages']['home'] ) ? get_permalink( $state['pages']['home'] ) : '',
        'active' => function_exists( 'codela_theme_preset_is_active' ) && codela_theme_preset_is_active( 'agency' ) ];
}
function codela_agency_demo_step( bool $configure ): array {
    $lock = codela_theme_demo_lock();
    try {
        $errors = codela_agency_demo_requirements();
        if ( $errors ) { throw new RuntimeException( implode( ' ', $errors ) ); }
        $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
        if ( ! $state ) {
            $locations = get_theme_mod( 'nav_menu_locations', [] );
            $state = [ 'cursor' => 0, 'pages' => [], 'menu' => 0, 'configure' => $configure,
                'starter_version' => CODELA_AGENCY_STARTER_VERSION,
                'previous' => [ 'page_on_front' => get_option( 'page_on_front' ),
                    'show_on_front' => get_option( 'show_on_front' ), 'menu' => $locations['primary'] ?? 0 ] ];
            update_option( CODELA_AGENCY_DEMO_STATE, $state, false );
        }
        if ( ! empty( $state['done'] ) ) { return codela_agency_demo_public( $state ); }
        $jobs = codela_agency_demo_jobs();
        [ $type, $key ] = $jobs[ (int) $state['cursor'] ];
        try {
            // Prepare optional media before publishing starter pages. Older
            // themes still ship the stock images and do not expose this API.
            if ( 0 === (int) $state['cursor'] && function_exists( 'codela_sf_agency_media_prepare' ) ) {
                $prepared = codela_sf_agency_media_prepare( true, 1 );
                if ( is_wp_error( $prepared ) ) { throw new RuntimeException( $prepared->get_error_message() ); }
                if ( false === $prepared ) {
                    $state['error'] = '';
                    $state['message'] = 'Ajans görselleri hazırlanıyor…';
                    update_option( CODELA_AGENCY_DEMO_STATE, $state, false );
                    return codela_agency_demo_public( $state );
                }
            }
            if ( 'page' === $type ) { $state['pages'][ $key ] = codela_agency_demo_page( $key, true ); }
            elseif ( 'menu' === $type ) { $state['menu'] = codela_agency_demo_menu( $state['pages'] ); }
            elseif ( 'configure' === $type ) { /* Defer assignment until verification. */ }
            elseif ( 'verify' === $type ) {
                foreach ( $state['pages'] as $id ) {
                    if ( 'page' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) { throw new RuntimeException( 'Demo sayfası silinmiş.' ); }
                }
                if ( ! wp_get_nav_menu_object( (int) $state['menu'] ) ) { throw new RuntimeException( 'Demo menüsü eksik.' ); }
                if ( $state['configure'] ) { codela_agency_demo_assign( $state['pages'], (int) $state['menu'], $state['previous'] ); }
            }
            ++$state['cursor'];
            $state['done'] = $state['cursor'] === count( $jobs );
            if ( $state['done'] ) { $state['starter_version'] = CODELA_AGENCY_STARTER_VERSION; }
            $state['error'] = '';
            $state['message'] = $state['done'] ? 'Ajans demo sayfaları ve modülleri hazır. Metinleri sayfa düzenleyicisinden özelleştirin.'
                : ucfirst( $type ) . ' · ' . $state['cursor'] . '/' . count( $jobs );
        } catch ( Throwable $error ) { $state['error'] = $error->getMessage(); }
        update_option( CODELA_AGENCY_DEMO_STATE, $state, false );
        return codela_agency_demo_public( $state );
    } finally { codela_theme_demo_unlock( $lock ); }
}

/**
 * One-time migration only for installations that explicitly selected the old
 * Agency option. Preserve an existing, nonempty page layout and all page text.
 * This runs before the theme drops its old front-page switch.
 */
add_action( 'init', static function() {
    if ( get_option( 'codela_agency_legacy_migrated_v1', false ) || 'codela-storefront' !== get_template() || version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.321', '<' ) ) { return; }
    $settings = codela_theme_settings();
    if ( 'agency' !== ( $settings['site_mode'] ?? '' ) || codela_agency_demo_requirements() ) { return; }
    try {
        $id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
        if ( ! $id || 'page' !== get_post_type( $id ) ) { $id = codela_agency_demo_page( 'home' ); }
        $page = get_post( $id );
        $raw = get_post_meta( $id, CODELA_LAYOUT_META, true );
        if ( ! has_block( 'codela/page-layout', $page ) && ( ! is_string( $raw ) || '' === trim( $raw ) ) ) {
            update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( codela_agency_demo_layout( 'home' ) ) );
        }
        $pages = [ 'home' => $id ];
        foreach ( [ 'hizmetler', 'hakkimizda', 'iletisim' ] as $key ) { $pages[ $key ] = codela_agency_demo_page( $key ); }
        $menu = codela_agency_demo_menu( $pages );
        $locations = get_theme_mod( 'nav_menu_locations', [] );
        $locations['primary'] = $menu;
        set_theme_mod( 'nav_menu_locations', $locations );
        update_option( 'page_on_front', $id );
        update_option( 'show_on_front', 'page' );
        unset( $settings['site_mode'] );
        update_option( 'codela_theme_settings', $settings, false );
        update_option( 'codela_agency_legacy_migrated_v1', 1, false );
        // The old presentation choice becomes a one-time native starter.
        if ( ! get_option( CODELA_AGENCY_DEMO_STATE, [] ) ) {
            update_option( CODELA_AGENCY_DEMO_STATE, [
                'cursor' => count( codela_agency_demo_jobs() ), 'done' => true,
                'pages' => $pages, 'menu' => $menu, 'message' => 'Mevcut ajans sitesi yeni bölüm düzenine aktarıldı.',
            ], false );
        }
    } catch ( Throwable $error ) {
        // A partial attempt is safe to retry; never take down the public site.
        error_log( '[Codela] Agency preset migration deferred: ' . get_class( $error ) );
    }
}, 80 );


/**
 * Follow-up repair for Agency sites whose old theme switch hid a different,
 * e-commerce-demo WordPress homepage. The original shop page is never erased.
 * After converting to native pages, render the actual Agency starter instead.
 */
function codela_agency_demo_reconcile_legacy_home(): void {
    if ( get_option( 'codela_agency_home_reconciled_v1', false )
        || ! get_option( 'codela_agency_legacy_migrated_v1', false )
        || 'codela-storefront' !== get_template()
        || version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.321', '<' ) ) {
        return;
    }
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $previous = (int) get_option( 'page_on_front' );
    $post = $previous ? get_post( $previous ) : null;
    if ( ! $post || 'page' !== $post->post_type || 'page' !== get_option( 'show_on_front' ) ) { return; }
    $marker = get_post_meta( $previous, '_codela_demo_key', true );
    $raw = get_post_meta( $previous, CODELA_LAYOUT_META, true );
    $is_shop_home = is_string( $marker ) && str_ends_with( $marker, ':page:home' );
    // Some older sample imports had no stable marker, only a products/categories
    // layout. Explicit agency widgets always win over this heuristic.
    if ( ! $is_shop_home && is_string( $raw ) ) {
        $is_shop_home = str_contains( $raw, 'codela/section-products' )
            && str_contains( $raw, 'codela/section-categories' )
            && ! str_contains( $raw, 'codela/section-agency-' );
    }
    if ( ! $is_shop_home ) {
        update_option( 'codela_agency_home_reconciled_v1', 1, false );
        return;
    }
    try {
        $home = codela_agency_demo_page( 'home' );
        $layout = get_post_meta( $home, CODELA_LAYOUT_META, true );
        if ( ! is_string( $layout ) || is_wp_error( codela_sections_validate_meta( $layout ) )
            || ! ( str_contains( $layout, 'codela/section-agency-cards' )
                || str_contains( $layout, 'codela/section-agency-scroll' ) ) ) {
            throw new RuntimeException( 'Ajans vitrini doğrulanamadı.' );
        }
        $pages = is_array( $state['pages'] ?? null ) ? $state['pages'] : [];
        $pages['home'] = $home;
        foreach ( [ 'hizmetler', 'hakkimizda', 'iletisim' ] as $key ) {
            if ( empty( $pages[ $key ] ) ) { $pages[ $key ] = codela_agency_demo_page( $key ); }
        }
        $locations = get_theme_mod( 'nav_menu_locations', [] );
        $expected_menu = (int) ( $state['menu'] ?? 0 );
        // Respect an administrator's manual menu change since migration.
        if ( $expected_menu && (int) ( $locations['primary'] ?? 0 ) !== $expected_menu ) { return; }
        $menu = codela_agency_demo_menu( $pages );
        if ( (int) get_option( 'page_on_front' ) !== $previous ) { return; }
        update_option( 'page_on_front', $home );
        update_option( 'show_on_front', 'page' );
        $locations['primary'] = $menu;
        set_theme_mod( 'nav_menu_locations', $locations );
        $state['pages'] = $pages;
        $state['menu'] = $menu;
        $state['message'] = 'Ajans vitrini ayrı WordPress ana sayfasına taşındı. Eski mağaza demosu korundu.';
        $state['done'] = true;
        $state['cursor'] = count( codela_agency_demo_jobs() );
        update_option( CODELA_AGENCY_DEMO_STATE, $state, false );
        update_option( 'codela_agency_home_reconciled_v1', 1, false );
    } catch ( Throwable $error ) {
        error_log( '[Codela] Agency homepage reconciliation deferred: ' . get_class( $error ) );
    }
}
add_action( 'init', 'codela_agency_demo_reconcile_legacy_home', 90 );


/**
 * Refresh previously installed Agency starter pages without touching a shop,
 * replacing custom page content or discarding editorial edits. Automatic
 * refresh only runs inside authenticated wp-admin with the matching theme.
 */
const CODELA_AGENCY_REFRESH_OPTION = 'codela_agency_refresh_v5';

function codela_agency_demo_refresh_existing(): array {
    if ( 'codela-storefront' !== get_template()
        || ! function_exists( 'codela_sf_section_agency_services' )
        || ! function_exists( 'codela_sf_section_agency_process' )
        || ! function_exists( 'codela_sf_section_agency_services' )
        || ! function_exists( 'codela_sf_section_agency_process' )
        || version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.322', '<' ) ) {
        throw new RuntimeException( 'Mevcut Ajans düzenini yenilemek için Codela Storefront 0.1.322 veya üstü gerekli.' );
    }
    $requirements = codela_agency_demo_requirements();
    if ( $requirements ) { throw new RuntimeException( implode( ' ', $requirements ) ); }
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    if ( ! is_array( $state ) || empty( $state['done'] ) || ! is_array( $state['pages'] ?? null ) ) {
        throw new RuntimeException( 'Önce Ajans başlangıç içeriğini yükleyin.' );
    }

    return codela_agency_demo_refresh_pages( $state );
}

/**
 * The page migrator is kept separate from deployment compatibility checks so
 * isolated WordPress regression tests can exercise legacy data without a new
 * remote theme package installed on the test site.
 */
/** No persistent preview pages are created. Preview is a signed, in-memory route. */
function codela_agency_demo_refresh_pages( array $state ): array {
    $report = [ 'updated' => [], 'unchanged' => [], 'preserved' => [], 'skipped' => [],
        'preview' => function_exists( 'codela_preset_preview_url' ) ? codela_preset_preview_url( 'agency' ) : '', 'preview_id' => 0 ];
    $patterns = [ 'hizmetler' => 'agency-services', 'hakkimizda' => 'agency-about', 'iletisim' => 'agency-contact' ];
    $labels = [ 'home' => 'Ana Sayfa', 'hizmetler' => 'Hizmetler', 'hakkimizda' => 'Hakkımızda', 'iletisim' => 'İletişim' ];
    foreach ( $labels as $key => $name ) {
        $id = (int) ( $state['pages'][ $key ] ?? 0 );
        $post = $id ? get_post( $id ) : null;
        if ( ! $post || 'page' !== $post->post_type || 'trash' === $post->post_status ) {
            $report['skipped'][] = $name . ' (sayfa bulunamadı)';
            continue;
        }
        if ( ! current_user_can( 'edit_post', $id ) ) {
            $report['skipped'][] = $name . ' (düzenleme yetkisi yok)';
            continue;
        }
        $content = (string) $post->post_content;
        $layout = get_post_meta( $id, CODELA_LAYOUT_META, true );
        $layout = is_string( $layout ) ? $layout : '';
        // Historical installations may have adopted older URLs with no marker.
        // Do not infer ownership from a page's title or slug and overwrite it.
        if ( get_post_meta( $id, '_codela_agency_demo_key', true ) !== 'codela-agency-starter:1:' . $key ) {
            if ( 'home' === $key && current_user_can( 'publish_pages' ) ) {
                $report['unchanged'][] = $name . ' (orijinal korundu; salt okunur önizleme kullanılabilir)';
                continue;
            }
            if ( 'home' !== $key && '' === trim( $layout )
                && ( str_contains( $content, 'codela-storefront/' . $patterns[ $key ] )
                    || ( '' === trim( $content ) && $post->post_name === $key ) ) ) {
                $report['unchanged'][] = $name . ' (mevcut tema sayfası korundu)';
                continue;
            }
            $report['preserved'][] = $name . ' (sahiplik kaydı bulunmadı; içerik değiştirilmedi)';
            continue;
        }

        if ( 'home' === $key ) {
            if ( '' !== trim( $content ) || ! $layout || is_wp_error( codela_sections_validate_meta( $layout ) ) ) {
                $report['preserved'][] = $name . ' (özel içerik veya farklı düzen)';
                continue;
            }
            $roots = array_values( array_filter( parse_blocks( $layout ), static fn( $block ) =>
                ! empty( $block['blockName'] ) || '' !== trim( $block['innerHTML'] ?? '' ) ) );
            if ( 1 !== count( $roots ) || ( $roots[0]['blockName'] ?? '' ) !== 'codela/page-layout' ) {
                $report['preserved'][] = $name . ' (Codela düzeni bulunamadı)';
                continue;
            }
            $root = $roots[0];
            $children = $root['innerBlocks'] ?? [];
            $existing_types = [];
            $has_starter_hero = false;
            foreach ( $children as $child ) {
                $type = $child['blockName'] ?? '';
                $existing_types[ $type ] = true;
                if ( ( 'codela/section-agency-cards' === $type &&
                    'agency-starter-cards' === ( $child['attrs']['data']['id'] ?? '' ) ) ||
                    ( 'codela/section-agency-scroll' === $type &&
                    'agency-starter-scroll' === ( $child['attrs']['data']['id'] ?? '' ) ) ) {
                    $has_starter_hero = true;
                }
            }
            if ( ! $has_starter_hero ) {
                $report['preserved'][] = $name . ' (kişiselleştirilmiş vitrin)';
                continue;
            }
            $starter = parse_blocks( codela_agency_demo_layout( 'home' ) )[0]['innerBlocks'] ?? [];
            $insert = [];
            foreach ( $starter as $child ) {
                $type = $child['blockName'] ?? '';
                if ( in_array( $type, [ 'codela/section-agency-services', 'codela/section-agency-process' ], true )
                    && ! isset( $existing_types[ $type ] ) ) {
                    $insert[] = $child;
                }
            }
            if ( ! $insert ) { $report['unchanged'][] = $name; continue; }
            if ( count( $children ) + count( $insert ) > 10 ) {
                $report['preserved'][] = $name . ' (10 bölüm sınırı)';
                continue;
            }
            $position = 0;
            foreach ( $children as $index => $child ) {
                if ( in_array( (string) ( $child['attrs']['data']['id'] ?? '' ),
                    [ 'agency-starter-cards', 'agency-starter-scroll' ], true ) ) {
                    $position = $index + 1;
                    break;
                }
            }
            array_splice( $children, $position, 0, $insert );
            $root['innerBlocks'] = $children;
            $root['innerContent'] = array_fill( 0, count( $children ), null );
            $new_layout = serialize_block( $root );
            if ( is_wp_error( codela_sections_validate_meta( $new_layout ) ) ) {
                $report['preserved'][] = $name . ' (yeni düzen doğrulanamadı)';
                continue;
            }
            // Keep one recovery copy of the old meta and unmodified text.
            $backup = [ 'content' => $content, 'layout' => $layout, 'date' => gmdate( 'c' ) ];
            if ( ! add_post_meta( $id, '_codela_agency_refresh_backup_v2', wp_slash( $backup ), true )
                && ! metadata_exists( 'post', $id, '_codela_agency_refresh_backup_v2' ) ) {
                throw new RuntimeException( 'Ana Sayfa yedeği oluşturulamadı.' );
            }
            update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $new_layout ) );
            if ( get_post_meta( $id, CODELA_LAYOUT_META, true ) !== $new_layout ) {
                throw new RuntimeException( 'Ana Sayfa güncellemesi doğrulanamadı.' );
            }
            $report['updated'][] = $name;
            continue;
        }

        $target = '<!-- wp:pattern {"slug":"codela-storefront/' . $patterns[ $key ] . '"} /-->';
        if ( trim( $content ) === $target && '' === $layout ) {
            $report['unchanged'][] = $name;
            continue;
        }
        // Change only Codela's exact original example layout. Any different
        // paragraph, component, custom value or extra block is preserved.
        if ( '' !== trim( $content ) || $layout !== codela_agency_demo_layout( $key ) ) {
            $report['preserved'][] = $name . ' (düzenlenmiş içerik)';
            continue;
        }
        $backup = [ 'content' => $content, 'layout' => $layout, 'date' => gmdate( 'c' ) ];
        if ( ! add_post_meta( $id, '_codela_agency_refresh_backup_v2', wp_slash( $backup ), true )
            && ! metadata_exists( 'post', $id, '_codela_agency_refresh_backup_v2' ) ) {
            throw new RuntimeException( $name . ' yedeği oluşturulamadı.' );
        }
        $result = wp_update_post( [ 'ID' => $id, 'post_content' => $target ], true );
        if ( is_wp_error( $result ) || (int) $result !== $id ) {
            throw new RuntimeException( $name . ' sayfası güncellenemedi.' );
        }
        delete_post_meta( $id, CODELA_LAYOUT_META );
        if ( get_post_field( 'post_content', $id ) !== $target
            || '' !== (string) get_post_meta( $id, CODELA_LAYOUT_META, true ) ) {
            throw new RuntimeException( $name . ' sayfasındaki değişiklik doğrulanamadı.' );
        }
        $report['updated'][] = $name;
    }
    $updated = count( $report['updated'] );
    $preserved = count( $report['preserved'] ) + count( $report['skipped'] );
    $report['message'] = $updated
        ? sprintf( '%d Ajans sayfası yenilendi. %d sayfa içeriği korundu.', $updated, $preserved )
        : ( $preserved
            ? sprintf( '%d Ajans sayfası korundu. Sebepleri sayfa bazında inceleyin; sanal önizleme kullanılabilir.', $preserved )
            : 'Ajans sayfaları güncel. Sanal önizleme kullanılabilir.' );
    $report['done'] = true;
    return $report;
}

/**
 * Run exactly once when an authorized administrator enters the dashboard.
 * A matching new theme must already be active; E-Commerce stays the homepage
 * until the administrator explicitly applies the Agency preset.
 */
add_action( 'admin_init', static function() {
    if ( ! current_user_can( 'manage_options' )
        || get_option( CODELA_AGENCY_REFRESH_OPTION, false )
        || 'codela-storefront' !== get_template()
        || version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.322', '<' ) ) {
        return;
    }
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    if ( ! is_array( $state ) || empty( $state['done'] ) ) { return; }
    try {
        $lock = codela_theme_demo_lock();
        try {
            $result = codela_agency_demo_refresh_existing();
            $stored = $result;
            unset( $stored['preview'] ); // Signed URLs are per-user, never persisted.
            update_option( CODELA_AGENCY_REFRESH_OPTION, $stored, false );
        } finally { codela_theme_demo_unlock( $lock ); }
    } catch ( Throwable $error ) {
        // Never interrupt WordPress administration on a partial migration.
        error_log( '[Codela] Agency page refresh deferred: ' . get_class( $error ) );
    }
}, 80 );


if ( is_admin() ) {
    add_action( 'wp_ajax_codela_theme_agency_refresh', static function() {
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
            wp_send_json_error( [ 'message' => 'POST gerekli.' ], 405 );
        }
        check_ajax_referer( 'codela_theme_demo', 'nonce' );
        foreach ( [ 'manage_options', 'edit_theme_options', 'publish_pages' ] as $cap ) {
            if ( ! current_user_can( $cap ) ) {
                wp_send_json_error( [ 'message' => 'Ajans düzenini yenileme yetkiniz yok.' ], 403 );
            }
        }
        try {
            $lock = codela_theme_demo_lock();
            try {
                $result = codela_agency_demo_refresh_existing();
                $stored = $result;
            unset( $stored['preview'] ); // Signed URLs are per-user, never persisted.
            update_option( CODELA_AGENCY_REFRESH_OPTION, $stored, false );
            } finally { codela_theme_demo_unlock( $lock ); }
            wp_send_json_success( $result );
        } catch ( Throwable $error ) {
            wp_send_json_error( [ 'message' => $error->getMessage() ], 409 );
        }
    } );

    add_action( 'wp_ajax_codela_theme_agency_demo', static function() {
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_send_json_error( [ 'message' => 'POST gerekli.' ], 405 ); }
        check_ajax_referer( 'codela_theme_demo', 'nonce' );
        foreach ( [ 'manage_options', 'edit_theme_options', 'publish_pages' ] as $cap ) {
            if ( ! current_user_can( $cap ) ) { wp_send_json_error( [ 'message' => 'Demo kurulumu için yetki gerekli.' ], 403 ); }
        }
        try { $state = codela_agency_demo_step( '1' === ( $_POST['configure'] ?? '' ) ); }
        catch ( Throwable $error ) { wp_send_json_error( [ 'message' => $error->getMessage() ], 409 ); }
        wp_send_json_success( $state );
    } );
}
function codela_agency_demo_screen(): void {
    $state = codela_agency_demo_public( get_option( CODELA_AGENCY_DEMO_STATE, [] ) );
    $errors = codela_agency_demo_requirements();
    $is_active = function_exists( 'codela_theme_preset_is_active' ) && codela_theme_preset_is_active( 'agency' );
    ?>
    <section class="codela-card cdl-theme-panel" id="codela-agency-demo" aria-labelledby="codela-agency-demo-title"
        data-demo-action="codela_theme_agency_demo" data-state="<?php echo esc_attr( wp_json_encode( $state ) ); ?>">
        <div class="codela-card-head"><div class="cdl-card-head-row">
            <div class="cdl-card-head-text"><h3 id="codela-agency-demo-title">Ajans demo</h3>
                <span class="cdl-sub">Kartlı Vitrin, Minimal Karşılama ve hizmet sayfaları.</span></div>
        </div></div>
        <div class="codela-card-body">
            <p class="cdl-demo-summary">4 sayfa · Hizmet Vitrini · Çalışma Süreci · WordPress menüsü.</p>
            <details class="cdl-theme-details"><summary>Kurulum bilgileri</summary>
                <p>Var olan sayfalara dokunulmaz. Ajans başlangıç sayfaları, düzenlenebilir Codela bölümleri ve isteğe bağlı menü/ana sayfa ataması oluşturulur.</p>
            </details>
            <?php foreach ( $errors as $error ) : ?><p class="cdl-theme-notice" role="alert"><?php echo esc_html( $error ); ?></p><?php endforeach; ?>
            <?php if ( ! $state['started'] ) : ?>
            <div class="cdl-demo-options">
                <div class="cdl-list-info"><label for="codela-agency-configure">Ana sayfa ve menüyü ata</label>
                    <p class="description screen-reader-text" id="codela-agency-configure-description">Mevcut atamalar değişir; içerikler korunur.</p></div>
                <span class="codela-switch"><input id="codela-agency-configure" type="checkbox" role="switch" data-demo-configure
                    aria-describedby="codela-agency-configure-description" checked><span class="codela-slider" aria-hidden="true"></span></span>
            </div>
            <?php endif; ?>
            <progress class="cdl-demo-progress" aria-label="Ajans demo kurulum ilerlemesi" max="<?php echo esc_attr( $state['total'] ); ?>" value="<?php echo esc_attr( $state['completed'] ); ?>"></progress>
            <p class="cdl-demo-status" role="status" aria-live="polite"><?php echo esc_html( $state['error'] ?: ( $state['message'] ?: 'Kuruluma hazır.' ) ); ?></p>
            <div class="cdl-theme-actions">
                <button class="codela-btn" type="button" data-demo-start <?php disabled( (bool) $errors || $state['done'] ); ?> <?php if ( $state['done'] ) { echo 'hidden'; } ?>><?php echo esc_html( $state['done'] ? 'Demo yüklendi' : ( $state['started'] ? 'Kaldığı yerden devam et' : 'Demoyu yükle' ) ); ?></button>
                <button class="cdl-btn-secondary" type="button" data-demo-pause hidden>Duraklat</button>
                <a class="cdl-btn-secondary" href="<?php echo esc_url( $state['home'] ?: home_url( '/' ) ); ?>" data-demo-view <?php if ( ! $state['done'] ) { echo 'hidden'; } ?>>Sayfayı görüntüle</a>
                <button class="cdl-btn-secondary cdl-demo-activate" type="button" data-demo-activate data-preset="agency" <?php if ( ! $state['done'] ) { echo 'hidden'; } ?> <?php disabled( $is_active ); ?>><?php echo esc_html( $is_active ? 'Kullanımda' : 'Ana sayfa yap' ); ?></button>
            </div>
        </div>
    </section>
    <?php
}


/** Codela's own product portfolio, not demo content for other agencies.
 * Keep all existing blocks, URLs, menus, settings, and custom editorial copy.
 */
function codela_agency_portfolio_section( bool $detail = false ): array {
    $id = $detail ? 'codela-own-technology-about' : 'codela-own-technology-home';
    $section = codela_agency_demo_section( 'info', $id,
        $detail ? 'Geliştirdiğimiz teknolojiler' : 'Kendi teknolojimizi geliştiriyoruz.',
        $detail ? 'WordPress ve WooCommerce için geliştirdiğimiz açık kaynaklı ürünler, tasarım ve yazılım deneyimimizi birlikte gösteriyor.' : 'Web projelerinde yalnızca hazır araçları kullanmıyor, ihtiyaçlarımıza uygun WordPress ve WooCommerce altyapıları da geliştiriyoruz.',
        [
            [ 'Codela Commerce Toolkit', $detail ? 'WooCommerce mağazaları için sepet, ödeme, kargo ve müşteri deneyimini geliştiren modüler WordPress eklentisi. WordPress.org üzerinden incelenebilir.' : 'WooCommerce mağazaları için ödeme, kargo ve müşteri deneyimi araçları.' ],
            [ 'Codela Storefront', $detail ? 'Mobil öncelikli web siteleri ve WooCommerce mağazaları için geliştirdiğimiz WordPress teması. Sayfa düzeni, navigasyon ve alışveriş deneyimini ortak bir altyapıda birleştirir.' : 'Mobil öncelikli web ve e-ticaret deneyimleri için geliştirdiğimiz WordPress teması.' ],
        ] );
    $items = &$section['attrs']['data']['items'];
    $items[0]['button_label'] = 'WordPress.org’da incele';
    $items[0]['button_url'] = 'https://wordpress.org/plugins/codela-commerce-toolkit/';
    $items[1]['button_label'] = $detail ? 'Kaynak kodu incele' : 'Teknolojilerimizi keşfet';
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $about_id = (int) ( $state['pages']['hakkimizda'] ?? 0 );
    $about_url = $about_id && 'publish' === get_post_status( $about_id ) ? get_permalink( $about_id ) : '';
    $items[1]['button_url'] = $detail ? 'https://github.com/muhammetdkaya/codela-storefront' : (string) $about_url;
    $section['attrs']['data'] = codela_sections_clean( 'info', $section['attrs']['data'] );
    if ( is_wp_error( $section['attrs']['data'] ) ) { throw new RuntimeException( 'Portfolio section is invalid.' ); }
    return $section;
}

/** Pure, idempotent layout transformation; an unknown layout is left untouched. */
function codela_agency_portfolio_layout( string $before, string $key ): string {
    if ( ! $before || is_wp_error( codela_sections_validate_meta( $before ) ) ) { return $before; }
    $roots = array_values( array_filter( parse_blocks( $before ), static fn( $b ) => ! empty( $b['blockName'] ) || '' !== trim( (string) ( $b['innerHTML'] ?? '' ) ) ) );
    if ( count( $roots ) !== 1 || ( $roots[0]['blockName'] ?? '' ) !== 'codela/page-layout' ) { return $before; }
    $root = $roots[0];
    $children = $root['innerBlocks'] ?? [];
    $changed = false;
    if ( in_array( $key, [ 'home', 'hakkimizda' ], true ) ) {
        $detail = 'hakkimizda' === $key;
        $new = codela_agency_portfolio_section( $detail );
        $id = $new['attrs']['data']['id'];
        $at = null;
        $process = null;
        foreach ( $children as $i => $block ) {
            $sid = $block['attrs']['data']['id'] ?? '';
            if ( $id === $sid ) { return $before; }
            if ( ! $detail && in_array( $sid, [ 'agency-starter-bento', 'agency-starter-services' ], true )
                && in_array( $block['blockName'], [ 'codela/section-agency-bento', 'codela/section-agency-services' ], true )
                && ! empty( $block['attrs']['data']['enabled'] ) ) { $at = $i + 1; }
            if ( ! $detail && 'agency-starter-process' === $sid && 'codela/section-agency-process' === $block['blockName'] ) { $process = $i; }
            if ( $detail && 'agency-starter-about-compact' === $sid && 'codela/section-agency-about' === $block['blockName']
                && ! empty( $block['attrs']['data']['enabled'] ) ) { $at = $i + 1; }
        }
        if ( null === $at || ( ! $detail && ( null === $process || $at > $process ) ) || count( $children ) >= 10 ) { return $before; }
        array_splice( $children, $at, 0, [ $new ] );
        $changed = true;
    } elseif ( 'iletisim' === $key ) {
        foreach ( $children as &$block ) {
            if ( 'codela/section-agency-contact-bento' !== ( $block['blockName'] ?? '' )
                || 'agency-starter-contact-bento' !== ( $block['attrs']['data']['id'] ?? '' ) ) { continue; }
            $data = &$block['attrs']['data'];
            if ( 'İhtiyacını paylaş, birlikte netleştirelim.' === ( $data['description'] ?? '' ) ) {
                $data['description'] = 'İstanbul, Başakşehir merkezli dijital stüdyomuzla projenizi görüşün. Türkiye genelindeki işletmelere de online hizmet sunuyoruz.';
                $changed = true;
            }
            unset( $data );
        }
        unset( $block );
    } else {
        // Add technical specificity only to known default service descriptions.
        $copy = [
            'e-ticaret' => [
                'WooCommerce altyapısıyla ödeme, kargo ve stok yönetimini bir araya getiren, mobil odaklı online mağazalar. Kendi Codela Commerce Toolkit eklentimizi geliştirme deneyimimizle mağazanıza uygun çözümler kuruyoruz.',
                'WooCommerce altyapısıyla ödeme, kargo ve stok yönetimini bir araya getiren, mobil odaklı online mağazalar.',
            ],
            'ozel-yazilim' => [
                'İş süreçlerine özel yönetim panelleri, WordPress eklentileri ve API entegrasyonları geliştiriyoruz. Kendi WordPress.org eklentimiz ve Storefront temamızdaki deneyimi projelerinize taşıyoruz.',
                'İş süreçlerine özel yönetim panelleri, WordPress eklentileri ve API entegrasyonlarıyla ekibinin günlük operasyonunu kolaylaştıran yazılımlar.',
            ],
            'gelistirme-destek' => [
                'WordPress ve WooCommerce siteleri için teknik hata çözümü, performans iyileştirmeleri, güvenlik, güncellemeler ve yeni özellik geliştirme desteği sağlıyoruz. Önce mevcut altyapıyı inceleyip ihtiyaca uygun kapsamı belirliyoruz.',
                'WordPress ve WooCommerce sitelerinin hızını, güvenliğini, güncellemelerini ve yeni özellik ihtiyaçlarını düzenli olarak üstleniyoruz.',
            ],
            'web-tasarimi' => [
                'Markanın duruşuna özel, mobil uyumlu ve WordPress üzerinden kolay yönetilebilen kurumsal web siteleri. İstanbul merkezli stüdyomuzla Başakşehir ve Türkiye genelindeki işletmelere proje desteği sunuyoruz.',
                'Markanın duruşuna özel tasarlanmış, mobil uyumlu ve WordPress üzerinden kolay yönetilebilen kurumsal web siteleri.',
            ],
        ];
        $definitions = codela_agency_demo_detail_definitions();
        if ( ! isset( $copy[$key], $definitions[$key] ) ) { return $before; }
        foreach ( $children as &$block ) {
            if ( 'codela/section-agency-detail' !== ( $block['blockName'] ?? '' )
                || 'agency-detail-' . $key !== ( $block['attrs']['data']['id'] ?? '' ) ) { continue; }
            $description = $block['attrs']['data']['description'] ?? '';
            if ( in_array( $description, [ $definitions[$key]['description'], $copy[$key][1] ], true ) ) {
                $block['attrs']['data']['description'] = $copy[$key][0];
                $changed = true;
            }
        }
        unset( $block );
    }
    if ( ! $changed ) { return $before; }
    $root['innerBlocks'] = $children;
    $root['innerContent'] = array_fill( 0, count( $children ), null );
    $next = serialize_block( $root );
    return is_wp_error( codela_sections_validate_meta( $next ) ) ? $before : $next;
}

/** Back up the exact editor layout and update only if it has not changed. */
function codela_agency_portfolio_update_page( int $id, string $key, string $owner_meta, string $owner ): bool {
    if ( ! $id || ! current_user_can( 'edit_post', $id ) || $owner !== get_post_meta( $id, $owner_meta, true ) ) { return false; }
    $post = get_post( $id );
    if ( ! $post || 'page' !== $post->post_type || 'publish' !== $post->post_status || '' !== trim( (string) $post->post_content ) ) { return false; }
    $backup = '_codela_own_portfolio_backup_v1';
    $done = '_codela_own_portfolio_applied_v1';
    if ( metadata_exists( 'post', $id, $done ) ) { return false; }
    $before = get_post_meta( $id, CODELA_LAYOUT_META, true );
    if ( ! is_string( $before ) ) { return false; }
    $after = codela_agency_portfolio_layout( $before, $key );
    if ( $after === $before ) { return false; }
    if ( ! metadata_exists( 'post', $id, $backup ) && ! add_post_meta( $id, $backup, wp_slash( [ 'layout' => $before, 'date' => gmdate( 'c' ) ] ), true ) ) { return false; }
    $saved_backup = get_post_meta( $id, $backup, true );
    if ( ( $saved_backup['layout'] ?? null ) !== $before || get_post_meta( $id, CODELA_LAYOUT_META, true ) !== $before ) { return false; }
    if ( ! update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $after ), $before ) || get_post_meta( $id, CODELA_LAYOUT_META, true ) !== $after ) { return false; }
    update_post_meta( $id, $done, '1' );
    clean_post_cache( $id );
    if ( function_exists( '\\Codela\\SEO\\indexnow_queue' ) ) { \Codela\SEO\indexnow_queue( $id ); }
    return true;
}

add_action( 'admin_init', static function(): void {
    // The live agency only. Never alter a customer's imported demo or a shop.
    if ( ! current_user_can( 'manage_options' ) || 'codela-storefront' !== get_template()
        || 'codela.dev' !== strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) )
        || ! function_exists( 'codela_sf_section_content' )
        || ! current_theme_supports( 'codela-info-card-links' )
        || get_option( 'codela_own_portfolio_v1', false ) ) { return; }
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    $home = (int) ( $state['pages']['home'] ?? 0 );
    if ( empty( $state['done'] ) || ! $home || 'page' !== get_option( 'show_on_front' ) || $home !== (int) get_option( 'page_on_front' ) ) { return; }
    $report = [];
    foreach ( [ 'home', 'hakkimizda', 'iletisim' ] as $key ) {
        $report[$key] = codela_agency_portfolio_update_page( (int) ( $state['pages'][$key] ?? 0 ), $key, '_codela_agency_demo_key', 'codela-agency-starter:1:' . $key );
    }
    foreach ( [ 'web-tasarimi', 'e-ticaret', 'ozel-yazilim', 'gelistirme-destek' ] as $key ) {
        $marker = 'codela-agency-detail:1:' . $key;
        $ids = get_posts( [ 'post_type' => 'page', 'post_status' => 'publish', 'meta_key' => '_codela_agency_service_detail_key', 'meta_value' => $marker, 'fields' => 'ids', 'numberposts' => 2 ] );
        $report[$key] = count( $ids ) === 1 && codela_agency_portfolio_update_page( (int) $ids[0], $key, '_codela_agency_service_detail_key', $marker );
    }
    update_option( 'codela_own_portfolio_v1', [ 'date' => gmdate( 'c' ), 'updated' => $report ], false );
}, 140 );
