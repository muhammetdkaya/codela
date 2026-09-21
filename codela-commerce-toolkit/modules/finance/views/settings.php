<?php if ( ! defined( 'ABSPATH' ) ) exit;
// Group parent -> redirect to first child
$codela_first_child = 'invoice-pdf';
$codela_redirect_url = function_exists( 'codela_suite_admin_url' )
    ? codela_suite_admin_url( 'settings', [ 'tab' => $codela_first_child ] )
    : admin_url( 'admin.php?page=codela-commerce-toolkit&view=settings&tab=' . $codela_first_child );
if ( wp_safe_redirect( $codela_redirect_url ) ) { exit; }
