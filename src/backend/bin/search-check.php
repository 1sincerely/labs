<?php
require __DIR__.'/bootstrap.php';
use App\Core\Search;
try {
    $info=Search::ping();$health=Search::request('GET','/_cluster/health')['json'];
    echo 'OpenSearch отвечает: версия '.$info['version']['number'].', состояние '.$health['status']."\n";
    $count=Search::request('GET','/'.Search::alias().'/_count',null,[200,404]);
    echo $count['status']===404 ? "Индекс ещё не создан.\n" : 'Документов: '.$count['json']['count']."\n";
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
