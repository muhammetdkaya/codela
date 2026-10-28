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

$hero_data = ['id'=>'hero-label','items'=>[['id'=>'slide','image_id'=>10,'mobile_image_id'=>11,'title'=>'El Yapımı','focal_x'=>25,'focal_y'=>75]]];
$clean_hero = static function($value) use ($hero_data) { $data=$hero_data;$data['items'][0]['eyebrow']=$value;return codela_sections_clean('hero',$data); };
check(codela_sections_clean('hero',$hero_data)['items'][0]['eyebrow']==='', 'Legacy heroes default to no label');
foreach(['','   ','<b></b>'] as $value){check($clean_hero($value)['items'][0]['eyebrow']==='', 'Empty labels stay empty');}
$labeled=$clean_hero('  <b>Kadın girişimci</b> · El yapımı  ');
check($labeled['items'][0]['eyebrow']==='Kadın girişimci · El yapımı', 'Hero label is sanitized plain text');
check($labeled['items'][0]['image_id']===10&&$labeled['items'][0]['mobile_image_id']===11&&$labeled['items'][0]['title']==='El Yapımı'&&$labeled['items'][0]['focal_x']===25.0&&$labeled['items'][0]['focal_y']===75.0, 'Label does not replace existing content or focal points');
check($clean_hero(str_repeat('ğ',80))['items'][0]['eyebrow']===str_repeat('ğ',80), '80 Unicode characters accepted');
foreach([str_repeat('ğ',81),[],123,true] as $value){check(is_wp_error($clean_hero($value)), 'Bad label type or length rejected without truncation');}
$invalid_label_root=codela_sections_root_block([section('hero','hero',['items'=>[['id'=>'slide','eyebrow'=>str_repeat('x',81)]]])]);
check(is_wp_error(codela_sections_validate_root($invalid_label_root)), 'Invalid label rejects complete root');
foreach(['promo','categories','story','info'] as $type){$data=$hero_data;$data['items'][0]['eyebrow']='Not a hero';check(!array_key_exists('eyebrow',codela_sections_clean($type,$data)['items'][0]), 'Label is hero-only: '.$type);}
echo "Optional hero label: sanitization, Unicode bounds, legacy/blank behavior, isolation and content preservation passed.\n";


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

