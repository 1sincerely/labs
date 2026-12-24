<?php
require __DIR__.'/bootstrap.php';
use App\Core\Database;
use App\Core\ClickHouse;
use App\Core\Analytics;
try {
    $pg=Database::connection()->query("SELECT (occurred_at AT TIME ZONE 'UTC')::date AS day,count(*) AS total FROM events GROUP BY day ORDER BY day")->fetchAll();
    $ch=ClickHouse::query('SELECT toDate(occurred_at) AS day,count() AS total FROM events GROUP BY day ORDER BY day');
    $days=[];foreach($pg as $row)$days[$row['day']]['postgres']=(int)$row['total'];
    foreach($ch as $row)$days[$row['day']]['clickhouse']=(int)$row['total'];ksort($days);$rows=[];$bad=0;
    foreach($days as $day=>$counts){$a=$counts['postgres']??0;$b=$counts['clickhouse']??0;$rows[]=['day'=>$day,'postgres'=>$a,'clickhouse'=>$b,'difference'=>$a-$b];if($a!==$b)$bad++;}
    if(isset(getopt('',['json'])['json']))echo json_encode($rows,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
    else{Analytics::table($rows);echo 'Дней с расхождениями: '.$bad."\n";}
    exit($bad?2:0);
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
