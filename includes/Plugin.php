<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog;
defined('ABSPATH') || exit;

final class Plugin
{
    private static ?self $instance = null;
    public static function instance(): self { return self::$instance ??= new self(); }
    public function boot(): void
    {
        $config = new Config();
        $cache = new Cache($config);
        $logger = new Logger();
        (new Loader($config, $cache, $logger))->register();
    }
}
