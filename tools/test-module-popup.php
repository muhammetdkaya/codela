<?php
/** Popup fixture built from the production partial; browser requests stay local. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( 1 ); }
$registry = \Codela\Core\ModuleRegistry::instance()->all();
$cards = '';
foreach ( [ 'growth', 'shipping', 'fraud', 'bank-transfer' ] as $slug ) {
    $meta = codela_get_module_display_meta( $slug );
    $children = [];
    foreach ( $registry as $child => $config ) {
        if ( ( $config['parent'] ?? '' ) !== $slug || ! empty( $config['settings_only'] ) ) { continue; }
        $display = codela_get_module_display_meta( $child );
        $children[] = [ 'slug' => $child, 'title' => $display['title'], 'page' => $config['page'] ?? '', 'selected' => false, 'active' => false, 'paused' => false, 'disabled' => false ];
    }
    $info = [
        'slug' => $slug, 'title' => $meta['title'], 'subtitle' => $meta['subtitle'],
        'is_group' => (bool) $children, 'children' => $children,
        'active' => (bool) $children, 'has_page' => ! empty( $registry[$slug]['page'] ),
        'settings_url' => 'http://preview.test/settings/' . $slug,
        'preview_url' => 'http://preview.test/' . $slug . '.html',
    ];
    $cards .= '<div tabindex="0" class="codela-module-card cdl-has-detail' . ( $children ? ' is-active' : '' ) . '" data-slug="' . esc_attr( $slug ) . '" data-module-info="' . esc_attr( wp_json_encode( $info ) ) . '"><span class="wmc-icon">' . codela_render_icon( $registry[$slug]['icon'] ?? 'box' ) . '</span>' . esc_html( $meta['title'] ) . '<input class="codela-module-toggle" type="checkbox" data-slug="' . esc_attr( $slug ) . '"></div>';
}
$popup = codela_capture_output_with_assets( static function() {
    require CODELA_PLUGIN_DIR . 'admin/views/partials/module-detail-popup.php';
} );
$html = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><script src="http://preview.test/jquery.js"></script><style>body{margin:0;font:14px Arial}.codela-module-card{padding:12px}.button{padding:8px 12px;text-decoration:none;background:#3858e9;color:#fff;border-radius:6px}</style>';
foreach ( $popup['assets'] as $asset ) {
    if ( 'style' === $asset['type'] ) { $html .= '<style>' . $asset['content'] . '</style>'; }
}
$html .= '</head><body>' . $cards . $popup['html'];
foreach ( $popup['assets'] as $asset ) {
    if ( 'script' === $asset['type'] ) { $html .= '<script>' . $asset['content'] . '</script>'; }
}
// Record the existing control bridge without running a real server mutation.
$html .= '<script>window.popupToggleCalls=[];jQuery(document).on("change", ".codela-module-toggle", function(){window.popupToggleCalls.push(this.getAttribute("data-slug"));});</script></body></html>';
file_put_contents( '/tmp/codela-preview-output/popup-fixture.html', $html );
copy( ABSPATH . WPINC . '/js/jquery/jquery.min.js', '/tmp/codela-preview-output/jquery.js' );
echo "PASS production popup fixture\n";
