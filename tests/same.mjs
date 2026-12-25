// node same.mjs < cases.json: the preview and the table say what the panel says, and what a press does is what it says.
import { registerHooks } from 'node:module';
import { readFileSync } from 'node:fs';
import assert from 'node:assert/strict';

registerHooks({ resolve: (name, context, next) => (name === './api' ? { url: 'data:text/javascript,export const GAMES="@games"', shortCircuit: true } : next(name.startsWith('./') && !name.endsWith('.ts') ? `${name}.ts` : name, context)) });
const { resolve } = await import('../src/looks.ts');
const { decide, setEgg, setGame, setAll, setServer, next, sameAs } = await import('../src/logic.ts');
const { merge } = await import('../src/merge.ts');

let asked = 0;
const cases = JSON.parse(readFileSync(0, 'utf8'));
for (const one of cases) {
    const open = resolve(one.catalog, one.levels, one.game, one.viewer, one.language);
    assert.deepEqual(open, one.menu);
    const players = one.catalog.find((x) => x.id === 'players');
    const egg = { id: one.egg, game: one.game };
    const said = decide(players, one.book, egg, one.server);
    assert.deepEqual([said.open, said.mode], [one.open, one.mode]);
    for (const mode of ['auto', 'open', 'closed']) {
        // Every egg has one game; two of them are in a plan.
        const all = [1, 2, 3, 4].map((id) => ({ id, game: ['rust', 'rust', 'valheim', 'other'][id - 1] }));
        const rust = all.slice(0, 2);
        const at = (book, x) => decide(players, book, x).mode;
        const before = all.map((x) => at(one.book, x));
        assert.deepEqual(all.map((x) => at(setEgg(one.book, all[2], mode), x)), before.map((was, n) => (n === 2 ? mode : was)));
        const game = setGame(one.book, 'rust', rust, mode);
        assert.deepEqual(all.map((x) => at(game, x)), before.map((was, n) => (n < 2 ? mode : was)));
        assert.equal(at(game, { id: 99, game: 'rust' }), mode);
        const whole = setAll(one.book, all, mode);
        assert.deepEqual([...all, { id: 99, game: 'dayz' }].map((x) => at(whole, x)), [mode, mode, mode, mode, mode]);
        assert.equal(decide(players, setServer(one.book, all[0], 9, mode, players), all[0], 9).mode, mode);
        assert.equal(at(sameAs(one.book, all[0], all[3], mode), all[3]), mode);
        asked += 8;
    }
    asked += 2;
}
for (const fitting of [true, false]) {
    const round = ['auto'];
    for (let i = 0; i < 3; i++) round.push(next(round.at(-1), fitting));
    assert.deepEqual([...new Set(round)].length, 3);
    assert.equal(round[3], 'auto');
    // The first press always changes what counts.
    assert.equal(round[1], fitting ? 'closed' : 'open');
}
// Two administrators
const base = { modes: { eggs: { 1: 'open' }, games: {} }, plans: [1] };
const mine = { modes: { eggs: { 1: 'open', 2: 'closed' }, games: {} }, plans: [1] };
assert.deepEqual(merge(base, mine, { modes: { eggs: {}, games: { rust: 'open' } }, plans: [2] }), { value: { modes: { eggs: { 2: 'closed' }, games: { rust: 'open' } }, plans: [2] }, clashes: [] });
assert.deepEqual(merge(base, mine, { modes: { eggs: { 1: 'open', 2: 'open' }, games: {} }, plans: [1] }).clashes, [['modes', 'eggs', '2']]);
assert.deepEqual(merge({ items: {} }, { items: { a: { shown: false } } }, { items: { a: { icon: 'x' } } }), { value: { items: { a: { icon: 'x', shown: false } } }, clashes: [] });
console.log(`${cases.length} cases, ${asked + 9} asked, all the same`);
