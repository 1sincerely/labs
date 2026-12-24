<?php
require dirname(__DIR__).'/bin/bootstrap.php';
require BASE_PATH.'/bin/reset-db.php';
use App\Core\Queue;
use App\Core\Database;
use App\Jobs\Jobs;
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8000','/');
$pass = 0; $fail = 0;
function check(string $name, bool $ok): void {
    global $pass,$fail;
    $ok ? $pass++ : $fail++;
    echo ($ok ? 'PASS: ' : 'FAIL: ').$name."\n";
}
function req(string $method, string $path, mixed $body = null, ?string $token = null, bool $sync = false): array {
    global $base;
    $headers = ['Content-Type: application/json'];
    if ($token) $headers[]='Authorization: Bearer '.$token;
    if ($sync) $headers[]='X-Queue-Mode: sync';
    $opts=['method'=>$method,'header'=>implode("\r\n",$headers),'ignore_errors'=>true,'timeout'=>30];
    if ($body!==null) $opts['content']=json_encode($body,JSON_UNESCAPED_UNICODE);
    $start=microtime(true);
    $raw=file_get_contents($base.$path,false,stream_context_create(['http'=>$opts]));
    preg_match('/ (\d{3}) /',$http_response_header[0]??'', $m);
    $h=[];
    foreach($http_response_header as $line) if(str_contains($line,':')) {[$k,$v]=explode(':',$line,2);$h[strtolower($k)]=trim($v);}
    return ['code'=>(int)($m[1]??0),'json'=>json_decode($raw,true),'raw'=>$raw,'headers'=>$h,'ms'=>(microtime(true)-$start)*1000];
}
function worker(bool $untilEmpty = true): array {
    $cmd=[PHP_BINARY,'-c',php_ini_loaded_file(),BASE_PATH.'/bin/worker.php'];
    if($untilEmpty) $cmd[]='--until-empty';
    $proc=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($proc)) throw new RuntimeException('Не удалось запустить воркер');
    fclose($pipes[0]);
    return [$proc,$pipes];
}
function finish(array $worker): int {
    [$proc,$pipes]=$worker;
    echo stream_get_contents($pipes[1]);fclose($pipes[1]);
    echo stream_get_contents($pipes[2]);fclose($pipes[2]);
    return proc_close($proc);
}
function queued(string $type): int {
    return count(array_filter(Queue::redis()->lRange(Queue::key('default'),0,-1),fn($raw)=>(json_decode($raw,true)['type']??'')===$type));
}
function waiting(callable $condition, float $timeout = 5): bool {
    $deadline=microtime(true)+$timeout;
    do {if($condition())return true;usleep(20000);}while(microtime(true)<$deadline);
    return false;
}
$pdo=Database::connection();
$admin=req('POST','/api/auth/login',['email'=>'admin@example.test','password'=>'123456'])['json']['token'];
$waiter=req('POST','/api/auth/login',['email'=>'ivan@example.test','password'=>'123456'])['json']['token'];
$other=req('POST','/api/auth/login',['email'=>'olga@example.test','password'=>'123456'])['json']['token'];
Queue::clear();
$a=Jobs::make('demo',['seconds'=>0]);$b=Jobs::make('demo',['seconds'=>0]);
Queue::push($a);Queue::push($b);
check('LPUSH сохраняет две задачи',Queue::stats()['waiting']===2);
[$job,$raw]=Queue::reserve();
check('FIFO: первой взята первая задача',$job['id']===$a['id']);
check('BLMOVE переносит в processing',Queue::stats()['processing']===1 && Queue::stats()['waiting']===1);
Queue::ack($raw);
check('ACK удаляет из processing',Queue::stats()['processing']===0);
Queue::clear();
$change=req('PATCH','/api/orders/6',['status'=>'ready'],$waiter);
$jobId=$change['headers']['x-job-id']??'';
check('Смена статуса возвращает X-Job-Id',$change['code']===200 && preg_match('/^[a-f0-9]{16}$/D',$jobId)===1);
check('Остановленный воркер: задача ждёт',queued('notification')===1);
check('До воркера уведомления нет',(int)$pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn()===0);
$same=req('PATCH','/api/orders/6',['status'=>'ready'],$waiter);
check('Повтор того же статуса не ставит задачу',!isset($same['headers']['x-job-id']) && queued('notification')===1);
check('Некорректный статус не ставит задачу',req('PATCH','/api/orders/6',['status'=>'bad'],$waiter)['code']===422 && queued('notification')===1);
check('Воркер успешно завершает задачу',finish(worker())===0);
$notifications=req('GET','/api/notifications',null,$admin);
check('Администратор получил уведомление',count($notifications['json'])===1);
check('Текст содержит номер и статус',str_contains($notifications['json'][0]['message'],'6') && str_contains($notifications['json'][0]['message'],'ready'));
check('Чужие уведомления не видны',req('GET','/api/notifications',null,$waiter)['json']===[]);
$replay=['id'=>$jobId,'type'=>'notification','payload'=>['order_id'=>6,'actor_id'=>2,'old_status'=>'new','new_status'=>'ready'],'attempts'=>0,'created_at'=>date(DATE_ATOM)];
Jobs::run($replay);
check('Повтор NotificationJob не создаёт дубликат',(int)$pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn()===1);
req('PATCH','/api/orders/6',['status'=>'paid'],$admin,true);
check('Автор-администратор не получает своё уведомление',(int)$pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn()===1);
check('Sync не ставит задачу в очередь',queued('notification')===0);
$report=req('POST','/api/reports',(object)[],$waiter);
$id=$report['json']['id']??0;$reportJob=$report['headers']['x-job-id']??'';
check('POST отчёта: 202 queued',$report['code']===202 && $report['json']['status']==='queued');
check('Location указывает на заявку',($report['headers']['location']??'')==='/api/reports/'.$id);
check('Автор видит заявку',req('GET','/api/reports/'.$id,null,$waiter)['code']===200);
check('Другой официант получает 403',req('GET','/api/reports/'.$id,null,$other)['code']===403);
check('Администратор видит чужую заявку',req('GET','/api/reports/'.$id,null,$admin)['code']===200);
check('Неизвестный отчёт: 404',req('GET','/api/reports/999999',null,$admin)['code']===404);
check('Раннее скачивание: 409',req('GET','/api/reports/'.$id.'/download',null,$waiter)['code']===409);
check('Воркер строит CSV',finish(worker())===0);
$done=req('GET','/api/reports/'.$id,null,$waiter);
check('Отчёт done с числом строк',$done['json']['status']==='done' && $done['json']['rows_count']===5);
$csv=req('GET','/api/reports/'.$id.'/download',null,$waiter);
check('CSV доступен автору',$csv['code']===200 && str_contains($csv['headers']['content-type'],'text/csv'));
check('CSV содержит BOM и кириллицу',str_starts_with($csv['raw'],"\xEF\xBB\xBF") && str_contains($csv['raw'],'Клиент'));
check('Чужой CSV: 403',req('GET','/api/reports/'.$id.'/download',null,$other)['code']===403);
$before=hash('sha256',$csv['raw']);
Jobs::run(['id'=>$reportJob,'type'=>'report','payload'=>['report_id'=>$id],'attempts'=>0]);
check('Повтор отчёта не изменяет готовый файл',hash_file('sha256',BASE_PATH.'/storage/reports/'.$reportJob.'.csv')===$before);
Queue::clear();
$flaky=Jobs::make('demo',['seconds'=>0,'fail_until'=>2]);Queue::push($flaky);
check('Временная ошибка проходит с третьей попытки',finish(worker())===0 && Queue::stats()['dead']===0 && Queue::stats()['delayed']===0);
$failed=Jobs::make('demo',['seconds'=>0,'fail'=>true]);Queue::push($failed);
check('Три ошибки отправляют задачу в dead',finish(worker())===0 && Queue::stats()['dead']===1);
$dead=json_decode(Queue::redis()->lRange(Queue::key('default',':dead'),0,0)[0],true);
check('В dead сохранены три попытки и ошибка',$dead['attempts']===3 && $dead['error']==='Учебная ошибка');
Queue::clear();
Queue::push(Jobs::make('demo',['seconds'=>1]));
$w=worker();
check('Перед аварией задача находится в processing',waiting(fn()=>Queue::stats()['processing']===1));
proc_terminate($w[0],9);finish($w);
check('После kill -9 задача не потеряна',Queue::stats()['processing']===1);
check('Повторный запуск восстанавливает задачу',finish(worker())===0 && Queue::stats()['processing']===0 && Queue::stats()['waiting']===0);
if(function_exists('pcntl_signal')) {
    Queue::push(Jobs::make('demo',['seconds'=>1]));$w=worker(false);
    waiting(fn()=>Queue::stats()['processing']===1);
    proc_terminate($w[0],15);
    check('SIGTERM завершает текущую задачу',finish($w)===0 && Queue::stats()['processing']===0);
}
check('Метрики доступны администратору',req('GET','/api/queue/stats',null,$admin)['code']===200);
check('Метрики запрещены официанту',req('GET','/api/queue/stats',null,$waiter)['code']===403);
Queue::clear();
$badReport=req('POST','/api/reports',(object)[],$waiter);
$badId=$badReport['json']['id'];$badJob=$badReport['headers']['x-job-id'];
mkdir(BASE_PATH.'/storage/reports/'.$badJob.'.csv.tmp');
finish(worker());
$badState=req('GET','/api/reports/'.$badId,null,$waiter)['json'];
check('Ошибка CSV сохраняет failed и текст ошибки',$badState['status']==='failed' && $badState['error']!==null);
check('Исчерпавший повторы отчёт находится в dead',Queue::stats()['dead']===1);
rmdir(BASE_PATH.'/storage/reports/'.$badJob.'.csv.tmp');
Queue::clear();
Queue::push(Jobs::make('demo',['seconds'=>1]));
$firstWorker=worker();
waiting(fn()=>Queue::stats()['processing']===1);
check('Второй воркер не забирает работу первого',finish(worker())===1);
check('Первый воркер завершает задачу после второго запуска',finish($firstWorker)===0 && Queue::stats()['processing']===0);
if(function_exists('pcntl_signal')) {
    Queue::push(Jobs::make('demo',['seconds'=>1]));$w=worker(false);
    waiting(fn()=>Queue::stats()['processing']===1);
    proc_terminate($w[0],2);
    check('SIGINT завершает текущую задачу',finish($w)===0 && Queue::stats()['processing']===0);
}
Queue::clear();
echo "Итого: $pass PASS, $fail FAIL\n";
exit($fail ? 1 : 0);
