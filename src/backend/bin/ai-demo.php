<?php
require __DIR__.'/bootstrap.php';
use App\Ai\AiFeatures;
use App\Ai\AiGuard;
try {
    $feature=$argv[1]??'summary';$value=$argv[2]??'2';
    if($feature==='redact'){echo AiGuard::redact('demo@example.test Bearer demo-token sk-examplekey123 +7 (999) 123-45-67 password=demo')."\n";exit;}
    $data=match($feature){'summary','classify'=>AiFeatures::order((int)$value),'category'=>AiFeatures::category((int)$value),'describe'=>['title'=>$value],default=>throw new InvalidArgumentException('Допустимы summary, classify, describe, category, redact')};
    if($data===null)throw new RuntimeException('Объект не найден');
    [$system,$user]=AiFeatures::prompt($feature,$data);echo "SYSTEM:\n$system\nUSER:\n$user\n";
    echo json_encode(AiFeatures::run($feature,$data,1),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
} catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}
