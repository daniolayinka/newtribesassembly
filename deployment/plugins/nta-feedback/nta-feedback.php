<?php
/**
 * Plugin Name: NTA Feedback
 * Description: Private stream conversations, responder access and reply notifications.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
add_action('init', function () {
    register_post_type('nta_feedback', ['labels' => ['name' => 'Feedback', 'singular_name' => 'Feedback'], 'public' => false, 'show_ui' => true,
        'menu_icon' => 'dashicons-format-chat', 'supports' => ['title'], 'capabilities' => ['edit_posts' => 'manage_options', 'edit_post' => 'manage_options', 'read_post' => 'manage_options', 'delete_post' => 'manage_options', 'create_posts' => 'do_not_allow']]);
});
add_action('admin_menu', function () {
    add_options_page('Feedback settings', 'Feedback settings', 'manage_options', 'nta-feedback', function () {
        echo '<div class="wrap"><h1>Feedback notifications</h1><form method="post" action="options.php">'; settings_fields('nta_feedback');
        echo '<p><label>Legacy WhatsApp destination (existing records only)<br><input name="nta_feedback_whatsapp" value="' . esc_attr(get_option('nta_feedback_whatsapp')) . '" placeholder="234…" class="regular-text"></label></p>';
        echo '<p><label>Church feedback email<br><input type="email" name="nta_feedback_email" value="' . esc_attr(get_option('nta_feedback_email')) . '" class="regular-text"></label></p>';
        echo '<p>New stream feedback is delivered to the frontend support inbox. Configure mail transport for invitations, verification and reply notifications. WhatsApp is retained only for historical records.</p>'; submit_button(); echo '</form></div>';
    });
});
/** Historical WhatsApp settings are independent of member authentication. */
function nta_feedback_legacy_phone($value) {
    $phone = preg_replace('/[\s().-]/', '', (string) $value);
    if (preg_match('/^0[789]\d{9}$/D', $phone)) $phone = '+234' . substr($phone, 1);
    elseif (preg_match('/^234[789]\d{9}$/D', $phone)) $phone = '+' . $phone;
    if (str_starts_with($phone, '+234') && !preg_match('/^\+234[789]\d{9}$/D', $phone)) return '';
    return preg_match('/^\+[1-9]\d{7,14}$/D', $phone) ? $phone : '';
}
add_action('admin_init', function () {
    register_setting('nta_feedback', 'nta_feedback_whatsapp', ['sanitize_callback' => function ($value) {
        $phone = nta_feedback_legacy_phone($value);
        if ($value && !$phone) add_settings_error('nta_feedback_whatsapp', 'invalid', 'Enter a valid international WhatsApp number.');
        return ltrim($phone, '+');
    }]);
    register_setting('nta_feedback', 'nta_feedback_email', ['sanitize_callback' => 'sanitize_email']);
});
function nta_feedback_channels() {
    return ['whatsapp' => (bool) get_option('nta_feedback_whatsapp'), 'email' => (bool) is_email(get_option('nta_feedback_email'))];
}
function nta_feedback_result($id) {
    $data = get_post_meta($id, '_nta_feedback_data', true); $result = ['id' => $id, 'reference' => 'NTA-' . $id, 'status' => get_post_meta($id, '_nta_feedback_delivery', true)];
    if (($data['channel'] ?? '') === 'whatsapp') {
        $text = 'Stream: ' . $data['event_title'] . "\nEvent date: " . $data['event_date'] . "\nSubmitted: " . $data['submitted'] . "\nName: " . $data['name'] . "\nMember: " . $data['user_id'] . "\n";
        if ($data['email']) $text .= 'Email: ' . $data['email'] . "\n";
        $text .= 'Contact me back: ' . ($data['follow_up'] ? 'Yes' : 'No') . "\n\nFeedback:\n" . get_post_field('post_content', $id) . "\n\nReference: NTA-" . $id;
        $result['whatsappUrl'] = 'https://api.whatsapp.com/send?phone=' . rawurlencode(get_option('nta_feedback_whatsapp')) . '&text=' . rawurlencode($text);
    }
    return $result;
}
require_once __DIR__ . '/conversations.php';
require_once __DIR__ . '/responders.php';
add_action('add_meta_boxes', function () {
    add_meta_box('nta-feedback-record', 'Feedback record', function ($post) {
        echo '<p>' . nl2br(esc_html($post->post_content)) . '</p><dl>';
        foreach ((array) get_post_meta($post->ID, '_nta_feedback_data', true) as $key => $value) echo '<dt><strong>' . esc_html(ucwords(str_replace('_', ' ', $key))) . '</strong></dt><dd>' . esc_html(is_bool($value) ? ($value ? 'Yes' : 'No') : $value) . '</dd>';
        echo '<dt><strong>Delivery</strong></dt><dd>' . esc_html(get_post_meta($post->ID, '_nta_feedback_delivery', true)) . '</dd></dl>';
    }, 'nta_feedback');
});
// Feedback remains accessible when another module is inactive, with submission disabled.
add_action('admin_notices', function () {
    if (current_user_can('manage_options') && (!function_exists('nta_stream_payload') || !function_exists('nta_member_finish'))) echo '<div class="notice notice-warning"><p>NTA Feedback needs NTA Streams &amp; Events and NTA Membership for new submissions. Existing feedback is preserved.</p></div>';
});
