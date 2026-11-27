<?php
// Focused regression checks run without a WordPress database or external requests.
define('ABSPATH', __DIR__ . '/');
function sanitize_key($s) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($s)); }
function sanitize_text_field($s) { return trim(strip_tags($s)); }
function sanitize_textarea_field($s) { return sanitize_text_field($s); }
function absint($n) { return abs((int) $n); }
function esc_url_raw($s) { return $s; }
function wp_check_invalid_utf8($s, $strip = false) { return $s; }
function wp_generate_uuid4() { return 'fixture-uuid'; }
function esc_html__($s, $domain = '') { return $s; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function delete_option($key) { unset($GLOBALS['options'][$key]); return true; }
function update_option($key, $value) {
    if (!empty($GLOBALS['reject_option_writes'])) return false;
    $GLOBALS['options'][$key] = $value;
    return true;
}
function codela_is_module_disabled($slug) { return $slug === 'broken'; }
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }

$root = dirname(__DIR__) . '/codela-commerce-toolkit/';
require $root . 'modules/webhooks/includes/class-canvas-state.php';
require $root . 'modules/webhooks/includes/class-canvas-ajax-controller.php';
require $root . 'core/class-module-registry.php';

$external = [
    'id' => 'first', 'type' => 'action_external', 'enabled' => 0,
    'url' => 'https://example.com/webhook', 'retry_max_attempts' => 4,
    'retry_backoff_seconds' => 90, 'timeout_seconds' => 999,
    'custom_headers' => [
        ['key' => 'X-Store', 'value' => 'demo'],
        ['key' => 'X-Codela-Signature', 'value' => 'must-not-override'],
        ['key' => 'invalid key', 'value' => 'invalid'],
    ],
];
$state = ['nodes' => [
    $external,
    array_merge($external, ['id' => 'second', 'enabled' => 1, 'retry_max_attempts' => 999]),
    ['id' => 'custom', 'type' => 'action_custom', 'enabled' => 1, 'note' => 'keep'],
    ['id' => 'invalid', 'type' => 'not_allowed'],
], 'edges' => [
    ['id' => 'edge', 'from' => 'first', 'to' => 'second'],
    ['id' => 'invalid-edge', 'from' => 'first', 'to' => 'missing'],
]];
$types = ['action_external', 'action_custom'];
$definitions = [['type' => 'action_custom', 'requires_pro' => true, 'fields' => [['key' => 'note', 'type' => 'text']]]];
$free = Codela\Modules\Webhooks\CanvasState::sanitize_canvas_state($state, [], false, 1, $types, $definitions);
$legacy = Codela\Modules\Webhooks\CanvasState::sanitize_canvas_state($state, [], true, 100, $types, $definitions);
check($free === $legacy, 'Legacy plan values must not change saved flows.');
check(count($free['nodes']) === 3, 'Both external nodes and the legacy custom action must survive.');
check(count($free['edges']) === 1, 'Valid edges must survive; dangling edges must be rejected.');
check($free['nodes'][0]['enabled'] === 0, 'A disabled node must remain disabled.');
check($free['nodes'][0]['custom_headers'] === [['key' => 'X-Store', 'value' => 'demo']], 'Custom headers must survive while reserved and invalid headers are rejected.');
check($free['nodes'][0]['retry_max_attempts'] === 4 && $free['nodes'][0]['retry_backoff_seconds'] === 90, 'Retry preferences must survive.');
check($free['nodes'][1]['retry_max_attempts'] === 10 && $free['nodes'][0]['timeout_seconds'] === 30, 'Operational bounds must still apply.');
check($free['nodes'][2]['note'] === 'keep', 'Custom action fields must survive.');
$failed = false;
try {
    Codela\Modules\Webhooks\CanvasState::sanitize_canvas_state(['nodes' => [array_merge($external, ['secret' => 'fixture'])]], [], false, 0);
} catch (RuntimeException $e) { $failed = true; }
check($failed, 'Missing encryption must still fail closed.');

$method = new ReflectionMethod(Codela\Modules\Webhooks\CanvasAjaxController::class, 'sanitize_external_webhook_node');
$method->setAccessible(true);
$node = $method->invoke(null, $external);
check($node['retry_max_attempts'] === 4 && count($node['custom_headers']) === 3, 'Test-node preparation must retain custom headers and retry preferences without a license helper.');

$registry = Codela\Core\ModuleRegistry::instance();
foreach (['scanned' => true, 'modules' => [
    'parent' => ['type' => 'starter', 'group' => true, 'children' => ['child', 'child-two', 'dev-child', 'settings-child']],
    'child' => ['type' => 'pro', 'parent' => 'parent'], 'business' => ['type' => 'business'],
    'child-two' => ['type' => 'starter', 'parent' => 'parent'],
    'dev-child' => ['type' => 'dev', 'parent' => 'parent'],
    'settings-child' => ['type' => 'starter', 'settings_only' => true, 'parent' => 'parent'],
    'cycle-a' => ['parent' => 'cycle-b'], 'cycle-b' => ['parent' => 'cycle-a'],
    'development' => ['type' => 'dev'], 'unfinished' => ['dev_disabled' => true],
    'broken' => ['type' => 'starter'],
]] as $name => $value) {
    $property = new ReflectionProperty($registry, $name);
    $property->setAccessible(true);
    $property->setValue($registry, $value);
}
$GLOBALS['options'] = ['codela_active_modules' => [], 'codela_settings' => ['uninstall_data' => 1]];
check($registry->can_activate('child') && $registry->can_activate('business'), 'Legacy module types must remain available.');
check(!$registry->can_activate('development') && !$registry->can_activate('unfinished') && !$registry->can_activate('missing'), 'Development and missing modules must remain unavailable.');
$registry->activate('parent');
check($registry->active_slugs() === ['parent'], 'Enabling a group must not enable its children.');
$registry->activate('child');
$registry->activate('broken');
check(!$registry->is_active('broken'), 'Failsafe-disabled modules must remain inactive.');
$registry->deactivate('parent');
check($registry->active_slugs() === [], 'Disabling a group pauses children; failsafe modules also remain inactive.');
check($registry->is_selected('child'), 'A paused child must retain its selection.');
$registry->activate('parent');
check($registry->is_active('child') && !$registry->is_active('child-two'), 'Re-enabling restores only previously selected children.');
check($GLOBALS['options']['codela_settings']['uninstall_data'] === 1, 'Uninstall preferences must be preserved.');

// A failed DB write must not be reported as a successful module toggle.
$GLOBALS['options']['codela_active_modules'] = ['parent', 'child'];
$GLOBALS['reject_option_writes'] = true;
check(!$registry->set_active([]), 'A failed bulk write must report failure.');
check(!$registry->deactivate('parent'), 'A failed group deactivation must report failure.');
check(!$registry->activate('business'), 'A failed activation must report failure.');
check($registry->activate('parent'), 'An already active module is a successful no-op.');
check($registry->deactivate('business'), 'An already inactive module is a successful no-op.');
$GLOBALS['options']['codela_active_modules'] = ['child'];
check($registry->deactivate('parent'), 'An already off parent is a no-op and must keep paused selections.');
$GLOBALS['reject_option_writes'] = false;
check($registry->deactivate('parent') && $registry->active_slugs() === [] && $registry->is_selected('child'), 'Pausing must preserve selections while stopping execution.');
check(!$registry->activate('missing'), 'Unknown modules cannot be activated.');

// Upgrade once: preserve formerly running children that had no parent flag.
unset($GLOBALS['options']['codela_module_switch_schema']);
$registry->migrate_group_selections();
check($registry->is_active('child') && $registry->is_selected('parent'), 'Migration must preserve legacy orphan runtime state.');
$registry->deactivate('parent');
$registry->migrate_group_selections();
check(!$registry->is_active('child') && !$registry->is_selected('parent'), 'Migration must never undo a later deliberate pause.');
$registry->set_active(['cycle-a', 'cycle-b']);
check(!$registry->is_active('cycle-a') && !$registry->is_active(''), 'Invalid/cyclic parent graphs must fail closed.');
$registry->set_active([]);

// Exercise the actual AJAX endpoint with WordPress transport/auth stubs.
function __($s, $domain = '') { return $s; }
function wp_unslash($s) { return $s; }
function wp_verify_nonce($nonce, $action) { return $nonce === 'valid'; }
function current_user_can($capability) { return $GLOBALS['can_manage'] ?? true; }
class ModuleJsonResponse extends RuntimeException {
    public $success;
    public $data;
    public function __construct($success, $data) { $this->success = $success; $this->data = $data; }
}
function wp_send_json_success($data) { throw new ModuleJsonResponse(true, $data); }
function wp_send_json_error($data) { throw new ModuleJsonResponse(false, $data); }
require $root . 'admin/class-admin.php';
function toggle_request($slug, $active, $nonce = 'valid', $scope = 'module') {
    $_POST = ['slug' => $slug, 'active' => $active ? '1' : '0', 'nonce' => $nonce, 'scope' => $scope];
    try { (new Codela\Admin\Admin())->ajax_toggle_module(); }
    catch (ModuleJsonResponse $response) { return $response; }
    throw new RuntimeException('AJAX endpoint must return JSON.');
}
check(!toggle_request('parent', true, 'invalid')->success, 'Invalid nonce must not save.');
$GLOBALS['can_manage'] = false;
check(!toggle_request('parent', true)->success, 'Unauthorized toggles must not save.');
$GLOBALS['can_manage'] = true;
check(!toggle_request('missing', false)->success, 'Unknown deactivation must not report success.');
check(!toggle_request('development', true)->success, 'Development modules cannot be enabled via AJAX.');
$result = toggle_request('parent', true);
check($result->success && $result->data['active'] && $result->data['active_slugs'] === ['parent'], 'Response must describe the saved group state without enabling children.');
check(toggle_request('child', true)->success, 'Child activation must save.');
$result = toggle_request('parent', false);
check($result->success && !$result->data['active'] && $result->data['active_slugs'] === [], 'Response must include cascading child deactivation.');
check(in_array('child', $result->data['selected_slugs'], true) && in_array('child', $result->data['paused_slugs'], true), 'AJAX must return selected and paused state separately.');
check(!toggle_request('child', false)->success, 'Paused child controls must also be locked server-side.');
check(!toggle_request('parent', true, 'valid', 'children')->success, 'Bulk child edits must be blocked when the master is off.');
check(toggle_request('parent', true)->success && $registry->is_active('child'), 'Re-enabling the parent must restore the selected child.');
$result = toggle_request('parent', true, 'valid', 'children');
check($result->success && $registry->is_active('child-two'), 'Group enable-all must select eligible children.');
check(!$registry->is_selected('dev-child') && !$registry->is_selected('settings-child'), 'Group enable-all must skip unavailable/settings-only children.');
$result = toggle_request('parent', false, 'valid', 'children');
check($result->success && $registry->is_active('parent') && !$registry->is_selected('child'), 'Group disable-all must clear child selections without disabling the master.');
$GLOBALS['reject_option_writes'] = true;
check(!toggle_request('child', true)->success, 'AJAX must reject a failed DB write.');
$GLOBALS['reject_option_writes'] = false;
// Dependency lock: inherited requirements and user selections are distinct.
$property = new ReflectionProperty($registry, 'modules');
$property->setAccessible(true);
$property->setValue($registry, [
    'common' => ['type' => 'starter'],
    'commerce' => ['type' => 'starter', 'woocommerce' => true],
    'commerce-child' => ['type' => 'starter', 'parent' => 'commerce'],
    'new-commerce' => ['type' => 'starter', 'woocommerce' => true],
]);
$GLOBALS['options']['codela_active_modules'] = ['common', 'commerce', 'commerce-child'];
check($registry->is_active('common'), 'Common module runs without WooCommerce.');
check(!$registry->can_activate('commerce') && !$registry->can_activate('commerce-child'), 'Dependency lock includes ancestors.');
check(!$registry->activate('new-commerce'), 'Direct activation must reject missing dependency.');
check(!$registry->is_active('commerce') && $registry->is_selected('commerce') && $registry->is_selected('commerce-child'), 'Pause without deleting saved choices.');
check(!toggle_request('commerce', true)->success && !toggle_request('commerce', false)->success, 'Unavailable switch is locked on both operations.');
// Legacy forms and bulk actions must not discard paused selections or add locked modules.
check($registry->replace_available_selections(['new-commerce', 'unknown']), 'Replacement must save available choices.');
check(!$registry->is_selected('common') && !$registry->is_selected('new-commerce') && !$registry->is_selected('unknown'), 'Only available known modules may be selected.');
check($registry->is_selected('commerce') && $registry->is_selected('commerce-child'), 'Previously selected unavailable modules survive replacement.');
check($registry->replace_available_selections(['common']), 'Available choices may be restored.');
$GLOBALS['reject_option_writes'] = true;
check(!$registry->replace_available_selections([]), 'Replacement must report a failed database write.');
$GLOBALS['reject_option_writes'] = false;
// Brain must use effective, not stored, module state; standalone retains common work.
// Define Brain-specific stubs at runtime, after earlier AJAX fixtures have run.
if (!function_exists('codela_get_manage_modules')) {
    function codela_get_manage_modules() { return ['common' => [], 'commerce' => [], 'commerce-child' => []]; }
    function codela_get_active_modules() { return Codela\Core\ModuleRegistry::instance()->active_slugs(); }
    function codela_is_module_active($slug) { return Codela\Core\ModuleRegistry::instance()->is_active($slug); }
}
require $root . 'modules/system/codela-brain/class-brain.php';
$brain = Codela\System\CodelaBrain\Brain::class;
check($brain::can_use_manage_module('common'), 'Brain keeps independent active modules.');
check(!$brain::can_use_manage_module('commerce'), 'Brain cannot use paused commerce modules.');
$registry->replace_available_selections([]);
check(!$brain::can_use_manage_module('common') && !$brain::can_use_manage_module('commerce'), 'An empty effective list never enables Brain providers.');
$gate = new ReflectionMethod($brain, 'apply_notification_infrastructure_gate');
$gate->setAccessible(true);
$task = ['id' => 'general', 'module' => 'theme'];
check($gate->invoke(null, [$task]) === [$task], 'Disabled notifications must not generate infrastructure alerts.');
$healthContext = new ReflectionMethod(Codela\System\CodelaBrain\HealthEngine::class, 'runtime_context');
$healthContext->setAccessible(true);
$standaloneContext = $healthContext->invoke(null);
$registry->replace_available_selections(['common']);
check($standaloneContext !== $healthContext->invoke(null), 'Health snapshot context changes with effective modules.');
$standaloneContext = $healthContext->invoke(null);
check(Codela\System\CodelaBrain\Providers\IdentityAdvisoryProvider::get_tasks() === [], 'No checkout advisory without WooCommerce.');
// Commerce presentation definitions are available, but must register no hooks.
if (!function_exists('add_action')) {
    function add_action($hook, $callback, ...$args) { $GLOBALS['commerce_hooks'][] = [$hook, $callback]; }
    function add_filter($hook, $callback, ...$args) { add_action($hook, $callback, ...$args); }
}
$GLOBALS['commerce_hooks'] = [];
require $root . 'includes/my-account-layout.php';
require $root . 'includes/product-layout.php';
Codela\Includes\ProductLayout::register_hooks();
check($GLOBALS['commerce_hooks'] === [], 'WordPress-only requests register no Woo presentation hooks.');
// Shared account contract: no new user records, routes or credentials.
if (!class_exists('WP_User')) {
    class WP_User {
        public $roles;
        public $capabilities;
        public function __construct($roles, $caps = []) { $this->roles = $roles; $this->capabilities = $caps; }
    }
}
if (!function_exists('user_can')) {
    function user_can($user, $cap) { return in_array($cap, $user->capabilities, true); }
    function is_multisite() { return !empty($GLOBALS['account_multisite']); }
    function get_post_type($id) { return $id === 7 || $id === 8 ? 'page' : 'post'; }
    function get_post_status($id) { return $id === 7 ? 'publish' : 'draft'; }
    function get_permalink($id) { return 'https://example.test/account/'; }
    function wc_get_page_permalink($slug) { return 'https://example.test/my-account/'; }
}
require $root . 'includes/account-contract.php';
check(codela_account_provider() === 'none', 'No second account provider when WooCommerce is absent.');
$GLOBALS['options']['codela_account_page_id'] = 7;
$GLOBALS['options']['woocommerce_myaccount_page_id'] = 7;
$GLOBALS['options']['users_can_register'] = 1;
check(codela_account_url() === '', 'Saved legacy mappings do not expose an unsupported account route.');
check(!codela_account_registration_enabled(), 'No storefront registration without the maintained provider.');
check(codela_account_is_public_user(new WP_User(['subscriber'])), 'Subscriber remains a public user.');
check(codela_account_is_public_user(new WP_User(['customer'])), 'Existing customer identity remains valid.');
check(!codela_account_is_public_user(new WP_User(['administrator'])), 'Administrator is not a public-login user.');
check(!codela_account_is_public_user(new WP_User(['subscriber'], ['manage_options'])), 'Unexpected elevated capability is rejected.');
check(!codela_account_is_public_user(new WP_User([])), 'Empty role is rejected.');
// Define the fixture class only after the absent-dependency assertions.
if (!class_exists('WooCommerce')) { class CodelaWooFixture {} class_alias(CodelaWooFixture::class, 'WooCommerce'); }
check($registry->is_active('commerce') && $registry->is_active('commerce-child'), 'Restoring WooCommerce restores selected modules.');
check(!$registry->is_active('new-commerce'), 'Restoring dependency never enables unselected modules.');
check($brain::can_use_manage_module('commerce'), 'Brain restores previously selected commerce services.');
check(codela_account_provider() === 'woocommerce', 'WooCommerce adapter resumes when available.');
check(codela_account_url() === 'https://example.test/my-account/', 'Existing commerce route remains authoritative.');
check(!codela_account_registration_enabled(), 'WordPress registration setting cannot override WooCommerce.');
$GLOBALS['options']['woocommerce_enable_myaccount_registration'] = 'yes';
check(codela_account_registration_enabled(), 'WooCommerce registration follows existing policy.');
Codela\Includes\MyAccountLayout::register_hooks();
Codela\Includes\ProductLayout::register_hooks();
check(in_array('woocommerce_add_notice', array_column($GLOBALS['commerce_hooks'], 0), true), 'WooCommerce restores account hooks.');
check(in_array('wp_enqueue_scripts', array_column($GLOBALS['commerce_hooks'], 0), true), 'WooCommerce restores presentation assets.');
$hookCount = count($GLOBALS['commerce_hooks']);
Codela\Includes\MyAccountLayout::register_hooks();
Codela\Includes\ProductLayout::register_hooks();
check(count($GLOBALS['commerce_hooks']) === $hookCount, 'Commerce hooks are idempotent.');
check($standaloneContext !== $healthContext->invoke(null), 'Health snapshot context changes when WooCommerce returns.');
if (!function_exists('wp_parse_url')) { function wp_parse_url($url, $component = -1) { return parse_url($url, $component); } }
require $root . 'includes/seo.php';
check(\Codela\SEO\defaults('web-tasarimi')[0] === 'Kurumsal Web Sitesi ve Web Tasarım', 'Managed service SEO defaults.');
check(\Codela\SEO\defaults('unrelated') === ['', ''], 'No agency copy for unrelated pages.');
check(!\Codela\SEO\conflict(), 'No SEO provider in fixture.');
check(\Codela\SEO\indexnow_url('https://example.test/services/', 'example.test'), 'Public URL accepted');
check(!\Codela\SEO\indexnow_url('https://other.test/services/', 'example.test'), 'Cross-domain URL rejected');
check(!\Codela\SEO\indexnow_url('https://example.test/project/?receipt=123', 'example.test'), 'Receipt URLs rejected');
check(!\Codela\SEO\indexnow_url('https://example.test/path/#private', 'example.test'), 'Fragments rejected');
require $root . 'includes/public-contact.php';
check(codela_public_contact_phone('+90 532 402 69 53') === '+905324026953', 'International contact normalization');
check(codela_public_contact_phone('javascript:bad') === '', 'Invalid contact rejected');
echo "Free edition regression checks passed.\n";
