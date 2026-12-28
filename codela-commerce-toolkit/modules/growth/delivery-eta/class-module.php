<?php
namespace Codela\Modules\DeliveryEta;

if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( __NAMESPACE__ . '\\Module', false ) ) { return; }

/**
 * Delivery Estimate — dispatch-day message ("ships today / next working day")
 * and an auto-computed delivery date for product pages.
 *
 * Pure config, no personal data (KVKK-clean), no REST, no direct DB, no JS.
 * All date math runs in the site timezone (wp_timezone) and skips
 * non-working days and holidays.
 */
class Module extends \Codela\Core\ModuleBase {

    protected $slug = 'delivery-eta';

    public function init() {
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        $priority = function_exists( 'codela_conversion_tools_priority' ) ? codela_conversion_tools_priority( 'delivery-eta' ) : 35;
        add_action( 'woocommerce_single_product_summary', [ $this, 'render' ], $priority );
    }

    protected function defaults(): array {
        $rd = function_exists( 'codela_region_module_defaults' ) ? codela_region_module_defaults( 'delivery_eta' ) : [];
        return [
            'cutoff_hour'    => isset( $rd['cutoff_hour'] ) ? (int) $rd['cutoff_hour'] : 16,
            'cutoff_minute'  => isset( $rd['cutoff_minute'] ) ? (int) $rd['cutoff_minute'] : 0,
            'transit_min'    => isset( $rd['transit_min'] ) ? (int) $rd['transit_min'] : 1,
            'transit_max'    => isset( $rd['transit_max'] ) ? (int) $rd['transit_max'] : 2,
            'working_days'   => ( isset( $rd['working_days'] ) && is_array( $rd['working_days'] ) ) ? array_map( 'intval', $rd['working_days'] ) : [ 1, 2, 3, 4, 5 ],
            'holidays'       => (string) ( $rd['holidays'] ?? '' ),
            'msg_before'     => (string) ( $rd['msg_before'] ?? 'Order by {cutoff} to ship {ship}!' ),
            'msg_after'      => (string) ( $rd['msg_after'] ?? 'Your order ships {ship}.' ),
            'msg_eta'        => (string) ( $rd['msg_eta'] ?? 'Estimated delivery: {eta}' ),
            'show_timer'     => 1,
        ];
    }

    /**
     * Messages that still equal the built-in English defaults follow the
     * store's region defaults (e.g. Turkish on a TR store). Texts the merchant
     * wrote are never touched; nothing is written back.
     */
    public function get_settings(): array {
        $s        = parent::get_settings();
        $defaults = $this->defaults();
        $english  = [
            // Earlier built-in wording ('within' reads wrong with a clock time).
            'msg_before' => 'Order within {cutoff} to ship {ship}!',
            'msg_after'  => 'Your order ships {ship}.',
            'msg_eta'    => 'Estimated delivery: {eta}',
        ];
        foreach ( $english as $key => $text ) {
            if ( isset( $s[ $key ] ) && $text === (string) $s[ $key ] && $text !== (string) ( $defaults[ $key ] ?? $text ) ) {
                $s[ $key ] = (string) $defaults[ $key ];
            }
        }
        return $s;
    }

    /**
     * Turkish dative suffix for a clock time, following how it is read aloud:
     * 16:00 "on altı" -> 'ya, 17:00 "on yedi" -> 'ye, 18:00 "on sekiz" -> 'e,
     * 15:30 "otuz" -> 'a. The last spoken word is the minutes when they are
     * not zero, otherwise the hour.
     */
    public static function tr_time_dative( string $time ): string {
        [ $h, $m ] = array_map( 'intval', array_pad( explode( ':', $time ), 2, '0' ) );
        $n     = 0 !== $m ? $m : $h;
        $ones  = [ 1 => "'e", 2 => "'ye", 3 => "'e", 4 => "'e", 5 => "'e", 6 => "'ya", 7 => "'ye", 8 => "'e", 9 => "'a" ];
        $tens  = [ 0 => "'a", 10 => "'a", 20 => "'ye", 30 => "'a", 40 => "'a", 50 => "'ye" ];
        $digit = $n % 10;
        return 0 !== $digit ? $ones[ $digit ] : ( $tens[ $n - $digit ] ?? "'a" );
    }

    protected function panel_keys(): array {
        return [ 'cutoff_hour', 'cutoff_minute', 'transit_min', 'transit_max', 'working_days', 'holidays', 'show_timer', 'msg_before', 'msg_after', 'msg_eta' ];
    }

    protected function clean( array $in ): array {
        $working = [];
        if ( isset( $in['working_days'] ) && is_array( $in['working_days'] ) ) {
            foreach ( array_map( 'absint', $in['working_days'] ) as $d ) {
                $d = (int) $d;
                if ( $d >= 1 && $d <= 7 ) {
                    $working[] = $d;
                }
            }
        }
        $working = array_values( array_unique( $working ) );
        if ( empty( $working ) ) {
            $working = [ 1, 2, 3, 4, 5 ];
        }

        $transit_min = max( 0, min( 60, absint( $in['transit_min'] ?? 1 ) ) );
        $transit_max = max( 0, min( 60, absint( $in['transit_max'] ?? 2 ) ) );
        if ( $transit_max < $transit_min ) {
            $transit_max = $transit_min;
        }

        return [
            'cutoff_hour'    => max( 0, min( 23, absint( $in['cutoff_hour'] ?? 16 ) ) ),
            'cutoff_minute'  => max( 0, min( 59, absint( $in['cutoff_minute'] ?? 0 ) ) ),
            'transit_min'    => $transit_min,
            'transit_max'    => $transit_max,
            'working_days'   => $working,
            'holidays'       => $this->sanitize_holidays( sanitize_textarea_field( $in['holidays'] ?? '' ) ),
            'msg_before'     => sanitize_text_field( $in['msg_before'] ?? '' ),
            'msg_after'      => sanitize_text_field( $in['msg_after'] ?? '' ),
            'msg_eta'        => sanitize_text_field( $in['msg_eta'] ?? '' ),
            'show_timer'     => empty( $in['show_timer'] ) ? 0 : 1,
        ];
    }

    public function handle_save_settings(): void {
        check_admin_referer( 'codela_save_module_settings' );
        $this->verify_save_request();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() sanitizes every field it takes.
        $this->keep( $this->clean( wp_unslash( $_POST ) ) );
        $this->redirect_back( 'codela-delivery-eta' );
    }

    /**
     * Keep only YYYY-MM-DD lines; one per line.
     */
    private function sanitize_holidays( string $raw ): string {
        $out = [];
        foreach ( preg_split( '/[\r\n,]+/', $raw ) as $line ) {
            $line = trim( (string) $line );
            if ( '' !== $line && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $line ) ) {
                $out[ $line ] = true;
            }
        }
        return implode( "\n", array_keys( $out ) );
    }

    // ─── Delivery calculation (pure, timezone-aware) ─────────────

    /**
     * @return array{before_cutoff:bool,cutoff_ts:int,ship:\DateTimeImmutable,eta_min:\DateTimeImmutable,eta_max:\DateTimeImmutable,now:\DateTimeImmutable}
     */
    public function compute_delivery( int $now_ts, array $s ): array {
        $tz  = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
        $now = ( new \DateTimeImmutable( '@' . $now_ts ) )->setTimezone( $tz );

        $cutoff    = $now->setTime( (int) $s['cutoff_hour'], (int) $s['cutoff_minute'], 0 );
        $cutoff_ts = $cutoff->getTimestamp();

        $working  = $this->working_day_set( $s );
        $holidays = $this->holiday_set( $s );

        $counts_today = $this->is_working_day( $now, $working, $holidays ) && ( $now_ts < $cutoff_ts );

        // Ship the same day when ordered before the cut-off on a working day,
        // otherwise the next working day. No extra handling delay.
        $ship = $counts_today ? $now : $this->next_working_day( $now, $working, $holidays );

        $transit_min = max( 0, (int) $s['transit_min'] );
        $transit_max = max( $transit_min, (int) $s['transit_max'] );

        return [
            'before_cutoff' => $counts_today,
            'cutoff_ts'     => $cutoff_ts,
            'ship'          => $ship,
            'eta_min'       => $this->add_working_days( $ship, $transit_min, $working, $holidays ),
            'eta_max'       => $this->add_working_days( $ship, $transit_max, $working, $holidays ),
            'now'           => $now,
        ];
    }

    private function working_day_set( array $s ): array {
        $w = ( isset( $s['working_days'] ) && is_array( $s['working_days'] ) ) ? array_map( 'intval', $s['working_days'] ) : [ 1, 2, 3, 4, 5 ];
        $w = array_values( array_filter( $w, static fn( $d ) => $d >= 1 && $d <= 7 ) );
        return $w ?: [ 1, 2, 3, 4, 5 ];
    }

    private function holiday_set( array $s ): array {
        $out = [];
        foreach ( preg_split( '/[\r\n,]+/', (string) ( $s['holidays'] ?? '' ) ) as $line ) {
            $line = trim( (string) $line );
            if ( '' !== $line && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $line ) ) {
                $out[ $line ] = true;
            }
        }
        return $out;
    }

    private function is_working_day( \DateTimeImmutable $d, array $working, array $holidays ): bool {
        if ( ! in_array( (int) $d->format( 'N' ), $working, true ) ) {
            return false;
        }
        return ! isset( $holidays[ $d->format( 'Y-m-d' ) ] );
    }

    private function next_working_day( \DateTimeImmutable $d, array $working, array $holidays ): \DateTimeImmutable {
        $x = $d;
        for ( $i = 0; $i < 366; $i++ ) {
            $x = $x->modify( '+1 day' );
            if ( $this->is_working_day( $x, $working, $holidays ) ) {
                return $x;
            }
        }
        return $x;
    }

    private function add_working_days( \DateTimeImmutable $d, int $n, array $working, array $holidays ): \DateTimeImmutable {
        if ( $n <= 0 ) {
            return $d;
        }
        $x     = $d;
        $added = 0;
        for ( $i = 0; $i < 732 && $added < $n; $i++ ) {
            $x = $x->modify( '+1 day' );
            if ( $this->is_working_day( $x, $working, $holidays ) ) {
                $added++;
            }
        }
        return $x;
    }

    // ─── Labels ──────────────────────────────────────────────────

    private function day_label( \DateTimeImmutable $d, \DateTimeImmutable $now ): string {
        $target = $d->format( 'Y-m-d' );
        if ( $target === $now->format( 'Y-m-d' ) ) {
            return __( 'today', 'codela-commerce-toolkit' );
        }
        if ( $target === $now->modify( '+1 day' )->format( 'Y-m-d' ) ) {
            return __( 'tomorrow', 'codela-commerce-toolkit' );
        }
        return function_exists( 'wp_date' ) ? (string) wp_date( 'l', $d->getTimestamp() ) : $d->format( 'l' );
    }

    private function date_label( \DateTimeImmutable $d, \DateTimeImmutable $now ): string {
        $target = $d->format( 'Y-m-d' );
        if ( $target === $now->format( 'Y-m-d' ) ) {
            return __( 'today', 'codela-commerce-toolkit' );
        }
        if ( $target === $now->modify( '+1 day' )->format( 'Y-m-d' ) ) {
            return __( 'tomorrow', 'codela-commerce-toolkit' );
        }
        return function_exists( 'wp_date' ) ? (string) wp_date( 'D, j M', $d->getTimestamp() ) : $d->format( 'D, j M' );
    }

    private function eta_label( array $info ): string {
        $min = $info['eta_min'];
        $max = $info['eta_max'];
        $now = $info['now'];
        if ( $min->format( 'Y-m-d' ) === $max->format( 'Y-m-d' ) ) {
            return $this->date_label( $min, $now );
        }
        $relative = [ $now->format( 'Y-m-d' ), $now->modify( '+1 day' )->format( 'Y-m-d' ) ];
        if ( ! in_array( $min->format( 'Y-m-d' ), $relative, true ) && function_exists( 'wp_date' ) ) {
            // Compact range: "28–30 September" within a month, "30 September – 2 October" across months.
            if ( $min->format( 'Y-m' ) === $max->format( 'Y-m' ) ) {
                return wp_date( 'j', $min->getTimestamp() ) . '–' . wp_date( 'j F', $max->getTimestamp() );
            }
            return wp_date( 'j F', $min->getTimestamp() ) . ' – ' . wp_date( 'j F', $max->getTimestamp() );
        }
        return $this->date_label( $min, $now ) . ' – ' . $this->date_label( $max, $now );
    }

    /**
     * Escape a message and wrap the replacement for one placeholder in <strong>.
     * Other placeholders are replaced as plain text.
     */
    private function emphasise( string $msg, string $token, string $value, array $plain = [] ): string {
        $marker = '@@CDLDE@@';
        $msg    = str_replace( array_keys( $plain ), array_values( $plain ), $msg );
        $msg    = esc_html( str_replace( $token, $marker, $msg ) );
        return str_replace( $marker, '<strong>' . esc_html( $value ) . '</strong>', $msg );
    }

    // ─── Frontend ────────────────────────────────────────────────

    public function render() {
        if ( ! function_exists( 'is_product' ) || ! is_product() ) {
            return;
        }

        $product = function_exists( 'wc_get_product' ) ? wc_get_product( get_the_ID() ) : null;
        if ( ! is_object( $product ) ) {
            return;
        }
        if ( method_exists( $product, 'is_in_stock' ) && ! $product->is_in_stock() ) {
            return;
        }
        // Virtual / downloadable products are not shipped — no delivery estimate.
        if ( method_exists( $product, 'is_virtual' ) && $product->is_virtual() ) {
            return;
        }
        if ( method_exists( $product, 'is_downloadable' ) && $product->is_downloadable() ) {
            return;
        }

        echo $this->render_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_state returns pre-escaped markup.
    }

    /** Delivery card markup; shared by the storefront and the admin preview. */
    public function render_markup(): string {
        $s    = $this->get_settings();
        $info = $this->compute_delivery( time(), $s );
        return '<div id="codela-delivery-eta" class="cdl-de cdl-ct-w">' . $this->render_state( $s, $info ) . '</div>';
    }

    /**
     * Build the escaped markup for the current state (before/after the last
     * order time). All user text passes through esc_html.
     */
    private function render_state( array $s, array $info ): string {
        $cutoff_str = sprintf( '%02d:%02d', (int) $s['cutoff_hour'], (int) $s['cutoff_minute'] );
        $ship_label = $this->day_label( $info['ship'], $info['now'] );

        $msg  = $info['before_cutoff'] ? (string) $s['msg_before'] : (string) $s['msg_after'];
        // Turkish: fix a typed suffix after {cutoff} to match the actual time.
        if ( function_exists( 'codela_get_site_region' ) && 'TR' === codela_get_site_region() ) {
            $msg = (string) preg_replace( "/\{cutoff\}['’]y?[ae](?![a-zçğıöşü])/u", '{cutoff}' . self::tr_time_dative( $cutoff_str ), $msg );
        }
        $marker = '@@CDLDETIMER@@';
        $line   = $this->emphasise( $msg, '{ship}', $ship_label, [ '{cutoff}' => $cutoff_str, '{timer}' => $marker ] );
        $timer  = '';
        if ( $info['before_cutoff'] && ( false !== strpos( $line, $marker ) || ! empty( $s['show_timer'] ) ) ) {
            $timer = '<strong class="cdl-de-timer" data-deadline="' . esc_attr( (string) $info['cutoff_ts'] ) . '">'
                . esc_html( self::timer_label( $info['cutoff_ts'] - $info['now']->getTimestamp() ) ) . '</strong>';
        }
        if ( false !== strpos( $line, $marker ) ) {
            $line = str_replace( $marker, $timer, $line );
        } elseif ( '' !== $timer ) {
            /* translators: %s: time left until the last order time, e.g. "2 h 14 min". */
            $left = esc_html( __( '%s left', 'codela-commerce-toolkit' ) );
            $line .= ' <span class="cdl-de-left">· ' . str_replace( '%s', $timer, $left ) . '</span>';
        }

        // The arrival date is what shoppers look for, so it leads; the cut-off
        // line explains how to get it.
        $body = '';
        if ( '' !== trim( (string) $s['msg_eta'] ) ) {
            $body .= '<div class="cdl-de-eta">' . $this->emphasise( (string) $s['msg_eta'], '{eta}', $this->eta_label( $info ) ) . '</div>';
        }
        // With a live countdown, embed the state after the cut-off so the
        // widget can switch without a reload when the time runs out.
        $after_attr = '';
        if ( '' !== $timer && empty( $info['_after'] ) ) {
            $after      = $this->compute_delivery( $info['cutoff_ts'] + 1, $s );
            $after['_after'] = true;
            $after_attr = ' data-after="' . esc_attr( $this->render_state( $s, $after ) ) . '"';
        }
        $body .= '<div class="cdl-de-line">' . $line . '</div>';

        return '<span class="cdl-de-mark" aria-hidden="true"' . $after_attr . '>' . $this->truck_icon() . '</span><div class="cdl-de-body">' . $body . '</div>';
    }

    /** Time left as "2 h 14 min" / "35 min" (translatable units). */
    public static function timer_label( int $seconds ): string {
        $minutes = max( 1, (int) ceil( $seconds / 60 ) );
        if ( $minutes >= 60 ) {
            /* translators: 1: hours, 2: minutes (time left). */
            return sprintf( __( '%1$d h %2$d min', 'codela-commerce-toolkit' ), intdiv( $minutes, 60 ), $minutes % 60 );
        }
        /* translators: %d: minutes (time left). */
        return sprintf( __( '%d min', 'codela-commerce-toolkit' ), $minutes );
    }

    private function truck_icon(): string {
        return '<svg class="cdl-de-ico" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>';
    }

    public function enqueue_assets() {
        if ( ! function_exists( 'is_product' ) || ! is_product() ) {
            return;
        }

        $base_dir = $this->get_module_base_dir();
        $base_url = $this->get_module_base_url();

        wp_enqueue_style(
            'codela-delivery-eta',
            $base_url . 'assets/frontend.css',
            [],
            filemtime( $base_dir . '/assets/frontend.css' )
        );

        if ( ! empty( $this->get_settings()['show_timer'] ) || false !== strpos( (string) $this->get_settings()['msg_before'], '{timer}' ) ) {
            wp_enqueue_script( 'codela-delivery-eta', $base_url . 'assets/frontend.js', [], filemtime( $base_dir . '/assets/frontend.js' ), true );
            wp_localize_script( 'codela-delivery-eta', 'CodelaDeliveryEta', self::script_config() );
        }
    }

    /** Countdown formats for the storefront script (and the admin preview). */
    public static function script_config(): array {
        return [
            /* translators: 1: hours, 2: minutes (time left). */
            'hm' => __( '%1$d h %2$d min', 'codela-commerce-toolkit' ),
            /* translators: %d: minutes (time left). */
            'm'  => __( '%d min', 'codela-commerce-toolkit' ),
        ];
    }
}
