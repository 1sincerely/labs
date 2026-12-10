<?php
declare(strict_types=1);
namespace App\Models;
use App\Core\Cache;
final class CachedDishRepository extends DishRepository
{
    public function all(): array
    {
        return Cache::remember('dishes:all', 300, fn()=>parent::all());
    }
    private function invalidate(): void
    {
        Cache::delete('dishes:all');
        // В карточках заказов есть название блюда.
        Cache::bump('orders:version');
    }
    public function add(array $data): array
    {
        $result = parent::add($data);
        $this->invalidate();
        return $result;
    }
    public function update(int $id, array $data): ?array
    {
        $result = parent::update($id, $data);
        if ($result !== null) $this->invalidate();
        return $result;
    }
    public function delete(int $id): bool
    {
        $deleted = parent::delete($id);
        if ($deleted) $this->invalidate();
        return $deleted;
    }
}
