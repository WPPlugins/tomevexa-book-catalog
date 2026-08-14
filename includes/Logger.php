<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog;
defined('ABSPATH') || exit;

final class Logger
{
    public function info(string $message, array $context = []): void
    {
        $this->error($message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        if ((bool) get_option('tomevexa_debug', false) && defined('WP_DEBUG') && WP_DEBUG) {
            do_action('tomevexa-book-catalog_log', $message, $context);
        }
    }
}
