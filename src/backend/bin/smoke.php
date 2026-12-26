<?php
require __DIR__.'/bootstrap.php';
require __DIR__.'/check-tools.php';
use App\Core\Database;
use App\Core\Queue;
use App\Core\Cache;
use App\Core\Events;
use App\Core\Search;
use App\Core\ClickHouse;
use App\Jobs\Jobs;
$options=getopt('',['url:','strict']);$url=$options['url']??'http://127.0.0.1:8000';$strict=isset($options['strict']);$passed=0;$failed=0;$skipped=0;$token=null;
function probe(string $name,callable $fn,bool $optional=false): void
{
    global $passed,$failed,$skipped,$strict;
    try{$detail=$fn();$passed++;echo '✔ '.$name.($detail?': '.$detail:'')."\n";}
    catch(Throwable $e){if($optional&&!$strict){$skipped++;echo '— '.$name.': '.$e->getMessage()." (пропущено)\n";}
        else{$failed++;echo '✘ '.$name.': '.$e->getMessage()."\n";}}
}
function ensure(bool $condition,string $message): void{if(!$condition)throw new RuntimeException($message);}
probe('PostgreSQL',function(){
    $pdo=Database::connection();$tables=['clients','users','categories','dishes','user_profiles','orders','order_items','auth_tokens','notifications','report_requests','events','ai_jobs'];
    foreach($tables as $t){$s=$pdo->prepare('SELECT to_regclass(:name)');$s->execute(['name'=>'restaurant_lab8.'.$t]);ensure((bool)$s->fetchColumn(),'Нет таблицы '.$t.'; выполните init-db.php или миграции');}return count($tables).' таблиц на месте';
});
probe('Redis',function(){Queue::redis()->ping();return 'PING';});
probe('API и авторизация',function()use($url,&$token){
    ensure(labHttp($url,'GET','/api/orders')['code']===401,'Ожидается 401 без токена; проверьте адрес сервера');
    $r=labHttp($url,'POST','/api/auth/login',['email'=>'admin@example.test','password'=>'123456']);
    ensure($r['code']===200&&is_string($r['json']['token']??null),'Учебный вход не выполнен');$token=$r['json']['token'];return '401 без токена, 200 после входа';
});
probe('Кеш',function()use($url,&$token){
    $path='/api/orders?limit=1&q=smoke'.bin2hex(random_bytes(5));$a=labHttp($url,'GET',$path,null,$token);$b=labHttp($url,'GET',$path,null,$token);
    ensure(($a['headers']['x-cache']??'')==='MISS'&&($b['headers']['x-cache']??'')==='HIT','Нет MISS → HIT; проверьте Redis и CACHE_ENABLED');return 'MISS → HIT';
});
probe('Очередь и воркер',function(){
    $queue='smoke_'.bin2hex(random_bytes(4));$job=Jobs::make('demo',['seconds'=>0]);
    try{Queue::push($job,$queue);ensure(Queue::stats($queue)['waiting']===1,'Задача не попала в очередь');
        $r=labPhp('bin/worker.php',['--queue='.$queue,'--until-empty']);$s=Queue::stats($queue);
        ensure($r['code']===0&&str_contains($r['out'],$job['id'].' demo готово')&&array_sum(array_intersect_key($s,array_flip(['waiting','processing','delayed','dead'])))===0,'Воркер не выполнил задачу');return 'Отдельная задача выполнена и подтверждена';
    }finally{Queue::clear($queue);}
});
probe('Журнал событий',function(){
    $id=bin2hex(random_bytes(8));$old=$GLOBALS['request_id']??null;$GLOBALS['request_id']=$id;
    try{ensure(Events::log('login','Smoke-проверка журнала',['synthetic'=>true,'secret'=>'hidden']),'Событие не записано');}
    finally{if($old===null)unset($GLOBALS['request_id']);else $GLOBALS['request_id']=$old;}
    $s=Database::connection()->prepare('SELECT details FROM events WHERE request_id=:id');$s->execute(['id'=>$id]);$d=json_decode($s->fetchColumn(),true);
    ensure(($d['synthetic']??false)===true&&!isset($d['secret']),'Событие или очистка секретов не подтверждены');return 'Запись и удаление секрета';
});
probe('AI mock',function()use($url,&$token){
    $s=labHttp($url,'GET','/api/ai/status',null,$token);ensure(($s['json']['mode']??'')==='mock','Ожидается AI_MODE=mock');
    $r=labHttp($url,'POST','/api/ai/describe',['title'=>'Учебное блюдо smoke'],$token);
    ensure($r['code']===200&&($r['json']['mode']??'')==='mock'&&($r['json']['text']??'')!=='','Mock не вернул описание');return 'Ответ без внешнего API';
});
probe('OpenSearch',function(){ensure(config('search')['enabled'],'SEARCH_ENABLED=0');Search::ping();$r=Search::request('GET','/'.Search::alias().'/_count');return $r['json']['count'].' документов';},true);
probe('ClickHouse',function(){ensure(config('clickhouse')['enabled'],'CLICKHOUSE_ENABLED=0');$r=ClickHouse::query('SELECT count() AS n FROM events');return $r[0]['n'].' событий в копии';},true);
probe('Grafana',function(){ensure(config('clickhouse')['enabled'],'Аналитика отключена');$url=getenv('GRAFANA_URL')?:'http://127.0.0.1:3000';$r=labHttp($url,'GET','/api/health');ensure($r['code']===200&&($r['json']['database']??'')==='ok','Проверьте GRAFANA_URL и службу Grafana');return 'HTTP 200, database ok';},true);
echo "Итого: $passed PASS, $failed FAIL, $skipped SKIP\n";exit($failed?1:0);
