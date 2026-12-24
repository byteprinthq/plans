<?php

use Illuminate\Support\Facades\Route;
use Plans\HereController;

// /api/client/servers/{server}/extensions/plans: whoever may see the server.
Route::get('/here', HereController::class);
