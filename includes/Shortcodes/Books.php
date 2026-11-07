<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Shortcodes;
use Tomevexa\BookCatalog\Config;
use Tomevexa\BookCatalog\Affiliate\Amazon;
use Tomevexa\BookCatalog\Affiliate\IbsButton;
use Tomevexa\BookCatalog\CPT\BookPostType;
defined('ABSPATH') || exit;

final class Books
{
    private const FIELDS = ['publisher','author','isbn','language','genre','format'];
    public function __construct(private Config $config, private Amazon $amazon, private IbsButton $ibs) {}

    public function register(): void
    {
        add_shortcode('tomevexa-book-catalog', [$this, 'render']);
        add_shortcode('tomevexa-book-catalog_ricerca', [$this, 'renderSearch']);
        add_shortcode('tomevexa-book-catalog_catalogo', [$this, 'renderSearch']);
        add_shortcode('tomevexa-book-catalog_risultati', [$this, 'render']);
        add_shortcode('tomevexa-book-catalog_libro', [$this, 'renderSingle']);
        add_filter('the_content', [$this, 'injectSingleBookDetails'], 8);
        add_filter('the_content', [$this, 'injectOnConfiguredPage'], 20);
        add_action('wp_ajax_tomevexa_catalog_search', [$this, 'ajaxSearch']);
        add_action('wp_ajax_nopriv_tomevexa_catalog_search', [$this, 'ajaxSearch']);
    }

    public function injectSingleBookDetails(string $content): string
    {
        if (is_admin() || !is_singular(BookPostType::POST_TYPE) || !in_the_loop() || !is_main_query()) return $content;
        $postId = get_the_ID();
        if ($postId < 1 || get_post_type($postId) !== BookPostType::POST_TYPE) return $content;
        return $this->renderSingleBookDetails($postId) . $content;
    }

    private function renderSingleBookDetails(int $id): string
    {
        $this->enqueueAssets();
        $title = get_the_title($id);
        $cover = get_the_post_thumbnail_url($id, 'large') ?: '';
        $authors = get_the_terms($id, 'tomevexa_author');
        $publishers = get_the_terms($id, 'tomevexa_publisher');
        $format = trim((string) get_post_meta($id, '_tomevexa_format', true));
        $language = trim((string) get_post_meta($id, '_tomevexa_language', true));
        $isbn = trim((string) (get_post_meta($id, '_tomevexa_isbn_13', true) ?: get_post_meta($id, '_tomevexa_isbn_10', true)));
        $pages = absint(get_post_meta($id, '_tomevexa_page_count', true));
        $headingId = wp_unique_id('tomevexa-book-details-');

        ob_start(); ?>
        <section class="tomevexa-single-book" aria-labelledby="<?php echo esc_attr($headingId); ?>">
            <h2 id="<?php echo esc_attr($headingId); ?>" class="tomevexa-screen-reader-text"><?php
            /* translators: %s: book title. */
            echo esc_html(sprintf(__('Dettagli del libro %s', 'tomevexa-book-catalog'), $title));
            ?></h2>
            <?php if ($cover !== ''): ?>
                <figure class="tomevexa-single-book__cover">
                    <img src="<?php echo esc_url($cover); ?>" alt="<?php
                    /* translators: %s: book title. */
                    echo esc_attr(sprintf(__('Copertina del libro %s', 'tomevexa-book-catalog'), $title));
                    ?>" decoding="async">
                </figure>
            <?php endif; ?>
            <div class="tomevexa-single-book__metadata">
                <dl>
                    <?php if ($authors && !is_wp_error($authors)): ?><div><dt><?php esc_html_e('Autore', 'tomevexa-book-catalog'); ?></dt><dd><?php echo esc_html(implode(', ', wp_list_pluck($authors, 'name'))); ?></dd></div><?php endif; ?>
                    <?php if ($publishers && !is_wp_error($publishers)): ?><div><dt><?php esc_html_e('Editore', 'tomevexa-book-catalog'); ?></dt><dd><?php echo esc_html(implode(', ', wp_list_pluck($publishers, 'name'))); ?></dd></div><?php endif; ?>
                    <?php if ($format !== ''): ?><div><dt><?php esc_html_e('Formato', 'tomevexa-book-catalog'); ?></dt><dd><?php echo esc_html($format); ?></dd></div><?php endif; ?>
                    <?php if ($language !== ''): ?><div><dt><?php esc_html_e('Lingua', 'tomevexa-book-catalog'); ?></dt><dd><?php echo esc_html($language); ?></dd></div><?php endif; ?>
                    <?php if ($pages > 0): ?><div><dt><?php esc_html_e('Pagine', 'tomevexa-book-catalog'); ?></dt><dd><?php echo esc_html((string)$pages); ?></dd></div><?php endif; ?>
                    <?php if ($isbn !== ''): ?><div><dt>ISBN</dt><dd><?php echo esc_html($isbn); ?></dd></div><?php endif; ?>
                </dl>
            </div>
        </section>
        <?php return (string) ob_get_clean();
    }

    public function injectOnConfiguredPage(string $content): string
    {
        if (is_admin() || !is_singular('page') || !in_the_loop() || !is_main_query() || $this->config->placementMethod() !== 'permalink') return $content;
        $pageId = $this->config->catalogPageId();
        $matches = $pageId > 0 && get_queried_object_id() === $pageId;
        if (!$matches) {
            $configured = $this->normalizeUrl($this->config->catalogPagePermalink());
            $current = $this->normalizeUrl((string) get_permalink(get_queried_object_id()));
            $matches = $configured !== '' && $current === $configured;
        }
        if (!$matches || has_shortcode($content, 'tomevexa-book-catalog') || has_shortcode($content, 'tomevexa-book-catalog_ricerca') || has_shortcode($content, 'tomevexa-book-catalog_catalogo')) return $content;
        return $content . $this->renderSearch(['campi' => implode(',', $this->config->searchFields())]);
    }

    private function normalizeUrl(string $url): string
    {
        return $url === '' ? '' : untrailingslashit(strtolower((string) preg_replace('/[?#].*$/', '', trim($url))));
    }

    public function renderSearch(array $atts = []): string
    {
        $this->enqueueAssets();
        $atts = shortcode_atts([
            'campo'=>'','campi'=>'','per_page'=>$this->config->booksPerPage(),'mostra_tutti'=>'no',
            'titolo'=>__('Cerca nel catalogo','tomevexa-book-catalog'),'ajax'=>$this->config->catalogAjax()?'si':'no',
            'layout'=>$this->config->catalogLayout(),'colonne'=>$this->config->catalogColumns(),
            'ordina'=>$this->config->catalogSort(),'mostra'=>implode(',', $this->config->catalogCardFields()),
        ], $atts, 'tomevexa-book-catalog_catalogo');
        $raw = trim((string)$atts['campi']) ?: trim((string)$atts['campo']);
        $fields = $raw !== '' ? $this->parseFields($raw) : $this->config->searchFields();
        if (!$fields) $fields=['author'];
        $filters=[];
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public, read-only catalogue search parameters; shareable URLs must not require a nonce.
        foreach ($fields as $field) {
            $raw_filter = isset($_GET['tomevexa_' . $field]) ? sanitize_text_field(wp_unslash((string) $_GET['tomevexa_' . $field])) : '';
            $filters[$field] = sanitize_text_field($raw_filter);
        }
        if (count($fields) === 1 && $filters[$fields[0]] === '') {
            $raw_query = isset($_GET['tomevexa_q']) ? sanitize_text_field(wp_unslash((string) $_GET['tomevexa_q'])) : '';
            if ($raw_query !== '') $filters[$fields[0]] = sanitize_text_field($raw_query);
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $submitted = filter_input(INPUT_GET, 'tomevexa_search', FILTER_VALIDATE_BOOLEAN) || array_filter($filters, static fn($v) => $v !== '') !== [];
        $ajax=$this->isTruthy((string)$atts['ajax']);
        $formId=wp_unique_id('tomevexa-search-');
        $options=$this->displayOptions($atts);
        ob_start(); ?>
        <section class="tomevexa-search<?php echo $ajax?' tomevexa-search--ajax':''; ?>" data-tomevexa-catalog data-ajax="<?php echo $ajax?'1':'0'; ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('tomevexa_catalog_search')); ?>" aria-labelledby="<?php echo esc_attr($formId); ?>-title">
            <h2 id="<?php echo esc_attr($formId); ?>-title"><?php echo esc_html((string)$atts['titolo']); ?></h2>
            <form class="tomevexa-search__form" method="get" action="<?php echo esc_url((string)get_permalink()); ?>" role="search">
                <div class="tomevexa-search__fields">
                <?php foreach($fields as $field): ?><p class="tomevexa-search__field"><label for="<?php echo esc_attr($formId.'-'.$field); ?>"><?php
                /* translators: %s: catalogue field label. */
                echo esc_html(sprintf(__('Cerca per %s','tomevexa-book-catalog'),$this->fieldLabels()[$field]));
                ?></label><input id="<?php echo esc_attr($formId.'-'.$field); ?>" name="tomevexa_<?php echo esc_attr($field); ?>" type="search" value="<?php echo esc_attr($filters[$field]); ?>"></p><?php endforeach; ?>
                <p class="tomevexa-search__field"><label for="<?php echo esc_attr($formId); ?>-sort"><?php esc_html_e('Ordina per','tomevexa-book-catalog'); ?></label><select id="<?php echo esc_attr($formId); ?>-sort" name="tomevexa_sort"><?php foreach($this->sortLabels() as $key=>$label): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($options['sort'],$key); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></p>
                </div>
                <div class="tomevexa-search__controls"><input type="hidden" name="tomevexa_search" value="1"><input type="hidden" name="tomevexa_fields" value="<?php echo esc_attr(implode(',',$fields)); ?>"><input type="hidden" name="tomevexa_per_page" value="<?php echo absint($options['per_page']); ?>"><input type="hidden" name="tomevexa_layout" value="<?php echo esc_attr($options['layout']); ?>"><input type="hidden" name="tomevexa_columns" value="<?php echo absint($options['columns']); ?>"><input type="hidden" name="tomevexa_show" value="<?php echo esc_attr(implode(',',$options['show'])); ?>"><button type="submit"><?php esc_html_e('Cerca','tomevexa-book-catalog'); ?></button><button type="reset" class="tomevexa-search__reset"><?php esc_html_e('Azzera','tomevexa-book-catalog'); ?></button></div>
            </form>
            <div class="tomevexa-search__loading" hidden role="status" aria-live="polite"><?php esc_html_e('Caricamento risultati…','tomevexa-book-catalog'); ?></div>
            <div class="tomevexa-search__results" data-tomevexa-results tabindex="-1"><?php if($submitted || $this->isTruthy((string)$atts['mostra_tutti'])) echo wp_kses_post($this->renderResults($filters,$options)); ?></div>
        </section><?php return (string)ob_get_clean();
    }

    public function render(array $atts=[]): string
    {
        $this->enqueueAssets();
        $atts=shortcode_atts(['per_page'=>$this->config->booksPerPage(),'author'=>'','genre'=>'','publisher'=>'','isbn'=>'','language'=>'','format'=>'','field'=>'','query'=>'','layout'=>$this->config->catalogLayout(),'colonne'=>$this->config->catalogColumns(),'ordina'=>$this->config->catalogSort(),'mostra'=>implode(',',$this->config->catalogCardFields())],$atts,'tomevexa-book-catalog');
        $filters=[]; foreach(self::FIELDS as $f)$filters[$f]=trim((string)$atts[$f]);
        $legacy=sanitize_key((string)$atts['field']); if(in_array($legacy,self::FIELDS,true)&&trim((string)$atts['query'])!=='')$filters[$legacy]=trim((string)$atts['query']);
        return $this->renderResults($filters,$this->displayOptions($atts));
    }

    public function renderSingle(array $atts = []): string
    {
        $this->enqueueAssets();
        $atts = shortcode_atts([
            'id' => 0,
            'isbn' => '',
            'mostra' => implode(',', $this->config->singleBookFields()),
        ], $atts, 'tomevexa-book-catalog_libro');

        $postId = absint($atts['id']);
        if ($postId < 1 && trim((string) $atts['isbn']) !== '') {
            $isbn = preg_replace('/[^0-9Xx]/', '', (string) $atts['isbn']) ?? '';
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Shortcode ISBN lookup requires plugin-owned ISBN metadata.
            $ids = get_posts([
                'post_type' => BookPostType::POST_TYPE,
                'post_status' => 'publish',
                'fields' => 'ids',
                'posts_per_page' => 1,
                'no_found_rows' => true,
                'meta_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required ISBN lookup against plugin-owned metadata.
                    'relation' => 'OR',
                    ['key' => '_tomevexa_isbn_10', 'value' => $isbn, 'compare' => '='],
                    ['key' => '_tomevexa_isbn_13', 'value' => $isbn, 'compare' => '='],
                ],
            ]);
            $postId = $ids ? (int) $ids[0] : 0;
        }
        if ($postId < 1 || get_post_type($postId) !== BookPostType::POST_TYPE || get_post_status($postId) !== 'publish') {
            return '<p class="tomevexa-empty">' . esc_html__('Libro non trovato o non pubblicato.', 'tomevexa-book-catalog') . '</p>';
        }

        $original = $GLOBALS['post'] ?? null;
        $GLOBALS['post'] = get_post($postId);
        setup_postdata($GLOBALS['post']);
        $html = $this->renderResults(['post_id' => $postId], array_merge($this->displayOptions(['per_page' => 1, 'mostra' => (string) $atts['mostra']]), ['post_id' => $postId]));
        wp_reset_postdata();
        if ($original instanceof \WP_Post) $GLOBALS['post'] = $original;
        return $html;
    }

    public function ajaxSearch(): void
    {
        check_ajax_referer('tomevexa_catalog_search','nonce');
        $raw_fields = isset($_POST['fields']) ? sanitize_text_field(wp_unslash((string) $_POST['fields'])) : '';
        $fields = $this->parseFields($raw_fields);
        $filters=[]; foreach($fields as $f)$filters[$f]=sanitize_text_field(wp_unslash((string)($_POST['tomevexa_'.$f]??'')));
        $options=$this->displayOptions(['per_page'=>absint(wp_unslash($_POST['per_page']??12)),'layout'=>sanitize_key((string)wp_unslash($_POST['layout']??'grid')),'colonne'=>absint(wp_unslash($_POST['columns']??4)),'ordina'=>sanitize_key((string)wp_unslash($_POST['sort']??'date_desc')),'mostra'=>sanitize_text_field(wp_unslash((string)($_POST['show']??''))),'paged'=>absint(wp_unslash($_POST['paged']??1))]);
        wp_send_json_success(['html'=>$this->renderResults($filters,$options)]);
    }

    private function enqueueAssets(): void
    {
        wp_enqueue_style('tomevexa-book-catalog');
        wp_enqueue_script('tomevexa-book-catalog-catalog',TOMEVEXA_PLUGIN_URL.'assets/js/catalog.js',[],TOMEVEXA_VERSION,true);
        wp_localize_script('tomevexa-book-catalog-catalog','TomevexaCatalog',['ajaxUrl'=>admin_url('admin-ajax.php'),'error'=>__('Impossibile caricare i risultati. Riprova.','tomevexa-book-catalog')]);
    }

    private function displayOptions(array $atts): array
    {
        $layout=in_array((string)($atts['layout']??'grid'),['grid','list'],true)?(string)$atts['layout']:'grid';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public, read-only catalogue sorting.
        $sort=sanitize_key((string)wp_unslash($_GET['tomevexa_sort']??$atts['ordina']??'date_desc')); if(!isset($this->sortLabels()[$sort]))$sort='date_desc';
        $allowed=['cover','title','author','publisher','format','language','isbn','excerpt','buttons'];
        $show=array_values(array_unique(array_intersect($allowed,array_map('sanitize_key',preg_split('/[\s,;|]+/',(string)($atts['mostra']??''),-1,PREG_SPLIT_NO_EMPTY)?:[]))));
        return ['per_page'=>max(1,min(50,absint($atts['per_page']??12))),'layout'=>$layout,'columns'=>max(2,min(6,absint($atts['colonne']??4))),'sort'=>$sort,'show'=>$show?:['cover','title','author'],'paged'=>max(1,absint($atts['paged']??get_query_var('paged')?:get_query_var('page')?:1))];
    }

    private function renderResults(array $filters,array $options): string
    {
        $authorSearch = trim((string) ($filters['author'] ?? ''));
        $groupByAuthor = $authorSearch !== '' && empty($options['post_id']);
        $matchedAuthors = [];

        $args=['post_type'=>BookPostType::POST_TYPE,'post_status'=>'publish','posts_per_page'=>$groupByAuthor ? -1 : $options['per_page'],'paged'=>$groupByAuthor ? 1 : $options['paged']];
        if (!empty($options['post_id'])) $args['p'] = absint($options['post_id']);
        [$args['orderby'],$args['order']] = match($options['sort']) { 'date_asc'=>['date','ASC'],'title_asc'=>['title','ASC'],'title_desc'=>['title','DESC'],'modified_desc'=>['modified','DESC'],default=>['date','DESC'] };
        $tax=[];
        foreach(['author'=>'tomevexa_author','genre'=>'tomevexa_category','publisher'=>'tomevexa_publisher'] as $field=>$taxonomy){
            $v=trim((string)($filters[$field]??''));
            if($v==='')continue;
            $terms=get_terms(['taxonomy'=>$taxonomy,'hide_empty'=>true,'search'=>sanitize_text_field($v)]);
            if ($field === 'author' && !is_wp_error($terms)) {
                $matchedAuthors = $this->prioritizeAuthorTerms($terms, $v);
                $termIds = array_map(static fn(\WP_Term $term): int => (int) $term->term_id, $matchedAuthors);
            } else {
                $termIds = is_wp_error($terms) ? [0] : array_map(static fn(\WP_Term $term): int => (int) $term->term_id, $terms);
            }
            $tax[]=['taxonomy'=>$taxonomy,'field'=>'term_id','terms'=>$termIds ?: [0]];
        }
        if ($tax) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- User-selected catalogue taxonomy filters require WP_Query taxonomy joins.
            $args['tax_query'] = array_merge(['relation' => 'AND'], $tax);
        }

        $meta = [];
        $isbn = preg_replace('/[^0-9Xx]/', '', (string) ($filters['isbn'] ?? '')) ?? '';
        if ($isbn !== '') {
            $meta[] = [
                'relation' => 'OR',
                ['key' => '_tomevexa_isbn_10', 'value' => $isbn, 'compare' => '='],
                ['key' => '_tomevexa_isbn_13', 'value' => $isbn, 'compare' => '='],
            ];
        }
        foreach (['language', 'format'] as $field) {
            $v = trim((string) ($filters[$field] ?? ''));
            if ($v !== '') {
                $meta[] = [
                    'key' => '_tomevexa_' . $field,
                    'value' => sanitize_text_field($v),
                    'compare' => 'LIKE',
                ];
            }
        }
        if ($meta) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- User-selected ISBN/language/format filters rely on plugin-owned metadata.
            $args['meta_query'] = array_merge(['relation' => 'AND'], $meta);
        }
        $q=new \WP_Query($args);$rid=wp_unique_id('tomevexa-catalogo-');$show=$options['show']; ob_start(); ?>
        <section class="tomevexa-catalog tomevexa-catalog--<?php echo esc_attr($options['layout']); ?><?php echo $groupByAuthor ? ' tomevexa-catalog--author-groups' : ''; ?>" style="--tomevexa-columns:<?php echo absint($options['columns']); ?>" aria-labelledby="<?php echo esc_attr($rid); ?>-title"><h2 id="<?php echo esc_attr($rid); ?>-title" class="tomevexa-screen-reader-text"><?php esc_html_e('Catalogo libri','tomevexa-book-catalog'); ?></h2><p class="tomevexa-results-count" role="status" aria-live="polite"><?php
            /* translators: %d: number of books found. */
            echo esc_html(sprintf(_n('%d libro trovato.','%d libri trovati.',(int)$q->found_posts,'tomevexa-book-catalog'),(int)$q->found_posts));
            ?></p>
        <?php if($q->have_posts()): ?>
            <?php if ($groupByAuthor): echo wp_kses_post($this->renderAuthorGroups($q, $matchedAuthors, $show)); ?>
            <?php else: ?><div class="tomevexa-grid" role="list"><?php while($q->have_posts()):$q->the_post(); echo wp_kses_post($this->renderCard(get_the_ID(), $show)); endwhile; ?></div><?php endif; ?>
        <?php else: ?><p class="tomevexa-empty"><?php esc_html_e('Nessun libro disponibile.','tomevexa-book-catalog'); ?></p><?php endif; ?>
        <?php if (!$groupByAuthor) { $links=paginate_links(['total'=>$q->max_num_pages,'current'=>$options['paged'],'type'=>'array','format'=>'?paged=%#%']);if($links): ?><nav class="tomevexa-pagination" aria-label="<?php esc_attr_e('Paginazione catalogo','tomevexa-book-catalog'); ?>"><?php foreach($links as $link)echo '<span class="tomevexa-pagination__item">'.wp_kses_post($link).'</span>'; ?></nav><?php endif; } ?></section><?php wp_reset_postdata();return (string)ob_get_clean();
    }

    /**
     * @param array<int,\WP_Term> $terms
     * @return array<int,\WP_Term>
     */
    private function prioritizeAuthorTerms(array $terms, string $search): array
    {
        $needle = $this->normalizeAuthorName($search);
        $exact = array_values(array_filter($terms, fn(\WP_Term $term): bool => $this->normalizeAuthorName($term->name) === $needle));
        if ($exact) return $exact;
        usort($terms, static function (\WP_Term $a, \WP_Term $b): int {
            $aSort = (string) get_term_meta($a->term_id, 'tomevexa_author_sort_name', true) ?: $a->name;
            $bSort = (string) get_term_meta($b->term_id, 'tomevexa_author_sort_name', true) ?: $b->name;
            return strcasecmp(remove_accents($aSort), remove_accents($bSort));
        });
        return $terms;
    }

    private function normalizeAuthorName(string $name): string
    {
        $name = remove_accents(wp_strip_all_tags($name));
        $name = strtolower(trim((string) preg_replace('/\\s+/', ' ', $name)));
        return $name;
    }

    /**
     * @param array<int,\WP_Term> $authors
     * @param array<int,string> $show
     */
    private function renderAuthorGroups(\WP_Query $query, array $authors, array $show): string
    {
        $bookIds = array_map('absint', wp_list_pluck($query->posts, 'ID'));
        ob_start();
        foreach ($authors as $author) {
            $authorBookIds = array_values(array_filter($bookIds, static function (int $bookId) use ($author): bool {
                return has_term((int) $author->term_id, 'tomevexa_author', $bookId);
            }));
            if (!$authorBookIds) continue;
            $groupId = wp_unique_id('tomevexa-autore-');
            $authorUrl = get_term_link($author);
            ?>
            <section class="tomevexa-author-folder" aria-labelledby="<?php echo esc_attr($groupId); ?>">
                <header class="tomevexa-author-folder__header">
                    <span class="tomevexa-author-folder__icon" aria-hidden="true">📚</span>
                    <div class="tomevexa-author-folder__heading">
                        <h3 id="<?php echo esc_attr($groupId); ?>"><?php echo esc_html($author->name); ?></h3>
                        <p><?php
                        /* translators: %d: number of books in the author collection. */
                        echo esc_html(sprintf(_n('%d libro nella raccolta','%d libri nella raccolta',count($authorBookIds),'tomevexa-book-catalog'),count($authorBookIds)));
                        ?></p>
                    </div>
                    <?php if (!is_wp_error($authorUrl)): ?><a class="tomevexa-author-folder__link" href="<?php echo esc_url($authorUrl); ?>"><?php esc_html_e('Pagina autore', 'tomevexa-book-catalog'); ?></a><?php endif; ?>
                </header>
                <?php echo wp_kses_post($this->renderSeriesGroups($authorBookIds, $show)); ?>
            </section>
            <?php
        }
        return (string) ob_get_clean();
    }

    /** @param array<int,int> $bookIds @param array<int,string> $show */
    private function renderSeriesGroups(array $bookIds, array $show): string
    {
        $series = [];
        $standalone = [];
        foreach ($bookIds as $bookId) {
            $terms = get_the_terms($bookId, 'tomevexa_series');
            if (!$terms || is_wp_error($terms)) {
                $standalone[] = $bookId;
                continue;
            }
            foreach ($terms as $term) $series[$term->name][] = $bookId;
        }
        uksort($series, 'strnatcasecmp');
        ob_start();
        foreach ($series as $name => $ids) {
            $ids = array_values(array_unique(array_map('absint', $ids)));
            ?>
            <details class="tomevexa-series-group" open>
                <summary><span><?php echo esc_html($name); ?></span><small><?php
                /* translators: %d: number of books in the series. */
                echo esc_html(sprintf(_n('%d libro', '%d libri', count($ids), 'tomevexa-book-catalog'), count($ids)));
                ?></small></summary>
                <div class="tomevexa-grid" role="list"><?php foreach ($ids as $bookId) echo wp_kses_post($this->renderCard($bookId, $show)); ?></div>
            </details>
            <?php
        }
        if ($standalone) {
            ?>
            <details class="tomevexa-series-group" open>
                <summary><span><?php esc_html_e('Romanzi e opere autonome', 'tomevexa-book-catalog'); ?></span><small><?php
                /* translators: %d: number of standalone books. */
                echo esc_html(sprintf(_n('%d libro', '%d libri', count($standalone), 'tomevexa-book-catalog'), count($standalone)));
                ?></small></summary>
                <div class="tomevexa-grid" role="list"><?php foreach ($standalone as $bookId) echo wp_kses_post($this->renderCard($bookId, $show)); ?></div>
            </details>
            <?php
        }
        return (string) ob_get_clean();
    }

    private function renderCard(int $id, array $show): string
    {
        $title = get_the_title($id);
        $url = get_permalink($id);
        // Front-end covers are served from the local Media Library. External cover URLs are kept only as source metadata.
        $cover = get_the_post_thumbnail_url($id, 'medium') ?: '';
        $authors = get_the_terms($id, 'tomevexa_author');
        $publishers = get_the_terms($id, 'tomevexa_publisher');
        ob_start();
        echo '<article class="tomevexa-card" role="listitem">';
        $bodyOpen = false;
        foreach ($show as $field) {
            if ($field === 'cover') {
                if ($cover) {
                    /* translators: %s: book title. */
                    $coverAlt = sprintf(__('Copertina del libro %s', 'tomevexa-book-catalog'), $title);
                    /* translators: %s: book title. */
                    $coverLinkLabel = sprintf(__('Copertina di %s — apri la pagina del libro', 'tomevexa-book-catalog'), $title);
                    echo '<a class="tomevexa-card__cover-link" href="' . esc_url($url) . '" aria-label="' . esc_attr($coverLinkLabel) . '"><img src="' . esc_url((string)$cover) . '" alt="' . esc_attr($coverAlt) . '" loading="lazy" decoding="async"></a>';
                }
                continue;
            }
            if (!$bodyOpen) { echo '<div class="tomevexa-card__body">'; $bodyOpen = true; }
            if ($field === 'title') echo '<h3><a href="' . esc_url($url) . '">' . esc_html($title) . '</a></h3>';
            elseif ($field === 'author' && $authors && !is_wp_error($authors)) echo '<p class="tomevexa-card__authors"><strong>' . esc_html__('Autore:','tomevexa-book-catalog') . '</strong> ' . esc_html(implode(', ', wp_list_pluck($authors, 'name'))) . '</p>';
            elseif ($field === 'publisher' && $publishers && !is_wp_error($publishers)) echo '<p><strong>' . esc_html__('Editore:','tomevexa-book-catalog') . '</strong> ' . esc_html(implode(', ', wp_list_pluck($publishers, 'name'))) . '</p>';
            elseif (in_array($field, ['format','language'], true)) { $v=(string)get_post_meta($id,'_tomevexa_'.$field,true); if($v!=='') echo '<p><strong>' . esc_html($field==='format'?__('Formato:','tomevexa-book-catalog'):__('Lingua:','tomevexa-book-catalog')) . '</strong> ' . esc_html($v) . '</p>'; }
            elseif ($field === 'isbn') { $v=(string)(get_post_meta($id,'_tomevexa_isbn_13',true)?:get_post_meta($id,'_tomevexa_isbn_10',true)); if($v!=='') echo '<p><strong>ISBN:</strong> ' . esc_html($v) . '</p>'; }
            elseif ($field === 'excerpt' && has_excerpt($id)) echo '<div class="tomevexa-card__excerpt">' . wp_kses_post(wpautop(wp_trim_words(get_the_excerpt($id), 30))) . '</div>';
            elseif ($field === 'buttons') { echo wp_kses_post($this->amazon->button($id)); echo wp_kses_post($this->ibs->button($id)); }
        }
        if ($bodyOpen) echo '</div>';
        echo '</article>';
        return (string) ob_get_clean();
    }

    private function parseFields(string $v): array { return array_values(array_unique(array_intersect(self::FIELDS,array_map('sanitize_key',preg_split('/[\s,;|]+/',$v,-1,PREG_SPLIT_NO_EMPTY)?:[])))); }
    private function fieldLabels(): array { return ['publisher'=>__('editore','tomevexa-book-catalog'),'author'=>__('autore','tomevexa-book-catalog'),'isbn'=>__('ISBN','tomevexa-book-catalog'),'language'=>__('lingua','tomevexa-book-catalog'),'genre'=>__('genere','tomevexa-book-catalog'),'format'=>__('formato','tomevexa-book-catalog')]; }
    private function sortLabels(): array { return ['date_desc'=>__('Più recenti','tomevexa-book-catalog'),'date_asc'=>__('Più vecchi','tomevexa-book-catalog'),'title_asc'=>__('Titolo A–Z','tomevexa-book-catalog'),'title_desc'=>__('Titolo Z–A','tomevexa-book-catalog'),'modified_desc'=>__('Ultimo aggiornamento','tomevexa-book-catalog')]; }
    private function isTruthy(string $v): bool { return in_array(strtolower(trim($v)),['1','yes','true','si','sì'],true); }
}
