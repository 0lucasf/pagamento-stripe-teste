<?php

use App\Http\Controllers\LojaController;
use App\Http\Controllers\StripeWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LojaController::class, 'index'])->name('loja');
Route::post('/comprar', [LojaController::class, 'comprar'])
    ->middleware('throttle:10,1')
    ->name('comprar');
Route::get('/compra/sucesso', [LojaController::class, 'sucesso'])->name('compra.sucesso');
Route::get('/compra/cancelada', [LojaController::class, 'cancelada'])->name('compra.cancelada');

// O Stripe chama esta rota de servidor para servidor, sem sessão nem
// token CSRF. A exceção do CSRF está em bootstrap/app.php e a proteção
// aqui é a verificação de assinatura do webhook.
Route::post('/stripe/webhook', StripeWebhookController::class)
    ->middleware('throttle:60,1')
    ->name('stripe.webhook');
