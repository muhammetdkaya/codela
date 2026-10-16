<?php
// Only after the existing acceptance suite, on its disposable loopback site.
if ( ! str_starts_with( home_url(), 'http://127.0.0.1:8888' ) ) { throw new RuntimeException('Refuse non-CI site'); }
update_option('codela_active_modules',['store-appearance','growth','live-visitor','urgency-badge','delivery-eta','free-shipping-bar','trust-badges','whatsapp-button']);
update_option('codela_live_visitor_settings',['min_display'=>1,'disable_mobile'=>0,'counter_text'=>'{n} kişi inceliyor']);
update_option('codela_urgency_badge_settings',['stock_enable'=>1,'stock_threshold'=>5,'stock_msg'=>'Son {qty} ürün','timer_enable'=>0]);
update_option('codela_whatsapp_button_settings',['phone'=>'905000000000','label'=>'Ürün hakkında sor','show_product'=>1,'show_floating'=>1]);
update_option('codela_free_shipping_bar_settings',['show_product'=>1,'show_cart'=>1,'show_checkout'=>1,'msg_progress'=>'Ücretsiz kargoya {remaining} kaldı','msg_done'=>'Ücretsiz kargo']);
$zone=new WC_Shipping_Zone(0); $method=$zone->add_shipping_method('free_shipping');
update_option('woocommerce_free_shipping_'.$method.'_settings',['enabled'=>'yes','requires'=>'min_amount','min_amount'=>'100']);
WC_Cache_Helper::get_transient_version('shipping',true);
$seed=json_decode(file_get_contents(getenv('SF_REPORT_DIR').'/seed.json'),true);
$p=new WC_Product_Simple();$p->set_name('Uzun Ürün Başlığı — Rahat Kesim Pamuklu V Yaka Tişört');$p->set_status('publish');$p->set_regular_price('20');$p->set_manage_stock(true);$p->set_stock_quantity(3);$p->set_virtual(false);$p->set_reviews_allowed(true);$p->set_short_description('Ürün hakkında kısa açıklama.');$p->set_description('Gerçek WooCommerce açıklama callback içeriği.');$p->set_image_id($seed['media']['fresh']);$p->set_gallery_image_ids([$seed['media']['legacy']]);$p->save();
file_put_contents(getenv('SF_REPORT_DIR').'/product-modules-seed.json',wp_json_encode(['id'=>$p->get_id(),'url'=>$p->get_permalink()]));
echo "Enabled real growth modules on disposable physical product.\n";
