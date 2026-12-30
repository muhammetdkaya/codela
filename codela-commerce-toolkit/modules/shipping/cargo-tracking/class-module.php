<?php
namespace Codela\Modules\CargoTracking;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

/**
 * Codela Cargo Tracking Module
 * Dynamic WooCommerce Status Integration + Modern UI (Label-Free Inputs)
 */
class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'cargo-tracking';

    protected function option_key(): string {
        return 'codela_cargo_settings';
    }

    const META_CARRIER  = '_codela_cargo_carrier';
    const META_TRACKING = '_codela_cargo_tracking_no';
    const META_NOTIFIED = '_codela_cargo_notified';
    const META_DATE     = '_codela_cargo_date';
    const META_PREV     = '_codela_cargo_tracking_no_prev';
    const META_HISTORY  = '_codela_cargo_notify_history';

    private const BUILTIN_REGIONS = [ 'global', 'TR', 'EU', 'US' ];

    private static function current_region_code(): string {
        $region = function_exists( 'codela_get_site_region' ) ? codela_get_site_region() : 'global';
        $region = strtoupper( trim( (string) $region ) );
        return in_array( $region, [ 'TR', 'EU', 'US' ], true ) ? $region : 'global';
    }

    private static function order_from_id( $order_or_id ) {
        if ( $order_or_id instanceof \WC_Order ) {
            return $order_or_id;
        }

        return function_exists( 'wc_get_order' ) ? wc_get_order( absint( $order_or_id ) ) : null;
    }

    private static function get_order_meta_value( $order_or_id, string $key, $default = '' ) {
        $order = self::order_from_id( $order_or_id );
        if ( $order && method_exists( $order, 'get_meta' ) ) {
            $value = $order->get_meta( $key, true );
            return $value === '' || $value === null ? $default : $value;
        }

        return $default;
    }

    private static function update_order_meta_value( \WC_Order $order, string $key, $value ): void {
        $order->update_meta_data( $key, $value );
    }

    private static function delete_order_meta_value( \WC_Order $order, string $key ): void {
        $order->delete_meta_data( $key );
    }

    private static function notification_history_hash( string $carrier, string $tracking ): string {
        return md5( sanitize_key( $carrier ) . '|' . trim( $tracking ) );
    }

    private static function get_notification_history( $order_or_id ): array {
        $history = self::get_order_meta_value( $order_or_id, self::META_HISTORY, [] );
        return is_array( $history ) ? array_values( array_filter( array_map( 'strval', $history ) ) ) : [];
    }

    private static function has_complete_tracking_info( $order_or_id ): bool {
        $carrier  = trim( (string) self::get_order_meta_value( $order_or_id, self::META_CARRIER ) );
        $tracking = trim( (string) self::get_order_meta_value( $order_or_id, self::META_TRACKING ) );

        return '' !== $carrier && '' !== $tracking;
    }

    private static function action_preparing_grace_hours( ?\WC_Order $order = null ): int {
        /**
         * Filters how long a processing order can wait before it is treated as
         * still not shipped. Default comes from the module setting.
         *
         * @param int            $hours Grace period in hours.
         * @param \WC_Order|null $order Current order, when available.
         */
        $settings = codela_b64_unserialize( get_option( 'codela_cargo_settings', null ) );
        $default  = is_array( $settings ) ? absint( $settings['preparing_alert_hours'] ?? 24 ) : 24;
        $hours    = apply_filters( 'codela_cargo_action_preparing_grace_hours', max( 1, $default ), $order );

        return max( 1, min( 336, absint( $hours ) ) );
    }

    public static function cargo_action_state( $order_or_id, ?int $now = null ): array {
        $order = self::order_from_id( $order_or_id );
        if ( ! ( $order instanceof \WC_Order ) ) {
            return [
                'priority'        => 0,
                'needs_action'    => false,
                'reason'          => 'none',
                'missing_info'    => false,
                'age_hours'       => 0,
                'threshold_hours' => self::action_preparing_grace_hours(),
                'sort_ts'         => 0,
            ];
        }

        $now        = $now ?: time();
        $status     = sanitize_key( (string) $order->get_status() );
        $missing    = ! self::has_complete_tracking_info( $order );
        $hour       = defined( 'HOUR_IN_SECONDS' ) ? HOUR_IN_SECONDS : 3600;
        $threshold  = self::action_preparing_grace_hours( $order );
        $date_obj   = null;

        if ( 'processing' === $status && method_exists( $order, 'get_date_paid' ) ) {
            $date_obj = $order->get_date_paid();
        }

        if ( ! $date_obj && method_exists( $order, 'get_date_created' ) ) {
            $date_obj = $order->get_date_created();
        }

        $sort_ts   = $date_obj && method_exists( $date_obj, 'getTimestamp' ) ? (int) $date_obj->getTimestamp() : 0;
        $age_hours = $sort_ts > 0 ? (int) floor( max( 0, $now - $sort_ts ) / $hour ) : 0;
        $state     = [
            'priority'        => 0,
            'needs_action'    => false,
            'reason'          => 'none',
            'missing_info'    => $missing,
            'age_hours'       => $age_hours,
            'threshold_hours' => $threshold,
            'sort_ts'         => $sort_ts,
        ];

        if ( $missing && in_array( $status, [ 'shipped', 'kargoda' ], true ) ) {
            $state['priority']     = 100;
            $state['needs_action'] = true;
            $state['reason']       = 'shipped_missing_info';
            return $state;
        }

        if ( 'processing' === $status && $age_hours >= $threshold ) {
            $state['priority']     = 80;
            $state['needs_action'] = true;
            $state['reason']       = 'processing_overdue_not_shipped';
            return $state;
        }

        if ( 'processing' === $status ) {
            $state['priority'] = 40;
            $state['reason']   = 'processing_waiting_to_ship';
            return $state;
        }

        if ( in_array( $status, [ 'shipped', 'kargoda' ], true ) ) {
            $state['priority'] = 10;
            $state['reason']   = 'shipped';
        }

        return $state;
    }

    public static function sort_cargo_rows_by_action_priority( array $a, array $b ): int {
        $a_priority = (int) ( $a['cargo_action_priority'] ?? 0 );
        $b_priority = (int) ( $b['cargo_action_priority'] ?? 0 );

        if ( $a_priority !== $b_priority ) {
            return $b_priority <=> $a_priority;
        }

        $a_action_ts = (int) ( $a['cargo_action_sort_ts'] ?? 0 );
        $b_action_ts = (int) ( $b['cargo_action_sort_ts'] ?? 0 );
        if ( $a_priority > 0 && $a_action_ts !== $b_action_ts ) {
            return $a_action_ts <=> $b_action_ts;
        }

        return (int) ( $b['date_ts'] ?? 0 ) <=> (int) ( $a['date_ts'] ?? 0 );
    }

    private static function normalize_order_status_setting( string $status ): string {
        if ( function_exists( 'codela_normalize_wc_order_status_slug' ) ) {
            $status = codela_normalize_wc_order_status_slug( $status );
        } else {
            $status = sanitize_key( str_replace( 'wc-', '', $status ) );
            $status = 'kargoda' === $status ? 'shipped' : $status;
        }

        if ( in_array( $status, [ '', '0', 'false', 'no', 'off' ], true ) ) {
            return '';
        }

        $key      = 0 === strpos( $status, 'wc-' ) ? $status : 'wc-' . $status;
        $statuses = [];
        if ( function_exists( 'codela_get_wc_order_statuses_safe' ) ) {
            $statuses = codela_get_wc_order_statuses_safe();
        } elseif ( function_exists( 'wc_get_order_statuses' ) && did_action( 'init' ) ) {
            $statuses = (array) wc_get_order_statuses();
        }

        return isset( $statuses[ $key ] ) ? substr( $key, 3 ) : '';
    }

    /**
     * Sanitize a carrier tracking URL template without losing its placeholder.
     *
     * esc_url_raw() strips "{" and "}", which turned "?code={tracking_no}" into
     * "?code=tracking_no" so links never carried the real number. The
     * placeholder is shielded during sanitising, and templates that were
     * already stored without braces are repaired on read.
     */
    public static function sanitize_track_url_template( string $url ): string {
        $url    = trim( $url );
        $marker = 'CDLTRACKINGNOPLACEHOLDER';
        $url    = str_replace( [ '{tracking_no}', '%7Btracking_no%7D', '%7btracking_no%7d' ], $marker, $url );
        $url    = esc_url_raw( $url );
        $url    = str_replace( $marker, '{tracking_no}', $url );

        // Repair: a bare "tracking_no" in a value position (after "=" or "/")
        // is a placeholder that already lost its braces.
        if ( '' !== $url && false === strpos( $url, '{tracking_no}' ) ) {
            $url = (string) preg_replace( '~(?<=[=/])tracking_no(?=$|[&/#?])~', '{tracking_no}', $url );
        }

        return $url;
    }

    private static function normalize_carrier_entry( string $slug, mixed $entry ): array {
        $slug = sanitize_key( $slug );

        if ( is_array( $entry ) ) {
            return [
                'label'      => sanitize_text_field( $entry['label'] ?? ucfirst( $slug ) ),
                'track_url'  => self::sanitize_track_url_template( (string) ( $entry['track_url'] ?? '' ) ),
                'logo_color' => sanitize_hex_color( $entry['logo_color'] ?? '#6b7280' ) ?: '#6b7280',
            ];
        }

        if ( is_string( $entry ) && $entry !== '' ) {
            return [
                'label'      => ucfirst( str_replace( [ '-', '_' ], ' ', $slug ) ),
                'track_url'  => self::sanitize_track_url_template( $entry ),
                'logo_color' => '#6b7280',
            ];
        }

        return [
            'label'      => ucfirst( str_replace( [ '-', '_' ], ' ', $slug ) ),
            'track_url'  => '',
            'logo_color' => '#6b7280',
        ];
    }

    public static function builtin_carriers() : array {
        $result = [];

        foreach ( self::BUILTIN_REGIONS as $region ) {
            $file = CODELA_PLUGIN_DIR . 'data/regions/' . strtolower( $region ) . '.php';
            if ( ! file_exists( $file ) ) {
                continue;
            }

            $data = require $file;
            $carriers = $data['module_defaults']['cargo_tracking']['carriers'] ?? [];
            if ( ! is_array( $carriers ) ) {
                continue;
            }

            foreach ( $carriers as $slug => $entry ) {
                $slug = sanitize_key( (string) $slug );
                if ( $slug === '' ) {
                    continue;
                }

                $normalized = self::normalize_carrier_entry( $slug, $entry );
                if ( ! isset( $result[ $slug ] ) ) {
                    $result[ $slug ] = array_merge(
                        $normalized,
                        [
                            'regions'    => [],
                            'is_builtin' => true,
                        ]
                    );
                } else {
                    if ( empty( $result[ $slug ]['track_url'] ) && ! empty( $normalized['track_url'] ) ) {
                        $result[ $slug ]['track_url'] = $normalized['track_url'];
                    }
                    if ( $result[ $slug ]['logo_color'] === '#6b7280' && $normalized['logo_color'] !== '#6b7280' ) {
                        $result[ $slug ]['logo_color'] = $normalized['logo_color'];
                    }
                }

                if ( ! in_array( $region, $result[ $slug ]['regions'], true ) ) {
                    $result[ $slug ]['regions'][] = $region;
                }
            }
        }

        return self::sort_carriers_for_region( $result );
    }

    public static function builtin_carriers_for_current_region() : array {
        $current_region = self::current_region_code();

        return array_filter(
            self::builtin_carriers(),
            static function ( array $entry ) use ( $current_region ) : bool {
                return in_array( $current_region, (array) ( $entry['regions'] ?? [] ), true );
            }
        );
    }

    public static function custom_carriers_from_settings( array $settings ) : array {
        $builtin = self::builtin_carriers();
        $stored  = $settings['custom_track_urls'] ?? [];
        $custom  = [];

        if ( ! is_array( $stored ) ) {
            return [];
        }

        foreach ( $stored as $slug => $entry ) {
            $slug = sanitize_key( (string) $slug );
            if ( $slug === '' || isset( $builtin[ $slug ] ) ) {
                continue;
            }

            $custom[ $slug ] = array_merge(
                self::normalize_carrier_entry( $slug, $entry ),
                [
                    'regions'    => [ 'custom' ],
                    'is_builtin' => false,
                ]
            );
        }

        return $custom;
    }

    private static function sort_carriers_for_region( array $carriers ) : array {
        $current_region = self::current_region_code();

        uasort(
            $carriers,
            static function ( array $a, array $b ) use ( $current_region ) : int {
                $a_regions = (array) ( $a['regions'] ?? [] );
                $b_regions = (array) ( $b['regions'] ?? [] );
                $a_score   = in_array( $current_region, $a_regions, true ) ? 0 : ( in_array( 'global', $a_regions, true ) ? 1 : 2 );
                $b_score   = in_array( $current_region, $b_regions, true ) ? 0 : ( in_array( 'global', $b_regions, true ) ? 1 : 2 );

                if ( $a_score !== $b_score ) {
                    return $a_score <=> $b_score;
                }

                return strcasecmp( (string) ( $a['label'] ?? '' ), (string) ( $b['label'] ?? '' ) );
            }
        );

        return $carriers;
    }

    public static function carriers() : array {
        $settings = codela_b64_unserialize( get_option( 'codela_cargo_settings', null ) );
        $result   = self::builtin_carriers();
        $stored   = is_array( $settings['custom_track_urls'] ?? null ) ? $settings['custom_track_urls'] : [];

        foreach ( $stored as $slug => $entry ) {
            $slug = sanitize_key( (string) $slug );
            if ( $slug === '' ) {
                continue;
            }

            $normalized = self::normalize_carrier_entry( $slug, $entry );
            if ( isset( $result[ $slug ] ) ) {
                $result[ $slug ] = array_merge( $result[ $slug ], array_filter( $normalized ) );
                continue;
            }

            $result[ $slug ] = array_merge(
                $normalized,
                [
                    'regions'    => [ 'custom' ],
                    'is_builtin' => false,
                ]
            );
        }

        return self::sort_carriers_for_region( $result );
    }

    public function init() {
        if ( ! class_exists( 'WooCommerce' ) ) return;

        add_action( 'init', [ $this, 'register_order_statuses' ], 5 );
        add_filter( 'wc_order_statuses', [ $this, 'add_order_statuses' ] );

        add_filter( 'woocommerce_email_classes', [ $this, 'register_kargoda_email_class' ] );
        add_filter( 'woocommerce_email_actions', [ $this, 'register_kargoda_email_actions' ] );

        add_action( 'codela_canvas_action_cargo_tracking_update', [ $this, 'handle_canvas_tracking_update_action' ], 10, 5 );
        add_action( 'codela_canvas_action_cargo_tracking_clear', [ $this, 'handle_canvas_tracking_clear_action' ], 10, 5 );
        add_action( 'codela_canvas_action_cargo_tracking_notify_now', [ $this, 'handle_canvas_tracking_notify_now_action' ], 10, 5 );

        add_action( 'add_meta_boxes',                        [ $this, 'add_order_meta_box' ] );
        add_action( 'save_post_shop_order',                  [ $this, 'save_order_meta_box' ], 10, 2 );
        add_action( 'woocommerce_process_shop_order_meta',    [ $this, 'save_order_meta_box' ], 10, 2 );

        add_action( 'woocommerce_email_before_order_table', [ $this, 'add_email_tracking_info' ], 15, 4 );

        // Lift the track button into the order detail header, where it takes
        // the place of the order status chip (the progress bar below already
        // communicates the stage).
        add_filter( 'codela_order_detail_header_action', [ $this, 'order_detail_header_track_action' ], 10, 2 );

        \Codela\Includes\OrderPanel::register_section(
            'cargo',
            static fn() => __( 'Cargo Tracking', 'codela-commerce-toolkit' ),
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13" rx="2"/><path d="M16 8h4l3 5v4h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>',
            10,
            [ $this, 'render_my_account_tracking' ],
            true
        );
        
        add_shortcode( 'codela_cargo_track', [ $this, 'shortcode_track_form' ] );
        add_action( 'wp_ajax_codela_cargo_save_inline', [ $this, 'ajax_save_inline' ] );
    }

    public function register_order_statuses(): void {
        if ( ! function_exists( 'register_post_status' ) ) {
            return;
        }

        $statuses = [
            'shipped' => function_exists( 'codela_shipped_order_status_label' )
                ? codela_shipped_order_status_label()
                : __( 'Shipped', 'codela-commerce-toolkit' ),
        ];

        foreach ( $statuses as $slug => $label ) {
            $status_key = 'wc-' . $slug;
            if ( get_post_status_object( $status_key ) ) {
                continue;
            }

            register_post_status( $status_key, [
                'label'                     => $label,
                'public'                    => false,
                'exclude_from_search'       => false,
                'show_in_admin_all_list'    => true,
                'show_in_admin_status_list' => 'shipped' === $slug,
                'label_count'               => function_exists( 'codela_order_status_count_label' )
                    ? codela_order_status_count_label( $label )
                    /* translators: %s: number of shipped orders. */
                    : _n_noop(
                        'Shipped <span class="count">(%s)</span>',
                        'Shipped <span class="count">(%s)</span>',
                        'codela-commerce-toolkit'
                    ),
            ] );
        }
    }

    public function add_order_statuses( array $statuses ): array {
        $custom = [
            'wc-shipped' => function_exists( 'codela_shipped_order_status_label' )
                ? codela_shipped_order_status_label()
                : __( 'Shipped', 'codela-commerce-toolkit' ),
        ];

        $result = [];
        foreach ( $statuses as $key => $label ) {
            $result[ $key ] = $label;
            if ( 'wc-processing' === $key ) {
                foreach ( $custom as $custom_key => $custom_label ) {
                    if ( ! isset( $result[ $custom_key ] ) ) {
                        $result[ $custom_key ] = $custom_label;
                    }
                }
            }
        }

        foreach ( $custom as $custom_key => $custom_label ) {
            if ( ! isset( $result[ $custom_key ] ) ) {
                $result[ $custom_key ] = $custom_label;
            }
        }

        return $result;
    }

    public function register_kargoda_email_class( array $email_classes ): array {
        require_once __DIR__ . '/class-email-kargoda.php';
        $email_classes['WC_Email_Customer_Kargoda_Order'] = new WC_Email_Customer_Kargoda_Order();
        return $email_classes;
    }

    public function register_kargoda_email_actions( array $actions ): array {
        $actions[] = 'woocommerce_order_status_shipped';
        $actions[] = 'woocommerce_order_status_kargoda';
        return array_values( array_unique( $actions ) );
    }

    protected function defaults(): array {
        $rd = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'cargo_tracking' ) : [];
        $code = (string) ( $rd['wa_default_code'] ?? '90' );
        return [
            'notify_whatsapp'    => 0,
            'notify_sms'         => 0,
            'auto_status'        => 'shipped',
            'whatsapp_msg'       => (string) ( $rd['whatsapp_msg'] ?? '' ),
            'sms_msg'            => function_exists('codela_region_default') ? codela_region_default([ 'TR' => 'Siparişiniz kargoya verildi. Sipariş: #{order_id} Kargo: {carrier_name} Takip: {tracking_no} - {shop_name}', 'en' => 'Your order #{order_id} has been shipped via {carrier_name}. Tracking: {tracking_no} - {shop_name}' ]) : '',
            'custom_track_urls'  => is_array( $rd['carriers'] ?? null ) ? $rd['carriers'] : [],
            'show_in_email'      => 1,
            'preparing_alert_hours' => 24,
            'wa_default_code'    => $code,
            'wa_default_country' => $code,
        ];
    }

    public function get_settings() : array {
        $s = parent::get_settings();
        $s['auto_status'] = self::normalize_order_status_setting( (string) ( $s['auto_status'] ?? '' ) );
        if ( empty( $s['wa_default_code'] ) && ! empty( $s['wa_default_country'] ) ) {
            $s['wa_default_code'] = (string) $s['wa_default_country'];
        }
        if ( empty( $s['wa_default_country'] ) && ! empty( $s['wa_default_code'] ) ) {
            $s['wa_default_country'] = (string) $s['wa_default_code'];
        }
        return $s;
    }

    public static function get_track_url( string $carrier, string $tracking_no ) : string {
        if ( empty( $tracking_no ) ) return '';
        $carrier = sanitize_key( $carrier );
        $entry   = self::carriers()[ $carrier ] ?? null;

        if ( is_array( $entry ) ) {
            $url = $entry['track_url'] ?? '';
        } else {
            $url = is_string( $entry ) ? $entry : '';
        }

        if ( empty( $url ) ) return '';

        $tracking_no_safe = rawurlencode( trim( $tracking_no ) );
        return str_replace( '{tracking_no}', $tracking_no_safe, $url );
    }

    /** Orders whose track button was already rendered in the page header. */
    private static array $header_action_orders = [];

    /**
     * Progress step for an order status, or -1 when tracking does not apply.
     */
    private static function tracking_step_index( string $status ): int {
        $step_map = [
            'pending'    => 0, 'on-hold'   => 0,
            'processing' => 1,
            'shipped'    => 2, 'kargoda'   => 2,
            'completed'  => 3,
            'cancelled'  => -1, 'refunded' => -1,
        ];

        return $step_map[ $status ] ?? 0;
    }

    /** Markup shared by the header slot and the card, escaped at build time. */
    private static function track_button_markup( string $track_url, string $warning_id ): string {
        $icon  = '<svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>';
        $label = esc_html__( 'Track My Shipment', 'codela-commerce-toolkit' );

        if ( '' !== $track_url ) {
            return sprintf(
                '<a href="%1$s" target="_blank" rel="noopener" class="cdl-pb-btn">%2$s %3$s</a>',
                esc_url( $track_url ),
                $icon,
                $label
            );
        }

        return sprintf(
            '<button type="button" class="cdl-pb-btn cdl-pb-btn--unavailable" data-cdl-track-unavailable aria-describedby="%1$s" aria-expanded="false">%2$s %3$s</button>',
            esc_attr( $warning_id ),
            $icon,
            $label
        );
    }

    /** Elements allowed when the button markup is printed through wp_kses(). */
    public static function track_button_allowed_html(): array {
        return [
            'a'        => [ 'href' => true, 'class' => true, 'target' => true, 'rel' => true ],
            'button'   => [
                'type'                       => true,
                'class'                      => true,
                'data-cdl-track-unavailable' => true,
                'aria-describedby'           => true,
                'aria-expanded'              => true,
            ],
            'svg'      => [
                'viewbox'          => true,
                'fill'             => true,
                'stroke-width'     => true,
                'stroke-linecap'   => true,
                'stroke-linejoin'  => true,
                'aria-hidden'      => true,
            ],
            'path'     => [ 'd' => true ],
            'polyline' => [ 'points' => true ],
            'line'     => [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ],
        ];
    }

    /**
     * Provide the track button for the order detail header slot, so it can
     * replace the status chip there instead of sitting inside the card.
     *
     * @param string $markup Markup contributed so far.
     * @param mixed  $order  Current order.
     */
    public function order_detail_header_track_action( $markup, $order ) {
        if ( '' !== (string) $markup || ! $order instanceof \WC_Order ) {
            return $markup;
        }

        // Cancelled/refunded orders render no tracking card at all, so the
        // header must keep its status chip rather than a dead button.
        if ( -1 === self::tracking_step_index( (string) $order->get_status() ) || self::no_parcel( $order ) ) {
            return $markup;
        }

        $order_id  = (int) $order->get_id();
        $carrier   = (string) self::get_order_meta_value( $order, self::META_CARRIER );
        $tracking  = (string) self::get_order_meta_value( $order, self::META_TRACKING );
        $track_url = ( $carrier && $tracking ) ? self::get_track_url( $carrier, $tracking ) : '';

        self::$header_action_orders[ $order_id ] = true;

        return self::track_button_markup( $track_url, 'cdl-pb-track-warning-' . absint( $order_id ) );
    }

    /** Nothing is sent when the customer collects the order, or bought only services and files. */
    private static function no_parcel( \WC_Order $order ): bool {
        return \Codela\Modules\StorePickup\Pickup::is( $order ) || ! \Codela\Includes\StoreAppApi::has_physical( $order );
    }

    public function render_my_account_tracking( $order ) {
        if ( self::no_parcel( $order ) ) return;
        $order_id = $order->get_id();
        $status   = $order->get_status();
        $is_failed = 'failed' === $status;
        $carrier  = (string) self::get_order_meta_value( $order, self::META_CARRIER );
        $tracking = (string) self::get_order_meta_value( $order, self::META_TRACKING );
        $date     = self::get_order_meta_value( $order, self::META_DATE );

        $active = self::tracking_step_index( $status );
        if ( $active === -1 ) return;

        // The header already shows the button for this order; do not repeat it.
        $button_in_header = ! empty( self::$header_action_orders[ (int) $order_id ] );

        $steps = [
            __( 'Pending',   'codela-commerce-toolkit' ),
            __( 'Preparing', 'codela-commerce-toolkit' ),
            __( 'Shipped',   'codela-commerce-toolkit' ),
            __( 'Delivered', 'codela-commerce-toolkit' ),
        ];

        $carriers       = self::carriers();
        $c_label        = ! empty( $carrier ) ? ( $carriers[ $carrier ]['label'] ?? ucfirst( $carrier ) ) : '';
        $track_url      = ( $carrier && $tracking ) ? self::get_track_url( $carrier, $tracking ) : '';
        $cargo_date_fmt = $date ? wp_date( 'd.m.Y', (int) $date ) : '';
        $order_number   = $order->get_order_number();
        $order_date     = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'd.m.Y' ) : '';
        $active_label   = $is_failed ? __( 'Failed', 'codela-commerce-toolkit' ) : $steps[ $active ];
        $warning_id     = 'cdl-pb-track-warning-' . absint( $order_id );
        $warning_text   = $is_failed
            ? __( 'Shipment tracking is unavailable because this order failed.', 'codela-commerce-toolkit' )
            : __( 'Your order has not been shipped yet or the tracking number has not been entered.', 'codela-commerce-toolkit' );

        // The line runs from the centre of the first node to the centre of the
        // last node. Intermediate stages therefore sit at exact thirds.
        $pct_map        = [ 3, 33.333, 66.667, 100 ];
        $aria_pct_map   = [ 0, 33, 67, 100 ];
        $step_positions = [ 0, 33.333, 66.667, 100 ];
        $pct             = $is_failed ? 0 : $pct_map[ $active ];
        $aria_pct        = $is_failed ? 0 : $aria_pct_map[ $active ];

        ?>
        <?php codela_enqueue_inline_style( 'codela-inline-style-63f9b9b79e', codela_capture_output( static function() { ?>.cdl-pb-card{--cdl-cargo-accent:var(--cdl-account-accent,#111);--cdl-cargo-accent-rgb:var(--cdl-account-accent-rgb,17,17,17);background:var(--cdl-account-surface,#fff);border:1px solid var(--cdl-account-line,#dedede);border-radius:var(--cdl-sf-radius-surface,4px);padding:22px 24px;margin:0 0 28px;box-shadow:none;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;}
        .cdl-pb-summary{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;gap:14px 18px;min-width:0;}
        .cdl-pb-order-meta{grid-column:1;grid-row:1;display:flex;flex-direction:column;align-items:flex-start;gap:2px;min-width:0;}
        .cdl-pb-order-no{font-size:13px;font-weight:700;color:var(--cdl-account-ink,#0f172a);margin:0;}
        .cdl-pb-order-date{font-size:11px;color:var(--cdl-account-muted,#64748b);line-height:1.35;margin:0;}
        .cdl-pb-progress{width:100%;margin:26px auto 0;padding:2px 0 3px;box-sizing:border-box;}
        .cdl-pb-steps{--cdl-progress:0%;position:relative;min-height:36px;}
        .cdl-pb-rail{position:absolute;z-index:0;top:6px;left:7.5px;right:7.5px;height:3px;border-radius:99px;background:var(--cdl-account-line-strong,#dbe3ed);overflow:hidden;}
        .cdl-pb-rail-fill{display:block;width:var(--cdl-progress);height:100%;border-radius:inherit;background:var(--cdl-cargo-accent);transition:width .4s ease;}
        .cdl-pb-step{position:absolute;z-index:1;top:0;left:var(--cdl-step-position);display:flex;width:25%;max-width:150px;flex-direction:column;align-items:center;gap:7px;min-width:0;text-align:center;transform:translateX(-50%);}
        .cdl-pb-step.is-first{left:0;align-items:flex-start;text-align:left;transform:none;}
        .cdl-pb-step.is-last{right:0;left:auto;align-items:flex-end;text-align:right;transform:none;}
        .cdl-pb-step-node{display:flex;align-items:center;justify-content:center;width:15px;height:15px;border:2px solid #cbd5e1;border-radius:50%;background:#f8fafc;box-sizing:border-box;transition:border-color .2s ease,background .2s ease,box-shadow .2s ease;}
        .cdl-pb-step-label{padding:0 4px;color:#94a3b8;font-size:10px;font-weight:600;line-height:1.25;}
        .cdl-pb-step.is-done .cdl-pb-step-node{border-color:var(--cdl-cargo-accent);background:var(--cdl-cargo-accent);}
        .cdl-pb-step.is-done .cdl-pb-step-node::after{content:"";width:3px;height:6px;margin-top:-2px;border:solid #fff;border-width:0 1.5px 1.5px 0;transform:rotate(45deg);}
        .cdl-pb-step.is-done .cdl-pb-step-label{color:var(--cdl-account-muted,#475569);}
        .cdl-pb-step.is-active .cdl-pb-step-node{border:3px solid var(--cdl-cargo-accent);background:#fff;box-shadow:0 0 0 4px rgba(var(--cdl-cargo-accent-rgb),.12);}
        .cdl-pb-step.is-active .cdl-pb-step-label{color:var(--cdl-account-ink,#0f172a);font-weight:700;}
        .cdl-pb-card.is-failed{--cdl-cargo-accent:var(--cdl-account-danger,#b42318);}
        .cdl-pb-card.is-failed .cdl-pb-rail{background:#fecaca;}
        .cdl-pb-card.is-failed .cdl-pb-step-node{border-color:#fca5a5;background:#fff7f7;}
        @media(prefers-reduced-motion:reduce){.cdl-pb-rail-fill,.cdl-pb-step-node{transition:none}}
        .cdl-pb-cargo-info{grid-column:1/-1;grid-row:2;display:flex;align-items:center;flex-wrap:wrap;gap:5px 8px;min-width:0;}
        .cdl-pb-cargo-kicker{color:var(--cdl-account-muted,#64748b);font-size:11px;font-weight:600;line-height:1.25;}
        .cdl-pb-cargo-value{display:flex;align-items:center;min-width:0;}
        .cdl-pb-cargo-value::before,.cdl-pb-cargo-date::before{content:"";width:1px;height:12px;margin-right:8px;background:var(--cdl-account-line-strong,#cbd5e1);flex:0 0 1px;}
        .cdl-pb-cargo-value strong{color:var(--cdl-account-ink,#0f172a);font-family:ui-monospace,SFMono-Regular,Monaco,Consolas,monospace;font-size:13px;line-height:1.35;overflow-wrap:anywhere;}
        .cdl-pb-cargo-date{display:flex;align-items:center;color:var(--cdl-account-muted,#64748b);font-size:10px;line-height:1.3;}
        .cdl-pb-btn{grid-column:2;grid-row:1;display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:34px;background:var(--cdl-account-surface,#fff);border:1px solid var(--cdl-account-line-strong,#cbd5e1);color:var(--cdl-account-ink,#0f172a)!important;text-decoration:none!important;font-family:inherit;font-size:11px;font-weight:650;line-height:1.2;padding:7px 12px;border-radius:var(--cdl-sf-radius-control,2px);white-space:nowrap;cursor:pointer;transition:background .15s,border-color .15s;}
        .cdl-pb-btn:hover{background:var(--cdl-account-soft,#f7f7f7)!important;}
        .cdl-pb-btn svg{width:13px;height:13px;stroke:currentColor;flex-shrink:0;}
        /* Alert/warning claim a full row wherever they land: the rows above
           differ per context (button may be lifted into the page header). */
        .cdl-pb-order-alert{grid-column:1/-1;display:flex;align-items:flex-start;gap:8px;padding:9px 11px;border:1px solid var(--cdl-sf-danger,#a12b23);border-radius:var(--cdl-sf-radius-control,2px);background:var(--cdl-sf-danger-soft,#faf0ee);color:var(--cdl-sf-danger,#a12b23);font-size:11px;font-weight:650;line-height:1.4;}
        .cdl-pb-order-alert::before{display:flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:50%;background:var(--cdl-sf-danger,#a12b23);color:#fff;font-size:11px;font-weight:800;line-height:1;content:"!";flex:0 0 16px;}
        .cdl-pb-track-warning{display:none;grid-column:1/-1;align-items:center;padding:8px 10px;border:1px solid var(--cdl-sf-warning,#8a4b08);border-radius:var(--cdl-sf-radius-control,2px);background:var(--cdl-sf-warning-soft,#f8f2e7);color:var(--cdl-sf-warning,#8a4b08);font-size:11px;font-weight:600;line-height:1.35;}
        .cdl-pb-btn--unavailable:focus+.cdl-pb-track-warning{display:flex;}
        .cdl-pb-track-warning.is-visible{display:flex;}
        @media(max-width:600px){
            .cdl-pb-card{padding:16px;}
            /* The button stays paired with the order number/date (row 1, same
               spot as desktop) instead of dropping to its own full-width row;
               shipment status keeps its own clean full-width row below. */
            .cdl-pb-summary{gap:10px 12px;}
            .cdl-pb-btn{padding:7px 10px;font-size:10.5px;}
            .cdl-pb-progress{max-width:none;margin-top:22px;padding:2px 0 3px;}
            .cdl-pb-steps{display:block;min-height:42px;}
            .cdl-pb-rail{top:6px;bottom:auto;left:7.5px;right:7.5px;width:auto;height:3px;}
            .cdl-pb-rail-fill{width:var(--cdl-progress);height:100%;transition:width .4s ease;}
            .cdl-pb-step{position:absolute;top:0;left:var(--cdl-step-position);width:25%;max-width:none;flex-direction:column;align-items:center;gap:6px;min-height:0;text-align:center;transform:translateX(-50%);}
            .cdl-pb-step.is-first{right:auto;left:0;align-items:flex-start;text-align:left;transform:none;}
            .cdl-pb-step.is-last{right:0;left:auto;align-items:flex-end;text-align:right;transform:none;}
            .cdl-pb-step-node{flex:0 0 15px;}
            .cdl-pb-step-label{padding:0 2px;font-size:9px;line-height:1.25;}
        }<?php } )  ); ?>
        <div class="cdl-pb-card<?php echo esc_attr( $is_failed ? ' is-failed' : '' ); ?>">
            <div class="cdl-pb-summary">
                <div class="cdl-pb-order-meta">
                    <p class="cdl-pb-order-no"><?php /* translators: %s: order number. */ printf( esc_html__( 'Order #%s', 'codela-commerce-toolkit' ), esc_html( $order_number ) ); ?></p>
                    <p class="cdl-pb-order-date"><?php echo esc_html( $order_date ); ?></p>
                </div>
                <?php /*
                 * Without a real tracking number there is nothing here beyond a
                 * status label ("Awaiting Tracking" / "Shipment Not Started"),
                 * and the step progress bar below already communicates that
                 * stage. Only render this block once there is an actual
                 * tracking number to show — the button fills the row instead
                 * (identical on desktop and mobile, no responsive juggling).
                 */ ?>
                <?php if ( $tracking ) : ?>
                <div class="cdl-pb-cargo-info">
                    <span class="cdl-pb-cargo-kicker">
                        <?php
                        echo esc_html(
                            $c_label
                                ? $c_label
                                : __( 'Tracking Number:', 'codela-commerce-toolkit' )
                        );
                        ?>
                    </span>
                    <div class="cdl-pb-cargo-value">
                        <strong><?php echo esc_html( $tracking ); ?></strong>
                    </div>
                    <?php if ( $cargo_date_fmt ) : ?>
                        <span class="cdl-pb-cargo-date"><?php echo esc_html( $cargo_date_fmt ); ?></span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <?php if ( ! $button_in_header ) : ?>
                    <?php
                    echo wp_kses(
                        self::track_button_markup( (string) $track_url, (string) $warning_id ),
                        self::track_button_allowed_html()
                    );
                    ?>
                <?php endif; ?>
                <?php if ( ! $track_url ) : ?>
                <span
                    class="cdl-pb-track-warning"
                    id="<?php echo esc_attr( $warning_id ); ?>"
                    role="status"
                    aria-live="polite"
                >
                    <?php echo esc_html( $warning_text ); ?>
                </span>
                <?php endif; ?>
                <?php if ( $is_failed ) : ?>
                    <div class="cdl-pb-order-alert" role="status">
                        <?php esc_html_e( 'This order failed, so the shipment process has not started.', 'codela-commerce-toolkit' ); ?>
                    </div>
                <?php endif; ?>
            </div>
            <div class="cdl-pb-progress">
                <div
                    class="cdl-pb-steps"
                    role="progressbar"
                    aria-label="<?php echo esc_attr( $active_label ); ?>"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="<?php echo esc_attr( $aria_pct ); ?>"
                    style="--cdl-progress:<?php echo esc_attr( $pct ); ?>%;"
                >
                    <div class="cdl-pb-rail" aria-hidden="true"><span class="cdl-pb-rail-fill"></span></div>
                    <?php foreach ( $steps as $i => $lbl ) :
                        $step_class = 'cdl-pb-step';
                        if ( ! $is_failed && $i < $active ) {
                            $step_class .= ' is-done';
                        } elseif ( ! $is_failed && $i === $active ) {
                            $step_class .= ' is-active';
                        }
                        if ( 0 === $i ) {
                            $step_class .= ' is-first';
                        } elseif ( count( $steps ) - 1 === $i ) {
                            $step_class .= ' is-last';
                        }
                        $step_position = $step_positions[ $i ] ?? 0;
                    ?>
                    <div
                        class="<?php echo esc_attr( $step_class ); ?>"
                        style="--cdl-step-position:<?php echo esc_attr( $step_position ); ?>%;"
                    >
                        <span class="cdl-pb-step-node" aria-hidden="true"></span>
                        <span class="cdl-pb-step-label"><?php echo esc_html( $lbl ); ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php
    }

    public function shortcode_track_form( $atts ) {
        $error             = '';
        $data              = null;
        $track_order_value = '';
        $track_email_value = '';

        $track_nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
        if ( isset( $_POST['codela_track_submit'] ) ) {
            if ( ! wp_verify_nonce( $track_nonce, 'codela_track_nonce' ) ) {
                $error = __( 'Invalid request. Please refresh the page and try again.', 'codela-commerce-toolkit' );
            } else {
                $track_order_value = sanitize_text_field( wp_unslash( $_POST['track_order_id'] ?? '' ) );
                $track_email_value = sanitize_email( wp_unslash( $_POST['track_email'] ?? '' ) );
                $order_id          = absint( ltrim( $track_order_value, '#' ) );
                $email             = $track_email_value;

            if ( ! $order_id || ! $email ) {
                $error = __( 'Please enter your order number and email address.', 'codela-commerce-toolkit' );
            } else {
                $order = function_exists('wc_get_order') ? wc_get_order( $order_id ) : null;
                if ( ! $order || strtolower( $order->get_billing_email() ) !== strtolower( $email ) ) {
                    $error = __( 'No order found matching the provided details.', 'codela-commerce-toolkit' );
                } else {
                    $carrier  = (string) self::get_order_meta_value( $order, self::META_CARRIER );
                    $tracking = (string) self::get_order_meta_value( $order, self::META_TRACKING );
                    if ( empty( $carrier ) || empty( $tracking ) ) {
                        $error = __( 'Your order has not been shipped yet or the tracking number has not been entered.', 'codela-commerce-toolkit' );
                    } else {
                        $carriers = self::carriers();
                        $data = [
                            'carrier_label' => $carriers[$carrier]['label'] ?? ucfirst($carrier),
                            'tracking_no'   => $tracking,
                            'track_url'     => self::get_track_url( $carrier, $tracking ),
                            'date'          => self::get_order_meta_value( $order, self::META_DATE ),
                        ];
                    }
                }
            }
            }
        }

        return codela_capture_output( static function() use ( $data, $error, $track_order_value, $track_email_value ) {
        ?>
        <?php codela_enqueue_inline_style( 'codela-inline-style-63f9b9b79e', codela_capture_output( static function() { ?>.codela-sc-track-wrap { max-width: 500px; margin: 0 auto; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
        .codela-sc-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 30px; box-shadow: 0 4px 20px rgba(0,0,0,0.04); }
        .codela-sc-title { font-size: 20px; font-weight: 700; color: #0f172a; margin: 0 0 8px 0; text-align: center; }
        .codela-sc-desc { font-size: 14px; color: #64748b; text-align: center; margin: 0 0 24px 0; line-height: 1.5; }
        .codela-sc-form-group { margin-bottom: 16px; }
        .codela-sc-form-group label { display: block; font-size: 13px; font-weight: 600; color: #475569; margin-bottom: 6px; }
        .codela-sc-input { width: 100%; height: 50px; padding: 0 16px; border: 1px solid transparent; border-radius: 12px; background: #f1f5f9; color: #0f172a; font-size: 15px; box-sizing: border-box; transition: all 0.2s; outline: none; }
        .codela-sc-input:focus { background: #fff; border-color: #007aff; box-shadow: 0 0 0 4px rgba(0,122,255,0.15); }
        .codela-sc-btn { width: 100%; height: 50px; background: #007aff; color: #fff; border: none; border-radius: 12px; font-size: 15px; font-weight: 600; cursor: pointer; transition: all 0.2s; box-shadow: 0 4px 12px rgba(0,122,255,0.25); display: flex; align-items: center; justify-content: center; gap: 8px; margin-top: 24px; text-decoration: none;}
        .codela-sc-btn:hover { background: #0062cc; transform: translateY(-1px); color:#fff; box-shadow: 0 6px 16px rgba(0,122,255,0.35); }
        .codela-sc-alert { padding: 14px 16px; border-radius: 12px; font-size: 14px; font-weight: 500; margin-bottom: 20px; display: flex; gap: 10px; align-items: flex-start; }
        .codela-sc-alert.error { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
        .codela-sc-alert.error svg { width: 18px; height: 18px; flex-shrink: 0; margin-top: 1px; }
        .codela-sc-result { text-align: center; }
        .codela-sc-result-icon { display: inline-flex; width: 64px; height: 64px; background: #f0fdf4; color: #16a34a; border-radius: 50%; align-items: center; justify-content: center; margin-bottom: 16px; }
        .codela-sc-result-title { font-size: 18px; font-weight: 700; color: #0f172a; margin-bottom: 8px; }
        .codela-sc-result-box { background: #f8fafc; border-radius: 12px; padding: 16px; text-align: left; border: 1px solid #e2e8f0; margin-bottom: 20px; }
        .codela-sc-result-row { display: flex; justify-content: space-between; font-size: 14px; margin-bottom: 8px; }
        .codela-sc-result-row:last-child { margin-bottom: 0; }
        .codela-sc-result-row span { color: #64748b; }
        .codela-sc-result-row strong { color: #0f172a; font-family: ui-monospace, SFMono-Regular, monospace; }<?php } )  ); ?>

        <div class="codela-sc-track-wrap">
            <div class="codela-sc-card">
                <?php if ( $data ) : ?>
                    <div class="codela-sc-result">
                        <div class="codela-sc-result-icon">
                            <svg viewBox="0 0 24 24" width="32" height="32" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        </div>
                        <div class="codela-sc-result-title"><?php esc_html_e( 'Your order is on the way!', 'codela-commerce-toolkit' ); ?></div>
                        <div class="codela-sc-result-box">
                            <div class="codela-sc-result-row"><span><?php esc_html_e( 'Carrier:', 'codela-commerce-toolkit' ); ?></span> <strong><?php echo esc_html( $data['carrier_label'] ); ?></strong></div>
                            <div class="codela-sc-result-row"><span><?php esc_html_e( 'Tracking Number:', 'codela-commerce-toolkit' ); ?></span> <strong><?php echo esc_html( $data['tracking_no'] ); ?></strong></div>
                            <?php if ( $data['date'] ) : ?>
                                <div class="codela-sc-result-row"><span><?php esc_html_e( 'Ship Date:', 'codela-commerce-toolkit' ); ?></span> <strong><?php echo esc_html( wp_date('d.m.Y', $data['date']) ); ?></strong></div>
                            <?php endif; ?>
                        </div>
                        <?php if ( $data['track_url'] ) : ?>
                            <a href="<?php echo esc_url( $data['track_url'] ); ?>" target="_blank" rel="noopener" class="codela-sc-btn">
                                <?php esc_html_e( 'View Tracking Details', 'codela-commerce-toolkit' ); ?>
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                            </a>
                        <?php endif; ?>
                        <a href="" style="display:inline-block; margin-top:16px; font-size:13px; color:#64748b; text-decoration:none; font-weight:500;">&larr; <?php esc_html_e( 'Run Another Query', 'codela-commerce-toolkit' ); ?></a>
                    </div>
                <?php else : ?>
                    <h3 class="codela-sc-title"><?php esc_html_e( 'Track Your Order', 'codela-commerce-toolkit' ); ?></h3>
                    <p class="codela-sc-desc"><?php esc_html_e( 'Enter your order number and email address to track your shipment.', 'codela-commerce-toolkit' ); ?></p>
                    <?php if ( $error ) : ?>
                        <div class="codela-sc-alert error">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                            <div><?php echo esc_html( $error ); ?></div>
                        </div>
                    <?php endif; ?>
                    <form method="post" action="">
                        <?php wp_nonce_field( 'codela_track_nonce' ); ?>
                        <div class="codela-sc-form-group">
                            <label><?php esc_html_e( 'Order Number', 'codela-commerce-toolkit' ); ?></label>
                            <input type="text" name="track_order_id" class="codela-sc-input" placeholder="<?php esc_attr_e( 'e.g. 12345 or #12345', 'codela-commerce-toolkit' ); ?>" value="<?php echo esc_attr( $track_order_value ); ?>" required>
                        </div>
                        <div class="codela-sc-form-group">
                            <label><?php esc_html_e( 'Email Address', 'codela-commerce-toolkit' ); ?></label>
                            <input type="email" name="track_email" class="codela-sc-input" placeholder="<?php esc_attr_e( 'Email used for the order', 'codela-commerce-toolkit' ); ?>" value="<?php echo esc_attr( $track_email_value ); ?>" required>
                        </div>
                        <button type="submit" name="codela_track_submit" value="1" class="codela-sc-btn">
                            <?php esc_html_e( 'Search', 'codela-commerce-toolkit' ); ?>
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <?php
        } );
    }

    public function add_email_tracking_info( $order, $sent_to_admin, $plain_text, $email ) {
        if ( $sent_to_admin ) return;
        $s = $this->get_settings();
        if ( empty( $s['show_in_email'] ) ) return;

        $email_id = is_object( $email ) && isset( $email->id ) ? sanitize_key( (string) $email->id ) : '';
        if ( '' !== $email_id && ! in_array( $email_id, [ 'customer_kargoda_order', 'customer_completed_order' ], true ) ) {
            return;
        }

        $order_id = $order->get_id();
        $carrier  = (string) self::get_order_meta_value( $order, self::META_CARRIER );
        $tracking = (string) self::get_order_meta_value( $order, self::META_TRACKING );

        if ( empty( $carrier ) || empty( $tracking ) ) return;

        $carriers = self::carriers();
        $c_label  = $carriers[ $carrier ]['label'] ?? ucfirst( $carrier );
        $url      = self::get_track_url( $carrier, $tracking );

        if ( $plain_text ) {
            echo "\n========================================\n";
            echo esc_html__( 'SHIPMENT INFORMATION', 'codela-commerce-toolkit' ) . "\n";
            echo esc_html__( 'Carrier: ', 'codela-commerce-toolkit' ) . esc_html( $c_label ) . "\n";
            echo esc_html__( 'Tracking No: ', 'codela-commerce-toolkit' ) . esc_html( $tracking ) . "\n";
            if ( $url ) echo esc_html__( 'Tracking link: ', 'codela-commerce-toolkit' ) . esc_url( $url ) . "\n";
            echo "========================================\n\n";
        } else {
            echo '<div style="margin-bottom: 40px; background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px;">';
            echo '<h2 style="color: #0f172a; margin-top: 0; margin-bottom: 15px; font-size: 18px; border-bottom: 1px solid #e2e8f0; padding-bottom: 10px;">' . esc_html__( 'Shipment Information', 'codela-commerce-toolkit' ) . '</h2>';
            echo '<ul style="list-style: none; padding: 0; margin: 0; font-size: 14px; color: #475569;">';
            echo '<li style="margin-bottom: 8px;"><strong>' . esc_html__( 'Carrier:', 'codela-commerce-toolkit' ) . '</strong> ' . esc_html( $c_label ) . '</li>';
            echo '<li style="margin-bottom: 8px;"><strong>' . esc_html__( 'Tracking No:', 'codela-commerce-toolkit' ) . '</strong> ' . esc_html( $tracking ) . '</li>';
            if ( $url ) {
                echo '<li style="margin-top: 15px;"><a href="' . esc_url( $url ) . '" style="display: inline-block; background-color: #007aff; color: #ffffff; text-decoration: none; padding: 10px 16px; border-radius: 8px; font-weight: bold;">' . esc_html__( 'Track My Shipment', 'codela-commerce-toolkit' ) . '</a></li>';
            }
            echo '</ul>';
            echo '</div>';
        }
    }

    public function add_order_meta_box() {
        \Codela\Includes\AdminOrderPanel::register_section(
            'cargo',
            static fn() => __( 'Shipment Tracking', 'codela-commerce-toolkit' ),
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13" rx="2"/><path d="M16 8h4l3 5v4h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>',
            10,
            [ $this, 'render_order_meta_box' ]
        );
    }

    public function render_order_meta_box( $post_or_order ) {
        $order_id = $post_or_order instanceof \WP_Post
            ? $post_or_order->ID
            : ( method_exists( $post_or_order, 'get_id' ) ? $post_or_order->get_id() : (int)($post_or_order->ID ?? 0) );
        $order_id = absint( $order_id );

        $order    = function_exists('wc_get_order') ? wc_get_order( $order_id ) : null;
        $status   = $order ? $order->get_status() : '';
        $s_label  = function_exists( 'codela_get_wc_order_status_name_safe' ) ? codela_get_wc_order_status_name_safe( $status ) : $status;
        
        $carrier  = (string) self::get_order_meta_value( $order, self::META_CARRIER );
        $tracking = (string) self::get_order_meta_value( $order, self::META_TRACKING );
        $carriers = self::carriers();
        
        $track_url        = ( $carrier && $tracking ) ? self::get_track_url( $carrier, $tracking ) : '';
        $nonce_ajax       = wp_create_nonce( 'codela_cargo_ajax' );
        $all_builtin_carriers = self::builtin_carriers();
        $builtin_carriers = self::builtin_carriers_for_current_region();
        if ( $carrier && isset( $all_builtin_carriers[ $carrier ] ) && ! isset( $builtin_carriers[ $carrier ] ) ) {
            $builtin_carriers[ $carrier ] = $all_builtin_carriers[ $carrier ];
        }
        $custom_carriers  = self::custom_carriers_from_settings( $this->get_settings() );

        $banner_class = '';
        $icon_svg     = '<circle cx="12" cy="12" r="10"/><polyline points="12 8 12 12 14 14"/>'; 
        $banner_title = __( 'Awaiting Shipment', 'codela-commerce-toolkit' );

        if ( $tracking ) {
            if ( $status === 'completed' ) {
                $banner_title = __( 'Delivered', 'codela-commerce-toolkit' );
                $banner_class = 'is-delivered';
                $icon_svg     = '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>';
            } elseif ( in_array( $status, ['shipped', 'kargoda'], true ) ) {
                $banner_title = __( 'Shipped', 'codela-commerce-toolkit' );
                $banner_class = 'is-shipped';
                $icon_svg     = '<rect x="1" y="3" width="15" height="13" rx="2"/><path d="M16 8h4l3 5v4h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>';
            } elseif ( $status === 'processing' ) {
                $banner_title = __( 'Preparing Shipment', 'codela-commerce-toolkit' );
                $banner_class = 'is-processing';
                $icon_svg     = '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>';
            } else {
                $banner_title = $s_label;
                $banner_class = 'is-active';
                $icon_svg     = '<rect x="1" y="3" width="15" height="13" rx="2"/><path d="M16 8h4l3 5v4h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>';
            }
        }

        wp_nonce_field( 'codela_save_cargo_meta', 'codela_cargo_nonce' );
        ?>
        
        <?php codela_enqueue_inline_style( 'codela-inline-style-63f9b9b79e', codela_capture_output( static function() { ?>.cdl-cargo-widget { display: flex; flex-direction: column; gap: 14px; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
            .cdl-cargo-banner { display: flex; align-items: center; gap: 10px; padding: 12px 14px; border-radius: 10px; background: rgba(0,0,0,0.03); border: 1px solid rgba(0,0,0,0.05); }
            
            .cdl-cargo-banner.is-shipped { background: #eff6ff; border-color: #bfdbfe; color: #1d4ed8; }
            .cdl-cargo-banner.is-shipped .cdl-cargo-banner-icon { background: #dbeafe; color: #2563eb; }
            .cdl-cargo-banner.is-delivered { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
            .cdl-cargo-banner.is-delivered .cdl-cargo-banner-icon { background: #dcfce7; color: #22c55e; }
            .cdl-cargo-banner.is-processing { background: #fffbeb; border-color: #fde68a; color: #92400e; }
            .cdl-cargo-banner.is-processing .cdl-cargo-banner-icon { background: #fef3c7; color: #d97706; }
            .cdl-cargo-banner.is-active { background: #f8fafc; border-color: #cbd5e1; color: #334155; }
            .cdl-cargo-banner.is-active .cdl-cargo-banner-icon { background: #e2e8f0; color: #475569; }

            .cdl-cargo-banner-icon { display: flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 8px; background: rgba(0,0,0,0.06); color: #64748b; }
            .cdl-cargo-banner-text { display: flex; flex-direction: column; }
            .cdl-cargo-banner-title { font-size: 13px; font-weight: 700; line-height: 1.2; }
            .cdl-cargo-banner-sub { font-size: 11px; opacity: 0.7; margin-top: 2px; }
            .cdl-cargo-btn-group { display: flex; gap: 8px; }
            .cdl-cargo-btn-main { flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 8px; background: #0866fe; color: #fff !important; border: none; border-radius: 8px; padding: 10px; font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.2s; box-shadow: 0 2px 4px rgba(8,102,254,0.2); }
            .cdl-cargo-btn-main:hover { background: #0759ef; box-shadow: 0 4px 8px rgba(8,102,254,0.3); transform: translateY(-1px); }
            .cdl-cargo-btn-main:active { transform: translateY(0); }
            .cdl-cargo-btn-link { display: inline-flex; align-items: center; justify-content: center; background: rgba(0,0,0,0.04); color: #0f172a !important; border: 1px solid rgba(0,0,0,0.05); border-radius: 8px; padding: 0 12px; transition: all 0.2s; text-decoration: none !important; }
            .cdl-cargo-btn-link:hover { background: rgba(0,0,0,0.08); }
            .cdl-cargo-msg { font-size: 11px; font-weight: 600; text-align: center; opacity: 0; transition: opacity 0.2s; height: 14px; }
            .cdl-cargo-msg.is-visible { opacity: 1; }
            @keyframes cdlSpin { 100% { transform: rotate(360deg); } }
            .cdl-is-loading svg { animation: cdlSpin 1s linear infinite; }

            .cdl-cargo-input-group { display: flex; flex-direction: column; gap: 8px; width: 100%; }
            .cdl-cargo-input-group select, 
            .cdl-cargo-input-group input[type="text"] { width: 100%; padding: 0 12px; height: 38px; border: 1px solid #8c8f94; border-radius: 8px; background: #fff; color: #1d2327; font-size: 12px; font-weight: 600; box-sizing: border-box; transition: border-color 0.2s, box-shadow 0.2s; outline: none; }
            .cdl-cargo-input-group select:focus, 
            .cdl-cargo-input-group input[type="text"]:focus { background: #fff; border-color: #0866fe; box-shadow: 0 0 0 2px rgba(8,102,254,0.2); }<?php } )  ); ?>

        <div
            class="cdl-cargo-widget"
            id="cdl-cargo-wrap-<?php echo esc_attr( $order_id ); ?>"
            data-card-summary="<?php echo esc_attr( $banner_title ); ?>"
            data-needs-attention="<?php echo esc_attr( in_array( $banner_class, [ '', 'is-processing' ], true ) ? '1' : '0' ); ?>"
        >
            
            <div class="cdl-cargo-banner <?php echo esc_attr( $banner_class ); ?>" id="cdl-cargo-banner-<?php echo esc_attr( $order_id ); ?>">
                <div class="cdl-cargo-banner-icon">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <?php echo wp_kses( (string) $icon_svg, codela_get_svg_kses_allowed() ); ?>
                    </svg>
                </div>
                <div class="cdl-cargo-banner-text">
                    <span class="cdl-cargo-banner-title">
                        <?php echo esc_html( $banner_title ); ?>
                    </span>
                    <span class="cdl-cargo-banner-sub">
                        <?php if ( $tracking ) : ?>
                            <?php echo esc_html( $carriers[ $carrier ]['label'] ?? $carrier ); ?> &bull; <?php echo esc_html( $tracking ); ?>
                        <?php else : ?>
                            <?php esc_html_e( 'No tracking information entered yet.', 'codela-commerce-toolkit' ); ?>
                        <?php endif; ?>
                    </span>
                </div>
            </div>

            <div class="cdl-cargo-input-group">
                <select id="cdl-cargo-carrier-<?php echo esc_attr( $order_id ); ?>" name="codela_cargo_carrier">
                    <option value=""><?php esc_html_e( 'Select Carrier...', 'codela-commerce-toolkit' ); ?></option>
                    <?php if ( ! empty( $builtin_carriers ) ) : ?>
                    <optgroup label="<?php esc_attr_e( 'Built-in Carriers', 'codela-commerce-toolkit' ); ?>">
                        <?php foreach ( $builtin_carriers as $key => $cr ) : ?>
                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $carrier, $key ); ?>><?php echo esc_html( $cr['label'] ); ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endif; ?>
                    <?php if ( ! empty( $custom_carriers ) ) : ?>
                    <optgroup label="<?php esc_attr_e( 'Custom Carriers', 'codela-commerce-toolkit' ); ?>">
                        <?php foreach ( $custom_carriers as $key => $cr ) : ?>
                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $carrier, $key ); ?>><?php echo esc_html( $cr['label'] ); ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endif; ?>
                </select>
                
                <input type="text" id="cdl-cargo-track-<?php echo esc_attr( $order_id ); ?>" name="codela_cargo_tracking" value="<?php echo esc_attr( $tracking ); ?>" placeholder="<?php esc_attr_e( 'Tracking Number (e.g. 91234567890)', 'codela-commerce-toolkit' ); ?>">
            </div>

            <div class="cdl-cargo-btn-group">
                <button type="button" class="cdl-cargo-btn-main" id="cdl-cargo-save-btn-<?php echo esc_attr( $order_id ); ?>">
                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                    <span><?php esc_html_e( 'Save Shipment', 'codela-commerce-toolkit' ); ?></span>
                </button>
                
                <a href="<?php echo esc_url( $track_url ?: '#' ); ?>" target="_blank" rel="noopener" class="cdl-cargo-btn-link" id="cdl-cargo-link-<?php echo esc_attr( $order_id ); ?>" style="display: <?php echo esc_attr( $track_url ? 'inline-flex' : 'none' ); ?>;" title="<?php esc_attr_e( 'Open Tracking Link', 'codela-commerce-toolkit' ); ?>">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                </a>
            </div>

            <div id="cdl-cargo-msg-<?php echo esc_attr( $order_id ); ?>" class="cdl-cargo-msg"></div>
        </div>

        <?php codela_enqueue_inline_script( 'codela-inline-script-d768ed7cee', codela_capture_output( function() use ( $nonce_ajax, $order_id ) { ?>(function(){
            function initCargoSaveButton() {
            var btn = document.getElementById('cdl-cargo-save-btn-<?php echo esc_js( (string) $order_id ); ?>');
            if (!btn || btn.dataset.cdlCargoSaveBound === '1') return;
            btn.dataset.cdlCargoSaveBound = '1';

            btn.addEventListener('click', function() {
                var selectEl = document.getElementById('cdl-cargo-carrier-<?php echo esc_js( (string) $order_id ); ?>');
                var carrier = selectEl.value;
                var track   = document.getElementById('cdl-cargo-track-<?php echo esc_js( (string) $order_id ); ?>').value.trim();
                var msg     = document.getElementById('cdl-cargo-msg-<?php echo esc_js( (string) $order_id ); ?>');
                var linkBtn = document.getElementById('cdl-cargo-link-<?php echo esc_js( (string) $order_id ); ?>');
                var banner  = document.getElementById('cdl-cargo-banner-<?php echo esc_js( (string) $order_id ); ?>');
                var bTitle  = banner.querySelector('.cdl-cargo-banner-title');
                var bSub    = banner.querySelector('.cdl-cargo-banner-sub');
                
                var carrierText = selectEl.options[selectEl.selectedIndex] ? selectEl.options[selectEl.selectedIndex].text : '';

                if (!carrier && track) {
                    msg.textContent = <?php echo wp_json_encode( __( 'Please select a shipping carrier.', 'codela-commerce-toolkit' ) ); ?>;
                    msg.style.color = '#ef4444';
                    msg.classList.add('is-visible');
                    setTimeout(function(){ msg.classList.remove('is-visible'); }, 3000);
                    return;
                }

                var originalIcon = btn.innerHTML;
                btn.classList.add('cdl-is-loading');
                btn.innerHTML = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="12" y1="2" x2="12" y2="6"></line><line x1="12" y1="18" x2="12" y2="22"></line><line x1="4.93" y1="4.93" x2="7.76" y2="7.76"></line><line x1="16.24" y1="16.24" x2="19.07" y2="19.07"></line><line x1="2" y1="12" x2="6" y2="12"></line><line x1="18" y1="12" x2="22" y2="12"></line><line x1="4.93" y1="19.07" x2="7.76" y2="16.24"></line><line x1="16.24" y1="7.76" x2="19.07" y2="4.93"></line></svg> <span><?php echo esc_js( __( 'Saving...', 'codela-commerce-toolkit' ) ); ?></span>';

                var fd = new FormData();
                fd.append('action', 'codela_cargo_save_inline');
                fd.append('nonce', '<?php echo esc_js($nonce_ajax); ?>');
                fd.append('order_id', '<?php echo esc_js($order_id); ?>');
                fd.append('carrier', carrier);
                fd.append('tracking', track);

                fetch('<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>', { method: 'POST', body: fd })
                    .then(function(r){ return r.json(); })
                    .then(function(d){
                        btn.classList.remove('cdl-is-loading');
                        btn.innerHTML = originalIcon;

                        if (d.success) {
                            msg.textContent = <?php echo wp_json_encode( __( 'Saved successfully.', 'codela-commerce-toolkit' ) ); ?>;
                            msg.style.color = '#10b981';
                            msg.classList.add('is-visible');
                            
                            if (d.data && d.data.dynamic_title) {
                                banner.className = 'cdl-cargo-banner ' + d.data.dynamic_class;
                                bTitle.textContent = d.data.dynamic_title;
                                banner.querySelector('.cdl-cargo-banner-icon').innerHTML = d.data.dynamic_icon;
                            }

                            if (track && carrier) {
                                bSub.textContent = carrierText + ' \u2022 ' + track;
                            } else {
                                bSub.textContent = <?php echo wp_json_encode( __( 'No tracking information entered yet.', 'codela-commerce-toolkit' ) ); ?>;
                            }

                            if (d.data && d.data.track_url) {
                                linkBtn.href = d.data.track_url;
                                linkBtn.style.display = 'inline-flex';
                            } else {
                                linkBtn.style.display = 'none';
                            }

                            setTimeout(function(){ msg.classList.remove('is-visible'); }, 3000);
                        } else {
                            msg.textContent = <?php echo wp_json_encode( __( 'Error:', 'codela-commerce-toolkit' ) ); ?> + ' ' + (d.data || <?php echo wp_json_encode( __( 'Could not be saved.', 'codela-commerce-toolkit' ) ); ?>);
                            msg.style.color = '#ef4444';
                            msg.classList.add('is-visible');
                            setTimeout(function(){ msg.classList.remove('is-visible'); }, 3000);
                        }
                    })
                    .catch(function() {
                        btn.classList.remove('cdl-is-loading');
                        btn.innerHTML = originalIcon;
                        msg.textContent = <?php echo wp_json_encode( __( 'Connection error.', 'codela-commerce-toolkit' ) ); ?>;
                        msg.style.color = '#ef4444';
                        msg.classList.add('is-visible');
                        setTimeout(function(){ msg.classList.remove('is-visible'); }, 3000);
                    });
            });
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initCargoSaveButton, { once: true });
            } else {
                initCargoSaveButton();
            }
        })();<?php } )  ); ?>
        <?php
    }

    public function save_order_meta_box( $order_id, $post = null ) {
        $order_id = absint( $order_id );
        if ( ! $order_id ) return;

        $cargo_nonce = isset( $_POST['codela_cargo_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['codela_cargo_nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $cargo_nonce, 'codela_save_cargo_meta' ) ) return;
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
        if ( ! current_user_can( 'edit_shop_order', $order_id ) && ! current_user_can( 'edit_post', $order_id ) ) return;

        $new_carrier  = sanitize_key( wp_unslash( $_POST['codela_cargo_carrier'] ?? '' ) );
        $new_tracking = sanitize_text_field( wp_unslash( $_POST['codela_cargo_tracking'] ?? '' ) );

        // Manual order edits only save tracking data. Shipment notifications are
        // handled by the configured order-status notification automations.
        $this->update_tracking_info( $order_id, $new_carrier, $new_tracking, false );
    }

    public function update_tracking_info( $order_id, $carrier, $tracking, $notify = false ) {
        $order = function_exists('wc_get_order') ? wc_get_order( $order_id ) : null;
        if ( ! $order ) return false;

        $order_id     = $order->get_id();
        $old_tracking = (string) self::get_order_meta_value( $order, self::META_TRACKING );
        
        self::update_order_meta_value( $order, self::META_CARRIER, $carrier );
        self::update_order_meta_value( $order, self::META_TRACKING, $tracking );

        if ( $tracking && $tracking !== $old_tracking ) {
            self::update_order_meta_value( $order, self::META_DATE, time() );
        }

        $carrier_label = '';
        $carriers      = self::carriers();
        if ( ! empty( $carrier ) ) {
            $carrier_label = $carriers[ $carrier ]['label'] ?? ucfirst( str_replace( '-', ' ', $carrier ) );
        }

        if ( function_exists( 'codela_log' ) ) {
            if ( ! empty( $tracking ) ) {
                codela_log( 'cargo', 'tracking_saved', $order_id, [
                    'title'        => __( 'Shipment tracking updated', 'codela-commerce-toolkit' ),
                    /* translators: 1: order ID, 2: optional carrier label in parentheses. */
                    'message'      => sprintf( __( 'Tracking information saved for order #%1$d%2$s.', 'codela-commerce-toolkit' ), $order_id, $carrier_label ? ' (' . $carrier_label . ')' : '' ),
                    'order_id'     => $order_id,
                    'severity'     => 'info',
                    'category'     => 'order',
                    'needs_action' => 0,
                    'status'       => 'tracking_saved',
                    'admin_url'    => codela_get_brain_tab_url( 'cargo-tracking' ),
                ] );

            }
        }

        if ( ! empty( $tracking ) && function_exists( 'codela_webhooks_dispatch' ) ) {
            codela_webhooks_dispatch( 'cargo.tracking_saved', [
                'order' => [
                    'id'     => $order_id,
                    'number' => $order->get_order_number(),
                    'status' => $order->get_status(),
                ],
                'shipment' => [
                    'carrier'         => $carrier,
                    'carrier_label'   => $carrier_label,
                    'tracking_no'     => $tracking,
                    'notify_customer' => (bool) $notify,
                ],
            ] );
        }

        if ( $tracking ) {
            $s = $this->get_settings();
            if ( ! empty( $s['auto_status'] ) ) {
                $tgt = self::normalize_order_status_setting( (string) $s['auto_status'] );
                $cur = $order->get_status();
                if ( '' !== $tgt && $cur !== $tgt ) {
                    $order->update_status( $tgt, __( 'Status automatically updated because a tracking number was added.', 'codela-commerce-toolkit' ), true );
                }
            }
        }
        
        if ( $notify && $tracking ) {
            $already      = (string) self::get_order_meta_value( $order, self::META_NOTIFIED );
            $old_tracking = (string) self::get_order_meta_value( $order, self::META_PREV );
            $history      = self::get_notification_history( $order );
            $history_hash = self::notification_history_hash( (string) $carrier, (string) $tracking );
            
            if ( ! in_array( $history_hash, $history, true ) && ( $already !== 'yes' || $old_tracking !== $tracking ) ) {
                $this->send_notifications( $order_id, $carrier, $tracking );
                $history[] = $history_hash;
                self::update_order_meta_value( $order, self::META_NOTIFIED, 'yes' );
                self::update_order_meta_value( $order, self::META_PREV, $tracking );
                self::update_order_meta_value( $order, self::META_HISTORY, array_values( array_unique( $history ) ) );
            }
        }

        $order->save();
        delete_transient( 'codela_cargo_stats_cache' );

        return true;
    }

    private function clear_tracking_info( int $order_id ) {
        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
        if ( ! $order ) {
            return new \WP_Error( 'cargo_tracking_clear_order_not_found', __( 'The linked order could not be found for the cargo tracking clear action.', 'codela-commerce-toolkit' ) );
        }

        $existing_carrier  = (string) self::get_order_meta_value( $order, self::META_CARRIER );
        $existing_tracking = (string) self::get_order_meta_value( $order, self::META_TRACKING );

        if ( '' === $existing_carrier && '' === $existing_tracking ) {
            return new \WP_Error( 'cargo_tracking_clear_empty', __( 'The linked order does not currently have saved tracking information.', 'codela-commerce-toolkit' ) );
        }

        self::delete_order_meta_value( $order, self::META_CARRIER );
        self::delete_order_meta_value( $order, self::META_TRACKING );
        self::delete_order_meta_value( $order, self::META_DATE );
        $order->save();
        delete_transient( 'codela_cargo_stats_cache' );

        if ( method_exists( $order, 'add_order_note' ) ) {
            $order->add_order_note( __( 'Codela Cargo Tracking: shipment tracking cleared by canvas automation.', 'codela-commerce-toolkit' ) );
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'cargo', 'tracking_cleared', $order_id, [
                'title'        => __( 'Shipment tracking cleared', 'codela-commerce-toolkit' ),
                'message'      => sprintf(
                    /* translators: %d: order ID. */
                    __( 'Tracking information cleared for order #%d.', 'codela-commerce-toolkit' ),
                    $order_id
                ),
                'order_id'     => $order_id,
                'severity'     => 'info',
                'category'     => 'order',
                'needs_action' => 0,
                'status'       => 'tracking_cleared',
                'admin_url'    => codela_get_brain_tab_url( 'cargo-tracking' ),
                'shipment'     => [
                    'carrier'     => $existing_carrier,
                    'tracking_no' => $existing_tracking,
                ],
            ] );
        }

        return true;
    }

    public function handle_canvas_tracking_update_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );
        $carrier       = sanitize_key( (string) ( $node['carrier'] ?? '' ) );
        $tracking_no   = sanitize_text_field( (string) ( $node['tracking_no'] ?? '' ) );
        $notify        = ! empty( $node['notify_customer'] );
        $carrier_map   = self::carriers();

        if ( $order_id <= 0 || '' === $carrier || '' === $tracking_no ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Tracking action requires an order payload, carrier and tracking number.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        if ( ! isset( $carrier_map[ $carrier ] ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Tracking action carrier is not recognized by the cargo tracking module.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->update_tracking_info( $order_id, $carrier, $tracking_no, $notify );

        if ( ! $result ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Tracking information could not be saved for this order.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: 1: carrier slug, 2: tracking number */
                __( 'Tracking saved: %1$s / %2$s', 'codela-commerce-toolkit' ),
                $carrier,
                $tracking_no
            ),
            200
        );
    }

    public function handle_canvas_tracking_clear_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                __( 'Clear tracking action requires an order payload.', 'codela-commerce-toolkit' ),
                0
            );
            return;
        }

        $result = $this->clear_tracking_info( $order_id );

        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log(
                $node,
                $event,
                'failed',
                $result->get_error_message(),
                0
            );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: %d: order ID. */
                __( 'Tracking information cleared for order #%d.', 'codela-commerce-toolkit' ),
                $order_id
            ),
            200
        );
    }

    private function send_tracking_notification_now( int $order_id ) {
        $order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
        if ( ! $order ) {
            return new \WP_Error( 'cargo_tracking_notify_order_not_found', __( 'The linked order could not be found for the tracking notification action.', 'codela-commerce-toolkit' ) );
        }

        $carrier  = (string) self::get_order_meta_value( $order, self::META_CARRIER );
        $tracking = (string) self::get_order_meta_value( $order, self::META_TRACKING );

        if ( '' === $carrier || '' === $tracking ) {
            return new \WP_Error( 'cargo_tracking_notify_missing_tracking', __( 'The linked order does not have saved tracking information yet.', 'codela-commerce-toolkit' ) );
        }

        $s = $this->get_settings();
        $has_whatsapp = ! empty( $s['notify_whatsapp'] ) && ! empty( $s['whatsapp_msg'] ) && class_exists( '\\Codela\\Modules\\Notifications\\Module' ) && (bool) $order->get_billing_phone();
        $has_sms      = ! empty( $s['notify_sms'] ) && ! empty( $s['sms_msg'] ) && class_exists( '\\Codela\\Modules\\Notifications\\Module' ) && (bool) $order->get_billing_phone();

        if ( ! $has_whatsapp && ! $has_sms ) {
            return new \WP_Error( 'cargo_tracking_notify_channels_unavailable', __( 'No usable shipment notification channel is enabled for the linked order.', 'codela-commerce-toolkit' ) );
        }

        $this->send_notifications( $order_id, $carrier, $tracking );

        if ( method_exists( $order, 'add_order_note' ) ) {
            $order->add_order_note( __( 'Codela Cargo Tracking: saved tracking notification re-sent by canvas automation.', 'codela-commerce-toolkit' ) );
        }

        return [
            'carrier'  => $carrier,
            'tracking' => $tracking,
        ];
    }

    public function handle_canvas_tracking_notify_now_action( array $node, string $event, array $payload ) : void {
        $event_payload = is_array( $payload['payload'] ?? null ) ? $payload['payload'] : $payload;
        $order_payload = is_array( $event_payload['order'] ?? null ) ? $event_payload['order'] : [];
        $order_id      = absint( $order_payload['id'] ?? 0 );

        if ( $order_id <= 0 ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', __( 'Tracking notification action requires an order payload.', 'codela-commerce-toolkit' ), 0 );
            return;
        }

        $result = $this->send_tracking_notification_now( $order_id );
        if ( is_wp_error( $result ) ) {
            \Codela\Modules\Webhooks\Module::record_bridge_action_log( $node, $event, 'failed', $result->get_error_message(), 0 );
            return;
        }

        \Codela\Modules\Webhooks\Module::record_bridge_action_log(
            $node,
            $event,
            'success',
            sprintf(
                /* translators: 1: carrier name or slug, 2: tracking number. */
                __( 'Tracking notification re-sent for %1$s / %2$s.', 'codela-commerce-toolkit' ),
                (string) ( $result['carrier'] ?? '' ),
                (string) ( $result['tracking'] ?? '' )
            ),
            200
        );
    }

    private function normalize_phone_for_notification( string $phone, array $settings ): string {
        $phone = trim( $phone );
        if ( '' === $phone ) {
            return '';
        }

        $digits = preg_replace( '/\D+/', '', $phone );
        if ( ! is_string( $digits ) || '' === $digits ) {
            return '';
        }

        if ( strpos( $phone, '+' ) === 0 ) {
            return '+' . $digits;
        }

        $country_code = preg_replace( '/\D+/', '', (string) ( $settings['wa_default_code'] ?? $settings['wa_default_country'] ?? '90' ) );
        $country_code = is_string( $country_code ) && '' !== $country_code ? $country_code : '90';

        if ( strpos( $digits, '00' ) === 0 ) {
            return '+' . substr( $digits, 2 );
        }

        if ( '90' === $country_code && strlen( $digits ) === 11 && strpos( $digits, '0' ) === 0 ) {
            return '+90' . substr( $digits, 1 );
        }

        if ( '90' === $country_code && strlen( $digits ) === 10 && strpos( $digits, '5' ) === 0 ) {
            return '+90' . $digits;
        }

        if ( strpos( $digits, $country_code ) === 0 ) {
            return '+' . $digits;
        }

        return '+' . $country_code . $digits;
    }

    private function send_notifications( $order_id, $carrier, $tracking ) {
        $s     = $this->get_settings();
        $order = wc_get_order( $order_id );
        if ( ! $order ) return;

        $c_list = self::carriers();
        $c_name = $c_list[ $carrier ]['label'] ?? ucfirst($carrier);
        $url    = self::get_track_url( $carrier, $tracking );

        $vars = [
            '{order_id}'           => $order->get_order_number(),
            '{billing_first_name}' => $order->get_billing_first_name(),
            '{billing_last_name}'  => $order->get_billing_last_name(),
            '{carrier_name}'       => $c_name,
            '{carrier}'            => $c_name,
            '{tracking_no}'        => $tracking,
            '{tracking_number}'    => $tracking,
            '{tracking_url}'       => $url,
            '{shop_name}'          => get_bloginfo('name'),
            '{site_name}'          => get_bloginfo('name'),
            '{customer_name}'      => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
        ];
        $recipient_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
        $event_base     = 'cargo_tracking_' . (int) $order_id . '_' . md5( $carrier . '|' . $tracking );

        if ( ! empty( $s['notify_whatsapp'] ) && ! empty( $s['whatsapp_msg'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $phone = $this->normalize_phone_for_notification( (string) $order->get_billing_phone(), $s );
            if ( $phone ) {
                $wa_result = \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'whatsapp',
                    'to'             => $phone,
                    'message'        => strtr( $s['whatsapp_msg'], $vars ),
                    'source'         => 'cargo-tracking',
                    'order_id'       => (int) $order_id,
                    'recipient_type' => 'customer',
                    'recipient_name' => $recipient_name,
                    'event_id'       => $event_base . '_whatsapp',
                ] );
                if ( class_exists( '\Codela\Modules\Webhooks\Module' ) ) {
                    $wa_ok = $wa_result === true || $wa_result === 'queued';
                    \Codela\Modules\Webhooks\Module::record_managed_delivery_log(
                        'cargo.tracking_saved',
                        'whatsapp',
                        $wa_ok ? 'success' : 'failed',
                        $wa_ok ? __( 'Tracking WhatsApp sent.', 'codela-commerce-toolkit' ) : ( is_string( $wa_result ) ? $wa_result : __( 'WhatsApp delivery failed.', 'codela-commerce-toolkit' ) ),
                        $wa_ok ? 200 : 0
                    );
                }
            }
        }

        if ( ! empty( $s['notify_sms'] ) && ! empty( $s['sms_msg'] ) && class_exists( '\Codela\Modules\Notifications\Module' ) ) {
            $phone = $this->normalize_phone_for_notification( (string) $order->get_billing_phone(), $s );
            if ( $phone ) {
                $sms_result = \Codela\Modules\Notifications\Module::notify( [
                    'channel'        => 'sms',
                    'to'             => $phone,
                    'message'        => strtr( $s['sms_msg'], $vars ),
                    'source'         => 'cargo-tracking',
                    'order_id'       => (int) $order_id,
                    'recipient_type' => 'customer',
                    'recipient_name' => $recipient_name,
                    'event_id'       => $event_base . '_sms',
                ] );
                if ( class_exists( '\Codela\Modules\Webhooks\Module' ) ) {
                    $sms_ok = $sms_result === true || $sms_result === 'queued';
                    \Codela\Modules\Webhooks\Module::record_managed_delivery_log(
                        'cargo.tracking_saved',
                        'sms',
                        $sms_ok ? 'success' : 'failed',
                        $sms_ok ? __( 'Tracking SMS sent.', 'codela-commerce-toolkit' ) : ( is_string( $sms_result ) ? $sms_result : __( 'SMS delivery failed.', 'codela-commerce-toolkit' ) ),
                        $sms_ok ? 200 : 0
                    );
                }
            }
        }

        if ( function_exists( 'codela_log' ) ) {
            codela_log( 'cargo', 'notify_sent', $order_id, [ 'carrier' => $carrier, 'tracking' => $tracking ] );
        }
    }

    public function get_cargo_orders( $limit = 50, $offset = 0, array $extra_args = [] ) {
        if ( ! function_exists('wc_get_orders') ) return [];
        $args = array_merge( [
            'limit'  => $limit,
            'status' => [ 'pending', 'processing', 'on-hold', 'completed', 'shipped', 'kargoda' ],
            'return' => 'objects',
        ], $extra_args );
        if ( $offset > 0 ) {
            $args['offset'] = $offset;
        }
        $orders = wc_get_orders( $args );
        $res = [];
        foreach ( $orders as $o ) {
            if ( ! ( $o instanceof \WC_Order ) ) continue;
            $id = $o->get_id();
            
            $c_date = self::get_order_meta_value( $o, self::META_DATE );
            $cargo_date = $c_date ? wp_date('d.m.Y H:i', (int)$c_date) : '';
            
            $total      = wp_strip_all_tags( wc_price( $o->get_total(), ['currency' => $o->get_currency()] ) );
            $created_at = $o->get_date_created();
            $created_ts = $created_at ? $created_at->getTimestamp() : 0;

            $status       = $o->get_status();
            $status_label = function_exists( 'codela_get_wc_order_status_name_safe' ) ? codela_get_wc_order_status_name_safe( $status ) : $status;
            $locale       = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
            if ( strpos( (string) $locale, 'tr_' ) === 0 && in_array( $status, [ 'shipped', 'kargoda' ], true ) ) {
                $status_label = __( 'Shipped', 'codela-commerce-toolkit' );
            }
            $cargo_action_state = self::cargo_action_state( $o );

            $customer_name = function_exists( 'codela_get_order_customer_display_name' )
                ? codela_get_order_customer_display_name( $o )
                : trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );

            $res[] = [
                'id'           => $id,
                'number'       => $o->get_order_number(),
                'edit_url'     => $o->get_edit_order_url(), 
                'status'       => $status,
                'status_label' => $status_label, 
                'name'         => '' !== $customer_name ? $customer_name : '-',
                'phone'        => $o->get_billing_phone(), 
                'total'        => $total, 
                'date'         => $created_at ? $created_at->date_i18n('d.m.Y H:i') : '',
                'date_ts'      => $created_ts,
                'carrier'      => self::get_order_meta_value( $o, self::META_CARRIER ),
                'tracking'     => self::get_order_meta_value( $o, self::META_TRACKING ),
                'notified'     => self::get_order_meta_value( $o, self::META_NOTIFIED ) === 'yes',
                'cargo_date'   => $cargo_date, 
                'wa_phone'     => $o->get_billing_phone(),
                'completed'    => $o->has_status( 'completed' ),
                'cargo_action'  => $cargo_action_state,
                'cargo_action_priority' => (int) ( $cargo_action_state['priority'] ?? 0 ),
                'cargo_action_needs_action' => ! empty( $cargo_action_state['needs_action'] ),
                'cargo_action_reason' => (string) ( $cargo_action_state['reason'] ?? 'none' ),
                'cargo_action_sort_ts' => (int) ( $cargo_action_state['sort_ts'] ?? $created_ts ),
            ];
        }
        usort( $res, [ self::class, 'sort_cargo_rows_by_action_priority' ] );
        return $res;
    }

    public function ajax_save_inline() {
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! wp_verify_nonce( $nonce, 'codela_cargo_ajax' ) ) wp_send_json_error( __( 'Nonce error', 'codela-commerce-toolkit' ) );

        $id       = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        $carrier  = sanitize_key( wp_unslash( $_POST['carrier'] ?? '' ) );
        $tracking = sanitize_text_field( wp_unslash( $_POST['tracking'] ?? '' ) );

        if ( ! $id ) {
            wp_send_json_error( __( 'Missing order ID.', 'codela-commerce-toolkit' ) );
        }
        if ( ! current_user_can( 'edit_shop_order', $id ) && ! current_user_can( 'edit_post', $id ) ) {
            wp_send_json_error( __( 'Unauthorized access.', 'codela-commerce-toolkit' ) );
        }

        // Inline admin saves must not duplicate the automatic "shipped"
        // notification flows configured for WhatsApp, SMS or email.
        $ok = $this->update_tracking_info( $id, $carrier, $tracking, false );
        if ( $ok ) {
            $order = wc_get_order( $id );
            if ( ! $order ) {
                wp_send_json_error( __( 'Order not found or could not be saved.', 'codela-commerce-toolkit' ) );
            }
            $status = $order->get_status();
            $status_label = function_exists( 'codela_get_wc_order_status_name_safe' ) ? codela_get_wc_order_status_name_safe( $status ) : $status;

            $banner_class = '';
            $icon_svg     = '<circle cx="12" cy="12" r="10"/><polyline points="12 8 12 12 14 14"/>'; 
            $banner_title = __( 'Awaiting Shipment', 'codela-commerce-toolkit' );

            if ( $tracking ) {
                if ( $status === 'completed' ) {
                    $banner_title = __( 'Delivered', 'codela-commerce-toolkit' );
                    $banner_class = 'is-delivered';
                    $icon_svg     = '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>';
                } elseif ( in_array( $status, ['shipped', 'kargoda'], true ) ) {
                    $banner_title = __( 'Shipped', 'codela-commerce-toolkit' );
                    $banner_class = 'is-shipped';
                    $icon_svg     = '<rect x="1" y="3" width="15" height="13" rx="2"/><path d="M16 8h4l3 5v4h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>';
                } elseif ( $status === 'processing' ) {
                    $banner_title = __( 'Preparing Shipment', 'codela-commerce-toolkit' );
                    $banner_class = 'is-processing';
                    $icon_svg     = '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>';
                } else {
                    $banner_title = $status_label;
                    $banner_class = 'is-active';
                    $icon_svg     = '<rect x="1" y="3" width="15" height="13" rx="2"/><path d="M16 8h4l3 5v4h-7V8z"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>';
                }
            }

            $track_url = self::get_track_url( $carrier, $tracking );
            
            wp_send_json_success([ 
                'id'            => $id, 
                'carrier'       => $carrier, 
                'tracking'      => $tracking,
                'track_url'     => $track_url,
                'dynamic_title' => $banner_title,
                'dynamic_class' => $banner_class,
                'dynamic_icon'  => '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">' . $icon_svg . '</svg>'
            ]);
        } else {
            wp_send_json_error( __( 'Order not found or could not be saved.', 'codela-commerce-toolkit' ) );
        }
    }

    /** Customer text only. Leave the carriers, account settings and notification policy in place. */
    public function panel_messages( array $values ): void {
        $keys = array_flip( [ 'notify_whatsapp', 'notify_sms', 'whatsapp_msg', 'sms_msg' ] );
        $current = $this->get_settings();
        $clean = $this->clean( array_intersect_key( $values, $keys ) + $current );
        $this->keep( array_intersect_key( $clean, $values, $keys ) + $current );
    }

    protected function panel_keys(): array {
        return [ 'auto_status', 'preparing_alert_hours', 'show_in_email', 'custom_track_urls' ];
    }

    protected function clean( array $in ): array {
        $urls = [];

        // The form names its rows "carriers"; kept settings come with the name they are kept under.
        $carriers = $in['carriers'] ?? ( $in['custom_track_urls'] ?? [] );
        if ( is_array( $carriers ) ) {
            foreach ( $carriers as $slug => $entry ) {
                if ( ! is_array( $entry ) ) {
                    continue;
                }
                $slug  = sanitize_key( (string) $slug );
                $label = sanitize_text_field( $entry['label'] ?? '' );
                $url   = self::sanitize_track_url_template( (string) ( $entry['track_url'] ?? '' ) );
                if ( $slug && $label ) {
                    $urls[ $slug ] = [
                        'label'     => $label,
                        'track_url' => $url,
                    ] + ( empty( $entry['logo_color'] ) ? [] : [ 'logo_color' => (string) sanitize_hex_color( $entry['logo_color'] ) ] );
                }
            }
        }
        return [
            'notify_whatsapp'    => codela_checkbox_value( sanitize_text_field( $in['notify_whatsapp'] ?? '' ) ),
            'notify_sms'         => codela_checkbox_value( sanitize_text_field( $in['notify_sms'] ?? '' ) ),
            'auto_status'        => self::normalize_order_status_setting( sanitize_key( $in['auto_status'] ?? 'shipped' ) ),
            'whatsapp_msg'       => wp_kses_post( $in['whatsapp_msg'] ?? '' ),
            'sms_msg'            => sanitize_textarea_field( $in['sms_msg'] ?? '' ),
            'custom_track_urls'  => $urls,
            'show_in_email'      => codela_checkbox_value( sanitize_text_field( $in['show_in_email'] ?? '' ) ),
            'preparing_alert_hours' => max( 1, min( 336, absint( $in['preparing_alert_hours'] ?? 24 ) ) ),
            'wa_default_code'    => sanitize_text_field( $in['wa_default_code'] ?? ( $in['wa_default_country'] ?? ( $this->get_settings()['wa_default_code'] ?? '90' ) ) ),
        ];
    }

    protected function keep( array $s ): void {
        update_option( 'codela_cargo_settings', 'b64:' . base64_encode( maybe_serialize( $s ) ), false );
        delete_transient( 'codela_cargo_stats_cache' );
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-cargo-tracking', [ 'updated' => '1' ] );
    }
}
