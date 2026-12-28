<?php
/**
 * Parçalı kargo (2.1 P1-59): an order that leaves the shop in more than one parcel.
 *
 * The owner says what goes now; the order stays "to be prepared" until its last piece has left. Each parcel is kept on
 * the order with what is in it and its own tracking number. The last one is the order's ordinary shipment: its number
 * is where the cargo module has always kept it. An order that leaves whole has none of this.
 */

namespace Codela\Modules\CargoTracking;

use Codela\Includes\StoreAppApi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Parcels {

	private const META = '_codela_parcels';

	public static function boot(): void {
		foreach ( [ 'shipped', 'kargoda', 'completed' ] as $status ) {
			add_action( 'woocommerce_order_status_' . $status, [ self::class, 'close' ], 5 );
		}
		add_action( 'woocommerce_order_refunded', [ self::class, 'refunded' ], 20 );
		add_action( 'woocommerce_order_details_after_order_table', [ self::class, 'on_order_page' ], 5 );
		add_action( 'woocommerce_email_before_order_table', [ self::class, 'in_last_mail' ], 14, 4 );
		add_filter( 'woocommerce_email_classes', static function ( $list ) {
			if ( ! self::on() ) {
				return $list;
			}
			require_once __DIR__ . '/class-email-part.php';
			return (array) $list + [ 'Codela_Email_Part' => new Email_Part() ];
		} );
	}

	private static function on(): bool {
		return codela_is_module_active( 'cargo-tracking' );
	}

	/* ------------------------------------------------------------ What has left and what has not */

	/** @return array<int,array{at:int,items:array<int,int>,carrier:string,tracking:string,last?:bool}> */
	public static function sent( \WC_Order $order ): array {
		$sent = $order->get_meta( self::META );
		return is_array( $sent ) ? array_values( array_filter( $sent, static fn( $one ) => ! empty( $one['items'] ) ) ) : [];
	}

	/** Order line => pieces that are still in the shop. What was given back is not sent any more. */
	public static function left( \WC_Order $order ): array {
		$gone = [];
		foreach ( self::sent( $order ) as $parcel ) {
			foreach ( $parcel['items'] as $id => $count ) {
				$gone[ $id ] = ( $gone[ $id ] ?? 0 ) + (int) $count;
			}
		}
		$left = [];
		foreach ( $order->get_items() as $id => $item ) {
			$product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
			if ( ! $item instanceof \WC_Order_Item_Product || $product && ! $product->needs_shipping() ) {
				continue;
			}
			$count = (int) $item->get_quantity() - abs( (int) $order->get_qty_refunded_for_item( $id ) ) - ( $gone[ $id ] ?? 0 );
			if ( $count > 0 ) {
				$left[ $id ] = $count;
			}
		}
		return $left;
	}

	/** Pieces of a line that a label made now would carry; all of it for one on its way back. */
	public static function count( \WC_Order $order, int $id, int $all ): int {
		return 'processing' === $order->get_status() && self::sent( $order ) ? self::left( $order )[ $id ] ?? 0 : $all;
	}

	/**
	 * May it be sent in parts? Asked only for an order that waits to be sent. What is paid at the door is one sum, so
	 * it goes in one parcel.
	 */
	public static function open( \WC_Order $order ): bool {
		return self::on() && 'processing' === $order->get_status() && ( 'cod' !== $order->get_payment_method() || $order->get_date_paid() ) && array_sum( self::left( $order ) ) > 1;
	}

	/* ------------------------------------------------------------ The panel */

	private static function carrier( string $slug ): string {
		return '' === $slug ? '' : (string) ( Module::carriers()[ $slug ]['label'] ?? $slug );
	}

	/** Each parcel as people read it; the last one's number is the order's own. */
	private static function told( \WC_Order $order ): array {
		$sent = self::sent( $order );
		if ( $sent ) {
			// Orders outlive the module: while it is off nobody else brings its class.
			require_once __DIR__ . '/class-module.php';
		}
		return array_map( static function ( array $parcel ) use ( $order ): array {
			$slug     = empty( $parcel['last'] ) ? (string) $parcel['carrier'] : (string) $order->get_meta( Module::META_CARRIER );
			$tracking = empty( $parcel['last'] ) ? (string) $parcel['tracking'] : (string) $order->get_meta( Module::META_TRACKING );
			$items    = [];
			foreach ( $parcel['items'] as $id => $count ) {
				$item    = $order->get_item( $id );
				$items[] = [ 'name' => $item ? StoreAppApi::text( $item->get_name() ) : '', 'qty' => (int) $count ];
			}
			return [ 'at' => (int) $parcel['at'], 'items' => $items, 'firm' => self::carrier( $slug ), 'tracking' => $tracking, 'url' => $slug && $tracking ? (string) Module::get_track_url( $slug, $tracking ) : '' ];
		}, $sent );
	}

	public static function page( \WC_Order $order, bool $waits ): array {
		$left = [];
		foreach ( $waits && self::open( $order ) ? self::left( $order ) : [] as $id => $count ) {
			$item   = $order->get_item( $id );
			$left[] = [ 'id' => $id, 'name' => StoreAppApi::text( $item->get_name() ), 'qty' => $count ];
		}
		return [ 'parcels' => self::told( $order ), 'left' => $left ];
	}

	/** @return true|\WP_Error|null Null when everything that is left was chosen: that is the ordinary last step. */
	public static function send( \WC_Order $order, array $items, string $carrier, string $tracking, bool $notify, int $seen ) {
		$left = self::left( $order );
		// Another tap, or somebody else, has sent a parcel meanwhile.
		if ( count( self::sent( $order ) ) !== $seen || ! self::open( $order ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		$items = array_filter( array_map( 'intval', $items ), static fn( $count ) => $count > 0 );
		foreach ( $items as $id => $count ) {
			if ( $count > ( $left[ $id ] ?? 0 ) ) {
				return StoreAppApi::fail( 'changed', 409 );
			}
		}
		if ( ! $items ) {
			return StoreAppApi::fail( 'part' );
		}
		if ( '' !== $tracking && ! isset( Module::carriers()[ $carrier ] ) ) {
			return StoreAppApi::fail( 'carrier' );
		}
		if ( array_sum( $items ) === array_sum( $left ) ) {
			return null;
		}
		$sent   = self::sent( $order );
		$sent[] = [ 'at' => time(), 'items' => $items, 'carrier' => '' === $tracking ? '' : $carrier, 'tracking' => $tracking ];
		$order->update_meta_data( self::META, $sent );
		$order->save();
		$parcels = self::told( $order );
		$new     = end( $parcels );
		$order->add_order_note( count( $parcels ) . '. paket kargoya verildi: ' . self::list_of( $new ) . ( '' === $new['tracking'] ? '' : ". {$new['firm']}, {$new['tracking']}" ), 0, true );
		if ( $notify ) {
			$mail = WC()->mailer()->get_emails()['Codela_Email_Part'] ?? null;
			$mail && $mail->is_enabled() && $mail->tell( $order, $new );
		}
		return true;
	}

	public static function list_of( array $parcel ): string {
		return implode( ', ', array_map( static fn( $item ) => $item['name'] . ' × ' . $item['qty'], $parcel['items'] ) );
	}

	/* ------------------------------------------------------------ The order moves */

	/** What was still in the shop has left with the order's own shipment, from wherever that was said. */
	public static function close( $id ): void {
		$order = wc_get_order( $id );
		$sent  = $order instanceof \WC_Order ? self::sent( $order ) : [];
		$left  = $sent ? self::left( $order ) : [];
		if ( $left ) {
			$sent[] = [ 'at' => time(), 'items' => $left, 'carrier' => '', 'tracking' => '', 'last' => true ];
			$order->update_meta_data( self::META, $sent );
			$order->save();
		}
	}

	/** The rest was given back instead of sent: nothing waits in the shop any more. */
	public static function refunded( $id ): void {
		$order = wc_get_order( $id );
		if ( $order instanceof \WC_Order && 'processing' === $order->get_status() && self::sent( $order ) && ! self::left( $order ) ) {
			$order->update_status( 'shipped', 'Kalan ürünler iade edildi.' );
		}
	}

	/* ------------------------------------------------------------ The customer */

	public static function on_order_page( $order ): void {
		$parcels = $order instanceof \WC_Order && self::on() ? self::told( $order ) : [];
		if ( ! $parcels || $order->has_status( [ 'cancelled', 'refunded', 'failed' ] ) ) {
			return;
		}
		echo '<section class="codela-parcels"><h2>' . esc_html__( 'Parcels', 'codela-commerce-toolkit' ) . '</h2>';
		foreach ( $parcels as $n => $parcel ) {
			/* translators: %d: number of the parcel */
			echo '<p><strong>' . esc_html( sprintf( __( 'Parcel %d', 'codela-commerce-toolkit' ), $n + 1 ) ) . '</strong><br>' . esc_html( self::list_of( $parcel ) );
			if ( '' !== $parcel['tracking'] ) {
				echo '<br>' . esc_html( trim( $parcel['firm'] . ' ' . $parcel['tracking'] ) ) . ( $parcel['url'] ? '<br><a href="' . esc_url( $parcel['url'] ) . '" target="_blank" rel="noopener noreferrer" style="text-decoration:underline">' . esc_html__( 'Track shipment', 'codela-commerce-toolkit' ) . '</a>' : '' );
			}
			echo '</p>';
		}
		echo 'processing' === $order->get_status() ? '<p>' . esc_html__( 'The rest is being prepared and will follow in another parcel.', 'codela-commerce-toolkit' ) . '</p>' : '';
		echo '</section>';
	}

	/** The message of the last parcel lists the whole order; this says what is in it. The order it brings is from a moment before close(). */
	public static function in_last_mail( $order, $sent_to_admin = false, $plain = false, $email = null ): void {
		$parcels = ! $sent_to_admin && $email instanceof \WC_Email && 'customer_kargoda_order' === $email->id && $order instanceof \WC_Order && self::sent( $order ) ? self::told( wc_get_order( $order->get_id() ) ) : [];
		if ( count( $parcels ) < 2 ) {
			return;
		}
		/* translators: %s: products and their counts */
		$text = sprintf( __( 'In this parcel: %s. The rest was sent before.', 'codela-commerce-toolkit' ), self::list_of( end( $parcels ) ) );
		echo $plain ? esc_html( $text ) . "\n\n" : '<p>' . esc_html( $text ) . '</p>';
	}
}
