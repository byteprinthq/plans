<?php

declare(strict_types=1);

namespace Plans;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;

final class AdminController
{
    public function overview(Request $request): JsonResponse
    {
        $language = preg_match('/^[a-z]{2}(-[A-Za-z]{2,4})?$/D', (string) $request->query('lang')) ? (string) $request->query('lang') : 'en';
        $books = Books::all();
        $catalog = Catalog::read();
        $said = $books[Books::GAMES]['data']['games'] ?? [];

        $extensions = [];
        foreach ($catalog as $id => $one) {
            $words = Catalog::words($id, $language);
            $extensions[] = [...$one, 'name' => $words['menu'] ?? $one['name'], 'words' => (object) array_diff_key($words, ['menu' => 0]), 'limits' => (object) $one['limits']];
        }

        $eggs = Egg::query()->with('tags')->withCount('servers')->orderBy('name')->get()->map(function (Egg $egg) use ($said): array {
            $detected = Game::detect($egg);
            $own = $said[$egg->id] ?? null;

            return ['id' => $egg->id, 'name' => $egg->name, 'game' => in_array($own, Game::ALL, true) ? $own : $detected, 'detected' => $detected, 'servers' => (int) $egg->getAttribute('servers_count')];
        })->all();

        $named = [];
        foreach ($books as $book) {
            $named += $book['data']['servers'] ?? [];
        }

        return new JsonResponse([
            'extensions' => $extensions,
            'eggs' => $eggs,
            'games' => Game::ALL,
            'books' => (object) self::shownAll($books),
            'servers' => (object) $this->named(Server::query()->whereIn('id', array_keys($named))->get()),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $sent = $request->input('books');
        abort_unless(is_array($sent) && $sent !== [] && count($sent) <= 100, 422, $this->say('invalid'));
        $catalog = Catalog::read();
        $before = Books::all();
        $eggs = Egg::query()->pluck('name', 'id')->all();
        $books = [];
        foreach ($sent as $name => $book) {
            abort_unless(is_array($book) && is_int($book['version'] ?? null) && is_array($book['data'] ?? null), 422, $this->say('invalid'));
            abort_unless($name === Books::GAMES || isset($catalog[$name]), 422, $this->say('gone_extension', ['name' => (string) $name]));
            $books[$name] = ['version' => $book['version'], 'data' => $name === Books::GAMES ? $this->games($book['data'], $eggs) : $this->plans($catalog[$name], $book['data'], $eggs)];
        }
        try {
            Books::save($books);
        } catch (Conflict) {
            abort(409, $this->say('conflict'));
        }
        $this->log($books, $before);

        return $this->versions(array_keys($books));
    }

    public function undo(Request $request): JsonResponse
    {
        $versions = $request->input('versions');
        abort_unless(is_array($versions) && $versions !== [] && count($versions) <= 100 && array_filter($versions, is_int(...)) === $versions, 422, $this->say('invalid'));
        $before = Books::all();
        try {
            Books::undo($versions);
        } catch (Conflict) {
            abort(409, $this->say('conflict'));
        }
        $this->log(Books::all(), array_intersect_key($before, $versions), array_keys($versions));

        return $this->versions(array_keys($versions));
    }

    public function servers(Request $request): JsonResponse
    {
        $text = trim(mb_substr((string) $request->query('q'), 0, 100));
        $like = '%'.addcslashes($text, '%_\\').'%';
        $found = Server::query()
            ->when($text !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('uuidShort', 'like', $like)->orWhere('id', ctype_digit($text) ? (int) $text : 0)))
            ->orderBy('name')->limit(20)->get();

        return new JsonResponse(['servers' => array_values($this->named($found))]);
    }

    /** Every extension for one server, with the reason: "why does this server not have X". */
    public function look(string $id): JsonResponse
    {
        $server = Server::query()->findOrFail((int) $id);
        $answers = [];
        foreach (array_keys(Plans::state()['catalog']) as $extension) {
            $one = Plans::decide($extension, $server);
            $limits = [];
            foreach (Plans::state()['catalog'][$extension]['limits'] as $key => $limit) {
                $limits[$key] = Catalog::value($limit, $one['stored'][$key] ?? null);
            }
            $answers[] = ['id' => $extension, 'open' => $one['open'], 'reason' => $one['reason'], 'mode' => $one['mode'], 'plan' => $one['plan'], 'limits' => (object) $limits];
        }

        return new JsonResponse(['server' => array_values($this->named(collect([$server])))[0], 'answers' => $answers]);
    }

    /** The whole of it as a file. Eggs and servers go by their uuid, so that another panel can find its own. */
    public function export(): JsonResponse
    {
        $books = array_map(fn (array $book): array => $book['data'], Books::all());
        $servers = [];
        foreach ($books as $book) {
            $servers += $book['servers'] ?? [];
        }

        return new JsonResponse([
            'format' => 'byteprint-plans',
            'version' => 1,
            'eggs' => (object) Egg::query()->get(['id', 'uuid', 'name'])->mapWithKeys(fn (Egg $egg): array => [$egg->id => ['uuid' => $egg->uuid, 'name' => $egg->name]])->all(),
            'servers' => (object) Server::query()->whereIn('id', array_keys($servers))->pluck('uuid', 'id')->all(),
            'books' => (object) $books,
        ]);
    }

    /** Reads such a file against this panel and answers the documents it would make. Saves nothing: that is done by PUT /books after looking. */
    public function import(Request $request): JsonResponse
    {
        $file = $request->input('file');
        abort_unless(is_array($file) && ($file['format'] ?? null) === 'byteprint-plans' && ($file['version'] ?? null) === 1 && is_array($file['books'] ?? null), 422, $this->say('not_a_file'));

        $mine = Egg::query()->get(['id', 'uuid', 'name']);
        $byUuid = $mine->pluck('id', 'uuid')->all();
        $byName = $mine->pluck('id', 'name')->all();
        $eggs = [];
        $missingEggs = [];
        foreach ((array) ($file['eggs'] ?? []) as $old => $egg) {
            $found = $byUuid[(string) ($egg['uuid'] ?? '')] ?? $byName[(string) ($egg['name'] ?? '')] ?? null;
            if ($found === null) {
                $missingEggs[(int) $old] = mb_substr((string) ($egg['name'] ?? ''), 0, 100);
            } else {
                $eggs[(int) $old] = $found;
            }
        }
        $here = Server::query()->whereIn('uuid', array_filter((array) ($file['servers'] ?? []), is_string(...)))->pluck('id', 'uuid')->all();
        $servers = array_map(fn (mixed $uuid): ?int => is_string($uuid) ? ($here[$uuid] ?? null) : null, (array) ($file['servers'] ?? []));

        $catalog = Catalog::read();
        $books = [];
        $missingExtensions = [];
        $used = [];
        $lost = 0;
        foreach ($file['books'] as $name => $data) {
            if (! is_array($data)) {
                continue;
            }
            if ($name === Books::GAMES) {
                $games = [];
                foreach ((array) ($data['games'] ?? []) as $old => $game) {
                    if (isset($eggs[$old]) && in_array($game, Game::ALL, true)) {
                        $games[$eggs[$old]] = $game;
                    }
                }
                $books[$name] = ['games' => (object) $games];

                continue;
            }
            if (! isset($catalog[$name])) {
                $missingExtensions[] = (string) $name;

                continue;
            }
            $plans = [];
            foreach ((array) ($data['plans'] ?? []) as $plan) {
                if (! is_array($plan)) {
                    continue;
                }
                $kept = [];
                foreach ((array) ($plan['eggs'] ?? []) as $old) {
                    if (is_int($old) && isset($eggs[$old])) {
                        $kept[] = $eggs[$old];
                    } elseif (is_int($old) && isset($missingEggs[$old])) {
                        $used[$old] = $missingEggs[$old];
                    }
                }
                $plans[] = ['id' => $plan['id'] ?? '', 'name' => $plan['name'] ?? '', 'mode' => $plan['mode'] ?? 'auto', 'eggs' => array_values(array_unique($kept)), 'limits' => (object) ($plan['limits'] ?? [])];
            }
            $exceptions = [];
            foreach ((array) ($data['servers'] ?? []) as $old => $one) {
                if (isset($servers[$old])) {
                    $exceptions[$servers[$old]] = $one;
                } else {
                    $lost++;
                }
            }
            $books[$name] = ['plans' => $plans, 'rest' => (array) ($data['rest'] ?? []) + ['mode' => 'auto'], 'servers' => (object) $exceptions];
        }

        return new JsonResponse([
            'books' => (object) $books,
            'missing' => ['eggs' => array_values($used), 'extensions' => $missingExtensions, 'servers' => $lost],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $eggs
     * @return array<string, mixed>
     */
    private function games(array $data, array $eggs): array
    {
        $games = [];
        foreach ((array) ($data['games'] ?? []) as $egg => $game) {
            abort_unless(in_array($game, Game::ALL, true), 422, $this->say('invalid'));
            if (isset($eggs[$egg])) {
                $games[$egg] = $game;
            }
        }

        return ['games' => (object) $games];
    }

    /**
     * One extension's document, checked. Eggs and servers that are gone by now are dropped without a word.
     *
     * @param  array<string, mixed>  $extension
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $eggs
     * @return array<string, mixed>
     */
    private function plans(array $extension, array $data, array $eggs): array
    {
        $plans = $data['plans'] ?? [];
        abort_unless(is_array($plans) && count($plans) <= 200, 422, $this->say('invalid'));
        $out = [];
        $ids = [];
        $names = [];
        $taken = [];
        foreach ($plans as $plan) {
            abort_unless(is_array($plan) && is_array($plan['eggs'] ?? []), 422, $this->say('invalid'));
            $id = $plan['id'] ?? '';
            $name = is_string($plan['name'] ?? null) ? trim($plan['name']) : '';
            abort_unless(is_string($id) && preg_match('/^[a-z0-9]{1,16}$/D', $id) && ! isset($ids[$id]), 422, $this->say('invalid'));
            abort_unless($name !== '' && mb_strlen($name) <= 60 && ! preg_match('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $name), 422, $this->say('name'));
            abort_if(isset($names[mb_strtolower($name)]), 422, $this->say('same_name', ['name' => $name]));
            $ids[$id] = $names[mb_strtolower($name)] = true;
            $mine = [];
            foreach ($plan['eggs'] ?? [] as $egg) {
                abort_unless(is_int($egg), 422, $this->say('invalid'));
                if (! isset($eggs[$egg]) || in_array($egg, $mine, true)) {
                    continue;
                }
                abort_if(isset($taken[$egg]), 422, $this->say('twice', ['egg' => $eggs[$egg], 'plan' => $taken[$egg] ?? '']));
                $taken[$egg] = $name;
                $mine[] = $egg;
            }
            $out[] = ['id' => $id, 'name' => $name, 'mode' => $this->mode($plan), 'eggs' => $mine, 'limits' => (object) $this->limits($extension, $plan['limits'] ?? [])];
        }

        $rest = is_array($data['rest'] ?? null) ? $data['rest'] : [];
        $sent = $data['servers'] ?? [];
        abort_unless(is_array($sent) && count($sent) <= 1000, 422, $this->say('invalid'));
        $exist = Server::query()->whereIn('id', array_keys($sent))->pluck('id')->flip()->all();
        $servers = [];
        foreach (array_intersect_key($sent, $exist) as $server => $one) {
            abort_unless(is_array($one), 422, $this->say('invalid'));
            $servers[$server] = ['mode' => $this->mode($one), 'limits' => (object) $this->limits($extension, $one['limits'] ?? [])];
        }

        return ['plans' => $out, 'rest' => ['mode' => $this->mode($rest), 'limits' => (object) $this->limits($extension, $rest['limits'] ?? [])], 'servers' => (object) $servers];
    }

    /** @param  array<string, mixed>  $level */
    private function mode(array $level): string
    {
        $mode = $level['mode'] ?? 'auto';
        abort_unless(in_array($mode, Plans::MODES, true), 422, $this->say('invalid'));

        return $mode;
    }

    /**
     * @param  array<string, mixed>  $extension
     * @return array<string, mixed>
     */
    private function limits(array $extension, mixed $sent): array
    {
        abort_unless(is_array($sent), 422, $this->say('invalid'));
        $limits = [];
        foreach (array_intersect_key($sent, $extension['limits']) as $key => $value) {
            $limit = $extension['limits'][$key];
            $words = Catalog::words($extension['id'], app()->getLocale());
            abort_unless(Catalog::valid($limit, $value), 422, $limit['type'] === 'number'
                ? $this->say('range', ['name' => $words[$key] ?? $key, 'min' => $limit['min'], 'max' => $limit['max']])
                : $this->say('invalid'));
            $limits[$key] = $limit['type'] === 'choices' ? array_values(array_intersect($limit['of'], $value)) : $value;
        }

        return $limits;
    }

    /** An exception is about one server: its people see in the activity that it changed. */
    private function log(array $books, array $before, ?array $names = null): void
    {
        $changed = [];
        foreach ($names ?? array_keys($books) as $name) {
            $now = json_decode((string) json_encode($books[$name]['data'] ?? []), true)['servers'] ?? [];
            $then = $before[$name]['data']['servers'] ?? [];
            foreach (array_keys($now + $then) as $server) {
                if (($now[$server] ?? null) != ($then[$server] ?? null)) {
                    $changed[$server] = true;
                }
            }
        }
        foreach (Server::query()->whereIn('id', array_keys($changed))->get() as $server) {
            Activity::event('server:plans.changed')->subject($server)->log();
        }
    }

    /** @param  list<string>  $names */
    private function versions(array $names): JsonResponse
    {
        return new JsonResponse(['books' => (object) self::shownAll(array_intersect_key(Books::all(), array_flip($names)))]);
    }

    private static function shownAll(array $books): array
    {
        $catalog = Plans::state()['catalog'];
        foreach ($books as $name => $book) {
            $books[$name] = self::shown($book, $catalog[$name]['limits'] ?? null);
        }

        return $books;
    }

    /**
     * As the browser wants it: maps stay maps even when empty. Limits as they count today: the page sends whole books back,
     * and a number that an update of the extension no longer allows would stop everything from being saved.
     */
    private static function shown(array $book, ?array $limits): array
    {
        $data = $book['data'];
        $fit = fn (mixed $stored): object => (object) ($limits === null ? (array) $stored : Catalog::fit($limits, (array) $stored));
        foreach (['games', 'servers'] as $map) {
            if (isset($data[$map])) {
                $data[$map] = (object) $data[$map];
            }
        }
        if (isset($data['plans'])) {
            $data['plans'] = array_map(fn (array $plan): array => [...$plan, 'limits' => $fit($plan['limits'] ?? [])], $data['plans']);
        }
        if (isset($data['rest'])) {
            $data['rest']['limits'] = $fit($data['rest']['limits'] ?? []);
        }
        if (isset($data['servers'])) {
            $data['servers'] = (object) array_map(fn (array $one): array => [...$one, 'limits' => $fit($one['limits'] ?? [])], (array) $data['servers']);
        }

        return [...$book, 'data' => (object) $data];
    }

    private function named(iterable $servers): array
    {
        $out = [];
        foreach ($servers as $server) {
            $out[$server->id] = ['id' => $server->id, 'name' => $server->name, 'egg' => $server->egg_id, 'owner' => $server->user?->username];
        }

        return $out;
    }

    private function say(string $key, array $values = []): string
    {
        return trans('ext-plans::ui.error_'.$key, $values);
    }
}
