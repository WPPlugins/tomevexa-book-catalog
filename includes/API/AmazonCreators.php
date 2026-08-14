<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\API;
use Tomevexa\BookCatalog\Cache;
use Tomevexa\BookCatalog\Config;
use Tomevexa\BookCatalog\Logger;
defined('ABSPATH') || exit;

final class AmazonCreators
{
    private const API_BASE = 'https://creatorsapi.amazon/catalog/v1/';

    public function __construct(private Config $config, private Cache $cache, private Logger $logger) {}

    public function testConnection(): array|\WP_Error
    {
        $token = $this->accessToken();
        if (is_wp_error($token)) return $token;
        return ['message' => __('Connessione ad Amazon Creators API riuscita.', 'tomevexa-book-catalog')];
    }

    public function findByIsbn(string $isbn): array|\WP_Error
    {
        $isbn = preg_replace('/[^0-9Xx]/', '', $isbn) ?? '';
        if (!in_array(strlen($isbn), [10, 13], true)) return new \WP_Error('invalid_isbn', __('Inserisci un ISBN-10 o ISBN-13 valido.', 'tomevexa-book-catalog'));
        return $this->cache->remember('amazon-isbn:' . $isbn, function () use ($isbn) {
            $items = $this->searchItems($isbn, 10, 'Relevance');
            if (is_wp_error($items)) return $items;
            foreach ($items as $item) {
                $book = $this->normalize($item);
                if ($book['isbn_10'] === $isbn || $book['isbn_13'] === $isbn || $book['amazon_asin'] === $isbn) return $book;
            }
            return !empty($items[0]) ? $this->normalize($items[0]) : new \WP_Error('book_not_found', __('Nessun libro trovato su Amazon per questo ISBN.', 'tomevexa-book-catalog'));
        });
    }

    public function findByTitle(string $title): array|\WP_Error
    {
        $title = trim(sanitize_text_field($title));
        if ($title === '') return new \WP_Error('invalid_title', __('Inserisci un titolo valido.', 'tomevexa-book-catalog'));
        return $this->cache->remember('amazon-title:' . md5(strtolower($title)), function () use ($title) {
            $items = $this->searchItems($title, 10, 'Relevance');
            if (is_wp_error($items)) return $items;
            return !empty($items[0]) ? $this->normalize($items[0]) : new \WP_Error('book_not_found', __('Nessun libro trovato su Amazon per questo titolo.', 'tomevexa-book-catalog'));
        });
    }

    public function findByAsin(string $asin): array|\WP_Error
    {
        $asin = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $asin) ?? '');
        if ($asin === '') return new \WP_Error('invalid_asin', __('ASIN Amazon non disponibile.', 'tomevexa-book-catalog'));
        $data = $this->request('getItems', [
            'itemIds' => [$asin], 'itemIdType' => 'ASIN',
            'resources' => $this->resources(),
        ]);
        if (is_wp_error($data)) return $data;
        $item = $data['itemsResult']['items'][0] ?? null;
        return is_array($item) ? $this->normalize($item) : new \WP_Error('book_not_found', __('Libro non trovato su Amazon.', 'tomevexa-book-catalog'));
    }

    public function findNewReleases(string $query, int $limit = 10, string $language = 'it'): array|\WP_Error
    {
        $items = $this->searchItems(trim($query) ?: 'libri', max(1, min(10, $limit)), 'NewestArrivals', $language);
        if (is_wp_error($items)) return $items;
        return array_map(fn(array $item): array => $this->normalize($item), $items);
    }

    private function searchItems(string $keywords, int $count, string $sortBy, string $language = ''): array|\WP_Error
    {
        $payload = ['keywords' => $keywords, 'searchIndex' => 'Books', 'itemCount' => max(1, min(10, $count)), 'sortBy' => $sortBy, 'resources' => $this->resources()];
        if ($language !== '') $payload['languagesOfPreference'] = [$language === 'it' ? 'it_IT' : $language];
        $data = $this->request('searchItems', $payload);
        if (is_wp_error($data)) return $data;
        return array_values(array_filter((array) ($data['searchResult']['items'] ?? []), 'is_array'));
    }

    private function request(string $operation, array $payload): array|\WP_Error
    {
        if (!$this->config->amazonApiConfigured()) return new \WP_Error('amazon_not_configured', __('Configura le credenziali Amazon Creators API e il Partner Tag nelle impostazioni.', 'tomevexa-book-catalog'));
        $token = $this->accessToken();
        if (is_wp_error($token)) return $token;
        $marketplace = $this->config->amazonMarketplace();
        $payload = array_merge(['marketplace' => $marketplace, 'partnerTag' => $this->config->amazonTrackingId()], $payload);
        $version = $this->config->amazonCredentialVersion();
        $authorization = 'Bearer ' . $token . (str_starts_with($version, '2.') ? ', Version ' . $version : '');
        $response = wp_remote_post(self::API_BASE . $operation, [
            'timeout' => $this->config->timeout(),
            'headers' => ['Authorization' => $authorization, 'Content-Type' => 'application/json', 'Accept' => 'application/json', 'x-marketplace' => $marketplace],
            'body' => wp_json_encode($payload),
        ]);
        if (is_wp_error($response)) return $response;
        $status = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($status < 200 || $status >= 300) {
            $message = sanitize_text_field((string) ($data['errors'][0]['message'] ?? $data['message'] ?? __('Errore Amazon Creators API.', 'tomevexa-book-catalog')));
            $this->logger->error('Amazon Creators API HTTP error', ['status' => $status, 'message' => $message]);
            /* translators: Placeholder values are supplied at runtime. */
            return new \WP_Error('amazon_http', sprintf(__('Amazon Creators API ha risposto con codice %1$d: %2$s', 'tomevexa-book-catalog'), $status, $message));
        }
        return is_array($data) ? $data : new \WP_Error('amazon_invalid_response', __('Risposta Amazon non valida.', 'tomevexa-book-catalog'));
    }

    private function accessToken(): string|\WP_Error
    {
        $cached = get_transient('tomevexa_amazon_creators_token');
        if (is_string($cached) && $cached !== '') return $cached;
        $version = $this->config->amazonCredentialVersion();
        $v3 = str_starts_with($version, '3.');
        $endpoint = $v3 ? 'https://api.amazon.co.uk/auth/o2/token' : 'https://creatorsapi.auth.eu-south-2.amazoncognito.com/oauth2/token';
        $body = $v3 ? wp_json_encode(['grant_type'=>'client_credentials','client_id'=>$this->config->amazonClientId(),'client_secret'=>$this->config->amazonClientSecret(),'scope'=>'creatorsapi::default']) : http_build_query(['grant_type'=>'client_credentials','client_id'=>$this->config->amazonClientId(),'client_secret'=>$this->config->amazonClientSecret(),'scope'=>'creatorsapi/default']);
        $response = wp_remote_post($endpoint, ['timeout'=>$this->config->timeout(),'headers'=>['Content-Type'=>$v3?'application/json':'application/x-www-form-urlencoded','Accept'=>'application/json'],'body'=>$body]);
        if (is_wp_error($response)) return $response;
        $status = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        $token = is_array($data) ? (string) ($data['access_token'] ?? '') : '';
        if ($status !== 200 || $token === '') return new \WP_Error('amazon_auth', sanitize_text_field((string) ($data['error_description'] ?? $data['message'] ?? __('Autenticazione Amazon non riuscita.', 'tomevexa-book-catalog'))));
        set_transient('tomevexa_amazon_creators_token', $token, max(60, absint($data['expires_in'] ?? 3600) - 120));
        return $token;
    }

    private function resources(): array
    {
        return ['images.primary.large','itemInfo.title','itemInfo.byLineInfo','itemInfo.contentInfo','itemInfo.externalIds','itemInfo.features','itemInfo.manufactureInfo','itemInfo.productInfo','browseNodeInfo.browseNodes'];
    }

    private function normalize(array $item): array
    {
        $info = (array) ($item['itemInfo'] ?? []);
        $external = (array) ($info['externalIds'] ?? []);
        $values = [];
        array_walk_recursive($external, static function ($v) use (&$values): void { if (is_scalar($v)) $values[] = (string) $v; });
        $isbn10 = $isbn13 = '';
        foreach ($values as $value) { $clean = preg_replace('/[^0-9Xx]/', '', $value) ?? ''; if (strlen($clean) === 10) $isbn10 = $clean; if (strlen($clean) === 13) $isbn13 = $clean; }
        $authors = [];
        foreach ((array) ($info['byLineInfo']['contributors']['displayValues'] ?? []) as $contributor) {
            $name = is_array($contributor) ? (string) ($contributor['displayValue'] ?? $contributor['name'] ?? '') : (string) $contributor;
            if ($name !== '') $authors[] = sanitize_text_field($name);
        }
        $features = array_map('sanitize_text_field', (array) ($info['features']['displayValues'] ?? []));
        $categories = [];
        foreach ((array) ($item['browseNodeInfo']['browseNodes'] ?? []) as $node) if (is_array($node) && !empty($node['displayName'])) $categories[] = sanitize_text_field((string) $node['displayName']);
        $cover = (string) ($item['images']['primary']['large']['url'] ?? $item['images']['primary']['medium']['url'] ?? '');
        $publisher = (string) ($info['byLineInfo']['manufacturer']['displayValue'] ?? $info['manufactureInfo']['itemPartNumber']['displayValue'] ?? '');
        $date = (string) ($info['contentInfo']['publicationDate']['displayValue'] ?? $info['productInfo']['releaseDate']['displayValue'] ?? '');
        $pages = absint($info['contentInfo']['pagesCount']['displayValue'] ?? 0);
        return [
            'amazon_asin'=>sanitize_text_field((string) ($item['asin'] ?? '')), 'title'=>sanitize_text_field((string) ($info['title']['displayValue'] ?? '')),
            'subtitle'=>'', 'description'=>wp_kses_post(implode("\n\n", $features)), 'authors'=>array_values(array_unique($authors)),
            'publisher'=>sanitize_text_field($publisher), 'published_date'=>sanitize_text_field($date), 'page_count'=>$pages,
            'categories'=>array_values(array_unique($categories)), 'language'=>'',
            'format'=>sanitize_text_field((string) ($info['productInfo']['binding']['displayValue'] ?? $info['contentInfo']['contentType']['displayValue'] ?? '')), 'isbn_10'=>$isbn10, 'isbn_13'=>$isbn13,
            'cover_url'=>esc_url_raw($cover), 'amazon_url'=>esc_url_raw((string) ($item['detailPageURL'] ?? '')),
        ];
    }
}
