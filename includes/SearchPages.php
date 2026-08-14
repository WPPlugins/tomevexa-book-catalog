<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog;
defined('ABSPATH') || exit;

final class SearchPages
{
    public const OPTION_NAME = 'tomevexa_search_page_ids';

    /** @return array<string,array{title:string,slug:string,description:string}> */
    public static function definitions(): array
    {
        return [
            'publisher' => ['title' => __('Ricerca per editore', 'tomevexa-book-catalog'), 'slug' => 'ricerca-per-editore', 'description' => __('Trova i libri pubblicati da uno specifico editore.', 'tomevexa-book-catalog')],
            'author'    => ['title' => __('Ricerca per autore', 'tomevexa-book-catalog'), 'slug' => 'ricerca-per-autore', 'description' => __('Trova i libri scritti da uno specifico autore.', 'tomevexa-book-catalog')],
            'isbn'      => ['title' => __('Ricerca per ISBN', 'tomevexa-book-catalog'), 'slug' => 'ricerca-per-isbn', 'description' => __('Trova un libro tramite ISBN-10 o ISBN-13.', 'tomevexa-book-catalog')],
            'language'  => ['title' => __('Ricerca per lingua', 'tomevexa-book-catalog'), 'slug' => 'ricerca-per-lingua', 'description' => __('Trova i libri disponibili in una specifica lingua.', 'tomevexa-book-catalog')],
            'genre'     => ['title' => __('Ricerca per genere', 'tomevexa-book-catalog'), 'slug' => 'ricerca-per-genere', 'description' => __('Trova i libri appartenenti a uno specifico genere.', 'tomevexa-book-catalog')],
            'format'    => ['title' => __('Ricerca per formato', 'tomevexa-book-catalog'), 'slug' => 'ricerca-per-formato', 'description' => __('Trova i libri disponibili in uno specifico formato.', 'tomevexa-book-catalog')],
        ];
    }

    public static function create(): void
    {
        $stored = get_option(self::OPTION_NAME, []);
        $ids = is_array($stored) ? $stored : [];

        $parentId = self::findOrCreatePage(
            __('Ricerca libri', 'tomevexa-book-catalog'),
            'ricerca-libri',
            self::indexContent(),
            0,
            isset($ids['index']) ? absint($ids['index']) : 0
        );
        if ($parentId > 0) $ids['index'] = $parentId;

        foreach (self::definitions() as $field => $definition) {
            $content = '<p>' . esc_html($definition['description']) . '</p>' . "\n\n" . '[tomevexa-book-catalog_ricerca campo="' . esc_attr($field) . '"]';
            $pageId = self::findOrCreatePage(
                $definition['title'],
                $definition['slug'],
                $content,
                $parentId,
                isset($ids[$field]) ? absint($ids[$field]) : 0
            );
            if ($pageId > 0) $ids[$field] = $pageId;
        }

        update_option(self::OPTION_NAME, $ids, false);
    }

    private static function findOrCreatePage(string $title, string $slug, string $content, int $parentId, int $knownId): int
    {
        if ($knownId > 0 && get_post_type($knownId) === 'page') return $knownId;

        $existing = get_page_by_path($parentId > 0 ? 'ricerca-libri/' . $slug : $slug, OBJECT, 'page');
        if (!$existing) $existing = get_page_by_path($slug, OBJECT, 'page');
        if ($existing instanceof \WP_Post) return (int) $existing->ID;

        $result = wp_insert_post(wp_slash([
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => $title,
            'post_name' => $slug,
            'post_content' => $content,
            'post_parent' => $parentId,
            'comment_status' => 'closed',
        ]), true);

        return is_wp_error($result) ? 0 : (int) $result;
    }

    private static function indexContent(): string
    {
        $items = [];
        foreach (self::definitions() as $definition) {
            $items[] = sprintf('<li><a href="%s">%s</a></li>', esc_url($definition['slug'] . '/'), esc_html($definition['title']));
        }
        return '<p>' . esc_html__('Scegli il criterio con cui cercare nel catalogo.', 'tomevexa-book-catalog') . '</p><ul>' . implode('', $items) . '</ul>';
    }
}
