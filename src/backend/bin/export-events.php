<?php
require __DIR__.'/bootstrap.php';
use App\Core\ClickHouse;
use App\Core\Database;
use App\Jobs\EventsExportJob;
try {
    $options=getopt('',['status','all','reset']);
    if(isset($options['reset']))ClickHouse::execute('TRUNCATE TABLE events');
    if(isset($options['all'])||isset($options['reset']))echo 'Перенесено событий: '.EventsExportJob::exportAll()."\n";
    $pg=Database::connection()->query('SELECT count(*) AS total,COALESCE(max(id),0) AS last_id FROM events')->fetch();
    $ch=ClickHouse::query('SELECT count() AS total,max(id) AS last_id FROM events')[0];
    echo 'PostgreSQL: '.$pg['total'].'; последний id: '.$pg['last_id']."\n";
    echo 'ClickHouse: '.$ch['total'].'; последний id: '.$ch['last_id']."\n";
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
