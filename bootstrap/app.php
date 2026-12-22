<?php

use App\Http\Middleware\EnsureActiveManagement;
use App\Http\Middleware\EnsureActiveOperator;
use App\Http\Middleware\EnsureActivePlant;
use App\Http\Middleware\EnsureManagementPermission;
use App\Http\Middleware\EnsureSpecificPlant;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [EnsureActiveManagement::class]);

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'active-plant' => EnsureActivePlant::class,
            'specific-plant' => EnsureSpecificPlant::class,
            'active-operator' => EnsureActiveOperator::class,
            'management-permission' => EnsureManagementPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
