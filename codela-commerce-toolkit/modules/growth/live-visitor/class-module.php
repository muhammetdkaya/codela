<?php
namespace Codela\Modules\LiveVisitor;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'live-visitor';

    /** Ziyaretçi aktif sayılma süresi (saniye) */
    const VISITOR_TTL = 300; // 5 dakika

    /** Sayım önbellek süresi (saniye) */
    const COUNT_CACHE_TTL = 20;
    const MAX_MIN_DISPLAY = 20;

    public function init() {
        add_action( 'rest_api_init',       [ $this, 'register_rest' ] );
        add_action( 'wp_enqueue_scripts',  [ $this, 'enqueue_assets' ] );
        $priority = function_exists( 'codela_conversion_tools_priority' ) ? codela_conversion_tools_priority( 'live-visitor' ) : 24;
        add_action( 'woocommerce_single_product_summary', [ $this, 'render_counter_container' ], $priority );
        add_action( 'codela_canvas_action_growth_live_visitor_mobile_visibility', [ $this, 'handle_canvas_mobile_visibility_action' ], 10, 5 );
        add_action( 'codela_canvas_action_growth_live_visitor_min_display', [ $this, 'handle_canvas_min_display_action' ], 10, 5 );
    }

    private function apply_canvas_mobile_visibility( string $target_state ) {
        $target_state = sanitize_key( $target_state );

        if ( ! in_array( $target_state, [ 'active', 'paused' ], true ) ) {
            return new \WP_Error(
                'invalid_growth_live_visitor_mobile_state',
                __( 'Live visitor mobile visibility action requires an "active" or "paused" state.', 'codela-commerce-toolkit' )
            );
        }

        $settings                   = $this->get_settings();
        $settings['disable_mobile'] = ( 'paused' === $target_state ) ? 1 : 0;
        $this->save_settings( $settings );

        return true;
    }

    private function apply_canvas_min_display( int $target_min_display ) {
        if ( $target_min_display < 1 || $target_min_display > self::MAX_MIN_DISPLAY ) {
            return new \WP_Error(
                'invalid_growth_live_visitor_min_display',
                __( 'Live visitor minimum display action requires a value between 1 and 20.', 'codela-commerce-toolkit' )
            );
        }

        $settings                = $this->get_settings();
        $settings['min_display'] = $target_min_display;
        $this->save_settings( $settings );

        return true;
    }

    public function handle_canvas_mobile_visibility_action( array $node, string $event, array $payload ) : void {
        $target_state = sanitize_key( (string) ( $node['target_state'] ?? '' ) );

        if ( '' === $target_state ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Live visitor mobile visibility action requires a target state.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_mobile_visibility( $target_state );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message()
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %s: target state. */
                __( 'Live visitor mobile visibility set to %s.', 'codela-commerce-toolkit' ),
                $target_state
            )
        );
    }

    public function handle_canvas_min_display_action( array $node, string $event, array $payload ) : void {
        $target_min_display = isset( $node['target_min_display'] ) ? (int) $node['target_min_display'] : 0;

        if ( $target_min_display <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Live visitor minimum display action requires a target minimum display count.', 'codela-commerce-toolkit' )
            );
            return;
        }

        $result = $this->apply_canvas_min_display( $target_min_display );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message()
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %d: minimum display count. */
                __( 'Live visitor minimum display count set to %d.', 'codela-commerce-toolkit' ),
                $target_min_display
            )
        );
    }

    protected function defaults(): array {
        $rd = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'live_visitor' ) : [];
        return [
            'counter_text'   => (string) ( $rd['counter_text'] ?? '{n} active viewer(s) on this product' ),
            'min_display'    => 2,
            'disable_mobile' => 0,
        ];
    }

    protected function panel_keys(): array {
        return [ 'disable_mobile', 'min_display', 'counter_text' ];
    }

    protected function clean( array $in ): array {
        $s = [
            'counter_text'   => sanitize_text_field( $in['counter_text'] ?? '{n} active viewer(s) on this product' ),
            'min_display'    => max( 1, min( self::MAX_MIN_DISPLAY, absint( $in['min_display'] ?? 2 ) ) ),
            'disable_mobile' => ! empty( $in['disable_mobile'] ) ? 1 : 0,
        ];
        if ( '' === trim( $s['counter_text'] ) ) {
            $s['counter_text'] = '{n} active viewer(s) on this product';
        }

        return $s;
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-live-visitor' );
    }

    // ─── REST API ────────────────────────────────────────────────

    public function register_rest() {
        // Ping: ziyaretçiyi kaydet, anlık sayıyı döndür
        register_rest_route( 'codela/v1', '/live-visitor/ping/(?P<id>\d+)', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'handle_ping' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'id' => [ 'validate_callback' => fn( $v ) => is_numeric( $v ) && (int) $v > 0 ],
            ],
        ] );

        // Count: sadece sayım (ping atmadan)
        register_rest_route( 'codela/v1', '/live-visitor/count/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'handle_count' ],
            'permission_callback' => '__return_true',
        ] );
    }

    /**
     * Ziyaretçiyi kaydet, güncel sayıyı döndür.
     * Hash: IP + UA + site salt — ham IP saklanmaz, KVKK uyumlu.
     */
    public function handle_ping( \WP_REST_Request $request ) {
        $pid = (int) $request->get_param( 'id' );
        $visitor_id = sanitize_text_field( (string) $request->get_param( 'visitor_id' ) );
        $visitor_id = preg_replace( '/[^a-zA-Z0-9_-]/', '', $visitor_id );

        if ( ! is_string( $visitor_id ) || strlen( $visitor_id ) < 12 ) {
            return rest_ensure_response( [ 'count' => $this->get_count( $pid ) ] );
        }

        if ( ! $this->allow_ping_request( $pid ) ) {
            return rest_ensure_response( [ 'count' => $this->get_count( $pid ) ] );
        }

        $fingerprint = substr( hash( 'sha256', $pid . '|' . $visitor_id . '|' . wp_salt( 'nonce' ) ), 0, 24 );

        // Her ziyaretçiye ayrı transient → yarış koşulu (race condition) yok
        $visitors = $this->get_active_visitor_map( $pid );
        $visitors[ $fingerprint ] = time() + self::VISITOR_TTL;
        set_transient( $this->visitor_map_key( $pid ), $visitors, self::VISITOR_TTL + self::COUNT_CACHE_TTL );

        // Sayım önbelleğini geçersiz kıl
        return rest_ensure_response( [ 'count' => $this->get_count( $pid ) ] );
    }

    /**
     * Sayımı önbellekten veya DB'den getir.
     */
    public function handle_count( \WP_REST_Request $request ) {
        $pid = (int) $request->get_param( 'id' );
        return rest_ensure_response( [ 'count' => $this->get_count( $pid ) ] );
    }

    /**
     * Aktif ziyaretçi sayısını hesapla.
     * Sonucu COUNT_CACHE_TTL saniye önbellekte tutar (LIKE sorgusu tekrarını önler).
     */
    private function get_count( int $pid ): int {
        $cache_key = "codela_lv_count_{$pid}";
        $cached    = get_transient( $cache_key );

        if ( $cached !== false ) {
            return (int) $cached;
        }

        $count = count( $this->get_active_visitor_map( $pid ) );

        set_transient( $cache_key, $count, self::COUNT_CACHE_TTL );
        return $count;
    }

    private function visitor_map_key( int $pid ): string {
        return "codela_lv_active_{$pid}";
    }

    private function get_active_visitor_map( int $pid ): array {
        $raw = get_transient( $this->visitor_map_key( $pid ) );
        if ( ! is_array( $raw ) ) {
            return [];
        }

        $now     = time();
        $changed = false;
        foreach ( $raw as $key => $expires ) {
            if ( (int) $expires <= $now ) {
                unset( $raw[ $key ] );
                $changed = true;
            }
        }

        if ( $changed ) {
            set_transient( $this->visitor_map_key( $pid ), $raw, self::VISITOR_TTL + self::COUNT_CACHE_TTL );
        }

        return $raw;
    }

    private function allow_ping_request( int $pid ): bool {
        $remote_ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
        $bucket    = $this->anonymized_ip_bucket( $remote_ip );
        $key       = 'codela_lv_rl_' . md5( $pid . '|' . $bucket . '|' . wp_salt( 'nonce' ) );

        if ( get_transient( $key ) ) {
            return false;
        }

        set_transient( $key, 1, 10 );
        return true;
    }

    private function anonymized_ip_bucket( string $ip ): string {
        if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
            $parts = explode( '.', $ip );
            return implode( '.', array_slice( $parts, 0, 3 ) ) . '.0';
        }

        if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
            $packed     = @inet_pton( $ip );
            $normalized = is_string( $packed ) ? inet_ntop( $packed ) : false;
            $parts      = explode( ':', is_string( $normalized ) ? $normalized : $ip );
            return implode( ':', array_slice( $parts, 0, 4 ) ) . '::';
        }

        return 'unknown';
    }

    // ─── Frontend ────────────────────────────────────────────────

    /**
     * Static counter markup for the admin preview — the same structure the
     * frontend script builds from the counter text ('{n}' = viewer count).
     */
    public function preview_markup( int $count ): string {
        $s     = $this->get_settings();
        $text  = sanitize_text_field( (string) ( $s['counter_text'] ?? '' ) );
        $parts = explode( '{n}', $text, 2 );
        $html  = esc_html( $parts[0] ) . '<strong>' . esc_html( number_format_i18n( $count ) ) . '</strong>' . esc_html( $parts[1] ?? '' );
        return '<div id="codela-live-visitor-container"><div class="cdl-lv cdl-ct-w"><span class="cdl-lv-dot" aria-hidden="true"></span><span class="cdl-lv-text">' . $html . '</span></div></div>';
    }

    public function render_counter_container() {
        if ( ! function_exists( 'is_product' ) || ! is_product() ) { return; }
        $s            = $this->get_settings();
        if ( ! empty( $s['disable_mobile'] ) && function_exists( 'wp_is_mobile' ) && wp_is_mobile() ) { return; }
        $mobile_class = ! empty( $s['disable_mobile'] ) ? 'cdl-lv-hide-mobile' : '';
        ?>
        <div id="codela-live-visitor-container" class="<?php echo esc_attr( $mobile_class ); ?>" hidden></div>
        <?php
    }

    public function enqueue_assets() {
        if ( ! function_exists( 'is_product' ) || ! is_product() ) {
            return;
        }

        $settings = $this->get_settings();
        if ( ! empty( $settings['disable_mobile'] ) && function_exists( 'wp_is_mobile' ) && wp_is_mobile() ) {
            return;
        }

        $product_id = absint( get_the_ID() );

        $base_dir    = $this->get_module_base_dir();
        $base_url    = $this->get_module_base_url();
        $style_file  = $base_dir . '/assets/frontend.css';
        $script_file = $base_dir . '/assets/frontend.js';

        wp_enqueue_style(
            'codela-live-visitor',
            $base_url . 'assets/frontend.css',
            [],
            filemtime( $style_file )
        );
        wp_enqueue_script(
            'codela-live-visitor',
            $base_url . 'assets/frontend.js',
            [],
            filemtime( $script_file ),
            true
        );
        wp_localize_script(
            'codela-live-visitor',
            'CodelaLiveVisitor',
            [
                'pingUrl'    => rest_url( "codela/v1/live-visitor/ping/{$product_id}" ),
                'text'       => sanitize_text_field( (string) ( $settings['counter_text'] ?? '' ) ),
                'minDisplay' => max( 1, absint( $settings['min_display'] ?? 2 ) ),
            ]
        );
    }
}
