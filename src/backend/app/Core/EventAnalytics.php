<?php
declare(strict_types=1);
namespace App\Core;
final class EventAnalytics
{
    public static function run(): array
    {
        $names=['Ошибки по дням','События по типам','Активные пользователи','Последние 14 дней',
            'Категории','Активность по часам UTC','Неудачные входы с одного IP за час'];
        $queries=array_values(array_filter(array_map('trim',explode(';',file_get_contents(BASE_PATH.'/../database/sql/12_analytics.sql')))));
        $result=[];
        foreach ($queries as $i=>$sql) $result[]=['name'=>$names[$i]??'Запрос '.$i,'rows'=>Database::connection()->query($sql)->fetchAll()];
        return $result;
    }
}
