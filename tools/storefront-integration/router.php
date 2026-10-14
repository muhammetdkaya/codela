<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (is_file(getenv('SF_WP_DIR').$path) || is_dir(getenv('SF_WP_DIR').$path)) { return false; }
require getenv('SF_WP_DIR').'/index.php';
