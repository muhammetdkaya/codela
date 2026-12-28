<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method.
$place     = \Codela\Modules\StorePickup\Pickup::place();
$is_active = codela_is_module_active( 'store-pickup' );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdl-flex-col cdl-settings-form">
	<input type="hidden" name="action" value="codela_save_module_settings">
	<input type="hidden" name="codela_module_slug" value="store-pickup">
	<?php wp_nonce_field( 'codela_save_module_settings' ); wp_referer_field(); ?>
	<div id="cdl-submodule-settings-wrap" data-slug="store-pickup" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">
		<?php if ( ! $is_active ) : ?>
		<div class="cdl-submodule-inactive-banner">
			<strong><?php esc_html_e( 'Module Disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'To use this module, enable the toggle in the left menu.', 'codela-commerce-toolkit' ); ?>
			<button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="store-pickup"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
		</div>
		<?php endif; ?>
		<div class="codela-card">
			<div class="codela-card-head"><div class="cdl-card-head-row"><div class="cdl-card-head-text">
				<h3><?php esc_html_e( 'Pick up from the store', 'codela-commerce-toolkit' ); ?></h3>
				<span class="cdl-sub"><?php esc_html_e( 'The customer sees this at the checkout and in the message that the order is ready.', 'codela-commerce-toolkit' ); ?></span>
			</div></div></div>
			<div class="codela-card-body cdl-p-0"><div class="cdl-list-group">
				<div class="cdl-list-item cdl-list-item--col"><div class="codela-field cdl-w-full">
					<label for="codela-pickup-address"><?php esc_html_e( 'Address', 'codela-commerce-toolkit' ); ?></label>
					<textarea id="codela-pickup-address" name="address" rows="3" maxlength="300"><?php echo esc_textarea( $place['address'] ); ?></textarea>
				</div></div>
				<div class="cdl-list-item cdl-list-item--col"><div class="codela-field cdl-w-full">
					<label for="codela-pickup-hours"><?php esc_html_e( 'Opening hours', 'codela-commerce-toolkit' ); ?></label>
					<input id="codela-pickup-hours" type="text" name="hours" maxlength="120" value="<?php echo esc_attr( $place['hours'] ); ?>">
				</div></div>
			</div></div>
		</div>
	</div>
	<div class="codela-save-bar"><button type="submit" class="codela-btn codela-btn--save"><?php esc_html_e( 'Save Changes', 'codela-commerce-toolkit' ); ?></button></div>
</form>
