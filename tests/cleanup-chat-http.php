<?php
if (!defined('WP_CLI') || !WP_CLI || !str_ends_with(wp_parse_url(home_url(), PHP_URL_HOST), '.test')) exit;
require_once ABSPATH . 'wp-admin/includes/user.php';
function nta_cleanup_chat_post($id) {
    global $wpdb;
    foreach ($wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_value=%s AND (option_name LIKE 'nta_chat_claim_%%' OR option_name LIKE 'nta_reply_claim_%%')", (string) $id)) as $key) delete_option($key);
    wp_delete_post($id, true);
}
$file = '/tmp/nta-chat-http-fixtures.json'; $data = is_file($file) ? json_decode(file_get_contents($file), true) : [];
if (!empty($data['member']['id'])) {
    foreach (get_posts(['post_type' => 'nta_feedback', 'post_status' => 'private', 'author' => $data['member']['id'], 'numberposts' => -1]) as $thread) {
        foreach (get_posts(['post_type' => 'nta_chat_reply', 'post_status' => 'private', 'post_parent' => $thread->ID, 'numberposts' => -1]) as $reply) nta_cleanup_chat_post($reply->ID);
        nta_cleanup_chat_post($thread->ID);
    }
}
if (!empty($data['preview_event'])) { wp_delete_post($data['preview_event'], true); carbon_set_theme_option('nta_youtube_api_key', $data['original_api_key']); }
foreach (get_users(['search' => 'nta-chat-test-*@example.invalid', 'search_columns' => ['user_email']]) as $user) wp_delete_user($user->ID);
foreach (get_users(['search' => 'nta_chat_test_*', 'search_columns' => ['user_login']]) as $user) wp_delete_user($user->ID);
foreach ([$file, '/tmp/nta-chat-test-mail.jsonl', WPMU_PLUGIN_DIR . '/nta-chat-test-mail.php'] as $path) if (is_file($path)) unlink($path);
WP_CLI::success('Removed chat fixtures and mail interceptor.');
