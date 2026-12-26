<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Ai\AiFeatures;
use App\Ai\AiException;
use App\Ai\AiService;
use App\Core\Queue;
use App\Core\Database;
use App\Jobs\Jobs;
use App\Models\AiJobRepository;
use App\Models\SearchDocumentRepository;
final class AiController
{
    private function answer(callable $fn): never
    {
        try{$r=$fn();if(isset($r['cache']))header('X-AI-Cache: '.$r['cache']);json($r);}
        catch(AiException $e){$code=$e->getCode()===429?429:502;if($code===429)header('Retry-After: '.max(1,(int)ceil($e->retryAfter)));
            json(['error'=>$code===429?'Лимит AI-запросов исчерпан. Повторите позже.':'AI-сервис временно недоступен или вернул неверный ответ.'], $code);}
    }
    private function text(array $data,string $key,int $limit): string
    {
        $v=$data[$key]??null;if(!is_string($v)||trim($v)===''||mb_strlen($v)>$limit)validationError([$key=>'Введите от 1 до '.$limit.' символов']);return trim($v);
    }
    public function status(): void
    {
        $c=config('ai');$mode=$c['mode'];$key=$mode==='openai'?$c['openai_key']:($mode==='anthropic'?$c['anthropic_key']:'');
        json(['mode'=>$mode,'key_configured'=>$key!=='','model'=>$mode==='mock'?'mock-v1':($mode==='openai'?$c['openai_model']:$c['anthropic_model'])]);
    }
    public function summary(string $id): void
    {
        $data=AiFeatures::order(resourceId($id));if(!$data)notFound('Заказ не найден');$this->answer(fn()=>AiFeatures::run('summary',$data,(int)require_auth()['id']));
    }
    public function classify(string $id): void
    {
        $data=AiFeatures::order(resourceId($id));if(!$data)notFound('Заказ не найден');$this->answer(fn()=>AiFeatures::run('classify',$data,(int)require_auth()['id']));
    }
    public function describe(): void
    {
        $title=$this->text(body(),'title',200);$this->answer(fn()=>AiFeatures::run('describe',['title'=>$title],(int)require_auth()['id']));
    }
    public function translate(string $id): void
    {
        $dish=(new SearchDocumentRepository())->find(resourceId($id));if(!$dish)notFound('Блюдо не найдено');$input=body();$lang=$input['language']??'en';
        if(!in_array($lang,['en','de'],true))validationError(['language'=>'Допустимы en и de']);
        $this->answer(fn()=>AiFeatures::run('translate',['title'=>$dish['title'],'description'=>$dish['description'],'language'=>$lang],(int)require_auth()['id']));
    }
    public function ask(): void
    {
        $question=$this->text(body(),'question',500);$rows=AiFeatures::retrieve($question);
        $sources=array_map(fn($r)=>['id'=>(int)$r['id'],'title'=>mb_substr($r['title'],0,200),'description'=>mb_substr($r['description']??'',0,300)],$rows);
        if(!$sources)json(['text'=>'В меню не найдено подходящих источников. Уточните вопрос.','sources'=>[],'cache'=>'BYPASS','mode'=>config('ai')['mode']]);
        $this->answer(function()use($question,$sources){
            $r=AiFeatures::run('ask',['question'=>$question,'sources'=>$sources],(int)require_auth()['id'],function($text)use($sources){
                preg_match_all('/\[dish:(\d+)\]/',$text,$matches);foreach($matches[1] as $id)if(!in_array((int)$id,array_column($sources,'id'),true))throw new AiException('AI указал неизвестный источник');return null;
            });
            return $r+['sources'=>$sources];
        });
    }
    public function createCategorySummary(string $id): void
    {
        $id=resourceId($id);$category=AiFeatures::category($id);if(!$category)notFound('Категория не найдена');$repo=new AiJobRepository();$row=$repo->create((int)require_auth()['id'],$id);
        try {Queue::push(Jobs::make('ai_summary',['ai_job_id'=>(int)$row['id']]));}
        catch(\Throwable){$repo->update((int)$row['id'],'failed',null,'Очередь недоступна');json(['error'=>'Очередь недоступна'],503);}
        header('Location: /api/ai/jobs/'.$row['id']);json(['id'=>(int)$row['id'],'status'=>'queued'],202);
    }
    public function job(string $id): void
    {
        $r=(new AiJobRepository())->find(resourceId($id));if(!$r)notFound('AI-задача не найдена');$u=require_auth();if($r['user_id']!==(int)$u['id']&&$u['role']!=='admin')json(['error'=>'Нет доступа к задаче'],403);json($r);
    }
}
