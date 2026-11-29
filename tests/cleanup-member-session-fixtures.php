<?php
if (!defined('WP_CLI') || !WP_CLI || !str_ends_with(wp_parse_url(home_url(), PHP_URL_HOST), '.test')) exit('Local CLI only.');
require_once ABSPATH . 'wp-admin/includes/user.php';
$file = '/tmp/nta-dual-session-fixture.json';
if (!is_file($file)) return;
$fixture = json_decode(file_get_contents($file), true);
foreach (['admin', 'member'] as $key) {
    $user = get_userdata($fixture[$key]);
    if ($user && (str_starts_with($user->user_login, 'nta_staff_fixture_') || str_starts_with($user->user_login, 'nta_member_fixture_'))) wp_delete_user($user->ID);
}
unlink($file);
echo 'Removed temporary dual-session fixtures.';
