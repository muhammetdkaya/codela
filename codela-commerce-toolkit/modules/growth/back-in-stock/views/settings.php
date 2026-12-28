<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method.
$is_active = codela_is_module_active( 'back-in-stock' );
$waiting   = \Codela\Modules\BackInStock\Waiting::most();
?>
<div id="cdl-submodule-settings-wrap" data-slug="back-in-stock" class="cdl-flex-col cdl-gap-4 <?php echo esc_attr( $is_active ? '' : 'cdl-submodule-is-off' ); ?>">
	<?php if ( ! $is_active ) : ?>
	<div class="cdl-submodule-inactive-banner">
		<strong><?php esc_html_e( 'Module Disabled', 'codela-commerce-toolkit' ); ?></strong>&nbsp;&mdash; <?php esc_html_e( 'To use this module, enable the toggle in the left menu.', 'codela-commerce-toolkit' ); ?>
		<button class="cdl-btn-enable cdl-submodule-enable-btn" data-slug="back-in-stock"><?php esc_html_e( 'Enable', 'codela-commerce-toolkit' ); ?></button>
	</div>
	<?php endif; ?>
	<div class="codela-card">
		<div class="codela-card-head"><div class="cdl-card-head-row"><div class="cdl-card-head-text">
			<h3><?php esc_html_e( 'Waiting for a product', 'codela-commerce-toolkit' ); ?></h3>
			<span class="cdl-sub"><?php esc_html_e( 'They are told by email two minutes after the stock is entered. Each address is deleted once the message has gone.', 'codela-commerce-toolkit' ); ?></span>
		</div></div></div>
		<div class="codela-card-body cdl-p-0"><div class="cdl-list-group">
			<?php foreach ( $waiting as $id => $people ) : ?>
			<div class="cdl-list-item"><div class="cdl-list-info"><strong><?php echo esc_html( wp_strip_all_tags( get_the_title( $id ) ) ); ?></strong></div><span><?php echo esc_html( number_format_i18n( $people ) ); ?></span></div>
			<?php endforeach; ?>
			<?php if ( ! $waiting ) : ?>
			<div class="cdl-list-item"><div class="cdl-list-info"><span><?php esc_html_e( 'Nobody is waiting right now.', 'codela-commerce-toolkit' ); ?></span></div></div>
			<?php endif; ?>
		</div></div>
	</div>
</div>
