<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return [
	'name'        => 'Basket Rules',
	'desc'        => 'Offers like "buy 3 pay 2" that apply by themselves, without a code.',
	'icon'        => 'shopping-basket',
	'type'        => 'starter',
	'price_url'   => null,
	'class'       => 'Codela\Modules\BasketRules\Module',
	'page'        => 'codela-basket-rules',
	'category'    => 'pazarlama',
	'parent'      => 'growth',
	'woocommerce' => true,
	'version'     => '1.0.0',
];
