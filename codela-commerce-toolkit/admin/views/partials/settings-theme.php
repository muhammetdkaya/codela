<?php
if ( ! defined( 'ABSPATH' ) || ! current_user_can( 'manage_options' ) ) { exit; }
$theme = wp_get_theme( 'codela-storefront' );
$installed = $theme->exists();
$active = 'codela-storefront' === get_template();
$version = codela_theme_package_version();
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
    </div>
</div>
<div class="cdl-card" style="padding:28px;max-width:900px;margin-top:20px">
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
            <?php foreach ( $selected_section['fields'] as $field ) :
                $key = $field['id'];
                $value = $settings[ $key ] ?? ( 'checkbox' === $field['type'] ? $field['default'] : '' );
                $input_id = 'codela-theme-' . $key;
                ?>
                <p>
                    <label for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( __( $field['label'], 'codela-storefront' ) ); ?></label><br>
                    <?php if ( 'checkbox' === $field['type'] ) : ?>
                        <input type="hidden" name="theme_values[<?php echo esc_attr( $key ); ?>]" value="0">
                        <input type="checkbox" id="<?php echo esc_attr( $input_id ); ?>" name="theme_values[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( in_array( $value, [ true, 1, '1' ], true ) ); ?>>
                    <?php elseif ( 'menu' === $field['type'] ) : ?>
                        <select id="<?php echo esc_attr( $input_id ); ?>" name="theme_values[<?php echo esc_attr( $key ); ?>]">
                            <option value="0"><?php esc_html_e( 'Automatic product categories', 'codela-commerce-toolkit' ); ?></option>
                            <?php foreach ( wp_get_nav_menus() as $menu ) : ?><option value="<?php echo esc_attr( $menu->term_id ); ?>" <?php selected( (int) $value, $menu->term_id ); ?>><?php echo esc_html( $menu->name ); ?></option><?php endforeach; ?>
                        </select>
                    <?php elseif ( 'product' === $field['type'] ) : ?>
                        <input type="number" min="0" step="1" id="<?php echo esc_attr( $input_id ); ?>" name="theme_values[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>">
                    <?php else : ?>
                        <input class="regular-text" type="text" id="<?php echo esc_attr( $input_id ); ?>" maxlength="<?php echo esc_attr( $field['maxlength'] ); ?>" name="theme_values[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( $field['placeholder'] ); ?>">
                    <?php endif; ?>
                </p>
                <?php if ( $field['description'] ) : ?><p class="description"><?php echo esc_html( __( $field['description'], 'codela-storefront' ) ); ?></p><?php endif; ?>
            <?php endforeach; ?>
            <?php submit_button(); ?>
        </form>
        <p class="description"><?php esc_html_e( 'Colors and component appearance use Codela’s existing Store Appearance settings.', 'codela-commerce-toolkit' ); ?></p>
    <?php endif; ?>
</div>

