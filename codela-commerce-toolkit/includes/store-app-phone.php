<?php
/**
 * News on the owner's phone: a new order, a transfer that was reported, a customer who wrote.
 *
 * Web Push (RFC 8030, 8291, 8292). The browser of a phone that said yes gives an address of its own
 * push service (Apple, Google, Mozilla or Microsoft); the store sends there, sealed for that phone
 * alone, so the service in between cannot read it. What is sent carries no customer's name: it is
 * shown on a locked screen.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppPhone {

	/** The store's own key pair for push services; the private half is kept sealed. */
	private const KEYS   = 'codela_panel_push_keys';
	private const PHONES = '_codela_panel_phones';
	private const TOLD   = '_codela_panel_told';
	private const JOB    = 'codela_panel_push';
	private const GROUP  = 'codela-panel';
	private const MOST   = 6;
	private const NAMES  = [ 'iphone', 'ipad', 'android', 'computer' ];
	/** The only places a phone's address may lead to: the server is never sent to an address someone made up. */
	private const SERVICES = '/^(fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|(?:[a-z0-9-]+\.)*push\.apple\.com|(?:[a-z0-9-]+\.)*notify\.windows\.com)$/';

	/** @var array<string,array{string,int}> What happened in this request. */
	private static array $news = [];

	public static function boot(): void {
		add_action( 'woocommerce_new_order', static fn( $id, $order = null ) => self::order( $order instanceof \WC_Order ? $order : wc_get_order( $id ) ), 20, 2 );
		add_action( 'woocommerce_order_status_changed', static fn( $id, $from, $to, $order = null ) => self::order( $order instanceof \WC_Order ? $order : wc_get_order( $id ) ), 20, 4 );
		add_action( 'codela_store_app_news', [ self::class, 'news' ], 10, 2 );
		add_action( self::JOB, [ self::class, 'send' ], 10, 3 );
		// Someone who changes the password of a lost phone's account expects that phone to fall silent.
		add_action( 'wp_set_password', static fn( $password, $user ) => delete_user_meta( (int) $user, self::PHONES ), 10, 2 );
		add_action( 'profile_update', static function ( $user, $old ): void {
			$now = get_userdata( (int) $user );
			if ( $now && $old instanceof \WP_User && $now->user_pass !== $old->user_pass ) {
				delete_user_meta( (int) $user, self::PHONES );
			}
		}, 10, 2 );
	}

	public static function register(): void {
		$text = static fn( int $most ): array => [ 'type' => 'string', 'default' => '', 'maxLength' => $most ];
		StoreAppApi::route( 'phones', 'GET', 'listing', 'edit_shop_orders', [], self::class );
		StoreAppApi::route( 'phones', 'POST', 'add', 'edit_shop_orders', [ 'endpoint' => $text( 1000 ), 'key' => $text( 200 ), 'auth' => $text( 100 ), 'name' => $text( 20 ), 'old' => $text( 16 ) ], self::class );
		StoreAppApi::route( 'phones/(?P<id>[a-f0-9]{16})/remove', 'POST', 'remove', 'edit_shop_orders', [], self::class );
		StoreAppApi::route( 'phones/test', 'POST', 'test', 'edit_shop_orders', [], self::class );
	}

	/** Whoever runs the store for its owner may leave this out (a trial store has no orders). */
	public static function able(): bool {
		return function_exists( 'openssl_pkey_derive' ) && in_array( 'aes-128-gcm', openssl_get_cipher_methods(), true ) && apply_filters( 'codela_store_app_phones', true );
	}

	/** For the app's start: the store's public key, and which phones are already this person's. */
	public static function boot_data(): ?array {
		$keys = self::able() ? self::keys() : null;
		return $keys ? [ 'key' => $keys['public'], 'icon' => self::icon( 192 ), 'ids' => array_column( self::phones( get_current_user_id() ), 'id' ) ] : null;
	}

	/* ------------------------------------------------------------- Phones */

	private static function phones( int $user ): array {
		return array_values( array_filter( (array) get_user_meta( $user, self::PHONES, true ), 'is_array' ) );
	}

	private static function keep( int $user, array $phones ): void {
		$phones ? update_user_meta( $user, self::PHONES, array_values( $phones ) ) : delete_user_meta( $user, self::PHONES );
	}

	/** Everyone who has a phone here and may still see orders. */
	private static function people(): array {
		return array_filter( array_map( 'intval', get_users( [ 'meta_key' => self::PHONES, 'fields' => 'ids', 'number' => 50 ] ) ), static fn( $user ) => user_can( $user, StorePanel::CAP ) && user_can( $user, 'edit_shop_orders' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A handful of rows, after an order.
	}

	public static function listing(): array {
		return [ 'phones' => array_map( static fn( $phone ) => [ 'id' => $phone['id'], 'name' => $phone['name'], 'at' => $phone['at'] ], self::phones( get_current_user_id() ) ) ];
	}

	public static function add( \WP_REST_Request $request ) {
		$endpoint = (string) $request['endpoint'];
		$parts    = wp_parse_url( $endpoint );
		$key      = self::unpack( (string) $request['key'] );
		if ( ! self::able() ) {
			return StoreAppApi::fail( 'phone_off', 409 );
		}
		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || isset( $parts['port'] ) || isset( $parts['user'] ) || ! preg_match( self::SERVICES, strtolower( $parts['host'] ?? '' ) )
			|| 65 !== strlen( $key ) || "\x04" !== $key[0] || ! openssl_pkey_get_public( self::pem( $key ) ) || 16 !== strlen( self::unpack( (string) $request['auth'] ) ) ) {
			return StoreAppApi::fail( 'phone_address' );
		}
		$me  = get_current_user_id();
		$id  = substr( hash( 'sha256', $endpoint ), 0, 16 );
		$new = [ 'id' => $id, 'endpoint' => $endpoint, 'key' => (string) $request['key'], 'auth' => (string) $request['auth'], 'name' => in_array( $request['name'], self::NAMES, true ) ? (string) $request['name'] : 'computer', 'at' => time(), 'lost' => 0 ];
		// One phone tells one person: whoever signed in on it last.
		foreach ( get_users( [ 'meta_key' => self::PHONES, 'fields' => 'ids', 'exclude' => [ $me ], 'number' => 50 ] ) as $user ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude
			self::drop( (int) $user, $id );
		}
		self::keep( $me, array_slice( [ $new, ...array_filter( self::phones( $me ), static fn( $phone ) => ! in_array( $phone['id'], [ $id, (string) $request['old'] ], true ) ) ], 0, self::MOST ) );
		return [ 'id' => $id ] + self::listing();
	}

	private static function drop( int $user, string $id ): void {
		$phones = self::phones( $user );
		$left   = array_filter( $phones, static fn( $phone ) => $phone['id'] !== $id );
		if ( count( $left ) !== count( $phones ) ) {
			self::keep( $user, $left );
		}
	}

	public static function remove( \WP_REST_Request $request ): array {
		self::drop( get_current_user_id(), (string) $request['id'] );
		return self::listing();
	}

	/** The first one comes at once, so the owner sees that it works. */
	public static function test() {
		$sent = 0;
		foreach ( self::phones( get_current_user_id() ) as $phone ) {
			$sent += 'sent' === self::push( $phone, [ 'title' => 'Bildirimler açık', 'body' => ( StoreApp::service() ? 'Teklif isteği' : 'Sipariş' ) . ' gelince böyle haber veririz.', 'tag' => 'deneme', 'url' => StoreApp::url() ] ) ? 1 : 0;
		}
		return $sent ? [ 'sent' => $sent ] : StoreAppApi::fail( 'phone_sent', 502 );
	}

	/* --------------------------------------------------------------- News */

	/** An order is news once: when it is paid, or when the buyer chose to pay by transfer or at the door. */
	public static function order( $order ): void {
		if ( ! $order instanceof \WC_Order || 'shop_order' !== $order->get_type() || 'admin' === $order->get_created_via() || $order->get_meta( self::TOLD )
			|| ! in_array( $order->get_status(), array_diff( StoreAppApi::live_statuses(), [ 'pending' ] ), true )
			|| ! $order->get_date_created() || $order->get_date_created()->getTimestamp() < time() - 2 * DAY_IN_SECONDS || ! StoreApp::active() ) {
			return;
		}
		$order->update_meta_data( self::TOLD, 1 );
		$order->save_meta_data();
		self::news( 'order', $order->get_id() );
	}

	/** Set aside until the buyer has their page; `kind` is order, transfer, message or request, `id` its record. A shop is told of its orders, a service site of its requests. */
	public static function news( $kind, $id ): void {
		if ( ! in_array( $kind, StoreApp::service() ? [ 'request' ] : [ 'order', 'transfer', 'message' ], true ) || (int) $id < 1 ) {
			return;
		}
		if ( ! self::$news ) {
			add_action( 'shutdown', [ self::class, 'flush' ], PHP_INT_MAX );
		}
		self::$news[ $kind . '-' . $id ] = [ $kind, (int) $id ];
	}

	public static function flush(): void {
		$news       = self::$news;
		self::$news = [];
		if ( ! $news || ! StoreApp::active() || ! self::able() || ! self::people() ) {
			return;
		}
		$alone = wp_doing_cron() || 'cli' === PHP_SAPI;
		foreach ( [ 'fastcgi_finish_request', 'litespeed_finish_request' ] as $finish ) {
			if ( ! $alone && function_exists( $finish ) ) {
				$alone = false !== $finish();
			}
		}
		foreach ( $news as $one ) {
			// Where the page cannot be let go first, the store's own queue sends it a moment later.
			$alone || ! function_exists( 'as_enqueue_async_action' ) ? self::send( ...$one ) : as_enqueue_async_action( self::JOB, $one, self::GROUP );
		}
	}

	/** What the locked screen shows; null when the record is gone. */
	private static function words( string $kind, int $id ): ?array {
		if ( 'request' === $kind ) {
			return StoreAppRequests::words( $id );
		}
		if ( 'message' === $kind ) {
			$ticket = StoreAppPeople::ticket_row( $id );
			$titles = [ 'return' => 'İade isteği', 'exchange' => 'Değişim isteği', 'cancellation' => 'İptal isteği' ];
			return $ticket ? [ 'title' => $titles[ $ticket['type'] ] ?? 'Yeni mesaj', 'body' => empty( $ticket['order']['number'] ) ? 'Bir müşterin yazdı.' : 'Sipariş #' . $ticket['order']['number'], 'tag' => 'mesaj-' . $id, 'url' => StoreApp::url( 'mesajlar/' . $id ) ] : null;
		}
		$order = wc_get_order( $id );
		if ( ! $order instanceof \WC_Order ) {
			return null;
		}
		$total = StoreAppApi::text( wp_strip_all_tags( wc_price( $order->get_total(), [ 'currency' => $order->get_currency() ] ) ) );
		$url   = StoreApp::url( 'siparisler/' . $id );
		if ( 'transfer' === $kind ) {
			return [ 'title' => "Havale bildirildi · $total", 'body' => 'Sipariş #' . $order->get_order_number() . '. Bankandan kontrol et.', 'tag' => 'havale-' . $id, 'url' => $url ];
		}
		$items = array_values( array_map( static fn( $item ) => StoreAppApi::text( $item->get_name() ), $order->get_items() ) );
		$body  = ( $items ? wp_html_excerpt( $items[0], 60, '…' ) : 'Sipariş #' . $order->get_order_number() ) . ( count( $items ) > 1 ? ' ve ' . ( count( $items ) - 1 ) . ' ürün daha' : '' );
		return [ 'title' => "Yeni sipariş · $total", 'body' => $body . ( $order->has_status( 'on-hold' ) ? '. Ödeme bekleniyor.' : '' ), 'tag' => 'siparis-' . $id, 'url' => $url ];
	}

	/** To every phone, or to the ones that could not be reached the first time. */
	public static function send( $kind, $id, $only = '' ): void {
		$text = self::able() ? self::words( (string) $kind, (int) $id ) : null;
		if ( ! $text ) {
			return;
		}
		$late = [];
		foreach ( self::people() as $user ) {
			$phones = self::phones( $user );
			$left   = [];
			foreach ( $phones as $phone ) {
				if ( $only && ! in_array( $phone['id'], explode( ',', (string) $only ), true ) ) {
					$left[] = $phone;
					continue;
				}
				$answer = self::push( $phone, $text );
				if ( 'later' === $answer ) {
					$late[] = $phone['id'];
				}
				$phone['lost'] = 'sent' === $answer ? 0 : ( 'refused' === $answer ? $phone['lost'] + 1 : $phone['lost'] );
				// Gone for good, or refused again and again.
				if ( 'gone' !== $answer && $phone['lost'] < 5 ) {
					$left[] = $phone;
				}
			}
			if ( $left !== $phones ) {
				self::keep( $user, $left );
			}
		}
		if ( $late && ! $only && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 2 * MINUTE_IN_SECONDS, self::JOB, [ $kind, $id, implode( ',', $late ) ], self::GROUP );
		}
	}

	/** @return string sent, gone (the phone said no), later (the service is busy) or refused. */
	private static function push( array $phone, array $text ): string {
		$keys = self::keys();
		$body = $keys ? self::seal( (string) wp_json_encode( $text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), self::unpack( $phone['key'] ), self::unpack( $phone['auth'] ) ) : '';
		$pass = $body ? self::pass( $phone['endpoint'], $keys['private'] ) : '';
		if ( '' === $pass ) {
			return 'refused';
		}
		$answer = wp_safe_remote_post( $phone['endpoint'], [
			'timeout'     => 8,
			'redirection' => 0,
			'body'        => $body,
			'headers'     => [ 'Content-Type' => 'application/octet-stream', 'Content-Encoding' => 'aes128gcm', 'TTL' => (string) DAY_IN_SECONDS, 'Urgency' => 'high', 'Topic' => $text['tag'], 'Authorization' => "vapid t=$pass, k={$keys['public']}" ],
		] );
		$code = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
		if ( $code >= 200 && $code < 300 ) {
			return 'sent';
		}
		return in_array( $code, [ 404, 410 ], true ) ? 'gone' : ( 0 === $code || 429 === $code || $code >= 500 ? 'later' : 'refused' );
	}

	/* --------------------------------------------------------------- Keys */

	private static function pack( string $raw ): string {
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
	}

	private static function unpack( string $text ): string {
		return (string) base64_decode( strtr( rtrim( $text, '=' ), '-_', '+/' ), true );
	}

	/** A point of P-256 as OpenSSL reads it. */
	private static function pem( string $point ): string {
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' ) . $point ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	}

	/** @return array{string,string}|null A new key: the private half as PEM and the public point. */
	private static function make(): ?array {
		$key = openssl_pkey_new( [ 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1' ] );
		if ( ! $key || ! openssl_pkey_export( $key, $pem ) ) {
			return null;
		}
		$ec = openssl_pkey_get_details( $key )['ec'];
		return [ $pem, "\x04" . str_pad( $ec['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $ec['y'], 32, "\0", STR_PAD_LEFT ) ];
	}

	/** Made once. A phone is bound to them: with new keys each phone has to say yes again, and does so when the panel is opened. */
	private static function keys(): ?array {
		$kept    = get_option( self::KEYS );
		$private = is_array( $kept ) ? codela_decrypt_secret( (string) ( $kept['private'] ?? '' ) ) : '';
		if ( '' !== $private && ! empty( $kept['public'] ) ) {
			return [ 'public' => (string) $kept['public'], 'private' => $private ];
		}
		$made = self::make();
		$safe = $made ? codela_encrypt_secret( $made[0] ) : '';
		if ( '' === $safe ) {
			return null;
		}
		$public = self::pack( $made[1] );
		// Two first visits at the same moment keep the same pair.
		if ( false === $kept ? ! add_option( self::KEYS, [ 'public' => $public, 'private' => $safe ], '', false ) : ! update_option( self::KEYS, [ 'public' => $public, 'private' => $safe ], false ) ) {
			wp_cache_delete( self::KEYS, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			$kept    = get_option( self::KEYS );
			$private = is_array( $kept ) ? codela_decrypt_secret( (string) ( $kept['private'] ?? '' ) ) : '';
			return '' === $private ? null : [ 'public' => (string) $kept['public'], 'private' => $private ];
		}
		return [ 'public' => $public, 'private' => $made[0] ];
	}

	/** RFC 8292: a note signed by the store, good for this push service and twelve hours. */
	private static function pass( string $endpoint, string $private ): string {
		$parts = wp_parse_url( $endpoint );
		$claim = self::pack( '{"typ":"JWT","alg":"ES256"}' ) . '.' . self::pack( (string) wp_json_encode( [ 'aud' => 'https://' . $parts['host'], 'exp' => time() + 12 * HOUR_IN_SECONDS, 'sub' => home_url( '/', 'https' ) ], JSON_UNESCAPED_SLASHES ) );
		if ( ! openssl_sign( $claim, $der, $private, OPENSSL_ALGO_SHA256 ) ) {
			return '';
		}
		// OpenSSL writes the two numbers of the signature as ASN.1; the note wants them bare, 32 bytes each.
		$at  = 3;
		$out = '';
		for ( $n = 0; $n < 2; $n++ ) {
			$size = ord( $der[ $at ] );
			$out .= str_pad( ltrim( substr( $der, $at + 1, $size ), "\0" ), 32, "\0", STR_PAD_LEFT );
			$at  += $size + 2;
		}
		return $claim . '.' . self::pack( $out );
	}

	/** RFC 8291: only the phone that gave this key can open it. The last two are for the RFC's own example. */
	private static function seal( string $text, string $phone, string $auth, ?array $own = null, string $salt = '' ): string {
		$own    = $own ?? self::make();
		$salt   = $salt ?: random_bytes( 16 );
		$shared = $own ? openssl_pkey_derive( self::pem( $phone ), $own[0], 32 ) : false;
		if ( false === $shared ) {
			return '';
		}
		$mix  = static fn( string $key, string $info, int $size ): string => substr( hash_hmac( 'sha256', $info . "\x01", $key, true ), 0, $size );
		$base = hash_hmac( 'sha256', $mix( hash_hmac( 'sha256', $shared, $auth, true ), "WebPush: info\0" . $phone . $own[1], 32 ), $salt, true );
		$tag  = '';
		$safe = openssl_encrypt( $text . "\x02", 'aes-128-gcm', $mix( $base, "Content-Encoding: aes128gcm\0", 16 ), OPENSSL_RAW_DATA, $mix( $base, "Content-Encoding: nonce\0", 12 ), $tag );
		return false === $safe ? '' : $salt . pack( 'N', 4096 ) . chr( 65 ) . $own[1] . $safe . $tag;
	}

	/* ------------------------------------------- An icon on the home screen */

	/** Two addresses under /panel/ that carry nothing private; the browser asks for them without a session. */
	public static function serve( string $path ): bool {
		if ( 'sw' === $path ) {
			header( 'Content-Type: text/javascript; charset=utf-8' );
			header( 'Service-Worker-Allowed: ' . (string) wp_parse_url( StoreApp::url(), PHP_URL_PATH ) );
			readfile( CODELA_PLUGIN_DIR . 'store-app/assets/sw.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- A file of this plugin.
			return true;
		}
		if ( 'manifest' !== $path ) {
			return false;
		}
		$name = StoreAppApi::text( get_bloginfo( 'name' ) );
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode( [
			'id'               => (string) wp_parse_url( StoreApp::url(), PHP_URL_PATH ),
			'name'             => $name,
			'short_name'       => wp_html_excerpt( $name, 12, '' ),
			'lang'             => 'tr',
			'start_url'        => (string) wp_parse_url( StoreApp::url(), PHP_URL_PATH ),
			'scope'            => (string) wp_parse_url( StoreApp::url(), PHP_URL_PATH ),
			'display'          => 'standalone',
			'background_color' => '#f8f8f8',
			'theme_color'      => '#f8f8f8',
			'icons'            => array_map( static fn( $size ) => [ 'src' => self::icon( $size ), 'sizes' => "{$size}x$size", 'type' => (string) ( wp_check_filetype( (string) wp_parse_url( self::icon( $size ), PHP_URL_PATH ) )['type'] ?: 'image/png' ) ], [ 192, 512 ] ),
		], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return true;
	}

	/** The store's own site icon, or a shop drawn on Codela's ground. */
	public static function icon( int $size ): string {
		return esc_url_raw( get_site_icon_url( $size ) ?: StoreApp::asset( 'app-icon.png' ) );
	}
}
