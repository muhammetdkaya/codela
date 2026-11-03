<?php
/** Rotate only the already-seeded synthetic customer inside the offline lab. */
if (!defined('CODELA_LAB_ISOLATED') || CODELA_LAB_ISOLATED !== true
    || getenv('CODELA_LAB_RUNTIME') !== '1' || home_url() !== 'http://127.0.0.1:8888'
    || getenv('SF_WP_DIR') !== '/work/wordpress') {
    throw new RuntimeException('Disposable fixture credentials require the sealed lab.');
}
$state_file = '/work/layout-login-state.json'; // tmpfs, never the report directory.
$phase = getenv('SF_FIXTURE_LOGIN_PHASE');
if ($phase === 'prepare') {
    $username = getenv('SF_TEST_USERNAME');
    $password = getenv('SF_TEST_PASSWORD');
    if (!is_string($username) || $username === '' || !is_string($password)
        || !preg_match('/^[0-9a-f]{48}$/D', $password) || file_exists($state_file)) {
        throw new RuntimeException('Missing or invalid ephemeral fixture configuration.');
    }
    $user = get_user_by('login', $username);
    if (!$user || $user->user_email !== 'layout@example.test' || !in_array('customer', $user->roles, true)) {
        throw new RuntimeException('Only the seeded synthetic customer may be rotated.');
    }
    $state = array('id' => $user->ID, 'hash' => $user->user_pass);
    if (file_put_contents($state_file, wp_json_encode($state), LOCK_EX) === false || !chmod($state_file, 0600)) {
        throw new RuntimeException('Cannot protect local fixture state.');
    }
    wp_set_password($password, $user->ID);
    clean_user_cache($user->ID);
    $changed = get_userdata($user->ID);
    if (!$changed || !wp_check_password($password, $changed->user_pass, $user->ID)) {
        throw new RuntimeException('Ephemeral fixture rotation failed.');
    }
    echo "Local customer is ready for native login.\n";
} elseif ($phase === 'restore') {
    if (!file_exists($state_file)) { echo "No local fixture state requires restoration.\n"; return; }
    $state = json_decode(file_get_contents($state_file), true);
    $user = is_array($state) && isset($state['id']) ? get_userdata((int)$state['id']) : false;
    if (!$user || $user->user_email !== 'layout@example.test' || !in_array('customer', $user->roles, true)
        || !is_string($state['hash'] ?? null) || $state['hash'] === '') {
        throw new RuntimeException('Invalid local fixture restoration state.');
    }
    global $wpdb;
    if ($wpdb->update($wpdb->users, array('user_pass' => $state['hash']), array('ID' => $user->ID)) === false) {
        throw new RuntimeException('Local fixture restoration failed.');
    }
    clean_user_cache($user->ID);
    if (get_userdata($user->ID)->user_pass !== $state['hash']) { throw new RuntimeException('Local fixture restoration did not persist.'); }
    WP_Session_Tokens::get_instance($user->ID)->destroy_all();
    if (!unlink($state_file)) { throw new RuntimeException('Cannot remove local fixture state.'); }
    echo "Original synthetic customer restored for the independent commerce suite.\n";
} else {
    throw new RuntimeException('Unknown fixture phase.');
}
