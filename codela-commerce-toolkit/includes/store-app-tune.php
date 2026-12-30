<?php
/**
 * The settings of a module as the store owner changes them in the panel (P1-61).
 *
 * The module says which of its settings may be changed there (panel_keys) and
 * reads, cleans and keeps them itself, by the same methods as its form in
 * WordPress. Words and layout are in store-app/assets/tune.js.
 */

namespace Codela\Includes;

use Codela\Core\ModuleBase;
use Codela\Core\ModuleRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppTune {

	public static function register(): void {
		$slug = [ 'slug' => [ 'type' => 'string', 'required' => true ] ];
		StoreAppApi::route( 'modules/(?P<slug>[a-z0-9-]+)/settings', 'GET', 'look', StorePanel::CAP, $slug, self::class );
		StoreAppApi::route( 'modules/(?P<slug>[a-z0-9-]+)/settings', 'POST', 'change', StorePanel::CAP, $slug + [ 'answers' => [ 'type' => 'object', 'required' => true ] ], self::class );
	}

	/** The module's own object; one that has just been turned on does not run yet, but its settings can be read. */
	public static function module( string $slug ): ?ModuleBase {
		$module = codela_suite()->get_module( $slug );
		if ( ! $module ) {
			$meta  = (array) ModuleRegistry::instance()->get( $slug );
			$class = (string) ( $meta['class'] ?? '' );
			$file  = rtrim( (string) ( $meta['base_dir'] ?? '' ), '/\\' ) . '/class-module.php';
			// One that was stopped after an error is not touched here either.
			if ( '' === $class || codela_is_module_disabled( $slug ) || ! ( class_exists( $class ) || ( is_readable( $file ) && codela_guarded_require_module( $slug, $file ) ) ) ) {
				return null;
			}
			$module = class_exists( $class ) ? new $class( codela_suite() ) : null;
		}
		return $module instanceof ModuleBase ? $module : null;
	}

	/** On, but paused in its own settings: it does nothing. */
	public static function paused( string $slug ): bool {
		$module = self::module( $slug );
		return $module && $module->paused();
	}

	/** Has it anything to set in the panel? */
	public static function has( string $slug ): bool {
		$module = self::module( $slug );
		return $module && $module->panel_values();
	}

	/** Its page in the panel, for the settings screen in WordPress; '' while the panel is off. */
	public static function address( string $slug ): string {
		return StoreApp::enabled() && ModuleRegistry::instance()->is_active( $slug ) && StoreAppModules::offered( $slug ) && self::has( $slug ) ? StoreApp::url( "ayarlar/moduller/$slug/ayar" ) : '';
	}

	private static function open( \WP_REST_Request $request ) {
		$slug = sanitize_key( (string) $request['slug'] );
		if ( ! StoreAppModules::offered( $slug ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		return ModuleRegistry::instance()->is_active( $slug ) && self::has( $slug ) ? $slug : StoreAppApi::fail( 'missing', 404 );
	}

	private static function answer( string $slug ): array {
		$meta = (array) ModuleRegistry::instance()->get( $slug );
		return [
			'slug'      => $slug,
			'parent'    => (string) ( $meta['parent'] ?? '' ),
			'statuses'  => 'accounting-export' === $slug ? wc_get_order_statuses() : null,
			'test'      => in_array( $slug, [ 'sms', 'whatsapp' ], true ) && current_user_can( 'manage_options' ) ? [ 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'codela_' . $slug . '_test' ) ] : null,
			'upload'    => 'marketplace-sync' === $slug && current_user_can( 'manage_woocommerce' ) ? [ 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'codela_marketplace_manual_sync' ) ] : null,
			'values'    => self::module( $slug )->panel_values(),
			// What a message can go through besides e-mail.
			'ways'      => array_values( array_filter( [ 'whatsapp', 'sms' ], 'codela_is_module_active' ) ),
			'mute'      => StoreAppModules::mute( $slug ),
			'wordpress' => current_user_can( 'manage_options' ) ? StoreAppConnections::settings( $slug ) : '',
		];
	}

	public static function look( \WP_REST_Request $request ) {
		$slug = self::open( $request );
		return is_wp_error( $slug ) ? $slug : self::answer( $slug );
	}

	public static function change( \WP_REST_Request $request ) {
		$slug = self::open( $request );
		if ( is_wp_error( $slug ) ) {
			return $slug;
		}
		$wrong = self::module( $slug )->panel_change( (array) $request['answers'] );
		return '' === $wrong ? self::answer( $slug ) : StoreAppApi::fail( $wrong, 409 );
	}
}
