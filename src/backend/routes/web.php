<?php

use App\Controllers\HomeController;
use App\Controllers\OrderController;
use App\Controllers\DishController;
use App\Controllers\AuthController;

$router->post('/api/auth/login', [AuthController::class, 'login']);
$router->get('/api/auth/me', [AuthController::class, 'me']);
$router->post('/api/auth/logout', [AuthController::class, 'logout']);
$router->get('/api/clients', [HomeController::class, 'clients']);

$router->get('/api/stats', [HomeController::class, 'index']);

$router->get('/api/orders', [OrderController::class, 'index']);
$router->get('/api/orders/{id}', [OrderController::class, 'show']);
$router->post('/api/orders', [OrderController::class, 'store']);
$router->patch('/api/orders/{id}', [OrderController::class, 'update']);
$router->delete('/api/orders/{id}', [OrderController::class, 'destroy']);

$router->get('/api/dishes', [DishController::class, 'index']);
$router->get('/api/dishes/{id}', [DishController::class, 'show']);
$router->post('/api/dishes', [DishController::class, 'store']);
$router->patch('/api/dishes/{id}', [DishController::class, 'update']);
$router->delete('/api/dishes/{id}', [DishController::class, 'destroy']);

$router->get('/api/notifications', [\App\Controllers\AsyncController::class, 'notifications']);
$router->post('/api/reports', [\App\Controllers\AsyncController::class, 'createReport']);
$router->get('/api/reports/{id}', [\App\Controllers\AsyncController::class, 'showReport']);
$router->get('/api/reports/{id}/download', [\App\Controllers\AsyncController::class, 'downloadReport']);
$router->get('/api/queue/stats', [\App\Controllers\AsyncController::class, 'queueStats']);

$router->get('/api/events', [\App\Controllers\EventController::class, 'index']);
$router->get('/api/debug/error', [\App\Controllers\EventController::class, 'debugError']);

$router->get('/api/search', [\App\Controllers\SearchController::class, 'index']);
$router->get('/api/categories', [\App\Controllers\CategoryController::class, 'index']);
$router->patch('/api/categories/{id}', [\App\Controllers\CategoryController::class, 'update']);
