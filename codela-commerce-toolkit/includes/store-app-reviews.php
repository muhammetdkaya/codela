<?php
/**
 * Yorumlar in the store app: what buyers wrote about products, and the shop's answer under it.
 *
 * They are WooCommerce's own reviews. Whether the writer has bought the product is shown, because the
 * rules on consumer reviews (Ticari Reklam ve Haksız Ticari Uygulamalar Yönetmeliği, madde 28/B) ask
 * for it, and because a review may not be kept back for being unkind.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppReviews {

	private const PER_PAGE = 20;
	private const CAP      = 'moderate_comments';

	public static function register(): void {
		$id = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		StoreAppApi::route( 'reviews', 'GET', 'reviews', self::CAP, [
			'filter'  => [ 'type' => 'string', 'default' => 'all' ],
			'product' => [ 'type' => 'integer', 'default' => 0, 'minimum' => 0 ],
			'page'    => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'maximum' => 1000 ],
		], self::class );
		StoreAppApi::route( 'reviews/(?P<id>\d+)', 'GET', 'review', self::CAP, $id, self::class );
		StoreAppApi::route( 'reviews/(?P<id>\d+)', 'POST', 'change', self::CAP, $id + [
			'do'   => [ 'type' => 'string', 'required' => true, 'enum' => [ 'show', 'hide', 'reply', 'unreply' ] ],
			'text' => [ 'type' => 'string', 'default' => '', 'maxLength' => 2000 ],
		], self::class );
	}

	public static function on(): bool {
		return wc_reviews_enabled() && current_user_can( self::CAP );
	}

	private static function query( array $more ): array {
		return $more + [ 'type' => 'review', 'post_type' => 'product', 'parent' => 0, 'status' => 'all' ];
	}

	/** How many reviews nobody has decided on yet; for one product, or for all of them. */
	public static function waiting( int $product = 0 ): int {
		return self::on() ? (int) get_comments( self::query( [ 'status' => 'hold', 'count' => true ] + ( $product ? [ 'post_id' => $product ] : [] ) ) ) : 0;
	}

	/** For the product page: how many there are, and how many wait. */
	public static function of( int $product ): ?array {
		return self::on() ? [ 'count' => (int) get_comments( self::query( [ 'post_id' => $product, 'count' => true ] ) ), 'waiting' => self::waiting( $product ) ] : null;
	}

	private static function row( \WP_Comment $review ): array {
		$product = wc_get_product( (int) $review->comment_post_ID );
		return [
			'id'      => (int) $review->comment_ID,
			'name'    => StoreAppApi::text( $review->comment_author ),
			'stars'   => (int) get_comment_meta( $review->comment_ID, 'rating', true ),
			'at'      => (int) mysql2date( 'U', $review->comment_date_gmt . ' +0000', false ),
			'waiting' => '1' !== (string) $review->comment_approved,
			'bought'  => (bool) wc_review_is_from_verified_owner( (int) $review->comment_ID ),
			'product' => $product ? [ 'id' => $product->get_id(), 'name' => StoreAppApi::text( $product->get_name() ), 'image' => StoreAppApi::image( $product ) ] : null,
		];
	}

	public static function reviews( \WP_REST_Request $request ): array {
		$rows = get_comments( self::query( [
			'status'  => 'hold' === $request['filter'] ? 'hold' : 'all',
			'number'  => self::PER_PAGE + 1,
			'offset'  => ( (int) $request['page'] - 1 ) * self::PER_PAGE,
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
		] + ( $request['product'] ? [ 'post_id' => (int) $request['product'] ] : [] ) ) );
		return [ 'rows' => array_map( [ self::class, 'row' ], array_slice( $rows, 0, self::PER_PAGE ) ), 'more' => count( $rows ) > self::PER_PAGE ];
	}

	private static function load( int $id ) {
		$review = get_comment( $id );
		return $review instanceof \WP_Comment && 'review' === $review->comment_type && ! (int) $review->comment_parent && in_array( (string) $review->comment_approved, [ '0', '1' ], true ) && 'product' === get_post_type( (int) $review->comment_post_ID )
			? $review
			: StoreAppApi::fail( 'missing', 404 );
	}

	/** What the shop has answered. */
	private static function answers( int $id ): array {
		return get_comments( [ 'parent' => $id, 'status' => 'approve', 'orderby' => 'comment_date_gmt', 'order' => 'ASC', 'number' => 20 ] );
	}

	private static function detail( \WP_Comment $review ): array {
		return self::row( $review ) + [
			'text'    => trim( StoreAppApi::text( wp_strip_all_tags( $review->comment_content ) ) ),
			'answers' => array_map( static fn( $one ) => [ 'id' => (int) $one->comment_ID, 'text' => trim( StoreAppApi::text( wp_strip_all_tags( $one->comment_content ) ) ), 'at' => (int) mysql2date( 'U', $one->comment_date_gmt . ' +0000', false ) ], self::answers( (int) $review->comment_ID ) ),
			'view'    => (string) get_permalink( (int) $review->comment_post_ID ),
		];
	}

	public static function review( \WP_REST_Request $request ) {
		$review = self::load( (int) $request['id'] );
		return is_wp_error( $review ) ? $review : self::detail( $review );
	}

	public static function change( \WP_REST_Request $request ) {
		$review = self::load( (int) $request['id'] );
		if ( is_wp_error( $review ) ) {
			return $review;
		}
		$id   = (int) $review->comment_ID;
		$done = match ( $request['do'] ) {
			'show'    => '1' === (string) $review->comment_approved || wp_set_comment_status( $id, 'approve' ),
			'hide'    => '0' === (string) $review->comment_approved || wp_set_comment_status( $id, 'hold' ),
			'reply'   => self::reply( $review, trim( sanitize_textarea_field( $request['text'] ) ) ),
			'unreply' => (bool) array_map( static fn( $one ) => wp_trash_comment( $one ), self::answers( $id ) ),
		};
		if ( is_wp_error( $done ) || ! $done ) {
			return is_wp_error( $done ) ? $done : StoreAppApi::fail( 'failed', 500 );
		}
		return self::detail( get_comment( $id ) );
	}

	/** An answer is read under the review, so the review goes out with it. */
	private static function reply( \WP_Comment $review, string $text ) {
		if ( '' === $text ) {
			return StoreAppApi::fail( 'empty' );
		}
		$user = wp_get_current_user();
		$done = wp_insert_comment( [
			'comment_post_ID'      => (int) $review->comment_post_ID,
			'comment_parent'       => (int) $review->comment_ID,
			'comment_type'         => 'comment',
			'comment_content'      => $text,
			'comment_approved'     => 1,
			'comment_author'       => get_bloginfo( 'name' ),
			'comment_author_email' => $user->user_email,
			'user_id'              => $user->ID,
		] );
		return $done && ( '1' === (string) $review->comment_approved || wp_set_comment_status( (int) $review->comment_ID, 'approve' ) );
	}
}
