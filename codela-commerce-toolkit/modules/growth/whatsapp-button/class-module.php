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

    public function get_settings(): array {
        return \Codela\Includes\SharedFields::read( 'whatsapp_button', parent::get_settings() );
    }

    protected function keep( array $s ): void {
        parent::keep( \Codela\Includes\SharedFields::take( 'whatsapp_button', $s ) );
    }

    protected function panel_keys(): array {
        return [ 'msg_general', 'show_product', 'show_floating', 'label', 'msg_product' ];
    }

    public function panel_values(): array {
        return parent::panel_values() + [ 'number' => $this->number() ];
    }

    /** The number written here, or the shop's own WhatsApp number from its contact details. */
    private function number(): string {
        $own = (string) $this->get_settings()['phone'];
        return '' !== $own ? $own : self::normalize_phone( (string) ( codela_public_contact()['whatsapp'] ?? '' ) );
    }

    protected function clean( array $in ): array {
        return [
            'phone'         => self::normalize_phone( sanitize_text_field( $in['phone'] ?? '' ) ),
            'label'         => sanitize_text_field( $in['label'] ?? '' ),
            'msg_product'   => sanitize_text_field( $in['msg_product'] ?? '' ),
            'msg_general'   => sanitize_text_field( $in['msg_general'] ?? '' ),
            'show_product'  => empty( $in['show_product'] ) ? 0 : 1,
            'show_floating' => empty( $in['show_floating'] ) ? 0 : 1,
        ];
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( \Codela\Includes\SharedFields::take( 'whatsapp_button', $this->clean( wp_unslash( $_POST ) ), true ) );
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
        $phone = '' !== $phone ? $phone : $this->number();
        if ( '' === $phone ) {
            return '';
        }
        return 'https://wa.me/' . rawurlencode( $phone ) . ( '' !== $message ? '?text=' . rawurlencode( $message ) : '' );
    }

    public function product_message( string $name, string $url ): string {
        return str_replace( [ '{product}', '{url}' ], [ $name, $url ], (string) $this->get_settings()['msg_product'] );
    }

    private static function icon(): string {
        return '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg>';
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
        $phone = '' !== $this->number() ? '' : '905000000000';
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
        if ( '' === $this->number() ) {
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
