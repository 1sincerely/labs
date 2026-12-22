<?php
require __DIR__.'/bootstrap.php';
use App\Core\Database;
$options=getopt('', ['url:','n:']);
$base=rtrim($options['url']??'http://127.0.0.1:8000','/');
$n=max(1,min(20,(int)($options['n']??5)));
function request(string $method,string $path,mixed $body, string $token='',bool $sync=false): array {
    global $base;
    $headers=['Content-Type: application/json'];
    if($token) $headers[]='Authorization: Bearer '.$token;
    if($sync) $headers[]='X-Queue-Mode: sync';
    $ctx=['method'=>$method,'header'=>implode("\r\n",$headers),'ignore_errors'=>true,'timeout'=>60];
    if($body!==null)$ctx['content']=json_encode($body);
    $start=hrtime(true);
    $raw=file_get_contents($base.$path,false,stream_context_create(['http'=>$ctx]));
    $elapsed=(hrtime(true)-$start)/1e6;
    preg_match('/ (\d{3}) /',$http_response_header[0]??'', $m);
    $code=(int)($m[1]??0);
    if($code<200||$code>=300)throw new RuntimeException('HTTP '.$code.' '.$path);
    $job='';foreach($http_response_header as $line)if(stripos($line,'X-Job-Id:')===0)$job=trim(substr($line,9));
    return ['ms'=>$elapsed,'json'=>json_decode($raw,true),'job'=>$job];
}
$token=request('POST','/api/auth/login',['email'=>'ivan@example.test','password'=>'123456'])['json']['token'];
$pdo=Database::connection();$rows=[];
foreach(['notification','report'] as $type) {
    foreach(['sync'=>true,'async'=>false] as $mode=>$sync) {
        $response=[];$total=[];
        for($i=0;$i<$n;$i++) {
            $start=hrtime(true);
            if($type==='notification') {
                $current=request('GET','/api/orders/6',null,$token)['json']['status'];
                $start=hrtime(true);
                $r=request('PATCH','/api/orders/6',['status'=>$current==='ready'?'paid':'ready'],$token,$sync);
            } else $r=request('POST','/api/reports',(object)[],$token,$sync);
            $response[]=$r['ms'];
            $deadline=microtime(true)+30;
            do {
                if($type==='notification') {
                    $s=$pdo->prepare('SELECT COUNT(*) FROM notifications WHERE job_id=:job');$s->execute(['job'=>$r['job']]);
                    $done=(int)$s->fetchColumn()>0;
                } else $done=request('GET','/api/reports/'.$r['json']['id'],null,$token)['json']['status']==='done';
                if($done)break;
                usleep(20000);
            } while(microtime(true)<$deadline);
            if(!$done)throw new RuntimeException('Задача не завершилась. Запустите воркер.');
            $total[]=(hrtime(true)-$start)/1e6;
        }
        $row=['operation'=>$type,'mode'=>$mode,'requests'=>$n,'response_mean_ms'=>array_sum($response)/$n,
            'completion_mean_ms'=>array_sum($total)/$n];
        $rows[]=$row;
        fwrite(STDERR,$type.' '.$mode.': '.round($row['response_mean_ms'],2)." мс\n");
    }
}
echo json_encode(['php'=>PHP_VERSION,'notification_delay'=>config('queue')['notification_delay'],
    'report_delay'=>config('queue')['report_delay'],'rows'=>$rows],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
