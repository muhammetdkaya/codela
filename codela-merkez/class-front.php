<?php
/**
 * The opening of codela.dev: what is wanted, a shop or a firm's site, then a design, then the sign-in, and from there
 * to the sign of the store (assets/open.js). It is the front page of the theme with other content: the header, the
 * menu, the sign-in and the change from page to page are the theme's own, the same as on every other page of the site.
 * The page under it stays as it is and comes back the moment the opening is turned off.
 *
 * It is one of the templates of the site (codela_site_templates(), Ayarlar › Şablon): chosen, everyone sees it; not
 * chosen, nobody does, except whoever has the link to look at it. Who already has something in Nokta is taken there
 * instead, so the front page never asks an owner to open a store again. While members cannot open a store yet, what
 * they choose reaches the team as a request (Shops::ask()), so no free trial is promised.
 * Design: docs/2.1/merkez.md.
 */

namespace Codela\Merkez;

use Codela\Includes\StoreApp;

defined( 'ABSPATH' ) || exit;

final class Front {

	private const OPTION = 'codela_merkez_front';
	/** What links from elsewhere add to the address, and the way out; anything else in it asks for the page below. */
	private const MARKS  = '/^(utm_[a-z]+|gclid|fbclid|ref|giris|tasarim)$/';

	public static function register(): void {
		add_action( 'template_redirect', [ self::class, 'dispatch' ], 1 );
		add_filter( 'codela_site_templates', [ self::class, 'template' ] );
		add_filter( 'logout_redirect', [ self::class, 'after_logout' ] );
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
				'note'    => self::ready() ? '' : 'Üyelik metinleri hazır olana kadar üye mağaza açamaz; seçtiği tasarım sana istek olarak gelir.',
				'image'   => Plugin::asset( 'front/sablon.webp' ),
				'preview' => add_query_arg( 'acilis', $now['key'], home_url( '/' ) ),
				'on'      => 'all' === $now['who'],
				'set'     => [ self::class, 'use' ],
			],
		];
	}

	/** Who signs out stands at the sign-in, one step from being back. */
	public static function after_logout( $to ) {
		return 'all' === self::settings()['who'] && untrailingslashit( (string) $to ) === untrailingslashit( home_url() ) ? add_query_arg( 'giris', '1', home_url( '/' ) ) : $to;
	}

	public static function use( bool $on ): void {
		update_option( self::OPTION, [ 'who' => $on ? 'all' : '' ] + self::settings(), true );
		clean_post_cache( (int) get_option( 'page_on_front' ) ); // Whoever keeps copies of pages lets go of this one.
	}

	/* ------------------------------------------------------------ The page */

	/** Who is shown the opening: 'all', 'try' (the link to look at it), or '' for the page below. */
	private static function shown(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only says which page is drawn.
		$now   = 'codela-storefront' === get_template() ? self::settings() : [ 'who' => '', 'key' => '' ];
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
		// A member without a site has nothing to see in Nokta yet and still chooses a design.
		if ( 'all' === $shown && Shops::at_home( wp_get_current_user() ) ) {
			StoreApp::mark_private();
			$design = sanitize_key( wp_unslash( $_GET['tasarim'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- One of ours or nothing.
			wp_safe_redirect( Plugin::url( isset( Designs::index()[ $design ] ) ? 'ac/' . $design : '' ) );
			exit;
		}
		if ( is_user_logged_in() || 'all' !== $shown ) {
			StoreApp::mark_private();
		}
		self::draw( 'all' === $shown );
	}

	/** The theme draws its document as ever; only what stands between its header and the end of the page is ours. */
	private static function draw( bool $open ): void {
		$title = 'Codela · E-ticaret ve kurumsal site';
		$text  = self::soon() ? 'Markana uygun e-ticaret ve kurumsal site tasarımları. Beğendiğini seç, birlikte kuralım.' : 'Tasarımını seç, sitene adını ver. E-ticaret siteni 14 gün ücretsiz dene, kurumsal siten için teklif iste.';
		add_filter( 'template_include', static function ( $file ) {
			$soon = self::soon();
			ob_start();
			require __DIR__ . '/front/page.php';
			$GLOBALS['_wp_current_template_content'] = '<!-- wp:template-part {"slug":"header","area":"header"} /--><!-- wp:html -->' . ob_get_clean() . '<!-- /wp:html -->'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Where WordPress keeps what a block theme draws.
			return $file;
		}, PHP_INT_MAX );
		add_filter( 'body_class', static fn( $names ) => [ ...(array) $names, 'codela-opening' ] );
		add_filter( 'pre_get_document_title', static fn() => $title, PHP_INT_MAX );
		// What the site says of itself to search engines is about the page under this one.
		remove_action( 'wp_head', 'Codela\SEO\head', 20 );
		add_filter( 'wp_robots', static fn( $robots ) => $open ? (array) $robots : [ 'noindex' => true, 'nofollow' => true ], PHP_INT_MAX );
		add_action( 'wp_head', static function () use ( $title, $text ): void {
			echo '<style>html,body{background:' . esc_html( Plugin::GROUND ) . '}</style>' . "\n"; // Before any style sheet: the page is never white.
			echo '<meta name="description" content="' . esc_attr( $text ) . '">' . "\n";
			foreach ( [ 'type' => 'website', 'title' => $title, 'description' => $text, 'url' => home_url( '/' ), 'locale' => get_locale() ] as $key => $value ) {
				echo '<meta property="og:' . esc_attr( $key ) . '" content="' . esc_attr( $value ) . '">' . "\n";
			}
		}, 0 );
		add_action( 'wp_enqueue_scripts', static function (): void {
			// The parts of the page under this one.
			foreach ( [ wp_styles(), wp_scripts() ] as $all ) {
				$all->dequeue( array_values( array_filter( $all->queue, static fn( $name ) => str_starts_with( $name, 'codela-storefront-agency' ) && 'codela-storefront-agency-glass' !== $name ) ) );
			}
			wp_enqueue_style( 'codela-nokta-front', Plugin::asset( 'front.css' ), [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- It is in the address.
			wp_enqueue_script_module( 'codela-nokta-front', Plugin::asset( 'front.js' ), [], null );
		}, PHP_INT_MAX );
		add_action( 'wp_footer', static function (): void {
			wp_print_inline_script_tag( (string) wp_json_encode( self::data(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ), [ 'type' => 'application/json', 'id' => 'codela-front-data' ] );
		} );
	}

	/** Members cannot open anything yet; the team always can. */
	private static function soon(): bool {
		return ! Plugin::team() && ! self::ready();
	}

	/** What assets/front.js works with. */
	private static function data(): array {
		return Designs::all() + [
			'pictures' => plugins_url( 'assets/front/', FILE ),
			'version'  => VERSION,
			'next'     => Plugin::url(),
			'ahead'    => Plugin::ahead(),
			'signed'   => is_user_logged_in(),
		];
	}
}
