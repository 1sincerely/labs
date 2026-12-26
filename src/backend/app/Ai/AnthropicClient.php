<?php
declare(strict_types=1);
namespace App\Ai;
final class AnthropicClient implements AiClient
{
    public function __construct(private string $url,private string $model,private string $key='',private float $timeout=20){}
    public function identity(): array{return ['provider'=>'anthropic','model'=>$this->model,'endpoint'=>$this->url];}
    public static function parse(int $status,array $headers,string $raw): array
    {
        $d=AiHttp::decode($status,$headers,$raw);$parts=[];
        if(($d['stop_reason']??'')!=='end_turn'||!is_array($d['content']??null))throw new AiException('Ответ AI не завершён');
        foreach($d['content'] as $block){if(($block['type']??'')==='text'&&is_string($block['text']??null))$parts[]=$block['text'];}
        return AiHttp::result(implode("\n",$parts),$d['usage']['input_tokens']??null,$d['usage']['output_tokens']??null);
    }
    public function complete(string $system,string $user,array $options=[]): array
    {
        if($this->key===''||$this->model==='')throw new AiException('AI-сервис не настроен');
        [$status,$headers,$raw]=AiHttp::post(rtrim($this->url,'/').'/messages',['x-api-key: '.$this->key,'anthropic-version: 2023-06-01'],
            ['model'=>$this->model,'system'=>$system,'messages'=>[['role'=>'user','content'=>$user]],'temperature'=>$options['temperature']??0.2,'max_tokens'=>$options['max_tokens']??600],$this->timeout);
        return self::parse($status,$headers,$raw);
    }
}
