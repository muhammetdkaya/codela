<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Review Collector',
  'desc' => 'Automatically request product reviews after delivery.',
  'icon' => 'star',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\Modules\ReviewRequest\Module',
  'page' => 'codela-review-request',
  'category' => 'pazarlama',
  'woocommerce' => true,
  'version' => '0.1.0',
);
