<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Affiliate;
defined('ABSPATH') || exit;

final class IbsButton
{
    public function button(int $postId, string $class = ''): string
    {
        $url = (string) get_post_meta($postId, '_tomevexa_ibs_url', true);
        if (!$this->allowed($url)) return '';
        $label = __('Acquista su IBS.it', 'tomevexa-book-catalog');
        /* translators: Placeholder values are supplied at runtime. */
        return sprintf('<a class="%1$s" href="%2$s" target="_blank" rel="nofollow sponsored noopener" aria-label="%3$s">%4$s</a>', esc_attr(trim('tomevexa-ibs-button ' . sanitize_html_class($class))), esc_url($url), esc_attr(sprintf(__('%1$s per %2$s; si apre in una nuova finestra', 'tomevexa-book-catalog'), $label, get_the_title($postId))), esc_html($label));
    }
    public function appendToSingle(string $content): string
    {
        if (!is_singular('tomevexa_book') || !in_the_loop() || !is_main_query()) return $content;
        $button = $this->button(get_the_ID(), 'tomevexa-ibs-button--single');
        return $button !== '' ? $content . '<div class="tomevexa-ibs-wrap">' . $button . '</div>' : $content;
    }
    private function allowed(string $url): bool
    {
        if ($url === '') return false;
        $parts = wp_parse_url($url);
        return is_array($parts) && strtolower((string)($parts['scheme'] ?? '')) === 'https';
    }
}
