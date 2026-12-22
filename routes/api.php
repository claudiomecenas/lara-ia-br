<?php

use App\Http\Controllers\Api\Integrations\AiFallbackController;
use App\Http\Controllers\Api\Integrations\ConversationController;
use App\Http\Controllers\Api\Integrations\MessageMediaController;
use App\Http\Controllers\Api\Integrations\WhatsappInboundController;
use Illuminate\Support\Facades\Route;

// Integrações servidor-a-servidor (n8n): sem usuário. As rotas que o fluxo da IA chama aceitam a chave de acesso do
// acionamento, presa à conversa, ou o segredo da API da empresa; a entrada de mensagens aceita só o segredo, e
// a mídia de uma mensagem, só a chave.
// O throttle vem do grupo `api`, apontado para o limiter `integrations` em bootstrap/app.php.
Route::prefix('integrations')->group(function (): void {
    Route::post('whatsapp/inbound', WhatsappInboundController::class)->middleware('integration.secret');

    Route::get('conversations/{conversation}/messages/{message}/media', MessageMediaController::class)
        ->whereNumber(['conversation', 'message'])
        ->middleware('integration.access:key');

    Route::middleware('integration.access')->group(function (): void {
        Route::post('ai-fallback', AiFallbackController::class);
        Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->whereNumber('conversation');
        Route::post('conversations/{conversation}/ai-messages', [ConversationController::class, 'storeAiMessage'])->whereNumber('conversation');
        Route::post('conversations/{conversation}/handoff', [ConversationController::class, 'handoff'])->whereNumber('conversation');
        Route::post('conversations/{conversation}/close', [ConversationController::class, 'close'])->whereNumber('conversation');
    });
});
