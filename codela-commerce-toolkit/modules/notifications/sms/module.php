<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name'        => 'SMS Notifications',
  'desc'        => 'Send order notifications via SMS.',
  'icon'        => 'message-circle',
  'type' => 'starter',
  'price_url'   => NULL,
  'class'       => 'Codela\Modules\Sms\Module',
  'page'        => 'codela-sms',
  'category'    => 'bildirim',
  'parent'      => 'notifications', // <-- Gruba bağlar
  'woocommerce' => true,
  'version'     => '1.0.0',
);
