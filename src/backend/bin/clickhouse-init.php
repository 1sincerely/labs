<?php
require __DIR__.'/bootstrap.php';
try {
    \App\Core\ClickHouse::init(isset(getopt('',['recreate'])['recreate']));
    echo "База и таблица ClickHouse подготовлены.\n";
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
