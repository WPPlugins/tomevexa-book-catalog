<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Books;
use Tomevexa\BookCatalog\API\AmazonCreators;
use Tomevexa\BookCatalog\API\PublicBooks;
defined('ABSPATH') || exit;

final class ImportQueue
{
    public const HOOK='tomevexa_process_import_job';
    public function __construct(private AmazonCreators $amazon, private PublicBooks $public, private Repository $repository) {}
    public function register(): void { add_action(self::HOOK, [$this,'process'],10,1); }
    public function create(array $items, bool $force, int $userId): string {
        $id=wp_generate_uuid4(); $job=['id'=>$id,'user_id'=>$userId,'status'=>'queued','items'=>array_values($items),'index'=>0,'force'=>$force,'read'=>count($items),'imported'=>0,'updated'=>0,'skipped'=>0,'errors'=>0,'details'=>[],'sources'=>[],'created_at'=>current_time('mysql'),'updated_at'=>current_time('mysql')];
        update_option('tomevexa_import_job_'.$id,$job,false); $this->addHistory($job); wp_schedule_single_event(time()+1,self::HOOK,[$id]); return $id;
    }
    public function get(string $id): array { $v=get_option('tomevexa_import_job_'.$id,[]); return is_array($v)?$v:[]; }
    public function process(string $id): void {
        $lock='tomevexa_import_lock_'.$id; if(get_transient($lock)) return; set_transient($lock,1,60);
        $job=$this->get($id); if(!$job||in_array($job['status']??'',['done','failed','cancelled'],true)){delete_transient($lock);return;} $job['status']='running'; $limit=5; $end=min(count($job['items']),((int)$job['index'])+$limit);
        for($i=(int)$job['index'];$i<$end;$i++){ $line=(string)$job['items'][$i]; $book=$this->resolve($line); if(is_wp_error($book)){ $job['errors']++; $job['details'][]=$line.' — '.$book->get_error_message(); continue; }
            $source=sanitize_key((string)($book['source']??'unknown')); $job['sources'][$source]=(int)($job['sources'][$source]??0)+1;
            $result=!empty($job['force'])?$this->repository->importWithStatus($book):$this->repository->import($book);
            if(is_wp_error($result)){ if($result->get_error_code()==='book_exists'){$job['skipped']++;$job['details'][]=$line.' — '.__('già presente','tomevexa-book-catalog');}else{$job['errors']++;$job['details'][]=$line.' — '.$result->get_error_message();} }
            elseif(is_array($result)){ !empty($result['created'])?$job['imported']++:$job['updated']++; $job['details'][]=$line.' — '.(!empty($result['created'])?__('importato','tomevexa-book-catalog'):__('aggiornato','tomevexa-book-catalog')); }
            else { $job['imported']++; $job['details'][]=$line.' — '.__('importato','tomevexa-book-catalog'); }
        }
        $job['index']=$end; $job['updated_at']=current_time('mysql'); if($end>=count($job['items'])){$job['status']='done';$this->addHistory($job);}else{wp_schedule_single_event(time()+2,self::HOOK,[$id]);}
        update_option('tomevexa_import_job_'.$id,$job,false); delete_transient($lock);
    }
    private function resolve(string $line): array|\WP_Error {
        $asin=$this->asin($line); $isbn=$this->isbn($line);
        if($asin!==''){ $r=$this->amazon->findByAsin($asin); if(!is_wp_error($r))return $r; }
        $public=$this->public->find($isbn!==''?$isbn:$line);
        if(!is_wp_error($public)) return $public;
        if($isbn!==''){ $amazon=$this->amazon->findByIsbn($isbn); if(!is_wp_error($amazon))return $amazon; }
        if($asin===''){ $amazon=$this->amazon->findByTitle($line); if(!is_wp_error($amazon))return $amazon; }
        return $public;
    }
    private function asin(string $v): string { $c=strtoupper(preg_replace('/[^A-Z0-9]/i','',$v)??''); if(!str_contains($v,'/')&&strlen($c)===10&&preg_match('/[A-Z]/',$c))return $c; return preg_match('~/(?:dp|gp/product)/([A-Z0-9]{10})(?:[/?]|$)~i',$v,$m)?strtoupper($m[1]):''; }
    private function isbn(string $v): string { $c=preg_replace('/[^0-9Xx]/','',$v)??''; return in_array(strlen($c),[10,13],true)?strtoupper($c):''; }
    private function addHistory(array $job): void { $h=get_option('tomevexa_import_history',[]); $h=is_array($h)?$h:[]; $h[$job['id']]=array_intersect_key($job,array_flip(['id','status','read','imported','updated','skipped','errors','sources','created_at','updated_at'])); update_option('tomevexa_import_history',array_slice($h,-20,null,true),false); }
}
