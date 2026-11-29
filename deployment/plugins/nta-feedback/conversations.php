<?php
defined('ABSPATH') || exit;
add_action('init', function () {
    register_post_type('nta_chat_reply', ['public' => false, 'show_ui' => false, 'supports' => ['editor', 'author'], 'rewrite' => false]);
    add_role('nta_responder', 'Support responder', ['read' => true, 'nta_respond_feedback' => true]);
});
function nta_feedback_responder($id = null) {
    $id = $id ?? get_current_user_id();
    return $id && user_can($id, 'nta_respond_feedback') && !get_user_meta($id, '_nta_member_disabled', true) && function_exists('nta_member_email_verified') && nta_member_email_verified($id);
}
function nta_feedback_can_read($post) {
    return $post && $post->post_type === 'nta_feedback' && is_user_logged_in() && (nta_feedback_responder() || (int) $post->post_author === get_current_user_id());
}
function nta_feedback_messages($id) {
    $post = get_post($id);
    $messages = [['id' => $post->ID, 'sender' => get_the_author_meta('display_name', $post->post_author), 'mine' => (int) $post->post_author === get_current_user_id(), 'text' => $post->post_content, 'at' => get_post_time('c', true, $post)]];
    $replies = get_posts(['post_type' => 'nta_chat_reply', 'post_status' => 'private', 'post_parent' => $id, 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC']);
    foreach ($replies as $reply) $messages[] = ['id' => $reply->ID, 'sender' => get_the_author_meta('display_name', $reply->post_author), 'mine' => (int) $reply->post_author === get_current_user_id(), 'text' => $reply->post_content, 'at' => get_post_time('c', true, $reply), 'responder' => (bool) get_post_meta($reply->ID, '_nta_responder_reply', true)];
    return $messages;
}
function nta_feedback_summary($post) {
    $data = (array) get_post_meta($post->ID, '_nta_feedback_data', true);
    $latest = (int) get_post_meta($post->ID, '_nta_chat_latest', true) ?: $post->ID;
    $value = ['id' => $post->ID, 'reference' => 'NTA-' . $post->ID, 'title' => $data['event_title'] ?? $post->post_title, 'name' => $data['name'] ?? get_the_author_meta('display_name', $post->post_author), 'eventDate' => $data['event_date'] ?? '', 'at' => $data['submitted_utc'] ?? get_post_time('c', true, $post), 'status' => get_post_meta($post->ID, '_nta_chat_status', true) ?: 'new', 'assigned' => (int) get_post_meta($post->ID, '_nta_chat_assigned', true), 'unread' => $latest > (int) get_post_meta($post->ID, '_nta_chat_seen_' . get_current_user_id(), true)];
    if (nta_feedback_responder()) $value['email'] = $data['email'] ?? '';
    return $value;
}
function nta_feedback_notify_reply($post, $text) {
    $user = get_userdata($post->post_author);
    if (!$user || !nta_member_email_verified($user->ID) || !is_email($user->user_email)) return false;
    return wp_mail($user->user_email, 'A reply from New Tribes Assembly [NTA-' . $post->ID . ']', "You have a reply about " . get_post_meta($post->ID, '_nta_feedback_data', true)['event_title'] . ".\n\n" . $text . "\n\nContinue your conversation: " . add_query_arg('conversation', $post->ID, home_url('/account/')));
}
function nta_feedback_create($request) {
    if (!function_exists('nta_stream_payload') || !function_exists('nta_member_rate')) return new WP_Error('dependency', 'Chat is temporarily unavailable.', ['status' => 503]);
    if (!nta_member_rate('chat-create:' . get_current_user_id(), 10, HOUR_IN_SECONDS)) return new WP_Error('rate', 'Please wait before starting more conversations.', ['status' => 429]);
    $body = $request->get_json_params(); $text = sanitize_textarea_field($body['message'] ?? ''); $token = sanitize_text_field($body['token'] ?? '');
    if (!preg_match('/^[a-f0-9-]{32,40}$/D', $token)) return new WP_Error('token', 'Please reopen the chat.', ['status' => 400]);
    if (mb_strlen($text) < 3 || mb_strlen($text) > 4000) return new WP_Error('message', 'Write between 3 and 4,000 characters.', ['status' => 400]);
    $key = 'nta_chat_claim_' . hash('sha256', get_current_user_id() . ':' . $token); $existing = (int) get_option($key);
    if ($existing && nta_feedback_can_read(get_post($existing))) return nta_feedback_summary(get_post($existing));
    $contact = ($body['context'] ?? '') === 'contact';
    $event = $contact ? ['state'=>'contact','id'=>0,'title'=>'General enquiry','occurrence'=>'contact','video'=>'','start'=>time(),'timezone'=>wp_timezone_string()] : nta_stream_payload();
    if (!$contact && (($event['state'] ?? '') !== 'live' || (int) ($body['event'] ?? 0) !== $event['id'] || ($body['occurrence'] ?? '') !== $event['occurrence'])) return new WP_Error('event', 'This stream is no longer live. Your draft is still here. Please send a new enquiry through our contact page.', ['status' => 409]);
    if (!add_option($key, 0, '', false)) return new WP_Error('busy', 'Your message is being saved. Please try again.', ['status' => 409]);
    $user = wp_get_current_user();
    $id = wp_insert_post(['post_type' => 'nta_feedback', 'post_status' => 'private', 'post_author' => $user->ID, 'post_title' => $event['title'] . ' — ' . $user->display_name, 'post_content' => $text], true);
    if (is_wp_error($id)) { delete_option($key); return new WP_Error('save', 'Your message could not be saved. Please try again.', ['status' => 500]); }
    update_post_meta($id, '_nta_feedback_data', ['occurrence' => $event['occurrence'], 'user_id' => $user->ID, 'event_id' => $event['id'], 'event_title' => $event['title'], 'video_id' => $event['video'], 'event_date' => wp_date('l, j F Y, g:i A T', $event['start'], new DateTimeZone($event['timezone'])), 'submitted' => wp_date('j F Y, H:i:s T'), 'submitted_utc' => gmdate('c'), 'name' => $user->display_name, 'email' => $user->user_email, 'channel' => 'chat']);
    update_post_meta($id, '_nta_feedback_delivery', 'inbox'); update_post_meta($id, '_nta_chat_status', 'new'); update_post_meta($id, '_nta_chat_latest', $id);
    update_post_meta($id, '_nta_chat_seen_' . $user->ID, $id); update_option($key, $id, false);
    return nta_feedback_summary(get_post($id));
}
add_action('rest_api_init', function () {
    $member = function () { return is_user_logged_in() ?: new WP_Error('login', 'Sign in to continue your conversation.', ['status' => 401]); };
    register_rest_route('nta/v1', '/feedback', ['methods' => 'POST', 'permission_callback' => $member, 'callback' => 'nta_feedback_create']);
    register_rest_route('nta/v1', '/feedback/conversations', ['methods' => 'GET', 'permission_callback' => $member, 'callback' => function ($request) {
        $args = ['post_type' => 'nta_feedback', 'post_status' => 'private', 'numberposts' => 30, 'orderby' => 'modified', 'order' => 'DESC', 'offset' => max(0, min(10000, (int) $request->get_param('offset')))];
        if (!nta_feedback_responder()) $args['author'] = get_current_user_id();
        return array_map('nta_feedback_summary', get_posts($args));
    }]);
    register_rest_route('nta/v1', '/feedback/conversations/(?P<id>\d+)', [
        ['methods' => 'GET', 'permission_callback' => function ($r) { return nta_feedback_can_read(get_post((int) $r['id'])); }, 'callback' => function ($r) {
            $post = get_post((int) $r['id']); $messages = nta_feedback_messages($post->ID);
            update_post_meta($post->ID, '_nta_chat_seen_' . get_current_user_id(), end($messages)['id']);
            return ['conversation' => nta_feedback_summary($post), 'messages' => $messages];
        }],
        ['methods' => 'POST', 'permission_callback' => function ($r) { return nta_feedback_can_read(get_post((int) $r['id'])); }, 'callback' => function ($r) {
            $post = get_post((int) $r['id']); $body = $r->get_json_params(); $text = sanitize_textarea_field($body['message'] ?? '');
            $token = sanitize_text_field($body['token'] ?? '');
            if (!preg_match('/^[a-f0-9-]{32,40}$/D', $token) || mb_strlen($text) < 1 || mb_strlen($text) > 4000) return new WP_Error('message', 'Write a message of up to 4,000 characters.', ['status' => 400]);
            $key = 'nta_reply_claim_' . hash('sha256', get_current_user_id() . ':' . $post->ID . ':' . $token);
            if ((int) get_option($key)) return ['sent' => true];
            if (!nta_member_rate('chat-reply:' . get_current_user_id(), 60, HOUR_IN_SECONDS)) return new WP_Error('rate', 'Please wait before sending more messages.', ['status' => 429]);
            if (!add_option($key, 0, '', false)) return new WP_Error('busy', 'Your reply is being saved. Try again shortly.', ['status' => 409]);
            $id = wp_insert_post(['post_type' => 'nta_chat_reply', 'post_status' => 'private', 'post_author' => get_current_user_id(), 'post_parent' => $post->ID, 'post_content' => $text], true);
            if (is_wp_error($id)) { delete_option($key); return new WP_Error('save', 'Your reply could not be saved.', ['status' => 500]); }
            $responder = nta_feedback_responder(); update_post_meta($id, '_nta_responder_reply', $responder ? 1 : 0);
            update_post_meta($post->ID, '_nta_chat_status', $responder ? 'awaiting_member' : 'new');
            update_post_meta($post->ID, '_nta_chat_latest', $id); update_post_meta($post->ID, '_nta_chat_seen_' . get_current_user_id(), $id);
            wp_update_post(['ID' => $post->ID]); update_option($key, $id, false);
            if ($responder) update_post_meta($id, '_nta_notification', nta_feedback_notify_reply($post, $text) ? 'accepted' : 'not_sent');
            return ['sent' => true];
        }]
    ]);
    register_rest_route('nta/v1', '/feedback/conversations/(?P<id>\d+)/manage', ['methods' => 'POST', 'permission_callback' => function () { return nta_feedback_responder(); }, 'callback' => function ($r) {
        $post = get_post((int) $r['id']); if (!$post || $post->post_type !== 'nta_feedback') return new WP_Error('missing', 'Conversation not found.', ['status' => 404]);
        $body = $r->get_json_params();
        if (isset($body['assigned'])) { $id = absint($body['assigned']); if ($id && !nta_feedback_responder($id)) return new WP_Error('assignee', 'Choose an active, verified responder.', ['status' => 400]); update_post_meta($post->ID, '_nta_chat_assigned', $id); }
        if (isset($body['status'])) { if (!in_array($body['status'], ['new', 'awaiting_member', 'resolved'], true)) return new WP_Error('status', 'Choose a valid status.', ['status' => 400]); update_post_meta($post->ID, '_nta_chat_status', $body['status']); }
        return nta_feedback_summary($post);
    }]);
    register_rest_route('nta/v1', '/feedback/responders', ['methods' => 'GET', 'permission_callback' => function () { return nta_feedback_responder(); }, 'callback' => function () {
        return array_values(array_map(function ($u) { return ['id' => $u->ID, 'name' => $u->display_name]; }, array_filter(get_users(['role' => 'nta_responder']), function ($u) { return nta_feedback_responder($u->ID); })));
    }]);
});
