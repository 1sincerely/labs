<?php
require __DIR__.'/bootstrap.php';
use App\Ai\AiService;
use App\Ai\AiException;
use App\Ai\AnthropicClient;
use App\Ai\OpenAiClient;
if(!isset(getopt('',['stub'])['stub'])){
    try{$client=AiService::client();$identity=$client->identity();echo 'Режим: '.$identity['provider'].'; модель: '.$identity['model']."\n";
        $r=$client->complete('Ответь кратко.','Проверка соединения');echo "AI-сервис отвечает.\n".\App\Ai\AiGuard::redact($r['text'])."\n";}
    catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}exit;
}
$passed=0;$failed=0;
function check(string $label,bool $ok): void{global $passed,$failed;$ok?$passed++:$failed++;echo ($ok?'PASS: ':'FAIL: ').$label."\n";}
$socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$socket)throw new RuntimeException($error);
$port=(int)substr(strrchr(stream_socket_get_name($socket,false),':'),1);fclose($socket);
$dir=sys_get_temp_dir().'/ai-stub-'.bin2hex(random_bytes(6));mkdir($dir);$env=getenv();$env['AI_STUB_STATE']=$dir;unset($env['PHP_CLI_SERVER_WORKERS']);
$proc=proc_open([PHP_BINARY,'-c',php_ini_loaded_file(),'-S','127.0.0.1:'.$port,__DIR__.'/ai-stub.php'],[0=>['pipe','r'],1=>['file',$dir.'/server.log','a'],2=>['file',$dir.'/server.log','a']],$pipes,null,$env);fclose($pipes[0]);
try {
    $ready=false;for($i=0;$i<40;$i++){if(@file_get_contents('http://127.0.0.1:'.$port.'/ping')==='ok'){$ready=true;break;}usleep(50000);}if(!$ready)throw new RuntimeException('Заглушка не запущена');
    foreach(['anthropic','openai'] as $name){
        $make=fn($timeout=1)=>$name==='anthropic'?new AnthropicClient('http://127.0.0.1:'.$port.'/v1','stub-model','stub-key',$timeout):new OpenAiClient('http://127.0.0.1:'.$port.'/v1','stub-model','stub-key',$timeout);
        $r=$make()->complete('Правила','success');check($name.': текст и токены',str_contains($r['text'],'ответ')&&$r['input_tokens']===11&&$r['output_tokens']===7);
        foreach([400=>false,401=>false,500=>true,429=>true] as $code=>$retry){
            $ok=false;try{$make()->complete('Правила',(string)$code);}catch(AiException $e){$ok=$e->getCode()===$code&&$e->retryable===$retry&&($code!==429||$e->retryAfter===.01);}
            check($name.': HTTP '.$code,$ok);
        }
        foreach(['badjson','shape'] as $mode){$ok=false;try{$make()->complete('Правила',$mode);}catch(AiException $e){$ok=$e->getCode()===502&&!$e->retryable;}check($name.': '.$mode,$ok);}
        $r=(new AiService($make()))->callWithRetry('Правила','flaky');check($name.': успех после двух сбоев',$r['attempts']===3);
        $ok=false;try{$make(.06)->complete('Правила','timeout');}catch(AiException $e){$ok=$e->getCode()===503&&$e->retryable;}check($name.': таймаут',$ok);usleep(400000);
    }
    $client=new class implements \App\Ai\AiClient {
        public int $calls=0;
        public function identity(): array{return ['provider'=>'stub','model'=>'test','endpoint'=>'local'];}
        public function complete(string $system,string $user,array $options=[]): array{$this->calls++;throw new AiException('Неверный ключ',401,false);}
    };
    try{(new AiService($client))->callWithRetry('','');}catch(AiException){}check('401 не повторяется',$client->calls===1);
}finally{proc_terminate($proc);proc_close($proc);foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);}
echo "Итого: $passed PASS, $failed FAIL\n";exit($failed?1:0);
