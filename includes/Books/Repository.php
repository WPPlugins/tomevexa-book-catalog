<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Books;
use Tomevexa\BookCatalog\Config;
use Tomevexa\BookCatalog\CPT\BookPostType;
defined('ABSPATH') || exit;

final class Repository
{
    public function __construct(private Config $config) {}
    public function import(array $book, bool $forceUpdate = false): int|\WP_Error
    {
        if (empty($book['title'])) return new \WP_Error('missing_title', __('Il libro non contiene un titolo.', 'tomevexa-book-catalog'));
        $existing = $this->findExisting((string) ($book['isbn_13'] ?: $book['isbn_10']), (string) ($book['amazon_asin'] ?? ''));
        if ($existing && !$forceUpdate && !$this->config->overwriteExisting()) return new \WP_Error('book_exists', __('Il libro è già presente nel catalogo.', 'tomevexa-book-catalog'), ['post_id' => $existing]);
        $postarr = ['post_type' => BookPostType::POST_TYPE, 'post_title' => $book['title'], 'post_content' => $book['description'], 'post_excerpt' => wp_trim_words(wp_strip_all_tags($book['description']), 35)];
        if ($existing) {
            $postarr['ID'] = $existing; // Gli aggiornamenti conservano lo stato editoriale scelto manualmente.
        } else {
            $postarr['post_status'] = 'draft'; // Ogni nuovo libro importato richiede pubblicazione manuale.
        }
        $postId = wp_insert_post(wp_slash($postarr), true);
        if (is_wp_error($postId)) return $postId;
        foreach (['isbn_10','isbn_13','amazon_asin','subtitle','published_date','page_count','language','format','cover_url','amazon_url','ibs_url'] as $field) update_post_meta($postId, '_tomevexa_' . $field, $book[$field] ?? '');
        if (!empty($book['authors'])) wp_set_object_terms($postId, $book['authors'], 'tomevexa_author');
        if (!empty($book['categories'])) wp_set_object_terms($postId, $book['categories'], 'tomevexa_category');
        if (!empty($book['publisher'])) wp_set_object_terms($postId, [$book['publisher']], 'tomevexa_publisher');
        if (!empty($book['source'])) update_post_meta($postId, '_tomevexa_import_source', sanitize_key((string) $book['source']));
        update_post_meta($postId, '_tomevexa_last_import_at', current_time('mysql'));
        $this->maybeImportCover($postId, (string) ($book['cover_url'] ?? ''));
        return $postId;
    }
    public function importWithStatus(array $book): array|\WP_Error
    {
        if (empty($book['title'])) return new \WP_Error('missing_title', __('Il libro non contiene un titolo.', 'tomevexa-book-catalog'));
        $isbn = (string) (($book['isbn_13'] ?? '') ?: ($book['isbn_10'] ?? ''));
        $existing = $this->findExisting($isbn, (string) ($book['amazon_asin'] ?? ''));
        $created = $existing === 0;

        if ($existing) {
            $book = $this->mergeWithExisting($existing, $book);
        }
        $postId = $this->import($book, true);
        if (is_wp_error($postId)) return $postId;
        return ['post_id' => $postId, 'created' => $created];
    }

    private function mergeWithExisting(int $postId, array $book): array
    {
        foreach (['isbn_10','isbn_13','amazon_asin','subtitle','published_date','page_count','language','format','cover_url','amazon_url','ibs_url'] as $field) {
            if (empty($book[$field])) $book[$field] = (string) get_post_meta($postId, '_tomevexa_' . $field, true);
        }
        if (empty($book['title'])) $book['title'] = get_the_title($postId);
        if (empty($book['description'])) $book['description'] = (string) get_post_field('post_content', $postId);
        return $book;
    }

    public function updatePost(int $postId, array $book): int|\WP_Error
    {
        if ($postId <= 0 || get_post_type($postId) !== BookPostType::POST_TYPE) {
            return new \WP_Error('invalid_book', __('Libro non valido.', 'tomevexa-book-catalog'));
        }
        $book['amazon_asin'] = (string) ($book['amazon_asin'] ?? get_post_meta($postId, '_tomevexa_amazon_asin', true));
        $postarr = [
            'ID' => $postId,
            'post_type' => BookPostType::POST_TYPE,
            'post_title' => (string) ($book['title'] ?? get_the_title($postId)),
            'post_content' => (string) ($book['description'] ?? ''),
            'post_excerpt' => wp_trim_words(wp_strip_all_tags((string) ($book['description'] ?? '')), 35),
        ];
        $updated = wp_update_post(wp_slash($postarr), true);
        if (is_wp_error($updated)) return $updated;
        foreach (['isbn_10','isbn_13','amazon_asin','subtitle','published_date','page_count','language','format','cover_url','amazon_url','ibs_url'] as $field) {
            update_post_meta($postId, '_tomevexa_' . $field, $book[$field] ?? '');
        }
        if (!empty($book['authors'])) wp_set_object_terms($postId, $book['authors'], 'tomevexa_author');
        if (!empty($book['categories'])) wp_set_object_terms($postId, $book['categories'], 'tomevexa_category');
        if (!empty($book['publisher'])) wp_set_object_terms($postId, [$book['publisher']], 'tomevexa_publisher');
        update_post_meta($postId, '_tomevexa_last_manual_update', current_time('mysql'));
        return $postId;
    }

    private function maybeImportCover(int $postId, string $url): void
    {
        if ($url === '' || has_post_thumbnail($postId)) return;
        if (!wp_http_validate_url($url)) return;
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $attachmentId = media_sideload_image($url, $postId, get_the_title($postId), 'id');
        if (!is_wp_error($attachmentId)) {
            set_post_thumbnail($postId, (int) $attachmentId);
            update_post_meta($postId, '_tomevexa_cover_attachment_id', (int) $attachmentId);
        } else {
            update_post_meta($postId, '_tomevexa_cover_import_error', sanitize_text_field($attachmentId->get_error_message()));
        }
    }

    private function findExisting(string $isbn, string $amazonAsin): int
    {
        $meta = [];
        if ($isbn !== '') $meta[] = ['key' => strlen($isbn) === 13 ? '_tomevexa_isbn_13' : '_tomevexa_isbn_10', 'value' => $isbn];
        if ($amazonAsin !== '') $meta[] = ['key' => '_tomevexa_amazon_asin', 'value' => $amazonAsin];
        if (!$meta) return 0;
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Exact ISBN/ASIN lookup against plugin-owned metadata is required here.
        $query = new \WP_Query(['post_type' => BookPostType::POST_TYPE, 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => 1, 'meta_query' => array_merge(['relation' => 'OR'], $meta), 'no_found_rows' => true]);
        return (int) ($query->posts[0] ?? 0);
    }
}
