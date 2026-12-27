<?php
/**
 * php -S için: deneme mağazalarının adreslerini, Apache'deki deneme/.htaccess gibi kapıya götürür.
 * Kural değişince Trials::files() ile birlikte değişir.
 */
$codela_path = rawurldecode( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
if ( ! str_starts_with( $codela_path, '/deneme/' ) || preg_match( '#^/deneme/(?:rules/panel\.(?:js|css)|[a-z0-9-]+/files/(?!woocommerce_uploads/|wc-logs/)[^.][^/]*(?:/[^./][^/]*)*\.(?:jpe?g|png|gif|webp|avif|ico|css|woff2?|mp4))$#i', $codela_path ) ) {
	return false;
}
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/deneme/index.php';
require $_SERVER['DOCUMENT_ROOT'] . '/deneme/index.php';
