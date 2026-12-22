<?php
require __DIR__.'/bootstrap.php';
use App\Core\Queue;
use App\Jobs\Jobs;
$payload = ['seconds'=>in_array('--slow',$argv,true) ? 20 : 1,
    'fail'=>in_array('--fail',$argv,true), 'fail_until'=>in_array('--flaky',$argv,true) ? 2 : 0];
$n = isset($argv[1]) && ctype_digit($argv[1]) ? max(1,min(100,(int)$argv[1])) : (count($argv)>1 ? 1 : 3);
for ($i=0; $i<$n; $i++) {
    $job = Jobs::make('demo',$payload);
    Queue::push($job);
    echo $job['id']."\n";
}
