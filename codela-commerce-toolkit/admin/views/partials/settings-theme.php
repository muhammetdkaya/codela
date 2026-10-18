<?php
if ( ! defined( 'ABSPATH' ) || ! current_user_can( 'manage_options' ) ) { exit; }
require_once CODELA_PLUGIN_DIR . 'includes/theme-settings-fields.php';
$theme = wp_get_theme( 'codela-storefront' );
$installed = $theme->exists();
$active = 'codela-storefront' === get_template();
$is_overview = empty( $current_tab ) || 'theme' === $current_tab;
$version = $is_overview ? codela_theme_package_version() : (string) $theme->get( 'Version' );
$errors = codela_theme_requirements();
$settings = codela_theme_settings();
$sections = codela_theme_settings_sections();
$selected_id = isset( $current_tab ) && 0 === strpos( $current_tab, 'theme-' ) ? substr( $current_tab, 6 ) : '';
$selected_section = $sections[ $selected_id ] ?? null;
$actions = current_user_can( 'install_themes' ) && ! is_multisite() ? [ 'download' => __( 'Download', 'codela-commerce-toolkit' ) ] : [];
if ( ! $errors && ! is_multisite() ) {
    if ( ! $installed && current_user_can( 'install_themes' ) ) { $actions['install'] = __( 'Install theme', 'codela-commerce-toolkit' ); }
    if ( $installed && version_compare( $version, $theme->get( 'Version' ), '>' ) && current_user_can( 'update_themes' ) ) { $actions['update'] = __( 'Update theme', 'codela-commerce-toolkit' ); }
    if ( $installed && ! $active && current_user_can( 'switch_themes' ) ) { $actions['activate'] = __( 'Activate theme', 'codela-commerce-toolkit' ); }
}
?>
<?php if ( $is_overview ) : ?>
<div class="cdl-card"><div class="cdl-card-body">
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
    </div>
</div></div>
<?php endif; ?>
<?php if ( 'theme-pages' === ( $current_tab ?? '' ) && function_exists( 'codela_sections_admin_pages' ) ) { codela_sections_admin_pages(); return; } ?>
<div class="cdl-card"><div class="cdl-card-body">
    <?php if ( ! $sections ) : ?>
        <h3><?php esc_html_e( 'Theme settings', 'codela-commerce-toolkit' ); ?></h3>
        <p><?php esc_html_e( 'Install or update Codela Storefront to load its settings. Settings are provided by the installed theme.', 'codela-commerce-toolkit' ); ?></p>
    <?php elseif ( ! $selected_section ) : ?>
        <h3><?php esc_html_e( 'Theme settings', 'codela-commerce-toolkit' ); ?></h3>
        <p><?php esc_html_e( 'Choose a section from the Theme submenu. Each section is defined by the installed theme.', 'codela-commerce-toolkit' ); ?></p>
        <?php foreach ( $sections as $section ) : ?>
            <p><a href="<?php echo esc_url( codela_theme_admin_url( $section['id'] ) ); ?>"><?php echo esc_html( $section['label'] ); ?> &rarr;</a></p>
        <?php endforeach; ?>
    <?php else : ?>
        <h3><?php echo esc_html( $selected_section['label'] ); ?></h3>
        <?php if ( $selected_section['description'] ) : ?><p><?php echo esc_html( $selected_section['description'] ); ?></p><?php endif; ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="codela_theme">
            <input type="hidden" name="operation" value="save">
            <input type="hidden" name="section" value="<?php echo esc_attr( $selected_section['id'] ); ?>">
            <?php wp_nonce_field( 'codela_theme_save' ); ?>
            <?php codela_theme_render_fields( $selected_section['fields'], $settings ); ?>
            <?php submit_button(); ?>
        </form>
        <p class="description"><?php esc_html_e( 'Colors and component appearance use Codela’s existing Store Appearance settings.', 'codela-commerce-toolkit' ); ?></p>
    <?php endif; ?>
</div>
</div>
