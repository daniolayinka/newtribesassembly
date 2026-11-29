<?php
if (!defined('WP_CLI') || !WP_CLI || !str_ends_with(wp_parse_url(home_url(),PHP_URL_HOST), '.test')) exit('Local .test only.');
$pass = wp_generate_password(32, true); $users = [];
foreach (['member' => 'A visitor', 'responder' => 'Support team'] as $role => $name) {
    $id = wp_insert_user(['user_login' => 'nta_chat_test_' . $role . '_' . wp_generate_password(6,false), 'user_pass' => $pass, 'display_name' => $name, 'user_email' => 'nta-chat-' . $role . '-' . wp_generate_password(6,false) . '@example.invalid', 'role' => $role === 'responder' ? 'nta_responder' : 'subscriber']);
    update_user_meta($id, '_nta_email_verified', 1); $users[$role] = ['id' => $id, 'email' => get_userdata($id)->user_email];
}
$id = wp_insert_post(['post_type' => 'nta_feedback', 'post_status' => 'private', 'post_author' => $users['member']['id'], 'post_title' => '[Chat test] Sunday Worship Service', 'post_content' => 'Hello! The sound seems a little quiet. Could you help?']);
update_post_meta($id, '_nta_feedback_data', ['event_title'=>'Sunday Worship Service','name'=>'A visitor','email'=>$users['member']['email'],'event_date'=>'Sunday, 29 November 2026, 9:00 AM WAT','submitted_utc'=>gmdate('c'),'channel'=>'chat']);
update_post_meta($id, '_nta_chat_latest', $id); update_post_meta($id, '_nta_chat_status', 'new');
$users['thread']=$id;$users['password']=$pass;
file_put_contents('/tmp/nta-chat-http-fixtures.json',wp_json_encode($users));chmod('/tmp/nta-chat-http-fixtures.json',0600);
// Only reserved example.invalid recipients are intercepted; no real mail is sent by the fixtures.
$mu = <<<'MU'
<?php
add_filter('pre_wp_mail', function($pre,$atts) {
    $to = implode(',',(array)$atts['to']);
    if (!str_contains($to,'@example.invalid')) return $pre;
    $path = '/tmp/nta-chat-test-mail.jsonl';
    file_put_contents($path, wp_json_encode($atts)."\n", FILE_APPEND | LOCK_EX); chmod($path,0600); return true;
},10,2);
MU;
file_put_contents(WPMU_PLUGIN_DIR.'/nta-chat-test-mail.php',$mu);
WP_CLI::success('Prepared disposable HTTP and browser fixtures.');
