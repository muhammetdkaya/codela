<?php
/** What the store app and wp-admin need to know of this module (includes/store-app-connections.php). */

namespace Codela\Modules\CargoLabel;

defined( 'ABSPATH' ) || exit;

$codela_label = 'orders/(?P<id>\d+)/label';
$codela_back  = 'messages/(?P<ticket>\d+)/cargo/label';

return [
	'class'   => Geliver::class,
	'link'    => 'geliver',
	'flag'    => true,
	// The tracking number reaches the customer through the cargo tracking module.
	'opens'   => [ 'shipping', 'cargo-label', 'cargo-tracking' ],
	'scripts' => [ 'geliver', 'labels' ],
	'duties'  => [
		// Making labels is this person's work, though each one is paid from the shop's balance at Geliver.
		'cargo'   => [ 'GET labels', "GET $codela_label/file", "GET $codela_label", "POST $codela_label", "POST $codela_label/buy", "POST $codela_label/cancel" ],
		// Only for a return the owner or the manager has approved.
		'support' => [ "GET $codela_back", "POST $codela_back", "POST $codela_back/buy", "POST $codela_back/cancel" ],
	],
	// Asked for only by wp-admin: words are translated then, not before.
	'gives'   => static fn(): array => [ __( 'Price', 'codela-commerce-toolkit' ), __( 'Label', 'codela-commerce-toolkit' ), __( 'Tracking number', 'codela-commerce-toolkit' ) ],
	'firms'   => static fn(): array => [
		'geliver' => [
			'name'     => 'Geliver',
			'fields'   => [ 'key' => __( 'API token', 'codela-commerce-toolkit' ) ],
			'url'      => 'https://app.geliver.io/apitokens',
			'connect'  => 'connect',
			'remove'   => 'disconnect',
			'state'    => static fn( array $link ): ?string => $link['on'] ? $link['broken'] : null,
			'settings' => [
				'practise' => [ 'label' => __( 'Free practice labels', 'codela-commerce-toolkit' ), 'call' => 'practise', 'name' => 'on', 'now' => static fn( array $link ): bool => $link['test'] ],
			],
		],
	],
];
