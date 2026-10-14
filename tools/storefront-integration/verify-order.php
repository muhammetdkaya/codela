<?php
if (!str_starts_with(home_url(),'http://127.0.0.1:8888')) { throw new RuntimeException('CI only'); }
$order=wc_get_order(absint(getenv('SF_ORDER_ID')));
if (!$order || $order->get_payment_method()!=='cod' || !in_array($order->get_status(),['processing','on-hold'],true)) { throw new RuntimeException('Native COD order was not persisted'); }
$quantity=0;foreach($order->get_items() as $item) { $quantity+=$item->get_quantity(); }
if ($quantity!==2 || (float)$order->get_total()<=0) { throw new RuntimeException('Order items/totals do not match checkout'); }
file_put_contents(getenv('SF_REPORT_DIR').'/'.getenv('SF_ENGINE').'-order.json',wp_json_encode(['id'=>$order->get_id(),'status'=>$order->get_status(),'method'=>'cod','quantity'=>$quantity,'total'=>$order->get_total()]));
