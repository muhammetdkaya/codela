<?php
/**
 * Codela Merkez: the customer's Codela account on codela.dev, at /merkez/.
 *
 * It runs on the store app's page and machine (store-app/), with pages of its own.
 * What it shows is written by the Codela team by hand until a hosting company is connected.
 * Design: docs/2.1/merkez.md.
 */

namespace Codela\Merkez;

use Codela\Includes\StoreApp;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-shops.php';
require_once __DIR__ . '/class-talks.php';
require_once __DIR__ . '/class-trials.php';
require_once __DIR__ . '/class-photos.php';
require_once __DIR__ . '/class-care.php';
require_once __DIR__ . '/class-links.php';
require_once __DIR__ . '/class-terms.php';
require_once __DIR__ . '/class-api.php';

final class Plugin {

	public const SLUG = 'merkez';
	private const NEXT = 'codela_merkez_next';

	public static function start(): void {
		add_action( 'init', [ Shops::class, 'register' ] );
		add_action( 'init', [ Talks::class, 'register' ] );
		Trials::register();
		Care::register();
		add_action( 'rest_api_init', [ Api::class, 'register' ] );
		add_action( 'parse_request', [ self::class, 'dispatch' ], 1 );
		add_action( 'template_redirect', [ self::class, 'come_back' ], 1 );
		// Before the store panel's own redirect (30), which keeps a page that was asked for.
		add_filter( 'woocommerce_login_redirect', [ self::class, 'after_login' ], 25, 2 );
		add_action( 'admin_menu', [ self::class, 'menu' ] );
	}

	/** One line in WordPress that leads to Merkez itself. */
	public static function menu(): void {
		$hook = add_menu_page( 'Codela Merkez', 'Codela Merkez', 'manage_options', 'codela-merkez', '__return_null', 'dashicons-store', 59 );
		add_action( 'load-' . $hook, static function (): void {
			wp_safe_redirect( self::url() );
			exit;
		} );
	}

	public static function url( string $path = '' ): string {
		return home_url( '/' . self::SLUG . '/' . ( '' === $path ? '' : trim( $path, '/' ) . '/' ) );
	}

	/** The Codela team looks after every store; everyone else sees only their own. */
	public static function team(): bool {
		return current_user_can( 'manage_options' );
	}

	public static function dispatch(): void {
		$path = StoreApp::requested_path( self::url() );
		if ( null === $path || get_page_by_path( self::SLUG, OBJECT, [ 'page', 'post' ] ) ) {
			return;
		}
		StoreApp::mark_private();
		if ( ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', [ 'GET', 'HEAD' ], true ) ) {
			status_header( 405 );
			exit;
		}
		if ( ! is_user_logged_in() ) {
			// The site's own sign-in always ends on My Account; this remembers where the person was going.
			self::remember( $path );
			wp_safe_redirect( wp_login_url( self::url( $path ) ) );
			exit;
		}
		if ( '/verilerim' === rtrim( '/' . ltrim( $path, '/' ), '/' ) ) {
			Care::send_file();
			exit;
		}
		if ( Photos::send( $path ) ) {
			exit;
		}
		$user = wp_get_current_user();
		$team = self::team();
		StoreApp::page( [
			'boot'    => [
				'root'     => esc_url_raw( rest_url( Api::NS . '/merkez/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'base'     => (string) wp_parse_url( self::url(), PHP_URL_PATH ),
				'store'    => 'Codela Merkez',
				'user'     => $team ? 'Codela ekibi' : $user->display_name,
				'name'     => $user->display_name,
				'email'    => $user->user_email,
				'home'     => esc_url_raw( home_url( '/' ) ),
				'team'     => $team,
				'letters'  => ! Care::quiet( $user->ID ),
				'trials'   => wp_parse_url( site_url(), PHP_URL_HOST ) . '/' . Trials::DIR . '/',
				'kinds'    => Trials::kinds(),
				'terms'    => Terms::links(),
				'currency' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES ),
				'decimals' => wc_get_price_decimals(),
				'comma'    => wc_get_price_decimal_separator(),
				'timezone' => wp_timezone_string(),
				'logout'   => html_entity_decode( wp_logout_url( home_url( '/' ) ) ),
			],
			'modules' => array_intersect_key( StoreApp::modules(), array_flip( [ 'codela-panel/api', 'codela-panel/icons', 'codela-panel/ui', 'codela-panel/dock', 'codela-panel/machine', 'codela-panel/photo' ] ) )
				+ [ 'codela-merkez/shops' => self::asset( 'shops.js' ), 'codela-merkez/trials' => self::asset( 'trials.js' ), 'codela-merkez/link' => self::asset( 'link.js' ), 'codela-merkez/open' => self::asset( 'open.js' ), 'codela-merkez/support' => self::asset( 'support.js' ), 'codela-merkez/care' => self::asset( 'care.js' ) ],
			'entry'   => self::asset( 'app.js' ),
			'styles'  => [ self::asset( 'merkez.css' ), self::asset( 'open.css' ) ],
			'label'   => 'Codela Merkez menüsü',
			'menu'    => [
				''        => $team ? [ 'Mağazalar', 'store' ] : [ 'Genel bakış', 'home' ],
				'destek'  => [ 'Destek', 'question', false, 'talks' ],
				'ayarlar' => [ 'Ayarlar', 'settings' ],
			],
		] );
	}

	private static function asset( string $file ): string {
		$full = __DIR__ . '/assets/' . $file;
		return add_query_arg( 'v', VERSION . '-' . ( is_file( $full ) ? (string) filemtime( $full ) : '0' ), plugins_url( 'assets/' . $file, FILE ) );
	}


	/* ------------------------------------------------------------ Coming back after the sign-in */

	private static function remember( ?string $path ): void {
		if ( ! headers_sent() ) {
			setcookie( self::NEXT, null === $path ? '' : '/' . $path, [ 'expires' => null === $path ? 1 : time() + 15 * MINUTE_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN ?: '', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ] );
		}
	}

	/** The remembered page, once; '' when nobody was on the way here. */
	private static function next(): string {
		if ( ! isset( $_COOKIE[ self::NEXT ] ) ) {
			return '';
		}
		$path = sanitize_text_field( wp_unslash( $_COOKIE[ self::NEXT ] ) );
		self::remember( null );
		// Only a page of Merkez itself: the cookie names a path, never another address.
		return self::url( preg_match( '#^/[a-z0-9/-]*$#', $path ) ? $path : '' );
	}

	/** The team starts here, not in the site's own store panel. Only instead of My Account: a sign-in at the checkout stays there. */
	public static function after_login( $redirect, $user = null ) {
		$account = codela_account_url();
		return '' !== $account && untrailingslashit( remove_query_arg( 'sf_quick_auth', (string) $redirect ) ) === untrailingslashit( $account )
			? ( self::next() ?: ( $user instanceof \WP_User && user_can( $user, 'manage_options' ) ? self::url() : $redirect ) ) : $redirect;
	}

	public static function come_back(): void {
		if ( ! is_user_logged_in() || ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		$next = self::next();
		if ( '' !== $next ) {
			wp_safe_redirect( $next );
			exit;
		}
	}
}
