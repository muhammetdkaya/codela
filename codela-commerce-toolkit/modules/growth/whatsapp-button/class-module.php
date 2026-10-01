<?php
namespace Codela\Modules\WhatsappButton;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

/**
 * WhatsApp Chat Button — "Ask on WhatsApp" on the product page (and an
 * optional floating button on every page).
 *
 * Uses a plain wa.me link: the customer's own WhatsApp opens with a message
 * that already names the product. No external service, no data is sent by
 * the store. Nothing is shown until a number is set.
 */
class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'whatsapp-button';

    public function init() {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        $priority = function_exists( 'codela_conversion_tools_priority' ) ? codela_conversion_tools_priority( 'whatsapp-button' ) : 36;
        add_action( 'woocommerce_single_product_summary', [ $this, 'render_product' ], $priority );
        add_action( 'wp_footer', [ $this, 'render_floating' ] );
    }

    protected function defaults(): array {
        return [
            'phone'          => '',
            'label'          => __( 'Ask on WhatsApp', 'codela-commerce-toolkit' ),
            'msg_product'    => __( 'Hi, I have a question about {product}: {url}', 'codela-commerce-toolkit' ),
            'msg_general'    => __( 'Hi, I have a question.', 'codela-commerce-toolkit' ),
            'show_product'   => 1,
            'show_floating'  => 0,
        ];
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();

        $this->save_settings( [
            'phone'         => self::normalize_phone( sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ) ),
            'label'         => sanitize_text_field( wp_unslash( $_POST['label'] ?? '' ) ),
            'msg_product'   => sanitize_text_field( wp_unslash( $_POST['msg_product'] ?? '' ) ),
            'msg_general'   => sanitize_text_field( wp_unslash( $_POST['msg_general'] ?? '' ) ),
            'show_product'  => empty( $_POST['show_product'] ) ? 0 : 1,
            'show_floating' => empty( $_POST['show_floating'] ) ? 0 : 1,
        ] );
        $this->redirect_back( 'codela-whatsapp-button' );
    }

    /** International number, digits only (wa.me format): "+90 532 123 45 67" -> "905321234567". */
    public static function normalize_phone( string $raw ): string {
        $digits = preg_replace( '/\D+/', '', $raw );
        $digits = ltrim( (string) $digits, '0' );
        return ( strlen( $digits ) >= 8 && strlen( $digits ) <= 15 ) ? $digits : '';
    }

    /** wa.me link with the message; '' when no number is set. */
    public function chat_url( string $message, string $phone = '' ): string {
        $phone = '' !== $phone ? $phone : (string) $this->get_settings()['phone'];
        if ( '' === $phone ) {
            return '';
        }
        return 'https://wa.me/' . rawurlencode( $phone ) . ( '' !== $message ? '?text=' . rawurlencode( $message ) : '' );
    }

    public function product_message( string $name, string $url ): string {
        return str_replace( [ '{product}', '{url}' ], [ $name, $url ], (string) $this->get_settings()['msg_product'] );
    }

    private static function icon(): string {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21l1.65-4.95A9 9 0 1 1 8 19.4L3 21z"/><path d="M9 9.5c0 3 2.5 5.5 5.5 5.5l1.3-1.3-1.8-1-1 .8a4 4 0 0 1-2.5-2.5l.8-1-1-1.8L9 9.5z"/></svg>';
    }

    /** Inline button markup; shared by the product page and the admin preview. */
    public function render_markup( string $name, string $url, string $phone = '' ): string {
        $href = $this->chat_url( $this->product_message( $name, $url ), $phone );
        if ( '' === $href ) {
            return '';
        }
        return '<div class="cdl-wa cdl-ct-w"><a class="cdl-wa-button" href="' . esc_url( $href ) . '" target="_blank" rel="noopener nofollow">'
            . '<span class="cdl-wa-ico">' . self::icon() . '</span><span>' . esc_html( (string) $this->get_settings()['label'] ) . '</span></a></div>';
    }

    /** Admin preview: the button as it will look (a sample number when none is set yet). */
    public function preview_markup(): string {
        $phone = '' !== (string) $this->get_settings()['phone'] ? '' : '905000000000';
        return $this->render_markup( __( 'Linen shirt', 'codela-commerce-toolkit' ), home_url( '/' ), $phone );
    }

    public function render_product() {
        if ( empty( $this->get_settings()['show_product'] ) || ! function_exists( 'is_product' ) || ! is_product() ) {
            return;
        }
        $product = wc_get_product( get_queried_object_id() );
        if ( $product ) {
            echo $this->render_markup( $product->get_name(), (string) get_permalink( $product->get_id() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render_markup().
        }
    }

    public function render_floating() {
        $s = $this->get_settings();
        if ( empty( $s['show_floating'] ) || is_admin() ) {
            return;
        }
        $message = (string) $s['msg_general'];
        if ( function_exists( 'is_product' ) && is_product() ) {
            $product = wc_get_product( get_queried_object_id() );
            if ( $product ) {
                $message = $this->product_message( $product->get_name(), (string) get_permalink( $product->get_id() ) );
            }
        }
        $href = $this->chat_url( $message );
        if ( '' === $href ) {
            return;
        }
        echo '<a class="cdl-wa-float" href="' . esc_url( $href ) . '" target="_blank" rel="noopener nofollow" aria-label="' . esc_attr( (string) $s['label'] ) . '">' . self::icon() . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG icon.
    }

    public function enqueue_assets() {
        $s = $this->get_settings();
        if ( '' === (string) $s['phone'] ) {
            return;
        }
        $on_product = ! empty( $s['show_product'] ) && function_exists( 'is_product' ) && is_product();
        if ( ! $on_product && empty( $s['show_floating'] ) ) {
            return;
        }
        $base_dir = $this->get_module_base_dir();
        wp_enqueue_style( 'codela-whatsapp-button', $this->get_module_base_url() . 'assets/frontend.css', [], filemtime( $base_dir . '/assets/frontend.css' ) );
        if ( function_exists( 'codela_storefront_design_enqueue' ) ) {
            codela_storefront_design_enqueue( 'codela-whatsapp-button' );
        }
    }
}
