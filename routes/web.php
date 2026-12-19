<?php

use App\Http\Controllers\MarketingEmailExportController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\MediaPreviewController;
use App\Http\Controllers\QuickMessageImageController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin')->name('home');

Route::middleware(['auth'])->get('/media/{message}', MediaController::class)->whereNumber('message')->name('media.show');
Route::middleware(['auth'])->get('/media/{message}/preview', MediaPreviewController::class)->whereNumber('message')->name('media.preview');
Route::middleware(['auth'])->get('/quick-messages/{quickMessage}/images/{index}', QuickMessageImageController::class)->whereNumber(['quickMessage', 'index'])->name('quick-messages.image');
Route::middleware(['auth', 'can:exportContacts,App\Models\Contact'])->get('/admin/marketing/exportar-emails', MarketingEmailExportController::class)->name('marketing.export-emails');
Route::redirect('/admin/marketing/contatos-sem-email', '/admin/marketing/publico?filters[email][value]=0');
