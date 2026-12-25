import { http } from '@pterodactyl/sdk';
import { useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';

export const address = '/api/admin/extensions/plans';
export const GAMES = '@games';

export type Mode = 'auto' | 'open' | 'closed';
export type Value = number | string[] | boolean;
export type Limit =
    | { type: 'number'; min: number; max: number; default: number; unit: string; none: number | null }
    | { type: 'choices'; of: string[]; default: string[] }
    | { type: 'switch'; default: boolean };
export interface Extension {
    id: string;
    name: string;
    declares: boolean;
    games: 'all' | string[];
    closing: string | null;
    /** The entry in the menu of a server; null when it only adds to other pages. */
    menu: { icon: string | null; order: number } | null;
    tab: string;
    limits: Record<string, Limit>;
    words: Record<string, string>;
}
export interface Egg {
    id: number;
    name: string;
    game: string;
    detected: string;
    servers: number;
}
export interface Level {
    mode: Mode;
    limits: Record<string, Value>;
}
export interface Plan extends Level {
    id: string;
    name: string;
    eggs: number[];
}
export interface Book {
    plans: Plan[];
    rest: Level;
    servers: Record<string, Level>;
    /** What the table says: for single eggs, and for a whole game with the eggs that come later. */
    modes: { eggs: Record<string, Mode>; games: Record<string, Mode> };
}
export type Place = 'tab' | 'entry' | 'search';
export type Who = 'all' | 'owner' | 'admin';
/** How one extension appears; a field that is missing is taken from the next wider place. */
export interface Item {
    shown?: boolean;
    names?: Record<string, string>;
    icon?: string;
    place?: Place;
    who?: Who;
}
export interface Look {
    items: Record<string, Item>;
    order: string[];
}
export interface Stored<T = Book> {
    version: number;
    data: T;
    previous: boolean;
}
export interface Named {
    id: number;
    name: string;
    egg: number;
    owner: string | null;
}
export interface Overview {
    extensions: Extension[];
    eggs: Egg[];
    games: string[];
    books: Record<string, Stored<Partial<Book> & Partial<Look> & { games?: Record<string, string> }>>;
    /** The theme in use; null is the panel's own look. */
    theme: { name: string; draws: boolean } | null;
    servers: Record<string, Named>;
}
export type Changes = Record<string, { version: number; data: unknown }>;

/** The panel's own sentence; `offline` when there was no answer at all. */
export const why = (error: unknown, offline: string): string => {
    const { response, message } = error as { response?: { data?: { errors?: { detail?: string }[] } }; message: string };
    return response ? (response.data?.errors?.[0]?.detail ?? message) : offline;
};
export const status = (error: unknown): number | undefined => (error as { response?: { status?: number } }).response?.status;

const key = ['ext', 'plans', 'overview'];

export const useOverview = (language: string) =>
    useQuery({
        queryKey: [...key, language],
        queryFn: async () => (await http.get<Overview>(address, { params: { lang: language } })).data,
        // What is typed stays until it is saved; a fresh copy only when asked for.
        refetchOnWindowFocus: false,
    });

/** What is saved right now, not what is remembered. */
export const fetchOverview = (client: QueryClient, language: string) =>
    client.fetchQuery({ queryKey: [...key, language], queryFn: async () => (await http.get<Overview>(address, { params: { lang: language } })).data, staleTime: 0 });

export function useReload() {
    const client = useQueryClient();
    return () => client.invalidateQueries({ queryKey: key });
}

/** Saves all or none, and answers the versions that would undo it. */
export async function save(books: Changes, how?: 'import'): Promise<Record<string, number>> {
    const { data } = await http.put<{ books: Record<string, Stored> }>(`${address}/books`, { books, how });
    return Object.fromEntries(Object.entries(data.books).map(([name, book]) => [name, book.version]));
}
