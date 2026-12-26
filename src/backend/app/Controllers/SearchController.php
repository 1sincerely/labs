<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Search;
use App\Core\SearchException;
use App\Core\Events;
use App\Models\SearchDocumentRepository;
final class SearchController
{
    public static function filters(array $input): array
    {
        foreach(['q','category_id','available','limit','offset'] as $key)if(isset($input[$key])&&!is_string($input[$key]))validationError([$key=>'Ожидается строка']);
        $q=trim($input['q']??'');
        if($q===''||mb_strlen($q)>200)validationError(['q'=>'Введите от 1 до 200 символов']);
        $result=['q'=>$q,'limit'=>10,'offset'=>0];
        foreach(['category_id'=>[1,2147483647],'limit'=>[1,50],'offset'=>[0,9999]] as $key=>[$min,$max]){
            if(!isset($input[$key]))continue;$value=$input[$key];
            if(!ctype_digit($value)||strlen($value)>10||(int)$value<$min||(int)$value>$max)validationError([$key=>'Недопустимое число']);
            $result[$key]=(int)$value;
        }
        if($result['limit']+$result['offset']>10000)validationError(['offset'=>'Слишком глубокая страница']);
        if(isset($input['available'])){
            if(!in_array($input['available'],['true','false'],true))validationError(['available'=>'Укажите true или false']);
            $result['available']=$input['available']==='true';
        }
        return $result;
    }
    public function index(): void
    {
        require_auth();$filters=self::filters($_GET);$start=microtime(true);
        if(!config('search')['enabled'] || config('debug')&&($_SERVER['HTTP_X_SEARCH_MODE']??'')==='postgres'){
            $data=(new SearchDocumentRepository())->fallback($filters['q'],$filters);
        } else {
            try{$data=Search::search($filters['q'],$filters);}
            catch(SearchException $e){
                if($e->getCode()!==503)throw $e;
                error_log($e->getMessage());$data=(new SearchDocumentRepository())->fallback($filters['q'],$filters);
            }
        }
        $data['took_ms']=round((microtime(true)-$start)*1000,2);
        if(!$data['total'])$data['message']='Ничего не найдено';
        Events::log('search','Поиск по меню',['query'=>mb_substr($filters['q'],0,200),'found'=>$data['total'],
            'took_ms'=>$data['took_ms'],'engine'=>$data['engine']]);
        header('X-Search-Engine: '.$data['engine']);json($data);
    }
}
