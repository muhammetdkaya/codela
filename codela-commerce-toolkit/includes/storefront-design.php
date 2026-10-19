<?php
/**
 * Storefront design foundation — shared by Conversion Tools and Store Appearance.
 *
 * One decision, stored once: whether storefront components fit the theme on
 * their own (automatic) or use a fixed corner style and font (manual). Every
 * Codela storefront component reads the same custom properties:
 *
 *   --cdl-ct-radius      small elements (badges, pills, buttons, arrows)
 *   --cdl-ct-box-radius  panels (delivery card, trust strip, sticky bar)
 *   --cdl-ct-font        font family (unset = inherit from the theme)
 *
 * Automatic: the theme's corner radius is detected once (from a product's
 *            add-to-cart button, by the settings screen or while an admin
 *            browses the store) and saved, so every page uses the same value.
 *            Until it is saved, assets/js/codela-storefront-fit.js measures it
 *            at runtime. Switching themes clears it. The font is inherited.
 * Manual:    the chosen corner and font.
 * Either way the saved values are printed as inline CSS on the body.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'codela_storefront_design_option_key' ) ) {
    function codela_storefront_design_option_key(): string {
        return 'codela_storefront_design';
    }
}

if ( ! function_exists( 'codela_storefront_corners' ) ) {
    /** Manual corner choices: key => [ label, small radius, panel radius ]. */
    function codela_storefront_corners(): array {
        return [
            'square' => [ 'label' => __( 'Square', 'codela-commerce-toolkit' ),  'radius' => '0',     'box' => '0' ],
            'soft'   => [ 'label' => __( 'Slight', 'codela-commerce-toolkit' ),  'radius' => '6px',   'box' => '6px' ],
            'round'  => [ 'label' => __( 'Rounded', 'codela-commerce-toolkit' ), 'radius' => '12px',  'box' => '12px' ],
            'pill'   => [ 'label' => __( 'Pill', 'codela-commerce-toolkit' ),    'radius' => '999px', 'box' => '16px' ],
        ];
    }
}

if ( ! function_exists( 'codela_storefront_fonts' ) ) {
    /** Manual font choices: key => [ label, CSS font-family ]. */
    function codela_storefront_fonts(): array {
        return [
            'theme'  => [ 'label' => __( 'Theme font', 'codela-commerce-toolkit' ),  'family' => 'inherit' ],
            'system' => [ 'label' => __( 'System font', 'codela-commerce-toolkit' ), 'family' => '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif' ],
        ];
    }
}

if ( ! function_exists( 'codela_storefront_sanitize_radius' ) ) {
    /** Detected theme radius: '' (not detected), 'pill', or whole pixels 0-64. */
    function codela_storefront_sanitize_radius( $value ): string {
        $value = strtolower( trim( (string) $value ) );
        if ( 'pill' === $value ) {
            return 'pill';
        }
        return ( '' !== $value && is_numeric( $value ) ) ? (string) max( 0, min( 64, (int) round( (float) $value ) ) ) : '';
    }
}

if ( ! function_exists( 'codela_storefront_design_tokens' ) ) {
    /**
     * The saved tokens: [ small radius, panel radius, font family|null ], or
     * null in automatic mode before the theme radius has been detected.
     */
    function codela_storefront_design_tokens( ?array $design = null ): ?array {
        if ( null === $design && function_exists( 'codela_theme_settings' ) && 'codela-storefront' === get_template() ) {
            $theme = codela_theme_settings();
            $corner = $theme['corner_style'] ?? 'round'; $font = $theme['font_style'] ?? 'theme';
            $design = [ 'fit' => 'manual', 'corner' => isset( codela_storefront_corners()[ $corner ] ) ? $corner : 'round', 'font' => isset( codela_storefront_fonts()[ $font ] ) ? $font : 'theme' ];
        }
        $design = $design ?? codela_storefront_design();
        if ( 'manual' === $design['fit'] ) {
            $corner = codela_storefront_corners()[ $design['corner'] ];
            $font   = codela_storefront_fonts()[ $design['font'] ]['family'];
            return [ $corner['radius'], $corner['box'], 'inherit' !== $font ? $font : null ];
        }
        if ( '' === $design['detected'] ) {
            return null;
        }
        if ( 'pill' === $design['detected'] ) {
            return [ '999px', '16px', null ];
        }
        $r = (int) $design['detected'];
        return [ $r . 'px', min( $r, 16 ) . 'px', null ];
    }
}

if ( ! function_exists( 'codela_storefront_detected_label' ) ) {
    /** Human label for a detected radius, matching the manual corner names. */
    function codela_storefront_detected_label( string $detected ): string {
        if ( 'pill' === $detected ) {
            return codela_storefront_corners()['pill']['label'];
        }
        $r   = (int) $detected;
        $key = 0 === $r ? 'square' : ( $r <= 8 ? 'soft' : 'round' );
        return codela_storefront_corners()[ $key ]['label'] . ' (' . $r . ' px)';
    }
}

if ( ! function_exists( 'codela_storefront_detect_url' ) ) {
    /** A page whose add-to-cart button shows the theme's button style. */
    function codela_storefront_detect_url(): string {
        if ( function_exists( 'wc_get_products' ) ) {
            $ids = wc_get_products( [ 'status' => 'publish', 'stock_status' => 'instock', 'type' => [ 'simple', 'variable' ], 'limit' => 1, 'return' => 'ids', 'orderby' => 'date', 'order' => 'DESC' ] );
            if ( $ids ) {
                return (string) get_permalink( (int) $ids[0] );
            }
        }
        return function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : home_url( '/' );
    }
}

if ( ! function_exists( 'codela_storefront_save_detected' ) ) {
    function codela_storefront_save_detected( string $radius ): void {
        $design                = codela_storefront_design();
        $design['detected']    = codela_storefront_sanitize_radius( $radius );
        $design['detected_at'] = '' !== $design['detected'] ? time() : 0;
        update_option( codela_storefront_design_option_key(), codela_storefront_design_normalize( $design ), false );
    }
}

if ( ! function_exists( 'codela_storefront_detect_ajax' ) ) {
    /** Saves the radius measured by the settings screen or an admin's storefront visit. */
    function codela_storefront_detect_ajax(): void {
        check_ajax_referer( 'codela_storefront_detect', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( null, 403 );
        }
        $radius = codela_storefront_sanitize_radius( sanitize_text_field( wp_unslash( $_POST['radius'] ?? '' ) ) );
        if ( '' === $radius ) {
            wp_send_json_error( [ 'message' => 'no-button' ], 400 );
        }
        codela_storefront_save_detected( $radius );
        wp_send_json_success( [ 'radius' => $radius, 'label' => codela_storefront_detected_label( $radius ) ] );
    }
    add_action( 'wp_ajax_codela_storefront_detect', 'codela_storefront_detect_ajax' );
    // A new theme means a new button style: detect again.
    add_action( 'after_switch_theme', static function () {
        if ( '' !== codela_storefront_design()['detected'] ) {
            codela_storefront_save_detected( '' );
        }
    } );
}

if ( ! function_exists( 'codela_storefront_design_normalize' ) ) {
    function codela_storefront_design_normalize( $raw ): array {
        $raw    = is_array( $raw ) ? $raw : [];
        $fit    = sanitize_key( (string) ( $raw['fit'] ?? 'auto' ) );
        $corner = sanitize_key( (string) ( $raw['corner'] ?? 'round' ) );
        $font   = sanitize_key( (string) ( $raw['font'] ?? 'theme' ) );
        return [
            'fit'         => in_array( $fit, [ 'auto', 'manual' ], true ) ? $fit : 'auto',
            'corner'      => isset( codela_storefront_corners()[ $corner ] ) ? $corner : 'round',
            'font'        => isset( codela_storefront_fonts()[ $font ] ) ? $font : 'theme',
            'detected'    => codela_storefront_sanitize_radius( $raw['detected'] ?? '' ),
            'detected_at' => absint( $raw['detected_at'] ?? 0 ),
        ];
    }
}

if ( ! function_exists( 'codela_storefront_design' ) ) {
    /**
     * Current design settings. First read migrates the theme-fit values that
     * briefly lived in the Conversion Tools settings.
     */
    function codela_storefront_design(): array {
        $raw = get_option( codela_storefront_design_option_key(), null );
        if ( is_array( $raw ) ) {
            return codela_storefront_design_normalize( $raw );
        }

        $legacy = get_option( 'codela_growth_settings', null );
        if ( function_exists( 'codela_b64_unserialize' ) ) {
            $legacy = codela_b64_unserialize( $legacy );
        }
        $legacy = is_array( $legacy ) ? $legacy : [];
        return codela_storefront_design_normalize( array_intersect_key( $legacy, array_flip( [ 'fit', 'corner', 'font' ] ) ) );
    }
}

if ( ! function_exists( 'codela_storefront_design_save' ) ) {
    function codela_storefront_design_save( array $values ): void {
        // Keep the detected radius unless the caller sets it.
        $current = codela_storefront_design();
        $values  = array_merge( [ 'detected' => $current['detected'], 'detected_at' => $current['detected_at'] ], $values );
        update_option( codela_storefront_design_option_key(), codela_storefront_design_normalize( $values ), false );
    }
}

if ( ! function_exists( 'codela_storefront_design_enqueue' ) ) {
    /**
     * Attach the design tokens to a storefront stylesheet handle. Called by any
     * component that renders on the product page; runs once per request.
     */
    function codela_storefront_design_enqueue( string $style_handle ): void {
        static $done = false;
        if ( $done || ! function_exists( 'wp_style_is' ) || ! wp_style_is( $style_handle, 'enqueued' ) ) {
            return;
        }
        $done   = true;
        $tokens = codela_storefront_design_tokens();

        if ( null !== $tokens ) {
            // body.cdl-ct outranks the look's own .cdl-ct--calm radius token.
            $css = 'body,body.cdl-ct{--cdl-ct-radius:' . $tokens[0] . ';--cdl-ct-box-radius:' . $tokens[1] . ';'
                . ( null !== $tokens[2] ? '--cdl-ct-font:' . $tokens[2] . ';' : '' ) . '}';
            wp_add_inline_style( $style_handle, $css );
            return;
        }

        // Not detected yet: measure at runtime; an admin's visit saves it.
        $path = CODELA_PLUGIN_DIR . 'assets/js/codela-storefront-fit.js';
        if ( file_exists( $path ) ) {
            wp_enqueue_script( 'codela-storefront-fit', CODELA_PLUGIN_URL . 'assets/js/codela-storefront-fit.js', [], (string) filemtime( $path ), true );
            if ( current_user_can( 'manage_options' ) ) {
                wp_localize_script( 'codela-storefront-fit', 'CodelaStorefrontFit', [
                    'ajax'  => admin_url( 'admin-ajax.php' ),
                    'nonce' => wp_create_nonce( 'codela_storefront_detect' ),
                ] );
            }
        }
    }
}

