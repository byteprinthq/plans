import { GAMES, type Book, type Egg, type Extension, type Mode, type Overview, type Plan } from './api';

export const bookOf = (data: Overview, id: string): Book => {
    const stored = data.books[id]?.data;
    return { plans: stored?.plans ?? [], rest: stored?.rest ?? { mode: 'auto', limits: {} }, servers: stored?.servers ?? {}, modes: { eggs: stored?.modes?.eggs ?? {}, games: stored?.modes?.games ?? {} } };
};
export const versionOf = (data: Overview, id: string) => data.books[id]?.version ?? 0;
export const gamesOf = (data: Overview) => data.books[GAMES]?.data.games ?? {};

export const fits = (extension: Extension, game: string) => extension.games === 'all' || extension.games.includes(game);
export const planOf = (book: Book, egg: number): Plan | undefined => book.plans.find((plan) => plan.eggs.includes(egg));

type OfEgg = Pick<Egg, 'id' | 'game'>;
export interface Decision {
    open: boolean;
    mode: Mode;
    reason: 'exception' | 'egg' | 'plan' | 'game' | 'rest';
    plan?: Plan;
}

/** As the panel decides it (php/Plans.php, choose). `server` is the one whose exception counts, if there is one. */
export function decide(extension: Extension, book: Book, egg: OfEgg, server?: number): Decision {
    const plan = planOf(book, egg.id);
    const exception = server === undefined ? undefined : book.servers[server];
    const [mode, reason]: [Mode, Decision['reason']] = exception
        ? [exception.mode, 'exception']
        : book.modes.eggs[egg.id]
          ? [book.modes.eggs[egg.id]!, 'egg']
          : plan
            ? [plan.mode, 'plan']
            : book.modes.games[egg.game]
              ? [book.modes.games[egg.game]!, 'game']
              : [book.rest.mode, 'rest'];
    return { open: mode === 'auto' ? fits(extension, egg.game) : mode === 'open', mode, reason, plan: exception ? undefined : plan };
}
export const openFor = (extension: Extension, book: Book, egg: OfEgg): boolean => decide(extension, book, egg).open;

const without = <T>(of: Record<string, T>, keys: (string | number)[]): Record<string, T> => Object.fromEntries(Object.entries(of).filter(([key]) => !keys.some((one) => String(one) === key)));

/** One egg gets this. Nothing is noted down when its plan, its game or the usual says the same already. */
export function setEgg(book: Book, egg: OfEgg, mode: Mode): Book {
    const eggs = without(book.modes.eggs, [egg.id]);
    const usual = planOf(book, egg.id)?.mode ?? book.modes.games[egg.game] ?? book.rest.mode;
    return { ...book, modes: { ...book.modes, eggs: usual === mode ? eggs : { ...eggs, [egg.id]: mode } } };
}

/** Eggs in a plan listen to the plan, so what is said for many is noted down for each of them. */
const planned = (book: Book, eggs: OfEgg[], mode: Mode) => Object.fromEntries(eggs.filter((egg) => (planOf(book, egg.id)?.mode ?? mode) !== mode).map((egg) => [egg.id, mode]));

/** A whole game gets this, and the eggs of it that come later. `eggs` are those of the game. */
export function setGame(book: Book, game: string, eggs: OfEgg[], mode: Mode): Book {
    const games = without(book.modes.games, [game]);
    return { ...book, modes: { eggs: { ...without(book.modes.eggs, eggs.map((egg) => egg.id)), ...planned(book, eggs, mode) }, games: book.rest.mode === mode ? games : { ...games, [game]: mode } } };
}

/** Every egg gets this. */
export const setAll = (book: Book, eggs: OfEgg[], mode: Mode): Book => ({ ...book, rest: { ...book.rest, mode }, modes: { games: {}, eggs: planned(book, eggs, mode) } });

/** One server gets this, with the limits it had until now. */
export function setServer(book: Book, egg: OfEgg, server: number, mode: Mode, extension: Extension): Book {
    const servers = without(book.servers, [server]);
    const level = planOf(book, egg.id) ?? book.rest;
    const limits = book.servers[server]?.limits ?? level.limits;
    const same = decide(extension, { ...book, servers }, egg).mode === mode && JSON.stringify(limits) === JSON.stringify(level.limits);
    return { ...book, servers: same ? servers : { ...servers, [server]: { mode, limits } } };
}

/** The first press always changes what counts; the third is back at automatic. */
export function next(mode: Mode, fitting: boolean): Mode {
    const round: Mode[] = fitting ? ['auto', 'closed', 'open'] : ['auto', 'open', 'closed'];
    return round[(round.indexOf(mode) + 1) % 3]!;
}

/** Egg `to` gets in this book what egg `from` has: the plan with its limits, and open or closed. */
export function sameAs(book: Book, from: OfEgg, to: OfEgg, mode: Mode): Book {
    const plan = planOf(book, from.id);
    const plans = book.plans.map((one) => ({ ...one, eggs: one === plan ? [...one.eggs.filter((egg) => egg !== to.id), to.id] : one.eggs.filter((egg) => egg !== to.id) }));
    const moved = JSON.stringify(plans.map((one) => [...one.eggs].sort())) === JSON.stringify(book.plans.map((one) => [...one.eggs].sort())) ? book : { ...book, plans };
    return setEgg(moved, to, mode);
}

export const newId = () => Math.random().toString(36).slice(2, 10);

/** A name no plan of this book has yet. */
export function freeName(book: Book, wanted: string): string {
    const taken = new Set(book.plans.map((plan) => plan.name.toLowerCase()));
    let name = wanted.slice(0, 60);
    for (let n = 2; taken.has(name.toLowerCase()); n++) name = `${wanted.slice(0, 55)} ${n}`;
    return name;
}

/**
 * One more plan in a book. With `move`, eggs that are in another plan leave it (an emptied plan goes); else they stay where they are.
 * Nothing when no egg is left for it.
 */
export function withPlan(book: Book, plan: Omit<Plan, 'id'>, move: boolean): Book | null {
    const eggs = move ? plan.eggs : plan.eggs.filter((egg) => !planOf(book, egg));
    if (!eggs.length) return null;
    const rest = move
        ? book.plans.map((one) => ({ ...one, eggs: one.eggs.filter((egg) => !eggs.includes(egg)) })).filter((one, n) => one.eggs.length || !book.plans[n]!.eggs.length)
        : book.plans;
    return { ...book, plans: [...rest, { ...plan, id: newId(), name: freeName({ ...book, plans: rest }, plan.name), eggs }] };
}

/** Names one after another; each stays in one piece inside a sentence of the other direction. */
export const list = (names: string[], locale: string) => names.map((name) => `\u2068${name}\u2069`).join(locale.startsWith('ar') ? '، ' : locale.startsWith('zh') ? '、' : ', ');
