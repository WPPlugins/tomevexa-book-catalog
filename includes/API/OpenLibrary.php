<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\API;

use Tomevexa\BookCatalog\Config;
defined('ABSPATH') || exit;

final class OpenLibrary
{
    public function __construct(private Config $config) {}

    public function find(string $query, bool $isIsbn): array|\WP_Error
    {
        $args = $isIsbn ? ['bibkeys' => 'ISBN:' . $query, 'format' => 'json', 'jscmd' => 'data'] : ['q' => $query, 'limit' => 1];
        $base = $isIsbn ? 'https://openlibrary.org/api/books' : 'https://openlibrary.org/search.json';
        $response = wp_remote_get(add_query_arg($args, $base), [
            'timeout' => $this->config->timeout(),
            'headers' => ['Accept' => 'application/json'],
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return new \WP_Error('openlibrary_error', __('Open Library non disponibile.', 'tomevexa-book-catalog'));
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        $item = $isIsbn ? ($data['ISBN:' . $query] ?? null) : ($data['docs'][0] ?? null);
        if (!is_array($item)) return new \WP_Error('openlibrary_empty', __('Nessun risultato su Open Library.', 'tomevexa-book-catalog'));

        $title = (string) ($item['title'] ?? '');
        if ($title === '') return new \WP_Error('openlibrary_empty', __('Risultato privo di titolo.', 'tomevexa-book-catalog'));

        $authors = [];
        foreach ((array) ($item['authors'] ?? $item['author_name'] ?? []) as $author) {
            $authors[] = sanitize_text_field(is_array($author) ? (string) ($author['name'] ?? '') : (string) $author);
        }
        $isbn10 = strtoupper((string) preg_replace('/[^0-9Xx]/', '', (string) ($item['identifiers']['isbn_10'][0] ?? $item['isbn'][0] ?? '')));
        $isbn13 = (string) preg_replace('/[^0-9]/', '', (string) ($item['identifiers']['isbn_13'][0] ?? ''));
        $cover = (string) ($item['cover']['large'] ?? '');
        if ($cover === '' && !empty($item['cover_i'])) $cover = 'https://covers.openlibrary.org/b/id/' . absint($item['cover_i']) . '-L.jpg';

        $publisher = '';
        if (!empty($item['publishers'][0])) {
            $publisher = is_array($item['publishers'][0]) ? (string) ($item['publishers'][0]['name'] ?? '') : (string) $item['publishers'][0];
        } elseif (!empty($item['publisher'][0])) {
            $publisher = is_array($item['publisher'][0]) ? (string) ($item['publisher'][0]['name'] ?? '') : (string) $item['publisher'][0];
        }

        return [
            'title' => sanitize_text_field($title), 'subtitle' => '', 'description' => '',
            'authors' => array_values(array_filter($authors)),
            'publisher' => sanitize_text_field($publisher),
            'published_date' => sanitize_text_field((string) ($item['publish_date'] ?? $item['first_publish_year'] ?? '')),
            'page_count' => absint($item['number_of_pages_median'] ?? $item['number_of_pages'] ?? 0), 'categories' => [], 'language' => '',
            'isbn_10' => $isbn10, 'isbn_13' => $isbn13, 'cover_url' => esc_url_raw($cover),
            'amazon_asin' => '', 'amazon_url' => '', 'source_url' => esc_url_raw((string)($item['url'] ?? '')), 'source' => 'open_library',
        ];
    }
}
