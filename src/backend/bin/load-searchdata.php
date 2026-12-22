<?php
require __DIR__.'/bootstrap.php';
use App\Core\Database;
if(config('db')['name']!=='restaurant_app'&&!str_ends_with(config('db')['name'],'_test')){fwrite(STDERR,"Загрузка разрешена только в учебной базе.\n");exit(1);}
$n=filter_var($argv[1]??100000,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>200000]]);
if($n===false)exit(1);
$pdo=Database::connection();$pdo->beginTransaction();
try {
    $stmt=$pdo->prepare("INSERT INTO dishes (category_id,name,description,price,available)
        SELECT c.id,
            (ARRAY['Домашний борщ','Овощной салат','Ягодный лимонад','Куриный суп','Пицца с сыром','Стейк из говядины','Свежая паста'])[1+n%7]||' №'||n,
            (ARRAY['Свежая зелень, сметана и чеснок','Томаты, базилик и оливковое масло','Мята, лайм и газированная вода','Говядина, овощи и специи'])[1+n%4],
            100+n%900,(n%5<>0)
        FROM generate_series(1,CAST(:n AS integer)) n
        JOIN LATERAL (SELECT id FROM categories ORDER BY id OFFSET (n%4) LIMIT 1) c ON TRUE");
    $stmt->execute(['n'=>$n]);$pdo->commit();$pdo->exec('ANALYZE dishes');
} catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
\App\Core\Cache::clear();
echo 'Добавлено блюд: '.$n.'; всего: '.$pdo->query('SELECT COUNT(*) FROM dishes')->fetchColumn()."\n";
