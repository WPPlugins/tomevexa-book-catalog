<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Books;
use Tomevexa\BookCatalog\CPT\BookPostType;
defined('ABSPATH') || exit;

/** Site-local, rebuildable derived index. Bibliographic metadata remains authoritative. */
final class IdentifierRegistry
{
    public const KEY = '_tomevexa_identity_fingerprint';
    public const VERSION_KEY = '_tomevexa_identity_index_version';
    public const VERSION = '1';
    private const STATUSES = ['publish','draft','pending','private','future'];
    private array $dirty = [];

    public function register(): void
    {
        add_action('save_post_' . BookPostType::POST_TYPE, [$this, 'queue'], 99, 1);
        foreach (['added_post_meta','updated_post_meta','deleted_post_meta'] as $hook) {
            add_action($hook, [$this, 'metadataChanged'], 10, 3);
        }
        add_action('set_object_terms', [$this, 'termsChanged'], 10, 4);
        add_action('deleted_term_relationships', [$this, 'termsRemoved'], 10, 3);
        add_action('shutdown', [$this, 'flush']);
    }

    public function queue(int $id): void
    {
        if (get_post_type($id) === BookPostType::POST_TYPE) $this->dirty[get_current_blog_id()][$id] = true;
    }
    public function metadataChanged(mixed $metaId, int $id, string $key): void
    {
        if (in_array($key, ['_tomevexa_isbn_10','_tomevexa_isbn_13','_tomevexa_amazon_asin','_tomevexa_volume_number'], true)) $this->queue($id);
    }
    public function termsChanged(int $id, mixed $terms, array $ttIds, string $taxonomy): void
    {
        if ($taxonomy === 'tomevexa_author') $this->queue($id);
    }
    public function termsRemoved(int $id, array $ttIds, string $taxonomy): void
    {
        if ($taxonomy === 'tomevexa_author') $this->queue($id);
    }
    public function flush(): void
    {
        $dirty = $this->dirty;
        $this->dirty = [];
        foreach ($dirty as $site => $ids) {
            $switched = is_multisite() && get_current_blog_id() !== (int) $site;
            if ($switched) switch_to_blog((int) $site);
            try {
                foreach (array_keys($ids) as $id) $this->sync((int) $id);
            } finally {
                if ($switched) restore_current_blog();
            }
        }
    }

    public function snapshot(int $id): array
    {
        $authors = wp_get_post_terms($id, 'tomevexa_author', ['fields'=>'names']);
        $book = ['title'=>(string) get_post_field('post_title',$id), 'authors'=>is_wp_error($authors) ? [] : $authors,
            'description'=>(string) get_post_field('post_content',$id), 'subtitle'=>(string) get_post_meta($id,'_tomevexa_subtitle',true),
            'volume_number'=>(int) get_post_meta($id,'_tomevexa_volume_number',true)];
        foreach (['isbn_10','isbn_13','amazon_asin'] as $field) $book[$field] = (string) get_post_meta($id, '_tomevexa_' . $field, true);
        return $book;
    }

    /** @return string[] */
    public function strongKeys(array $book): array
    {
        $keys = [];
        foreach (Isbn::editions($book) as $isbn) $keys[] = 'isbn:' . $isbn;
        $asin = strtoupper(trim((string) ($book['amazon_asin'] ?? '')));
        if (preg_match('/^[A-Z0-9]{10}$/D', $asin)) $keys[] = 'asin:' . $asin;
        return $keys;
    }

    /** @return string[] */
    public function fingerprints(array $book): array
    {
        $keys = $this->strongKeys($book);
        $identity = new BookIdentity();
        $title = $identity->titleIdentity($book);
        $base = $identity->normalizeText($title['base_title']);
        $authors = array_values(array_filter(array_map(fn($v) => $identity->normalizeText((string) $v), (array) ($book['authors'] ?? []))));
        sort($authors, SORT_STRING);
        if ($base !== '' && $authors) $keys[] = 'work:' . hash('sha256', $base . '|' . $title['volume'] . '|' . implode('|', $authors));
        sort($keys, SORT_STRING);
        return array_values(array_unique($keys));
    }

    public function sync(int $id): void
    {
        if (get_post_type($id) !== BookPostType::POST_TYPE) return;
        if (!in_array(get_post_status($id), self::STATUSES, true)) {
            delete_post_meta($id, self::KEY);
            delete_post_meta($id, self::VERSION_KEY);
            return;
        }
        $new = $this->fingerprints($this->snapshot($id));
        $old = array_map('strval', get_post_meta($id, self::KEY, false));
        sort($old, SORT_STRING);
        if ($new !== $old) {
            delete_post_meta($id, self::KEY);
            foreach ($new as $key) add_post_meta($id, self::KEY, $key);
        }
        $stored = array_map('strval', get_post_meta($id, self::KEY, false));
        sort($stored, SORT_STRING);
        if ($stored === $new) update_post_meta($id, self::VERSION_KEY, self::VERSION);
        else delete_post_meta($id, self::VERSION_KEY);
    }

    /** Return every owner; do not silently select one when records conflict.
     * Raw legacy fields are queried as well, so migration is not required before importing.
     * @return int[]
     */
    public function owners(array $book): array
    {
        $keys = $this->strongKeys($book);
        if (!$keys) return [];
        $meta = ['relation'=>'OR', ['key'=>self::KEY, 'value'=>$keys, 'compare'=>'IN']];
        foreach ($keys as $key) {
            if (str_starts_with($key, 'isbn:')) {
                $isbn = substr($key, 5);
                $values = array_values(array_filter([$isbn, Isbn::equivalent10($isbn)]));
                foreach (['_tomevexa_isbn_10','_tomevexa_isbn_13'] as $field) {
                    $meta[] = ['key'=>$field, 'value'=>$values, 'compare'=>'IN'];
                    // Legacy imports may have saved formatted ISBNs before the index was built.
                    foreach ($values as $value) {
                        $pattern = '^[[:space:]-]*' . implode('[[:space:]-]*', str_split($value)) . '[[:space:]-]*$';
                        $meta[] = ['key'=>$field, 'value'=>$pattern, 'compare'=>'REGEXP'];
                    }
                }
            } else {
                $meta[] = ['key'=>'_tomevexa_amazon_asin', 'value'=>substr($key, 5)];
            }
        }
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Exact identifier lookup against the derived index and legacy fields.
        $query = new \WP_Query(['post_type'=>BookPostType::POST_TYPE, 'post_status'=>self::STATUSES, 'fields'=>'ids', 'posts_per_page'=>-1, 'meta_query'=>$meta, 'no_found_rows'=>true, 'cache_results'=>false]);
        $owners = [];
        foreach ($query->posts as $id) {
            $id = (int) $id;
            // Revalidate to ignore stale index entries after a manual metadata edit.
            if (array_intersect($keys, $this->strongKeys($this->snapshot($id)))) $owners[] = $id;
        }
        return array_values(array_unique($owners));
    }
}
