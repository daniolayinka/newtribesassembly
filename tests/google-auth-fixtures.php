<?php
if (!defined('WP_CLI') || !WP_CLI || !str_ends_with(wp_parse_url(home_url(), PHP_URL_HOST), '.test')) exit('Local .test only.');
$tag = bin2hex(random_bytes(8));
$data = ['header' => bin2hex(random_bytes(32)), 'newEmail' => 'nta-google-test-new-' . $tag . '@example.invalid', 'existingEmail' => 'nta-google-test-existing-' . $tag . '@example.invalid', 'sub' => 'fixture-new-' . $tag, 'name' => 'Google member fixture'];
$id = wp_insert_user(['user_login' => 'nta_google_existing_' . $tag, 'user_pass' => wp_generate_password(40), 'user_email' => $data['existingEmail'], 'display_name' => 'Existing member fixture', 'role' => 'subscriber']);
$data['existingId'] = $id; $data['email'] = $data['newEmail'];
file_put_contents('/tmp/nta-google-auth-fixture.json', wp_json_encode($data)); chmod('/tmp/nta-google-auth-fixture.json', 0600);
$mu = <<<'MU'
<?php
// Mock credentials/provider responses are enabled only for this disposable test client's header.
$fixture_path = '/tmp/nta-google-auth-fixture.json';
$fixture_host = wp_parse_url(home_url(), PHP_URL_HOST);
if (!is_file($fixture_path) || (!str_ends_with($fixture_host, '.test') && $fixture_host !== 'localhost')) return;
$fixture = json_decode(file_get_contents($fixture_path), true);
if (!hash_equals($fixture['header'], $_SERVER['HTTP_X_NTA_GOOGLE_TEST'] ?? '')) return;
define('NTA_GOOGLE_CLIENT_ID', 'local-google-test-client'); define('NTA_GOOGLE_CLIENT_SECRET', 'local-google-test-secret');
add_filter('pre_http_request', function ($pre, $args, $url) use ($fixture) {
    if ($url === 'https://oauth2.googleapis.com/token') {
        if (($args['body']['code'] ?? '') !== 'fixture-code' || strlen($args['body']['code_verifier'] ?? '') !== 64) return new WP_Error('invalid_fixture', 'Test code or PKCE verifier was invalid.');
        return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['access_token'=>'local-fixture-access'])];
    }
    if ($url === 'https://openidconnect.googleapis.com/v1/userinfo') return ['response'=>['code'=>200],'headers'=>[],'body'=>wp_json_encode(['sub'=>$fixture['sub'],'email'=>$fixture['email'],'email_verified'=>true,'name'=>$fixture['name']])];
    return $pre;
}, 10, 3);
MU;
file_put_contents(WPMU_PLUGIN_DIR . '/nta-google-auth-test.php', $mu);
WP_CLI::success('Prepared header-bound Google OAuth HTTP fixtures.');
