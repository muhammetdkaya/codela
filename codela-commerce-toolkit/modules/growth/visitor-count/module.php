<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return [
	'name'        => 'Visitor Counter',
	'desc'        => 'Counts how many people enter the store and how far they get, without cookies.',
	'icon'        => 'bar-chart',
	'type'        => 'starter',
	'price_url'   => null,
	'class'       => 'Codela\Modules\VisitorCount\Module',
	'page'        => 'codela-visitor-count',
	'category'    => 'pazarlama',
	'parent'      => 'growth',
	'woocommerce' => true,
	'version'     => '1.0.0',
];
