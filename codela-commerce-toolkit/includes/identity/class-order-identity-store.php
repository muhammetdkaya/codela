<?php
/**
 * OrderIdentityStore — P2.1 bridge between the checkout modules and the
 * IdentityVault for ORDER invoice identity.
 *
 * Writes a single canonical, self-describing snapshot into the
 * `_codela_invoice_identity_v1` order meta: the sensitive numbers (personal_id,
 * business_id) are sealed AEAD envelopes, each stored with the IdentityContext
 * used to seal it (metadata is not secret; it is needed to rebuild the AAD on
 * open). Non-sensitive fields (customer_type, tax_office, company_name) are kept
 * as plaintext in the snapshot.
 *
	 * Writes are gated by the complete production-readiness policy (operator opt-in,
	 * healthy vault, recovery drill, external audit key and durable audit storage).
	 * Reads are flag-independent: an existing canonical snapshot always wins
 * and malformed/decrypt failures are explicit WP_Error results. `null` is
 * reserved for a genuinely absent snapshot, which is the only state in which a
 * separately-gated legacy reader may run.
 *
 * @package Codela\Identity
 */

namespace Codela\Identity;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class OrderIdentityStore {

	public const SNAPSHOT_META = '_codela_invoice_identity_v1';

	/** Canonical field => scope, for the sealed sensitive numbers. */
	private const SEALED_FIELDS = [
		'personal_id' => 'individual',
		'business_id' => 'business',
	];

	private const PLAIN_FIELDS = [ 'customer_type', 'tax_office', 'company_name' ];

	/** Every known order-level plaintext alias, in deterministic precedence order. */
	private const LEGACY_ALIASES = [
		'personal_id' => [
			'_codela_personal_id',
			'codela_personal_id',
			'_codela_tckn',
			'codela_tckn',
			'_billing_tckn',
			'_billing_tc_number',
			'_billing_tc_kimlik_no',
			'codela/cp_personal_id',
			'_wc_other/codela/cp_personal_id',
			'codela_cp_personal_id',
			'_codela_cp_personal_id',
		],
		'business_id' => [
			'_codela_business_id',
			'codela_business_id',
			'_codela_vkn',
			'codela_vkn',
			'_billing_tax_number',
			'_billing_vergi_no',
			'_billing_vergi_nosu',
			'_billing_vergi_numara',
			'codela/cp_business_id',
			'_wc_other/codela/cp_business_id',
			'codela_cp_business_id',
			'_codela_cp_business_id',
		],
	];

	private const LOCK_TTL = 600;
	private const GLOBAL_JOB_LOCK_OPTION = 'codela_identity_global_job_lock';
	private const GLOBAL_JOB_LOCK_TTL = 21600;

	/** @var array|null Request-local owner used to make the global job mutex re-entrant. */
	private static $global_job_lock = null;

	/** @var int */
	private static $global_job_lock_depth = 0;

	public static function is_enabled() : bool {
		return function_exists( 'codela_identity_production_writes_ready' )
			&& codela_identity_production_writes_ready();
	}

	/**
	 * Seal the invoice identity of an order into the canonical snapshot.
	 *
	 * @param int    $order_id
	 * @param array  $invoice   [ customer_type, personal_id, business_id, tax_office, company_name ]
	 * @param array  $policy    [ region, issuing_country, capture_purpose, retention_class, validation_profile_version, source ]
	 * @return array|\WP_Error  the snapshot array that was stored, or WP_Error.
	 */
	public static function seal_snapshot( int $order_id, array $invoice, array $policy ) {
		if ( ! self::is_enabled() ) {
			return new \WP_Error( 'identity_store_disabled', 'Encrypted identity writes are not enabled.' );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'identity_store_no_order', 'Order not found.' );
		}

		$lock = self::acquire_order_lock( $order_id, 'seal' );
		if ( null === $lock ) {
			return new \WP_Error( 'identity_store_locked', 'Another identity operation is already in progress for this order.' );
		}

		try {
			$expected_raw = self::current_snapshot_raw( $order_id );
			if ( is_wp_error( $expected_raw ) ) {
				return $expected_raw;
			}
			return self::seal_snapshot_locked( $order_id, $invoice, $policy, $expected_raw );
		} finally {
			self::release_order_lock( $order_id, $lock );
		}
	}

	/**
	 * Build and store a snapshot while the caller owns the per-order mutex.
	 * The expected raw value is checked immediately before the write so a stale
	 * writer cannot silently replace a newer canonical record.
	 *
	 * @return array|\WP_Error
	 */
	private static function seal_snapshot_locked( int $order_id, array $invoice, array $policy, string $expected_raw ) {
		$vault  = codela_identity_vault();
		$region = strtoupper( (string) ( $policy['region'] ?? 'GLOBAL' ) );
		$revision = 0;
		if ( '' !== $expected_raw ) {
			$existing = self::decode_snapshot( $expected_raw, $order_id );
			if ( is_wp_error( $existing ) ) {
				return new \WP_Error( 'identity_store_existing_invalid', 'The existing canonical snapshot is invalid and will not be overwritten.' );
			}
			$revision = (int) ( $existing['revision'] ?? 0 ) + 1;
		}

		$snapshot = [
			'v'             => 1,
			'revision'      => $revision,
			'customer_type' => (string) ( $invoice['customer_type'] ?? '' ),
			'tax_office'    => (string) ( $invoice['tax_office'] ?? '' ),
			'company_name'  => (string) ( $invoice['company_name'] ?? '' ),
			'fields'        => [],
		];

		foreach ( self::SEALED_FIELDS as $field => $scope ) {
			$value = (string) ( $invoice[ $field ] ?? '' );
			if ( '' === $value ) {
				continue;
			}
			try {
				$context_data = self::context_data( $order_id, $field, $scope, $region, $policy );
				$context = new IdentityContext( $context_data );
			} catch ( \Throwable $e ) {
				// Site-binding persistence and context construction both belong to the
				// secure write boundary. Expose only a stable code; never forward an
				// exception message that could contain provider/storage diagnostics.
				return new \WP_Error( 'identity_store_context', 'Identity context could not be created safely.' );
			}
			$sealed = $vault->seal( $value, $context );
			if ( is_wp_error( $sealed ) ) {
				return $sealed;
			}
			$snapshot['fields'][ $field ] = [
				'ctx' => $context_data,
				'env' => $sealed->to_string(),
			];
		}

		$written = self::write_snapshot_if_unchanged( $order_id, $snapshot, $expected_raw );
		if ( is_wp_error( $written ) ) {
			return $written;
		}

		return $snapshot;
	}

	/**
	 * Compatibility adapter for dual-read callers. `null` has exactly
	 * one security meaning: no canonical snapshot exists (or no order exists), so
	 * the caller may consult the separately-gated legacy reader. Once a canonical
	 * snapshot exists, malformed/context/decrypt failures return WP_Error and must
	 * never trigger legacy fallback. Call read_field_result() for a scalar status.
	 *
	 * @param \WC_Order|int $order
	 * @return string|null|\WP_Error
	 */
	public static function read_field( $order, string $canonical_field ) {
		$result = self::read_field_result( $order, $canonical_field );
		if ( in_array( $result['status'], [ 'no_order', 'no_snapshot' ], true ) ) {
			return null;
		}
		if ( in_array( $result['status'], [ 'value', 'empty' ], true ) ) {
			return (string) ( $result['value'] ?? '' );
		}
		return new \WP_Error(
			(string) ( $result['error'] ?? 'identity_snapshot_read_failed' ),
			'Canonical identity data is unavailable; legacy fallback is forbidden.'
		);
	}

	/**
	 * Explicit, non-ambiguous canonical read contract.
	 *
	 * Status is one of: no_order, no_snapshot, value, empty, error. Error results
	 * expose a stable code only; no plaintext or exception message is returned.
	 *
	 * @param \WC_Order|int $order
	 * @return array{status:string,canonical:bool,value?:string,error?:string}
	 */
	public static function read_field_result( $order, string $canonical_field ) : array {
		$order = ( $order instanceof \WC_Order ) ? $order : wc_get_order( $order );
		if ( ! $order ) {
			return [ 'status' => 'no_order', 'canonical' => false ];
		}
		$raw = (string) $order->get_meta( self::SNAPSHOT_META, true );
		if ( '' === $raw ) {
			return [ 'status' => 'no_snapshot', 'canonical' => false ];
		}
		$order_id = method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0;
		$snapshot = self::decode_snapshot( $raw, $order_id );
		if ( is_wp_error( $snapshot ) ) {
			return [ 'status' => 'error', 'canonical' => true, 'error' => $snapshot->get_error_code() ];
		}

		// Non-sealed fields live in the snapshot as plaintext.
		if ( in_array( $canonical_field, self::PLAIN_FIELDS, true ) ) {
			$value = (string) $snapshot[ $canonical_field ];
			return [ 'status' => '' === $value ? 'empty' : 'value', 'canonical' => true, 'value' => $value ];
		}
		if ( ! isset( self::SEALED_FIELDS[ $canonical_field ] ) ) {
			return [ 'status' => 'error', 'canonical' => true, 'error' => 'identity_snapshot_unknown_field' ];
		}

		if ( ! isset( $snapshot['fields'][ $canonical_field ] ) ) {
			return [ 'status' => 'empty', 'canonical' => true, 'value' => '' ];
		}
		$entry = $snapshot['fields'][ $canonical_field ];
		if ( ! function_exists( 'codela_identity_vault' ) ) {
			return [ 'status' => 'error', 'canonical' => true, 'error' => 'identity_vault_unavailable' ];
		}
		try {
			$context = new IdentityContext( $entry['ctx'] );
		} catch ( \InvalidArgumentException $e ) {
			return [ 'status' => 'error', 'canonical' => true, 'error' => 'identity_snapshot_context' ];
		}
		$opened = codela_identity_vault()->open( (string) $entry['env'], $context, 'order_invoice_read' );
		if ( is_wp_error( $opened ) ) {
			return [ 'status' => 'error', 'canonical' => true, 'error' => $opened->get_error_code() ];
		}
		$value = $opened->reveal();
		return [ 'status' => '' === $value ? 'empty' : 'value', 'canonical' => true, 'value' => $value ];
	}

	/**
	 * Return authenticated, non-sensitive provenance for a sealed field without
	 * opening its value. Historical labels and policy checks must use this capture
	 * metadata rather than the store's current region setting.
	 *
	 * @return array{status:string,identifier_type?:string,issuing_country?:string,site_region_at_capture?:string,validation_profile_version?:string,capture_purpose?:string,retention_class?:string,source?:string,captured_at?:string,key_id?:string,error?:string}
	 */
	public static function field_metadata( $order, string $canonical_field ) : array {
		$order = ( $order instanceof \WC_Order ) ? $order : wc_get_order( $order );
		if ( ! $order ) {
			return [ 'status' => 'no_order' ];
		}
		$raw = (string) $order->get_meta( self::SNAPSHOT_META, true );
		if ( '' === $raw ) {
			return [ 'status' => 'no_snapshot' ];
		}
		$order_id = method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0;
		$snapshot = self::decode_snapshot( $raw, $order_id );
		if ( is_wp_error( $snapshot ) ) {
			return [ 'status' => 'error', 'error' => $snapshot->get_error_code() ];
		}
		if ( ! isset( self::SEALED_FIELDS[ $canonical_field ] ) ) {
			return [ 'status' => 'error', 'error' => 'identity_snapshot_unknown_field' ];
		}
		if ( ! isset( $snapshot['fields'][ $canonical_field ] ) ) {
			return [ 'status' => 'empty' ];
		}
		$entry = $snapshot['fields'][ $canonical_field ];
		try {
			$context = new IdentityContext( $entry['ctx'] );
		} catch ( \InvalidArgumentException $e ) {
			return [ 'status' => 'error', 'error' => 'identity_snapshot_context' ];
		}
		$envelope = IdentityEnvelope::parse( (string) $entry['env'] );
		if ( is_wp_error( $envelope ) ) {
			return [ 'status' => 'error', 'error' => $envelope->get_error_code() ];
		}
		return [
			'status'                     => 'ok',
			'identifier_type'            => $context->get( 'identifier_type' ),
			'issuing_country'            => $context->get( 'issuing_country' ),
			'site_region_at_capture'     => $context->get( 'site_region_at_capture' ),
			'validation_profile_version' => $context->get( 'validation_profile_version' ),
			'capture_purpose'            => $context->get( 'capture_purpose' ),
			'retention_class'            => $context->get( 'retention_class' ),
			'source'                     => $context->get( 'source' ),
			'captured_at'                => $context->get( 'captured_at' ),
			'key_id'                     => $envelope->key_id(),
		];
	}

	/** Does this order have a canonical encrypted snapshot? */
	public static function has_snapshot( $order ) : bool {
		$order = ( $order instanceof \WC_Order ) ? $order : wc_get_order( $order );
		return $order && '' !== (string) $order->get_meta( self::SNAPSHOT_META, true );
	}

	/**
	 * Migrate ONE order's legacy plaintext identity into the canonical encrypted
	 * snapshot (P2.3). Byte-for-byte: the legacy value is sealed exactly as stored
	 * (no normalization — the historical capture type/region are unknown, so the
	 * record is marked legacy_untyped and never guessed). Read-back verified for
	 * exact equality before the legacy source may be removed. Idempotent (skips
	 * already-sealed orders) and safe to re-run. Requires encrypted-write enabled.
	 *
	 * @return array{status:string,field?:string,error?:string,deleted_legacy?:bool}
	 */
	public static function migrate_order( int $order_id, bool $delete_legacy = false, bool $dry_run = false ) : array {
		if ( ! self::is_enabled() ) {
			return [ 'status' => 'disabled' ];
		}
		if ( $delete_legacy && ! self::legacy_cleanup_approved() ) {
			return [ 'status' => 'purge_not_approved' ];
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return [ 'status' => 'no_order' ];
		}
		if ( $delete_legacy && self::order_has_legal_hold( $order ) ) {
			return [ 'status' => 'legal_hold' ];
		}

		// Dry-run is read-only, but still reports alias disagreement instead of
		// silently choosing whichever plaintext alias happens to come first.
		if ( $dry_run ) {
			$existing = self::migration_existing_status( $order );
			if ( null !== $existing ) {
				return $existing;
			}
			$legacy = self::read_legacy_identity( $order );
			if ( ! empty( $legacy['conflicts'] ) ) {
				return [ 'status' => 'legacy_conflict', 'field' => (string) $legacy['conflicts'][0] ];
			}
			if ( '' === $legacy['personal_id'] && '' === $legacy['business_id'] ) {
				return [ 'status' => 'nothing_to_seal' ];
			}
			return [ 'status' => 'would_seal' ];
		}

		$lock = self::acquire_order_lock( $order_id, 'migrate' );
		if ( null === $lock ) {
			return [ 'status' => 'locked' ];
		}

		try {
			// Re-read everything after acquiring the mutex. This closes the common
			// check-then-write race between a checkout save and a CLI migration.
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return [ 'status' => 'no_order' ];
			}
			self::refresh_order_meta( $order );
			$existing = self::migration_existing_status( $order );
			if ( null !== $existing ) {
				if ( $delete_legacy && 'already_sealed' === $existing['status'] && ! empty( $existing['has_legacy'] ) ) {
					$cleanup_source = self::read_legacy_identity( $order );
					$cleaned = self::delete_legacy_aliases( $order_id, (string) $cleanup_source['fingerprint'] );
					if ( is_wp_error( $cleaned ) ) {
						return [ 'status' => 'cleanup_failed', 'error' => $cleaned->get_error_code() ];
					}
					$existing['deleted_legacy'] = true;
				}
				return $existing;
			}

			$legacy = self::read_legacy_identity( $order );
			if ( ! empty( $legacy['conflicts'] ) ) {
				return [ 'status' => 'legacy_conflict', 'field' => (string) $legacy['conflicts'][0] ];
			}
			if ( '' === $legacy['personal_id'] && '' === $legacy['business_id'] ) {
				return [ 'status' => 'nothing_to_seal' ];
			}

			$original_raw = '';
			$sealed = self::seal_snapshot_locked( $order_id, $legacy, self::migration_policy(), $original_raw );
			if ( is_wp_error( $sealed ) ) {
				$status = 'identity_store_concurrent_update' === $sealed->get_error_code() ? 'concurrent_update' : 'seal_failed';
				return [ 'status' => $status, 'error' => $sealed->get_error_code() ];
			}
			$written_raw = self::current_snapshot_raw( $order_id );
			if ( is_wp_error( $written_raw ) ) {
				return [ 'status' => 'verify_failed', 'error' => $written_raw->get_error_code() ];
			}

			// Read-back exact-equality verification before touching the legacy source.
			foreach ( array_keys( self::SEALED_FIELDS ) as $field ) {
				if ( '' === $legacy[ $field ] ) {
					continue;
				}
				$back = self::read_field_result( $order_id, $field );
				if ( 'value' !== $back['status'] || ! hash_equals( $legacy[ $field ], (string) ( $back['value'] ?? '' ) ) ) {
					$rolled_back = self::restore_snapshot_if_unchanged( $order_id, $written_raw, $original_raw );
					return is_wp_error( $rolled_back )
						? [ 'status' => 'rollback_failed', 'field' => $field, 'error' => $rolled_back->get_error_code() ]
						: [ 'status' => 'verify_failed', 'field' => $field, 'rolled_back' => true ];
				}
			}

			// CAS the plaintext source as well. If any alias or companion invoice
			// field changed while sealing, retain it and discard our stale snapshot.
			$source_now = wc_get_order( $order_id );
			if ( ! $source_now ) {
				$rolled_back = self::restore_snapshot_if_unchanged( $order_id, $written_raw, $original_raw );
				return is_wp_error( $rolled_back )
					? [ 'status' => 'rollback_failed', 'error' => $rolled_back->get_error_code() ]
					: [ 'status' => 'no_order', 'rolled_back' => true ];
			}
			self::refresh_order_meta( $source_now );
			$current_legacy = self::read_legacy_identity( $source_now );
			if ( ! hash_equals( (string) $legacy['fingerprint'], (string) $current_legacy['fingerprint'] ) ) {
				$rolled_back = self::restore_snapshot_if_unchanged( $order_id, $written_raw, $original_raw );
				return is_wp_error( $rolled_back )
					? [ 'status' => 'rollback_failed', 'error' => $rolled_back->get_error_code() ]
					: [ 'status' => 'source_changed', 'rolled_back' => true ];
			}

			if ( $delete_legacy ) {
				$cleaned = self::delete_legacy_aliases( $order_id, (string) $legacy['fingerprint'] );
				if ( is_wp_error( $cleaned ) ) {
					return [ 'status' => 'cleanup_failed', 'error' => $cleaned->get_error_code() ];
				}
			}

			return [ 'status' => 'sealed', 'deleted_legacy' => $delete_legacy ];
		} finally {
			self::release_order_lock( $order_id, $lock );
		}
	}

	/**
	 * Process one migration batch of orders with id > $after_id, ascending.
	 * Resumable via the returned last_id cursor; idempotent.
	 *
	 * @return array counts + last_id + done.
	 */
	public static function migrate_batch( int $after_id, int $batch, bool $delete_legacy = false, bool $dry_run = false ) : array {
		$scan_error = null;
		$ids        = self::order_ids_after( $after_id, max( 1, $batch ), $scan_error );
		$counts  = [
			'processed' => 0, 'sealed' => 0, 'already_sealed' => 0, 'nothing_to_seal' => 0,
			'would_seal' => 0, 'verify_failed' => 0, 'seal_failed' => 0, 'no_order' => 0,
			'legacy_conflict' => 0, 'canonical_invalid' => 0, 'canonical_unreadable' => 0,
			'canonical_legacy_conflict' => 0, 'cleanup_failed' => 0,
			'purge_not_approved' => 0, 'legal_hold' => 0,
			'locked' => 0, 'concurrent_update' => 0, 'source_changed' => 0, 'rollback_failed' => 0,
			'disabled' => 0, 'unknown' => 0, 'incomplete' => 0, 'complete' => false,
			'last_id' => $after_id, 'scan_ok' => null === $scan_error,
			'error' => $scan_error, 'done' => false,
		];
		if ( null !== $scan_error ) {
			return $counts;
		}
		$aborted = false;
		foreach ( $ids as $id ) {
			$result = self::migrate_order( (int) $id, $delete_legacy, $dry_run );
			$status = (string) ( $result['status'] ?? 'unknown' );
			$counts['processed']++;
			$counts['last_id'] = (int) $id;
			if ( isset( $counts[ $status ] ) ) {
				$counts[ $status ]++;
			} else {
				$counts['unknown']++;
			}
			if ( 'disabled' === $status ) {
				$counts['error'] = 'identity_store_disabled';
				$aborted = true;
				break;
			}
		}
		$counts['done'] = ! $aborted && count( $ids ) < max( 1, $batch );
		foreach ( [
			'verify_failed', 'seal_failed', 'no_order', 'legacy_conflict',
			'canonical_invalid', 'canonical_unreadable', 'canonical_legacy_conflict',
			'cleanup_failed', 'purge_not_approved', 'legal_hold', 'locked',
			'concurrent_update', 'source_changed', 'rollback_failed', 'disabled', 'unknown',
		] as $status ) {
			$counts['incomplete'] += (int) $counts[ $status ];
		}
		$counts['complete'] = ! empty( $counts['scan_ok'] )
			&& ! empty( $counts['done'] )
			&& 0 === (int) $counts['incomplete'];
		return $counts;
	}

	/**
	 * Rotate ONE order's snapshot onto the active key (P2.5): decrypt each sealed
	 * field with its (retained) old key, re-seal under the active key preserving
	 * the record's semantic context (bumping record_revision), read-back verified.
	 * Idempotent: no-op when already under the active key.
	 *
	 * @return array{status:string,field?:string,to_key?:string,error?:string}
	 */
	public static function rotate_order( int $order_id ) : array {
		if ( ! self::is_enabled() ) {
			return [ 'status' => 'disabled' ];
		}
		$job_lock = self::acquire_global_job_lock( 'rotate' );
		if ( null === $job_lock ) {
			return [ 'status' => 'job_locked' ];
		}
		try {
			$order = wc_get_order( $order_id );
			if ( ! $order || ! self::has_snapshot( $order ) ) {
				return [ 'status' => 'no_snapshot' ];
			}

			$lock = self::acquire_order_lock( $order_id, 'rotate' );
			if ( null === $lock ) {
				return [ 'status' => 'locked' ];
			}

			try {
			$active = LocalKeyringProvider::from_environment()->active_key_id();
			if ( is_wp_error( $active ) ) {
				return [ 'status' => 'no_active_key' ];
			}

			$original_raw = self::current_snapshot_raw( $order_id );
			if ( is_wp_error( $original_raw ) || '' === $original_raw ) {
				return [ 'status' => 'no_snapshot' ];
			}
			$snapshot = self::decode_snapshot( $original_raw, $order_id );
			if ( is_wp_error( $snapshot ) ) {
				return [ 'status' => 'invalid_snapshot', 'error' => $snapshot->get_error_code() ];
			}

			$needs = false;
			foreach ( $snapshot['fields'] as $field => $entry ) {
				$env = IdentityEnvelope::parse( (string) $entry['env'] );
				if ( is_wp_error( $env ) ) {
					return [ 'status' => 'invalid_snapshot', 'field' => (string) $field, 'error' => $env->get_error_code() ];
				}
				if ( $env->key_id() !== $active ) {
					$needs = true;
				}
			}
			if ( ! $needs ) {
				return [ 'status' => 'already_current' ];
			}

			$originals  = [];
			$new_fields = [];
			foreach ( $snapshot['fields'] as $field => $entry ) {
				$read = self::read_field_result( $order_id, (string) $field );
				if ( ! in_array( $read['status'], [ 'value', 'empty' ], true ) ) {
					return [ 'status' => 'decrypt_failed', 'field' => (string) $field, 'error' => (string) ( $read['error'] ?? 'identity_read_failed' ) ];
				}
				$value = (string) ( $read['value'] ?? '' );
				$originals[ $field ] = [
					'value'       => $value,
					'record_id'   => (string) $entry['ctx']['record_id'],
					'captured_at' => (string) $entry['ctx']['captured_at'],
					'revision'    => (string) $entry['ctx']['record_revision'],
				];
				$resealed = self::reseal_field( $value, (array) $entry['ctx'] );
				if ( is_wp_error( $resealed ) ) {
					return [ 'status' => 'reseal_failed', 'field' => (string) $field, 'error' => $resealed->get_error_code() ];
				}
				$new_fields[ $field ] = $resealed;
			}

			$snapshot['fields']   = $new_fields;
			$snapshot['revision'] = (int) ( $snapshot['revision'] ?? 0 ) + 1;
			$written_raw = self::write_snapshot_if_unchanged( $order_id, $snapshot, $original_raw );
			if ( is_wp_error( $written_raw ) ) {
				$status = 'identity_store_concurrent_update' === $written_raw->get_error_code() ? 'concurrent_update' : 'save_failed';
				return [ 'status' => $status, 'error' => $written_raw->get_error_code() ];
			}

			// Verify plaintext, active-key reference, and provenance invariants. Any
			// mismatch restores the exact pre-rotation snapshot before returning.
			$verify_snapshot = self::decode_snapshot( self::current_snapshot_raw_string( $order_id ), $order_id );
			foreach ( $originals as $field => $original ) {
				$read  = self::read_field_result( $order_id, (string) $field );
				$entry = ! is_wp_error( $verify_snapshot ) ? ( $verify_snapshot['fields'][ $field ] ?? null ) : null;
				$env   = is_array( $entry ) ? IdentityEnvelope::parse( (string) $entry['env'] ) : new \WP_Error( 'identity_rotation_verify_entry', 'Missing rotated entry.' );
				$valid = in_array( $read['status'], [ 'value', 'empty' ], true )
					&& hash_equals( (string) $original['value'], (string) ( $read['value'] ?? '' ) )
					&& is_array( $entry )
					&& hash_equals( (string) $original['record_id'], (string) $entry['ctx']['record_id'] )
					&& hash_equals( (string) $original['captured_at'], (string) $entry['ctx']['captured_at'] )
					&& (string) $entry['ctx']['record_revision'] === (string) ( (int) $original['revision'] + 1 )
					&& $env instanceof IdentityEnvelope
					&& hash_equals( (string) $active, $env->key_id() );
				if ( ! $valid ) {
					$rolled_back = self::restore_snapshot_if_unchanged( $order_id, $written_raw, $original_raw );
					return is_wp_error( $rolled_back )
						? [ 'status' => 'rollback_failed', 'field' => (string) $field, 'error' => $rolled_back->get_error_code() ]
						: [ 'status' => 'verify_failed', 'field' => (string) $field, 'rolled_back' => true ];
				}
			}
			return [ 'status' => 'rotated', 'to_key' => (string) $active ];
			} finally {
				self::release_order_lock( $order_id, $lock );
			}
		} finally {
			self::release_global_job_lock( $job_lock );
		}
	}

	/** Process one rotation batch (orders id > $after_id, ascending). Resumable. */
	public static function rotate_batch( int $after_id, int $batch ) : array {
		$scan_error = null;
		$ids        = self::order_ids_after( $after_id, max( 1, $batch ), $scan_error );
		$counts = [
			'processed' => 0, 'rotated' => 0, 'already_current' => 0, 'no_snapshot' => 0,
			'verify_failed' => 0, 'reseal_failed' => 0, 'decrypt_failed' => 0,
			'invalid_snapshot' => 0, 'locked' => 0, 'job_locked' => 0, 'concurrent_update' => 0,
			'save_failed' => 0, 'rollback_failed' => 0, 'no_active_key' => 0,
			'disabled' => 0, 'unknown' => 0, 'incomplete' => 0, 'complete' => false,
			'last_id' => $after_id, 'scan_ok' => null === $scan_error,
			'error' => $scan_error, 'done' => false,
		];
		if ( null !== $scan_error ) {
			return $counts;
		}
		$aborted = false;
		foreach ( $ids as $id ) {
			$result = self::rotate_order( (int) $id );
			$status = (string) ( $result['status'] ?? 'unknown' );
			$counts['processed']++;
			$counts['last_id'] = (int) $id;
			if ( isset( $counts[ $status ] ) ) {
				$counts[ $status ]++;
			} else {
				$counts['unknown']++;
			}
			if ( 'disabled' === $status ) {
				$counts['error'] = 'identity_store_disabled';
				$aborted = true;
				break;
			}
		}
		$counts['done'] = ! $aborted && count( $ids ) < max( 1, $batch );
		foreach ( [
			'verify_failed', 'reseal_failed', 'decrypt_failed', 'invalid_snapshot',
			'locked', 'job_locked', 'concurrent_update', 'save_failed',
			'rollback_failed', 'no_active_key', 'disabled', 'unknown',
		] as $status ) {
			$counts['incomplete'] += (int) $counts[ $status ];
		}
		$counts['complete'] = ! empty( $counts['scan_ok'] )
			&& ! empty( $counts['done'] )
			&& 0 === (int) $counts['incomplete'];
		return $counts;
	}

	/**
	 * Re-seal a single decrypted value under the active key, preserving the
	 * record's semantic context and bumping record_revision.
	 *
	 * @return array{ctx:array,env:string}|\WP_Error
	 */
	private static function reseal_field( string $value, array $original_ctx ) {
		if ( empty( $original_ctx['record_id'] ) || empty( $original_ctx['captured_at'] ) ) {
			return new \WP_Error( 'identity_reseal_provenance', 'Rotation requires immutable record provenance.' );
		}
		if ( ! isset( $original_ctx['record_revision'] ) || ! ctype_digit( (string) $original_ctx['record_revision'] ) ) {
			return new \WP_Error( 'identity_reseal_revision', 'Rotation requires a numeric record revision.' );
		}
		$ctx_data                    = $original_ctx;
		$ctx_data['record_revision'] = (string) ( (int) ( $original_ctx['record_revision'] ?? '0' ) + 1 );
		try {
			$context = new IdentityContext( $ctx_data );
		} catch ( \InvalidArgumentException $e ) {
			return new \WP_Error( 'identity_reseal_context', $e->getMessage() );
		}
		$env = codela_identity_vault()->seal( $value, $context );
		if ( is_wp_error( $env ) ) {
			return $env;
		}
		return [ 'ctx' => $ctx_data, 'env' => $env->to_string() ];
	}

	/**
	 * Read an order's legacy plaintext invoice identity byte-for-byte, while
	 * detecting disagreement between aliases. Sensitive values and their hashes
	 * stay private to this class and are never returned by an operational result.
	 */
	private static function read_legacy_identity( \WC_Order $order ) : array {
		$states = [];
		$conflicts = [];
		foreach ( self::LEGACY_ALIASES as $field => $aliases ) {
			$states[ $field ] = self::legacy_alias_state( $order, $aliases );
			if ( $states[ $field ]['conflict'] ) {
				$conflicts[] = $field;
			}
		}
		$type_raw = self::legacy_scalar_meta( $order, '_codela_customer_type' );
		$tax_raw  = self::legacy_scalar_meta( $order, '_codela_tax_office' );
		$name_raw = self::legacy_scalar_meta( $order, '_codela_company_name' );
		if ( ! $type_raw['valid'] ) {
			$conflicts[] = 'customer_type';
		}
		if ( ! $tax_raw['valid'] ) {
			$conflicts[] = 'tax_office';
		}
		if ( ! $name_raw['valid'] ) {
			$conflicts[] = 'company_name';
		}
		$type = $type_raw['value'];
		if ( ! in_array( $type, [ 'individual', 'company' ], true ) ) {
			$type = '' !== $states['business_id']['value'] ? 'company' : 'individual';
		}
		$identity = [
			'customer_type' => $type,
			'personal_id'   => $states['personal_id']['value'],
			'business_id'   => $states['business_id']['value'],
			'tax_office'    => $tax_raw['value'],
			'company_name'  => $name_raw['value'],
			'conflicts'     => $conflicts,
		];

		// Fingerprint all aliases (including empty ones), not just the selected
		// value. It is used only as an in-memory compare-and-swap token.
		$fingerprint_parts = [
			'_codela_customer_type', $type_raw['fingerprint_value'],
			'_codela_tax_office', $tax_raw['fingerprint_value'],
			'_codela_company_name', $name_raw['fingerprint_value'],
		];
		foreach ( $states as $state ) {
			foreach ( $state['aliases'] as $key => $value ) {
				$fingerprint_parts[] = (string) $key;
				$fingerprint_parts[] = (string) $value;
			}
		}
		$identity['fingerprint'] = hash( 'sha256', IdentityContext::canonical_encode( $fingerprint_parts ) );
		return $identity;
	}

	/** @return array{value:string,conflict:bool,aliases:array<string,string>} */
	private static function legacy_alias_state( \WC_Order $order, array $aliases ) : array {
		$values = [];
		$unique = [];
		$chosen = '';
		$invalid = false;
		foreach ( $aliases as $key ) {
			$scalar = self::legacy_scalar_meta( $order, (string) $key );
			$value  = $scalar['value'];
			if ( ! $scalar['valid'] ) {
				$invalid = true;
				$value = $scalar['fingerprint_value'];
			}
			$values[ (string) $key ] = $value;
			if ( '' === $value ) {
				continue;
			}
			if ( '' === $chosen ) {
				$chosen = $value;
			}
			if ( ! in_array( $value, $unique, true ) ) {
				$unique[] = $value;
			}
		}
		return [ 'value' => $invalid ? '' : $chosen, 'conflict' => $invalid || count( $unique ) > 1, 'aliases' => $values ];
	}

	/** Convert only scalar legacy meta; non-scalars become a non-secret marker. */
	private static function legacy_scalar_meta( \WC_Order $order, string $key ) : array {
		$raw = $order->get_meta( $key, true );
		if ( null === $raw ) {
			return [ 'valid' => true, 'value' => '', 'fingerprint_value' => '' ];
		}
		if ( ! is_scalar( $raw ) ) {
			$marker = '__invalid_' . gettype( $raw ) . '__';
			return [ 'valid' => false, 'value' => '', 'fingerprint_value' => $marker ];
		}
		$value = (string) $raw;
		return [ 'valid' => true, 'value' => $value, 'fingerprint_value' => $value ];
	}

	/**
	 * Return null when no snapshot exists; otherwise return an operational status
	 * that never contains plaintext.
	 */
	private static function existing_snapshot_status( \WC_Order $order ) : ?array {
		$raw = (string) $order->get_meta( self::SNAPSHOT_META, true );
		if ( '' === $raw ) {
			return null;
		}
		$order_id = method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0;
		$snapshot = self::decode_snapshot( $raw, $order_id );
		if ( is_wp_error( $snapshot ) ) {
			return [ 'status' => 'canonical_invalid', 'error' => $snapshot->get_error_code() ];
		}
		foreach ( array_keys( $snapshot['fields'] ) as $field ) {
			$read = self::read_field_result( $order, (string) $field );
			if ( 'error' === $read['status'] ) {
				return [
					'status' => 'canonical_unreadable',
					'field'  => (string) $field,
					'error'  => (string) ( $read['error'] ?? 'identity_snapshot_read_failed' ),
				];
			}
		}
		return [ 'status' => 'already_sealed' ];
	}

	/** Validate canonical and plaintext aliases agree before idempotent cleanup. */
	private static function migration_existing_status( \WC_Order $order ) : ?array {
		$status = self::existing_snapshot_status( $order );
		if ( null === $status || 'already_sealed' !== $status['status'] ) {
			return $status;
		}
		$legacy = self::read_legacy_identity( $order );
		if ( ! empty( $legacy['conflicts'] ) ) {
			return [ 'status' => 'legacy_conflict', 'field' => (string) $legacy['conflicts'][0] ];
		}
		$has_legacy = false;
		foreach ( array_keys( self::SEALED_FIELDS ) as $field ) {
			if ( '' === $legacy[ $field ] ) {
				continue;
			}
			$has_legacy = true;
			$canonical = self::read_field_result( $order, $field );
			if ( 'value' !== $canonical['status'] || ! hash_equals( $legacy[ $field ], (string) ( $canonical['value'] ?? '' ) ) ) {
				return [ 'status' => 'canonical_legacy_conflict', 'field' => $field ];
			}
		}
		return [ 'status' => 'already_sealed', 'has_legacy' => $has_legacy ];
	}

	/**
	 * Remove known order aliases only after a fresh source fingerprint, legal-hold
	 * and canonical exact-equality check. The caller already owns the per-order
	 * mutex; legal-hold mutations use that same mutex.
	 */
	private static function delete_legacy_aliases( int $order_id, string $expected_fingerprint ) {
		if ( ! self::legacy_cleanup_approved() ) {
			return new \WP_Error( 'identity_cleanup_not_approved', 'Legacy identity cleanup has not been approved.' );
		}
		if ( ! preg_match( '/\A[a-f0-9]{64}\z/', $expected_fingerprint ) ) {
			return new \WP_Error( 'identity_cleanup_source_unknown', 'Legacy identity cleanup requires a fresh source fingerprint.' );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'identity_cleanup_no_order', 'Order not found during legacy cleanup.' );
		}
		self::refresh_order_meta( $order );
		if ( self::order_has_legal_hold( $order ) ) {
			return new \WP_Error( 'identity_cleanup_legal_hold', 'Order is under an identity legal hold.' );
		}
		$current = self::read_legacy_identity( $order );
		if ( ! empty( $current['conflicts'] ) ) {
			return new \WP_Error( 'identity_cleanup_legacy_conflict', 'Legacy identity aliases are inconsistent.' );
		}
		if ( ! hash_equals( $expected_fingerprint, (string) $current['fingerprint'] ) ) {
			return new \WP_Error( 'identity_cleanup_source_changed', 'Legacy identity aliases changed before cleanup.' );
		}
		$canonical = self::migration_existing_status( $order );
		if ( ! is_array( $canonical ) || 'already_sealed' !== (string) ( $canonical['status'] ?? '' ) ) {
			return new \WP_Error( 'identity_cleanup_canonical_unverified', 'Canonical identity data no longer matches the legacy source.' );
		}
		$snapshot_before = self::current_snapshot_raw( $order_id );
		if ( is_wp_error( $snapshot_before ) || '' === $snapshot_before ) {
			return new \WP_Error( 'identity_cleanup_canonical_unverified', 'Canonical identity data is unavailable for cleanup.' );
		}
		$before_values = self::legacy_alias_values( $order );
		if ( is_wp_error( $before_values ) ) {
			return $before_values;
		}
		try {
			foreach ( self::LEGACY_ALIASES as $aliases ) {
				foreach ( $aliases as $key ) {
					$order->delete_meta_data( $key );
				}
			}
			$order->save_meta_data();
		} catch ( \Throwable $e ) {
			$rolled_back = self::restore_legacy_aliases_if_safe( $order_id, $before_values, $expected_fingerprint );
			return is_wp_error( $rolled_back )
				? new \WP_Error( 'identity_cleanup_rollback_failed', 'Legacy cleanup storage failed and its source could not be safely restored.' )
				: new \WP_Error( 'identity_cleanup_save_failed', 'Legacy identity aliases could not be removed.' );
		}
		$verify = wc_get_order( $order_id );
		if ( ! $verify ) {
			return new \WP_Error( 'identity_cleanup_no_order', 'Order not found during legacy cleanup verification.' );
		}
		self::refresh_order_meta( $verify );
		$failure_code = '';
		if ( self::order_has_legal_hold( $verify ) ) {
			$failure_code = 'identity_cleanup_legal_hold_race';
		}
		$snapshot_after = self::current_snapshot_raw( $order_id );
		if ( '' === $failure_code
			&& ( is_wp_error( $snapshot_after ) || ! hash_equals( $snapshot_before, (string) $snapshot_after ) ) ) {
			$failure_code = 'identity_cleanup_canonical_changed';
		}
		if ( '' === $failure_code && ! self::legacy_aliases_are_empty( $verify ) ) {
			$failure_code = 'identity_cleanup_verify_failed';
		}
		if ( '' !== $failure_code ) {
			$rolled_back = self::restore_legacy_aliases_if_safe( $order_id, $before_values, $expected_fingerprint );
			if ( is_wp_error( $rolled_back ) ) {
				return new \WP_Error( 'identity_cleanup_rollback_failed', 'Legacy cleanup failed and its source could not be safely restored.' );
			}
			return new \WP_Error( $failure_code, 'Legacy identity cleanup did not pass its final safety checks.' );
		}
		return true;
	}

	/** @return array<string,string>|\WP_Error */
	private static function legacy_alias_values( \WC_Order $order ) {
		$values = [];
		foreach ( self::LEGACY_ALIASES as $aliases ) {
			foreach ( $aliases as $key ) {
				$value = $order->get_meta( $key, true );
				if ( ! is_scalar( $value ) && null !== $value ) {
					return new \WP_Error( 'identity_cleanup_legacy_malformed', 'A legacy identity alias is malformed.' );
				}
				$values[ (string) $key ] = null === $value ? '' : (string) $value;
			}
		}
		return $values;
	}

	private static function legacy_aliases_are_empty( \WC_Order $order ) : bool {
		foreach ( self::LEGACY_ALIASES as $aliases ) {
			foreach ( $aliases as $key ) {
				$value = $order->get_meta( $key, true );
				if ( ( is_scalar( $value ) && '' !== (string) $value ) || ( ! is_scalar( $value ) && null !== $value ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/** Restore the source only when aliases are empty or still equal their prior values. */
	private static function restore_legacy_aliases_if_safe( int $order_id, array $before_values, string $expected_fingerprint ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'identity_cleanup_rollback_no_order', 'Order not found during legacy cleanup rollback.' );
		}
		self::refresh_order_meta( $order );
		foreach ( $before_values as $key => $before_value ) {
			$current = $order->get_meta( (string) $key, true );
			if ( ! is_scalar( $current ) && null !== $current ) {
				return new \WP_Error( 'identity_cleanup_rollback_conflict', 'A legacy identity alias changed before cleanup rollback.' );
			}
			$current = null === $current ? '' : (string) $current;
			if ( '' !== $current && ! hash_equals( (string) $before_value, $current ) ) {
				return new \WP_Error( 'identity_cleanup_rollback_conflict', 'A legacy identity alias changed before cleanup rollback.' );
			}
		}
		try {
			foreach ( $before_values as $key => $value ) {
				if ( '' === $value ) {
					$order->delete_meta_data( (string) $key );
				} else {
					$order->update_meta_data( (string) $key, $value );
				}
			}
			$order->save_meta_data();
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'identity_cleanup_rollback_save_failed', 'Legacy identity source rollback could not be stored.' );
		}
		$verify = wc_get_order( $order_id );
		if ( ! $verify ) {
			return new \WP_Error( 'identity_cleanup_rollback_no_order', 'Order not found during legacy cleanup rollback verification.' );
		}
		self::refresh_order_meta( $verify );
		$current = self::read_legacy_identity( $verify );
		if ( ! empty( $current['conflicts'] ) || ! hash_equals( $expected_fingerprint, (string) $current['fingerprint'] ) ) {
			return new \WP_Error( 'identity_cleanup_rollback_verify_failed', 'Legacy identity source rollback did not pass read-back.' );
		}
		return true;
	}

	/** Destructive cleanup requires an explicit, out-of-database approval. */
	private static function legacy_cleanup_approved() : bool {
		$approved = defined( 'CODELA_IDENTITY_PLAINTEXT_PURGE_APPROVED' )
			&& true === CODELA_IDENTITY_PLAINTEXT_PURGE_APPROVED;
		if ( ! $approved ) {
			return false;
		}
		return ! function_exists( 'apply_filters' )
			|| (bool) apply_filters( 'codela_identity_plaintext_purge_approved', true );
	}

	private static function order_has_legal_hold( \WC_Order $order ) : bool {
		$value = $order->get_meta( '_codela_identity_legal_hold', true );
		return ! in_array( $value, [ '', 0, '0', false, null ], true );
	}

	/**
	 * Set or release an order legal hold under the canonical order mutex.
	 * Both actions require a reason reference. Only its keyed digest is stored or
	 * audited; audit failure rolls the state back and therefore fails closed.
	 *
	 * @return array|\WP_Error Non-secret operation result.
	 */
	public static function change_legal_hold( int $order_id, string $action, string $reason, int $actor_id = 0 ) {
		$action = strtolower( trim( $action ) );
		$reason = trim( $reason );
		if ( $order_id <= 0 || ! in_array( $action, [ 'set', 'release' ], true ) ) {
			return new \WP_Error( 'identity_legal_hold_invalid_action', 'A valid order and legal-hold action are required.' );
		}
		if ( strlen( $reason ) < 3 || strlen( $reason ) > 512 ) {
			return new \WP_Error( 'identity_legal_hold_reason_required', 'A reason reference between 3 and 512 bytes is required.' );
		}
		$lock = self::acquire_order_lock( $order_id, 'legal_hold_' . $action );
		if ( null === $lock ) {
			return new \WP_Error( 'identity_legal_hold_locked', 'Another identity operation is already in progress for this order.' );
		}

		try {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return new \WP_Error( 'identity_legal_hold_no_order', 'Order not found.' );
			}
			self::refresh_order_meta( $order );
			$old_hold     = $order->get_meta( '_codela_identity_legal_hold', true );
			$old_released = $order->get_meta( '_codela_identity_legal_hold_released_at_gmt', true );
			$salt         = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'codela-identity-legal-hold';
			$reason_ref   = hash_hmac( 'sha256', $reason, (string) $salt );
			$changed_at   = gmdate( 'c' );
			$new_hold     = [
				'v'          => 1,
				'set_at_gmt' => $changed_at,
				'reason_ref' => $reason_ref,
			];

			try {
				if ( 'set' === $action ) {
					$order->update_meta_data( '_codela_identity_legal_hold', $new_hold );
				} else {
					$order->delete_meta_data( '_codela_identity_legal_hold' );
					$order->update_meta_data( '_codela_identity_legal_hold_released_at_gmt', $changed_at );
				}
				$order->save_meta_data();
			} catch ( \Throwable $e ) {
				$rolled_back = self::restore_legal_hold_state( $order_id, $old_hold, $old_released );
				return is_wp_error( $rolled_back )
					? new \WP_Error( 'identity_legal_hold_rollback_failed', 'Legal-hold storage failed and its prior state could not be restored.' )
					: new \WP_Error( 'identity_legal_hold_save_failed', 'Legal-hold state could not be stored.' );
			}

			$verify = wc_get_order( $order_id );
			if ( $verify ) {
				self::refresh_order_meta( $verify );
			}
			$readback_ok = $verify instanceof \WC_Order;
			if ( $readback_ok && 'set' === $action ) {
				$readback_ok = $verify->get_meta( '_codela_identity_legal_hold', true ) === $new_hold;
			} elseif ( $readback_ok ) {
				$readback_ok = ! self::order_has_legal_hold( $verify )
					&& hash_equals( $changed_at, (string) $verify->get_meta( '_codela_identity_legal_hold_released_at_gmt', true ) );
			}
			if ( ! $readback_ok ) {
				$rolled_back = self::restore_legal_hold_state( $order_id, $old_hold, $old_released );
				return is_wp_error( $rolled_back )
					? new \WP_Error( 'identity_legal_hold_rollback_failed', 'Legal-hold read-back failed and its prior state could not be restored.' )
					: new \WP_Error( 'identity_legal_hold_readback_failed', 'Legal-hold state did not pass read-back.' );
			}

			$audit_ok = class_exists( IdentityAudit::class ) && IdentityAudit::record( [
				'actor'       => max( 0, $actor_id ),
				'action'      => 'legal_hold_' . $action,
				'purpose'     => 'legal_hold',
				'object_type' => 'order',
				'object_id'   => (string) $order_id,
				'request_ref' => $reason_ref,
				'result'      => 'ok',
			] );
			if ( ! $audit_ok ) {
				$rolled_back = self::restore_legal_hold_state( $order_id, $old_hold, $old_released );
				return is_wp_error( $rolled_back )
					? new \WP_Error( 'identity_legal_hold_audit_rollback_failed', 'Legal-hold audit failed and its prior state could not be restored.' )
					: new \WP_Error( 'identity_legal_hold_audit_failed', 'Legal-hold state was restored because its audit event could not be stored.' );
			}

			return [ 'status' => 'ok', 'action' => $action ];
		} finally {
			self::release_order_lock( $order_id, $lock );
		}
	}

	/** Restore and verify the exact two legal-hold metadata values. */
	private static function restore_legal_hold_state( int $order_id, $old_hold, $old_released ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'identity_legal_hold_rollback_no_order', 'Order not found during legal-hold rollback.' );
		}
		self::refresh_order_meta( $order );
		try {
			if ( in_array( $old_hold, [ '', null ], true ) ) {
				$order->delete_meta_data( '_codela_identity_legal_hold' );
			} else {
				$order->update_meta_data( '_codela_identity_legal_hold', $old_hold );
			}
			if ( in_array( $old_released, [ '', null ], true ) ) {
				$order->delete_meta_data( '_codela_identity_legal_hold_released_at_gmt' );
			} else {
				$order->update_meta_data( '_codela_identity_legal_hold_released_at_gmt', $old_released );
			}
			$order->save_meta_data();
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'identity_legal_hold_rollback_save_failed', 'Prior legal-hold state could not be stored.' );
		}
		$verify = wc_get_order( $order_id );
		if ( ! $verify ) {
			return new \WP_Error( 'identity_legal_hold_rollback_no_order', 'Order not found during legal-hold rollback verification.' );
		}
		self::refresh_order_meta( $verify );
		if ( $verify->get_meta( '_codela_identity_legal_hold', true ) !== ( in_array( $old_hold, [ '', null ], true ) ? '' : $old_hold )
			|| $verify->get_meta( '_codela_identity_legal_hold_released_at_gmt', true ) !== ( in_array( $old_released, [ '', null ], true ) ? '' : $old_released ) ) {
			return new \WP_Error( 'identity_legal_hold_rollback_verify_failed', 'Prior legal-hold state did not pass read-back.' );
		}
		return true;
	}

	/** Strict v1 snapshot parser and current-order context binding verifier. */
	private static function decode_snapshot( string $raw, int $order_id ) {
		$snapshot = json_decode( $raw, true );
		if ( ! is_array( $snapshot ) || JSON_ERROR_NONE !== json_last_error() ) {
			return new \WP_Error( 'identity_snapshot_json', 'Canonical identity snapshot is not valid JSON.' );
		}
		$version = $snapshot['v'] ?? null;
		if ( ! ( 1 === $version || '1' === $version ) || ! isset( $snapshot['fields'] ) || ! is_array( $snapshot['fields'] ) ) {
			return new \WP_Error( 'identity_snapshot_schema', 'Canonical identity snapshot has an unsupported schema.' );
		}
		foreach ( self::PLAIN_FIELDS as $field ) {
			if ( ! array_key_exists( $field, $snapshot ) || ! is_string( $snapshot[ $field ] ) ) {
				return new \WP_Error( 'identity_snapshot_schema', 'Canonical identity snapshot is missing a required field.' );
			}
		}
		if ( isset( $snapshot['revision'] )
			&& ( ( ! is_int( $snapshot['revision'] ) && ! ctype_digit( (string) $snapshot['revision'] ) ) || (int) $snapshot['revision'] < 0 ) ) {
			return new \WP_Error( 'identity_snapshot_revision', 'Canonical identity snapshot revision is invalid.' );
		}
		$snapshot['revision'] = (int) ( $snapshot['revision'] ?? 0 );

		foreach ( $snapshot['fields'] as $field => $entry ) {
			$field = (string) $field;
			if ( ! isset( self::SEALED_FIELDS[ $field ] ) ) {
				return new \WP_Error( 'identity_snapshot_unknown_field', 'Canonical identity snapshot contains an unknown sealed field.' );
			}
			if ( ! is_array( $entry ) || ! isset( $entry['env'], $entry['ctx'] ) || ! is_string( $entry['env'] ) || '' === $entry['env'] || ! is_array( $entry['ctx'] ) ) {
				return new \WP_Error( 'identity_snapshot_entry', 'Canonical identity snapshot contains a malformed entry.' );
			}
			$parsed = IdentityEnvelope::parse( $entry['env'] );
			if ( is_wp_error( $parsed ) ) {
				return new \WP_Error( 'identity_snapshot_envelope', 'Canonical identity snapshot contains a malformed envelope.' );
			}
			try {
				$context = new IdentityContext( $entry['ctx'] );
			} catch ( \InvalidArgumentException $e ) {
				return new \WP_Error( 'identity_snapshot_context', 'Canonical identity snapshot contains invalid authenticated context.' );
			}
			$expected_site = function_exists( 'codela_identity_site_uuid' ) ? codela_identity_site_uuid() : $context->get( 'immutable_site_uuid' );
			if ( 'order' !== $context->get( 'object_type' )
				|| (string) $order_id !== $context->get( 'object_id' )
				|| $field !== $context->get( 'canonical_field' )
				|| self::SEALED_FIELDS[ $field ] !== $context->get( 'scope' )
				|| ! hash_equals( (string) $expected_site, $context->get( 'immutable_site_uuid' ) ) ) {
				return new \WP_Error( 'identity_snapshot_binding', 'Canonical identity snapshot context does not match this order.' );
			}
			if ( '1' !== $context->get( 'record_version' ) || ! ctype_digit( $context->get( 'record_revision' ) ) ) {
				return new \WP_Error( 'identity_snapshot_revision', 'Canonical identity record revision is invalid.' );
			}
		}
		return $snapshot;
	}

	/** Store only when the raw canonical value still equals the caller's view. */
	private static function write_snapshot_if_unchanged( int $order_id, array $snapshot, string $expected_raw ) {
		$current = self::current_snapshot_raw( $order_id );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( ! hash_equals( $expected_raw, $current ) ) {
			return new \WP_Error( 'identity_store_concurrent_update', 'Canonical identity data changed during the operation.' );
		}
		$encoded = wp_json_encode( $snapshot );
		if ( ! is_string( $encoded ) || '' === $encoded ) {
			return new \WP_Error( 'identity_store_encode_failed', 'Canonical identity snapshot could not be encoded.' );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'identity_store_no_order', 'Order not found.' );
		}
		try {
			$order->update_meta_data( self::SNAPSHOT_META, $encoded );
			$order->save_meta_data();
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'identity_store_save_failed', 'Canonical identity snapshot could not be stored.' );
		}
		$stored = self::current_snapshot_raw( $order_id );
		if ( is_wp_error( $stored ) || ! hash_equals( $encoded, (string) $stored ) ) {
			return new \WP_Error( 'identity_store_readback_failed', 'Canonical identity snapshot did not pass storage read-back.' );
		}
		return $encoded;
	}

	/** Restore an exact prior raw snapshot only if our just-written value remains. */
	private static function restore_snapshot_if_unchanged( int $order_id, string $expected_current, string $restore_raw ) {
		$current = self::current_snapshot_raw( $order_id );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( ! hash_equals( $expected_current, $current ) ) {
			return new \WP_Error( 'identity_store_rollback_conflict', 'Canonical identity data changed before rollback.' );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'identity_store_no_order', 'Order not found.' );
		}
		try {
			if ( '' === $restore_raw ) {
				$order->delete_meta_data( self::SNAPSHOT_META );
			} else {
				$order->update_meta_data( self::SNAPSHOT_META, $restore_raw );
			}
			$order->save_meta_data();
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'identity_store_rollback_save', 'Canonical identity rollback could not be stored.' );
		}
		$restored = self::current_snapshot_raw( $order_id );
		if ( is_wp_error( $restored ) || ! hash_equals( $restore_raw, (string) $restored ) ) {
			return new \WP_Error( 'identity_store_rollback_verify', 'Canonical identity rollback did not pass read-back.' );
		}
		return true;
	}

	/** @return string|\WP_Error */
	private static function current_snapshot_raw( int $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new \WP_Error( 'identity_store_no_order', 'Order not found.' );
		}
		self::refresh_order_meta( $order );
		return (string) $order->get_meta( self::SNAPSHOT_META, true );
	}

	/** Convenience used only where a parser will turn a read failure into invalid. */
	private static function current_snapshot_raw_string( int $order_id ) : string {
		$raw = self::current_snapshot_raw( $order_id );
		return is_wp_error( $raw ) ? '' : $raw;
	}

	private static function refresh_order_meta( $order ) : void {
		if ( is_object( $order ) && method_exists( $order, 'read_meta_data' ) ) {
			$order->read_meta_data( true );
		}
	}

	/**
	 * Acquire the process-wide identity maintenance mutex.
	 *
	 * Rotation and retirement inventories share this lock so a scan cannot
	 * certify a moving key-reference set. The lock is request-locally re-entrant
	 * because a CLI rotation owns it across all batches and then runs the final
	 * inventory under the same lease.
	 *
	 * @return array|null Opaque owner token, or null when another job owns it.
	 */
	public static function acquire_global_job_lock( string $operation ) : ?array {
		if ( is_array( self::$global_job_lock ) ) {
			self::$global_job_lock_depth++;
			return self::$global_job_lock;
		}

		$lock = [
			'token'     => bin2hex( random_bytes( 16 ) ),
			'time'      => time(),
			'operation' => preg_replace( '/[^a-z_]/', '', strtolower( $operation ) ),
		];
		if ( ! function_exists( 'add_option' ) ) {
			if ( ! defined( 'CODELA_IDENTITY_TESTING' ) ) {
				return null;
			}
			self::$global_job_lock       = $lock;
			self::$global_job_lock_depth = 1;
			return $lock;
		}

		$acquired = add_option( self::GLOBAL_JOB_LOCK_OPTION, $lock, '', 'no' );
		if ( ! $acquired ) {
			$existing = get_option( self::GLOBAL_JOB_LOCK_OPTION, null );
			if ( is_array( $existing )
				&& (int) ( $existing['time'] ?? 0 ) > 0
				&& (int) $existing['time'] < time() - self::GLOBAL_JOB_LOCK_TTL ) {
				$acquired = self::delete_option_if_unchanged( self::GLOBAL_JOB_LOCK_OPTION, $existing )
					&& add_option( self::GLOBAL_JOB_LOCK_OPTION, $lock, '', 'no' );
			}
		}
		if ( ! $acquired ) {
			return null;
		}

		self::$global_job_lock       = $lock;
		self::$global_job_lock_depth = 1;
		return $lock;
	}

	/** Release a global identity maintenance lease owned by this request. */
	public static function release_global_job_lock( array $lock ) : void {
		if ( ! is_array( self::$global_job_lock ) || self::$global_job_lock !== $lock ) {
			return;
		}
		self::$global_job_lock_depth = max( 0, self::$global_job_lock_depth - 1 );
		if ( self::$global_job_lock_depth > 0 ) {
			return;
		}
		if ( function_exists( 'get_option' ) ) {
			self::delete_option_if_unchanged( self::GLOBAL_JOB_LOCK_OPTION, $lock );
		}
		self::$global_job_lock = null;
	}

	/** Acquire an atomic option-backed mutex; stale takeover uses a value CAS. */
	private static function acquire_order_lock( int $order_id, string $operation ) : ?array {
		if ( ! function_exists( 'add_option' ) ) {
			return defined( 'CODELA_IDENTITY_TESTING' ) ? [ 'token' => bin2hex( random_bytes( 16 ) ), 'time' => time(), 'operation' => $operation ] : null;
		}
		$name = self::lock_name( $order_id );
		$lock = [
			'token'     => bin2hex( random_bytes( 16 ) ),
			'time'      => time(),
			'operation' => preg_replace( '/[^a-z_]/', '', strtolower( $operation ) ),
		];
		if ( add_option( $name, $lock, '', 'no' ) ) {
			return $lock;
		}
		$existing = get_option( $name, null );
		if ( is_array( $existing ) && (int) ( $existing['time'] ?? 0 ) > 0 && (int) $existing['time'] < time() - self::LOCK_TTL ) {
			if ( self::delete_option_if_unchanged( $name, $existing ) && add_option( $name, $lock, '', 'no' ) ) {
				return $lock;
			}
		}
		return null;
	}

	private static function release_order_lock( int $order_id, array $lock ) : void {
		if ( function_exists( 'get_option' ) ) {
			self::delete_option_if_unchanged( self::lock_name( $order_id ), $lock );
		}
	}

	private static function lock_name( int $order_id ) : string {
		return 'codela_identity_order_lock_' . max( 0, $order_id );
	}

	/** Conditional delete prevents an expired owner from deleting a new lock. */
	private static function delete_option_if_unchanged( string $name, array $expected ) : bool {
		global $wpdb;
		if ( isset( $wpdb, $wpdb->options ) && method_exists( $wpdb, 'prepare' ) && method_exists( $wpdb, 'query' ) && function_exists( 'maybe_serialize' ) ) {
			$sql = $wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
				$name,
				maybe_serialize( $expected )
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared -- Prepared value-CAS delete; delete_option() could release a different owner's lock. The option cache is invalidated below.
			$deleted = is_string( $sql ) && '' !== $sql && 1 === (int) $wpdb->query( $sql );
			if ( $deleted && function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $name, 'options' );
			}
			return $deleted;
		}
		$current = get_option( $name, null );
		if ( $current !== $expected || ! function_exists( 'delete_option' ) ) {
			return false;
		}
		return (bool) delete_option( $name );
	}

	/**
	 * Count non-secret key references in one cursor page. Parseable envelopes are
	 * counted even when the surrounding snapshot is invalid, so an old key is not
	 * declared removable merely because one record is damaged.
	 */
	public static function key_reference_batch( int $after_id, int $batch ) : array {
		$job_lock = self::acquire_global_job_lock( 'key_scan' );
		if ( null === $job_lock ) {
			return [
				'orders_scanned' => 0, 'unreadable_orders' => 0, 'snapshots' => 0,
				'references' => 0, 'by_key' => [], 'orders_by_key' => [],
				'invalid_snapshots' => 0, 'invalid_envelopes' => 0,
				'last_id' => $after_id, 'scan_ok' => false,
				'error' => 'identity_job_locked', 'done' => false,
				'safe_to_retire' => false,
			];
		}
		try {
		$limit      = max( 1, $batch );
		$scan_error = null;
		$ids        = self::order_ids_after( $after_id, $limit, $scan_error );
		$report = [
			'orders_scanned'   => 0,
			'unreadable_orders'=> 0,
			'snapshots'        => 0,
			'references'       => 0,
			'by_key'           => [],
			'orders_by_key'    => [],
			'invalid_snapshots'=> 0,
			'invalid_envelopes'=> 0,
			'last_id'          => $after_id,
			'scan_ok'          => null === $scan_error,
			'error'            => $scan_error,
			'done'             => null === $scan_error && count( $ids ) < $limit,
			'safe_to_retire'   => false,
		];
		if ( null !== $scan_error ) {
			return $report;
		}
		foreach ( $ids as $id ) {
			$report['orders_scanned']++;
			$report['last_id'] = (int) $id;
			try {
				$order = wc_get_order( (int) $id );
			} catch ( \Throwable $e ) {
				$order = false;
			}
			if ( ! $order ) {
				$report['unreadable_orders']++;
				continue;
			}
			$raw = (string) $order->get_meta( self::SNAPSHOT_META, true );
			if ( '' === $raw ) {
				continue;
			}
			$report['snapshots']++;
			$decoded = json_decode( $raw, true );
			$strict  = self::decode_snapshot( $raw, (int) $id );
			if ( is_wp_error( $strict ) ) {
				$report['invalid_snapshots']++;
			}
			if ( ! is_array( $decoded ) || ! isset( $decoded['fields'] ) || ! is_array( $decoded['fields'] ) ) {
				continue;
			}
			$seen_keys = [];
			foreach ( $decoded['fields'] as $entry ) {
				if ( ! is_array( $entry ) || ! isset( $entry['env'] ) || ! is_string( $entry['env'] ) ) {
					$report['invalid_envelopes']++;
					continue;
				}
				$env = IdentityEnvelope::parse( $entry['env'] );
				if ( is_wp_error( $env ) ) {
					$report['invalid_envelopes']++;
					continue;
				}
				$key_id = $env->key_id();
				$report['references']++;
				$report['by_key'][ $key_id ] = (int) ( $report['by_key'][ $key_id ] ?? 0 ) + 1;
				$seen_keys[ $key_id ] = true;
			}
			foreach ( array_keys( $seen_keys ) as $key_id ) {
				$report['orders_by_key'][ $key_id ] = (int) ( $report['orders_by_key'][ $key_id ] ?? 0 ) + 1;
			}
		}
		ksort( $report['by_key'], SORT_STRING );
		ksort( $report['orders_by_key'], SORT_STRING );
		// A batch is globally retirement-safe only when it is the complete scan,
		// contains no invalid records, and contains no key references at all.
		// Callers aggregating multiple pages compute their own final gate.
		$report['safe_to_retire'] = 0 === $after_id
			&& ! empty( $report['scan_ok'] )
			&& ! empty( $report['done'] )
			&& 0 === (int) $report['unreadable_orders']
			&& 0 === (int) $report['invalid_snapshots']
			&& 0 === (int) $report['invalid_envelopes']
			&& 0 === (int) $report['references'];
		return $report;
		} finally {
			self::release_global_job_lock( $job_lock );
		}
	}

	/**
	 * Capture policy for a MIGRATED (historical) record: the original capture
	 * region/type are unknown, so never guess from the live region — mark
	 * legacy_untyped and do not normalize (design rule #7).
	 */
	private static function migration_policy() : array {
		return [
			'region'                     => 'GLOBAL',
			'issuing_country'            => 'unknown',
			'identifier_type'            => 'legacy_untyped',
			'capture_purpose'            => 'migration',
			'retention_class'            => 'default',
			'validation_profile_version' => 'none',
			'source'                     => 'migration',
		];
	}

	/** HPOS/CPT-aware ascending order-id page after a cursor. */
	private static function order_ids_after( int $after_id, int $limit, ?string &$scan_error = null ) : array {
		global $wpdb;
		$scan_error = null;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' )
			|| ! method_exists( $wpdb, 'get_col' ) || empty( $wpdb->posts ) ) {
			$scan_error = 'order_storage_unavailable';
			return [];
		}
		$hpos = class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		try {
			if ( property_exists( $wpdb, 'last_error' ) ) {
				$wpdb->last_error = '';
			}
			if ( $hpos ) {
				$table = $wpdb->prefix . 'wc_orders';
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is a constant-derived prefix.
				$sql = $wpdb->prepare( "SELECT id FROM {$table} WHERE id > %d AND type = 'shop_order' ORDER BY id ASC LIMIT %d", $after_id, $limit );
			} else {
				$sql = $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_type = 'shop_order' ORDER BY ID ASC LIMIT %d", $after_id, $limit );
			}
			if ( ! is_string( $sql ) || '' === $sql ) {
				$scan_error = 'order_query_failed';
				return [];
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Both branches prepare values above and reject empty SQL; the cursor scan must see current HPOS/CPT rows before retiring keys.
			$rows = $wpdb->get_col( $sql );
		} catch ( \Throwable $e ) {
			$scan_error = 'order_query_failed';
			return [];
		}
		if ( ! is_array( $rows )
			|| ( property_exists( $wpdb, 'last_error' ) && '' !== trim( (string) $wpdb->last_error ) ) ) {
			$scan_error = 'order_query_failed';
			return [];
		}
		return array_map( 'intval', $rows );
	}

	/** Build the immutable IdentityContext fields for an order/field. */
	private static function context_data( int $order_id, string $field, string $scope, string $region, array $policy ) : array {
		$record_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : bin2hex( random_bytes( 16 ) );
		return [
			'immutable_site_uuid'        => function_exists( 'codela_identity_site_uuid' ) ? codela_identity_site_uuid() : 'unknown',
			'object_type'                => 'order',
			'object_id'                  => (string) $order_id,
			'canonical_field'            => $field,
			'record_id'                  => $record_id,
			'record_version'             => '1',
			'record_revision'            => '0',
			'scope'                      => $scope,
			'identifier_type'            => '' !== (string) ( $policy['identifier_type'] ?? '' ) ? (string) $policy['identifier_type'] : self::identifier_type( $region, $scope ),
			'issuing_country'            => (string) ( $policy['issuing_country'] ?? 'unknown' ) ?: 'unknown',
			'site_region_at_capture'     => in_array( $region, [ 'TR', 'EU', 'US', 'GLOBAL' ], true ) ? $region : 'GLOBAL',
			'validation_profile_version' => (string) ( $policy['validation_profile_version'] ?? 'none' ) ?: 'none',
			'capture_purpose'            => (string) ( $policy['capture_purpose'] ?? 'unspecified' ) ?: 'unspecified',
			'retention_class'            => (string) ( $policy['retention_class'] ?? 'default' ) ?: 'default',
			'source'                     => (string) ( $policy['source'] ?? 'checkout' ) ?: 'checkout',
			'captured_at'                => gmdate( 'c' ),
		];
	}

	private static function identifier_type( string $region, string $scope ) : string {
		$map = [
			'TR'     => [ 'individual' => 'tckn',            'business' => 'vkn' ],
			'EU'     => [ 'individual' => 'national_id',     'business' => 'vat' ],
			'US'     => [ 'individual' => 'ssn_like',        'business' => 'ein' ],
			'GLOBAL' => [ 'individual' => 'personal_tax_id', 'business' => 'company_tax_id' ],
		];
		$region = isset( $map[ $region ] ) ? $region : 'GLOBAL';
		return $map[ $region ][ $scope ] ?? 'legacy_untyped';
	}
}
