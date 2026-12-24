<?php
declare(strict_types=1);
namespace App\Core;
final class Analytics
{
    public const TITLES=['Ошибки по дням','События по типам','Последние 14 дней','Активные участники','Категории за 7 дней','Часы UTC','Поисковые запросы','Дни недели UTC','Ошибки и неудачные входы','Поиск без результата','Повторные неудачные входы'];
    public static function queries(): array
    {
        return array_values(array_filter(array_map('trim',explode(';',file_get_contents(BASE_PATH.'/../database/sql/clickhouse-analytics.sql')))));
    }
    public static function table(array $rows): void
    {
        if(!$rows){echo "Нет данных.\n";return;}
        echo implode(' | ',array_keys($rows[0]))."\n";
        foreach($rows as $row)echo implode(' | ',array_map(fn($v)=>(string)$v,$row))."\n";
    }
}
