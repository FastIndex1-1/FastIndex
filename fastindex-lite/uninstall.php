<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}fastindex_lite_history");
delete_option('fastindex_lite_settings');
delete_option('fastindex_lite_quota_reset');

$upload = wp_upload_dir();
$dir = trailingslashit($upload['basedir']) . 'fastindex-private';
if (is_dir($dir)) {
    foreach (glob($dir . '/*') ?: [] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
    @rmdir($dir);
}
