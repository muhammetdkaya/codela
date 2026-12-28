<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method.
$is_active = codela_is_module_active( 'basket-rules' );
?>
<div id="cdl-submodule-settings-wrap" data-slug="basket-rules" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">
	<?php if ( ! $is_active ) : ?>
	<div class="cdl-submodule-inactive-banner">
		<strong><?php esc_html_e( 'Module Disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'To use this module, enable the toggle in the left menu.', 'codela-commerce-toolkit' ); ?>
		<button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="basket-rules"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
	</div>
	<?php endif; ?>
	<div class="codela-card">
		<div class="codela-card-head"><div class="cdl-card-head-row"><div class="cdl-card-head-text">
			<h3><?php esc_html_e( 'Offers without a code', 'codela-commerce-toolkit' ); ?></h3>
			<span class="cdl-sub"><?php esc_html_e( 'The rules are written in the store panel, under Campaigns. While this module is off none of them applies.', 'codela-commerce-toolkit' ); ?></span>
		</div></div></div>
		<?php if ( \Codela\Includes\StoreApp::enabled() ) : ?>
		<div class="codela-card-body"><a class="button button-primary" href="<?php echo esc_url( \Codela\Includes\StoreApp::url( 'kampanyalar/kurallar' ) ); ?>"><?php esc_html_e( 'Open in the store app', 'codela-commerce-toolkit' ); ?></a></div>
		<?php endif; ?>
	</div>
</div>
