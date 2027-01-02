<?php
/**
 * The stores Codela looks after: who owns each one, where it lives and when its
 * hosting and domain are renewed. Kept as private records of this site.
 */

namespace Codela\Merkez;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StorePanel;

defined( 'ABSPATH' ) || exit;

final class Shops {

	public const TYPE   = 'cdl_shop';
	private const OWNER = '_cdl_shop_owner';
	private const DATA  = '_cdl_shop_data';
	private const CHECK = '_cdl_shop_check';
	/** Where a store stands: being set up, open to buyers, or at rest. */
	public const STAGES = [ 'building', 'open', 'resting' ];

	public static function register(): void {
		self::private_type( self::TYPE );
	}

	/** Reached only through this module: no address, no admin screen, no REST, not found by search. */
	public static function private_type( string $type ): void {
		register_post_type( $type, [
			'public'              => false,
			'publicly_queryable'  => false,
			'show_ui'             => false,
			'show_in_rest'        => false,
			'exclude_from_search' => true,
			'can_export'          => false,
			'rewrite'             => false,
			'query_var'           => false,
			'supports'            => [ 'title' ],
			'capabilities'        => array_fill_keys( [ 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'create_posts', 'delete_posts' ], 'manage_options' ),
			'map_meta_cap'        => false,
		] );
	}

	/** The store, if this person may see it. */
	public static function get( int $id ): ?\WP_Post {
		$shop = get_post( $id );
		if ( ! $shop || self::TYPE !== $shop->post_type || 'publish' !== $shop->post_status ) {
			return null;
		}
		return Plugin::team() || get_current_user_id() && self::owner( $id ) === get_current_user_id() ? $shop : null;
	}

	public static function owner( int $id ): int {
		return (int) get_post_meta( $id, self::OWNER, true );
	}

	/** Every store for the team, their own for a customer. Newest first. */
	public static function all(): array {
		$query = [ 'post_type' => self::TYPE, 'post_status' => 'publish', 'numberposts' => 500, 'orderby' => 'date', 'order' => 'DESC' ];
		if ( ! Plugin::team() ) {
			if ( ! get_current_user_id() ) {
				return [];
			}
			$query['meta_query'] = [ [ 'key' => self::OWNER, 'value' => get_current_user_id(), 'type' => 'NUMERIC' ] ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}
		return get_posts( $query );
	}

	/** Has this person something to see in Nokta: the team, and whoever has a site. */
	public static function at_home( \WP_User $user ): bool {
		return user_can( $user, 'manage_options' ) || $user->ID && get_posts( [ 'post_type' => self::TYPE, 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'meta_query' => [ [ 'key' => self::OWNER, 'value' => $user->ID, 'type' => 'NUMERIC' ] ] ] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	}

	public static function data( int $id ): array {
		$data = get_post_meta( $id, self::DATA, true );
		$data = is_array( $data ) ? $data : [];
		$none = [ 'firm' => '', 'renew' => '', 'cost' => '', 'account' => '' ];
		return [
			'address' => (string) ( $data['address'] ?? '' ),
			'stage'   => in_array( $data['stage'] ?? '', self::STAGES, true ) ? $data['stage'] : 'building',
			'hosting' => (array) ( $data['hosting'] ?? [] ) + $none + [ 'plan' => '', 'backup' => '' ],
			'domain'  => (array) ( $data['domain'] ?? [] ) + $none + [ 'holder' => '' ],
			// It offers a service and sells nothing. Of the site, not of its owner: one person may have both.
			'service' => ! empty( $data['service'] ),
			// A shop its owner asked us for (Trials::may_ask()).
			'asked'   => ! empty( $data['asked'] ),
			// When the owner brought it here themselves (class-links.php). Once we look after its hosting it is a store like the others.
			'linked'  => '' === (string) ( $data['hosting']['firm'] ?? '' ) ? (int) ( $data['linked'] ?? 0 ) : 0,
		];
	}

	/** What a list needs to know about a store. */
	public static function row( \WP_Post $shop ): array {
		$data = self::data( $shop->ID );
		return [
			'id'      => $shop->ID,
			'name'    => StoreAppApi::text( $shop->post_title ),
			'address' => $data['address'],
			'stage'   => $data['stage'],
			'linked'  => (bool) $data['linked'],
			'service' => $data['service'],
			'asked'   => $data['asked'],
			'renew'   => self::soon( $data ),
			'check'   => self::last_check( $shop->ID, $data['address'] ),
			'trial'   => Trials::row( $shop->ID ),
		];
	}

	/** The renewal that is due within thirty days, or already passed. */
	private static function soon( array $data ): ?array {
		$found = null;
		foreach ( [ 'hosting', 'domain' ] as $what ) {
			$date = $data[ $what ]['renew'];
			if ( '' === $date || 'resting' === $data['stage'] ) {
				continue;
			}
			$days = (int) round( ( strtotime( $date . ' UTC' ) - strtotime( wp_date( 'Y-m-d' ) . ' UTC' ) ) / DAY_IN_SECONDS );
			if ( $days <= 30 && ( ! $found || $days < $found['days'] ) ) {
				$found = [ 'what' => $what, 'days' => $days ];
			}
		}
		return $found;
	}

	public static function detail( \WP_Post $shop ): array {
		$data  = self::data( $shop->ID );
		$owner = get_userdata( self::owner( $shop->ID ) );
		return self::row( $shop ) + [
			'hosting' => $data['hosting'],
			'domain'  => $data['domain'],
			'owner'   => $owner ? [ 'name' => $owner->display_name, 'email' => $owner->user_email ] : null,
			'talks'   => Talks::rows( [ 'shop' => $shop->ID, 'fresh' => true ] ),
		] + Care::row( $shop->ID );
	}

	/* ------------------------------------------------------------ Writing, by the team only */

	/** "https://www.Ayse.com/urunler" => "ayse.com"; false when it is not an address. */
	public static function host( string $raw ) {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}
		$host = wp_parse_url( str_contains( $raw, '://' ) ? $raw : 'https://' . $raw, PHP_URL_HOST );
		$host = is_string( $host ) ? (string) preg_replace( '/^www\./', '', mb_strtolower( $host ) ) : '';
		if ( function_exists( 'idn_to_ascii' ) && preg_match( '/[^\x20-\x7e]/', $host ) ) {
			$host = (string) idn_to_ascii( $host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 );
		}
		return preg_match( '/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/', $host ) ? $host : false;
	}

	private static function day( string $raw ) {
		$raw = trim( $raw );
		$day = '' === $raw ? null : \DateTimeImmutable::createFromFormat( '!Y-m-d', $raw );
		return '' === $raw ? '' : ( $day && $day->format( 'Y-m-d' ) === $raw ? $raw : false );
	}

	/** Puts the sent fields into the record, or says which one is wrong. */
	private static function fill( array $data, \WP_REST_Request $request ) {
		if ( null !== $request['address'] ) {
			$host = self::host( (string) $request['address'] );
			if ( false === $host ) {
				return StoreAppApi::fail( 'address' );
			}
			$data['address'] = $host;
		}
		if ( null !== $request['stage'] ) {
			$data['stage'] = (string) $request['stage'];
		}
		if ( null !== $request['service'] ) {
			$data['service'] = (bool) $request['service'];
		}
		foreach ( [ 'hosting' => 'plan', 'domain' => 'holder' ] as $part => $own ) {
			$sent = $request[ $part ];
			if ( ! is_array( $sent ) ) {
				continue;
			}
			foreach ( [ 'firm', $own ] as $name ) {
				if ( isset( $sent[ $name ] ) ) {
					$data[ $part ][ $name ] = mb_substr( sanitize_text_field( (string) $sent[ $name ] ), 0, 120 );
				}
			}
			if ( 'hosting' === $part && isset( $sent['backup'] ) ) {
				$data[ $part ]['backup'] = in_array( $sent['backup'], [ 'day', 'week' ], true ) ? $sent['backup'] : '';
			}
			if ( isset( $sent['renew'] ) ) {
				$day = self::day( (string) $sent['renew'] );
				if ( false === $day ) {
					return StoreAppApi::fail( 'day' );
				}
				$data[ $part ]['renew'] = $day;
			}
			if ( isset( $sent['cost'] ) ) {
				$cost = StorePanel::parse_price( (string) $sent['cost'] );
				if ( null === $cost ) {
					return StoreAppApi::fail( 'price' );
				}
				$data[ $part ]['cost'] = $cost;
			}
			if ( isset( $sent['account'] ) ) {
				$url = trim( (string) $sent['account'] );
				$url = '' === $url ? '' : esc_url_raw( str_contains( $url, '://' ) ? $url : 'https://' . $url, [ 'https' ] );
				if ( '' !== trim( (string) $sent['account'] ) && ( '' === $url || ! self::host( $url ) ) ) {
					return StoreAppApi::fail( 'link' );
				}
				$data[ $part ]['account'] = $url;
			}
		}
		return $data;
	}

	/** The member behind an e-mail. With $open a membership is made for someone who has none. */
	private static function member( string $email, string $name, bool $open ) {
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return StoreAppApi::fail( 'email' );
		}
		$user = get_user_by( 'email', $email );
		if ( $user ) {
			return $user->ID;
		}
		if ( ! $open ) {
			return StoreAppApi::fail( 'nomember', 409 );
		}
		if ( '' === $name ) {
			return StoreAppApi::fail( 'person' );
		}
		// WooCommerce writes to the new member with a link to choose a password; nobody else ever knows one.
		$own = static fn(): string => 'yes';
		add_filter( 'pre_option_woocommerce_registration_generate_password', $own );
		add_filter( 'pre_option_woocommerce_registration_generate_username', $own );
		$id = wc_create_new_customer( $email, '', '', [ 'first_name' => $name, 'display_name' => $name ] );
		remove_filter( 'pre_option_woocommerce_registration_generate_password', $own );
		remove_filter( 'pre_option_woocommerce_registration_generate_username', $own );
		return is_wp_error( $id ) ? StoreAppApi::fail( 'member' ) : (int) $id;
	}

	/** A member's new store, without an address or a hosting of its own yet. */
	public static function add( string $name, int $owner, array $data = [] ): int {
		$id = wp_insert_post( wp_slash( [ 'post_type' => self::TYPE, 'post_status' => 'publish', 'post_title' => $name ] ), true );
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( $id->get_error_message() );
		}
		update_post_meta( $id, self::DATA, wp_slash( $data + self::data( 0 ) ) );
		update_post_meta( $id, self::OWNER, $owner );
		return $id;
	}

	/** Asked for by its owner and not begun yet: no address, nobody looking after it. */
	public static function wished( int $id ): bool {
		$data = self::data( $id );
		return ( $data['service'] || $data['asked'] ) && 'building' === $data['stage'] && '' === $data['address'] . $data['hosting']['firm'] . $data['domain']['firm'] && ! Trials::of( $id );
	}

	/**
	 * A member who offers a service has nothing to try: the team is asked for an offer, and the record waits for the site.
	 * While members cannot open a store, a shop is asked for in the same way. $design is what they chose on the way in.
	 *
	 * @return \WP_Post|\WP_Error
	 */
	public static function ask( string $name, string $design = '' ) {
		global $wpdb;
		$name = trim( mb_substr( sanitize_text_field( $name ), 0, 60 ) );
		if ( '' === $name ) {
			return StoreAppApi::fail( 'store' );
		}
		$lock = $wpdb->prefix . 'codela_trial';
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 25)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return StoreAppApi::fail( 'busy', 409 );
		}
		try {
			if ( ! Trials::may_ask() || ! Mail::known() ) {
				return StoreAppApi::fail( Trials::may_ask() ? 'mail' : 'closed', 409 );
			}
			Terms::accept();
			$like  = Designs::named( $design );
			$goods = isset( Designs::index()[ $design ]['kind'] );
			$shop = get_post( self::add( $name, get_current_user_id(), $goods ? [ 'asked' => true ] : [ 'service' => true ] ) );
			$talk = Talks::open( $shop, get_current_user_id(), 'other', ( $goods ? 'Mağaza istiyorum: ' : 'Hizmet veren bir site istiyorum: ' ) . $name . ( '' === $like ? '' : "\nSeçtiğim tasarım: " . $like ) );
			if ( is_wp_error( $talk ) ) {
				wp_delete_post( $shop->ID, true );
				return $talk;
			}
			return $shop;
		} catch ( \RuntimeException $error ) {
			codela_log( 'merkez', 'ask_failed', null, [ 'what' => 'teklif isteği kaydedilemedi', 'error' => $error->getMessage() ] );
			return StoreAppApi::fail( 'failed', 500 );
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/** A site its owner proved to be theirs: open, at that address. */
	public static function link( int $id, string $address, ?bool $service = null ): void {
		update_post_meta( $id, self::DATA, wp_slash( ( null === $service ? [] : [ 'service' => $service ] ) + [ 'address' => $address, 'stage' => 'open', 'linked' => time() ] + self::data( $id ) ) );
	}

	/** @return \WP_Post|\WP_Error */
	public static function save( ?\WP_Post $shop, \WP_REST_Request $request ) {
		$name = null === $request['name'] ? null : trim( sanitize_text_field( (string) $request['name'] ) );
		if ( '' === $name || ! $shop && null === $name ) {
			return StoreAppApi::fail( 'store' );
		}
		$data = self::fill( $shop ? self::data( $shop->ID ) : self::data( 0 ), $request );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$owner = null;
		if ( ! $shop || null !== $request['email'] ) {
			$owner = self::member( (string) $request['email'], trim( sanitize_text_field( (string) $request['person'] ) ), (bool) $request['open'] );
			if ( is_wp_error( $owner ) ) {
				return $owner;
			}
		}
		$post = [ 'post_type' => self::TYPE, 'post_status' => 'publish' ] + ( $shop ? [ 'ID' => $shop->ID ] : [] ) + ( null === $name ? [ 'post_title' => $shop->post_title ] : [ 'post_title' => $name ] );
		$id   = wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		update_post_meta( $id, self::DATA, wp_slash( $data ) );
		if ( null !== $owner ) {
			update_post_meta( $id, self::OWNER, $owner );
		}
		return get_post( $id );
	}

	/* ------------------------------------------------------------ Is the store open? */

	private static function last_check( int $id, string $address ): ?array {
		$check = get_post_meta( $id, self::CHECK, true );
		return is_array( $check ) && '' !== $address && ( $check['address'] ?? '' ) === $address ? $check : null;
	}

	/** Opens the store's front page as a visitor would and writes down what came back. */
	public static function check( int $id, bool $now = false ): ?array {
		$address = self::data( $id )['address'];
		if ( '' === $address ) {
			return null;
		}
		$last = self::last_check( $id, $address );
		if ( $last && ! $now && time() - $last['at'] < MINUTE_IN_SECONDS ) {
			return $last;
		}
		$start  = microtime( true );
		$answer = wp_safe_remote_get( 'https://' . $address . '/', [ 'timeout' => 10, 'redirection' => 3, 'limit_response_size' => 65536, 'user-agent' => Plugin::NAME . '; ' . home_url( '/' ) ] );
		$code   = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
		$check  = [
			'address' => $address,
			'at'      => time(),
			'ok'      => $code >= 200 && $code < 400,
			'ms'      => (int) round( ( microtime( true ) - $start ) * 1000 ),
			'until'   => $code ? self::certificate( $address ) : 0,
		];
		if ( ! $check['ok'] ) {
			$check['since'] = $last && ! $last['ok'] ? ( $last['since'] ?? $last['at'] ) : time();
		}
		update_post_meta( $id, self::CHECK, $check );
		return $check;
	}

	/** When the store's security certificate ends; 0 when it could not be read. */
	private static function certificate( string $address ): int {
		$context = stream_context_create( [ 'ssl' => [ 'capture_peer_cert' => true, 'SNI_enabled' => true, 'peer_name' => $address, 'cafile' => ABSPATH . WPINC . '/certificates/ca-bundle.crt' ] ] );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A store that does not answer is the finding, not a warning.
		$socket = @stream_socket_client( 'ssl://' . $address . ':443', $number, $text, 6, STREAM_CLIENT_CONNECT, $context );
		if ( ! $socket ) {
			return 0;
		}
		$parts = openssl_x509_parse( stream_context_get_params( $socket )['options']['ssl']['peer_certificate'] );
		fclose( $socket ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return (int) ( $parts['validTo_time_t'] ?? 0 );
	}
}
