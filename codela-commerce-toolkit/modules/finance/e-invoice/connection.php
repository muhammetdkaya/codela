<?php
/** What the store app and wp-admin need to know of this module (includes/store-app-connections.php). */

namespace Codela\Modules\EInvoice;

defined( 'ABSPATH' ) || exit;

$codela_state = static fn( string $firm ): \Closure => static fn( array $link ): ?string => $firm === $link['firm'] ? $link['broken'] : null;

return [
	'class'   => Invoices::class,
	'link'    => 'biller',
	'flag'    => true,
	// The PDF is kept by the shop's own invoice module.
	'opens'   => [ 'finance', 'e-invoice', 'invoice-pdf' ],
	'scripts' => [ 'biller' ],
	// Asked for only by wp-admin: words are translated then, not before.
	'gives'   => static fn(): array => [ __( 'Invoice', 'codela-commerce-toolkit' ), __( 'Invoice PDF', 'codela-commerce-toolkit' ) ],
	'firms'   => static fn(): array => [
		'kolaybi'    => [
			'name'    => 'KolayBi',
			'fields'  => [ 'key' => __( 'API key', 'codela-commerce-toolkit' ), 'channel' => __( 'Channel', 'codela-commerce-toolkit' ) ],
			'connect' => 'kolaybi',
			'remove'  => 'disconnect',
			'state'   => $codela_state( 'kolaybi' ),
		],
		// Paraşüt asks the owner on its own page and sends them back to the store app.
		'parasut'    => [ 'name' => 'Paraşüt', 'fields' => [], 'connect' => '', 'remove' => 'disconnect', 'state' => $codela_state( 'parasut' ) ],
		'bizimhesap' => [
			'name'    => 'Bizim Hesap',
			'fields'  => [ 'key' => __( 'Firm ID', 'codela-commerce-toolkit' ) ],
			'connect' => 'bizimhesap',
			'remove'  => 'disconnect',
			'state'   => $codela_state( 'bizimhesap' ),
		],
	],
];
