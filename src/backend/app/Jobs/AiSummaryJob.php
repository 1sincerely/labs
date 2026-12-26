<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Ai\AiFeatures;
use App\Ai\AiException;
use App\Models\AiJobRepository;
final class AiSummaryJob
{
    public function handle(array $payload,string $jobId,int $attempt): void
    {
        $repo=new AiJobRepository();$id=(int)$payload['ai_job_id'];$job=$repo->find($id);if(!$job||in_array($job['status'],['done','failed'],true))return;
        $repo->update($id,'processing');
        try {
            $data=AiFeatures::category($job['category_id']);if(!$data)throw new AiException('Категория не найдена');
            $result=AiFeatures::run('category',$data,$job['user_id']);$result['truncated']=$data['truncated'];$repo->update($id,'done',$result);
        } catch(AiException $e){$repo->update($id,'failed',null,'Не удалось получить резюме AI');}
    }
}
