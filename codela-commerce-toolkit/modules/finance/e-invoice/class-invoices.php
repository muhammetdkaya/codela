<?php
/**
 * Faturayı kes: an order's invoice through the shop's own account at an invoice firm (2.1 P1-43).
 *
 * KolayBi and Paraşüt make the official e-Fatura or e-Arşiv; Bizim Hesap takes the invoice in and the owner makes
 * it official there. One firm at a time. What each firm is told lives in its own class (firms/); here are
 * the connection, what an invoice says, and the walk from the first tap to the PDF on the order.
 *
 * - An invoice is a legal document: nothing is made before the person has seen the buyer, the VAT and the total,
 *   and `mark` ties the tap to exactly those.
 * - Every step is written on the order before the next one begins, and before a firm is asked for something that
 *   must not happen twice. A lost answer is looked for at the firm, never asked for blindly again.
 * - The walk goes on in the background when the person closes the page.
 */

namespace Codela\Modules\EInvoice;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppBill;
use Codela\Includes\StoreAppConnections;
use Codela\Includes\StoreAppTeam;
use Codela\Includes\StorePanel;
use Codela\Modules\CargoLabel\Geliver;
use Codela\Modules\Marketplaces\Markets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Invoices {

	private const OPTION = 'codela_biller';
	private const META   = '_codela_biller';
	/** The buyer as the firm knows them, to find their record there again. */
	/** Invoices on the page "Toplu fatura". */
	private const AT_ONCE = 30;
	private const BUYER  = '_codela_biller_buyer';
	/** On a product: its number at the firm, and the VAT rate its last invoice was made with. */
	private const GOODS  = '_codela_biller_goods';
	private const VAT    = '_codela_vat';
	private const GO     = 'codela_biller_go';
	private const DAY    = 'codela_biller_day';
	private const RATES  = [ 1, 10, 20 ];

	public const FIRMS = [
		'kolaybi'    => Firms\Kolaybi::class,
		'bizimhesap' => Firms\Bizimhesap::class,
		'parasut'    => Firms\Parasut::class,
	];

	/** The firm in the tracking module => the title and tax number that an internet sale's invoice carries (MKK and the firms' own pages, October 2026). */
	private const CARRIERS = [
		'aras'     => [ 'Aras Kargo', 'ARAS KARGO YURT İÇİ YURT DIŞI TAŞIMACILIK A.Ş.', '0720039666' ],
		'mng'      => [ 'DHL eCommerce (MNG)', 'MNG KARGO YURTİÇİ VE YURTDIŞI TAŞIMACILIK A.Ş.', '6080712084' ],
		'hepsijet' => [ 'HepsiJET', 'D FAST DAĞITIM HİZMETLERİ VE LOJİSTİK A.Ş.', '2650701090' ],
		'kolay'    => [ 'Kolay Gelsin', 'KOLAY GELSİN DAĞITIM HİZMETLERİ A.Ş.', '2910804196' ],
		'ptt'      => [ 'PTT Kargo', 'POSTA VE TELGRAF TEŞKİLATI A.Ş.', '7320068060' ],
		'surat'    => [ 'Sürat Kargo', 'PORT KARGO VE LOJİSTİK A.Ş.', '7321640262' ],
		'yurtici'  => [ 'Yurtiçi Kargo', 'YURTİÇİ KARGO SERVİSİ A.Ş.', '9860008925' ],
		'horoz'    => [ 'Horoz Lojistik', 'HOROZ LOJİSTİK KARGO HİZMETLERİ VE TİCARET A.Ş.', '4630097122' ],
		'tex'      => [ 'Trendyol Express', 'TRENDYOL LOJİSTİK A.Ş.', '8590921777' ],
	];
	/** A marketplace says who carries the parcel in words: a part of them => the firm. */
	private const SAID = [ 'trendyol express' => 'tex', 'hepsijet' => 'hepsijet', 'yurt' => 'yurtici', 'aras' => 'aras', 'mng' => 'mng', 'dhl' => 'mng', 'sürat' => 'surat', 'surat' => 'surat', 'ptt' => 'ptt', 'kolay gelsin' => 'kolay', 'horoz' => 'horoz' ];

	public static function boot(): void {
		add_action( self::GO, [ self::class, 'later' ] );
		add_action( self::DAY, [ self::class, 'day' ] );
	}

	public static function register(): void {
		$id   = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		$text = static fn( int $max ): array => [ 'type' => 'string', 'required' => true, 'minLength' => 1, 'maxLength' => $max ];
		StoreAppApi::route( 'links/kolaybi', 'POST', 'kolaybi', StorePanel::CAP, [ 'key' => $text( 500 ), 'channel' => $text( 200 ), 'test' => [ 'type' => 'boolean', 'default' => false ] ], self::class );
		StoreAppApi::route( 'links/bizimhesap', 'POST', 'bizimhesap', StorePanel::CAP, [ 'key' => $text( 100 ) ], self::class );
		StoreAppApi::route( 'links/parasut', 'POST', 'parasut', StorePanel::CAP, [ 'key' => $text( 300 ), 'secret' => $text( 500 ) ], self::class );
		StoreAppApi::route( 'links/parasut/return', 'POST', 'parasut_return', StorePanel::CAP, [ 'code' => $text( 3000 ), 'state' => $text( 100 ) ], self::class );
		StoreAppApi::route( 'links/parasut/company', 'POST', 'parasut_company', StorePanel::CAP, [ 'company' => $text( 20 ) ], self::class );
		StoreAppApi::route( 'links/biller/remove', 'POST', 'disconnect', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'bills', 'GET', 'bills', 'edit_shop_orders', [], self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/bill/make', 'GET', 'look', 'edit_shop_orders', $id, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/bill/make', 'POST', 'make', 'edit_shop_orders', $id + [
			'mark'    => [ 'type' => 'string', 'required' => true, 'pattern' => '^[a-f0-9]{32}$' ],
			'vat'     => [ 'type' => 'object', 'default' => [], 'additionalProperties' => [ 'type' => 'integer', 'enum' => self::RATES ] ],
			'carrier' => [ 'type' => 'string', 'default' => '', 'maxLength' => 40 ],
		], self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/bill/next', 'POST', 'next', 'edit_shop_orders', $id, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/bill/drop', 'POST', 'drop', 'edit_shop_orders', $id + [ 'made' => [ 'type' => 'boolean', 'default' => false ] ], self::class );
	}

	/* ------------------------------------------------------------ The connection */

	private static function kept(): array {
		return (array) get_option( self::OPTION, [] ) + [ 'firm' => '', 'secret' => '', 'account' => '', 'name' => '', 'test' => false, 'vat' => 0, 'carrier' => '', 'goods' => [], 'broken' => '', 'ask' => '', 'joined' => 0 ];
	}

	private static function keep( array $change ): void {
		update_option( self::OPTION, $change + self::kept(), false );
	}

	/** @return string The sealed form, or '' when this site cannot seal it: then nothing is kept. */
	private static function seal( array $secret ): string {
		$sealed = codela_encrypt_secret( (string) wp_json_encode( $secret ) );
		return codela_secret_is_encrypted( $sealed ) ? $sealed : '';
	}

	private static function open_seal( string $sealed ): array {
		$secret = '' === $sealed ? null : json_decode( codela_decrypt_secret( $sealed ), true );
		return is_array( $secret ) ? $secret : [];
	}

	/** What the connected firm's class keeps to itself: keys and passes. Never leaves the server. */
	public static function secret(): array {
		return self::open_seal( self::kept()['secret'] );
	}

	public static function keep_secret( array $change ): bool {
		$sealed = self::seal( $change + self::secret() );
		if ( '' !== $sealed ) {
			self::keep( [ 'secret' => $sealed ] );
		}
		return '' !== $sealed;
	}

	public static function test(): bool {
		return (bool) self::kept()['test'];
	}

	public static function linked(): bool {
		return isset( self::FIRMS[ self::kept()['firm'] ] );
	}

	public static function on(): bool {
		return self::linked() && StoreAppConnections::runs( 'e-invoice' );
	}

	/** May this person connect a firm, and is there none yet? */
	public static function offered(): bool {
		return ! self::on() && StoreAppConnections::allowed() && ! StoreAppTeam::duty();
	}

	/** What the page Bağlantılar needs. No key ever comes back. */
	public static function link(): array {
		$kept = self::kept();
		$ask  = self::open_seal( $kept['ask'] );
		return [
			'can'       => StoreAppConnections::allowed(),
			'firm'      => self::on() ? $kept['firm'] : '',
			'name'      => $kept['name'],
			'test'      => (bool) $kept['test'],
			'broken'    => $kept['broken'],
			'back'      => Firms\Parasut::back(),
			// Paraşüt has said yes, but the person has more than one company there.
			'companies' => ( $ask['until'] ?? 0 ) > time() ? array_values( (array) ( $ask['companies'] ?? [] ) ) : [],
		];
	}

	private static function answer(): array {
		return [ 'biller' => self::link() ];
	}

	/** The firm has let us in: from now on this is the shop's invoice firm. */
	private static function join( string $firm, array $secret, string $who, string $name = '', bool $test = false ) {
		$sealed = self::seal( $secret );
		if ( '' === $sealed ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		$account = substr( md5( $firm . '|' . $who . '|' . (int) $test ), 0, 12 );
		$old     = self::kept();
		self::keep( [ 'firm' => $firm, 'secret' => $sealed, 'account' => $account, 'name' => $name, 'test' => $test, 'goods' => $account === $old['account'] ? $old['goods'] : [], 'broken' => '', 'ask' => '', 'joined' => $account === $old['account'] && $old['joined'] ? $old['joined'] : time() ] );
		StoreAppConnections::open( 'e-invoice' );
		if ( ! wp_next_scheduled( self::DAY ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::DAY );
		}
		return self::answer();
	}

	public static function kolaybi( \WP_REST_Request $request ) {
		if ( ! StoreAppConnections::allowed() ) {
			return StoreAppApi::fail( 'forbidden', 403 );
		}
		// The firm's own practice ground is only for whoever sets the shop up.
		$test  = $request['test'] && current_user_can( 'manage_options' );
		$known = Firms\Kolaybi::enter( trim( $request['key'] ), trim( $request['channel'] ), $test );
		return is_wp_error( $known ) ? $known : self::join( 'kolaybi', $known, trim( $request['channel'] ) . '|' . md5( trim( $request['key'] ) ), '', $test );
	}

	public static function bizimhesap( \WP_REST_Request $request ) {
		$key = trim( $request['key'] );
		if ( ! StoreAppConnections::allowed() ) {
			return StoreAppApi::fail( 'forbidden', 403 );
		}
		return preg_match( '/^[A-Za-z0-9-]{8,64}$/', $key ) ? self::join( 'bizimhesap', [ 'key' => $key ], $key ) : StoreAppApi::fail( 'biller_key' );
	}

	/** Paraşüt asks the owner on its own page; what we need when they come back waits here, sealed, for a quarter of an hour. */
	public static function parasut( \WP_REST_Request $request ) {
		if ( ! StoreAppConnections::allowed() ) {
			return StoreAppApi::fail( 'forbidden', 403 );
		}
		$key    = trim( $request['key'] );
		$secret = trim( $request['secret'] );
		if ( ! preg_match( '/^[\x21-\x7E]{4,300}$/', $key ) || ! preg_match( '/^[\x21-\x7E]{8,500}$/', $secret ) ) {
			return StoreAppApi::fail( 'biller_key' );
		}
		$ask    = [ 'id' => $key, 'secret' => $secret, 'state' => bin2hex( random_bytes( 24 ) ), 'verifier' => bin2hex( random_bytes( 40 ) ), 'user' => get_current_user_id(), 'until' => time() + 15 * MINUTE_IN_SECONDS ];
		$sealed = self::seal( $ask );
		if ( '' === $sealed ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		self::keep( [ 'ask' => $sealed ] );
		return [ 'go' => Firms\Parasut::door( $ask ) ];
	}

	public static function parasut_return( \WP_REST_Request $request ) {
		$ask = self::open_seal( self::kept()['ask'] );
		if ( empty( $ask['state'] ) || $ask['until'] < time() || get_current_user_id() !== $ask['user'] || ! hash_equals( $ask['state'], (string) $request['state'] ) ) {
			return StoreAppApi::fail( 'biller_again', 409 );
		}
		// The answer is good for one try, whatever comes of it.
		self::keep( [ 'ask' => '' ] );
		$known = Firms\Parasut::enter( $ask, (string) $request['code'] );
		if ( is_wp_error( $known ) ) {
			return $known;
		}
		[ $secret, $companies ] = $known;
		if ( 1 === count( $companies ) ) {
			return self::join( 'parasut', [ 'company' => $companies[0]['id'] ] + $secret, $companies[0]['id'], $companies[0]['name'] );
		}
		$sealed = self::seal( [ 'user' => $ask['user'], 'until' => time() + 15 * MINUTE_IN_SECONDS, 'companies' => $companies, 'passes' => $secret ] );
		if ( '' === $sealed ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		self::keep( [ 'ask' => $sealed ] );
		return self::answer();
	}

	public static function parasut_company( \WP_REST_Request $request ) {
		$ask = self::open_seal( self::kept()['ask'] );
		$one = ( $ask['until'] ?? 0 ) > time() && get_current_user_id() === ( $ask['user'] ?? 0 ) ? array_values( array_filter( (array) ( $ask['companies'] ?? [] ), static fn( $c ) => $c['id'] === $request['company'] ) )[0] ?? null : null;
		return $one ? self::join( 'parasut', [ 'company' => $one['id'] ] + $ask['passes'], $one['id'], $one['name'] ) : StoreAppApi::fail( 'biller_again', 409 );
	}

	/** Invoices already made stay with their orders; nothing new is made. The shop's last VAT rate and cargo firm are its own habits. */
	public static function disconnect(): array {
		$kept = self::kept();
		update_option( self::OPTION, [ 'vat' => $kept['vat'], 'carrier' => $kept['carrier'], 'account' => $kept['account'], 'joined' => $kept['joined'] ], false );
		wp_clear_scheduled_hook( self::DAY );
		StoreAppConnections::close( 'e-invoice' );
		return self::answer();
	}

	/** Once a day: a pass that nobody has used for a while is changed for a new one before it dies. */
	public static function day(): void {
		if ( ! self::on() ) {
			wp_clear_scheduled_hook( self::DAY );
			return;
		}
		if ( 'parasut' === self::kept()['firm'] ) {
			self::ready( WEEK_IN_SECONDS );
		}
	}

	/** Paraşüt's pass lives five minutes. It is changed here, before an order is locked. */
	private static function ready( int $rest = 0 ) {
		$ready = 'parasut' === self::kept()['firm'] ? Firms\Parasut::ready( $rest ) : true;
		if ( is_wp_error( $ready ) && 'biller_key' === $ready->get_error_message() ) {
			self::keep( [ 'broken' => 'biller_key' ] );
		}
		return $ready;
	}

	/* ------------------------------------------------------------ What an invoice says */

	/** @return string The number the invoice carries: the buyer's own, or '' when there is none. */
	private static function number( \WC_Order $order, string $firm = '' ): string {
		if ( Markets::is( $order ) ) {
			return Markets::number( $order );
		}
		$class = '\\Codela\\Modules\\CheckoutPro\\Module';
		return codela_is_module_active( 'checkout-pro' ) && class_exists( $class ) ? ( new $class( null ) )->app_bill_number( $order, $firm ) : '';
	}

	private static function tax( \WC_Order $order ): array {
		$class = '\\Codela\\Modules\\CheckoutPro\\Module';
		return Markets::tax( $order ) ?? ( codela_is_module_active( 'checkout-pro' ) && class_exists( $class ) ? ( new $class( null ) )->app_bill( $order ) : [ 'company' => '', 'office' => '', 'field' => '', 'masked' => '' ] );
	}

	/** Who the invoice is made out to, without the number itself; or why it cannot be. */
	private static function buyer( \WC_Order $order ) {
		$get     = static fn( string $part ): string => trim( (string) preg_replace( '/\s+/u', ' ', StoreAppApi::text( (string) $order->{"get_billing_$part"}() ) ) );
		$tax     = self::tax( $order );
		$number  = self::number( $order );
		$first   = $get( 'first_name' );
		$last    = $get( 'last_name' );
		$firm    = trim( StoreAppApi::text( $tax['company'] ) );
		$company = '' !== $firm || 'business_id' === $tax['field'];
		if ( '' === $last && preg_match( '/^(.+)\s(\S+)$/u', $first, $part ) ) {
			[ , $first, $last ] = $part;
		}
		if ( 'TR' !== ( $get( 'country' ) ?: 'TR' ) ) {
			return StoreAppApi::fail( 'bill_abroad', 409 );
		}
		// The marketplace has a number for this buyer, but does not say it now: no invoice to nobody instead.
		if ( '' === $number && '' !== $tax['field'] && Markets::is( $order ) ) {
			return StoreAppApi::fail( 'bill_number', 409 );
		}
		if ( $company && ( '' === $number || 10 === strlen( $number ) && '' === trim( $tax['office'] ) ) ) {
			return StoreAppApi::fail( 'bill_tax', 409 );
		}
		$title = $company && 10 === strlen( $number ) ? ( $firm ?: $get( 'company' ) ) : '';
		if ( $company && 10 === strlen( $number ) ? '' === $title : mb_strlen( $first ) < 2 || mb_strlen( $last ) < 2 ) {
			return StoreAppApi::fail( 'bill_name', 409 );
		}
		$city = StoreAppApi::text( (string) ( WC()->countries->get_states( 'TR' )[ $order->get_billing_state() ] ?? $order->get_billing_state() ) );
		$line = trim( implode( ' ', array_filter( [ StoreAppApi::text( StoreAppApi::neighborhood( $order, 'billing' ) ), $get( 'address_1' ), $get( 'address_2' ) ] ) ) );
		if ( '' === $line || '' === $city || '' === $get( 'city' ) ) {
			return StoreAppApi::fail( 'bill_address', 409 );
		}
		return [
			// '' for a person, also for a company that is one person: there the law wants the person's name.
			'company'  => $title,
			'alias'    => '' === $title ? $firm : '',
			'first'    => $first,
			'last'     => $last,
			'office'   => $company ? trim( StoreAppApi::text( $tax['office'] ) ) : '',
			'has'      => '' !== $number,
			'address'  => mb_substr( $line, 0, 400 ),
			'district' => $get( 'city' ),
			'city'     => $city,
			'email'    => (string) $order->get_billing_email(),
			'phone'    => Geliver::phone( (string) $order->get_billing_phone() ),
		];
	}

	/**
	 * Every line with what was really paid for it, VAT in it, in kuruş; together they are the order's total.
	 * `rate` is null where WooCommerce does not know the VAT: then the person says it.
	 */
	private static function lines( \WC_Order $order ) {
		$known = [];
		foreach ( $order->get_items( 'tax' ) as $tax ) {
			$known[ (int) $tax->get_rate_id() ] = (float) ( $tax->get_rate_percent() ?? \WC_Tax::get_rate_percent( $tax->get_rate_id() ) );
		}
		$rate  = static function ( $item ) use ( $known ): ?float {
			$sum = 0.0;
			foreach ( (array) ( $item->get_taxes()['total'] ?? [] ) as $id => $amount ) {
				$sum += '' !== (string) $amount ? $known[ (int) $id ] ?? 0.0 : 0.0;
			}
			return $known ? $sum : null;
		};
		$gross = static fn( $item ): int => (int) round( ( (float) $item->get_total() + (float) $item->get_total_tax() ) * 100 );
		$lines = [];
		$less  = 0;
		foreach ( $order->get_items() as $id => $item ) {
			if ( $item instanceof \WC_Order_Item_Product && $gross( $item ) > 0 ) {
				$product = $item->get_variation_id() ?: $item->get_product_id();
				$card    = $product ? wc_get_product( $product ) : null;
				$said    = $item->get_meta( Markets::VAT );
				$lines[] = [ 'item' => (int) $id, 'kind' => 'goods', 'key' => $card ? 'p' . $product : 'other', 'sku' => $card ? mb_substr( (string) $card->get_sku(), 0, 100 ) : '', 'name' => mb_substr( trim( StoreAppApi::text( $item->get_name() ) ), 0, 200 ) ?: 'Ürün', 'qty' => max( 0.0001, (float) $item->get_quantity() ), 'gross' => $gross( $item ), 'rate' => is_numeric( $said ) && (float) $said > 0 ? (float) $said : $rate( $item ) ];
			}
		}
		foreach ( [ 'shipping' => 'Kargo', 'fee' => 'Ek ücret' ] as $kind => $name ) {
			foreach ( $order->get_items( $kind ) as $id => $item ) {
				if ( $gross( $item ) < 0 ) {
					$less -= $gross( $item );
				} elseif ( $gross( $item ) > 0 ) {
					$lines[] = [ 'item' => (int) $id, 'kind' => $kind, 'key' => 'shipping' === $kind ? 'ship' : 'other', 'sku' => '', 'name' => 'fee' === $kind ? ( mb_substr( trim( StoreAppApi::text( $item->get_name() ) ), 0, 200 ) ?: $name ) : $name, 'qty' => 1.0, 'gross' => $gross( $item ), 'rate' => $rate( $item ) ?: null ];
				}
			}
		}
		$sum = array_sum( array_column( $lines, 'gross' ) );
		$due = (int) round( (float) $order->get_total() * 100 );
		if ( ! $lines || $due <= 0 || $less >= $sum ) {
			return StoreAppApi::fail( 'bill_sum', 409 );
		}
		// A discount kept as a line of its own is shared out over what was sold.
		$left = $less;
		foreach ( $lines as $i => $line ) {
			$part                 = $i === array_key_last( $lines ) ? $left : (int) round( $less * $line['gross'] / $sum );
			$lines[ $i ]['gross'] = $line['gross'] - $part;
			$left                -= $part;
		}
		// WooCommerce rounds the total once, the lines one by one.
		$off = $due - array_sum( array_column( $lines, 'gross' ) );
		if ( abs( $off ) > count( $lines ) ) {
			return StoreAppApi::fail( 'bill_sum', 409 );
		}
		$most                     = array_keys( array_column( $lines, 'gross' ), max( array_column( $lines, 'gross' ) ), true )[0];
		$lines[ $most ]['gross'] += $off;
		foreach ( $lines as $line ) {
			if ( null !== $line['rate'] && ! in_array( $line['rate'], array_map( 'floatval', self::RATES ), true ) ) {
				return StoreAppApi::fail( 'bill_rate', 409 );
			}
			if ( $line['gross'] <= 0 ) {
				return StoreAppApi::fail( 'bill_sum', 409 );
			}
		}
		return $lines;
	}

	/** Cargo and extra charges follow the goods; in a mixed basket the highest rate, as WooCommerce does it. */
	private static function rated( array $lines, array $vat ): ?array {
		foreach ( $lines as $i => $line ) {
			if ( 'goods' === $line['kind'] ) {
				$lines[ $i ]['rate'] = (int) ( $line['rate'] ?? $vat[ $line['item'] ] ?? 0 );
			}
		}
		$goods = array_column( array_filter( $lines, static fn( $l ) => 'goods' === $l['kind'] ), 'rate' );
		if ( ! $goods || in_array( 0, $goods, true ) ) {
			return null;
		}
		return array_map( static fn( $line ) => [ 'rate' => (int) ( $line['rate'] ?? max( $goods ) ) ] + $line, $lines );
	}

	/** The whole of it, or the first thing that stands in the way. */
	private static function facts( \WC_Order $order ) {
		if ( 'TRY' !== $order->get_currency() ) {
			return StoreAppApi::fail( 'bill_money', 409 );
		}
		if ( $order->get_refunds() ) {
			return StoreAppApi::fail( 'bill_refund', 409 );
		}
		$to = self::buyer( $order );
		if ( is_wp_error( $to ) ) {
			return $to;
		}
		$lines = self::lines( $order );
		return is_wp_error( $lines ) ? $lines : [ 'to' => $to, 'lines' => $lines, 'due' => array_sum( array_column( $lines, 'gross' ) ) ];
	}

	private static function mark( \WC_Order $order, array $facts ): string {
		return md5( (string) wp_json_encode( [ $facts, wp_hash( self::number( $order ) ), $order->get_order_number(), self::kept()['account'] ] ) );
	}

	/** Net price of one piece. No more decimals than it takes for the line to come out right. */
	public static function price( array $line, int $most = 6 ): string {
		$one = $line['gross'] / 100 / ( 1 + $line['rate'] / 100 ) / $line['qty'];
		foreach ( [ 2, 4 ] as $digits ) {
			if ( $digits < $most && abs( round( $one, $digits ) * $line['qty'] * ( 100 + $line['rate'] ) - $line['gross'] ) < 0.05 ) {
				return number_format( $one, $digits, '.', '' );
			}
		}
		return number_format( $one, $most, '.', '' );
	}

	/** How it was paid, for the internet sale part of an e-Arşiv; null for a sale that was not made on the site. */
	private static function paid( \WC_Order $order ): ?array {
		if ( 'admin' === $order->get_created_via() ) {
			return null;
		}
		$sold = Markets::sold( $order );
		if ( $sold ) {
			return [ 'type' => 'agent', 'name' => $sold['name'], 'date' => self::on_day( $order->get_date_paid() ?: $order->get_date_created() ), 'url' => $sold['url'] ];
		}
		$method = $order->get_payment_method();
		$names  = [ 'iyzi' => 'iyzico', 'paytr' => 'PayTR', 'param' => 'Param', 'shopier' => 'Shopier', 'stripe' => 'Stripe', 'paycell' => 'Paycell', 'papara' => 'Papara', 'sipay' => 'Sipay', 'craftgate' => 'Craftgate' ];
		$name   = '';
		foreach ( $names as $part => $title ) {
			$name = '' === $name && str_contains( strtolower( $method ), $part ) ? $title : $name;
		}
		return [
			'type' => [ 'bacs' => 'wire', 'cod' => 'door' ][ $method ] ?? 'agent',
			'name' => $name ?: ( mb_substr( trim( StoreAppApi::text( wp_strip_all_tags( $order->get_payment_method_title() ) ) ), 0, 60 ) ?: 'Kart' ),
			'date' => self::on_day( $order->get_date_paid() ?: $order->get_date_created() ),
			'url'  => home_url( '/' ),
		];
	}

	/** An invoice's days are days in Türkiye, whatever the site's clock says. */
	public static function on_day( $date = null, string $format = 'Y-m-d' ): string {
		return ( new \DateTimeImmutable( '@' . ( $date ? $date->getTimestamp() : time() ) ) )->setTimezone( new \DateTimeZone( 'Europe/Istanbul' ) )->format( $format );
	}

	/** Who carries the parcel: known from the order, else asked. */
	private static function carrier( \WC_Order $order ): string {
		$sold = Markets::sold( $order );
		foreach ( $sold ? self::SAID : [] as $part => $slug ) {
			if ( str_contains( mb_strtolower( $sold['carrier'] ), $part ) ) {
				return $slug;
			}
		}
		$class = '\\Codela\\Modules\\CargoTracking\\Module';
		$slug  = class_exists( $class ) ? (string) $order->get_meta( $class::META_CARRIER ) : '';
		$slug  = isset( self::CARRIERS[ $slug ] ) ? $slug : (string) ( Geliver::of( $order )['carrier'] ?? '' );
		return isset( self::CARRIERS[ $slug ] ) ? $slug : '';
	}

	/** Everything a firm's class needs to make this invoice. Asked for only until the firm has it. */
	private static function job( \WC_Order $order, array $bill ) {
		$facts = self::facts( $order );
		if ( is_wp_error( $facts ) ) {
			return $facts;
		}
		$lines = self::rated( $facts['lines'], (array) $bill['vat'] );
		if ( ! $lines || self::mark( $order, $facts ) !== $bill['mark'] ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$carrier = self::CARRIERS[ $bill['carrier'] ] ?? null;
		return [
			'to'      => $facts['to'],
			// A number that is there but may not be handed over stops the invoice: it is never made out to nobody instead.
			'number'  => static function () use ( $order, $bill, $facts ) {
				$number = self::number( $order, $bill['firm'] );
				return '' === $number && $facts['to']['has'] ? StoreAppApi::fail( 'bill_number', 409 ) : ( $number ?: '11111111111' );
			},
			'lines'   => $lines,
			'due'     => $facts['due'],
			'order'   => $order->get_order_number(),
			'day'     => self::on_day( $order->get_date_created() ),
			'note'    => 'Sipariş ' . $order->get_order_number(),
			'pay'     => self::paid( $order ),
			'carrier' => $carrier ? [ 'title' => $carrier[1], 'number' => $carrier[2] ] : null,
		];
	}

	/* ------------------------------------------------------------ An order's invoice */

	private static function data( \WC_Order $order ): array {
		$data = $order->get_meta( self::META );
		return is_array( $data ) ? $data : [];
	}

	private static function store( \WC_Order $order, array $change ): void {
		$order->update_meta_data( self::META, $change + self::data( $order ) );
		$order->save();
	}

	private static function open( array $bill ): bool {
		return in_array( $bill['state'] ?? '', [ 'making', 'waiting' ], true );
	}

	/** While an invoice stands for this order, what was sold cannot be changed any more. */
	public static function holds( \WC_Order $order ): bool {
		$bill = self::data( $order );
		return $bill && ( 'failed' !== $bill['state'] || ! empty( $bill['draft'] ) );
	}

	/** Can one be made now? */
	private static function free( \WC_Order $order ): bool {
		return self::on() && ! self::holds( $order ) && ! in_array( $order->get_status(), [ 'pending', 'on-hold', 'cancelled', 'refunded', 'failed' ], true ) && (float) $order->get_total() > 0;
	}

	/** Its number and its day, where an invoice firm made it. */
	public static function made( \WC_Order $order ): array {
		$bill = self::data( $order );
		return [ 'no' => (string) ( $bill['no'] ?? '' ), 'at' => (int) ( $bill['official'] ?? $bill['at'] ?? time() ) ];
	}

	/** Made on the firm's practice ground: it is nobody's invoice. */
	public static function practice( \WC_Order $order ): bool {
		return ! empty( self::data( $order )['test'] );
	}

	/** One word for the order's own page, or ''. */
	public static function state( \WC_Order $order ): string {
		$bill = self::data( $order );
		return $bill ? ( [ 'waiting' => 'making', 'done' => 'made' ][ $bill['state'] ] ?? $bill['state'] ) : ( self::free( $order ) ? 'free' : '' );
	}

	/** For the page Fatura. */
	public static function of( \WC_Order $order, bool $file ): ?array {
		$bill = self::data( $order );
		if ( ! $bill && ! self::on() ) {
			return null;
		}
		return [
			'firm'  => $bill['firm'] ?? self::kept()['firm'],
			'can'   => ! $file && self::free( $order ),
			'state' => $bill['state'] ?? '',
			'why'   => $bill['why'] ?? '',
			'note'  => $bill['note'] ?? '',
			'draft' => ! empty( $bill['draft'] ),
			'test'  => (bool) ( $bill['test'] ?? self::test() ),
			'kind'  => $bill['kind'] ?? '',
			'no'    => $bill['no'] ?? '',
			'url'   => $bill['url'] ?? '',
			'at'    => (int) ( $bill['at'] ?? 0 ),
			'total' => (float) ( $bill['total'] ?? 0 ),
			// The money went back after the invoice was made: the invoice has to follow, at the firm.
			'void'  => in_array( $bill['state'] ?? '', [ 'done', 'sent' ], true ) && ( $order->get_refunds() || in_array( $order->get_status(), [ 'cancelled', 'refunded' ], true ) ),
		];
	}

	/** The last look before the tap. */
	public static function look( \WP_REST_Request $request ) {
		$order = StoreAppApi::load_order( (int) $request['id'] );
		return is_wp_error( $order ) ? $order : self::sight( $order );
	}

	/**
	 * "Toplu fatura": orders that have no invoice yet, the oldest first. Those from before the firm was connected are
	 * left out: they may well have one elsewhere. Each is then made through its own door, one after another.
	 */
	public static function bills(): array {
		$kept = self::kept();
		$out  = [ 'firm' => self::on() ? $kept['firm'] : '', 'test' => (bool) $kept['test'], 'vat' => (int) $kept['vat'], 'carrier' => $kept['carrier'], 'carriers' => [], 'rows' => [], 'more' => false ];
		if ( ! $out['firm'] ) {
			return $out;
		}
		$query = [ 'type' => 'shop_order', 'status' => StoreAppApi::paid_statuses(), 'limit' => 50, 'orderby' => 'date', 'order' => 'ASC', 'date_created' => '>=' . max( (int) $kept['joined'] ?: time() - WEEK_IN_SECONDS, time() - 60 * DAY_IN_SECONDS ) ];
		for ( $page = 1; $page <= 10; $page++ ) {
			$orders = wc_get_orders( $query + [ 'page' => $page ] );
			foreach ( $orders as $order ) {
				if ( ! $order instanceof \WC_Order || ! self::free( $order ) || 'here' === StoreAppBill::file_state( $order ) ) {
					continue;
				}
				if ( count( $out['rows'] ) >= self::AT_ONCE ) {
					return [ 'more' => true ] + $out;
				}
				$see           = self::sight( $order );
				$out['rows'][] = [
					'id'     => $see['id'],
					'number' => $see['number'],
					'name'   => $see['name'],
					'at'     => $order->get_date_created()->getTimestamp(),
					'total'  => (float) $order->get_total(),
					'why'    => $see['why'],
					'mark'   => $see['mark'] ?? '',
					// Goods without a rate: what was said about them last time, or 0.
					'asks'   => array_column( array_filter( $see['lines'] ?? [], static fn( $line ) => $line['goods'] && ! $line['rate'] ), 'guess', 'item' ),
					'ship'   => $see['ship'] ?? false,
				];
				$out['carriers'] = $out['carriers'] ?: $see['carriers'] ?? [];
			}
			if ( count( $orders ) < 50 ) {
				break;
			}
		}
		return $out;
	}

	private static function sight( \WC_Order $order ): array {
		$facts = self::facts( $order );
		$why   = is_wp_error( $facts ) ? $facts->get_error_message() : '';
		$kept  = self::kept();
		$page  = [ 'id' => $order->get_id(), 'number' => $order->get_order_number(), 'name' => StoreAppApi::buyer( $order ), 'firm' => self::on() ? $kept['firm'] : '', 'test' => (bool) $kept['test'], 'open' => self::free( $order ) && 'here' !== StoreAppBill::file_state( $order ), 'why' => $why ];
		if ( $why ) {
			return $page;
		}
		$to    = $facts['to'];
		$tax   = self::tax( $order );
		$mixed = self::rated( $facts['lines'], [] );
		return $page + [
			'to'       => [ 'name' => $to['company'] ?: $to['first'] . ' ' . $to['last'], 'company' => '' !== $to['company'], 'number' => $to['has'] ? $tax['masked'] : '' ],
			'lines'    => array_map( static fn( $line ) => [
				'item'  => $line['item'],
				'goods' => 'goods' === $line['kind'],
				'name'  => $line['name'],
				'qty'   => $line['qty'],
				'total' => $line['gross'] / 100,
				'rate'  => $line['rate'],
				'guess' => null === $line['rate'] && 'goods' === $line['kind'] ? ( (int) get_post_meta( (int) substr( $line['key'], 1 ), self::VAT, true ) ?: (int) $kept['vat'] ) : 0,
			], $mixed ?? $facts['lines'] ),
			'total'    => $facts['due'] / 100,
			'ship'     => 'bizimhesap' !== $kept['firm'] && StoreAppApi::has_physical( $order ) && '' === self::carrier( $order ),
			'carrier'  => $kept['carrier'],
			'carriers' => array_map( static fn( $slug ) => [ $slug, self::CARRIERS[ $slug ][0] ], array_values( array_diff( array_keys( self::CARRIERS ), Markets::is( $order ) ? [] : [ 'tex' ] ) ) ),
			'mark'     => self::mark( $order, $facts ),
		];
	}

	public static function make( \WP_REST_Request $request ) {
		$ready = self::ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		return StoreAppApi::alone( (int) $request['id'], static function () use ( $request ) {
			$order = StoreAppApi::load_order( (int) $request['id'] );
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			if ( ! self::free( $order ) || 'here' === StoreAppBill::file_state( $order ) ) {
				return StoreAppApi::fail( 'changed', 409 );
			}
			$facts = self::facts( $order );
			if ( is_wp_error( $facts ) ) {
				return $facts;
			}
			if ( self::mark( $order, $facts ) !== $request['mark'] ) {
				return StoreAppApi::fail( 'changed', 409 );
			}
			$vat   = array_map( 'intval', (array) $request['vat'] );
			$lines = self::rated( $facts['lines'], $vat );
			if ( ! $lines ) {
				return StoreAppApi::fail( 'bill_vat' );
			}
			$kept    = self::kept();
			$carrier = self::carrier( $order );
			if ( '' === $carrier && 'bizimhesap' !== $kept['firm'] && StoreAppApi::has_physical( $order ) ) {
				$carrier = (string) $request['carrier'];
				if ( 'none' !== $carrier && ! isset( self::CARRIERS[ $carrier ] ) ) {
					return StoreAppApi::fail( 'carrier' );
				}
				self::keep( [ 'carrier' => $carrier ] );
			}
			// What the person has said about VAT is offered next time.
			foreach ( $facts['lines'] as $line ) {
				if ( 'goods' === $line['kind'] && null === $line['rate'] ) {
					if ( 'other' !== $line['key'] ) {
						update_post_meta( (int) substr( $line['key'], 1 ), self::VAT, $vat[ $line['item'] ] );
					}
					self::keep( [ 'vat' => $vat[ $line['item'] ] ] );
				}
			}
			$buyer = md5( (string) wp_json_encode( [ $facts['to'], wp_hash( self::number( $order ) ), $kept['account'] ] ) );
			$old   = wc_get_orders( [ 'type' => 'shop_order', 'limit' => 1, 'orderby' => 'date', 'order' => 'DESC', 'meta_key' => self::BUYER, 'meta_value' => $buyer ] )[0] ?? null; // phpcs:ignore WordPress.DB.SlowDBQuery -- Once for an invoice.
			$was   = self::data( $order );
			$old   = $was ? ( $was['known'] && 'biller_no' === $was['why'] || $was['buyer'] !== $buyer ? [] : $was ) : ( $old ? self::data( $old ) : [] );
			// The same invoice asked for again after a lost answer: it is still looked for at the firm first.
			$tried = $was && $old && $was['mark'] === $request['mark'] && $was['vat'] === $vat ? (int) ( $was['tried'] ?? 0 ) : 0;
			$order->delete_meta_data( self::META );
			$order->update_meta_data( self::BUYER, $buyer );
			self::store( $order, [
				'firm'    => $kept['firm'],
				'account' => $kept['account'],
				'test'    => (bool) $kept['test'],
				'state'   => 'making',
				'at'      => time(),
				'by'      => get_current_user_id(),
				'mark'    => (string) $request['mark'],
				'due'     => $facts['due'],
				'rows'    => count( $facts['lines'] ),
				'vat'     => $vat,
				'carrier' => $carrier,
				'buyer'   => $buyer,
				'contact' => $old['contact'] ?? '',
				'address' => $old['address'] ?? '',
				// Found again, not made in this walk: it may be gone at the firm by now.
				'known'   => $was ? ! empty( $old['known'] ) : ! empty( $old['contact'] ),
				'goods'   => [],
				'old'     => [],
				'tried'   => $tried,
			] );
			self::go( $order, 12 );
			return StoreAppBill::show( $order->get_id() );
		} );
	}

	/** One more push from the page that is waiting, or a new try after a refusal. */
	public static function next( \WP_REST_Request $request ) {
		$id    = (int) $request['id'];
		$order = StoreAppApi::load_order( $id );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		if ( ! self::data( $order ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$ready = self::ready();
		if ( is_wp_error( $ready ) ) {
			return $ready;
		}
		StoreAppApi::alone( $id, static function () use ( $id ) {
			$order = wc_get_order( $id );
			$bill  = self::data( $order );
			if ( 'failed' === $bill['state'] && ! empty( $bill['draft'] ) ) {
				self::store( $order, [ 'state' => empty( $bill['official'] ) ? 'making' : 'waiting', 'why' => '', 'note' => '', 'at' => time() ] );
			} elseif ( 'done' === $bill['state'] && empty( $bill['pdf'] ) ) {
				self::store( $order, [ 'state' => 'waiting', 'at' => time(), 'official' => time() ] );
			}
			self::go( $order, 12 );
			return true;
		} );
		return StoreAppBill::show( $id );
	}

	/** Start over after a refusal or a practice invoice, or say what really happened when a firm's answer never came. */
	public static function drop( \WP_REST_Request $request ) {
		return StoreAppApi::alone( (int) $request['id'], static function () use ( $request ) {
			$order = StoreAppApi::load_order( (int) $request['id'] );
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			$bill     = self::data( $order );
			$practice = 'done' === ( $bill['state'] ?? '' ) && $bill['test'];
			if ( ! $practice && ! in_array( $bill['state'] ?? '', [ 'failed', 'unsure' ], true ) || $request['made'] && 'unsure' !== $bill['state'] ) {
				return StoreAppApi::fail( 'changed', 409 );
			}
			$class = '\\Codela\\Modules\\InvoicePdf\\Module';
			if ( $practice && ! empty( $bill['pdf'] ) && class_exists( $class ) ) {
				$gone = ( new $class( null ) )->app_remove( $order );
				if ( is_wp_error( $gone ) ) {
					return StoreAppApi::fail( 'changed', 409 );
				}
				$order = wc_get_order( $order->get_id() );
			}
			if ( $request['made'] ) {
				self::store( $order, [ 'state' => 'sent', 'why' => '', 'note' => '' ] );
				self::tell( $order );
			} else {
				$order->delete_meta_data( self::META );
				$order->save();
			}
			return StoreAppBill::show( $order->get_id() );
		} );
	}

	/** The background: whoever closed the page finds the invoice made. */
	public static function later( $id ): void {
		$order = wc_get_order( (int) $id );
		if ( ! $order instanceof \WC_Order || ! self::open( self::data( $order ) ) ) {
			return;
		}
		$ready = self::on() ? self::ready() : true;
		$done  = StoreAppApi::alone( (int) $id, static function () use ( $id, $ready ) {
			$order = wc_get_order( (int) $id );
			if ( is_wp_error( $ready ) ) {
				self::trip( $order, $ready );
				self::again( $order );
			} else {
				self::go( $order, 40 );
			}
			return true;
		} );
		if ( is_wp_error( $done ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::GO, [ (int) $id ] );
		}
	}

	private static function go( \WC_Order $order, int $seconds ): void {
		$end = microtime( true ) + $seconds;
		ignore_user_abort( true );
		while ( self::open( self::data( $order ) ) && microtime( true ) < $end ) {
			$bill = self::data( $order );
			$kept = self::kept();
			if ( ! self::on() || $kept['account'] !== $bill['account'] ) {
				$moved = StoreAppApi::fail( 'biller_other', 409 );
			} elseif ( ! empty( $bill['draft'] ) && empty( $bill['official'] ) && ! self::fits( $bill ) ) {
				$moved = StoreAppApi::fail( 'biller_total', 409 );
			} elseif ( empty( $bill['official'] ) ) {
				$moved = ( self::FIRMS[ $bill['firm'] ] )::step( static fn() => self::job( $order, $bill ), $bill, static fn( array $change ) => self::store( $order, $change ) );
			} else {
				$moved = self::fetch( $order, $bill );
			}
			if ( is_wp_error( $moved ) ) {
				self::trip( $order, $moved );
			}
			if ( true !== $moved ) {
				break;
			}
			$bill = self::data( $order );
			if ( ! empty( $bill['why'] ) && self::open( $bill ) ) {
				self::store( $order, [ 'why' => '' ] );
			}
			if ( 'sent' === $bill['state'] ) {
				self::tell( $order );
			}
		}
		self::again( $order );
	}

	/** Not finished: looked at again soon, then less and less often. */
	private static function again( \WC_Order $order ): void {
		$bill = self::data( $order );
		if ( self::open( $bill ) ) {
			wp_schedule_single_event( time() + min( HOUR_IN_SECONDS, max( MINUTE_IN_SECONDS, intdiv( time() - $bill['at'], 4 ) ) ), self::GO, [ $order->get_id() ] );
		}
	}

	/** Something is in the way. A firm that is away is waited for, for a day; anything else is told to the person. */
	private static function trip( \WC_Order $order, \WP_Error $problem ): void {
		$bill = self::data( $order );
		$why  = $problem->get_error_message();
		if ( 'biller_down' === $why && $bill['at'] > time() - DAY_IN_SECONDS ) {
			self::store( $order, [ 'why' => $why ] );
			return;
		}
		if ( 'biller_key' === $why ) {
			self::keep( [ 'broken' => $why ] );
		}
		// The invoice itself is there; only its file could not be fetched.
		if ( ! empty( $bill['official'] ) ) {
			self::finish( $order, false );
			return;
		}
		$change = [ 'state' => 'failed', 'why' => $why, 'note' => (string) ( $problem->get_error_data()['note'] ?? '' ) ];
		// Goods that were made there for an earlier invoice may be gone by now: next time they are made again.
		if ( empty( $bill['draft'] ) && 'biller_no' === $why ) {
			foreach ( $bill['old'] as $key ) {
				self::keep_goods( $key, '' );
			}
		}
		self::store( $order, $change );
		// Whoever closed the page finds the reason in the order's history.
		$order->add_order_note( sprintf( 'Fatura kesilemedi: %s', trim( ( self::FIRMS[ $bill['firm'] ] )::NAME . ' ' . $change['note'] ) ) );
	}

	/** The PDF, once the invoice is official. The firm may need a while for it. */
	private static function fetch( \WC_Order $order, array $bill ) {
		$pdf = ( self::FIRMS[ $bill['firm'] ] )::pdf( $bill );
		if ( is_string( $pdf ) && '' !== $pdf ) {
			$class = '\\Codela\\Modules\\InvoicePdf\\Module';
			$name  = sanitize_file_name( 'fatura-' . ( $bill['no'] ?: $order->get_order_number() ) . '.pdf' );
			$put   = class_exists( $class ) ? ( new $class( null ) )->app_receive( $order, $pdf, $name ) : StoreAppApi::fail( 'failed' );
			$pdf   = ! is_wp_error( $put );
			$order->read_meta_data( true );
			if ( $pdf && ! $bill['test'] ) {
				Markets::billed( $order->get_id() );
				$order->read_meta_data( true );
			}
		}
		if ( true === $pdf || $bill['official'] < time() - HOUR_IN_SECONDS ) {
			self::finish( $order, true === $pdf );
			return true;
		}
		return is_wp_error( $pdf ) && 'biller_key' === $pdf->get_error_message() ? $pdf : false;
	}

	private static function finish( \WC_Order $order, bool $pdf ): void {
		$told = ! empty( self::data( $order )['told'] );
		self::store( $order, [ 'state' => 'done', 'pdf' => $pdf, 'told' => true, 'why' => '', 'note' => '' ] );
		if ( ! $told ) {
			self::tell( $order );
		}
	}

	private static function tell( \WC_Order $order ): void {
		$bill = self::data( $order );
		$name = ( self::FIRMS[ $bill['firm'] ] )::NAME;
		$order->add_order_note( 'sent' === $bill['state'] ? sprintf( 'Fatura gönderildi: %s', $name ) : sprintf( 'Fatura kesildi: %1$s, %2$s, %3$s', $name, $bill['no'] ?: ( $bill['uuid'] ?? '' ), StoreAppApi::text( wp_strip_all_tags( wc_price( $bill['due'] / 100 ) ) ) ) . ( $bill['test'] ? ' (deneme)' : '' ), 0, true );
	}

	/* ------------------------------------------------------------ For the firms */

	/**
	 * The goods of this invoice at the firm: each has its number there from an earlier one, or is made now.
	 *
	 * @param callable $create Line => its new number, or the refusal.
	 * @return true|null|\WP_Error true when one was settled, null when all are there.
	 */
	public static function goods( array $lines, array $bill, callable $keep, callable $create ) {
		foreach ( $lines as $line ) {
			$key = $line['key'];
			if ( isset( $bill['goods'][ $key ] ) ) {
				continue;
			}
			$old = self::goods_number( $key );
			$id  = $old ?: $create( $line );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			if ( '' === $old ) {
				self::keep_goods( $key, $id );
			}
			$keep( [ 'goods' => [ $key => $id ] + $bill['goods'], 'old' => '' === $old ? $bill['old'] : array_merge( $bill['old'], [ $key ] ) ] );
			return true;
		}
		return null;
	}

	private static function goods_number( string $key ): string {
		$kept = self::kept();
		$ids  = 'p' === $key[0] ? get_post_meta( (int) substr( $key, 1 ), self::GOODS, true ) : [ $kept['account'] => $kept['goods'][ $key ] ?? '' ];
		return is_array( $ids ) ? (string) ( $ids[ $kept['account'] ] ?? '' ) : '';
	}

	private static function keep_goods( string $key, string $id ): void {
		$kept = self::kept();
		if ( 'p' === $key[0] ) {
			$ids = get_post_meta( (int) substr( $key, 1 ), self::GOODS, true );
			update_post_meta( (int) substr( $key, 1 ), self::GOODS, [ $kept['account'] => $id ] + ( is_array( $ids ) ? $ids : [] ) );
		} else {
			self::keep( [ 'goods' => [ $key => $id ] + $kept['goods'] ] );
		}
	}

	/** The firm's total against what the buyer paid: one kuruş a line is rounding, more is a wrong invoice and is never made official. */
	private static function fits( array $bill ): bool {
		return is_numeric( $bill['total'] ?? null ) && abs( (float) $bill['total'] * 100 - $bill['due'] ) <= $bill['rows'] + 0.01;
	}

	/** The firm's own words, for the person who asked. */
	public static function refuse( string $note ): \WP_Error {
		return new \WP_Error( 'panel_biller_no', 'biller_no', [ 'status' => 409, 'note' => mb_substr( trim( sanitize_text_field( html_entity_decode( $note, ENT_QUOTES | ENT_HTML5 ) ) ), 0, 240 ) ] );
	}

	/**
	 * One question to a firm.
	 *
	 * @return array{status:int,data:mixed}|\WP_Error `biller_down` when nobody knows what happened there.
	 */
	public static function ask( string $method, string $url, array $headers, $body = null, int $size = 2 * MB_IN_BYTES ) {
		$answer = wp_remote_request( $url, [
			'method'              => $method,
			'timeout'             => 'GET' === $method ? 15 : 25,
			'redirection'         => 0,
			'limit_response_size' => $size,
			'user-agent'          => 'Codela/' . CODELA_VERSION,
			'headers'             => $headers + [ 'Accept' => 'application/json' ],
			'body'                => $body,
		] );
		$status = (int) wp_remote_retrieve_response_code( $answer );
		$raw    = (string) wp_remote_retrieve_body( $answer );
		$data   = json_decode( $raw, true );
		if ( is_wp_error( $answer ) || $status < 200 || $status >= 500 || in_array( $status, [ 408, 425, 429 ], true ) || $status < 300 && 204 !== $status && ! is_array( $data ) ) {
			return StoreAppApi::fail( 'biller_down', 502 );
		}
		return [ 'status' => $status, 'data' => $data ];
	}
}
