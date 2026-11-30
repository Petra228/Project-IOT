<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AlertRuleController;
use App\Http\Controllers\Api\DeviceHistoryController;
use App\Http\Controllers\Api\DeviceOverviewController;
use App\Http\Controllers\Api\DeviceStatusController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceCommandController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DeviceSelectionController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\HistoryExportController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

// Authentication & Password Reset
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->name('register.store');

    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'resetPassword'])->name('password.update');
});

Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');

// Public-read or Auth Operator Views
Route::middleware('public_or_auth')->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/history', HistoryController::class)->name('history.index');
    Route::get('/history/export', HistoryExportController::class)->name('history.export');
    Route::get('/alerts', [AlertController::class, 'index'])->name('alerts.index');
    Route::get('/devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::post('/devices/{device}/select', DeviceSelectionController::class)->name('devices.select');

    // Read-only JSON API
    Route::get('/api/devices/{device}/overview', DeviceOverviewController::class)->name('api.devices.overview');
    Route::get('/api/devices/{device}/history', DeviceHistoryController::class)->name('api.devices.history');
    Route::get('/api/devices', DeviceStatusController::class)->name('api.devices.index');
});

// Authenticated Mutations, Settings, Account & Notifications
Route::middleware('auth')->group(function (): void {
    Route::post('/alerts/{alert}/acknowledge', [AlertController::class, 'acknowledge'])->name('alerts.acknowledge');
    Route::post('/alert-rules', [AlertRuleController::class, 'store'])->name('alert-rules.store');
    Route::put('/alert-rules/{alertRule}', [AlertRuleController::class, 'update'])->name('alert-rules.update');
    Route::patch('/alert-rules/{alertRule}/toggle', [AlertRuleController::class, 'toggle'])->name('alert-rules.toggle');
    Route::delete('/alert-rules/{alertRule}', [AlertRuleController::class, 'destroy'])->name('alert-rules.destroy');

    Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
    Route::put('/devices/{device}', [DeviceController::class, 'update'])->name('devices.update');
    Route::post('/devices/{device}/calibrate', [DeviceController::class, 'calibrate'])->name('devices.calibrate');
    Route::post('/devices/{device}/restart', [DeviceCommandController::class, 'restart'])->name('devices.restart');
    Route::post('/devices/{device}/pause', [DeviceCommandController::class, 'pause'])->name('devices.pause');
    Route::post('/devices/{device}/resume', [DeviceCommandController::class, 'resume'])->name('devices.resume');
    Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');

    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::get('/settings/backup/download', [SettingsController::class, 'downloadBackup'])->name('settings.backup.download');

    Route::get('/account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('/account', [AccountController::class, 'update'])->name('account.update');
    Route::get('/account/password', [AccountController::class, 'editPassword'])->name('account.password');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])->name('account.password.update');

    Route::get('/api/notifications', [NotificationController::class, 'index'])->name('api.notifications.index');
    Route::post('/api/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('api.notifications.read-all');
    Route::post('/api/notifications/{id}/read', [NotificationController::class, 'markRead'])->name('api.notifications.read');
});
