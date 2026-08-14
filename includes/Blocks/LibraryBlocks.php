<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Blocks;
use Tomevexa\BookCatalog\Config;
defined('ABSPATH') || exit;

final class LibraryBlocks
{
    public function __construct(private Config $config) {}

    public function register(): void
    {
        add_action('init', [$this, 'registerBlocks'], 30);
    }

    public function registerBlocks(): void
    {
        wp_register_script('tomevexa-book-catalog-blocks', TOMEVEXA_PLUGIN_URL . 'assets/js/blocks.js', ['wp-blocks','wp-element','wp-components','wp-block-editor','wp-i18n'], TOMEVEXA_VERSION, true);
        register_block_type('tomevexa-book-catalog/catalogo', [
            'editor_script' => 'tomevexa-book-catalog-blocks',
            'attributes' => [
                'fields'=>['type'=>'string','default'=>implode(',', $this->config->searchFields())],
                'perPage'=>['type'=>'number','default'=>$this->config->booksPerPage()],
                'layout'=>['type'=>'string','default'=>$this->config->catalogLayout()],
                'columns'=>['type'=>'number','default'=>$this->config->catalogColumns()],
                'ajax'=>['type'=>'boolean','default'=>$this->config->catalogAjax()],
            ],
            'render_callback' => [$this, 'renderCatalog'],
        ]);
        register_block_type('tomevexa-book-catalog/libro', [
            'editor_script' => 'tomevexa-book-catalog-blocks',
            'attributes' => ['bookId'=>['type'=>'number','default'=>0], 'isbn'=>['type'=>'string','default'=>'']],
            'render_callback' => [$this, 'renderBook'],
        ]);
    }

    public function renderCatalog(array $attributes): string
    {
        return do_shortcode(sprintf('[tomevexa-book-catalog_catalogo campi="%s" per_page="%d" layout="%s" colonne="%d" ajax="%s"]',
            esc_attr((string)($attributes['fields'] ?? implode(',', $this->config->searchFields()))),
            max(1, min(50, (int)($attributes['perPage'] ?? $this->config->booksPerPage()))),
            esc_attr((string)($attributes['layout'] ?? $this->config->catalogLayout())),
            max(2, min(6, (int)($attributes['columns'] ?? $this->config->catalogColumns()))),
            !empty($attributes['ajax']) ? 'si' : 'no'
        ));
    }

    public function renderBook(array $attributes): string
    {
        $id = absint($attributes['bookId'] ?? 0);
        $isbn = sanitize_text_field((string)($attributes['isbn'] ?? ''));
        return do_shortcode('[tomevexa-book-catalog_libro id="' . $id . '" isbn="' . esc_attr($isbn) . '"]');
    }
}
