<?php get_header(); while (have_posts()) : the_post(); $lesson = get_the_ID(); $course = (int) nta_learning_meta($lesson, 'nta_lesson_course'); ?>
<section class="section nta-platform-page"><div class="wrap nta-lesson"><a href="<?php echo esc_url(get_permalink($course)); ?>">← Back to course</a><p class="eyebrow">Lesson</p><h1><?php the_title(); ?></h1>
<?php if (!nta_learning_lesson_access(get_current_user_id(), $lesson)) : ?><p>Sign in and complete the required courses or previous lessons to access this lesson.</p><a class="button" href="<?php echo esc_url(is_user_logged_in() ? get_permalink($course) : add_query_arg('return_to', get_permalink(), home_url('/sign-in/'))); ?>"><?php echo is_user_logged_in() ? 'View course requirements' : 'Sign in or create an account'; ?></a>
<?php else : ?><article class="prose"><?php the_content(); ?></article>
<?php $questions = nta_learning_questions($lesson); if ($questions === false) : ?><p>The quiz is being reviewed. Please return shortly.</p><?php else : ?>
<form class="nta-form nta-quiz" data-lesson-form data-endpoint="<?php echo esc_url(rest_url('nta/v1/learning/lessons/' . $lesson . '/complete')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('wp_rest')); ?>">
<h2><?php echo $questions ? 'Check your understanding' : 'Finish this lesson'; ?></h2>
<?php if ($questions) : ?><p>Pass mark: <?php echo max(1, min(100, (int) (nta_learning_meta($lesson, 'nta_quiz_pass') ?: 70))); ?>%. You can try again.</p><?php endif; ?>
<?php foreach ($questions as $index => $question) : ?><fieldset><legend><?php echo esc_html(($index + 1) . '. ' . $question['question']); ?></legend><?php foreach ($question['choices'] as $choice => $label) : ?><label><input type="radio" name="answer_<?php echo (int) $index; ?>" value="<?php echo (int) $choice; ?>" required> <?php echo esc_html($label); ?></label><?php endforeach; ?></fieldset><?php endforeach; ?>
<button class="button"><?php echo $questions ? 'Submit answers' : 'Mark as complete'; ?></button><p role="status" data-lesson-result></p><a href="<?php echo esc_url(get_permalink($course)); ?>">Return to course →</a></form>
<?php endif; endif; ?></div></section><?php endwhile; get_footer(); ?>
