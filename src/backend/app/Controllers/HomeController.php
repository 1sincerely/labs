<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\DishRepository;
use App\Models\CachedDishRepository;
use App\Models\OrderRepository;
use App\Models\CachedOrderRepository;
use App\Models\ClientRepository;

final class HomeController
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
        json($this->orders->statistics() + ['totalDishes' => $this->dishes->count()]);
    }

    public function clients(): void
    {
        json((new ClientRepository())->all());
    }
}
