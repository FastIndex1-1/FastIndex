<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}quickindex_lite_history");
delete_option('quickindex_lite_settings');
delete_option('quickindex_lite_quota_reset');

$upload = wp_upload_dir();
$dir = trailingslashit($upload['basedir']) . 'quickindex-private';
if (is_dir($dir)) {
    foreach (glob($dir . '/*') ?: [] as $file) {
        if (is_file($file)) {
            wp_delete_file($file);
        }
    }
    global $wp_filesystem;
    if (empty($wp_filesystem)) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        WP_Filesystem();
    }
    if (!empty($wp_filesystem)) {
        $wp_filesystem->rmdir($dir);
    }
}
