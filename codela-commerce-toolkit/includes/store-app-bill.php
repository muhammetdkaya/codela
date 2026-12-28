<?php
/**
 * Fatura in the store app: what the bill is made out with, and the PDF that goes with the order.
 *
 * With an invoice firm connected the bill is made from here (Invoices), else in a program of the owner's
 * own. The file is kept by the Fatura PDF module,
 * sealed and outside the public folders; this page only hands it over.
 */

namespace Codela\Includes;

use Codela\Modules\EInvoice\Invoices;
use Codela\Modules\Marketplaces\Markets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppBill {

	public static function register(): void {
		$id = [ 'id' => [ 'type' => 'integer', 'minimum' => 1, 'required' => true ] ];
		StoreAppApi::route( 'orders/(?P<id>\d+)/bill', 'GET', 'one', 'edit_shop_orders', $id, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/bill', 'POST', 'put', 'edit_shop_orders', $id, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/bill/send', 'POST', 'send', 'edit_shop_orders', $id, self::class );
		StoreAppApi::route( 'orders/(?P<id>\d+)/bill/remove', 'POST', 'remove', 'edit_shop_orders', $id, self::class );
	}

	private static function files(): ?object {
		$class = '\\Codela\\Modules\\InvoicePdf\\Module';
		return codela_is_module_active( 'invoice-pdf' ) && class_exists( $class ) ? new $class( null ) : null;
	}

	/** For the order page: what the invoice firm is doing with it, else whether there is a file. */
	public static function state( \WC_Order $order ): string {
		$file = self::file_state( $order );
		return 'here' === $file ? $file : ( Invoices::state( $order ) ?: $file );
	}

	/** "off" when no file can be added, else whether there is one. */
	public static function file_state( \WC_Order $order ): string {
		$files = self::files();
		return ! $files ? 'off' : ( $files->app_invoice( $order ) ? 'here' : 'none' );
	}

	/** The buyer's side of the bill. */
	private static function to( \WC_Order $order ): array {
		$class  = '\\Codela\\Modules\\CheckoutPro\\Module';
		$extra  = Markets::tax( $order ) ?? ( codela_is_module_active( 'checkout-pro' ) && class_exists( $class ) ? ( new $class( null ) )->app_bill( $order ) : [ 'company' => '', 'office' => '', 'field' => '', 'masked' => '', 'key' => '' ] );
		// The whole number and the file are handed out by wp-admin's own doors, which know only the owner.
		if ( StoreAppTeam::duty() ) {
			$extra['key'] = '';
		}
		$region = WC()->countries->get_states( $order->get_billing_country() )[ $order->get_billing_state() ] ?? $order->get_billing_state();
		return array_map( [ StoreAppApi::class, 'text' ], $extra ) + [
			'person'  => trim( $order->get_formatted_billing_full_name() ),
			'firm'    => $order->get_billing_company(),
			'address' => array_values( array_filter( [
				StoreAppApi::neighborhood( $order, 'billing' ),
				$order->get_billing_address_1(),
				$order->get_billing_address_2(),
				trim( implode( ' ', array_filter( [ $order->get_billing_postcode(), $order->get_billing_city() ] ) ) . ( $region ? ', ' . $region : '' ), ', ' ),
			] ) ),
		];
	}

	private static function file( ?object $files, \WC_Order $order ): ?array {
		$file = $files ? $files->app_invoice( $order ) : null;
		return $file && StoreAppTeam::duty() ? [ 'url' => '' ] + $file : $file;
	}

	private static function page( \WC_Order $order ): array {
		$files = self::files();
		return [
			'id'     => $order->get_id(),
			'number' => $order->get_order_number(),
			'name'   => StoreAppApi::buyer( $order ),
			'to'     => self::to( $order ),
			'on'     => (bool) $files,
			'offer'  => ! $files && StoreAppModules::offered( 'finance' ),
			'shown'  => $files && $files->app_shown(),
			'file'   => self::file( $files, $order ),
			'mail'   => is_email( $order->get_billing_email() ) && StoreAppModules::mail_works(),
			'reveal' => admin_url( 'admin-ajax.php', 'relative' ),
			'join'   => Invoices::offered(),
			'biller' => Invoices::of( $order, 'here' === self::file_state( $order ) ),
			'market' => Markets::bill_of( $order ),
		];
	}

	/** The page as it stands now. */
	public static function show( int $id ): array {
		return self::page( wc_get_order( $id ) );
	}

	public static function one( \WP_REST_Request $request ) {
		$order = StoreAppApi::load_order( (int) $request['id'] );
		return is_wp_error( $order ) ? $order : self::page( $order );
	}

	/** Every change: the order, the module, then the page as it now stands. */
	private static function change( \WP_REST_Request $request, callable $run ) {
		$order = StoreAppApi::load_order( (int) $request['id'] );
		$files = self::files();
		if ( is_wp_error( $order ) || ! $files ) {
			return is_wp_error( $order ) ? $order : StoreAppApi::fail( 'missing', 404 );
		}
		$done = $run( $files, $order );
		if ( is_wp_error( $done ) ) {
			return match ( $done->get_error_code() ) {
				'invoice_pdf_forbidden' => StoreAppApi::fail( 'forbidden', 403 ),
				'invoice_pdf_order_busy', 'invoice_pdf_cleanup_pending' => StoreAppApi::fail( 'changed', 409 ),
				'invoice_email_send_failed' => StoreAppApi::fail( 'bill_mail', 500 ),
				'invoice_pdf_upload_invalid', 'invoice_pdf_file_invalid', 'invoice_pdf_size_invalid', 'invoice_pdf_extension_invalid', 'invoice_pdf_type_invalid', 'invoice_pdf_mime_invalid', 'invoice_pdf_structure_invalid' => StoreAppApi::fail( 'bill_file' ),
				default => StoreAppApi::fail( 'failed', 500 ),
			};
		}
		return self::page( wc_get_order( $order->get_id() ) );
	}

	public static function put( \WP_REST_Request $request ) {
		$file = (array) ( $request->get_file_params()['bill'] ?? [] );
		$path = empty( $file['error'] ) && is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';
		return self::change( $request, static function ( $files, $order ) use ( $path, $file ) {
			$kept = $files->app_store( $order, $path, sanitize_file_name( (string) ( $file['name'] ?? '' ) ) );
			is_wp_error( $kept ) || Markets::billed( $order->get_id() );
			return $kept;
		} );
	}

	public static function send( \WP_REST_Request $request ) {
		return self::change( $request, static fn( $files, $order ) => $files->app_send( $order ) );
	}

	public static function remove( \WP_REST_Request $request ) {
		return self::change( $request, static fn( $files, $order ) => $files->app_remove( $order ) );
	}
}
