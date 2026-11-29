<?php
/** Merge required dynamic routes without changing unrelated Breeze configuration. */
defined('ABSPATH') || exit;
function nta_platform_breeze_rules() {
    return array_map(static fn($path) => home_url('/' . $path) . '(.*)', ['streams', 'meetings', 'sign-in', 'account', 'learn', 'support', 'contact', 'events', 'courses', 'lessons', 'learning-paths', 'wp-json/nta/v1/']);
}
function nta_platform_configure_breeze() {
    if (!class_exists('Breeze_ConfigCache') || !class_exists('Breeze_Options_Reader')) return false;
    $advanced = (array) get_option('breeze_advanced_settings', []);
    $advanced['breeze-exclude-urls'] = array_values(array_unique(array_merge((array) ($advanced['breeze-exclude-urls'] ?? []), nta_platform_breeze_rules())));
    update_option('breeze_advanced_settings', $advanced);
    $files = (array) get_option('breeze_file_settings', []);
    foreach (['breeze-exclude-js', 'no-breeze-no-delay-js'] as $key) $files[$key] = array_values(array_unique(array_merge((array) ($files[$key] ?? []), ['streams.js', 'platform.js', 'chat.js'])));
    update_option('breeze_file_settings', $files);
    Breeze_Options_Reader::fetch_all_saved_settings();
    if (Breeze_ConfigCache::write_config_cache(false, false) === false) return new WP_Error('breeze_config', 'Breeze settings were saved but its cache configuration could not be regenerated.');
    return true;
}
