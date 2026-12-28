<?php
/** "A part of your order is on its way": one parcel of an order that leaves in several. */

namespace Codela\Modules\CargoTracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Email_Part extends \WC_Email {

	private array $parcel = [];

	public function __construct() {
		$this->id             = 'customer_part_shipped';
		$this->customer_email = true;
		$this->title          = __( 'Order partly shipped', 'codela-commerce-toolkit' );
		$this->description    = __( 'Sent to the customer when a part of the order has left the store.', 'codela-commerce-toolkit' );
		$this->template_html  = 'emails/customer-part-shipped.php';
		$this->template_plain = 'emails/plain/customer-part-shipped.php';
		$this->template_base  = __DIR__ . '/templates/';
		$this->placeholders   = [ '{order_date}' => '', '{order_number}' => '' ];
		parent::__construct();
	}

	public function get_default_subject(): string {
		return __( 'A part of your {site_title} order #{order_number} is on its way', 'codela-commerce-toolkit' );
	}

	public function get_default_heading(): string {
		return __( 'A part of your order is on its way', 'codela-commerce-toolkit' );
	}

	public function get_default_additional_content(): string {
		return '';
	}

	public function tell( \WC_Order $order, array $parcel ): bool {
		$this->setup_locale();
		$this->object                         = $order;
		$this->parcel                         = $parcel;
		$this->recipient                      = $order->get_billing_email();
		$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
		$this->placeholders['{order_number}'] = $order->get_order_number();
		$sent                                 = $this->get_recipient() && $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$this->restore_locale();
		return (bool) $sent;
	}

	private function fill( string $template, bool $plain ): string {
		return wc_get_template_html( $template, [
			'order'              => $this->object,
			'parcel'             => $this->parcel + [ 'items' => [], 'firm' => '', 'tracking' => '', 'url' => '' ],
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
