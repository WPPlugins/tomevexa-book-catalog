<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\CPT;
use Tomevexa\BookCatalog\Books\Isbn;
defined('ABSPATH') || exit;

final class MetaBoxes
{
    private const FIELDS = ['isbn_10','isbn_13','amazon_asin','subtitle','published_date','page_count','language','format','cover_url','amazon_url','ibs_url'];
    public function register(): void
    {
        add_action('add_meta_boxes', [$this, 'add']);
        add_action('save_post_' . BookPostType::POST_TYPE, [$this, 'save']);
    }
    public function add(): void { add_meta_box('tomevexa_book_data', __('Dati bibliografici', 'tomevexa-book-catalog'), [$this, 'render'], BookPostType::POST_TYPE, 'normal', 'default'); }
    public function render(\WP_Post $post): void
    {
        wp_nonce_field('tomevexa_save_book', 'tomevexa_book_nonce');
        $labels = [
            'isbn_10' => __('ISBN-10', 'tomevexa-book-catalog'), 'isbn_13' => __('ISBN-13', 'tomevexa-book-catalog'),
            'amazon_asin' => __('ASIN Amazon', 'tomevexa-book-catalog'), 'subtitle' => __('Sottotitolo', 'tomevexa-book-catalog'),
            'published_date' => __('Data pubblicazione', 'tomevexa-book-catalog'), 'page_count' => __('Pagine', 'tomevexa-book-catalog'),
            'language' => __('Lingua', 'tomevexa-book-catalog'), 'format' => __('Formato', 'tomevexa-book-catalog'), 'cover_url' => __('URL copertina', 'tomevexa-book-catalog'),
            'amazon_url' => __('URL prodotto Amazon (facoltativo)', 'tomevexa-book-catalog'),
            'ibs_url' => __('URL di acquisto IBS.it', 'tomevexa-book-catalog'),
        ];
        echo '<table class="form-table"><tbody>';
        foreach (self::FIELDS as $field) {
            $value = (string) get_post_meta($post->ID, '_tomevexa_' . $field, true);
            $type = in_array($field, ['cover_url', 'amazon_url', 'ibs_url'], true) ? 'url' : ($field === 'page_count' ? 'number' : 'text');
            if ($field === 'page_count') {
                printf('<tr><th><label for="tomevexa_%1$s">%2$s</label></th><td><input class="regular-text" type="number" min="1" step="1" id="tomevexa_%1$s" name="tomevexa_%1$s" value="%3$s"></td></tr>', esc_attr($field), esc_html($labels[$field]), esc_attr($value));
            } else {
                printf('<tr><th><label for="tomevexa_%1$s">%2$s</label></th><td><input class="regular-text" type="%4$s" id="tomevexa_%1$s" name="tomevexa_%1$s" value="%3$s"></td></tr>', esc_attr($field), esc_html($labels[$field]), esc_attr($value), esc_attr($type));
            }
        }
        echo '</tbody></table>';
        $isbn10 = (string)get_post_meta($post->ID,'_tomevexa_isbn_10',true);
        $isbn13 = (string)get_post_meta($post->ID,'_tomevexa_isbn_13',true);
        if (($isbn10 !== '' && strlen(Isbn::clean($isbn10)) !== 10) || ($isbn13 !== '' && strlen(Isbn::clean($isbn13)) !== 13) || count(Isbn::editions(['isbn_10'=>$isbn10,'isbn_13'=>$isbn13])) > 1) {
            echo '<p class="notice notice-warning inline" role="status">' . esc_html__('ISBN non valido o discordante: verifica i dati dell’edizione. I valori originali sono conservati.','tomevexa-book-catalog') . '</p>';
        }
        $lastUpdate = (string) get_post_meta($post->ID, '_tomevexa_last_manual_update', true);
        if ($lastUpdate !== '') echo '<p><strong>' . esc_html__('Ultimo aggiornamento manuale:', 'tomevexa-book-catalog') . '</strong> ' . esc_html($lastUpdate) . '</p>';
        if ($post->ID > 0 && current_user_can('edit_post', $post->ID)) {
            $url = wp_nonce_url(add_query_arg(['action'=>'tomevexa_update_book','post_id'=>$post->ID], admin_url('admin-post.php')), 'tomevexa_update_book_' . $post->ID);
            echo '<p><a class="button button-secondary" href="' . esc_url($url) . '">' . esc_html__('Aggiorna ora da fonte configurata', 'tomevexa-book-catalog') . '</a></p>';
        }
    }
    public function save(int $postId): void
    {
        if (!isset($_POST['tomevexa_book_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['tomevexa_book_nonce'])), 'tomevexa_save_book')) return;
        if (!current_user_can('edit_post', $postId) || wp_is_post_autosave($postId) || wp_is_post_revision($postId)) return;
        foreach (self::FIELDS as $field) {
            if (!isset($_POST['tomevexa_' . $field])) continue;
            $value = sanitize_text_field(wp_unslash((string) $_POST['tomevexa_' . $field]));
            $value = in_array($field, ['cover_url', 'amazon_url', 'ibs_url'], true) ? esc_url_raw($value) : sanitize_text_field($value);
            if (in_array($field,['isbn_10','isbn_13'],true) && Isbn::clean($value) !== '') $value = Isbn::clean($value);
            if ($field === 'page_count') $value = absint($value) > 0 ? (string) absint($value) : '';
            update_post_meta($postId, '_tomevexa_' . $field, $value);
        }
    }
}
