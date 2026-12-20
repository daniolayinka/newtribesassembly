<?php
$stream = nta_stream_payload();
$stream_state = $stream['state'];
$stream_interrupted = $stream_state === 'waiting' && !empty($stream['interrupted']);
if ($stream_state === 'empty') return;
$poster_meta = wp_get_attachment_metadata(get_post_thumbnail_id($stream['id'])) ?: [];
?>
<section class="meeting-broadcast scheduled-broadcast" data-nta-stream data-initial="<?php echo esc_attr(wp_json_encode($stream)); ?>" data-endpoint="<?php echo esc_url(rest_url('nta/v1/stream')); ?>" data-refresh-endpoint="<?php echo esc_url(rest_url('nta/v1/stream/refresh')); ?>" data-stream-state="<?php echo esc_attr($stream_state); ?>" aria-label="Online gathering. Focus to reveal stream controls." tabindex="0">
    <div class="stream-media">
    <div class="stream-stage" data-stream-poster>
        <img class="stream-thumbnail" width="<?php echo (int) ($poster_meta['width'] ?? 1920); ?>" height="<?php echo (int) ($poster_meta['height'] ?? 1080); ?>" data-stream-image <?php if (!empty($stream['thumbnail'])) : ?>src="<?php echo esc_url($stream['thumbnail']); ?>"<?php else : ?>hidden<?php endif; ?> alt="">

    </div>
    <div class="meeting-player" data-stream-player hidden></div>
    </div>
    <div class="stream-controls" data-stream-controls <?php if ($stream_state === 'live') echo 'hidden'; ?>>
        <div class="stream-intro">
            <div class="stream-topic"><p class="stream-status" data-stream-status aria-live="polite"><?php echo esc_html(['countdown' => 'Scheduled Stream', 'waiting' => $stream_interrupted ? 'Broadcast interrupted' : 'Starting soon', 'live' => 'Connecting to the live broadcast…', 'ended' => 'This gathering has ended.', 'empty' => 'Join our next gathering.'][$stream_state]); ?></p>
            <time class="stream-start-date" data-stream-start datetime="<?php echo esc_attr(gmdate('c', $stream['start'])); ?>"><?php echo esc_html(wp_date('l, j F Y · g:i A T', $stream['start'], new DateTimeZone($stream['timezone']))); ?></time>
            <div class="stream-check-row"><button type="button" class="stream-check" data-stream-refresh>Check for live stream ↻</button><span class="stream-check-feedback" data-stream-feedback role="status" aria-live="polite"></span></div>
            </div><div class="stream-countdown" data-stream-countdown role="timer" aria-live="off" aria-label="Time until the gathering" <?php if (!in_array($stream_state, ['countdown', 'waiting'], true)) echo 'hidden'; ?>><?php $remaining = $stream_state === 'waiting' ? 0 : max(0, $stream['start'] - time()); $parts = ['days' => intdiv($remaining, 86400), 'hours' => intdiv($remaining % 86400, 3600), 'minutes' => intdiv($remaining % 3600, 60), 'seconds' => $remaining % 60]; ?>
                <?php foreach ($parts as $unit => $value) : ?><span class="stream-time-unit"><strong data-stream-unit="<?php echo esc_attr($unit); ?>"><?php echo esc_html(str_pad((string) $value, 2, '0', STR_PAD_LEFT)); ?></strong><span><?php echo esc_html(ucfirst($unit)); ?></span></span><?php endforeach; ?>
            </div>
            <p data-stream-message <?php if ($stream_state === 'countdown' || ($stream_state === 'waiting' && !$stream_interrupted)) echo 'hidden'; ?>><?php echo $stream_interrupted ? 'We’re checking for the next live stream. Use the refresh button to check again.' : ($stream_state === 'ended' ? 'Continue studying and reflecting through our messages and teaching notes.' : 'Gather with us for worship, the Word, and prayer.'); ?></p>
            <noscript><p>Enable JavaScript for automatic live updates. <a href="<?php echo esc_url(!empty($stream['video']) ? 'https://www.youtube.com/watch?v=' . $stream['video'] : home_url('/downloads/')); ?>">Open the broadcast or message library →</a></p></noscript>
        </div>
    <div class="stream-tools">
            <div class="actions stream-actions">
                <a class="button outline stream-downloads" href="<?php echo esc_url(home_url('/downloads/')); ?>">Browse messages →</a>
                <?php if (function_exists('nta_feedback_channels')) : ?><button class="button outline" type="button" data-open-feedback hidden>Chat with us</button><?php endif; ?>
            </div>
    </div>
    </div>
</section>
