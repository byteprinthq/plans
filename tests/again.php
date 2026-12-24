<?php

// php again.php close|check: the stand-in is closed, removed, installed again (tests/dummy.sh) and must be closed still.
require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$server = Pterodactyl\Models\Server::query()->where('name', 'Lobby')->firstOrFail();
if (($argv[1] ?? '') === 'close') {
    $version = (int) (Illuminate\Support\Facades\DB::table('plansx_books')->where('name', 'plansdummy')->value('version') ?? 0);
    Plans\Books::save(['plansdummy' => ['version' => $version, 'data' => ['plans' => [], 'rest' => ['mode' => 'closed', 'limits' => []], 'servers' => []]]]);
}
$there = app(Pterodactyl\Services\Extensions\ExtensionRepository::class)->enabled()->has('plansdummy');
echo 'installed ', json_encode($there), ', closed here ', json_encode(in_array('plansdummy', Plans\Plans::closed($server), true)), ', plans kept ', Illuminate\Support\Facades\DB::table('plansx_books')->where('name', 'plansdummy')->count(), "\n";
