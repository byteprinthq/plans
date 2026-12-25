<?php

// php same.php > cases.json: cases by chance with what the PHP side says. tests/same.mjs asks the page's own code the same (tests/same.sh does both).
require __DIR__.'/../php/Game.php';
require __DIR__.'/../php/Plans.php';
require __DIR__.'/../php/Looks.php';

use Plans\Looks;
use Plans\Plans;

mt_srand(66);
$one = fn (array $of) => $of[array_rand($of)];
$maybe = fn (int $in, callable $give) => mt_rand(1, $in) === 1 ? $give() : null;
$games = ['rust', 'valheim', 'minecraft-java', 'other'];
$modes = Plans::MODES;
$out = [];
for ($n = 0; $n < 3000; $n++) {
    $catalog = [];
    foreach (['config', 'files', 'players', 'rusttools', 'market', 'trash', 'x-own'] as $id) {
        $catalog[$id] = ['id' => $id, 'games' => $one(['all', ['rust'], ['rust', 'valheim']]), 'tab' => Looks::tab($id, null), 'menu' => mt_rand(0, 9) ? ['icon' => null, 'order' => mt_rand(1, 5)] : null];
    }
    $levels = [];
    for ($l = mt_rand(0, 4); $l > 0; $l--) {
        $items = [];
        foreach ([...array_keys($catalog), 'gone'] as $id) {
            $item = array_filter(['shown' => $maybe(4, fn () => (bool) mt_rand(0, 1)), 'names' => $maybe(3, fn () => [$one(['de', 'en']) => 'N'.mt_rand(1, 9)]), 'icon' => $maybe(4, fn () => 'i'.mt_rand(1, 9)), 'place' => $maybe(3, fn () => $one(Looks::PLACES)), 'who' => $maybe(3, fn () => $one(Looks::WHO))], fn ($v) => $v !== null);
            if ($item && mt_rand(0, 1)) {
                $items[$id] = $item;
            }
        }
        $order = [...array_keys($catalog), 'gone'];
        shuffle($order);
        $levels[] = ['items' => (object) $items, 'order' => mt_rand(0, 1) ? array_slice($order, 0, mt_rand(0, 8)) : []];
    }
    [$game, $viewer, $language, $egg, $server] = [$one($games), $one(Looks::WHO), $one(['de', 'en']), mt_rand(1, 4), mt_rand(1, 3)];
    $book = ['plans' => [['id' => 'a', 'name' => 'A', 'mode' => $one($modes), 'eggs' => [1, 2], 'limits' => (object) []]], 'rest' => ['mode' => $one($modes), 'limits' => (object) []],
        'servers' => (object) (mt_rand(0, 2) ? [] : [1 => ['mode' => $one($modes), 'limits' => (object) []]]),
        'modes' => ['eggs' => (object) (mt_rand(0, 1) ? [] : [mt_rand(1, 4) => $one($modes)]), 'games' => (object) (mt_rand(0, 1) ? [] : [$one($games) => $one($modes)])]];
    $plain = fn ($value) => json_decode(json_encode($value), true);
    $chosen = Plans::choose($plain($book), $catalog['players']['games'], $game, $egg, $server);
    $out[] = ['catalog' => array_values($catalog), 'levels' => $levels, 'game' => $game, 'viewer' => $viewer, 'language' => $language, 'egg' => $egg, 'server' => $server, 'book' => $book,
        'menu' => Looks::resolve($catalog, $plain($levels), $game, $viewer, $language), 'open' => $chosen['open'], 'mode' => $chosen['mode']];
}
echo json_encode($out);
