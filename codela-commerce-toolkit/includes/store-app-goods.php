<?php
/**
 * What a product is (goods, a service or a file) and how Google shows it, for the store app (P1-64).
 *
 * The kinds are WooCommerce's own: a service is virtual, a file is virtual and downloadable. So the
 * checkout asks no address for them, no parcel waits, and the buyer gets the link of the file from
 * WooCommerce when the order is paid. The files lie in WooCommerce's closed folder.
 */

namespace Codela\Includes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreAppGoods {

	private const FOLDER = '/woocommerce_uploads/codela';
	private const MOST   = 10;
	private const TYPES  = [
		'pdf' => 'application/pdf', 'zip' => 'application/zip', 'epub' => 'application/epub+zip', 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mpeg', 'wav' => 'audio/wav', 'mp4|m4v' => 'video/mp4',
		'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
	];

	/** Runs with the shop, whether or not the panel is on. */
	public static function boot(): void {
		add_filter( 'woocommerce_default_address_fields', [ self::class, 'short_address' ], 10000 );
		add_filter( 'woocommerce_checkout_fields', [ self::class, 'short_checkout' ], 10000 );
		add_filter( 'woocommerce_available_payment_gateways', [ self::class, 'no_door' ], 10000 );
		add_filter( 'woocommerce_file_download_filename', [ self::class, 'plain_name' ], 10, 2 );
	}

	/** The buyer gets "Kalip.pdf", without the letters that keep the address from being guessed. */
	public static function plain_name( $name, $product_id ) {
		$product = wc_get_product( $product_id );
		foreach ( $product ? $product->get_downloads() : [] as $file ) {
			if ( str_contains( $file->get_file(), self::FOLDER . '/' ) && wp_basename( $file->get_file() ) === $name ) {
				return preg_replace( '/-[a-z0-9]{12}(\.[a-z0-9]+)$/i', '$1', $name );
			}
		}
		return $name;
	}

	/** True while everything in the basket is a service or a file: nothing travels. */
	private static function nothing_travels(): bool {
		if ( ! is_checkout() || is_wc_endpoint_url() || ! WC()->cart || WC()->cart->is_empty() ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $line ) {
			if ( ! isset( $line['data'] ) || ! $line['data'] instanceof \WC_Product || $line['data']->needs_shipping() ) {
				return false;
			}
		}
		return true;
	}

	/** Nobody comes to the door, so nobody can be paid there. */
	public static function no_door( $gateways ) {
		if ( is_array( $gateways ) && isset( $gateways['cod'] ) && self::nothing_travels() ) {
			unset( $gateways['cod'] );
		}
		return $gateways;
	}

	/** The town is enough for the bill of a person; a company may still write its street. */
	public static function short_address( $fields ) {
		if ( ! is_array( $fields ) || ! self::nothing_travels() ) {
			return $fields;
		}
		unset( $fields['address_2'], $fields['postcode'] );
		if ( isset( $fields['address_1'] ) ) {
			$fields['address_1'] = [ 'label' => __( 'Address for the invoice', 'codela-commerce-toolkit' ), 'placeholder' => __( 'You can leave it empty', 'codela-commerce-toolkit' ), 'required' => false ] + $fields['address_1'];
		}
		return $fields;
	}

	public static function short_checkout( $fields ) {
		if ( is_array( $fields ) && isset( $fields['billing'] ) && self::nothing_travels() ) {
			unset( $fields['billing']['billing_neighborhood'], $fields['billing']['billing_address_2'], $fields['billing']['billing_postcode'] );
			if ( isset( $fields['billing']['billing_address_1'] ) ) {
				$fields['billing']['billing_address_1'] = self::short_address( [ 'address_1' => $fields['billing']['billing_address_1'] ] )['address_1'];
			}
		}
		return $fields;
	}

	public static function register(): void {
		$id = [ 'id' => [ 'type' => 'integer', 'required' => true ] ];
		StoreAppApi::route( 'products/(?P<id>\d+)/kind', 'POST', 'kind', 'edit_products', $id + [ 'kind' => [ 'type' => 'string', 'enum' => [ 'goods', 'service', 'file' ], 'required' => true ] ], self::class );
		StoreAppApi::route( 'products/(?P<id>\d+)/file', 'POST', 'add_file', 'upload_files', $id, self::class );
		StoreAppApi::route( 'products/(?P<id>\d+)/file/drop', 'POST', 'drop_file', 'edit_products', $id + [ 'file' => [ 'type' => 'string', 'required' => true, 'maxLength' => 64 ] ], self::class );
		StoreAppApi::route( 'products/(?P<id>\d+)/google', 'POST', 'google', 'edit_products', $id + [
			'title'       => [ 'type' => 'string', 'required' => true, 'maxLength' => 120 ],
			'description' => [ 'type' => 'string', 'required' => true, 'maxLength' => 320 ],
			'address'     => [ 'type' => 'string', 'required' => true, 'maxLength' => 120 ],
		], self::class );
	}

	/** What the product's page shows of these. */
	public static function of( \WC_Product $product ): array {
		$files = [];
		foreach ( $product->get_downloads() as $file ) {
			$files[] = [ 'id' => $file->get_id(), 'name' => StoreAppApi::text( $file->get_name() ) ];
		}
		return [ 'kind' => self::kind_of( $product ), 'files' => $files, 'google' => self::seen( $product ) ];
	}

	private static function kind_of( \WC_Product $product ): string {
		return $product->is_downloadable() ? 'file' : ( $product->is_virtual() ? 'service' : 'goods' );
	}

	/** @return \WC_Product|\WP_Error */
	private static function load( \WP_REST_Request $request ) {
		$product = StoreAppApi::load_product( (int) $request['id'] );
		if ( is_wp_error( $product ) ) {
			return $product;
		}
		return $product->is_type( [ 'simple', 'variable' ] ) ? $product : StoreAppApi::fail( 'type', 409 );
	}

	private static function done( \WC_Product $product ): array {
		return StoreAppApi::product_detail( wc_get_product( $product->get_id() ) );
	}

	/* ------------------------------------------------------------ Goods, a service, a file */

	public static function kind( \WP_REST_Request $request ) {
		$product = self::load( $request );
		if ( is_wp_error( $product ) ) {
			return $product;
		}
		$kind = (string) $request['kind'];
		if ( 'file' === $kind ) {
			if ( $product->is_type( 'variable' ) ) {
				return StoreAppApi::fail( 'fileoptions', 409 );
			}
			// Nobody pays for a file that is not there.
			if ( ! $product->get_downloads() ) {
				return StoreAppApi::fail( 'nofile', 409 );
			}
		}
		self::turn( $product, $kind );
		return self::done( $product );
	}

	private static function turn( \WC_Product $product, string $kind ): void {
		$product->set_virtual( 'goods' !== $kind );
		$product->set_downloadable( 'file' === $kind );
		$product->save();
		foreach ( $product->is_type( 'variable' ) ? $product->get_children() : [] as $child ) {
			$option = wc_get_product( $child );
			if ( $option instanceof \WC_Product_Variation ) {
				$option->set_virtual( 'goods' !== $kind );
				$option->set_downloadable( false );
				$option->save();
			}
		}
	}

	public static function add_file( \WP_REST_Request $request ) {
		$product = self::load( $request );
		if ( is_wp_error( $product ) ) {
			return $product;
		}
		$sent = $request->get_file_params()['file'] ?? null;
		if ( ! is_array( $sent ) || ! empty( $sent['error'] ) || ! is_uploaded_file( $sent['tmp_name'] ?? '' ) ) {
			return StoreAppApi::fail( is_array( $sent ) && in_array( $sent['error'] ?? 0, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ? 'filesize' : 'file' );
		}
		return self::keep( $product, $sent );
	}

	/** @param array{name:string,tmp_name:string} $sent */
	public static function keep( \WC_Product $product, array $sent ) {
		if ( $product->is_type( 'variable' ) ) {
			return StoreAppApi::fail( 'fileoptions', 409 );
		}
		$files = $product->get_downloads();
		if ( count( $files ) >= self::MOST ) {
			return StoreAppApi::fail( 'filemost', 409 );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$name = trim( sanitize_text_field( (string) $sent['name'] ) );
		$safe = sanitize_file_name( remove_accents( $name ) );
		$end  = strrpos( $safe, '.' );
		// The folder is closed; the name cannot be guessed either, where a server overlooks that.
		$safe = false === $end ? $safe : substr( $safe, 0, min( $end, 60 ) ) . '-' . strtolower( wp_generate_password( 12, false ) ) . substr( $safe, $end );
		$into = static fn( array $dir ): array => [ 'path' => $dir['basedir'] . self::FOLDER, 'url' => $dir['baseurl'] . self::FOLDER, 'subdir' => self::FOLDER ] + $dir;
		add_filter( 'upload_dir', $into );
		$item = [ 'name' => $safe, 'tmp_name' => $sent['tmp_name'] ];
		$kept = wp_handle_sideload( $item, [ 'test_form' => false, 'mimes' => self::TYPES ] );
		remove_filter( 'upload_dir', $into );
		if ( ! empty( $kept['error'] ) ) {
			return StoreAppApi::fail( 'file' );
		}
		self::trust( $kept['url'] );
		$file = new \WC_Product_Download();
		$file->set_id( wp_generate_uuid4() );
		$file->set_name( mb_substr( (string) preg_replace( '/\.[a-z0-9]{2,5}$/i', '', $name ), 0, 120 ) );
		$file->set_file( $kept['url'] );
		try {
			$product->set_downloads( $files + [ $file->get_id() => $file ] );
		} catch ( \WC_Data_Exception $error ) {
			wp_delete_file( $kept['file'] );
			return StoreAppApi::fail( 'file' );
		}
		self::turn( $product, 'file' );
		return self::done( $product );
	}

	/** WooCommerce serves files only from folders a site administrator has allowed; this one is its own closed folder. */
	private static function trust( string $url ): void {
		$class = 'Automattic\WooCommerce\Internal\ProductDownloads\ApprovedDirectories\Register';
		try {
			$list = class_exists( $class ) ? wc_get_container()->get( $class ) : null;
			if ( $list && ! $list->is_valid_path( $url ) ) {
				$list->add_approved_directory( trailingslashit( dirname( $url ) ), true );
			}
		} catch ( \Throwable $error ) {
			unset( $error ); // set_downloads() says so if the folder is still not allowed.
		}
	}

	/** It leaves the product, not the disk: whoever bought it before can still take it. */
	public static function drop_file( \WP_REST_Request $request ) {
		$product = self::load( $request );
		if ( is_wp_error( $product ) ) {
			return $product;
		}
		$files = $product->get_downloads();
		if ( ! isset( $files[ $request['file'] ] ) ) {
			return StoreAppApi::fail( 'changed', 409 );
		}
		unset( $files[ $request['file'] ] );
		if ( ! $files && $product->is_downloadable() && 'publish' === $product->get_status() ) {
			return StoreAppApi::fail( 'lastfile', 409 );
		}
		$product->set_downloads( $files );
		$product->save();
		return self::done( $product );
	}

	/* ------------------------------------------------------------ Google */

	/** Null where another SEO plugin answers for it. */
	private static function seen( \WC_Product $product ): ?array {
		if ( \Codela\SEO\conflict() ) {
			return null;
		}
		$id   = $product->get_id();
		$slug = (string) $product->get_slug( 'edit' );
		return [
			'title'       => StoreAppApi::text( (string) get_post_meta( $id, '_codela_seo_title', true ) ),
			'description' => StoreAppApi::text( (string) get_post_meta( $id, '_codela_seo_description', true ) ),
			'address'     => urldecode( '' === $slug ? sanitize_title( $product->get_name() ) : $slug ),
			// What stands there while nothing is written.
			'auto'        => [ StoreAppApi::text( $product->get_name() . ' – ' . get_bloginfo( 'name' ) ), StoreAppApi::text( \Codela\SEO\description( $id ) ) ],
			'site'        => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
		];
	}

	public static function google( \WP_REST_Request $request ) {
		$product = self::load( $request );
		if ( is_wp_error( $product ) || \Codela\SEO\conflict() ) {
			return is_wp_error( $product ) ? $product : StoreAppApi::fail( 'missing', 404 );
		}
		foreach ( [ 'title', 'description' ] as $key ) {
			$text = trim( sanitize_text_field( $request[ $key ] ) );
			'' === $text ? delete_post_meta( $product->get_id(), '_codela_seo_' . $key ) : update_post_meta( $product->get_id(), '_codela_seo_' . $key, wp_slash( $text ) );
		}
		$address = sanitize_title( trim( (string) $request['address'] ) );
		if ( '' !== $address && $address !== $product->get_slug( 'edit' ) ) {
			// WordPress leads the old address of a published product to the new one.
			$product->set_slug( $address );
			$product->save();
		}
		return self::done( $product );
	}
}
