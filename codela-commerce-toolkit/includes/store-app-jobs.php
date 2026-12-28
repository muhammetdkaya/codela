<?php
/**
 * Brain'in bitirdiği işler: what the shop did without being asked (P1-72).
 *
 * Two kinds. The modules' own work (a reminder of a basket, an order taken in from a marketplace) is only counted:
 * they say `do_action( 'codela_shop_did', 'cart' )` where it is done. And every night Brain does two small jobs on
 * the photos of the products itself: it writes the missing descriptions, and lets the theme make them lighter.
 * Both can be taken back, and a photo that was taken back is left alone afterwards. Money, prices, stock, answers to
 * customers and deleting are never done here.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppJobs {

	public const WAYS    = 'codela_brain_ways';
	public const NIGHT   = 'codela_brain_night';
	public const MORE    = 'codela_brain_more';
	private const DID    = [ 'cart', 'pay', 'back', 'ask', 'done' ];
	private const PHOTOS = [ 'alts', 'light' ];
	private const LEFT   = '_codela_brain_left';
	private const ALT    = '_codela_brain_alt';
	private const SIZES  = '_codela_brain_sizes';
	private const TRIED  = '_codela_brain_tried';
	private const SHOWN  = 30;
	/** Seconds of work in one go, and photos in one line. */
	private const SPELL  = 20;
	private const BUNDLE = 500;

	public static function boot(): void {
		add_action( 'codela_shop_did', [ self::class, 'did' ] );
		add_action( 'init', [ self::class, 'plan' ] );
		add_action( self::NIGHT, [ self::class, 'night' ] );
		add_action( self::MORE, [ self::class, 'more' ] );
	}

	public static function register(): void {
		StoreAppApi::route( 'brain/ways', 'GET', 'page', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'brain/ways', 'POST', 'choose', StorePanel::CAP, [ 'auto' => [ 'type' => 'boolean' ], 'reply' => [ 'type' => 'boolean' ] ], self::class );
		StoreAppApi::route( 'brain/done', 'GET', 'done', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'brain/done/(?P<id>\d+)/undo', 'POST', 'undo', StorePanel::CAP, [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ], self::class );
	}

	/* ---------------------------------------------------------- The two switches */

	/** @return array{auto:bool,reply:bool} */
	public static function ways(): array {
		$kept = (array) get_option( self::WAYS, [] );
		return [ 'auto' => (bool) ( $kept['auto'] ?? true ), 'reply' => (bool) ( $kept['reply'] ?? true ) ];
	}

	/** Without the support desk there is no message to answer; another theme does not know how to make a photo lighter. */
	public static function page(): array {
		return self::ways() + [ 'desk' => StoreAppPeople::support_on(), 'light' => function_exists( 'codela_sf_optimize_existing_image' ) ];
	}

	public static function choose( \WP_REST_Request $request ): array {
		$ways = self::ways();
		foreach ( array_keys( $ways ) as $key ) {
			$ways[ $key ] = null === $request[ $key ] ? $ways[ $key ] : (bool) $request[ $key ];
		}
		update_option( self::WAYS, $ways, true );
		self::plan();
		return self::page();
	}

	/** At night, when nobody waits for the site. */
	public static function plan(): void {
		$on   = StoreApp::enabled() && self::ways()['auto'];
		$next = wp_next_scheduled( self::NIGHT );
		if ( $on && ! $next ) {
			wp_schedule_event( ( new \DateTimeImmutable( 'tomorrow 04:00', wp_timezone() ) )->getTimestamp() + wp_rand( 0, HOUR_IN_SECONDS ), 'daily', self::NIGHT );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( self::NIGHT );
			wp_clear_scheduled_hook( self::MORE );
		}
	}

	/* ------------------------------------------------------ Said by the modules */

	/** `$what`: a word of DID, or "market:" and the firm. What somebody does with a button in the panel is theirs, not the shop's. */
	public static function did( $what ): void {
		$what = (string) $what;
		if ( ! StoreApp::enabled() || ! in_array( $what, self::DID, true ) && ! preg_match( '/^market:[a-z0-9]{1,20}$/', $what ) || ! wp_doing_cron() && is_user_logged_in() && StoreAppTeam::may_enter() ) {
			return;
		}
		StoreAppHistory::write( 0, $what );
	}

	/* ------------------------------------------------------------ Every night */

	public static function night(): void {
		// Last night's round still goes on in a very large shop.
		if ( ! wp_next_scheduled( self::MORE ) ) {
			self::round( 0 );
		}
	}

	public static function more( $after ): void {
		self::round( (int) $after );
	}

	private static function round( int $after ): void {
		if ( ! StoreApp::enabled() || ! self::ways()['auto'] ) {
			return;
		}
		global $wpdb;
		$until = microtime( true ) + self::SPELL;
		$made  = array_fill_keys( self::PHOTOS, [] );
		$over  = false;
		while ( ! $over ) {
			$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( 'product', 'product_variation' ) AND post_status IN ( 'publish', 'draft', 'private' ) AND ID > %d ORDER BY ID LIMIT 100", $after ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A walk through the products, at night.
			if ( ! $ids ) {
				break;
			}
			_prime_post_caches( $ids, false, true );
			foreach ( $ids as $id ) {
				foreach ( self::photos( $id ) as $photo => $words ) {
					foreach ( self::PHOTOS as $job ) {
						if ( ! in_array( $job, (array) get_post_meta( $photo, self::LEFT ), true ) && self::$job( $photo, $words ) ) {
							$made[ $job ][] = $photo;
						}
					}
					$over = microtime( true ) > $until || max( array_map( 'count', $made ) ) >= self::BUNDLE;
					if ( $over ) {
						// This product once more from its first photo; the finished ones are passed by.
						break 2;
					}
				}
				$after = $id;
			}
		}
		foreach ( $made as $job => $photos ) {
			$photos = array_values( array_unique( $photos ) );
			$photos && StoreAppHistory::write( 0, $job, count( $photos ), [ 'photos' => $photos ] );
		}
		$over && wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, self::MORE, [ $after ] );
	}

	/** @return array<int,string> The photos of a product and the words for each. */
	private static function photos( int $id ): array {
		$main = (int) get_post_meta( $id, '_thumbnail_id', true );
		$rest = array_filter( array_map( 'absint', explode( ',', (string) get_post_meta( $id, '_product_image_gallery', true ) ) ) );
		if ( ! $main && ! $rest ) {
			return [];
		}
		$name = wp_strip_all_tags( StoreAppApi::text( get_the_title( $id ) ) );
		$list = $main ? [ $main => $name ] : [];
		foreach ( array_values( $rest ) as $n => $photo ) {
			$list += [ $photo => sprintf( '%s, fotoğraf %d', $name, $n + ( $main ? 2 : 1 ) ) ];
		}
		return array_filter( $list, static fn( $photo ) => 'attachment' === get_post_type( $photo ), ARRAY_FILTER_USE_KEY );
	}

	private static function alts( int $photo, string $words ): bool {
		if ( '' === trim( $words ) || '' !== trim( (string) get_post_meta( $photo, '_wp_attachment_image_alt', true ) ) ) {
			return false;
		}
		update_post_meta( $photo, self::ALT, wp_slash( $words ) );
		return (bool) update_post_meta( $photo, '_wp_attachment_image_alt', wp_slash( $words ) );
	}

	/** The theme knows how: the photo itself and its old sizes stay, only what is shown is lighter. */
	private static function light( int $photo ): bool {
		$do = [ 'image/jpeg' => 'codela_sf_optimize_existing_image', 'image/png' => 'codela_sf_optimize_png' ][ get_post_mime_type( $photo ) ] ?? '';
		if ( ! $do || ! function_exists( $do ) || get_post_meta( $photo, self::TRIED, true ) ) {
			return false;
		}
		// Said first: a photo that stops the work half way is not tried again every night.
		update_post_meta( $photo, self::TRIED, 1 );
		$was  = (array) ( wp_get_attachment_metadata( $photo )['sizes'] ?? [] );
		$done = 'optimized' === ( $do( $photo )['status'] ?? '' );
		$done && update_post_meta( $photo, self::SIZES, wp_slash( $was ) );
		return $done;
	}

	/* ------------------------------------------------------------ The page */

	/** SQL for rows(): an anonymised human action is never a job. All codes come from constants. */
	public static function automatic(): string {
		$codes = implode( "', '", array_merge( self::DID, self::PHOTOS ) );
		return "(who = 0 AND (what IN ( '$codes' ) OR what LIKE 'market:%%'))";
	}

	/** One line a day for each kind of work. */
	private static function days( int $since ): array {
		$shift = (int) wp_date( 'Z' );
		$rows  = StoreAppHistory::rows(
			self::automatic() . ' AND at > %d', [ $since ],
			"MAX(id) AS id, what, MAX(at) AS at, SUM( IF( what IN ( 'alts', 'light' ), thing, 1 ) ) AS n, FLOOR( ( at + $shift ) / 86400 ) AS day",
			'GROUP BY day, what ORDER BY at DESC, id DESC LIMIT 100'
		);
		return array_map( static fn( $row ) => [ 'id' => (int) $row->id, 'what' => (string) $row->what, 'at' => (int) $row->at, 'count' => (int) $row->n, 'undo' => in_array( $row->what, self::PHOTOS, true ) ], $rows );
	}

	public static function done(): array {
		return [ 'rows' => self::days( time() - self::SHOWN * DAY_IN_SECONDS ) ];
	}

	/** How many kinds of work are finished today. */
	public static function today(): int {
		return count( self::days( ( new \DateTimeImmutable( 'today', wp_timezone() ) )->getTimestamp() - 1 ) );
	}

	/** The whole line goes back: every round of that day. */
	public static function undo( \WP_REST_Request $request ) {
		$row = StoreAppHistory::rows( 'who = 0 AND id = %d', [ (int) $request['id'] ] )[0] ?? null;
		if ( ! $row || ! in_array( $row->what, self::PHOTOS, true ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$from = ( new \DateTimeImmutable( '@' . $row->at ) )->setTimezone( wp_timezone() )->setTime( 0, 0 )->getTimestamp();
		$day  = StoreAppHistory::rows( 'who = 0 AND what = %s AND at >= %d AND at < %d', [ $row->what, $from, $from + DAY_IN_SECONDS ] );
		foreach ( $day as $one ) {
			foreach ( array_map( 'intval', (array) ( json_decode( (string) $one->info, true )['photos'] ?? [] ) ) as $photo ) {
				if ( 'attachment' === get_post_type( $photo ) ) {
					'alts' === $row->what ? self::unwrite( $photo ) : self::unlight( $photo );
					in_array( $row->what, (array) get_post_meta( $photo, self::LEFT ), true ) || add_post_meta( $photo, self::LEFT, $row->what );
				}
			}
		}
		StoreAppHistory::forget( array_column( $day, 'id' ) );
		return self::done();
	}

	/** Words that somebody has changed since are theirs. */
	private static function unwrite( int $photo ): void {
		$ours = (string) get_post_meta( $photo, self::ALT, true );
		if ( '' !== $ours && $ours === (string) get_post_meta( $photo, '_wp_attachment_image_alt', true ) ) {
			delete_post_meta( $photo, '_wp_attachment_image_alt' );
		}
		delete_post_meta( $photo, self::ALT );
	}

	/** The light files stay where they are: a page that is kept somewhere may still ask for them. */
	private static function unlight( int $photo ): void {
		$was  = get_post_meta( $photo, self::SIZES, true );
		$meta = wp_get_attachment_metadata( $photo );
		$file = get_attached_file( $photo );
		if ( is_array( $was ) && is_array( $meta ) && $file && 'image/jpeg' === get_post_mime_type( $photo ) ) {
			foreach ( $was as $name => $size ) {
				if ( isset( $meta['sizes'][ $name ], $size['file'] ) && is_file( dirname( $file ) . '/' . wp_basename( $size['file'] ) ) ) {
					$meta['sizes'][ $name ] = $size;
				}
			}
			wp_update_attachment_metadata( $photo, $meta );
			delete_post_meta( $photo, '_codela_sf_webp_v1' );
		}
		delete_post_meta( $photo, '_codela_sf_png_webp_v1' );
		delete_post_meta( $photo, self::SIZES );
	}
}
