<?php
$support = is_page() && get_page_uri(get_queried_object_id()) === 'support/sign-in';
get_header();
$return = function_exists('nta_member_return') ? nta_member_return(wp_unslash($_GET['return_to'] ?? ($support ? home_url('/support/') : ''))) : home_url('/account/');
$notices = ['staff' => 'This is the member sign-in page. Staff should use WordPress admin login.', 'rate' => 'Too many attempts. Please wait and try again.', 'credentials' => 'The sign-in details could not be verified.', 'password' => 'Use a password with at least 12 characters.', 'name' => 'Please enter your name.', 'exists' => 'This identity is already linked to an account. Sign in to that account instead.', 'busy' => 'An account update is already running. Please try again shortly.', 'registration' => 'Your account could not be created. Please try again.', 'google' => 'Google sign-in could not be completed. Please try again.', 'google_unavailable' => 'Google sign-in is not configured yet.', ];
$notices += ['email' => 'Enter a valid email address.', 'email_verified' => 'Your email is verified. You can sign in now.', 'verify_email_invalid' => 'This verification link has expired or is invalid. Request another from My account.', 'reset_invalid' => 'This password link has expired or is invalid. Request a new one.', 'recovery_sent' => 'If an eligible account uses that email, we have requested a password reset email.'];
$mode = sanitize_key($_GET['mode'] ?? 'login');
if (!in_array($mode, ['login', 'register', 'recover', 'reset'], true)) $mode = 'login';
if ($support && $mode === 'register') $mode = 'login';
$notice = is_string($_GET['notice'] ?? null) ? sanitize_key($_GET['notice']) : '';
$auth_fields = static function ($mode) use ($return) {
    wp_nonce_field('nta_member'); ?>
    <input type="hidden" name="action" value="nta_member"><input type="hidden" name="mode" value="<?php echo esc_attr($mode); ?>"><input type="hidden" name="return_to" value="<?php echo esc_attr($return); ?>">
<?php };
?>
<section class="nta-signin-page" aria-labelledby="member-signin-title">
    <div class="nta-signin-shell">
        <aside class="nta-signin-story" aria-label="Our community">
            <img src="<?php echo esc_url(get_theme_file_uri('assets/images/shared-life.jpg')); ?>" alt="Hands sharing bread around a table" width="1536" height="1024" fetchpriority="high">
            <div class="nta-signin-story-copy"><p class="nta-signin-kicker">New Tribes Assembly</p><h2>Growing in faith.<br>Sharing life.</h2><p>A community shaped by the Word,<br>and strengthened through shared life.</p></div>
            <p class="nta-signin-story-note">Worship. Learn. Belong.</p>
        </aside>
        <div class="nta-signin-panel">
            <header class="nta-signin-heading"><p class="nta-signin-kicker"><?php echo $support ? 'Support team' : 'Member access'; ?></p><h1 id="member-signin-title"><?php echo $mode === 'register' ? 'Join the conversation.' : ($mode === 'recover' ? 'Reset your password.' : ($mode === 'reset' ? 'Set your password.' : ($support ? 'Your support workspace.' : 'Welcome back.'))); ?></h1><?php if ($support || str_contains($return, 'feedback=1')) : ?><p><?php echo $support ? 'Sign in to read and respond to conversations.' : 'Sign in or create an account to send your message and receive replies.'; ?></p><?php endif; ?></header>
            <?php if (isset($notices[$notice])) : ?><div class="nta-signin-alert" role="status"><?php echo esc_html($notices[$notice]); ?><?php if ($notice === 'staff') : ?> <a href="<?php echo esc_url(wp_login_url(admin_url())); ?>">Admin login →</a><?php endif; ?></div><?php endif; ?>
            <?php if (!function_exists('nta_member_finish')) : ?><p>Member sign-in is being prepared.</p>
            <?php elseif (is_user_logged_in()) : ?><p>You’re signed in as <?php echo esc_html(wp_get_current_user()->display_name); ?>.</p><a class="nta-auth-submit" href="<?php echo esc_url($return); ?>">Continue to your account →</a>
            <?php else : ?>
            <?php if (!in_array($mode, ['recover', 'reset'], true)) : ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="nta-signin-google">
                <?php $auth_fields('google'); ?><button type="submit" <?php disabled(!nta_member_google_ready()); ?>><img class="nta-google-icon" src="<?php echo esc_url(get_theme_file_uri('assets/icons/google-g.png')); ?>" width="18" height="18" alt="">Continue with Google</button>
            </form>
            <div class="nta-signin-divider"><span>or <?php echo $mode === 'register' ? 'sign up' : 'sign in'; ?> with email</span></div>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="nta-signin-form">
                <?php $auth_fields('email_' . ($mode === 'login' ? 'login' : ($mode === 'register' ? 'register' : ($mode === 'recover' ? 'recover' : 'reset')))); ?>
                <?php if ($mode === 'register') : ?><label for="member-name">Your name</label><input id="member-name" name="name" autocomplete="name" maxlength="100" required><?php endif; ?>
                <?php if ($mode === 'reset') : ?><input type="hidden" name="key" value="<?php echo esc_attr(wp_unslash($_GET['key'] ?? '')); ?>"><input type="hidden" name="login" value="<?php echo esc_attr(wp_unslash($_GET['login'] ?? '')); ?>">
                <?php else : ?><label for="member-email">Email address</label><input id="member-email" name="email" type="email" autocomplete="email" placeholder="you@example.com" required><?php endif; ?>
                <?php if ($mode !== 'recover') : ?>
                <div class="nta-signin-password-label"><label for="member-password"><?php echo $mode === 'login' ? 'Password' : 'Create a password'; ?></label><?php if ($mode === 'login') : ?><a href="<?php echo esc_url(add_query_arg(['mode' => 'recover', 'return_to' => $return], get_permalink())); ?>">Forgot password?</a><?php endif; ?></div>
                <div class="nta-signin-password"><input id="member-password" name="password" type="password" autocomplete="<?php echo $mode === 'login' ? 'current-password' : 'new-password'; ?>" <?php if ($mode !== 'login') echo 'minlength="12"'; ?> required><button type="button" data-toggle-password aria-controls="member-password" aria-label="Show password">Show</button></div>
                <?php if ($mode !== 'login') : ?><small>Use at least 12 characters.</small><?php endif; ?>
                <?php endif; ?>
                <button type="submit" class="nta-auth-submit"><?php echo esc_html(['login' => 'Sign in', 'register' => 'Create account & continue', 'recover' => 'Send reset link', 'reset' => 'Save password & continue'][$mode]); ?><span aria-hidden="true">→</span></button>
            </form>
            <p class="nta-signin-new"><?php if ($mode === 'login' && !$support) : ?>New here? <a href="<?php echo esc_url(add_query_arg(['mode' => 'register', 'return_to' => $return], get_permalink())); ?>">Sign up with email</a><?php else : ?><a href="<?php echo esc_url(add_query_arg('return_to', $return, get_permalink())); ?>">Already have an account? Sign in</a><?php endif; ?></p>
            <?php if ($support) : ?><p class="nta-signin-availability">Responder access is by invitation. Use the email invited by your administrator.</p><?php elseif ($mode === 'register') : ?><p class="nta-signin-availability">We’ll email a verification link. Your message will be sent after you create your account.</p><?php endif; ?>
            <?php endif; ?>
            <p class="nta-signin-footnote">One account for community and learning.</p>
        </div>
    </div>
    <a class="nta-signin-back" href="<?php echo esc_url(home_url('/')); ?>">← Back to New Tribes Assembly</a>
</section>
<?php get_footer(); ?>
