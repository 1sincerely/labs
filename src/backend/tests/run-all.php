<?php
$options=getopt('',['url:','serve','skip-search','skip-analytics']);
if(isset($options['skip-search']))putenv('SEARCH_ENABLED=0');
if(isset($options['skip-analytics']))putenv('CLICKHOUSE_ENABLED=0');
putenv('AI_MODE=mock');
require dirname(__DIR__).'/bin/bootstrap.php';
require BASE_PATH.'/bin/check-tools.php';
use App\Core\Database;
$base=rtrim($options['url']??'http://127.0.0.1:8000','/');$passed=0;$failed=0;$skipped=0;$start=hrtime(true);$server=null;
try {
    if(!str_ends_with(config('db')['name'],'_test'))throw new RuntimeException('Тесты очищают данные. Укажите отдельную DB_NAME с суффиксом _test.');
    $pdo=Database::connection();$name=config('cache')['prefix'].\App\Core\Queue::key('default');
    $s=$pdo->prepare('SELECT pg_try_advisory_lock(hashtextextended(:name,0))');$s->execute(['name'=>$name]);
    if(!$s->fetchColumn())throw new RuntimeException('Остановите воркер на время тестов');
    $pdo->prepare('SELECT pg_advisory_unlock(hashtextextended(:name,0))')->execute(['name'=>$name]);
    if(isset($options['serve'])){$server=labStartServer([]);$base=$server[2];}
    $status=labHttp($base,'POST','/api/auth/login',['email'=>'admin@example.test','password'=>'123456']);
    if($status['code']!==200)throw new RuntimeException('Сервер недоступен или использует другую базу; сначала init-db.php');
    $same=$pdo->prepare('SELECT count(*) FROM auth_tokens WHERE token_hash=:hash');$same->execute(['hash'=>hash('sha256',$status['json']['token'])]);
    if((int)$same->fetchColumn()!==1)throw new RuntimeException('Сервер и тесты используют разные базы');
    $ai=labHttp($base,'GET','/api/ai/status',null,$status['json']['token']);if(($ai['json']['mode']??'')!=='mock')throw new RuntimeException('На сервере нужен AI_MODE=mock');
    $tests=['tests/api-tests.php','tests/cache-tests.php','tests/async-tests.php','tests/events-tests.php'];
    if(!isset($options['skip-search']))$tests[]='tests/search-tests.php';else{$skipped++;echo "SKIP: компонентные тесты OpenSearch\n";}
    if(!isset($options['skip-analytics']))$tests[]='tests/analytics-tests.php';else{$skipped++;echo "SKIP: компонентные тесты ClickHouse и Grafana\n";}
    $tests=array_merge($tests,['tests/ai-tests.php','bin/ai-check.php','tests/e2e-tests.php','tests/docs-check.php']);
    foreach($tests as $file){
        $args=$file==='bin/ai-check.php'?['--stub']:($file==='tests/docs-check.php'?[]:[$base]);
        $r=labPhp($file,$args);preg_match_all('/Итого:\s*(\d+) PASS,\s*(\d+) FAIL(?:,\s*(\d+) SKIP)?/u',$r['out'],$matches,PREG_SET_ORDER);$last=$matches?end($matches):null;
        if($last){$passed+=(int)$last[1];$failed+=(int)$last[2];$skipped+=(int)($last[3]??0);}
        if($r['code']!==0&&(!$last||(int)$last[2]===0))$failed++;
        if(!$last&&$r['code']===0){$failed++;echo 'FAIL: Нет итога проверок в '.$file."\n";}
        echo basename($file).': '.($last?$last[0]:'exit '.$r['code'])."\n";
        if($r['code']!==0)echo $r['out'].$r['err'];
    }
}catch(Throwable $e){$failed++;echo 'FAIL: '.$e->getMessage()."\n";}
finally{if($server!==null)labStopServer($server);}
printf("Время: %.2f с\n",(hrtime(true)-$start)/1e9);echo "Итого: $passed PASS, $failed FAIL, $skipped SKIP\n";exit($failed?1:0);
