<?php
// Pure unit test: no WordPress, mail, HTTP, database, or socket call occurs.
define('CODELA_LAB_ISOLATED', true);
define('WP_HOME', 'http://127.0.0.1:8888'); define('WP_SITEURL', WP_HOME);
putenv('CODELA_LAB_RUNTIME=1');
$filters = array();
function add_filter($name, $cb, $priority = 10, $args = 1) { global $filters; $filters[$name] = $cb; }
class WP_Error { public $code; public function __construct($code, $message) { $this->code = $code; } }
require __DIR__ . '/isolated-only.php';
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
foreach (array('http://127.0.0.1:8888', 'http://127.0.0.1:8888/', 'http://127.0.0.1:8888/wp-json/?x=1') as $url) {
    check(codela_lab_is_local_url($url), 'Local URL rejected: ' . $url);
    check($filters['pre_http_request'](false, array(), $url) === false, 'Local HTTP should continue');
}
foreach (array('https://127.0.0.1:8888/', 'http://127.0.0.1:88880/', 'http://127.0.0.1:8888.evil.test/', 'http://localhost:8888/', 'http://127.0.0.1:8888@evil.test/', 'http://user@127.0.0.1:8888/', 'http://2130706433:8888/', 'http://127.0.0.1:80/', '//127.0.0.1:8888/', 'file:///tmp/a', 'https://example.test/', 'http://[::1]:8888/', "http://127.0.0.1:8888\n.evil.test/") as $url) {
    check(!codela_lab_is_local_url($url), 'External URL accepted: ' . $url);
    check($filters['pre_http_request'](false, array(), $url) instanceof WP_Error, 'External HTTP not blocked');
}
check(wp_mail('nobody@example.test', 'Test', 'Never sent') === true, 'Mail must be a no-op');
check($filters['http_request_args'](array('redirection' => 5))['redirection'] === 0, 'Redirects must be disabled');
check($filters['woocommerce_payment_gateways'](array('WC_Gateway_COD', 'WC_Gateway_BACS')) === array('WC_Gateway_COD'), 'Only COD is allowed');
echo "PHP guards passed: 3 allowed and 13 rejected URLs, no-op mail, redirects, COD only.\n";
