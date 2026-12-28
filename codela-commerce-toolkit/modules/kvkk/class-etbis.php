<?php
/**
 * ETBİS kaydı (2.1 P1-60): the Ministry of Trade's register of shopping sites. The owner registers there; here they
 * paste the check link it gives, and the shop's footer shows it. Nothing is sent to the register from here.
 */

namespace Codela\Modules\Kvkk;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppMoney;
use Codela\Includes\StoreAppSettings;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Etbis {

	public const SITE  = 'https://www.eticaret.gov.tr/';
	private const KEPT = 'codela_etbis';

	private static function kept(): array {
		return (array) get_option( self::KEPT, [] ) + [ 'url' => '', 'skip' => false ];
	}

	/** The register's own page about this shop; '' when there is none. */
	public static function url(): string {
		return codela_is_module_active( 'kvkk' ) ? (string) self::kept()['url'] : '';
	}

	/** The link out of whatever was pasted: the link itself, or the piece of HTML the register gives. */
	private static function read( string $text ): string {
		if ( ! preg_match( '~(?:https?://)?((?:[a-z0-9-]+\.)*eticaret\.gov\.tr/[^\s"\'<>\\\\]{3,200})~i', html_entity_decode( $text, ENT_QUOTES ), $found ) ) {
			return '';
		}
		$url = esc_url_raw( 'https://' . $found[1], [ 'https' ] );
		return preg_match( '~(?:^|\.)eticaret\.gov\.tr$~i', (string) wp_parse_url( $url, PHP_URL_HOST ) ) ? $url : '';
	}

	public static function register(): void {
		StoreAppApi::route( 'settings/etbis', 'POST', 'save', 'manage_woocommerce', [
			'link' => [ 'type' => 'string', 'maxLength' => 60000 ],
			'skip' => [ 'type' => 'boolean' ],
		], self::class );
	}

	/** Null when the shop has no legal part at all. */
	public static function page(): ?array {
		return StoreAppMoney::seller() ? self::kept() + [ 'site' => self::SITE ] : null;
	}

	public static function save( \WP_REST_Request $request ) {
		if ( ! self::page() ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$kept = self::kept();
		if ( null !== $request['link'] ) {
			$text = trim( (string) $request['link'] );
			$url  = '' === $text ? '' : self::read( $text );
			if ( '' !== $text && '' === $url ) {
				return StoreAppApi::fail( 'etbis' );
			}
			$kept['url'] = $url;
		}
		if ( null !== $request['skip'] ) {
			$kept['skip'] = (bool) $request['skip'];
		}
		update_option( self::KEPT, array_intersect_key( $kept, [ 'url' => 0, 'skip' => 0 ] ) );
		return StoreAppSettings::settings();
	}

	/** Said on the first page of a shop that sells, until it is there or the owner says it is not for them. */
	public static function due(): bool {
		$kept   = self::kept();
		$seller = '' === $kept['url'] && ! $kept['skip'] ? StoreAppMoney::seller() : null;
		return $seller && '' !== trim( (string) ( $seller['legal_name'] ?? '' ) ) && StorePanel::is_launched() && apply_filters( 'codela_store_app_opens', true );
	}
}
