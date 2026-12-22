<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Core\Database;
final class NotificationJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        Jobs::pause(config('queue')['notification_delay']);
        $stmt = Database::connection()->prepare("INSERT INTO notifications (job_id,user_id,order_id,message)
            SELECT :job_id,id,:order_id,:message FROM users
            WHERE role='admin' AND active=TRUE AND id<>:actor
            ON CONFLICT (job_id,user_id) DO NOTHING");
        $stmt->execute(['job_id'=>$jobId, 'order_id'=>$payload['order_id'], 'actor'=>$payload['actor_id'],
            'message'=>'Заказ №'.$payload['order_id'].': '.$payload['old_status'].' → '.$payload['new_status']]);
    }
}
