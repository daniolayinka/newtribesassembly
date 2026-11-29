<?php get_header(); ?>
<section class="section nta-platform-page"><div class="wrap nta-contact-page"><p class="eyebrow">We’re here to listen</p><h1>Let’s stay connected.</h1><p>Have a question, need support, or want to share something with us?</p><p>Send a message to our team. Your conversation stays in your account, so you can return to it whenever you need.</p>
<?php if (function_exists('nta_feedback_can_read')) : ?><button class="button" type="button" data-open-feedback>Send a message →</button><p class="nta-muted">Sign in with Google or email after writing your message. Already signed in? Send it straight away.</p><?php else : ?><p>Our contact service is being prepared. Please speak with us at a gathering.</p><?php endif; ?>
<p><a href="<?php echo esc_url(home_url('/account/')); ?>">View your existing conversations →</a></p></div></section>
<?php if (function_exists('nta_feedback_can_read')) get_template_part('template-parts/feedback'); get_footer(); ?>
