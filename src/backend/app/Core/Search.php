<?php
declare(strict_types=1);
namespace App\Core;
use App\Models\SearchDocumentRepository;
final class Search
{
    public static function alias(): string
    {
        $name=config('search')['alias'];
        if(!preg_match('/^[a-z][a-z0-9_-]{1,63}$/D',$name))throw new \InvalidArgumentException('Неверное имя индекса');
        return $name;
    }
    public static function request(string $method,string $path,mixed $body=null,array $allow=[200],float $timeout=1): array
    {
        if(!function_exists('curl_init'))throw new SearchException('Расширение curl не установлено',503);
        $cfg=config('search');$ch=curl_init(rtrim($cfg['url'],'/').$path);
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,
            CURLOPT_CONNECTTIMEOUT_MS=>500,CURLOPT_TIMEOUT_MS=>(int)($timeout*1000),
            CURLOPT_HTTPHEADER=>['Content-Type: '.(is_string($body)?'application/x-ndjson':'application/json')]]);
        if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,is_string($body)?$body:json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$error=curl_error($ch);unset($ch);
        if($raw===false || $status>=500 || $status===429)throw new SearchException('OpenSearch недоступен: '.$error,503);
        $json=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if(!in_array($status,$allow,true))throw new SearchException('OpenSearch HTTP '.$status.': '.json_encode($json['error']??$json,JSON_UNESCAPED_UNICODE),$status);
        return ['status'=>$status,'json'=>$json];
    }
    public static function ping(): array
    {
        return self::request('GET','/')['json'];
    }
    public static function mapping(): array
    {
        return ['settings'=>['number_of_shards'=>1,'number_of_replicas'=>0],
            'mappings'=>['dynamic'=>'strict','properties'=>[
                'id'=>['type'=>'integer'],'title'=>['type'=>'text','analyzer'=>'russian'],
                'description'=>['type'=>'text','analyzer'=>'russian'],
                'category_title'=>['type'=>'text','analyzer'=>'russian'],
                'category_id'=>['type'=>'integer'],'available'=>['type'=>'boolean'],
                'price'=>['type'=>'double'],'indexed_at'=>['type'=>'date'],
            ]]];
    }
    public static function bulk(string $index,array $documents,bool $requireAlias=false): void
    {
        if(!$documents)return;
        $ndjson='';
        foreach($documents as $doc){
            $ndjson.=json_encode(['index'=>['_index'=>$index,'_id'=>(string)$doc['id']]],JSON_THROW_ON_ERROR)."\n";
            $ndjson.=json_encode($doc,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)."\n";
        }
        $result=self::request('POST','/_bulk'.($requireAlias?'?require_alias=true':''),$ndjson,[200],30)['json'];
        if($result['errors']??false)throw new SearchException('Ошибка пакетной индексации: '.json_encode(array_column(array_column($result['items'],'index'),'error'),JSON_UNESCAPED_UNICODE),500);
    }
    public static function reindexAll(): array
    {
        $pdo=Database::connection();$key=config('cache')['prefix'].Queue::key('default');
        $stmt=$pdo->prepare('SELECT pg_try_advisory_lock(hashtextextended(:name,0))');$stmt->execute(['name'=>$key]);
        if(!$stmt->fetchColumn())throw new \RuntimeException('Остановите воркер перед полной переиндексацией');
        $alias=self::alias();$index=$alias.'_v'.gmdate('YmdHis').'_'.bin2hex(random_bytes(3));$created=false;$switched=false;$start=microtime(true);$count=0;
        try {
            $old=self::request('GET','/_alias/'.$alias,null,[200,404])['json'];
            $oldIndices=isset($old['error'])?[]:array_keys($old);
            self::request('PUT','/'.$index,self::mapping());$created=true;
            self::request('PUT','/'.$index.'/_settings',['index'=>['refresh_interval'=>'-1']]);
            $repo=new SearchDocumentRepository();$after=0;
            while($batch=$repo->batch($after)){
                self::bulk($index,$batch);$count+=count($batch);$after=end($batch)['id'];
            }
            self::request('PUT','/'.$index.'/_settings',['index'=>['refresh_interval'=>'1s']]);
            self::request('POST','/'.$index.'/_refresh',null,[200],30);
            $actions=[];foreach($oldIndices as $oldIndex)$actions[]=['remove'=>['index'=>$oldIndex,'alias'=>$alias]];
            $actions[]=['add'=>['index'=>$index,'alias'=>$alias]];
            self::request('POST','/_aliases',['actions'=>$actions]);$switched=true;
            foreach($oldIndices as $oldIndex){
                try{self::request('DELETE','/'.rawurlencode($oldIndex));}catch(\Throwable $e){error_log($e->getMessage());}
            }
            return ['index'=>$index,'documents'=>$count,'seconds'=>microtime(true)-$start,'documents_per_second'=>$count/max(.001,microtime(true)-$start)];
        } catch(\Throwable $e){
            if($created&&!$switched){try{self::request('DELETE','/'.$index);}catch(\Throwable){}}
            throw $e;
        } finally {$pdo->prepare('SELECT pg_advisory_unlock(hashtextextended(:name,0))')->execute(['name'=>$key]);}
    }
    public static function indexDocument(array $doc): void
    {
        self::request('PUT','/'.self::alias().'/_doc/'.$doc['id'].'?refresh=wait_for&require_alias=true',$doc,[200,201],15);
    }
    public static function deleteDocument(int $id): void
    {
        $result=self::request('DELETE','/'.self::alias().'/_doc/'.$id.'?refresh=wait_for',null,[200,404],15)['json'];
        if(isset($result['error']))throw new SearchException('Индекс поиска не создан',404);
    }
    public static function search(string $q,array $filters): array
    {
        $filter=[];
        foreach(['category_id','available'] as $field)if(isset($filters[$field]))$filter[]=['term'=>[$field=>$filters[$field]]];
        $body=['from'=>$filters['offset'],'size'=>$filters['limit'],'track_total_hits'=>true,
            'query'=>['bool'=>['must'=>[['multi_match'=>['query'=>$q,'fields'=>['title^3','category_title^2','description'],'fuzziness'=>'AUTO','operator'=>'and']]],'filter'=>$filter]],
            'highlight'=>['encoder'=>'html','pre_tags'=>['<mark>'],'post_tags'=>['</mark>'],
                'fields'=>['title'=>(object)[],'category_title'=>(object)[],'description'=>(object)[]]]];
        $data=self::request('POST','/'.self::alias().'/_search',$body)['json'];$results=[];
        foreach($data['hits']['hits'] as $hit)$results[]=$hit['_source']+['score'=>$hit['_score'],'highlight'=>(object)($hit['highlight']??[])];
        return ['total'=>(int)$data['hits']['total']['value'],'engine'=>'opensearch','results'=>$results];
    }
}
