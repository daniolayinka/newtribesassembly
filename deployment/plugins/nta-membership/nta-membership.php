<?php
/**
 * Plugin Name: NTA Membership
 * Description: Shared WordPress member accounts, Google sign-in and verified phone access.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
function nta_member_setting($key) { return defined($key) ? constant($key) : ''; }
function nta_member_phone($value) {
    $phone = preg_replace('/[\s().-]/', '', (string) $value);
    if (preg_match('/^0[789]\d{9}$/D', $phone)) $phone = '+234' . substr($phone, 1);
    elseif (preg_match('/^234[789]\d{9}$/D', $phone)) $phone = '+' . $phone;
    if (str_starts_with($phone, '+234') && !preg_match('/^\+234[789]\d{9}$/D', $phone)) return '';
    return preg_match('/^\+[1-9]\d{7,14}$/D', $phone) ? $phone : '';
}
function nta_member_phone_user($phone) {
    $users = get_users(['meta_key' => '_nta_verified_phone', 'meta_value' => $phone, 'number' => 1]);
    return $users[0] ?? null;
}
/** Staff retain the normal WordPress login; member sessions stay on the public site. */
function nta_member_is_staff($user = null) {
    $user = $user ?: wp_get_current_user();
    return user_can($user, 'manage_options') || user_can($user, 'edit_posts');
}
function nta_member_return($value = '') {
    $fallback = home_url('/account/');
    $url = wp_validate_redirect($value, $fallback) ?: $fallback;
    $path = rawurldecode(wp_parse_url($url, PHP_URL_PATH) ?: '/');
    if (preg_match('~/(?:wp-admin(?:/|$)|wp-login\.php(?:/|$))~i', $path)) return $fallback;
    return $url;
}
/** Public member authentication is independent of WordPress staff cookies. */
function nta_member_public_context() {
    if ((defined('WP_CLI') && WP_CLI) || wp_doing_cron()) return false;
    $path = wp_parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (str_contains($path, '/wp-admin/')) {
        $action = is_string($_REQUEST['action'] ?? null) ? $_REQUEST['action'] : '';
        return basename($path) === 'admin-post.php' && in_array($action, ['nta_member', 'nta_google_callback', 'nta_member_logout'], true);
    }
    if (basename($path) === 'wp-login.php') return false;
    $rest = is_string($_GET['rest_route'] ?? null) ? $_GET['rest_route'] : '';
    if (str_contains($path, '/wp-json/') || $rest) return str_contains($path, '/wp-json/nta/v1/') || str_starts_with($rest, '/nta/v1/');
    return !is_admin();
}
// A distinct cookie hash isolates membership while preserving the logged-in
// prefix recognized by Breeze/Varnish cache bypass rules.
function nta_member_cookie_name() { return 'wordpress_logged_in_' . md5('nta_member:' . COOKIEHASH); }
function nta_member_cookie_user($cookie) {
    $id = $cookie ? wp_validate_auth_cookie($cookie, 'logged_in') : false;
    return $id && !nta_member_is_staff($id) && !get_user_meta($id, '_nta_member_disabled', true) ? (int) $id : 0;
}
add_action('plugins_loaded', function () {
    if (!nta_member_public_context()) return;
    // WordPress nonce/session helpers read LOGGED_IN_COOKIE. Remap it only for
    // this request; do not send, replace or clear the browser's staff cookie.
    if (isset($_COOKIE[nta_member_cookie_name()])) $_COOKIE[LOGGED_IN_COOKIE] = $_COOKIE[nta_member_cookie_name()];
    else unset($_COOKIE[LOGGED_IN_COOKIE]);
}, 0);
add_filter('determine_current_user', function ($id) {
    if (!nta_member_public_context()) return $id;
    return nta_member_cookie_user($_COOKIE[nta_member_cookie_name()] ?? '');
}, 99);
function nta_member_finish($user_id) {
    if (nta_member_is_staff($user_id)) nta_member_redirect('staff');
    if (get_user_meta($user_id, '_nta_member_disabled', true)) nta_member_redirect('credentials');
    $expires = time() + 90 * DAY_IN_SECONDS;
    $token = WP_Session_Tokens::get_instance($user_id)->create($expires);
    $cookie = wp_generate_auth_cookie($user_id, $expires, 'logged_in', $token);
    setcookie(nta_member_cookie_name(), $cookie, ['expires' => $expires, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE[nta_member_cookie_name()] = $cookie; $_COOKIE[LOGGED_IN_COOKIE] = $cookie;
    wp_set_current_user($user_id);
    do_action('nta_member_login', $user_id);
}
function nta_member_logout_url() {
    return wp_nonce_url(admin_url('admin-post.php?action=nta_member_logout'), 'nta_member_logout');
}
function nta_member_logout() {
    check_admin_referer('nta_member_logout');
    $cookie = $_COOKIE[nta_member_cookie_name()] ?? '';
    $id = nta_member_cookie_user($cookie);
    $parts = wp_parse_auth_cookie($cookie, 'logged_in');
    if ($id && $parts) WP_Session_Tokens::get_instance($id)->destroy($parts['token']);
    setcookie(nta_member_cookie_name(), '', ['expires' => time() - 3600, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
    unset($_COOKIE[nta_member_cookie_name()], $_COOKIE[LOGGED_IN_COOKIE]);
    wp_set_current_user(0);
    wp_safe_redirect(home_url('/sign-in/')); exit;
}
add_action('admin_post_nta_member_logout', 'nta_member_logout');
add_action('admin_post_nopriv_nta_member_logout', 'nta_member_logout');
function nta_member_rate($bucket, $limit, $seconds) {
    $key = 'nta_member_rate_' . hash_hmac('sha256', $bucket, wp_salt('nonce'));
    $value = get_transient($key); $count = $value ? (int) $value['count'] : 0;
    if ($count >= $limit) return false;
    $expires = $value ? $value['expires'] : time() + $seconds;
    set_transient($key, ['count' => $count + 1, 'expires' => $expires], max(1, $expires - time()));
    return true;
}
function nta_member_ip() { return $_SERVER['REMOTE_ADDR'] ?? 'unknown'; }
function nta_member_twilio_ready() { return nta_member_setting('NTA_TWILIO_SID') && nta_member_setting('NTA_TWILIO_TOKEN') && nta_member_setting('NTA_TWILIO_VERIFY_SERVICE'); }
function nta_member_verify($phone, $code = '') {
    if (!nta_member_twilio_ready()) return false;
    $body = ['To' => $phone];
    if ($code) $body['Code'] = $code; else $body['Channel'] = 'sms';
    $url = 'https://verify.twilio.com/v2/Services/' . rawurlencode(nta_member_setting('NTA_TWILIO_VERIFY_SERVICE')) . ($code ? '/VerificationCheck' : '/Verifications');
    $response = wp_remote_post($url, ['timeout' => 15, 'redirection' => 0,
        'headers' => ['Authorization' => 'Basic ' . base64_encode(nta_member_setting('NTA_TWILIO_SID') . ':' . nta_member_setting('NTA_TWILIO_TOKEN'))], 'body' => $body]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) >= 300) return false;
    $data = json_decode(wp_remote_retrieve_body($response), true);
    return $code ? ($data['status'] ?? '') === 'approved' : ($data['status'] ?? '') === 'pending';
}
function nta_member_redirect($notice, $return = '') {
    wp_safe_redirect(add_query_arg(['notice' => $notice, 'return_to' => nta_member_return($return)], home_url('/sign-in/'))); exit;
}
function nta_member_post() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') wp_die('Use the sign-in form.', '', ['response' => 405]);
    check_admin_referer('nta_member');
    $mode = sanitize_key($_POST['mode'] ?? '');
    $return = nta_member_return(wp_unslash($_POST['return_to'] ?? ''));
    if (!nta_member_rate('ip:' . nta_member_ip(), 30, 15 * MINUTE_IN_SECONDS)) nta_member_redirect('rate', $return);
    if (nta_member_is_staff()) nta_member_redirect('staff');
    if ($mode === 'google') nta_member_google_start($return);
    if (str_starts_with($mode, 'email_')) nta_member_email_post($mode, $return);
    $phone = nta_member_phone(wp_unslash($_POST['phone'] ?? ''));
    $password = wp_unslash($_POST['password'] ?? '');
    if (!$phone) nta_member_redirect('phone', $return);
    if ($mode === 'login') {
        if (!nta_member_rate('login:' . $phone, 10, 15 * MINUTE_IN_SECONDS)) nta_member_redirect('rate', $return);
        $user = nta_member_phone_user($phone);
        // Generic error prevents account enumeration.
        if (!$user || !wp_check_password($password, $user->user_pass, $user->ID)) nta_member_redirect('credentials', $return);
        if (nta_member_is_staff($user)) nta_member_redirect('staff');
        $authenticated = wp_authenticate($user->user_login, $password);
        if (is_wp_error($authenticated)) nta_member_redirect('credentials', $return);
        nta_member_finish($user->ID); wp_safe_redirect($return); exit;
    }
    if ($mode === 'code') {
        if (!nta_member_rate('otp:' . $phone, 3, HOUR_IN_SECONDS) || !nta_member_rate('otp-ip:' . nta_member_ip(), 5, HOUR_IN_SECONDS)) nta_member_redirect('rate', $return);
        nta_member_redirect(nta_member_verify($phone) ? 'code' : 'verify_unavailable', $return);
    }
    if (!in_array($mode, ['register', 'recover', 'link'], true)) nta_member_redirect('credentials', $return);
    if ($mode === 'link' && !is_user_logged_in()) nta_member_redirect('credentials', $return);
    if (($mode !== 'link' || $password !== '') && strlen($password) < 12) nta_member_redirect('password', $return);
    $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    if ($mode === 'register' && !$name) nta_member_redirect('name', $return);
    if (!nta_member_rate('verify:' . $phone, 5, 15 * MINUTE_IN_SECONDS)) nta_member_redirect('rate', $return);
    $code = sanitize_text_field(wp_unslash($_POST['code'] ?? ''));
    if (!preg_match('/^\d{4,10}$/D', $code) || !nta_member_verify($phone, $code)) nta_member_redirect('verification', $return);
    // Unique option claim serializes creation/linking for the same verified number.
    $claim = 'nta_phone_claim_' . hash('sha256', $phone);
    if ((int) get_option($claim) < time() - 30) delete_option($claim);
    if (!add_option($claim, time(), '', false)) nta_member_redirect('busy', $return);
    try {
        $user = nta_member_phone_user($phone);
        if ($mode === 'recover') {
            if (!$user || nta_member_is_staff($user)) nta_member_redirect('credentials', $return);
            wp_set_password($password, $user->ID); WP_Session_Tokens::get_instance($user->ID)->destroy_all();
            nta_member_finish($user->ID);
        } elseif ($mode === 'link') {
            if ($user && $user->ID !== get_current_user_id()) nta_member_redirect('exists', $return);
            $id = get_current_user_id();
            update_user_meta($id, '_nta_verified_phone', $phone);
            if ($password !== '') { wp_set_password($password, $id); nta_member_finish($id); }
        } else {
            if ($user || username_exists('nta_' . substr(hash('sha256', $phone), 0, 24))) nta_member_redirect('exists', $return);
            $id = wp_insert_user(['user_login' => 'nta_' . substr(hash('sha256', $phone), 0, 24), 'user_pass' => $password, 'display_name' => $name, 'role' => 'subscriber']);
            if (is_wp_error($id)) nta_member_redirect('registration', $return);
            update_user_meta($id, '_nta_verified_phone', $phone); nta_member_finish($id);
        }
    } finally { delete_option($claim); }
    wp_safe_redirect($return); exit;
}
add_action('admin_post_nopriv_nta_member', 'nta_member_post'); add_action('admin_post_nta_member', 'nta_member_post');
function nta_member_google_ready() { return nta_member_setting('NTA_GOOGLE_CLIENT_ID') && nta_member_setting('NTA_GOOGLE_CLIENT_SECRET'); }
function nta_member_google_callback_url() { return admin_url('admin-post.php?action=nta_google_callback'); }
function nta_member_google_start($return) {
    if (nta_member_is_staff()) nta_member_redirect('staff');
    if (!nta_member_google_ready()) nta_member_redirect('google_unavailable', $return);
    $state = bin2hex(random_bytes(32)); $verifier = bin2hex(random_bytes(32)); $binding = bin2hex(random_bytes(32));
    set_transient('nta_oauth_' . hash('sha256', $state), ['binding' => hash('sha256', $binding), 'verifier' => $verifier, 'return' => $return, 'user' => get_current_user_id()], 10 * MINUTE_IN_SECONDS);
    setcookie('nta_oauth', $binding, ['expires' => time() + 600, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
    $url = add_query_arg(['client_id' => nta_member_setting('NTA_GOOGLE_CLIENT_ID'), 'redirect_uri' => nta_member_google_callback_url(), 'response_type' => 'code', 'scope' => 'openid email profile', 'state' => $state,
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'prompt' => 'select_account'], 'https://accounts.google.com/o/oauth2/v2/auth');
    wp_redirect($url); exit;
}
function nta_member_google_callback() {
    $state = sanitize_text_field(wp_unslash($_GET['state'] ?? ''));
    $key = 'nta_oauth_' . hash('sha256', $state); $saved = get_transient($key); delete_transient($key);
    if (!$saved || !hash_equals($saved['binding'], hash('sha256', $_COOKIE['nta_oauth'] ?? '')) || (int) $saved['user'] !== get_current_user_id()) nta_member_redirect('google');
    setcookie('nta_oauth', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
    $response = wp_remote_post('https://oauth2.googleapis.com/token', ['timeout' => 15, 'redirection' => 0, 'body' => ['code' => sanitize_text_field(wp_unslash($_GET['code'] ?? '')), 'client_id' => nta_member_setting('NTA_GOOGLE_CLIENT_ID'), 'client_secret' => nta_member_setting('NTA_GOOGLE_CLIENT_SECRET'), 'redirect_uri' => nta_member_google_callback_url(), 'grant_type' => 'authorization_code', 'code_verifier' => $saved['verifier']]]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) nta_member_redirect('google', $saved['return']);
    $token = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($token['access_token'])) nta_member_redirect('google', $saved['return']);
    // UserInfo is obtained directly from Google over TLS using this code's token.
    $response = wp_remote_get('https://openidconnect.googleapis.com/v1/userinfo', ['timeout' => 15, 'redirection' => 0, 'headers' => ['Authorization' => 'Bearer ' . $token['access_token']]]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) nta_member_redirect('google', $saved['return']);
    $identity = json_decode(wp_remote_retrieve_body($response), true);
    if (empty($identity['sub']) || ($identity['email_verified'] ?? false) !== true || !is_email($identity['email'] ?? '')) nta_member_redirect('google', $saved['return']);
    $claim = 'nta_google_claim_' . hash('sha256', $identity['sub']);
    if ((int) get_option($claim) < time() - 30) delete_option($claim);
    if (!add_option($claim, time(), '', false)) nta_member_redirect('busy', $saved['return']);
    try {
        $users = get_users(['meta_key' => '_nta_google_sub', 'meta_value' => $identity['sub'], 'number' => 1]); $user = $users[0] ?? null;
        if (($user && nta_member_is_staff($user)) || ($saved['user'] && nta_member_is_staff((int) $saved['user']))) nta_member_redirect('staff', $saved['return']);
        if ($saved['user']) {
            if ($user && $user->ID !== (int) $saved['user']) nta_member_redirect('exists', $saved['return']);
            $owner = email_exists($identity['email']);
            if ($owner && $owner !== (int) $saved['user']) nta_member_redirect('exists', $saved['return']);
            $id = (int) $saved['user'];
            if (!get_userdata($id)->user_email) wp_update_user(['ID' => $id, 'user_email' => $identity['email']]);
        } elseif ($user) $id = $user->ID;
        else {
            // Never silently merge into an existing local or administrator account.
            $owner = email_exists($identity['email']);
            // Google proves control of the verified email; privileged staff accounts stay isolated.
            if ($owner) {
                if (nta_member_is_staff($owner) || get_user_meta($owner, '_nta_member_disabled', true)) nta_member_redirect('credentials', $saved['return']);
                $id = $owner;
            } else {
            $id = wp_insert_user(['user_login' => 'google_' . substr(hash('sha256', $identity['sub']), 0, 24), 'user_pass' => wp_generate_password(40, true, true), 'user_email' => $identity['email'], 'display_name' => sanitize_text_field($identity['name'] ?? 'Member'), 'role' => 'subscriber']);
            if (is_wp_error($id)) nta_member_redirect('registration', $saved['return']);
            }
        }
        update_user_meta($id, '_nta_email_verified', 1);
        update_user_meta($id, '_nta_google_sub', $identity['sub']); update_user_meta($id, '_nta_google_email', $identity['email']);
        nta_member_finish($id);
    } finally { delete_option($claim); }
    wp_safe_redirect($saved['return']); exit;
}
add_action('admin_post_nta_google_callback', 'nta_member_google_callback'); add_action('admin_post_nopriv_nta_google_callback', 'nta_member_google_callback');
add_action('template_redirect', function () {
    if (is_page(['sign-in', 'account', 'learn', 'support']) || is_user_logged_in()) { if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true); nocache_headers(); }
});
add_action('admin_notices', function () {
    if (!current_user_can('manage_options') || !in_array(get_current_screen()->id ?? '', ['plugins', 'dashboard'], true)) return;
    if (!nta_member_google_ready()) echo '<div class="notice notice-warning"><p>NTA Membership: configure Google OAuth in wp-config.php and a working mail transport for email verification, password recovery and responder invitations. See deployment/PLATFORM.md.</p></div>';
});

add_filter('rest_post_dispatch', function ($response, $server, $request) {
    if (preg_match('~^/nta/v1/(?:feedback|learning)(?:/|$)~', $request->get_route())) $response->header('Cache-Control', 'private, no-store, max-age=0');
    return $response;
}, 10, 3);

// Frontend members have no dashboard or WordPress toolbar. Form handlers and
// AJAX remain available for authenticated frontend actions, including OAuth.
add_filter('show_admin_bar', function ($show) { return nta_member_public_context() || (is_user_logged_in() && !nta_member_is_staff()) ? false : $show; });
add_action('admin_init', function () {
    if (!is_user_logged_in() || nta_member_is_staff() || wp_doing_ajax()) return;
    global $pagenow;
    if ($pagenow === 'admin-post.php') return;
    wp_safe_redirect(home_url('/account/')); exit;
}, 0);
add_filter('login_redirect', function ($redirect, $requested, $user) {
    if (!($user instanceof WP_User)) return $redirect;
    return nta_member_is_staff($user) ? $redirect : home_url('/account/');
}, 10, 3);
add_filter('authenticate', function ($user) {
    global $pagenow;
    if ($pagenow === 'wp-login.php' && ($_REQUEST['action'] ?? 'login') === 'login' && $user instanceof WP_User && !nta_member_is_staff($user)) {
        return new WP_Error('nta_member_login', 'Please use the <a href="' . esc_url(home_url('/sign-in/')) . '">member sign-in page</a>.');
    }
    return $user;
}, 99);
add_action('template_redirect', function () {
    if (is_user_logged_in() && nta_member_is_staff() && is_page(['account', 'sign-in'])) { wp_safe_redirect(admin_url()); exit; }
}, 0);

require_once __DIR__ . '/navigation.php';

require_once __DIR__ . '/email.php';
