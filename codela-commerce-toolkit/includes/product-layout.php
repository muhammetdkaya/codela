<?php
/**
 * Optional Codela presentation for WooCommerce single-product pages.
 *
 * The class deliberately leaves WooCommerce templates, product hooks and
 * variation forms untouched. It adds scoped presentation assets and a small,
 * capability-checked gallery enhancement while the product surface is enabled.
 *
 * @package CodelaCommerceToolkit
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( __NAMESPACE__ . '\\ProductLayout', false ) ) {
	return;
}

final class ProductLayout {

	/** @var bool */
	private static $registered = false;

	/**
	 * Register frontend hooks once across parallel Free/Premium runtimes.
	 */
	public static function register_hooks(): void {
		if ( self::$registered ) {
			return;
		}

		self::$registered = true;

		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_styles' ], 99 );
		add_filter( 'body_class', [ __CLASS__, 'add_body_class' ] );
	}

	/**
	 * Add the frontend scopes used by the product presentation and gallery.
	 *
	 * @param string[] $classes Existing body classes.
	 * @return string[]
	 */
	public static function add_body_class( array $classes ): array {
		if ( ! self::is_product_context() ) {
			return $classes;
		}

		$classes[] = 'codela-product-layout';
		$classes[] = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme()
			? 'codela-product-theme--block'
			: 'codela-product-theme--classic';

		$gallery_mode = self::get_gallery_mode();
		if ( in_array( $gallery_mode, [ 'swipe', 'editorial' ], true ) ) {
			$classes[] = 'codela-product-gallery--' . $gallery_mode;
		}

		return array_values( array_unique( $classes ) );
	}

	/**
	 * Load the scoped storefront assets on an enabled single-product page.
	 */
	public static function enqueue_styles(): void {
		if ( ! self::is_product_context() ) {
			return;
		}

		$shared_path       = CODELA_PLUGIN_DIR . 'assets/css/codela-storefront.css';
		$style_path        = CODELA_PLUGIN_DIR . 'assets/css/codela-product.css';
		$shared_version    = CODELA_VERSION . ( file_exists( $shared_path ) ? '.' . (string) filemtime( $shared_path ) : '' );
		$style_version     = CODELA_VERSION . ( file_exists( $style_path ) ? '.' . (string) filemtime( $style_path ) : '' );
		$style_dependencies = [ 'codela-storefront' ];
		if ( function_exists( 'wp_style_is' ) && wp_style_is( 'woocommerce-general', 'registered' ) ) {
			$style_dependencies[] = 'woocommerce-general';
		}

		wp_enqueue_style(
			'codela-storefront',
			CODELA_PLUGIN_URL . 'assets/css/codela-storefront.css',
			[],
			$shared_version
		);

		wp_enqueue_style(
			'codela-product',
			CODELA_PLUGIN_URL . 'assets/css/codela-product.css',
			$style_dependencies,
			$style_version
		);

		$gallery_mode = self::get_gallery_mode();
		if ( in_array( $gallery_mode, [ 'swipe', 'editorial' ], true ) && function_exists( 'wp_enqueue_script' ) ) {
			$script_path          = CODELA_PLUGIN_DIR . 'assets/js/codela-product-gallery.js';
			$script_version       = CODELA_VERSION . ( file_exists( $script_path ) ? '.' . (string) filemtime( $script_path ) : '' );
			$gallery_dependencies = [];
			if ( function_exists( 'wp_script_is' ) && wp_script_is( 'wc-single-product', 'registered' ) ) {
				$gallery_dependencies[] = 'wc-single-product';
			}

			wp_enqueue_script(
				'codela-product-gallery',
				CODELA_PLUGIN_URL . 'assets/js/codela-product-gallery.js',
				$gallery_dependencies,
				$script_version,
				true
			);

			$tabs_path    = CODELA_PLUGIN_DIR . 'assets/js/codela-product-tabs.js';
			$tabs_version = CODELA_VERSION . ( file_exists( $tabs_path ) ? '.' . (string) filemtime( $tabs_path ) : '' );

			wp_enqueue_script(
				'codela-product-tabs',
				CODELA_PLUGIN_URL . 'assets/js/codela-product-tabs.js',
				[ 'codela-product-gallery' ],
				$tabs_version,
				true
			);

			if ( function_exists( 'wp_localize_script' ) ) {
				wp_localize_script(
					'codela-product-gallery',
					'codelaProductGallery',
					[
						'mode'      => $gallery_mode,
						'productId' => absint( get_queried_object_id() ),
						'i18n'      => [
							'galleryLabel'  => __( 'Product gallery', 'codela-commerce-toolkit' ),
							'previousImage' => __( 'Previous image', 'codela-commerce-toolkit' ),
							'nextImage'     => __( 'Next image', 'codela-commerce-toolkit' ),
							/* translators: 1: current image number, 2: total image count. */
							'imagePosition' => __( 'Image %1$d of %2$d', 'codela-commerce-toolkit' ),
						],
					]
				);
			}
		}

		if (
			in_array( $gallery_mode, [ 'swipe', 'editorial' ], true )
			&& function_exists( 'wp_enqueue_script' )
		) {
			$variations_path    = CODELA_PLUGIN_DIR . 'assets/js/codela-product-variations.js';
			$variations_version = CODELA_VERSION . ( file_exists( $variations_path ) ? '.' . (string) filemtime( $variations_path ) : '' );
			$variations_deps    = [ 'codela-product-gallery' ];
			if (
				self::is_variable_product_page()
				&& function_exists( 'wp_script_is' )
				&& wp_script_is( 'wc-add-to-cart-variation', 'registered' )
			) {
				$variations_deps[] = 'wc-add-to-cart-variation';
			}

			wp_enqueue_script(
				'codela-product-variations',
				CODELA_PLUGIN_URL . 'assets/js/codela-product-variations.js',
				$variations_deps,
				$variations_version,
				true
			);

			if ( function_exists( 'wp_localize_script' ) ) {
				wp_localize_script(
					'codela-product-variations',
					'codelaProductVariations',
					[
						'colorAttributes' => self::get_variation_color_attributes(),
						'colorMap'        => self::get_variation_color_map(),
						'i18n'            => [
							'optionsLabel' => __( 'Product options', 'codela-commerce-toolkit' ),
							'addToCart'    => __( 'Add to cart', 'codela-commerce-toolkit' ),
							'outOfStock'   => __( 'Out of stock', 'codela-commerce-toolkit' ),
						],
					]
				);
			}
		}

		$palette = StoreAppearance::get_accent_palette();
		wp_add_inline_style(
			'codela-storefront',
			sprintf(
				'body.codela-product-layout{--cdl-sf-accent:%1$s;--cdl-sf-accent-hover:%2$s;--cdl-sf-accent-ink:%3$s;--cdl-sf-accent-soft:%4$s;--cdl-sf-accent-rgb:%5$s;--cdl-sf-on-accent:%6$s;--cdl-sf-on-accent-hover:%7$s;}',
				$palette['accent'],
				$palette['hover'],
				$palette['ink'],
				$palette['soft'],
				$palette['rgb'],
				$palette['on_accent'],
				$palette['on_hover']
			)
		);
	}

	/**
	 * Whether this request is an explicitly enabled product surface.
	 */
	private static function is_product_context(): bool {
		if ( is_admin() || ! function_exists( 'is_product' ) || ! is_product() ) {
			return false;
		}

		return function_exists( 'codela_store_appearance_is_enabled' )
			&& codela_store_appearance_is_enabled( 'product' );
	}

	/**
	 * Whether the queried single product renders a variations form.
	 */
	private static function is_variable_product_page(): bool {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( get_queried_object_id() );

		return $product && $product->is_type( 'variable' );
	}

	/**
	 * Attribute slugs (beyond the built-in renk/color/colour heuristic) whose
	 * values should render as color swatches.
	 *
	 * @return string[]
	 */
	private static function get_variation_color_attributes(): array {
		/**
		 * Filter the attribute slugs treated as color attributes.
		 *
		 * Values may be passed with or without the `attribute_`/`pa_` prefixes.
		 *
		 * @param string[] $attributes Additional attribute slugs.
		 */
		$attributes = apply_filters( 'codela_product_color_attributes', [] );

		if ( ! is_array( $attributes ) ) {
			return [];
		}

		return array_values( array_filter( array_map( 'strval', $attributes ) ) );
	}

	/**
	 * Color-name → CSS color dictionary used by the swatch enhancement.
	 *
	 * Keys are matched case- and diacritic-insensitively against both the
	 * option value (slug) and the option label. Unmatched values fall back to
	 * a text pill automatically.
	 *
	 * @return array<string, string>
	 */
	private static function get_variation_color_map(): array {
		$map = [
			'siyah'      => '#111111',
			'black'      => '#111111',
			'beyaz'      => '#ffffff',
			'white'      => '#ffffff',
			'gri'        => '#8a8a8e',
			'grey'       => '#8a8a8e',
			'gray'       => '#8a8a8e',
			'antrasit'   => '#3a3a3c',
			'anthracite' => '#3a3a3c',
			'füme'       => '#55585c',
			'gümüş'      => '#c7c9d1',
			'silver'     => '#c7c9d1',
			'kırmızı'    => '#c3272b',
			'red'        => '#c3272b',
			'bordo'      => '#7b1f2b',
			'burgundy'   => '#7b1f2b',
			'maroon'     => '#7b1f2b',
			'turuncu'    => '#e8730c',
			'orange'     => '#e8730c',
			'sarı'       => '#e9b949',
			'yellow'     => '#e9b949',
			'hardal'     => '#c9962e',
			'mustard'    => '#c9962e',
			'yeşil'      => '#2f7d43',
			'green'      => '#2f7d43',
			'haki'       => '#6d6a45',
			'khaki'      => '#6d6a45',
			'mint'       => '#9fd8c3',
			'zümrüt'     => '#1f7a5c',
			'emerald'    => '#1f7a5c',
			'mavi'       => '#2456b8',
			'blue'       => '#2456b8',
			'lacivert'   => '#1b2a4a',
			'navy'       => '#1b2a4a',
			'indigo'     => '#35508f',
			'turkuaz'    => '#2ab4c0',
			'turquoise'  => '#2ab4c0',
			'petrol'     => '#21606c',
			'teal'       => '#21606c',
			'mor'        => '#6a3ab2',
			'purple'     => '#6a3ab2',
			'lila'       => '#b9a4dd',
			'lilac'      => '#b9a4dd',
			'pembe'      => '#e58fb1',
			'pink'       => '#e58fb1',
			'fuşya'      => '#c2187e',
			'fuchsia'    => '#c2187e',
			'pudra'      => '#eec9c5',
			'kahverengi' => '#6d4c33',
			'brown'      => '#6d4c33',
			'taba'       => '#a4611f',
			'camel'      => '#b3824a',
			'bej'        => '#d9c7a7',
			'beige'      => '#d9c7a7',
			'krem'       => '#f1e7d0',
			'cream'      => '#f1e7d0',
			'ekru'       => '#eae0c9',
			'ecru'       => '#eae0c9',
			'vizon'      => '#9b8579',
			'altın'      => '#c9a24b',
			'gold'       => '#c9a24b',
		];

		/**
		 * Filter the color dictionary used for variation swatches.
		 *
		 * @param array<string, string> $map Color name → CSS color.
		 */
		$map = apply_filters( 'codela_product_color_map', $map );

		return is_array( $map ) ? array_map( 'strval', $map ) : [];
	}

	/**
	 * Resolve the selected gallery mode with a safe legacy fallback.
	 *
	 * @return string `theme`, `swipe` or `editorial`.
	 */
	private static function get_gallery_mode(): string {
		$mode = method_exists( StoreAppearance::class, 'get_product_gallery_mode' )
			? StoreAppearance::get_product_gallery_mode()
			: ( self::is_product_context() ? 'swipe' : 'theme' );
		$mode = sanitize_key( (string) $mode );

		return in_array( $mode, [ 'theme', 'swipe', 'editorial' ], true ) ? $mode : 'theme';
	}
}
