<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\API;

use Tomevexa\BookCatalog\Config;
use Tomevexa\BookCatalog\Books\Isbn;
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
            'headers' => ['Accept' => 'application/json', 'User-Agent' => 'Tomevexa Book Catalog/' . TOMEVEXA_VERSION . '; ' . home_url('/')],
            'reject_unsafe_urls' => true,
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
        $isbn10 = $isbn13 = '';
        $ids = $isIsbn ? array_merge((array)($item['identifiers']['isbn_10']??[]), (array)($item['identifiers']['isbn_13']??[])) : (array)($item['isbn']??[]);
        $editions = [];
        foreach ($ids as $raw) {
            $clean = Isbn::clean((string)$raw);
            if ($clean !== '') $editions[Isbn::canonical($clean)] = true;
        }
        // A work-level search can list multiple editions. Do not select one arbitrarily.
        if (count($editions) === 1) {
            $isbn13 = (string)array_key_first($editions);
            $isbn10 = Isbn::equivalent10($isbn13);
        }
        if ($isIsbn && ($isbn13 === '' || $isbn13 !== Isbn::canonical($query))) {
            return new \WP_Error('openlibrary_isbn_mismatch', __('Open Library non ha restituito un ISBN concordante.', 'tomevexa-book-catalog'));
        }
        $description = $this->descriptionText($item['description'] ?? '');
        $descriptionSource = $description !== '' ? 'open_library' : '';
        if ($isIsbn && $description === '') {
            $extra = $this->editionDescription($isbn13);
            $description = $extra['description'];
            $descriptionSource = $extra['source'];
        }
        $cover = (string) ($item['cover']['large'] ?? '');
        if ($cover === '' && !empty($item['cover_i'])) $cover = 'https://covers.openlibrary.org/b/id/' . absint($item['cover_i']) . '-L.jpg';

        $publisher = '';
        if (!empty($item['publishers'][0])) {
            $publisher = is_array($item['publishers'][0]) ? (string) ($item['publishers'][0]['name'] ?? '') : (string) $item['publishers'][0];
        } elseif (!empty($item['publisher'][0])) {
            $publisher = is_array($item['publisher'][0]) ? (string) ($item['publisher'][0]['name'] ?? '') : (string) $item['publisher'][0];
        }

        return [
            'title' => sanitize_text_field($title), 'subtitle' => sanitize_text_field((string)($item['subtitle']??'')), 'description' => $description, 'description_source' => $descriptionSource,
            'authors' => array_values(array_filter($authors)),
            'publisher' => sanitize_text_field($publisher),
            'published_date' => sanitize_text_field((string) ($item['publish_date'] ?? $item['first_publish_year'] ?? '')),
            'page_count' => absint($item['number_of_pages_median'] ?? $item['number_of_pages'] ?? 0), 'categories' => [], 'language' => '',
            'isbn_10' => $isbn10, 'isbn_13' => $isbn13, 'cover_url' => esc_url_raw($cover),
            'amazon_asin' => '', 'amazon_url' => '', 'source_url' => esc_url_raw((string)($item['url'] ?? '')), 'source' => 'open_library',
        ];
    }

    private function descriptionText(mixed $value): string
    {
        if (is_array($value)) $value = $value['value'] ?? '';
        $text = is_string($value) ? trim(wp_kses_post($value)) : '';
        return trim(wp_strip_all_tags($text)) !== '' ? $text : '';
    }

    /** Read an exact edition, then its linked work; no title-based description guessing. */
    private function editionDescription(string $isbn): array
    {
        $empty = ['description'=>'', 'source'=>''];
        if (Isbn::canonical($isbn) === '') return $empty;
        $cacheKey = 'tomevexa_ol_description_v1_' . hash('sha256',$isbn);
        $cached = $this->config->cacheEnabled() ? get_transient($cacheKey) : false;
        if (is_array($cached) && isset($cached['description'],$cached['source'])) return $cached;
        $args = ['timeout'=>$this->config->timeout(), 'redirection'=>3, 'reject_unsafe_urls'=>true, 'headers'=>['Accept'=>'application/json','User-Agent'=>'Tomevexa Book Catalog/' . TOMEVEXA_VERSION . '; ' . home_url('/')]];
        $response = wp_safe_remote_get('https://openlibrary.org/isbn/' . rawurlencode($isbn) . '.json', $args);
        if (is_wp_error($response) || (int)wp_remote_retrieve_response_code($response) !== 200) return $empty;
        $edition = json_decode((string)wp_remote_retrieve_body($response), true);
        if (!is_array($edition)) return $empty;
        $ids = array_merge((array)($edition['isbn_10']??[]),(array)($edition['isbn_13']??[]));
        $canonical = array_values(array_unique(array_filter(array_map(static fn($v)=>Isbn::canonical((string)$v),$ids))));
        if ($canonical !== [$isbn]) return $empty;
        $description = $this->descriptionText($edition['description']??'');
        if ($description !== '') {
            $result = ['description'=>$description,'source'=>'open_library_edition'];
            if ($this->config->cacheEnabled()) set_transient($cacheKey,$result,min($this->config->cacheTtl(),6*HOUR_IN_SECONDS));
            return $result;
        }
        $work = (string)($edition['works'][0]['key']??'');
        if (!preg_match('~^/works/OL[0-9]+W$~D',$work)) return $empty;
        $response = wp_safe_remote_get('https://openlibrary.org' . $work . '.json',$args);
        if (is_wp_error($response) || (int)wp_remote_retrieve_response_code($response) !== 200) return $empty;
        $data = json_decode((string)wp_remote_retrieve_body($response),true);
        if (!is_array($data)) return $empty;
        $description = $this->descriptionText($data['description']??'');
        $result = $description !== '' ? ['description'=>$description,'source'=>'open_library_work'] : $empty;
        if ($this->config->cacheEnabled()) set_transient($cacheKey,$result,min($this->config->cacheTtl(),$description!==''?6*HOUR_IN_SECONDS:HOUR_IN_SECONDS));
        return $result;
    }
}
