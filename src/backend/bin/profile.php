<?php
require __DIR__.'/bootstrap.php';
use App\Core\Database;
$options=getopt('',['url:','n:','explain','json']);$url=rtrim($options['url']??'http://127.0.0.1:8000','/');$n=max(1,min(30,(int)($options['n']??5)));
function stats(array $values): array {
    if(!$values)return ['mean'=>0,'p95'=>0,'max'=>0];sort($values);return ['mean'=>array_sum($values)/count($values),'p95'=>$values[max(0,(int)ceil(.95*count($values))-1)],'max'=>max($values)];
}
function call(string $method,string $path,?array $data=null,?string $token=null): array {
    global $url;$ch=curl_init($url.$path);$h=[];$buf='';$bytes=0;$headers=['Content-Type: application/json','X-Cache-Mode: off'];if($token)$headers[]='Authorization: Bearer '.$token;
    curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_TIMEOUT=>90,CURLOPT_HTTPHEADER=>$headers,
        CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$h){if(str_contains($line,':')){[$k,$v]=explode(':',$line,2);$h[strtolower($k)]=trim($v);}return strlen($line);},
        CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$buf,&$bytes){$bytes+=strlen($chunk);if($bytes<=65536)$buf.=$chunk;return strlen($chunk);}]);
    if($data!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($data));$start=hrtime(true);$ok=curl_exec($ch);$ms=(hrtime(true)-$start)/1e6;$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);unset($ch);
    return ['code'=>$code,'ms'=>$ms,'bytes'=>$bytes,'sql'=>(int)($h['x-db-queries']??0),'ok'=>$ok!==false&&$code<500,'json'=>json_decode($buf,true)];
}
try {
    $login=call('POST','/api/auth/login',['email'=>'admin@example.test','password'=>'123456']);
    if($login['code']!==200||!is_string($login['json']['token']??null))throw new RuntimeException('Не удалось войти: проверьте адрес сервера и учебную учётную запись');
    $token=$login['json']['token'];
    $report=['samples'=>$n,'dishes'=>(int)Database::connection()->query('SELECT COUNT(*) FROM dishes')->fetchColumn(),'http'=>[],'plans'=>[]];
    foreach(['Кто я'=>['GET','/api/auth/me'],'Заказы cooking'=>['GET','/api/orders?status=cooking&limit=50'],'Удаление связанного блюда'=>['DELETE','/api/dishes/1'],'Всё меню'=>['GET','/api/dishes']] as $name=>[$method,$path]){
        call($method,$path,null,$token);$runs=[];for($i=0;$i<$n;$i++)$runs[]=call($method,$path,null,$token);
        $report['http'][]=['name'=>$name,'method'=>$method,'path'=>$path,'status'=>$runs[0]['code'],'bytes'=>$runs[0]['bytes'],'sql'=>$runs[0]['sql'],'failures'=>count(array_filter($runs,fn($r)=>!$r['ok']))]+stats(array_column($runs,'ms'));
    }
    if(isset($options['explain'])){
        $pdo=Database::connection();$queries=[
            'ILIKE по названию'=>"SELECT id FROM dishes WHERE name ILIKE '%шафран%' ORDER BY id LIMIT 50",
            'Количество блюд категории'=>'SELECT COUNT(*) FROM dishes WHERE category_id=1',
            'Фильтр заказов'=>'SELECT id,status FROM orders WHERE status=\'cooking\' ORDER BY id DESC LIMIT 50',
            'Отсутствующая связь'=>'SELECT 1 FROM order_items WHERE dish_id=500006 LIMIT 1'];
        foreach($queries as $name=>$sql){$pdo->query($sql)->fetchAll();$times=[];for($i=0;$i<$n;$i++){$t=hrtime(true);$pdo->query($sql)->fetchAll();$times[]=(hrtime(true)-$t)/1e6;}
            $s=$pdo->query('EXPLAIN (ANALYZE,BUFFERS,FORMAT JSON) '.$sql)->fetchColumn();$plan=json_decode($s,true)[0];$report['plans'][]=['name'=>$name,'sql'=>$sql,'plan'=>$plan]+stats($times);}
    }
    if(isset($options['json']))echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
    else{echo 'Блюд: '.$report['dishes'].'; повторов: '.$n."\nHTTP | mean | p95 | max | bytes | SQL\n";foreach($report['http'] as $r)printf("%s | %.2f | %.2f | %.2f | %d | %d\n",$r['name'],$r['mean'],$r['p95'],$r['max'],$r['bytes'],$r['sql']);foreach($report['plans'] as $r){printf("\n%s: mean %.2f; p95 %.2f; max %.2f мс\n",$r['name'],$r['mean'],$r['p95'],$r['max']);echo json_encode($r['plan'],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";}}
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
