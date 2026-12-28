<?php
defined( 'ABSPATH' ) || exit;
/**
 * Finance & Documents — Virtual group module.
 * No PHP class; children (invoice-pdf, e-invoice, accounting-export, profit, quote-pdf) handle all logic.
 */
return [
    'name'        => 'Documents & Reports',
    'desc'        => 'Private invoice PDFs, accounting CSV export and quote/PDF management.',
    'icon'        => 'receipt',
    'type'        => 'starter',
    'category'    => 'muhasebe',
    'group'       => true,
    'children'    => [ 'invoice-pdf', 'e-invoice', 'accounting-export', 'profit', 'quote-pdf' ],
    'woocommerce' => true,
    'version'     => '1.0.0',
    'page'        => 'codela-finance',
    'slug'        => 'finance',
];
