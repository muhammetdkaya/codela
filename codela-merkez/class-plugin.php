<?php
/**
 * Codela Nokta: the customer's Codela account on codela.dev, at /nokta/. It was called Merkez until January 2027; its
 * folder, its namespace and what it keeps in the database still are, because the site is wired to them.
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
require_once __DIR__ . '/class-designs.php';
require_once __DIR__ . '/class-front.php';
require_once __DIR__ . '/class-photos.php';
require_once __DIR__ . '/class-care.php';
require_once __DIR__ . '/class-links.php';
require_once __DIR__ . '/class-terms.php';
require_once __DIR__ . '/class-mail.php';
require_once __DIR__ . '/class-api.php';

final class Plugin {

	public const NAME = 'Codela Nokta';
	public const SLUG = 'nokta';
	/** The dark ground of the site itself (theme), of its opening and of the sign of a new store. */
	public const GROUND = '#09090c';
	/** The address it had before; links that were sent out still name it. */
	private const OLD  = 'merkez';
	private const NEXT = 'codela_merkez_next';

	public static function start(): void {
		add_action( 'init', [ Shops::class, 'register' ] );
		add_action( 'init', [ Talks::class, 'register' ] );
		Trials::register();
		Care::register();
		Front::register();
		Mail::register();
		add_action( 'rest_api_init', [ Api::class, 'register' ] );
		add_action( 'parse_request', [ self::class, 'moved' ], 1 );
		add_action( 'parse_request', [ self::class, 'dispatch' ], 1 );
		add_action( 'template_redirect', [ self::class, 'come_back' ], 0 );
		// Before the store panel's own redirect (30), which keeps a page that was asked for.
		add_filter( 'woocommerce_login_redirect', [ self::class, 'after_login' ], 25, 2 );
		add_filter( 'codela_store_app_page', [ self::class, 'beside' ] );
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_filter( 'all_plugins', [ self::class, 'named' ] );
	}

	/** The team has two panels here: this one, and that of the site itself. Each side menu begins with both, in the same place. */
	private static function places( bool $here ): array {
		return self::team() && StoreApp::active() ? [
			[ self::NAME, 'Müşterilerin siteleri', self::url(), 'store', $here ],
			[ (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'Bu sitenin kendi paneli', StoreApp::url(), 'monitor', ! $here ],
		] : [];
	}

	/** The site's own panel stands beside this one and looks the same: dark like the site, until the person chooses otherwise. */
	public static function beside( $page ): array {
		return [ 'places' => self::places( false ), 'shade' => 'dark' ] + (array) $page;
	}

	/** One line in WordPress that leads to Nokta itself. */
	public static function menu(): void {
		$hook = add_menu_page( self::NAME, self::NAME, 'manage_options', 'codela-merkez', '__return_null', 'dashicons-store', 59 );
		add_action( 'load-' . $hook, static function (): void {
			wp_safe_redirect( self::url() );
			exit;
		} );
	}

	/** The file WordPress reads its name from stands on the site by hand and is never written by a deployment. */
	public static function named( $plugins ): array {
		$plugins = (array) $plugins;
		foreach ( preg_grep( '#^codela-merkez/#', array_keys( $plugins ) ) as $file ) {
			$plugins[ $file ]['Name'] = $plugins[ $file ]['Title'] = self::NAME;
		}
		return $plugins;
	}

	/** An address from before the new name leads to the same page. */
	public static function moved(): void {
		$path = StoreApp::requested_path( home_url( '/' . self::OLD . '/' ) );
		if ( null === $path || ! preg_match( '#^[a-z0-9/-]*$#', $path ) || get_page_by_path( self::OLD, OBJECT, [ 'page', 'post' ] ) ) {
			return;
		}
		nocache_headers();
		wp_safe_redirect( self::url( $path ), 302 );
		exit;
	}

	public static function url( string $path = '' ): string {
		$path = trim( $path, '/' );
		return home_url( '/' . self::SLUG . '/' . ( '' === $path ? '' : $path . '/' ) );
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
				'store'    => self::NAME,
				'user'     => $team ? 'Codela ekibi' : $user->display_name,
				'name'     => $user->display_name,
				'email'    => $user->user_email,
				// Whether the address is proved to be theirs, and where a wrong one is changed.
				'known'    => Mail::known(),
				'account'  => esc_url_raw( wc_get_account_endpoint_url( 'edit-account' ) ),
				'home'     => esc_url_raw( home_url( '/' ) ),
				'team'     => $team,
				'letters'  => ! Care::quiet( $user->ID ),
				'trials'   => wp_parse_url( site_url(), PHP_URL_HOST ) . '/' . Trials::DIR . '/',
				'kinds'    => Trials::kinds(),
				'designs'  => Designs::index(),
				'wish'     => ! $team && ! Trials::for_members(),
				'terms'    => Terms::links(),
				'currency' => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES ),
				'decimals' => wc_get_price_decimals(),
				'comma'    => wc_get_price_decimal_separator(),
				'timezone' => wp_timezone_string(),
				'logout'   => html_entity_decode( wp_logout_url( home_url( '/' ) ) ),
			],
			'modules' => self::modules(),
			'entry'   => self::asset( 'app.js' ),
			'styles'  => [ self::asset( 'merkez.css' ), self::asset( 'open.css' ) ],
			// The sign of a new store stands on the dark ground of the opening, from the first paint.
			'ground'  => str_starts_with( $path, 'ac/' ) || '' === $path && ! $team && Trials::may_ask() ? self::GROUND : '',
			'shade'   => 'dark',
			'label'   => self::NAME . ' menüsü',
			'places'  => self::places( true ),
			'menu'    => [
				''        => $team ? [ 'Mağazalar', 'store' ] : [ 'Genel bakış', 'home' ],
				'destek'  => [ 'Destek', 'question', false, 'talks' ],
				'ayarlar' => [ 'Ayarlar', 'settings' ],
			],
		] );
	}

	public static function asset( string $file ): string {
		$full = __DIR__ . '/assets/' . $file;
		return add_query_arg( 'v', VERSION . '-' . ( is_file( $full ) ? (string) filemtime( $full ) : '0' ), plugins_url( 'assets/' . $file, FILE ) );
	}

	/** Module name => address, for the import map. */
	private static function modules(): array {
		$own = [ 'shops', 'trials', 'link', 'open', 'support', 'care' ];
		return array_intersect_key( StoreApp::modules(), array_flip( [ 'codela-panel/api', 'codela-panel/icons', 'codela-panel/ui', 'codela-panel/dock', 'codela-panel/machine', 'codela-panel/photo' ] ) )
			+ array_combine( array_map( static fn( $name ) => 'codela-merkez/' . $name, $own ), array_map( static fn( $name ) => self::asset( $name . '.js' ), $own ) );
	}

	/** What the sign's page is made of, for the opening to fetch beforehand. */
	public static function ahead(): array {
		return [ ...array_values( self::modules() ), StoreApp::asset( 'app.css' ), StoreApp::asset( 'shell.css' ), ...array_map( [ self::class, 'asset' ], [ 'app.js', 'merkez.css', 'open.css' ] ), plugins_url( 'assets/magaza-kapali.webp', FILE ), plugins_url( 'assets/magaza-acik.webp', FILE ) ];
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
		// Only a page of Nokta itself: the cookie names a path, never another address.
		return self::url( preg_match( '#^/[a-z0-9/-]*$#', $path ) ? $path : '' );
	}

	/** The team and who has a site start here, as they do from the front page. Only instead of My Account: a sign-in at the checkout stays there. */
	public static function after_login( $redirect, $user = null ) {
		$account = codela_account_url();
		return '' !== $account && untrailingslashit( remove_query_arg( 'sf_quick_auth', (string) $redirect ) ) === untrailingslashit( $account )
			? ( self::next() ?: ( $user instanceof \WP_User && Shops::at_home( $user ) ? self::url() : $redirect ) ) : $redirect;
	}

	public static function come_back(): void {
		if ( ! is_user_logged_in() || ! is_front_page() && ! is_account_page() ) {
			return;
		}
		$next = self::next();
		if ( '' !== $next ) {
			wp_safe_redirect( $next );
			exit;
		}
	}
}
