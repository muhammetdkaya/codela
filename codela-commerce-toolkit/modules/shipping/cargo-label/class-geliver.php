<?php
/**
 * Geliver: cargo labels from the order's own page (2.1 P1-42).
 *
 * The shop connects its own Geliver account with that account's key; the price of a label leaves the
 * shop's balance there, Codela is not in between. Written after docs.geliver.io and Geliver's own PHP
 * client (github.com/GeliverApp/geliver-php), 28 December 2026.
 *
 * - An offer is bought only for the price the person has just seen, once: the shipment is kept with the
 *   order before the money moves, and Geliver accepts one offer per shipment.
 * - A parcel that comes back for an approved return request goes the same way (P1-51); what is known about it
 *   lives with the request, `$ticket` below, and the order's own label is not touched.
 * - Whatever says that a parcel has moved (Geliver's signed notice, the hourly look) only makes us ask
 *   Geliver again; the order follows that answer.
 */

namespace Codela\Modules\CargoLabel;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppConnections;
use Codela\Includes\StoreAppPeople;
use Codela\Includes\StorePanel;
use Codela\Modules\CargoTracking\Parcels;
use Codela\Modules\Profit\Ledger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Geliver {

	private const API    = 'https://api.geliver.io/api/v1';
	private const OPTION = 'codela_geliver';
	private const META   = '_codela_geliver';
	/** The shipment's number on its own, to find the order by; the second only while the parcel is on its way. */
	private const NUMBER = '_codela_geliver_id';
	private const OPEN   = '_codela_geliver_open';
	private const SWEEP  = 'codela_geliver_sweep';
	private const DESI   = 100;
	/** Orders on the page "Toplu barkod". */
	private const AT_ONCE = 30;

	/** Geliver's firm => [ its name, the same firm in the tracking module ]. */
	private const FIRMS = [
		'SURAT'       => [ 'Sürat Kargo', 'surat' ],
		'YURTICI'     => [ 'Yurtiçi Kargo', 'yurtici' ],
		'PTT'         => [ 'PTT Kargo', 'ptt' ],
		'DHL'         => [ 'DHL eCommerce', 'mng' ],
		'MNG'         => [ 'DHL eCommerce', 'mng' ],
		'HEPSIJET'    => [ 'HepsiJET', 'hepsijet' ],
		'KOLAYGELSIN' => [ 'Kolay Gelsin', 'kolay' ],
		'ARAS'        => [ 'Aras Kargo', 'aras' ],
		'PAKETTAXI'   => [ 'Paket Taxi', '' ],
		'GELIVER'     => [ 'Deneme gönderisi', '' ],
	];

	/** Geliver's error => what the panel says. */
	private const ERRORS = [
		'E1055' => 'link_key', 'E1053' => 'link_key',
		'E1066' => 'label_balance', 'E1068' => 'label_sender',
		'E1056' => 'label_address', 'E1129' => 'label_address', 'E1130' => 'label_address', 'E1131' => 'label_address', 'E1132' => 'label_address', 'E1133' => 'label_address', 'E1136' => 'label_address',
		'E1134' => 'label_phone',
		'E1051' => 'changed', 'E1064' => 'changed', 'E1065' => 'changed',
		'E1071' => 'label_failed', 'E1072' => 'label_failed',
	];

	public static function boot(): void {
		add_action( self::SWEEP, [ self::class, 'sweep' ] );
		add_action( 'rest_api_init', [ self::class, 'hear' ] );
	}

	public static function register(): void {
		$id     = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		$size   = [ 'desi' => [ 'type' => 'integer', 'minimum' => 1, 'maximum' => self::DESI, 'required' => true ] ];
		$choice = [
			'offer' => [ 'type' => 'string', 'required' => true, 'pattern' => '^[A-Za-z0-9-]{8,64}$' ],
			'price' => [ 'type' => 'number', 'required' => true, 'minimum' => 0 ],
		];
		StoreAppApi::route( 'links/geliver', 'POST', 'connect', StorePanel::CAP, [ 'key' => [ 'type' => 'string', 'required' => true, 'maxLength' => 2000 ] ], self::class );
		StoreAppApi::route( 'links/geliver/test', 'POST', 'practise', StorePanel::CAP, [ 'on' => [ 'type' => 'boolean', 'required' => true ] ], self::class );
		StoreAppApi::route( 'links/geliver/remove', 'POST', 'disconnect', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'labels', 'GET', 'labels', 'edit_shop_orders', [ 'ready' => [ 'type' => 'boolean', 'default' => false ] ], self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/label/file', 'GET', 'file', 'edit_shop_orders', $id, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/label', 'GET', 'label', 'edit_shop_orders', $id, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/label', 'POST', 'quote', 'edit_shop_orders', $id + $size, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/label/buy', 'POST', 'buy', 'edit_shop_orders', $id + $choice, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/label/cancel', 'POST', 'cancel', 'edit_shop_orders', $id, self::class );
		$ticket = [ 'ticket' => $id['id'] ];
		StoreAppApi::route( 'messages/(?P<ticket>\d+)/cargo/label', 'GET', 'label', 'edit_shop_orders', $ticket, self::class );
		StoreAppApi::route( 'messages/(?P<ticket>\d+)/cargo/label', 'POST', 'quote', 'edit_shop_orders', $ticket + $size, self::class );
		StoreAppApi::route( 'messages/(?P<ticket>\d+)/cargo/label/buy', 'POST', 'buy', 'edit_shop_orders', $ticket + $choice, self::class );
		StoreAppApi::route( 'messages/(?P<ticket>\d+)/cargo/label/cancel', 'POST', 'cancel', 'edit_shop_orders', $ticket, self::class );
	}

	/* ------------------------------------------------------------ The connection */

	private static function kept(): array {
		return (array) get_option( self::OPTION, [] ) + [ 'key' => '', 'org' => '', 'sender' => '', 'hook' => '', 'secret' => '', 'test' => false, 'desi' => 1 ];
	}

	private static function keep( array $change ): void {
		update_option( self::OPTION, $change + self::kept(), false );
	}

	public static function linked(): bool {
		return '' !== self::kept()['key'];
	}

	public static function on(): bool {
		return self::linked() && StoreAppConnections::runs( 'cargo-label' );
	}

	/**
	 * One question to Geliver.
	 *
	 * @return array|\WP_Error The whole answer; an error carries the panel's word, `link_down` when nobody knows what happened there.
	 */
	private static function call( string $method, string $path, ?array $body = null, ?string $key = null ) {
		$key ??= codela_decrypt_secret( self::kept()['key'] );
		if ( '' === $key ) {
			return StoreAppApi::fail( 'link_key', 409 );
		}
		$answer = wp_remote_request( self::API . $path, [
			'method'              => $method,
			'timeout'             => 'POST' === $method ? 30 : 15,
			'redirection'         => 0,
			'limit_response_size' => 2 * MB_IN_BYTES,
			'user-agent'          => 'Codela/' . CODELA_VERSION,
			'headers'             => [ 'Authorization' => 'Bearer ' . $key, 'Accept' => 'application/json', 'Content-Type' => 'application/json' ],
			'body'                => null === $body ? null : (string) wp_json_encode( $body ),
		] );
		$status = (int) wp_remote_retrieve_response_code( $answer );
		$data   = json_decode( (string) wp_remote_retrieve_body( $answer ), true );
		if ( 401 === $status || 403 === $status ) {
			return StoreAppApi::fail( 'link_key', 409 );
		}
		if ( is_wp_error( $answer ) || $status >= 500 || ! is_array( $data ) ) {
			$known = is_array( $data ) ? self::ERRORS[ (string) ( $data['code'] ?? '' ) ] ?? '' : '';
			return StoreAppApi::fail( $known ?: 'link_down', $known ? 409 : 502 );
		}
		if ( $status >= 400 || false === ( $data['result'] ?? true ) ) {
			return StoreAppApi::fail( self::ERRORS[ (string) ( $data['code'] ?? '' ) ] ?? 'label_failed', 409 );
		}
		return $data;
	}

	private static function said( $problem, string $code ): bool {
		return is_wp_error( $problem ) && $code === $problem->get_error_message();
	}

	/** What the page Bağlantılar needs. The key itself never comes back. */
	public static function link(): array {
		$kept = self::kept();
		$out  = [ 'can' => StoreAppConnections::allowed(), 'on' => self::on(), 'test' => (bool) $kept['test'], 'sender' => '' !== $kept['sender'], 'balance' => null, 'broken' => '' ];
		if ( ! $out['on'] ) {
			return $out;
		}
		$me = self::call( 'GET', '/organizations/me' );
		if ( is_wp_error( $me ) ) {
			$out['broken'] = $me->get_error_message();
			return $out;
		}
		$sender = (string) ( $me['data']['defaultSenderAddressID'] ?? '' );
		if ( $sender !== $kept['sender'] ) {
			self::keep( [ 'sender' => $sender ] );
			$out['sender'] = '' !== $sender;
		}
		$balance        = self::call( 'GET', '/organizations/' . rawurlencode( $kept['org'] ) . '/balance' );
		$out['balance'] = ! is_wp_error( $balance ) && is_numeric( $balance['data'] ?? null ) ? round( (float) $balance['data'], 2 ) : null;
		return $out;
	}

	public static function connect( \WP_REST_Request $request ) {
		if ( ! StoreAppConnections::allowed() ) {
			return StoreAppApi::fail( 'forbidden', 403 );
		}
		$key = trim( (string) $request['key'] );
		if ( ! preg_match( '/^[\x21-\x7E]{8,2000}$/', $key ) ) {
			return StoreAppApi::fail( 'link_key' );
		}
		$me = self::call( 'GET', '/organizations/me', null, $key );
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		$org    = (string) ( $me['data']['organizationID'] ?? '' );
		$sealed = codela_encrypt_secret( $key );
		if ( ! preg_match( '/^[A-Za-z0-9-]{8,64}$/', $org ) || ! codela_secret_is_encrypted( $sealed ) ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		self::unhook();
		self::keep( [ 'key' => $sealed, 'org' => $org, 'sender' => (string) ( $me['data']['defaultSenderAddressID'] ?? '' ), 'hook' => '', 'secret' => '' ] );
		// Geliver tells us when a parcel moves; where it cannot reach the shop the hourly look does the same work.
		$url = rest_url( StoreAppApi::NS . '/geliver' );
		if ( str_starts_with( $url, 'https://' ) ) {
			$hook   = self::call( 'POST', '/webhook', [ 'type' => 'TRACK_UPDATED', 'url' => $url ] );
			$secret = is_wp_error( $hook ) ? '' : codela_encrypt_secret( (string) ( $hook['data']['secret'] ?? '' ) );
			if ( codela_secret_is_encrypted( $secret ) ) {
				self::keep( [ 'hook' => (string) ( $hook['data']['id'] ?? '' ), 'secret' => $secret ] );
			}
		}
		StoreAppConnections::open( 'cargo-label' );
		if ( ! wp_next_scheduled( self::SWEEP ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::SWEEP );
		}
		return StoreAppConnections::links();
	}

	private static function unhook(): void {
		$hook = self::kept()['hook'];
		if ( '' !== $hook ) {
			self::call( 'DELETE', '/webhook/' . rawurlencode( $hook ) );
		}
	}

	/** Labels already made stay with their orders; nothing is asked or bought any more. */
	public static function disconnect(): array {
		self::unhook();
		self::keep( [ 'key' => '', 'org' => '', 'sender' => '', 'hook' => '', 'secret' => '', 'test' => false ] );
		wp_clear_scheduled_hook( self::SWEEP );
		StoreAppConnections::close( 'cargo-label' );
		return StoreAppConnections::links();
	}

	/** Free sample labels: Geliver moves such a parcel one step whenever it is asked about. Only for whoever sets the shop up. */
	public static function practise( \WP_REST_Request $request ) {
		if ( ! current_user_can( 'manage_options' ) || ! self::on() ) {
			return StoreAppApi::fail( 'forbidden', 403 );
		}
		self::keep( [ 'test' => (bool) $request['on'] ] );
		return StoreAppConnections::links();
	}

	/* ------------------------------------------------------------ An order's label */

	private static function data( \WC_Order $order, int $ticket = 0 ): array {
		if ( $ticket ) {
			// Read again from the database: another request may have written since.
			wp_cache_delete( $ticket, 'post_meta' );
		}
		$data = $ticket ? get_post_meta( $ticket, self::META, true ) : $order->get_meta( self::META );
		return is_array( $data ) ? $data : [];
	}

	private static function store( \WC_Order $order, array $data, int $ticket = 0 ): void {
		$open = ! empty( $data['label'] ) && ! in_array( $data['label']['state'], [ 'DELIVERED', 'RETURNED', 'CANCELED' ], true ) && ! in_array( $data['label']['sub'], [ 'package_lost' ], true );
		if ( $ticket ) {
			update_post_meta( $ticket, self::META, wp_slash( $data ) );
			update_post_meta( $ticket, self::NUMBER, (string) ( $data['id'] ?? '' ) );
			$open ? update_post_meta( $ticket, self::OPEN, '1' ) : delete_post_meta( $ticket, self::OPEN );
			return;
		}
		// Only the outgoing label. The order can lose that label or the carrier can cancel it.
		if ( empty( $data['label'] ) || in_array( $data['label']['state'], [ 'CANCELED', 'CANCELLED' ], true ) ) {
			$order->delete_meta_data( Ledger::DELIVERY );
		}
		$order->update_meta_data( self::META, $data );
		$order->update_meta_data( self::NUMBER, (string) ( $data['id'] ?? '' ) );
		if ( $open ) {
			$order->update_meta_data( self::OPEN, '1' );
		} else {
			$order->delete_meta_data( self::OPEN );
		}
		$order->save();
	}

	/**
	 * What a door is about: the order, and the return request when the parcel comes from the customer. The request is
	 * taken from the address alone, never from what was sent along. Only numbers: the order itself is read under the
	 * lock, or an answer from before it would be believed.
	 *
	 * @return array{0:int,1:int}|\WP_Error
	 */
	private static function whose( \WP_REST_Request $request ) {
		$ticket = (int) ( $request->get_url_params()['ticket'] ?? 0 );
		$id     = $ticket ? StoreAppPeople::order_of( $ticket ) : (int) $request['id'];
		return $id ? [ $id, $ticket ] : StoreAppApi::fail( 'missing', 404 );
	}

	/** Whether a label may be made now: the order waits to be sent, or the return was approved. */
	private static function open( \WC_Order $order, int $ticket ): bool {
		return empty( self::data( $order, $ticket )['label'] ) && ( $ticket ? StoreAppPeople::approved( $ticket ) : 'ship' === StoreAppApi::next_step( $order ) );
	}

	/** The label that was bought for the order, or for a return request; null when there is none. */
	public static function of( \WC_Order $order, int $ticket = 0 ): ?array {
		$label = self::data( $order, $ticket )['label'] ?? null;
		if ( ! is_array( $label ) ) {
			return null;
		}
		return array_intersect_key( $label, array_flip( [ 'code', 'price', 'at', 'barcode', 'tracking', 'url', 'state', 'sub', 'test' ] ) ) + [ 'firm' => self::firm( $label['code'] ), 'carrier' => self::FIRMS[ $label['code'] ][1] ?? '' ];
	}

	private static function firm( string $code ): string {
		return self::FIRMS[ $code ][0] ?? ucwords( strtolower( str_replace( '_', ' ', $code ) ) );
	}

	/** Only pages of Geliver itself are ever opened from the panel. */
	private static function safe( string $url ): string {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return str_starts_with( $url, 'https://' ) && ( 'geliver.io' === $host || str_ends_with( $host, '.geliver.io' ) ) ? esc_url_raw( $url, [ 'https' ] ) : '';
	}

	public static function phone( string $phone ): string {
		$digits = preg_replace( '/^00/', '', (string) preg_replace( '/\D/', '', $phone ) );
		if ( 10 === strlen( $digits ) ) {
			$digits = '90' . $digits;
		} elseif ( 11 === strlen( $digits ) && '0' === $digits[0] ) {
			$digits = '9' . $digits;
		}
		return preg_match( '/^90\d{10}$/', $digits ) ? '+' . $digits : '';
	}

	/** Where the parcel goes, or the reason why it cannot. */
	private static function address( \WC_Order $order ) {
		$side  = $order->has_shipping_address() ? 'shipping' : 'billing';
		$get   = static fn( string $part ): string => trim( StoreAppApi::text( (string) $order->{"get_{$side}_{$part}"}() ) );
		$phone = self::phone( (string) $order->get_shipping_phone() ) ?: self::phone( (string) $order->get_billing_phone() );
		if ( 'TR' !== ( $get( 'country' ) ?: 'TR' ) ) {
			return StoreAppApi::fail( 'label_abroad', 409 );
		}
		if ( '' === $phone ) {
			return StoreAppApi::fail( 'label_phone', 409 );
		}
		$name = trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) ) ?: $get( 'company' );
		$line = trim( implode( ' ', array_filter( [ StoreAppApi::text( StoreAppApi::neighborhood( $order, $side ) ), $get( 'address_1' ), $get( 'address_2' ) ] ) ) );
		if ( '' === $name || '' === $line || '' === $get( 'city' ) || ! preg_match( '/^TR(\d{2})$/', $get( 'state' ), $city ) ) {
			return StoreAppApi::fail( 'label_address', 409 );
		}
		return array_filter( [
			'name'         => $name,
			'email'        => $order->get_billing_email() ?: (string) get_option( 'woocommerce_email_from_address' ),
			'phone'        => $phone,
			'address1'     => $line,
			'countryCode'  => 'TR',
			'cityCode'     => $city[1],
			'districtName' => $get( 'city' ),
			'zip'          => $get( 'postcode' ),
		] );
	}

	/** Paid at the door: the courier must collect exactly this. */
	private static function due( \WC_Order $order ): float {
		return 'cod' === $order->get_payment_method() ? round( (float) $order->get_total() - (float) $order->get_total_refunded(), 2 ) : 0.0;
	}

	/** Weight or volume of the goods, whichever is more; a shop that has written neither starts from its last answer. */
	private static function desi( \WC_Order $order ): int {
		return min( self::DESI, max( 1, self::measured( $order ) ?: (int) self::kept()['desi'] ) );
	}

	/** What the goods themselves say, 0 when nobody has written their weight or size. */
	private static function measured( \WC_Order $order ): int {
		$weight = 0.0;
		$volume = 0.0;
		foreach ( $order->get_items() as $id => $item ) {
			$product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
			if ( ! $product || ! $product->needs_shipping() ) {
				continue;
			}
			$count   = Parcels::count( $order, $id, (int) $item->get_quantity() );
			$weight += (float) wc_get_weight( (float) $product->get_weight(), 'kg' ) * $count;
			$volume += (float) wc_get_dimension( (float) $product->get_length(), 'cm' ) * (float) wc_get_dimension( (float) $product->get_width(), 'cm' ) * (float) wc_get_dimension( (float) $product->get_height(), 'cm' ) * $count;
		}
		return (int) ceil( round( max( $weight, $volume / 3000 ), 3 ) );
	}

	private static function goods( \WC_Order $order ): array {
		$goods = [];
		foreach ( $order->get_items() as $id => $item ) {
			$count = Parcels::count( $order, $id, (int) $item->get_quantity() );
			if ( $count > 0 ) {
				$goods[] = [ 'title' => mb_substr( StoreAppApi::text( $item->get_name() ), 0, 120 ), 'quantity' => $count ];
			}
		}
		return $goods ?: [ [ 'title' => 'Sipariş ' . $order->get_order_number(), 'quantity' => 1 ] ];
	}

	/** Everything a price depends on: when one of these changes, the old prices are gone. */
	private static function mark( \WC_Order $order, array $address, int $desi, int $ticket = 0 ): string {
		return md5( (string) wp_json_encode( [ $address, $ticket ? 'back' : self::due( $order ), $desi, (bool) self::kept()['test'], self::kept()['org'] ] ) );
	}

	/** @return array<int,array> The offers, cheapest first; those that do not collect the money are left out of an order paid at the door. */
	private static function offers( array $shipment, bool $door ): array {
		$list = [];
		foreach ( (array) ( $shipment['offers']['list'] ?? [] ) as $offer ) {
			$service = (string) ( $offer['providerServiceCode'] ?? '' );
			$code    = strtoupper( (string) ( $offer['providerCode'] ?? strtok( $service, '_' ) ) );
			$id      = (string) ( $offer['id'] ?? '' );
			if ( ! preg_match( '/^[A-Za-z0-9-]{8,64}$/', $id ) || ! is_numeric( $offer['totalAmount'] ?? null ) || $door && 'GELIVER' !== $code && ! str_contains( $service, 'KAPIDA' ) ) {
				continue;
			}
			$list[] = [
				'id'    => $id,
				'code'  => $code,
				'firm'  => self::firm( $code ),
				'price' => round( (float) $offer['totalAmount'], 2 ),
				'days'  => (int) round( (float) ( $offer['averageEstimatedTime'] ?? 0 ) / ( DAY_IN_SECONDS * 1e9 ) ) ?: (int) ( $offer['averageEstimatedTimeHumanReadible'] ?? 0 ),
				// The shop's own contract with a firm, kept in its Geliver account.
				'own'   => ! empty( $offer['isProviderAccountOffer'] ),
			];
		}
		usort( $list, static fn( $a, $b ) => $a['price'] <=> $b['price'] );
		return $list;
	}

	/** An order that is waiting to be sent, or the refusal. */
	private static function waiting( int $id, int $ticket ) {
		$order = StoreAppApi::load_order( $id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		if ( ! self::on() ) {
			return StoreAppApi::fail( 'link_key', 409 );
		}
		return self::open( $order, $ticket ) ? $order : StoreAppApi::fail( 'changed', 409 );
	}

	private static function page( \WC_Order $order, int $ticket, ?array $shipment = null ): array {
		$address = self::address( $order );
		$data    = self::data( $order, $ticket );
		$due     = $ticket ? 0.0 : self::due( $order );
		$done    = $shipment && (float) ( $shipment['offers']['percentageCompleted'] ?? 0 ) >= 100;
		return [
			'id'     => $order->get_id(),
			'number' => $order->get_order_number(),
			'name'   => trim( StoreAppApi::text( $order->get_formatted_shipping_full_name() ) ) ?: trim( StoreAppApi::text( $order->get_formatted_billing_full_name() ) ),
			'on'     => self::on(),
			'open'   => self::on() && self::open( $order, $ticket ),
			'why'    => is_wp_error( $address ) ? $address->get_error_message() : '',
			'due'    => $due,
			'desi'   => (int) ( $data['desi'] ?? 0 ) ?: self::desi( $order ),
			'offers' => $shipment ? self::offers( $shipment, $due > 0 ) : null,
			'done'   => $done,
			'label'  => self::of( $order, $ticket ),
		] + ( $ticket ? [ 'given' => StoreAppPeople::given( $ticket ) ] : [] );
	}

	/**
	 * "Toplu barkod": the last month's orders that wait to be sent, the oldest first, and the labels that wait for the
	 * courier. Prices are asked and labels bought through each order's own door, one after another.
	 */
	public static function labels( \WP_REST_Request $request ): array {
		$out = [ 'on' => self::on(), 'test' => (bool) self::kept()['test'], 'balance' => null, 'broken' => '', 'rows' => [], 'ready' => [], 'more' => false ];
		if ( ! $out['on'] ) {
			return $out;
		}
		// The page that prints needs neither the balance nor the orders that wait.
		if ( ! $request['ready'] ) {
			$out = array_intersect_key( self::link(), $out ) + $out;
		}
		$line = static fn( \WC_Order $order ): array => [ 'id' => $order->get_id(), 'number' => $order->get_order_number(), 'name' => trim( StoreAppApi::text( $order->get_formatted_shipping_full_name() ) ) ?: StoreAppApi::buyer( $order ) ];
		$query = [ 'type' => 'shop_order', 'status' => 'processing', 'limit' => 50, 'orderby' => 'date', 'order' => 'ASC', 'date_created' => '>=' . ( time() - 30 * DAY_IN_SECONDS ) ];
		for ( $page = 1; $page <= 10 && ! $out['more'] && ! $request['ready'] && ! $out['broken']; $page++ ) {
			$orders = wc_get_orders( $query + [ 'page' => $page ] );
			foreach ( $orders as $order ) {
				if ( ! $order instanceof \WC_Order || 'ship' !== StoreAppApi::next_step( $order ) || ! empty( self::data( $order )['label'] ) ) {
					continue;
				}
				if ( count( $out['rows'] ) >= self::AT_ONCE ) {
					$out['more'] = true;
					break;
				}
				$address       = self::address( $order );
				$data          = self::data( $order );
				$desi          = (int) ( $data['desi'] ?? 0 ) ?: self::desi( $order );
				$out['rows'][] = $line( $order ) + [
					'city'  => trim( StoreAppApi::text( $order->get_shipping_city() ?: $order->get_billing_city() ) ),
					'desi'  => $desi,
					'due'   => self::due( $order ),
					'why'   => is_wp_error( $address ) ? $address->get_error_message() : '',
					// Prices asked for before still hold.
					'asked' => ! is_wp_error( $address ) && ! empty( $data['id'] ) && ( $data['mark'] ?? '' ) === self::mark( $order, $address, $desi ),
				];
			}
			if ( count( $orders ) < 50 ) {
				break;
			}
		}
		$late = 5;
		foreach ( wc_get_orders( [ 'type' => 'shop_order', 'limit' => 100, 'orderby' => 'date', 'order' => 'ASC', 'meta_key' => self::OPEN, 'meta_value' => '1' ] ) as $order ) { // phpcs:ignore WordPress.DB.SlowDBQuery -- Only parcels under way.
			$label = self::of( $order );
			// A label whose file was not ready yet when it was bought.
			if ( $request['ready'] && $label && 'PRE_TRANSIT' === $label['state'] && ! $label['url'] && $late-- > 0 && ! is_wp_error( self::follow( $order->get_id() ) ) ) {
				$label = self::of( wc_get_order( $order->get_id() ) );
			}
			if ( $label && 'PRE_TRANSIT' === $label['state'] && $label['url'] ) {
				$out['ready'][] = $line( $order ) + [ 'firm' => $label['firm'], 'at' => $label['at'] ];
			}
		}
		return $out;
	}

	/** The label's PDF, so that the panel can put many into one and print them together. */
	public static function file( \WP_REST_Request $request ) {
		$order = StoreAppApi::load_order( (int) $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$url = self::safe( (string) ( self::of( $order )['url'] ?? '' ) );
		if ( '' === $url ) {
			return StoreAppApi::fail( 'missing', 404 );
		}
		$answer = wp_safe_remote_get( $url, [ 'timeout' => 20, 'redirection' => 3, 'limit_response_size' => 5 * MB_IN_BYTES, 'user-agent' => 'Codela/' . CODELA_VERSION ] );
		$file   = (string) wp_remote_retrieve_body( $answer );
		if ( 200 !== wp_remote_retrieve_response_code( $answer ) || ! str_starts_with( $file, '%PDF-' ) || strlen( $file ) >= 5 * MB_IN_BYTES ) {
			return StoreAppApi::fail( 'label_file', 502 );
		}
		add_filter( 'rest_pre_serve_request', static function ( $served, $result ) use ( $file ) {
			if ( $served || 200 !== $result->get_status() ) {
				return $served;
			}
			echo $file; // phpcs:ignore WordPress.Security.EscapeOutput -- A PDF from Geliver, handed to the panel's own script.
			return true;
		}, 10, 2 );
		return new \WP_REST_Response( null, 200, [ 'Content-Type' => 'application/pdf', 'Content-Length' => (string) strlen( $file ), 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff' ] );
	}

	public static function label( \WP_REST_Request $request ) {
		$whose = self::whose( $request );
		if ( is_wp_error( $whose ) ) {
			return $whose;
		}
		[ $id, $ticket ] = $whose;
		$order = StoreAppApi::load_order( $id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		$data    = self::data( $order, $ticket );
		$address = self::address( $order );
		// The code is what the customer waits for; some firms give it a moment after the purchase.
		if ( $ticket && ! empty( $data['label'] ) && '' === $data['label']['barcode'] && self::on() ) {
			self::follow( $order->get_id(), $ticket );
		}
		$fresh = empty( $data['label'] ) && ! empty( $data['id'] ) && self::on() && ! is_wp_error( $address ) && ( $data['mark'] ?? '' ) === self::mark( $order, $address, (int) $data['desi'], $ticket );
		if ( ! $fresh ) {
			return self::page( $order, $ticket );
		}
		$shipment = self::call( 'GET', '/shipments/' . rawurlencode( $data['id'] ) );
		if ( is_wp_error( $shipment ) ) {
			return self::page( $order, $ticket );
		}
		if ( ! empty( $shipment['data']['acceptedOfferID'] ) ) {
			$found = StoreAppApi::alone( $order->get_id(), static function () use ( $order, $ticket, $shipment ) {
				$now = wc_get_order( $order->get_id() );
				return empty( self::data( $now, $ticket )['label'] ) ? self::attach( $now, $ticket, (array) $shipment['data'] ) : true;
			} );
			return is_wp_error( $found ) ? $found : self::page( wc_get_order( $order->get_id() ), $ticket );
		}
		return self::page( $order, $ticket, (array) ( $shipment['data'] ?? [] ) );
	}

	/** Prices for a parcel of this size. Nothing is bought; a list asked for before is thrown away at Geliver. */
	public static function quote( \WP_REST_Request $request ) {
		$whose = self::whose( $request );
		if ( is_wp_error( $whose ) ) {
			return $whose;
		}
		[ $id, $ticket ] = $whose;
		return StoreAppApi::alone( $id, static function () use ( $request, $id, $ticket ) {
			$order = self::waiting( $id, $ticket );
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			$address = self::address( $order );
			if ( is_wp_error( $address ) ) {
				return $address;
			}
			$kept = self::kept();
			if ( '' === $kept['sender'] ) {
				$kept['sender'] = self::link()['sender'] ? self::kept()['sender'] : '';
				if ( '' === $kept['sender'] ) {
					return StoreAppApi::fail( 'label_sender', 409 );
				}
			}
			$desi = (int) $request['desi'];
			$side = (string) round( ( $desi * 3000 ) ** ( 1 / 3 ), 1 );
			$due  = $ticket ? 0.0 : self::due( $order );
			$old  = self::data( $order, $ticket );
			// A purchase whose answer never came may have gone through: that label is not thrown away.
			if ( ! empty( $old['tried'] ) ) {
				$before = self::call( 'GET', '/shipments/' . rawurlencode( $old['id'] ) );
				if ( is_wp_error( $before ) ) {
					return $before;
				}
				if ( ! empty( $before['data']['acceptedOfferID'] ) ) {
					self::attach( $order, $ticket, (array) $before['data'] );
					return self::page( wc_get_order( $order->get_id() ), $ticket );
				}
			}
			$made = self::call( 'POST', '/shipments', [
				'test'             => (bool) $kept['test'],
				'senderAddressID'  => $kept['sender'],
				'recipientAddress' => $address,
				'length'           => $side,
				'width'            => $side,
				'height'           => $side,
				'distanceUnit'     => 'cm',
				'weight'           => (string) $desi,
				'massUnit'         => 'kg',
				'items'            => self::goods( $order ),
				// Coming back: the addresses stay as they are, Geliver turns the way round itself.
			] + ( $ticket ? [ 'isReturn' => true ] : [
				'productPaymentOnDelivery' => $due > 0,
				'order'                    => [
					'sourceCode'          => 'API',
					'sourceIdentifier'    => home_url( '/' ),
					'orderNumber'         => $order->get_order_number(),
					'totalAmount'         => (string) ( $due > 0 ? $due : round( (float) $order->get_total(), 2 ) ),
					'totalAmountCurrency' => 'TL',
				],
			] ) );
			if ( is_wp_error( $made ) ) {
				return $made;
			}
			$id = (string) ( $made['data']['id'] ?? '' );
			if ( ! preg_match( '/^[A-Za-z0-9-]{8,64}$/', $id ) ) {
				return StoreAppApi::fail( 'label_failed', 502 );
			}
			if ( ! empty( $old['id'] ) && empty( $old['label'] ) ) {
				self::call( 'DELETE', '/shipments/' . rawurlencode( $old['id'] ) );
			}
			self::store( $order, [ 'id' => $id, 'desi' => $desi, 'test' => (bool) $kept['test'], 'mark' => self::mark( $order, $address, $desi, $ticket ) ], $ticket );
			if ( ! self::measured( $order ) ) {
				self::keep( [ 'desi' => $desi ] );
			}
			return self::page( $order, $ticket, (array) $made['data'] );
		} );
	}

	/** Buy the offer the person has seen, for the price they have seen. The code of a return goes to the customer at once. */
	public static function buy( \WP_REST_Request $request ) {
		$whose = self::whose( $request );
		if ( is_wp_error( $whose ) ) {
			return $whose;
		}
		[ $id, $ticket ] = $whose;
		return StoreAppApi::alone( $id, static function () use ( $request, $id, $ticket ) {
			$order = self::waiting( $id, $ticket );
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			$data    = self::data( $order, $ticket );
			$address = self::address( $order );
			if ( is_wp_error( $address ) || empty( $data['id'] ) || ( $data['mark'] ?? '' ) !== self::mark( $order, $address, (int) $data['desi'], $ticket ) ) {
				return StoreAppApi::fail( 'changed', 409 );
			}
			$look = static fn() => self::call( 'GET', '/shipments/' . rawurlencode( $data['id'] ) );
			$now  = $look();
			if ( is_wp_error( $now ) ) {
				return $now;
			}
			// Bought a moment ago, but the answer never reached us: it is this label.
			if ( empty( $now['data']['acceptedOfferID'] ) ) {
				$offer = array_values( array_filter( self::offers( (array) $now['data'], ! $ticket && self::due( $order ) > 0 ), static fn( $one ) => $one['id'] === $request['offer'] ) )[0] ?? null;
				if ( ! $offer || abs( $offer['price'] - (float) $request['price'] ) >= 0.005 ) {
					return StoreAppApi::fail( 'changed', 409 );
				}
				self::store( $order, [ 'tried' => time() ] + $data, $ticket );
				$paid = self::call( 'POST', '/transactions', [ 'offerID' => $offer['id'] ] );
				if ( is_wp_error( $paid ) && ! self::said( $paid, 'link_down' ) && ! self::said( $paid, 'changed' ) ) {
					return $paid;
				}
				$now = is_wp_error( $paid ) || empty( $paid['data']['shipment']['id'] ) ? $look() : [ 'data' => $paid['data']['shipment'] ];
				if ( is_wp_error( $now ) || empty( $now['data']['acceptedOfferID'] ) ) {
					return StoreAppApi::fail( is_wp_error( $paid ) && self::said( $paid, 'changed' ) ? 'changed' : 'label_unsure', 502 );
				}
			}
			self::attach( $order, $ticket, (array) $now['data'], $offer ?? null );
			if ( $ticket ) {
				StoreAppPeople::hand( $ticket, (array) self::of( $order, $ticket ) );
				return self::page( $order, $ticket );
			}
			return StoreAppApi::order_detail( wc_get_order( $order->get_id() ) );
		} );
	}

	/** The label is bought: from here on it belongs to the order, or to the return request. */
	private static function attach( \WC_Order $order, int $ticket, array $shipment, ?array $offer = null ): bool {
		$data  = self::data( $order, $ticket );
		$code  = strtoupper( (string) ( $shipment['providerCode'] ?? '' ) ) ?: ( $offer['code'] ?? '' );
		$price = $offer['price'] ?? round( (float) ( $shipment['totalAmount'] ?? 0 ), 2 );
		$label = self::read( $shipment, [ 'code' => $code, 'price' => $price, 'at' => time(), 'barcode' => '', 'tracking' => '', 'url' => '', 'state' => 'PRE_TRANSIT', 'sub' => '', 'test' => ! empty( $shipment['test'] ) ] );
		// A quote is not a cost. Identify the accepted offer even after a lost response.
		if ( ! $ticket ) {
			$order->delete_meta_data( Ledger::DELIVERY );
			$accepted = (string) ( $shipment['acceptedOfferID'] ?? '' );
			$chosen = $offer && $offer['id'] === $accepted ? $offer : null;
			foreach ( self::offers( $shipment, false ) as $candidate ) {
				if ( $candidate['id'] === $accepted ) {
					$chosen = $candidate;
					break;
				}
			}
			$unit = strtoupper( (string) ( $shipment['totalAmountCurrency'] ?? 'TRY' ) );
			if ( $chosen && empty( $chosen['own'] ) && empty( $data['test'] ) && ! $label['test']
				&& (string) ( $shipment['id'] ?? '' ) === (string) ( $data['id'] ?? '' )
				&& 'TRY' === $order->get_currency() && in_array( $unit, [ 'TL', 'TRY' ], true )
				&& is_finite( $chosen['price'] ) && $chosen['price'] >= 0 ) {
				$order->update_meta_data( Ledger::DELIVERY, (int) round( $chosen['price'] * 100 ) );
			}
		}
		unset( $data['tried'] );
		self::store( $order, [ 'label' => $label, 'seen' => time() ] + $data, $ticket );
		$order->add_order_note( sprintf( '%4$s çıkarıldı: %1$s, %2$s. Barkod: %3$s', self::firm( $code ), StoreAppApi::text( wp_strip_all_tags( wc_price( $price ) ) ), $label['barcode'], $ticket ? 'İade barkodu' : 'Kargo barkodu' ), 0, true );
		return true;
	}

	/** What a shipment says, read into the label. */
	private static function read( array $shipment, array $label ): array {
		$text = static fn( $value ): string => is_scalar( $value ) ? mb_substr( sanitize_text_field( (string) $value ), 0, 80 ) : '';
		$new  = [
			'barcode'  => $text( $shipment['barcode'] ?? '' ),
			'tracking' => $text( $shipment['trackingNumber'] ?? '' ),
			'url'      => self::safe( (string) ( $shipment['labelURL'] ?? '' ) ),
			'state'    => strtoupper( $text( $shipment['trackingStatus']['trackingStatusCode'] ?? '' ) ),
			'sub'      => strtolower( $text( $shipment['trackingStatus']['trackingSubStatusCode'] ?? '' ) ),
		];
		return array_filter( $new, static fn( $value ) => '' !== $value ) + $label;
	}

	public static function cancel( \WP_REST_Request $request ) {
		$whose = self::whose( $request );
		if ( is_wp_error( $whose ) ) {
			return $whose;
		}
		[ $id, $ticket ] = $whose;
		return StoreAppApi::alone( $id, static function () use ( $id, $ticket ) {
			$order = StoreAppApi::load_order( $id );
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			$data = self::data( $order, $ticket );
			if ( empty( $data['label'] ) || 'PRE_TRANSIT' !== $data['label']['state'] ) {
				return StoreAppApi::fail( 'changed', 409 );
			}
			$gone = self::call( 'DELETE', '/shipments/' . rawurlencode( $data['id'] ) );
			if ( is_wp_error( $gone ) ) {
				return $gone;
			}
			$order->add_order_note( sprintf( '%3$s iptal edildi: %1$s, %2$s', self::firm( $data['label']['code'] ), $data['label']['barcode'], $ticket ? 'İade barkodu' : 'Kargo barkodu' ), 0, true );
			self::store( $order, [ 'desi' => $data['desi'] ], $ticket );
			if ( $ticket ) {
				StoreAppPeople::unhand( $ticket );
				return self::page( $order, $ticket );
			}
			return StoreAppApi::order_detail( wc_get_order( $order->get_id() ) );
		} );
	}

	/* ------------------------------------------------------------ The parcel moves */

	/** Ask Geliver about one order's parcel and let the order follow. */
	private static function follow( int $id, int $ticket = 0 ) {
		return StoreAppApi::alone( $id, static function () use ( $id, $ticket ) {
			$order = wc_get_order( $id );
			$data  = $order instanceof \WC_Order ? self::data( $order, $ticket ) : [];
			if ( empty( $data['label'] ) || ! self::on() ) {
				return true;
			}
			$now = self::call( 'GET', '/shipments/' . rawurlencode( $data['id'] ) );
			if ( is_wp_error( $now ) ) {
				return $now;
			}
			$was           = $data['label'];
			$label         = self::read( (array) ( $now['data'] ?? [] ), $was );
			$data['label'] = $label;
			$data['seen']  = time();
			self::store( $order, $data, $ticket );
			if ( $ticket ) {
				self::returned( $order, $ticket, $label, $was );
				return true;
			}
			$carrier = self::FIRMS[ $label['code'] ][1] ?? '';
			$moving  = in_array( $label['state'], [ 'TRANSIT', 'DELIVERED' ], true );
			if ( $moving && 'ship' === StoreAppApi::next_step( $order ) ) {
				StoreAppApi::ship( $order, $carrier, $carrier ? $label['tracking'] : '', true );
			} elseif ( $moving && $carrier && '' === $was['tracking'] && '' !== $label['tracking'] && 'shipped' === $order->get_status() ) {
				// Some firms give the number only when the parcel is in their hands.
				StoreAppApi::ship( $order, $carrier, $label['tracking'], true );
			}
			$order = wc_get_order( $id );
			if ( 'DELIVERED' === $label['state'] && 'DELIVERED' !== $was['state'] && in_array( $order->get_status(), [ 'shipped', 'kargoda' ], true ) ) {
				$order->update_status( 'completed', 'Kargo teslim edildi.' );
				do_action( 'codela_shop_did', 'done' );
			}
			$bad = [ 'RETURNED' => 'Kargo geri dönüyor: alıcıya teslim edilemedi.', 'FAILURE' => 'package_lost' === $label['sub'] ? 'Kargo firması paketin kaybolduğunu bildirdi.' : 'Kargo dağıtılamıyor. Alıcıyı ara, adresi kontrol et.', 'CANCELED' => 'Kargo firması gönderiyi iptal etti.' ][ $label['state'] ] ?? '';
			if ( $bad && $label['state'] !== $was['state'] ) {
				$order->add_order_note( $bad );
			}
			// The firm will not carry it: a new label may be made.
			if ( 'CANCELED' === $label['state'] ) {
				self::store( $order, [ 'desi' => $data['desi'] ] );
			}
			return true;
		} );
	}

	/** A parcel on its way back changes nothing on the order by itself: the shop looks into it first, then gives the money back. */
	private static function returned( \WC_Order $order, int $ticket, array $label, array $was ): void {
		$news = $label['state'] === $was['state'] ? '' : [ 'TRANSIT' => 'İade paketi yola çıktı.', 'DELIVERED' => 'İade paketi mağazaya ulaştı.', 'FAILURE' => 'package_lost' === $label['sub'] ? 'Kargo firması iade paketinin kaybolduğunu bildirdi.' : 'İade paketi teslim edilemiyor.', 'RETURNED' => 'İade paketi müşteriye geri dönüyor.', 'CANCELED' => 'Kargo firması iade gönderisini iptal etti.' ][ $label['state'] ] ?? '';
		if ( $news ) {
			$order->add_order_note( $news );
		}
		if ( 'CANCELED' === $label['state'] ) {
			self::store( $order, [ 'desi' => (int) ( self::data( $order, $ticket )['desi'] ?? 0 ) ], $ticket );
			StoreAppPeople::unhand( $ticket );
		}
	}

	/** Every hour: parcels on their way that nobody has told us about for a while. */
	public static function sweep(): void {
		if ( ! self::on() ) {
			wp_clear_scheduled_hook( self::SWEEP );
			return;
		}
		$ages = [];
		foreach ( wc_get_orders( [ 'type' => 'shop_order', 'limit' => 300, 'return' => 'ids', 'orderby' => 'date', 'order' => 'DESC', 'meta_key' => self::OPEN, 'meta_value' => '1' ] ) as $id ) { // phpcs:ignore WordPress.DB.SlowDBQuery -- Once an hour, only parcels under way.
			$ages[ "$id 0" ] = (int) ( self::data( wc_get_order( $id ) )['seen'] ?? 0 );
		}
		foreach ( self::tickets( self::OPEN, '1' ) as $ticket ) {
			$ages[ (int) get_post_meta( $ticket, '_ticket_order_id', true ) . " $ticket" ] = (int) ( ( (array) get_post_meta( $ticket, self::META, true ) )['seen'] ?? 0 );
		}
		$ages = array_filter( $ages, static fn( $seen ) => $seen < time() - 3000 );
		asort( $ages );
		foreach ( array_slice( array_keys( $ages ), 0, 25 ) as $who ) {
			$done = self::follow( ...array_map( 'intval', explode( ' ', $who ) ) );
			// The key no longer works, or Geliver is away: the rest would hear the same.
			if ( self::said( $done, 'link_key' ) || self::said( $done, 'link_down' ) ) {
				return;
			}
		}
	}

	/** @return int[] Return requests with this mark on them, the newest first. */
	private static function tickets( string $key, string $value ): array {
		return get_posts( [ 'post_type' => 'codela_ticket', 'post_status' => 'publish', 'posts_per_page' => 100, 'fields' => 'ids', 'no_found_rows' => true, 'meta_key' => $key, 'meta_value' => $value ] ); // phpcs:ignore WordPress.DB.SlowDBQuery -- Once an hour, or for one signed notice.
	}

	public static function hear(): void {
		register_rest_route( StoreAppApi::NS, '/geliver', [
			'methods'             => 'POST',
			'callback'            => [ self::class, 'heard' ],
			'permission_callback' => [ self::class, 'signed' ],
		] );
	}

	/** Geliver signs "<time>.<delivery>.<body>" with the secret it gave once, when the connection was made. */
	public static function signed( \WP_REST_Request $request ): bool {
		$secret = self::on() ? codela_decrypt_secret( self::kept()['secret'] ) : '';
		$time   = (string) $request->get_header( 'x_geliver_timestamp' );
		$id     = (string) $request->get_header( 'x_geliver_delivery_id' );
		$sign   = (string) $request->get_header( 'x_geliver_signature' );
		return '' !== $secret && preg_match( '/^\d{9,11}$/', $time ) && abs( time() - (int) $time ) <= 300 && '' !== $id
			&& preg_match( '/^v1=([a-f0-9]{64})$/i', $sign, $m ) && hash_equals( hash_hmac( 'sha256', $time . '.' . $id . '.' . $request->get_body(), $secret ), strtolower( $m[1] ) );
	}

	/** The notice only says which parcel to ask about. */
	public static function heard( \WP_REST_Request $request ) {
		$body = json_decode( $request->get_body(), true );
		$ship = is_array( $body ) && is_string( $body['data']['id'] ?? null ) ? $body['data']['id'] : '';
		$good = (bool) preg_match( '/^[A-Za-z0-9-]{8,64}$/', $ship );
		$ids  = $good ? wc_get_orders( [ 'type' => 'shop_order', 'limit' => 1, 'return' => 'ids', 'meta_key' => self::NUMBER, 'meta_value' => $ship ] ) : []; // phpcs:ignore WordPress.DB.SlowDBQuery -- One signed notice, one parcel.
		$back = $good && ! $ids ? self::tickets( self::NUMBER, $ship ) : [];
		$who  = $ids ? [ (int) $ids[0] ] : ( $back ? [ (int) get_post_meta( $back[0], '_ticket_order_id', true ), $back[0] ] : [] );
		// Busy or away: Geliver sends the notice again.
		return $who && is_wp_error( self::follow( ...$who ) ) ? new \WP_REST_Response( [ 'ok' => false ], 503 ) : [ 'ok' => true ];
	}
}
