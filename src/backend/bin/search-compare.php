<?php
require __DIR__.'/bootstrap.php';
use App\Core\Search;
use App\Models\SearchDocumentRepository;
$options=getopt('', ['n:','json']);$n=max(1,min(30,(int)($options['n']??10)));
$queries=['борщ','борща','борш','говядина','напитки','мята лайм','лайм мята','абракадабра'];
$result=['documents'=>(int)\App\Core\Database::connection()->query('SELECT COUNT(*) FROM dishes')->fetchColumn(),'requests_per_query'=>$n,'rows'=>[]];
foreach($queries as $q){
    $row=['query'=>$q];
    foreach(['postgres','opensearch'] as $engine){
        $times=[];$found=0;
        for($i=0;$i<$n;$i++){
            $start=hrtime(true);
            $response=$engine==='postgres'?(new SearchDocumentRepository())->fallback($q,['limit'=>10,'offset'=>0]):Search::search($q,['limit'=>10,'offset'=>0]);
            $times[]=(hrtime(true)-$start)/1e6;$found=$response['total'];
        }
        $row[$engine]=['found'=>$found,'mean_ms'=>array_sum($times)/$n];
    }
    $result['rows'][]=$row;
}
if(isset($options['json']))echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
else {
    echo "Запрос | ILIKE: найдено / мс | OpenSearch: найдено / мс\n";
    foreach($result['rows'] as $row)printf("%s | %d / %.2f | %d / %.2f\n",$row['query'],$row['postgres']['found'],$row['postgres']['mean_ms'],$row['opensearch']['found'],$row['opensearch']['mean_ms']);
}
