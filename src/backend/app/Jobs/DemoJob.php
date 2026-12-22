<?php
declare(strict_types=1);
namespace App\Jobs;
final class DemoJob
{
    public function handle(array $payload, string $jobId, int $attempt): void
    {
        Jobs::pause((float)($payload['seconds'] ?? 1));
        if (($payload['fail'] ?? false) || $attempt <= ($payload['fail_until'] ?? 0)) {
            throw new \RuntimeException('Учебная ошибка');
        }
    }
}
