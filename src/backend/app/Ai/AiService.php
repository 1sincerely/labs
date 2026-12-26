<?php
declare(strict_types=1);
namespace App\Ai;
use App\Core\Queue;
use App\Core\Events;
final class AiService
{
    private AiClient $client;
    public function __construct(?AiClient $client=null){$this->client=$client??self::client();}
    public static function client(): AiClient
    {
        $c=config('ai');return match($c['mode']){
            'mock'=>new MockClient(),
            'openai'=>new OpenAiClient($c['openai_url'],$c['openai_model'],$c['openai_key'],$c['timeout']),
            'anthropic'=>new AnthropicClient($c['anthropic_url'],$c['anthropic_model'],$c['anthropic_key'],$c['timeout']),
            default=>throw new AiException('Неизвестный режим AI')};
    }
    public static function clear(): void
    {
        $redis=Queue::redis();$prefix=config('cache')['prefix'];$cursor=null;
        do {
            $keys=$redis->scan($cursor,$prefix.'ai:*',100);
            foreach($keys?:[] as $key)if(str_starts_with($key,$prefix))$redis->del(substr($key,strlen($prefix)));
        } while($cursor!==0);
    }
    public function callWithRetry(string $system,string $user,array $options=[]): array
    {
        $cfg=config('ai');$attempts=max(1,min(3,$cfg['attempts']));
        for($i=1;;$i++){
            try{$r=$this->client->complete($system,$user,$options);$r['attempts']=$i;return $r;}
            catch(AiException $e){if(!$e->retryable||$i>=$attempts)throw $e;
                $delay=max($cfg['backoff']*(2**($i-1)),$e->retryAfter);if($delay>10)throw $e;usleep((int)($delay*1000000));}
        }
    }
    public function ask(string $feature,string $system,string $user,int $userId,?callable $validate=null): array
    {
        $system=AiGuard::redact($system);$user=AiGuard::redact($user);$identity=$this->client->identity();$start=microtime(true);$cache='MISS';$r=[];
        $key='ai:cache:'.hash('sha256',json_encode([$userId,$identity,$feature,$system,$user,['temperature'=>0.2,'max_tokens'=>600]],JSON_THROW_ON_ERROR));
        $redis=null;try{$redis=Queue::redis();}catch(\Throwable){}
        $bypass=config('debug')&&($_SERVER['HTTP_X_CACHE_MODE']??'')==='off';
        try {
            if(!$bypass&&$redis){$raw=null;try{$raw=$redis->get($key);}catch(\Throwable){$redis=null;}if(is_string($raw)){
                try{$r=json_decode($raw,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){$redis->del($key);$r=[];}
                if(is_string($r['text']??null)&&is_int($r['input_tokens']??null)&&is_int($r['output_tokens']??null)){$cache='HIT';if($validate)$r['data']=$validate($r['text']);return $r+['cache'=>$cache,'mode'=>$identity['provider']];}
            }}
            if(!$redis||$bypass)$cache='BYPASS';
            if(!$redis&&$identity['provider']!=='mock')throw new AiException('AI временно недоступен без ограничителя запросов',503);
            if($redis){
                $limit=config('ai')['limit'];if(config('debug')&&isset($_SERVER['HTTP_X_AI_LIMIT']))$limit=max(1,min($limit,(int)$_SERVER['HTTP_X_AI_LIMIT']));
                $bucket='ai:limit:'.$userId.':'.intdiv(time(),60);
                try{$count=$redis->eval("local n=redis.call('INCR',KEYS[1]); if n==1 then redis.call('EXPIRE',KEYS[1],120) end return n",[$bucket],1);}catch(\Throwable){if($identity['provider']!=='mock')throw new AiException('AI временно недоступен без ограничителя запросов',503);$count=0;$redis=null;$cache='BYPASS';}
                if($count>$limit)throw new AiException('Лимит AI-запросов исчерпан',429,false,60-time()%60);
            }
            $r=$this->callWithRetry($system,$user);$r['text']=AiGuard::redact($r['text']);
            if($validate)$r['data']=$validate($r['text']);
            if($redis&&!$bypass){try{$redis->setex($key,config('ai')['ttl'],json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}catch(\Throwable){$cache='BYPASS';}}
            return $r+['cache'=>$cache,'mode'=>$identity['provider']];
        } catch(AiException $e){$cache='error';throw $e;}
        finally {Events::log('ai_request','Обращение к AI',['feature'=>$feature,'provider'=>$identity['provider'],'model'=>$identity['model'],
            'input_chars'=>mb_strlen($system.$user),'output_chars'=>mb_strlen($r['text']??''),'usage'=>['input'=>$cache==='HIT'?0:($r['input_tokens']??0),
            'output'=>$cache==='HIT'?0:($r['output_tokens']??0)],'took_ms'=>round((microtime(true)-$start)*1000,2),'status'=>$cache==='HIT'?'cached':strtolower($cache)],['user_id'=>$userId]);}
    }
}
