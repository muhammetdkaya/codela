<?php
/**
 * Üyelik sözleşmesi and the notice about personal data (2.1 P1-60). A lawyer writes them, they stand on this site as
 * pages, and the team names those pages here. Until both are there, only the team can open stores. Who opened a store
 * under which version is kept with the member.
 */

namespace Codela\Modules\Merkez;

use Codela\Includes\StoreAppApi;

defined( 'ABSPATH' ) || exit;

final class Terms {

	private const OPTION = 'codela_merkez_terms';
	private const META   = '_cdl_merkez_terms';
	/** The agreement of the membership, and the notice under the data protection law. */
	private const KINDS  = [ 'member', 'notice' ];

	private static function page( string $kind ): ?\WP_Post {
		$id   = (int) ( ( (array) get_option( self::OPTION, [] ) )[ $kind ] ?? 0 );
		$page = $id ? get_post( $id ) : null;
		return $page && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password && '' !== trim( wp_strip_all_tags( $page->post_content ) ) ? $page : null;
	}

	/** What a member reads before opening a store; null for one that is not there. */
	public static function links(): array {
		$out = [];
		foreach ( self::KINDS as $kind ) {
			$page         = self::page( $kind );
			$out[ $kind ] = $page ? [ 'name' => StoreAppApi::text( $page->post_title ), 'url' => (string) get_permalink( $page ) ] : null;
		}
		return $out;
	}

	public static function ready(): bool {
		return ! in_array( null, self::links(), true );
	}

	/* ------------------------------------------------------------ The team's side */

	public static function status(): array {
		$pages = get_posts( [ 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC' ] );
		return [
			'pages' => array_map( static fn( $page ) => [ 'id' => $page->ID, 'name' => StoreAppApi::text( $page->post_title ) ], $pages ),
			'ready' => self::ready(),
		] + array_map( 'intval', array_intersect_key( (array) get_option( self::OPTION, [] ), array_flip( self::KINDS ) ) + array_fill_keys( self::KINDS, 0 ) );
	}

	/** @return array|\WP_Error */
	public static function choose( \WP_REST_Request $request ) {
		$new = [];
		foreach ( self::KINDS as $kind ) {
			$id = (int) $request[ $kind ];
			if ( $id && ( 'page' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) ) {
				return StoreAppApi::fail( 'missing', 404 );
			}
			$new[ $kind ] = $id;
		}
		if ( $new['member'] && $new['member'] === $new['notice'] ) {
			return StoreAppApi::fail( 'same' );
		}
		update_option( self::OPTION, $new, false );
		return self::status();
	}

	/* ------------------------------------------------------------ The member's side */

	/** Opening a store says yes to the text as it stands now. */
	public static function accept(): void {
		$page = self::page( 'member' );
		if ( $page ) {
			update_user_meta( get_current_user_id(), self::META, [ 'page' => $page->ID, 'version' => $page->post_modified_gmt, 'at' => time() ] );
		}
	}

	/** For the member's own file: which text, and when. */
	public static function accepted( int $user ): string {
		$kept = (array) get_user_meta( $user, self::META, true );
		return empty( $kept['at'] ) ? '' : wp_date( 'j F Y H:i', (int) $kept['at'] ) . ' (metnin tarihi ' . wp_date( 'j F Y', strtotime( $kept['version'] . ' UTC' ) ) . ')';
	}
}
