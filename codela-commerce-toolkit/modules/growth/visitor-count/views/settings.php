<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method.
$is_active = codela_is_module_active( 'visitor-count' );
?>
<div id="cdl-submodule-settings-wrap" data-slug="visitor-count" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">
	<?php if ( ! $is_active ) : ?>
	<div class="cdl-submodule-inactive-banner">
		<strong><?php esc_html_e( 'Module Disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'To use this module, enable the toggle in the left menu.', 'codela-commerce-toolkit' ); ?>
		<button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="visitor-count"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
	</div>
	<?php endif; ?>
	<div class="codela-card">
		<div class="codela-card-head"><div class="cdl-card-head-row"><div class="cdl-card-head-text">
			<h3><?php esc_html_e( 'How far your visitors get', 'codela-commerce-toolkit' ); ?></h3>
			<span class="cdl-sub"><?php esc_html_e( 'The numbers are in the store panel, under Reports. No cookie is set and nobody can be recognised from them.', 'codela-commerce-toolkit' ); ?></span>
		</div></div></div>
		<?php if ( \Codela\Includes\StoreApp::enabled() ) : ?>
		<div class="codela-card-body"><a class="button button-primary" href="<?php echo esc_url( \Codela\Includes\StoreApp::url( 'raporlar/huni' ) ); ?>"><?php esc_html_e( 'Open in the store app', 'codela-commerce-toolkit' ); ?></a></div>
		<?php endif; ?>
	</div>
</div>
