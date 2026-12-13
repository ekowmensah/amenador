<?php
use Illuminate\Support\Facades\Route;
use Modules\Pharmacy\Http\Controllers\InstallController;
use Modules\Pharmacy\Http\Controllers\DispensingController;

Route::middleware(['web', 'auth', 'SetSessionData', 'language', 'timezone', 'AdminSidebarMenu'])->prefix('pharmacy')->group(function () {
    Route::get('/install', [InstallController::class, 'index'])->name('pharmacy.install');
    Route::post('/install', [InstallController::class, 'install'])->name('pharmacy.install.run');
    Route::get('/install/update', [InstallController::class, 'update']);
    Route::get('/install/uninstall', [InstallController::class, 'uninstall']);
    Route::post('/install/uninstall', [InstallController::class, 'runUninstall'])->name('pharmacy.uninstall.run');
    Route::get('/', [DispensingController::class, 'index'])->name('pharmacy.index');
    Route::get('/sales/{sale}', [DispensingController::class, 'show'])->name('pharmacy.sale');
    Route::post('/sales/{sale}', [DispensingController::class, 'save'])->name('pharmacy.save');
    Route::post('/sales/{sale}/attachment', [DispensingController::class, 'upload'])->name('pharmacy.upload');
    Route::get('/sales/{sale}/attachment/{attachment}', [DispensingController::class, 'attachment'])->name('pharmacy.attachment');
    Route::get('/sales/{sale}/label/{line}', [DispensingController::class, 'label'])->name('pharmacy.label');
    Route::get('/products', [DispensingController::class, 'products'])->name('pharmacy.products');
    Route::post('/products/{product}', [DispensingController::class, 'saveProduct'])->name('pharmacy.products.save');
});
