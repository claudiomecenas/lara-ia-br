<?php

use App\Http\Controllers\Api\Integrations\AiFallbackController;
use App\Http\Controllers\Api\Integrations\ConversationController;
use App\Http\Controllers\Api\Integrations\WhatsappInboundController;
use Illuminate\Support\Facades\Route;

// Integrações servidor-a-servidor (n8n): autenticadas pelo segredo compartilhado, não por usuário.
// O throttle vem do grupo `api`, apontado para o limiter `integrations` em bootstrap/app.php.
Route::prefix('integrations')->middleware('integration.secret')->group(function (): void {
    Route::post('whatsapp/inbound', WhatsappInboundController::class);
    Route::post('ai-fallback', AiFallbackController::class);
    Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->whereNumber('conversation');
    Route::post('conversations/{conversation}/ai-messages', [ConversationController::class, 'storeAiMessage'])->whereNumber('conversation');
    Route::post('conversations/{conversation}/handoff', [ConversationController::class, 'handoff'])->whereNumber('conversation');
    Route::post('conversations/{conversation}/close', [ConversationController::class, 'close'])->whereNumber('conversation');
});
