<?php if ( ! defined( 'ABSPATH' ) ) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

// Sadece debug modu açıksa göster.
$_cdl_gs    = get_option( 'codela_settings', [] );
$_cdl_debug = ( defined( 'CODELA_DEBUG' ) && CODELA_DEBUG ) || ! empty( $_cdl_gs['debug'] );

if ( ! $_cdl_debug ) {
    return;
}

$wpc_system_tools_context = isset( $wpc_system_tools_context ) ? (array) $wpc_system_tools_context : [];
$current_view = isset( $wpc_system_tools_context['view'] ) ? sanitize_key( (string) $wpc_system_tools_context['view'] ) : '';
$current_tab  = isset( $wpc_system_tools_context['tab'] )  ? sanitize_key( (string) $wpc_system_tools_context['tab'] )  : '';

if ( 'brain' !== $current_view ) {
    return;
}

$debug_url = function_exists( 'codela_get_brain_tab_url' )
    ? codela_get_brain_tab_url( 'debug-log' )
    : wp_nonce_url(
        admin_url( 'admin.php?page=codela-commerce-toolkit&view=brain&tab=debug-log' ),
        'codela_debug_log_view'
    );
?>
<div class="cdl-settings-sidebar-group">
    <span class="cdl-settings-sidebar-label"><?php esc_html_e( 'System tools', 'codela-commerce-toolkit' ); ?></span>
    <a href="<?php echo esc_url( $debug_url ); ?>"
       class="cdl-settings-sidebar-item <?php echo esc_attr( ( $current_view === 'brain' && $current_tab === 'debug-log' ) ? 'is-active' : '' ); ?>">
        <span class="cdl-settings-sidebar-icon"><?php echo wp_kses_post( function_exists( 'codela_render_icon' ) ? codela_render_icon( 'terminal' ) : '' ); ?></span>
        <span class="cdl-settings-sidebar-text"><?php esc_html_e( 'Debug', 'codela-commerce-toolkit' ); ?></span>
    </a>
</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
