<?php

declare(strict_types=1);

namespace Plans;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;

/** Everything the owner decided as one file, and such a file read against another panel. */
final class TransferController
{
    /** The whole of it as a file. Eggs and servers go by their uuid, so that another panel can find its own. */
    public function export(): JsonResponse
    {
        $books = array_map(fn (array $book): array => $book['data'], Books::all());
        $servers = [];
        foreach ($books as $book) {
            $servers += $book['servers'] ?? [];
        }
        foreach (array_keys($books) as $name) {
            [$level, $id] = Looks::about((string) $name) ?? ['', ''];
            if ($level === 's') {
                $servers[(int) $id] = true;
            }
        }

        return new JsonResponse([
            'format' => 'byteprint-plans',
            'version' => 2,
            'eggs' => (object) Egg::query()->get(['id', 'uuid', 'name'])->mapWithKeys(fn (Egg $egg): array => [$egg->id => ['uuid' => $egg->uuid, 'name' => $egg->name]])->all(),
            'servers' => (object) Server::query()->whereIn('id', array_keys($servers))->pluck('uuid', 'id')->all(),
            'books' => (object) array_map(static fn (array $book): object => (object) $book, $books),
        ]);
    }

    /** Reads such a file against this panel and answers the documents it would make. Saves nothing: that is done by PUT /books after looking. */
    public function import(Request $request): JsonResponse
    {
        $file = $request->input('file');
        abort_unless(is_array($file) && ($file['format'] ?? null) === 'byteprint-plans' && in_array($file['version'] ?? null, [1, 2], true) && is_array($file['books'] ?? null), 422, $this->say('not_a_file'));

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
        $lost = [];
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
            if (str_starts_with((string) $name, Looks::EVERYWHERE)) {
                [$level, $old] = Looks::about((string) $name) ?? [null, ''];
                $new = match ($level) {
                    'e' => $eggs[(int) $old] ?? null,
                    's' => $servers[(int) $old] ?? null,
                    default => $old,
                };
                if ($new !== null && $level !== null) {
                    $look = Looks::clean($data);
                    $books[$level === 'e' || $level === 's' ? "@look:$level:$new" : $name] = ['items' => (object) ($look['items'] ?? []), 'order' => $look['order'] ?? []];
                } elseif ($level === 'e' && isset($missingEggs[(int) $old])) {
                    $used[$old] = $missingEggs[(int) $old];
                } elseif ($level === 's') {
                    $lost[$old] = true;
                }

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
                    $lost[$old] = true;
                }
            }
            $modes = [];
            foreach ((array) ($data['modes']['eggs'] ?? []) as $old => $mode) {
                if (isset($eggs[$old])) {
                    $modes[$eggs[$old]] = $mode;
                } elseif (isset($missingEggs[$old])) {
                    $used[$old] = $missingEggs[$old];
                }
            }
            $books[$name] = ['modes' => ['eggs' => (object) $modes, 'games' => (object) ($data['modes']['games'] ?? [])], 'plans' => $plans, 'rest' => (array) ($data['rest'] ?? []) + ['mode' => 'auto'], 'servers' => (object) $exceptions];
        }

        return new JsonResponse([
            'books' => (object) $books,
            'missing' => ['eggs' => array_values($used), 'extensions' => $missingExtensions, 'servers' => count($lost)],
        ]);
    }

    private function say(string $key, array $values = []): string
    {
        return trans('ext-plans::ui.error_'.$key, $values);
    }
}
