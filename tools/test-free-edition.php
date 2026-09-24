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
function update_option($key, $value) { $GLOBALS['options'][$key] = $value; return true; }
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
    'parent' => ['type' => 'starter', 'group' => true, 'children' => ['child']],
    'child' => ['type' => 'pro'], 'business' => ['type' => 'business'],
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
check($registry->active_slugs() === ['broken'], 'Disabling a group must disable its children.');
check($GLOBALS['options']['codela_settings']['uninstall_data'] === 1, 'Uninstall preferences must be preserved.');
echo "Free edition regression checks passed.\n";
