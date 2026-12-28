<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return [
	'name'        => 'Back in Stock',
	'desc'        => 'Customers leave their email on a sold-out product and hear once when it is back.',
	'icon'        => 'bell',
	'type'        => 'starter',
	'price_url'   => null,
	'class'       => 'Codela\Modules\BackInStock\Module',
	'page'        => 'codela-back-in-stock',
	'category'    => 'pazarlama',
	'parent'      => 'growth',
	'woocommerce' => true,
	'version'     => '1.0.0',
];
