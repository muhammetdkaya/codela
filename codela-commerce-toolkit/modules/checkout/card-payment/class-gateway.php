<?php
/** Card payment through one firm, as WooCommerce knows it. What happens is in class-cards.php. */

namespace Codela\Modules\CardPayment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Gateway extends \WC_Payment_Gateway {

	private string $firm;

	public function __construct( string $firm ) {
		$this->firm               = $firm;
		$this->id                 = Cards::ID . $firm;
		$this->method_title       = Cards::name( $firm );
		$this->method_description = __( 'Take card payments through your own iyzico or PayTR account. The money goes straight to it.', 'codela-commerce-toolkit' );
		$this->title              = Cards::title( $firm );
		$this->description        = Cards::about( $firm );
		$this->supports           = [ 'products', 'refunds' ];
		$this->enabled            = Cards::shown( $firm ) ? 'yes' : 'no';
	}

	public function is_available() {
		return parent::is_available() && Cards::sells( $this->firm );
	}

	/** The switch in WooCommerce's list of payment methods is the panel's own. */
	public function update_option( $key, $value = '' ) {
		if ( 'enabled' === $key ) {
			Cards::show( $this->firm, 'yes' === $value );
			$this->enabled = $value;
		}
		return true;
	}

	public function get_option( $key, $empty_value = null ) {
		return [ 'enabled' => $this->enabled, 'title' => $this->title, 'description' => $this->description ][ $key ] ?? $empty_value;
	}

	public function needs_setup() {
		return false;
	}

	public function admin_options() {
		printf( '<h2>%1$s</h2><p><a class="button" href="%2$s">%3$s</a></p>', esc_html( $this->method_title ), esc_url( \Codela\Includes\StoreAppConnections::settings( 'card-payment' ) ), esc_html__( 'Settings', 'codela-commerce-toolkit' ) );
	}

	public function process_payment( $order_id ) {
		$url = Cards::begin( wc_get_order( $order_id ), $this->firm );
		if ( is_wp_error( $url ) ) {
			wc_add_notice( Cards::sorry(), 'error' );
			return [ 'result' => 'failure' ];
		}
		return [ 'result' => 'success', 'redirect' => $url ];
	}

	/** Only money this very account has taken can be sent back by it; anything else the owner sends. */
	public function can_refund_order( $order ) {
		return $order && Cards::returns( $order, $this->firm );
	}

	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		return Cards::give_back( wc_get_order( $order_id ), $this->firm, $amount );
	}
}
