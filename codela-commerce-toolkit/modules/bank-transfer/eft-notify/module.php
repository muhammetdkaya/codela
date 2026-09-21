<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Bank Transfer Notification Form',
  'desc' => 'Simple notification form for customers to confirm payment and admin listing.',
  'icon' => 'upload',
  'type' => 'starter',
  'category' => 'bildirim',
  'parent' => 'bank-transfer',
  'price_url' => NULL,
  'class' => 'Codela\Modules\EftNotify\Module',
  'page' => 'codela-eft-notify',
  'woocommerce' => true,
  'version' => '0.1.0',
);
