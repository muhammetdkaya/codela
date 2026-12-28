<?php
/**
 * SMS: the shop's own Netgsm account behind the SMS module, and the few messages a customer gets about an order (2.1 P1-48).
 * Written after netgsm.com.tr/dokuman, 28 December 2026.
 *
 * - Every SMS the plugin sends goes through here while Netgsm is connected (Notifications\Module::notify → Sms\Module).
 * - News of an order is not sent while somebody waits for the page: it leaves with the next cron run, or in the
 *   morning, and only if the order still stands where the news says. Each piece of news goes once per order.
 * - Netgsm drops the same words to the same number within an hour, so asking again after a lost answer is safe.
 */

namespace Codela\Modules\Sms;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppConnections;
use Codela\Includes\StorePanel;
use Codela\Modules\Marketplaces\Markets;
use Codela\Modules\Notifications\Module as Notices;
use Codela\Modules\StorePickup\Pickup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Netgsm {

	private const API    = 'https://api.netgsm.com.tr/';
	private const OPTION = 'codela_sms_netgsm';
	private const LATER  = 'codela_sms_later';
	private const SENT   = '_codela_sms_';
	/** From ten in the evening until nine in the morning. */
	private const NIGHT  = [ 22, 9 ];
	private const TRIES  = 3;

	/** What the panel calls it => the event of the messages module, and whether a newly connected shop sends it. */
	private const NEWS = [
		'waiting'   => [ 'status_on-hold', false ],
		'taken'     => [ 'status_processing', true ],
		'shipped'   => [ 'status_shipped', true ],
		'ready'     => [ 'status_pickup', true ],
		'done'      => [ 'status_completed', false ],
		'cancelled' => [ 'status_cancelled', false ],
		'refunded'  => [ 'status_refunded', false ],
	];
	/** The words the owner sees in a text, and what stands for them. */
	private const WORDS = [
		'[Mağaza]'     => '{site_name}',
		'[Sipariş no]' => '{order_id}',
		'[Ad]'         => '{customer_name}',
		'[Tutar]'      => '{order_total}',
		'[Kargo]'      => '{carrier_name}',
		'[Takip linki]' => '{tracking_url}',
	];
	/** Purposes that sell something: Netgsm then asks İYS whether the person allows it. */
	private const SELLING = [ 'marketing', 'cart_recovery', 'review_request' ];

	/** Signs an SMS has no room for: one of them would make every letter cost more than twice as much. */
	private const PLAIN = [ "\r\n" => "\n", '₺' => 'TL', "\u{00A0}" => ' ', '’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '…' => '...', 'â' => 'a', 'î' => 'i', 'û' => 'u', 'Â' => 'A', 'Î' => 'İ', 'Û' => 'U' ];

	/** The last send did not reach Netgsm at all: worth another try. */
	private static bool $down = false;

	public static function boot(): void {
		add_action( self::LATER, [ self::class, 'later' ], 10, 3 );
	}

	public static function register(): void {
		StoreAppApi::route( 'links/sms', 'GET', 'page', StorePanel::CAP, [], self::class );
		StoreAppApi::route( 'links/sms', 'POST', 'connect', StorePanel::CAP, [
			'user' => [ 'type' => 'string', 'required' => true, 'maxLength' => 40 ],
			'key'  => [ 'type' => 'string', 'required' => true, 'maxLength' => 200 ],
		], self::class );
		StoreAppApi::route( 'links/sms/header', 'POST', 'header', StorePanel::CAP, [ 'header' => [ 'type' => 'string', 'required' => true, 'maxLength' => 20 ] ], self::class );
		StoreAppApi::route( 'links/sms/night', 'POST', 'night', StorePanel::CAP, [ 'on' => [ 'type' => 'boolean', 'required' => true ] ], self::class );
		StoreAppApi::route( 'links/sms/news', 'POST', 'news', StorePanel::CAP, [
			'news' => [ 'type' => 'string', 'required' => true, 'enum' => array_keys( self::NEWS ) ],
			'on'   => [ 'type' => 'boolean', 'required' => true ],
			'text' => [ 'type' => 'string', 'required' => true, 'maxLength' => 600 ],
		], self::class );
		StoreAppApi::route( 'links/sms/try', 'POST', 'try_out', StorePanel::CAP, [ 'phone' => [ 'type' => 'string', 'required' => true, 'maxLength' => 30 ] ], self::class );
		StoreAppApi::route( 'links/sms/remove', 'POST', 'disconnect', StorePanel::CAP, [], self::class );
	}

	/* ------------------------------------------------------------ The connection */

	private static function kept(): array {
		return (array) get_option( self::OPTION, [] ) + [ 'user' => '', 'key' => '', 'header' => '', 'headers' => [], 'night' => true, 'broken' => '', 'why' => '' ];
	}

	private static function keep( array $change ): void {
		update_option( self::OPTION, $change + self::kept(), false );
	}

	public static function linked(): bool {
		return '' !== self::kept()['key'];
	}

	public static function on(): bool {
		return self::linked() && StoreAppConnections::runs( 'sms' );
	}

	/** What the page Bağlantılar needs. */
	public static function link(): array {
		$kept = self::kept();
		return [ 'can' => StoreAppConnections::allowed(), 'on' => self::on(), 'broken' => self::on() ? (string) $kept['broken'] : '', 'header' => $kept['header'], 'headers' => $kept['headers'], 'night' => (bool) $kept['night'] ];
	}

	/**
	 * One question to Netgsm.
	 *
	 * @return array|\WP_Error Its answer; an error carries the panel's word and, in `note`, Netgsm's own.
	 */
	private static function call( string $method, string $path, ?array $body = null, ?array $who = null ) {
		$who  ??= [ self::kept()['user'], codela_decrypt_secret( self::kept()['key'] ) ];
		$answer = wp_remote_request( self::API . $path, [
			'method'              => $method,
			'timeout'             => 15,
			'redirection'         => 0,
			'limit_response_size' => MB_IN_BYTES,
			'user-agent'          => 'Codela/' . CODELA_VERSION,
			'headers'             => [ 'Authorization' => 'Basic ' . base64_encode( implode( ':', $who ) ), 'Accept' => 'application/json', 'Content-Type' => 'application/json' ], // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication.
			'body'                => null === $body ? null : (string) wp_json_encode( $body, JSON_UNESCAPED_UNICODE ),
		] );
		$data = is_wp_error( $answer ) ? null : json_decode( (string) wp_remote_retrieve_body( $answer ), true );
		$code = is_array( $data ) ? (string) ( $data['code'] ?? '' ) : '';
		if ( '30' === $code || in_array( wp_remote_retrieve_response_code( $answer ), [ 401, 403 ], true ) ) {
			return StoreAppApi::fail( 'sms_key', 409 );
		}
		if ( ! is_array( $data ) || in_array( $code, [ '100', '101' ], true ) || wp_remote_retrieve_response_code( $answer ) >= 500 ) {
			return StoreAppApi::fail( 'sms_down', 502 );
		}
		if ( ! in_array( $code, [ '', '0', '00', '01', '02' ], true ) ) {
			return new \WP_Error( 'panel_sms_no', 'sms_no', [ 'status' => 409, 'note' => self::why( $code, (string) ( $data['description'] ?? '' ) ), 'code' => $code ] );
		}
		return $data;
	}

	private static function why( string $code, string $said ): string {
		return [
			'20' => 'Mesaj çok uzun ya da içinde gönderilemeyen bir işaret var.',
			'40' => 'Gönderici adı Netgsm hesabında kayıtlı değil.',
			'50' => 'Netgsm hesabında İYS izni açık değil.',
			'51' => 'Netgsm hesabında İYS marka bilgisi yok.',
			'80' => 'Netgsm gönderim sınırı doldu.',
			'85' => 'Aynı numaraya çok kısa sürede çok mesaj gitti.',
		][ $code ] ?? ( sanitize_text_field( mb_substr( $said, 0, 160 ) ) ?: "Hata $code" );
	}

	/** The names Netgsm has approved for this account. */
	private static function headers( array $who ) {
		$answer = self::call( 'GET', 'sms/rest/v2/msgheader', null, $who );
		return is_wp_error( $answer ) ? $answer : array_values( array_filter( array_map( static fn( $one ) => is_string( $one ) ? trim( $one ) : '', (array) ( $answer['msgheaders'] ?? [] ) ), static fn( $one ) => (bool) preg_match( '/^[^\p{C}]{3,20}$/u', $one ) ) );
	}

	public static function connect( \WP_REST_Request $request ) {
		if ( ! StoreAppConnections::allowed() ) {
			return StoreAppApi::fail( 'forbidden', 403 );
		}
		// 0850 303 0 303 and +90 850 303 03 03 are the same subscriber.
		$user = preg_replace( '/^(?:00?90|90|0)(?=\d{10}$)/', '', preg_replace( '/\D/', '', $request['user'] ) );
		$key  = trim( $request['key'] );
		if ( ! preg_match( '/^\d{10}$/', $user ) || '' === $key || preg_match( '/[\r\n\0]/', $key ) ) {
			return StoreAppApi::fail( 'sms_key', 422 );
		}
		$names = self::headers( [ $user, $key ] );
		if ( is_wp_error( $names ) ) {
			return $names;
		}
		if ( ! $names ) {
			return StoreAppApi::fail( 'sms_header', 409 );
		}
		$sealed = codela_encrypt_secret( $key );
		if ( ! codela_secret_is_encrypted( $sealed ) ) {
			return StoreAppApi::fail( 'failed', 500 );
		}
		$old   = self::kept();
		$first = '' === $old['key'];
		self::keep( [ 'user' => $user, 'key' => $sealed, 'headers' => array_slice( $names, 0, 30 ), 'header' => in_array( $old['header'], $names, true ) ? $old['header'] : $names[0], 'broken' => '', 'why' => '' ] );
		StoreAppConnections::open( 'sms' );
		self::load();
		$first && self::prepare();
		return self::page();
	}

	/** The messages module may have been off until a moment ago. */
	private static function load(): void {
		if ( ! class_exists( Notices::class ) ) {
			require_once CODELA_PLUGIN_DIR . 'modules/notifications/class-module.php';
		}
	}

	/** What a shop sends that has never sent an SMS: the two pieces of news everybody expects. Choices made before stay. */
	private static function prepare(): void {
		$raw = function_exists( 'codela_b64_unserialize' ) ? codela_b64_unserialize( get_option( 'codela_sms_settings', null ) ) : get_option( 'codela_sms_settings', [] );
		$set = Notices::get_order_notification_settings();
		$own = Notices::get_order_notification_defaults()['templates']['sms'];
		if ( ! is_array( $raw ) || empty( $raw['twilio_sid'] ) ) {
			$set['enabled_events']['sms'] = array_merge( array_intersect( (array) $set['enabled_events']['sms'], [ 'new_order' ] ), array_column( array_filter( self::NEWS, static fn( $one ) => $one[1] ), 0 ) );
		}
		foreach ( self::NEWS as $news => [ $event ] ) {
			if ( ( $set['templates']['sms'][ $event ] ?? '' ) === ( $own[ $event ] ?? '' ) ) {
				$set['templates']['sms'][ $event ] = self::text( $news );
			}
		}
		Notices::save_order_notification_settings( $set );
	}

	private static function text( string $news ): string {
		$tr = [
			'waiting'   => '{site_name}: {order_id} numaralı siparişiniz alındı. Ödemeniz gelince hazırlamaya başlayacağız.',
			'taken'     => '{site_name}: {order_id} numaralı siparişiniz alındı, hazırlanıyor. Teşekkür ederiz.',
			'shipped'   => '{site_name}: {order_id} numaralı siparişiniz {carrier_name} ile yola çıktı. Takip: {tracking_url}',
			'ready'     => '{site_name}: {order_id} numaralı siparişiniz hazır, mağazamızdan teslim alabilirsiniz.',
			'done'      => '{site_name}: {order_id} numaralı siparişiniz teslim edildi. Güle güle kullanın.',
			'cancelled' => '{site_name}: {order_id} numaralı siparişiniz iptal edildi.',
			'refunded'  => '{site_name}: {order_id} numaralı siparişinizin iadesi yapıldı. Tutarın hesabınıza geçmesi birkaç gün sürebilir.',
		];
		$en = [
			'waiting'   => '{site_name}: we have your order {order_id} and will prepare it once your payment arrives.',
			'taken'     => '{site_name}: we have your order {order_id} and are preparing it. Thank you.',
			'shipped'   => '{site_name}: your order {order_id} is on its way with {carrier_name}. Track it: {tracking_url}',
			'ready'     => '{site_name}: your order {order_id} is ready, you can collect it from our store.',
			'done'      => '{site_name}: your order {order_id} has been delivered. Enjoy.',
			'cancelled' => '{site_name}: your order {order_id} has been cancelled.',
			'refunded'  => '{site_name}: your order {order_id} has been refunded. It may take a few days to reach your account.',
		];
		return ( str_starts_with( get_locale(), 'tr' ) ? $tr : $en )[ $news ];
	}

	/** The shop has begun to be collected from: a shop that already writes about its orders writes about this too. */
	public static function add_pickup(): void {
		if ( ! self::on() ) {
			return;
		}
		self::load();
		$set = Notices::get_order_notification_settings();
		if ( ! in_array( 'status_processing', (array) $set['enabled_events']['sms'], true ) || in_array( 'status_pickup', (array) $set['enabled_events']['sms'], true ) ) {
			return;
		}
		$set['enabled_events']['sms'][]             = 'status_pickup';
		$set['templates']['sms']['status_pickup'] = self::text( 'ready' );
		Notices::save_order_notification_settings( $set );
	}

	/** Without Netgsm there may be nobody left to send: the module then rests. */
	public static function disconnect(): array {
		delete_option( self::OPTION );
		wp_unschedule_hook( self::LATER );
		$raw = function_exists( 'codela_b64_unserialize' ) ? codela_b64_unserialize( get_option( 'codela_sms_settings', null ) ) : get_option( 'codela_sms_settings', [] );
		if ( ! is_array( $raw ) || empty( $raw['twilio_sid'] ) ) {
			StoreAppConnections::close( 'sms' );
		}
		return self::page();
	}

	/* ------------------------------------------------------------ Its page */

	/** The key itself never comes back. */
	public static function page(): array {
		$out = self::link();
		if ( ! $out['on'] ) {
			return $out;
		}
		self::load();
		$left = self::left();
		$kept = self::kept();
		$set  = Notices::get_order_notification_settings();
		$news = [];
		foreach ( self::NEWS as $id => [ $event ] ) {
			if ( 'ready' === $id && ! Pickup::on() ) {
				continue;
			}
			$news[ $id ] = [
				'on'   => codela_is_module_active( 'sms' ) && ! empty( $set['notify_customer']['sms'] ) && in_array( $event, (array) $set['enabled_events']['sms'], true ),
				'text' => strtr( (string) ( $set['templates']['sms'][ $event ] ?? '' ) ?: self::text( $id ), array_flip( self::WORDS ) ),
			];
		}
		return [
			'broken'  => (string) $kept['broken'],
			'user'    => $kept['user'],
			'header'  => $kept['header'],
			'headers' => $kept['headers'],
			'night'   => (bool) $kept['night'],
			'why'     => (string) $kept['why'],
			'left'    => $left,
			'news'    => $news,
			'words'   => array_map( static fn( $code ) => self::sample()[ $code ], self::WORDS ),
		] + $out;
	}

	/** Roughly what the words turn into, for guessing how long a message gets. */
	private static function sample(): array {
		return [ '{site_name}' => StoreAppApi::text( get_bloginfo( 'name' ) ), '{order_id}' => '12345', '{customer_name}' => 'Ayşe Yılmaz', '{order_total}' => '1.250,00 TL', '{carrier_name}' => 'Yurtiçi Kargo', '{tracking_url}' => str_repeat( 'x', 70 ) ];
	}

	/** What is left in the account, in Netgsm's own words: "1240 SMS". Asked at most every two minutes. */
	private static function left(): string {
		$known = get_transient( 'codela_sms_left' );
		if ( is_string( $known ) ) {
			return $known;
		}
		$kept   = self::kept();
		$answer = self::call( 'POST', 'balance', [ 'usercode' => $kept['user'], 'password' => codela_decrypt_secret( $kept['key'] ), 'stip' => 3 ] );
		if ( is_wp_error( $answer ) ) {
			'sms_key' === $answer->get_error_message() && self::keep( [ 'broken' => 'key' ] );
			return '';
		}
		$list  = is_array( $answer['balance'] ?? null ) ? $answer['balance'] : [];
		$count = static fn( string $word ) => array_sum( array_map( static fn( $one ) => false !== mb_stripos( (string) ( $one['balance_name'] ?? '' ), $word ) ? (float) str_replace( ',', '.', (string) ( $one['amount'] ?? 0 ) ) : 0.0, array_filter( $list, 'is_array' ) ) );
		$sms   = $count( 'SMS' );
		$money = $count( 'Kredi' );
		$left  = ! $list ? '' : ( $sms > 0 || $money <= 0 ? number_format( $sms, 0, ',', '.' ) . ' SMS' : number_format( $money, 2, ',', '.' ) . ' kredi' );
		set_transient( 'codela_sms_left', $left, 2 * MINUTE_IN_SECONDS );
		return $left;
	}

	private static function ready() {
		return self::on() ? null : StoreAppApi::fail( 'changed', 409 );
	}

	public static function header( \WP_REST_Request $request ) {
		if ( ! self::on() || ! in_array( $request['header'], self::kept()['headers'], true ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		self::keep( [ 'header' => $request['header'] ] );
		return self::page();
	}

	public static function night( \WP_REST_Request $request ) {
		$no = self::ready();
		if ( ! $no ) {
			self::keep( [ 'night' => (bool) $request['on'] ] );
		}
		return $no ?? self::page();
	}

	public static function news( \WP_REST_Request $request ) {
		$no = self::ready();
		if ( $no ) {
			return $no;
		}
		$text = trim( strtr( sanitize_textarea_field( $request['text'] ), self::WORDS ) );
		if ( '' === $text ) {
			return StoreAppApi::fail( 'empty', 422 );
		}
		self::load();
		[ $event ] = self::NEWS[ $request['news'] ];
		$set    = Notices::get_order_notification_settings();
		$events = array_diff( (array) $set['enabled_events']['sms'], [ $event ] );
		$set['enabled_events']['sms']      = array_values( $request['on'] ? array_merge( $events, [ $event ] ) : $events );
		$set['templates']['sms'][ $event ] = $text;
		Notices::save_order_notification_settings( $set );
		if ( $request['on'] && ! codela_is_module_active( 'sms' ) ) {
			\Codela\Core\ModuleRegistry::instance()->activate( 'sms' );
		}
		return self::page();
	}

	/** One message to the owner's own phone, not more often than every half minute. */
	public static function try_out( \WP_REST_Request $request ) {
		$no = self::ready();
		if ( $no ) {
			return $no;
		}
		$phone = codela_format_phone_number( $request['phone'] );
		if ( ! $phone || '' === self::number( $phone ) ) {
			return StoreAppApi::fail( 'phone', 422 );
		}
		if ( get_transient( 'codela_sms_tried' ) ) {
			return StoreAppApi::fail( 'sms_wait', 429 );
		}
		set_transient( 'codela_sms_tried', 1, 30 );
		$answer = self::hand( $phone, self::sample()['{site_name}'] . ': ' . wp_date( 'H:i' ) . ' deneme mesajı. SMS bağlantın çalışıyor.', 'transactional' );
		return is_wp_error( $answer ) ? $answer : self::page();
	}

	/* ------------------------------------------------------------ Sending */

	/** Netgsm wants 5321234567, and 00 before the country for a number abroad. '' for a Turkish number that takes no SMS. */
	private static function number( string $phone ): string {
		$digits = ltrim( $phone, '+' );
		if ( str_starts_with( $digits, '90' ) && 12 === strlen( $digits ) ) {
			return '5' === $digits[2] ? substr( $digits, 2 ) : '';
		}
		return preg_match( '/^\d{8,15}$/', $digits ) ? '00' . $digits : '';
	}

	/** @return true|\WP_Error */
	private static function hand( string $phone, string $message, string $purpose ) {
		self::$down = false;
		$kept    = self::kept();
		$message = trim( strtr( $message, self::PLAIN ) );
		$answer  = self::call( 'POST', 'sms/rest/v2/send', [
			'msgheader' => $kept['header'],
			'messages'  => [ [ 'msg' => $message, 'no' => self::number( $phone ) ] ],
			// A message without ç, ğ, ı, ş is shorter and costs less; anything outside both alphabets needs the third one.
			'encoding'  => ! preg_match( '/[^\x0A\x20-\x7EÖÜöüäßÄ§çğışĞİŞÇ]/u', $message ) ? ( preg_match( '/[çğışĞİŞ]/u', $message ) ? 'TR' : 'UTF-8' ) : 'UNICODE',
			'iysfilter' => in_array( $purpose, self::SELLING, true ) ? '11' : '0',
			'appname'   => 'Codela',
		] );
		if ( is_wp_error( $answer ) ) {
			$what       = $answer->get_error_message();
			self::$down = 'sms_down' === $what;
			self::$down || self::keep( [ 'broken' => 'sms_key' === $what ? 'key' : '', 'why' => (string) ( $answer->get_error_data()['note'] ?? '' ) ] );
			return $answer;
		}
		delete_transient( 'codela_sms_left' );
		( $kept['broken'] || $kept['why'] ) && self::keep( [ 'broken' => '', 'why' => '' ] );
		return true;
	}

	/** The SMS module's way out while Netgsm is connected. @return true|string */
	public static function send( $phone, string $message, string $purpose = 'transactional' ) {
		if ( ! is_string( $phone ) || '' === self::number( $phone ) ) {
			return __( 'Invalid phone number format.', 'codela-commerce-toolkit' );
		}
		$answer = self::hand( $phone, $message, $purpose );
		return is_wp_error( $answer ) ? 'Netgsm: ' . ( (string) ( $answer->get_error_data()['note'] ?? '' ) ?: ( self::$down ? 'cevap vermedi' : 'kullanıcı adı ya da şifre kabul edilmedi' ) ) : true;
	}

	/* ------------------------------------------------------------ News of an order */

	private static function event( string $status ): string {
		return in_array( $status, [ 'shipped', 'kargoda' ], true ) ? 'status_shipped' : 'status_' . $status;
	}

	/** Whether this news is one the shop sends, to somebody of its own. */
	private static function wanted( \WC_Order $order, string $event ): bool {
		$set = Notices::get_order_notification_settings();
		return in_array( $event, array_column( self::NEWS, 0 ), true )
			&& ! empty( $set['notify_customer']['sms'] ) && in_array( $event, (array) $set['enabled_events']['sms'], true )
			&& ! Markets::is( $order ) && ! $order->get_meta( self::SENT . $event )
			// The cargo module can be told to write the tracking number by SMS itself; one of the two is enough.
			&& ! ( 'status_shipped' === $event && self::cargo_writes() );
	}

	private static function cargo_writes(): bool {
		$module = codela_is_module_active( 'cargo-tracking' ) ? codela_suite()->get_module( 'cargo-tracking' ) : null;
		return $module && method_exists( $module, 'get_settings' ) && ! empty( $module->get_settings()['notify_sms'] );
	}

	/** Called by the SMS module when an order moves. True: it is taken care of here. */
	public static function takes( int $id, string $status ): bool {
		if ( ! self::on() ) {
			return false;
		}
		self::load();
		$order = wc_get_order( $id );
		if ( $order instanceof \WC_Order && $order->get_billing_phone() && self::wanted( $order, self::event( $status ) ) ) {
			wp_schedule_single_event( self::next( time(), $id ), self::LATER, [ $id, $status, 0 ] );
		}
		return true;
	}

	/** Now, or nine in the morning; the night's messages leave over ten minutes, not all at once. */
	private static function next( int $from, int $id ): int {
		$local = ( new \DateTimeImmutable( '@' . $from ) )->setTimezone( wp_timezone() );
		$hour  = (int) $local->format( 'G' );
		if ( ! self::kept()['night'] || $hour < self::NIGHT[0] && $hour >= self::NIGHT[1] ) {
			return $from;
		}
		return ( $hour >= self::NIGHT[0] ? $local->modify( '+1 day' ) : $local )->setTime( self::NIGHT[1], $id % 10 )->getTimestamp();
	}

	public static function later( $id, $status, $try = 0 ): void {
		$order = wc_get_order( (int) $id );
		$event = self::event( (string) $status );
		if ( ! self::on() || ! codela_is_module_active( 'sms' ) || ! $order instanceof \WC_Order || $order->get_status() !== $status ) {
			return;
		}
		self::load();
		$when = self::next( time(), (int) $id );
		if ( $when > time() + MINUTE_IN_SECONDS ) {
			// Cron came late and it is night again.
			wp_schedule_single_event( $when, self::LATER, [ (int) $id, $status, (int) $try ] );
			return;
		}
		if ( ! self::wanted( $order, $event ) ) {
			return;
		}
		self::$down = false;
		$answer = Notices::notify( [
			'channel'        => 'sms',
			'to'             => $order->get_billing_phone(),
			'message'        => self::fill( (string) Notices::get_order_notification_settings()['templates']['sms'][ $event ], $order ),
			'source'         => $event,
			'order_id'       => (int) $id,
			'recipient_type' => 'customer',
			'recipient_name' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'event_id'       => $event . '_' . (int) $id,
		] );
		if ( true === $answer || 'queued' === $answer ) {
			$order->update_meta_data( self::SENT . $event, time() );
			$order->save();
		} elseif ( self::$down && $try + 1 < self::TRIES ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS * ( $try + 1 ), self::LATER, [ (int) $id, $status, $try + 1 ] );
		}
	}

	/** The words of a text turned into this order's own; a sentence about a link that is not there goes with it. */
	public static function fill( string $text, \WC_Order $order ): string {
		return strtr( self::cargo( $text, $order ), [
			'{site_name}'     => StoreAppApi::text( get_bloginfo( 'name' ) ),
			'{order_id}'      => $order->get_order_number(),
			'{customer_name}' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'{order_total}'   => StoreAppApi::text( wp_strip_all_tags( $order->get_formatted_order_total() ) ),
			'{order_items}'   => implode( ', ', array_map( static fn( $item ) => $item->get_quantity() . 'x ' . $item->get_name(), $order->get_items() ) ),
		] );
	}

	/** The cargo firm and its link, for the SMS module's own texts too. */
	public static function cargo( string $text, \WC_Order $order ): string {
		if ( ! str_contains( $text, '{carrier_name}' ) && ! str_contains( $text, '{tracking_url}' ) ) {
			return $text;
		}
		$cargo = StoreAppApi::cargo( $order );
		$name  = (string) ( array_column( $cargo['carriers'], 'name', 'id' )[ $cargo['carrier'] ] ?? '' );
		if ( '' === $name ) {
			$text = (string) preg_replace( '/\s*(?:with\s+)?\{carrier_name\}(?:\s+ile\b)?/u', '', $text );
		}
		if ( '' === $cargo['url'] ) {
			$text = trim( (string) preg_replace( '/(?:(?<=[.!?\n])|^)[^.!?\n]*\{tracking_url\}[^.!?\n]*[.!?]?/u', '', $text ) );
		}
		return strtr( $text, [ '{carrier_name}' => $name, '{tracking_url}' => $cargo['url'] ] );
	}
}
