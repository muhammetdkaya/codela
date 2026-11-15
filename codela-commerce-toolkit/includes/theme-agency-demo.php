<?php
/**
 * Native, repeatable agency starter for the same Codela page editor used by shops.
 * No site type is stored. Existing pages and manually edited layouts are preserved.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
const CODELA_AGENCY_DEMO_STATE = 'codela_agency_demo_state_v1';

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
        // The first hero stays independent. The 3D Scroll remains available as
        // a separate editor widget, rather than duplicating the page's hero.
        $blocks[] = codela_agency_demo_section( 'agency-cards', 'agency-starter-cards',
            'WordPress’te sınırları kaldıran dijital ajans.',
            'Kurumsal web siteleri, WooCommerce mağazaları ve özel yazılım çözümleri.',
            [ [ 'Web Tasarımı', 'Özgün, hızlı ve mobil öncelikli web siteleri.' ],
              [ 'E-Ticaret', 'WooCommerce ile güçlü mağazalar ve kusursuz alışveriş deneyimi.' ],
              [ 'Özel Yazılım', 'WordPress eklentileri, entegrasyonlar ve API çözümleri.' ] ] );
        $blocks[] = codela_agency_demo_section( 'agency-services', 'agency-starter-services',
            'WordPress üzerine her türlü çözüm.',
            'İhtiyaca uygun tasarım, e-ticaret ve özel geliştirme hizmetleri.',
            [ [ 'Kurumsal Web & Redesign', 'Markanıza özel, mobil öncelikli WordPress arayüzleri.' ],
              [ 'Elementor & Özel Widget', 'Figma tasarımını hassas ve kolay yönetilebilir bileşenlere dönüştürürüz.' ],
              [ 'WooCommerce & E-Ticaret', 'Ödeme, kargo ve dönüşüm akışlarıyla eksiksiz mağazalar.' ],
              [ 'Özel Eklenti & API', 'ERP/CRM entegrasyonları ve işinize özel WordPress çözümleri.' ] ] );
        $blocks[] = codela_agency_demo_section( 'agency-process', 'agency-starter-process',
            'Birlikte nasıl çalışıyoruz?',
            'Keşiften yayına kadar şeffaf ve ölçülebilir bir iş akışı.',
            [ [ 'Analiz, UX ve Altyapı', 'Hedefleri, içerik mimarisini ve doğru teknolojiyi belirleriz.' ],
              [ 'Tasarım ve Geliştirme', 'Özel arayüz, Elementor bileşenleri ve entegrasyonları geliştiririz.' ],
              [ 'Test, Yayın ve Destek', 'Performans, mobil ve güvenlik kontrolleri sonrasında yayına alırız.' ] ] );
    } elseif ( 'hizmetler' === $page ) {
        $blocks[] = codela_agency_demo_section( 'info', 'agency-starter-services-page',
            'Hizmetlerimiz', 'İhtiyaca uygun dijital çözümler.',
            [ [ 'Web Sitesi', 'Özgün kurumsal WordPress ve Elementor geliştirme.' ],
              [ 'E-Ticaret', 'WooCommerce mağaza deneyimi ve entegrasyonlar.' ],
              [ 'Özel Yazılım', 'İşinize özgü eklenti, API ve otomasyon.' ] ] );
    } elseif ( 'hakkimizda' === $page ) {
        $blocks[] = codela_agency_demo_section( 'info', 'agency-starter-about',
            'Nasıl Çalışıyoruz?', 'Her projede şeffaflık, hız ve sürdürülebilirlik.',
            [ [ 'Keşif', 'Hedefleri ve kullanıcı ihtiyaçlarını birlikte belirliyoruz.' ],
              [ 'Tasarım ve Kod', 'Ölçülebilir, hızlı ve anlaşılır çözümler üretiyoruz.' ],
              [ 'İş Birliği', 'Teslim sonrasında da geliştirmeye devam ediyoruz.' ] ] );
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
function codela_agency_demo_page( string $key ): int {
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
    if ( 'home' !== $key ) {
        $existing = get_page_by_path( $pages[ $key ][1] );
        if ( $existing && 'publish' === $existing->post_status && ! post_password_required( $existing ) ) { return (int) $existing->ID; }
    }
    // New inner pages use the theme's full design patterns. Their native
    // blocks are editable; the Codela meta editor can add further sections.
    // Existing pages and earlier demo-owned layouts are never overwritten.
    $pattern_slugs = [ 'hizmetler' => 'agency-services', 'hakkimizda' => 'agency-about', 'iletisim' => 'agency-contact' ];
    $content = isset( $pattern_slugs[ $key ] )
        ? '<!-- wp:pattern {"slug":"codela-storefront/' . $pattern_slugs[ $key ] . '"} /-->'
        : '';
    $meta = [ '_codela_agency_demo_key' => $marker ];
    if ( 'home' === $key ) {
        $meta[ CODELA_LAYOUT_META ] = wp_slash( codela_agency_demo_layout( $key ) );
    }
    $data = [ 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $pages[ $key ][1],
        'post_title' => $pages[ $key ][0], 'post_content' => $content,
        'meta_input' => $meta ];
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
    update_option( 'page_on_front', $pages['home'] );
    update_option( 'show_on_front', 'page' );
    $locations['primary'] = $menu;
    set_theme_mod( 'nav_menu_locations', $locations );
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
                'previous' => [ 'page_on_front' => get_option( 'page_on_front' ),
                    'show_on_front' => get_option( 'show_on_front' ), 'menu' => $locations['primary'] ?? 0 ] ];
            update_option( CODELA_AGENCY_DEMO_STATE, $state, false );
        }
        if ( ! empty( $state['done'] ) ) { return codela_agency_demo_public( $state ); }
        $jobs = codela_agency_demo_jobs();
        [ $type, $key ] = $jobs[ (int) $state['cursor'] ];
        try {
            if ( 'page' === $type ) { $state['pages'][ $key ] = codela_agency_demo_page( $key ); }
            elseif ( 'menu' === $type ) { $state['menu'] = codela_agency_demo_menu( $state['pages'] ); }
            elseif ( 'configure' === $type && $state['configure'] ) {
                codela_agency_demo_assign( $state['pages'], (int) $state['menu'], $state['previous'] );
            } elseif ( 'verify' === $type ) {
                foreach ( $state['pages'] as $id ) {
                    if ( 'page' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) { throw new RuntimeException( 'Demo sayfası silinmiş.' ); }
                }
                if ( ! wp_get_nav_menu_object( (int) $state['menu'] ) ) { throw new RuntimeException( 'Demo menüsü eksik.' ); }
            }
            ++$state['cursor'];
            $state['done'] = $state['cursor'] === count( $jobs );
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
            || ! str_contains( $layout, 'codela/section-agency-cards' ) ) {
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

if ( is_admin() ) {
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
                <span class="cdl-sub">Card Swap, 3D Kaydırma ve hizmet sayfaları.</span></div>
        </div></div>
        <div class="codela-card-body">
            <p class="cdl-demo-summary">4 sayfa · 2 animasyonlu karşılama widget'ı · WordPress menüsü.</p>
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
