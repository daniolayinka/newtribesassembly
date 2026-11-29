<?php
/** Loopback-only Google OAuth development server. Never used by production PHP/FPM. */
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$host = $_SERVER['HTTP_HOST'] ?? '';
if (!in_array($host, ['localhost:8787', '127.0.0.1:8787'], true) || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) { http_response_code(403); exit; }
$root = realpath(__DIR__ . '/../../../../../');
if (!$root || !is_file($root . '/wp-load.php')) { http_response_code(500); exit('WordPress development root not found.'); }
// Constants apply only to requests made through this loopback server; no database URL changes.
define('WP_HOME', 'http://localhost:8787');
define('WP_SITEURL', 'http://localhost:8787');
$credentials = getenv('NTA_GOOGLE_CLIENT_FILE');
if ($credentials) {
    $file = realpath($credentials);
    if (!$file || !is_file($file) || str_starts_with($file, $root . DIRECTORY_SEPARATOR)) { http_response_code(500); exit('Keep the Google client JSON outside the WordPress web root.'); }
    $client = json_decode(file_get_contents($file), true)['web'] ?? null;
    if (!$client || empty($client['client_id']) || empty($client['client_secret'])) { http_response_code(500); exit('A Google Web application client JSON is required.'); }
    if (!defined('NTA_GOOGLE_CLIENT_ID')) define('NTA_GOOGLE_CLIENT_ID', $client['client_id']);
    if (!defined('NTA_GOOGLE_CLIENT_SECRET')) define('NTA_GOOGLE_CLIENT_SECRET', $client['client_secret']);
    unset($client);
}
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
if (preg_match('~(?:^|/)(?:\.[^/]+|wp-config\.php|wp-salt\.php)(?:/|$)~i', $path)) { http_response_code(403); exit; }
$target = realpath($root . $path);
if ($target && str_starts_with($target, $root . DIRECTORY_SEPARATOR) && is_file($target)) {
    if (strtolower(pathinfo($target, PATHINFO_EXTENSION)) !== 'php') return false;
    $_SERVER['SCRIPT_NAME'] = $path; $_SERVER['SCRIPT_FILENAME'] = $target;
    chdir(dirname($target)); require $target; return true;
}
$_SERVER['SCRIPT_NAME'] = '/index.php'; $_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
chdir($root); require $root . '/index.php';
