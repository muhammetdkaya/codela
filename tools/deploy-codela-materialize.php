<?php
/* One-use, expiring release copier. Generated only inside an isolated release. */
ini_set('display_errors', '0');
$plan = json_decode(base64_decode('__CODELA_PLAN__'), true);
$token = $_SERVER['HTTP_X_CODELA_DEPLOY_TOKEN'] ?? '';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || time() > $plan['expires'] ||
    !hash_equals($plan['token_sha256'], hash('sha256', $token))) {
    http_response_code(404);
    exit;
}
header('Content-Type: application/json');
header('Cache-Control: no-store');
try {
    // Consume authorization before work; replay cannot run the copier again.
    if (!unlink(__FILE__)) { throw new RuntimeException('consume'); }
    set_time_limit(120);
    $target = realpath(__DIR__);
    $root = realpath(__DIR__ . '/../..');
    if (!preg_match('/^[a-f0-9]{40}$/D', $plan['commit']) ||
        !preg_match('/^[a-f0-9]{40}$/D', $plan['base']) ||
        $plan['base'] === $plan['commit'] ||
        $target !== $root . '/releases/' . $plan['commit'] ||
        is_link(__DIR__) || is_link($root . '/releases') ||
        !hash_equals($plan['bootstrap_sha256'], hash_file('sha256', $root . '/codela-commerce-toolkit.php'))) {
        throw new RuntimeException('scope');
    }
    $base = $root . '/releases/' . $plan['base'];
    if (is_link($base) || realpath($base) !== $base) { throw new RuntimeException('base'); }
    $manifest = $target . '/deployment-manifest.json';
    if (is_link($manifest) || !hash_equals($plan['manifest_sha256'], hash_file('sha256', $manifest))) {
        throw new RuntimeException('manifest');
    }
    $record = json_decode(file_get_contents($manifest), true);
    if ($record['commit'] !== $plan['commit'] || $record['site'] !== 'https://codela.dev' ||
        !isset($record['files']['codela-commerce-toolkit.php'], $record['files']['core/class-codela.php'])) {
        throw new RuntimeException('record');
    }
    // Check every path before any copy. No request parameters select paths.
    foreach ($record['files'] as $path => $hash) {
        if (!is_string($path) || !preg_match('~^[A-Za-z0-9_.@+ -]+(?:/[A-Za-z0-9_.@+ -]+)*$~D', $path) ||
            preg_match('~(^|/)\.{1,2}(/|$)~', $path) || !preg_match('/^[a-f0-9]{64}$/D', $hash) ||
            $path === 'deployment-manifest.json' || strpos($path, 'codela-deploy-materialize') !== false) {
            throw new RuntimeException('path');
        }
    }
    foreach ($plan['reuse'] as $path) {
        if (!isset($record['files'][$path])) { throw new RuntimeException('reuse'); }
    }
    $reuse = array_fill_keys($plan['reuse'], true);
    $copied = 0;
    foreach ($record['files'] as $path => $hash) {
        $parts = explode('/', $path);
        $dir = $target;
        $sourceDir = $base;
        foreach (array_slice($parts, 0, -1) as $part) {
            $dir .= '/' . $part;
            $sourceDir .= '/' . $part;
            if (is_link($dir) || (isset($reuse[$path]) && is_link($sourceDir))) {
                throw new RuntimeException('symlink');
            }
            if (!is_dir($dir) && !mkdir($dir, 0755)) { throw new RuntimeException('mkdir'); }
        }
        $dest = $target . '/' . $path;
        if (is_link($dest)) { throw new RuntimeException('target'); }
        if (isset($reuse[$path])) {
            $source = $base . '/' . $path;
            if (is_link($source) || !is_file($source) || !hash_equals($hash, hash_file('sha256', $source)) ||
                !copy($source, $dest)) { throw new RuntimeException('copy'); }
            ++$copied;
        }
        if (!is_file($dest) || !hash_equals($hash, hash_file('sha256', $dest))) {
            throw new RuntimeException('checksum');
        }
    }
    echo json_encode(['commit' => $plan['commit'], 'verified' => count($record['files']), 'reused' => $copied]);
} catch (Throwable $error) {
    http_response_code(500);
    echo '{"error":"release verification failed"}';
}
