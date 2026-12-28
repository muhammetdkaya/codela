<?php
/** "It is back": one message to one address, about one product. Its words can be changed in WooCommerce › Settings › Emails. */

namespace Codela\Modules\BackInStock;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Email_Back extends \WC_Email {

	public function __construct() {
		$this->id             = 'customer_back_in_stock';
		$this->customer_email = true;
		$this->title          = __( 'Back in stock', 'codela-commerce-toolkit' );
		$this->description    = __( 'Sent once to those who asked to hear when a sold-out product is back.', 'codela-commerce-toolkit' );
		$this->template_html  = 'emails/customer-back-in-stock.php';
		$this->template_plain = 'emails/plain/customer-back-in-stock.php';
		$this->template_base  = __DIR__ . '/templates/';
		$this->placeholders   = [ '{product_name}' => '' ];
		parent::__construct();
	}

	public function get_default_subject(): string {
		return __( '{product_name} is back', 'codela-commerce-toolkit' );
	}

	public function get_default_heading(): string {
		return __( 'It is back in stock', 'codela-commerce-toolkit' );
	}

	public function get_default_additional_content(): string {
		return '';
	}

	public function tell( \WC_Product $product, string $email ): bool {
		$this->setup_locale();
		$this->object                         = $product;
		$this->recipient                      = $email;
		$this->placeholders['{product_name}'] = html_entity_decode( $product->get_name(), ENT_QUOTES | ENT_HTML5 );
		$sent                                 = $this->send( $email, $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$this->restore_locale();
		return (bool) $sent;
	}

	private function fill( string $template, bool $plain ): string {
		return wc_get_template_html( $template, [
			'product'            => $this->object,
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
