<?php
defined( 'ABSPATH' ) || exit;
/**
 * Bank Transfer Flow — Virtual group module.
 * Children: eft-notify, payment-reminder
 */
return [
    'name'        => 'Payment Collection',
    'desc'        => 'EFT/wire transfer notification form and automated payment reminders.',
    'icon'        => 'inbox',
    'type'        => 'starter',
    'category'    => 'muhasebe',
    'group'       => true,
    'children'    => [ 'eft-notify', 'payment-reminder' ],
    'woocommerce' => true,
    'version'     => '1.0.0',
    'page'        => 'codela-bank-transfer',
    'slug'        => 'bank-transfer',
];
