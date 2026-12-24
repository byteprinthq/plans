<?php

declare(strict_types=1);

namespace Plans;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/**
 * The decision for one extension and one server: an exception for this server, else the plan with its egg, else "all other eggs".
 * Everything it needs is read once and kept until something changes.
 */
final class Plans
{
    public const array MODES = ['auto', 'open', 'closed'];

    private static ?array $memory = null;

    private static string $memoryKey = '';

    public static function open(string $extension, Server $server): bool
    {
        return self::decide($extension, $server)['open'];
    }

    /** Always a valid value of plans.json; null only when the extension declares no such limit. */
    public static function limit(string $extension, Server $server, string $key): mixed
    {
        $limit = self::state()['catalog'][$extension]['limits'][$key] ?? null;

        return $limit === null ? null : Catalog::value($limit, self::decide($extension, $server)['stored'][$key] ?? null);
    }

    /**
     * @return array{open: bool, reason: string, plan: ?string, mode: string, game: string, stored: array<string, mixed>}
     *             reason: exception, plan, rest, unfit, unknown (the egg's game is not recognised), outside (nothing to decide)
     */
    public static function decide(string $extension, Server $server): array
    {
        $state = self::state();
        $known = $state['catalog'][$extension] ?? null;
        $game = self::game($state, $server);
        if ($known === null) {
            return ['open' => true, 'reason' => 'outside', 'plan' => null, 'mode' => 'auto', 'game' => $game, 'stored' => []];
        }

        $book = $state['books'][$extension] ?? [];

        return self::choose($book, $known['games'], $game, (int) $server->egg_id, self::meant($state, [$book], $server));
    }

    /**
     * Whose exceptions count. A part that Splitter made out of a server has those of that server, unless it has one of its own:
     * splitting a server must not open what was closed on it.
     *
     * @param  list<array<string, mixed>>  $books
     * @return list<int> the server itself, then the one it was made from
     */
    private static function meant(array $state, array $books, Server $server): array
    {
        $ids = [(int) $server->id];
        if (($state['parts'] ?? false) && array_filter($books, fn (array $book): bool => ($book['servers'] ?? []) !== [])) {
            $main = DB::table('splitter_parts')->join('splitter_families', 'splitter_families.id', '=', 'splitter_parts.family_id')
                ->where('splitter_parts.server_id', $server->id)->value('splitter_families.server_id');
            $main === null || $ids[] = (int) $main;
        }

        return $ids;
    }

    /**
     * @param  list<string>|string  $games
     * @param  int|list<int>  $server  the first of them with an exception counts
     */
    public static function choose(array $book, array|string $games, string $game, int $egg, int|array $server): array
    {
        $exception = null;
        foreach ((array) $server as $one) {
            $exception ??= $book['servers'][$one] ?? null;
        }
        $plan = null;
        foreach ((array) ($book['plans'] ?? []) as $one) {
            if (is_array($one) && in_array($egg, (array) ($one['eggs'] ?? []), true)) {
                $plan = $one;
                break;
            }
        }
        $chosen = is_array($exception) ? $exception : ($plan ?? (is_array($book['rest'] ?? null) ? $book['rest'] : []));
        $reason = is_array($exception) ? 'exception' : ($plan !== null ? 'plan' : 'rest');
        $mode = in_array($chosen['mode'] ?? null, self::MODES, true) ? $chosen['mode'] : 'auto';
        $open = $mode === 'open';
        if ($mode === 'auto') {
            $open = $games === 'all' || in_array($game, $games, true);
            if (! $open) {
                $reason = $game === 'other' ? 'unknown' : 'unfit';
            }
        }

        return [
            'open' => $open, 'reason' => $reason, 'mode' => $mode, 'game' => $game,
            'plan' => ! is_array($exception) && $plan !== null ? (string) ($plan['name'] ?? '') : null,
            'stored' => is_array($chosen['limits'] ?? null) ? $chosen['limits'] : [],
        ];
    }

    /** @return list<string> the ids that are closed on this server */
    public static function closed(Server $server): array
    {
        // Read once for all of them: asking for each would fetch the change counter again every time.
        $state = self::state();
        $egg = (int) $server->egg_id;
        $game = self::game($state, $server);
        $meant = self::meant($state, array_values(array_intersect_key($state['books'], $state['catalog'])), $server);
        $closed = [];
        foreach ($state['catalog'] as $id => $known) {
            if (! self::choose($state['books'][$id] ?? [], $known['games'], $game, $egg, $meant)['open']) {
                $closed[] = (string) $id;
            }
        }

        return $closed;
    }

    /** An egg newer than what is remembered is looked at itself: not known yet is not the same as unknown, which closes. */
    private static function game(array $state, Server $server): string
    {
        return $state['games'][$server->egg_id] ?? ($server->egg === null ? 'other' : Game::detect($server->egg));
    }

    /**
     * Catalog, books and the game of every egg.
     *
     * @return array{catalog: array<string, array<string, mixed>>, books: array<string, array<string, mixed>>, games: array<int, string>}
     */
    public static function state(): array
    {
        $enabled = app(ExtensionRepository::class)->enabled()->map(fn ($manifest): string => $manifest->version)->all();
        $key = 'plansx:state:'.md5(Cache::get('plansx:gen', '0').json_encode($enabled));
        if (self::$memoryKey === $key && self::$memory !== null) {
            return self::$memory;
        }
        $state = Cache::get($key);
        if (! is_array($state)) {
            $books = array_map(fn (array $book): array => $book['data'], Books::all());
            $said = $books[Books::GAMES]['games'] ?? [];
            $games = [];
            foreach (Egg::query()->with('tags')->get() as $egg) {
                $own = $said[$egg->id] ?? null;
                $games[$egg->id] = in_array($own, Game::ALL, true) ? $own : Game::detect($egg);
            }
            $state = ['catalog' => Catalog::read(), 'books' => $books, 'games' => $games, 'parts' => Schema::hasTable('splitter_parts')];
            // Not for ever: tags of an egg can change without the egg being saved. And not from inside a transaction, which may still see how it was before.
            if (DB::transactionLevel() === 0) {
                Cache::put($key, $state, 600);
            }
        }
        [self::$memory, self::$memoryKey] = [$state, $key];

        return $state;
    }
}
