<?php
/**
 * Talepler: a site that offers a service has requests where a shop has orders (P1-99).
 *
 * No second record is kept. A request is the one the site's own form already writes (client-portal);
 * the panel reads it and changes only how far it has come.
 */

namespace Codela\Includes;

use const Codela\ClientPortal\REQUEST;
use function Codela\ClientPortal\request_event;
use function Codela\ClientPortal\request_status;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppRequests {

	private const PER_PAGE = 20;
	private const STATUS   = '_cdl_portal_request_status';
	private const STATES   = [ 'open', 'review', 'done' ];

	public static function register(): void {
		$id = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		StoreAppApi::route( 'requests', 'GET', 'listing', StorePanel::CAP, [
			'filter' => [ 'type' => 'string', 'default' => 'all', 'enum' => [ 'all', ...self::STATES ] ],
			'page'   => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 1000 ],
		], self::class );
		StoreAppApi::route( 'requests/(?P<id>\d+)', 'GET', 'one', StorePanel::CAP, $id, self::class );
		StoreAppApi::route( 'requests/(?P<id>\d+)', 'POST', 'move', StorePanel::CAP, $id + [
			'to'   => [ 'type' => 'string', 'required' => true, 'enum' => self::STATES ],
			'from' => [ 'type' => 'string', 'required' => true, 'enum' => self::STATES ],
		], self::class );
	}

	private static function query( array $more ): \WP_Query {
		$filter = $more['filter'] ?? 'all';
		unset( $more['filter'] );
		if ( 'all' !== $filter ) {
			$here = [ 'key' => self::STATUS, 'value' => $filter ];
			// A record without a word of its own counts as new.
			$more['meta_query'] = 'open' === $filter ? [ 'relation' => 'OR', $here, [ 'key' => self::STATUS, 'compare' => 'NOT EXISTS' ] ] : [ $here ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- A short list of the site's own requests.
		}
		return new \WP_Query( $more + [ 'post_type' => REQUEST, 'post_status' => 'publish', 'posts_per_page' => self::PER_PAGE, 'orderby' => [ 'date' => 'DESC', 'ID' => 'DESC' ] ] );
	}

	/** Who asked, how to reach them and what they wrote, as the form put it on paper. */
	private static function read( \WP_Post $post ): array {
		$text  = str_replace( "\r\n", "\n", StoreAppApi::text( $post->post_content ) );
		$name  = '';
		$reach = '';
		if ( preg_match( '/\AAd \/ Marka: ([^\n]*)\nİletişim: ([^\n]*)\n+(.*)\z/su', $text, $found ) ) {
			[ , $name, $reach, $text ] = $found;
		} else {
			$user  = get_userdata( (int) get_post_meta( $post->ID, '_cdl_portal_customer', true ) );
			$name  = $user ? StoreAppApi::text( $user->display_name ) : '';
			$reach = $user ? $user->user_email : '';
			$text  = StoreAppApi::text( $post->post_title ) . "\n" . $text;
		}
		$email = is_email( trim( $reach ) ) ? trim( $reach ) : '';
		return [
			'id'     => $post->ID,
			'name'   => trim( $name ),
			'email'  => $email,
			'phone'  => ! $email && preg_match( '/^\+?[0-9 ()-]{10,30}$/D', trim( $reach ) ) ? trim( $reach ) : '',
			'text'   => trim( $text ),
			'at'     => (int) get_post_timestamp( $post ),
			'status' => request_status( $post->ID ),
		];
	}

	private static function row( \WP_Post $post ): array {
		$one = self::read( $post );
		return [ 'text' => wp_html_excerpt( trim( (string) preg_replace( '/\s+/u', ' ', $one['text'] ) ), 90, '…' ) ] + $one;
	}

	private static function load( int $id ) {
		$post = get_post( $id );
		return $post instanceof \WP_Post && REQUEST === $post->post_type && 'publish' === $post->post_status ? $post : StoreAppApi::fail( 'missing', 404 );
	}

	public static function listing( \WP_REST_Request $request ): array {
		$found = self::query( [ 'filter' => (string) $request['filter'], 'paged' => (int) $request['page'] ] );
		return [ 'rows' => array_map( [ self::class, 'row' ], $found->posts ), 'more' => $found->max_num_pages > (int) $request['page'] ];
	}

	public static function one( \WP_REST_Request $request ) {
		$post = self::load( (int) $request['id'] );
		return is_wp_error( $post ) ? $post : self::read( $post );
	}

	public static function move( \WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$post = self::load( $id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		if ( request_status( $id ) !== $request['from'] ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		if ( $request['to'] !== $request['from'] ) {
			update_post_meta( $id, self::STATUS, $request['to'] );
			request_event( 'request_status_changed', $id );
		}
		return self::read( $post );
	}

	/** Requests nobody has looked after yet. */
	public static function waiting(): int {
		return (int) self::query( [ 'filter' => 'open', 'posts_per_page' => 1, 'fields' => 'ids' ] )->found_posts;
	}

	/** The first page of the panel. */
	public static function home(): array {
		$month = current_datetime()->modify( 'first day of this month' )->setTime( 0, 0 )->format( 'Y-m-d H:i:s' );
		return [
			'open'  => self::waiting(),
			'month' => (int) self::query( [ 'posts_per_page' => 1, 'fields' => 'ids', 'date_query' => [ [ 'after' => $month, 'inclusive' => true ] ] ] )->found_posts,
			'all'   => (int) self::query( [ 'posts_per_page' => 1, 'fields' => 'ids' ] )->found_posts,
			'rows'  => array_map( [ self::class, 'row' ], self::query( [ 'filter' => 'open', 'posts_per_page' => 4, 'no_found_rows' => true ] )->posts ),
		];
	}

	/** For Bildirimler. */
	public static function news( int $since, int $most ): array {
		$posts = self::query( [ 'posts_per_page' => $most, 'no_found_rows' => true, 'date_query' => [ [ 'column' => 'post_date_gmt', 'after' => gmdate( 'Y-m-d H:i:s', $since ) ] ] ] )->posts;
		return array_map( static function ( $post ): array {
			$one = self::row( $post );
			return [ 'kind' => 'request', 'at' => $one['at'], 'id' => $one['id'], 'name' => $one['name'], 'text' => $one['text'] ];
		}, $posts );
	}

	/** What a locked screen shows: that somebody asked, not who. */
	public static function words( int $id ): ?array {
		return is_wp_error( self::load( $id ) ) ? null : [ 'title' => 'Yeni teklif isteği', 'body' => 'Panelden aç ve oku.', 'tag' => 'talep-' . $id, 'url' => StoreApp::url( 'talepler/' . $id ) ];
	}
}
