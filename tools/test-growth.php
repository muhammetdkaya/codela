<?php
namespace Codela\Core {
    abstract class ModuleBase {}
}
namespace {
    define('ABSPATH', __DIR__);
    define('DAY_IN_SECONDS', 86400);
    class WP_Error {
        public function __construct(public string $code, public string $message) {}
        public function get_error_message() { return $this->message; }
        public function get_error_code() { return $this->code; }
    }
    function is_wp_error($x) { return $x instanceof WP_Error; }
    function esc_url_raw($x, $protocols = []) { return $x; }
    function wp_parse_url($x, $component = -1) { return parse_url($x, $component); }
    function wp_http_validate_url($x) { return strpos($x, 'https://') === 0; }
    function is_email($x) { return filter_var($x, FILTER_VALIDATE_EMAIL); }
    function wp_safe_remote_get($url, $args) {
        if ($args['sslverify'] !== true || $args['redirection'] !== 0) { throw new \RuntimeException('Unsafe request'); }
        return $GLOBALS['site_routes'][$url] ?? ['body' => $GLOBALS['html'][$url] ?? '', 'code' => 200, 'type' => 'text/html'];
    }
    function wp_remote_retrieve_header($r, $h) { return $h === 'location' ? ($r['location'] ?? '') : ($r['type'] ?? ''); }
    function wp_generate_uuid4() { static $i=0; return 'test-owner-'.(++$i); }
    function wp_cache_delete($key,$group) {}
    function add_action($hook,$cb,$priority=10,$accepted=1) {}
    function add_filter($hook,$cb,$priority=10,$accepted=1) { $GLOBALS['filters'][$hook]=$cb; }
    function is_admin() { return false; }
    function wp_doing_cron() { return false; }
    class WP_Http {
        public static function make_absolute_url($href,$base) {
            if (preg_match('~^[a-z]+:~i',$href)) return $href;
            if (strpos($href,'//')===0) return 'https:'.$href;
            return 'https://'.parse_url($base,PHP_URL_HOST).'/'.ltrim($href,'/');
        }
    }
    function wp_remote_retrieve_response_code($r) { return $r['code']; }
    function wp_remote_retrieve_body($r) { return $r['body']; }
    function codela_public_contact() { return $GLOBALS['public_contact'] ?? []; }
    function home_url($path) { return 'https://site.test'.$path; }
    function get_option($k, $default = false) { return $k === 'codela_growth_schema' ? '4' : ( $k === 'codela_growth_sending_enabled' ? ($GLOBALS['options'][$k] ?? 1) : ($GLOBALS['options'][$k] ?? $default) ); }
    function add_option($k,$v,$deprecated='',$autoload=null) { if (isset($GLOBALS['options'][$k])) return false; $GLOBALS['options'][$k]=$v; return true; }
    function update_option($k,$v,$autoload=null) { $GLOBALS['options'][$k]=$v; return true; }
    function delete_option($k) { unset($GLOBALS['options'][$k]); return true; }
    function wp_remote_post($url,$args) {
        check($args['sslverify'] && $args['redirection']===0,'TLS and redirect safety');
        $GLOBALS['api_calls'][]=[$url,$args];
        return $GLOBALS['api_routes'][$url] ?? $GLOBALS['api_response'];
    }
    function wp_remote_get($url,$args) { return wp_remote_post($url,$args); }
    function codela_is_module_active($s) { return $GLOBALS['active'] && $s === 'customer-acquisition'; }
    function current_user_can($s) { return $GLOBALS['allowed']; }
    function wp_doing_ajax() { return $GLOBALS['ajax']; }
    function wp_unslash($v) { return $v; }
    function wp_parse_args($args, $defaults = []) { return array_merge($defaults, $args); }
    function absint($v) { return abs((int)$v); }
    function wp_json_encode($v) { return json_encode($v); }
    function wp_create_nonce($v) { return hash('sha256', $v); }
    function wp_verify_nonce($n,$v) { return hash_equals(wp_create_nonce($v),$n); }
    function get_current_user_id() { return 7; }
    function wp_mail($to,$subject,$body,$headers) { $GLOBALS['sent'][] = [$to,$subject,$body]; return $GLOBALS['mail_result']; }
    function sanitize_text_field($v) { return trim(strip_tags($v)); }
    function sanitize_textarea_field($v) { return trim(strip_tags($v)); }
    function sanitize_key($v) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($v)); }
    function wp_next_scheduled($hook) { return $GLOBALS['scheduled'][$hook] ?? false; }
    function wp_schedule_event($time,$interval,$hook) { $GLOBALS['scheduled'][$hook]=$time; }
    function wp_schedule_single_event($time,$hook) { $GLOBALS['scheduled'][$hook]=$time; }
    function wp_clear_scheduled_hook($hook) { unset($GLOBALS['scheduled'][$hook]); }
    function get_transient($key) { return false; }
    function esc_html($v) { return htmlspecialchars((string)$v, ENT_QUOTES); }
    function esc_attr($v) { return esc_html($v); }
    function esc_textarea($v) { return esc_html($v); }
    function esc_url($v) { return esc_html($v); }
    function wp_kses_post($v) { return $v; }
    function codela_render_icon($v) { return ''; }
    function codela_enqueue_inline_style($key,$css) { $GLOBALS['render_css']=$css; }
    function wp_nonce_field($key) { echo '<input type="hidden" name="_wpnonce" value="'.wp_create_nonce($key).'">'; }
    function checked($a,$b=true) { if ($a==$b) echo ' checked'; }
    function selected($a,$b=true) { if ($a==$b) echo ' selected'; }
    function is_ssl() { return true; }
    function wp_date($format,$time) { return date($format,$time); }
    function check_admin_referer($key) { if (!wp_verify_nonce($_POST['_wpnonce'] ?? '',$key)) throw new \RuntimeException('nonce'); }
    function wp_die($message,...$args) { throw new \RuntimeException('forbidden'); }
    class FakeDb {
        public $prefix = 'wp_';
        public $options = 'wp_options';
        public function delete($table,$where,$formats=[]) {
            $key=$where['option_name'];
            if (!isset($GLOBALS['options'][$key]) || (string)$GLOBALS['options'][$key]!==$where['option_value']) return 0;
            unset($GLOBALS['options'][$key]); return 1;
        }
        public $row;
        public function prepare($q,...$args) { return $q; }
        public function get_row($q) { return clone $this->row; }
        public function get_var($q) { return $GLOBALS['existing_growth_domain'] ?? null; }
        public function get_results($q) { return $this->row->status === 'pending' ? [clone $this->row] : []; }
        public function update($table,$data,$where) {
            if ($this->row->id !== $where['id'] || $this->row->status !== $where['status']) { return 0; }
            foreach($data as $k=>$v) $this->row->$k=$v;
            return 1;
        }
    }
    $wpdb = new FakeDb();
    function check($v,$message) { if (!$v) throw new \RuntimeException($message); }
    require __DIR__ . '/../private-modules/customer-acquisition/class-module.php';
    function admin_url($path) { return 'https://site.test/wp-admin/'.$path; }
    function add_query_arg($args,$url) { return $url.'?'.http_build_query($args); }
    foreach (['discovery','mail','connections','invalid'] as $section) {
        parse_str(parse_url(\Codela\Modules\CustomerAcquisition\Module::settings_url($section), PHP_URL_QUERY),$route);
        check(!isset($route['subtab']) && !isset($route['growth_section']), 'Single settings route: '.$section);
        check($route['tab']==='customer-acquisition' && $route['view']==='settings', 'Keep module settings context');
    }
    parse_str(parse_url(\Codela\Modules\CustomerAcquisition\Module::settings_url('companies'), PHP_URL_QUERY),$route);
    check($route['view']==='brain' && $route['tab']==='customer-acquisition','Company actions return to native Brain manage view');
    define('CODELA_GROWTH_VAULT_KEY',str_repeat('test-vault-key-',5));
    $mod=\Codela\Modules\CustomerAcquisition\Module::class;
    check($mod::external_only(), 'An upgraded site without a mode setting starts in Dot mode');
    update_option('codela_growth_external_only', 0, false);
    $GLOBALS['public_contact']=['email'=>'hello@site.test','street'=>'Public street','district'=>'Public district'];
    update_option('blogname','Codela',false);
    check($mod::identity()['email']==='hello@site.test' && $mod::identity()['name']==='Codela' && $mod::identity()['registration']==='','Use shared public contact, registration optional');
    update_option('codela_growth_identity',['email'=>'override@site.test','name'=>''],false);
    check($mod::identity()['email']==='override@site.test' && $mod::identity()['name']==='Codela','Nonempty overrides only');
    delete_option('codela_growth_identity');
    unset($GLOBALS['public_contact']);
    $connections=\Codela\Modules\CustomerAcquisition\Connections::class;
    check($connections::writable(),'Authenticated encryption available');
    $fake='AIza-test_only_123456789';
    check(!is_wp_error($connections::save('places',$fake)),'Save encrypted API key');
    $cipher=get_option('codela_growth_api_places');
    check(is_string($cipher) && strpos($cipher,$fake)===false,'No plaintext in options');
    check($connections::credential('CODELA_GROWTH_PLACES_KEY')===$fake,'Runtime reads encrypted key');
    update_option('codela_growth_api_openai',$cipher,false);
    check($connections::credential('CODELA_GROWTH_OPENAI_KEY')==='','Ciphertext bound to provider');
    delete_option('codela_growth_api_openai');
    check(is_wp_error($connections::save('license',$fake)) && $connections::credential('CODELA_GROWTH_PLACES_LICENSE')==='','License cannot be created from admin API panel');
    $GLOBALS['api_calls']=[];
    $GLOBALS['api_response']=['code'=>200,'body'=>json_encode(['places'=>[['id'=>'test']]])];
    check(!is_wp_error($connections::test('places')) && $connections::last_test('places')['ok'],'Actual fixed Places request');
    check(count($GLOBALS['api_calls'])===1 && $GLOBALS['api_calls'][0][1]['headers']['X-Goog-Api-Key']===$fake,'API key transmitted only to provider');
    check(!is_wp_error($connections::save('places','AIza-other_test_12345')) && !$connections::last_test('places'),'Key replacement invalidates test');
    $GLOBALS['api_response']=['code'=>403,'body'=>'secret diagnostic'];
    $err=$connections::test('places');
    check(is_wp_error($err) && strpos($err->get_error_message(),'secret diagnostic')===false,'Provider diagnostics not disclosed');
    check(!is_wp_error($connections::remove('places')) && $connections::credential('CODELA_GROWTH_PLACES_KEY')==='','Key removal');
    define('CODELA_GROWTH_PAGESPEED_KEY','server-only-test-key');
    check($connections::source('pagespeed')==='server' && is_wp_error($connections::save('pagespeed',$fake)),'Server override protected');
    $guard=\Codela\Modules\CustomerAcquisition\CostGuard::class;
    check(is_wp_error($guard::run('places',static function(){throw new \RuntimeException('Must not call');})),'Paid Places discovery blocked');
    check(is_wp_error($guard::run('openai',static function(){throw new \RuntimeException('Must not call');})),'Paid OpenAI blocked');
    check(is_wp_error($guard::run('feed',static function(){throw new \RuntimeException('Must not call');})),'Unknown feed blocked');
    check($guard::status('smtp')['reason']!=='' && $guard::status('imap')['reason']!=='','Unverified mail charges blocked');
    check($connections::ai_provider()==='gemini','Gemini default, no paid fallback');
    check(!is_wp_error($connections::save('gemini',$fake)),'Gemini encrypted key');
    check(!is_wp_error($connections::save('openai','sk-test-not-a-real-key')),'Existing paid key can remain configured');
    $GLOBALS['api_calls']=[];
    check(is_wp_error($connections::test('gemini')) && !$GLOBALS['api_calls'],'No Gemini call without billing proof');
    $private=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]); openssl_pkey_export($private,$pem);
    define('CODELA_GROWTH_GOOGLE_MONITOR_JSON',json_encode(['type'=>'service_account','client_email'=>'test@example.test','private_key'=>$pem]));
    define('CODELA_GROWTH_GEMINI_KEY_RESOURCE','projects/123456/locations/global/keys/test-key');
    $GLOBALS['api_routes']=[
        'https://oauth2.googleapis.com/token'=>['code'=>200,'body'=>json_encode(['access_token'=>'test-oauth'])],
        'https://apikeys.googleapis.com/v2/projects/123456/locations/global/keys/test-key/keyString'=>['code'=>200,'body'=>json_encode(['keyString'=>$fake])],
        'https://cloudresourcemanager.googleapis.com/v3/projects/123456'=>['code'=>200,'body'=>json_encode(['name'=>'projects/123456','projectId'=>'test-project'])],
        'https://cloudbilling.googleapis.com/v1/projects/test-project/billingInfo'=>['code'=>200,'body'=>json_encode(['projectId'=>'test-project','billingEnabled'=>false])],
    ];
    $GLOBALS['api_response']=['code'=>200,'body'=>json_encode(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>'{"finding":0,"closing":0}']]]]]])];
    check(!is_wp_error($connections::test('gemini')) && $connections::last_test('gemini')['ok'],'Gemini generation after live billing/key proof');
    $automation=\Codela\Modules\CustomerAcquisition\Automation::class;
    $identity=['name'=>'PRIVATE COMPANY','registration'=>'PRIVATE ID','website'=>'https://private.test','address'=>'PRIVATE ADDRESS','email'=>'private@private.test'];
    $GLOBALS['api_response']=['code'=>200,'body'=>json_encode(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>'{"finding":1,"closing":1}']]]]]])];
    $GLOBALS['api_calls']=[];
    $draft=$automation::draft(['meta description missing','PRIVATE FINDING private@private.test'],['services'=>'PRIVATE SETTINGS'],$identity,'web');
    check(strpos($draft['body'],'PRIVATE FINDING')!==false,'Gemini selects only indexed existing evidence');
    $last=end($GLOBALS['api_calls']); $body=$last[1]['body'];
    check(count($GLOBALS['api_calls'])===5 && strpos($last[0],'generativelanguage.googleapis.com')!==false && strpos($body,'PRIVATE')===false && strpos($body,'private.test')===false,'Only anonymous signals to Gemini');
    $GLOBALS['api_response']=['code'=>429,'body'=>'quota'];
    $GLOBALS['api_calls']=[];
    $draft=$automation::draft(['first evidence','second evidence'],[],$identity);
    check(count($GLOBALS['api_calls'])===5 && strpos($draft['body'],'first evidence')!==false && $guard::status('gemini')['reason']!=='','Quota falls back locally and locks API');
    $GLOBALS['api_calls']=[]; $automation::draft(['first evidence'],[],$identity); check(!$GLOBALS['api_calls'],'Halted API makes no calls');
    check(!is_wp_error($guard::resume('gemini')),'Manual reset preserves counters');
    $GLOBALS['api_response']=['code'=>200,'body'=>json_encode(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>'{"finding":999,"closing":0}']]]]]])];
    $draft=$automation::draft(['first evidence','second evidence'],[],$identity);
    check(strpos($draft['body'],'first evidence')!==false,'Invalid index falls back locally');
    $GLOBALS['api_routes']['https://cloudbilling.googleapis.com/v1/projects/test-project/billingInfo']=['code'=>200,'body'=>json_encode(['projectId'=>'test-project','billingEnabled'=>true,'billingAccountName'=>'billingAccounts/test'])];
    $GLOBALS['api_calls']=[];
    $automation::draft(['first evidence'],[],$identity);
    check(count($GLOBALS['api_calls'])===4 && $guard::status('gemini')['reason']!=='','Paid conversion blocks generation before request');
    update_option('codela_growth_ai_provider','local',false);
    $GLOBALS['api_calls']=[];
    $automation::draft(['first evidence'],[],$identity);
    check(!$GLOBALS['api_calls'],'Local mode makes no API call');
    delete_option('codela_growth_ai_provider');
    $targets = \Codela\Modules\CustomerAcquisition\Targets::class;
    $groups = $targets::defaults();
    check($automation::defaults()['provider']==='openmap','Free discovery default');
    update_option('codela_growth_discovery',['provider'=>'places','enabled'=>1],false);
    check($automation::config()['provider']==='openmap' && !$automation::config()['enabled'],'Legacy paid source migrates without starting automatically');
    delete_option('codela_growth_discovery');
    check($automation::source_ready($automation::defaults()),'Open source needs no key or private feed');
    check(count($automation::openmap_plan($groups))===10,'Open map weighted service rotation');
    $query=$automation::openmap_query(['shop','clothes|fashion'],0);
    check(strpos($query,'["website"]')!==false && strpos($query,'out tags 40;')!==false && $automation::openmap_query(['shop','x;out'],0)==='','Fixed bounded query');
    check(str_contains($query,'[timeout:25][maxsize:134217728]') && substr_count($query,'nwr')===1 && !str_contains($query,'contact:website'),'Bounded single query with realistic RAM budget');
    $contact_query=$automation::openmap_query(['shop','clothes|fashion'],0,'contact:website');
    check(str_contains($contact_query,'["contact:website"]') && !str_contains($contact_query,'["website"]') && $automation::openmap_query(['shop','clothes'],0,'bad')==='','Alternate website key strictly validated');
    $map=$automation::openmap_candidates(['elements'=>[['tags'=>['website'=>'https://firm.test/','email'=>'private@firm.test','name'=>'Private name']],['tags'=>['website'=>'https://instagram.com/firm']],['tags'=>['contact:website'=>'http://firm.test/']],['tags'=>['website'=>'https://site.test/']],['tags'=>['name'=>'No website']]]],'commerce');
    check(count($map)===1 && $map[0]['website']==='https://firm.test/' && !isset($map[0]['email'],$map[0]['name']),'Only distinct external website pointers retained');
    check(!$automation::openmap_candidates(['remark'=>'partial','elements'=>[]],'web'),'Partial source result rejected');
    $qualified=$automation::openmap_candidates(['elements'=>[
        ['tags'=>['website'=>'https://metro-tr.com/']],
        ['tags'=>['website'=>'https://www.occasion.com.tr/']],
        ['tags'=>['website'=>'https://chain.test/','branch'=>'A','brand:wikidata'=>'Q1']],
        ['tags'=>['website'=>'https://chain.test/']],
        ['tags'=>['website'=>'https://franchise.test/','franchise'=>'yes']],
        ['tags'=>['website'=>'https://brand.test/','brand:wikidata'=>'Q2']],
        ['tags'=>['website'=>'https://local.test/','craft'=>'carpenter']],
        ['tags'=>['website'=>'https://unknown.test/']],
    ]],'web');
    check(array_column($qualified,'website')===['https://local.test/','https://unknown.test/','https://brand.test/'],'Exclude known targets and confirmed chain signals; brand alone only lowers priority');
    check(!$targets::excluded_domain('notmetro-tr.com') && $targets::excluded_domain('shop.metro-tr.com'),'Exact domain boundary');
    $map_json=['elements'=>[['tags'=>['website'=>'https://firm.test/']]]];
    $map_response=static function($body,$type='application/json',$code=200){return ['body'=>$body,'type'=>$type,'code'=>$code];};
    check($automation::decode_openmap($map_response("\xEF\xBB\xBF".json_encode($map_json)))===$map_json,'Accept valid map JSON with BOM');
    $html_error=$automation::decode_openmap($map_response('<html><body>Private provider body</body></html>','text/html; charset=utf-8'));
    check(is_wp_error($html_error) && $html_error->code==='growth_map_html' && strpos($html_error->message,'HTTP 200 · text/html ·')!==false && strpos($html_error->message,'Private provider body')===false,'Diagnose HTML without retaining response content');
    $xhtml='<?xml version="1.0"?><!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-strict.dtd"><html><body>parse error: example</body></html>';
    $xhtml_error=$automation::decode_openmap($map_response($xhtml,'text/html'));
    check($xhtml_error->code==='growth_map_html' && strpos($xhtml_error->message,'sorgu hata sayfası')!==false && strpos($xhtml_error->message,'example')===false,'XHTML error classified without parsing DTD or exposing remote text');
    $memory_error=$automation::decode_openmap($map_response('<html><body>runtime error: Query ran out of memory in /private/path</body></html>','text/html'));
    check($memory_error->code==='growth_map_html' && str_contains($memory_error->message,'Sorgu bellek sınırı') && !str_contains($memory_error->message,'/private/path'),'Recognize memory failure without exposing raw content');
    $partial_error=$automation::decode_openmap($map_response('{"elements":[],"remark":"runtime error: Query timed out in private path"}'));
    check($partial_error->code==='growth_map_partial' && str_contains($partial_error->message,'Sorgu zaman aşımı') && !str_contains($partial_error->message,'private path'),'Reject partial JSON and classify timeout');
    $busy_error=$automation::decode_openmap($map_response('<html>runtime error: Dispatcher_Client::request_read_and_idx::timeout</html>','text/html'));
    check(str_contains($busy_error->message,'Harita sunucusu meşgul veya hizmet dışı'),'Distinguish dispatcher timeout from query timeout');
    check($automation::decode_openmap($map_response(''))->code==='growth_map_empty','Distinguish empty body');
    check($automation::decode_openmap($map_response('{"elements":['))->code==='growth_map_json','Reject truncated JSON');
    check($automation::decode_openmap($map_response('{}'))->code==='growth_map_schema','Reject unexpected JSON schema');
    check($automation::decode_openmap($map_response('error','text/plain',502))->code==='growth_map_http','Distinguish HTTP status');
    $xml='<?xml version="1.0"?><osm><node id="1"><tag k="website" v="https://firm.test/"/><tag k="email" v="private@firm.test"/></node></osm>';
    $xml_result=$automation::decode_openmap($map_response($xml,'application/osm3s+xml'));
    if (function_exists('simplexml_load_string')) {
        check($xml_result===$map_json,'Accept valid OSM XML and retain website only');
        check(is_wp_error($automation::decode_openmap($map_response('<osm><remark>Incomplete</remark></osm>','application/osm3s+xml'))),'Reject partial XML');
    } else { check(is_wp_error($xml_result),'Fail closed if XML parser unavailable'); }
    check(is_wp_error($automation::decode_openmap($map_response('<?xml version="1.0"?><!DOCTYPE osm [<!ENTITY x SYSTEM "file:///etc/passwd">]><osm>&x;</osm>','application/osm3s+xml'))),'Reject XML external entity declarations');
    $GLOBALS['api_calls']=[];
    $entry=$automation::openmap_plan($automation::defaults()['targets'])[0];
    $map_query=$automation::openmap_query($entry['filters'][0],0);
    $expected_map_url=$automation::OPENMAP_ENDPOINT;
    $GLOBALS['api_routes'][$expected_map_url]=$map_response('{"elements":[]}');
    $map_discover=new \ReflectionMethod($automation,'discover_openmap');
    check($map_discover->invoke(null,$automation::defaults())===[],'Valid empty map result completes discovery');
    [$map_url,$map_args]=$GLOBALS['api_calls'][0];
    parse_str($map_args['body'] ?? '',$map_form);
    check($map_url===$expected_map_url && $map_args['headers']['Accept']==='application/json' && $map_args['headers']['Content-Type']==='application/x-www-form-urlencoded' && $map_form===['data'=>$map_query] && $map_args['timeout']===45 && $map_args['limit_response_size']===524288,'Map POST uses form-encoded body and separate transport limits');
    unset($GLOBALS['api_routes'][$expected_map_url]);
    delete_option('codela_growth_cost_openmap');
    delete_option('codela_growth_openmap_cursor');
    foreach(array_keys($groups) as $key){delete_option('codela_growth_openmap_cursor_'.$key);}

    check(!$guard::status('openmap')['reason'] && $guard::status('openmap')['limit']===24,'Free source capped');
    check($automation::OPENMAP_ENDPOINT==='https://ovp.dresel.systems/api/interpreter','Use permitted free commercial source');
    check(strpos($query,'(41.015,28.755,41.060,28.820)')!==false,'First query starts in compact urban cell');
    update_option('codela_growth_cost_openmap',['day'=>gmdate('Y-m-d'),'count'=>3,'at'=>time(),'halt'=>'HTTP 502: API durduruldu. Kota, ödeme ve erişim durumunu kontrol edin.'],false);
    check(!$guard::status('openmap')['reason'] && $guard::status('openmap')['count']===3,'Retired endpoint error does not block new endpoint or reset quota');
    delete_option('codela_growth_cost_openmap');
    $map_calls=0;
    $map_request=static function() use (&$map_calls) { ++$map_calls; return ['code'=>502,'body'=>'gateway']; };
    check(is_wp_error($guard::run('openmap',$map_request)),'Free map gateway error reports temporary failure');
    $map_status=$guard::status('openmap');
    check($map_status['count']===1 && $map_status['retry_at']>time() && strpos($map_status['reason'],'HTTP 502')!==false,'Gateway error starts bounded cooldown and charges request budget');
    check(is_wp_error($guard::run('openmap',$map_request)) && $map_calls===1 && is_wp_error($guard::resume('openmap')),'No calls or manual bypass during cooldown');
    $map_state=get_option('codela_growth_cost_openmap'); $map_state['at']=time()-3601; update_option('codela_growth_cost_openmap',$map_state,false);
    check(!$guard::status('openmap')['reason'] && $guard::status('openmap')['count']===1,'Legacy gateway halt expires without resetting daily count');
    $map_state['count']=24; update_option('codela_growth_cost_openmap',$map_state,false);
    check($guard::status('openmap')['reason']!=='' && is_wp_error($guard::run('openmap',$map_request)) && $map_calls===1,'Daily limit still enforced after recovery');
    delete_option('codela_growth_cost_openmap');
    foreach ([new WP_Error('http_request_failed','timeout'), ['code'=>500,'body'=>'error']] as $failure) {
        check(is_wp_error($guard::run('openmap',static function() use ($failure){return $failure;})), 'Map network and 500 temporary');
        $state=get_option('codela_growth_cost_openmap'); $state['at']=time()-3601; update_option('codela_growth_cost_openmap',$state,false);
        check(!$guard::status('openmap')['reason'] && $guard::status('openmap')['count']===1,'Map recovers without resetting budget');
        delete_option('codela_growth_cost_openmap');
    }
    update_option('codela_growth_discovery_lock',time()-7200,false);
    $owner=$guard::claim_discovery('codela_growth_discovery_lock');
    check($owner && !$guard::claim_discovery('codela_growth_discovery_lock'),'Stale lock recovered, active owner exclusive');
    $guard::release_discovery('codela_growth_discovery_lock','wrong');
    check(get_option('codela_growth_discovery_lock')===$owner,'Wrong owner cannot release');
    $guard::release_discovery('codela_growth_discovery_lock',$owner);
    check(!get_option('codela_growth_discovery_lock'),'Owner releases lock');
    $module_front=new $mod(); $module_front->init();
    check(isset($GLOBALS['filters']['codela_brain_manual_module_tasks'],$GLOBALS['filters']['codela_brain_manual_module_action']),'Standalone registers Brain providers');
    $guard::run('openmap',static function(){return ['code'=>429,'body'=>'quota'];});
    check($guard::status('openmap')['reason']!=='' && !$guard::status('openmap')['retry_at'],'Quota response still requires manual review');
    delete_option('codela_growth_cost_openmap');
    check(count($groups)===4 && count($targets::plan($groups))===10,'Four services, weighted rotation');
    check(in_array('İstanbul kadın giyim butiği',$targets::lines($groups['commerce']['queries']),true),'Boutique target');
    $groups['commerce']['enabled']=0;
    check(!in_array('commerce',$targets::plan($groups),true),'Disabled category never scheduled');
    $legacy=$targets::migrate(['queries'=>"İstanbul özel sektör"]);
    check($legacy['web']['queries']==='İstanbul özel sektör' && $legacy['commerce']['queries']==='','Keep custom legacy queries');
    $website='https://firm.test/';
    $source='https://firm.test/iletisim';
    $GLOBALS['html'] = [$website=>'<html><head><title>Firma</title></head><body></body></html>', $source=>'<a href="mailto:info@firm.test">info@firm.test</a>'];
    $review=\Codela\Modules\CustomerAcquisition\SiteReview::class;
    $GLOBALS['site_routes']=[
        'https://redirect.test/' => ['code'=>301,'location'=>'https://www.redirect.test/','body'=>''],
        'https://www.redirect.test/' => ['code'=>200,'type'=>'text/html','body'=>'<a href="/tr/contact-us">Contact</a>'],
        'https://www.redirect.test/tr/contact-us' => ['code'=>200,'type'=>'text/html','body'=>'info@redirect.test'],
        'https://blocked.test/' => ['code'=>301,'location'=>'https://other.test/','body'=>''],
        'https://retry.test/' => ['code'=>503,'body'=>''],
    ];
    check($review::find_contact('https://redirect.test/')['email']==='info@redirect.test','Same-domain HTTPS redirect and actual contact path');
    check(is_wp_error($review::find_contact('https://blocked.test/')),'Cross-domain redirect denied');
    check($review::temporary($review::find_contact('https://retry.test/')),'Transient site failure classified');
    unset($GLOBALS['site_routes']);
    $store_retry=\Codela\Modules\CustomerAcquisition\Store::class;
    check($store_retry::research_add('retry.test','Test','commerce','https://retry.test/','queued'),'Retry candidate queued');
    $rid=hash('sha256','retry.test');
    for($i=1;$i<=3;$i++){
        check($store_retry::research_add('retry.test','Test','commerce','https://retry.test/','retry'),'Retry saved');
        $rows=$store_retry::research(); check($rows[$rid]['retry_attempts']===$i && (bool)$rows[$rid]['queued']===($i<3),'Bounded attempts');
        if($i<3){check($rows[$rid]['retry_at']>time(),'Backoff scheduled');$rows[$rid]['retry_at']=time()-1;update_option('codela_growth_research',$rows,false);}
    }
    $store_retry::research_remove($rid);
    check(count($review::inspect($website,$source,'info@firm.test'))===2,'Expected observed metadata only');
    check(is_wp_error($review::inspect($website,$source,'sales@firm.test')),'Unapproved role');
    check(is_wp_error($review::inspect($website,$source,'contact@firm.test')),'Absent source email');
    check(is_wp_error($review::inspect($website,'https://other.test/','info@firm.test')),'Cross-domain source');
    check(!$review::url('https://127.0.0.1/'),'IP target denied');
    $profile=static fn($count,$url='https://firm.test/')=>'<script type="application/ld+json">'.json_encode(['@type'=>'Organization','url'=>$url,'numberOfEmployees'=>$count]).'</script>';
    check($review::company_fit($profile(['minValue'=>250]),$website)==='excluded','First-party published large employee count');
    check($review::company_fit($profile(['maxValue'=>45]),$website)==='small','Published small enterprise signal');
    check($review::company_fit($profile(1000,'https://unrelated.test/'),$website)==='unknown','Third-party organization is not target evidence');
    check($review::company_fit('<p>Big brand</p>',$website)==='unknown','Unknown is not a large company');
    $GLOBALS['site_routes']=['https://large.test/'=>['code'=>200,'type'=>'text/html','body'=>$profile(500,'https://large.test/')]];
    $fit_error=$review::find_contact('https://large.test/',true);
    check(is_wp_error($fit_error) && $fit_error->get_error_code()==='customer-acquisition_target_excluded','Large company excluded before contact lookup');
    unset($GLOBALS['site_routes']);
    check($store_retry::research_add('metro-tr.com','Test','web','https://metro-tr.com/','queued'),'Legacy target retained');
    $store_retry::research_prune();
    $excluded_id=hash('sha256','metro-tr.com');
    check($store_retry::research()[$excluded_id]['reason']===$store_retry::research_reason('excluded') && !$store_retry::research_pending($automation::defaults()['targets']),'Excluded record retained but never queued');
    $store_retry::research_remove($excluded_id);
    check(count($review::service_findings('<a href="/urunler">Ürünler</a>','commerce'))===1,'Observable catalog without cart link');
    check(!$review::service_findings('<a href="/urunler">Ürünler</a><a href="/sepet">Sepet</a>','commerce'),'Cart link prevents absence claim');
    check(!$review::service_findings('<p>bayilik</p>','software'),'Unverified internal process not asserted');
    check($review::specific($review::service_findings('<a href="/bayilik">Bayilik</a>','software')),'Public workflow signal');

    $GLOBALS['html'][$website]='<head><title>Firma</title><meta name="viewport" content="width=device-width"><meta name="description" content="Firma"></head>';
    check(is_wp_error($review::inspect($website,$source,'info@firm.test')),'No unsupported finding');
    $draft=$automation::draft(['Observed'],[],['name'=>'Codela','registration'=>'','address'=>'','email'=>'','website'=>'']);
    check(strpos($draft['body'],'Codela')!==false,'Draft allowed with optional sender data');
    $wpdb = new FakeDb();
    $wpdb->row=(object)['id'=>1,'company'=>'Firma','domain'=>'firm.test','email'=>'info@firm.test','website'=>$website,'source_url'=>$source,'basis'=>'Verified eligibility','checked_at'=>time(),'findings'=>'Observed','subject'=>'Subject','body'=>'Body','reply_to'=>'reply@sender.test','status'=>'pending'];
    $GLOBALS['active']=true; $GLOBALS['allowed']=true; $GLOBALS['ajax']=true; $GLOBALS['mail_result']=true; $GLOBALS['sent']=[];
    $_SERVER['REQUEST_METHOD']='POST'; $_POST['action']='codela_brain_inline_action';
    $module=new \Codela\Modules\CustomerAcquisition\Module();
    $task=$module->tasks([],10)[0]; $payload=$task['actions'][0]['payload'];
    check(count($GLOBALS['sent'])===0,'Preparation does not send');
    $GLOBALS['allowed']=false;
    check(is_wp_error($module->action(null,'customer-acquisition_send',$payload)),'Administrator required');
    $GLOBALS['allowed']=true; $GLOBALS['ajax']=false;
    check(is_wp_error($module->action(null,'customer-acquisition_send',$payload)),'AJAX required');
    $GLOBALS['ajax']=true; $GLOBALS['active']=false;
    check(is_wp_error($module->action(null,'customer-acquisition_send',$payload)),'Active module required');
    $GLOBALS['active']=true;
    $bad=$payload; $bad['revision']='tampered';
    check(is_wp_error($module->action(null,'customer-acquisition_send',$bad)),'Stale revision blocked');
    check(count($GLOBALS['sent'])===0,'Invalid calls must not send');
    update_option('codela_growth_identity',['email'=>'reply@sender.test'],false);
    check(is_wp_error($module->action(null,'customer-acquisition_send',$payload)) && !$GLOBALS['sent'],'Unverified SMTP blocked before send');
    update_option('codela_growth_identity',['email'=>'reply@sender.test'],false);
    $GLOBALS['allowed']=false;
    check(!$guard::confirm_smtp(true),'Only admin may attest SMTP cost');
    $GLOBALS['allowed']=true;
    check($guard::confirm_smtp(true) && $guard::smtp_included(),'Admin attests existing included SMTP');
    update_option('codela_growth_identity',['email'=>'changed@sender.test'],false);
    check(!$guard::smtp_included(),'Changed sender requires fresh confirmation');
    update_option('codela_growth_identity',['email'=>'reply@sender.test'],false);
    check($guard::confirm_smtp(false) && !$guard::smtp_included(),'Revocation stops SMTP');
    check($guard::confirm_smtp(true),'Reconfirm existing mail service');
    check(count($GLOBALS['sent'])===0,'Cost confirmation never sends');
    check(is_array($module->action(null,'customer-acquisition_send',$payload)),'Approved submission accepted');
    check($wpdb->row->status==='accepted' && count($GLOBALS['sent'])===1,'One atomic send');
    check(is_wp_error($module->action(null,'customer-acquisition_send',$payload)) && count($GLOBALS['sent'])===1,'Replay blocked');
    $wpdb->row->status='pending'; $GLOBALS['mail_result']=false;
    $payload=$module->tasks([],10)[0]['actions'][0]['payload'];
    check(is_wp_error($module->action(null,'customer-acquisition_send',$payload)) && $wpdb->row->status==='uncertain','Uncertain result locked');
    check(is_wp_error($module->action(null,'customer-acquisition_send',$payload)) && count($GLOBALS['sent'])===2,'No retry after uncertainty');
    check(\Codela\Modules\CustomerAcquisition\Inbox::opted_out('Lütfen mail atmayın.'),'Opt-out detected');
    check(!\Codela\Modules\CustomerAcquisition\Inbox::opted_out('Teklif iletebilir misiniz?'),'Positive inquiry not suppressed');
    // Unified save: unrelated fields survive, failed validation schedules nothing,
    // and saving preferences never approves or sends a message.
    delete_option('codela_growth_cost_smtp'); // Isolate form tests from the preceding uncertain-send lock.
    $save = new \ReflectionMethod($module, 'persist_preferences');
    $defaults = \Codela\Modules\CustomerAcquisition\Automation::defaults();
    $_POST = ['operation'=>'save','ai_provider'=>'local','discovery_provider'=>'openmap','batch'=>'2','services'=>['Custom service']];
    foreach ($defaults['targets'] as $key=>$target) {
        $_POST['target_enabled_'.$key]='1';
        $_POST['target_weight_'.$key]=(string)$target['weight'];
        $_POST['target_queries_'.$key]=['Custom '.$key];
    }
    $GLOBALS['scheduled']=[];
    $sent_before=count($GLOBALS['sent']);
    check(!is_wp_error($save->invoke($module)), 'Save compact form');
    $saved=get_option('codela_growth_discovery');
    check($saved['services']==='Custom service' && $saved['targets']['web']['queries']==='Custom web', 'Preserve collapsed advanced fields');
    check(!get_option('codela_growth_sending_enabled') && !get_option('codela_growth_inbox_enabled') && !$saved['enabled'], 'Unchecked switches save off');
    $_POST['sending_enabled']='1';
    $before=$GLOBALS['options'];
    check(is_wp_error($save->invoke($module)) && $before===$GLOBALS['options'] && !$GLOBALS['scheduled'], 'Reject sending without cost attestation and restore all settings');
    $_POST['smtp_included']='1';
    $_POST['operation']='start';
    check(!is_wp_error($save->invoke($module)), 'Save and discover uses same validation');
    check(isset($GLOBALS['scheduled']['codela_growth_discover_now']) && get_option('codela_growth_sending_enabled')===1, 'Discovery queued after successful save');
    check(count($GLOBALS['sent'])===$sent_before, 'Preferences never send');
    $_POST['inbox_enabled']='1';
    $before=$GLOBALS['options']; $scheduled=$GLOBALS['scheduled'];
    check(is_wp_error($save->invoke($module)) && $before===$GLOBALS['options'] && $scheduled===$GLOBALS['scheduled'], 'Invalid inbox leaves complete form unchanged');
    $_POST=[];
    try { $module->save_preferences(); check(false,'Nonce must be checked'); } catch (\RuntimeException $e) { check($e->getMessage()==='nonce','Unified nonce required'); }
    $GLOBALS['allowed']=false;
    try { $module->save_preferences(); check(false,'Admin required'); } catch (\RuntimeException $e) { check($e->getMessage()==='forbidden','Unified administrator permission required'); }
    $GLOBALS['allowed']=true;

    // Render the real views, including the empty Brain list and optional controls.
    delete_option('codela_growth_discovery_lock');
    unset($GLOBALS['scheduled']['codela_growth_discover_now']);
    update_option('codela_growth_last_discovery',['time'=>1700000000,'message'=>'2 yeni taslak, 1 inceleme fırsatı; hiçbir ileti gönderilmedi.'],false);
    ob_start(); require __DIR__.'/../private-modules/customer-acquisition/views/settings.php'; $settings_html=ob_get_clean();
    check(strpos($settings_html,'form="cdl-growth-discover-now"')!==false && strpos($settings_html,'id="cdl-growth-discover-now"')!==false && strpos($settings_html,'name="action" value="codela_growth_run"')!==false,'Manual discovery uses its own authenticated POST form');
    check(strpos($settings_html,'Son keşif')!==false && strpos($settings_html,'2 yeni taslak, 1 inceleme fırsatı')!==false,'Last discovery result visible');
    $GLOBALS['scheduled']['codela_growth_discover_now']=time()+1;
    ob_start(); require __DIR__.'/../private-modules/customer-acquisition/views/settings.php'; $queued_html=ob_get_clean();
    check(strpos($queued_html,'Keşif sırada')!==false && strpos($queued_html,'form="cdl-growth-discover-now" disabled')!==false,'Queued discovery prevents repeat submission');
    unset($GLOBALS['scheduled']['codela_growth_discover_now']);
    update_option('codela_growth_discovery_lock',time(),false);
    ob_start(); require __DIR__.'/../private-modules/customer-acquisition/views/settings.php'; $busy_html=ob_get_clean();
    check(strpos($busy_html,'Keşif kilidi etkin')!==false && strpos($busy_html,'form="cdl-growth-discover-now" disabled')!==false,'Active discovery lock prevents repeat submission');
    delete_option('codela_growth_discovery_lock');
    check(strpos($settings_html,'<nav')===false && strpos($settings_html,'name="action" value="codela_growth_preferences"')!==false,'One settings page without navigation tabs');
    check(strpos($settings_html,'codela_growth_prepare')===false && strpos($settings_html,'codela_growth_edit_draft')===false,'Company operations absent from settings');
    $prepare_candidate=new \ReflectionMethod($automation,'prepare_candidate');
    $store=\Codela\Modules\CustomerAcquisition\Store::class;
    $candidate=['website'=>'https://candidate.test/?ref=private-token','sector'=>'İstanbul','service'=>'web'];
    $GLOBALS['html'][$candidate['website']]='<html><head><title>Private person</title></head><body>person@candidate.test</body></html>';
    check($prepare_candidate->invoke(null,$candidate,$automation::defaults())==='research','Map candidate without corporate role address remains visible as research');
    $test_research_id=hash('sha256','candidate.test');
    $research_row=$store::research()[$test_research_id];
    check($research_row['name']==='candidate.test' && $research_row['website']==='https://candidate.test/' && $research_row['reason']==='Kurumsal e-posta doğrulanamadı' && !isset($research_row['email']),'Research keeps origin and fixed reason only');
    check($prepare_candidate->invoke(null,$candidate,$automation::defaults())===false && count($store::research())===1,'Research duplicates do not inflate new count');
    $GLOBALS['existing_growth_domain']=1;
    check($prepare_candidate->invoke(null,['website'=>'https://archived.test/','sector'=>'İstanbul','service'=>'web'],$automation::defaults())===false && count($store::research())===1,'Existing or suppressed domains never reappear as research');
    unset($GLOBALS['existing_growth_domain']);
    check(count($GLOBALS['sent'])===$sent_before,'Research never sends messages');
    ob_start(); require __DIR__.'/../private-modules/customer-acquisition/views/manage.php'; $companies_html=ob_get_clean();
    check(str_contains($companies_html,'candidate.test') && str_contains($companies_html,'Kurumsal e-posta doğrulanamadı') && !str_contains($companies_html,'private-token') && !str_contains($companies_html,'person@candidate.test'),'Brain list renders research outcome without unverified private data');
    $_GET=['growth_research'=>$test_research_id];
    ob_start(); require __DIR__.'/../private-modules/customer-acquisition/views/manage.php'; $research_html=ob_get_clean();
    $_GET=[];
    check(str_contains($research_html,'Kurumsal e-posta doğrulanamadı') && str_contains($research_html,'https://candidate.test/') && !str_contains($research_html,'private-token'),'Research detail shows reason and safe site origin');
    $store::research_remove($test_research_id);

    // Replay the last successful legacy slot without rewinding normal rotation.
    $map_config=$automation::defaults(); $map_config['enabled']=1; $map_config['batch']=2;
    update_option('codela_growth_discovery',$map_config,false);
    $first_entry=$automation::openmap_plan($map_config['targets'])[0];
    $first_cursor='codela_growth_openmap_cursor_'.$first_entry['service'];
    update_option('codela_growth_openmap_cursor',1,false);
    update_option($first_cursor,1,false);
    delete_option('codela_growth_openmap_replay_done');
    delete_option('codela_growth_cost_openmap');
    $first_url=$automation::OPENMAP_ENDPOINT;
    $first_query=$automation::openmap_query($first_entry['filters'][0],0);
    $GLOBALS['api_routes'][$first_url]=$map_response(json_encode(['elements'=>[
        ['tags'=>['website'=>'https://queue-one.test/?private=token']],
        ['tags'=>['website'=>'https://queue-two.test/']],
        ['tags'=>['website'=>'https://queue-three.test/']],
    ]]));
    $GLOBALS['api_calls']=[];
    $automation::tick();
    check(count($GLOBALS['api_calls'])===1 && $GLOBALS['api_calls'][0][0]===$first_url,'Historical successful query replayed once');
    parse_str($GLOBALS['api_calls'][0][1]['body'] ?? '',$replay_form);
    check($replay_form===['data'=>$first_query],'Replay retains its original bounded query in the POST body');
    check(get_option('codela_growth_openmap_cursor')===1 && get_option($first_cursor)===1 && get_option('codela_growth_openmap_replay_done')===1,'Replay preserves original cursor');
    check(count($store::research())===3 && count($store::research_pending($map_config['targets']))===1,'All map candidates persist before bounded review');
    check(str_contains(get_option('codela_growth_last_discovery')['message'],'3 yeni aday kaydedildi, 2 incelendi') && str_contains(get_option('codela_growth_last_discovery')['message'],'1 sırada'),'Separate durable discovery and review counters');
    check(!str_contains(json_encode($store::research()),'private=token'),'Queue persists only site origin');
    update_option('codela_growth_cost_openmap',['day'=>gmdate('Y-m-d'),'count'=>24,'at'=>time()],false);
    $automation::tick();
    check(count($GLOBALS['api_calls'])===1 && count($store::research())===3 && !$store::research_pending($map_config['targets']),'Queued review completes without map requests even when daily cap reached');
    check($guard::status('openmap')['count']===24 && count($GLOBALS['sent'])===$sent_before,'Review preserves daily quota and never sends');
    foreach(array_keys($store::research()) as $queued_id){$store::research_remove($queued_id);}
    delete_option('codela_growth_cost_openmap');
    update_option('codela_growth_openmap_cursor',0,false);
    update_option($first_cursor,0,false);
    $GLOBALS['api_routes'][$first_url]=$map_response('<html>runtime error: server overloaded</html>','text/html');
    $GLOBALS['api_calls']=[];
    $automation::tick();
    check(count($GLOBALS['api_calls'])===1 && $guard::status('openmap')['count']===1 && get_option('codela_growth_openmap_retry_at')>time(),'HTTP 200 HTML errors trigger bounded cooldown');
    check(get_option('codela_growth_openmap_cursor')===1 && get_option($first_cursor)===1,'Failed slot rotates instead of permanently blocking discovery');
    $automation::tick();
    check(count($GLOBALS['api_calls'])===1 && $guard::status('openmap')['count']===1,'Cooldown blocks repeated manual or scheduled source calls');
    unset($GLOBALS['api_routes'][$first_url]);
    delete_option('codela_growth_openmap_retry_at');
    delete_option('codela_growth_cost_openmap');
    delete_option('codela_growth_openmap_cursor');
    delete_option('codela_growth_openmap_replay_done');
    delete_option($first_cursor);
    check(strpos($companies_html,'codela_growth_prepare')!==false && strpos($companies_html,'codela_growth_research')!==false,'Brain owns companies and research');
    check(strpos($settings_html,'class="cdl-list-item cdl-settings-popup-trigger"')!==false && strpos($settings_html,'aria-controls="cdl-growth-source-modal"')!==false,'Connections use shared full-row popup trigger');
    check(strpos($settings_html,'>Düzenle</button>')===false,'No wide edit button in connection row');
    check((bool) preg_match('/id="cdl-growth-feed"[^>]*\bhidden\b/', $settings_html),'Unused feed fields initially hidden');
    $shared_css=file_get_contents(__DIR__.'/../codela-commerce-toolkit/admin/assets/admin.css');
    check(strpos($shared_css,'[data-cdl-shared-dialog] [data-cdl-dialog-choice-value][hidden]')!==false,'Shared hidden dialog choice beats flex utilities');
    check(strpos($settings_html,'data-cdl-shared-dialog')!==false && strpos($settings_html,'<details')===false,'Settings use shared modal instead of accordions');
    check(strpos($settings_html,'name="target_enabled_web"')!==false && strpos($settings_html,'codela-switch')!==false,'Service switches use shared styling');
    check(strpos($companies_html,'cdl-record-panel')!==false && strpos($companies_html,'cdl-record-search')!==false,'Brain uses shared record list');
    $wpdb->row->status='pending'; $wpdb->row->score=50;
    $_GET=['growth_id'=>'1'];
    ob_start(); require __DIR__.'/../private-modules/customer-acquisition/views/manage.php'; $populated_html=ob_get_clean();
    $_GET=[];
    check(strpos($populated_html,'codela_growth_edit_draft')!==false && strpos($populated_html,'name="revision"')!==false,'Brain preserves revision-bound draft editing');
    foreach ([$settings_html,$companies_html,$populated_html] as $html) {
        preg_match_all('/<\/?form\b[^>]*>/i',$html,$tags); $depth=0;
        foreach ($tags[0] as $tag) { $depth+=str_starts_with($tag,'</') ? -1 : 1; check($depth>=0 && $depth<=1,'No nested or unbalanced forms'); }
        check($depth===0,'Every form closed');
        preg_match_all('/\bid="([^"]+)"/',$html,$ids);
        check(count($ids[1])===count(array_unique($ids[1])),'Unique field IDs');
    }
    // Synthetic fixtures only; no real company data or network requests.
    $dot = \Codela\Modules\CustomerAcquisition\DotImport::class;
    $saved_research = get_option('codela_growth_research', []);
    update_option('codela_growth_research', [], false);
    $GLOBALS['allowed'] = true;
    $GLOBALS['active'] = true;
    unset($GLOBALS['existing_growth_domain']);
    $fixture = ['name'=>'Fixture A','website'=>'https://www.fixture-a.test/','service'=>'web','finding'=>'Synthetic finding','evidence_url'=>'https://fixture-a.test/evidence','approval_ref'=>'fixture-approval-a'];
    $fixture2 = array_merge($fixture, ['name'=>'Fixture B','website'=>'https://fixture-b.test/','approval_ref'=>'fixture-approval-b']);
    $invalid = array_merge($fixture, ['evidence_url'=>'javascript:alert(1)']);
    $missing = array_merge($fixture, ['approval_ref'=>'']);
    $json = json_encode([$fixture,$fixture2,$invalid,$missing]);
    $before_api = count($GLOBALS['api_calls']);
    $before_mail = count($GLOBALS['sent']);
    $preview = $dot::preview($json);
    check(array_column($preview,'state') === ['new','new','invalid','invalid'], 'Dot preview validates links and approval references');
    check(!$store::research(), 'Dot preview never writes candidates');
    $token = $dot::token($preview);
    check(is_wp_error($dot::commit($preview,['0'],$token,false)), 'Dot requires explicit confirmation');
    check(is_wp_error($dot::commit($preview,['2'],$token,true)), 'Dot rejects invalid selection');
    check(is_wp_error($dot::commit($preview,['0'],'wrong-token',true)), 'Dot rejects invalid nonce');
    $GLOBALS['allowed'] = false;
    check(is_wp_error($dot::preview($json)) && is_wp_error($dot::commit($preview,['0'],$token,true)), 'Dot rejects unauthorized users');
    $GLOBALS['allowed'] = true;
    $result = $dot::commit($preview,['0'],$token,true);
    check(!is_wp_error($result) && $result['added'] === 1 && count($store::research()) === 1, 'Only explicitly selected candidate saved');
    $id = hash('sha256','fixture-a.test');
    $candidate = $store::research()[$id];
    check($candidate['dot_approved'] && !$candidate['queued'] && $candidate['approved_by'] === 7 && $candidate['approval_ref'] === 'fixture-approval-a', 'Dot approval isolated from draft or mail approval');
    check(!$store::research_pending($automation::config()['targets'],true), 'Dot excluded from automated review queue');
    $again = $dot::preview(json_encode([array_merge($fixture,['website'=>'https://fixture-a.test/path']),$fixture2]));
    check(array_column($again,'state') === ['duplicate','new'], 'Normalize domain and classify existing candidate');
    $replay = $dot::commit($preview,['0'],$token,true);
    check(!is_wp_error($replay) && $replay['added'] === 0 && count($store::research()) === 1, 'Replayed commit is idempotent');
    check($store::research_has_domain('fixture-a.test',true), 'Dot candidate protected from automated preparation');
    $_GET = ['growth_research'=>$id];
    ob_start(); require __DIR__.'/../private-modules/customer-acquisition/views/manage.php'; $dot_html=ob_get_clean();
    $_GET = [];
    check(str_contains($dot_html,'Kanıt bağlantısı') && str_contains($dot_html,'https://fixture-a.test/evidence') && str_contains($dot_html,'Dot · Aday'), 'Brain candidate detail includes evidence');
    check(str_contains($companies_html,'Onaylı adayları aktar'), 'Native Brain import entry');
    check(count($GLOBALS['api_calls']) === $before_api && count($GLOBALS['sent']) === $before_mail, 'Dot import makes no paid API or mail calls');
    update_option('codela_growth_research', $saved_research, false);
    echo "Growth approval, evidence, compact settings and Brain tests passed.\n";
}
