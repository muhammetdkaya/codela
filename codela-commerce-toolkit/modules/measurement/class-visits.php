<?php
/**
 * Reklam ve ölçüm: Google Analytics, Meta and TikTok on the shop's own pages, and the shop's goods as
 * a list for Google Merchant (2.1 P1-47).
 *
 * The owner writes one number; there is no key and nothing of it is secret. Nothing of these firms is
 * loaded and no cookie of theirs is set until the visitor has said yes (assets/codela-visit.js asks).
 * Until a firm is connected the shop's pages carry nothing of this.
 *
 * - Whoever works in the shop is not counted, and pages with a visitor's own details (the account, paying
 *   an old order) are never measured. No name, e-mail, phone or address is handed over.
 * - A sale is told once per browser, with the order's number, and only for an order that stands.
 */

namespace Codela\Modules\Measurement;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppConnections;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Visits {

	private const OPTION = 'codela_visit';
	/** The visitor's answer: "google:1,meta:0.1735380000", one mark for each firm that was asked about. */
	private const ANSWER = 'codela_cerez';
	/** What has just gone into the basket, until the page has told it; only for a visitor who said yes. */
	private const ADDED  = 'codela_eklenen';
	/** Opens the question again: the link "Çerez tercihleri", and the owner's look at it. */
	private const ASK    = 'cerez';

	/** firm => how its number looks. */
	private const FIRMS = [
		'google' => '/\bG-[A-Z0-9]{6,14}\b/',
		'meta'   => '/\b[0-9]{13,20}\b/',
		'tiktok' => '/\b(?=[A-Z0-9]*[A-Z])(?=[A-Z0-9]*[0-9])[A-Z0-9]{18,24}\b/',
	];

	public static function boot(): void {
		add_action( 'wp_enqueue_scripts', [ self::class, 'page' ], 30 );
		add_action( 'wp_head', [ self::class, 'back' ], 0 );
		add_action( 'woocommerce_add_to_cart', [ self::class, 'added' ], 20, 4 );
		add_filter( 'render_block_codela/storefront-footer', [ self::class, 'footer' ] );
		add_filter( 'the_content', [ self::class, 'policy' ], 20 );
		add_action( 'rest_api_init', [ self::class, 'door' ] );
		add_filter( 'woocommerce_product_data_store_cpt_get_products_query', [ self::class, 'own' ], 10, 2 );
	}

	public static function register(): void {
		$firm = [ 'firm' => [ 'type' => 'string', 'required' => true, 'enum' => array_keys( self::FIRMS ) ] ];
		StoreAppApi::route( 'links/visit/(?P<firm>[a-z]+)', 'POST', 'connect', StorePanel::CAP, $firm + [ 'id' => [ 'type' => 'string', 'required' => true, 'maxLength' => 6000 ] ], self::class );
		StoreAppApi::route( 'links/visit/(?P<firm>[a-z]+)/remove', 'POST', 'remove', StorePanel::CAP, $firm, self::class );
		StoreAppApi::route( 'links/ads', 'POST', 'ads', StorePanel::CAP, [ 'on' => [ 'type' => 'boolean', 'required' => true ] ], self::class );
		StoreAppApi::route( 'links/goods', 'POST', 'goods', StorePanel::CAP, [ 'on' => [ 'type' => 'boolean', 'required' => true ] ], self::class );
	}

	/* ------------------------------------------------------------ The connection */

	private static function kept(): array {
		return (array) get_option( self::OPTION, [] ) + [ 'google' => '', 'meta' => '', 'tiktok' => '', 'ads' => false, 'goods' => '' ];
	}

	public static function linked(): bool {
		return (bool) array_filter( array_diff_key( self::kept(), [ 'ads' => 0 ] ) );
	}

	private static function keep( array $change ): array {
		update_option( self::OPTION, $change + self::kept(), true );
		self::linked() ? StoreAppConnections::open( 'measurement' ) : StoreAppConnections::close( 'measurement' );
		return [ 'visit' => self::link() ];
	}

	/** Whose question the visitor is asked: each connected firm, and Google's ads on their own. */
	private static function firms(): array {
		$kept = self::kept();
		return ! StoreAppConnections::runs( 'measurement' ) ? [] : array_filter( [ 'google' => $kept['google'], 'ads' => $kept['google'] && $kept['ads'] ? 'on' : '', 'meta' => $kept['meta'], 'tiktok' => $kept['tiktok'] ] );
	}

	public static function link(): array {
		$kept = self::kept();
		$can  = StoreAppConnections::allowed();
		return [
			'can'    => $can,
			'google' => $can ? $kept['google'] : '',
			'ads'    => (bool) $kept['ads'],
			'meta'   => $can ? $kept['meta'] : '',
			'tiktok' => $can ? $kept['tiktok'] : '',
			'goods'  => $can && $kept['goods'] ? [ 'url' => self::address( $kept['goods'] ), 'count' => (int) wc_get_products( self::listed() + [ 'limit' => 1, 'paginate' => true ] )->total ] : null,
			'look'   => add_query_arg( self::ASK, 'goster', home_url( '/' ) ),
		];
	}

	/** The number, or the whole piece of code the firm shows with the number in it. */
	public static function connect( \WP_REST_Request $request ) {
		if ( ! StoreAppConnections::allowed() ) {
			return StoreAppApi::fail( 'forbidden', 403 );
		}
		$firm = (string) $request['firm'];
		$text = (string) $request['id'];
		if ( ! preg_match( self::FIRMS[ $firm ], 'meta' === $firm ? $text : strtoupper( $text ), $found ) ) {
			return StoreAppApi::fail( 'visit_' . $firm, 422 );
		}
		return self::keep( [ $firm => $found[0] ] );
	}

	public static function remove( \WP_REST_Request $request ): array {
		$firm = (string) $request['firm'];
		return self::keep( [ $firm => '' ] + ( 'google' === $firm ? [ 'ads' => false ] : [] ) );
	}

	/** "Google reklamım var": the visitor is then asked about ads too, and Google may use the visit for them. */
	public static function ads( \WP_REST_Request $request ): array {
		return self::keep( [ 'ads' => $request['on'] && '' !== self::kept()['google'] ] );
	}

	/** The list of goods gets an address nobody can guess; closing it makes that address worthless for good. */
	public static function goods( \WP_REST_Request $request ) {
		if ( $request['on'] && ! StoreAppConnections::allowed() ) {
			return StoreAppApi::fail( 'forbidden', 403 );
		}
		return self::keep( [ 'goods' => $request['on'] ? ( self::kept()['goods'] ?: bin2hex( random_bytes( 12 ) ) ) : '' ] );
	}

	/* -------------------------------------------------------------- The shop's pages */

	/** The shop speaks Turkish, and English to everybody else. */
	private static function say( string $tr, string $en ): string {
		return 0 === strpos( determine_locale(), 'tr' ) ? $tr : $en;
	}

	private static function staff(): bool {
		return current_user_can( 'edit_shop_orders' ) || current_user_can( 'edit_products' ) || current_user_can( 'edit_posts' );
	}

	private static function asked(): bool {
		return isset( $_GET[ self::ASK ] ) && 'goster' === $_GET[ self::ASK ]; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only opens a question.
	}

	/** Pages about one person: they are not measured, and their address may carry a key. */
	private static function closed(): bool {
		return is_account_page() || is_customize_preview() || is_preview() || is_wc_endpoint_url( 'order-pay' );
	}

	public static function page(): void {
		$firms = self::firms();
		$staff = self::staff();
		if ( ! $firms || is_admin() || self::closed() || $staff && ! self::asked() ) {
			return;
		}
		$path = __DIR__ . '/assets/codela-visit.js';
		wp_enqueue_script( 'codela-visit', CODELA_PLUGIN_URL . 'modules/measurement/assets/codela-visit.js', [], (string) filemtime( $path ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
		$data = [
			'firms'    => $firms,
			'look'     => $staff,
			'open'     => self::asked(),
			'path'     => COOKIEPATH ?: '/',
			'currency' => get_woocommerce_currency(),
			'policy'   => get_privacy_policy_url(),
			'page'     => $staff ? null : self::about(),
			'words'    => [
				'name'   => self::say( 'Çerez tercihleri', 'Cookie choices' ),
				'count'  => self::say( 'Ziyaretleri saymak için çerez kullanabilir miyiz?', 'May we use cookies to count visits?' ),
				'ads'    => self::say( 'Size uygun reklam göstermek için çerez kullanabilir miyiz?', 'May we use cookies to show you relevant ads?' ),
				'both'   => self::say( 'Ziyaretleri saymak ve size uygun reklam göstermek için çerez kullanabilir miyiz?', 'May we use cookies to count visits and show you relevant ads?' ),
				'yes'    => self::say( 'Kabul et', 'Accept' ),
				'no'     => self::say( 'Reddet', 'Reject' ),
				'more'   => self::say( 'Ayrıntılar', 'Details' ),
				'counts' => self::say( 'Ziyaret sayımı', 'Counting visits' ),
				'shows'  => self::say( 'Reklam', 'Advertising' ),
				'some'   => self::say( 'Yalnız seçtiğime izin ver', 'Allow only what I chose' ),
				'far'    => self::say( 'Bilgiler bu firmaların yurt dışındaki sunucularına da gider. Kararınızı “Çerez tercihleri”nden değiştirebilirsiniz.', 'These companies also keep the information on servers abroad. You can change your mind under “Cookie choices”.' ),
				'read'   => self::say( 'Gizlilik politikası', 'Privacy policy' ),
			],
		];
		wp_add_inline_script( 'codela-visit', 'window.codelaVisit=' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . ';', 'before' );
	}

	/** What happens on this page, if it is something a firm counts. */
	private static function about(): ?array {
		if ( is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			return $product && $product->is_purchasable() && ! post_password_required( $product->get_id() ) ? [ 'kind' => 'view', 'items' => [ self::item( $product, 1 ) ], 'value' => self::price( $product ) ] : null;
		}
		if ( is_order_received_page() ) {
			return self::sale();
		}
		if ( ! is_checkout() || ! WC()->cart || WC()->cart->is_empty() ) {
			return null;
		}
		$items = [];
		foreach ( WC()->cart->get_cart() as $line ) {
			$items[] = self::item( $line['data'], (float) $line['quantity'] );
		}
		return [ 'kind' => 'checkout', 'items' => $items, 'value' => round( (float) WC()->cart->get_total( 'edit' ), 2 ), 'mark' => WC()->cart->get_cart_hash() ];
	}

	/** The product's categories, the deepest first; the one every product falls into by itself says nothing. */
	private static function sorts( int $id ): array {
		return array_values( array_filter( wc_get_product_terms( $id, 'product_cat', [ 'orderby' => 'parent', 'order' => 'DESC' ] ), static fn( $term ) => (int) get_option( 'default_product_cat' ) !== $term->term_id ) );
	}

	private static function price( \WC_Product $product ): float {
		return round( (float) wc_get_price_to_display( $product ), 2 );
	}

	/** `id` is the product, `unit` the size or colour that is sold: the list of goods knows them by the latter. */
	private static function item( \WC_Product $product, float $count, ?float $price = null ): array {
		$parent = $product->get_parent_id() ?: $product->get_id();
		$sorts  = self::sorts( $parent );
		return array_filter( [
			'id'      => (string) $parent,
			'unit'    => (string) $product->get_id(),
			'many'    => $product->is_type( 'variable' ),
			'name'    => StoreAppApi::text( $product->get_parent_id() ? $product->get_title() : $product->get_name() ),
			'variant' => $product instanceof \WC_Product_Variation ? StoreAppApi::text( wp_strip_all_tags( wc_get_formatted_variation( $product, true, false ) ) ) : '',
			'sort'    => $sorts ? StoreAppApi::text( $sorts[0]->name ) : '',
		] ) + [ 'price' => $price ?? self::price( $product ), 'count' => $count ];
	}

	/** The order somebody has just given. An order that failed, or still waits for its card, is no sale; nor is an old page opened again. */
	private static function sale(): ?array {
		$order = wc_get_order( absint( get_query_var( 'order-received' ) ) );
		$key   = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The order's own key, compared only.
		if ( ! $order instanceof \WC_Order || '' === $key || ! hash_equals( $order->get_order_key(), $key )
			|| $order->has_status( [ 'failed', 'cancelled', 'refunded', 'pending', 'checkout-draft' ] )
			|| ! $order->get_date_created() || $order->get_date_created()->getTimestamp() < time() - 2 * DAY_IN_SECONDS ) {
			return null;
		}
		$items = [];
		foreach ( $order->get_items() as $item ) {
			$product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
			if ( $product && $item->get_quantity() > 0 ) {
				$items[] = self::item( $product, (float) $item->get_quantity(), round( (float) $order->get_item_total( $item, true, false ), 2 ) );
			}
		}
		return [
			'kind'     => 'sale',
			'number'   => (string) $order->get_order_number(),
			'order'    => $order->get_id(),
			'value'    => round( (float) $order->get_total(), 2 ),
			'tax'      => round( (float) $order->get_total_tax(), 2 ),
			'shipping' => round( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax(), 2 ),
			'coupon'   => implode( ',', $order->get_coupon_codes() ),
			'items'    => $items,
		];
	}

	/** Firms read the page's address, and here it carries the order's key: the script takes the key out, and a page opened again gets it back from this tab. */
	public static function back(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Looks only whether they are there.
		$keyed = isset( $_GET['key'] ) || isset( $_GET['login'] );
		// phpcs:enable
		if ( ! self::firms() ) {
			return;
		}
		if ( $keyed && self::closed() ) {
			// These pages are not measured, but the next one would tell where the visitor came from.
			echo '<meta name="referrer" content="strict-origin">' . "\n";
		} elseif ( ! $keyed && is_order_received_page() ) {
			wp_print_inline_script_tag( '(function(){try{var q=sessionStorage.getItem("codela:"+location.pathname);if(q&&/[?&]key=/.test(q))location.replace(location.pathname+q)}catch(e){}})();' );
		}
	}

	/** Whether this visitor said yes to any firm that is still connected. */
	private static function allowed(): bool {
		$answer = isset( $_COOKIE[ self::ANSWER ] ) && is_string( $_COOKIE[ self::ANSWER ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::ANSWER ] ) ) : '';
		foreach ( array_keys( self::firms() ) as $firm ) {
			if ( preg_match( '/\b' . $firm . ':1\b/', $answer ) ) {
				return true;
			}
		}
		return false;
	}

	/** A basket is filled in many ways (a tap on the list, the product's page, a link); all of them pass here. */
	public static function added( $key, $product, $count, $variation ): void {
		if ( headers_sent() || ! self::allowed() || self::staff() ) {
			return;
		}
		$goods = wc_get_product( $variation ?: $product );
		if ( ! $goods ) {
			return;
		}
		$old  = isset( $_COOKIE[ self::ADDED ] ) && is_string( $_COOKIE[ self::ADDED ] ) ? json_decode( (string) base64_decode( strtr( wp_unslash( $_COOKIE[ self::ADDED ] ), '-_', '+/' ), true ), true ) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Our own list, only counted and handed back to the same browser.
		$list = array_slice( array_merge( is_array( $old ) && wp_is_numeric_array( $old ) ? $old : [], [ self::item( $goods, (float) $count ) ] ), -5 );
		$text = rtrim( strtr( base64_encode( (string) wp_json_encode( $list ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A list of products in a cookie.
		if ( strlen( $text ) < 3500 ) {
			$_COOKIE[ self::ADDED ] = $text;
			setcookie( self::ADDED, $text, [ 'expires' => time() + 10 * MINUTE_IN_SECONDS, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => false, 'samesite' => 'Lax' ] );
		}
	}

	/* ------------------------------------------------------------ Changing one's mind */

	private static function again(): string {
		return '<a href="' . esc_url( add_query_arg( self::ASK, 'goster', home_url( '/' ) ) ) . '" rel="nofollow" data-codela-cerez>' . esc_html( self::say( 'Çerez tercihleri', 'Cookie choices' ) ) . '</a>';
	}

	public static function footer( $html ): string {
		$html = (string) $html;
		if ( '' === $html || ! self::firms() ) {
			return $html;
		}
		$last = strrpos( $html, '</nav>' );
		if ( false !== $last ) {
			return substr_replace( $html, self::again(), $last, 0 );
		}
		$end = strrpos( $html, '</div></footer>' );
		return false === $end ? $html : substr_replace( $html, '<nav class="sf-footer-links">' . self::again() . '</nav>', $end, 0 );
	}

	/** The privacy page says by itself which firms get what. */
	public static function policy( $content ): string {
		$content = (string) $content;
		$firms   = self::firms();
		if ( ! $firms || ! is_privacy_policy() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$rows = array_intersect_key( [
			'google' => [ 'Google Analytics', self::say( 'ziyaretleri ve satışları saymak', 'counting visits and sales' ), '_ga, _ga_*' ],
			'ads'    => [ 'Google Ads', self::say( 'reklam', 'advertising' ), '_gcl_*' ],
			'meta'   => [ 'Meta (Facebook, Instagram)', self::say( 'reklam', 'advertising' ), '_fbp, _fbc' ],
			'tiktok' => [ 'TikTok', self::say( 'reklam', 'advertising' ), '_ttp, ttcsid' ],
		], $firms );
		$list = '';
		foreach ( $rows as [ $name, $why, $cookies ] ) {
			$list .= '<li><strong>' . esc_html( $name ) . '</strong>: ' . esc_html( $why ) . ' (' . esc_html( $cookies ) . ')</li>';
		}
		return $content . '<section class="codela-cerez"><h2>' . esc_html( self::say( 'Çerezler', 'Cookies' ) ) . '</h2><p>'
			. esc_html( self::say( 'Yalnız izin verirseniz şu firmaların çerezleri kullanılır. Gezdiğiniz sayfalar, baktığınız ve aldığınız ürünler ile sipariş tutarı bu firmalara, yurt dışındaki sunucularına da gider; adınız, telefonunuz ve adresiniz gitmez.', 'Only if you allow it, cookies of these companies are used. The pages you visit, the products you look at and buy and the order total go to them, also to servers abroad; your name, phone and address do not.' ) )
			. '</p><ul>' . $list . '</ul><p>' . self::again() . '</p></section>';
	}

	/* --------------------------------------------------- The goods, for Google Merchant */

	private static function address( string $key ): string {
		return rest_url( StoreAppApi::NS . '/urunler/' . $key . '.xml' );
	}

	/** Goods anybody can find in the shop; what the shop was opened with as an example is not for sale. */
	private static function listed(): array {
		return [ 'status' => 'publish', 'visibility' => 'catalog', 'type' => [ 'simple', 'variable' ], 'return' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'codela_own' => true ];
	}

	public static function own( array $query, array $asked ): array {
		if ( ! empty( $asked['codela_own'] ) ) {
			$query['meta_query'][] = [ 'key' => '_codela_demo_key', 'compare' => 'NOT EXISTS' ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Asked once a day by Google and by the owner's own page.
		}
		return $query;
	}

	public static function door(): void {
		register_rest_route( StoreAppApi::NS, '/urunler/(?P<key>[a-f0-9]{24})\.xml', [ 'methods' => 'GET', 'callback' => [ self::class, 'fetch' ], 'permission_callback' => '__return_true' ] );
	}

	public static function fetch( \WP_REST_Request $request ): \WP_REST_Response {
		$key = self::kept()['goods'];
		if ( ! $key || ! StoreAppConnections::runs( 'measurement' ) || ! hash_equals( $key, (string) $request['key'] ) ) {
			return new \WP_REST_Response( null, 404 );
		}
		add_filter( 'rest_pre_serve_request', static function ( $served, $result ) {
			if ( $served || 200 !== $result->get_status() ) {
				return $served;
			}
			self::write();
			return true;
		}, 10, 2 );
		return new \WP_REST_Response( null, 200, [ 'Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'X-Content-Type-Options' => 'nosniff' ] );
	}

	/** Written out as it is read, so that a shop with thousands of goods needs no more room than a small one. */
	private static function write(): void {
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 300 );
		}
		// phpcs:disable WordPress.Security.EscapeOutput -- XML; every value goes through text().
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel><title>' . self::text( get_bloginfo( 'name' ) ) . '</title><link>' . self::text( home_url( '/' ) ) . "</link><description></description>\n";
		$page = 1;
		do {
			$ids = wc_get_products( self::listed() + [ 'limit' => 100, 'page' => $page++ ] );
			foreach ( $ids as $id ) {
				$product = wc_get_product( $id );
				if ( ! $product || post_password_required( $id ) ) {
					continue;
				}
				foreach ( $product->is_type( 'variable' ) ? array_filter( array_map( 'wc_get_product', $product->get_visible_children() ) ) : [ $product ] as $unit ) {
					echo self::entry( $unit, $product );
				}
			}
			if ( function_exists( 'wp_cache_flush_runtime' ) && wp_cache_supports( 'flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
			if ( ob_get_level() ) {
				ob_flush();
			}
			flush();
		} while ( 100 === count( $ids ) );
		echo '</channel></rss>';
		// phpcs:enable
	}

	private static function text( string $value ): string {
		return esc_xml( preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', html_entity_decode( $value, ENT_QUOTES | ENT_HTML5 ) ) ?? '' );
	}

	private static function cut( string $value, int $most ): string {
		return mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( $value ), true ) ) ), 0, $most );
	}

	/** One thing that can be bought: a product, or one size or colour of it. '' for what Google would turn down anyway: no price or no photo. */
	private static function entry( \WC_Product $unit, \WC_Product $product ): string {
		$image = wp_get_attachment_image_url( (int) ( $unit->get_image_id() ?: $product->get_image_id() ), 'full' );
		$price = (float) wc_get_price_to_display( $unit, [ 'price' => $unit->get_regular_price() ] );
		if ( ! $image || $price <= 0 || ! $unit->is_purchasable() ) {
			return '';
		}
		$money = static fn( float $value ) => number_format( $value, 2, '.', '' ) . ' ' . get_woocommerce_currency();
		$sorts = [];
		$extra = [];
		if ( $unit instanceof \WC_Product_Variation ) {
			foreach ( $unit->get_attributes() as $name => $value ) {
				$word  = '' === $value ? '' : StoreAppApi::text( (string) ( taxonomy_exists( $name ) ? get_term_by( 'slug', $value, $name )->name ?? $value : $value ) );
				$label = mb_strtolower( wc_attribute_label( $name, $product ) );
				if ( '' === $word ) {
					continue;
				}
				$sorts[] = $word;
				if ( preg_match( '/renk|color|colour/u', $label ) ) {
					$extra['color'] = $word;
				} elseif ( preg_match( '/beden|numara|size/u', $label ) ) {
					$extra['size'] = $word;
				}
			}
			$extra['item_group_id'] = (string) $product->get_id();
		}
		$name  = self::cut( $product->get_name(), 150 );
		$code  = method_exists( $unit, 'get_global_unique_id' ) ? (string) $unit->get_global_unique_id() : '';
		$code  = preg_match( '/^(?:\d{8}|\d{12,14})$/', $code ) ? $code : '';
		$brand = taxonomy_exists( 'product_brand' ) ? wc_get_product_terms( $product->get_id(), 'product_brand', [ 'fields' => 'names' ] ) : [];
		$terms = self::sorts( $product->get_id() );
		$trail = $terms ? array_map( static fn( $id ) => StoreAppApi::text( (string) get_term( $id )->name ), array_merge( array_reverse( get_ancestors( $terms[0]->term_id, 'product_cat', 'taxonomy' ) ), [ $terms[0]->term_id ] ) ) : [];
		$sale  = $unit->is_on_sale() ? (float) wc_get_price_to_display( $unit ) : 0.0;
		$tags  = array_filter( [
			'id'            => (string) $unit->get_id(),
			'title'         => self::cut( $sorts ? $name . ' ' . implode( ' ', $sorts ) : $name, 150 ),
			'description'   => self::cut( $unit->get_description() ?: $product->get_description() ?: $product->get_short_description() ?: $name, 5000 ),
			'link'          => $unit->get_permalink(),
			'image_link'    => $image,
			'availability'  => $unit->is_in_stock() && ! $unit->is_on_backorder( 1 ) ? 'in_stock' : 'out_of_stock',
			'price'         => $money( $price ),
			'sale_price'    => $sale > 0 && $sale < $price ? $money( $sale ) : '',
			'condition'     => 'new',
			'brand'         => $brand ? self::cut( StoreAppApi::text( (string) $brand[0] ), 70 ) : '',
			'gtin'          => $code,
			'identifier_exists' => $code ? '' : 'no',
			'product_type'  => mb_substr( implode( ' > ', $trail ), 0, 750 ),
		] + $extra );
		$out = '<item>';
		foreach ( $tags as $tag => $value ) {
			$out .= "<g:{$tag}>" . self::text( (string) $value ) . "</g:{$tag}>";
		}
		foreach ( array_slice( $product->get_gallery_image_ids(), 0, 5 ) as $id ) {
			$url  = wp_get_attachment_image_url( $id, 'full' );
			$out .= $url ? '<g:additional_image_link>' . self::text( $url ) . '</g:additional_image_link>' : '';
		}
		return $out . "</item>\n";
	}
}
