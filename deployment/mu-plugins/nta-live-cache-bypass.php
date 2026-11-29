<?php
/** Plugin Name: NTA Live Cache Bypass
 * Keeps streaming, membership, private learning and feedback dynamic behind Breeze/Varnish.
 */
$nta_path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$nta_rest = isset($_GET['rest_route']) && is_string($_GET['rest_route']) ? $_GET['rest_route'] : '';
$nta_session_cookie = false;
foreach (array_keys($_COOKIE) as $nta_cookie_name) if (preg_match('/^wordpress_logged_in_[a-f0-9]{32}$/D', $nta_cookie_name)) $nta_session_cookie = true;
if ($nta_session_cookie || preg_match('~^/(?:streams|meetings|sign-in|account|learn|support|contact)(?:/|$)|^/(?:events|courses|lessons|learning-paths)(?:/|$)|^/wp-json/nta/v1/(?:stream|feedback|learning)(?:/|$)~', $nta_path) || preg_match('~^/nta/v1/(?:stream|feedback|learning)(?:/|$)~', $nta_rest)) {
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    add_action('init', function () {
        nocache_headers();
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }, 0);
}
add_filter('breeze_filter_js_exclude', function ($scripts) { $scripts[] = 'assets/streams.js'; $scripts[] = 'assets/platform.js'; $scripts[] = 'assets/chat.js'; return $scripts; });
