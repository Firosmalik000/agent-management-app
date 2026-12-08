<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PersonalAi\ComboController;
use App\Http\Controllers\PersonalAi\ConversationController;
use App\Http\Controllers\PersonalAi\DeviceController;
use App\Http\Controllers\PersonalAi\FileController;
use App\Http\Controllers\PersonalAi\IntelligenceController;
use App\Http\Controllers\PersonalAi\OwnerTaskController;
use App\Http\Controllers\PersonalAi\ProjectController;
use App\Http\Controllers\PersonalAi\ResourceController;
use App\Http\Controllers\PersonalAi\UsageController;
use App\Http\Controllers\PersonalAi\WorkflowController;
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

// Session/CSRF owner boundary; JSON foundation for the upcoming chat workspace.
Route::middleware(['auth', DeviceApiBoundary::class.':16384', 'throttle:60,1,conversation-read'])
    ->withoutMiddleware([HandleInertiaRequests::class, AddLinkHeadersForPreloadedAssets::class])
    ->prefix('api/v1/conversations')->name('conversations.')->group(function () {
        Route::get('/', [ConversationController::class, 'index']);
        Route::post('/', [ConversationController::class, 'store'])->middleware('throttle:5,1,conversation-create');
        Route::get('/{conversation}', [ConversationController::class, 'show'])->whereUuid('conversation');
        Route::patch('/{conversation}', [ConversationController::class, 'update'])->whereUuid('conversation');
        Route::post('/{conversation}/messages', [ConversationController::class, 'send'])
            ->whereUuid('conversation')->name('messages.store')->middleware('throttle:5,1,conversation-send');
    });

Route::middleware(['auth', DeviceApiBoundary::class.':16384'])->name('chat.')->group(function () {
    Route::get('/chat', [ConversationController::class, 'workspace'])->name('index');
    Route::get('/chat/{conversation}', [ConversationController::class, 'workspace'])->whereUuid('conversation')->name('show');
    Route::post('/chat', [ConversationController::class, 'store'])->middleware('throttle:5,1,conversation-create');
    Route::patch('/chat/{conversation}', [ConversationController::class, 'update'])->whereUuid('conversation');
    Route::post('/chat/{conversation}/messages', [ConversationController::class, 'send'])->whereUuid('conversation')
        ->name('messages.store')->middleware('throttle:5,1,conversation-send');
});

Route::post('/tasks/{task}/cancel', [OwnerTaskController::class, 'cancel'])->whereUuid('task')
    ->middleware(['auth', DeviceApiBoundary::class, 'throttle:10,1,cancel-task']);
Route::post('/tasks/{task}/failover', [OwnerTaskController::class, 'failover'])->whereUuid('task')
    ->middleware(['auth', DeviceApiBoundary::class, 'throttle:10,1,failover-task']);

Route::middleware(['auth', DeviceApiBoundary::class.':16384'])->group(function () {
    Route::get('/projects', [ProjectController::class, 'index']);
    Route::post('/projects', [ProjectController::class, 'store']);
    Route::patch('/projects/{project}', [ProjectController::class, 'update'])->whereUuid('project');
});

Route::middleware(['auth', DeviceApiBoundary::class.':2200000'])->group(function () {
    Route::post('/chat/{conversation}/files', [FileController::class, 'store'])->whereUuid('conversation')->middleware('throttle:10,1,file-upload');
    Route::get('/files/{file}/download', [FileController::class, 'download'])->whereUuid('file');
    Route::get('/files/{file}/preview', [FileController::class, 'preview'])->whereUuid('file');
});

Route::get('/devices', [DeviceController::class, 'index'])->middleware(['auth', DeviceApiBoundary::class]);
Route::get('/devices/connect', [DeviceController::class, 'index'])->middleware(['auth', 'password.confirm', DeviceApiBoundary::class])->name('devices.connect');
Route::get('/devices/installer/linux', [DeviceController::class, 'linuxInstaller'])->middleware(['auth', DeviceApiBoundary::class]);

Route::post('/chat/start', [ConversationController::class, 'start'])->name('chat.start')
    ->middleware(['auth', DeviceApiBoundary::class.':16384', 'throttle:5,1,conversation-send']);

Route::middleware(['auth', DeviceApiBoundary::class.':16384'])->prefix('resources')->group(function () {
    Route::post('/existing-adapter', [ResourceController::class, 'existing'])->middleware('throttle:5,1,resource-write');
    Route::post('/discover', [ResourceController::class, 'discover'])->middleware('throttle:20,1,resource-write');
    Route::post('/models/{model}/default', [ResourceController::class, 'defaultModel'])->whereUuid('model')->middleware('throttle:20,1,resource-write');
    Route::post('/models/{model}/favorite', [ResourceController::class, 'favoriteModel'])->whereUuid('model')->middleware('throttle:20,1,resource-write');
    Route::post('/accounts/{account}/default', [ResourceController::class, 'defaultAccount'])->whereUuid('account')->middleware('throttle:20,1,resource-write');
    Route::get('/{kind}', [ResourceController::class, 'index'])->whereIn('kind', ['providers', 'accounts', 'models']);
    Route::post('/{kind}', [ResourceController::class, 'store'])->whereIn('kind', ['providers', 'accounts', 'models'])->middleware('throttle:20,1,resource-write');
    Route::patch('/{kind}/{resource}', [ResourceController::class, 'update'])->whereIn('kind', ['providers', 'accounts', 'models'])->whereUuid('resource')->middleware('throttle:20,1,resource-write');
    Route::delete('/{kind}/{resource}', [ResourceController::class, 'destroy'])->whereIn('kind', ['providers', 'accounts', 'models'])->whereUuid('resource')->middleware('throttle:20,1,resource-write');
});

Route::middleware(['auth', DeviceApiBoundary::class.':16384'])->group(function () {
    Route::get('/combos', [ComboController::class, 'index']);
    Route::post('/combos', [ComboController::class, 'store'])->middleware('throttle:20,1,combo-write');
    Route::patch('/combos/{combo}', [ComboController::class, 'update'])->whereUuid('combo')->middleware('throttle:20,1,combo-write');
    Route::post('/combos/{combo}/duplicate', [ComboController::class, 'duplicate'])->whereUuid('combo')->middleware('throttle:20,1,combo-write');
    Route::delete('/combos/{combo}', [ComboController::class, 'destroy'])->whereUuid('combo')->middleware('throttle:20,1,combo-write');
    Route::get('/usage', [UsageController::class, 'index']);

    Route::get('/workflows', [WorkflowController::class, 'index']);
    Route::post('/workflows', [WorkflowController::class, 'store'])->middleware('throttle:15,1,workflow-write');
    Route::post('/workflows/vertical-slice', [WorkflowController::class, 'verticalSlice'])->middleware('throttle:15,1,workflow-write');
    Route::post('/workflows/{workflow}/run', [WorkflowController::class, 'run'])->whereUuid('workflow')->middleware('throttle:20,1,workflow-write');
    Route::post('/workflows/{workflow}/cancel', [WorkflowController::class, 'cancel'])->whereUuid('workflow')->middleware('throttle:20,1,workflow-write');
    Route::post('/workflows/{workflow}/steps/{step}/transition', [WorkflowController::class, 'transitionStep'])->whereUuid('workflow')->whereUuid('step')->middleware('throttle:30,1,workflow-write');
    Route::post('/workflows/{workflow}/artifacts', [WorkflowController::class, 'storeArtifact'])->whereUuid('workflow')->middleware('throttle:20,1,workflow-write');

    Route::get('/intelligence', [IntelligenceController::class, 'index']);
    Route::post('/memories', [IntelligenceController::class, 'storeMemory'])->middleware('throttle:20,1,intelligence-write');
    Route::post('/memories/{id}/pin', [IntelligenceController::class, 'toggleMemoryPin'])->whereUuid('id')->middleware('throttle:30,1,intelligence-write');
    Route::delete('/memories/{id}', [IntelligenceController::class, 'destroyMemory'])->whereUuid('id')->middleware('throttle:20,1,intelligence-write');
    Route::post('/skills/sync', [IntelligenceController::class, 'syncSkills'])->middleware('throttle:10,1,intelligence-write');
    Route::post('/skills/{skill}/toggle', [IntelligenceController::class, 'toggleSkill'])->whereUuid('skill')->middleware('throttle:20,1,intelligence-write');
    Route::post('/skills/evaluate', [IntelligenceController::class, 'evaluateSkill'])->middleware('throttle:20,1,intelligence-write');
    Route::post('/improvements/propose', [IntelligenceController::class, 'proposeImprovements'])->middleware('throttle:10,1,intelligence-write');
    Route::post('/improvements/{proposal}/decide', [IntelligenceController::class, 'decideImprovement'])->whereUuid('proposal')->middleware('throttle:20,1,intelligence-write');
    Route::post('/artifacts', [IntelligenceController::class, 'storeArtifact'])->middleware('throttle:20,1,intelligence-write');
});
