<?php
require __DIR__.'/bootstrap.php';
use App\Core\ClickHouse;
use App\Core\Database;
use App\Core\BigEvents;
try {
    $options=getopt('',['n:','json']);$n=max(1,min(10,(int)($options['n']??3)));$pdo=Database::connection();$asof=time();
    $a=(int)$pdo->query('SELECT COUNT(*) FROM events_big')->fetchColumn();$b=(int)ClickHouse::query('SELECT count() AS n FROM events_big')[0]['n'];
    if($a!==$b||!$a)throw new RuntimeException('Число строк в больших таблицах не совпадает');
    $measure=function(callable $run)use($n){$run();$times=[];for($i=0;$i<$n;$i++){$start=hrtime(true);$run();$times[]=(hrtime(true)-$start)/1e6;}return array_sum($times)/$n;};
    $result=['rows_per_database'=>$a,'repeats'=>$n,'asof_utc'=>gmdate(DATE_ATOM,$asof),'rows'=>[]];
    foreach(BigEvents::cases() as $title=>[$pgSql,$chSql]){
        $pgRun=function()use($pdo,$pgSql,$asof){$s=$pdo->prepare($pgSql);$s->execute(str_contains($pgSql,':asof')?['asof'=>$asof]:[]);return $s->fetchAll();};
        $chRun=fn()=>ClickHouse::query($chSql,str_contains($chSql,'{asof:')?['asof'=>$asof]:[]);
        $pgData=$pgRun();$chData=$chRun();
        if(json_encode($pgData,JSON_NUMERIC_CHECK)!==json_encode($chData,JSON_NUMERIC_CHECK))throw new RuntimeException('Результаты не совпадают: '.$title);
        $pg=$measure($pgRun);$ch=$measure($chRun);$row=['query'=>$title,'postgres_ms'=>$pg,'clickhouse_ms'=>$ch,'speedup'=>$pg/max(.001,$ch)];$result['rows'][]=$row;
        if(!isset($options['json']))printf("%s | %.2f | %.2f | %.2f\n",$title,$pg,$ch,$row['speedup']);
    }
    $result['postgres_bytes']=(int)$pdo->query("SELECT pg_total_relation_size('events_big')")->fetchColumn();
    $result['clickhouse_bytes']=(int)ClickHouse::query("SELECT sum(bytes_on_disk) AS n FROM system.parts WHERE database=currentDatabase() AND table='events_big' AND active")[0]['n'];
    if(isset($options['json']))echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
    else{echo 'Строк в каждой базе: '.$a.'; повторов: '.$n."\n";printf("На диске: PostgreSQL %.2f МиБ; ClickHouse %.2f МиБ\n",$result['postgres_bytes']/1048576,$result['clickhouse_bytes']/1048576);}
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
