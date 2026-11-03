<?php
if (home_url() !== 'http://127.0.0.1:8888' || !defined('CODELA_LAB_ISOLATED') || CODELA_LAB_ISOLATED !== true) { throw new RuntimeException('Wrong lab'); }
// Separate synthetic virtual product avoids testing a real shipping provider.
update_option('woocommerce_default_country', 'US:CA');
update_option('woocommerce_currency', 'USD');
update_option('woocommerce_calc_taxes', 'no');
update_option('woocommerce_allowed_countries', 'all');
update_option('woocommerce_enable_guest_checkout', 'yes');
update_option('woocommerce_cod_settings', array('enabled'=>'yes','title'=>'Offline lab COD','enable_for_virtual'=>'yes'));
$p = new WC_Product_Simple();
$p->set_name('Disposable lab COD product'); $p->set_status('publish');
$p->set_virtual(true); $p->set_regular_price('17'); $id = $p->save();
file_put_contents(getenv('SF_REPORT_DIR') . '/order-seed.json', wp_json_encode(array('pid'=>$id,'checkout'=>wc_get_checkout_url())));
