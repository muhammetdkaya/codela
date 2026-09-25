<?php
// Run each case in its own PHP process, just like separate WordPress requests.
define('ABSPATH', __DIR__ . '/');
function sanitize_key($s) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($s)); }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value) { $GLOBALS['options'][$key] = $value; return true; }
function is_admin() { return true; }
function codela_is_module_active($slug) { return Codela\Core\ModuleRegistry::instance()->is_active($slug); }
function codela_guarded_require_module($slug, $file) { require_once $file; return true; }
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
require dirname(__DIR__) . '/codela-commerce-toolkit/core/class-module-registry.php';
require dirname(__DIR__) . '/codela-commerce-toolkit/core/class-codela.php';
$on = ($argv[1] ?? '') === 'on';
$GLOBALS['options'] = ['codela_module_switch_schema' => 1, 'codela_active_modules' => $on ? ['parent', 'child'] : ['child']];
$GLOBALS['parent_init'] = $GLOBALS['child_init'] = $GLOBALS['settings_init'] = 0;
$registry = Codela\Core\ModuleRegistry::instance();
$fixtures = __DIR__ . '/fixtures/master-switch/';
$modules = [
    'parent' => ['group' => true, 'children' => ['child', 'settings'], 'class' => 'CodelaTestMasterParent', 'base_dir' => $fixtures . 'parent'],
    'child' => ['parent' => 'parent', 'class' => 'CodelaTestMasterChild', 'base_dir' => $fixtures . 'child'],
    'settings' => ['parent' => 'parent', 'settings_only' => true, 'class' => 'CodelaTestMasterSettings', 'base_dir' => $fixtures . 'settings'],
];
foreach (['scanned' => true, 'modules' => $modules] as $name => $value) {
    $property = new ReflectionProperty($registry, $name);
    $property->setAccessible(true);
    $property->setValue($registry, $value);
}
$reflection = new ReflectionClass(Codela\Core\Codela::class);
$plugin = $reflection->newInstanceWithoutConstructor();
$loader = $reflection->getProperty('loader');
$loader->setAccessible(true);
$loader->setValue($plugin, new stdClass());
$load = $reflection->getMethod('load_modules');
$load->setAccessible(true);
$load->invoke($plugin);
check($GLOBALS['parent_init'] === ($on ? 1 : 0), 'Paused parent must never register runtime hooks.');
check($GLOBALS['child_init'] === ($on ? 1 : 0), 'Selected children must run only when the master is on.');
check($GLOBALS['settings_init'] === 1, 'Admin-only configuration remains available.');
check(CodelaTestMasterParent::defaults()['template'] === 'saved template', 'Static settings must stay readable while the master is paused.');
check($registry->is_selected('child'), 'The loader must never erase selections.');
echo 'Master-switch loader checks passed (' . ($on ? 'on' : 'off') . ").\n";
