<?php
/**
 * IdentityVault bootstrap (P1).
 *
 * Loads the identity crypto core and exposes the runtime helpers used by order,
 * profile, reveal and operational paths. Encrypted writes remain fail-closed
 * until the complete production-readiness gate is met.
 *
 * @package Codela\Identity
 */

defined( 'ABSPATH' ) || defined( 'CODELA_IDENTITY_TESTING' ) || exit;

require_once __DIR__ . '/class-sensitive-value.php';
require_once __DIR__ . '/class-identity-context.php';
require_once __DIR__ . '/class-identity-envelope.php';
require_once __DIR__ . '/class-identity-key-provider.php';
require_once __DIR__ . '/class-identity-vault.php';
require_once __DIR__ . '/class-identity-profile-store.php';
require_once __DIR__ . '/class-order-identity-store.php';
require_once __DIR__ . '/class-identity-audit.php';
require_once __DIR__ . '/class-identity-ops.php';
require_once __DIR__ . '/class-identity-setup.php';

// Operational tooling is CLI-only; this is a no-op on web requests.
\Codela\Identity\IdentityOps::register_cli();

// Central metadata-only audit of every vault open (P1.5).
\Codela\Identity\IdentityAudit::register();

// Admin AJAX endpoints for the setup wizard (self-gated: capability + nonce).
\Codela\Identity\IdentitySetup::register();

if ( ! function_exists( 'codela_identity_site_uuid' ) ) {
	/**
	 * Stable, domain-independent per-install UUID used as immutable AAD context.
	 * Generated once and stored; a domain/region change must never alter it
	 * (design rule #6, #7). It is authenticated context, not a secret.
	 */
	function codela_identity_site_uuid() : string {
		$option_name = 'codela_identity_site_uuid';
		$uuid        = get_option( $option_name, '' );
		if ( is_string( $uuid ) && preg_match( '/\A[0-9a-f]{32}\z/', $uuid ) ) {
			return $uuid;
		}
		if ( '' !== $uuid && false !== $uuid && null !== $uuid ) {
			throw new \RuntimeException( 'Identity site binding is invalid.' );
		}

		$candidate = bin2hex( random_bytes( 16 ) );
		$persisted = '';
		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) && ! empty( $wpdb->options )
			&& method_exists( $wpdb, 'prepare' ) && method_exists( $wpdb, 'query' ) && method_exists( $wpdb, 'get_var' ) ) {
			// WordPress add_option() currently uses ON DUPLICATE KEY UPDATE, which
			// lets the loser of two simultaneous first requests overwrite the
			// winner. INSERT IGNORE preserves the one immutable value selected by
			// the database's unique option_name constraint.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cross-request first-write atomicity is unavailable through the Options API.
			$inserted = $wpdb->query( $wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)",
				$option_name,
				$candidate,
				'no'
			) );
			if ( false === $inserted || ! empty( $wpdb->last_error ) ) {
				throw new \RuntimeException( 'Identity site binding could not be persisted safely.' );
			}
			// Read the authoritative winner directly; this request may still have a
			// stale `notoptions` cache entry from its initial get_option() miss.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact readback is part of the atomic initialization contract.
			$raw = $wpdb->get_var( $wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$option_name
			) );
			$persisted = is_string( $raw )
				? ( function_exists( 'maybe_unserialize' ) ? maybe_unserialize( $raw ) : $raw )
				: '';

			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( $option_name, 'options' );
			}
			if ( function_exists( 'wp_cache_get' ) && function_exists( 'wp_cache_set' ) ) {
				$notoptions = wp_cache_get( 'notoptions', 'options' );
				if ( is_array( $notoptions ) && isset( $notoptions[ $option_name ] ) ) {
					unset( $notoptions[ $option_name ] );
					wp_cache_set( 'notoptions', $notoptions, 'options' );
				}
				if ( is_string( $persisted ) ) {
					wp_cache_set( $option_name, $persisted, 'options' );
				}
			}
		} elseif ( defined( 'CODELA_IDENTITY_TESTING' ) && true === CODELA_IDENTITY_TESTING && function_exists( 'add_option' ) ) {
			// Minimal standalone shims do not provide wpdb. This path is never used
			// by WordPress production requests.
			add_option( $option_name, $candidate, '', false );
			$persisted = get_option( $option_name, '' );
		}

		if ( is_string( $persisted ) && preg_match( '/\A[0-9a-f]{32}\z/', $persisted ) ) {
			return $persisted;
		}

		// Never seal against an ephemeral AAD value: a later request could not
		// reconstruct it and the encrypted identity would be permanently unreadable.
		throw new \RuntimeException( 'Identity site binding could not be persisted safely.' );
	}
}

if ( ! function_exists( 'codela_identity_encrypted_writes_enabled' ) ) {
	/**
	 * Operator intent switch for encrypted-new-write. Hard OFF by default. It may
	 * be enabled by the wp-config constant or the setup-wizard option, but neither
	 * can bypass the authoritative production-readiness gate below.
	 */
	function codela_identity_encrypted_writes_enabled() : bool {
		// Explicit wp-config OFF is a hard kill switch — it pauses an approved
		// rollout regardless of the admin flag.
		if ( defined( 'CODELA_IDENTITY_ENCRYPTED_WRITES' ) && false === CODELA_IDENTITY_ENCRYPTED_WRITES ) {
			return false;
		}
		// Two ways to turn encrypted-new-write ON:
		//   1) the wp-config constant (advanced / CI / pro path), or
		//   2) the admin setup-wizard DB flag `codela_identity_encrypted_writes`.
		// The DB flag NEVER exposes a key: the keyring still lives OUTSIDE the DB
		// (wp-config/env), and a flag set without a working keyring simply fails
		// the vault health gate downstream (OrderIdentityStore::is_enabled), so
		// the writer stays a no-op instead of writing unrecoverable data.
		$constant_on = defined( 'CODELA_IDENTITY_ENCRYPTED_WRITES' ) && true === CODELA_IDENTITY_ENCRYPTED_WRITES;
		$option_on   = function_exists( 'get_option' ) && 'yes' === get_option( 'codela_identity_encrypted_writes', 'no' );
		if ( ! $constant_on && ! $option_on ) {
			return false;
		}
		return ! function_exists( 'apply_filters' )
			|| (bool) apply_filters( 'codela_identity_encrypted_writes_enabled', true );
	}
}

if ( ! function_exists( 'codela_identity_production_writes_ready' ) ) {
	/**
	 * Authoritative gate for every new encrypted identity write.
	 *
	 * The enable constant/option is only an operator's intent. Production writes
	 * additionally require a healthy vault, a recent recovery drill, an external
	 * audit-integrity key, and healthy durable audit storage. Keeping this separate
	 * from codela_identity_encrypted_writes_enabled() avoids recursion while
	 * IdentityOps builds the health report.
	 */
	function codela_identity_production_writes_ready() : bool {
		if ( ! codela_identity_encrypted_writes_enabled() || ! class_exists( '\\Codela\\Identity\\IdentityOps' ) ) {
			return false;
		}
		try {
			$health = \Codela\Identity\IdentityOps::health_report();
			if ( empty( $health['production_ready'] ) ) {
				return false;
			}
			$site_uuid = codela_identity_site_uuid();
			return 1 === preg_match( '/\A[0-9a-f]{32}\z/', $site_uuid );
		} catch ( \Throwable $e ) {
			return false;
		}
	}
}

if ( ! function_exists( 'codela_identity_retention_seconds' ) ) {
	/**
	 * Retention period (seconds) for a given retention_class, i.e. how long an
	 * identity record is kept before it may be purged (imha). 0 means "no
	 * time-based expiry" (e.g. user-controlled profile copies, which are removed
	 * on the user's request / account deletion via the privacy eraser).
	 *
	 * Decision D6 (store owner, confirm with mali müşavir/KVKK):
	 *   tax_record_ttk_10y = 10 years (TTK m.82 commercial record retention),
	 *                        measured from the order/invoice date.
	 * Legal holds always override expiry.
	 */
	function codela_identity_retention_seconds( string $retention_class ) : int {
		$year    = defined( 'YEAR_IN_SECONDS' ) ? YEAR_IN_SECONDS : 31556952;
		$map     = [
			'tax_record_ttk_10y' => 10 * $year,
			'tax_record_vuk_5y'  => 5 * $year,
		];
		$seconds = $map[ $retention_class ] ?? 0;
		if ( function_exists( 'apply_filters' ) ) {
			$seconds = (int) apply_filters( 'codela_identity_retention_seconds', $seconds, $retention_class );
		}
		return max( 0, $seconds );
	}
}

if ( ! function_exists( 'codela_identity_legacy_reader_enabled' ) ) {
	/**
	 * Whether identity readers may fall back to LEGACY PLAINTEXT for sealed fields
	 * when no canonical snapshot is present. Default ON (safe dual-read). Turn OFF
	 * (P2.5) only after migration is complete and verified (legacy counter zero):
	 * readers then rely solely on the encrypted snapshot for personal_id /
	 * business_id, so a missing/corrupt snapshot fails closed instead of silently
	 * exposing legacy plaintext.
	 */
	function codela_identity_legacy_reader_enabled() : bool {
		$explicitly_disabled = defined( 'CODELA_IDENTITY_LEGACY_READER' ) && false === CODELA_IDENTITY_LEGACY_READER;
		if ( $explicitly_disabled ) {
			// Once disabled in wp-config, runtime code cannot silently re-open the
			// plaintext compatibility path.
			return false;
		}
		return ! function_exists( 'apply_filters' )
			|| (bool) apply_filters( 'codela_identity_legacy_reader_enabled', true );
	}
}

if ( ! function_exists( 'codela_identity_vault' ) ) {
	/**
	 * Build a vault backed by the environment keyring provider. The provider is
	 * fail-closed: if no keyring is configured, seal/open return WP_Error.
	 */
	function codela_identity_vault() : \Codela\Identity\IdentityVault {
		return new \Codela\Identity\IdentityVault(
			\Codela\Identity\LocalKeyringProvider::from_environment()
		);
	}
}

if ( ! function_exists( 'codela_identity_profile_store' ) ) {
	/**
	 * Build the encrypted user-profile store. The service performs no capability
	 * checks; web/AJAX callers must authorize before get/mask/resolve/mutation.
	 */
	function codela_identity_profile_store() : \Codela\Identity\IdentityProfileStore {
		return new \Codela\Identity\IdentityProfileStore( codela_identity_vault() );
	}
}
