<?php
/** Run from the WordPress root with wp eval-file PATH/deployment/check-platform.php. */
if (!defined('WP_CLI') || !WP_CLI) exit('WP-CLI only.');
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$ready = true;
foreach (['nta-streams', 'nta-membership', 'nta-feedback', 'nta-learning'] as $slug) {
    $installed = WP_PLUGIN_DIR . '/' . $slug;
    $active = is_plugin_active($slug . '/' . $slug . '.php');
    $linked = is_link($installed) && realpath($installed) === realpath(__DIR__ . '/plugins/' . $slug);
    WP_CLI::log($slug . ': ' . ($active ? 'ACTIVE' : 'INACTIVE') . '; repository link ' . ($linked ? 'OK' : 'MISSING'));
    $ready = $ready && $active && $linked;
}
$guard = WPMU_PLUGIN_DIR . '/nta-live-cache-bypass.php';
$linked = is_link($guard) && realpath($guard) === realpath(__DIR__ . '/mu-plugins/nta-live-cache-bypass.php');
WP_CLI::log('Cache guard repository link: ' . ($linked ? 'OK' : 'MISSING')); $ready = $ready && $linked;
foreach (['streams', 'sign-in', 'account', 'learn', 'support', 'support/sign-in', 'contact'] as $slug) {
    $page = get_page_by_path($slug); $exists = $page && $page->post_status === 'publish';
    WP_CLI::log('/' . $slug . '/: ' . ($exists ? 'PUBLISHED' : 'MISSING')); $ready = $ready && $exists;
}
foreach (['nta_stream_payload', 'nta_member_finish', 'nta_feedback_can_read', 'nta_learning_lesson_access'] as $function) {
    $loaded = function_exists($function); WP_CLI::log($function . ': ' . ($loaded ? 'LOADED' : 'MISSING')); $ready = $ready && $loaded;
}
if (class_exists('Breeze_ConfigCache')) {
    require_once __DIR__ . '/lib/breeze-settings.php';
    $rules = (array) (get_option('breeze_advanced_settings', [])['breeze-exclude-urls'] ?? []);
    $excluded = !array_diff(nta_platform_breeze_rules(), $rules);
    WP_CLI::log('Breeze dynamic routes: ' . ($excluded ? 'EXCLUDED' : 'MISSING EXCLUSIONS')); $ready = $ready && $excluded;
}
WP_CLI::log('Google sign-in configured: ' . (function_exists('nta_member_google_ready') && nta_member_google_ready() ? 'YES' : 'NO'));
if (!$ready) WP_CLI::error('Platform is not fully installed in linked mode.');
WP_CLI::success('All four plugins are active, loaded and linked to this repository.');
