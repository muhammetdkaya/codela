<?php
namespace Codela\Core;

use Codela\Contracts\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

abstract class ModuleBase implements ModuleInterface {

    /** @var \Codela\Core\Loader */
    protected $loader;

    /** @var string */
    protected $slug = '';

    public function __construct( $loader ) {
        $this->loader = $loader;
    }

    public function get_slug() {
        return $this->slug;
    }

    protected function get_module_meta(): array {
        if ( ! class_exists( '\Codela\Core\ModuleRegistry' ) ) {
            return [];
        }

        $meta = \Codela\Core\ModuleRegistry::instance()->get( $this->slug );
        return is_array( $meta ) ? $meta : [];
    }

    protected function get_module_base_dir(): string {
        $meta = $this->get_module_meta();
        if ( ! empty( $meta['base_dir'] ) ) {
            return rtrim( (string) $meta['base_dir'], '/\\' );
        }

        return rtrim( CODELA_PLUGIN_DIR . 'modules/' . $this->slug, '/\\' );
    }

    protected function get_module_base_url(): string {
        $meta = $this->get_module_meta();
        if ( ! empty( $meta['base_url'] ) ) {
            return trailingslashit( (string) $meta['base_url'] );
        }

        return trailingslashit( CODELA_PLUGIN_URL . 'modules/' . $this->slug );
    }

    protected function get_module_bridge_file(): string {
        return $this->get_module_base_dir() . DIRECTORY_SEPARATOR . 'bridge.php';
    }

    protected function has_module_bridge_file(): bool {
        return file_exists( $this->get_module_bridge_file() );
    }

    // -- Settings CRUD -------------------------------------------------------

    protected function option_key(): string {
        return 'codela_' . str_replace( '-', '_', $this->slug ) . '_settings';
    }

    protected function defaults(): array {
        return [];
    }

    public function get_settings(): array {
        $raw = get_option( $this->option_key(), null );
        $raw = function_exists( 'codela_b64_unserialize' )
            ? codela_b64_unserialize( $raw )
            : ( is_array( $raw ) ? $raw : [] );
        return codela_sanitize_settings( array_merge( $this->defaults(), $raw ) );
    }

    protected function save_settings( array $s ): bool {
        return (bool) update_option(
            $this->option_key(),
            function_exists( 'codela_b64_serialize' ) ? codela_b64_serialize( $s ) : $s,
            false
        );
    }

    /**
     * The settings as they are kept, read from what was written: the form in
     * WordPress, or the kept settings with a few answers from the store app.
     * Every field it takes is sanitized here.
     */
    protected function clean( array $in ): array {
        return $this->get_settings();
    }

    /** Keeps them, and does what has to follow: a schedule, a cache. */
    protected function keep( array $s ): void {
        $this->save_settings( $s );
    }

    // -- The same settings in the store app ----------------------------------

    /** What the store owner may change there. Everything else is changed in WordPress. */
    protected function panel_keys(): array {
        return [];
    }

    /** What the owner sees of them; an empty list when there is nothing to set there. */
    public function panel_values(): array {
        return array_intersect_key( $this->get_settings(), array_flip( $this->panel_keys() ) );
    }

    /** Only the answers that are given change. Returns '' or an error code of the store app. */
    public function panel_change( array $answers ): string {
        $this->keep( $this->clean( array_intersect_key( $answers, array_flip( $this->panel_keys() ) ) + $this->get_settings() ) );
        return '';
    }

    /** Kept outside the ordinary feature form, even for a signed-in owner. */
    final public function technical_change( array $answers ): bool {
        if ( ! current_user_can( 'manage_options' ) ) { return false; }
        $allowed = \Codela\Includes\StoreAppTechnical::FIELDS[ $this->get_slug() ] ?? [];
        if ( ! $answers || array_diff( array_keys( $answers ), $allowed ) ) { return false; }
        $current = $this->get_settings();
        $clean = $this->clean( $answers + $current );
        $this->keep( array_intersect_key( $clean, array_flip( $allowed ) ) + $current );
        return true;
    }

    /** Message copy belongs to the original sender, never a second canvas action. */
    final public function change_messages( string $event, array $fields ): bool {
        $allowed = \Codela\Includes\StoreAppAutomations::MESSAGES[ $event ] ?? [];
        if ( ! $fields || array_diff( array_keys( $fields ), $allowed ) || \Codela\Includes\StoreAppTeam::duty() ) { return false; }
        $current = $this->get_settings();
        $this->keep( array_intersect_key( $this->clean( $fields + $current ), $fields ) + $current );
        return true;
    }

    /** Only existing delivery switches, written through the feature's own validation. */
    final public function panel_channel( string $key, bool $on ): bool {
        $settings = $this->get_settings();
        if ( ! preg_match( '/^(?:notify_(?:admin|customer)_(?:email|sms|whatsapp)|(?:email|sms|whatsapp)_enabled)$/D', $key ) || ! array_key_exists( $key, $settings ) ) {
            return false;
        }
        $clean = $this->clean( [ $key => (int) $on ] + $settings );
        if ( ! isset( $clean[ $key ] ) ) { return false; }
        $this->keep( [ $key => $clean[ $key ] ] + $settings );
        return $on === (bool) ( $this->get_settings()[ $key ] ?? null );
    }

    /** Some modules can be paused in their own settings: then being on is not enough. */
    public function paused(): bool {
        $s = $this->get_settings();
        return array_key_exists( 'enabled', $s ) && empty( $s['enabled'] );
    }

    public function resume(): void {
        $this->keep( $this->clean( [ 'enabled' => 1 ] + $this->get_settings() ) );
    }

    // -- Save Request Handling -----------------------------------------------

    protected function verify_save_request( ?string $nonce_action = null ): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Unauthorized access', 'codela-commerce-toolkit' ) );
        }
        check_admin_referer( $nonce_action ?? 'codela_save_module_settings' );
    }

    public function handle_save_settings(): void {}

    // -- Redirect -----------------------------------------------------------

    protected function redirect_back( string $fallback_page = '', array $extra_args = [ 'updated' => '1' ] ): void {
        if ( $fallback_page === '' ) {
            $fallback_page = 'codela-' . $this->slug;
        }
        $notice_params = [ 'updated', 'settings-updated', 'settings-error', 'log-cleared', 'region-changed' ];
        if ( ! isset( $extra_args['codela_notice_nonce'] ) && array_intersect( $notice_params, array_keys( $extra_args ) ) ) {
            $extra_args['codela_notice_nonce'] = wp_create_nonce( 'codela_settings_notice' );
        }
        $top_level_pages = [ 'codela-commerce-toolkit', 'codela-modules', 'codela-settings' ];
        if ( strpos( $fallback_page, 'codela-' ) === 0 && ! in_array( $fallback_page, $top_level_pages, true ) ) {
            $tab_slug = substr( $fallback_page, strlen( 'codela-' ) );
            $target   = add_query_arg(
                array_merge( [ 'page' => 'codela-commerce-toolkit', 'view' => 'settings', 'tab' => $tab_slug ], $extra_args ),
                admin_url( 'admin.php' )
            );
        } else {
            $target = add_query_arg(
                array_merge( [ 'page' => $fallback_page ], $extra_args ),
                admin_url( 'admin.php' )
            );
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Optional return URL is read only after the caller-specific save nonce has already been verified upstream.
        if ( ! empty( $_POST['codela_return'] ) ) {
            $explicit  = esc_url_raw( wp_unslash( $_POST['codela_return'] ) );
            $validated = (string) wp_validate_redirect( $explicit, '' );
            if ( $validated !== '' && strpos( $validated, admin_url() ) === 0 ) {
                $target = add_query_arg( $extra_args, $validated );
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        wp_safe_redirect( $target );
        exit;
    }

    // -- Convenience --------------------------------------------------------

    protected function get_option( $key, $default = null ) {
        return get_option( $key, $default );
    }

    protected function update_option( $key, $value ) {
        return update_option( $key, $value );
    }

    // -- Shared Notification Helpers ----------------------------------------

    /**
     * Replace template placeholders with WooCommerce order data.
     * Shared by WhatsApp, SMS and Email modules — do not duplicate.
     *
     * NOTE: No WC_Order type hint on purpose — avoids OPcache compile failure
     * when WooCommerce is not yet loaded during the compilation phase.
     *
     * @param  string $template Message template with {placeholders}.
     * @param  object $order    \WC_Order instance.
     * @return string           Rendered message.
     */
    /** Public entry for previews: the exact text a notification would send. */
    public function render_template_preview( $template, $order ) {
        return $this->parse_template( (string) $template, $order );
    }

    protected function parse_template( $template, $order ) {
        static $site_name = null;
        if ( $site_name === null ) {
            $site_name = get_bloginfo( 'name' );
        }
        $items = [];
        foreach ( $order->get_items() as $item ) {
            $items[] = $item->get_quantity() . 'x ' . $item->get_name();
        }
        $replacements = [
            '{order_id}'      => $order->get_order_number(),
            '{customer_name}' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
            '{order_total}'   => html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ) ),
            '{order_items}'   => implode( ', ', $items ),
            '{site_name}'     => $site_name,
        ];
        return str_replace( array_keys( $replacements ), array_values( $replacements ), $template );
    }

    /**
     * Normalize a phone number to E.164 (+XXXXXXXXXXX).
     * Delegates to the global helper when available.
     * Shared by WhatsApp and SMS modules — do not duplicate.
     *
     * @param  string $phone Raw phone number.
     * @return string|false  E.164 string, or false on failure.
     */
    protected function format_phone_number( $phone ) {
        if ( function_exists( 'codela_format_phone_number' ) ) {
            return codela_format_phone_number( $phone );
        }
        $raw    = trim( (string) $phone );
        $digits = preg_replace( '/[^0-9]/', '', $raw );
        if ( empty( $digits ) ) {
            return false;
        }
        if ( substr( $raw, 0, 1 ) === '+' && strlen( $digits ) >= 8 ) {
            return '+' . $digits;
        }
        if ( substr( $digits, 0, 2 ) === '00' && strlen( $digits ) > 8 ) {
            return '+' . substr( $digits, 2 );
        }
        if ( strlen( $digits ) === 10 && $digits[0] === '5' )              { return '+90' . $digits; }
        if ( strlen( $digits ) === 11 && substr( $digits, 0, 2 ) === '05' ) { return '+90' . substr( $digits, 1 ); }
        if ( strlen( $digits ) === 12 && substr( $digits, 0, 2 ) === '90' ) { return '+' . $digits; }

        $country = '';
        if ( function_exists( 'WC' ) && WC() && isset( WC()->countries ) && method_exists( WC()->countries, 'get_base_country' ) ) {
            $country = (string) WC()->countries->get_base_country();
        }
        if ( '' === $country ) {
            $country = (string) get_option( 'woocommerce_default_country', '' );
            $country = strtoupper( strtok( $country, ':' ) ?: $country );
        }
        $country_codes = [
            'TR' => '90', 'US' => '1', 'CA' => '1', 'GB' => '44', 'DE' => '49',
            'FR' => '33', 'NL' => '31', 'BE' => '32', 'AT' => '43', 'CH' => '41',
            'IT' => '39', 'ES' => '34', 'PT' => '351', 'IE' => '353', 'DK' => '45',
            'SE' => '46', 'NO' => '47', 'FI' => '358', 'PL' => '48', 'RO' => '40',
            'BG' => '359', 'GR' => '30', 'CY' => '357', 'AE' => '971', 'SA' => '966',
            'QA' => '974', 'KW' => '965',
        ];
        $country_code = $country_codes[ strtoupper( $country ) ] ?? '';
        if ( '' !== $country_code ) {
            return '+' . $country_code . ltrim( $digits, '0' );
        }

        return strlen( $digits ) >= 11 ? '+' . $digits : false;
    }
}
