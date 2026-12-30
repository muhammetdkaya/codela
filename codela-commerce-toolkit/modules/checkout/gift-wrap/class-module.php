<?php
namespace Codela\Modules\GiftWrap;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'gift-wrap';

    public function init() {
        if ( class_exists( 'WooCommerce' ) ) {
            add_action( 'woocommerce_before_order_notes', [ $this, 'render_custom_checkout_box' ], 10 );
            add_action( 'woocommerce_checkout_update_order_review', [ $this, 'capture_checkout_state' ] );
            add_action( 'woocommerce_cart_calculate_fees', [ $this, 'maybe_add_fee' ] );
            add_action( 'woocommerce_checkout_update_order_meta', [ $this, 'save_to_order' ], 10, 2 );
            add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_checkout_assets' ] );

            add_action( 'woocommerce_init', [ $this, 'register_additional_checkout_fields' ], 20 );
            add_action( 'init', [ $this, 'register_additional_checkout_fields' ], 25 );
            if ( did_action( 'init' ) && ! doing_action( 'init' ) ) {
                $this->register_additional_checkout_fields();
            }
            add_action( 'woocommerce_store_api_checkout_update_order_meta', [ $this, 'blocks_save_and_apply_fee' ], 10, 2 );
            add_action( 'codela_canvas_action_checkout_gift_wrap_module_state', [ $this, 'handle_canvas_gift_wrap_module_state_action' ], 10, 5 );
            add_action( 'codela_canvas_action_checkout_gift_wrap_fee_amount', [ $this, 'handle_canvas_gift_wrap_fee_amount_action' ], 10, 5 );
            add_action( 'codela_canvas_action_checkout_gift_wrap_update', [ $this, 'handle_canvas_gift_wrap_update_action' ], 10, 5 );

            add_action( 'add_meta_boxes', [ $this, 'add_order_meta_box' ] );

            \Codela\Includes\OrderPanel::register_section(
                'gift',
                static fn() => __( 'Gift Wrap', 'codela-commerce-toolkit' ),
                '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>',
                50,
                [ $this, 'render_order_meta_box' ],
                false
            );
        }
    }

    protected function defaults(): array {
        return [
            'enabled'          => 1,
            'label'            => __( 'I want gift wrapping', 'codela-commerce-toolkit' ),
            'fee_enabled'      => 1,
            'fee_amount'       => 29.90,
            'fee_label'        => __( 'Gift Wrap', 'codela-commerce-toolkit' ),
            'note_enabled'     => 1,
            'note_label'       => __( 'Gift Note', 'codela-commerce-toolkit' ),
            'note_placeholder' => __( 'Write your note here...', 'codela-commerce-toolkit' ),
        ];
    }

    protected function panel_keys(): array {
        return [ 'fee_label', 'note_label', 'note_placeholder', 'label', 'fee_enabled', 'fee_amount', 'note_enabled' ];
    }

    /** That flag stops nothing here, so on means on. */
    public function paused(): bool {
        return false;
    }

    protected function clean( array $in ): array {
        return [
            // The form has no such field; the switch is the module's own.
            'enabled'          => array_key_exists( 'enabled', $in ) && empty( $in['enabled'] ) ? 0 : 1,
            'label'            => sanitize_text_field( $in['label'] ?? '' ),
            'fee_enabled'      => codela_checkbox_value( sanitize_text_field( $in['fee_enabled'] ?? '' ) ),
            'fee_amount'       => (float) str_replace( ',', '.', sanitize_text_field( (string) ( $in['fee_amount'] ?? '0' ) ) ),
            'fee_label'        => sanitize_text_field( $in['fee_label'] ?? '' ),
            'note_enabled'     => codela_checkbox_value( sanitize_text_field( $in['note_enabled'] ?? '' ) ),
            'note_label'       => sanitize_text_field( $in['note_label'] ?? '' ),
            'note_placeholder' => sanitize_text_field( $in['note_placeholder'] ?? '' ),
        ];
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-gift-wrap', [ 'updated' => '1' ] );
    }

    public function render_custom_checkout_box() {
        $wrap_val = '' !== sanitize_text_field( wp_unslash( $_POST['codela_gift_wrap'] ?? '' ) ) ? 1 : (WC()->session ? (WC()->session->get('codela_gift_wrap') === 'yes' ? 1 : 0) : 0); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before firing this hook.
        $note_val = isset( $_POST['codela_gift_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['codela_gift_note'] ) ) : (WC()->session ? WC()->session->get('codela_gift_note') : ''); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before firing this hook.

        echo $this->render_markup( (bool) $wrap_val, (string) $note_val ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared escaped renderer.
    }

    /** Shared checkout output, with no session reads or writes. */
    public function render_markup( bool $wrap_val = false, string $note_val = '' ): string {
        return codela_capture_output( function() use ( $wrap_val, $note_val ) {
        $s = $this->get_settings();
        $price_text = '';
        if ( ! empty( $s['fee_enabled'] ) && (float) $s['fee_amount'] > 0 ) {
            $price_text = '+' . wp_strip_all_tags( wc_price( $s['fee_amount'] ) );
        }

        // Same card anatomy as the checkout address summaries (icon cell with a
        // hairline, title + detail, action on the right) and the same switch as
        // the legal consents, so the page reads as one system.
        $gift_icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>';

        echo '<div id="codela-gift-wrap-wrapper" class="codela-gift-wrap' . ( $wrap_val ? ' is-on' : '' ) . '">';
        echo '<label class="codela-gift-wrap__row" for="codela_gift_wrap">';
        echo '<span class="codela-gift-wrap__icon">' . $gift_icon . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG markup.
        echo '<span class="codela-gift-wrap__body"><strong>' . wp_kses_post( $s['label'] ) . '</strong>';
        if ( '' !== $price_text ) {
            echo '<span>' . esc_html( $price_text ) . '</span>';
        }
        echo '</span>';
        echo '<input type="checkbox" class="codela-gift-wrap__switch" name="codela_gift_wrap" id="codela_gift_wrap" value="1" ' . checked( $wrap_val, 1, false ) . '>';
        echo '</label>';

        if ( ! empty( $s['note_enabled'] ) ) {
            $display = $wrap_val ? 'block' : 'none';
            echo '<div id="codela_gift_note_field" class="codela-gift-wrap__note" style="display:' . esc_attr( $display ) . ';">';
            echo '<label for="codela_gift_note">' . esc_html( $s['note_label'] ) . '</label>';
            echo '<textarea name="codela_gift_note" id="codela_gift_note" class="input-text" rows="2" placeholder="' . esc_attr( $s['note_placeholder'] ) . '">' . esc_textarea( $note_val ) . '</textarea>';
            echo '</div>';
        }
        echo '</div>';
        } );
    }

    public function capture_checkout_state( $post_data ) {
        if ( ! function_exists( 'WC' ) || ! WC()->session ) return;
        parse_str( (string) $post_data, $data );

        $wrap = ! empty( $data['codela_gift_wrap'] ) ? 'yes' : 'no';
        WC()->session->set( 'codela_gift_wrap', $wrap );

        $note = '';
        if ( isset( $data['codela_gift_note'] ) ) {
            $note = sanitize_textarea_field( wp_unslash( $data['codela_gift_note'] ) );
        }
        WC()->session->set( 'codela_gift_note', $note );
    }

    public function maybe_add_fee( $cart ) {
        if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;
        $s = $this->get_settings();
        if ( empty( $s['fee_enabled'] ) ) return;
        if ( ! function_exists( 'WC' ) || ! WC()->session ) return;

        $wrap = WC()->session->get( 'codela_gift_wrap', 'no' );
        if ( $wrap !== 'yes' ) return;

        $amount = (float) ( $s['fee_amount'] ?? 0 );
        if ( $amount <= 0 ) return;

        $label = (string) ( $s['fee_label'] ?? __( 'Gift Wrap', 'codela-commerce-toolkit' ) );
        $cart->add_fee( $label, $amount, true );
    }

    public function save_to_order( $order_id, $data ) {
        $wrap = '' !== sanitize_text_field( wp_unslash( $_POST['codela_gift_wrap'] ?? '' ) ) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before firing this hook.
        $note = isset( $_POST['codela_gift_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['codela_gift_note'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies nonce before firing this hook.

        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
        if ( $order instanceof \WC_Order ) {
            $order->update_meta_data( '_codela_gift_wrap', $wrap );
            $order->update_meta_data( '_codela_gift_note', $note );
            $order->save_meta_data();
		} else {
			return;
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'gift-wrap', $wrap === 'yes' ? 'enabled' : 'disabled', $order_id, [ 'wrap' => $wrap, 'note_len' => strlen( $note ) ] );
        }
    }


    private function apply_gift_wrap_state( int $order_id, bool $enabled, string $note ) {
        if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
            return new \WP_Error( 'codela_gift_wrap_missing_order', __( 'Gift wrap action requires a valid WooCommerce order.', 'codela-commerce-toolkit' ) );
        }

        $order = wc_get_order( $order_id );
        if ( ! $order instanceof \WC_Order ) {
            return new \WP_Error( 'codela_gift_wrap_invalid_order', __( 'Gift wrap action could not load the target order.', 'codela-commerce-toolkit' ) );
        }

        $wrap_value = $enabled ? 'yes' : 'no';
        $note_value = sanitize_textarea_field( $note );

        $order->update_meta_data( '_codela_gift_wrap', $wrap_value );
        $order->update_meta_data( '_codela_gift_note', $note_value );
        $order->save();

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'gift-wrap', $enabled ? 'canvas_enabled' : 'canvas_disabled', $order_id, [
                'wrap'     => $wrap_value,
                'note_len' => strlen( $note_value ),
                'source'   => 'canvas',
            ] );
        }

        return true;
    }

    private function apply_canvas_module_state( string $target_state ) {
        $target_state = sanitize_key( $target_state );

        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error( 'invalid_gift_wrap_module_state', __( 'Gift wrap module state action requires an "active" or "paused" state.', 'codela-commerce-toolkit' ) );
        }

        $settings            = $this->get_settings();
        $settings['enabled'] = ( 'active' === $target_state ) ? 1 : 0;
        $this->save_settings( $settings );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'gift-wrap', 'canvas_module_state_changed', 0, [
                'state'  => $target_state,
                'source' => 'canvas',
            ] );
        }

        return true;
    }

    private function apply_canvas_fee_amount( float $target_fee_amount ) {
        if ( $target_fee_amount < 0 ) {
            return new \WP_Error( 'invalid_gift_wrap_fee_amount', __( 'Gift wrap fee amount action requires a value greater than or equal to zero.', 'codela-commerce-toolkit' ) );
        }

        $settings               = $this->get_settings();
        $settings['fee_amount'] = round( $target_fee_amount, 2 );

        if ( $settings['fee_amount'] > 0 ) {
            $settings['fee_enabled'] = 1;
        }

        $this->save_settings( $settings );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'gift-wrap', 'canvas_fee_amount_changed', 0, [
                'fee_amount' => $settings['fee_amount'],
                'source'     => 'canvas',
            ] );
        }

        return true;
    }

    public function handle_canvas_gift_wrap_module_state_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Gift wrap module state action requires a target state.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_module_state( $target_state );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: target state. */
                __( 'Gift wrap module state set to %s.', 'codela-commerce-toolkit' ),
                $target_state
            )
        );
    }

    public function handle_canvas_gift_wrap_fee_amount_action( array $node, string $event, array $payload ) : void {
        $target_fee_amount = isset( $node['target_fee_amount'] ) ? (float) $node['target_fee_amount'] : -1;

        if ( $target_fee_amount < 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Gift wrap fee amount action requires a fee amount greater than or equal to zero.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_fee_amount( $target_fee_amount );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: fee amount. */
                __( 'Gift wrap fee amount set to %s.', 'codela-commerce-toolkit' ),
                function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $target_fee_amount, 2 ) : number_format( $target_fee_amount, 2, '.', '' )
            )
        );
    }

    public function handle_canvas_gift_wrap_update_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $enabled       = ! empty( $node['enabled'] );
        $note          = sanitize_textarea_field( (string) ( $node['note'] ?? '' ) );

        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Gift wrap action requires an order payload.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_gift_wrap_state( $order_id, $enabled, $note );
        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: 1: order ID, 2: enabled/disabled label. */
                __( 'Gift wrap for order #%1$d updated to %2$s.', 'codela-commerce-toolkit' ),
                $order_id,
                $enabled ? __( 'enabled', 'codela-commerce-toolkit' ) : __( 'disabled', 'codela-commerce-toolkit' )
            )
        );
    }

    public function enqueue_checkout_assets() {
        if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) return;
        codela_enqueue_inline_style( 'codela-gift-wrap', self::checkout_css() );
        add_action( 'wp_footer', function() {
            codela_enqueue_inline_script( 'codela-inline-script-3420f78095', $this->checkout_script() );
        }, 99 );
    }

    /** Shared DOM behavior; without WooCommerce checkout scripts it only toggles the note. */
    public function checkout_script(): string {
        return <<<'JS'
(function(){
  'use strict';
  function isChecked(){
    var cb = document.getElementById('codela_gift_wrap');
    return !!(cb && cb.checked);
  }
  function toggle(){
    var note = document.getElementById('codela_gift_note_field');
    if(!note) return;
    note.style.display = isChecked() ? 'block' : 'none';
  }
  function run(){
    toggle();
    document.body.addEventListener('change', function(e){
      var el = e && e.target;
      if(!el) return;
      if(el.id === 'codela_gift_wrap'){
          toggle();
          if(typeof jQuery !== 'undefined'){ jQuery(document.body).trigger('update_checkout'); }
      }
    });
    if(typeof jQuery !== 'undefined'){ jQuery(document.body).on('updated_checkout', toggle); }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
  else run();
})();
JS;
    }

    /** Checkout card styles: mirror the address summary cards and consent switch. */
    private static function checkout_css(): string {
        return '
.codela-gift-wrap{margin:16px 0 24px;border:1px solid var(--codela-cp-card-border,#e5e7eb);border-radius:0;background:var(--codela-cp-surface,#fff);box-shadow:0 1px 2px rgba(15,23,42,.04);box-sizing:border-box}
.codela-gift-wrap__row{display:grid;grid-template-columns:40px minmax(0,1fr) auto;gap:12px;align-items:center;margin:0;padding:16px;cursor:pointer}
.codela-gift-wrap__icon{display:inline-flex;align-items:center;width:40px;height:34px;border-right:1px solid #e5e7eb;color:#1f2937;box-sizing:border-box}
.codela-gift-wrap__icon svg{width:24px;height:24px}
.codela-gift-wrap__body{display:flex;flex-direction:column;gap:4px;min-width:0}
.codela-gift-wrap__body strong{color:var(--codela-cp-text,#0f172a);font-size:14px;line-height:1.3}
.codela-gift-wrap__body>span{color:var(--codela-cp-text-soft,#475569);font-size:13px;line-height:1.45}
.codela-gift-wrap .codela-gift-wrap__switch{position:relative;-webkit-appearance:none;-moz-appearance:none;appearance:none;box-sizing:border-box;width:38px;min-width:38px;height:22px;margin:0;padding:0;border:0;border-radius:999px;background:#cbd5e1;box-shadow:none;cursor:pointer;transition:background-color .2s ease}
.codela-gift-wrap .codela-gift-wrap__switch::before{content:"";position:absolute;top:3px;left:3px;width:16px;height:16px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.3);transition:left .2s ease}
.codela-gift-wrap .codela-gift-wrap__switch:checked{background:#16a34a}
.codela-gift-wrap .codela-gift-wrap__switch:checked::before{left:19px}
.codela-gift-wrap .codela-gift-wrap__switch:focus{outline:none;box-shadow:none;border:0}
.codela-gift-wrap .codela-gift-wrap__switch:focus-visible{outline:2px solid #111827;outline-offset:2px}
.codela-gift-wrap__note{padding:0 16px 16px 68px}
.codela-gift-wrap__note label{display:block;margin:0 0 6px;font-size:13px;font-weight:600}
.codela-gift-wrap__note textarea{width:100%;box-sizing:border-box}
@media (max-width:480px){.codela-gift-wrap__note{padding-left:16px}}
';
    }

    public function add_order_meta_box() {
        \Codela\Includes\AdminOrderPanel::register_section(
            'gift',
            static fn() => __( 'Hediye Paketi', 'codela-commerce-toolkit' ),
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>',
            50,
            [ $this, 'render_order_meta_box' ]
        );
    }

    public function render_order_meta_box( $post_or_order ) {
        $order_id = $post_or_order instanceof \WP_Post
            ? $post_or_order->ID
            : ( method_exists( $post_or_order, 'get_id' ) ? $post_or_order->get_id() : (int)($post_or_order->ID ?? 0) );

        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$wrap = $order->get_meta( '_codela_gift_wrap', true );
		$note = $order->get_meta( '_codela_gift_note', true );

        // AKILLI GİZLEME: Sadece hediye paketi istendiyse kart görünür!
        if ( $wrap !== 'yes' ) {
            return;
        }
        
        ?>
        <?php codela_enqueue_inline_style( 'codela-inline-style-efe17e33ef', codela_capture_output( static function() { ?>.cdl-gift-widget { display: flex; flex-direction: column; gap: 14px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
            .cdl-gift-banner { display: flex; align-items: center; gap: 10px; padding: 12px 14px; border-radius: 10px; background: #fdf4ff; border: 1px solid #f5d0fe; color: #86198f; }
            .cdl-gift-banner-icon { display: flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 8px; background: #fae8ff; color: #c026d3; }
            .cdl-gift-banner-text { display: flex; flex-direction: column; }
            .cdl-gift-banner-title { font-size: 13px; font-weight: 700; line-height: 1.2; }
            .cdl-gift-banner-sub { font-size: 11px; opacity: 0.7; margin-top: 2px; }

            .cdl-gift-note-card { background: rgba(255,255,255,0.6); border: 1px solid rgba(0,0,0,0.06); border-radius: 10px; padding: 14px; position: relative; box-shadow: inset 0 1px 0 rgba(255,255,255,0.8); }
            .cdl-gift-note-card::before { content: "“"; position: absolute; top: -5px; left: 10px; font-size: 36px; color: rgba(192,38,211,0.2); font-family: Georgia, serif; line-height: 1; }
            .cdl-gift-note-title { font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 6px; display: flex; align-items: center; gap: 6px; }
            .cdl-gift-note-content { font-size: 13px; color: #1e293b; line-height: 1.6; white-space: pre-wrap; font-style: italic; position: relative; z-index: 1; }<?php } )  ); ?>

        <div
            class="cdl-gift-widget"
            data-card-summary="<?php echo esc_attr__( 'Gift Wrap Requested', 'codela-commerce-toolkit' ); ?>"
            data-needs-attention="0"
        >
            <div class="cdl-gift-banner is-active">
                <div class="cdl-gift-banner-icon">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>
                </div>
                <div class="cdl-gift-banner-text">
                    <span class="cdl-gift-banner-title"><?php esc_html_e( 'Gift Wrap Requested', 'codela-commerce-toolkit' ); ?></span>
                    <span class="cdl-gift-banner-sub"><?php esc_html_e( 'The order will be prepared as a gift.', 'codela-commerce-toolkit' ); ?></span>
                </div>
            </div>

            <?php if ( $note ) : ?>
            <div class="cdl-gift-note-card">
                <div class="cdl-gift-note-title">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                    <?php esc_html_e( 'Customer Note', 'codela-commerce-toolkit' ); ?>
                </div>
                <div class="cdl-gift-note-content"><?php echo esc_html( $note ); ?></div>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }

    public function register_additional_checkout_fields() {
        static $registered = false;
        if ( $registered ) return;
        if ( ! did_action( 'init' ) ) return;
        $s = $this->get_settings();
        if ( ! function_exists( 'codela_register_additional_checkout_field' ) ) return;
        $registered = true;

        codela_register_additional_checkout_field( [
            'id'       => 'codela/gift_wrap',
            'label'    => wp_strip_all_tags( (string) ( $s['label'] ?: __( 'I want gift wrapping', 'codela-commerce-toolkit' ) ) ),
            'location' => 'order',
            'type'     => 'checkbox',
            'required' => false,
            'sanitize_callback' => function( $value ) { return ! empty( $value ) ? 1 : 0; },
        ] );

        if ( ! empty( $s['note_enabled'] ) ) {
            codela_register_additional_checkout_field( [
                'id'       => 'codela/gift_note',
                'label'    => wp_strip_all_tags( (string) ( $s['note_label'] ?: __( 'Gift Note', 'codela-commerce-toolkit' ) ) ),
                'location' => 'order',
                'type'     => 'text',
                'required' => false,
                'attributes' => [ 'placeholder' => (string) ( $s['note_placeholder'] ?? '' ) ],
                'sanitize_callback' => function( $value ) { return sanitize_text_field( (string) $value ); },
            ] );
        }
    }

    public function blocks_save_and_apply_fee( $order, $request = null ) {
        $s = $this->get_settings();

        $wrap = codela_get_additional_checkout_field_value( 'codela/gift_wrap', $order, 'other' );
        $note = codela_get_additional_checkout_field_value( 'codela/gift_note', $order, 'other' );

        $wrap_yes = ! empty( $wrap ) ? 'yes' : 'no';
        $note = sanitize_textarea_field( (string) $note );

        $order->update_meta_data( '_codela_gift_wrap', $wrap_yes );
        $order->update_meta_data( '_codela_gift_note', $note );

        if ( $wrap_yes === 'yes' && ! empty( $s['fee_enabled'] ) ) {
            $amount = (float) ( $s['fee_amount'] ?? 0 );
            if ( $amount > 0 && class_exists( '\\WC_Order_Item_Fee' ) ) {
                foreach ( $order->get_items( 'fee' ) as $fee_item ) {
                    if ( $fee_item && $fee_item->get_name() === (string) ( $s['fee_label'] ?? __( 'Gift Wrap', 'codela-commerce-toolkit' ) ) ) { return; }
                }

                $fee = new \WC_Order_Item_Fee();
                $fee->set_name( (string) ( $s['fee_label'] ?? __( 'Gift Wrap', 'codela-commerce-toolkit' ) ) );
                $fee->set_amount( $amount );
                $fee->set_total( $amount );
                $fee->set_tax_status( 'none' );
                $order->add_item( $fee );
            }
        }
    }

    /** The same CSS used by the checkout card. */
    public function preview_styles(): string { return self::checkout_css(); }

}
