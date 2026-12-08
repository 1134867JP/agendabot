<?php

use App\Http\Controllers\AsaasWebhookController;
use App\Http\Controllers\MetaWebhookController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Declaradas antes da rota com {tenantSlug} para "meta" não ser tratado como slug.
Route::get('/webhook/meta', [MetaWebhookController::class, 'verificar'])->middleware('throttle:60,1')->name('webhook.meta.verificar');
Route::post('/webhook/meta', [MetaWebhookController::class, 'handle'])->middleware(['body.limit:1048576', 'throttle:meta-webhook'])->name('webhook.meta');
Route::post('/webhook/{tenantSlug}', [WebhookController::class, 'handle'])->middleware(['body.limit:1048576', 'throttle:evolution-webhook'])->name('webhook');
Route::post('/asaas/webhook', [AsaasWebhookController::class, 'handle'])->middleware(['body.limit:262144', 'throttle:40,1'])->name('asaas.webhook');

// Endpoint de monitoramento externo (somente leitura, protegido por MONITOR_API_TOKEN)
Route::get('/monitor/erros', [MonitorController::class, 'erros'])
    ->middleware(['throttle:30,1', 'monitor.token'])
    ->name('monitor.erros');
