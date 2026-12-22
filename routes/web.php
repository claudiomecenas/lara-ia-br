<?php

use App\Http\Controllers\MarketingEmailExportController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MediaPreviewController;
use App\Http\Controllers\QuickMessageImageController;
use Illuminate\Support\Facades\Route;

// A rota `/` fica fora do grupo `web` (bootstrap/app.php): no domínio central ela responde sem sessão.

// Tudo aqui só existe dentro de uma empresa: o grupo `web` não decide isso, o guarda `tenant` sim. No domínio
// central estas rotas respondem 404 antes de a sessão começar.
Route::middleware('tenant')->group(function (): void {
    Route::middleware(['auth'])->get('/media/{message}', MediaController::class)->whereNumber('message')->name('media.show');
    Route::middleware(['auth'])->get('/media/{message}/preview', MediaPreviewController::class)->whereNumber('message')->name('media.preview');
    Route::middleware(['auth'])->get('/quick-messages/{quickMessage}/images/{index}', QuickMessageImageController::class)->whereNumber(['quickMessage', 'index'])->name('quick-messages.image');
    Route::middleware(['auth', 'can:exportContacts,App\Models\Contact'])->get('/admin/marketing/exportar-emails', MarketingEmailExportController::class)->name('marketing.export-emails');
    Route::redirect('/admin/marketing/contatos-sem-email', '/admin/marketing/publico?filters[email][value]=0');
});
