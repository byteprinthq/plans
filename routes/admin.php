<?php

use Illuminate\Support\Facades\Route;
use Plans\AdminController;
use Plans\TransferController;

// /api/admin/extensions/plans: administrators only, the panel sees to it.
Route::get('/', [AdminController::class, 'overview']);
Route::put('/books', [AdminController::class, 'save']);
Route::post('/undo', [AdminController::class, 'undo']);
Route::get('/servers', [AdminController::class, 'servers']);
Route::get('/export', [TransferController::class, 'export']);
Route::post('/import', [TransferController::class, 'import']);
