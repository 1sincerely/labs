<?php
declare(strict_types=1);
namespace App\Core;
final class Events
{
    public const TYPES = [
        'login'=>'auth', 'logout'=>'auth', 'login_failed'=>'auth',
        'order_created'=>'data', 'order_updated'=>'data', 'order_deleted'=>'data',
        'dish_created'=>'data', 'dish_updated'=>'data', 'dish_deleted'=>'data',
        'server_error'=>'system', 'report_downloaded'=>'data', 'search'=>'search', 'category_updated'=>'data', 'ai_request'=>'ai',
    ];
    public static function clean(array $details, int $depth = 0): array
    {
        if ($depth >= 20) return [];
        $result = [];
        foreach ($details as $key=>$value) {
            if (preg_match('/password|passwd|passphrase|token|secret|authorization|cookie|api.?key|credential/i', (string)$key)) continue;
            if ($value instanceof \stdClass) $value = (array)$value;
            $result[$key] = is_array($value) ? self::clean($value,$depth+1) : $value;
        }
        return $result;
    }
    public static function log(string $type, string $description, array $details = [], array $context = []): bool
    {
        try {
            if (!isset(self::TYPES[$type])) throw new \InvalidArgumentException('Неизвестный тип события');
            $ip = $_SERVER['REMOTE_ADDR'] ?? null;
            $requestId = $GLOBALS['request_id'] ?? bin2hex(random_bytes(8));
            $stmt = Database::connection()->prepare('INSERT INTO events
                (type,category,user_id,entity_type,entity_id,description,details,ip,request_id)
                VALUES (:type,:category,:user_id,:entity_type,:entity_id,:description,CAST(:details AS jsonb),:ip,:request_id)');
            $stmt->execute([
                'type'=>$type, 'category'=>self::TYPES[$type],
                'user_id'=>array_key_exists('user_id',$context) ? $context['user_id'] : ($GLOBALS['current_user']['id'] ?? null),
                'entity_type'=>$context['entity_type'] ?? null, 'entity_id'=>$context['entity_id'] ?? null,
                'description'=>$description,
                'details'=>json_encode((object)self::clean($details), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'ip'=>$ip !== null && filter_var($ip,FILTER_VALIDATE_IP) ? $ip : null,
                'request_id'=>$requestId,
            ]);
            self::scheduleExport();
            return true;
        } catch (\Throwable $e) {
            error_log('Журнал событий: не удалось записать событие ['.get_class($e).']');
            return false;
        }
    }

    public static function scheduleExport(): void
    {
        if(!config('clickhouse')['enabled'])return;
        try {
            $redis=Queue::redis();
            if($redis->set('export:scheduled','1',['nx','ex'=>60])){
                try {Queue::push(\App\Jobs\Jobs::make('events_export',[]));}
                catch(\Throwable $e){$redis->del('export:scheduled');throw $e;}
            }
        } catch(\Throwable $e){error_log('Выгрузка не поставлена в очередь: '.$e->getMessage());}
    }
    public static function serverError(\Throwable $error): void
    {
        self::log('server_error', 'Ошибка обработки запроса', [
            'class'=>get_class($error), 'file'=>basename($error->getFile()), 'line'=>$error->getLine(),
            'method'=>$_SERVER['REQUEST_METHOD'] ?? 'CLI',
            'path'=>parse_url($_SERVER['REQUEST_URI'] ?? '',PHP_URL_PATH),
        ]);
    }
}
