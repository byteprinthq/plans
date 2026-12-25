<?php

declare(strict_types=1);

namespace Plans;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What the owner decided, one document per extension, one for the corrected games and one for each place that has a look of its own (see Looks). Each is saved as a whole, and only over the version
 * the form was opened with, so that two people cannot undo each other without knowing and an egg is never in two plans of one extension.
 */
final class Books
{
    public const string GAMES = '@games';

    /** @return array<string, array{version: int, data: array<string, mixed>, previous: bool}> */
    public static function all(): array
    {
        $all = [];
        foreach (DB::table('plansx_books')->get(['name', 'version', 'data', 'previous']) as $row) {
            $all[$row->name] = ['version' => (int) $row->version, 'data' => self::read($row->data, $row->name), 'previous' => $row->previous !== null];
        }

        return $all;
    }

    /** @return array<string, mixed> */
    public static function data(string $name): array
    {
        return Plans::state()['books'][$name] ?? [];
    }

    /**
     * All or none of them.
     *
     * @param  array<string, array{version: int, data: array<string, mixed>}>  $books
     */
    public static function save(array $books): void
    {
        try {
            DB::transaction(function () use ($books): void {
                ksort($books);
                foreach ($books as $name => $book) {
                    $row = DB::table('plansx_books')->where('name', $name)->lockForUpdate()->first();
                    if ((int) ($row->version ?? 0) !== $book['version']) {
                        throw new Conflict($name);
                    }
                    $data = json_encode($book['data'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                    $row === null
                        ? DB::table('plansx_books')->insert(['name' => $name, 'version' => 1, 'data' => $data, 'previous' => '{}', 'saved_at' => now()])
                        : DB::table('plansx_books')->where('name', $name)->update(['version' => $row->version + 1, 'data' => $data, 'previous' => $row->data, 'saved_at' => now()]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Two made the first plan of an extension in the same moment.
            throw new Conflict((string) array_key_first($books));
        }
        self::changed();
    }

    /**
     * Puts back what was there before the last save. Doing it again takes the step back.
     *
     * @param  array<string, int>  $versions  name => the version that is to be undone
     */
    public static function undo(array $versions): void
    {
        DB::transaction(function () use ($versions): void {
            ksort($versions);
            foreach ($versions as $name => $version) {
                $row = DB::table('plansx_books')->where('name', $name)->lockForUpdate()->first();
                if ($row === null || (int) $row->version !== $version || $row->previous === null) {
                    throw new Conflict($name);
                }
                DB::table('plansx_books')->where('name', $name)->update(['version' => $version + 1, 'data' => $row->previous, 'previous' => $row->data, 'saved_at' => now()]);
            }
        });
        self::changed();
    }

    /** The egg or server a document was about does not exist any more. An egg changes what is remembered in any case. */
    public static function gone(string $name, bool $always = true): void
    {
        // Deleting an egg or a server must go on whatever is wrong here.
        $had = rescue(static fn (): int => DB::table('plansx_books')->where('name', $name)->delete(), 0);
        if ($had > 0 || $always) {
            self::changed();
        }
    }

    /** Only after the change is written: whoever reads in between keeps the old name of the cache. */
    public static function changed(): void
    {
        DB::afterCommit(static fn () => Cache::forever('plansx:gen', Str::random(12)));
    }

    /**
     * Whatever stands in the database comes out in the shape the rest expects; what is broken is left out.
     *
     * @return array<string, mixed>
     */
    public static function read(string $text, string $name = ''): array
    {
        $data = json_decode($text, true);
        if (! is_array($data)) {
            return [];
        }
        if (str_starts_with($name, Looks::EVERYWHERE)) {
            return Looks::clean($data);
        }
        $out = [];
        $level = static fn (array $one): array => [
            'mode' => in_array($one['mode'] ?? null, Plans::MODES, true) ? $one['mode'] : 'auto',
            'limits' => is_array($one['limits'] ?? null) ? $one['limits'] : [],
        ];
        if (is_array($data['games'] ?? null)) {
            $out['games'] = array_filter($data['games'], is_string(...));
        }
        if (is_array($data['plans'] ?? null)) {
            $out['plans'] = array_values(array_map(static fn (array $plan): array => [
                'id' => is_string($plan['id'] ?? null) ? $plan['id'] : '',
                'name' => is_string($plan['name'] ?? null) ? $plan['name'] : '',
                'eggs' => array_values(array_filter(is_array($plan['eggs'] ?? null) ? $plan['eggs'] : [], is_int(...))),
                ...$level($plan),
            ], array_filter($data['plans'], is_array(...))));
        }
        if (is_array($data['rest'] ?? null)) {
            $out['rest'] = $level($data['rest']);
        }
        foreach (['eggs', 'games'] as $of) {
            $modes = array_filter(is_array($data['modes'][$of] ?? null) ? $data['modes'][$of] : [], static fn (mixed $mode): bool => in_array($mode, Plans::MODES, true));
            if ($modes !== []) {
                $out['modes'][$of] = $modes;
            }
        }
        if (is_array($data['servers'] ?? null)) {
            $out['servers'] = array_map($level, array_filter($data['servers'], is_array(...)));
        }

        return $out;
    }
}
