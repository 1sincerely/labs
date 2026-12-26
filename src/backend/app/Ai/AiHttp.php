<?php
declare(strict_types=1);
namespace App\Ai;
final class AiHttp
{
    public static function post(string $url,array $headers,array $body,float $timeout): array
    {
        if(!function_exists('curl_init'))throw new AiException('Расширение curl не установлено');
        $ch=curl_init($url);$received=[];
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json'],$headers),CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_CONNECTTIMEOUT_MS=>min(2000,(int)($timeout*1000)),CURLOPT_TIMEOUT_MS=>(int)($timeout*1000),
            CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$received){if(str_contains($line,':')){[$k,$v]=explode(':',$line,2);$received[strtolower(trim($k))]=trim($v);}return strlen($line);}]);
        $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);unset($ch);
        if($raw===false)throw new AiException('AI-сервис недоступен',503,true);
        return [$status,$received,$raw];
    }
    public static function decode(int $status,array $headers,string $raw): array
    {
        if($status<200||$status>=300){
            $retry=$status===429||$status>=500;
            $value=$headers['retry-after']??0;$after=is_numeric($value)?(float)$value:max(0,(strtotime((string)$value)?:time())-time());
            throw new AiException($status===401?'AI-сервис не настроен':'AI-сервис отклонил запрос', $status,$retry,$after);
        }
        try{$data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new AiException('Неожиданный формат ответа AI');}
        if(!is_array($data)||array_is_list($data))throw new AiException('Неожиданный формат ответа AI');
        return $data;
    }
    public static function result(mixed $text,mixed $input,mixed $output): array
    {
        if(!is_string($text)||trim($text)===''||mb_strlen($text)>20000||!is_int($input)||!is_int($output)||$input<0||$output<0)throw new AiException('Неожиданный формат ответа AI');
        return ['text'=>trim($text),'input_tokens'=>$input,'output_tokens'=>$output];
    }
}
