<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Shortcodes;
defined('ABSPATH') || exit;

final class Registry
{
    public static function all(): array
    {
        return [
            'tomevexa-book-catalog_catalogo' => [
                'title' => __('Catalogo con ricerca', 'tomevexa-book-catalog'),
                'description' => __('Mostra il modulo di ricerca e i risultati. Usa le impostazioni generali quando non vengono indicati parametri.', 'tomevexa-book-catalog'),
                'example' => '[tomevexa-book-catalog_catalogo]',
                'parameters' => [
                    'campi' => __('Criteri separati da virgola: author, publisher, genre, isbn, language, format.', 'tomevexa-book-catalog'),
                    'per_page' => __('Numero di risultati per pagina, da 1 a 50.', 'tomevexa-book-catalog'),
                    'mostra_tutti' => __('Con “si” mostra il catalogo anche prima di una ricerca.', 'tomevexa-book-catalog'),
                    'titolo' => __('Titolo visualizzato sopra il modulo.', 'tomevexa-book-catalog'),
                    'ajax' => __('Abilita o disabilita ricerca e paginazione AJAX: si/no.', 'tomevexa-book-catalog'),
                    'layout' => __('Layout dei risultati: grid oppure list.', 'tomevexa-book-catalog'),
                    'colonne' => __('Numero di colonne nella griglia, da 2 a 6.', 'tomevexa-book-catalog'),
                    'ordina' => __('Ordinamento: date_desc, date_asc, title_asc, title_desc, modified_desc.', 'tomevexa-book-catalog'),
                    'mostra' => __('Campi della scheda: cover, title, author, publisher, format, language, isbn, excerpt, buttons.', 'tomevexa-book-catalog'),
                ],
                'advanced' => '[tomevexa-book-catalog_catalogo campi="author,genre,isbn" per_page="12" layout="grid" colonne="4" ajax="si"]',
            ],
            'tomevexa-book-catalog_ricerca' => [
                'title' => __('Ricerca nel catalogo', 'tomevexa-book-catalog'),
                'description' => __('Alias compatibile del catalogo con ricerca. Accetta gli stessi parametri di tomevexa-book-catalog_catalogo.', 'tomevexa-book-catalog'),
                'example' => '[tomevexa-book-catalog_ricerca]',
                'parameters' => [],
                'advanced' => '[tomevexa-book-catalog_ricerca campi="author,publisher,genre" mostra_tutti="no"]',
            ],
            'tomevexa-book-catalog_risultati' => [
                'title' => __('Solo risultati', 'tomevexa-book-catalog'),
                'description' => __('Mostra i libri senza il modulo di ricerca, con filtri facoltativi impostati nello shortcode.', 'tomevexa-book-catalog'),
                'example' => '[tomevexa-book-catalog_risultati]',
                'parameters' => [
                    'author' => __('Filtra per autore.', 'tomevexa-book-catalog'),
                    'publisher' => __('Filtra per editore.', 'tomevexa-book-catalog'),
                    'genre' => __('Filtra per genere.', 'tomevexa-book-catalog'),
                    'isbn' => __('Filtra per ISBN-10 o ISBN-13.', 'tomevexa-book-catalog'),
                    'language' => __('Filtra per lingua.', 'tomevexa-book-catalog'),
                    'format' => __('Filtra per formato.', 'tomevexa-book-catalog'),
                    'per_page' => __('Numero di risultati per pagina.', 'tomevexa-book-catalog'),
                    'layout' => __('grid oppure list.', 'tomevexa-book-catalog'),
                    'colonne' => __('Numero di colonne nella griglia.', 'tomevexa-book-catalog'),
                    'ordina' => __('Ordinamento dei libri.', 'tomevexa-book-catalog'),
                    'mostra' => __('Dati da mostrare nelle schede.', 'tomevexa-book-catalog'),
                ],
                'advanced' => '[tomevexa-book-catalog_risultati genre="Narrativa" language="it" per_page="8"]',
            ],
            'tomevexa-book-catalog' => [
                'title' => __('Catalogo compatibile', 'tomevexa-book-catalog'),
                'description' => __('Shortcode storico mantenuto per compatibilità. Mostra direttamente i risultati.', 'tomevexa-book-catalog'),
                'example' => '[tomevexa-book-catalog]',
                'parameters' => [],
                'advanced' => '[tomevexa-book-catalog author="Umberto Eco" per_page="10"]',
            ],
            'tomevexa-book-catalog_libro' => [
                'title' => __('Singolo libro', 'tomevexa-book-catalog'),
                'description' => __('Mostra la scheda sintetica di un libro identificato tramite ID o ISBN.', 'tomevexa-book-catalog'),
                'example' => '[tomevexa-book-catalog_libro id="123"]',
                'parameters' => [
                    'id' => __('ID WordPress del libro.', 'tomevexa-book-catalog'),
                    'isbn' => __('ISBN-10 o ISBN-13; viene usato quando non è indicato un ID valido.', 'tomevexa-book-catalog'),
                    'mostra' => __('Dati da mostrare nella scheda.', 'tomevexa-book-catalog'),
                ],
                'advanced' => '[tomevexa-book-catalog_libro isbn="9788804668237" mostra="cover,title,author,publisher,isbn,buttons"]',
            ],
        ];
    }
}
