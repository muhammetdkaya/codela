<?php
/**
 * Conversion Tools (Growth) — shared design-language + placement contract.
 *
 * Single source of truth for the four product-page conversion widgets
 * (live-visitor, urgency-badge, delivery-eta, trust-badges). The design
 * language and per-widget placement are chosen once in the Conversion Tools
 * parent module and consumed by every child, so the widgets always render as
 * one coherent block.
 *
 * Loaded before modules init() (via core/class-codela.php) so children can read
 * their placement at hook-registration time.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'codela_conversion_tools_option_key' ) ) {
    function codela_conversion_tools_option_key(): string {
        return 'codela_growth_settings';
    }
}

if ( ! function_exists( 'codela_conversion_tools_langs' ) ) {
    /** There is a single look; kept for callers that still read the list. */
    function codela_conversion_tools_langs(): array {
        return [ 'calm' ];
    }
}

if ( ! function_exists( 'codela_conversion_tools_corners' ) ) {
    /** Manual corner choices: key => [ label, pill radius, panel radius ]. */
    function codela_conversion_tools_corners(): array {
        return [
            'square' => [ 'label' => __( 'Square', 'codela-commerce-toolkit' ),  'radius' => '0',     'box' => '0' ],
            'soft'   => [ 'label' => __( 'Slight', 'codela-commerce-toolkit' ),  'radius' => '6px',   'box' => '6px' ],
            'round'  => [ 'label' => __( 'Rounded', 'codela-commerce-toolkit' ), 'radius' => '12px',  'box' => '12px' ],
            'pill'   => [ 'label' => __( 'Pill', 'codela-commerce-toolkit' ),    'radius' => '999px', 'box' => '16px' ],
        ];
    }
}

if ( ! function_exists( 'codela_conversion_tools_fonts' ) ) {
    /** Manual font choices: key => [ label, CSS font-family ]. */
    function codela_conversion_tools_fonts(): array {
        return [
            'theme'  => [ 'label' => __( 'Theme font', 'codela-commerce-toolkit' ),  'family' => 'inherit' ],
            'system' => [ 'label' => __( 'System font', 'codela-commerce-toolkit' ), 'family' => '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif' ],
        ];
    }
}

if ( ! function_exists( 'codela_conversion_tools_normalize_lang' ) ) {
    /**
     * Map a stored/posted value onto the single current look. Former design
     * languages (Editorial/Soft/Line/Bold, Campaign) all resolve to calm.
     */
    function codela_conversion_tools_normalize_lang( $value ): string {
        $value  = sanitize_key( (string) $value );
        $legacy = [ 'editorial' => 'calm', 'soft' => 'calm', 'line' => 'calm', 'bold' => 'calm', 'campaign' => 'calm' ];
        if ( isset( $legacy[ $value ] ) ) {
            $value = $legacy[ $value ];
        }
        return in_array( $value, codela_conversion_tools_langs(), true ) ? $value : 'calm';
    }
}

if ( ! function_exists( 'codela_conversion_tools_widgets' ) ) {
    /**
     * Child widget slugs, in stacking order. When two widgets share an anchor
     * this order also decides which renders first.
     */
    function codela_conversion_tools_widgets(): array {
        return [ 'live-visitor', 'urgency-badge', 'delivery-eta', 'trust-badges' ];
    }
}

if ( ! function_exists( 'codela_conversion_tools_anchors' ) ) {
    /**
     * Placement anchors on the WooCommerce single-product summary.
     * key => [ 'label' => admin label, 'base' => summary hook priority ].
     * Bases are spaced so a per-widget offset (0-3) never crosses into the
     * next anchor or past the add-to-cart form (priority 30).
     */
    function codela_conversion_tools_anchors(): array {
        return [
            'afterprice'   => [ 'label' => __( 'After price', 'codela-commerce-toolkit' ),             'base' => 11 ],
            'afterexcerpt' => [ 'label' => __( 'After short description', 'codela-commerce-toolkit' ), 'base' => 21 ],
            'beforecart'   => [ 'label' => __( 'Before add to cart', 'codela-commerce-toolkit' ),      'base' => 24 ],
            'aftercart'    => [ 'label' => __( 'After add to cart', 'codela-commerce-toolkit' ),       'base' => 31 ],
            'aftermeta'    => [ 'label' => __( 'After product meta', 'codela-commerce-toolkit' ),      'base' => 46 ],
        ];
    }
}

if ( ! function_exists( 'codela_conversion_tools_defaults' ) ) {
    function codela_conversion_tools_defaults(): array {
        return [
            'design_language' => 'calm',
            'fit'             => 'auto',
            'corner'          => 'round',
            'font'            => 'theme',
            'placement'       => [
                'live-visitor'  => 'beforecart',
                'urgency-badge' => 'beforecart',
                'delivery-eta'  => 'aftercart',
                'trust-badges'  => 'aftercart',
            ],
        ];
    }
}

if ( ! function_exists( 'codela_conversion_tools_settings' ) ) {
    /** Sanitized shared settings, merged over defaults. */
    function codela_conversion_tools_settings(): array {
        $defaults = codela_conversion_tools_defaults();

        $raw = function_exists( 'codela_b64_unserialize' )
            ? codela_b64_unserialize( get_option( codela_conversion_tools_option_key(), null ) )
            : get_option( codela_conversion_tools_option_key(), [] );
        $raw = is_array( $raw ) ? $raw : [];

        $lang = codela_conversion_tools_normalize_lang( $raw['design_language'] ?? $defaults['design_language'] );

        $anchor_keys = array_keys( codela_conversion_tools_anchors() );
        $placement   = $defaults['placement'];
        if ( isset( $raw['placement'] ) && is_array( $raw['placement'] ) ) {
            foreach ( codela_conversion_tools_widgets() as $widget ) {
                $val = isset( $raw['placement'][ $widget ] ) ? sanitize_key( (string) $raw['placement'][ $widget ] ) : '';
                if ( in_array( $val, $anchor_keys, true ) ) {
                    $placement[ $widget ] = $val;
                }
            }
        }

        $fit    = in_array( $raw['fit'] ?? '', [ 'auto', 'manual' ], true ) ? $raw['fit'] : $defaults['fit'];
        $corner = isset( codela_conversion_tools_corners()[ $raw['corner'] ?? '' ] ) ? $raw['corner'] : $defaults['corner'];
        $font   = isset( codela_conversion_tools_fonts()[ $raw['font'] ?? '' ] ) ? $raw['font'] : $defaults['font'];

        return [
            'design_language' => $lang,
            'fit'             => $fit,
            'corner'          => $corner,
            'font'            => $font,
            'placement'       => $placement,
        ];
    }
}

if ( ! function_exists( 'codela_conversion_tools_language' ) ) {
    function codela_conversion_tools_language(): string {
        $settings = codela_conversion_tools_settings();
        return (string) $settings['design_language'];
    }
}

if ( ! function_exists( 'codela_conversion_tools_anchor' ) ) {
    function codela_conversion_tools_anchor( string $widget ): string {
        $settings = codela_conversion_tools_settings();
        return (string) ( $settings['placement'][ $widget ] ?? 'aftercart' );
    }
}

if ( ! function_exists( 'codela_conversion_tools_priority' ) ) {
    /**
     * Resolve a widget's woocommerce_single_product_summary priority from its
     * configured anchor + a per-widget order offset, so widgets sharing an
     * anchor keep a deterministic stacking order.
     */
    function codela_conversion_tools_priority( string $widget ): int {
        $anchors = codela_conversion_tools_anchors();
        $anchor  = codela_conversion_tools_anchor( $widget );
        $base    = (int) ( $anchors[ $anchor ]['base'] ?? 31 );

        $order  = array_flip( codela_conversion_tools_widgets() );
        $offset = (int) ( $order[ $widget ] ?? 0 );

        return $base + $offset;
    }
}
