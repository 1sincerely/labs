<?php
namespace App\Models;
final class DishRepository extends PgRepository
{
    protected string $table='dishes';
    protected array $columns=['name','description','price','category_id','available'];
    public function save(array $dish): void
    {
        $this->update((int) $dish['id'], [
            'name' => $dish['name'],
            'description' => $dish['description'],
            'price' => $dish['price'],
            'category_id' => $dish['category_id'],
            'available' => $dish['available'] ? 'true' : 'false',
        ]);
    }
    public function categoryExists(int $id): bool
    {
        $s=$this->db()->prepare('SELECT 1 FROM categories WHERE id=:id');
        $s->execute(['id'=>$id]);return $s->fetchColumn()!==false;
    }
}
