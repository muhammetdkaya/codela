<?php
// Run ONLY with wp eval-file in the disposable CI site.
function sf_check($ok, $message) { if (!$ok) { throw new RuntimeException($message); } }
sf_check(str_starts_with(home_url(), 'http://127.0.0.1:8888'), 'Refuse to seed a non-CI site');
sf_check(codela_sf_ready(), 'Actual Codela theme bridge and Woo must be active');
sf_check(wp_get_theme()->get('Version')===getenv('SF_THEME_VERSION'),'Active standalone package version must match the pinned release');
require_once ABSPATH.'wp-admin/includes/image.php';
update_option('woocommerce_currency','USD');
update_option('woocommerce_default_country','US:CA');
update_option('woocommerce_calc_taxes','no');
update_option('woocommerce_enable_ajax_add_to_cart','yes');
update_option('woocommerce_cod_settings',['enabled'=>'yes','title'=>'Cash on delivery','enable_for_virtual'=>'yes']);
update_option('woocommerce_coming_soon','no');
update_option('woocommerce_store_pages_only','no');
update_option('blog_public','1');
update_option('codela_active_modules',['store-appearance']);
\Codela\Includes\StoreAppearance::save_settings(['account_mode'=>'codela','product_gallery_mode'=>'theme']);
WC_Install::create_pages();
$uploads=wp_upload_dir();
wp_mkdir_p($uploads['path']);
function sf_jpeg($name, $legacy=false) {
    $u=wp_upload_dir(); $file=$u['path'].'/'.$name.'.jpg';
    $image=imagecreatetruecolor(1200,900);
    mt_srand(7);
    for($x=0;$x<1200;$x+=4) { for($y=0;$y<900;$y+=4) {
        $c=imagecolorallocate($image,($x+mt_rand(0,30))%256,($y+mt_rand(0,30))%256,160);
        imagefilledrectangle($image,$x,$y,$x+3,$y+3,$c);
    }}
    imagejpeg($image,$file,95); imagedestroy($image);
    $id=wp_insert_attachment(['post_title'=>$name,'post_status'=>'inherit','post_mime_type'=>'image/jpeg'],$file);
    if($legacy) { remove_filter('image_editor_output_format','codela_sf_webp_output',20); }
    wp_update_attachment_metadata($id,wp_generate_attachment_metadata($id,$file));
    if($legacy) { add_filter('image_editor_output_format','codela_sf_webp_output',20); }
    return $id;
}
sf_check(wp_image_editor_supports(['mime_type'=>'image/webp']), 'CI must have a real WebP encoder');
$old=sf_jpeg('legacy',true); $fresh=sf_jpeg('fresh'); $batch=sf_jpeg('admin-batch',true);
$original=get_attached_file($old); $original_hash=hash_file('sha256',$original);
$old_meta=wp_get_attachment_metadata($old);
$old_files=array_map(fn($s)=>dirname($original).'/'.$s['file'],$old_meta['sizes']);
$converted=codela_sf_optimize_existing_image($old);
sf_check($converted['status']==='optimized' && $converted['saved']>0,'Real existing JPEG conversion must save bytes');
sf_check(hash_file('sha256',$original)===$original_hash,'Original JPEG retained byte for byte');
foreach($old_files as $file) { sf_check(is_file($file),'Previous JPEG derivative retained'); }
foreach(wp_get_attachment_metadata($fresh)['sizes'] as $size) {
    sf_check($size['mime-type']==='image/webp','New JPEG derivatives are real WebP');
    $path=dirname(get_attached_file($fresh)).'/'.$size['file'];
    sf_check(wp_get_image_mime($path)==='image/webp','Encoder output MIME verified');
}
sf_check(codela_sf_optimize_existing_image($old)['status']==='skipped','Real repeated conversion is idempotent');
$term=wp_insert_term('CI catalog','product_cat',['slug'=>'ci-catalog']); $cat=(int)$term['term_id'];
function sf_product($class,$name,$price=null) {
    $p=new $class(); $p->set_name($name); $p->set_status('publish');
    if(null!==$price) { $p->set_regular_price((string)$price); }
    $p->set_virtual(true); $p->save(); return $p;
}
$simple=sf_product('WC_Product_Simple','CI Simple',20);
$simple->set_manage_stock(true); $simple->set_stock_quantity(8); $simple->set_image_id($fresh); $simple->set_gallery_image_ids([$old,$batch]); $simple->set_category_ids([$cat]); $simple->save();
$cheap=sf_product('WC_Product_Simple','CI Cheap',10);$cheap->set_category_ids([$cat]);$cheap->save();
$expensive=sf_product('WC_Product_Simple','CI Expensive',30);$expensive->set_category_ids([$cat]);$expensive->save();
$out=sf_product('WC_Product_Simple','CI Out of stock',12);$out->set_stock_status('outofstock');$out->save();
$external=sf_product('WC_Product_External','CI External',15);$external->set_product_url('https://example.test/external');$external->set_button_text('External offer');$external->save();
$group=sf_product('WC_Product_Grouped','CI Group');$group->set_children([$cheap->get_id(),$simple->get_id()]);$group->save();
$variable=sf_product('WC_Product_Variable','CI Variable');
$attribute=new WC_Product_Attribute();$attribute->set_name('Color');$attribute->set_options(['Red','Blue']);$attribute->set_visible(true);$attribute->set_variation(true);
$variable->set_attributes([$attribute]);$variable->save();
$variants=[];
foreach(['Red'=>25,'Blue'=>28] as $color=>$price) {
    $v=new WC_Product_Variation();$v->set_parent_id($variable->get_id());$v->set_attributes(['color'=>$color]);$v->set_regular_price((string)$price);$v->set_virtual(true);$v->set_image_id($color==='Red'?$fresh:$old);$v->set_manage_stock(true);$v->set_stock_quantity($color==='Red'?3:0);$v->save();$variants[$color]=$v->get_id();
}
WC_Product_Variable::sync($variable->get_id());
$pages=[];
// Preserve Woo's complete saved inner-block tree, not an empty parent block.
$cart_content=get_post_field('post_content',wc_get_page_id('cart'));
$checkout_content=get_post_field('post_content',wc_get_page_id('checkout'));
sf_check(str_contains($cart_content,'woocommerce/cart'),'Woo installation must create its real Cart block');
foreach(['classic-cart'=>'[woocommerce_cart]','classic-checkout'=>'[woocommerce_checkout]','block-cart'=>$cart_content,'block-checkout'=>$checkout_content,'help'=>'<!-- wp:paragraph --><p>CI help content</p><!-- /wp:paragraph -->'] as $slug=>$content) {
    $pages[$slug]=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>ucwords(str_replace('-',' ',$slug)),'post_name'=>$slug,'post_content'=>$content]);
}
update_option('woocommerce_cart_page_id',$pages['block-cart']);update_option('woocommerce_checkout_page_id',$pages['block-checkout']);
$coupon=new WC_Coupon();$coupon->set_code('ci-ten');$coupon->set_discount_type('percent');$coupon->set_amount(10);$coupon->save();
$customer=wp_create_user('ci-customer','ci-customer-local','customer@example.test');$user=new WP_User($customer);$user->set_role('customer');
update_option('codela_theme_settings',['brand'=>'CI Codela','hero_product_id'=>$simple->get_id(),'mobile_dock'=>true]);
flush_rewrite_rules();
global $wp_version;
$data=['versions'=>['wordpress'=>$wp_version,'woocommerce'=>WC_VERSION,'codela'=>CODELA_VERSION,'theme'=>wp_get_theme()->get('Version')], 'products'=>[], 'variants'=>$variants,'category'=>get_term_link($cat,'product_cat'),'pages'=>array_map('get_permalink',$pages),'pageIds'=>$pages,'shop'=>wc_get_page_permalink('shop'),'account'=>wc_get_page_permalink('myaccount'),'media'=>['legacy'=>$old,'fresh'=>$fresh,'batch'=>$batch,'batch_before_meta'=>wp_get_attachment_metadata($batch),'converted'=>$converted]];
foreach(['simple'=>$simple,'cheap'=>$cheap,'expensive'=>$expensive,'out'=>$out,'external'=>$external,'group'=>$group,'variable'=>$variable] as $key=>$p) { $data['products'][$key]=['id'=>$p->get_id(),'url'=>$p->get_permalink()]; }
file_put_contents(getenv('SF_REPORT_DIR').'/seed.json',wp_json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
echo 'Real WordPress media conversion and Woo seed passed: '.wp_json_encode($data['versions'])."\n";
