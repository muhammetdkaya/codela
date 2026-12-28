<?php
/** Support talks between a customer and the Codela team. Each message is one row of its own, so two that arrive together both stay. */

namespace Codela\Modules\Merkez;

use Codela\Includes\StoreAppApi;

defined( 'ABSPATH' ) || exit;

final class Talks {

	public const TYPE     = 'cdl_shop_talk';
	private const MESSAGE = '_cdl_talk_message';
	private const CLOSED  = '_cdl_talk_closed';
	private const SHOP    = '_cdl_talk_shop';
	/** How many messages each side has seen. */
	private const SEEN    = '_cdl_talk_seen_';
	public const TOPICS   = [ 'down', 'payment', 'domain', 'other' ];

	public static function register(): void {
		Shops::private_type( self::TYPE );
		add_action( 'before_delete_post', static function ( $id, $post = null ): void {
			if ( $post && self::TYPE === $post->post_type ) {
				Photos::drop( self::photos( (int) $id ) );
			}
		}, 10, 2 );
	}

	private static function side(): string {
		return Module::team() ? 'team' : 'owner';
	}

	/** The author is the customer, whoever opened it. */
	public static function get( int $id ): ?\WP_Post {
		$talk = get_post( $id );
		if ( ! $talk || self::TYPE !== $talk->post_type || 'publish' !== $talk->post_status ) {
			return null;
		}
		return Module::team() || get_current_user_id() && (int) $talk->post_author === get_current_user_id() ? $talk : null;
	}

	private static function messages( int $id ): array {
		return array_values( array_filter( (array) get_post_meta( $id, self::MESSAGE ), 'is_array' ) );
	}

	/** Names of the photos in a talk. */
	public static function photos( int $id ): array {
		return array_values( array_filter( array_column( self::messages( $id ), 'photo' ) ) );
	}

	private static function row( \WP_Post $talk ): array {
		$list   = self::messages( $talk->ID );
		$last   = end( $list ) ?: [ 'side' => 'owner', 'text' => '', 'at' => 0 ];
		$closed = (bool) get_post_meta( $talk->ID, self::CLOSED, true );
		$other  = $last['side'] !== self::side();
		$shop   = get_post( (int) get_post_meta( $talk->ID, self::SHOP, true ) );
		$owner  = get_userdata( (int) $talk->post_author );
		return [
			'id'     => $talk->ID,
			'topic'  => (string) get_post_meta( $talk->ID, '_cdl_talk_topic', true ),
			// How it began names it: "Kargo ücreti görünmüyor" says more than "Destek".
			'title'  => mb_strimwidth( (string) strtok( $list[0]['text'] ?? '', "\n" ), 0, 60, '…' ),
			'text'   => mb_substr( $last['text'], 0, 140 ),
			'photo'  => ! empty( $last['photo'] ),
			'mine'   => ! $other,
			'at'     => $last['at'],
			'closed' => $closed,
			// The team waits for nobody: a talk is theirs to answer until they do. A customer sees what they have not read.
			'fresh'  => $other && ! $closed && ( Module::team() || count( $list ) > (int) get_post_meta( $talk->ID, self::SEEN . 'owner', true ) ),
			'shop'   => $shop && Shops::TYPE === $shop->post_type ? [ 'id' => $shop->ID, 'name' => StoreAppApi::text( $shop->post_title ) ] : null,
			'name'   => Module::team() && $owner ? $owner->display_name : '',
		];
	}

	/** Talks this person may see, the last one that moved first. */
	public static function rows( array $want = [] ): array {
		if ( ! get_current_user_id() ) {
			return [];
		}
		$query = [ 'post_type' => self::TYPE, 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'modified', 'order' => 'DESC', 'meta_query' => [] ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		if ( ! Module::team() ) {
			$query['author'] = get_current_user_id();
		}
		if ( isset( $want['shop'] ) ) {
			$query['meta_query'][] = [ 'key' => self::SHOP, 'value' => $want['shop'], 'type' => 'NUMERIC' ];
		}
		if ( isset( $want['closed'] ) ) {
			$query['meta_query'][] = [ 'key' => self::CLOSED, 'compare' => $want['closed'] ? 'EXISTS' : 'NOT EXISTS' ];
		}
		$rows = array_map( [ self::class, 'row' ], get_posts( $query ) );
		return empty( $want['fresh'] ) ? $rows : array_values( array_filter( $rows, static fn( array $row ): bool => $row['fresh'] ) );
	}

	/** Every talk of one person with all it holds, for the file they take with them. */
	public static function everything( int $user ): array {
		$ids = $user ? get_posts( [ 'post_type' => self::TYPE, 'post_status' => 'any', 'author' => $user, 'numberposts' => -1, 'fields' => 'ids' ] ) : [];
		return array_combine( $ids, array_map( [ self::class, 'messages' ], $ids ) );
	}

	public static function fresh(): int {
		return count( self::rows( [ 'closed' => false, 'fresh' => true ] ) );
	}

	/** The whole talk. Reading it is what makes it read. */
	public static function detail( \WP_Post $talk ): array {
		$list = self::messages( $talk->ID );
		$side = self::side();
		update_post_meta( $talk->ID, self::SEEN . $side, count( $list ) );
		return self::row( $talk ) + [
			'messages' => array_map( static fn( array $m ): array => [ 'text' => $m['text'], 'at' => $m['at'], 'mine' => $m['side'] === $side, 'photo' => $m['photo'] ?? '' ], $list ),
		];
	}

	/** @return \WP_Post|\WP_Error */
	public static function open( ?\WP_Post $shop, int $customer, string $topic, string $text ) {
		$text = trim( sanitize_textarea_field( $text ) );
		if ( '' === $text ) {
			return StoreAppApi::fail( 'message' );
		}
		$id = wp_insert_post( [ 'post_type' => self::TYPE, 'post_status' => 'publish', 'post_author' => $customer, 'post_title' => 'Destek' ], true );
		if ( is_wp_error( $id ) ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		update_post_meta( $id, '_cdl_talk_topic', in_array( $topic, self::TOPICS, true ) ? $topic : 'other' );
		if ( $shop ) {
			update_post_meta( $id, self::SHOP, $shop->ID );
		}
		return self::say( get_post( $id ), $text );
	}

	/** @return \WP_Post|\WP_Error */
	public static function say( \WP_Post $talk, string $text, string $photo = '' ) {
		$text = trim( sanitize_textarea_field( $text ) );
		if ( '' === $text && '' === $photo ) {
			return StoreAppApi::fail( 'message' );
		}
		$side = self::side();
		$list = self::messages( $talk->ID );
		$last = end( $list ) ?: [ 'side' => '', 'at' => 0 ];
		add_post_meta( $talk->ID, self::MESSAGE, wp_slash( [ 'side' => $side, 'user' => get_current_user_id(), 'at' => time(), 'text' => mb_substr( $text, 0, 3000 ) ] + ( $photo ? [ 'photo' => $photo ] : [] ) ) );
		delete_post_meta( $talk->ID, self::CLOSED );
		wp_update_post( [ 'ID' => $talk->ID ] );
		// Photos follow each other; one letter is enough for what was sent together.
		if ( ! $photo || $last['side'] !== $side || $last['at'] < time() - 10 * MINUTE_IN_SECONDS ) {
			self::tell( $talk, $side );
		}
		return get_post( $talk->ID );
	}

	public static function close( \WP_Post $talk, bool $closed ): void {
		$closed ? update_post_meta( $talk->ID, self::CLOSED, 1 ) : delete_post_meta( $talk->ID, self::CLOSED );
	}

	/** The other side hears by e-mail that something was written; the words themselves stay in the account. */
	private static function tell( \WP_Post $talk, string $side ): void {
		$owner = get_userdata( (int) $talk->post_author );
		$to    = 'team' === $side ? ( $owner ? $owner->user_email : '' ) : (string) get_option( 'admin_email' );
		if ( ! is_email( $to ) ) {
			return;
		}
		$link = Module::url( 'destek/' . $talk->ID );
		'team' === $side
			? wp_mail( $to, 'Codela sana cevap yazdı', "Merhaba,\n\nDestek konuşmana yeni bir cevap geldi. Okumak ve yazmak için:\n" . $link . "\n\nCodela" )
			: wp_mail( $to, 'Yeni destek mesajı', ( $owner ? $owner->display_name : 'Bir müşteri' ) . " yazdı. Cevaplamak için:\n" . $link );
	}
}
