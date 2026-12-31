<?php
if (!defined('ABSPATH')) {
    exit;
}

final class QuickIndex_Lite_DB
{
    public static function table_history(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'quickindex_lite_history';
    }

    public static function install(): void
    {
        global $wpdb;
        $charset = $wpdb->get_charset_collate();
        $table = self::table_history();

        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT UNSIGNED NULL,
            url VARCHAR(500) NOT NULL,
            action VARCHAR(20) NOT NULL,
            status VARCHAR(20) NOT NULL,
            http_code INT NOT NULL DEFAULT 0,
            message VARCHAR(500) NULL,
            error_details VARCHAR(500) NULL,
            triggered_by VARCHAR(40) NOT NULL DEFAULT 'manual',
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_fi_created (created_at),
            KEY idx_fi_status (status)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        if (get_option('quickindex_lite_settings') === false) {
            add_option('quickindex_lite_settings', [
                'auto_publish' => 1,
                'post_types' => ['post', 'page'],
            ]);
        }
    }

    public static function log(array $entry): void
    {
        global $wpdb;
        $wpdb->insert(self::table_history(), [
            'post_id' => !empty($entry['post_id']) ? (int) $entry['post_id'] : null,
            'url' => esc_url_raw((string) $entry['url']),
            'action' => sanitize_text_field((string) $entry['action']),
            'status' => sanitize_text_field((string) $entry['status']),
            'http_code' => (int) ($entry['http_code'] ?? 0),
            'message' => isset($entry['message']) ? mb_substr((string) $entry['message'], 0, 500) : null,
            'error_details' => isset($entry['error_details']) ? mb_substr((string) $entry['error_details'], 0, 500) : null,
            'triggered_by' => sanitize_text_field((string) ($entry['triggered_by'] ?? 'manual')),
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    public static function stats(): array
    {
        global $wpdb;
        $t = self::table_history();
        $accepted = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE status = 'success'");
        $failed = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t} WHERE status = 'failed'");
        $today = gmdate('Y-m-d 00:00:00');
        $today_count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t} WHERE created_at >= %s", $today));
        return [
            'accepted' => $accepted,
            'failed' => $failed,
            'today' => $today_count,
            'total' => $accepted + $failed,
        ];
    }

    public static function recent(int $limit = 30): array
    {
        global $wpdb;
        $t = self::table_history();
        return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t} ORDER BY id DESC LIMIT %d", $limit), ARRAY_A);
    }
}
