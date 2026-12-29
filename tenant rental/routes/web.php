<?php

declare(strict_types=1);

/** @var \App\Core\Router $router */

use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

$router->get('/', static fn (Request $request): Response => Response::redirect(url(Auth::check() ? '/dashboard' : '/login')));

$router->get('/login', [AuthController::class, 'showLogin']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth']);

$router->get('/dashboard', [DashboardController::class, 'index'], ['auth', 'can:dashboard.view']);
