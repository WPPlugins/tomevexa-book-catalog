<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\CPT;
defined('ABSPATH') || exit;

final class BookPostType
{
    public const POST_TYPE = 'tomevexa_book';
    public function register(): void
    {
        register_post_type(self::POST_TYPE, [
            'labels' => [
                'name' => __('Libri', 'tomevexa-book-catalog'), 'singular_name' => __('Libro', 'tomevexa-book-catalog'),
                'add_new_item' => __('Aggiungi libro', 'tomevexa-book-catalog'), 'edit_item' => __('Modifica libro', 'tomevexa-book-catalog'),
                'search_items' => __('Cerca libri', 'tomevexa-book-catalog'), 'not_found' => __('Nessun libro trovato', 'tomevexa-book-catalog'),
            ],
            'public' => true, 'show_in_rest' => true, 'menu_icon' => 'dashicons-book-alt',
            'supports' => ['title', 'editor', 'excerpt', 'thumbnail'], 'has_archive' => true,
            'rewrite' => ['slug' => 'libri', 'with_front' => false], 'menu_position' => 25,
        ]);
    }
}
