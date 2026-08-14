<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog;
defined('ABSPATH') || exit;

final class Deactivator
{
    public static function deactivate(bool $networkWide = false): void
    {
        if (is_multisite() && $networkWide) {
            Multisite::forEachSite(static function (): void {
                self::deactivateSite();
            });
            delete_site_option('tomevexa_network_version');
            return;
        }

        self::deactivateSite();
    }

    private static function deactivateSite(): void
    {
        \Tomevexa\BookCatalog\Cron\NewReleases::unschedule();
        flush_rewrite_rules(false);
    }
}
