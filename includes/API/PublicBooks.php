<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\API;

use Tomevexa\BookCatalog\Config;
use Tomevexa\BookCatalog\Books\Isbn;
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
            'isbn_fallback' => __('ISBN verificato (Google Books / Open Library)', 'tomevexa-book-catalog'),
        ];
        $filtered = apply_filters('tomevexa_public_book_sources', $sources);
        return is_array($filtered) ? $filtered : $sources;
    }

    public function find(string $query, string $source = ''): array|\WP_Error
    {
        $query = trim($query);
        if ($query === '') return new \WP_Error('empty_query', __('Ricerca vuota.', 'tomevexa-book-catalog'));
        $source = sanitize_key($source !== '' ? $source : $this->config->defaultBookSource());
        $isbnInput = preg_replace('/^isbn:\s*/i', '', $query) ?? $query;
        $isbn = Isbn::clean($isbnInput);
        $isIsbn = $isbn !== '';
        // Do not turn arbitrary titles containing numbers into ISBNs.
        if (!$isIsbn && preg_match('/^[0-9Xx\s-]{10,24}$/D', $isbnInput)) {
            return new \WP_Error('invalid_isbn', __('ISBN non valido.', 'tomevexa-book-catalog'));
        }
        if ($source === 'isbn_fallback') {
            if (!$isIsbn) return new \WP_Error('invalid_isbn', __('Inserisci un ISBN-10 o ISBN-13 valido.', 'tomevexa-book-catalog'));
            return $this->findVerified($isbn);
        }

        if ($source === 'google_books') {
            if (!$this->config->googleBooksEnabled()) return new \WP_Error('google_books_disabled', __('Google Books API è disattivata.', 'tomevexa-book-catalog'));
            $result = $this->googleBooks->find($isIsbn ? 'isbn:' . $isbn : $query);
            if ($isIsbn && is_array($result) && !Isbn::matches($isbn, $result)) return $this->mismatch();
            return is_array($result) ? $this->tavily->enrich($result) : $result;
        }
        if ($source === 'open_library') {
            $result = $this->openLibrary->find($isIsbn ? $isbn : $query, $isIsbn);
            if ($isIsbn && is_array($result) && !Isbn::matches($isbn, $result)) return $this->mismatch();
            return is_array($result) ? $this->tavily->enrich($result) : $result;
        }

        $custom = apply_filters('tomevexa_public_book_source_find', null, $source, $query, $this);
        return is_array($custom) || is_wp_error($custom) ? $custom : new \WP_Error('invalid_book_source', __('Fonte bibliografica non disponibile.', 'tomevexa-book-catalog'));
    }

    /** Try only the selected composite source; explicit providers remain independent. */
    private function findVerified(string $isbn): array|\WP_Error
    {
        $errors = [];
        if ($this->config->googleBooksEnabled()) {
            $result = $this->googleBooks->find('isbn:' . $isbn);
            if (is_array($result) && Isbn::matches($isbn, $result)) return $this->tavily->enrich($result);
            $errors['google_books'] = is_wp_error($result) ? $result->get_error_code() : 'isbn_mismatch';
        }
        $result = $this->openLibrary->find(Isbn::canonical($isbn), true);
        // Some historical editions are indexed by ISBN-10 only.
        $isbn10 = Isbn::equivalent10($isbn);
        if (is_wp_error($result) && $result->get_error_code() === 'openlibrary_empty' && $isbn10 !== '') {
            $result = $this->openLibrary->find($isbn10, true);
        }
        if (is_array($result) && Isbn::matches($isbn, $result)) return $this->tavily->enrich($result);
        $errors['open_library'] = is_wp_error($result) ? $result->get_error_code() : 'isbn_mismatch';
        return new \WP_Error('isbn_fallback_failed', __('Nessuna fonte ha restituito un’edizione con ISBN corrispondente.', 'tomevexa-book-catalog'), ['providers'=>$errors]);
    }

    private function mismatch(): \WP_Error
    {
        return new \WP_Error('isbn_mismatch', __('La fonte ha restituito un ISBN diverso da quello richiesto.', 'tomevexa-book-catalog'));
    }

    public function testConnection(): array|\WP_Error
    {
        if (!$this->config->googleBooksEnabled()) return new \WP_Error('google_books_disabled', __('Google Books API è disattivata.', 'tomevexa-book-catalog'));
        $result = $this->googleBooks->find('isbn:9780141439518', true);
        if (is_wp_error($result)) return $result;
        if (!Isbn::matches('9780141439518', $result)) return $this->mismatch();
        return ['message' => __('Connessione a Google Books API riuscita.', 'tomevexa-book-catalog')];
    }
}
