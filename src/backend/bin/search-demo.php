<?php
require __DIR__.'/bootstrap.php';
try {
    $result=\App\Core\Search::search($argv[1]??'борщ',['limit'=>10,'offset'=>0]);
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
