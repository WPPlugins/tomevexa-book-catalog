<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog;
defined('ABSPATH') || exit;

final class Autoloader
{
    private const PREFIX = 'Tomevexa\BookCatalog\\';
    private const BASE_DIR = TOMEVEXA_PLUGIN_DIR . 'includes/';

    public static function register(): void
    {
        spl_autoload_register([self::class, 'autoload']);
    }

    private static function autoload(string $class): void
    {
        if (!str_starts_with($class, self::PREFIX)) {
            return;
        }
        $relative = substr($class, strlen(self::PREFIX));
        $file = self::BASE_DIR . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
        if (is_readable($file)) {
            require_once $file;
        }
    }
}
