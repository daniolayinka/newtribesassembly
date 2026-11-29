<?php
if (!is_user_logged_in()) { wp_safe_redirect(add_query_arg('return_to', home_url('/support/'), home_url('/support/sign-in/'))); exit; }
get_header(); ?>
<section class="nta-support-page"><div class="wrap"><header class="nta-support-heading"><div><p class="eyebrow">New Tribes Assembly · Support</p><h1>Conversations</h1><p>Listen, respond and help people stay connected.</p></div><div class="nta-support-profile"><span><?php echo esc_html(wp_get_current_user()->display_name); ?></span><a href="<?php echo esc_url(nta_member_logout_url()); ?>">Sign out</a></div></header>
<?php if (!function_exists('nta_feedback_responder') || !nta_feedback_responder()) : ?><div class="nta-notice"><h2>Responder access required</h2><p>This workspace is available to invited, verified responders. Contact your administrator if you need access.</p><a href="<?php echo esc_url(home_url('/account/')); ?>">Go to My account →</a></div>
<?php else : get_template_part('template-parts/conversations', null, ['support' => true]); endif; ?>
</div></section><?php get_footer(); ?>
