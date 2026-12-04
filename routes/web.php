<?php

use App\Http\Controllers\AdjustmentController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Payments\DemoCheckoutController;
use App\Http\Controllers\Payments\WebhookController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QrController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SchoolSwitchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentImportController;
use App\Http\Controllers\TopUpController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'home' : 'login'));
Route::post('/locale', LocaleController::class)->name('locale');
Route::post('/webhooks/{gateway}', WebhookController::class)->name('webhooks');

Route::middleware('auth')->group(function () {
    Route::get('/home', HomeController::class)->name('home');
    Route::post('/school', SchoolSwitchController::class)->name('school.switch');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/dashboard', DashboardController::class)->middleware('can:reports.view')->name('dashboard');

    // Point of sale
    Route::prefix('pos')->name('pos.')->middleware('can:pos.access')->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('index');
        Route::get('/search', [PosController::class, 'search'])->name('search');
        Route::get('/stats', [PosController::class, 'stats'])->name('stats');
        Route::post('/scan', [PosController::class, 'scan'])->middleware('can:pos.register_meal')->name('scan');
        Route::post('/reverse', [PosController::class, 'reverse'])->middleware('can:movements.reverse_some')->name('reverse');
    });

    // Students (specific routes before the ones with parameters)
    Route::prefix('students')->name('students.')->group(function () {
        Route::get('/', [StudentController::class, 'index'])->middleware('can:students.view')->name('index');
        Route::get('/create', [StudentController::class, 'create'])->middleware('can:students.manage')->name('create');
        Route::post('/', [StudentController::class, 'store'])->middleware('can:students.manage')->name('store');
        Route::get('/import', [StudentImportController::class, 'create'])->middleware('can:students.manage')->name('import');
        Route::post('/import/preview', [StudentImportController::class, 'preview'])->middleware('can:students.manage')->name('import.preview');
        Route::post('/import', [StudentImportController::class, 'store'])->middleware('can:students.manage')->name('import.store');
        Route::get('/{student}', [StudentController::class, 'show'])->middleware('can:students.view')->name('show');
        Route::get('/{student}/edit', [StudentController::class, 'edit'])->middleware('can:students.manage')->name('edit');
        Route::put('/{student}', [StudentController::class, 'update'])->middleware('can:students.manage')->name('update');
        Route::post('/{student}/adjustments', [AdjustmentController::class, 'store'])->middleware('can:movements.adjust')->name('adjustments.store');
        Route::post('/{student}/qr', [QrController::class, 'issue'])->middleware('can:qr_tokens.manage')->name('qr.issue');
        Route::delete('/{student}/qr', [QrController::class, 'revoke'])->middleware('can:qr_tokens.manage')->name('qr.revoke');
    });

    // QR stickers: print the SAME token (qr_tokens.print) vs reissue for loss or theft (qr_tokens.manage)
    Route::get('/qr/stickers', [QrController::class, 'stickers'])->middleware('can:qr_tokens.print')->name('qr.stickers');
    Route::post('/qr/stickers', [QrController::class, 'printStickers'])->middleware('can:qr_tokens.print')->name('qr.stickers.print');
    Route::get('/qr/reissue', [QrController::class, 'confirmReissue'])->middleware('can:qr_tokens.manage')->name('qr.reissue');
    Route::post('/qr/reissue', [QrController::class, 'reissue'])->middleware('can:qr_tokens.manage')->name('qr.reissue.store');

    // Reports
    Route::get('/reports', [ReportController::class, 'index'])->middleware('can:reports.view')->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])->middleware('can:reports.export')->name('reports.export');

    // Settings
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [SettingsController::class, 'index'])->name('index');
        Route::get('/regional', [SettingsController::class, 'regional'])->middleware('can:settings.regional')->name('regional');
        Route::put('/regional', [SettingsController::class, 'updateRegional'])->middleware('can:settings.regional')->name('regional.update');
        Route::get('/prices', [SettingsController::class, 'prices'])->middleware('can:prices.manage')->name('prices');
        Route::post('/prices', [SettingsController::class, 'storePrice'])->middleware('can:prices.manage')->name('prices.store');
        Route::get('/identity', [BrandingController::class, 'edit'])->middleware('can:schools.manage')->name('identity');
        Route::put('/identity', [BrandingController::class, 'update'])->middleware('can:schools.manage')->name('identity.update');
        Route::get('/payments', [SettingsController::class, 'payments'])->middleware('can:schools.manage')->name('payments');
        Route::put('/payments', [SettingsController::class, 'updatePayments'])->middleware('can:schools.manage')->name('payments.update');
        Route::get('/users', [SettingsController::class, 'users'])->middleware('can:users.manage')->name('users');
        Route::post('/users', [SettingsController::class, 'storeUser'])->middleware('can:users.manage')->name('users.store');
        Route::delete('/users/roles/{userRole}', [SettingsController::class, 'revokeRole'])->whereNumber('userRole')->middleware('can:users.manage')->name('users.revoke');
    });

    // Top-ups (treasury)
    Route::prefix('top-ups')->name('top-ups.')->group(function () {
        Route::get('/', [TopUpController::class, 'index'])->middleware('can:top_ups.view')->name('index');
        Route::get('/create', [TopUpController::class, 'create'])->middleware('can:top_ups.cash')->name('create');
        Route::get('/students', [TopUpController::class, 'students'])->middleware('can:top_ups.cash')->name('students');
        Route::get('/quote', [TopUpController::class, 'quote'])->middleware('can:top_ups.cash')->name('quote');
        Route::post('/', [TopUpController::class, 'store'])->middleware('can:top_ups.cash')->name('store');
        Route::get('/transfers', [TopUpController::class, 'transfers'])->middleware('can:top_ups.verify_transfers')->name('transfers');
        Route::post('/{topUp}/approve', [TopUpController::class, 'approve'])->middleware('can:top_ups.approve')->name('approve');
        Route::post('/{topUp}/reject', [TopUpController::class, 'reject'])->middleware('can:top_ups.verify_transfers')->name('reject');
        Route::get('/{topUp}/transfer-receipt', [TopUpController::class, 'transferReceipt'])->middleware('can:top_ups.verify_transfers')->name('transfer-receipt');
        Route::get('/{topUp}/receipt', [TopUpController::class, 'receipt'])->middleware('can:top_ups.view')->name('receipt');
        Route::get('/{topUp}/receipt.pdf', [TopUpController::class, 'receiptPdf'])->middleware('can:top_ups.view')->name('receipt.pdf');
    });
});

Route::middleware('auth')->group(function () {
    // Guardian portal
    Route::prefix('portal')->name('portal.')->middleware('can:guardian_portal.access')->group(function () {
        Route::get('/', [PortalController::class, 'index'])->name('index');
        Route::get('/payments/{reference}', [PortalController::class, 'payment'])->name('payment');
        Route::get('/students/{student}', [PortalController::class, 'student'])->whereNumber('student')->name('student');
        Route::get('/students/{student}/buy', [PortalController::class, 'buy'])->whereNumber('student')->name('buy');
        Route::get('/students/{student}/quote', [PortalController::class, 'quote'])->whereNumber('student')->name('quote');
        Route::post('/students/{student}/buy', [PortalController::class, 'pay'])->whereNumber('student')->name('pay');
    });

    // Simulated gateway checkout (PAYMENT_GATEWAY=demo)
    Route::get('/pay/demo/{reference}', [DemoCheckoutController::class, 'show'])->name('payments.demo.show');
    Route::post('/pay/demo/{reference}', [DemoCheckoutController::class, 'decide'])->name('payments.demo.decide');
});

require __DIR__.'/auth.php';
