<?php
declare(strict_types=1);

namespace Tomevexa\BookCatalog\Admin;

defined('ABSPATH') || exit;

/**
 * Opt-in companion information. No license, checkout, telemetry or remote
 * request is performed here. Premium modules are separate products.
 */
final class Addons
{
    private const SHOP_URL = 'https://www.propostediclasse.com/tomevexa-book-catalog/';

    private const PRO_URL = 'https://www.propostediclasse.com/scopri-tomevexa-book-catalog-pro/';
    private const COMPARE_URL = 'https://www.propostediclasse.com/tomevexa-book-catalog-free-vs-pro/';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
    }

    public function menu(): void
    {
        add_submenu_page(
            'edit.php?post_type=tomevexa_book',
            __('Estensioni Tomevexa', 'tomevexa-book-catalog'),
            __('Estensioni', 'tomevexa-book-catalog'),
            'manage_options',
            'tomevexa-free-addons',
            [$this, 'page']
        );
    }

    public function page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        }

        $products = [
            ['Forum', 'Discussioni tra lettori, moderazione e gestione degli argomenti.'],
            ['Messaggi privati', 'Messaggi riservati collegati al Forum. Richiede il modulo Forum.'],
            ['Newsletter', 'Iscrizioni e comunicazioni periodiche sui libri del catalogo.'],
            ['Book Commerce', 'Integrazioni WooCommerce per libri digitali e richieste di libri.'],
        ];

        echo '<div class="wrap"><h1>' . esc_html__('Estensioni per Tomevexa Book Catalog', 'tomevexa-book-catalog') . '</h1>';
        echo '<p>' . esc_html__('Il catalogo gratuito rimane utilizzabile senza acquistare estensioni. Le estensioni sono plugin separati, disponibili quando pubblicati e compatibili.', 'tomevexa-book-catalog') . '</p>';
        echo '<section class="card" style="max-width:1064px;padding:18px" aria-labelledby="tomevexa-pro-heading">';
        echo '<h2 id="tomevexa-pro-heading">' . esc_html__('Tomevexa Book Catalog Pro', 'tomevexa-book-catalog') . '</h2>';
        echo '<p>' . esc_html__('Plugin commerciale separato e facoltativo per coinvolgere i lettori e gestire le proposte bibliografiche.', 'tomevexa-book-catalog') . '</p>';
        echo '<ul class="ul-disc">';
        foreach ([
            __('Recensioni dei lettori e moderazione editoriale.', 'tomevexa-book-catalog'),
            __('Proposte di nuovi libri con verifica ISBN e controllo dei duplicati.', 'tomevexa-book-catalog'),
            __('Protezione antispam e impostazioni dedicate.', 'tomevexa-book-catalog'),
        ] as $feature) {
            echo '<li>' . esc_html($feature) . '</li>';
        }
        echo '</ul><p>' . esc_html__('Richiede una licenza Pro valida. Le altre estensioni commerciali sono acquistabili separatamente.', 'tomevexa-book-catalog') . '</p>';
        echo '<p><a class="button button-secondary" href="' . esc_url(self::PRO_URL) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Scopri Tomevexa Pro', 'tomevexa-book-catalog') . '</a> ';
        echo '<a class="button button-secondary" href="' . esc_url(self::COMPARE_URL) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Confronta Free e Pro', 'tomevexa-book-catalog') . '</a></p>';
        echo '</section>';
        echo '<h2>' . esc_html__('Altre estensioni facoltative', 'tomevexa-book-catalog') . '</h2>';
        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px;max-width:1100px">';
        foreach ($products as [$name, $description]) {
            echo '<div class="card" style="margin:0;max-width:none;padding:18px">';
            echo '<h2 style="margin-top:0">' . esc_html($name) . '</h2>';
            echo '<p>' . esc_html($description) . '</p>';
            echo '</div>';
        }
        echo '</div>';
        echo '<p><a class="button button-secondary" href="' . esc_url(self::SHOP_URL) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Scopri i piani e la disponibilità delle estensioni', 'tomevexa-book-catalog') . '</a></p>';
        echo '<p class="description">' . esc_html__('L’acquisto è facoltativo. Disponibilità, prezzo e requisiti sono indicati sul sito ufficiale.', 'tomevexa-book-catalog') . '</p></div>';
    }
}
