<?php
/**
 * Module previews for the Modules page.
 *
 * A preview is produced by the module's own rendering code with sample data,
 * so it never goes stale: change a widget and its preview changes with it.
 * The admin shows the returned HTML document in an iframe, which keeps the
 * storefront CSS away from the admin styles (and vice versa).
 *
 * Providers are registered per top-level module slug via the
 * `codela_module_preview_providers` filter; a module without a provider simply
 * has no "Preview" button.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'codela_module_preview_providers' ) ) {
    /** @return array<string, callable> slug => callable( string $device ): string (full HTML document) */
    function codela_module_preview_providers(): array {
        $providers = [
            'growth' => 'codela_module_preview_growth',
        ];
        return (array) apply_filters( 'codela_module_preview_providers', $providers );
    }
}

if ( ! function_exists( 'codela_module_has_preview' ) ) {
    function codela_module_has_preview( string $slug ): bool {
        $providers = codela_module_preview_providers();
        return isset( $providers[ $slug ] ) && is_callable( $providers[ $slug ] ) && class_exists( 'WooCommerce' );
    }
}

if ( ! function_exists( 'codela_module_preview_url' ) ) {
    function codela_module_preview_url( string $slug ): string {
        return add_query_arg(
            [
                'action' => 'codela_module_preview',
                'slug'   => $slug,
                'nonce'  => wp_create_nonce( 'codela_module_preview' ),
            ],
            admin_url( 'admin-ajax.php' )
        );
    }
}

if ( ! function_exists( 'codela_module_preview_instance' ) ) {
    /**
     * The module object for rendering: the live instance when the module is
     * active, otherwise a fresh instance without init() — construction does not
     * register hooks, so previewing a switched-off module has no side effects.
     */
    function codela_module_preview_instance( string $slug ) {
        if ( class_exists( '\Codela\Core\Codela' ) ) {
            $live = \Codela\Core\Codela::get_instance()->get_module( $slug );
            if ( $live ) {
                return $live;
            }
        }
        if ( ! class_exists( '\Codela\Core\ModuleRegistry' ) ) {
            return null;
        }
        $config = \Codela\Core\ModuleRegistry::instance()->get( $slug );
        if ( ! is_array( $config ) || empty( $config['class'] ) ) {
            return null;
        }
        $class = $config['class'];
        if ( ! class_exists( $class ) ) {
            $file = ! empty( $config['base_dir'] )
                ? rtrim( $config['base_dir'], '/' ) . '/class-module.php'
                : CODELA_PLUGIN_DIR . 'modules/' . $slug . '/class-module.php';
            if ( ! file_exists( $file ) ) {
                return null;
            }
            if ( function_exists( 'codela_guarded_require_module' ) ) {
                if ( ! codela_guarded_require_module( $slug, $file ) ) {
                    return null;
                }
            } else {
                require_once $file;
            }
        }
        return class_exists( $class ) ? new $class( null ) : null;
    }
}

if ( ! function_exists( 'codela_module_preview_ajax' ) ) {
    function codela_module_preview_ajax(): void {
        $nonce = sanitize_text_field( wp_unslash( $_GET['nonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_module_preview' ) || ! current_user_can( 'manage_woocommerce' ) ) {
            status_header( 403 );
            exit;
        }
        $slug      = sanitize_key( wp_unslash( $_GET['slug'] ?? '' ) );
        $providers = codela_module_preview_providers();
        if ( ! isset( $providers[ $slug ] ) || ! is_callable( $providers[ $slug ] ) ) {
            status_header( 404 );
            exit;
        }

        nocache_headers();
        header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
        header( 'X-Robots-Tag: noindex' );
        echo call_user_func( $providers[ $slug ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- providers return documents built from escaped module markup.
        exit;
    }
    add_action( 'wp_ajax_codela_module_preview', 'codela_module_preview_ajax' );
}

if ( ! function_exists( 'codela_module_preview_sample_product' ) ) {
    /** In-memory sample product (never saved). */
    function codela_module_preview_sample_product( int $stock = 3 ) {
        if ( ! class_exists( 'WC_Product_Simple' ) ) {
            return null;
        }
        $product = new WC_Product_Simple();
        $product->set_name( __( 'Linen shirt', 'codela-commerce-toolkit' ) );
        $product->set_regular_price( '1299' );
        $product->set_sale_price( '999' );
        $product->set_price( '999' );
        $product->set_manage_stock( true );
        $product->set_stock_quantity( $stock );
        $product->set_stock_status( 'instock' );
        return $product;
    }
}

if ( ! function_exists( 'codela_module_preview_document' ) ) {
    /**
     * Feature-card preview document: one card per sub-module with its name,
     * a one-line purpose, an On/Off chip and the widget itself — no mock
     * product page. Enabled features come first; switched-off ones are dimmed.
     *
     * @param array  $features [ [ 'slug', 'markup' ] ]
     * @param string[] $stylesheets Absolute URLs.
     * @param string $extra_head Extra <head> markup (tokens, config scripts).
     * @param string $extra_body Extra scripts before </body>.
     */
    function codela_module_preview_document( array $features, array $stylesheets, string $extra_head = '', string $extra_body = '', string $body_class = '' ): string {
        $cards = [];
        foreach ( $features as $f ) {
            $slug   = (string) $f['slug'];
            $meta   = function_exists( 'codela_get_module_display_meta' ) ? codela_get_module_display_meta( $slug ) : [];
            $title  = function_exists( 'codela_clean_module_title' ) ? codela_clean_module_title( (string) ( $meta['title'] ?? $slug ) ) : (string) ( $meta['title'] ?? $slug );
            $active = function_exists( 'codela_is_module_active' ) && codela_is_module_active( $slug );
            $cards[] = [
                'title'    => $title,
                'subtitle' => (string) ( $meta['subtitle'] ?? '' ),
                'active'   => $active,
                'markup'   => (string) $f['markup'],
            ];
        }
        usort( $cards, static fn( $x, $y ) => (int) $y['active'] - (int) $x['active'] );

        ob_start();
        ?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php echo esc_attr( get_option( 'blog_charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<?php foreach ( $stylesheets as $href ) : ?>
<link rel="stylesheet" href="<?php echo esc_url( $href ); ?>">
<?php endforeach; ?>
<style>
*{box-sizing:border-box}
html,body{margin:0;background:transparent}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;color:#1d1d1f;font-size:14px;line-height:1.5;-webkit-font-smoothing:antialiased}
.ft-list{display:flex;flex-direction:column;gap:12px;padding:2px}
.ft{border:1px solid #e3e3e8;border-radius:14px;background:#fff;overflow:hidden}
.ft-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:12px 14px 10px}
.ft-title{margin:0;font-size:14px;font-weight:650;line-height:1.3}
.ft-sub{margin:2px 0 0;color:#6e6e73;font-size:12.5px;line-height:1.45}
.ft-chip{flex-shrink:0;display:inline-flex;align-items:center;gap:6px;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:600;line-height:1.4}
.ft-chip::before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor}
.ft-chip--on{background:#eaf7ee;color:#1f7a35}
.ft-chip--off{background:#f2f2f5;color:#6e6e73}
.ft-stage{padding:16px 16px 4px;border-top:1px solid #efeff2;background:#fbfbfd}
.ft-stage-inner{max-width:520px}
.ft.is-off .ft-stage-inner{opacity:.55;filter:grayscale(.35)}
.ft-empty{margin:0 0 12px;color:#86868b;font-size:12.5px}
.screen-reader-text{position:absolute!important;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
</style>
<?php echo $extra_head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from whitelisted values by the caller. ?>
</head>
<body class="<?php echo esc_attr( $body_class ); ?>">
<div class="ft-list">
<?php foreach ( $cards as $c ) : ?>
    <section class="ft<?php echo $c['active'] ? '' : ' is-off'; ?>">
        <div class="ft-head">
            <div>
                <h3 class="ft-title"><?php echo esc_html( $c['title'] ); ?></h3>
                <?php if ( '' !== $c['subtitle'] ) : ?><p class="ft-sub"><?php echo esc_html( $c['subtitle'] ); ?></p><?php endif; ?>
            </div>
            <span class="ft-chip <?php echo $c['active'] ? 'ft-chip--on' : 'ft-chip--off'; ?>"><?php echo esc_html( $c['active'] ? __( 'On', 'codela-commerce-toolkit' ) : __( 'Off', 'codela-commerce-toolkit' ) ); ?></span>
        </div>
        <div class="ft-stage"><div class="ft-stage-inner">
            <?php if ( '' !== trim( $c['markup'] ) ) : ?>
                <?php echo $c['markup']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- module markup, escaped by the modules. ?>
            <?php else : ?>
                <p class="ft-empty"><?php esc_html_e( 'Nothing to show with the current settings.', 'codela-commerce-toolkit' ); ?></p>
            <?php endif; ?>
        </div></div>
    </section>
<?php endforeach; ?>
</div>
<?php echo $extra_body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by the caller. ?>
<script>
/* Let the admin size the iframe to this content (sandboxed: postMessage only). */
(function(){
  function send(){ parent.postMessage({ codelaPreviewHeight: Math.ceil(document.documentElement.scrollHeight) }, '*'); }
  window.addEventListener('load', send);
  if (window.ResizeObserver) new ResizeObserver(send).observe(document.body);
  send();
})();
</script>
</body>
</html>
<?php
        return (string) ob_get_clean();
    }
}

if ( ! function_exists( 'codela_module_preview_growth' ) ) {
    /** Conversion Tools: one feature card per widget, rendered by the widget's own code. */
    function codela_module_preview_growth(): string {
        $urgency   = codela_module_preview_instance( 'urgency-badge' );
        $threshold = 3;
        if ( $urgency && method_exists( $urgency, 'get_settings' ) ) {
            $us        = (array) $urgency->get_settings();
            $threshold = max( 1, min( 3, (int) ( $us['stock_threshold'] ?? 3 ) ) );
        }
        $product  = codela_module_preview_sample_product( $threshold );
        $live     = codela_module_preview_instance( 'live-visitor' );
        $delivery = codela_module_preview_instance( 'delivery-eta' );
        $trust    = codela_module_preview_instance( 'trust-badges' );

        $features = [
            [ 'slug' => 'live-visitor',  'markup' => ( $live && method_exists( $live, 'preview_markup' ) ) ? $live->preview_markup( 4 ) : '' ],
            [ 'slug' => 'delivery-eta',  'markup' => ( $delivery && method_exists( $delivery, 'render_markup' ) ) ? $delivery->render_markup() : '' ],
            [ 'slug' => 'urgency-badge', 'markup' => ( $urgency && $product && method_exists( $urgency, 'render_markup' ) ) ? $urgency->render_markup( $product ) : '' ],
            [ 'slug' => 'trust-badges',  'markup' => ( $trust && method_exists( $trust, 'render_markup' ) ) ? $trust->render_markup() : '' ],
        ];

        $base = CODELA_PLUGIN_URL . 'modules/growth/';
        $dir  = CODELA_PLUGIN_DIR . 'modules/growth/';
        $css  = [];
        foreach ( [ 'assets/conversion-tools.css', 'live-visitor/assets/frontend.css', 'urgency-badge/assets/frontend.css', 'delivery-eta/assets/frontend.css', 'trust-badges/assets/frontend.css' ] as $file ) {
            if ( file_exists( $dir . $file ) ) {
                $css[] = $base . $file . '?ver=' . filemtime( $dir . $file );
            }
        }

        // Theme fit: manual values from the shared design, neutral 8px otherwise.
        $tokens = 'body.cdl-ct{--cdl-ct-radius:8px;--cdl-ct-box-radius:8px}';
        if ( function_exists( 'codela_storefront_design' ) ) {
            $design = codela_storefront_design();
            if ( 'manual' === $design['fit'] ) {
                $corner = codela_storefront_corners()[ $design['corner'] ];
                $font   = codela_storefront_fonts()[ $design['font'] ];
                $tokens = 'body.cdl-ct{--cdl-ct-radius:' . $corner['radius'] . ';--cdl-ct-box-radius:' . $corner['box'] . ';'
                    . ( 'inherit' !== $font['family'] ? '--cdl-ct-font:' . $font['family'] . ';' : '' ) . '}';
            }
        }
        // Widgets carry storefront spacing; inside a card they sit flush.
        $head = '<style>' . $tokens . ' .ft-stage-inner>div{margin-top:0}</style>';

        $body = '';
        if ( $urgency && method_exists( $urgency, 'script_config' ) && file_exists( $dir . 'urgency-badge/assets/frontend.js' ) ) {
            $body .= '<script>window.CodelaUrgencyBadge=' . wp_json_encode( $urgency->script_config() ) . ';</script>';
            $body .= '<script src="' . esc_url( $base . 'urgency-badge/assets/frontend.js?ver=' . filemtime( $dir . 'urgency-badge/assets/frontend.js' ) ) . '"></script>';
        }

        return codela_module_preview_document( $features, $css, $head, $body, 'cdl-ct cdl-ct--calm' );
    }
}
