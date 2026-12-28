<?php
/**
 * P1-69 acceptance on a real WordPress: ordinary pages and blog posts, written in the store app.
 *   wp eval-file tools/test-store-app-contents-wordpress.php <owner-login>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppContents;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checked = 0;
$expect  = static function ( $condition, string $message, $seen = null ) use ( &$checked ) { ++$checked; if ( ! $condition ) { WP_CLI::error( 'İçerik kabulü: ' . $message . ( null === $seen ? '' : ' ' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) ) ); } };
$owner   = get_user_by( 'login', (string) ( $args[0] ?? '' ) );
$expect( $owner instanceof WP_User && StorePanel::is_owner( $owner ), 'Mağaza sahibi hesabı bulunamadı.' );

$names = [ 'codela_settings', 'show_on_front', 'page_on_front', 'page_for_posts' ];
$kept  = array_combine( $names, array_map( static fn( $name ) => get_option( $name, null ), $names ) );
$mods  = get_theme_mod( 'nav_menu_locations' );
update_option( 'codela_settings', [ StoreApp::SETTING => 1 ] + (array) $kept['codela_settings'] );
$GLOBALS['wp_rest_server'] = null;
wp_set_current_user( $owner->ID );
$call = static function ( string $method, string $path, array $body = [] ) {
	$request = new WP_REST_Request( $method, '/codela/v1/panel/' . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	return [ $response->get_status(), $response->get_data() ];
};
$code = static fn( array $answer ): string => (string) ( $answer[1]['code'] ?? '' );

/* ------------------------------------------------ The words come back as they were written */
$written = "Merhaba & hoş geldin.\nİkinci satır.\n\n# Kargo\n\n- Hafta sonu yok\n- 750 ₺ üstü \"ücretsiz\"\n\nhttps://example.com/a?b=1&c=2 ya da destek@example.com";
$blocks  = StoreAppContents::blocks( $written );
$expect( $written === StoreAppContents::text( $blocks ), 'Yazı kaydedilip okununca değişti.', [ StoreAppContents::text( $blocks ), $blocks ] );
$expect( str_contains( $blocks, '<h2 class="wp-block-heading">Kargo</h2>' ) && 2 === substr_count( $blocks, '<li>' ) && str_contains( $blocks, '<a href="https://example.com/a?b=1&#038;c=2"' ) && str_contains( $blocks, '<a href="mailto:destek@example.com"' ), 'Bloklar yanlış.', $blocks );
$tight = StoreAppContents::blocks( "# Başlık\nSatır\n- bir\n- iki\nSon" );
$expect( "# Başlık\n\nSatır\n\n- bir\n- iki\n\nSon" === StoreAppContents::text( $tight ), 'Boş satır bırakılmayan yazı yanlış bölündü.', StoreAppContents::text( $tight ) );
$expect( '' === StoreAppContents::text( '' ) && '' === StoreAppContents::blocks( " \n\n " ), 'Boş yazı.' );
foreach ( [ '<!-- wp:paragraph --><p>Bir <strong>kalın</strong> söz</p><!-- /wp:paragraph -->', '<!-- wp:paragraph {"align":"center"} --><p class="has-text-align-center">Orta</p><!-- /wp:paragraph -->', '<!-- wp:image --><figure class="wp-block-image"><img src="a.jpg"/></figure><!-- /wp:image -->', '<!-- wp:paragraph --><p><a href="https://example.com">buraya</a></p><!-- /wp:paragraph -->', '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Üç</h3><!-- /wp:heading -->', '<p>Eski</p>', '[contact-form]' ] as $rich ) {
	$expect( null === StoreAppContents::text( $rich ), 'Kaybolacak biçim düzenlemeye açıldı.', $rich );
}

/* ------------------------------------------------ A page */
$expect( 'panel_title' === $code( $call( 'POST', 'contents', [ 'kind' => 'page', 'title' => ' ' ] ) ), 'Başlıksız sayfa açıldı.' );
[ $status, $page ] = $call( 'POST', 'contents', [ 'kind' => 'page', 'title' => 'Sık & sorulanlar', 'text' => "# Kargo\n<script>alert(1)</script> iki gün" ] );
$expect( 201 === $status && true === $page['visible'] && 'Sık & sorulanlar' === $page['title'] && 'sik-sorulanlar' === $page['address'] && ! str_contains( (string) get_post_field( 'post_content', $page['id'] ), '<script' ) && in_array( $page['id'], array_column( $call( 'GET', 'contents' )[1]['rows'], 'id' ), true ), 'Sayfa açılmadı.', $page );
$data = $call( 'POST', "contents/{$page['id']}", [ 'text' => 'Yeni yazı', 'address' => 'SSS Sayfası' ] )[1];
$expect( 'Yeni yazı' === $data['text'] && 'sss-sayfasi' === $data['address'] && 'Sık & sorulanlar' === $data['title'], 'Sayfa değişmedi.', $data );
$expect( false === $call( 'POST', "contents/{$page['id']}", [ 'visible' => false ] )[1]['visible'] && 'draft' === get_post_status( $page['id'] ), 'Sayfa yayından kalkmadı.' );
$call( 'POST', "contents/{$page['id']}", [ 'visible' => true ] );
wp_update_post( [ 'ID' => $page['id'], 'post_content' => '<!-- wp:paragraph --><p>Bir <em>eğik</em></p><!-- /wp:paragraph -->' ] );
$data = $call( 'GET', "contents/{$page['id']}" )[1];
$expect( false === $data['editable'] && 'panel_type' === $code( $call( 'POST', "contents/{$page['id']}", [ 'text' => 'Ezilir' ] ) ) && str_contains( (string) get_post_field( 'post_content', $page['id'] ), '<em>' ), 'Biçimli yazı ezildi.', $data );

/* ------------------------------------------------ The menu and the blog */
$menu = wp_create_nav_menu( 'İçerik deneme' );
set_theme_mod( 'nav_menu_locations', [ 'primary' => $menu ] + (array) $mods );
$front = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Ön sayfa' ] );
update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $front );
update_option( 'page_for_posts', 0 );
$expect( 404 === $call( 'GET', "contents/$front" )[0], 'Ana sayfa burada açıldı.' );
$titles = static fn(): array => wp_list_pluck( (array) wp_get_nav_menu_items( $menu ), 'title' );
$expect( false === $call( 'GET', "contents/{$page['id']}" )[1]['menu'] && true === $call( 'POST', "contents/{$page['id']}", [ 'menu' => true ] )[1]['menu'] && true === $call( 'POST', "contents/{$page['id']}", [ 'menu' => true ] )[1]['menu'] && 1 === count( $titles() ), 'Sayfa menüye bir kez eklenmeli.', $titles() );
$post = $call( 'POST', 'contents', [ 'kind' => 'post', 'title' => 'Keten nasıl yıkanır?', 'text' => 'Gölgede kurut.' ] )[1];
$blog = (int) get_option( 'page_for_posts' );
$expect( 'post' === $post['kind'] && $blog && 'Blog' === get_the_title( $blog ) && false === $post['menu'], 'İlk yazıyla blog sayfası gelmedi.', $post );
$call( 'POST', "contents/{$post['id']}", [ 'menu' => true ] );
$expect( in_array( 'Blog', $titles(), true ) && 404 === $call( 'GET', "contents/$blog" )[0], 'Blog menüye eklenmedi.', $titles() );
$again = $call( 'POST', 'contents', [ 'kind' => 'post', 'title' => 'İkinci', 'text' => '' ] )[1];
$expect( $blog === (int) get_option( 'page_for_posts' ) && true === $again['menu'], 'İkinci yazı yeni blog sayfası açtı.' );
$expect( true === $call( 'POST', "contents/{$page['id']}/remove" )[1]['removed'] && 'trash' === get_post_status( $page['id'] ) && [ 'Blog' ] === $titles() && 404 === $call( 'GET', "contents/{$page['id']}" )[0], 'Silinen sayfa menüde kaldı.', $titles() );
/* ------------------------------------------------ Style and colour, where the theme knows them */
$look = $call( 'GET', 'storefront' )[1];
if ( isset( $look['look']['style'] ) ) {
	$was = [ 'style' => $look['look']['style'], 'color' => $look['accent'] ];
	$now = $call( 'POST', 'storefront/look', [ 'style' => 'classic', 'color' => '#98b2a2' ] )[1];
	$expect( 'classic' === $now['look']['style'] && '#98b2a2' === strtolower( $now['accent'] ) && $now['look']['dock'] === $look['look']['dock'], 'Stil ve renk birlikte kaydolmadı.', $now['look'] );
	$expect( 'panel_color' === $code( $call( 'POST', 'storefront/look', [ 'style' => 'modern', 'color' => 'kirmizi' ] ) ) && 'classic' === $call( 'GET', 'storefront' )[1]['look']['style'], 'Yanlış renkle stil değişti.' );
	$expect( 400 === $call( 'POST', 'storefront/look', [ 'style' => 'baska' ] )[0], 'Bilinmeyen stil kabul edildi.' );
	$call( 'POST', 'storefront/look', $was );
}
wp_set_current_user( 0 );
$expect( in_array( $call( 'POST', 'contents', [ 'kind' => 'page', 'title' => 'x' ] )[0], [ 401, 403 ], true ), 'Girişsiz sayfa açıldı.' );

foreach ( [ $page['id'], $post['id'], $again['id'], $front, $blog ] as $one ) { wp_delete_post( $one, true ); }
wp_delete_nav_menu( $menu );
$mods ? set_theme_mod( 'nav_menu_locations', $mods ) : remove_theme_mod( 'nav_menu_locations' );
foreach ( $kept as $name => $value ) { null === $value ? delete_option( $name ) : update_option( $name, $value ); }
WP_CLI::success( "İçerik kabulü geçti: $checked denetim." );
