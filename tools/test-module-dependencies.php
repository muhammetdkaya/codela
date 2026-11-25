<?php
// Run separately with and without a WooCommerce class.
define('ABSPATH', __DIR__ . '/');
function sanitize_key($s) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower($s)); }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value) { $GLOBALS['options'][$key] = $value; return true; }
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
$woo = ($argv[1] ?? '') === 'woo';
if ($woo) { class WooCommerce {} }
require dirname(__DIR__) . '/codela-commerce-toolkit/core/class-module-registry.php';
$GLOBALS['options'] = ['codela_active_modules' => ['core', 'commerce', 'child']];
$registry = Codela\Core\ModuleRegistry::instance();
$modules = [
    'core' => ['woocommerce' => false],
    'commerce' => ['woocommerce' => true],
    'child' => ['parent' => 'commerce'],
    'direct' => ['woocommerce' => true],
    'dev' => ['dev_disabled' => true],
];
foreach (['scanned' => true, 'modules' => $modules] as $name => $value) {
    $property = new ReflectionProperty($registry, $name);
    $property->setAccessible(true);
    $property->setValue($registry, $value);
}
check($registry->is_active('core'), 'Independent module stays active.');
check($registry->is_active('commerce') === $woo, 'Commerce runtime follows dependency.');
check($registry->is_active('child') === $woo, 'Child inherits dependency.');
check($registry->can_activate('child') === $woo, 'Child activation follows dependency.');
check($registry->missing_dependency('child') === ($woo ? null : 'woocommerce'), 'Dependency reason is consistent.');
check($registry->is_selected('commerce') && $registry->is_selected('child'), 'Selections survive unavailable dependencies.');
check($registry->activate('direct') === $woo, 'Direct activation cannot bypass dependency.');
check($registry->is_selected('direct') === $woo, 'Unavailable activation does not persist.');
check(!$registry->activate('dev'), 'Development-only modules cannot be activated.');
echo "Module dependency checks passed (" . ($woo ? 'WooCommerce' : 'WordPress only') . ").\n";
