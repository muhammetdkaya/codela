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
    optional_expect( ! codela_theme_requirements(), 'Installed standalone-capable agency theme is manageable without Woo.' );
    $release = ['requires'=>['wordpress'=>'6.5','php'=>'8.0','woocommerce'=>'9.0','codela'=>'1.2.5']];
    optional_expect( (bool) codela_theme_release_requirements($release), 'Legacy package still requires WooCommerce.' );
    $release['woocommerce_optional'] = true;
    optional_expect( ! codela_theme_release_requirements($release), 'Opt-in standalone release is compatible.' );
    $previous = codela_theme_settings();
    update_option('codela_theme_settings', array_replace($previous,['site_experience'=>'commerce']));
    optional_expect( (bool) codela_theme_release_requirements($release), 'Commerce profile still requires WooCommerce.' );
    update_option('codela_theme_settings', $previous);
    // Test the trusted identity adapter directly; no live Google request.
    $register = get_option('users_can_register');
    $role = get_option('default_role');
    update_option('users_can_register',0);
    $identity = ['sub'=>'ci-shared-oauth-identity','email'=>'ci-oauth@gmail.com','email_verified'=>true];
    $user = codela_sf_google_customer($identity);
    if (!email_exists($identity['email'])) {
        optional_expect(is_wp_error($user) && $user->get_error_code()==='registration_disabled','Standalone OAuth must respect registration policy.');
    }
    update_option('users_can_register',1);
    update_option('default_role','subscriber');
    $user = codela_sf_google_customer($identity);
    optional_expect($user instanceof WP_User && in_array('subscriber',$user->roles,true),'OAuth creates a low-privilege WordPress account.');
    optional_expect(codela_sf_google_customer($identity)->ID === $user->ID,'OAuth reuses the immutable linked identity.');
    optional_expect(is_wp_error(codela_sf_google_customer(array_replace($identity,['sub'=>'different-sub']))),'Conflicting Google subject cannot replace the account link.');
    update_option('users_can_register',$register);
    update_option('default_role',$role);
}
echo "Real WordPress capability checks passed.\n";
