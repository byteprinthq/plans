import type { Extension, Item, Look, Overview, Place, Who } from './api';

/** The same as php/Looks.php, for the preview: tests/looks.sh compares the two. */
export const PLACES: Place[] = ['tab', 'entry', 'search'];
export const TABS = ['overview', 'settings', 'players', 'worlds', 'mods', 'version', 'more'];
export const LANGUAGES = [['en', 'English'], ['ar', 'العربية'], ['de', 'Deutsch'], ['fr', 'Français'], ['es', 'Español'], ['ru', 'Русский'], ['zh-Hans', '简体中文']] as const;

export type Target = { kind: 'all' } | { kind: 'game'; game: string } | { kind: 'egg'; id: number; game: string } | { kind: 'server'; id: number; egg: number; game: string };

export const nameOf = (at: Target) => (at.kind === 'all' ? '@look' : at.kind === 'game' ? `@look:g:${at.game}` : at.kind === 'egg' ? `@look:e:${at.id}` : `@look:s:${at.id}`);

export const lookOf = (data: Overview, name: string): Look => ({ items: data.books[name]?.data.items ?? {}, order: data.books[name]?.data.order ?? [] });

/** The places that count for a target, the nearest first. */
export function chain(at: Target): Target[] {
    const wide: Target[] = at.kind === 'all' ? [] : [{ kind: 'game', game: at.game }, { kind: 'all' }];
    if (at.kind === 'server') return [at, { kind: 'egg', id: at.egg, game: at.game }, ...wide];
    return at.kind === 'egg' ? [at, ...wide] : at.kind === 'game' ? wide : [at];
}

export interface Shown {
    id: string;
    place: Place;
    tab?: string;
    name?: string;
    icon?: string;
}
export interface Menu {
    sorted: boolean;
    items: Shown[];
    hidden: string[];
}

export const usualPlace = (extension: Pick<Extension, 'games'>): Place => (extension.games === 'all' ? 'entry' : 'tab');

export function resolve(open: Pick<Extension, 'id' | 'games' | 'menu' | 'tab'>[], levels: Look[], game: string, viewer: Who, language: string): Menu {
    const hidden: string[] = [];
    const rows: { item: Shown; usual: [number, number] }[] = [];
    for (const extension of open) {
        if (!extension.menu) continue;
        const { id } = extension;
        const say = <T,>(take: (item: Item) => T | undefined): T | undefined => {
            for (const level of levels) {
                const said = level.items[id] && take(level.items[id]);
                if (said !== undefined) return said;
            }
            return undefined;
        };
        const who = say((one) => one.who) ?? 'all';
        if (say((one) => one.shown) === false || !(who === 'all' || viewer === 'admin' || viewer === who)) {
            hidden.push(id);
            continue;
        }
        const wanted = say((one) => one.place) ?? usualPlace(extension);
        const place = wanted === 'tab' && game === 'other' ? 'entry' : wanted;
        const name = say((one) => one.names?.[language]);
        const icon = say((one) => one.icon);
        rows.push({
            item: { id, place, ...(place === 'tab' && { tab: extension.tab }), ...(name !== undefined && { name }), ...(icon !== undefined && { icon }) },
            usual: [place === 'tab' ? TABS.indexOf(extension.tab) : 0, extension.menu.order],
        });
    }
    const order = levels.find((level) => level.order.length)?.order ?? [];
    const rank = (id: string) => (order.includes(id) ? order.indexOf(id) : order.length);
    rows.sort((a, b) => PLACES.indexOf(a.item.place) - PLACES.indexOf(b.item.place) || rank(a.item.id) - rank(b.item.id) || a.usual[0] - b.usual[0] || a.usual[1] - b.usual[1] || (a.item.id < b.item.id ? -1 : 1));
    return { sorted: order.length > 0, items: rows.map((row) => row.item), hidden: hidden.sort() };
}

/** One field of one extension in one document; without a value the wider places count again. */
export function withField<K extends keyof Item>(look: Look, id: string, field: K, value: Item[K] | undefined): Look {
    const { [field]: old, ...rest } = look.items[id] ?? {};
    const item = (value === undefined ? rest : { ...rest, [field]: value }) as Item;
    const { [id]: was, ...others } = look.items;
    return { ...look, items: Object.keys(item).length ? { ...others, [id]: item } : others };
}

/** `ids` in their new order; what is not installed at the moment keeps its place behind them. */
export const withOrder = (look: Look, ids: string[]): Look => ({ ...look, order: [...ids, ...look.order.filter((id) => !ids.includes(id))] });
