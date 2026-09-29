<?php
/** Real module output adapters. Sample data is never persisted or dispatched. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function codela_module_preview_feature_providers( array $providers ): array {
    foreach ( [ 'shipping', 'checkout', 'bank-transfer', 'finance', 'fraud', 'taksit', 'helpdesk', 'kvkk', 'cart-recovery', 'review-request' ] as $slug ) {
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
    $names = [ 'email' => __( 'Email', 'codela-commerce-toolkit' ), 'whatsapp' => 'WhatsApp', 'sms' => 'SMS' ];
    foreach ( $messages as $message ) {
        if ( '' === trim( (string) ( $message['message'] ?? '' ) ) ) { continue; }
        $channel = (string) $message['channel'];
        $label = $names[ $channel ] ?? $channel;
        if ( ! empty( $message['label'] ) ) { $label .= ' · ' . $message['label']; }
        $html .= '<details class="pv-message"' . ( ! empty( $message['enabled'] ) ? ' open' : '' ) . '><summary>'
            . esc_html( $label ) . ' <span>' . esc_html( ! empty( $message['enabled'] ) ? __( 'On', 'codela-commerce-toolkit' ) : __( 'Off', 'codela-commerce-toolkit' ) ) . '</span></summary>';
        if ( ! empty( $message['subject'] ) ) {
            $html .= '<strong class="pv-subject">' . esc_html( wp_strip_all_tags( $message['subject'] ) ) . '</strong>';
        }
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
    $body = '';
    $add = static function( string $child, callable $render ) use ( &$features, &$head ): void {
        $module = codela_module_preview_instance( $child );
        $markup = $module ? codela_module_preview_capture_feature( static function() use ( $module, $render ) { echo $render( $module ); }, $head ) : '';
        $features[] = [ 'slug' => $child, 'markup' => $markup ];
    };
    $css = static function( string $path ) use ( &$styles ): void {
        if ( file_exists( CODELA_PLUGIN_DIR . $path ) ) {
            $styles[] = CODELA_PLUGIN_URL . $path . '?ver=' . filemtime( CODELA_PLUGIN_DIR . $path );
        }
    };
    $script = static function( string $path ) use ( &$body ): void {
        if ( file_exists( CODELA_PLUGIN_DIR . $path ) ) {
            $body .= '<script src="' . esc_url( CODELA_PLUGIN_URL . $path . '?ver=' . filemtime( CODELA_PLUGIN_DIR . $path ) ) . '"></script>';
        }
    };
    $order = codela_module_preview_sample_order();
    $product = codela_module_preview_sample_product();

    switch ( $slug ) {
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
            $add( 'stock-alert', static fn( $module ) => codela_module_preview_messages( $module->preview_messages( $product ) ) );
            $add( 'delay-monitor', static fn( $module ) => codela_module_preview_messages( $module->preview_messages( $order ) ) );
            break;
        case 'checkout':
            $gift = codela_module_preview_instance( 'gift-wrap' );
            if ( $gift ) {
                $head .= '<style>' . $gift->preview_styles() . '</style>';
                $body .= '<script>' . $gift->checkout_script() . '</script>';
            }
            $add( 'gift-wrap', static fn( $module ) => $module->render_markup( true ) );
            break;
        case 'finance':
            if ( ! $product ) { break; }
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
    return codela_module_preview_document( $features, $styles, $head, $body );
}
