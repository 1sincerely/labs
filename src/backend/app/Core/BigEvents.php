<?php
declare(strict_types=1);
namespace App\Core;
final class BigEvents
{
    public static function options(): array
    {
        $options=getopt('',['count:']);$n=filter_var($options['count']??5000000,FILTER_VALIDATE_INT,['options'=>['min_range'=>1000,'max_range'=>10000000]]);
        if($n===false)throw new \InvalidArgumentException('count: от 1000 до 10000000');
        $date=getenv('BENCHMARK_DATE')?:gmdate('Y-m-d');
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))throw new \InvalidArgumentException('Неверная дата');
        return [$n,(new \DateTimeImmutable($date,new \DateTimeZone('UTC')))->getTimestamp()];
    }
    public static function cases(): array
    {
        return ['События по типам'=>[
            'SELECT type,COUNT(*) AS total FROM events_big GROUP BY type ORDER BY total DESC,type',
            'SELECT type,count() AS total FROM events_big GROUP BY type ORDER BY total DESC,type'],
            'События по дням'=>[
                "SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day,COUNT(*) AS total FROM events_big GROUP BY day ORDER BY day",
                'SELECT toDate(occurred_at) AS day,count() AS total FROM events_big GROUP BY day ORDER BY day'],
            'Активные участники'=>[
                'SELECT user_id,COUNT(*) AS total FROM events_big GROUP BY user_id ORDER BY total DESC,user_id LIMIT 10',
                'SELECT user_id,count() AS total FROM events_big GROUP BY user_id ORDER BY total DESC,user_id LIMIT 10'],
            'Среднее время по типам'=>[
                'SELECT type,ROUND(AVG(duration_ms),1) AS avg_ms FROM events_big GROUP BY type ORDER BY type',
                'SELECT type,round(avg(duration_ms),1) AS avg_ms FROM events_big GROUP BY type ORDER BY type'],
            'Часы за последние 7 дней'=>[
                "SELECT EXTRACT(HOUR FROM occurred_at AT TIME ZONE 'UTC')::int AS hour,COUNT(*) AS total FROM events_big WHERE occurred_at>=to_timestamp(:asof)-INTERVAL '7 days' GROUP BY hour ORDER BY hour",
                'SELECT toHour(occurred_at) AS hour,count() AS total FROM events_big WHERE occurred_at>=toDateTime({asof:UInt64})-INTERVAL 7 DAY GROUP BY hour ORDER BY hour'],
            'Разные участники поиска'=>[
                "SELECT COUNT(DISTINCT user_id) AS users FROM events_big WHERE type='search'",
                "SELECT uniqExact(user_id) AS users FROM events_big WHERE type='search'"]];
    }
}
