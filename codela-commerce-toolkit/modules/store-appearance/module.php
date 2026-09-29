<?php
defined( 'ABSPATH' ) || exit;

return [
	'name'        => 'Customer Portal',
	'desc'        => 'Choose the optional Codela presentation for WooCommerce product and customer areas.',
	'icon'        => 'template',
	'type'        => 'starter',
	'class'       => 'Codela\\Modules\\StoreAppearance\\Module',
	'page'        => 'codela-store-appearance',
	'settings'    => true,
	'category'    => 'satis',
	'woocommerce' => true,
	'version'     => '1.1.0',
];
