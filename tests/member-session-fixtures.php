<?php
if (!defined('WP_CLI') || !WP_CLI) exit('Local CLI only.');
if (!str_ends_with(wp_parse_url(home_url(),PHP_URL_HOST),'.test')) exit;
$admin = wp_insert_user(['user_login'=>'nta_staff_fixture_'.wp_generate_password(8,false),'user_pass'=>wp_generate_password(30),'role'=>'administrator']);
$pass = wp_generate_password(32,true,true);
$member = wp_insert_user(['user_login'=>'nta_member_fixture_'.wp_generate_password(8,false),'user_pass'=>$pass,'role'=>'subscriber','display_name'=>'Independent member fixture','user_email'=>'nta-dual-session-'.wp_generate_password(8,false).'@example.invalid']);
update_user_meta($member,'_nta_email_verified',1);
$expires=time()+3600; $token=WP_Session_Tokens::get_instance($admin)->create($expires);
$data=['admin'=>$admin,'member'=>$member,'email'=>get_userdata($member)->user_email,'password'=>$pass,'expires'=>$expires,'cookies'=>[
 ['name'=>SECURE_AUTH_COOKIE,'value'=>wp_generate_auth_cookie($admin,$expires,'secure_auth',$token),'path'=>ADMIN_COOKIE_PATH],
 ['name'=>LOGGED_IN_COOKIE,'value'=>wp_generate_auth_cookie($admin,$expires,'logged_in',$token),'path'=>'/']]];
file_put_contents('/tmp/nta-dual-session-fixture.json',wp_json_encode($data));chmod('/tmp/nta-dual-session-fixture.json',0600);
echo 'Prepared temporary independent session fixtures.';
