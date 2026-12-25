<?php

declare(strict_types=1);

namespace Plans;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        foreach ($books as $name => $book) {
            $named += $book['data']['servers'] ?? [];
            [$level, $id] = Looks::about((string) $name) ?? ['', ''];
            if ($level === 's') {
                $named[(int) $id] = true;
            }
        }

        return new JsonResponse([
            'extensions' => $extensions,
            'eggs' => $eggs,
            'games' => Game::ALL,
            'theme' => Catalog::theme(),
            'books' => (object) self::shownAll($books),
            'servers' => (object) $this->named(Server::query()->whereIn('id', array_keys($named))->with('user')->get()),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $sent = $request->input('books');
        abort_unless(is_array($sent) && $sent !== [] && count($sent) <= 500, 422, $this->say('invalid'));
        $catalog = Catalog::read();
        $before = Books::all();
        $eggs = Egg::query()->pluck('name', 'id')->all();
        $books = [];
        foreach ($sent as $name => $book) {
            abort_unless(is_array($book) && is_int($book['version'] ?? null) && is_array($book['data'] ?? null), 422, $this->say('invalid'));
            abort_unless($name === Books::GAMES || isset($catalog[$name]) || Looks::about((string) $name) !== null, 422, $this->say('gone_extension', ['name' => (string) $name]));
            [$level, $id] = Looks::about((string) $name) ?? [null, ''];
            // Gone by now, like an egg inside a plan: dropped without a word.
            if ($level === 'e' && ! isset($eggs[$id]) || $level === 's' && ! Server::query()->whereKey((int) $id)->exists()) {
                continue;
            }
            $books[$name] = ['version' => $book['version'], 'data' => match (true) {
                $level !== null => Check::look($book['data']),
                $name === Books::GAMES => Check::games($book['data'], $eggs),
                default => Check::plans($catalog[$name], $book['data'], $eggs),
            }];
        }
        try {
            Books::save($books);
        } catch (Conflict) {
            abort(409, $this->say('conflict'));
        }
        Diary::write($books, $before, $request->input('how') === 'import' ? 'import' : 'change');

        return $this->versions(array_keys($books));
    }

    public function undo(Request $request): JsonResponse
    {
        $versions = $request->input('versions');
        abort_unless(is_array($versions) && $versions !== [] && count($versions) <= 500 && array_filter($versions, is_int(...)) === $versions, 422, $this->say('invalid'));
        $before = Books::all();
        try {
            Books::undo($versions);
        } catch (Conflict) {
            abort(409, $this->say('conflict'));
        }
        Diary::write(array_intersect_key(Books::all(), $versions), $before, 'undo');

        return $this->versions(array_keys($versions));
    }

    public function servers(Request $request): JsonResponse
    {
        $text = trim(mb_substr((string) $request->query('q'), 0, 100));
        $like = '%'.addcslashes($text, '%_\\').'%';
        $found = Server::query()
            ->when($text !== '', fn ($query) => $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('uuidShort', 'like', $like)->orWhere('id', ctype_digit($text) ? (int) $text : 0)))
            ->with('user')->orderBy('name')->limit(20)->get();

        return new JsonResponse(['servers' => array_values($this->named($found))]);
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
        if (isset($data['items'])) {
            $data['items'] = (object) array_map(static fn (array $one): object => (object) (isset($one['names']) ? [...$one, 'names' => (object) $one['names']] : $one), $data['items']);
        }
        if (isset($data['modes'])) {
            $data['modes'] = (object) array_map(static fn (array $of): object => (object) $of, $data['modes']);
        }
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
