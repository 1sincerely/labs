<?php
function labHttp(string $base,string $method,string $path,mixed $data=null,?string $token=null,array $extra=[]): array
{
    $ch=curl_init(rtrim($base,'/').$path);$headers=['Content-Type: application/json'];$responseHeaders=[];
    if($token)$headers[]='Authorization: Bearer '.$token;
    curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,
        CURLOPT_HTTPHEADER=>array_merge($headers,$extra),CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$responseHeaders){
            if(str_contains($line,':')){[$k,$v]=explode(':',$line,2);$responseHeaders[strtolower($k)]=trim($v);}return strlen($line);
        }]);
    if($data!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$error=curl_error($ch);unset($ch);
    return ['code'=>$status,'headers'=>$responseHeaders,'json'=>is_string($raw)?json_decode($raw,true):null,'raw'=>$raw,'error'=>$error];
}
function labPhp(string $file,array $args=[],array $overrides=[]): array
{
    $out=tmpfile();$err=tmpfile();$ini=php_ini_loaded_file();$cmd=[PHP_BINARY];if($ini)$cmd=array_merge($cmd,['-c',$ini]);
    $p=proc_open([...$cmd,BASE_PATH.'/'.$file,...$args],[0=>['pipe','r'],1=>$out,2=>$err],$pipes,BASE_PATH,array_merge(getenv(),$overrides));
    if(!is_resource($p))throw new RuntimeException('Не удалось запустить PHP');
    fclose($pipes[0]);$code=proc_close($p);rewind($out);rewind($err);$stdout=stream_get_contents($out);$stderr=stream_get_contents($err);fclose($out);fclose($err);
    return ['code'=>$code,'out'=>$stdout,'err'=>$stderr];
}
function labStartServer(array $overrides): array
{
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$error);if(!$socket)throw new RuntimeException($error);
    $address=stream_socket_get_name($socket,false);fclose($socket);$url='http://'.$address;
    $env=array_merge(getenv(),$overrides,['AI_MODE'=>'mock']);unset($env['PHP_CLI_SERVER_WORKERS']);
    $log=tmpfile();$ini=php_ini_loaded_file();$cmd=[PHP_BINARY];if($ini)$cmd=array_merge($cmd,['-c',$ini]);
    $p=proc_open([...$cmd,'-S',$address,'-t',BASE_PATH.'/public',BASE_PATH.'/public/index.php'],[0=>['pipe','r'],1=>$log,2=>$log],$pipes,BASE_PATH,$env);
    if(!is_resource($p))throw new RuntimeException('Не удалось запустить дополнительный сервер');fclose($pipes[0]);
    for($i=0;$i<80;$i++){usleep(50000);if(labHttp($url,'GET','/api/auth/me')['code']>0)return [$p,$log,$url];}
    proc_terminate($p);proc_close($p);fclose($log);throw new RuntimeException('Дополнительный сервер не запустился');
}
function labStopServer(array $server): void
{
    proc_terminate($server[0]);proc_close($server[0]);fclose($server[1]);
}
