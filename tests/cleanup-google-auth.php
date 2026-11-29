<?php
if (!defined('WP_CLI') || !WP_CLI || !str_ends_with(wp_parse_url(home_url(), PHP_URL_HOST), '.test')) exit;
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach (get_users(['search'=>'nta-google-test-*@example.invalid','search_columns'=>['user_email']]) as $user) wp_delete_user($user->ID);
foreach (['/tmp/nta-google-auth-fixture.json', WPMU_PLUGIN_DIR . '/nta-google-auth-test.php'] as $path) if (is_file($path)) unlink($path);
WP_CLI::success('Removed Google OAuth fixtures.');
