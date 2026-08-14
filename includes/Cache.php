<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog;
defined('ABSPATH') || exit;

final class Cache
{
    public function __construct(private ?Config $config = null) { $this->config ??= new Config(); }
    public function get(string $key): mixed { return $this->config->cacheEnabled() ? get_transient($this->key($key)) : false; }
    public function set(string $key, mixed $value, ?int $expiration = null): bool
    {
        return $this->config->cacheEnabled() && set_transient($this->key($key), $value, $expiration ?? $this->config->cacheTtl());
    }
    public function remember(string $key, callable $callback): mixed
    {
        $cached = $this->get($key);
        if ($cached !== false) return $cached;
        $value = $callback();
        if (!is_wp_error($value)) $this->set($key, $value);
        return $value;
    }
    private function key(string $key): string { return 'tomevexa_' . md5($key); }
}
