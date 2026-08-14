<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Affiliate;
use Tomevexa\BookCatalog\Config;
defined('ABSPATH') || exit;

final class Amazon
{
    private const MARKETPLACES = [
        'www.amazon.it', 'www.amazon.com', 'www.amazon.co.uk', 'www.amazon.de',
        'www.amazon.fr', 'www.amazon.es', 'www.amazon.nl', 'www.amazon.se',
        'www.amazon.pl', 'www.amazon.ca', 'www.amazon.com.au', 'www.amazon.co.jp',
    ];

    public function __construct(private Config $config) {}
    public static function marketplaces(): array { return self::MARKETPLACES; }

    public function url(int $postId): string
    {
        if (!$this->config->amazonEnabled()) return '';
        $trackingId = trim($this->config->amazonTrackingId());
        $customUrl = (string) get_post_meta($postId, '_tomevexa_amazon_url', true);
        if ($customUrl !== '' && $this->isAllowedAmazonUrl($customUrl)) {
            return $trackingId !== '' ? (string) add_query_arg('tag', $trackingId, $customUrl) : $customUrl;
        }
        if ($trackingId === '') return '';
        $isbn = (string) get_post_meta($postId, '_tomevexa_isbn_13', true);
        if ($isbn === '') $isbn = (string) get_post_meta($postId, '_tomevexa_isbn_10', true);
        $query = $isbn !== '' ? $isbn : get_the_title($postId);
        if ($query === '') return '';
        $marketplace = $this->config->amazonMarketplace();
        if (!in_array($marketplace, self::MARKETPLACES, true)) $marketplace = 'www.amazon.it';
        return (string) add_query_arg(['k' => $query, 'tag' => $trackingId], 'https://' . $marketplace . '/s');
    }

    private function isAllowedAmazonUrl(string $url): bool
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') return false;
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        foreach (self::MARKETPLACES as $marketplace) {
            $allowed = strtolower($marketplace);
            if ($host === $allowed || str_ends_with($host, '.' . $allowed)) return true;
        }
        return false;
    }

    public function button(int $postId, string $class = ''): string
    {
        $url = $this->url($postId);
        if ($url === '') return '';
        $classes = trim('tomevexa-amazon-button ' . sanitize_html_class($class));
        $label = $this->config->amazonButtonLabel();
        /* translators: Placeholder values are supplied at runtime. */
        $accessibleLabel = sprintf(__('%1$s per %2$s su Amazon; si apre in una nuova finestra', 'tomevexa-book-catalog'), $label, get_the_title($postId));
        return sprintf(
            '<a class="%1$s" href="%2$s" target="_blank" rel="nofollow sponsored noopener" aria-label="%3$s"><span aria-hidden="true">%4$s</span><span class="tomevexa-screen-reader-text"> %5$s</span></a>',
            esc_attr($classes), esc_url($url), esc_attr($accessibleLabel), esc_html($label), esc_html__('Si apre in una nuova finestra.', 'tomevexa-book-catalog')
        );
    }

    public function appendToSingle(string $content): string
    {
        if (!is_singular('tomevexa_book') || !in_the_loop() || !is_main_query()) return $content;
        wp_enqueue_style('tomevexa-book-catalog');
        $button = $this->button(get_the_ID(), 'tomevexa-amazon-button--single');
        return $button !== '' ? $content . '<div class="tomevexa-amazon-wrap">' . $button . '</div>' : $content;
    }
}
