<?php
/** Standalone agency-client-portal permission and lifecycle contract. */
declare(strict_types=1);
define( 'ABSPATH', __DIR__ . '/../' );
define( 'CODELA_PLUGIN_DIR', __DIR__ . '/../codela-commerce-toolkit/' );
$GLOBALS['options'] = [];
$GLOBALS['theme'] = 'codela-storefront';
$GLOBALS['role'] = 'customer';
$GLOBALS['user'] = 11;
$GLOBALS['project_rows'] = [
    100 => (object) [ 'ID' => 100, 'post_type' => 'cdl_client_project', 'post_status' => 'publish', 'post_title' => 'Alpha' ],
    200 => (object) [ 'ID' => 200, 'post_type' => 'cdl_client_project', 'post_status' => 'publish', 'post_title' => 'Beta' ],
    300 => (object) [ 'ID' => 300, 'post_type' => 'cdl_client_project', 'post_status' => 'draft', 'post_title' => 'Secret' ],
    400 => (object) [ 'ID' => 400, 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Not project' ],
];
$GLOBALS['meta'] = [
    100 => [ '_cdl_portal_customer' => 11, '_cdl_portal_phase' => 'development', '_cdl_portal_percent' => 68 ],
    200 => [ '_cdl_portal_customer' => 22, '_cdl_portal_percent' => 135 ],
    300 => [ '_cdl_portal_customer' => 11 ],
];
function add_action(...$args): void {}
function add_filter(...$args): void {}
function get_option(string $key, $fallback = null) { return $GLOBALS['options'][$key] ?? $fallback; }
function get_template(): string { return $GLOBALS['theme']; }
function wp_get_theme(): object { return (object) []; }
function current_user_can(string $cap): bool { return $GLOBALS['role'] === 'admin' && $cap === 'manage_options'; }
function get_current_user_id(): int { return (int) $GLOBALS['user']; }
function get_post(int $id) { return $GLOBALS['project_rows'][$id] ?? null; }
function get_post_meta(int $id, string $key, bool $single = true) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function get_posts(array $args): array {
    return array_values(array_filter($GLOBALS['project_rows'], static function($p) use ($args) {
        if ($p->post_type !== $args['post_type'] || $p->post_status !== $args['post_status']) return false;
        $wanted = $args['meta_query'][0]['value'] ?? null;
        if (is_array($wanted)) {
            if (!in_array(get_post_meta($p->ID,$args['meta_query'][0]['key']),$wanted,true)) return false;
        } elseif ($wanted !== null && (int) get_post_meta($p->ID,'_cdl_portal_customer') !== (int) $wanted) return false;
        return true;
    }));
}
function sanitize_text_field($v): string { return trim(strip_tags($v)); }
function sanitize_textarea_field($v): string { return trim(strip_tags($v)); }
function sanitize_email($v): string { return filter_var($v,FILTER_SANITIZE_EMAIL); }
function is_email($v): bool { return (bool)filter_var($v,FILTER_VALIDATE_EMAIL); }
function wp_slash($v) { return $v; }
function is_wp_error($v): bool { return false; }
function wp_insert_post($args,$error=false): int {
    $id=500+count($GLOBALS['project_rows']);
    $GLOBALS['project_rows'][$id]=(object)(['ID'=>$id]+$args);
    $GLOBALS['meta'][$id]=$args['meta_input']??[];
    return $id;
}
function wp_delete_post($id,$force=false) { unset($GLOBALS['project_rows'][$id],$GLOBALS['meta'][$id]); return true; }
require __DIR__ . '/../codela-commerce-toolkit/includes/client-portal/bootstrap.php';

function expect(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
use function Codela\ClientPortal\enabled;
use function Codela\ClientPortal\can_view;
use function Codela\ClientPortal\percent;
use function Codela\ClientPortal\phase;
use function Codela\ClientPortal\project_list;
use function Codela\ClientPortal\menu_items;

expect(!enabled(), 'Other sites must stay off by default.');
$GLOBALS['options']['codela_theme_settings'] = [ 'site_experience' => 'agency' ];
expect(enabled(), 'Existing Agency experience stays enabled before migration.');
expect(can_view(100), 'Assigned customer should see project.');
expect(!can_view(200), 'A customer must not see another customer project.');
expect(!can_view(300), 'Draft projects must never be exposed.');
expect(!can_view(400), 'Nonproject IDs must never be exposed.');
expect(count(project_list()) === 1, 'Project list must not disclose another customer.');
expect(phase(100) === 'development', 'The saved phase should be read.');
expect(percent(200) === 100, 'Percent must be clamped.');
expect(array_key_exists('projelerim', menu_items([ 'dashboard' => 'Overview' ])), 'Portal menu should exist.');

$GLOBALS['user'] = 22;
expect(!can_view(100) && can_view(200), 'Switching customers must change scope.');
$GLOBALS['user'] = 0;
expect(!can_view(100), 'Guest cannot access project.');
$GLOBALS['role'] = 'admin'; $GLOBALS['user'] = 1;
expect(can_view(100) && can_view(200), 'Admin can inspect published projects.');
expect(!can_view(300), 'Admin portal view must not display drafts.');

$GLOBALS['options']['codela_client_portal_enabled'] = 'off';
expect(!enabled(), 'Explicit off takes priority over agency mode.');
expect(!can_view(100), 'Portal disabled must deny data.');
expect(!array_key_exists('projelerim', menu_items([ 'dashboard' => 'Overview' ])), 'Disabled portal must not alter Woo menu.');
$GLOBALS['options']['codela_client_portal_enabled'] = 'on';
$GLOBALS['theme'] = 'another-theme';
expect(enabled(), 'Legacy explicit opt-in works independent of theme.');
$GLOBALS['theme'] = 'codela-storefront';
$GLOBALS['options']['codela_theme_settings']['account_projects_enabled'] = false;
expect(!enabled(), 'Shared off toggle must override legacy on.');
$GLOBALS['options']['codela_theme_settings']['account_projects_enabled'] = true;
expect(enabled(), 'Shared projects setting enables the account module.');
$GLOBALS['options']['codela_theme_settings']['site_experience'] = 'commerce';
expect(enabled(), 'Switching to commerce must not change the shared projects setting.');
$GLOBALS['options']['codela_theme_settings']['site_experience'] = 'agency';
expect(enabled(), 'Switching back must not reset the shared projects setting.');
$GLOBALS['options']['codela_theme_settings']['account_projects_enabled'] = false;
expect(!enabled(), 'Shared off also hides Projects in Agency.');

$quote=\Codela\ClientPortal\store_public_quote('Guest Studio','test@example.com','Web Tasarım: 12.000 TL');
expect($quote>0,'Validated guest request must persist with portal disabled');
expect(get_post($quote)->post_type==='cdl_client_request','Existing request storage reused');
expect(get_post_meta($quote,'_cdl_portal_kind',true)==='quote','Quote not confused with customer brief');
expect(get_post_meta($quote,'_cdl_portal_customer',true)===0,'No automatic account assignment');
expect(\Codela\ClientPortal\store_public_quote('Guest Studio','invalid','scope')===0,'Invalid contact rejected');
$GLOBALS['options']['codela_theme_settings']['account_projects_enabled'] = true;
$GLOBALS['user'] = 11; $GLOBALS['role'] = 'customer';
$brief=\Codela\ClientPortal\store_project_quote('Customer Studio','contact@example.com','Web Tasarım: 12.000 TL');
expect($brief>0 && get_post_meta($brief,'_cdl_portal_kind',true)==='brief','Signed-in project uses customer brief lifecycle');
expect(get_post_meta($brief,'_cdl_portal_customer',true)===11,'Server session owns the brief');
expect(count(\Codela\ClientPortal\customer_briefs())===1,'New request appears in own portal');
expect(\Codela\ClientPortal\can_view_brief($brief),'Owner can open own brief');
$GLOBALS['user']=22;
expect(count(\Codela\ClientPortal\customer_briefs())===0,'Other customers cannot see the brief');
expect(!\Codela\ClientPortal\can_view_brief($brief),'Other customers cannot open brief by ID');
$GLOBALS['user']=0;
$guest=\Codela\ClientPortal\store_project_quote('Guest','guest@example.com','Web Tasarım');
expect($guest>0 && get_post_meta($guest,'_cdl_portal_customer',true)===0,'Guest stays unassigned');
expect(\Codela\ClientPortal\customer_briefs()===[],'Guests cannot list unassigned records');
// The overview uses Woo's filtered routes, including its nonce-bearing logout.
function wc_get_account_menu_items(): array { return $GLOBALS['portal_test_menu']; }
function wc_get_account_endpoint_url( $endpoint ): string { return '/account/' . $endpoint . ( 'customer-logout' === $endpoint ? '?_wpnonce=test' : '' ); }
function esc_url( $value ): string { return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $value ): string { return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }
require_once __DIR__ . '/../codela-commerce-toolkit/includes/client-portal/front.php';
$GLOBALS['portal_test_menu'] = [ 'dashboard' => 'Overview', 'edit-account' => 'Account', 'guvenlik' => 'Security', 'customer-logout' => 'Logout' ];
ob_start();
\Codela\ClientPortal\render_account_actions();
$actions = ob_get_clean();
expect(strpos($actions, 'Hesap ayarları') < strpos($actions, 'Hızlı giriş'), 'Profile precedes sign-in settings.');
expect(strpos($actions, 'Hızlı giriş') < strpos($actions, 'Çıkış yap'), 'Logout is last.');
expect(strpos($actions, '/account/guvenlik') !== false, 'Native security endpoint is reused.');
expect(strpos($actions, '/account/customer-logout?_wpnonce=test') !== false, 'Native logout URL is preserved.');
unset($GLOBALS['portal_test_menu']['guvenlik']);
ob_start();
\Codela\ClientPortal\render_account_actions();
$actions = ob_get_clean();
expect(strpos($actions, '/account/guvenlik') === false, 'Unavailable security endpoint is not invented.');
function get_userdata($id) { return $id === 11 ? (object)['display_name'=>'Test customer', 'user_email'=>'test@example.com'] : false; }
function __($value,$domain=''): string { return $value; }
function codela_get_brain_tab_url($tab,$args=[]): string { return '/wp-admin/admin.php?'.http_build_query(['page'=>'codela-commerce-toolkit','view'=>'brain','tab'=>$tab]+$args); }
expect(\Codela\ClientPortal\brain_tasks(100)===[],'Guests cannot access administrative Brain requests');
$GLOBALS['role']='admin'; $GLOBALS['user']=1;
$pending=\Codela\ClientPortal\brain_tasks(100);
expect($pending[0]['category']==='projects','Portal tasks use project category, not generic System');
expect(\Codela\ClientPortal\record_customer_name('cdl_client_request',$brief)==='Test customer','Customer identity survives Brain and detail routes');
expect(count($pending)===3,'Guest quotes and signed-in brief enter the same Brain inbox');
foreach ($pending as $task) { expect(strpos($task['actions'][0]['payload']['url'],'tab=client-portal')!==false && strpos($task['actions'][0]['payload']['url'],'portal_id=')!==false,'Brain opens shared portal record rather than WP post editor'); }
expect(\Codela\ClientPortal\valid_record('cdl_client_request',$brief),'Existing request is editable in its own record route');
expect(!\Codela\ClientPortal\valid_record('cdl_client_project',$brief),'Cross-type record IDs are rejected');
expect(!\Codela\ClientPortal\valid_record('cdl_client_project',300),'Draft project cannot be opened in record route');
$GLOBALS['meta'][$brief]['_cdl_portal_request_status']='done';
expect(count(\Codela\ClientPortal\brain_tasks(100))===2,'Completed request leaves Brain inbox without deleting its record');
expect(\Codela\ClientPortal\can_view_request($brief),'Admin may inspect the request');
$GLOBALS['role']='customer'; $GLOBALS['user']=22;
expect(!\Codela\ClientPortal\can_view_request($brief),'Other customer cannot read request conversations');
expect(\Codela\ClientPortal\request_messages($brief)===[],'No message data crosses customer boundaries');
$GLOBALS['user']=11;
expect(\Codela\ClientPortal\can_view_request($brief),'Brief owner can read request conversation');
expect(\Codela\ClientPortal\add_request_message($brief,'No reply after closure')===0,'Completed request cannot receive a reply');
expect(get_post($brief)!==null,'Completed request remains in the portal database');
echo "Codela Client Portal permission contracts: passed\n";

// Render the real admin list/detail for focused browser acceptance, when requested.
{
    function absint($value): int { return abs((int)$value); }
    function sanitize_key($value): string { return preg_replace('/[^a-z0-9_\-]/','',strtolower($value)); }
    function esc_attr($value): string { return esc_html((string)$value); }
    function esc_attr__($value,$domain=''): string { return esc_attr(__($value,$domain)); }
    function esc_textarea($value): string { return esc_html((string)$value); }
    function wp_unslash($value) { return $value; }
    function admin_url($path): string { return '/wp-admin/'.$path; }
    function codela_record_avatar_html(...$args): string { return '<span class="cdl-record-avatar">T</span>'; }
    function codela_record_time_label($time): string { return 'Bugün'; }
    function get_post_time(...$args): int { return time(); }
    function wp_kses_post($value): string { return $value; }
    function wp_nonce_field(...$args): void {}
    function selected($a,$b,$echo=true): string { return $a===$b?' selected':''; }
    class WP_Query {
        public $posts; public $max_num_pages=2;
        public function __construct($args) { $this->posts=get_posts($args); }
    }
    $GLOBALS['role']='admin';
    foreach($GLOBALS['project_rows'] as $row) { $row->post_parent=$row->post_parent??0; $row->post_content=$row->post_content??''; }
    $dir=getenv('PORTAL_RENDER_DIR');
    foreach(['list'=>['portal_type'=>'cdl_client_request'], 'detail'=>['portal_type'=>'cdl_client_request','portal_id'=>$brief], 'project'=>['portal_type'=>'cdl_client_project','portal_id'=>100], 'new'=>['portal_type'=>'cdl_client_delivery','portal_new'=>1,'portal_project'=>100]] as $name=>$query) {
        $_GET=$query;ob_start();\Codela\ClientPortal\admin_home();$html=ob_get_clean();
        expect(strpos($html,'cdl-portal-tabs')!==false,'Record tabs render for '.$name);
        if ($name==='list') { expect(strpos($html,'data-cdl-record-panel="portal-cdl_client_request"')!==false,'List uses shared partial-search panel');expect(strpos($html,'portal_id=')!==false,'Each request has a detail URL'); }
        if ($name==='detail') { expect(strpos($html,'name="portal_id" value="'.$brief.'"')!==false,'Detail opens exact selected record'); }
        if ($name==='project') { expect(strpos($html,'portal_project=100')!==false,'New delivery carries project context'); }
        if ($name==='new') { expect(strpos($html,'value="100" selected')!==false,'New delivery selects the originating project'); }
        if ($dir) { file_put_contents($dir.'/'.$name.'.html',$html); }
    }
}

$router=file_get_contents(CODELA_PLUGIN_DIR.'admin/class-admin.php');
foreach(['portal_type','portal_id','portal_new','portal_status','portal_search','portal_project'] as $key) { expect(strpos($router,"'".$key."'")!==false,'AJAX router preserves '.$key); }
echo "Portal list/detail/new delivery render and routing contracts: passed\n";

// Optional observers may fail after the authoritative request has been saved.
function codela_log(...$args) {
    if (!empty($GLOBALS['portal_fail_log'])) { throw new RuntimeException('Synthetic log failure'); }
}
function get_post_field($field,$id) { return get_post($id)->$field ?? 0; }
function codela_webhooks_dispatch(...$args) {
    $GLOBALS['portal_dispatch_count'] = ($GLOBALS['portal_dispatch_count'] ?? 0) + 1;
    if (!empty($GLOBALS['portal_fail_dispatch'])) { throw new RuntimeException('Synthetic Canvas failure'); }
}
$GLOBALS['role']='customer'; $GLOBALS['user']=11;
$GLOBALS['portal_fail_log']=true;
$GLOBALS['portal_fail_dispatch']=true;
$before=count($GLOBALS['project_rows']);
$accepted=\Codela\ClientPortal\store_project_quote('Failure fixture','fixture@example.com','Web Tasarım');
expect($accepted>0 && count($GLOBALS['project_rows'])===$before+1,'Observer failure cannot lose or duplicate a persisted project');
expect(get_post_meta($accepted,'_cdl_portal_customer',true)===11,'Observer failure preserves authenticated ownership');
expect(\Codela\ClientPortal\can_view_brief($accepted),'Persisted request remains visible');
expect($GLOBALS['portal_dispatch_count']>0,'Logging failure does not prevent Canvas dispatch attempt');
echo "Project observer failure contract: passed\n";

