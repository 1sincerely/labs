<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');

require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';
$requestStarted=hrtime(true);
header_register_callback(static function()use($requestStarted){
    header('X-Response-Time: '.number_format((hrtime(true)-$requestStarted)/1e6,2,'.','').' ms');
    header('X-DB-Queries: '.\App\Core\Profiler::$queries);
});
$GLOBALS['request_id']=bin2hex(random_bytes(8));
header('X-Request-Id: '.$GLOBALS['request_id']);

$path=rtrim(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)?:'/','/')?:'/';
// Клиент и API обслуживаются с одного origin. Исходники frontend остаются в src/frontend.
if(!str_starts_with($path,'/api/')&&$path!=='/api') {
    $target=$path==='/'||$path==='/client'?'/index.html':(str_starts_with($path,'/client/')?substr($path,7):'');
    $root=realpath(BASE_PATH.'/../frontend');$file=$target?realpath($root.$target):false;
    $ext=$file?pathinfo($file,PATHINFO_EXTENSION):'';
    if(!$file||!str_starts_with($file,$root.DIRECTORY_SEPARATOR)||!is_file($file)||!in_array($ext,['html','js','css'],true)) {http_response_code(404);exit;}
    header('Content-Type: '.['html'=>'text/html','js'=>'text/javascript','css'=>'text/css'][$ext].'; charset=utf-8');
    readfile($file);exit;
}

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$router = new App\Core\Router();
require BASE_PATH . '/routes/web.php';

try {
    // Единственная открытая точка API — вход. Остальные запросы проходят проверку токена.
    if(!($path==='/api/auth/login'&&$_SERVER['REQUEST_METHOD']==='POST')) {
        $header=$_SERVER['HTTP_AUTHORIZATION']??'';
        $token=preg_match('/^Bearer ([a-f0-9]{64})$/D',$header,$m)?$m[1]:'';
        $user=\App\Core\Auth::user($token);
        if(!$user) json(['error'=>'Требуется авторизация'],401);
        $GLOBALS['current_user']=$user;$GLOBALS['current_token']=$token;
    }
    $router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
} catch (\App\Core\DatabaseUnavailable $e) {
    \App\Core\Events::serverError($e);
    json(['error'=>'База данных недоступна'],503);
} catch (\PDOException $e) {
    error_log($e->getMessage());
    // Дополнительное задание: нарушения UNIQUE, FK и RESTRICT возвращают 409.
    if(in_array((string)$e->getCode(),['23505','23503','23001'],true)) json(['error'=>'Операция нарушает связи или уникальность данных'],409);
    \App\Core\Events::serverError($e);
    json(['error'=>'Ошибка сервера, попробуйте позже'],500);
} catch (\Throwable $e) {
    error_log($e->getMessage());\App\Core\Events::serverError($e);json(['error'=>'Ошибка сервера, попробуйте позже'],500);
}
