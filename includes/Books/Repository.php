<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Books;
use Tomevexa\BookCatalog\Config;
use Tomevexa\BookCatalog\CPT\BookPostType;
defined('ABSPATH') || exit;

final class Repository
{
    private BookIdentity $identity;
    private IdentifierRegistry $registry;
    public function __construct(private Config $config, private ?CoverManager $coverManager = null)
    {
        $this->coverManager ??= new CoverManager();
        $this->identity = new BookIdentity();
        $this->registry = new IdentifierRegistry();
    }

    public function import(array $book, bool $forceUpdate = false): int|\WP_Error
    {
        if (empty($book['title'])) return new \WP_Error('missing_title', __('Il libro non contiene un titolo.', 'tomevexa-book-catalog'));
        $validation = $this->validateIncoming($book);
        if (is_wp_error($validation)) return $validation;
        $existing = $this->resolveExisting($book);
        if (is_wp_error($existing)) return $existing;
        if ($existing && !$forceUpdate && !$this->config->overwriteExisting()) return new \WP_Error('book_exists', __('Il libro è già presente nel catalogo.', 'tomevexa-book-catalog'), ['post_id'=>$existing]);
        if ($existing) {
            if (get_current_user_id() && !current_user_can('edit_post', $existing)) return new \WP_Error('book_permission', __('Permessi insufficienti per aggiornare il libro esistente.', 'tomevexa-book-catalog'));
            $book = $this->mergeWithExisting($existing, $book);
        }
        $description=(string)($book['description']??'');
        $postarr=['post_type'=>BookPostType::POST_TYPE,'post_title'=>$this->identity->displayTitle($book),'post_content'=>$description,'post_excerpt'=>wp_trim_words(wp_strip_all_tags($description),35)];
        if($existing)$postarr['ID']=$existing; else $postarr['post_status']='draft';
        // wp_update_post merges the existing record and retains its publication status.
        $postId=$existing ? wp_update_post(wp_slash($postarr),true) : wp_insert_post(wp_slash($postarr),true); if(is_wp_error($postId))return $postId;
        $this->saveMetadata((int)$postId,$book);
        if(!empty($book['authors']))wp_set_object_terms($postId,$book['authors'],'tomevexa_author');
        if(!empty($book['categories']))wp_set_object_terms($postId,$book['categories'],'tomevexa_category');
        if(!empty($book['publisher']))wp_set_object_terms($postId,[$book['publisher']],'tomevexa_publisher');
        if(!empty($book['source']))update_post_meta($postId,'_tomevexa_import_source',sanitize_key((string)$book['source']));
        update_post_meta($postId,'_tomevexa_last_import_at',current_time('mysql'));
        $this->registry->sync((int) $postId);
        $this->maybeImportCover((int)$postId,(string)($book['cover_url']??''));
        return (int)$postId;
    }

    public function importWithStatus(array $book): array|\WP_Error
    {
        if(empty($book['title']))return new \WP_Error('missing_title',__('Il libro non contiene un titolo.','tomevexa-book-catalog'));
        $existing=$this->resolveExisting($book); if(is_wp_error($existing))return $existing; $created=$existing===0;
        $postId=$this->import($book,true); if(is_wp_error($postId))return $postId;
        return ['post_id'=>$postId,'created'=>$created];
    }

    private function mergeWithExisting(int $postId,array $book): array
    {
        foreach(['isbn_10','isbn_13','amazon_asin','subtitle','published_date','page_count','language','format','cover_url','amazon_url','ibs_url','source_url'] as $field){
            if(empty($book[$field]))$book[$field]=(string)get_post_meta($postId,'_tomevexa_'.$field,true);
        }
        if(empty($book['title']))$book['title']=get_the_title($postId);
        if(empty($book['volume_number']))$book['volume_number']=(int)get_post_meta($postId,'_tomevexa_volume_number',true);
        if(empty($book['description'])) {
            $book['description']=(string)(get_post_field('post_content',$postId) ?: get_post_field('post_excerpt',$postId) ?: get_post_meta($postId,'_tomevexa_description',true));
            $book['description_source']=(string)get_post_meta($postId,'_tomevexa_description_source',true);
        }
        if(empty($book['authors'])){$terms=wp_get_post_terms($postId,'tomevexa_author',['fields'=>'names']);if(!is_wp_error($terms))$book['authors']=$terms;}
        return $book;
    }

    public function updatePost(int $postId,array $book): int|\WP_Error
    {
        if($postId<=0||get_post_type($postId)!==BookPostType::POST_TYPE)return new \WP_Error('invalid_book',__('Libro non valido.','tomevexa-book-catalog'));
        if(get_current_user_id()&&!current_user_can('edit_post',$postId))return new \WP_Error('book_permission',__('Permessi insufficienti per aggiornare il libro esistente.','tomevexa-book-catalog'));
        $validation = $this->validateIncoming($book);
        if (is_wp_error($validation)) return $validation;
        $known = $this->registry->snapshot($postId);
        if (count(Isbn::editions($known)) > 1 || count(Isbn::editions($book)) > 1 || (Isbn::editions($known) && Isbn::editions($book) && !array_intersect(Isbn::editions($known), Isbn::editions($book)))) {
            return new \WP_Error('book_edition_conflict', __('L’aggiornamento riguarda un’edizione diversa. Nessun dato modificato.', 'tomevexa-book-catalog'));
        }
        $otherOwners = array_diff($this->registry->owners($book), [$postId]);
        if ($otherOwners) return $this->conflict(array_values($otherOwners));
        $book = $this->mergeWithExisting($postId, $book);
        $description=(string)($book['description']??'');
        $postarr=['ID'=>$postId,'post_type'=>BookPostType::POST_TYPE,'post_title'=>!empty($book['title'])?$this->identity->displayTitle($book):get_the_title($postId),'post_content'=>$description,'post_excerpt'=>wp_trim_words(wp_strip_all_tags($description),35)];
        $updated=wp_update_post(wp_slash($postarr),true);if(is_wp_error($updated))return $updated;
        $this->saveMetadata($postId,$book);
        if(!empty($book['authors']))wp_set_object_terms($postId,$book['authors'],'tomevexa_author');
        if(!empty($book['categories']))wp_set_object_terms($postId,$book['categories'],'tomevexa_category');
        if(!empty($book['publisher']))wp_set_object_terms($postId,[$book['publisher']],'tomevexa_publisher');
        if(!empty($book['source']))update_post_meta($postId,'_tomevexa_import_source',sanitize_key((string)$book['source']));
        $this->registry->sync($postId);
        update_post_meta($postId,'_tomevexa_last_manual_update',current_time('mysql'));
        return $postId;
    }

    /** Reject invalid incoming provider identifiers without rewriting legacy editorial values. */
    private function validateIncoming(array $book): bool|\WP_Error
    {
        if (count(Isbn::editions($book)) > 1) return $this->conflict([]);
        foreach (['isbn_10'=>10,'isbn_13'=>13] as $field=>$length) {
            $value = trim((string)($book[$field]??''));
            if ($value !== '' && strlen(Isbn::clean($value)) !== $length) {
                return new \WP_Error('invalid_book_isbn', __('La fonte contiene un ISBN non valido. Nessun libro modificato.', 'tomevexa-book-catalog'));
            }
        }
        return true;
    }

    private function saveMetadata(int $postId,array $book): void
    {
        foreach(['isbn_10','isbn_13','amazon_asin','subtitle','published_date','page_count','language','format','cover_url','amazon_url','ibs_url','source_url'] as $field){
            $value=$book[$field]??'';
            if($field==='page_count' && absint($value)<1)$value='';
            if(in_array($field,['isbn_10','isbn_13'],true) && Isbn::clean((string)$value)!=='') $value=Isbn::clean((string)$value);
            update_post_meta($postId,'_tomevexa_'.$field,$value);
        }
        if (!empty($book['description'])) {
            $source = sanitize_key((string)($book['description_source'] ?? $book['source'] ?? ''));
            if ($source !== '') update_post_meta($postId,'_tomevexa_description_source',$source);
            else delete_post_meta($postId,'_tomevexa_description_source');
        }
        $volume=$this->identity->volumeNumber($book);
        update_post_meta($postId,'_tomevexa_volume_number',$volume>0?(string)$volume:'');
    }

    private function maybeImportCover(int $postId,string $url): void
    {
        if($url===''||has_post_thumbnail($postId)||!wp_http_validate_url($url))return;
        $attachmentId=$this->coverManager->importFromUrl($postId,$url);
        if(is_wp_error($attachmentId))update_post_meta($postId,'_tomevexa_cover_import_error',sanitize_text_field($attachmentId->get_error_message()));
    }

    /** Preserve the public int-returning API used by companion plugins. */
    public function findExistingBook(array $book): int
    {
        $result = $this->resolveExisting($book);
        return is_wp_error($result) ? 0 : $result;
    }

    private function conflict(array $ids): \WP_Error
    {
        return new \WP_Error('book_identity_conflict', __('Identificativi in conflitto: controlla le schede nel registro. Nessun libro modificato.', 'tomevexa-book-catalog'), ['post_ids'=>$ids]);
    }

    private function resolveExisting(array $book): int|\WP_Error
    {
        $editions = Isbn::editions($book);
        if (count($editions) > 1) return $this->conflict([]);
        $owners = $this->registry->owners($book);
        if (count($owners) > 1) return $this->conflict($owners);
        if ($owners) {
            $known = $this->registry->snapshot($owners[0]);
            $knownEditions = Isbn::editions($known);
            if (count($knownEditions) > 1 || ($editions && $knownEditions && !array_intersect($editions, $knownEditions))) return $this->conflict($owners);
            return $owners[0];
        }
        $incoming = $this->identity->titleIdentity($book);
        $title = $this->identity->normalizeText($incoming['base_title']);
        $authors = array_values(array_filter(array_map(fn($v): string => $this->identity->normalizeText((string)$v), (array)($book['authors']??[]))));
        if ($title === '' || !$authors) return 0;
        $query = new \WP_Query(['post_type'=>BookPostType::POST_TYPE,'post_status'=>['publish','draft','pending','private','future'],'fields'=>'ids','posts_per_page'=>50,'s'=>(string)$incoming['base_title'],'no_found_rows'=>true]);
        $candidates = [];
        foreach ($query->posts as $id) {
            $id = (int) $id;
            $known = $this->registry->snapshot($id);
            $identity = $this->identity->titleIdentity($known);
            if ($this->identity->normalizeText($identity['base_title']) !== $title || $identity['volume'] !== $incoming['volume']) continue;
            $knownAuthors = array_values(array_filter(array_map(fn($v): string => $this->identity->normalizeText((string)$v), (array)$known['authors'])));
            if (!array_intersect($authors, $knownAuthors)) continue;
            // Same work does not mean same edition. Never merge different ISBNs/ASINs.
            if ($this->registry->strongKeys($book) && $this->registry->strongKeys($known)) continue;
            $candidates[] = $id;
        }
        if (count($candidates) > 1) return $this->conflict($candidates);
        return $candidates[0] ?? 0;
    }
}
