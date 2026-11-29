<?php
get_header(); while (have_posts()) : the_post();
$event = null;
foreach (nta_stream_events() as $entry) if ($entry['id'] === get_the_ID()) $event = $entry;
$live = $event && $event['start'] <= time() && $event['end'] > time() ? nta_stream_payload() : null;
$status = !$event ? 'Schedule to be confirmed' : (time() >= $event['end'] ? 'This meeting has ended' : (time() < $event['start'] ? 'Scheduled stream' : (($live['id'] ?? 0) === $event['id'] && $live['state'] === 'live' ? 'Live now' : 'Starting soon')));
?>
<section class="section nta-platform-page"><div class="wrap nta-event-detail"><a href="<?php echo esc_url(home_url('/streams/')); ?>">← All streams</a><p class="eyebrow" data-event-status data-event-id="<?php echo (int) get_the_ID(); ?>" data-occurrence="<?php echo esc_attr($event['occurrence'] ?? ''); ?>" data-start="<?php echo (int) ($event['start'] ?? 0); ?>" data-end="<?php echo (int) ($event['end'] ?? 0); ?>" data-endpoint="<?php echo esc_url(rest_url('nta/v1/stream')); ?>"><?php echo esc_html($status); ?></p><h1><?php the_title(); ?></h1>
<?php if (has_post_thumbnail()) the_post_thumbnail('full', ['class' => 'nta-event-art']); ?>
<?php if ($event) : ?><p data-event-schedule><?php echo esc_html(wp_date('j F Y, H:i T', $event['start'], new DateTimeZone($event['timezone'])) . ' – ' . wp_date('j F Y, H:i T', $event['end'], new DateTimeZone($event['timezone']))); ?></p><?php endif; ?>
<div class="prose"><?php the_content(); ?></div><div class="actions"><a class="button" href="<?php echo esc_url(home_url($event && time() >= $event['end'] ? '/downloads/' : '/streams/')); ?>"><?php echo $event && time() >= $event['end'] ? 'Explore messages' : 'Go to the streaming page'; ?> →</a></div></div></section>
<?php endwhile; get_footer(); ?>
