<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Events;
use App\Models\EventRepository;
final class EventController
{
    public function index(): void
    {
        require_role('admin');
        $filters=self::filters($_GET);
        $result=(new EventRepository())->search($filters);
        header('X-Total-Count: '.$result['total']);
        json($result['items']);
    }
    public static function filters(array $input): array
    {
        $filters=[];
        foreach (['type','category','user_id','from','to','sort','limit','offset','request_id'] as $key) {
            if (!isset($input[$key])) continue;
            if (!is_string($input[$key])) validationError([$key=>'Ожидается строка']);
            $value=$input[$key];
            if ($key==='type' && !isset(Events::TYPES[$value])) validationError([$key=>'Неизвестный тип события']);
            if ($key==='category' && !in_array($value,['auth','data','system','search','ai'],true)) validationError([$key=>'Неизвестная категория']);
            if ($key==='sort' && !in_array($value,['time','-time'],true)) validationError([$key=>'Допустимы time и -time']);
            if ($key==='request_id' && !preg_match('/^[a-f0-9]{16}$/D',$value)) validationError([$key=>'Неверный номер запроса']);
            if (in_array($key,['user_id','limit','offset'],true)) {
                $max=['user_id'=>2147483647,'limit'=>1000,'offset'=>10000000][$key];
                if (!ctype_digit($value) || strlen($value)>10 || (int)$value<($key==='offset'?0:1) || (int)$value>$max) {
                    validationError([$key=>'Недопустимое число']);
                }
                $value=(int)$value;
            }
            if ($key==='from' || $key==='to') {
                if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m) || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) {
                    validationError([$key=>'Дата должна иметь формат ГГГГ-ММ-ДД']);
                }
            }
            $filters[$key]=$value;
        }
        if (isset($filters['from'],$filters['to']) && $filters['from']>$filters['to']) validationError(['from'=>'Начало периода позже окончания']);
        return $filters;
    }
    public function debugError(): void
    {
        require_role('admin');
        if (!config('debug')) notFound();
        throw new \RuntimeException('Учебная ошибка');
    }
}
