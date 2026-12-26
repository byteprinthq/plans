<?php

declare(strict_types=1);

namespace Plans;

/**
 * How extensions appear in the menu of a server. One document for everywhere, for a game, for an egg and for a single server; the nearest one that
 * says something about a field wins. Appearance is never a right: whoever has the address of a hidden page gets in, only closed refuses.
 */
final class Looks
{
    public const string EVERYWHERE = '@look';

    public const array PLACES = ['tab', 'entry', 'search'];

    public const array WHO = ['all', 'owner', 'admin'];

    public const array LANGUAGES = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'];

    /** In this order on the page of a game. */
    public const array TABS = ['overview', 'settings', 'players', 'worlds', 'mods', 'version', 'more'];

    /** Byteprint's own; any other extension says it with "tab" in its plans.json, or is under "more". */
    private const array KNOWN = [
        'arktools' => 'overview', 'cfxtools' => 'overview', 'rusttools' => 'overview', 'satisfactorytools' => 'overview', 'terraria' => 'overview', 'zomboidtools' => 'overview', 'factorio' => 'overview',
        'config' => 'settings', 'players' => 'players', 'worlds' => 'worlds', 'saves' => 'worlds', 'market' => 'mods', 'versions' => 'version',
    ];

    public static function tab(string $extension, mixed $said): string
    {
        return in_array($said, self::TABS, true) ? $said : (self::KNOWN[$extension] ?? 'more');
    }

    /** @return array{string, string}|null what a document is about: ['', ''], ['g', 'rust'], ['e', '12'] or ['s', '55'] */
    public static function about(string $name): ?array
    {
        if ($name === self::EVERYWHERE) {
            return ['', ''];
        }
        if (! preg_match('/^@look:(?:(g):([a-z0-9-]{1,30})|([es]):([1-9][0-9]{0,9}))$/D', $name, $found)) {
            return null;
        }
        if ($found[1] === 'g') {
            return in_array($found[2], Game::ALL, true) ? ['g', $found[2]] : null;
        }

        return [$found[3], $found[4]];
    }

    /**
     * A document in the shape the rest expects; what is broken is left out. Extensions that are not installed stay in it: they can come back.
     *
     * @return array{items?: array<string, array<string, mixed>>, order?: list<string>}
     */
    public static function clean(mixed $data): array
    {
        $id = static fn (mixed $one): bool => is_string($one) && preg_match('/^[a-z][a-z0-9-]{0,59}$/D', $one) === 1;
        $items = [];
        foreach (is_array($data['items'] ?? null) ? $data['items'] : [] as $extension => $said) {
            if (! $id($extension) || ! is_array($said)) {
                continue;
            }
            $one = [];
            if (is_bool($said['shown'] ?? null)) {
                $one['shown'] = $said['shown'];
            }
            $names = array_filter(is_array($said['names'] ?? null) ? $said['names'] : [], self::name(...));
            if ($names = array_intersect_key($names, array_flip(self::LANGUAGES))) {
                $one['names'] = $names;
            }
            if (is_string($said['icon'] ?? null) && preg_match('/^[a-z][a-z0-9-]{0,49}$/D', $said['icon'])) {
                $one['icon'] = $said['icon'];
            }
            if (in_array($said['place'] ?? null, self::PLACES, true)) {
                $one['place'] = $said['place'];
            }
            if (in_array($said['who'] ?? null, self::WHO, true)) {
                $one['who'] = $said['who'];
            }
            if ($one !== []) {
                $items[$extension] = $one;
            }
        }
        $order = array_values(array_unique(array_filter(is_array($data['order'] ?? null) ? $data['order'] : [], $id)));

        return array_filter(['items' => array_slice($items, 0, 500, true), 'order' => array_slice($order, 0, 500)]);
    }

    /** A name is text of one line, without signs that turn the direction of what stands around it. */
    public static function name(mixed $name): bool
    {
        return is_string($name) && $name !== '' && trim($name) === $name && mb_check_encoding($name, 'UTF-8') && mb_strlen($name) <= 40
            && ! preg_match('/[\p{Cc}\x{2028}\x{2029}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $name);
    }

    /**
     * The finished menu, as docs/for-extensions.md promises it to a theme. src/looks.ts says the same for the preview.
     *
     * @param  array<string, array<string, mixed>>  $catalog  the open extensions
     * @param  list<array<string, mixed>>  $levels  the documents that count, the nearest first
     * @param  string  $viewer  all, owner or admin
     * @return array{sorted: bool, items: list<array<string, string>>, hidden: list<string>}
     */
    public static function resolve(array $catalog, array $levels, string $game, string $viewer, string $language): array
    {
        $rows = [];
        $hidden = [];
        foreach ($catalog as $id => $extension) {
            if ($extension['menu'] === null) {
                continue;
            }
            $id = (string) $id;
            $say = static function (string $field, ?string $of = null) use ($levels, $id): mixed {
                foreach ($levels as $level) {
                    $said = $level['items'][$id][$field] ?? null;
                    $said = $of === null ? $said : ($said[$of] ?? null);
                    if ($said !== null) {
                        return $said;
                    }
                }

                return null;
            };
            if ($say('shown') === false || ! self::sees($viewer, $say('who') ?? 'all')) {
                $hidden[] = $id;

                continue;
            }
            $place = $say('place') ?? ($extension['games'] === 'all' ? 'entry' : 'tab');
            // Nobody knows the game, so it has no page that could hold a tab.
            $place = $place === 'tab' && $game === 'other' ? 'entry' : $place;
            $item = ['id' => $id, 'place' => $place];
            if ($place === 'tab') {
                $item['tab'] = $extension['tab'];
            }
            foreach (['name' => $say('names', $language), 'icon' => $say('icon')] as $field => $said) {
                if ($said !== null) {
                    $item[$field] = $said;
                }
            }
            $rows[] = [$item, [$place === 'tab' ? array_search($extension['tab'], self::TABS, true) : 0, $extension['menu']['order'], $id]];
        }

        $order = [];
        foreach ($levels as $level) {
            if (($level['order'] ?? []) !== []) {
                $order = array_flip($level['order']);
                break;
            }
        }
        $last = count($order);
        usort($rows, static fn (array $a, array $b): int => [array_search($a[0]['place'], self::PLACES, true), $order[$a[0]['id']] ?? $last, ...$a[1]]
            <=> [array_search($b[0]['place'], self::PLACES, true), $order[$b[0]['id']] ?? $last, ...$b[1]]);
        sort($hidden);

        return ['sorted' => $order !== [], 'items' => array_column($rows, 0), 'hidden' => $hidden];
    }

    /** An administrator sees what the owner of a server sees, or nobody could help them. */
    private static function sees(string $viewer, string $who): bool
    {
        return $who === 'all' || $viewer === 'admin' || $viewer === $who;
    }
}
