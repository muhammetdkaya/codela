<?php
namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** A delegated technical view has no setup tokens, raw logs or update credentials. */
final class StoreAppTechnical {
	public static function register(): void {
		StoreAppApi::route( 'technical', 'GET', 'read', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'technical', 'POST', 'save', 'manage_options', [
			'key' => [ 'type' => 'string', 'required' => true ], 'value' => [ 'type' => 'string' ],
		], self::class );
		StoreAppApi::route( 'technical/links', 'GET', 'links', StorePanel::CAP, [], StoreAppConnections::class );
	}

	public static function read(): array {
		$settings = (array) get_option( 'codela_settings' );
		$errors = [];
		foreach ( codela_get_recent_system_logs( 100 ) as $entry ) {
			$row = (array) $entry;
			if ( (int) $row['id'] <= (int) ( $settings['seen_error'] ?? 0 ) ) { continue; }
			$detail = codela_decode_log_data( $row['data'] );
			if ( 'danger' === ( $detail['severity'] ?? '' ) ) {
				$errors[] = [ 'id' => (int) $row['id'], 'time' => $row['created_at'], 'source' => sanitize_key( $row['module'] ), 'event' => sanitize_key( $row['event'] ) ];
			}
		}
		$plugins = get_site_transient( 'update_plugins' );
		$themes = get_site_transient( 'update_themes' );
		$identity = \Codela\Identity\IdentitySetup::snapshot();
		$data = [
			'region' => codela_get_site_region(), 'errors' => $errors,
			'mail' => ! empty( $settings['error_mail'] ), 'debug' => ! empty( $settings['debug'] ),
			'encrypted' => ! empty( $identity['active'] ), 'pdf' => ! empty( $identity['pdf']['present'] ),
			'plugin' => ! empty( $plugins->response[ plugin_basename( CODELA_PLUGIN_FILE ) ] ),
			'theme' => ! empty( $themes->response['codela-storefront'] ),
		];
		if ( current_user_can( 'manage_options' ) ) {
			$data['ready'] = ! empty( $identity['readiness']['ready'] );
			$data['ajax'] = admin_url( 'admin-ajax.php' );
			$data['identity'] = wp_create_nonce( 'codela_identity_setup' );
			$data['reset'] = wp_create_nonce( 'codela_theme_demo' );
			$data['apply'] = wp_create_nonce( 'codela_apply_presets' );
			$data['preset'] = codela_theme_preset_is_active( 'agency' ) ? 'agency' : 'commerce';
		}
		return $data;
	}

	public static function save( $r ) {
		if ( ! current_user_can( 'manage_options' ) ) { return StoreAppApi::fail( 'forbidden', 403 ); }
		$settings = (array) get_option( 'codela_settings' );
		$key = $r['key'];
		$value = $r['value'];
		if ( 'updates' === $key ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
			wp_update_plugins();
			wp_update_themes();
			return self::read();
		}
		if ( 'region' === $key && in_array( $value, [ 'TR', 'EU', 'US', 'global' ], true ) ) {
			$settings['region'] = $value;
		} elseif ( in_array( $key, [ 'debug', 'error_mail' ], true ) && in_array( $value, [ '0', '1' ], true ) ) {
			$settings[ $key ] = (int) $value;
		} elseif ( 'seen' === $key ) {
			$settings['seen_error'] = max( (int) ( $settings['seen_error'] ?? 0 ), (int) ( self::read()['errors'][0]['id'] ?? 0 ) );
		} else {
			return StoreAppApi::fail( 'invalid' );
		}
		$changed = 'region' === $key && codela_get_site_region() !== $value;
		update_option( 'codela_settings', $settings, false );
		if ( $changed ) {
			\Codela\Core\RegionData::flush();
			\Codela\Core\LocaleData::flush();
			$checkout = codela_b64_unserialize( get_option( 'codela_checkout_pro_settings', null ) );
			if ( ! empty( $checkout['billing_show_personal_id'] ) ) { update_option( 'codela_identity_review_required', 1, false ); }
		}
		return self::read();
	}
}

add_action( 'codela_system_error_logged', static function () {
	if ( empty( get_option( 'codela_settings' )['error_mail'] ) || get_transient( 'codela_error_mail_sent' ) ) { return; }
	set_transient( 'codela_error_mail_sent', 1, HOUR_IN_SECONDS );
	wp_mail( get_option( 'admin_email' ), 'Codela hata bildirimi', 'Teknik ayarlar bölümünde yeni bir hata kaydı var.' );
} );
