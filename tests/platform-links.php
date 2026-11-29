<?php
/** Local filesystem deployment checks; no real plugin paths or accounts are changed. */
if (!defined('WP_CLI') || !WP_CLI || !str_ends_with(wp_parse_url(home_url(), PHP_URL_HOST), '.test')) exit('Local .test environment only.');
require_once dirname(__DIR__) . '/deployment/lib/platform-links.php';
$root = sys_get_temp_dir() . '/nta-link-test-' . bin2hex(random_bytes(8));
wp_mkdir_p($root . '/source/plugin'); wp_mkdir_p($root . '/installed/plugin');
file_put_contents($root . '/source/plugin/main.php', 'version one'); file_put_contents($root . '/installed/plugin/main.php', 'old package');
$check = function ($ok, $message) { if (!$ok) throw new RuntimeException($message); WP_CLI::log('PASS ' . $message); };
try {
    $result = nta_platform_link_package($root . '/source/plugin', $root . '/installed/plugin', $root . '/backup');
    $check(!is_wp_error($result) && is_link($root . '/installed/plugin'), 'Copied plugin becomes a repository link');
    $check(file_get_contents($root . '/backup/plugin/main.php') === 'old package', 'Previous installed package is preserved');
    $check(nta_platform_link_package($root . '/source/plugin', $root . '/installed/plugin', $root . '/backup') === 'unchanged', 'Repeated linking is idempotent');
    file_put_contents($root . '/source/plugin/main.php', 'version two');
    $check(file_get_contents($root . '/installed/plugin/main.php') === 'version two', 'Repository update is immediately visible through installed plugin path');
    wp_mkdir_p($root . '/other');
    $check(is_wp_error(nta_platform_link_package($root . '/other', $root . '/installed/plugin', $root . '/backup')), 'Unrelated existing links are preserved and rejected');
    $check(is_wp_error(nta_platform_link_package($root . '/missing', $root . '/installed/missing', $root . '/backup')), 'Missing package does not create a broken installed link');
    file_put_contents($root . '/source/guard.php', 'guard');
    $check(!is_wp_error(nta_platform_link_package($root . '/source/guard.php', $root . '/installed/guard.php', $root . '/backup')) && file_get_contents($root . '/installed/guard.php') === 'guard', 'MU plugin file can follow the same deployment');
} finally {
    foreach (['installed/plugin', 'installed/guard.php'] as $path) if (is_link($root . '/' . $path)) unlink($root . '/' . $path);
    foreach (['source/plugin/main.php', 'backup/plugin/main.php', 'source/guard.php'] as $path) if (is_file($root . '/' . $path)) unlink($root . '/' . $path);
    foreach (['source/plugin', 'source', 'backup/plugin', 'backup', 'other', 'installed', ''] as $path) if (is_dir($root . '/' . $path)) rmdir($root . '/' . $path);
}
