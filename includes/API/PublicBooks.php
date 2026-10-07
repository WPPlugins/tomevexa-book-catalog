<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\API;

use Tomevexa\BookCatalog\Config;
defined('ABSPATH') || exit;

/** Coordinates public bibliographic providers without an implicit Google priority. */
final class PublicBooks
{
    private GoogleBooks $googleBooks;
    private OpenLibrary $openLibrary;
    private Tavily $tavily;

    public function __construct(private Config $config)
    {
        $this->googleBooks = new GoogleBooks($config);
        $this->openLibrary = new OpenLibrary($config);
        $this->tavily = new Tavily($config);
    }

    /** @return array<string,string> */
    public function available(): array
    {
        $sources = [
            'open_library' => __('Open Library', 'tomevexa-book-catalog'),
            'google_books' => __('Google Books', 'tomevexa-book-catalog'),
        ];
        $filtered = apply_filters('tomevexa_public_book_sources', $sources);
        return is_array($filtered) ? $filtered : $sources;
    }

    public function find(string $query, string $source = ''): array|\WP_Error
    {
        $query = trim($query);
        if ($query === '') return new \WP_Error('empty_query', __('Ricerca vuota.', 'tomevexa-book-catalog'));
        $source = sanitize_key($source !== '' ? $source : $this->config->defaultBookSource());
        $isbn = preg_replace('/[^0-9Xx]/', '', $query) ?? '';
        $isIsbn = in_array(strlen($isbn), [10, 13], true);

        if ($source === 'google_books') {
            if (!$this->config->googleBooksEnabled()) return new \WP_Error('google_books_disabled', __('Google Books API è disattivata.', 'tomevexa-book-catalog'));
            $result = $this->googleBooks->find($isIsbn ? 'isbn:' . $isbn : $query);
            return is_array($result) ? $this->tavily->enrich($result) : $result;
        }
        if ($source === 'open_library') {
            $result = $this->openLibrary->find($isIsbn ? $isbn : $query, $isIsbn);
            return is_array($result) ? $this->tavily->enrich($result) : $result;
        }

        $custom = apply_filters('tomevexa_public_book_source_find', null, $source, $query, $this);
        return is_array($custom) || is_wp_error($custom) ? $custom : new \WP_Error('invalid_book_source', __('Fonte bibliografica non disponibile.', 'tomevexa-book-catalog'));
    }

    public function testConnection(): array|\WP_Error
    {
        if (!$this->config->googleBooksEnabled()) return new \WP_Error('google_books_disabled', __('Google Books API è disattivata.', 'tomevexa-book-catalog'));
        $result = $this->googleBooks->find('isbn:9788804668237');
        if (is_wp_error($result)) return $result;
        return ['message' => __('Connessione a Google Books API riuscita.', 'tomevexa-book-catalog')];
    }
}
