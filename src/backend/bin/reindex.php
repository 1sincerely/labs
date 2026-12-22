<?php
require __DIR__.'/bootstrap.php';
try {echo json_encode(\App\Core\Search::reindexAll(),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";}
catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
