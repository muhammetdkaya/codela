<?php
/** Run with wp eval-file in a disposable real WordPress/WooCommerce installation. */
function layout_check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
wp_set_current_user(1);
layout_check(function_exists('codela_sf_render_section'),'Current theme loaded');
$term=wp_insert_term('Layout lighting','product_cat');$category=(int)$term['term_id'];
// An uncompressed PNG makes the conversion path deterministic across native codecs.
$upload=wp_upload_dir();$path=$upload['path'].'/layout-fixture.png';$im=imagecreatetruecolor(1200,900);$bg=imagecolorallocate($im,207,194,176);imagefill($im,0,0,$bg);mt_srand(20261018);for($y=0;$y<900;$y+=4){for($x=0;$x<1200;$x+=4){$noise=mt_rand(-18,18);$color=imagecolorallocate($im,207+$noise,194+$noise,176+$noise);imagefilledrectangle($im,$x,$y,$x+3,$y+3,$color);}}$fg=imagecolorallocate($im,235,225,208);imagefilledellipse($im,650,470,420,540,$fg);imagepng($im,$path,0);imagedestroy($im);
// Reproduce an existing PNG uploaded before WebP output was enabled. New core
// versions may otherwise convert the original during native metadata generation.
$legacy_png_output=static function($formats){$formats['image/png']='image/png';return $formats;};
add_filter('image_editor_output_format',$legacy_png_output,99);
$image=wp_insert_attachment(['post_mime_type'=>'image/png','post_title'=>'Layout fixture','post_status'=>'inherit'],$path);require_once ABSPATH.'wp-admin/includes/image.php';wp_update_attachment_metadata($image,wp_generate_attachment_metadata($image,$path));
remove_filter('image_editor_output_format',$legacy_png_output,99);
$image2=wp_insert_attachment(['post_mime_type'=>'image/png','post_title'=>'Layout fixture second','post_status'=>'inherit'],$path);wp_update_attachment_metadata($image2,wp_get_attachment_metadata($image));
$optimized=codela_sf_optimize_png($image);layout_check(!empty(codela_sf_png_webp_sources($image)),'Native codec creates a verified WebP manifest for section acceptance: '.wp_json_encode(['result'=>$optimized,'file'=>basename(get_attached_file($image)),'mime'=>get_post_mime_type($image)]));
$ids=[];foreach(range(1,12) as $n){$p=new WC_Product_Simple();$p->set_name('Layout product '.$n);$p->set_status('publish');$p->set_regular_price('125');$p->set_image_id($image);$p->set_category_ids([$category]);$p->set_total_sales($n);$ids[]=$p->save();}
$hidden=new WC_Product_Simple();$hidden->set_name('Hidden fixture');$hidden->set_regular_price('100');$hidden->set_status('publish');$hidden->set_catalog_visibility('hidden');$hidden->set_category_ids([$category]);$hidden_id=$hidden->save();
$item=['id'=>wp_generate_uuid4(),'enabled'=>true,'image_id'=>$image,'mobile_image_id'=>$image,'term_id'=>$category,'title'=>'Doğal dokular','subtitle'=>'Yaşam alanınız için zamansız bir seçki.','button_label'=>'Keşfet','button_url'=>'/shop/'];
$section=static function($type,$variant,$extra=[])use($item){$data=array_merge(['schemaVersion'=>1,'id'=>wp_generate_uuid4(),'enabled'=>true,'variant'=>$variant,'title'=>$type==='hero'?'':'Kategorileri keşfet','items'=>[$item,array_merge($item,['id'=>wp_generate_uuid4(),'title'=>'Yeni koleksiyon'])]],$extra);return ['blockName'=>'codela/section-'.$type,'attrs'=>['data'=>$data],'innerBlocks'=>[],'innerHTML'=>'','innerContent'=>[]];};
$children=[$section('hero','showcase')];foreach(['compact','editorial','bands','mosaic','carousel','grid']as $variant){$children[]=$section('categories',$variant);}$children[]=$section('promo','split');$children[]=$section('promo','inset');$children[]=$section('products','grid',['source'=>'best_sellers','category_id'=>$category,'limit'=>4,'show_all'=>true]);
$root=codela_sections_root_block($children);$content=serialize_block($root);layout_check(!is_wp_error(codela_sections_validate_content($content)),'Native block serialization validates');
$request=new WP_REST_Request('POST','/wp/v2/pages');$request->set_param('title','Layout acceptance');$request->set_param('status','publish');$request->set_param('content',$content);$result=rest_do_request($request);layout_check(201===$result->get_status(),'Real REST page save: '.wp_json_encode($result->get_data()));$page_id=$result->get_data()['id'];$first_html=$result->get_data()['content']['rendered'];layout_check(substr_count($first_html,'fetchpriority="high"')<=1,'REST response never duplicates LCP priority');
$request=new WP_REST_Request('POST','/wp/v2/pages/'.$page_id);$request->set_param('title','Layout acceptance revised');$result=rest_do_request($request);layout_check(200===$result->get_status(),'Update');layout_check(count(wp_get_post_revisions($page_id))>0,'Native revisions');
$invalid=codela_sections_root_block(array_merge($children,[$section('products','grid')]));$request->set_param('content',serialize_block($invalid));layout_check(400===rest_do_request($request)->get_status(),'Eleven sections rejected through real REST');layout_check(get_post_field('post_content',$page_id)===$content,'Rejected save preserves content');
$old=get_post_field('post_content',$page_id);$classic=wp_update_post(['ID'=>$page_id,'post_content'=>wp_slash(serialize_block($invalid))],true);layout_check(is_wp_error($classic)&&get_post_field('post_content',$page_id)===$old,'Classic write also rejects invalid layout');
wp_set_current_user(0);layout_check(rest_do_request(new WP_REST_Request('GET','/codela/v1/page-categories'))->get_status()>=400,'Private picker');$request->set_param('content',$content);layout_check(rest_do_request($request)->get_status()>=400,'Anonymous write denied');wp_set_current_user(1);
$picker=new WP_REST_Request('GET','/codela/v1/page-categories');$picker->set_param('include',$category);$picked=rest_do_request($picker);layout_check(200===$picked->get_status()&&$picked->get_data()[0]['id']===$category,'Real category picker');
$html=do_blocks($content);layout_check(substr_count($html,'sf-section--categories')===6,'All category variants render through real block context');layout_check(substr_count($html,'fetchpriority="high"')<=1,'Repeated rendering never adds more high-priority images');layout_check(!str_contains($html,'Hidden fixture'),'Woo visibility');layout_check(str_contains($html,'.webp'),'Real section renderer reuses verified WebP');
layout_check(str_contains($html,'sf-ui-icon-button')&&str_contains($html,'woocommerce'),'Shared UI/Woo renderer');
$counter=0;add_filter('posts_pre_query',static function($pre,$query)use(&$counter){if('product'===$query->get('post_type')&&'ids'===$query->get('fields'))$counter++;return $pre;},10,2);$query=['category_id'=>$category,'source'=>'new','limit'=>8];codela_sf_section_product_query($query);codela_sf_section_product_query($query);layout_check(1===$counter,'Real WP_Query memoization');
update_option('codela_theme_settings',['homepage_mode'=>'sections','homepage_slides'=>[$item], 'homepage_categories'=>[['term_id'=>$category,'image_id'=>$image,'description'=>'Preserved']], 'homepage_sections'=>[['enabled'=>true,'title'=>'Yeni ürünler','category_id'=>$category,'source'=>'new','limit'=>'4','show_all'=>true]]]);
$blank_id=wp_insert_post(['post_type'=>'page','post_title'=>'Plain page','post_status'=>'publish','post_content'=>'<!-- wp:paragraph --><p>Plain page</p><!-- /wp:paragraph -->']);
update_option('show_on_front','page');update_option('page_on_front',$page_id);$settings=codela_theme_settings();$settings['homepage_mode']='page_content';update_option('codela_theme_settings',$settings);
$other=$children;$other[7]=$section('promo','editorial');$other[8]=$section('promo','banner');$second=wp_insert_post(['post_type'=>'page','post_title'=>'Other variants','post_status'=>'publish','post_content'=>wp_slash(serialize_block(codela_sections_root_block($other)))]);
// New panel stores sections in native, revision-enabled meta; text remains independent.
$native='<!-- wp:paragraph --><p>Native page text is preserved</p><!-- /wp:paragraph -->';
$legacy_id=wp_insert_post(['post_type'=>'page','post_title'=>'Legacy mixed page','post_status'=>'publish','post_content'=>wp_slash($native.$content)]);
$metaRequest=new WP_REST_Request('POST','/wp/v2/pages/'.$page_id);$metaRequest->set_param('content',$native);$metaRequest->set_param('meta',[CODELA_LAYOUT_META=>$content]);$saved=rest_do_request($metaRequest);
layout_check(200===$saved->get_status(),'Native meta save: '.wp_json_encode($saved->get_data()));
layout_check(get_post_field('post_content',$page_id)===$native,'Panel never writes sections into text');
layout_check(get_post_meta($page_id,CODELA_LAYOUT_META,true)===$content,'One native meta source');
// A migrated site's older home display mode must not mask sections saved on the assigned homepage.
$settings=codela_theme_settings();$settings['homepage_mode']='sections';update_option('codela_theme_settings',$settings);
layout_check('sections'===codela_sf_home_mode(),'Legacy homepage mode remains selected during the native precedence test');

 // Block themes can render the native post-content block when in_the_loop() is false.
 // Its block context must recover the same page-owned meta without any second store.
global $wp_query, $post;
$before_query=$wp_query; $before_post=$post;
$wp_query=new WP_Query(['page_id'=>$page_id]);
$post=get_post($page_id);
$instance=new WP_Block(['blockName'=>'core/post-content','attrs'=>[],'innerBlocks'=>[],'innerHTML'=>'','innerContent'=>[]],['postId'=>$page_id,'postType'=>'page']);
$native_output=apply_filters('render_block_core/post-content','<div class="entry-content"></div>',['blockName'=>'core/post-content'],$instance);
layout_check(str_contains($native_output,'sf-section'),'Native block context renders page meta outside the classic loop');
$native_duplicate=apply_filters('render_block_core/post-content','<div class="codela-page-layout"></div>',['blockName'=>'core/post-content'],$instance);
layout_check(1===substr_count($native_duplicate,'codela-page-layout'),'Native post-content never duplicates a section layout');
$wp_query=$before_query; $post=$before_post;
layout_check(str_contains(codela_sections_page_content(get_post($page_id)),$native),'Effective content keeps native text');
layout_check(str_contains(get_edit_post_link($page_id,'raw'),'post.php'),'Native edit links unchanged');
$metaRequest->set_param('meta',[CODELA_LAYOUT_META=>serialize_block($invalid)]);$metaRequest->set_param('content','SHOULD NOT BE SAVED');layout_check(400===rest_do_request($metaRequest)->get_status(),'Invalid meta rejected atomically');
layout_check(get_post_field('post_content',$page_id)===$native&&get_post_meta($page_id,CODELA_LAYOUT_META,true)===$content,'Rejected meta leaves both sources intact');
$metaRequest->set_param('content',$content);$metaRequest->set_param('meta',[CODELA_LAYOUT_META=>$content]);layout_check(400===rest_do_request($metaRequest)->get_status(),'Duplicate legacy and meta rejected');
$injected='<!-- wp:codela/page-layout --><script>alert(1)</script><!-- /wp:codela/page-layout -->';layout_check(is_wp_error(codela_sections_validate_meta($injected)),'Raw HTML cannot enter the layout meta');
wp_set_current_user(0);$metaRequest->set_param('content',$native);layout_check(rest_do_request($metaRequest)->get_status()>=400,'Anonymous meta write denied');wp_set_current_user(1);
$metaRequest->set_param('meta',[CODELA_LAYOUT_META=>'']);$metaRequest->set_param('title','Native revision marker');layout_check(200===rest_do_request($metaRequest)->get_status(),'Clear layout in native update');
$revisionIds=wp_get_post_revisions($page_id);$withLayout=null;foreach($revisionIds as $revision){if(get_metadata('post',$revision->ID,CODELA_LAYOUT_META,true)===$content){$withLayout=$revision->ID;break;}}
layout_check($withLayout,'Revision retains layout meta');wp_restore_post_revision($withLayout);layout_check(get_post_meta($page_id,CODELA_LAYOUT_META,true)===$content,'Native revision restores panel');
wp_update_post(['ID'=>$second,'post_content'=>$native]);update_post_meta($second,CODELA_LAYOUT_META,wp_slash(serialize_block(codela_sections_root_block($other))));
$classic_id=wp_insert_post(['post_type'=>'page','post_title'=>'Classic panel page','post_status'=>'publish','post_content'=>'Classic paragraph one'."\n\n".'Classic paragraph two','meta_input'=>[CODELA_LAYOUT_META=>wp_slash(serialize_block(codela_sections_root_block([$section('products','grid')])))] ]);
// Test-only switch exercises the real Classic editor without changing product editor preferences.
wp_mkdir_p(WP_CONTENT_DIR.'/mu-plugins');file_put_contents(WP_CONTENT_DIR.'/mu-plugins/layout-classic-fixture.php',"<?php add_filter('use_block_editor_for_post',static function(\$use,\$post){return isset(\$_GET['layout_classic'])?false:\$use;},10,2);");
// Static content uses the same revisioned meta and native REST atomic validation.
$content_children=[
 $section('story','image-right',['title'=>'Hikâyemiz','items'=>[array_merge($item,['id'=>'story-item','title'=>'Özenli üretim','body'=>str_repeat('Uzun hikâye. ',80)])]]),
 $section('info','grid',['title'=>'Değerlerimiz','items'=>[['id'=>'value-1','enabled'=>true,'title'=>'Kalite','body'=>'Özenli üretim'],['id'=>'empty-card','enabled'=>true,'title'=>'','body'=>'']]]),
 $section('contact','grid',['title'=>'Bize ulaşın','phone'=>'+90 (212) 555 00 00','email'=>'hello@example.test','address'=>"Birinci satır\nİkinci satır",'hours'=>'09:00–18:00','directions_url'=>'https://example.com/map'])
];
$content_layout=serialize_block(codela_sections_root_block($content_children));
$content_page=new WP_REST_Request('POST','/wp/v2/pages');$content_page->set_param('title','Content modules acceptance');$content_page->set_param('status','publish');$content_page->set_param('content',$native);$content_page->set_param('meta',[CODELA_LAYOUT_META=>$content_layout]);
$content_result=rest_do_request($content_page);layout_check(201===$content_result->get_status(),'Content module REST save: '.wp_json_encode($content_result->get_data()));$content_id=$content_result->get_data()['id'];
$content_html=do_blocks($content_layout);
layout_check(3===substr_count($content_html,'<section class="sf-section '),'Three static content modules');
layout_check(str_contains($content_html,'tel:+902125550000')&&str_contains($content_html,'mailto:hello@example.test'),'Safe contact actions');
layout_check(!str_contains($content_html,'<iframe')&&!str_contains($content_html,'data-sf-gallery'),'No map/gallery in content modules');
layout_check(str_contains($content_html,'.webp'),'Story reuses verified media helper');
$bad_contact=$content_children;$bad_contact[2]['attrs']['data']['email']='invalid@';
$invalid_contact=new WP_REST_Request('POST','/wp/v2/pages/'.$content_id);$invalid_contact->set_param('meta',[CODELA_LAYOUT_META=>serialize_block(codela_sections_root_block($bad_contact))]);$invalid_contact->set_param('content','MUST NOT REPLACE TEXT');
layout_check(400===rest_do_request($invalid_contact)->get_status(),'Malformed contact rejects native save');
layout_check(get_post_field('post_content',$content_id)===$native&&get_post_meta($content_id,CODELA_LAYOUT_META,true)===$content_layout,'Invalid contact preserves both native sources');
layout_check(''===codela_sf_render_section(null,'contact',codela_sections_clean('contact',['id'=>'empty-contact'])),'Empty contact omitted');
layout_check(str_contains(codela_sections_fallback('contact',codela_sections_clean('contact',$content_children[2]['attrs']['data'])),'mailto:hello@example.test'),'Theme-independent contact fallback');
update_option('codela_layout_test_fixture',['page_id'=>$page_id,'other_id'=>$second,'plain_id'=>$blank_id,'legacy_id'=>$legacy_id,'classic_id'=>$classic_id,'image'=>$image,'category'=>$category,'content'=>$content]);
file_put_contents(getenv('SF_REPORT_DIR').'/layout-fixture.json',wp_json_encode(['page_id'=>$page_id,'other_id'=>$second,'plain_id'=>$blank_id,'legacy_id'=>$legacy_id,'classic_id'=>$classic_id,'category'=>$category,'image'=>$image,'image2'=>$image2,'content_id'=>$content_id]));
echo "Real WP/Woo native meta, content isolation, atomic validation, permissions, revisions, SSR and shared assets passed.\n";

