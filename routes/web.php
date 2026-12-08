<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PersonalAi\DeviceController;
use App\Http\Controllers\PersonalAi\OwnerTaskController;
use App\Http\Middleware\DeviceApiBoundary;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
});

// Owner enrollment uses the existing session + CSRF boundary, never device credentials.
Route::middleware(['auth', 'password.confirm', DeviceApiBoundary::class, 'throttle:5,1'])
    ->withoutMiddleware([HandleInertiaRequests::class, AddLinkHeadersForPreloadedAssets::class])
    ->prefix('api/v1/devices')->group(function () {
        Route::post('/', [DeviceController::class, 'store']);
        Route::post('/pairings', [DeviceController::class, 'pairing']);
        Route::delete('/{device}', [DeviceController::class, 'destroy'])->whereUuid('device');
    });

Route::post('/api/v1/tasks', OwnerTaskController::class)
    ->middleware(['auth', DeviceApiBoundary::class, 'throttle:5,1'])
    ->withoutMiddleware([HandleInertiaRequests::class, AddLinkHeadersForPreloadedAssets::class]);

Route::get('/tasks/{task}', [OwnerTaskController::class, 'show'])->middleware('auth')->whereUuid('task');

Route::get('/tasks/create', [OwnerTaskController::class, 'create'])->middleware('auth');
Route::post('/tasks', [OwnerTaskController::class, 'store'])
    ->middleware(['auth', DeviceApiBoundary::class.':16384', 'throttle:5,1']);
