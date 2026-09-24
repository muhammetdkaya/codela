<?php
/**
 * IdentitySetup — admin AJAX endpoints for the identity-encryption setup wizard.
 *
 * All endpoints require `manage_options` (the site owner) + a scoped nonce. The
	 * wizard's job is to hand the owner an offline recovery file, require a real
	 * restore/canary check, install the keyring + independent audit key outside
	 * the database, then flip the DB enable flag. Secrets are never stored in an
	 * option or setup transient. See docs/codela-identity-pdf-production-rollout.md.
 *
 * @package Codela\Identity
 */

namespace Codela\Identity;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class IdentitySetup {

	const ENABLE_OPTION         = 'codela_identity_encrypted_writes';
	const NONCE_ACTION          = 'codela_identity_setup';
	const PDF_BACKUP_ACK_OPTION = 'codela_private_pdf_backup_ack';
	const RECOVERY_BACKUP_FORMAT = 'codela-identity-recovery-backup';
	const RECOVERY_BACKUP_VERSION = 1;
	const SETUP_TOKEN_TTL        = 600;
	const SETUP_TOKEN_PREFIX     = 'codela_identity_setup_';
	const SETUP_TOKEN_LOCK_PREFIX = 'codela_identity_setup_lock_';

	/** Register the AJAX endpoints. No-op unless WordPress hooks exist. */
	public static function register() : void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		$map = [
			'codela_identity_status'          => 'ajax_status',
			'codela_identity_generate'        => 'ajax_generate',
			'codela_identity_verify'          => 'ajax_verify',
			'codela_identity_activate'        => 'ajax_activate',
			'codela_identity_deactivate'      => 'ajax_deactivate',
			'codela_identity_validate_keyring' => 'ajax_verify_backup',
			'codela_identity_verify_backup'   => 'ajax_verify_backup',
			'codela_identity_write_wpconfig'  => 'ajax_write_wpconfig',
			'codela_private_pdf_key_export'   => 'ajax_pdf_key_export',
		];
		foreach ( $map as $action => $method ) {
			add_action( 'wp_ajax_' . $action, [ self::class, $method ] );
		}
	}

	/** Shared site-owner gate; each AJAX entry point verifies its scoped nonce. */
	private static function guard() : void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Security verification failed.', 'codela-commerce-toolkit' ) ], 403 );
		}
	}

	/** Prevent secret-bearing setup requests/responses from being cached. */
	private static function secret_response_headers() : array {
		return [
			'Cache-Control: no-store, no-cache, must-revalidate, max-age=0',
			'Pragma: no-cache',
			'X-Content-Type-Options: nosniff',
		];
	}

	/** Prevent secret-bearing setup requests/responses from being cached. */
	private static function send_secret_response_headers() : void {
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		if ( ! headers_sent() ) {
			foreach ( self::secret_response_headers() as $header ) {
				header( $header, true );
			}
		}
	}

	/** Live keyring health as the wizard sees it. */
	private static function live_state() : array {
		$constant_present = defined( 'CODELA_IDENTITY_KEYRING' )
			|| ( function_exists( 'has_filter' ) && has_filter( 'codela_identity_keyring_json' ) );
		$healthy      = false;
		$fingerprints = [];
		$active_key   = '';
		if ( function_exists( 'codela_identity_vault' ) ) {
			try {
				$health       = codela_identity_vault()->health();
				$healthy      = ! empty( $health['ready_for_encrypted_writes'] );
			} catch ( \Throwable $e ) {
				$healthy = false;
			}
		}
		try {
			$provider     = LocalKeyringProvider::from_environment();
			$fingerprints = $provider->is_ready() ? $provider->key_fingerprints() : [];
			$active_key   = (string) ( $provider->is_ready() ? $provider->active_key_id() : '' );
		} catch ( \Throwable $e ) {
			$fingerprints = [];
		}
		$enabled = function_exists( 'codela_identity_encrypted_writes_enabled' )
			&& codela_identity_encrypted_writes_enabled();
		$active  = class_exists( __NAMESPACE__ . '\\OrderIdentityStore' ) && OrderIdentityStore::is_enabled();

		return [
			'keyring_present' => (bool) ( $constant_present || ! empty( $fingerprints ) ),
			'healthy'         => (bool) $healthy,
			'flag_on'         => (bool) $enabled,
			'active'          => (bool) $active,
			'fingerprints'    => $fingerprints,
			'active_key_id'   => $active_key,
			'constant_forced' => defined( 'CODELA_IDENTITY_ENCRYPTED_WRITES' ),
			'constant_forced_on' => defined( 'CODELA_IDENTITY_ENCRYPTED_WRITES' ) && true === CODELA_IDENTITY_ENCRYPTED_WRITES,
		];
	}

	/** Public read-only snapshot for server-side rendering of the settings panel. */
	public static function snapshot() : array {
		return self::status_payload();
	}

	public static function ajax_status() : void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::guard();
		wp_send_json_success( self::status_payload() );
	}

	private static function status_payload() : array {
		$state = self::live_state();
		$ready = self::activation_readiness();
		$state['pdf']        = self::pdf_key_state();
		$state['stats']      = self::protection_stats();
		$state['readiness']  = $ready;
		// A contract-PDF key export cannot prove that an IdentityVault recovery
		// drill succeeded. Keep the states separate even while older UI code still
		// reads the backup_ack alias.
		$state['identity_backup_verified'] = ! empty( $ready['recovery_drill'] );
		$state['backup_ack']                = $state['identity_backup_verified'];
		$state['pdf_backup_ack']            = ( 'yes' === get_option( self::PDF_BACKUP_ACK_OPTION, 'no' ) );
		return $state;
	}

	/**
	 * Build a secret-free activation preflight.
	 *
	 * IdentityOps::health_report() includes the current enable flag in
	 * `production_ready`. Before activation that flag is expected to be off, so
	 * this projection evaluates every independent prerequisite. The real
	 * `production_ready` value is checked again after the flag is persisted.
	 *
	 * @return array{vault:bool,recovery_drill:bool,audit_integrity_key:bool,audit_table:bool,audit_storage:bool,ready:bool,missing:array<int,string>}
	 */
	private static function activation_readiness() : array {
		$health = [];
		try {
			$health = IdentityOps::health_report();
		} catch ( \Throwable $e ) {
			$health = [];
		}
		return self::activation_readiness_from_health( $health );
	}

	/** Pure projection extracted for deterministic readiness-gate tests. */
	private static function activation_readiness_from_health( array $health ) : array {
		$gates = [
			'vault'               => ! empty( $health['ready_for_encrypted_writes'] ),
			'recovery_drill'      => ! empty( $health['recovery_drill_verified'] ),
			'audit_integrity_key' => ! empty( $health['audit_integrity_external'] ),
			'audit_table'         => ! empty( $health['audit_table_ready'] ),
			'audit_storage'       => ! empty( $health['audit_storage_healthy'] ),
		];
		$missing = [];
		foreach ( $gates as $gate => $passed ) {
			if ( ! $passed ) {
				$missing[] = $gate;
			}
		}

		return $gates + [
			'ready'   => empty( $missing ),
			'missing' => $missing,
		];
	}

	/** Persist and read back the DB switch; false is valid only when unchanged. */
	private static function persist_enable_flag( string $value ) : bool {
		$before  = (string) get_option( self::ENABLE_OPTION, 'no' );
		$updated = update_option( self::ENABLE_OPTION, $value, false );
		$after   = (string) get_option( self::ENABLE_OPTION, 'no' );
		return $value === $after && ( false !== $updated || $value === $before );
	}

	/**
	 * Best-effort, cached protection counts for the panel. A read-only COUNT and a
	 * bounded directory listing, memoized for 10 minutes so a settings-page view
	 * never runs them more than once in a while. Any failure degrades to zero.
	 *
	 * @return array{identity_records:int,pdf_files:int}
	 */
	public static function protection_stats() : array {
		$cached = function_exists( 'get_transient' ) ? get_transient( 'codela_security_stats' ) : false;
		if ( is_array( $cached ) && isset( $cached['identity_records'], $cached['pdf_files'] ) ) {
			return $cached;
		}

		$identity = 0;
		$pdf      = 0;

		try {
			global $wpdb;
			$hpos = class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' )
				&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
			$meta = OrderIdentityStore::SNAPSHOT_META;
			if ( $hpos ) {
				$table    = $wpdb->prefix . 'wc_orders_meta';
				$identity = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE meta_key = %s", $meta ) ); // phpcs:ignore WordPress.DB
			} else {
				$identity = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", $meta ) ); // phpcs:ignore WordPress.DB
			}
		} catch ( \Throwable $e ) {
			$identity = 0;
		}

		try {
			$uploads = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : [];
			if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
				$dir   = rtrim( str_replace( '\\', '/', (string) $uploads['basedir'] ), '/' ) . '/codela-private/contract-pdfs';
				$files = glob( $dir . '/*/*.pdf' );
				$pdf   = is_array( $files ) ? count( $files ) : 0;
			}
		} catch ( \Throwable $e ) {
			$pdf = 0;
		}

		$stats = [ 'identity_records' => max( 0, $identity ), 'pdf_files' => max( 0, $pdf ) ];
		if ( function_exists( 'set_transient' ) ) {
			set_transient( 'codela_security_stats', $stats, 10 * ( defined( 'MINUTE_IN_SECONDS' ) ? MINUTE_IN_SECONDS : 60 ) );
		}
		return $stats;
	}

	/** Return the active key's non-reversible fingerprint. */
	private static function active_key_fingerprint( LocalKeyringProvider $provider ) : string {
		if ( ! $provider->is_ready() ) {
			return '';
		}
		$active = $provider->active_key_id();
		if ( is_wp_error( $active ) ) {
			return '';
		}
		$fps = $provider->key_fingerprints();
		return isset( $fps[ (string) $active ] ) ? (string) $fps[ (string) $active ] : '';
	}

	/** Strictly decode the independently generated, canonical base64 audit key. */
	private static function decode_audit_integrity_key( string $encoded ) {
		if ( ! preg_match( '/\A[A-Za-z0-9+\/]{43}=\z/', $encoded ) ) {
			return new \WP_Error( 'invalid_audit_key', __( 'The backup audit-integrity key is invalid.', 'codela-commerce-toolkit' ) );
		}
		$raw = base64_decode( $encoded, true );
		if ( ! is_string( $raw ) || 32 !== strlen( $raw ) || ! hash_equals( base64_encode( $raw ), $encoded ) ) {
			return new \WP_Error( 'invalid_audit_key', __( 'The backup audit-integrity key is invalid.', 'codela-commerce-toolkit' ) );
		}
		return $raw;
	}

	/** Non-reversible binding used in setup transients; never stores key material. */
	private static function audit_key_fingerprint( string $raw ) : string {
		return substr( hash( 'sha256', 'codela-identity-audit-fingerprint/v1|' . $raw ), 0, 32 );
	}

	/**
	 * Read a candidate keyring supplied by the owner during a legacy setup
	 * completion. Accept the raw JSON, a current recovery JSON, or the old
	 * wizard's define-line text backup; never read/echo the live keyring here.
	 */
	private static function keyring_from_owner_backup( string $raw ) : string {
		if ( '' === trim( $raw ) || strlen( $raw ) > 16384 ) {
			return '';
		}
		$trimmed = trim( $raw );
		$data    = json_decode( $trimmed, true );
		if ( is_array( $data ) && is_string( $data['keyring_json'] ?? null ) ) {
			return trim( (string) $data['keyring_json'] );
		}
		if ( is_array( $data ) && isset( $data['active_key_id'], $data['keys'] ) ) {
			return $trimmed;
		}
		if ( preg_match( "/define\(\s*['\"]CODELA_IDENTITY_KEYRING['\"]\s*,\s*'([^'\r\n]+)'\s*\)\s*;/", $raw, $match ) ) {
			return trim( (string) $match[1] );
		}
		return '';
	}

	/**
	 * Create the portable recovery file returned only to the current admin.
	 * Nothing in this payload is written to the database by the setup flow.
	 *
	 * @return array{json:string,keyring_fingerprint:string,audit_fingerprint:string}|\WP_Error
	 */
	private static function create_recovery_backup( string $keyring, string $audit_key ) {
		$provider = LocalKeyringProvider::from_json( $keyring );
		$key_fp   = self::active_key_fingerprint( $provider );
		$audit    = self::decode_audit_integrity_key( $audit_key );
		if ( '' === $key_fp || is_wp_error( $audit ) ) {
			return new \WP_Error( 'backup_generation_failed', __( 'A recovery backup could not be generated on this server.', 'codela-commerce-toolkit' ) );
		}
		$audit_fp = self::audit_key_fingerprint( $audit );
		$source   = 'new';
		try {
			$live = LocalKeyringProvider::from_environment();
			if ( $live->is_ready() && hash_equals( self::active_key_fingerprint( $live ), $key_fp ) ) {
				$source = 'existing';
			}
		} catch ( \Throwable $e ) {
			$source = 'new';
		}
		$json     = wp_json_encode_compat( [
			'format'                  => self::RECOVERY_BACKUP_FORMAT,
			'version'                 => self::RECOVERY_BACKUP_VERSION,
			'created_at'              => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'keyring_fingerprint'     => $key_fp,
			'audit_key_fingerprint'   => $audit_fp,
			'keyring_json'            => $keyring,
			'audit_integrity_key'     => $audit_key,
			'keyring_source'           => $source,
		], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		if ( '' === $json ) {
			return new \WP_Error( 'backup_generation_failed', __( 'A recovery backup could not be generated on this server.', 'codela-commerce-toolkit' ) );
		}
		return [
			'json'                => $json,
			'keyring_fingerprint' => $key_fp,
			'audit_fingerprint'   => $audit_fp,
		];
	}

	/**
	 * Parse and exercise an uploaded recovery file entirely in request memory.
	 * The candidate keyring must pass a real AEAD seal/open canary and every
	 * fingerprint in the file must match the independently recomputed value.
	 *
	 * @return array{keyring:string,audit_key:string,keyring_fingerprint:string,audit_fingerprint:string}|\WP_Error
	 */
	private static function parse_and_verify_recovery_backup( string $raw ) {
		if ( '' === trim( $raw ) || strlen( $raw ) > 16384 ) {
			return new \WP_Error( 'invalid_backup', __( 'Select the recovery backup downloaded in the previous step.', 'codela-commerce-toolkit' ) );
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data )
			|| self::RECOVERY_BACKUP_FORMAT !== (string) ( $data['format'] ?? '' )
			|| self::RECOVERY_BACKUP_VERSION !== (int) ( $data['version'] ?? 0 )
			|| ! is_string( $data['keyring_json'] ?? null )
			|| ! is_string( $data['audit_integrity_key'] ?? null )
			|| ! is_string( $data['keyring_fingerprint'] ?? null )
			|| ! is_string( $data['audit_key_fingerprint'] ?? null )
			|| ! is_string( $data['created_at'] ?? null )
			|| ! preg_match( '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/', (string) $data['created_at'] )
		) {
			return new \WP_Error( 'invalid_backup', __( 'That file is not a valid Codela IdentityVault recovery backup.', 'codela-commerce-toolkit' ) );
		}

		$keyring  = trim( (string) $data['keyring_json'] );
		$audit_b64 = trim( (string) $data['audit_integrity_key'] );
		$provider = LocalKeyringProvider::from_json( $keyring );
		$key_fp   = self::active_key_fingerprint( $provider );
		if ( '' === $key_fp || ! preg_match( '/\A[a-f0-9]{16}\z/', (string) $data['keyring_fingerprint'] )
			|| ! hash_equals( $key_fp, (string) $data['keyring_fingerprint'] ) ) {
			return new \WP_Error( 'backup_fingerprint_mismatch', __( 'The recovery backup fingerprint does not match its keyring.', 'codela-commerce-toolkit' ) );
		}

		$audit_raw = self::decode_audit_integrity_key( $audit_b64 );
		if ( is_wp_error( $audit_raw ) ) {
			return $audit_raw;
		}
		$audit_fp = self::audit_key_fingerprint( $audit_raw );
		if ( ! preg_match( '/\A[a-f0-9]{32}\z/', (string) $data['audit_key_fingerprint'] )
			|| ! hash_equals( $audit_fp, (string) $data['audit_key_fingerprint'] ) ) {
			return new \WP_Error( 'backup_fingerprint_mismatch', __( 'The recovery backup fingerprint does not match its audit-integrity key.', 'codela-commerce-toolkit' ) );
		}

		$health = ( new IdentityVault( $provider ) )->health();
		if ( empty( $health['ready_for_encrypted_writes'] ) || 'ok' !== (string) ( $health['canary'] ?? '' ) ) {
			return new \WP_Error( 'backup_canary_failed', __( 'The backup keyring failed its encryption and recovery self-test.', 'codela-commerce-toolkit' ) );
		}

		return [
			'keyring'               => $keyring,
			'audit_key'             => $audit_b64,
			'keyring_fingerprint'   => $key_fp,
			'audit_fingerprint'     => $audit_fp,
		];
	}

	/** Setup-token records contain only user id, expiry and non-reversible fingerprints. */
	private static function setup_token_name( string $kind, string $token ) : string {
		return self::SETUP_TOKEN_PREFIX . $kind . '_' . hash( 'sha256', $token );
	}

	/** @return string|\WP_Error */
	private static function issue_setup_token( string $kind, string $key_fp, string $audit_fp ) {
		if ( ! in_array( $kind, [ 'generation', 'write' ], true )
			|| ! function_exists( 'set_transient' )
			|| ! function_exists( 'get_transient' )
			|| (int) get_current_user_id() <= 0 ) {
			return new \WP_Error( 'token_unavailable', __( 'A secure setup session could not be created. Reload the page and try again.', 'codela-commerce-toolkit' ) );
		}
		try {
			$token = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'token_unavailable', __( 'A secure setup session could not be created. Reload the page and try again.', 'codela-commerce-toolkit' ) );
		}
		$record = [
			'kind'                  => $kind,
			'user_id'               => (int) get_current_user_id(),
			'expires_at'            => time() + self::SETUP_TOKEN_TTL,
			'keyring_fingerprint'   => $key_fp,
			'audit_fingerprint'     => $audit_fp,
		];
		$name = self::setup_token_name( $kind, $token );
		set_transient( $name, $record, self::SETUP_TOKEN_TTL );
		$readback = get_transient( $name );
		if ( ! is_array( $readback ) || $record !== $readback ) {
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( $name );
			}
			return new \WP_Error( 'token_unavailable', __( 'A secure setup session could not be created. Reload the page and try again.', 'codela-commerce-toolkit' ) );
		}
		return $token;
	}

	/** Consume a user-bound setup token exactly once. */
	private static function consume_setup_token( string $kind, string $token, string $key_fp, string $audit_fp ) {
		if ( ! in_array( $kind, [ 'generation', 'write' ], true )
			|| ! preg_match( '/\A[A-Za-z0-9_-]{43}\z/', $token )
			|| ! function_exists( 'get_transient' )
			|| ! function_exists( 'delete_transient' )
			|| ! function_exists( 'add_option' )
			|| ! function_exists( 'delete_option' ) ) {
			return new \WP_Error( 'invalid_setup_token', __( 'The secure setup session is invalid or expired. Start setup again.', 'codela-commerce-toolkit' ) );
		}
		$token_hash = hash( 'sha256', $token );
		$lock_name  = self::SETUP_TOKEN_LOCK_PREFIX . $kind . '_' . $token_hash;
		if ( ! add_option( $lock_name, time(), '', false ) ) {
			return new \WP_Error( 'setup_token_busy', __( 'The secure setup session is already being used. Reload the page and try again.', 'codela-commerce-toolkit' ) );
		}
		$retain_consumed_marker = false;
		try {
			$name   = self::setup_token_name( $kind, $token );
			$record = get_transient( $name );
			if ( ! is_array( $record )
				|| $kind !== (string) ( $record['kind'] ?? '' )
				|| (int) get_current_user_id() !== (int) ( $record['user_id'] ?? 0 )
				|| time() > (int) ( $record['expires_at'] ?? 0 )
				|| ! is_string( $record['keyring_fingerprint'] ?? null )
				|| ! is_string( $record['audit_fingerprint'] ?? null )
				|| ! hash_equals( (string) $record['keyring_fingerprint'], $key_fp )
				|| ! hash_equals( (string) $record['audit_fingerprint'], $audit_fp )
			) {
				return new \WP_Error( 'invalid_setup_token', __( 'The secure setup session is invalid or expired. Start setup again.', 'codela-commerce-toolkit' ) );
			}
			// Delete only after every binding check passes. From this point onward the
			// DB option becomes a durable consumed marker: it is intentionally retained
			// so a failed/lagging transient deletion can never make this token replayable.
			// Wrong backup/user checks above still release the mutex and may retry.
			$retain_consumed_marker = true;
			delete_transient( $name );
			if ( false !== get_transient( $name ) ) {
				return new \WP_Error( 'setup_token_consume_failed', __( 'The secure setup session could not be consumed safely. Start setup again.', 'codela-commerce-toolkit' ) );
			}
			return true;
		} finally {
			if ( ! $retain_consumed_marker ) {
				delete_option( $lock_name );
			}
		}
	}

	public static function ajax_generate() : void {
		self::send_secret_response_headers();
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::guard();
		$keyring = '';
		$live    = LocalKeyringProvider::from_environment();
		if ( defined( 'CODELA_IDENTITY_KEYRING' ) && ! $live->is_ready() ) {
			wp_send_json_error( [ 'message' => __( 'A keyring was found but failed its self-test. Check that the line was pasted exactly.', 'codela-commerce-toolkit' ) ] );
		}
		if ( $live->is_ready() ) {
			// Upgrade path for an older keyring-only installation. The live secret
			// is deliberately never returned: the owner must supply their offline
			// backup and its fingerprint must match the configured provider.
			if ( defined( 'CODELA_IDENTITY_AUDIT_INTEGRITY_KEY' ) || defined( 'CODELA_IDENTITY_RECOVERY_VERIFIED_AT' ) ) {
				wp_send_json_error( [ 'message' => __( 'This site has a partial IdentityVault configuration. Complete or remove the existing audit and recovery constants manually before continuing.', 'codela-commerce-toolkit' ) ] );
			}
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve backup bytes: the bounded parser below validates structure, key readiness and fingerprints before use.
			$owner_backup = isset( $_POST['existing_backup'] ) && is_string( $_POST['existing_backup'] ) ? wp_unslash( $_POST['existing_backup'] ) : '';
			$keyring      = self::keyring_from_owner_backup( $owner_backup );
			$candidate    = LocalKeyringProvider::from_json( $keyring );
			$candidate_fp = self::active_key_fingerprint( $candidate );
			$live_fp      = self::active_key_fingerprint( $live );
			if ( '' === $candidate_fp || '' === $live_fp || ! hash_equals( $live_fp, $candidate_fp ) ) {
				wp_send_json_error( [ 'message' => __( 'The selected offline keyring backup does not match the keyring currently configured on this site.', 'codela-commerce-toolkit' ) ] );
			}
		} else {
			$keyring = IdentityOps::generate_keyring( 'k1' );
		}
		$audit_key = '';
		try {
			$audit_key = base64_encode( random_bytes( 32 ) );
		} catch ( \Throwable $e ) {
			$audit_key = '';
		}
		$backup = self::create_recovery_backup( $keyring, $audit_key );
		if ( '' === $keyring || is_wp_error( $backup ) ) {
			wp_send_json_error( [ 'message' => __( 'A key could not be generated on this server.', 'codela-commerce-toolkit' ) ] );
		}
		$generation_token = self::issue_setup_token( 'generation', $backup['keyring_fingerprint'], $backup['audit_fingerprint'] );
		if ( is_wp_error( $generation_token ) ) {
			wp_send_json_error( [ 'message' => $generation_token->get_error_message() ] );
		}
		wp_send_json_success( [
			'backup_json'      => $backup['json'],
			'fingerprint'      => $backup['keyring_fingerprint'],
			'generation_token' => $generation_token,
		] );
	}

	public static function ajax_verify() : void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::guard();
		$state = self::live_state();
		if ( empty( $state['keyring_present'] ) ) {
			wp_send_json_error( [ 'code' => 'not_found', 'message' => __( 'No keyring is live yet. Add the line to wp-config.php and save, then verify.', 'codela-commerce-toolkit' ) ] );
		}
		if ( empty( $state['healthy'] ) ) {
			wp_send_json_error( [ 'code' => 'unhealthy', 'message' => __( 'A keyring was found but failed its self-test. Check that the line was pasted exactly.', 'codela-commerce-toolkit' ) ] );
		}
		$fps = $state['fingerprints'];
		wp_send_json_success( [ 'fingerprint' => (string) reset( $fps ), 'active_key_id' => $state['active_key_id'] ] );
	}

	public static function ajax_activate() : void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::guard();
		$ready = self::activation_readiness();
		if ( empty( $ready['ready'] ) ) {
			wp_send_json_error( [
				'code'    => 'not_ready',
				'missing' => $ready['missing'],
				'message' => __( 'Production safeguards are incomplete. Verify the offline recovery drill, external audit integrity key, and audit storage before activation.', 'codela-commerce-toolkit' ),
			] );
		}
		if ( ! self::persist_enable_flag( 'yes' ) ) {
			wp_send_json_error( [ 'code' => 'flag_write_failed', 'message' => __( 'The encryption setting could not be saved. No activation was performed.', 'codela-commerce-toolkit' ) ] );
		}

		// Recompute after the DB flag is visible. This is the authoritative go-live
		// gate, not merely the enabled-independent projection above.
		$health = [];
		try {
			$health = IdentityOps::health_report();
		} catch ( \Throwable $e ) {
			$health = [];
		}
		if ( empty( $health['production_ready'] ) ) {
			$rolled_back = self::persist_enable_flag( 'no' );
			wp_send_json_error( [
				'code'    => $rolled_back ? 'activation_failed' : 'activation_rollback_failed',
				'message' => $rolled_back
					? __( 'Production readiness changed during activation. Encryption stayed off; review the security checks and try again.', 'codela-commerce-toolkit' )
					: __( 'Activation failed and the safety switch could not be reset. Set codela_identity_encrypted_writes to no and inspect the site immediately.', 'codela-commerce-toolkit' ),
			] );
		}

		$after = self::live_state();
		if ( empty( $after['active'] ) ) {
			$rolled_back = self::persist_enable_flag( 'no' );
			wp_send_json_error( [
				'code'    => $rolled_back ? 'activation_failed' : 'activation_rollback_failed',
				'message' => $rolled_back
					? __( 'Encryption did not become active, so the setting was rolled back.', 'codela-commerce-toolkit' )
					: __( 'Encryption did not become active and the safety switch could not be reset. Set codela_identity_encrypted_writes to no and inspect the site immediately.', 'codela-commerce-toolkit' ),
			] );
		}
		wp_send_json_success( self::status_payload() );
	}

	public static function ajax_deactivate() : void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::guard();
		if ( ! self::persist_enable_flag( 'no' ) ) {
			wp_send_json_error( [ 'code' => 'flag_write_failed', 'message' => __( 'The encryption setting could not be turned off. Inspect the database option and try again.', 'codela-commerce-toolkit' ) ] );
		}
		$after = self::live_state();
		if ( ! empty( $after['flag_on'] ) ) {
			wp_send_json_error( [ 'code' => 'configuration_forced_on', 'message' => __( 'The database switch is off, but wp-config.php still forces encrypted writes on.', 'codela-commerce-toolkit' ) ] );
		}
		wp_send_json_success( self::status_payload() );
	}

	/** Verify the re-uploaded backup and mint a short-lived, one-use write token. */
	public static function ajax_verify_backup() : void {
		self::send_secret_response_headers();
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::guard();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve backup bytes: the bounded parser below validates structure, key readiness and fingerprints before use.
		$raw        = isset( $_POST['backup'] ) && is_string( $_POST['backup'] ) ? wp_unslash( $_POST['backup'] ) : '';
		$generation = sanitize_text_field( wp_unslash( $_POST['generation_token'] ?? '' ) );
		$backup     = self::parse_and_verify_recovery_backup( $raw );
		if ( is_wp_error( $backup ) ) {
			wp_send_json_error( [ 'code' => $backup->get_error_code(), 'message' => $backup->get_error_message() ] );
		}
		$challenge = self::consume_setup_token( 'generation', $generation, $backup['keyring_fingerprint'], $backup['audit_fingerprint'] );
		if ( is_wp_error( $challenge ) ) {
			wp_send_json_error( [ 'code' => $challenge->get_error_code(), 'message' => $challenge->get_error_message() ] );
		}
		$verified_at    = gmdate( 'Y-m-d\TH:i:s\Z' );
		$include_keyring = ! defined( 'CODELA_IDENTITY_KEYRING' );
		if ( ! $include_keyring ) {
			$live = LocalKeyringProvider::from_environment();
			if ( ! $live->is_ready() || ! hash_equals( self::active_key_fingerprint( $live ), $backup['keyring_fingerprint'] ) ) {
				wp_send_json_error( [ 'code' => 'live_keyring_mismatch', 'message' => __( 'The verified backup no longer matches the keyring configured on this site.', 'codela-commerce-toolkit' ) ] );
			}
		}
		$write_token = self::issue_setup_token( 'write', $backup['keyring_fingerprint'], $backup['audit_fingerprint'] );
		if ( is_wp_error( $write_token ) ) {
			wp_send_json_error( [ 'code' => $write_token->get_error_code(), 'message' => $write_token->get_error_message() ] );
		}
		wp_send_json_success( [
			'fingerprint'  => $backup['keyring_fingerprint'],
			'write_token'  => $write_token,
			'config_block' => self::build_identity_config_block( $backup['keyring'], $backup['audit_key'], $verified_at, $include_keyring ),
		] );
	}

	/** Backward-compatible method name; validation now requires a full backup. */
	public static function ajax_validate_keyring() : void {
		self::ajax_verify_backup();
	}

	/**
	 * Resolves wp-config.php the same way WordPress core does: ABSPATH, or one
	 * directory above ABSPATH when that parent holds wp-config.php but not its
	 * own wp-settings.php (the standard "config one level up" layout).
	 */
	private static function locate_wp_config() : string {
		if ( ! defined( 'ABSPATH' ) ) {
			return '';
		}
		$candidates = [ ABSPATH . 'wp-config.php' ];
		$parent     = dirname( rtrim( ABSPATH, '/\\' ) );
		if ( ! file_exists( $parent . '/wp-settings.php' ) ) {
			$candidates[] = $parent . '/wp-config.php';
		}
		foreach ( $candidates as $candidate ) {
			if ( is_file( $candidate ) && ! is_link( $candidate ) ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * Best-effort auto-insert of the complete IdentityVault block in wp-config.
	 *
	 * Every failure is a soft failure that tells the caller to fall back to the
	 * manual paste — nothing here is allowed to leave a half-written config. The
	 * secret values are validated structurally and restricted to safe character
	 * sets before being embedded in single-quoted PHP literals. The new file is committed
	 * atomically without leaving a plaintext wp-config backup in the web root.
	 */
	public static function ajax_write_wpconfig() : void {
		self::send_secret_response_headers();
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::guard();

		if ( defined( 'CODELA_IDENTITY_AUDIT_INTEGRITY_KEY' ) || defined( 'CODELA_IDENTITY_RECOVERY_VERIFIED_AT' ) ) {
			wp_send_json_error( [ 'code' => 'exists', 'message' => __( 'IdentityVault setup constants are already defined in wp-config.php.', 'codela-commerce-toolkit' ) ] );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve backup bytes: the bounded parser below validates structure, key readiness and fingerprints before use.
		$raw         = isset( $_POST['backup'] ) && is_string( $_POST['backup'] ) ? wp_unslash( $_POST['backup'] ) : '';
		$write_token = sanitize_text_field( wp_unslash( $_POST['write_token'] ?? '' ) );
		$backup      = self::parse_and_verify_recovery_backup( $raw );
		if ( is_wp_error( $backup ) ) {
			wp_send_json_error( [ 'code' => $backup->get_error_code(), 'message' => $backup->get_error_message() ] );
		}
		$include_keyring = ! defined( 'CODELA_IDENTITY_KEYRING' );
		if ( ! $include_keyring ) {
			$live = LocalKeyringProvider::from_environment();
			if ( ! $live->is_ready() || ! hash_equals( self::active_key_fingerprint( $live ), $backup['keyring_fingerprint'] ) ) {
				wp_send_json_error( [ 'code' => 'live_keyring_mismatch', 'message' => __( 'The verified backup no longer matches the keyring configured on this site.', 'codela-commerce-toolkit' ) ] );
			}
		}

		$path = self::locate_wp_config();
		if ( '' === $path ) {
			wp_send_json_error( [ 'code' => 'not_found', 'message' => __( 'wp-config.php could not be located — add the line manually.', 'codela-commerce-toolkit' ) ] );
		}

		$authorized = self::consume_setup_token( 'write', $write_token, $backup['keyring_fingerprint'], $backup['audit_fingerprint'] );
		if ( is_wp_error( $authorized ) ) {
			wp_send_json_error( [ 'code' => $authorized->get_error_code(), 'message' => $authorized->get_error_message() ] );
		}
		$result = self::insert_identity_config_block(
			$path,
			$backup['keyring'],
			$backup['audit_key'],
			gmdate( 'Y-m-d\TH:i:s\Z' ),
			$include_keyring
		);
		if ( is_wp_error( $result ) ) {
			// The token has already been consumed to make it non-replayable. Mint a
			// replacement bound to the same verified fingerprints so a transient
			// filesystem failure does not force a fresh key-generation ceremony.
			$retry_token = self::issue_setup_token( 'write', $backup['keyring_fingerprint'], $backup['audit_fingerprint'] );
			wp_send_json_error( [
				'code'        => $result->get_error_code(),
				'message'     => $result->get_error_message(),
				'write_token' => is_wp_error( $retry_token ) ? '' : $retry_token,
			] );
		}

		wp_send_json_success( [ 'written' => true ] );
	}

	/** Build the exact three-constant block used by auto and manual setup. */
	private static function build_identity_config_block( string $keyring, string $audit_key, string $verified_at, bool $include_keyring = true ) : string {
		return "/* Codela IdentityVault setup — keep the recovery backup OFFLINE and separate from site backups. */\n"
			. ( $include_keyring ? "define( 'CODELA_IDENTITY_KEYRING', '" . $keyring . "' );\n" : '' )
			. "define( 'CODELA_IDENTITY_AUDIT_INTEGRITY_KEY', '" . $audit_key . "' );\n"
			. "define( 'CODELA_IDENTITY_RECOVERY_VERIFIED_AT', '" . $verified_at . "' );\n";
	}

	/** Validate every value before embedding it in a single-quoted PHP literal. */
	private static function validate_identity_config_inputs( string $keyring, string $audit_key, string $verified_at ) {
		$provider = LocalKeyringProvider::from_json( $keyring );
		if ( ! $provider->is_ready() || 1 === preg_match( '/[^A-Za-z0-9_{}\[\]":,+\/= .-]/', $keyring ) ) {
			return new \WP_Error( 'invalid', __( 'The key contains unexpected characters — nothing was written.', 'codela-commerce-toolkit' ) );
		}
		if ( is_wp_error( self::decode_audit_integrity_key( $audit_key ) ) ) {
			return new \WP_Error( 'invalid', __( 'The audit-integrity key is invalid — nothing was written.', 'codela-commerce-toolkit' ) );
		}
		$verified_ts = strtotime( $verified_at );
		if ( ! preg_match( '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/', $verified_at )
			|| false === $verified_ts
			|| abs( time() - $verified_ts ) > self::SETUP_TOKEN_TTL ) {
			return new \WP_Error( 'invalid', __( 'The recovery verification time is invalid — nothing was written.', 'codela-commerce-toolkit' ) );
		}
		return true;
	}

	/**
	 * Inserts the complete IdentityVault config block into wp-config atomically.
	 *
	 * @return true|\WP_Error True on success.
	 */
	public static function insert_identity_config_block( string $path, string $keyring, string $audit_key, string $verified_at, bool $include_keyring = true ) {
		$valid = self::validate_identity_config_inputs( $keyring, $audit_key, $verified_at );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		if ( ! is_file( $path ) || is_link( $path ) ) {
			return new \WP_Error( 'not_found', __( 'wp-config.php could not be located — add the line manually.', 'codela-commerce-toolkit' ) );
		}
		if ( ! wp_is_writable( $path ) ) {
			return new \WP_Error( 'read_only', __( 'wp-config.php is not writable on this server — add the line manually.', 'codela-commerce-toolkit' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the local wp-config to insert one constant.
		$contents = @file_get_contents( $path );
		if ( ! is_string( $contents ) || '' === $contents ) {
			return new \WP_Error( 'unreadable', __( 'wp-config.php could not be read — add the line manually.', 'codela-commerce-toolkit' ) );
		}
		if ( ( $include_keyring && false !== strpos( $contents, 'CODELA_IDENTITY_KEYRING' ) )
			|| false !== strpos( $contents, 'CODELA_IDENTITY_AUDIT_INTEGRITY_KEY' )
			|| false !== strpos( $contents, 'CODELA_IDENTITY_RECOVERY_VERIFIED_AT' ) ) {
			return new \WP_Error( 'exists', __( 'wp-config.php already references IdentityVault setup constants.', 'codela-commerce-toolkit' ) );
		}

		// Insertion point: before the "stop editing" marker, else before the
		// wp-settings.php require. Never append blindly.
		$pos = strpos( $contents, "/* That's all, stop editing" );
		if ( false === $pos && preg_match( '/^[ \t]*(?:require|require_once)\b[^\n]*wp-settings\.php[^\n]*$/m', $contents, $m, PREG_OFFSET_CAPTURE ) ) {
			$pos = (int) $m[0][1];
		}
		if ( false === $pos ) {
			return new \WP_Error( 'no_anchor', __( 'A safe place to insert the line was not found — add it manually.', 'codela-commerce-toolkit' ) );
		}

		$block = self::build_identity_config_block( $keyring, $audit_key, $verified_at, $include_keyring ) . "\n";
		$new_contents = substr( $contents, 0, $pos ) . $block . substr( $contents, $pos );

		// Atomic commit: create an unpredictable, PHP-suffixed sibling exclusively,
		// keep it owner-only while it exists, verify the exact bytes, then rename it
		// over the original. The original remains untouched until the final rename;
		// no long-lived copy of its DB credentials and salts is left in web space.
		try {
			$suffix = bin2hex( random_bytes( 8 ) );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'write_failed', __( 'A secure temporary file could not be created — add the line manually.', 'codela-commerce-toolkit' ) );
		}
		$original_mode = @fileperms( $path );
		$tmp           = $path . '.codela-tmp-' . $suffix . '.php';
		$handle        = @fopen( $tmp, 'xb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Exclusive local temp for an atomic config replacement.
		$committed     = false;
		if ( false === $handle ) {
			return new \WP_Error( 'write_failed', __( 'The line could not be written — add it manually.', 'codela-commerce-toolkit' ) );
		}
		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- The exclusively created local temp must be private before any config secrets are written.
			if ( ! @chmod( $tmp, 0600 ) ) {
				throw new \RuntimeException( 'private_mode_failed' );
			}
			if ( ! @flock( $handle, LOCK_EX ) ) {
				throw new \RuntimeException( 'lock_failed' );
			}
			$length = strlen( $new_contents );
			$offset = 0;
			while ( $offset < $length ) {
				$chunk = @fwrite( $handle, substr( $new_contents, $offset, 8192 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Exact atomic temp write.
				if ( false === $chunk || 0 === $chunk ) {
					throw new \RuntimeException( 'write_failed' );
				}
				$offset += $chunk;
			}
			if ( ! @fflush( $handle ) ) {
				throw new \RuntimeException( 'flush_failed' );
			}
			@flock( $handle, LOCK_UN );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the exclusive local stream used for the atomic config replacement.
			@fclose( $handle );
			$handle = null;

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Verify the local temp before committing it.
			$verify = @file_get_contents( $tmp );
			if ( ! is_string( $verify ) || ! hash_equals( hash( 'sha256', $new_contents ), hash( 'sha256', $verify ) ) ) {
				throw new \RuntimeException( 'verify_failed' );
			}
			if ( ! @rename( $tmp, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Same-directory atomic replacement; failure preserves the original.
				throw new \RuntimeException( 'rename_failed' );
			}
			$committed = true;
		} catch ( \Throwable $e ) {
			if ( is_resource( $handle ) ) {
				@flock( $handle, LOCK_UN );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the exclusive local stream used for the atomic config replacement.
				@fclose( $handle );
			}
			if ( ! $committed && is_file( $tmp ) ) {
				if ( function_exists( 'wp_delete_file' ) ) {
					wp_delete_file( $tmp );
				} else {
					@unlink( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Standalone-test cleanup of the private temp.
				}
			}
			return new \WP_Error( 'write_failed', __( 'The line could not be written — add it manually.', 'codela-commerce-toolkit' ) );
		}
		if ( false !== $original_mode ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restore the original local config permissions after the atomic rename.
			@chmod( $path, $original_mode & 0777 );
		}

		// Drop the just-replaced file from the opcode cache so the very next
		// request (the activate check) loads wp-config WITH the new constant
		// instead of a stale cached copy. Shared-memory opcache => all workers.
		if ( function_exists( 'opcache_invalidate' ) ) {
			@opcache_invalidate( $path, true );
		}

		return true;
	}

	/**
	 * Compatibility wrapper. Incomplete legacy keyring-only writes now fail
	 * closed instead of creating a configuration that can never activate.
	 */
	public static function insert_keyring_define( string $path, string $keyring, string $audit_key = '', string $verified_at = '' ) {
		return self::insert_identity_config_block( $path, $keyring, $audit_key, $verified_at );
	}

	// ---- Contract-PDF at-rest key (DB-managed, default ON) -----------------

	private static function pdf_key_state() : array {
		$constant = defined( 'CODELA_PRIVATE_PDF_AT_REST_KEY' );
		$b64      = $constant ? (string) CODELA_PRIVATE_PDF_AT_REST_KEY : (string) get_option( 'codela_private_pdf_at_rest_key', '' );
		$fp       = '';
		$raw      = is_string( $b64 ) ? base64_decode( $b64, true ) : false;
		if ( is_string( $raw ) && 32 === strlen( $raw ) ) {
			$fp = substr( hash( 'sha256', $raw ), 0, 16 );
		}
		return [
			'present'         => '' !== $fp,
			'fingerprint'     => $fp,
			'constant_pinned' => (bool) $constant,
		];
	}

	public static function ajax_pdf_key_export() : void {
		self::send_secret_response_headers();
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		self::guard();
		$state = self::pdf_key_state();
		if ( empty( $state['present'] ) ) {
			wp_send_json_error( [ 'message' => __( 'No contract-PDF key exists yet. It is created the first time a contract PDF is generated.', 'codela-commerce-toolkit' ) ] );
		}
		$b64 = defined( 'CODELA_PRIVATE_PDF_AT_REST_KEY' )
			? (string) CODELA_PRIVATE_PDF_AT_REST_KEY
			: (string) get_option( 'codela_private_pdf_at_rest_key', '' );
		// Exporting the key counts as acknowledging the backup reminder.
		update_option( self::PDF_BACKUP_ACK_OPTION, 'yes', false );
		wp_send_json_success( [
			'fingerprint' => $state['fingerprint'],
			'base64'      => $b64,
			'define_line' => "define( 'CODELA_PRIVATE_PDF_AT_REST_KEY', '" . $b64 . "' );",
		] );
	}
}
