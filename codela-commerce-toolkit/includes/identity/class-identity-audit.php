<?php
/**
 * IdentityAudit — the central, metadata-only access log for identity values
 * (P1.5). Every vault open (via the `codela_identity_access` action) and every
 * authorized reveal is recorded here.
 *
 * Hard rule: an audit entry NEVER contains the identity number, the plaintext,
 * or a blind index — only actor, object, field, time, purpose, action, result
 * and key_id. Writing is whitelist-based so a caller cannot smuggle a value in.
 *
 * @package Codela\Identity
 */

namespace Codela\Identity;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class IdentityAudit {

	public const OPTION          = 'codela_identity_audit_log';
	public const FALLBACK_OPTION = 'codela_identity_audit_failed_writes';
	public const FAILURE_OPTION  = 'codela_identity_audit_storage_degraded';
	public const MAX_ENTRIES     = 500;
	public const SCHEMA_VERSION  = 1;
	public const SCHEMA_OPTION   = 'codela_identity_audit_schema_version';
	public const MIGRATION_OPTION = 'codela_identity_audit_legacy_imported';

	/** @var bool|null request-local schema availability cache. */
	private static $table_exists_cache = null;

	/** Register the listener that audits every vault open. */
	public static function register() : void {
		if ( function_exists( 'add_action' ) ) {
			add_action( 'codela_identity_access', [ self::class, 'on_vault_access' ], 10, 1 );
			// Upgrade outside the sensitive request itself. record() retains a
			// bounded compatibility fallback until this table exists.
			add_action( 'admin_init', [ self::class, 'install_schema' ], 5 );
		}
	}

	/**
	 * Install the append-only application audit table.
	 *
	 * The table is intentionally separate from post/user meta and is never
	 * updated by this class. Rows carry a keyed integrity digest; a database
	 * administrator can still remove rows, but ordinary WordPress users and
	 * application code have no mutation path.
	 */
	public static function install_schema() : void {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || empty( $wpdb->prefix ) || ! function_exists( 'get_option' ) ) {
			return;
		}
		if ( (int) get_option( self::SCHEMA_OPTION, 0 ) >= self::SCHEMA_VERSION && self::table_exists() ) {
			// The table may have been installed before the external signing key was
			// added by setup. Once it exists, retry any bounded legacy/fallback rows
			// on admin_init so a prior degraded marker cannot deadlock activation.
			if ( self::integrity_key_ready() ) {
				self::import_legacy_entries();
				self::drain_failed_writes();
			}
			return;
		}

		if ( ! function_exists( 'dbDelta' ) ) {
			$upgrade = defined( 'ABSPATH' ) ? ABSPATH . 'wp-admin/includes/upgrade.php' : '';
			if ( '' === $upgrade || ! is_readable( $upgrade ) ) {
				return;
			}
			require_once $upgrade;
		}
		if ( ! function_exists( 'dbDelta' ) ) {
			return;
		}

		$table   = self::table_name();
		$charset = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id char(36) NOT NULL,
			occurred_at_gmt datetime NOT NULL,
			actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action_name varchar(40) NOT NULL,
			purpose varchar(64) NOT NULL DEFAULT '',
			object_type varchar(32) NOT NULL DEFAULT '',
			object_id varchar(64) NOT NULL DEFAULT '',
			field_name varchar(64) NOT NULL DEFAULT '',
			key_id varchar(96) NOT NULL DEFAULT '',
			result_name varchar(40) NOT NULL,
			request_ref char(64) NOT NULL DEFAULT '',
			entry_hash char(64) NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY event_id (event_id),
			KEY occurred_at_gmt (occurred_at_gmt),
			KEY actor_id (actor_id),
			KEY object_lookup (object_type,object_id)
		) {$charset};";
		dbDelta( $sql );
		self::$table_exists_cache = null;

		if ( self::table_exists() ) {
			update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION, false );
			self::import_legacy_entries();
			self::drain_failed_writes();
		}
	}

	/** @param mixed $context metadata array from the vault access hook. */
	public static function on_vault_access( $context ) : void {
		if ( ! is_array( $context ) ) {
			return;
		}
		// The health-check canary opens the vault constantly; it is an internal
		// self-test, not a real identity access, so it must not flood the audit log.
		if ( 'canary' === (string) ( $context['purpose'] ?? '' ) ) {
			return;
		}
		$context['action'] = 'vault_open';
		self::record( $context );
	}

	/**
	 * Append a metadata-only audit entry. Only whitelisted keys are kept; any
	 * identity value / plaintext / blind index passed in is dropped.
	 *
	 * @param array $entry
	 */
	public static function record( array $entry ) : bool {
		// A mutable/fallback WordPress salt must never become the signing identity
		// for production audit rows: adding the real external key later would make
		// those historical rows unverifiable. Sensitive callers (notably reveal)
		// therefore get a hard failure until the external key is configured.
		if ( ! self::integrity_key_ready() ) {
			return false;
		}
		$sanitize_key = function ( $v ) {
			return function_exists( 'sanitize_key' ) ? sanitize_key( (string) $v ) : strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $v ) );
		};
		$actor = isset( $entry['actor'] )
			? (int) $entry['actor']
			: ( function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0 );

		$safe = [
			'event_id'    => function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : self::fallback_uuid(),
			'time'        => gmdate( 'c' ),
			'actor'       => $actor,
			'action'      => $sanitize_key( $entry['action'] ?? 'access' ),
			'purpose'     => $sanitize_key( $entry['purpose'] ?? '' ),
			'object_type' => $sanitize_key( $entry['object_type'] ?? '' ),
			'object_id'   => preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $entry['object_id'] ?? '' ) ),
			'field'       => $sanitize_key( $entry['field'] ?? ( $entry['canonical_field'] ?? '' ) ),
			'key_id'      => preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $entry['key_id'] ?? '' ) ),
			'result'      => $sanitize_key( $entry['result'] ?? 'ok' ),
			'request_ref' => preg_match( '/\A[a-f0-9]{64}\z/', (string) ( $entry['request_ref'] ?? '' ) )
				? (string) $entry['request_ref']
				: '',
		];
		$safe['entry_hash'] = self::integrity_hash( [
			'event_id'        => $safe['event_id'],
			'occurred_at_gmt' => self::mysql_time( $safe['time'] ),
			'actor'           => $safe['actor'],
			'action'          => $safe['action'],
			'purpose'         => $safe['purpose'],
			'object_type'     => $safe['object_type'],
			'object_id'       => $safe['object_id'],
			'field'           => $safe['field'],
			'key_id'          => $safe['key_id'],
			'result'          => $safe['result'],
			'request_ref'     => $safe['request_ref'],
		] );
		$table_exists = self::table_exists();
		if ( $table_exists && self::insert_table_entry( $safe ) ) {
			self::drain_failed_writes();
			return true;
		}

		// Compatibility-only fallback for first boot/test environments where the
		// schema cannot yet be installed. Production uses the table above.
		$option = $table_exists ? self::FALLBACK_OPTION : self::OPTION;
		$log = get_option( $option, [] );
		if ( ! is_array( $log ) ) {
			$log = [];
		}
		if ( count( $log ) >= self::MAX_ENTRIES ) {
			if ( $table_exists ) {
				update_option( self::FAILURE_OPTION, gmdate( 'c' ), false );
			}
			return false;
		}
		$log[] = $safe;
		update_option( $option, $log, false );
		$stored = get_option( $option, [] );
		$accepted = false;
		if ( is_array( $stored ) ) {
			foreach ( $stored as $stored_entry ) {
				if ( is_array( $stored_entry ) && hash_equals(
					(string) $safe['event_id'],
					(string) ( $stored_entry['event_id'] ?? '' )
				) ) {
					$accepted = true;
					break;
				}
			}
		}
		if ( $table_exists ) {
			// A durable-table write failure is a readiness incident, not a silent
			// downgrade. Keep the event visible in the dedicated fallback queue and
			// surface a persistent health marker until the queue drains.
			update_option( self::FAILURE_OPTION, gmdate( 'c' ), false );
		}
		// The option is only an emergency retry queue. A production caller must
		// not interpret it as a durable audit commit and expose plaintext on that
		// basis. Standalone contract tests retain their bounded compatibility path.
		return defined( 'CODELA_IDENTITY_TESTING' ) && true === CODELA_IDENTITY_TESTING
			? $accepted
			: false;
	}

	/** @return array<int,array> most-recent-last audit entries. */
	public static function entries() : array {
		global $wpdb;
		if ( self::table_exists() ) {
			$table = self::table_name();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the current bounded audit log from the plugin-owned table; a cached log can conceal a write failure.
			$rows  = $wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Identifier is the WordPress prefix plus the fixed plugin audit-table suffix; WP 5.9 lacks %i support.
				$wpdb->prepare( "SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", self::MAX_ENTRIES ),
				ARRAY_A
			);
			if ( is_array( $rows ) ) {
				$entries  = array_map( [ self::class, 'public_entry' ], array_reverse( $rows ) );
				$fallback = get_option( self::FALLBACK_OPTION, [] );
				if ( is_array( $fallback ) && ! empty( $fallback ) ) {
					$entries = array_merge( $entries, $fallback );
					usort( $entries, static function ( array $a, array $b ) : int {
						return strcmp( (string) ( $a['time'] ?? '' ), (string) ( $b['time'] ?? '' ) );
					} );
				}
				return array_slice( $entries, -self::MAX_ENTRIES );
			}
		}
		$log = get_option( self::OPTION, [] );
		return is_array( $log ) ? $log : [];
	}

	/** Whether the durable application audit table is installed. */
	public static function schema_ready() : bool {
		return self::table_exists();
	}

	/** The table exists and no durable writes are waiting in fallback storage. */
	public static function storage_healthy() : bool {
		if ( ! self::integrity_key_ready() || ! self::table_exists() ) {
			return false;
		}
		$pending = get_option( self::FALLBACK_OPTION, [] );
		return empty( $pending ) && ! get_option( self::FAILURE_OPTION, false );
	}

	/** Verify a row returned by entries() has not been edited. */
	public static function verify( array $entry ) : bool {
		if ( ! self::integrity_key_ready() ) {
			return false;
		}
		$hash = (string) ( $entry['entry_hash'] ?? '' );
		if ( ! preg_match( '/\A[a-f0-9]{64}\z/', $hash ) ) {
			return false;
		}
		$canonical = [
			'event_id'       => (string) ( $entry['event_id'] ?? '' ),
			'occurred_at_gmt' => self::mysql_time( (string) ( $entry['time'] ?? '' ) ),
			'actor'           => (int) ( $entry['actor'] ?? 0 ),
			'action'          => (string) ( $entry['action'] ?? '' ),
			'purpose'         => (string) ( $entry['purpose'] ?? '' ),
			'object_type'     => (string) ( $entry['object_type'] ?? '' ),
			'object_id'       => (string) ( $entry['object_id'] ?? '' ),
			'field'           => (string) ( $entry['field'] ?? '' ),
			'key_id'          => (string) ( $entry['key_id'] ?? '' ),
			'result'          => (string) ( $entry['result'] ?? '' ),
			'request_ref'     => (string) ( $entry['request_ref'] ?? '' ),
		];
		return hash_equals( $hash, self::integrity_hash( $canonical ) );
	}

	private static function table_name() : string {
		global $wpdb;
		return isset( $wpdb->prefix ) ? $wpdb->prefix . 'codela_identity_audit' : '';
	}

	private static function table_exists() : bool {
		if ( null !== self::$table_exists_cache ) {
			return self::$table_exists_cache;
		}
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return self::$table_exists_cache = false;
		}
		$table = self::table_name();
		if ( '' === $table ) {
			return self::$table_exists_cache = false;
		}
		$like  = method_exists( $wpdb, 'esc_like' ) ? $wpdb->esc_like( $table ) : addcslashes( $table, '_%\\' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema readiness is memoized in table_exists_cache for this request and must be refreshed on the next request.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
		self::$table_exists_cache = is_string( $found ) && hash_equals( $table, $found );
		return self::$table_exists_cache;
	}

	private static function insert_table_entry( array $safe ) : bool {
		global $wpdb;
		if ( ! self::integrity_key_ready() ) {
			return false;
		}
		$event_id = preg_match( '/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', (string) ( $safe['event_id'] ?? '' ) )
			? (string) $safe['event_id']
			: ( function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : self::fallback_uuid() );
		$row      = [
			'event_id'       => $event_id,
			'occurred_at_gmt' => self::mysql_time( (string) ( $safe['time'] ?? '' ) ),
			'actor'           => (int) ( $safe['actor'] ?? 0 ),
			'action'          => (string) ( $safe['action'] ?? 'access' ),
			'purpose'         => (string) ( $safe['purpose'] ?? '' ),
			'object_type'     => (string) ( $safe['object_type'] ?? '' ),
			'object_id'       => (string) ( $safe['object_id'] ?? '' ),
			'field'           => (string) ( $safe['field'] ?? '' ),
			'key_id'          => (string) ( $safe['key_id'] ?? '' ),
			'result'          => (string) ( $safe['result'] ?? 'ok' ),
			'request_ref'     => (string) ( $safe['request_ref'] ?? '' ),
		];
		$row['entry_hash'] = self::integrity_hash( $row );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Durable insert into the plugin-owned audit table; wpdb::insert formats the supplied column values.
		$inserted = $wpdb->insert(
			self::table_name(),
			[
				'event_id'        => $row['event_id'],
				'occurred_at_gmt'  => $row['occurred_at_gmt'],
				'actor_id'         => $row['actor'],
				'action_name'      => $row['action'],
				'purpose'          => $row['purpose'],
				'object_type'      => $row['object_type'],
				'object_id'        => $row['object_id'],
				'field_name'       => $row['field'],
				'key_id'           => $row['key_id'],
				'result_name'      => $row['result'],
				'request_ref'      => $row['request_ref'],
				'entry_hash'       => $row['entry_hash'],
			],
			[ '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);
		return false !== $inserted;
	}

	private static function public_entry( array $row ) : array {
		return [
			'id'          => (int) ( $row['id'] ?? 0 ),
			'event_id'    => (string) ( $row['event_id'] ?? '' ),
			'time'        => gmdate( 'c', strtotime( (string) ( $row['occurred_at_gmt'] ?? 'now' ) . ' UTC' ) ),
			'actor'       => (int) ( $row['actor_id'] ?? 0 ),
			'action'      => (string) ( $row['action_name'] ?? '' ),
			'purpose'     => (string) ( $row['purpose'] ?? '' ),
			'object_type' => (string) ( $row['object_type'] ?? '' ),
			'object_id'   => (string) ( $row['object_id'] ?? '' ),
			'field'       => (string) ( $row['field_name'] ?? '' ),
			'key_id'      => (string) ( $row['key_id'] ?? '' ),
			'result'      => (string) ( $row['result_name'] ?? '' ),
			'request_ref' => (string) ( $row['request_ref'] ?? '' ),
			'entry_hash'  => (string) ( $row['entry_hash'] ?? '' ),
		];
	}

	/** External in production; deterministic fallback exists only for isolated tests. */
	private static function integrity_key() : string {
		if ( defined( 'CODELA_IDENTITY_AUDIT_INTEGRITY_KEY' )
			&& is_string( CODELA_IDENTITY_AUDIT_INTEGRITY_KEY )
			&& strlen( CODELA_IDENTITY_AUDIT_INTEGRITY_KEY ) >= 32 ) {
			return CODELA_IDENTITY_AUDIT_INTEGRITY_KEY;
		}
		return defined( 'CODELA_IDENTITY_TESTING' ) && true === CODELA_IDENTITY_TESTING
			? 'codela-identity-audit-test-key-v1'
			: '';
	}

	/** Whether a stable key is available for signing/verifying audit events. */
	private static function integrity_key_ready() : bool {
		return strlen( self::integrity_key() ) >= 32;
	}

	private static function integrity_hash( array $entry ) : string {
		$ordered = [];
		foreach ( [ 'event_id', 'occurred_at_gmt', 'actor', 'action', 'purpose', 'object_type', 'object_id', 'field', 'key_id', 'result', 'request_ref' ] as $key ) {
			$ordered[ $key ] = (string) ( $entry[ $key ] ?? '' );
		}
		$secret = self::integrity_key();
		return '' === $secret
			? ''
			// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Byte-exact input for the HMAC: wp_json_encode() may alter invalid UTF-8 and would invalidate stored integrity hashes.
			: hash_hmac( 'sha256', (string) json_encode( $ordered, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), $secret );
	}

	private static function mysql_time( string $time ) : string {
		$timestamp = strtotime( $time );
		return gmdate( 'Y-m-d H:i:s', false === $timestamp ? time() : $timestamp );
	}

	private static function fallback_uuid() : string {
		$hex = bin2hex( random_bytes( 16 ) );
		return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-4' . substr( $hex, 13, 3 ) . '-a' . substr( $hex, 17, 3 ) . '-' . substr( $hex, 20, 12 );
	}

	/** Import the bounded historical option once; it is retained as a backup. */
	private static function import_legacy_entries() : void {
		if ( get_option( self::MIGRATION_OPTION, false ) ) {
			return;
		}
		$legacy = get_option( self::OPTION, [] );
		$failed = [];
		if ( is_array( $legacy ) ) {
			foreach ( $legacy as $entry ) {
				if ( is_array( $entry ) && ! self::insert_table_entry( $entry ) ) {
					$failed[] = $entry;
				}
			}
		}
		if ( ! empty( $failed ) ) {
			$pending = get_option( self::FALLBACK_OPTION, [] );
			$pending = is_array( $pending ) ? $pending : [];
			update_option( self::FALLBACK_OPTION, array_merge( $pending, $failed ), false );
			update_option( self::FAILURE_OPTION, gmdate( 'c' ), false );
		}
		// Every source row is now either in the table or visible in the retry
		// queue, so marking the one-time import cannot make a failed row disappear.
		update_option( self::MIGRATION_OPTION, 1, false );
	}

	/** Retry table writes that previously fell back to the emergency queue. */
	private static function drain_failed_writes() : void {
		if ( ! self::table_exists() ) {
			return;
		}
		$pending = get_option( self::FALLBACK_OPTION, [] );
		if ( ! is_array( $pending ) || empty( $pending ) ) {
			delete_option( self::FAILURE_OPTION );
			return;
		}
		$remaining = [];
		foreach ( $pending as $entry ) {
			if ( ! is_array( $entry ) || ! self::insert_table_entry( $entry ) ) {
				$remaining[] = is_array( $entry ) ? $entry : [];
			}
		}
		if ( empty( $remaining ) ) {
			delete_option( self::FALLBACK_OPTION );
			delete_option( self::FAILURE_OPTION );
			return;
		}
		update_option( self::FALLBACK_OPTION, $remaining, false );
		update_option( self::FAILURE_OPTION, gmdate( 'c' ), false );
	}
}
