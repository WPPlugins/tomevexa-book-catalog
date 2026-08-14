<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Books;
use Tomevexa\BookCatalog\CPT\BookPostType;
defined('ABSPATH') || exit;

/** Imports books previously catalogued by themes or third-party plugins. */
final class LegacyImporter
{
    private const ISBN_KEYS = ['isbn','isbn10','isbn_10','isbn13','isbn_13','book_isbn','product_isbn','_isbn','_isbn13','wpcf-isbn'];
    private const ASIN_KEYS = ['asin','amazon_asin','_asin','book_asin'];
    private const AMAZON_URL_KEYS = ['amazon_url','amazon_link','affiliate_url','buy_url','product_url'];
    private const AUTHOR_KEYS = ['author','authors','book_author','autore','book_authors'];
    private const PUBLISHER_KEYS = ['publisher','editore','book_publisher'];
    private const COVER_KEYS = ['cover','cover_url','book_cover','image_url','thumbnail_url'];

    public function __construct(private Repository $repository) {}

    public function importAll(int $limit = 500): array
    {
        $ids = get_posts([
            'post_type' => 'any', 'post_status' => ['publish','draft','pending','private'],
            'fields' => 'ids', 'posts_per_page' => max(1, min(2000, $limit)),
            'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => false,
        ]);
        $summary = ['scanned'=>0, 'imported'=>0, 'updated'=>0, 'skipped'=>0, 'errors'=>[]];
        foreach ($ids as $postId) {
            $postId = (int) $postId;
            if (get_post_type($postId) === BookPostType::POST_TYPE || wp_is_post_revision($postId)) continue;
            $summary['scanned']++;
            $book = $this->normalizePost($postId);
            if ($book === null) { $summary['skipped']++; continue; }
            $result = $this->repository->importWithStatus($book);
            if (is_wp_error($result)) { $summary['errors'][] = sprintf('#%d: %s', $postId, $result->get_error_message()); continue; }
            $result['created'] ? $summary['imported']++ : $summary['updated']++;
            update_post_meta((int) $result['post_id'], '_tomevexa_imported_from_post_id', $postId);
            update_post_meta((int) $result['post_id'], '_tomevexa_imported_from_post_type', (string) get_post_type($postId));
        }
        return $summary;
    }

    private function normalizePost(int $postId): ?array
    {
        $post = get_post($postId);
        if (!$post instanceof \WP_Post || trim($post->post_title) === '') return null;
        $meta = get_post_meta($postId);
        $isbn = $this->cleanIsbn($this->firstMeta($meta, self::ISBN_KEYS));
        if ($isbn === '') $isbn = $this->extractIsbn($post->post_content . ' ' . $post->post_excerpt);
        $asin = $this->cleanAsin($this->firstMeta($meta, self::ASIN_KEYS));
        $amazonUrl = esc_url_raw($this->firstMeta($meta, self::AMAZON_URL_KEYS));
        if ($asin === '' && $amazonUrl !== '') $asin = $this->asinFromUrl($amazonUrl);

        // Require a strong book signal to avoid importing ordinary posts/pages.
        if ($isbn === '' && $asin === '' && $amazonUrl === '') return null;
        $authors = $this->splitValues($this->firstMeta($meta, self::AUTHOR_KEYS));
        $publisher = sanitize_text_field($this->firstMeta($meta, self::PUBLISHER_KEYS));
        $cover = esc_url_raw($this->firstMeta($meta, self::COVER_KEYS));
        if ($cover === '') $cover = (string) get_the_post_thumbnail_url($postId, 'full');
        $categories = wp_get_post_terms($postId, get_object_taxonomies($post->post_type), ['fields'=>'names']);
        if (is_wp_error($categories)) $categories = [];

        return [
            'title'=>sanitize_text_field($post->post_title), 'subtitle'=>'',
            'description'=>wp_kses_post($post->post_content), 'authors'=>$authors,
            'publisher'=>$publisher, 'categories'=>array_values(array_unique(array_map('sanitize_text_field', $categories))),
            'isbn_10'=>strlen($isbn) === 10 ? strtoupper($isbn) : '', 'isbn_13'=>strlen($isbn) === 13 ? $isbn : '',
            'amazon_asin'=>$asin, 'published_date'=>'', 'page_count'=>'', 'language'=>'it',
            'cover_url'=>$cover, 'amazon_url'=>$amazonUrl, 'ibs_url'=>'',
        ];
    }

    private function firstMeta(array $meta, array $aliases): string
    {
        foreach ($meta as $key => $values) {
            $normalized = strtolower(ltrim((string) $key, '_'));
            foreach ($aliases as $alias) {
                if ($normalized !== strtolower(ltrim($alias, '_'))) continue;
                $value = maybe_unserialize($values[0] ?? '');
                if (is_array($value)) $value = implode(', ', array_filter(array_map('strval', $value), 'strlen'));
                if (is_scalar($value) && trim((string) $value) !== '') return trim((string) $value);
            }
        }
        return '';
    }

    private function splitValues(string $value): array
    {
        if ($value === '') return [];
        return array_values(array_unique(array_filter(array_map('sanitize_text_field', preg_split('/[,;|]+/', $value) ?: []))));
    }
    private function cleanIsbn(string $value): string { $v = preg_replace('/[^0-9Xx]/', '', $value) ?? ''; return in_array(strlen($v), [10,13], true) ? strtoupper($v) : ''; }
    private function extractIsbn(string $text): string { return preg_match('/(?:97[89][\s-]?)?[0-9][0-9\s-]{8,15}[0-9Xx]/', $text, $m) ? $this->cleanIsbn($m[0]) : ''; }
    private function cleanAsin(string $value): string { $v = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $value) ?? ''); return strlen($v) === 10 ? $v : ''; }
    private function asinFromUrl(string $url): string { return preg_match('~/(?:dp|gp/product)/([A-Z0-9]{10})(?:[/?]|$)~i', $url, $m) ? strtoupper($m[1]) : ''; }
}
