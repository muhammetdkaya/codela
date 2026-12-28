<?php
/**
 * Bizim Hesap: the invoice is written into the shop's own Bizim Hesap; it is made official there (2.1 P1-43).
 * Written after apidocs.bizimhesap.com, 28 December 2026. There is one question, and no way to look something up:
 * when its answer is lost, only the owner can see whether the invoice arrived.
 */

namespace Codela\Includes\Billers;

use Codela\Includes\StoreAppApi;
use Codela\Includes\StoreAppBiller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Bizimhesap {

	public const NAME = 'Bizim Hesap';
	private const URL  = 'https://bizimhesap.com/api/b2b/addinvoice';

	public static function step( callable $job, array $bill, callable $keep ) {
		// An answer that never came is never asked for again: that would be a second invoice.
		if ( ! empty( $bill['tried'] ) ) {
			$keep( [ 'state' => 'unsure' ] );
			return true;
		}
		$job = $job();
		if ( is_wp_error( $job ) ) {
			return $job;
		}
		$number = $job['number']();
		if ( is_wp_error( $number ) ) {
			return $number;
		}
		$to    = $job['to'];
		$now   = StoreAppBiller::on_day( null, 'Y-m-d\TH:i:s.vP' );
		$text  = static fn( float $value ): string => number_format( $value, 2, '.', '' );
		$lines = [];
		$net   = 0;
		foreach ( $job['lines'] as $line ) {
			$bare    = (int) round( $line['gross'] / ( 1 + $line['rate'] / 100 ) );
			$net    += $bare;
			$lines[] = [
				'productId'   => $line['key'],
				'productName' => $line['name'],
				'taxRate'     => $text( $line['rate'] ),
				'quantity'    => $line['qty'],
				'unitPrice'   => StoreAppBiller::price( $line ),
				'grossPrice'  => $text( $bare / 100 ),
				'discount'    => '0.00',
				'net'         => $text( $bare / 100 ),
				'tax'         => $text( ( $line['gross'] - $bare ) / 100 ),
				'total'       => $text( $line['gross'] / 100 ),
			];
		}
		$body = [
			'firmId'      => (string) ( StoreAppBiller::secret()['key'] ?? '' ),
			'invoiceType' => 3,
			'note'        => $job['note'],
			'dates'       => [ 'invoiceDate' => $now, 'dueDate' => $now ],
			'customer'    => array_filter( [
				'customerId' => $bill['buyer'],
				'title'      => $to['company'] ?: trim( $to['first'] . ' ' . $to['last'] . ( $to['alias'] ? ' - ' . $to['alias'] : '' ) ),
				'taxOffice'  => $to['office'],
				'taxNo'      => $number,
				'email'      => $to['email'],
				'phone'      => $to['phone'],
				'address'    => $to['address'] . ' ' . $to['district'] . ' / ' . $to['city'],
			] ),
			'details'     => $lines,
			'amounts'     => [ 'currency' => 'TL', 'gross' => $text( $net / 100 ), 'discount' => '0.00', 'net' => $text( $net / 100 ), 'tax' => $text( ( $job['due'] - $net ) / 100 ), 'total' => $text( $job['due'] / 100 ) ],
		];
		$keep( [ 'tried' => time() ] );
		$answer = StoreAppBiller::ask( 'POST', self::URL, [ 'Content-Type' => 'application/json' ], (string) wp_json_encode( $body ) );
		if ( is_wp_error( $answer ) ) {
			$keep( [ 'state' => 'unsure' ] );
			return true;
		}
		$error = trim( (string) ( $answer['data']['error'] ?? '' ) );
		if ( $answer['status'] >= 300 || '' !== $error || empty( $answer['data']['guid'] ) ) {
			$keep( [ 'tried' => 0 ] );
			return StoreAppBiller::refuse( $error );
		}
		$url  = (string) ( $answer['data']['url'] ?? '' );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$keep( [ 'state' => 'sent', 'tried' => 0, 'draft' => mb_substr( sanitize_text_field( (string) $answer['data']['guid'] ), 0, 80 ), 'total' => $job['due'] / 100, 'url' => str_starts_with( $url, 'https://' ) && ( 'bizimhesap.com' === $host || str_ends_with( $host, '.bizimhesap.com' ) ) ? esc_url_raw( $url, [ 'https' ] ) : '' ] );
		return true;
	}

	public static function pdf( array $bill ): string {
		return '';
	}
}
