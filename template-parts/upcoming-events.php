<?php
if (!function_exists('nta_stream_events')) return;
$events = array_values(array_filter(nta_stream_events(), static fn($event) => $event['end'] > time()));
?>
<section class="section nta-events"><div class="wrap"><p class="eyebrow">Gather with us</p><h2>Upcoming streams &amp; events</h2>
<?php if (!$events) : ?><p>Our next stream will be announced here.</p><?php else : ?><div class="nta-grid nta-event-grid">
<?php foreach ($events as $event) : ?>
<a class="nta-tile nta-event-card" data-event-card="<?php echo (int) $event['id']; ?>" data-end="<?php echo (int) $event['end']; ?>" href="<?php echo esc_url($event['url']); ?>"><?php if ($event['thumbnail']) : ?><img src="<?php echo esc_url($event['thumbnail']); ?>" alt="" loading="lazy" width="1512" height="563"><?php endif; ?>
<div><p class="eyebrow" data-event-card-state><?php echo $event['start'] <= time() ? 'Event window open' : (!empty($event['recurring']) ? 'Recurring stream' : 'Scheduled stream'); ?></p><h3><?php echo esc_html($event['title']); ?></h3><p class="nta-event-date"><time data-event-card-date datetime="<?php echo esc_attr(gmdate('c', $event['start'])); ?>"><?php echo esc_html(wp_date('D, j M Y · H:i T', $event['start'], new DateTimeZone($event['timezone']))); ?></time></p><span class="nta-event-card-link">View gathering <span aria-hidden="true">→</span></span></div></a>
<?php endforeach; ?></div><?php endif; ?></div></section>
