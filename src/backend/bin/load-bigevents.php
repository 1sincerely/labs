<?php
require __DIR__.'/bootstrap.php';
use App\Core\Database;
use App\Core\BigEvents;
if(config('db')['name']!=='restaurant_app'&&!str_ends_with(config('db')['name'],'_test'))exit(1);
try {
    [$count,$anchor]=BigEvents::options();$start=microtime(true);$pdo=Database::connection();
    $pdo->exec('DROP TABLE IF EXISTS events_big');
    $pdo->exec('CREATE TABLE events_big(id BIGINT PRIMARY KEY,occurred_at TIMESTAMPTZ NOT NULL,type VARCHAR(30) NOT NULL,user_id INTEGER NOT NULL,duration_ms INTEGER NOT NULL)');
    for($from=1;$from<=$count;$from+=500000){
        $to=min($count,$from+499999);
        $pdo->exec("INSERT INTO events_big SELECT n,to_timestamp($anchor)-((n*7919)%7776000)*INTERVAL '1 second',
            CASE WHEN r<32 THEN 'order_updated' WHEN r<46 THEN 'login' WHEN r<60 THEN 'order_created' WHEN r<69 THEN 'logout' WHEN r<89 THEN 'search'
                WHEN r<92 THEN 'order_deleted' WHEN r<95 THEN 'login_failed' WHEN r<96 THEN 'server_error' ELSE 'dish_updated' END,
            1+(n*97)%500,5+(n*31)%200 FROM (SELECT n,(n*17)%100 AS r FROM generate_series(CAST($from AS bigint),CAST($to AS bigint)) n) t");
        echo 'Создано строк: '.$to.' из '.$count."\n";
    }
    $pdo->exec('CREATE INDEX events_big_time ON events_big(occurred_at)');$pdo->exec('ANALYZE events_big');
    printf("PostgreSQL: %d строк, %.2f с, начало отсчёта %s UTC\n",$count,microtime(true)-$start,gmdate('Y-m-d',$anchor));
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
