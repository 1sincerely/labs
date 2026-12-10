<?php
require __DIR__.'/bootstrap.php';
$result=\App\Core\EventAnalytics::run();
if (in_array('--json',$argv,true)) {
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)."\n";
    exit;
}
foreach ($result as $query) {
    echo "\n".$query['name']."\n";
    if (!$query['rows']) {echo "Нет данных.\n";continue;}
    $rows=array_merge([array_keys($query['rows'][0])],array_map('array_values',$query['rows']));
    $widths=[];
    foreach ($rows as $row) foreach ($row as $i=>$value) $widths[$i]=max($widths[$i]??0,mb_strlen((string)$value));
    foreach ($rows as $row) {
        $cells=[];
        foreach ($row as $i=>$value) $cells[]=(string)$value.str_repeat(' ',$widths[$i]-mb_strlen((string)$value));
        echo implode(' | ',$cells)."\n";
    }
}
