<?php
// Запуск: php tests/api-tests.php http://127.0.0.1:8000
// В начале восстанавливается небольшой учебный набор в базе приложения.
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__));define('APP_PATH',BASE_PATH.'/app');
require APP_PATH.'/autoload.php';require APP_PATH.'/helpers.php';
require BASE_PATH.'/bin/reset-db.php';
$base=rtrim($argv[1]??'http://127.0.0.1:8000','/');$passed=0;$failed=0;
function check(string $label,bool $ok): void
{
    global $passed,$failed;
    $ok?$passed++:$failed++;
    echo ($ok?'PASS':'FAIL').': '.$label."\n";
}
function call(string $method,string $path,mixed $body=null,?string $token=null): array
{
    global $base;
    $headers=['Content-Type: application/json'];
    if($token) $headers[]='Authorization: Bearer '.$token;
    $options=['method'=>$method,'header'=>implode("\r\n",$headers),'ignore_errors'=>true,'timeout'=>10];
    if($body!==null) $options['content']=is_string($body)?$body:json_encode($body,JSON_UNESCAPED_UNICODE);
    $raw=@file_get_contents($base.$path,false,stream_context_create(['http'=>$options]));
    $responseHeaders=$http_response_header??[];
    preg_match('/\s(\d{3})\s/',$responseHeaders[0]??'', $m);
    return ['status'=>(int)($m[1]??0),'json'=>$raw?json_decode($raw,true):null,'raw'=>$raw,'headers'=>$responseHeaders];
}
function login(string $email): array {return call('POST','/api/auth/login',['email'=>$email,'password'=>'123456']);}
check('без токена — 401',call('GET','/api/orders')['status']===401);
check('неверный токен — 401',call('GET','/api/orders',null,'bad')['status']===401);
check('пустая форма входа — 422',call('POST','/api/auth/login',[])['status']===422);
$wrong=call('POST','/api/auth/login',['email'=>'admin@example.test','password'=>'wrong']);
$unknown=call('POST','/api/auth/login',['email'=>'missing@example.test','password'=>'wrong']);
check('неверный пароль — 401',$wrong['status']===401);
check('неизвестный email — 401',$unknown['status']===401);
check('одинаковое сообщение неверного входа',$wrong['json']['error']===$unknown['json']['error']);
$a=login('admin@example.test');check('вход администратора — 200',$a['status']===200);
$admin=$a['json']['token']??'';
check('токен — 64 случайных hex-символа',preg_match('/^[a-f0-9]{64}$/D',$admin)===1);
check('в ответе есть срок токена',isset($a['json']['expires_at']));
check('хеш пароля не возвращается',!str_contains($a['raw']?:'','password_hash'));
$pdo=\App\Core\Database::connection();
$hash=$pdo->query("SELECT password_hash FROM users WHERE login='admin'")->fetchColumn();
check('пароль хранится хешем',$hash!=='123456'&&password_verify('123456',$hash));
$tokenHash=$pdo->query('SELECT token_hash FROM auth_tokens ORDER BY id DESC LIMIT 1')->fetchColumn();
check('в БД хранится sha256 токена',$tokenHash===hash('sha256',$admin)&&$tokenHash!==$admin);
check('me возвращает пользователя',call('GET','/api/auth/me',null,$admin)['json']['role']==='admin');
$w=login('ivan@example.test');check('вход официанта — 200',$w['status']===200);$waiter=$w['json']['token']??'';
check('неактивный пользователь — 403',login('alex@example.test')['status']===403);
check('клиенты загружаются',count(call('GET','/api/clients',null,$admin)['json']??[])===5);
check('блюда загружаются',count(call('GET','/api/dishes',null,$admin)['json']??[])===6);
$orders=call('GET','/api/orders',null,$admin);check('исходный список — 5 заказов',$orders['status']===200&&count($orders['json'])===5);
check('новые заказы первыми',$orders['json'][0]['id']===6);
$d=call('GET','/api/orders/6',null,$admin);check('детали содержат позиции',count($d['json']['items']??[])===2&&$d['json']['total']===730);
$filtered=call('GET','/api/orders?status=cooking',null,$admin);
check('фильтр статуса',count($filtered['json'])===2&&count(array_filter($filtered['json'],fn($o)=>$o['status']==='cooking'))===2);
$inj=call('GET','/api/orders?q='.rawurlencode("' OR 1=1 --"),null,$admin);
check('SQL-инъекция в поиске не срабатывает',$inj['status']===200&&$inj['json']===[]);
check('сортировка ограничена списком',call('GET','/api/orders?sort='.rawurlencode('id;DROP TABLE orders'),null,$admin)['status']===422);
$body=['clientId'=>1,'comment'=>'<img src=x onerror=alert(1)>','items'=>[
    ['dishId'=>1,'quantity'=>2,'price'=>1,'notes'=>'Без лука'],['dishId'=>5,'quantity'=>1]]];
$new=call('POST','/api/orders',$body,$admin);check('создание заказа — 201',$new['status']===201);$id=$new['json']['id']??0;
check('Location соответствует id',in_array('Location: /api/orders/'.$id,$new['headers'],true));
check('сумма вычислена сервером, цена клиента игнорируется',($new['json']['total']??null)===980);
$read=call('GET','/api/orders/'.$id,null,$admin);
check('созданный заказ хранится в PostgreSQL',$read['status']===200&&$read['json']['items'][0]['quantity']===2);
check('PATCH изменяет статус',call('PATCH','/api/orders/'.$id,['status'=>'ready'],$admin)['json']['status']==='ready');
$bad=call('PATCH','/api/orders/'.$id,['status'=>'invalid'],$admin);
check('422 содержит error и errors',$bad['status']===422&&isset($bad['json']['error'],$bad['json']['errors']['status']));
check('прямой DELETE официантом — 403',call('DELETE','/api/orders/'.$id,null,$waiter)['status']===403);
check('управление меню официантом — 403',call('POST','/api/dishes',['name'=>'Тест','categoryId'=>1,'price'=>10],$waiter)['status']===403);
check('связанное блюдо нельзя удалить — 409',call('DELETE','/api/dishes/1',null,$admin)['status']===409);
check('некорректный JSON — 400',call('POST','/api/orders','abc',$admin)['status']===400);
check('пустой состав — 422',call('POST','/api/orders',['items'=>[]],$admin)['status']===422);
$badClient=$body;$badClient['clientId']=99999;
check('неизвестный клиент — 422',call('POST','/api/orders',$badClient,$admin)['status']===422);
$badQty=$body;$badQty['items'][0]['quantity']=0;
check('нулевое количество — 422',call('POST','/api/orders',$badQty,$admin)['status']===422);
$duplicate=$body;$duplicate['items'][]=$body['items'][0];
check('повтор блюда отдельной строкой — 422',call('POST','/api/orders',$duplicate,$admin)['status']===422);
check('ошибочный тип названия — 422',call('POST','/api/dishes',['name'=>[],'categoryId'=>1,'price'=>10],$admin)['status']===422);
check('некорректный id — 404',call('GET','/api/orders/1abc',null,$admin)['status']===404);
$dish=call('POST','/api/dishes',['name'=>'Учебное блюдо','categoryId'=>1,'price'=>12.50],$admin);$dishId=$dish['json']['id']??0;
check('администратор создаёт блюдо',$dish['status']===201);
check('администратор изменяет блюдо',call('PATCH','/api/dishes/'.$dishId,['price'=>15],$admin)['json']['price']===15);
check('администратор удаляет блюдо',call('DELETE','/api/dishes/'.$dishId,null,$admin)['status']===204);
$deleted=call('DELETE','/api/orders/'.$id,null,$admin);
check('удаление заказа — 204 без тела',$deleted['status']===204&&$deleted['raw']==='');
check('повторное удаление — 404',call('DELETE','/api/orders/'.$id,null,$admin)['status']===404);
check('позиции удалены каскадно',(int)$pdo->query('SELECT COUNT(*) FROM order_items WHERE order_id='.(int)$id)->fetchColumn()===0);
check('logout — 204',call('POST','/api/auth/logout',null,$admin)['status']===204);
check('отозванный токен — 401',call('GET','/api/auth/me',null,$admin)['status']===401);
$expired=login('admin@example.test')['json']['token'];
$s=$pdo->prepare("UPDATE auth_tokens SET expires_at=CURRENT_TIMESTAMP-INTERVAL '1 minute' WHERE token_hash=:hash");$s->execute(['hash'=>hash('sha256',$expired)]);
check('истёкший токен — 401',call('GET','/api/auth/me',null,$expired)['status']===401);
echo "\nИтого: $passed PASS, $failed FAIL\n";
exit($failed?1:0);
