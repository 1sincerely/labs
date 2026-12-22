<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Core\Database;
final class ReportJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT * FROM report_requests WHERE id=:id AND job_id=:job');
        $stmt->execute(['id'=>$payload['report_id'], 'job'=>$jobId]);
        $report = $stmt->fetch();
        if (!$report) throw new \RuntimeException('Заявка на отчёт не найдена');
        if ($report['status'] === 'done') return;
        $path = BASE_PATH.'/storage/reports';
        $target = $path.'/'.$jobId.'.csv';
        $temp = $target.'.tmp';
        $file = null;
        try {
            $pdo->prepare("UPDATE report_requests SET status='processing',error=NULL WHERE id=:id")->execute(['id'=>$report['id']]);
            Jobs::pause(config('queue')['report_delay']);
            if (!is_dir($path) && !mkdir($path, 0770, true) && !is_dir($path)) throw new \RuntimeException('Не удалось создать каталог отчётов');
            $file = fopen($temp, 'wb');
            if ($file === false) throw new \RuntimeException('Не удалось открыть CSV');
            if (fwrite($file, "\xEF\xBB\xBF") === false) throw new \RuntimeException('Ошибка записи CSV');
            if (fputcsv($file, ['Номер','Клиент','Статус','Сумма','Создан'], ';', '"', '') === false) throw new \RuntimeException('Ошибка записи CSV');
            $count = 0;
            $pdo->beginTransaction();
            $pdo->exec("DECLARE report_rows NO SCROLL CURSOR FOR SELECT o.id,COALESCE(c.name,'Гость'),o.status,
                COALESCE(SUM(i.quantity*i.unit_price),0),o.created_at FROM orders o
                LEFT JOIN clients c ON c.id=o.client_id LEFT JOIN order_items i ON i.order_id=o.id
                GROUP BY o.id,c.name ORDER BY o.id");
            do {
                $rows = $pdo->query('FETCH FORWARD 1000 FROM report_rows')->fetchAll(\PDO::FETCH_NUM);
                foreach ($rows as $row) {
                    $row[1] = preg_match('/^[=+@\-\t\r]/u', $row[1]) ? "'".$row[1] : $row[1];
                    if (fputcsv($file, $row, ';', '"', '') === false) throw new \RuntimeException('Ошибка записи CSV');
                    $count++;
                }
            } while ($rows);
            $pdo->exec('CLOSE report_rows');
            $pdo->commit();
            if (!fclose($file)) throw new \RuntimeException('Ошибка закрытия CSV');
            $file = null;
            if (!rename($temp, $target)) throw new \RuntimeException('Ошибка сохранения CSV');
            $pdo->prepare("UPDATE report_requests SET status='done',rows_count=:n,finished_at=CURRENT_TIMESTAMP,error=NULL WHERE id=:id")
                ->execute(['n'=>$count, 'id'=>$report['id']]);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if (is_resource($file)) fclose($file);
            if (is_file($temp)) unlink($temp);
            $pdo->prepare("UPDATE report_requests SET status='failed',error=:error WHERE id=:id")
                ->execute(['id'=>$report['id'], 'error'=>mb_substr($e->getMessage(),0,1000)]);
            throw $e;
        }
    }
}
