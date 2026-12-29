<?php
/**
 * Plugin Name: FastIndex Lite — Google Indexing API
 * Plugin URI:  https://github.com/FastIndex1-1/FastIndex
 * Description: Lightweight, zero-dependency Google Indexing API plugin for WordPress with protected service account storage, automatic publish notifications, HTTP 429 quota detection, and clean submission history.
 * Version:     1.0.0
 * Author:      FastIndex
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Text Domain: fastindex-lite-google-indexing-api
 */

if (!defined('ABSPATH')) {
    exit;
}

define('FASTINDEX_LITE_VERSION', '1.0.0');
define('FASTINDEX_LITE_FILE', __FILE__);
define('FASTINDEX_LITE_DIR', plugin_dir_path(__FILE__));
define('FASTINDEX_LITE_URL', plugin_dir_url(__FILE__));

require_once FASTINDEX_LITE_DIR . 'includes/class-fastindex-credentials.php';
require_once FASTINDEX_LITE_DIR . 'includes/class-fastindex-client.php';
require_once FASTINDEX_LITE_DIR . 'includes/class-fastindex-db.php';
require_once FASTINDEX_LITE_DIR . 'includes/class-fastindex-plugin.php';

register_activation_hook(__FILE__, ['FastIndex_Lite_DB', 'install']);
add_action('plugins_loaded', static function (): void {
    FastIndex_Lite_Plugin::instance()->boot();
});
