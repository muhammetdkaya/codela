<?php
/**
 * Beden ve renk in the store app: which options a product is sold in.
 *
 * The owner writes "S, M, L" and "Ekru, Siyah"; the pairs become WooCommerce's own variations. A
 * product goes from having no options to having them and back, and what stays keeps its price and
 * stock. Options made another way in WordPress (shared attributes, "any size") are left alone.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppOptions {

	private const MOST = 8;
	/** Attribute key => the name buyers read. */
	private const PARTS = [ 'beden' => 'Beden', 'renk' => 'Renk' ];

	public static function register(): void {
		StoreAppApi::route( 'products/(?P<id>\d+)/options', 'POST', 'save', 'edit_products', [
			'id'     => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ],
			'sizes'  => [ 'type' => 'array', 'default' => [], 'items' => [ 'type' => 'string', 'maxLength' => 100 ], 'maxItems' => 50 ],
			'colors' => [ 'type' => 'array', 'default' => [], 'items' => [ 'type' => 'string', 'maxLength' => 100 ], 'maxItems' => 50 ],
			'stock'  => [ 'type' => 'object', 'default' => [] ],
		], self::class );
	}

	/** The options as this page can edit them; null when they were made another way. */
	public static function of( \WC_Product $product ): ?array {
		$out = [ 'sizes' => [], 'colors' => [] ];
		if ( ! $product->is_type( 'variable' ) ) {
			return $product->is_type( 'simple' ) ? $out + [ 'stock' => (object) [] ] : null;
		}
		foreach ( $product->get_attributes( 'edit' ) as $key => $attribute ) {
			if ( ! $attribute->get_variation() ) {
				continue;
			}
			if ( $attribute->is_taxonomy() || ! isset( self::PARTS[ $key ] ) ) {
				return null;
			}
			$out[ 'beden' === $key ? 'sizes' : 'colors' ] = array_map( [ StoreAppApi::class, 'text' ], array_values( $attribute->get_options() ) );
		}
		$found = self::pairs( $product, $out );
		return null === $found ? null : $out + [ 'stock' => (object) array_map( static fn( $one ) => true === $one->get_manage_stock() ? (int) $one->get_stock_quantity() : null, $found ) ];
	}

	private static function key( string $size, string $color ): string {
		return $size . '|' . $color;
	}

	/** "S|Ekru" => its variation; null when one stands for several, or two for the same. */
	private static function pairs( \WC_Product $product, array $options ): ?array {
		$found = [];
		foreach ( $product->get_children() as $id ) {
			$one = wc_get_product( $id );
			if ( ! $one instanceof \WC_Product_Variation ) {
				continue;
			}
			$set   = $one->get_attributes();
			$size  = StoreAppApi::text( (string) ( $set['beden'] ?? '' ) );
			$color = StoreAppApi::text( (string) ( $set['renk'] ?? '' ) );
			if ( isset( $found[ self::key( $size, $color ) ] ) || ( '' === $size ) !== ! $options['sizes'] || ( '' === $color ) !== ! $options['colors'] ) {
				return null;
			}
			$found[ self::key( $size, $color ) ] = $one;
		}
		return $found;
	}

	/** A name as these options are written: "|" and "," stand between them. */
	public static function tidy( string $name ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', str_replace( [ '|', ',' ], ' ', sanitize_text_field( $name ) ) ) );
	}

	/** Trimmed, each once ("Siyah" and "siyah" are one), in the order they were written. */
	private static function names( array $list ) {
		$out = [];
		foreach ( $list as $name ) {
			$name = self::tidy( (string) $name );
			$low  = mb_strtolower( strtr( $name, [ 'I' => 'ı', 'İ' => 'i' ] ) );
			if ( mb_strlen( $name ) > 30 ) {
				return StoreAppApi::fail( 'optionname' );
			}
			if ( '' !== $name && ! isset( $out[ $low ] ) ) {
				$out[ $low ] = $name;
			}
		}
		return count( $out ) > self::MOST ? StoreAppApi::fail( 'options' ) : array_values( $out );
	}

	public static function save( \WP_REST_Request $request ) {
		global $wpdb;
		// The same tap twice would make every option twice.
		$lock = 'codela_options_' . substr( md5( DB_NAME . $wpdb->prefix . (int) $request['id'] ), 0, 24 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 10 )', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
			return StoreAppApi::fail( 'changed', 409 );
		}
		try {
			return self::write( $request );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
		}
	}

	private static function write( \WP_REST_Request $request ) {
		$product = StoreAppApi::load_product( (int) $request['id'] );
		if ( is_wp_error( $product ) ) {
			return $product;
		}
		$now    = self::of( $product );
		$sizes  = self::names( (array) $request['sizes'] );
		$colors = self::names( (array) $request['colors'] );
		foreach ( [ $sizes, $colors ] as $list ) {
			if ( is_wp_error( $list ) ) {
				return $list;
			}
		}
		if ( null === $now ) {
			return StoreAppApi::fail( 'type', 409 );
		}
		// The buyer of a file gets that file; sizes would leave it without one.
		if ( $product->is_downloadable() && ( $sizes || $colors ) ) {
			return StoreAppApi::fail( 'fileoptions', 409 );
		}
		$stock = array_map( static fn( $value ) => trim( (string) $value ), array_filter( (array) $request['stock'], 'is_scalar' ) );
		if ( preg_grep( '/^\d{0,8}$/', $stock, PREG_GREP_INVERT ) ) {
			return StoreAppApi::fail( 'stock' );
		}
		$old = $product->is_type( 'variable' ) ? self::pairs( $product, $now ) : [];
		$id  = $sizes || $colors ? self::with( $product, $now, $old, $sizes, $colors, $stock ) : ( $product->is_type( 'variable' ) ? self::without( $product, $old ) : $product->get_id() );
		return StoreAppApi::product_detail( wc_get_product( $id ) );
	}

	/** @return array<string,\WC_Product_Attribute> */
	private static function parts( array $sizes, array $colors ): array {
		$parts = [];
		foreach ( array_filter( [ 'beden' => $sizes, 'renk' => $colors ] ) as $key => $names ) {
			$parts[ $key ] = new \WC_Product_Attribute();
			$parts[ $key ]->set_name( self::PARTS[ $key ] );
			$parts[ $key ]->set_options( $names );
			$parts[ $key ]->set_position( count( $parts ) - 1 );
			$parts[ $key ]->set_visible( true );
			$parts[ $key ]->set_variation( true );
		}
		return $parts;
	}

	/**
	 * The options a product had where it came from (modules/product-import): only the pairs that exist there.
	 *
	 * @param array    $options size and color of each, already tidy and each pair once.
	 * @param callable $fill    ( variation, option ): price, stock, codes, picture.
	 */
	public static function bring( int $id, array $options, callable $fill ): void {
		$sets = [];
		foreach ( [ 'size', 'color' ] as $kind ) {
			$names = array_column( $options, $kind );
			// Where some have a size and some have none, the empty ones need a name too.
			$sets[ $kind ] = array_filter( $names, 'strlen' ) ? array_map( static fn( $name ) => '' === $name ? 'Standart' : $name, $names ) : [];
		}
		$whole = new \WC_Product_Variable( $id );
		$whole->set_attributes( self::parts( array_values( array_unique( $sets['size'] ) ), array_values( array_unique( $sets['color'] ) ) ) );
		$whole->set_manage_stock( false );
		$whole->save();
		foreach ( array_values( $options ) as $n => $option ) {
			$one = new \WC_Product_Variation();
			$one->set_parent_id( $id );
			$one->set_status( 'publish' );
			$one->set_menu_order( $n );
			$one->set_attributes( array_filter( [ 'beden' => $sets['size'][ $n ] ?? '', 'renk' => $sets['color'][ $n ] ?? '' ], 'strlen' ) );
			$fill( $one, $option );
			$one->save();
		}
		wc_delete_product_transients( $id );
		\WC_Product_Variable::sync( $id );
	}

	/** Every size in every colour, written in the order the owner gave. */
	private static function with( \WC_Product $product, array $now, array $old, array $sizes, array $colors, array $stock ): int {
		$id    = $product->get_id();
		// What a new option costs: what the product costs, or its first option.
		$model = $product->is_type( 'variable' ) ? ( reset( $old ) ?: null ) : $product;
		$price = $model ? [ $model->get_regular_price( 'edit' ), $model->get_sale_price( 'edit' ), $model->get_date_on_sale_from( 'edit' ), $model->get_date_on_sale_to( 'edit' ) ] : [ '', '', null, null ];
		$kept  = array_filter( $product->get_attributes( 'edit' ), static fn( $attribute, $key ) => $attribute instanceof \WC_Product_Attribute && ! $attribute->get_variation() && ! isset( self::PARTS[ $key ] ), ARRAY_FILTER_USE_BOTH );
		$parts = self::parts( $sizes, $colors );
		$whole = new \WC_Product_Variable( $id );
		$whole->set_attributes( $parts + $kept );
		// Pieces are counted for each option from now on.
		$whole->set_manage_stock( false );
		$whole->save();

		$left  = $old;
		$place = 0;
		foreach ( $sizes ?: [ '' ] as $s => $size ) {
			foreach ( $colors ?: [ '' ] as $c => $color ) {
				$key = self::key( $size, $color );
				// A first colour added to S, or the only one taken away, is still the same S on the shelf.
				$was = $left[ $key ] ?? ( ! $now['colors'] && 0 === $c ? $left[ self::key( $size, '' ) ] ?? null : null )
					?? ( ! $now['sizes'] && 0 === $s ? $left[ self::key( '', $color ) ] ?? null : null )
					?? ( ! $colors ? $left[ self::key( $size, $now['colors'][0] ?? '' ) ] ?? null : null )
					?? ( ! $sizes ? $left[ self::key( $now['sizes'][0] ?? '', $color ) ] ?? null : null );
				$one = $was ?? new \WC_Product_Variation();
				if ( $was ) {
					unset( $left[ array_search( $was, $left, true ) ] );
				} else {
					$one->set_parent_id( $id );
					$one->set_status( 'publish' );
					$one->set_virtual( $product->is_virtual() );
					$one->set_regular_price( $price[0] );
					$one->set_sale_price( $price[1] );
					$one->set_date_on_sale_from( $price[2] );
					$one->set_date_on_sale_to( $price[3] );
				}
				$one->set_attributes( array_filter( [ 'beden' => $size, 'renk' => $color ], 'strlen' ) );
				$one->set_menu_order( $place++ );
				if ( isset( $stock[ $key ] ) ) {
					StoreAppApi::set_stock( $one, $stock[ $key ] );
				}
				$one->save();
			}
		}
		foreach ( $left as $one ) {
			$one->delete( true );
		}
		wc_delete_product_transients( $id );
		\WC_Product_Variable::sync( $id );
		return $id;
	}

	/** One product again: the price of its first option and all the pieces that were counted. */
	private static function without( \WC_Product $product, array $old ): int {
		$id     = $product->get_id();
		$first  = reset( $old ) ?: null;
		$counts = array_map( static fn( $one ) => (int) $one->get_stock_quantity(), array_filter( $old, static fn( $one ) => true === $one->get_manage_stock() ) );
		$kept   = array_filter( $product->get_attributes( 'edit' ), static fn( $attribute ) => ! $attribute->get_variation() );
		foreach ( $old as $one ) {
			$one->delete( true );
		}
		$whole = new \WC_Product_Simple( $id );
		$whole->set_attributes( $kept );
		if ( $first ) {
			$whole->set_regular_price( $first->get_regular_price( 'edit' ) );
			$whole->set_sale_price( $first->get_sale_price( 'edit' ) );
			$whole->set_date_on_sale_from( $first->get_date_on_sale_from( 'edit' ) );
			$whole->set_date_on_sale_to( $first->get_date_on_sale_to( 'edit' ) );
		}
		StoreAppApi::set_stock( $whole, $counts ? (string) max( 0, array_sum( $counts ) ) : '' );
		$whole->save();
		wc_delete_product_transients( $id );
		return $id;
	}
}
