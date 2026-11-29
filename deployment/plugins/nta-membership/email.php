<?php
/** Email membership shares the isolated public cookie; staff login remains separate. */
defined('ABSPATH') || exit;
function nta_member_email_verified($id) {
    return (bool) (get_user_meta($id, '_nta_email_verified', true) || get_user_meta($id, '_nta_google_email', true));
}
function nta_member_send_verification($id) {
    $user = get_userdata($id);
    if (!$user || !is_email($user->user_email)) return false;
    $token = bin2hex(random_bytes(32));
    update_user_meta($id, '_nta_email_verification', ['hash' => hash('sha256', $token), 'expires' => time() + DAY_IN_SECONDS]);
    $url = add_query_arg(['action' => 'nta_email_verify', 'user' => $id, 'token' => $token], admin_url('admin-post.php'));
    return wp_mail($user->user_email, 'Verify your New Tribes Assembly email', "Please verify your email to receive conversation notifications and access learning.\n\n" . $url . "\n\nThis link expires in 24 hours. If you did not register, ignore this email.");
}
add_action('admin_post_nta_email_verify', 'nta_member_email_verify');
add_action('admin_post_nopriv_nta_email_verify', 'nta_member_email_verify');
function nta_member_email_verify() {
    $id = absint($_GET['user'] ?? 0); $saved = get_user_meta($id, '_nta_email_verification', true);
    $token = sanitize_text_field(wp_unslash($_GET['token'] ?? ''));
    if (!$saved || ($saved['expires'] ?? 0) < time() || !hash_equals($saved['hash'], hash('sha256', $token))) nta_member_redirect('verify_email_invalid');
    update_user_meta($id, '_nta_email_verified', 1); delete_user_meta($id, '_nta_email_verification');
    // A forwarded verification link never logs its recipient into another person's account.
    nta_member_redirect('email_verified');
}
function nta_member_recovery_mail($user, $invite = false) {
    $key = get_password_reset_key($user);
    if (is_wp_error($key)) return false;
    $url = add_query_arg(['mode' => 'reset', 'key' => $key, 'login' => $user->user_login, 'return_to' => home_url($invite ? '/support/' : '/account/')], home_url($invite ? '/support/sign-in/' : '/sign-in/'));
    return wp_mail($user->user_email, $invite ? 'Your New Tribes Assembly responder invitation' : 'Reset your New Tribes Assembly password', ($invite ? "You have been invited to the support team. Set your password to open your responder workspace. You may also use Google with this same email.\n\n" : "Use this link to reset your password:\n\n") . $url . "\n\nIgnore this email if you were not expecting it.");
}
function nta_member_email_post($mode, $return) {
    $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
    $password = wp_unslash($_POST['password'] ?? '');
    if ($mode === 'email_reset') {
        $user = check_password_reset_key(sanitize_text_field(wp_unslash($_POST['key'] ?? '')), sanitize_user(wp_unslash($_POST['login'] ?? '')));
        if (is_wp_error($user) || nta_member_is_staff($user) || get_user_meta($user->ID, '_nta_member_disabled', true)) nta_member_redirect('reset_invalid', $return);
        if (strlen($password) < 12) nta_member_redirect('password', $return);
        reset_password($user, $password);
        update_user_meta($user->ID, '_nta_email_verified', 1);
        WP_Session_Tokens::get_instance($user->ID)->destroy_all();
        nta_member_finish($user->ID); wp_safe_redirect($return); exit;
    }
    if ($mode === 'email_verify_send') {
        if (is_user_logged_in() && nta_member_rate('verify-email:' . get_current_user_id(), 3, HOUR_IN_SECONDS)) nta_member_send_verification(get_current_user_id());
        wp_safe_redirect(add_query_arg('verification', 'sent', home_url('/account/'))); exit;
    }
    if (!is_email($email)) nta_member_redirect('email', $return);
    if (!nta_member_rate('email:' . strtolower($email), 10, 15 * MINUTE_IN_SECONDS)) nta_member_redirect('rate', $return);
    $user = get_user_by('email', $email);
    if ($mode === 'email_recover') {
        if ($user && !nta_member_is_staff($user) && !get_user_meta($user->ID, '_nta_member_disabled', true) && nta_member_rate('recovery:' . $user->ID, 3, HOUR_IN_SECONDS)) nta_member_recovery_mail($user);
        nta_member_redirect('recovery_sent', $return);
    }
    if ($mode === 'email_login') {
        if (!$user || nta_member_is_staff($user) || get_user_meta($user->ID, '_nta_member_disabled', true)) nta_member_redirect('credentials', $return);
        $auth = wp_authenticate($user->user_login, $password);
        if (is_wp_error($auth)) nta_member_redirect('credentials', $return);
        nta_member_finish($user->ID); wp_safe_redirect($return); exit;
    }
    if ($mode !== 'email_register') nta_member_redirect('credentials', $return);
    if (strlen($password) < 12) nta_member_redirect('password', $return);
    $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
    if (!$name) nta_member_redirect('name', $return);
    if ($user) nta_member_redirect('exists', $return);
    $id = wp_insert_user(['user_login' => 'email_' . bin2hex(random_bytes(12)), 'user_email' => $email, 'user_pass' => $password, 'display_name' => $name, 'role' => 'subscriber']);
    if (is_wp_error($id)) nta_member_redirect('registration', $return);
    update_user_meta($id, '_nta_email_verified', 0);
    update_user_meta($id, '_nta_verification_mail_sent', nta_member_send_verification($id) ? 1 : 0);
    nta_member_finish($id); wp_safe_redirect($return); exit;
}
// Sensitive learning and profile features require a proven email for email-created accounts.
add_filter('rest_pre_dispatch', function ($result, $server, $request) {
    if (str_starts_with($request->get_route(), '/nta/v1/learning/') && is_user_logged_in() && metadata_exists('user', get_current_user_id(), '_nta_email_verified') && !nta_member_email_verified(get_current_user_id())) return new WP_Error('verify_email', 'Verify your email from My account before recording learning progress.', ['status' => 403]);
    return $result;
}, 10, 3);
// Bind logged-out auth nonces to this browser, preventing login/signup CSRF.
add_action('init', function () {
    $path = wp_parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '';
    $action = is_string($_REQUEST['action'] ?? null) ? $_REQUEST['action'] : '';
    if ((!str_ends_with($path, '/sign-in/') && $action !== 'nta_member') || is_user_logged_in()) return;
    if (!preg_match('/^[a-f0-9]{64}$/D', $_COOKIE['nta_auth_guest'] ?? '')) {
        $value = bin2hex(random_bytes(32));
        setcookie('nta_auth_guest', $value, ['expires' => time() + DAY_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
        $_COOKIE['nta_auth_guest'] = $value;
    }
}, 1);
add_filter('nonce_user_logged_out', function ($uid, $action) {
    if ($action !== 'nta_member') return $uid;
    return substr(hash_hmac('sha256', $_COOKIE['nta_auth_guest'] ?? '', wp_salt('nonce')), 0, 15);
}, 10, 2);
