<?php
/**
 * Store Appearance settings module.
 *
 * @package CodelaCommerceToolkit
 */

namespace Codela\Modules\StoreAppearance;

use Codela\Includes\StoreAppearance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) {
	return;
}

class Module extends \Codela\Core\ModuleBase {

	/** @var string */
	protected $slug = 'store-appearance';

	/**
	 * Default module settings.
	 *
	 * @return array<string, mixed>
	 */
	protected function defaults(): array {
		return [
			'schema_version'       => StoreAppearance::MIGRATION_VERSION,
			'account_mode'         => 'theme',
			'product_mode'         => 'theme',
			'product_gallery_mode' => 'theme',
			'accent_color'         => StoreAppearance::DEFAULT_ACCENT,
		];
	}

	/**
	 * Register admin-only settings handlers and assets.
	 */
	public function init(): void {
		static $initialized = false;
		if ( $initialized ) {
			return;
		}
		$initialized = true;

		add_action( 'wp_ajax_codela_store_appearance_save', [ $this, 'handle_ajax_save' ] );
	}

	/**
	 * Standard admin-post fallback for browsers without JavaScript.
	 */
	public function handle_save_settings(): void {
		$this->verify_save_request();

		$settings = $this->settings_from_request();
		$success  = StoreAppearance::save_settings( $settings );

		$this->redirect_back(
			'codela-store-appearance',
			$success ? [ 'updated' => '1' ] : [ 'settings-error' => '1' ]
		);
	}

	/**
	 * Save the popup form without requiring a second page-level save.
	 */
	public function handle_ajax_save(): void {
		$nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'codela_store_appearance_save' ) ) {
			wp_send_json_error(
				[ 'message' => __( 'Security verification failed. Refresh the page and try again.', 'codela-commerce-toolkit' ) ],
				403
			);
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[ 'message' => __( 'You are not allowed to change these settings.', 'codela-commerce-toolkit' ) ],
				403
			);
		}

		$settings = $this->settings_from_request();
		if ( ! StoreAppearance::save_settings( $settings ) ) {
			wp_send_json_error(
				[ 'message' => __( 'Settings could not be saved. Please try again.', 'codela-commerce-toolkit' ) ],
				500
			);
		}

		$saved        = StoreAppearance::get_settings();
		$account_mode = sanitize_key( (string) ( $saved['account_mode'] ?? 'theme' ) );
		$product_mode = sanitize_key( (string) ( $saved['product_mode'] ?? 'theme' ) );
		$gallery_mode = sanitize_key( (string) ( $saved['product_gallery_mode'] ?? 'theme' ) );
		$gallery_labels = [
			'theme'     => __( 'Theme / WooCommerce', 'codela-commerce-toolkit' ),
			'swipe'     => __( 'Full-width swipe', 'codela-commerce-toolkit' ),
			'editorial' => __( 'Editorial flow', 'codela-commerce-toolkit' ),
		];
		if ( ! isset( $gallery_labels[ $gallery_mode ] ) ) {
			$gallery_mode = 'theme';
		}

		wp_send_json_success(
			[
				'accountMode'     => $account_mode,
				'productMode'     => $product_mode,
				'productGalleryMode' => $gallery_mode,
				'accentColor'     => (string) ( $saved['accent_color'] ?? StoreAppearance::DEFAULT_ACCENT ),
				'accountModeLabel' => 'codela' === $account_mode
					? __( 'Codela appearance', 'codela-commerce-toolkit' )
					: __( 'Theme appearance', 'codela-commerce-toolkit' ),
				'productModeLabel' => $gallery_labels[ $gallery_mode ],
				'productGalleryModeLabel' => $gallery_labels[ $gallery_mode ],
				'message'          => __( 'Store appearance settings saved.', 'codela-commerce-toolkit' ),
			]
		);
	}

	/**
	 * Build a normalized full settings array from the current request.
	 *
	 * @return array<string, mixed>
	 */
	private function settings_from_request(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Both AJAX and admin-post callers verify their dedicated nonce before reaching this private parser.
		$current = StoreAppearance::get_settings();
		if ( isset( $_POST['account_mode'] ) ) {
			$mode                    = sanitize_key( (string) wp_unslash( $_POST['account_mode'] ) );
			$current['account_mode'] = in_array( $mode, [ 'theme', 'codela' ], true ) ? $mode : 'theme';
		}
		if ( isset( $_POST['product_gallery_mode'] ) ) {
			$mode = sanitize_key( (string) wp_unslash( $_POST['product_gallery_mode'] ) );
			$current['product_gallery_mode'] = in_array( $mode, [ 'theme', 'swipe', 'editorial' ], true ) ? $mode : 'theme';
		} elseif ( isset( $_POST['product_mode'] ) ) {
			// Accept the former two-choice form during rolling upgrades or when an
			// administrator submits a page that was opened before the update.
			$mode = sanitize_key( (string) wp_unslash( $_POST['product_mode'] ) );
			$current['product_gallery_mode'] = 'codela' === $mode ? 'swipe' : 'theme';
		}
		if ( isset( $_POST['accent_color'] ) ) {
			$current['accent_color'] = sanitize_text_field( wp_unslash( $_POST['accent_color'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return StoreAppearance::normalize_settings( $current );
	}
}
