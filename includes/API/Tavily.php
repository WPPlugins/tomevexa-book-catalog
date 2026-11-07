<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\API;
use Tomevexa\BookCatalog\Config;
defined('ABSPATH') || exit;

/** Optional conservative web enrichment through Tavily Search. */
final class Tavily
{
    private const ENDPOINT = 'https://api.tavily.com/search';
    public function __construct(private Config $config) {}

    public function configured(): bool
    {
        return $this->config->tavilyEnabled() && $this->config->tavilyApiKey() !== '';
    }

    /** Fill missing, low-risk metadata only. Existing bibliographic values are never overwritten. */
    public function enrich(array $book): array
    {
        if (!$this->configured()) return $book;
        if (absint($book['page_count'] ?? 0) > 0 && !empty($book['source_url'])) return $book;

        $query = $this->buildQuery($book);
        if ($query === '') return $book;
        $results = $this->search($query, 5);
        if (is_wp_error($results)) return $book;

        $matching = $this->matchingResults($results, $book);
        if (!$matching) return $book;

        if (absint($book['page_count'] ?? 0) < 1) {
            foreach ($matching as $result) {
                $pages = $this->extractPageCount((string)($result['content'] ?? ''));
                if ($pages > 0) { $book['page_count'] = $pages; break; }
            }
        }
        if (empty($book['source_url'])) {
            $book['source_url'] = esc_url_raw((string)($matching[0]['url'] ?? ''));
        }
        $book['tavily_enriched'] = true;
        return $book;
    }

    /** @return array<int,array<string,mixed>>|\WP_Error */
    private function search(string $query, int $maxResults): array|\WP_Error
    {
        $response = wp_remote_post(self::ENDPOINT, [
            'timeout' => $this->config->timeout(),
            'redirection' => 2,
            'reject_unsafe_urls' => true,
            'headers' => [
                'Authorization' => 'Bearer ' . $this->config->tavilyApiKey(),
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'User-Agent' => 'Tomevexa Book Catalog/' . (defined('TOMEVEXA_VERSION') ? TOMEVEXA_VERSION : 'unknown'),
            ],
            'body' => wp_json_encode([
                'query' => $query,
                'search_depth' => 'basic',
                'max_results' => max(1,min(10,$maxResults)),
                'topic' => 'general',
                'include_answer' => false,
                'include_raw_content' => false,
                'include_images' => false,
                'safe_search' => true,
            ]),
        ]);
        if (is_wp_error($response)) return $response;
        $status=(int)wp_remote_retrieve_response_code($response);
        // translators: %d: HTTP response status code returned by Tavily.
        if ($status<200 || $status>=300) return new \WP_Error('tavily_http_error', sprintf(__('Tavily ha restituito l’errore HTTP %d.', 'tomevexa-book-catalog'),$status));
        $data=json_decode((string)wp_remote_retrieve_body($response),true);
        return is_array($data) && is_array($data['results'] ?? null) ? array_values($data['results']) : [];
    }

    private function buildQuery(array $book): string
    {
        $isbn=preg_replace('/[^0-9Xx]/','',(string)(($book['isbn_13']??'') ?: ($book['isbn_10']??''))) ?? '';
        if ($isbn !== '') return $isbn . ' libro pagine ISBN';
        $title=trim((string)($book['title']??''));
        $author=trim((string)((array)($book['authors']??[]))[0] ?? '');
        return trim($title . ' ' . $author . ' libro pagine ISBN');
    }

    /** @param array<int,array<string,mixed>> $results @return array<int,array<string,mixed>> */
    private function matchingResults(array $results, array $book): array
    {
        $isbn=preg_replace('/[^0-9Xx]/','',(string)(($book['isbn_13']??'') ?: ($book['isbn_10']??''))) ?? '';
        $title=$this->normalize((string)($book['title']??''));
        $author=$this->normalize((string)(((array)($book['authors']??[]))[0] ?? ''));
        $out=[];
        foreach($results as $result){
            if(!is_array($result)) continue;
            $hay=(string)($result['title']??'').' '.(string)($result['content']??'').' '.(string)($result['url']??'');
            if($isbn!==''){
                $compact=preg_replace('/[^0-9Xx]/','',$hay)??'';
                if(str_contains(strtoupper($compact),strtoupper($isbn))) $out[]=$result;
                continue;
            }
            $norm=$this->normalize($hay);
            if($title!=='' && str_contains($norm,$title) && ($author==='' || str_contains($norm,$author))) $out[]=$result;
        }
        return $out;
    }

    private function extractPageCount(string $content): int
    {
        if (preg_match('/\b([1-9][0-9]{1,4})\s*(?:pagine|pages|pp\.?)(?:\b|\s)/iu',$content,$m)) return absint($m[1]);
        return 0;
    }

    private function normalize(string $value): string
    {
        $value=remove_accents(wp_strip_all_tags($value));
        $value=function_exists('mb_strtolower')?mb_strtolower($value,'UTF-8'):strtolower($value);
        return trim((string)preg_replace('/[^a-z0-9]+/u',' ',$value));
    }
}
