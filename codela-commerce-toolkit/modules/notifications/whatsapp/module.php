<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'WhatsApp Alerts',
  'desc' => 'Send order notifications and alerts via WhatsApp Business API.',
  // Settings sidebar icon (modern mask set) – square/box style
  'icon' => 'whatsapp',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\Modules\Whatsapp\Module',
  'page' => 'codela-whatsapp',
  'category' => 'bildirim',
  'parent'      => 'notifications', // <-- Gruba bağlar
  'woocommerce' => true,
  'version' => '1.0.0',
);
