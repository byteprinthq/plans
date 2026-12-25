<?php

declare(strict_types=1);

namespace Plans;

use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;

/** What was changed goes into the activity log: of the panel, and of a server when it is about this one server. */
final class Diary
{
    /**
     * @param  array<string, array{data: array<string, mixed>}>  $books  what was written
     * @param  array<string, array{data: array<string, mixed>}>  $before
     * @param  string  $how  change, undo or import
     */
    public static function write(array $books, array $before, string $how): void
    {
        $open = $looks = $corrected = [];
        $servers = [];
        foreach ($books as $name => $book) {
            $now = json_decode((string) json_encode($book['data']), true);
            $then = json_decode((string) json_encode($before[$name]['data'] ?? []), true);
            [$level, $id] = Looks::about((string) $name) ?? [null, ''];
            if ($level !== null) {
                if (Looks::clean($now) != Looks::clean($then) || ($now['order'] ?? []) !== ($then['order'] ?? [])) {
                    $looks[] = $level === '' ? '*' : $level.':'.$id;
                    if ($level === 's') {
                        $servers[(int) $id]['look'] = true;
                    }
                }

                continue;
            }
            if ($name === Books::GAMES) {
                $corrected = self::differs($now['games'] ?? [], $then['games'] ?? []);

                continue;
            }
            $of = array_filter([
                'eggs' => self::differs($now['modes']['eggs'] ?? [], $then['modes']['eggs'] ?? []),
                'games' => self::differs($now['modes']['games'] ?? [], $then['modes']['games'] ?? []),
                'servers' => array_map(static fn (?array $one): ?string => $one['mode'] ?? null, self::differs($now['servers'] ?? [], $then['servers'] ?? [])),
                'plans' => ($now['plans'] ?? []) != ($then['plans'] ?? []),
                'rest' => ($now['rest'] ?? ['mode' => 'auto', 'limits' => []]) != ($then['rest'] ?? ['mode' => 'auto', 'limits' => []]) ? $now['rest']['mode'] ?? 'auto' : null,
            ]);
            foreach (array_keys($of['servers'] ?? []) as $server) {
                $servers[$server]['open'] = true;
            }
            if ($of !== []) {
                $open[$name] = $of;
            }
        }

        if ($how !== 'change') {
            Activity::event("admin:plans.$how")->property('what', self::short([...array_keys($open), ...$looks, ...($corrected ? [Books::GAMES] : [])]))->log();
        }
        if ($open !== []) {
            Activity::event('admin:plans.open')->property(['what' => self::short(array_keys($open)), 'changes' => $open])->log();
        }
        if ($looks !== []) {
            Activity::event('admin:plans.look')->property(['what' => self::short($looks), 'places' => $looks])->log();
        }
        if ($corrected !== []) {
            Activity::event('admin:plans.games')->property(['count' => count($corrected), 'changes' => $corrected])->log();
        }
        foreach (Server::query()->whereIn('id', array_keys($servers))->get() as $server) {
            // Its people see that something changed, not what the owner thought about it.
            if (isset($servers[$server->id]['open'])) {
                Activity::event('server:plans.changed')->subject($server)->log();
            }
            if (isset($servers[$server->id]['look'])) {
                Activity::event('server:plans.look')->subject($server)->log();
            }
        }
    }

    /**
     * The entries that are not the same any more, with what they are now; null for one that is gone.
     *
     * @return array<int|string, mixed>
     */
    private static function differs(array $now, array $then): array
    {
        $out = [];
        foreach ($now + $then as $key => $unused) {
            if (($now[$key] ?? null) != ($then[$key] ?? null)) {
                $out[$key] = $now[$key] ?? null;
            }
        }

        return $out;
    }

    /** @param  list<string>  $names */
    private static function short(array $names): string
    {
        return implode(', ', array_slice($names, 0, 12)).(count($names) > 12 ? ' … ('.count($names).')' : '');
    }
}
