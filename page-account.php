<?php
if (!is_user_logged_in()) { wp_safe_redirect(add_query_arg('return_to', home_url('/account/'), home_url('/sign-in/'))); exit; }
get_header(); $user = wp_get_current_user(); ?>
<section class="section nta-platform-page"><div class="wrap nta-account"><p class="eyebrow">My account</p><h1>Welcome, <?php echo esc_html($user->display_name); ?></h1><p>Your conversations and learning, together in one account.</p>
<div class="actions"><a class="button" href="<?php echo esc_url(home_url('/learn/')); ?>">Continue learning</a><a class="button outline" href="<?php echo esc_url(home_url('/streams/')); ?>">Watch streams</a><?php if (function_exists('nta_feedback_responder') && nta_feedback_responder()) : ?><a class="button outline" href="<?php echo esc_url(home_url('/support/')); ?>">Responder workspace</a><?php endif; ?><a href="<?php echo esc_url(nta_member_logout_url()); ?>">Sign out</a></div>
<p class="nta-muted"><?php echo esc_html($user->user_email ?: 'Connect an email to receive reply notifications.'); ?></p>
<?php if (function_exists('nta_member_email_verified') && !nta_member_email_verified($user->ID)) : ?><div class="nta-notice"><p>Verify your email to receive reply notifications and record learning progress.</p>
<?php if ($user->user_email) : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('nta_member'); ?><input type="hidden" name="action" value="nta_member"><input type="hidden" name="mode" value="email_verify_send"><button class="button">Send verification email</button></form><?php endif; ?>
<?php if (function_exists('nta_member_google_ready') && nta_member_google_ready()) : ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('nta_member'); ?><input type="hidden" name="action" value="nta_member"><input type="hidden" name="mode" value="google"><input type="hidden" name="return_to" value="<?php echo esc_url(home_url('/account/')); ?>"><button class="button outline">Connect Google</button></form><?php endif; ?>
<?php if (isset($_GET['verification'])) : ?><p role="status">Verification email requested. Please check your inbox.</p><?php endif; ?></div><?php endif; ?>
<?php if (function_exists('nta_feedback_can_read')) get_template_part('template-parts/conversations'); ?>
<p class="nta-muted">New enquiries after a stream ends? <a href="<?php echo esc_url(home_url('/contact/')); ?>">Contact us →</a></p>
</div></section><?php get_footer(); ?>
