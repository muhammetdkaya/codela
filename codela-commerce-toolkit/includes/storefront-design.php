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
 * Automatic: assets/js/codela-storefront-fit.js reads the theme's add-to-cart
 * button radius at runtime; the font is inherited.
 * Manual:    values are printed as inline CSS on the body.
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

if ( ! function_exists( 'codela_storefront_design_normalize' ) ) {
    function codela_storefront_design_normalize( $raw ): array {
        $raw    = is_array( $raw ) ? $raw : [];
        $fit    = sanitize_key( (string) ( $raw['fit'] ?? 'auto' ) );
        $corner = sanitize_key( (string) ( $raw['corner'] ?? 'round' ) );
        $font   = sanitize_key( (string) ( $raw['font'] ?? 'theme' ) );
        return [
            'fit'    => in_array( $fit, [ 'auto', 'manual' ], true ) ? $fit : 'auto',
            'corner' => isset( codela_storefront_corners()[ $corner ] ) ? $corner : 'round',
            'font'   => isset( codela_storefront_fonts()[ $font ] ) ? $font : 'theme',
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
        $design = codela_storefront_design();

        if ( 'manual' === $design['fit'] ) {
            $corner = codela_storefront_corners()[ $design['corner'] ];
            $font   = codela_storefront_fonts()[ $design['font'] ];
            // body.cdl-ct outranks the look's own .cdl-ct--calm radius token.
            $css    = 'body,body.cdl-ct{--cdl-ct-radius:' . $corner['radius'] . ';--cdl-ct-box-radius:' . $corner['box'] . ';'
                . ( 'inherit' !== $font['family'] ? '--cdl-ct-font:' . $font['family'] . ';' : '' ) . '}';
            wp_add_inline_style( $style_handle, $css );
            return;
        }

        $path = CODELA_PLUGIN_DIR . 'assets/js/codela-storefront-fit.js';
        if ( file_exists( $path ) ) {
            wp_enqueue_script( 'codela-storefront-fit', CODELA_PLUGIN_URL . 'assets/js/codela-storefront-fit.js', [], (string) filemtime( $path ), true );
        }
    }
}
