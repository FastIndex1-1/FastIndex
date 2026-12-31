<?php
/**
 * Plugin Name: QuickIndex Lite — Google Indexing API
 * Plugin URI:  https://github.com/QuickIndex1-1/QuickIndex
 * Description: Zero-dependency Google Indexing API plugin with fail-closed AES-256-GCM key encryption, plain-English Error Doctor fixes, server clock-drift checks, auto-publish notifications, and HTTP 429 midnight-PT quota protection.
 * Version:     1.0.0
 * Author:      QuickIndex
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Text Domain: quickindex-lite-google-indexing-api
 */

if (!defined('ABSPATH')) {
    exit;
}

define('QUICKINDEX_LITE_VERSION', '1.0.0');
define('QUICKINDEX_LITE_FILE', __FILE__);
define('QUICKINDEX_LITE_DIR', plugin_dir_path(__FILE__));
define('QUICKINDEX_LITE_URL', plugin_dir_url(__FILE__));

require_once QUICKINDEX_LITE_DIR . 'includes/class-quickindex-credentials.php';
require_once QUICKINDEX_LITE_DIR . 'includes/class-quickindex-client.php';
require_once QUICKINDEX_LITE_DIR . 'includes/class-quickindex-db.php';
require_once QUICKINDEX_LITE_DIR . 'includes/class-quickindex-plugin.php';

register_activation_hook(__FILE__, ['QuickIndex_Lite_DB', 'install']);
add_action('plugins_loaded', static function (): void {
    QuickIndex_Lite_Plugin::instance()->boot();
});
