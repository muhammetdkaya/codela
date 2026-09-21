<?php
defined( 'ABSPATH' ) || exit;
/**
 * Module metadata.
 */
return array (
  'name' => 'Cargo Delay Monitor',
  'desc' => 'Monitors and alerts for delivery delays after shipping.',
  'icon' => 'clock',
  'type' => 'starter',
  'price_url' => NULL,
  'class' => 'Codela\Modules\DelayMonitor\Module',
  'page' => 'codela-delay-monitor',
  'category' => 'kargo',
  'parent' => 'shipping',
  'woocommerce' => true,
  'version' => '0.1.0',
);
