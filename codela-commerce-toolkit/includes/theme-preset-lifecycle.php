<?php
/**
 * Shared preset lifecycle: no database writes during dry-run/preview;
 * explicit, guarded test cleanup only for Codela-owned sample content.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function codela_preset_reset_state( string $preset ): array {
    if ( 'agency' === $preset ) {
        $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    } elseif ( 'commerce' === $preset ) {
        $state = get_option( CODELA_DEMO_STATE, [] );
    } else {
        throw new InvalidArgumentException( 'Bilinmeyen başlangıç şablonu.' );
    }
    return is_array( $state ) ? $state : [];
}

function codela_preset_reset_owned_posts( string $preset ): array {
    $meta_key = 'agency' === $preset ? '_codela_agency_demo_key' : '_codela_demo_key';
    $prefix = 'agency' === $preset ? 'codela-agency-starter:1:' : codela_theme_demo_manifest()['id'] . ':'; // Include earlier demo versions.
    return get_posts( [
        'post_type' => [ 'page', 'product', 'product_variation', 'attachment', 'nav_menu_item' ],
        'post_status' => [ 'publish', 'private', 'future', 'draft', 'pending', 'inherit', 'trash' ],
        'meta_query' => [ [ 'key' => $meta_key, 'value' => $prefix, 'compare' => 'LIKE' ] ],
        'posts_per_page' => 250, 'fields' => 'ids', 'suppress_filters' => true,
    ] );
}

function codela_preset_reset_plan( string $preset ): array {
    $state = codela_preset_reset_state( $preset );
    $owned = [ 'page' => [], 'product' => [], 'product_variation' => [], 'attachment' => [], 'nav_menu_item' => [], 'preview' => [], 'category' => [], 'menu' => [] ];
    $excluded = []; $blocked = [];
    $page_status = [];
    $marked_ids = array_map( 'intval', codela_preset_reset_owned_posts( $preset ) );
    if ( count( $marked_ids ) >= 250 ) {
        $blocked[] = '250 kayıt sınırı aşıldı. Güvenli temizlik için içerikleri ayrıca inceleyin.';
    }
    foreach ( $marked_ids as $id ) {
        $post = get_post( $id );
        if ( ! $post || ! isset( $owned[ $post->post_type ] ) ) { continue; }
        $owned[ $post->post_type ][] = $id;
    }
    if ( 'agency' === $preset ) {
        // Legacy private previews are the only preview rows ever created. The
        // new virtual preview creates no posts/revisions and never enters here.
        $previews = get_posts( [
            'post_type' => 'page', 'post_status' => [ 'private', 'draft', 'trash' ],
            'meta_key' => '_codela_agency_preview_version', 'meta_value' => '3',
            'posts_per_page' => 100, 'fields' => 'ids', 'suppress_filters' => true,
        ] );
        foreach ( $previews as $id ) {
            if ( get_post_meta( $id, '_codela_agency_preview_source', true ) ) {
                $owned['preview'][] = (int) $id;
            }
        }
        foreach ( [ 'home', 'hizmetler', 'hakkimizda', 'iletisim' ] as $key ) {
            $id = (int) ( $state['pages'][ $key ] ?? 0 );
            if ( $id ) {
                $page_status[ $key ] = [
                    'id' => $id,
                    'label' => [ 'home' => 'Ana Sayfa', 'hizmetler' => 'Hizmetler', 'hakkimizda' => 'Hakkımızda', 'iletisim' => 'İletişim' ][ $key ],
                    'status' => in_array( $id, $owned['page'], true ) ? 'codela-owned'
                        : ( get_post( $id ) ? 'preserved-user-page' : 'missing' ),
                ];
                if ( get_post( $id ) && ! in_array( $id, $owned['page'], true ) ) {
                    $excluded[] = 'Sayfa #' . $id . ' korunacak (Codela sahiplik işareti yok).';
                }
            }
        }
        $menu_id = (int) ( $state['menu'] ?? 0 );
        if ( $menu_id ) {
            $menu = wp_get_nav_menu_object( $menu_id );
            if ( $menu && (string) $menu->name === 'Codela Demo — Ajans' ) {
                $items = wp_get_nav_menu_items( $menu_id, [ 'post_status' => 'any' ] );
                $links = is_array( $items ) ? $items : [];
                $state_ids = array_map( 'intval', (array) ( $state['pages'] ?? [] ) );
                $safe = true;
                foreach ( $links as $item ) {
                    if ( 'post_type' !== $item->type || 'page' !== $item->object
                        || ! in_array( (int) $item->object_id, $state_ids, true ) ) { $safe = false; }
                }
                if ( $safe && count( $links ) <= 4 ) {
                    $owned['menu'][] = $menu_id;
                    // The Agency starter may adopt its own unmarked menu items;
                    // delete them only as part of a proven exclusively demo menu.
                    foreach ( $links as $item ) { $owned['nav_menu_item'][] = (int) $item->ID; }
                } else { $excluded[] = 'Ajans menüsü özel bağlantılar içeriyor; korunacak.'; }
            }
        }
    } else {
        $demo = codela_theme_demo_manifest();
        $prefix = $demo['id'] . ':';
        $terms = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false,
            'meta_query' => [ [ 'key' => '_codela_demo_key', 'value' => $prefix, 'compare' => 'LIKE' ] ] ] );
        if ( ! is_wp_error( $terms ) ) {
            foreach ( $terms as $term ) { $owned['category'][] = (int) $term->term_id; }
        }
        $menu_id = (int) ( $state['menu']['main'] ?? 0 );
        if ( $menu_id && str_starts_with( (string) get_term_meta( $menu_id, '_codela_demo_key', true ), $prefix ) ) {
            $items = wp_get_nav_menu_items( $menu_id, [ 'post_status' => 'any' ] );
            $safe = true;
            foreach ( is_array( $items ) ? $items : [] as $item ) {
                if ( ! in_array( (int) $item->ID, $owned['nav_menu_item'], true ) ) { $safe = false; break; }
            }
            if ( $safe ) { $owned['menu'][] = $menu_id; }
            else { $excluded[] = 'E-Ticaret menüsüne kullanıcı bağlantıları eklenmiş; menü korunacak.'; }
        }
        foreach ( [ 'shop', 'cart', 'checkout', 'myaccount' ] as $key ) {
            if ( ! empty( $state['woo'][ $key ] ) ) { $excluded[] = 'WooCommerce ' . $key . ' sayfası korunacak.'; }
        }
    }
    foreach ( $owned as $type => &$ids ) {
        $ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
        sort( $ids, SORT_NUMERIC );
    }
    unset( $ids );
    // Deleting a product involved in orders would corrupt order history.
    if ( 'commerce' === $preset ) {
        global $wpdb;
        foreach ( array_merge( $owned['product'], $owned['product_variation'] ) as $id ) {
            $order_ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT DISTINCT oi.order_id FROM {$wpdb->prefix}woocommerce_order_itemmeta AS im
                 INNER JOIN {$wpdb->prefix}woocommerce_order_items AS oi ON oi.order_item_id = im.order_item_id
                 WHERE im.meta_key IN ('_product_id','_variation_id') AND im.meta_value = %d LIMIT 20", $id ) );
            foreach ( $order_ids as $order_id ) {
                // Woo's object factory can return a deleted order from a
                // request-local cache. Test the persistent order stores instead.
                $exists = (bool) $wpdb->get_var( $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts}
                     WHERE ID = %d AND post_type IN ('shop_order','shop_order_refund') LIMIT 1", (int) $order_id ) );
                $orders_table = $wpdb->prefix . 'wc_orders';
                $has_hpos = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $orders_table ) ) );
                if ( ! $exists && $has_hpos ) {
                    $exists = (bool) $wpdb->get_var( $wpdb->prepare(
                        "SELECT id FROM {$orders_table} WHERE id = %d LIMIT 1", (int) $order_id ) );
                }
                if ( $exists ) {
                    $blocked[] = 'Örnek ürün #' . $id . ' gerçek bir siparişte kullanılıyor; temiz kurulum engellendi.';
                    break;
                }
            }
        }
        foreach ( $owned['category'] as $id ) {
            $all = get_objects_in_term( $id, 'product_cat' );
            if ( ! is_wp_error( $all ) && array_diff( array_map( 'intval', $all ), $owned['product'] ) ) {
                $blocked[] = 'Örnek kategori #' . $id . ' gerçek ürünler tarafından kullanılıyor.';
            }
        }
        foreach ( $owned['attachment'] as $id ) {
            $external = get_posts( [ 'post_type' => 'any', 'post_status' => 'any',
                'meta_key' => '_thumbnail_id', 'meta_value' => (string) $id,
                'posts_per_page' => 100, 'fields' => 'ids', 'suppress_filters' => true ] );
            if ( array_diff( array_map( 'intval', $external ), array_merge( $owned['product'], $owned['page'] ) ) ) {
                $blocked[] = 'Örnek görsel #' . $id . ' başka bir içerikte kullanılıyor.';
            }
            $links = $wpdb->get_var( $wpdb->prepare(
                "SELECT 1 FROM {$wpdb->termmeta} WHERE meta_key = 'thumbnail_id' AND meta_value = %d
                 AND term_id NOT IN (" . implode( ',', array_map( 'intval', $owned['category'] ?: [ 0 ] ) ) . ") LIMIT 1", $id ) );
            if ( $links ) { $blocked[] = 'Örnek görsel #' . $id . ' başka bir kategoride kullanılıyor.'; }
            $gallery = $wpdb->get_var( $wpdb->prepare(
                "SELECT 1 FROM {$wpdb->postmeta}
                 WHERE meta_key = '_product_image_gallery' AND FIND_IN_SET(%s, meta_value)
                 AND post_id NOT IN (" . implode( ',', array_map( 'intval', $owned['product'] ?: [ 0 ] ) ) . ") LIMIT 1", (string) $id ) );
            if ( $gallery ) { $blocked[] = 'Örnek görsel #' . $id . ' başka bir ürün galerisinde kullanılıyor.'; }
            $url = wp_get_attachment_url( $id );
            $unowned_content = $wpdb->get_var( $wpdb->prepare(
                "SELECT 1 FROM {$wpdb->posts}
                 WHERE post_type NOT IN ('revision', 'attachment')
                 AND post_status NOT IN ('trash', 'auto-draft')
                 AND ID NOT IN (" . implode( ',', array_map( 'intval', array_merge( $owned['page'], $owned['product'] ) ?: [ 0 ] ) ) . ")
                 AND (post_content LIKE %s OR post_content LIKE %s) LIMIT 1",
                '%' . $wpdb->esc_like( 'wp-image-' . $id ) . '%',
                $url ? '%' . $wpdb->esc_like( $url ) . '%' : '__codela_no_media_url__'
            ) );
            $attachment = get_post( $id );
            $parent = $attachment ? (int) $attachment->post_parent : 0;
            if ( $unowned_content || ( $parent && ! in_array( $parent, array_merge( $owned['product'], $owned['page'] ), true ) ) ) {
                $blocked[] = 'Örnek görsel #' . $id . ' kullanıcı içeriklerinde kullanılıyor.';
            }
        }
    }
    $counts = array_map( 'count', $owned );
    return [ 'preset' => $preset, 'installed' => ! empty( $state ), 'active' => codela_theme_preset_is_active( $preset ),
        'counts' => $counts, 'owned' => $owned, 'pages' => array_values( $page_status ),
        'excluded' => $excluded, 'blocked' => array_values( array_unique( $blocked ) ),
        'total' => array_sum( $counts ) ];
}

/** Stateless confirmation prevents a stale dry-run from deleting changed data. */
function codela_preset_reset_signature( array $plan ): string {
    return hash_hmac( 'sha256', wp_json_encode( [
        $plan['preset'], $plan['owned'], $plan['excluded'], $plan['blocked'],
        $plan['active'], get_option( 'page_on_front' ),
        get_theme_mod( 'nav_menu_locations', [] ),
    ] ), wp_salt( 'nonce' ) );
}

function codela_preset_reset_assignments( string $preset, array $state ): void {
    $pages = 'agency' === $preset ? (array) ( $state['pages'] ?? [] ) : (array) ( $state['page'] ?? [] );
    $front = (int) get_option( 'page_on_front' );
    if ( ! codela_theme_preset_is_active( $preset ) && ! in_array( $front, array_map( 'intval', $pages ), true ) ) { return; }
    $other = 'agency' === $preset ? 'commerce' : 'agency';
    $other_state = codela_theme_preset_activation_state( $other );
    $other_page = ! empty( $other_state['done'] ) ? get_post( $other_state['page'] ) : null;
    $other_menu = ! empty( $other_state['menu'] ) ? wp_get_nav_menu_object( $other_state['menu'] ) : null;
    $fallback_public = $other_page && 'publish' === $other_page->post_status
        && '' === (string) $other_page->post_password && $other_menu;
    if ( $fallback_public ) {
        update_option( 'show_on_front', 'page' );
        update_option( 'page_on_front', (int) $other_page->ID );
    } else {
        update_option( 'show_on_front', 'posts' );
        update_option( 'page_on_front', 0 );
    }
    $locations = get_theme_mod( 'nav_menu_locations', [] );
    $current_menu = 'agency' === $preset ? (int) ( $state['menu'] ?? 0 ) : (int) ( $state['menu']['main'] ?? 0 );
    if ( (int) ( $locations['primary'] ?? 0 ) === $current_menu ) {
        if ( $fallback_public ) { $locations['primary'] = (int) $other_state['menu']; }
        else { unset( $locations['primary'] ); }
        set_theme_mod( 'nav_menu_locations', $locations );
    }
}

/** The destructive path is never called from page load, preview, or install. */
function codela_preset_reset_execute( string $preset, string $mode, string $signature ): array {
    if ( ! in_array( $mode, [ 'assignments', 'test' ], true ) ) {
        throw new InvalidArgumentException( 'Geçersiz sıfırlama türü.' );
    }
    if ( 'codela-storefront' !== get_template() ) {
        throw new RuntimeException( 'Sıfırlama için Codela Storefront teması gerekli.' );
    }
    $lock = codela_theme_demo_lock();
    try {
        $plan = codela_preset_reset_plan( $preset );
        if ( ! hash_equals( codela_preset_reset_signature( $plan ), $signature ) ) {
            throw new RuntimeException( 'İçerikler kontrol sonrasında değişmiş. Önce tekrar analiz edin.' );
        }
        if ( 'test' === $mode && 'commerce' === $preset && ! function_exists( 'wc_get_product' ) ) {
            throw new RuntimeException( 'E-Ticaret test verilerini temizlemek için WooCommerce etkin olmalı.' );
        }
        if ( 'test' === $mode && $plan['blocked'] ) {
            throw new RuntimeException( implode( ' ', $plan['blocked'] ) );
        }
        $state = codela_preset_reset_state( $preset );
        codela_preset_reset_assignments( $preset, $state );
        if ( 'test' === $mode ) {
            foreach ( [ 'nav_menu_item', 'preview', 'page', 'product_variation', 'product' ] as $type ) {
                foreach ( $plan['owned'][ $type ] as $id ) {
                    if ( 'product' === $type || 'product_variation' === $type ) {
                        $product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : null;
                        if ( $product ) { $product->delete( true ); continue; }
                    }
                    wp_delete_post( $id, true );
                }
            }
            foreach ( $plan['owned']['menu'] as $id ) { wp_delete_nav_menu( $id ); }
            foreach ( $plan['owned']['category'] as $id ) { wp_delete_term( $id, 'product_cat' ); }
            foreach ( $plan['owned']['attachment'] as $id ) { wp_delete_attachment( $id, true ); }
            // A failed deletion is an incomplete cleanup. Retain the installer
            // journal so a retry can reconcile remaining Codela-owned rows.
            foreach ( [ 'nav_menu_item', 'preview', 'page', 'product_variation', 'product', 'attachment' ] as $type ) {
                foreach ( $plan['owned'][ $type ] as $id ) {
                    if ( get_post( $id ) ) {
                        throw new RuntimeException( 'Test içeriği #' . $id . ' silinemedi; kurulum kaydı korundu.' );
                    }
                }
            }
            foreach ( $plan['owned']['category'] as $id ) {
                if ( term_exists( $id, 'product_cat' ) ) {
                    throw new RuntimeException( 'Test kategorisi #' . $id . ' silinemedi; kurulum kaydı korundu.' );
                }
            }
            // A new setup must not accidentally inherit an old recorded cursor
            // or continue a partially deleted sample import.
            if ( 'agency' === $preset ) {
                delete_option( CODELA_AGENCY_DEMO_STATE );
                foreach ( [ 'codela_agency_refresh_v2', 'codela_agency_refresh_v3',
                    'codela_agency_refresh_v4', 'codela_agency_legacy_migrated_v1', 'codela_agency_home_reconciled_v1' ] as $key ) {
                    delete_option( $key );
                }
            } else { delete_option( CODELA_DEMO_STATE ); }
        }
        return [ 'message' => 'test' === $mode
            ? 'Şablonun doğrulanmış test içerikleri temizlendi. Yeni kuruluma hazır.'
            : 'Şablonun ana sayfa ve menü ataması sıfırlandı; içerikler korundu.',
            'preset' => $preset, 'mode' => $mode, 'counts' => $plan['counts'],
            'excluded' => $plan['excluded'] ];
    } finally { codela_theme_demo_unlock( $lock ); }
}

if ( is_admin() ) {
    add_action( 'wp_ajax_codela_preset_reset', static function() {
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' )
            || ! check_ajax_referer( 'codela_theme_demo', 'nonce', false )
            || ! current_user_can( 'manage_options' )
            || ! current_user_can( 'edit_theme_options' )
            || ! current_user_can( 'publish_pages' )
            || is_multisite() ) {
            wp_send_json_error( [ 'message' => 'Sıfırlama yetkisi veya güvenlik doğrulaması eksik.' ], 403 );
        }
        $preset = sanitize_key( wp_unslash( $_POST['preset'] ?? '' ) );
        $op = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
        if ( ! in_array( $preset, [ 'agency', 'commerce' ], true )
            || ! in_array( $op, [ 'plan', 'execute' ], true ) ) {
            wp_send_json_error( [ 'message' => 'Geçersiz şablon veya işlem.' ], 400 );
        }
        if ( 'commerce' === $preset && ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( [ 'message' => 'Mağaza verilerini yönetme yetkisi gerekli.' ], 403 );
        }
        try {
            if ( 'plan' === $op ) {
                $plan = codela_preset_reset_plan( $preset );
                $plan['signature'] = codela_preset_reset_signature( $plan );
                unset( $plan['owned'] );
                wp_send_json_success( $plan );
            }
            $mode = sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) );
            $confirmation = sanitize_text_field( wp_unslash( $_POST['confirmation'] ?? '' ) );
            if ( 'SIFIRLA' !== $confirmation ) {
                wp_send_json_error( [ 'message' => 'Onay için SIFIRLA yazın.' ], 422 );
            }
            $signature = sanitize_text_field( wp_unslash( $_POST['signature'] ?? '' ) );
            wp_send_json_success( codela_preset_reset_execute( $preset, $mode, $signature ) );
        } catch ( Throwable $error ) {
            wp_send_json_error( [ 'message' => $error->getMessage() ], 409 );
        }
    } );
}
