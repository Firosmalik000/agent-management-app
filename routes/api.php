<?php

use App\Http\Controllers\PersonalAi\DeviceController;
use App\Http\Controllers\PersonalAi\TaskDeviceController;
use App\Http\Middleware\DeviceApiBoundary;
use App\Services\PersonalAi\Foundation;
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
        ->whereUuid('task')->whereIn('operation', ['event', 'completion', 'checkpoint', 'session', 'lease']);
});

// Separate finite envelope for UTF-8 AI results; control endpoints remain 2 KiB.
Route::post('/v1/device/tasks/{task}/result', TaskDeviceController::class)
    ->whereUuid('task')->defaults('operation', 'result')
    ->middleware([DeviceApiBoundary::class.':'.Foundation::RESULT_ENVELOPE_BYTES, 'throttle:30,1']);

Route::post('/v1/device/tasks/{task}/progress', TaskDeviceController::class)
    ->whereUuid('task')->defaults('operation', 'progress')
    ->middleware([DeviceApiBoundary::class.':32768', 'throttle:60,1,device-progress']);
