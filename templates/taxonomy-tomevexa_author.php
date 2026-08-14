<?php
defined('ABSPATH') || exit;
get_header();
$tomevexa_author = get_queried_object();
if (!$tomevexa_author instanceof WP_Term) { get_footer(); return; }
$tomevexa_photo = (string) get_term_meta($tomevexa_author->term_id, 'tomevexa_author_photo', true);
$tomevexa_bio = (string) get_term_meta($tomevexa_author->term_id, 'tomevexa_author_bio', true);
$tomevexa_birth = (string) get_term_meta($tomevexa_author->term_id, 'tomevexa_author_birth_date', true);
$tomevexa_death = (string) get_term_meta($tomevexa_author->term_id, 'tomevexa_author_death_date', true);
$tomevexa_photo_source = (string) get_term_meta($tomevexa_author->term_id, 'tomevexa_author_photo_source', true);
$tomevexa_photo_author = (string) get_term_meta($tomevexa_author->term_id, 'tomevexa_author_photo_author', true);
$tomevexa_photo_license = (string) get_term_meta($tomevexa_author->term_id, 'tomevexa_author_photo_license', true);
$tomevexa_profile_source = (string) get_term_meta($tomevexa_author->term_id, 'tomevexa_author_profile_source', true);
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public, read-only catalogue sorting.
$tomevexa_sort = sanitize_key((string) wp_unslash($_GET['tomevexa_sort'] ?? 'title_asc'));
$tomevexa_allowed_sorts = ['date_desc','date_asc','title_asc','title_desc','modified_desc'];
if (!in_array($tomevexa_sort, $tomevexa_allowed_sorts, true)) $tomevexa_sort = 'title_asc';
?>
<main id="primary" class="site-main tomevexa-author-page">
    <header class="tomevexa-author-profile" aria-labelledby="tomevexa-author-name">
        <?php if ($tomevexa_photo !== ''): ?><figure class="tomevexa-author-profile__figure"><img class="tomevexa-author-profile__photo" src="<?php echo esc_url($tomevexa_photo); ?>" alt="<?php
        /* translators: %s: author name. */
        echo esc_attr(sprintf(__('Ritratto di %s', 'tomevexa-book-catalog'), $tomevexa_author->name));
        ?>"><?php if ($tomevexa_photo_source !== ''): ?><figcaption class="tomevexa-author-profile__credit"><a href="<?php echo esc_url($tomevexa_photo_source); ?>" rel="noopener noreferrer"><?php esc_html_e('Fonte immagine', 'tomevexa-book-catalog'); ?></a><?php if ($tomevexa_photo_author !== '') echo ' · ' . esc_html($tomevexa_photo_author); ?><?php if ($tomevexa_photo_license !== '') echo ' · ' . esc_html($tomevexa_photo_license); ?></figcaption><?php endif; ?></figure><?php endif; ?>
        <div class="tomevexa-author-profile__content">
            <p class="tomevexa-author-profile__eyebrow"><?php esc_html_e('Pagina autore', 'tomevexa-book-catalog'); ?></p>
            <h1 id="tomevexa-author-name"><?php echo esc_html($tomevexa_author->name); ?></h1>
            <?php if ($tomevexa_birth !== ''): ?><p class="tomevexa-author-profile__dates"><span class="tomevexa-screen-reader-text"><?php esc_html_e('Date biografiche:', 'tomevexa-book-catalog'); ?></span><?php echo esc_html($tomevexa_birth); ?><?php echo $tomevexa_death !== '' ? ' – ' . esc_html($tomevexa_death) : ''; ?></p><?php endif; ?>
            <p class="tomevexa-author-profile__count"><?php
            /* translators: %d: number of books in the catalogue. */
            echo esc_html(sprintf(_n('%d libro nel catalogo', '%d libri nel catalogo', (int) $tomevexa_author->count, 'tomevexa-book-catalog'), (int) $tomevexa_author->count));
            ?></p>
            <?php if ($tomevexa_bio !== ''): ?><div class="tomevexa-author-profile__bio"><?php echo wp_kses_post(wpautop($tomevexa_bio)); ?></div><?php if ($tomevexa_profile_source !== ''): ?><p class="tomevexa-author-profile__source"><a href="<?php echo esc_url($tomevexa_profile_source); ?>" rel="noopener noreferrer"><?php esc_html_e('Fonte del profilo', 'tomevexa-book-catalog'); ?></a></p><?php endif; ?><?php elseif (term_description($tomevexa_author) !== ''): ?><div class="tomevexa-author-profile__bio"><?php echo wp_kses_post(wpautop(term_description($tomevexa_author))); ?></div><?php endif; ?>
        </div>
    </header>
    <form class="tomevexa-author-sort" method="get" aria-label="<?php esc_attr_e('Ordinamento dei libri dell’autore', 'tomevexa-book-catalog'); ?>">
        <label for="tomevexa-author-sort"><?php esc_html_e('Ordina i libri', 'tomevexa-book-catalog'); ?></label>
        <select id="tomevexa-author-sort" name="tomevexa_sort">
            <option value="title_asc" <?php selected($tomevexa_sort, 'title_asc'); ?>><?php esc_html_e('Titolo A–Z', 'tomevexa-book-catalog'); ?></option>
            <option value="title_desc" <?php selected($tomevexa_sort, 'title_desc'); ?>><?php esc_html_e('Titolo Z–A', 'tomevexa-book-catalog'); ?></option>
            <option value="date_desc" <?php selected($tomevexa_sort, 'date_desc'); ?>><?php esc_html_e('Più recenti', 'tomevexa-book-catalog'); ?></option>
            <option value="date_asc" <?php selected($tomevexa_sort, 'date_asc'); ?>><?php esc_html_e('Più vecchi', 'tomevexa-book-catalog'); ?></option>
        </select>
        <button type="submit"><?php esc_html_e('Applica', 'tomevexa-book-catalog'); ?></button>
    </form>
    <?php echo do_shortcode('[tomevexa-book-catalog author="' . esc_attr($tomevexa_author->name) . '" per_page="50" ordina="' . esc_attr($tomevexa_sort) . '"]'); ?>
</main>
<?php get_footer();
