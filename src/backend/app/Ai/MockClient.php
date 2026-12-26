<?php
declare(strict_types=1);
namespace App\Ai;
final class MockClient implements AiClient
{
    public function identity(): array{return ['provider'=>'mock','model'=>'mock-v1','endpoint'=>'local'];}
    public function complete(string $system,string $user,array $options=[]): array
    {
        if(str_contains($user,'[[mock:fail]]'))throw new AiException('Учебный сбой AI',503,true);
        if(str_contains($user,'[[mock:html]]'))$text='<img src=x onerror=alert(1)> Учебный ответ';
        elseif(str_contains($system,'FUNCTION:classify'))$text=str_contains($user,'[[mock:badjson]]')?'не JSON':json_encode(['priority'=>'normal','tags'=>['ресторан','заказ']],JSON_UNESCAPED_UNICODE);
        elseif(str_contains($system,'FUNCTION:describe'))$text='Описание-заготовка для меню. Состав и способ приготовления требуется уточнить у кухни.';
        elseif(str_contains($system,'FUNCTION:translate'))$text='Mock translation: the dish description needs editorial review.';
        elseif(str_contains($system,'FUNCTION:ask')){
            preg_match('/"id"\s*:\s*(\d+)/u',$user,$m);$text=isset($m[1])?'В меню найдена подходящая позиция [dish:'.$m[1].']. Проверьте её описание в источниках.':'Подходящих блюд не найдено.';
        }elseif(str_contains($system,'FUNCTION:category'))$text='Категория объединяет перечисленные блюда. Доступность и состав указаны в данных; предложения AI требуют проверки.';
        else $text='Заказ содержит перечисленные позиции. Текущий статус и комментарии переданы в данных; состав заказа остаётся без изменений.';
        return ['text'=>$text,'input_tokens'=>(int)ceil(mb_strlen($system.$user)/4),'output_tokens'=>(int)ceil(mb_strlen($text)/4)];
    }
}
