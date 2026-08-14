<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\CPT;
defined('ABSPATH') || exit;

final class Taxonomies
{
    public function register(): void
    {
        register_taxonomy('tomevexa_author', BookPostType::POST_TYPE, [
            'labels' => ['name' => __('Autori', 'tomevexa-book-catalog'), 'singular_name' => __('Autore', 'tomevexa-book-catalog')],
            'public' => true, 'hierarchical' => false, 'show_in_rest' => true, 'rewrite' => ['slug' => 'autore'],
        ]);
        register_taxonomy('tomevexa_category', BookPostType::POST_TYPE, [
            'labels' => ['name' => __('Generi', 'tomevexa-book-catalog'), 'singular_name' => __('Genere', 'tomevexa-book-catalog')],
            'public' => true, 'hierarchical' => true, 'show_in_rest' => true, 'rewrite' => ['slug' => 'genere'],
        ]);
        register_taxonomy('tomevexa_series', BookPostType::POST_TYPE, [
            'labels' => ['name' => __('Serie', 'tomevexa-book-catalog'), 'singular_name' => __('Serie', 'tomevexa-book-catalog')],
            'public' => true, 'hierarchical' => false, 'show_in_rest' => true, 'rewrite' => ['slug' => 'serie'],
        ]);
        register_taxonomy('tomevexa_publisher', BookPostType::POST_TYPE, [
            'labels' => ['name' => __('Editori', 'tomevexa-book-catalog'), 'singular_name' => __('Editore', 'tomevexa-book-catalog')],
            'public' => true, 'hierarchical' => false, 'show_in_rest' => true, 'rewrite' => ['slug' => 'editore'],
        ]);
    }
}
