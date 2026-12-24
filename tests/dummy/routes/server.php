<?php

use Illuminate\Support\Facades\Route;
use PlansDummy\Allowed;
use Pterodactyl\Models\Server;

$values = fn (Server $server) => response()->json([
    'open' => Allowed::open($server),
    'names' => Allowed::limit($server, 'names', 1),
    'upload' => Allowed::limit($server, 'upload', 0),
    'kinds' => Allowed::limit($server, 'kinds', ['plugins', 'mods', 'modpacks']),
    'wake' => Allowed::limit($server, 'wake', true),
    'undeclared' => Allowed::limit($server, 'undeclared', 7),
]);
Route::get('/', $values);
Route::post('/', $values);
