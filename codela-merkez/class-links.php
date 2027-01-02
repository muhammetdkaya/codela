<?php
/**
 * "WordPress sitem var": a member brings the site they already have (2.1 P1-55).
 *
 * The server looks at the address as a visitor would and says what is missing; the member adds it on their own
 * site. Then they are sent there with a key that works once: the site's administrator says yes, and the site
 * itself is asked whether it knows the key. Only that answer makes a store record here. The site's half is
 * includes/store-app-account.php in the plugin.
 */

namespace Codela\Merkez;

use Codela\Includes\StoreAppApi;

defined( 'ABSPATH' ) || exit;

final class Links {

	/** Of the member: the site being added, what was seen there and the key it was sent with. */
	private const META = '_cdl_merkez_link';
	private const KEEP = 2 * HOUR_IN_SECONDS;
	private const WAIT = 15 * MINUTE_IN_SECONDS;
	private const MOST = 5;
	/** Looks in ten minutes. */
	private const LOOKS = 15;

	/** The same people who may open a trial store; the team decides who they are. */
	public static function may(): bool {
		return Plugin::team() || is_user_logged_in() && Trials::for_members();
	}

	private static function kept(): array {
		$kept = get_user_meta( get_current_user_id(), self::META, true );
		return is_array( $kept ) && ( $kept['at'] ?? 0 ) > time() - self::KEEP ? $kept : [];
	}

	private static function keep( array $kept ): void {
		update_user_meta( get_current_user_id(), self::META, wp_slash( $kept ) );
	}

	public static function forget( int $user ): void {
		delete_user_meta( $user, self::META );
	}

	/** Where the member left off; `waiting` while the site's yes may have been given. */
	public static function state(): array {
		$kept = self::kept();
		return [ 'site' => $kept ? $kept['site'] : null, 'waiting' => $kept && ( $kept['sent'] ?? 0 ) > time() - self::WAIT ];
	}

	/* ------------------------------------------------------------ Looking from outside */

	private static function ask( string $url, array $more = [] ) {
		return wp_safe_remote_request( $url, $more + [ 'method' => 'GET', 'timeout' => 12, 'redirection' => 3, 'limit_response_size' => 262144, 'user-agent' => Plugin::NAME . '; ' . home_url( '/' ) ] );
	}

	/** An address the site gave about itself, taken only when it is that site's own. */
	private static function own( string $url, string $host ): string {
		$there = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return in_array( $there, [ $host, 'www.' . $host ], true ) && ! wp_parse_url( $url, PHP_URL_PORT ) ? set_url_scheme( $url, 'https' ) : '';
	}

	/** The door of the site's own data, as WordPress announces it on every page. */
	private static function root( array $answer ): string {
		$links = implode( ', ', (array) wp_remote_retrieve_header( $answer, 'link' ) );
		if ( preg_match( '~<([^>]+)>;\s*rel="?https://api\.w\.org/~i', $links, $found ) || preg_match( '~<link\s[^>]*rel=["\']https://api\.w\.org/["\'][^>]*href=["\']([^"\']+)~i', wp_remote_retrieve_body( $answer ), $found ) ) {
			return html_entity_decode( $found[1], ENT_QUOTES );
		}
		return '';
	}

	/**
	 * @return array{address:string,name:string,why:string,shop:bool,codela:string,lacks:string,admin:string,root:string}
	 *   `why` is the reason nothing more could be seen; `codela` is '', 'old' or 'here'; `lacks` is the plugin's own word.
	 */
	private static function look( string $host ): array {
		$site   = [ 'address' => $host, 'name' => '', 'why' => '', 'shop' => false, 'codela' => '', 'lacks' => '', 'admin' => '', 'root' => '' ];
		$answer = self::ask( 'https://' . $host . '/' );
		$code   = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
		if ( ! $code || $code >= 400 ) {
			return [ 'why' => in_array( $code, [ 401, 403, 429 ], true ) ? 'guard' : 'closed' ] + $site;
		}
		$said = self::root( $answer );
		$root = '' === $said ? 'https://' . $host . '/wp-json/' : self::own( $said, $host );
		if ( '' === $root ) {
			return [ 'why' => 'moved', 'name' => (string) preg_replace( '/^www\./', '', (string) wp_parse_url( $said, PHP_URL_HOST ) ) ] + $site;
		}
		$answer = self::ask( add_query_arg( [ '_fields' => 'name,url,namespaces', 'codela' => time() ], $root ) );
		$code   = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
		$data   = 200 === $code ? json_decode( wp_remote_retrieve_body( $answer ), true ) : null;
		if ( ! is_array( $data ) || ! is_array( $data['namespaces'] ?? null ) ) {
			return [ 'why' => '' === $said ? 'other' : 'guard' ] + $site;
		}
		$url           = self::own( is_string( $data['url'] ?? null ) ? $data['url'] : '', $host );
		$site['name']  = mb_substr( StoreAppApi::text( sanitize_text_field( is_string( $data['name'] ?? null ) ? $data['name'] : '' ) ), 0, 120 );
		$site['shop']  = in_array( 'wc/v3', $data['namespaces'], true );
		$site['admin'] = trailingslashit( '' === $url ? 'https://' . $host : $url ) . 'wp-admin/';
		$site['root']  = $root;
		if ( in_array( StoreAppApi::NS, $data['namespaces'], true ) ) {
			$answer         = self::ask( add_query_arg( 'codela', time(), self::door( $root, 'account' ) ) );
			$data           = is_wp_error( $answer ) || 200 !== (int) wp_remote_retrieve_response_code( $answer ) ? null : json_decode( wp_remote_retrieve_body( $answer ), true );
			$known          = is_array( $data ) && is_string( $data['lacks'] ?? null );
			$site['codela'] = $known ? 'here' : 'old';
			$site['lacks']  = $known ? sanitize_key( $data['lacks'] ) : '';
		}
		return $site;
	}

	/** Works for "/wp-json/" and for "/?rest_route=/" alike. */
	private static function door( string $root, string $path ): string {
		return trailingslashit( $root ) . StoreAppApi::NS . '/' . $path;
	}

	private static function ready( array $site ): bool {
		return '' === $site['why'] && $site['shop'] && 'here' === $site['codela'] && '' === $site['lacks'];
	}

	/** @return array|\WP_Error */
	public static function see( string $raw ) {
		$host = Shops::host( $raw );
		if ( ! $host || Shops::host( home_url() ) === $host ) {
			return StoreAppApi::fail( 'address' );
		}
		$count = 'codela_merkez_looks_' . get_current_user_id();
		$looks = (int) get_transient( $count );
		if ( $looks >= self::LOOKS ) {
			return StoreAppApi::fail( 'looks', 429 );
		}
		set_transient( $count, $looks + 1, 10 * MINUTE_IN_SECONDS );
		self::keep( [ 'site' => self::look( $host ), 'at' => time() ] );
		return self::state();
	}

	/* ------------------------------------------------------------ Adding it */

	/** Those of the member that came this way. */
	private static function mine( string $address = '' ): array {
		return array_filter( Shops::all(), static function ( $shop ) use ( $address ): bool {
			$data = Shops::data( $shop->ID );
			return Care::mine( $shop->ID ) && ! Trials::of( $shop->ID ) && ( '' === $address ? $data['linked'] : $address === $data['address'] );
		} );
	}

	/** The member's own request that still waits for its site. */
	private static function wish(): int {
		$waiting = array_filter( Shops::all(), static fn( $shop ): bool => Care::mine( $shop->ID ) && Shops::wished( $shop->ID ) );
		return $waiting ? end( $waiting )->ID : 0;
	}

	/** Sends the member to their own site with a key that works once. @return array|\WP_Error */
	public static function start() {
		$kept = self::kept();
		if ( ! $kept || ! self::ready( $kept['site'] ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		if ( ! self::mine( $kept['site']['address'] ) && count( self::mine() ) >= self::MOST ) {
			return StoreAppApi::fail( 'most', 409 );
		}
		if ( ! Mail::known() ) {
			return StoreAppApi::fail( 'mail', 409 );
		}
		Terms::accept();
		$token = wp_generate_password( 48, false );
		self::keep( [ 'token' => $token, 'sent' => time() ] + $kept );
		// Someone waiting for a site that offers a service may be bringing it now; its administrator says whether this is the one.
		$tell = ! self::mine( $kept['site']['address'] ) && self::wish() ? [ 'tur' => 'hizmet' ] : [];
		return [ 'go' => add_query_arg( [ 'action' => 'codela_account', 'token' => $token ] + $tell, $kept['site']['admin'] . 'admin-post.php' ) ];
	}

	/** Asks the site whether its administrator said yes; only then there is a store. @return \WP_Post|\WP_Error */
	public static function finish() {
		$kept = self::kept();
		if ( empty( $kept['token'] ) || $kept['sent'] < time() - self::WAIT ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$answer = self::ask( self::door( $kept['site']['root'], 'account/confirm' ), [ 'method' => 'POST', 'redirection' => 0, 'headers' => [ 'Content-Type' => 'application/json' ], 'body' => wp_json_encode( [ 'token' => $kept['token'] ] ) ] );
		$code   = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
		$data   = 200 === $code ? json_decode( wp_remote_retrieve_body( $answer ), true ) : null;
		if ( ! is_array( $data ) || ! is_string( $data['panel'] ?? null ) ) {
			return StoreAppApi::fail( 404 === $code ? 'noyes' : 'silent', 409 );
		}
		$name = trim( sanitize_text_field( is_string( $data['name'] ?? null ) ? $data['name'] : '' ) );
		$name = '' === $name ? $kept['site']['address'] : mb_substr( $name, 0, 120 );
		$old  = self::mine( $kept['site']['address'] );
		// An older Codela says nothing about the kind; then the record keeps what it knows.
		$service = is_bool( $data['service'] ?? null ) ? $data['service'] : null;
		$id      = $old ? reset( $old )->ID : ( ( $service ? self::wish() : 0 ) ?: Shops::add( $name, get_current_user_id() ) );
		Shops::link( $id, $kept['site']['address'], $service );
		self::forget( get_current_user_id() );
		return get_post( $id );
	}

	/** Takes the site out of the account, or takes a request back before its site is begun. Nothing changes on the site itself. */
	public static function drop( int $id ): bool {
		return Care::mine( $id ) && ( Shops::data( $id )['linked'] || Shops::wished( $id ) ) && ! Trials::of( $id ) && wp_trash_post( $id );
	}
}
