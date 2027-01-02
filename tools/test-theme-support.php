<?php
/** Execute the production schema, updater hooks and rendered theme hub at isolated boundaries. */
define( 'ABSPATH', '/tmp/codela-unit-wp/' ); define( 'CODELA_PLUGIN_DIR', dirname( __DIR__ ) . '/codela-commerce-toolkit/' );
define( 'CODELA_VERSION', '1.2.0' ); define( 'WC_VERSION', '9.0' ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'MINUTE_IN_SECONDS', 60 );
$wp_version = '6.5'; $hooks = []; $options = []; $caps = []; $nonce_ok = false; $multisite = false; $requests = 0; $transients = []; $response = null;
function apply_filters($key,$value,...$args){foreach($GLOBALS['hooks'][$key]??[] as $fn){$value=$fn($value,...$args);}return $value;} function is_admin(){return true;} function wp_json_encode($v){return json_encode($v);} function disabled($v){if($v)echo "disabled";}
function add_action($key,$callback,...$rest){$GLOBALS['hooks'][$key][]=$callback;}
function do_action($key,...$args){foreach($GLOBALS['hooks'][$key]??[] as $fn){$fn(...$args);}}
function add_filter($key,$callback,...$rest){$GLOBALS['hooks'][$key][]=$callback;}
function __($s,...$args){return $s;} function esc_html__($s,...$args){return $s;} function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);} function esc_html_e($s,...$args){echo esc_html($s);}
function current_user_can($cap){return !empty($GLOBALS['caps'][$cap]);} function wp_die($msg,...$args){throw new RuntimeException($msg);} function check_admin_referer(...$args){if(!$GLOBALS['nonce_ok'])throw new RuntimeException('nonce');} function is_multisite(){return $GLOBALS['multisite'];}
function get_option($k,$default=false){return $GLOBALS['options'][$k]??$default;}function update_option($k,$v,...$args){$GLOBALS['options'][$k]=$v;return true;}
function get_site_transient($k){return $GLOBALS['transients'][$k]??false;}function set_site_transient($k,$v,$ttl){$GLOBALS['transients'][$k]=$v;$GLOBALS['last_ttl']=$ttl;}
function wp_safe_remote_get(...$args){++$GLOBALS['requests'];return $GLOBALS['response'];}function wp_remote_retrieve_response_code($r){return $r['code']??0;}function wp_remote_retrieve_body($r){return $r['body']??'';}
class WP_Error{} function is_wp_error($v){return $v instanceof WP_Error;}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));} function sanitize_text_field($v){return trim(strip_tags((string)$v));}function sanitize_textarea_field($v){return sanitize_text_field($v);}function wp_unslash($v){return stripslashes((string)$v);} function absint($v){return abs((int)$v);}function sanitize_hex_color($v){return preg_match('/^#[a-f0-9]{6}$/i',$v)?$v:null;}function esc_url_raw($v,...$args){return $v;}
function plugins_url($path,$base=null){return '/wp-content/plugins/codela-commerce-toolkit/'.ltrim($path,'/');}
function codela_agency_demo_screen(){echo '<section id="codela-agency-demo" data-demo-action="codela_theme_agency_demo"></section>';}

function sanitize_html_class($value){return preg_replace('/[^a-zA-Z0-9_-]/','',(string)$value);}
function get_template(){return $GLOBALS['active_template']??'codela-storefront';}function admin_url($p){return '/wp-admin/'.$p;}function home_url($p){return 'https://store.test'.$p;}function wp_nonce_field(...$args){echo '<input name="_wpnonce" value="test" type="hidden">';}function submit_button($label='Save'){echo '<button>'.esc_html($label).'</button>';}function checked($v){if($v)echo 'checked="checked"';}function selected($a,$b){if((string)$a===(string)$b)echo 'selected';}function wp_date($f,$ts){return date($f,$ts);}function wp_get_nav_menus(){return [];}
function wp_get_theme($slug){return new class{function exists(){return $GLOBALS['theme_installed']??true;}function get($k){return $k==='TextDomain'?'codela-storefront':'0.1.141';}function get_stylesheet_directory(){return $GLOBALS['theme_root'];}};}
function expect($v,$message){if(!$v)throw new RuntimeException($message);}
function wp_parse_url($v,$part=-1){return parse_url($v,$part);} function sanitize_email($v){return filter_var($v,FILTER_SANITIZE_EMAIL);}
require CODELA_PLUGIN_DIR.'includes/public-contact.php';
require CODELA_PLUGIN_DIR.'includes/theme-support.php';
require CODELA_PLUGIN_DIR.'includes/site-templates.php';
// Theme discovery requires a real, local installation (active is not required).
expect(codela_theme_is_installed(),'Installed Storefront is discoverable');
$theme_installed=false;
expect(!codela_theme_is_installed(),'Missing Storefront is never discoverable');
$theme_installed=true;
$_SERVER['REQUEST_METHOD']='POST';
function denied($op){try{codela_theme_authorize($op);return false;}catch(RuntimeException $e){return true;}}
expect(denied('install'),'Anonymous cannot install');$caps=['manage_options'=>true];$nonce_ok=true;expect(denied('update'),'Updating requires update_themes');$caps['update_themes']=true;$nonce_ok=false;expect(denied('update'),'Nonce required');$nonce_ok=true;$_SERVER['REQUEST_METHOD']='GET';expect(denied('update'),'GET cannot mutate');$_SERVER['REQUEST_METHOD']='POST';expect(!denied('update'),'Authorized POST accepted');expect(denied('install'),'Uninstalled theme cannot be installed from the plugin even by a privileged user');$theme_installed=false;expect(denied('save')&&denied('update'),'Direct theme management fails if the theme is absent');$theme_installed=true;$multisite=true;expect(denied('update'),'Custom site updater excluded on multisite');$multisite=false;
$release=['theme'=>'codela-storefront','version'=>'0.1.142','sha256'=>str_repeat('a',64),'package'=>CODELA_THEME_PACKAGE_URL.'v0.1.142/codela-storefront-0.1.142.zip','requires'=>['wordpress'=>'6.5','php'=>'8.0','woocommerce'=>'9.0','codela'=>'1.2.0'],'changes'=>['Native WordPress update']];
expect(codela_theme_manifest_valid($release),'Valid stable feed');
expect(codela_theme_manifest_valid($release+['woocommerce_optional'=>true]),'Explicit optional commerce metadata accepted');
expect(!codela_theme_manifest_valid($release+['woocommerce_optional'=>'true']),'Optional commerce metadata must be a real boolean');foreach(['package'=>'https://evil.test/a.zip','sha256'=>'bad','version'=>['1.0'],'requires'=>['wordpress'=>'6.5'],'changes'=>[[]]] as $key=>$value){expect(!codela_theme_manifest_valid(array_replace($release,[$key=>$value])),'Reject malformed '.$key);}
$response=['code'=>200,'body'=>json_encode($release)];expect(codela_theme_remote_package()===$release,'Release fetched');codela_theme_remote_package();expect($requests===1,'Repeat checks are cached');expect($last_ttl===12*3600,'12-hour successful cache');$transients=[];$response=['code'=>503];expect(codela_theme_remote_package()===null,'Failure is not reported as a current version');expect($last_ttl===15*60,'Bounded failure retry');$transients=[];$response=['code'=>200,'body'=>json_encode($release)];
$update=$hooks['update_themes_codela.dev'][0];$info=$update(false,['UpdateURI'=>'https://codela.dev/codela-storefront'],'codela-storefront');expect($info['package']===$release['package'],'Native WordPress gets package');expect($update('untouched',[],'another-theme')==='untouched','Other themes untouched');$wp_version='6.4';$info=$update(false,['UpdateURI'=>'https://codela.dev/codela-storefront'],'codela-storefront');expect($info['package']==='','Incompatible releases cannot install');$wp_version='6.5';
$theme_root=sys_get_temp_dir().'/codela-theme-schema-'.bin2hex(random_bytes(4));mkdir($theme_root.'/config',0777,true);
$schema=['schema_version'=>1,'settings_api'=>'1.1.0','sections'=>[['id'=>'appearance','label'=>'Appearance','fields'=>[['id'=>'accent_color','type'=>'color','default'=>'#720eec','label'=>'Accent']]],['id'=>'header','label'=>'Header','fields'=>[['id'=>'mobile_dock_enabled','type'=>'checkbox','default'=>true,'label'=>'Dock','description'=>'Show mobile navigation without changing other settings.']]],['id'=>'footer','label'=>'Footer','fields'=>[['id'=>'footer_text','type'=>'text','label'=>'Note','maxlength'=>100]]]]];
file_put_contents($theme_root.'/config/settings.json',json_encode($schema));
try{
 expect(count(codela_theme_settings_sections())===3,'Declared appearance groups loaded');
 $options['codela_theme_settings']=['brand'=>'old','menu_id'=>4,'homepage_mode'=>'sections'];
 expect(codela_theme_save_appearance(['accent_color'=>'#ABCDEF','mobile_dock_enabled'=>'0','footer_text'=>'safe <b>note</b>']),'Valid full form saves');
 expect(codela_theme_settings()===['accent_color'=>'#abcdef','mobile_dock_enabled'=>false,'footer_text'=>'safe note'],'Single clean source removes retired options');
 $before=codela_theme_settings();expect(!codela_theme_save_appearance(['accent_color'=>'red','mobile_dock_enabled'=>'1']),'Invalid color rejected');expect($before===codela_theme_settings(),'Invalid form is atomic');
 expect(!codela_theme_save_appearance(['accent_color'=>'#abcdef','mobile_dock_enabled'=>['1']]),'Malformed checkbox rejected');
 if(getenv('STOREFRONT_GOOGLE_SOURCE')){require getenv('STOREFRONT_GOOGLE_SOURCE');$options['codela_sf_google_client_id']='fixture.apps.googleusercontent.com';$options['codela_sf_google_client_secret']='secret-not-rendered';}
 $current_tab='theme';ob_start();include CODELA_PLUGIN_DIR.'admin/views/partials/settings-theme.php';$html=ob_get_clean();
 expect(!str_contains($html,'nav-menus.php?action=locations')&&!str_contains($html,'options-reading.php'),'No redundant WordPress links');
 expect(!str_contains($html,'operation" value="save"'),'Template screen has no appearance form');
 expect(str_contains($html,'id="codela-theme-updates"')&&str_contains($html,'id="codela-theme-demo"'),'Version row and shared installer render on template page');
 expect(str_contains($html,'data-theme-operation="check"')&&str_contains($html,'data-theme-operation="update"'),'In-place version controls remain');
 expect(str_contains($html,'data-theme-install-panel')&&substr_count($html,'class="cdl-theme-template-card')===2,'Two visual cards share one installer');
 expect(str_contains($html,'starter-agency.svg')&&str_contains($html,'starter-commerce.svg'),'Starter previews remain');
expect(str_contains($html,'data-preset-reset="agency"')&&str_contains($html,'data-preset-reset="commerce"')&&str_contains($html,'id="cdl-preset-reset-dialog"'),'Both starter cards share one guarded reset inventory dialog');
expect(substr_count($html,'data-template-preview')===2,'Virtual template previews remain independent of the installer');
 expect(!str_contains($html,'Codela Storefront</h3>'),'No repeated theme title');
 $current_tab='theme-appearance';ob_start();include CODELA_PLUGIN_DIR.'admin/views/partials/settings-theme.php';$appearance_html=ob_get_clean();
 expect(substr_count($appearance_html,'operation" value="save"')===1,'Appearance has one settings form');
 expect(str_contains($appearance_html,'class="cdl-theme-sections"')&&str_contains($appearance_html,'screen-reader-text cdl-theme-help'),'Appearance help and fields remain');
 expect(!str_contains($appearance_html,'cdl-theme-template-grid'),'Appearance has no template gallery');
 $current_tab='theme-general';ob_start();include CODELA_PLUGIN_DIR.'admin/views/partials/settings-theme.php';$general_html=ob_get_clean();
 expect(!str_contains($general_html,'cdl-theme-template-grid')&&!str_contains($general_html,'theme_values[footer_text]'),'General never owns appearance settings');
 expect(str_contains($general_html,'codela_public_contact[phone]')&&!str_contains($appearance_html,'codela_public_contact[phone]')&&!str_contains($html,'codela_public_contact[phone]'),'Public contact belongs only to Theme General');
 expect(!str_contains(file_get_contents(CODELA_PLUGIN_DIR.'admin/views/partials/settings-genel.php'),'codela_public_contact['),'Plugin General must not render public contact inputs');
 $options['codela_public_contact']=['phone'=>'+905551234567','email'=>'old@example.com','street'=>'Stored street'];
 $before_theme=codela_theme_settings();
 expect(codela_theme_save_appearance([],'general',['email'=>'new@example.com']),'Contact-only General form saves');
 expect(codela_public_contact()['email']==='new@example.com'&&codela_public_contact()['phone']==='+905551234567'&&codela_public_contact()['street']==='Stored street','Existing option and hidden fields preserved');
 expect(codela_theme_settings()===$before_theme,'Contact-only save leaves appearance settings unchanged');
 $before_contact=codela_public_contact();
 expect(!codela_theme_save_appearance([],'appearance',['email'=>'other@example.com'])&&!codela_theme_save_appearance([],'general',['phone'=>['bad']])&&codela_public_contact()===$before_contact,'Wrong scope and malformed values cannot change contact');
 $current_tab='theme-integrations';ob_start();include CODELA_PLUGIN_DIR.'admin/views/partials/settings-theme.php';$integrations_html=ob_get_clean();
 expect(!str_contains($integrations_html,'cdl-theme-template-grid')&&!str_contains($integrations_html,'class="cdl-theme-sections"'),'Connections is a separate screen');
 $current_tab='theme';

 if(getenv('RENDER_THEME_SETTINGS'))file_put_contents(getenv('RENDER_THEME_SETTINGS'),'<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>input,select,textarea{box-sizing:border-box}</style></head><body><div class="codela-wrap cdl-settings-wrap"><div class="cdl-settings-layout"><aside class="cdl-settings-sidebar"></aside><div class="cdl-settings-content">'.$appearance_html.'</div></div></div></body></html>');

 if(getenv('RENDER_THEME_INTEGRATIONS'))file_put_contents(getenv('RENDER_THEME_INTEGRATIONS'),'<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><div class="codela-wrap cdl-settings-wrap"><div class="cdl-settings-layout"><aside class="cdl-settings-sidebar"></aside><div class="cdl-settings-content">'.$integrations_html.'</div></div></div></body></html>');
 // Every operational state must retain the native action boundary after the redesign.
 $render_hub=static function(){ob_start();include CODELA_PLUGIN_DIR.'admin/views/partials/settings-theme.php';return ob_get_clean();};
 $caps=['manage_options'=>true];$limited=$render_hub();
 expect(!str_contains($limited,'name="operation" value="check"')&&!str_contains($limited,'name="operation" value="update"'),'Read-only administrators cannot gain updater actions through the new card');
 $caps=['manage_options'=>true,'update_themes'=>true,'install_themes'=>true,'switch_themes'=>true];
 $active_template='other-theme';$inactive=$render_hub();
 expect(str_contains($inactive,'name="operation" value="activate"')&&!str_contains($inactive,'id="sf-google-settings"'),'Installed inactive theme offers activation without rendering active integrations');
 $theme_installed=false;$missing=$render_hub();
 expect(trim($missing)==='','Theme settings are not rendered when Storefront is missing');
 $theme_installed=true;$active_template='codela-storefront';$multisite=true;$network=$render_hub();
 expect(!str_contains($network,'name="operation" value="update"')&&!str_contains($network,'name="operation" value="install"'),'Multisite retains native network management');$multisite=false;
 $transients=[];$response=['code'=>503];$unavailable=$render_hub();
 expect(str_contains($unavailable,'Sürüm bilgisi alınamadı.')&&!str_contains($unavailable,'Tema güncel.'),'Unavailable release is never presented as up to date');
 $transients=[];$response=['code'=>200,'body'=>json_encode($release)];
 if(getenv('RENDER_THEME_REPEATER')){
  $repeater=codela_theme_field_schema(['id'=>'slides','label'=>'Slides','type'=>'repeater','max_items'=>3,'fields'=>[['id'=>'title','label'=>'Slide title','type'=>'text','description'=>'A title for this slide.']]]);
  ob_start();codela_theme_render_fields([$repeater],[]);file_put_contents(getenv('RENDER_THEME_REPEATER'),ob_get_clean());
 }
 // Shared settings migration only runs once per missing field; future template selections cannot overwrite it.
 $migration_schema=[
  'schema_version'=>1,'sections'=>[
   ['id'=>'presentation','label'=>'Presentation','fields'=>[
    ['id'=>'menu_design','type'=>'select','label'=>'Menu','default'=>'standard','options'=>['standard'=>'Standard','editorial'=>'Editorial']],
    ['id'=>'account_design','type'=>'select','label'=>'Account','default'=>'standard','options'=>['standard'=>'Standard','editorial'=>'Editorial']],
   ]],
   ['id'=>'account','label'=>'Account','fields'=>[
    ['id'=>'account_projects_enabled','type'=>'checkbox','label'=>'Projects','default'=>false],
   ]],
  ],
 ];
 file_put_contents($theme_root.'/config/settings.json',json_encode($migration_schema));
 $options['codela_theme_settings']=[
  'site_experience'=>'agency','agency_menu_design'=>'standard','agency_account_design'=>'editorial',
  'commerce_menu_design'=>'editorial','commerce_account_design'=>'standard',
 ];
 $options['codela_client_portal_enabled']='auto';
 codela_theme_migrate_shared_settings();
 $shared=codela_theme_settings();
 expect($shared['menu_design']==='standard'&&$shared['account_design']==='editorial','Migration takes current Agency styles');
 expect($shared['account_projects_enabled']===true,'Agency auto portal maps to shared projects enabled');
 $options['codela_theme_settings']['site_experience']='commerce';
 codela_theme_migrate_shared_settings();
 $shared=codela_theme_settings();
 expect($shared['menu_design']==='standard'&&$shared['account_design']==='editorial'&&$shared['account_projects_enabled']===true,
  'Switching to Commerce does not mutate shared styles or projects');
 $options['codela_theme_settings']['account_projects_enabled']=false;
 codela_theme_migrate_shared_settings();
 expect(codela_theme_settings()['account_projects_enabled']===false,'Explicit off survives another migration pass');
 $options['codela_theme_settings']=['site_experience'=>'commerce','commerce_menu_design'=>'editorial','commerce_account_design'=>'standard'];
 $options['codela_client_portal_enabled']='auto';
 codela_theme_migrate_shared_settings();
 expect(codela_theme_settings()['account_projects_enabled']===false,'Commerce migration keeps Projects opt-in');
 expect(codela_theme_settings()['menu_design']==='editorial','Commerce migration preserves active menu style');
 $migration_schema['sections'][]=['id'=>'site_experience','label'=>'Site','fields'=>[['id'=>'site_experience','type'=>'select','label'=>'Site','default'=>'commerce','options'=>['commerce'=>'Commerce','agency'=>'Agency']]]];
 file_put_contents($theme_root.'/config/settings.json',json_encode($migration_schema));
 expect(codela_theme_save_appearance(['site_experience'=>'agency'],'general'),'General scope saves only common site settings');
 expect(codela_theme_settings()['menu_design']==='editorial'&&codela_theme_settings()['account_projects_enabled']===false,'General save preserves appearance and project settings');
 expect(codela_theme_save_appearance(['menu_design'=>'standard','account_design'=>'editorial','account_projects_enabled'=>'1'],'appearance'),'Appearance scope saves');
 expect(codela_theme_settings()['site_experience']==='agency','Appearance cannot reset site experience');
 $before=codela_theme_settings();expect(!codela_theme_save_appearance(['site_experience'=>'invalid'],'general')&&$before===codela_theme_settings(),'Invalid scoped save is atomic');

 // Regrouped theme schema must not break migrations for sites upgrading directly from old versions.
 $migration_schema['sections'][0]['id']='appearance';
 file_put_contents($theme_root.'/config/settings.json',json_encode($migration_schema));
 $options['codela_theme_settings']=['site_experience'=>'agency','agency_menu_design'=>'editorial','agency_account_design'=>'standard'];
 codela_theme_migrate_shared_settings();
 $regrouped=codela_theme_settings();
 expect($regrouped['menu_design']==='editorial'&&$regrouped['account_design']==='standard'&&$regrouped['account_projects_enabled']===true,
  'Shared migration resolves fields independently of group IDs');

}finally{unlink($theme_root.'/config/settings.json');rmdir($theme_root.'/config');rmdir($theme_root);}
echo "Native ownership, atomic settings, rendered hub, release cache and updater integration passed.\n";


// Panel entry uses the existing cache; Brain never performs network IO itself.
$transients['codela_storefront_release']=['manifest'=>$release,'checked_at'=>time()];
$caps=['manage_options'=>true,'update_themes'=>true];
$before=$requests; codela_theme_check_from_panel();
expect($requests===$before,'Panel reuses the release cache');
$tasks=codela_theme_update_brain_tasks();
expect(count($tasks)===1 && $tasks[0]['actions'][0]['payload']['url']===codela_theme_admin_url('updates'),'Brain offers review of a newer theme');
expect($requests===$before,'Brain rendering has zero external requests');
$transients['codela_storefront_release']['manifest']['version']='0.1.141';
$transients['codela_storefront_release']['manifest']['package']=CODELA_THEME_PACKAGE_URL.'v0.1.141/codela-storefront-0.1.141.zip';
expect(codela_theme_update_brain_tasks()===[],'Installed version has no update task');
$caps=[];expect(codela_theme_update_brain_tasks()===[],'No privileged task for users without update permission');
echo "Theme update Brain cache, action URL, current version and capability passed.\n";

// Optional integrations are rendered only for a capable administrator.
$integration_calls=0;add_action('codela_theme_settings_integrations',function()use(&$integration_calls){$integration_calls++;});
$caps=[];codela_theme_render_integrations();expect($integration_calls===0,'Integrations remain admin-only');
$caps=['manage_options'=>true];ob_start();codela_theme_render_integrations();ob_end_clean();expect($integration_calls===1,'Active theme integration shares the existing panel');


// Formerly effective theme color moves once; later Vitrin edits remain authoritative.
require CODELA_PLUGIN_DIR.'includes/store-appearance.php';
$options['codela_theme_settings']=['accent_color'=>'#123456'];
$options['codela_store_appearance_settings']=['accent_color'=>'#abcdef'];
$caps=['manage_options'=>true];
$hooks['admin_init'][1]();
expect(\Codela\Includes\StoreAppearance::get_accent_color()==='#123456','Preserve existing effective theme accent');
\Codela\Includes\StoreAppearance::save_settings(['accent_color'=>'#654321']);
$hooks['admin_init'][1]();
expect(\Codela\Includes\StoreAppearance::get_accent_color()==='#654321','Vitrin edits are not overwritten by retired theme values');
echo "Single shared color migration and subsequent editing passed.\n";

