<?php
/**
 * Store Appearance settings view.
 *
 * @package CodelaCommerceToolkit
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$codela_store_appearance_settings = function_exists( 'codela_store_appearance_get_settings' )
	? codela_store_appearance_get_settings()
	: [ 'account_mode' => 'theme', 'product_mode' => 'theme', 'product_gallery_mode' => 'theme', 'accent_color' => '#720eec' ];

$codela_store_appearance_account_mode = sanitize_key( (string) ( $codela_store_appearance_settings['account_mode'] ?? 'theme' ) );
if ( ! in_array( $codela_store_appearance_account_mode, [ 'theme', 'codela' ], true ) ) {
	$codela_store_appearance_account_mode = 'theme';
}

$codela_store_appearance_product_gallery_mode = sanitize_key( (string) ( $codela_store_appearance_settings['product_gallery_mode'] ?? '' ) );
if ( ! in_array( $codela_store_appearance_product_gallery_mode, [ 'theme', 'swipe', 'editorial' ], true ) ) {
	$codela_store_appearance_product_gallery_mode = 'codela' === sanitize_key( (string) ( $codela_store_appearance_settings['product_mode'] ?? 'theme' ) ) ? 'swipe' : 'theme';
}

$codela_store_appearance_accent = sanitize_hex_color( (string) ( $codela_store_appearance_settings['accent_color'] ?? '#720eec' ) );
if ( ! $codela_store_appearance_accent ) {
	$codela_store_appearance_accent = '#720eec';
}

$codela_store_appearance_account_label = 'codela' === $codela_store_appearance_account_mode
	? __( 'Codela appearance', 'codela-commerce-toolkit' )
	: __( 'Theme appearance', 'codela-commerce-toolkit' );
$codela_store_appearance_product_labels = [
	'theme'     => __( 'Theme / WooCommerce', 'codela-commerce-toolkit' ),
	'swipe'     => __( 'Full-width swipe', 'codela-commerce-toolkit' ),
	'editorial' => __( 'Editorial flow', 'codela-commerce-toolkit' ),
];
$codela_store_appearance_product_label = $codela_store_appearance_product_labels[ $codela_store_appearance_product_gallery_mode ];
?>

<div
	id="cdl-store-appearance-settings"
	class="cdl-store-appearance"
	data-account-mode="<?php echo esc_attr( $codela_store_appearance_account_mode ); ?>"
	data-product-mode="<?php echo esc_attr( 'theme' === $codela_store_appearance_product_gallery_mode ? 'theme' : 'codela' ); ?>"
	data-product-gallery-mode="<?php echo esc_attr( $codela_store_appearance_product_gallery_mode ); ?>"
	data-accent="<?php echo esc_attr( $codela_store_appearance_accent ); ?>"
>
	<div class="codela-card">
		<div class="codela-card-head">
			<div class="cdl-card-head-row">
				<span class="cdl-card-icon"><?php echo wp_kses_post( codela_render_icon( 'template' ) ); ?></span>
				<div class="cdl-card-head-text">
					<h3><?php esc_html_e( 'Store Appearance', 'codela-commerce-toolkit' ); ?></h3>
					<span class="cdl-sub"><?php esc_html_e( 'Choose where the optional Codela presentation is used.', 'codela-commerce-toolkit' ); ?></span>
				</div>
			</div>
		</div>

		<div class="codela-card-body cdl-p-0">
			<div class="cdl-list-group">
				<a
					href="#cdl-store-appearance-fallback"
					class="cdl-list-item cdl-settings-popup-trigger cdl-store-appearance-trigger"
					id="cdl-open-store-appearance-product-modal"
					data-cdl-modal-target="cdl-store-appearance-product-modal"
					aria-haspopup="dialog"
					aria-controls="cdl-store-appearance-product-modal"
				>
					<span class="cdl-list-info">
						<strong><?php esc_html_e( 'Product details', 'codela-commerce-toolkit' ); ?></strong>
						<span><?php esc_html_e( 'Apply a consistent product presentation without replacing WooCommerce templates.', 'codela-commerce-toolkit' ); ?></span>
					</span>
					<span class="cdl-current-region-display cdl-store-appearance__summary">
						<span
							id="cdl-store-appearance-product-accent-summary"
							class="cdl-account-accent-summary cdl-store-appearance-accent-summary"
							style="--cdl-account-preview-accent: <?php echo esc_attr( $codela_store_appearance_accent ); ?>;"
							<?php if ( 'theme' === $codela_store_appearance_product_gallery_mode ) : ?>hidden<?php endif; ?>
							aria-hidden="true"
						></span>
						<span id="cdl-store-appearance-product-mode-summary"><?php echo esc_html( $codela_store_appearance_product_label ); ?></span>
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
					</span>
				</a>

				<a
					href="#cdl-store-appearance-fallback"
					class="cdl-list-item cdl-settings-popup-trigger cdl-store-appearance-trigger"
					id="cdl-open-store-appearance-account-modal"
					data-cdl-modal-target="cdl-store-appearance-account-modal"
					aria-haspopup="dialog"
					aria-controls="cdl-store-appearance-account-modal"
				>
					<span class="cdl-list-info">
						<strong><?php esc_html_e( 'My Account and Orders', 'codela-commerce-toolkit' ); ?></strong>
						<span><?php esc_html_e( 'Choose the appearance for the account dashboard, order list and order details.', 'codela-commerce-toolkit' ); ?></span>
					</span>
					<span class="cdl-current-region-display cdl-store-appearance__summary">
						<span
							id="cdl-store-appearance-account-accent-summary"
							class="cdl-account-accent-summary cdl-store-appearance-accent-summary"
							style="--cdl-account-preview-accent: <?php echo esc_attr( $codela_store_appearance_accent ); ?>;"
							<?php if ( 'codela' !== $codela_store_appearance_account_mode ) : ?>hidden<?php endif; ?>
							aria-hidden="true"
						></span>
						<span id="cdl-store-appearance-account-mode-summary"><?php echo esc_html( $codela_store_appearance_account_label ); ?></span>
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
					</span>
				</a>

				<a
					href="#cdl-store-appearance-fallback"
					class="cdl-list-item cdl-settings-popup-trigger cdl-store-appearance-trigger"
					id="cdl-open-store-appearance-accent-modal"
					data-cdl-modal-target="cdl-store-appearance-accent-modal"
					aria-haspopup="dialog"
					aria-controls="cdl-store-appearance-accent-modal"
				>
					<span class="cdl-list-info">
						<strong><?php esc_html_e( 'Accent color', 'codela-commerce-toolkit' ); ?></strong>
						<span><?php esc_html_e( 'Used by every storefront area with Codela appearance enabled.', 'codela-commerce-toolkit' ); ?></span>
					</span>
					<span class="cdl-current-region-display cdl-store-appearance__summary">
						<span
							id="cdl-store-appearance-shared-accent-summary"
							class="cdl-account-accent-summary cdl-store-appearance-accent-summary"
							style="--cdl-account-preview-accent: <?php echo esc_attr( $codela_store_appearance_accent ); ?>;"
							aria-hidden="true"
						></span>
						<span id="cdl-store-appearance-accent-value-summary"><?php echo esc_html( strtoupper( $codela_store_appearance_accent ) ); ?></span>
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
					</span>
				</a>
			</div>
		</div>
	</div>
</div>

<div
	id="cdl-store-appearance-product-modal"
	class="cdl-modal-overlay cdl-store-appearance-modal"
	role="dialog"
	aria-modal="true"
	aria-labelledby="cdl-store-appearance-product-modal-title"
	aria-describedby="cdl-store-appearance-product-modal-description"
	aria-hidden="true"
	hidden
>
	<form class="cdl-modal-card cdl-store-appearance-modal__card cdl-store-appearance-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'codela_save_module_settings' ) ); ?>">
		<input type="hidden" name="action" value="codela_save_module_settings">
		<input type="hidden" name="codela_module_slug" value="store-appearance">

		<div class="cdl-modal-header cdl-store-appearance-modal__header">
			<div class="cdl-modal-title-group cdl-store-appearance-modal__title-group">
				<h3 id="cdl-store-appearance-product-modal-title"><?php esc_html_e( 'Product details', 'codela-commerce-toolkit' ); ?></h3>
				<span id="cdl-store-appearance-product-modal-description"><?php esc_html_e( 'Keep the active theme or apply Codela styling while WooCommerce retains all product behavior.', 'codela-commerce-toolkit' ); ?></span>
			</div>
			<button type="button" class="cdl-modal-close cdl-store-appearance-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
				<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
			</button>
		</div>

		<div class="cdl-modal-body cdl-store-appearance-modal__body">
			<div class="cdl-region-options-grid" role="radiogroup" aria-label="<?php esc_attr_e( 'Product gallery layout', 'codela-commerce-toolkit' ); ?>">
				<label class="cdl-region-option cdl-account-layout-option cdl-store-surface-option <?php echo esc_attr( 'theme' === $codela_store_appearance_product_gallery_mode ? 'is-active' : '' ); ?>">
					<input type="radio" name="product_gallery_mode" value="theme" <?php checked( $codela_store_appearance_product_gallery_mode, 'theme' ); ?>>
					<span class="cdl-region-option-content">
						<span class="cdl-account-layout-option__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"></rect><path d="M3 9h18"></path><path d="M8 9v11"></path></svg></span>
						<span class="cdl-region-text"><strong><?php esc_html_e( 'Theme / WooCommerce', 'codela-commerce-toolkit' ); ?></strong><span><?php esc_html_e( 'Keep the product gallery supplied by the active theme and WooCommerce.', 'codela-commerce-toolkit' ); ?></span></span>
					</span>
					<span class="cdl-region-check" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg></span>
				</label>

				<label class="cdl-region-option cdl-account-layout-option cdl-store-surface-option <?php echo esc_attr( 'swipe' === $codela_store_appearance_product_gallery_mode ? 'is-active' : '' ); ?>">
					<input type="radio" name="product_gallery_mode" value="swipe" <?php checked( $codela_store_appearance_product_gallery_mode, 'swipe' ); ?>>
					<span class="cdl-region-option-content">
						<span class="cdl-account-layout-option__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path><path d="m15 8 4 4-4 4"></path><path d="m9 8-4 4 4 4"></path></svg></span>
						<span class="cdl-region-text"><strong><?php esc_html_e( 'Full-width swipe', 'codela-commerce-toolkit' ); ?> <small><?php esc_html_e( 'Recommended', 'codela-commerce-toolkit' ); ?></small></strong><span><?php esc_html_e( 'Show a focused, touch-friendly gallery with swipe, arrows and an image counter.', 'codela-commerce-toolkit' ); ?></span></span>
					</span>
					<span class="cdl-region-check" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg></span>
				</label>

				<label class="cdl-region-option cdl-account-layout-option cdl-store-surface-option <?php echo esc_attr( 'editorial' === $codela_store_appearance_product_gallery_mode ? 'is-active' : '' ); ?>">
					<input type="radio" name="product_gallery_mode" value="editorial" <?php checked( $codela_store_appearance_product_gallery_mode, 'editorial' ); ?>>
					<span class="cdl-region-option-content">
						<span class="cdl-account-layout-option__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="3" width="16" height="7" rx="1"></rect><rect x="4" y="14" width="16" height="7" rx="1"></rect></svg></span>
						<span class="cdl-region-text"><strong><?php esc_html_e( 'Editorial flow', 'codela-commerce-toolkit' ); ?></strong><span><?php esc_html_e( 'Place product information after the first image, followed by the remaining images in a clean vertical flow.', 'codela-commerce-toolkit' ); ?></span></span>
					</span>
					<span class="cdl-region-check" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg></span>
				</label>
			</div>
			<p class="description cdl-store-appearance-product-compatibility">
				<?php esc_html_e( 'Codela gallery layouts activate only when the main product uses the standard WooCommerce gallery and summary structure. Block and page-builder templates safely keep their theme layout.', 'codela-commerce-toolkit' ); ?>
			</p>
			<p class="cdl-store-appearance-modal__error" role="alert" hidden></p>
		</div>

		<div class="cdl-store-appearance-modal__footer">
			<button type="submit" class="codela-btn codela-btn--save cdl-store-appearance-save"><span><?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?></span></button>
		</div>
	</form>
</div>

<div
	id="cdl-store-appearance-account-modal"
	class="cdl-modal-overlay cdl-store-appearance-modal"
	role="dialog"
	aria-modal="true"
	aria-labelledby="cdl-store-appearance-account-modal-title"
	aria-describedby="cdl-store-appearance-account-modal-description"
	aria-hidden="true"
	hidden
>
	<form class="cdl-modal-card cdl-store-appearance-modal__card cdl-store-appearance-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'codela_save_module_settings' ) ); ?>">
		<input type="hidden" name="action" value="codela_save_module_settings">
		<input type="hidden" name="codela_module_slug" value="store-appearance">

		<div class="cdl-modal-header cdl-store-appearance-modal__header">
			<div class="cdl-modal-title-group cdl-store-appearance-modal__title-group">
				<h3 id="cdl-store-appearance-account-modal-title"><?php esc_html_e( 'My Account and Orders', 'codela-commerce-toolkit' ); ?></h3>
				<span id="cdl-store-appearance-account-modal-description"><?php esc_html_e( 'Use your theme output or apply Codela\'s account presentation.', 'codela-commerce-toolkit' ); ?></span>
			</div>
			<button type="button" class="cdl-modal-close cdl-store-appearance-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
				<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
			</button>
		</div>

		<div class="cdl-modal-body cdl-store-appearance-modal__body">
			<div class="cdl-region-options-grid" role="radiogroup" aria-label="<?php esc_attr_e( 'Account appearance', 'codela-commerce-toolkit' ); ?>">
				<label class="cdl-region-option cdl-account-layout-option cdl-store-surface-option <?php echo esc_attr( 'theme' === $codela_store_appearance_account_mode ? 'is-active' : '' ); ?>">
					<input type="radio" name="account_mode" value="theme" <?php checked( $codela_store_appearance_account_mode, 'theme' ); ?>>
					<span class="cdl-region-option-content">
						<span class="cdl-account-layout-option__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"></rect><path d="M3 9h18"></path><path d="M8 9v11"></path></svg></span>
						<span class="cdl-region-text"><strong><?php esc_html_e( 'Theme appearance', 'codela-commerce-toolkit' ); ?></strong><span><?php esc_html_e( 'Keep the WooCommerce appearance supplied by the active theme.', 'codela-commerce-toolkit' ); ?></span></span>
					</span>
					<span class="cdl-region-check" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg></span>
				</label>

				<label class="cdl-region-option cdl-account-layout-option cdl-store-surface-option <?php echo esc_attr( 'codela' === $codela_store_appearance_account_mode ? 'is-active' : '' ); ?>">
					<input type="radio" name="account_mode" value="codela" <?php checked( $codela_store_appearance_account_mode, 'codela' ); ?>>
					<span class="cdl-region-option-content">
						<span class="cdl-account-layout-option__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"></rect><path d="M8 8h8"></path><path d="M8 12h8"></path><path d="M8 16h5"></path></svg></span>
						<span class="cdl-region-text"><strong><?php esc_html_e( 'Codela appearance', 'codela-commerce-toolkit' ); ?></strong><span><?php esc_html_e( 'Apply the consistent, mobile-friendly Codela account layout.', 'codela-commerce-toolkit' ); ?></span></span>
					</span>
					<span class="cdl-region-check" aria-hidden="true"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg></span>
				</label>
			</div>
			<p class="cdl-store-appearance-modal__error" role="alert" hidden></p>
		</div>

		<div class="cdl-store-appearance-modal__footer">
			<button type="submit" class="codela-btn codela-btn--save cdl-store-appearance-save"><span><?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?></span></button>
		</div>
	</form>
</div>

<div
	id="cdl-store-appearance-accent-modal"
	class="cdl-modal-overlay cdl-store-appearance-modal"
	role="dialog"
	aria-modal="true"
	aria-labelledby="cdl-store-appearance-accent-modal-title"
	aria-describedby="cdl-store-appearance-accent-modal-description"
	aria-hidden="true"
	hidden
>
	<form class="cdl-modal-card cdl-store-appearance-modal__card cdl-store-appearance-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'codela_save_module_settings' ) ); ?>">
		<input type="hidden" name="action" value="codela_save_module_settings">
		<input type="hidden" name="codela_module_slug" value="store-appearance">
		<input type="hidden" name="accent_color" id="cdl-store-appearance-accent" value="<?php echo esc_attr( $codela_store_appearance_accent ); ?>">

		<div class="cdl-modal-header cdl-store-appearance-modal__header">
			<div class="cdl-modal-title-group cdl-store-appearance-modal__title-group">
				<h3 id="cdl-store-appearance-accent-modal-title"><?php esc_html_e( 'Accent color', 'codela-commerce-toolkit' ); ?></h3>
				<span id="cdl-store-appearance-accent-modal-description"><?php esc_html_e( 'This color is shared by every area using Codela appearance.', 'codela-commerce-toolkit' ); ?></span>
			</div>
			<button type="button" class="cdl-modal-close cdl-store-appearance-close" aria-label="<?php esc_attr_e( 'Close', 'codela-commerce-toolkit' ); ?>">
				<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
			</button>
		</div>

		<div class="cdl-modal-body cdl-store-appearance-modal__body">
			<section class="cdl-account-accent-panel cdl-store-appearance-accent-panel">
				<div class="cdl-account-accent-panel__head">
					<div class="cdl-region-text"><strong><?php esc_html_e( 'Accent color', 'codela-commerce-toolkit' ); ?></strong><span><?php esc_html_e( 'Used for active navigation, links and important storefront actions.', 'codela-commerce-toolkit' ); ?></span></div>
					<button type="button" id="cdl-store-appearance-accent-reset" class="button button-secondary"><?php esc_html_e( 'Reset', 'codela-commerce-toolkit' ); ?></button>
				</div>
				<div class="cdl-account-accent-fields">
					<label class="cdl-account-accent-picker" for="cdl-store-appearance-accent-picker">
						<span class="screen-reader-text"><?php esc_html_e( 'Accent color', 'codela-commerce-toolkit' ); ?></span>
						<input type="color" id="cdl-store-appearance-accent-picker" value="<?php echo esc_attr( $codela_store_appearance_accent ); ?>">
					</label>
					<label class="cdl-account-accent-hex" for="cdl-store-appearance-accent-hex">
						<span class="screen-reader-text"><?php esc_html_e( 'Accent color hexadecimal value', 'codela-commerce-toolkit' ); ?></span>
						<input type="text" id="cdl-store-appearance-accent-hex" value="<?php echo esc_attr( strtoupper( $codela_store_appearance_accent ) ); ?>" maxlength="7" inputmode="text" autocomplete="off">
					</label>
				</div>
			</section>
			<p class="cdl-store-appearance-modal__error" role="alert" hidden></p>
		</div>

		<div class="cdl-store-appearance-modal__footer">
			<button type="submit" class="codela-btn codela-btn--save cdl-store-appearance-save"><span><?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?></span></button>
		</div>
	</form>
</div>

<noscript>
<form id="cdl-store-appearance-fallback" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="codela-card cdl-store-appearance-fallback">
	<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( 'codela_save_module_settings' ) ); ?>">
	<input type="hidden" name="action" value="codela_save_module_settings">
	<input type="hidden" name="codela_module_slug" value="store-appearance">
	<p><strong><?php esc_html_e( 'Store Appearance', 'codela-commerce-toolkit' ); ?></strong></p>
	<p>
		<label for="cdl-store-appearance-product-mode-fallback"><?php esc_html_e( 'Product gallery layout', 'codela-commerce-toolkit' ); ?></label><br>
		<select id="cdl-store-appearance-product-mode-fallback" name="product_gallery_mode">
			<option value="theme" <?php selected( $codela_store_appearance_product_gallery_mode, 'theme' ); ?>><?php esc_html_e( 'Theme / WooCommerce', 'codela-commerce-toolkit' ); ?></option>
			<option value="swipe" <?php selected( $codela_store_appearance_product_gallery_mode, 'swipe' ); ?>><?php esc_html_e( 'Full-width swipe', 'codela-commerce-toolkit' ); ?></option>
			<option value="editorial" <?php selected( $codela_store_appearance_product_gallery_mode, 'editorial' ); ?>><?php esc_html_e( 'Editorial flow', 'codela-commerce-toolkit' ); ?></option>
		</select>
	</p>
	<p>
		<label for="cdl-store-appearance-account-mode-fallback"><?php esc_html_e( 'Account appearance', 'codela-commerce-toolkit' ); ?></label><br>
		<select id="cdl-store-appearance-account-mode-fallback" name="account_mode">
			<option value="theme" <?php selected( $codela_store_appearance_account_mode, 'theme' ); ?>><?php esc_html_e( 'Theme appearance', 'codela-commerce-toolkit' ); ?></option>
			<option value="codela" <?php selected( $codela_store_appearance_account_mode, 'codela' ); ?>><?php esc_html_e( 'Codela appearance', 'codela-commerce-toolkit' ); ?></option>
		</select>
	</p>
	<p>
		<label for="cdl-store-appearance-accent-fallback"><?php esc_html_e( 'Accent color', 'codela-commerce-toolkit' ); ?></label><br>
		<input id="cdl-store-appearance-accent-fallback" type="text" name="accent_color" value="<?php echo esc_attr( $codela_store_appearance_accent ); ?>" maxlength="7">
	</p>
	<div class="cdl-store-appearance-fallback__actions">
		<a href="#cdl-store-appearance-settings" class="button button-secondary"><?php esc_html_e( 'Close', 'codela-commerce-toolkit' ); ?></a>
		<button type="submit" class="codela-btn codela-btn--save"><?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?></button>
	</div>
</form>
</noscript>

<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
