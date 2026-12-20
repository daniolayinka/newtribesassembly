<?php
/**
 * Plugin Name: NTA Streams & Events
 * Description: Event windows, YouTube discovery and curated playlists. Presentation belongs to the theme.
 * Version: 2.0.0
 */
defined('ABSPATH') || exit;
function nta_stream_meta($key, $id) {
    if (function_exists('carbon_get_post_meta')) return carbon_get_post_meta($id, $key);
    return get_post_meta($id, '_' . $key, true) ?: get_post_meta($id, $key, true);
}
function nta_stream_option($key, $fallback = '') {
    $value = function_exists('carbon_get_theme_option') ? carbon_get_theme_option($key) : get_option('_' . $key, '');
    return $value !== '' && $value !== null ? $value : $fallback;
}
add_action('init', function () {
    register_post_type('nta_stream', [
        'labels' => ['name' => 'Streams', 'singular_name' => 'Stream', 'add_new_item' => 'Add Stream', 'edit_item' => 'Edit Stream', 'enter_title_here' => 'Stream title'],
        'public' => true, 'has_archive' => false, 'rewrite' => ['slug' => 'events', 'with_front' => false], 'show_ui' => true, 'show_in_rest' => true,
        'menu_icon' => 'dashicons-video-alt3', 'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'revisions'],
    ]);
});
add_action('carbon_fields_register_fields', function () {
    if (!class_exists('\Carbon_Fields\Container')) return;
    \Carbon_Fields\Container::make('post_meta', 'Stream schedule')->where('post_type', '=', 'nta_stream')->add_fields([
        \Carbon_Fields\Field::make('html', 'nta_stream_guide')->set_html('<p>Add the <strong>Stream title</strong>, featured image, and scheduled start/end times, then publish this entry now. Start your public broadcast from OBS; the website detects your channel automatically. You do not need to schedule it in YouTube or paste a new video link each time. The date below controls the countdown, not the WordPress Publish date. Times use <strong>the timezone selected below</strong>.</p>'),
        \Carbon_Fields\Field::make('text', 'nta_stream_url', 'YouTube video override (optional)')->set_attribute('type', 'url')->set_help_text('Leave empty to detect the channel set in Meeting Settings. For a specific broadcast, paste its video link here. This override also supports unlisted broadcasts when embedding is enabled.'),
        \Carbon_Fields\Field::make('select', 'nta_stream_timezone', 'Schedule timezone')->set_options(['Africa/Lagos' => 'West Africa Time (Africa/Lagos, UTC+1)', 'UTC' => 'UTC'])->set_default_value('Africa/Lagos'),
        \Carbon_Fields\Field::make('date_time', 'nta_stream_start', 'Scheduled start date and time')->set_required(true)->set_storage_format('Y-m-d H:i:s'),
        \Carbon_Fields\Field::make('date_time', 'nta_stream_end', 'Scheduled end date and time')->set_required(true)->set_storage_format('Y-m-d H:i:s')->set_help_text('Must be after the start. Extend this time if the gathering overruns. Legacy events without an end retain a 12-hour window until edited.'),
        \Carbon_Fields\Field::make('select', 'nta_stream_repeat', 'Repeat schedule')->set_options(['none' => 'Does not repeat', 'weekly' => 'Weekly', 'daily' => 'Daily'])->set_default_value('none')->set_help_text('The first start/end dates define the weekday, local time and duration. The next occurrence is calculated automatically; the title and artwork are reused.'),
        \Carbon_Fields\Field::make('text', 'nta_stream_repeat_interval', 'Repeat every')->set_attribute('type', 'number')->set_attribute('min', 1)->set_attribute('max', 52)->set_default_value(1)->set_conditional_logic([['field' => 'nta_stream_repeat', 'value' => 'none', 'compare' => '!=']])->set_help_text('Number of weeks or days between gatherings, according to Repeat schedule.'),
        \Carbon_Fields\Field::make('date', 'nta_stream_repeat_until', 'Repeat until (optional)')->set_storage_format('Y-m-d')->set_conditional_logic([['field' => 'nta_stream_repeat', 'value' => 'none', 'compare' => '!=']])->set_help_text('Last permitted start date in the selected timezone. Leave blank to keep repeating. A video override applies only to the first occurrence; leave it blank for ongoing channel detection.'),
    ]);
});
function nta_stream_video_id($url) {
    $host = strtolower(wp_parse_url($url, PHP_URL_HOST) ?: '');
    $path = wp_parse_url($url, PHP_URL_PATH) ?: '';
    $id = '';
    if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
        parse_str(wp_parse_url($url, PHP_URL_QUERY) ?: '', $query);
        $id = $query['v'] ?? '';
        if (!$id && preg_match('~^/(?:live|embed)/([^/]+)~', $path, $match)) $id = $match[1];
    } elseif ($host === 'youtu.be') {
        $id = trim($path, '/');
    }
    return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/D', $id) ? $id : '';
}
function nta_stream_timestamp($value, $timezone = '') {
    try { $zone = $timezone ? new DateTimeZone($timezone) : wp_timezone(); } catch (Exception $e) { return 0; }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string) $value, $zone);
    $errors = DateTimeImmutable::getLastErrors();
    return $date && (!$errors || (!$errors['warning_count'] && !$errors['error_count'])) ? $date->getTimestamp() : 0;
}
function nta_stream_api_key() {
    return defined('NTA_YOUTUBE_API_KEY') ? NTA_YOUTUBE_API_KEY : nta_stream_option('nta_youtube_api_key');
}
function nta_stream_youtube_state($video_id, $refresh = false) {
    $key = nta_stream_api_key();
    if (!$key || !$video_id) return 'unknown';
    $cache_key = 'nta_yt_' . md5($video_id . $key);
    if ($refresh) delete_transient($cache_key);
    $cached = get_transient($cache_key);
    if (is_string($cached)) return $cached;
    $data = nta_stream_api_request('videos', ['part' => 'snippet,liveStreamingDetails,status', 'id' => $video_id]);
    $state = 'unknown';
    if (is_array($data)) {
        $item = $data['items'][0] ?? [];
        $live = $item['liveStreamingDetails'] ?? [];
        if (!empty($live['actualEndTime'])) $state = 'ended';
        elseif (!empty($item['status']['embeddable']) && ($item['snippet']['liveBroadcastContent'] ?? '') === 'live' && !empty($live['actualStartTime'])) $state = 'live';
        elseif (($item['snippet']['liveBroadcastContent'] ?? '') === 'upcoming') $state = 'upcoming';
    }
    set_transient($cache_key, $state, $state === 'ended' ? 5 * MINUTE_IN_SECONDS : 45);
    return $state;
}
/** Resolve one current/next occurrence without rewriting the original schedule.
 * Calendar arithmetic preserves the local start/end times through DST changes.
 */
function nta_stream_occurrence($event, $now) {
    $repeat = $event['repeat'] ?? 'none';
    $event['recurring'] = in_array($repeat, ['daily', 'weekly'], true);
    $event['seriesStart'] = $event['start']; $event['index'] = 0;
    if (!$event['recurring']) {
        $event['occurrence'] = $event['id'] . ':' . $event['start'];
        return $event;
    }
    try { $zone = new DateTimeZone($event['timezone']); } catch (Exception $e) { return null; }
    $start = (new DateTimeImmutable('@' . $event['start']))->setTimezone($zone);
    $end = (new DateTimeImmutable('@' . $event['end']))->setTimezone($zone);
    $days = ($repeat === 'weekly' ? 7 : 1) * max(1, min(52, (int) ($event['repeatInterval'] ?? 1)));
    if ($end > $start->modify('+' . $days . ' days')) return null; // Overlapping occurrences need a corrected schedule.
    $until = null;
    if (!empty($event['repeatUntil'])) {
        $until = DateTimeImmutable::createFromFormat('!Y-m-d', $event['repeatUntil'], $zone);
        if (!$until || $until->format('Y-m-d') !== $event['repeatUntil']) return null;
        $until = $until->setTime(23, 59, 59);
        if ($until < $start) return null;
    }
    $at = (new DateTimeImmutable('@' . $now))->setTimezone($zone);
    $estimateAt = $until && $at > $until ? $until : $at;
    $difference = $estimateAt < $start ? 0 : (int) $start->diff($estimateAt)->format('%a');
    $estimate = (int) floor($difference / $days);
    $active = null; $future = null; $last = null;
    for ($index = max(0, $estimate - 1); $index <= $estimate + 2; $index++) {
        $nextStart = $start->modify('+' . ($index * $days) . ' days');
        $nextEnd = $end->modify('+' . ($index * $days) . ' days');
        if ($until && $nextStart > $until) break;
        $candidate = array_merge($event, ['start' => $nextStart->getTimestamp(), 'end' => $nextEnd->getTimestamp(), 'index' => $index,
            'occurrence' => $event['id'] . ':' . $nextStart->getTimestamp(), 'video' => $index === 0 ? $event['video'] : '']);
        if ($candidate['end'] <= $now) $last = $candidate;
        elseif ($candidate['start'] <= $now) $active = $candidate;
        elseif (!$future) $future = $candidate;
    }
    return $active ?: $future ?: $last;
}
function nta_stream_events($now = null) {
    $now = $now ?? time(); $events = [];
    foreach (get_posts(['post_type' => 'nta_stream', 'post_status' => 'publish', 'numberposts' => -1]) as $post) {
        $zone = nta_stream_meta('nta_stream_timezone', $post->ID) ?: wp_timezone_string();
        $start = nta_stream_timestamp(nta_stream_meta('nta_stream_start', $post->ID), $zone);
        $end_value = nta_stream_meta('nta_stream_end', $post->ID);
        $end = $end_value ? nta_stream_timestamp($end_value, $zone) : $start + 12 * HOUR_IN_SECONDS;
        if (!$start || $end <= $start || $post->post_password) continue;
        $event = nta_stream_occurrence(['id' => $post->ID, 'title' => $post->post_title, 'start' => $start, 'end' => $end, 'timezone' => $zone,
            'video' => nta_stream_video_id(nta_stream_meta('nta_stream_url', $post->ID)), 'url' => get_permalink($post),
            'repeat' => nta_stream_meta('nta_stream_repeat', $post->ID) ?: 'none', 'repeatInterval' => nta_stream_meta('nta_stream_repeat_interval', $post->ID) ?: 1,
            'repeatUntil' => nta_stream_meta('nta_stream_repeat_until', $post->ID) ?: '',
            'thumbnail' => get_the_post_thumbnail_url($post->ID, 'full') ?: ''], $now);
        if ($event) $events[] = $event;
    }
    usort($events, static fn($a, $b) => $a['start'] <=> $b['start'] ?: $a['id'] <=> $b['id']);
    return $events;
}
/** Active event wins; otherwise the nearest future event. No indefinite past hero. */
function nta_stream_select_event($events, $now) {
    $active = null; $future = null;
    foreach ($events as $event) {
        if ($event['start'] <= $now && $event['end'] > $now) $active = $event;
        elseif ($event['start'] > $now && !$future) $future = $event;
    }
    return $active ?: $future;
}
function nta_stream_payload($refresh = false) {
    $now = time();
    $event = nta_stream_select_event(nta_stream_events(), $now);
    if (!$event) return ['state' => 'empty', 'serverTime' => $now];
    $channel = nta_stream_option('nta_youtube_channel', 'https://www.youtube.com/@NewtribesAssembly');
    $channel_hash = md5($channel);
    $ended = (array) get_post_meta($event['id'], '_nta_stream_completed_videos', true);
    $video_occurrences = (array) get_post_meta($event['id'], '_nta_stream_video_occurrences', true);
    foreach ($video_occurrences as $video => $occurrence) if ($occurrence !== $event['occurrence']) $ended[] = $video;
    $legacy = get_post_meta($event['id'], '_nta_stream_ended_video', true);
    if ($legacy) $ended[] = $legacy;
    $detected_occurrence = get_post_meta($event['id'], '_nta_stream_detected_occurrence', true);
    $previous_video = get_post_meta($event['id'], '_nta_stream_detected_video', true);
    if ($detected_occurrence && $detected_occurrence !== $event['occurrence'] && $previous_video) $ended[] = $previous_video;
    if ($event['index'] > 0) $ended[] = nta_stream_video_id(nta_stream_meta('nta_stream_url', $event['id']));
    if (!$event['video'] && get_post_meta($event['id'], '_nta_stream_detected_channel', true) === $channel_hash
        && ($detected_occurrence === $event['occurrence'] || (!$detected_occurrence && $event['index'] === 0))) {
        $event['video'] = $previous_video;
    }
    $youtube = in_array($event['video'], $ended, true) ? 'ended' : nta_stream_youtube_state($event['video'], $refresh);
    if ($youtube === 'ended') {
        $ended[] = $event['video'];
        $ended = array_values(array_unique(array_filter($ended)));
        update_post_meta($event['id'], '_nta_stream_completed_videos', $ended);
        $event['video'] = '';
        // The cached discovery can still point at the ended session. Discard that
        // result without spending another search on every visitor request.
        delete_post_meta($event['id'], '_nta_stream_detected_video');
    }
    if (!$event['video'] || $youtube !== 'live') {
        $detected = nta_stream_discover_live($channel, $refresh, $ended);
        if ($detected) {
            $event['video'] = $detected; $youtube = 'live';
            update_post_meta($event['id'], '_nta_stream_detected_video', $detected);
            update_post_meta($event['id'], '_nta_stream_detected_channel', $channel_hash);
        }
    }
    if ($youtube === 'live') {
        $video_occurrences[$event['video']] = $event['occurrence'];
        update_post_meta($event['id'], '_nta_stream_video_occurrences', array_slice($video_occurrences, -256, null, true));
        update_post_meta($event['id'], '_nta_stream_detected_video', $event['video']);
        update_post_meta($event['id'], '_nta_stream_detected_channel', $channel_hash);
        update_post_meta($event['id'], '_nta_stream_detected_occurrence', $event['occurrence']);
    }
    // A confirmed broadcast overrides the advertised start, including early starts.
    // Remember an interrupted occurrence across page reloads without restarting its countdown.
    $awaiting_start = $event['start'] > $now && $detected_occurrence !== $event['occurrence'];
    $event['state'] = $youtube === 'live' ? 'live' : ($awaiting_start ? 'countdown' : 'waiting');
    $event['interrupted'] = $event['state'] === 'waiting' && $detected_occurrence === $event['occurrence'];
    $event['confirmed'] = $youtube !== 'unknown';
    $event['serverTime'] = $now;
    return $event;
}
add_action('rest_api_init', function () {
    register_rest_route('nta/v1', '/stream', ['methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function () {
        $response = new WP_REST_Response(nta_stream_payload());
        $response->header('Cache-Control', 'no-store, max-age=0');
        return $response;
    }]);
});
add_action('admin_notices', function () {
    $screen = get_current_screen();
    if (($screen->post_type ?? '') === 'nta_stream' && !nta_stream_api_key()) {
        echo '<div class="notice notice-warning"><p>Automatic YouTube detection needs an API key. Add it under <a href="' . esc_url(admin_url('admin.php?page=crb_carbon_fields_container_meeting_settings.php')) . '">Meeting Settings</a>. Until connected, published streams show the countdown and Starting soon state.</p></div>';
    }
});

add_filter('enter_title_here', function ($placeholder, $post) {
    return $post->post_type === 'nta_stream' ? 'Stream title' : $placeholder;
}, 10, 2);

function nta_stream_api_request($endpoint, $parameters) {
    if (!in_array($endpoint, ['channels', 'search', 'videos', 'playlistItems'], true) || !nta_stream_api_key()) return false;
    $parameters['key'] = nta_stream_api_key();
    $response = wp_remote_get(add_query_arg($parameters, 'https://www.googleapis.com/youtube/v3/' . $endpoint), ['timeout' => 7, 'redirection' => 0]);
    if (is_wp_error($response)) {
        set_transient('nta_youtube_connection_error', 'Network connection failed', 5 * MINUTE_IN_SECONDS);
        return false;
    }
    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (wp_remote_retrieve_response_code($response) !== 200 || !is_array($data)) {
        $reason = $data['error']['errors'][0]['reason'] ?? $data['error']['status'] ?? 'API request failed';
        set_transient('nta_youtube_connection_error', sanitize_text_field($reason), 5 * MINUTE_IN_SECONDS);
        return false;
    }
    delete_transient('nta_youtube_connection_error');
    return $data;
}
function nta_stream_channel_id($input, $refresh = false) {
    $input = trim($input);
    if (preg_match('/^UC[A-Za-z0-9_-]{22}$/D', $input)) return $input;
    if (str_contains($input, '://')) {
        if (!in_array(strtolower(wp_parse_url($input, PHP_URL_HOST) ?: ''), ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) return '';
        $path = trim(wp_parse_url($input, PHP_URL_PATH) ?: '', '/');
        if (preg_match('~^channel/(UC[A-Za-z0-9_-]{22})(?:/|$)~', $path, $match)) return $match[1];
        $input = explode('/', $path)[0];
    }
    if (!preg_match('/^@[A-Za-z0-9_.-]{3,30}$/D', $input) || !nta_stream_api_key()) return '';
    $cache = 'nta_channel_' . md5($input . nta_stream_api_key());
    if ($refresh) delete_transient($cache);
    $cached = get_transient($cache);
    if (is_string($cached)) return $cached;
    $data = nta_stream_api_request('channels', ['part' => 'id', 'forHandle' => $input]);
    $id = $data['items'][0]['id'] ?? '';
    $id = preg_match('/^UC[A-Za-z0-9_-]{22}$/D', $id) ? $id : '';
    set_transient($cache, $id, $id ? DAY_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
    return $id;
}
function nta_stream_discover_live($channel, $refresh = false, $excluded = []) {
    $channel_id = nta_stream_channel_id($channel, $refresh);
    if (!$channel_id || !nta_stream_api_key()) return '';
    $cache = 'nta_discovery_' . md5($channel_id . nta_stream_api_key());
    if ($refresh) delete_transient($cache);
    $cached = get_transient($cache);
    if (is_string($cached)) return $cached && !in_array($cached, $excluded, true) && nta_stream_youtube_state($cached) === 'live' ? $cached : '';
    // A cross-request lock avoids duplicate searches from simultaneous page visits.
    $lock = $cache . '_lock';
    if (get_transient($lock)) return '';
    set_transient($lock, 1, 15);
    if (!nta_stream_search_budget()) { delete_transient($lock); return ''; }
    $data = nta_stream_api_request('search', ['part' => 'snippet', 'channelId' => $channel_id, 'eventType' => 'live', 'type' => 'video', 'videoEmbeddable' => 'true', 'order' => 'date', 'maxResults' => 5]);
    $video = '';
    foreach (($data['items'] ?? []) as $item) {
        $candidate = $item['id']['videoId'] ?? '';
        if (preg_match('/^[A-Za-z0-9_-]{11}$/D', $candidate) && !in_array($candidate, $excluded, true) && nta_stream_youtube_state($candidate, $refresh) === 'live') { $video = $candidate; break; }
    }
    set_transient($cache, $video, 3 * MINUTE_IN_SECONDS);
    delete_transient($lock);
    return $video;
}
add_action('admin_notices', function () {
    $screen = get_current_screen();
    if (($screen->post_type ?? '') !== 'nta_stream' && ($screen->id ?? '') !== 'toplevel_page_crb_carbon_fields_container_meeting_settings.php') return;
    $error = get_transient('nta_youtube_connection_error');
    if ($error) echo '<div class="notice notice-error"><p>YouTube connection: ' . esc_html($error) . '. Check the API key, enabled API, quota, and allowed outbound IP in Google Cloud.</p></div>';
});

/** Shared daily ceiling: manual clicks cannot exhaust the channel-search quota. */
function nta_stream_search_budget() {
    $lock = 'nta_search_budget_lock';
    if ((int) get_option($lock) < time() - 20) delete_option($lock);
    if (!add_option($lock, time(), '', false)) return false;
    try {
        $day = wp_date('Y-m-d', time(), new DateTimeZone('America/Los_Angeles'));
        $budget = get_option('nta_search_budget', []);
        if (($budget['day'] ?? '') !== $day) $budget = ['day' => $day, 'count' => 0];
        if ($budget['count'] >= 90) {
            set_transient('nta_youtube_connection_error', 'Daily channel-discovery limit reached', HOUR_IN_SECONDS);
            return false;
        }
        $budget['count']++;
        update_option('nta_search_budget', $budget, false);
        return true;
    } finally { delete_option($lock); }
}
add_action('rest_api_init', function () {
    register_rest_route('nta/v1', '/stream/refresh', ['methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => function () {
        // A single shared refresh per minute, regardless of visitor count.
        $lock = 'nta_stream_refresh_lock';
        if ((int) get_option($lock) < time() - 60) delete_option($lock);
        $fresh = add_option($lock, time(), '', false);
        $data = nta_stream_payload($fresh);
        $data['refreshNotice'] = !$fresh ? 'A recent check is already available. Please wait a minute before checking again.' : ($data['state'] === 'live' ? 'Live broadcast found. Connecting…' : ($data['state'] === 'empty' ? 'No stream is scheduled yet. Please see the meeting details.' : ($data['state'] === 'ended' ? 'This gathering has ended. Explore the messages below.' : 'No live broadcast detected yet. We’ll keep checking automatically.')));
        if ($fresh && get_transient('nta_youtube_connection_error')) $data['refreshNotice'] = 'YouTube could not be checked right now. Please try again shortly.';
        $response = new WP_REST_Response($data);
        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        return $response;
    }]);
});
add_action('template_redirect', function () {
    if (is_page('streams') || is_singular('nta_stream')) {
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        nocache_headers();
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }
}, 0);
add_filter('breeze_filter_js_exclude', function ($scripts) { $scripts[] = 'assets/streams.js'; return $scripts; });

add_action('init', function () {
    register_post_type('nta_playlist', ['labels' => ['name' => 'Playlists', 'singular_name' => 'Playlist'], 'public' => true,
        'show_in_rest' => true, 'show_in_menu' => 'edit.php?post_type=nta_stream', 'rewrite' => ['slug' => 'playlists', 'with_front' => false],
        'supports' => ['title', 'editor', 'excerpt', 'thumbnail']]);
});
add_action('carbon_fields_register_fields', function () {
    if (!class_exists('Carbon_Fields\Container')) return;
    \Carbon_Fields\Container::make('post_meta', 'YouTube playlist')->where('post_type', '=', 'nta_playlist')->add_fields([
        \Carbon_Fields\Field::make('text', 'nta_playlist_id', 'YouTube playlist ID or URL')->set_required(true),
    ]);
});
function nta_playlist_id($id) {
    $value = trim((string) nta_stream_meta('nta_playlist_id', $id));
    if (str_contains($value, '://')) { parse_str(wp_parse_url($value, PHP_URL_QUERY) ?: '', $query); $value = $query['list'] ?? ''; }
    return preg_match('/^[A-Za-z0-9_-]{10,100}$/D', $value) ? $value : '';
}
/** Each request is bounded; the theme exposes pagination rather than silently truncating. */
function nta_playlist_videos($id, $page = '') {
    $playlist = nta_playlist_id($id);
    if (!$playlist || ($page && !preg_match('/^[A-Za-z0-9_=-]{1,300}$/D', $page))) return false;
    $cache = 'nta_playlist_' . md5($playlist . $page);
    $cached = get_transient($cache);
    if (is_array($cached)) return $cached;
    $args = ['part' => 'snippet', 'playlistId' => $playlist, 'maxResults' => 50];
    if ($page) $args['pageToken'] = $page;
    $data = nta_stream_api_request('playlistItems', $args);
    if (!is_array($data)) return false;
    $result = ['videos' => [], 'next' => $data['nextPageToken'] ?? ''];
    foreach ($data['items'] ?? [] as $item) {
        $snippet = $item['snippet'] ?? []; $video = $snippet['resourceId']['videoId'] ?? '';
        if (preg_match('/^[A-Za-z0-9_-]{11}$/D', $video) && !in_array($snippet['title'] ?? '', ['Private video', 'Deleted video'], true)) {
            $result['videos'][] = ['id' => $video, 'title' => $snippet['title']];
        }
    }
    set_transient($cache, $result, 15 * MINUTE_IN_SECONDS);
    return $result;
}
add_action('rest_api_init', function () {
    register_rest_route('nta/v1', '/playlists/(?P<id>\d+)', ['methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => function ($request) {
        $post = get_post((int) $request['id']);
        if (!$post || $post->post_type !== 'nta_playlist' || $post->post_status !== 'publish' || $post->post_password) return new WP_Error('missing', 'Playlist not found.', ['status' => 404]);
        $data = nta_playlist_videos($post->ID, sanitize_text_field($request->get_param('page') ?: ''));
        return $data === false ? new WP_Error('unavailable', 'The video list is temporarily unavailable. The playlist player is still available.', ['status' => 503]) : $data;
    }]);
});
register_activation_hook(__FILE__, function () { update_option('nta_streams_flush', 1); });
add_action('init', function () { if (get_option('nta_streams_flush')) { flush_rewrite_rules(false); delete_option('nta_streams_flush'); } }, 99);

add_action('admin_notices', function () {
    if ((get_current_screen()->post_type ?? '') !== 'nta_stream' || empty($_GET['post'])) return;
    $id = (int) $_GET['post']; $zone = nta_stream_meta('nta_stream_timezone', $id) ?: wp_timezone_string();
    $start = nta_stream_timestamp(nta_stream_meta('nta_stream_start', $id), $zone);
    $value = nta_stream_meta('nta_stream_end', $id);
    if ($value && nta_stream_timestamp($value, $zone) <= $start) echo '<div class="notice notice-error"><p>This event is hidden from the public schedule because its end must be after its start. Correct the dates and save again.</p></div>';
    elseif (!$value && $start) echo '<div class="notice notice-warning"><p>This older event uses a temporary 12-hour window. Set its scheduled end date and time before the next gathering.</p></div>';
});

add_action('admin_notices', function () {
    if ((get_current_screen()->post_type ?? '') !== 'nta_stream' || empty($_GET['post'])) return;
    $id = (int) $_GET['post']; $repeat = nta_stream_meta('nta_stream_repeat', $id);
    if (!in_array($repeat, ['daily', 'weekly'], true)) return;
    $zone = nta_stream_meta('nta_stream_timezone', $id) ?: wp_timezone_string();
    $start = nta_stream_timestamp(nta_stream_meta('nta_stream_start', $id), $zone);
    $end = nta_stream_timestamp(nta_stream_meta('nta_stream_end', $id), $zone);
    if (!$start || !$end) return;
    $valid = nta_stream_occurrence(['id'=>$id,'start'=>$start,'end'=>$end,'timezone'=>$zone,'video'=>'','repeat'=>$repeat,
        'repeatInterval'=>nta_stream_meta('nta_stream_repeat_interval',$id) ?: 1,'repeatUntil'=>nta_stream_meta('nta_stream_repeat_until',$id) ?: ''],time());
    if (!$valid) echo '<div class="notice notice-error"><p>This recurring event is hidden: check that its end is before the next occurrence and its repeat-until date is valid and not before the first start.</p></div>';
});
