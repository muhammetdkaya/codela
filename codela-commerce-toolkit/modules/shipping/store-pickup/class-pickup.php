<?php
/**
 * Mağazadan teslim (2.1 P1-56): the customer collects the order from the shop.
 *
 * While the module is on, the checkout offers it beside the shop's own delivery choices. Such an order is not sent:
 * it is made ready, the customer is told where and when, and it ends when it is handed over. An order that is to be
 * collected keeps its steps when the module is off, also one that came through WooCommerce's own pickup.
 */

namespace Codela\Modules\StorePickup;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppSettings;
use Codela\Modules\Sms\Netgsm;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Pickup {

	/** The order is ready and waits for the customer. */
	public const STATUS   = 'pickup';
	private const RATE    = 'local_pickup:codela';
	/** WooCommerce's own two ways of collecting, and ours, which goes by the first one's name. */
	private const METHODS = [ 'local_pickup', 'pickup_location' ];
	private const KEPT    = 'codela_store_pickup_settings';
	/** From the first order that waited: its status must stay known. */
	private const USED    = 'codela_store_pickup_used';

	private static bool $known = false;

	public static function boot(): void {
		add_action( 'init', static function (): void {
			if ( class_exists( 'WooCommerce' ) && ( get_option( self::USED ) || self::on() ) ) {
				self::know();
			}
		}, 2 );
	}

	public static function on(): bool {
		return codela_is_module_active( 'store-pickup' );
	}

	/* ------------------------------------------------------------ Where and when */

	/** @return array{address:string,hours:string} What the owner wrote, or what the shop already says about itself. */
	public static function place(): array {
		$kept = get_option( self::KEPT, null );
		if ( is_array( $kept ) && '' !== (string) ( $kept['address'] ?? '' ) ) {
			return [ 'address' => (string) $kept['address'], 'hours' => (string) ( $kept['hours'] ?? '' ) ];
		}
		$address = '';
		if ( class_exists( 'WooCommerce' ) ) {
			$country = wc_get_base_location();
			$state   = WC()->countries->get_states( $country['country'] )[ $country['state'] ] ?? '';
			$street  = trim( WC()->countries->get_base_address() . ' ' . WC()->countries->get_base_address_2() );
			$address = '' === $street ? '' : implode( ', ', array_filter( [ $street, trim( WC()->countries->get_base_postcode() . ' ' . WC()->countries->get_base_city() ), $state ] ) );
		}
		$contact = StoreAppSettings::contact() ?? [];
		// A new shop's contact page still carries the sample's words; those lead nobody anywhere.
		$said = static fn( string $key ): string => preg_match( '/örnek/iu', (string) ( $contact[ $key ] ?? '' ) ) ? '' : trim( (string) ( $contact[ $key ] ?? '' ) );
		return [ 'address' => StoreAppApi::text( $address ?: $said( 'address' ) ), 'hours' => StoreAppApi::text( $said( 'hours' ) ) ];
	}

	public static function keep( string $address, string $hours ): void {
		update_option( self::KEPT, [ 'address' => mb_substr( trim( $address ), 0, 300 ), 'hours' => mb_substr( trim( $hours ), 0, 120 ) ] );
		self::ask_again();
	}

	/** Baskets keep the delivery choices they were shown. */
	private static function ask_again(): void {
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	/** Where this order waits: WooCommerce's own pickup writes the place on the order. */
	public static function where( \WC_Order $order ): array {
		foreach ( $order->get_shipping_methods() as $line ) {
			$address = (string) $line->get_meta( 'pickup_address' );
			if ( '' !== $address ) {
				return [ 'address' => trim( $line->get_meta( 'pickup_location' ) . "\n" . $address ), 'hours' => (string) $line->get_meta( 'pickup_details' ) ];
			}
		}
		return self::place();
	}

	/* ------------------------------------------------------------ The panel */

	public static function register(): void {
		StoreAppApi::route( 'shipping/pickup', 'POST', 'save', 'manage_woocommerce', [
			'on'      => [ 'type' => 'boolean', 'required' => true ],
			'address' => [ 'type' => 'string', 'default' => '', 'maxLength' => 300 ],
			'hours'   => [ 'type' => 'string', 'default' => '', 'maxLength' => 120 ],
		], self::class );
	}

	public static function page(): array {
		return [ 'on' => self::on() ] + self::place();
	}

	public static function save( \WP_REST_Request $request ) {
		if ( $request['on'] ) {
			$address = trim( sanitize_textarea_field( $request['address'] ) );
			if ( '' === $address ) {
				return StoreAppApi::fail( 'pickup' );
			}
			self::keep( $address, sanitize_text_field( $request['hours'] ) );
		}
		$registry = \Codela\Core\ModuleRegistry::instance();
		$first    = ! self::on();
		if ( $request['on'] ) {
			$registry->migrate_group_selections();
			foreach ( [ 'shipping', 'store-pickup' ] as $slug ) {
				if ( ! $registry->is_active( $slug ) ) {
					codela_enable_module( $slug );
					$registry->activate( $slug );
				}
			}
		} else {
			$registry->deactivate( 'store-pickup' );
		}
		self::ask_again();
		if ( $first && self::on() ) {
			Netgsm::add_pickup();
		}
		return self::on() === (bool) $request['on'] ? \Codela\Includes\StoreAppMoney::shipping() : StoreAppApi::fail( 'failed', 500 );
	}

	/* ------------------------------------------------------------ The checkout */

	/** Everything a shop that is not collected from should not see. */
	public static function offer(): void {
		add_filter( 'woocommerce_package_rates', [ self::class, 'rates' ], 90, 2 );
		add_filter( 'woocommerce_cart_shipping_method_full_label', [ self::class, 'under_rate' ], 10, 2 );
		foreach ( [ 'title', 'description' ] as $part ) {
			add_filter( 'woocommerce_gateway_' . $part, [ self::class, 'pay_there_' . $part ], 20, 2 );
		}
	}

	public static function rates( $rates, $package ) {
		$rates   = (array) $rates;
		$country = (string) ( $package['destination']['country'] ?? '' );
		$place   = self::place();
		if ( '' === $place['address'] || '' !== $country && WC()->countries->get_base_country() !== $country ) {
			return $rates;
		}
		foreach ( $rates as $rate ) {
			if ( in_array( $rate->get_method_id(), self::METHODS, true ) ) {
				return $rates;
			}
		}
		$rate = new \WC_Shipping_Rate( self::RATE, __( 'Pick up from the store', 'codela-commerce-toolkit' ), 0, [], 'local_pickup' );
		if ( is_callable( [ $rate, 'set_description' ] ) ) {
			$rate->set_description( implode( ' · ', array_filter( $place ) ) );
		}
		// Last in the list, so that nobody gets it without choosing it.
		return $rates + [ self::RATE => $rate ];
	}

	/** Where and when, under its name. */
	public static function under_rate( $label, $rate ) {
		return $rate instanceof \WC_Shipping_Rate && self::RATE === $rate->get_id() ? $label . ' <small class="codela-pickup-place" style="display:block;flex-basis:100%;opacity:.75">' . esc_html( implode( ' · ', array_filter( self::place() ) ) ) . '</small>' : $label;
	}

	/** Cash on delivery becomes paying in the shop when nothing is delivered. */
	private static function collecting(): bool {
		if ( is_admin() && ! wp_doing_ajax() || ! WC()->session ) {
			return false;
		}
		$chosen = array_filter( array_map( 'strval', (array) WC()->session->get( 'chosen_shipping_methods', [] ) ) );
		return $chosen && ! array_filter( $chosen, static fn( $id ) => ! in_array( strtok( $id, ':' ), self::METHODS, true ) );
	}

	public static function pay_there_title( $title, $id ) {
		return 'cod' === $id && self::collecting() ? __( 'Pay in the store', 'codela-commerce-toolkit' ) : $title;
	}

	public static function pay_there_description( $text, $id ) {
		return 'cod' === $id && self::collecting() ? __( 'You pay when you collect your order.', 'codela-commerce-toolkit' ) : $text;
	}

	/** For the module's picture in wp-admin: the choice as the checkout shows it. */
	public static function picture(): string {
		$place = implode( ' · ', array_filter( self::place() ) ) ?: __( 'Address', 'codela-commerce-toolkit' );
		return '<div style="display:grid;gap:4px;padding:16px;border:1px solid #ddd;border-radius:12px"><strong>' . esc_html__( 'Pick up from the store', 'codela-commerce-toolkit' ) . '</strong><small>' . esc_html( $place ) . '</small></div>';
	}

	/* ------------------------------------------------------------ The order */

	public static function is( \WC_Order $order ): bool {
		$lines = $order->get_shipping_methods();
		return $lines && ! array_filter( $lines, static fn( $line ) => ! in_array( $line->get_method_id(), self::METHODS, true ) );
	}

	/** Ready: the customer is told. */
	public static function call( \WC_Order $order ): void {
		update_option( self::USED, 1 );
		self::know();
		$order->update_status( self::STATUS, '', true );
	}

	/** Make the status, its e-mail and what the customer sees known, once. */
	private static function know(): void {
		if ( self::$known ) {
			return;
		}
		self::$known = true;
		$status      = static function (): void {
			register_post_status( 'wc-' . self::STATUS, [
				'label'                     => self::label(),
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => codela_order_status_count_label( self::label() ),
			] );
		};
		did_action( 'init' ) && ! doing_action( 'init' ) ? $status() : add_action( 'init', $status, 5 );
		add_filter( 'wc_order_statuses', static function ( $list ) {
			$out = [];
			foreach ( (array) $list as $key => $name ) {
				$out[ $key ] = $name;
				if ( 'wc-processing' === $key ) {
					$out[ 'wc-' . self::STATUS ] = self::label();
				}
			}
			return $out + [ 'wc-' . self::STATUS => self::label() ];
		}, 6 );
		add_filter( 'woocommerce_email_actions', static fn( $list ) => array_merge( (array) $list, [ 'woocommerce_order_status_' . self::STATUS ] ) );
		add_filter( 'woocommerce_email_classes', static function ( $list ) {
			require_once __DIR__ . '/class-email-pickup.php';
			return (array) $list + [ 'Codela_Email_Pickup' => new Email_Pickup() ];
		} );
		// A process that started without the status has not wired its e-mail.
		if ( did_action( 'woocommerce_init' ) && did_action( 'init' ) && ! doing_action( 'init' ) ) {
			add_action( 'woocommerce_order_status_' . self::STATUS, [ 'WC_Emails', 'send_transactional_email' ], 10, 10 );
			WC()->mailer()->init();
		}
		add_action( 'woocommerce_order_details_after_order_table', [ self::class, 'on_order_page' ] );
		add_action( 'woocommerce_before_thankyou', [ self::class, 'pay_there_later' ], 1 );
		add_action( 'woocommerce_email_before_order_table', [ self::class, 'pay_there_later' ], 1 );
	}

	/** What cash on delivery tells the customer afterwards speaks of a delivery. */
	public static function pay_there_later( $order ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order );
		$cash  = WC()->payment_gateways()->payment_gateways()['cod'] ?? null;
		if ( ! $order instanceof \WC_Order || ! $cash instanceof \WC_Gateway_COD ) {
			return;
		}
		// The next order in the same process has its own words.
		$cash->instructions = self::is( $order ) ? __( 'You pay when you collect your order.', 'codela-commerce-toolkit' ) : (string) $cash->get_option( 'instructions' );
	}

	public static function label(): string {
		return __( 'Ready for pickup', 'codela-commerce-toolkit' );
	}

	/** On the customer's order page and after the checkout, until it is over. */
	public static function on_order_page( $order ): void {
		if ( ! $order instanceof \WC_Order || ! self::is( $order ) || $order->has_status( [ 'cancelled', 'refunded', 'failed', 'completed' ] ) ) {
			return;
		}
		$where = self::where( $order );
		if ( '' === $where['address'] ) {
			return;
		}
		echo '<section class="codela-pickup"><h2>' . esc_html( $order->has_status( self::STATUS ) ? __( 'Your order is ready', 'codela-commerce-toolkit' ) : __( 'Pick up from the store', 'codela-commerce-toolkit' ) ) . '</h2><p>'
			. nl2br( esc_html( $where['address'] ) ) . ( '' === $where['hours'] ? '' : '<br>' . esc_html( $where['hours'] ) ) . '</p>'
			. ( $order->has_status( self::STATUS ) ? '' : '<p>' . esc_html__( 'We will write to you when it is ready.', 'codela-commerce-toolkit' ) . '</p>' ) . '</section>';
	}
}
