<?php

use App\Http\Controllers\PersonalAi\DeviceController;
use App\Http\Controllers\PersonalAi\TaskDeviceController;
use App\Http\Middleware\DeviceApiBoundary;
use Illuminate\Support\Facades\Route;

Route::middleware([DeviceApiBoundary::class, 'throttle:30,1'])->prefix('v1')->group(function () {
    Route::post('/device/capabilities', [DeviceController::class, 'capabilities']);
    Route::post('/device/heartbeat', [DeviceController::class, 'heartbeat'])->name('api.device.heartbeat');
});

Route::post('/v1/device/exchange', [DeviceController::class, 'exchange'])
    ->middleware([DeviceApiBoundary::class, 'throttle:5,1']);

Route::middleware([DeviceApiBoundary::class, 'throttle:30,1'])->prefix('v1/device/tasks')->group(function () {
    Route::post('/claim', TaskDeviceController::class);
    Route::get('/claims/{key}', [TaskDeviceController::class, 'reconcile'])->whereUuid('key');
    Route::post('/{task}/{operation}', TaskDeviceController::class)
        ->whereUuid('task')->whereIn('operation', ['event', 'completion', 'checkpoint']);
});
