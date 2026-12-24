<?php
require __DIR__.'/bootstrap.php';
use App\Core\ClickHouse;
use App\Core\BigEvents;
try {
    [$count,$anchor]=BigEvents::options();$start=microtime(true);
    ClickHouse::execute('DROP TABLE IF EXISTS events_big');
    ClickHouse::execute("CREATE TABLE events_big(id UInt64,occurred_at DateTime('UTC'),type LowCardinality(String),user_id UInt32,duration_ms UInt32) ENGINE=MergeTree PARTITION BY toYYYYMM(occurred_at) ORDER BY (toDate(occurred_at),type,id)");
    for($from=1;$from<=$count;$from+=1000000){
        $size=min(1000000,$count-$from+1);
        ClickHouse::execute("INSERT INTO events_big SELECT number,toDateTime($anchor)-toIntervalSecond((number*7919)%7776000),
            multiIf(r<32,'order_updated',r<46,'login',r<60,'order_created',r<69,'logout',r<89,'search',r<92,'order_deleted',r<95,'login_failed',r<96,'server_error','dish_updated'),
            toUInt32(1+(number*97)%500),toUInt32(5+(number*31)%200)
            FROM (SELECT number,(number*17)%100 AS r FROM numbers($from,$size))",[],120);
        echo 'Создано строк: '.($from+$size-1).' из '.$count."\n";
    }
    ClickHouse::execute('OPTIMIZE TABLE events_big FINAL',[],120);
    printf("ClickHouse: %d строк, %.2f с, начало отсчёта %s UTC\n",$count,microtime(true)-$start,gmdate('Y-m-d',$anchor));
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
