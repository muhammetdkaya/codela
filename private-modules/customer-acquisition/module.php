<?php
defined( 'ABSPATH' ) || exit;
return [
    'name' => 'Müşteri Kazanımı',
    'desc' => 'Dot’un araştırdığı firmalardan onayladıklarınızı Brain’e aktarın.',
    'icon' => 'mail',
    'manage_label' => 'Firmalar',
    'type' => 'starter',
    'class' => 'Codela\\Modules\\CustomerAcquisition\\Module',
    'page' => 'codela-customer-acquisition',
    'category' => 'pazarlama',
    'woocommerce' => false,
    'version' => '0.1.0',
];
