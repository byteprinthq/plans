<?php

declare(strict_types=1);

namespace Plans;

use Pterodactyl\Models\Server;

/** What the browser sends, checked before it is written. */
final class Check
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $eggs
     * @return array<string, mixed>
     */
    public static function games(array $data, array $eggs): array
    {
        $games = [];
        foreach ((array) ($data['games'] ?? []) as $egg => $game) {
            abort_unless(in_array($game, Game::ALL, true), 422, self::say('invalid'));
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
    public static function plans(array $extension, array $data, array $eggs): array
    {
        $plans = $data['plans'] ?? [];
        abort_unless(is_array($plans) && count($plans) <= 200, 422, self::say('invalid'));
        $out = [];
        $ids = [];
        $names = [];
        $taken = [];
        foreach ($plans as $plan) {
            abort_unless(is_array($plan) && is_array($plan['eggs'] ?? []), 422, self::say('invalid'));
            $id = $plan['id'] ?? '';
            $name = is_string($plan['name'] ?? null) ? trim($plan['name']) : '';
            abort_unless(is_string($id) && preg_match('/^[a-z0-9]{1,16}$/D', $id) && ! isset($ids[$id]), 422, self::say('invalid'));
            abort_unless($name !== '' && mb_strlen($name) <= 60 && ! preg_match('/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $name), 422, self::say('name'));
            abort_if(isset($names[mb_strtolower($name)]), 422, self::say('same_name', ['name' => $name]));
            $ids[$id] = $names[mb_strtolower($name)] = true;
            $mine = [];
            foreach ($plan['eggs'] ?? [] as $egg) {
                abort_unless(is_int($egg), 422, self::say('invalid'));
                if (! isset($eggs[$egg]) || in_array($egg, $mine, true)) {
                    continue;
                }
                abort_if(isset($taken[$egg]), 422, self::say('twice', ['egg' => $eggs[$egg], 'plan' => $taken[$egg] ?? '']));
                $taken[$egg] = $name;
                $mine[] = $egg;
            }
            $out[] = ['id' => $id, 'name' => $name, 'mode' => self::mode($plan), 'eggs' => $mine, 'limits' => (object) self::limits($extension, $plan['limits'] ?? [])];
        }

        $rest = is_array($data['rest'] ?? null) ? $data['rest'] : [];
        $sent = $data['servers'] ?? [];
        abort_unless(is_array($sent) && count($sent) <= 1000, 422, self::say('invalid'));
        $exist = Server::query()->whereIn('id', array_keys($sent))->pluck('id')->flip()->all();
        $servers = [];
        foreach (array_intersect_key($sent, $exist) as $server => $one) {
            abort_unless(is_array($one), 422, self::say('invalid'));
            $servers[$server] = ['mode' => self::mode($one), 'limits' => (object) self::limits($extension, $one['limits'] ?? [])];
        }

        $modes = ['eggs' => [], 'games' => []];
        $said = $data['modes'] ?? [];
        abort_unless(is_array($said) && is_array($said['eggs'] ?? []) && is_array($said['games'] ?? []), 422, self::say('invalid'));
        foreach (array_intersect_key($said['eggs'] ?? [], $eggs) as $egg => $mode) {
            $modes['eggs'][$egg] = self::mode(['mode' => $mode]);
        }
        foreach ($said['games'] ?? [] as $game => $mode) {
            abort_unless(in_array($game, Game::ALL, true), 422, self::say('invalid'));
            $modes['games'][$game] = self::mode(['mode' => $mode]);
        }

        return ['modes' => ['eggs' => (object) $modes['eggs'], 'games' => (object) $modes['games']], 'plans' => $out, 'rest' => ['mode' => self::mode($rest), 'limits' => (object) self::limits($extension, $rest['limits'] ?? [])], 'servers' => (object) $servers];
    }

    /** @param  array<string, mixed>  $level */
    private static function mode(array $level): string
    {
        $mode = $level['mode'] ?? 'auto';
        abort_unless(in_array($mode, Plans::MODES, true), 422, self::say('invalid'));

        return $mode;
    }

    /**
     * @param  array<string, mixed>  $extension
     * @return array<string, mixed>
     */
    private static function limits(array $extension, mixed $sent): array
    {
        abort_unless(is_array($sent), 422, self::say('invalid'));
        $limits = [];
        foreach (array_intersect_key($sent, $extension['limits']) as $key => $value) {
            $limit = $extension['limits'][$key];
            $words = Catalog::words($extension['id'], app()->getLocale());
            abort_unless(Catalog::valid($limit, $value), 422, $limit['type'] === 'number'
                ? self::say('range', ['name' => $words[$key] ?? $key, 'min' => $limit['min'], 'max' => $limit['max']])
                : self::say('invalid'));
            $limits[$key] = $limit['type'] === 'choices' ? array_values(array_intersect($limit['of'], $value)) : $value;
        }

        return $limits;
    }

    /**
     * How extensions appear in one place. Those that are not installed stay: they can come back.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function look(array $data): array
    {
        $items = array_filter(is_array($data['items'] ?? null) ? $data['items'] : [], static fn (mixed $one): bool => $one !== []);
        foreach ($items as $one) {
            foreach (is_array($one['names'] ?? null) ? $one['names'] : [] as $name) {
                abort_unless(Looks::name($name), 422, self::say('look_name'));
            }
        }
        $order = $data['order'] ?? [];
        $clean = Looks::clean(['items' => $items, 'order' => $order]);
        // Compared without the order of the fields: what was left out was not valid.
        abort_unless(($clean['items'] ?? []) == $items && ($clean['order'] ?? []) === $order, 422, self::say('invalid'));

        return ['items' => (object) $items, 'order' => $order];
    }

    private static function say(string $key, array $values = []): string
    {
        return trans('ext-plans::ui.error_'.$key, $values);
    }
}
