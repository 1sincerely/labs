<?php
if(($_SERVER['REQUEST_URI']??'')==='/ping'){echo 'ok';return;}
$body=json_decode(file_get_contents('php://input'),true);$anthropic=str_ends_with(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH),'/messages');
$user=$body['messages'][count($body['messages']??[])-1]['content']??'';
header('Content-Type: application/json');
$mode=$user;
if(str_contains($user,'flaky')){
    $dir=getenv('AI_STUB_STATE');$file=$dir.'/'.hash('sha256',($anthropic?'a':'o').$user);$n=is_file($file)?(int)file_get_contents($file):0;file_put_contents($file,(string)($n+1),LOCK_EX);$mode=$n<2?'500':'success';
}
if(preg_match('/^(400|401|429|500)$/D',$mode)){
    http_response_code((int)$mode);if($mode==='429')header('Retry-After: 0.01');
    echo json_encode(['error'=>['message'=>'Учебная ошибка: sk-stub-example-key']]);return;
}
if($mode==='timeout')usleep(350000);
if($mode==='badjson'){echo '{';return;}
if($mode==='shape'){echo '{}';return;}
$valid=$anthropic?isset($body['system'],$body['max_tokens'],$_SERVER['HTTP_X_API_KEY'],$_SERVER['HTTP_ANTHROPIC_VERSION']):(($body['messages'][0]['role']??'')==='system');
if(!$valid){http_response_code(400);echo '{"error":{"message":"Неверная структура запроса"}}';return;}
if($anthropic)echo json_encode(['content'=>[['type'=>'text','text'=>'Учебный'],['type'=>'text','text'=>'ответ']],'stop_reason'=>'end_turn','usage'=>['input_tokens'=>11,'output_tokens'=>7]],JSON_UNESCAPED_UNICODE);
else echo json_encode(['choices'=>[['message'=>['content'=>'Учебный ответ'],'finish_reason'=>'stop']],'usage'=>['prompt_tokens'=>11,'completion_tokens'=>7]],JSON_UNESCAPED_UNICODE);
