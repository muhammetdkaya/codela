<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method.
$is_active = codela_is_module_active( 'profit' );
?>
<div id="cdl-submodule-settings-wrap" data-slug="profit" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">
	<?php if ( ! $is_active ) : ?>
	<div class="cdl-submodule-inactive-banner">
		<strong><?php esc_html_e( 'Module Disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'To use this module, enable the toggle in the left menu.', 'codela-commerce-toolkit' ); ?>
		<button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="profit"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
	</div>
	<?php endif; ?>
	<div class="codela-card">
		<div class="codela-card-head"><div class="cdl-card-head-row"><div class="cdl-card-head-text">
			<h3><?php esc_html_e( 'What is left of your sales', 'codela-commerce-toolkit' ); ?></h3>
			<span class="cdl-sub"><?php esc_html_e( 'Costs are written and the result is read in the store panel, under Reports.', 'codela-commerce-toolkit' ); ?></span>
		</div></div></div>
		<?php if ( \Codela\Includes\StoreApp::enabled() ) : ?>
		<div class="codela-card-body"><a class="button button-primary" href="<?php echo esc_url( \Codela\Includes\StoreApp::url( 'raporlar/karlilik' ) ); ?>"><?php esc_html_e( 'Open in the store app', 'codela-commerce-toolkit' ); ?></a></div>
		<?php endif; ?>
	</div>
</div>
