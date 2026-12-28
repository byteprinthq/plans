<?php

// php along.php   in a test panel: whether what goes along with the panel's answer about a server (php/Along.php, meta.extensions) is what the route of
// each extension says, for eggs that fit and that do not, people with and without rights, and Plans open and closed. Everything is made inside one
// transaction of the database and taken back. It needs any server as a pattern; the node is not asked by us.
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
// Nothing of this may stay in the cache of the panel.
config(['cache.default' => 'array', 'session.driver' => 'array']);
[$asked, $wrong] = [0, 0];
$is = function (string $what, mixed $want, mixed $got) use (&$asked, &$wrong): void {
    $asked++;
    if (json_encode($want) !== json_encode($got)) {
        $wrong++;
        echo "WRONG $what: wanted ".json_encode($want).', got '.json_encode($got)."\n";
    }
};
$ask = function (User $user, string $path, bool $page = true) use ($app, $kernel): array {
    $from = $page ? ['HTTP_REFERER' => config('app.url').'/', 'HTTP_ORIGIN' => config('app.url')] : [];
    $request = Request::create($path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json'] + $from);
    // Another person each time: nothing of the last one's session.
    $app->make('session')->driver()->flush();
    $app->instance('request', $request);
    foreach (['web', 'sanctum'] as $guard) {
        $app->make('auth')->guard($guard)->setUser($user->withAccessToken(new TransientToken));
    }
    $answer = $kernel->handle($request);

    return [$answer->getStatusCode(), json_decode((string) $answer->getContent(), true)];
};
$on = app(ExtensionRepository::class)->enabled();
// route, and what it says when it refuses (403, 404): the same as "nothing to show"
$all = array_filter([
    'plans' => ['/plans/here', null], 'players' => ['/players/here', ['here' => false]], 'market' => ['/market/here', ['here' => false]],
    'arktools' => ['/arktools/here', ['fits' => false]], 'cfxtools' => ['/cfxtools/here', ['fits' => false]], 'rusttools' => ['/rusttools/here', ['fits' => false]],
    'satisfactorytools' => ['/satisfactorytools/here', ['fits' => false]], 'zomboidtools' => ['/zomboidtools/here', ['fits' => false]],
    'apps' => ['/apps/here', ['show' => false]], 'commands' => ['/commands/small', null], 'scanner' => ['/scanner/count', ['sure' => 0, 'likely' => 0, 'hint' => 0]],
    'support' => ['/support', ['on' => false, 'unread' => 0]],
], fn (array $one, string $id): bool => $on->has($id), ARRAY_FILTER_USE_BOTH);
echo 'here: '.implode(' ', array_keys($all))."\n";
$later = 0;
Event::listen(RequestHandled::class, function () use (&$later): void {
    $later++;
});

DB::beginTransaction();
register_shutdown_function(function (): void {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});
$pattern = Server::query()->firstOrFail();
$person = function (string $name, bool $admin = false): User {
    $user = new User;
    $user->forceFill(['uuid' => (string) Str::uuid(), 'username' => $name, 'email' => "$name@example.test", 'name_first' => 'A', 'name_last' => 'B', 'password' => '-', 'language' => 'en', 'root_admin' => $admin])->saveQuietly();

    return $user;
};
$tag = Str::lower(Str::random(6));
[$admin, $owner, $bare, $reads] = [$person("al-a-$tag", true), $person("al-o-$tag"), $person("al-b-$tag"), $person("al-r-$tag")];
$uuid = (string) Str::uuid();
$at = Allocation::query()->create(['node_id' => $pattern->node_id, 'ip' => '127.0.0.8', 'port' => random_int(40000, 60000)]);
$server = $pattern->replicate(['external_id']);
$server->forceFill(['uuid' => $uuid, 'uuidShort' => substr($uuid, 0, 8), 'name' => 'along', 'owner_id' => $owner->id, 'allocation_id' => $at->id, 'status' => null])->saveQuietly();
$rights = ['file.read', 'file.read-content', ...array_map(fn (string $id): string => "ext.$id.view", array_keys($all)), 'ext.support.use'];
Subuser::withoutEvents(function () use ($bare, $reads, $server, $rights): void {
    foreach ([[$bare, ['websocket.connect']], [$reads, $rights]] as [$user, $has]) {
        (new Subuser)->forceFill(['user_id' => $user->id, 'server_id' => $server->id, 'permissions' => $has])->saveQuietly();
    }
});
$fresh = fn (User $user): User => User::query()->findOrFail($user->id);
$look = function (string $when) use ($ask, $is, $fresh, $server, $all, $admin, $owner, $bare, $reads): array {
    $saw = [];
    foreach (['admin' => $admin, 'owner' => $owner, 'without rights' => $bare, 'reads' => $reads] as $who => $user) {
        [$code, $body] = $ask($fresh($user), "/api/client/servers/$server->uuid");
        $is("$when, $who: the server", 200, $code);
        $is("$when, $who: the rest of the answer is whole", [$server->uuid, $who === 'owner'], [$body['attributes']['uuid'] ?? null, $body['meta']['is_server_owner'] ?? null]);
        $said = $body['meta']['extensions'] ?? [];
        $closed = $said['plans']['closed'] ?? [];
        foreach ($all as $id => [$route, $refused]) {
            [$code, $told] = $ask($fresh($user), "/api/client/servers/$server->uuid/extensions$route");
            $told = $code === 200 ? $told : $refused;
            if (in_array($id, $closed, true)) {
                // The browser shows nothing of it then, whatever was said. Only an administrator may be told that Players has more.
                if ($id === 'players' && $who !== 'admin') {
                    $is("$when, $who: players closed", ['here' => false], $said[$id] ?? null);
                }
                continue;
            }
            if ($id === 'players' && ! isset($said[$id])) {
                // Only the files tell. Then nothing is said and the browser asks the route.
                $is("$when, $who: players leaves it open", true, $code !== 403);
                continue;
            }
            if ($id === 'cfxtools' || str_ends_with($id, 'tools')) {
                $told = array_intersect_key($told ?? [], ['fits' => 1]);
            }
            // Market tells how many updates it knows and Console tools the links of the server, too. Their routes for that are others.
            if ($id === 'market' && $told !== null) {
                $new = $said[$id]['new'] ?? null;
                $is("$when, $who: market counts its updates, and only for who may see it", true, is_int($new) && ($new === 0 || $told['here'] === true));
                unset($said[$id]['new']);
            }
            if ($id === 'commands' && $told !== null) {
                $is("$when, $who: commands has a list of links", true, is_array($said[$id]['links'] ?? null));
                unset($said[$id]['links']);
            }
            $is("$when, $who: $id", $told, $said[$id] ?? 'nothing');
            if (($said[$id]['fits'] ?? $said[$id]['here'] ?? $said[$id]['show'] ?? $said[$id]['on'] ?? false) === true) {
                $saw[$who][] = $id;
            }
        }
    }

    return $saw;
};
foreach (Egg::query()->whereIn('name', ['Paper', 'Rust', 'Ark: Survival Evolved', 'Teamspeak3 Server'])->get() as $egg) {
    $server->forceFill(['egg_id' => $egg->id, 'nest_id' => $egg->nest_id, 'startup' => is_array($egg->startup_commands ?? null) ? (string) reset($egg->startup_commands) : (string) $egg->startup])->saveQuietly();
    $saw = $look($egg->name);
    echo "  $egg->name: ".implode('; ', array_map(fn (string $who): string => "$who sees ".implode(' ', $saw[$who]), array_keys($saw)))."\n";
    $is("$egg->name: nobody without a right", [], array_values(array_diff($saw['without rights'] ?? [], ['apps'])));
}
if (isset($all['plans'])) {
    $server->forceFill(['egg_id' => Egg::query()->where('name', 'Paper')->value('id')])->saveQuietly();
    foreach (array_keys($all) as $id) {
        if ($id !== 'plans') {
            DB::table('plansx_books')->updateOrInsert(['name' => $id], ['version' => 1, 'data' => json_encode(['servers' => [$server->id => ['mode' => 'closed']]])]);
        }
    }
    Cache::forever('plansx:gen', Str::random(12));
    [, $body] = $ask($fresh($owner), "/api/client/servers/$server->uuid");
    // Inside a transaction the database may show an older picture. It must not become everybody's for ten minutes.
    $name = 'plansx:state:'.md5(Cache::get('plansx:gen').json_encode(app(ExtensionRepository::class)->enabled()->map(fn ($one): string => $one->version)->all()));
    $is('nothing read inside a transaction is kept for others', false, Cache::has($name));
    // An egg that is newer than what is remembered: its game is found out, not taken for unknown and closed.
    $known = new ReflectionProperty(Plans\Plans::class, 'memory');
    $state = Plans\Plans::state();
    $was = Plans\Plans::decide('market', $server)['game'];
    $known->setValue(null, ['games' => array_diff_key($state['games'], [$server->egg_id => 1])] + $state);
    $is('an egg that is not remembered yet', [true, $was], [$was !== 'other', Plans\Plans::decide('market', $server)['game']]);
    $all_open = ['books' => [], 'games' => []] + $state;
    $known->setValue(null, $all_open);
    $is('nor closed in the list', false, in_array('players', Plans\Plans::closed($server), true));
    $known->setValue(null, $state);
    $is('Plans closed: said at once', array_values(array_diff(array_keys($all), ['plans'])), array_values(array_intersect(array_keys($all), $body['meta']['extensions']['plans']['closed'] ?? [])));
    $look('Plans closed');
}
[$code, $body] = $ask($fresh($owner), "/api/client/servers/$server->uuid", false);
$is('nothing goes along without the panel\'s own pages', [200, false], [$code, isset($body['meta']['extensions'])]);
[, $body] = $ask($fresh($owner), "/api/client/servers/$server->uuid/resources");
$is('nor with another answer', false, isset($body['meta']['extensions']));
$is('a listener after ours still runs', true, $later > 0);
echo "$asked asked, $wrong wrong\n";
exit($wrong === 0 ? 0 : 1);
