<?php

// What somebody does who wants to break it, in the database of tests/speed.sh: 300 eggs, 5000 servers, 45 extensions with a page each.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Plans\Books;
use Plans\Plans;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
if (config('database.connections.mysql.host') !== 'plans-speed-db') {
    exit("Not the database of this test.\n");
}
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class
{
    public function handle($request, $next)
    {
        return $next($request);
    }
});

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want), ', got ', substr((string) json_encode($got), 0, 700), "\n";
    }
};
$data = [];
$ask = function (?User $user, string $method, string $path, array $body = []) use ($app, $kernel, &$data): int {
    $app->forgetScopedInstances();
    $request = Request::create($path, $method, server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $method === 'GET' ? null : json_encode($body));
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    if ($user) {
        $app['auth']->guard('web')->setUser($user->fresh());
    }
    $response = $kernel->handle($request);
    $data = json_decode((string) $response->getContent(), true) ?? [];
    if ($response->getStatusCode() === 500) {
        echo substr((string) $response->getContent(), 0, 500), "\n";
    }

    return $response->getStatusCode();
};
$person = fn (string $name, bool $root, string $language = 'en'): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => $name, 'email' => "$name@example.test", 'password' => 'x', 'root_admin' => $root, 'language' => $language]);
[$admin, $second, $helper, $stranger] = [$person('boss', true), $person('boss2', true), $person('helper', false, 'de'), $person('stranger', false)];
$server = Server::query()->findOrFail(4);
$owner = $server->user;
Subuser::withoutEvents(fn () => Subuser::query()->forceCreate(['user_id' => $helper->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect']]));

$plans = '/api/admin/extensions/plans';
$here = fn (Server $s): string => "/api/client/servers/{$s->uuid}/extensions/plans/here";
$page = fn (Server $s, string $id = 'speed01'): string => "/api/client/servers/{$s->uuid}/extensions/$id";
$version = fn (string $name): int => (int) (DB::table('plansx_books')->where('name', $name)->value('version') ?? 0);
$put = function (array $books, ?User $as = null, ?int $v = null) use ($ask, $plans, $version, $admin): int {
    $sent = [];
    foreach ($books as $name => $content) {
        $sent[$name] = ['version' => $v ?? $version($name), 'data' => $content];
    }

    return $ask($as ?? $admin, 'PUT', "$plans/books", ['books' => $sent]);
};
$look = fn (array $items = [], array $order = []): array => ['items' => (object) $items, 'order' => $order];
$book = fn (array $more = []): array => $more + ['plans' => [], 'rest' => ['mode' => 'auto'], 'servers' => (object) [], 'modes' => ['eggs' => (object) [], 'games' => (object) []]];
$see = function (User $who, Server $s) use ($ask, $here, &$data): array {
    $ask($who, 'GET', $here($s));

    return ['closed' => $data['closed'] ?? null, 'hidden' => $data['look']['hidden'] ?? null, 'items' => array_column($data['look']['items'] ?? [], null, 'id'), 'order' => array_column($data['look']['items'] ?? [], 'id'), 'look' => $data['look'] ?? null];
};

$is('45 extensions run', 200, $ask($owner, 'GET', $page($server)));
$is('the overview', [200, 300, 45], [$ask($admin, 'GET', $plans), count($data['eggs']), count($data['extensions'])]);

// Rows of 1.x: read as they are, not written
$old = DB::table('plansx_books')->where('name', 'like', 'speed%')->orderBy('name')->get()->toJson();
$see($owner, $server);
$is('rows of 1.x stay as they were', $old, DB::table('plansx_books')->where('name', 'like', 'speed%')->orderBy('name')->get()->toJson());
DB::table('plansx_books')->delete();
Books::changed();

// Hidden, and closed
$egg = (int) $server->egg_id;
$is('hide for an egg', 200, $put(["@look:e:$egg" => $look(['speed01' => ['shown' => false], 'speed02' => ['who' => 'admin'], 'speed04' => ['who' => 'owner', 'names' => ['de' => '<img src=x onerror=alert(1)>']]])]));
$is('hidden for the helper', ['speed01', 'speed02', 'speed04'], $see($helper, $server)['hidden']);
$is('hidden for the owner', ['speed01', 'speed02'], $see($owner, $server)['hidden']);
$is('hidden for an administrator', ['speed01'], $see($admin, $server)['hidden']);
$is('hidden is not closed', [false, 200, 200, 200], [in_array('speed01', $see($helper, $server)['closed'], true), $ask($helper, 'GET', $page($server)), $ask($helper, 'GET', $page($server, 'speed02')), $ask($owner, 'GET', $page($server))]);
$is('close it on this egg', 200, $put(['speed01' => $book(['modes' => ['eggs' => [$egg => 'closed'], 'games' => (object) []]])]));
foreach (['helper' => [$helper, 403], 'owner' => [$owner, 403], 'administrator' => [$admin, 403], 'stranger' => [$stranger, 404], 'nobody' => [null, 401]] as $who => [$user, $want]) {
    $is("the closed address, asked directly: $who", $want, $ask($user, 'GET', $page($server)));
}
$is('closed says so, and is not among the hidden', [true, ['speed02', 'speed04']], [in_array('speed01', $see($helper, $server)['closed'], true), $see($helper, $server)['hidden']]);
$is('an administrator still reaches Plans', 200, $ask($admin, 'GET', $plans));
$is('nobody else does', [403, 403], [$ask($owner, 'GET', $plans), $ask($helper, 'PUT', "$plans/books", ['books' => []])]);
$is('Plans itself cannot be closed or hidden', [422, false], [$put(['plans' => $book(['rest' => ['mode' => 'closed']])]), isset(Plans::state()['catalog']['plans'])]);

// Markup is text; the language of the person
$is('a name with markup in its language', 200, $put(["@look:e:$egg" => $look(['speed04' => ['names' => ['de' => '<img src=x onerror=alert(1)>']]])]));
$is('goes out as the text it is', ['<img src=x onerror=alert(1)>', null], [$see($helper, $server)['items']['speed04']['name'] ?? null, $see($owner, $server)['items']['speed04']['name'] ?? null]);
foreach (['two lines' => ['names' => ['en' => "a\nb"]], 'turns the direction' => ['names' => ['en' => "a\u{202E}b"]], 'too long' => ['names' => ['en' => str_repeat('x', 41)]], 'unknown language' => ['names' => ['xx' => 'A']], 'icon that is a path' => ['icon' => '../../x'], 'unknown place' => ['place' => 'cellar'], 'unknown viewer' => ['who' => 'me'], 'shown as a word' => ['shown' => 'yes'], 'an unknown field' => ['style' => 'x'], 'no object' => 5] as $what => $item) {
    $is("refused: $what", 422, $put(["@look:e:$egg" => $look(['speed04' => $item])]));
    $is("$what: a sentence", false, str_starts_with((string) ($data['errors'][0]['detail'] ?? 'ext-'), 'ext-'));
}
foreach (['@look:x:1', '@look:g:chess', '@look:e:0', '@look:s:-1', '@looks', '@look:e:1 or 1=1'] as $name) {
    $is("no such place: $name", 422, $put([$name => $look()]));
}
$is('a wrong mode', 422, $put(['speed01' => $book(['modes' => ['eggs' => [$egg => 'maybe'], 'games' => (object) []]])]));
$is('a wrong game', 422, $put(['speed01' => $book(['modes' => ['eggs' => (object) [], 'games' => ['chess' => 'open']]])]));

// A whole game, with an egg that comes later; everywhere, game, egg, server
$rust = Egg::query()->where('name', 'like', 'Rust %')->pluck('id')->all();
$is('the game of the egg', true, $see($owner, Server::query()->where('egg_id', $rust[0])->firstOrFail())['look']['game'] === 'rust');
$is('close for a game', 200, $put(['speed02' => $book(['modes' => ['eggs' => (object) [], 'games' => ['rust' => 'closed']]])]));
$new = Egg::query()->findOrFail($rust[0])->replicate(['uuid']);
$new->forceFill(['uuid' => (string) Str::uuid(), 'name' => 'Rust modded'])->save();
$moved = Server::query()->where('egg_id', '!=', $new->id)->whereNotIn('egg_id', $rust)->where('id', '>', 50)->firstOrFail();
$is('open before', false, in_array('speed02', $see($moved->user, $moved)['closed'], true));
DB::table('servers')->where('id', $moved->id)->update(['egg_id' => $new->id]);
$moved = $moved->fresh();
$after = $see($moved->user, $moved);
$is('a server changed to a new egg of this game: closed, and the game is another', [true, 'rust', 'Rust'], [in_array('speed02', $after['closed'], true), $after['look']['game'], $after['look']['title']]);
$is('and the address refuses', 403, $ask($moved->user, 'GET', $page($moved, 'speed02')));
$is('four places', 200, $put(['@look' => $look(['speed05' => ['names' => ['en' => 'Everywhere'], 'icon' => 'folder', 'place' => 'search']], ['speed07', 'speed05']), '@look:g:rust' => $look(['speed05' => ['names' => ['en' => 'Game']]]), "@look:e:$new->id" => $look(['speed05' => ['place' => 'entry']], ['speed08']), "@look:s:$moved->id" => $look(['speed05' => ['names' => ['en' => 'Server']]])]));
$after = $see($moved->user, $moved);
$is('the nearest wins, field by field', ['id' => 'speed05', 'place' => 'entry', 'name' => 'Server', 'icon' => 'folder'], $after['items']['speed05']);
$entries = array_values(array_filter($after['look']['items'], fn (array $one): bool => $one['place'] === 'entry'));
$is('and the nearest order', ['speed08', true], [$entries[0]['id'], $after['look']['sorted']]);

// The panel's own answer about the server carries it, for a browser
$is('in PHP the same', $after['look'], Plans::appearance($moved, $moved->user->fresh()));

// Two administrators
$v = $version("@look:e:$new->id");
$is('the first saves', 200, $put(["@look:e:$new->id" => $look(['speed05' => ['shown' => false]])], $admin, $v));
$is('the second is told', 409, $put(["@look:e:$new->id" => $look(['speed06' => ['shown' => false]])], $second, $v));
$is('the first one stands', ['speed05'], $see($moved->user, $moved)['hidden']);
$is('all or none', 409, $ask($second, 'PUT', "$plans/books", ['books' => ['@look:g:dayz' => ['version' => 0, 'data' => $look(['speed06' => ['shown' => false]])], '@look' => ['version' => 0, 'data' => $look()]]]));
$is('nothing of it', 0, $version('@look:g:dayz'));

// Undo, and undo of the undo
$is('undo', 200, $ask($admin, 'POST', "$plans/undo", ['versions' => ["@look:e:$new->id" => $version("@look:e:$new->id")]]));
$is('as before', 'entry', $see($moved->user, $moved)['items']['speed05']['place'] ?? null);

// Export, everything gone, import
$ask($admin, 'GET', "$plans/export");
$file = $data;
$was = DB::table('plansx_books')->orderBy('name')->pluck('data', 'name')->all();
DB::table('plansx_books')->delete();
Books::changed();
$is('import reads it', 200, $ask($admin, 'POST', "$plans/import", ['file' => $file]));
$is('nothing is missing', ['eggs' => [], 'extensions' => [], 'servers' => 0], $data['missing']);
$is('and it can be saved', 200, $ask($admin, 'PUT', "$plans/books", ['how' => 'import', 'books' => array_map(fn (array $content): array => ['version' => 0, 'data' => $content], $data['books'])]));
$plain = fn (array $rows): array => array_map(fn (string $row, string $name) => Books::read($row, $name), $rows, array_keys($rows));
$is('the same as before', true, $plain($was) == $plain(DB::table('plansx_books')->orderBy('name')->pluck('data', 'name')->all()));
$file['eggs'][$new->id] = ['uuid' => 'x', 'name' => 'Nobody has this'];
$file['servers'][$moved->id] = 'nobody';
$file['books']['@look:g:chess'] = $file['books']['@look:s:0'] = $file['books']['@look'];
$is('another panel', 200, $ask($admin, 'POST', "$plans/import", ['file' => $file]));
$is('says what it has not', [['Nobody has this'], 1, false, false], [$data['missing']['eggs'], $data['missing']['servers'], isset($data['books']['@look:g:chess']), isset($data['books']["@look:e:$new->id"])]);
// A file of 1.0.0
$first = ['format' => 'byteprint-plans', 'version' => 1, 'eggs' => [77 => ['uuid' => Egg::query()->findOrFail($egg)->uuid, 'name' => 'x']], 'servers' => [], 'books' => ['speed03' => ['plans' => [['id' => 'aaaa', 'name' => 'Old', 'mode' => 'closed', 'eggs' => [77], 'limits' => []]], 'rest' => ['mode' => 'auto', 'limits' => []], 'servers' => []], '@games' => ['games' => [77 => 'dayz']]]];
$is('a file of 1.0.0', 200, $ask($admin, 'POST', "$plans/import", ['file' => $first]));
$is('is saved', 200, $put($data['books']));
$is('and counts', [true, 'dayz'], [in_array('speed03', $see($owner, $server)['closed'], true), $see($owner, $server)['look']['game']]);
$is('junk files', [422, 422, 422], array_map(fn (mixed $junk): int => $ask($admin, 'POST', "$plans/import", ['file' => $junk]), ['x', ['format' => 'byteprint-plans', 'version' => 3, 'books' => []], ['format' => 'byteprint-plans', 'version' => 2]]));
$is('a file with junk inside', 200, $ask($admin, 'POST', "$plans/import", ['file' => ['format' => 'byteprint-plans', 'version' => 2, 'eggs' => [1 => 'x', 2 => null], 'servers' => [3 => []], 'books' => ['@look' => ['items' => 5], '@look:e:2' => [], 'speed01' => ['modes' => 'x', 'plans' => 5, 'servers' => 'x'], 'speed02' => 5]]]));

// An extension is taken away and comes back
DB::table('extensions')->where('identifier', 'speed05')->update(['enabled' => false]);
$app->forgetInstance(Pterodactyl\Services\Extensions\ExtensionRepository::class);
$again = fn (string $code): string => trim((string) shell_exec('php '.escapeshellarg(__DIR__.'/attack-one.php').' '.$code));
$is('without it', 'away kept', $again("$moved->id {$moved->owner_id} speed05"));
$is('its place is saved along', 200, $put(['@look' => $look(['speed05' => ['names' => ['en' => 'Everywhere']], 'speed06' => ['shown' => false]], ['speed05', 'speed06'])]));
DB::table('extensions')->where('identifier', 'speed05')->update(['enabled' => true]);
$is('and back with its name', 'there kept', $again("$moved->id {$moved->owner_id} speed05"));

// An egg and a server are deleted
$is('a place for the egg and the server', [true, true], [$version("@look:e:$new->id") > 0, $version("@look:s:$moved->id") > 0]);
$moved->delete();
$new->delete();
$is('gone with them', [0, 0], [$version("@look:e:$new->id"), $version("@look:s:$moved->id")]);
$is('a change for an egg that is gone is dropped', [200, 0], [$put(["@look:e:$new->id" => $look(['speed05' => ['shown' => false]])]), $version("@look:e:$new->id")]);
$is('the page of Plans', 200, $ask($admin, 'GET', $plans));

// Broken rows lock nobody out
foreach (['no json' => '{{{', 'a list' => '[1,2]', 'a text' => '"x"', 'null' => 'null', 'nothing' => '', 'wrong kinds' => '{"items":{"speed02":"x","speed04":{"names":5,"who":["a"],"shown":0}},"order":{"a":{"b":1}},"plans":7,"rest":[],"servers":3,"modes":{"eggs":7,"games":[1]},"games":4}', 'cut off' => '{"items":{"speed02":{"shown":fal'] as $what => $junk) {
    foreach (['@look', '@look:g:dayz', "@look:e:$egg", "@look:s:$server->id", 'speed04', '@games'] as $name) {
        DB::table('plansx_books')->updateOrInsert(['name' => $name], ['version' => 1, 'data' => $junk]);
    }
    Books::changed();
    $now = $see($owner, $server);
    $is("broken ($what)", [200, 200, false, [], 'integer'], [$ask($owner, 'GET', $page($server, 'speed04')), $ask($admin, 'GET', $plans), in_array('speed04', $now['closed'] ?? ['speed04'], true), $now['hidden'], gettype($now['look']['v'] ?? null)]);
    $is("broken ($what), and mended by saving", 200, $put(['@look' => $look(), "@look:e:$egg" => $look(), 'speed04' => $book()]));
}

// The activity
$events = ActivityLog::query()->where('event', 'like', 'admin:plans.%')->distinct()->pluck('event')->sort()->values()->all();
$is('everything is in the activity', ['admin:plans.games', 'admin:plans.import', 'admin:plans.look', 'admin:plans.open', 'admin:plans.undo'], $events);
$is('by whom', [(int) $admin->id], ActivityLog::query()->where('event', 'like', 'admin:plans.%')->distinct()->pluck('actor_id')->map(fn ($id): int => (int) $id)->all());
$is('a server hears of its own', true, ActivityLog::query()->where('event', 'server:plans.look')->exists());
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
