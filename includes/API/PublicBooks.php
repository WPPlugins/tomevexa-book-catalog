<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\API;

use Tomevexa\BookCatalog\Config;
defined('ABSPATH') || exit;

/** Coordinates public book providers, preferring Google Books. */
final class PublicBooks
{
    private GoogleBooks $googleBooks;
    private OpenLibrary $openLibrary;

    public function __construct(private Config $config)
    {
        $this->googleBooks = new GoogleBooks($config);
        $this->openLibrary = new OpenLibrary($config);
    }

    public function find(string $query): array|\WP_Error
    {
        $query = trim($query);
        if ($query === '') return new \WP_Error('empty_query', __('Ricerca vuota.', 'tomevexa-book-catalog'));

        $isbn = preg_replace('/[^0-9Xx]/', '', $query) ?? '';
        $isIsbn = in_array(strlen($isbn), [10, 13], true);
        $google = null;
        if ($this->config->googleBooksEnabled()) {
            $google = $this->googleBooks->find($isIsbn ? 'isbn:' . $isbn : $query);
            if (!is_wp_error($google)) return $google;
        }

        $open = $this->openLibrary->find($isIsbn ? $isbn : $query, $isIsbn);
        if (!is_wp_error($open)) return $open;

        if (is_wp_error($google) && $google->get_error_code() !== 'google_books_empty') {
            return new \WP_Error(
                'public_books_unavailable',
                /* translators: Placeholder values are supplied at runtime. */
                sprintf(__('Google Books: %1$s Open Library: %2$s', 'tomevexa-book-catalog'), $google->get_error_message(), $open->get_error_message()),
                ['google_books' => $google->get_error_data(), 'open_library' => $open->get_error_data()]
            );
        }

        return new \WP_Error('book_not_found', __('Libro non trovato nelle fonti pubbliche.', 'tomevexa-book-catalog'));
    }

    public function testConnection(): array|\WP_Error
    {
        if (!$this->config->googleBooksEnabled()) {
            return new \WP_Error('google_books_disabled', __('Google Books API è disattivata.', 'tomevexa-book-catalog'));
        }
        $result = $this->googleBooks->find('isbn:9788804668237');
        if (is_wp_error($result)) return $result;
        return ['message' => __('Connessione a Google Books API riuscita.', 'tomevexa-book-catalog')];
    }
}
