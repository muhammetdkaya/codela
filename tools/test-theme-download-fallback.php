<?php
/** Offline transport tests for the actual Codela updater; no external requests. */
declare(strict_types=1);
$fixture_root = sys_get_temp_dir() . '/codela-package-check-' . bin2hex(random_bytes(5)) . '/';
mkdir($fixture_root . 'wp-admin/includes', 0777, true);
file_put_contents($fixture_root . 'wp-admin/includes/file.php', '<?php');
file_put_contents($fixture_root . 'wp-admin/includes/class-pclzip.php', '<?php class PclZip {
    public function __construct($path) {}
    public function listContent() { return [
      ["filename"=>"codela-storefront/templates/index.html","size"=>50],
      ["filename"=>"codela-storefront/style.css","size"=>60],
    ]; }
}');
define('ABSPATH', $fixture_root);
define('CODELA_VERSION','1.2.8');
define('WC_VERSION','9.0.0');
$wp_version = '6.5';
class WP_Error {
    private string $code;
    private string $message;
    public function __construct(string $code='',string $message='') {
        $this->code=$code; $this->message=$message;
    }
    public function get_error_code(): string { return $this->code; }
    public function get_error_message(): string { return $this->message; }
}
function is_wp_error($value): bool { return $value instanceof WP_Error; }
function add_filter(...$args): void {}
function add_action(...$args): void {}
function get_site_transient($name) { return $GLOBALS['release_cache']; }
function wp_tempnam($file) { return tempnam(sys_get_temp_dir(),'sf-theme-test-'); }
function wp_delete_file($file): void { if(is_file($file))unlink($file); }
function wp_remote_retrieve_response_code($response): int { return $response['code']??0; }
function wp_safe_remote_get($url,$args) {
    $GLOBALS['requested'][]=$url;
    $response=$GLOBALS['mock_responses'][$url]??new WP_Error('fixture','Missing mocked URL');
    if($response instanceof WP_Error)return $response;
    if(($response['code']??0)===200 && !empty($args['stream'])) {
        file_put_contents($args['filename'],$response['bytes']);
    }
    return $response;
}
require dirname(__DIR__) . '/codela-commerce-toolkit/includes/theme-updates.php';
function ensure(bool $test,string $message): void {
    if(!$test)throw new RuntimeException($message);
}
$bytes="trusted deterministic fixture";
$manifest=[
    'theme'=>'codela-storefront','version'=>'0.1.256',
    'sha256'=>hash('sha256',$bytes),
    'package'=>CODELA_THEME_PACKAGE_URL.'v0.1.256/codela-storefront-0.1.256.zip',
    'requires'=>['wordpress'=>'6.5','php'=>'8.0','woocommerce'=>'9.0','codela'=>'1.2.5'],
    'changes'=>[],
];
$mirror=CODELA_THEME_MIRROR_URL.'codela-storefront-0.1.256.zip';
$release_cache=['manifest'=>$manifest];
ensure(codela_theme_manifest_valid($manifest),'Official manifest remains strict');
try {
    // Blocked release-assets redirect: raw CDN succeeds with the SAME checksum.
    $requested=[];
    $mock_responses=[$manifest['package']=>['code'=>403],$mirror=>['code'=>200,'bytes'=>$bytes]];
    $result=codela_theme_build_zip();
    ensure(is_string($result)&&is_file($result),'Fallback downloaded and verified a temp package');
    ensure($requested===[$manifest['package'],$mirror],'Mirror used only after failed primary transport');
    wp_delete_file($result);

    // Normal GitHub downloads do not contact the mirror.
    $requested=[];
    $mock_responses=[$manifest['package']=>['code'=>200,'bytes'=>$bytes]];
    $result=codela_theme_build_zip();
    ensure(is_string($result)&&is_file($result),'Primary download verified');
    ensure($requested===[$manifest['package']],'Healthy release download does not use backup CDN');
    wp_delete_file($result);

    // A 200 with unexpected bytes is not rescued by another host.
    $requested=[];
    $mock_responses=[$manifest['package']=>['code'=>200,'bytes'=>'altered'], $mirror=>['code'=>200,'bytes'=>$bytes]];
    $result=codela_theme_build_zip();
    ensure(is_wp_error($result)&&$result->get_error_code()==='codela_theme_checksum','Hash mismatch fails closed');
    ensure($requested===[$manifest['package']],'Do not retry a checksum mismatch');

    // Both hosts unavailable: expose transport status rather than a false hash issue.
    $requested=[];
    $mock_responses=[$manifest['package']=>['code'=>503],$mirror=>new WP_Error('http_request_failed','blocked')];
    $result=codela_theme_build_zip();
    ensure(is_wp_error($result)&&$result->get_error_code()==='codela_theme_download','Both transports fail explicitly');
    ensure(str_contains($result->get_error_message(),'HTTP 503'),'Download failure exposes a safe HTTP status');
    ensure($requested===[$manifest['package'],$mirror],'Both bounded hosts were tried');
} finally {
    @unlink($fixture_root.'wp-admin/includes/class-pclzip.php');
    @unlink($fixture_root.'wp-admin/includes/file.php');
    @rmdir($fixture_root.'wp-admin/includes');
    @rmdir($fixture_root.'wp-admin');
    @rmdir($fixture_root);
}
echo "Theme download SHA-256 fallback, fail-closed checksum and diagnostics passed.\n";
