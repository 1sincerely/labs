<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Database;
use App\Core\Events;
use App\Core\Queue;
use App\Jobs\Jobs;
final class AsyncController
{
    public function notifications(): void
    {
        $stmt = Database::connection()->prepare('SELECT id,order_id,message,created_at FROM notifications WHERE user_id=:id ORDER BY id DESC LIMIT 100');
        $stmt->execute(['id'=>require_auth()['id']]);
        json($stmt->fetchAll());
    }
    public function createReport(): void
    {
        $user = require_auth();
        body();
        $job = Jobs::make('report', []);
        $stmt = Database::connection()->prepare('INSERT INTO report_requests (user_id,job_id) VALUES (:user,:job) RETURNING id');
        $stmt->execute(['user'=>$user['id'], 'job'=>$job['id']]);
        $id = (int)$stmt->fetchColumn();
        $job['payload'] = ['report_id'=>$id];
        if (Jobs::dispatch($job) === null) {
            Database::connection()->prepare("UPDATE report_requests SET status='failed',error='Очередь недоступна' WHERE id=:id")->execute(['id'=>$id]);
            json(['error'=>'Очередь недоступна', 'id'=>$id], 503);
        }
        header('Location: /api/reports/'.$id);
        header('X-Job-Id: '.$job['id']);
        $this->sendReport($this->report((string)$id), 202);
    }
    private function report(string $id): array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM report_requests WHERE id=:id');
        $stmt->execute(['id'=>resourceId($id)]);
        $report = $stmt->fetch();
        if (!$report) notFound('Отчёт не найден');
        $user = require_auth();
        if ((int)$report['user_id'] !== (int)$user['id'] && $user['role'] !== 'admin') json(['error'=>'Нет доступа к отчёту'],403);
        return $report;
    }
    private function sendReport(array $report, int $status = 200): never
    {
        unset($report['job_id']);
        $report['id'] = (int)$report['id'];
        $report['rows_count'] = (int)$report['rows_count'];
        $report['download_url'] = $report['status'] === 'done' ? '/api/reports/'.$report['id'].'/download' : null;
        json($report, $status);
    }
    public function showReport(string $id): void
    {
        $this->sendReport($this->report($id));
    }
    public function downloadReport(string $id): void
    {
        $report = $this->report($id);
        if ($report['status'] !== 'done') json(['error'=>'Отчёт ещё не готов'],409);
        $file = BASE_PATH.'/storage/reports/'.$report['job_id'].'.csv';
        if (!is_file($file)) notFound('Файл отчёта не найден');
        Events::log('report_downloaded','Скачан отчёт №'.$id,['rows_count'=>(int)$report['rows_count']],
            ['entity_type'=>'report','entity_id'=>(int)$id]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="orders-'.$report['id'].'.csv"');
        readfile($file);
        exit;
    }
    public function queueStats(): void
    {
        require_role('admin');
        try { $stats = Queue::stats(); }
        catch (\Throwable) { json(['error'=>'Очередь недоступна'],503); }
        json($stats);
    }
}
