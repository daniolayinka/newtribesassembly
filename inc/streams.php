<?php
/** Stream business logic is provided by the separate NTA Streams & Events plugin. */
add_action('admin_notices', function () {
    if (!function_exists('nta_stream_payload')) echo '<div class="notice notice-warning"><p>Activate NTA Streams &amp; Events to enable stream scheduling. See deployment/PLATFORM.md in the theme package.</p></div>';
});
add_action('wp_enqueue_scripts', function () {
    if (is_page('streams') || is_singular('nta_stream')) wp_enqueue_script('nta-stream', get_theme_file_uri('assets/streams.js'), [], filemtime(get_theme_file_path('assets/streams.js')), true);
});
