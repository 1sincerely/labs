<?php
require dirname(__DIR__).'/bin/bootstrap.php';
require BASE_PATH.'/bin/reset-db.php';
use App\Core\ClickHouse;
use App\Core\ClickHouseException;
use App\Core\Database;
use App\Core\Events;
use App\Core\Queue;
use App\Core\Analytics;
use App\Jobs\EventsExportJob;
$passed=0;$failed=0;$base=rtrim($argv[1]??'http://127.0.0.1:8000','/');$pdo=Database::connection();
function check(string $label,bool $ok): void {
    global $passed,$failed;$ok?$passed++:$failed++;echo ($ok?'PASS: ':'FAIL: ').$label."\n";
}
function runPhp(string $path,array $args=[],?array $env=null): array {
    $p=proc_open([PHP_BINARY,'-c',php_ini_loaded_file(),BASE_PATH.'/'.$path,...$args],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);return [proc_close($p),$out,$err];
}
function http(string $url,?array $body=null,bool $admin=false): array {
    $ch=curl_init($url);$headers=['Content-Type: application/json'];
    if($admin)$headers[]='Authorization: Basic '.base64_encode('admin:admin');
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_HTTPHEADER=>$headers]);
    if($body!==null)curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body)]);
    $raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);unset($ch);return [$status,json_decode($raw,true),$raw];
}
function queuedExports(): int {
    return count(array_filter(Queue::redis()->lRange(Queue::key('default'),0,-1),fn($raw)=>(json_decode($raw,true)['type']??'')==='events_export'));
}
$info=ClickHouse::query('SELECT version() AS version,1+1 AS result')[0];
check('ClickHouse 25.8 отвечает',str_starts_with($info['version'],'25.8.'));
check('SELECT 1+1 возвращает 2',(int)$info['result']===2);
$literal="борщ'; DROP TABLE events; --";
check('Параметр передаётся как значение',ClickHouse::query('SELECT {text:String} AS value',['text'=>$literal])[0]['value']===$literal);
check('Числовой параметр типизирован',(int)ClickHouse::query('SELECT {n:UInt32}+1 AS value',['n'=>8])[0]['value']===9);
check('Пустая выборка разобрана',ClickHouse::query('SELECT id FROM events WHERE 1=0')===[]);
$ok=false;try{ClickHouse::query('SELECT * FROM table_that_does_not_exist');}catch(ClickHouseException $e){$ok=$e->getCode()!==503&&str_contains($e->getMessage(),'table_that_does_not_exist');}
check('Ошибка SQL сохраняет текст и не становится 503',$ok);
$ok=false;try{ClickHouse::insert('events;DROP TABLE events',[]);}catch(InvalidArgumentException){$ok=true;}
check('Имя таблицы проверяется',$ok);
$schema=ClickHouse::query("SELECT engine,partition_key,sorting_key FROM system.tables WHERE database=currentDatabase() AND name='events'")[0];
check('Движок MergeTree',$schema['engine']==='MergeTree');
check('Разделы по месяцам',str_contains($schema['partition_key'],'toYYYYMM(occurred_at)'));
check('Ключ день, тип, id',str_contains($schema['sorting_key'],'toDate(occurred_at), type, id'));
$columns=ClickHouse::query('DESCRIBE TABLE events');$types=array_column($columns,'type','name');
check('Время DateTime64 в UTC',$types['occurred_at']==="DateTime64(3, 'UTC')");
check('Тип и категория используют словарь',$types['type']==='LowCardinality(String)'&&$types['category']==='LowCardinality(String)');
check('Идентификаторы без NULL',$types['user_id']==='UInt32'&&$types['id']==='UInt64');
ClickHouse::execute('CREATE TABLE connection_check(id UInt32,label String) ENGINE=MergeTree ORDER BY id');
try {
    check('Пустая пачка безопасна',ClickHouse::insert('connection_check',[])===0);
    $count=ClickHouse::insert('connection_check',[['id'=>1,'label'=>'Мята и лайм'],['id'=>2,'label'=>"Кириллица\nи кавычки \""]]);
    $rows=ClickHouse::query('SELECT * FROM connection_check ORDER BY id');
    check('Пакетная вставка двух строк',$count===2&&count($rows)===2);
    check('JSONEachRow сохраняет Unicode и переводы строк',$rows[1]['label']==="Кириллица\nи кавычки \"");
} finally {ClickHouse::execute('DROP TABLE connection_check');}
Queue::clear();
for($i=0;$i<4;$i++)Events::log('login','Проверка склейки');
check('События сначала записаны в PostgreSQL',(int)$pdo->query('SELECT COUNT(*) FROM events')->fetchColumn()===4);
check('На четыре события одна задача',queuedExports()===1);
check('Ключ склейки имеет срок жизни',Queue::redis()->ttl('export:scheduled')>0&&Queue::redis()->ttl('export:scheduled')<=60);
check('До воркера аналитическая копия отстаёт',(int)ClickHouse::query('SELECT count() AS n FROM events')[0]['n']===0);
Events::log('search','Проверка секретов',['query'=>'кардамон','found'=>0,'took_ms'=>12.34,'password'=>'hidden','nested'=>['token'=>'hidden','safe'=>true]]);
$pdo->exec("INSERT INTO events(occurred_at,type,category,user_id,description,details,request_id) VALUES ('2026-12-01 11:22:33.123+03','login','auth',NULL,'UTC fixture','{}','1234567890abcdef')");
$pdo->exec("INSERT INTO events(occurred_at,type,category,user_id,description,details,request_id)
    SELECT (CURRENT_DATE-(n%30)*INTERVAL '1 day')+INTERVAL '12 hours','order_updated','data',2,'Учебная пачка','{}',substr(md5(n::text),1,16) FROM generate_series(1,6001) n");
check('Одна пачка ограничена 5000 строк',EventsExportJob::exportBatch()===5000);
$rest=EventsExportJob::exportAll();
check('Остаток выгружается следующей пачкой',$rest===1007);
$total=(int)$pdo->query('SELECT COUNT(*) FROM events')->fetchColumn();$ch=ClickHouse::query('SELECT count() AS n,uniqExact(id) AS unique_ids,max(id) AS last_id FROM events')[0];
check('Число событий совпало',(int)$ch['n']===$total);
check('Отметка прогресса хранится в ClickHouse',(int)$ch['last_id']===(int)$pdo->query('SELECT MAX(id) FROM events')->fetchColumn());
check('Повторная выгрузка не добавляет строки',EventsExportJob::exportAll()===0);
check('Дубликатов id нет',(int)$ch['unique_ids']===$total);
$row=ClickHouse::query("SELECT user_id,user_name,entity_id,ip FROM events WHERE description='UTC fixture'")[0];
check('NULL заменены нулями и пустыми строками',(int)$row['user_id']===0&&$row['user_name']===''&&(int)$row['entity_id']===0&&$row['ip']==='');
check('Время преобразовано в UTC с миллисекундами',ClickHouse::query("SELECT occurred_at FROM events WHERE description='UTC fixture'")[0]['occurred_at']==='2026-12-01 08:22:33.123');
$row=ClickHouse::query("SELECT user_name,user_role FROM events WHERE user_id=2 LIMIT 1")[0];
$pg=$pdo->query('SELECT name,role FROM users WHERE id=2')->fetch();
check('Имя и роль перенесены из users',$row['user_name']===$pg['name']&&$row['user_role']===$pg['role']);
$details=json_decode(ClickHouse::query("SELECT details FROM events WHERE description='Проверка секретов'")[0]['details'],true);
check('Секреты не попали в копию',!array_key_exists('password',$details)&&!array_key_exists('token',$details['nested'])&&$details['nested']['safe']===true);
$avg=ClickHouse::query("SELECT avg(JSONExtractFloat(details,'took_ms')) AS value FROM events WHERE description='Проверка секретов'")[0]['value'];
check('Дробное время поиска сохранено',abs($avg-12.34)<.00001);
Queue::redis()->set('export:lock','another-owner',['ex'=>30]);$busy=false;
try{EventsExportJob::exportAll();}catch(RuntimeException){$busy=true;}
check('Вторая выгрузка не обходит блокировку',$busy);
check('Чужая блокировка не удаляется',Queue::redis()->get('export:lock')==='another-owner');Queue::redis()->del('export:lock');
Queue::clear();Events::log('logout','Новое событие');
[$code,$out,$err]=runPhp('bin/worker.php',['--until-empty']);echo $out.$err;
check('Воркер переносит накопленное',$code===0&&(int)ClickHouse::query('SELECT count() AS n FROM events')[0]['n']===$total+1);
check('Склейка освобождена после обработки',!Queue::redis()->exists('export:scheduled'));
Queue::clear();Events::log('login','Событие при недоступном ClickHouse');$before=(int)$pdo->query('SELECT COUNT(*) FROM events')->fetchColumn();
$env=getenv();$env['CLICKHOUSE_URL']='http://127.0.0.1:1';[$code,$out,$err]=runPhp('bin/worker.php',['--until-empty'],$env);
check('Недоступная выгрузка отложена без dead',$code===0&&Queue::stats()['dead']===0&&str_contains($err,'отложена'));
check('При недоступности источник сохранён',(int)$pdo->query('SELECT COUNT(*) FROM events')->fetchColumn()===$before);
Events::log('login','Связь восстановлена');runPhp('bin/worker.php',['--until-empty']);
check('Следующая задача догоняет журнал',(int)ClickHouse::query('SELECT count() AS n FROM events')[0]['n']===(int)$pdo->query('SELECT COUNT(*) FROM events')->fetchColumn());
[$code]=runPhp('bin/copy-check.php');check('Сверка копии по дням без расхождений',$code===0);
$queries=Analytics::queries();
$pgQueries=[
1=>'SELECT type,COUNT(*) AS total FROM events GROUP BY type ORDER BY total DESC,type',
2=>"SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day,COUNT(*) AS total FROM events WHERE occurred_at>=now()-INTERVAL '14 days' GROUP BY day ORDER BY day",
3=>"SELECT u.name,u.role,COUNT(*) AS actions FROM events e JOIN users u ON u.id=e.user_id GROUP BY u.id,u.name,u.role ORDER BY actions DESC,u.name LIMIT 5",
4=>"SELECT category,COUNT(*) AS total,ROUND(100.0*COUNT(*)/(SELECT COUNT(*) FROM events WHERE occurred_at>=now()-INTERVAL '7 days'),1) AS percent FROM events WHERE occurred_at>=now()-INTERVAL '7 days' GROUP BY category ORDER BY total DESC,category",
5=>"SELECT EXTRACT(HOUR FROM occurred_at AT TIME ZONE 'UTC')::int AS hour,COUNT(*) AS total FROM events GROUP BY hour ORDER BY hour"
];
foreach($pgQueries as $id=>$sql){$a=$pdo->query($sql)->fetchAll();$b=ClickHouse::query($queries[$id]);check('Аналитика №'.$id.' совпала с PostgreSQL',json_encode($a,JSON_NUMERIC_CHECK)===json_encode($b,JSON_NUMERIC_CHECK));}
$dashboard=json_decode(file_get_contents(BASE_PATH.'/../../grafana/dashboards/events.json'),true,512,JSON_THROW_ON_ERROR);
$kinds=array_unique(array_column($dashboard['panels'],'type'));
check('В панели четыре вида визуализаций',count(array_intersect(['barchart','timeseries','piechart','table'],$kinds))===4);
$filters=true;foreach($dashboard['panels'] as $panel)$filters=$filters&&str_contains($panel['targets'][0]['rawSql'],'$__timeFilter(occurred_at)');
check('Все визуализации учитывают период',$filters);
$grafana=rtrim(getenv('GRAFANA_URL')?:'http://127.0.0.1:3000','/');
[$status,$health]=http($grafana.'/api/datasources/uid/clickhouse-events/health',null,true);
check('Grafana подключена к ClickHouse',$status===200&&($health['status']??'')==='OK');
foreach($dashboard['panels'] as $panel){
    $target=$panel['targets'][0];$target['intervalMs']=60000;$target['maxDataPoints']=1000;
    [$status,$data]=http($grafana.'/api/ds/query',['from'=>(string)((time()-30*86400)*1000),'to'=>(string)(time()*1000),'queries'=>[$target]],true);
    $result=$data['results']['A']??[];$values=$result['frames'][0]['data']['values'][0]??[];
    check('Живой запрос Grafana: '.$panel['title'],$status===200&&!isset($result['error'])&&count($values)>0);
}
Queue::clear();
echo "Итого: $passed PASS, $failed FAIL\n";exit($failed?1:0);
