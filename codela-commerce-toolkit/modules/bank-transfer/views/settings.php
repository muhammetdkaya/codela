<?php if ( ! defined( 'ABSPATH' ) ) exit;
$codela_first_child = 'eft-notify';
$codela_redirect_url = function_exists( 'codela_suite_admin_url' )
    ? codela_suite_admin_url( 'settings', [ 'tab' => $codela_first_child ] )
    : admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . $codela_first_child );
if ( wp_safe_redirect( $codela_redirect_url ) ) { exit; }
