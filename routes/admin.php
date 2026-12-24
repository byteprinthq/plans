<?php

use Illuminate\Support\Facades\Route;
use Plans\AdminController;

// /api/admin/extensions/plans: administrators only, the panel sees to it.
Route::get('/', [AdminController::class, 'overview']);
Route::put('/books', [AdminController::class, 'save']);
Route::post('/undo', [AdminController::class, 'undo']);
Route::get('/servers', [AdminController::class, 'servers']);
Route::get('/look/{id}', [AdminController::class, 'look'])->whereNumber('id');
Route::get('/export', [AdminController::class, 'export']);
Route::post('/import', [AdminController::class, 'import']);
