<?php
namespace Codela\Modules\QuotePdf;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- $_GET params are display-only (quote_created success flag) or key-verified (quote_id/key checked against post meta); no nonce is appropriate for these public endpoints.

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'quote-pdf';
    const CPT = 'codela_quote';

    public function init() {
        add_action( 'init', [ $this, 'register_cpt' ] );

        if ( class_exists( 'WooCommerce' ) ) {
            // Catalog Mode: Price Hiding & Product Page Button
            add_filter( 'woocommerce_get_price_html', [ $this, 'hide_product_price' ], 99, 2 );
            add_filter( 'woocommerce_is_purchasable', [ $this, 'disable_add_to_cart' ], 99, 2 );
            add_action( 'woocommerce_single_product_summary', [ $this, 'render_single_quote_button' ], 30 );
            
            add_action( 'admin_post_codela_quote_create_single', [ $this, 'handle_create_single_quote' ] );
            add_action( 'admin_post_nopriv_codela_quote_create_single', [ $this, 'deny_nopriv' ] );

            // PDF & Admin Operations
            add_action( 'admin_post_codela_quote_pdf', [ $this, 'handle_download_pdf' ] );
            add_action( 'admin_post_codela_quote_mark_status', [ $this, 'handle_mark_status' ] );
                        
            // My Account Tab
            add_action( 'init', [ $this, 'add_my_account_endpoint' ] );
            add_filter( 'query_vars', [ $this, 'add_query_vars' ], 0 );
            add_filter( 'woocommerce_account_menu_items', [ $this, 'my_account_menu_items' ] );
            add_action( 'woocommerce_account_quotes_endpoint', [ $this, 'my_account_endpoint_content' ] );
            add_action( 'codela_canvas_action_finance_quote_status', [ $this, 'handle_canvas_quote_status_action' ], 10, 5 );
            add_action( 'codela_canvas_action_finance_quote_total', [ $this, 'handle_canvas_quote_total_action' ], 10, 5 );
            add_action( 'codela_canvas_action_finance_quote_catalog_mode', [ $this, 'handle_canvas_quote_catalog_mode_action' ], 10, 5 );
        }
    }

    private function apply_canvas_quote_status_change( int $quote_id, string $target_status ) {
        $target_status = sanitize_key( $target_status );
        $allowed       = [ 'new', 'answered', 'approved', 'rejected' ];

        if ( $quote_id <= 0 || self::CPT !== get_post_type( $quote_id ) ) {
            return new \WP_Error(
                'invalid_quote_record',
                __( 'Quote status action requires a valid quote record.', 'codela-commerce-toolkit' )
            );
        }

        if ( ! in_array( $target_status, $allowed, true ) ) {
            return new \WP_Error(
                'invalid_quote_status',
                __( 'Quote status action requires a valid target status.', 'codela-commerce-toolkit' )
            );
        }

        update_post_meta( $quote_id, '_quote_status', $target_status );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'quote-pdf', 'canvas_quote_status_changed', $quote_id, [
                'title'       => __( 'Quote status updated by canvas automation.', 'codela-commerce-toolkit' ),
                'message'     => sprintf(
                    /* translators: 1: quote ID, 2: target status. */
                    __( 'Quote #%1$d status was changed to %2$s.', 'codela-commerce-toolkit' ),
                    $quote_id,
                    $target_status
                ),
                'severity'    => in_array( $target_status, [ 'answered', 'approved' ], true ) ? 'success' : ( 'rejected' === $target_status ? 'warning' : 'info' ),
                'category'    => 'finance',
                'status'      => $target_status,
                'object_type' => 'quote',
            ] );
        }

        return true;
    }

    public function handle_canvas_quote_status_action( array $node, string $event, array $payload ) : void {
        $quote_id       = absint( $payload['quote']['id'] ?? 0 );
        $target_status  = sanitize_key( (string) ( $node['target_status'] ?? '' ) );

        if ( $quote_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Quote status action requires a linked quote payload.', 'codela-commerce-toolkit' )
            );
            return;
        }

        if ( '' === $target_status ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Quote status action requires a target status.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_quote_status_change( $quote_id, $target_status );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: 1: quote ID, 2: target status. */
                __( 'Quote #%1$d status changed to %2$s.', 'codela-commerce-toolkit' ),
                $quote_id,
                $target_status
            )
        );
    }

    private function apply_canvas_quote_total_change( int $quote_id, $target_total ) {
        if ( $quote_id <= 0 || self::CPT !== get_post_type( $quote_id ) ) {
            return new \WP_Error(
                'invalid_quote_record',
                __( 'Quote total action requires a valid quote record.', 'codela-commerce-toolkit' )
            );
        }

        $normalized_total = wc_format_decimal( (string) $target_total, 2 );

        if ( '' === $normalized_total || ! is_numeric( (string) $normalized_total ) ) {
            return new \WP_Error(
                'invalid_quote_total',
                __( 'Quote total action requires a valid amount.', 'codela-commerce-toolkit' )
            );
        }

        $float_total = max( 0, (float) $normalized_total );

        update_post_meta( $quote_id, '_quote_total', $float_total );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'quote-pdf', 'canvas_quote_total_changed', $quote_id, [
                'title'       => __( 'Quote total updated by canvas automation.', 'codela-commerce-toolkit' ),
                'message'     => sprintf(
                    /* translators: 1: quote ID, 2: new total. */
                    __( 'Quote #%1$d total was changed to %2$s.', 'codela-commerce-toolkit' ),
                    $quote_id,
                    wp_strip_all_tags( wc_price( $float_total ) )
                ),
                'severity'    => 'success',
                'category'    => 'finance',
                'status'      => 'updated',
                'object_type' => 'quote',
                'quote_total' => $float_total,
            ] );
        }

        return $float_total;
    }

    public function handle_canvas_quote_total_action( array $node, string $event, array $payload ) : void {
        $quote_id     = absint( $payload['quote']['id'] ?? 0 );
        $target_total = $node['target_total'] ?? null;

        if ( $quote_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Quote total action requires a linked quote payload.', 'codela-commerce-toolkit' )
            );
            return;
        }

        if ( null === $target_total || '' === (string) $target_total ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Quote total action requires a target amount.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_quote_total_change( $quote_id, $target_total );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message() );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: 1: quote ID, 2: new total. */
                __( 'Quote #%1$d total changed to %2$s.', 'codela-commerce-toolkit' ),
                $quote_id,
                wp_strip_all_tags( wc_price( (float) $result ) )
            )
        );
    }


    private function apply_canvas_quote_catalog_mode( string $target_state ) {
        $target_state = sanitize_key( $target_state );

        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error(
                'invalid_quote_catalog_mode',
                __( 'Quote catalog mode action requires a valid target state.', 'codela-commerce-toolkit' )
            );
        }

        $settings                 = $this->get_settings();
        $settings['catalog_mode'] = 'active' === $target_state ? 1 : 0;
        $this->save_settings( $settings );

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'quote-pdf', 'canvas_quote_catalog_mode_changed', 0, [
                'title'    => __( 'Quote catalog mode changed by canvas automation.', 'codela-commerce-toolkit' ),
                'message'  => sprintf(
                    /* translators: %s: target state. */
                    __( 'Quote catalog mode was changed to %s.', 'codela-commerce-toolkit' ),
                    $target_state
                ),
                'severity' => 'success',
                'category' => 'finance',
                'status'   => $target_state,
            ] );
        }

        return true;
    }

    public function handle_canvas_quote_catalog_mode_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Quote catalog mode action requires a target state.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_quote_catalog_mode( $target_state );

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
                __( 'Quote catalog mode changed to %s.', 'codela-commerce-toolkit' ),
                $target_state
            )
        );
    }

    public function register_cpt() {
        register_post_type( self::CPT, [
            'public'  => false,
            'show_ui' => false,
            'supports'=> ['title', 'author'],
        ] );
    }

    protected function defaults(): array {
        return [
            'company_name'    => get_bloginfo( 'name' ),
            'company_address' => '',
            'company_tax'     => '',
            'note'            => __( 'This quote is for informational purposes.', 'codela-commerce-toolkit' ),
            'valid_days'      => 7,
            'catalog_mode'    => 0,
            'catalog_type'    => 'all',
            'catalog_ids'     => '',
            'catalog_btn_txt' => __( 'Request a Quote', 'codela-commerce-toolkit' ),
            'hide_price'      => 1,
        ];
    }

    public function get_settings() : array {
        $s = \Codela\Includes\SharedFields::read( 'quote_pdf', parent::get_settings() );
        // Legacy string migration
        if ( in_array( (string) ( $s['catalog_btn_txt'] ?? '' ), [ 'Request Custom Quote', 'Request Custom Quote' ], true ) ) {
            $s['catalog_btn_txt'] = __( 'Request a Quote', 'codela-commerce-toolkit' );
        }
        return $s;
    }

    protected function panel_keys(): array {
        return [ 'catalog_type', 'catalog_ids', 'catalog_mode', 'hide_price', 'catalog_btn_txt', 'valid_days', 'note' ];
    }

    protected function clean( array $in ): array {
        return [
            'company_name'    => sanitize_text_field( $in['company_name'] ?? '' ),
            'company_address' => sanitize_textarea_field( $in['company_address'] ?? '' ),
            'company_tax'     => sanitize_text_field( $in['company_tax'] ?? '' ),
            'note'            => sanitize_textarea_field( $in['note'] ?? '' ),
            'valid_days'      => max( 1, absint( $in['valid_days'] ?? 7 ) ),
            'catalog_mode'    => ! empty( $in['catalog_mode'] ) ? 1 : 0,
            'catalog_type'    => sanitize_key( $in['catalog_type'] ?? 'all' ),
            'catalog_ids'     => sanitize_text_field( $in['catalog_ids'] ?? '' ),
            'catalog_btn_txt' => sanitize_text_field( $in['catalog_btn_txt'] ?? __( 'Request a Quote', 'codela-commerce-toolkit' ) ),
            'hide_price'      => ! empty( $in['hide_price'] ) ? 1 : 0,
        ];
    }

    protected function keep( array $s ): void {
        $s = \Codela\Includes\SharedFields::take( 'quote_pdf', $s );
        update_option( 'codela_quote_pdf_settings', 'b64:' . base64_encode( maybe_serialize( $s ) ), false );
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( \Codela\Includes\SharedFields::take( 'quote_pdf', $this->clean( wp_unslash( $_POST ) ), true ) );
        $this->redirect_back( 'codela-quote-pdf', [ 'updated' => '1' ] );
    }

    public function deny_nopriv() {
        wp_safe_redirect( wp_login_url( wp_get_referer() ?: home_url('/') ) );
        exit;
    }

    private function is_quote_only( $product ) {
        if ( ! $product ) return false;
        $s = $this->get_settings();
        if ( empty( $s['catalog_mode'] ) ) return false;
        if ( $s['catalog_type'] === 'all' ) return true;
        if ( $s['catalog_type'] === 'outofstock' ) return ! $product->is_in_stock();
        $ids = array_map( 'trim', explode( ',', $s['catalog_ids'] ) );
        return in_array( (string)$product->get_id(), $ids, true );
    }

    public function hide_product_price( $price, $product ) {
        if ( ! $this->is_quote_only( $product ) ) {
            return $price;
        }
        $s = $this->get_settings();
        return empty( $s['hide_price'] ) ? $price : '';
    }

    public function disable_add_to_cart( $purchasable, $product ) {
        return $this->is_quote_only( $product ) ? false : $purchasable;
    }

    public function render_single_quote_button() {
        global $product;
        if ( ! $product || ! $this->is_quote_only( $product ) ) return;
        echo $this->quote_button_markup( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- existing escaped renderer.
    }

    /** The real CTA markup, shared by product page and isolated sample preview. */
    public function quote_button_markup( $product ): string {
        return codela_capture_output( function() use ( $product ) {
            $s = $this->get_settings();
            $this->enqueue_quote_cta_style();

        if ( ! is_user_logged_in() ) {
            echo '<div class="cdl-quote-cta cdl-quote-cta--guest">';
            echo '<p class="cdl-quote-cta__note">' . esc_html__( 'Please log in to request a quote.', 'codela-commerce-toolkit' ) . '</p>';
            echo '<a class="cdl-quote-cta__btn cdl-quote-cta__btn--ghost" href="' . esc_url( wp_login_url( get_permalink() ) ) . '">' . esc_html__( 'Log In', 'codela-commerce-toolkit' ) . '</a>';
            echo '</div>';
            return;
        }

        echo '<form class="cdl-quote-cta" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="codela_quote_create_single"><input type="hidden" name="product_id" value="' . esc_attr( $product->get_id() ) . '">';
        wp_nonce_field( 'codela_quote_single' );
        echo '<div class="cdl-quote-cta__row">';
        woocommerce_quantity_input( [ 'input_value' => 1, 'min_value' => 1 ] );
        echo '<button type="submit" class="cdl-quote-cta__btn">' . esc_html( $s['catalog_btn_txt'] ) . '</button>';
        echo '</div>';
        echo '</form>';
        } );
    }

    /**
     * Editorial (Mango/Zara-style) monochrome CTA styling for the single-product quote button.
     * Sharp corners, uppercase letter-spaced label, hairline separator, inverting hover.
     */
    private function enqueue_quote_cta_style() {
        if ( ! function_exists( 'codela_enqueue_inline_style' ) ) {
            return;
        }
        codela_enqueue_inline_style(
            'codela-quote-cta',
            '.cdl-quote-cta{margin-top:30px;padding-top:26px;border-top:1px solid #e5e5e5;}'
            . '.cdl-quote-cta__row{display:flex;align-items:stretch;gap:10px;}'
            . '.cdl-quote-cta .quantity{margin:0;flex:0 0 auto;}'
            . '.cdl-quote-cta .quantity input.qty{width:76px;height:52px;padding:0 8px;border:1px solid #111;border-radius:0;background:#fff;color:#111;font-size:14px;line-height:normal;text-align:center;box-shadow:none;-moz-appearance:textfield;appearance:textfield;}'
            . '.cdl-quote-cta .quantity input.qty::-webkit-outer-spin-button,.cdl-quote-cta .quantity input.qty::-webkit-inner-spin-button{-webkit-appearance:none;margin:0;}'
            . '.cdl-quote-cta__btn{flex:1 1 auto;display:inline-flex;align-items:center;justify-content:center;min-height:52px;padding:0 30px;background:#111;color:#fff;border:1px solid #111;border-radius:0;font-family:inherit;font-size:12px;font-weight:600;letter-spacing:.18em;text-transform:uppercase;line-height:1.2;text-align:center;text-decoration:none;cursor:pointer;transition:background-color .25s ease,color .25s ease;}'
            . '.cdl-quote-cta__btn:hover,.cdl-quote-cta__btn:focus{background:#fff;color:#111;}'
            . '.cdl-quote-cta__btn--ghost{background:#fff;color:#111;}'
            . '.cdl-quote-cta__btn--ghost:hover,.cdl-quote-cta__btn--ghost:focus{background:#111;color:#fff;}'
            . '.cdl-quote-cta--guest{display:flex;flex-direction:column;align-items:flex-start;gap:14px;}'
            . '.cdl-quote-cta--guest .cdl-quote-cta__btn{min-width:200px;}'
            . '.cdl-quote-cta__note{margin:0;font-size:12px;font-weight:500;letter-spacing:.08em;line-height:1.6;color:#767676;text-transform:uppercase;}'
        );
    }

    public function handle_create_single_quote() {
        if ( ! is_user_logged_in() ) $this->deny_nopriv();
        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, 'codela_quote_single' ) ) wp_die( esc_html__( 'Error.', 'codela-commerce-toolkit' ) );
        
        $p = wc_get_product( absint( wp_unslash( $_POST['product_id'] ?? 0 ) ) );
        if(!$p) wp_die( esc_html__( 'Product not found.', 'codela-commerce-toolkit' ) );
        
        $qty = max( 1, absint( wp_unslash( $_POST['quantity'] ?? 1 ) ) );
        $quote_id = wp_insert_post([
            'post_type'   => self::CPT,
            'post_status' => 'publish',
            'post_title'  => __( 'Quote', 'codela-commerce-toolkit' ) . ' - ' . gmdate( 'd.m.Y H:i' ),
            'post_author' => get_current_user_id()
        ]);

        if($quote_id){
            update_post_meta($quote_id, '_quote_key', wp_generate_password(16, false));
            update_post_meta($quote_id, '_quote_items', [['product_id'=>$p->get_id(), 'name'=>$p->get_name(), 'qty'=>$qty, 'price'=>0, 'total'=>0]]);
            update_post_meta($quote_id, '_quote_total', 0);
            update_post_meta($quote_id, '_quote_status', 'new');
            if ( function_exists( 'codela_log' ) ) {
                codela_log( 'quote-pdf', 'quote_created', $quote_id, [
                    'title'        => __( 'New quote request', 'codela-commerce-toolkit' ),
                    /* translators: 1: product name, 2: requested quantity. */
                    'message'      => sprintf( __( 'A quote request was created for %2$d units of %1$s.', 'codela-commerce-toolkit' ), $p->get_name(), $qty ),
                    'severity'     => 'info',
                    'category'     => 'finance',
                    'needs_action' => true,
                    'status'       => 'new',
                    'object_type'  => 'quote',
                    'admin_url'    => codela_get_brain_tab_url( 'quote-pdf' ),
                ] );
            }

            codela_webhooks_dispatch(
                'quote.created',
                [
                    'customer' => [
                        'id'    => get_current_user_id(),
                        'email' => wp_get_current_user()->user_email,
                        'name'  => wp_get_current_user()->display_name,
                    ],
                    'quote'    => [
                        'id'       => (int) $quote_id,
                        'product'  => $p->get_name(),
                        'product_id'=> (int) $p->get_id(),
                        'quantity' => $qty,
                        'status'   => 'new',
                        'pdf_url'  => '',
                    ],
                ]
            );

            wp_safe_redirect(wc_get_account_endpoint_url('quotes').'?quote_created=1'); 
            exit;
        }
    }

    public function add_my_account_endpoint() {
        add_rewrite_endpoint( 'quotes', EP_ROOT | EP_PAGES );
        // Ä°lk aktifleÅŸtirmede 'quotes' endpoint'i rewrite rules tablosunda yoksa otomatik flush et.
        // get_option('rewrite_rules') autoloaded olduÄŸu iÃ§in her istek iÃ§in dÃ¼ÅŸÃ¼k maliyetlidir;
        // flush sadece endpoint henÃ¼z eklenmemiÅŸse (genellikle modÃ¼l aÃ§Ä±ldÄ±ÄŸÄ±nda bir kez) Ã§alÄ±ÅŸÄ±r.
        $rules = get_option( 'rewrite_rules', [] );
        if ( ! is_array( $rules ) || empty( preg_grep( '/quotes/', array_keys( $rules ) ) ) ) {
            flush_rewrite_rules( false );
        }
    }
    public function add_query_vars( $vars ) { $vars[] = 'quotes'; return $vars; }
    public function my_account_menu_items( $items ) {
        $n=[]; foreach($items as $k=>$v){ $n[$k]=$v; if($k==='orders') $n['quotes']=__( 'My Quotes', 'codela-commerce-toolkit' ); } return $n;
    }

    public function my_account_endpoint_content() {
        if ( ! empty( sanitize_text_field( wp_unslash( $_GET['quote_created'] ?? '' ) ) ) ) {
            echo '<div class="woocommerce-message">' . esc_html__( 'Your request has been received. You can track it here after pricing.', 'codela-commerce-toolkit' ) . '</div>';
        }

        $q = new \WP_Query( [ 'post_type' => self::CPT, 'post_status' => 'publish', 'author' => get_current_user_id(), 'posts_per_page' => -1 ] );

        if ( ! $q->have_posts() ) {
            $shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
            echo '<div class="cdl-quotes-empty">';
            echo '<span class="cdl-account-list-empty__icon cdl-account-list-empty__icon--document" aria-hidden="true"></span>';
            echo '<span class="cdl-account-list-empty__copy">';
            echo '<strong>' . esc_html__( 'No quotes yet', 'codela-commerce-toolkit' ) . '</strong>';
            echo '<span>' . esc_html__( 'When you request a quote, you can follow its status here.', 'codela-commerce-toolkit' ) . '</span>';
            echo '</span>';
            echo '<a class="cdl-account-list-empty__action button" href="' . esc_url( $shop_url ) . '">' . esc_html__( 'Browse products', 'codela-commerce-toolkit' ) . '</a>';
            echo '</div>';
            return;
        }

        $view_pdf_text = __( 'View PDF', 'codela-commerce-toolkit' );

        echo '<div class="cdl-quotes-cards">';
        while ( $q->have_posts() ) {
            $q->the_post();
            $qid   = (int) get_the_ID();
            $st    = sanitize_key( (string) get_post_meta( $qid, '_quote_status', true ) ) ?: 'new';
            $key   = sanitize_text_field( (string) get_post_meta( $qid, '_quote_key', true ) );
            $items = get_post_meta( $qid, '_quote_items', true );
            $items = is_array( $items ) ? array_values( $items ) : [];
            $total = (float) get_post_meta( $qid, '_quote_total', true );
            $is_pending = $total <= 0;

            $pdf = wp_nonce_url(
                add_query_arg(
                    [
                        'action'   => 'codela_quote_pdf',
                        'quote_id' => $qid,
                        'key'      => $key,
                    ],
                    admin_url( 'admin-post.php' )
                ),
                "codela_quote_pdf_$qid"
            );

            $status_label = $this->label_status( $st );
            $date_text    = get_the_date( '', $qid );
            $date_attr    = get_post_time( 'c', true, $qid );

            $visible_items = array_slice( $items, 0, 2 );
            $remaining     = max( 0, count( $items ) - 2 );

            echo '<a class="cdl-quotes-card" href="' . esc_url( $pdf ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( '#' . $qid . ' — ' . $status_label . ' — ' . $view_pdf_text ) . '">';

            echo '<div class="cdl-quotes-card__header">';
            echo '<span class="cdl-quotes-card__heading">';
            echo '<span class="cdl-quotes-card__number">#' . esc_html( (string) $qid ) . '</span>';
            if ( '' !== $date_text ) {
                echo '<time class="cdl-quotes-card__date" datetime="' . esc_attr( $date_attr ) . '">' . esc_html( $date_text ) . '</time>';
            }
            echo '</span>';
            echo '<span class="cdl-account-quote-status cdl-account-quote-status--' . esc_attr( $st ) . '">' . esc_html( $status_label ) . '</span>';
            if ( $is_pending ) {
                echo '<span class="cdl-quotes-card__total cdl-quotes-card__total--pending">' . esc_html__( 'Pricing...', 'codela-commerce-toolkit' ) . '</span>';
            } else {
                echo '<span class="cdl-quotes-card__total">' . wp_kses_post( wc_price( $total ) ) . '</span>';
            }
            echo '<span class="cdl-quotes-card__chevron" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></span>';
            echo '</div>';

            if ( $visible_items ) {
                echo '<div class="cdl-quotes-card__products">';
                foreach ( $visible_items as $item ) {
                    $name = (string) ( $item['name'] ?? '' );
                    $qty  = max( 1, (int) ( $item['qty'] ?? 1 ) );
                    echo '<div class="cdl-quotes-card__product-row">';
                    echo '<span class="cdl-quotes-card__product-name">' . esc_html( $name ) . '</span>';
                    /* translators: %d: number of pieces/quantity of the product. */
                    echo '<span class="cdl-quotes-card__product-qty">' . esc_html( sprintf( _n( '%d piece', '%d pieces', $qty, 'codela-commerce-toolkit' ), $qty ) ) . '</span>';
                    echo '</div>';
                }
                if ( $remaining > 0 ) {
                    /* translators: %d: number of additional products. */
                    echo '<span class="cdl-quotes-card__more">' . esc_html( sprintf( __( '+%d more products', 'codela-commerce-toolkit' ), $remaining ) ) . '</span>';
                }
                echo '</div>';
            }

            echo '</a>';
        }
        echo '</div>';
        wp_reset_postdata();
    }

    private function label_status($st) {
        $m = [ 'new' => __( 'Pending', 'codela-commerce-toolkit' ), 'answered' => __( 'Price Submitted', 'codela-commerce-toolkit' ), 'approved' => __( 'Approved', 'codela-commerce-toolkit' ), 'rejected' => __( 'Cancel', 'codela-commerce-toolkit' ) ];
        return $m[$st] ?? __( 'Pending', 'codela-commerce-toolkit' );
    }

    public function handle_mark_status() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }

        $back_args = [
            'page' => 'codela-commerce-toolkit',
            'view' => 'brain',
            'tab'  => 'quote-pdf',
            '_wpnonce' => wp_create_nonce( 'codela_quote_pdf_manage_view' ),
        ];
        $return_filter = sanitize_key( wp_unslash( $_POST['wpc_filter'] ?? 'all' ) );
        if ( in_array( $return_filter, [ 'all', 'new', 'answered', 'approved', 'rejected' ], true ) ) {
            $back_args['wpc_filter'] = $return_filter;
        }
        $return_search = trim( sanitize_text_field( wp_unslash( $_POST['quote_search'] ?? '' ) ) );
        if ( '' !== $return_search ) {
            $back_args['quote_search'] = $return_search;
        }

        $back = add_query_arg( $back_args, admin_url( 'admin.php' ) );
        $qid  = absint( wp_unslash( $_POST['quote_id'] ?? 0 ) );

        if ( ! $qid || self::CPT !== get_post_type( $qid ) ) {
            wp_safe_redirect( add_query_arg( 'quote_error', 'invalid', $back ) );
            exit;
        }

        $nonce = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );
        if ( ! wp_verify_nonce( $nonce, "codela_quote_mark_$qid" ) ) {
            wp_safe_redirect( add_query_arg( 'quote_error', 'nonce', $back ) );
            exit;
        }

        $new_status = sanitize_key( wp_unslash( $_POST['status'] ?? 'new' ) );
        if ( ! in_array( $new_status, [ 'new', 'answered', 'approved', 'rejected' ], true ) ) {
            $new_status = 'new';
        }

        $new_total = wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['new_total'] ?? '0' ) ), 2 );
        $new_total = '' === $new_total ? 0 : (float) $new_total;

        update_post_meta($qid, '_quote_status', $new_status);
        update_post_meta($qid, '_quote_total', $new_total);
        if ( function_exists( 'codela_log' ) ) {
            $status_label = [
                'new'      => __( 'New Request', 'codela-commerce-toolkit' ),
                'answered' => __( 'Price Sent', 'codela-commerce-toolkit' ),
                'approved' => __( 'Approved', 'codela-commerce-toolkit' ),
                'rejected' => __( 'Cancelled', 'codela-commerce-toolkit' ),
            ][ $new_status ] ?? $new_status;
            codela_log( 'quote-pdf', 'quote_updated', $qid, [
                'title'        => __( 'Quote status updated', 'codela-commerce-toolkit' ),
                /* translators: 1: quote ID, 2: quote status label. */
                'message'      => sprintf( __( 'Quote #%1$d was moved to %2$s status.', 'codela-commerce-toolkit' ), $qid, $status_label ),
                'severity'     => in_array( $new_status, [ 'approved', 'answered' ], true ) ? 'success' : ( $new_status === 'rejected' ? 'warning' : 'info' ),
                'category'     => 'finance',
                'needs_action' => $new_status === 'new',
                'status'       => $new_status,
                'quote_total'  => $new_total,
                'object_type'  => 'quote',
                'admin_url'    => codela_get_brain_tab_url( 'quote-pdf' ),
            ] );
        }
        wp_safe_redirect( add_query_arg( 'updated', '1', $back ) );
        exit;
    }

    public function handle_download_pdf() {
        $qid = absint( wp_unslash( $_GET['quote_id'] ?? 0 ) );
        $key = sanitize_text_field( wp_unslash( $_GET['key'] ?? '' ) );

        if ( ! $qid || get_post_type( $qid ) !== 'codela_quote' ) {
            wp_die( esc_html__( 'Invalid quote.', 'codela-commerce-toolkit' ) );
        }

        if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
            // Admin path: no key required.
        } else {
            $stored_key = (string) get_post_meta( $qid, '_quote_key', true );
            if ( $key === '' || ! hash_equals( $stored_key, $key ) ) {
                wp_die( esc_html__( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
            }
        }

        $s      = $this->get_settings();
        $items  = get_post_meta( $qid, '_quote_items', true );
        $total  = (float) get_post_meta( $qid, '_quote_total', true );
        $status = get_post_meta( $qid, '_quote_status', true ) ?: 'new';
        $lang   = sanitize_key( substr( get_locale(), 0, 2 ) );

        $company_name    = (string) ( $s['company_name'] ?? get_bloginfo( 'name' ) );
        $company_address = (string) ( $s['company_address'] ?? '' );
        $company_tax     = (string) ( $s['company_tax'] ?? '' );
        $valid_days      = (int) ( $s['valid_days'] ?? 7 );
        $note            = (string) ( $s['note'] ?? '' );
        $quote_date      = get_the_date( 'd.m.Y', $qid );
        $valid_until     = wp_date( 'd.m.Y', strtotime( "+{$valid_days} days", (int) get_post_timestamp( $qid ) ) );

        $is_pending = $total <= 0;

        header( 'Content-Type: text/html; charset=UTF-8' );
        ?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html__( 'Quote', 'codela-commerce-toolkit' ); ?> #<?php echo esc_html( $qid ); ?></title>
<?php codela_enqueue_inline_style( 'codela-inline-style-747792d3c9', codela_capture_output( static function() { ?>*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

body {
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
    background: #f0f4f8;
    color: #0f172a;
    padding: 40px 20px;
    min-height: 100vh;
}

.doc {
    max-width: 720px;
    margin: 0 auto;
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 4px 24px rgba(0,0,0,0.08);
    overflow: hidden;
}

/* Ãœst ÅŸerit */
.doc-header {
    background: #0f172a;
    padding: 32px 40px;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
}
.doc-header-left h1 {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    color: #94a3b8;
    margin-bottom: 6px;
}
.doc-header-left .company-name {
    font-size: 20px;
    font-weight: 700;
    color: #ffffff;
    line-height: 1.2;
}
.doc-header-left .company-sub {
    font-size: 12px;
    color: #64748b;
    margin-top: 4px;
    line-height: 1.5;
}
.doc-header-right {
    text-align: right;
    flex-shrink: 0;
}
.doc-header-right .quote-no {
    font-size: 22px;
    font-weight: 800;
    color: #ffffff;
}
.doc-header-right .quote-meta {
    font-size: 11px;
    color: #64748b;
    margin-top: 6px;
    line-height: 1.8;
}

/* Durum bandÄ± */
.doc-status-bar {
    padding: 12px 40px;
    font-size: 12px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
}
.doc-status-bar.pending  { background: #fef3c7; color: #92400e; }
.doc-status-bar.answered { background: #eff6ff; color: #1d4ed8; }
.doc-status-bar.approved { background: #f0fdf4; color: #166534; }
.doc-status-bar svg { width: 14px; height: 14px; flex-shrink: 0; }

/* GÃ¶vde */
.doc-body { padding: 32px 40px; }

/* Tablo */
.items-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 24px;
}
.items-table thead th {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: #64748b;
    padding: 10px 12px;
    border-bottom: 2px solid #f1f5f9;
    text-align: left;
}
.items-table thead th:last-child { text-align: right; }
.items-table tbody td {
    padding: 14px 12px;
    font-size: 14px;
    border-bottom: 1px solid #f8fafc;
    color: #0f172a;
    vertical-align: middle;
}
.items-table tbody td.qty { text-align: center; color: #475569; font-weight: 600; }
.items-table tbody tr:last-child td { border-bottom: none; }
.items-table tbody .product-name { font-weight: 600; }

/* Toplam kutusu */
.total-box {
    display: flex;
    justify-content: flex-end;
}
.total-inner {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 20px 28px;
    text-align: right;
    min-width: 200px;
}
.total-inner .total-label {
    font-size: 12px;
    font-weight: 600;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    margin-bottom: 6px;
}
.total-inner .total-amount {
    font-size: 26px;
    font-weight: 800;
    color: #0f172a;
}
.total-inner .total-pending {
    font-size: 14px;
    font-weight: 600;
    color: #d97706;
}
.total-inner .valid-until {
    font-size: 11px;
    color: #94a3b8;
    margin-top: 8px;
}

/* Not */
.doc-note {
    margin-top: 28px;
    padding: 16px 20px;
    background: #f8fafc;
    border-left: 3px solid #e2e8f0;
    border-radius: 0 8px 8px 0;
    font-size: 12px;
    color: #64748b;
    line-height: 1.6;
}

/* YazdÄ±r butonu */
.print-bar {
    display: flex;
    justify-content: center;
    gap: 12px;
    padding: 24px 40px;
    border-top: 1px solid #f1f5f9;
}
.btn-print {
    display: inline-flex; align-items: center; gap: 8px;
    padding: 10px 24px; background: #0f172a; color: #fff;
    border: none; border-radius: 8px; font-size: 13px; font-weight: 600;
    cursor: pointer; text-decoration: none; transition: background 0.2s;
}
.btn-print:hover { background: #1e293b; }
.btn-print svg { width: 16px; height: 16px; }
.btn-close {
    display: inline-flex; align-items: center; gap: 8px;
    padding: 10px 24px; background: #f1f5f9; color: #475569;
    border: none; border-radius: 8px; font-size: 13px; font-weight: 600;
    cursor: pointer; text-decoration: none; transition: background 0.2s;
}
.btn-close:hover { background: #e2e8f0; }

@media print {
    body { background: #fff; padding: 0; }
    .doc { box-shadow: none; border-radius: 0; }
    .print-bar { display: none; }
    .doc-status-bar { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .doc-header { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}<?php } )  ); ?>
</head>
<body>

<div class="doc">

    <div class="doc-header">
        <div class="doc-header-left">
            <h1><?php esc_html_e( 'Price Quote', 'codela-commerce-toolkit' ); ?></h1>
            <div class="company-name"><?php echo esc_html( $company_name ); ?></div>
            <?php if ( $company_address || $company_tax ) : ?>
            <div class="company-sub">
                <?php if ( $company_address ) echo wp_kses_post( nl2br( esc_html( $company_address ) ) ); ?>
                <?php if ( $company_tax ) echo '<br>' . esc_html( $company_tax ); ?>
            </div>
            <?php endif; ?>
        </div>
        <div class="doc-header-right">
            <div class="quote-no">#<?php echo esc_html( $qid ); ?></div>
            <div class="quote-meta">
                <?php esc_html_e( 'Date:', 'codela-commerce-toolkit' ); ?> <?php echo esc_html( $quote_date ); ?><br>
                <?php if ( ! $is_pending ) : ?>
                <?php esc_html_e( 'Valid until:', 'codela-commerce-toolkit' ); ?> <?php echo esc_html( $valid_until ); ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ( $is_pending ) : ?>
    <div class="doc-status-bar pending">
        <svg fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <?php esc_html_e( 'Your quote is being reviewed, this page will be updated when a price is provided.', 'codela-commerce-toolkit' ); ?>
    </div>
    <?php elseif ( $status === 'approved' ) : ?>
    <div class="doc-status-bar approved">
        <svg fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
        <?php esc_html_e( 'Quote approved.', 'codela-commerce-toolkit' ); ?>
    </div>
    <?php else : ?>
    <div class="doc-status-bar answered">
        <svg fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.99 12a19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 3.9 1.17h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 8.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
        <?php esc_html_e( 'Your price quote is ready.', 'codela-commerce-toolkit' ); ?>
    </div>
    <?php endif; ?>

    <div class="doc-body">

        <table class="items-table">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Product', 'codela-commerce-toolkit' ); ?></th>
                    <th style="text-align:center;"><?php esc_html_e( 'Quantity', 'codela-commerce-toolkit' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if ( is_array( $items ) ) : foreach ( $items as $item ) : ?>
                <tr>
                    <td class="product-name"><?php echo esc_html( $item['name'] ?? '' ); ?></td>
                    <td class="qty"><?php echo esc_html( $item['qty'] ?? 1 ); ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>

        <div class="total-box">
            <div class="total-inner">
                <div class="total-label"><?php esc_html_e( 'Quote Amount', 'codela-commerce-toolkit' ); ?></div>
                <?php if ( $is_pending ) : ?>
                <div class="total-pending"><?php esc_html_e( 'Pricing...', 'codela-commerce-toolkit' ); ?></div>
                <?php else : ?>
                <div class="total-amount"><?php echo esc_html( wp_strip_all_tags( wc_price( $total ) ) ); ?></div>
                <div class="valid-until">
                    <?php esc_html_e( 'Valid until:', 'codela-commerce-toolkit' ); ?> <?php echo esc_html( $valid_until ); ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ( $note ) : ?>
        <div class="doc-note"><?php echo wp_kses_post( nl2br( esc_html( $note ) ) ); ?></div>
        <?php endif; ?>

    </div>

    <div class="print-bar">
        <button class="btn-print" type="button" data-codela-window-action="print">
            <svg fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            <?php esc_html_e( 'Print / Save as PDF', 'codela-commerce-toolkit' ); ?>
        </button>
        <button class="btn-close" type="button" data-codela-window-action="close">
            <?php esc_html_e( 'Close', 'codela-commerce-toolkit' ); ?>
        </button>
    </div>

</div>

<?php
codela_enqueue_inline_script(
    'codela-quote-pdf-window-actions',
    "document.addEventListener('click',function(e){var button=e.target.closest('[data-codela-window-action]');if(!button)return;var action=button.getAttribute('data-codela-window-action');if(action==='print'){window.print();}else if(action==='close'){window.close();}});",
    []
);
?>
</body>
</html>
        <?php
        exit;
    }
}

