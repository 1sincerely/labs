<?php
require __DIR__.'/bootstrap.php';
$options=getopt('', ['type:','category:','user:','limit:']);
$filters=['limit'=>max(1,min(1000,(int)($options['limit']??20)))];
foreach (['type'=>'type','category'=>'category','user'=>'user_id'] as $option=>$field) {
    if (isset($options[$option])) $filters[$field]=$options[$option];
}
$result=(new \App\Models\EventRepository())->search($filters);
foreach ($result['items'] as $event) echo json_encode($event,JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
echo 'Всего: '.$result['total']."\n";
