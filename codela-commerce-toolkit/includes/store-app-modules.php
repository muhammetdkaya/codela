<?php
/**
 * Data for the store app's Modüller page: which Codela modules are on.
 *
 * The switches are the plugin's own (ModuleRegistry); wp-admin shows the same
 * state. An administrator sees all of them. Feature switches do not grant access to the underlying WordPress admin pages.
 */

namespace Codela\Includes;

use Codela\Core\ModuleRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppModules {

	private const OWNER = [
		'growth', 'live-visitor', 'delivery-eta', 'urgency-badge', 'trust-badges', 'free-shipping-bar', 'back-in-stock', 'visitor-count', 'basket-rules', 'whatsapp-button',
		'cart-recovery', 'review-request', 'bank-transfer', 'eft-notify', 'payment-reminder',
		'checkout', 'checkout-pro', 'card-payment', 'address', 'gift-wrap', 'finance', 'invoice-pdf', 'accounting-export', 'profit', 'quote-pdf',
		'shipping', 'cargo-tracking', 'cargo-label', 'store-pickup', 'delay-monitor', 'stock-alert', 'helpdesk', 'fraud',
		'e-invoice', 'marketplaces', 'measurement', 'taksit', 'kvkk', 'store-appearance', 'marketplace-sync',
		'notifications', 'email', 'sms', 'whatsapp',
	];

	/** These tell someone by e-mail, and every Codela e-mail leaves through the "E-posta" module. */
	private const MAILERS = [ 'helpdesk', 'cart-recovery', 'review-request', 'eft-notify', 'payment-reminder', 'delay-monitor', 'stock-alert', 'fraud' ];

	/** How the shop is paid: not for a helper to turn on or off. */
	private const MONEY = [ 'bank-transfer', 'eft-notify', 'payment-reminder', 'card-payment' ];

	public static function register(): void {
		StoreAppTune::register();
		StoreAppTemplates::register();
		StoreAppApi::route( 'modules/mail', 'POST', 'open_mail', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'modules', 'GET', 'modules', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'modules/(?P<slug>[a-z0-9-]+)', 'GET', 'feature', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'modules/(?P<slug>[a-z0-9-]+)', 'POST', 'turn', StorePanel::CAP, [
			'slug' => [ 'type' => 'string', 'required' => true ],
			'on'   => [ 'type' => 'boolean', 'required' => true ],
		], self::class );
	}

	public static function feature( \WP_REST_Request $request ) {
		$slug = sanitize_key( (string) $request['slug'] );
		$meta = ModuleRegistry::instance()->get( $slug );
		if ( ! self::usable( $meta, $slug ) || ! empty( $meta['group'] ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$row = self::row( $slug, $meta );
		if ( $row['tune'] ) {
			$content = StoreAppTune::look( $request );
			if ( is_wp_error( $content ) ) {
				return $content;
			}
			$row += $content;
			if ( in_array( $slug, [ 'urgency-badge', 'trust-badges', 'live-visitor', 'whatsapp-button' ], true ) ) {
				$row['image'] = StoreAppSettings::cover()['image'] ?: wc_placeholder_img_src();
			}
		}
		return $row;
	}

	private static function row( string $slug, array $module ): array {
		$registry = ModuleRegistry::instance();
		$shown    = codela_get_module_display_meta( $slug );
		$page     = sanitize_key( (string) ( $module['page'] ?? '' ) );
		$on       = $registry->is_active( $slug ) && ! StoreAppTune::paused( $slug );
		return [
			'slug'     => $slug,
			'name'     => StoreAppApi::text( (string) ( $shown['title'] ?? '' ) ?: (string) $module['name'] ),
			'about'    => StoreAppApi::text( (string) ( $shown['subtitle'] ?? '' ) ?: (string) $module['desc'] ),
			'on'       => $on,
			// Its own settings are changed here, in the panel.
			'tune'     => $on && StoreAppTune::has( $slug ),
			// A child keeps its own choice while the module above it is off.
			'chosen'   => $registry->is_selected( $slug ),
			'mute'     => $on && self::mute( $slug ),
			// Works through an outside firm: whether one is connected. null for every other module.
			'firm'     => StoreAppConnections::linked( $slug ),
			'settings' => $page && current_user_can( 'manage_options' ) ? StoreAppConnections::settings( $slug ) : '',
		];
	}

	/** May this person turn it on from the Modüller page? */
	public static function offered( string $slug ): bool {
		return self::usable( ModuleRegistry::instance()->get( $slug ), $slug );
	}

	private static function usable( ?array $module, string $slug ): bool {
		return $module && ! ( StoreAppTeam::duty() && in_array( $slug, array_merge( self::MONEY, [ 'kvkk', 'notifications', 'email', 'sms', 'whatsapp', 'marketplace-sync', 'taksit' ] ), true ) ) && ( current_user_can( 'manage_options' ) || in_array( $slug, self::OWNER, true ) ) && empty( $module['settings_only'] ) && ModuleRegistry::instance()->can_activate( $slug );
	}

	/** Opened from the page that needs it, together with the group it stands in. @return true|\WP_Error */
	public static function begin( string $slug ) {
		$registry = ModuleRegistry::instance();
		if ( ! self::offered( $slug ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$registry->migrate_group_selections();
		$above = sanitize_key( (string) ( $registry->get( $slug )['parent'] ?? '' ) );
		if ( $above && ! $registry->is_active( $above ) ) {
			// Opening the group would also wake what the owner once put to sleep in it.
			if ( array_filter( (array) ( $registry->get( $above )['children'] ?? [] ), static fn( $child ) => $child !== $slug && $registry->is_selected( $child ) ) ) {
				return StoreAppApi::fail( 'parent', 409 );
			}
			codela_enable_module( $above );
			$registry->activate( $above );
		}
		codela_enable_module( $slug );
		return $registry->activate( $slug ) && $registry->is_active( $slug ) ? true : StoreAppApi::fail( 'failed', 500 );
	}

	/** It writes to people, but its e-mails go nowhere. */
	public static function mute( string $slug ): bool {
		return in_array( $slug, self::MAILERS, true ) && ! self::mail_works();
	}

	public static function mail_works(): bool {
		return codela_is_module_active( 'email' );
	}

	private static function start_mail(): bool {
		$registry = ModuleRegistry::instance();
		foreach ( [ 'notifications', 'email' ] as $slug ) {
			if ( ! $registry->is_active( $slug ) ) {
				codela_enable_module( $slug );
				$registry->activate( $slug );
			}
		}
		return self::mail_works();
	}

	public static function open_mail() {
		return self::start_mail() ? self::modules() : StoreAppApi::fail( 'failed', 500 );
	}

	public static function modules(): array {
		$registry = ModuleRegistry::instance();
		$rows     = [];
		foreach ( $registry->all() as $slug => $module ) {
			if ( ! empty( $module['parent'] ) || ! self::usable( $module, (string) $slug ) ) {
				continue;
			}
			$row         = self::row( (string) $slug, $module );
			$row['kids'] = [];
			foreach ( empty( $module['group'] ) ? [] : (array) $module['children'] as $child ) {
				if ( self::usable( $registry->get( $child ), $child ) ) {
					$row['kids'][] = self::row( $child, $registry->get( $child ) );
				}
			}
			$rows[] = $row;
		}
		return [ 'rows' => $rows, 'flags' => array_diff_key( StoreAppConnections::flags( StoreAppTeam::narrow() ), [ 'parts' => 0 ] ) ];
	}

	public static function turn( \WP_REST_Request $request ) {
		$registry = ModuleRegistry::instance();
		$slug     = sanitize_key( (string) $request['slug'] );
		$on       = (bool) $request['on'];
		$registry->migrate_group_selections();
		$meta = $registry->get( $slug );
		if ( ! self::usable( $meta, $slug ) || ! empty( $meta['group'] ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		if ( $on && StoreAppConnections::linked( $slug ) ) {
			// A firm is waiting behind it: the modules it needs open with it.
			StoreAppConnections::open( $slug );
		}
		if ( $on && ! $registry->parent_is_active( $slug ) ) {
			$parent = (string) ( $meta['parent'] ?? '' );
			if ( ! self::offered( $parent ) ) {
				return StoreAppApi::fail( 'missing', 404 );
			}
			// Respect a paused group's saved choices. A helper cannot resume an owner's payment features.
			foreach ( $registry->get( $parent )['children'] ?? [] as $other ) {
				if ( $registry->is_selected( $other ) && in_array( $other, self::MONEY, true ) && StoreAppTeam::duty() ) {
					return StoreAppApi::fail( 'forbidden', 403 );
				}
			}
			codela_enable_module( $parent );
			if ( ! $registry->activate( $parent ) || ! $registry->parent_is_active( $slug ) ) {
				return StoreAppApi::fail( 'failed', 409 );
			}
		}
		if ( $on ) {
			// Turning it on again also lifts the block set after a module error, as in wp-admin.
			codela_enable_module( $slug );
		}
		$saved = $on ? $registry->activate( $slug ) : $registry->deactivate( $slug );
		if ( $saved && $on && StoreAppTune::paused( $slug ) ) {
			// On means on here: some modules also have a switch of their own, and one of them is off at first.
			StoreAppTune::module( $slug )->resume();
		}
		if ( $saved && $on && in_array( $slug, self::MAILERS, true ) ) {
			self::start_mail();
		}
		return $saved && $registry->is_active( $slug ) === $on ? self::modules() : StoreAppApi::fail( 'failed', 500 );
	}
}
