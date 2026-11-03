<?php
if (home_url() !== 'http://127.0.0.1:8888' || !defined('CODELA_LAB_ISOLATED') || CODELA_LAB_ISOLATED !== true) { throw new RuntimeException('Wrong lab'); }
$order = wc_get_order(absint(getenv('SF_ORDER_ID')));
if (!$order || $order->get_payment_method() !== 'cod' || !in_array($order->get_status(), array('processing','on-hold','completed'), true)) { throw new RuntimeException('Native offline COD order not persisted'); }
$items = array_values($order->get_items());
if (count($items) !== 1 || (int)$items[0]->get_product_id() !== (int)getenv('SF_ORDER_PRODUCT') || (int)$items[0]->get_quantity() !== 2 || (float)$order->get_total() !== 34.0 || $order->get_billing_email() !== 'checkout@example.test') { throw new RuntimeException('Persisted order does not match the fake checkout'); }
file_put_contents(getenv('SF_REPORT_DIR') . '/persisted-order.json', wp_json_encode(array('id'=>$order->get_id(),'status'=>$order->get_status(),'payment'=>'cod','quantity'=>2,'total'=>$order->get_total(),'currency'=>$order->get_currency(),'external_transaction'=>false)));
echo "Native checkout persisted a local COD order with correct line item and totals.\n";
