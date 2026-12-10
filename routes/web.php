<?php

use App\Http\Controllers\AdjustmentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DispatchController;
use App\Http\Controllers\FactoryReceiptController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\LookupController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RackMoveController;
use App\Http\Controllers\TransferReceiptController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:5,1');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('/lookup', [LookupController::class, 'index'])->name('lookup.index');
    Route::get('/lookup/{sku}', [LookupController::class, 'show'])->name('lookup.show');

    Route::get('/receipts', [FactoryReceiptController::class, 'index'])->name('receipts.index');
    Route::post('/receipts', [FactoryReceiptController::class, 'store'])->name('receipts.store');
    Route::get('/receipts/{receipt}', [FactoryReceiptController::class, 'show'])->name('receipts.show');
    Route::post('/receipts/{receipt}/scan', [FactoryReceiptController::class, 'scan'])->name('receipts.scan');
    Route::delete('/receipts/{receipt}/scans/{scanGroup}', [FactoryReceiptController::class, 'destroyScan'])->name('receipts.scans.destroy');
    Route::post('/receipts/{receipt}/post', [FactoryReceiptController::class, 'post'])->name('receipts.post');
    Route::get('/receipts/{receipt}/print', [FactoryReceiptController::class, 'print'])->name('receipts.print');

    Route::get('/transfers', [DispatchController::class, 'index'])->name('transfers.index');
    Route::post('/transfers', [DispatchController::class, 'store'])->name('transfers.store');
    Route::get('/transfers/{transfer}', [DispatchController::class, 'show'])->name('transfers.show');
    Route::post('/transfers/{transfer}/scan', [DispatchController::class, 'scan'])->name('transfers.scan');
    Route::delete('/transfers/{transfer}/scans/{scanGroup}', [DispatchController::class, 'destroyScan'])->name('transfers.scans.destroy');
    Route::post('/transfers/{transfer}/post', [DispatchController::class, 'post'])->name('transfers.post');
    Route::get('/transfers/{transfer}/print', [DispatchController::class, 'print'])->name('transfers.print');
    Route::get('/transfers/{transfer}/pdf', [DispatchController::class, 'pdf'])->name('transfers.pdf');
    Route::post('/transfers/{transfer}/resolve', [DispatchController::class, 'resolve'])->name('transfers.resolve');

    Route::get('/receiving', [TransferReceiptController::class, 'start'])->name('receiving.start');
    Route::post('/receiving', [TransferReceiptController::class, 'open'])->name('receiving.open');
    Route::get('/receiving/{receipt}', [TransferReceiptController::class, 'show'])->name('receiving.show');
    Route::post('/receiving/{receipt}/scan', [TransferReceiptController::class, 'scan'])->name('receiving.scan');
    Route::delete('/receiving/{receipt}/scans/{scanGroup}', [TransferReceiptController::class, 'destroyScan'])->name('receiving.scans.destroy');
    Route::post('/receiving/{receipt}/post', [TransferReceiptController::class, 'post'])->name('receiving.post');

    Route::get('/moves', [RackMoveController::class, 'index'])->name('moves.index');
    Route::post('/moves', [RackMoveController::class, 'store'])->name('moves.store');
    Route::get('/moves/{move}', [RackMoveController::class, 'show'])->name('moves.show');
    Route::post('/moves/{move}/scan', [RackMoveController::class, 'scan'])->name('moves.scan');
    Route::delete('/moves/{move}/scans/{scanGroup}', [RackMoveController::class, 'destroyScan'])->name('moves.scans.destroy');
    Route::post('/moves/{move}/post', [RackMoveController::class, 'post'])->name('moves.post');

    Route::get('/adjustments', [AdjustmentController::class, 'index'])->name('adjustments.index');
    Route::post('/adjustments', [AdjustmentController::class, 'store'])->name('adjustments.store');
    Route::get('/adjustments/{adjustment}', [AdjustmentController::class, 'show'])->name('adjustments.show');
    Route::post('/adjustments/{adjustment}/scan', [AdjustmentController::class, 'scan'])->name('adjustments.scan');
    Route::post('/adjustments/{adjustment}/count', [AdjustmentController::class, 'setCount'])->name('adjustments.count');
    Route::post('/adjustments/{adjustment}/load', [AdjustmentController::class, 'loadRack'])->name('adjustments.load');
    Route::delete('/adjustments/{adjustment}/lines/{line}', [AdjustmentController::class, 'destroyLine'])->name('adjustments.lines.destroy');
    Route::post('/adjustments/{adjustment}/post', [AdjustmentController::class, 'post'])->name('adjustments.post');
    Route::post('/adjustments/{adjustment}/reverse', [AdjustmentController::class, 'reverse'])->name('adjustments.reverse');

    Route::get('/labels', [LabelController::class, 'create'])->name('labels.create');
    Route::post('/labels', [LabelController::class, 'print'])->name('labels.print');
    Route::post('/labels/aisle', [LabelController::class, 'printAisle'])->name('labels.aisle');

    Route::middleware('admin')->group(function () {
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/template', [ProductController::class, 'template'])->name('products.template');
        Route::post('/products/import', [ProductController::class, 'import'])->name('products.import');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{sku}', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{sku}', [ProductController::class, 'update'])->name('products.update');
        Route::post('/products/{sku}/aliases', [ProductController::class, 'storeAlias'])->name('products.aliases.store');
        Route::delete('/products/{sku}/aliases/{alias}', [ProductController::class, 'destroyAlias'])->name('products.aliases.destroy');
        Route::post('/products/{sku}/packs', [ProductController::class, 'storePack'])->name('products.packs.store');
        Route::delete('/products/{sku}/packs/{pack}', [ProductController::class, 'destroyPack'])->name('products.packs.destroy');
        Route::post('/assortments', [ProductController::class, 'storeAssortment'])->name('assortments.store');

        Route::get('/locations', [LocationController::class, 'index'])->name('locations.index');
        Route::put('/locations/{location}', [LocationController::class, 'update'])->name('locations.update');
        Route::post('/locations/{location}/racks', [LocationController::class, 'storeRack'])->name('locations.racks.store');
        Route::put('/racks/{rack}', [LocationController::class, 'updateRack'])->name('racks.update');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    });
});
