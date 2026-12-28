<?php
/** Real module output adapters. Sample data is never persisted or dispatched. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function codela_module_preview_feature_providers( array $providers ): array {
    foreach ( [ 'store-appearance', 'marketplace-sync', 'webhooks', 'shipping', 'checkout', 'bank-transfer', 'finance', 'fraud', 'taksit', 'helpdesk', 'kvkk', 'cart-recovery', 'review-request', 'marketplaces', 'measurement', 'product-import' ] as $slug ) {
        $providers[ $slug ] = static fn() => codela_module_preview_features( $slug );
    }
    return $providers;
}
add_filter( 'codela_module_preview_providers', 'codela_module_preview_feature_providers' );

/** Capture the actual component and its own inline CSS (not storefront action scripts). */
function codela_module_preview_capture_feature( callable $render, string &$head ): string {
    $result = codela_capture_output_with_assets( $render );
    foreach ( $result['assets'] as $asset ) {
        if ( 'style' === ( $asset['type'] ?? '' ) ) {
            $head .= '<style>' . $asset['content'] . '</style>';
        }
    }
    return $result['html'];
}

/** A neutral container for real template output; this is not a simulated mail client. */
function codela_module_preview_messages( array $messages ): string {
    $html = '';
    $first = true;
    $names = [ 'email' => __( 'Email', 'codela-commerce-toolkit' ), 'whatsapp' => 'WhatsApp', 'sms' => 'SMS' ];
    foreach ( $messages as $message ) {
        if ( '' === trim( (string) ( $message['message'] ?? '' ) ) ) { continue; }
        $channel = (string) $message['channel'];
        $label = $names[ $channel ] ?? $channel;
        if ( ! empty( $message['label'] ) ) { $label .= ' · ' . $message['label']; }
        $html .= '<details class="pv-message"' . ( $first || ! empty( $message['enabled'] ) ? ' open' : '' ) . '><summary>'
            . esc_html( $label ) . ' <span>' . esc_html( ! empty( $message['enabled'] ) ? __( 'On', 'codela-commerce-toolkit' ) : __( 'Off', 'codela-commerce-toolkit' ) ) . '</span></summary>';
        if ( ! empty( $message['subject'] ) ) {
            $html .= '<strong class="pv-subject">' . esc_html( wp_strip_all_tags( $message['subject'] ) ) . '</strong>';
        }
        $first = false;
        $html .= '<div class="pv-message-body">' . ( 'email' === $channel
            ? wp_kses_post( wpautop( $message['message'] ) )
            : codela_module_preview_chat_text( $message['message'], 'whatsapp' === $channel ) ) . '</div></details>';
    }
    return $html;
}

function codela_module_preview_features( string $slug ): string {
    $features = [];
    $styles = [];
    $head = '<style>.pv-message{border-bottom:1px solid #e3e3e8;padding:10px 0}.pv-message:last-child{border:0}.pv-message summary{cursor:pointer;font-size:12px;font-weight:600}.pv-message summary span{float:right;color:#6e6e73;font-weight:400}.pv-message-body{font-size:13px;line-height:1.6;overflow-wrap:anywhere;padding:8px 0}.pv-message-body p{margin:0 0 8px}.pv-subject{display:block;margin-top:10px;font-size:13px}.ft-stage-inner{max-width:none}.ft-stage{padding-bottom:12px}</style>';
    $flow_css = '<style>.pv-flow{display:flex;align-items:center;gap:26px;flex-wrap:wrap}.pv-node{position:relative;display:flex;flex-direction:column;gap:2px;min-width:120px;padding:9px 12px;border:1px solid #d2d2d7;border-radius:10px;background:#fff}.pv-node small{color:#86868b;font-size:10.5px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}.pv-node strong{font-size:13px}.pv-node--trigger{border-color:#1d1d1f}.pv-node--trigger::after{content:"";position:absolute;right:-27px;top:50%;width:26px;border-top:1.5px solid #c7c7cc}.pv-branch{display:flex;flex-direction:column;gap:8px;padding-left:14px;border-left:1.5px solid #c7c7cc}.pv-flow-note{margin:10px 0 0;color:#6e6e73;font-size:12px}@media(max-width:420px){.pv-flow{flex-direction:column;align-items:stretch}.pv-node--trigger::after{display:none}}</style>';
    $body = '';
    $body_class = '';
    $add = static function( string $child, callable $render ) use ( &$features, &$head ): void {
        $module = codela_module_preview_instance( $child );
        $markup = $module ? codela_module_preview_capture_feature( static function() use ( $module, $render ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Module preview renderers return escaped WooCommerce markup and in-memory sample data.
            echo $render( $module );
        }, $head ) : '';
        $features[] = [ 'slug' => $child, 'markup' => $markup ];
    };
    $css = static function( string $path ) use ( &$styles ): void {
        if ( file_exists( CODELA_PLUGIN_DIR . $path ) ) {
            $styles[] = CODELA_PLUGIN_URL . $path . '?ver=' . filemtime( CODELA_PLUGIN_DIR . $path );
        }
    };
    $script = static function( string $path ) use ( &$body ): void {
        if ( file_exists( CODELA_PLUGIN_DIR . $path ) ) {
            $body .= '<script src="' . esc_url( CODELA_PLUGIN_URL . $path . '?ver=' . filemtime( CODELA_PLUGIN_DIR . $path ) ) . '"></script>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Standalone sandboxed iframe document, not a WordPress page enqueue.
        }
    };
    $order = codela_module_preview_sample_order();
    $product = codela_module_preview_sample_product();
    // WooCommerce template helpers (quantity input, price) read the global product.
    $previous_product   = $GLOBALS['product'] ?? null;
    $GLOBALS['product'] = $product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce template helpers require this established global.

    switch ( $slug ) {
        case 'store-appearance':
            // The real swipe gallery (WooCommerce gallery markup enhanced by the
            // storefront script) and the phone sticky cart bar, with sample images.
            $body_class = 'codela-my-account-layout codela-account-dashboard-home woocommerce-account woocommerce-page codela-product-layout codela-product-layout--classic codela-product-gallery--swipe single-product';
            $css( 'assets/css/codela-storefront.css' );
            $css( 'assets/css/codela-my-account.css' );
            $css( 'assets/css/codela-product.css' );
            $tones  = [ [ '#efece6', '#e2ddd3' ], [ '#e6ebef', '#d5dde4' ], [ '#e9efe6', '#d9e2d3' ] ];
            $slides = '';
            foreach ( $tones as $i => $t ) {
                $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 600"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $t[0] . '"/><stop offset="1" stop-color="' . $t[1] . '"/></linearGradient></defs><rect width="600" height="600" fill="url(#g)"/><path d="M228 190l52-22a20 20 0 0 0 40 0l52 22 30 58-44 20v140H242V268l-44-20z" fill="none" stroke="#1d1d1f" stroke-opacity=".35" stroke-width="8" stroke-linejoin="round"/></svg>';
                $src = 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- inline sample image.
                $slides .= '<div data-thumb="' . esc_attr( $src ) . '" class="woocommerce-product-gallery__image"><a href="' . esc_attr( $src ) . '"><img src="' . esc_attr( $src ) . '" alt="" width="600" height="600"></a></div>';
            }
            $product_name = $product ? $product->get_name() : '';
            // My Account comes first: it is the main surface of this module.
            $markup = '';
            if ( $order && class_exists( 'Codela\Includes\MyAccountLayout' ) ) {
                $customer = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
                $markup  .= '<p class="pv-caption">' . esc_html__( 'My Account', 'codela-commerce-toolkit' ) . '</p>';
                $markup  .= '<div class="pv-account">' . \Codela\Includes\MyAccountLayout::preview_markup( $order, $customer, (string) $order->get_billing_email() ) . '</div>';
                // The account fills the phone screen on the storefront (min-height:100vh);
                // inside the preview that would grow with the frame, so it sits in a phone-sized panel.
                $head    .= '<style>' . \Codela\Includes\MyAccountLayout::accent_css() . '.pv-account{max-width:390px;border:1px solid #e3e3e8;border-radius:18px;overflow:hidden;background:#fff}.pv-account .woocommerce{min-height:0!important}</style>';
            }
            $markup .= '<p class="pv-caption">' . esc_html__( 'Swipe gallery', 'codela-commerce-toolkit' ) . '</p>';
            $markup .= '<div class="product" id="product-0"><div class="woocommerce-product-gallery woocommerce-product-gallery--with-images images"><div class="woocommerce-product-gallery__wrapper">' . $slides . '</div></div><div class="summary entry-summary"></div></div>';
            $markup .= '<p class="pv-caption">' . esc_html__( 'Sticky cart bar on phones', 'codela-commerce-toolkit' ) . '</p>';
            $markup .= '<div class="codela-sticky-cart is-visible pv-static"><div class="codela-sticky-cart__info"><span class="codela-sticky-cart__title">' . esc_html( $product_name ) . '</span><span class="codela-sticky-cart__price">' . wp_kses_post( wc_price( 999 ) ) . '</span></div><button type="button" class="codela-sticky-cart__button">' . esc_html__( 'Add to cart', 'codela-commerce-toolkit' ) . '</button></div>';
            $features[] = [ 'slug' => 'store-appearance', 'markup' => $markup ];
            $head .= '<style>.pv-caption{margin:0 0 8px;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#6e6e73}.pv-caption:not(:first-child){margin-top:18px}.ft-stage .product{margin:0}.ft-stage .woocommerce-product-gallery{max-width:360px}.woocommerce-product-gallery__image img{display:block;width:100%;height:auto}.codela-sticky-cart.pv-static{position:static!important;inset:auto!important;transform:none!important;visibility:visible!important;opacity:1!important;display:flex!important;max-width:420px;border:1px solid #e3e3e8!important;border-radius:12px;box-shadow:none!important}</style>';
            if ( class_exists( '\Codela\Includes\ProductLayout' ) ) {
                $body .= '<script>window.codelaProductGallery=' . wp_json_encode( \Codela\Includes\ProductLayout::gallery_script_config( 'swipe' ) ) . ';</script>';
            }
            $script( 'assets/js/codela-product-gallery.js' );
            break;
        case 'marketplace-sync':
            $add( 'marketplace-sync', static fn( $module ) => $module->preview_markup() );
            $head .= '<style>.pv-feed{margin:0 0 10px;padding:10px 12px;border-radius:8px;background:#1d1d1f;color:#e5e5ea;font:12px/1.55 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;overflow-x:auto}.pv-csv{overflow-x:auto;border:1px solid #e3e3e8;border-radius:8px;background:#fff}.pv-csv table{width:100%;border-collapse:collapse;font-size:12.5px}.pv-csv th,.pv-csv td{padding:7px 10px;border-bottom:1px solid #efeff2;text-align:left;white-space:nowrap}.pv-csv th{background:#f5f5f7;color:#6e6e73;font-weight:600}.pv-csv tr:last-child td{border-bottom:0}</style>';
            break;
        case 'marketplaces':
        case 'measurement':
        case 'product-import':
            $add( $slug, static fn() => \Codela\Includes\StoreAppConnections::picture( $slug ) );
            $head .= $flow_css;
            break;
        case 'webhooks':
            // The built-in flow for a new order, drawn from Flowboard's own event
            // catalogue and native action matrix.
            codela_module_preview_instance( 'webhooks' ); // loads the module files without init().
            $runtime_file = CODELA_PLUGIN_DIR . 'modules/webhooks/includes/class-canvas-runtime.php';
            if ( ! class_exists( 'Codela\Modules\Webhooks\CanvasRuntime' ) && file_exists( $runtime_file ) ) {
                require_once $runtime_file;
            }
            $events = [];
            if ( class_exists( '\Codela\Modules\Webhooks\Module' ) ) {
                foreach ( \Codela\Modules\Webhooks\Module::get_registered_events() as $group ) {
                    foreach ( (array) ( $group['events'] ?? [] ) as $ev ) {
                        $events[ (string) $ev['key'] ] = $ev;
                    }
                }
            }
            $actions = class_exists( '\Codela\Modules\Webhooks\CanvasRuntime' ) ? (array) ( \Codela\Modules\Webhooks\CanvasRuntime::get_native_internal_action_matrix()['order.created'] ?? [] ) : [];
            $names   = [ 'email' => __( 'Email', 'codela-commerce-toolkit' ), 'whatsapp' => 'WhatsApp', 'sms' => 'SMS' ];
            $flow = '';
            if ( isset( $events['order.created'] ) && $actions ) {
                $flow  = '<div class="pv-flow"><div class="pv-node pv-node--trigger"><small>' . esc_html__( 'Trigger', 'codela-commerce-toolkit' ) . '</small><strong>' . esc_html( (string) $events['order.created']['label'] ) . '</strong></div>';
                $flow .= '<div class="pv-branch">';
                foreach ( $actions as $a ) {
                    $ch    = (string) ( $a['channel'] ?? '' );
                    $flow .= '<div class="pv-node"><small>' . esc_html__( 'Action', 'codela-commerce-toolkit' ) . '</small><strong>' . esc_html( $names[ $ch ] ?? $ch ) . '</strong></div>';
                }
                $flow .= '</div></div><p class="pv-flow-note">' . esc_html( (string) ( $events['order.created']['description'] ?? '' ) ) . '</p>';
            }
            $features[] = [ 'slug' => 'webhooks', 'markup' => $flow ];
            $head .= $flow_css;
            break;
        case 'shipping':
            if ( ! $order || ! $product ) { break; }
            // Valid WooCommerce status with sample carrier metadata; never set an existing ID.
            $order->set_status( 'completed' );
            $tracking = codela_module_preview_instance( 'cargo-tracking' );
            $carriers = $tracking ? $tracking::carriers() : [];
            $order->update_meta_data( '_codela_cargo_carrier', (string) ( array_key_first( $carriers ) ?? '' ) );
            $order->update_meta_data( '_codela_cargo_tracking_no', 'DEMO-1042' );
            $order->update_meta_data( '_codela_cargo_date', time() );
            $add( 'cargo-tracking', static function( $module ) use ( $order ) { $module->render_my_account_tracking( $order ); return ''; } );
            $add( 'cargo-label', static fn() => \Codela\Includes\StoreAppConnections::picture( 'cargo-label' ) );
            $add( 'store-pickup', static fn() => \Codela\Modules\StorePickup\Pickup::picture() );
            $head .= $flow_css;
            $add( 'stock-alert', static fn( $module ) => codela_module_preview_messages( $module->preview_messages( $product ) ) );
            $add( 'delay-monitor', static fn( $module ) => codela_module_preview_messages( $module->preview_messages( $order ) ) );
            break;
        case 'checkout':
            $add( 'checkout-pro', static fn( $module ) => $module->preview_markup() );
            $css( 'modules/checkout/checkout-pro/assets/checkout-pro.css' );
            $address = codela_module_preview_instance( 'address' );
            if ( $address ) {
                $head .= '<style>' . $address::preview_styles() . '</style>';
            }
            $add( 'card-payment', static fn() => \Codela\Includes\StoreAppConnections::picture( 'card-payment' ) );
            $head .= $flow_css;
            $add( 'address', static fn( $module ) => $module->preview_markup() );
            $gift = codela_module_preview_instance( 'gift-wrap' );
            if ( $gift ) {
                $head .= '<style>' . $gift->preview_styles() . '</style>';
                $body .= '<script>' . $gift->checkout_script() . '</script>';
            }
            $add( 'gift-wrap', static fn( $module ) => $module->render_markup( true ) );
            break;
        case 'finance':
            if ( ! $product || ! $order ) { break; }
            $add( 'invoice-pdf', static function( $module ) { $module->render_invoice_link_block( '#' ); return ''; } );
            $add( 'e-invoice', static fn() => \Codela\Includes\StoreAppConnections::picture( 'e-invoice' ) );
            $head .= $flow_css;
            $add( 'accounting-export', static fn( $module ) => $module->preview_markup( $order ) );
            $head .= '<style>.pv-csv{overflow-x:auto;border:1px solid #e3e3e8;border-radius:8px;background:#fff}.pv-csv table{border-collapse:collapse;font:12px/1.4 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;white-space:nowrap}.pv-csv th,.pv-csv td{padding:6px 10px;border-bottom:1px solid #efeff2;text-align:left}.pv-csv th{background:#f5f5f7;color:#6e6e73;font-weight:600}.pv-csv tr:last-child td{border-bottom:0}</style>';
            $add( 'profit', static fn() => codela_module_preview_bars( \Codela\Modules\Profit\Ledger::sample() ) );
            $add( 'quote-pdf', static fn( $module ) => $module->quote_button_markup( $product ) );
            break;
        case 'fraud':
            if ( ! $order ) { break; }
            $order->update_meta_data( '_codela_fraud_score', 0 );
            $add( 'fraud', static fn( $module ) => $module->preview_markup( $order ) );
            break;
        case 'taksit':
            if ( ! $product ) { break; }
            $add( 'taksit', static fn( $module ) => $module->preview_markup( $product ) );
            $css( 'modules/taksit/assets/frontend.css' );
            $script( 'modules/taksit/assets/frontend.js' );
            break;
        case 'helpdesk':
            if ( ! $order ) { break; }
            $add( 'helpdesk', static fn( $module ) => $module->preview_markup( $order ) );
            $css( 'modules/helpdesk/assets/helpdesk-frontend.css' );
            $script( 'modules/helpdesk/assets/helpdesk-frontend.js' );
            break;
        case 'bank-transfer':
            if ( ! $order ) { break; }
            $order->set_payment_method( 'bacs' );
            $order->set_status( 'on-hold' );
            $add( 'eft-notify', static fn( $module ) => $module->render_notification_form( $order, $module->get_settings() ) );
            $add( 'payment-reminder', static fn( $module ) => codela_module_preview_messages( $module->preview_messages( $order ) ) );
            codela_module_preview_capture_feature( static function() {
                \Codela\Includes\OrderPanel::render_preview_styles();
            }, $head );
            break;
        case 'kvkk':
            if ( ! $order ) { break; }
            $add( 'kvkk', static fn( $module ) => $module->preview_markup( $order ) );
            $css( 'modules/kvkk/assets/kvkk-blocks.css' );
            break;
        case 'review-request':
            if ( ! $order ) { break; }
            $module = codela_module_preview_instance( $slug );
            $settings = $module ? $module->get_settings() : [];
            $order->set_date_created( time() - max( 1, (int) ( $settings['delay_days'] ?? 7 ) ) * DAY_IN_SECONDS );
            $add( $slug, static fn( $module ) => codela_module_preview_messages( $module->preview_messages( $order ) ) );
            break;
        case 'cart-recovery':
            $add( $slug, static fn( $module ) => codela_module_preview_messages( $module->preview_messages() ) );
            break;
    }
    $GLOBALS['product'] = $previous_product; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restore the WooCommerce global after the in-memory preview.
    return codela_module_preview_document( $features, $styles, $head, $body, $body_class );
}

