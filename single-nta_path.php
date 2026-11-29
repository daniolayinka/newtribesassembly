<?php get_header(); while (have_posts()) : the_post(); ?>
<section class="section nta-platform-page"><div class="wrap"><a href="<?php echo esc_url(home_url('/learn/')); ?>">← Learning</a><p class="eyebrow">Learning path</p><h1><?php the_title(); ?></h1><div class="prose"><?php the_content(); ?></div><p>Follow these courses in order. Each course unlocks when the preceding courses are complete.</p><div class="nta-grid">
<?php foreach ((array) nta_learning_meta(get_the_ID(), 'nta_path_courses') as $row) { $course = get_post((int) ($row['course'] ?? 0)); if ($course && nta_learning_public($course->ID, 'nta_course')) get_template_part('template-parts/course-card', null, ['course' => $course]); } ?>
</div></div></section><?php endwhile; get_footer(); ?>
