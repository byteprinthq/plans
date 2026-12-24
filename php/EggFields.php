<?php

declare(strict_types=1);

namespace Plans;

use Illuminate\Validation\Rule;
use Pterodactyl\Extensions\Fields;
use Pterodactyl\Models\Egg;

/** The game of an egg, on the egg's own page. Empty: recognised by itself. */
final class EggFields extends Fields
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['game' => ['nullable', Rule::in(Game::ALL)]];
    }

    /** @return array<string, mixed> */
    public function values(Egg $egg): array
    {
        return ['game' => Books::all()[Books::GAMES]['data']['games'][$egg->id] ?? null];
    }

    /** @param  array<string, mixed>  $values */
    public function save(Egg $egg, array $values): void
    {
        if (! array_key_exists('game', $values)) {
            return;
        }
        $book = Books::all()[Books::GAMES] ?? ['version' => 0, 'data' => []];
        $games = $book['data']['games'] ?? [];
        if (($games[$egg->id] ?? null) === $values['game']) {
            return;
        }
        unset($games[$egg->id]);
        if ($values['game'] !== null) {
            $games[$egg->id] = $values['game'];
        }
        Books::save([Books::GAMES => ['version' => $book['version'], 'data' => ['games' => $games]]]);
    }
}
