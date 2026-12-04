<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\SEO;
use Tomevexa\BookCatalog\Books\Isbn;
use Tomevexa\BookCatalog\CPT\BookPostType;
defined('ABSPATH') || exit;

/** Book SEO on public single-book pages; use the existing Yoast graph when available. */
final class BookSeo
{
    public function register(): void
    {
        add_filter('wpseo_title', [$this,'yoastTitle'], 30, 2);
        add_filter('wpseo_metadesc', [$this,'yoastDescription'], 30, 2);
        add_filter('wpseo_schema_graph', [$this,'yoastGraph'], 30, 2);
        add_action('wp_head', [$this,'nativeHead'], 20);
        add_filter('document_title_parts', [$this,'nativeTitle']);
        add_filter('the_content', [$this,'fallbackContent'], 7);
    }
    private function publicBook(int $id): bool
    {
        return $id > 0 && get_post_type($id) === BookPostType::POST_TYPE && get_post_status($id) === 'publish' && (string)get_post_field('post_password',$id) === '' && !post_password_required($id);
    }
    private function resolve(mixed $presentation = null): int
    {
        $id = 0;
        if (is_object($presentation) && isset($presentation->model) && ($presentation->model->object_type ?? '') === 'post') $id = (int) ($presentation->model->object_id ?? 0);
        if (!$id && is_singular(BookPostType::POST_TYPE)) $id = (int) get_queried_object_id();
        return $this->publicBook($id) ? $id : 0;
    }
    private function plain(string $text): string
    {
        $text = html_entity_decode(wp_strip_all_tags(strip_shortcodes($text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = wp_strip_all_tags($text);
        return trim((string) preg_replace('/\s+/u',' ',$text));
    }
    public function description(int $id): string
    {
        foreach ([(string)get_post_field('post_excerpt',$id),(string)get_post_field('post_content',$id),(string)get_post_meta($id,'_tomevexa_description',true)] as $raw) {
            $text = $this->plain($raw);
            if ($text !== '') return $text;
        }
        return '';
    }
    private function shorten(string $text, int $length): string
    {
        // Bound the UTF-8 match without requiring the mbstring extension.
        if (!preg_match('/^.{0,' . $length . '}/us', $text, $match) || $match[0] === $text) return $text;
        $cut = (string)preg_replace('/.$/us', '', $match[0]);
        return rtrim((string)(preg_replace('/\s+\S*$/u','',$cut) ?: $cut), ' ,;:-') . '…';
    }
    private function names(int $id, string $taxonomy): array
    {
        $terms = wp_get_post_terms($id, $taxonomy, ['fields'=>'names']);
        return is_wp_error($terms) ? [] : array_values(array_filter(array_map(fn($v) => $this->plain((string)$v), $terms)));
    }
    private function title(int $id): string
    {
        $title = $this->plain(get_the_title($id));
        $authors = $this->names($id,'tomevexa_author');
        return $title . ($authors ? ' – ' . implode(', ', $authors) : '');
    }
    public function yoastTitle(mixed $value, mixed $presentation = null): mixed
    {
        $id = $this->resolve($presentation);
        return $id && $this->names($id,'tomevexa_author') && !get_post_meta($id,'_yoast_wpseo_title',true) ? $this->title($id) . ' | ' . $this->plain(get_bloginfo('name')) : $value;
    }
    public function yoastDescription(mixed $value, mixed $presentation = null): mixed
    {
        $id = $this->resolve($presentation);
        return $id && trim((string) $value) === '' && !get_post_meta($id,'_yoast_wpseo_metadesc',true) ? $this->shorten($this->description($id),155) : $value;
    }
    public function book(int $id): array
    {
        if (!$this->publicBook($id)) return [];
        $url = get_permalink($id);
        if (!$url) return [];
        $book = ['@type'=>'Book','@id'=>$url.'#book','url'=>$url,'name'=>$this->plain(get_the_title($id))];
        $description = $this->description($id);
        if ($description !== '') $book['description'] = $this->shorten($description, 1000);
        foreach (['tomevexa_author'=>['author','Person'],'tomevexa_publisher'=>['publisher','Organization']] as $tax=>[$key,$type]) {
            $names = $this->names($id, $tax);
            if ($names) $book[$key] = array_map(static fn($name) => ['@type'=>$type,'name'=>$name], $names);
        }
        $editions = Isbn::editions(['isbn_13'=>get_post_meta($id,'_tomevexa_isbn_13',true),'isbn_10'=>get_post_meta($id,'_tomevexa_isbn_10',true)]);
        if (count($editions) === 1) $book['isbn'] = $editions[0];
        $pages = (string) get_post_meta($id,'_tomevexa_page_count',true);
        if (ctype_digit($pages) && (int)$pages > 0) $book['numberOfPages'] = (int)$pages;
        $date = (string) get_post_meta($id,'_tomevexa_published_date',true);
        if (preg_match('/^([1-9][0-9]{3})$/D',$date) || (preg_match('/^([1-9][0-9]{3})-(0[1-9]|1[0-2])-([0-9]{2})$/D',$date,$m) && checkdate((int)$m[2],(int)$m[3],(int)$m[1]))) $book['datePublished'] = $date;
        $language = strtolower(trim((string)get_post_meta($id,'_tomevexa_language',true)));
        $language = ['italiano'=>'it','italian'=>'it','inglese'=>'en','english'=>'en','francese'=>'fr','french'=>'fr','tedesco'=>'de','german'=>'de','spagnolo'=>'es','spanish'=>'es','portoghese'=>'pt','portuguese'=>'pt'][$language] ?? $language;
        if (preg_match('/^[a-z]{2,3}(?:-[a-z]{2})?$/D',$language)) $book['inLanguage'] = $language;
        $format = strtolower(trim((string)get_post_meta($id,'_tomevexa_format',true)));
        $formats = ['ebook'=>'EBook','e-book'=>'EBook','kindle'=>'EBook','epub'=>'EBook','hardcover'=>'Hardcover','copertina rigida'=>'Hardcover','paperback'=>'Paperback','copertina flessibile'=>'Paperback','audiobook'=>'AudiobookFormat','audiolibro'=>'AudiobookFormat'];
        if (isset($formats[$format])) $book['bookFormat'] = 'https://schema.org/' . $formats[$format];
        $image = get_the_post_thumbnail_url($id, 'large');
        if ($image) $book['image'] = $image;
        return $book;
    }
    public function yoastGraph(array $graph, mixed $context = null): array
    {
        $id = $this->resolve(is_object($context) ? ($context->presentation ?? null) : null);
        if (!$id && is_object($context) && isset($context->indexable) && ($context->indexable->object_type ?? '') === 'post') {
            $candidate = (int) ($context->indexable->object_id ?? 0);
            if ($this->publicBook($candidate)) $id = $candidate;
        }
        if (!$id) return $graph;
        foreach ($graph as $node) if (in_array('Book',(array)($node['@type']??[]),true)) return $graph;
        $book = $this->book($id);
        if (!$book) return $graph;
        foreach ($graph as &$node) {
            if (in_array('WebPage',(array)($node['@type']??[]),true) && empty($node['mainEntity'])) { $node['mainEntity']=['@id'=>$book['@id']]; break; }
        }
        unset($node);
        $graph[] = $book;
        return $graph;
    }
    private function nativeEnabled(): bool
    {
        // Never add a second description/graph when a recognized SEO manager owns it.
        $enabled = !defined('WPSEO_VERSION') && !defined('RANK_MATH_VERSION') && !defined('AIOSEO_VERSION') && !defined('SEOPRESS_VERSION') && !defined('THE_SEO_FRAMEWORK_VERSION') && !defined('SLIM_SEO_VER') && !defined('SQUIRRLY_VERSION');
        return (bool) apply_filters('tomevexa_native_seo_enabled', $enabled);
    }
    public function nativeTitle(array $parts): array
    {
        $id = $this->resolve();
        if ($id && $this->nativeEnabled()) $parts['title'] = $this->title($id);
        return $parts;
    }
    public function nativeHead(): void
    {
        $id = $this->resolve();
        if (!$id || !$this->nativeEnabled()) return;
        $description = $this->shorten($this->description($id),155);
        if ($description !== '') printf("<meta name=\"description\" content=\"%s\" />\n",esc_attr($description));
        $book = $this->book($id);
        if (!$book) return;
        $json = wp_json_encode(['@context'=>'https://schema.org']+$book, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON is encoded with all HTML-sensitive characters escaped, not HTML text.
        if ($json !== false) echo '<script type="application/ld+json">' . $json . "</script>\n";
    }
    public function fallbackContent(string $content): string
    {
        if (is_admin() || !is_singular(BookPostType::POST_TYPE) || !in_the_loop() || !is_main_query()) return $content;
        $id = (int)get_the_ID();
        if (!$this->publicBook($id) || trim((string)get_post_field('post_content',$id)) !== '' || trim($content) !== '') return $content;
        // Legacy description add-on already renders this metadata later in the content pipeline.
        if (function_exists('tomevexa_fetch_book_description')) return $content;
        $raw = (string)get_post_field('post_excerpt',$id);
        if ($this->plain($raw) === '') $raw = (string)get_post_meta($id,'_tomevexa_description',true);
        if ($this->plain($raw) === '') return $content;
        return $content . '<section class="tomevexa-book-description"><h2>' . esc_html__('Descrizione','tomevexa-book-catalog') . '</h2>' . wp_kses_post(wpautop($raw)) . '</section>';
    }
}
