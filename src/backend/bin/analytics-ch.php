<?php
require __DIR__.'/bootstrap.php';
use App\Core\Analytics;
use App\Core\ClickHouse;
try {
    $options=getopt('',['only:','json']);$data=[];
    foreach(Analytics::queries() as $id=>$sql){
        if(isset($options['only'])&&(string)$id!==$options['only'])continue;
        $rows=ClickHouse::query($sql);$data[]=['id'=>$id,'title'=>Analytics::TITLES[$id],'rows'=>$rows];
        if(!isset($options['json'])){echo "\n".$id.'. '.Analytics::TITLES[$id]."\n";Analytics::table($rows);}
    }
    if(isset($options['json']))echo json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
