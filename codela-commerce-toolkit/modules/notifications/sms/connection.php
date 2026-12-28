<?php
/** What the store app and wp-admin need to know of this module (includes/store-app-connections.php). */

namespace Codela\Modules\Sms;

defined( 'ABSPATH' ) || exit;

return [
	'class'   => Netgsm::class,
	'link'    => 'sms',
	// Twilio, set up in wp-admin, sends as well.
	'alone'   => true,
	'opens'   => [ 'notifications', 'sms' ],
	'scripts' => [ 'sms' ],
	// Asked for only by wp-admin: words are translated then, not before.
	'firms'   => static fn(): array => [
		'netgsm' => [
			'name'     => 'Netgsm',
			'fields'   => [ 'user' => __( 'Subscriber number', 'codela-commerce-toolkit' ), 'key' => __( 'API sub-user password', 'codela-commerce-toolkit' ) ],
			'connect'  => 'connect',
			'remove'   => 'disconnect',
			'state'    => static fn( array $link ): ?string => $link['on'] ? $link['broken'] : null,
			'settings' => [
				'header' => [ 'label' => __( 'Sender name', 'codela-commerce-toolkit' ), 'call' => 'header', 'name' => 'header', 'choices' => static fn( array $link ): array => array_combine( $link['headers'], $link['headers'] ), 'now' => static fn( array $link ): string => $link['header'] ],
				'night'  => [ 'label' => __( 'Hold messages between 22:00 and 09:00', 'codela-commerce-toolkit' ), 'call' => 'night', 'name' => 'on', 'now' => static fn( array $link ): bool => $link['night'] ],
			],
		],
	],
];
