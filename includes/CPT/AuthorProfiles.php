<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\CPT;
defined('ABSPATH') || exit;

final class AuthorProfiles
{
    private const META = [
        'tomevexa_author_sort_name', 'tomevexa_author_birth_date', 'tomevexa_author_death_date',
        'tomevexa_author_photo', 'tomevexa_author_photo_source', 'tomevexa_author_photo_author',
        'tomevexa_author_photo_license', 'tomevexa_author_bio', 'tomevexa_author_profile_source',
        'tomevexa_author_wikidata_id',
    ];

    public function register(): void
    {
        add_action('tomevexa_author_add_form_fields', [$this, 'addFields']);
        add_action('tomevexa_author_edit_form_fields', [$this, 'editFields']);
        add_action('created_tomevexa_author', [$this, 'save']);
        add_action('edited_tomevexa_author', [$this, 'save']);
        add_action('admin_post_tomevexa_hydrate_author', [$this, 'handleHydrate']);
        add_filter('template_include', [$this, 'template']);
    }

    public function addFields(): void
    {
        $this->field('tomevexa_author_sort_name', __('Nome per ordinamento', 'tomevexa-book-catalog'), __('Formato consigliato: Nome Cognome. I cognomi composti, come De Giovanni, restano uniti.', 'tomevexa-book-catalog'));
        $this->field('tomevexa_author_birth_date', __('Data di nascita', 'tomevexa-book-catalog'), '', 'date');
        $this->field('tomevexa_author_death_date', __('Data di morte', 'tomevexa-book-catalog'), __('Lasciare vuoto per gli autori viventi.', 'tomevexa-book-catalog'), 'date');
        $this->field('tomevexa_author_photo', __('URL foto autore', 'tomevexa-book-catalog'), __('Sono ammesse solo immagini con fonte e licenza dichiarate.', 'tomevexa-book-catalog'), 'url');
        $this->field('tomevexa_author_photo_source', __('Fonte della foto', 'tomevexa-book-catalog'), '', 'url');
        $this->field('tomevexa_author_photo_author', __('Autore della foto', 'tomevexa-book-catalog'));
        $this->field('tomevexa_author_photo_license', __('Licenza della foto', 'tomevexa-book-catalog'));
        echo '<div class="form-field"><label for="tomevexa_author_bio">' . esc_html__('Biografia', 'tomevexa-book-catalog') . '</label><textarea id="tomevexa_author_bio" name="tomevexa_author_bio" rows="6"></textarea></div>';
        echo '<p class="description">' . esc_html__('I dati Wikimedia non vengono recuperati automaticamente. Dopo aver creato l’autore, puoi avviare manualmente l’arricchimento dalla schermata di modifica.', 'tomevexa-book-catalog') . '</p>';
        wp_nonce_field('tomevexa_author_profile', 'tomevexa_author_profile_nonce');
    }

    public function editFields(\WP_Term $term): void
    {
        foreach ([
            'tomevexa_author_sort_name' => [__('Nome per ordinamento', 'tomevexa-book-catalog'), 'text'],
            'tomevexa_author_birth_date' => [__('Data di nascita', 'tomevexa-book-catalog'), 'date'],
            'tomevexa_author_death_date' => [__('Data di morte', 'tomevexa-book-catalog'), 'date'],
            'tomevexa_author_photo' => [__('URL foto autore', 'tomevexa-book-catalog'), 'url'],
            'tomevexa_author_photo_source' => [__('Fonte della foto', 'tomevexa-book-catalog'), 'url'],
            'tomevexa_author_photo_author' => [__('Autore della foto', 'tomevexa-book-catalog'), 'text'],
            'tomevexa_author_photo_license' => [__('Licenza della foto', 'tomevexa-book-catalog'), 'text'],
            'tomevexa_author_profile_source' => [__('Fonte del profilo', 'tomevexa-book-catalog'), 'url'],
        ] as $key => [$label, $type]) {
            $value = (string) get_term_meta($term->term_id, $key, true);
            echo '<tr class="form-field"><th><label for="' . esc_attr($key) . '">' . esc_html($label) . '</label></th><td><input class="regular-text" type="' . esc_attr($type) . '" id="' . esc_attr($key) . '" name="' . esc_attr($key) . '" value="' . esc_attr($value) . '"></td></tr>';
        }
        $bio = (string) get_term_meta($term->term_id, 'tomevexa_author_bio', true);
        echo '<tr class="form-field"><th><label for="tomevexa_author_bio">' . esc_html__('Biografia', 'tomevexa-book-catalog') . '</label></th><td><textarea class="large-text" id="tomevexa_author_bio" name="tomevexa_author_bio" rows="7">' . esc_textarea($bio) . '</textarea></td></tr>';
        wp_nonce_field('tomevexa_author_profile', 'tomevexa_author_profile_nonce');
        $hydrateUrl = wp_nonce_url(
            add_query_arg(['action' => 'tomevexa_hydrate_author', 'term_id' => $term->term_id], admin_url('admin-post.php')),
            'tomevexa_hydrate_author_' . $term->term_id
        );
        echo '<tr class="form-field"><th>' . esc_html__('Arricchimento Wikimedia', 'tomevexa-book-catalog') . '</th><td><p>' . esc_html__('Azione facoltativa: invia il nome dell’autore a Wikidata, Wikipedia e Wikimedia Commons per cercare biografia, date e immagine con attribuzione.', 'tomevexa-book-catalog') . '</p><p><a class="button" href="' . esc_url($hydrateUrl) . '">' . esc_html__('Recupera dati da Wikimedia', 'tomevexa-book-catalog') . '</a></p></td></tr>';
    }

    public function handleHydrate(): void
    {
        if (!current_user_can('manage_categories')) wp_die(esc_html__('Permessi insufficienti.', 'tomevexa-book-catalog'));
        $termId = absint($_GET['term_id'] ?? 0);
        if ($termId < 1) wp_die(esc_html__('Autore non valido.', 'tomevexa-book-catalog'));
        check_admin_referer('tomevexa_hydrate_author_' . $termId);
        $this->hydrateFromAuthorizedSources($termId);
        wp_safe_redirect(add_query_arg(['taxonomy' => 'tomevexa_author', 'tag_ID' => $termId, 'post_type' => 'tomevexa_book', 'tomevexa_hydrated' => '1'], admin_url('term.php')));
        exit;
    }

    private function field(string $name, string $label, string $description = '', string $type = 'text'): void
    {
        echo '<div class="form-field"><label for="' . esc_attr($name) . '">' . esc_html($label) . '</label><input type="' . esc_attr($type) . '" id="' . esc_attr($name) . '" name="' . esc_attr($name) . '">';
        if ($description !== '') echo '<p>' . esc_html($description) . '</p>';
        echo '</div>';
    }

    public function save(int $termId): void
    {
        if (!isset($_POST['tomevexa_author_profile_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['tomevexa_author_profile_nonce'])), 'tomevexa_author_profile')) return;
        if (!current_user_can('manage_categories')) return;
        foreach (self::META as $key) {
            if (!array_key_exists($key, $_POST)) continue;
            $posted = filter_input(INPUT_POST, $key, FILTER_UNSAFE_RAW);
            $raw = is_string($posted) ? wp_unslash($posted) : '';
            $value = str_contains($key, 'photo') && ($key === 'tomevexa_author_photo' || $key === 'tomevexa_author_photo_source') || $key === 'tomevexa_author_profile_source'
                ? esc_url_raw($raw)
                : ($key === 'tomevexa_author_bio' ? wp_kses_post($raw) : sanitize_text_field($raw));
            update_term_meta($termId, $key, $value);
        }
    }

    public function hydrateFromAuthorizedSources(int $termId): void
    {
        $term = get_term($termId, 'tomevexa_author');
        if (!$term instanceof \WP_Term || get_term_meta($termId, 'tomevexa_author_wikidata_id', true)) return;
        $search = wp_remote_get(add_query_arg(['action'=>'wbsearchentities','search'=>$term->name,'language'=>'it','format'=>'json','limit'=>1,'type'=>'item','origin'=>'*'], 'https://www.wikidata.org/w/api.php'), ['timeout'=>8, 'user-agent'=>'Tomevexa Book Catalog/' . TOMEVEXA_VERSION]);
        if (is_wp_error($search) || wp_remote_retrieve_response_code($search) !== 200) return;
        $data = json_decode(wp_remote_retrieve_body($search), true);
        $qid = sanitize_text_field((string) ($data['search'][0]['id'] ?? ''));
        if (!preg_match('/^Q\d+$/', $qid)) return;
        $entityResponse = wp_remote_get('https://www.wikidata.org/wiki/Special:EntityData/' . rawurlencode($qid) . '.json', ['timeout'=>8, 'user-agent'=>'Tomevexa Book Catalog/' . TOMEVEXA_VERSION]);
        if (is_wp_error($entityResponse)) return;
        $entity = json_decode(wp_remote_retrieve_body($entityResponse), true)['entities'][$qid] ?? [];
        update_term_meta($termId, 'tomevexa_author_wikidata_id', $qid);
        update_term_meta($termId, 'tomevexa_author_profile_source', 'https://www.wikidata.org/wiki/' . $qid);
        update_term_meta($termId, 'tomevexa_author_sort_name', $term->name);
        $this->saveClaimDate($termId, 'tomevexa_author_birth_date', $entity, 'P569');
        $this->saveClaimDate($termId, 'tomevexa_author_death_date', $entity, 'P570');
        $title = (string) ($entity['sitelinks']['itwiki']['title'] ?? '');
        if ($title !== '') $this->hydrateWikipedia($termId, $title);
        $image = (string) ($entity['claims']['P18'][0]['mainsnak']['datavalue']['value'] ?? '');
        if ($image !== '') $this->hydrateCommonsImage($termId, $image);
    }

    private function saveClaimDate(int $termId, string $meta, array $entity, string $property): void
    {
        $time = (string) ($entity['claims'][$property][0]['mainsnak']['datavalue']['value']['time'] ?? '');
        if (preg_match('/^[+-](\d{4})-(\d{2})-(\d{2})T/', $time, $m)) update_term_meta($termId, $meta, "$m[1]-$m[2]-$m[3]");
    }

    private function hydrateWikipedia(int $termId, string $title): void
    {
        $response = wp_remote_get('https://it.wikipedia.org/api/rest_v1/page/summary/' . rawurlencode(str_replace(' ', '_', $title)), ['timeout'=>8, 'user-agent'=>'Tomevexa Book Catalog/' . TOMEVEXA_VERSION]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return;
        $data = json_decode(wp_remote_retrieve_body($response), true);
        $extract = sanitize_textarea_field((string) ($data['extract'] ?? ''));
        if ($extract !== '') update_term_meta($termId, 'tomevexa_author_bio', $extract);
        $source = esc_url_raw((string) ($data['content_urls']['desktop']['page'] ?? ''));
        if ($source !== '') update_term_meta($termId, 'tomevexa_author_profile_source', $source);
    }

    private function hydrateCommonsImage(int $termId, string $filename): void
    {
        $response = wp_remote_get(add_query_arg(['action'=>'query','format'=>'json','prop'=>'imageinfo','iiprop'=>'url|extmetadata','titles'=>'File:' . $filename,'origin'=>'*'], 'https://commons.wikimedia.org/w/api.php'), ['timeout'=>8, 'user-agent'=>'Tomevexa Book Catalog/' . TOMEVEXA_VERSION]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return;
        $data = json_decode(wp_remote_retrieve_body($response), true);
        $page = reset($data['query']['pages'] ?? []);
        $info = $page['imageinfo'][0] ?? [];
        $meta = $info['extmetadata'] ?? [];
        $url = esc_url_raw((string) ($info['thumburl'] ?? $info['url'] ?? ''));
        if ($url === '') return;
        update_term_meta($termId, 'tomevexa_author_photo', $url);
        update_term_meta($termId, 'tomevexa_author_photo_source', 'https://commons.wikimedia.org/wiki/File:' . rawurlencode(str_replace(' ', '_', $filename)));
        update_term_meta($termId, 'tomevexa_author_photo_author', sanitize_text_field(wp_strip_all_tags((string) ($meta['Artist']['value'] ?? ''))));
        update_term_meta($termId, 'tomevexa_author_photo_license', sanitize_text_field(wp_strip_all_tags((string) ($meta['LicenseShortName']['value'] ?? ''))));
    }

    public function template(string $template): string
    {
        if (!is_tax('tomevexa_author')) return $template;
        $pluginTemplate = TOMEVEXA_PLUGIN_DIR . 'templates/taxonomy-tomevexa_author.php';
        return is_readable($pluginTemplate) ? $pluginTemplate : $template;
    }
}
