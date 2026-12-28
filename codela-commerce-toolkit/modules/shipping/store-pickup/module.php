<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return [
	'name'        => 'Store Pickup',
	'desc'        => 'Let customers collect their order from your store and tell them when it is ready.',
	'icon'        => 'home',
	'type'        => 'starter',
	'price_url'   => null,
	'class'       => 'Codela\Modules\StorePickup\Module',
	'page'        => 'codela-store-pickup',
	'category'    => 'kargo',
	'parent'      => 'shipping',
	'woocommerce' => true,
	'version'     => '1.0.0',
];
