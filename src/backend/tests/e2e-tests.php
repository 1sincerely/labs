<?php
require dirname(__DIR__).'/bin/bootstrap.php';
require BASE_PATH.'/bin/check-tools.php';
use App\Core\Database;
use App\Core\Queue;
use App\Core\Cache;
use App\Core\Events;
use App\Core\ClickHouse;
use App\Jobs\EventsExportJob;
$base=rtrim($argv[1]??'http://127.0.0.1:8000','/');$passed=0;$failed=0;$skipped=0;$servers=[];$started=hrtime(true);
function check(string $name,bool $ok): void{global $passed,$failed;$ok?$passed++:$failed++;echo ($ok?'PASS: ':'FAIL: ').$name."\n";}
function skip(string $name): void{global $skipped;$skipped++;echo 'SKIP: '.$name."\n";}
function request(string $method,string $path,mixed $data=null,?string $token=null): array{global $base;return labHttp($base,$method,$path,$data,$token);}
function login(string $email,string $url): string{
    $r=labHttp($url,'POST','/api/auth/login',['email'=>$email,'password'=>'123456']);
    if($r['code']!==200||!is_string($r['json']['token']??null))throw new RuntimeException('Не удалось войти: '.$email);return $r['json']['token'];
}
function worker(array $env=[]): bool{$r=labPhp('bin/worker.php',['--until-empty'],$env);if($r['code'])echo $r['out'].$r['err'];return $r['code']===0;}
function eventRow(string $type,int $id): array{
    $s=Database::connection()->prepare('SELECT * FROM events WHERE type=:type AND entity_id=:id ORDER BY id DESC LIMIT 1');$s->execute(['type'=>$type,'id'=>$id]);return $s->fetch()?:[];
}
try {
    if(!str_ends_with(config('db')['name'],'_test'))throw new RuntimeException('E2E очищает данные: нужна отдельная база с суффиксом _test');
    require BASE_PATH.'/bin/reset-db.php';$pdo=Database::connection();
    $admin=login('admin@example.test',$base);$waiter=login('ivan@example.test',$base);
    check('Без авторизации заказ недоступен',request('GET','/api/orders')['code']===401);
    $created=request('POST','/api/dishes',['name'=>'Шафрановый суп E2E','description'=>'Овощи, зелень, соус','categoryId'=>1,'price'=>250,'available'=>true],$admin);$dish=(int)($created['json']['id']??0);
    check('Администратор создал блюдо: 201 и Location',$created['code']===201&&($created['headers']['location']??'')==='/api/dishes/'.$dish);
    $created=request('POST','/api/orders',['clientId'=>1,'comment'=>'Без соли','items'=>[['dishId'=>$dish,'quantity'=>2]]],$waiter);$order=(int)($created['json']['id']??0);
    check('Официант создал заказ с новым блюдом',$created['code']===201&&($created['json']['total']??0)===500);
    $event=eventRow('order_created',$order);
    check('Заказ связан с событием и request_id',($event['request_id']??null)===($created['headers']['x-request-id']??'')&&(int)($event['user_id']??0)===2);
    $change=request('PATCH','/api/orders/'.$order,['status'=>'ready'],$waiter);$job=$change['headers']['x-job-id']??'';
    check('Смена статуса сохранилась и поставила задачу',$change['code']===200&&$change['json']['status']==='ready'&&$job!=='');
    $event=eventRow('order_updated',$order);
    check('Смена статуса имеет свой request_id',($event['request_id']??'')===($change['headers']['x-request-id']??null));
    check('При остановленном воркере задача ждёт',Queue::stats()['waiting']>0&&(int)$pdo->query('SELECT count(*) FROM notifications')->fetchColumn()===0);
    check('Воркер выполнил связанные задачи',worker());
    $notifications=request('GET','/api/notifications',null,$admin);
    check('Администратор получил уведомление',in_array($order,array_map('intval',array_column($notifications['json']??[],'order_id')),true));
    check('Очередь очищена без dead',Queue::stats()['waiting']===0&&Queue::stats()['processing']===0&&Queue::stats()['dead']===0);
    $search=request('GET','/api/search?q='.rawurlencode('Шафрановый'),null,$admin);
    check('Новое блюдо появилось в поиске',$search['code']===200&&in_array($dish,array_column($search['json']['results']??[],'id'),true));
    if(config('search')['enabled'])check('Поиск использовал OpenSearch',($search['headers']['x-search-engine']??'')==='opensearch');else skip('OpenSearch отключён; поиск через PostgreSQL');
    if(config('clickhouse')['enabled']){
        check('Выгрузка событий завершилась',worker());
        $row=ClickHouse::query("SELECT request_id FROM events WHERE type='order_updated' AND entity_id={id:UInt32}",['id'=>$order]);
        check('ClickHouse содержит то же событие и request_id',($row[0]['request_id']??'')===($change['headers']['x-request-id']??null));
    }else skip('Выгрузка в ClickHouse отключена');
    $ai=request('POST','/api/orders/'.$order.'/ai/summary',null,$admin);$cached=request('POST','/api/orders/'.$order.'/ai/summary',null,$admin);
    check('AI mock вернул резюме заказа',$ai['code']===200&&($ai['json']['mode']??'')==='mock'&&($ai['json']['text']??'')!=='');
    check('AI использовал MISS → HIT',($ai['headers']['x-ai-cache']??'')==='MISS'&&($cached['headers']['x-ai-cache']??'')==='HIT');
    check('AI не изменил статус заказа',request('GET','/api/orders/'.$order,null,$waiter)['json']['status']==='ready');
    $aj=request('POST','/api/categories/1/ai/summary',null,$admin);$aiId=(int)($aj['json']['id']??0);
    check('Фоновое резюме ожидает воркер',$aj['code']===202&&request('GET','/api/ai/jobs/'.$aiId,null,$admin)['json']['status']==='queued');
    check('Фоновое резюме выполнено',worker()&&request('GET','/api/ai/jobs/'.$aiId,null,$admin)['json']['status']==='done');
    $report=request('POST','/api/reports',(object)[],$waiter);$reportId=(int)($report['json']['id']??0);
    check('CSV принят в очередь с Location',$report['code']===202&&($report['headers']['location']??'')==='/api/reports/'.$reportId);
    check('Отчёт ещё не доступен до воркера',request('GET','/api/reports/'.$reportId.'/download',null,$waiter)['code']===409);
    check('Воркер создал CSV',worker()&&request('GET','/api/reports/'.$reportId,null,$waiter)['json']['status']==='done');
    $csv=request('GET','/api/reports/'.$reportId.'/download',null,$waiter);$lines=preg_split('/\r?\n/',trim((string)$csv['raw']));$ids=[];
    foreach(array_slice($lines,1) as $line)$ids[]=(int)str_getcsv($line,';','"','')[0];
    check('CSV содержит созданный заказ',$csv['code']===200&&str_contains($csv['headers']['content-type']??'','text/csv')&&in_array($order,$ids,true));
    check('Скачивание записано в журнал',count(eventRow('report_downloaded',$reportId))>0);
    Cache::clear();$page1=request('GET','/api/dishes?limit=1&offset=0',null,$admin);$page2=request('GET','/api/dishes?limit=1&offset=1',null,$admin);
    check('Страницы не повторяют блюда',count($page1['json'])===1&&count($page2['json'])===1&&$page1['json'][0]['id']!==$page2['json'][0]['id']);
    check('X-Total-Count содержит общий размер',(int)($page1['headers']['x-total-count']??0)===7);
    check('Слишком большая страница отклонена',request('GET','/api/dishes?limit=101',null,$admin)['code']===422);
    check('Поиск меню выполняется на сервере',request('GET','/api/dishes?q='.rawurlencode('Шафрановый'),null,$admin)['json'][0]['id']===$dish);
    $me=request('GET','/api/auth/me',null,$admin);
    check('Профиль токена выполняет один SQL',(int)($me['headers']['x-db-queries']??0)===1);
    check('Время ответа передано в заголовке',preg_match('/^\d+(\.\d+)?\s*ms$/',$me['headers']['x-response-time']??'')===1);
    $counts=$pdo->query('SELECT (SELECT count(*) FROM orders) AS orders,(SELECT count(*) FROM events) AS events')->fetch();
    $init=labPhp('bin/init-db.php');$after=$pdo->query('SELECT (SELECT count(*) FROM orders) AS orders,(SELECT count(*) FROM events) AS events')->fetch();
    check('Повторный init-db сохраняет данные',$init['code']===0&&$counts===$after);
    request('PATCH','/api/dishes/'.$dish,['name'=>'Кардамоновый суп E2E'],$admin);check('Изменение блюда обновляет индекс',worker()&&in_array($dish,array_column(request('GET','/api/search?q='.rawurlencode('Кардамоновый'),null,$admin)['json']['results']??[],'id'),true));
    check('Связанное блюдо нельзя удалить',request('DELETE','/api/dishes/'.$dish,null,$admin)['code']===409);
    $s=labStartServer(['REDIS_PORT'=>'1']);$servers[]=$s;$broken=$s[2];$t=login('admin@example.test',$broken);
    check('Redis недоступен: вход и чтение работают',labHttp($broken,'GET','/api/orders',null,$t)['code']===200);
    $r=labHttp($broken,'GET','/api/dishes',null,$t);check('Redis недоступен: X-Cache BYPASS',($r['headers']['x-cache']??'')==='BYPASS');
    $r=labHttp($broken,'PATCH','/api/orders/'.$order,['status'=>'paid'],$t);
    check('Redis недоступен: статус сохранён без X-Job-Id',$r['code']===200&&($r['json']['status']??'')==='paid'&&!isset($r['headers']['x-job-id']));
    $r=labHttp($broken,'POST','/api/reports',(object)[],$t);check('Redis недоступен: отчёт честно вернул 503',$r['code']===503&&isset($r['json']['error']));
    $r=labHttp($broken,'POST','/api/orders/'.$order.'/ai/summary',null,$t);check('Redis недоступен: mock работает без кеша',$r['code']===200&&($r['headers']['x-ai-cache']??'')==='BYPASS');
    $s=labStartServer(['DB_PORT'=>'1']);$servers[]=$s;$r=labHttp($s[2],'GET','/api/orders',null,$admin);
    check('PostgreSQL недоступен: понятный 503',$r['code']===503&&($r['json']['error']??'')==='База данных недоступна');
    $s=labStartServer(['SEARCH_ENABLED'=>'1','OPENSEARCH_URL'=>'http://127.0.0.1:1']);$servers[]=$s;
    $r=labHttp($s[2],'GET','/api/search?q='.rawurlencode('Кардамоновый'),null,$admin);
    check('OpenSearch недоступен: поиск через PostgreSQL',$r['code']===200&&($r['headers']['x-search-engine']??'')==='postgres'&&in_array($dish,array_column($r['json']['results']??[],'id'),true));
    if(config('clickhouse')['enabled']){
        worker();$before=(int)ClickHouse::query('SELECT count() AS n FROM events')[0]['n'];Events::log('login','E2E: ClickHouse недоступен',['synthetic'=>true]);
        $count=(int)$pdo->query('SELECT count(*) FROM events')->fetchColumn();
        check('ClickHouse недоступен: воркер не падает',worker(['CLICKHOUSE_URL'=>'http://127.0.0.1:1'])&&Queue::stats()['dead']===0);
        check('Событие сохранилось только в PostgreSQL',(int)$pdo->query('SELECT count(*) FROM events')->fetchColumn()===$count&&(int)ClickHouse::query('SELECT count() AS n FROM events')[0]['n']===$before);
        EventsExportJob::exportAll();check('После восстановления выгрузка догнала источник',(int)ClickHouse::query('SELECT count() AS n FROM events')[0]['n']===$count);
    }else skip('Отказ и восстановление ClickHouse: аналитика отключена');
    request('POST','/api/auth/logout',[],$waiter);check('Выход аннулирует токен',request('GET','/api/orders',null,$waiter)['code']===401);
    Queue::clear();
}catch(Throwable $e){check('Сценарий завершился без исключения',false);echo $e->getMessage()."\n";}
finally{foreach(array_reverse($servers) as $s)labStopServer($s);}
printf("Время сквозного прогона: %.2f с\n",(hrtime(true)-$started)/1e9);
echo "Итого: $passed PASS, $failed FAIL, $skipped SKIP\n";exit($failed?1:0);
