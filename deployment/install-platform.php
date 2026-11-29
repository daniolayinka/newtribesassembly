<?php
/** Run with: wp eval-file wp-content/themes/new-tribes-assembly/deployment/install-platform.php */
if (!defined('WP_CLI') || !WP_CLI) exit('Run this installer through WP-CLI.');
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$source = __DIR__ . '/plugins';
require_once __DIR__ . '/lib/platform-links.php';
$link_packages = in_array('link', $args ?? [], true);
$backup_root = WP_CONTENT_DIR . '/upgrade/nta-platform-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3));
foreach (['nta-streams', 'nta-membership', 'nta-feedback', 'nta-learning'] as $slug) {
    $destination = WP_PLUGIN_DIR . '/' . $slug;
    if ($link_packages) {
        $linked = nta_platform_link_package($source . '/' . $slug, $destination, $backup_root);
        if (is_wp_error($linked)) WP_CLI::error($linked->get_error_message());
        if (!in_array($linked, ['unchanged', 'linked'], true)) WP_CLI::log('Preserved old package at ' . $linked);
    } elseif (is_link($destination)) {
        if (realpath($destination) !== realpath($source . '/' . $slug)) WP_CLI::error('Plugin link points outside this repository: ' . $slug);
        WP_CLI::log('Using repository-linked package: ' . $slug);
    } else {
        if (!wp_mkdir_p($destination)) WP_CLI::error('Cannot create plugin directory: ' . $slug);
        foreach (glob($source . '/' . $slug . '/*.php') as $file) {
            if (!copy($file, $destination . '/' . basename($file))) WP_CLI::error('Cannot copy plugin: ' . $slug);
        }
    }
    wp_clean_plugins_cache();
    $result = activate_plugin($slug . '/' . $slug . '.php');
    if (is_wp_error($result)) WP_CLI::error($result->get_error_message());
    WP_CLI::log('Installed and activated ' . $slug);
}
foreach (['streams' => 'Streams', 'sign-in' => 'Sign in', 'account' => 'My account', 'learn' => 'Learning', 'support' => 'Support', 'contact' => 'Contact'] as $slug => $title) {
    if (!get_page_by_path($slug)) {
        $result = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $title], true);
        if (is_wp_error($result)) WP_CLI::error($result->get_error_message());
        WP_CLI::log('Created ' . $title . ' page');
    }
}
if (!get_page_by_path('support/sign-in')) wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'sign-in', 'post_title' => 'Responder sign in', 'post_parent' => get_page_by_path('support')->ID]);
// One-time header action migration; subsequent installs preserve administrator edits.
if (!get_option('nta_header_account_action_initialized') && function_exists('carbon_set_theme_option')) {
    carbon_set_theme_option('nta_header_action_type', 'account');
    carbon_set_theme_option('nta_header_signin_page', get_page_by_path('sign-in')->ID);
    carbon_set_theme_option('nta_header_account_page', get_page_by_path('account')->ID);
    carbon_set_theme_option('nta_header_signin_label', 'Sign in');
    carbon_set_theme_option('nta_header_account_label', 'My account');
    update_option('nta_header_account_action_initialized', 1, false);
}
// One-time migration from the former theme-injected links into editable menu data.
// Subsequent installs never restore a link the administrator has removed.
if (!get_option('nta_platform_navigation_initialized')) {
    $menu = function_exists('nta_theme_option') ? (int) nta_theme_option('nta_header_menu') : 0;
    if (!$menu) $menu = (int) (get_nav_menu_locations()['primary'] ?? 0);
    if ($menu && wp_get_nav_menu_object($menu)) {
        $items = wp_get_nav_menu_items($menu) ?: [];
        foreach (['streams' => 'Streams', 'learn' => 'Learning', 'sign-in' => 'Sign in'] as $slug => $label) {
            $page = get_page_by_path($slug); $existing = 0;
            foreach ($items as $item) {
                if (($item->object === 'page' && (int) $item->object_id === $page->ID) || untrailingslashit($item->url) === untrailingslashit(get_permalink($page))) $existing = $item->ID;
            }
            if ($existing) continue;
            $id = wp_update_nav_menu_item($menu, 0, ['menu-item-title' => $label, 'menu-item-object' => 'page', 'menu-item-object-id' => $page->ID, 'menu-item-type' => 'post_type', 'menu-item-status' => 'publish']);
            if (is_wp_error($id)) WP_CLI::error($id->get_error_message());
            if ($slug === 'sign-in') {
                update_post_meta($id, '_nta_member_menu_label', 'My account');
                update_post_meta($id, '_nta_member_menu_page', get_page_by_path('account')->ID);
            }
            WP_CLI::log('Added editable menu entry: ' . $label);
        }
        update_option('nta_platform_navigation_initialized', 1, false);
    } else WP_CLI::warning('Choose a Header menu in Header Settings, then add Streams, Learning and Sign in under Appearance → Menus. No links will be injected.');
}
wp_mkdir_p(WPMU_PLUGIN_DIR);
$legacy = WPMU_PLUGIN_DIR . '/nta-streams-redirect.php';
if (is_file($legacy)) {
    // Preserve the old redirect for rollback; it would otherwise hide the new hub.
    if (!rename($legacy, $legacy . '.disabled-' . gmdate('YmdHis'))) WP_CLI::error('Could not retire the old Streams redirect.');
    WP_CLI::log('Retired legacy Streams → Meetings redirect');
}
$guard_source = __DIR__ . '/mu-plugins/nta-live-cache-bypass.php';
$guard_destination = WPMU_PLUGIN_DIR . '/nta-live-cache-bypass.php';
if ($link_packages) {
    $linked = nta_platform_link_package($guard_source, $guard_destination, $backup_root . '/mu-plugins');
    if (is_wp_error($linked)) WP_CLI::error($linked->get_error_message());
} elseif (is_link($guard_destination)) {
    if (realpath($guard_destination) !== realpath($guard_source)) WP_CLI::error('Cache guard link points outside this repository.');
} elseif (!copy($guard_source, $guard_destination)) WP_CLI::error('Cannot install cache guard.');
require_once __DIR__ . '/lib/breeze-settings.php';
$breeze = nta_platform_configure_breeze();
if (is_wp_error($breeze)) WP_CLI::error($breeze->get_error_message());
if ($breeze) WP_CLI::log('Updated Breeze dynamic-page and script exclusions; unrelated settings preserved.');
update_option('nta_streams_flush', 1); update_option('nta_learning_flush', 1);
if ($link_packages) WP_CLI::log('Plugin and cache-guard files now follow repository deployments automatically.');
WP_CLI::success('Platform installed. Run wp rewrite flush, then configure credentials, feedback destinations and cache exclusions. Existing posts and settings were preserved.');
