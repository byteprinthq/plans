import { GAMES, type Book, type Egg, type Extension, type Overview, type Plan } from './api';

export const bookOf = (data: Overview, id: string): Book => {
    const stored = data.books[id]?.data;
    return { plans: stored?.plans ?? [], rest: stored?.rest ?? { mode: 'auto', limits: {} }, servers: stored?.servers ?? {} };
};
export const versionOf = (data: Overview, id: string) => data.books[id]?.version ?? 0;
export const gamesOf = (data: Overview) => data.books[GAMES]?.data.games ?? {};

export const fits = (extension: Extension, game: string) => extension.games === 'all' || extension.games.includes(game);
export const planOf = (book: Book, egg: number): Plan | undefined => book.plans.find((plan) => plan.eggs.includes(egg));

/** As the panel decides it, without the exceptions for single servers. */
export function openFor(extension: Extension, book: Book, egg: Egg): boolean {
    const mode = (planOf(book, egg.id) ?? book.rest).mode;
    return mode === 'auto' ? fits(extension, egg.game) : mode === 'open';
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
