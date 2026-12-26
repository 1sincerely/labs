<?php
require __DIR__.'/bootstrap.php';
if(!str_ends_with(config('db')['name'],'_test')){fwrite(STDERR,"Большой набор разрешён только в базе с суффиксом _test.\n");exit(1);}
$n=filter_var(getopt('',['count:'])['count']??500000,FILTER_VALIDATE_INT,['options'=>['min_range'=>1000,'max_range'=>500000]]);if($n===false)exit(1);
$pdo=\App\Core\Database::connection();$start=microtime(true);
$pdo->beginTransaction();
try {
    $pdo->exec("INSERT INTO dishes(category_id,name,description,price,available)
        SELECT 1+n%4,(CASE WHEN n%10000=0 THEN 'Шафран редкий' ELSE 'Учебное блюдо' END)||' №'||n,'Овощи, зелень, соус',100+n%900,TRUE FROM generate_series(1,$n) n");
    $pdo->exec("INSERT INTO orders(client_id,waiter_id,status,comment,created_at,updated_at)
        SELECT 1+n%5,2,CASE WHEN n%1000=0 THEN 'cooking' ELSE 'paid' END,'profile16',CURRENT_TIMESTAMP-(n%90)*INTERVAL '1 day',CURRENT_TIMESTAMP FROM generate_series(1,$n) n");
    $pdo->exec("INSERT INTO order_items(order_id,dish_id,quantity,unit_price,notes) SELECT id,CASE WHEN id%5=0 THEN 1 ELSE 6 END,1,100,'' FROM orders WHERE comment='profile16' ON CONFLICT DO NOTHING");
    $pdo->commit();
} catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
foreach(['dishes','orders','order_items'] as $table)$pdo->exec('VACUUM ANALYZE '.$table);
printf("Добавлено: %d блюд и заказов; %.2f с\n",$n,microtime(true)-$start);
