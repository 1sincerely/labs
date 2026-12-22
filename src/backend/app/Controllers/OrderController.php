<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\DishRepository;
use App\Models\CachedDishRepository;
use App\Models\OrderRepository;
use App\Models\CachedOrderRepository;
use App\Models\ClientRepository;
use App\Jobs\Jobs;
use App\Core\Events;

final class OrderController
{
    private OrderRepository $orders;
    private DishRepository $dishes;

    public function __construct()
    {
        $this->orders = new CachedOrderRepository();
        $this->dishes = new CachedDishRepository();
    }

    public function index(): void
    {
        $filters = [];
        foreach (['status', 'q', 'sort'] as $key) {
            if (isset($_GET[$key]) && !is_string($_GET[$key])) {
                validationError([$key => 'Ожидается строка']);
            }
            $filters[$key] = $_GET[$key] ?? '';
        }
        $allowed = ['new', 'cooking', 'ready', 'paid', 'cancelled'];
        if ($filters['status'] !== '' && !in_array($filters['status'], $allowed, true)) {
            validationError(['status' => 'Недопустимый статус']);
        }
        if ($filters['sort'] === '') $filters['sort'] = '-id';
        if (!in_array($filters['sort'], ['id', '-id', 'createdAt', '-createdAt', 'status', '-status', 'total', '-total'], true)) {
            validationError(['sort' => 'Недопустимая сортировка']);
        }
        foreach (['limit' => [100, 1, 1000], 'offset' => [0, 0, 10000000]] as $key => [$default, $min, $max]) {
            $value = $_GET[$key] ?? (string)$default;
            if (!is_string($value) || !ctype_digit($value) || strlen($value) > 8 || (int)$value < $min || (int)$value > $max) {
                validationError([$key => 'Недопустимый параметр страницы']);
            }
            $filters[$key] = (int)$value;
        }
        $orders = $this->orders->search($filters);

        json(array_map([$this, 'format'], $orders));
    }

    public function show(string $id): void
    {
        $order = $this->orders->find(resourceId($id));
        if ($order === null) {
            notFound('Заказ не найден');
        }

        json($this->format($order));
    }

    public function store(): void
    {
        $user = require_role('admin', 'waiter');
        $data = body();
        $clientId = $data['clientId'] ?? null;
        $comment = $data['comment'] ?? '';
        $errors = [];

        if ($clientId !== null && (!is_int($clientId) || $clientId < 1 || !(new ClientRepository())->find($clientId))) {
            $errors['clientId'] = 'Выберите клиента из списка';
        }
        if (!is_string($comment)) {
            $errors['comment'] = 'Комментарий должен быть строкой';
        }

        $rawItems = $data['items'] ?? null;
        $items = [];
        $seen = [];
        if (!is_array($rawItems) || !array_is_list($rawItems) || count($rawItems) === 0) {
            $errors['items'] = 'Добавьте хотя бы одно блюдо';
        } else {
            foreach ($rawItems as $item) {
                $item = is_object($item) ? (array) $item : $item;
                if (!is_array($item) || !is_int($item['dishId'] ?? null) ||
                    !is_int($item['quantity'] ?? null) || $item['quantity'] < 1 || $item['quantity'] > 2147483647) {
                    $errors['items'] = 'Укажите блюдо и положительное целое количество';
                    continue;
                }
                $dish = $this->dishes->find($item['dishId']);
                if ($dish === null || !$dish['available']) {
                    $errors['items'] = 'Выбрано отсутствующее или недоступное блюдо';
                    continue;
                }
                if (isset($seen[$dish['id']])) {
                    $errors['items'] = 'Одно блюдо не должно повторяться отдельной позицией';
                    continue;
                }
                $notes = $item['notes'] ?? '';
                if (!is_string($notes)) {
                    $errors['items'] = 'Пожелания должны быть строкой';
                    continue;
                }
                $seen[$dish['id']] = true;
                $items[] = [
                    'dish_id' => $dish['id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $dish['price'],
                    'notes' => $notes,
                ];
            }
        }
        if ($errors) {
            validationError($errors);
        }

        $order = $this->orders->createWithItems([
            'client_id' => $clientId,
            'waiter_id' => $user['id'],
            'comment' => $comment,
        ], $items);

        Events::log('order_created','Создан заказ №'.$order['id'],[
            'client_id'=>$order['client_id'], 'items_count'=>count($items),
        ],['entity_type'=>'order','entity_id'=>$order['id']]);
        header('Location: /api/orders/' . $order['id']);
        json($this->format($order), 201);
    }

    public function update(string $id): void
    {
        require_role('admin', 'waiter');
        $order = $this->orders->find(resourceId($id));
        if ($order === null) {
            notFound('Заказ не найден');
        }

        $data = body();

        $allowed = ['new', 'cooking', 'ready', 'paid', 'cancelled'];
        if (!is_string($data['status'] ?? null) || !in_array($data['status'], $allowed, true)) {
            validationError(['status' => 'Недопустимый статус']);
        }
        $oldStatus = $order['status'];
        $order['status'] = $data['status'];
        $this->orders->save($order);
        if ($oldStatus !== $order['status']) {
            Events::log('order_updated','Изменён заказ №'.$id,[
                'changed'=>['status'], 'status'=>[$oldStatus,$order['status']],
            ],['entity_type'=>'order','entity_id'=>(int)$id]);
            $job = Jobs::make('notification', [
                'order_id'=>(int)$id, 'actor_id'=>require_auth()['id'],
                'old_status'=>$oldStatus, 'new_status'=>$order['status'],
            ]);
            $jobId = Jobs::dispatch($job);
            if ($jobId !== null) header('X-Job-Id: '.$jobId);
        }
        json($this->format($this->orders->find((int) $id)));
    }

    public function destroy(string $id): void
    {
        require_role('admin');
        $order = $this->orders->find(resourceId($id));
        if ($order === null) {
            notFound('Заказ не найден');
        }

        $this->orders->delete((int) $id);
        Events::log('order_deleted','Удалён заказ №'.$id,['status'=>$order['status']],['entity_type'=>'order','entity_id'=>(int)$id]);
        http_response_code(204);
        exit;
    }

    private function format(array $order): array
    {
        $result = [
            'id'         => (int) $order['id'],
            'clientName' => $order['client_name'],
            'status'     => $order['status'],
            'total'      => (float) $order['total'],
            'createdAt'  => $order['created_at'],
            'clientId'   => $order['client_id'] === null ? null : (int) $order['client_id'],
            'waiterId'   => $order['waiter_id'] === null ? null : (int) $order['waiter_id'],
            'waiterName' => $order['waiter_name'],
            'comment'    => $order['comment'],
            'updatedAt'  => $order['updated_at'],
        ];
        if (isset($order['items'])) {
            $result['items'] = array_map(fn(array $item): array => [
                'dishId' => (int) $item['dish_id'],
                'dishName' => $item['dish_name'],
                'quantity' => (int) $item['quantity'],
                'price' => (float) $item['unit_price'],
                'notes' => $item['notes'],
            ], $order['items']);
        }
        return $result;
    }
}
