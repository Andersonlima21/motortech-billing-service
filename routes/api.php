<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\MercadoPagoWebhookController;
use App\Http\Controllers\OrcamentoController;
use Illuminate\Support\Facades\Route;

Route::get('/health', [HealthController::class, 'index']);

Route::prefix('billing')->group(function () {
    Route::get('/orcamento', [OrcamentoController::class, 'list']);
    Route::post('/orcamento', [OrcamentoController::class, 'criar']);
    Route::get('/orcamento/{id}', [OrcamentoController::class, 'show']);
    Route::get('/orcamento/os/{osId}', [OrcamentoController::class, 'byOs']);
});

Route::post('/webhooks/mercadopago', [MercadoPagoWebhookController::class, 'handle']);
