<?php
/**
 * Theme-independent resolver for Codela storefront presentation settings.
 *
 * This file is loaded for every request because feature modules are loaded only
 * while active. Frontend code must still be able to resolve a safe theme
 * fallback when the Store Appearance module is disabled.
 *
 * @package CodelaCommerceToolkit
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( __NAMESPACE__ . '\\StoreAppearance', false ) ) {
	return;
}

final class StoreAppearance {

	public const MODULE_SLUG       = 'store-appearance';
	public const OPTION_KEY        = 'codela_store_appearance_settings';
	public const MIGRATION_OPTION  = 'codela_store_appearance_migration_version';
	public const MIGRATION_VERSION = 3;
	public const DEFAULT_ACCENT    = '#d6a676';

	/** @var array<string, mixed>|null */
	private static $settings_cache = null;

	/**
	 * Return normalized stored settings. Legacy values are read only when the
	 * new module option does not exist yet.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		if ( is_array( self::$settings_cache ) ) {
			return self::$settings_cache;
		}

		$raw = get_option( self::OPTION_KEY, null );
		if ( null !== $raw ) {
			$decoded = function_exists( 'codela_b64_unserialize' )
				? codela_b64_unserialize( $raw )
				: ( is_array( $raw ) ? $raw : [] );
			self::$settings_cache = self::normalize_settings( $decoded );

			return self::$settings_cache;
		}

		$legacy = get_option( 'codela_settings', [] );
		$legacy = is_array( $legacy ) ? $legacy : [];

		self::$settings_cache = self::normalize_settings(
			[
				'account_mode'         => $legacy['my_account_layout'] ?? 'theme',
				'product_mode'         => 'theme',
				'product_gallery_mode' => 'theme',
				'accent_color'         => $legacy['my_account_accent_color'] ?? self::DEFAULT_ACCENT,
			]
		);

		return self::$settings_cache;
	}

	/**
	 * Normalize settings without discarding unknown keys added by later schema
	 * versions.
	 *
	 * @param array<string, mixed> $settings Raw settings.
	 * @return array<string, mixed>
	 */
	public static function normalize_settings( array $settings ): array {
		$stored_schema       = absint( $settings['schema_version'] ?? self::MIGRATION_VERSION );
		$legacy_product_mode = self::normalize_mode( $settings['product_mode'] ?? 'theme' );
		$raw_gallery_mode    = sanitize_key( (string) ( $settings['product_gallery_mode'] ?? '' ) );
		$known_gallery_mode  = in_array( $raw_gallery_mode, [ 'theme', 'swipe', 'editorial' ], true );
		$future_gallery_mode = $stored_schema > self::MIGRATION_VERSION && '' !== $raw_gallery_mode && ! $known_gallery_mode;
		$gallery_mode        = array_key_exists( 'product_gallery_mode', $settings )
			? ( $future_gallery_mode ? $raw_gallery_mode : self::normalize_product_gallery_mode( $raw_gallery_mode ) )
			: ( 'codela' === $legacy_product_mode ? 'swipe' : 'theme' );

		$settings['schema_version']       = max( self::MIGRATION_VERSION, $stored_schema );
		$settings['account_mode']         = self::normalize_mode( $settings['account_mode'] ?? 'theme' );
		$settings['product_gallery_mode'] = $gallery_mode;
		$settings['product_mode']         = in_array( $gallery_mode, [ 'swipe', 'editorial' ], true ) ? 'codela' : 'theme';
		$settings['accent_color']         = self::normalize_accent( $settings['accent_color'] ?? self::DEFAULT_ACCENT );

		return function_exists( 'codela_sanitize_settings' )
			? codela_sanitize_settings( $settings )
			: $settings;
	}

	/**
	 * Persist normalized settings using the same encoded option format as
	 * ModuleBase.
	 *
	 * @param array<string, mixed> $settings Settings to persist.
	 * @return bool True when the desired value is stored, including no-op saves.
	 */
	public static function save_settings( array $settings ): bool {
		$normalized = self::normalize_settings( $settings );
		$value      = function_exists( 'codela_b64_serialize' )
			? codela_b64_serialize( $normalized )
			: $normalized;

		$updated = update_option( self::OPTION_KEY, $value, false );
		self::reset_cache();

		$stored = $updated || get_option( self::OPTION_KEY, null ) === $value;
		if ( $stored ) {
			self::sync_legacy_general_settings( $normalized );
		}

		return $stored;
	}

	/**
	 * Return the effective mode for a supported storefront surface.
	 *
	 * Stored Codela preferences are deliberately ignored while the module is
	 * inactive, providing an immediate and reversible theme fallback.
	 *
	 * @param string $surface Surface key (`account` or `product`).
	 * @return string `theme` or `codela`.
	 */
	public static function get_surface_mode( string $surface ): string {
		$surface = sanitize_key( $surface );
		$keys    = [
			'account' => 'account_mode',
			'product' => 'product_mode',
		];
		if ( ! isset( $keys[ $surface ] ) ) {
			return 'theme';
		}

		$settings = self::get_settings();
		$active   = function_exists( 'codela_is_module_active' )
			&& codela_is_module_active( self::MODULE_SLUG );
		if ( ! $active ) {
			return 'theme';
		}

		$mode = self::normalize_mode( $settings[ $keys[ $surface ] ] ?? 'theme' );

		/**
		 * Filter the effective presentation mode for a supported surface.
		 *
		 * @param string               $mode     Effective mode (`theme` or `codela`).
		 * @param string               $surface  Surface key.
		 * @param array<string, mixed> $settings Normalized stored settings.
		 */
		$mode = apply_filters( 'codela_store_appearance_surface_mode', $mode, $surface, $settings );

		return self::normalize_mode( $mode );
	}

	/**
	 * Return the effective product gallery presentation.
	 *
	 * The three-value public setting keeps the administrator-facing choice
	 * simple. The legacy product surface mode remains derived internally so
	 * existing integrations continue to receive `theme` or `codela`.
	 *
	 * @return string `theme`, `swipe` or `editorial`.
	 */
	public static function get_product_gallery_mode(): string {
		$settings = self::get_settings();
		if ( 'codela' !== self::get_surface_mode( 'product' ) ) {
			return 'theme';
		}

		$mode = self::normalize_product_gallery_mode( $settings['product_gallery_mode'] ?? 'theme' );

		/**
		 * Filter the effective product gallery presentation.
		 *
		 * @param string               $mode     Effective gallery mode.
		 * @param array<string, mixed> $settings Normalized stored settings.
		 */
		$mode = apply_filters( 'codela_store_appearance_product_gallery_mode', $mode, $settings );

		return self::normalize_product_gallery_mode( $mode );
	}

	/**
	 * Return the configured accent color.
	 */
	public static function get_accent_color(): string {
		$settings = self::get_settings();
		$accent   = self::normalize_accent( $settings['accent_color'] ?? self::DEFAULT_ACCENT );

		/**
		 * Filter the storefront accent color.
		 *
		 * @param string               $accent   Six-digit hexadecimal color.
		 * @param array<string, mixed> $settings Normalized stored settings.
		 */
		$accent = apply_filters( 'codela_store_appearance_accent_color', $accent, $settings );

		return self::normalize_accent( $accent );
	}

	/**
	 * Build accessible UI colors from the shared administrator-selected accent.
	 *
	 * @return array<string, string>
	 */
	public static function get_accent_palette( ?string $override = null ): array {
		$accent = self::normalize_accent( $override ?? self::get_accent_color() );
		$hover  = self::mix_hex_colors( $accent, '#000000', 0.14 );
		$soft   = self::mix_hex_colors( $accent, '#ffffff', 0.92 );
		$ink    = $hover;

		foreach ( [ 0.2, 0.28, 0.36, 0.44, 0.52, 0.6, 0.7 ] as $darken ) {
			$candidate = self::mix_hex_colors( $accent, '#000000', $darken );
			$ink       = $candidate;
			if ( self::contrast_ratio( $candidate, $soft ) >= 4.5 ) {
				break;
			}
		}

		$dark_ink = $accent;
		foreach ( [ 0.15, 0.3, 0.45, 0.6, 0.75, 0.9, 1.0 ] as $lighten ) {
			if ( self::contrast_ratio( $dark_ink, '#19181e' ) >= 4.5 ) { break; }
			$dark_ink = self::mix_hex_colors( $accent, '#ffffff', $lighten );
		}
		return [
			'dark_ink'  => $dark_ink,
			'accent'    => $accent,
			'hover'     => $hover,
			'ink'       => $ink,
			'soft'      => $soft,
			'rgb'       => implode( ', ', self::hex_to_rgb( $accent ) ),
			'on_accent' => self::best_contrast_color( $accent ),
			'on_hover'  => self::best_contrast_color( $hover ),
		];
	}

	/**
	 * Whether Codela presentation is effective for a supported surface.
	 */
	public static function is_enabled( string $surface ): bool {
		return 'codela' === self::get_surface_mode( $surface );
	}

	/**
	 * Migrate the former General Settings values without changing existing site
	 * appearance. The routine is safe to call on every request and only performs
	 * writes until the migration marker reaches the current version.
	 */
	public static function maybe_migrate(): void {
		if ( absint( get_option( self::MIGRATION_OPTION, 0 ) ) >= self::MIGRATION_VERSION ) {
			return;
		}

		$legacy            = get_option( 'codela_settings', null );
		$legacy            = is_array( $legacy ) ? $legacy : [];
		$has_legacy_layout = array_key_exists( 'my_account_layout', $legacy );
		$legacy_mode       = self::normalize_mode( $legacy['my_account_layout'] ?? 'theme' );
		$raw_new           = get_option( self::OPTION_KEY, null );
		$decoded_new       = null !== $raw_new
			? ( function_exists( 'codela_b64_unserialize' ) ? codela_b64_unserialize( $raw_new ) : ( is_array( $raw_new ) ? $raw_new : [] ) )
			: [];
		$new_account_mode     = sanitize_key( (string) ( $decoded_new['account_mode'] ?? '' ) );
		$new_product_mode     = sanitize_key( (string) ( $decoded_new['product_mode'] ?? '' ) );
		$new_gallery_mode     = sanitize_key( (string) ( $decoded_new['product_gallery_mode'] ?? '' ) );
		$new_accent           = sanitize_hex_color( (string) ( $decoded_new['accent_color'] ?? '' ) );
		$has_account_mode     = in_array( $new_account_mode, [ 'theme', 'codela' ], true );
		$has_product_mode     = in_array( $new_product_mode, [ 'theme', 'codela' ], true );
		$has_gallery_mode     = in_array( $new_gallery_mode, [ 'theme', 'swipe', 'editorial' ], true );
		$has_valid_accent     = is_string( $new_accent ) && (bool) preg_match( '/^#[0-9a-f]{6}$/i', $new_accent );
		$has_current_schema   = absint( $decoded_new['schema_version'] ?? 0 ) >= self::MIGRATION_VERSION;
		$product_modes_agree  = $has_gallery_mode
			&& ( ( 'theme' === $new_gallery_mode && 'theme' === $new_product_mode )
				|| ( 'theme' !== $new_gallery_mode && 'codela' === $new_product_mode ) );
		$settings_ready       = null !== $raw_new && $has_account_mode && $has_product_mode && $has_gallery_mode && $product_modes_agree && $has_valid_accent && $has_current_schema;
		$activation_required = $has_legacy_layout
			&& 'codela' === $legacy_mode
			&& ( ! $has_account_mode || 'codela' === $new_account_mode );

		if ( ! $settings_ready ) {
			$migrated = is_array( $decoded_new ) ? $decoded_new : [];
			if ( ! $has_account_mode ) {
				$migrated['account_mode'] = $has_legacy_layout ? $legacy_mode : 'theme';
			}
			if ( ! $has_gallery_mode ) {
				$migrated['product_gallery_mode'] = $has_product_mode && 'codela' === $new_product_mode ? 'swipe' : 'theme';
			}
			$migrated['product_mode'] = 'theme' === self::normalize_product_gallery_mode( $migrated['product_gallery_mode'] ?? 'theme' ) ? 'theme' : 'codela';
			if ( ! $has_valid_accent ) {
				$migrated['accent_color'] = $legacy['my_account_accent_color'] ?? self::DEFAULT_ACCENT;
			}
			$migrated['schema_version'] = self::MIGRATION_VERSION;
			$settings_ready              = self::save_settings( $migrated );
		}

		$activation_ready = true;
		// Keep retrying activation until both the settings and active-module
		// writes have succeeded. A request may be interrupted between those two
		// writes; the migration marker must not turn that partial state final.
		if ( $activation_required ) {
			$active = get_option( 'codela_active_modules', [] );
			$active = is_array( $active ) ? array_values( array_unique( array_map( 'sanitize_key', $active ) ) ) : [];

			if ( ! in_array( self::MODULE_SLUG, $active, true ) ) {
				$active[] = self::MODULE_SLUG;
				if ( function_exists( 'codela_set_active_modules' ) ) {
					codela_set_active_modules( $active );
				} else {
					update_option( 'codela_active_modules', $active, false );
				}
			}

			$stored_active    = get_option( 'codela_active_modules', [] );
			$activation_ready = is_array( $stored_active ) && in_array( self::MODULE_SLUG, $stored_active, true );
		}

		if ( $settings_ready && $activation_ready ) {
			update_option( self::MIGRATION_OPTION, self::MIGRATION_VERSION, false );
		}
	}

	/**
	 * Clear the per-request settings cache after a successful write.
	 */
	public static function reset_cache(): void {
		self::$settings_cache = null;
	}

	/**
	 * Normalize an appearance mode to the public two-value contract.
	 *
	 * @param mixed $mode Candidate mode.
	 */
	private static function normalize_mode( $mode ): string {
		$mode = sanitize_key( (string) $mode );

		return in_array( $mode, [ 'theme', 'codela' ], true ) ? $mode : 'theme';
	}

	/**
	 * Normalize the product gallery setting to its public three-value contract.
	 *
	 * @param mixed $mode Candidate gallery mode.
	 */
	private static function normalize_product_gallery_mode( $mode ): string {
		$mode = sanitize_key( (string) $mode );
		// The editorial flow re-laid out the whole product page and is retired;
		// stores that used it keep the swipe gallery.
		if ( 'editorial' === $mode ) {
			$mode = 'swipe';
		}

		return in_array( $mode, [ 'theme', 'swipe' ], true ) ? $mode : 'theme';
	}

	/**
	 * Normalize a full six-digit hexadecimal color.
	 *
	 * @param mixed $color Candidate color.
	 */
	private static function normalize_accent( $color ): string {
		$color = sanitize_hex_color( (string) $color );

		return is_string( $color ) && preg_match( '/^#[0-9a-f]{6}$/i', $color )
			? strtolower( $color )
			: self::DEFAULT_ACCENT;
	}

	/**
	 * Mix a base color toward another color.
	 *
	 * @param string $base   Base color.
	 * @param string $target Target color.
	 * @param float  $amount Target contribution from zero to one.
	 */
	private static function mix_hex_colors( string $base, string $target, float $amount ): string {
		$base_rgb   = self::hex_to_rgb( self::normalize_accent( $base ) );
		$target_rgb = self::hex_to_rgb( self::normalize_accent( $target ) );
		$amount     = max( 0.0, min( 1.0, $amount ) );
		$mixed      = [];

		foreach ( [ 0, 1, 2 ] as $index ) {
			$mixed[] = (int) round(
				( $base_rgb[ $index ] * ( 1 - $amount ) )
				+ ( $target_rgb[ $index ] * $amount )
			);
		}

		return sprintf( '#%02x%02x%02x', $mixed[0], $mixed[1], $mixed[2] );
	}

	/**
	 * Convert a normalized hex color to RGB components.
	 *
	 * @param string $color Hex color.
	 * @return array<int, int>
	 */
	private static function hex_to_rgb( string $color ): array {
		$hex = ltrim( self::normalize_accent( $color ), '#' );

		return [
			(int) hexdec( substr( $hex, 0, 2 ) ),
			(int) hexdec( substr( $hex, 2, 2 ) ),
			(int) hexdec( substr( $hex, 4, 2 ) ),
		];
	}

	/**
	 * Select readable text for an accent surface.
	 */
	private static function best_contrast_color( string $background ): string {
		$light = '#ffffff';
		$dark  = '#111111';

		return self::contrast_ratio( $light, $background ) >= self::contrast_ratio( $dark, $background )
			? $light
			: $dark;
	}

	/**
	 * Calculate the WCAG contrast ratio between two colors.
	 */
	private static function contrast_ratio( string $first, string $second ): float {
		$first_luminance  = self::relative_luminance( $first );
		$second_luminance = self::relative_luminance( $second );
		$lighter          = max( $first_luminance, $second_luminance );
		$darker           = min( $first_luminance, $second_luminance );

		return ( $lighter + 0.05 ) / ( $darker + 0.05 );
	}

	/**
	 * Calculate relative luminance for a hex color.
	 */
	private static function relative_luminance( string $color ): float {
		$channels = array_map(
			static function ( int $channel ): float {
				$value = $channel / 255;

				return $value <= 0.03928
					? $value / 12.92
					: ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
			},
			self::hex_to_rgb( $color )
		);

		return ( 0.2126 * $channels[0] ) + ( 0.7152 * $channels[1] ) + ( 0.0722 * $channels[2] );
	}

	/**
	 * Keep the former General Settings fields synchronized for one-release
	 * rollback compatibility. These keys are no longer exposed or written by
	 * General Settings; the Store Appearance option remains the source of truth.
	 *
	 * @param array<string, mixed> $settings Normalized Store Appearance settings.
	 */
	private static function sync_legacy_general_settings( array $settings ): void {
		$legacy = get_option( 'codela_settings', [] );
		$legacy = is_array( $legacy ) ? $legacy : [];
		$legacy['my_account_layout']       = self::normalize_mode( $settings['account_mode'] ?? 'theme' );
		$legacy['my_account_accent_color'] = self::normalize_accent( $settings['accent_color'] ?? self::DEFAULT_ACCENT );

		update_option( 'codela_settings', $legacy, false );
	}
}
