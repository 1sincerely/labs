<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\DishRepository;
use App\Core\Events;
use App\Jobs\Jobs;
use App\Models\CachedDishRepository;
use App\Models\OrderRepository;
use App\Models\CachedOrderRepository;

final class DishController
{
    private DishRepository $dishes;
    private OrderRepository $orders;

    public function __construct()
    {
        $this->dishes = new CachedDishRepository();
        $this->orders = new CachedOrderRepository();
    }

    public function index(): void
    {
        $filters=['limit'=>50,'offset'=>0,'q'=>''];
        foreach(['limit'=>[1,100],'offset'=>[0,1000000],'category_id'=>[1,2147483647]] as $key=>[$min,$max]){
            if(!isset($_GET[$key]))continue;$v=$_GET[$key];
            if(!is_string($v)||!ctype_digit($v)||strlen($v)>10||(int)$v<$min||(int)$v>$max)validationError([$key=>'Недопустимое число']);$filters[$key]=(int)$v;
        }
        if(isset($_GET['q'])){if(!is_string($_GET['q'])||mb_strlen($_GET['q'])>200)validationError(['q'=>'Строка до 200 символов']);$filters['q']=trim($_GET['q']);}
        $page=$this->dishes->page($filters);header('X-Total-Count: '.$page['total']);
        json(array_map([$this,'format'],$page['items']));
    }

    public function show(string $id): void
    {
        $dish = $this->dishes->find(resourceId($id));
        if ($dish === null) {
            notFound('Блюдо не найдено');
        }

        $result = $this->format($dish);
        $result['orders_total'] = $this->orders->countByDish((int)$id);
        $result['orders'] = array_map(
            fn(array $o): array => [
                'id'         => $o['id'],
                'clientName' => $o['client_name'],
                'status'     => $o['status'],
                'total'      => (float) $o['total'],
                'createdAt'  => $o['created_at'],
            ],
            $this->orders->byDish((int) $id)
        );

        json($result);
    }

    public function store(): void
    {
        require_role('admin');
        $data = body();

        $name        = is_string($data['name'] ?? null) ? trim($data['name']) : '';
        $description = $data['description'] ?? '';
        $price       = $data['price'] ?? 0;
        $categoryId  = $data['categoryId'] ?? null;
        $available   = $data['available'] ?? true;

        $errors = [];
        if (mb_strlen($name) < 2) {
            $errors['name'] = 'Название — не короче 2 символов';
        }
        if ((!is_int($price) && !is_float($price)) || !is_finite((float) $price) || $price <= 0 || $price >= 10000000000) {
            $errors['price'] = 'Цена должна быть больше нуля';
        }

        if (!is_string($description)) {
            $errors['description'] = 'Ожидается строка';
        }
        if (!is_int($categoryId) || $categoryId < 1 || !$this->dishes->categoryExists($categoryId)) {
            $errors['categoryId'] = 'Выберите существующую категорию';
        }
        if (!is_bool($available)) {
            $errors['available'] = 'Ожидается true или false';
        }

        if ($errors) {
            validationError($errors);
        }

        $dish = $this->dishes->add([
            'name'        => $name,
            'description' => $description,
            'price'       => $price,
            'category_id' => $categoryId,
            'available'   => $available ? 'true' : 'false',
        ]);

        Events::log('dish_created','Создано блюдо №'.$dish['id'],[
            'name'=>$dish['name'], 'category_id'=>$dish['category_id'],
        ],['entity_type'=>'dish','entity_id'=>$dish['id']]);
        if(config('search')['enabled'])Jobs::dispatch(Jobs::make('search_index',['dish_id'=>(int)$dish['id']]));
        header('Location: /api/dishes/' . $dish['id']);
        json($this->format($dish), 201);
    }

    public function update(string $id): void
    {
        require_role('admin');
        $dish = $this->dishes->find(resourceId($id));
        if ($dish === null) {
            notFound('Блюдо не найдено');
        }

        $data = body();
        $before = $dish;

        if (array_key_exists('name', $data)) {
            $name = is_string($data['name']) ? trim($data['name']) : '';
            if (mb_strlen($name) < 2) {
               validationError(['name' => 'Название — не короче 2 символов']);
            }
            $dish['name'] = $name;
        }

        if (array_key_exists('description', $data)) {
            if (!is_string($data['description'])) {
                validationError(['description' => 'Ожидается строка']);
            }
            $dish['description'] = trim($data['description']);
        }

        if (array_key_exists('price', $data)) {
            $price = $data['price'];
            if ((!is_int($price) && !is_float($price)) || !is_finite((float) $price) || $price <= 0 || $price >= 10000000000) {
                validationError(['price' => 'Цена должна быть больше нуля']);
            }
            $dish['price'] = $price;
        }

        if (array_key_exists('categoryId', $data)) {
            $categoryId = $data['categoryId'];
            if (!is_int($categoryId) || $categoryId < 1 || !$this->dishes->categoryExists($categoryId)) {
                validationError(['categoryId' => 'Выберите существующую категорию']);
            }
            $dish['category_id'] = $categoryId;
        }
        if (array_key_exists('available', $data)) {
            if (!is_bool($data['available'])) {
                validationError(['available' => 'Ожидается true или false']);
            }
            $dish['available'] = $data['available'];
        }

        $this->dishes->save($dish);
        if(config('search')['enabled'])Jobs::dispatch(Jobs::make('search_index',['dish_id'=>(int)$id]));
        $changed=[];
        foreach (['name','description','price','category_id','available'] as $field) {
            if ($before[$field] != $dish[$field]) $changed[]=$field;
        }
        if ($changed) Events::log('dish_updated','Изменено блюдо №'.$id,[
            'name'=>$dish['name'], 'changed'=>$changed,
        ],['entity_type'=>'dish','entity_id'=>(int)$id]);
        json($this->format($dish));
    }

    public function destroy(string $id): void
    {
        require_role('admin');
        $dish = $this->dishes->find(resourceId($id));
        if ($dish === null) {
            notFound('Блюдо не найдено');
        }
        if ($this->orders->existsByDish((int) $id)) {
            json(['error' => 'Нельзя удалить блюдо: есть связанные заказы'], 409);
        }
        $this->dishes->delete((int) $id);
        if(config('search')['enabled'])Jobs::dispatch(Jobs::make('search_index',['dish_id'=>(int)$id]));
        Events::log('dish_deleted','Удалено блюдо №'.$id,['name'=>$dish['name']],['entity_type'=>'dish','entity_id'=>(int)$id]);
        http_response_code(204);
        exit;
    }

    private function format(array $dish): array
    {
        return [
            'id'          => $dish['id'],
            'name'        => $dish['name'],
            'description' => $dish['description'],
            'price'       => (float) $dish['price'],
            'categoryId'  => (int) $dish['category_id'],
            'available'   => (bool) $dish['available'],
        ];
    }
}
