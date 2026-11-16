<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StatementController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('guest:owner')->group(function (): void {
    Route::get('/login', [AuthController::class, 'loginPage'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::get('/forgot-password', [AuthController::class, 'forgot'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'recover'])->middleware('throttle:recovery')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'resetPage'])->name('password.reset');
    Route::post('/reset-password/{token}', [AuthController::class, 'reset'])->middleware('throttle:recovery')->name('password.update');
    Route::get('/activate/{token}', [AuthController::class, 'resetPage'])->middleware('signed')->name('activation');
    Route::post('/activate/{token}', [AuthController::class, 'reset'])->middleware(['signed', 'throttle:recovery'])->name('activation.store');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:owner')->name('logout');
Route::middleware('auth:owner')->group(function (): void {
    Route::get('/change-password', [AuthController::class, 'changePasswordPage'])->name('password.change');
    Route::put('/change-password', [ProfileController::class, 'password'])->name('password.change.update');
});
Route::middleware(['auth:owner', 'password.changed'])->group(function (): void {
    Route::get('/privacy', [AuthController::class, 'privacy'])->name('privacy');
    Route::post('/privacy', [AuthController::class, 'acceptPrivacy'])->name('privacy.accept');
    Route::middleware('privacy')->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/help', fn () => Inertia::render('portal', ['screen' => 'help', 'data' => []]))->name('help');
        Route::get('/search', [DashboardController::class, 'search'])->name('search');
        Route::get('/units', [UnitController::class, 'index'])->name('units.index');
        Route::get('/units/{unit}', [UnitController::class, 'show'])->name('units.show');
        Route::get('/billings', [BillingController::class, 'index'])->name('billings.index');
        Route::get('/billings/{billing}', [BillingController::class, 'show'])->name('billings.show');
        Route::get('/statements', [StatementController::class, 'index'])->name('statements.index');
        Route::get('/statements/{unit}/pdf', [StatementController::class, 'download'])->middleware('signed')->name('statements.pdf');
        Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::get('/profile', [ProfileController::class, 'index'])->name('profile');
        Route::patch('/profile', [ProfileController::class, 'update']);
        Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
        Route::post('/profile/documents', [ProfileController::class, 'documents'])->name('profile.documents');
        Route::get('/tickets', [TicketController::class, 'index'])->name('tickets.index');
        Route::get('/tickets/create', [TicketController::class, 'create'])->name('tickets.create');
        Route::post('/tickets', [TicketController::class, 'store'])->middleware('throttle:tickets')->name('tickets.store');
        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('tickets.show');
        Route::get('/tickets/{ticket}/replies', [TicketController::class, 'replies'])->name('tickets.replies');
        Route::post('/tickets/{ticket}/replies', [TicketController::class, 'reply'])->middleware('throttle:tickets')->name('tickets.reply');
        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::patch('/notifications/{notification}', [NotificationController::class, 'read'])->name('notifications.read');
        Route::get('/uploads/{upload}', [UploadController::class, 'show'])->name('uploads.show');
    });
});
