<?php
/**
 * Plugin Name: Tomevexa Book Catalog di Francesco La Mancusa
 * Description: Build and manage a WordPress book catalogue with configurable bibliographic sources, optional Amazon integration, author profiles, shortcodes, and blocks.
 * Version: 1.2.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Author: Francesco La Mancusa
 * License: GPL-2.0-or-later
 * Text Domain: tomevexa-book-catalog
 * Domain Path: /languages
 */

defined('ABSPATH') || exit;

define('TOMEVEXA_VERSION', '1.2.0');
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

/**
 * Free-edition companion module discovery.
 * Add-ons remain separate WordPress plugins and must enforce their own licenses.
 */
if (!function_exists('tomevexa_register_module')) {
    function tomevexa_register_module(array $module): void
    {
        $GLOBALS['tomevexa_free_modules'] ??= [];
        $slug = sanitize_key((string) ($module['slug'] ?? ''));
        if ($slug === '') return;
        $module['slug'] = $slug;
        $GLOBALS['tomevexa_free_modules'][$slug] = $module;
        do_action('tomevexa_register_module', $module);
    }
}
if (is_admin() && !is_network_admin()) {
    add_action('plugins_loaded', static function (): void {
        (new Tomevexa\BookCatalog\Admin\Addons())->register();
    }, 40);
}
