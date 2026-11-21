<?php
/**
 * One-time conversion of Codela-owned legacy Hakkımızda into the editable
 * short About module. Never replace a user's customized page or unowned page.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function codela_agency_about_old_layout(): string {
    $old = codela_agency_demo_section( 'info', 'agency-starter-about',
        'Nasıl Çalışıyoruz?', 'Her projede şeffaflık, hız ve sürdürülebilirlik.',
        [ [ 'Keşif', 'Hedefleri ve kullanıcı ihtiyaçlarını birlikte belirliyoruz.' ],
          [ 'Tasarım ve Kod', 'Ölçülebilir, hızlı ve anlaşılır çözümler üretiyoruz.' ],
          [ 'İş Birliği', 'Teslim sonrasında da geliştirmeye devam ediyoruz.' ] ] );
    return serialize_block( codela_sections_root_block( [ $old ] ) );
}

/** Returns migration status; no action on invalid/unowned/customized pages. */
function codela_agency_about_migrate_owned( int $id ): string {
    if ( ! $id || ! current_user_can( 'edit_post', $id ) ) { return 'not-authorized'; }
    $page = get_post( $id );
    if ( ! $page || 'page' !== $page->post_type || 'trash' === $page->post_status
        || 'codela-agency-starter:1:hakkimizda' !== get_post_meta( $id, '_codela_agency_demo_key', true ) ) {
        return 'not-owned';
    }
    $content = (string) $page->post_content;
    $layout = (string) get_post_meta( $id, CODELA_LAYOUT_META, true );
    $modern = codela_agency_demo_layout( 'hakkimizda' );
    if ( '' === trim( $content ) && $layout === $modern ) { return 'already-current'; }
    if ( metadata_exists( 'post', $id, '_codela_agency_about_migrated_v1' ) ) { return 'already-migrated'; }

    $pattern = '<!-- wp:pattern {"slug":"codela-storefront/agency-about"} /-->';
    $old = codela_agency_about_old_layout();
    // Exact starter signatures only. Never delete manually authored paragraphs,
    // additional sections or third-party content from a page.
    $content_ok = '' === trim( $content ) || trim( $content ) === $pattern;
    $layout_ok = '' === $layout || $layout === $old;
    $has_old = trim( $content ) === $pattern || $layout === $old;
    if ( ! $content_ok || ! $layout_ok || ! $has_old ) { return 'custom-content-preserved'; }
    if ( is_wp_error( codela_sections_validate_meta( $modern ) ) ) { return 'invalid-layout'; }

    $backup = [ 'content' => $content, 'layout' => $layout, 'created_at' => gmdate( 'c' ) ];
    if ( ! add_post_meta( $id, '_codela_agency_about_backup_v1', wp_slash( $backup ), true )
        && ! metadata_exists( 'post', $id, '_codela_agency_about_backup_v1' ) ) { return 'backup-failed'; }

    // WordPress saves the original post as a revision; existing custom meta
    // and the actual page URL remain unchanged.
    if ( trim( $content ) !== '' ) {
        $result = wp_update_post( [ 'ID' => $id, 'post_content' => '' ], true );
        if ( is_wp_error( $result ) || (int) $result !== $id ) { return 'content-update-failed'; }
    }
    update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $modern ) );
    if ( get_post_meta( $id, CODELA_LAYOUT_META, true ) !== $modern ) {
        // Do not lose the old content on partial writes.
        if ( '' !== trim( $content ) ) {
            wp_update_post( [ 'ID' => $id, 'post_content' => wp_slash( $content ) ] );
        }
        if ( $layout !== '' ) { update_post_meta( $id, CODELA_LAYOUT_META, wp_slash( $layout ) ); }
        else { delete_post_meta( $id, CODELA_LAYOUT_META ); }
        return 'layout-update-failed';
    }
    update_post_meta( $id, '_codela_agency_about_migrated_v1', 'compact-v1' );
    return 'updated';
}

add_action( 'admin_init', static function(): void {
    if ( ! current_user_can( 'manage_options' ) || 'codela-storefront' !== get_template()
        || ! function_exists( 'codela_sf_section_agency_about' )
        || version_compare( wp_get_theme( 'codela-storefront' )->get( 'Version' ), '0.1.383', '<' ) ) { return; }
    $state = get_option( CODELA_AGENCY_DEMO_STATE, [] );
    if ( ! is_array( $state ) || empty( $state['done'] ) ) { return; }
    $id = (int) ( $state['pages']['hakkimizda'] ?? 0 );
    if ( $id <= 0 ) { return; }
    $status = codela_agency_about_migrate_owned( $id );
    // Write a small diagnostic only when something actually changes. Avoid
    // polluting wp_options or revision tables on repeated admin visits.
    if ( 'updated' === $status ) {
        update_option( 'codela_agency_about_migration_v1', [ 'page_id' => $id, 'status' => $status ], false );
    }
}, 115 );
