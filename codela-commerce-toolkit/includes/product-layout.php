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
	 * Register frontend hooks only once.
	 */
	public static function register_hooks(): void {
		if ( self::$registered || ! class_exists( 'WooCommerce' ) ) {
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
		if ( 'swipe' === $gallery_mode ) {
			$classes[] = 'codela-product-gallery--' . $gallery_mode;
		}

		return array_values( array_unique( $classes ) );
	}

	/** Gallery script settings (storefront and the admin module preview). */
	public static function gallery_script_config( string $mode, int $product_id = 0 ): array {
		return [
			'mode'      => $mode,
			'productId' => $product_id,
			'i18n'      => [
				'galleryLabel'  => __( 'Product gallery', 'codela-commerce-toolkit' ),
				'previousImage' => __( 'Previous image', 'codela-commerce-toolkit' ),
				'nextImage'     => __( 'Next image', 'codela-commerce-toolkit' ),
				/* translators: 1: current image number, 2: total image count. */
				'imagePosition' => __( 'Image %1$d of %2$d', 'codela-commerce-toolkit' ),
			],
		];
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

		// Corners and font: shared storefront design (Settings → General).
		if ( function_exists( 'codela_storefront_design_enqueue' ) ) {
			codela_storefront_design_enqueue( 'codela-product' );
		}

		$gallery_mode = self::get_gallery_mode();
		if ( 'swipe' === $gallery_mode && function_exists( 'wp_enqueue_script' ) ) {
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

			if ( function_exists( 'wp_localize_script' ) ) {
				wp_localize_script(
					'codela-product-gallery',
					'codelaProductGallery',
					self::gallery_script_config( $gallery_mode, absint( get_queried_object_id() ) )
				);
			}
		}

		if (
			'swipe' === $gallery_mode
			&& function_exists( 'wp_enqueue_script' )
		) {
			$variations_path    = CODELA_PLUGIN_DIR . 'assets/js/codela-sticky-cart.js';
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
				'codela-sticky-cart',
				CODELA_PLUGIN_URL . 'assets/js/codela-sticky-cart.js',
				$variations_deps,
				$variations_version,
				true
			);

			if ( function_exists( 'wp_localize_script' ) ) {
				wp_localize_script(
					'codela-sticky-cart',
					'codelaStickyCart',
					[
						'i18n' => [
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
	 * Resolve the selected gallery mode with a safe legacy fallback.
	 *
	 * @return string `theme` or `swipe`.
	 */
	private static function get_gallery_mode(): string {
		$mode = method_exists( StoreAppearance::class, 'get_product_gallery_mode' )
			? StoreAppearance::get_product_gallery_mode()
			: ( self::is_product_context() ? 'swipe' : 'theme' );
		$mode = sanitize_key( (string) $mode );

		$mode = 'editorial' === $mode ? 'swipe' : $mode;

		return in_array( $mode, [ 'theme', 'swipe' ], true ) ? $mode : 'theme';
	}
}
