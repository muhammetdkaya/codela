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

if ( ! function_exists( 'codela_module_preview_growth' ) ) {
    /**
     * Conversion Tools: a sample product summary with every widget rendered by
     * its own module code, placed on the anchors chosen in the settings.
     */
    function codela_module_preview_growth(): string {
        $ct        = function_exists( 'codela_conversion_tools_settings' ) ? codela_conversion_tools_settings() : [ 'placement' => [] ];
        $placement = (array) ( $ct['placement'] ?? [] );
        $defaults  = [ 'live-visitor' => 'beforecart', 'urgency-badge' => 'beforecart', 'delivery-eta' => 'aftercart', 'trust-badges' => 'aftercart' ];

        $urgency   = codela_module_preview_instance( 'urgency-badge' );
        $threshold = 3;
        if ( $urgency && method_exists( $urgency, 'get_settings' ) ) {
            $us        = (array) $urgency->get_settings();
            $threshold = max( 1, min( 3, (int) ( $us['stock_threshold'] ?? 3 ) ) );
        }
        $product = codela_module_preview_sample_product( $threshold );

        $markup = [];
        $live   = codela_module_preview_instance( 'live-visitor' );
        $markup['live-visitor']  = ( $live && method_exists( $live, 'preview_markup' ) ) ? $live->preview_markup( 4 ) : '';
        $markup['urgency-badge'] = ( $urgency && $product && method_exists( $urgency, 'render_markup' ) ) ? $urgency->render_markup( $product ) : '';
        $delivery = codela_module_preview_instance( 'delivery-eta' );
        $markup['delivery-eta']  = ( $delivery && method_exists( $delivery, 'render_markup' ) ) ? $delivery->render_markup() : '';
        $trust    = codela_module_preview_instance( 'trust-badges' );
        $markup['trust-badges']  = ( $trust && method_exists( $trust, 'render_markup' ) ) ? $trust->render_markup() : '';

        $anchors = [ 'afterprice' => '', 'afterexcerpt' => '', 'beforecart' => '', 'aftercart' => '', 'aftermeta' => '' ];
        foreach ( [ 'live-visitor', 'urgency-badge', 'delivery-eta', 'trust-badges' ] as $w ) {
            $anchor = (string) ( $placement[ $w ] ?? $defaults[ $w ] );
            $anchor = isset( $anchors[ $anchor ] ) ? $anchor : $defaults[ $w ];
            $anchors[ $anchor ] .= $markup[ $w ];
        }
        // Same behaviour as the storefront script: a live counter placed right
        // next to the urgency badges joins their row.
        foreach ( $anchors as $key => $html ) {
            if ( '' !== $markup['live-visitor'] && '' !== $markup['urgency-badge']
                && false !== strpos( $html, $markup['live-visitor'] . $markup['urgency-badge'] ) ) {
                $open   = '<div id="codela-urgency-badge" class="cdl-ub cdl-ct-w">';
                $joined = str_replace( $open, $open . $markup['live-visitor'], $markup['urgency-badge'] );
                $anchors[ $key ] = str_replace( $markup['live-visitor'] . $markup['urgency-badge'], $joined, $html );
            }
        }

        $base  = CODELA_PLUGIN_URL . 'modules/growth/';
        $dir   = CODELA_PLUGIN_DIR . 'modules/growth/';
        $css   = [ 'assets/conversion-tools.css', 'live-visitor/assets/frontend.css', 'urgency-badge/assets/frontend.css', 'delivery-eta/assets/frontend.css', 'trust-badges/assets/frontend.css' ];
        $links = '';
        foreach ( $css as $file ) {
            if ( file_exists( $dir . $file ) ) {
                $links .= '<link rel="stylesheet" href="' . esc_url( $base . $file . '?ver=' . filemtime( $dir . $file ) ) . '">' . "\n";
            }
        }

        // Theme fit: manual values from the shared design; automatic mode uses
        // the neutral sample button below as the "theme" button.
        $tokens = '';
        if ( function_exists( 'codela_storefront_design' ) ) {
            $design = codela_storefront_design();
            if ( 'manual' === $design['fit'] ) {
                $corner = codela_storefront_corners()[ $design['corner'] ];
                $font   = codela_storefront_fonts()[ $design['font'] ];
                $tokens = 'body.cdl-ct{--cdl-ct-radius:' . $corner['radius'] . ';--cdl-ct-box-radius:' . $corner['box'] . ';'
                    . ( 'inherit' !== $font['family'] ? '--cdl-ct-font:' . $font['family'] . ';' : '' ) . '}';
            } else {
                $tokens = 'body.cdl-ct{--cdl-ct-radius:8px;--cdl-ct-box-radius:8px}';
            }
        }

        $scripts = '';
        if ( $urgency && method_exists( $urgency, 'script_config' ) && file_exists( $dir . 'urgency-badge/assets/frontend.js' ) ) {
            $scripts .= '<script>window.CodelaUrgencyBadge=' . wp_json_encode( $urgency->script_config() ) . ';</script>';
            $scripts .= '<script src="' . esc_url( $base . 'urgency-badge/assets/frontend.js?ver=' . filemtime( $dir . 'urgency-badge/assets/frontend.js' ) ) . '"></script>';
        }

        $price = $product ? wc_format_sale_price( wc_price( 1299 ), wc_price( 999 ) ) : '';
        $empty = '' === implode( '', $markup );

        ob_start();
        ?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php echo esc_attr( get_option( 'blog_charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<?php echo $links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
<style>
*{box-sizing:border-box}
html,body{margin:0;background:#fff}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;color:#1d1d1f;font-size:15px;line-height:1.5;-webkit-font-smoothing:antialiased}
.pv{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.05fr);gap:36px;max-width:980px;margin:0 auto;padding:32px 28px 40px}
.pv-media{aspect-ratio:1/1;border-radius:4px;background:linear-gradient(145deg,#efece6,#e2ddd3);display:flex;align-items:center;justify-content:center}
.pv-media svg{width:34%;height:auto;opacity:.35}
.pv-title{margin:0 0 6px;font-size:28px;font-weight:600;letter-spacing:-.01em;line-height:1.2}
.pv-price{margin:0 0 14px;font-size:20px;color:#1d1d1f}
.pv-price del{color:#86868b;margin-right:6px;font-size:17px}
.pv-price ins{text-decoration:none}
.pv-excerpt{margin:0 0 18px;color:#6e6e73}
.pv-cart{display:flex;gap:10px;margin:0 0 20px}
.pv-qty{width:64px;height:46px;border:1px solid #d2d2d7;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#1d1d1f}
.pv-btn{height:46px;padding:0 26px;border:0;border-radius:8px;background:#1d1d1f;color:#fff;font:inherit;font-weight:600}
.pv-meta{margin:6px 0 0;padding-top:14px;border-top:1px solid #e3e3e8;color:#6e6e73;font-size:13px}
.pv-empty{padding:40px;text-align:center;color:#6e6e73}
.screen-reader-text{position:absolute!important;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
@media (max-width:700px){.pv{grid-template-columns:1fr;gap:20px;padding:16px 16px 28px}.pv-title{font-size:23px}}
<?php echo $tokens; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- generated from whitelisted values. ?>
</style>
</head>
<body class="cdl-ct cdl-ct--calm single-product">
<?php if ( $empty ) : ?>
<div class="pv-empty"><?php esc_html_e( 'No widget is producing output with the current settings.', 'codela-commerce-toolkit' ); ?></div>
<?php else : ?>
<div class="pv">
    <div class="pv-media" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="#1d1d1f" stroke-width="1.2"><path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23z"/></svg></div>
    <div class="pv-summary">
        <h1 class="pv-title"><?php echo esc_html( $product ? $product->get_name() : '' ); ?></h1>
        <p class="pv-price"><?php echo wp_kses_post( $price ); ?></p>
        <?php echo $anchors['afterprice']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- module markup, escaped by the modules. ?>
        <p class="pv-excerpt"><?php esc_html_e( '100% linen, relaxed fit summer shirt.', 'codela-commerce-toolkit' ); ?></p>
        <?php echo $anchors['afterexcerpt']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- module markup. ?>
        <?php echo $anchors['beforecart']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- module markup. ?>
        <div class="pv-cart"><span class="pv-qty">1</span><button type="button" class="pv-btn single_add_to_cart_button"><?php esc_html_e( 'Add to cart', 'codela-commerce-toolkit' ); ?></button></div>
        <?php echo $anchors['aftercart']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- module markup. ?>
        <p class="pv-meta"><?php esc_html_e( 'Category: Shirts', 'codela-commerce-toolkit' ); ?></p>
        <?php echo $anchors['aftermeta']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- module markup. ?>
    </div>
</div>
<?php endif; ?>
<?php echo $scripts; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
</body>
</html>
<?php
        return (string) ob_get_clean();
    }
}
