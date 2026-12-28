<?php
/** Card payment in WooCommerce's block checkout; the classic one needs nothing more than the gateway. */

namespace Codela\Modules\CardPayment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Blocks extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {

	private string $firm;

	public function __construct( string $firm ) {
		$this->firm = $firm;
		$this->name = Cards::ID . $firm;
	}

	public function initialize() {}

	public function is_active() {
		return Cards::shown( $this->firm ) && Cards::sells( $this->firm );
	}

	public function get_payment_method_script_handles() {
		wp_register_script( 'codela-card-blocks', plugin_dir_url( __FILE__ ) . 'assets/card-blocks.js', [ 'wc-blocks-registry', 'wc-settings', 'wp-element' ], (string) filemtime( __DIR__ . '/assets/card-blocks.js' ), true );
		return [ 'codela-card-blocks' ];
	}

	public function get_payment_method_data() {
		return [ 'title' => Cards::title( $this->firm ), 'about' => Cards::about( $this->firm ), 'supports' => [ 'products' ] ];
	}
}
