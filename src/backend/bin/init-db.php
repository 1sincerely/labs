<?php
require __DIR__.'/bootstrap.php';
use App\Core\Database;
try {
    $db=config('db');
    $root=new PDO('pgsql:host='.$db['host'].';port='.$db['port'].';dbname=postgres;connect_timeout=3',$db['user'],$db['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $s=$root->prepare('SELECT 1 FROM pg_database WHERE datname=:name');$s->execute(['name'=>$db['name']]);
    if(!$s->fetchColumn())$root->exec('CREATE DATABASE "'.str_replace('"','""',$db['name']).'"');
    $pdo=Database::connection();$key='restaurant:init:'.$db['name'];$s=$pdo->prepare('SELECT pg_advisory_lock(hashtextextended(:k,0))');$s->execute(['k'=>$key]);
    try {
        $exists=$pdo->query("SELECT to_regclass('restaurant_lab8.users') IS NOT NULL")->fetchColumn();
        if($exists)echo "База уже создана: данные не тронуты.\n";
        else {
        $other=$pdo->query("SELECT count(*) FROM information_schema.tables WHERE table_schema='restaurant_lab8' AND table_type='BASE TABLE'")->fetchColumn();
        if($other)throw new RuntimeException('Обнаружена частичная схема. Автоматический сброс запрещён.');
        $pdo->beginTransaction();
        try {
            foreach(['01_schema.sql','02_seed.sql','09_auth.sql','11_async.sql','12_events.sql','13_search.sql','15_ai.sql','16_indexes.sql'] as $name){
                $sql=file_get_contents(BASE_PATH.'/../database/sql/'.$name);$sql=preg_replace('/^\s*(BEGIN|COMMIT);\s*$/mi','',$sql);$pdo->exec($sql);
            }
            $s=$pdo->prepare('UPDATE users SET password_hash=:hash');$s->execute(['hash'=>password_hash('123456',PASSWORD_DEFAULT)]);$pdo->exec('ALTER TABLE users ALTER COLUMN password_hash SET NOT NULL');$pdo->commit();
        } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        echo "Создана учебная схема. Существующие базы не очищались.\n";
        }
        if(config('clickhouse')['enabled'])\App\Core\ClickHouse::init();
        if(config('search')['enabled']){
            $alias=\App\Core\Search::request('GET','/_alias/'.\App\Core\Search::alias(),null,[200,404]);
            if($alias['status']===404)\App\Core\Search::reindexAll();
        }
    } finally {$pdo->prepare('SELECT pg_advisory_unlock(hashtextextended(:k,0))')->execute(['k'=>$key]);}
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
