<?php

// Part of attack.php, in a process of its own, because the panel reads its extensions once: is it in the menu of a server, and is its place kept?
[, $server, $user, $id] = $argv;
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$look = Plans\Plans::appearance(Pterodactyl\Models\Server::query()->findOrFail((int) $server), Pterodactyl\Models\User::query()->findOrFail((int) $user));
echo in_array($id, array_column($look['items'], 'id'), true) ? 'there ' : 'away ', isset(Plans\Books::all()['@look']['data']['items'][$id]) ? 'kept' : 'lost', "\n";
