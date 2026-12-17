<?php

use App\Http\Controllers\PrintController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::middleware(['web', 'auth'])->prefix('print')->name('print.')->group(function () {
    Route::get('sale/{sale}/{format?}', [PrintController::class, 'sale'])->whereIn('format', ['a4', 'thermal', 'pdf'])->name('sale');
    Route::get('sales-return/{salesReturn}/{format?}', [PrintController::class, 'salesReturn'])->name('sales-return');
    Route::get('payment/{customerPayment}/{format?}', [PrintController::class, 'payment'])->name('payment');
    Route::get('statement/{customer}', [PrintController::class, 'statement'])->name('statement');
    Route::get('purchase/{purchase}/{format?}', [PrintController::class, 'purchase'])->name('purchase');
    Route::get('labels', [PrintController::class, 'labels'])->name('labels');
    Route::get('product-template', [PrintController::class, 'productTemplate'])->name('product-template');
});
