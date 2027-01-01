<?php
/**
 * "WordPress sitem var": this store in its owner's Codela account at codela.dev (2.1 P1-55).
 *
 * The owner starts it there and is sent to the page below, on their own site, with a key that works once. Saying
 * yes opens the store's panel and lets codela.dev ask, with that key and within minutes, whether this really is
 * the owner's store. The site never writes to codela.dev, and nothing but its name and address is told.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppAccount {

	private const HOME = 'https://codela.dev/merkez/';
	private const KEPT = 'codela_account';
	private const DOOR = 'codela_account';
	/** How long the yes may wait for its question. */
	private const WAIT = 15 * MINUTE_IN_SECONDS;
	private const WOO  = '9.0';

	public static function boot(): void {
		add_action( 'admin_post_' . self::DOOR, [ self::class, 'page' ] );
		add_action( 'admin_post_nopriv_' . self::DOOR, [ self::class, 'sign_in' ] );
		add_action( 'rest_api_init', [ self::class, 'register' ] );
		add_filter( 'codela_store_app_boot', [ self::class, 'mark' ] );
	}

	public static function register(): void {
		register_rest_route( StoreAppApi::NS, '/account', [ 'methods' => 'GET', 'callback' => [ self::class, 'state' ], 'permission_callback' => '__return_true' ] );
		register_rest_route( StoreAppApi::NS, '/account/confirm', [
			'methods'             => 'POST',
			'callback'            => [ self::class, 'confirm' ],
			'permission_callback' => '__return_true', // The key is the permission: the site's administrator let it in a moment ago.
			'args'                => [ 'token' => [ 'type' => 'string', 'required' => true, 'maxLength' => 100 ] ],
		] );
	}

	private static function home( string $path = '' ): string {
		/** Where the owner's Codela account is; another address only while the two are tried together. */
		return trailingslashit( (string) apply_filters( 'codela_account_home', self::HOME ) ) . $path;
	}

	/* ------------------------------------------------------------ What codela.dev may ask */

	/** What still stands in the way of the panel here; '' when nothing does. */
	public static function lacks(): string {
		if ( ! class_exists( 'WooCommerce' ) || ! defined( 'WC_VERSION' ) ) {
			return is_file( WP_PLUGIN_DIR . '/woocommerce/woocommerce.php' ) ? 'shop_off' : 'shop';
		}
		if ( version_compare( WC_VERSION, self::WOO, '<' ) ) {
			return 'shop_old';
		}
		// Without them the server looks for a folder called "panel".
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return 'links';
		}
		return StoreApp::path_available() ? '' : 'page';
	}

	public static function state(): \WP_REST_Response {
		return new \WP_REST_Response( [ 'lacks' => self::lacks() ], 200, [ 'Cache-Control' => 'no-store' ] );
	}

	/** Answers yes once, to the key that was let in here. */
	public static function confirm( \WP_REST_Request $request ) {
		$kept = (array) get_option( self::KEPT, [] );
		$hash = (string) ( $kept['hash'] ?? '' );
		if ( '' === $hash || (int) ( $kept['until'] ?? 0 ) < time() || ! hash_equals( $hash, hash( 'sha256', (string) $request['token'] ) ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		update_option( self::KEPT, [ 'since' => time() ], false );
		return new \WP_REST_Response( [ 'name' => StoreAppApi::text( get_bloginfo( 'name' ) ), 'panel' => StoreApp::url(), 'service' => StoreApp::service() ], 200, [ 'Cache-Control' => 'no-store' ] );
	}

	/** The panel of a store that is in an account shows the way there; a helper has nothing to do in it. */
	public static function mark( $boot ): array {
		$kept = (array) get_option( self::KEPT, [] );
		return (array) $boot + ( empty( $kept['since'] ) || StoreAppTeam::duty() ? [] : [ 'account' => self::home() ] );
	}

	/* ------------------------------------------------------------ The owner's yes */

	private static function token(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shown back in the form; the yes itself carries a nonce.
		$token = isset( $_REQUEST['token'] ) && is_string( $_REQUEST['token'] ) ? wp_unslash( $_REQUEST['token'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked letter by letter below.
		return preg_match( '/^[A-Za-z0-9]{40,64}$/D', $token ) ? $token : '';
	}

	/** What the account says this site is for: 'hizmet' when its owner asked for a site that offers a service, '' when nothing was said. */
	private static function kind(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Compared only; the yes itself carries a nonce.
		return 'hizmet' === ( $_REQUEST['tur'] ?? '' ) ? 'hizmet' : '';
	}

	/** The address of the question, for after a sign-in. */
	private static function again( string $token ): string {
		return add_query_arg( [ 'action' => self::DOOR, 'token' => $token ] + array_filter( [ 'tur' => self::kind() ] ), admin_url( 'admin-post.php' ) );
	}

	/** Signing in ends back on the question. */
	public static function sign_in(): void {
		nocache_headers();
		wp_safe_redirect( wp_login_url( self::again( self::token() ) ) );
		exit;
	}

	public static function page(): void {
		$token = self::token();
		$lacks = self::lacks();
		$may   = current_user_can( 'manage_options' );
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			check_admin_referer( self::DOOR . $token );
			if ( '' !== $token && $may && '' === $lacks ) {
				self::accept( $token );
				// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- A fixed address: the account the owner came from.
				wp_redirect( self::home( 'magaza/bagla/' ), 303, 'Codela' );
				exit;
			}
		}
		$codela_ask = [
			'site'  => StoreAppApi::text( get_bloginfo( 'name' ) ) ?: (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'host'  => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'token' => $token,
			'nonce' => self::DOOR . $token,
			'door'  => self::DOOR,
			'kind'  => 'hizmet' === self::kind() && ! StoreApp::service(),
			'back'  => self::home( 'magaza/bagla/' ),
			'wrong' => '' === $token ? 'link' : ( $may ? $lacks : 'who' ),
			'other' => wp_login_url( self::again( $token ), true ),
		];
		nocache_headers();
		status_header( 200 );
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Frame-Options: DENY' );
		require CODELA_PLUGIN_DIR . 'store-app/account.php';
		exit;
	}

	/** Opens the panel and keeps the key's print, never the key. */
	private static function accept( string $token ): void {
		$settings = get_option( 'codela_settings', [] );
		$settings = is_array( $settings ) ? $settings : [];
		$change   = ( empty( $settings[ StoreApp::SETTING ] ) ? [ StoreApp::SETTING => 1 ] : [] ) + ( 'hizmet' === self::kind() && ! StoreApp::service() ? [ StoreApp::KIND => 'service' ] : [] );
		if ( $change ) {
			update_option( 'codela_settings', $change + $settings );
		}
		$kept = (array) get_option( self::KEPT, [] );
		update_option( self::KEPT, [ 'hash' => hash( 'sha256', $token ), 'until' => time() + self::WAIT ] + array_intersect_key( $kept, [ 'since' => 0 ] ), false );
	}
}
