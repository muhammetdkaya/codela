<?php
namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** A delegated technical view has no setup tokens, raw logs or update credentials. */
final class StoreAppTechnical {
	public const FIELDS = [
		'cart-recovery' => [ 'retention_days', 'unconsented_retention_minutes' ],
		'fraud' => [ 'review_threshold', 'block_threshold', 'address_repeat_score', 'ip_repeat_score', 'min_amount_score', 'max_amount_score', 'blocked_countries_score' ],
		'eft-notify' => [ 'max_upload_mb' ],
		'delay-monitor' => [ 'check_interval' ],
		'invoice-pdf' => [ 'allowed_pdf_hosts' ],
		'checkout-pro' => [ 'personal_id_capture_purpose', 'personal_id_validation_mode', 'personal_id' ],
		'kvkk' => [ 'consent_sync_enabled', 'consent_sync_auto_sync', 'consent_sync_strict_gate', 'consent_sync_endpoint', 'consent_sync_brand_code' ],
	];
	private const PERFORMANCE = [ 'woo_lightweight_enabled', 'first_entry_feedback_enabled', 'early_html_streaming_enabled' ];

	private static function forms(): array {
		$forms = [];
		if ( 'codela-storefront' === get_template() && function_exists( 'codela_theme_settings_sections' ) ) {
			$current = codela_theme_settings();
			foreach ( codela_theme_settings_sections() as $section ) {
				foreach ( array_intersect_key( $section['fields'], array_flip( self::PERFORMANCE ) ) as $key => $field ) {
					$forms['performance'][ $key ] = (int) ( $current[ $key ] ?? $field['default'] );
				}
			}
		}
		if ( 'codela-storefront' !== get_template() && function_exists( 'codela_storefront_design' ) ) {
			$forms['design'] = array_intersect_key( codela_storefront_design(), array_flip( [ 'fit', 'corner', 'font' ] ) );
		}
		if ( class_exists( \Codela\System\CodelaBrain\ActionRouter::class ) ) {
			$current = (array) get_option( 'codela_settings' );
			$forms['brain'] = [
				'brain_autonomy_enabled' => (int) ( $current['brain_autonomy_enabled'] ?? 0 ),
				'brain_email_alerts_enabled' => (int) ( $current['brain_email_alerts_enabled'] ?? 1 ),
				'brain_email_min_severity' => $current['brain_email_min_severity'] ?? 'warning',
			];
		}
		if ( function_exists( '\Codela\SEO\agency' ) ) {
			$forms['seo'] = [
				'codela_seo_enabled' => (int) get_option( 'codela_seo_enabled', \Codela\SEO\agency() ),
				'codela_seo_indexnow' => (int) get_option( 'codela_seo_indexnow', \Codela\SEO\demo_site() ),
			];
		}
		foreach ( self::FIELDS as $slug => $keys ) {
			if ( ! codela_is_module_active( $slug ) ) { continue; }
			$module = StoreAppTune::module( $slug );
			if ( ! $module ) { continue; }
			$values = 'checkout-pro' === $slug ? $module->identity_fields() : $module->get_settings();
			$forms[ $slug ] = array_intersect_key( $values, array_flip( $keys ) );
		}
		return $forms;
	}

	private static function change_form( string $slug, string $json ): bool {
		$forms = self::forms();
		$values = json_decode( $json, true );
		if ( empty( $forms[ $slug ] ) || ! is_array( $values ) || ! $values || array_filter( $values, static fn( $v ) => ! is_scalar( $v ) ) ) { return false; }
		$allowed = $forms[ $slug ];
		if ( 'kvkk' === $slug ) { $allowed['consent_sync_api_key'] = ''; }
		if ( array_diff_key( $values, $allowed ) ) { return false; }
		if ( 'design' === $slug ) {
			codela_storefront_design_save( $values + $allowed );
			return true;
		}
		if ( 'brain' === $slug ) {
			$next = $values + $allowed;
			if ( ! in_array( $next['brain_email_min_severity'], [ 'warning', 'critical' ], true )
				|| array_diff( [ $next['brain_autonomy_enabled'], $next['brain_email_alerts_enabled'] ], [ '0', '1' ] ) ) { return false; }
			if ( (int) $next['brain_autonomy_enabled'] !== $allowed['brain_autonomy_enabled'] ) {
				$result = \Codela\System\CodelaBrain\ActionRouter::handle( 'brain_set_global_autonomy', [ 'enabled' => $next['brain_autonomy_enabled'] ] );
				if ( is_wp_error( $result ) ) { return false; }
			}
			return ! is_wp_error( \Codela\System\CodelaBrain\ActionRouter::handle( 'brain_set_email_preferences', [
				'enabled' => $next['brain_email_alerts_enabled'], 'min_severity' => $next['brain_email_min_severity'],
			] ) );
		}
		if ( 'performance' === $slug ) {
			return codela_theme_save_appearance( wp_slash( $values + $allowed + codela_theme_settings() ), 'general' );
		}
		if ( 'seo' === $slug ) {
			if ( array_diff( $values, [ '0', '1' ] ) ) { return false; }
			foreach ( $values as $key => $value ) { update_option( $key, rest_sanitize_boolean( $value ) ); }
			return true;
		}
		if ( isset( $values['check_interval'] ) && ! in_array( $values['check_interval'], [ 'daily', 'twicedaily' ], true ) ) { return false; }
		$module = StoreAppTune::module( $slug );
		return match ( $slug ) {
			'checkout-pro' => $module->change_identity( $values ),
			'kvkk' => $module->change_sync( $values ),
			default => $module->technical_change( $values ),
		};
	}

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
			'kind' => StoreApp::service() ? 'service' : 'shop',
			'region' => codela_get_site_region(), 'errors' => $errors,
			'mail' => ! empty( $settings['error_mail'] ), 'debug' => ! empty( $settings['debug'] ),
			'encrypted' => ! empty( $identity['active'] ), 'pdf' => ! empty( $identity['pdf']['present'] ),
			'plugin' => ! empty( $plugins->response[ plugin_basename( CODELA_PLUGIN_FILE ) ] ),
			'theme' => ! empty( $themes->response['codela-storefront'] ),
		];
		if ( current_user_can( 'manage_options' ) ) {
			$data['forms'] = self::forms();
			if ( function_exists( 'codela_sf_optimize_existing_image' ) ) {
				$data['media'] = wp_image_editor_supports( [ 'mime_type' => 'image/webp' ] ) ? wp_create_nonce( 'codela_sf_optimize_media' ) : '';
			}
			if ( isset( $data['forms']['kvkk'] ) ) {
				$terms = StoreAppTune::module( 'kvkk' );
				$mapping = $terms->get_settings()['buyer_field_mappings'];
				$data['buyer'] = [ 'mappings' => $mapping, 'revision' => $terms::buyer_field_mapping_revision( $mapping ), 'nonce' => wp_create_nonce( 'codela_kvkk_buyer_data' ) ];
				$legacy = $terms->get_legacy_migration_state();
				if ( ! empty( $legacy['enabled'] ) ) {
					$data['legacy'] = [
						'scan' => wp_create_nonce( 'codela_kvkk_legacy_scan' ), 'import' => wp_create_nonce( 'codela_kvkk_legacy_import' ),
						'url' => admin_url( 'admin-post.php' ), 'count' => (int) ( $legacy['detection']['candidate_order_count'] ?? 0 ),
						'state' => $legacy['scan']['status'] ?? '', 'job' => $legacy['job']['status'] ?? '',
					];
				}
			}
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
		if ( str_starts_with( $key, 'form-' ) ) {
			return self::change_form( substr( $key, 5 ), (string) $value ) ? self::read() : StoreAppApi::fail( 'invalid' );
		}
		if ( 'updates' === $key ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
			wp_update_plugins();
			wp_update_themes();
			return self::read();
		}
		if ( 'region' === $key && in_array( $value, [ 'TR', 'EU', 'US', 'global' ], true ) ) {
			$settings['region'] = $value;
		} elseif ( StoreApp::KIND === $key && in_array( $value, [ 'shop', 'service' ], true ) ) {
			$settings[ $key ] = $value;
			StoreAppNotices::flush();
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
