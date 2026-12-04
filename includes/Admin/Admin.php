<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Admin;
use Tomevexa\BookCatalog\API\AmazonCreators;
use Tomevexa\BookCatalog\API\PublicBooks;
use Tomevexa\BookCatalog\Affiliate\Amazon;
use Tomevexa\BookCatalog\Books\Repository;
use Tomevexa\BookCatalog\Books\LegacyImporter;
use Tomevexa\BookCatalog\Books\ImportQueue;
use Tomevexa\BookCatalog\Books\CoverManager;
use Tomevexa\BookCatalog\Config;
use Tomevexa\BookCatalog\Cron\NewReleases;
use Tomevexa\BookCatalog\Shortcodes\Registry;
defined('ABSPATH') || exit;

final class Admin
{
    public function __construct(private Config $config, private AmazonCreators $api, private PublicBooks $publicBooks, private Repository $repository, private NewReleases $newReleases, private LegacyImporter $legacyImporter, private ImportQueue $importQueue, private CoverManager $coverManager) {}
    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_init', [$this, 'settings']);
        add_action('admin_post_tomevexa_test_amazon_api', [$this, 'testAmazonApi']);
        add_action('admin_post_tomevexa_test_google_books', [$this, 'testGoogleBooks']);
        add_action('admin_post_tomevexa_update_book', [$this, 'updateBook']);
        add_action('admin_post_tomevexa_generate_ai_cover', [$this, 'generateAiCover']);
        add_action('admin_post_tomevexa_update_all_books', [$this, 'updateAllBooks']);
        add_action('admin_post_tomevexa_import_external', [$this, 'importExternal']);
        add_action('admin_post_tomevexa_import_legacy', [$this, 'importLegacy']);
        add_action('admin_post_tomevexa_amazon_batch_import', [$this, 'amazonBatchImport']);
        add_action('wp_ajax_tomevexa_import_job_status', [$this, 'importJobStatus']);
        add_action('admin_post_tomevexa_run_new_releases', [$this, 'runNewReleases']);
        add_action('admin_post_tomevexa_delete_books_bulk', [$this, 'deleteBooksBulk']);
        add_filter('post_row_actions', [$this, 'bookRowActions'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'adminAssets']);
        add_action('admin_notices', [$this, 'aiCoverNotice']);
    }
    public function aiCoverNotice(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status displayed after a nonce-protected action.
        $status = sanitize_key(wp_unslash($_GET['tomevexa_ai_cover'] ?? ''));
        if ($status === '') return;
        if ($status === 'success') {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Copertina generata tramite IA e salvata nella cartella dedicata di Tomevexa.', 'tomevexa-book-catalog') . '</p></div>';
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only message displayed after a nonce-protected action.
        $message = sanitize_text_field(wp_unslash($_GET['message'] ?? __('Generazione della copertina IA non riuscita.', 'tomevexa-book-catalog')));
        echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($message) . '</p></div>';
    }

    public function menu(): void
    {
        add_submenu_page('edit.php?post_type=tomevexa_book', __('Importa libro', 'tomevexa-book-catalog'), __('Importa libro', 'tomevexa-book-catalog'), 'edit_posts', 'tomevexa-import', [$this, 'importPage']);
        add_submenu_page('edit.php?post_type=tomevexa_book', __('Importazione multipla', 'tomevexa-book-catalog'), __('Importazione multipla', 'tomevexa-book-catalog'), 'edit_posts', 'tomevexa-amazon-importer', [$this, 'amazonImporterPage']);
        add_submenu_page('edit.php?post_type=tomevexa_book', __('Aggiornamento manuale', 'tomevexa-book-catalog'), __('Aggiorna libri', 'tomevexa-book-catalog'), 'edit_posts', 'tomevexa-manual-update', [$this, 'manualUpdatePage']);
        add_submenu_page('edit.php?post_type=tomevexa_book', __('Affiliazione Amazon', 'tomevexa-book-catalog'), __('Affiliazione Amazon', 'tomevexa-book-catalog'), 'manage_options', 'tomevexa-amazon', [$this, 'amazonSettingsPage']);
        add_submenu_page('edit.php?post_type=tomevexa_book', __('Eliminazione massiva libri', 'tomevexa-book-catalog'), __('Elimina libri', 'tomevexa-book-catalog'), 'manage_options', 'tomevexa-delete-books', [$this, 'deleteBooksPage']);
        add_submenu_page('edit.php?post_type=tomevexa_book', __('Shortcode Tomevexa Book Catalog', 'tomevexa-book-catalog'), __('Shortcode', 'tomevexa-book-catalog'), 'edit_posts', 'tomevexa-shortcodes', [$this, 'shortcodesPage']);
        add_submenu_page('edit.php?post_type=tomevexa_book', __('Diagnostica Tomevexa Book Catalog', 'tomevexa-book-catalog'), __('Diagnostica', 'tomevexa-book-catalog'), 'manage_options', 'tomevexa-diagnostics', [$this, 'diagnosticsPage']);
        add_submenu_page('edit.php?post_type=tomevexa_book', __('Impostazioni Tomevexa Book Catalog', 'tomevexa-book-catalog'), __('Impostazioni', 'tomevexa-book-catalog'), 'manage_options', 'tomevexa-settings', [$this, 'settingsPage']);
    }
    public function settings(): void
    {
        register_setting('tomevexa_settings_group', Config::OPTION_NAME, ['sanitize_callback' => [$this, 'sanitize'], 'default' => Config::defaults()]);
    }
    public function sanitize(mixed $input): array
    {
        $input = is_array($input) ? $input : [];
        $current = wp_parse_args((array) get_option(Config::OPTION_NAME, []), Config::defaults());
        $result = $current;

        if (array_key_exists('amazon_client_id', $input)) $result['amazon_client_id'] = trim((string) wp_unslash($input['amazon_client_id']));
        if (array_key_exists('amazon_client_secret', $input)) $result['amazon_client_secret'] = trim((string) wp_unslash($input['amazon_client_secret']));
        if (array_key_exists('amazon_credential_version', $input)) { $version = sanitize_text_field($input['amazon_credential_version']); $result['amazon_credential_version'] = in_array($version, ['2.2','3.2'], true) ? $version : '3.2'; }
        if (array_key_exists('google_books_enabled', $input)) $result['google_books_enabled'] = !empty($input['google_books_enabled']);
        if (array_key_exists('google_books_api_key', $input)) $result['google_books_api_key'] = trim((string) wp_unslash($input['google_books_api_key']));
        if (array_key_exists('default_book_source', $input)) { $v=sanitize_key((string)$input['default_book_source']); $result['default_book_source']=in_array($v,['open_library','google_books','amazon','isbn_fallback'],true)?$v:'open_library'; }
        if (array_key_exists('api_timeout', $input)) $result['api_timeout'] = max(5, min(60, absint($input['api_timeout'])));
        if (array_key_exists('cache_enabled', $input)) $result['cache_enabled'] = !empty($input['cache_enabled']);
        if (array_key_exists('cache_ttl', $input)) $result['cache_ttl'] = max(300, absint($input['cache_ttl']));
        if (array_key_exists('overwrite_existing', $input)) $result['overwrite_existing'] = !empty($input['overwrite_existing']);
        if (array_key_exists('books_per_page', $input)) $result['books_per_page'] = max(1, min(50, absint($input['books_per_page'])));
        if (array_key_exists('placement_method', $input)) {
            $method = sanitize_key((string) $input['placement_method']);
            $result['placement_method'] = in_array($method, ['shortcode', 'permalink'], true) ? $method : 'shortcode';
        }
        if (array_key_exists('catalog_page_permalink', $input)) {
            $result['catalog_page_permalink'] = esc_url_raw(trim((string) $input['catalog_page_permalink']));
        }
        if (array_key_exists('catalog_page_id', $input)) $result['catalog_page_id'] = absint($input['catalog_page_id']);
        if (array_key_exists('search_fields', $input)) {
            $allowed = ['publisher','author','isbn','language','genre','format'];
            $fields = is_array($input['search_fields']) ? array_map('sanitize_key', $input['search_fields']) : [];
            $result['search_fields'] = array_values(array_unique(array_intersect($allowed, $fields)));
            if (!$result['search_fields']) $result['search_fields'] = ['author'];
        }
        $result['catalog_ajax'] = !empty($input['catalog_ajax']);
        if (array_key_exists('catalog_layout', $input)) { $v=sanitize_key((string)$input['catalog_layout']); $result['catalog_layout']=in_array($v,['grid','list'],true)?$v:'grid'; }
        if (array_key_exists('catalog_columns', $input)) $result['catalog_columns']=max(2,min(6,absint($input['catalog_columns'])));
        if (array_key_exists('catalog_sort', $input)) { $v=sanitize_key((string)$input['catalog_sort']); $result['catalog_sort']=in_array($v,['date_desc','date_asc','title_asc','title_desc','modified_desc'],true)?$v:'date_desc'; }
        if (array_key_exists('catalog_card_fields', $input)) { $allowed=['cover','title','author','publisher','format','language','isbn','excerpt','buttons']; $v=is_array($input['catalog_card_fields'])?array_map('sanitize_key',$input['catalog_card_fields']):[]; $result['catalog_card_fields']=array_values(array_unique(array_intersect($allowed,$v))); if(!$result['catalog_card_fields'])$result['catalog_card_fields']=['cover','title','author']; }
        if (array_key_exists('single_book_fields', $input)) { $allowed=['cover','title','author','publisher','format','language','isbn','excerpt','buttons']; $v=is_array($input['single_book_fields'])?array_map('sanitize_key',$input['single_book_fields']):[]; $result['single_book_fields']=array_values(array_unique(array_intersect($allowed,$v))); if(!$result['single_book_fields'])$result['single_book_fields']=['cover','title','author','excerpt']; }
        if (array_key_exists('amazon_enabled', $input)) $result['amazon_enabled'] = !empty($input['amazon_enabled']);
        if (array_key_exists('amazon_tracking_id', $input)) {
            $result['amazon_tracking_id'] = (string) preg_replace('/[^A-Za-z0-9_-]/', '', sanitize_text_field($input['amazon_tracking_id']));
        }
        if (array_key_exists('amazon_marketplace', $input)) {
            $marketplace = (string) $input['amazon_marketplace'];
            $result['amazon_marketplace'] = in_array($marketplace, Amazon::marketplaces(), true) ? $marketplace : 'www.amazon.it';
        }
        if (array_key_exists('amazon_button_label', $input)) $result['amazon_button_label'] = sanitize_text_field($input['amazon_button_label']);
        if (array_key_exists('new_releases_enabled', $input)) $result['new_releases_enabled'] = !empty($input['new_releases_enabled']);
        if (array_key_exists('new_releases_query', $input)) $result['new_releases_query'] = sanitize_text_field($input['new_releases_query']);
        if (array_key_exists('new_releases_limit', $input)) $result['new_releases_limit'] = max(1, min(40, absint($input['new_releases_limit'])));
        if (array_key_exists('new_releases_language', $input)) $result['new_releases_language'] = sanitize_key($input['new_releases_language']);
        if (array_key_exists('debug', $input)) $result['debug'] = !empty($input['debug']);

        return $result;
    }
    public function settingsPage(): void
    {
        if (!current_user_can('manage_options')) return;
        $s = wp_parse_args((array) get_option(Config::OPTION_NAME, []), Config::defaults());
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
        $apiStatus = sanitize_key(wp_unslash($_GET['tomevexa_api_status'] ?? ''));
        if ($apiStatus === 'success') {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
            echo '<div class="notice notice-success is-dismissible" role="status" aria-live="polite"><p>' . esc_html(sanitize_text_field(wp_unslash($_GET['message'] ?? __('Connessione ad Amazon Creators API riuscita.', 'tomevexa-book-catalog')))) . '</p></div>';
        } elseif ($apiStatus === 'error') {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
            echo '<div class="notice notice-error is-dismissible" role="alert"><p>' . esc_html(sanitize_text_field(wp_unslash($_GET['message'] ?? __('Verifica Amazon Creators API non riuscita.', 'tomevexa-book-catalog')))) . '</p></div>';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
        $manualStatus = sanitize_key(wp_unslash($_GET['tomevexa_manual_import_status'] ?? ''));
        if ($manualStatus === 'success') {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
            echo '<div class="notice notice-success is-dismissible" role="status" aria-live="polite"><p>' . esc_html(sanitize_text_field(wp_unslash($_GET['message'] ?? __('Importazione manuale completata.', 'tomevexa-book-catalog')))) . '</p></div>';
        }
        echo '<div class="wrap"><h1>' . esc_html__('Tomevexa Book Catalog — Impostazioni', 'tomevexa-book-catalog') . '</h1><form method="post" action="options.php">'; settings_fields('tomevexa_settings_group');
        echo '<table class="form-table"><tbody>';
        $this->input('amazon_client_id', __('Amazon Client ID', 'tomevexa-book-catalog'), (string) $s['amazon_client_id']);
        $this->input('amazon_client_secret', __('Amazon Client Secret', 'tomevexa-book-catalog'), (string) $s['amazon_client_secret'], 'password');
        $this->select('amazon_credential_version', __('Versione credenziali Amazon', 'tomevexa-book-catalog'), (string) $s['amazon_credential_version'], ['3.2','2.2']);
        echo '<tr><th>' . esc_html__('Verifica collegamento', 'tomevexa-book-catalog') . '</th><td>';
        echo '<p class="description">' . esc_html__('Salva prima le impostazioni, quindi verifica le credenziali Amazon Creators API.', 'tomevexa-book-catalog') . '</p>';
        echo '<button type="submit" class="button button-secondary" form="tomevexa-test-amazon-api">' . esc_html__('Verifica Amazon API', 'tomevexa-book-catalog') . '</button>';
        echo '</td></tr>';
        echo '<tr><th colspan="2"><h2>' . esc_html__('Fonti bibliografiche', 'tomevexa-book-catalog') . '</h2><p class="description">' . esc_html__('Scegli quale servizio usare come fonte predefinita per importare e aggiornare i libri. Google Books non ha più priorità automatica.', 'tomevexa-book-catalog') . '</p></th></tr>';
        echo '<tr><th colspan="2"><h2>' . esc_html__('Copertine e Intelligenza Artificiale', 'tomevexa-book-catalog') . '</h2><p class="description">' . esc_html__('Le nuove copertine vengono archiviate in uploads/tomevexa-book-covers. Su WordPress 7.0 o successivo, con un provider di generazione immagini configurato in Impostazioni → Connectors, nell’elenco Libri compare l’azione “Genera copertina IA”. La copertina generata è un’illustrazione originale di catalogo e non una copia della copertina commerciale.', 'tomevexa-book-catalog') . '</p></th></tr>';
        $this->selectLabels('default_book_source', __('Fonte predefinita dei libri', 'tomevexa-book-catalog'), (string)($s['default_book_source'] ?? 'open_library'), ['open_library'=>__('Open Library','tomevexa-book-catalog'),'google_books'=>__('Google Books','tomevexa-book-catalog'),'isbn_fallback'=>__('ISBN verificato (Google Books / Open Library)','tomevexa-book-catalog'),'amazon'=>__('Amazon Creators API','tomevexa-book-catalog')]);
        echo '<tr><th colspan="2"><h3>' . esc_html__('Google Books API', 'tomevexa-book-catalog') . '</h3><p class="description">' . esc_html__('Opzionale. Attivala solo se vuoi rendere Google Books disponibile come fonte selezionabile.', 'tomevexa-book-catalog') . '</p></th></tr>';
        $this->checkbox('google_books_enabled', __('Abilita Google Books API', 'tomevexa-book-catalog'), !empty($s['google_books_enabled']));
        $this->input('google_books_api_key', __('Chiave API Google Books', 'tomevexa-book-catalog'), (string) $s['google_books_api_key'], 'password');
        echo '<tr><th>' . esc_html__('Verifica collegamento Google', 'tomevexa-book-catalog') . '</th><td><p class="description">' . esc_html__('Salva prima le impostazioni, quindi verifica l’accesso a Google Books.', 'tomevexa-book-catalog') . '</p><button type="submit" class="button button-secondary" form="tomevexa-test-google-books">' . esc_html__('Verifica Google Books API', 'tomevexa-book-catalog') . '</button></td></tr>';
        echo '<tr><th colspan="2"><h3>' . esc_html__('Tavily (arricchimento opzionale)', 'tomevexa-book-catalog') . '</h3><p class="description">' . esc_html__('Tavily può completare dati mancanti, come il numero di pagine, dopo una risposta bibliografica. La chiave non viene salvata nel database: definisci TOMEVEXA_TAVILY_API_KEY e TOMEVEXA_TAVILY_ENABLED in wp-config.php.', 'tomevexa-book-catalog') . '</p></th></tr>';
        echo '<tr><th>' . esc_html__('Stato Tavily', 'tomevexa-book-catalog') . '</th><td><strong>' . esc_html($this->config->tavilyConfigured() ? __('Configurato', 'tomevexa-book-catalog') : __('Non configurato', 'tomevexa-book-catalog')) . '</strong></td></tr>';
        $this->input('api_timeout', __('Timeout API (secondi)', 'tomevexa-book-catalog'), (string) $s['api_timeout'], 'number');
        $this->input('cache_ttl', __('Durata cache (secondi)', 'tomevexa-book-catalog'), (string) $s['cache_ttl'], 'number');
        $this->input('books_per_page', __('Libri per pagina', 'tomevexa-book-catalog'), (string) $s['books_per_page'], 'number');
        echo '<tr><th colspan="2"><h2>' . esc_html__('Posizionamento annunci', 'tomevexa-book-catalog') . '</h2><p class="description">' . esc_html__('Scegli se inserire il catalogo manualmente con lo shortcode oppure mostrarlo automaticamente in una pagina specifica.', 'tomevexa-book-catalog') . '</p></th></tr>';
        $this->selectLabels('placement_method', __('Modalità di posizionamento', 'tomevexa-book-catalog'), (string) $s['placement_method'], [
            'shortcode' => __('Shortcode manuale', 'tomevexa-book-catalog'),
            'permalink' => __('Pagina WordPress configurata', 'tomevexa-book-catalog'),
        ]);
        echo '<tr><th><label for="tomevexa_catalog_page_id">' . esc_html__('Pagina del catalogo', 'tomevexa-book-catalog') . '</label></th><td>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() is sanitized with wp_kses() before output.
        $pageDropdown = wp_dropdown_pages(['name'=>Config::OPTION_NAME . '[catalog_page_id]','id'=>'tomevexa_catalog_page_id','selected'=>absint($s['catalog_page_id'] ?? 0),'show_option_none'=>__('— Seleziona una pagina —', 'tomevexa-book-catalog'),'option_none_value'=>'0','echo'=>false]);
        echo wp_kses($pageDropdown, ['select'=>['name'=>true,'id'=>true,'class'=>true],'option'=>['value'=>true,'selected'=>true]]);
        echo '<p class="description">' . esc_html__('Nella modalità pagina configurata, il modulo di ricerca e il catalogo vengono aggiunti automaticamente alla pagina scelta.', 'tomevexa-book-catalog') . '</p></td></tr>';
        echo '<tr><th><label for="tomevexa_catalog_page_permalink">' . esc_html__('URL del catalogo (modificabile)', 'tomevexa-book-catalog') . '</label></th><td>';
        echo '<input class="regular-text code" type="url" id="tomevexa_catalog_page_permalink" name="' . esc_attr(Config::OPTION_NAME) . '[catalog_page_permalink]" value="' . esc_attr((string) $s['catalog_page_permalink']) . '" placeholder="https://esempio.it/catalogo/">';
        echo '<p class="description">' . esc_html__('Spazio libero gestito dall’amministratore. Nessun indirizzo esterno viene imposto dal plugin; è usato solo quando non è selezionata una pagina WordPress.', 'tomevexa-book-catalog') . '</p></td></tr>';
        $searchLabels = ['author'=>__('Autore','tomevexa-book-catalog'),'publisher'=>__('Editore','tomevexa-book-catalog'),'genre'=>__('Genere','tomevexa-book-catalog'),'isbn'=>__('ISBN','tomevexa-book-catalog'),'language'=>__('Lingua','tomevexa-book-catalog'),'format'=>__('Formato','tomevexa-book-catalog')];
        $selectedFields = is_array($s['search_fields'] ?? null) ? $s['search_fields'] : [];
        echo '<tr><th>' . esc_html__('Criteri di ricerca', 'tomevexa-book-catalog') . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__('Criteri disponibili nel catalogo', 'tomevexa-book-catalog') . '</legend>';
        foreach ($searchLabels as $field => $label) echo '<label style="display:inline-block;margin:0 18px 8px 0"><input type="checkbox" name="' . esc_attr(Config::OPTION_NAME) . '[search_fields][]" value="' . esc_attr($field) . '" ' . checked(in_array($field, $selectedFields, true), true, false) . '> ' . esc_html($label) . '</label>';
        echo '<p class="description">' . esc_html__('Determina i campi mostrati nella pagina scelta. Più criteri compilati vengono combinati tra loro.', 'tomevexa-book-catalog') . '</p></fieldset></td></tr>';
        echo '<tr><th colspan="2"><h2>' . esc_html__('Aspetto e comportamento del catalogo', 'tomevexa-book-catalog') . '</h2></th></tr>';
        $this->checkbox('catalog_ajax', __('Ricerca e paginazione AJAX', 'tomevexa-book-catalog'), !empty($s['catalog_ajax']));
        $this->selectLabels('catalog_layout', __('Layout', 'tomevexa-book-catalog'), (string)($s['catalog_layout'] ?? 'grid'), ['grid'=>__('Griglia','tomevexa-book-catalog'),'list'=>__('Lista','tomevexa-book-catalog')]);
        $this->input('catalog_columns', __('Colonne della griglia', 'tomevexa-book-catalog'), (string)($s['catalog_columns'] ?? 4), 'number');
        $this->selectLabels('catalog_sort', __('Ordinamento predefinito', 'tomevexa-book-catalog'), (string)($s['catalog_sort'] ?? 'date_desc'), ['date_desc'=>__('Più recenti','tomevexa-book-catalog'),'date_asc'=>__('Più vecchi','tomevexa-book-catalog'),'title_asc'=>__('Titolo A–Z','tomevexa-book-catalog'),'title_desc'=>__('Titolo Z–A','tomevexa-book-catalog'),'modified_desc'=>__('Ultimo aggiornamento','tomevexa-book-catalog')]);
        $cardLabels=['cover'=>__('Copertina','tomevexa-book-catalog'),'title'=>__('Titolo','tomevexa-book-catalog'),'author'=>__('Autore','tomevexa-book-catalog'),'publisher'=>__('Editore','tomevexa-book-catalog'),'format'=>__('Formato','tomevexa-book-catalog'),'language'=>__('Lingua','tomevexa-book-catalog'),'isbn'=>__('ISBN','tomevexa-book-catalog'),'excerpt'=>__('Estratto','tomevexa-book-catalog'),'buttons'=>__('Pulsanti di acquisto','tomevexa-book-catalog')];
        $cardSelected=is_array($s['catalog_card_fields'] ?? null)?$s['catalog_card_fields']:[];
        echo '<tr><th>' . esc_html__('Builder scheda catalogo', 'tomevexa-book-catalog') . '</th><td>';
        $this->sortableFields('catalog_card_fields', $cardLabels, $cardSelected);
        echo '<p class="description">' . esc_html__('Trascina i campi per stabilire l’ordine. Deseleziona quelli da nascondere. Gli shortcode possono sovrascrivere questa configurazione.', 'tomevexa-book-catalog') . '</p></td></tr>';
        $singleSelected=is_array($s['single_book_fields'] ?? null)?$s['single_book_fields']:[];
        echo '<tr><th>' . esc_html__('Builder scheda singolo libro', 'tomevexa-book-catalog') . '</th><td>';
        $this->sortableFields('single_book_fields', $cardLabels, $singleSelected);
        echo '<p class="description">' . esc_html__('Ordine predefinito usato dallo shortcode [tomevexa-book-catalog_libro].', 'tomevexa-book-catalog') . '</p></td></tr>';
        echo '<tr><th>' . esc_html__('Shortcode disponibili', 'tomevexa-book-catalog') . '</th><td><p><code>[tomevexa-book-catalog_catalogo]</code></p><p class="description">' . esc_html__('Usa i criteri selezionati qui sopra. Puoi sovrascriverli: [tomevexa-book-catalog_catalogo campi="author,genre,isbn" per_page="12"]', 'tomevexa-book-catalog') . '</p><p><code>[tomevexa-book-catalog]</code></p><p class="description">' . esc_html__('Mostra il catalogo senza modulo. Supporta author, publisher, genre, isbn, language, format e per_page.', 'tomevexa-book-catalog') . '</p></td></tr>';
        echo '<tr><th colspan="2"><h2>' . esc_html__('Affiliazione Amazon', 'tomevexa-book-catalog') . '</h2><p class="description">' . esc_html__('Il tracking ID viene aggiunto ai link Amazon. Esempio: nomesito-21.', 'tomevexa-book-catalog') . '</p></th></tr>';
        $this->checkbox('amazon_enabled', __('Mostra il pulsante Amazon', 'tomevexa-book-catalog'), !empty($s['amazon_enabled']));
        echo '<tr><th><label for="tomevexa_amazon_tracking_id">' . esc_html__('Tracking ID Amazon Associates', 'tomevexa-book-catalog') . '</label></th><td>';
        echo '<input class="regular-text code" type="text" id="tomevexa_amazon_tracking_id" name="' . esc_attr(Config::OPTION_NAME) . '[amazon_tracking_id]" value="' . esc_attr((string) $s['amazon_tracking_id']) . '" placeholder="nomesito-21" autocomplete="off">';
        echo '<p class="description">' . esc_html__('Inserisci il Tracking ID/Partner Tag assegnato da Amazon Associates. Verrà usato sia nelle richieste Amazon Creators API sia in tutti i link di acquisto Amazon generati dal plugin.', 'tomevexa-book-catalog') . '</p></td></tr>';
        $this->select('amazon_marketplace', __('Marketplace Amazon', 'tomevexa-book-catalog'), (string) $s['amazon_marketplace'], Amazon::marketplaces());
        $this->input('amazon_button_label', __('Testo del pulsante', 'tomevexa-book-catalog'), (string) $s['amazon_button_label']);
        echo '<tr><th colspan="2"><h2>' . esc_html__('Importazione automatica Amazon', 'tomevexa-book-catalog') . '</h2><p class="description">' . esc_html__('WP-Cron importa e aggiorna i libri da Amazon ogni giorno alle 00:00 e alle 12:00, nel fuso orario configurato in WordPress.', 'tomevexa-book-catalog') . '</p></th></tr>';
        $this->checkbox('new_releases_enabled', __('Importa automaticamente alle 00:00 e alle 12:00', 'tomevexa-book-catalog'), !empty($s['new_releases_enabled']));
        $this->input('new_releases_query', __('Query Amazon', 'tomevexa-book-catalog'), (string) $s['new_releases_query']);
        $this->input('new_releases_limit', __('Numero massimo di libri per esecuzione', 'tomevexa-book-catalog'), (string) $s['new_releases_limit'], 'number');
        $this->input('new_releases_language', __('Lingua', 'tomevexa-book-catalog'), (string) $s['new_releases_language']);
        echo '<tr><th>' . esc_html__('Importazione immediata', 'tomevexa-book-catalog') . '</th><td>';
        echo '<button type="submit" class="button button-secondary" form="tomevexa-run-new-releases">' . esc_html__('Importa adesso nuove uscite', 'tomevexa-book-catalog') . '</button>';
        echo '<p class="description">' . esc_html__('Avvia subito l’importazione da Amazon, anche fuori dagli orari automatici e anche se la pianificazione automatica è disattivata.', 'tomevexa-book-catalog') . '</p></td></tr>';
        $lastRun = get_option(NewReleases::LAST_RUN_OPTION, []);
        if (is_array($lastRun) && !empty($lastRun['finished_at'])) {
            $errors = is_array($lastRun['errors'] ?? null) ? count($lastRun['errors']) : 0;
            /* translators: Placeholder values are supplied at runtime. */
            printf('<tr><th>%s</th><td>%s</td></tr>', esc_html__('Ultima esecuzione', 'tomevexa-book-catalog'), esc_html(sprintf(__('Data: %1$s — importati: %2$d, già presenti/aggiornati: %3$d, errori: %4$d', 'tomevexa-book-catalog'), esc_html((string) $lastRun['finished_at']), absint($lastRun['imported'] ?? 0), absint($lastRun['skipped'] ?? 0), $errors)));
        }
        $this->checkbox('cache_enabled', __('Abilita cache', 'tomevexa-book-catalog'), !empty($s['cache_enabled']));
        $this->checkbox('overwrite_existing', __('Aggiorna libri già esistenti', 'tomevexa-book-catalog'), !empty($s['overwrite_existing']));
        $this->checkbox('debug', __('Debug', 'tomevexa-book-catalog'), !empty($s['debug']));
        echo '</tbody></table>'; submit_button(); echo '</form>';
        echo '<form id="tomevexa-test-amazon-api" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tomevexa_test_amazon_api');
        echo '<input type="hidden" name="action" value="tomevexa_test_amazon_api"></form>';
        echo '<form id="tomevexa-test-google-books" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tomevexa_test_google_books');
        echo '<input type="hidden" name="action" value="tomevexa_test_google_books"></form>';
        echo '<form id="tomevexa-run-new-releases" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tomevexa_run_new_releases');
        echo '<input type="hidden" name="action" value="tomevexa_run_new_releases"></form></div>';
    }

    public function runNewReleases(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        check_admin_referer('tomevexa_run_new_releases');

        $this->newReleases->run('manual');
        $summary = get_option(NewReleases::LAST_RUN_OPTION, []);
        $message = __('Importazione manuale completata.', 'tomevexa-book-catalog');
        if (is_array($summary)) {
            $message = sprintf(
                /* translators: Placeholder values are supplied at runtime. */
                __('Importazione manuale completata: %1$d nuovi, %2$d aggiornati, %3$d già presenti, %4$d errori.', 'tomevexa-book-catalog'),
                absint($summary['imported'] ?? 0),
                absint($summary['updated'] ?? 0),
                absint($summary['skipped'] ?? 0),
                is_array($summary['errors'] ?? null) ? count($summary['errors']) : 0
            );
        }

        wp_safe_redirect(add_query_arg([
            'post_type' => 'tomevexa_book',
            'page' => 'tomevexa-settings',
            'tomevexa_manual_import_status' => 'success',
            'message' => $message,
        ], admin_url('edit.php')));
        exit;
    }

    public function testAmazonApi(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        check_admin_referer('tomevexa_test_amazon_api');
        $result = $this->api->testConnection();
        $args = ['post_type' => 'tomevexa_book', 'page' => 'tomevexa-settings'];
        if (is_wp_error($result)) {
            $args['tomevexa_api_status'] = 'error';
            $args['message'] = $result->get_error_message();
        } else {
            $args['tomevexa_api_status'] = 'success';
            $args['message'] = (string) ($result['message'] ?? __('Connessione ad Amazon Creators API riuscita.', 'tomevexa-book-catalog'));
        }
        wp_safe_redirect(add_query_arg($args, admin_url('edit.php')));
        exit;
    }

    public function testGoogleBooks(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        check_admin_referer('tomevexa_test_google_books');
        $result = $this->publicBooks->testConnection();
        $args = ['post_type' => 'tomevexa_book', 'page' => 'tomevexa-settings'];
        if (is_wp_error($result)) {
            $args['tomevexa_api_status'] = 'error';
            $args['message'] = $result->get_error_message();
        } else {
            $args['tomevexa_api_status'] = 'success';
            $args['message'] = (string) ($result['message'] ?? __('Connessione a Google Books API riuscita.', 'tomevexa-book-catalog'));
        }
        wp_safe_redirect(add_query_arg($args, admin_url('edit.php')));
        exit;
    }

    public function manualUpdatePage(): void
    {
        if (!current_user_can('edit_posts')) return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
        $status = sanitize_key(wp_unslash($_GET['tomevexa_status'] ?? ''));
        if ($status === 'updated') {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status values originate from a nonce-protected admin action.
            $updated_count = absint(wp_unslash($_GET['updated'] ?? 0));
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status values originate from a nonce-protected admin action.
            $error_count = absint(wp_unslash($_GET['errors'] ?? 0));
            /* translators: 1: number of updated books, 2: number of errors. */
            $update_message = sprintf(__('Aggiornamento completato. Libri aggiornati: %1$d. Errori: %2$d.', 'tomevexa-book-catalog'), $updated_count, $error_count);
            printf('<div class="notice notice-success" role="status" aria-live="polite"><p>%s</p></div>', esc_html($update_message));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
            $bulkMessage = sanitize_text_field(wp_unslash($_GET['message'] ?? ''));
            if ($bulkMessage !== '') echo '<div class="notice notice-warning"><p><strong>' . esc_html__('Primo errore rilevato:', 'tomevexa-book-catalog') . '</strong> ' . esc_html($bulkMessage) . '</p></div>';
        } elseif ($status === 'error') {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
            echo '<div class="notice notice-error" role="alert"><p>' . esc_html(sanitize_text_field(wp_unslash($_GET['message'] ?? __('Errore durante l’aggiornamento.', 'tomevexa-book-catalog')))) . '</p></div>';
        }
        $count = (int) wp_count_posts('tomevexa_book')->publish;
        echo '<div class="wrap"><h1>' . esc_html__('Tomevexa Book Catalog — Aggiornamento manuale', 'tomevexa-book-catalog') . '</h1>';
        echo '<p>' . esc_html__('Aggiorna i dati bibliografici dei libri già presenti usando la fonte predefinita scelta nelle Impostazioni. URL personalizzati e altri campi locali non vengono rimossi.', 'tomevexa-book-catalog') . '</p>';
        echo '<p><strong>' . esc_html__('Libri pubblicati:', 'tomevexa-book-catalog') . '</strong> ' . esc_html((string) $count) . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tomevexa_update_all_books');
        echo '<input type="hidden" name="action" value="tomevexa_update_all_books">';
        $confirmMessage = esc_js(__('Aggiornare tutti i libri del catalogo?', 'tomevexa-book-catalog'));
        submit_button(__('Aggiorna tutti i libri ora', 'tomevexa-book-catalog'), 'primary', 'submit', false, ['onclick' => "return confirm('{$confirmMessage}');"]);
        echo '</form><hr><p>' . wp_kses_post(__('Per aggiornare un solo titolo usa il collegamento <strong>Aggiorna da fonte configurata</strong> nell’elenco Libri oppure il pulsante nella schermata di modifica.', 'tomevexa-book-catalog')) . '</p></div>';
    }

    public function bookRowActions(array $actions, \WP_Post $post): array
    {
        if ($post->post_type !== 'tomevexa_book' || !current_user_can('edit_post', $post->ID)) return $actions;
        $url = wp_nonce_url(add_query_arg(['action' => 'tomevexa_update_book', 'post_id' => $post->ID], admin_url('admin-post.php')), 'tomevexa_update_book_' . $post->ID);
        $actions['tomevexa_update'] = '<a href="' . esc_url($url) . '">' . esc_html__('Aggiorna da fonte configurata', 'tomevexa-book-catalog') . '</a>';
        if ($this->coverManager->canGenerateWithAi()) {
            $aiUrl = wp_nonce_url(add_query_arg(['action' => 'tomevexa_generate_ai_cover', 'post_id' => $post->ID], admin_url('admin-post.php')), 'tomevexa_generate_ai_cover_' . $post->ID);
            $actions['tomevexa_ai_cover'] = '<a href="' . esc_url($aiUrl) . '">' . esc_html__('Genera copertina IA', 'tomevexa-book-catalog') . '</a>';
        }
        return $actions;
    }


    public function generateAiCover(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The nonce is verified immediately below.
        $postId = absint(wp_unslash($_GET['post_id'] ?? 0));
        if (!$postId || !current_user_can('edit_post', $postId) || !current_user_can('upload_files')) {
            wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        }
        check_admin_referer('tomevexa_generate_ai_cover_' . $postId);
        $result = $this->coverManager->generateWithAi($postId);
        if (is_wp_error($result)) {
            wp_safe_redirect(add_query_arg(['post' => $postId, 'action' => 'edit', 'tomevexa_ai_cover' => 'error', 'message' => $result->get_error_message()], admin_url('post.php')));
            exit;
        }
        wp_safe_redirect(add_query_arg(['post' => $postId, 'action' => 'edit', 'tomevexa_ai_cover' => 'success'], admin_url('post.php')));
        exit;
    }

    public function updateBook(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
        $postId = absint(wp_unslash($_GET['post_id'] ?? 0));
        if (!$postId || !current_user_can('edit_post', $postId)) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        check_admin_referer('tomevexa_update_book_' . $postId);
        $result = $this->refreshPost($postId);
        if (is_wp_error($result)) {
            wp_safe_redirect(add_query_arg(['post_type'=>'tomevexa_book','page'=>'tomevexa-manual-update','tomevexa_status'=>'error','message'=>$result->get_error_message()], admin_url('edit.php'))); exit;
        }
        wp_safe_redirect(add_query_arg(['post'=>$postId,'action'=>'edit','tomevexa_updated'=>'1'], admin_url('post.php'))); exit;
    }

    public function updateAllBooks(): void
    {
        if (!current_user_can('edit_posts')) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        check_admin_referer('tomevexa_update_all_books');
        $ids = get_posts(['post_type'=>'tomevexa_book','post_status'=>'any','fields'=>'ids','posts_per_page'=>-1,'orderby'=>'ID','order'=>'ASC']);
        $updated = 0; $skipped = 0; $errors = 0; $firstError = '';
        foreach ($ids as $postId) {
            if (!current_user_can('edit_post', (int) $postId)) { $skipped++; continue; }
            $result = $this->refreshPost((int) $postId);
            if (is_wp_error($result)) {
                $errors++;
                if ($firstError === '') $firstError = $result->get_error_message();
            } else {
                $updated++;
            }
        }
        $redirect = ['post_type'=>'tomevexa_book','page'=>'tomevexa-manual-update','tomevexa_status'=>'updated','updated'=>$updated,'skipped'=>$skipped,'errors'=>$errors];
        if ($firstError !== '') $redirect['message'] = $firstError;
        wp_safe_redirect(add_query_arg($redirect, admin_url('edit.php'))); exit;
    }

    private function refreshPost(int $postId): int|\WP_Error
    {
        $isbn = (string) get_post_meta($postId, '_tomevexa_isbn_13', true);
        if ($isbn === '') $isbn = (string) get_post_meta($postId, '_tomevexa_isbn_10', true);
        $amazonAsin = (string) get_post_meta($postId, '_tomevexa_amazon_asin', true);
        $source = $this->config->defaultBookSource();
        if ($source === 'amazon') {
            if ($amazonAsin !== '') $book = $this->api->findByAsin($amazonAsin);
            elseif ($isbn !== '') $book = $this->api->findByIsbn($isbn);
            else return new \WP_Error('missing_identifier', __('Il libro non dispone di ISBN o ASIN Amazon.', 'tomevexa-book-catalog'));
        } elseif ($isbn !== '') {
            $book = $this->publicBooks->find($isbn, $source);
        } else return new \WP_Error('missing_identifier', __('La fonte selezionata richiede un ISBN per aggiornare questo libro.', 'tomevexa-book-catalog'));
        if (is_wp_error($book)) return $book;
        return $this->repository->updatePost($postId, $book);
    }

    public function amazonSettingsPage(): void
    {
        if (!current_user_can('manage_options')) return;
        $s = wp_parse_args((array) get_option(Config::OPTION_NAME, []), Config::defaults());
        echo '<div class="wrap"><h1>' . esc_html__('Tomevexa Book Catalog — Affiliazione Amazon', 'tomevexa-book-catalog') . '</h1>';
        echo '<p>' . wp_kses_post(__('Inserisci il Tracking ID fornito da Amazon Associates. Per Amazon Italia termina normalmente con <code>-21</code>, ad esempio <code>nomesito-21</code>.', 'tomevexa-book-catalog')) . '</p>';
        echo '<form method="post" action="options.php">';
        settings_fields('tomevexa_settings_group');
        echo '<table class="form-table"><tbody>';
        $this->checkbox('amazon_enabled', __('Mostra il pulsante Amazon', 'tomevexa-book-catalog'), !empty($s['amazon_enabled']));
        echo '<tr><th><label for="tomevexa_amazon_tracking_id">' . esc_html__('Tracking ID Amazon Associates', 'tomevexa-book-catalog') . '</label></th><td>';
        echo '<input class="regular-text code" type="text" id="tomevexa_amazon_tracking_id" name="' . esc_attr(Config::OPTION_NAME) . '[amazon_tracking_id]" value="' . esc_attr((string) $s['amazon_tracking_id']) . '" placeholder="nomesito-21" autocomplete="off">';
        echo '<p class="description">' . esc_html__('Inserisci il Tracking ID/Partner Tag assegnato da Amazon Associates. Verrà usato sia nelle richieste Amazon Creators API sia in tutti i link di acquisto Amazon generati dal plugin.', 'tomevexa-book-catalog') . '</p></td></tr>';
        echo '<tr><th></th><td><p class="description">' . wp_kses_post(__('Il valore viene aggiunto ai link con il parametro <code>tag</code>. Sono ammessi lettere, numeri, trattino e underscore.', 'tomevexa-book-catalog')) . '</p></td></tr>';
        $this->select('amazon_marketplace', __('Marketplace Amazon', 'tomevexa-book-catalog'), (string) $s['amazon_marketplace'], Amazon::marketplaces());
        $this->input('amazon_button_label', __('Testo del pulsante', 'tomevexa-book-catalog'), (string) $s['amazon_button_label']);
        echo '</tbody></table>';
        submit_button(__('Salva impostazioni Amazon', 'tomevexa-book-catalog'));
        echo '</form></div>';
    }

    public function importPage(): void
    {
        if (!current_user_can('edit_posts')) return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
        $status = sanitize_key(wp_unslash($_GET['tomevexa_status'] ?? ''));
        if ($status === 'success') {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status values originate from a nonce-protected admin action.
            $edit_link = esc_url(get_edit_post_link(absint(wp_unslash($_GET['post_id'] ?? 0))));
            /* translators: %s: URL of the imported book edit screen. */
            $success_message = sprintf(__('Libro importato correttamente. <a href="%s">Modifica il libro</a>.', 'tomevexa-book-catalog'), $edit_link);
            echo '<div class="notice notice-success" role="status" aria-live="polite"><p>' . wp_kses_post($success_message) . '</p></div>';
        }
        if ($status === 'legacy') {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status values originate from a nonce-protected admin action.
            $scanned_count = absint(wp_unslash($_GET['scanned'] ?? 0));
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status values originate from a nonce-protected admin action.
            $legacy_imported_count = absint(wp_unslash($_GET['imported'] ?? 0));
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status values originate from a nonce-protected admin action.
            $legacy_updated_count = absint(wp_unslash($_GET['updated'] ?? 0));
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status values originate from a nonce-protected admin action.
            $skipped_count = absint(wp_unslash($_GET['skipped'] ?? 0));
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status values originate from a nonce-protected admin action.
            $legacy_error_count = absint(wp_unslash($_GET['errors'] ?? 0));
            /* translators: 1: scanned items, 2: imported books, 3: updated books, 4: skipped items, 5: errors. */
            $legacy_message = sprintf(__('Migrazione completata: %1$d analizzati, %2$d importati, %3$d aggiornati, %4$d ignorati, %5$d errori.', 'tomevexa-book-catalog'), $scanned_count, $legacy_imported_count, $legacy_updated_count, $skipped_count, $legacy_error_count);
            echo '<div class="notice notice-success" role="status" aria-live="polite"><p>' . esc_html($legacy_message) . '</p></div>';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
        if ($status === 'error') echo '<div class="notice notice-error" role="alert"><p>' . esc_html(sanitize_text_field(wp_unslash($_GET['message'] ?? __('Errore durante l’importazione.', 'tomevexa-book-catalog')))) . '</p></div>';

        echo '<div class="wrap"><h1>' . esc_html__('Importazione libri', 'tomevexa-book-catalog') . '</h1>';
        echo '<h2>' . esc_html__('Importazione da fonte selezionata', 'tomevexa-book-catalog') . '</h2><p>' . esc_html__('Scegli la fonte bibliografica e inserisci ISBN, titolo o identificativo. La selezione iniziale segue la fonte predefinita configurata dall’amministratore.', 'tomevexa-book-catalog') . '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tomevexa_import_external');
        echo '<input type="hidden" name="action" value="tomevexa_import_external"><p><label for="tomevexa_book_source"><strong>' . esc_html__('Fonte', 'tomevexa-book-catalog') . '</strong></label><br><select id="tomevexa_book_source" name="source">';
        foreach (['open_library'=>__('Open Library','tomevexa-book-catalog'),'google_books'=>__('Google Books','tomevexa-book-catalog'),'isbn_fallback'=>__('ISBN verificato (Google Books / Open Library)','tomevexa-book-catalog'),'amazon'=>__('Amazon Creators API','tomevexa-book-catalog')] as $sourceKey=>$sourceLabel) echo '<option value="' . esc_attr($sourceKey) . '" ' . selected($this->config->defaultBookSource(), $sourceKey, false) . '>' . esc_html($sourceLabel) . '</option>';
        echo '</select></p><label for="tomevexa_book_identifier" class="screen-reader-text">' . esc_html__('ISBN, titolo o identificativo', 'tomevexa-book-catalog') . '</label><input class="large-text" style="max-width:620px" id="tomevexa_book_identifier" name="identifier" required autocomplete="off" placeholder="978… / Titolo e autore / ASIN"> ';
        submit_button(__('Importa libro', 'tomevexa-book-catalog'), 'primary', 'submit', false);
        echo '</form><hr>';

        echo '<h2>' . esc_html__('Amazon: ASIN o URL prodotto', 'tomevexa-book-catalog') . '</h2><p>' . esc_html__('Usa Amazon Creators API per importare tramite ASIN o indirizzo di una pagina prodotto Amazon.', 'tomevexa-book-catalog') . '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tomevexa_import_external');
        echo '<input type="hidden" name="action" value="tomevexa_import_external"><input type="hidden" name="source" value="amazon"><label for="tomevexa_amazon_identifier" class="screen-reader-text">' . esc_html__('ISBN, ASIN o URL Amazon', 'tomevexa-book-catalog') . '</label><input class="large-text" style="max-width:620px" id="tomevexa_amazon_identifier" name="identifier" required autocomplete="off" placeholder="978… / B0… / https://www.amazon.it/dp/…"> ';
        submit_button(__('Importa da Amazon', 'tomevexa-book-catalog'), 'primary', 'submit', false);
        echo '</form><hr>';


        echo '<h2>' . esc_html__('Migra libri creati da altri plugin', 'tomevexa-book-catalog') . '</h2><p>' . esc_html__('Analizza articoli, pagine e custom post type esistenti. Vengono importati solo i contenuti con segnali bibliografici affidabili: ISBN, ASIN oppure link di acquisto Amazon. I duplicati vengono uniti per ISBN e ASIN.', 'tomevexa-book-catalog') . '</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tomevexa_import_legacy');
        echo '<input type="hidden" name="action" value="tomevexa_import_legacy"><label for="tomevexa_legacy_limit">' . esc_html__('Numero massimo di contenuti da analizzare:', 'tomevexa-book-catalog') . '</label> <input type="number" min="1" max="2000" value="500" id="tomevexa_legacy_limit" name="limit"> ';
        $confirm = esc_js(__('Avviare la migrazione dei libri già presenti nel sito?', 'tomevexa-book-catalog'));
        submit_button(__('Avvia migrazione', 'tomevexa-book-catalog'), 'secondary', 'submit', false, ['onclick'=>"return confirm('{$confirm}');"]);
        echo '</form></div>';
    }

    public function amazonImporterPage(): void
    {
        if (!current_user_can('edit_posts')) return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
        $status = sanitize_key(wp_unslash($_GET['tomevexa_status'] ?? ''));
        if ($status === 'batch') {
            echo '<div class="notice notice-success" role="status"><p>' . esc_html(sprintf(
                /* translators: Placeholder values are supplied at runtime. */
                __('Importazione completata: %1$d elementi letti, %2$d importati, %3$d aggiornati, %4$d già presenti, %5$d errori.', 'tomevexa-book-catalog'),
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
                absint(wp_unslash($_GET['read'] ?? 0)), absint(wp_unslash($_GET['imported'] ?? 0)), absint(wp_unslash($_GET['updated'] ?? 0)), absint(wp_unslash($_GET['skipped'] ?? 0)), absint(wp_unslash($_GET['errors'] ?? 0))
            )) . '</p></div>';
            $details = get_transient('tomevexa_amazon_batch_' . get_current_user_id());
            delete_transient('tomevexa_amazon_batch_' . get_current_user_id());
            if (is_array($details) && $details) {
                echo '<details><summary>' . esc_html__('Dettagli operazione', 'tomevexa-book-catalog') . '</summary><ul>';
                foreach ($details as $detail) echo '<li>' . esc_html((string) $detail) . '</li>';
                echo '</ul></details>';
            }
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
        if ($status === 'error') echo '<div class="notice notice-error" role="alert"><p>' . esc_html(sanitize_text_field(wp_unslash($_GET['message'] ?? __('Errore durante l’importazione.', 'tomevexa-book-catalog')))) . '</p></div>';

        echo '<div class="wrap"><h1>' . esc_html__('Importazione multipla', 'tomevexa-book-catalog') . '</h1>';
        echo '<p>' . esc_html__('Incolla un elemento per riga: ISBN-10/13, titolo, ASIN oppure URL Amazon. ISBN e titoli usano la fonte bibliografica predefinita; ASIN e URL Amazon richiedono Amazon Creators API.', 'tomevexa-book-catalog') . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tomevexa_amazon_batch_import');
        echo '<input type="hidden" name="action" value="tomevexa_amazon_batch_import">';
        echo '<label for="tomevexa_amazon_items"><strong>' . esc_html__('Libri da importare', 'tomevexa-book-catalog') . '</strong></label><br>';
        echo '<textarea class="large-text code" rows="16" id="tomevexa_amazon_items" name="items" required placeholder="https://www.amazon.it/dp/B0...&#10;9788806225136&#10;B012345678&#10;Il nome della rosa"></textarea>';
        echo '<p><label><input type="checkbox" name="force_update" value="1"> ' . esc_html__('Aggiorna anche i libri già presenti', 'tomevexa-book-catalog') . '</label></p>';
        echo '<p class="description">' . esc_html__('Massimo 500 elementi per operazione. Per ISBN e titoli viene usata la fonte predefinita scelta nelle Impostazioni; ASIN e URL Amazon vengono risolti tramite Amazon Creators API.', 'tomevexa-book-catalog') . '</p>';
        submit_button(__('Avvia importazione in background', 'tomevexa-book-catalog'));
        echo '</form>';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
        $jobId = sanitize_text_field(wp_unslash($_GET['job'] ?? ''));
        if ($jobId !== '') {
            $nonce = wp_create_nonce('tomevexa_import_job_status');
            echo '<div id="tomevexa-job-panel" class="notice notice-info tomevexa-job-panel" data-job="' . esc_attr($jobId) . '" data-nonce="' . esc_attr($nonce) . '" data-ajax="' . esc_url(admin_url('admin-ajax.php')) . '"><p><strong>' . esc_html__('Importazione in corso…', 'tomevexa-book-catalog') . '</strong></p><progress id="tomevexa-job-progress" max="100" value="0"></progress><p id="tomevexa-job-stats"></p><ol id="tomevexa-job-details"></ol></div>';
        }
        $history = get_option('tomevexa_import_history', []);
        if (is_array($history) && $history) { echo '<h2>' . esc_html__('Cronologia recente', 'tomevexa-book-catalog') . '</h2><table class="widefat striped"><thead><tr><th>Data</th><th>Stato</th><th>Letti</th><th>Importati</th><th>Aggiornati</th><th>Errori</th></tr></thead><tbody>'; foreach (array_reverse($history) as $h) echo '<tr><td>' . esc_html((string)($h['updated_at']??$h['created_at']??'')) . '</td><td>' . esc_html((string)($h['status']??'')) . '</td><td>' . absint($h['read']??0) . '</td><td>' . absint($h['imported']??0) . '</td><td>' . absint($h['updated']??0) . '</td><td>' . absint($h['errors']??0) . '</td></tr>'; echo '</tbody></table>'; }
        echo '</div>';
    }

    public function amazonBatchImport(): void
    {
        if (!current_user_can('edit_posts')) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        check_admin_referer('tomevexa_amazon_batch_import');
        $raw = isset($_POST['items']) ? sanitize_textarea_field(wp_unslash($_POST['items'])) : '';
        $lines = preg_split('/\R+/u', $raw) ?: [];
        $lines = array_values(array_unique(array_filter(array_map('trim', $lines), static fn(string $v): bool => $v !== '')));
        if (!$lines) $this->redirectAmazonImporterError(__('Inserisci almeno un URL, ISBN, ASIN o titolo.', 'tomevexa-book-catalog'));
        $lines = array_slice($lines, 0, 500);
        $force_update = isset($_POST['force_update']) && '1' === sanitize_text_field(wp_unslash($_POST['force_update']));
        $jobId = $this->importQueue->create($lines, $force_update, get_current_user_id());
        wp_safe_redirect(add_query_arg(['post_type'=>'tomevexa_book','page'=>'tomevexa-amazon-importer','job'=>$jobId], admin_url('edit.php'))); exit;
    }

    public function importJobStatus(): void
    {
        if (!current_user_can('edit_posts')) wp_send_json_error(['message'=>__('Permessi insufficienti.', 'tomevexa-book-catalog')], 403);
        check_ajax_referer('tomevexa_import_job_status', 'nonce');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
        $jobId = sanitize_text_field(wp_unslash($_GET['job'] ?? ''));
        $job = $this->importQueue->get($jobId);
        if (!$job || (int)($job['user_id'] ?? 0) !== get_current_user_id()) wp_send_json_error(['message'=>__('Operazione non trovata.', 'tomevexa-book-catalog')], 404);
        wp_send_json_success(['status'=>$job['status'] ?? 'queued','read'=>absint($job['read'] ?? 0),'processed'=>absint($job['index'] ?? 0),'imported'=>absint($job['imported'] ?? 0),'updated'=>absint($job['updated'] ?? 0),'skipped'=>absint($job['skipped'] ?? 0),'errors'=>absint($job['errors'] ?? 0),'details'=>array_slice((array)($job['details'] ?? []), -50)]);
    }

    public function importExternal(): void
    {
        if (!current_user_can('edit_posts')) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        check_admin_referer('tomevexa_import_external');
        $source = sanitize_key(wp_unslash($_POST['source'] ?? ''));
        $identifier = trim(sanitize_text_field(wp_unslash($_POST['identifier'] ?? '')));
        if (!in_array($source, ['google_books','open_library','amazon','isbn_fallback'], true)) $this->redirectError(__('Sorgente di importazione non valida.', 'tomevexa-book-catalog'));
        if ($identifier === '') $this->redirectError(__('Inserisci un identificativo o un URL valido.', 'tomevexa-book-catalog'));

        if ($source !== 'amazon') {
            $book = $this->publicBooks->find($identifier, $source);
        } else {
            $asin = $this->extractAmazonAsin($identifier);
            if ($asin === '') $this->redirectError(__('Inserisci un ASIN o un URL prodotto Amazon valido.', 'tomevexa-book-catalog'));
            $book = $this->api->findByAsin($asin);
        }
        if (is_wp_error($book)) $this->redirectError($book->get_error_message());
        $result = $this->repository->importWithStatus($book);
        if (is_wp_error($result)) $this->redirectError($result->get_error_message());
        wp_safe_redirect(add_query_arg(['post_type'=>'tomevexa_book','page'=>'tomevexa-import','tomevexa_status'=>'success','post_id'=>$result['post_id']], admin_url('edit.php'))); exit;
    }

    public function importLegacy(): void
    {
        if (!current_user_can('edit_posts')) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        check_admin_referer('tomevexa_import_legacy');
        $summary = $this->legacyImporter->importAll(max(1, min(2000, absint(wp_unslash($_POST['limit'] ?? 500)))));
        wp_safe_redirect(add_query_arg([
            'post_type'=>'tomevexa_book', 'page'=>'tomevexa-import', 'tomevexa_status'=>'legacy',
            'scanned'=>$summary['scanned'], 'imported'=>$summary['imported'], 'updated'=>$summary['updated'],
            'skipped'=>$summary['skipped'], 'errors'=>count($summary['errors']),
        ], admin_url('edit.php'))); exit;
    }

    private function extractAmazonAsin(string $value): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $value) ?? '');
        if (!str_contains($value, '/') && strlen($clean) === 10 && preg_match('/[A-Z]/', $clean)) return $clean;
        return preg_match('~/(?:dp|gp/product)/([A-Z0-9]{10})(?:[/?]|$)~i', $value, $m) ? strtoupper($m[1]) : '';
    }

    private function extractIsbn(string $value): string
    {
        $clean = preg_replace('/[^0-9Xx]/', '', $value) ?? '';
        if (in_array(strlen($clean), [10,13], true)) return strtoupper($clean);
        return preg_match('/(?:97[89][\s-]?)?[0-9][0-9\s-]{8,15}[0-9Xx]/', urldecode($value), $m) ? strtoupper(preg_replace('/[^0-9Xx]/', '', $m[0]) ?? '') : '';
    }



    public function shortcodesPage(): void
    {
        if (!current_user_can('edit_posts')) return;
        $items = Registry::all();
        echo '<div class="wrap"><h1>' . esc_html__('Shortcode Tomevexa Book Catalog', 'tomevexa-book-catalog') . '</h1>';
        echo '<p>' . esc_html__('Questa pagina elenca gli shortcode realmente disponibili nel plugin. Gli esempi possono essere copiati e incollati nell’editor di WordPress.', 'tomevexa-book-catalog') . '</p>';
        foreach ($items as $tag => $item) {
            $example = (string) ($item['example'] ?? '[' . $tag . ']');
            $advanced = (string) ($item['advanced'] ?? '');
            echo '<section class="tomevexa-shortcode-card"><h2>' . esc_html((string) $item['title']) . '</h2><p>' . esc_html((string) $item['description']) . '</p>';
            $this->copyableShortcode($example);
            if ($advanced !== '') { echo '<h3>' . esc_html__('Esempio avanzato', 'tomevexa-book-catalog') . '</h3>'; $this->copyableShortcode($advanced); }
            $params = is_array($item['parameters'] ?? null) ? $item['parameters'] : [];
            if ($params) {
                echo '<h3>' . esc_html__('Parametri', 'tomevexa-book-catalog') . '</h3><table class="tomevexa-shortcode-params"><thead><tr><th>' . esc_html__('Parametro', 'tomevexa-book-catalog') . '</th><th>' . esc_html__('Descrizione', 'tomevexa-book-catalog') . '</th></tr></thead><tbody>';
                foreach ($params as $name => $description) echo '<tr><td><code>' . esc_html((string) $name) . '</code></td><td>' . esc_html((string) $description) . '</td></tr>';
                echo '</tbody></table>';
            }
            echo '</section>';
        }
        echo '</div>';
    }

    private function copyableShortcode(string $shortcode): void
    {
        echo '<div class="tomevexa-shortcode-code"><code>' . esc_html($shortcode) . '</code><button type="button" class="button" data-tomevexa-copy="' . esc_attr($shortcode) . '">' . esc_html__('Copia', 'tomevexa-book-catalog') . '</button></div>';
    }

    public function diagnosticsPage(): void
    {
        if (!current_user_can('manage_options')) return;
        $counts = wp_count_posts('tomevexa_book');
        $published = (int) ($counts->publish ?? 0);
        $drafts = (int) ($counts->draft ?? 0);
        $pending = (int) ($counts->pending ?? 0);
        $trash = (int) ($counts->trash ?? 0);
        $total = array_sum(array_map('intval', get_object_vars($counts)));
        $withoutIsbn = $this->countBooksMissingMeta(['_tomevexa_isbn_10', '_tomevexa_isbn_13']);
        $withoutCover = $this->countBooksMissingCover();
        $catalogPageId = $this->config->catalogPageId();
        $checks = [
            [__('Versione plugin', 'tomevexa-book-catalog'), TOMEVEXA_VERSION, true],
            [__('Versione PHP', 'tomevexa-book-catalog'), PHP_VERSION, version_compare(PHP_VERSION, '8.3', '>=')],
            [__('Versione WordPress', 'tomevexa-book-catalog'), get_bloginfo('version'), version_compare((string) get_bloginfo('version'), '7.0', '>=')],
            [__('Pagina catalogo', 'tomevexa-book-catalog'), $catalogPageId > 0 ? get_the_title($catalogPageId) : __('Non configurata', 'tomevexa-book-catalog'), $catalogPageId > 0 && get_post_status($catalogPageId) === 'publish'],
            [__('Permalink', 'tomevexa-book-catalog'), (string) get_option('permalink_structure') ?: __('Semplici', 'tomevexa-book-catalog'), true],
        ];
        echo '<div class="wrap"><h1>' . esc_html__('Diagnostica Tomevexa Book Catalog', 'tomevexa-book-catalog') . '</h1>';
        echo '<p>' . esc_html__('Panoramica dello stato del catalogo e dei requisiti principali. Nessun dato viene inviato all’esterno.', 'tomevexa-book-catalog') . '</p>';
        echo '<h2>' . esc_html__('Catalogo', 'tomevexa-book-catalog') . '</h2><table class="widefat striped" style="max-width:900px"><tbody>';
        foreach ([__('Libri totali', 'tomevexa-book-catalog')=>$total, __('Pubblicati', 'tomevexa-book-catalog')=>$published, __('Bozze', 'tomevexa-book-catalog')=>$drafts, __('In attesa', 'tomevexa-book-catalog')=>$pending, __('Nel cestino', 'tomevexa-book-catalog')=>$trash, __('Senza ISBN', 'tomevexa-book-catalog')=>$withoutIsbn, __('Senza copertina', 'tomevexa-book-catalog')=>$withoutCover] as $label=>$value) echo '<tr><th>' . esc_html($label) . '</th><td>' . esc_html((string) $value) . '</td></tr>';
        echo '</tbody></table><h2>' . esc_html__('Controlli di sistema', 'tomevexa-book-catalog') . '</h2><table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__('Controllo', 'tomevexa-book-catalog') . '</th><th>' . esc_html__('Valore', 'tomevexa-book-catalog') . '</th><th>' . esc_html__('Stato', 'tomevexa-book-catalog') . '</th></tr></thead><tbody>';
        foreach ($checks as [$label,$value,$ok]) echo '<tr><th>' . esc_html((string)$label) . '</th><td>' . esc_html((string)$value) . '</td><td><strong>' . ($ok ? esc_html__('OK', 'tomevexa-book-catalog') : esc_html__('Da verificare', 'tomevexa-book-catalog')) . '</strong></td></tr>';
        echo '</tbody></table></div>';
    }

    private function countBooksMissingMeta(array $keys): int
    {
        global $wpdb;
        $conditions = [];
        foreach ($keys as $key) {
            $conditions[] = $wpdb->prepare("NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id=p.ID AND pm.meta_key=%s AND pm.meta_value<>'')", $key);
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- every dynamic condition is prepared separately above.
        $sql = $wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type=%s AND p.post_status NOT IN (%s,%s) AND " . implode(' AND ', $conditions), 'tomevexa_book', 'auto-draft', 'inherit');
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- query was prepared above.
        return (int) $wpdb->get_var($sql);
    }

    private function countBooksMissingCover(): int
    {
        global $wpdb;
        $sql = $wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type=%s AND p.post_status NOT IN (%s,%s) AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id=p.ID AND ((pm.meta_key=%s AND pm.meta_value<>'') OR (pm.meta_key=%s AND pm.meta_value<>'')))", 'tomevexa_book', 'auto-draft', 'inherit', '_thumbnail_id', '_tomevexa_cover_url');
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- query was prepared above.
        return (int) $wpdb->get_var($sql);
    }

    public function deleteBooksPage(): void
    {
        if (!current_user_can('manage_options')) return;
        $counts = wp_count_posts('tomevexa_book');
        $total = 0;
        foreach (get_object_vars($counts) as $count) $total += (int) $count;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
        $deleted = isset($_GET['deleted']) ? absint(wp_unslash($_GET['deleted'])) : null;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status/filter values are read-only and originate from nonce-protected admin actions.
        $requested = isset($_GET['requested']) ? absint(wp_unslash($_GET['requested'])) : null;

        echo '<div class="wrap"><h1>' . esc_html__('Eliminazione massiva libri', 'tomevexa-book-catalog') . '</h1>';
        if ($deleted !== null) {
            echo '<div class="notice notice-success is-dismissible"><p>';
            /* translators: 1: number of deleted books, 2: number of requested deletions. */
            printf(esc_html__('%1$d libri eliminati definitivamente su %2$d richiesti.', 'tomevexa-book-catalog'), absint($deleted), absint($requested));
            echo '</p></div>';
        }
        echo '<p>';
        /* translators: %d: total number of books in the catalogue. */
        printf(esc_html__('Nel catalogo sono presenti complessivamente %d libri, inclusi bozze, pubblicati, privati e cestinati.', 'tomevexa-book-catalog'), absint($total));
        echo '</p>';
        echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__('Attenzione:', 'tomevexa-book-catalog') . '</strong> ' . esc_html__('questa funzione elimina definitivamente i libri e i relativi metadati. L’operazione non può essere annullata.', 'tomevexa-book-catalog') . '</p></div>';

        echo '<h2>' . esc_html__('Elimina un numero di libri', 'tomevexa-book-catalog') . '</h2>';
        printf('<form method="post" action="%1$s" onsubmit="return confirm(&quot;%2$s&quot;);">', esc_url(admin_url('admin-post.php')), esc_attr(__('Confermi l’eliminazione definitiva dei libri selezionati?', 'tomevexa-book-catalog')));
        wp_nonce_field('tomevexa_delete_books_bulk');
        echo '<input type="hidden" name="action" value="tomevexa_delete_books_bulk"><input type="hidden" name="mode" value="number">';
        echo '<table class="form-table"><tbody><tr><th><label for="tomevexa_delete_count">' . esc_html__('Numero di libri', 'tomevexa-book-catalog') . '</label></th><td><input id="tomevexa_delete_count" name="count" type="number" min="1" max="' . esc_attr((string) max(1, $total)) . '" required value="1"><p class="description">' . esc_html__('Inserisci ogni volta quanti libri eliminare.', 'tomevexa-book-catalog') . '</p></td></tr>';
        echo '<tr><th><label for="tomevexa_delete_order">' . esc_html__('Ordine di eliminazione', 'tomevexa-book-catalog') . '</label></th><td><select id="tomevexa_delete_order" name="order"><option value="oldest">' . esc_html__('Prima i più vecchi', 'tomevexa-book-catalog') . '</option><option value="newest">' . esc_html__('Prima i più recenti', 'tomevexa-book-catalog') . '</option></select></td></tr></tbody></table>';
        submit_button(__('Elimina il numero indicato', 'tomevexa-book-catalog'), 'delete');
        echo '</form>';

        echo '<hr><h2>' . esc_html__('Elimina tutti i libri', 'tomevexa-book-catalog') . '</h2>';
        echo '<p>' . esc_html__('Per confermare, scrivi ELIMINA TUTTI nel campo seguente.', 'tomevexa-book-catalog') . '</p>';
        printf('<form method="post" action="%1$s" onsubmit="return confirm(&quot;%2$s&quot;);">', esc_url(admin_url('admin-post.php')), esc_attr(__('Confermi l’eliminazione definitiva di tutti i libri?', 'tomevexa-book-catalog')));
        wp_nonce_field('tomevexa_delete_books_bulk');
        echo '<input type="hidden" name="action" value="tomevexa_delete_books_bulk"><input type="hidden" name="mode" value="all">';
        echo '<label class="screen-reader-text" for="tomevexa_delete_all_confirmation">' . esc_html__('Conferma eliminazione totale', 'tomevexa-book-catalog') . '</label><input class="regular-text" id="tomevexa_delete_all_confirmation" name="confirmation" type="text" autocomplete="off" required placeholder="ELIMINA TUTTI">';
        submit_button(__('Elimina tutti i libri', 'tomevexa-book-catalog'), 'delete');
        echo '</form></div>';
    }

    public function deleteBooksBulk(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        check_admin_referer('tomevexa_delete_books_bulk');

        $mode = sanitize_key(wp_unslash($_POST['mode'] ?? ''));
        $order = sanitize_key(wp_unslash($_POST['order'] ?? 'oldest')) === 'newest' ? 'DESC' : 'ASC';
        $requested = 0;

        if ($mode === 'all') {
            $confirmation = strtoupper(trim(sanitize_text_field(wp_unslash($_POST['confirmation'] ?? ''))));
            if ($confirmation !== 'ELIMINA TUTTI') wp_die(esc_html__('Conferma non valida. Nessun libro è stato eliminato.', 'tomevexa-book-catalog'));
            $requested = -1;
        } elseif ($mode === 'number') {
            $requested = absint(wp_unslash($_POST['count'] ?? 0));
            if ($requested < 1) wp_die(esc_html__('Inserisci un numero di libri valido.', 'tomevexa-book-catalog'));
            $requested = min($requested, 100000);
        } else {
            wp_die(esc_html__('Modalità di eliminazione non valida.', 'tomevexa-book-catalog'));
        }

        $statuses = ['publish', 'future', 'draft', 'pending', 'private', 'trash'];
        $deleted = 0;
        $target = $requested;

        do {
            $remaining = $target === -1 ? 500 : min(500, max(0, $target - $deleted));
            if ($remaining === 0) break;
            $ids = get_posts([
                'post_type' => 'tomevexa_book',
                'post_status' => $statuses,
                'fields' => 'ids',
                'posts_per_page' => $remaining,
                'orderby' => ['date' => $order, 'ID' => $order],
                'no_found_rows' => true,
            ]);
            if (!$ids) break;
            foreach ($ids as $postId) {
                if (wp_delete_post((int) $postId, true) !== false) $deleted++;
            }
        } while ($target === -1 || $deleted < $target);

        wp_safe_redirect(add_query_arg([
            'post_type' => 'tomevexa_book',
            'page' => 'tomevexa-delete-books',
            'deleted' => $deleted,
            'requested' => $target === -1 ? $deleted : $target,
        ], admin_url('edit.php')));
        exit;
    }

    private function redirectError(string $message): never
    {
        wp_safe_redirect(add_query_arg(['post_type'=>'tomevexa_book','page'=>'tomevexa-import','tomevexa_status'=>'error','message'=>$message], admin_url('edit.php'))); exit;
    }
    private function input(string $name, string $label, string $value, string $type = 'text'): void
    {
        printf('<tr><th><label for="tomevexa_%1$s">%2$s</label></th><td><input class="regular-text" type="%3$s" id="tomevexa_%1$s" name="%4$s[%1$s]" value="%5$s"></td></tr>', esc_attr($name), esc_html($label), esc_attr($type), esc_attr(Config::OPTION_NAME), esc_attr($value));
    }

    private function select(string $name, string $label, string $value, array $options): void
    {
        printf('<tr><th><label for="tomevexa_%1$s">%2$s</label></th><td><select id="tomevexa_%1$s" name="%3$s[%1$s]">', esc_attr($name), esc_html($label), esc_attr(Config::OPTION_NAME));
        foreach ($options as $option) printf('<option value="%1$s" %2$s>%1$s</option>', esc_attr((string) $option), selected($value, (string) $option, false));
        echo '</select></td></tr>';
    }
    private function selectLabels(string $name, string $label, string $value, array $options): void
    {
        printf('<tr><th><label for="tomevexa_%1$s">%2$s</label></th><td><select id="tomevexa_%1$s" name="%3$s[%1$s]">', esc_attr($name), esc_html($label), esc_attr(Config::OPTION_NAME));
        foreach ($options as $optionValue => $optionLabel) {
            printf('<option value="%1$s" %2$s>%3$s</option>', esc_attr((string) $optionValue), selected($value, (string) $optionValue, false), esc_html((string) $optionLabel));
        }
        echo '</select></td></tr>';
    }

    private function checkbox(string $name, string $label, bool $checked): void
    {
        printf('<tr><th>%1$s</th><td><label><input type="hidden" name="%2$s[%3$s]" value="0"><input type="checkbox" name="%2$s[%3$s]" value="1" %4$s> %1$s</label></td></tr>', esc_html($label), esc_attr(Config::OPTION_NAME), esc_attr($name), checked($checked, true, false));
    }
    public function adminAssets(string $hook): void
    {
        if (!str_contains($hook, 'tomevexa_book_page_')) return;
        wp_enqueue_script('tomevexa-book-catalog-admin', TOMEVEXA_PLUGIN_URL . 'assets/js/admin.js', [], TOMEVEXA_VERSION, true);
        wp_enqueue_style('tomevexa-book-catalog-admin', TOMEVEXA_PLUGIN_URL . 'assets/css/admin.css', [], TOMEVEXA_VERSION);
        if ($hook === 'tomevexa_book_page_tomevexa-settings') {
            wp_enqueue_script('jquery-ui-sortable');
            wp_enqueue_script('tomevexa-book-catalog-admin-builder', TOMEVEXA_PLUGIN_URL . 'assets/js/admin-builder.js', ['jquery','jquery-ui-sortable'], TOMEVEXA_VERSION, true);
            wp_enqueue_style('tomevexa-book-catalog-admin-builder', TOMEVEXA_PLUGIN_URL . 'assets/css/admin-builder.css', [], TOMEVEXA_VERSION);
        }
    }

    private function sortableFields(string $name, array $labels, array $selected): void
    {
        $order = array_values(array_unique(array_merge(array_intersect($selected, array_keys($labels)), array_keys($labels))));
        echo '<ul class="tomevexa-sortable-fields" aria-label="' . esc_attr__('Campi ordinabili', 'tomevexa-book-catalog') . '">';
        foreach ($order as $field) {
            $checked = in_array($field, $selected, true);
            echo '<li class="tomevexa-sortable-field"><span class="dashicons dashicons-move" aria-hidden="true"></span><label><input type="checkbox" name="' . esc_attr(Config::OPTION_NAME) . '[' . esc_attr($name) . '][]" value="' . esc_attr($field) . '" ' . checked($checked, true, false) . '> ' . esc_html($labels[$field]) . '</label></li>';
        }
        echo '</ul>';
    }

}
