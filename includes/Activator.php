<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog;
defined('ABSPATH') || exit;

final class Activator
{
    /**
     * Activate Tomevexa Book Catalog for one site or for every site in a network.
     */
    public static function activate(bool $networkWide = false): void
    {
        if (is_multisite() && $networkWide) {
            Multisite::forEachSite(static function (): void {
                self::activateSite(false);
            });
            update_site_option('tomevexa_network_version', TOMEVEXA_VERSION);
            return;
        }

        self::activateSite(true);
    }

    /** Initialize the plugin data belonging to the current site. */
    public static function activateSite(bool $allowRedirect = false): void
    {
        if (false === get_option(Config::OPTION_NAME, false)) {
            add_option(Config::OPTION_NAME, Config::defaults(), '', false);
        }

        (new \Tomevexa\BookCatalog\CPT\BookPostType())->register();
        (new \Tomevexa\BookCatalog\CPT\Taxonomies())->register();
        SearchPages::create();

        if ((new Config())->newReleasesEnabled()) {
            \Tomevexa\BookCatalog\Cron\NewReleases::schedule();
        }

        flush_rewrite_rules(false);
        update_option('tomevexa_version', TOMEVEXA_VERSION, false);
        update_option('tomevexa_multisite_ready', 1, false);

        if ($allowRedirect && !is_network_admin()) {
            set_transient('tomevexa_activation_redirect', 1, 60);
        }
    }
}
