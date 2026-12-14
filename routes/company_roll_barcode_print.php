<?php

use App\Http\Controllers\Company\RollBarcodePrintController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'single.web.session', 'company.active', 'company.2fa', 'company.route.permission', 'company.notification.read'])
    ->prefix('company/{slug}')
    ->name('company.')
    ->group(function () {
        Route::get('/roll-barcode-print', [RollBarcodePrintController::class, 'index'])
            ->name('item_sets.roll-print.index');
        Route::post('/roll-barcode-print', [RollBarcodePrintController::class, 'print'])
            ->name('item_sets.roll-print.print');
        Route::post('/roll-barcode-print/execute', [RollBarcodePrintController::class, 'executePrint'])
            ->name('item_sets.roll-print.execute');
    });
