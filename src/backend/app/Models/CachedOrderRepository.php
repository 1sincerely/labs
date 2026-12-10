<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Cache;
final class CachedOrderRepository extends OrderRepository
{
    private function key(string $part): string
    {
        return 'orders:v'.Cache::version('orders:version').':'.$part;
    }
    public function search(array $filters): array
    {
        $filters = [
            'status'=>$filters['status'] ?? '', 'q'=>$filters['q'] ?? '',
            'sort'=>$filters['sort'] ?? '-id', 'limit'=>$filters['limit'] ?? 100,
            'offset'=>$filters['offset'] ?? 0,
        ];
        return Cache::remember($this->key('list:'.md5(json_encode($filters))), 60,
            fn()=>parent::search($filters));
    }
    public function find(int $id): ?array
    {
        if ($this->db()->inTransaction() || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return parent::find($id);
        return Cache::remember($this->key('item:'.$id), 60, fn()=>parent::find($id));
    }
    public function statistics(): array
    {
        return Cache::remember($this->key('statistics'), 120, fn()=>parent::statistics());
    }
    public function createWithItems(array $data, array $items): array
    {
        $result = parent::createWithItems($data, $items);
        Cache::bump('orders:version');
        return $result;
    }
    public function changeStatus(int $id, string $status): void
    {
        parent::changeStatus($id, $status);
        Cache::bump('orders:version');
    }
    public function delete(int $id): bool
    {
        $deleted = parent::delete($id);
        if ($deleted) Cache::bump('orders:version');
        return $deleted;
    }
}
