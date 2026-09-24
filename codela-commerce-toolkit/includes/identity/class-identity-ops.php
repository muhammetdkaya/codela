<?php
/**
 * IdentityOps — operational helpers for the IdentityVault readiness gate (P1.6):
 * keyring generation, health/preflight reporting, non-revealing key
 * fingerprints, and restore verification (prove a candidate backup keyring can
 * decrypt a known sample envelope).
 *
 * The pure static methods here are unit-tested. The WP-CLI wrapper at the bottom
 * is defined ONLY under WP-CLI, so this file adds nothing to normal web
 * requests. None of this reads or writes live identity data.
 *
 * @package Codela\Identity
 */

namespace Codela\Identity;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class IdentityOps {

	/** Mint a new keyring JSON string (never persisted here). */
	public static function generate_keyring( string $key_id = 'k1' ) : string {
		$key_id = preg_replace( '/[^A-Za-z0-9_-]/', '', $key_id );
		if ( '' === (string) $key_id ) {
			$key_id = 'k1';
		}
		return LocalKeyringProvider::generate_keyring_string( $key_id );
	}

	/** Full health/preflight snapshot for the configured environment keyring. */
	public static function health_report() : array {
		$vault = new IdentityVault( LocalKeyringProvider::from_environment() );
		$report = $vault->health();
		$verified_at = defined( 'CODELA_IDENTITY_RECOVERY_VERIFIED_AT' )
			? (string) CODELA_IDENTITY_RECOVERY_VERIFIED_AT
			: '';
		$verified_ts = '' !== $verified_at ? strtotime( $verified_at ) : false;
		$day_seconds = defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400;
		$recovery_ok = false !== $verified_ts
			&& $verified_ts <= time() + 300
			&& $verified_ts >= time() - ( 366 * $day_seconds );
		$audit_key_external = defined( 'CODELA_IDENTITY_AUDIT_INTEGRITY_KEY' )
			&& is_string( CODELA_IDENTITY_AUDIT_INTEGRITY_KEY )
			&& strlen( CODELA_IDENTITY_AUDIT_INTEGRITY_KEY ) >= 32;

		$report['recovery_verified_at']       = $verified_at ?: null;
		$report['recovery_drill_verified']    = $recovery_ok;
		$report['audit_integrity_external']   = $audit_key_external;
		$report['audit_table_ready']          = class_exists( IdentityAudit::class ) && IdentityAudit::schema_ready();
		$report['audit_storage_healthy']       = class_exists( IdentityAudit::class ) && IdentityAudit::storage_healthy();
		$report['plaintext_purge_approved']   = defined( 'CODELA_IDENTITY_PLAINTEXT_PURGE_APPROVED' )
			&& true === CODELA_IDENTITY_PLAINTEXT_PURGE_APPROVED;
		$report['production_ready']           = ! empty( $report['ready_for_encrypted_writes'] )
			&& ! empty( $report['encrypted_writes_enabled'] )
			&& $recovery_ok
			&& $audit_key_external
			&& $report['audit_table_ready']
			&& $report['audit_storage_healthy'];
		return $report;
	}

	/** key_id => short fingerprint for the configured environment keyring. */
	public static function fingerprints() : array {
		return LocalKeyringProvider::from_environment()->key_fingerprints();
	}

	/**
	 * Read-only, non-revealing inventory of order-envelope key references.
	 * Key material and identity plaintext are never included in the report.
	 */
	public static function order_key_references( int $batch = 500, int $max_orders = 0 ) : array {
		$batch      = max( 1, $batch );
		$max_orders = max( 0, $max_orders );
		$after      = 0;
		$totals     = [
			'orders_scanned'    => 0,
			'unreadable_orders' => 0,
			'snapshots'         => 0,
			'references'        => 0,
			'by_key'            => [],
			'orders_by_key'     => [],
			'invalid_snapshots' => 0,
			'invalid_envelopes' => 0,
			'last_id'           => 0,
			'scan_ok'           => true,
			'error'             => null,
			'done'              => false,
			'safe_to_retire'    => false,
		];
		do {
			$page = OrderIdentityStore::key_reference_batch( $after, $batch );
			if ( empty( $page['scan_ok'] ) ) {
				$totals['scan_ok'] = false;
				$totals['error']   = is_string( $page['error'] ?? null ) ? $page['error'] : 'order_query_failed';
				$totals['done']    = false;
				break;
			}
			foreach ( [ 'orders_scanned', 'unreadable_orders', 'snapshots', 'references', 'invalid_snapshots', 'invalid_envelopes' ] as $key ) {
				$totals[ $key ] += (int) ( $page[ $key ] ?? 0 );
			}
			foreach ( [ 'by_key', 'orders_by_key' ] as $bucket ) {
				foreach ( (array) ( $page[ $bucket ] ?? [] ) as $key_id => $count ) {
					$totals[ $bucket ][ (string) $key_id ] = (int) ( $totals[ $bucket ][ (string) $key_id ] ?? 0 ) + (int) $count;
				}
			}
			$after             = (int) ( $page['last_id'] ?? $after );
			$totals['last_id'] = $after;
			$totals['done']    = ! empty( $page['done'] );
			if ( $max_orders > 0 && $totals['orders_scanned'] >= $max_orders ) {
				break;
			}
		} while ( empty( $page['done'] ) );
		ksort( $totals['by_key'], SORT_STRING );
		ksort( $totals['orders_by_key'], SORT_STRING );
		$totals['safe_to_retire'] = ! empty( $totals['scan_ok'] )
			&& ! empty( $totals['done'] )
			&& 0 === (int) $totals['unreadable_orders']
			&& 0 === (int) $totals['invalid_snapshots']
			&& 0 === (int) $totals['invalid_envelopes']
			&& 0 === (int) $totals['references'];
		return $totals;
	}

	/** Read-only, non-revealing inventory of encrypted user-profile envelopes. */
	public static function profile_key_references( int $batch = 500 ) : array {
		global $wpdb;
		$batch = max( 1, $batch );
		$totals = [
			'users_scanned'     => 0,
			'profiles'          => 0,
			'references'        => 0,
			'by_key'            => [],
			'users_by_key'      => [],
			'invalid_documents' => 0,
			'invalid_envelopes' => 0,
			'last_user_id'      => 0,
			'scan_ok'           => true,
			'error'             => null,
			'done'              => false,
			'safe_to_retire'    => false,
		];
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || empty( $wpdb->usermeta )
			|| ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_col' ) ) {
			$totals['scan_ok'] = false;
			$totals['error']   = 'profile_storage_unavailable';
			return $totals;
		}
		$after = 0;
		do {
			try {
				if ( property_exists( $wpdb, 'last_error' ) ) {
					$wpdb->last_error = '';
				}
				$sql = $wpdb->prepare(
					"SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND user_id > %d ORDER BY user_id ASC LIMIT %d",
					IdentityProfileStore::META_KEY,
					$after,
					$batch
				);
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Prepared above; this bounded key-retirement inventory must read current rows, never stale cached metadata.
				$ids = is_string( $sql ) && '' !== $sql ? $wpdb->get_col( $sql ) : null;
			} catch ( \Throwable $e ) {
				$ids = null;
			}
			if ( ! is_array( $ids )
				|| ( property_exists( $wpdb, 'last_error' ) && '' !== trim( (string) $wpdb->last_error ) ) ) {
				$totals['scan_ok'] = false;
				$totals['error']   = 'profile_query_failed';
				$totals['done']    = false;
				break;
			}
			if ( empty( $ids ) ) {
				$totals['done'] = true;
				break;
			}
			foreach ( $ids as $user_id_raw ) {
				$user_id = (int) $user_id_raw;
				$after = max( $after, $user_id );
				$totals['users_scanned']++;
				$rows = get_user_meta( $user_id, IdentityProfileStore::META_KEY, false );
				if ( ! is_array( $rows ) || 1 !== count( $rows ) || ! is_array( $rows[0] ?? null )
					|| ! is_array( $rows[0]['profiles'] ?? null ) ) {
					$totals['invalid_documents']++;
					continue;
				}
				$seen_keys = [];
				foreach ( $rows[0]['profiles'] as $entry ) {
					$totals['profiles']++;
					if ( ! is_array( $entry ) || ! is_string( $entry['env'] ?? null ) ) {
						$totals['invalid_envelopes']++;
						continue;
					}
					$parsed = IdentityEnvelope::parse( $entry['env'] );
					if ( is_wp_error( $parsed ) ) {
						$totals['invalid_envelopes']++;
						continue;
					}
					$key_id = (string) $parsed->key_id();
					$totals['references']++;
					$totals['by_key'][ $key_id ] = (int) ( $totals['by_key'][ $key_id ] ?? 0 ) + 1;
					$seen_keys[ $key_id ] = true;
				}
				foreach ( array_keys( $seen_keys ) as $key_id ) {
					$totals['users_by_key'][ $key_id ] = (int) ( $totals['users_by_key'][ $key_id ] ?? 0 ) + 1;
				}
			}
			$totals['last_user_id'] = $after;
			$totals['done'] = count( $ids ) < $batch;
		} while ( ! $totals['done'] );
		ksort( $totals['by_key'], SORT_STRING );
		ksort( $totals['users_by_key'], SORT_STRING );
		$totals['safe_to_retire'] = ! empty( $totals['scan_ok'] )
			&& ! empty( $totals['done'] )
			&& 0 === (int) $totals['invalid_documents']
			&& 0 === (int) $totals['invalid_envelopes']
			&& 0 === (int) $totals['references'];
		return $totals;
	}

	/** Combined inventory: a key is retireable only when both buckets are clean and its reference count is zero. */
	public static function key_references( int $batch = 500 ) : array {
		$job_lock = OrderIdentityStore::acquire_global_job_lock( 'key_scan' );
		if ( null === $job_lock ) {
			return [
				'by_key' => [], 'retireable_by_key' => [],
				'orders' => [ 'scan_ok' => false, 'done' => false, 'error' => 'identity_job_locked' ],
				'profiles' => [ 'scan_ok' => false, 'done' => false, 'error' => 'identity_job_locked' ],
				'scan_ok' => false, 'done' => false, 'inventory_clean' => false,
				'safe_to_retire' => false, 'error' => 'identity_job_locked',
			];
		}
		try {
		$orders   = self::order_key_references( $batch );
		$profiles = self::profile_key_references( $batch );
		$by_key   = [];
		foreach ( [ $orders['by_key'] ?? [], $profiles['by_key'] ?? [] ] as $bucket ) {
			foreach ( (array) $bucket as $key_id => $count ) {
				$by_key[ (string) $key_id ] = (int) ( $by_key[ (string) $key_id ] ?? 0 ) + (int) $count;
			}
		}
		ksort( $by_key, SORT_STRING );
		$errors = array_values( array_filter( [
			is_string( $orders['error'] ?? null ) ? $orders['error'] : null,
			is_string( $profiles['error'] ?? null ) ? $profiles['error'] : null,
		] ) );
		$scan_ok         = ! empty( $orders['scan_ok'] ) && ! empty( $profiles['scan_ok'] );
		$done            = ! empty( $orders['done'] ) && ! empty( $profiles['done'] );
		$inventory_clean = $scan_ok
			&& $done
			&& 0 === (int) ( $orders['unreadable_orders'] ?? 0 )
			&& 0 === (int) ( $orders['invalid_snapshots'] ?? 0 )
			&& 0 === (int) ( $orders['invalid_envelopes'] ?? 0 )
			&& 0 === (int) ( $profiles['invalid_documents'] ?? 0 )
			&& 0 === (int) ( $profiles['invalid_envelopes'] ?? 0 );

		// Include configured zero-reference keys as well as keys discovered in
		// envelopes. The active key is never a retirement candidate, even when it
		// currently has no references.
		$provider          = LocalKeyringProvider::from_environment();
		$active_key        = $provider->is_ready() ? $provider->active_key_id() : null;
		$known_key_ids     = array_values( array_unique( array_merge( $provider->key_ids(), array_keys( $by_key ) ) ) );
		$retireable_by_key = [];
		sort( $known_key_ids, SORT_STRING );
		foreach ( $known_key_ids as $key_id ) {
			$key_id = (string) $key_id;
			$retireable_by_key[ $key_id ] = $inventory_clean
				&& 0 === (int) ( $by_key[ $key_id ] ?? 0 )
				&& ( ! is_string( $active_key ) || $key_id !== $active_key );
		}
		return [
			'by_key'             => $by_key,
			'retireable_by_key'  => $retireable_by_key,
			'orders'             => $orders,
			'profiles'           => $profiles,
			'scan_ok'            => $scan_ok,
			'done'               => $done,
			'inventory_clean'    => $inventory_clean,
			'safe_to_retire'     => $inventory_clean && 0 === array_sum( $by_key ),
			'error'              => empty( $errors ) ? null : implode( ',', $errors ),
		];
		} finally {
			OrderIdentityStore::release_global_job_lock( $job_lock );
		}
	}

	/**
	 * Restore drill: verify a CANDIDATE keyring can decrypt a known sample
	 * envelope back to the expected plaintext. Used to prove a key backup is
	 * usable before trusting it (P1.6, readiness gate).
	 *
	 * @return array{ok:bool,code:string,detail:string}
	 */
	public static function verify_restore( string $keyring_json, string $envelope_string, string $expected_plain, array $context_array ) : array {
		$provider = LocalKeyringProvider::from_json( $keyring_json );
		if ( ! $provider->is_ready() ) {
			return [ 'ok' => false, 'code' => 'keyring_invalid', 'detail' => $provider->last_error() ];
		}

		$vault = new IdentityVault( $provider );
		if ( '' === IdentityVault::preferred_alg() ) {
			return [ 'ok' => false, 'code' => 'crypto_unavailable', 'detail' => 'sodium/openssl not available in this environment.' ];
		}

		try {
			$context = new IdentityContext( $context_array );
		} catch ( \InvalidArgumentException $e ) {
			return [ 'ok' => false, 'code' => 'context_invalid', 'detail' => $e->getMessage() ];
		}

		$opened = $vault->open( $envelope_string, $context, 'restore-verify' );
		if ( is_wp_error( $opened ) ) {
			return [ 'ok' => false, 'code' => 'decrypt_failed', 'detail' => $opened->get_error_code() ];
		}

		$match = hash_equals( $expected_plain, $opened->reveal() );
		return [ 'ok' => $match, 'code' => $match ? 'ok' : 'mismatch', 'detail' => '' ];
	}

	/** Register the WP-CLI command. No-op outside WP-CLI. */
	public static function register_cli() : void {
		if ( defined( 'WP_CLI' ) && \WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'codela identity', Identity_CLI::class );
		}
	}
}

if ( defined( 'WP_CLI' ) && \WP_CLI ) {

	/**
	 * WP-CLI: `wp codela identity <subcommand>`.
	 *
	 * Thin wrapper over IdentityOps. Read/utility only — it never reads or
	 * mutates live identity records.
	 */
	final class Identity_CLI {

		/**
		 * Print the vault health/preflight report.
		 *
		 * ## OPTIONS
		 * [--format=<format>]
		 * : json (default) or table.
		 *
		 * @param array $args
		 * @param array $assoc
		 */
		public function health( $args, $assoc ) : void {
			$report = IdentityOps::health_report();
			if ( ( $assoc['format'] ?? 'json' ) === 'table' ) {
				foreach ( $report as $k => $v ) {
					\WP_CLI::line( str_pad( $k, 28 ) . ' : ' . ( is_bool( $v ) ? ( $v ? 'true' : 'false' ) : ( null === $v ? 'null' : $v ) ) );
				}
			} else {
				\WP_CLI::line( (string) wp_json_encode_compat( $report ) );
			}
			if ( empty( $report['any_aead_available'] ) ) {
				\WP_CLI::warning( 'No AEAD algorithm available (sodium/openssl). The vault is fail-closed here.' );
			}
			if ( empty( $report['provider_ready'] ) ) {
				\WP_CLI::warning( 'Keyring is not configured/valid. Set CODELA_IDENTITY_KEYRING (see keygen).' );
			}
			if ( empty( $report['recovery_drill_verified'] ) ) {
				\WP_CLI::warning( 'Recovery drill is not current. Complete the runbook, then set CODELA_IDENTITY_RECOVERY_VERIFIED_AT to its ISO date.' );
			}
			if ( empty( $report['audit_integrity_external'] ) ) {
				\WP_CLI::warning( 'CODELA_IDENTITY_AUDIT_INTEGRITY_KEY is missing/short; audit hashes currently depend on the WordPress auth salt.' );
			}
			if ( empty( $report['audit_table_ready'] ) ) {
				\WP_CLI::warning( 'Durable identity audit table is not installed; visit wp-admin or reactivate the plugin before go-live.' );
			}
			if ( ! empty( $report['audit_table_ready'] ) && empty( $report['audit_storage_healthy'] ) ) {
				\WP_CLI::warning( 'Identity audit table writes are degraded; inspect the fallback queue and database before continuing.' );
			}
		}

		/**
		 * Generate a fresh keyring string to place in wp-config.php or the env.
		 *
		 * ## OPTIONS
		 * [--key-id=<id>]
		 * : Key id for the new key (default k1).
		 */
		public function keygen( $args, $assoc ) : void {
			$keyring = IdentityOps::generate_keyring( (string) ( $assoc['key-id'] ?? 'k1' ) );
			\WP_CLI::line( '' );
			\WP_CLI::line( "define( 'CODELA_IDENTITY_KEYRING', '" . $keyring . "' );" );
			\WP_CLI::line( '' );
			\WP_CLI::warning( 'Store a copy of this keyring OFFLINE and SEPARATE from your site backup. Losing it makes sealed values unrecoverable.' );
		}

		/**
		 * Migrate existing orders' legacy plaintext identity into the canonical
		 * encrypted snapshot (P2.3). Idempotent + resumable. Requires
		 * encrypted-write enabled (readiness gate).
		 *
		 * ## OPTIONS
		 * [--batch=<n>]
		 * : Orders per batch (default 100).
		 * [--max=<n>]
		 * : Stop after roughly N orders (0 = all, default 0).
		 * [--after=<id>]
		 * : Start after this order id (resume cursor; default 0).
		 * [--delete-legacy]
		 * : After verified sealing, remove legacy plaintext copies. Also requires
		 *   CODELA_IDENTITY_PLAINTEXT_PURGE_APPROVED=true and the confirmation flag.
		 * [--confirm-delete-legacy=<token>]
		 * : Must equal DELETE-VERIFIED-PLAINTEXT when --delete-legacy is used.
		 * [--dry-run]
		 * : Report what WOULD be sealed without writing.
		 */
		public function migrate_orders( $args, $assoc ) : void {
			$store = OrderIdentityStore::class;
			if ( ! $store::is_enabled() ) {
				\WP_CLI::error( 'Encrypted-new-write is not enabled (set CODELA_IDENTITY_ENCRYPTED_WRITES and a keyring; check `wp codela identity health`).' );
			}
			$batch        = max( 1, (int) ( $assoc['batch'] ?? 100 ) );
			$max          = max( 0, (int) ( $assoc['max'] ?? 0 ) );
			$after        = max( 0, (int) ( $assoc['after'] ?? 0 ) );
			$delete_legacy = isset( $assoc['delete-legacy'] );
			$dry_run      = isset( $assoc['dry-run'] );
			if ( $delete_legacy && 'DELETE-VERIFIED-PLAINTEXT' !== (string) ( $assoc['confirm-delete-legacy'] ?? '' ) ) {
				\WP_CLI::error( 'Refusing legacy deletion: pass --confirm-delete-legacy=DELETE-VERIFIED-PLAINTEXT after documented approval.' );
			}
			if ( $delete_legacy && ( ! defined( 'CODELA_IDENTITY_PLAINTEXT_PURGE_APPROVED' ) || true !== CODELA_IDENTITY_PLAINTEXT_PURGE_APPROVED ) ) {
				\WP_CLI::error( 'Refusing legacy deletion: CODELA_IDENTITY_PLAINTEXT_PURGE_APPROVED is not explicitly true.' );
			}

			$totals = [
				'processed' => 0, 'sealed' => 0, 'already_sealed' => 0, 'nothing_to_seal' => 0,
				'would_seal' => 0, 'verify_failed' => 0, 'seal_failed' => 0, 'no_order' => 0,
				'legacy_conflict' => 0, 'canonical_invalid' => 0, 'canonical_unreadable' => 0,
				'canonical_legacy_conflict' => 0, 'cleanup_failed' => 0,
				'purge_not_approved' => 0, 'legal_hold' => 0,
				'locked' => 0, 'concurrent_update' => 0, 'source_changed' => 0, 'rollback_failed' => 0,
				'disabled' => 0, 'unknown' => 0,
			];
			$scan_complete  = false;
			$stopped_at_max = false;
			while ( true ) {
				$r = $store::migrate_batch( $after, $batch, $delete_legacy, $dry_run );
				if ( empty( $r['scan_ok'] ) ) {
					\WP_CLI::error( 'Order migration cursor scan failed. No completion was recorded; retry only after the database issue is resolved.' );
				}
				foreach ( array_keys( $totals ) as $k ) {
					$totals[ $k ] += (int) ( $r[ $k ] ?? 0 );
				}
				$after = (int) $r['last_id'];
				\WP_CLI::line( sprintf( '  …processed %d (sealed %d, already %d, nothing %d, verify_failed %d, seal_failed %d) cursor=%d',
					$totals['processed'], $totals['sealed'], $totals['already_sealed'], $totals['nothing_to_seal'], $totals['verify_failed'], $totals['seal_failed'], $after ) );
				if ( $totals['legacy_conflict'] > 0 || $totals['canonical_invalid'] > 0 || $totals['canonical_unreadable'] > 0 || $totals['canonical_legacy_conflict'] > 0 ) {
					\WP_CLI::line( sprintf( '    quarantined: alias=%d canonical_invalid=%d canonical_unreadable=%d canonical_mismatch=%d',
						$totals['legacy_conflict'], $totals['canonical_invalid'], $totals['canonical_unreadable'], $totals['canonical_legacy_conflict'] ) );
				}
				if ( (int) $totals['disabled'] > 0 ) {
					break;
				}
				if ( ! empty( $r['done'] ) ) {
					$scan_complete = true;
					break;
				}
				if ( $max > 0 && $totals['processed'] >= $max ) {
					$stopped_at_max = true;
					break;
				}
			}
			$incomplete = 0;
			foreach ( [
				'verify_failed', 'seal_failed', 'no_order', 'legacy_conflict',
				'canonical_invalid', 'canonical_unreadable', 'canonical_legacy_conflict',
				'cleanup_failed', 'purge_not_approved', 'legal_hold', 'locked',
				'concurrent_update', 'source_changed', 'rollback_failed', 'disabled', 'unknown',
			] as $status ) {
				$incomplete += (int) $totals[ $status ];
			}
			if ( $incomplete > 0 ) {
				\WP_CLI::warning( 'Some records are conflicted, invalid, or failed verification. Their legacy source was kept; do not clean it up.' );
			}
			if ( $incomplete > 0 || ! $scan_complete || $stopped_at_max ) {
				\WP_CLI::error( sprintf(
					'Migration incomplete at cursor %d: %d blocked/failed record(s)%s. Fix or resume; no completion was recorded.',
					$after,
					$incomplete,
					$stopped_at_max ? ' and --max stopped the scan early' : ''
				) );
			}
			\WP_CLI::success( sprintf( '%s: processed %d, sealed %d.', $dry_run ? 'Dry run' : 'Migration', $totals['processed'], $dry_run ? $totals['would_seal'] : $totals['sealed'] ) );
		}

		/**
		 * Rotate existing order snapshots onto the active key (P2.5). Re-seals with
		 * the active key, preserving each record's context. Idempotent + resumable.
		 * Run after adding a new active key (keep the old key in the keyring until
		 * this reports zero remaining under it).
		 *
		 * ## OPTIONS
		 * [--batch=<n>]
		 * : Orders per batch (default 100).
		 * [--after=<id>]
		 * : Start after this order id (resume cursor; default 0).
		 */
		public function rotate_orders( $args, $assoc ) : void {
			$store = OrderIdentityStore::class;
			if ( ! $store::is_enabled() ) {
				\WP_CLI::error( 'Encrypted-new-write is not enabled; cannot rotate.' );
			}
			$batch  = max( 1, (int) ( $assoc['batch'] ?? 100 ) );
			$after  = max( 0, (int) ( $assoc['after'] ?? 0 ) );
			$totals = [
				'processed' => 0, 'rotated' => 0, 'already_current' => 0, 'no_snapshot' => 0,
				'verify_failed' => 0, 'reseal_failed' => 0, 'decrypt_failed' => 0,
				'invalid_snapshot' => 0, 'locked' => 0, 'job_locked' => 0, 'concurrent_update' => 0,
				'save_failed' => 0, 'rollback_failed' => 0, 'no_active_key' => 0,
				'disabled' => 0, 'unknown' => 0,
			];
			while ( true ) {
				$r = $store::rotate_batch( $after, $batch );
				if ( empty( $r['scan_ok'] ) ) {
					\WP_CLI::error( 'Order rotation cursor scan failed. No completion was recorded; keep every existing key.' );
				}
				foreach ( array_keys( $totals ) as $k ) {
					$totals[ $k ] += (int) ( $r[ $k ] ?? 0 );
				}
				$after = (int) $r['last_id'];
				\WP_CLI::line( sprintf( '  …processed %d (rotated %d, already %d, verify_failed %d, reseal_failed %d) cursor=%d',
					$totals['processed'], $totals['rotated'], $totals['already_current'], $totals['verify_failed'], $totals['reseal_failed'], $after ) );
				if ( $totals['invalid_snapshot'] > 0 || $totals['rollback_failed'] > 0 ) {
					\WP_CLI::line( sprintf( '    blocked: invalid_snapshot=%d rollback_failed=%d', $totals['invalid_snapshot'], $totals['rollback_failed'] ) );
				}
				if ( (int) $totals['disabled'] > 0 ) {
					break;
				}
				if ( ! empty( $r['done'] ) ) { break; }
			}
			$rotation_incomplete = 0;
			foreach ( [
				'verify_failed', 'reseal_failed', 'decrypt_failed', 'invalid_snapshot',
				'locked', 'job_locked', 'concurrent_update', 'save_failed',
				'rollback_failed', 'no_active_key', 'disabled', 'unknown',
			] as $status ) {
				$rotation_incomplete += (int) $totals[ $status ];
			}
			if ( $rotation_incomplete > 0 ) {
				\WP_CLI::warning( 'Some records failed to rotate; the old key must remain in the keyring. Investigate.' );
			}
			\WP_CLI::line( sprintf( 'Rotation: processed %d, rotated %d.', $totals['processed'], $totals['rotated'] ) );
			$refs = IdentityOps::key_references( $batch );
			\WP_CLI::line( 'All key references after order rotation: ' . (string) wp_json_encode_compat( $refs['by_key'] ) );
			if ( empty( $refs['scan_ok'] ) || empty( $refs['done'] ) ) {
				\WP_CLI::error( 'Key-reference inventory scan failed or did not complete. Do not retire any key.' );
			}
			if ( (int) ( $refs['orders']['unreadable_orders'] ?? 0 ) > 0
				|| (int) ( $refs['orders']['invalid_snapshots'] ?? 0 ) > 0
				|| (int) ( $refs['orders']['invalid_envelopes'] ?? 0 ) > 0
				|| (int) ( $refs['profiles']['invalid_documents'] ?? 0 ) > 0
				|| (int) ( $refs['profiles']['invalid_envelopes'] ?? 0 ) > 0 ) {
				\WP_CLI::warning( 'Invalid canonical records remain. Do not retire any key until they are resolved.' );
			}
			if ( ! empty( $refs['profiles']['by_key'] ) ) {
				\WP_CLI::warning( 'Profile envelopes are inventoried but not rotated by rotate-orders. Keep every key still referenced by profiles.' );
			}
			if ( ! empty( $refs['by_key'] ) ) {
				\WP_CLI::warning( 'Key references remain. Never retire a referenced key; use retireable_by_key for the per-key gate.' );
			}
			if ( $rotation_incomplete > 0 ) {
				\WP_CLI::error( sprintf( 'Order rotation incomplete: %d order(s) were blocked or failed. Keep every old key and retry.', $rotation_incomplete ) );
			}
			\WP_CLI::success( 'Order rotation finished and the key-reference inventory scan completed.' );
		}

		/**
		 * Count order and user-profile envelope references without opening values.
		 * `safe_to_retire` is true only when the clean, complete inventory contains
		 * zero references globally. Use `retireable_by_key` for individual inactive
		 * keys; a clean scan alone never makes a referenced key retireable.
		 *
		 * ## OPTIONS
		 * [--batch=<n>]
		 * : Orders per page (default 500).
		 * [--format=<format>]
		 * : json (default) or table.
		 */
		public function key_references( $args, $assoc ) : void {
			$report = IdentityOps::key_references( max( 1, (int) ( $assoc['batch'] ?? 500 ) ) );
			if ( 'table' === ( $assoc['format'] ?? 'json' ) ) {
				$key_ids = array_values( array_unique( array_merge(
					array_keys( (array) $report['by_key'] ),
					array_keys( (array) $report['retireable_by_key'] )
				) ) );
				sort( $key_ids, SORT_STRING );
				foreach ( $key_ids as $key_id ) {
					$count = (int) ( $report['by_key'][ $key_id ] ?? 0 );
					\WP_CLI::line( sprintf(
						'%s : %d total (%d order / %d profile) / retireable=%s',
						$key_id,
						$count,
						(int) ( $report['orders']['by_key'][ $key_id ] ?? 0 ),
						(int) ( $report['profiles']['by_key'][ $key_id ] ?? 0 ),
						! empty( $report['retireable_by_key'][ $key_id ] ) ? 'yes' : 'no'
					) );
				}
				\WP_CLI::line( sprintf(
					'invalid : %d unreadable orders / %d order snapshots / %d order envelopes / %d profile documents / %d profile envelopes',
					(int) ( $report['orders']['unreadable_orders'] ?? 0 ),
					(int) ( $report['orders']['invalid_snapshots'] ?? 0 ),
					(int) ( $report['orders']['invalid_envelopes'] ?? 0 ),
					(int) ( $report['profiles']['invalid_documents'] ?? 0 ),
					(int) ( $report['profiles']['invalid_envelopes'] ?? 0 )
				) );
			} else {
				\WP_CLI::line( (string) wp_json_encode_compat( $report ) );
			}
			if ( empty( $report['scan_ok'] ) || empty( $report['done'] ) ) {
				\WP_CLI::error( 'Key-reference inventory scan failed or did not complete. Do not retire any key.' );
			}
			if ( (int) ( $report['orders']['unreadable_orders'] ?? 0 ) > 0
				|| (int) ( $report['orders']['invalid_snapshots'] ?? 0 ) > 0
				|| (int) ( $report['orders']['invalid_envelopes'] ?? 0 ) > 0
				|| (int) ( $report['profiles']['invalid_documents'] ?? 0 ) > 0
				|| (int) ( $report['profiles']['invalid_envelopes'] ?? 0 ) > 0 ) {
				\WP_CLI::warning( 'Key retirement is unsafe while invalid canonical records exist.' );
			}
			if ( ! empty( $report['by_key'] ) ) {
				\WP_CLI::warning( 'Referenced keys are not retireable. Consult retireable_by_key; do not use scan health alone.' );
			}
		}

		/**
		 * Set or release an order-scoped identity legal hold.
		 *
		 * ## OPTIONS
		 * <order-id>
		 * : WooCommerce order id.
		 * --action=<set|release>
		 * : Hold operation.
		 * --reason-ref=<reference>
		 * : Required for set and release; stored and audited only as a digest.
		 */
		public function legal_hold( $args, $assoc ) : void {
			$order_id = absint( $args[0] ?? 0 );
			$action   = sanitize_key( (string) ( $assoc['action'] ?? '' ) );
			$reason   = sanitize_text_field( (string) ( $assoc['reason-ref'] ?? '' ) );
			if ( $order_id <= 0 || ! in_array( $action, [ 'set', 'release' ], true ) ) {
				\WP_CLI::error( 'Usage: wp codela identity legal-hold <order-id> --action=set|release --reason-ref=CASE-123' );
			}
			if ( strlen( trim( $reason ) ) < 3 ) {
				\WP_CLI::error( '--reason-ref is required when setting or releasing a legal hold.' );
			}
			$result = OrderIdentityStore::change_legal_hold(
				$order_id,
				$action,
				$reason,
				function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0
			);
			if ( is_wp_error( $result ) ) {
				\WP_CLI::error( 'Legal-hold operation failed: ' . $result->get_error_code() );
			}
			\WP_CLI::success( 'Identity legal hold ' . ( 'set' === $action ? 'set.' : 'released.' ) );
		}

		/** Print non-revealing fingerprints of the configured keyring. */
		public function fingerprints( $args, $assoc ) : void {
			$fp = IdentityOps::fingerprints();
			if ( empty( $fp ) ) {
				\WP_CLI::warning( 'No keyring configured.' );
				return;
			}
			foreach ( $fp as $id => $print ) {
				\WP_CLI::line( $id . ' : ' . $print );
			}
		}
	}
}

// Ensure the namespaced JSON helper is available when this file is loaded
// before the envelope class in some contexts.
if ( ! function_exists( __NAMESPACE__ . '\\wp_json_encode_compat' ) ) {
	require_once __DIR__ . '/class-identity-envelope.php';
}
