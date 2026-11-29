<?php
get_header();
?><h1 class="screen-reader-text">Streams</h1><?php
if (function_exists('nta_stream_payload')) {
    get_template_part('stream-section');
    get_template_part('template-parts/upcoming-events');
    $playlists = get_posts(['post_type' => 'nta_playlist', 'post_status' => 'publish', 'numberposts' => -1]);
    ?><section class="section nta-platform-page"><div class="wrap"><p class="eyebrow">Watch and reflect</p><h2>Stream library</h2><p>Join our next gathering or explore a teaching playlist.</p><div class="nta-grid"><?php
    foreach ($playlists as $playlist) {
        if ($playlist->post_password) continue; ?>
        <a class="nta-tile" href="<?php echo esc_url(get_permalink($playlist)); ?>"><?php echo get_the_post_thumbnail($playlist, 'large'); ?><div><span class="eyebrow">Playlist</span><h2><?php echo esc_html($playlist->post_title); ?></h2><p><?php echo esc_html(get_the_excerpt($playlist)); ?></p><span>Watch playlist →</span></div></a>
    <?php } ?></div><?php if (!$playlists) : ?><p>Playlists will appear here as they are added.</p><?php endif; ?></div></section><?php
    if (function_exists('nta_feedback_channels')) get_template_part('template-parts/feedback');
} else { ?><section class="section nta-platform-page"><div class="wrap"><h1>Streams</h1><p>The stream schedule is being prepared.</p></div></section><?php }
echo '<div class="wrap"><p class="nta-muted">Need help outside a live stream? <a href="' . esc_url(home_url('/contact/')) . '">Contact us →</a></p></div>';
get_footer();
