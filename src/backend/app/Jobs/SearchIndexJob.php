<?php
declare(strict_types=1);
namespace App\Jobs;
use App\Core\Search;
use App\Models\SearchDocumentRepository;
final class SearchIndexJob
{
    public function handle(array $payload,string $jobId,int $attempt): void
    {
        $repo=new SearchDocumentRepository();
        if(isset($payload['dish_id'])){
            $doc=$repo->find((int)$payload['dish_id']);
            if($doc)Search::indexDocument($doc);else Search::deleteDocument((int)$payload['dish_id']);
        } elseif(isset($payload['category_id'])){
            $after=0;
            while($batch=$repo->batch($after,(int)$payload['category_id'])){
                Search::bulk(Search::alias(),$batch,true);$after=end($batch)['id'];
            }
            Search::request('POST','/'.Search::alias().'/_refresh',null,[200],15);
        } else throw new \InvalidArgumentException('Не указан объект индексации');
    }
}
