<?php
/**
 * Agency Client Portal: private project records + customer-scoped actions.
 *
 * Deliberately isolated from WooCommerce's login, quick PIN, Google OAuth,
 * existing account endpoints, checkout and order state. No seed data.
 *
 * @package CodelaCommerceToolkit
 */
namespace Codela\ClientPortal;

if ( ! defined( 'ABSPATH' ) ) { exit; }

const VERSION = '1.0.0';
const PROJECT = 'cdl_client_project';
const DELIVERY = 'cdl_client_delivery';
const REQUEST = 'cdl_client_request';
const EVENT = 'cdl_client_event';

function enabled(): bool {
    // The selected starter template does not own customer account modules.
    // A single Theme > My Account switch controls Projects in every template.
    $settings = function_exists( 'codela_theme_settings' )
        ? codela_theme_settings() : get_option( 'codela_theme_settings', [] );
    $settings = is_array( $settings ) ? $settings : [];
    if ( 'codela-storefront' === get_template() && array_key_exists( 'account_projects_enabled', $settings ) ) {
        return true === $settings['account_projects_enabled'];
    }
    // Backward-compatible behavior until the Theme settings migration runs.
    $value = get_option( 'codela_client_portal_enabled', 'auto' );
    if ( 'on' === $value ) { return true; }
    if ( 'off' === $value ) { return false; }
    return 'codela-storefront' === get_template()
        && 'agency' === ( $settings['site_experience'] ?? 'commerce' );
}

function register_types(): void {
    $caps = [
        'edit_post' => 'manage_options', 'read_post' => 'manage_options',
        'delete_post' => 'manage_options', 'edit_posts' => 'manage_options',
        'edit_others_posts' => 'manage_options', 'publish_posts' => 'manage_options',
        'read_private_posts' => 'manage_options', 'delete_posts' => 'manage_options',
        'delete_private_posts' => 'manage_options', 'delete_published_posts' => 'manage_options',
        'delete_others_posts' => 'manage_options', 'edit_private_posts' => 'manage_options',
        'edit_published_posts' => 'manage_options', 'create_posts' => 'manage_options',
    ];
    foreach ( [
        PROJECT => 'Projeler', DELIVERY => 'Teslimatlar',
        REQUEST => 'Talepler', EVENT => 'İşlem Kayıtları',
    ] as $type => $label ) {
        register_post_type( $type, [
            'labels' => [ 'name' => $label, 'singular_name' => rtrim( $label, 'lar' ), 'add_new_item' => 'Yeni Kayıt', 'edit_item' => 'Kaydı Düzenle' ],
            'public' => false, 'publicly_queryable' => false, 'show_in_rest' => false,
            'exclude_from_search' => true, 'show_ui' => false,
            'show_in_menu' => false,
            'supports' => [ 'title', 'editor' ], 'capabilities' => $caps,
            'map_meta_cap' => false,
            'rewrite' => false, 'query_var' => false,
        ] );
    }
}
add_action( 'init', __NAMESPACE__ . '\\register_types', 12 );

/** WooCommerce must own the registered endpoint, not an independent WP route. */
function account_query_vars( array $vars ): array {
    if ( enabled() ) { $vars['projelerim'] = 'projelerim'; }
    return $vars;
}
add_filter( 'woocommerce_get_query_vars', __NAMESPACE__ . '\\account_query_vars', 5 );

function ensure_rewrite(): void {
    if ( ! enabled() || ! current_user_can( 'manage_options' ) ) { return; }
    $key = 'codela_client_portal_rewrite_v1';
    if ( get_option( $key ) !== 'ready' ) {
        flush_rewrite_rules( false );
        update_option( $key, 'ready', false );
    }
}
add_action( 'admin_init', __NAMESPACE__ . '\\ensure_rewrite', 30 );

function customer_id( int $project ): int {
    return (int) get_post_meta( $project, '_cdl_portal_customer', true );
}
function can_view( int $project, int $user = 0 ): bool {
    if ( ! enabled() || $project <= 0 ) { return false; }
    $post = get_post( $project );
    if ( ! $post || PROJECT !== $post->post_type || 'publish' !== $post->post_status ) { return false; }
    if ( current_user_can( 'manage_options' ) ) { return true; }
    $user = $user ?: get_current_user_id();
    return $user > 0 && customer_id( $project ) === $user;
}
function project_list(): array {
    $user = get_current_user_id();
    if ( $user < 1 || ! enabled() ) { return []; }
    $args = [ 'post_type' => PROJECT, 'post_status' => 'publish', 'numberposts' => 100,
        'orderby' => 'modified', 'order' => 'DESC', 'suppress_filters' => false ];
    if ( ! current_user_can( 'manage_options' ) ) {
        $args['meta_query'] = [ [ 'key' => '_cdl_portal_customer', 'value' => $user, 'compare' => '=', 'type' => 'NUMERIC' ] ];
    }
    return array_values( array_filter( get_posts( $args ), static function ( $p ): bool { return can_view( (int) $p->ID ); } ) );
}
function children( string $type, int $project, int $limit = 100 ): array {
    return get_posts( [ 'post_type' => $type, 'post_status' => 'publish',
        'post_parent' => $project, 'numberposts' => $limit,
        'orderby' => 'date', 'order' => 'DESC' ] );
}
function phase( int $project ): string {
    $phase = (string) get_post_meta( $project, '_cdl_portal_phase', true );
    return in_array( $phase, [ 'discovery', 'design', 'development', 'launch' ], true ) ? $phase : 'discovery';
}
function phase_label( string $phase ): string {
    return [ 'discovery' => 'Keşif', 'design' => 'Tasarım',
        'development' => 'Geliştirme', 'launch' => 'Yayın' ][ $phase ] ?? 'Keşif';
}
function percent( int $project ): int {
    return max( 0, min( 100, (int) get_post_meta( $project, '_cdl_portal_percent', true ) ) );
}
function project_status( int $project ): string {
    $s = (string) get_post_meta( $project, '_cdl_portal_status', true );
    return in_array( $s, [ 'active', 'paused', 'complete' ], true ) ? $s : 'active';
}
function status_label( string $s ): string {
    return [ 'active' => 'Aktif Proje', 'paused' => 'Beklemede', 'complete' => 'Tamamlandı' ][ $s ] ?? 'Aktif Proje';
}
function delivery_status( int $id ): string {
    $s = (string) get_post_meta( $id, '_cdl_portal_delivery_status', true );
    return in_array( $s, [ 'pending', 'revision', 'approved' ], true ) ? $s : 'pending';
}
function request_status( int $id ): string {
    $s = (string) get_post_meta( $id, '_cdl_portal_request_status', true );
    return in_array( $s, [ 'open', 'review', 'done' ], true ) ? $s : 'open';
}
function event( int $project, string $action, string $detail = '' ): void {
    $id = wp_insert_post( [
        'post_type' => EVENT, 'post_status' => 'publish', 'post_parent' => $project,
        'post_title' => sanitize_text_field( $action ), 'post_content' => sanitize_textarea_field( $detail ),
        'post_author' => get_current_user_id(),
    ], true );
    if ( ! is_wp_error( $id ) ) {
        update_post_meta( (int) $id, '_cdl_portal_actor', get_current_user_id() );
    }
}
function url( int $project = 0 ): string {
    $base = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'projelerim' ) : '';
    if ( ! $base && function_exists( 'codela_account_url' ) ) {
        $base = codela_account_url();
    }
    // No fabricated account route when commerce is unavailable.
    if ( ! $base ) { return ''; }
    return $project ? add_query_arg( 'project', $project, $base ) : $base;
}
/**
 * Internal server-to-server contract for a validated public project request.
 * No account is created or inferred from a visitor's email address.
 * The existing admin-only request post type owns the record and its lifecycle.
 */
function store_project_quote( string $name, string $contact, string $body ): int {
    return store_public_quote( $name, $contact, $body, enabled() ? get_current_user_id() : 0 );
}
function store_public_quote( string $name, string $contact, string $body, int $customer = 0 ): int {
    // Only the authenticated server session may own a new request; never match by email.
    $customer = $customer > 0 && $customer === get_current_user_id() && enabled() ? $customer : 0;
    $kind = $customer ? 'brief' : 'quote';
    $name = sanitize_text_field( $name );
    $contact = sanitize_text_field( $contact );
    $body = sanitize_textarea_field( $body );
    $digits = preg_replace( '/\D+/', '', $contact );
    $email = is_email( $contact ) ? strtolower( sanitize_email( $contact ) ) : '';
    $phone = preg_match( '/^\+?[0-9 ()-]{10,30}$/D', $contact ) && strlen( $digits ) >= 10 && strlen( $digits ) <= 15;
    if ( strlen( $name ) < 2 || strlen( $name ) > 480 || ( ! $email && ! $phone ) || ! $body || strlen( $body ) > 40000 ) { return 0; }
    $id = wp_insert_post( wp_slash( [
        'post_type' => REQUEST, 'post_status' => 'publish', 'post_parent' => 0,
        'post_title' => $customer ? 'Yeni proje başvurusu' : 'Yeni teklif talebi',
        'post_content' => "Ad / Marka: " . $name . "\nİletişim: " . $contact . "\n\n" . $body,
        'comment_status' => 'closed', 'ping_status' => 'closed',
        'meta_input' => [
            '_cdl_portal_kind' => $kind, '_cdl_portal_customer' => $customer,
            '_cdl_portal_request_status' => 'open', '_cdl_portal_quote_email' => $email,
        ],
    ] ), true );
    if ( is_wp_error( $id ) || ! $id ) { return 0; }
    if ( $kind !== get_post_meta( $id, '_cdl_portal_kind', true ) || $customer !== (int) get_post_meta( $id, '_cdl_portal_customer', true ) || $email !== (string) get_post_meta( $id, '_cdl_portal_quote_email', true ) ) {
        wp_delete_post( $id, true ); return 0;
    }
    request_event( 'request_created', (int) $id );
    return (int) $id;
}

/** Request conversations use the existing private event records; no public comments. */
function can_view_request( int $id ): bool {
    $request = get_post( $id );
    if ( ! $request || REQUEST !== $request->post_type || 'publish' !== $request->post_status ) { return false; }
    if ( current_user_can( 'manage_options' ) ) { return true; }
    $user = get_current_user_id();
    if ( ! enabled() || $user <= 0 || $user !== (int) get_post_meta( $id, '_cdl_portal_customer', true ) ) { return false; }
    return $request->post_parent ? can_view( (int) $request->post_parent ) : can_view_brief( $id );
}
function request_messages( int $id ): array {
    if ( ! can_view_request( $id ) ) { return []; }
    return get_posts( [ 'post_type' => EVENT, 'post_status' => 'publish', 'post_parent' => $id,
        'numberposts' => 100, 'orderby' => 'date', 'order' => 'DESC',
        'meta_query' => [ [ 'key' => '_cdl_portal_message', 'value' => '1' ] ] ] );
}
function request_event( string $event, int $id, array $context = [] ): void {
    // Optional integrations must not turn an already committed request into a failed submission.
    try {
        if ( 'request_created' === $event && function_exists( 'do_action' ) ) { do_action( 'codela_store_app_news', 'request', $id ); }
    } catch ( \Throwable $error ) {
        error_log( '[Codela Portal] Request news failed #' . $id . ' (' . get_class( $error ) . ')' );
    }
    try {
        if ( function_exists( 'codela_log' ) ) {
            \codela_log( 'client-portal', $event, $id, [ 'title' => 'Proje talebi', 'status' => request_status( $id ), 'object_type' => 'client_request' ] + $context );
        }
    } catch ( \Throwable $error ) {
        error_log( '[Codela Portal] Request event log failed: ' . $event . ' #' . $id . ' (' . get_class( $error ) . ')' );
    }
    // Only non-personal identifiers and status are offered to optional Canvas integrations.
    try {
        if ( function_exists( 'codela_webhooks_dispatch' ) ) {
            \codela_webhooks_dispatch( 'portal.' . $event, [ 'request' => [ 'id' => $id, 'status' => request_status( $id ), 'project_id' => (int) get_post_field( 'post_parent', $id ) ] ] );
        }
    } catch ( \Throwable $error ) {
        error_log( '[Codela Portal] Request event dispatch failed: ' . $event . ' #' . $id . ' (' . get_class( $error ) . ')' );
    }
}
function add_request_message( int $id, string $body ): int {
    if ( ! can_view_request( $id ) || 'done' === request_status( $id ) ) { return 0; }
    $body = sanitize_textarea_field( $body );
    if ( '' === $body || strlen( $body ) > 12000 ) { return 0; }
    $admin = current_user_can( 'manage_options' );
    $request = get_post( $id );
    $customer = (int) get_post_meta( $id, '_cdl_portal_customer', true );
    // Guest quotes have no authenticated conversation recipient.
    if ( ! $customer || ! get_userdata( $customer ) || ( $request->post_parent && $customer !== customer_id( (int) $request->post_parent ) ) ) { return 0; }
    $message = wp_insert_post( wp_slash( [ 'post_type' => EVENT, 'post_status' => 'publish', 'post_parent' => $id,
        'post_title' => $admin ? 'Ekip' : 'Müşteri', 'post_content' => $body, 'post_author' => get_current_user_id(),
        'meta_input' => [ '_cdl_portal_message' => '1', '_cdl_portal_actor' => get_current_user_id(), '_cdl_portal_message_role' => $admin ? 'team' : 'customer' ] ] ), true );
    if ( is_wp_error( $message ) || ! $message ) { return 0; }
    update_post_meta( $id, '_cdl_portal_request_status', $admin ? 'review' : 'open' );
    request_event( 'request_replied', $id );
    if ( $admin ) {
        $user = get_userdata( $customer );
        if ( $user && is_email( $user->user_email ) ) { wp_mail( $user->user_email, 'Codela · Yeni talep yanıtı', 'Proje talebiniz güncellendi. Hesabınıza giriş yaparak yanıtı okuyabilirsiniz.' ); }
    } else {
        notify_admin( 'Yeni talep yanıtı', 'Talep #' . $id . ' güncellendi. Codela Brain üzerinden inceleyebilirsiniz.' );
    }
    return (int) $message;
}
function customer_reply(): void {
    $id = absint( $_POST['request_id'] ?? 0 );
    require_customer_nonce( 'cdl_portal_reply_' . $id );
    if ( ! can_view_request( $id ) ) { wp_die( 'Yetkisiz işlem', '', [ 'response' => 403 ] ); }
    $record = get_post( $id );
    $target = $record->post_parent ? url( (int) $record->post_parent ) : add_query_arg( 'brief', $id, url() );
    $success = throttle( 'reply' ) && add_request_message( $id, wp_unslash( (string) ( $_POST['message'] ?? '' ) ) );
    wp_safe_redirect( add_query_arg( 'portal_notice', $success ? 'request_saved' : 'invalid', $target ) ); exit;
}
add_action( 'admin_post_cdl_portal_reply', __NAMESPACE__ . '\\customer_reply' );
add_filter( 'codela_canvas_registered_events', static function ( array $groups ): array {
    $groups[] = [ 'key' => 'portal', 'label' => 'Projeler', 'icon' => 'inbox', 'events' => [
        [ 'key' => 'portal.request_created', 'label' => 'Yeni proje talebi', 'description' => 'Yeni başvuru veya revizyon kaydı oluşturuldu.' ],
        [ 'key' => 'portal.request_replied', 'label' => 'Talep yanıtlandı', 'description' => 'Müşteri veya ekip bir yanıt ekledi.' ],
        [ 'key' => 'portal.request_status_changed', 'label' => 'Talep durumu değişti', 'description' => 'Talep inceleme veya tamamlanma durumuna geçti.' ],
    ] ];
    return $groups;
} );

add_action( 'before_delete_post', static function ( int $id, $post ): void {
    if ( REQUEST !== $post->post_type ) { return; }
    do {
        $rows = get_posts( [ 'post_type' => EVENT, 'post_status' => 'any', 'post_parent' => $id, 'numberposts' => 50, 'fields' => 'ids' ] );
        foreach ( $rows as $row ) { if ( ! wp_delete_post( (int) $row, true ) ) { return; } }
    } while ( count( $rows ) === 50 );
}, 10, 2 );

function quote_privacy_records( string $email, int $page ): array {
    if ( ! is_email( $email ) ) { return []; }
    return get_posts( [
        'post_type' => REQUEST, 'post_status' => [ 'publish', 'private', 'draft', 'pending', 'trash' ],
        'numberposts' => 50, 'offset' => max( 0, $page - 1 ) * 50, 'orderby' => 'ID', 'order' => 'ASC',
        'meta_query' => [
            [ 'key' => '_cdl_portal_kind', 'value' => [ 'quote', 'brief' ], 'compare' => 'IN' ],
            [ 'key' => '_cdl_portal_quote_email', 'value' => strtolower( sanitize_email( $email ) ) ],
        ],
    ] );
}
add_filter( 'wp_privacy_personal_data_exporters', static function( array $exporters ): array {
    $exporters['codela-public-quotes'] = [
        'exporter_friendly_name' => 'Codela teklif talepleri',
        'callback' => static function( string $email, int $page = 1 ): array {
            $posts = quote_privacy_records( $email, $page ); $data = [];
            foreach ( $posts as $post ) {
                $data[] = [ 'group_id' => 'codela-public-quotes', 'group_label' => 'Codela teklif talepleri', 'item_id' => 'quote-' . $post->ID,
                    'data' => [ [ 'name' => 'Talep', 'value' => $post->post_content ], [ 'name' => 'Tarih', 'value' => $post->post_date ] ] ];
            }
            return [ 'data' => $data, 'done' => count( $posts ) < 50 ];
        },
    ];
    return $exporters;
} );
add_filter( 'wp_privacy_personal_data_erasers', static function( array $erasers ): array {
    $erasers['codela-public-quotes'] = [
        'eraser_friendly_name' => 'Codela teklif talepleri',
        'callback' => static function( string $email, int $page = 1 ): array {
            // Always fetch the first remaining page after deletion.
            $posts = quote_privacy_records( $email, 1 ); $removed = false; $retained = false;
            foreach ( $posts as $post ) {
                if ( wp_delete_post( $post->ID, true ) ) { $removed = true; } else { $retained = true; }
            }
            return [ 'items_removed' => $removed, 'items_retained' => $retained,
                'messages' => $retained ? [ 'Bazı teklif talepleri silinemedi; yönetici kontrolü gerekiyor.' ] : [],
                'done' => $retained || count( $posts ) < 50 ];
        },
    ];
    return $erasers;
} );
function can_view_brief( int $id ): bool {
    $p = get_post( $id );
    $customer = get_current_user_id();
    return enabled() && $customer > 0 && $p && REQUEST === $p->post_type && 'publish' === $p->post_status
        && 0 === (int) $p->post_parent && 'brief' === get_post_meta( $id, '_cdl_portal_kind', true )
        && $customer === (int) get_post_meta( $id, '_cdl_portal_customer', true );
}
function customer_briefs(): array {
    if ( ! get_current_user_id() ) { return []; }
    return get_posts( [ 'post_type' => REQUEST, 'post_status' => 'publish',
        'numberposts' => 20, 'post_parent' => 0,
        'meta_query' => [
            [ 'key' => '_cdl_portal_customer', 'value' => get_current_user_id(), 'type' => 'NUMERIC', 'compare' => '=' ],
            [ 'key' => '_cdl_portal_kind', 'value' => 'brief' ],
        ],
        'orderby' => 'date', 'order' => 'DESC' ] );
}

/** REST data is a secondary integration surface. Server HTML is authoritative. */
function rest_routes(): void {
    register_rest_route( 'codela-portal/v1', '/projects', [
        'methods' => 'GET',
        'permission_callback' => static function (): bool { return enabled() && is_user_logged_in(); },
        'callback' => static function ( $request ) {
            nocache_headers();
            $out = [];
            foreach ( project_list() as $p ) {
                $out[] = [ 'id' => (int) $p->ID, 'title' => $p->post_title,
                    'phase' => phase_label( phase( (int) $p->ID ) ),
                    'percent' => percent( (int) $p->ID ),
                    'status' => status_label( project_status( (int) $p->ID ) ), 'url' => url( (int) $p->ID ) ];
            }
            return rest_ensure_response( $out );
        },
    ] );
    register_rest_route( 'codela-portal/v1', '/projects/(?P<id>[0-9]+)', [
        'methods' => 'GET',
        'permission_callback' => static function ( $r ): bool { return can_view( (int) $r['id'] ); },
        'callback' => static function ( $r ) {
            nocache_headers();
            $id = (int) $r['id']; $p = get_post( $id );
            $deliveries = [];
            foreach ( children( DELIVERY, $id ) as $d ) {
                $deliveries[] = [ 'id' => (int) $d->ID, 'title' => $d->post_title,
                    'status' => delivery_status( (int) $d->ID ),
                    'version' => (string) get_post_meta( $d->ID, '_cdl_portal_version', true ) ];
            }
            return rest_ensure_response( [ 'id' => $id, 'title' => $p->post_title,
                'phase' => phase_label( phase( $id ) ), 'percent' => percent( $id ),
                'deliveries' => $deliveries ] );
        },
    ] );
}
add_action( 'rest_api_init', __NAMESPACE__ . '\\rest_routes' );

/** Existing Woo identity/session remains the sole authentication authority. */
function menu_items( array $items ): array {
    if ( ! enabled() ) { return $items; }
    $out = [];
    foreach ( $items as $key => $label ) {
        if ( 'dashboard' === $key ) { $out['projelerim'] = 'Projelerim'; }
        $out[ $key ] = $label;
    }
    if ( ! isset( $out['projelerim'] ) ) { $out = [ 'projelerim' => 'Projelerim' ] + $out; }
    return $out;
}
add_filter( 'woocommerce_account_menu_items', __NAMESPACE__ . '\\menu_items', 35 );

/** Agency visitors land directly on projects after the existing Woo/quick login. */
function dashboard_context(): bool {
    if ( ! enabled() || ! is_user_logged_in() || ! function_exists( 'is_account_page' )
        || ! is_account_page() || ! function_exists( 'is_wc_endpoint_url' )
        || is_wc_endpoint_url() ) { return false; }
    if ( function_exists( 'WC' ) && WC()->query && WC()->query->get_current_endpoint() ) { return false; }
    global $wp;
    foreach ( (array) ( $wp->query_vars ?? [] ) as $key => $_value ) {
        $key = sanitize_key( (string) $key );
        if ( $key && 'pagename' !== $key
            && false !== has_action( 'woocommerce_account_' . $key . '_endpoint' ) ) { return false; }
    }
    return true;
}
function mount_dashboard(): void {
    if ( ! dashboard_context() ) { return; }
    // Executed after MyAccountLayout's priority-20 dashboard registration.
    // Do not change login state, Woo endpoint handling or other account routes.
    remove_action( 'woocommerce_account_content', 'woocommerce_account_content', 10 );
    if ( class_exists( '\\Codela\\Includes\\MyAccountLayout' ) ) {
        remove_action( 'woocommerce_account_content', [ '\\Codela\\Includes\\MyAccountLayout', 'render_dashboard' ], 10 );
    }
    add_action( 'woocommerce_account_content', __NAMESPACE__ . '\\render_endpoint', 10 );
}
add_action( 'wp', __NAMESPACE__ . '\\mount_dashboard', 90 );

function portal_context(): bool {
    if ( ! enabled() || ! is_user_logged_in() ) { return false; }
    return function_exists( 'is_account_page' ) && is_account_page()
        && ( dashboard_context() || ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'projelerim' ) ) );
}
function protect_page(): void {
    if ( ! portal_context() ) { return; }
    if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
    nocache_headers();
}
add_action( 'template_redirect', __NAMESPACE__ . '\\protect_page', 2 );
function assets(): void {
    if ( ! portal_context() ) { return; }
    $root = CODELA_PLUGIN_DIR . 'assets/';
    \codela_agency_materials_enqueue();
    wp_enqueue_style( 'codela-client-portal', CODELA_PLUGIN_URL . 'assets/css/codela-client-portal.css', [ 'codela-agency-materials' ], VERSION . '.' . filemtime( $root . 'css/codela-client-portal.css' ) );
    wp_enqueue_script( 'codela-client-portal', CODELA_PLUGIN_URL . 'assets/js/codela-client-portal.js', [], VERSION . '.' . filemtime( $root . 'js/codela-client-portal.js' ), true );
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\assets', 101 );

/** The privileged Brain is a separate private document, not a public snapshot
 * destination. Opt out before native pageswap, also on legacy Storefront
 * versions that opt in when an account page is mapped to the site root.
 * Ordinary customer navigation and same-document transitions remain unchanged.
 */
function private_workspace_document_boundary(): void {
    if ( ! portal_context() || ! function_exists( 'codela_workspace_links' ) ) { return; }
    $workspace = \codela_workspace_links( 'site' );
    if ( empty( $workspace['brain']['url'] ) ) { return; }
    echo '<style id="codela-private-workspace-boundary">@view-transition { navigation: none; }</style>' . "\n";
}
add_action( 'wp_head', __NAMESPACE__ . '\\private_workspace_document_boundary', 999 );

function render_endpoint(): void {
    if ( ! portal_context() ) { return; }
    $id = isset( $_GET['project'] ) ? absint( wp_unslash( $_GET['project'] ) ) : 0;
    echo '<div class="cdl-client-portal" data-cdl-client-portal>';
    $brief = isset( $_GET['brief'] ) && is_scalar( $_GET['brief'] ) ? absint( wp_unslash( $_GET['brief'] ) ) : 0;
    if ( $brief ) {
        require_once __DIR__ . '/front.php';
        if ( can_view_brief( $brief ) ) { render_brief_detail( $brief ); }
        else { echo '<section class="cdl-cp-surface cdl-cp-empty"><h1>Başvuru bulunamadı.</h1><a href="' . esc_url( url() ) . '">Projelerim</a></section>'; }
    } elseif ( $id && ! can_view( $id ) ) {
        echo '<section class="cdl-cp-surface"><h1>Proje bulunamadı.</h1><p>Bu projeye erişim izniniz bulunmuyor.</p><a href="' . esc_url( url() ) . '">Projelerim</a></section>';
    } elseif ( $id ) {
        require_once __DIR__ . '/front.php';
        render_detail( $id );
    } else {
        require_once __DIR__ . '/front.php';
        render_list();
    }
    echo '</div>';
}
add_action( 'woocommerce_account_projelerim_endpoint', __NAMESPACE__ . '\\render_endpoint', 10 );

function respond( string $reason, int $project = 0 ): void {
    wp_safe_redirect( add_query_arg( 'portal_notice', sanitize_key( $reason ), url( $project ) ) );
    exit;
}
function require_customer_nonce( string $action, int $project = 0 ): void {
    if ( ! enabled() || ! is_user_logged_in() || ! isset( $_POST['_cdl_portal_nonce'] )
        || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_cdl_portal_nonce'] ) ), $action ) ) {
        wp_die( 'İşlem doğrulanamadı.', 'Yetkisiz işlem', [ 'response' => 403 ] );
    }
    if ( $project && ! can_view( $project ) ) {
        wp_die( 'Proje erişimi reddedildi.', 'Yetkisiz işlem', [ 'response' => 403 ] );
    }
}
function throttle( string $kind ): bool {
    $key = 'cdl_portal_' . $kind . '_' . get_current_user_id();
    if ( get_transient( $key ) ) { return false; }
    set_transient( $key, 1, 8 );
    return true;
}
function notify_admin( string $subject, string $body ): void {
    $mail = sanitize_email( (string) get_option( 'admin_email' ) );
    if ( is_email( $mail ) ) { wp_mail( $mail, '[Codela Portal] ' . $subject, $body ); }
}
function submit_request(): void {
    $project = isset( $_POST['project_id'] ) ? absint( $_POST['project_id'] ) : 0;
    require_customer_nonce( 'cdl_portal_request_' . $project, $project );
    if ( ! $project || ! throttle( 'request' ) ) { respond( 'wait', $project ); }
    $title = sanitize_text_field( wp_unslash( (string) ( $_POST['request_title'] ?? '' ) ) );
    $note = sanitize_textarea_field( wp_unslash( (string) ( $_POST['request_note'] ?? '' ) ) );
    $kind = sanitize_key( (string) ( $_POST['request_kind'] ?? 'request' ) );
    $delivery = absint( $_POST['delivery_id'] ?? 0 );
    if ( ! in_array( $kind, [ 'request', 'revision' ], true ) || $title === '' || strlen( $title ) > 250
        || strlen( $note ) > 4000 || ( 'revision' === $kind && ( ! $delivery || ! delivery_belongs( $delivery, $project ) ) ) ) {
        respond( 'invalid', $project );
    }
    $id = wp_insert_post( [
        'post_type' => REQUEST, 'post_status' => 'publish', 'post_parent' => $project,
        'post_title' => $title, 'post_content' => $note, 'post_author' => get_current_user_id(),
    ], true );
    if ( is_wp_error( $id ) || ! $id ) { respond( 'failed', $project ); }
    update_post_meta( (int) $id, '_cdl_portal_kind', $kind );
    update_post_meta( (int) $id, '_cdl_portal_request_status', 'open' );
    update_post_meta( (int) $id, '_cdl_portal_customer', get_current_user_id() );
    if ( $delivery ) {
        update_post_meta( (int) $id, '_cdl_portal_delivery', $delivery );
        update_post_meta( $delivery, '_cdl_portal_delivery_status', 'revision' );
    }
    event( $project, 'Yeni ' . ( 'revision' === $kind ? 'revizyon' : 'talep' ), $title );
    request_event( 'request_created', (int) $id );
    notify_admin( 'Yeni müşteri talebi', 'Proje #' . $project . ': ' . $title . "\n" . $note );
    respond( 'request_saved', $project );
}
add_action( 'admin_post_cdl_portal_request', __NAMESPACE__ . '\\submit_request' );

function delivery_belongs( int $delivery, int $project ): bool {
    $post = get_post( $delivery );
    return $post && DELIVERY === $post->post_type && 'publish' === $post->post_status
        && $project === (int) $post->post_parent;
}
function approve(): void {
    $project = absint( $_POST['project_id'] ?? 0 );
    $delivery = absint( $_POST['delivery_id'] ?? 0 );
    require_customer_nonce( 'cdl_portal_approve_' . $project . '_' . $delivery, $project );
    if ( ! delivery_belongs( $delivery, $project ) || 'pending' !== delivery_status( $delivery ) ) {
        respond( 'invalid', $project );
    }
    // Compare against the expected previous state: a replay cannot approve a
    // newer revision or write duplicate approval events.
    if ( ! update_post_meta( $delivery, '_cdl_portal_delivery_status', 'approved', 'pending' ) ) {
        respond( 'invalid', $project );
    }
    update_post_meta( $delivery, '_cdl_portal_approved_by', get_current_user_id() );
    update_post_meta( $delivery, '_cdl_portal_approved_at', current_time( 'mysql', true ) );
    $version = (string) get_post_meta( $delivery, '_cdl_portal_version', true );
    update_post_meta( $delivery, '_cdl_portal_approved_version', $version );
    event( $project, 'Teslimat onaylandı', get_the_title( $delivery ) . ' · ' . $version );
    notify_admin( 'Müşteri onayı', 'Proje #' . $project . ' / Teslimat #' . $delivery . ' onaylandı. Sürüm: ' . $version );
    respond( 'approved', $project );
}
add_action( 'admin_post_cdl_portal_approve', __NAMESPACE__ . '\\approve' );

function submit_brief(): void {
    require_customer_nonce( 'cdl_portal_brief' );
    if ( ! throttle( 'brief' ) ) { respond( 'wait' ); }
    $title = sanitize_text_field( wp_unslash( (string) ( $_POST['brief_title'] ?? '' ) ) );
    $scope = sanitize_key( (string) ( $_POST['brief_scope'] ?? '' ) );
    $note = sanitize_textarea_field( wp_unslash( (string) ( $_POST['brief_note'] ?? '' ) ) );
    if ( ! $title || strlen( $title ) > 200 || strlen( $note ) > 4000
        || ! in_array( $scope, [ 'web', 'commerce', 'software', 'support' ], true ) ) { respond( 'invalid' ); }
    $id = wp_insert_post( [
        'post_type' => REQUEST, 'post_status' => 'publish',
        'post_parent' => 0, 'post_title' => $title, 'post_content' => $note,
        'post_author' => get_current_user_id(),
    ], true );
    if ( is_wp_error( $id ) || ! $id ) { respond( 'failed' ); }
    update_post_meta( $id, '_cdl_portal_kind', 'brief' );
    update_post_meta( $id, '_cdl_portal_customer', get_current_user_id() );
    update_post_meta( $id, '_cdl_portal_request_status', 'open' );
    update_post_meta( $id, '_cdl_portal_scope', $scope );
    request_event( 'request_created', (int) $id );
    notify_admin( 'Yeni proje başvurusu', $title . "\nHizmet: " . $scope . "\n" . $note );
    respond( 'brief_saved' );
}
add_action( 'admin_post_cdl_portal_brief', __NAMESPACE__ . '\\submit_brief' );

require_once __DIR__ . '/admin.php';
