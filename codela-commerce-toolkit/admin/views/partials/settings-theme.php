<?php
if ( ! defined( 'ABSPATH' ) || ! current_user_can( 'manage_options' ) ) { exit; }
$theme = wp_get_theme( 'codela-storefront' );
$installed = $theme->exists();
$active = 'codela-storefront' === get_template();
$version = codela_theme_package_version();
$errors = codela_theme_requirements();
$settings = codela_theme_settings();
$actions = current_user_can( 'install_themes' ) && ! is_multisite() ? [ 'download' => __( 'Download', 'codela-commerce-toolkit' ) ] : [];
if ( ! $errors && ! is_multisite() ) {
    if ( ! $installed && current_user_can( 'install_themes' ) ) { $actions['install'] = __( 'Install theme', 'codela-commerce-toolkit' ); }
    if ( $installed && version_compare( $version, $theme->get( 'Version' ), '>' ) && current_user_can( 'update_themes' ) ) { $actions['update'] = __( 'Update theme', 'codela-commerce-toolkit' ); }
    if ( $installed && ! $active && current_user_can( 'switch_themes' ) ) { $actions['activate'] = __( 'Activate theme', 'codela-commerce-toolkit' ); }
}
?>
<div class="cdl-card" style="padding:28px;max-width:900px">
    <h2><?php esc_html_e( 'Theme', 'codela-commerce-toolkit' ); ?> · Codela Storefront</h2>
    <p><?php esc_html_e( 'A lightweight WooCommerce block theme with full-screen menu, search and cart.', 'codela-commerce-toolkit' ); ?></p>
    <p><strong><?php echo esc_html( $active ? __( 'Active', 'codela-commerce-toolkit' ) : ( $installed ? __( 'Installed', 'codela-commerce-toolkit' ) : __( 'Not installed', 'codela-commerce-toolkit' ) ) ); ?></strong> · <?php echo esc_html( $installed ? $theme->get( 'Version' ) : $version ); ?></p>
    <p><?php esc_html_e( 'Installation does not activate the theme. Activation changes the storefront. Your products, orders and existing theme are preserved.', 'codela-commerce-toolkit' ); ?></p>
    <?php foreach ( $errors as $error ) : ?><p class="notice notice-warning"><?php echo esc_html( $error ); ?></p><?php endforeach; ?>
    <?php if ( is_multisite() ) : ?><p><?php esc_html_e( 'Manage themes through Network Admin on multisite.', 'codela-commerce-toolkit' ); ?></p><?php endif; ?>
    <div style="display:flex;gap:12px;flex-wrap:wrap;margin:24px 0">
    <?php foreach ( $actions as $operation => $label ) : ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="codela_theme"><input type="hidden" name="operation" value="<?php echo esc_attr( $operation ); ?>">
            <?php wp_nonce_field( 'codela_theme_' . $operation ); ?>
            <button type="submit" class="button <?php echo 'download' === $operation ? '' : 'button-primary'; ?>"><?php echo esc_html( $label ); ?></button>
        </form>
    <?php endforeach; ?>
    <?php if ( $installed ) : ?><a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View site', 'codela-commerce-toolkit' ); ?></a><?php endif; ?>
    </div><hr>
    <h3><?php esc_html_e( 'Theme settings', 'codela-commerce-toolkit' ); ?></h3>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="codela_theme"><input type="hidden" name="operation" value="save"><?php wp_nonce_field( 'codela_theme_save' ); ?>
        <p><label for="codela-theme-brand"><?php esc_html_e( 'Brand name', 'codela-commerce-toolkit' ); ?></label><br><input class="regular-text" id="codela-theme-brand" name="brand" value="<?php echo esc_attr( $settings['brand'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></p>
        <p><label for="codela-theme-menu"><?php esc_html_e( 'Main menu', 'codela-commerce-toolkit' ); ?></label><br><select id="codela-theme-menu" name="menu_id"><option value="0"><?php esc_html_e( 'Automatic product categories', 'codela-commerce-toolkit' ); ?></option><?php foreach ( wp_get_nav_menus() as $menu ) : ?><option value="<?php echo esc_attr( $menu->term_id ); ?>" <?php selected( (int) $settings['menu_id'], $menu->term_id ); ?>><?php echo esc_html( $menu->name ); ?></option><?php endforeach; ?></select></p>
        <p><label for="codela-theme-product"><?php esc_html_e( 'Homepage featured product', 'codela-commerce-toolkit' ); ?></label><br><input type="number" min="0" id="codela-theme-product" name="hero_product_id" value="<?php echo esc_attr( $settings['hero_product_id'] ); ?>"></p>
        <p class="description"><?php esc_html_e( 'Enter a product ID, or leave 0 to use the newest visible product. A static homepage uses its own editable page content.', 'codela-commerce-toolkit' ); ?></p>
        <?php submit_button(); ?>
    </form>
    <p><?php esc_html_e( 'Colors and component appearance continue to use Codela’s existing Store Appearance settings.', 'codela-commerce-toolkit' ); ?></p>
</div>
