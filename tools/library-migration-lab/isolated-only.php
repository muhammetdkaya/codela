<?php
/** Test-only. Installed before core install, activation, or fixture creation. */
if (!defined('CODELA_LAB_ISOLATED') || CODELA_LAB_ISOLATED !== true
    || !defined('WP_HOME') || WP_HOME !== 'http://127.0.0.1:8888'
    || !defined('WP_SITEURL') || WP_SITEURL !== WP_HOME
    || getenv('CODELA_LAB_RUNTIME') !== '1') {
    throw new RuntimeException('Refusing to run outside the sealed disposable lab.');
}
function codela_lab_is_local_url($url) {
    if (!is_string($url) || !preg_match('~^http://127\\.0\\.0\\.1:8888(?:/|$)~D', $url)) { return false; }
    $p = parse_url($url);
    return is_array($p) && ($p['scheme'] ?? '') === 'http'
        && ($p['host'] ?? '') === '127.0.0.1' && ($p['port'] ?? 0) === 8888
        && !isset($p['user']) && !isset($p['pass']);
}
// A pluggable no-op prevents SMTP/sendmail even if another plugin removes filters.
if (!function_exists('wp_mail')) {
    function wp_mail($to, $subject, $message, $headers = '', $attachments = array()) { return true; }
}
add_filter('pre_wp_mail', '__return_true', PHP_INT_MAX);
add_filter('pre_http_request', function ($pre, $args, $url) {
    return codela_lab_is_local_url($url) ? $pre : new WP_Error('codela_lab_external_blocked', 'External HTTP disabled.');
}, PHP_INT_MAX, 3);
add_filter('http_request_args', function ($args) { $args['redirection'] = 0; return $args; }, PHP_INT_MAX);
add_filter('automatic_updater_disabled', '__return_true', PHP_INT_MAX);
add_filter('action_scheduler_allow_async_request_runner', '__return_false', PHP_INT_MAX);
add_filter('woocommerce_allow_tracking', '__return_false', PHP_INT_MAX);
add_filter('woocommerce_payment_gateways', function ($gateways) {
    return array_values(array_filter($gateways, function ($gateway) {
        return (is_string($gateway) ? $gateway : get_class($gateway)) === 'WC_Gateway_COD';
    }));
}, PHP_INT_MAX);
add_filter('woocommerce_available_payment_gateways', function ($gateways) {
    return isset($gateways['cod']) ? array('cod' => $gateways['cod']) : array();
}, PHP_INT_MAX);
