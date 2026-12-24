<?php
require __DIR__.'/bootstrap.php';
use App\Core\Database;
if (config('db')['name']!=='restaurant_app' && !str_ends_with(config('db')['name'],'_test')) {
    fwrite(STDERR,"Генерация разрешена только в учебной базе.\n");exit(1);
}
$options=getopt('', ['count:','clear']);
$count=filter_var($options['count']??20000,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>200000]]);
if ($count===false) {fwrite(STDERR,"count: от 0 до 200000.\n");exit(1);}
$pdo=Database::connection();
$users=$pdo->query('SELECT id,email,role FROM users WHERE active=TRUE ORDER BY id')->fetchAll();
if (!$users) {fwrite(STDERR,"Нет пользователей для учебных данных.\n");exit(1);}
$types=array_merge(array_fill(0,35,'order_updated'),array_fill(0,20,'order_created'),array_fill(0,15,'login'),
    array_fill(0,8,'logout'),array_fill(0,6,'login_failed'),array_fill(0,5,'dish_updated'),
    array_fill(0,4,'dish_created'),array_fill(0,3,'order_deleted'),array_fill(0,2,'dish_deleted'),array_fill(0,2,'server_error'));
$today=new DateTimeImmutable('today',new DateTimeZone('UTC'));
$days=[];
for ($i=1;$i<=30;$i++) {
    $date=$today->modify('-'.$i.' days');
    $weight=(int)$date->format('N')<=5 ? 3 : 1;
    if ($i===7) $weight=6;
    for ($j=0;$j<$weight;$j++) $days[]=$i;
}
$hours=[8,9,10,10,11,12,13,14,14,14,15,16,17,18,19];
$stmt=$pdo->prepare('INSERT INTO events (occurred_at,type,category,user_id,entity_type,entity_id,description,details,ip,request_id)
    VALUES (:at,:type,:category,:user,:entity_type,:entity_id,:description,CAST(:details AS jsonb),:ip,:request)');
mt_srand(1200);
$pdo->beginTransaction();
try {
    if (isset($options['clear'])) $pdo->exec("DELETE FROM events WHERE details->>'synthetic'='true'");
    for ($i=0;$i<$count;$i++) {
        $day=$days[mt_rand(0,count($days)-1)];
        $hour=mt_rand(0,99)<95 ? $hours[mt_rand(0,count($hours)-1)] : mt_rand(0,23);
        $type=$types[mt_rand(0,count($types)-1)];
        if ($day===7 && mt_rand(0,99)<65) $type='server_error';
        elseif ($day===7 && mt_rand(0,99)<50) {$type='login_failed';$hour=14;}
        $pick=mt_rand(0,99);
        $user=$users[$pick<55 ? min(1,count($users)-1) : ($pick<80 ? count($users)-1 : mt_rand(0,count($users)-1))];
        $actor=(int)$user['id'];$details=['synthetic'=>true];$entity=null;$entityId=null;
        if ($type==='login') $details+=['email'=>$user['email'],'role'=>$user['role']];
        elseif ($type==='login_failed') {
            $unknown=mt_rand(0,2)===0;
            if ($unknown) $actor=null;
            $details+=['email'=>$unknown?'unknown@example.test':$user['email'],'reason'=>$unknown?'unknown_email':'wrong_password'];
        } elseif ($type==='server_error') {
            if (mt_rand(0,3)===0) $actor=null;
            $details+=['class'=>'RuntimeException','file'=>'demo.php','line'=>42,'method'=>'GET','path'=>'/api/orders'];
        } elseif (str_starts_with($type,'order_')) {
            $entity='order';$entityId=mt_rand(1,500);
            $details+=['client_id'=>mt_rand(1,5)];
            if ($type==='order_updated') $details+=['changed'=>['status'],'status'=>['new','ready']];
        } elseif (str_starts_with($type,'dish_')) {
            $entity='dish';$entityId=mt_rand(1,6);
            $details+=['name'=>'Учебное блюдо','category_id'=>1];
            if ($type==='dish_updated') $details['changed']=['price'];
        }
        $at=$today->modify('-'.$day.' days')->setTime($hour,mt_rand(0,59),mt_rand(0,59));
        $stmt->execute(['at'=>$at->format(DATE_ATOM),'type'=>$type,'category'=>\App\Core\Events::TYPES[$type],
            'user'=>$actor,'entity_type'=>$entity,'entity_id'=>$entityId,'description'=>'Учебное событие: '.$type,
            'details'=>json_encode($details,JSON_UNESCAPED_UNICODE),
            'ip'=>$day===7 && $type==='login_failed'?'10.0.0.99':'10.0.1.'.mt_rand(1,30),
            'request'=>substr(hash('sha256','seed-'.$at->format('Y-m-d').'-'.$i),0,16)]);
    }
    $pdo->commit();
    $pdo->exec('ANALYZE events');
} catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
echo "Добавлено учебных событий: $count\n";
echo 'Всего событий: '.$pdo->query('SELECT COUNT(*) FROM events')->fetchColumn()."\n";
\App\Core\Events::scheduleExport();
