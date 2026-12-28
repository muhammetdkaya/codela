<?php
/** What the store app and wp-admin need to know of this module (includes/store-app-connections.php). */

namespace Codela\Modules\ProductImport;

defined( 'ABSPATH' ) || exit;

return [
	'class'   => Bring::class,
	'link'    => 'bring',
	// Nothing stays connected: between two rounds it is a module like any other.
	'alone'   => true,
	// Opens while products are coming in and closes behind them.
	'opens'   => [ 'product-import' ],
	'scripts' => [ 'bring' ],
	// Only when a file is chosen.
	'later'   => [ 'sheet' ],
	// Asked for only by wp-admin: words are translated then, not before.
	'gives'   => static fn(): array => [ __( 'Products', 'codela-commerce-toolkit' ), __( 'Price', 'codela-commerce-toolkit' ), __( 'Stock', 'codela-commerce-toolkit' ) ],
	'firms'   => static fn(): array => [
		// Files are read in the owner's own browser, so this is done in the store app only.
		'shopier' => [ 'name' => 'Shopier, Excel', 'fields' => [], 'connect' => '', 'remove' => '', 'state' => static fn( array $link ): ?string => $link['busy'] ? '' : null ],
	],
];
