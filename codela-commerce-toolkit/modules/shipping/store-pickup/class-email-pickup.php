<?php
/** "Your order is ready": where and when the customer can collect it. Its words can be changed in WooCommerce › Settings › Emails. */

namespace Codela\Modules\StorePickup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Email_Pickup extends \WC_Email {

	public function __construct() {
		$this->id             = 'customer_pickup_order';
		$this->customer_email = true;
		$this->title          = __( 'Order ready for pickup', 'codela-commerce-toolkit' );
		$this->description    = __( 'Sent to the customer when the order can be collected from the store.', 'codela-commerce-toolkit' );
		$this->template_html  = 'emails/customer-pickup-order.php';
		$this->template_plain = 'emails/plain/customer-pickup-order.php';
		$this->template_base  = __DIR__ . '/templates/';
		$this->placeholders   = [ '{order_date}' => '', '{order_number}' => '' ];
		add_action( 'woocommerce_order_status_' . Pickup::STATUS . '_notification', [ $this, 'trigger' ], 10, 2 );
		parent::__construct();
	}

	public function get_default_subject(): string {
		return __( 'Your {site_title} order #{order_number} is ready', 'codela-commerce-toolkit' );
	}

	public function get_default_heading(): string {
		return __( 'Your order is ready', 'codela-commerce-toolkit' );
	}

	public function get_default_additional_content(): string {
		return '';
	}

	public function trigger( $order_id, $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$this->setup_locale();
		$this->object                         = $order;
		$this->recipient                      = $order->get_billing_email();
		$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
		$this->placeholders['{order_number}'] = $order->get_order_number();
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
	}

	private function fill( string $template, bool $plain ): string {
		return wc_get_template_html( $template, [
			'order'              => $this->object,
			'where'              => Pickup::where( $this->object ),
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => false,
			'plain_text'         => $plain,
			'email'              => $this,
		], '', $this->template_base );
	}

	public function get_content_html(): string {
		return $this->fill( $this->template_html, false );
	}

	public function get_content_plain(): string {
		return $this->fill( $this->template_plain, true );
	}
}
