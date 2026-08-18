<?php
/**
 * Tomevexa Book Catalog administration identity and setup wizard.
 *
 * @package Tomevexa Book Catalog
 * @author Francesco La Mancusa
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Admin;

use Tomevexa\BookCatalog\Config;
use Tomevexa\BookCatalog\SearchPages;

defined('ABSPATH') || exit;

final class ProductInfo
{
    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_post_tomevexa_run_setup', [$this, 'runSetup']);
        add_action('admin_init', [$this, 'maybeRedirectAfterActivation']);
        add_filter('plugin_action_links_' . TOMEVEXA_PLUGIN_BASENAME, [$this, 'actionLinks']);
        add_filter('admin_footer_text', [$this, 'adminFooter']);
    }

    public function menu(): void
    {
        add_submenu_page(
            'edit.php?post_type=tomevexa_book',
            __('Configurazione guidata Tomevexa Book Catalog', 'tomevexa-book-catalog'),
            __('Configurazione guidata', 'tomevexa-book-catalog'),
            'manage_options',
            'tomevexa-setup',
            [$this, 'setupPage']
        );
        add_submenu_page(
            'edit.php?post_type=tomevexa_book',
            __('Informazioni su Tomevexa Book Catalog', 'tomevexa-book-catalog'),
            __('Informazioni', 'tomevexa-book-catalog'),
            'manage_options',
            'tomevexa-about',
            [$this, 'aboutPage']
        );
    }

    public function actionLinks(array $links): array
    {
        $setup = '<a href="' . esc_url(admin_url('edit.php?post_type=tomevexa_book&page=tomevexa-setup')) . '">' . esc_html__('Configura', 'tomevexa-book-catalog') . '</a>';
        $settings = '<a href="' . esc_url(admin_url('edit.php?post_type=tomevexa_book&page=tomevexa-settings')) . '">' . esc_html__('Impostazioni', 'tomevexa-book-catalog') . '</a>';
        array_unshift($links, $setup, $settings);
        return $links;
    }

    public function maybeRedirectAfterActivation(): void
    {
        if (!current_user_can('manage_options')) return;
        if (!get_transient('tomevexa_activation_redirect')) return;
        delete_transient('tomevexa_activation_redirect');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only onboarding status from a nonce-protected admin action.
        if (wp_doing_ajax() || isset($_GET['activate-multi'])) return;
        wp_safe_redirect(admin_url('edit.php?post_type=tomevexa_book&page=tomevexa-setup&welcome=1'));
        exit;
    }

    public function setupPage(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        $settings = wp_parse_args((array) get_option(Config::OPTION_NAME, []), Config::defaults());
        $catalogId = absint($settings['catalog_page_id'] ?? 0);
        $configured = $catalogId > 0 && get_post_type($catalogId) === 'page';

        echo '<div class="wrap"><h1>' . esc_html__('Configurazione guidata Tomevexa Book Catalog', 'tomevexa-book-catalog') . '</h1>';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only onboarding status from a nonce-protected admin action.
        if (isset($_GET['welcome'])) {
            echo '<div class="notice notice-success inline"><p><strong>' . esc_html__('Benvenuto in Tomevexa Book Catalog.', 'tomevexa-book-catalog') . '</strong> ' . esc_html__('Completa la configurazione iniziale del catalogo.', 'tomevexa-book-catalog') . '</p></div>';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only onboarding status from a nonce-protected admin action.
        if (isset($_GET['configured'])) {
            echo '<div class="notice notice-success inline"><p>' . esc_html__('Configurazione completata. Il catalogo è pronto per essere personalizzato.', 'tomevexa-book-catalog') . '</p></div>';
        }
        echo '<p>' . esc_html__('La procedura crea o riutilizza le pagine necessarie e collega il catalogo alla pagina scelta.', 'tomevexa-book-catalog') . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tomevexa_run_setup');
        echo '<input type="hidden" name="action" value="tomevexa_run_setup">';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th><label for="tomevexa_setup_catalog_title">' . esc_html__('Titolo pagina catalogo', 'tomevexa-book-catalog') . '</label></th><td><input class="regular-text" id="tomevexa_setup_catalog_title" name="catalog_title" value="' . esc_attr($configured ? get_the_title($catalogId) : __('Catalogo', 'tomevexa-book-catalog')) . '"><p class="description">' . esc_html__('La pagina conterrà il catalogo e il modulo di ricerca configurabile.', 'tomevexa-book-catalog') . '</p></td></tr>';
        echo '<tr><th>' . esc_html__('Pagine di ricerca', 'tomevexa-book-catalog') . '</th><td><label><input type="checkbox" name="create_search_pages" value="1" checked> ' . esc_html__('Crea o verifica le pagine per autore, editore, ISBN, lingua, genere e formato.', 'tomevexa-book-catalog') . '</label></td></tr>';
        echo '<tr><th>' . esc_html__('Comportamento iniziale', 'tomevexa-book-catalog') . '</th><td><label><input type="checkbox" name="enable_ajax" value="1" checked> ' . esc_html__('Attiva ricerca e paginazione AJAX.', 'tomevexa-book-catalog') . '</label><br><label><input type="checkbox" name="manual_publish" value="1" checked disabled> ' . esc_html__('Mantieni i nuovi libri importati in bozza per la pubblicazione manuale.', 'tomevexa-book-catalog') . '</label></td></tr>';
        echo '</tbody></table>';
        submit_button($configured ? __('Verifica e aggiorna configurazione', 'tomevexa-book-catalog') : __('Completa configurazione', 'tomevexa-book-catalog'));
        echo '</form>';
        if ($configured) echo '<p><a class="button" href="' . esc_url(get_edit_post_link($catalogId, '')) . '">' . esc_html__('Modifica pagina Catalogo', 'tomevexa-book-catalog') . '</a> <a class="button" href="' . esc_url(get_permalink($catalogId)) . '" target="_blank" rel="noopener">' . esc_html__('Visualizza catalogo', 'tomevexa-book-catalog') . '</a></p>';
        echo '</div>';
    }

    public function runSetup(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        check_admin_referer('tomevexa_run_setup');

        $title = sanitize_text_field(wp_unslash($_POST['catalog_title'] ?? __('Catalogo', 'tomevexa-book-catalog')));
        if ($title === '') $title = __('Catalogo', 'tomevexa-book-catalog');
        $settings = wp_parse_args((array) get_option(Config::OPTION_NAME, []), Config::defaults());
        $catalogId = absint($settings['catalog_page_id'] ?? 0);

        if ($catalogId < 1 || get_post_type($catalogId) !== 'page') {
            $existing = get_page_by_path('catalogo', OBJECT, 'page');
            if ($existing instanceof \WP_Post) {
                $catalogId = (int) $existing->ID;
            } else {
                $result = wp_insert_post(wp_slash([
                    'post_type' => 'page',
                    'post_status' => 'publish',
                    'post_title' => $title,
                    'post_name' => 'catalogo',
                    'post_content' => '[tomevexa-book-catalog_catalogo]',
                    'comment_status' => 'closed',
                ]), true);
                if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()));
                $catalogId = (int) $result;
            }
        }

        $settings['catalog_page_id'] = $catalogId;
        $settings['placement_method'] = 'permalink';
        $settings['catalog_page_permalink'] = get_permalink($catalogId) ?: '';
        $settings['catalog_ajax'] = isset($_POST['enable_ajax']) && '1' === sanitize_text_field(wp_unslash($_POST['enable_ajax']));
        update_option(Config::OPTION_NAME, $settings, false);

        if (isset($_POST['create_search_pages']) && '1' === sanitize_text_field(wp_unslash($_POST['create_search_pages']))) SearchPages::create();
        update_option('tomevexa_setup_completed', time(), false);
        flush_rewrite_rules(false);

        wp_safe_redirect(admin_url('edit.php?post_type=tomevexa_book&page=tomevexa-setup&configured=1'));
        exit;
    }

    public function aboutPage(): void
    {
        if (!current_user_can('manage_options')) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        echo '<div class="wrap"><h1>' . esc_html__('Tomevexa Book Catalog', 'tomevexa-book-catalog') . '</h1>';
        echo '<p class="about-text">' . esc_html__('Il gestionale editoriale professionale per WordPress.', 'tomevexa-book-catalog') . '</p>';
        echo '<table class="widefat striped" style="max-width:760px"><tbody>';
        $rows = [
            __('Versione', 'tomevexa-book-catalog') => TOMEVEXA_VERSION,
            __('Autore', 'tomevexa-book-catalog') => 'Francesco La Mancusa',
            __('Licenza', 'tomevexa-book-catalog') => 'GPL-2.0-or-later',
            __('WordPress minimo', 'tomevexa-book-catalog') => '6.4',
            __('PHP minimo', 'tomevexa-book-catalog') => '8.1',
            __('Text domain', 'tomevexa-book-catalog') => 'tomevexa-book-catalog',
        ];
        foreach ($rows as $label => $value) echo '<tr><th style="width:220px">' . esc_html($label) . '</th><td>' . esc_html($value) . '</td></tr>';
        echo '</tbody></table>';
        echo '<h2>' . esc_html__('Funzioni principali', 'tomevexa-book-catalog') . '</h2><ul class="ul-disc">';
        foreach ([
            __('Identità autore uniforme nel plugin e nei metadati WordPress.', 'tomevexa-book-catalog'),
            __('Pagina Informazioni con requisiti e dati del prodotto.', 'tomevexa-book-catalog'),
            __('Configurazione guidata riapribile dal menu Libri.', 'tomevexa-book-catalog'),
            __('Creazione e collegamento automatico della pagina Catalogo.', 'tomevexa-book-catalog'),
            __('Verifica delle pagine di ricerca e delle impostazioni iniziali.', 'tomevexa-book-catalog'),
        ] as $item) echo '<li>' . esc_html($item) . '</li>';
        echo '</ul>';
        echo '<p><em>' . esc_html__('Tomevexa Book Catalog — Sviluppato da Francesco La Mancusa.', 'tomevexa-book-catalog') . '</em></p></div>';
    }

    public function adminFooter(string $text): string
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen && ($screen->post_type === 'tomevexa_book' || str_contains((string) $screen->id, 'tomevexa-'))) {
            return esc_html__('Tomevexa Book Catalog — Sviluppato da Francesco La Mancusa', 'tomevexa-book-catalog');
        }
        return $text;
    }
}
