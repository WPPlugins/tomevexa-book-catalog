<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog;

defined('ABSPATH') || exit;

/**
 * WordPress Multisite lifecycle integration.
 *
 * Each site keeps independent settings, books, pages and scheduled events.
 */
final class Multisite
{
    /** Register initialization for sites created after network activation. */
    public function register(): void
    {
        if (!is_multisite()) {
            return;
        }

        add_action('wp_initialize_site', [$this, 'initializeSite'], 20, 1);
    }

    /** Initialize a newly created site only when Tomevexa Book Catalog is network-active. */
    public function initializeSite(\WP_Site $site): void
    {
        if (!self::isNetworkActive()) {
            return;
        }

        switch_to_blog((int) $site->blog_id);
        try {
            Activator::activateSite(false);
        } finally {
            restore_current_blog();
        }
    }

    /** Determine whether the plugin is active for the entire network. */
    public static function isNetworkActive(): bool
    {
        if (!is_multisite()) {
            return false;
        }

        if (!function_exists('is_plugin_active_for_network')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active_for_network(TOMEVEXA_PLUGIN_BASENAME);
    }

    /** Execute a callback once for every site in the network. */
    public static function forEachSite(callable $callback): void
    {
        $siteIds = get_sites([
            'fields' => 'ids',
            'number' => 0,
        ]);

        foreach ($siteIds as $siteId) {
            switch_to_blog((int) $siteId);
            try {
                $callback((int) $siteId);
            } finally {
                restore_current_blog();
            }
        }
    }
}
