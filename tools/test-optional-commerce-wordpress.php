<?php
/** Real WordPress smoke acceptance for the paired development branches. */
function optional_expect( bool $ok, string $message ): void {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
}
$woo = class_exists( 'WooCommerce' );
optional_expect( function_exists( 'codela_account_provider' ), 'Codela bootstrap must load.' );
optional_expect( codela_account_provider() === ( $woo ? 'woocommerce' : 'none' ), 'Correct account adapter.' );
optional_expect( function_exists( 'codela_sf_ready' ) && codela_sf_ready(), 'The selected site profile must boot.' );
optional_expect( codela_sf_commerce_available() === $woo, 'Shell capabilities reflect commerce state.' );
optional_expect( ( codela_account_url() !== '' ) === $woo, 'Only the maintained provider exposes an account destination.' );
if ( ! $woo ) {
    optional_expect( ! has_action( 'wp_enqueue_scripts', [ 'Codela\\Includes\\ProductLayout', 'enqueue_styles' ] ), 'Commerce presentation is not registered.' );
    optional_expect( codela_sf_cart_url() === '' && codela_sf_checkout_url() === '', 'No false commerce destinations.' );
    optional_expect( ! codela_theme_requirements(), 'Installed standalone-capable agency theme is manageable without Woo.' );
    $release = ['requires'=>['wordpress'=>'6.5','php'=>'8.0','woocommerce'=>'9.0','codela'=>'1.2.5']];
    optional_expect( (bool) codela_theme_release_requirements($release), 'Legacy package still requires WooCommerce.' );
    $release['woocommerce_optional'] = true;
    optional_expect( ! codela_theme_release_requirements($release), 'Opt-in standalone release is compatible.' );
    $previous = codela_theme_settings();
    update_option('codela_theme_settings', array_replace($previous,['site_experience'=>'commerce']));
    optional_expect( (bool) codela_theme_release_requirements($release), 'Commerce profile still requires WooCommerce.' );
    update_option('codela_theme_settings', $previous);
    optional_expect( ! codela_account_registration_enabled(), 'No storefront registration when commerce is off.' );
    optional_expect( ! function_exists('codela_sf_google_customer'), 'No alternate social-login handler is loaded.' );
    optional_expect( ! function_exists('codela_account_wordpress_markup'), 'No parallel account renderer is loaded.' );
}
echo "Real WordPress capability checks passed.\n";
