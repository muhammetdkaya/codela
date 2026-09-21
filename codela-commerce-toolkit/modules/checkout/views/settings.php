<?php if ( ! defined( 'ABSPATH' ) ) exit;
$codela_redirect_url = function_exists( 'codela_suite_admin_url' )
    ? codela_suite_admin_url( 'settings', [ 'tab' => 'checkout-pro' ] )
    : admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=checkout-pro' );
if ( wp_safe_redirect( $codela_redirect_url ) ) { exit; }
