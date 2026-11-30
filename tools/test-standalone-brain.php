<?php
// Standalone pure routing checks; run: php tools/test-standalone-brain.php
define( 'ABSPATH', __DIR__ . '/' );
define( 'OBJECT', 'OBJECT' );
function add_action(...$args) {}
function get_option($key,$default=[]) { return $GLOBALS['brain_settings'] ?? $default; }
function home_url($path='/') { return 'https://example.test/sub' . $path; }
function admin_url($path='') { return 'https://example.test/sub/wp-admin/' . $path; }
function add_query_arg($args,$url) { return $url.'?'.http_build_query($args); }
function wp_parse_url($url,$component=-1) { return parse_url($url,$component); }
function untrailingslashit($value) { return rtrim($value,'/'); }
function get_page_by_path(...$args) { return $GLOBALS['brain_collision'] ?? null; }
function current_user_can($capability) { return $capability==='manage_options' && !empty($GLOBALS['brain_admin']); }
function wp_get_referer() { return $GLOBALS['brain_referer'] ?? false; }
function wp_unslash($value) { return $value; }
function check($ok,$message) { if (!$ok) { throw new RuntimeException($message); } }
require __DIR__.'/../codela-commerce-toolkit/includes/standalone-brain.php';
check(!codela_brain_shell_enabled(),'Default off');
$GLOBALS['brain_settings']=['standalone_brain_enabled'=>1];
check(codela_brain_shell_enabled(),'Explicit opt in');
check(codela_brain_shell_matches_path('/sub/brain/'),'Exact subdirectory route');
check(!codela_brain_shell_matches_path('/brain/'),'Wrong subdirectory rejected');
check(!codela_brain_shell_matches_path('/sub/brain/other'),'Subpath rejected');
check(codela_brain_shell_path_available(),'Free route');
$GLOBALS['brain_collision']=(object)['ID'=>1];
check(!codela_brain_shell_path_available(),'Existing content protected');
$base=admin_url('admin.php');
$brain=$base.'?page=codela-commerce-toolkit&view=brain&tab=helpdesk&_wpnonce=test';
check(codela_brain_shell_map_url($brain)==='https://example.test/sub/brain/?page=codela-commerce-toolkit&view=brain&tab=helpdesk&_wpnonce=test','Brain link and nonce preserved');
foreach ([
    $base.'?page=codela-commerce-toolkit&view=settings',
    $base.'?page=codela-commerce-toolkit&view=modules',
    $base.'?page=codela-commerce-toolkit&view=brain&tab=debug-log',
    admin_url('admin-post.php').'?action=example',
    admin_url('admin-ajax.php').'?action=example',
    'https://evil.test/sub/wp-admin/admin.php?page=codela-commerce-toolkit&view=brain',
    'https://example.test.evil.test/sub/wp-admin/admin.php?page=codela-commerce-toolkit&view=brain',
] as $url) { check(codela_brain_shell_map_url($url)===$url,'Do not rewrite '.$url); }
unset($GLOBALS['brain_collision']);
$GLOBALS['brain_admin']=true;
$GLOBALS['brain_referer']='/sub/brain/?page=codela-commerce-toolkit';
check(codela_brain_shell_post_redirect($brain)===codela_brain_shell_map_url($brain),'Relative WordPress form referrer returns to Brain');
$GLOBALS['brain_referer']='https://evil.test/sub/brain/';
check(codela_brain_shell_post_redirect($brain)===$brain,'External referrer not mapped');
$GLOBALS['brain_referer']='//evil.test/sub/brain/';
check(codela_brain_shell_post_redirect($brain)===$brain,'Protocol-relative external referrer not mapped');
$GLOBALS['brain_admin']=false;
$GLOBALS['brain_referer']='/sub/brain/';
check(codela_brain_shell_post_redirect($brain)===$brain,'Non-admin referrer not mapped');
$_SERVER['REQUEST_URI']='/sub/brain/';
$wp=(object)['matched_rule'=>'','query_vars'=>[]];
codela_brain_shell_prepare_request($wp);
check($wp->query_vars===['error'=>'404'],'Plain permalink reserves exact unused Brain route');
$wp=(object)['matched_rule'=>'','query_vars'=>['page'=>'codela-commerce-toolkit']];
codela_brain_shell_prepare_request($wp);
check($wp->query_vars===['error'=>'404'],'Brain query remains independent of public WP page query');
$wp=(object)['matched_rule'=>'custom-brain-rule','query_vars'=>['pagename'=>'brain']];
codela_brain_shell_prepare_request($wp);
check($wp->query_vars===['pagename'=>'brain'],'Existing rewrite untouched');
$wp=(object)['matched_rule'=>'','query_vars'=>['page_id'=>12]];
codela_brain_shell_prepare_request($wp);
check($wp->query_vars===['page_id'=>12],'Explicit content query untouched');
$GLOBALS['brain_collision']=(object)['ID'=>1];
$wp=(object)['matched_rule'=>'','query_vars'=>[]];
codela_brain_shell_prepare_request($wp);
check($wp->query_vars===[],'Existing content prevents route reservation');
echo "Standalone Brain routing checks passed.\n";
