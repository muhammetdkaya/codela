<?php
// Test site only: prevent emails, cron deliveries, and external HTTP effects.
if (!str_starts_with(defined('WP_HOME') ? WP_HOME : '', 'http://127.0.0.1:8888')) { return; }
add_filter('pre_wp_mail', '__return_false');
add_filter('pre_http_request', function($pre,$args,$url) {
    $host=wp_parse_url($url,PHP_URL_HOST);
    return in_array($host,['127.0.0.1','localhost'],true) ? $pre : new WP_Error('ci_external_disabled','External requests disabled in the disposable site');
},10,3);
