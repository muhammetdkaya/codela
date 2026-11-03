<?php
$root = getenv('SF_WP_DIR');
if ($root !== '/work/wordpress' || ($_SERVER['HTTP_HOST'] ?? '') !== '127.0.0.1:8888') { http_response_code(403); exit; }
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = realpath($root . rawurldecode($path));
if ($file && str_starts_with($file, $root . '/') && (is_file($file) || is_dir($file))) { return false; }
require $root . '/index.php';
