<?php
require dirname(__DIR__).'/bin/bootstrap.php';
require BASE_PATH.'/bin/reset-db.php';
use App\Core\Database;
use App\Core\Events;
use App\Core\EventAnalytics;
$base=rtrim($argv[1]??'http://127.0.0.1:8000','/');$passed=0;$failed=0;
function check(string $label,bool $ok): void {
    global $passed,$failed;
    $ok ? $passed++ : $failed++;
    echo ($ok?'PASS: ':'FAIL: ').$label."\n";
}
function req(string $method,string $path,mixed $body=null,?string $token=null): array {
    global $base;
    $headers=['Content-Type: application/json'];
    if($token)$headers[]='Authorization: Bearer '.$token;
    $opts=['method'=>$method,'header'=>implode("\r\n",$headers),'ignore_errors'=>true,'timeout'=>15];
    if($body!==null)$opts['content']=json_encode($body,JSON_UNESCAPED_UNICODE);
    if(function_exists('http_clear_last_response_headers'))http_clear_last_response_headers();
    $raw=file_get_contents($base.$path,false,stream_context_create(['http'=>$opts]));
    $responseHeaders=function_exists('http_get_last_response_headers') ? (http_get_last_response_headers()??[]) : ($http_response_header??[]);
    preg_match('/ (\d{3}) /',$responseHeaders[0]??'', $m);
    $headers=[];
    foreach($responseHeaders as $line)if(str_contains($line,':')) {[$key,$value]=explode(':',$line,2);$headers[strtolower($key)]=trim($value);}
    return ['code'=>(int)($m[1]??0),'json'=>json_decode($raw,true),'headers'=>$headers];
}
function eventFor(array $response,string $type): ?array {
    $s=Database::connection()->prepare('SELECT * FROM events WHERE request_id=:request AND type=:type');
    $s->execute(['request'=>$response['headers']['x-request-id']??'', 'type'=>$type]);
    return $s->fetch()?:null;
}
function countType(string $type): int {
    $s=Database::connection()->prepare('SELECT COUNT(*) FROM events WHERE type=:type');$s->execute(['type'=>$type]);return (int)$s->fetchColumn();
}
$pdo=Database::connection();
$login=req('POST','/api/auth/login',['email'=>'admin@example.test','password'=>'123456']);$admin=$login['json']['token'];
$event=eventFor($login,'login');
check('В ответе есть X-Request-Id',preg_match('/^[a-f0-9]{16}$/D',$login['headers']['x-request-id']??'')===1);
check('Вход записан с автором',$event!==null && (int)$event['user_id']===1);
check('request_id связывает ответ и событие',$event['request_id']===$login['headers']['x-request-id']);
check('Категория входа auth',$event['category']==='auth');
check('IP запроса записан',$event['ip']==='127.0.0.1');
check('Пароль и токен не записаны',!str_contains($event['details'],'123456') && !str_contains($event['details'],$admin));
$wrong=req('POST','/api/auth/login',['email'=>'admin@example.test','password'=>'wrong']);
$e=eventFor($wrong,'login_failed');
check('Неверный пароль записан',$wrong['code']===401 && json_decode($e['details'],true)['reason']==='wrong_password');
$unknown=req('POST','/api/auth/login',['email'=>'absent@example.test','password'=>'wrong']);$e=eventFor($unknown,'login_failed');
check('Неизвестный email записан без автора',$e['user_id']===null && json_decode($e['details'],true)['reason']==='unknown_email');
$waiter=req('POST','/api/auth/login',['email'=>'ivan@example.test','password'=>'123456'])['json']['token'];
$logout=req('POST','/api/auth/logout',null,$waiter);
check('Выход записан до отзыва токена',(int)eventFor($logout,'logout')['user_id']===2);
check('После выхода токен не действует',req('GET','/api/auth/me',null,$waiter)['code']===401);
$clean=Events::clean(['PASSWORD'=>'hidden','safe'=>7,'nested'=>[['accessToken'=>'hidden','ok'=>true]],'obj'=>(object)['client_secret'=>'hidden','name'=>'x']]);
check('Секреты удаляются во вложенных массивах',!isset($clean['PASSWORD'],$clean['nested'][0]['accessToken']) && $clean['nested'][0]['ok']===true);
check('Секреты удаляются во вложенных объектах',!isset($clean['obj']['client_secret']) && $clean['obj']['name']==='x');
check('Безопасные поля сохранены',$clean['safe']===7);
check('Неизвестный тип не ломает приложение',Events::log('bad_type','test')===false);
$created=req('POST','/api/orders',['clientId'=>1,'items'=>[['dishId'=>1,'quantity'=>1]]],$admin);$id=$created['json']['id'];
check('Создание заказа записано',(int)eventFor($created,'order_created')['entity_id']===$id);
$patch=req('PATCH','/api/orders/'.$id,['status'=>'ready'],$admin);$e=eventFor($patch,'order_updated');
check('Изменение заказа содержит изменённое поле',json_decode($e['details'],true)['changed']===['status']);
check('В журнале есть старый и новый статус',json_decode($e['details'],true)['status']===['new','ready']);
$n=countType('order_updated');req('PATCH','/api/orders/'.$id,['status'=>'ready'],$admin);
check('Повтор того же статуса не создаёт событие',countType('order_updated')===$n);
$n=countType('order_created');req('POST','/api/orders',['items'=>[]],$admin);
check('После 422 нет события создания',countType('order_created')===$n);
$deleted=req('DELETE','/api/orders/'.$id,null,$admin);
check('Удаление заказа записано',eventFor($deleted,'order_deleted')!==null);
$n=countType('order_deleted');req('DELETE','/api/orders/'.$id,null,$admin);
check('После 404 нет события удаления',countType('order_deleted')===$n);
$dish=req('POST','/api/dishes',['name'=>'Событие блюдо','categoryId'=>1,'price'=>10],$admin);$dishId=$dish['json']['id'];
check('Создание блюда записано',eventFor($dish,'dish_created')!==null);
$change=req('PATCH','/api/dishes/'.$dishId,['price'=>20],$admin);
check('Изменение блюда записано',json_decode(eventFor($change,'dish_updated')['details'],true)['changed']===['price']);
$del=req('DELETE','/api/dishes/'.$dishId,null,$admin);
check('Удаление блюда записано',eventFor($del,'dish_deleted')!==null);
$n=countType('dish_deleted');req('DELETE','/api/dishes/1',null,$admin);
check('После 409 нет события удаления блюда',countType('dish_deleted')===$n);
$error=req('GET','/api/debug/error',null,$admin);$e=eventFor($error,'server_error');
check('Учебная ошибка: 500 и событие',$error['code']===500 && $e!==null);
check('Ошибка содержит метод и путь',json_decode($e['details'],true)['path']==='/api/debug/error');
check('Ошибка не содержит текст исключения',!str_contains($e['details'],'Учебная ошибка'));
$events=req('GET','/api/events',null,$admin);
check('Журнал доступен администратору',$events['code']===200 && isset($events['headers']['x-total-count']));
check('Журнал возвращает имя пользователя',array_key_exists('user_name',$events['json'][0]));
$waiter=req('POST','/api/auth/login',['email'=>'ivan@example.test','password'=>'123456'])['json']['token'];
check('Журнал запрещён официанту',req('GET','/api/events',null,$waiter)['code']===403);
check('Без токена журнал недоступен',req('GET','/api/events')['code']===401);
$filtered=req('GET','/api/events?type=login&user_id=1',null,$admin);
check('Сочетаются фильтры типа и автора',count($filtered['json'])>0 && count(array_filter($filtered['json'],fn($e)=>$e['type']==='login'&&(int)$e['user_id']===1))===count($filtered['json']));
check('Общее число учитывает фильтры',(int)$filtered['headers']['x-total-count']===count($filtered['json']));
$rid=$login['headers']['x-request-id'];$byRequest=req('GET','/api/events?request_id='.$rid,null,$admin);
check('Можно найти события конкретного запроса',count($byRequest['json'])===1 && $byRequest['json'][0]['request_id']===$rid);
$one=req('GET','/api/events?sort=time&limit=1',null,$admin);$two=req('GET','/api/events?sort=time&limit=1&offset=1',null,$admin);
check('Постраничный вывод работает',count($one['json'])===1 && $one['json'][0]['id']!==$two['json'][0]['id']);
$desc=req('GET','/api/events?sort=-time&limit=1',null,$admin);
check('Сортировка по времени меняется',(int)$desc['json'][0]['id']>(int)$one['json'][0]['id']);
foreach (['limit=0','limit=1001','offset=-1','user_id=abc','sort=id','from=2026-02-30','from=2026-12-02&to=2026-12-01','type[]=login','category=other','type='.rawurlencode("login' OR 1=1 --")] as $query) {
    check('Неверный фильтр: '.$query,req('GET','/api/events?'.$query,null,$admin)['code']===422);
}
$stmt=$pdo->prepare("INSERT INTO events (occurred_at,type,category,description,request_id) VALUES (:at,'login','auth','Граница даты','ffffffffffffffff')");
$stmt->execute(['at'=>'2026-01-15 23:59:59.999999+00']);
$stmt->execute(['at'=>'2026-01-16 00:00:00+00']);
$date=req('GET','/api/events?from=2026-01-15&to=2026-01-15',null,$admin);
check('Верхняя граница включает весь день',count($date['json'])===1 && gmdate('Y-m-d',strtotime($date['json'][0]['occurred_at']))==='2026-01-15');
$pdo->exec('ALTER TABLE events RENAME TO events_unavailable_test');
try {
    $ok=req('POST','/api/auth/login',['email'=>'admin@example.test','password'=>'123456']);
    check('Ошибка журнала не ломает успешный вход',$ok['code']===200);
} finally {$pdo->exec('ALTER TABLE events_unavailable_test RENAME TO events');}
$report=req('POST','/api/reports',(object)[],$admin);$reportId=$report['json']['id'];
$cmd=[PHP_BINARY,'-c',php_ini_loaded_file(),BASE_PATH.'/bin/worker.php','--until-empty'];
$proc=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fclose($pipes[0]);
stream_get_contents($pipes[1]);fclose($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[2]);proc_close($proc);
$download=req('GET','/api/reports/'.$reportId.'/download',null,$admin);
check('Скачивание отчёта создаёт событие',eventFor($download,'report_downloaded')!==null);
$result=EventAnalytics::run();$total=(int)$pdo->query('SELECT COUNT(*) FROM events')->fetchColumn();
check('Подготовлены семь SQL-запросов',count($result)===7);
check('Сумма по типам совпадает с журналом',array_sum(array_column($result[1]['rows'],'total'))===$total);
check('Сумма по категориям совпадает с журналом',array_sum(array_column($result[4]['rows'],'total'))===$total);
check('Доли категорий дают 100 процентов',abs(array_sum(array_column($result[4]['rows'],'percent'))-100)<0.02);
check('Группировка по часам учитывает весь журнал',array_sum(array_column($result[5]['rows'],'total'))===$total);
echo "Итого: $passed PASS, $failed FAIL\n";
exit($failed?1:0);
