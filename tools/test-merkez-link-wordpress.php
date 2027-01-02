<?php
/**
 * P1-55: "WordPress sitem var". Codela Merkez looks at a member's site, sends them there for a yes and makes the
 * store only when the site itself knows the key. This one site plays both parts: what Merkez asks the address
 * under test is answered by this site's own doors, and the page of the yes is opened over HTTP.
 *   wp eval-file tools/test-merkez-link-wordpress.php <administrator>
 */
use Codela\Includes\StoreApp;
use Codela\Includes\StoreAppAccount;
use Codela\Merkez\Care;
use Codela\Merkez\Links;
use Codela\Merkez\Shops;
use Codela\Merkez\Terms;
use Codela\Merkez\Trials;

if ( ! defined( 'ABSPATH' ) ) { exit( 1 ); }
$checks = 0;
$expect = static function ( bool $ok, string $text ) use ( &$checks ): void {
	$checks++;
	if ( ! $ok ) { WP_CLI::error( 'Site ekleme: ' . $text ); }
};
$admin = get_user_by( 'login', $args[0] ?? '' );
$expect( $admin && user_can( $admin, 'manage_options' ), 'Yönetici hesabı bulunamadı.' );
$kept  = [ 'codela_settings' => get_option( 'codela_settings' ), 'codela_account' => get_option( 'codela_account' ), 'codela_merkez_trials' => get_option( 'codela_merkez_trials' ), 'codela_merkez_terms' => get_option( 'codela_merkez_terms' ), 'permalink_structure' => get_option( 'permalink_structure' ) ];
$tag   = strtolower( wp_generate_password( 6, false ) );
$host  = "ada-$tag.example.com";
$site  = 'https://' . $host;
$people = [];
$made   = [];
register_shutdown_function( static function () use ( &$kept, &$people, &$made ): void {
	foreach ( $kept as $name => $value ) { false === $value ? delete_option( $name ) : update_option( $name, $value ); }
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $people as $id ) { delete_transient( 'codela_merkez_looks_' . $id ); wp_delete_user( $id ); }
	foreach ( $made as $id ) { wp_delete_post( $id, true ); }
} );
$call = static function ( string $method, string $path, array $body = [], string $base = 'merkez/' ): array {
	$request = new WP_REST_Request( $method, '/codela/v1/' . $base . $path );
	foreach ( $body as $key => $value ) { $request->set_param( $key, $value ); }
	$response = rest_do_request( $request );
	$data     = $response->get_data();
	return [ $response->get_status(), $data, is_array( $data ) ? (string) ( $data['code'] ?? '' ) : '' ];
};
$member = static function ( string $name ) use ( $tag, &$people ): int {
	return $people[] = wp_insert_user( [ 'user_login' => "$name-$tag", 'user_pass' => wp_generate_password(), 'user_email' => "$name-$tag@example.com", 'display_name' => 'Ada', 'role' => 'customer' ] );
};
$who = static function ( string $who ): void { update_option( 'codela_merkez_trials', [ 'who' => $who ] + Trials::settings() ); };

/* The address under test. $there says how it behaves; its data doors are this site's own. */
$there = [ 'code' => 200, 'link' => 'header', 'root' => $site . '/wp-json/', 'names' => [ 'wp/v2', 'wc/v3', 'codela/v1' ], 'name' => 'Ada &amp; Ela <b>Butik</b>', 'account' => null, 'confirm' => null ];
$asked = [];
add_filter( 'pre_http_request', static function ( $done, $with, $url ) use ( &$there, &$asked, $host, $call ) {
	if ( ! str_ends_with( (string) wp_parse_url( $url, PHP_URL_HOST ), $host ) ) { return $done; }
	$asked[] = [ $with['method'], $url, (bool) $with['reject_unsafe_urls'] ];
	$say     = static fn( int $code, string $body, array $headers = [] ) => [ 'headers' => $headers, 'body' => $body, 'response' => [ 'code' => $code, 'message' => '' ], 'cookies' => [], 'filename' => null ];
	$path    = rawurldecode( $url );
	if ( 200 !== $there['code'] ) { return $there['code'] ? $say( $there['code'], '' ) : new WP_Error( 'http_request_failed', 'yok' ); }
	if ( str_contains( $path, 'codela/v1/account/confirm' ) ) {
		if ( null !== $there['confirm'] ) { return $say( ...$there['confirm'] ); }
		[ $code, $data ] = $call( 'POST', 'account/confirm', (array) json_decode( $with['body'], true ), '' );
		return $say( $code, wp_json_encode( $data ) );
	}
	if ( str_contains( $path, 'codela/v1/account' ) ) {
		if ( null !== $there['account'] ) { return $say( ...$there['account'] ); }
		[ $code, $data ] = $call( 'GET', 'account', [], '' );
		return $say( $code, wp_json_encode( $data ) );
	}
	if ( str_contains( $path, '_fields=' ) ) {
		return is_array( $there['names'] ) ? $say( 200, wp_json_encode( [ 'name' => $there['name'], 'url' => "https://www.$host", 'namespaces' => $there['names'] ] ) ) : $say( (int) $there['names'], '{}' );
	}
	$tag = '<' . $there['root'] . '>; rel="https://api.w.org/"';
	return $say( 200, 'body' === $there['link'] ? "<html><link rel=\"https://api.w.org/\" href=\"{$there['root']}\" /></html>" : '<html></html>', 'header' === $there['link'] ? [ 'link' => [ $tag, '<https://x.example/>; rel=shortlink' ] ] : [] );
}, 20, 3 );

/* Who may, and what is seen from outside. */
update_option( 'codela_settings', [ StoreApp::SETTING => 0 ] + (array) $kept['codela_settings'] );
delete_option( 'codela_account' );
$ada = $member( 'ada' );
$ela = $member( 'ela' );
wp_set_current_user( 0 );
foreach ( [ [ 'GET', 'link' ], [ 'POST', 'link', [ 'address' => $host ] ], [ 'POST', 'link/start' ], [ 'POST', 'link/finish' ], [ 'POST', 'shops/1/drop' ] ] as $door ) { $expect( 401 === $call( ...$door )[0], 'Ziyaretçiye açık: ' . $door[1] ); }
wp_set_current_user( $ada );
$who( 'team' );
foreach ( [ [ 'GET', 'link' ], [ 'POST', 'link', [ 'address' => $host ] ], [ 'POST', 'link/start' ], [ 'POST', 'link/finish' ] ] as $door ) { $expect( 403 === $call( ...$door )[0], 'Yalnız ekipken üyeye açık: ' . $door[1] ); }
$expect( false === $call( 'GET', 'home' )[1]['link'], 'Yalnız ekipken üyeye gösterildi.' );
// Members are let in only when the texts they agree to are there.
delete_option( 'codela_merkez_terms' );
$who( 'members' );
$expect( false === $call( 'GET', 'home' )[1]['link'], 'Sözleşme olmadan üyeye açıldı.' );
foreach ( [ [ 'GET', 'terms' ], [ 'POST', 'terms', [ 'member' => 1 ] ] ] as $door ) { $expect( 403 === $call( ...$door )[0], 'Metinleri üye seçebiliyor.' ); }
wp_set_current_user( $admin->ID );
foreach ( [ 'Üyelik sözleşmesi', 'Aydınlatma metni' ] as $name ) { $made[] = $texts[] = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $name, 'post_content' => 'Deneme metni' ] ); }
$expect( 'panel_same' === $call( 'POST', 'terms', [ 'member' => $texts[0], 'notice' => $texts[0] ] )[2] && 404 === $call( 'POST', 'terms', [ 'member' => 999999999 ] )[0], 'Aynı sayfa ya da olmayan sayfa seçildi.' );
$expect( false === $call( 'POST', 'terms', [ 'member' => $texts[0] ] )[1]['ready'] && 'panel_texts' === $call( 'POST', 'trials', [ 'who' => 'members' ] )[2], 'Tek metinle herkese açıldı.' );
$expect( true === $call( 'POST', 'terms', [ 'member' => $texts[0], 'notice' => $texts[1] ] )[1]['ready'] && 200 === $call( 'POST', 'trials', [ 'who' => 'members' ] )[0], 'İki metinle açılmadı.' );
wp_update_post( [ 'ID' => $texts[1], 'post_status' => 'draft' ] );
$expect( ! Terms::ready() && null === Terms::links()['notice'], 'Yayından kalkan metin hazır sayıldı.' );
wp_update_post( [ 'ID' => $texts[1], 'post_status' => 'publish' ] );
wp_set_current_user( $ada );
$expect( '' === Terms::accepted( $ada ), 'Görmeden kabul etmiş sayıldı.' );
$expect( true === $call( 'GET', 'home' )[1]['link'] && [ 'site' => null, 'waiting' => false ] === $call( 'GET', 'link' )[1], 'Boş başlangıç yanlış.' );
foreach ( [ 'yok boyle', '127.0.0.1', 'localhost', '', home_url( '/' ) ] as $wrong ) { $expect( 400 === $call( 'POST', 'link', [ 'address' => $wrong ] )[0], 'Olmayan adrese bakıldı: ' . $wrong ); }
$expect( [] === $asked, 'Yanlış adres için dışarı çıkıldı.' );
$see = static function ( array $change = [] ) use ( &$there, $call, $host, $ada ) {
	$plain = $there;
	$there = $change + $there;
	delete_transient( 'codela_merkez_looks_' . $ada );
	$site  = $call( 'POST', 'link', [ 'address' => "https://www.$host/magaza?x=1" ] )[1]['site'];
	$there = $plain;
	return $site;
};
$seen = $see();
$expect( '' === $seen['why'] && $seen['shop'] && 'here' === $seen['codela'] && '' === $seen['lacks'] && 'Ada & Ela Butik' === $seen['name'], 'Hazır site hazır görünmedi: ' . wp_json_encode( $seen ) );
$expect( $host === $seen['address'] && "https://www.$host/wp-admin/" === $seen['admin'], 'Adres ya da yönetim adresi yanlış.' );
$expect( ! array_filter( $asked, static fn( $one ) => ! $one[2] || ! str_starts_with( $one[1], 'https://' ) ), 'Üyenin yazdığı adrese denetimsiz çıkıldı.' );
foreach ( [
	[ [ 'link' => 'body' ], '', 'Sayfadaki işaretten bulunmadı' ],
	[ [ 'link' => 'none' ], '', 'İşaretsiz sitede bulunmadı' ],
	[ [ 'root' => "http://www.$host/wp-json/" ], '', 'www ve http farkı takıldı' ],
	[ [ 'root' => "https://$host/index.php?rest_route=/" ], '', 'Sade bağlantılı sitede bulunmadı' ],
	[ [ 'link' => 'none', 'names' => 404 ], 'other', 'WordPress olmayan site' ],
	[ [ 'names' => 401 ], 'guard', 'Kapalı veri kapısı' ],
	[ [ 'code' => 403 ], 'guard', 'Korumalı site' ],
	[ [ 'code' => 503 ], 'closed', 'Bakımdaki site' ],
	[ [ 'code' => 0 ], 'closed', 'Cevap vermeyen site' ],
	[ [ 'root' => 'https://baska.example.org/wp-json/' ], 'moved', 'Taşınmış site' ],
	[ [ 'root' => "https://$host:8443/wp-json/" ], 'moved', 'Başka kapıya giden site' ],
] as [ $change, $why, $what ] ) { $expect( $why === $see( $change )['why'], $what ); }
$expect( 'baska.example.org' === $see( [ 'root' => 'https://baska.example.org/wp-json/' ] )['name'], 'Yeni adres söylenmedi.' );
$expect( ! $see( [ 'names' => [ 'wp/v2' ] ] )['shop'] && '' === $see( [ 'names' => [ 'wp/v2' ] ] )['codela'], 'Eksikler görünmedi.' );
$expect( 'old' === $see( [ 'account' => [ 404, '{"code":"rest_no_route"}' ] ] )['codela'], 'Eski Codela görünmedi.' );
$expect( 'shop_old' === $see( [ 'account' => [ 200, '{"lacks":"shop_old"}' ] ] )['lacks'], 'Eski WooCommerce görünmedi.' );
$expect( 404 === $call( 'POST', 'link/start' )[0], 'Eksiği olan siteye anahtar verildi.' );
for ( $n = 0, $status = 200; $n < 20 && 200 === $status; $n++ ) { $status = $call( 'POST', 'link', [ 'address' => $host ] )[0]; }
$expect( 429 === $status && $n > 10, 'Sınırsız bakılabiliyor.' );

/* What the plugin says about itself. */
update_option( 'permalink_structure', '' );
$expect( 'links' === StoreAppAccount::lacks(), 'Sade bağlantılar söylenmedi.' );
update_option( 'permalink_structure', '/%postname%/' );
$page = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Panel', 'post_name' => 'panel' ] );
$expect( 'page' === StoreAppAccount::lacks(), 'Dolu panel adresi söylenmedi.' );
wp_delete_post( $page, true );
$expect( [ 'lacks' => '' ] === $call( 'GET', 'account', [], '' )[1], 'Hazır site hazır demedi.' );

/* The yes: without it nothing is made. */
$see();
$expect( 'panel_mail' === $call( 'POST', 'link/start' )[2], 'E-postası doğrulanmayan üye site ekledi.' );
foreach ( $people as $id ) { update_user_meta( $id, '_cdl_mail_known', get_userdata( $id )->user_email ); }
[ $status, $data ] = $call( 'POST', 'link/start' );
parse_str( (string) wp_parse_url( $data['go'] ?? '', PHP_URL_QUERY ), $sent );
$expect( 200 === $status && str_starts_with( $data['go'], "https://www.$host/wp-admin/admin-post.php?" ) && 'codela_account' === $sent['action'] && 48 === strlen( $sent['token'] ), 'Onay adresi yanlış.' );
$expect( true === $call( 'GET', 'link' )[1]['waiting'], 'Dönüş beklenmiyor.' );
$expect( str_contains( Terms::accepted( $ada ), 'metnin tarihi' ), 'Sözleşme kabulü saklanmadı.' );
$expect( ! str_contains( wp_json_encode( $call( 'GET', 'link' )[1] ), $sent['token'] ), 'Anahtar sayfaya yazıldı.' );
$expect( [ 409, 'panel_noyes' ] === [ $call( 'POST', 'link/finish' )[0], $call( 'POST', 'link/finish' )[2] ] && ! $call( 'GET', 'home' )[1]['shops'], 'Onaysız mağaza eklendi.' );

$cookie = static function ( int $user ): array {
	$until = time() + HOUR_IN_SECONDS;
	$token = WP_Session_Tokens::get_instance( $user )->create( $until );
	return [ new WP_Http_Cookie( [ 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $user, $until, 'logged_in', $token ) ] ), new WP_Http_Cookie( [ 'name' => is_ssl() || str_starts_with( admin_url(), 'https' ) ? SECURE_AUTH_COOKIE : AUTH_COOKIE, 'value' => wp_generate_auth_cookie( $user, $until, str_starts_with( admin_url(), 'https' ) ? 'secure_auth' : 'auth', $token ) ] ) ];
};
$door = static function ( int $user, string $token, array $body = [] ) use ( $cookie ): array {
	$with   = [ 'redirection' => 0, 'timeout' => 30, 'sslverify' => false, 'cookies' => $user ? $cookie( $user ) : [] ];
	$answer = $body ? wp_remote_post( admin_url( 'admin-post.php' ), $with + [ 'body' => $body + [ 'action' => 'codela_account', 'token' => $token ] ] ) : wp_remote_get( add_query_arg( [ 'action' => 'codela_account', 'token' => $token ], admin_url( 'admin-post.php' ) ), $with );
	if ( is_wp_error( $answer ) ) { WP_CLI::error( 'Site ekleme: site kendine cevap vermedi, ' . $answer->get_error_message() ); }
	return [ wp_remote_retrieve_response_code( $answer ), wp_remote_retrieve_body( $answer ), (string) wp_remote_retrieve_header( $answer, 'location' ), $answer ];
};
$on = static function (): bool { foreach ( [ 'alloptions', 'notoptions', 'codela_settings', 'codela_account' ] as $name ) { wp_cache_delete( $name, 'options' ); } return StoreApp::enabled(); };
[ $status, , $to ] = $door( 0, $sent['token'] );
$expect( 302 === $status && str_contains( rawurldecode( $to ), 'action=codela_account&token=' . $sent['token'] ), 'Giriş sayfasından dönüş yok.' );
[ $status, $html ] = $door( $ada, $sent['token'] );
$expect( 200 === $status && str_contains( $html, 'yöneticisi verir' ) && ! str_contains( $html, '<form' ), 'Yönetici olmayana soruldu.' );
$expect( str_contains( $door( $admin->ID, 'kısa' )[1], 'Bu link eksik' ), 'Anahtarsız soruldu.' );
[ $status, $html, , $answer ] = $door( $admin->ID, $sent['token'] );
$expect( 200 === $status && str_contains( $html, 'eklensin mi?' ) && preg_match( '/name="_wpnonce" value="([a-f0-9]+)"/', $html, $nonce ), 'Soru sayfası açılmadı.' );
$expect( 'DENY' === wp_remote_retrieve_header( $answer, 'x-frame-options' ) && 'no-referrer' === wp_remote_retrieve_header( $answer, 'referrer-policy' ) && str_contains( (string) wp_remote_retrieve_header( $answer, 'cache-control' ), 'no-cache' ), 'Soru sayfası çerçeveye alınabiliyor ya da saklanıyor.' );
$expect( ! $on() && ! get_option( 'codela_account' ), 'Sormak bir şeyi değiştirdi.' );
$expect( 403 === $door( $admin->ID, $sent['token'], [ '_wpnonce' => 'yanlis' ] )[0] && 403 === $door( $ada, $sent['token'], [ '_wpnonce' => $nonce[1] ] )[0] && ! $on(), 'Onay sayfasız verilebildi.' );

// The page and the answer to it belong to one sign-in.
$home = apply_filters( 'codela_account_home', 'https://codela.dev/nokta/' );
$with    = [ 'redirection' => 0, 'timeout' => 30, 'sslverify' => false, 'cookies' => $cookie( $admin->ID ) ];
$html    = wp_remote_retrieve_body( wp_remote_get( add_query_arg( [ 'action' => 'codela_account', 'token' => $sent['token'] ], admin_url( 'admin-post.php' ) ), $with ) );
preg_match( '/name="_wpnonce" value="([a-f0-9]+)"/', $html, $nonce );
$answer  = wp_remote_post( admin_url( 'admin-post.php' ), $with + [ 'body' => [ 'action' => 'codela_account', 'token' => $sent['token'], '_wpnonce' => $nonce[1] ?? '' ] ] );
$expect( 303 === wp_remote_retrieve_response_code( $answer ) && $home . 'magaza/bagla/' === wp_remote_retrieve_header( $answer, 'location' ), 'Onaydan sonra hesaba dönülmedi.' );
$expect( $on() && ! str_contains( maybe_serialize( get_option( 'codela_account' ) ), $sent['token'] ), 'Panel açılmadı ya da anahtarın kendisi saklandı.' );

/* The site is asked, once. */
$expect( 404 === $call( 'POST', 'account/confirm', [ 'token' => strrev( $sent['token'] ) ], '' )[0], 'Yanlış anahtar kabul edildi.' );
wp_set_current_user( $ela );
$expect( 404 === $call( 'POST', 'link/finish' )[0], 'Başka üye onayı kullandı.' );
wp_set_current_user( $ada );
$there['confirm'] = [ 500, '' ];
$expect( 'panel_silent' === $call( 'POST', 'link/finish' )[2], 'Susan site anlaşılmadı.' );
$there['confirm'] = null;
[ $status, $shop ] = $call( 'POST', 'link/finish' );
$made[] = $shop['id'] ?? 0;
$expect( 201 === $status && $host === $shop['address'] && 'open' === $shop['stage'] && true === $shop['linked'] && Shops::owner( $shop['id'] ) === $ada, 'Mağaza hesaba eklenmedi.' );
$expect( [ 'site' => null, 'waiting' => false ] === $call( 'GET', 'link' )[1] && 404 === $call( 'POST', 'link/finish' )[0], 'Biten iş açık kaldı.' );
$expect( 404 === $call( 'POST', 'account/confirm', [ 'token' => $sent['token'] ], '' )[0], 'Anahtar ikinci kez geçti.' );
$expect( $shop['id'] === ( $call( 'GET', 'home' )[1]['shop']['id'] ?? 0 ), 'Mağaza listede yok.' );
$expect( $home === ( StoreAppAccount::mark( [] )['account'] ?? '' ), 'Panelde Codela hesabı satırı yok.' );

/* The same site again is the same store; a late yes is none. */
$yes = static function () use ( $call, $see ): string { $see(); parse_str( (string) wp_parse_url( $call( 'POST', 'link/start' )[1]['go'], PHP_URL_QUERY ), $sent ); return $sent['token']; };
$let = static function ( string $token, int $left = 900 ): void { update_option( 'codela_account', [ 'hash' => hash( 'sha256', $token ), 'until' => time() + $left ] ); };
$let( $yes() );
$expect( $shop['id'] === $call( 'POST', 'link/finish' )[1]['id'] && 1 === count( $call( 'GET', 'home' )[1]['shops'] ), 'Aynı site iki kez eklendi.' );
$let( $yes(), -1 );
$expect( 'panel_noyes' === $call( 'POST', 'link/finish' )[2], 'Süresi geçen onay geçti.' );
update_user_meta( $ada, '_cdl_merkez_link', [ 'sent' => time() - HOUR_IN_SECONDS ] + get_user_meta( $ada, '_cdl_merkez_link', true ) );
$expect( 404 === $call( 'POST', 'link/finish' )[0] && false === $call( 'GET', 'link' )[1]['waiting'], 'Eski gidiş hâlâ bekliyor.' );

/* A member who asked for a site that offers a service brings that site: the kind goes with the key, and the site's administrator confirms it. */
$wish = Shops::add( 'Ada Mimarlık', $ada, [ 'service' => true ] );
$made[] = $wish;
parse_str( (string) wp_parse_url( $see() ? $call( 'POST', 'link/start' )[1]['go'] : '', PHP_URL_QUERY ), $sent );
$expect( ! isset( $sent['tur'] ), 'Hesapta duran mağazaya tür soruldu.' );
wp_trash_post( $shop['id'] );
$see();
parse_str( (string) wp_parse_url( $call( 'POST', 'link/start' )[1]['go'], PHP_URL_QUERY ), $sent );
$expect( 'hizmet' === ( $sent['tur'] ?? '' ), 'Site türü bağlantıyla gitmedi.' );
$expect( ! str_contains( $door( $admin->ID, $sent['token'] )[1], 'name="tur"' ), 'Türü bilinmeyen siteye soruldu.' );
$ask  = add_query_arg( [ 'action' => 'codela_account', 'token' => $sent['token'], 'tur' => 'hizmet' ], admin_url( 'admin-post.php' ) );
$html = wp_remote_retrieve_body( wp_remote_get( $ask, $with ) );
$expect( 2 === substr_count( $html, 'name="tur"' ) && preg_match( '/name="_wpnonce" value="([a-f0-9]+)"/', $html, $nonce ), 'Site yöneticisine tür sorulmadı.' );
$fresh_kind = static function (): bool { foreach ( [ 'alloptions', 'notoptions', 'codela_settings', 'codela_account' ] as $name ) { wp_cache_delete( $name, 'options' ); } return StoreApp::service(); };
$expect( ! $fresh_kind(), 'Sormak site türünü değiştirdi.' );
$say_yes = static fn( string $kind ) => wp_remote_post( admin_url( 'admin-post.php' ), $with + [ 'body' => [ 'action' => 'codela_account', 'token' => $sent['token'], 'tur' => $kind, '_wpnonce' => $nonce[1] ] ] );
$expect( 303 === wp_remote_retrieve_response_code( $say_yes( 'satis' ) ) && ! $fresh_kind(), 'Satış seçilince panel hizmete döndü.' );
$expect( 303 === wp_remote_retrieve_response_code( $say_yes( 'hizmet' ) ) && $fresh_kind(), 'Hizmet seçilince panel değişmedi.' );
[ $status, $site_row ] = $call( 'POST', 'link/finish' );
$expect( 201 === $status && $wish === $site_row['id'] && true === $site_row['service'] && $host === $site_row['address'] && true === $site_row['linked'], 'Site, bekleyen isteğin kaydına bağlanmadı.' );
update_option( 'codela_settings', [ StoreApp::KIND => 'shop' ] + (array) get_option( 'codela_settings' ) );
wp_delete_post( $wish, true );
wp_untrash_post( $shop['id'] );
wp_publish_post( $shop['id'] );
$see();

$others = [];
for ( $n = 0; $n < 4; $n++ ) { $made[] = $others[] = $id = Shops::add( 'Site ' . $n, $ada ); Shops::link( $id, "site$n-$tag.example.com" ); }
$expect( 200 === $call( 'POST', 'link/start' )[0], 'Kendi sitesini yenileyemedi.' );
wp_trash_post( $shop['id'] );
$made[] = $id = Shops::add( 'Site 5', $ada );
Shops::link( $id, "site5-$tag.example.com" );
$expect( 'panel_most' === $call( 'POST', 'link/start' )[2], 'Sınırsız site eklenebiliyor.' );
wp_untrash_post( $shop['id'] );
wp_publish_post( $shop['id'] );

/* Leaving the account: the owner's own word, and only for a site that came this way. */
wp_set_current_user( $ela );
$expect( 404 === $call( 'POST', "shops/$id/drop" )[0], 'Başkasının sitesi çıkarıldı.' );
wp_set_current_user( $admin->ID );
$expect( 404 === $call( 'POST', "shops/$id/drop" )[0], 'Ekip müşterinin sitesini çıkardı.' );
$made[] = $own = Shops::add( 'Bizim hosting', $ada );
wp_set_current_user( $ada );
$expect( 404 === $call( 'POST', "shops/$own/drop" )[0], 'Codela’nın baktığı mağaza çıkarıldı.' );
$expect( 200 === $call( 'POST', "shops/$id/drop" )[0] && null === Shops::get( $id ) && $on(), 'Site hesaptan çıkmadı ya da paneli kapandı.' );
wp_set_current_user( $admin->ID );
$call( 'POST', 'shops/' . $others[0], [ 'hosting' => [ 'firm' => 'Örnek Firma' ] ] );
wp_set_current_user( $ada );
$expect( false === $call( 'GET', 'shops/' . $others[0] )[1]['linked'] && 404 === $call( 'POST', "shops/{$others[0]}/drop" )[0], 'Hostingine bakılan mağaza hesaptan çıkarılabildi.' );
$gone = Care::forget( "ada-$tag@example.com" );
$expect( null === get_post( $others[1] ) && 2 === count( $gone['messages'] ) && ! get_user_meta( $ada, '_cdl_merkez_link', true ), 'Bilgileri silinen üyenin site kayıtları kaldı.' );
WP_CLI::success( "WordPress sitesi yalnız kendi yöneticisi onaylayınca Codela hesabına eklenir ($checks kontrol)." );
