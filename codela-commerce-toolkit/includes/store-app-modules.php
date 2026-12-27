<?php
/**
 * Data for the store app's Modüller page: which Codela modules are on.
 *
 * The switches are the plugin's own (ModuleRegistry); wp-admin shows the same
 * state. An administrator sees all of them. The store owner sees those that work
 * as soon as they are on; the ones that need keys, rates or legal texts first
 * stay with the administrator.
 */

namespace Codela\Includes;

use Codela\Core\ModuleRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppModules {

	private const OWNER = [
		'growth', 'live-visitor', 'delivery-eta', 'urgency-badge', 'trust-badges', 'free-shipping-bar',
		'cart-recovery', 'review-request', 'bank-transfer', 'eft-notify', 'payment-reminder',
		'checkout', 'checkout-pro', 'address', 'gift-wrap', 'finance', 'invoice-pdf', 'accounting-export', 'quote-pdf',
		'shipping', 'cargo-tracking', 'delay-monitor', 'stock-alert', 'helpdesk', 'fraud',
	];

	public static function register(): void {
		StoreAppApi::route( 'modules', 'GET', 'modules', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'modules/(?P<slug>[a-z0-9-]+)', 'POST', 'turn', StorePanel::CAP, [
			'slug' => [ 'type' => 'string', 'required' => true ],
			'on'   => [ 'type' => 'boolean', 'required' => true ],
		], self::class );
	}

	private static function row( string $slug, array $module ): array {
		$registry = ModuleRegistry::instance();
		$shown    = codela_get_module_display_meta( $slug );
		$page     = sanitize_key( (string) ( $module['page'] ?? '' ) );
		return [
			'slug'     => $slug,
			'name'     => StoreAppApi::text( (string) ( $shown['title'] ?? '' ) ?: (string) $module['name'] ),
			'about'    => StoreAppApi::text( (string) ( $shown['subtitle'] ?? '' ) ?: (string) $module['desc'] ),
			'on'       => $registry->is_active( $slug ),
			// A child keeps its own choice while the module above it is off.
			'chosen'   => $registry->is_selected( $slug ),
			'settings' => $page && current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=' . $page ) : '',
		];
	}

	private static function usable( ?array $module, string $slug ): bool {
		return $module && ( current_user_can( 'manage_options' ) || in_array( $slug, self::OWNER, true ) ) && empty( $module['settings_only'] ) && ModuleRegistry::instance()->can_activate( $slug );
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
		return [ 'rows' => $rows ];
	}

	public static function turn( \WP_REST_Request $request ) {
		$registry = ModuleRegistry::instance();
		$slug     = sanitize_key( (string) $request['slug'] );
		$on       = (bool) $request['on'];
		$registry->migrate_group_selections();
		if ( ! self::usable( $registry->get( $slug ), $slug ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		if ( ! $registry->parent_is_active( $slug ) ) {
			return StoreAppApi::fail( 'parent', 409 );
		}
		if ( $on ) {
			// Turning it on again also lifts the block set after a module error, as in wp-admin.
			codela_enable_module( $slug );
		}
		$saved = $on ? $registry->activate( $slug ) : $registry->deactivate( $slug );
		return $saved && $registry->is_active( $slug ) === $on ? self::modules() : StoreAppApi::fail( 'failed', 500 );
	}
}
