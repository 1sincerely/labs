<?php
require __DIR__.'/bootstrap.php';
use App\Core\Events;
use App\Core\Database;
$GLOBALS['request_id']=bin2hex(random_bytes(8));
if (!Events::log('login','Проверка записи журнала',[
    'email'=>'check@example.test', 'Password'=>'hidden',
    'nested'=>['accessToken'=>'hidden','safe'=>true],
])) {fwrite(STDERR,"Не удалось записать событие.\n");exit(1);}
$stmt=Database::connection()->prepare('SELECT details FROM events WHERE request_id=:id');
$stmt->execute(['id'=>$GLOBALS['request_id']]);$details=json_decode($stmt->fetchColumn(),true);
if ((isset($details['Password']) || isset($details['nested']['accessToken'])) || ($details['nested']['safe']??null)!==true) {
    fwrite(STDERR,"Проверка очистки не пройдена.\n");exit(1);
}
echo "Событие записано, секреты удалены. Журнал работает.\n";
echo 'request_id: '.$GLOBALS['request_id']."\n";
