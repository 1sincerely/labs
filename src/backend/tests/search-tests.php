<?php
require dirname(__DIR__).'/bin/bootstrap.php';
require BASE_PATH.'/bin/reset-db.php';
use App\Core\Search;
use App\Core\SearchException;
use App\Core\Queue;
use App\Core\Database;
use App\Jobs\Jobs;
use App\Models\SearchDocumentRepository;
$base=rtrim($argv[1]??'http://127.0.0.1:8000','/');$passed=0;$failed=0;
function check(string $label,bool $ok): void {
    global $passed,$failed;$ok?$passed++:$failed++;echo ($ok?'PASS: ':'FAIL: ').$label."\n";
}
function req(string $method,string $path,mixed $body=null,?string $token=null,bool $postgres=false): array {
    global $base;$ch=curl_init($base.$path);$headers=['Content-Type: application/json'];
    if($token)$headers[]='Authorization: Bearer '.$token;
    if($postgres)$headers[]='X-Search-Mode: postgres';
    $responseHeaders=[];
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_TIMEOUT=>30,CURLOPT_HTTPHEADER=>$headers,
        CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$responseHeaders){if(str_contains($line,':')){[$k,$v]=explode(':',$line,2);$responseHeaders[strtolower($k)]=trim($v);}return strlen($line);}]);
    if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body,JSON_UNESCAPED_UNICODE));
    $raw=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);unset($ch);
    return ['code'=>$code,'json'=>json_decode($raw,true),'headers'=>$responseHeaders,'raw'=>$raw];
}
function searchFor(string $q,array $filters=[],bool $postgres=false): array {
    global $admin;return req('GET','/api/search?'.http_build_query(['q'=>$q]+$filters),null,$admin,$postgres);
}
function hasId(array $response,int $id): bool {
    return in_array($id,array_column($response['json']['results']??[],'id'),true);
}
function worker(): int {
    $proc=proc_open([PHP_BINARY,'-c',php_ini_loaded_file(),BASE_PATH.'/bin/worker.php','--until-empty'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    fclose($pipes[0]);echo stream_get_contents($pipes[1]);fclose($pipes[1]);echo stream_get_contents($pipes[2]);fclose($pipes[2]);return proc_close($proc);
}
$admin=req('POST','/api/auth/login',['email'=>'admin@example.test','password'=>'123456'])['json']['token'];
$waiter=req('POST','/api/auth/login',['email'=>'ivan@example.test','password'=>'123456'])['json']['token'];
check('OpenSearch 2 отвечает',str_starts_with(Search::ping()['version']['number'],'2.'));
check('Поиск требует токен',req('GET','/api/search?q='.rawurlencode('борщ'))['code']===401);
check('Поиск доступен официанту',req('GET','/api/search?q='.rawurlencode('борщ'),null,$waiter)['code']===200);
$mapping=Search::request('GET','/'.Search::alias().'/_mapping')['json'];$properties=reset($mapping)['mappings']['properties'];
check('Название использует russian',$properties['title']['analyzer']==='russian');
check('Описание и категория используют russian',$properties['description']['analyzer']==='russian'&&$properties['category_title']['analyzer']==='russian');
check('Типы фильтров заданы явно',$properties['available']['type']==='boolean'&&$properties['category_id']['type']==='integer');
$analysis=Search::request('POST','/'.Search::alias().'/_analyze',['analyzer'=>'russian','text'=>'форма формы формой'])['json'];
check('Анализатор сводит словоформы к основе',count(array_unique(array_column($analysis['tokens'],'token')))===1);
$old=Search::request('GET','/_alias/'.Search::alias())['json'];$oldName=array_key_first($old);
Search::reindexAll();$new=Search::request('GET','/_alias/'.Search::alias())['json'];
check('Полная переиндексация переключает псевдоним',array_key_first($new)!==$oldName);
$indices=Search::request('GET','/_cat/indices/'.Search::alias().'_v*?format=json')['json'];
check('Старый индекс удалён',count($indices)===1);
check('Индекс содержит исходные шесть блюд',Search::request('GET','/'.Search::alias().'/_count')['json']['count']===6);
check('Словоформа борща находит Борщ',hasId(searchFor('борща'),1));
check('ILIKE не находит Борщ по словоформе',!hasId(searchFor('борща',[],true),1));
check('Опечатка борш находит Борщ',hasId(searchFor('борш'),1));
check('Поиск по описанию находит говядину',hasId(searchFor('говядина'),1)&&hasId(searchFor('говядина'),3));
check('Поиск по категории находит напитки',hasId(searchFor('напитки'),5));
$empty=searchFor('абракадабра');
check('Пустой результат: 200 и сообщение',$empty['code']===200&&$empty['json']['total']===0&&isset($empty['json']['message']));
check('В ответе есть движок и время',$empty['json']['engine']==='opensearch'&&isset($empty['json']['took_ms']));
$before=Queue::stats()['waiting'];
$created=req('POST','/api/dishes',['name'=>'Домашний лимонад','description'=>'Мята и лайм','categoryId'=>4,'price'=>200],$admin);$id=$created['json']['id'];
check('Создание ставит search_index',Queue::stats()['waiting']===$before+1);
check('Без воркера новое блюдо ещё не индексируется',!hasId(searchFor('домашний лимонад'),$id));
check('Воркер индексирует новое блюдо',worker()===0&&hasId(searchFor('домашний лимонад'),$id));
check('Порядок слов не мешает поиску',hasId(searchFor('лимонад домашний'),$id));
req('PATCH','/api/dishes/'.$id,['name'=>'Уникальный кардамоновый чай'],$admin);
check('Остановленный воркер: индекс отстаёт',hasId(searchFor('домашний лимонад'),$id)&&!hasId(searchFor('кардамоновый'),$id));
worker();
check('После воркера находится новое название',hasId(searchFor('кардамоновый'),$id)&&!hasId(searchFor('домашний лимонад'),$id));
$job=Jobs::make('search_index',['dish_id'=>$id]);Jobs::run($job);Jobs::run($job);
check('Повторная индексация не создаёт дубликат',searchFor('кардамоновый')['json']['total']===1);
req('PATCH','/api/categories/4',['name'=>'Освежающие напитки'],$admin);worker();
check('Переименование категории обновляет документы',hasId(searchFor('освежающие'),$id)&&hasId(searchFor('освежающие'),5));
check('Категории запрещено менять официанту',req('PATCH','/api/categories/4',['name'=>'Другое'],$waiter)['code']===403);
$available=searchFor('супы',['available'=>'true']);$unavailable=searchFor('супы',['available'=>'false']);
check('Фильтр доступности разделяет блюда',hasId($available,1)&&!hasId($available,2)&&hasId($unavailable,2));
check('Фильтр категории работает',searchFor('борщ',['category_id'=>4])['json']['total']===0);
$page1=searchFor('говядина',['limit'=>1]);$page2=searchFor('говядина',['limit'=>1,'offset'=>1]);
check('Постраничный вывод работает',count($page1['json']['results'])===1&&$page1['json']['results'][0]['id']!==$page2['json']['results'][0]['id']);
check('Общее количество не зависит от страницы',$page1['json']['total']===$page2['json']['total']);
$highlight=searchFor('борща');
check('Подсветка содержит mark',str_contains(json_encode($highlight['json']['results'][0]['highlight']),'<mark>'));
$evil=req('POST','/api/dishes',['name'=>'Мята <img src=x onerror=alert(1)>','categoryId'=>4,'price'=>100],$admin);$evilId=$evil['json']['id'];worker();
$ev=searchFor('мята');$frag='';foreach($ev['json']['results'] as $item)if($item['id']===$evilId)$frag=implode(' ',$item['highlight']['title']??[]);
check('HTML в подсветке экранирован',str_contains($frag,'&lt;img')&&!str_contains($frag,'<img'));
$title=req('POST','/api/dishes',['name'=>'Имбирь','description'=>'Пряность','categoryId'=>4,'price'=>10],$admin)['json']['id'];
req('POST','/api/dishes',['name'=>'Сладкая груша','description'=>'Имбирь','categoryId'=>4,'price'=>10],$admin);worker();
check('Совпадение в названии важнее описания',searchFor('имбирь')['json']['results'][0]['id']===$title);
$forced=searchFor('борщ',[],true);
check('Запасной режим: борщ находит Борщ',$forced['json']['engine']==='postgres'&&$forced['headers']['x-search-engine']==='postgres'&&hasId($forced,1));
$evt=Database::connection()->query("SELECT details FROM events WHERE type='search' ORDER BY id DESC LIMIT 1")->fetchColumn();$evt=json_decode($evt,true);
check('Поисковый запрос записан в журнал',$evt['query']==='борщ'&&isset($evt['found'],$evt['took_ms']));
check('Категория search доступна в журнале',req('GET','/api/events?category=search',null,$admin)['code']===200);
foreach(['q=','q[]=борщ','q=борщ&limit=0','q=борщ&limit=51','q=борщ&offset=-1','q=борщ&category_id=x','q=борщ&available=1','q=борщ&offset=9999&limit=10'] as $query){
    $query=preg_replace_callback('/[А-Яа-яЁё]+/u',fn($m)=>rawurlencode($m[0]),$query);
    check('Неверные параметры: '.$query,req('GET','/api/search?'.$query,null,$admin)['code']===422);
}
$bad=(new SearchDocumentRepository())->find(1);$bad['indexed_at']='not-a-date';$caught=false;
try{Search::bulk(Search::alias(),[$bad],true);}catch(SearchException){$caught=true;}
check('Ошибки bulk не скрываются',$caught);
Search::indexDocument((new SearchDocumentRepository())->find(1));
req('DELETE','/api/dishes/'.$id,null,$admin);worker();
check('Удаление синхронизируется с индексом',!hasId(searchFor('кардамоновый'),$id));
Search::deleteDocument($id);check('Повторное удаление не является ошибкой',true);
$malformed=false;try{Search::request('POST','/'.Search::alias().'/_search',['query'=>['unknown_query'=>(object)[]]]);}catch(SearchException $e){$malformed=$e->getCode()===400;}
check('Ошибка запроса OpenSearch не маскируется',$malformed);
\App\Core\Queue::clear();
echo "Итого: $passed PASS, $failed FAIL\n";
exit($failed?1:0);
