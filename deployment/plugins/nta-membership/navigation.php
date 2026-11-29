<?php
/** Optional membership behaviour on real WordPress menu items. No links are injected. */
defined('ABSPATH') || exit;
add_action('wp_nav_menu_item_custom_fields', function ($id) {
    $visibility = get_post_meta($id, '_nta_member_menu_visibility', true) ?: 'all';
    $label = get_post_meta($id, '_nta_member_menu_label', true);
    $page = (int) get_post_meta($id, '_nta_member_menu_page', true);
    ?>
    <div class="description description-wide" style="clear:both;padding-top:10px">
        <input type="hidden" name="nta-menu-fields[<?php echo (int) $id; ?>]" value="1">
        <p><strong>Member navigation</strong></p>
        <p><label>Show this item<br><select name="nta-menu-visibility[<?php echo (int) $id; ?>]">
            <?php foreach (['all' => 'Everyone', 'guests' => 'Signed-out visitors only', 'members' => 'Signed-in members only'] as $value => $text) : ?>
            <option value="<?php echo esc_attr($value); ?>" <?php selected($visibility, $value); ?>><?php echo esc_html($text); ?></option>
            <?php endforeach; ?></select></label></p>
        <p><label>Label when signed in (optional)<br><input class="widefat" name="nta-menu-label[<?php echo (int) $id; ?>]" value="<?php echo esc_attr($label); ?>"></label></p>
        <p><label>Destination when signed in (optional)<br><?php wp_dropdown_pages(['name' => 'nta-menu-page[' . (int) $id . ']', 'selected' => $page, 'show_option_none' => 'Keep the original destination', 'option_none_value' => '0']); ?></label></p>
        <p class="description">The standard Navigation Label and destination apply to signed-out visitors. Leave the optional fields empty for a normal menu link.</p>
    </div>
    <?php
});
add_action('wp_update_nav_menu_item', function ($menu_id, $id) {
    if (!current_user_can('edit_theme_options') || empty($_POST['nta-menu-fields'][$id])) return;
    $nonce = is_string($_POST['update-nav-menu-nonce'] ?? null) ? wp_unslash($_POST['update-nav-menu-nonce']) : '';
    if (!wp_verify_nonce($nonce, 'update-nav_menu')) return;
    $visibility = sanitize_key(wp_unslash($_POST['nta-menu-visibility'][$id] ?? 'all'));
    update_post_meta($id, '_nta_member_menu_visibility', in_array($visibility, ['all', 'guests', 'members'], true) ? $visibility : 'all');
    update_post_meta($id, '_nta_member_menu_label', sanitize_text_field(wp_unslash($_POST['nta-menu-label'][$id] ?? '')));
    $page = absint($_POST['nta-menu-page'][$id] ?? 0);
    update_post_meta($id, '_nta_member_menu_page', $page && get_post_type($page) === 'page' && get_post_status($page) === 'publish' ? $page : 0);
}, 10, 2);
add_filter('wp_nav_menu_objects', function ($items) {
    $member = is_user_logged_in() && !nta_member_is_staff();
    $hidden = [];
    foreach ($items as $item) {
        $visibility = get_post_meta($item->ID, '_nta_member_menu_visibility', true);
        if (($visibility === 'guests' && $member) || ($visibility === 'members' && !$member)) $hidden[$item->ID] = true;
    }
    // Hide descendants as well, even if menu items arrive in a different order.
    do {
        $before = count($hidden);
        foreach ($items as $item) if (isset($hidden[(int) $item->menu_item_parent])) $hidden[$item->ID] = true;
    } while (count($hidden) !== $before);
    foreach ($items as $item) {
        if (!$member || isset($hidden[$item->ID])) continue;
        $label = get_post_meta($item->ID, '_nta_member_menu_label', true);
        $page = (int) get_post_meta($item->ID, '_nta_member_menu_page', true);
        if ($label !== '') $item->title = $label;
        if ($page && get_post_type($page) === 'page' && get_post_status($page) === 'publish') {
            $item->url = get_permalink($page);
            $item->classes = array_diff($item->classes, ['current-menu-item', 'current_page_item']);
            $item->current = is_page($page);
            if ($item->current) $item->classes[] = 'current-menu-item';
        }
    }
    return array_values(array_filter($items, static fn($item) => !isset($hidden[$item->ID])));
});
