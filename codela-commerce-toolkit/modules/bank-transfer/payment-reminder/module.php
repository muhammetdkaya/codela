<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Payment Reminder',
  'desc' => 'Automatically remind customers with pending bank transfer orders.',
  'icon' => 'bell-ring',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\Modules\PaymentReminder\Module',
  'page' => 'codela-payment-reminder',
  'category' => 'bildirim',
  'parent' => 'bank-transfer',
  'woocommerce' => true,
  'version' => '0.3.0',
);
