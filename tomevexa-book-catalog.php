<?php
/**
 * Plugin Name: Tomevexa Book Catalog di Francesco La Mancusa
 * Description: Build and manage a WordPress book catalogue with configurable bibliographic sources, optional Amazon integration, author profiles, shortcodes, and blocks.
 * Version: 1.0.1
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Francesco La Mancusa
 * License: GPL-2.0-or-later
 * Text Domain: tomevexa-book-catalog
 * Domain Path: /languages
 */

defined('ABSPATH') || exit;

define('TOMEVEXA_VERSION', '1.0.1');
define('TOMEVEXA_PLUGIN_FILE', __FILE__);
define('TOMEVEXA_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('TOMEVEXA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('TOMEVEXA_PLUGIN_URL', plugin_dir_url(__FILE__));



require_once TOMEVEXA_PLUGIN_DIR . 'includes/Autoloader.php';
Tomevexa\BookCatalog\Autoloader::register();

register_activation_hook(__FILE__, ['Tomevexa\BookCatalog\\Activator', 'activate']);
register_deactivation_hook(__FILE__, ['Tomevexa\BookCatalog\\Deactivator', 'deactivate']);

add_action('plugins_loaded', static function (): void {
    Tomevexa\BookCatalog\Plugin::instance()->boot();
});
