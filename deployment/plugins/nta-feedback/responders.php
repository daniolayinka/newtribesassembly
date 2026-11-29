<?php
defined('ABSPATH') || exit;
add_action('admin_menu', function () {
    add_users_page('Support responders', 'Support responders', 'manage_options', 'nta-responders', function () {
        if (!current_user_can('create_users') || !current_user_can('promote_users')) wp_die('You cannot manage responders.');
        echo '<div class="wrap"><h1>Support responders</h1><p>Responders use their own <a href="' . esc_url(home_url('/support/')) . '">frontend workspace</a>. They have no WordPress admin access. All active responders can read and answer the inbox; assignment identifies the person handling a conversation.</p>';
        if (isset($_GET['result'])) { $messages = ['invited' => 'Invitation accepted by the email system.', 'mail_failed' => 'Account saved, but the email system could not accept the invitation. Configure mail transport and resend.', 'saved' => 'Responder updated.', 'invalid' => 'Choose a valid name and email. Staff accounts cannot be converted into responders.']; echo '<div class="notice notice-info"><p>' . esc_html($messages[sanitize_key($_GET['result'])] ?? 'Request completed.') . '</p></div>'; }
        echo '<h2>Invite a responder</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'; wp_nonce_field('nta_responders');
        echo '<input type="hidden" name="action" value="nta_responders"><input type="hidden" name="task" value="invite"><p><label>Name <input name="name" required class="regular-text"></label></p><p><label>Email <input type="email" name="email" required class="regular-text"></label></p>'; submit_button('Create and send invitation'); echo '</form><h2>Responder access</h2><table class="widefat striped"><thead><tr><th>Name</th><th>Email</th><th>Access</th><th>Manage</th></tr></thead><tbody>';
        foreach (get_users(['role' => 'nta_responder']) as $user) {
            $disabled = get_user_meta($user->ID, '_nta_member_disabled', true);
            echo '<tr><td>' . esc_html($user->display_name) . '</td><td>' . esc_html($user->user_email) . '</td><td>' . ($disabled ? 'Disabled' : (nta_member_email_verified($user->ID) ? 'Active' : 'Invitation pending')) . '</td><td><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'; wp_nonce_field('nta_responders');
            echo '<input type="hidden" name="action" value="nta_responders"><input type="hidden" name="user" value="' . (int) $user->ID . '"><button class="button" name="task" value="' . ($disabled ? 'enable' : 'disable') . '">' . ($disabled ? 'Enable' : 'Disable') . '</button> <button class="button" name="task" value="resend">Resend invitation</button> <button class="button" name="task" value="remove">Remove responder access</button></form></td></tr>';
        }
        echo '</tbody></table><p>Removing responder access keeps their member account and conversation history. Disabling access invalidates their current sessions.</p></div>';
    });
});
add_action('admin_post_nta_responders', function () {
    if (!current_user_can('manage_options') || !current_user_can('create_users') || !current_user_can('promote_users')) wp_die('You cannot manage responders.', '', ['response' => 403]);
    check_admin_referer('nta_responders');
    $task = sanitize_key($_POST['task'] ?? ''); $result = 'saved';
    if ($task === 'invite') {
        $email = sanitize_email(wp_unslash($_POST['email'] ?? '')); $name = sanitize_text_field(wp_unslash($_POST['name'] ?? ''));
        $id = email_exists($email); $user = $id ? get_userdata($id) : null;
        if (!$name || !is_email($email) || ($user && (nta_member_is_staff($user) || array_diff($user->roles, ['subscriber', 'nta_responder'])))) $result = 'invalid';
        else {
            if (!$id) $id = wp_insert_user(['user_login' => 'support_' . bin2hex(random_bytes(12)), 'user_email' => $email, 'user_pass' => wp_generate_password(40, true), 'display_name' => $name, 'role' => 'nta_responder']);
            if (is_wp_error($id)) $result = 'invalid';
            else {
                $user = get_userdata($id); $user->add_role('nta_responder'); delete_user_meta($id, '_nta_member_disabled');
                update_user_meta($id, '_nta_responder_invited_by', get_current_user_id());
                $result = nta_member_recovery_mail($user, true) ? 'invited' : 'mail_failed';
            }
        }
    } else {
        $id = absint($_POST['user'] ?? 0); $user = get_userdata($id);
        if (!$user || !in_array('nta_responder', $user->roles, true) || nta_member_is_staff($user)) $result = 'invalid';
        elseif ($task === 'resend') $result = nta_member_recovery_mail($user, true) ? 'invited' : 'mail_failed';
        elseif ($task === 'enable') delete_user_meta($id, '_nta_member_disabled');
        elseif (in_array($task, ['disable', 'remove'], true)) {
            if ($task === 'disable') update_user_meta($id, '_nta_member_disabled', 1);
            else { $user->remove_role('nta_responder'); if (!$user->roles) $user->add_role('subscriber'); }
            WP_Session_Tokens::get_instance($id)->destroy_all();
        }
    }
    wp_safe_redirect(add_query_arg(['page' => 'nta-responders', 'result' => $result], admin_url('users.php'))); exit;
});
add_filter('template_include', function ($template) {
    if (is_page() && get_page_uri(get_queried_object_id()) === 'support/sign-in') return locate_template('page-sign-in.php') ?: $template;
    return $template;
});
