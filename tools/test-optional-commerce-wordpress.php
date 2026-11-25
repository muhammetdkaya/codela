<?php
/** Real WordPress smoke acceptance for the paired development branches. */
function optional_expect( bool $ok, string $message ): void {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
}
$woo = class_exists( 'WooCommerce' );
optional_expect( function_exists( 'codela_account_provider' ), 'Codela bootstrap must load.' );
optional_expect( codela_account_provider() === ( $woo ? 'woocommerce' : 'wordpress' ), 'Correct account adapter.' );
optional_expect( function_exists( 'codela_sf_ready' ) && codela_sf_ready(), 'The selected site profile must boot.' );
optional_expect( codela_sf_commerce_available() === $woo, 'Shell capabilities reflect commerce state.' );
optional_expect( codela_account_url() !== '', 'Configured account destination exists.' );
if ( ! $woo ) {
    optional_expect( ! has_action( 'wp_enqueue_scripts', [ 'Codela\\Includes\\ProductLayout', 'enqueue_styles' ] ), 'Commerce presentation is not registered.' );
    optional_expect( codela_sf_cart_url() === '' && codela_sf_checkout_url() === '', 'No false commerce destinations.' );
}
echo "Real WordPress capability checks passed.\n";
