<?php
if (!defined('CODELA_LAB_ISOLATED') || CODELA_LAB_ISOLATED !== true || home_url() !== 'http://127.0.0.1:8888') { throw new RuntimeException('Wrong lab'); }
$response = wp_remote_get('https://must-not-resolve.example.invalid/');
if (!is_wp_error($response) || $response->get_error_code() !== 'codela_lab_external_blocked') { throw new RuntimeException('HTTP guard failed'); }
$mail = new ReflectionFunction('wp_mail');
if ($mail->getFileName() !== WPMU_PLUGIN_DIR . '/000-codela-lab.php' || !wp_mail('nobody@example.test', 'Guard self-test', 'Not sent')) { throw new RuntimeException('Mail guard failed'); }
if (function_exists('mail')) { throw new RuntimeException('Native PHP mail must be disabled'); }
echo "Actual WordPress HTTP and mail guards passed before activation.\n";
