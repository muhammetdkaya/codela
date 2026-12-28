<?php
/**
 * Module title/description strings for gettext (literal msgids only).
 *
 * Registry is built on plugins_loaded before init; __() is applied here when
 * display helpers run (after textdomain loads on init).
 *
 * @package Codela
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return translated module name and description for a slug, or empty if unknown.
 *
 * @param string $slug Module slug (directory name).
 * @return array{name: string, desc: string} Both keys always present; values may be ''.
 */
function codela_get_module_i18n( string $slug ) : array {
	$empty = [ 'name' => '', 'desc' => '' ];
	if ( ! did_action( 'init' ) ) {
		return $empty;
	}

	$slug = sanitize_key( $slug );

	switch ( $slug ) {
		case 'address':
			return [
				'name' => __( 'Regional Address Layer', 'codela-commerce-toolkit' ),
				'desc' => __( 'Adds province, district and neighborhood selectors to WooCommerce checkout and address forms.', 'codela-commerce-toolkit' ),
			];
		case 'bank-transfer':
			return [
				'name' => __( 'Payment Collection', 'codela-commerce-toolkit' ),
				'desc' => __( 'EFT/wire transfer notification form and automated payment reminders.', 'codela-commerce-toolkit' ),
			];
		case 'cart-recovery':
			return [
				'name' => __( 'Cart Recovery', 'codela-commerce-toolkit' ),
				'desc' => __( 'Capture abandoned carts and send automated recovery emails.', 'codela-commerce-toolkit' ),
			];
		case 'card-payment':
			return [
				'name' => __( 'Card Payment', 'codela-commerce-toolkit' ),
				'desc' => __( 'Take card payments through your own iyzico or PayTR account. The money goes straight to it.', 'codela-commerce-toolkit' ),
			];
		case 'cargo-label':
			return [
				'name' => __( 'Cargo Labels', 'codela-commerce-toolkit' ),
				'desc' => __( 'Compare cargo prices, make labels and follow parcels through your own Geliver account.', 'codela-commerce-toolkit' ),
			];
		case 'e-invoice':
			return [
				'name' => __( 'E-Invoice', 'codela-commerce-toolkit' ),
				'desc' => __( 'Make official invoices from orders through your own KolayBi, Paraşüt or Bizim Hesap account.', 'codela-commerce-toolkit' ),
			];
		case 'product-import':
			return [
				'name' => __( 'Product Import', 'codela-commerce-toolkit' ),
				'desc' => __( 'Bring your products from Shopier or an Excel file, with their photos and options.', 'codela-commerce-toolkit' ),
			];
		case 'marketplaces':
			return [
				'name' => __( 'Marketplaces', 'codela-commerce-toolkit' ),
				'desc' => __( 'Bring Trendyol and N11 orders into the store and keep stock the same everywhere.', 'codela-commerce-toolkit' ),
			];
		case 'measurement':
			return [
				'name' => __( 'Ads & Analytics', 'codela-commerce-toolkit' ),
				'desc' => __( 'Google Analytics, Meta, TikTok and a Google Merchant product list, only with the visitor\'s consent.', 'codela-commerce-toolkit' ),
			];
		case 'cargo-tracking':
			return [
				'name' => __( 'Cargo Tracking', 'codela-commerce-toolkit' ),
				'desc' => __( 'Carrier tracking numbers, shipment status updates and customer notifications.', 'codela-commerce-toolkit' ),
			];
		case 'checkout':
			return [
				'name' => __( 'Smart Checkout', 'codela-commerce-toolkit' ),
				'desc' => __( 'Multi-step checkout, address management and order extras.', 'codela-commerce-toolkit' ),
			];
		case 'checkout-pro':
			return [
				'name' => __( 'Advanced Checkout', 'codela-commerce-toolkit' ),
				'desc' => __( 'Modern multi-step checkout page, individual/corporate address book and invoice fields.', 'codela-commerce-toolkit' ),
			];
		case 'delay-monitor':
			return [
				'name' => __( 'Cargo Delay Monitor', 'codela-commerce-toolkit' ),
				'desc' => __( 'Monitors and alerts for delivery delays after shipping.', 'codela-commerce-toolkit' ),
			];
		case 'accounting-export':
		case 'edefter-export':
			return [
				'name' => __( 'Accounting Export', 'codela-commerce-toolkit' ),
				'desc' => __( 'Excel-compatible order CSV export for accounting workflows.', 'codela-commerce-toolkit' ),
			];
		case 'eft-notify':
			return [
				'name' => __( 'Bank Transfer Notification Form', 'codela-commerce-toolkit' ),
				'desc' => __( 'Simple notification form for customers to confirm payment and admin listing.', 'codela-commerce-toolkit' ),
			];
		case 'invoice-pdf':
		case 'efatura':
			return [
				'name' => __( 'Invoice PDF', 'codela-commerce-toolkit' ),
				'desc' => __( 'Store encrypted invoice PDFs and deliver them only after order authorization.', 'codela-commerce-toolkit' ),
			];
		case 'email':
			return [
				'name' => __( 'Email Notifications', 'codela-commerce-toolkit' ),
				'desc' => __( 'Send email notifications to administrators.', 'codela-commerce-toolkit' ),
			];
		case 'finance':
			return [
				'name' => __( 'Documents & Reports', 'codela-commerce-toolkit' ),
				'desc' => __( 'Private invoice PDFs, accounting CSV export and quote/PDF management.', 'codela-commerce-toolkit' ),
			];
		case 'fraud':
			return [
				'name' => __( 'Order Protection', 'codela-commerce-toolkit' ),
				'desc' => __( 'Flags suspicious orders using simple rule sets.', 'codela-commerce-toolkit' ),
			];
		case 'gift-wrap':
			return [
				'name' => __( 'Gift Wrap & Note', 'codela-commerce-toolkit' ),
				'desc' => __( 'Gift wrap option and gift note field at cart/checkout.', 'codela-commerce-toolkit' ),
			];
		case 'growth':
			return [
				'name' => __( 'Conversion Tools', 'codela-commerce-toolkit' ),
				'desc' => __( 'Conversion-boosting widgets like visitor counters, urgency badges and social proof.', 'codela-commerce-toolkit' ),
			];
		case 'urgency-badge':
			return [
				'name' => __( 'Urgency Badge', 'codela-commerce-toolkit' ),
				'desc' => __( 'Low-stock scarcity and campaign countdown badges on product pages.', 'codela-commerce-toolkit' ),
			];
		case 'delivery-eta':
			return [
				'name' => __( 'Delivery Estimate', 'codela-commerce-toolkit' ),
				'desc' => __( 'Show dispatch-day message and estimated delivery date on product pages.', 'codela-commerce-toolkit' ),
			];
		case 'whatsapp-button':
			return [
				'name' => __( 'WhatsApp Chat Button', 'codela-commerce-toolkit' ),
				'desc' => __( 'Lets customers ask about a product on WhatsApp with one tap; the message includes the product name and link.', 'codela-commerce-toolkit' ),
			];
		case 'free-shipping-bar':
			return [
				'name' => __( 'Shipping Progress', 'codela-commerce-toolkit' ),
				'desc' => __( 'Shows how much is left for free shipping on the product page, cart and checkout, with a progress bar.', 'codela-commerce-toolkit' ),
			];
		case 'trust-badges':
			return [
				'name' => __( 'Trust Badges', 'codela-commerce-toolkit' ),
				'desc' => __( 'Payment and trust badges (secure payment, cash on delivery, free returns) near the add-to-cart button.', 'codela-commerce-toolkit' ),
			];
		case 'helpdesk':
			return [
				'name' => __( 'Support Inbox', 'codela-commerce-toolkit' ),
				'desc' => __( 'Order-linked customer messaging and basic support inbox.', 'codela-commerce-toolkit' ),
			];
		case 'kvkk':
			return [
				'name' => __( 'Privacy & Consent', 'codela-commerce-toolkit' ),
				'desc' => __( 'Privacy, consent, contract evidence and communication permission management.', 'codela-commerce-toolkit' ),
			];
		case 'live-visitor':
			return [
				'name' => __( 'Live Visitor Counter', 'codela-commerce-toolkit' ),
				'desc' => __( 'Show real-time visitor count on product pages.', 'codela-commerce-toolkit' ),
			];
		case 'marketplace-sync':
			return [
				'name' => __( 'Stock & Price Sync', 'codela-commerce-toolkit' ),
				'desc' => __( 'CSV-based stock and price synchronization with external feeds.', 'codela-commerce-toolkit' ),
			];
		case 'notifications':
			return [
				'name' => __( 'Notification Center', 'codela-commerce-toolkit' ),
				'desc' => __( 'Manage WhatsApp, SMS and Email notifications to be sent to your customers and administrators.', 'codela-commerce-toolkit' ),
			];
		case 'order-notifications':
			return [
				'name' => __( 'Order Notifications', 'codela-commerce-toolkit' ),
				'desc' => __( 'Manage WooCommerce order SMS and WhatsApp notification templates.', 'codela-commerce-toolkit' ),
			];
		case 'payment-reminder':
			return [
				'name' => __( 'Payment Reminder', 'codela-commerce-toolkit' ),
				'desc' => __( 'Automatically remind customers with pending bank transfer orders.', 'codela-commerce-toolkit' ),
			];
		case 'quote-pdf':
			return [
				'name' => __( 'Quote & PDF', 'codela-commerce-toolkit' ),
				'desc' => __( 'Manage custom quote requests and printable PDF output.', 'codela-commerce-toolkit' ),
			];
		case 'review-request':
			return [
				'name' => __( 'Review Collector', 'codela-commerce-toolkit' ),
				'desc' => __( 'Automatically request product reviews after delivery.', 'codela-commerce-toolkit' ),
			];
		case 'shipping':
			return [
				'name' => __( 'Shipment Tracking', 'codela-commerce-toolkit' ),
				'desc' => __( 'Cargo tracking, shipment notifications and delivery delay monitoring.', 'codela-commerce-toolkit' ),
			];
		case 'sms':
			return [
				'name' => __( 'SMS Notifications', 'codela-commerce-toolkit' ),
				'desc' => __( 'Send order notifications via SMS.', 'codela-commerce-toolkit' ),
			];
		case 'stock-alert':
			return [
				'name' => __( 'Stock Alert', 'codela-commerce-toolkit' ),
				'desc' => __( 'Notify store administrators when products reach low-stock or out-of-stock conditions.', 'codela-commerce-toolkit' ),
			];
		case 'back-in-stock':
			return [
				'name' => __( 'Back in Stock', 'codela-commerce-toolkit' ),
				'desc' => __( 'Customers leave their email on a sold-out product and hear once when it is back.', 'codela-commerce-toolkit' ),
			];
		case 'visitor-count':
			return [
				'name' => __( 'Visitor Counter', 'codela-commerce-toolkit' ),
				'desc' => __( 'Counts how many people enter the store and how far they get, without cookies.', 'codela-commerce-toolkit' ),
			];
		case 'basket-rules':
			return [
				'name' => __( 'Basket Rules', 'codela-commerce-toolkit' ),
				'desc' => __( 'Offers like "buy 3 pay 2" that apply by themselves, without a code.', 'codela-commerce-toolkit' ),
			];
		case 'profit':
			return [
				'name' => __( 'Profit', 'codela-commerce-toolkit' ),
				'desc' => __( 'Takes the cost of the goods, cargo, card fees and ads off your sales and shows what is left.', 'codela-commerce-toolkit' ),
			];
		case 'store-pickup':
			return [
				'name' => __( 'Store Pickup', 'codela-commerce-toolkit' ),
				'desc' => __( 'Let customers collect their order from your store and tell them when it is ready.', 'codela-commerce-toolkit' ),
			];
		case 'store-appearance':
			return [
				'name' => __( 'Customer Portal', 'codela-commerce-toolkit' ),
				'desc' => __( 'Codela layout for My Account, order pages and the product gallery.', 'codela-commerce-toolkit' ),
			];
		case 'taksit':
			return [
				'name' => __( 'Payment Plans', 'codela-commerce-toolkit' ),
				'desc' => __( 'Display installment and payment-plan options on product, cart and checkout pages.', 'codela-commerce-toolkit' ),
			];
		case 'whatsapp':
			return [
				'name' => __( 'WhatsApp Alerts', 'codela-commerce-toolkit' ),
				'desc' => __( 'Send order notifications and alerts via WhatsApp Business API.', 'codela-commerce-toolkit' ),
			];
		case 'webhooks':
			return [
				'name' => '', // Product name: keep "Flowboard" untranslated (module.php fallback).
				'desc' => __( 'Manage Codela triggers, internal deliveries, and bridge-driven automation actions from a single flow workspace.', 'codela-commerce-toolkit' ),
			];
		default:
			return $empty;
	}
}

/**
 * Translated module name for admin (menu, labels), with registry fallback.
 */
function codela_get_translated_module_name( string $slug, string $fallback = '' ) : string {
	$i18n = codela_get_module_i18n( $slug );
	if ( $i18n['name'] !== '' ) {
		return $i18n['name'];
	}
	return $fallback !== '' ? $fallback : ucwords( str_replace( '-', ' ', sanitize_key( $slug ) ) );
}
