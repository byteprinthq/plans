<?php

declare(strict_types=1);

namespace Plans;

use Pterodactyl\Services\Extensions\ExtensionManifest;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Pterodactyl\Services\Themes\ThemeRepository;

/** The enabled extensions that have something to say per game: a page on servers, or a plans.json. */
final class Catalog
{
    public const string CHOICE = '/^[a-z][a-z0-9_]{0,39}$/D';

    /** @return array<string, array<string, mixed>> */
    public static function read(): array
    {
        $all = [];
        foreach (app(ExtensionRepository::class)->enabled() as $id => $manifest) {
            if ($id === 'plans' || $manifest->isTheme()) {
                continue;
            }
            $file = self::file($manifest);
            $pages = array_values(array_filter($manifest->screens, fn (mixed $screen): bool => is_array($screen) && ($screen['area'] ?? null) === 'server'));
            if ($file === null && $pages === []) {
                continue;
            }
            $games = $file['games'] ?? 'all';
            $games = is_array($games) && ! in_array('all', $games, true) ? array_values(array_intersect(array_filter($games, is_string(...)), Game::ALL)) : 'all';
            $closing = $file['closing'] ?? null;
            $all[$id] = [
                'id' => $id,
                'name' => self::entry($pages)['nav']['label'] ?? $manifest->name,
                'description' => $manifest->description,
                'version' => $manifest->version,
                'declares' => $file !== null,
                'games' => $games === [] ? 'all' : $games,
                'tab' => Looks::tab((string) $id, $file['tab'] ?? null),
                'menu' => self::menu($pages),
                'closing' => is_string($closing) && preg_match(self::CHOICE, $closing) ? $closing : null,
                'limits' => self::limits($file['limits'] ?? []),
            ];
        }
        ksort($all);

        return $all;
    }

    /**
     * The entry in the menu of a server; null when it only adds to other pages.
     *
     * @param  list<array<string, mixed>>  $pages
     * @return array{icon: ?string, order: int}|null
     */
    private static function menu(array $pages): ?array
    {
        $nav = self::entry($pages)['nav'] ?? null;

        return $nav === null ? null : ['icon' => is_string($nav['icon'] ?? null) ? $nav['icon'] : null, 'order' => is_int($nav['order'] ?? null) ? $nav['order'] : 100];
    }

    /**
     * The first page of a server with an entry in its menu.
     *
     * @param  list<array<string, mixed>>  $pages
     * @return array<string, mixed>|null
     */
    private static function entry(array $pages): ?array
    {
        return array_find($pages, static fn (array $page): bool => is_array($page['nav'] ?? null));
    }

    /** Whether the theme in use draws what is chosen here, and its name; null for the panel's own look. */
    public static function theme(): ?array
    {
        // Installed is not in use: the owner may have gone back to the panel's own look, and the theme waits.
        $enabled = app(ExtensionRepository::class)->enabled();
        $used = $enabled->get(app(ThemeRepository::class)->active());
        $name = $used?->name;
        for ($seen = []; $used?->theme !== null && ! isset($seen[$used->id]); $used = $enabled->get($used->theme->extends)) {
            $seen[$used->id] = true;
            if ((self::file($used)['appearance'] ?? null) === 1) {
                return ['name' => $name, 'draws' => true];
            }
        }

        return $name === null ? null : ['name' => $name, 'draws' => false];
    }

    /** @return array<string, mixed>|null */
    private static function file(ExtensionManifest $manifest): ?array
    {
        $path = $manifest->path('plans.json');
        if (! is_file($path) || filesize($path) > 65536) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) && ($data['version'] ?? null) === 1 ? $data : null;
    }

    /**
     * The limits that are written correctly; a broken one is left out, so the extension keeps its own default.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function limits(mixed $declared): array
    {
        $good = [];
        foreach (is_array($declared) ? $declared : [] as $key => $limit) {
            if (! is_string($key) || ! preg_match(self::CHOICE, $key) || ! is_array($limit)) {
                continue;
            }
            $default = $limit['default'] ?? null;
            switch ($limit['type'] ?? null) {
                case 'number':
                    $min = $limit['min'] ?? null;
                    $max = $limit['max'] ?? null;
                    if (is_int($min) && is_int($max) && is_int($default) && $min <= $default && $default <= $max) {
                        $none = $limit['none'] ?? null;
                        $good[$key] = ['type' => 'number', 'min' => $min, 'max' => $max, 'default' => $default,
                            'unit' => in_array($limit['unit'] ?? '', ['MB', 'GB'], true) ? $limit['unit'] : '', 'none' => is_int($none) ? $none : null];
                    }
                    break;
                case 'choices':
                    $of = array_values(array_filter((array) ($limit['of'] ?? []), fn (mixed $one): bool => is_string($one) && preg_match(self::CHOICE, $one) === 1));
                    if ($of !== [] && is_array($default)) {
                        $good[$key] = ['type' => 'choices', 'of' => $of, 'default' => array_values(array_intersect($of, array_filter($default, is_string(...))))];
                    }
                    break;
                case 'switch':
                    if (is_bool($default)) {
                        $good[$key] = ['type' => 'switch', 'default' => $default];
                    }
                    break;
            }
        }

        return $good;
    }

    /**
     * A value as it may be used. An update of the extension can take a choice away or narrow a range: what the owner chose then keeps
     * what is left of it, and never opens again to the default. The default is for what was never chosen.
     */
    public static function value(array $limit, mixed $stored): mixed
    {
        return match (true) {
            $limit['type'] === 'number' && is_int($stored) => max($limit['min'], min($limit['max'], $stored)),
            $limit['type'] === 'choices' && is_array($stored) => array_values(array_intersect($limit['of'], array_filter($stored, is_string(...)))),
            $limit['type'] === 'switch' && is_bool($stored) => $stored,
            default => $limit['default'],
        };
    }

    /** Stored limits as they count today, for the pages: what is sent back from there is then valid. */
    public static function fit(array $limits, array $stored): array
    {
        $stored = array_intersect_key($stored, $limits);
        foreach ($stored as $key => $value) {
            $stored[$key] = self::value($limits[$key], $value);
        }

        return $stored;
    }

    public static function valid(array $limit, mixed $value): bool
    {
        return match ($limit['type']) {
            'number' => is_int($value) && $value >= $limit['min'] && $value <= $limit['max'],
            'choices' => is_array($value) && array_diff(array_filter($value, is_string(...)), $limit['of']) === [] && count(array_filter($value, is_string(...))) === count($value),
            'switch' => is_bool($value),
        };
    }

    /**
     * The words of one extension for its limits, in the language asked for; English where one is missing.
     *
     * @return array<string, string>
     */
    public static function words(string $id, string $language): array
    {
        $manifest = app(ExtensionRepository::class)->enabled()->get($id);
        if ($manifest === null) {
            return [];
        }
        $words = [];
        $page = self::entry(array_values(array_filter($manifest->screens, fn (mixed $screen): bool => is_array($screen) && ($screen['area'] ?? null) === 'server')))['id'] ?? null;
        foreach (array_unique(['en', $language === 'zh' ? 'zh-Hans' : $language]) as $one) {
            foreach (['plans', 'ui'] as $group) {
                $path = $manifest->path('resources', 'lang', $one, $group.'.php');
                $found = is_file($path) ? (static fn (): mixed => require $path)() : null;
                if (! is_array($found)) {
                    continue;
                }
                // Of the page words only the name in the menu is wanted.
                $found = $group === 'ui' ? array_filter(['menu' => self::called($found['menu'] ?? null, $page)]) : array_filter($found, is_string(...));
                $words = [...$words, ...$found];
            }
        }

        return $words;
    }

    /** The name in the menu: one word for all pages, or one for each page by its id. */
    private static function called(mixed $menu, mixed $page): ?string
    {
        $name = is_array($menu) ? ($menu[(string) $page] ?? array_values(array_filter($menu, is_string(...)))[0] ?? null) : $menu;

        return is_string($name) && $name !== '' ? $name : null;
    }
}
