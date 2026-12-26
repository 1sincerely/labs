<?php
declare(strict_types=1);
namespace App\Ai;
final class OpenAiClient implements AiClient
{
    public function __construct(private string $url,private string $model,private string $key='',private float $timeout=20){}
    public function identity(): array{return ['provider'=>'openai','model'=>$this->model,'endpoint'=>$this->url];}
    public static function parse(int $status,array $headers,string $raw): array
    {
        $d=AiHttp::decode($status,$headers,$raw);
        if(($d['choices'][0]['finish_reason']??'')!=='stop')throw new AiException('Ответ AI не завершён');
        return AiHttp::result($d['choices'][0]['message']['content']??null,$d['usage']['prompt_tokens']??null,$d['usage']['completion_tokens']??null);
    }
    public function complete(string $system,string $user,array $options=[]): array
    {
        if($this->model==='')throw new AiException('Задайте модель AI');
        [$status,$headers,$raw]=AiHttp::post(rtrim($this->url,'/').'/chat/completions',$this->key===''?[]:['Authorization: Bearer '.$this->key],
            ['model'=>$this->model,'messages'=>[['role'=>'system','content'=>$system],['role'=>'user','content'=>$user]],'temperature'=>$options['temperature']??0.2,'max_tokens'=>$options['max_tokens']??600],$this->timeout);
        return self::parse($status,$headers,$raw);
    }
}
