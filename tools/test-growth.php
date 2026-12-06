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
    $mod=\Codela\Modules\CustomerAcquisition\Module::class;
    check(!method_exists($mod,'set_external_mode') && !method_exists($mod,'run_discovery'),'Legacy entry points deleted');
    $GLOBALS['public_contact']=['email'=>'hello@site.test','street'=>'Public street','district'=>'Public district'];
    update_option('blogname','Codela',false);
    check($mod::identity()['email']==='hello@site.test' && $mod::identity()['name']==='Codela' && $mod::identity()['registration']==='','Use shared public contact, registration optional');
    update_option('codela_growth_identity',['email'=>'override@site.test','name'=>''],false);
    check($mod::identity()['email']==='override@site.test' && $mod::identity()['name']==='Codela','Nonempty overrides only');
    delete_option('codela_growth_identity');
    unset($GLOBALS['public_contact']);
    $guard=\Codela\Modules\CustomerAcquisition\CostGuard::class;
    foreach(['openmap','places','gemini','pagespeed','imap','openai','feed'] as $retired) {
        check(is_wp_error($guard::run($retired,static function(){throw new \RuntimeException('Must not call');})),'Retired network provider blocked: '.$retired);
    }
    check($guard::status('smtp')['reason']!=='','Unverified mail charges blocked');
    update_option('codela_growth_discovery_lock',time()-7200,false);
    $owner=$guard::claim_discovery('codela_growth_discovery_lock');
    check($owner && !$guard::claim_discovery('codela_growth_discovery_lock'),'Stale lock recovered, active owner exclusive');
    $guard::release_discovery('codela_growth_discovery_lock','wrong');
    check(get_option('codela_growth_discovery_lock')===$owner,'Wrong owner cannot release');
    $guard::release_discovery('codela_growth_discovery_lock',$owner);
    check(!get_option('codela_growth_discovery_lock'),'Owner releases lock');
    $module_front=new $mod(); $module_front->init();
    check(isset($GLOBALS['filters']['codela_brain_manual_module_tasks'],$GLOBALS['filters']['codela_brain_manual_module_action']),'Standalone registers Brain providers');
    $website='https://firm.test/';
    $source='https://firm.test/iletisim';
    $review=\Codela\Modules\CustomerAcquisition\SiteReview::class;
    check(!$review::url('https://127.0.0.1/'),'IP target denied');
    check($review::corporate_email('info@firm.test',$website) && !$review::corporate_email('person@firm.test',$website) && !$review::corporate_email('info@other.test',$website),'Only same-domain role addresses allowed');
    $targets=\Codela\Modules\CustomerAcquisition\Targets::class;
    check(count($targets::catalog())===4 && $targets::excluded_domain('shop.metro-tr.com') && !$targets::excluded_domain('notmetro-tr.com'),'Service labels and exact exclusion boundaries');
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
    delete_option('codela_growth_cost_smtp');
    $GLOBALS['scheduled']=[];
    $sent_before=count($GLOBALS['sent']);
    $_POST=[];
    try { $module->save_sending(); check(false,'Nonce must be checked'); } catch (\RuntimeException $e) { check($e->getMessage()==='nonce','Unified nonce required'); }
    $GLOBALS['allowed']=false;
    try { $module->save_sending(); check(false,'Admin required'); } catch (\RuntimeException $e) { check($e->getMessage()==='forbidden','Unified administrator permission required'); }
    $GLOBALS['allowed']=true;
    ob_start(); require __DIR__.'/../private-modules/customer-acquisition/views/settings.php'; $settings_html=ob_get_clean();
    check(str_contains($settings_html,'name="action" value="codela_growth_sending"') && str_contains($settings_html,'name="sending_enabled"'),'Mail-only settings');
    foreach (['codela_growth_external_mode','Eski keşif ayarlarına dön','codela_growth_run','codela_growth_preferences','name="ai_provider"','name="inbox_enabled"','name="discovery_enabled"','name="smtp_included"'] as $removed) {
        check(!str_contains($settings_html,$removed),'Retired settings absent: '.$removed);
    }
    check(!str_contains($settings_html,'<nav') && str_contains($settings_html,'codela-switch'),'Single settings screen with shared switch');

    $store=\Codela\Modules\CustomerAcquisition\Store::class;
    $test_research_id=hash('sha256','candidate.test');
    update_option('codela_growth_research',[$test_research_id=>['name'=>'candidate.test','sector'=>'İstanbul','service'=>'web','website'=>'https://candidate.test/','reason'=>'Kurumsal e-posta doğrulanamadı','queued'=>false,'at'=>time()]],false);
    check(count($GLOBALS['sent'])===$sent_before,'Research never sends messages');
    ob_start(); require __DIR__.'/../private-modules/customer-acquisition/views/manage.php'; $companies_html=ob_get_clean();
    check(str_contains($companies_html,'candidate.test') && str_contains($companies_html,'Kurumsal e-posta doğrulanamadı') && !str_contains($companies_html,'private-token') && !str_contains($companies_html,'person@candidate.test'),'Brain list renders research outcome without unverified private data');
    $_GET=['growth_research'=>$test_research_id];
    ob_start(); require __DIR__.'/../private-modules/customer-acquisition/views/manage.php'; $research_html=ob_get_clean();
    $_GET=[];
    check(str_contains($research_html,'Kurumsal e-posta doğrulanamadı') && str_contains($research_html,'https://candidate.test/') && !str_contains($research_html,'private-token'),'Research detail shows reason and safe site origin');
    $store::research_remove($test_research_id);

    $map_config=['enabled'=>1,'provider'=>'openmap'];
    update_option('codela_growth_discovery',$map_config,false);
    update_option('codela_growth_external_only',0,false);
    $GLOBALS['scheduled']=['codela_growth_discover'=>time()+60,'codela_growth_discover_now'=>time()+60,'codela_growth_poll_inbox'=>time()+60];
    $GLOBALS['api_calls']=[];
    $mod::clear_retired_jobs();
    check(!$GLOBALS['scheduled'] && !$GLOBALS['api_calls'] && count($GLOBALS['sent'])===$sent_before,'Legacy jobs retired without outbound calls');
    check(get_option('codela_growth_discovery')===$map_config,'Stored legacy configuration left inert');
    check(!str_contains($companies_html,'codela_growth_prepare') && !str_contains($companies_html,'codela_growth_run') && str_contains($research_html,'codela_growth_research'),'Brain retains existing research without legacy draft creation');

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
    check(!$candidate['queued'], 'Dot candidate never queued for automatic review');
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
