<?php
/**
 * Ödeme linki in the store app: "https://shop/?al=24x2-26" puts those products in the visitor's basket
 * and opens the checkout. The customer writes the address, picks delivery and pays as always, so the
 * order is an ordinary one. The link itself holds nothing but product numbers and counts: prices,
 * stock and what may be sold are the shop's own at the moment it is opened.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppLink {

	public const KEY       = 'al';
	private const MOST     = 20;
	private const PER_PAGE = 20;
	/** Readers that draw the small preview of a link in a chat; they get the product's own page. */
	private const PREVIEWS = '/whatsapp|facebookexternalhit|facebot|telegrambot|twitterbot|slackbot|discordbot|linkedinbot|skypeuripreview|viber/i';

	public static function boot(): void {
		add_action( 'template_redirect', [ self::class, 'open' ], 1 );
	}

	public static function register(): void {
		StoreAppApi::route( 'link/products', 'GET', 'products', 'edit_shop_orders', [
			'page' => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 1000 ],
		], self::class );
	}

	/* --------------------------------------------------------- The panel */

	private static function sells( $product ): bool {
		return $product instanceof \WC_Product && $product->is_purchasable() && $product->is_in_stock();
	}

	/** Only a size or colour that is fully chosen can go into a basket by itself. */
	private static function options( \WC_Product $product ): array {
		$options = [];
		foreach ( $product->get_children() as $id ) {
			$option = wc_get_product( $id );
			if ( self::sells( $option ) && $option instanceof \WC_Product_Variation && ! in_array( '', $option->get_variation_attributes(), true ) ) {
				$options[] = self::line( $option, StoreAppApi::text( wp_strip_all_tags( wc_get_formatted_variation( $option, true, false ) ) ) );
			}
		}
		return $options;
	}

	private static function line( \WC_Product $product, string $name ): array {
		$most = $product->get_max_purchase_quantity();
		return [ 'id' => $product->get_id(), 'name' => $name, 'price' => (float) wc_get_price_to_display( $product ), 'gross' => (float) wc_get_price_including_tax( $product ), 'most' => $most > 0 ? (int) min( 999, $most ) : 999 ];
	}

	/** A product as a line of a link, with its options if it has any; null when a basket would not take it. */
	public static function offer( $product ): ?array {
		if ( ! $product instanceof \WC_Product || ! $product->is_type( [ 'simple', 'variable' ] ) || 'publish' !== $product->get_status() ) {
			return null;
		}
		$options = $product->is_type( 'variable' ) ? self::options( $product ) : [];
		if ( $product->is_type( 'variable' ) ? ! $options : ! self::sells( $product ) ) {
			return null;
		}
		return [ 'image' => StoreAppApi::image( $product ), 'options' => $options ] + self::line( $product, StoreAppApi::text( $product->get_name() ) );
	}

	/** What can be sold right now, newest first. */
	public static function products( \WP_REST_Request $request ): array {
		$found = wc_get_products( [ 'status' => 'publish', 'type' => [ 'simple', 'variable' ], 'stock_status' => [ 'instock', 'onbackorder' ], 'limit' => self::PER_PAGE, 'page' => (int) $request['page'], 'orderby' => 'date', 'order' => 'DESC', 'paginate' => true ] );
		return [
			'rows' => array_values( array_filter( array_map( [ self::class, 'offer' ], $found->products ) ) ),
			'more' => $found->max_num_pages > (int) $request['page'],
			'open' => StorePanel::is_launched(),
			'pay'  => (bool) array_filter( WC()->payment_gateways()->payment_gateways(), static fn( $gateway ) => 'yes' === $gateway->enabled ),
		];
	}

	/* ---------------------------------------------------------- The shop */

	/** "24x2-26" => [ 24 => 2, 26 => 1 ]; anything else is no link of ours. */
	public static function read( string $text ): array {
		if ( ! preg_match( '/^\d{1,10}(?:x\d{1,3})?(?:-\d{1,10}(?:x\d{1,3})?)*$/D', $text ) ) {
			return [];
		}
		$wanted = [];
		foreach ( array_slice( explode( '-', $text ), 0, self::MOST ) as $part ) {
			[ $id, $count ] = array_map( 'intval', explode( 'x', $part . 'x1' ) );
			$wanted[ $id ]  = max( 1, $count );
		}
		return $wanted;
	}

	public static function open(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public link that only fills the visitor's own basket.
		$text = isset( $_GET[ self::KEY ] ) && is_string( $_GET[ self::KEY ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::KEY ] ) ) : '';
		if ( '' === $text || ! StoreApp::enabled() || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', [ 'GET', 'HEAD' ], true ) ) {
			return;
		}
		$wanted = self::read( $text );
		// A closed shop shows its own "soon" page to visitors.
		if ( ! $wanted || ! StorePanel::is_launched() && ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		nocache_headers();
		defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
		do_action( 'litespeed_control_set_nocache', 'codela payment link' );
		$first = wc_get_product( array_key_first( $wanted ) );
		$page  = $first && 'publish' === get_post_status( $first->get_parent_id() ?: $first->get_id() ) ? $first->get_permalink() : wc_get_page_permalink( 'shop' );
		if ( 'HEAD' === $_SERVER['REQUEST_METHOD'] || preg_match( self::PREVIEWS, sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) ) || ! WC()->cart ) {
			self::leave( $page );
		}
		// The link says what is being bought: opening it twice must not double the basket.
		WC()->cart->empty_cart();
		wc_clear_notices();
		$added = 0;
		foreach ( $wanted as $id => $count ) {
			$added += self::add( $id, $count ) ? 1 : 0;
		}
		if ( ! $added ) {
			if ( ! wc_notice_count( 'error' ) ) {
				wc_add_notice( 'Bu ürün şu anda satışta değil.', 'error' );
			}
			self::leave( $page );
		}
		if ( $added < count( $wanted ) ) {
			wc_add_notice( 'Bu linkteki ürünlerden bazıları artık satışta değil. Kalanlar sepetinde.', 'error' );
		}
		// Something is missing or fewer than asked: the basket says so before anyone pays.
		self::leave( wc_notice_count( 'error' ) ? wc_get_cart_url() : add_query_arg( [ 'utm_source' => 'odeme-linki', 'utm_medium' => 'link' ], wc_get_checkout_url() ) );
	}

	private static function add( int $id, int $count ): bool {
		$product = wc_get_product( $id );
		$parent  = $product instanceof \WC_Product_Variation ? $product->get_parent_id() : 0;
		if ( ! $product || 'publish' !== get_post_status( $parent ?: $id ) || ! self::sells( $product ) ) {
			return false;
		}
		$most = $product->get_max_purchase_quantity();
		if ( $most > 0 && $count > $most ) {
			wc_add_notice( sprintf( '%1$s ürününden %2$d adet kaldı, sepetine o kadarı eklendi.', StoreAppApi::text( $product->get_name() ), $most ), 'error' );
			$count = $most;
		}
		return (bool) ( $parent ? WC()->cart->add_to_cart( $parent, $count, $id, $product->get_variation_attributes() ) : WC()->cart->add_to_cart( $id, $count ) );
	}

	private static function leave( string $where ): void {
		wp_safe_redirect( $where, 302, 'Codela' );
		exit;
	}
}
