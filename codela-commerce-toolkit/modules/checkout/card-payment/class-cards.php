<?php
/**
 * Kartla ödeme: the shop's own iyzico or PayTR account behind a card payment (2.1 P1-53).
 *
 * - The card's number is written on the firm's page, never on the shop's, and the money goes straight to the shop's
 *   own account there.
 * - Nothing a browser says makes an order paid. The firm is asked, or its signed word is read, and the amount has to
 *   be the one that was asked for. When it is not, the order waits for the owner.
 * - A customer who pays and closes the page has paid: the shop asks again by itself, and once more before an unpaid
 *   order would be cancelled or a second payment page opened.
 * - One payment is entered once: everything about an order happens behind its lock (StoreAppApi::alone).
 */

namespace Codela\Modules\CardPayment;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppConnections;
use Codela\Includes\StorePanel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cards {

	public const ID    = 'codela_';
	public const FIRMS = [ 'iyzico' => Firms\Iyzico::class, 'paytr' => Firms\Paytr::class ];

	private const OPTION = 'codela_card_';
	/** Pages opened for an order: ref => firm, token, url, cents, money, at, acc, test, over, why. */
	private const TRIES  = '_codela_card_tries';
	/** The payment that stands: firm, ref, id, cents, total, count, last, acc, test, back (kuruş given back so far), at. */
	private const PAID   = '_codela_card';
	private const LATER  = 'codela_card_later';
	/** Minutes after which the shop asks by itself what became of a page. The later ones are for a payment under review. */
	private const ASK    = [ 4, 10, 25, 60, 240, 1440, 2880, 4320 ];
	/** The order above PayTR's form: a short list instead of WooCommerce's row of boxes. */
	private const LOOK   = '<style>.woocommerce ul.order_details{display:block;margin:0 0 16px;padding:4px 18px;border:1px solid rgba(128,128,128,.25);border-radius:16px;list-style:none}.woocommerce ul.order_details li{display:flex;float:none;justify-content:space-between;gap:16px;margin:0;padding:12px 0;border:0;font-size:14px;line-height:1.4;text-transform:none}.woocommerce ul.order_details li+li{border-top:1px solid rgba(128,128,128,.18)}.woocommerce ul.order_details li strong{display:inline;font-size:inherit;line-height:inherit;text-align:right}.codela-card-page{overflow:hidden;border-radius:16px}</style>';
	private const REF    = 'c(?P<order>\d{1,12})x[a-z0-9]{16}';

	/* ------------------------------------------------------------ Doors */

	public static function boot(): void {
		add_filter( 'woocommerce_payment_gateways', [ self::class, 'gateways' ] );
		add_filter( 'woocommerce_cancel_unpaid_order', [ self::class, 'before_cancel' ], 20, 2 );
		add_action( 'before_woocommerce_pay', [ self::class, 'refused' ] );
		add_action( 'woocommerce_receipt_' . self::ID . 'paytr', [ self::class, 'page' ] );
		add_action( 'woocommerce_blocks_payment_method_type_registration', [ self::class, 'blocks' ] );
		add_action( self::LATER, [ self::class, 'later' ], 10, 3 );
		add_action( 'rest_api_init', [ self::class, 'hear' ] );
	}

	public static function register(): void {
		$firm  = [ 'firm' => [ 'type' => 'string', 'required' => true, 'enum' => array_keys( self::FIRMS ) ] ];
		$text  = [ 'type' => 'string', 'default' => '', 'maxLength' => 200 ];
		$on    = [ 'on' => [ 'type' => 'boolean', 'required' => true ] ];
		$route = static fn( string $path, string $handler, array $args = [] ) => StoreAppApi::route( 'links/card/(?P<firm>[a-z]+)' . $path, 'POST', $handler, StorePanel::CAP, $firm + $args, self::class );
		$route( '', 'connect', [ 'shop' => $text, 'key' => $text, 'secret' => $text ] );
		$route( '/show', 'turn', $on );
		$route( '/split', 'split', $on );
		$route( '/practise', 'practise', $on );
		$route( '/remove', 'disconnect' );
	}

	/** Where a customer comes back to, and where PayTR tells about a payment. Both only point at an order; the firm is asked or its signature read. */
	public static function hear(): void {
		register_rest_route( StoreAppApi::NS, '/card/back/(?P<ref>' . self::REF . ')', [ 'methods' => [ 'GET', 'POST' ], 'callback' => [ self::class, 'back' ], 'permission_callback' => '__return_true' ] );
		register_rest_route( StoreAppApi::NS, '/card/paytr', [ 'methods' => 'POST', 'callback' => [ self::class, 'told' ], 'permission_callback' => '__return_true' ] );
	}

	/* ------------------------------------------------------------ The connection */

	private static function kept( string $firm ): array {
		return (array) get_option( self::OPTION . $firm, [] ) + [ 'who' => '', 'acc' => '', 'on' => true, 'split' => true, 'test' => false, 'heard' => 0, 'why' => '' ];
	}

	private static function keep( string $firm, array $change ): void {
		wp_cache_delete( self::OPTION . $firm, 'options' );
		update_option( self::OPTION . $firm, $change + self::kept( $firm ), false );
	}

	private static function who( string $firm ): ?array {
		$kept = self::kept( $firm )['who'];
		$who  = '' === $kept ? null : json_decode( codela_decrypt_secret( $kept ), true );
		return is_array( $who ) ? $who : null;
	}

	private static function has( string $firm ): bool {
		return isset( self::FIRMS[ $firm ] ) && '' !== self::kept( $firm )['who'];
	}

	public static function linked(): bool {
		return (bool) array_filter( array_keys( self::FIRMS ), [ self::class, 'has' ] );
	}

	private static function on( string $firm ): bool {
		return self::has( $firm ) && StoreAppConnections::runs( 'card-payment' );
	}

	/** Practice payments: with a firm's own practice keys, or with its switch for them. */
	private static function test( string $firm ): bool {
		$kept = self::kept( $firm );
		return 'iyzico' === $firm ? ( $who = self::who( $firm ) ) && Firms\Iyzico::test( $who ) : (bool) $kept['test'];
	}

	private static function firm( string $firm ): array {
		$kept = self::kept( $firm );
		return [
			'can'   => StoreAppConnections::allowed(),
			'on'    => self::on( $firm ),
			'shown' => (bool) $kept['on'],
			'split' => (bool) $kept['split'],
			'test'  => self::on( $firm ) && self::test( $firm ),
			'why'   => $kept['why'],
			// PayTR has not been told yet where to say that a payment has come.
			'tell'  => 'paytr' === $firm && self::on( $firm ) && ! $kept['heard'] ? rest_url( StoreAppApi::NS . '/card/paytr' ) : '',
		];
	}

	/** For the pages Bağlantılar and Ödeme yöntemleri. */
	public static function link(): array {
		return array_map( [ self::class, 'firm' ], array_combine( array_keys( self::FIRMS ), array_keys( self::FIRMS ) ) );
	}

	private static function answer(): array {
		return [ 'cards' => self::link() ];
	}

	public static function connect( \WP_REST_Request $request ) {
		$firm = (string) $request['firm'];
		if ( ! StoreAppConnections::allowed() ) {
			return StoreAppApi::fail( 'forbidden', 403 );
		}
		$who = ( self::FIRMS[ $firm ] )::enter( [ 'shop' => (string) $request['shop'], 'key' => (string) $request['key'], 'secret' => (string) $request['secret'] ] );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		$sealed = codela_encrypt_secret( (string) wp_json_encode( $who ) );
		if ( ! codela_secret_is_encrypted( $sealed ) ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		$first = ! self::has( $firm );
		$acc   = substr( hash( 'sha256', $firm . ( $who['shop'] ?? $who['key'] ) ), 0, 16 );
		$same  = self::kept( $firm )['acc'] === $acc;
		self::keep( $firm, [ 'who' => $sealed, 'acc' => $acc, 'why' => '', 'heard' => $same ? self::kept( $firm )['heard'] : 0 ] + ( $first ? [ 'on' => true ] : [] ) );
		StoreAppConnections::open( 'card-payment' );
		if ( $first ) {
			self::lead( $firm );
		}
		return self::answer();
	}

	/** Most customers pay by card: a newly connected firm stands first among the ways to pay. */
	private static function lead( string $firm ): void {
		$order = array_map( static fn( $place ) => (int) $place + 1, array_filter( (array) get_option( 'woocommerce_gateway_order', [] ), 'is_numeric' ) );
		update_option( 'woocommerce_gateway_order', [ self::ID . $firm => 0 ] + $order );
	}

	public static function show( string $firm, bool $on ): void {
		self::has( $firm ) && self::keep( $firm, [ 'on' => $on ] );
	}

	public static function turn( \WP_REST_Request $request ): array {
		self::show( (string) $request['firm'], (bool) $request['on'] );
		return self::answer();
	}

	public static function split( \WP_REST_Request $request ): array {
		self::has( (string) $request['firm'] ) && self::keep( (string) $request['firm'], [ 'split' => (bool) $request['on'] ] );
		return self::answer();
	}

	public static function practise( \WP_REST_Request $request ) {
		if ( 'paytr' !== $request['firm'] || ! self::has( 'paytr' ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		self::keep( 'paytr', [ 'test' => (bool) $request['on'] ] );
		return self::answer();
	}

	/** Orders keep how they were paid. Pages still open at the firm can no longer be asked after: the owner sees those payments there. */
	public static function disconnect( \WP_REST_Request $request ): array {
		delete_option( self::OPTION . $request['firm'] );
		self::linked() || StoreAppConnections::close( 'card-payment' );
		return self::answer();
	}

	/* ------------------------------------------------------------ The shop */

	private static function say( string $tr, string $en ): string {
		return str_starts_with( determine_locale(), 'tr' ) ? $tr : $en;
	}

	public static function name( string $firm ): string {
		return ( self::FIRMS[ $firm ] )::NAME;
	}

	public static function title( string $firm ): string {
		$two = 1 < count( array_filter( array_keys( self::FIRMS ), [ self::class, 'shown' ] ) );
		return self::say( 'Kredi / banka kartı', 'Credit / debit card' ) . ( $two ? ' (' . self::name( $firm ) . ')' : '' );
	}

	public static function about( string $firm ): string {
		$text = 'iyzico' === $firm
			? self::say( 'Kart bilgilerini iyzico’nun güvenli sayfasına yazarsın.', 'You enter your card on iyzico’s secure page.' )
			: self::say( 'Kart bilgilerini PayTR’nin güvenli formuna yazarsın.', 'You enter your card in PayTR’s secure form.' );
		return $text . ( self::test( $firm ) ? ' ' . self::say( 'Deneme ödemesi: gerçek para çekilmez, bu seçeneği yalnız sen görürsün.', 'Practice payment: no real money moves, and only you can see this option.' ) : '' );
	}

	public static function sorry(): string {
		return self::say( 'Kart ödemesi şu an açılamadı. Biraz sonra yeniden dene ya da başka bir ödeme yöntemi seç.', 'Card payment could not be opened. Try again in a moment or choose another way to pay.' );
	}

	public static function shown( string $firm ): bool {
		return self::on( $firm ) && self::kept( $firm )['on'];
	}

	/** Whether this visitor may pay here: the firm takes the currency, and a practice payment is only for whoever runs the shop. */
	public static function sells( string $firm ): bool {
		$order = absint( get_query_var( 'order-pay' ) );
		$order = $order ? wc_get_order( $order ) : null;
		return isset( ( self::FIRMS[ $firm ] )::MONEY[ $order ? $order->get_currency() : get_woocommerce_currency() ] ) && ( ! self::test( $firm ) || current_user_can( 'manage_woocommerce' ) );
	}

	/** A firm that is connected but switched off still sends money back. */
	public static function gateways( array $list ): array {
		foreach ( array_keys( self::FIRMS ) as $firm ) {
			if ( self::on( $firm ) ) {
				$list[] = new Gateway( $firm );
			}
		}
		return $list;
	}

	public static function blocks( $registry ): void {
		require_once __DIR__ . '/class-blocks.php';
		foreach ( array_keys( self::FIRMS ) as $firm ) {
			if ( self::on( $firm ) ) {
				$registry->register( new Blocks( $firm ) );
			}
		}
	}

	/* ------------------------------------------------------------ A payment page */

	/** @return array<string,array> */
	private static function tries( \WC_Order $order ): array {
		$tries = $order->get_meta( self::TRIES );
		return is_array( $tries ) ? $tries : [];
	}

	private static function note_try( \WC_Order $order, string $ref, array $change ): void {
		$tries         = self::tries( $order );
		$tries[ $ref ] = $change + ( $tries[ $ref ] ?? [] );
		$order->update_meta_data( self::TRIES, array_slice( $tries, -12, null, true ) );
		$order->save_meta_data();
	}

	/** Behind the order's lock, waiting a little for whoever is there: a browser and the firm often come together. */
	private static function behind( int $id, callable $run ) {
		for ( $n = 0; $n < 20; $n++ ) {
			$done = null;
			$said = StoreAppApi::alone( $id, static function () use ( $id, $run, &$done ) {
				$done  = true;
				$order = self::fresh( $id );
				return $order ? $run( $order ) : null;
			} );
			if ( $done ) {
				return $said;
			}
			usleep( 300000 );
		}
		return $said;
	}

	private static function fresh( int $id ): ?\WC_Order {
		wp_cache_delete( $id, 'posts' );
		wp_cache_delete( $id, 'post_meta' );
		wc_get_container()->get( \Automattic\WooCommerce\Caches\OrderCache::class )->remove( $id );
		$order = wc_get_order( $id );
		$order && $order->read_meta_data( true );
		return $order instanceof \WC_Order && 'shop_order' === $order->get_type() && 'trash' !== $order->get_status() ? $order : null;
	}

	/** Where the customer goes to pay; or to the order itself, when an earlier page turns out to be paid. */
	public static function begin( $order, string $firm ) {
		if ( ! $order instanceof \WC_Order || ! self::shown( $firm ) || ! self::sells( $firm ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$url = self::behind( $order->get_id(), static function ( \WC_Order $order ) use ( $firm ) {
			self::look( $order );
			$order = self::fresh( $order->get_id() );
			if ( ! $order->needs_payment() ) {
				return $order->get_checkout_order_received_url();
			}
			$try = self::open( $order, $firm );
			return is_wp_error( $try ) ? $try : ( 'paytr' === $firm ? $order->get_checkout_payment_url( true ) : $try['url'] );
		} );
		return $url ?: StoreAppApi::fail( 'missing', 404 );
	}

	private static function open( \WC_Order $order, string $firm ) {
		$cents = self::cents( $order->get_total() );
		$money = $order->get_currency();
		$who   = self::who( $firm );
		if ( ! $who || $cents < 1 || ! isset( ( self::FIRMS[ $firm ] )::MONEY[ $money ] ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$ref  = 'c' . $order->get_id() . 'x' . strtolower( wp_generate_password( 16, false ) );
		$test = self::test( $firm );
		$page = ( self::FIRMS[ $firm ] )::open( $who, $order, [ 'ref' => $ref, 'cents' => $cents, 'money' => $money, 'back' => rest_url( StoreAppApi::NS . '/card/back/' . $ref ), 'split' => (bool) self::kept( $firm )['split'], 'test' => $test ] );
		if ( is_wp_error( $page ) ) {
			// The customer is told that it did not open; the owner, why.
			$why = self::why( $page );
			self::keep( $firm, [ 'why' => $why ] );
			$order->add_order_note( sprintf( '%1$s ödeme sayfası açılmadı: %2$s', self::name( $firm ), $why ) );
			return $page;
		}
		'' === self::kept( $firm )['why'] || self::keep( $firm, [ 'why' => '' ] );
		$try = [ 'firm' => $firm, 'cents' => $cents, 'money' => $money, 'at' => time(), 'acc' => self::kept( $firm )['acc'], 'test' => $test, 'over' => false, 'why' => '' ] + $page;
		self::note_try( $order, $ref, $try );
		wp_schedule_single_event( time() + self::ASK[0] * MINUTE_IN_SECONDS, self::LATER, [ $order->get_id(), $ref, 0 ] );
		return $try;
	}

	/** PayTR's form on the shop's own page. */
	public static function page( $id ): void {
		$order = wc_get_order( $id );
		$tries = $order ? array_filter( self::tries( $order ), static fn( $try ) => 'paytr' === $try['firm'] && ! $try['over'] ) : [];
		$try   = end( $tries );
		if ( ! $order || ! $order->needs_payment() || ! self::shown( 'paytr' ) ) {
			return;
		}
		// A page left open too long, or for another amount, gives way to a new one.
		if ( ! $try || $try['cents'] !== self::cents( $order->get_total() ) || $try['money'] !== $order->get_currency() || $try['at'] < time() - ( Firms\Paytr::OPEN - 5 ) * MINUTE_IN_SECONDS ) {
			$try = self::behind( (int) $id, static fn( \WC_Order $order ) => self::open( $order, 'paytr' ) );
			if ( ! is_array( $try ) ) {
				wc_print_notice( self::sorry(), 'error' );
				return;
			}
		}
		// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- PayTR's form measures itself with PayTR's own script, only on this page.
		printf(
			self::LOOK . '<div class="codela-card-page"><iframe id="paytriframe" src="%1$s" title="%2$s" allow="payment" scrolling="no" style="display:block;width:100%%;min-height:640px;border:0"></iframe></div><script src="https://www.paytr.com/js/iframeResizer.min.js"></script><script>window.iFrameResize&&iFrameResize({},"#paytriframe")</script>',
			esc_url( $try['url'] ),
			esc_attr( self::title( 'paytr' ) )
		);
		// phpcs:enable
	}

	/** On the page where an order can be paid again: why the last card did not go through. */
	public static function refused(): void {
		$order = wc_get_order( absint( get_query_var( 'order-pay' ) ) );
		$key   = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The order's own key, compared only.
		if ( ! $order || '' === $key || ! $order->key_is_valid( $key ) || ! $order->needs_payment() ) {
			return;
		}
		$tries = self::tries( $order );
		$last  = end( $tries );
		if ( $last && ! empty( $last['tried'] ) && $last['tried'] > time() - HOUR_IN_SECONDS ) {
			wc_print_notice( esc_html( self::say( 'Ödeme alınamadı.', 'The payment did not go through.' ) . ( $last['why'] ? ' ' . rtrim( $last['why'], '. ' ) . '.' : '' ) . ' ' . self::say( 'Yeniden deneyebilir ya da başka bir yöntem seçebilirsin.', 'You can try again or choose another way to pay.' ) ), 'error' );
		}
	}

	/* ------------------------------------------------------------ What became of it */

	/** The customer is back from the firm. */
	public static function back( \WP_REST_Request $request ): \WP_REST_Response {
		$ref = (string) $request['ref'];
		$to  = self::behind( (int) $request['order'], static function ( \WC_Order $order ) use ( $ref ) {
			if ( ! isset( self::tries( $order )[ $ref ] ) ) {
				return null;
			}
			self::settle( $order, $ref );
			$order = self::fresh( $order->get_id() );
			$over  = self::tries( $order )[ $ref ]['over'];
			if ( ! $over && $order->needs_payment() ) {
				self::note_try( $order, $ref, [ 'tried' => time() ] );
				return $order->get_checkout_payment_url();
			}
			return $order->get_checkout_order_received_url();
		} );
		$to  = is_string( $to ) ? $to : wc_get_page_permalink( 'shop' );
		$out = [ 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex' ];
		// PayTR's form is a frame on the shop's page: the whole page has to go on, not the frame.
		if ( 'iframe' === $request->get_header( 'sec_fetch_dest' ) ) {
			add_filter( 'rest_pre_serve_request', static function ( $served, $result ) use ( $to ) {
				if ( ! $served && 200 === $result->get_status() ) {
					printf( '<!doctype html><meta charset="utf-8"><title>…</title><script>top.location.replace(%1$s)</script><a href="%2$s" target="_top">%3$s</a>', wp_json_encode( $to, JSON_HEX_TAG | JSON_HEX_AMP ), esc_url( $to ), esc_html( self::say( 'Devam et', 'Continue' ) ) );
				}
				return true;
			}, 10, 2 );
			return new \WP_REST_Response( null, 200, $out + [ 'Content-Type' => 'text/html; charset=utf-8' ] );
		}
		return new \WP_REST_Response( null, 303, $out + [ 'Location' => $to ] );
	}

	/** PayTR says that a payment has come, or has been refused. It repeats itself until it reads "OK". */
	public static function told( \WP_REST_Request $request ): \WP_REST_Response {
		$who  = self::on( 'paytr' ) ? self::who( 'paytr' ) : null;
		$body = $request->get_body_params();
		$said = $who ? Firms\Paytr::heard( $who, $body ) : null;
		$good = false;
		if ( $said ) {
			self::kept( 'paytr' )['heard'] || self::keep( 'paytr', [ 'heard' => time() ] );
			$ref = $body['merchant_oid'];
			if ( preg_match( '/^' . self::REF . '$/D', $ref, $found ) ) {
				$good = true === self::behind( (int) $found['order'], static function ( \WC_Order $order ) use ( $ref, $said ) {
					if ( isset( self::tries( $order )[ $ref ] ) ) {
						self::settle( $order, $ref, $said );
						return true;
					}
					return null;
				} );
			}
		}
		$text = $good ? 'OK' : ( $said ? 'unknown order' : 'bad hash' );
		add_filter( 'rest_pre_serve_request', static function ( $served, $result ) use ( $text ) {
			if ( ! $served ) {
				echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- One of three fixed words.
			}
			return true;
		}, 10, 2 );
		return new \WP_REST_Response( null, $good ? 200 : ( $said ? 404 : 403 ), [ 'Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store' ] );
	}

	/** The shop asks by itself: whoever paid and closed the page has paid. */
	public static function later( $id, $ref, $n = 0 ): void {
		self::behind( (int) $id, static function ( \WC_Order $order ) use ( $ref, $n ) {
			$try = self::tries( $order )[ $ref ] ?? null;
			if ( ! $try || $try['over'] ) {
				return;
			}
			$state = self::settle( $order, $ref );
			$next  = self::ASK[ $n + 1 ] ?? 0;
			// A day after the page was opened only a payment under review is still worth asking about.
			if ( $next && ( 'review' === $state || $next <= 1440 ) && ! self::tries( self::fresh( $order->get_id() ) )[ $ref ]['over'] ) {
				wp_schedule_single_event( $try['at'] + $next * MINUTE_IN_SECONDS, self::LATER, [ $order->get_id(), $ref, $n + 1 ] );
			}
		} );
	}

	/** Every page of this order that is still open is asked after. */
	private static function look( \WC_Order $order ): void {
		foreach ( self::tries( $order ) as $ref => $try ) {
			if ( ! $try['over'] && $try['at'] > time() - DAY_IN_SECONDS ) {
				self::settle( $order, (string) $ref );
				$order = self::fresh( $order->get_id() );
			}
		}
	}

	/** WooCommerce is about to cancel an order nobody has paid. Perhaps somebody has. */
	public static function before_cancel( $cancel, $order ) {
		if ( ! $cancel || ! $order instanceof \WC_Order || ! array_filter( self::tries( $order ), static fn( $try ) => ! $try['over'] ) ) {
			return $cancel;
		}
		$unpaid = self::behind( $order->get_id(), static function ( \WC_Order $order ) {
			self::look( $order );
			return self::fresh( $order->get_id() )->has_status( [ 'pending', 'failed' ] );
		} );
		return true === $unpaid;
	}

	/**
	 * Enter what the firm says about one page. Runs behind the order's lock.
	 *
	 * @param array|null $said The firm's signed word; null: ask.
	 * @return string paid, review, failed, waiting, or '' when the firm could not be asked.
	 */
	private static function settle( \WC_Order $order, string $ref, ?array $said = null ): string {
		$try = self::tries( $order )[ $ref ];
		if ( $try['over'] ) {
			return 'paid';
		}
		// PayTR's notification confirms the total, not how many instalments it covers.
		// Keep that total across retries. A timeout must not turn it into a fee or invite a second payment.
		if ( 'paytr' === $try['firm'] && 'paid' === ( $said['state'] ?? '' ) && $said['total'] > $try['cents'] ) {
			if ( ! isset( $try['notified'] ) ) {
				$try['notified'] = $said['total'];
				self::note_try( $order, $ref, [ 'notified' => $try['notified'] ] );
			}
			$said = null;
		}
		if ( null === $said ) {
			$who = self::who( $try['firm'] );
			if ( ! $who || self::kept( $try['firm'] )['acc'] !== $try['acc'] ) {
				return '';
			}
			$said = ( self::FIRMS[ $try['firm'] ] )::ask( $who, $ref, $try );
			if ( isset( $try['notified'] ) && ( is_wp_error( $said ) || 'waiting' === $said['state'] ) ) {
				if ( $order->get_meta( self::PAID ) || $order->get_date_paid() ) {
					return '';
				}
				$said = [ 'state' => 'review' ];
			} elseif ( is_wp_error( $said ) ) {
				return '';
			}
		}
		if ( ! in_array( $said['state'], [ 'paid', 'review' ], true ) ) {
			if ( 'failed' === $said['state'] || '' !== $said['why'] ) {
				self::note_try( $order, $ref, [ 'why' => mb_substr( $said['why'], 0, 200 ) ] );
			}
			if ( 'failed' === $said['state'] && ! empty( $try['held'] ) && $order->has_status( 'on-hold' ) ) {
				self::note_try( $order, $ref, [ 'over' => true ] );
				$order->update_status( 'failed', self::name( $try['firm'] ) . ' ödemeyi onaylamadı. Bu siparişi gönderme.' );
			}
			return $said['state'];
		}
		$said['cents'] ??= $try['cents'];
		if ( 'review' === $said['state'] ) {
			if ( empty( $try['held'] ) ) {
				self::note_try( $order, $ref, [ 'held' => true ] );
				$order->update_status( 'on-hold', self::name( $try['firm'] ) . ' ödemeyi inceliyor. Sonuç gelmeden kargoya verme.' );
			}
			return 'review';
		}
		self::enter( $order, $ref, $try, $said );
		return 'paid';
	}

	/** The money is in the shop's account. */
	private static function enter( \WC_Order $order, string $ref, array $try, array $said ): void {
		$name = self::name( $try['firm'] );
		$sum  = static fn( int $cents, string $money = '' ): string => StoreAppApi::text( wp_strip_all_tags( wc_price( $cents / 100, [ 'currency' => $money ?: $said['money'] ] ) ) );
		self::note_try( $order, $ref, [ 'over' => true, 'why' => '' ] );
		if ( $order->get_meta( self::PAID ) || $order->get_date_paid() ) {
			$text = sprintf( '%1$s: bu sipariş için ikinci bir ödeme geldi (%2$s, ödeme no %3$s). Fazlasını %1$s panelinden iade et.', $name, $sum( $said['total'] ), $said['id'] );
			$order->add_order_note( $text );
			self::tell( $order, $text );
			return;
		}
		$was = self::cents( $order->get_total() );
		$order->set_payment_method( self::ID . $try['firm'] );
		$order->set_payment_method_title( self::title( $try['firm'] ) );
		$order->set_transaction_id( $said['id'] );
		$order->update_meta_data( self::PAID, [ 'firm' => $try['firm'], 'ref' => $ref, 'id' => $said['id'], 'cents' => $said['cents'], 'total' => $said['total'], 'count' => $said['count'], 'last' => $said['last'], 'acc' => $try['acc'], 'test' => $said['test'], 'back' => 0, 'at' => time() ] );
		$order->save();
		$order->add_order_note( sprintf( '%1$s ile ödendi: %2$s%3$s%4$s. Ödeme no %5$s.', $name, $sum( $said['total'] ), $said['count'] > 1 ? ", {$said['count']} taksit" : '', '' === $said['last'] ? '' : ", •••• {$said['last']}", $said['id'] ) );
		$wrong = '';
		if ( $said['test'] && ! $try['test'] ) {
			$wrong = sprintf( '%s hesabın deneme modunda: gerçek para çekilmedi. Bu siparişi gönderme.', $name );
		} elseif ( $said['money'] !== $try['money'] || $said['cents'] !== $try['cents'] || $said['total'] < $try['cents']
			|| ( $said['total'] > $try['cents'] && $said['count'] < 2 )
			|| ( isset( $try['notified'] ) && $try['notified'] !== $said['total'] ) ) {
			$wrong = sprintf( 'Ödenen tutar istenenden farklı. İstenen %1$s, ödenen %2$s. Göndermeden önce %3$s panelinden bak.', $sum( $try['cents'], $try['money'] ), $sum( $said['total'] ), $name );
		} elseif ( $was !== $try['cents'] || $order->get_currency() !== $try['money'] ) {
			$wrong = sprintf( 'Müşteri öderken sipariş değişti. Ödenen %1$s, siparişin tutarı %2$s.', $sum( $said['total'] ), $sum( $was, $order->get_currency() ) );
		}
		if ( '' !== $wrong ) {
			$order->update_status( 'on-hold', $wrong );
			self::tell( $order, $wrong );
			return;
		}
		if ( $said['total'] > $said['cents'] ) {
			self::interest( $order, $said['total'] - $said['cents'], $said['count'] );
		}
		if ( $said['test'] ) {
			$order->add_order_note( 'Deneme ödemesi: gerçek para çekilmedi.' );
		}
		$order->payment_complete( $said['id'] );
	}

	/** Something with money that only the owner can put right. */
	private static function tell( \WC_Order $order, string $text ): void {
		wp_mail( get_option( 'admin_email' ), sprintf( 'Sipariş #%s: ödemeye bak', $order->get_order_number() ), $text . "\n\n" . $order->get_edit_order_url() );
	}

	/** What the customer paid on top for instalments, with the tax of the goods it was paid for. */
	private static function interest( \WC_Order $order, int $cents, int $count ): void {
		$rates = [];
		foreach ( $order->get_items( 'tax' ) as $tax ) {
			$rates[ $tax->get_rate_id() ] = (float) $tax->get_rate_percent();
		}
		$parts = [];
		foreach ( $order->get_items() as $item ) {
			$taxes = array_filter( (array) ( $item->get_taxes()['total'] ?? [] ), static fn( $sum ) => is_numeric( $sum ) && 0.0 !== (float) $sum );
			$rate  = 1 === count( $taxes ) && isset( $rates[ array_key_first( $taxes ) ] ) ? (int) array_key_first( $taxes ) : 0;
			$gross = self::cents( (float) $item->get_total() + (float) $item->get_total_tax() );
			if ( $gross > 0 ) {
				$parts[ $rate ] = [ ( $parts[ $rate ][0] ?? 0 ) + $gross, $item->get_tax_class() ];
			}
		}
		$parts = $parts ?: [ [ 1, '' ] ];
		$want  = self::cents( $order->get_total() ) + $cents;
		foreach ( self::share( $cents, array_column( $parts, 0 ) ) as $n => $part ) {
			$rate = array_keys( $parts )[ $n ];
			$net  = $rate ? round( $part / ( 1 + $rates[ $rate ] / 100 ) ) : $part;
			$fee  = new \WC_Order_Item_Fee();
			$fee->set_name( self::say( "Vade farkı ($count taksit)", "Instalment interest ($count)" ) );
			$fee->set_tax_status( $rate ? 'taxable' : 'none' );
			$fee->set_tax_class( $parts[ $rate ][1] );
			$fee->set_amount( (string) ( $net / 100 ) );
			$fee->set_total( (string) ( $net / 100 ) );
			$fee->set_taxes( [ 'total' => $rate ? [ $rate => ( $part - $net ) / 100 ] : [] ] );
			$part && $order->add_item( $fee );
		}
		$order->update_taxes();
		$order->calculate_totals( false );
		if ( self::cents( $order->get_total() ) !== $want ) {
			$order->set_total( (string) ( $want / 100 ) );
		}
		$order->save();
	}

	/* ------------------------------------------------------------ Money back */

	public static function returns( \WC_Order $order, string $firm ): bool {
		$paid = $order->get_meta( self::PAID );
		return is_array( $paid ) && $paid['firm'] === $firm && self::on( $firm ) && self::kept( $firm )['acc'] === $paid['acc'];
	}

	/** @return true|\WP_Error */
	public static function give_back( $order, string $firm, $amount ) {
		if ( ! $order instanceof \WC_Order || ! self::returns( $order, $firm ) ) {
			return new \WP_Error( 'codela_card', self::say( 'Bu ödeme bağlı hesaptan alınmamış, parayı elle gönder.', 'The connected account did not take this payment. Send the money yourself.' ) );
		}
		$said = self::behind( $order->get_id(), static function ( \WC_Order $order ) use ( $firm, $amount ) {
			$paid  = $order->get_meta( self::PAID );
			$cents = self::cents( $amount ?? $order->get_total() );
			if ( $cents < 1 || $paid['back'] + $cents > $paid['total'] ) {
				return new \WP_Error( 'codela_card', self::say( 'Tutar, karttan çekilenden fazla.', 'This is more than the card was charged.' ) );
			}
			// PayTR gives the interest of an instalment back by itself: only what was asked for is sent back through it.
			$most = 'paytr' === $firm ? $paid['cents'] : $paid['total'];
			$send = min( $paid['back'] + $cents, $most ) - min( $paid['back'], $most );
			$done = $send < 1 ? true : ( self::FIRMS[ $firm ] )::give_back( self::who( $firm ), $paid, $send );
			if ( true === $done ) {
				$paid['back'] += $cents;
				$order->update_meta_data( self::PAID, $paid );
				$order->save_meta_data();
				return true;
			}
			return 'card_down' === $done->get_error_message()
				? new \WP_Error( 'codela_card', sprintf( self::say( '%1$s cevap vermedi. Yeniden denemeden önce %1$s panelinden iade yapılmış mı bak.', '%1$s did not answer. Before trying again, look in the %1$s panel whether the refund has been made.' ), self::name( $firm ) ) )
				: new \WP_Error( 'codela_card', self::why( $done ) );
		} );
		return true === $said || is_wp_error( $said ) && 'codela_card' === $said->get_error_code() ? $said : new \WP_Error( 'codela_card', self::say( 'Bu siparişte başka bir işlem sürüyor. Biraz sonra yeniden dene.', 'Something else is happening with this order. Try again in a moment.' ) );
	}

	/* ------------------------------------------------------------ For the firms */

	/** One question to a firm. @return array|\WP_Error */
	public static function ask_firm( string $url, array $more ) {
		$answer = wp_remote_post( $url, $more + [ 'timeout' => 20, 'redirection' => 0, 'limit_response_size' => MB_IN_BYTES, 'user-agent' => 'Codela/' . CODELA_VERSION ] );
		$data   = is_wp_error( $answer ) ? null : json_decode( (string) wp_remote_retrieve_body( $answer ), true );
		return is_array( $data ) && wp_remote_retrieve_response_code( $answer ) < 500 ? $data : StoreAppApi::fail( 'card_down', 502 );
	}

	/** The firm's own refusal, in its own words. */
	public static function no( string $said, string $code = '' ): \WP_Error {
		return new \WP_Error( 'panel_card_no', 'card_no', [ 'status' => 409, 'note' => sanitize_text_field( mb_substr( $said, 0, 200 ) ) ?: ( $code ? "Hata $code" : 'Sebep yazılmadı' ) ] );
	}

	public static function why( \WP_Error $error ): string {
		$data = (array) $error->get_error_data();
		return (string) ( $data['note'] ?? [ 'card_down' => 'Cevap gelmedi.', 'card_key' => 'Anahtarlar kabul edilmedi.' ][ $error->get_error_message() ] ?? 'Sebep bilinmiyor.' );
	}

	/** Lira to kuruş; a firm may write 10.8 or "10,8". */
	public static function cents( $amount ): int {
		$text = is_string( $amount ) ? trim( $amount ) : (string) (float) $amount;
		if ( str_contains( $text, ',' ) ) {
			$text = strrpos( $text, ',' ) > (int) strrpos( $text, '.' ) ? str_replace( [ '.', ',' ], [ '', '.' ], $text ) : str_replace( ',', '', $text );
		}
		return (int) round( (float) $text * 100 );
	}

	/** Kuruş in the proportion of the weights, none lost and none made. @return int[] */
	private static function share( int $cents, array $weights ): array {
		$all  = array_sum( $weights );
		$out  = array_map( static fn( $weight ) => intdiv( $cents * $weight, $all ), $weights );
		$rest = $cents - array_sum( $out );
		arsort( $weights );
		foreach ( array_keys( $weights ) as $n ) {
			if ( $rest < 1 ) {
				break;
			}
			++$out[ $n ];
			--$rest;
		}
		return $out;
	}

	/** What is being bought, in parts that add up to exactly what will be charged. */
	public static function goods( \WC_Order $order, int $cents ): array {
		$list = [];
		foreach ( $order->get_items( [ 'line_item', 'shipping', 'fee' ] ) as $id => $item ) {
			$gross = self::cents( (float) $item->get_total() + (float) $item->get_total_tax() );
			if ( $gross < 1 ) {
				continue;
			}
			$product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
			$sorts   = $product ? get_the_terms( $product->get_parent_id() ?: $product->get_id(), 'product_cat' ) : [];
			$list[]  = [
				'id'    => $id,
				'name'  => trim( StoreAppApi::text( wp_strip_all_tags( $item->get_name() ) ) ) . ( $item->get_quantity() > 1 && $product ? ' × ' . $item->get_quantity() : '' ),
				'sort'  => is_array( $sorts ) && $sorts ? StoreAppApi::text( $sorts[0]->name ) : ( $product ? 'Ürün' : 'Hizmet' ),
				'real'  => $product && ! $product->is_virtual(),
				'cents' => $gross,
			];
		}
		$sum = array_sum( array_column( $list, 'cents' ) );
		if ( $list && $sum !== $cents && $cents >= count( $list ) ) {
			// A discount that is a line of its own, or a kuruş lost in rounding, is spread over the rest.
			foreach ( self::share( $cents - count( $list ), array_column( $list, 'cents' ) ) as $n => $part ) {
				$list[ $n ]['cents'] = $part + 1;
			}
			$sum = $cents;
		}
		return $list && $sum === $cents ? $list : [ [ 'id' => $order->get_id(), 'name' => 'Sipariş ' . $order->get_order_number(), 'sort' => 'Ürün', 'real' => true, 'cents' => $cents ] ];
	}

	public static function cut( string $text, int $most ): string {
		$text = trim( mb_substr( trim( (string) preg_replace( '/\s+/u', ' ', $text ) ), 0, $most ) );
		return '' === $text ? '-' : $text;
	}

	/** Street and neighbourhood on one line. */
	public static function place( \WC_Order $order, string $side ): string {
		return implode( ' ', array_filter( [ StoreAppApi::neighborhood( $order, $side ), (string) $order->{"get_{$side}_address_1"}(), (string) $order->{"get_{$side}_address_2"}(), 'TR' === $order->{"get_{$side}_country"}() ? (string) $order->{"get_{$side}_city"}() : '' ] ) );
	}

	/** In Türkiye WooCommerce keeps the province as the state and the district as the city. */
	public static function town( \WC_Order $order, string $side ): string {
		$land  = (string) $order->{"get_{$side}_country"}();
		$state = (string) $order->{"get_{$side}_state"}();
		$names = WC()->countries->get_states( $land );
		return 'TR' === $land && $state ? StoreAppApi::text( (string) ( $names[ $state ] ?? $state ) ) : (string) $order->{"get_{$side}_city"}();
	}

	public static function land( string $code ): string {
		return 'TR' === $code || '' === $code ? 'Turkey' : StoreAppApi::text( (string) ( WC()->countries->get_countries()[ $code ] ?? $code ) );
	}

	/** +905321234567, as the firms want it. */
	public static function phone( \WC_Order $order ): string {
		$digits = (string) preg_replace( '/\D/', '', $order->get_billing_phone() );
		$digits = (string) preg_replace( '/^(?:0090|90|0)(?=\d{10}$)/', '', $digits );
		return 10 === strlen( $digits ) ? '+90' . $digits : ( '' === $digits ? '-' : '+' . substr( $digits, 0, 18 ) );
	}

	public static function visitor( \WC_Order $order ): string {
		return $order->get_customer_ip_address() ?: self::here();
	}

	public static function here(): string {
		$ip = \WC_Geolocation::get_ip_address();
		return rest_is_ip_address( $ip ) ? $ip : '127.0.0.1';
	}
}
