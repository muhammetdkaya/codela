<?php
/**
 * IdentityProfileStore — encrypted, user-scoped identity profiles.
 *
 * The store owns one canonical user-meta document (`codela_identity_profiles_v1`).
 * Identity values are always AEAD envelopes produced by IdentityVault; no
 * legacy user-meta key is ever read as a fallback. Each opaque profile id is
 * unique within a user and each (scope, identifier_type, issuing_country)
 * tuple may occur at most once.
 *
 * Callers are responsible for authorization. In particular, resolve() must
 * only be called after a server-side capability/ownership check and its return
 * value must never be persisted, logged, or sent to a browser.
 *
 * @package Codela\Identity
 */

namespace Codela\Identity;

defined( 'ABSPATH' ) || defined( 'CODELA_IDENTITY_TESTING' ) || exit;

final class IdentityProfileStore {

	public const META_KEY     = 'codela_identity_profiles_v1';
	public const VERSION      = 1;
	public const MAX_PROFILES = 32;

	private const PROFILE_ID_REGEX = '/\Acip_[a-f0-9]{32}\z/';
	private const RECORD_ID_REGEX  = '/\Acir_[a-f0-9]{32}\z/';
	private const PURPOSE_REGEX    = '/\A[a-z0-9][a-z0-9_.:-]{0,63}\z/';
	private const POLICY_KEY_REGEX = '/\A[a-z0-9][a-z0-9_.:-]{0,63}\z/';
	private const COUNTRY_REGEX    = '/\A(?:[A-Z]{2}|unknown)\z/';
	private const TIMESTAMP_REGEX  = '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/';

	private const IDENTIFIER_SCOPES = [
		'tckn'           => [ 'individual' ],
		'vkn'            => [ 'business' ],
		'national_id'    => [ 'individual' ],
		'vat'            => [ 'business' ],
		'ssn_like'       => [ 'individual' ],
		'ein'            => [ 'business' ],
		'personal_tax_id'=> [ 'individual' ],
		'company_tax_id' => [ 'business' ],
		'legacy_untyped' => [ 'individual', 'business' ],
	];

	private const REGIONS = [ 'TR', 'EU', 'US', 'GLOBAL' ];
	private const SOURCES = [ 'checkout', 'profile', 'address', 'migration' ];

	/** @var IdentityVault */
	private $vault;

	public function __construct( IdentityVault $vault ) {
		$this->vault = $vault;
	}

	/** True only when new encrypted profile writes may proceed. */
	public function is_write_ready() : bool {
		return function_exists( 'codela_identity_production_writes_ready' )
			&& codela_identity_production_writes_ready();
	}

	/**
	 * Create an encrypted profile.
	 *
	 * Required policy keys: scope, identifier_type, issuing_country,
	 * capture_purpose and retention_class. Optional: region (GLOBAL),
	 * validation_profile_version (none), source (profile).
	 *
	 * @return array|\WP_Error Safe descriptor; never contains env/plaintext.
	 */
	public function create( int $user_id, string $value, array $policy ) {
		$error = $this->validate_user_and_value( $user_id, $value );
		if ( is_wp_error( $error ) ) {
			return $error;
		}
		$error = $this->assert_write_ready();
		if ( is_wp_error( $error ) ) {
			return $error;
		}

		$normalized = $this->normalize_policy( $policy );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$state = $this->load_document( $user_id );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		if ( count( $state['doc']['profiles'] ) >= self::MAX_PROFILES ) {
			return new \WP_Error( 'identity_profile_limit', 'The encrypted identity profile limit has been reached.' );
		}
		if ( $this->tuple_exists( $state['doc'], $normalized['scope'], $normalized['identifier_type'], $normalized['issuing_country'] ) ) {
			return new \WP_Error( 'identity_profile_scope_conflict', 'An identity profile already exists for this scope, identifier type, and issuing country.' );
		}

		$profile_id = $this->fresh_id( 'profile', $state['doc'] );
		if ( is_wp_error( $profile_id ) ) {
			return $profile_id;
		}
		$record_id = $this->fresh_id( 'record', $state['doc'] );
		if ( is_wp_error( $record_id ) ) {
			return $record_id;
		}
		$entry = $this->seal_entry( $user_id, $profile_id, $record_id, 0, $value, $normalized );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}

		$next                                  = $state['doc'];
		$next['document_revision']              = (int) $next['document_revision'] + 1;
		$next['profiles'][ (string) $profile_id ] = $entry;
		$written = $this->persist_document( $user_id, $state, $next );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		$this->audit_change( 'profile_create', $user_id, $entry );
		return $this->descriptor( $entry );
	}

	/** @return array|\WP_Error Safe descriptor for one opaque profile id. */
	public function get( int $user_id, string $profile_id ) {
		$entry = $this->load_entry( $user_id, $profile_id );
		return is_wp_error( $entry ) ? $entry : $this->descriptor( $entry );
	}

	/** @return array|\WP_Error Safe descriptors, sorted by opaque profile id. */
	public function all( int $user_id ) {
		$state = $this->load_document( $user_id );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		$out = [];
		foreach ( $state['doc']['profiles'] as $entry ) {
			$out[] = $this->descriptor( $entry );
		}
		return $out;
	}

	/**
	 * Find a profile by its unique scope tuple.
	 *
	 * @return array|null|\WP_Error Safe descriptor, null when absent.
	 */
	public function find( int $user_id, string $scope, string $identifier_type, string $issuing_country ) {
		$issuing_country = 'unknown' === strtolower( $issuing_country ) ? 'unknown' : strtoupper( $issuing_country );
		$tuple = $this->normalize_tuple( $scope, $identifier_type, $issuing_country, 'unknown' === $issuing_country ? 'migration' : 'profile' );
		if ( is_wp_error( $tuple ) ) {
			return $tuple;
		}
		$state = $this->load_document( $user_id );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		foreach ( $state['doc']['profiles'] as $entry ) {
			if ( $this->tuple_key( $entry['scope'], $entry['identifier_type'], $entry['issuing_country'] ) === $this->tuple_key( $tuple['scope'], $tuple['identifier_type'], $tuple['issuing_country'] ) ) {
				return $this->descriptor( $entry );
			}
		}
		return null;
	}

	/**
	 * Replace a profile value using optimistic profile revision matching.
	 * The scope/type/country tuple and record_id are immutable; changing them
	 * requires delete + create so existing address references cannot be silently
	 * reinterpreted.
	 *
	 * @return array|\WP_Error Safe updated descriptor.
	 */
	public function update( int $user_id, string $profile_id, int $expected_revision, string $value, array $policy = [] ) {
		if ( ! preg_match( self::PROFILE_ID_REGEX, $profile_id ) ) {
			return new \WP_Error( 'identity_profile_id_invalid', 'Identity profile id is invalid.' );
		}
		$error = $this->validate_user_and_value( $user_id, $value );
		if ( is_wp_error( $error ) ) {
			return $error;
		}
		$error = $this->assert_write_ready();
		if ( is_wp_error( $error ) ) {
			return $error;
		}
		$state = $this->load_document( $user_id );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		if ( ! isset( $state['doc']['profiles'][ $profile_id ] ) ) {
			return new \WP_Error( 'identity_profile_not_found', 'Identity profile not found.' );
		}
		$current = $state['doc']['profiles'][ $profile_id ];
		if ( $expected_revision < 0 || (int) $current['revision'] !== $expected_revision ) {
			return new \WP_Error( 'identity_profile_revision_conflict', 'Identity profile revision changed; reload before updating.' );
		}

		$normalized = $this->normalize_policy( $policy, $current['ctx'] );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		if ( $this->tuple_key( $current['scope'], $current['identifier_type'], $current['issuing_country'] ) !== $this->tuple_key( $normalized['scope'], $normalized['identifier_type'], $normalized['issuing_country'] ) ) {
			return new \WP_Error( 'identity_profile_scope_immutable', 'Profile scope, identifier type, and issuing country are immutable.' );
		}

		$entry = $this->seal_entry(
			$user_id,
			$profile_id,
			(string) $current['record_id'],
			$expected_revision + 1,
			$value,
			$normalized
		);
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}

		$next                                     = $state['doc'];
		$next['document_revision']                 = (int) $next['document_revision'] + 1;
		$next['profiles'][ $profile_id ]            = $entry;
		$written = $this->persist_document( $user_id, $state, $next );
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		$this->audit_change( 'profile_update', $user_id, $entry );
		return $this->descriptor( $entry );
	}

	/**
	 * Delete a profile using optimistic revision matching.
	 *
	 * Delete is deliberately not gated by the encrypted-write feature flag so a
	 * lawful erasure can still be performed while new writes are paused.
	 *
	 * @return true|\WP_Error
	 */
	public function delete( int $user_id, string $profile_id, int $expected_revision ) {
		if ( ! preg_match( self::PROFILE_ID_REGEX, $profile_id ) ) {
			return new \WP_Error( 'identity_profile_id_invalid', 'Identity profile id is invalid.' );
		}
		$state = $this->load_document( $user_id );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		if ( ! isset( $state['doc']['profiles'][ $profile_id ] ) ) {
			return new \WP_Error( 'identity_profile_not_found', 'Identity profile not found.' );
		}
		$current = $state['doc']['profiles'][ $profile_id ];
		if ( $expected_revision < 0 || (int) $current['revision'] !== $expected_revision ) {
			return new \WP_Error( 'identity_profile_revision_conflict', 'Identity profile revision changed; reload before deleting.' );
		}

		$next = $state['doc'];
		unset( $next['profiles'][ $profile_id ] );
		$next['document_revision'] = (int) $next['document_revision'] + 1;

		if ( empty( $next['profiles'] ) ) {
			if ( ! function_exists( 'delete_user_meta' ) ) {
				return new \WP_Error( 'identity_profile_storage_unavailable', 'User meta storage is unavailable.' );
			}
			$deleted = delete_user_meta( $user_id, self::META_KEY, $state['raw'] );
			if ( ! $deleted ) {
				return new \WP_Error( 'identity_profile_write_conflict', 'Identity profile document changed concurrently.' );
			}
		} else {
			$written = $this->persist_document( $user_id, $state, $next );
			if ( is_wp_error( $written ) ) {
				return $written;
			}
		}

		$this->audit_change( 'profile_delete', $user_id, $current );
		return true;
	}

	/**
	 * Resolve an opaque profile id to a short-lived SensitiveValue.
	 * No authorization is performed here; callers must authorize first.
	 *
	 * @return SensitiveValue|\WP_Error
	 */
	public function resolve( int $user_id, string $profile_id, string $purpose ) {
		if ( ! preg_match( self::PURPOSE_REGEX, $purpose ) ) {
			return new \WP_Error( 'identity_profile_purpose_invalid', 'A short machine-readable access purpose is required.' );
		}
		$entry = $this->load_entry( $user_id, $profile_id );
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}
		$context = $this->context_for_entry( $user_id, $entry );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		// A malformed/tampered envelope is returned as a hard error. There is no
		// lookup of codela_personal_id, codela_tckn, or any other legacy alias.
		return $this->vault->open( (string) $entry['env'], $context, $purpose );
	}

	/** @return string|\WP_Error Masked display value; never the plaintext. */
	public function mask( int $user_id, string $profile_id, string $purpose = 'profile_mask' ) {
		$value = $this->resolve( $user_id, $profile_id, $purpose );
		if ( is_wp_error( $value ) ) {
			return $value;
		}
		return $this->vault->mask( $value );
	}

	/** @return true|\WP_Error */
	private function validate_user_and_value( int $user_id, string $value ) {
		if ( $user_id <= 0 ) {
			return new \WP_Error( 'identity_profile_user_invalid', 'A valid user id is required.' );
		}
		if ( '' === $value || '' === trim( $value ) ) {
			return new \WP_Error( 'identity_profile_value_empty', 'An identity value is required; use delete() to remove a profile.' );
		}
		return true;
	}

	/** @return true|\WP_Error */
	private function assert_write_ready() {
		if ( ! $this->is_write_ready() ) {
			return new \WP_Error( 'identity_profile_store_disabled', 'Encrypted identity profile writes are not ready.' );
		}
		return true;
	}

	/** @return array|\WP_Error */
	private function normalize_policy( array $policy, array $existing_context = [] ) {
		$scope = array_key_exists( 'scope', $policy ) ? (string) $policy['scope'] : (string) ( $existing_context['scope'] ?? '' );
		$type  = array_key_exists( 'identifier_type', $policy ) ? (string) $policy['identifier_type'] : (string) ( $existing_context['identifier_type'] ?? '' );
		$country = array_key_exists( 'issuing_country', $policy )
			? (string) $policy['issuing_country']
			: (string) ( $existing_context['issuing_country'] ?? '' );
		$country = 'unknown' === strtolower( $country ) ? 'unknown' : strtoupper( $country );
		$source = array_key_exists( 'source', $policy ) ? (string) $policy['source'] : (string) ( $existing_context['source'] ?? 'profile' );

		$tuple = $this->normalize_tuple( $scope, $type, $country, $source );
		if ( is_wp_error( $tuple ) ) {
			return $tuple;
		}
		$region = array_key_exists( 'region', $policy )
			? strtoupper( (string) $policy['region'] )
			: (string) ( $existing_context['site_region_at_capture'] ?? 'GLOBAL' );
		if ( ! in_array( $region, self::REGIONS, true ) ) {
			return new \WP_Error( 'identity_profile_region_invalid', 'Invalid site region at capture.' );
		}
		if ( ! in_array( $source, self::SOURCES, true ) ) {
			return new \WP_Error( 'identity_profile_source_invalid', 'Invalid identity profile source.' );
		}

		$capture_purpose = array_key_exists( 'capture_purpose', $policy )
			? (string) $policy['capture_purpose']
			: (string) ( $existing_context['capture_purpose'] ?? '' );
		$retention_class = array_key_exists( 'retention_class', $policy )
			? (string) $policy['retention_class']
			: (string) ( $existing_context['retention_class'] ?? '' );
		$validation_version = array_key_exists( 'validation_profile_version', $policy )
			? (string) $policy['validation_profile_version']
			: (string) ( $existing_context['validation_profile_version'] ?? 'none' );

		if ( ! preg_match( self::POLICY_KEY_REGEX, $capture_purpose ) ) {
			return new \WP_Error( 'identity_profile_capture_purpose_required', 'A machine-readable personal ID collection purpose is required.' );
		}
		if ( ! preg_match( self::POLICY_KEY_REGEX, $retention_class ) ) {
			return new \WP_Error( 'identity_profile_retention_required', 'A machine-readable retention class is required.' );
		}
		if ( ! preg_match( self::POLICY_KEY_REGEX, $validation_version ) ) {
			return new \WP_Error( 'identity_profile_validation_version_invalid', 'Invalid validation profile version.' );
		}

		return [
			'scope'                      => $tuple['scope'],
			'identifier_type'             => $tuple['identifier_type'],
			'issuing_country'             => $tuple['issuing_country'],
			'region'                      => $region,
			'capture_purpose'             => $capture_purpose,
			'retention_class'             => $retention_class,
			'validation_profile_version'  => $validation_version,
			'source'                      => $source,
		];
	}

	/** @return array|\WP_Error */
	private function normalize_tuple( string $scope, string $identifier_type, string $issuing_country, string $source ) {
		if ( ! isset( self::IDENTIFIER_SCOPES[ $identifier_type ] ) || ! in_array( $scope, self::IDENTIFIER_SCOPES[ $identifier_type ], true ) ) {
			return new \WP_Error( 'identity_profile_scope_invalid', 'Identifier type is not valid for the selected identity scope.' );
		}
		if ( ! preg_match( self::COUNTRY_REGEX, $issuing_country ) ) {
			return new \WP_Error( 'identity_profile_country_invalid', 'Issuing country must be an ISO alpha-2 country code.' );
		}
		if ( 'unknown' === $issuing_country && 'migration' !== $source ) {
			return new \WP_Error( 'identity_profile_country_required', 'Issuing country is required for a new identity profile.' );
		}
		return [
			'scope'          => $scope,
			'identifier_type'=> $identifier_type,
			'issuing_country'=> $issuing_country,
		];
	}

	/** @return array|\WP_Error */
	private function seal_entry( int $user_id, string $profile_id, string $record_id, int $revision, string $value, array $policy ) {
		try {
			$context_data = [
				'immutable_site_uuid'        => function_exists( 'codela_identity_site_uuid' ) ? codela_identity_site_uuid() : 'unknown',
				'object_type'                => 'user_identity_profile',
				'object_id'                  => (string) $user_id,
				'canonical_field'            => 'identity_profile_value_' . $profile_id,
				'record_id'                  => $record_id,
				'record_version'             => '1',
				'record_revision'            => (string) $revision,
				'scope'                      => $policy['scope'],
				'identifier_type'            => $policy['identifier_type'],
				'issuing_country'            => $policy['issuing_country'],
				'site_region_at_capture'     => $policy['region'],
				'validation_profile_version' => $policy['validation_profile_version'],
				'capture_purpose'            => $policy['capture_purpose'],
				'retention_class'            => $policy['retention_class'],
				'source'                     => $policy['source'],
				'captured_at'                => gmdate( 'Y-m-d\TH:i:s\Z' ),
			];
			$context = new IdentityContext( $context_data );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'identity_profile_context_invalid', 'Identity profile context is invalid.' );
		}
		$sealed = $this->vault->seal( $value, $context );
		if ( is_wp_error( $sealed ) ) {
			return $sealed;
		}
		return [
			'profile_id'      => $profile_id,
			'record_id'       => $record_id,
			'revision'        => $revision,
			'scope'           => $policy['scope'],
			'identifier_type' => $policy['identifier_type'],
			'issuing_country' => $policy['issuing_country'],
			'ctx'             => $context->to_array(),
			'env'             => $sealed->to_string(),
		];
	}

	/** @return array|\WP_Error */
	private function load_document( int $user_id ) {
		if ( $user_id <= 0 ) {
			return new \WP_Error( 'identity_profile_user_invalid', 'A valid user id is required.' );
		}
		if ( ! function_exists( 'get_user_meta' ) ) {
			return new \WP_Error( 'identity_profile_storage_unavailable', 'User meta storage is unavailable.' );
		}
		$rows = get_user_meta( $user_id, self::META_KEY, false );
		if ( ! is_array( $rows ) ) {
			return new \WP_Error( 'identity_profile_document_invalid', 'Identity profile document could not be read safely.' );
		}
		if ( count( $rows ) > 1 ) {
			return new \WP_Error( 'identity_profile_meta_conflict', 'Multiple canonical identity profile documents exist for this user.' );
		}
		if ( [] === $rows ) {
			return [
				'exists' => false,
				'raw'    => null,
				'doc'    => [ 'v' => self::VERSION, 'document_revision' => 0, 'profiles' => [] ],
			];
		}
		$raw = reset( $rows );
		if ( ! is_array( $raw ) ) {
			return new \WP_Error( 'identity_profile_document_invalid', 'Canonical identity profile metadata is malformed.' );
		}
		$valid = $this->validate_document( $user_id, $raw );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		return [ 'exists' => true, 'raw' => $raw, 'doc' => $raw ];
	}

	/** @return true|\WP_Error */
	private function validate_document( int $user_id, array $doc ) {
		if ( ! $this->has_exact_keys( $doc, [ 'v', 'document_revision', 'profiles' ] )
			|| self::VERSION !== $doc['v']
			|| ! is_int( $doc['document_revision'] )
			|| $doc['document_revision'] < 0
			|| ! is_array( $doc['profiles'] )
			|| count( $doc['profiles'] ) > self::MAX_PROFILES ) {
			return new \WP_Error( 'identity_profile_document_invalid', 'Canonical identity profile document has an invalid shape or version.' );
		}

		$tuples  = [];
		$records = [];
		foreach ( $doc['profiles'] as $key => $entry ) {
			if ( ! is_string( $key ) || ! is_array( $entry ) ) {
				return new \WP_Error( 'identity_profile_document_invalid', 'Canonical identity profile entry is malformed.' );
			}
			$valid = $this->validate_entry( $user_id, $key, $entry );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			$tuple = $this->tuple_key( $entry['scope'], $entry['identifier_type'], $entry['issuing_country'] );
			if ( isset( $tuples[ $tuple ] ) ) {
				return new \WP_Error( 'identity_profile_scope_conflict', 'Canonical identity profiles contain a duplicate scope tuple.' );
			}
			if ( isset( $records[ $entry['record_id'] ] ) ) {
				return new \WP_Error( 'identity_profile_record_conflict', 'Canonical identity profiles contain a duplicate record id.' );
			}
			$tuples[ $tuple ]             = true;
			$records[ $entry['record_id'] ] = true;
		}
		return true;
	}

	/** @return true|\WP_Error */
	private function validate_entry( int $user_id, string $key, array $entry ) {
		$expected_keys = [ 'profile_id', 'record_id', 'revision', 'scope', 'identifier_type', 'issuing_country', 'ctx', 'env' ];
		if ( ! $this->has_exact_keys( $entry, $expected_keys )
			|| ! is_string( $entry['profile_id'] )
			|| $key !== $entry['profile_id']
			|| ! preg_match( self::PROFILE_ID_REGEX, $entry['profile_id'] )
			|| ! is_string( $entry['record_id'] )
			|| ! preg_match( self::RECORD_ID_REGEX, $entry['record_id'] )
			|| ! is_int( $entry['revision'] )
			|| $entry['revision'] < 0
			|| ! is_array( $entry['ctx'] )
			|| ! is_string( $entry['env'] ) ) {
			return new \WP_Error( 'identity_profile_entry_invalid', 'Canonical identity profile entry is malformed.' );
		}
		$tuple = $this->normalize_tuple( (string) $entry['scope'], (string) $entry['identifier_type'], (string) $entry['issuing_country'], (string) ( $entry['ctx']['source'] ?? '' ) );
		if ( is_wp_error( $tuple ) ) {
			return $tuple;
		}
		$context = $this->context_for_entry( $user_id, $entry );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		$parsed = IdentityEnvelope::parse( $entry['env'] );
		if ( is_wp_error( $parsed ) ) {
			return new \WP_Error( 'identity_profile_envelope_invalid', 'Canonical identity profile envelope is malformed.' );
		}
		return true;
	}

	/** @return IdentityContext|\WP_Error */
	private function context_for_entry( int $user_id, array $entry ) {
		try {
			$context = new IdentityContext( (array) $entry['ctx'] );
		} catch ( \InvalidArgumentException $e ) {
			return new \WP_Error( 'identity_profile_context_invalid', 'Canonical identity profile context is malformed.' );
		}
		$expected = [
			'immutable_site_uuid' => function_exists( 'codela_identity_site_uuid' ) ? codela_identity_site_uuid() : 'unknown',
			'object_type'         => 'user_identity_profile',
			'object_id'           => (string) $user_id,
			'canonical_field'     => 'identity_profile_value_' . (string) $entry['profile_id'],
			'record_id'           => (string) $entry['record_id'],
			'record_version'      => '1',
			'record_revision'     => (string) $entry['revision'],
			'scope'               => (string) $entry['scope'],
			'identifier_type'     => (string) $entry['identifier_type'],
			'issuing_country'     => (string) $entry['issuing_country'],
		];
		foreach ( $expected as $field => $value ) {
			if ( ! hash_equals( $value, $context->get( $field ) ) ) {
				return new \WP_Error( 'identity_profile_context_mismatch', 'Canonical identity profile context does not match its storage scope.' );
			}
		}
		if ( ! preg_match( self::TIMESTAMP_REGEX, $context->get( 'captured_at' ) )
			|| ! preg_match( self::POLICY_KEY_REGEX, $context->get( 'capture_purpose' ) )
			|| ! preg_match( self::POLICY_KEY_REGEX, $context->get( 'retention_class' ) )
			|| ! preg_match( self::POLICY_KEY_REGEX, $context->get( 'validation_profile_version' ) ) ) {
			return new \WP_Error( 'identity_profile_provenance_invalid', 'Canonical identity profile provenance is malformed.' );
		}
		return $context;
	}

	/** @return array|\WP_Error */
	private function load_entry( int $user_id, string $profile_id ) {
		if ( ! preg_match( self::PROFILE_ID_REGEX, $profile_id ) ) {
			return new \WP_Error( 'identity_profile_id_invalid', 'Identity profile id is invalid.' );
		}
		$state = $this->load_document( $user_id );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		if ( ! isset( $state['doc']['profiles'][ $profile_id ] ) ) {
			return new \WP_Error( 'identity_profile_not_found', 'Identity profile not found.' );
		}
		return $state['doc']['profiles'][ $profile_id ];
	}

	/** @return true|\WP_Error */
	private function persist_document( int $user_id, array $state, array $next ) {
		$valid = $this->validate_document( $user_id, $next );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		if ( $state['exists'] ) {
			if ( ! function_exists( 'update_user_meta' ) ) {
				return new \WP_Error( 'identity_profile_storage_unavailable', 'User meta storage is unavailable.' );
			}
			$ok = update_user_meta( $user_id, self::META_KEY, $next, $state['raw'] );
		} else {
			if ( ! function_exists( 'add_user_meta' ) ) {
				return new \WP_Error( 'identity_profile_storage_unavailable', 'User meta storage is unavailable.' );
			}
			$ok = add_user_meta( $user_id, self::META_KEY, $next, true );
		}
		if ( ! $ok ) {
			return new \WP_Error( 'identity_profile_write_conflict', 'Identity profile document changed concurrently.' );
		}
		return true;
	}

	/** @return array safe, browser-appropriate metadata only. */
	private function descriptor( array $entry ) : array {
		$ctx = (array) $entry['ctx'];
		return [
			'identity_profile_id'         => $entry['profile_id'],
			'record_id'                   => $entry['record_id'],
			'revision'                    => $entry['revision'],
			'scope'                       => $entry['scope'],
			'identifier_type'             => $entry['identifier_type'],
			'issuing_country'             => $entry['issuing_country'],
			'site_region_at_capture'      => $ctx['site_region_at_capture'],
			'validation_profile_version'  => $ctx['validation_profile_version'],
			'capture_purpose'             => $ctx['capture_purpose'],
			'retention_class'             => $ctx['retention_class'],
			'source'                      => $ctx['source'],
			'captured_at'                 => $ctx['captured_at'],
			'has_value'                   => true,
		];
	}

	private function tuple_exists( array $doc, string $scope, string $type, string $country ) : bool {
		$needle = $this->tuple_key( $scope, $type, $country );
		foreach ( $doc['profiles'] as $entry ) {
			if ( $needle === $this->tuple_key( $entry['scope'], $entry['identifier_type'], $entry['issuing_country'] ) ) {
				return true;
			}
		}
		return false;
	}

	private function tuple_key( string $scope, string $type, string $country ) : string {
		return IdentityContext::canonical_encode( [ $scope, $type, $country ] );
	}

	private function has_exact_keys( array $value, array $expected ) : bool {
		$actual = array_keys( $value );
		sort( $actual, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $actual === $expected;
	}

	/** @return string|\WP_Error */
	private function fresh_id( string $kind, array $doc ) {
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			try {
				$id = ( 'profile' === $kind ? 'cip_' : 'cir_' ) . bin2hex( random_bytes( 16 ) );
			} catch ( \Exception $e ) {
				return new \WP_Error( 'identity_profile_random_failed', 'A secure opaque identity profile id could not be generated.' );
			}
			if ( 'profile' === $kind && ! isset( $doc['profiles'][ $id ] ) ) {
				return $id;
			}
			if ( 'record' === $kind ) {
				$found = false;
				foreach ( $doc['profiles'] as $entry ) {
					if ( $id === (string) $entry['record_id'] ) {
						$found = true;
						break;
					}
				}
				if ( ! $found ) {
					return $id;
				}
			}
		}
		return new \WP_Error( 'identity_profile_id_conflict', 'A unique identity profile id could not be generated.' );
	}

	private function audit_change( string $action, int $user_id, array $entry ) : void {
		if ( ! class_exists( IdentityAudit::class ) ) {
			return;
		}
		IdentityAudit::record( [
			'action'      => $action,
			'purpose'     => 'identity_profile_management',
			'object_type' => 'user',
			'object_id'   => (string) $user_id,
			'field'       => (string) $entry['profile_id'],
			'result'      => 'ok',
		] );
	}
}
