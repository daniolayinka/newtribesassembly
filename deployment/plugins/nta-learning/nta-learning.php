<?php
/**
 * Plugin Name: NTA Learning
 * Description: Native member courses, lessons, quizzes, progress and ordered learning paths.
 * Version: 1.0.0
 */
defined('ABSPATH') || exit;
add_action('init', function () {
    foreach (['nta_course' => ['Courses', 'Course', 'courses'], 'nta_lesson' => ['Lessons', 'Lesson', 'lessons'], 'nta_path' => ['Learning paths', 'Learning path', 'learning-paths']] as $type => $labels) {
        register_post_type($type, ['labels' => ['name' => $labels[0], 'singular_name' => $labels[1]], 'public' => $type !== 'nta_lesson', 'publicly_queryable' => true, 'show_ui' => true,
            'show_in_rest' => $type !== 'nta_lesson', 'exclude_from_search' => $type === 'nta_lesson', 'rewrite' => ['slug' => $labels[2], 'with_front' => false],
            'show_in_menu' => $type === 'nta_course' ? true : 'edit.php?post_type=nta_course', 'menu_icon' => 'dashicons-welcome-learn-more',
            'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'revisions']]);
    }
});
function nta_learning_meta($id, $key) { return function_exists('carbon_get_post_meta') ? carbon_get_post_meta($id, $key) : get_post_meta($id, '_' . $key, true); }
function nta_learning_course_options() {
    $options = ['' => 'Choose a course'];
    foreach (get_posts(['post_type' => 'nta_course', 'post_status' => ['publish', 'draft'], 'numberposts' => -1]) as $course) $options[$course->ID] = $course->post_title;
    return $options;
}
add_action('carbon_fields_register_fields', function () {
    if (!class_exists('Carbon_Fields\Container')) return;
    \Carbon_Fields\Container::make('post_meta', 'Course progression')->where('post_type', '=', 'nta_course')->add_fields([
        \Carbon_Fields\Field::make('checkbox', 'nta_course_sequential', 'Complete lessons in order')->set_default_value(true),
        \Carbon_Fields\Field::make('complex', 'nta_course_prerequisites', 'Required courses')->add_fields([
            \Carbon_Fields\Field::make('select', 'course', 'Course')->set_options('nta_learning_course_options')->set_required(true),
        ])->set_help_text('Members must finish all required courses first. Do not create circular prerequisites.'),
    ]);
    \Carbon_Fields\Container::make('post_meta', 'Lesson and quiz')->where('post_type', '=', 'nta_lesson')->add_fields([
        \Carbon_Fields\Field::make('select', 'nta_lesson_course', 'Course')->set_options('nta_learning_course_options')->set_required(true),
        \Carbon_Fields\Field::make('text', 'nta_lesson_order', 'Lesson position')->set_attribute('type', 'number')->set_default_value(1),
        \Carbon_Fields\Field::make('text', 'nta_quiz_pass', 'Quiz pass mark (%)')->set_attribute('type', 'number')->set_default_value(70),
        \Carbon_Fields\Field::make('complex', 'nta_quiz_questions', 'Quiz questions (optional)')->add_fields([
            \Carbon_Fields\Field::make('text', 'question', 'Question')->set_required(true),
            \Carbon_Fields\Field::make('textarea', 'choices', 'Choices — one per line')->set_required(true)->set_help_text('Enter at least two choices.'),
            \Carbon_Fields\Field::make('text', 'correct', 'Correct choice number (starting at 1)')->set_attribute('type', 'number')->set_required(true),
        ]),
    ]);
    \Carbon_Fields\Container::make('post_meta', 'Learning path')->where('post_type', '=', 'nta_path')->add_fields([
        \Carbon_Fields\Field::make('complex', 'nta_path_courses', 'Courses in order')->add_fields([
            \Carbon_Fields\Field::make('select', 'course', 'Course')->set_options('nta_learning_course_options')->set_required(true),
        ])->set_help_text('Drag courses into learning order. Courses in this path unlock after the preceding courses are complete, including when accessed directly.'),
    ]);
});
function nta_learning_public($id, $type) { $post = get_post($id); return $post && $post->post_type === $type && $post->post_status === 'publish' && !$post->post_password; }
function nta_learning_lessons($course) {
    $lessons = array_filter(get_posts(['post_type' => 'nta_lesson', 'post_status' => 'publish', 'numberposts' => -1]), static fn($lesson) => !$lesson->post_password && (int) nta_learning_meta($lesson->ID, 'nta_lesson_course') === (int) $course);
    usort($lessons, static fn($a, $b) => (int) nta_learning_meta($a->ID, 'nta_lesson_order') <=> (int) nta_learning_meta($b->ID, 'nta_lesson_order') ?: $a->ID <=> $b->ID);
    return $lessons;
}
function nta_learning_done($user, $lesson) { return (bool) get_user_meta($user, '_nta_lesson_done_' . $lesson, true); }
function nta_learning_progress($user, $course) {
    $lessons = nta_learning_lessons($course); $done = 0;
    foreach ($lessons as $lesson) if (nta_learning_done($user, $lesson->ID)) $done++;
    return ['done' => $done, 'total' => count($lessons), 'percent' => $lessons ? (int) floor(100 * $done / count($lessons)) : 0];
}
function nta_learning_course_done($user, $course) { $progress = nta_learning_progress($user, $course); return $progress['total'] > 0 && $progress['done'] === $progress['total']; }
function nta_learning_requirements($course) {
    $required = array_map(static fn($row) => (int) ($row['course'] ?? 0), (array) nta_learning_meta($course, 'nta_course_prerequisites'));
    foreach (get_posts(['post_type' => 'nta_path', 'post_status' => 'publish', 'numberposts' => -1]) as $path) {
        if ($path->post_password) continue;
        $before = [];
        foreach ((array) nta_learning_meta($path->ID, 'nta_path_courses') as $row) {
            $id = (int) ($row['course'] ?? 0);
            if ($id === (int) $course) { $required = array_merge($required, $before); break; }
            if ($id) $before[] = $id;
        }
    }
    return array_values(array_unique(array_filter($required)));
}
function nta_learning_course_access($user, $course, $visited = []) {
    if (!$user || !nta_learning_public($course, 'nta_course')) return false;
    if (user_can($user, 'edit_post', $course)) return true;
    if (in_array((int) $course, $visited, true)) return false;
    $visited[] = (int) $course;
    foreach (nta_learning_requirements($course) as $required) {
        if (!nta_learning_course_access($user, $required, $visited) || !nta_learning_course_done($user, $required)) return false;
    }
    return true;
}
function nta_learning_lesson_access($user, $lesson) {
    if (!nta_learning_public($lesson, 'nta_lesson')) return false;
    $course = (int) nta_learning_meta($lesson, 'nta_lesson_course');
    if (!nta_learning_course_access($user, $course)) return false;
    if (user_can($user, 'edit_post', $lesson) || !nta_learning_meta($course, 'nta_course_sequential')) return true;
    foreach (nta_learning_lessons($course) as $item) {
        if ($item->ID === (int) $lesson) return true;
        if (!nta_learning_done($user, $item->ID)) return false;
    }
    return false;
}
function nta_learning_questions($lesson) {
    $questions = [];
    foreach ((array) nta_learning_meta($lesson, 'nta_quiz_questions') as $row) {
        $choices = array_values(array_filter(array_map('trim', preg_split('/\R/', $row['choices'] ?? '')), 'strlen'));
        $correct = (int) ($row['correct'] ?? 0) - 1;
        if (empty($row['question']) || count($choices) < 2 || !isset($choices[$correct])) return false;
        $questions[] = ['question' => $row['question'], 'choices' => $choices, 'correct' => $correct];
    }
    return $questions;
}
function nta_learning_grade($questions, $answers, $pass) {
    $correct = 0;
    foreach ($questions as $index => $question) {
        if (!isset($answers[$index]) || !is_numeric($answers[$index]) || (int) $answers[$index] !== $question['correct']) continue;
        $correct++;
    }
    $score = $questions ? (int) floor(100 * $correct / count($questions)) : 100;
    return ['score' => $score, 'passed' => $score >= max(1, min(100, (int) $pass))];
}
add_action('rest_api_init', function () {
    register_rest_route('nta/v1', '/learning/lessons/(?P<id>\d+)/complete', ['methods' => 'POST', 'permission_callback' => function ($request) {
        return nta_learning_lesson_access(get_current_user_id(), (int) $request['id']) ?: new WP_Error('access', 'Sign in and complete the required courses or previous lessons first.', ['status' => 403]);
    }, 'callback' => function ($request) {
        $lesson = (int) $request['id']; $user = get_current_user_id();
        if (function_exists('nta_member_rate') && !nta_member_rate('quiz:' . $user . ':' . $lesson, 30, HOUR_IN_SECONDS)) return new WP_Error('rate', 'Please wait before trying again.', ['status' => 429]);
        $questions = nta_learning_questions($lesson);
        if ($questions === false) return new WP_Error('quiz', 'This quiz needs an administrator to check its configuration.', ['status' => 503]);
        $body = $request->get_json_params(); $answers = $body['answers'] ?? [];
        if (!is_array($answers) || count($answers) !== count($questions) || array_filter($answers, static fn($value) => !is_int($value) || $value < 0)) return new WP_Error('answers', 'Choose an answer for each question.', ['status' => 400]);
        $result = nta_learning_grade($questions, $answers, nta_learning_meta($lesson, 'nta_quiz_pass') ?: 70);
        $previous = (array) get_user_meta($user, '_nta_quiz_' . $lesson, true);
        update_user_meta($user, '_nta_quiz_' . $lesson, ['score' => $result['score'], 'best' => max($result['score'], $previous['best'] ?? 0), 'attempts' => ($previous['attempts'] ?? 0) + 1, 'at' => gmdate('c')]);
        if ($result['passed']) update_user_meta($user, '_nta_lesson_done_' . $lesson, gmdate('c'));
        $course = (int) nta_learning_meta($lesson, 'nta_lesson_course');
        $result['progress'] = nta_learning_progress($user, $course); $result['courseUrl'] = get_permalink($course);
        $response = new WP_REST_Response($result); $response->header('Cache-Control', 'no-store'); return $response;
    }]);
});
// A lesson's feed/embed must not bypass its member and prerequisite gates.
add_action('template_redirect', function () {
    if (is_singular(['nta_lesson', 'nta_course', 'nta_path']) || is_page('learn')) {
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true); nocache_headers();
        if (is_singular('nta_lesson') && (is_feed() || is_embed())) wp_die('Open this lesson from the learning area.', '', ['response' => 403]);
    }
}, 0);
add_filter('the_content', function ($content) {
    if (get_post_type() === 'nta_lesson' && !is_admin() && !nta_learning_lesson_access(get_current_user_id(), get_the_ID())) return '<p>Sign in and complete the prerequisites to access this lesson.</p>';
    return $content;
}, 1);
register_activation_hook(__FILE__, function () { update_option('nta_learning_flush', 1); });
add_action('init', function () { if (get_option('nta_learning_flush')) { flush_rewrite_rules(false); delete_option('nta_learning_flush'); } }, 99);
