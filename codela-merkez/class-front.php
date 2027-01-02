<?php
/**
 * The opening of codela.dev: what is wanted, a shop or a firm's site, then a design, then the sign-in, and from there
 * to the sign of the store (assets/open.js). It stands on the front page's own address and prints a page of its own:
 * the theme and the page under it stay as they are and come back the moment it is turned off.
 *
 * It is one of the templates of the site (codela_site_templates(), Ayarlar › Şablon): chosen, everyone sees it; not
 * chosen, nobody does, except whoever has the link to look at it. Who already has something in Nokta is taken there
 * instead, so the front page never asks an owner to open a store again. While members cannot open a store yet, it shows the
 * designs and leads to the contact page, so it never promises a door that is closed.
 * Design: docs/2.1/merkez.md.
 */

namespace Codela\Merkez;

use Codela\Includes\StoreApp;

defined( 'ABSPATH' ) || exit;

final class Front {

	private const OPTION = 'codela_merkez_front';
	/** What links from elsewhere add to the address; anything else in it asks for the page below. */
	private const MARKS  = '/^(utm_[a-z]+|gclid|fbclid|ref)$/';

	public static function register(): void {
		add_action( 'template_redirect', [ self::class, 'dispatch' ], 1 );
		add_filter( 'codela_site_templates', [ self::class, 'template' ] );
	}

	/* ------------------------------------------------------------ Settings */

	private static function settings(): array {
		$saved = (array) get_option( self::OPTION, [] );
		return [ 'who' => 'all' === ( $saved['who'] ?? '' ) ? 'all' : '', 'key' => (string) ( $saved['key'] ?? '' ) ];
	}

	/** May a visitor really open what the page shows? */
	private static function ready(): bool {
		return Trials::for_members() && in_array( 'ready', Trials::settings()['samples'], true );
	}

	/** The opening among the templates of the site. */
	public static function template( $all ): array {
		$now = self::settings();
		if ( '' === $now['key'] ) {
			$now['key'] = wp_generate_password( 24, false );
			update_option( self::OPTION, $now, true );
		}
		return (array) $all + [
			'nokta' => [
				'name'    => 'Codela açılışı',
				'text'    => 'Ziyaretçi e-ticaret ya da kurumsalı seçer, tasarımlara bakar, sitesini açar. Yalnız ana sayfanın yerine geçer; ajans sayfaların durur.',
				'note'    => self::ready() ? '' : 'Üyelik metinleri hazır olana kadar ziyaretçi yalnız tasarımlara bakar, düğme onu İletişim sayfasına götürür.',
				'image'   => Plugin::asset( 'front/sablon.webp' ),
				'preview' => add_query_arg( 'acilis', $now['key'], home_url( '/' ) ),
				'on'      => 'all' === $now['who'],
				'set'     => [ self::class, 'use' ],
			],
		];
	}

	public static function use( bool $on ): void {
		update_option( self::OPTION, [ 'who' => $on ? 'all' : '' ] + self::settings(), true );
		clean_post_cache( (int) get_option( 'page_on_front' ) ); // Whoever keeps copies of pages lets go of this one.
	}

	/* ------------------------------------------------------------ The page */

	/** Who is shown the opening: 'all', 'try' (the link to look at it), or '' for the page below. */
	private static function shown(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only says which page is drawn.
		$now   = self::settings();
		$asked = isset( $_GET['acilis'] ) && is_string( $_GET['acilis'] ) ? sanitize_text_field( wp_unslash( $_GET['acilis'] ) ) : null;
		if ( null !== $asked ) {
			return '' !== $now['key'] && hash_equals( $now['key'], $asked ) ? 'try' : '';
		}
		foreach ( array_keys( $_GET ) as $name ) {
			if ( ! preg_match( self::MARKS, (string) $name ) ) {
				return '';
			}
		}
		// phpcs:enable
		return $now['who'];
	}

	public static function dispatch(): void {
		if ( ! is_front_page() || is_customize_preview() || is_preview() || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', [ 'GET', 'HEAD' ], true ) ) {
			return;
		}
		$shown = self::shown();
		if ( '' === $shown ) {
			return;
		}
		if ( 'all' === $shown && self::at_home() ) {
			StoreApp::mark_private();
			wp_safe_redirect( Plugin::url() );
			exit;
		}
		$open = 'all' === $shown;
		// A visitor's page is the same for everyone and holds no key of a form, so it may be kept by a cache.
		if ( is_user_logged_in() || ! $open ) {
			StoreApp::mark_private();
		} else {
			header( 'X-Frame-Options: SAMEORIGIN' );
		}
		status_header( 200 );
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		if ( 'HEAD' !== $_SERVER['REQUEST_METHOD'] ) {
			$codela_front = self::data();
			$codela_index = $open;
			$codela_soon  = self::soon();
			require __DIR__ . '/front/page.php';
		}
		exit;
	}

	/** The team, and a member with a site. A member without one has nothing to see in Nokta yet and still chooses a design. */
	private static function at_home(): bool {
		return Plugin::team() || is_user_logged_in() && Shops::all();
	}

	/** Members cannot open anything yet; the team always can. */
	private static function soon(): bool {
		return ! Plugin::team() && ! self::ready();
	}

	/** What assets/front.js works with. */
	private static function data(): array {
		$account = codela_account_url();
		return Designs::all() + [
			'pictures' => plugins_url( 'assets/front/', FILE ),
			'version'  => VERSION,
			'next'     => Plugin::url(),
			'ahead'    => Plugin::ahead(),
			'signed'   => is_user_logged_in(),
			'contact'  => self::soon() ? self::links()['İletişim'] ?? $account : '',
			'account'  => $account,
			// The theme tells whether an address has a membership and hands out the keys of WooCommerce's own forms.
			'ask'      => '' !== $account && has_action( 'wp_ajax_nopriv_codela_sf_auth_lookup' ) && has_action( 'wp_ajax_nopriv_codela_sf_account_form_state' ) ? admin_url( 'admin-ajax.php' ) : '',
			'password' => 'yes' !== get_option( 'woocommerce_registration_generate_password' ),
			'lost'     => wp_lostpassword_url(),
			'google'   => function_exists( 'codela_sf_google_enabled' ) && codela_sf_google_enabled(),
		];
	}

	/** The pages a visitor may want to read before trusting us; only those that are there. */
	public static function links(): array {
		$out = [];
		foreach ( [ 'hakkimizda' => 'Hakkımızda', 'iletisim' => 'İletişim' ] as $slug => $name ) {
			$page = get_page_by_path( $slug );
			if ( $page && 'publish' === $page->post_status ) {
				$out[ $name ] = (string) get_permalink( $page );
			}
		}
		$privacy = get_privacy_policy_url();
		return $out + ( '' === $privacy ? [] : [ 'Gizlilik' => $privacy ] );
	}
}
