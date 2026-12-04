<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog;
defined('ABSPATH') || exit;

final class Config
{
    public const OPTION_NAME = 'tomevexa_settings';
    private array $settings;

    public function __construct()
    {
        $saved = get_option(self::OPTION_NAME, []);
        $this->settings = wp_parse_args(is_array($saved) ? $saved : [], self::defaults());
    }

    public static function defaults(): array
    {
        return [
            'amazon_client_id' => '',
            'amazon_client_secret' => '',
            'amazon_credential_version' => '3.2',
            'google_books_enabled' => true,
            'google_books_api_key' => '',
            'tavily_enabled' => false,
            'default_book_source' => 'open_library',
            'api_timeout' => 15,
            'cache_enabled' => true,
            'cache_ttl' => DAY_IN_SECONDS,
            'overwrite_existing' => false,
            'books_per_page' => 12,
            'placement_method' => 'shortcode',
            'catalog_page_permalink' => '',
            'catalog_page_id' => 0,
            'search_fields' => ['author','publisher','genre','isbn','language','format'],
            'catalog_ajax' => true,
            'catalog_layout' => 'grid',
            'catalog_columns' => 4,
            'catalog_sort' => 'date_desc',
            'catalog_card_fields' => ['cover','title','author','publisher','format','isbn','buttons'],
            'single_book_fields' => ['cover','title','author','publisher','format','language','isbn','excerpt','buttons'],
            'amazon_enabled' => true,
            'amazon_tracking_id' => '',
            'amazon_marketplace' => 'www.amazon.it',
            'amazon_button_label' => __('Acquista su Amazon', 'tomevexa-book-catalog'),
            'new_releases_enabled' => false,
            'new_releases_query' => 'subject:fiction',
            'new_releases_limit' => 10,
            'new_releases_language' => 'it',
            'debug' => false,
        ];
    }

    public function get(string $key, mixed $default = null): mixed { return $this->settings[$key] ?? $default; }
    public function amazonClientId(): string { return trim((string) $this->get('amazon_client_id', '')); }
    public function amazonClientSecret(): string { return trim((string) $this->get('amazon_client_secret', '')); }
    public function amazonCredentialVersion(): string { return (string) $this->get('amazon_credential_version', '3.2'); }
    public function amazonApiConfigured(): bool { return $this->amazonClientId() !== '' && $this->amazonClientSecret() !== '' && $this->amazonTrackingId() !== ''; }
    public function googleBooksEnabled(): bool { return (bool) $this->get('google_books_enabled', true); }
    public function googleBooksApiKey(): string { return trim((string) $this->get('google_books_api_key', '')); }
    public function tavilyApiKey(): string { return defined('TOMEVEXA_TAVILY_API_KEY') ? trim((string) TOMEVEXA_TAVILY_API_KEY) : ''; }
    public function tavilyEnabled(): bool { if (defined('TOMEVEXA_TAVILY_ENABLED')) return (bool) TOMEVEXA_TAVILY_ENABLED; return (bool) apply_filters('tomevexa_tavily_enabled', $this->get('tavily_enabled', false)); }
    public function tavilyConfigured(): bool { return $this->tavilyEnabled() && $this->tavilyApiKey() !== ''; }
    public function defaultBookSource(): string { $v=sanitize_key((string)$this->get('default_book_source','open_library')); return in_array($v,['open_library','google_books','amazon','isbn_fallback'],true)?$v:'open_library'; }
    public function timeout(): int { return max(5, (int) $this->get('api_timeout', 15)); }
    public function cacheEnabled(): bool { return (bool) $this->get('cache_enabled', true); }
    public function cacheTtl(): int { return max(300, (int) $this->get('cache_ttl', DAY_IN_SECONDS)); }
    public function overwriteExisting(): bool { return (bool) $this->get('overwrite_existing', false); }
    public function booksPerPage(): int { return max(1, min(50, (int) $this->get('books_per_page', 12))); }
    public function placementMethod(): string { return in_array((string) $this->get('placement_method', 'shortcode'), ['shortcode', 'permalink'], true) ? (string) $this->get('placement_method', 'shortcode') : 'shortcode'; }
    public function catalogPagePermalink(): string { return trim((string) $this->get('catalog_page_permalink', '')); }
    public function catalogPageId(): int { return absint($this->get('catalog_page_id', 0)); }
    public function searchFields(): array {
        $allowed = ['publisher','author','isbn','language','genre','format'];
        $value = $this->get('search_fields', $allowed);
        $fields = is_array($value) ? array_map('sanitize_key', $value) : [];
        $fields = array_values(array_unique(array_intersect($allowed, $fields)));
        return $fields ?: ['author'];
    }
    public function catalogAjax(): bool { return (bool) $this->get('catalog_ajax', true); }
    public function catalogLayout(): string { $v=(string)$this->get('catalog_layout','grid'); return in_array($v,['grid','list'],true)?$v:'grid'; }
    public function catalogColumns(): int { return max(2,min(6,(int)$this->get('catalog_columns',4))); }
    public function catalogSort(): string { $v=(string)$this->get('catalog_sort','date_desc'); return in_array($v,['date_desc','date_asc','title_asc','title_desc','modified_desc'],true)?$v:'date_desc'; }
    public function catalogCardFields(): array {
        $allowed=['cover','title','author','publisher','format','language','isbn','excerpt','buttons'];
        $value=$this->get('catalog_card_fields',$allowed);
        $fields=is_array($value)?array_map('sanitize_key',$value):[];
        $fields=array_values(array_unique(array_intersect($allowed,$fields)));
        return $fields ?: ['cover','title','author'];
    }
    public function singleBookFields(): array {
        $allowed=['cover','title','author','publisher','format','language','isbn','excerpt','buttons'];
        $value=$this->get('single_book_fields',$allowed);
        $fields=is_array($value)?array_map('sanitize_key',$value):[];
        $fields=array_values(array_unique(array_intersect($allowed,$fields)));
        return $fields ?: ['cover','title','author','excerpt'];
    }
    public function amazonEnabled(): bool { return (bool) $this->get('amazon_enabled', true); }
    public function amazonTrackingId(): string { return (string) $this->get('amazon_tracking_id', ''); }
    public function amazonMarketplace(): string { return (string) $this->get('amazon_marketplace', 'www.amazon.it'); }
    public function amazonButtonLabel(): string { return (string) $this->get('amazon_button_label', __('Acquista su Amazon', 'tomevexa-book-catalog')); }
    public function newReleasesEnabled(): bool { return (bool) $this->get('new_releases_enabled', false); }
    public function newReleasesQuery(): string { return trim((string) $this->get('new_releases_query', 'subject:fiction')); }
    public function newReleasesLimit(): int { return max(1, min(40, (int) $this->get('new_releases_limit', 10))); }
    public function newReleasesLanguage(): string { return sanitize_key((string) $this->get('new_releases_language', 'it')); }
}

