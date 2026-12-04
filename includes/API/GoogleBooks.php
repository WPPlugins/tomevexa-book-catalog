<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\API;

use Tomevexa\BookCatalog\Config;
defined('ABSPATH') || exit;

final class GoogleBooks
{
    private const ENDPOINT = 'https://www.googleapis.com/books/v1/volumes';

    public function __construct(private Config $config) {}

    public function find(string $query, bool $bypassCache = false): array|\WP_Error
    {
        $query = trim($query);
        if ($query === '') {
            return new \WP_Error('google_books_empty_query', __('Ricerca Google Books vuota.', 'tomevexa-book-catalog'));
        }

        $args = [
            'q' => $query,
            'maxResults' => 1,
            'printType' => 'books',
            'projection' => 'full',
        ];
        $apiKey = $this->config->googleBooksApiKey();
        if ($apiKey !== '') {
            $args['key'] = $apiKey;
        }

        $response = (new GoogleBooksCache($this->config))->request(add_query_arg($args, self::ENDPOINT), [
            'timeout' => $this->config->timeout(),
            'redirection' => 3,
            'reject_unsafe_urls' => true,
            'headers' => [
                'Accept' => 'application/json',
                'User-Agent' => 'Tomevexa Book Catalog/' . (defined('TOMEVEXA_VERSION') ? TOMEVEXA_VERSION : 'unknown') . '; ' . home_url('/'),
            ],
        ], $bypassCache);

        if (is_wp_error($response)) {
            if ($response->get_error_code() === 'google_books_quota_pause') return $response;
            return new \WP_Error(
                'google_books_transport_error',
                sprintf(
                    /* translators: Placeholder values are supplied at runtime. */
                    __('Impossibile collegarsi a Google Books: %s', 'tomevexa-book-catalog'),
                    $response->get_error_message()
                ),
                ['provider' => 'google_books', 'transport_code' => $response->get_error_code()]
            );
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $body = (string) wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($status < 200 || $status >= 300) {
            return $this->httpError($status, is_array($data) ? $data : [], $body);
        }

        if (!is_array($data)) {
            return new \WP_Error(
                'google_books_invalid_json',
                __('Google Books ha restituito una risposta non valida.', 'tomevexa-book-catalog'),
                ['provider' => 'google_books', 'http_status' => $status]
            );
        }

        $info = $data['items'][0]['volumeInfo'] ?? null;
        if (!is_array($info) || empty($info['title'])) {
            return new \WP_Error(
                'google_books_empty',
                __('Nessun risultato su Google Books per questa ricerca.', 'tomevexa-book-catalog'),
                ['provider' => 'google_books', 'http_status' => $status]
            );
        }

        $isbn10 = '';
        $isbn13 = '';
        foreach ((array) ($info['industryIdentifiers'] ?? []) as $identifier) {
            $type = (string) ($identifier['type'] ?? '');
            $value = preg_replace('/[\s-]+/u', '', trim((string) ($identifier['identifier'] ?? ''))) ?? '';
            if ($type === 'ISBN_10') $isbn10 = strtoupper($value);
            if ($type === 'ISBN_13') $isbn13 = $value;
        }
        $image = (string) ($info['imageLinks']['extraLarge'] ?? $info['imageLinks']['large'] ?? $info['imageLinks']['medium'] ?? $info['imageLinks']['thumbnail'] ?? '');

        return [
            'title' => sanitize_text_field((string) $info['title']),
            'subtitle' => sanitize_text_field((string) ($info['subtitle'] ?? '')),
            'description' => wp_kses_post((string) ($info['description'] ?? '')),
            'description_source' => !empty($info['description']) ? 'google_books' : '',
            'authors' => array_values(array_filter(array_map('sanitize_text_field', (array) ($info['authors'] ?? [])))),
            'publisher' => sanitize_text_field((string) ($info['publisher'] ?? '')),
            'published_date' => sanitize_text_field((string) ($info['publishedDate'] ?? '')),
            'page_count' => absint($info['pageCount'] ?? 0),
            'categories' => array_values(array_filter(array_map('sanitize_text_field', (array) ($info['categories'] ?? [])))),
            'language' => sanitize_key((string) ($info['language'] ?? '')),
            'isbn_10' => $isbn10,
            'isbn_13' => $isbn13,
            'cover_url' => esc_url_raw(str_replace('http://', 'https://', $image)),
            'amazon_asin' => '',
            'amazon_url' => '',
            'source_url' => esc_url_raw((string)($info['infoLink'] ?? '')),
            'source' => 'google_books',
        ];
    }

    private function httpError(int $status, array $data, string $rawBody): \WP_Error
    {
        $googleMessage = sanitize_text_field((string) ($data['error']['message'] ?? ''));
        $reason = sanitize_key((string) ($data['error']['errors'][0]['reason'] ?? $data['error']['status'] ?? ''));

        if ($status === 400) {
            $message = __('Google Books ha rifiutato la richiesta perché non valida.', 'tomevexa-book-catalog');
        } elseif ($status === 401) {
            $message = __('La chiave Google Books non è valida o non è stata autorizzata.', 'tomevexa-book-catalog');
        } elseif ($status === 403) {
            $message = __('Accesso a Google Books negato. Controlla che Books API sia abilitata nello stesso progetto della chiave e che le restrizioni della chiave siano compatibili con richieste eseguite dal server WordPress.', 'tomevexa-book-catalog');
        } elseif ($status === 429) {
            $message = __('Quota Google Books esaurita o troppe richieste ravvicinate. Riprova più tardi e controlla le quote in Google Cloud.', 'tomevexa-book-catalog');
        } elseif ($status >= 500) {
            $message = __('Google Books è temporaneamente non disponibile per un errore del servizio.', 'tomevexa-book-catalog');
        } else {
            /* translators: Placeholder values are supplied at runtime. */
            $message = sprintf(__('Google Books ha restituito l’errore HTTP %d.', 'tomevexa-book-catalog'), $status);
        }

        if ($googleMessage !== '') {
            /* translators: Placeholder values are supplied at runtime. */
            $message .= ' ' . sprintf(__('Dettaglio Google: %s', 'tomevexa-book-catalog'), $googleMessage);
        }

        return new \WP_Error('google_books_http_error', $message, [
            'provider' => 'google_books',
            'http_status' => $status,
            'reason' => $reason,
            'response_excerpt' => $googleMessage === '' ? sanitize_text_field(wp_trim_words($rawBody, 25, '…')) : '',
        ]);
    }
}
