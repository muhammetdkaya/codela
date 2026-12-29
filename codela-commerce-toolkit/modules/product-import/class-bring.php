<?php
/**
 * Ürünleri getir: products that already live somewhere else come into the shop with their photos, prices, stock
 * and options (2.1 P1-54). From Shopier with the owner's access key, or from a file the panel has read (panel/sheet.js).
 *
 * - The work is done a little at a time: by the open page, and by cron when the page is closed.
 * - Nothing is brought twice: a product is known by where it came from, its codes, or its name when neither side has a
 *   code. What is already in the shop is never changed.
 * - What cannot be sold yet (no price) waits as a draft. The whole last round can be taken back into the bin.
 * - Shopier's key is kept sealed and only until the products are in.
 */

namespace Codela\Modules\ProductImport;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppConnections;
use Codela\Includes\StoreAppOptions;
use Codela\Includes\StorePanel;
use Codela\Includes\StoreAppTeam;
use Codela\Modules\Marketplaces\Markets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Bring {

	private const JOB   = 'codela_bring';
	/** One pile of products still to be made: codela_bring_0, codela_bring_1 … */
	private const PILE  = 'codela_bring_';
	private const FROM  = '_codela_brought';
	private const ROUND = '_codela_bring_job';
	private const PHOTO = '_codela_brought_from';
	private const LATER = 'codela_bring_step';
	/** Of one round, one pile, one product. */
	private const MOST    = 2000;
	private const TOGETHER = 25;
	private const PHOTOS  = 8;
	private const OPTIONS = 100;
	/** A picture larger than this is left out. */
	private const ROOM    = 12 * MB_IN_BYTES;
	private const TYPES   = [ 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif' ];

	/* ------------------------------------------------------------ Doors */

	public static function boot(): void {
		add_action( self::LATER, [ self::class, 'later' ] );
	}

	public static function register(): void {
		$job   = [ 'job' => [ 'type' => 'string', 'required' => true, 'pattern' => '^[a-z0-9]{12}$' ] ];
		$live  = [ 'live' => [ 'type' => 'boolean', 'default' => true ] ];
		$route = static fn( string $path, string $method, string $handler, array $args = [] ) => StoreAppApi::route( 'bring' . $path, $method, $handler, 'publish_products', $args, self::class );
		$route( '', 'GET', 'status' );
		$route( '/file', 'POST', 'file', $live + [ 'name' => [ 'type' => 'string', 'default' => '', 'maxLength' => 200 ], 'count' => [ 'type' => 'integer', 'required' => true, 'minimum' => 1, 'maximum' => self::MOST ] ] );
		$route( '/items', 'POST', 'items', $job + [ 'items' => [ 'type' => 'array', 'required' => true, 'maxItems' => self::TOGETHER, 'items' => [ 'type' => 'object' ] ] ] );
		$route( '/market', 'POST', 'market', [
			'firm' => [ 'type' => 'string', 'required' => true, 'enum' => array_keys( Markets::FIRMS ) ],
			'page' => [ 'type' => 'integer', 'default' => 0, 'minimum' => 0, 'maximum' => 19 ],
		] );
		$route( '/shopier', 'POST', 'shopier', [ 'key' => [ 'type' => 'string', 'required' => true, 'maxLength' => 4000 ] ] );
		$route( '/go', 'POST', 'go', $job + $live );
		$route( '/step', 'POST', 'step', $job );
		$route( '/stop', 'POST', 'stop', $job );
		$route( '/undo', 'POST', 'undo', $job );
	}

	/* ------------------------------------------------------------ The round */

	private static function job(): array {
		wp_cache_delete( self::JOB, 'options' );
		return (array) get_option( self::JOB, [] ) + [ 'id' => '', 'from' => '', 'name' => '', 'key' => '', 'live' => true, 'user' => 0, 'state' => '', 'all' => 0, 'piles' => 0, 'pile' => 0, 'at' => 0, 'pages' => 0, 'tried' => 0, 'made' => 0, 'had' => 0, 'draft' => 0, 'bad' => [], 'bare' => 0, 'why' => '', 'when' => 0 ];
	}

	private static function keep( array $change ): array {
		$job = $change + self::job();
		update_option( self::JOB, $job, false );
		return $job;
	}

	private static function moving( array $job ): bool {
		return in_array( $job['state'], [ 'run', 'undo' ], true );
	}

	/** Whether there is work to do; the module is open only for that. */
	public static function linked(): bool {
		return self::moving( self::job() );
	}

	public static function link(): array {
		return [ 'busy' => self::linked() ];
	}

	/** What the panel shows of the round. The key never leaves. */
	private static function shown( array $job ): ?array {
		if ( '' === $job['id'] ) {
			return null;
		}
		$done = $job['made'] + $job['had'] + count( $job['bad'] );
		return array_intersect_key( $job, array_flip( [ 'id', 'from', 'name', 'live', 'state', 'all', 'made', 'had', 'draft', 'bare', 'why', 'when' ] ) ) + [ 'done' => min( $done, $job['all'] ), 'bad' => array_slice( $job['bad'], 0, 50 ), 'missed' => count( $job['bad'] ) ];
	}

	public static function status(): array {
		$catalogs = self::catalogs();
		return [ 'job' => self::shown( self::job() ) ] + ( $catalogs ? [ 'markets' => $catalogs ] : [] );
	}

	/** One at a time; whoever comes second only looks. */
	private static function alone( callable $run ) {
		global $wpdb;
		$lock = 'codela_bring_' . substr( md5( DB_NAME . $wpdb->prefix ), 0, 24 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
			return null;
		}
		try {
			return $run();
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A lock, not data.
		}
	}

	/** A new round takes the place of an old one, never of one that is still going. */
	private static function begin( array $with ) {
		return self::alone( static function () use ( $with ) {
			$old = self::job();
			if ( self::moving( $old ) ) {
				return StoreAppApi::fail( 'bring_busy', 409 );
			}
			self::clear( $old );
			delete_option( self::JOB );
			return self::keep( $with + [ 'id' => strtolower( wp_generate_password( 12, false ) ), 'user' => get_current_user_id(), 'when' => time() ] );
		} ) ?? StoreAppApi::fail( 'bring_busy', 409 );
	}

	private static function clear( array $job ): void {
		for ( $n = $job['pile']; $n < $job['piles']; $n++ ) {
			delete_option( self::PILE . $n );
		}
	}

	private static function answer( $job ) {
		return is_wp_error( $job ) ? $job : [ 'job' => self::shown( $job ) ];
	}

	/** The round this page is about, in one of these states. */
	private static function mine( \WP_REST_Request $request, array $states ) {
		$job = self::job();
		return $job['id'] === $request['job'] && in_array( $job['state'], $states, true ) ? $job : StoreAppApi::fail( 'changed', 409 );
	}

	/* ------------------------------------------------------------ A file */

	public static function file( \WP_REST_Request $request ) {
		return self::answer( self::begin( [ 'from' => 'file', 'name' => sanitize_text_field( $request['name'] ), 'all' => (int) $request['count'], 'live' => (bool) $request['live'], 'state' => 'fill' ] ) );
	}

	public static function items( \WP_REST_Request $request ) {
		return self::alone( static function () use ( $request ) {
			$job = self::mine( $request, [ 'fill' ] );
			if ( is_wp_error( $job ) ) {
				return $job;
			}
			return self::answer( self::pile( $job, array_values( array_filter( array_map( [ self::class, 'clean' ], array_filter( (array) $request['items'], 'is_array' ) ) ) ) ) );
		} ) ?? StoreAppApi::fail( 'changed', 409 );
	}

	private static function pile( array $job, array $items ): array {
		if ( $items && $job['piles'] < self::MOST ) {
			update_option( self::PILE . $job['piles'], $items, false );
			return self::keep( [ 'piles' => $job['piles'] + 1 ] );
		}
		return $job;
	}

	/** A signed-in owner reads only the connected seller's catalog. No job or product exists until confirmation. */
	private static function catalogs(): array {
		if ( StoreAppTeam::duty() || ! current_user_can( StorePanel::CAP ) || ! current_user_can( 'publish_products' ) || 'TRY' !== get_woocommerce_currency() ) {
			return [];
		}
		return Markets::catalogs();
	}

	public static function market( \WP_REST_Request $request ) {
		$firm = $request['firm'];
		if ( ! isset( self::catalogs()[ $firm ] ) ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$number = (int) $request['page'];
		$page = ( Markets::FIRMS[ $firm ][0] )::catalog( $number );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		if ( ! is_array( $page['content'] ?? null ) ) {
			return StoreAppApi::fail( 'market_down', 502 );
		}
		$items = [];
		foreach ( array_filter( $page['content'], 'is_array' ) as $raw ) {
			$one = self::product( $raw, $firm );
			if ( $one ) {
				$items[] = $one;
			}
		}
		return [ 'items' => $items, 'skipped' => count( $page['content'] ) - count( $items ), 'more' => ! empty( $page['content'] ) && $number + 1 < (int) ( $page['totalPages'] ?? 0 ) ];
	}

	/** Trendyol groups variants by content. N11 lists one seller stock code per row. */
	private static function product( array $raw, string $firm ): ?array {
		$ty = 'trendyol' === $firm;
		if ( ! $ty && ( 'N11' === ( $raw['sender'] ?? '' ) || 'active' !== strtolower( (string) ( $raw['status'] ?? '' ) ) ) ) {
			return null;
		}
		$ref = $ty ? ( $raw['contentId'] ?? '' ) : ( $raw['stockCode'] ?? '' );
		if ( ! is_scalar( $ref ) || '' === trim( (string) $ref ) ) {
			return null;
		}
		$photos = $ty ? array_column( (array) ( $raw['images'] ?? [] ), 'url' ) : (array) ( $raw['imageUrls'] ?? [] );
		$photos = array_filter( $photos, static fn( $url ) => is_string( $url ) && str_starts_with( $url, 'https://' ) );
		$options = [];
		$used = [];
		$skus = [];
		foreach ( array_filter( $ty ? (array) ( $raw['variants'] ?? [] ) : [ $raw ], 'is_array' ) as $v ) {
			$barcode = trim( (string) ( $v['barcode'] ?? '' ) );
			$sku = trim( (string) ( $v['stockCode'] ?? '' ) );
			if ( ! empty( $v['archived'] ) || ( $ty && '' === $barcode ) || ( ! $ty && '' === $sku ) ) {
				continue;
			}
			$price = $ty ? (array) ( $v['price'] ?? [] ) : $v;
			$unit = strtoupper( (string) ( $price['currencyType'] ?? $raw['currencyType'] ?? 'TRY' ) );
			$sale = in_array( $unit, [ 'TL', 'TRY' ], true ) ? self::price( $price['salePrice'] ?? '' ) : '';
			$list = self::price( $price['listPrice'] ?? '' );
			$stock = $ty ? ( $v['stock']['quantity'] ?? null ) : ( $v['quantity'] ?? null );
			$size = '';
			$color = '';
			$attrs = array_merge( (array) ( $raw['attributes'] ?? [] ), (array) ( $v['attributes'] ?? [] ) );
			foreach ( array_filter( $attrs, 'is_array' ) as $attribute ) {
				$name = mb_strtolower( trim( (string) ( $attribute['attributeName'] ?? '' ) ) );
				$value = sanitize_text_field( $attribute['attributeValue'] ?? '' );
				if ( in_array( $name, [ 'beden', 'numara', 'size' ], true ) ) {
					$size = $value;
				} elseif ( in_array( $name, [ 'renk', 'color' ], true ) ) {
					$color = $value;
				}
			}
			$combination = mb_strtolower( $size . '|' . $color );
			// Never silently drop two indistinguishable variants or assign the same SKU twice.
			if ( isset( $used[ $combination ] ) || count( $options ) >= self::OPTIONS ) {
				return null;
			}
			$used[ $combination ] = true;
			$sku = '' !== $sku && ! isset( $skus[ $sku ] ) ? $sku : $barcode;
			if ( isset( $skus[ $sku ] ) ) {
				return null;
			}
			$skus[ $sku ] = true;
			$options[] = [
				'sku' => $sku, 'code' => ctype_digit( $barcode ) ? $barcode : '', 'size' => $size, 'color' => $color,
				'stock' => is_numeric( $stock ) ? (string) max( 0, (int) $stock ) : '0',
				'price' => '' !== $sale && (float) $list > (float) $sale ? $list : $sale, 'sale' => $sale,
			];
		}
		$item = self::clean( [
			'ref' => $firm . '-' . $ref, 'name' => $raw['title'] ?? '', 'about' => $raw['description'] ?? '',
			'sorts' => $ty ? [ $raw['category']['name'] ?? '' ] : [], 'photos' => $photos, 'options' => $options,
		] );
		return $item && count( $item['options'] ) === count( $options ) ? $item : null;
	}

	/* ------------------------------------------------------------ Shopier */

	/** Looks into the shop at Shopier; nothing comes yet. */
	public static function shopier( \WP_REST_Request $request ) {
		$key = trim( (string) $request['key'] );
		if ( ! preg_match( '/^[\w.~+\/=-]{20,4000}$/D', $key ) ) {
			return StoreAppApi::fail( 'bring_key', 422 );
		}
		$page = Firms\Shopier::page( $key, 1 );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		if ( ! $page['items'] ) {
			return StoreAppApi::fail( 'bring_none', 409 );
		}
		$sealed = codela_encrypt_secret( $key );
		if ( ! codela_secret_is_encrypted( $sealed ) ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		$job = self::begin( [ 'from' => 'shopier', 'name' => 'Shopier', 'key' => $sealed, 'all' => min( self::MOST, $page['all'] ), 'state' => 'ready' ] );
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$items = array_values( array_filter( array_map( [ self::class, 'clean' ], $page['items'] ) ) );
		return self::answer( $job ) + [ 'first' => array_map( static fn( $one ) => [ 'name' => $one['name'], 'photo' => $one['photos'][0] ?? '', 'price' => $one['options'][0]['sale'] ?: $one['options'][0]['price'], 'many' => count( $one['options'] ) ], array_slice( $items, 0, 20 ) ) ];
	}

	/** The next page of the shop becomes a pile. @return array|\WP_Error|null null: there are no more. */
	private static function fetch( array $job ) {
		if ( 'shopier' !== $job['from'] || $job['pages'] * Firms\Shopier::PAGE >= $job['all'] ) {
			return null;
		}
		$page = Firms\Shopier::page( codela_decrypt_secret( $job['key'] ), $job['pages'] + 1 );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		if ( ! $page['seen'] ) {
			return null;
		}
		self::keep( [ 'pages' => $job['pages'] + 1 ] );
		return self::pile( self::job(), array_values( array_filter( array_map( [ self::class, 'clean' ], $page['items'] ) ) ) );
	}

	/* ------------------------------------------------------------ Going */

	public static function go( \WP_REST_Request $request ) {
		return self::alone( static function () use ( $request ) {
			$job = self::mine( $request, [ 'fill', 'ready' ] );
			if ( is_wp_error( $job ) ) {
				return $job;
			}
			if ( 'file' === $job['from'] && ! $job['piles'] ) {
				return StoreAppApi::fail( 'bring_none', 409 );
			}
			return self::answer( self::start( [ 'live' => (bool) $request['live'], 'state' => 'run' ] ) );
		} ) ?? StoreAppApi::fail( 'changed', 409 );
	}

	private static function start( array $change ): array {
		$job = self::keep( $change );
		StoreAppConnections::open( 'product-import' );
		wp_clear_scheduled_hook( self::LATER );
		wp_schedule_single_event( time() + 30, self::LATER );
		return $job;
	}

	/** The page is open: it does some of the work itself and hears how far it is. */
	public static function step( \WP_REST_Request $request ): array {
		self::alone( static fn() => self::work( 6 ) );
		return self::status();
	}

	public static function later(): void {
		wp_clear_scheduled_hook( self::LATER );
		if ( self::linked() ) {
			// Should this run die, the next one is already planned.
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::LATER );
			self::alone( static fn() => self::work( 25 ) );
		}
	}

	private static function work( int $seconds ): void {
		$end = microtime( true ) + $seconds;
		$who = get_current_user_id();
		$job = self::job();
		wp_set_current_user( (int) $job['user'] );
		wc_set_time_limit( 120 );
		do {
			$job  = self::job();
			$more = 'run' === $job['state'] ? self::next( $job ) : ( 'undo' === $job['state'] && self::back( $job ) );
		} while ( $more && microtime( true ) < $end );
		wp_set_current_user( $who );
	}

	/** One product. @return bool Whether there may be another. */
	private static function next( array $job ): bool {
		if ( $job['pile'] >= $job['piles'] ) {
			$page = self::fetch( $job );
			if ( is_wp_error( $page ) ) {
				if ( 'bring_down' === $page->get_error_message() ) {
					// Asked too often, or nobody home: a little later.
					self::keep( [ 'why' => 'down' ] );
					return false;
				}
				self::finish( [ 'why' => 'key' ] );
				return false;
			}
			if ( null === $page ) {
				self::finish();
				return false;
			}
			'' === $job['why'] || self::keep( [ 'why' => '' ] );
			return true;
		}
		$pile = get_option( self::PILE . $job['pile'] );
		$item = is_array( $pile ) ? $pile[ $job['at'] ] ?? null : null;
		if ( ! $item ) {
			delete_option( self::PILE . $job['pile'] );
			self::keep( [ 'pile' => $job['pile'] + 1, 'at' => 0, 'tried' => 0 ] );
			return true;
		}
		if ( $job['tried'] > 1 ) {
			// Whatever it is about this one, it has stopped the work twice.
			self::keep( [ 'at' => $job['at'] + 1, 'tried' => 0, 'bad' => [ ...$job['bad'], [ 'name' => $item['name'], 'why' => 'broke' ] ] ] );
			return true;
		}
		self::keep( [ 'tried' => $job['tried'] + 1 ] );
		$said = self::make( $item, $job );
		$job  = self::job();
		self::keep( [ 'at' => $job['at'] + 1, 'tried' => 0 ] + match ( true ) {
			'had' === $said       => [ 'had' => $job['had'] + 1 ],
			is_wp_error( $said ) => [ 'bad' => [ ...$job['bad'], [ 'name' => $item['name'], 'why' => $said->get_error_message() ] ] ],
			default               => [ 'made' => $job['made'] + 1, 'draft' => $job['draft'] + (int) $said['draft'], 'bare' => $job['bare'] + (int) $said['bare'] ],
		} );
		return true;
	}

	private static function finish( array $with = [] ): void {
		self::clear( self::job() );
		self::keep( $with + [ 'state' => 'done', 'key' => '', 'pile' => 0, 'piles' => 0, 'at' => 0, 'why' => '' ] );
		wp_clear_scheduled_hook( self::LATER );
		StoreAppConnections::close( 'product-import' );
	}

	/** Enough: what has come stays. */
	public static function stop( \WP_REST_Request $request ) {
		for ( $n = 0; $n < 40; $n++ ) {
			$said = self::alone( static function () use ( $request ) {
				$job = self::mine( $request, [ 'fill', 'ready', 'run' ] );
				if ( is_wp_error( $job ) ) {
					return $job;
				}
				self::finish();
				if ( 'run' !== $job['state'] ) {
					delete_option( self::JOB );
				}
				return self::status();
			} );
			if ( null !== $said ) {
				return $said;
			}
			usleep( 250000 );
		}
		return StoreAppApi::fail( 'changed', 409 );
	}

	/* ------------------------------------------------------------ Taking it back */

	public static function undo( \WP_REST_Request $request ) {
		return self::alone( static function () use ( $request ) {
			$job = self::mine( $request, [ 'done' ] );
			return is_wp_error( $job ) ? $job : self::answer( self::start( [ 'state' => 'undo', 'all' => $job['made'], 'made' => 0, 'had' => 0, 'bad' => [], 'draft' => 0, 'bare' => 0 ] ) );
		} ) ?? StoreAppApi::fail( 'changed', 409 );
	}

	/** Ten products of this round into the bin; one that has been sold since stays. */
	private static function back( array $job ): bool {
		$ids = get_posts( [ 'post_type' => 'product', 'post_status' => [ 'publish', 'draft', 'pending', 'private' ], 'numberposts' => 10, 'fields' => 'ids', 'meta_key' => self::ROUND, 'meta_value' => $job['id'] ] ); // phpcs:ignore WordPress.DB.SlowDBQuery -- Only while a round is taken back.
		foreach ( $ids as $id ) {
			delete_post_meta( $id, self::ROUND );
			if ( ! (int) get_post_meta( $id, 'total_sales', true ) ) {
				wp_trash_post( $id );
				self::keep( [ 'made' => self::job()['made'] + 1 ] );
			}
		}
		if ( ! $ids ) {
			self::finish( [ 'state' => 'undone' ] );
		}
		return (bool) $ids;
	}

	/* ------------------------------------------------------------ One product */

	private static function price( $value ): string {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		return preg_match( '/^\d{1,9}(\.\d{1,4})?$/D', $value ) && (float) $value > 0 ? wc_format_decimal( $value, wc_get_price_decimals() ) : '';
	}

	/** Only what a product can hold, whoever has sent it. */
	private static function clean( array $raw ): ?array {
		$text = static fn( $value, int $most ): string => is_scalar( $value ) ? mb_substr( trim( sanitize_text_field( (string) $value ) ), 0, $most ) : '';
		$name = StoreAppApi::text( $text( $raw['name'] ?? '', 200 ) );
		if ( '' === $name ) {
			return null;
		}
		$url     = static fn( $value ): string => is_string( $value ) && strlen( $value ) < 2000 && preg_match( '~^https?://~i', trim( $value ) ) ? esc_url_raw( trim( $value ), [ 'http', 'https' ] ) : '';
		$options = [];
		foreach ( array_slice( array_filter( (array) ( $raw['options'] ?? [] ), 'is_array' ), 0, self::OPTIONS ) as $one ) {
			$price = self::price( $one['price'] ?? '' );
			$sale  = self::price( $one['sale'] ?? '' );
			$price = '' === $price ? $sale : $price;
			$size  = StoreAppOptions::tidy( $text( $one['size'] ?? '', 30 ) );
			$color = StoreAppOptions::tidy( $text( $one['color'] ?? '', 30 ) );
			$stock = $text( $one['stock'] ?? '', 12 );
			$options[ mb_strtolower( strtr( "$size|$color", [ 'I' => 'ı', 'İ' => 'i' ] ) ) ] ??= [
				'size'  => $size,
				'color' => $color,
				'price' => $price,
				'sale'  => '' !== $sale && (float) $sale < (float) $price ? $sale : '',
				'stock' => preg_match( '/^-?\d{1,8}$/D', $stock ) ? (string) max( 0, (int) $stock ) : '',
				'sku'   => $text( $one['sku'] ?? '', 100 ),
				'code'  => preg_match( '/^\d{8,14}$/D', $code = (string) preg_replace( '/\D/', '', $text( $one['code'] ?? '', 40 ) ) ) ? $code : '',
				'photo' => $url( $one['photo'] ?? '' ),
			];
		}
		return $options ? [
			'ref'     => $text( $raw['ref'] ?? '', 120 ),
			'name'    => $name,
			'about'   => is_scalar( $raw['about'] ?? '' ) ? wp_kses_post( mb_substr( (string) ( $raw['about'] ?? '' ), 0, 20000 ) ) : '',
			'photos'  => array_slice( array_values( array_unique( array_filter( array_map( $url, (array) ( $raw['photos'] ?? [] ) ) ) ) ), 0, self::PHOTOS ),
			'sorts'   => array_slice( array_filter( array_map( static fn( $one ) => $text( $one, 200 ), (array) ( $raw['sorts'] ?? [] ) ) ), 0, 3 ),
			'virtual' => ! empty( $raw['virtual'] ),
			'options' => array_values( $options ),
		] : null;
	}

	/** Whether the shop has it already. */
	private static function known( array $item, string $from ): bool {
		global $wpdb;
		$there = static fn( string $sql, ...$with ): bool => (bool) $wpdb->get_var( $wpdb->prepare( $sql, ...$with ) ); // phpcs:ignore WordPress.DB -- One product looked up by what identifies it.
		$alive = "JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type IN ( 'product', 'product_variation' ) AND p.post_status NOT IN ( 'trash', 'auto-draft' ) LEFT JOIN {$wpdb->posts} o ON o.ID = p.post_parent AND p.post_type = 'product_variation' WHERE COALESCE( o.post_status, '' ) <> 'trash'";
		if ( '' !== $item['ref'] && $there( "SELECT p.ID FROM {$wpdb->postmeta} m $alive AND m.meta_key = %s AND m.meta_value = %s LIMIT 1", self::FROM, $from . ':' . $item['ref'] ) ) {
			return true;
		}
		$codes = 0;
		foreach ( $item['options'] as $one ) {
			foreach ( array_filter( [ '_sku' => $one['sku'], '_global_unique_id' => $one['code'] ] ) as $kind => $code ) {
				++$codes;
				if ( $there( "SELECT p.ID FROM {$wpdb->postmeta} m $alive AND m.meta_key = %s AND m.meta_value = %s LIMIT 1", $kind, $code ) ) {
					return true;
				}
			}
		}
		// The same name says it is the same thing only when no code tells them apart.
		return ! $codes && $there( "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN ( '_sku', '_global_unique_id' ) AND m.meta_value <> '' WHERE p.post_type = 'product' AND p.post_status NOT IN ( 'trash', 'auto-draft' ) AND p.post_title IN ( %s, %s ) AND m.meta_id IS NULL LIMIT 1", $item['name'], esc_html( $item['name'] ) );
	}

	/** @return string|array|\WP_Error 'had', what was made (draft, bare), or why it could not be. */
	private static function make( array $item, array $job ) {
		if ( self::known( $item, $job['from'] ) ) {
			return 'had';
		}
		$many  = 1 < count( $item['options'] ) || '' !== $item['options'][0]['size'] . $item['options'][0]['color'];
		$ready = ! array_filter( $item['options'], static fn( $one ) => '' === $one['price'] );
		$live  = $job['live'] && $ready && current_user_can( 'publish_products' );
		$plain = trim( StoreAppApi::text( wp_strip_all_tags( $item['about'] ) ) );
		$short = mb_strlen( $plain ) <= 800;
		$until = microtime( true ) + 25;
		$shots = [];
		foreach ( $item['photos'] as $url ) {
			$shots[ $url ] = microtime( true ) < $until ? self::photo( $url, $item['name'] ) : 0;
		}
		$found   = array_values( array_filter( $shots ) );
		$product = $many ? new \WC_Product_Variable() : new \WC_Product_Simple();
		$product->set_name( $item['name'] );
		$product->set_status( 'draft' );
		$product->set_short_description( $short ? $item['about'] : wp_trim_words( $plain, 40 ) );
		$product->set_description( $short ? '' : $item['about'] );
		$product->set_category_ids( array_values( array_filter( array_map( [ self::class, 'sort' ], $item['sorts'] ) ) ) );
		$product->set_image_id( $found[0] ?? 0 );
		$product->set_gallery_image_ids( array_slice( $found, 1 ) );
		$product->update_meta_data( self::ROUND, $job['id'] );
		if ( '' !== $item['ref'] ) {
			$product->update_meta_data( self::FROM, $job['from'] . ':' . $item['ref'] );
		}
		if ( ! $many ) {
			$product->set_virtual( $item['virtual'] );
			self::fill( $product, $item['options'][0] );
		}
		$id = $product->save();
		if ( ! $id ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		if ( $many ) {
			StoreAppOptions::bring( $id, $item['options'], static function ( \WC_Product_Variation $one, array $option ) use ( $item, &$shots, $until ) {
				$one->set_virtual( $item['virtual'] );
				self::fill( $one, $option );
				$url = $option['photo'];
				if ( '' !== $url && $url !== ( $item['photos'][0] ?? '' ) ) {
					$shots[ $url ] ??= microtime( true ) < $until ? self::photo( $url, $item['name'] ) : 0;
					$one->set_image_id( $shots[ $url ] );
				}
			} );
		}
		if ( $live ) {
			$product = wc_get_product( $id );
			$product->set_status( 'publish' );
			$product->save();
		}
		return [ 'draft' => ! $live, 'bare' => $item['photos'] && ! $found ];
	}

	private static function fill( \WC_Product $product, array $option ): void {
		$product->set_regular_price( $option['price'] );
		$product->set_sale_price( $option['sale'] );
		StoreAppApi::set_stock( $product, $option['stock'] );
		foreach ( array_filter( [ 'set_sku' => $option['sku'], 'set_global_unique_id' => $option['code'] ] ) as $set => $code ) {
			try {
				method_exists( $product, $set ) && $product->$set( $code );
			} catch ( \WC_Data_Exception $error ) {
				// The code belongs to another product: this one goes without.
				continue;
			}
		}
	}

	/** "Giyim > Elbise": each step in the one before it, made when it is missing. */
	private static function sort( string $path ): int {
		$id = 0;
		foreach ( array_slice( array_filter( array_map( 'trim', explode( '>', StoreAppApi::text( $path ) ) ), 'strlen' ), 0, 4 ) as $name ) {
			$found = term_exists( $name, 'product_cat', $id ) ?: ( current_user_can( 'manage_product_terms' ) ? wp_insert_term( $name, 'product_cat', [ 'parent' => $id ] ) : 0 );
			if ( ! is_array( $found ) ) {
				break;
			}
			$id = (int) $found['term_id'];
		}
		return $id;
	}

	/** A picture from elsewhere into the shop's own library; 0 when it cannot be had. Addresses inside the server's own network are refused by WordPress. */
	private static function photo( string $url, string $name ): int {
		$mark = md5( $url );
		$had  = get_posts( [ 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => self::PHOTO, 'meta_value' => $mark ] ); // phpcs:ignore WordPress.DB.SlowDBQuery -- Once for each picture that is brought.
		if ( $had ) {
			return (int) $had[0];
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$file   = wp_tempnam( $mark );
		$answer = wp_safe_remote_get( $url, [ 'timeout' => 12, 'stream' => true, 'filename' => $file, 'limit_response_size' => self::ROOM + 1, 'user-agent' => 'Codela/' . CODELA_VERSION, 'codela' => 'bring', 'headers' => [ 'Accept' => 'image/webp,image/jpeg,image/png,image/*;q=0.8' ] ] );
		$kind   = 200 === wp_remote_retrieve_response_code( $answer ) && filesize( $file ) <= self::ROOM ? self::TYPES[ (string) wp_get_image_mime( $file ) ] ?? '' : '';
		$id     = $kind ? media_handle_sideload( [ 'name' => ( sanitize_file_name( remove_accents( mb_substr( $name, 0, 60 ) ) ) ?: 'urun' ) . '.' . $kind, 'tmp_name' => $file ], 0, $name, [ 'test_form' => false, 'mimes' => [ 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' ] ] ) : 0;
		file_exists( $file ) && wp_delete_file( $file );
		if ( ! $id || is_wp_error( $id ) ) {
			return 0;
		}
		update_post_meta( $id, self::PHOTO, $mark );
		update_post_meta( $id, '_wp_attachment_image_alt', $name );
		return $id;
	}
}
