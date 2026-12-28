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
            'notifications' => 'codela_module_preview_notifications',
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
/** Lines with a bar under each, as the panel's report pages show them. @param array $rows [ name, value, share of the first in percent ] */
function codela_module_preview_bars( array $rows ): string {
    $out = '';
    foreach ( $rows as [ $name, $value, $share ] ) {
        $out .= '<div style="padding:11px 0;border-top:1px solid #ececf0"><div style="display:flex;justify-content:space-between;gap:12px;font:14px/1.4 system-ui,sans-serif"><span>' . esc_html( $name ) . '</span><b>' . esc_html( $value ) . '</b></div><div style="height:6px;margin-top:7px;border-radius:9px;background:linear-gradient(#9a5410,#9a5410) 0/' . esc_attr( number_format( max( 1, (float) $share ), 1, '.', '' ) ) . '% 100% no-repeat #ececf0"></div></div>';
    }
    return '<div style="padding:0 16px;border:1px solid #e3e3e8;border-radius:14px;background:#fff">' . $out . '</div>';
}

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

        $feature = sanitize_key( wp_unslash( $_GET['feature'] ?? '' ) );
        if ( $feature && $feature !== $slug ) {
            $config = \Codela\Core\ModuleRegistry::instance()->get( $feature );
            if ( ! $config || ( $config['parent'] ?? '' ) !== $slug || ! empty( $config['settings_only'] ) ) {
                status_header( 404 );
                exit;
            }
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
     * the widget itself, without module settings or activation controls.
     * Single modules show only their output; feature order stays stable.
     *
     * @param array  $features [ [ 'slug', 'markup' ] ]
     * @param string[] $stylesheets Absolute URLs.
     * @param string $extra_head Extra <head> markup (tokens, config scripts).
     * @param string $extra_body Extra scripts before </body>.
     */
    function codela_module_preview_document( array $features, array $stylesheets, string $extra_head = '', string $extra_body = '', string $body_class = '' ): string {
        $requested_feature = sanitize_key( wp_unslash( $_GET['feature'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only feature selection in a sandboxed preview.
        if ( $requested_feature ) {
            $features = array_values( array_filter( $features, static fn( $feature ) => $feature['slug'] === $requested_feature ) );
        }
        $cards = [];
        foreach ( $features as $f ) {
            $slug   = (string) $f['slug'];
            $meta   = function_exists( 'codela_get_module_display_meta' ) ? codela_get_module_display_meta( $slug ) : [];
            $title  = function_exists( 'codela_clean_module_title' ) ? codela_clean_module_title( (string) ( $meta['title'] ?? $slug ) ) : (string) ( $meta['title'] ?? $slug );
            $active = function_exists( 'codela_is_module_active' ) && codela_is_module_active( $slug );
            $config = \Codela\Core\ModuleRegistry::instance()->get( $slug ) ?? [];
            $cards[] = [
                'slug'     => $slug,
                'title'    => $title,
                'subtitle' => (string) ( $meta['subtitle'] ?? '' ),
                'active'   => $active,
                'child'    => ! empty( $config['parent'] ) && empty( $config['settings_only'] ),
                'page'     => ! empty( $config['page'] ),
                'markup'   => (string) $f['markup'],
            ];
        }
        // Keep feature positions stable as switches change.
        $single = 1 === count( $cards );

        ob_start();
        ?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php echo esc_attr( get_option( 'blog_charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta http-equiv="Content-Security-Policy" content="connect-src 'none'; form-action 'none'; object-src 'none'; frame-src 'none'; base-uri 'none'">
<?php foreach ( $stylesheets as $href ) : ?>
<link rel="stylesheet" href="<?php echo esc_url( $href ); // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Standalone sandboxed iframe document. ?>">
<?php endforeach; ?>
<style>
*{box-sizing:border-box}
html,body{margin:0;background:transparent}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;color:#1d1d1f;font-size:14px;line-height:1.5;-webkit-font-smoothing:antialiased}
.ft-list{display:flex;flex-direction:column;gap:12px;padding:0}
.ft{background:#fff;overflow:hidden}
.ft-stage{padding:16px;background:#fff}
.ft-stage-inner{max-width:100%}
.ft-empty{margin:0 0 12px;color:#86868b;font-size:12.5px}
.screen-reader-text{position:absolute!important;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
</style>
<?php echo $extra_head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from whitelisted values by the caller. ?>
</head>
<body class="<?php echo esc_attr( $body_class ); ?>">
<div class="ft-list<?php echo $single ? ' ft-list--single' : ''; ?>">
<?php foreach ( $cards as $c ) : ?>
    <section class="ft<?php echo $c['active'] ? '' : ' is-off'; ?>" data-slug="<?php echo esc_attr( $c['slug'] ); ?>">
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
/* Let the admin size the iframe to this content (sandboxed: postMessage only).
   Measure the body, not the root: the root's scrollHeight never drops below
   the frame height, so one tall moment (images loading) would stick forever. */
(function(){
  // Focus may sit inside this frame after a click: let Escape still close the dialog.
  document.addEventListener('keydown', function(e){ if (e.key === 'Escape') parent.postMessage({ codelaPreviewEscape: true }, '*'); });
  parent.postMessage({ codelaPreviewReady: true }, '*');
  // Forms remain visible as the actual feature, but no submission/navigation is possible.
  document.addEventListener('submit', function(e){ e.preventDefault(); e.stopImmediatePropagation(); }, true);
  document.addEventListener('click', function(e){
    var link = e.target.closest('a');
    if (link) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);
  document.querySelectorAll('input[type="file"],input[type="submit"],button[type="submit"],form button:not([type]),input[name="codela_fraud_status"]').forEach(function(el){ el.disabled = true; });
  function send(){ parent.postMessage({ codelaPreviewHeight: Math.ceil(document.body.getBoundingClientRect().height) }, '*'); }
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
            [ 'slug' => 'free-shipping-bar', 'markup' => ( ( $fsb = codela_module_preview_instance( 'free-shipping-bar' ) ) && method_exists( $fsb, 'render_markup' ) ) ? $fsb->render_markup( 350.0, 500.0, 'preview' ) : '' ],
            [ 'slug' => 'back-in-stock', 'markup' => ( ( $back = codela_module_preview_instance( 'back-in-stock' ) ) && method_exists( $back, 'preview_markup' ) ) ? $back->preview_markup() : '' ],
            [ 'slug' => 'visitor-count', 'markup' => codela_module_preview_bars( \Codela\Modules\VisitorCount\Steps::sample() ) ],
            [ 'slug' => 'basket-rules', 'markup' => ( ( $rules = codela_module_preview_instance( 'basket-rules' ) ) && method_exists( $rules, 'preview_markup' ) ) ? $rules->preview_markup() : '' ],
            [ 'slug' => 'whatsapp-button', 'markup' => ( ( $wab = codela_module_preview_instance( 'whatsapp-button' ) ) && method_exists( $wab, 'preview_markup' ) ) ? $wab->preview_markup() : '' ],
        ];

        $base = CODELA_PLUGIN_URL . 'modules/growth/';
        $dir  = CODELA_PLUGIN_DIR . 'modules/growth/';
        $css  = [];
        foreach ( [ 'assets/conversion-tools.css', 'live-visitor/assets/frontend.css', 'urgency-badge/assets/frontend.css', 'delivery-eta/assets/frontend.css', 'trust-badges/assets/frontend.css', 'free-shipping-bar/assets/frontend.css', 'back-in-stock/assets/waiting.css', 'whatsapp-button/assets/frontend.css' ] as $file ) {
            if ( file_exists( $dir . $file ) ) {
                $css[] = $base . $file . '?ver=' . filemtime( $dir . $file );
            }
        }

        // Theme fit: the saved design (manual or detected), neutral 8px until detected.
        $tokens = 'body.cdl-ct{--cdl-ct-radius:8px;--cdl-ct-box-radius:8px}';
        $saved  = function_exists( 'codela_storefront_design_tokens' ) ? codela_storefront_design_tokens() : null;
        if ( $saved ) {
            $tokens = 'body.cdl-ct{--cdl-ct-radius:' . $saved[0] . ';--cdl-ct-box-radius:' . $saved[1] . ';'
                . ( null !== $saved[2] ? '--cdl-ct-font:' . $saved[2] . ';' : '' ) . '}';
        }
        // Widgets carry storefront spacing; inside a card they sit flush.
        $head = '<style>' . $tokens . ' .ft-stage-inner>div{margin-top:0}</style>';

        $body = '';
        if ( $urgency && method_exists( $urgency, 'script_config' ) && file_exists( $dir . 'urgency-badge/assets/frontend.js' ) ) {
            $body .= '<script>window.CodelaUrgencyBadge=' . wp_json_encode( $urgency->script_config() ) . ';</script>';
            $body .= '<script src="' . esc_url( $base . 'urgency-badge/assets/frontend.js?ver=' . filemtime( $dir . 'urgency-badge/assets/frontend.js' ) ) . '"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Standalone sandboxed iframe document.
        }

        return codela_module_preview_document( $features, $css, $head, $body, 'cdl-ct cdl-ct--calm' );
    }
}

if ( ! function_exists( 'codela_module_preview_sample_order' ) ) {
    /** In-memory sample order (never saved): one item, Turkish-style names via translation. */
    function codela_module_preview_sample_order() {
        if ( ! class_exists( 'WC_Order' ) || ! class_exists( 'WC_Order_Item_Product' ) ) {
            return null;
        }
        $order = new class extends WC_Order {
            public function get_order_number() { return '1042'; }
        };
        $order->set_currency( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'TRY' );
        $order->set_billing_first_name( __( 'Jane', 'codela-commerce-toolkit' ) );
        $order->set_billing_last_name( __( 'Doe', 'codela-commerce-toolkit' ) );
        $order->set_billing_email( 'customer@example.com' );
        $order->set_billing_phone( '+90 555 000 00 00' );
        $order->set_payment_method_title( __( 'Cash on delivery', 'codela-commerce-toolkit' ) );
        $order->set_status( 'processing' );
        $order->set_date_created( time() );
        $item = new WC_Order_Item_Product();
        $item->set_name( __( 'Linen shirt', 'codela-commerce-toolkit' ) );
        $item->set_quantity( 1 );
        $item->set_subtotal( '999' );
        $item->set_total( '999' );
        $order->add_item( $item );
        $order->set_total( '999' );
        return $order;
    }
}

if ( ! function_exists( 'codela_module_preview_chat_text' ) ) {
    /** Escape a message and apply WhatsApp-style *bold* / _italic_ and line breaks. */
    function codela_module_preview_chat_text( string $text, bool $whatsapp ): string {
        $html = esc_html( $text );
        if ( $whatsapp ) {
            $html = (string) preg_replace( '/\*(\S(?:[^*\n]*\S)?)\*/u', '<strong>$1</strong>', $html );
            $html = (string) preg_replace( '/(?<![\w])_(\S(?:[^_\n]*\S)?)_(?![\w])/u', '<em>$1</em>', $html );
        }
        return nl2br( $html );
    }
}

if ( ! function_exists( 'codela_module_preview_notifications' ) ) {
    /**
     * Notification Center: one card per channel with the messages it would send
     * for a sample order, built by the channel's own template parser from the
     * templates and enabled events in the settings.
     */
    function codela_module_preview_notifications(): string {
        $order    = codela_module_preview_sample_order();
        $settings = class_exists( '\Codela\Modules\Notifications\Module' ) ? \Codela\Modules\Notifications\Module::get_order_notification_settings() : [];
        if ( ! $settings ) {
            $parent = codela_module_preview_instance( 'notifications' );
            if ( $parent && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
                $settings = \Codela\Modules\Notifications\Module::get_order_notification_settings();
            }
        }
        $events = class_exists( '\Codela\Modules\Notifications\Module' ) ? \Codela\Modules\Notifications\Module::get_order_notification_event_map() : [];
        $prefer = [ 'status_processing', 'status_shipped', 'status_completed', 'new_order' ];
        $time   = function_exists( 'wp_date' ) ? wp_date( 'H:i' ) : gmdate( 'H:i' );
        $site   = get_bloginfo( 'name' );

        $features = [];
        foreach ( [ 'whatsapp', 'sms' ] as $channel ) {
            $inst    = codela_module_preview_instance( $channel );
            $enabled = (array) ( $settings['enabled_events'][ $channel ] ?? [] );
            $picked  = array_values( array_slice( array_filter( $prefer, static fn( $e ) => in_array( $e, $enabled, true ) ), 0, 2 ) );
            if ( ! $picked ) {
                $picked = [ 'status_processing' ];
            }
            $bubbles = '';
            foreach ( $picked as $event ) {
                $tpl = (string) ( $settings['templates'][ $channel ][ $event ] ?? '' );
                if ( '' === trim( $tpl ) || ! $order || ! $inst || ! method_exists( $inst, 'render_template_preview' ) ) {
                    continue;
                }
                $text   = $inst->render_template_preview( $tpl, $order );
                $label  = (string) ( $events[ $event ]['label'] ?? $event );
                $to     = (string) ( $events[ $event ]['recipient'] ?? '' );
                $bubbles .= '<div class="nt-msg"><div class="nt-meta">' . esc_html( $label . ( '' !== $to ? ' · ' . $to : '' ) ) . '</div>'
                    . '<div class="nt-bubble nt-bubble--' . esc_attr( $channel ) . '">' . codela_module_preview_chat_text( $text, 'whatsapp' === $channel )
                    . '<span class="nt-time">' . esc_html( $time ) . '</span></div></div>';
            }
            $markup = '' === $bubbles ? '' : '<div class="nt-thread nt-thread--' . esc_attr( $channel ) . '">'
                . ( 'sms' === $channel ? '<div class="nt-sender">' . esc_html( $site ) . '</div>' : '' ) . $bubbles . '</div>';
            $features[] = [ 'slug' => $channel, 'markup' => $markup ];
        }

        $email  = codela_module_preview_instance( 'email' );
        $markup = '';
        if ( $email && $order && method_exists( $email, 'build_order_summary' ) ) {
            $summary = $email->build_order_summary( $order );
            $es      = method_exists( $email, 'get_settings' ) ? (array) $email->get_settings() : [];
            $to      = (string) ( $es['admin_email'] ?? get_option( 'admin_email' ) );
            $markup  = '<div class="nt-mail"><div class="nt-mail-head">'
                . '<div><span>' . esc_html__( 'To', 'codela-commerce-toolkit' ) . '</span>' . esc_html( $to ) . '</div>'
                . '<div><span>' . esc_html__( 'Subject', 'codela-commerce-toolkit' ) . '</span><strong>' . esc_html( (string) $summary['subject'] ) . '</strong></div>'
                . '</div><div class="nt-mail-body">' . nl2br( esc_html( implode( "\n", (array) $summary['lines'] ) ) ) . '</div></div>';
        }
        $features[] = [ 'slug' => 'email', 'markup' => $markup ];

        $head = '<style>
.nt-thread{padding:12px;border-radius:12px}
.nt-thread--whatsapp{background:#efeae2}
.nt-thread--sms{background:#fff;border:1px solid #efeff2}
.nt-sender{margin:0 0 8px;text-align:center;color:#6e6e73;font-size:11.5px;font-weight:600}
.nt-msg+.nt-msg{margin-top:10px}
.nt-meta{margin:0 0 4px;color:#6e6e73;font-size:11px;font-weight:600}
.nt-thread--whatsapp .nt-meta{color:#54656f}
.nt-bubble{position:relative;display:inline-block;max-width:88%;padding:7px 10px 18px;border-radius:10px;font-size:13.5px;line-height:1.45;word-wrap:break-word}
.nt-bubble--whatsapp{background:#fff;border-top-left-radius:2px;box-shadow:0 1px .5px rgba(11,20,26,.13);color:#111b21}
.nt-bubble--sms{background:#e9e9eb;border-radius:18px;padding:8px 12px 18px;color:#000}
.nt-time{position:absolute;right:9px;bottom:3px;color:#667781;font-size:10.5px}
.nt-mail{border:1px solid #e3e3e8;border-radius:10px;background:#fff;overflow:hidden}
.nt-mail-head{padding:10px 12px;border-bottom:1px solid #efeff2;font-size:12.5px}
.nt-mail-head>div+div{margin-top:3px}
.nt-mail-head span{display:inline-block;min-width:44px;color:#86868b}
.nt-mail-body{padding:12px;font-size:12.5px;line-height:1.6;color:#1d1d1f}
</style>';

        return codela_module_preview_document( $features, [], $head );
    }
}


require_once __DIR__ . '/module-preview-features.php';
