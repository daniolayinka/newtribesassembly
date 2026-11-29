<?php
/** Install versioned packages by link so theme-repository deployments update them together. */
defined('ABSPATH') || exit;
function nta_platform_link_package($source, $destination, $backup_root) {
    $source = realpath($source);
    if (!$source) return new WP_Error('source_missing', 'Deployment source is missing: ' . basename($destination));
    // A matching link is already connected. Never replace an unrelated symlink.
    if (is_link($destination)) {
        if (realpath($destination) === $source) return 'unchanged';
        return new WP_Error('link_conflict', 'An existing link points elsewhere: ' . basename($destination));
    }
    if (!wp_mkdir_p(dirname($destination))) return new WP_Error('mkdir', 'Cannot create destination parent directory.');
    $temporary = $destination . '.nta-link-' . bin2hex(random_bytes(6));
    if (!symlink($source, $temporary)) return new WP_Error('symlink', 'The server could not create a deployment link. No existing files were changed.');
    $backup = '';
    if (file_exists($destination)) {
        if (!wp_mkdir_p($backup_root)) { unlink($temporary); return new WP_Error('backup', 'Cannot create package backup directory.'); }
        $backup = $backup_root . '/' . basename($destination);
        if (file_exists($backup) || is_link($backup) || !rename($destination, $backup)) { unlink($temporary); return new WP_Error('backup', 'Cannot preserve the existing package. No replacement was installed.'); }
    }
    if (!rename($temporary, $destination)) {
        if ($backup) rename($backup, $destination);
        unlink($temporary);
        return new WP_Error('install', 'Cannot install deployment link. The previous package was restored.');
    }
    return $backup ?: 'linked';
}
