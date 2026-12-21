<?php

use App\Http\Controllers\ImportController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::post('imports', [ImportController::class, 'store'])->name('imports.store');
Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');

Route::controller(ReportController::class)->prefix('reports')->name('reports.')->group(function () {
    Route::get('channels', 'channels')->name('channels');
    Route::get('daily', 'daily')->name('daily');
    Route::get('campaigns', 'campaigns')->name('campaigns');
});
