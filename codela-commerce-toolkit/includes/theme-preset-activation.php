<?php
/** Explicit activation of an already installed starter template. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** A preset is content, not an always-on site mode. */
function codela_theme_preset_activation_state( string $preset ): array {
    if ( 'agency' === $preset ) {
        $state = get_option( 'codela_agency_demo_state_v1', [] );
        return [ 'done' => ! empty( $state['done'] ), 'page' => (int) ( $state['pages']['home'] ?? 0 ),
            'menu' => (int) ( $state['menu'] ?? 0 ),
            'installed_version' => ! empty( $state['done'] ) ? (string) ( $state['starter_version'] ?? '' ) : '' ];
    }
    if ( 'commerce' === $preset ) {
        $state = get_option( 'codela_storefront_demo', [] );
        return [ 'done' => ! empty( $state['done'] ), 'page' => (int) ( $state['page']['home'] ?? 0 ),
            'menu' => (int) ( $state['menu']['main'] ?? 0 ),
            'installed_version' => ! empty( $state['done'] ) ? (string) ( $state['version'] ?? '' ) : '' ];
    }
    return [];
}
function codela_theme_preset_is_active( string $preset ): bool {
    $state = codela_theme_preset_activation_state( $preset );
    return ! empty( $state['done'] ) && ! empty( $state['page'] )
        && 'page' === get_option( 'show_on_front' )
        && (int) get_option( 'page_on_front' ) === $state['page'];
}
/**
 * Only exact installed IDs + ownership markers qualify. An adopted page or
 * ambiguous marker never qualifies merely because its title/slug looks familiar.
 */
function codela_preset_owned_pages( string $preset, ?array $install_state = null ): array {
    $state = $install_state ?? get_option( 'agency' === $preset ? 'codela_agency_demo_state_v1' : 'codela_storefront_demo', [] );
    if ( ! is_array( $state ) || empty( $state['done'] ) ) { return []; }
    $owned = [];
    $accept = static function( int $id, string $key, string $marker ) use ( &$owned ): void {
        $post = $id ? get_post( $id ) : null;
        if ( $post && 'page' === $post->post_type && $marker === get_post_meta( $id, $key, true ) ) { $owned[$id] = $post; }
    };
    if ( 'agency' === $preset ) {
        foreach ( [ 'home', 'hizmetler', 'hakkimizda', 'iletisim' ] as $key ) {
            $accept( (int) ( $state['pages'][$key] ?? 0 ), '_codela_agency_demo_key', 'codela-agency-starter:1:' . $key );
        }
        $parent = (int) ( $state['pages']['hizmetler'] ?? 0 );
        $home = (int) ( $state['pages']['home'] ?? 0 );
        $find = static function( string $key, string $marker, array $extra = [] ) use ( $accept ): void {
            $ids = get_posts( $extra + [ 'post_type' => 'page', 'post_status' => 'any', 'meta_key' => $key,
                'meta_value' => $marker, 'fields' => 'ids', 'numberposts' => 2, 'suppress_filters' => true ] );
            if ( 1 === count( $ids ) ) { $accept( (int) $ids[0], $key, $marker ); }
        };
        if ( isset( $owned[$parent] ) ) {
            foreach ( array_keys( codela_agency_demo_detail_definitions() ) as $slug ) {
                $find( '_codela_agency_service_detail_key', 'codela-agency-detail:1:' . $slug, [ 'post_parent' => $parent ] );
            }
        }
        if ( isset( $owned[$home] ) ) { $find( '_codela_agency_project_key', 'codela-agency-project:1' ); }
    } else {
        $manifest = codela_theme_demo_manifest();
        if ( ( $state['id'] ?? '' ) !== $manifest['id'] || ( $state['version'] ?? '' ) !== $manifest['version'] ) { return []; }
        foreach ( [ 'home', 'about', 'contact' ] as $key ) {
            $accept( (int) ( $state['page'][$key] ?? 0 ), '_codela_demo_key', codela_theme_demo_key( 'page', $key ) );
        }
    }
    return $owned;
}

/** Native Woo assignments, shared recorded pages and retained menus are not private to a preset. */
function codela_preset_protected_pages( string $target, array $locations, ?array $incoming = null ): array {
    $state = $incoming ?? get_option( 'agency' === $target ? 'codela_agency_demo_state_v1' : 'codela_storefront_demo', [] );
    $ids = array_map( 'intval', (array) ( $state['pages'] ?? $state['page'] ?? [] ) );
    foreach ( [ 'page_for_posts', 'wp_page_for_privacy_policy', 'woocommerce_shop_page_id',
        'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id',
        'woocommerce_terms_page_id' ] as $option ) { $ids[] = (int) get_option( $option ); }
    // Include original Woo page IDs even if WooCommerce is temporarily inactive.
    $commerce = get_option( 'codela_storefront_demo', [] );
    foreach ( (array) ( $commerce['woo'] ?? [] ) as $id ) { $ids[] = (int) $id; }
    foreach ( array_unique( array_map( 'intval', $locations ) ) as $menu ) {
        if ( $menu <= 0 ) { continue; }
        $items = get_objects_in_term( $menu, 'nav_menu' );
        if ( is_wp_error( $items ) ) { throw new RuntimeException( 'Ortak menü bağlantıları doğrulanamadı.' ); }
        foreach ( $items as $item ) {
            if ( 'post_type' === get_post_meta( $item, '_menu_item_type', true ) && 'page' === get_post_meta( $item, '_menu_item_object', true ) ) {
                $ids[] = (int) get_post_meta( $item, '_menu_item_object_id', true );
            }
        }
    }
    return array_unique( $ids );
}

/** Keep any ancestor of a shared or user-created child reachable. */
function codela_preset_archive_candidates( array $owned, array $protected ): array {
    $candidates = array_filter( $owned, static fn( $post ) => 'publish' === $post->post_status
        && '' === (string) $post->post_password && ! in_array( (int) $post->ID, $protected, true ) );
    do {
        $count = count( $candidates );
        foreach ( $candidates as $id => $post ) {
            $children = get_posts( [ 'post_type' => 'page', 'post_status' => [ 'publish', 'private', 'draft', 'pending', 'future' ],
                'post_parent' => $id, 'fields' => 'ids', 'numberposts' => -1, 'suppress_filters' => true ] );
            foreach ( $children as $child ) {
                if ( ! isset( $candidates[(int) $child] ) ) { unset( $candidates[$id] ); break; }
            }
        }
    } while ( count( $candidates ) !== $count );
    return $candidates;
}

/** Snapshot for compensating rollback; never delete or rewrite page content. */
function codela_preset_set_page_status( $post, string $status, string $marker ): void {
    $id = (int) $post->ID;
    $updated = wp_update_post( [ 'ID' => $id, 'post_status' => $status, 'post_name' => $post->post_name,
        'post_date' => $post->post_date, 'post_date_gmt' => $post->post_date_gmt ], true );
    if ( is_wp_error( $updated ) || ! $updated || $status !== get_post_status( $id )
        || $post->post_name !== get_post_field( 'post_name', $id ) ) {
        throw new RuntimeException( 'Şablon sayfa durumu değiştirilemedi: #' . $id );
    }
    if ( '' === $marker ) { delete_post_meta( $id, '_codela_preset_suspended' ); }
    else { update_post_meta( $id, '_codela_preset_suspended', $marker ); }
    if ( $marker !== get_post_meta( $id, '_codela_preset_suspended', true ) ) {
        throw new RuntimeException( 'Şablon sayfa kaydı doğrulanamadı: #' . $id );
    }
}

function codela_theme_preset_activate( string $preset ): array {
    if ( isset( codela_site_templates()[ $preset ] ) ) {
        codela_site_template_use( $preset );
        return [ 'preset' => $preset, 'home' => home_url( '/' ), 'archived' => 0, 'restored' => 0, 'message' => 'Şablon etkinleştirildi.' ];
    }
    if ( ! in_array( $preset, [ 'agency', 'commerce' ], true ) ) {
        throw new InvalidArgumentException( 'Geçersiz başlangıç şablonu.' );
    }
    if ( 'codela-storefront' !== get_template() ) {
        throw new RuntimeException( 'Codela Storefront etkin değil.' );
    }
    // The same installer lock ensures no administrator can switch the homepage
    // while a different demo is still importing pages.
    $token = codela_theme_demo_lock();
    try {
        return codela_preset_apply_locked( $preset, codela_theme_preset_activation_state( $preset ) );
    } finally {
        codela_theme_demo_unlock( $token );
    }
}

/** Shared transaction, called under the installer lease or explicit activation lease. */
function codela_preset_apply_locked( string $preset, array $state, ?array $install_state = null, ?array $previous_shop = null ): array {
        if ( empty( $state['done'] ) || ! $state['page'] || ! $state['menu'] ) {
            throw new RuntimeException( 'Önce başlangıç şablonunu yükleyin.' );
        }
        $page = get_post( $state['page'] );
        $menu = wp_get_nav_menu_object( $state['menu'] );
        $incoming = codela_preset_owned_pages( $preset, $install_state );
        $other = 'agency' === $preset ? 'commerce' : 'agency';
        $restore = array_filter( $incoming, static fn( $p ) => 'draft' === $p->post_status
            && '' === (string) $p->post_password && $preset === get_post_meta( $p->ID, '_codela_preset_suspended', true ) );
        if ( ! $page || 'page' !== $page->post_type || ( 'publish' !== $page->post_status && ! isset( $restore[$state['page']] ) )
            || '' !== (string) $page->post_password || ! $menu ) {
            throw new RuntimeException( 'Şablonun ana sayfası veya menüsü eksik. İçerikleri kontrol edin.' );
        }
        $previous_front = get_option( 'page_on_front' );
        $previous_reading = get_option( 'show_on_front' );
        $previous_locations = get_theme_mod( 'nav_menu_locations', [] );
        $locations = $previous_locations;
        $locations['primary'] = $state['menu'];
        $protected = codela_preset_protected_pages( $preset, $locations, $install_state );
        if ( null !== $previous_shop ) { $other = 'commerce'; }
        $archive = codela_preset_archive_candidates( $previous_shop ?? codela_preset_owned_pages( $other ), $protected );
        foreach ( $restore + $archive as $id => $record ) {
            if ( ! current_user_can( 'edit_post', $id ) ) { throw new RuntimeException( 'Sayfa düzenleme yetkisi yok: #' . $id ); }
        }
        foreach ( $restore as $id => $record ) {
            if ( $record->post_name !== wp_unique_post_slug( $record->post_name, $id, 'publish', 'page', $record->post_parent ) ) {
                throw new RuntimeException( 'Sayfa adresi başka içerik tarafından kullanılıyor: #' . $id );
            }
        }
        $journal = [];
        try {
            foreach ( $restore as $id => $record ) {
                $journal[$id] = [ $record, $preset ];
                codela_preset_set_page_status( $record, 'publish', '' );
            }
            update_option( 'show_on_front', 'page' );
            update_option( 'page_on_front', $state['page'] );
            set_theme_mod( 'nav_menu_locations', $locations );
            if ( 'page' !== get_option( 'show_on_front' ) || (int) get_option( 'page_on_front' ) !== $state['page']
                || (int) ( get_theme_mod( 'nav_menu_locations', [] )['primary'] ?? 0 ) !== $state['menu'] ) {
                throw new RuntimeException( 'Ana sayfa ve menü ataması doğrulanamadı.' );
            }
            foreach ( $archive as $id => $record ) {
                $journal[$id] = [ $record, (string) get_post_meta( $id, '_codela_preset_suspended', true ) ];
                codela_preset_set_page_status( $record, 'draft', $other );
            }
        } catch ( Throwable $error ) {
            $rollback_failed = [];
            foreach ( array_reverse( $journal, true ) as $id => [ $record, $marker ] ) {
                try { codela_preset_set_page_status( $record, $record->post_status, $marker ); }
                catch ( Throwable $rollback_error ) { $rollback_failed[] = $id; }
            }
            update_option( 'page_on_front', $previous_front );
            update_option( 'show_on_front', $previous_reading );
            set_theme_mod( 'nav_menu_locations', $previous_locations );
            if ( $rollback_failed || (string) get_option( 'page_on_front' ) !== (string) $previous_front
                || get_option( 'show_on_front' ) !== $previous_reading || get_theme_mod( 'nav_menu_locations', [] ) !== $previous_locations ) {
                throw new RuntimeException( 'Şablon geçişi durduruldu; geri alma ayrıca kontrol edilmeli. Sayfalar: ' . implode( ', ', $rollback_failed ), 0, $error );
            }
            throw $error;
        }
        codela_site_template_use( '' ); // The theme's front page was chosen, so nothing stands over it.
        return [ 'preset' => $preset, 'home' => get_permalink( $state['page'] ),
            'archived' => count( $archive ), 'restored' => count( $restore ),
            'message' => 'Şablon etkinleştirildi. Kullanılmayan özel sayfalar korundu.' ];
}

/** Installation verifies all content before the same reversible activation transaction. */
function codela_preset_apply_install_locked( string $preset, array $record, ?array $previous_shop = null ): array {
    $record['done'] = true; // Local verified snapshot; persisted only after success.
    $state = [
        'done' => true,
        'page' => (int) ( 'agency' === $preset ? ( $record['pages']['home'] ?? 0 ) : ( $record['page']['home'] ?? 0 ) ),
        'menu' => (int) ( 'agency' === $preset ? ( $record['menu'] ?? 0 ) : ( $record['menu']['main'] ?? 0 ) ),
    ];
    return codela_preset_apply_locked( $preset, $state, $record, $previous_shop );
}

if ( is_admin() ) {
    add_action( 'wp_ajax_codela_theme_preset_activate', static function() {
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
            wp_send_json_error( [ 'message' => 'POST isteği gerekli.' ], 405 );
        }
        check_ajax_referer( 'codela_theme_demo', 'nonce' );
        foreach ( [ 'manage_options', 'edit_theme_options', 'publish_pages' ] as $cap ) {
            if ( ! current_user_can( $cap ) ) {
                wp_send_json_error( [ 'message' => 'Şablonu seçme yetkiniz yok.' ], 403 );
            }
        }
        $preset = sanitize_key( wp_unslash( $_POST['preset'] ?? '' ) );
        try {
            wp_send_json_success( codela_theme_preset_activate( $preset ) );
        } catch ( Throwable $error ) {
            wp_send_json_error( [ 'message' => $error->getMessage() ], 409 );
        }
    } );
}
