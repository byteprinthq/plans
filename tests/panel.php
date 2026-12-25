<?php

// Inside a test panel with Plans and the stand-in (tests/dummy.sh): every route as administrator, owner, subuser, stranger and guest,
// wrong input, two people saving at once, an egg deleted, stored values broken. Puts back what it changed. php panel.php
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Plans\Books;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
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
        echo "WRONG $what: wanted ", json_encode($want), ', got ', json_encode($got), "\n";
    }
};
$data = [];
$ask = function (?User $user, string $method, string $path, array $body = []) use ($app, $kernel, &$data): int {
    $app->forgetScopedInstances();
    $request = Request::create($path, $method, $method === 'GET' ? $body : [], server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $method === 'GET' ? null : json_encode($body));
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    if ($user) {
        $app['auth']->guard('web')->setUser($user->fresh());
    }
    $response = $kernel->handle($request);
    $data = json_decode((string) $response->getContent(), true) ?? [];
    if ($response->getStatusCode() === 500) {
        echo substr((string) $response->getContent(), 0, 600), "\n";
    }

    return $response->getStatusCode();
};

$admin = User::query()->where('root_admin', true)->orderBy('id')->firstOrFail();
$person = function (string $name): User {
    User::query()->where('username', $name)->delete();

    return User::query()->forceCreate(['uuid' => (string) Illuminate\Support\Str::uuid(), 'username' => $name, 'email' => "$name@example.test", 'password' => Illuminate\Support\Facades\Hash::make(bin2hex(random_bytes(16))), 'root_admin' => false, 'language' => 'en']);
};
$sub = $person('plans-sub');
$stranger = $person('plans-stranger');
$owner = $person('plans-owner');
// Eggs and servers of its own; the rows only, no node hears of them.
$template = Server::query()->with('egg')->firstOrFail();
$own = [];
$make = function (string $name, User $user) use ($template, &$own): Server {
    $uuid = (string) Illuminate\Support\Str::uuid();
    $egg = $template->egg->replicate(['uuid'])->forceFill(['uuid' => $uuid, 'name' => $name.' egg']);
    $egg->saveQuietly();
    $place = DB::table('allocations')->insertGetId(['node_id' => $template->node_id, 'ip' => '192.0.2.1', 'port' => 40000 + random_int(0, 9999)]);
    $server = $template->replicate(['uuid', 'uuidShort'])->forceFill(['uuid' => $uuid, 'uuidShort' => substr($uuid, 0, 8), 'external_id' => null, 'name' => $name, 'status' => null, 'owner_id' => $user->id, 'egg_id' => $egg->id, 'allocation_id' => $place]);
    $server->unsetRelations()->saveQuietly();
    $own[] = [$server->id, $egg->id, $place];

    return $server->fresh();
};
$lobby = $make('Planslobby', $owner);
$survival = $make('Planssurvival', $admin);
Subuser::withoutEvents(fn () => Subuser::query()->forceCreate(['user_id' => $sub->id, 'server_id' => $lobby->id, 'permissions' => ['websocket.connect']]));

// Only what is about the stand-in and the games of these two eggs: what others decided on this panel stays as it is.
$mine = ['plansdummy', '@games'];
$kept = DB::table('plansx_books')->whereIn('name', $mine)->get()->map(fn ($row) => (array) $row)->all();
DB::table('plansx_books')->whereIn('name', $mine)->delete();
Books::changed();

$games = json_decode((string) (collect($kept)->firstWhere('name', '@games')['data'] ?? '{}'), true)['games'] ?? [];
$admins = '/api/admin/extensions/plans';
$here = fn (Server $s) => "/api/client/servers/{$s->uuid}/extensions/plans/here";
$dummy = fn (Server $s) => "/api/client/servers/{$s->uuid}/extensions/plansdummy";
$version = fn (string $name) => (int) (DB::table('plansx_books')->where('name', $name)->value('version') ?? 0);
$put = function (string $name, array $content, ?int $v = null, ?User $as = null) use ($ask, $admins, $version, $admin) {
    return $ask($as ?? $admin, 'PUT', "$admins/books", ['books' => [$name => ['version' => $v ?? $version($name), 'data' => $content]]]);
};
$plan = fn (array $eggs, string $mode = 'auto', array $limits = [], string $name = 'One', string $id = 'aaaa') => ['id' => $id, 'name' => $name, 'mode' => $mode, 'eggs' => $eggs, 'limits' => (object) $limits];
$book = fn (array $plans = [], array $rest = [], array $servers = []) => ['plans' => $plans, 'rest' => $rest + ['mode' => 'auto'], 'servers' => (object) $servers];
$egg = $lobby->egg_id;

try {
    $is('the stand-in is installed', true, app(Pterodactyl\Services\Extensions\ExtensionRepository::class)->enabled()->has('plansdummy'));
    // The egg of the test servers is not recognised by itself or is: say what it is.
    $is('set the game', 200, $put('@games', ['games' => [$egg => 'minecraft-java', $survival->egg_id => 'minecraft-java'] + $games]));

    // here, and the page routes of another extension
    foreach (['administrator' => [$admin, 200], 'owner' => [$owner, 200], 'subuser' => [$sub, 200], 'stranger' => [$stranger, 404], 'guest' => [null, 401]] as $who => [$user, $want]) {
        $is("here as $who", $want, $ask($user, 'GET', $here($lobby)));
        $is("open page as $who", $want, $ask($user, 'GET', $dummy($lobby)));
    }
    $ask($owner, 'GET', $here($lobby));
    $is('nothing closed for the dummy', false, in_array('plansdummy', $data['closed'], true));
    $ask($owner, 'GET', $dummy($lobby));
    $is('defaults without plans', [true, 1, 0, ['plugins', 'mods', 'modpacks'], true, 7], [$data['open'], $data['names'], $data['upload'], $data['kinds'], $data['wake'], $data['undeclared']]);

    $is('close all', 200, $put('plansdummy', $book([], ['mode' => 'closed'])));
    foreach (['administrator' => [$admin, 403], 'owner' => [$owner, 403], 'subuser' => [$sub, 403], 'stranger' => [$stranger, 404], 'guest' => [null, 401]] as $who => [$user, $want]) {
        $is("closed page as $who", $want, $ask($user, 'GET', $dummy($lobby)));
        $is("closed POST as $who", $want, $ask($user, 'POST', $dummy($lobby)));
    }
    $ask($admin, 'GET', $dummy($lobby));
    $is('a sentence, not a key', 'This is not available for this server.', $data['errors'][0]['detail'] ?? null);
    $ask($owner, 'GET', $here($lobby));
    $is('here names it', true, in_array('plansdummy', $data['closed'], true));
    $is('Plans itself stays open', 200, $ask($owner, 'GET', $here($lobby)));
    $put('plans', $book([], ['mode' => 'closed']));
    $is('Plans cannot be closed', 200, $ask($owner, 'GET', $here($lobby)));

    // limits of a plan, then of an exception
    $is('plan with limits', 200, $put('plansdummy', $book([$plan([$egg], 'auto', ['names' => 3, 'upload' => 50, 'kinds' => ['mods'], 'wake' => false])])));
    $ask($owner, 'GET', $dummy($lobby));
    $is('limits of the plan', [3, 50, ['mods'], false], [$data['names'], $data['upload'], $data['kinds'], $data['wake']]);
    $is('exception', 200, $put('plansdummy', $book([$plan([$egg], 'auto', ['names' => 3])], [], [$lobby->id => ['mode' => 'auto', 'limits' => ['names' => 9]]])));
    $ask($owner, 'GET', $dummy($lobby));
    $is('limits of the exception', [9, 0], [$data['names'], $data['upload']]);
    $ask($owner, 'GET', $dummy($survival));
    $is('a server of another owner is none of theirs', 404, $ask($owner, 'GET', $dummy($survival)));
    $is('the activity of the server says it', true, ActivityLog::query()->where('event', 'server:plans.changed')->whereHas('subjects', fn ($q) => $q->where('subject_id', $lobby->id))->exists());
    $answer = Plans\Plans::decide('plansdummy', $lobby->fresh());
    $is('decided by the exception', ['exception', true, 9], [$answer['reason'], $answer['open'], $answer['stored']['names']]);

    // every admin route, everybody
    $routes = [['GET', $admins, []], ['PUT', "$admins/books", ['books' => []]], ['POST', "$admins/undo", ['versions' => []]], ['GET', "$admins/servers", []], ['GET', "$admins/export", []], ['POST', "$admins/import", []]];
    foreach ($routes as [$method, $path, $body]) {
        foreach (['owner' => [$owner, 403], 'subuser' => [$sub, 403], 'stranger' => [$stranger, 403], 'guest' => [null, 401]] as $who => [$user, $want]) {
            $is("$method $path as $who", $want, $ask($user, $method, $path, $body));
        }
        $got = $ask($admin, $method, $path, $body);
        $is("$method $path as administrator answers", true, $got === 200 || $got === 422);
    }
    $ask($admin, 'GET', "$admins/servers", ['q' => '%']);
    $is('a percent sign is a percent sign', 0, count($data['servers']));
    $ask($admin, 'GET', "$admins/servers", ['q' => 'Planslob']);
    $is('server search', 'Planslobby', $data['servers'][0]['name'] ?? null);
    // Every name in the table is the one of the entry in the menu, also where an extension has a word for each of its pages.
    foreach (['en', 'ar'] as $lang) {
        $ask($admin, 'GET', $admins, ['lang' => $lang]);
        foreach ($app->make(Pterodactyl\Services\Extensions\ExtensionRepository::class)->enabled() as $id => $manifest) {
            $page = collect($manifest->screens)->first(fn ($screen) => ($screen['area'] ?? '') === 'server' && isset($screen['nav']));
            $here = collect($data['extensions'])->firstWhere('id', $id);
            if ($page !== null && $here !== null) {
                $words = is_file($file = $manifest->path('resources', 'lang', $lang, 'ui.php')) ? (require $file)['menu'] ?? null : null;
                if (is_array($words) && ! isset($words[$page['id']])) {
                    continue; // No word for this page in this extension: the menu then shows the English one.
                }
                $is("name of $id in $lang", (is_array($words) ? $words[$page['id']] : $words) ?? $page['nav']['label'], $here['name']);
            }
        }
    }
    $one = collect($data['extensions'])->firstWhere('id', 'plansdummy');
    $is('words of the stand-in', true, isset($one['words']['names']) && $one['declares'] && $one['games'] === ['minecraft-java']);
    $is('words of no language', 200, $ask($admin, 'GET', $admins, ['lang' => '../../etc']));

    // wrong input
    $before = DB::table('plansx_books')->get()->toJson();
    $bad = [
        'egg twice' => $book([$plan([$egg]), $plan([$egg], 'auto', [], 'Two', 'bbbb')]),
        'same name' => $book([$plan([], 'auto', [], 'A'), $plan([], 'auto', [], 'a', 'bbbb')]),
        'no name' => $book([$plan([], 'auto', [], '  ')]),
        'long name' => $book([$plan([], 'auto', [], str_repeat('x', 61))]),
        'name with a direction sign' => $book([$plan([], 'auto', [], "a\u{202E}b")]),
        'same id' => $book([$plan([]), $plan([], 'auto', [], 'Two')]),
        'bad mode' => $book([$plan([], 'maybe')]),
        'bad rest mode' => $book([], ['mode' => 'x']),
        'number too big' => $book([$plan([], 'auto', ['names' => 101])]),
        'number as text' => $book([$plan([], 'auto', ['names' => '3'])]),
        'number below' => $book([], ['limits' => ['names' => -1]]),
        'unknown choice' => $book([$plan([], 'auto', ['kinds' => ['x']])]),
        'switch as text' => $book([$plan([], 'auto', ['wake' => 'yes'])]),
        'eggs not a list' => ['plans' => [['id' => 'a', 'name' => 'a', 'mode' => 'auto', 'eggs' => 'x']]],
        'egg as text' => $book([$plan(['1'])]),
        'plans not a list' => ['plans' => 'x'],
        'too many plans' => $book(array_map(fn ($n) => $plan([], 'auto', [], "p$n", "p$n"), range(1, 201))),
    ];
    foreach ($bad as $what => $content) {
        $is("refused: $what", 422, $put('plansdummy', $content));
        $is("$what says a sentence", false, str_starts_with((string) ($data['errors'][0]['detail'] ?? 'ext-'), 'ext-'));
    }
    $is('unknown extension', 422, $put('nothing', $book()));
    $is('unknown game', 422, $put('@games', ['games' => [$egg => 'chess']]));
    $is('no books', 422, $ask($admin, 'PUT', "$admins/books", []));
    $is('nothing of it was written', $before, DB::table('plansx_books')->get()->toJson());
    $put('plansdummy', $book([$plan([$egg], 'auto', ['names' => 3, 'unheard' => 5])]));
    $is('an unknown limit is not kept', false, str_contains((string) DB::table('plansx_books')->where('name', 'plansdummy')->value('data'), 'unheard'));

    // two people at once
    $v = $version('plansdummy');
    $is('the first saves', 200, $put('plansdummy', $book([$plan([$egg], 'auto', ['names' => 4])]), $v));
    $is('the second is told', 409, $put('plansdummy', $book([$plan([$egg], 'auto', ['names' => 5], 'Other', 'cccc')]), $v));
    $ask($owner, 'GET', $dummy($lobby));
    $is('the first one stands', 4, $data['names']);
    $is('both new at once', 409, $put('@games', ['games' => (object) []], 0));
    $v = $version('plansdummy');
    $is('all or none', 409, $ask($admin, 'PUT', "$admins/books", ['books' => ['plansdummy' => ['version' => $v, 'data' => $book()], '@games' => ['version' => 0, 'data' => ['games' => (object) []]]]]));
    $is('and the first of them was not written', $v, $version('plansdummy'));

    // undo and back again
    $is('undo', 200, $ask($admin, 'POST', "$admins/undo", ['versions' => ['plansdummy' => $v]]));
    $ask($owner, 'GET', $dummy($lobby));
    $is('as before', 3, $data['names']);
    $is('undo of an old version', 409, $ask($admin, 'POST', "$admins/undo", ['versions' => ['plansdummy' => $v]]));
    $ask($admin, 'POST', "$admins/undo", ['versions' => ['plansdummy' => $version('plansdummy')]]);
    $ask($owner, 'GET', $dummy($lobby));
    $is('undo of the undo', 4, $data['names']);

    // an egg of a plan is deleted
    $gone = Egg::query()->findOrFail($egg)->replicate(['uuid']);
    $gone->name = 'Plans test egg';
    $gone->uuid = (string) Illuminate\Support\Str::uuid();
    $gone->save();
    $put('plansdummy', $book([$plan([$egg, $gone->id], 'auto', ['names' => 4])]));
    $gone->delete();
    $is('overview after the egg is gone', 200, $ask($admin, 'GET', $admins));
    $ask($owner, 'GET', $dummy($lobby));
    $is('the plan still holds', 4, $data['names']);
    $is('saved again with the gone egg', 200, $put('plansdummy', $book([$plan([$egg, $gone->id], 'auto', ['names' => 4])])));
    $is('it is dropped', false, str_contains((string) DB::table('plansx_books')->where('name', 'plansdummy')->value('data'), (string) $gone->id.']'));

    // export and import
    $ask($admin, 'GET', "$admins/export");
    $file = $data;
    $is('export', 'byteprint-plans', $file['format']);
    $is('import', 200, $ask($admin, 'POST', "$admins/import", ['file' => $file]));
    $is('import finds the egg', [$egg], $data['books']['plansdummy']['plans'][0]['eggs']);
    $file['eggs'][$egg] = ['uuid' => 'x', 'name' => 'Nobody has this'];
    $file['books']['otherthing'] = [];
    $ask($admin, 'POST', "$admins/import", ['file' => $file]);
    $is('import says what is missing', [['Nobody has this'], ['otherthing'], []], [$data['missing']['eggs'], $data['missing']['extensions'], $data['books']['plansdummy']['plans'][0]['eggs']]);
    $is('not our file', 422, $ask($admin, 'POST', "$admins/import", ['file' => ['format' => 'x']]));

    // broken stored values
    foreach (['not json' => '{{{', 'a list' => '[1,2]', 'a text' => '"x"', 'wrong kinds' => json_encode(['plans' => [['eggs' => [$egg], 'mode' => 5, 'limits' => ['names' => 'many', 'upload' => -4, 'kinds' => 'mods', 'wake' => 'off']]]]), 'junk' => json_encode(['plans' => 'x', 'servers' => 5, 'rest' => 'y'])] as $what => $junk) {
        DB::table('plansx_books')->where('name', 'plansdummy')->update(['data' => $junk]);
        Books::changed();
        $is("broken ($what): page answers", 200, $ask($owner, 'GET', $dummy($lobby)));
        $is("broken ($what): defaults", [true, 1, 0, ['plugins', 'mods', 'modpacks'], true], [$data['open'] ?? null, $data['names'] ?? null, $data['upload'] ?? null, $data['kinds'] ?? null, $data['wake'] ?? null]);
        $is("broken ($what): overview", 200, $ask($admin, 'GET', $admins));
    }
} finally {
    DB::table('plansx_books')->whereIn('name', $mine)->delete();
    foreach ($kept as $row) {
        DB::table('plansx_books')->insert($row);
    }
    Books::changed();
    Subuser::query()->where('user_id', $sub->id)->delete();
    foreach ($own as [$server, $egg, $place]) {
        DB::table('plansx_books')->whereIn('name', ["@look:s:$server", "@look:e:$egg"])->delete();
        DB::table('servers')->where('id', $server)->delete();
        DB::table('allocations')->where('id', $place)->delete();
        DB::table('eggs')->where('id', $egg)->delete();
    }
    $owner->delete();
    $sub->delete();
    $stranger->delete();
}
echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
