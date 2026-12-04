<?php
/** Production contract tests; real WP/Woo integration is a separate gate. */
define('ABSPATH',__DIR__);
class WP_Error {public function __construct(public $code,public $message,public $data=[]){}public function get_error_message(){return $this->message;}}
function is_email($v){return filter_var($v,FILTER_VALIDATE_EMAIL);}
function is_wp_error($v){return $v instanceof WP_Error;}function sanitize_text_field($s){return trim(strip_tags($s));}function sanitize_textarea_field($s){return trim(strip_tags($s));}function esc_url_raw($s,...$a){return $s;}function wp_http_validate_url($s){return filter_var($s,FILTER_VALIDATE_URL);}function get_post($id){return $id===99?(object)[]:null;}function wp_attachment_is_image($id){return $id!==99;}function wp_generate_uuid4(){return bin2hex(random_bytes(16));}function wp_json_encode($s){return json_encode($s);}function add_action(...$a){}function parse_blocks($s){return json_decode(substr($s,strpos($s,"[")),true);}function block_content($blocks){return "<!-- wp:codela/page-layout -->".json_encode($blocks);}
function apply_filters($hook,$value){if($hook==='codela_page_section_variants')$value['categories']['carousel']='Carousel';return $value;}
require __DIR__.'/../codela-commerce-toolkit/includes/page-sections-schema.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}function section($type,$id,$data=[]){return ['blockName'=>'codela/section-'.$type,'attrs'=>['data'=>array_merge(['id'=>$id],$data)],'innerBlocks'=>[]];}
$root=codela_sections_root_block([section('hero','hero',['items'=>[['id'=>'slide','image_id'=>10,'button_url'=>'/shop/']]]),section('categories','cat',['variant'=>'carousel']),section('products','products')]);
check(true===codela_sections_validate_root($root),'Mixed layout');check(true===codela_sections_validate_content(block_content([$root])),'Content');
$bad=$root;$bad['innerBlocks']=array_reverse($bad['innerBlocks']);check(is_wp_error(codela_sections_validate_root($bad)),'Hero first');$bad=$root;$bad['innerBlocks'][]=section('hero','h2');check(is_wp_error(codela_sections_validate_root($bad)),'One hero');$bad=$root;$bad['innerBlocks'][1]['attrs']['data']['id']='hero';check(is_wp_error(codela_sections_validate_root($bad)),'Unique IDs');$bad=$root;$bad['innerBlocks'][0]['innerBlocks']=[section('products','nested')];check(is_wp_error(codela_sections_validate_root($bad)),'No nesting');
$ten=codela_sections_root_block(array_map(fn($n)=>section('products','s'.$n),range(1,10)));check(true===codela_sections_validate_root($ten),'Ten sections');$ten['innerBlocks'][]=section('products','s11');check(is_wp_error(codela_sections_validate_root($ten)),'Eleven rejected');
$budget=codela_sections_root_block(array_map(fn($n)=>section('products','s'.$n,['limit'=>12]),range(1,5)));check(is_wp_error(codela_sections_validate_root($budget)),'Product budget');$budget['innerBlocks'][4]['attrs']['data']['enabled']=false;check(true===codela_sections_validate_root($budget),'Hidden budget');
foreach(['javascript:alert(1)','//evil.test','/\\evil.test','https://store.test/a b'] as $url){check(is_wp_error(codela_sections_url($url)),'Unsafe URL');}foreach(['https://example.test/shop/','/shop/',''] as $url){check(!is_wp_error(codela_sections_url($url)),'Safe URL');}
check(is_wp_error(codela_sections_clean('hero',['id'=>'s','schemaVersion'=>2])),'Future schema');check(is_wp_error(codela_sections_clean('hero',['id'=>'s','items'=>[['id'=>'a','image_id'=>99]]])),'Non-image');check(!is_wp_error(codela_sections_clean('hero',['id'=>'s','items'=>[['id'=>'a','image_id'=>1000]]])),'Deleted ID preserved');check(is_wp_error(codela_sections_clean('categories',['id'=>'s','variant'=>'unknown'])),'Variant');check(is_wp_error(codela_sections_clean('categories',['id'=>'s','items'=>[['id'=>'a'],['id'=>'a']]])),'Item IDs');check(is_wp_error(codela_sections_clean('products',['id'=>'s','limit'=>100])),'Bounded query');check(is_wp_error(codela_sections_clean('promo',['id'=>'s','title'=>str_repeat('x',101)])),'Title length');check(is_wp_error(codela_sections_validate_content(block_content([$root,$root]))),'One root');check(is_wp_error(codela_sections_validate_content(block_content([section('products','orphan')]))),'No orphan');
echo "Schema, bounds, URLs, IDs, nesting and budget passed.\n";

$story=section('story','story',['items'=>[['id'=>'story-item','body'=>str_repeat('A',1200),'title'=>'Story']]]);
$info=section('info','info',['items'=>[['id'=>'card','title'=>'Value','body'=>'A short explanation']]]);
$contact=section('contact','contact',['phone'=>'+90 (212) 555 00 00','email'=>'hello@example.test','address'=>"Line one\nLine two",'hours'=>'09:00–18:00','directions_url'=>'https://example.test/map']);
check(true===codela_sections_validate_root(codela_sections_root_block([$story,$info,$contact])),'Content modules share root contract');
check(codela_sections_clean('story',$story['attrs']['data'])['items'][0]['body']===str_repeat('A',1200),'Long story text preserved');
foreach(['email'=>'bad@','phone'=>'javascript:123','directions_url'=>'javascript:alert(1)'] as $key=>$value){check(is_wp_error(codela_sections_clean('contact',array_merge($contact['attrs']['data'],[$key=>$value]))),'Invalid contact '.$key);}
check(is_wp_error(codela_sections_clean('info',['id'=>'i','items'=>array_map(fn($n)=>['id'=>'i'.$n],range(1,9))])),'Eight card bound');
check(is_wp_error(codela_sections_clean('story',['id'=>'i','items'=>[['id'=>'a'],['id'=>'b']]])),'One story item');
check(is_wp_error(codela_sections_clean('story',['id'=>'i','items'=>[['id'=>'a','body'=>str_repeat('x',2001)]]])),'Story text bound');
echo "Content module types, long text, contact validation and item limits passed.\n";



$cards = section('agency-cards','cards-one',['title'=>'A first hero','description'=>'Agency work','items'=>[
    ['id'=>'card-a','title'=>'Web Design','body'=>'Fast, accessible sites'],
    ['id'=>'card-b','title'=>'Commerce','body'=>'WooCommerce projects'],
]]);
$detail = section('agency-detail','detail-one',['title'=>'Web Tasarım','description'=>'Marka odaklı modern arayüzler.', 'variant'=>'web','items'=>array_map(fn($n)=>['id'=>'scope'.$n,'title'=>'Scope '.$n,'body'=>''],range(1,4))]);
check(true===codela_sections_validate_root(codela_sections_root_block([$detail])),'Service detail editor contract accepts four scope tags');
check(is_wp_error(codela_sections_clean('agency-detail',['id'=>'detail-five','variant'=>'web','items'=>array_map(fn($n)=>['id'=>'scope'.$n,'title'=>'Label'],range(1,5))])),'Service detail rejects a fifth scope tag');
check(is_wp_error(codela_sections_clean('agency-detail',['id'=>'detail-variant','variant'=>'bad','items'=>[]])),'Service detail rejects unknown visual variant');

$contact_bento = section('agency-contact-bento','contact-bento',['title'=>'Birlikte başlayalım.',
  'description'=>'İhtiyacını paylaş, birlikte netleştirelim.',
  'public_email'=>'', 'whatsapp_phone'=>'','studio_name'=>'Codela · Dijital stüdyo','studio_hours'=>'']);
check(true===codela_sections_validate_root(codela_sections_root_block([$contact_bento])),'MONA Contact Bento valid without fake contact details');
check(is_wp_error(codela_sections_clean('agency-contact-bento',[
   'id'=>'bad-email','title'=>'Test','public_email'=>'fake@','whatsapp_phone'=>''])),
   'Invalid public email cannot be published');
check(is_wp_error(codela_sections_clean('agency-contact-bento',[
   'id'=>'bad-phone','title'=>'Test','public_email'=>'','whatsapp_phone'=>'000 00'])),
   'Placeholder or short WhatsApp numbers rejected');
check(!is_wp_error(codela_sections_clean('agency-contact-bento',[
   'id'=>'valid-contact','title'=>'Test','public_email'=>'hello@example.org',
   'whatsapp_phone'=>'+90 555 123 45 67','studio_name'=>'Codela Studio'])),
   'Verified format WhatsApp and public email accepted');

$page_contact = codela_sections_clean('agency-contact-bento',['id'=>'page-contact','title'=>'Test','contact_phone'=>'+90 212 111 22 33','map_coordinates'=>'41.12, 29.34']);
check(!is_wp_error($page_contact) && $page_contact['contact_phone']==='+90 212 111 22 33' && $page_contact['map_coordinates']==='41.12, 29.34','Page contact phone and map values persist');
check(is_wp_error(codela_sections_clean('agency-contact-bento',['id'=>'bad-map','title'=>'Test','map_coordinates'=>'91, 29'])),'Out of bounds map coordinates rejected');
$bento = section('agency-bento','bento-one',['title'=>'Uzmanlık Alanları','items'=>array_map(fn($n)=>['id'=>'b'.$n,'title'=>'Service '.$n,'body'=>'Reference'],range(1,4))]);
check(true===codela_sections_validate_root(codela_sections_root_block([$bento])),'MONA four-card Bento valid');
check(is_wp_error(codela_sections_clean('agency-bento',['id'=>'bento-five','items'=>array_map(fn($n)=>['id'=>'b'.$n],range(1,5))])),'MONA Bento rejects fifth card');
check(!is_wp_error(codela_sections_clean('agency-bento',$bento['attrs']['data'])),'MONA Bento saved copy preserved');
// One About section owns the hero, editable content, repeated principles and
// project CTA. An extra fourth principle is rejected before save/render.
$about = section('agency-about','about-one',[
  'title'=>'Dijitalde iyi görünmek yetmez. İyi çalışmalı.',
  'description'=>'Codela dijital ürün stüdyosu.',
  'approach_title'=>'Az karmaşa. Daha iyi deneyim.',
  'approach_description'=>'Tasarım ile teknik altyapıyı birlikte çözeriz.',
  'contact_title'=>'Aklında bir proje mi var?',
  'contact_description'=>'Projenizi paylaşın.',
  'items'=>array_map(fn($i)=>['id'=>'ap'.$i,'title'=>'İlke '.$i,'body'=>'Açıklama '.$i],range(1,3))
]);
check(true===codela_sections_validate_root(codela_sections_root_block([$about])),'Single compact About section valid');
$about_clean=codela_sections_clean('agency-about',$about['attrs']['data']);
check(!is_wp_error($about_clean)&&count($about_clean['items'])===3,'All three repeated About rows preserved');
check($about_clean['approach_title']==='Az karmaşa. Daha iyi deneyim.','Editable approach heading is preserved');
check(is_wp_error(codela_sections_clean('agency-about',['id'=>'about-four','items'=>array_map(fn($i)=>['id'=>'ap'.$i],range(1,4))])),'About rejects fourth principle');
check(is_wp_error(codela_sections_clean('agency-about',['id'=>'about-bad','contact_title'=>str_repeat('x',101)])),'About validates composite copy length');

$project = section('agency-project','project-start',['title'=>'Neye odaklanıyoruz?','description'=>'']);
check(true===codela_sections_validate_root(codela_sections_root_block([$project])),'Project Start validates as a native editor-owned section');
check(is_wp_error(codela_sections_clean('agency-project',['id'=>'project-bad','variant'=>'unknown','title'=>'x'])),'Project Start rejects unknown variants');
check(!is_wp_error(codela_sections_clean('agency-project',$project['attrs']['data'])),'Project Start preserves editor data');
$studio = section('agency-studio','studio-one',['title'=>'Markanız için dijitalin ötesinde.','description'=>'Web tasarım, e-ticaret ve özel yazılım çözümleri.']);
check(true===codela_sections_validate_root(codela_sections_root_block([$studio])),'New Studio hero shares the validated section contract');
check(!is_wp_error(codela_sections_clean('agency-studio',$studio['attrs']['data'])),'New Studio section is accepted');
$scroll = section('agency-scroll','scroll-one',['title'=>'3D presentation','items'=>[['id'=>'specialty','title'=>'API','body'=>'Integrations']]]);
$agency = codela_sections_root_block([section('info','intro'),$cards,$scroll,section('agency-cards','cards-two')]);
check(true===codela_sections_validate_root($agency),'Agency cards and scroll may appear after other sections or be duplicated');
check(true===codela_sections_validate_content(block_content([$agency])),'Agency section serialization is accepted');
check(codela_sections_clean('agency-cards',$cards['attrs']['data'])['items'][0]['body']==='Fast, accessible sites','Saved agency card content is preserved');
check(codela_sections_clean('agency-scroll',$scroll['attrs']['data'])['items'][0]['title']==='API','Saved 3D scroll specialties are preserved');
check(is_wp_error(codela_sections_clean('agency-cards',['id'=>'bad','items'=>array_map(fn($n)=>['id'=>'c'.$n],range(1,4))])),'Agency card count is bounded');
check(is_wp_error(codela_sections_clean('agency-scroll',['id'=>'bad','items'=>[['id'=>'a','title'=>str_repeat('x',101)]]])),'Agency widget titles are bounded');
$duplicate=$agency;$duplicate['innerBlocks'][3]['attrs']['data']['id']='cards-one';
check(is_wp_error(codela_sections_validate_root($duplicate)),'Duplicated sections require unique IDs');

$service_items = array_map(static fn($i) => [ 'id' => 'service-' . $i, 'title' => 'Service ' . $i, 'body' => 'Independent service text' ], range(1,4));
$services = section('agency-services','agency-services-one',['title'=>'What we do','items'=>$service_items]);
$process = section('agency-process','agency-process-one',['title'=>'Our process','items'=>array_slice($service_items,0,3)]);
$modular = codela_sections_root_block([$cards,$services,$process,$scroll]);
check(true===codela_sections_validate_root($modular),'Agency widgets share one native editable page root');
check(codela_sections_clean('agency-services',$services['attrs']['data'])['items'][3]['title']==='Service 4','Four services retain their own editorial copy');
check(codela_sections_clean('agency-process',$process['attrs']['data'])['items'][2]['body']==='Independent service text','Three process steps retain their copy');
check(is_wp_error(codela_sections_clean('agency-services',['id'=>'bad','items'=>array_merge($service_items,[['id'=>'service-5']])])),'Services are bounded to four cards');
check(is_wp_error(codela_sections_clean('agency-process',['id'=>'bad','items'=>$service_items])),'Process is bounded to three steps');
check(is_wp_error(codela_sections_clean('agency-process',['id'=>'bad','variant'=>'unknown'])),'Agency variants reject invalid values');

echo "Independent agency section positions, duplicates, persistence and validation passed.\n";

$linked = codela_sections_clean( 'info', ['id'=>'portfolio','items'=>[['id'=>'toolkit','title'=>'Toolkit','body'=>'Description','button_label'=>'Learn more','button_url'=>'https://wordpress.org/plugins/codela-commerce-toolkit/']]] );
check(!is_wp_error($linked) && $linked['items'][0]['button_url']==='https://wordpress.org/plugins/codela-commerce-toolkit/','Info card optional link persists');
check(is_wp_error(codela_sections_clean('info',['id'=>'unsafe','items'=>[['id'=>'one','title'=>'Link','button_url'=>'javascript:alert(1)']]])),'Info card rejects unsafe link');
