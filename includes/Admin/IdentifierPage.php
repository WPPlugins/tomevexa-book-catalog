<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Admin;
use Tomevexa\BookCatalog\Books\IdentifierRegistry;
use Tomevexa\BookCatalog\CPT\BookPostType;
use Tomevexa\BookCatalog\API\GoogleBooksCache;
use Tomevexa\BookCatalog\API\PublicBooks;
use Tomevexa\BookCatalog\Config;
defined('ABSPATH') || exit;

/** Protected, incremental index rebuild and non-importing provider diagnostics. */
final class IdentifierPage
{
    private const SLUG = 'tomevexa-identifiers';
    public function __construct(private IdentifierRegistry $registry, private Config $config, private PublicBooks $public) {}
    public function register(): void
    {
        add_action('admin_menu', [$this,'menu']);
        add_action('admin_post_tomevexa_rebuild_identifiers', [$this,'rebuild']);
        add_action('admin_post_tomevexa_check_isbn', [$this,'checkIsbn']);
    }
    public function menu(): void
    {
        add_submenu_page('edit.php?post_type=tomevexa_book', __('Registro identificativi','tomevexa-book-catalog'), __('Registro identificativi','tomevexa-book-catalog'), 'manage_options', self::SLUG, [$this,'render']);
    }
    private function url(): string { return add_query_arg(['post_type'=>BookPostType::POST_TYPE,'page'=>self::SLUG], admin_url('edit.php')); }
    public function render(): void
    {
        if (!current_user_can('manage_options')) return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination of the index rebuild form.
        $cursor = absint(wp_unslash($_GET['cursor'] ?? 0));
        $total = (int) (wp_count_posts(BookPostType::POST_TYPE)->publish ?? 0);
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Count indexed published books, only on the explicit diagnostics page.
        $indexed = new \WP_Query(['post_type'=>BookPostType::POST_TYPE,'post_status'=>'publish','fields'=>'ids','posts_per_page'=>1,'meta_query'=>[['key'=>IdentifierRegistry::VERSION_KEY,'value'=>IdentifierRegistry::VERSION]],'no_found_rows'=>false]);
        echo '<div class="wrap"><h1>' . esc_html__('Registro identificativi Tomevexa','tomevexa-book-catalog') . '</h1>';
        /* translators: 1: indexed books, 2: published books. */
        echo '<p>' . esc_html(sprintf(__('Libri pubblicati indicizzati: %1$d / %2$d.','tomevexa-book-catalog'), (int) $indexed->found_posts, $total)) . '</p>';
        echo '<p>' . esc_html__('L’indice non modifica ISBN, contenuti o copertine. Le collisioni sono segnalate senza riassegnare identificativi.','tomevexa-book-catalog') . '</p>';
        $pause = (new GoogleBooksCache($this->config))->pausedUntil();
        /* translators: %s: date and time when the quota cooldown ends. */
        echo '<p>' . esc_html($pause > time() ? sprintf(__('Google Books in pausa fino a %s.','tomevexa-book-catalog'), wp_date('Y-m-d H:i:s',$pause)) : __('Google Books: nessuna pausa di quota attiva.','tomevexa-book-catalog')) . '</p>';
        $noticeKey = 'tomevexa_identity_notice_' . get_current_user_id();
        $notice = get_transient($noticeKey);
        if (is_string($notice) && $notice !== '') { delete_transient($noticeKey); echo '<p role="status">' . esc_html($notice) . '</p>'; }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tomevexa_rebuild_identifiers');
        echo '<input type="hidden" name="action" value="tomevexa_rebuild_identifiers"><input type="hidden" name="cursor" value="' . esc_attr((string) $cursor) . '">';
        submit_button(__('Elabora prossimo gruppo (50 libri)','tomevexa-book-catalog'));
        echo '</form><p><a href="' . esc_url($this->url()) . '">' . esc_html__('Ricomincia dal primo libro','tomevexa-book-catalog') . '</a></p>';
        echo '<h2>' . esc_html__('Verifica ISBN senza importazione','tomevexa-book-catalog') . '</h2><p>' . esc_html__('Il test usa Google Books (se abilitato) e Open Library. Non crea libri e non modifica il catalogo.','tomevexa-book-catalog') . '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tomevexa_check_isbn');
        echo '<input type="hidden" name="action" value="tomevexa_check_isbn"><label for="tomevexa_test_isbn">' . esc_html__('ISBN','tomevexa-book-catalog') . '</label> <input type="text" id="tomevexa_test_isbn" name="isbn" maxlength="24" required>';
        submit_button(__('Verifica provider','tomevexa-book-catalog'));
        echo '</form></div>';
    }
    public function rebuild(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Permessi insufficienti.','tomevexa-book-catalog'));
        check_admin_referer('tomevexa_rebuild_identifiers');
        global $wpdb;
        $cursor = absint(wp_unslash($_POST['cursor'] ?? 0));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded cursor query, explicit administrator maintenance.
        $ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type=%s AND post_status IN ('publish','draft','pending','private','future') AND ID>%d ORDER BY ID ASC LIMIT 50", BookPostType::POST_TYPE,$cursor));
        $conflicts = 0;
        $conflictingIds = [];
        foreach ($ids as $id) {
            $cursor = (int) $id;
            $this->registry->sync($cursor);
            $book = $this->registry->snapshot($cursor);
            $owners = $this->registry->owners($book);
            if (count($owners) > 1 || count(\Tomevexa\BookCatalog\Books\Isbn::editions($book)) > 1) {
                $conflicts++;
                $conflictingIds = array_values(array_unique(array_merge($conflictingIds, [$cursor], $owners)));
            }
        }
        /* translators: 1: processed books, 2: books with identifier conflicts. */
        $message = sprintf(__('Libri elaborati: %1$d. Libri con conflitti: %2$d.','tomevexa-book-catalog'), count($ids), $conflicts);
        /* translators: %s: comma-separated IDs of conflicting book posts. */
        if ($conflictingIds) $message .= ' ' . sprintf(__('ID da controllare: %s.','tomevexa-book-catalog'), implode(', ',array_slice($conflictingIds,0,50)));
        if (count($ids) < 50) $message .= ' ' . __('Fine del registro.','tomevexa-book-catalog');
        set_transient('tomevexa_identity_notice_' . get_current_user_id(), $message, MINUTE_IN_SECONDS * 5);
        wp_safe_redirect(add_query_arg('cursor', $cursor, $this->url())); exit;
    }
    public function checkIsbn(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Permessi insufficienti.','tomevexa-book-catalog'));
        check_admin_referer('tomevexa_check_isbn');
        $isbn = sanitize_text_field(wp_unslash($_POST['isbn'] ?? ''));
        $result = $this->public->find($isbn, 'isbn_fallback');
        /* translators: 1: book title, 2: source, 3: ISBN. */
        $message = is_wp_error($result) ? $result->get_error_message() : sprintf(__('Risultato: %1$s — %2$s — ISBN %3$s','tomevexa-book-catalog'), (string)($result['title']??''),(string)($result['source']??''),(string)(($result['isbn_13']??'')?:($result['isbn_10']??'')));
        set_transient('tomevexa_identity_notice_' . get_current_user_id(), $message, MINUTE_IN_SECONDS * 5);
        wp_safe_redirect($this->url()); exit;
    }
}
