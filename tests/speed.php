<?php

// Speed of `here` with 300 eggs, 45 extensions and 5000 servers, in a database of its own (tests/speed.sh).
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Plans\Books;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if (config('database.connections.mysql.host') !== 'plans-speed-db') {
    exit("Not the database of this test.\n");
}

if (($argv[1] ?? '') === 'fill') {
    // 45 stand-in extensions with three limits each, and Plans.
    $root = config('extensions.directory');
    for ($n = 1; $n <= 45; $n++) {
        $id = sprintf('speed%02d', $n);
        @mkdir("$root/$id/resources/lang/en", 0777, true);
        file_put_contents("$root/$id/extension.json", json_encode(['id' => $id, 'name' => "Speed $n", 'version' => '1.0.0', 'author' => 'x', 'license' => 'MIT', 'description' => 'x', 'requires' => ['panel' => '^2.0', 'php' => '^8.3'],
            'provider' => sprintf('Speed%02d\\Provider', $n), 'autoload' => [sprintf('Speed%02d\\', $n) => 'php/'],
            'ui' => ['entry' => 'dist/client.js', 'mode' => 'native', 'prefix' => 'spd'.chr(97 + intdiv($n, 26)).chr(97 + $n % 26), 'screens' => [['id' => 'main', 'area' => 'server', 'path' => $id, 'nav' => ['label' => "Speed $n", 'icon' => 'puzzle', 'order' => $n]]]]]));
        @mkdir("$root/$id/php", 0777, true);
        @mkdir("$root/$id/routes", 0777, true);
        @mkdir("$root/$id/dist", 0777, true);
        file_put_contents("$root/$id/dist/client.js", 'export default {}');
        // A page on a server that says 1 to whoever gets there.
        file_put_contents("$root/$id/php/Provider.php", sprintf('<?php namespace Speed%02d; final class Provider extends \\Pterodactyl\\Extensions\\ExtensionProvider { public function boot(): void { $this->registerApiRoutes(); } }', $n));
        file_put_contents("$root/$id/routes/server.php", '<?php Illuminate\\Support\\Facades\\Route::get("/", fn () => response()->json(["in" => 1]));');
        file_put_contents("$root/$id/plans.json", json_encode(['version' => 1, 'games' => $n % 3 ? 'all' : ['minecraft-java'], 'limits' => ['a' => ['type' => 'number', 'min' => 0, 'max' => 9, 'default' => 1], 'b' => ['type' => 'switch', 'default' => true], 'c' => ['type' => 'choices', 'of' => ['x', 'y'], 'default' => ['x']]]]));
        DB::table('extensions')->insert(['identifier' => $id, 'version' => '1.0.0', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('extensions')->insert(['identifier' => 'plans', 'version' => '1.0.0', 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    $names = ['Paper', 'Vanilla Minecraft', 'Forge Minecraft', 'Velocity', 'Rust', 'Valheim', 'Palworld', 'Garrys Mod'];
    $eggs = [];
    for ($n = 1; $n <= 300; $n++) {
        $eggs[] = ['id' => $n, 'uuid' => Illuminate\Support\Str::uuid()->toString(), 'author' => 'a@example.test', 'name' => $names[$n % 8]." $n", 'startup' => 'java -jar {{SERVER_JARFILE}}', 'docker_images' => '{"j":"ghcr.io/pterodactyl/yolks:java_21"}', 'created_at' => now(), 'updated_at' => now()];
    }
    DB::table('eggs')->insert($eggs);
    // The columns a row cannot do without, filled with anything.
    $needed = function (string $table): array {
        $row = [];
        foreach (Illuminate\Support\Facades\Schema::getColumns($table) as $column) {
            if (! $column['nullable'] && $column['default'] === null && ! $column['auto_increment']) {
                $row[$column['name']] = str_contains($column['type_name'], 'int') || str_contains($column['type_name'], 'decimal') ? 1 : (str_contains($column['type_name'], 'time') ? now() : 'x');
            }
        }

        return $row;
    };
    DB::table('nodes')->insert([...$needed('nodes'), 'id' => 1]);
    $owner = User::query()->forceCreate(['uuid' => Illuminate\Support\Str::uuid()->toString(), 'username' => 'speed', 'email' => 's@example.test', 'password' => Illuminate\Support\Facades\Hash::make('x'), 'root_admin' => false, 'language' => 'en']);
    $rows = [];
    for ($n = 1; $n <= 5000; $n++) {
        $uuid = Illuminate\Support\Str::uuid()->toString();
        $rows[] = [...$needed('servers'), 'node_id' => 1, 'id' => $n, 'uuid' => $uuid, 'uuidShort' => substr($uuid, 0, 8), 'name' => "Server $n", 'owner_id' => $owner->id, 'egg_id' => 1 + $n % 300, 'allocation_id' => $n, 'status' => null];
        if (count($rows) === 200) {
            DB::table('servers')->insert($rows);
            $rows = [];
        }
    }
    // Every extension: eight plans over the eggs and 70 exceptions.
    foreach (range(1, 45) as $e) {
        $plans = [];
        foreach (range(0, 7) as $p) {
            $plans[] = ['id' => "p$p", 'name' => "Plan $p", 'mode' => 'auto', 'eggs' => range($p * 24 + 1, $p * 24 + 24), 'limits' => ['a' => 3, 'b' => false, 'c' => ['y']]];
        }
        $servers = [];
        foreach (range(1, 70) as $s) {
            $servers[$s * 20] = ['mode' => 'closed', 'limits' => []];
        }
        DB::table('plansx_books')->insert(['name' => sprintf('speed%02d', $e), 'version' => 1, 'data' => json_encode(['plans' => $plans, 'rest' => ['mode' => 'auto', 'limits' => []], 'servers' => $servers]), 'saved_at' => now()]);
    }
    $look = fn (int $n): string => json_encode(['items' => ['speed'.sprintf('%02d', $n % 45 + 1) => ['names' => ['en' => "Name $n"], 'icon' => 'folder', 'place' => 'entry']], 'order' => ['speed05', 'speed03']]);
    $looks = ['@look' => $look(1), '@look:g:rust' => $look(2), '@look:g:minecraft-java' => $look(3)];
    foreach (range(1, 40) as $n) {
        $looks["@look:e:$n"] = $look($n);
    }
    foreach (range(1, 200) as $n) {
        $looks['@look:s:'.$n * 7] = $look($n);
    }
    foreach ($looks as $name => $data) {
        DB::table('plansx_books')->insert(['name' => $name, 'version' => 1, 'data' => $data, 'saved_at' => now()]);
    }
    echo "filled: ", DB::table('eggs')->count(), " eggs, ", DB::table('servers')->count(), " servers, ", DB::table('extensions')->count(), " extensions\n";
    exit;
}

$count = 0;
DB::listen(function () use (&$count): void {
    $count++;
});
$owner = User::query()->where('username', 'speed')->firstOrFail();
$measure = function (int $n) use ($app, $kernel, $owner, &$count): array {
    $app->forgetScopedInstances();
    $server = Server::query()->findOrFail($n);
    $request = Request::create("/api/client/servers/{$server->uuid}/extensions/plans/here", 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    $app['auth']->guard('web')->setUser($owner);
    $count = 0;
    $from = hrtime(true);
    $response = $kernel->handle($request);
    if ($response->getStatusCode() !== 200) {
        echo substr((string) $response->getContent(), 0, 400), "\n";
        $e = $response->exception ?? null;
        echo $e ? get_class($e).': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine() : '', "\n";
        exit(1);
    }
    $ms = (hrtime(true) - $from) / 1e6;

    return [$response->getStatusCode(), $count, $ms, strlen((string) $response->getContent())];
};
// The panel's own part of such a request: everything but what Plans does.
$decide = function (int $n) use ($app, &$count): array {
    $app->instance('request', new Request);
    $server = Server::query()->findOrFail($n);
    $count = 0;
    $from = hrtime(true);
    $user = User::query()->where('username', 'speed')->first();
    $count = 0;
    $from = hrtime(true);
    Plans\Plans::here($server, $user);

    return [$count, (hrtime(true) - $from) / 1e6];
};

Books::changed();
[$status, $queries, $ms] = $measure(1);
echo "first request after a change: status $status, $queries queries in all, ".round($ms)." ms\n";
$all = [];
foreach (range(2, 201) as $n) {
    [$status, $queries, $ms] = $measure($n * 9 % 5000 + 1);
    $all[] = $ms;
}
sort($all);
echo "200 requests after it: status $status, $queries queries in all (the panel's own), median ".round($all[100], 1).' ms, 95th '.round($all[190], 1)." ms\n";
[$queries, $ms] = $decide(5);
echo "Plans alone, already read: $queries queries, ".round($ms, 2)." ms\n";
[$queries, $ms] = $decide(6);
echo "again: $queries queries, ".round($ms, 2)." ms\n";
Books::changed();
[$queries, $ms] = $decide(5);
echo "Plans alone, just after a change: $queries queries, ".round($ms)." ms\n";
[$queries, $ms] = $decide(14);
echo "a server with an appearance of its own: $queries queries, ".round($ms, 2)." ms\n";
$small = $measure(9);
echo 'what the browser gets for a server: '.$small[3]." bytes\n";
$admin = User::query()->forceCreate(['uuid' => Illuminate\Support\Str::uuid()->toString(), 'username' => 'speedadmin', 'email' => 'sa@example.test', 'password' => 'x', 'root_admin' => true, 'language' => 'en']);
$request = Request::create('/api/admin/extensions/plans', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);
$app->instance('request', $request);
$app['auth']->forgetGuards();
$app['auth']->guard('web')->setUser($admin);
$count = 0;
$from = hrtime(true);
$response = $kernel->handle($request);
echo 'the page of the owner: status '.$response->getStatusCode().", $count queries, ".round((hrtime(true) - $from) / 1e6).' ms, '.round(strlen((string) $response->getContent()) / 1024)." KB\n";
$admin->delete();
