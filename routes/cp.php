<?php

declare(strict_types=1);

use Bpmore\FormMarshal\Http\Controllers\CP\ApprovalsController;
use Bpmore\FormMarshal\Http\Controllers\CP\CleanupController;
use Bpmore\FormMarshal\Http\Controllers\CP\ReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('utilities/form-marshal')->name('form-marshal.')->group(function (): void {
    Route::get('/', [ReportController::class, 'index'])->name('report');
    Route::get('panel/{handle}', [ReportController::class, 'panel'])->name('panel');
    Route::get('approvals/{handle}', [ApprovalsController::class, 'show'])->name('approvals');
    Route::post('approvals/{handle}/exception', [ApprovalsController::class, 'approve'])->name('approve');
    Route::post('approvals/{handle}/acknowledgement', [ApprovalsController::class, 'acknowledge'])->name('acknowledge');
    Route::prefix('cleanup/{handle}/{site}')->name('cleanup')->group(function (): void {
        Route::get('/', [CleanupController::class, 'show']);
        Route::post('prepare', [CleanupController::class, 'prepare'])->name('.prepare');
        Route::patch('retention', [CleanupController::class, 'retention'])->name('.retention');
        Route::post('runs/{id}/confirm', [CleanupController::class, 'confirm'])->name('.confirm');
        Route::get('runs/{id}', [CleanupController::class, 'status'])->name('.status');
        Route::get('runs/{id}/download', [CleanupController::class, 'download'])->name('.download');
    });
    Route::patch('alert', [ReportController::class, 'updateAlert'])->name('alert');
});
