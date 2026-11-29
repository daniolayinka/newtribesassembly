<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php
$logo = (int) nta_theme_option('nta_logo');
$header_action = nta_header_action();
?>
<header class="site-header<?php if (($header_action['type'] ?? '') === 'account') echo ' has-account-action'; ?>">
    <div class="wrap">
        <a class="brand" href="<?php echo esc_url(home_url('/')); ?>">
            <?php if ($logo): ?>
                <?php echo wp_get_attachment_image($logo, 'full', false, ['class' => 'brand-image', 'style' => 'max-height:58px;width:auto;max-width:180px;object-fit:contain', 'alt' => get_bloginfo('name')]); ?>
            <?php else: ?>
                <span class="brand-mark" aria-label="New Tribes Assembly">†</span>
            <?php endif; ?>
        </a>
        <button class="menu-toggle" type="button" aria-controls="primary-navigation" aria-expanded="false">
            <span aria-hidden="true"></span><span aria-hidden="true"></span><span aria-hidden="true"></span>
            <span class="screen-reader-text">Open menu</span>
        </button>
        <?php nta_menu(); ?>
        <?php if (($header_action['type'] ?? '') === 'account') : ?>
            <a class="header-account" href="<?php echo esc_url($header_action['url']); ?>" aria-label="<?php echo esc_attr($header_action['label']); ?>" title="<?php echo esc_attr($header_action['label']); ?>"><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><span class="header-account-label"><?php echo esc_html($header_action['label']); ?></span></a>
        <?php elseif ($header_action) : ?>
            <a class="button header-cta" data-aos="fade-left" data-aos-duration="600" href="<?php echo esc_url($header_action['url']); ?>"><?php echo esc_html($header_action['label']); ?></a>
        <?php endif; ?>
    </div>
</header>
<main>
