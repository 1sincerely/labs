<?php
require __DIR__.'/bootstrap.php';
use App\Core\Database;
if(config('db')['name']!=='restaurant_app'&&!str_ends_with(config('db')['name'],'_test'))exit(1);
$options=getopt('',['count:']);$count=filter_var($options['count']??2000,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>200000]]);if($count===false)exit(1);
$pdo=Database::connection();$users=$pdo->query('SELECT id FROM users WHERE active=TRUE ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$queries=['борщ','борща','борш','лимонад','мята лайм','стейк','суши','рамен'];$today=new DateTimeImmutable('today',new DateTimeZone('UTC'));
$stmt=$pdo->prepare("INSERT INTO events(occurred_at,type,category,user_id,description,details,request_id) VALUES (:at,'search','search',:user,'Учебный поиск по меню',CAST(:details AS jsonb),:request)");
$pdo->beginTransaction();mt_srand(1400);
try {
    for($i=0;$i<$count;$i++){
        $q=$queries[mt_rand(0,count($queries)-1)];$day=mt_rand(1,30);$at=$today->modify('-'.$day.' days')->setTime(mt_rand(8,20),mt_rand(0,59),mt_rand(0,59));
        $stmt->execute(['at'=>$at->format(DATE_ATOM),'user'=>$users[$i%count($users)],'details'=>json_encode(['query'=>$q,'found'=>in_array($q,['суши','рамен'],true)?0:mt_rand(1,5),'took_ms'=>mt_rand(20,250)/10,'engine'=>'opensearch','synthetic'=>true],JSON_UNESCAPED_UNICODE),'request'=>bin2hex(random_bytes(8))]);
    }
    $pdo->commit();
} catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
\App\Core\Events::scheduleExport();echo 'Добавлено поисковых событий: '.$count."\n";
