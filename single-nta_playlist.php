<?php get_header(); while (have_posts()) : the_post(); $playlist_id = nta_playlist_id(get_the_ID()); ?>
<section class="section nta-platform-page"><div class="wrap"><a href="<?php echo esc_url(home_url('/streams/')); ?>">← Stream library</a><p class="eyebrow">Teaching playlist</p><h1><?php the_title(); ?></h1><div class="prose"><?php the_content(); ?></div>
<?php if ($playlist_id) : ?>
<div class="nta-playlist" data-playlist data-endpoint="<?php echo esc_url(rest_url('nta/v1/playlists/' . get_the_ID())); ?>">
<iframe class="nta-playlist-player" title="<?php echo esc_attr(get_the_title()); ?>" src="<?php echo esc_url('https://www.youtube.com/embed/videoseries?list=' . rawurlencode($playlist_id)); ?>" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
<div class="nta-playlist-list"><h2>In this playlist</h2><div data-playlist-videos></div><button type="button" data-playlist-more>Load videos</button><p role="status" data-playlist-status></p></div></div>
<?php else : ?><p>This playlist is being prepared.</p><?php endif; ?></div></section>
<?php endwhile; get_footer(); ?>
