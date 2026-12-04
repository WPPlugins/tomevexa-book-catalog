<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\API;
use Tomevexa\BookCatalog\Config;
defined('ABSPATH') || exit;

/** Local, credential-scoped cache and circuit breaker for this provider only. */
final class GoogleBooksCache
{
    private const PREFIX = 'tomevexa_gb_v2_';
    public function __construct(private Config $config) {}

    private function scope(): string
    {
        // Store only a one-way digest of the credential, never the API key or URL.
        return substr(hash('sha256', $this->config->googleBooksApiKey()), 0, 32);
    }

    private function pauseKey(): string { return self::PREFIX . 'pause_' . $this->scope(); }
    public function pausedUntil(): int { return max(0, (int) get_transient($this->pauseKey())); }

    public function request(string $url, array $args, bool $bypassCache = false): array|\WP_Error
    {
        $key = self::PREFIX . hash('sha256', $url);
        if (!$bypassCache && $this->config->cacheEnabled()) {
            $cached = get_transient($key);
            if (is_array($cached) && isset($cached['response'], $cached['body'])) return $cached;
        }
        if ($this->pausedUntil() > time()) {
            return new \WP_Error('google_books_quota_pause', __('Google Books è temporaneamente in pausa per limite di quota.', 'tomevexa-book-catalog'), ['provider'=>'google_books', 'http_status'=>429, 'retry_at'=>$this->pausedUntil()]);
        }
        $response = wp_remote_get($url, $args);
        if (is_wp_error($response)) return $response;
        $status = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        $reason = (string) ($data['error']['errors'][0]['reason'] ?? $data['error']['status'] ?? '');
        $quota = $status === 429 || ($status === 403 && preg_match('/^(?:dailyLimitExceeded|quotaExceeded|rateLimitExceeded|userRateLimitExceeded|RESOURCE_EXHAUSTED)$/iD', $reason));
        if ($quota) {
            $ttl = strcasecmp($reason, 'dailyLimitExceeded') === 0 ? 6 * HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS;
            $retry = wp_remote_retrieve_header($response, 'retry-after');
            if (is_scalar($retry) && (string) $retry !== '') {
                $seconds = ctype_digit((string) $retry) ? (int) $retry : max(0, (int) strtotime((string) $retry) - time());
                $ttl = max($ttl, min(DAY_IN_SECONDS, $seconds));
            }
            set_transient($this->pauseKey(), time() + $ttl, $ttl);
        } elseif ($status === 200 && is_array($data) && isset($data['totalItems']) && !isset($data['error']) && strlen($body) <= 2000000 && $this->config->cacheEnabled() && !$bypassCache) {
            $ttl = min($this->config->cacheTtl(), empty($data['items']) ? HOUR_IN_SECONDS : 6 * HOUR_IN_SECONDS);
            // Cache only the normalized response shape, with no request URL or headers.
            set_transient($key, ['headers'=>[], 'body'=>$body, 'response'=>['code'=>200, 'message'=>'OK'], 'cookies'=>[], 'filename'=>null], $ttl);
        }
        return $response;
    }
}
