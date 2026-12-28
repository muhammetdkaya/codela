<?php
/**
 * Photos in a support talk. A picture of a screen may show somebody's order, so a photo is drawn
 * again (place and phone details fall away), sealed before it is written, and only ever given to
 * the two sides of its talk.
 */

namespace Codela\Modules\Merkez;

use Codela\Includes\StoreAppApi;

defined( 'ABSPATH' ) || exit;

final class Photos {

	private const DIR  = 'codela-merkez-photos';
	private const SIDE = 1600;
	/** Pixels: a small file may unfold to more than the server's memory. */
	private const MOST = 50_000_000;
	public const EACH  = 40;

	private static function path( string $name ): string {
		return trailingslashit( wp_upload_dir( null, false )['basedir'] ) . self::DIR . '/' . $name;
	}

	private static function named( string $name ): bool {
		return (bool) preg_match( '/^[a-f0-9]{40}$/', $name );
	}

	/** @return string|\WP_Error The photo's name, kept in its message. */
	public static function keep( string $from ) {
		if ( ! is_file( $from ) || (int) filesize( $from ) > 10 * MB_IN_BYTES ) {
			return StoreAppApi::fail( 'photo' );
		}
		$size = wp_getimagesize( $from );
		if ( ! $size || ! in_array( $size[2], [ IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP ], true ) || $size[0] * $size[1] > self::MOST || ! function_exists( 'imagecreatefromstring' ) ) {
			return StoreAppApi::fail( 'photo' );
		}
		wp_raise_memory_limit( 'image' );
		$drawn = self::draw( $from, $size[0], $size[1] );
		$safe  = '' === $drawn ? '' : codela_encrypt_secret( $drawn );
		$name  = bin2hex( random_bytes( 20 ) );
		$dir   = dirname( self::path( $name ) );
		if ( '' === $safe || ! wp_mkdir_p( $dir ) ) {
			return StoreAppApi::fail( 'photo' );
		}
		// The words are sealed anyway; this keeps the folder quiet where Apache serves it.
		if ( ! is_file( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return file_put_contents( self::path( $name ), $safe, LOCK_EX ) ? $name : StoreAppApi::fail( 'photo', 500 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	private static function draw( string $from, int $wide, int $high ): string {
		$image = @imagecreatefromstring( (string) file_get_contents( $from ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A broken picture is an answer here, not an error.
		if ( ! $image ) {
			return '';
		}
		$scale = min( 1, self::SIDE / max( $wide, $high ) );
		$to    = [ max( 1, (int) round( $wide * $scale ) ), max( 1, (int) round( $high * $scale ) ) ];
		$paper = imagecreatetruecolor( ...$to );
		imagefill( $paper, 0, 0, imagecolorallocate( $paper, 255, 255, 255 ) );
		imagecopyresampled( $paper, $image, 0, 0, 0, 0, $to[0], $to[1], $wide, $high );
		ob_start();
		imagejpeg( $paper, null, 84 );
		return (string) ob_get_clean();
	}

	public static function read( string $name ): string {
		$path = self::named( $name ) ? self::path( $name ) : '';
		return $path && is_file( $path ) ? codela_decrypt_secret( (string) file_get_contents( $path ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	public static function drop( array $names ): void {
		foreach ( array_filter( $names, [ self::class, 'named' ] ) as $name ) {
			wp_delete_file( self::path( $name ) );
		}
	}

	/** /merkez/foto/<talk>/<name>/ for someone who may read that talk. */
	public static function send( string $path ): bool {
		if ( ! preg_match( '#^foto/(\d+)/([a-f0-9]{40})$#', trim( $path, '/' ), $part ) ) {
			return false;
		}
		$talk  = Talks::get( (int) $part[1] );
		$photo = $talk && in_array( $part[2], Talks::photos( $talk->ID ), true ) ? self::read( $part[2] ) : '';
		if ( '' === $photo ) {
			status_header( 404 );
			return true;
		}
		header( 'Content-Type: image/jpeg' );
		header( 'Content-Length: ' . strlen( $photo ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'" );
		header( 'Cache-Control: private, max-age=3600', true );
		echo $photo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A picture drawn by this class.
		return true;
	}
}
