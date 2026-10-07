<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Books;
use Tomevexa\BookCatalog\Config;
use Tomevexa\BookCatalog\CPT\BookPostType;
defined('ABSPATH') || exit;

final class Repository
{
    private BookIdentity $identity;
    public function __construct(private Config $config, private ?CoverManager $coverManager = null)
    {
        $this->coverManager ??= new CoverManager();
        $this->identity = new BookIdentity();
    }

    public function import(array $book, bool $forceUpdate = false): int|\WP_Error
    {
        if (empty($book['title'])) return new \WP_Error('missing_title', __('Il libro non contiene un titolo.', 'tomevexa-book-catalog'));
        $existing = $this->findExistingBook($book);
        if ($existing && !$forceUpdate && !$this->config->overwriteExisting()) return new \WP_Error('book_exists', __('Il libro è già presente nel catalogo.', 'tomevexa-book-catalog'), ['post_id'=>$existing]);
        $description=(string)($book['description']??'');
        $postarr=['post_type'=>BookPostType::POST_TYPE,'post_title'=>$this->identity->displayTitle($book),'post_content'=>$description,'post_excerpt'=>wp_trim_words(wp_strip_all_tags($description),35)];
        if($existing)$postarr['ID']=$existing; else $postarr['post_status']='draft';
        $postId=wp_insert_post(wp_slash($postarr),true); if(is_wp_error($postId))return $postId;
        $this->saveMetadata((int)$postId,$book);
        if(!empty($book['authors']))wp_set_object_terms($postId,$book['authors'],'tomevexa_author');
        if(!empty($book['categories']))wp_set_object_terms($postId,$book['categories'],'tomevexa_category');
        if(!empty($book['publisher']))wp_set_object_terms($postId,[$book['publisher']],'tomevexa_publisher');
        if(!empty($book['source']))update_post_meta($postId,'_tomevexa_import_source',sanitize_key((string)$book['source']));
        update_post_meta($postId,'_tomevexa_last_import_at',current_time('mysql'));
        $this->maybeImportCover((int)$postId,(string)($book['cover_url']??''));
        return (int)$postId;
    }

    public function importWithStatus(array $book): array|\WP_Error
    {
        if(empty($book['title']))return new \WP_Error('missing_title',__('Il libro non contiene un titolo.','tomevexa-book-catalog'));
        $existing=$this->findExistingBook($book); $created=$existing===0;
        if($existing)$book=$this->mergeWithExisting($existing,$book);
        $postId=$this->import($book,true); if(is_wp_error($postId))return $postId;
        return ['post_id'=>$postId,'created'=>$created];
    }

    private function mergeWithExisting(int $postId,array $book): array
    {
        foreach(['isbn_10','isbn_13','amazon_asin','subtitle','published_date','page_count','language','format','cover_url','amazon_url','ibs_url','source_url'] as $field){
            if(empty($book[$field]))$book[$field]=(string)get_post_meta($postId,'_tomevexa_'.$field,true);
        }
        if(empty($book['title']))$book['title']=get_the_title($postId);
        if(empty($book['description']))$book['description']=(string)get_post_field('post_content',$postId);
        if(empty($book['authors'])){$terms=wp_get_post_terms($postId,'tomevexa_author',['fields'=>'names']);if(!is_wp_error($terms))$book['authors']=$terms;}
        return $book;
    }

    public function updatePost(int $postId,array $book): int|\WP_Error
    {
        if($postId<=0||get_post_type($postId)!==BookPostType::POST_TYPE)return new \WP_Error('invalid_book',__('Libro non valido.','tomevexa-book-catalog'));
        $book['amazon_asin']=(string)($book['amazon_asin']??get_post_meta($postId,'_tomevexa_amazon_asin',true));
        $description=(string)($book['description']??'');
        $postarr=['ID'=>$postId,'post_type'=>BookPostType::POST_TYPE,'post_title'=>!empty($book['title'])?$this->identity->displayTitle($book):get_the_title($postId),'post_content'=>$description,'post_excerpt'=>wp_trim_words(wp_strip_all_tags($description),35)];
        $updated=wp_update_post(wp_slash($postarr),true);if(is_wp_error($updated))return $updated;
        $this->saveMetadata($postId,$book);
        if(!empty($book['authors']))wp_set_object_terms($postId,$book['authors'],'tomevexa_author');
        if(!empty($book['categories']))wp_set_object_terms($postId,$book['categories'],'tomevexa_category');
        if(!empty($book['publisher']))wp_set_object_terms($postId,[$book['publisher']],'tomevexa_publisher');
        update_post_meta($postId,'_tomevexa_last_manual_update',current_time('mysql'));
        return $postId;
    }

    private function saveMetadata(int $postId,array $book): void
    {
        foreach(['isbn_10','isbn_13','amazon_asin','subtitle','published_date','page_count','language','format','cover_url','amazon_url','ibs_url','source_url'] as $field){
            $value=$book[$field]??'';
            if($field==='page_count' && absint($value)<1)$value='';
            update_post_meta($postId,'_tomevexa_'.$field,$value);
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

    public function findExistingBook(array $book): int
    {
        $isbn=(string)(($book['isbn_13']??'')?:($book['isbn_10']??''));
        $strong=$this->findExisting($isbn,(string)($book['amazon_asin']??''));
        if($strong>0)return $strong;
        $incoming=$this->identity->titleIdentity($book); $title=$this->identity->normalizeText($incoming['base_title']);
        if($title==='')return 0;
        $authors=array_values(array_filter(array_map(fn($v):string=>$this->identity->normalizeText((string)$v),(array)($book['authors']??[]))));
        $query=new \WP_Query(['post_type'=>BookPostType::POST_TYPE,'post_status'=>'any','fields'=>'ids','posts_per_page'=>50,'s'=>(string)$incoming['base_title'],'no_found_rows'=>true]);
        foreach((array)$query->posts as $candidate){
            $candidate=(int)$candidate;
            $existing=['title'=>(string)get_the_title($candidate),'subtitle'=>(string)get_post_meta($candidate,'_tomevexa_subtitle',true),'description'=>(string)get_post_field('post_content',$candidate),'volume_number'=>absint(get_post_meta($candidate,'_tomevexa_volume_number',true))];
            $eid=$this->identity->titleIdentity($existing);
            if($this->identity->normalizeText($eid['base_title'])!==$title)continue;
            if($incoming['volume']>0 && $eid['volume']>0 && $incoming['volume']!==$eid['volume'])continue;
            if($authors){$terms=wp_get_post_terms($candidate,'tomevexa_author',['fields'=>'names']);if(is_wp_error($terms))continue;$existingAuthors=array_values(array_filter(array_map(fn($v):string=>$this->identity->normalizeText((string)$v),(array)$terms)));if(!array_intersect($authors,$existingAuthors))continue;}
            return $candidate;
        }
        return 0;
    }

    private function findExisting(string $isbn,string $amazonAsin): int
    {
        $meta=[];if($isbn!=='')$meta[]=['key'=>strlen($isbn)===13?'_tomevexa_isbn_13':'_tomevexa_isbn_10','value'=>$isbn];if($amazonAsin!=='')$meta[]=['key'=>'_tomevexa_amazon_asin','value'=>$amazonAsin];if(!$meta)return 0;
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Exact identifier lookup on plugin-owned metadata.
        $query=new \WP_Query(['post_type'=>BookPostType::POST_TYPE,'post_status'=>'any','fields'=>'ids','posts_per_page'=>1,'meta_query'=>array_merge(['relation'=>'OR'],$meta),'no_found_rows'=>true]);
        return (int)($query->posts[0]??0);
    }
}
