<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CampaignTickController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MessageTemplateController;
use App\Http\Controllers\WhatsAppConnectionController;
use App\Http\Controllers\WhatsAppGroupController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
});

Route::post('logout', [LoginController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('contacts/import', [ContactController::class, 'importForm'])->name('contacts.import');
    Route::post('contacts/import', [ContactController::class, 'import'])->name('contacts.import.store');
    Route::resource('contacts', ContactController::class)->except(['show', 'create']);

    Route::get('groups', [WhatsAppGroupController::class, 'index'])->name('groups.index');
    Route::patch('groups/{group}/toggle', [WhatsAppGroupController::class, 'toggle'])->name('groups.toggle');
    Route::delete('groups/{group}', [WhatsAppGroupController::class, 'destroy'])->name('groups.destroy');

    Route::resource('templates', MessageTemplateController::class)->except(['show']);

    Route::resource('campaigns', CampaignController::class)->only(['index', 'create', 'store', 'show', 'destroy']);
    Route::post('campaigns/{campaign}/start', [CampaignController::class, 'start'])->name('campaigns.start');
    Route::post('campaigns/{campaign}/pause', [CampaignController::class, 'pause'])->name('campaigns.pause');
    Route::post('campaigns/{campaign}/stop', [CampaignController::class, 'stop'])->name('campaigns.stop');
    Route::post('campaigns/{campaign}/retry-failed', [CampaignController::class, 'retryFailed'])->name('campaigns.retry-failed');
    Route::post('campaigns/{campaign}/unschedule', [CampaignController::class, 'unschedule'])->name('campaigns.unschedule');
    Route::post('campaigns/{campaign}/tick', CampaignTickController::class)->name('campaigns.tick');
    Route::get('campaigns/{campaign}/export', [CampaignController::class, 'export'])->name('campaigns.export');

    Route::get('whatsapp', [WhatsAppConnectionController::class, 'index'])->name('whatsapp.index');
    Route::get('whatsapp/status', [WhatsAppConnectionController::class, 'status'])->name('whatsapp.status');
    Route::post('whatsapp/start', [WhatsAppConnectionController::class, 'start'])->name('whatsapp.start');
    Route::post('whatsapp/logout', [WhatsAppConnectionController::class, 'logout'])->name('whatsapp.logout');
    Route::post('whatsapp/devices', [WhatsAppConnectionController::class, 'storeDevice'])->name('whatsapp.devices.store');
    Route::post('whatsapp/devices/{device}/start', [WhatsAppConnectionController::class, 'startDevice'])->name('whatsapp.devices.start');
    Route::post('whatsapp/devices/{device}/sync', [WhatsAppConnectionController::class, 'syncDevice'])->name('whatsapp.devices.sync');
    Route::post('whatsapp/devices/{device}/logout', [WhatsAppConnectionController::class, 'logoutDevice'])->name('whatsapp.devices.logout');
    Route::patch('whatsapp/devices/{device}/toggle', [WhatsAppConnectionController::class, 'toggleDevice'])->name('whatsapp.devices.toggle');
    Route::delete('whatsapp/devices/{device}', [WhatsAppConnectionController::class, 'destroyDevice'])->name('whatsapp.devices.destroy');
});
